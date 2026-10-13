import { useEffect, useState, useCallback, useRef } from 'react';
import {
  View, Text, StyleSheet, ScrollView, TouchableOpacity,
  ActivityIndicator, Alert, Modal, StatusBar,
  Animated, Dimensions,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { useLocalSearchParams, useRouter, useFocusEffect } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { providerApi, BASE_URL } from '../../../src/services/providerApi';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../src/constants/theme';

const { width: SW, height: SH } = Dimensions.get('window');
const HERO_H = SH * 0.48;

const DURATIONS = [
  { label: '1 Day',            value: 1,  icon: 'today-outline'        },
  { label: '7 Days',           value: 7,  icon: 'calendar-outline'     },
  { label: '1 Month',          value: 30, icon: 'calendar-outline'     },
  { label: 'Until I activate', value: -1, icon: 'pause-circle-outline' },
];

const normalizeImageUrl = (url: string | null | undefined): string | null => {
  if (!url) return null;
  if (url.startsWith('http')) {
    const apiHost = BASE_URL.replace(/\/api.*$/, '');
    return url.replace(/^https?:\/\/[^/]+/, apiHost);
  }
  return url;
};

// Transportation services are priced by base_fare + price_per_km, not a
// flat exact price like every other service type — price_min/price_max
// no longer exist on the backend at all (removed in favor of a single
// exact `price` field).
function formatServicePrice(svc: any): string {
  if (svc.base_fare != null || svc.price_per_km != null) {
    const base = svc.base_fare != null ? `₱${svc.base_fare}` : '—';
    const perKm = svc.price_per_km != null ? ` + ₱${svc.price_per_km}/km` : '';
    return `${base}${perKm}`;
  }
  return `₱${svc.price ?? '0'}`;
}

export default function ProviderServiceDetailScreen() {
  const router  = useRouter();
  const insets  = useSafeAreaInsets();
  const { id }  = useLocalSearchParams<{ id: string }>();

  const [service,   setService]   = useState<any>(null);
  const [loading,   setLoading]   = useState(true);
  const [availModal, setAvailModal] = useState(false);
  const [archiving, setArchiving] = useState(false);
  const [restoring, setRestoring] = useState(false);

  const scrollY = useRef(new Animated.Value(0)).current;

  const headerOpacity = scrollY.interpolate({
    inputRange: [HERO_H - 100, HERO_H - 30],
    outputRange: [0, 1],
    extrapolate: 'clamp',
  });

  const heroScale = scrollY.interpolate({
    inputRange: [-100, 0],
    outputRange: [1.1, 1],
    extrapolate: 'clamp',
  });

  const loadedOnce = useRef(false);   // spinner only the first time; coming back (e.g. after Edit) refreshes silently
  const loadSeq    = useRef(0);
  const alive      = useRef(true);
  useEffect(() => { alive.current = true; return () => { alive.current = false; }; }, []);

  const load = useCallback(async () => {
    if (!id) { setLoading(false); return; }
    const seq = ++loadSeq.current;
    try {
      const res = await providerApi.getService(id);
      if (!alive.current || seq !== loadSeq.current) return;
      setService(res.data?.data ?? res.data);
      loadedOnce.current = true;
    } catch {
      if (alive.current && !loadedOnce.current) Alert.alert('Error', 'Failed to load service.');
    } finally {
      if (alive.current && seq === loadSeq.current) setLoading(false);
    }
  }, [id]);

  useFocusEffect(useCallback(() => { load(); }, [load]));

  // ── Archive ────────────────────────────────────────────────
  const handleArchive = () => {
    Alert.alert(
      'Archive Service',
      `Archive "${service?.name}"? It will be hidden from tourists but you can restore it later.`,
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: 'Archive', style: 'destructive',
          onPress: async () => {
            setArchiving(true);
            try { await providerApi.archiveService(String(id)); router.back(); }
            catch { Alert.alert('Error', 'Could not archive service.'); }
            finally { setArchiving(false); }
          },
        },
      ]
    );
  };

  // ── Restore ────────────────────────────────────────────────
  const handleRestore = () => {
    Alert.alert(
      'Restore Service',
      `Restore "${service?.name}"? It will become visible to tourists again.`,
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: 'Restore',
          onPress: async () => {
            setRestoring(true);
            try { await providerApi.restoreService(String(id)); router.back(); }
            catch { Alert.alert('Error', 'Could not restore service.'); }
            finally { setRestoring(false); }
          },
        },
      ]
    );
  };

  // ── Toggle availability ────────────────────────────────────
  const handleToggleAvailability = async (days: number) => {
    setAvailModal(false);
    try {
      const isActivating = !service.is_active;
      const payload = isActivating
        ? { is_active: true, available_until: null }
        : {
            is_active: false,
            available_until: days === -1
              ? null
              : new Date(Date.now() + days * 24 * 60 * 60 * 1000).toISOString(),
          };
      await providerApi.updateService(service.id, payload);
      load();
    } catch {
      Alert.alert('Error', 'Could not update availability.');
    }
  };

  if (loading) return (
    <View style={s.center}>
      <ActivityIndicator size="large" color={COLORS.primary} />
    </View>
  );

  if (!service) return (
    <View style={s.center}>
      <Text style={{ fontSize: 52 }}>😕</Text>
      <Text style={s.errTitle}>Service not found</Text>
      <TouchableOpacity style={s.errBtn} onPress={() => router.back()}>
        <Text style={s.errBtnTxt}>Go Back</Text>
      </TouchableOpacity>
    </View>
  );

  const imageUri  = normalizeImageUrl(service.image_url);
  const isArchived = service.is_archived ?? false;
  const isTransportSvc = service.base_fare != null || service.price_per_km != null;
  // isActive = the provider's own on/off switch (drives Activate/Deactivate).
  // The badge is separate: a transportation service whose credentials are
  // still pending/rejected can't take bookings, so it never says "Active".
  // Same rule as ListingsScreen.tsx.
  const isActive  = service.is_active;
  const isPending  = isTransportSvc && service.status === 'pending';
  const isRejected = isTransportSvc && service.status === 'rejected';
  const badge = isArchived  ? { label: 'Archived',       bg: 'rgba(180,100,0,0.85)' }
              : isPending   ? { label: 'Pending review', bg: 'rgba(2,132,199,0.88)' }
              : isRejected  ? { label: 'Rejected',       bg: 'rgba(220,38,38,0.88)' }
              : isActive    ? { label: 'Active',         bg: 'rgba(14,159,110,0.88)' }
              :               { label: 'Inactive',       bg: 'rgba(239,68,68,0.88)' };

  return (
    <View style={s.root}>
      <StatusBar barStyle="light-content" />

      {/* Sticky header that fades in on scroll */}
      <Animated.View style={[s.stickyHeader, { paddingTop: insets.top, opacity: headerOpacity }]}>
        <LinearGradient colors={[COLORS.primary, COLORS.primary + 'ee']} style={StyleSheet.absoluteFillObject} />
        <TouchableOpacity style={s.stickyBack} onPress={() => router.back()}>
          <Ionicons name="arrow-back" size={20} color="#fff" />
        </TouchableOpacity>
        <Text style={s.stickyTitle} numberOfLines={1}>{service.name}</Text>
        <View style={{ width: 42 }} />
      </Animated.View>

      <Animated.ScrollView
        showsVerticalScrollIndicator={false}
        onScroll={Animated.event(
          [{ nativeEvent: { contentOffset: { y: scrollY } } }],
          { useNativeDriver: true }
        )}
        scrollEventThrottle={16}
        contentContainerStyle={{ paddingBottom: 120 }}
      >
        {/* Hero Image */}
        <View style={{ height: HERO_H, overflow: 'hidden' }}>
          <Animated.View style={[StyleSheet.absoluteFillObject, { transform: [{ scale: heroScale }] }]}>
            {imageUri ? (
              <Image source={{ uri: imageUri }} style={StyleSheet.absoluteFillObject} contentFit="cover" cachePolicy="memory-disk" transition={150} />
            ) : (
              <LinearGradient
                colors={isActive ? ['#c73e2f', '#e85d4f'] : ['#3a2020', '#6a3535']}
                style={StyleSheet.absoluteFillObject}
              >
                <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}>
                  <Ionicons name="construct-outline" size={72} color="rgba(255,255,255,0.2)" />
                </View>
              </LinearGradient>
            )}
            <LinearGradient
              colors={['rgba(0,0,0,0)', 'rgba(0,0,0,0.15)', 'rgba(0,0,0,0.78)']}
              locations={[0, 0.4, 1]}
              style={StyleSheet.absoluteFillObject}
            />
          </Animated.View>

          {/* Back button */}
          <TouchableOpacity style={[s.heroBack, { top: insets.top + 10 }]} onPress={() => router.back()} activeOpacity={0.85}>
            <View style={s.heroBackCircle}>
              <Ionicons name="arrow-back" size={20} color="#fff" />
            </View>
          </TouchableOpacity>

          {/* Status badge */}
          <View style={[s.heroBadge, { top: insets.top + 10 }, { backgroundColor: badge.bg }]}>
            <View style={s.heroBadgeDot} />
            <Text style={s.heroBadgeTxt}>{badge.label}</Text>
          </View>

          {/* Name + location overlaid */}
          <View style={s.heroBottom}>
            {service.category ? (
              <Text style={s.heroCat}>{service.category}</Text>
            ) : null}
            <Text style={s.heroName} numberOfLines={3} adjustsFontSizeToFit minimumFontScale={0.75}>
              {service.name}
            </Text>
            {service.barangay ? (
              <View style={s.heroLocRow}>
                <Ionicons name="location" size={12} color="rgba(255,255,255,0.8)" />
                <Text style={s.heroLoc} numberOfLines={1}>{service.barangay}, Opol</Text>
              </View>
            ) : null}
          </View>
        </View>

        {/* Content */}
        <View style={s.content}>

          {/* Quick info pills */}
          <ScrollView horizontal showsHorizontalScrollIndicator={false}
            style={{ marginBottom: 16 }} contentContainerStyle={{ gap: 8 }}>
            <View style={s.pill}>
              <Ionicons name="pricetag-outline" size={12} color={COLORS.primary} />
              <Text style={s.pillTxt}>
                {formatServicePrice(service)}
                {!isTransportSvc && service.unit ? ` / ${service.unit}` : ''}
              </Text>
            </View>
            {service.category ? (
              <View style={[s.pill, { backgroundColor: '#e0f2fe' }]}>
                <Ionicons name="business-outline" size={12} color="#0284c7" />
                <Text style={[s.pillTxt, { color: '#0284c7' }]}>{service.category}</Text>
              </View>
            ) : null}
            {!isActive && !isPending && !isRejected && (
              <View style={[s.pill, { backgroundColor: '#fef3c7' }]}>
                <Ionicons name="pause-circle-outline" size={12} color="#d97706" />
                <Text style={[s.pillTxt, { color: '#d97706' }]}>Inactive</Text>
              </View>
            )}
          </ScrollView>

          {/* Unavailable notice */}
          {!isPending && !isRejected && !isActive && service.available_until ? (
            <View style={s.unavailNotice}>
              <Ionicons name="time-outline" size={13} color="#d97706" />
              <Text style={s.unavailTxt}>
                Unavailable until {new Date(service.available_until).toLocaleDateString()}
              </Text>
            </View>
          ) : null}

          {/* Credential review status — transportation only, since
              status/rejection_reason are only meaningfully populated
              for services with vehicle credentials (see
              ProviderApiController::storeService()). Pending shows a
              neutral "still being reviewed" notice; rejected surfaces
              the actual reason text so the provider knows specifically
              what to fix before resubmitting via Edit Service. */}
          {isPending ? (
            <View style={[s.unavailNotice, { backgroundColor: '#e0f2fe' }]}>
              <Ionicons name="time-outline" size={13} color="#0284c7" />
              <Text style={[s.unavailTxt, { color: '#0284c7' }]}>
                Your vehicle credentials are awaiting barangay approval — this service can't accept bookings yet.
              </Text>
            </View>
          ) : null}
          {isRejected ? (
            <View style={[s.unavailNotice, { backgroundColor: '#fee2e2', alignItems: 'flex-start' }]}>
              <Ionicons name="alert-circle-outline" size={13} color="#dc2626" style={{ marginTop: 1 }} />
              <View style={{ flex: 1 }}>
                <Text style={[s.unavailTxt, { color: '#dc2626', fontWeight: '700' }]}>Credentials rejected</Text>
                {service.rejection_reason ? (
                  <Text style={[s.unavailTxt, { color: '#dc2626', marginTop: 2 }]}>{service.rejection_reason}</Text>
                ) : null}
                <Text style={[s.unavailTxt, { color: '#dc2626', marginTop: 4, fontStyle: 'italic' }]}>
                  Tap the edit button below to update your vehicle info or documents and resubmit.
                </Text>
              </View>
            </View>
          ) : null}

          <View style={s.divider} />

          {/* Description */}
          {service.description ? (
            <View style={s.section}>
              <Text style={s.sectionTitle}>About this service</Text>
              <Text style={s.description}>{service.description}</Text>
            </View>
          ) : null}

          {/* Details card */}
          <View style={s.detailCard}>
            <Text style={s.detailCardTitle}>📋 Details</Text>
            {[
              { icon: 'business-outline', label: 'Category',     value: service.category },
              { icon: 'location-outline', label: 'Barangay',     value: service.barangay },
              { icon: 'pricetag-outline', label: 'Price',        value: formatServicePrice(service) },
              ...(isTransportSvc && service.max_passengers
                ? [{ icon: 'people-outline', label: 'Max Passengers', value: String(service.max_passengers) }]
                : []),
              { icon: 'resize-outline',   label: 'Unit',         value: !isTransportSvc ? service.unit : null },
              { icon: 'call-outline',     label: 'Contact',      value: service.contact_number },
              { icon: 'globe-outline',    label: 'Website',      value: service.website },
            ].filter(row => row.value).map(row => (
              <View key={row.label} style={s.detailRow}>
                <View style={s.detailIconWrap}>
                  <Ionicons name={row.icon as any} size={15} color={COLORS.primary} />
                </View>
                <View style={{ flex: 1 }}>
                  <Text style={s.detailLabel}>{row.label}</Text>
                  <Text style={s.detailValue}>{row.value}</Text>
                </View>
              </View>
            ))}
          </View>
        </View>
      </Animated.ScrollView>

      {/* Sticky action bar */}
      <View style={[s.actionBar, { paddingBottom: insets.bottom + 12 }]}>
        {isArchived ? (
          <TouchableOpacity
            style={[s.actionBtn, { backgroundColor: COLORS.primary, opacity: restoring ? 0.6 : 1 }]}
            onPress={handleRestore}
            disabled={restoring}
          >
            {restoring
              ? <ActivityIndicator size="small" color="#fff" />
              : <Ionicons name="refresh-outline" size={18} color="#fff" />
            }
            <Text style={s.actionBtnTxtWhite}>Restore Listing</Text>
          </TouchableOpacity>
        ) : (
          <>
            {!isPending && !isRejected && (
            <TouchableOpacity
              style={[s.actionBtn, s.actionBtnOutline, {
                borderColor: isActive ? '#dc2626' + '50' : '#0e9f6e' + '50',
                backgroundColor: isActive ? '#dc2626' + '08' : '#0e9f6e' + '08',
              }]}
              onPress={() => setAvailModal(true)}
            >
              <Ionicons
                name={isActive ? 'pause-circle-outline' : 'play-circle-outline'}
                size={18}
                color={isActive ? '#dc2626' : '#0e9f6e'}
              />
              <Text style={[s.actionBtnTxt, { color: isActive ? '#dc2626' : '#0e9f6e' }]}>
                {isActive ? 'Deactivate' : 'Activate'}
              </Text>
            </TouchableOpacity>
            )}

            <TouchableOpacity
              style={[s.actionBtn, s.actionBtnOutline, (isPending || isRejected) ? {} : { flex: 0, paddingHorizontal: 16 }]}
              onPress={() => router.push({
                pathname: '/(provider)/listings/edit-service',
                params: { id: service.id },
              } as any)}
            >
              <Ionicons name="pencil-outline" size={18} color={COLORS.primary} />
            </TouchableOpacity>

            <TouchableOpacity
              style={[s.actionBtn, s.actionBtnOutline, {
                flex: 0, paddingHorizontal: 16,
                borderColor: '#d97706' + '50',
                backgroundColor: '#d97706' + '08',
                opacity: archiving ? 0.6 : 1,
              }]}
              onPress={handleArchive}
              disabled={archiving}
            >
              {archiving
                ? <ActivityIndicator size="small" color="#d97706" />
                : <Ionicons name="archive-outline" size={18} color="#d97706" />
              }
            </TouchableOpacity>
          </>
        )}
      </View>

      {/* Availability Modal */}
      <Modal visible={availModal} transparent animationType="slide">
        <TouchableOpacity style={av.overlay} activeOpacity={1} onPress={() => setAvailModal(false)}>
          <View style={av.card}>
            <View style={av.handle} />
            {isActive ? (
              <>
                <Text style={av.title}>Deactivate Service</Text>
                <Text style={av.subtitle}>Hide "{service?.name}" from tourists for:</Text>
                {DURATIONS.map(d => (
                  <TouchableOpacity key={d.value} style={av.durationBtn} onPress={() => handleToggleAvailability(d.value)}>
                    <Ionicons name={d.icon as any} size={18} color={COLORS.primary} />
                    <Text style={av.durationTxt}>{d.label}</Text>
                    <Ionicons name="chevron-forward" size={16} color={COLORS.textMuted} style={{ marginLeft: 'auto' }} />
                  </TouchableOpacity>
                ))}
              </>
            ) : (
              <>
                <Text style={av.title}>Activate Service</Text>
                <Text style={av.subtitle}>Make "{service?.name}" visible to tourists again?</Text>
                <TouchableOpacity
                  style={[av.durationBtn, { borderColor: '#0e9f6e40', backgroundColor: '#0e9f6e08' }]}
                  onPress={() => handleToggleAvailability(0)}
                >
                  <Ionicons name="checkmark-circle-outline" size={18} color="#0e9f6e" />
                  <Text style={[av.durationTxt, { color: '#0e9f6e' }]}>Yes, make it available now</Text>
                  <Ionicons name="chevron-forward" size={16} color="#0e9f6e" style={{ marginLeft: 'auto' }} />
                </TouchableOpacity>
              </>
            )}
            <TouchableOpacity style={av.cancelBtn} onPress={() => setAvailModal(false)}>
              <Text style={av.cancelTxt}>Cancel</Text>
            </TouchableOpacity>
          </View>
        </TouchableOpacity>
      </Modal>
    </View>
  );
}

const s = StyleSheet.create({
  root:   { flex: 1, backgroundColor: '#f5f0eb' },
  center: { flex: 1, justifyContent: 'center', alignItems: 'center', gap: 10 },
  errTitle: { fontSize: 18, fontWeight: '700', color: COLORS.text },
  errBtn:   { marginTop: 12, backgroundColor: COLORS.primary, borderRadius: 99, paddingHorizontal: 28, paddingVertical: 11 },
  errBtnTxt:{ color: '#fff', fontWeight: '700', fontSize: 14 },

  stickyHeader: { position: 'absolute', top: 0, left: 0, right: 0, zIndex: 99, flexDirection: 'row', alignItems: 'center', paddingHorizontal: 16, paddingBottom: 12 },
  stickyBack:   { width: 42, height: 42, borderRadius: 21, justifyContent: 'center', alignItems: 'center' },
  stickyTitle:  { flex: 1, color: '#fff', fontWeight: '800', fontSize: 15, textAlign: 'center' },

  heroBack:       { position: 'absolute', left: 16, zIndex: 10 },
  heroBackCircle: { width: 40, height: 40, borderRadius: 20, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'center', alignItems: 'center' },
  heroBadge:      { position: 'absolute', right: 16, zIndex: 10, flexDirection: 'row', alignItems: 'center', gap: 5, borderRadius: 99, paddingHorizontal: 10, paddingVertical: 5 },
  heroBadgeDot:   { width: 5, height: 5, borderRadius: 3, backgroundColor: '#fff' },
  heroBadgeTxt:   { color: '#fff', fontSize: 11, fontWeight: '700' },
  heroBottom:     { position: 'absolute', bottom: 0, left: 0, right: 0, paddingHorizontal: 16, paddingBottom: 32 },
  heroCat:        { fontSize: 10, fontWeight: '700', color: 'rgba(255,255,255,0.72)', textTransform: 'uppercase', letterSpacing: 0.6, marginBottom: 6 },
  heroName:       { color: '#fff', fontWeight: '800', fontSize: 28, lineHeight: 34, textShadowColor: 'rgba(0,0,0,0.6)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 6, marginBottom: 5 },
  heroLocRow:     { flexDirection: 'row', alignItems: 'center', gap: 4 },
  heroLoc:        { color: 'rgba(255,255,255,0.8)', fontSize: 12 },

  content:        { backgroundColor: '#f5f0eb', borderTopLeftRadius: 24, borderTopRightRadius: 24, marginTop: -18, paddingHorizontal: 16, paddingTop: 20 },

  pill:    { flexDirection: 'row', alignItems: 'center', gap: 5, backgroundColor: COLORS.primary + '12', borderRadius: 99, paddingHorizontal: 10, paddingVertical: 5 },
  pillTxt: { color: COLORS.primary, fontSize: 11, fontWeight: '700' },

  unavailNotice: { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: '#fef3c7', borderRadius: 10, paddingHorizontal: 12, paddingVertical: 8, marginBottom: 16 },
  unavailTxt:    { fontSize: 12, color: '#92400e', fontWeight: '600' },

  divider:      { height: 1, backgroundColor: COLORS.border, marginVertical: 18 },
  section:      { marginBottom: 20 },
  sectionTitle: { fontSize: 17, fontWeight: '800', color: COLORS.text, marginBottom: 10 },
  description:  { color: COLORS.textMuted, fontSize: 14, lineHeight: 23 },

  detailCard:      { backgroundColor: '#fff', borderRadius: 18, padding: 16, marginBottom: 24, gap: 14, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 10, elevation: 3 },
  detailCardTitle: { fontSize: 14, fontWeight: '700', color: COLORS.text, marginBottom: 4 },
  detailRow:       { flexDirection: 'row', alignItems: 'flex-start', gap: 12 },
  detailIconWrap:  { width: 36, height: 36, borderRadius: 10, backgroundColor: COLORS.primary + '12', justifyContent: 'center', alignItems: 'center', flexShrink: 0 },
  detailLabel:     { color: COLORS.textMuted, fontSize: 11, fontWeight: '600', marginBottom: 2, textTransform: 'uppercase', letterSpacing: 0.4 },
  detailValue:     { color: COLORS.text, fontSize: 13, fontWeight: '600', marginTop: 1 },

  actionBar: {
    position: 'absolute', bottom: 0, left: 0, right: 0,
    backgroundColor: '#fefcf8',
    borderTopWidth: 1, borderTopColor: COLORS.border,
    paddingHorizontal: SPACING.md, paddingTop: 12,
    flexDirection: 'row', gap: 8,
    ...SHADOW,
  },
  actionBtn:        { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 13, borderRadius: 14 },
  actionBtnOutline: { borderWidth: 1.5, borderColor: COLORS.primary + '50' },
  actionBtnTxt:     { fontWeight: '700', fontSize: 13 },
  actionBtnTxtWhite:{ fontWeight: '700', fontSize: 13, color: '#fff' },
});

const av = StyleSheet.create({
  overlay:     { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  card:        { backgroundColor: '#fefcf8', borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: SPACING.lg, paddingBottom: 40 },
  handle:      { width: 36, height: 4, borderRadius: 2, backgroundColor: COLORS.border, alignSelf: 'center', marginBottom: 16 },
  title:       { fontSize: 18, fontWeight: '700', color: COLORS.text, marginBottom: 4 },
  subtitle:    { fontSize: 13, color: COLORS.textMuted, marginBottom: SPACING.md, lineHeight: 20 },
  durationBtn: { flexDirection: 'row', alignItems: 'center', gap: 10, borderWidth: 1, borderColor: COLORS.border, borderRadius: 14, padding: SPACING.md, marginBottom: 10, backgroundColor: '#fff' },
  durationTxt: { fontSize: 14, fontWeight: '600', color: COLORS.primary },
  cancelBtn:   { alignItems: 'center', padding: SPACING.md, marginTop: 4 },
  cancelTxt:   { fontSize: 15, color: COLORS.textMuted, fontWeight: '600' },
});