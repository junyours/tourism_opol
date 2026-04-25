import React, { useState, useEffect, useCallback } from 'react';
import {
  View, Text, FlatList, TouchableOpacity,
  StyleSheet, ActivityIndicator, RefreshControl, Alert,
  Modal, TextInput, KeyboardAvoidingView, Platform,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { guideApi } from '../../../services/guideApi';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';

type Status = 'pending' | 'accepted' | 'pending_confirmation' | 'completed' | 'rejected';

const TABS: { label: string; status: Status }[] = [
  { label: 'Pending',   status: 'pending'              },
  { label: 'Accepted',  status: 'accepted'             },
  { label: 'Awaiting',  status: 'pending_confirmation' },
  { label: 'Completed', status: 'completed'            },
  { label: 'Cancelled', status: 'rejected'             },
];

const STATUS_CONFIG: Record<string, { color: string; bg: string; label: string }> = {
  pending:              { color: '#d97706', bg: '#fef3c7', label: 'Pending'               },
  accepted:             { color: '#2563eb', bg: '#dbeafe', label: 'Accepted'              },
  completed:            { color: '#16a34a', bg: '#dcfce7', label: 'Completed'             },
  rejected:             { color: '#dc2626', bg: '#fee2e2', label: 'Rejected'              },
  cancelled:            { color: '#6b7280', bg: '#f3f4f6', label: 'Cancelled'             },
  pending_confirmation: { color: '#7c3aed', bg: '#ede9fe', label: 'Awaiting Confirmation' },
};

const MONTH_NAMES = [
  'Jan','Feb','Mar','Apr','May','Jun',
  'Jul','Aug','Sep','Oct','Nov','Dec',
];

function formatDate(dateStr: string) {
  if (!dateStr) return '—';
  const d = new Date(dateStr);
  return `${MONTH_NAMES[d.getMonth()]} ${d.getDate()}, ${d.getFullYear()}`;
}

function formatTime(timeStr: string) {
  if (!timeStr) return '';
  const [h, m] = timeStr.split(':');
  const hour = parseInt(h, 10);
  const suffix = hour >= 12 ? 'PM' : 'AM';
  const display = hour % 12 === 0 ? 12 : hour % 12;
  return `${display}:${m} ${suffix}`;
}

export default function GuideBookingsScreen() {
  const insets = useSafeAreaInsets();
  const [activeTab, setActiveTab]     = useState<Status>('pending');
  const [bookings, setBookings]       = useState<any[]>([]);
  const [loading, setLoading]         = useState(true);
  const [refreshing, setRefreshing]   = useState(false);
  const [updating, setUpdating]       = useState<string | null>(null);

  // Reject modal
  const [rejectModalVisible, setRejectModalVisible] = useState(false);
  const [rejectBookingId,    setRejectBookingId]    = useState<string | null>(null);
  const [rejectReason,       setRejectReason]       = useState('');
  const [rejecting,          setRejecting]          = useState(false);

  const load = useCallback(async (tab: Status) => {
    try {
      const res = await guideApi.getBookings(tab);
      setBookings(res.data ?? []);
    } catch {
      setBookings([]);
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => {
    setLoading(true);
    setBookings([]);
    load(activeTab);
  }, [activeTab]);

  const onRefresh = () => { setRefreshing(true); load(activeTab); };

  const openRejectModal = (id: string) => {
    setRejectBookingId(id);
    setRejectReason('');
    setRejectModalVisible(true);
  };

  const confirmReject = async () => {
    if (!rejectReason.trim()) {
      Alert.alert('Reason required', 'Please provide a reason for rejecting this booking.');
      return;
    }
    if (!rejectBookingId) return;
    setRejecting(true);
    try {
      await guideApi.updateBookingStatus(rejectBookingId, 'rejected', rejectReason.trim());
      setBookings(prev => prev.filter(b => String(b.id) !== rejectBookingId));
      setRejectModalVisible(false);
    } catch {
      Alert.alert('Error', 'Failed to reject booking. Please try again.');
    } finally {
      setRejecting(false);
    }
  };

  const handleAccept = (id: string) => {
    Alert.alert('Accept booking?', 'The tourist will be notified.', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Accept',
        onPress: async () => {
          setUpdating(id);
          try {
            await guideApi.updateBookingStatus(id, 'accepted');
            setBookings(prev => prev.filter(b => String(b.id) !== id));
          } catch {
            Alert.alert('Error', 'Failed to accept booking. Please try again.');
          } finally {
            setUpdating(null);
          }
        },
      },
    ]);
  };

  // Sends pending_confirmation — tourist must then confirm to set completed
  const handleMarkDone = (id: string) => {
    Alert.alert(
      'Mark as Done?',
      'This will notify the tourist to confirm completion.',
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: 'Confirm',
          onPress: async () => {
            setUpdating(id);
            try {
              await guideApi.updateBookingStatus(id, 'pending_confirmation');
              setBookings(prev => prev.filter(b => String(b.id) !== id));
            } catch (err: any) {
              console.log('❌ markDone status:', err?.response?.status);
              console.log('❌ markDone data:', JSON.stringify(err?.response?.data));
              Alert.alert('Error', 'Failed to update booking. Please try again.');
            } finally {
              setUpdating(null);
            }
          },
        },
      ],
    );
  };

  const renderBooking = ({ item }: any) => {
    const cfg = STATUS_CONFIG[item.status] ?? STATUS_CONFIG.pending;
    const isUpdating = updating === String(item.id);

    return (
      <View style={s.card}>
        {/* Header row */}
        <View style={s.cardHeader}>
          <View style={{ flex: 1 }}>
            <Text style={s.packageName} numberOfLines={1}>{item.package_name}</Text>
            <Text style={s.touristName}>{item.tourist_name}</Text>
          </View>
          <View style={[s.statusBadge, { backgroundColor: cfg.bg }]}>
            <Text style={[s.statusText, { color: cfg.color }]}>{cfg.label}</Text>
          </View>
        </View>

        {/* Meta grid */}
        <View style={s.metaGrid}>
          <MetaItem icon="calendar-outline"     label="Date"     value={formatDate(item.booking_date)} />
          {item.start_time
            ? <MetaItem icon="time-outline"     label="Time"     value={formatTime(item.start_time)} />
            : null}
          <MetaItem icon="people-outline"       label="Group"    value={`${item.group_size} pax`} />
          {item.meeting_point
            ? <MetaItem icon="location-outline" label="Meet"     value={item.meeting_point} />
            : null}
          {item.duration_hours
            ? <MetaItem icon="hourglass-outline" label="Duration" value={`${item.duration_hours} hr${item.duration_hours > 1 ? 's' : ''}`} />
            : null}
        </View>

        {item.notes ? (
          <View style={s.notesBox}>
            <Ionicons name="chatbubble-outline" size={12} color={COLORS.textMuted} />
            <Text style={s.notesText} numberOfLines={2}>{item.notes}</Text>
          </View>
        ) : null}

        {item.status === 'rejected' && item.rejection_reason ? (
          <View style={s.rejectionBox}>
            <Ionicons name="close-circle-outline" size={13} color={COLORS.danger} />
            <Text style={s.rejectionText}>Reason: {item.rejection_reason}</Text>
          </View>
        ) : null}

        {/* Awaiting confirmation notice */}
        {item.status === 'pending_confirmation' ? (
          <View style={s.awaitingBox}>
            <Ionicons name="hourglass-outline" size={13} color="#7c3aed" />
            <Text style={s.awaitingText}>Waiting for tourist to confirm completion.</Text>
          </View>
        ) : null}

        {/* Footer */}
        <View style={s.cardFooter}>
          <Text style={s.totalPrice}>₱{Number(item.total_price ?? 0).toLocaleString()}</Text>
          <View style={s.actionBtns}>
            {isUpdating ? (
              <ActivityIndicator size="small" color={COLORS.primaryDark} />
            ) : (
              <>
                {/* Pending → accept / reject */}
                {item.status === 'pending' && (
                  <>
                    <TouchableOpacity
                      style={[s.actionBtn, s.rejectBtn]}
                      onPress={() => openRejectModal(String(item.id))}
                      activeOpacity={0.8}
                    >
                      <Ionicons name="close" size={14} color={COLORS.danger} />
                      <Text style={[s.actionBtnTxt, { color: COLORS.danger }]}>Reject</Text>
                    </TouchableOpacity>
                    <TouchableOpacity
                      style={[s.actionBtn, s.acceptBtn]}
                      onPress={() => handleAccept(String(item.id))}
                      activeOpacity={0.8}
                    >
                      <Ionicons name="checkmark" size={14} color="#fff" />
                      <Text style={[s.actionBtnTxt, { color: '#fff' }]}>Accept</Text>
                    </TouchableOpacity>
                  </>
                )}

                {/* Accepted → mark as done */}
                {item.status === 'accepted' && (
                  <TouchableOpacity
                    style={[s.actionBtn, s.completeBtn]}
                    onPress={() => handleMarkDone(String(item.id))}
                    activeOpacity={0.8}
                  >
                    <Ionicons name="checkmark-done" size={14} color="#fff" />
                    <Text style={[s.actionBtnTxt, { color: '#fff' }]}>Mark as Done</Text>
                  </TouchableOpacity>
                )}
              </>
            )}
          </View>
        </View>
      </View>
    );
  };

  return (
    <View style={s.root}>
      {/* ── Header ── */}
      <LinearGradient
        colors={COLORS.guideGradient}
        style={[s.header, { paddingTop: insets.top + SPACING.sm }]}
      >
        <Text style={s.title}>📅 Bookings</Text>
        <Text style={s.subtitle}>Manage your tour bookings</Text>

        {/* Tabs — scrollable so all 5 fit */}
        <ScrollView
          horizontal
          showsHorizontalScrollIndicator={false}
          contentContainerStyle={s.tabRow}
        >
          {TABS.map(tab => {
            const active = activeTab === tab.status;
            return (
              <TouchableOpacity
                key={tab.status}
                style={[s.tab, active && s.tabActive]}
                onPress={() => setActiveTab(tab.status)}
                activeOpacity={0.8}
              >
                <Text style={[s.tabTxt, active && s.tabTxtActive]}>{tab.label}</Text>
              </TouchableOpacity>
            );
          })}
        </ScrollView>
      </LinearGradient>

      {/* ── List ── */}
      {loading ? (
        <View style={s.center}>
          <ActivityIndicator size="large" color={COLORS.primaryDark} />
        </View>
      ) : (
        <FlatList
          data={bookings}
          keyExtractor={i => String(i.id)}
          renderItem={renderBooking}
          contentContainerStyle={s.list}
          showsVerticalScrollIndicator={false}
          refreshControl={
            <RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={COLORS.primaryDark} />
          }
          ListEmptyComponent={
            <View style={s.empty}>
              <Text style={{ fontSize: 48 }}>📭</Text>
              <Text style={s.emptyTitle}>No {activeTab.replace('_', ' ')} bookings</Text>
              <Text style={s.emptySub}>Check back later</Text>
            </View>
          }
        />
      )}

      {/* ── Reject Reason Modal ── */}
      <Modal
        visible={rejectModalVisible}
        animationType="slide"
        transparent
        onRequestClose={() => setRejectModalVisible(false)}
      >
        <KeyboardAvoidingView
          behavior={Platform.OS === 'ios' ? 'padding' : undefined}
          style={{ flex: 1 }}
        >
          <TouchableOpacity
            style={s.modalBackdrop}
            activeOpacity={1}
            onPress={() => setRejectModalVisible(false)}
          />
          <View style={s.modalSheet}>
            <View style={s.modalHandle} />

            <View style={s.modalTitleRow}>
              <View style={s.modalIconBox}>
                <Ionicons name="close-circle" size={22} color={COLORS.danger} />
              </View>
              <View>
                <Text style={s.modalTitle}>Reject Booking</Text>
                <Text style={s.modalSub}>Provide a reason for the tourist</Text>
              </View>
            </View>

            <Text style={s.inputLabel}>Reason *</Text>
            <TextInput
              style={[s.input, s.reasonInput]}
              value={rejectReason}
              onChangeText={setRejectReason}
              placeholder="e.g. Not available on that date, fully booked, etc."
              placeholderTextColor={COLORS.textMuted}
              multiline
              numberOfLines={4}
              textAlignVertical="top"
              autoFocus
            />

            <View style={s.modalActions}>
              <TouchableOpacity
                style={s.cancelBtn}
                onPress={() => setRejectModalVisible(false)}
                activeOpacity={0.85}
              >
                <Text style={s.cancelBtnTxt}>Cancel</Text>
              </TouchableOpacity>
              <TouchableOpacity
                style={s.confirmRejectBtn}
                onPress={confirmReject}
                activeOpacity={0.85}
                disabled={rejecting}
              >
                {rejecting ? (
                  <ActivityIndicator color="#fff" size="small" />
                ) : (
                  <>
                    <Ionicons name="close-circle" size={16} color="#fff" />
                    <Text style={s.confirmRejectBtnTxt}>Reject Booking</Text>
                  </>
                )}
              </TouchableOpacity>
            </View>
          </View>
        </KeyboardAvoidingView>
      </Modal>
    </View>
  );
}

function MetaItem({ icon, label, value }: { icon: any; label: string; value: string }) {
  return (
    <View style={s.metaItem}>
      <Ionicons name={icon} size={12} color={COLORS.textMuted} />
      <Text style={s.metaLabel}>{label}: </Text>
      <Text style={s.metaValue} numberOfLines={1}>{value}</Text>
    </View>
  );
}

// Need ScrollView for tabs
import { ScrollView } from 'react-native';

const s = StyleSheet.create({
  root:               { flex: 1, backgroundColor: COLORS.background },
  center:             { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:             { paddingHorizontal: SPACING.md, paddingBottom: SPACING.sm },
  title:              { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.xxl },
  subtitle:           { color: 'rgba(255,255,255,0.7)', fontSize: FONTS.sizes.xs, marginTop: 2, marginBottom: SPACING.md },
  tabRow:             { flexDirection: 'row', gap: 6, marginBottom: SPACING.xs, paddingRight: SPACING.md },
  tab:                { paddingHorizontal: 14, paddingVertical: 8, borderRadius: RADIUS.lg, backgroundColor: 'rgba(255,255,255,0.18)', borderWidth: 1, borderColor: 'rgba(255,255,255,0.25)', alignItems: 'center' },
  tabActive:          { backgroundColor: '#fff' },
  tabTxt:             { color: 'rgba(255,255,255,0.85)', fontSize: FONTS.sizes.xs, fontWeight: '600' },
  tabTxtActive:       { color: COLORS.primaryDark, fontWeight: '800' },

  list:               { padding: SPACING.md, paddingBottom: 100 },
  card:               { backgroundColor: '#fff', borderRadius: RADIUS.xl, padding: SPACING.md, marginBottom: SPACING.sm, ...SHADOW },
  cardHeader:         { flexDirection: 'row', alignItems: 'flex-start', marginBottom: SPACING.sm, gap: SPACING.sm },
  packageName:        { fontWeight: '700', fontSize: FONTS.sizes.md, color: COLORS.text },
  touristName:        { color: COLORS.textMuted, fontSize: FONTS.sizes.xs, marginTop: 2 },
  statusBadge:        { borderRadius: RADIUS.full, paddingHorizontal: 10, paddingVertical: 4 },
  statusText:         { fontWeight: '700', fontSize: FONTS.sizes.xs },

  metaGrid:           { gap: 5, marginBottom: SPACING.sm },
  metaItem:           { flexDirection: 'row', alignItems: 'center', gap: 5 },
  metaLabel:          { color: COLORS.textMuted, fontSize: FONTS.sizes.xs },
  metaValue:          { color: COLORS.text, fontSize: FONTS.sizes.xs, fontWeight: '600', flex: 1 },

  notesBox:           { flexDirection: 'row', alignItems: 'flex-start', gap: 5, backgroundColor: COLORS.background, borderRadius: RADIUS.md, padding: SPACING.sm, marginBottom: SPACING.sm },
  notesText:          { color: COLORS.textMuted, fontSize: FONTS.sizes.xs, flex: 1, lineHeight: 16 },

  rejectionBox:       { flexDirection: 'row', alignItems: 'flex-start', gap: 5, backgroundColor: '#fee2e2', borderRadius: RADIUS.md, padding: SPACING.sm, marginBottom: SPACING.sm },
  rejectionText:      { color: COLORS.danger, fontSize: FONTS.sizes.xs, flex: 1, lineHeight: 16, fontWeight: '600' },

  awaitingBox:        { flexDirection: 'row', alignItems: 'center', gap: 5, backgroundColor: '#ede9fe', borderRadius: RADIUS.md, padding: SPACING.sm, marginBottom: SPACING.sm },
  awaitingText:       { color: '#7c3aed', fontSize: FONTS.sizes.xs, flex: 1, lineHeight: 16, fontWeight: '600' },

  cardFooter:         { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: SPACING.xs, borderTopWidth: 1, borderTopColor: COLORS.border, paddingTop: SPACING.sm },
  totalPrice:         { fontWeight: '800', fontSize: FONTS.sizes.lg, color: COLORS.primaryDark },
  actionBtns:         { flexDirection: 'row', gap: SPACING.xs, alignItems: 'center' },
  actionBtn:          { flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: SPACING.sm, paddingVertical: 8, borderRadius: RADIUS.lg },
  rejectBtn:          { backgroundColor: COLORS.danger + '15', borderWidth: 1, borderColor: COLORS.danger + '40' },
  acceptBtn:          { backgroundColor: COLORS.primaryDark },
  completeBtn:        { backgroundColor: COLORS.success },
  actionBtnTxt:       { fontWeight: '700', fontSize: FONTS.sizes.xs },

  empty:              { alignItems: 'center', paddingTop: 60, gap: SPACING.sm },
  emptyTitle:         { fontWeight: '700', fontSize: FONTS.sizes.xl, color: COLORS.text },
  emptySub:           { color: COLORS.textMuted, fontSize: FONTS.sizes.sm },

  // Modal
  modalBackdrop:      { flex: 1, backgroundColor: 'rgba(0,0,0,0.4)' },
  modalSheet:         { backgroundColor: '#fff', borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: SPACING.lg, paddingBottom: SPACING.xl },
  modalHandle:        { width: 40, height: 4, backgroundColor: COLORS.border, borderRadius: RADIUS.full, alignSelf: 'center', marginBottom: SPACING.md },
  modalTitleRow:      { flexDirection: 'row', alignItems: 'center', gap: SPACING.md, marginBottom: SPACING.md },
  modalIconBox:       { width: 44, height: 44, borderRadius: RADIUS.full, backgroundColor: COLORS.danger + '15', justifyContent: 'center', alignItems: 'center' },
  modalTitle:         { fontWeight: '800', fontSize: FONTS.sizes.lg, color: COLORS.text },
  modalSub:           { color: COLORS.textMuted, fontSize: FONTS.sizes.xs, marginTop: 2 },
  inputLabel:         { fontWeight: '600', fontSize: FONTS.sizes.sm, color: COLORS.text, marginBottom: 6 },
  input:              { backgroundColor: COLORS.background, borderRadius: RADIUS.lg, paddingHorizontal: SPACING.md, paddingVertical: 13, fontSize: FONTS.sizes.sm, color: COLORS.text, borderWidth: 1, borderColor: COLORS.border },
  reasonInput:        { height: 110, paddingTop: SPACING.sm, textAlignVertical: 'top', marginBottom: SPACING.md },
  modalActions:       { flexDirection: 'row', gap: SPACING.sm },
  cancelBtn:          { flex: 1, paddingVertical: 14, borderRadius: RADIUS.xl, borderWidth: 1.5, borderColor: COLORS.border, alignItems: 'center' },
  cancelBtnTxt:       { fontWeight: '700', fontSize: FONTS.sizes.md, color: COLORS.text },
  confirmRejectBtn:   { flex: 2, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 14, borderRadius: RADIUS.xl, backgroundColor: COLORS.danger },
  confirmRejectBtnTxt:{ color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.md },
});
