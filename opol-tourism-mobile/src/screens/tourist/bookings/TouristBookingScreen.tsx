import React, { useEffect, useState, useCallback, useRef } from 'react';
import {
  View, Text, FlatList, TouchableOpacity, StyleSheet,
  ActivityIndicator, RefreshControl, Animated,
  Dimensions, ScrollView, Platform,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router, useFocusEffect } from 'expo-router';
import { bookingApi } from '../../../services/api';

const { height: SH } = Dimensions.get('window');

const T = {
  coral:     '#e85d4f',
  coralDark: '#c73e2f',
  ink:       '#2d1f1c',
  ink2:      '#5c4038',
  ink3:      '#9b7b6e',
  warmWhite: '#fefcf8',
  sand:      '#fff0ee',
  border:    '#fce4e1',
  success:   '#0e9f6e',
  successBg: '#d1fae5',
  white:     '#ffffff',
  bg:        '#fff8f7',
  amber:     '#f59e0b',
  amberBg:   '#fef3c7',
  red:       '#ef4444',
  redBg:     '#fee2e2',
  purple:    '#7c3aed',
  purpleBg:  '#ede9fe',
  blue:      '#3b82f6',
  blueBg:    '#dbeafe',
};

const STATUS_CONFIG = {
  pending:        { color: T.amber,   bg: T.amberBg,   label: 'Pending',      icon: 'time-outline' },
  // FIX: previously used T.coral (#e85d4f) — nearly indistinguishable
  // from rejected's red (#ef4444), both being red-ish hues. A positive
  // status looking almost identical to a negative one was genuinely
  // confusing. Green matches what "approved" conventionally means.
  approved:       { color: T.success, bg: T.successBg, label: 'Approved',     icon: 'checkmark-circle-outline' },
  // A custom tour after its GUIDE accepts (services' providers and
  // payment still to come) — previously fell through to 'pending'.
  accepted:       { color: T.success, bg: T.successBg, label: 'Accepted',     icon: 'checkmark-circle-outline' },
  rejected:       { color: T.red,     bg: T.redBg,     label: 'Rejected',     icon: 'close-circle-outline' },
  completed:      { color: T.purple,  bg: T.purpleBg,  label: 'Completed',    icon: 'ribbon-outline' },
  paid:           { color: T.blue,    bg: T.blueBg,    label: 'Paid',         icon: 'card-outline' },
  // FIX: previously missing entirely — service_only bookings use this
  // exact status (not 'paid'), so without an entry here every
  // partially-paid booking silently fell back to STATUS_CONFIG.pending
  // via the ?? fallback below, mislabeling an already-paid booking as
  // still awaiting a decision.
  partially_paid: { color: T.blue,    bg: T.blueBg,    label: 'Paid (20%)',   icon: 'card-outline' },
  // 'cancelled' is a real, distinct status (confirmed from
  // ServiceOnlyBookingController::cancel()) — separate from 'rejected'
  // since that's a provider's own decision, while this is the booking
  // simply being given up on (by the tourist, or automatically after
  // 12h with no provider response). Neutral gray, not red, since
  // nobody actively declined anything.
  cancelled:      { color: T.ink3,    bg: '#f3f4f6',   label: 'Cancelled',    icon: 'ban-outline' },
};

function getDisplayStatus(item: any) {
  if (item.status === 'rejected' && item.booking_type === 'package') {
    return { color: T.amber, bg: T.amberBg, label: 'Reassigning Guide', icon: 'sync-outline' };
  }
  // service_only's stored status is 'paid' too now (the 20% downpayment
  // IS its complete online-payment obligation, from the system's own
  // tracking perspective) — but the tourist still needs the "(20%)"
  // distinction, since 80% remains due in cash. Without this branch,
  // it would match the generic 'paid' entry and silently drop that
  // important context from what the tourist actually reads.
  if (item.status === 'paid' && item.booking_type === 'service_only') {
    return STATUS_CONFIG.partially_paid;
  }
  return STATUS_CONFIG[item.status as keyof typeof STATUS_CONFIG] ?? STATUS_CONFIG.pending;
}

function isReassigning(item: any) {
  return item.status === 'rejected' && item.booking_type === 'package';
}
function isPlainRejected(item: any) {
  return item.status === 'rejected' && item.booking_type !== 'package';
}
function isCancelled(item: any) {
  return item.status === 'cancelled';
}

// FIX: never recognized a rated service_only booking at all.
// TouristBookingApiController::formatBooking() puts package/custom's
// rating under `rating` (from the TourGuideRating hasOne relationship)
// but service_only ratings live entirely separately, under
// `already_rated` (a boolean, backed by the ServiceRating model,
// checked via ServiceRating::where('booking_id', ...)->exists()).
// Since none of the previously-checked fields (rating/guide_rating/
// is_rated/rated_at) are ever populated for service_only, isRated()
// always returned false for that booking type — meaning the "New"
// filter's own already-correct exclusion below
// (isRecentlyUpdated: `if completed && isRated(item) return false`)
// never actually fired for a rated service-only booking, so it kept
// showing up under New indefinitely instead of dropping off once rated.
function isRated(item: any): boolean {
  // A completed booking that has been rated is done with — it drops out of New.
  // For a CUSTOM tour the rating that counts is the GUIDE's (`rating`), the same
  // as a package. Rating its services is an optional extra, still offered from
  // the booking's own screen ("Rate Your Services"), but it doesn't keep a tour
  // in New once the guide has been rated (it briefly did, which left rated tours
  // sitting in New).
  return Boolean(
    item.rating ??
    item.guide_rating ??
    item.is_rated ??
    item.rated_at ??
    item.already_rated
  );
}

const TYPE_CONFIG = {
  package:      { label: 'Package',      icon: 'map-outline',       color: T.coral     },
  custom:       { label: 'Custom',       icon: 'create-outline',    color: T.coralDark },
  service_only: { label: 'Service Only', icon: 'construct-outline', color: T.amber     },
};

const TYPE_ROUTES: Record<string, string> = {
  package:      '/(tourist)/bookings/PackageBookingScreen',
  custom:       '/(tourist)/bookings/CustomBookingScreen',
  service_only: '/(tourist)/bookings/ServiceBookingScreen',
};

// Custom tour: the SOONEST deadline among the parts still waiting for an answer —
// the guide's and each pending service's (each auto-REJECTED after 12 hours).
function earliestRespondBy(item: any): string | null {
  if (item.booking_type !== 'custom' || !['pending', 'accepted'].includes(item.status)) return null;
  const times = [item.guide_respond_by, ...(item.services ?? []).map((x: any) => x?.respond_by)]
    .filter(Boolean)
    .map((t: string) => new Date(t).getTime());
  return times.length ? new Date(Math.min(...times)).toISOString() : null;
}

// When a booking last had activity: the later of when it was created and when it
// last changed. "New" lists the most recent first.
const lastActivityMs = (b: any) =>
  Math.max(b.created_at ? new Date(b.created_at).getTime() : 0, b.updated_at ? new Date(b.updated_at).getTime() : 0);

const NEW_WINDOW_MS = 24 * 60 * 60 * 1000;
function isRecentlyUpdated(item: any): boolean {
  if (item.status === 'completed' && isRated(item)) return false;

  const created = item.created_at ? new Date(item.created_at).getTime() : 0;
  const updated = item.updated_at ? new Date(item.updated_at).getTime() : 0;
  const mostRecent = Math.max(created, updated);
  if (!mostRecent) return false;
  return Date.now() - mostRecent < NEW_WINDOW_MS;
}

// ── "New" — what THIS tourist has to do next ────────────────────────────────
// Same name and same logic as the guide's and the provider's "New" filter
// (each one lists what THAT user must do). For a tourist that is:
//   • pay       — an approved booking, or a custom tour the guide accepted and every
//                 provider approved (the "Proceed to Payment" button)
//   • resubmit  — a rejected booking (a rejected PACKAGE is handed to a new guide
//                 automatically: no action needed)
//   • rate it   — a completed booking that hasn't been rated yet
function needsAction(item: any): boolean {
  const s = item.status === 'partially_paid' ? 'paid' : item.status;   // old name of 'paid'
  if (s === 'approved') return true;
  if (s === 'accepted' && item.booking_type === 'custom'
      && (item.service_statuses ?? []).every((ss: any) => ss.status === 'approved')) return true;
  if (s === 'rejected' && item.booking_type !== 'package') return true;
  if (s === 'completed' && !isRated(item)) return true;
  return false;
}

// ── Auto-cancel countdown ────────────────────────────────────
// Only meaningful for a service_only booking still in 'pending'
// (awaiting provider approval, no payment made yet). Mirrors the same
// 12h deadline the backend's bookings:auto-cancel-pending command
// enforces, and the same tick-once-a-minute pattern used on every
// other surface this timer appears on (admin/barangay web, provider
// mobile, tourist detail screen).
function useCountdown(createdAt: string | null | undefined) {
  const [now, setNow] = useState(() => Date.now());

  useEffect(() => {
    if (!createdAt) return;
    const interval = setInterval(() => setNow(Date.now()), 60000);
    return () => clearInterval(interval);
  }, [createdAt]);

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

// ── Booking Type Sheet ──
function BookingTypeSheet({ visible, onClose, onSelectType }: {
  visible: boolean; onClose: () => void; onSelectType: () => void;
}) {
  const slideAnim = useRef(new Animated.Value(400)).current;
  const fadeAnim  = useRef(new Animated.Value(0)).current;

  useEffect(() => {
    if (visible) {
      Animated.parallel([
        Animated.timing(fadeAnim,  { toValue: 1, duration: 200, useNativeDriver: true }),
        Animated.spring(slideAnim, { toValue: 0, tension: 70, friction: 12, useNativeDriver: true }),
      ]).start();
    } else {
      Animated.parallel([
        Animated.timing(fadeAnim,  { toValue: 0, duration: 160, useNativeDriver: true }),
        Animated.timing(slideAnim, { toValue: 400, duration: 180, useNativeDriver: true }),
      ]).start();
    }
  }, [visible]);

  if (!visible) return null;

  const types = [
    {
      key:   'package',
      icon:  'map-outline' as const,
      title: 'Package Booking',
      desc:  'Choose from ready-made tour packages with spots & inclusions.',
      color: T.coral,
      bg:    '#fee2d5',
      route: TYPE_ROUTES.package,
    },
    {
      key:   'custom',
      icon:  'create-outline' as const,
      title: 'Custom Booking',
      desc:  'Build your own tour — pick 1 to 3 spots, a guide & add-on services.',
      color: T.coralDark,
      bg:    '#fce4e1',
      route: TYPE_ROUTES.custom,
    },
    {
      key:   'service_only',
      icon:  'construct-outline' as const,
      title: 'Services Only',
      desc:  'Book a single local service from our providers.',
      color: T.amber,
      bg:    T.amberBg,
      route: TYPE_ROUTES.service_only,
    },
  ];

  return (
    <Animated.View style={[StyleSheet.absoluteFillObject, { opacity: fadeAnim, zIndex: 999 }]}>
      <TouchableOpacity
        style={[StyleSheet.absoluteFillObject, { backgroundColor: 'rgba(0,0,0,0.45)' }]}
        activeOpacity={1}
        onPress={onClose}
      />
      <Animated.View style={[sh.sheet, { transform: [{ translateY: slideAnim }] }]}>
        <View style={sh.handle} />
        <Text style={sh.sheetTitle}>What would you like to book?</Text>
        <Text style={sh.sheetSub}>Choose a booking type to get started</Text>

        <View style={sh.typeList}>
          {types.map(t => (
            <TouchableOpacity
              key={t.key}
              style={sh.typeCard}
              onPress={() => { onSelectType(); router.push(t.route as any); }}
              activeOpacity={0.8}
            >
              <View style={[sh.typeIconBox, { backgroundColor: t.bg }]}>
                <Ionicons name={t.icon} size={26} color={t.color} />
              </View>
              <View style={sh.typeInfo}>
                <Text style={[sh.typeTitle, { color: t.color }]}>{t.title}</Text>
                <Text style={sh.typeDesc}>{t.desc}</Text>
              </View>
              <Ionicons name="chevron-forward" size={18} color={T.ink3} />
            </TouchableOpacity>
          ))}
        </View>

        <TouchableOpacity style={sh.cancelBtn} onPress={onClose}>
          <Text style={sh.cancelTxt}>Cancel</Text>
        </TouchableOpacity>
      </Animated.View>
    </Animated.View>
  );
}

// ── Booking Card ──
function BookingCard({ item, onPress }: { item: any; onPress: (item: any) => void }) {
  const st = getDisplayStatus(item);
  const tp = TYPE_CONFIG[item.booking_type as keyof typeof TYPE_CONFIG] || TYPE_CONFIG.custom;
  const isNew = needsAction(item);   // the NEW badge marks exactly the bookings listed under "New"
  const isReassigningPackage = isReassigning(item);
  // service_only: 12h from creation (auto-CANCELLED). Custom tour: the soonest
  // deadline among its waiting parts (auto-REJECTED).
  const nextRespondBy = earliestRespondBy(item);
  const countdown = useCountdown(
    item.booking_type === 'service_only' && item.status === 'pending'
      ? item.created_at
      : nextRespondBy
        ? new Date(new Date(nextRespondBy).getTime() - 12 * 60 * 60 * 1000).toISOString()
        : null
  );

  return (
    <TouchableOpacity
      style={[c.card, { borderLeftColor: st.color, backgroundColor: st.bg }, isNew && c.cardNew]}
      onPress={() => onPress(item)}
      activeOpacity={0.9}
    >
      <View style={c.cardTop}>
        <View style={c.cardTopLeft}>
          <View style={[c.typePill, { backgroundColor: tp.color + '18' }]}>
            <Ionicons name={tp.icon as any} size={11} color={tp.color} />
            <Text style={[c.typePillTxt, { color: tp.color }]}>{tp.label}</Text>
          </View>
          {isNew && (
            <View style={c.newPill}>
              <View style={c.newPillDot} />
              <Text style={c.newPillTxt}>NEW</Text>
            </View>
          )}
        </View>
        <View style={[c.statusPill, { backgroundColor: st.bg }]}>
          <Ionicons name={st.icon as any} size={11} color={st.color} />
          <Text style={[c.statusTxt, { color: st.color }]}>{st.label}</Text>
        </View>
      </View>

      {countdown && (
        <View style={[c.timerRow, countdown.urgent && c.timerRowUrgent]}>
          <Ionicons name="hourglass-outline" size={11} color={countdown.urgent ? T.red : '#b45309'} />
          <Text style={[c.timerTxt, { color: countdown.urgent ? T.red : '#b45309' }]}>
            {item.booking_type === 'custom' ? 'Auto-rejects' : 'Auto-cancels'} in {countdown.label}
          </Text>
        </View>
      )}

      <Text style={c.cardLabel} numberOfLines={1}>{item.label}</Text>

      <View style={c.cardMetaCol}>
        <View style={c.cardMetaRow}>
          <Ionicons name="calendar-outline" size={12} color={T.ink3} />
          <Text style={c.cardMetaTxt} numberOfLines={1}>
            {item.booking_date
              ? (() => {
                  const startLabel = new Date(item.booking_date).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' });
                  // A multi-day custom booking has its own end_date —
                  // same fix already applied to the guide's own list
                  // card and detail screen, previously missing here.
                  if (item.end_date && item.end_date !== item.booking_date) {
                    const endLabel = new Date(item.end_date).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' });
                    return `${startLabel} – ${endLabel}`;
                  }
                  return startLabel;
                })()
              : '—'}
          </Text>
        </View>
        <View style={c.cardMeta}>
          <View style={c.cardMetaLeft}>
            <Ionicons name="pricetag-outline" size={12} color={T.ink3} />
            <Text style={c.cardMetaTxt} numberOfLines={1}>Ref: {item.id}</Text>
          </View>
          <Text style={[c.cardTotal, { color: tp.color }]}>
            ₱{Number(item.total_price).toLocaleString()}
          </Text>
        </View>
      </View>

      {/* The rejection REASON is deliberately not shown on the list card — it's on
          the booking's own screen. A package being reassigned still gets its one-line
          status here, because that is a status ("no action needed"), not a reason. */}
      {item.status === 'rejected' && isReassigningPackage && (
        <View style={[c.rejectionBox, c.reassignBox]}>
          <Ionicons name="sync-outline" size={13} color={T.amber} />
          <Text style={[c.rejectionTxt, { color: '#92610a' }]} numberOfLines={3}>
            We're finding you a new guide — no action needed.
          </Text>
        </View>
      )}

      <View style={c.actionRow}>
        {item.status === 'rejected' && !isReassigningPackage && (
          <TouchableOpacity
            style={[c.actionBtn, { backgroundColor: T.amberBg, borderColor: T.amber }]}
            onPress={() => {
              // FIX: previously always used the old, generic
              // ?resubmit={id} pattern for every booking type — but
              // service_only now has a real per-service resubmit flow
              // (see BookingDetailScreen.tsx's handleResubmitService).
              // With exactly one rejected service, there's no
              // ambiguity at all — go straight there, same as tapping
              // that service's own Resubmit button inside details.
              // Only falls back to opening the detail screen when a
              // combined booking has MORE than one rejected service,
              // since picking which one needs that full context.
              // Package/custom have no such per-service concept at
              // all, so they keep the original whole-booking behavior.
              if (item.booking_type === 'service_only') {
                const rejectedServices = (item.service_statuses ?? []).filter((ss: any) => ss.status === 'rejected');
                if (rejectedServices.length === 1) {
                  router.push({
                    pathname: '/(tourist)/bookings/ServiceBookingScreen',
                    params: { resubmitBookingId: item.id, resubmitServiceId: rejectedServices[0].service_id },
                  } as any);
                } else {
                  router.push({ pathname: '/(tourist)/bookings/BookingDetailScreen', params: { id: item.id } } as any);
                }
              } else {
                router.push(`${TYPE_ROUTES[item.booking_type]}?resubmit=${item.id}` as any);
              }
            }}
            activeOpacity={0.8}
          >
            <Ionicons name="refresh-outline" size={14} color={T.amber} />
            <Text style={[c.actionTxt, { color: '#b45309' }]}>Resubmit</Text>
          </TouchableOpacity>
        )}
        {(item.status === 'approved'
          // Custom: only once the guide accepted AND every service's provider approved
          || (item.booking_type === 'custom' && item.status === 'accepted'
              && (item.service_statuses ?? []).every((ss: any) => ss.status === 'approved'))) && (
          <TouchableOpacity
            style={[c.actionBtn, { backgroundColor: T.coral, borderColor: T.coral, flex: 1 }]}
            onPress={() => onPress(item)}
            activeOpacity={0.8}
          >
            <Ionicons name="card-outline" size={14} color={T.white} />
            <Text style={[c.actionTxt, { color: T.white }]}>Proceed to Payment</Text>
          </TouchableOpacity>
        )}
        <TouchableOpacity
          style={[c.actionBtn, { backgroundColor: T.sand, borderColor: T.border }]}
          onPress={() => onPress(item)}
          activeOpacity={0.8}
        >
          <Ionicons name="eye-outline" size={14} color={T.ink3} />
          <Text style={[c.actionTxt, { color: T.ink3 }]}>View</Text>
        </TouchableOpacity>
      </View>
    </TouchableOpacity>
  );
}

function FilterChip({ label, count, active, onPress, color, icon }: {
  label: string;
  count?: number;
  active: boolean;
  onPress: () => void;
  color: string;
  icon?: string;
}) {
  return (
    <TouchableOpacity
      style={[f.chip, active && { backgroundColor: color || T.coral, borderColor: color || T.coral }]}
      onPress={onPress}
      activeOpacity={0.8}
    >
      <View style={f.chipInner}>
        {icon && (
          <Ionicons name={icon as any} size={12} color={active ? T.white : T.ink3} style={{ marginRight: 2 }} />
        )}
        <Text style={[f.chipTxt, active && { color: T.white }]}>{label}</Text>
        {count !== undefined && count > 0 && (
          <View style={[f.countBadge, active && f.countBadgeActive]}>
            <Text style={[f.countTxt, active && f.countTxtActive]}>{count}</Text>
          </View>
        )}
      </View>
    </TouchableOpacity>
  );
}

// ── Main Screen ──
export default function TouristBookingScreen() {
  const insets = useSafeAreaInsets();

  const [bookings,     setBookings]     = useState<any[]>([]);
  const [loading,      setLoading]      = useState(false);
  const [refreshing,   setRefreshing]   = useState(false);
  const [sheetVisible, setSheetVisible] = useState(false);
  const [typeFilter,   setTypeFilter]   = useState('all');
  const [statusFilter, setStatusFilter] = useState('needs_action');   // opens on "New"

  // Tracks specifically "the tourist just tapped a booking type and
  // navigated away" — checked on focus to decide whether Back should
  // reopen the type sheet. Deliberately NOT the same as "sheet is
  // open" state, and reset immediately after use: other ways of
  // landing on this screen (completing a booking, a fresh app launch)
  // must never trigger this, or the sheet would confusingly pop up
  // at moments unrelated to picking a type.
  const cameFromTypeSelection = useRef(false);

  const navigatingRef = useRef(false);
  const openDetail = useCallback((item: any) => {
    if (navigatingRef.current) return;
    navigatingRef.current = true;
    router.push(`/(tourist)/bookings/BookingDetailScreen?id=${item.id}` as any);
    setTimeout(() => { navigatingRef.current = false; }, 800);
  }, []);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await bookingApi.mine();
      setBookings(res.data?.data ?? []);
    } catch (e) {
      console.warn('BookingScreen load error', e);
      setBookings([]);
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useFocusEffect(
    useCallback(() => {
      load();
      if (cameFromTypeSelection.current) {
        cameFromTypeSelection.current = false;
        setSheetVisible(true);
      }
    }, [load])
  );

  // ONE definition of "does this booking belong under this pill", used by the
  // list AND by every pill's count, so a count can never disagree with what
  // tapping it shows.
  const matchesType = (b: any, key: string) => key === 'all' || b.booking_type === key;
  const matchesStatus = (b: any, key: string) =>
    key === 'all'         ? true :
    key === 'needs_action' ? needsAction(b) :
    key === 'reassigning' ? isReassigning(b) :
    key === 'rejected'    ? isPlainRejected(b) :
    // A guide-accepted custom tour ('accepted') is an approved one
    key === 'approved'    ? (b.status === 'approved' || b.status === 'accepted') :
    b.status === key;

  const filtered = bookings
    .filter(b => matchesType(b, typeFilter) && matchesStatus(b, statusFilter))
    // "New" lists the most recently active booking first (the same on every screen).
    .sort((a, b) => statusFilter === 'needs_action' ? lastActivityMs(b) - lastActivityMs(a) : 0);

  // Development aid: prints what "New" is putting on top. If updated=MISSING
  // appears, the phone is running an older screen or API than the latest one.
  const newTopKey = filtered.slice(0, 3).map(b => b.id).join(',');
  useEffect(() => {
    if (__DEV__ && statusFilter === 'needs_action') {
      console.log('[tourist New] top 3:', filtered.slice(0, 3).map(b =>
        `${String(b.id).slice(0, 8)} ${b.status} created=${b.created_at ?? '-'} updated=${b.updated_at ?? 'MISSING'}`));
    }
  }, [newTopKey, statusFilter]);

  // The pills follow each other: the STATUS pills count within the selected
  // booking type, and the TYPE pills count within the selected status (the
  // admin page works the same way). They used to count every booking, so
  // switching the booking type never changed the status counts.
  const inType      = bookings.filter(b => matchesType(b, typeFilter));
  const inStatus    = bookings.filter(b => matchesStatus(b, statusFilter));
  const statusCount = (key: string) => inType.filter(b => matchesStatus(b, key)).length;
  const typeCount   = (key: string) => inStatus.filter(b => matchesType(b, key)).length;

  const pendingCount  = bookings.filter(b => b.status === 'pending').length;
  const approvedCount = bookings.filter(b => b.status === 'approved' || b.status === 'accepted').length;
  const totalCount    = bookings.length;

  const packageCount     = bookings.filter(b => b.booking_type === 'package').length;
  const customCount      = bookings.filter(b => b.booking_type === 'custom').length;
  const serviceCount     = bookings.filter(b => b.booking_type === 'service_only').length;
  const reassigningCount = bookings.filter(b => isReassigning(b)).length;
  const rejectedCount    = bookings.filter(b => isPlainRejected(b)).length;
  const cancelledCount   = bookings.filter(b => isCancelled(b)).length;
  const completedCount   = bookings.filter(b => b.status === 'completed').length;
  const paidCount        = bookings.filter(b => b.status === 'paid').length;

  const TYPE_FILTERS = [
    { key: 'all',          label: 'All Types', count: typeCount('all'),          color: T.ink,       icon: 'grid-outline'       },
    { key: 'package',      label: 'Package',   count: typeCount('package'),      color: T.coral,     icon: 'map-outline'        },
    { key: 'custom',       label: 'Custom',    count: typeCount('custom'),       color: T.coralDark, icon: 'create-outline'     },
    { key: 'service_only', label: 'Service',   count: typeCount('service_only'), color: T.amber,     icon: 'construct-outline'  },
  ];

  const STATUS_FILTERS = [
    { key: 'needs_action', label: 'New',          count: statusCount('needs_action'), color: T.amber, icon: 'flash-outline'      },
    { key: 'all',         label: 'All Status',  count: statusCount('all'),         color: T.ink,    icon: 'list-outline'        },
    { key: 'pending',     label: 'Pending',     count: statusCount('pending'),     color: T.amber,  icon: 'time-outline'        },
    { key: 'approved',    label: 'Approved',    count: statusCount('approved'),    color: T.coral,  icon: 'checkmark-circle-outline' },
    { key: 'reassigning', label: 'Reassigning', count: statusCount('reassigning'), color: T.amber,  icon: 'sync-outline'        },
    { key: 'rejected',    label: 'Rejected',    count: statusCount('rejected'),    color: T.red,    icon: 'close-circle-outline'},
    { key: 'cancelled',   label: 'Cancelled',   count: statusCount('cancelled'),   color: T.ink3,   icon: 'ban-outline'         },
    { key: 'completed',   label: 'Completed',   count: statusCount('completed'),   color: T.purple, icon: 'ribbon-outline'      },
    { key: 'paid',        label: 'Paid',        count: statusCount('paid'),        color: T.blue,   icon: 'card-outline'        },
  ];

  return (
    <View style={s.root}>
      <LinearGradient colors={['#7a1a1a', '#c73e2f']} style={[s.header, { paddingTop: insets.top + 12 }]}>
        <View style={s.headerRow}>
          <View>
            <Text style={s.headerTitle}>
              <Text style={{ fontWeight: '800', color: T.white }}>My </Text>
              <Text style={{ fontStyle: 'italic', color: 'rgba(255,255,255,0.75)' }}>Bookings.</Text>
            </Text>
            <Text style={s.headerSub}>Opol Tourism</Text>
          </View>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
            <TouchableOpacity
              style={s.guidesBtn}
              onPress={() => router.push('/(tourist)/bookings/GuideListScreen' as any)}
              activeOpacity={0.85}
            >
              <Ionicons name="people-outline" size={18} color={T.white} />
            </TouchableOpacity>
            <TouchableOpacity style={s.bookNowBtn} onPress={() => setSheetVisible(true)} activeOpacity={0.85}>
              <LinearGradient colors={['rgba(255,255,255,0.25)', 'rgba(255,255,255,0.1)']} style={s.bookNowGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                <Ionicons name="add" size={16} color={T.white} />
                <Text style={s.bookNowTxt}>Book Now</Text>
              </LinearGradient>
            </TouchableOpacity>
          </View>
        </View>

        <View style={s.statsRow}>
          <View style={s.statBox}>
            <Text style={s.statNum}>{totalCount}</Text>
            <Text style={s.statLbl}>Total</Text>
          </View>
          <View style={s.statDivider} />
          <View style={s.statBox}>
            <Text style={[s.statNum, { color: T.amber }]}>{pendingCount}</Text>
            <Text style={s.statLbl}>Pending</Text>
          </View>
          <View style={s.statDivider} />
          <View style={s.statBox}>
            <Text style={[s.statNum, { color: 'rgba(255,255,255,0.85)' }]}>{approvedCount}</Text>
            <Text style={s.statLbl}>Approved</Text>
          </View>
        </View>
      </LinearGradient>

      <View style={s.filtersWrap}>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={f.row}>
          {TYPE_FILTERS.map(ft => (
            <FilterChip
              key={ft.key}
              label={ft.label}
              count={ft.count}
              active={typeFilter === ft.key}
              onPress={() => setTypeFilter(ft.key)}
              color={ft.color}
              icon={ft.icon}
            />
          ))}
        </ScrollView>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={[f.row, { paddingTop: 0 }]}>
          {STATUS_FILTERS.map(fs => (
            <FilterChip
              key={fs.key}
              label={fs.label}
              count={fs.count}
              active={statusFilter === fs.key}
              onPress={() => setStatusFilter(fs.key)}
              color={fs.color}
              icon={fs.icon}
            />
          ))}
        </ScrollView>
      </View>

      {loading ? (
        <View style={s.center}><ActivityIndicator size="large" color={T.coral} /></View>
      ) : (
        <FlatList
          data={filtered}
          keyExtractor={item => item.id}
          contentContainerStyle={s.listContent}
          showsVerticalScrollIndicator={false}
          refreshControl={
            <RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={T.coral} />
          }
          ListEmptyComponent={
            <View style={s.emptyBox}>
              <View style={s.emptyIconWrap}>
                <Ionicons
                  name={totalCount === 0 ? 'map-outline' : 'calendar-outline'}
                  size={40}
                  color={T.ink3}
                />
              </View>
              <Text style={s.emptyTitle}>
                {totalCount === 0
                  ? 'No bookings yet'
                  : statusFilter === 'needs_action' ? "You're all caught up" : 'No bookings found'}
              </Text>
              <Text style={s.emptySub}>
                {totalCount === 0
                  ? 'Start exploring Opol — book a tour package, a custom trip, or a local service.'
                  : statusFilter === 'needs_action'
                  ? 'Nothing is waiting on you — no payments to make and nothing to resubmit or rate.'
                    : typeFilter !== 'all' || statusFilter !== 'all'
                      ? 'Try changing your filters'
                      : 'Tap Book Now to get started'}
              </Text>

              {(totalCount === 0 || statusFilter === 'needs_action') && (
                <TouchableOpacity
                  style={s.emptyBookNowBtn}
                  onPress={() => setSheetVisible(true)}
                  activeOpacity={0.85}
                >
                  <LinearGradient
                    colors={[T.coral, T.coralDark]}
                    style={s.emptyBookNowGrad}
                    start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
                  >
                    <Ionicons name="add-circle-outline" size={18} color={T.white} />
                    <Text style={s.emptyBookNowTxt}>Book Now</Text>
                  </LinearGradient>
                </TouchableOpacity>
              )}

              {totalCount > 0 && (typeFilter !== 'all' || statusFilter !== 'all') && (
                <TouchableOpacity style={s.clearBtn} onPress={() => { setTypeFilter('all'); setStatusFilter('all'); }}>
                  <Text style={s.clearBtnTxt}>View All Bookings</Text>
                </TouchableOpacity>
              )}
            </View>
          }
          renderItem={({ item }) => <BookingCard item={item} onPress={openDetail} />}
        />
      )}

      <BookingTypeSheet
        visible={sheetVisible}
        onClose={() => setSheetVisible(false)}
        onSelectType={() => {
          cameFromTypeSelection.current = true;
          setSheetVisible(false);
        }}
      />
    </View>
  );
}

const s = StyleSheet.create({
  root:         { flex: 1, backgroundColor: T.bg },
  center:       { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:       { paddingHorizontal: 20, paddingBottom: 18 },
  headerRow:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 16 },
  headerTitle:  { fontSize: 24, lineHeight: 30 },
  headerSub:    { color: 'rgba(255,255,255,0.55)', fontSize: 11, marginTop: 1 },
  bookNowBtn:   { borderRadius: 20, overflow: 'hidden', borderWidth: 1.5, borderColor: 'rgba(255,255,255,0.4)' },
  guidesBtn:    { width: 38, height: 38, borderRadius: 19, backgroundColor: 'rgba(255,255,255,0.15)', borderWidth: 1.5, borderColor: 'rgba(255,255,255,0.4)', justifyContent: 'center', alignItems: 'center' },
  bookNowGrad:  { flexDirection: 'row', alignItems: 'center', gap: 5, paddingHorizontal: 16, paddingVertical: 10 },
  bookNowTxt:   { color: T.white, fontWeight: '800', fontSize: 13 },
  statsRow:     { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.1)', borderRadius: 14, padding: 12, alignItems: 'center' },
  statBox:      { flex: 1, alignItems: 'center' },
  statNum:      { fontSize: 22, fontWeight: '800', color: T.white },
  statLbl:      { fontSize: 10, color: 'rgba(255,255,255,0.6)', marginTop: 1, fontWeight: '600' },
  statDivider:  { width: 1, height: 32, backgroundColor: 'rgba(255,255,255,0.2)' },
  filtersWrap:  { backgroundColor: T.warmWhite, paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: T.border },
  listContent:  { padding: 16, paddingBottom: 100, gap: 10 },
  emptyBox:     { alignItems: 'center', paddingTop: 60, gap: 8 },
  emptyIconWrap:{ width: 80, height: 80, borderRadius: 40, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center', marginBottom: 4 },
  emptyTitle:   { fontSize: 17, fontWeight: '700', color: T.ink },
  emptySub:     { fontSize: 13, color: T.ink3, textAlign: 'center', paddingHorizontal: 24 },
  clearBtn:     { marginTop: 8, backgroundColor: T.coral, borderRadius: 20, paddingHorizontal: 20, paddingVertical: 8 },
  clearBtnTxt:  { color: T.white, fontWeight: '700', fontSize: 13 },
  emptyBookNowBtn:  { marginTop: 14, borderRadius: 24, overflow: 'hidden' },
  emptyBookNowGrad: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingHorizontal: 28, paddingVertical: 13 },
  emptyBookNowTxt:  { color: T.white, fontWeight: '800', fontSize: 15 },
});

const f = StyleSheet.create({
  row:            { paddingHorizontal: 16, paddingVertical: 6, gap: 6, flexDirection: 'row' },
  chip:           { paddingHorizontal: 12, paddingVertical: 6, borderRadius: 20, backgroundColor: T.sand, borderWidth: 1.5, borderColor: T.border },
  chipInner:      { flexDirection: 'row', alignItems: 'center', gap: 4 },
  chipTxt:        { fontSize: 12, fontWeight: '600', color: T.ink2 },
  countBadge:     { backgroundColor: 'rgba(0,0,0,0.1)', borderRadius: 999, paddingHorizontal: 6, paddingVertical: 1, minWidth: 18, alignItems: 'center' },
  countBadgeActive:{ backgroundColor: 'rgba(255,255,255,0.25)' },
  countTxt:       { fontSize: 10, fontWeight: '800', color: T.ink3 },
  countTxtActive: { color: T.white },
});

const c = StyleSheet.create({
  card:         { backgroundColor: T.white, borderRadius: 14, padding: 10, borderLeftWidth: 4, gap: 6, elevation: 2, shadowColor: '#000', shadowOffset: { width: 0, height: 1 }, shadowOpacity: 0.07, shadowRadius: 4 },
  cardNew:      { borderWidth: 1, borderColor: T.amber + '55' },
  cardTop:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  cardTopLeft:  { flexDirection: 'row', alignItems: 'center', gap: 6, flexShrink: 1 },
  typePill:     { flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 7, paddingVertical: 3, borderRadius: 8 },
  typePillTxt:  { fontSize: 10, fontWeight: '700' },
  newPill:      { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: T.amberBg, paddingHorizontal: 6, paddingVertical: 3, borderRadius: 8 },
  newPillDot:   { width: 5, height: 5, borderRadius: 2.5, backgroundColor: T.amber },
  newPillTxt:   { fontSize: 9, fontWeight: '800', color: '#92610a', letterSpacing: 0.4 },
  statusPill:   { flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 7, paddingVertical: 3, borderRadius: 8 },
  statusTxt:    { fontSize: 10, fontWeight: '700' },
  // ── Auto-cancel timer row ──
  timerRow:     { flexDirection: 'row', alignItems: 'center', gap: 5, backgroundColor: T.amberBg, borderRadius: 8, paddingHorizontal: 8, paddingVertical: 4, alignSelf: 'flex-start' },
  timerRowUrgent: { backgroundColor: T.redBg },
  timerTxt:     { fontSize: 10.5, fontWeight: '700' },
  cardLabel:    { fontSize: 13, fontWeight: '800', color: T.ink, letterSpacing: -0.2 },
  cardMetaCol:  { gap: 3 },
  cardMetaRow:  { flexDirection: 'row', alignItems: 'center', gap: 4 },
  cardMeta:     { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  cardMetaLeft: { flexDirection: 'row', alignItems: 'center', gap: 4, flexShrink: 1, flex: 1, marginRight: 8 },
  cardMetaTxt:  { fontSize: 11, color: T.ink3, flexShrink: 1 },
  cardTotal:    { fontSize: 13, fontWeight: '800' },
  rejectionBox: { flexDirection: 'row', alignItems: 'flex-start', gap: 6, backgroundColor: T.redBg, borderRadius: 10, padding: 8 },
  reassignBox:  { backgroundColor: T.amberBg },
  rejectionTxt: { flex: 1, fontSize: 11, color: '#991b1b', lineHeight: 16 },
  actionRow:    { flexDirection: 'row', gap: 8, marginTop: 2 },
  actionBtn:    { flexDirection: 'row', alignItems: 'center', gap: 5, paddingHorizontal: 10, paddingVertical: 5, borderRadius: 10, borderWidth: 1.5 },
  actionTxt:    { fontSize: 11, fontWeight: '700' },
});

const sh = StyleSheet.create({
  sheet:       { position: 'absolute', bottom: 0, left: 0, right: 0, backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, paddingHorizontal: 20, paddingBottom: Platform.OS === 'ios' ? 40 : 24 },
  handle:      { width: 40, height: 4, borderRadius: 2, backgroundColor: T.border, alignSelf: 'center', marginTop: 12, marginBottom: 8 },
  sheetTitle:  { fontSize: 20, fontWeight: '800', color: T.ink, textAlign: 'center', marginBottom: 4 },
  sheetSub:    { fontSize: 13, color: T.ink3, textAlign: 'center', marginBottom: 16 },
  typeList:    { gap: 10 },
  typeCard:    { flexDirection: 'row', alignItems: 'center', backgroundColor: T.sand, borderRadius: 16, padding: 14, gap: 12 },
  typeIconBox: { width: 52, height: 52, borderRadius: 14, alignItems: 'center', justifyContent: 'center' },
  typeInfo:    { flex: 1 },
  typeTitle:   { fontSize: 15, fontWeight: '800', marginBottom: 2 },
  typeDesc:    { fontSize: 12, color: T.ink3, lineHeight: 17 },
  cancelBtn:   { alignItems: 'center', paddingVertical: 16, marginTop: 8 },
  cancelTxt:   { fontSize: 14, fontWeight: '600', color: T.ink3 },
});