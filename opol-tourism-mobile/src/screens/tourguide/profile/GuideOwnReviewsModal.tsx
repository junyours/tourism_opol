import React, { useState, useEffect, useCallback } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity, ScrollView, ActivityIndicator, Modal,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { guideApi } from '../../../services/guideApi';

const T = {
  coral:   '#e85d4f',
  ink:     '#2d1f1c',
  ink3:    '#9b7b6e',
  border:  '#f0e4dc',
  white:   '#ffffff',
  gold:    '#f59e0b',
};

// ── Expandable review comment ──
// Same real truncation-detection technique (onTextLayout, actual
// rendered line count) already used for spot reviews and guide-preview
// reviews — a short comment that happens to wrap past 3 lines still
// gets "Read more", while a long-but-narrow one that only wraps to 2
// lines doesn't.
const MAX_LINES = 3;
function ExpandableComment({ text }: { text: string }) {
  const [expanded, setExpanded]     = useState(false);
  const [isTruncated, setIsTruncated] = useState(false);
  const [measured, setMeasured]     = useState(false);

  return (
    <View>
      <Text
        style={m.comment}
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
}

// ── Guide's Own Reviews Modal ────────────────────────────────
// Shown when a guide taps "See All" on their Profile's Feedback &
// Ratings card (which only previews the latest 3). Fetches its own
// paginated pages internally, exactly like GuideDetailModal does for
// tourists — but has no "Confirm"/booking action, since a guide
// reviewing their own feedback has nothing to book here.
export default function GuideOwnReviewsModal({
  visible, onClose,
}: {
  visible: boolean;
  onClose: () => void;
}) {
  const [reviews, setReviews]           = useState<any[]>([]);
  const [reviewsLoading, setReviewsLoading] = useState(false);
  const [reviewsPage, setReviewsPage]   = useState(1);
  const [reviewsMeta, setReviewsMeta]   = useState<{ current_page: number; last_page: number; total: number } | null>(null);
  const [pageLoading, setPageLoading]   = useState(false);

  const loadReviews = useCallback((page: number, isInitial: boolean) => {
    if (isInitial) setReviewsLoading(true); else setPageLoading(true);
    // NOTE: assumes guideApi.getMyRatings(page) accepts a page argument —
    // matching the backend's GuideApiController::ratings(), which is
    // already properly paginated (reviews_meta.current_page/last_page).
    // If your actual guideApi.ts client doesn't yet forward a page param
    // here, that's a one-line addition needed to match.
    guideApi.getMyRatings(page)
      .then((res: any) => {
        setReviews(res.data?.reviews ?? []);
        setReviewsMeta(res.data?.reviews_meta ?? null);
      })
      .catch(() => { setReviews([]); setReviewsMeta(null); })
      .finally(() => { setReviewsLoading(false); setPageLoading(false); });
  }, []);

  useEffect(() => {
    if (visible) {
      setReviewsPage(1);
      loadReviews(1, true);
    }
  }, [visible, loadReviews]);

  const goToPage = (page: number) => {
    if (page < 1 || (reviewsMeta && page > reviewsMeta.last_page)) return;
    setReviewsPage(page);
    loadReviews(page, false);
  };

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <View style={m.overlay}>
        <TouchableOpacity style={m.backdrop} activeOpacity={1} onPress={onClose} />
        <View style={m.sheet}>
          <View style={m.handleRow}>
            <View style={m.handle} />
          </View>
          <TouchableOpacity style={m.closeBtn} onPress={onClose}>
            <Ionicons name="close" size={20} color={T.ink3} />
          </TouchableOpacity>

          <View style={m.titleRow}>
            <Text style={m.title}>⭐ All Reviews {reviewsMeta && reviewsMeta.total > 0 ? `(${reviewsMeta.total})` : ''}</Text>
          </View>

          <ScrollView showsVerticalScrollIndicator={false} style={{ paddingHorizontal: 20 }}>
            {reviewsLoading ? (
              <ActivityIndicator size="small" color={T.coral} style={{ marginVertical: 24 }} />
            ) : reviews.length === 0 ? (
              <Text style={m.emptyTxt}>No reviews yet.</Text>
            ) : (
              <View style={{ gap: 10, opacity: pageLoading ? 0.5 : 1, paddingBottom: 12 }}>
                {reviews.map((r, i) => {
                  const initials = r.tourist_name?.split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase() ?? '?';
                  const date = r.created_at
                    ? new Date(r.created_at).toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' })
                    : '';
                  return (
                    <View key={r.id ?? i} style={m.card}>
                      <View style={m.row}>
                        <View style={m.avatar}>
                          <Text style={m.avatarText}>{initials}</Text>
                        </View>
                        <View style={{ flex: 1 }}>
                          <Text style={m.name}>{r.tourist_name ?? 'Tourist'}</Text>
                          {r.booking_type && <Text style={m.pkg}>{r.booking_type}</Text>}
                        </View>
                        <View style={{ alignItems: 'flex-end' }}>
                          <View style={{ flexDirection: 'row', gap: 1 }}>
                            {[1,2,3,4,5].map(n => (
                              <Ionicons key={n} name="star" size={12} color={n <= r.rating ? T.gold : '#e5e7eb'} />
                            ))}
                          </View>
                          {!!date && <Text style={m.date}>{date}</Text>}
                        </View>
                      </View>
                      {r.comment && <ExpandableComment text={r.comment} />}
                    </View>
                  );
                })}
              </View>
            )}

            {/* Numbered pager */}
            {reviewsMeta && reviewsMeta.last_page > 1 && (
              <View style={m.pagerRow}>
                <TouchableOpacity
                  disabled={reviewsPage <= 1}
                  onPress={() => goToPage(reviewsPage - 1)}
                  style={[m.pagerBtn, reviewsPage <= 1 && m.pagerBtnDisabled]}
                >
                  <Ionicons name="chevron-back" size={16} color={reviewsPage <= 1 ? T.ink3 : T.coral} />
                </TouchableOpacity>
                <Text style={m.pagerLabel}>Page {reviewsMeta.current_page} of {reviewsMeta.last_page}</Text>
                <TouchableOpacity
                  disabled={reviewsPage >= reviewsMeta.last_page}
                  onPress={() => goToPage(reviewsPage + 1)}
                  style={[m.pagerBtn, reviewsPage >= reviewsMeta.last_page && m.pagerBtnDisabled]}
                >
                  <Ionicons name="chevron-forward" size={16} color={reviewsPage >= reviewsMeta.last_page ? T.ink3 : T.coral} />
                </TouchableOpacity>
              </View>
            )}

            <View style={{ height: 24 }} />
          </ScrollView>
        </View>
      </View>
    </Modal>
  );
}

const m = StyleSheet.create({
  overlay:    { flex: 1, justifyContent: 'flex-end' },
  backdrop:   { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(0,0,0,0.5)' },
  sheet:      { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, maxHeight: '85%' },
  handleRow:  { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', paddingTop: 12, paddingHorizontal: 16, marginBottom: 4 },
  handle:     { width: 40, height: 4, borderRadius: 2, backgroundColor: T.border },
  closeBtn:   { position: 'absolute', right: 16, top: 8, width: 32, height: 32, borderRadius: 16, backgroundColor: '#f8fafc', justifyContent: 'center', alignItems: 'center', zIndex: 20, elevation: 20 },
  titleRow:   { paddingHorizontal: 20, paddingTop: 8, paddingBottom: 12 },
  title:      { fontSize: 17, fontWeight: '800', color: T.ink },
  emptyTxt:   { fontSize: 13, color: T.ink3, fontStyle: 'italic', textAlign: 'center', marginVertical: 24 },
  card:       { backgroundColor: '#f8fafc', borderRadius: 12, padding: 10 },
  row:        { flexDirection: 'row', alignItems: 'flex-start', gap: 10, marginBottom: 6 },
  avatar:     { width: 36, height: 36, borderRadius: 18, backgroundColor: T.coral + '18', justifyContent: 'center', alignItems: 'center' },
  avatarText: { fontSize: 13, fontWeight: '700', color: T.coral },
  name:       { fontWeight: '700', fontSize: 13.5, color: T.ink },
  pkg:        { fontSize: 11, color: T.ink3, marginTop: 1 },
  date:       { fontSize: 10, color: T.ink3, marginTop: 2 },
  comment:    { fontSize: 12.5, color: T.ink, fontStyle: 'italic', lineHeight: 18, paddingLeft: 46 },
  readMore:   { fontSize: 11.5, color: T.coral, fontWeight: '700', marginTop: 3, paddingLeft: 46 },
  pagerRow:   { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 14, marginTop: 16 },
  pagerBtn:   { width: 30, height: 30, borderRadius: 15, backgroundColor: '#f8fafc', borderWidth: 1, borderColor: T.border, justifyContent: 'center', alignItems: 'center' },
  pagerBtnDisabled: { opacity: 0.4 },
  pagerLabel: { fontSize: 11.5, color: T.ink3, fontWeight: '600' },
});