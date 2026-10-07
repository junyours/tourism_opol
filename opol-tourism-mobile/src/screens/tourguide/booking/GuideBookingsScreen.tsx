import React, { useState, useEffect, useCallback, useRef } from 'react';
import {
  View, Text, StyleSheet, FlatList, TouchableOpacity,
  ActivityIndicator, RefreshControl, Modal, TextInput,
  Alert, ScrollView,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useLocalSearchParams, useFocusEffect } from 'expo-router';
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

// A package booking's decline auto-reassigns to a new guide — it's a
// resolved action, not an open problem, so it's tracked separately from
// a plain custom/service decline (which just sits rejected).
function isReassigningBooking(b: any) {
  return b.status === 'rejected' && b.booking_type === 'package';
}
function isPlainRejectedBooking(b: any) {
  return b.status === 'rejected' && b.booking_type !== 'package';
}

// FIX: icons added to each tab — helps them read at a glance instead of
// being a wall of same-weight text competing for attention, which was a
// big part of what made the row feel "messy" at a glance.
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

// "New" — what THIS guide has to do next. Same name and same logic as the
// tourist's and the provider's "New" filter (each one lists what THAT user must do):
//   • answer   — a custom tour REQUEST still waiting for the guide's yes / no
//   • complete — a PAID tour whose last day has arrived (or passed) and isn't marked completed
// (A booking that was simply paid and is still in the future needs nothing yet — it is under "Paid".)
// The tab's key stays 'paid', so links written for the old "New" tab (?tab=paid) still land here.
// The server only lets a tour be completed once it has been PAID and its LAST day has arrived
// (a multi-day custom tour runs until its end_date; a package has no end_date) — so that is the rule here.
const isDueToComplete = (b: any) => {
  if (b.status !== 'paid') return false;
  const last = b.end_date ?? b.booking_date;
  if (!last) return false;
  const day = new Date(last); day.setHours(0, 0, 0, 0);
  const today = new Date(); today.setHours(0, 0, 0, 0);
  return day <= today;
};
const isNewBooking = (b: any) =>
  (b.booking_type === 'custom' && b.status === 'pending') || isDueToComplete(b);


const STATUS_TABS = [
  { key: 'all',          label: 'All',           icon: 'apps-outline' },
  { key: 'paid',         label: 'New',           icon: 'sparkles-outline' },
  { key: 'paid_upcoming',label: 'Paid',          icon: 'card-outline' },
  { key: 'to_complete',  label: 'To Complete',   icon: 'checkmark-done-outline' },
  { key: 'accepted',     label: 'Accepted',      icon: 'checkmark-circle-outline' },
  { key: 'completed',    label: 'Completed',     icon: 'trophy-outline' },
  { key: 'reassigning',  label: 'Reassigning',   icon: 'sync-outline' },
  { key: 'rejected',     label: 'Declined',      icon: 'close-circle-outline' },
];

function StatusBadge({ status }: { status: string }) {
  const cfg: Record<string, { color: string; bg: string; icon: string }> = {
    pending:     { color: T.warning, bg: '#fef9c3', icon: 'time-outline' },
    paid:        { color: T.success, bg: '#dcfce7', icon: 'card-outline' },
    accepted:    { color: T.success, bg: '#dcfce7', icon: 'checkmark-circle' },
    confirmed:   { color: T.success, bg: '#dcfce7', icon: 'checkmark-circle' },
    declined:    { color: T.coral,   bg: '#fef2f2', icon: 'close-circle' },
    rejected:    { color: T.coral,   bg: '#fef2f2', icon: 'close-circle' },
    reassigning: { color: T.warning, bg: '#fef3c7', icon: 'sync-outline' },
    completed:   { color: '#7c3aed', bg: '#f3e8ff', icon: 'trophy-outline' },
    cancelled:   { color: T.ink3,    bg: '#f4f4f5', icon: 'ban-outline' },
    // NEW — a paid/accepted booking whose tour date has arrived or
    // already passed, but the guide hasn't marked it completed yet.
    // Distinct amber/orange styling so it visually stands out from a
    // genuinely upcoming "New"/paid booking within the same tab.
    to_complete: { color: '#c2410c', bg: '#ffedd5', icon: 'checkmark-done-outline' },
  };
  const c = cfg[status] ?? { color: T.ink3, bg: '#f4f4f5', icon: 'help-circle-outline' };
  const label =
    status === 'reassigning' ? 'Reassigning' :
    status === 'rejected'    ? 'Declined' :
    status === 'to_complete' ? 'To Be Completed' :
    status.charAt(0).toUpperCase() + status.slice(1);
  return (
    <View style={[sb.wrap, { backgroundColor: c.bg }]}>
      <Ionicons name={c.icon as any} size={10} color={c.color} />
      <Text style={[sb.txt, { color: c.color }]}>{label}</Text>
    </View>
  );
}
const sb = StyleSheet.create({
  wrap: { flexDirection: 'row', alignItems: 'center', gap: 3, paddingHorizontal: 7, paddingVertical: 2, borderRadius: 999 },
  txt:  { fontSize: 10, fontWeight: '700' },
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
      Alert.alert('Required', 'Please provide a reason for reassigning.');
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
            <Text style={dm.title}>Reassign Booking</Text>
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
              placeholder="Explain why you need to reassign this booking..."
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
                      <Text style={dm.declineBtnTxt}>Confirm Reassign</Text>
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

const VALID_TAB_KEYS = STATUS_TABS.map(t => t.key);

// ── Main Screen ───────────────────────────────────
export default function GuideBookingsScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const params = useLocalSearchParams<{ tab?: string; t?: string }>();

  const [bookings, setBookings]         = useState<any[]>([]);
  const [loading, setLoading]           = useState(true);
  const [refreshing, setRefreshing]     = useState(false);
  const [activeTab, setActiveTab] = useState(
    params.tab && VALID_TAB_KEYS.includes(params.tab) ? params.tab : 'paid'
  );
  const [declineModal, setDeclineModal] = useState(false);
  const [selectedBooking, setSelectedBooking] = useState<any>(null);

  useEffect(() => {
    if (params.tab && VALID_TAB_KEYS.includes(params.tab)) {
      setActiveTab(params.tab);
    }
  }, [params.tab, params.t]);   // `t` changes every time the Home asks for a tab, so it jumps there even if the tab hasn't changed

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

  // Reload every time the list comes back into view, so what you just did in a booking's details
  // (accepted, declined, completed) is reflected here at once.
  useFocusEffect(useCallback(() => { load(); }, [load]));

  // FIX: previously the filtered list used whatever order the API
  // happened to return (effectively random/insertion order from the
  // tourist's perspective) — a guide with several New bookings had no
  // reliable way to tell which one came in most recently without opening
  // each one individually. Now explicitly sorted, latest-first, using the
  // most relevant date for each tab: submission time for New (when did
  // the tourist book/pay), tour date for Completed (which tour happened
  // most recently) and Reassigning (which needs the most urgent
  // attention), and submission time as a sensible default everywhere
  // else.
  // A paid/accepted booking whose tour date has arrived or already
  // passed, but the guide hasn't marked it completed yet — these need
  // attention distinct from a genuinely upcoming "New" booking.
  const isOverdueForCompletion = (b: any) => isDueToComplete(b);   // one definition, so New and "To Complete" can't disagree

  const filtered = (
    activeTab === 'all'          ? bookings :
    activeTab === 'reassigning'  ? bookings.filter(isReassigningBooking) :
    activeTab === 'rejected'     ? bookings.filter(isPlainRejectedBooking) :
    // 'To Complete' — paid/accepted bookings overdue for completion.
    activeTab === 'to_complete'  ? bookings.filter(isOverdueForCompletion) :
    // 'Paid' — genuinely upcoming paid bookings only (tour date hasn't
    // arrived yet). A separate tab from 'New', which is unchanged below.
    activeTab === 'paid_upcoming'? bookings.filter(b => b.status === 'paid' && !isOverdueForCompletion(b)) :
    // 'New' (key: 'paid') — custom tour requests waiting for the guide's answer, plus
    // tours that are due to be marked completed (see isNewBooking).
    activeTab === 'paid'         ? bookings.filter(isNewBooking) :
    bookings.filter(b => b.status === activeTab)
  ).slice().sort((a, b) => {
    // 'To Complete' — oldest overdue first, since those have been
    // waiting longest and are the most urgent to address.
    if (activeTab === 'to_complete') {
      return new Date(a.booking_date ?? 0).getTime() - new Date(b.booking_date ?? 0).getTime();
    }

    // 'New' lists the most recently active booking first (the same on every screen).
    if (activeTab === 'paid') {
      const t = (x: any) => Math.max(new Date(x.created_at ?? 0).getTime(), new Date(x.updated_at ?? 0).getTime());
      return t(b) - t(a);
    }

    const dateField = (activeTab === 'completed' || activeTab === 'reassigning')
      ? 'booking_date'
      : 'created_at';
    return new Date(b[dateField] ?? 0).getTime() - new Date(a[dateField] ?? 0).getTime();
  });

  const navigatingRef = useRef(false);

  const openDetail = (booking: any) => {
    if (navigatingRef.current) return;
    navigatingRef.current = true;
    router.push({
      pathname: `/(guide)/bookings/${booking.id}` as any,
      params: { booking: JSON.stringify(booking) },
    });
    setTimeout(() => { navigatingRef.current = false; }, 800);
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
        'Booking Reassigned',
        'The admin has been notified and will reassign another guide.',
        [{ text: 'OK' }]
      );
    } catch (err: any) {
      Alert.alert('Error', err.response?.data?.message ?? 'Failed to reassign booking.');
    }
  };

  const newCount       = bookings.filter(isNewBooking).length;   // = the "New" tab's number
  const acceptedCount  = bookings.filter(b => b.status === 'accepted').length;
  const completedCount = bookings.filter(b => b.status === 'completed').length;
  const totalCount     = bookings.length;

  if (loading) return (
    <View style={s.center}>
      <ActivityIndicator size="large" color={T.coral} />
    </View>
  );

  return (
    <View style={[s.root, { paddingTop: insets.top }]}>

      <LinearGradient colors={['#7a1a1a', '#c73e2f']} style={s.header}>
        <View style={s.headerRow}>
          <Text style={s.headerTitle}>My Bookings</Text>
        </View>

        <View style={s.statsRow}>
          <View style={s.statBox}>
            <Text style={s.statNum}>{totalCount}</Text>
            <Text style={s.statLbl}>Total</Text>
          </View>
          <View style={s.statDivider} />
          <View style={s.statBox}>
            <Text style={[s.statNum, { color: '#fde68a' }]}>{newCount}</Text>
            <Text style={s.statLbl}>New</Text>
          </View>
          <View style={s.statDivider} />
          <View style={s.statBox}>
            <Text style={[s.statNum, { color: 'rgba(255,255,255,0.85)' }]}>{acceptedCount}</Text>
            <Text style={s.statLbl}>Accepted</Text>
          </View>
          <View style={s.statDivider} />
          <View style={s.statBox}>
            <Text style={[s.statNum, { color: '#e9d5ff' }]}>{completedCount}</Text>
            <Text style={s.statLbl}>Completed</Text>
          </View>
        </View>

        {newCount > 0 && (
          <View style={s.newAlert}>
            <Ionicons name="notifications" size={14} color={T.coral} />
            <Text style={s.newAlertTxt}>
              {newCount} {newCount === 1 ? 'booking needs' : 'bookings need'} your action
            </Text>
          </View>
        )}
      </LinearGradient>

      {/* ── Filter tabs ──
          FIX: complete visual redesign. Previously these were 6 small
          same-weight pills crammed into one horizontally-scrolling row —
          no icons, tiny badges, cramped spacing, and nothing to visually
          separate "where you are" from "where else you could go". Now:
          - Icons on every tab so each one reads at a glance
          - More generous padding and a taller touch target
          - The active tab gets a filled background AND a bottom accent
            bar, so it's unmistakable which filter is active even at a
            glance while scrolling past
          - Count badges are bigger and higher-contrast
          - A subtle card/shadow container separates the whole tab strip
            from the list below, instead of it blending into a plain
            border line */}
      <View style={s.tabsContainer}>
        <ScrollView
          horizontal
          showsHorizontalScrollIndicator={false}
          contentContainerStyle={s.tabsWrap}
        >
          {STATUS_TABS.map(tab => {
            const count =
              tab.key === 'all'          ? bookings.length :
              tab.key === 'reassigning'  ? bookings.filter(isReassigningBooking).length :
              tab.key === 'rejected'     ? bookings.filter(isPlainRejectedBooking).length :
              tab.key === 'to_complete'  ? bookings.filter(isOverdueForCompletion).length :
              tab.key === 'paid_upcoming'? bookings.filter(b => b.status === 'paid' && !isOverdueForCompletion(b)).length :
              tab.key === 'paid'         ? bookings.filter(isNewBooking).length :
              bookings.filter(b => b.status === tab.key).length;
            const isActive = activeTab === tab.key;
            return (
              <TouchableOpacity
                key={tab.key}
                style={[s.tab, isActive && s.tabActive]}
                onPress={() => setActiveTab(tab.key)}
                activeOpacity={0.8}
              >
                <Ionicons
                  name={tab.icon as any}
                  size={14}
                  color={isActive ? T.white : T.ink3}
                />
                <Text style={[s.tabTxt, isActive && s.tabTxtActive]}>
                  {tab.label}
                </Text>
                {count > 0 && (
                  <View style={[s.tabBadge, isActive && s.tabBadgeActive]}>
                    <Text style={[s.tabBadgeTxt, isActive && s.tabBadgeTxtActive]}>
                      {count}
                    </Text>
                  </View>
                )}
              </TouchableOpacity>
            );
          })}
        </ScrollView>
      </View>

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
            <Text style={s.emptyTitle}>{activeTab === 'paid' && bookings.length > 0 ? "You're all caught up" : 'No bookings yet'}</Text>
            <Text style={s.emptySub}>
              {activeTab === 'all' ? 'Your bookings will appear here once tourists book you.'
                : activeTab === 'reassigning'   ? 'No bookings being reassigned.'
                : activeTab === 'rejected'      ? 'No reassigned bookings.'
                : activeTab === 'to_complete'   ? "No bookings waiting to be marked complete — you're all caught up!"
                : activeTab === 'paid'          ? "Nothing needs your action — you're all caught up!"
                : activeTab === 'paid_upcoming' ? 'No upcoming paid bookings right now.'
                : `No ${activeTab} bookings.`}
            </Text>
          </View>
        }
        renderItem={({ item: booking }) => {
          const isPaid      = booking.status === 'paid';
          const isAccepted  = booking.status === 'accepted';
          const isDeclined  = booking.status === 'rejected';
          const isPackage   = booking.booking_type === 'package';
          const canComplete = isPaid || isAccepted;

          const isReassigningPackage = isDeclined && isPackage;

          const bookingDateObj = booking.booking_date ? new Date(booking.booking_date) : null;
          const todayObj = new Date();
          todayObj.setHours(0, 0, 0, 0);
          if (bookingDateObj) bookingDateObj.setHours(0, 0, 0, 0);
          const isBeforeTourDate = !!(bookingDateObj && todayObj < bookingDateObj);
          // A custom tour can't be declined once paid (the guide answers BEFORE
          // payment) — the server refuses it, so don't offer the button.
          const canDecline = isPackage
            ? (canComplete && isBeforeTourDate)
            : (isPaid && booking.booking_type !== 'custom');

          return (
            <TouchableOpacity
              style={[s.card, isNewBooking(booking) && s.cardNew]}
              onPress={() => openDetail(booking)}
              activeOpacity={0.88}
            >
              {isNewBooking(booking) && (
                <View style={s.newDot}>
                  <View style={s.newDotInner} />
                </View>
              )}

              <View style={s.cardHeader}>
                <View style={{ flex: 1 }}>
                  <Text style={s.cardLabel} numberOfLines={1}>{booking.label ?? '—'}</Text>
                  <Text style={s.cardType}>
                    {booking.booking_type === 'package' ? '📦 Package'
                      : booking.booking_type === 'custom' ? '🗺️ Custom Tour'
                      : '🔧 Service'}
                  </Text>
                </View>
                <StatusBadge
                  status={
                    isReassigningPackage ? 'reassigning'
                    : isOverdueForCompletion(booking) ? 'to_complete'
                    : booking.status
                  }
                />
              </View>

              <View style={s.cardDetails}>
                <View style={s.detailRow}>
                  <Ionicons name="calendar-outline" size={12} color={T.ink3} />
                  <Text style={s.detailTxt} numberOfLines={1}>
                    {booking.booking_date
                      ? (() => {
                          const startLabel = new Date(booking.booking_date).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' });
                          // A multi-day custom booking has its own
                          // end_date, distinct from booking_date —
                          // showing only the start date here would make
                          // a 7-day trip look like a single-day one.
                          // Package/service_only bookings have no
                          // end_date at all, so they fall through to
                          // the plain single-date label unchanged.
                          if (booking.end_date && booking.end_date !== booking.booking_date) {
                            const endLabel = new Date(booking.end_date).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' });
                            return `${startLabel} – ${endLabel}`;
                          }
                          return startLabel;
                        })()
                      : '—'}
                  </Text>
                  <Text style={s.detailDot}>·</Text>
                  <Ionicons name="people-outline" size={12} color={T.ink3} />
                  <Text style={s.detailTxt} numberOfLines={1}>{booking.group_size} pax</Text>
                  {!!booking.meeting_point && (
                    <>
                      <Text style={s.detailDot}>·</Text>
                      <Ionicons name="location-outline" size={12} color={T.ink3} />
                      <Text style={[s.detailTxt, { flex: 1 }]} numberOfLines={1}>{booking.meeting_point}</Text>
                    </>
                  )}
                </View>

                <View style={s.detailRow}>
                  <Ionicons name="pricetag-outline" size={12} color={T.ink3} />
                  <Text style={[s.detailTxt, { flex: 1 }]} numberOfLines={1}>Ref: {booking.id}</Text>
                </View>

                {booking.booking_type === 'custom' && booking.status === 'pending' && !!booking.guide_respond_by && (
                  <RespondBy iso={booking.guide_respond_by} />
                )}

                {isDeclined && booking.rejection_reason && (
                  <View style={[s.detailRow, s.reasonRow, isReassigningPackage && s.reassignRow]}>
                    <Ionicons
                      name={isReassigningPackage ? 'sync-outline' : 'information-circle-outline'}
                      size={12}
                      color={isReassigningPackage ? T.warning : T.coral}
                    />
                    <Text style={[s.reasonTxt, isReassigningPackage && { color: '#92610a' }]} numberOfLines={1}>
                      {isReassigningPackage
                        ? `Reassigning — your note: ${booking.rejection_reason}`
                        : `Reason: ${booking.rejection_reason}`}
                    </Text>
                  </View>
                )}
              </View>

              <View style={s.cardFooter}>
                <Text style={s.cardPrice}>₱{parseFloat(booking.total_price ?? 0).toLocaleString()}</Text>

                <View style={s.cardActions}>
                  <TouchableOpacity
                    style={s.viewBtn}
                    onPress={() => openDetail(booking)}
                    activeOpacity={0.8}
                  >
                    <Text style={s.viewBtnTxt}>View</Text>
                    <Ionicons name="chevron-forward" size={13} color={T.coral} />
                  </TouchableOpacity>

                  {canDecline && (
                    <TouchableOpacity
                      style={s.declineBtn}
                      onPress={() => handleDecline(booking)}
                      activeOpacity={0.8}
                    >
                      <Ionicons name="close-circle-outline" size={13} color={T.coral} />
                      <Text style={s.declineBtnTxt}>Reassign</Text>
                    </TouchableOpacity>
                  )}
                </View>
              </View>
            </TouchableOpacity>
          );
        }}
      />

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
  headerRow:       { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', marginBottom: 10 },
  headerTitle:     { fontSize: 17, fontWeight: '700', color: T.white },
  statsRow:        { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.1)', borderRadius: 14, padding: 10, alignItems: 'center', marginBottom: 10 },
  statBox:         { flex: 1, alignItems: 'center' },
  statNum:         { fontSize: 18, fontWeight: '800', color: T.white },
  statLbl:         { fontSize: 9, color: 'rgba(255,255,255,0.6)', marginTop: 1, fontWeight: '600' },
  statDivider:     { width: 1, height: 26, backgroundColor: 'rgba(255,255,255,0.2)' },
  newAlert:        { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: T.white, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 8 },
  newAlertTxt:     { fontSize: 12, fontWeight: '600', color: T.coral, flex: 1 },

  // ── Tabs (redesigned) ──
  tabsContainer:   { backgroundColor: T.white, borderBottomWidth: 1, borderBottomColor: T.border, shadowColor: '#000', shadowOffset: { width: 0, height: 1 }, shadowOpacity: 0.04, shadowRadius: 3, elevation: 1 },
  tabsWrap:        { paddingHorizontal: 12, paddingVertical: 10, gap: 8, flexDirection: 'row' },
  tab:             { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 13, paddingVertical: 8, borderRadius: 12, borderWidth: 1.5, borderColor: T.border, backgroundColor: T.bg },
  tabActive:       { backgroundColor: T.coral, borderColor: T.coral },
  tabTxt:          { fontSize: 12.5, fontWeight: '700', color: T.ink2 },
  tabTxtActive:    { color: T.white },
  tabBadge:        { backgroundColor: T.border, borderRadius: 999, paddingHorizontal: 6, paddingVertical: 1, minWidth: 18, alignItems: 'center' },
  tabBadgeActive:  { backgroundColor: 'rgba(255,255,255,0.3)' },
  tabBadgeTxt:     { fontSize: 10, fontWeight: '800', color: T.ink2 },
  tabBadgeTxtActive:{ color: T.white },

  list:            { padding: 12, gap: 8 },
  empty:           { alignItems: 'center', paddingVertical: 60 },
  emptyTitle:      { fontSize: 16, fontWeight: '700', color: T.ink, marginTop: 12 },
  emptySub:        { fontSize: 13, color: T.ink3, textAlign: 'center', marginTop: 6, lineHeight: 20 },

  card:            { backgroundColor: T.white, borderRadius: 10, padding: 8, borderWidth: 1, borderColor: T.border, shadowColor: '#000', shadowOffset: { width: 0, height: 1 }, shadowOpacity: 0.05, shadowRadius: 3, elevation: 1, position: 'relative' },
  cardNew:         { borderColor: T.coral, borderWidth: 1.5 },
  newDot:          { position: 'absolute', top: 8, right: 8, width: 9, height: 9, borderRadius: 5, backgroundColor: T.coral + '30', justifyContent: 'center', alignItems: 'center' },
  newDotInner:     { width: 5, height: 5, borderRadius: 3, backgroundColor: T.coral },
  cardHeader:      { flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between', marginBottom: 4, gap: 8 },
  cardLabel:       { fontSize: 13, fontWeight: '800', color: T.ink, flex: 1 },
  cardType:        { fontSize: 9, color: T.ink3, marginTop: 1 },
  cardDetails:     { gap: 3, marginBottom: 6 },
  detailRow:       { flexDirection: 'row', alignItems: 'center', gap: 4 },
  detailTxt:       { fontSize: 11, color: T.ink2 },
  detailDot:       { fontSize: 11, color: T.ink3, marginHorizontal: 1 },
  reasonRow:       { backgroundColor: T.coral + '10', borderRadius: 6, padding: 5, marginTop: 2 },
  reassignRow:     { backgroundColor: T.warning + '18' },
  reasonTxt:       { fontSize: 10, color: T.coral, flex: 1, fontWeight: '600' },
  cardFooter:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', borderTopWidth: 1, borderTopColor: T.border, paddingTop: 6 },
  cardPrice:       { fontSize: 13, fontWeight: '900', color: T.coral },
  cardActions:     { flexDirection: 'row', alignItems: 'center', gap: 6 },
  viewBtn:         { flexDirection: 'row', alignItems: 'center', gap: 3, paddingHorizontal: 8, paddingVertical: 4, borderRadius: 999, borderWidth: 1.5, borderColor: T.coral },
  viewBtnTxt:      { fontSize: 10, fontWeight: '700', color: T.coral },
  declineBtn:      { flexDirection: 'row', alignItems: 'center', gap: 3, paddingHorizontal: 8, paddingVertical: 4, borderRadius: 999, backgroundColor: T.coral + '12', borderWidth: 1.5, borderColor: T.coral },
  declineBtnTxt:   { fontSize: 10, fontWeight: '700', color: T.coral },
});