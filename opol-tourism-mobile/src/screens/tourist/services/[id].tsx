import React, { useEffect, useState, useCallback, useRef, memo } from 'react';
import {
  View, Text, StyleSheet, ScrollView, TouchableOpacity,
  ActivityIndicator, StatusBar, Animated,
  Dimensions, Linking, FlatList,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useLocalSearchParams, useRouter, useFocusEffect } from 'expo-router';
import { servicesApi } from '../../../services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';

const { width: SW, height: SH } = Dimensions.get('window');
const HERO_H = SH * 0.52;

const T = {
  coral:     '#e85d4f',
  coralDk:   '#c73e2f',
  teal:      '#2d6a4f',
  tealLight: '#40916c',
  success:   '#0e9f6e',
  ink:       '#2d1f1c',
  ink2:      '#5c4038',
  ink3:      '#9b7b6e',
  warmWhite: '#fefcf8',
  sand:      '#f0ebe0',
  border:    '#f0e4dc',
  white:     '#ffffff',
  bg:        '#f5f0eb',
  danger:    '#ef4444',
  star:      '#fbbf24',
};

// ── Price text ─────────────────────────────────────────────────
// ServiceApiController::format() returns `price` (fixed) and, for
// transportation services, `base_fare` + `price_per_km` — there is no
// price_min/price_max on services, so the old range text never showed
// anything. Same wording as the Browse screen.
function fmtPeso(value: number | string): string {
  const n = Number(value) || 0;
  const hasCents = Math.round(n * 100) % 100 !== 0;
  return n.toLocaleString('en-PH', {
    minimumFractionDigits: hasCents ? 2 : 0,
    maximumFractionDigits: 2,
  });
}

function getServicePrice(sv: any): string | null {
  if (!sv) return null;
  const unit = sv.unit ? ` / ${sv.unit}` : '';
  if (sv.base_fare != null || sv.price_per_km != null) {
    const base  = sv.base_fare != null ? Number(sv.base_fare) : null;
    const perKm = sv.price_per_km != null ? Number(sv.price_per_km) : null;
    if (base !== null && perKm !== null) return `₱${fmtPeso(base)} + ₱${fmtPeso(perKm)}/km`;
    if (base !== null)  return `₱${fmtPeso(base)} base fare`;
    if (perKm !== null) return `₱${fmtPeso(perKm)}/km`;
  }
  if (sv.price != null && Number(sv.price) > 0) return `₱${fmtPeso(sv.price)}${unit}`;
  // Older records that still carry a range.
  if (Number(sv.price_min) > 0 || Number(sv.price_max) > 0) {
    return `₱${fmtPeso(sv.price_min ?? 0)}${sv.price_max ? ` – ₱${fmtPeso(sv.price_max)}` : ''}${unit}`;
  }
  return null;
}

// ── Image Slider Hero ──────────────────────────────────────────
const ServiceImageHero = memo(function ServiceImageHero({
  images, service, onBack, insetTop, scrollY, focused, priceText,
}: {
  images: string[]; service: any; onBack: () => void;
  insetTop: number; scrollY: Animated.Value;
  focused: boolean; priceText: string | null;
}) {
  const flatRef = useRef<FlatList>(null);
  const timer   = useRef<ReturnType<typeof setInterval> | null>(null);
  const curr    = useRef(0);
  const [dot, setDot] = useState(0);
  const progress = useRef(new Animated.Value(0)).current;
  const animRef  = useRef<Animated.CompositeAnimation | null>(null);

  const startProgress = () => {
    progress.setValue(0);
    animRef.current = Animated.timing(progress, { toValue: 1, duration: 4000, useNativeDriver: true });
    animRef.current.start();
  };

  // Slides and the progress bar only run while this screen is the one on
  // top — otherwise they keep ticking under whatever was opened over it.
  useEffect(() => {
    if (!images.length || !focused) return;
    startProgress();
    if (images.length <= 1) return;
    timer.current = setInterval(() => {
      curr.current = (curr.current + 1) % images.length;
      flatRef.current?.scrollToIndex({ index: curr.current, animated: true });
      setDot(curr.current);
      startProgress();
    }, 4000);
    return () => {
      if (timer.current) clearInterval(timer.current);
      if (animRef.current) animRef.current.stop();
    };
  }, [images, focused]);

  const onScroll = (e: any) => {
    const idx = Math.round(e.nativeEvent.contentOffset.x / SW);
    if (idx !== curr.current) { curr.current = idx; setDot(idx); startProgress(); }
  };

  const heroScale = scrollY.interpolate({ inputRange: [-100, 0], outputRange: [1.1, 1], extrapolate: 'clamp' });
  const isActive = service?.is_active !== false;

  return (
    <View style={{ height: HERO_H, overflow: 'hidden' }}>
      <Animated.View style={[StyleSheet.absoluteFillObject, { transform: [{ scale: heroScale }] }]}>
        {images.length > 0 ? (
          <>
            <FlatList
              ref={flatRef} data={images} horizontal pagingEnabled
              showsHorizontalScrollIndicator={false}
              getItemLayout={(_, index) => ({ length: SW, offset: SW * index, index })}
              initialNumToRender={1}
              windowSize={3}
              onMomentumScrollEnd={onScroll}
              keyExtractor={(_, i) => `img-${i}`}
              renderItem={({ item }) => (
                <View style={{ width: SW, height: HERO_H }}>
                  <Image source={{ uri: item }} style={StyleSheet.absoluteFillObject} contentFit="cover" cachePolicy="memory-disk" transition={300} />
                  <LinearGradient colors={['rgba(0,0,0,0)', 'rgba(0,0,0,0.15)', 'rgba(0,0,0,0.75)']} locations={[0, 0.45, 1]} style={StyleSheet.absoluteFillObject} />
                </View>
              )}
            />
            {images.length > 1 && <View style={ih.dots}>{images.map((_, i) => <View key={i} style={[ih.dot, i === dot && ih.dotActive]} />)}</View>}
            {images.length > 1 && <View style={ih.progressTrack}><Animated.View style={[ih.progressBar, { transform: [{ translateX: progress.interpolate({ inputRange: [0, 1], outputRange: [-SW, 0] }) }] }]} /></View>}
            {images.length > 1 && <View style={[ih.counterPill, { top: insetTop + 10 }]}><Ionicons name="images-outline" size={11} color="rgba(255,255,255,0.85)" /><Text style={ih.counterTxt}>{dot + 1} / {images.length}</Text></View>}
          </>
        ) : (
          <LinearGradient colors={[T.coral, T.coralDk]} style={StyleSheet.absoluteFillObject}>
            <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}><Text style={{ fontSize: 80 }}>🛎️</Text></View>
            <LinearGradient colors={['rgba(0,0,0,0)', 'rgba(0,0,0,0.15)', 'rgba(0,0,0,0.75)']} locations={[0, 0.45, 1]} style={StyleSheet.absoluteFillObject} />
          </LinearGradient>
        )}
      </Animated.View>

      <TouchableOpacity style={[s.heroBack, { top: insetTop + 10 }]} onPress={onBack} activeOpacity={0.85}>
        <View style={s.heroBackCircle}><Ionicons name="arrow-back" size={20} color={T.white} /></View>
      </TouchableOpacity>

      <View style={[s.heroBadge, { top: insetTop + 10 }, { backgroundColor: isActive ? 'rgba(14,159,110,0.88)' : 'rgba(239,68,68,0.88)' }]}>
        <View style={s.heroBadgeDot} />
        <Text style={s.heroBadgeTxt}>{isActive ? 'Available' : 'Unavailable'}</Text>
      </View>

      <View style={s.heroBottom}>
        <View style={s.heroTitleBlock}>
          {service?.category ? (
            <Text style={s.heroCat}>{typeof service.category === 'object' ? service.category.name : service.category}</Text>
          ) : null}
          <Text style={s.heroName} numberOfLines={3} adjustsFontSizeToFit minimumFontScale={0.7}>{service?.name}</Text>
          {service?.barangay && (
            <View style={s.heroLocRow}>
              <Ionicons name="location" size={12} color="rgba(255,255,255,0.8)" />
              <Text style={s.heroLoc} numberOfLines={1}>{service.barangay}, Opol</Text>
            </View>
          )}
        </View>
        {priceText ? (
          <View style={s.heroPriceBadge}>
            <Text style={s.heroPriceTxt}>{priceText}</Text>
          </View>
        ) : null}
      </View>
    </View>
  );
});

// ── Star row helper — used both in the rating pill and each review card ──
function StarRow({ rating, size = 12 }: { rating: number; size?: number }) {
  return (
    <View style={{ flexDirection: 'row', gap: 1 }}>
      {[1, 2, 3, 4, 5].map(i => (
        <Ionicons key={i} name={i <= Math.round(rating) ? 'star' : 'star-outline'} size={size} color={T.star} />
      ))}
    </View>
  );
}

const ReviewCard = memo(function ReviewCard({ r }: { r: any }) {
  return (
    <View style={s.reviewCard}>
      <View style={s.reviewCardHead}>
        <Text style={s.reviewName} numberOfLines={1}>
          {r.is_anonymous ? (r.anonymous_name ?? 'Anonymous Traveler') : (r.tourist_name ?? 'Tourist')}
        </Text>
        {r.created_at && (
          <Text style={s.reviewDate}>
            {new Date(r.created_at).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })}
          </Text>
        )}
      </View>
      <StarRow rating={r.rating ?? 0} />
      {r.comment ? <Text style={s.reviewComment}>{r.comment}</Text> : null}
    </View>
  );
});

export default function ServiceDetailScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const { id }  = useLocalSearchParams<{ id: string }>();

  const [service, setService] = useState<any>(null);
  const [loading, setLoading] = useState(true);
  const [error,   setError]   = useState(false);

  // True only while this screen is the one being shown (drives the photo slideshow).
  const [focused, setFocused] = useState(true);
  useFocusEffect(useCallback(() => {
    setFocused(true);
    return () => setFocused(false);
  }, []));

  // ── Reviews ──────────────────────────────────────────────────
  // Fetched separately from the main service load, via the dedicated
  // servicesApi.reviews(id) endpoint (ServiceApiController::reviews()) —
  // service.average_rating/review_count from show() are only the
  // lightweight aggregate, meant for badges/pills; the actual list of
  // individual reviews only ever comes from this second call, same
  // pattern already used for guide reviews and spot reviews elsewhere
  // in the app.
  const [reviews, setReviews]               = useState<any[]>([]);
  const [reviewsLoading, setReviewsLoading] = useState(true);
  const [reviewsMeta, setReviewsMeta]       = useState<{ average_rating: number | null; review_count: number }>({ average_rating: null, review_count: 0 });
  // Pagination — 10 reviews per page (ServiceApiController::reviews()).
  // reviewsLoadingMore is separate from reviewsLoading so tapping "Show
  // more" only spins the button itself, not the whole reviews section.
  const [reviewsPage, setReviewsPage]           = useState(1);
  const [reviewsHasMore, setReviewsHasMore]     = useState(false);
  const [reviewsLoadingMore, setReviewsLoadingMore] = useState(false);

  const goBack = useCallback(() => { router.back(); }, [router]);

  const scrollY = useRef(new Animated.Value(0)).current;
  const headerOpacity = scrollY.interpolate({ inputRange: [HERO_H - 100, HERO_H - 30], outputRange: [0, 1], extrapolate: 'clamp' });

  const load = useCallback(async () => {
    if (!id) return;
    try {
      const res = await servicesApi.show(id);
      setService(res.data?.data ?? res.data);
    } catch { setError(true); }
    finally { setLoading(false); }
  }, [id]);

  const loadReviews = useCallback(async (page: number = 1) => {
    if (!id) return;
    if (page === 1) setReviewsLoading(true);
    else setReviewsLoadingMore(true);
    try {
      const res = await servicesApi.reviews(id, page);
      const body = res.data ?? {};
      const pageItems = body.data ?? [];
      setReviews(prev => (page === 1 ? pageItems : [...prev, ...pageItems]));
      setReviewsMeta({
        average_rating: body.average_rating ?? null,
        review_count:   body.review_count ?? pageItems.length,
      });
      setReviewsPage(body.meta?.current_page ?? page);
      setReviewsHasMore((body.meta?.current_page ?? page) < (body.meta?.last_page ?? page));
    } catch {
      // Non-fatal — the service itself still displays fine without
      // reviews; just leave the section showing its empty state.
      if (page === 1) setReviews([]);
    } finally {
      setReviewsLoading(false);
      setReviewsLoadingMore(false);
    }
  }, [id]);

  const handleLoadMoreReviews = () => {
    if (reviewsLoadingMore || !reviewsHasMore) return;
    loadReviews(reviewsPage + 1);
  };

  useEffect(() => { load(); }, [load]);
  useEffect(() => { loadReviews(); }, [loadReviews]);

  if (loading) return <View style={s.center}><ActivityIndicator size="large" color={T.coral} /></View>;
  if (error || !service) return (
    <View style={s.center}>
      <Text style={{ fontSize: 52 }}>😕</Text>
      <Text style={s.errTitle}>Service not found</Text>
      <TouchableOpacity style={s.errBtn} onPress={() => router.back()}><Text style={s.errBtnTxt}>Go Back</Text></TouchableOpacity>
    </View>
  );

  const images: string[] = [];
  if (service.images?.length) {
    service.images.forEach((i: any) => { const url = i.url ?? i.image_url ?? i; if (typeof url === 'string') images.push(url); });
  }
  if (service.image_url && !images.includes(service.image_url)) images.unshift(service.image_url);

  const categoryName = typeof service.category === 'object' ? service.category?.name : service.category;
  const hasPhone     = !!service.contact_phone;
  const hasMap       = !!service.latitude && !!service.longitude;
  const isActive     = service.is_active !== false;
  const priceText    = getServicePrice(service);

  // Prefer the dedicated reviews endpoint's own average/count once loaded
  // (the actual source of truth for the list itself); fall back to the
  // lightweight aggregate already bundled with show() so the pill has a
  // number to show immediately, before the second request resolves.
  const displayAvgRating = reviewsMeta.average_rating ?? (service.average_rating ?? null);
  const displayReviewCount = reviewsLoading ? (service.review_count ?? 0) : reviewsMeta.review_count;

  // ── Get Route: opens in-app Mapbox map and auto-starts directions ──────────
  // Passes getRoute=true so the map screen skips the popup and fires
  // requestRoute() immediately using your existing Mapbox directions system.
  const handleGetRoute = () => {
    router.push(
      `/(tourist)/map?lat=${service.latitude}&lng=${service.longitude}&name=${encodeURIComponent(service.name)}&getRoute=true` as any
    );
  };

  return (
    <View style={s.root}>
      <StatusBar barStyle="light-content" />

      <Animated.View style={[s.stickyHeader, { paddingTop: insets.top, opacity: headerOpacity }]}>
        <LinearGradient colors={[T.coral, T.coralDk]} style={StyleSheet.absoluteFillObject} />
        <TouchableOpacity style={s.stickyBack} onPress={goBack}>
          <Ionicons name="arrow-back" size={20} color={T.white} />
        </TouchableOpacity>
        <Text style={s.stickyTitle} numberOfLines={1}>{service.name}</Text>
        <View style={{ width: 42 }} />
      </Animated.View>

      <Animated.ScrollView
        showsVerticalScrollIndicator={false}
        onScroll={Animated.event([{ nativeEvent: { contentOffset: { y: scrollY } } }], { useNativeDriver: true })}
        scrollEventThrottle={16}
        contentContainerStyle={{ paddingBottom: 60 }}
      >
        <ServiceImageHero images={images} service={service} onBack={goBack} insetTop={insets.top} scrollY={scrollY} focused={focused} priceText={priceText} />

        <View style={s.content}>
          <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginBottom: 16 }} contentContainerStyle={{ gap: 8 }}>
            {/* Rating pill — same aggregate ServiceApiController::format()
                already computes for every service; only shown once there's
                at least one real review, since Number(null) > 0 is false
                and 0 reviews shouldn't render an empty-looking pill. */}
            {Number(displayAvgRating) > 0 && (
              <View style={[s.pill, { backgroundColor: T.star + '18' }]}>
                <Ionicons name="star" size={12} color={T.star} />
                <Text style={[s.pillTxt, { color: '#92660a' }]}>
                  {Number(displayAvgRating).toFixed(1)} ({displayReviewCount})
                </Text>
              </View>
            )}
            {priceText ? (
              <View style={[s.pill, { backgroundColor: T.coral + '15' }]}>
                <Ionicons name="pricetag-outline" size={12} color={T.coral} />
                <Text style={[s.pillTxt, { color: T.coral }]}>{priceText}</Text>
              </View>
            ) : null}
            {categoryName && (
              <View style={[s.pill, { backgroundColor: '#e0f2fe' }]}>
                <Ionicons name="grid-outline" size={12} color="#0284c7" />
                <Text style={[s.pillTxt, { color: '#0284c7' }]}>{categoryName}</Text>
              </View>
            )}
            <View style={[s.pill, { backgroundColor: isActive ? T.success + '15' : T.danger + '12' }]}>
              <Ionicons name="checkmark-circle-outline" size={12} color={isActive ? T.success : T.danger} />
              <Text style={[s.pillTxt, { color: isActive ? T.success : T.danger }]}>
                {isActive ? 'Available' : 'Currently Unavailable'}
              </Text>
            </View>
          </ScrollView>

          {!isActive && service.available_until && (
            <View style={s.unavailNotice}>
              <Ionicons name="time-outline" size={14} color={T.coral} />
              <Text style={s.unavailNoticeTxt}>
                Available again on {new Date(service.available_until).toLocaleDateString('en-PH', { month: 'long', day: 'numeric', year: 'numeric' })}
              </Text>
            </View>
          )}

          <View style={s.actionRow}>
            {hasMap && (
              <TouchableOpacity style={s.actionBtn} onPress={handleGetRoute} activeOpacity={0.85}>
                <LinearGradient colors={[T.coral, T.coralDk]} style={s.actionBtnInner} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                  <Ionicons name="navigate" size={17} color={T.white} />
                  <Text style={s.actionBtnTxt}>Get Route</Text>
                </LinearGradient>
              </TouchableOpacity>
            )}
            {hasPhone && (
              <TouchableOpacity style={s.actionBtnOutline} onPress={() => Linking.openURL(`tel:${service.contact_phone}`)} activeOpacity={0.85}>
                <Ionicons name="call-outline" size={17} color={T.coral} />
                <Text style={s.actionBtnOutlineTxt}>Call</Text>
              </TouchableOpacity>
            )}
          </View>

          <View style={s.divider} />

          {service.description ? (
            <View style={s.section}>
              <Text style={s.sectionTitle}>About this Service</Text>
              <Text style={s.description}>{service.description}</Text>
            </View>
          ) : null}

          <View style={s.detailCard}>
            <Text style={s.detailCardTitle}>📋 Details</Text>
            {[
              { icon: 'pricetag-outline', label: 'Price',    value: priceText },
              { icon: 'grid-outline',     label: 'Category', value: categoryName },
              { icon: 'resize-outline',   label: 'Unit',     value: service.unit },
              { icon: 'location-outline', label: 'Location', value: service.barangay ? `${service.barangay}, Opol` : null },
              { icon: 'person-outline',   label: 'Contact',  value: service.contact_person },
              { icon: 'call-outline',     label: 'Phone',    value: service.contact_phone },
              { icon: 'mail-outline',     label: 'Email',    value: service.contact_email },
              { icon: 'globe-outline',    label: 'Website',  value: service.website },
            ].filter(d => d.value).map(d => (
              <View key={d.label} style={s.detailRow}>
                <View style={s.detailIcon}><Ionicons name={d.icon as any} size={15} color={T.coral} /></View>
                <View style={{ flex: 1 }}>
                  <Text style={s.detailLabel}>{d.label}</Text>
                  <Text style={s.detailValue}>{d.value}</Text>
                </View>
              </View>
            ))}
          </View>

          {/* ── Reviews ──────────────────────────────────────────
               Backed by servicesApi.reviews(id) — ServiceApiController::
               reviews() already handles the anonymous-name/real-name
               choice server-side (same rule as spot and guide reviews),
               so this just renders whatever tourist_name/anonymous_name
               it's given without re-deriving anonymity here. */}
          <View style={s.section}>
            <View style={s.reviewsHeadRow}>
              <Text style={s.sectionTitle}>⭐ Reviews</Text>
              {displayReviewCount > 0 && (
                <View style={s.reviewsSummary}>
                  <StarRow rating={Number(displayAvgRating) || 0} size={13} />
                  <Text style={s.reviewsSummaryTxt}>
                    {Number(displayAvgRating).toFixed(1)} · {displayReviewCount} review{displayReviewCount !== 1 ? 's' : ''}
                  </Text>
                </View>
              )}
            </View>

            {reviewsLoading ? (
              <View style={{ paddingVertical: 24, alignItems: 'center' }}>
                <ActivityIndicator size="small" color={T.coral} />
              </View>
            ) : reviews.length === 0 ? (
              <View style={s.reviewsEmpty}>
                <Ionicons name="chatbubble-ellipses-outline" size={26} color={T.ink3} />
                <Text style={s.reviewsEmptyTxt}>No reviews yet</Text>
                <Text style={s.reviewsEmptySub}>Be the first to book and share your experience.</Text>
              </View>
            ) : (
              <View style={{ gap: 10 }}>
                {reviews.map((r: any) => <ReviewCard key={r.id} r={r} />)}
                {reviewsHasMore && (
                  <TouchableOpacity
                    style={s.showMoreBtn}
                    onPress={handleLoadMoreReviews}
                    disabled={reviewsLoadingMore}
                    activeOpacity={0.8}
                  >
                    {reviewsLoadingMore
                      ? <ActivityIndicator size="small" color={T.coral} />
                      : <Text style={s.showMoreBtnTxt}>Show more reviews</Text>
                    }
                  </TouchableOpacity>
                )}
              </View>
            )}
          </View>
        </View>
      </Animated.ScrollView>
    </View>
  );
}

const ih = StyleSheet.create({
  dots:          { position: 'absolute', bottom: 40, right: 16, flexDirection: 'column', gap: 5 },
  dot:           { width: 3, height: 3, borderRadius: 2, backgroundColor: 'rgba(255,255,255,0.3)' },
  dotActive:     { height: 18, backgroundColor: T.coral },
  progressTrack: { position: 'absolute', bottom: 28, left: 0, right: 0, height: 2, backgroundColor: 'rgba(255,255,255,0.1)', overflow: 'hidden' },
  progressBar:   { width: '100%', height: 2, backgroundColor: T.coral, opacity: 0.85 },
  counterPill:   { position: 'absolute', right: 14, flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(0,0,0,0.45)', borderRadius: 999, paddingHorizontal: 9, paddingVertical: 5 },
  counterTxt:    { color: 'rgba(255,255,255,0.9)', fontSize: 11, fontWeight: '700' },
});

const s = StyleSheet.create({
  root:   { flex: 1, backgroundColor: T.bg },
  center: { flex: 1, justifyContent: 'center', alignItems: 'center', gap: 10 },
  errTitle: { fontSize: 18, fontWeight: '700', color: T.ink },
  errBtn:   { marginTop: 12, backgroundColor: T.coral, borderRadius: 999, paddingHorizontal: 28, paddingVertical: 11 },
  errBtnTxt:{ color: T.white, fontWeight: '700', fontSize: 14 },
  stickyHeader: { position: 'absolute', top: 0, left: 0, right: 0, zIndex: 99, flexDirection: 'row', alignItems: 'center', paddingHorizontal: 16, paddingBottom: 12 },
  stickyBack:   { width: 42, height: 42, borderRadius: 21, justifyContent: 'center', alignItems: 'center' },
  stickyTitle:  { flex: 1, color: T.white, fontWeight: '800', fontSize: 15, textAlign: 'center' },
  heroBack:       { position: 'absolute', left: 16, zIndex: 10 },
  heroBackCircle: { width: 40, height: 40, borderRadius: 20, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'center', alignItems: 'center' },
  heroBadge:      { position: 'absolute', right: 16, zIndex: 10, flexDirection: 'row', alignItems: 'center', gap: 5, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 5 },
  heroBadgeDot:   { width: 5, height: 5, borderRadius: 3, backgroundColor: T.white },
  heroBadgeTxt:   { color: T.white, fontSize: 11, fontWeight: '700' },
  heroBottom:      { position: 'absolute', bottom: 0, left: 0, right: 0, flexDirection: 'row', alignItems: 'flex-end', paddingHorizontal: 16, paddingBottom: 36, gap: 10 },
  heroTitleBlock:  { flex: 1 },
  heroCat:         { fontSize: 10, fontWeight: '700', color: 'rgba(255,255,255,0.72)', textTransform: 'uppercase', letterSpacing: 0.6, marginBottom: 5 },
  heroName:        { color: T.white, fontWeight: '800', fontSize: 26, lineHeight: 32, textShadowColor: 'rgba(0,0,0,0.6)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 6, marginBottom: 5 },
  heroLocRow:      { flexDirection: 'row', alignItems: 'center', gap: 4 },
  heroLoc:         { color: 'rgba(255,255,255,0.8)', fontSize: 12 },
  heroPriceBadge:  { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(0,0,0,0.55)', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6, marginBottom: 4 },
  heroPriceTxt:    { color: T.white, fontWeight: '800', fontSize: 14 },
  content:     { backgroundColor: T.bg, borderTopLeftRadius: 28, borderTopRightRadius: 28, marginTop: -20, paddingHorizontal: 16, paddingTop: 20 },
  pill:    { flexDirection: 'row', alignItems: 'center', gap: 5, backgroundColor: T.coral + '12', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 5 },
  pillTxt: { color: T.coral, fontSize: 11, fontWeight: '700' },
  unavailNotice:    { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: T.coral + '12', borderRadius: 12, padding: 12, marginBottom: 16 },
  unavailNoticeTxt: { flex: 1, fontSize: 13, color: T.coral, fontWeight: '600' },
  actionRow:           { flexDirection: 'row', gap: 10, marginBottom: 4, flexWrap: 'wrap' },
  actionBtn:           { flex: 1, borderRadius: 14, overflow: 'hidden', minWidth: 120 },
  actionBtnInner:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 13 },
  actionBtnTxt:        { color: T.white, fontWeight: '700', fontSize: 13 },
  actionBtnOutline:    { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 16, paddingVertical: 13, borderRadius: 14, borderWidth: 1.5, borderColor: T.coral + '60' },
  actionBtnOutlineTxt: { color: T.coral, fontWeight: '700', fontSize: 13 },
  divider:      { height: 1, backgroundColor: T.border, marginVertical: 20 },
  section:      { marginBottom: 24 },
  sectionTitle: { fontSize: 17, fontWeight: '800', color: T.ink, marginBottom: 10 },
  description:  { color: T.ink2, fontSize: 14, lineHeight: 23 },
  detailCard:      { backgroundColor: T.white, borderRadius: 18, padding: 16, marginBottom: 24, gap: 14, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 10, elevation: 3 },
  detailCardTitle: { fontSize: 14, fontWeight: '700', color: T.ink, marginBottom: 4 },
  detailRow:       { flexDirection: 'row', alignItems: 'flex-start', gap: 12 },
  detailIcon:      { width: 36, height: 36, borderRadius: 10, backgroundColor: T.coral + '12', justifyContent: 'center', alignItems: 'center', flexShrink: 0 },
  detailLabel:     { color: T.ink3, fontSize: 11, fontWeight: '600', marginBottom: 2, textTransform: 'uppercase', letterSpacing: 0.4 },
  detailValue:     { color: T.ink, fontSize: 13, fontWeight: '600', marginTop: 1 },

  // ── Reviews ──────────────────────────────────────────────────
  reviewsHeadRow:     { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 },
  reviewsSummary:     { flexDirection: 'row', alignItems: 'center', gap: 6 },
  reviewsSummaryTxt:  { fontSize: 12, fontWeight: '700', color: T.ink2 },
  reviewsEmpty:       { alignItems: 'center', gap: 6, backgroundColor: T.white, borderRadius: 16, paddingVertical: 28, paddingHorizontal: 16 },
  reviewsEmptyTxt:    { fontSize: 14, fontWeight: '700', color: T.ink },
  reviewsEmptySub:    { fontSize: 12, color: T.ink3, textAlign: 'center', lineHeight: 18 },
  reviewCard:         { backgroundColor: T.white, borderRadius: 14, padding: 14, gap: 6, shadowColor: '#000', shadowOffset: { width: 0, height: 1 }, shadowOpacity: 0.05, shadowRadius: 6, elevation: 2 },
  reviewCardHead:     { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  reviewName:         { fontSize: 13, fontWeight: '700', color: T.ink, flex: 1, marginRight: 8 },
  reviewDate:         { fontSize: 11, color: T.ink3 },
  reviewComment:      { fontSize: 13, color: T.ink2, lineHeight: 19, marginTop: 2 },
  showMoreBtn:         { alignItems: 'center', justifyContent: 'center', paddingVertical: 13, borderRadius: 14, borderWidth: 1.5, borderColor: T.coral + '40', marginTop: 4 },
  showMoreBtnTxt:      { color: T.coral, fontWeight: '700', fontSize: 13 },
});