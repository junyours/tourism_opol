import React, { useEffect, useState, useRef } from 'react';
import {
  View, Text, StyleSheet, ScrollView, Image, TouchableOpacity,
  ActivityIndicator, Linking, Dimensions, Animated, FlatList,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useLocalSearchParams } from 'expo-router';
import { spotsApi } from '../../../services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';

const { width: SW } = Dimensions.get('window');
const HERO_H = 300;

export default function GuideSpotDetailScreen() {
  const insets               = useSafeAreaInsets();
  const router               = useRouter();
  const { id }               = useLocalSearchParams<{ id: string }>();
  const [spot, setSpot]       = useState<any>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError]     = useState(false);
  const scrollY               = useRef(new Animated.Value(0)).current;

  const headerOpacity = scrollY.interpolate({
    inputRange: [HERO_H - 80, HERO_H - 20],
    outputRange: [0, 1],
    extrapolate: 'clamp',
  });

  useEffect(() => {
    if (!id) return;
    spotsApi.show(id)
      .then(r => setSpot(r.data?.data ?? r.data))
      .catch(() => setError(true))
      .finally(() => setLoading(false));
  }, [id]);

  const openDirections = () => {
    if (!spot?.latitude || !spot?.longitude) return;
    Linking.openURL(`https://maps.google.com/?daddr=${spot.latitude},${spot.longitude}`);
  };

  const openPhone = () => {
    if (!spot?.contact_phone) return;
    Linking.openURL(`tel:${spot.contact_phone}`);
  };

  if (loading) return (
    <View style={s.center}><ActivityIndicator size="large" color={COLORS.primaryDark} /></View>
  );

  if (error || !spot) return (
    <View style={s.center}>
      <Text style={{ fontSize: 48 }}>😕</Text>
      <Text style={s.errTitle}>Spot not found</Text>
      <TouchableOpacity style={s.backBtnAlt} onPress={() => router.back()}>
        <Text style={s.backBtnAltTxt}>Go back</Text>
      </TouchableOpacity>
    </View>
  );

  const images: string[] = spot.images?.map((i: any) => i.url ?? i.image_url).filter(Boolean) ?? [];
  if (spot.image_url && !images.includes(spot.image_url)) images.unshift(spot.image_url);

  const rating   = Number(spot.average_rating ?? 0);
  const reviews  = spot.reviews ?? spot.ratings ?? [];
  const hasFee   = Number(spot.entrance_fee ?? 0) > 0;
  const hasPhone = !!spot.contact_phone;
  const hasGPS   = !!spot.latitude && !!spot.longitude;
  const category = typeof spot.category === 'object' ? spot.category?.name : spot.category;

  return (
    <View style={s.root}>

      {/* ── Sticky header ── */}
      <Animated.View style={[s.stickyHeader, { paddingTop: insets.top, opacity: headerOpacity }]}>
        <LinearGradient colors={COLORS.guideGradient} style={StyleSheet.absoluteFillObject} />
        <TouchableOpacity style={s.stickyBack} onPress={() => router.back()}>
          <Ionicons name="arrow-back" size={20} color="#fff" />
        </TouchableOpacity>
        <Text style={s.stickyTitle} numberOfLines={1}>{spot.name}</Text>
        <View style={{ width: 38 }} />
      </Animated.View>

      <Animated.ScrollView
        showsVerticalScrollIndicator={false}
        onScroll={Animated.event([{ nativeEvent: { contentOffset: { y: scrollY } } }], { useNativeDriver: true })}
        scrollEventThrottle={16}
      >
        {/* ── Hero ── */}
        <View style={s.hero}>
          {images.length > 0
            ? <Image source={{ uri: images[0] }} style={s.heroImg} resizeMode="cover" />
            : <LinearGradient colors={COLORS.guideGradient} style={s.heroImg}>
                <Text style={{ fontSize: 64 }}>🏖️</Text>
              </LinearGradient>
          }
          <LinearGradient colors={['rgba(0,0,0,0.0)', 'rgba(0,0,0,0.55)']} style={StyleSheet.absoluteFillObject} />
          <TouchableOpacity style={[s.heroBack, { top: insets.top + 10 }]} onPress={() => router.back()} activeOpacity={0.85}>
            <Ionicons name="arrow-back" size={20} color="#fff" />
          </TouchableOpacity>
          {rating > 0 && (
            <View style={s.heroBadge}>
              <Ionicons name="star" size={13} color="#fbbf24" />
              <Text style={s.heroBadgeTxt}>{rating.toFixed(1)}</Text>
              {reviews.length > 0 && <Text style={s.heroBadgeSub}>({reviews.length})</Text>}
            </View>
          )}
        </View>

        {/* ── Content ── */}
        <View style={s.content}>
          <View style={s.nameRow}>
            <View style={{ flex: 1 }}>
              <Text style={s.name}>{spot.name}</Text>
              {category && (
                <View style={s.catChip}>
                  <Ionicons name="pricetag-outline" size={11} color={COLORS.primaryDark} />
                  <Text style={s.catTxt}>{category}</Text>
                </View>
              )}
            </View>
            {hasFee && (
              <View style={s.feeBubble}>
                <Text style={s.feeTxt}>₱{spot.entrance_fee}</Text>
                <Text style={s.feeLabel}>entrance</Text>
              </View>
            )}
          </View>

          {spot.barangay && (
            <View style={s.metaRow}>
              <Ionicons name="location" size={15} color={COLORS.primaryDark} />
              <Text style={s.metaTxt}>{spot.barangay}, Opol, Misamis Oriental</Text>
            </View>
          )}

          {(spot.total_visits ?? 0) > 0 && (
            <View style={s.metaRow}>
              <Ionicons name="eye-outline" size={15} color={COLORS.textMuted} />
              <Text style={s.metaTxtMuted}>{spot.total_visits} visits</Text>
            </View>
          )}

          <View style={s.actionRow}>
            {hasGPS && (
              <TouchableOpacity style={s.actionBtn} onPress={openDirections} activeOpacity={0.85}>
                <LinearGradient colors={COLORS.guideGradient} style={s.actionBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                  <Ionicons name="navigate" size={18} color="#fff" />
                  <Text style={s.actionBtnTxt}>Directions</Text>
                </LinearGradient>
              </TouchableOpacity>
            )}
            {hasPhone && (
              <TouchableOpacity style={s.actionBtnOutline} onPress={openPhone} activeOpacity={0.85}>
                <Ionicons name="call-outline" size={18} color={COLORS.primaryDark} />
                <Text style={s.actionBtnOutlineTxt}>Call</Text>
              </TouchableOpacity>
            )}
          </View>

          <View style={s.divider} />

          {spot.description ? (
            <View style={s.section}>
              <Text style={s.sectionTitle}>About</Text>
              <Text style={s.description}>{spot.description}</Text>
            </View>
          ) : null}

          <View style={s.detailCard}>
            {hasFee && (
              <View style={s.detailRow}>
                <View style={s.detailIcon}><Ionicons name="ticket-outline" size={16} color={COLORS.primaryDark} /></View>
                <View>
                  <Text style={s.detailLabel}>Entrance Fee</Text>
                  <Text style={s.detailValue}>₱{spot.entrance_fee}</Text>
                </View>
              </View>
            )}
            {spot.operating_hours && (
              <View style={s.detailRow}>
                <View style={s.detailIcon}><Ionicons name="time-outline" size={16} color={COLORS.primaryDark} /></View>
                <View>
                  <Text style={s.detailLabel}>Operating Hours</Text>
                  <Text style={s.detailValue}>{spot.operating_hours}</Text>
                </View>
              </View>
            )}
            {hasPhone && (
              <View style={s.detailRow}>
                <View style={s.detailIcon}><Ionicons name="call-outline" size={16} color={COLORS.primaryDark} /></View>
                <View>
                  <Text style={s.detailLabel}>Contact</Text>
                  <Text style={s.detailValue}>{spot.contact_phone}</Text>
                </View>
              </View>
            )}
          </View>

          {images.length > 1 && (
            <View style={s.section}>
              <Text style={s.sectionTitle}>Gallery</Text>
              <FlatList
                horizontal
                data={images}
                keyExtractor={(_, i) => `img-${i}`}
                showsHorizontalScrollIndicator={false}
                contentContainerStyle={{ gap: SPACING.sm }}
                renderItem={({ item }) => (
                  <Image source={{ uri: item }} style={s.galleryImg} resizeMode="cover" />
                )}
              />
            </View>
          )}

          {reviews.length > 0 && (
            <View style={s.section}>
              <View style={s.sectionHeaderRow}>
                <Text style={s.sectionTitle}>Reviews</Text>
                <View style={s.ratingPill}>
                  <Ionicons name="star" size={12} color="#fbbf24" />
                  <Text style={s.ratingPillTxt}>{rating.toFixed(1)} / 5</Text>
                </View>
              </View>
              {reviews.slice(0, 5).map((r: any, i: number) => (
                <View key={i} style={s.reviewCard}>
                  <View style={s.reviewHeader}>
                    <View style={s.reviewAvatar}>
                      <Text style={s.reviewAvatarTxt}>
                        {(r.user?.name ?? r.name ?? 'A')[0].toUpperCase()}
                      </Text>
                    </View>
                    <View style={{ flex: 1 }}>
                      <Text style={s.reviewName}>{r.user?.name ?? r.name ?? 'Anonymous'}</Text>
                      <View style={s.starsRow}>
                        {Array.from({ length: 5 }).map((_, si) => (
                          <Ionicons key={si} name="star" size={11} color={si < (r.rating ?? r.score ?? 0) ? '#fbbf24' : COLORS.border} />
                        ))}
                      </View>
                    </View>
                    {r.created_at && (
                      <Text style={s.reviewDate}>
                        {new Date(r.created_at).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' })}
                      </Text>
                    )}
                  </View>
                  {r.comment && <Text style={s.reviewComment}>{r.comment}</Text>}
                </View>
              ))}
            </View>
          )}

          <View style={{ height: insets.bottom + 32 }} />
        </View>
      </Animated.ScrollView>
    </View>
  );
}

const s = StyleSheet.create({
  root:                { flex: 1, backgroundColor: COLORS.background },
  center:              { flex: 1, justifyContent: 'center', alignItems: 'center', gap: SPACING.sm },
  errTitle:            { fontSize: FONTS.sizes.lg, fontWeight: '700', color: COLORS.text, marginTop: SPACING.sm },
  backBtnAlt:          { marginTop: SPACING.md, backgroundColor: COLORS.primaryDark, borderRadius: RADIUS.full, paddingHorizontal: SPACING.lg, paddingVertical: SPACING.sm },
  backBtnAltTxt:       { color: '#fff', fontWeight: '700', fontSize: FONTS.sizes.sm },
  stickyHeader:        { position: 'absolute', top: 0, left: 0, right: 0, zIndex: 99, flexDirection: 'row', alignItems: 'center', paddingHorizontal: SPACING.md, paddingBottom: SPACING.sm },
  stickyBack:          { width: 38, height: 38, borderRadius: 19, justifyContent: 'center', alignItems: 'center' },
  stickyTitle:         { flex: 1, color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.md, textAlign: 'center' },
  hero:                { height: HERO_H, backgroundColor: COLORS.primaryDark + '20', justifyContent: 'center', alignItems: 'center' },
  heroImg:             { ...StyleSheet.absoluteFillObject as any, justifyContent: 'center', alignItems: 'center' },
  heroBack:            { position: 'absolute', left: SPACING.md, width: 38, height: 38, borderRadius: 19, backgroundColor: 'rgba(0,0,0,0.35)', justifyContent: 'center', alignItems: 'center' },
  heroBadge:           { position: 'absolute', bottom: SPACING.md, right: SPACING.md, flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(0,0,0,0.55)', borderRadius: RADIUS.full, paddingHorizontal: 10, paddingVertical: 5 },
  heroBadgeTxt:        { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.sm },
  heroBadgeSub:        { color: 'rgba(255,255,255,0.7)', fontSize: FONTS.sizes.xs },
  content:             { backgroundColor: COLORS.background, borderTopLeftRadius: RADIUS.xl, borderTopRightRadius: RADIUS.xl, marginTop: -24, paddingHorizontal: SPACING.md, paddingTop: SPACING.lg },
  nameRow:             { flexDirection: 'row', alignItems: 'flex-start', gap: SPACING.sm, marginBottom: SPACING.sm },
  name:                { fontSize: FONTS.sizes.xxl, fontWeight: '800', color: COLORS.text, lineHeight: 30 },
  catChip:             { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 4, backgroundColor: COLORS.primaryDark + '12', alignSelf: 'flex-start', paddingHorizontal: SPACING.sm, paddingVertical: 3, borderRadius: RADIUS.full },
  catTxt:              { color: COLORS.primaryDark, fontSize: FONTS.sizes.xs, fontWeight: '700' },
  feeBubble:           { backgroundColor: COLORS.success + '15', borderRadius: RADIUS.lg, padding: SPACING.sm, alignItems: 'center', minWidth: 64 },
  feeTxt:              { color: COLORS.success, fontWeight: '800', fontSize: FONTS.sizes.md },
  feeLabel:            { color: COLORS.success, fontSize: 10, fontWeight: '600' },
  metaRow:             { flexDirection: 'row', alignItems: 'center', gap: 5, marginBottom: 5 },
  metaTxt:             { color: COLORS.text, fontSize: FONTS.sizes.sm, flex: 1 },
  metaTxtMuted:        { color: COLORS.textMuted, fontSize: FONTS.sizes.sm },
  actionRow:           { flexDirection: 'row', gap: SPACING.sm, marginTop: SPACING.md, marginBottom: SPACING.sm },
  actionBtn:           { flex: 1, borderRadius: RADIUS.lg, overflow: 'hidden' },
  actionBtnGrad:       { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 12 },
  actionBtnTxt:        { color: '#fff', fontWeight: '700', fontSize: FONTS.sizes.sm },
  actionBtnOutline:    { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: SPACING.lg, paddingVertical: 12, borderRadius: RADIUS.lg, borderWidth: 1.5, borderColor: COLORS.primaryDark + '60' },
  actionBtnOutlineTxt: { color: COLORS.primaryDark, fontWeight: '700', fontSize: FONTS.sizes.sm },
  divider:             { height: 1, backgroundColor: COLORS.border, marginVertical: SPACING.md },
  section:             { marginBottom: SPACING.lg },
  sectionTitle:        { fontSize: FONTS.sizes.lg, fontWeight: '800', color: COLORS.text, marginBottom: SPACING.sm },
  sectionHeaderRow:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: SPACING.sm },
  description:         { color: COLORS.text, fontSize: FONTS.sizes.sm, lineHeight: 22 },
  detailCard:          { backgroundColor: '#fff', borderRadius: RADIUS.xl, padding: SPACING.md, marginBottom: SPACING.lg, gap: SPACING.md, ...SHADOW },
  detailRow:           { flexDirection: 'row', alignItems: 'center', gap: SPACING.md },
  detailIcon:          { width: 36, height: 36, borderRadius: RADIUS.md, backgroundColor: COLORS.primaryDark + '12', justifyContent: 'center', alignItems: 'center' },
  detailLabel:         { color: COLORS.textMuted, fontSize: FONTS.sizes.xs, fontWeight: '600' },
  detailValue:         { color: COLORS.text, fontSize: FONTS.sizes.sm, fontWeight: '700', marginTop: 1 },
  galleryImg:          { width: SW * 0.55, height: 140, borderRadius: RADIUS.lg },
  ratingPill:          { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: '#fef9c3', paddingHorizontal: SPACING.sm, paddingVertical: 3, borderRadius: RADIUS.full },
  ratingPillTxt:       { color: '#92400e', fontWeight: '700', fontSize: FONTS.sizes.xs },
  reviewCard:          { backgroundColor: '#fff', borderRadius: RADIUS.lg, padding: SPACING.md, marginBottom: SPACING.sm, ...SHADOW },
  reviewHeader:        { flexDirection: 'row', alignItems: 'center', gap: SPACING.sm, marginBottom: 6 },
  reviewAvatar:        { width: 36, height: 36, borderRadius: 18, backgroundColor: COLORS.primaryDark, justifyContent: 'center', alignItems: 'center' },
  reviewAvatarTxt:     { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.md },
  reviewName:          { fontWeight: '700', fontSize: FONTS.sizes.sm, color: COLORS.text },
  starsRow:            { flexDirection: 'row', gap: 2, marginTop: 2 },
  reviewDate:          { color: COLORS.textMuted, fontSize: FONTS.sizes.xs },
  reviewComment:       { color: COLORS.text, fontSize: FONTS.sizes.sm, lineHeight: 20 },
});
