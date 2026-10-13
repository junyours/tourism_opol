import React, { useState, useEffect, useCallback, useRef, useMemo } from 'react';
import {
  View, Text, StyleSheet, ScrollView, TouchableOpacity,
  ActivityIndicator, RefreshControl, Modal, FlatList, Alert,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useFocusEffect } from 'expo-router';
import { useAuthStore } from '../../../stores/authStore';
import { notificationsApi } from '../../../services/api';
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

// ── "New" — what THIS guide has to do next ───────────────────────────────────
// The very same rule (and name) as the "New" filter in the Bookings tab, so the banner, the New
// number and the list below always agree with what "See All" opens:
//   • answer   — a custom tour REQUEST still waiting for the guide's yes / no
//                (the server sends the guide's OWN decision as `status`)
//   • complete — a PAID tour whose last day has arrived (or passed) and isn't completed yet
// A booking that was just paid and is still in the future needs nothing yet (it is under "Paid").
const isRequest = (b: any) => b.booking_type === 'custom' && b.status === 'pending';
// The server only lets a tour be completed once it has been PAID and its LAST day has arrived
// (a multi-day custom tour runs until its end_date; a package has no end_date) — so that is the rule here.
const isDueToComplete = (b: any) => {
  if (b.status !== 'paid') return false;
  const last = ymd(b.end_date) || ymd(b.booking_date);
  return !!last && last <= localToday();
};
const needsAction = (b: any) => isRequest(b) || isDueToComplete(b);

// The server sends dates as full timestamps ("2026-07-11T00:00:00.000000Z"), so dates are
// compared by their first 10 characters (YYYY-MM-DD), and "today" is the phone's LOCAL date.
const ymd = (v?: string | null) => (v ? String(v).slice(0, 10) : '');
const localToday = () => {
  const d = new Date(); const pad = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
};
const activityMs = (b: any) => Math.max(new Date(b.created_at ?? 0).getTime(), new Date(b.updated_at ?? 0).getTime());
const peso = (n: number) => `₱${Number(n ?? 0).toLocaleString('en-PH', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 })}`;
const POLL_MS = 30000;   // how often the home quietly checks for new bookings while it is in front


// Formats an ISO date/timestamp (e.g. "2026-07-11T00:00:00.000000Z") into
// a short readable form like "Jul 11". Falls back to the raw string if it
// isn't a parseable date, so it never renders blank.
// "Oct 7 – Nov 28" for a tour that spans several days (null for a one-day tour).
function tourRange(b: any): string | null {
  const start = ymd(b.booking_date), end = ymd(b.end_date);
  return start && end && end > start ? `${formatTourDate(start)} – ${formatTourDate(end)}` : null;
}

function formatTourDate(dateStr?: string | null): string {
  if (!dateStr) return '—';
  const d = new Date(dateStr);
  if (isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('en-PH', { month: 'short', day: 'numeric' });
}

// Notification time, e.g. "Oct 7, 11:05 PM". Accepts "2026-10-07 23:05:00"
// (no timezone, as the database stores it) as well as ISO strings.
function formatNotifTime(raw?: string | null): string {
  if (!raw) return '';
  const s = String(raw);
  const d = new Date(/[zZ]|[+-]\d{2}:?\d{2}$/.test(s) ? s : s.replace(' ', 'T'));
  if (isNaN(d.getTime())) return s;
  return d.toLocaleString('en-PH', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', hour12: true });
}

// ── Status Badge ──────────────────────────────────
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
    reassigned: { color: T.coral,   bg: '#fef2f2', icon: 'swap-horizontal' },
  };
  const c = cfg[status] ?? { color: T.ink3, bg: '#f4f4f5', icon: 'help-circle-outline' };
  return (
    <View style={[sb.wrap, { backgroundColor: c.bg }]}>
      <Ionicons name={c.icon as any} size={11} color={c.color} />
      <Text style={[sb.txt, { color: c.color }]}>
        {status.charAt(0).toUpperCase() + status.slice(1)}
      </Text>
    </View>
  );
}
const sb = StyleSheet.create({
  wrap: { flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 9, paddingVertical: 3, borderRadius: 999 },
  txt:  { fontSize: 11, fontWeight: '700' },
});

// ── Main Guide Home Screen ────────────────────────
export default function GuideHomeScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const { user } = useAuthStore();

  const [bookings, setBookings]     = useState<any[]>([]);
  const [earnings, setEarnings]     = useState<any>(null);
  const [loading, setLoading]       = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [notifModal, setNotifModal] = useState(false);
  const [notifs, setNotifs]         = useState<any[]>([]);
  // Derived from the list, so it can never disagree with it.
  const hasUnread = useMemo(() => notifs.some((n: any) => !(n.read_at || n.is_read)), [notifs]);
  const [dayKey, setDayKey] = useState(localToday);   // today's date; refreshed whenever the screen comes into view
  const [expandedId, setExpandedId] = useState<string | null>(null);

  const alive = useRef(true);
  const busy  = useRef(false);   // one full load at a time
  const bkSig = useRef('');      // what the bookings looked like last time — an unchanged answer redraws nothing
  const ntSig = useRef('');
  useEffect(() => { alive.current = true; return () => { alive.current = false; }; }, []);

  const applyBookings = useCallback((raw: any) => {
    const list = Array.isArray(raw) ? raw : [];
    const sig  = list.map((b: any) => `${b.id}|${b.status}|${b.updated_at ?? ''}|${b.guide_respond_by ?? ''}`).join(',');
    if (sig === bkSig.current) return;
    bkSig.current = sig;
    setBookings(list);
  }, []);

  const load = useCallback(async () => {
    if (busy.current) { if (alive.current) setRefreshing(false); return; }
    busy.current = true;
    try {
      const [bookingsRes, earningsRes] = await Promise.allSettled([
        guideApi.getBookings(),
        guideApi.getEarnings(),   // the guide's real share per month — same numbers as the Earnings screen
      ]);
      if (!alive.current) return;
      if (bookingsRes.status === 'fulfilled') applyBookings(bookingsRes.value.data?.data ?? bookingsRes.value.data ?? []);
      if (earningsRes.status === 'fulfilled') setEarnings(earningsRes.value.data);
    } catch {}
    finally {
      busy.current = false;
      if (alive.current) { setLoading(false); setRefreshing(false); }
    }
  }, [applyBookings]);

  const loadNotifs = useCallback(async () => {
    try {
      const res  = await notificationsApi.list();
      const raw  = res.data.data ?? res.data ?? [];
      const list = Array.isArray(raw) ? raw : [];
      const sig  = list.map((n: any) => `${n.id}|${n.read_at ?? n.is_read ?? ''}`).join(',');
      if (!alive.current || sig === ntSig.current) return;
      ntSig.current = sig;
      setNotifs(list);
    } catch {}
  }, []);

  // A booking you just answered must leave "New" the moment you are back here, so this reloads every
  // time the screen comes into view, then quietly checks again every 30 seconds while it is in front.
  const quietRefresh = useCallback(async () => {
    if (busy.current) return;
    try {
      const res = await guideApi.getBookings();
      if (alive.current) applyBookings(res.data?.data ?? res.data ?? []);
    } catch {}
    loadNotifs();
  }, [applyBookings, loadNotifs]);

  useFocusEffect(useCallback(() => {
    setDayKey(localToday());
    load();
    loadNotifs();
    const t = setInterval(quietRefresh, POLL_MS);
    return () => clearInterval(t);
  }, [load, loadNotifs, quietRefresh]));

  const openNotifs = async () => {
    await loadNotifs();
    setNotifModal(true);
  };

  const markNotifRead = async (item: any) => {
    if (item.read_at || item.is_read) return;
    try {
      await notificationsApi.markRead(item.id);
    } catch {}
    setNotifs(prev => prev.map(n => (n.id === item.id ? { ...n, is_read: 1, read_at: new Date().toISOString() } : n)));
  };

  const viewNotifBooking = (item: any) => {
    if (!item.related_id) return;
    setNotifModal(false);
    const booking = bookings.find(b => b.id === item.related_id);
    if (booking) {
      router.push({
        pathname: `/(guide)/bookings/${item.related_id}` as any,
        params: { booking: JSON.stringify(booking) },
      });
    } else {
      router.push(`/(guide)/bookings/${item.related_id}` as any);
    }
  };

  const deleteOneNotif = (id: string) => {
    Alert.alert('Delete', 'Delete this notification?', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Delete', style: 'destructive',
        onPress: async () => {
          try {
            await notificationsApi.delete(id);
            setNotifs(prev => prev.filter(n => n.id !== id));
            if (expandedId === id) setExpandedId(null);
          } catch { Alert.alert('Error', 'Could not delete notification'); }
        },
      },
    ]);
  };

  const deleteAllNotifs = () => {
    if (notifs.length === 0) return;
    Alert.alert(
      'Delete all notifications?',
      'This cannot be undone.',
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: 'Delete All',
          style: 'destructive',
          onPress: async () => {
            try {
              await notificationsApi.deleteAll();
            } catch {}
            setNotifs([]);
          },
        },
      ],
    );
  };

  const openDetail = (booking: any) => {
    router.push({
      pathname: `/(guide)/bookings/${booking.id}` as any,
      params: { booking: JSON.stringify(booking) },
    });
  };

  const firstName = user?.full_name?.split(' ')[0] ?? 'Guide';

  // Opens the Bookings tab on its "New" filter (a fresh `t` makes it jump there even if another tab was open).
  const openNew = () => router.push({ pathname: '/(guide)/bookings', params: { tab: 'paid', t: String(Date.now()) } } as any);

  // "New" = what needs this guide's action — the same rule as the Bookings tab's New filter, most
  // recently active first, so this preview matches what "See All" opens.
  // Worked out once per change of bookings (or of the day), not on every redraw.
  const needsActionList = useMemo(
    () => bookings.filter(needsAction).sort((a, b) => activityMs(b) - activityMs(a)),
    [bookings, dayKey],
  );
  const newCount        = needsActionList.length;
  const requestCount    = needsActionList.filter(isRequest).length;

  // The soonest 12-hour deadline among the requests still waiting for this guide
  const soonest = needsActionList.filter(isRequest).map(b => b.guide_respond_by).filter(Boolean)
    .map((x: string) => new Date(x).getTime()).sort((a: number, b: number) => a - b)[0];
  const leftMs   = soonest ? soonest - Date.now() : null;
  const leftText = leftMs == null ? null : leftMs <= 0 ? 'Time is up' : `${Math.floor(leftMs / 3600000)}h ${Math.floor((leftMs % 3600000) / 60000)}m`;
  let bannerSub = 'Tap to review';
  if (requestCount > 0 && leftText)              bannerSub = leftText === 'Time is up' ? 'Time is up — tap to review' : `Respond within ${leftText} — tap to review`;
  else if (requestCount > 0 && requestCount === newCount) bannerSub = 'Tap to review — accept or decline';
  else if (requestCount === 0)                   bannerSub = 'Tap to review — mark completed tours';

  // Today's tours: confirmed (paid) or finished tours whose dates include today — a multi-day tour
  // shows on every day of the trip. Cancelled / declined / unanswered bookings are not on the schedule.
  const today = dayKey;
  const todayList = useMemo(() => bookings
    .filter(b => ['paid', 'completed'].includes(b.status) && ymd(b.booking_date) <= today && today <= (ymd(b.end_date) || ymd(b.booking_date)))
    .sort((a, b) => String(a.start_time ?? '').localeCompare(String(b.start_time ?? ''))), [bookings, today]);

  const thisMonth = today.slice(0, 7);
  const completedThisMonth = useMemo(() => bookings
    .filter(b => b.status === 'completed' && ymd(b.booking_date).slice(0, 7) === thisMonth)
    .sort((a, b) => ymd(b.booking_date).localeCompare(ymd(a.booking_date))), [bookings, thisMonth]);

  // What the guide has earned THIS month (by payment month) — the same figure as the Earnings screen.
  const earnedThisMonth = Number((earnings?.months ?? []).find((m: any) => m.month === thisMonth)?.sub_total ?? 0);

  const doneCount = completedThisMonth.length;

  if (loading) return (
    <View style={s.center}>
      <ActivityIndicator size="large" color={T.coral} />
    </View>
  );

  return (
    <View style={{ flex: 1 }}>
      <ScrollView
        style={s.container}
        showsVerticalScrollIndicator={false}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => { setRefreshing(true); load(); loadNotifs(); }}
            tintColor={T.coral}
          />
        }
      >
        {/* ── Header ── */}
        <LinearGradient
          colors={['#7a1a1a', '#c73e2f']}
          style={[s.header, { paddingTop: insets.top + 12 }]}
        >
          <View style={s.headerTop}>
            <View style={s.headerTextCol}>
              <Text style={s.greeting} numberOfLines={1}>Good {getTimeOfDay()}, {firstName}!</Text>
              <Text style={s.headerSub}>Tour Guide Dashboard</Text>
            </View>
            <TouchableOpacity style={s.bellBtn} onPress={openNotifs}>
              <Ionicons name="notifications-outline" size={22} color={T.white} />
              {hasUnread && <View style={s.redDot} />}
            </TouchableOpacity>
          </View>

          <View style={s.statsRow}>
            {[
              { label: 'New',       value: newCount,        icon: 'calendar-outline',  color: '#fbbf24' },
              { label: 'Today',     value: todayList.length, icon: 'today-outline',    color: '#34d399' },
              { label: 'Done',      value: doneCount,        icon: 'trophy-outline',   color: '#a78bfa' },
              { label: 'This Month', value: peso(earnedThisMonth), icon: 'cash-outline', color: 'rgba(255,255,255,0.85)' },
            ].map(st => (
              <View key={st.label} style={s.statPill}>
                <Ionicons name={st.icon as any} size={14} color={st.color} />
                <Text style={s.statValue} numberOfLines={1}>{st.value}</Text>
                <Text style={s.statLabel}>{st.label}</Text>
              </View>
            ))}
          </View>
        </LinearGradient>

        <View style={s.body}>

          {newCount > 0 && (
            <TouchableOpacity
              style={s.alertCard}
              onPress={openNew}
              activeOpacity={0.88}
            >
              <LinearGradient colors={[T.coral, T.coralDk]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={s.alertGrad}>
                <View style={s.alertIcon}>
                  <Ionicons name="calendar-outline" size={22} color={T.white} />
                </View>
                <View style={{ flex: 1 }}>
                  <Text style={s.alertTitle}>
                    {newCount} New {newCount === 1 ? 'Booking' : 'Bookings'} Waiting!
                  </Text>
                  <Text style={s.alertSub}>{bannerSub}</Text>
                </View>
                <Ionicons name="arrow-forward" size={18} color="rgba(255,255,255,0.8)" />
              </LinearGradient>
            </TouchableOpacity>
          )}

          <View style={s.sectionHead}>
            <Text style={s.sectionTitle}>📅 Today's Schedule</Text>
            <TouchableOpacity onPress={() => router.push('/(guide)/schedule' as any)}>
              <Text style={s.seeAll}>See All</Text>
            </TouchableOpacity>
          </View>

          {todayList.length === 0 ? (
            <View style={s.emptyCard}>
              <Ionicons name="calendar-outline" size={36} color={T.ink3} />
              <Text style={s.emptyTitle}>No tours today</Text>
              <Text style={s.emptySub}>Enjoy your day or check upcoming bookings!</Text>
            </View>
          ) : (
            todayList.map(booking => (
              <TouchableOpacity
                key={booking.id}
                style={s.bookingCard}
                onPress={() => openDetail(booking)}
                activeOpacity={0.88}
              >
                <View style={s.bookingLeft}>
                  <Text style={s.bookingTime}>{booking.start_time ?? 'All day'}</Text>
                  <Text style={s.bookingTypeIcon}>{booking.booking_type === 'package' ? '📦' : booking.booking_type === 'custom' ? '🗺️' : '🔧'}</Text>
                </View>
                <View style={s.bookingRight}>
                  <View style={s.bookingHeader}>
                    <Text style={s.bookingName} numberOfLines={1}>{booking.label ?? 'Booking'}</Text>
                    <StatusBadge status={booking.status} />
                  </View>
                  <Text style={s.bookingMeta}>
                    <Ionicons name="people-outline" size={11} color={T.ink3} /> {booking.group_size} pax
                    {tourRange(booking) ? `  ·  ${tourRange(booking)}` : ''}
                    {booking.meeting_point ? `  ·  📍 ${booking.meeting_point}` : ''}
                  </Text>
                </View>
              </TouchableOpacity>
            ))
          )}

          {/* ── Needs Your Action — top 3, latest submission first ──
              NEW section: previously the only way to see WHICH bookings
              needed an accept/decline decision was the alert banner above
              (count only, no list) or digging into the Bookings tab. This
              gives an at-a-glance preview, matching the same list-card
              style already used for "Completed This Month" below, with
              the same "See All" pattern routing to the pre-filtered New
              tab (sorted the same way there too). */}
          <View style={[s.sectionHead, { marginTop: 12 }]}>
            <Text style={s.sectionTitle}>🔔 Needs Your Action</Text>
            <TouchableOpacity onPress={openNew}>
              <Text style={s.seeAll}>See All</Text>
            </TouchableOpacity>
          </View>

          {needsActionList.length === 0 ? (
            <View style={s.emptyCard}>
              <Ionicons name="checkmark-done-circle-outline" size={36} color={T.ink3} />
              <Text style={s.emptyTitle}>All caught up!</Text>
              <Text style={s.emptySub}>Nothing needs your action right now.</Text>
            </View>
          ) : (
            needsActionList.slice(0, 3).map(booking => (
              <TouchableOpacity
                key={booking.id}
                style={s.listCard}
                onPress={() => openDetail(booking)}
                activeOpacity={0.85}
              >
                <View style={s.listCardLeft}>
                  <View style={[s.listIcon, { backgroundColor: isRequest(booking) ? '#fef3c7' : '#ffedd5' }]}>
                    <Ionicons name={(isRequest(booking) ? 'time-outline' : 'checkmark-done-outline') as any} size={16} color={isRequest(booking) ? T.warning : '#c2410c'} />
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text style={s.listName} numberOfLines={1}>{booking.label ?? '—'}</Text>
                    <Text style={s.listDate}>{formatTourDate(booking.booking_date)} · {booking.group_size} pax</Text>
                    <Text style={[s.listDate, { color: isRequest(booking) ? '#b45309' : '#c2410c', fontWeight: '700' }]}>
                      {isRequest(booking) ? 'Needs your answer' : 'Ready to mark completed'}
                    </Text>
                  </View>
                </View>
                <View style={{ alignItems: 'flex-end', gap: 4 }}>
                  <StatusBadge status={booking.status} />
                  <Text style={s.listPrice}>₱{parseFloat(booking.total_price ?? 0).toLocaleString()}</Text>
                </View>
              </TouchableOpacity>
            ))
          )}

          <View style={[s.sectionHead, { marginTop: 12 }]}>
            <Text style={s.sectionTitle}>✅ Completed This Month</Text>
            <TouchableOpacity onPress={() => router.push('/(guide)/bookings?tab=completed' as any)}>
              <Text style={s.seeAll}>See All</Text>
            </TouchableOpacity>
          </View>

          {completedThisMonth.length === 0 ? (
            <View style={s.emptyCard}>
              <Ionicons name="trophy-outline" size={36} color={T.ink3} />
              <Text style={s.emptyTitle}>No completed tours yet</Text>
              <Text style={s.emptySub}>Tours you finish this month will show up here.</Text>
            </View>
          ) : (
            // Trimmed from 6 to 3 — this is meant as a quick preview, not
            // a full list; "See All" already exists for the complete view.
            completedThisMonth.slice(0, 3).map(booking => (
              <TouchableOpacity
                key={booking.id}
                style={s.listCard}
                onPress={() => openDetail(booking)}
                activeOpacity={0.85}
              >
                <View style={s.listCardLeft}>
                  <View style={[s.listIcon, { backgroundColor: '#f3e8ff' }]}>
                    <Ionicons name="trophy-outline" size={16} color="#7c3aed" />
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text style={s.listName} numberOfLines={1}>{booking.label ?? '—'}</Text>
                    <Text style={s.listDate}>{formatTourDate(booking.booking_date)} · {booking.group_size} pax</Text>
                  </View>
                </View>
                <View style={{ alignItems: 'flex-end', gap: 4 }}>
                  <StatusBadge status={booking.status} />
                  <Text style={s.listPrice}>₱{parseFloat(booking.total_price ?? 0).toLocaleString()}</Text>
                </View>
              </TouchableOpacity>
            ))
          )}

          <View style={{ height: 32 }} />
        </View>
      </ScrollView>

      {/* ── Notification Modal ── */}
      <Modal visible={notifModal} transparent animationType="slide">
        <View style={s.modalOverlay}>
          <View style={s.modalCard}>
            <View style={s.modalHeader}>
              <Text style={s.modalTitle}>Notifications</Text>
              <View style={s.modalHeaderRight}>
                {notifs.length > 0 && (
                  <TouchableOpacity onPress={deleteAllNotifs} hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}>
                    <Text style={s.deleteAllTxt}>Delete All</Text>
                  </TouchableOpacity>
                )}
                <TouchableOpacity onPress={() => setNotifModal(false)}>
                  <Ionicons name="close" size={22} color={T.ink} />
                </TouchableOpacity>
              </View>
            </View>

            {notifs.length === 0 ? (
              <View style={s.notifEmpty}>
                <Ionicons name="notifications-off-outline" size={48} color={T.ink3} />
                <Text style={s.notifEmptyTxt}>No notifications yet</Text>
              </View>
            ) : (
              <FlatList
                data={notifs}
                keyExtractor={item => item.id}
                contentContainerStyle={{ paddingBottom: 20 }}
                initialNumToRender={8}
                windowSize={5}
                renderItem={({ item }) => {
                  const isUnread  = !(item.read_at || item.is_read);
                  const isBooking = item.type === 'booking';
                  return (
                    <TouchableOpacity
                      style={[s.notifItem, isUnread && s.notifItemUnread]}
                      onPress={() => { markNotifRead(item); if (isBooking && item.related_id) viewNotifBooking(item); else setExpandedId(expandedId === item.id ? null : item.id); }}
                      activeOpacity={0.7}
                    >
                      <View style={[s.notifIcon, { backgroundColor: isBooking ? T.coral + '18' : T.sand }]}>
                        <Ionicons
                          name={isBooking ? 'calendar-outline' : 'notifications-outline'}
                          size={18}
                          color={isBooking ? T.coral : T.ink3}
                        />
                      </View>
                      <View style={{ flex: 1 }}>
                        <Text style={s.notifTitle}>{item.title ?? 'Notification'}</Text>
                        <Text style={s.notifBody} numberOfLines={isBooking || expandedId === item.id ? undefined : 2}>{item.body ?? item.message ?? ''}</Text>
                        <Text style={s.notifTime}>
                          {formatNotifTime(item.created_at)}
                        </Text>
                      </View>
                      {isUnread && <View style={s.unreadDot} />}
                      <TouchableOpacity onPress={() => deleteOneNotif(item.id)} style={{ padding: 4 }}>
                        <Ionicons name="close-outline" size={20} color={T.ink3} />
                      </TouchableOpacity>
                    </TouchableOpacity>
                  );
                }}
              />
            )}
          </View>
        </View>
      </Modal>
    </View>
  );
}

function getTimeOfDay() {
  const h = new Date().getHours();
  if (h < 12) return 'morning';
  if (h < 17) return 'afternoon';
  return 'evening';
}

const s = StyleSheet.create({
  container:       { flex: 1, backgroundColor: T.bg },
  center:          { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:          { paddingHorizontal: 20, paddingBottom: 20 },
  headerTop:       { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: 16 },
  headerTextCol:   { flex: 1, marginRight: 12 },
  greeting:        { fontSize: 20, fontWeight: '800', color: T.white },
  headerSub:       { fontSize: 12, color: 'rgba(255,255,255,0.65)', marginTop: 2 },
  bellBtn:         { width: 40, height: 40, borderRadius: 20, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center', flexShrink: 0 },
  redDot:          { position: 'absolute', top: 4, right: 4, width: 10, height: 10, borderRadius: 5, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.coral },
  statsRow:        { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.15)', borderRadius: 14, padding: 10 },
  statPill:        { flex: 1, alignItems: 'center', gap: 3 },
  statValue:       { fontSize: 14, fontWeight: '800', color: T.white },
  statLabel:       { fontSize: 10, color: 'rgba(255,255,255,0.65)' },
  body:            { padding: 16 },
  alertCard:       { borderRadius: 14, overflow: 'hidden', marginBottom: 16 },
  alertGrad:       { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14 },
  alertIcon:       { width: 40, height: 40, borderRadius: 20, backgroundColor: 'rgba(255,255,255,0.2)', justifyContent: 'center', alignItems: 'center' },
  alertTitle:      { color: T.white, fontWeight: '800', fontSize: 14 },
  alertSub:        { color: 'rgba(255,255,255,0.8)', fontSize: 12, marginTop: 2 },
  sectionHead:     { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 10 },
  sectionTitle:    { fontSize: 15, fontWeight: '700', color: T.ink },
  seeAll:          { color: T.coral, fontSize: 13, fontWeight: '600' },
  emptyCard:       { backgroundColor: T.white, borderRadius: 14, padding: 28, alignItems: 'center', borderWidth: 1, borderColor: T.border, marginBottom: 16 },
  emptyTitle:      { fontSize: 15, fontWeight: '700', color: T.ink, marginTop: 10 },
  emptySub:        { fontSize: 12, color: T.ink3, textAlign: 'center', marginTop: 6, lineHeight: 18 },
  bookingCard:     { flexDirection: 'row', backgroundColor: T.white, borderRadius: 14, padding: 14, marginBottom: 10, borderWidth: 1, borderColor: T.border, gap: 12 },
  bookingLeft:     { alignItems: 'center', width: 54 },
  bookingTime:     { fontSize: 12, fontWeight: '800', color: T.coral, textAlign: 'center' },
  bookingTypeIcon: { fontSize: 20, marginTop: 8, textAlign: 'center' },
  bookingRight:    { flex: 1 },
  bookingHeader:   { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 4 },
  bookingName:     { fontSize: 14, fontWeight: '700', color: T.ink, flex: 1, marginRight: 8 },
  bookingMeta:     { fontSize: 11, color: T.ink3 },
  listCard:        { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', backgroundColor: T.white, borderRadius: 12, padding: 12, marginBottom: 8, borderWidth: 1, borderColor: T.border },
  listCardLeft:    { flexDirection: 'row', alignItems: 'center', gap: 10, flex: 1 },
  listIcon:        { width: 36, height: 36, borderRadius: 10, justifyContent: 'center', alignItems: 'center' },
  listName:        { fontSize: 13, fontWeight: '700', color: T.ink },
  listDate:        { fontSize: 11, color: T.ink3, marginTop: 2 },
  listPrice:       { fontSize: 12, fontWeight: '700', color: T.coral },
  modalOverlay:    { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  modalCard:       { backgroundColor: T.white, borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: 20, paddingBottom: 40, maxHeight: '80%' },
  modalHeader:     { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 16 },
  modalHeaderRight:{ flexDirection: 'row', alignItems: 'center', gap: 16 },
  deleteAllTxt:    { fontSize: 12, fontWeight: '700', color: T.coral },
  modalTitle:      { fontSize: 17, fontWeight: '700', color: T.ink },
  notifEmpty:      { alignItems: 'center', paddingVertical: 40 },
  notifEmptyTxt:   { fontSize: 15, fontWeight: '600', color: T.ink3, marginTop: 12 },
  notifItem:       { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: T.border },
  notifItemUnread: { backgroundColor: T.coral + '08' },
  notifIcon:       { width: 38, height: 38, borderRadius: 19, justifyContent: 'center', alignItems: 'center', flexShrink: 0 },
  notifTitle:      { fontSize: 13, fontWeight: '700', color: T.ink, marginBottom: 2 },
  notifBody:       { fontSize: 12, color: T.ink3, lineHeight: 18 },
  notifTime:       { fontSize: 10, color: T.ink3, marginTop: 4 },
  unreadDot:       { width: 8, height: 8, borderRadius: 4, backgroundColor: T.coral },
  notifViewBtn:    { flexDirection: 'row', alignItems: 'center', gap: 2, paddingLeft: 6 },
  notifViewBtnTxt: { fontSize: 11, fontWeight: '700', color: T.coral },
});