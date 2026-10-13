import React, { useEffect, useState, useRef, useMemo, useCallback, memo } from 'react';
import {
  View, Text, ScrollView, StyleSheet, ActivityIndicator,
  TouchableOpacity, Alert, Modal, Dimensions, Animated,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { profileApi } from '../services/api';
import dayjs from 'dayjs';
import relativeTime from 'dayjs/plugin/relativeTime';

dayjs.extend(relativeTime);

const { width: SW, height: SH } = Dimensions.get('window');
const HERO_H = SH * 0.36;

const T = {
  coral:     '#e85d4f',
  coralDark: '#c73e2f',
  teal:      '#c73e2f',   // was green; accent is now deep coral
  ink:       '#2d1f1c',
  ink2:      '#5c4038',
  ink3:      '#9b7b6e',
  sand:      '#f0ebe0',
  border:    '#f0e4dc',
  success:   '#0e9f6e',
  white:     '#ffffff',
  warmWhite: '#fefcf8',
  gold:      '#f59e0b',
  warning:   '#f59e0b',
};

// ── Star Rating ───────────────────────────────────────────────
const StarRating = memo(function StarRating({ rating, size = 14 }: { rating: number; size?: number }) {
  return (
    <View style={{ flexDirection: 'row', gap: 2 }}>
      {[1, 2, 3, 4, 5].map(s => (
        <Ionicons
          key={`star-${s}`}
          name={rating >= s ? 'star' : rating >= s - 0.5 ? 'star-half' : 'star-outline'}
          size={size}
          color={T.gold}
        />
      ))}
    </View>
  );
});

// ── Full-screen Image Viewer ──────────────────────────────────
function ImageViewerModal({ uri, visible, onClose }: { uri: string | null; visible: boolean; onClose: () => void }) {
  if (!uri) return null;
  return (
    <Modal visible={visible} transparent animationType="fade" onRequestClose={onClose}>
      <View style={iv.overlay}>
        <TouchableOpacity style={iv.closeBtn} onPress={onClose}>
          <Ionicons name="close-circle" size={36} color={T.white} />
        </TouchableOpacity>
        <Image source={{ uri }} style={iv.image} contentFit="contain" cachePolicy="memory-disk" />
      </View>
    </Modal>
  );
}
const iv = StyleSheet.create({
  overlay:  { flex: 1, backgroundColor: 'rgba(0,0,0,0.92)', justifyContent: 'center', alignItems: 'center' },
  closeBtn: { position: 'absolute', top: 52, right: 20, zIndex: 10 },
  image:    { width: SW, height: SH * 0.75 },
});

// ── Image Slider ──────────────────────────────────────────────
const ImageSlider = memo(function ImageSlider({ images, onTap }: { images: string[]; onTap: (i: number) => void }) {
  const scrollRef = useRef<ScrollView>(null);
  const timer     = useRef<ReturnType<typeof setInterval> | null>(null);
  const curr      = useRef(0);
  const [dot, setDot] = useState(0);
  const progress  = useRef(new Animated.Value(0)).current;
  const animRef   = useRef<Animated.CompositeAnimation | null>(null);

  const startProgress = () => {
    progress.setValue(0);
    animRef.current = Animated.timing(progress, {
      toValue: 1, duration: 4000, useNativeDriver: true,
    });
    animRef.current.start();
  };

  useEffect(() => {
    curr.current = 0;
    setDot(0);
    try { scrollRef.current?.scrollTo({ x: 0, animated: false }); } catch {}
    if (!images.length) return;
    startProgress();
    if (images.length <= 1) return;
    timer.current = setInterval(() => {
      curr.current = (curr.current + 1) % images.length;
      scrollRef.current?.scrollTo({ x: curr.current * SW, animated: true });
      setDot(curr.current);
      startProgress();
    }, 4000);
    return () => {
      if (timer.current) clearInterval(timer.current);
      if (animRef.current) animRef.current.stop();
    };
  }, [images]);

  const onScroll = (e: any) => {
    const idx = Math.round(e.nativeEvent.contentOffset.x / SW);
    if (idx !== curr.current) { curr.current = idx; setDot(idx); startProgress(); }
  };

  if (!images.length) {
    return (
      <LinearGradient colors={[T.coral, T.coralDark]} style={sl.wrap}>
        <Text style={{ fontSize: 48 }}>🏖️</Text>
      </LinearGradient>
    );
  }

  return (
    <View style={sl.wrap}>
      <ScrollView
        ref={scrollRef}
        horizontal
        pagingEnabled
        showsHorizontalScrollIndicator={false}
        onMomentumScrollEnd={onScroll}
        scrollEventThrottle={16}
        style={StyleSheet.absoluteFillObject}
      >
        {images.map((img, index) => (
          <TouchableOpacity key={`slide-${index}`} activeOpacity={0.9} onPress={() => onTap(index)}>
            <Image source={{ uri: img }} style={sl.img} contentFit="cover" transition={300} cachePolicy="memory-disk" priority={index === 0 ? 'high' : 'normal'} />
          </TouchableOpacity>
        ))}
      </ScrollView>
      {images.length > 1 && (
        <View style={sl.dots}>
          {images.map((_, i) => (
            <View key={`dot-${i}`} style={[sl.dot, i === dot && sl.dotActive]} />
          ))}
        </View>
      )}
      <View style={sl.progressTrack}>
        <Animated.View style={[sl.progressBar, {
          transform: [{ translateX: progress.interpolate({ inputRange: [0, 1], outputRange: [-SW, 0] }) }],
        }]} />
      </View>
      {images.length > 1 && (
        <View style={sl.countBadge}>
          <Ionicons name="images-outline" size={12} color={T.white} />
          <Text style={sl.countTxt}>{images.length}</Text>
        </View>
      )}
    </View>
  );
});

const sl = StyleSheet.create({
  wrap:          { width: SW, height: HERO_H, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  img:           { width: SW, height: HERO_H },
  dots:          { position: 'absolute', bottom: 20, right: 14, flexDirection: 'column', gap: 5 },
  dot:           { width: 3, height: 3, borderRadius: 2, backgroundColor: 'rgba(255,255,255,0.35)' },
  dotActive:     { height: 18, backgroundColor: T.coral },
  progressTrack: { position: 'absolute', bottom: 0, left: 0, right: 0, height: 2, backgroundColor: 'rgba(255,255,255,0.15)', overflow: 'hidden' },
  progressBar:   { width: SW, height: 2, backgroundColor: T.coral, opacity: 0.85 },
  countBadge:    { position: 'absolute', bottom: 12, left: 14, flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(0,0,0,0.5)', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4 },
  countTxt:      { color: T.white, fontSize: 11, fontWeight: '700' },
});

// ── Visit Type Badge ──────────────────────────────────────────
const VisitTypeBadge = memo(function VisitTypeBadge({ visitType }: { visitType: string }) {
  const config = {
    solo:              { label: 'Solo Visit',         icon: 'person',          color: T.teal },
    me_and_companions: { label: 'With Companions',    icon: 'people',          color: '#3b82f6' },
    others_only:       { label: 'Checked in Others',  icon: 'people-outline',  color: '#7c3aed' },
  }[visitType] ?? { label: 'Solo Visit', icon: 'person', color: T.teal };

  return (
    <View style={[fd.visitTypeBadge, { backgroundColor: config.color + '15', borderColor: config.color + '30' }]}>
      <Ionicons name={config.icon as any} size={11} color={config.color} />
      <Text style={[fd.visitTypeTxt, { color: config.color }]}>{config.label}</Text>
    </View>
  );
});

// ── Collapsible Log Card ──────────────────────────────────────
const LogCard = memo(function LogCard({ log, review }: { log: any; review: any | null }) {
  const [open, setOpen] = useState(false);
  const companions: any[] = log.companions ?? [];

  return (
    <TouchableOpacity
      style={fd.logCard}
      onPress={() => setOpen(o => !o)}
      activeOpacity={0.82}
    >
      <View style={fd.logCardRow}>
        <View style={fd.logIconWrap}>
          <Ionicons
            name={log.check_in_method === 'qr_scan' ? 'qr-code-outline' : 'checkmark-circle-outline'}
            size={18}
            color={T.teal}
          />
        </View>
        <View style={{ flex: 1 }}>
          <Text style={fd.logDate}>{dayjs(log.visited_at).format('MMMM D, YYYY · h:mm A')}</Text>
          <Text style={fd.logSub}>{dayjs(log.visited_at).fromNow()}</Text>
          <VisitTypeBadge visitType={log.visit_type ?? 'solo'} />
          {companions.length > 0 && (
            <View style={fd.companionHint}>
              <Ionicons name="people-outline" size={11} color={T.ink3} />
              <Text style={fd.companionHintTxt}>
                {companions.length} companion{companions.length !== 1 ? 's' : ''}
              </Text>
            </View>
          )}
          {log.notes ? <Text style={fd.logNotes}>{log.notes}</Text> : null}
        </View>
        <View style={fd.logRatingWrap}>
          {review ? (
            <>
              <StarRating rating={review.rating} size={12} />
              <Text style={fd.logRatingTxt}>{review.rating}.0</Text>
            </>
          ) : (
            <Text style={fd.noRatingTxt}>—</Text>
          )}
          <Ionicons
            name={open ? 'chevron-up' : 'chevron-down'}
            size={14}
            color={T.ink3}
            style={{ marginTop: 4 }}
          />
        </View>
      </View>

      {open && (
        <View style={fd.reviewCollapse}>
          {companions.length > 0 && (
            <View style={fd.companionsSection}>
              <Text style={fd.companionsSectionTitle}>
                <Ionicons name="people" size={13} color={T.coral} /> People who checked in
              </Text>
              {companions.map((c: any, i: number) => (
                <View key={i} style={fd.companionRow}>
                  <View style={fd.companionAvatar}>
                    <Text style={fd.companionAvatarTxt}>
                      {String(c.companion_name ?? '?').charAt(0).toUpperCase()}
                    </Text>
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text style={fd.companionName}>{c.companion_name}</Text>
                    <View style={fd.companionMeta}>
                      {c.sex ? (
                        <View style={fd.companionMetaBadge}>
                          <Ionicons
                            name={c.sex === 'Male' ? 'male' : 'female'}
                            size={10}
                            color={c.sex === 'Male' ? '#2563eb' : T.coral}
                          />
                          <Text style={[fd.companionMetaTxt, { color: c.sex === 'Male' ? '#2563eb' : T.coral }]}>
                            {c.sex}
                          </Text>
                        </View>
                      ) : null}
                      {c.origin ? (
                        <View style={fd.companionMetaBadge}>
                          <Ionicons name="location-outline" size={10} color={T.ink3} />
                          <Text style={fd.companionMetaTxt}>{c.origin}</Text>
                        </View>
                      ) : null}
                    </View>
                  </View>
                </View>
              ))}
            </View>
          )}

          {review ? (
            <>
              <View style={[fd.reviewHeader, companions.length > 0 && { borderTopWidth: 1, borderTopColor: T.border, paddingTop: 10, marginTop: 4 }]}>
                <StarRating rating={review.rating} size={14} />
                <Text style={fd.reviewDate}>{dayjs(review.created_at).format('MMM D, YYYY')}</Text>
              </View>
              {review.comment
                ? <Text style={fd.reviewComment}>{review.comment}</Text>
                : <Text style={fd.reviewCommentEmpty}>No comment left.</Text>}
            </>
          ) : (
            <View style={[fd.noReviewBox, companions.length > 0 && { borderTopWidth: 1, borderTopColor: T.border, paddingTop: 10, marginTop: 4 }]}>
              <Ionicons name="star-outline" size={20} color={T.ink3} />
              <Text style={fd.noReviewTxt}>No review yet for this visit.</Text>
              <Text style={fd.noReviewHint}>Visit the spot and leave a review to see it here!</Text>
            </View>
          )}
        </View>
      )}
    </TouchableOpacity>
  );
});

// ── Archived Notice ───────────────────────────────────────────
const ArchivedNotice = memo(function ArchivedNotice({ spotName }: { spotName: string }) {
  return (
    <View style={fd.archivedBox}>
      <Text style={fd.archivedEmoji}>🏛️</Text>
      <Text style={fd.archivedTitle}>This spot is no longer available</Text>
      <Text style={fd.archivedSub}>
        <Text style={{ fontWeight: '700' }}>{spotName}</Text> has been temporarily archived by the admin.
        {'\n'}Your visit records are still safely saved.
      </Text>
      <View style={fd.archivedBadge}>
        <Ionicons name="archive-outline" size={13} color={T.warning} />
        <Text style={fd.archivedBadgeTxt}>Archived Spot</Text>
      </View>
    </View>
  );
});

// ── Main Modal ────────────────────────────────────────────────
export default function FootprintDetailModal({
  spotId, visible, onClose,
}: {
  spotId: string | null;
  visible: boolean;
  onClose: () => void;
}) {
  const [data,         setData]         = useState<any>(null);
  const [loading,      setLoading]      = useState(false);
  const [error,        setError]        = useState(false);
  const [galleryIndex, setGalleryIndex] = useState<number | null>(null);

  const insets = useSafeAreaInsets();

  useEffect(() => {
    if (!visible || !spotId) return;
    let cancelled = false;          // ignore a slow reply after close / another spot
    setLoading(true);
    setData(null);
    setError(false);
    profileApi.footprint(spotId)
      .then((res: any) => { if (!cancelled) setData(res.data); })
      .catch(() => { if (!cancelled) setError(true); })
      .finally(() => { if (!cancelled) setLoading(false); });
    return () => { cancelled = true; };
  }, [visible, spotId]);

  // Memoised: a new array every render restarted the slider (and its timer)
  // on any state change in this modal.
  const allImages = useMemo(
    () => (data ? [data.spot.image_url, ...(data.spot.gallery ?? [])].filter(Boolean) : []),
    [data],
  );

  const myAvgRating = useMemo(
    () => (data?.my_reviews?.length
      ? data.my_reviews.reduce((sum: number, r: any) => sum + r.rating, 0) / data.my_reviews.length
      : 0),
    [data],
  );

  const onTapImage = useCallback((i: number) => setGalleryIndex(i), []);
  const closeGallery = useCallback(() => setGalleryIndex(null), []);

  const isArchived = data?.spot?.is_archived;

  return (
    <Modal visible={visible} animationType="slide" onRequestClose={onClose} transparent={false}>
      <View style={fd.fullContainer}>

        <View style={fd.heroWrap}>
          <ImageSlider images={allImages} onTap={onTapImage} />
          <TouchableOpacity style={[fd.backBtn, { top: insets.top + 8 }]} onPress={onClose}>
            <Ionicons name="arrow-back" size={20} color={T.white} />
          </TouchableOpacity>
        </View>

        <ScrollView style={fd.scroll} showsVerticalScrollIndicator={false}>
          {loading ? (
            <View style={fd.loadingBox}>
              <ActivityIndicator size="large" color={T.teal} />
              <Text style={fd.loadingTxt}>Loading footprint...</Text>
            </View>
          ) : error ? (
            // Friendly error when spot truly doesn't exist
            <View style={fd.errorBox}>
              <Text style={fd.archivedEmoji}>😕</Text>
              <Text style={fd.archivedTitle}>Something went wrong</Text>
              <Text style={fd.archivedSub}>We couldn't load this spot's details. Please try again later.</Text>
              <TouchableOpacity style={fd.errorBackBtn} onPress={onClose}>
                <Text style={fd.errorBackTxt}>Go Back</Text>
              </TouchableOpacity>
            </View>
          ) : data ? (
            <View style={fd.contentContainer}>

              {/* Archived notice banner */}
              {isArchived && <ArchivedNotice spotName={data.spot.name} />}

              {/* Spot Info */}
              <View style={fd.section}>
                <View style={fd.nameRow}>
                  <Text style={fd.spotName}>{data.spot.name}</Text>
                  {data.spot.category_name && (
                    <View style={fd.catBadge}>
                      <Text style={fd.catTxt}>{data.spot.category_name}</Text>
                    </View>
                  )}
                </View>
                <View style={fd.metaRow}>
                  <Ionicons name="location-outline" size={13} color={T.ink3} />
                  <Text style={fd.metaTxt}>{data.spot.barangay_name ?? '—'}</Text>
                  {data.spot.entrance_fee !== null && data.spot.entrance_fee !== undefined && (
                    <>
                      <Text style={fd.dot}>·</Text>
                      <Ionicons name="cash-outline" size={13} color={T.ink3} />
                      <Text style={fd.metaTxt}>
                        {Number(data.spot.entrance_fee) === 0 ? 'Free' : `₱${data.spot.entrance_fee}`}
                      </Text>
                    </>
                  )}
                </View>
                {!isArchived && (
                  <View style={fd.ratingRow}>
                    <StarRating rating={data.avg_rating} size={16} />
                    <Text style={fd.avgRatingTxt}>{data.avg_rating > 0 ? data.avg_rating.toFixed(1) : 'No rating'}</Text>
                    <Text style={fd.ratingCount}>({data.total_ratings} review{data.total_ratings !== 1 ? 's' : ''})</Text>
                  </View>
                )}
                {data.spot.description && (
                  <Text style={fd.description} numberOfLines={4}>{data.spot.description}</Text>
                )}
              </View>

              {/* My Visit Summary */}
              <View style={fd.section}>
                <Text style={fd.sectionLabel}>📍 My Visit Summary</Text>
                <View style={fd.summaryRow}>
                  <View style={fd.summaryPill}>
                    <Ionicons name="footsteps-outline" size={18} color={T.teal} />
                    <Text style={fd.summaryValue}>{data.visit_count}</Text>
                    <Text style={fd.summaryLabel}>Visit{data.visit_count !== 1 ? 's' : ''}</Text>
                  </View>
                  <View style={fd.summaryPill}>
                    <Ionicons name="star-outline" size={18} color={T.gold} />
                    <Text style={fd.summaryValue}>
                      {myAvgRating > 0 ? myAvgRating.toFixed(1) : '—'}
                    </Text>
                    <Text style={fd.summaryLabel}>My Avg</Text>
                  </View>
                  {data.logs.length > 0 && (
                    <View style={fd.summaryPill}>
                      <Ionicons name="time-outline" size={18} color={T.coral} />
                      <Text style={fd.summaryValue} numberOfLines={1}>
                        {dayjs(data.logs[0].visited_at).format('MMM D')}
                      </Text>
                      <Text style={fd.summaryLabel}>Last Visit</Text>
                    </View>
                  )}
                </View>
              </View>

              {/* Visit Logs */}
              <View style={fd.section}>
                <Text style={fd.sectionLabel}>🗓 Visit Logs</Text>
                {data.logs.length === 0 ? (
                  <Text style={fd.emptyTxt}>No visit logs found.</Text>
                ) : (
                  data.logs.map((log: any, i: number) => {
                    const review = data.my_reviews[i] ?? null;
                    return (
                      <LogCard key={`log-${log.id ?? i}`} log={log} review={review} />
                    );
                  })
                )}
              </View>

            </View>
          ) : null}
        </ScrollView>
      </View>

      {galleryIndex !== null && (
        <ImageViewerModal
          uri={allImages[galleryIndex]}
          visible={galleryIndex !== null}
          onClose={closeGallery}
        />
      )}
    </Modal>
  );
}

const fd = StyleSheet.create({
  fullContainer:          { flex: 1, backgroundColor: T.warmWhite },
  heroWrap:               { width: SW, height: HERO_H },
  backBtn:                { position: 'absolute', top: 52, left: 16, width: 38, height: 38, borderRadius: 19, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'center', alignItems: 'center', zIndex: 10 },
  scroll:                 { flex: 1 },
  loadingBox:             { paddingVertical: 60, alignItems: 'center', gap: 12 },
  loadingTxt:             { color: T.ink3, fontSize: 13 },
  contentContainer:       { paddingBottom: 40 },
  section:                { paddingHorizontal: 16, paddingTop: 16, paddingBottom: 4 },
  nameRow:                { flexDirection: 'row', alignItems: 'flex-start', gap: 8, flexWrap: 'wrap', marginBottom: 6 },
  spotName:               { fontSize: 22, fontWeight: '800', color: T.ink, flex: 1 },
  catBadge:               { backgroundColor: T.teal + '18', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4, alignSelf: 'flex-start', marginTop: 4 },
  catTxt:                 { color: T.teal, fontSize: 11, fontWeight: '700' },
  metaRow:                { flexDirection: 'row', alignItems: 'center', gap: 4, marginBottom: 8 },
  metaTxt:                { color: T.ink3, fontSize: 12 },
  dot:                    { color: T.ink3, fontSize: 12 },
  ratingRow:              { flexDirection: 'row', alignItems: 'center', gap: 8, marginBottom: 10 },
  avgRatingTxt:           { fontSize: 15, fontWeight: '800', color: T.ink },
  ratingCount:            { fontSize: 12, color: T.ink3 },
  description:            { fontSize: 13, color: T.ink2, lineHeight: 20 },
  sectionLabel:           { fontSize: 13, fontWeight: '800', color: T.ink, marginBottom: 12 },
  summaryRow:             { flexDirection: 'row', gap: 10 },
  summaryPill:            { flex: 1, backgroundColor: T.sand, borderRadius: 14, padding: 12, alignItems: 'center', gap: 4 },
  summaryValue:           { fontSize: 15, fontWeight: '800', color: T.ink },
  summaryLabel:           { fontSize: 10, color: T.ink3, fontWeight: '600' },
  emptyTxt:               { color: T.ink3, fontSize: 13, fontStyle: 'italic' },
  logCard:                { backgroundColor: T.white, borderRadius: 14, marginBottom: 10, borderWidth: 1, borderColor: T.border, overflow: 'hidden' },
  logCardRow:             { flexDirection: 'row', alignItems: 'flex-start', gap: 12, padding: 12 },
  logIconWrap:            { width: 36, height: 36, borderRadius: 10, backgroundColor: T.teal + '18', justifyContent: 'center', alignItems: 'center' },
  logDate:                { fontSize: 13, fontWeight: '700', color: T.ink, marginBottom: 2 },
  logSub:                 { fontSize: 11, color: T.ink3 },
  logNotes:               { fontSize: 12, color: T.ink2, marginTop: 4, fontStyle: 'italic' },
  logRatingWrap:          { alignItems: 'flex-end', gap: 2 },
  logRatingTxt:           { fontSize: 11, fontWeight: '700', color: T.ink },
  noRatingTxt:            { fontSize: 13, color: T.ink3, fontWeight: '600' },
  visitTypeBadge:         { flexDirection: 'row', alignItems: 'center', gap: 4, alignSelf: 'flex-start', borderRadius: 999, borderWidth: 1, paddingHorizontal: 8, paddingVertical: 3, marginTop: 5 },
  visitTypeTxt:           { fontSize: 10, fontWeight: '700' },
  companionHint:          { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 4 },
  companionHintTxt:       { fontSize: 11, color: T.ink3 },
  reviewCollapse:         { borderTopWidth: 1, borderTopColor: T.border, padding: 12, backgroundColor: T.sand },
  companionsSection:      { marginBottom: 10 },
  companionsSectionTitle: { fontSize: 12, fontWeight: '700', color: T.ink, marginBottom: 8 },
  companionRow:           { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 6, borderBottomWidth: 1, borderBottomColor: T.border },
  companionAvatar:        { width: 32, height: 32, borderRadius: 16, backgroundColor: T.coral + '20', justifyContent: 'center', alignItems: 'center' },
  companionAvatarTxt:     { fontSize: 13, fontWeight: '800', color: T.coral },
  companionName:          { fontSize: 13, fontWeight: '700', color: T.ink, marginBottom: 2 },
  companionMeta:          { flexDirection: 'row', gap: 6 },
  companionMetaBadge:     { flexDirection: 'row', alignItems: 'center', gap: 3, backgroundColor: T.sand, borderRadius: 999, paddingHorizontal: 6, paddingVertical: 2 },
  companionMetaTxt:       { fontSize: 10, fontWeight: '600', color: T.ink3 },
  reviewHeader:           { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 6 },
  reviewDate:             { fontSize: 11, color: T.ink3 },
  reviewComment:          { fontSize: 13, color: T.ink2, lineHeight: 18 },
  reviewCommentEmpty:     { fontSize: 12, color: T.ink3, fontStyle: 'italic' },
  noReviewBox:            { alignItems: 'center', gap: 6, paddingVertical: 8 },
  noReviewTxt:            { fontSize: 13, fontWeight: '700', color: T.ink },
  noReviewHint:           { fontSize: 11, color: T.ink3, textAlign: 'center', lineHeight: 16 },
  // ── Archived styles ───────────────────────────────────────
  archivedBox:            { margin: 16, padding: 20, backgroundColor: T.warning + '10', borderRadius: 16, borderWidth: 1, borderColor: T.warning + '30', alignItems: 'center' },
  archivedEmoji:          { fontSize: 40, marginBottom: 10 },
  archivedTitle:          { fontSize: 16, fontWeight: '800', color: T.ink, marginBottom: 8, textAlign: 'center' },
  archivedSub:            { fontSize: 13, color: T.ink3, textAlign: 'center', lineHeight: 20, marginBottom: 12 },
  archivedBadge:          { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: T.warning + '20', borderRadius: 999, paddingHorizontal: 12, paddingVertical: 5 },
  archivedBadgeTxt:       { fontSize: 12, fontWeight: '700', color: T.warning },
  // ── Error styles ──────────────────────────────────────────
  errorBox:               { paddingVertical: 60, paddingHorizontal: 32, alignItems: 'center', gap: 10 },
  errorBackBtn:           { marginTop: 16, paddingHorizontal: 24, paddingVertical: 12, backgroundColor: T.coral, borderRadius: 12 },
  errorBackTxt:           { color: T.white, fontWeight: '700', fontSize: 14 },
});