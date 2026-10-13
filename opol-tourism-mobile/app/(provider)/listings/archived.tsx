import { memo, useCallback, useEffect, useRef, useState } from 'react';
import {
  View, Text, StyleSheet, FlatList, TouchableOpacity,
  ActivityIndicator, Alert, Modal, ScrollView,
} from 'react-native';
import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import { useFocusEffect } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { providerApi, BASE_URL } from '../../../src/services/providerApi';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../src/constants/theme';

const CORAL_DK = '#c73e2f';   // restore actions (was green)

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
// exact `price` field, since a booking needs one real chargeable
// number, not an ambiguous range).
function formatServicePrice(svc: any): string {
  if (svc.base_fare != null || svc.price_per_km != null) {
    const base = svc.base_fare != null ? `₱${svc.base_fare}` : '—';
    const perKm = svc.price_per_km != null ? ` + ₱${svc.price_per_km}/km` : '';
    return `${base}${perKm}`;
  }
  return `₱${svc.price ?? '0'}`;
}

// ── List card ─────────────────────────────────────────────────────────────
const ArchivedCard = memo(function ArchivedCard({ item, busy, onOpen, onRestore }: {
  item: any;
  busy: boolean;
  onOpen: (item: any) => void;
  onRestore: (id: string, name: string) => void;
}) {
  const imageUri = normalizeImageUrl(item.image_url);
  const archivedDate = item.archived_at
    ? new Date(item.archived_at).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })
    : null;

  return (
    <TouchableOpacity style={styles.card} activeOpacity={0.8} onPress={() => onOpen(item)}>
      {/* Thumbnail */}
      {imageUri ? (
        <Image source={{ uri: imageUri }} style={styles.thumb} contentFit="cover" cachePolicy="memory-disk" recyclingKey={String(item.id)} transition={120} />
      ) : (
        <View style={styles.thumbPlaceholder}>
          <Ionicons name="construct-outline" size={20} color={COLORS.textMuted} />
        </View>
      )}

      {/* Name + category + date */}
      <View style={styles.cardInfo}>
        <Text style={styles.cardName} numberOfLines={1}>{item.name}</Text>
        {item.category ? (
          <View style={styles.categoryChip}>
            <Text style={styles.categoryChipText}>{item.category}</Text>
          </View>
        ) : null}
        {archivedDate ? <Text style={styles.cardDate}>Archived {archivedDate}</Text> : null}
      </View>

      {/* Restore icon button */}
      <TouchableOpacity
        style={[styles.restoreIconBtn, busy && { opacity: 0.5 }]}
        onPress={e => { e.stopPropagation?.(); onRestore(String(item.id), item.name); }}
        disabled={busy}
        hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}
      >
        {busy
          ? <ActivityIndicator size="small" color={CORAL_DK} />
          : <Ionicons name="refresh-outline" size={18} color={CORAL_DK} />
        }
      </TouchableOpacity>
    </TouchableOpacity>
  );
});

export default function ArchivedScreen() {
  const router  = useRouter();
  const insets  = useSafeAreaInsets();

  const [services,      setServices]      = useState<any[]>([]);
  const [loading,       setLoading]       = useState(true);
  const [restoring,     setRestoring]     = useState<string | null>(null);

  // Modal state
  const [selected,      setSelected]      = useState<any>(null);   // preview data (from list)
  const [fullDetail,    setFullDetail]    = useState<any>(null);   // full data (from getService)
  const [detailLoading, setDetailLoading] = useState(false);
  const [modalOpen,     setModalOpen]     = useState(false);

  const loadedOnce = useRef(false);   // spinner only on the first load; coming back refreshes silently
  const loadSeq    = useRef(0);
  const detailSeq  = useRef(0);
  const closeTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const alive      = useRef(true);
  useEffect(() => {
    alive.current = true;
    return () => { alive.current = false; if (closeTimer.current) clearTimeout(closeTimer.current); };
  }, []);

  const load = useCallback(async () => {
    const seq = ++loadSeq.current;
    try {
      const res = await providerApi.getArchivedServices();
      if (!alive.current || seq !== loadSeq.current) return;
      const list = res.data?.data ?? res.data ?? [];
      setServices(Array.isArray(list) ? list : []);
      loadedOnce.current = true;
    } catch {
      if (alive.current && !loadedOnce.current) Alert.alert('Error', 'Failed to load archived services.');
    } finally {
      if (alive.current && seq === loadSeq.current) setLoading(false);
    }
  }, []);

  useFocusEffect(useCallback(() => { load(); }, [load]));

  const openDetail = useCallback(async (item: any) => {
    // Show modal immediately with list data so it feels instant
    if (closeTimer.current) { clearTimeout(closeTimer.current); closeTimer.current = null; }
    const seq = ++detailSeq.current;
    setSelected(item);
    setFullDetail(null);
    setModalOpen(true);

    // Then fetch full details in the background (a reply for a service you've since left is dropped)
    setDetailLoading(true);
    try {
      const res = await providerApi.getService(String(item.id));
      if (alive.current && seq === detailSeq.current) setFullDetail(res.data?.data ?? res.data);
    } catch {
      // Non-fatal — modal still shows with list data
    } finally {
      if (alive.current && seq === detailSeq.current) setDetailLoading(false);
    }
  }, []);

  const closeDetail = useCallback(() => {
    detailSeq.current++;
    setModalOpen(false);
    if (closeTimer.current) clearTimeout(closeTimer.current);
    closeTimer.current = setTimeout(() => { setSelected(null); setFullDetail(null); setDetailLoading(false); }, 300);
  }, []);

  const handleRestore = useCallback((id: string, name: string, fromModal = false) => {
    Alert.alert(
      'Restore Service',
      `Restore "${name}"? It will become visible to tourists again.`,
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: 'Restore',
          onPress: async () => {
            setRestoring(id);
            try {
              await providerApi.restoreService(id);
              setServices(prev => prev.filter(s => String(s.id) !== id));
              if (fromModal) closeDetail();
            } catch {
              Alert.alert('Error', 'Could not restore service.');
            } finally {
              setRestoring(null);
            }
          },
        },
      ]
    );
  }, [closeDetail]);

  const renderItem = useCallback(({ item }: { item: any }) => (
    <ArchivedCard item={item} busy={restoring === String(item.id)} onOpen={openDetail} onRestore={handleRestore} />
  ), [restoring, openDetail, handleRestore]);

  // ── Detail modal content ──────────────────────────────────────────────────
  const renderDetailModal = () => {
    if (!selected) return null;

    // Merge: fullDetail wins where available, selected fills the gaps
    const svc = fullDetail ?? selected;
    const imageUri  = normalizeImageUrl(svc.image_url);
    const isLoading = restoring === String(svc.id);
    const isTransportSvc = svc.base_fare != null || svc.price_per_km != null;

    const details = [
      { icon: 'business-outline', label: 'Category', value: svc.category },
      { icon: 'location-outline', label: 'Barangay', value: svc.barangay },
      { icon: 'pricetag-outline', label: 'Price',    value: formatServicePrice(svc) },
      ...(isTransportSvc && svc.max_passengers
        ? [{ icon: 'people-outline', label: 'Max Passengers', value: String(svc.max_passengers) }]
        : []),
      { icon: 'resize-outline',   label: 'Unit',     value: !isTransportSvc ? svc.unit : null },
      { icon: 'call-outline',     label: 'Contact',  value: svc.contact_number },
      { icon: 'globe-outline',    label: 'Website',  value: svc.website },
    ].filter(d => d.value);

    return (
      <Modal
        visible={modalOpen}
        transparent
        animationType="slide"
        onRequestClose={closeDetail}
      >
        <View style={styles.modalOverlay}>
          {/* Tap backdrop to close */}
          <TouchableOpacity
            style={StyleSheet.absoluteFill}
            activeOpacity={1}
            onPress={closeDetail}
          />

          <View style={[styles.modalSheet, { paddingBottom: insets.bottom + 16 }]}>
            {/* Drag handle */}
            <View style={styles.modalHandle} />

            <ScrollView showsVerticalScrollIndicator={false} bounces={false}>

              {/* Hero image */}
              <View style={styles.modalHero}>
                {imageUri ? (
                  <Image source={{ uri: imageUri }} style={styles.modalHeroImage} contentFit="cover" cachePolicy="memory-disk" />
                ) : (
                  <View style={styles.modalHeroPlaceholder}>
                    <Ionicons name="construct-outline" size={40} color={COLORS.textMuted} />
                  </View>
                )}

                {/* Archived badge + optional detail-loading spinner */}
                <View style={styles.archivedBadge}>
                  <Ionicons name="archive-outline" size={11} color={COLORS.warning} />
                  <Text style={styles.archivedBadgeText}>Archived</Text>
                </View>
                {detailLoading && (
                  <View style={styles.detailLoadingBadge}>
                    <ActivityIndicator size="small" color={COLORS.white} />
                  </View>
                )}
              </View>

              <View style={styles.modalBody}>
                {/* Category tag */}
                {svc.category ? (
                  <Text style={styles.categoryTag}>{svc.category}</Text>
                ) : null}

                {/* Name */}
                <Text style={styles.modalName}>{svc.name}</Text>

                {/* Price + barangay chips */}
                <View style={styles.modalMetaRow}>
                  <View style={styles.metaChip}>
                    <Ionicons name="pricetag-outline" size={12} color={COLORS.primary} />
                    <Text style={styles.metaChipText}>
                      {formatServicePrice(svc)}
                      {!isTransportSvc && svc.unit ? ` / ${svc.unit}` : ''}
                    </Text>
                  </View>
                  {svc.barangay ? (
                    <View style={[styles.metaChip, styles.metaChipMuted]}>
                      <Ionicons name="location-outline" size={12} color={COLORS.textMuted} />
                      <Text style={[styles.metaChipText, { color: COLORS.textMuted }]}>
                        {svc.barangay}
                      </Text>
                    </View>
                  ) : null}
                </View>

                {/* Description */}
                {svc.description ? (
                  <>
                    <View style={styles.divider} />
                    <Text style={styles.sectionTitle}>About this service</Text>
                    <Text style={styles.descriptionText}>{svc.description}</Text>
                  </>
                ) : null}

                {/* Details grid */}
                {details.length > 0 ? (
                  <>
                    <View style={styles.divider} />
                    <Text style={styles.sectionTitle}>Details</Text>
                    <View style={styles.detailsGrid}>
                      {details.map(d => (
                        <View key={d.label} style={styles.detailRow}>
                          <View style={styles.detailIconWrap}>
                            <Ionicons name={d.icon as any} size={15} color={COLORS.primary} />
                          </View>
                          <View style={{ flex: 1 }}>
                            <Text style={styles.detailLabel}>{d.label}</Text>
                            <Text style={styles.detailValue}>{d.value}</Text>
                          </View>
                        </View>
                      ))}
                    </View>
                  </>
                ) : null}

                <View style={styles.divider} />

                {/* Action buttons */}
                <View style={styles.modalActions}>
                  <TouchableOpacity
                    style={[styles.modalRestoreBtn, isLoading && { opacity: 0.55 }]}
                    onPress={() => handleRestore(String(svc.id), svc.name, true)}
                    disabled={isLoading}
                  >
                    {isLoading ? (
                      <ActivityIndicator size="small" color={COLORS.white} />
                    ) : (
                      <Ionicons name="refresh-outline" size={18} color={COLORS.white} />
                    )}
                    <Text style={styles.modalRestoreBtnText}>Restore Listing</Text>
                  </TouchableOpacity>

                  <TouchableOpacity style={styles.modalCloseBtn} onPress={closeDetail}>
                    <Text style={styles.modalCloseBtnText}>Close</Text>
                  </TouchableOpacity>
                </View>

              </View>
            </ScrollView>
          </View>
        </View>
      </Modal>
    );
  };

  // ── Screen ────────────────────────────────────────────────────────────────
  return (
    <View style={styles.container}>
      {/* Header */}
      <View style={styles.header}>
        <TouchableOpacity
          style={styles.backBtn}
          onPress={() => router.replace('/(provider)/listings' as any)}
        >
          <Ionicons name="arrow-back" size={22} color={COLORS.text} />
        </TouchableOpacity>
        <View style={{ flex: 1 }}>
          <Text style={styles.headerTitle}>Archived Services</Text>
          {!loading && (
            <Text style={styles.headerSub}>
              {services.length} archived listing{services.length !== 1 ? 's' : ''}
            </Text>
          )}
        </View>
      </View>

      {/* List */}
      {loading ? (
        <View style={styles.center}>
          <ActivityIndicator size="large" color={COLORS.primary} />
        </View>
      ) : (
        <FlatList
          data={services}
          keyExtractor={item => String(item.id)}
          renderItem={renderItem}
          extraData={restoring}
          initialNumToRender={10}
          maxToRenderPerBatch={8}
          windowSize={7}
          removeClippedSubviews
          contentContainerStyle={
            services.length === 0
              ? styles.listEmpty
              : { padding: SPACING.md, paddingBottom: 40, gap: 10 }
          }
          showsVerticalScrollIndicator={false}
          ListEmptyComponent={
            <View style={styles.empty}>
              <View style={styles.emptyIcon}>
                <Ionicons name="archive-outline" size={36} color={COLORS.textMuted} />
              </View>
              <Text style={styles.emptyTitle}>Nothing archived</Text>
              <Text style={styles.emptySub}>
                Services you archive from your listings will appear here.
              </Text>
            </View>
          }
        />
      )}

      {/* Detail modal */}
      {renderDetailModal()}
    </View>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: COLORS.background },
  center:    { flex: 1, justifyContent: 'center', alignItems: 'center' },
  listEmpty: { flex: 1 },

  // ── Header ────────────────────────────────────────────────────────────────
  header: {
    flexDirection: 'row', alignItems: 'center', gap: 12,
    paddingTop: 60, paddingHorizontal: SPACING.md, paddingBottom: SPACING.md,
    backgroundColor: COLORS.warmWhite,
    borderBottomWidth: 1, borderBottomColor: COLORS.border,
  },
  backBtn:     { padding: 4 },
  headerTitle: { fontSize: FONTS.sizes.xl, fontWeight: '700', color: COLORS.text },
  headerSub:   { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, marginTop: 2 },

  // ── List card ─────────────────────────────────────────────────────────────
  card: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: COLORS.white,
    borderRadius: RADIUS.lg,
    padding: SPACING.sm,
    gap: 12,
    ...SHADOW,
  },
  thumb: {
    width: 60, height: 60,
    borderRadius: RADIUS.md,
    backgroundColor: COLORS.sand,
    resizeMode: 'cover',
    flexShrink: 0,
  },
  thumbPlaceholder: {
    width: 60, height: 60,
    borderRadius: RADIUS.md,
    backgroundColor: COLORS.sand,
    justifyContent: 'center', alignItems: 'center',
    flexShrink: 0,
  },
  cardInfo:         { flex: 1, gap: 4 },
  cardName:         { fontSize: FONTS.sizes.sm, fontWeight: '700', color: COLORS.text },
  cardDate:         { fontSize: 10, color: COLORS.textMuted },
  categoryChip: {
    alignSelf: 'flex-start',
    backgroundColor: COLORS.primary + '10',
    borderRadius: RADIUS.full,
    paddingHorizontal: 8, paddingVertical: 2,
  },
  categoryChipText: { fontSize: 10, color: COLORS.primary, fontWeight: '600' },
  restoreIconBtn: {
    width: 36, height: 36,
    borderRadius: 18,
    borderWidth: 1, borderColor: CORAL_DK + '40',
    backgroundColor: CORAL_DK + '0C',
    justifyContent: 'center', alignItems: 'center',
    flexShrink: 0,
  },

  // ── Empty ─────────────────────────────────────────────────────────────────
  empty:      { flex: 1, alignItems: 'center', justifyContent: 'center', padding: SPACING.lg },
  emptyIcon:  { width: 72, height: 72, borderRadius: 36, backgroundColor: COLORS.border, justifyContent: 'center', alignItems: 'center', marginBottom: 16 },
  emptyTitle: { fontSize: FONTS.sizes.lg, fontWeight: '700', color: COLORS.text, marginBottom: 6 },
  emptySub:   { fontSize: FONTS.sizes.sm, color: COLORS.textMuted, textAlign: 'center', lineHeight: 20 },

  // ── Modal sheet ───────────────────────────────────────────────────────────
  modalOverlay: {
    flex: 1,
    backgroundColor: 'rgba(0,0,0,0.45)',
    justifyContent: 'flex-end',
  },
  modalSheet: {
    backgroundColor: COLORS.warmWhite,
    borderTopLeftRadius: 24,
    borderTopRightRadius: 24,
    maxHeight: '90%',
  },
  modalHandle: {
    width: 36, height: 4,
    borderRadius: 2,
    backgroundColor: COLORS.border,
    alignSelf: 'center',
    marginTop: 12,
    marginBottom: 4,
  },

  // Hero image inside modal
  modalHero: { width: '100%', height: 200, position: 'relative' },
  modalHeroImage: { width: '100%', height: '100%', resizeMode: 'cover' },
  modalHeroPlaceholder: {
    width: '100%', height: '100%',
    backgroundColor: COLORS.sand,
    justifyContent: 'center', alignItems: 'center',
  },
  archivedBadge: {
    position: 'absolute', top: 12, right: 12,
    flexDirection: 'row', alignItems: 'center', gap: 5,
    backgroundColor: 'rgba(0,0,0,0.50)',
    borderRadius: RADIUS.full,
    paddingHorizontal: 10, paddingVertical: 5,
  },
  archivedBadgeText: { fontSize: 11, fontWeight: '700', color: COLORS.warning },
  detailLoadingBadge: {
    position: 'absolute', top: 12, left: 12,
    width: 28, height: 28, borderRadius: 14,
    backgroundColor: 'rgba(0,0,0,0.40)',
    justifyContent: 'center', alignItems: 'center',
  },

  // Modal body
  modalBody: { padding: SPACING.md },

  categoryTag: {
    alignSelf: 'flex-start',
    fontSize: 11, color: COLORS.primary, fontWeight: '700',
    backgroundColor: COLORS.primary + '12',
    borderRadius: RADIUS.full,
    paddingHorizontal: 10, paddingVertical: 3,
    marginBottom: 8, textTransform: 'uppercase', letterSpacing: 0.4,
  },
  modalName: {
    fontSize: 20, fontWeight: '800', color: COLORS.text,
    lineHeight: 26, marginBottom: 12,
  },

  modalMetaRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 4 },
  metaChip:     {
    flexDirection: 'row', alignItems: 'center', gap: 5,
    backgroundColor: COLORS.primary + '10', borderRadius: RADIUS.full,
    paddingHorizontal: 10, paddingVertical: 4,
  },
  metaChipMuted: { backgroundColor: COLORS.background },
  metaChipText:  { fontSize: 12, color: COLORS.primary, fontWeight: '600' },

  divider:      { height: 1, backgroundColor: COLORS.border, marginVertical: 16 },
  sectionTitle: { fontSize: FONTS.sizes.md, fontWeight: '700', color: COLORS.text, marginBottom: 10 },
  descriptionText: { fontSize: FONTS.sizes.sm, color: COLORS.textMuted, lineHeight: 22 },

  detailsGrid:    { gap: 12 },
  detailRow:      { flexDirection: 'row', alignItems: 'flex-start', gap: 12 },
  detailIconWrap: {
    width: 34, height: 34, borderRadius: RADIUS.md,
    backgroundColor: COLORS.primary + '10',
    justifyContent: 'center', alignItems: 'center', flexShrink: 0,
  },
  detailLabel: { fontSize: 11, color: COLORS.textMuted, fontWeight: '500', textTransform: 'uppercase', letterSpacing: 0.4 },
  detailValue: { fontSize: FONTS.sizes.sm, color: COLORS.text, fontWeight: '600', marginTop: 1 },

  // Modal action buttons
  modalActions: { gap: 10 },
  modalRestoreBtn: {
    flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8,
    backgroundColor: CORAL_DK,
    borderRadius: RADIUS.lg,
    paddingVertical: 14,
  },
  modalRestoreBtnText: { fontSize: FONTS.sizes.sm, fontWeight: '700', color: COLORS.white },
  modalCloseBtn: {
    alignItems: 'center',
    paddingVertical: 12,
  },
  modalCloseBtnText: { fontSize: FONTS.sizes.md, color: COLORS.textMuted, fontWeight: '600' },
});