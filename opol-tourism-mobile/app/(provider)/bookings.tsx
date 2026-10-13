import { useState, useCallback, useMemo, memo, useEffect, useRef, useSyncExternalStore } from 'react';
import {
  View, Text, StyleSheet, FlatList, TouchableOpacity,
  RefreshControl, ActivityIndicator, Alert, Modal,
  Animated, Dimensions, ScrollView, StatusBar, Linking,
  TextInput, KeyboardAvoidingView, Platform,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { useFocusEffect, useLocalSearchParams } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import ViewRouteModal from './ViewRouteModal';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { providerApi } from '../../src/services/providerApi';
import { COLORS, SPACING, SHADOW } from '../../src/constants/theme';

const { height: SH } = Dimensions.get('window');

const STATUS_META: Record<string, { label: string; color: string; bg: string; cardBg: string }> = {
  pending:        { label: 'Pending',    color: '#d97706', bg: 'rgba(217,119,6,0.1)',  cardBg: '#fef3c7' },
  approved:       { label: 'Approved',   color: '#0e9f6e', bg: 'rgba(14,159,110,0.1)', cardBg: '#d1fae5' },
  // Custom tour only: the GUIDE has accepted; this provider's own
  // service (and any others) may still be pending, and payment is still
  // to come. Without an entry the raw word 'accepted' was shown.
  accepted:       { label: 'Guide accepted', color: '#0e9f6e', bg: 'rgba(14,159,110,0.1)', cardBg: '#d1fae5' },
  rejected:       { label: 'Rejected',   color: '#dc2626', bg: 'rgba(220,38,38,0.1)',  cardBg: '#fee2e2' },
  // Keyed 'paid' (not 'partially_paid') to match what's actually
  // stored now — the 20% downpayment IS service_only's complete
  // online-payment obligation, from the system's own tracking
  // perspective; the remaining 80% is cash the provider collects
  // directly, outside the system entirely. The "(20%)" in the label
  // keeps this clear to the provider without needing a separate status
  // value for it.
  paid:           { label: 'Paid (20%)', color: COLORS.primary, bg: '#dbeafe', cardBg: '#dbeafe' },
  // FIX: previously identical to 'approved' (#0e9f6e) — a provider
  // scanning the list couldn't visually tell Approved and Completed
  // apart at a glance, since they looked exactly the same. Purple is a
  // distinct hue from every other status in this palette.
  completed:      { label: 'Completed',  color: '#7c3aed', bg: 'rgba(124,58,237,0.1)', cardBg: '#ede9fe' },
  // Distinct from 'rejected' (confirmed real value from
  // ServiceOnlyBookingController::cancel()) — a booking given up on
  // (by the tourist, or automatically after 12h with no provider
  // response), not an active decision the provider made. Neutral
  // gray, not red.
  cancelled:      { label: 'Cancelled',  color: '#6b7280', bg: 'rgba(107,114,128,0.1)', cardBg: '#f3f4f6' },
};

// The retired name of 'paid' — an old row may still carry it.
STATUS_META.partially_paid = STATUS_META.paid;

function formatPeso(n: number) {
  // FIX: same issue as bookingShared.ts's own formatPeso — without an
  // explicit maximumFractionDigits, a value like 1234.50 (just 1234.5
  // in floating point) displayed as "₱1,234.5" instead of the correct
  // two-digit centavos "₱1,234.50". Forces exactly 2 decimals whenever
  // there's a fractional part; whole-peso amounts stay clean.
  const hasCents = Math.round(n * 100) % 100 !== 0;
  return `₱${n.toLocaleString('en-PH', hasCents ? { minimumFractionDigits: 2, maximumFractionDigits: 2 } : { minimumFractionDigits: 0 })}`;
}

// Converts a raw 'HH:MM:SS' or 'HH:MM' time string into a readable
// 12-hour format like '6:00 AM' — same reasoning as the tourist side.
function formatTime12h(time: string): string {
  const [hStr, mStr] = time.split(':');
  const h24 = parseInt(hStr, 10);
  const period = h24 < 12 ? 'AM' : 'PM';
  const h12 = h24 % 12 === 0 ? 12 : h24 % 12;
  return `${h12}:${mStr} ${period}`;
}

// Only meaningful for a 'paid' booking — determines whether the
// service is still upcoming, happening right now (today falls
// anywhere within the stay/ride range), or the date has fully passed
// and it's genuinely overdue for the provider to mark complete.
function getTimelineStatus(item: any): 'ongoing' | 'overdue' | null {
  if (item.status !== 'paid') return null;
  const startStr = item.booking_date;
  const endStr = item.end_date ?? item.booking_date;
  if (!startStr) return null;
  const today = new Date(); today.setHours(0, 0, 0, 0);
  const start = new Date(startStr); start.setHours(0, 0, 0, 0);
  const end = new Date(endStr); end.setHours(0, 0, 0, 0);
  if (today > end) return 'overdue';
  if (today >= start && today <= end) return 'ongoing';
  return null;
}

// ── Auto-cancel countdown ────────────────────────────────────
// Only meaningful for a booking still in 'pending' status — mirrors
// the same 12h deadline the backend's bookings:auto-cancel-pending
// command enforces (deadline = created_at + 12h). Re-ticks once a
// minute, matching the web admin/barangay pages' own timer engine.
// ONE shared one-minute ticker for every countdown on screen (it used to be a separate interval per
// card). It only runs while at least one countdown is showing.
const tickListeners = new Set<() => void>();
let tickTimer: ReturnType<typeof setInterval> | null = null;
let tickNow = Date.now();
function subscribeTick(cb: () => void) {
  if (tickListeners.size === 0) {
    tickNow = Date.now();
    tickTimer = setInterval(() => { tickNow = Date.now(); tickListeners.forEach(f => f()); }, 60000);
  }
  tickListeners.add(cb);
  return () => {
    tickListeners.delete(cb);
    if (tickListeners.size === 0 && tickTimer) { clearInterval(tickTimer); tickTimer = null; }
  };
}
const getTick  = () => tickNow;
const noopSub  = () => () => {};
const getZero  = () => 0;

function useCountdown(createdAt: string | null | undefined) {
  // the shared tick only triggers a re-render each minute; the clock itself is read fresh
  useSyncExternalStore(createdAt ? subscribeTick : noopSub, createdAt ? getTick : getZero);
  const now = Date.now();

  if (!createdAt) return null;
  const deadlineMs = new Date(createdAt).getTime() + 12 * 60 * 60 * 1000;
  const diffMs = deadlineMs - now;

  if (diffMs <= 0) {
    return { label: 'Expired', urgent: true, expired: true };
  }

  const totalMinutes = Math.floor(diffMs / 60000);
  const hours = Math.floor(totalMinutes / 60);
  const minutes = totalMinutes % 60;
  const label = hours > 0 ? `${hours}h ${minutes}m left` : `${minutes}m left`;
  return { label, urgent: hours < 2, expired: false };
}

// ── Booking Card ─────────────────────────────────────────────
const BookingCard = memo(function BookingCard({ item, onPress }: { item: any; onPress: (item: any) => void }) {
  const meta = STATUS_META[item.status] ?? { label: item.status, color: COLORS.textMuted, bg: COLORS.background };
  const timelineStatus = getTimelineStatus(item);
  // Only ever relevant while pending — every other status either
  // already got a response or is past the point where a response
  // still matters.
  // service_only: 12h from when it was created (auto-CANCELLED). Custom tour: this
  // provider's OWN service window (auto-REJECTED) — the server sends its exact
  // deadline, which useCountdown takes as "deadline minus 12h".
  const countdown = useCountdown(
    item.booking_type === 'custom'
      ? (item.respond_by ? new Date(new Date(item.respond_by).getTime() - 12 * 60 * 60 * 1000).toISOString() : null)
      : (item.status === 'pending' ? item.created_at : null)
  );

  return (
    <TouchableOpacity style={[s.card, { backgroundColor: meta.cardBg ?? '#fff' }]} onPress={() => onPress(item)} activeOpacity={0.93}>
      <View style={s.cardTop}>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6, flexWrap: 'wrap' }}>
          <View style={[s.statusPill, { backgroundColor: meta.bg }]}>
            <View style={[s.statusDot, { backgroundColor: meta.color }]} />
            <Text style={[s.statusPillTxt, { color: meta.color }]}>{meta.label}</Text>
          </View>
          {timelineStatus === 'ongoing' && (
            <View style={[s.statusPill, { backgroundColor: '#dbeafe' }]}>
              <Ionicons name="radio-outline" size={11} color="#2563eb" />
              <Text style={[s.statusPillTxt, { color: '#2563eb', marginLeft: 3 }]}>Ongoing</Text>
            </View>
          )}
          {timelineStatus === 'overdue' && (
            <View style={[s.statusPill, { backgroundColor: '#fef3c7' }]}>
              <Ionicons name="alert-circle-outline" size={11} color="#b45309" />
              <Text style={[s.statusPillTxt, { color: '#b45309', marginLeft: 3 }]}>Needs Completion</Text>
            </View>
          )}
          {countdown && (
            <View style={[s.statusPill, { backgroundColor: countdown.urgent ? 'rgba(220,38,38,0.1)' : 'rgba(217,119,6,0.1)' }]}>
              <Ionicons name="hourglass-outline" size={11} color={countdown.urgent ? '#dc2626' : '#b45309'} />
              <Text style={[s.statusPillTxt, { color: countdown.urgent ? '#dc2626' : '#b45309', marginLeft: 3 }]}>{countdown.label}</Text>
            </View>
          )}
        </View>
        {/* FIX: same multi-provider issue already fixed in the detail
            sheet below — item.total_price is the WHOLE booking's total
            across every service, regardless of owner. In a combined
            booking split across two providers, this showed each
            provider an amount that included the other's own service.
            Summed here from only this provider's own services instead. */}
        <Text style={s.priceTag}>{formatPeso((item.my_service_statuses ?? []).reduce((sum: number, svc: any) => sum + (svc.amount ?? 0), 0))}</Text>
      </View>

      <Text style={s.serviceNames} numberOfLines={2}>
        {item.service_names?.length ? item.service_names.join(', ') : 'Service booking'}
      </Text>

      <View style={s.metaRow}>
        <Ionicons name="person-outline" size={13} color={COLORS.textMuted} />
        <Text style={s.metaTxt}>{item.tourist_name ?? 'Tourist'}</Text>
      </View>
      <View style={s.metaRow}>
        <Ionicons name="calendar-outline" size={13} color={COLORS.textMuted} />
        <Text style={s.metaTxt}>
          {item.booking_date ? new Date(item.booking_date).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' }) : '—'}
          {item.end_date ? ` → ${new Date(item.end_date).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' })}` : ''}
          {item.start_time ? ` · ${formatTime12h(item.start_time)}` : ''}
        </Text>
      </View>
    </TouchableOpacity>
  );
});

// ── Main Screen ───────────────────────────────────────────────
export default function ProviderBookingsScreen() {
  const insets = useSafeAreaInsets();

  const [bookings,   setBookings]   = useState<any[]>([]);
  const [loading,    setLoading]    = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [statusFilter, setStatusFilter] = useState<string | null>('needs_action'); // opens on "New"; null = All
  const [filterOpen, setFilterOpen] = useState(false);
  const [typeFilter, setTypeFilter] = useState<'transportation' | 'accommodation' | null>(null); // null = All Types
  const [typeFilterOpen, setTypeFilterOpen] = useState(false);

  const [detailItem,    setDetailItem]    = useState<any>(null);
  const [detailVisible, setDetailVisible] = useState(false);
  const [routeModalVisible, setRouteModalVisible] = useState(false);
  const sheetAnim = useState(new Animated.Value(SH))[0];
  const [actingOn, setActingOn] = useState(false);
  const [rejectModalVisible, setRejectModalVisible] = useState(false);
  const [rejectReasonText, setRejectReasonText] = useState('');
  const [rejectingServiceId, setRejectingServiceId] = useState<string | null>(null);
  const [expandedReasonId, setExpandedReasonId] = useState<string | null>(null);

  const loadedOnce = useRef(false);   // spinner only on the very first load — coming back to the tab refreshes silently
  const loadSeq    = useRef(0);       // a slow older reply must never overwrite a newer one
  const alive      = useRef(true);
  useEffect(() => { alive.current = true; return () => { alive.current = false; }; }, []);

  const load = useCallback(async () => {
    const seq = ++loadSeq.current;
    try {
      const res = await providerApi.getMyBookings();
      if (!alive.current || seq !== loadSeq.current) return;
      const list = res.data?.data ?? res.data ?? [];
      // an old 'partially_paid' row is a 'paid' booking (the 20% downpayment IS the complete online payment)
      setBookings(Array.isArray(list) ? list.map((b: any) => ({ ...b, status: b.status === 'partially_paid' ? 'paid' : b.status })) : []);
      loadedOnce.current = true;
    } catch {
      if (alive.current && !loadedOnce.current) Alert.alert('Error', 'Failed to load bookings.');
    } finally {
      if (alive.current && seq === loadSeq.current) { setLoading(false); setRefreshing(false); }
    }
  }, []);

  useFocusEffect(useCallback(() => { load(); }, [load]));

  // Opened from the Home banner or its "Bookings" tile: jump to the New filter, even if another
  // filter was chosen before (`t` is fresh every time, so it works on every visit).
  const params = useLocalSearchParams<{ filter?: string; t?: string }>();
  useEffect(() => {
    if (params.filter === 'new') { setStatusFilter('needs_action'); setTypeFilter(null); setFilterOpen(false); setTypeFilterOpen(false); }
  }, [params.filter, params.t]);

  // Same "ready to complete" rule used in the detail sheet
  // (canComplete) — replicated here so the list-level filter matches
  // exactly, not an approximation of it.
  const needsAction = useCallback((b: any) => {
    // A finished booking never needs the provider's action — this also stops a
    // stale "resubmitted" flag on an old service row from keeping a completed
    // (or cancelled / rejected) booking in New forever.
    if (['completed', 'cancelled', 'rejected'].includes(b.status)) return false;
    if (b.booking_type === 'custom') {
      return (['pending', 'accepted'].includes(b.status)
        && (b.my_service_statuses ?? []).some((s: any) => s.status === 'pending'))
        // a paid tour with a service of theirs that can now be marked completed
        || (b.my_service_statuses ?? []).some((s: any) => s.can_complete);
    }
    if (b.status === 'pending') {
      // Pending can also mean "waiting on a DIFFERENT provider's service" — then I have already
      // answered and there is nothing for me to do (the same rule the custom tours use above).
      const mine = b.my_service_statuses ?? [];
      return mine.length === 0 || mine.some((s: any) => s.status === 'pending');
    }
    if (b.status === 'paid') {
      const serviceDateStr = b.end_date ?? b.booking_date;
      const started = serviceDateStr ? new Date(serviceDateStr) <= new Date() : true;
      if (started) return true;
    }
    return (b.my_service_statuses ?? []).some((s: any) => s.was_resubmitted);
  }, []);

  // Latest activity on a booking as THIS provider sees it (server-computed);
  // older payloads without it fall back to updated_at / created_at.
  const activityMs = (b: any) =>
    new Date(b.last_activity_at ?? b.updated_at ?? b.created_at ?? 0).getTime();

  const filteredBookings = useMemo(
    () => bookings
      .filter(b => {
        if (!statusFilter) return true;
        if (statusFilter === 'needs_action') return needsAction(b);
        // 'Paid' also covers the older 'partially_paid' rows.
        if (statusFilter === 'paid') return b.status === 'paid' || b.status === 'partially_paid';
        return b.status === statusFilter;
      })
      .filter(b => {
        if (!typeFilter) return true;
        // Checks THIS provider's own services in the booking
        // (my_service_statuses), not every service in a combined
        // booking — a provider filtering "Transportation" should only
        // see bookings where their OWN part is transportation, not
        // bookings where some other provider's accommodation happens
        // to be bundled alongside a transport service that isn't theirs.
        const myServices = b.my_service_statuses ?? [];
        return typeFilter === 'transportation'
          ? myServices.some((s: any) => s.is_transport)
          : myServices.some((s: any) => !s.is_transport);
      })
      // "New" is the provider's feed (their New): latest activity on top.
      .sort((a, b) => statusFilter === 'needs_action' ? activityMs(b) - activityMs(a) : 0),
    [bookings, statusFilter, typeFilter, needsAction]
  );
  // The number in the header is exactly what the "New" filter lists (the same function).
  const needsActionCount = useMemo(() => bookings.filter(needsAction).length, [bookings, needsAction]);
  const filtersActive = statusFilter !== null || typeFilter !== null;
  const clearFilters = () => { setStatusFilter(null); setTypeFilter(null); setFilterOpen(false); setTypeFilterOpen(false); };

  const openDetail = useCallback((item: any) => {
    setDetailItem(item);
    setDetailVisible(true);
    Animated.spring(sheetAnim, { toValue: 0, useNativeDriver: true, tension: 65, friction: 11 }).start();
  }, [sheetAnim]);

  const renderCard = useCallback(({ item }: { item: any }) => <BookingCard item={item} onPress={openDetail} />, [openDetail]);

  const closeDetail = () => {
    Animated.timing(sheetAnim, { toValue: SH, duration: 260, useNativeDriver: true }).start(() => {
      setDetailVisible(false);
      setDetailItem(null);
    });
  };

  // Shared by Accept/Reject/Complete — all three just call the same
  // endpoint with a different status value.
  const updateStatus = async (status: 'approved' | 'rejected' | 'completed', serviceId?: string, rejectionReason?: string) => {
    if (!detailItem) return;
    setActingOn(true);
    try {
      const res = await providerApi.updateBookingStatus(detailItem.id, status, rejectionReason, serviceId);
      if (status === 'completed' && detailItem.booking_type !== 'custom') {
        // Whole-booking action — nothing else to decide on, safe to
        // close and return to the list. (A custom tour completes one SERVICE at a
        // time, and the provider may own several, so that stays open like approve.)
        closeDetail();
      } else {
        // FIX: previously always closed the whole sheet here — but a
        // provider can own MULTIPLE services within one combined
        // booking, and closing after acting on just one meant they'd
        // have to reopen the booking to decide on the next one. Update
        // in place with the response's fresh data instead, so the
        // sheet stays open and immediately reflects this service's new
        // status alongside any of their other services still pending.
        setDetailItem(res.data?.data ?? detailItem);
      }
      load();
    } catch (e: any) {
      Alert.alert('Error', e?.response?.data?.message ?? 'Could not update booking.');
    } finally {
      setActingOn(false);
    }
  };

  const confirmReject = (serviceId: string) => {
    setRejectingServiceId(serviceId);
    setRejectReasonText('');
    setRejectModalVisible(true);
  };

  const submitReject = () => {
    if (!rejectReasonText.trim() || !rejectingServiceId) return;
    setRejectModalVisible(false);
    updateStatus('rejected', rejectingServiceId, rejectReasonText.trim());
  };

  const confirmComplete = () => {
    Alert.alert(
      'Mark as Completed?',
      'Confirm this service has been fully provided.',
      [
        { text: 'Cancel', style: 'cancel' },
        { text: 'Mark Complete', onPress: () => updateStatus('completed') },
      ]
    );
  };

  // ── Detail sheet ──────────────────────────────────────────
  const renderDetailSheet = () => {
    if (!detailItem) return null;
    const meta = STATUS_META[detailItem.status] ?? { label: detailItem.status, color: COLORS.textMuted, bg: COLORS.background };
    // FIX: previously gated on the booking's own overall status
    // (detailItem.status) — but a combined booking can include another
    // provider's service too, and that overall status stays 'pending'
    // until EVERY service has a decision. Approve/Reject now live
    // inline per-service instead (see "Your Services" section below),
    // since a provider can own multiple services in one booking, each
    // needing its own independent decision.
    // Matches the backend's own rule exactly (ProviderApiController's
    // updateBookingStatus) — uses end_date when present (accommodation's
    // checkout day) so a multi-night stay isn't completable on check-in
    // day, falling back to booking_date otherwise.
    const serviceDateStr = detailItem.end_date ?? detailItem.booking_date;
    const serviceDateStarted = serviceDateStr ? new Date(serviceDateStr) <= new Date() : true;
    const canComplete = detailItem.status === 'paid' && serviceDateStarted && detailItem.booking_type !== 'custom';

    return (
      <Modal visible={detailVisible} transparent animationType="none" onRequestClose={closeDetail}>
        <TouchableOpacity style={d.backdrop} activeOpacity={1} onPress={closeDetail} />
        <Animated.View style={[d.sheet, { transform: [{ translateY: sheetAnim }] }]}>
          <View style={d.handle} />
          <TouchableOpacity style={d.closeBtn} onPress={closeDetail} activeOpacity={0.7}>
            <Ionicons name="close" size={20} color={COLORS.textMuted} />
          </TouchableOpacity>

          <ScrollView showsVerticalScrollIndicator={false} contentContainerStyle={{ paddingBottom: insets.bottom + 120 }}>
            <View style={d.body}>
              <View style={[d.statusBadge, { backgroundColor: meta.bg }]}>
                <View style={[d.statusDot, { backgroundColor: meta.color }]} />
                <Text style={[d.statusBadgeTxt, { color: meta.color }]}>{meta.label}</Text>
              </View>
              {/* Auto-cancel countdown — this booking will be
                  automatically cancelled if left pending too long, so
                  the provider sees the actual urgency, not just the
                  static "Pending" label. */}
              {detailItem.booking_type === 'custom'
                ? (!!detailItem.respond_by && (
                    <DetailTimerBanner
                      createdAt={new Date(new Date(detailItem.respond_by).getTime() - 12 * 60 * 60 * 1000).toISOString()}
                      verb="rejects"
                    />
                  ))
                : (detailItem.status === 'pending' && <DetailTimerBanner createdAt={detailItem.created_at} />)}
              {/* Only shown when this booking involves another
                  provider's service too, and this provider's own
                  decision differs from the still-pending overall
                  status — e.g. "You approved yours, still waiting on
                  the other provider's service." Without this, a
                  provider who already acted could be confused seeing
                  "Pending" still shown as the main status. */}
              {detailItem.my_status && detailItem.my_status !== detailItem.status && (
                <Text style={d.myStatusNote}>
                  Your decision: {detailItem.my_status === 'approved' ? 'Approved' : detailItem.my_status === 'rejected' ? 'Rejected' : 'Pending'}
                  {detailItem.status === 'pending'
                    ? (detailItem.booking_type === 'custom' ? ' — still waiting on the guide or another provider' : ' — waiting on another provider\'s service')
                    : ''}
                </Text>
              )}

              <Text style={d.serviceNames}>
                {detailItem.service_names?.length ? detailItem.service_names.join(', ') : 'Service booking'}
              </Text>

              <View style={d.divider} />

              <Text style={d.sectionTitle}>Tourist</Text>
              <View style={d.detailsGrid}>
                <View style={d.detailRow}>
                  <View style={d.detailIcon}><Ionicons name="person-outline" size={15} color={COLORS.primary} /></View>
                  <View style={{ flex: 1 }}>
                    <Text style={d.detailLabel}>Name</Text>
                    <Text style={d.detailValue}>{detailItem.tourist_name ?? '—'}</Text>
                  </View>
                </View>
                {detailItem.tourist_phone && (
                  <View style={d.detailRow}>
                    <View style={d.detailIcon}><Ionicons name="call-outline" size={15} color={COLORS.primary} /></View>
                    <View style={{ flex: 1 }}>
                      <Text style={d.detailLabel}>Phone</Text>
                      <Text style={d.detailValue}>{detailItem.tourist_phone}</Text>
                    </View>
                  </View>
                )}
                {detailItem.tourist_email && (
                  <View style={d.detailRow}>
                    <View style={d.detailIcon}><Ionicons name="mail-outline" size={15} color={COLORS.primary} /></View>
                    <View style={{ flex: 1 }}>
                      <Text style={d.detailLabel}>Email</Text>
                      <Text style={d.detailValue}>{detailItem.tourist_email}</Text>
                    </View>
                  </View>
                )}
              </View>

              {/* Direct contact — matches the same tel:/mailto: pattern
                  as the previous bookings screen this replaces. */}
              {(detailItem.tourist_phone || detailItem.tourist_email) && (
                <View style={d.contactRow}>
                  {detailItem.tourist_phone && (
                    <TouchableOpacity
                      style={d.contactBtn}
                      onPress={() => Linking.openURL(`tel:${detailItem.tourist_phone}`)}
                    >
                      <Ionicons name="call" size={16} color="#fff" />
                      <Text style={d.contactBtnTxt}>Call Tourist</Text>
                    </TouchableOpacity>
                  )}
                  {detailItem.tourist_email && (
                    <TouchableOpacity
                      style={[d.contactBtn, { backgroundColor: '#c73e2f' }]}
                      onPress={() => Linking.openURL(`mailto:${detailItem.tourist_email}`)}
                    >
                      <Ionicons name="mail" size={16} color="#fff" />
                      <Text style={d.contactBtnTxt}>Email</Text>
                    </TouchableOpacity>
                  )}
                </View>
              )}

              <View style={d.divider} />

              <Text style={d.sectionTitle}>Booking Details</Text>

              {/* Only ever set for transportation bookings (see
                  ServiceBookingScreen.tsx's submit payload) — its
                  presence alone is a reliable signal this booking has
                  a route worth showing, without needing a separate
                  "is this transport" check here. */}
              {detailItem.meeting_point && (
                <TouchableOpacity
                  style={d.viewRouteBtn}
                  onPress={() => setRouteModalVisible(true)}
                  activeOpacity={0.85}
                >
                  <Ionicons name="map-outline" size={16} color={COLORS.primary} />
                  <Text style={d.viewRouteBtnTxt}>View Selected Route</Text>
                  <Ionicons name="chevron-forward" size={16} color={COLORS.primary} />
                </TouchableOpacity>
              )}

              {/* Each of THIS provider's own services in the booking,
                  shown as its own section with its own Approve/Reject —
                  needed because a single provider can own MULTIPLE
                  services within one combined booking (e.g. they offer
                  both the transport and the accommodation together),
                  and each deserves an independent decision rather than
                  one shared action for the whole booking. A combined
                  booking can also include a DIFFERENT provider's
                  service too — my_service_statuses is already filtered
                  server-side to only this provider's own rows, so
                  nothing from another provider ever shows here. */}
              {(detailItem.my_service_statuses ?? []).length > 0 && (
                <View style={d.servicesSection}>
                  <View style={d.servicesSectionHeader}>
                    <Text style={d.sectionTitle}>
                      {(detailItem.my_service_statuses ?? []).length > 1 ? 'Your Services' : 'Your Service'}
                    </Text>
                    {(detailItem.my_service_statuses ?? []).length > 1 && (
                      <Text style={d.servicesSectionHint}>Each service is decided on separately</Text>
                    )}
                  </View>
                  <View style={d.servicesGrid}>
                    {(detailItem.my_service_statuses ?? []).map((svc: any) => {
                    const svcMeta = STATUS_META[svc.status] ?? { label: svc.status, color: COLORS.textMuted, bg: COLORS.background };
                    return (
                      <View key={svc.service_id} style={[d.serviceStatusCard, { borderLeftColor: svcMeta.color }]}>
                        <View style={d.serviceStatusHeader}>
                          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6, flex: 1 }}>
                            <Ionicons name={svc.is_transport ? 'car-outline' : 'bed-outline'} size={14} color={COLORS.textMuted} />
                            <Text style={d.serviceStatusName} numberOfLines={1}>{svc.service_name}</Text>
                          </View>
                          <View style={[d.serviceStatusBadge, { backgroundColor: svcMeta.bg }]}>
                            <Text style={[d.serviceStatusBadgeTxt, { color: svcMeta.color }]}>{svcMeta.label}</Text>
                          </View>
                        </View>

                        {/* This service's own details — date, pax, and
                            price breakdown specific to its own type,
                            rather than a shared grid mixing every
                            service in the booking together. */}
                        <View style={d.svcDetailsBlock}>
                          {svc.is_transport ? (
                            <>
                              <View style={d.svcDetailRow}>
                                <Text style={d.svcDetailLabel}>Ride Date</Text>
                                <Text style={d.svcDetailValue}>
                                  {svc.transport_date ? new Date(svc.transport_date).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' }) : '—'}
                                  {svc.start_time ? ` · ${formatTime12h(svc.start_time)}` : ''}
                                </Text>
                              </View>
                              <View style={d.svcDetailRow}>
                                <Text style={d.svcDetailLabel}>Riding</Text>
                                <Text style={d.svcDetailValue}>{detailItem.ride_group_size ?? detailItem.group_size} pax</Text>
                              </View>
                              <View style={d.svcDetailRow}>
                                <Text style={d.svcDetailLabel}>Rate</Text>
                                <Text style={d.svcDetailValue}>{formatPeso(svc.base_fare ?? 0)} base + {formatPeso(svc.price_per_km ?? 0)}/km</Text>
                              </View>
                            </>
                          ) : (
                            <>
                              <View style={d.svcDetailRow}>
                                <Text style={d.svcDetailLabel}>Check-in</Text>
                                <Text style={d.svcDetailValue}>{svc.check_in ? new Date(svc.check_in).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' }) : '—'}</Text>
                              </View>
                              {svc.check_out && (
                                <View style={d.svcDetailRow}>
                                  <Text style={d.svcDetailLabel}>Check-out</Text>
                                  <Text style={d.svcDetailValue}>
                                    {new Date(svc.check_out).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })}
                                    {svc.nights ? ` · ${svc.nights} night${svc.nights !== 1 ? 's' : ''}` : ''}
                                  </Text>
                                </View>
                              )}
                              <View style={d.svcDetailRow}>
                                <Text style={d.svcDetailLabel}>Staying</Text>
                                <Text style={d.svcDetailValue}>{detailItem.group_size} pax</Text>
                              </View>
                              <View style={d.svcDetailRow}>
                                <Text style={d.svcDetailLabel}>Rate</Text>
                                <Text style={d.svcDetailValue}>{formatPeso(svc.price ?? 0)}/night</Text>
                              </View>
                            </>
                          )}
                          <View style={[d.svcDetailRow, { marginTop: 2 }]}>
                            <Text style={[d.svcDetailLabel, { fontWeight: '800', color: COLORS.text }]}>Your Amount</Text>
                            <Text style={[d.svcDetailValue, { fontWeight: '800', color: COLORS.primary, fontSize: 14 }]}>{formatPeso(svc.amount ?? 0)}</Text>
                          </View>
                        </View>
                        {detailItem.status === 'completed' && (
                          <View style={d.serviceRatingWaitBlock}>
                            {svc.my_rating ? (
                              <>
                                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 3 }}>
                                  {[1,2,3,4,5].map(i => (
                                    <Ionicons key={i} name="star" size={14} color={i <= svc.my_rating.rating ? '#fbbf24' : '#e5e7eb'} />
                                  ))}
                                  <Text style={d.serviceRatingVal}>{svc.my_rating.rating}/5</Text>
                                </View>
                                {svc.my_rating.comment && (
                                  <Text style={d.serviceRatingComment}>"{svc.my_rating.comment}"</Text>
                                )}
                              </>
                            ) : (
                              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 4 }}>
                                <Ionicons name="hourglass-outline" size={13} color={COLORS.textMuted} />
                                <Text style={d.serviceWaitingTxt}>Waiting for tourist's review</Text>
                              </View>
                            )}
                          </View>
                        )}
                        {svc.status === 'rejected' && (
                          <TouchableOpacity
                            onPress={() => setExpandedReasonId(id => id === svc.service_id ? null : svc.service_id)}
                            activeOpacity={0.7}
                            style={{ marginTop: 6 }}
                          >
                            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 4 }}>
                              <Ionicons name={expandedReasonId === svc.service_id ? 'chevron-up' : 'chevron-down'} size={13} color="#dc2626" />
                              <Text style={d.viewReasonLink}>
                                {expandedReasonId === svc.service_id ? 'Hide Reason' : 'View Reason'}
                              </Text>
                            </View>
                            {expandedReasonId === svc.service_id && (
                              <Text style={d.serviceRejectionReason}>
                                {svc.rejection_reason || 'No reason was provided.'}
                              </Text>
                            )}
                          </TouchableOpacity>
                        )}
                        {svc.status === 'pending' && (
                          <View style={d.serviceBtnRow}>
                            <TouchableOpacity
                              style={[d.serviceBtn, d.serviceRejectBtn]}
                              onPress={() => confirmReject(svc.service_id)}
                              disabled={actingOn}
                            >
                              <Ionicons name="close-circle-outline" size={15} color="#dc2626" />
                              <Text style={[d.serviceBtnTxt, { color: '#dc2626' }]}>Reject</Text>
                            </TouchableOpacity>
                            <TouchableOpacity
                              style={[d.serviceBtn, d.serviceApproveBtn]}
                              onPress={() => {
                                Alert.alert(
                                  'Approve This Service?',
                                  `${svc.service_name} will be approved for the tourist.`,
                                  [
                                    { text: 'Cancel', style: 'cancel' },
                                    { text: 'Approve', onPress: () => updateStatus('approved', svc.service_id) },
                                  ]
                                );
                              }}
                              disabled={actingOn}
                            >
                              <Ionicons name="checkmark-circle-outline" size={15} color="#16a34a" />
                              <Text style={[d.serviceBtnTxt, { color: '#16a34a' }]}>Approve</Text>
                            </TouchableOpacity>
                          </View>
                        )}
                        {/* Custom tour: complete THIS service once it's paid, approved and its
                            date has started (the server decides, and sends can_complete). */}
                        {svc.can_complete && (
                          <View style={d.serviceBtnRow}>
                            <TouchableOpacity
                              style={[d.serviceBtn, d.serviceApproveBtn]}
                              onPress={() => {
                                Alert.alert(
                                  'Mark as Completed?',
                                  `Confirm ${svc.service_name} has been fully provided.`,
                                  [
                                    { text: 'Cancel', style: 'cancel' },
                                    { text: 'Mark Complete', onPress: () => updateStatus('completed', svc.service_id) },
                                  ]
                                );
                              }}
                              disabled={actingOn}
                            >
                              <Ionicons name="checkmark-done-outline" size={15} color="#16a34a" />
                              <Text style={[d.serviceBtnTxt, { color: '#16a34a' }]}>Mark Completed</Text>
                            </TouchableOpacity>
                          </View>
                        )}
                        {/* Paid and approved, but its date hasn't started yet — say when. */}
                        {!!svc.complete_from && (
                          <Text style={{ fontSize: 11, color: COLORS.textMuted, marginTop: 6 }}>
                            You can mark this service completed from {svc.complete_from}.
                          </Text>
                        )}
                      </View>
                    );
                    })}
                  </View>
                </View>
              )}

              {/* FIX: previously repeated each service's own amount here
                  too, even though it's already clearly shown inside its
                  own card above — every number in this booking was
                  effectively shown twice. This card now only adds
                  genuinely new information: the total and the 20%/80%
                  split, not a second copy of what's already visible. */}
              <View style={d.totalCard}>
                {/* FIX: previously used detailItem.total_price — the
                    WHOLE booking's total across every service,
                    regardless of which provider owns them. In a
                    combined booking split across two different
                    providers (e.g. one owns transport, another owns
                    accommodation), this silently showed each provider
                    an amount that included the OTHER provider's own
                    service — money that was never actually theirs to
                    collect. Now summed only from this provider's own
                    services (the same list already rendered above). */}
                {(() => {
                  const myTotal = (detailItem.my_service_statuses ?? []).reduce((sum: number, svc: any) => sum + (svc.amount ?? 0), 0);
                  return (
                    <>
                      <View style={d.totalRow}>
                        <Text style={d.totalCardLabel}>Total</Text>
                        <Text style={d.totalCardValue}>{formatPeso(myTotal)}</Text>
                      </View>
                      <View style={d.totalDivider} />
                      {/* What the tourist pays upfront through the app vs
                          what the provider collects directly in cash — the
                          remaining 80% never goes through the app at all. */}
                      <View style={d.totalRow}>
                        <Text style={d.totalRowLabel}>Downpayment (20%, via app)</Text>
                        <Text style={d.totalRowValue}>{formatPeso(myTotal * 0.2)}</Text>
                      </View>
                      <View style={d.totalRow}>
                        <Text style={[d.totalRowLabel, { fontWeight: '700', color: COLORS.text }]}>Collect in Cash</Text>
                        <Text style={[d.totalRowValue, { color: '#c73e2f' }]}>{formatPeso(myTotal * 0.8)}</Text>
                      </View>
                    </>
                  );
                })()}
              </View>

              {detailItem.notes && (
                <View style={d.detailsGrid}>
                  <View style={d.detailRow}>
                    <View style={d.detailIcon}><Ionicons name="document-text-outline" size={15} color={COLORS.primary} /></View>
                    <View style={{ flex: 1 }}>
                      <Text style={d.detailLabel}>Notes</Text>
                      <Text style={d.detailValue}>{detailItem.notes}</Text>
                    </View>
                  </View>
                </View>
              )}
            </View>
          </ScrollView>

          {/* Sticky action bar — Approve/Reject moved inline per-service
              above (see "Your Services" section), since a provider can
              own multiple services within one combined booking and
              each needs an independent decision. Mark Complete stays
              here since completion is still a whole-booking action. */}
          {canComplete && (
            <View style={[d.actionBar, { paddingBottom: insets.bottom + 12 }]}>
              <TouchableOpacity
                style={[d.actionBtn, { backgroundColor: '#0e9f6e' }]}
                onPress={confirmComplete}
                disabled={actingOn}
              >
                {actingOn ? <ActivityIndicator color="#fff" size="small" /> : (
                  <>
                    <Ionicons name="checkmark-done-outline" size={18} color="#fff" />
                    <Text style={d.actionBtnTxtWhite}>Mark as Completed</Text>
                  </>
                )}
              </TouchableOpacity>
            </View>
          )}
        </Animated.View>
      </Modal>
    );
  };

  const filterOptions = [
    { key: null,             label: 'All' },
    // Special, computed filter — not a single status match. Catches:
    // brand-new never-reviewed bookings, ones ready to mark complete,
    // and ones with a resubmitted service needing a fresh look. See
    // filteredBookings below for the actual logic.
    { key: 'needs_action',   label: 'New' },
    { key: 'pending',        label: 'Pending' },
    { key: 'approved',       label: 'Approved' },
    { key: 'accepted',       label: 'Guide Accepted' },   // a custom tour the guide accepted
    { key: 'paid',           label: 'Paid' },
    { key: 'completed',      label: 'Completed' },
    { key: 'rejected',       label: 'Rejected' },
    { key: 'cancelled',      label: 'Cancelled' },
  ];

  const typeFilterOptions: { key: 'transportation' | 'accommodation' | null; label: string }[] = [
    { key: null,              label: 'All Types' },
    { key: 'transportation',  label: 'Transportation' },
    { key: 'accommodation',   label: 'Accommodation' },
  ];

  return (
    <View style={s.root}>
      <StatusBar barStyle="dark-content" />

      <LinearGradient colors={[COLORS.primary, COLORS.primary + 'cc']} style={[s.header, { paddingTop: insets.top + 12 }]}>
        <Text style={s.headerTitle}>My Bookings</Text>
        <Text style={s.headerSub}>
          {bookings.length} booking{bookings.length !== 1 ? 's' : ''}
          {needsActionCount > 0 ? ` · ${needsActionCount} need your action` : ''}
        </Text>
      </LinearGradient>

      <View style={{ flexDirection: 'row', gap: 6, paddingHorizontal: SPACING.md, paddingVertical: 6 }}>
        <View style={{ flex: 1, zIndex: 10 }}>
          <TouchableOpacity style={s.filterBtn} onPress={() => { setTypeFilterOpen(false); setFilterOpen(v => !v); }} activeOpacity={0.85}>
            <Ionicons name="filter-outline" size={16} color={COLORS.primary} />
            <Text style={s.filterBtnTxt} numberOfLines={1}>{filterOptions.find(o => o.key === statusFilter)?.label ?? 'All'}</Text>
            <Ionicons name={filterOpen ? 'chevron-up' : 'chevron-down'} size={14} color={COLORS.textMuted} />
          </TouchableOpacity>

          {filterOpen && (
            <>
              {/* Transparent full-screen catcher so tapping anywhere
                  outside the dropdown closes it — same "tap outside to
                  dismiss" behavior the working modal had, just without a
                  visible dark backdrop since this is meant to feel like
                  an inline dropdown, not a separate sheet. */}
              <TouchableOpacity
                style={s.dropdownCatcher}
                activeOpacity={1}
                onPress={() => setFilterOpen(false)}
              />
              <View style={s.dropdownPanel}>
                {filterOptions.map(opt => {
                  const isActive = statusFilter === opt.key;
                  return (
                    <TouchableOpacity
                      key={opt.label}
                      style={[s.dropdownOption, isActive && s.dropdownOptionActive]}
                      onPress={() => { setStatusFilter(opt.key); setFilterOpen(false); }}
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

        <View style={{ flex: 1, zIndex: 9 }}>
          <TouchableOpacity style={s.filterBtn} onPress={() => { setFilterOpen(false); setTypeFilterOpen(v => !v); }} activeOpacity={0.85}>
            <Ionicons name="options-outline" size={16} color={COLORS.primary} />
            <Text style={s.filterBtnTxt} numberOfLines={1}>{typeFilterOptions.find(o => o.key === typeFilter)?.label ?? 'All Types'}</Text>
            <Ionicons name={typeFilterOpen ? 'chevron-up' : 'chevron-down'} size={14} color={COLORS.textMuted} />
          </TouchableOpacity>

          {typeFilterOpen && (
            <>
              <TouchableOpacity
                style={s.dropdownCatcher}
                activeOpacity={1}
                onPress={() => setTypeFilterOpen(false)}
              />
              <View style={[s.dropdownPanel, { left: undefined, right: 0 }]}>
                {typeFilterOptions.map(opt => {
                  const isActive = typeFilter === opt.key;
                  return (
                    <TouchableOpacity
                      key={opt.label}
                      style={[s.dropdownOption, isActive && s.dropdownOptionActive]}
                      onPress={() => { setTypeFilter(opt.key); setTypeFilterOpen(false); }}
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
      </View>

      {loading ? (
        <View style={s.center}><ActivityIndicator size="large" color={COLORS.primary} /></View>
      ) : (
        <FlatList
          data={filteredBookings}
          keyExtractor={item => String(item.id)}
          renderItem={renderCard}
          contentContainerStyle={s.list}
          showsVerticalScrollIndicator={false}
          // Reduces how much work happens in a single render pass when
          // there are more items to draw — was previously left at
          // FlatList's defaults, uninvestigated as a possible cause of
          // a visible glitch elsewhere on screen (the filter row above
          // it) specifically correlating with filters that match more
          // bookings (10 for "All", several for "Pending") vs. filters
          // with just 1 match (which never showed the issue).
          initialNumToRender={8}
          maxToRenderPerBatch={8}
          windowSize={7}
          removeClippedSubviews
          refreshControl={
            <RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={COLORS.primary} />
          }
          ListEmptyComponent={(() => {
            const none     = bookings.length === 0;
            const caughtUp = !none && statusFilter === 'needs_action' && typeFilter === null;
            const noMatch  = !none && !caughtUp && filtersActive;
            return (
              <View style={s.empty}>
                <Ionicons name={(none ? 'calendar-outline' : caughtUp ? 'checkmark-done-outline' : 'funnel-outline') as any} size={52} color={COLORS.textMuted} />
                <Text style={s.emptyTitle}>{none ? 'No bookings yet' : caughtUp ? "You're all caught up" : 'No bookings match'}</Text>
                <Text style={s.emptySub}>
                  {none ? 'Bookings for your services will show up here once tourists start booking.'
                    : caughtUp ? 'No requests to answer and nothing waiting to be marked completed.'
                    : `You have ${bookings.length} booking${bookings.length !== 1 ? 's' : ''}, but none fit the filters you chose.`}
                </Text>
                {(caughtUp || noMatch) ? (
                  <TouchableOpacity style={s.clearBtn} onPress={clearFilters} activeOpacity={0.85}>
                    <Text style={s.clearBtnTxt}>{caughtUp ? 'Show all bookings' : 'Clear filters'}</Text>
                  </TouchableOpacity>
                ) : null}
              </View>
            );
          })()}
        />
      )}

      {renderDetailSheet()}

      <ViewRouteModal
        visible={routeModalVisible}
        routeData={detailItem?.meeting_point}
        onClose={() => setRouteModalVisible(false)}
      />

      <Modal visible={rejectModalVisible} transparent animationType="slide" onRequestClose={() => setRejectModalVisible(false)}>
        <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={rm.overlay}>
          <TouchableOpacity style={rm.backdrop} activeOpacity={1} onPress={() => setRejectModalVisible(false)} />
          <View style={rm.sheet}>
            <View style={rm.handle} />
            <Text style={rm.title}>Reject this booking?</Text>
            <Text style={rm.subtitle}>
              Let {detailItem?.tourist_name ?? 'the tourist'} know what's wrong, so they can fix it and resubmit, or decide to remove this service instead.
            </Text>
            <TextInput
              style={rm.input}
              placeholder="e.g. Not available on this date, fully booked, price no longer valid..."
              placeholderTextColor={COLORS.textMuted}
              value={rejectReasonText}
              onChangeText={setRejectReasonText}
              multiline
              numberOfLines={4}
              textAlignVertical="top"
              autoFocus
            />
            <View style={rm.btnRow}>
              <TouchableOpacity style={rm.cancelBtn} onPress={() => setRejectModalVisible(false)}>
                <Text style={rm.cancelBtnTxt}>Cancel</Text>
              </TouchableOpacity>
              <TouchableOpacity
                style={[rm.rejectBtn, !rejectReasonText.trim() && { opacity: 0.5 }]}
                onPress={submitReject}
                disabled={!rejectReasonText.trim() || actingOn}
              >
                {actingOn ? (
                  <ActivityIndicator size="small" color="#fff" />
                ) : (
                  <Text style={rm.rejectBtnTxt}>Reject Booking</Text>
                )}
              </TouchableOpacity>
            </View>
          </View>
        </KeyboardAvoidingView>
      </Modal>
    </View>
  );
}

// ── Detail sheet timer banner ────────────────────────────────
// Separate small component (rather than inlining the hook call
// directly in renderDetailSheet, which is a plain function, not a
// component) so useCountdown's own hooks rules are respected — hooks
// can only be called from an actual component or another hook.
function DetailTimerBanner({ createdAt, verb = 'cancels' }: { createdAt: string | null | undefined; verb?: 'cancels' | 'rejects' }) {
  const countdown = useCountdown(createdAt);
  if (!countdown) return null;
  return (
    <View style={[d.timerBanner, countdown.urgent && d.timerBannerUrgent]}>
      <Ionicons name="hourglass-outline" size={15} color={countdown.urgent ? '#dc2626' : '#b45309'} />
      <Text style={[d.timerBannerTxt, { color: countdown.urgent ? '#dc2626' : '#b45309' }]}>
        Auto-{verb} in {countdown.label} if you don't respond
      </Text>
    </View>
  );
}

const s = StyleSheet.create({
  root:   { flex: 1, backgroundColor: '#f0f2f5' },
  center: { flex: 1, justifyContent: 'center', alignItems: 'center' },

  header:      { paddingHorizontal: SPACING.md, paddingBottom: SPACING.md },
  headerTitle: { color: '#fff', fontSize: 22, fontWeight: '800' },
  headerSub:   { color: 'rgba(255,255,255,0.7)', fontSize: 12, marginTop: 2 },

  // Each button fills its own half of the row (alignSelf 'stretch'), so two buttons can never overlap; a long
  // label shrinks and ends in "…" instead of pushing into its neighbour (flex: 1 on the text).
  filterBtn:    { flexDirection: 'row', alignItems: 'center', gap: 6, alignSelf: 'stretch', backgroundColor: '#fff', borderRadius: 12, paddingHorizontal: 10, paddingVertical: 8, borderWidth: 1.5, borderColor: COLORS.border },
  filterBtnTxt: { flex: 1, fontSize: 12.5, fontWeight: '700', color: COLORS.text },
  // Covers the whole rest of the screen below the button, invisible,
  // just to catch a tap anywhere outside the dropdown and close it.
  dropdownCatcher: { position: 'absolute', top: -1000, left: -1000, right: -1000, bottom: -1000, zIndex: 1 },
  dropdownPanel: { position: 'absolute', top: '100%', left: 0, marginTop: 4, minWidth: 180, backgroundColor: '#fff', borderRadius: 14, paddingVertical: 6, zIndex: 2, ...SHADOW },
  dropdownOption: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 14, paddingVertical: 10 },
  dropdownOptionActive: { backgroundColor: COLORS.primary + '12' },
  dropdownOptionTxt: { fontSize: 14, fontWeight: '600', color: COLORS.text },
  dropdownOptionTxtActive: { color: COLORS.primary, fontWeight: '800' },

  list: { paddingHorizontal: 10, paddingBottom: 40, gap: 10 },

  card:      { backgroundColor: '#fff', borderRadius: 16, padding: 14, ...SHADOW },
  cardTop:   { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 8 },
  statusPill:{ flexDirection: 'row', alignItems: 'center', gap: 5, borderRadius: 99, paddingHorizontal: 9, paddingVertical: 4 },
  statusDot: { width: 5, height: 5, borderRadius: 3 },
  statusPillTxt: { fontSize: 11, fontWeight: '700' },
  priceTag:  { fontSize: 14, fontWeight: '800', color: COLORS.primary },

  serviceNames: { fontSize: 15, fontWeight: '700', color: COLORS.text, marginBottom: 8 },
  metaRow:      { flexDirection: 'row', alignItems: 'center', gap: 6, marginTop: 3 },
  metaTxt:      { fontSize: 12, color: COLORS.textMuted, fontWeight: '500' },

  empty:      { alignItems: 'center', paddingTop: 70, paddingHorizontal: 24, gap: 8 },
  emptyTitle: { fontSize: 18, fontWeight: '700', color: COLORS.text, marginTop: 8 },
  emptySub:   { fontSize: 13, color: COLORS.textMuted, textAlign: 'center', lineHeight: 20 },
  clearBtn:    { marginTop: 10, paddingHorizontal: 20, paddingVertical: 10, borderRadius: 99, borderWidth: 1.5, borderColor: COLORS.primary },
  clearBtnTxt: { fontSize: 13, fontWeight: '700', color: COLORS.primary },
});

const d = StyleSheet.create({
  backdrop: { position: 'absolute', inset: 0, backgroundColor: 'rgba(0,0,0,0.45)' } as any,
  sheet:    { position: 'absolute', bottom: 0, left: 0, right: 0, backgroundColor: '#fefcf8', borderTopLeftRadius: 24, borderTopRightRadius: 24, maxHeight: SH * 0.82, ...SHADOW },
  closeBtn: { position: 'absolute', top: 12, right: 14, width: 32, height: 32, borderRadius: 16, backgroundColor: COLORS.background, justifyContent: 'center', alignItems: 'center', zIndex: 10 },
  handle:   { width: 36, height: 4, borderRadius: 2, backgroundColor: COLORS.border, alignSelf: 'center', marginTop: 12, marginBottom: 4 },

  body: { padding: SPACING.md },

  statusBadge:    { flexDirection: 'row', alignSelf: 'flex-start', alignItems: 'center', gap: 6, borderRadius: 99, paddingHorizontal: 12, paddingVertical: 6, marginBottom: 12 },
  statusDot:      { width: 6, height: 6, borderRadius: 3 },
  statusBadgeTxt: { fontSize: 12, fontWeight: '700' },
  myStatusNote: { fontSize: 11.5, color: COLORS.textMuted, marginTop: 6, fontStyle: 'italic' },

  timerBanner: { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: '#fffbeb', borderWidth: 1, borderColor: '#fde68a', borderRadius: 12, paddingHorizontal: 12, paddingVertical: 10, marginBottom: 12 },
  timerBannerUrgent: { backgroundColor: '#fef2f2', borderColor: '#fecaca' },
  timerBannerTxt: { fontSize: 12.5, fontWeight: '700', flex: 1 },

  serviceNames: { fontSize: 20, fontWeight: '800', color: COLORS.text, lineHeight: 26 },

  contactRow: { flexDirection: 'row', gap: 10, marginTop: 14 },
  contactBtn: { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, backgroundColor: COLORS.primary, borderRadius: 14, paddingVertical: 12 },
  contactBtnTxt: { color: '#fff', fontWeight: '700', fontSize: 13 },

  divider:      { height: 1, backgroundColor: COLORS.border, marginVertical: 16 },
  sectionTitle: { fontSize: 15, fontWeight: '800', color: COLORS.text, marginBottom: 10 },
  viewRouteBtn: { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: COLORS.primary + '10', borderRadius: 12, paddingHorizontal: 14, paddingVertical: 12, marginBottom: 14 },
  viewRouteBtnTxt: { flex: 1, fontSize: 13, fontWeight: '700', color: COLORS.primary },
  servicesSection: { marginBottom: 14 },
  servicesGrid: { gap: 10, marginTop: 8 },
  servicesSectionHeader: { marginBottom: 4 },
  servicesSectionHint: { fontSize: 11, color: COLORS.textMuted, marginTop: 2, fontStyle: 'italic' },
  serviceStatusCard: { backgroundColor: '#fff', borderRadius: 12, padding: 12, borderWidth: 1, borderColor: COLORS.border, borderLeftWidth: 4 },
  serviceStatusHeader: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
  serviceStatusName: { flex: 1, fontSize: 13.5, fontWeight: '700', color: COLORS.text },
  serviceStatusBadge: { paddingHorizontal: 9, paddingVertical: 4, borderRadius: 999 },
  serviceStatusBadgeTxt: { fontSize: 11, fontWeight: '700' },
  serviceRejectionReason: { fontSize: 12, color: '#dc2626', marginTop: 6, lineHeight: 17 },
  viewReasonLink: { fontSize: 12, fontWeight: '700', color: '#dc2626' },
  serviceRatingWaitBlock: { marginTop: 8, paddingTop: 8, borderTopWidth: 1, borderTopColor: COLORS.border },
  serviceRatingVal:       { fontSize: 12.5, fontWeight: '700', color: COLORS.text, marginLeft: 4 },
  serviceRatingComment:   { fontSize: 12.5, color: COLORS.textMuted, fontStyle: 'italic', lineHeight: 18, marginTop: 4 },
  serviceWaitingTxt:      { fontSize: 12.5, color: COLORS.textMuted, fontStyle: 'italic' },
  svcDetailsBlock: { marginTop: 8, paddingTop: 8, borderTopWidth: 1, borderTopColor: COLORS.border, gap: 4 },
  svcDetailRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  svcDetailLabel: { fontSize: 11.5, color: COLORS.textMuted },
  svcDetailValue: { fontSize: 12, fontWeight: '600', color: COLORS.text },
  serviceBtnRow: { flexDirection: 'row', gap: 8, marginTop: 10 },
  serviceBtn: { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 5, paddingVertical: 9, borderRadius: 10, borderWidth: 1.5 },
  serviceRejectBtn: { borderColor: '#dc262650', backgroundColor: '#dc262608' },
  serviceApproveBtn: { borderColor: '#16a34a80', backgroundColor: '#16a34a10' },
  serviceBtnTxt: { fontSize: 12.5, fontWeight: '700' },
  detailsGrid:  { gap: 14 },
  totalCard: { backgroundColor: COLORS.primary + '08', borderRadius: 14, padding: 14, marginBottom: 16, gap: 6 },
  totalRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  totalRowLabel: { flex: 1, fontSize: 12.5, color: COLORS.textMuted, marginRight: 8 },
  totalRowValue: { fontSize: 12.5, fontWeight: '600', color: COLORS.text },
  totalDivider: { height: 1, backgroundColor: COLORS.primary + '20', marginVertical: 4 },
  totalCardLabel: { fontSize: 14, fontWeight: '800', color: COLORS.text },
  totalCardValue: { fontSize: 17, fontWeight: '800', color: COLORS.primary },
  detailRow:    { flexDirection: 'row', alignItems: 'flex-start', gap: 12 },
  detailIcon:   { width: 36, height: 36, borderRadius: 10, backgroundColor: COLORS.primary + '10', justifyContent: 'center', alignItems: 'center', flexShrink: 0 },
  detailLabel:  { fontSize: 10, color: COLORS.textMuted, fontWeight: '600', textTransform: 'uppercase', letterSpacing: 0.4 },
  detailValue:  { fontSize: 13, color: COLORS.text, fontWeight: '600', marginTop: 1 },

  actionBar: { position: 'absolute', bottom: 0, left: 0, right: 0, backgroundColor: '#fefcf8', borderTopWidth: 1, borderTopColor: COLORS.border, paddingHorizontal: SPACING.md, paddingTop: 12, flexDirection: 'row', gap: 8, ...SHADOW },
  actionBtn: { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 13, borderRadius: 14 },
  actionBtnOutline: { borderWidth: 1.5 },
  actionBtnTxt: { fontWeight: '700', fontSize: 13 },
  actionBtnTxtWhite: { fontWeight: '700', fontSize: 13, color: '#fff' },
});

const rm = StyleSheet.create({
  overlay: { flex: 1, justifyContent: 'flex-end' },
  backdrop: { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(0,0,0,0.45)' },
  sheet: { backgroundColor: '#fff', borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: 20, paddingBottom: 32 },
  handle: { width: 36, height: 4, borderRadius: 2, backgroundColor: COLORS.border, alignSelf: 'center', marginBottom: 16 },
  title: { fontSize: 17, fontWeight: '800', color: COLORS.text, marginBottom: 6 },
  subtitle: { fontSize: 13, color: COLORS.textMuted, lineHeight: 19, marginBottom: 14 },
  input: { borderWidth: 1.5, borderColor: COLORS.border, borderRadius: 12, padding: 12, fontSize: 14, color: COLORS.text, minHeight: 100, backgroundColor: COLORS.background },
  btnRow: { flexDirection: 'row', gap: 10, marginTop: 16 },
  cancelBtn: { flex: 1, paddingVertical: 13, borderRadius: 12, borderWidth: 1.5, borderColor: COLORS.border, alignItems: 'center' },
  cancelBtnTxt: { fontSize: 14, fontWeight: '700', color: COLORS.textMuted },
  rejectBtn: { flex: 1, paddingVertical: 13, borderRadius: 12, backgroundColor: '#dc2626', alignItems: 'center' },
  rejectBtnTxt: { fontSize: 14, fontWeight: '700', color: '#fff' },
});