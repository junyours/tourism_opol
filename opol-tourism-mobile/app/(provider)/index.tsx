import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  View,
  Text,
  ScrollView,
  StyleSheet,
  TouchableOpacity,
  RefreshControl,
  ActivityIndicator,
  Modal,
  FlatList,
  Animated,
  Alert,
  useWindowDimensions,
} from 'react-native';
import { useRouter, useFocusEffect } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { LinearGradient } from 'expo-linear-gradient';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useAuthStore } from '../../src/stores/authStore';
import { providerApi } from '../../src/services/providerApi';
import { notificationsApi } from '../../src/services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../src/constants/theme';

// A booking request that is waiting for THIS provider's yes / no (built by the server —
// ProviderApiController::stats() — with the same rule as the Bookings tab's "Needs Action").
interface BookingRequest {
  id:            string;
  booking_type:  'service_only' | 'custom';
  tourist_name:  string | null;
  service_names: string[];
  booking_date:  string | null;   // YYYY-MM-DD
  created_at:    string | null;
  respond_by:    string | null;   // ISO — the 12-hour deadline
}

interface Stats {
  services:         number;   // active listings
  pending:          number;   // listings still waiting for admin approval
  approved:         number;
  bookings:         number;   // same count as the Bookings tab
  new_bookings:     number;   // created today
  pending_requests: number;
  requests:         BookingRequest[];
  hasRequestData:   boolean;  // false when the server is older than this app
}

interface Earn { monthLabel: string; total: number; inSystem: number; onHand: number; }

const EMPTY_STATS: Stats = {
  services: 0, pending: 0, approved: 0, bookings: 0, new_bookings: 0,
  pending_requests: 0, requests: [], hasRequestData: true,
};

const POLL_MS   = 30000;                 // how often the dashboard quietly checks for new requests
const URGENT_MS = 3 * 60 * 60 * 1000;    // under 3 hours left = shown in red
const ALERT = '#ef4444';

const num = (v: any) => (Number.isFinite(Number(v)) ? Number(v) : 0);
const peso = (n: number) =>
  `₱${Number(n ?? 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

// The server might be older than the app: then there is no request list, and everything
// that depends on it simply stays hidden instead of showing wrong numbers.
function normalizeStats(raw: any): Stats {
  const hasRequestData = Array.isArray(raw?.requests);
  return {
    services:         num(raw?.services),
    pending:          num(raw?.pending),
    approved:         num(raw?.approved),
    bookings:         num(raw?.bookings),
    new_bookings:     num(raw?.new_bookings),
    pending_requests: hasRequestData ? num(raw?.pending_requests) : 0,
    requests:         hasRequestData ? raw.requests : [],
    hasRequestData,
  };
}

function useNow(ms: number) {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    const t = setInterval(() => setNow(Date.now()), ms);
    return () => clearInterval(t);
  }, [ms]);
  return now;
}

function timeLeft(iso: string | null, now: number): { text: string; urgent: boolean } | null {
  if (!iso) return null;
  const ms = new Date(iso).getTime() - now;
  if (Number.isNaN(ms)) return null;
  if (ms <= 0) return { text: 'Time is up', urgent: true };
  const mins = Math.floor(ms / 60000);
  const h = Math.floor(mins / 60);
  return { text: h > 0 ? `${h}h ${mins % 60}m left` : `${Math.max(mins, 1)}m left`, urgent: ms < URGENT_MS };
}

function timeAgo(iso: string | null, now: number): string {
  if (!iso) return '';
  const s = (now - new Date(iso).getTime()) / 1000;
  if (Number.isNaN(s)) return '';
  if (s < 60) return 'Just now';
  const m = Math.floor(s / 60);
  if (m < 60) return `${m} min ago`;
  const h = Math.floor(m / 60);
  if (h < 24) return `${h} hr ago`;
  const d = Math.floor(h / 24);
  return `${d} day${d > 1 ? 's' : ''} ago`;
}

const shortDate = (d: string | null) =>
  d ? new Date(`${d}T00:00:00`).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' }) : null;

const typeLabel = (t: BookingRequest['booking_type']) => (t === 'custom' ? 'Custom Booking' : 'Service Booking');

// ── "New" — what THIS provider has to do next ───────────────────────────────
// The very same rule (and name) as the "New" filter in the Bookings tab, so the banner, the number
// on the Bookings tile and the list you land on always agree.
function needsAction(b: any): boolean {
  const status = b?.status === 'partially_paid' ? 'paid' : b?.status;   // old name of 'paid'
  // A finished booking never needs the provider's action.
  if (['completed', 'cancelled', 'rejected'].includes(status)) return false;
  const mine: any[] = b?.my_service_statuses ?? [];
  if (b?.booking_type === 'custom') {
    return (['pending', 'accepted'].includes(status) && mine.some((s) => s.status === 'pending'))
      || mine.some((s) => s.can_complete);                      // a paid tour service ready to complete
  }
  if (status === 'pending') {
    // 'pending' can also mean "waiting on a DIFFERENT provider's service" — then I already answered.
    return mine.length === 0 || mine.some((s) => s.status === 'pending');
  }
  if (status === 'paid') {
    const d = b?.end_date ?? b?.booking_date;
    if (d ? new Date(d) <= new Date() : true) return true;      // paid and its date has started -> complete it
  }
  return mine.some((s) => s.was_resubmitted);                   // a service the tourist resubmitted
}


export default function ProviderHomeScreen() {
  const { user } = useAuthStore();
  const router   = useRouter();
  const insets   = useSafeAreaInsets();
  const { width } = useWindowDimensions();
  const now = useNow(30000);

  const [stats, setStats]           = useState<Stats>(EMPTY_STATS);
  const [loading, setLoading]       = useState<boolean>(true);
  const [refreshing, setRefreshing] = useState<boolean>(false);
  const [loadFailed, setLoadFailed] = useState<boolean>(false);
  const [loaded, setLoaded]         = useState<boolean>(false);   // has a load EVER succeeded?
  const [notifOpen, setNotifOpen]   = useState<boolean>(false);
  const [earn, setEarn]             = useState<Earn | null>(null);
  const [toast, setToast]           = useState<{ title: string; text: string } | null>(null);
  const [expandedId, setExpandedId] = useState<string | null>(null);
  const [inbox, setInbox]             = useState<any[]>([]);   // rows from the notifications table (cancelled, removed, etc.)
  const [newCount, setNewCount]     = useState<number>(0);   // how many bookings are in the Bookings tab's "New" filter

  // The ids of the requests we already know about — so a request that shows up on a later
  // check can be announced once. (The very first load never announces: those are already
  // sitting in the banner.)
  const busy       = useRef(false);                       // a check is already running — skip overlapping polls
  const alive      = useRef(true);
  const bkSig      = useRef<string>('');                  // what the last bookings fetch was based on
  const seen       = useRef<Set<string> | null>(null);
  const seenInbox  = useRef<Set<string> | null>(null);
  const toastAnim  = useRef(new Animated.Value(0)).current;
  const toastTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  const hideToast = useCallback(() => {
    if (toastTimer.current) { clearTimeout(toastTimer.current); toastTimer.current = null; }
    Animated.timing(toastAnim, { toValue: 0, duration: 200, useNativeDriver: true }).start(() => setToast(null));
  }, [toastAnim]);

  const showToast = useCallback((t: { title: string; text: string }) => {
    setToast(t);
    toastAnim.setValue(0);
    Animated.spring(toastAnim, { toValue: 1, useNativeDriver: true, tension: 80, friction: 10 }).start();
    if (toastTimer.current) clearTimeout(toastTimer.current);
    toastTimer.current = setTimeout(hideToast, 7000);
  }, [toastAnim, hideToast]);

  useEffect(() => {
    alive.current = true;
    return () => { alive.current = false; if (toastTimer.current) clearTimeout(toastTimer.current); };
  }, []);

  const isUnread = (n: any) => !n?.is_read && !n?.read_at;

  // The notifications table: cancelled bookings, removed services, payment news...
  const loadInbox = useCallback(async (): Promise<void> => {
    try {
      const res  = await notificationsApi.list();
      const list = res.data?.data ?? res.data ?? [];
      if (!Array.isArray(list)) return;
      if (seenInbox.current) {
        const fresh = list.filter((n: any) => isUnread(n) && !seenInbox.current!.has(String(n.id)));
        if (fresh.length >= 1) showToast({ title: fresh[0].title ?? 'New notification', text: fresh[0].message ?? '' });
      }
      seenInbox.current = new Set(list.map((n: any) => String(n.id)));
      setInbox(list);
    } catch (_e) { /* keep the last list */ }
  }, [showToast]);

  const openInboxItem = async (n: any) => {
    setExpandedId((cur) => (cur === n.id ? null : n.id));
    if (!isUnread(n)) return;
    setInbox((cur) => cur.map((x) => (x.id === n.id ? { ...x, is_read: 1 } : x)));
    try { await notificationsApi.markRead(String(n.id)); } catch (_e) { /* ignore */ }
  };

  const deleteOne = (id: string) => {
    Alert.alert('Delete', 'Delete this notification?', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Delete', style: 'destructive',
        onPress: async () => {
          try {
            await notificationsApi.delete(String(id));
            setInbox((cur) => cur.filter((x) => x.id !== id));
            if (expandedId === id) setExpandedId(null);
          } catch (_e) { Alert.alert('Error', 'Could not delete notification'); }
        },
      },
    ]);
  };

  const clearAll = () => {
    if (inbox.length === 0) return;
    Alert.alert('Clear All', 'Delete all notifications?', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Clear All', style: 'destructive',
        onPress: async () => {
          try {
            await notificationsApi.deleteAll();
            setInbox([]); setExpandedId(null);
          } catch (_e) { Alert.alert('Error', 'Could not delete all notifications'); }
        },
      },
    ]);
  };

  // NOTE: `load` has NO changing dependencies on purpose. It used to depend on the previous
  // stats, and every response replaced those stats — which re-created `load`, which re-ran
  // the effect, which asked again, without ever stopping.
  const load = useCallback(async (force = false): Promise<void> => {
    if (busy.current) { if (force) setRefreshing(false); return; }
    busy.current = true;
    try {
      const res  = await providerApi.getStats();
      if (!alive.current) return;
      const data = normalizeStats(res.data);

      if (seen.current) {
        const fresh = data.requests.filter((r) => !seen.current!.has(r.id));
        if (fresh.length === 1) {
          const r = fresh[0];
          showToast({
            title: 'New booking request! 📋',
            text:  `${r.tourist_name ?? 'A tourist'} · ${r.service_names.join(' + ') || 'your service'}`,
          });
        } else if (fresh.length > 1) {
          showToast({ title: 'New booking requests! 📋', text: `${fresh.length} new requests are waiting for your response.` });
        }
      }
      seen.current = new Set(data.requests.map((r) => r.id));

      setStats(data);
      loadInbox();
      setLoaded(true);
      setLoadFailed(false);
      // The "New" number: the same rule applied to the same list the Bookings tab shows.
      // The full booking list is the heavy call, so the 30-second check only repeats it when the
      // dashboard numbers actually changed (or when you arrive / pull to refresh).
      const sig = `${data.bookings}|${data.new_bookings}|${data.pending_requests}|${data.requests.map((r) => r.id).join(',')}`;
      if (force || sig !== bkSig.current) {
        try {
          const bk   = await providerApi.getMyBookings();
          const list = bk.data?.data ?? bk.data ?? [];
          if (Array.isArray(list) && alive.current) { setNewCount(list.filter(needsAction).length); bkSig.current = sig; }
        } catch (_e) { /* keep the last number */ }
      }
    } catch (_e) {
      if (alive.current) setLoadFailed(true);
    } finally {
      busy.current = false;
      if (alive.current) { setLoading(false); setRefreshing(false); }
    }
  }, [showToast, loadInbox]);

  // The earnings snapshot is heavier on the server, so it's fetched when you arrive or pull
  // to refresh — not on every 30-second check.
  const loadEarnings = useCallback(async (): Promise<void> => {
    try {
      const res    = await providerApi.getEarnings();
      const months = res.data?.months ?? [];
      const d = new Date();
      const key = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
      const m = months.find((x: any) => x.month === key);
      setEarn({
        monthLabel: d.toLocaleDateString('en-PH', { month: 'long', year: 'numeric' }),
        total:      num(m?.earning_total),
        inSystem:   num(m?.earning_in_system),
        onHand:     num(m?.earning_on_hand),
      });
    } catch (_e) { /* the card just stays hidden */ }
  }, []);

  // On arriving: load everything once, then quietly check again every 30 seconds while this
  // screen is in front. Leaving the screen stops the checking.
  useFocusEffect(useCallback(() => {
    load(true);
    loadEarnings();
    const t = setInterval(() => load(), POLL_MS);
    return () => clearInterval(t);
  }, [load, loadEarnings]));

  const onRefresh = () => { setRefreshing(true); load(true); loadEarnings(); };

  // Opens the Bookings tab already on its "New" filter (a fresh `t` makes it jump there even if
  // another filter was chosen before).
  const goBookings = () => {
    setNotifOpen(false);
    router.navigate({ pathname: '/(provider)/bookings', params: { filter: 'new', t: String(Date.now()) } } as any);
  };

  const waiting = stats.pending_requests;
  const unreadInbox = useMemo(() => inbox.filter(isUnread).length, [inbox]);
  const bellCount  = waiting + unreadInbox;   // requests waiting for a yes / no — the bell and its list

  // The soonest 12-hour deadline among the requests waiting on you (shown in the banner)
  const soonest     = useMemo(() => stats.requests.map((r) => r.respond_by).filter(Boolean).sort()[0] ?? null, [stats.requests]);
  const soonestLeft = timeLeft(soonest, now);

  const quickActions = [
    { label: 'Add Service',  icon: 'add-circle-outline', route: '/(provider)/listings/add-service', color: COLORS.secondary },
    { label: 'Bookings',     icon: 'receipt-outline',    route: '/(provider)/bookings',             color: '#e85d4f', badge: newCount, openNew: true },
    { label: 'Earnings',     icon: 'wallet-outline',     route: '/(provider)/earnings',             color: '#c73e2f' },
    { label: 'Availability', icon: 'calendar-outline',   route: '/(provider)/availability',         color: '#7c3aed' },
  ];

  const tileW = Math.floor((width - SPACING.md * 2 - 10 * 3) / 4);

  // The bell's list: the real requests waiting on you, plus anything else worth knowing.
  const notifRows = useMemo(() => {
    const rows: any[] = stats.requests.map((r) => ({ kind: 'request', key: `r-${r.id}`, r }));
    if (stats.pending > 0) {
      rows.push({
        kind: 'info', key: 'pending-services',
        title: `${stats.pending} service${stats.pending > 1 ? 's' : ''} awaiting approval`,
        message: 'Our team is reviewing your listing. Tourists can book it once it is approved.',
      });
    }
    inbox.forEach((n) => rows.push({ kind: 'notif', key: `n-${n.id}`, n }));
    return rows;
  }, [stats.requests, stats.pending, inbox]);

  if (loading) {
    return (
      <View style={styles.center}>
        <ActivityIndicator size="large" color={COLORS.primary} />
      </View>
    );
  }

  // Couldn't load and there is nothing to show yet (e.g. no signal on opening): say so,
  // instead of showing zeros or "Nothing here yet" as if the account were empty.
  if (!loaded && loadFailed) {
    return (
      <View style={styles.center}>
        <Ionicons name="cloud-offline-outline" size={52} color={COLORS.textMuted} />
        <Text style={styles.failTitle}>Couldn’t load your dashboard</Text>
        <Text style={styles.failSub}>Check your connection and try again.</Text>
        <TouchableOpacity style={styles.failBtn} onPress={() => { setLoading(true); load(true); loadEarnings(); }} activeOpacity={0.85}>
          <Ionicons name="refresh-outline" size={16} color={COLORS.white} />
          <Text style={styles.failBtnTxt}>Try again</Text>
        </TouchableOpacity>
      </View>
    );
  }

  const isEmpty = stats.services === 0 && stats.bookings === 0;
  const preview = stats.requests.slice(0, 2);

  return (
    <View style={styles.root}>
      <ScrollView
        style={styles.container}
        contentContainerStyle={{ paddingBottom: 48 }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={COLORS.primary} />}
      >
        {/* ── Header ───────────────────────────────────────────── */}
        <LinearGradient colors={COLORS.gradient} style={[styles.header, { paddingTop: insets.top + 16 }]}>
          <View style={styles.headerTop}>
            <View style={styles.headerLeft}>
              <Text style={styles.greeting}>Welcome back,</Text>
              <Text style={styles.name} numberOfLines={1}>{user?.full_name ?? 'Provider'}</Text>
              <View style={styles.badgeRow}>
                <View style={styles.badge}>
                  <Ionicons name="construct-outline" size={11} color={COLORS.white} />
                  <Text style={styles.badgeText}>Service Provider</Text>
                </View>
                {user?.barangay ? (
                  <View style={styles.badge}>
                    <Ionicons name="location-outline" size={11} color={COLORS.white} />
                    <Text style={styles.badgeText}>{user.barangay}</Text>
                  </View>
                ) : null}
              </View>
            </View>

            <TouchableOpacity style={styles.notifBtn} onPress={() => setNotifOpen(true)} activeOpacity={0.8}>
              <Ionicons name="notifications-outline" size={22} color={COLORS.white} />
              {bellCount > 0 ? (
                <View style={styles.notifBadge}>
                  <Text style={styles.notifBadgeText}>{bellCount > 9 ? '9+' : bellCount}</Text>
                </View>
              ) : null}
            </TouchableOpacity>
          </View>

          <View style={styles.statsRow}>
            {([
              { label: 'Services', value: stats.services,     icon: 'construct-outline' },
              { label: 'Bookings', value: stats.bookings,     icon: 'receipt-outline'   },
              { label: 'Today',    value: stats.new_bookings, icon: 'today-outline'     },
              { label: 'New',      value: newCount,           icon: 'time-outline', hot: newCount > 0 },   // = the banner = the Bookings tab's New
            ] as { label: string; value: number; icon: string; hot?: boolean }[]).map((s) => (
              <View key={s.label} style={styles.statItem}>
                <Ionicons name={s.icon as any} size={13} color="rgba(255,255,255,0.85)" />
                <Text style={[styles.statValue, s.hot && { color: '#fde68a' }]}>{s.value}</Text>
                <Text style={styles.statLabel}>{s.label}</Text>
              </View>
            ))}
          </View>
        </LinearGradient>

        {loadFailed ? (
          <TouchableOpacity style={styles.offline} onPress={onRefresh} activeOpacity={0.8}>
            <Ionicons name="cloud-offline-outline" size={15} color="#92400e" />
            <Text style={styles.offlineTxt}>Couldn’t refresh — showing your last update. Tap to retry.</Text>
          </TouchableOpacity>
        ) : null}

        {/* ── New bookings waiting (same card as the tour guide's home) ───────────
            The number is the Bookings tab's "New" filter; it goes away on its own once nothing is
            left to answer or complete (answering a request, or its 12-hour limit running out). */}
        {newCount > 0 ? (
          <TouchableOpacity style={styles.newCard} onPress={goBookings} activeOpacity={0.88}>
            <LinearGradient colors={['#f59e0b', '#d97706']} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={styles.newGrad}>
              <View style={styles.newIcon}>
                <Ionicons name="notifications" size={22} color="#fff" />
              </View>
              <View style={{ flex: 1 }}>
                <Text style={styles.newTitle}>{newCount} New {newCount === 1 ? 'Booking' : 'Bookings'} Waiting!</Text>
                <Text style={styles.newSub}>
                  {soonestLeft
                    ? (soonestLeft.text === 'Time is up' ? 'Time is up — tap to review' : `Respond within ${soonestLeft.text.replace(' left', '')} — tap to review`)
                    : 'Tap to review'}
                </Text>
              </View>
              <Ionicons name="arrow-forward" size={18} color="rgba(255,255,255,0.85)" />
            </LinearGradient>
          </TouchableOpacity>
        ) : null}


        {/* ── Earnings this month ──────────────────────────────── */}
        {earn ? (
          <TouchableOpacity style={styles.earnCard} onPress={() => router.push('/(provider)/earnings' as any)} activeOpacity={0.9}>
            <View style={styles.earnTop}>
              <View>
                <Text style={styles.earnLabel}>EARNINGS · {earn.monthLabel.toUpperCase()}</Text>
                <Text style={styles.earnValue}>{peso(earn.total)}</Text>
              </View>
              <View style={styles.earnGo}>
                <Text style={styles.earnGoTxt}>Details</Text>
                <Ionicons name="chevron-forward" size={14} color="#c73e2f" />
              </View>
            </View>
            {earn.total > 0 ? (
              <>
                <View style={styles.earnBar}>
                  <View style={{ flex: Math.max(earn.inSystem, 0.0001), backgroundColor: '#e85d4f' }} />
                  <View style={{ flex: Math.max(earn.onHand, 0.0001),   backgroundColor: '#b45309' }} />
                </View>
                <View style={styles.earnLegend}>
                  <View style={styles.earnLegendItem}>
                    <View style={[styles.dot, { backgroundColor: '#e85d4f' }]} />
                    <Text style={styles.earnLegendTxt}>20% In-System <Text style={styles.earnLegendB}>{peso(earn.inSystem)}</Text></Text>
                  </View>
                  <View style={styles.earnLegendItem}>
                    <View style={[styles.dot, { backgroundColor: '#b45309' }]} />
                    <Text style={styles.earnLegendTxt}>80% On-Hand <Text style={styles.earnLegendB}>{peso(earn.onHand)}</Text></Text>
                  </View>
                </View>
              </>
            ) : (
              <Text style={styles.earnEmpty}>Earnings appear here once tourists pay for your services.</Text>
            )}
          </TouchableOpacity>
        ) : null}

        {/* ── Quick actions ────────────────────────────────────── */}
        <View style={styles.section}>
          <Text style={styles.sectionTitle}>Quick Actions</Text>
          <View style={styles.actionsGrid}>
            {quickActions.map((a) => (
              <TouchableOpacity
                key={a.label}
                style={[styles.actionTile, { width: tileW }]}
                onPress={() => (a.openNew ? goBookings() : router.push(a.route as any))}
                activeOpacity={0.75}
              >
                <View style={[styles.actionIconWrap, { backgroundColor: a.color + '18' }]}>
                  <Ionicons name={a.icon as any} size={22} color={a.color} />
                  {a.badge ? (
                    <View style={styles.tileBadge}><Text style={styles.tileBadgeTxt}>{a.badge > 9 ? '9+' : a.badge}</Text></View>
                  ) : null}
                </View>
                <Text style={styles.actionLabel} numberOfLines={1}>{a.label}</Text>
              </TouchableOpacity>
            ))}
          </View>
        </View>

        {/* ── Overview ─────────────────────────────────────────── */}
        {!isEmpty ? (
          <View style={styles.section}>
            <Text style={styles.sectionTitle}>Overview</Text>
            <View style={styles.cardRow}>
              <View style={[styles.perfCard, { borderTopColor: COLORS.secondary }]}>
                <View style={[styles.perfIconWrap, { backgroundColor: COLORS.secondary + '15' }]}>
                  <Ionicons name="construct-outline" size={20} color={COLORS.secondary} />
                </View>
                <Text style={styles.perfValue}>{stats.services}</Text>
                <Text style={styles.perfLabel}>Services Listed</Text>
                <View style={styles.perfDivider} />
                <Text style={styles.perfSub}>{stats.approved} live{stats.pending > 0 ? ` · ${stats.pending} awaiting approval` : ''}</Text>
              </View>

              <View style={[styles.perfCard, { borderTopColor: COLORS.primary }]}>
                <View style={[styles.perfIconWrap, { backgroundColor: COLORS.primary + '15' }]}>
                  <Ionicons name="receipt-outline" size={20} color={COLORS.primary} />
                </View>
                <Text style={styles.perfValue}>{stats.bookings}</Text>
                <Text style={styles.perfLabel}>Total Bookings</Text>
                <View style={styles.perfDivider} />
                <Text style={[styles.perfSub, stats.new_bookings > 0 && { color: COLORS.success, fontWeight: '700' }]}>
                  {stats.new_bookings > 0 ? `+${stats.new_bookings} new today` : 'No new bookings today'}
                </Text>
              </View>
            </View>
          </View>
        ) : (
          <View style={styles.emptyState}>
            <View style={styles.emptyIconWrap}>
              <Ionicons name="construct-outline" size={36} color={COLORS.textMuted} />
            </View>
            <Text style={styles.emptyTitle}>Nothing here yet</Text>
            <Text style={styles.emptySub}>
              Add your first service to start receiving bookings from tourists in Opol.
            </Text>
            <TouchableOpacity style={styles.emptyBtn} onPress={() => router.push('/(provider)/listings/add-service' as any)}>
              <Ionicons name="add-circle-outline" size={16} color={COLORS.white} />
              <Text style={styles.emptyBtnText}>Add Your First Service</Text>
            </TouchableOpacity>
          </View>
        )}
      </ScrollView>

      {/* ── "New booking request" alert (slides in from the top) ─── */}
      {toast ? (
        <Animated.View
          pointerEvents="box-none"
          style={[styles.toastWrap, {
            top: insets.top + 8,
            opacity: toastAnim,
            transform: [{ translateY: toastAnim.interpolate({ inputRange: [0, 1], outputRange: [-90, 0] }) }],
          }]}
        >
          <TouchableOpacity style={styles.toast} onPress={() => { hideToast(); goBookings(); }} activeOpacity={0.9}>
            <View style={styles.toastIcon}><Ionicons name="notifications" size={18} color="#fff" /></View>
            <View style={{ flex: 1 }}>
              <Text style={styles.toastTitle}>{toast.title}</Text>
              <Text style={styles.toastText} numberOfLines={2}>{toast.text}</Text>
            </View>
            <TouchableOpacity onPress={hideToast} hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}>
              <Ionicons name="close" size={18} color="rgba(255,255,255,0.8)" />
            </TouchableOpacity>
          </TouchableOpacity>
        </Animated.View>
      ) : null}

      {/* ── Notifications ────────────────────────────────────────── */}
      <Modal visible={notifOpen} transparent animationType="slide" onRequestClose={() => setNotifOpen(false)}>
        <View style={styles.modalOverlay}>
          <TouchableOpacity style={StyleSheet.absoluteFillObject} activeOpacity={1} onPress={() => setNotifOpen(false)} />
          <View style={styles.modalCard}>
            <View style={styles.modalHandle} />

            <View style={styles.modalHeader}>
              <View>
                <Text style={styles.modalTitle}>Notifications</Text>
                {waiting > 0 ? <Text style={styles.modalSubtitle}>{waiting} need{waiting > 1 ? '' : 's'} your response</Text> : null}
              </View>
              {inbox.length > 0 ? (
                <TouchableOpacity onPress={clearAll} style={{ marginRight: 12, alignSelf: 'center' }}>
                  <Text style={{ color: COLORS.primary, fontWeight: '700', fontSize: 13 }}>Clear All</Text>
                </TouchableOpacity>
              ) : null}
              <TouchableOpacity style={styles.modalCloseBtn} onPress={() => setNotifOpen(false)}>
                <Ionicons name="close" size={18} color={COLORS.text} />
              </TouchableOpacity>
            </View>

            {notifRows.length === 0 ? (
              <View style={styles.notifEmpty}>
                <View style={styles.notifEmptyIconWrap}>
                  <Ionicons name="checkmark-done-outline" size={36} color={COLORS.success} />
                </View>
                <Text style={styles.notifEmptyText}>You’re all caught up</Text>
                <Text style={styles.notifEmptySubtext}>New booking requests will appear here as soon as tourists send them.</Text>
              </View>
            ) : (
              <FlatList
                data={notifRows}
                keyExtractor={(i) => i.key}
                showsVerticalScrollIndicator={false}
                contentContainerStyle={{ paddingBottom: 20 }}
                initialNumToRender={8}
                maxToRenderPerBatch={8}
                windowSize={7}
                removeClippedSubviews
                renderItem={({ item }) => {
                  if (item.kind === 'info') {
                    return (
                      <View style={styles.notifItem}>
                        <View style={[styles.notifIconWrap, { backgroundColor: COLORS.primary + '18' }]}>
                          <Ionicons name="information-circle" size={20} color={COLORS.primary} />
                        </View>
                        <View style={styles.notifContent}>
                          <Text style={styles.notifTitle}>{item.title}</Text>
                          <Text style={styles.notifMessage}>{item.message}</Text>
                        </View>
                      </View>
                    );
                  }
                  if (item.kind === 'notif') {
                    const n = item.n;
                    const unread = isUnread(n);
                    const open = expandedId === n.id;
                    return (
                      <TouchableOpacity style={[styles.notifItem, unread && styles.notifItemUnread, { alignItems: 'center' }]} onPress={() => openInboxItem(n)} activeOpacity={0.8}>
                        <View style={[styles.notifIconWrap, { backgroundColor: COLORS.primary + '18' }]}>
                          <Ionicons name="notifications-outline" size={20} color={COLORS.primary} />
                        </View>
                        <View style={styles.notifContent}>
                          <Text style={styles.notifTitle}>{n.title ?? 'Notification'}</Text>
                          <Text style={styles.notifMessage} numberOfLines={open ? undefined : 2}>{n.body ?? n.message ?? n.data?.message ?? ''}</Text>
                          <Text style={[styles.notifTime, { marginTop: 4 }]}>{n.created_at ? new Date(n.created_at).toLocaleDateString() : ''}</Text>
                        </View>
                        {unread ? <View style={styles.unreadDot} /> : null}
                        <TouchableOpacity onPress={() => deleteOne(n.id)} style={{ padding: 4, marginLeft: 6 }}>
                          <Ionicons name="close-outline" size={20} color={COLORS.textMuted} />
                        </TouchableOpacity>
                      </TouchableOpacity>
                    );
                  }
                  const r: BookingRequest = item.r;
                  const left = timeLeft(r.respond_by, now);
                  return (
                    <TouchableOpacity style={[styles.notifItem, styles.notifItemUnread]} onPress={goBookings} activeOpacity={0.8}>
                      <View style={[styles.notifIconWrap, { backgroundColor: '#f59e0b22' }]}>
                        <Ionicons name="receipt" size={20} color="#b45309" />
                      </View>
                      <View style={styles.notifContent}>
                        <Text style={styles.notifTitle}>New booking request</Text>
                        <Text style={styles.notifMessage}>
                          {r.tourist_name ?? 'A tourist'} wants {r.service_names.join(' + ') || 'your service'}
                          {shortDate(r.booking_date) ? ` on ${shortDate(r.booking_date)}` : ''}.
                        </Text>
                        <View style={styles.notifMetaRow}>
                          <Text style={styles.notifTime}>{typeLabel(r.booking_type)} · {timeAgo(r.created_at, now)}</Text>
                          {left ? <Text style={[styles.notifLeft, left.urgent && { color: ALERT }]}>{left.text}</Text> : null}
                        </View>
                      </View>
                      <View style={styles.unreadDot} />
                    </TouchableOpacity>
                  );
                }}
              />
            )}

            {waiting > 0 ? (
              <TouchableOpacity style={styles.modalCta} onPress={goBookings} activeOpacity={0.85}>
                <Text style={styles.modalCtaTxt}>Open Bookings</Text>
                <Ionicons name="arrow-forward" size={15} color="#fff" />
              </TouchableOpacity>
            ) : null}
          </View>
        </View>
      </Modal>
    </View>
  );
}

const styles = StyleSheet.create({
  root:      { flex: 1, backgroundColor: COLORS.background },
  container: { flex: 1, backgroundColor: COLORS.background },
  center:    { flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: COLORS.background },

  // Header
  header:     { paddingBottom: 26, paddingHorizontal: SPACING.lg, borderBottomLeftRadius: 28, borderBottomRightRadius: 28 },
  headerTop:  { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: SPACING.lg },
  headerLeft: { flex: 1, marginRight: SPACING.sm },
  greeting:   { color: 'rgba(255,255,255,0.75)', fontSize: FONTS.sizes.sm, marginBottom: 2 },
  name:       { color: COLORS.white, fontSize: FONTS.sizes.xxl, fontWeight: '800', marginBottom: 8, letterSpacing: -0.5 },
  badgeRow:   { flexDirection: 'row', gap: 6, flexWrap: 'wrap' },
  badge:      { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(255,255,255,0.22)', borderRadius: RADIUS.full, paddingHorizontal: 9, paddingVertical: 4 },
  badgeText:  { color: COLORS.white, fontSize: 10, fontWeight: '600' },

  notifBtn:       { width: 42, height: 42, borderRadius: 21, backgroundColor: 'rgba(255,255,255,0.22)', justifyContent: 'center', alignItems: 'center' },
  notifBadge:     { position: 'absolute', top: -3, right: -3, backgroundColor: ALERT, borderRadius: RADIUS.full, minWidth: 18, height: 18, justifyContent: 'center', alignItems: 'center', paddingHorizontal: 4, borderWidth: 1.5, borderColor: '#fff' },
  notifBadgeText: { color: COLORS.white, fontSize: 9, fontWeight: '800' },

  statsRow:  { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.16)', borderRadius: RADIUS.lg, padding: SPACING.sm, gap: 2 },
  statItem:  { flex: 1, alignItems: 'center', gap: 3 },
  statValue: { color: COLORS.white, fontSize: FONTS.sizes.md, fontWeight: '800' },
  statLabel: { color: 'rgba(255,255,255,0.75)', fontSize: 8, fontWeight: '600', textTransform: 'uppercase', letterSpacing: 0.3, textAlign: 'center' },

  failTitle:  { fontSize: FONTS.sizes.lg, fontWeight: '800', color: COLORS.text, marginTop: 14 },
  failSub:    { fontSize: FONTS.sizes.sm, color: COLORS.textMuted, marginTop: 4, textAlign: 'center' },
  failBtn:    { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: COLORS.primary, borderRadius: RADIUS.full, paddingHorizontal: SPACING.lg, paddingVertical: SPACING.sm + 2, marginTop: SPACING.lg },
  failBtnTxt: { color: COLORS.white, fontSize: FONTS.sizes.sm, fontWeight: '700' },

  offline:    { flexDirection: 'row', alignItems: 'center', gap: 8, marginHorizontal: SPACING.md, marginTop: SPACING.md, backgroundColor: '#fef3c7', borderRadius: RADIUS.md, paddingHorizontal: 12, paddingVertical: 9 },
  offlineTxt: { flex: 1, color: '#92400e', fontSize: 12, fontWeight: '600' },

  // Needs-your-response card
  alertCard:   { marginHorizontal: SPACING.md, marginTop: SPACING.md, backgroundColor: '#fffbeb', borderRadius: 18, borderWidth: 1, borderColor: '#fde68a', padding: SPACING.md, ...SHADOW },
  alertHead:   { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 8 },
  alertIcon:   { width: 36, height: 36, borderRadius: 18, backgroundColor: '#fde68a', justifyContent: 'center', alignItems: 'center' },
  alertTitle:  { fontSize: FONTS.sizes.sm, fontWeight: '800', color: '#78350f' },
  alertSub:    { fontSize: 11, color: '#a16207', marginTop: 1 },
  reqRow:      { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: '#fff', borderRadius: 12, paddingHorizontal: 12, paddingVertical: 9, marginTop: 7, borderWidth: 1, borderColor: '#fef3c7' },
  reqName:     { fontSize: FONTS.sizes.sm, fontWeight: '700', color: COLORS.text },
  reqSub:      { fontSize: 11.5, color: COLORS.textMuted, marginTop: 1 },
  leftPill:    { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: '#fef3c7', borderRadius: RADIUS.full, paddingHorizontal: 8, paddingVertical: 4 },
  leftPillUrgent: { backgroundColor: '#fee2e2' },
  leftTxt:     { fontSize: 10.5, fontWeight: '800', color: '#92400e' },
  more:        { fontSize: 11.5, color: '#a16207', fontWeight: '700', marginTop: 8, marginLeft: 4 },
  alertBtn:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, backgroundColor: '#d97706', borderRadius: RADIUS.lg, paddingVertical: 11, marginTop: 12 },
  newCard:  { marginHorizontal: SPACING.md, marginTop: SPACING.md, borderRadius: 16, overflow: 'hidden', ...SHADOW },
  newGrad:  { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14 },
  newIcon:  { width: 40, height: 40, borderRadius: 20, backgroundColor: 'rgba(255,255,255,0.22)', justifyContent: 'center', alignItems: 'center' },
  newTitle: { color: '#fff', fontWeight: '800', fontSize: 14 },
  newSub:   { color: 'rgba(255,255,255,0.9)', fontSize: 12, marginTop: 2 },
  alertBtnTxt: { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.sm },

  legacyBanner: { flexDirection: 'row', alignItems: 'center', gap: 10, marginHorizontal: SPACING.md, marginTop: SPACING.md, backgroundColor: COLORS.warmWhite, borderWidth: 1, borderColor: COLORS.primary + '40', borderRadius: RADIUS.lg, padding: SPACING.md },
  legacyTxt:    { flex: 1, fontSize: FONTS.sizes.sm, color: COLORS.primary, fontWeight: '500' },

  // Earnings card
  earnCard:  { marginHorizontal: SPACING.md, marginTop: SPACING.md, backgroundColor: COLORS.white, borderRadius: 18, padding: SPACING.md, borderWidth: 1, borderColor: '#fbd5d0', ...SHADOW },
  earnTop:   { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start' },
  earnLabel: { fontSize: 10, fontWeight: '800', letterSpacing: 0.7, color: COLORS.textMuted },
  earnValue: { fontSize: 26, fontWeight: '900', color: '#c73e2f', marginTop: 2, letterSpacing: -0.5 },
  earnGo:    { flexDirection: 'row', alignItems: 'center', gap: 2, backgroundColor: '#fde8e5', borderRadius: RADIUS.full, paddingHorizontal: 10, paddingVertical: 5 },
  earnGoTxt: { fontSize: 11, fontWeight: '800', color: '#c73e2f' },
  earnBar:   { flexDirection: 'row', height: 7, borderRadius: 99, overflow: 'hidden', backgroundColor: '#eef2f1', marginTop: 12, marginBottom: 8 },
  earnLegend:     { flexDirection: 'row', flexWrap: 'wrap', gap: 14 },
  earnLegendItem: { flexDirection: 'row', alignItems: 'center' },
  earnLegendTxt:  { fontSize: 11.5, color: '#64748b' },
  earnLegendB:    { fontWeight: '800', color: COLORS.text },
  earnEmpty:      { fontSize: 12, color: COLORS.textMuted, marginTop: 8 },
  dot:            { width: 7, height: 7, borderRadius: 4, marginRight: 5 },

  // Section
  section:      { paddingHorizontal: SPACING.md, marginTop: SPACING.lg },
  sectionTitle: { fontSize: FONTS.sizes.md, fontWeight: '800', color: COLORS.text, marginBottom: SPACING.md, letterSpacing: -0.3 },

  // Quick actions
  actionsGrid:    { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  actionTile:     { backgroundColor: COLORS.white, borderRadius: RADIUS.lg, paddingVertical: 12, paddingHorizontal: 4, alignItems: 'center', gap: 7, ...SHADOW },
  actionIconWrap: { width: 44, height: 44, borderRadius: 22, justifyContent: 'center', alignItems: 'center' },
  actionLabel:    { fontSize: 10.5, fontWeight: '700', color: COLORS.text, textAlign: 'center' },
  tileBadge:      { position: 'absolute', top: -4, right: -4, backgroundColor: ALERT, borderRadius: 99, minWidth: 17, height: 17, justifyContent: 'center', alignItems: 'center', paddingHorizontal: 3, borderWidth: 1.5, borderColor: '#fff' },
  tileBadgeTxt:   { color: '#fff', fontSize: 9, fontWeight: '800' },

  // Overview cards
  cardRow:      { flexDirection: 'row', gap: 10 },
  perfCard:     { flex: 1, backgroundColor: COLORS.white, borderRadius: RADIUS.lg, padding: SPACING.md, alignItems: 'center', borderTopWidth: 3, ...SHADOW },
  perfIconWrap: { width: 42, height: 42, borderRadius: 21, justifyContent: 'center', alignItems: 'center', marginBottom: 6 },
  perfValue:    { fontSize: FONTS.sizes.xl, fontWeight: '800', color: COLORS.text },
  perfLabel:    { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, fontWeight: '600', textAlign: 'center', marginTop: 2 },
  perfDivider:  { width: '100%', height: 1, backgroundColor: COLORS.border, marginVertical: 8 },
  perfSub:      { fontSize: 10, color: COLORS.textMuted, textAlign: 'center', fontWeight: '500' },

  // Empty state
  emptyState:    { margin: SPACING.md, marginTop: SPACING.lg, backgroundColor: COLORS.white, borderRadius: RADIUS.xl, padding: SPACING.xl, alignItems: 'center', ...SHADOW },
  emptyIconWrap: { width: 72, height: 72, borderRadius: 36, backgroundColor: COLORS.sand, justifyContent: 'center', alignItems: 'center', marginBottom: SPACING.md },
  emptyTitle:    { fontSize: FONTS.sizes.md, fontWeight: '800', color: COLORS.text, marginBottom: 6 },
  emptySub:      { fontSize: FONTS.sizes.sm, color: COLORS.textMuted, textAlign: 'center', lineHeight: 20, marginBottom: SPACING.lg },
  emptyBtn:      { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: COLORS.primary, borderRadius: RADIUS.full, paddingHorizontal: SPACING.lg, paddingVertical: SPACING.sm + 2 },
  emptyBtnText:  { color: COLORS.white, fontSize: FONTS.sizes.sm, fontWeight: '700' },

  // Toast
  toastWrap:  { position: 'absolute', left: SPACING.md, right: SPACING.md, zIndex: 50 },
  toast:      { flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: '#1f2937', borderRadius: 16, paddingHorizontal: 12, paddingVertical: 11, shadowColor: '#000', shadowOpacity: 0.3, shadowRadius: 10, shadowOffset: { width: 0, height: 4 }, elevation: 10 },
  toastIcon:  { width: 34, height: 34, borderRadius: 17, backgroundColor: '#f59e0b', justifyContent: 'center', alignItems: 'center' },
  toastTitle: { color: '#fff', fontWeight: '800', fontSize: 13 },
  toastText:  { color: 'rgba(255,255,255,0.8)', fontSize: 12, marginTop: 1 },

  // Notifications modal
  modalOverlay:  { flex: 1, backgroundColor: 'rgba(45,31,28,0.55)', justifyContent: 'flex-end' },
  modalCard:     { backgroundColor: COLORS.warmWhite, borderTopLeftRadius: RADIUS.xl, borderTopRightRadius: RADIUS.xl, padding: SPACING.lg, paddingBottom: 32, maxHeight: '80%' },
  modalHandle:   { width: 36, height: 4, borderRadius: 2, backgroundColor: COLORS.border, alignSelf: 'center', marginBottom: SPACING.md },
  modalHeader:   { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: SPACING.md },
  modalTitle:    { fontSize: FONTS.sizes.lg, fontWeight: '800', color: COLORS.text },
  modalSubtitle: { fontSize: FONTS.sizes.xs, color: '#b45309', fontWeight: '700', marginTop: 2 },
  modalCloseBtn: { width: 32, height: 32, borderRadius: 16, backgroundColor: COLORS.sand, justifyContent: 'center', alignItems: 'center' },
  modalCta:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, backgroundColor: '#d97706', borderRadius: RADIUS.lg, paddingVertical: 12, marginTop: 8 },
  modalCtaTxt:   { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.sm },

  notifItem:         { flexDirection: 'row', alignItems: 'flex-start', gap: 12, paddingVertical: 12, paddingHorizontal: 4, borderBottomWidth: 1, borderBottomColor: COLORS.border },
  notifItemUnread:   { backgroundColor: '#f59e0b0d', borderRadius: 12, paddingHorizontal: 8 },
  notifIconWrap:     { width: 40, height: 40, borderRadius: 20, justifyContent: 'center', alignItems: 'center', flexShrink: 0 },
  notifContent:      { flex: 1 },
  notifTitle:        { fontSize: FONTS.sizes.sm, fontWeight: '700', color: COLORS.text, marginBottom: 2 },
  notifMessage:      { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, lineHeight: 18 },
  notifMetaRow:      { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 5, gap: 8 },
  notifTime:         { fontSize: 10, color: COLORS.textMuted, fontWeight: '500', flexShrink: 1 },
  notifLeft:         { fontSize: 10.5, color: '#b45309', fontWeight: '800' },
  unreadDot:         { width: 8, height: 8, borderRadius: 4, backgroundColor: ALERT, marginTop: 6, flexShrink: 0 },

  notifEmpty:         { alignItems: 'center', paddingVertical: 40 },
  notifEmptyIconWrap: { width: 72, height: 72, borderRadius: 36, backgroundColor: '#dcfce7', justifyContent: 'center', alignItems: 'center', marginBottom: SPACING.md },
  notifEmptyText:     { fontSize: FONTS.sizes.md, fontWeight: '700', color: COLORS.text, marginBottom: 6 },
  notifEmptySubtext:  { fontSize: FONTS.sizes.sm, color: COLORS.textMuted, textAlign: 'center', lineHeight: 20, paddingHorizontal: SPACING.lg },
});