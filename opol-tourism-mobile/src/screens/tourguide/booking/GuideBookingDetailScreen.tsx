import React, { useState } from 'react';
import {
  View, Text, StyleSheet, ScrollView, TouchableOpacity,
  ActivityIndicator, Modal, TextInput, Alert,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useLocalSearchParams } from 'expo-router';
import { guideApi } from '../../../services/guideApi';

const T = {
  coral:   '#e85d4f',
  coralDk: '#c73e2f',
  success: '#0e9f6e',
  warning: '#f59e0b',
  purple:  '#7c3aed',
  ink:     '#2d1f1c',
  ink2:    '#5c4038',
  ink3:    '#9b7b6e',
  sand:    '#fff0ee',
  border:  '#fce4e1',
  white:   '#ffffff',
  bg:      '#fff8f7',
};

function StatusBadge({ status }: { status: string }) {
  const cfg: Record<string, { color: string; bg: string; icon: string }> = {
    pending:   { color: T.warning, bg: '#fef9c3', icon: 'time-outline' },
    paid:      { color: T.success, bg: '#dcfce7', icon: 'card-outline' },
    accepted:  { color: T.success, bg: '#dcfce7', icon: 'checkmark-circle' },
    confirmed: { color: T.success, bg: '#dcfce7', icon: 'checkmark-circle' },
    declined:  { color: T.coral,   bg: '#fef2f2', icon: 'close-circle' },
    rejected:  { color: T.coral,   bg: '#fef2f2', icon: 'close-circle' },
    completed: { color: T.purple,  bg: '#f3e8ff', icon: 'trophy-outline' },
    cancelled: { color: T.ink3,    bg: '#f4f4f5', icon: 'ban-outline' },
  };
  const c = cfg[status] ?? { color: T.ink3, bg: '#f4f4f5', icon: 'help-circle-outline' };
  return (
    <View style={[sb.wrap, { backgroundColor: c.bg }]}>
      <Ionicons name={c.icon as any} size={13} color={c.color} />
      <Text style={[sb.txt, { color: c.color }]}>
        {status === 'rejected' ? 'Declined' : status.charAt(0).toUpperCase() + status.slice(1)}
      </Text>
    </View>
  );
}
const sb = StyleSheet.create({
  wrap: { flexDirection: 'row', alignItems: 'center', gap: 5, paddingHorizontal: 11, paddingVertical: 5, borderRadius: 999, alignSelf: 'flex-start' },
  txt:  { fontSize: 12, fontWeight: '700' },
});

function DetailRow({ icon, label, value }: { icon: string; label: string; value: string }) {
  return (
    <View style={dr.row}>
      <View style={dr.iconWrap}>
        <Ionicons name={icon as any} size={16} color={T.coral} />
      </View>
      <View style={{ flex: 1 }}>
        <Text style={dr.label}>{label}</Text>
        <Text style={dr.value}>{value}</Text>
      </View>
    </View>
  );
}
const dr = StyleSheet.create({
  row:      { flexDirection: 'row', alignItems: 'flex-start', gap: 12, paddingVertical: 10 },
  iconWrap: { width: 32, height: 32, borderRadius: 10, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  label:    { fontSize: 11, color: T.ink3, marginBottom: 2, textTransform: 'uppercase', letterSpacing: 0.4, fontWeight: '600' },
  value:    { fontSize: 14, color: T.ink, fontWeight: '600' },
});

// ── Decline Modal ─────────────────────────────────
function DeclineModal({
  visible, onClose, onConfirm,
}: {
  visible: boolean;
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
            <Text style={dm.sub}>
              Please provide a reason. The admin will be notified and may reassign another guide.
            </Text>

            <Text style={dm.quickLabel}>Quick reasons:</Text>
            <View style={dm.quickWrap}>
              {QUICK_REASONS.map(r => (
                <TouchableOpacity
                  key={r}
                  style={[dm.quickPill, reason === r && dm.quickPillActive]}
                  onPress={() => setReason(r)}
                  activeOpacity={0.8}
                >
                  <Text style={[dm.quickPillTxt, reason === r && dm.quickPillTxtActive]}>{r}</Text>
                </TouchableOpacity>
              ))}
            </View>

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
  overlay:            { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  card:               { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, overflow: 'hidden', maxHeight: '92%' },
  strip:              { height: 4, backgroundColor: T.coral },
  body:               { padding: 24, alignItems: 'center' },
  closeBtn:           { position: 'absolute', top: 12, right: 12, width: 32, height: 32, borderRadius: 16, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center', zIndex: 10 },
  iconWrap:           { marginTop: 8, marginBottom: 12 },
  title:              { fontSize: 22, fontWeight: '800', color: T.ink, marginBottom: 4 },
  sub:                { fontSize: 13, color: T.ink3, textAlign: 'center', lineHeight: 20, marginBottom: 20 },
  quickLabel:         { fontSize: 12, fontWeight: '700', color: T.ink3, alignSelf: 'flex-start', marginBottom: 8, textTransform: 'uppercase', letterSpacing: 0.5 },
  quickWrap:          { flexDirection: 'row', flexWrap: 'wrap', gap: 8, width: '100%', marginBottom: 16 },
  quickPill:          { paddingHorizontal: 12, paddingVertical: 7, borderRadius: 999, borderWidth: 1.5, borderColor: T.border, backgroundColor: T.sand },
  quickPillActive:    { backgroundColor: T.coral, borderColor: T.coral },
  quickPillTxt:       { fontSize: 12, fontWeight: '600', color: T.ink3 },
  quickPillTxtActive: { color: T.white },
  inputLabel:         { fontSize: 12, fontWeight: '700', color: T.ink3, alignSelf: 'flex-start', marginBottom: 6, textTransform: 'uppercase', letterSpacing: 0.5 },
  input:              { width: '100%', borderWidth: 1.5, borderColor: T.border, borderRadius: 12, padding: 12, fontSize: 14, color: T.ink, minHeight: 100, backgroundColor: '#fefcf8', marginBottom: 16 },
  declineBtn:         { width: '100%', borderRadius: 12, overflow: 'hidden', marginBottom: 10 },
  declineBtnGrad:     { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 14 },
  declineBtnTxt:      { color: T.white, fontWeight: '800', fontSize: 15 },
  cancelBtn:          { paddingVertical: 12, width: '100%', alignItems: 'center' },
  cancelBtnTxt:       { color: T.ink3, fontWeight: '600', fontSize: 14 },
});

// ── Main Screen ───────────────────────────────────
export default function GuideBookingDetailScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const params = useLocalSearchParams<{ id: string; booking?: string }>();

  const initialBooking = params.booking ? JSON.parse(params.booking) : null;

  const [booking, setBooking]           = useState<any>(initialBooking);
  const [declineModal, setDeclineModal] = useState(false);
  const [completing, setCompleting]     = useState(false);

  if (!booking) {
    return (
      <View style={s.center}>
        <Ionicons name="alert-circle-outline" size={40} color={T.ink3} />
        <Text style={{ color: T.ink3, marginTop: 10, fontSize: 13 }}>
          Booking details unavailable. Please go back and open it from the list again.
        </Text>
      </View>
    );
  }

  const isPaid      = booking.status === 'paid';
  const isAccepted  = booking.status === 'accepted';
  const isCompleted = booking.status === 'completed';
  const isDeclined  = booking.status === 'rejected';
  // FIX: was checking for 'approved', which this app never actually sends or stores.
  // Real values (per guideApi.ts / admin panel) are 'paid' and 'accepted'.
  const canComplete = isPaid || isAccepted;
  // Guide can still back out even after an admin has accepted a custom/service booking.
  const canDecline  = isPaid || isAccepted;

  // ── Date-block check ────────────────────────────────────────
  // Mirrors the backend restriction: guide cannot mark a tour
  // complete before its scheduled date has arrived.
  const bookingDateObj = booking.booking_date ? new Date(booking.booking_date) : null;
  const todayObj = new Date();
  todayObj.setHours(0, 0, 0, 0);
  if (bookingDateObj) bookingDateObj.setHours(0, 0, 0, 0);
  const isBeforeTourDate = !!(bookingDateObj && todayObj < bookingDateObj);
  const formattedTourDate = bookingDateObj
    ? bookingDateObj.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })
    : '';

  const confirmDecline = async (reason: string) => {
    try {
      await guideApi.updateBookingStatus(booking.id, 'rejected', reason);
      setBooking((prev: any) => ({ ...prev, status: 'rejected', rejection_reason: reason }));
      setDeclineModal(false);
      Alert.alert('Booking Declined', 'The admin has been notified and will reassign another guide.', [
        { text: 'OK', onPress: () => router.back() },
      ]);
    } catch (err: any) {
      Alert.alert('Error', err.response?.data?.message ?? 'Failed to decline booking.');
    }
  };

  const handleMarkComplete = () => {
    if (isBeforeTourDate) {
      Alert.alert(
        'Too Early',
        `This tour is scheduled for ${formattedTourDate}. You can mark it complete on or after that date.`
      );
      return;
    }
    Alert.alert(
      'Mark Tour as Complete?',
      'This confirms the tour has been conducted. The tourist will be notified and can rate you afterward. This cannot be undone.',
      [
        { text: 'Cancel', style: 'cancel' },
        { text: 'Mark Complete', style: 'default', onPress: doMarkComplete },
      ]
    );
  };

  const doMarkComplete = async () => {
    setCompleting(true);
    try {
      await guideApi.updateBookingStatus(booking.id, 'completed');
      setBooking((prev: any) => ({ ...prev, status: 'completed' }));
      Alert.alert('Tour Completed!', 'The tourist has been notified and can now rate you.', [
        { text: 'OK' },
      ]);
    } catch (err: any) {
      Alert.alert('Error', err.response?.data?.message ?? 'Failed to mark booking as complete.');
    } finally {
      setCompleting(false);
    }
  };

  return (
    <View style={[s.root, { paddingTop: insets.top }]}>
      <LinearGradient colors={['#7a1a1a', '#c73e2f']} style={s.header}>
        <View style={s.headerRow}>
          <TouchableOpacity style={s.backBtn} onPress={() => router.back()}>
            <Ionicons name="arrow-back" size={22} color={T.white} />
          </TouchableOpacity>
          <Text style={s.headerTitle}>Booking Details</Text>
          <View style={{ width: 42 }} />
        </View>
      </LinearGradient>

      <ScrollView contentContainerStyle={s.body} showsVerticalScrollIndicator={false}>

        {/* Summary card */}
        <View style={s.card}>
          <View style={s.cardTop}>
            <View style={{ flex: 1 }}>
              <Text style={s.label} numberOfLines={2}>{booking.label ?? '—'}</Text>
              <Text style={s.type}>
                {booking.booking_type === 'package' ? '📦 Package'
                  : booking.booking_type === 'custom' ? '🗺️ Custom Tour'
                  : '🔧 Service'}
              </Text>
            </View>
            <StatusBadge status={booking.status} />
          </View>
          <View style={s.priceRow}>
            <Text style={s.priceLabel}>Total Price</Text>
            <Text style={s.price}>₱{parseFloat(booking.total_price ?? 0).toLocaleString()}</Text>
          </View>
        </View>

        {/* Tourist info */}
        <Text style={s.sectionTitle}>Tourist</Text>
        <View style={s.card}>
          <DetailRow icon="person-outline" label="Name" value={booking.tourist_name ?? '—'} />
          {booking.tourist_phone && (
            <DetailRow icon="call-outline" label="Phone" value={booking.tourist_phone} />
          )}
        </View>

        {/* Booking details */}
        <Text style={s.sectionTitle}>Details</Text>
        <View style={s.card}>
          <DetailRow
            icon="calendar-outline"
            label="Date"
            value={booking.booking_date
              ? new Date(booking.booking_date).toLocaleDateString('en-PH', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })
              : '—'}
          />
          {booking.start_time && (
            <DetailRow icon="time-outline" label="Start Time" value={booking.start_time} />
          )}
          <DetailRow icon="people-outline" label="Group Size" value={`${booking.group_size} ${booking.group_size === 1 ? 'person' : 'people'}`} />
          {booking.meeting_point && (
            <DetailRow icon="location-outline" label="Meeting Point" value={booking.meeting_point} />
          )}
          {booking.notes && (
            <DetailRow icon="document-text-outline" label="Notes" value={booking.notes} />
          )}
        </View>

        {/* Too-early notice */}
        {canComplete && isBeforeTourDate && (
          <View style={[s.card, s.noticeCard]}>
            <Ionicons name="time-outline" size={18} color={T.warning} />
            <Text style={s.noticeTxt}>
              You can mark this tour complete starting {formattedTourDate}.
            </Text>
          </View>
        )}

        {/* Declined reason */}
        {isDeclined && booking.rejection_reason && (
          <View style={[s.card, s.reasonCard]}>
            <Ionicons name="information-circle-outline" size={18} color={T.coral} />
            <Text style={s.reasonTxt}>{booking.rejection_reason}</Text>
          </View>
        )}

        {/* Completed confirmation */}
        {isCompleted && (
          <View style={[s.card, s.completedCard]}>
            <Ionicons name="checkmark-circle" size={20} color={T.purple} />
            <Text style={s.completedTxt}>This tour has been marked as completed.</Text>
          </View>
        )}

        <View style={{ height: 24 }} />
      </ScrollView>

      {/* Bottom action bar */}
      {canComplete && (
        <View style={[s.actionBar, { paddingBottom: insets.bottom + 12 }]}>
          {canDecline && (
            <TouchableOpacity
              style={s.declineActionBtn}
              onPress={() => setDeclineModal(true)}
              activeOpacity={0.85}
              disabled={completing}
            >
              <Ionicons name="close-circle-outline" size={17} color={T.coral} />
              <Text style={s.declineActionTxt}>Decline</Text>
            </TouchableOpacity>
          )}
          <TouchableOpacity
            style={[s.completeBtn, (completing || isBeforeTourDate) && { opacity: 0.5 }]}
            onPress={handleMarkComplete}
            activeOpacity={0.88}
            disabled={completing || isBeforeTourDate}
          >
            <LinearGradient
              colors={isBeforeTourDate ? [T.ink3, T.ink3] : [T.purple, '#5b21b6']}
              start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
              style={s.completeBtnGrad}
            >
              {completing
                ? <ActivityIndicator color={T.white} />
                : <>
                    <Ionicons name={isBeforeTourDate ? 'lock-closed-outline' : 'checkmark-circle-outline'} size={18} color={T.white} />
                    <Text style={s.completeBtnTxt}>
                      {isBeforeTourDate ? `Available ${formattedTourDate}` : 'Mark as Complete'}
                    </Text>
                  </>
              }
            </LinearGradient>
          </TouchableOpacity>
        </View>
      )}

      <DeclineModal
        visible={declineModal}
        onClose={() => setDeclineModal(false)}
        onConfirm={confirmDecline}
      />
    </View>
  );
}

const s = StyleSheet.create({
  root:            { flex: 1, backgroundColor: T.bg },
  center:          { flex: 1, justifyContent: 'center', alignItems: 'center', padding: 32 },
  header:          { paddingHorizontal: 16, paddingBottom: 16, paddingTop: 12 },
  headerRow:       { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  backBtn:         { width: 42, height: 42, justifyContent: 'center', alignItems: 'center' },
  headerTitle:     { fontSize: 17, fontWeight: '700', color: T.white },
  body:            { padding: 16 },
  sectionTitle:    { fontSize: 13, fontWeight: '700', color: T.ink3, marginBottom: 8, marginTop: 16, textTransform: 'uppercase', letterSpacing: 0.4 },
  card:            { backgroundColor: T.white, borderRadius: 16, padding: 16, borderWidth: 1, borderColor: T.border },
  cardTop:         { flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between', gap: 10, marginBottom: 14 },
  label:           { fontSize: 17, fontWeight: '800', color: T.ink },
  type:            { fontSize: 12, color: T.ink3, marginTop: 4 },
  priceRow:        { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', borderTopWidth: 1, borderTopColor: T.border, paddingTop: 12 },
  priceLabel:      { fontSize: 13, color: T.ink3, fontWeight: '600' },
  price:           { fontSize: 20, fontWeight: '900', color: T.coral },
  noticeCard:      { flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: T.warning + '14', borderColor: T.warning + '35', marginTop: 12 },
  noticeTxt:       { flex: 1, fontSize: 13, color: '#92610a', fontWeight: '600' },
  reasonCard:      { flexDirection: 'row', alignItems: 'flex-start', gap: 10, backgroundColor: T.coral + '0c', borderColor: T.coral + '30', marginTop: 12 },
  reasonTxt:       { flex: 1, fontSize: 13, color: T.coral, fontWeight: '600', lineHeight: 19 },
  completedCard:   { flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: T.purple + '0c', borderColor: T.purple + '30', marginTop: 12 },
  completedTxt:    { flex: 1, fontSize: 13, color: T.purple, fontWeight: '700' },
  actionBar:       { flexDirection: 'row', gap: 10, padding: 16, backgroundColor: T.white, borderTopWidth: 1, borderTopColor: T.border },
  declineActionBtn:{ flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingHorizontal: 16, borderRadius: 12, borderWidth: 1.5, borderColor: T.coral, backgroundColor: T.coral + '0c' },
  declineActionTxt:{ fontSize: 14, fontWeight: '700', color: T.coral },
  completeBtn:     { flex: 1, borderRadius: 12, overflow: 'hidden' },
  completeBtnGrad: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 15 },
  completeBtnTxt:  { color: T.white, fontWeight: '800', fontSize: 15 },
});