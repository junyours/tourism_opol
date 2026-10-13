import React, { useState, useEffect, useMemo } from 'react';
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

// ── Status → stamp styling (color + label shown in receipt corner) ──
const STAMP_CONFIG: Record<string, { color: string; bg: string; label: string; icon: string }> = {
  paid:      { color: '#047857', bg: '#d1fae5', label: 'PAID',      icon: 'checkmark-circle' },
  accepted:  { color: '#047857', bg: '#d1fae5', label: 'ACCEPTED',  icon: 'checkmark-circle' },
  completed: { color: T.purple,  bg: '#f3e8ff', label: 'COMPLETED', icon: 'trophy' },
  rejected:  { color: T.coral,   bg: '#fef2f2', label: 'REASSIGNED',icon: 'close-circle' },
};

function StatusBadge({ status }: { status: string }) {
  const cfg: Record<string, { color: string; bg: string; icon: string }> = {
    paid:        { color: T.success, bg: '#dcfce7', icon: 'card-outline' },
    accepted:    { color: T.success, bg: '#dcfce7', icon: 'checkmark-circle' },
    completed:   { color: T.purple,  bg: '#f3e8ff', icon: 'trophy-outline' },
    rejected:    { color: T.coral,   bg: '#fef2f2', icon: 'close-circle' },
    pending:     { color: T.warning, bg: '#fef9c3', icon: 'time-outline' },
    cancelled:   { color: T.ink3,    bg: '#f4f4f5', icon: 'ban-outline' },
    reassigning: { color: T.warning, bg: '#fef3c7', icon: 'sync-outline' },
  };
  const c = cfg[status] ?? { color: T.ink3, bg: '#f4f4f5', icon: 'help-circle-outline' };
  const label = status === 'reassigning' ? 'Reassigning' : status === 'rejected' ? 'Declined' : status.charAt(0).toUpperCase() + status.slice(1);
  return (
    <View style={[sb.wrap, { backgroundColor: c.bg }]}>
      <Ionicons name={c.icon as any} size={13} color={c.color} />
      <Text style={[sb.txt, { color: c.color }]}>{label}</Text>
    </View>
  );
}
const sb = StyleSheet.create({
  wrap: { flexDirection: 'row', alignItems: 'center', gap: 5, paddingHorizontal: 11, paddingVertical: 5, borderRadius: 999, alignSelf: 'flex-start' },
  txt:  { fontSize: 12, fontWeight: '700' },
});

const peso = (n: number) =>
  `₱${Number(n ?? 0).toLocaleString('en-PH', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 })}`;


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

// Custom tour request still waiting on the guide: how long is left before the
// 12-hour rule auto-rejects it. Ticks once a minute.
function RespondBy({ iso }: { iso: string }) {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    const t = setInterval(() => setNow(Date.now()), 60000);
    return () => clearInterval(t);
  }, []);
  const ms = new Date(iso).getTime() - now;
  if (ms <= 0) {
    return <Text style={{ fontSize: 11, fontWeight: '700', color: '#b91c1c', marginTop: 4 }}>⏳ Time is up — this request is being auto-rejected</Text>;
  }
  const h = Math.floor(ms / 3600000);
  const m = Math.floor((ms % 3600000) / 60000);
  return (
    <Text style={{ fontSize: 11, fontWeight: '700', color: '#b45309', marginTop: 4 }}>
      ⏳ Respond within {h}h {m}m — auto-rejected if unanswered
    </Text>
  );
}

// ── Decline Modal ─────────────────────────────────
function DeclineModal({
  visible, onClose, onConfirm, title, subtitle, confirmLabel, requiredMessage,
}: {
  visible: boolean;
  onClose: () => void;
  onConfirm: (reason: string) => void;
  title?: string;
  subtitle?: string;
  confirmLabel?: string;
  requiredMessage?: string;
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
    if (loading) return;   // a double tap can't send it twice
    if (!reason.trim()) {
      Alert.alert('Required', requiredMessage ?? 'Please provide a reason for reassigning.');
      return;
    }
    setLoading(true);
    try {
      await onConfirm(reason.trim());
      setReason('');
    } finally {
      setLoading(false);
    }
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
            <Text style={dm.title}>{title ?? 'Reassign Booking'}</Text>
            <Text style={dm.sub}>
              {subtitle ?? 'Please provide a reason. The admin will be notified and may reassign another guide.'}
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
              placeholder="Explain why you need to reassign this booking..."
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
                      <Text style={dm.declineBtnTxt}>{confirmLabel ?? 'Confirm Reassign'}</Text>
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

  // Parsed once, and safely: a malformed param can no longer crash the screen.
  const initialBooking = useMemo(() => {
    try { return params.booking ? JSON.parse(params.booking) : null; } catch { return null; }
  }, [params.booking]);

  const [booking, setBooking]           = useState<any>(initialBooking);
  const [declineModal, setDeclineModal] = useState(false);
  const [completing, setCompleting]     = useState(false);
  // ── New: guide approval, before payment ────────────────────
  // Previously this screen had no accept/reject path for a
  // status='pending' booking at all — the action bar only ever
  // rendered once a booking was already isPaid/isAccepted (see
  // canComplete below), meaning a fresh, un-actioned request was
  // silently unactionable from here. accepting/rejecting/reject
  // modal state below drives the new dedicated action bar for this
  // case, matching the same "guide approves before the tourist pays"
  // pattern service_only already uses for providers.
  const [accepting, setAccepting]       = useState(false);
  const [rejectModal, setRejectModal]   = useState(false);
  const [rejecting, setRejecting]       = useState(false);
  // The server's current version of this booking is what is shown. The copy handed over by the list can be
  // out of date (a request may have been auto-rejected meanwhile), and opening a booking from a notification
  // hands over NO copy at all — then it is looked up by its id.
  const [lookedUp, setLookedUp] = useState(false);
  // What THIS guide earns from this booking — the very same per-booking figures as the Earnings screen
  // (a package: salary = 20% of its price; a custom tour: the itinerary earning, split 20% in the app / 80% collected in
  // person). Only a paid or completed booking has one.
  const [share, setShare] = useState<any>(null);
  const shareId = booking?.id ?? params.id;
  useEffect(() => {
    if (!booking || (booking.status !== 'paid' && booking.status !== 'completed')) { setShare(null); return; }
    let alive = true;
    (async () => {
      try {
        const res = await guideApi.getEarnings();
        let found: any = null;
        (res.data?.months ?? []).forEach((m: any) => (m.bookings ?? []).forEach((b: any) => { if (String(b.id) === String(shareId)) found = b; }));
        if (alive) setShare(found);
      } catch { if (alive) setShare(null); }
    })();
    return () => { alive = false; };
  }, [shareId, booking?.status]);
  useEffect(() => {
    let alive = true;
    (async () => {
      try {
        const res   = await guideApi.getBookings();
        const list  = res.data?.data ?? res.data ?? [];
        const id    = params.id ?? initialBooking?.id;
        const found = Array.isArray(list) ? list.find((b: any) => String(b.id) === String(id)) : null;
        if (alive && found) setBooking(found);
      } catch {}
      if (alive) setLookedUp(true);
    })();
    return () => { alive = false; };
  }, [params.id]);

  if (!booking && !lookedUp) {
    return (
      <View style={s.center}>
        <ActivityIndicator size="large" color={T.coral} />
      </View>
    );
  }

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
  const isPackage   = booking.booking_type === 'package';
  const isCustom    = booking.booking_type === 'custom';
  // New: a fresh, un-actioned request the guide hasn't responded to at
  // all yet — distinct from isDeclined ('rejected' after a decision was
  // already made). Only custom bookings get the new approve-before-
  // payment gate for now, matching the confirmed scope; package keeps
  // its existing pay-first-then-guide-can-reassign behavior untouched.
  const isPendingApproval = booking.status === 'pending' && isCustom;
  // Package declines always auto-reassign to a new guide — this guide's
  // decline is a completed action, not an open problem, so it gets the
  // same amber "Reassigning" framing as the tourist sees, not a red
  // "Declined" one. Custom/service bookings keep the plain Declined look.
  const isReassigningPackage = isDeclined && isPackage;
  // The server only lets a tour be completed once it has been PAID — a custom tour the guide has merely
  // ACCEPTED is still waiting for the tourist to pay ("A custom tour can only be completed after it has been paid").
  const canComplete = isPaid;

  // Receipt-style layout applies to any booking that's actually confirmed
  // in some way — paid, accepted, or completed. Pending/declined bookings
  // fall back to the plain detail rows below.
  const showReceipt = isPaid || isAccepted || isCompleted;
  const stamp = STAMP_CONFIG[booking.status];

  // ── Date-block check ────────────────────────────────────────
  // Mirrors the backend restriction: guide cannot mark a tour
  // complete before its scheduled date has arrived.
  // The server lets a tour be completed only on or after its LAST day: a multi-day custom tour runs until
  // its end_date (a package has no end_date, so that is its single day).
  const lastDay = booking.end_date ?? booking.booking_date;
  const bookingDateObj = lastDay ? new Date(lastDay) : null;
  const todayObj = new Date();
  todayObj.setHours(0, 0, 0, 0);
  if (bookingDateObj) bookingDateObj.setHours(0, 0, 0, 0);
  const isBeforeTourDate = !!(bookingDateObj && todayObj < bookingDateObj);
  const formattedTourDate = bookingDateObj
    ? bookingDateObj.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })
    : '';

  // Guide can decline a package booking (an appeal to be reassigned, since
  // the guide never explicitly chose it) any time before the tour date.
  // Custom/service bookings are an explicit accept/decline decision the
  // guide makes up front — decline only applies while still new/unactioned,
  // before they've accepted.
  const canDecline = isPackage
    ? (canComplete && isBeforeTourDate)
    : (isPaid && !isCustom);   // a custom tour can't be declined once paid — the guide answers before payment

  // ── Receipt figures ──────────────────────────────────────────
  const groupSize   = Number(booking.group_size ?? 1);
  const totalPrice  = Number(booking.total_price ?? 0);
  const pricePerPax = groupSize > 0 ? totalPrice / groupSize : totalPrice;

  const receiptDateLabel = booking.paid_at
    ? new Date(booking.paid_at).toLocaleString('en-PH', {
        month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit',
      })
    : booking.created_at
      ? new Date(booking.created_at).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })
      : null;

  const bookedOnLabel = booking.created_at
    ? new Date(booking.created_at).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })
    : null;

  const tourDateLabel = booking.booking_date
    ? (() => {
        const startLabel = new Date(booking.booking_date).toLocaleDateString('en-PH', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });
        // A multi-day custom booking has its own end_date — show the
        // full range rather than just the start day, same fix already
        // applied to the list screen's own date display.
        if (booking.end_date && booking.end_date !== booking.booking_date) {
          const endLabel = new Date(booking.end_date).toLocaleDateString('en-PH', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });
          return `${startLabel} → ${endLabel}`;
        }
        return startLabel;
      })()
    : '—';

  const confirmDecline = async (reason: string) => {
    try {
      await guideApi.updateBookingStatus(booking.id, 'rejected', reason);
      setBooking((prev: any) => ({ ...prev, status: 'rejected', rejection_reason: reason }));
      setDeclineModal(false);
      Alert.alert('Booking Reassigned', 'The admin has been notified and will reassign another guide.', [
        { text: 'OK', onPress: () => router.back() },
      ]);
    } catch (err: any) {
      Alert.alert('Error', err.response?.data?.message ?? 'Failed to reassign booking.');
    }
  };

  // ── New: accept/reject a still-pending request ─────────────
  // Distinct from confirmDecline above, which is for an already-
  // committed (paid/accepted) booking the guide needs to back out of —
  // this is the guide's very first response to a brand-new request,
  // before the tourist has paid anything at all.
  const handleAccept = () => {
    Alert.alert(
      'Accept This Booking?',
      'The tourist will be notified and can then proceed to payment.',
      [
        { text: 'Cancel', style: 'cancel' },
        { text: 'Accept', onPress: doAccept },
      ]
    );
  };

  const doAccept = async () => {
    if (accepting) return;
    setAccepting(true);
    try {
      await guideApi.updateBookingStatus(booking.id, 'accepted');
      setBooking((prev: any) => ({ ...prev, status: 'accepted' }));
      Alert.alert('Booking Accepted', 'The tourist has been notified and can now proceed to payment.');
    } catch (err: any) {
      Alert.alert('Error', err.response?.data?.message ?? 'Failed to accept booking.');
    } finally {
      setAccepting(false);
    }
  };

  const confirmRejectPending = async (reason: string) => {
    if (rejecting) return;
    setRejecting(true);
    try {
      await guideApi.updateBookingStatus(booking.id, 'rejected', reason);
      setBooking((prev: any) => ({ ...prev, status: 'rejected', rejection_reason: reason }));
      setRejectModal(false);
      Alert.alert('Booking Rejected', 'The tourist has been notified.', [
        { text: 'OK', onPress: () => router.back() },
      ]);
    } catch (err: any) {
      Alert.alert('Error', err.response?.data?.message ?? 'Failed to reject booking.');
    } finally {
      setRejecting(false);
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
      isCustom ? 'This confirms YOUR part of the tour has been done. This cannot be undone.' : 'This confirms the tour has been conducted. The tourist will be notified and can rate you afterward. This cannot be undone.',
      [
        { text: 'Cancel', style: 'cancel' },
        { text: 'Mark Complete', style: 'default', onPress: doMarkComplete },
      ]
    );
  };

  const doMarkComplete = async () => {
    if (completing) return;
    setCompleting(true);
    try {
      await guideApi.updateBookingStatus(booking.id, 'completed');
      setBooking((prev: any) => ({ ...prev, status: 'completed' }));
      Alert.alert('Tour Completed!', isCustom ? 'Your part of this tour is marked completed.' : 'The tourist has been notified and can now rate you.', [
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

        {/* ── Receipt card — paid / accepted / completed bookings ──── */}
        {showReceipt ? (
          <View style={s.receiptCard}>
            {stamp && (
              <View style={[s.paidStamp, { backgroundColor: stamp.bg }]}>
                <Ionicons name={stamp.icon as any} size={14} color={stamp.color} />
                <Text style={[s.paidStampTxt, { color: stamp.color }]}>{stamp.label}</Text>
              </View>
            )}

            <Text style={s.receiptHeading} numberOfLines={2}>{booking.label ?? '—'}</Text>
            <Text style={s.receiptSub}>
              {booking.booking_type === 'package' ? '📦 Package'
                : booking.booking_type === 'custom' ? '🗺️ Custom Tour'
                : '🔧 Service'}
            </Text>
            {receiptDateLabel && <Text style={s.receiptDate}>{receiptDateLabel}</Text>}

            <View style={s.dashedDivider} />

            <View style={s.lineRow}>
              <Text style={s.lineLabel}>Tourist</Text>
              <Text style={s.lineVal} numberOfLines={1}>{booking.tourist_name ?? '—'}</Text>
            </View>
            {booking.tourist_phone && (
              <View style={s.lineRow}>
                <Text style={s.lineLabel}>Phone</Text>
                <Text style={s.lineVal} numberOfLines={1}>{booking.tourist_phone}</Text>
              </View>
            )}
            <View style={s.lineRow}>
              <Text style={s.lineLabel}>Tour Date</Text>
              <Text style={s.lineVal}>{tourDateLabel}</Text>
            </View>
            {bookedOnLabel && (
              <View style={s.lineRow}>
                <Text style={s.lineLabel}>Booked On</Text>
                <Text style={s.lineVal}>{bookedOnLabel}</Text>
              </View>
            )}
            {booking.start_time && (
              <View style={s.lineRow}>
                <Text style={s.lineLabel}>Start Time</Text>
                <Text style={s.lineVal}>{booking.start_time}</Text>
              </View>
            )}
            {booking.meeting_point && (
              <View style={s.lineRow}>
                <Text style={s.lineLabel}>Meeting Point</Text>
                <Text style={s.lineVal} numberOfLines={2}>{booking.meeting_point}</Text>
              </View>
            )}
            {booking.notes && (
              <View style={s.lineRow}>
                <Text style={s.lineLabel}>Notes</Text>
                <Text style={s.lineVal} numberOfLines={3}>{booking.notes}</Text>
              </View>
            )}

            <View style={s.dashedDivider} />

            <View style={s.lineRow}>
              <Text style={s.lineLabel}>Price per pax</Text>
              <Text style={s.lineVal}>₱{pricePerPax.toLocaleString()}</Text>
            </View>
            <View style={s.lineRow}>
              <Text style={s.lineLabel}>Group size</Text>
              <Text style={s.lineVal}>× {groupSize} pax</Text>
            </View>

            <View style={s.dashedDivider} />

            <View style={s.totalLineRow}>
              <Text style={s.totalLineLabel}>{isPaid || isCompleted ? 'TOURIST PAID' : 'PRICE'}</Text>
              <Text style={s.totalLineVal}>{peso(totalPrice)}</Text>
            </View>

            {/* What the GUIDE earns from this booking (not the full price above) */}
            {!!share && (
              <>
                <View style={s.dashedDivider} />
                <Text style={s.shareTitle}>YOUR SHARE</Text>
                {share.booking_type === 'package' ? (
                  <>
                    <View style={s.lineRow}>
                      <Text style={s.lineLabel}>Your salary (20%)</Text>
                      <Text style={[s.lineVal, s.shareVal]}>{peso(share.salary)}</Text>
                    </View>
                    <Text style={s.shareNote}>The other 80% of the package price is not part of your pay.</Text>
                  </>
                ) : (
                  <>
                    {Number(share.services_total) > 0 && (
                      <View style={s.lineRow}>
                        <Text style={s.lineLabel}>Provider services</Text>
                        <Text style={s.lineVal}>− {peso(share.services_total)}</Text>
                      </View>
                    )}
                    <View style={s.lineRow}>
                      <Text style={s.lineLabel}>Your earning</Text>
                      <Text style={[s.lineVal, s.shareVal]}>{peso(share.earning)}</Text>
                    </View>
                    <View style={s.lineRow}>
                      <Text style={s.lineLabel}>Paid through the app (20%)</Text>
                      <Text style={s.lineVal}>{peso(share.in_system)}</Text>
                    </View>
                    <View style={s.lineRow}>
                      <Text style={s.lineLabel}>Collect in person (80%)</Text>
                      <Text style={s.lineVal}>{peso(share.on_hand)}</Text>
                    </View>
                  </>
                )}
              </>
            )}

            <View style={s.dashedDivider} />

            <View style={s.refRow}>
              <Text style={s.refLabel}>Booking Reference</Text>
              <Text style={s.refVal}>{booking.id}</Text>
            </View>
            {booking.payment_reference ? (
              <View style={[s.refRow, { marginTop: 8 }]}>
                <Text style={s.refLabel}>Payment Reference</Text>
                <Text style={s.refVal}>{booking.payment_reference}</Text>
              </View>
            ) : null}
          </View>
        ) : (
          <>
            {/* ── Fallback plain cards — pending / declined bookings ── */}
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
                <StatusBadge status={isReassigningPackage ? 'reassigning' : booking.status} />
              </View>
              <View style={s.priceRow}>
                <Text style={s.priceLabel}>Total Price</Text>
                <Text style={s.price}>₱{parseFloat(booking.total_price ?? 0).toLocaleString()}</Text>
              </View>
            </View>

            <Text style={s.sectionTitle}>Tourist</Text>
            <View style={s.card}>
              <DetailRow icon="person-outline" label="Name" value={booking.tourist_name ?? '—'} />
              {booking.tourist_phone && (
                <DetailRow icon="call-outline" label="Phone" value={booking.tourist_phone} />
              )}
            </View>

            <Text style={s.sectionTitle}>Details</Text>
            <View style={s.card}>
              <DetailRow icon="calendar-outline" label="Date" value={tourDateLabel} />
              {bookedOnLabel && (
                <DetailRow icon="time-outline" label="Booked On" value={bookedOnLabel} />
              )}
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
              <DetailRow icon="pricetag-outline" label="Reference" value={booking.id} />
            </View>

            {/* New: per-day itinerary breakdown — only meaningful for
                custom bookings, since that's the only type with more
                than one day and more than one attraction per day. */}
            {isCustom && Array.isArray(booking.itinerary) && booking.itinerary.length > 0 && (
              <>
                <Text style={s.sectionTitle}>Itinerary</Text>
                <View style={s.card}>
                  {booking.itinerary.map((day: any, i: number) => (
                    <View key={day.date ?? i} style={i > 0 ? { marginTop: 14, paddingTop: 14, borderTopWidth: 1, borderTopColor: T.border } : undefined}>
                      <Text style={s.itineraryDayLabel}>
                        Day {i + 1} · {day.date ? new Date(day.date).toLocaleDateString('en-PH', { weekday: 'short', month: 'short', day: 'numeric' }) : '—'}
                      </Text>
                      {(day.spots ?? []).map((spot: any, j: number) => (
                        <View key={spot.id ?? j} style={s.itinerarySpotRow}>
                          <Ionicons name="location-outline" size={14} color={T.coral} />
                          <Text style={s.itinerarySpotTxt}>{spot.name}</Text>
                        </View>
                      ))}
                    </View>
                  ))}
                </View>
              </>
            )}
          </>
        )}

        {/* Too-early notice */}
        {canComplete && isBeforeTourDate && (
          <View style={[s.card, s.noticeCard]}>
            <Ionicons name="time-outline" size={18} color={T.warning} />
            <Text style={s.noticeTxt}>
              You can mark this tour complete on or after {formattedTourDate}{booking.end_date && booking.end_date !== booking.booking_date ? ' (the last day of the tour)' : ''}.
            </Text>
          </View>
        )}

        {/* Reassign reason — reframed as "Reassigning Guide" for package
            auto-reassign, matching the tourist-side treatment. Custom/
            service bookings keep the plain red "Reassigned" box. */}
        {isDeclined && booking.rejection_reason && (
          <View style={[s.card, isReassigningPackage ? s.reassignCard : s.reasonCard]}>
            <Ionicons
              name={isReassigningPackage ? 'sync-outline' : 'information-circle-outline'}
              size={18}
              color={isReassigningPackage ? T.warning : T.coral}
              style={{ marginTop: 1 }}
            />
            <View style={{ flex: 1 }}>
              {isReassigningPackage && <Text style={s.reassignTitle}>Reassigning Guide</Text>}
              <Text style={[s.reasonTxt, isReassigningPackage && { color: '#92610a' }]}>
                {isReassigningPackage
                  ? `Admin is finding a new guide for this tour. Your note: "${booking.rejection_reason}"`
                  : booking.rejection_reason}
              </Text>
            </View>
          </View>
        )}

        {isPendingApproval && !!booking.guide_respond_by && (
          <View style={{ paddingHorizontal: 4 }}>
            <RespondBy iso={booking.guide_respond_by} />
          </View>
        )}

        {/* Completed confirmation */}
        {isCompleted && (
          <View style={[s.card, s.completedCard]}>
            <Ionicons name="checkmark-circle" size={20} color={T.purple} />
            <Text style={s.completedTxt}>
              {isCustom
                ? "You've completed your part of this tour."   // the tour is finished once every service is completed too
                : 'This tour has been marked as completed.'}
            </Text>
          </View>
        )}

        <View style={{ height: 24 }} />
      </ScrollView>

      {/* New: Accept/Reject bar for a still-pending request — the
          guide's first response, before any payment has happened.
          Separate from the canComplete bar below, which only ever
          applies to an already-committed (paid/accepted) booking. */}
      {isPendingApproval && (
        <View style={[s.actionBar, { paddingBottom: insets.bottom + 12 }]}>
          <TouchableOpacity
            style={s.declineActionBtn}
            onPress={() => setRejectModal(true)}
            activeOpacity={0.85}
            disabled={accepting || rejecting}
          >
            <Ionicons name="close-circle-outline" size={17} color={T.coral} />
            <Text style={s.declineActionTxt}>Reject</Text>
          </TouchableOpacity>
          <TouchableOpacity
            style={[s.completeBtn, accepting && { opacity: 0.5 }]}
            onPress={handleAccept}
            activeOpacity={0.88}
            disabled={accepting || rejecting}
          >
            <LinearGradient
              colors={[T.success, '#047857']}
              start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
              style={s.completeBtnGrad}
            >
              {accepting
                ? <ActivityIndicator color={T.white} />
                : <>
                    <Ionicons name="checkmark-circle-outline" size={18} color={T.white} />
                    <Text style={s.completeBtnTxt}>Accept</Text>
                  </>
              }
            </LinearGradient>
          </TouchableOpacity>
        </View>
      )}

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
              <Text style={s.declineActionTxt}>Reassign</Text>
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

      <DeclineModal
        visible={rejectModal}
        onClose={() => setRejectModal(false)}
        onConfirm={confirmRejectPending}
        title="Reject This Booking?"
        subtitle="The tourist will be notified that you're unable to take this tour."
        confirmLabel="Confirm Reject"
        requiredMessage="Please provide a reason for rejecting this booking."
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
  body:            { padding: 16, gap: 12 },
  sectionTitle:    { fontSize: 13, fontWeight: '700', color: T.ink3, marginBottom: 8, marginTop: 4, textTransform: 'uppercase', letterSpacing: 0.4 },
  itineraryDayLabel: { fontSize: 13, fontWeight: '700', color: T.ink, marginBottom: 8 },
  itinerarySpotRow:  { flexDirection: 'row', alignItems: 'center', gap: 8, paddingVertical: 4 },
  itinerarySpotTxt:  { fontSize: 13, color: T.ink2, fontWeight: '600' },
  card:            { backgroundColor: T.white, borderRadius: 16, padding: 16, borderWidth: 1, borderColor: T.border },
  cardTop:         { flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between', gap: 10, marginBottom: 14 },
  label:           { fontSize: 17, fontWeight: '800', color: T.ink },
  type:            { fontSize: 12, color: T.ink3, marginTop: 4 },
  priceRow:        { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', borderTopWidth: 1, borderTopColor: T.border, paddingTop: 12 },
  priceLabel:      { fontSize: 13, color: T.ink3, fontWeight: '600' },
  price:           { fontSize: 20, fontWeight: '900', color: T.coral },

  // ── Receipt card ────────────────────────────────────────────
  receiptCard:    { backgroundColor: T.white, borderRadius: 16, padding: 20, gap: 4, borderWidth: 1, borderColor: T.border },
  paidStamp:      { position: 'absolute', top: 14, right: 14, flexDirection: 'row', alignItems: 'center', gap: 4, borderRadius: 20, paddingHorizontal: 10, paddingVertical: 4 },
  paidStampTxt:   { fontSize: 11, fontWeight: '800', letterSpacing: 0.5 },
  receiptHeading: { fontSize: 16, fontWeight: '800', color: T.ink, marginTop: 2, paddingRight: 70 },
  receiptSub:     { fontSize: 12, color: T.ink3, marginTop: 2 },
  receiptDate:    { fontSize: 11, color: T.ink3, fontWeight: '600', marginBottom: 6, marginTop: 2 },
  dashedDivider:  { borderBottomWidth: 1, borderStyle: 'dashed', borderColor: T.border, marginVertical: 10 },
  lineRow:        { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', gap: 10, paddingVertical: 3 },
  lineLabel:      { fontSize: 12.5, color: T.ink3, fontWeight: '600', flex: 1 },
  lineVal:        { fontSize: 12.5, color: T.ink, fontWeight: '700', flex: 1.3, textAlign: 'right' },
  totalLineRow:   { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 4 },
  totalLineLabel: { fontSize: 13, fontWeight: '800', color: T.ink, letterSpacing: 0.3 },
  totalLineVal:   { fontSize: 22, fontWeight: '800', color: T.coral },
  shareTitle:   { fontSize: 11, fontWeight: '800', color: T.success, letterSpacing: 0.6, marginBottom: 4 },
  shareVal:     { color: T.success, fontWeight: '800' },
  shareNote:    { fontSize: 11, color: T.ink3, fontStyle: 'italic', marginTop: 2, lineHeight: 16 },
  refRow:         { gap: 2 },
  refLabel:       { fontSize: 10, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', letterSpacing: 0.4 },
  refVal:         { fontSize: 11, color: T.ink3, fontWeight: '600', fontFamily: 'monospace' },

  noticeCard:      { flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: T.warning + '14', borderColor: T.warning + '35' },
  noticeTxt:       { flex: 1, fontSize: 13, color: '#92610a', fontWeight: '600' },
  reasonCard:      { flexDirection: 'row', alignItems: 'flex-start', gap: 10, backgroundColor: T.coral + '0c', borderColor: T.coral + '30' },
  reassignCard:    { flexDirection: 'row', alignItems: 'flex-start', gap: 10, backgroundColor: T.warning + '14', borderColor: T.warning + '35' },
  reassignTitle:   { fontSize: 13, fontWeight: '800', color: '#b45309', marginBottom: 3 },
  reasonTxt:       { flex: 1, fontSize: 13, color: T.coral, fontWeight: '600', lineHeight: 19 },
  completedCard:   { flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: T.purple + '0c', borderColor: T.purple + '30' },
  completedTxt:    { flex: 1, fontSize: 13, color: T.purple, fontWeight: '700' },
  actionBar:       { flexDirection: 'row', gap: 10, padding: 16, backgroundColor: T.white, borderTopWidth: 1, borderTopColor: T.border },
  declineActionBtn:{ flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingHorizontal: 16, borderRadius: 12, borderWidth: 1.5, borderColor: T.coral, backgroundColor: T.coral + '0c' },
  declineActionTxt:{ fontSize: 14, fontWeight: '700', color: T.coral },
  completeBtn:     { flex: 1, borderRadius: 12, overflow: 'hidden' },
  completeBtnGrad: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 15 },
  completeBtnTxt:  { color: T.white, fontWeight: '800', fontSize: 15 },
});