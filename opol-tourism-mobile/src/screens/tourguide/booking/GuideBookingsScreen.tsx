import React, { useState, useEffect, useCallback } from 'react';
import {
  View, Text, StyleSheet, FlatList, TouchableOpacity,
  ActivityIndicator, RefreshControl, Modal, TextInput,
  Alert, ScrollView,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter } from 'expo-router';
import { guideApi } from '../../../services/guideApi';

const T = {
  coral:   '#e85d4f',
  coralDk: '#c73e2f',
  success: '#0e9f6e',
  warning: '#f59e0b',
  ink:     '#2d1f1c',
  ink2:    '#5c4038',
  ink3:    '#9b7b6e',
  sand:    '#fff0ee',
  border:  '#fce4e1',
  white:   '#ffffff',
  bg:      '#fff8f7',
};

const STATUS_TABS = [
  { key: 'all',       label: 'All' },
  { key: 'paid',      label: 'New' },
  { key: 'accepted',  label: 'Accepted' },
  { key: 'completed', label: 'Completed' },
  { key: 'rejected',  label: 'Declined' },
];

function StatusBadge({ status }: { status: string }) {
  const cfg: Record<string, { color: string; bg: string; icon: string }> = {
    pending:    { color: T.warning, bg: '#fef9c3', icon: 'time-outline' },
    paid:       { color: T.success, bg: '#dcfce7', icon: 'card-outline' },
    accepted:   { color: T.success, bg: '#dcfce7', icon: 'checkmark-circle' },
    confirmed:  { color: T.success, bg: '#dcfce7', icon: 'checkmark-circle' },
    declined:   { color: T.coral,   bg: '#fef2f2', icon: 'close-circle' },
    rejected:   { color: T.coral,   bg: '#fef2f2', icon: 'close-circle' },
    completed:  { color: '#7c3aed', bg: '#f3e8ff', icon: 'trophy-outline' },
    cancelled:  { color: T.ink3,    bg: '#f4f4f5', icon: 'ban-outline' },
  };
  const c = cfg[status] ?? { color: T.ink3, bg: '#f4f4f5', icon: 'help-circle-outline' };
  return (
    <View style={[sb.wrap, { backgroundColor: c.bg }]}>
      <Ionicons name={c.icon as any} size={11} color={c.color} />
      <Text style={[sb.txt, { color: c.color }]}>
        {status === 'rejected' ? 'Declined' : status.charAt(0).toUpperCase() + status.slice(1)}
      </Text>
    </View>
  );
}
const sb = StyleSheet.create({
  wrap: { flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 9, paddingVertical: 3, borderRadius: 999 },
  txt:  { fontSize: 11, fontWeight: '700' },
});

// ── Decline Modal ─────────────────────────────────
function DeclineModal({
  visible,
  booking,
  onClose,
  onConfirm,
}: {
  visible: boolean;
  booking: any;
  onClose: () => void;
  onConfirm: (reason: string) => void;
}) {
  const [reason, setReason]   = useState('');
  const [loading, setLoading] = useState(false);

  const QUICK_REASONS = [
    'I have an emergency on that date',
    'I am already booked on that date',
    'Health reasons',
    'Transportation issues',
    'Other commitment',
  ];

  const handleConfirm = async () => {
    if (!reason.trim()) {
      Alert.alert('Required', 'Please provide a reason for declining.');
      return;
    }
    setLoading(true);
    await onConfirm(reason.trim());
    setLoading(false);
    setReason('');
  };

  return (
    <Modal visible={visible} transparent animationType="slide">
      <View style={dm.overlay}>
        <View style={dm.card}>
          <View style={dm.strip} />
          <ScrollView contentContainerStyle={dm.body} keyboardShouldPersistTaps="handled">

            <TouchableOpacity style={dm.closeBtn} onPress={onClose}>
              <Ionicons name="close" size={18} color={T.ink3} />
            </TouchableOpacity>

            <View style={dm.iconWrap}>
              <Ionicons name="close-circle" size={48} color={T.coral} />
            </View>
            <Text style={dm.title}>Decline Booking</Text>
            {booking && (
              <Text style={dm.bookingInfo}>
                {booking.label} · {booking.booking_date}
              </Text>
            )}
            <Text style={dm.sub}>
              Please provide a reason. The admin will be notified and may reassign another guide.
            </Text>

            {/* Quick reason pills */}
            <Text style={dm.quickLabel}>Quick reasons:</Text>
            <View style={dm.quickWrap}>
              {QUICK_REASONS.map(r => (
                <TouchableOpacity
                  key={r}
                  style={[dm.quickPill, reason === r && dm.quickPillActive]}
                  onPress={() => setReason(r)}
                  activeOpacity={0.8}
                >
                  <Text style={[dm.quickPillTxt, reason === r && dm.quickPillTxtActive]}>
                    {r}
                  </Text>
                </TouchableOpacity>
              ))}
            </View>

            {/* Custom reason input */}
            <Text style={dm.inputLabel}>Or type your reason: *</Text>
            <TextInput
              style={dm.input}
              placeholder="Explain why you need to decline this booking..."
              placeholderTextColor={T.ink3}
              value={reason}
              onChangeText={setReason}
              multiline
              numberOfLines={4}
              textAlignVertical="top"
            />

            {/* Buttons */}
            <TouchableOpacity
              style={[dm.declineBtn, (!reason.trim() || loading) && { opacity: 0.5 }]}
              onPress={handleConfirm}
              disabled={!reason.trim() || loading}
              activeOpacity={0.88}
            >
              <LinearGradient colors={[T.coral, T.coralDk]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={dm.declineBtnGrad}>
                {loading
                  ? <ActivityIndicator color={T.white} />
                  : <>
                      <Ionicons name="close-circle-outline" size={16} color={T.white} />
                      <Text style={dm.declineBtnTxt}>Confirm Decline</Text>
                    </>
                }
              </LinearGradient>
            </TouchableOpacity>

            <TouchableOpacity style={dm.cancelBtn} onPress={onClose} activeOpacity={0.8}>
              <Text style={dm.cancelBtnTxt}>Cancel — Keep Booking</Text>
            </TouchableOpacity>

            <View style={{ height: 20 }} />
          </ScrollView>
        </View>
      </View>
    </Modal>
  );
}

const dm = StyleSheet.create({
  overlay:          { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  card:             { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, overflow: 'hidden', maxHeight: '92%' },
  strip:            { height: 4, backgroundColor: T.coral },
  body:             { padding: 24, alignItems: 'center' },
  closeBtn:         { position: 'absolute', top: 12, right: 12, width: 32, height: 32, borderRadius: 16, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center', zIndex: 10 },
  iconWrap:         { marginTop: 8, marginBottom: 12 },
  title:            { fontSize: 22, fontWeight: '800', color: T.ink, marginBottom: 4 },
  bookingInfo:      { fontSize: 13, fontWeight: '700', color: T.coral, marginBottom: 8 },
  sub:              { fontSize: 13, color: T.ink3, textAlign: 'center', lineHeight: 20, marginBottom: 20 },
  quickLabel:       { fontSize: 12, fontWeight: '700', color: T.ink3, alignSelf: 'flex-start', marginBottom: 8, textTransform: 'uppercase', letterSpacing: 0.5 },
  quickWrap:        { flexDirection: 'row', flexWrap: 'wrap', gap: 8, width: '100%', marginBottom: 16 },
  quickPill:        { paddingHorizontal: 12, paddingVertical: 7, borderRadius: 999, borderWidth: 1.5, borderColor: T.border, backgroundColor: T.sand },
  quickPillActive:  { backgroundColor: T.coral, borderColor: T.coral },
  quickPillTxt:     { fontSize: 12, fontWeight: '600', color: T.ink3 },
  quickPillTxtActive:{ color: T.white },
  inputLabel:       { fontSize: 12, fontWeight: '700', color: T.ink3, alignSelf: 'flex-start', marginBottom: 6, textTransform: 'uppercase', letterSpacing: 0.5 },
  input:            { width: '100%', borderWidth: 1.5, borderColor: T.border, borderRadius: 12, padding: 12, fontSize: 14, color: T.ink, minHeight: 100, backgroundColor: '#fefcf8', marginBottom: 16 },
  declineBtn:       { width: '100%', borderRadius: 12, overflow: 'hidden', marginBottom: 10 },
  declineBtnGrad:   { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 14 },
  declineBtnTxt:    { color: T.white, fontWeight: '800', fontSize: 15 },
  cancelBtn:        { paddingVertical: 12, width: '100%', alignItems: 'center' },
  cancelBtnTxt:     { color: T.ink3, fontWeight: '600', fontSize: 14 },
});

// ── Main Screen ───────────────────────────────────
export default function GuideBookingsScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();

  const [bookings, setBookings]         = useState<any[]>([]);
  const [loading, setLoading]           = useState(true);
  const [refreshing, setRefreshing]     = useState(false);
  const [activeTab, setActiveTab]       = useState('all');
  const [declineModal, setDeclineModal] = useState(false);
  const [selectedBooking, setSelectedBooking] = useState<any>(null);

  const load = useCallback(async () => {
    try {
      const res  = await guideApi.getBookings();
      const data = res.data?.data ?? res.data ?? [];
      setBookings(Array.isArray(data) ? data : []);
    } catch (err) {
      console.warn('Failed to load bookings:', err);
    }
    setLoading(false);
    setRefreshing(false);
  }, []);

  useEffect(() => { load(); }, []);

  const filtered = activeTab === 'all'
    ? bookings
    : bookings.filter(b => b.status === activeTab);

  const openDetail = (booking: any) => {
    router.push({
      pathname: `/(guide)/bookings/${booking.id}` as any,
      params: { booking: JSON.stringify(booking) },
    });
  };

  const handleDecline = (booking: any) => {
    setSelectedBooking(booking);
    setDeclineModal(true);
  };

  const confirmDecline = async (reason: string) => {
    if (!selectedBooking) return;
    try {
      await guideApi.updateBookingStatus(selectedBooking.id, 'rejected', reason);
      setBookings(prev =>
        prev.map(b => b.id === selectedBooking.id
          ? { ...b, status: 'rejected', rejection_reason: reason }
          : b
        )
      );
      setDeclineModal(false);
      setSelectedBooking(null);
      Alert.alert(
        'Booking Declined',
        'The admin has been notified and will reassign another guide.',
        [{ text: 'OK' }]
      );
    } catch (err: any) {
      Alert.alert('Error', err.response?.data?.message ?? 'Failed to decline booking.');
    }
  };

  const newCount = bookings.filter(b => b.status === 'paid').length;

  if (loading) return (
    <View style={s.center}>
      <ActivityIndicator size="large" color={T.coral} />
    </View>
  );

  return (
    <View style={[s.root, { paddingTop: insets.top }]}>

      {/* Header */}
      <LinearGradient colors={['#7a1a1a', '#c73e2f']} style={s.header}>
        <View style={s.headerRow}>
          <TouchableOpacity style={s.backBtn} onPress={() => router.back()}>
            <Ionicons name="arrow-back" size={22} color={T.white} />
          </TouchableOpacity>
          <Text style={s.headerTitle}>My Bookings</Text>
          <View style={{ width: 42 }} />
        </View>

        {newCount > 0 && (
          <View style={s.newAlert}>
            <Ionicons name="notifications" size={14} color={T.coral} />
            <Text style={s.newAlertTxt}>
              {newCount} new {newCount === 1 ? 'booking' : 'bookings'} waiting for your response
            </Text>
          </View>
        )}
      </LinearGradient>

      {/* Tabs */}
      <ScrollView
        horizontal
        showsHorizontalScrollIndicator={false}
        contentContainerStyle={s.tabsWrap}
        style={s.tabsScroll}
      >
        {STATUS_TABS.map(tab => {
          const count = tab.key === 'all'
            ? bookings.length
            : bookings.filter(b => b.status === tab.key).length;
          return (
            <TouchableOpacity
              key={tab.key}
              style={[s.tab, activeTab === tab.key && s.tabActive]}
              onPress={() => setActiveTab(tab.key)}
              activeOpacity={0.8}
            >
              <Text style={[s.tabTxt, activeTab === tab.key && s.tabTxtActive]}>
                {tab.label}
              </Text>
              {count > 0 && (
                <View style={[s.tabBadge, activeTab === tab.key && s.tabBadgeActive]}>
                  <Text style={[s.tabBadgeTxt, activeTab === tab.key && s.tabBadgeTxtActive]}>
                    {count}
                  </Text>
                </View>
              )}
            </TouchableOpacity>
          );
        })}
      </ScrollView>

      {/* List */}
      <FlatList
        data={filtered}
        keyExtractor={item => item.id}
        contentContainerStyle={s.list}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => { setRefreshing(true); load(); }}
            tintColor={T.coral}
          />
        }
        ListEmptyComponent={
          <View style={s.empty}>
            <Ionicons name="calendar-outline" size={48} color={T.ink3} />
            <Text style={s.emptyTitle}>No bookings yet</Text>
            <Text style={s.emptySub}>
              {activeTab === 'all'
                ? 'Your bookings will appear here once tourists book you.'
                : `No ${activeTab} bookings.`}
            </Text>
          </View>
        }
        renderItem={({ item: booking }) => {
          const isPaid      = booking.status === 'paid';
          const isAccepted  = booking.status === 'accepted';
          const isDeclined  = booking.status === 'rejected';
          // Guide can still decline even after admin has accepted the booking,
          // not just while it's freshly paid — matches the detail screen.
          const canDecline  = isPaid || isAccepted;

          return (
            <TouchableOpacity
              style={[s.card, isPaid && s.cardNew]}
              onPress={() => openDetail(booking)}
              activeOpacity={0.88}
            >
              {/* New booking indicator */}
              {isPaid && (
                <View style={s.newDot}>
                  <View style={s.newDotInner} />
                </View>
              )}

              {/* Card header */}
              <View style={s.cardHeader}>
                <View style={{ flex: 1 }}>
                  <Text style={s.cardLabel} numberOfLines={1}>{booking.label ?? '—'}</Text>
                  <Text style={s.cardType}>
                    {booking.booking_type === 'package' ? '📦 Package'
                      : booking.booking_type === 'custom' ? '🗺️ Custom Tour'
                      : '🔧 Service'}
                  </Text>
                </View>
                <StatusBadge status={booking.status} />
              </View>

              {/* Details */}
              <View style={s.cardDetails}>
                <View style={s.detailRow}>
                  <Ionicons name="calendar-outline" size={13} color={T.ink3} />
                  <Text style={s.detailTxt}>
                    {booking.booking_date
                      ? new Date(booking.booking_date).toLocaleDateString('en-PH', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' })
                      : '—'}
                  </Text>
                </View>
                <View style={s.detailRow}>
                  <Ionicons name="people-outline" size={13} color={T.ink3} />
                  <Text style={s.detailTxt}>{booking.group_size} {booking.group_size === 1 ? 'person' : 'people'}</Text>
                </View>
                {booking.meeting_point && (
                  <View style={s.detailRow}>
                    <Ionicons name="location-outline" size={13} color={T.ink3} />
                    <Text style={s.detailTxt} numberOfLines={1}>{booking.meeting_point}</Text>
                  </View>
                )}
                {booking.notes && (
                  <View style={s.detailRow}>
                    <Ionicons name="document-text-outline" size={13} color={T.ink3} />
                    <Text style={s.detailTxt} numberOfLines={1}>{booking.notes}</Text>
                  </View>
                )}
                {isDeclined && booking.rejection_reason && (
                  <View style={[s.detailRow, s.reasonRow]}>
                    <Ionicons name="information-circle-outline" size={13} color={T.coral} />
                    <Text style={s.reasonTxt} numberOfLines={2}>
                      Reason: {booking.rejection_reason}
                    </Text>
                  </View>
                )}
              </View>

              {/* Footer */}
              <View style={s.cardFooter}>
                <Text style={s.cardPrice}>₱{parseFloat(booking.total_price ?? 0).toLocaleString()}</Text>

                <View style={s.cardActions}>
                  <TouchableOpacity
                    style={s.viewBtn}
                    onPress={() => openDetail(booking)}
                    activeOpacity={0.8}
                  >
                    <Text style={s.viewBtnTxt}>View Details</Text>
                    <Ionicons name="chevron-forward" size={14} color={T.coral} />
                  </TouchableOpacity>

                  {/* Decline button — paid or accepted bookings */}
                  {canDecline && (
                    <TouchableOpacity
                      style={s.declineBtn}
                      onPress={() => handleDecline(booking)}
                      activeOpacity={0.8}
                    >
                      <Ionicons name="close-circle-outline" size={14} color={T.coral} />
                      <Text style={s.declineBtnTxt}>Decline</Text>
                    </TouchableOpacity>
                  )}
                </View>
              </View>
            </TouchableOpacity>
          );
        }}
      />

      {/* Decline Modal */}
      <DeclineModal
        visible={declineModal}
        booking={selectedBooking}
        onClose={() => { setDeclineModal(false); setSelectedBooking(null); }}
        onConfirm={confirmDecline}
      />
    </View>
  );
}

const s = StyleSheet.create({
  root:            { flex: 1, backgroundColor: T.bg },
  center:          { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:          { paddingHorizontal: 16, paddingBottom: 16, paddingTop: 12 },
  headerRow:       { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 },
  backBtn:         { width: 42, height: 42, justifyContent: 'center', alignItems: 'center' },
  headerTitle:     { fontSize: 17, fontWeight: '700', color: T.white },
  newAlert:        { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: T.white, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 8 },
  newAlertTxt:     { fontSize: 12, fontWeight: '600', color: T.coral, flex: 1 },
  tabsScroll:      { backgroundColor: T.white, borderBottomWidth: 1, borderBottomColor: T.border, maxHeight: 52 },
  tabsWrap:        { paddingHorizontal: 16, paddingVertical: 10, gap: 8, flexDirection: 'row' },
  tab:             { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 14, paddingVertical: 6, borderRadius: 999, borderWidth: 1.5, borderColor: T.border, backgroundColor: T.white },
  tabActive:       { backgroundColor: T.coral, borderColor: T.coral },
  tabTxt:          { fontSize: 13, fontWeight: '600', color: T.ink3 },
  tabTxtActive:    { color: T.white },
  tabBadge:        { backgroundColor: T.border, borderRadius: 999, paddingHorizontal: 6, paddingVertical: 1 },
  tabBadgeActive:  { backgroundColor: 'rgba(255,255,255,0.25)' },
  tabBadgeTxt:     { fontSize: 10, fontWeight: '700', color: T.ink3 },
  tabBadgeTxtActive:{ color: T.white },
  list:            { padding: 16, gap: 12 },
  empty:           { alignItems: 'center', paddingVertical: 60 },
  emptyTitle:      { fontSize: 16, fontWeight: '700', color: T.ink, marginTop: 12 },
  emptySub:        { fontSize: 13, color: T.ink3, textAlign: 'center', marginTop: 6, lineHeight: 20 },
  card:            { backgroundColor: T.white, borderRadius: 16, padding: 16, borderWidth: 1, borderColor: T.border, shadowColor: '#000', shadowOffset: { width: 0, height: 1 }, shadowOpacity: 0.05, shadowRadius: 4, elevation: 2, position: 'relative' },
  cardNew:         { borderColor: T.coral, borderWidth: 1.5 },
  newDot:          { position: 'absolute', top: 14, right: 14, width: 10, height: 10, borderRadius: 5, backgroundColor: T.coral + '30', justifyContent: 'center', alignItems: 'center' },
  newDotInner:     { width: 6, height: 6, borderRadius: 3, backgroundColor: T.coral },
  cardHeader:      { flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between', marginBottom: 10, gap: 8 },
  cardLabel:       { fontSize: 15, fontWeight: '800', color: T.ink, flex: 1 },
  cardType:        { fontSize: 11, color: T.ink3, marginTop: 2 },
  cardDetails:     { gap: 5, marginBottom: 12 },
  detailRow:       { flexDirection: 'row', alignItems: 'center', gap: 6 },
  detailTxt:       { fontSize: 13, color: T.ink2, flex: 1 },
  reasonRow:       { backgroundColor: T.coral + '10', borderRadius: 8, padding: 8, marginTop: 4 },
  reasonTxt:       { fontSize: 12, color: T.coral, flex: 1, fontWeight: '600' },
  cardFooter:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', borderTopWidth: 1, borderTopColor: T.border, paddingTop: 10 },
  cardPrice:       { fontSize: 16, fontWeight: '900', color: T.coral },
  cardActions:     { flexDirection: 'row', alignItems: 'center', gap: 8 },
  viewBtn:         { flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 12, paddingVertical: 6, borderRadius: 999, borderWidth: 1.5, borderColor: T.coral },
  viewBtnTxt:      { fontSize: 12, fontWeight: '700', color: T.coral },
  declineBtn:      { flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 12, paddingVertical: 6, borderRadius: 999, backgroundColor: T.coral + '12', borderWidth: 1.5, borderColor: T.coral },
  declineBtnTxt:   { fontSize: 12, fontWeight: '700', color: T.coral },
});