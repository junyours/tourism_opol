import { useEffect, useState, useCallback } from 'react';
import {
  View, Text, StyleSheet, FlatList, TouchableOpacity,
  RefreshControl, ActivityIndicator, Alert, Modal,
  TextInput, Linking, ScrollView,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { providerApi } from '../../src/services/providerApi';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../src/constants/theme';

type BookingTab = 'all' | 'pending' | 'confirmed' | 'cancelled';

const STATUS_COLORS: Record<string, string> = {
  pending:   COLORS.warning,
  confirmed: COLORS.success,
  cancelled: COLORS.danger,
  completed: COLORS.secondary,
};

export default function BookingsScreen() {
  const [activeTab, setActiveTab]           = useState<BookingTab>('all');
  const [bookings, setBookings]             = useState<any[]>([]);
  const [loading, setLoading]               = useState(true);
  const [refreshing, setRefreshing]         = useState(false);
  const [detailModal, setDetailModal]       = useState(false);
  const [selectedBooking, setSelectedBooking] = useState<any>(null);
  const [cancelModal, setCancelModal]       = useState(false);
  const [cancelReason, setCancelReason]     = useState('');
  const [cancelId, setCancelId]             = useState('');
  const [cancelling, setCancelling]         = useState(false);

  const load = useCallback(async () => {
    try {
      const res = await providerApi.getMyBookings();
      setBookings(res.data ?? []);
    } catch {
      Alert.alert('Error', 'Failed to load bookings.');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => { load(); }, []);

  const filtered = activeTab === 'all'
    ? bookings
    : bookings.filter(b => b.status === activeTab);

  const handleConfirm = (id: string, name: string) => {
    Alert.alert('Confirm Booking', `Confirm booking from ${name}?`, [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Confirm',
        onPress: async () => {
          try {
            await providerApi.updateBookingStatus(id, 'confirmed');
            load();
            setDetailModal(false);
          } catch {
            Alert.alert('Error', 'Could not confirm booking.');
          }
        },
      },
    ]);
  };

  const openCancelModal = (id: string) => {
    setCancelId(id);
    setCancelReason('');
    setDetailModal(false);
    setTimeout(() => setCancelModal(true), 300);
  };

  const handleCancel = async () => {
    if (!cancelReason.trim()) {
      Alert.alert('Required', 'Please provide a reason for cancellation.');
      return;
    }
    setCancelling(true);
    try {
      await providerApi.updateBookingStatus(cancelId, 'cancelled', cancelReason);
      setCancelModal(false);
      load();
    } catch {
      Alert.alert('Error', 'Could not cancel booking.');
    } finally {
      setCancelling(false);
    }
  };

  const tabs: BookingTab[] = ['all', 'pending', 'confirmed', 'cancelled'];

  const renderBooking = ({ item }: { item: any }) => (
    <TouchableOpacity
      style={styles.card}
      onPress={() => { setSelectedBooking(item); setDetailModal(true); }}
    >
      <View style={styles.cardHeader}>
        <View style={styles.avatarCircle}>
          <Text style={styles.avatarText}>
            {(item.tourist_name ?? 'T').charAt(0).toUpperCase()}
          </Text>
        </View>
        <View style={styles.cardInfo}>
          <Text style={styles.touristName}>{item.tourist_name ?? 'Tourist'}</Text>
          <Text style={styles.listingName} numberOfLines={1}>{item.listing_name ?? 'Booking'}</Text>
          <Text style={styles.bookingDate}>{item.booking_date ?? 'No date set'}</Text>
        </View>
        <View style={[styles.statusBadge, { backgroundColor: (STATUS_COLORS[item.status] ?? COLORS.textMuted) + '20' }]}>
          <Text style={[styles.statusText, { color: STATUS_COLORS[item.status] ?? COLORS.textMuted }]}>
            {item.status?.charAt(0).toUpperCase() + item.status?.slice(1)}
          </Text>
        </View>
      </View>

      {item.status === 'pending' && (
        <View style={styles.quickActions}>
          <TouchableOpacity
            style={[styles.quickBtn, { backgroundColor: COLORS.success + '15', borderColor: COLORS.success }]}
            onPress={() => handleConfirm(item.id, item.tourist_name)}
          >
            <Ionicons name="checkmark-outline" size={14} color={COLORS.success} />
            <Text style={[styles.quickBtnText, { color: COLORS.success }]}>Confirm</Text>
          </TouchableOpacity>
          <TouchableOpacity
            style={[styles.quickBtn, { backgroundColor: COLORS.danger + '15', borderColor: COLORS.danger }]}
            onPress={() => openCancelModal(item.id)}
          >
            <Ionicons name="close-outline" size={14} color={COLORS.danger} />
            <Text style={[styles.quickBtnText, { color: COLORS.danger }]}>Decline</Text>
          </TouchableOpacity>
          <TouchableOpacity
            style={[styles.quickBtn, { backgroundColor: COLORS.secondary + '15', borderColor: COLORS.secondary }]}
            onPress={() => { setSelectedBooking(item); setDetailModal(true); }}
          >
            <Ionicons name="eye-outline" size={14} color={COLORS.secondary} />
            <Text style={[styles.quickBtnText, { color: COLORS.secondary }]}>Details</Text>
          </TouchableOpacity>
        </View>
      )}
    </TouchableOpacity>
  );

  return (
    <View style={styles.container}>
      {/* Header */}
      <View style={styles.header}>
        <Text style={styles.headerTitle}>Bookings</Text>
      </View>

      {/* Tab Row */}
      <View style={styles.tabRow}>
        {tabs.map(tab => (
          <TouchableOpacity
            key={tab}
            style={[styles.tab, activeTab === tab && styles.tabActive]}
            onPress={() => setActiveTab(tab)}
          >
            <Text style={[styles.tabText, activeTab === tab && styles.tabTextActive]}>
              {tab.charAt(0).toUpperCase() + tab.slice(1)}
            </Text>
            <View style={[styles.tabBadge, activeTab === tab && styles.tabBadgeActive]}>
              <Text style={[styles.tabBadgeText, activeTab === tab && styles.tabBadgeTextActive]}>
                {tab === 'all' ? bookings.length : bookings.filter(b => b.status === tab).length}
              </Text>
            </View>
          </TouchableOpacity>
        ))}
      </View>

      {loading ? (
        <View style={styles.center}>
          <ActivityIndicator size="large" color={COLORS.primary} />
        </View>
      ) : (
        <FlatList
          data={filtered}
          keyExtractor={item => item.id}
          renderItem={renderBooking}
          contentContainerStyle={{ padding: SPACING.md, paddingBottom: 32 }}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={COLORS.primary} />}
          ListEmptyComponent={
            <View style={styles.empty}>
              <Ionicons name="receipt-outline" size={48} color={COLORS.textMuted} />
              <Text style={styles.emptyText}>No {activeTab === 'all' ? '' : activeTab} bookings yet</Text>
            </View>
          }
        />
      )}

      {/* Detail Modal */}
      <Modal visible={detailModal} transparent animationType="slide">
        <View style={styles.modalOverlay}>
          <View style={styles.modalCard}>
            <View style={styles.modalHeader}>
              <Text style={styles.modalTitle}>Booking Details</Text>
              <TouchableOpacity onPress={() => setDetailModal(false)}>
                <Ionicons name="close" size={22} color={COLORS.text} />
              </TouchableOpacity>
            </View>

            {selectedBooking && (
              <ScrollView showsVerticalScrollIndicator={false}>
                {/* Tourist Info */}
                <View style={styles.touristCard}>
                  <View style={styles.touristAvatar}>
                    <Text style={styles.touristAvatarText}>
                      {(selectedBooking.tourist_name ?? 'T').charAt(0).toUpperCase()}
                    </Text>
                  </View>
                  <View style={styles.touristInfo}>
                    <Text style={styles.touristCardName}>{selectedBooking.tourist_name ?? '—'}</Text>
                    <Text style={styles.touristCardEmail}>{selectedBooking.tourist_email ?? '—'}</Text>
                    {selectedBooking.tourist_phone && (
                      <Text style={styles.touristCardPhone}>{selectedBooking.tourist_phone}</Text>
                    )}
                  </View>
                </View>

                {/* Contact Buttons */}
                <View style={styles.contactRow}>
                  {selectedBooking.tourist_phone && (
                    <TouchableOpacity
                      style={styles.contactBtn}
                      onPress={() => Linking.openURL(`tel:${selectedBooking.tourist_phone}`)}
                    >
                      <Ionicons name="call" size={18} color={COLORS.white} />
                      <Text style={styles.contactBtnText}>Call Tourist</Text>
                    </TouchableOpacity>
                  )}
                  {selectedBooking.tourist_email && (
                    <TouchableOpacity
                      style={[styles.contactBtn, { backgroundColor: COLORS.secondary }]}
                      onPress={() => Linking.openURL(`mailto:${selectedBooking.tourist_email}`)}
                    >
                      <Ionicons name="mail" size={18} color={COLORS.white} />
                      <Text style={styles.contactBtnText}>Email</Text>
                    </TouchableOpacity>
                  )}
                </View>

                {/* Booking Info */}
                <View style={styles.detailSection}>
                  {[
                    { icon: 'cube-outline',     label: 'Listing', value: selectedBooking.listing_name ?? '—' },
                    { icon: 'layers-outline',   label: 'Type',    value: selectedBooking?.listing_type ? selectedBooking.listing_type.charAt(0).toUpperCase() + selectedBooking.listing_type.slice(1) : '—' },
                    { icon: 'calendar-outline', label: 'Date',    value: selectedBooking.booking_date ?? '—' },
                    { icon: 'people-outline',   label: 'Guests',  value: selectedBooking.number_of_guests ?? 1 },
                  ].map(row => (
                    <View key={row.label} style={styles.detailRow}>
                      <Ionicons name={row.icon as any} size={16} color={COLORS.textMuted} />
                      <Text style={styles.detailLabel}>{row.label}</Text>
                      <Text style={styles.detailValue}>{row.value}</Text>
                    </View>
                  ))}
                  {selectedBooking.notes && (
                    <View style={styles.notesBox}>
                      <Text style={styles.notesLabel}>Notes from Tourist</Text>
                      <Text style={styles.notesText}>{selectedBooking.notes}</Text>
                    </View>
                  )}
                  {selectedBooking.cancel_reason && (
                    <View style={[styles.notesBox, { backgroundColor: COLORS.danger + '10' }]}>
                      <Text style={[styles.notesLabel, { color: COLORS.danger }]}>Cancel Reason</Text>
                      <Text style={styles.notesText}>{selectedBooking.cancel_reason}</Text>
                    </View>
                  )}
                </View>

                {/* Actions */}
                {selectedBooking.status === 'pending' && (
                  <View style={styles.modalActions}>
                    <TouchableOpacity
                      style={[styles.modalActionBtn, { backgroundColor: COLORS.success }]}
                      onPress={() => handleConfirm(selectedBooking.id, selectedBooking.tourist_name)}
                    >
                      <Ionicons name="checkmark-circle" size={18} color={COLORS.white} />
                      <Text style={styles.modalActionBtnText}>Confirm</Text>
                    </TouchableOpacity>
                    <TouchableOpacity
                      style={[styles.modalActionBtn, { backgroundColor: COLORS.danger }]}
                      onPress={() => openCancelModal(selectedBooking.id)}
                    >
                      <Ionicons name="close-circle" size={18} color={COLORS.white} />
                      <Text style={styles.modalActionBtnText}>Decline</Text>
                    </TouchableOpacity>
                  </View>
                )}
              </ScrollView>
            )}
          </View>
        </View>
      </Modal>

      {/* Cancel Reason Modal */}
      <Modal visible={cancelModal} transparent animationType="slide">
        <View style={styles.modalOverlay}>
          <View style={styles.modalCard}>
            <View style={styles.modalHeader}>
              <Text style={styles.modalTitle}>Reason for Declining</Text>
              <TouchableOpacity onPress={() => setCancelModal(false)}>
                <Ionicons name="close" size={22} color={COLORS.text} />
              </TouchableOpacity>
            </View>
            <Text style={styles.cancelHint}>
              Please provide a reason so the tourist knows why their booking was declined.
            </Text>
            <TextInput
              style={styles.reasonInput}
              placeholder="e.g. Fully booked on that date, item out of stock..."
              placeholderTextColor={COLORS.textMuted}
              value={cancelReason}
              onChangeText={setCancelReason}
              multiline
              numberOfLines={4}
              textAlignVertical="top"
            />
            <TouchableOpacity
              style={[styles.modalActionBtn, { backgroundColor: COLORS.danger, marginTop: SPACING.md }, cancelling && { opacity: 0.7 }]}
              onPress={handleCancel}
              disabled={cancelling}
            >
              <Ionicons name="close-circle" size={18} color={COLORS.white} />
              <Text style={styles.modalActionBtnText}>
                {cancelling ? 'Declining...' : 'Decline Booking'}
              </Text>
            </TouchableOpacity>
            <TouchableOpacity style={styles.modalCancelBtn} onPress={() => setCancelModal(false)}>
              <Text style={styles.modalCancelText}>Go Back</Text>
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

  // Header
  header:             { paddingTop: 60, paddingHorizontal: SPACING.md, paddingBottom: SPACING.md, backgroundColor: COLORS.warmWhite, borderBottomWidth: 1, borderBottomColor: COLORS.border },
  headerTitle:        { fontSize: FONTS.sizes.xl, fontWeight: '700', color: COLORS.text },

  // Tabs
  tabRow:             { flexDirection: 'row', backgroundColor: COLORS.warmWhite, borderBottomWidth: 1, borderBottomColor: COLORS.border },
  tab:                { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 4, paddingVertical: 12, borderBottomWidth: 2, borderBottomColor: 'transparent' },
  tabActive:          { borderBottomColor: COLORS.primary },
  tabText:            { fontSize: FONTS.sizes.xs, fontWeight: '600', color: COLORS.textMuted },
  tabTextActive:      { color: COLORS.primary },
  tabBadge:           { backgroundColor: COLORS.border, borderRadius: RADIUS.full, paddingHorizontal: 5, paddingVertical: 1 },
  tabBadgeActive:     { backgroundColor: COLORS.primary + '20' },
  tabBadgeText:       { fontSize: 10, color: COLORS.textMuted, fontWeight: '600' },
  tabBadgeTextActive: { color: COLORS.primary },

  // Cards
  card:               { backgroundColor: COLORS.white, borderRadius: RADIUS.lg, marginBottom: 12, padding: SPACING.md, ...SHADOW },
  cardHeader:         { flexDirection: 'row', alignItems: 'center', gap: 12 },
  avatarCircle:       { width: 44, height: 44, borderRadius: 22, backgroundColor: COLORS.primary + '18', justifyContent: 'center', alignItems: 'center' },
  avatarText:         { fontSize: FONTS.sizes.lg, fontWeight: '700', color: COLORS.primary },
  cardInfo:           { flex: 1 },
  touristName:        { fontSize: FONTS.sizes.md, fontWeight: '700', color: COLORS.text },
  listingName:        { fontSize: FONTS.sizes.sm, color: COLORS.textMuted },
  bookingDate:        { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, marginTop: 2 },
  statusBadge:        { borderRadius: RADIUS.full, paddingHorizontal: 8, paddingVertical: 4 },
  statusText:         { fontSize: FONTS.sizes.xs, fontWeight: '700' },
  quickActions:       { flexDirection: 'row', gap: 8, marginTop: SPACING.sm },
  quickBtn:           { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 4, borderWidth: 1, borderRadius: RADIUS.md, paddingVertical: 7 },
  quickBtnText:       { fontSize: FONTS.sizes.xs, fontWeight: '600' },

  // Empty
  empty:              { alignItems: 'center', paddingTop: 60 },
  emptyText:          { fontSize: FONTS.sizes.lg, color: COLORS.textMuted, marginTop: 12 },

  // Modals
  modalOverlay:       { flex: 1, backgroundColor: 'rgba(45,31,28,0.5)', justifyContent: 'flex-end' },
  modalCard:          { backgroundColor: COLORS.warmWhite, borderTopLeftRadius: RADIUS.xl, borderTopRightRadius: RADIUS.xl, padding: SPACING.lg, paddingBottom: 40, maxHeight: '90%' },
  modalHeader:        { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: SPACING.md },
  modalTitle:         { fontSize: FONTS.sizes.lg, fontWeight: '700', color: COLORS.text },
  touristCard:        { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: COLORS.background, borderRadius: RADIUS.lg, padding: SPACING.md, marginBottom: SPACING.sm },
  touristAvatar:      { width: 52, height: 52, borderRadius: 26, backgroundColor: COLORS.primary, justifyContent: 'center', alignItems: 'center' },
  touristAvatarText:  { fontSize: FONTS.sizes.xl, fontWeight: '700', color: COLORS.white },
  touristInfo:        { flex: 1 },
  touristCardName:    { fontSize: FONTS.sizes.md, fontWeight: '700', color: COLORS.text },
  touristCardEmail:   { fontSize: FONTS.sizes.sm, color: COLORS.textMuted },
  touristCardPhone:   { fontSize: FONTS.sizes.sm, color: COLORS.primary, fontWeight: '600' },
  contactRow:         { flexDirection: 'row', gap: 10, marginBottom: SPACING.md },
  contactBtn:         { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, backgroundColor: COLORS.primary, borderRadius: RADIUS.lg, paddingVertical: 12 },
  contactBtnText:     { color: COLORS.white, fontWeight: '700', fontSize: FONTS.sizes.sm },
  detailSection:      { backgroundColor: COLORS.background, borderRadius: RADIUS.lg, padding: SPACING.md, marginBottom: SPACING.md },
  detailRow:          { flexDirection: 'row', alignItems: 'center', gap: 8, paddingVertical: 6, borderBottomWidth: 1, borderBottomColor: COLORS.border },
  detailLabel:        { flex: 1, fontSize: FONTS.sizes.sm, color: COLORS.textMuted },
  detailValue:        { fontSize: FONTS.sizes.sm, fontWeight: '600', color: COLORS.text },
  notesBox:           { backgroundColor: COLORS.primary + '10', borderRadius: RADIUS.md, padding: SPACING.sm, marginTop: SPACING.sm },
  notesLabel:         { fontSize: FONTS.sizes.xs, fontWeight: '700', color: COLORS.primary, marginBottom: 4 },
  notesText:          { fontSize: FONTS.sizes.sm, color: COLORS.text, lineHeight: 20 },
  modalActions:       { flexDirection: 'row', gap: 10, marginBottom: SPACING.md },
  modalActionBtn:     { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, borderRadius: RADIUS.lg, paddingVertical: 14 },
  modalActionBtnText: { color: COLORS.white, fontWeight: '700', fontSize: FONTS.sizes.sm },
  cancelHint:         { fontSize: FONTS.sizes.sm, color: COLORS.textMuted, marginBottom: SPACING.md, lineHeight: 20 },
  reasonInput:        { backgroundColor: COLORS.background, borderRadius: RADIUS.md, borderWidth: 1, borderColor: COLORS.border, padding: SPACING.sm, fontSize: FONTS.sizes.sm, color: COLORS.text, height: 120 },
  modalCancelBtn:     { alignItems: 'center', padding: SPACING.md },
  modalCancelText:    { fontSize: FONTS.sizes.md, color: COLORS.textMuted, fontWeight: '600' },
});