import { useEffect, useState, useCallback, useMemo, useRef, memo } from 'react';
import {
  View, Text, StyleSheet, FlatList, TouchableOpacity,
  RefreshControl, ActivityIndicator, Alert, Modal,
  Animated, Dimensions, ScrollView, StatusBar,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { useRouter } from 'expo-router';
import { useFocusEffect } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { providerApi, BASE_URL } from '../../src/services/providerApi';
import { servicesApi } from '../../src/services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../src/constants/theme';

const { width: SW, height: SH } = Dimensions.get('window');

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

// Transportation services are priced by a base_fare + price_per_km
// formula, not a flat exact price like every other service type — for
// those, the display shows the calculated formula instead of a single
// number, since there isn't one until a real distance is picked.
function formatServicePrice(item: any): string {
  if (item.base_fare != null || item.price_per_km != null) {
    const base = item.base_fare != null ? `₱${item.base_fare}` : '—';
    const perKm = item.price_per_km != null ? ` + ₱${item.price_per_km}/km` : '';
    return `${base}${perKm}`;
  }
  return `₱${item.price ?? '0'}`;
}

// One rule for the status badge, used by the card AND the detail sheet:
// a transportation service whose credentials are still pending/rejected is
// neither "Active" nor "Inactive" — it simply can't take bookings yet, so it
// says what it's waiting on instead of looking switched off.
function serviceBadge(item: any, isArchived = false): { label: string; bg: string } {
  const isTransport = item.base_fare != null || item.price_per_km != null;
  if (isArchived)                                return { label: 'Archived',       bg: 'rgba(180,100,0,0.85)' };
  if (isTransport && item.status === 'pending')  return { label: 'Pending review', bg: 'rgba(2,132,199,0.88)' };
  if (isTransport && item.status === 'rejected') return { label: 'Rejected',       bg: 'rgba(220,38,38,0.88)' };
  const live = item.is_active;
  return live ? { label: 'Active',   bg: 'rgba(14,159,110,0.88)' }
              : { label: 'Inactive', bg: 'rgba(239,68,68,0.88)' };
}

// ── Facebook-style Service Card ───────────────────────────────
// memo + handlers that take the item: the parent passes the SAME functions to every card, so a card
// only re-renders when its own service changes (not when a filter dropdown opens, etc.).
const ServiceCard = memo(function ServiceCard({ item, onPress, onToggle, onEdit, onArchive }: {
  item: any;
  onPress: (item: any) => void;
  onToggle: (item: any) => void;
  onEdit: (item: any) => void;
  onArchive: (item: any) => void;
}) {
  // Credential review status — only meaningful for transportation
  // services (see ProviderApiController::storeService()). 'approved' is
  // the normal, expected state and doesn't need a special callout; the
  // existing is_active badge already covers "normal" state info.
  const isTransportItem = item.base_fare != null || item.price_per_km != null;
  const needsAttention = isTransportItem && (item.status === 'pending' || item.status === 'rejected');
  // For transportation, is_active alone isn't enough to call something
  // "Active" — a service with is_active=true but still pending/rejected
  // credentials can't actually accept bookings yet, so it would be
  // misleading to badge it green. Non-transport services are always
  // auto-approved, so their badge is unaffected by this check.
  const isActive = isTransportItem ? (item.is_active && item.status === 'approved') : item.is_active;
  const badge    = serviceBadge(item);
  const imageUri = normalizeImageUrl(item.image_url);

  return (
    <TouchableOpacity style={s.card} onPress={() => onPress(item)} activeOpacity={0.93}>

      {/* Hero Image */}
      <View style={s.heroWrap}>
        {imageUri ? (
          <Image
            source={{ uri: imageUri }}
            style={StyleSheet.absoluteFillObject}
            contentFit="cover"
            cachePolicy="memory-disk"
            recyclingKey={String(item.id)}
            transition={150}
          />
        ) : (
          <LinearGradient
            colors={isActive ? ['#c73e2f', '#e85d4f'] : ['#4a3030', '#7a4040']}
            style={StyleSheet.absoluteFillObject}
          >
            <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}>
              <Ionicons name="construct-outline" size={48} color="rgba(255,255,255,0.3)" />
            </View>
          </LinearGradient>
        )}
        <LinearGradient
          colors={['transparent', 'rgba(0,0,0,0.18)', 'rgba(0,0,0,0.72)']}
          locations={[0, 0.45, 1]}
          style={StyleSheet.absoluteFillObject}
        />

        {/* Status badge top-left */}
        <View style={[s.statusBadge, { backgroundColor: badge.bg }]}>
          <View style={s.statusDot} />
          <Text style={s.statusBadgeTxt}>{badge.label}</Text>
        </View>

        {/* Price badge top-right */}
        <View style={s.priceBadge}>
          <Text style={s.priceBadgeTxt}>{formatServicePrice(item)}</Text>
        </View>

        {/* Name + location overlaid on image */}
        <View style={s.heroBottom}>
          <Text style={s.heroName} numberOfLines={2}>{item.name}</Text>
          {item.barangay ? (
            <View style={s.heroLocRow}>
              <Ionicons name="location" size={11} color="rgba(255,255,255,0.8)" />
              <Text style={s.heroLoc} numberOfLines={1}>{item.barangay}</Text>
            </View>
          ) : null}
        </View>
      </View>

      {/* Card Body */}
      <View style={s.cardBody}>
        <View style={s.bodyRow}>
          {item.category ? (
            <View style={s.catPill}>
              <Text style={s.catPillTxt}>{item.category}</Text>
            </View>
          ) : null}
          {item.average_rating != null ? (
            <View style={s.ratingPill}>
              <Ionicons name="star" size={11} color="#fbbf24" />
              <Text style={s.ratingPillTxt}>{item.average_rating.toFixed(1)} ({item.review_count})</Text>
            </View>
          ) : null}
          <View style={{ flex: 1 }} />
          {item.unit ? (
            <Text style={s.unitTxt}>per {item.unit}</Text>
          ) : null}
        </View>

        {item.description ? (
          <Text style={s.desc} numberOfLines={2}>{item.description}</Text>
        ) : null}

        {/* Unavailable notice */}
        {!needsAttention && !isActive && item.available_until ? (
          <View style={s.unavailNotice}>
            <Ionicons name="time-outline" size={11} color="#d97706" />
            <Text style={s.unavailTxt}>
              Unavailable until {new Date(item.available_until).toLocaleDateString()}
            </Text>
          </View>
        ) : null}

        {/* Action row */}
        <View style={s.actionRow}>
          {needsAttention ? (
            <View style={[s.toggleBtn, { backgroundColor: item.status === 'rejected' ? 'rgba(220,38,38,0.08)' : 'rgba(2,132,199,0.08)' }]}>
              <Ionicons
                name={item.status === 'rejected' ? 'alert-circle-outline' : 'time-outline'}
                size={14}
                color={item.status === 'rejected' ? '#dc2626' : '#0284c7'}
              />
              <Text style={[s.toggleTxt, { color: item.status === 'rejected' ? '#dc2626' : '#0284c7' }]}>
                {item.status === 'rejected' ? 'Edit & resubmit' : 'Awaiting approval'}
              </Text>
            </View>
          ) : (
          <TouchableOpacity
            style={[s.toggleBtn, { backgroundColor: isActive ? 'rgba(239,68,68,0.08)' : 'rgba(14,159,110,0.08)' }]}
            onPress={(e) => { e.stopPropagation?.(); onToggle(item); }}
          >
            <Ionicons
              name={isActive ? 'pause-circle-outline' : 'play-circle-outline'}
              size={14}
              color={isActive ? '#dc2626' : '#0e9f6e'}
            />
            <Text style={[s.toggleTxt, { color: isActive ? '#dc2626' : '#0e9f6e' }]}>
              {isActive ? 'Deactivate' : 'Activate'}
            </Text>
          </TouchableOpacity>
          )}
          <View style={s.iconBtns}>
            <TouchableOpacity style={s.iconBtn} onPress={(e) => { e.stopPropagation?.(); onEdit(item); }}>
              <Ionicons name="pencil-outline" size={15} color={COLORS.primary} />
            </TouchableOpacity>
            <TouchableOpacity style={[s.iconBtn, { borderColor: '#d97706' + '50' }]} onPress={(e) => { e.stopPropagation?.(); onArchive(item); }}>
              <Ionicons name="archive-outline" size={15} color="#d97706" />
            </TouchableOpacity>
          </View>
        </View>
      </View>
    </TouchableOpacity>
  );
});

// ── Main Screen ───────────────────────────────────────────────
export default function ListingsScreen() {
  const router  = useRouter();
  const insets  = useSafeAreaInsets();

  const [services,      setServices]      = useState<any[]>([]);
  const [archivedCount, setArchivedCount] = useState(0);
  const [loading,       setLoading]       = useState(true);
  const [refreshing,    setRefreshing]    = useState(false);
  const [categoryFilter, setCategoryFilter] = useState<'transportation' | 'accommodation' | null>(null); // null = All
  const [filterOpen, setFilterOpen] = useState(false);
  // Separate, independent filter dimension from categoryFilter above —
  // status and category aren't the same axis, so this is its own
  // dropdown (matching categoryFilter's own dropdown pattern) rather
  // than folded into the same one. Only ever meaningfully filters
  // transportation services, since status is always 'approved' for
  // every other category (see ProviderApiController::storeService()) —
  // still shown for all categories though, same as categoryFilter is.
  const [statusFilter, setStatusFilter] = useState<'all' | 'active' | 'pending' | 'rejected'>('all');
  const [statusFilterOpen, setStatusFilterOpen] = useState(false);

  // Detail sheet
  const [detailItem,    setDetailItem]    = useState<any>(null);
  const [detailVisible, setDetailVisible] = useState(false);
  const sheetAnim = useState(new Animated.Value(SH))[0];
  // Lazy-loaded only when the detail sheet actually opens for a
  // specific service — same pattern as the tourist-facing preview
  // modal, not bundled into the main list response.
  const [serviceReviews, setServiceReviews] = useState<any[]>([]);
  const [reviewsLoading, setReviewsLoading] = useState(false);

  useEffect(() => {
    if (!detailVisible || !detailItem) { setServiceReviews([]); return; }
    let cancelled = false;
    setReviewsLoading(true);
    servicesApi.reviews(detailItem.id)
      .then(res => { if (!cancelled) setServiceReviews(res.data?.data ?? []); })
      .catch(() => { if (!cancelled) setServiceReviews([]); })
      .finally(() => { if (!cancelled) setReviewsLoading(false); });
    return () => { cancelled = true; };
  }, [detailVisible, detailItem]);

  // Availability modal
  const [availModal,   setAvailModal]   = useState(false);
  const [selectedItem, setSelectedItem] = useState<any>(null);

  // ── Load ────────────────────────────────────────────────────
  const loadedOnce = useRef(false);   // spinner only on the very first load; coming back refreshes silently
  const loadSeq    = useRef(0);       // a slow older reply must never overwrite a newer one
  const alive      = useRef(true);
  useEffect(() => { alive.current = true; return () => { alive.current = false; }; }, []);

  const load = useCallback(async () => {
    const seq = ++loadSeq.current;
    try {
      const [activeRes, archivedRes] = await Promise.all([
        providerApi.getMyServices(),
        providerApi.getArchivedServices(),
      ]);
      if (!alive.current || seq !== loadSeq.current) return;
      const act = activeRes.data?.data ?? activeRes.data ?? [];
      setServices(Array.isArray(act) ? act : []);
      const archived = archivedRes.data?.data ?? archivedRes.data ?? [];
      setArchivedCount(Array.isArray(archived) ? archived.length : 0);
      loadedOnce.current = true;
    } catch {
      if (alive.current && !loadedOnce.current) Alert.alert('Error', 'Failed to load services.');
    } finally {
      if (alive.current && seq === loadSeq.current) { setLoading(false); setRefreshing(false); }
    }
  }, []);

  useFocusEffect(useCallback(() => { load(); }, [load]));

  // Same isTransport detection already used elsewhere in this file
  // (renderDetailSheet) — based on actual pricing fields present on
  // transport services specifically, rather than the category string,
  // which could vary in casing/wording.
  const isServiceTransport = (item: any) => item.base_fare != null || item.price_per_km != null;

  // 'active' matches 'approved' — the normal state for every service,
  // transport or not, since non-transport services are always
  // auto-approved on creation (see ProviderApiController::storeService()).
  // 'pending'/'rejected' only ever meaningfully match transportation
  // services in practice, since those are the only ones with a real
  // credential review status — but the filter still applies uniformly
  // across categories, same as categoryFilter does.
  const pendingCount  = useMemo(() => services.filter(item => item.status === 'pending').length,  [services]);
  const rejectedCount = useMemo(() => services.filter(item => item.status === 'rejected').length, [services]);

  const filteredServices = useMemo(() => {
    let list = services;
    if (categoryFilter) {
      list = list.filter(item => {
        const isTransport = isServiceTransport(item);
        return categoryFilter === 'transportation' ? isTransport : !isTransport;
      });
    }
    if (statusFilter !== 'all') {
      const targetStatus = statusFilter === 'active' ? 'approved' : statusFilter;
      list = list.filter(item => (item.status ?? 'approved') === targetStatus);
    }
    return list;
  }, [services, categoryFilter, statusFilter]);

  // ── Detail sheet ────────────────────────────────────────────
  const openDetail = useCallback((item: any) => {
    setDetailItem(item);
    setDetailVisible(true);
    Animated.spring(sheetAnim, { toValue: 0, useNativeDriver: true, tension: 65, friction: 11 }).start();
  }, [sheetAnim]);

  const closeDetail = (cb?: () => void) => {
    Animated.timing(sheetAnim, { toValue: SH, duration: 260, useNativeDriver: true }).start(() => {
      setDetailVisible(false);
      setDetailItem(null);
      cb?.();
    });
  };

  // ── Archive ──────────────────────────────────────────────────
  const confirmArchive = useCallback((id: string, name: string) => Alert.alert(
    'Archive Service',
    `Archive "${name}"? It will be hidden from tourists but you can restore it later.`,
    [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Archive', style: 'destructive',
        onPress: async () => {
          try { await providerApi.archiveService(id); load(); }
          catch { Alert.alert('Error', 'Could not archive service.'); }
        },
      },
    ]
  ), [load]);

  const handleArchive = (id: string, name: string, fromDetail = false) => {
    if (fromDetail) closeDetail(() => confirmArchive(id, name));
    else confirmArchive(id, name);
  };

  // Stable handlers shared by every card (see ServiceCard).
  const cardToggle  = useCallback((item: any) => { setSelectedItem(item); setAvailModal(true); }, []);
  const cardEdit    = useCallback((item: any) => router.push({ pathname: '/(provider)/listings/edit-service', params: { id: item.id } } as any), [router]);
  const cardArchive = useCallback((item: any) => confirmArchive(item.id, item.name), [confirmArchive]);
  const renderCard  = useCallback(({ item }: { item: any }) => (
    <ServiceCard item={item} onPress={openDetail} onToggle={cardToggle} onEdit={cardEdit} onArchive={cardArchive} />
  ), [openDetail, cardToggle, cardEdit, cardArchive]);

  // ── Availability ─────────────────────────────────────────────
  const openAvailModal = (item: any, fromDetail = false) => {
    if (fromDetail) {
      closeDetail(() => { setSelectedItem(item); setAvailModal(true); });
    } else {
      setSelectedItem(item);
      setAvailModal(true);
    }
  };

  const handleToggleAvailability = async (days: number) => {
    if (!selectedItem) return;
    setAvailModal(false);
    try {
      const isActivating = !selectedItem.is_active;
      const payload = isActivating
        ? { is_active: true, available_until: null }
        : {
            is_active: false,
            available_until: days === -1
              ? null
              : new Date(Date.now() + days * 24 * 60 * 60 * 1000).toISOString(),
          };
      await providerApi.updateService(selectedItem.id, payload);
      load();
    } catch {
      Alert.alert('Error', 'Could not update availability.');
    }
  };

  // ── Detail Sheet render ──────────────────────────────────────
  const renderDetailSheet = () => {
    if (!detailItem) return null;
    const isArchived = detailItem.is_archived ?? false;
    const imageUri  = normalizeImageUrl(detailItem.image_url);
    const isTransport = detailItem.base_fare != null || detailItem.price_per_km != null;
    // Same fix as ServiceCard above: a transportation service with
    // is_active=true but still pending/rejected credentials can't
    // actually accept bookings yet, so it shouldn't badge as Active.
    const isActive = isTransport ? (detailItem.is_active && detailItem.status === 'approved') : detailItem.is_active;
    const needsAttention = isTransport && (detailItem.status === 'pending' || detailItem.status === 'rejected');
    const badge = serviceBadge(detailItem, isArchived);

    return (
      <Modal visible={detailVisible} transparent animationType="none" onRequestClose={() => closeDetail()}>
        <TouchableOpacity style={d.backdrop} activeOpacity={1} onPress={() => closeDetail()} />
        <Animated.View style={[d.sheet, { transform: [{ translateY: sheetAnim }] }]}>
          <View style={d.handle} />

          <ScrollView showsVerticalScrollIndicator={false} contentContainerStyle={{ paddingBottom: insets.bottom + 100 }}>

            {/* Hero image */}
            <View style={d.heroWrap}>
              {imageUri ? (
                <Image source={{ uri: imageUri }} style={StyleSheet.absoluteFillObject} contentFit="cover" cachePolicy="memory-disk" transition={150} />
              ) : (
                <LinearGradient
                  colors={isActive ? ['#c73e2f', '#e85d4f'] : ['#4a3030', '#7a4040']}
                  style={StyleSheet.absoluteFillObject}
                >
                  <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}>
                    <Ionicons name="construct-outline" size={56} color="rgba(255,255,255,0.25)" />
                  </View>
                </LinearGradient>
              )}
              <LinearGradient
                colors={['transparent', 'rgba(0,0,0,0.15)', 'rgba(0,0,0,0.75)']}
                locations={[0, 0.45, 1]}
                style={StyleSheet.absoluteFillObject}
              />

              {/* Status + archive badge */}
              <View style={[d.statusBadge, { backgroundColor: badge.bg }]}>
                <View style={d.statusDot} />
                <Text style={d.statusBadgeTxt}>{badge.label}</Text>
              </View>

              {/* Explicit close button — previously this sheet only
                  closed via backdrop-tap or the drag handle, with no
                  obvious control for someone who doesn't know that. */}
              <TouchableOpacity style={d.closeBtn} onPress={() => closeDetail()} activeOpacity={0.8}>
                <Ionicons name="close" size={20} color="#fff" />
              </TouchableOpacity>

              {/* Name + location */}
              <View style={d.heroBottom}>
                {detailItem.category ? (
                  <Text style={d.heroCat}>{detailItem.category}</Text>
                ) : null}
                <Text style={d.heroName}>{detailItem.name}</Text>
                {detailItem.barangay ? (
                  <View style={d.heroLocRow}>
                    <Ionicons name="location" size={12} color="rgba(255,255,255,0.8)" />
                    <Text style={d.heroLoc}>{detailItem.barangay}</Text>
                  </View>
                ) : null}
              </View>
            </View>

            {/* Body */}
            <View style={d.body}>

              {/* Price + meta chips */}
              <View style={d.chipsRow}>
                <View style={d.chip}>
                  <Ionicons name="pricetag-outline" size={12} color={COLORS.primary} />
                  <Text style={d.chipTxt}>
                    {formatServicePrice(detailItem)}
                    {!isTransport && detailItem.unit ? ` / ${detailItem.unit}` : ''}
                  </Text>
                </View>
                {detailItem.barangay ? (
                  <View style={[d.chip, d.chipGray]}>
                    <Ionicons name="location-outline" size={12} color={COLORS.textMuted} />
                    <Text style={[d.chipTxt, { color: COLORS.textMuted }]}>{detailItem.barangay}</Text>
                  </View>
                ) : null}
                {detailItem.average_rating != null ? (
                  <View style={[d.chip, { backgroundColor: '#fef9c3' }]}>
                    <Ionicons name="star" size={12} color="#fbbf24" />
                    <Text style={[d.chipTxt, { color: '#92400e' }]}>
                      {detailItem.average_rating.toFixed(1)} ({detailItem.review_count})
                    </Text>
                  </View>
                ) : null}
              </View>

              {/* Unavailable notice */}
              {!needsAttention && !isActive && detailItem.available_until ? (
                <View style={d.unavailNotice}>
                  <Ionicons name="time-outline" size={13} color="#d97706" />
                  <Text style={d.unavailTxt}>
                    Unavailable until {new Date(detailItem.available_until).toLocaleDateString()}
                  </Text>
                </View>
              ) : null}

              {/* Credential review status — same pattern as
                  ProviderServiceDetailScreen.tsx: transportation only,
                  pending shows a neutral notice, rejected surfaces the
                  actual reason text so the provider knows what to fix
                  before tapping Edit below to resubmit. */}
              {isTransport && detailItem.status === 'pending' ? (
                <View style={[d.unavailNotice, { backgroundColor: '#e0f2fe' }]}>
                  <Ionicons name="time-outline" size={13} color="#0284c7" />
                  <Text style={[d.unavailTxt, { color: '#0284c7' }]}>
                    Your vehicle credentials are awaiting barangay approval — this service can't accept bookings yet.
                  </Text>
                </View>
              ) : null}
              {isTransport && detailItem.status === 'rejected' ? (
                <View style={[d.unavailNotice, { backgroundColor: '#fee2e2', alignItems: 'flex-start' }]}>
                  <Ionicons name="alert-circle-outline" size={13} color="#dc2626" style={{ marginTop: 1 }} />
                  <View style={{ flex: 1 }}>
                    <Text style={[d.unavailTxt, { color: '#dc2626', fontWeight: '700' }]}>Credentials rejected</Text>
                    {detailItem.rejection_reason ? (
                      <Text style={[d.unavailTxt, { color: '#dc2626', marginTop: 2 }]}>{detailItem.rejection_reason}</Text>
                    ) : null}
                    <Text style={[d.unavailTxt, { color: '#dc2626', marginTop: 4, fontStyle: 'italic' }]}>
                      Tap the edit button below to update your vehicle info or documents and resubmit.
                    </Text>
                  </View>
                </View>
              ) : null}

              <View style={d.divider} />

              {/* Description */}
              {detailItem.description ? (
                <>
                  <Text style={d.sectionTitle}>About this service</Text>
                  <Text style={d.description}>{detailItem.description}</Text>
                  <View style={d.divider} />
                </>
              ) : null}

              {/* Details grid */}
              <Text style={d.sectionTitle}>Details</Text>
              <View style={d.detailsGrid}>
                {[
                  { icon: 'business-outline', label: 'Category',  value: detailItem.category },
                  { icon: 'location-outline', label: 'Barangay',  value: detailItem.barangay },
                  { icon: 'pricetag-outline', label: 'Price',     value: formatServicePrice(detailItem) },
                  ...(isTransport && detailItem.max_passengers
                    ? [{ icon: 'people-outline', label: 'Max Passengers', value: String(detailItem.max_passengers) }]
                    : []),
                  { icon: 'resize-outline',   label: 'Unit',      value: !isTransport ? detailItem.unit : null },
                  { icon: 'call-outline',     label: 'Contact',   value: detailItem.contact_number },
                  { icon: 'globe-outline',    label: 'Website',   value: detailItem.website },
                ].filter(row => row.value).map(row => (
                  <View key={row.label} style={d.detailRow}>
                    <View style={d.detailIcon}>
                      <Ionicons name={row.icon as any} size={15} color={COLORS.primary} />
                    </View>
                    <View style={{ flex: 1 }}>
                      <Text style={d.detailLabel}>{row.label}</Text>
                      <Text style={d.detailValue}>{row.value}</Text>
                    </View>
                  </View>
                ))}
              </View>

              {/* Reviews — same style/pattern as the tourist-facing
                  preview modal in ServiceBookingScreen.tsx, kept minimal
                  here too (no pagination/edit, since services don't
                  have the same visit-tracking concept spots do). Lets
                  the provider see feedback on their own service. */}
              <View style={d.divider} />
              <Text style={d.sectionTitle}>
                💬 Reviews {serviceReviews.length > 0 ? `(${serviceReviews.length})` : ''}
              </Text>
              {reviewsLoading ? (
                <ActivityIndicator size="small" color={COLORS.primary} />
              ) : serviceReviews.length === 0 ? (
                <Text style={{ fontSize: 12, color: COLORS.textMuted }}>No reviews yet.</Text>
              ) : (
                serviceReviews.map((r: any) => (
                  <View key={r.id} style={{ backgroundColor: COLORS.background, borderRadius: 12, padding: 12, marginBottom: 8 }}>
                    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, marginBottom: 4 }}>
                      <View style={{ flexDirection: 'row' }}>
                        {[1, 2, 3, 4, 5].map(i => (
                          <Ionicons key={i} name={i <= r.rating ? 'star' : 'star-outline'} size={12} color="#fbbf24" />
                        ))}
                      </View>
                      <Text style={{ fontSize: 12, fontWeight: '700', color: COLORS.text, flex: 1 }} numberOfLines={1}>
                        {r.is_anonymous ? (r.anonymous_name || 'Anonymous Traveler') : (r.tourist_name || 'Tourist')}
                      </Text>
                      {r.created_at && (
                        <Text style={{ fontSize: 10, color: COLORS.textMuted }}>
                          {new Date(r.created_at).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' })}
                        </Text>
                      )}
                    </View>
                    {r.comment && <Text style={{ fontSize: 12.5, color: COLORS.textMuted, lineHeight: 18 }}>{r.comment}</Text>}
                  </View>
                ))
              )}
            </View>
          </ScrollView>

          {/* Sticky action bar */}
          <View style={[d.actionBar, { paddingBottom: insets.bottom + 12 }]}>
            {isArchived ? (
              <TouchableOpacity
                style={[d.actionBtn, { backgroundColor: COLORS.primary }]}
                onPress={() => closeDetail(() => router.push({ pathname: '/(provider)/listings/archived' } as any))}
              >
                <Ionicons name="refresh-outline" size={18} color="#fff" />
                <Text style={d.actionBtnTxtWhite}>Restore Listing</Text>
              </TouchableOpacity>
            ) : (
              <>
                {!needsAttention && (
                <TouchableOpacity
                  style={[d.actionBtn, d.actionBtnOutline, {
                    borderColor: isActive ? '#dc2626' + '50' : '#0e9f6e' + '50',
                    backgroundColor: isActive ? '#dc2626' + '08' : '#0e9f6e' + '08',
                  }]}
                  onPress={() => openAvailModal(detailItem, true)}
                >
                  <Ionicons
                    name={isActive ? 'pause-circle-outline' : 'play-circle-outline'}
                    size={18}
                    color={isActive ? '#dc2626' : '#0e9f6e'}
                  />
                  <Text style={[d.actionBtnTxt, { color: isActive ? '#dc2626' : '#0e9f6e' }]}>
                    {isActive ? 'Deactivate' : 'Activate'}
                  </Text>
                </TouchableOpacity>
                )}

                <TouchableOpacity
                  style={[d.actionBtn, d.actionBtnOutline, needsAttention ? {} : { flex: 0, paddingHorizontal: 16 }]}
                  onPress={() => closeDetail(() => router.push({
                    pathname: '/(provider)/listings/edit-service',
                    params: { id: detailItem.id },
                  } as any))}
                >
                  <Ionicons name="pencil-outline" size={18} color={COLORS.primary} />
                </TouchableOpacity>

                <TouchableOpacity
                  style={[d.actionBtn, d.actionBtnOutline, {
                    flex: 0, paddingHorizontal: 16,
                    borderColor: '#d97706' + '50',
                    backgroundColor: '#d97706' + '08',
                  }]}
                  onPress={() => handleArchive(detailItem.id, detailItem.name, true)}
                >
                  <Ionicons name="archive-outline" size={18} color="#d97706" />
                </TouchableOpacity>
              </>
            )}
          </View>
        </Animated.View>
      </Modal>
    );
  };

  // ── Main render ──────────────────────────────────────────────
  return (
    <View style={s.root}>
      <StatusBar barStyle="dark-content" />

      {/* Header */}
      <LinearGradient
        colors={[COLORS.primary, COLORS.primary + 'cc']}
        style={[s.header, { paddingTop: insets.top + 12 }]}
      >
        <View style={s.headerInner}>
          <View>
            <Text style={s.headerTitle}>My Services</Text>
            <Text style={s.headerSub}>{filteredServices.length} listing{filteredServices.length !== 1 ? 's' : ''}</Text>
          </View>
          <View style={s.headerActions}>
            <TouchableOpacity
              style={s.archiveBtn}
              onPress={() => router.push('/(provider)/listings/archived')}
            >
              <Ionicons name="archive-outline" size={16} color="rgba(255,255,255,0.9)" />
              {archivedCount > 0 && (
                <View style={s.archiveBadge}>
                  <Text style={s.archiveBadgeTxt}>{archivedCount}</Text>
                </View>
              )}
            </TouchableOpacity>
            <TouchableOpacity
              style={s.addBtn}
              onPress={() => router.push('/(provider)/listings/add-service')}
            >
              <Ionicons name="add" size={18} color={COLORS.primary} />
              <Text style={s.addBtnTxt}>Add Service</Text>
            </TouchableOpacity>
          </View>
        </View>
      </LinearGradient>

      {/* Filter — same proven dropdown pattern used on the Bookings
          screen (a horizontal scrollable pill row here caused a
          persistent, never-fully-explained text rendering bug there;
          this structurally different button+panel approach avoided it
          entirely, so it's used here from the start rather than
          risking the same issue with a different UI). */}
      <View style={{ paddingHorizontal: SPACING.md, paddingVertical: 10, zIndex: 10, flexDirection: 'row', gap: 8, alignItems: 'flex-start' }}>
        <View>
        <TouchableOpacity style={s.filterBtn} onPress={() => setFilterOpen(v => !v)} activeOpacity={0.85}>
          <Ionicons name="filter-outline" size={16} color={COLORS.primary} />
          <Text style={s.filterBtnTxt}>
            {categoryFilter === 'transportation' ? 'Transportation' : categoryFilter === 'accommodation' ? 'Accommodation' : 'All'}
          </Text>
          <Ionicons name={filterOpen ? 'chevron-up' : 'chevron-down'} size={14} color={COLORS.textMuted} />
        </TouchableOpacity>

        {filterOpen && (
          <>
            <TouchableOpacity
              style={s.dropdownCatcher}
              activeOpacity={1}
              onPress={() => setFilterOpen(false)}
            />
            <View style={s.dropdownPanel}>
              {([
                { key: null, label: 'All' },
                { key: 'transportation' as const, label: 'Transportation' },
                { key: 'accommodation' as const, label: 'Accommodation' },
              ]).map(opt => {
                const isActive = categoryFilter === opt.key;
                return (
                  <TouchableOpacity
                    key={opt.label}
                    style={[s.dropdownOption, isActive && s.dropdownOptionActive]}
                    onPress={() => {
                      setCategoryFilter(opt.key);
                      if (opt.key !== 'transportation') { setStatusFilter('all'); setStatusFilterOpen(false); }
                      setFilterOpen(false);
                    }}
                    activeOpacity={0.8}
                  >
                    <Text style={[s.dropdownOptionTxt, isActive && s.dropdownOptionTxtActive]}>{opt.label}</Text>
                    {isActive && <Ionicons name="checkmark" size={16} color={COLORS.primary} />}
                  </TouchableOpacity>
                );
              })}
            </View>
          </>
        )}
        </View>

        {categoryFilter === 'transportation' && (
        <View>
        <TouchableOpacity style={s.filterBtn} onPress={() => setStatusFilterOpen(v => !v)} activeOpacity={0.85}>
          <Ionicons name="checkmark-done-outline" size={16} color={COLORS.primary} />
          <Text style={s.filterBtnTxt}>
            {statusFilter === 'active' ? 'Active' : statusFilter === 'pending' ? 'Need Approval' : statusFilter === 'rejected' ? 'Need Resubmission' : 'All Status'}
          </Text>
          <Ionicons name={statusFilterOpen ? 'chevron-up' : 'chevron-down'} size={14} color={COLORS.textMuted} />
        </TouchableOpacity>

        {statusFilterOpen && (
          <>
            <TouchableOpacity
              style={s.dropdownCatcher}
              activeOpacity={1}
              onPress={() => setStatusFilterOpen(false)}
            />
            <View style={s.dropdownPanel}>
              {([
                { key: 'all' as const,      label: 'All Status' },
                { key: 'active' as const,   label: 'Active' },
                { key: 'pending' as const,  label: `Need Approval${pendingCount > 0 ? ` (${pendingCount})` : ''}` },
                { key: 'rejected' as const, label: `Need Resubmission${rejectedCount > 0 ? ` (${rejectedCount})` : ''}` },
              ]).map(opt => {
                const isActive = statusFilter === opt.key;
                return (
                  <TouchableOpacity
                    key={opt.key}
                    style={[s.dropdownOption, isActive && s.dropdownOptionActive]}
                    onPress={() => { setStatusFilter(opt.key); setStatusFilterOpen(false); }}
                    activeOpacity={0.8}
                  >
                    <Text style={[s.dropdownOptionTxt, isActive && s.dropdownOptionTxtActive]}>{opt.label}</Text>
                    {isActive && <Ionicons name="checkmark" size={16} color={COLORS.primary} />}
                  </TouchableOpacity>
                );
              })}
            </View>
          </>
        )}
        </View>
        )}
      </View>

      {/* Feed */}
      {loading ? (
        <View style={s.center}>
          <ActivityIndicator size="large" color={COLORS.primary} />
        </View>
      ) : (
        <FlatList
          data={filteredServices}
          keyExtractor={item => String(item.id)}
          renderItem={renderCard}
          contentContainerStyle={s.list}
          showsVerticalScrollIndicator={false}
          initialNumToRender={6}
          maxToRenderPerBatch={6}
          windowSize={7}
          removeClippedSubviews
          refreshControl={
            <RefreshControl
              refreshing={refreshing}
              onRefresh={() => { setRefreshing(true); load(); }}
              tintColor={COLORS.primary}
            />
          }
          ListEmptyComponent={
            <View style={s.empty}>
              <Ionicons name="construct-outline" size={52} color={COLORS.textMuted} />
              <Text style={s.emptyTitle}>No services yet</Text>
              <Text style={s.emptySub}>Add your first service to start getting discovered by tourists.</Text>
              <TouchableOpacity style={s.emptyBtn} onPress={() => router.push('/(provider)/listings/add-service')}>
                <Ionicons name="add-circle-outline" size={17} color="#fff" />
                <Text style={s.emptyBtnTxt}>Add your first service</Text>
              </TouchableOpacity>
            </View>
          }
        />
      )}

      {/* Detail Sheet */}
      {renderDetailSheet()}

      {/* Availability Modal */}
      <Modal visible={availModal} transparent animationType="slide">
        <TouchableOpacity style={av.overlay} activeOpacity={1} onPress={() => setAvailModal(false)}>
          <View style={av.card}>
            <View style={av.handle} />
            {selectedItem?.is_active ? (
              <>
                <Text style={av.title}>Deactivate Service</Text>
                <Text style={av.subtitle}>Hide "{selectedItem?.name}" from tourists for:</Text>
                {DURATIONS.map(dur => (
                  <TouchableOpacity key={dur.value} style={av.durationBtn} onPress={() => handleToggleAvailability(dur.value)}>
                    <Ionicons name={dur.icon as any} size={18} color={COLORS.primary} />
                    <Text style={av.durationTxt}>{dur.label}</Text>
                    <Ionicons name="chevron-forward" size={16} color={COLORS.textMuted} style={{ marginLeft: 'auto' }} />
                  </TouchableOpacity>
                ))}
              </>
            ) : (
              <>
                <Text style={av.title}>Activate Service</Text>
                <Text style={av.subtitle}>Make "{selectedItem?.name}" visible to tourists again?</Text>
                <TouchableOpacity
                  style={[av.durationBtn, { borderColor: '#0e9f6e' + '40', backgroundColor: '#0e9f6e' + '08' }]}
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

// ── Card styles ───────────────────────────────────────────────
const s = StyleSheet.create({
  root:         { flex: 1, backgroundColor: '#f0f2f5' },
  center:       { flex: 1, justifyContent: 'center', alignItems: 'center' },

  header:       { paddingHorizontal: SPACING.md, paddingBottom: SPACING.md },
  headerInner:  { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  headerTitle:  { color: '#fff', fontSize: 22, fontWeight: '800' },
  headerSub:    { color: 'rgba(255,255,255,0.7)', fontSize: 12, marginTop: 2 },
  headerActions:{ flexDirection: 'row', alignItems: 'center', gap: 10 },
  archiveBtn:   { width: 38, height: 38, borderRadius: 19, backgroundColor: 'rgba(255,255,255,0.18)', justifyContent: 'center', alignItems: 'center', borderWidth: 1, borderColor: 'rgba(255,255,255,0.3)' },
  archiveBadge: { position: 'absolute', top: -3, right: -3, minWidth: 15, height: 15, borderRadius: 8, backgroundColor: '#ef4444', justifyContent: 'center', alignItems: 'center', paddingHorizontal: 3 },
  archiveBadgeTxt: { fontSize: 9, fontWeight: '700', color: '#fff' },
  addBtn:       { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: '#fff', borderRadius: 99, paddingHorizontal: 14, paddingVertical: 8 },
  addBtnTxt:    { color: COLORS.primary, fontSize: 13, fontWeight: '700' },

  filterBtn:    { flexDirection: 'row', alignItems: 'center', gap: 8, alignSelf: 'flex-start', backgroundColor: '#fff', borderRadius: 12, paddingHorizontal: 14, paddingVertical: 10, borderWidth: 1.5, borderColor: COLORS.border },
  filterBtnTxt: { fontSize: 13, fontWeight: '700', color: COLORS.text },
  dropdownCatcher: { position: 'absolute', top: -1000, left: -1000, right: -1000, bottom: -1000, zIndex: 1 },
  dropdownPanel: { position: 'absolute', top: '100%', left: 0, marginTop: 4, minWidth: 180, backgroundColor: '#fff', borderRadius: 14, paddingVertical: 6, zIndex: 2, ...SHADOW },
  dropdownOption: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingVertical: 12 },
  dropdownOptionActive: { backgroundColor: COLORS.primary + '12' },
  dropdownOptionTxt: { fontSize: 14, fontWeight: '600', color: COLORS.text },
  dropdownOptionTxtActive: { color: COLORS.primary, fontWeight: '800' },

  list:         { paddingVertical: 8, paddingBottom: 80, gap: 8 },

  card:         { backgroundColor: '#fff', borderRadius: 16, overflow: 'hidden', marginHorizontal: 10, ...SHADOW },
  heroWrap:     { width: '100%', height: SW * 0.32, backgroundColor: COLORS.primary + '20', overflow: 'hidden' },
  statusBadge:  { position: 'absolute', top: 12, left: 12, flexDirection: 'row', alignItems: 'center', gap: 5, borderRadius: 99, paddingHorizontal: 9, paddingVertical: 4 },
  statusDot:    { width: 5, height: 5, borderRadius: 3, backgroundColor: '#fff' },
  statusBadgeTxt: { color: '#fff', fontSize: 11, fontWeight: '700' },
  priceBadge:   { position: 'absolute', top: 12, right: 12, backgroundColor: 'rgba(0,0,0,0.55)', borderRadius: 99, paddingHorizontal: 9, paddingVertical: 4 },
  priceBadgeTxt:{ color: '#fff', fontSize: 11, fontWeight: '700' },
  heroBottom:   { position: 'absolute', bottom: 0, left: 0, right: 0, padding: 14 },
  heroName:     { color: '#fff', fontSize: 19, fontWeight: '800', marginBottom: 4, textShadowColor: 'rgba(0,0,0,0.4)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 4 },
  heroLocRow:   { flexDirection: 'row', alignItems: 'center', gap: 3 },
  heroLoc:      { color: 'rgba(255,255,255,0.85)', fontSize: 12, fontWeight: '500' },

  cardBody:     { padding: 11 },
  bodyRow:      { flexDirection: 'row', alignItems: 'center', marginBottom: 5 },
  catPill:      { backgroundColor: COLORS.primary + '15', borderRadius: 99, paddingHorizontal: 10, paddingVertical: 4 },
  catPillTxt:   { color: COLORS.primary, fontSize: 11, fontWeight: '700' },
  ratingPill:    { flexDirection: 'row', alignItems: 'center', gap: 3, backgroundColor: '#fef9c3', borderRadius: 99, paddingHorizontal: 10, paddingVertical: 4, marginLeft: 6 },
  ratingPillTxt: { color: '#92400e', fontSize: 11, fontWeight: '700' },
  attentionPill:          { flexDirection: 'row', alignItems: 'center', gap: 3, backgroundColor: '#fef3c7', borderRadius: 99, paddingHorizontal: 10, paddingVertical: 4, marginLeft: 6 },
  attentionPillRejected:  { backgroundColor: '#fee2e2' },
  attentionPillTxt:       { color: '#d97706', fontSize: 11, fontWeight: '700' },
  attentionPillTxtRejected: { color: '#dc2626' },
  unitTxt:      { fontSize: 11, color: COLORS.textMuted, fontWeight: '500' },
  desc:         { fontSize: 13, color: COLORS.textMuted, lineHeight: 18, marginBottom: 8 },
  unavailNotice:{ flexDirection: 'row', alignItems: 'center', gap: 5, backgroundColor: '#fef3c7', borderRadius: 8, paddingHorizontal: 8, paddingVertical: 5, marginBottom: 8 },
  unavailTxt:   { fontSize: 11, color: '#92400e', fontWeight: '600' },

  actionRow:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', borderTopWidth: 1, borderTopColor: COLORS.border, paddingTop: 8, marginTop: 2 },
  toggleBtn:    { flexDirection: 'row', alignItems: 'center', gap: 5, borderRadius: 99, paddingHorizontal: 10, paddingVertical: 5 },
  toggleTxt:    { fontSize: 12, fontWeight: '700' },
  iconBtns:     { flexDirection: 'row', gap: 8 },
  iconBtn:      { width: 32, height: 32, borderRadius: 8, borderWidth: 1, borderColor: COLORS.primary + '40', justifyContent: 'center', alignItems: 'center' },

  empty:        { alignItems: 'center', paddingTop: 70, paddingHorizontal: 24, gap: 8 },
  emptyTitle:   { fontSize: 18, fontWeight: '700', color: COLORS.text, marginTop: 8 },
  emptySub:     { fontSize: 13, color: COLORS.textMuted, textAlign: 'center', lineHeight: 20 },
  emptyBtn:     { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: COLORS.primary, borderRadius: 99, paddingHorizontal: 20, paddingVertical: 10, marginTop: 8 },
  emptyBtnTxt:  { color: '#fff', fontWeight: '600', fontSize: 13 },
});

// ── Detail sheet styles ────────────────────────────────────────
const d = StyleSheet.create({
  backdrop:     { position: 'absolute', inset: 0, backgroundColor: 'rgba(0,0,0,0.45)' } as any,
  sheet:        { position: 'absolute', bottom: 0, left: 0, right: 0, backgroundColor: '#fefcf8', borderTopLeftRadius: 24, borderTopRightRadius: 24, maxHeight: SH * 0.92, ...SHADOW },
  handle:       { width: 36, height: 4, borderRadius: 2, backgroundColor: COLORS.border, alignSelf: 'center', marginTop: 12, marginBottom: 4 },

  heroWrap:     { width: '100%', height: 220, overflow: 'hidden', marginTop: 10 },
  statusBadge:  { position: 'absolute', top: 14, left: 14, flexDirection: 'row', alignItems: 'center', gap: 5, borderRadius: 99, paddingHorizontal: 10, paddingVertical: 5 },
  closeBtn:     { position: 'absolute', top: 14, right: 14, width: 34, height: 34, borderRadius: 17, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'center', alignItems: 'center' },
  statusDot:    { width: 5, height: 5, borderRadius: 3, backgroundColor: '#fff' },
  statusBadgeTxt: { color: '#fff', fontSize: 11, fontWeight: '700' },
  heroBottom:   { position: 'absolute', bottom: 0, left: 0, right: 0, padding: 16, paddingBottom: 20 },
  heroCat:      { fontSize: 10, fontWeight: '700', color: 'rgba(255,255,255,0.75)', textTransform: 'uppercase', letterSpacing: 0.6, marginBottom: 5 },
  heroName:     { color: '#fff', fontSize: 24, fontWeight: '800', lineHeight: 30, textShadowColor: 'rgba(0,0,0,0.5)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 6, marginBottom: 5 },
  heroLocRow:   { flexDirection: 'row', alignItems: 'center', gap: 4 },
  heroLoc:      { color: 'rgba(255,255,255,0.8)', fontSize: 12 },

  body:         { padding: SPACING.md },
  chipsRow:     { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 12 },
  chip:         { flexDirection: 'row', alignItems: 'center', gap: 5, backgroundColor: COLORS.primary + '10', borderRadius: 99, paddingHorizontal: 10, paddingVertical: 4 },
  chipGray:     { backgroundColor: COLORS.background },
  chipTxt:      { fontSize: 12, color: COLORS.primary, fontWeight: '600' },
  unavailNotice:{ flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: '#fef3c7', borderRadius: 8, paddingHorizontal: 10, paddingVertical: 7, marginBottom: 12 },
  unavailTxt:   { fontSize: 12, color: '#92400e', fontWeight: '600' },
  divider:      { height: 1, backgroundColor: COLORS.border, marginVertical: 16 },
  sectionTitle: { fontSize: 15, fontWeight: '800', color: COLORS.text, marginBottom: 10 },
  description:  { fontSize: 14, color: COLORS.textMuted, lineHeight: 22 },
  detailsGrid:  { gap: 14 },
  detailRow:    { flexDirection: 'row', alignItems: 'flex-start', gap: 12 },
  detailIcon:   { width: 36, height: 36, borderRadius: 10, backgroundColor: COLORS.primary + '10', justifyContent: 'center', alignItems: 'center', flexShrink: 0 },
  detailLabel:  { fontSize: 10, color: COLORS.textMuted, fontWeight: '600', textTransform: 'uppercase', letterSpacing: 0.4 },
  detailValue:  { fontSize: 13, color: COLORS.text, fontWeight: '600', marginTop: 1 },

  actionBar:    { position: 'absolute', bottom: 0, left: 0, right: 0, backgroundColor: '#fefcf8', borderTopWidth: 1, borderTopColor: COLORS.border, paddingHorizontal: SPACING.md, paddingTop: 12, flexDirection: 'row', gap: 8, ...SHADOW },
  actionBtn:    { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 13, borderRadius: 14 },
  actionBtnOutline: { borderWidth: 1.5, borderColor: COLORS.primary + '50' },
  actionBtnTxt: { fontWeight: '700', fontSize: 13 },
  actionBtnTxtWhite: { fontWeight: '700', fontSize: 13, color: '#fff' },
});

// ── Availability modal styles ──────────────────────────────────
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