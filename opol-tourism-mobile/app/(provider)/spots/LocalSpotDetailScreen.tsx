import React, { useEffect, useState, useRef, useMemo, useCallback, memo } from 'react';
import {
  View, Text, StyleSheet, ScrollView, TouchableOpacity,
  ActivityIndicator, Linking, Dimensions, Animated, FlatList,
  StatusBar,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useLocalSearchParams } from 'expo-router';
import { spotsApi } from '../../../src/services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../src/constants/theme';

// Provider app: coral instead of the guide colours these screens were copied from.
const GRAD = ['#e85d4f', '#c73e2f'] as const;
const DARK = '#c73e2f';

const { width: SW, height: SH } = Dimensions.get('window');
const HERO_H = SH * 0.48;

function StarRating({ rating, size = 14 }: { rating: number; size?: number }) {
  return (
    <View style={{ flexDirection: 'row', gap: 2 }}>
      {[1, 2, 3, 4, 5].map(i => (
        <Ionicons
          key={i}
          name={i <= rating ? 'star' : 'star-outline'}
          size={size}
          color={i <= rating ? '#fbbf24' : COLORS.border}
        />
      ))}
    </View>
  );
}

// ── Swipeable image hero ──────────────────────────────────────
const SpotImageHero = memo(function SpotImageHero({
  images, spot, onBack, insetTop, scrollY,
}: {
  images: string[]; spot: any; onBack: () => void;
  insetTop: number; scrollY: Animated.Value;
}) {
  const flatRef = useRef<FlatList>(null);
  const timer   = useRef<ReturnType<typeof setInterval> | null>(null);
  const curr    = useRef(0);
  const [dot, setDot] = useState(0);
  const progress = useRef(new Animated.Value(0)).current;
  const animRef  = useRef<Animated.CompositeAnimation | null>(null);

  const startProgress = () => {
    progress.setValue(0);
    animRef.current = Animated.timing(progress, { toValue: 1, duration: 4000, useNativeDriver: false });
    animRef.current.start();
  };

  useEffect(() => {
    if (!images.length) return;
    curr.current = 0;
    setDot(0);
    startProgress();
    if (images.length <= 1) return () => { if (animRef.current) animRef.current.stop(); };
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
  }, [images]);

  const onScroll = (e: any) => {
    const idx = Math.round(e.nativeEvent.contentOffset.x / SW);
    if (idx !== curr.current) { curr.current = idx; setDot(idx); startProgress(); }
  };

  const heroScale = scrollY.interpolate({ inputRange: [-100, 0], outputRange: [1.1, 1], extrapolate: 'clamp' });
  const rating    = Number(spot?.average_rating ?? 0);

  return (
    <View style={{ height: HERO_H, overflow: 'hidden' }}>
      <Animated.View style={[StyleSheet.absoluteFillObject, { transform: [{ scale: heroScale }] }]}>
        {images.length > 0 ? (
          <>
            <FlatList
              ref={flatRef}
              data={images}
              horizontal
              pagingEnabled
              showsHorizontalScrollIndicator={false}
              onMomentumScrollEnd={onScroll}
              keyExtractor={(_, i) => `img-${i}`}
              getItemLayout={(_, index) => ({ length: SW, offset: SW * index, index })}
              initialNumToRender={1}
              maxToRenderPerBatch={2}
              windowSize={3}
              renderItem={({ item, index }) => (
                <View style={{ width: SW, height: HERO_H }}>
                  <Image
                    source={{ uri: item }}
                    style={StyleSheet.absoluteFillObject}
                    contentFit="cover"
                    cachePolicy="memory-disk"
                    priority={index === 0 ? 'high' : 'normal'}
                    transition={300}
                  />
                  <LinearGradient
                    colors={['rgba(0,0,0,0)', 'rgba(0,0,0,0.15)', 'rgba(0,0,0,0.75)']}
                    locations={[0, 0.45, 1]}
                    style={StyleSheet.absoluteFillObject}
                  />
                </View>
              )}
            />
            {images.length > 1 && (
              <>
                <View style={ih.dots}>
                  {images.map((_, i) => <View key={i} style={[ih.dot, i === dot && ih.dotActive]} />)}
                </View>
                <View style={ih.progressTrack}>
                  <Animated.View style={[ih.progressBar, {
                    width: progress.interpolate({ inputRange: [0, 1], outputRange: ['0%', '100%'] }),
                  }]} />
                </View>
                <View style={[ih.counterPill, { top: insetTop + 10 }]}>
                  <Ionicons name="images-outline" size={11} color="rgba(255,255,255,0.85)" />
                  <Text style={ih.counterTxt}>{dot + 1} / {images.length}</Text>
                </View>
              </>
            )}
          </>
        ) : (
          <LinearGradient colors={GRAD} style={StyleSheet.absoluteFillObject}>
            <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}>
              <Text style={{ fontSize: 72 }}>🏖️</Text>
            </View>
          </LinearGradient>
        )}
      </Animated.View>

      {/* Back button */}
      <TouchableOpacity style={[s.heroBack, { top: insetTop + 10 }]} onPress={onBack} activeOpacity={0.85}>
        <View style={s.heroBackCircle}>
          <Ionicons name="arrow-back" size={20} color="#fff" />
        </View>
      </TouchableOpacity>

      {/* Bottom title block */}
      <View style={s.heroBottom}>
        <View style={s.heroTitleBlock}>
          <Text style={s.heroName} numberOfLines={3} adjustsFontSizeToFit minimumFontScale={0.7}>
            {spot?.name}
          </Text>
          {spot?.barangay && (
            <View style={s.heroLocRow}>
              <Ionicons name="location" size={12} color="rgba(255,255,255,0.8)" />
              <Text style={s.heroLoc} numberOfLines={1}>{spot.barangay}, Opol</Text>
            </View>
          )}
        </View>
        {rating > 0 && (
          <View style={s.heroBadge}>
            <Ionicons name="star" size={13} color="#fbbf24" />
            <Text style={s.heroBadgeTxt}>{rating.toFixed(1)}</Text>
          </View>
        )}
      </View>
    </View>
  );
});

export default function LocalSpotDetailScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const { id, from } = useLocalSearchParams<{ id: string; from?: string }>();

  const cameFromMap = from === 'map';

  const [spot, setSpot]       = useState<any>(null);
  const [reviews, setReviews] = useState<any[]>([]);
  const [nearby, setNearby]   = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError]     = useState(false);

  const scrollY = useRef(new Animated.Value(0)).current;

  const headerOpacity = scrollY.interpolate({
    inputRange: [HERO_H - 100, HERO_H - 30],
    outputRange: [0, 1],
    extrapolate: 'clamp',
  });

  useEffect(() => {
    if (!id) return;
    let cancelled = false;   // a reply for a spot you've already left (or swapped) is dropped
    setLoading(true); setError(false);
    spotsApi.show(id)
      .then(r => {
        if (cancelled) return;
        const spotData = r.data?.spot ?? r.data?.data ?? r.data;
        setSpot(spotData);
        setReviews(r.data?.reviews ?? []);
        setNearby(r.data?.nearby ?? []);
      })
      .catch(() => { if (!cancelled) setError(true); })
      .finally(() => { if (!cancelled) setLoading(false); });
    return () => { cancelled = true; };
  }, [id]);

  // Built once per spot. It used to be rebuilt on every render, which handed the hero a new array each time
  // (re-rendering it and restarting its slideshow timer).
  const images = useMemo<string[]>(() => {
    if (!spot) return [];
    const list: string[] = spot.images?.map((i: any) => i.url ?? i.image_url ?? i).filter((i: any) => typeof i === 'string') ?? [];
    if (spot.image_url && !list.includes(spot.image_url)) list.unshift(spot.image_url);
    return list;
  }, [spot]);

  const handleBack = useCallback(() => router.back(), [router]);

  // FIX: was pushing to "/(guide)/map" — wrong app. This screen lives in
  // the provider app, so it needs to navigate within (provider).
  const handleViewOnMap = () => {
    if (cameFromMap) {
      router.back();
    } else if (spot?.latitude && spot?.longitude) {
      router.push(
        `/(provider)/map?lat=${spot.latitude}&lng=${spot.longitude}&name=${encodeURIComponent(spot.name)}` as any
      );
    }
  };

  const renderHours = () => {
    if (!spot?.operating_hours) return null;
    try {
      const days    = typeof spot.operating_hours === 'string' ? JSON.parse(spot.operating_hours) : spot.operating_hours;
      const entries = Object.entries(days).filter(([_, v]) => v != null && v !== '');
      if (!entries.length) return <Text style={s.detailValue}>Not specified</Text>;
      return entries.map(([day, hours]: any) => (
        <Text key={day} style={s.detailValue}>
          {day.charAt(0).toUpperCase() + day.slice(1)}: {hours}
        </Text>
      ));
    } catch { return <Text style={s.detailValue}>{String(spot.operating_hours)}</Text>; }
  };

  if (loading) return (
    <View style={s.center}><ActivityIndicator size="large" color={DARK} /></View>
  );

  if (error || !spot) return (
    <View style={s.center}>
      <Text style={{ fontSize: 52 }}>😕</Text>
      <Text style={s.errTitle}>Spot not found</Text>
      <TouchableOpacity style={s.errBtn} onPress={handleBack}>
        <Text style={s.errBtnTxt}>Go Back</Text>
      </TouchableOpacity>
    </View>
  );

  const rating   = Number(spot.average_rating ?? 0);
  const hasFee   = Number(spot.entrance_fee ?? 0) > 0;
  const hasPhone = !!spot.contact_phone;
  const hasGPS   = !!spot.latitude && !!spot.longitude;
  const category = typeof spot.category === 'object' ? spot.category?.name : spot.category;

  const mapBtnLabel = cameFromMap ? 'Back to Map' : 'View on Map';
  const mapBtnIcon  = cameFromMap ? 'arrow-back' : 'map';

  return (
    <View style={s.root}>
      <StatusBar barStyle="light-content" />

      {/* Sticky Header */}
      <Animated.View style={[s.stickyHeader, { paddingTop: insets.top, opacity: headerOpacity }]}>
        <LinearGradient colors={GRAD} style={StyleSheet.absoluteFillObject} />
        <TouchableOpacity style={s.stickyBack} onPress={handleBack}>
          <Ionicons name="arrow-back" size={20} color="#fff" />
        </TouchableOpacity>
        <Text style={s.stickyTitle} numberOfLines={1}>{spot.name}</Text>
        <View style={{ width: 42 }} />
      </Animated.View>

      <Animated.ScrollView
        showsVerticalScrollIndicator={false}
        onScroll={Animated.event([{ nativeEvent: { contentOffset: { y: scrollY } } }], { useNativeDriver: true })}
        scrollEventThrottle={16}
      >
        {/* Swipeable hero */}
        <SpotImageHero
          images={images}
          spot={spot}
          onBack={handleBack}
          insetTop={insets.top}
          scrollY={scrollY}
        />

        <View style={s.content}>

          {/* Quick info pills */}
          <ScrollView horizontal showsHorizontalScrollIndicator={false}
            style={{ marginBottom: 16 }} contentContainerStyle={{ gap: 8 }}>
            {category && (
              <View style={s.pill}>
                <Ionicons name="pricetag-outline" size={12} color={DARK} />
                <Text style={s.pillTxt}>{category}</Text>
              </View>
            )}
            {hasFee && (
              <View style={[s.pill, { backgroundColor: COLORS.success + '15' }]}>
                <Ionicons name="ticket-outline" size={12} color={COLORS.success} />
                <Text style={[s.pillTxt, { color: COLORS.success }]}>₱{spot.entrance_fee} entrance</Text>
              </View>
            )}
            {(spot.total_visits ?? 0) > 0 && (
              <View style={[s.pill, { backgroundColor: '#e0f2fe' }]}>
                <Ionicons name="eye-outline" size={12} color="#0284c7" />
                <Text style={[s.pillTxt, { color: '#0284c7' }]}>{spot.total_visits} visits</Text>
              </View>
            )}
          </ScrollView>

          {/* Action buttons */}
          <View style={s.actionRow}>
            {hasGPS && (
              <TouchableOpacity style={s.actionBtn} onPress={handleViewOnMap} activeOpacity={0.85}>
                <LinearGradient colors={GRAD} style={s.actionBtnInner}
                  start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                  <Ionicons name={mapBtnIcon as any} size={17} color="#fff" />
                  <Text style={s.actionBtnTxt}>{mapBtnLabel}</Text>
                </LinearGradient>
              </TouchableOpacity>
            )}
            {hasPhone && (
              <TouchableOpacity style={s.actionBtnOutline}
                onPress={() => Linking.openURL(`tel:${spot.contact_phone}`)} activeOpacity={0.85}>
                <Ionicons name="call-outline" size={17} color={DARK} />
                <Text style={s.actionBtnOutlineTxt}>Call</Text>
              </TouchableOpacity>
            )}
          </View>

          <View style={s.divider} />

          {/* About */}
          {spot.description ? (
            <View style={s.section}>
              <Text style={s.sectionTitle}>About</Text>
              <Text style={s.description}>{spot.description}</Text>
            </View>
          ) : null}

          {/* Details card */}
          {(hasFee || spot.operating_hours || hasPhone || spot.contact_email) && (
            <View style={s.detailCard}>
              <Text style={s.detailCardTitle}>📋 Details</Text>
              {hasFee && (
                <View style={s.detailRow}>
                  <View style={s.detailIcon}><Ionicons name="ticket-outline" size={15} color={DARK} /></View>
                  <View>
                    <Text style={s.detailLabel}>Entrance Fee</Text>
                    <Text style={s.detailValue}>₱{spot.entrance_fee}</Text>
                  </View>
                </View>
              )}
              {spot.operating_hours && (
                <View style={s.detailRow}>
                  <View style={s.detailIcon}><Ionicons name="time-outline" size={15} color={DARK} /></View>
                  <View style={{ flex: 1 }}>
                    <Text style={s.detailLabel}>Operating Hours</Text>
                    {renderHours()}
                  </View>
                </View>
              )}
              {hasPhone && (
                <View style={s.detailRow}>
                  <View style={s.detailIcon}><Ionicons name="call-outline" size={15} color={DARK} /></View>
                  <View>
                    <Text style={s.detailLabel}>Contact</Text>
                    <TouchableOpacity onPress={() => Linking.openURL(`tel:${spot.contact_phone}`)}>
                      <Text style={[s.detailValue, { color: DARK }]}>{spot.contact_phone}</Text>
                    </TouchableOpacity>
                  </View>
                </View>
              )}
              {spot.contact_email && (
                <View style={s.detailRow}>
                  <View style={s.detailIcon}><Ionicons name="mail-outline" size={15} color={DARK} /></View>
                  <View>
                    <Text style={s.detailLabel}>Email</Text>
                    <Text style={s.detailValue}>{spot.contact_email}</Text>
                  </View>
                </View>
              )}
            </View>
          )}

          {/* Amenities */}
          {spot.amenities?.length > 0 && (
            <View style={s.section}>
              <Text style={s.sectionTitle}>🏖️ Amenities</Text>
              <View style={s.tagRow}>
                {spot.amenities.map((a: any, i: number) => (
                  <View key={i} style={s.tag}>
                    <Ionicons name="checkmark" size={11} color={DARK} />
                    <Text style={s.tagTxt}>{typeof a === 'object' ? a.name : a}</Text>
                  </View>
                ))}
              </View>
            </View>
          )}

          {/* Activities */}
          {spot.activities?.length > 0 && (
            <View style={s.section}>
              <Text style={s.sectionTitle}>🎯 Activities</Text>
              <View style={s.tagRow}>
                {spot.activities.map((a: any, i: number) => (
                  <View key={i} style={[s.tag, { backgroundColor: DARK + '12' }]}>
                    <Text style={[s.tagTxt, { color: DARK }]}>{typeof a === 'object' ? a.name : a}</Text>
                  </View>
                ))}
              </View>
            </View>
          )}

          {/* Nearby */}
          {nearby.length > 0 && (
            <View style={s.section}>
              <Text style={s.sectionTitle}>📍 Nearby Spots</Text>
              {nearby.map((n: any, i: number) => (
                <TouchableOpacity
                  key={i} style={s.nearbyCard}
                  // FIX: was "/(guide)/spots/${n.id}" — wrong app, and wrong
                  // param style (path segment instead of query param). This
                  // screen only accepts "id" as a query param since it's a
                  // static filename, not a [id].tsx dynamic route.
                  onPress={() => router.push(`/(provider)/spots/LocalSpotDetailScreen?id=${n.id}` as any)}
                  activeOpacity={0.85}
                >
                  {n.image_url
                    ? <Image source={{ uri: n.image_url }} style={s.nearbyImg} contentFit="cover" cachePolicy="memory-disk" />
                    : <View style={[s.nearbyImg, { backgroundColor: DARK + '15', justifyContent: 'center', alignItems: 'center' }]}>
                        <Text style={{ fontSize: 22 }}>🏖️</Text>
                      </View>
                  }
                  <View style={{ flex: 1 }}>
                    <Text style={s.nearbyName} numberOfLines={1}>{n.name}</Text>
                    <Text style={s.nearbyLoc}>{n.barangay}</Text>
                    {Number(n.average_rating) > 0 && (
                      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 3, marginTop: 2 }}>
                        <Ionicons name="star" size={10} color="#fbbf24" />
                        <Text style={{ fontSize: 11, color: COLORS.textMuted, fontWeight: '600' }}>
                          {Number(n.average_rating).toFixed(1)}
                        </Text>
                      </View>
                    )}
                  </View>
                  <Ionicons name="chevron-forward" size={16} color={COLORS.textMuted} />
                </TouchableOpacity>
              ))}
            </View>
          )}

          {/* Reviews — read-only for guides */}
          <View style={s.section}>
            <View style={s.sectionRow}>
              <Text style={s.sectionTitle}>
                💬 Reviews
                {reviews.length > 0 && (
                  <Text style={{ color: COLORS.textMuted, fontWeight: '500', fontSize: 14 }}> ({reviews.length})</Text>
                )}
              </Text>
              {rating > 0 && (
                <View style={s.ratingPill}>
                  <Ionicons name="star" size={12} color="#fbbf24" />
                  <Text style={s.ratingPillTxt}>{rating.toFixed(1)}</Text>
                </View>
              )}
            </View>

            {reviews.length === 0 ? (
              <View style={s.noReviews}>
                <Text style={{ fontSize: 36 }}>💬</Text>
                <Text style={s.noReviewsTxt}>No reviews yet</Text>
                <Text style={s.noReviewsSub}>Tourists who visit can leave reviews here.</Text>
              </View>
            ) : (
              reviews.slice(0, 5).map((r: any, i: number) => (
                <View key={i} style={s.reviewCard}>
                  <View style={s.reviewHeader}>
                    <View style={s.avatar}>
                      <Text style={s.avatarTxt}>{(r.user_name ?? 'A')[0].toUpperCase()}</Text>
                    </View>
                    <View style={{ flex: 1 }}>
                      <Text style={s.reviewerName}>{r.user_name ?? 'Anonymous'}</Text>
                      <StarRating rating={r.rating ?? 0} size={13} />
                    </View>
                    {r.created_at && (
                      <Text style={s.reviewDate}>
                        {new Date(r.created_at).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' })}
                      </Text>
                    )}
                  </View>
                  {r.comment && <Text style={s.reviewComment}>{r.comment}</Text>}
                </View>
              ))
            )}
          </View>

          <View style={{ height: insets.bottom + 40 }} />
        </View>
      </Animated.ScrollView>
    </View>
  );
}

const ih = StyleSheet.create({
  dots:          { position: 'absolute', bottom: 40, right: 16, flexDirection: 'column', gap: 5 },
  dot:           { width: 3, height: 3, borderRadius: 2, backgroundColor: 'rgba(255,255,255,0.3)' },
  dotActive:     { height: 18, backgroundColor: DARK },
  progressTrack: { position: 'absolute', bottom: 28, left: 0, right: 0, height: 2, backgroundColor: 'rgba(255,255,255,0.1)' },
  progressBar:   { height: 2, backgroundColor: DARK, opacity: 0.85 },
  counterPill:   { position: 'absolute', right: 14, flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(0,0,0,0.45)', borderRadius: 999, paddingHorizontal: 9, paddingVertical: 5 },
  counterTxt:    { color: 'rgba(255,255,255,0.9)', fontSize: 11, fontWeight: '700' },
});

const s = StyleSheet.create({
  root:    { flex: 1, backgroundColor: '#f5f0eb' },
  center:  { flex: 1, justifyContent: 'center', alignItems: 'center', gap: 10 },
  errTitle:{ fontSize: 18, fontWeight: '700', color: COLORS.text },
  errBtn:  { marginTop: 12, backgroundColor: DARK, borderRadius: 999, paddingHorizontal: 28, paddingVertical: 11 },
  errBtnTxt:{ color: '#fff', fontWeight: '700', fontSize: 14 },

  stickyHeader:   { position: 'absolute', top: 0, left: 0, right: 0, zIndex: 99, flexDirection: 'row', alignItems: 'center', paddingHorizontal: 16, paddingBottom: 12 },
  stickyBack:     { width: 42, height: 42, borderRadius: 21, justifyContent: 'center', alignItems: 'center' },
  stickyTitle:    { flex: 1, color: '#fff', fontWeight: '800', fontSize: 15, textAlign: 'center' },

  heroBack:       { position: 'absolute', left: 16, zIndex: 10 },
  heroBackCircle: { width: 40, height: 40, borderRadius: 20, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'center', alignItems: 'center' },

  heroBottom:     { position: 'absolute', bottom: 0, left: 0, right: 0, flexDirection: 'row', alignItems: 'flex-end', paddingHorizontal: 16, paddingBottom: 36, gap: 10 },
  heroTitleBlock: { flex: 1 },
  heroName:       { color: '#fff', fontWeight: '800', fontSize: 28, lineHeight: 34, textShadowColor: 'rgba(0,0,0,0.6)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 6 },
  heroLocRow:     { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 4 },
  heroLoc:        { color: 'rgba(255,255,255,0.8)', fontSize: 12 },
  heroBadge:      { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(0,0,0,0.55)', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6, marginBottom: 4 },
  heroBadgeTxt:   { color: '#fff', fontWeight: '800', fontSize: 14 },

  content:        { backgroundColor: '#f5f0eb', borderTopLeftRadius: 28, borderTopRightRadius: 28, marginTop: -20, paddingHorizontal: 16, paddingTop: 20 },

  pill:           { flexDirection: 'row', alignItems: 'center', gap: 5, backgroundColor: DARK + '12', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 5 },
  pillTxt:        { color: DARK, fontSize: 11, fontWeight: '700' },

  actionRow:          { flexDirection: 'row', gap: 10, marginBottom: 4 },
  actionBtn:          { flex: 1, borderRadius: 14, overflow: 'hidden' },
  actionBtnInner:     { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 13 },
  actionBtnTxt:       { color: '#fff', fontWeight: '700', fontSize: 13 },
  actionBtnOutline:   { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 22, paddingVertical: 13, borderRadius: 14, borderWidth: 1.5, borderColor: DARK + '60' },
  actionBtnOutlineTxt:{ color: DARK, fontWeight: '700', fontSize: 13 },

  divider:        { height: 1, backgroundColor: COLORS.border, marginVertical: 20 },
  section:        { marginBottom: 24 },
  sectionTitle:   { fontSize: 17, fontWeight: '800', color: COLORS.text, marginBottom: 12 },
  sectionRow:     { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 12 },
  description:    { color: COLORS.text, fontSize: 14, lineHeight: 23 },

  detailCard:      { backgroundColor: '#fff', borderRadius: 18, padding: 16, marginBottom: 24, gap: 14, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 10, elevation: 3 },
  detailCardTitle: { fontSize: 14, fontWeight: '700', color: COLORS.text, marginBottom: 4 },
  detailRow:       { flexDirection: 'row', alignItems: 'flex-start', gap: 12 },
  detailIcon:      { width: 36, height: 36, borderRadius: 10, backgroundColor: DARK + '12', justifyContent: 'center', alignItems: 'center' },
  detailLabel:     { color: COLORS.textMuted, fontSize: 11, fontWeight: '600', marginBottom: 2 },
  detailValue:     { color: COLORS.text, fontSize: 13, fontWeight: '600', marginTop: 1 },

  tagRow:  { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  tag:     { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: DARK + '10', borderRadius: 999, paddingHorizontal: 12, paddingVertical: 6 },
  tagTxt:  { fontSize: 12, color: DARK, fontWeight: '600' },

  nearbyCard:  { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: '#fff', borderRadius: 16, padding: 12, marginBottom: 10, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.05, shadowRadius: 6, elevation: 2 },
  nearbyImg:   { width: 60, height: 60, borderRadius: 12 },
  nearbyName:  { fontWeight: '700', fontSize: 13, color: COLORS.text },
  nearbyLoc:   { color: COLORS.textMuted, fontSize: 11, marginTop: 2 },

  ratingPill:    { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: '#fef9c3', paddingHorizontal: 10, paddingVertical: 4, borderRadius: 999 },
  ratingPillTxt: { color: '#92400e', fontWeight: '700', fontSize: 12 },

  reviewCard:    { backgroundColor: '#fff', borderRadius: 16, padding: 14, marginBottom: 10, shadowColor: '#000', shadowOffset: { width: 0, height: 1 }, shadowOpacity: 0.05, shadowRadius: 4, elevation: 2 },
  reviewHeader:  { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 8 },
  avatar:        { width: 38, height: 38, borderRadius: 19, backgroundColor: DARK, justifyContent: 'center', alignItems: 'center' },
  avatarTxt:     { color: '#fff', fontWeight: '800', fontSize: 12 },
  reviewerName:  { fontWeight: '700', fontSize: 13, color: COLORS.text, marginBottom: 3 },
  reviewDate:    { color: COLORS.textMuted, fontSize: 11 },
  reviewComment: { color: COLORS.text, fontSize: 13, lineHeight: 20 },

  noReviews:    { alignItems: 'center', paddingVertical: 28, gap: 6 },
  noReviewsTxt: { fontSize: 15, fontWeight: '700', color: COLORS.textMuted },
  noReviewsSub: { fontSize: 12, color: COLORS.textMuted, textAlign: 'center', paddingHorizontal: 20, lineHeight: 18 },
});