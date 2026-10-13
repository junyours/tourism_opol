import React, { useState, useEffect, useCallback, useRef, memo } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity, ScrollView, ActivityIndicator, Modal,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { BASE_URL, bookingApi } from '../../../services/api';
import { T, formatPeso, Guide } from './bookingShared';

// Same per-file storageUrl() pattern already used elsewhere (PackageBookingScreen,
// HomeScreen) — avatar_url comes back as a relative storage path, not a full URL.
const STORAGE_BASE = BASE_URL.replace(/\/api\/?$/, '') + '/storage/';
function storageUrl(path?: string | null): string | null {
  if (!path) return null;
  if (path.startsWith('http://') || path.startsWith('https://')) return path;
  // See PackageBookingScreen.tsx for the full explanation — guide
  // avatars come back with '/storage/' already baked into the path,
  // unlike spot/package images which return a bare relative path.
  const cleanPath = path.replace(/^\/?storage\//, '');
  return STORAGE_BASE + cleanPath;
}

const Initials = memo(function Initials({ name, size = 90 }: { name: string; size?: number }) {
  const initials = name.split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase();
  return (
    <View style={{ width: size, height: size, borderRadius: size / 2, backgroundColor: T.teal, justifyContent: 'center', alignItems: 'center' }}>
      <Text style={{ color: T.white, fontWeight: '800', fontSize: size * 0.33 }}>{initials}</Text>
    </View>
  );
});

// ── Expandable review comment ──
// Real truncation detection via onTextLayout (actual rendered line count),
// not a character-count guess — a short comment that happens to wrap to
// 4+ lines (long words, narrow modal width) still needs a "read more",
// while a long-but-narrow comment that only wraps to 2 lines doesn't.
// Same technique already used for spot reviews.
const MAX_LINES = 3;
const ExpandableComment = memo(function ExpandableComment({ text }: { text: string }) {
  const [expanded, setExpanded]     = useState(false);
  const [isTruncated, setIsTruncated] = useState(false);
  const [measured, setMeasured]     = useState(false);

  return (
    <View>
      <Text
        style={m.reviewComment}
        numberOfLines={measured && !expanded ? MAX_LINES : undefined}
        onTextLayout={(e) => {
          if (!measured) {
            setIsTruncated(e.nativeEvent.lines.length > MAX_LINES);
            setMeasured(true);
          }
        }}
      >
        "{text}"
      </Text>
      {isTruncated && (
        <TouchableOpacity onPress={() => setExpanded(v => !v)}>
          <Text style={m.readMore}>{expanded ? 'Show less' : 'Read more'}</Text>
        </TouchableOpacity>
      )}
    </View>
  );
});

// ── Shared Guide Detail Modal ───────────────────────────────────
// Used by both PackageBookingScreen and CustomBookingScreen instead of each
// maintaining its own copy. This is a stable, top-level component (not
// defined inline inside either screen's render body) — defining it inline
// was exactly what caused the modal-remount/stutter bug fixed earlier this
// session.
//
// Reviews are now fetched INTERNALLY by this modal (by guideId), rather
// than passed in as a prop pre-fetched by the parent screen — since this
// component is shared by two screens, keeping pagination state and fetch
// logic here avoids duplicating it in both places. Properly paginated
// (10 per page) matching TouristBookingApiController::guideReviews(),
// which previously hard-capped at 20 with no way to see older reviews at
// all for a heavily-reviewed guide.
//
// A full standalone GuideDetailScreen is intentionally NOT being built
// yet — this modal is the right shape for "view a guide mid-booking".
// A screen only becomes worth it if/when a standalone "Meet the Guides"
// directory (browsable outside of any booking flow) actually gets built.
// yet — this modal is the right shape for "view a guide mid-booking",
// and now ALSO doubles as the guide-detail view for the standalone
// "Meet the Guides" directory (GuideListScreen) via the mode prop below —
// still a modal, not a separate screen, since a full screen wasn't
// needed after all once this directory was actually built.
export default function GuideDetailModal({
  previewGuide, onClose, onConfirm, mode = 'preview',
}: {
  previewGuide: Guide | null;
  onClose: () => void;
  onConfirm: (guide: Guide) => void;
  // 'preview' (default) — used mid-booking (PackageBookingScreen,
  // CustomBookingScreen): button says "Confirm Guide", onConfirm just
  // sets local state in the caller.
  // 'booknow' — used from the standalone guide directory
  // (GuideListScreen): button says "Book Now", onConfirm hands the guide
  // off to the booking-type picker instead, since there's no in-progress
  // booking screen to set state on here.
  mode?: 'preview' | 'booknow';
}) {
  const avatarUri = storageUrl(previewGuide?.avatar_url);

  const [reviews, setReviews]           = useState<any[]>([]);
  const [reviewsLoading, setReviewsLoading] = useState(false);
  const [reviewsPage, setReviewsPage]   = useState(1);
  const [reviewsMeta, setReviewsMeta]   = useState<{ current_page: number; last_page: number; total: number } | null>(null);
  const [pageLoading, setPageLoading]   = useState(false);

  const reviewReq = useRef(0);   // ignore a slow reply for a guide/page that is no longer shown
  const loadReviews = useCallback((guideId: string, page: number, isInitial: boolean) => {
    const id = ++reviewReq.current;
    if (isInitial) setReviewsLoading(true); else setPageLoading(true);
    // NOTE: assumes bookingApi.guideReviews(guideId, page) accepts a page
    // argument — matching the same client-method pattern already added
    // for spotsApi.reviews(id, page). If your actual api.ts client
    // doesn't yet accept a second page param here, that's a one-line
    // addition needed to match the new paginated backend response.
    bookingApi.guideReviews(guideId, page)
      .then(res => {
        if (id !== reviewReq.current) return;
        setReviews(res.data?.data ?? []);
        setReviewsMeta(res.data?.meta ?? null);
      })
      .catch(() => { if (id !== reviewReq.current) return; setReviews([]); setReviewsMeta(null); })
      .finally(() => { if (id !== reviewReq.current) return; setReviewsLoading(false); setPageLoading(false); });
  }, []);

  // Fetch page 1 the moment a guide's preview opens; reset pagination
  // state so a stale page number doesn't carry over from a previously
  // viewed guide.
  // Keyed on the guide's id (not the object) so a parent re-render that hands
  // over a fresh copy of the same guide doesn't re-fetch the reviews.
  const guideId = previewGuide?.id;
  useEffect(() => {
    if (guideId) {
      setReviewsPage(1);
      loadReviews(guideId, 1, true);
    } else {
      reviewReq.current++;
      setReviews([]);
      setReviewsMeta(null);
    }
  }, [guideId, loadReviews]);

  const goToReviewsPage = (page: number) => {
    if (!previewGuide || page < 1 || (reviewsMeta && page > reviewsMeta.last_page)) return;
    setReviewsPage(page);
    loadReviews(previewGuide.id, page, false);
  };

  return (
    <Modal visible={!!previewGuide} transparent animationType="slide" onRequestClose={onClose}>
      <View style={m.overlay}>
        <TouchableOpacity style={m.backdrop} activeOpacity={1} onPress={onClose} />
        <View style={m.sheet}>
          <View style={m.handleRow}>
            <View style={m.handle} />
          </View>
          <TouchableOpacity style={m.closeBtn} onPress={onClose}>
            <Ionicons name="close" size={20} color={T.ink3} />
          </TouchableOpacity>
          <ScrollView showsVerticalScrollIndicator={false}>
            <View style={m.body}>
              <View style={m.guideHeader}>
                {avatarUri
                  ? <Image source={{ uri: avatarUri }} style={{ width: 90, height: 90, borderRadius: 45 }} contentFit="cover" cachePolicy="memory-disk" transition={200} />
                  : <Initials name={previewGuide?.full_name ?? ''} size={90} />
                }
                <Text style={m.title}>{previewGuide?.full_name}</Text>
                {previewGuide?.avg_rating
                  ? <View style={m.ratingRow}>
                      {[1,2,3,4,5].map(i => (
                        <Ionicons key={i} name="star" size={18} color={i <= Math.round(previewGuide.avg_rating!) ? '#fbbf24' : T.border} />
                      ))}
                      <Text style={m.ratingTxt}>{Number(previewGuide.avg_rating).toFixed(1)} · {previewGuide.total_tours} tours</Text>
                    </View>
                  : <Text style={[m.ratingTxt, { textAlign: 'center' }]}>No ratings yet</Text>
                }
              </View>

              <View style={m.section}>
                <Text style={m.sectionTitle}>⏱️ Exceeding Rate (per hour)</Text>
                <Text style={m.price}>{formatPeso(previewGuide?.guide_rate ?? 0)} / hour</Text>
                <Text style={[m.sectionBody, { textAlign: 'center', marginTop: 4 }]}>
                  Charged for custom tour hours beyond the first 5 hours
                </Text>
              </View>

              {previewGuide?.bio && (
                <View style={m.section}>
                  <Text style={m.sectionTitle}>👤 About</Text>
                  <Text style={m.sectionBody}>{previewGuide.bio}</Text>
                </View>
              )}

              {(previewGuide?.phone || (previewGuide as any)?.email) && (
                <View style={m.section}>
                  <Text style={m.sectionTitle}>📞 Contact</Text>
                  {previewGuide?.phone && <Text style={m.sectionBody}>{previewGuide.phone}</Text>}
                  {(previewGuide as any)?.email && <Text style={m.sectionBody}>{(previewGuide as any).email}</Text>}
                </View>
              )}

              {/* ── Reviews — public, masked tourist names, paginated ── */}
              <View style={m.section}>
                <Text style={m.sectionTitle}>💬 Reviews {reviewsMeta && reviewsMeta.total > 0 ? `(${reviewsMeta.total})` : ''}</Text>
                {reviewsLoading ? (
                  <ActivityIndicator size="small" color={T.coral} style={{ marginVertical: 8 }} />
                ) : reviews.length === 0 ? (
                  <Text style={[m.sectionBody, { fontStyle: 'italic', color: T.ink3 }]}>No reviews yet.</Text>
                ) : (
                  <View style={{ gap: 10, opacity: pageLoading ? 0.5 : 1 }}>
                    {reviews.map((r, i) => (
                      <View key={r.id ?? i} style={m.reviewItem}>
                        <View style={m.reviewHead}>
                          <Text style={m.reviewName}>{r.tourist_name}</Text>
                          <View style={{ flexDirection: 'row', gap: 1 }}>
                            {[1,2,3,4,5].map(n => (
                              <Ionicons key={n} name="star" size={11} color={n <= r.rating ? '#fbbf24' : T.border} />
                            ))}
                          </View>
                        </View>
                        {r.package_name && <Text style={m.reviewMeta}>{r.package_name}</Text>}
                        {r.comment && <ExpandableComment text={r.comment} />}
                      </View>
                    ))}
                  </View>
                )}

                {/* Numbered pager — only shows when there's more than one page */}
                {reviewsMeta && reviewsMeta.last_page > 1 && (
                  <View style={m.pagerRow}>
                    <TouchableOpacity
                      disabled={reviewsPage <= 1}
                      onPress={() => goToReviewsPage(reviewsPage - 1)}
                      style={[m.pagerBtn, reviewsPage <= 1 && m.pagerBtnDisabled]}
                    >
                      <Ionicons name="chevron-back" size={16} color={reviewsPage <= 1 ? T.ink3 : T.coral} />
                    </TouchableOpacity>
                    <Text style={m.pagerLabel}>Page {reviewsMeta.current_page} of {reviewsMeta.last_page}</Text>
                    <TouchableOpacity
                      disabled={reviewsPage >= reviewsMeta.last_page}
                      onPress={() => goToReviewsPage(reviewsPage + 1)}
                      style={[m.pagerBtn, reviewsPage >= reviewsMeta.last_page && m.pagerBtnDisabled]}
                    >
                      <Ionicons name="chevron-forward" size={16} color={reviewsPage >= reviewsMeta.last_page ? T.ink3 : T.coral} />
                    </TouchableOpacity>
                  </View>
                )}
              </View>

              <TouchableOpacity
                style={m.nextBtn}
                onPress={() => { if (previewGuide) onConfirm(previewGuide); }}
              >
                <LinearGradient colors={[T.coral, T.coralDark]} style={m.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                  <Text style={m.nextBtnTxt}>{mode === 'booknow' ? 'Book Now' : 'Confirm Guide'}</Text>
                  <Ionicons name={mode === 'booknow' ? 'arrow-forward' : 'checkmark'} size={16} color={T.white} />
                </LinearGradient>
              </TouchableOpacity>
            </View>
          </ScrollView>
        </View>
      </View>
    </Modal>
  );
}

const m = StyleSheet.create({
  overlay:      { flex: 1, justifyContent: 'flex-end' },
  backdrop:     { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(0,0,0,0.5)' },
  sheet:        { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, maxHeight: '88%' },
  handleRow:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', paddingTop: 12, paddingHorizontal: 16, marginBottom: 4 },
  handle:       { width: 40, height: 4, borderRadius: 2, backgroundColor: T.border },
  closeBtn:     { position: 'absolute', right: 16, top: 8, width: 32, height: 32, borderRadius: 16, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center', zIndex: 20, elevation: 20 },
  body:         { padding: 20, gap: 14 },
  title:        { fontSize: 22, fontWeight: '800', color: T.ink, textAlign: 'center' },
  price:        { fontSize: 20, fontWeight: '800', color: T.coral, textAlign: 'center' },
  section:      { backgroundColor: T.sand, borderRadius: 12, padding: 14 },
  sectionTitle: { fontSize: 12, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', marginBottom: 8 },
  sectionBody:  { fontSize: 13, color: T.ink, lineHeight: 20 },
  guideHeader:  { alignItems: 'center', gap: 10 },
  ratingRow:    { flexDirection: 'row', alignItems: 'center', gap: 4 },
  ratingTxt:    { fontSize: 13, color: T.ink3, fontWeight: '600', marginLeft: 4 },
  reviewItem:   { backgroundColor: T.white, borderRadius: 10, padding: 10, borderWidth: 1, borderColor: T.border },
  reviewHead:   { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 3 },
  reviewName:   { fontSize: 12.5, fontWeight: '700', color: T.ink },
  reviewMeta:   { fontSize: 10.5, color: T.teal, fontWeight: '600', marginBottom: 3 },
  reviewComment:{ fontSize: 12.5, color: T.ink3, fontStyle: 'italic', lineHeight: 18 },
  readMore:     { fontSize: 11.5, color: T.coral, fontWeight: '700', marginTop: 3 },
  pagerRow:     { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 14, marginTop: 12 },
  pagerBtn:     { width: 30, height: 30, borderRadius: 15, backgroundColor: T.white, borderWidth: 1, borderColor: T.border, justifyContent: 'center', alignItems: 'center' },
  pagerBtnDisabled: { opacity: 0.4 },
  pagerLabel:   { fontSize: 11.5, color: T.ink3, fontWeight: '600' },
  nextBtn:      { borderRadius: 14, overflow: 'hidden', marginTop: 4 },
  nextBtnGrad:  { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 15 },
  nextBtnTxt:   { color: T.white, fontWeight: '800', fontSize: 15 },
});