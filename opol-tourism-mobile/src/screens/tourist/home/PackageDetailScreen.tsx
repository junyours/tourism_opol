import React, { useEffect, useState, useMemo } from 'react';
import {
  View, Text, StyleSheet, ScrollView, TouchableOpacity,
  ActivityIndicator, Dimensions, StatusBar, BackHandler,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useLocalSearchParams } from 'expo-router';
import { packagesApi, BASE_URL } from '../../../services/api';
import { COLORS } from '../../../constants/theme';

const { width: SW, height: SH } = Dimensions.get('window');
const HERO_H = SH * 0.4;
const STORAGE_BASE = BASE_URL.replace(/\/api\/?$/, '') + '/storage/';

function storageUrl(path?: string | null): string | null {
  if (!path) return null;
  if (path.startsWith('http://') || path.startsWith('https://')) return path;
  return STORAGE_BASE + path;
}

// Combines a spot's main image_url with its images[] gallery into one
// de-duped list of full storage URLs — used to feed SpotImageSlider so a
// spot with multiple photos is actually browsable, not just the main one.
function buildGallery(spot: any): string[] {
  const raw: (string | null | undefined)[] = [spot?.image_url, ...(spot?.images ?? [])];
  const seen = new Set<string>();
  const urls: string[] = [];
  raw.forEach(p => {
    const full = storageUrl(p);
    if (full && !seen.has(full)) { seen.add(full); urls.push(full); }
  });
  return urls;
}

// operating_hours can come back as an object keyed by day, an array of
// strings, or a plain string — normalize whichever shape into display lines.
function formatOperatingHours(hours: any): string[] {
  if (!hours) return [];
  if (Array.isArray(hours)) return hours.filter(Boolean);
  if (typeof hours === 'string') return [hours];
  if (typeof hours === 'object') {
    return Object.entries(hours)
      .filter(([, val]) => !!val)
      .map(([day, val]) => `${day.charAt(0).toUpperCase()}${day.slice(1)}: ${val}`);
  }
  return [];
}

// ── Swipeable image slider for a spot's full photo set ─────────
// Same pattern as SpotDetailScreen.tsx's hero (dots + counter pill),
// so a spot with multiple images is actually browsable here too.
function SpotImageSlider({ images, height = 200 }: { images: string[]; height?: number }) {
  const [index, setIndex] = useState(0);

  useEffect(() => { setIndex(0); }, [images]);

  const onScrollEnd = (e: any) => {
    const idx = Math.round(e.nativeEvent.contentOffset.x / SW);
    if (idx !== index) setIndex(idx);
  };

  if (images.length === 0) {
    return (
      <LinearGradient colors={['#e85d4f', '#c73e2f']} style={{ width: '100%', height, justifyContent: 'center', alignItems: 'center' }}>
        <Ionicons name="location" size={48} color="rgba(255,255,255,0.5)" />
      </LinearGradient>
    );
  }

  return (
    <View style={{ height }}>
      <ScrollView
        horizontal
        pagingEnabled
        showsHorizontalScrollIndicator={false}
        onMomentumScrollEnd={onScrollEnd}
      >
        {images.map((uri, i) => (
          <Image key={i} source={{ uri }} style={{ width: SW, height }} contentFit="cover" transition={250} cachePolicy="memory-disk" />
        ))}
      </ScrollView>
      {images.length > 1 && (
        <>
          <View style={{ position: 'absolute', bottom: 10, alignSelf: 'center', flexDirection: 'row', gap: 5 }}>
            {images.map((_, i) => (
              <View
                key={i}
                style={{
                  width: i === index ? 16 : 6, height: 6, borderRadius: 3,
                  backgroundColor: i === index ? '#fff' : 'rgba(255,255,255,0.5)',
                }}
              />
            ))}
          </View>
          <View style={{ position: 'absolute', top: 10, right: 10, flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(0,0,0,0.45)', borderRadius: 999, paddingHorizontal: 8, paddingVertical: 4 }}>
            <Ionicons name="images-outline" size={11} color="rgba(255,255,255,0.9)" />
            <Text style={{ color: 'rgba(255,255,255,0.9)', fontSize: 11, fontWeight: '700' }}>{index + 1}/{images.length}</Text>
          </View>
        </>
      )}
    </View>
  );
}

export default function PackageDetailScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const { id } = useLocalSearchParams<{ id: string }>();

  const [pkg, setPkg]         = useState<any>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError]     = useState(false);
  const [previewSpot, setPreviewSpot] = useState<any>(null);

  useEffect(() => {
    if (!id) return;
    let alive = true;   // ignore a late response after leaving the screen / switching package
    packagesApi.show(id)
      .then(r => { if (alive) setPkg(r.data); })
      .catch(() => { if (alive) setError(true); })
      .finally(() => { if (alive) setLoading(false); });
    return () => { alive = false; };
  }, [id]);

  // Built once per opened spot (it used to be rebuilt on every render, which
  // also made the slider reset itself each time).
  const previewGallery = useMemo(() => (previewSpot ? buildGallery(previewSpot) : []), [previewSpot]);

  // Android back button closes the spot sheet first instead of leaving the screen.
  useEffect(() => {
    if (!previewSpot) return;
    const sub = BackHandler.addEventListener('hardwareBackPress', () => { setPreviewSpot(null); return true; });
    return () => sub.remove();
  }, [previewSpot]);

  const handleBack = () => router.back();

  // isAvailable defaults true when the field is missing entirely — an
  // older cached response or a backend that hasn't deployed the new
  // field yet shouldn't accidentally block every package from being
  // booked; the field is additive, and its absence means "unknown",
  // not "unavailable".
  const isAvailable = pkg?.is_available !== false;

 const handleBookNow = () => {
  if (!pkg?.id || !isAvailable) return;
  router.push({
    pathname: '/(tourist)/bookings/PackageBookingScreen' as any,
    params: {
      packageId: pkg.id,
      // Unique per tap so PackageBookingScreen can tell "this is a new
      // Book Now request" even when it's the same package as last time —
      // packageId alone repeats, so a ref keyed only on packageId gets
      // stuck after the first successful preselect.
      bookingRequestId: String(Date.now()),
    },
  });
};

  if (loading) {
    return (
      <View style={s.center}>
        <ActivityIndicator size="large" color={COLORS.primaryDark} />
      </View>
    );
  }

  if (error || !pkg) {
    return (
      <View style={s.center}>
        <Text style={{ fontSize: 52 }}>😕</Text>
        <Text style={s.errTitle}>Package not found</Text>
        <TouchableOpacity style={s.errBtn} onPress={handleBack}>
          <Text style={s.errBtnTxt}>Go Back</Text>
        </TouchableOpacity>
      </View>
    );
  }

  const imgUri = storageUrl(pkg.image_url);
  const spots: any[] = pkg.spots ?? [];

  return (
    <View style={s.root}>
      <StatusBar barStyle="light-content" />

      <ScrollView showsVerticalScrollIndicator={false}>
        {/* Hero */}
        <View style={{ height: HERO_H }}>
          {imgUri ? (
            <Image source={{ uri: imgUri }} style={StyleSheet.absoluteFillObject} contentFit="cover" transition={300} cachePolicy="memory-disk" priority="high" />
          ) : (
            <LinearGradient colors={['#e85d4f', '#c73e2f']} style={StyleSheet.absoluteFillObject}>
              <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}>
                <Text style={{ fontSize: 64 }}>🗺️</Text>
              </View>
            </LinearGradient>
          )}
          {/* Unavailable packages still show their real photo/hero — only
              the badge and a dimming overlay signal the state, so the
              tourist can still see what the package looks like even
              though it can't be booked right now. */}
          {!isAvailable && <View style={s.heroDim} />}
          <LinearGradient
            colors={['rgba(0,0,0,0)', 'rgba(0,0,0,0.15)', 'rgba(0,0,0,0.75)']}
            locations={[0, 0.45, 1]}
            style={StyleSheet.absoluteFillObject}
          />
          <TouchableOpacity style={[s.heroBack, { top: insets.top + 10 }]} onPress={handleBack} activeOpacity={0.85}>
            <View style={s.heroBackCircle}>
              <Ionicons name="arrow-back" size={20} color="#fff" />
            </View>
          </TouchableOpacity>
          {!isAvailable && (
            <View style={[s.unavailableBadge, { top: insets.top + 10 }]}>
              <Ionicons name="pause-circle" size={13} color="#fff" />
              <Text style={s.unavailableBadgeTxt}>Currently Unavailable</Text>
            </View>
          )}
          <View style={s.heroBottom}>
            <Text style={s.heroName} numberOfLines={2}>{pkg.name}</Text>
            <Text style={s.heroPrice}>₱{Number(pkg.price ?? 0).toLocaleString()} / pax</Text>
          </View>
        </View>

        <View style={s.content}>
          {/* Unavailable reason banner — shown right at the top of the
              scrollable content, before anything else, so it's the
              first thing explaining why booking isn't possible right
              now, same placement convention as the admin's own
              inactive-attraction banner. */}
          {!isAvailable && pkg.unavailable_reason && (
            <View style={s.unavailableBanner}>
              <Ionicons name="alert-circle" size={18} color="#b8860b" />
              <Text style={s.unavailableBannerTxt}>{pkg.unavailable_reason}</Text>
            </View>
          )}

          {/* Quick info pills */}
          <View style={s.pillRow}>
            {pkg.duration_days > 0 && (
              <View style={s.pill}>
                <Ionicons name="time-outline" size={12} color={COLORS.primaryDark} />
                <Text style={s.pillTxt}>{pkg.duration_days} Day{pkg.duration_days > 1 ? 's' : ''}</Text>
              </View>
            )}
            {pkg.max_pax > 0 && (
              <View style={s.pill}>
                <Ionicons name="people-outline" size={12} color={COLORS.primaryDark} />
                <Text style={s.pillTxt}>Max {pkg.max_pax} pax</Text>
              </View>
            )}
            {spots.length > 0 && (
              <View style={s.pill}>
                <Ionicons name="location-outline" size={12} color={COLORS.primaryDark} />
                <Text style={s.pillTxt}>{spots.length} Spot{spots.length !== 1 ? 's' : ''}</Text>
              </View>
            )}
          </View>

          {/* Book Now — disabled and relabeled rather than hidden, so the
              package stays fully viewable (per the "viewable but not
              selectable" requirement) with a clear reason the button
              itself can't be tapped. */}
          <TouchableOpacity
            style={[s.bookBtn, !isAvailable && s.bookBtnDisabled]}
            onPress={handleBookNow}
            activeOpacity={isAvailable ? 0.88 : 1}
            disabled={!isAvailable}
          >
            {isAvailable ? (
              <LinearGradient colors={['#e85d4f', '#c73e2f']} style={s.bookBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                <Ionicons name="calendar-outline" size={18} color="#fff" />
                <Text style={s.bookBtnTxt}>Book This Package</Text>
                <Ionicons name="arrow-forward" size={16} color="#fff" />
              </LinearGradient>
            ) : (
              <View style={[s.bookBtnGrad, { backgroundColor: '#d8d0c8' }]}>
                <Ionicons name="lock-closed-outline" size={16} color="#8a7f74" />
                <Text style={[s.bookBtnTxt, { color: '#8a7f74' }]}>Not Available Right Now</Text>
              </View>
            )}
          </TouchableOpacity>

          <View style={s.divider} />

          {/* About */}
          {pkg.description ? (
            <View style={s.section}>
              <Text style={s.sectionTitle}>About</Text>
              <Text style={s.description}>{pkg.description}</Text>
            </View>
          ) : null}

          {/* Inclusions */}
          {pkg.inclusions ? (
            <View style={s.detailCard}>
              <Text style={s.detailCardTitle}>✅ What's Included</Text>
              <Text style={s.detailValue}>{pkg.inclusions}</Text>
            </View>
          ) : null}

          {/* Included attractions */}
          {spots.length > 0 && (
            <View style={s.section}>
              <Text style={s.sectionTitle}>🗺️ Included Attractions ({spots.length})</Text>
              <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 10 }}>
                {spots.map((spot: any) => {
                  const spotImgUri = storageUrl(spot.image_url);
                  return (
                    <TouchableOpacity
                      key={spot.id}
                      style={s.spotCard}
                      onPress={() => setPreviewSpot(spot)}
                      activeOpacity={0.85}
                    >
                      {spotImgUri
                        ? <Image source={{ uri: spotImgUri }} style={s.spotCardImg} contentFit="cover" transition={250} cachePolicy="memory-disk" />
                        : <View style={[s.spotCardImg, s.spotCardImgPlaceholder]}>
                            <Ionicons name="image-outline" size={22} color={COLORS.textMuted} />
                          </View>
                      }
                      <View style={s.spotCardBody}>
                        <Text style={s.spotCardName} numberOfLines={2}>{spot.name}</Text>
                        <View style={s.spotCardViewRow}>
                          <Text style={s.spotCardViewTxt}>View</Text>
                          <Ionicons name="chevron-forward" size={11} color={COLORS.primaryDark} />
                        </View>
                      </View>
                    </TouchableOpacity>
                  );
                })}
              </ScrollView>
            </View>
          )}

          <View style={{ height: insets.bottom + 40 }} />
        </View>
      </ScrollView>

      {/* Spot preview — simple inline expand rather than a separate modal
          component, since this screen is already a detail view (unlike
          PackageBookingScreen's modal-based flow). Tapping again collapses it. */}
      {previewSpot && (
        <View style={s.spotOverlay}>
          <TouchableOpacity style={s.spotOverlayBackdrop} activeOpacity={1} onPress={() => setPreviewSpot(null)} />
          <View style={s.spotSheet}>
            <View style={s.spotSheetHandle} />
            <TouchableOpacity style={s.spotSheetClose} onPress={() => setPreviewSpot(null)}>
              <Ionicons name="close" size={20} color={COLORS.textMuted} />
            </TouchableOpacity>
            <ScrollView showsVerticalScrollIndicator={false}>
              {/* FIX: was a single <Image> from previewSpot.image_url only —
                  now uses the SpotImageSlider already defined in this file
                  (dots + counter pill), fed the main image plus every entry
                  in images[], so a spot with multiple photos is actually
                  browsable here instead of only ever showing the first one. */}
              <SpotImageSlider images={previewGallery} height={200} />
              <View style={{ padding: 20, gap: 12 }}>
                <Text style={s.spotSheetTitle}>{previewSpot.name}</Text>
                {(previewSpot.category_name || previewSpot.barangay_name) && (
                  <View style={s.pillRow}>
                    {previewSpot.category_name && (
                      <View style={s.pill}>
                        <Ionicons name="pricetag-outline" size={12} color={COLORS.primaryDark} />
                        <Text style={s.pillTxt}>{previewSpot.category_name}</Text>
                      </View>
                    )}
                    {previewSpot.barangay_name && (
                      <View style={s.pill}>
                        <Ionicons name="map-outline" size={12} color={COLORS.primaryDark} />
                        <Text style={s.pillTxt}>Brgy. {previewSpot.barangay_name}</Text>
                      </View>
                    )}
                  </View>
                )}
                <View style={s.detailCard}>
                  <Text style={s.detailCardTitle}>ℹ️ About</Text>
                  <Text style={s.detailValue}>
                    {previewSpot.description ?? 'No additional details available.'}
                  </Text>
                </View>
                {(previewSpot.full_address || previewSpot.address) && (
                  <View style={s.detailCard}>
                    <Text style={s.detailCardTitle}>📍 Location</Text>
                    <Text style={s.detailValue}>{previewSpot.full_address ?? previewSpot.address}</Text>
                  </View>
                )}
                {previewSpot.entrance_fee !== null && previewSpot.entrance_fee !== undefined && (
                  <View style={s.detailCard}>
                    <Text style={s.detailCardTitle}>🎟️ Entrance Fee</Text>
                    <Text style={s.detailValue}>
                      {previewSpot.entrance_fee > 0 ? `₱${previewSpot.entrance_fee}` : 'Free entry'}
                    </Text>
                  </View>
                )}
                {formatOperatingHours(previewSpot.operating_hours).length > 0 && (
                  <View style={s.detailCard}>
                    <Text style={s.detailCardTitle}>🕒 Operating Hours</Text>
                    {formatOperatingHours(previewSpot.operating_hours).map((line, i) => (
                      <Text key={i} style={s.detailValue}>{line}</Text>
                    ))}
                  </View>
                )}
              </View>
            </ScrollView>
          </View>
        </View>
      )}
    </View>
  );
}

const s = StyleSheet.create({
  root:     { flex: 1, backgroundColor: '#f5f0eb' },
  center:   { flex: 1, justifyContent: 'center', alignItems: 'center', gap: 10 },
  errTitle: { fontSize: 18, fontWeight: '700', color: COLORS.text },
  errBtn:   { marginTop: 12, backgroundColor: COLORS.primaryDark, borderRadius: 999, paddingHorizontal: 28, paddingVertical: 11 },
  errBtnTxt:{ color: '#fff', fontWeight: '700', fontSize: 14 },

  heroBack:       { position: 'absolute', left: 16, zIndex: 10 },
  heroBackCircle: { width: 40, height: 40, borderRadius: 20, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'center', alignItems: 'center' },
  heroDim:        { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(0,0,0,0.35)' },
  heroBottom:     { position: 'absolute', bottom: 0, left: 0, right: 0, padding: 16 },
  heroName:       { color: '#fff', fontWeight: '800', fontSize: 24, lineHeight: 30, textShadowColor: 'rgba(0,0,0,0.6)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 6, marginBottom: 4 },
  heroPrice:      { color: 'rgba(255,255,255,0.9)', fontWeight: '700', fontSize: 15 },

  unavailableBadge:    { position: 'absolute', right: 16, zIndex: 10, flexDirection: 'row', alignItems: 'center', gap: 5, backgroundColor: 'rgba(184,134,11,0.92)', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6 },
  unavailableBadgeTxt: { color: '#fff', fontSize: 11, fontWeight: '800' },
  unavailableBanner:   { flexDirection: 'row', alignItems: 'flex-start', gap: 8, backgroundColor: '#fdf6e3', borderColor: '#f0dca0', borderWidth: 1, borderRadius: 12, padding: 12, marginBottom: 16 },
  unavailableBannerTxt:{ flex: 1, fontSize: 13, color: '#7a5c00', lineHeight: 19 },

  content: { backgroundColor: '#f5f0eb', borderTopLeftRadius: 28, borderTopRightRadius: 28, marginTop: -20, paddingHorizontal: 16, paddingTop: 20 },

  pillRow: { flexDirection: 'row', gap: 8, flexWrap: 'wrap', marginBottom: 16 },
  pill:    { flexDirection: 'row', alignItems: 'center', gap: 5, backgroundColor: COLORS.primaryDark + '12', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 5 },
  pillTxt: { color: COLORS.primaryDark, fontSize: 11, fontWeight: '700' },

  bookBtn:         { borderRadius: 14, overflow: 'hidden', marginBottom: 16 },
  bookBtnDisabled: { opacity: 0.9 },
  bookBtnGrad:     { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 15 },
  bookBtnTxt:      { color: '#fff', fontWeight: '800', fontSize: 15 },

  divider: { height: 1, backgroundColor: COLORS.border, marginBottom: 20 },
  section: { marginBottom: 24 },
  sectionTitle: { fontSize: 17, fontWeight: '800', color: COLORS.text, marginBottom: 12 },
  description:  { color: COLORS.text, fontSize: 14, lineHeight: 23 },

  detailCard:      { backgroundColor: '#fff', borderRadius: 16, padding: 14, marginBottom: 16, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 10, elevation: 3 },
  detailCardTitle: { fontSize: 13, fontWeight: '700', color: COLORS.text, marginBottom: 6 },
  detailValue:     { color: COLORS.text, fontSize: 13, lineHeight: 19 },

  spotCard:               { width: 130, backgroundColor: '#fff', borderRadius: 12, borderWidth: 1, borderColor: COLORS.border, overflow: 'hidden' },
  spotCardImg:            { width: '100%', height: 90 },
  spotCardImgPlaceholder: { backgroundColor: COLORS.primaryDark + '10', justifyContent: 'center', alignItems: 'center' },
  spotCardBody:           { padding: 8, gap: 4 },
  spotCardName:           { fontSize: 12, fontWeight: '700', color: COLORS.text, lineHeight: 16 },
  spotCardViewRow:        { flexDirection: 'row', alignItems: 'center', gap: 2 },
  spotCardViewTxt:        { fontSize: 10, fontWeight: '700', color: COLORS.primaryDark },

  spotOverlay:         { ...StyleSheet.absoluteFillObject, justifyContent: 'flex-end' },
  spotOverlayBackdrop: { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(0,0,0,0.5)' },
  spotSheet:           { backgroundColor: '#fff', borderTopLeftRadius: 28, borderTopRightRadius: 28, maxHeight: '85%' },
  spotSheetHandle:     { width: 40, height: 4, borderRadius: 2, backgroundColor: COLORS.border, alignSelf: 'center', marginTop: 12, marginBottom: 4 },
  spotSheetClose:      { position: 'absolute', right: 16, top: 8, width: 32, height: 32, borderRadius: 16, backgroundColor: '#f5f0eb', justifyContent: 'center', alignItems: 'center', zIndex: 5 },
  spotSheetTitle:      { fontSize: 20, fontWeight: '800', color: COLORS.text, textAlign: 'center' },
});