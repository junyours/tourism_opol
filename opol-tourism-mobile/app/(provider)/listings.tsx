import { useEffect, useState, useCallback } from 'react';
import {
  View, Text, StyleSheet, FlatList, TouchableOpacity,
  RefreshControl, ActivityIndicator, Image, Alert, Modal,
} from 'react-native';
import { useRouter } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { providerApi } from '../../src/services/providerApi';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../src/constants/theme';

type Tab = 'services' | 'products';
type StatusFilter = 'all' | 'pending' | 'approved' | 'rejected';

const STATUS_COLORS: Record<string, string> = {
  pending:  COLORS.warning,
  approved: COLORS.success,
  rejected: COLORS.danger,
};

const DURATIONS = [
  { label: '1 Day',            value: 1  },
  { label: '7 Days',           value: 7  },
  { label: '1 Month',          value: 30 },
  { label: 'Until I activate', value: -1 },
];

export default function ListingsScreen() {
  const router = useRouter();
  const [activeTab, setActiveTab]       = useState<Tab>('services');
  const [statusFilter, setStatusFilter] = useState<StatusFilter>('all');
  const [services, setServices]         = useState<any[]>([]);
  const [products, setProducts]         = useState<any[]>([]);
  const [loading, setLoading]           = useState(true);
  const [refreshing, setRefreshing]     = useState(false);
  const [availModal, setAvailModal]     = useState(false);
  const [selectedItem, setSelectedItem] = useState<any>(null);
  const [selectedType, setSelectedType] = useState<Tab>('services');

  const load = useCallback(async () => {
    try {
      const [sRes, pRes] = await Promise.all([
        providerApi.getMyServices(),
        providerApi.getMyProducts(),
      ]);
      setServices(sRes.data ?? []);
      setProducts(pRes.data ?? []);
    } catch {
      Alert.alert('Error', 'Failed to load listings.');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => { load(); }, []);

  const handleDelete = (type: Tab, id: string, name: string) => {
    Alert.alert('Delete', `Delete "${name}"?`, [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Delete', style: 'destructive',
        onPress: async () => {
          try {
            if (type === 'products') await providerApi.deleteProduct(id);
            else await providerApi.deleteService(id);
            load();
          } catch {
            Alert.alert('Error', 'Could not delete listing.');
          }
        },
      },
    ]);
  };

  const openAvailModal = (item: any, type: Tab) => {
    setSelectedItem(item);
    setSelectedType(type);
    setAvailModal(true);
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
      if (selectedType === 'products') await providerApi.updateProduct(selectedItem.id, payload);
      else await providerApi.updateService(selectedItem.id, payload);
      load();
    } catch {
      Alert.alert('Error', 'Could not update availability.');
    }
  };

  const rawData   = activeTab === 'services' ? services : products;
  const data      = statusFilter === 'all' ? rawData : rawData.filter(i => i.status === statusFilter);

  const countBy = (status: string) => rawData.filter(i => i.status === status).length;

  const filterCards = [
    { key: 'all',      label: 'All',      count: rawData.length,       color: COLORS.primary     },
    { key: 'pending',  label: 'Pending',  count: countBy('pending'),   color: COLORS.warning     },
    { key: 'approved', label: 'Approved', count: countBy('approved'),  color: COLORS.success     },
    { key: 'rejected', label: 'Rejected', count: countBy('rejected'),  color: COLORS.danger      },
  ];

  const renderItem = ({ item }: { item: any }) => {
    const isActive = item.is_active;
    return (
      <View style={styles.card}>
        {item.image_url ? (
          <Image source={{ uri: item.image_url }} style={styles.image} />
        ) : (
          <View style={[styles.image, styles.imagePlaceholder]}>
            <Ionicons
              name={activeTab === 'products' ? 'cube-outline' : 'construct-outline'}
              size={32}
              color={COLORS.textMuted}
            />
          </View>
        )}
        <View style={styles.cardBody}>
          <View style={styles.cardTop}>
            <Text style={styles.cardName} numberOfLines={1}>{item.name}</Text>
            <View style={[styles.statusBadge, { backgroundColor: (STATUS_COLORS[item.status] ?? COLORS.textMuted) + '20' }]}>
              <Text style={[styles.statusText, { color: STATUS_COLORS[item.status] ?? COLORS.textMuted }]}>
                {item.status?.charAt(0).toUpperCase() + item.status?.slice(1)}
              </Text>
            </View>
          </View>

          <Text style={styles.cardDesc} numberOfLines={2}>{item.description ?? 'No description.'}</Text>

          {activeTab === 'products' ? (
            <Text style={styles.cardMeta}>₱{item.price} · {item.unit ?? ''} · Stock: {item.stock_quantity ?? 0}</Text>
          ) : (
            <Text style={styles.cardMeta}>₱{item.price_min} – ₱{item.price_max} · {item.unit ?? ''}</Text>
          )}

          {/* Availability Row */}
          <View style={styles.availRow}>
            <View style={styles.availLeft}>
              <View style={[styles.availDot, { backgroundColor: isActive ? COLORS.success : COLORS.danger }]} />
              <Text style={[styles.availText, { color: isActive ? COLORS.success : COLORS.danger }]}>
                {isActive ? 'Available' : 'Unavailable'}
              </Text>
              {item.available_until && !isActive && (
                <Text style={styles.availUntil}>
                  · until {new Date(item.available_until).toLocaleDateString()}
                </Text>
              )}
            </View>
            <TouchableOpacity
              style={[styles.availToggle, { backgroundColor: isActive ? COLORS.danger + '15' : COLORS.success + '15' }]}
              onPress={() => openAvailModal(item, activeTab)}
            >
              <Text style={[styles.availToggleText, { color: isActive ? COLORS.danger : COLORS.success }]}>
                {isActive ? 'Deactivate' : 'Activate'}
              </Text>
            </TouchableOpacity>
          </View>

          <View style={styles.cardActions}>
            <TouchableOpacity
              style={styles.editBtn}
              onPress={() => router.push({
                pathname: activeTab === 'products'
                  ? '/(provider)/listings/edit-product'
                  : '/(provider)/listings/edit-service',
                params: { id: item.id },
              } as any)}
            >
              <Ionicons name="pencil-outline" size={14} color={COLORS.primary} />
              <Text style={styles.editBtnText}>Edit</Text>
            </TouchableOpacity>
            <TouchableOpacity
              style={styles.deleteBtn}
              onPress={() => handleDelete(activeTab, item.id, item.name)}
            >
              <Ionicons name="trash-outline" size={14} color={COLORS.danger} />
              <Text style={styles.deleteBtnText}>Delete</Text>
            </TouchableOpacity>
          </View>
        </View>
      </View>
    );
  };

  return (
    <View style={styles.container}>

      {/* Header */}
      <View style={styles.header}>
        <Text style={styles.headerTitle}>My Listings</Text>
        <TouchableOpacity
          style={styles.addBtn}
          onPress={() => router.push(
            activeTab === 'products'
              ? '/(provider)/listings/add-product'
              : '/(provider)/listings/add-service'
          )}
        >
          <Ionicons name="add" size={20} color={COLORS.white} />
          <Text style={styles.addBtnText}>Add</Text>
        </TouchableOpacity>
      </View>

      {/* Service/Product Tabs */}
      <View style={styles.tabRow}>
        {(['services', 'products'] as Tab[]).map(tab => (
          <TouchableOpacity
            key={tab}
            style={[styles.tab, activeTab === tab && styles.tabActive]}
            onPress={() => { setActiveTab(tab); setStatusFilter('all'); }}
          >
            <Ionicons
              name={tab === 'products' ? 'cube-outline' : 'construct-outline'}
              size={16}
              color={activeTab === tab ? COLORS.primary : COLORS.textMuted}
            />
            <Text style={[styles.tabText, activeTab === tab && styles.tabTextActive]}>
              {tab.charAt(0).toUpperCase() + tab.slice(1)}
            </Text>
            <View style={[styles.tabCount, activeTab === tab && styles.tabCountActive]}>
              <Text style={[styles.tabCountText, activeTab === tab && styles.tabCountTextActive]}>
                {tab === 'services' ? services.length : products.length}
              </Text>
            </View>
          </TouchableOpacity>
        ))}
      </View>

      {/* Status Filter Cards */}
      {!loading && (
        <View style={styles.filterRow}>
          {filterCards.map(f => {
            const isActive = statusFilter === f.key;
            return (
              <TouchableOpacity
                key={f.key}
                style={[
                  styles.filterCard,
                  { borderColor: isActive ? f.color : COLORS.border },
                  isActive && { backgroundColor: f.color + '15' },
                ]}
                onPress={() => setStatusFilter(f.key as StatusFilter)}
              >
                <Text style={[styles.filterCount, { color: isActive ? f.color : COLORS.text }]}>
                  {f.count}
                </Text>
                <Text style={[styles.filterLabel, { color: isActive ? f.color : COLORS.textMuted }]}>
                  {f.label}
                </Text>
              </TouchableOpacity>
            );
          })}
        </View>
      )}

      {/* List */}
      {loading ? (
        <View style={styles.center}>
          <ActivityIndicator size="large" color={COLORS.primary} />
        </View>
      ) : (
        <FlatList
          data={data}
          keyExtractor={item => item.id}
          renderItem={renderItem}
          contentContainerStyle={{ padding: SPACING.md, paddingBottom: 32 }}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} />}
          ListEmptyComponent={
            <View style={styles.empty}>
              <Ionicons
                name={activeTab === 'products' ? 'cube-outline' : 'construct-outline'}
                size={48}
                color={COLORS.textMuted}
              />
              <Text style={styles.emptyText}>
                No {statusFilter === 'all' ? '' : statusFilter} {activeTab}
              </Text>
              {statusFilter === 'all' && (
                <TouchableOpacity
                  style={styles.emptyBtn}
                  onPress={() => router.push(
                    activeTab === 'products'
                      ? '/(provider)/listings/add-product'
                      : '/(provider)/listings/add-service'
                  )}
                >
                  <Text style={styles.emptyBtnText}>Add your first {activeTab.slice(0, -1)}</Text>
                </TouchableOpacity>
              )}
            </View>
          }
        />
      )}

      {/* Availability Modal */}
      <Modal visible={availModal} transparent animationType="slide">
        <View style={styles.modalOverlay}>
          <View style={styles.modalCard}>
            {selectedItem?.is_active ? (
              <>
                <Text style={styles.modalTitle}>Deactivate Listing</Text>
                <Text style={styles.modalSubtitle}>
                  How long do you want to deactivate "{selectedItem?.name}"?
                </Text>
                {DURATIONS.map(d => (
                  <TouchableOpacity
                    key={d.value}
                    style={styles.durationBtn}
                    onPress={() => handleToggleAvailability(d.value)}
                  >
                    <Ionicons name="time-outline" size={18} color={COLORS.primary} />
                    <Text style={styles.durationBtnText}>{d.label}</Text>
                  </TouchableOpacity>
                ))}
              </>
            ) : (
              <>
                <Text style={styles.modalTitle}>Activate Listing</Text>
                <Text style={styles.modalSubtitle}>
                  Make "{selectedItem?.name}" available again?
                </Text>
                <TouchableOpacity
                  style={[styles.durationBtn, { backgroundColor: COLORS.success + '15', borderColor: COLORS.success }]}
                  onPress={() => handleToggleAvailability(0)}
                >
                  <Ionicons name="checkmark-circle-outline" size={18} color={COLORS.success} />
                  <Text style={[styles.durationBtnText, { color: COLORS.success }]}>Yes, activate now</Text>
                </TouchableOpacity>
              </>
            )}
            <TouchableOpacity style={styles.modalCancelBtn} onPress={() => setAvailModal(false)}>
              <Text style={styles.modalCancelText}>Cancel</Text>
            </TouchableOpacity>
          </View>
        </View>
      </Modal>

    </View>
  );
}

const styles = StyleSheet.create({
  container:          { flex: 1, backgroundColor: COLORS.background },
  center:             { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:             { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingTop: 60, paddingHorizontal: SPACING.md, paddingBottom: SPACING.md, backgroundColor: COLORS.white, borderBottomWidth: 1, borderBottomColor: COLORS.border },
  headerTitle:        { fontSize: FONTS.sizes.xl, fontWeight: '700', color: COLORS.text },
  addBtn:             { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: COLORS.primary, borderRadius: RADIUS.full, paddingHorizontal: 14, paddingVertical: 8 },
  addBtnText:         { color: COLORS.white, fontSize: FONTS.sizes.sm, fontWeight: '600' },
  tabRow:             { flexDirection: 'row', backgroundColor: COLORS.white, borderBottomWidth: 1, borderBottomColor: COLORS.border, paddingHorizontal: SPACING.md },
  tab:                { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 14, borderBottomWidth: 2, borderBottomColor: 'transparent' },
  tabActive:          { borderBottomColor: COLORS.primary },
  tabText:            { fontSize: FONTS.sizes.sm, fontWeight: '600', color: COLORS.textMuted },
  tabTextActive:      { color: COLORS.primary },
  tabCount:           { backgroundColor: COLORS.border, borderRadius: RADIUS.full, paddingHorizontal: 6, paddingVertical: 1 },
  tabCountActive:     { backgroundColor: COLORS.primary + '20' },
  tabCountText:       { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, fontWeight: '600' },
  tabCountTextActive: { color: COLORS.primary },
  filterRow:          { flexDirection: 'row', gap: 8, paddingHorizontal: SPACING.md, paddingVertical: SPACING.sm, backgroundColor: COLORS.white, borderBottomWidth: 1, borderBottomColor: COLORS.border },
  filterCard:         { flex: 1, alignItems: 'center', paddingVertical: 8, borderRadius: RADIUS.md, borderWidth: 1.5, backgroundColor: COLORS.white },
  filterCount:        { fontSize: FONTS.sizes.lg, fontWeight: '700' },
  filterLabel:        { fontSize: 10, fontWeight: '600', marginTop: 1 },
  card:               { backgroundColor: COLORS.white, borderRadius: RADIUS.lg, marginBottom: 12, overflow: 'hidden', ...SHADOW },
  image:              { width: '100%', height: 160 },
  imagePlaceholder:   { backgroundColor: COLORS.border, justifyContent: 'center', alignItems: 'center' },
  cardBody:           { padding: SPACING.md },
  cardTop:            { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 4 },
  cardName:           { flex: 1, fontSize: FONTS.sizes.md, fontWeight: '700', color: COLORS.text, marginRight: 8 },
  statusBadge:        { borderRadius: RADIUS.full, paddingHorizontal: 8, paddingVertical: 3 },
  statusText:         { fontSize: FONTS.sizes.xs, fontWeight: '600' },
  cardDesc:           { fontSize: FONTS.sizes.sm, color: COLORS.textMuted, marginBottom: 6, lineHeight: 20 },
  cardMeta:           { fontSize: FONTS.sizes.sm, color: COLORS.primary, fontWeight: '600', marginBottom: 10 },
  availRow:           { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10, backgroundColor: COLORS.background, borderRadius: RADIUS.md, padding: 8 },
  availLeft:          { flexDirection: 'row', alignItems: 'center', gap: 6 },
  availDot:           { width: 8, height: 8, borderRadius: 4 },
  availText:          { fontSize: FONTS.sizes.xs, fontWeight: '700' },
  availUntil:         { fontSize: FONTS.sizes.xs, color: COLORS.textMuted },
  availToggle:        { borderRadius: RADIUS.full, paddingHorizontal: 12, paddingVertical: 5 },
  availToggleText:    { fontSize: FONTS.sizes.xs, fontWeight: '700' },
  cardActions:        { flexDirection: 'row', gap: 8 },
  editBtn:            { flexDirection: 'row', alignItems: 'center', gap: 4, borderWidth: 1, borderColor: COLORS.primary, borderRadius: RADIUS.full, paddingHorizontal: 12, paddingVertical: 6 },
  editBtnText:        { fontSize: FONTS.sizes.xs, color: COLORS.primary, fontWeight: '600' },
  deleteBtn:          { flexDirection: 'row', alignItems: 'center', gap: 4, borderWidth: 1, borderColor: COLORS.danger, borderRadius: RADIUS.full, paddingHorizontal: 12, paddingVertical: 6 },
  deleteBtnText:      { fontSize: FONTS.sizes.xs, color: COLORS.danger, fontWeight: '600' },
  empty:              { alignItems: 'center', paddingTop: 60 },
  emptyText:          { fontSize: FONTS.sizes.lg, color: COLORS.textMuted, marginTop: 12, marginBottom: 16 },
  emptyBtn:           { backgroundColor: COLORS.primary, borderRadius: RADIUS.full, paddingHorizontal: 20, paddingVertical: 10 },
  emptyBtnText:       { color: COLORS.white, fontWeight: '600', fontSize: FONTS.sizes.sm },
  modalOverlay:       { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  modalCard:          { backgroundColor: COLORS.white, borderTopLeftRadius: RADIUS.xl, borderTopRightRadius: RADIUS.xl, padding: SPACING.lg, paddingBottom: 40 },
  modalTitle:         { fontSize: FONTS.sizes.lg, fontWeight: '700', color: COLORS.text, marginBottom: 6 },
  modalSubtitle:      { fontSize: FONTS.sizes.sm, color: COLORS.textMuted, marginBottom: SPACING.md, lineHeight: 20 },
  durationBtn:        { flexDirection: 'row', alignItems: 'center', gap: 10, borderWidth: 1, borderColor: COLORS.border, borderRadius: RADIUS.lg, padding: SPACING.md, marginBottom: 10, backgroundColor: COLORS.primary + '08' },
  durationBtnText:    { fontSize: FONTS.sizes.md, fontWeight: '600', color: COLORS.primary },
  modalCancelBtn:     { alignItems: 'center', padding: SPACING.md, marginTop: 4 },
  modalCancelText:    { fontSize: FONTS.sizes.md, color: COLORS.textMuted, fontWeight: '600' },
});
