import React, { useState, useEffect, useCallback, useMemo, useRef, memo } from 'react';
import {
  View, Text, StyleSheet, SectionList, TouchableOpacity,
  ActivityIndicator, RefreshControl, Modal, Alert,
  StyleProp, ViewStyle,
} from 'react-native';
import dayjs from 'dayjs';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useFocusEffect } from 'expo-router';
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
    paid:      { color: T.success, bg: '#dcfce7', icon: 'card-outline' },
    accepted:  { color: T.success, bg: '#dcfce7', icon: 'checkmark-circle' },
    completed: { color: T.purple,  bg: '#f3e8ff', icon: 'trophy-outline' },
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

// ── What belongs on the schedule ─────────────────────
// Only PAID tours. A package is paid up front, so an 'accepted' package is a
// paid one too. A CUSTOM tour the guide has only accepted is still waiting for
// the tourist to pay — it holds no dates, and the guide's calendar isn't blocked
// until payment — so it is not scheduled yet.
const isScheduled = (b: any) =>
  b.status === 'paid' || (b.status === 'accepted' && b.booking_type !== 'custom');

// Every calendar day a booking occupies. A custom tour spans several days; a
// package is a single day (no end_date).
function bookingDays(b: any): dayjs.Dayjs[] {
  if (!b.booking_date) return [];
  const start = dayjs(b.booking_date).startOf('day');
  const end   = b.end_date ? dayjs(b.end_date).startOf('day') : start;
  const days: dayjs.Dayjs[] = [];
  for (let d = start; !d.isAfter(end, 'day') && days.length < 31; d = d.add(1, 'day')) {
    days.push(d);
  }
  return days;
}

// One entry per remaining day of each scheduled tour, so a multi-day tour keeps
// showing on every day it is still running (it used to disappear after day 1).
function expandScheduled(bookings: any[], today: dayjs.Dayjs = dayjs().startOf('day')) {
  const out: any[] = [];
  bookings.filter(isScheduled).forEach(b => {
    const days = bookingDays(b);
    days.forEach((d, i) => {
      if (d.isBefore(today, 'day')) return;
      out.push({ ...b, __dayISO: d.format('YYYY-MM-DD'), __dayNumber: i + 1, __totalDays: days.length });
    });
  });
  return out;
}

// Groups the per-day entries into SectionList sections keyed by calendar day.
function groupByDate(entries: any[]) {
  const map = new Map<string, any[]>();

  entries.forEach(e => {
    if (!map.has(e.__dayISO)) map.set(e.__dayISO, []);
    map.get(e.__dayISO)!.push(e);
  });

  const sections = Array.from(map.entries())
    .map(([dayISO, items]) => ({
      dateKey: dayISO,
      dateObj: dayjs(dayISO).toDate(),
      data: items.sort((a, b) => (a.start_time ?? '').localeCompare(b.start_time ?? '')),
    }))
    .sort((a, b) => a.dateObj.getTime() - b.dateObj.getTime());

  return sections;
}

function formatSectionHeader(dateObj: Date) {
  const today = new Date(); today.setHours(0, 0, 0, 0);
  const tomorrow = new Date(today); tomorrow.setDate(today.getDate() + 1);
  const target = new Date(dateObj); target.setHours(0, 0, 0, 0);

  if (target.getTime() === today.getTime()) return 'Today';
  if (target.getTime() === tomorrow.getTime()) return 'Tomorrow';

  return dateObj.toLocaleDateString('en-PH', { weekday: 'long', month: 'long', day: 'numeric' });
}

const WEEKDAY_LABELS = ['S', 'M', 'T', 'W', 'T', 'F', 'S'];

// Builds a 6-row × 7-col grid of dayjs objects (or null for padding cells)
// for the given month.
function buildMonthGrid(monthAnchor: dayjs.Dayjs) {
  const startOfMonth = monthAnchor.startOf('month');
  const endOfMonth   = monthAnchor.endOf('month');
  const startWeekday = startOfMonth.day(); // 0 = Sunday

  const cells: (dayjs.Dayjs | null)[] = [];
  for (let i = 0; i < startWeekday; i++) cells.push(null);
  for (let d = 0; d < endOfMonth.date(); d++) cells.push(startOfMonth.add(d, 'day'));
  while (cells.length % 7 !== 0) cells.push(null);

  const weeks: (dayjs.Dayjs | null)[][] = [];
  for (let i = 0; i < cells.length; i += 7) weeks.push(cells.slice(i, i + 7));
  return weeks;
}

// ── Calendar Modal ─────────────────────────────────
const CalendarModal = memo(function CalendarModal({
  visible,
  onClose,
  bookedDates,
  unavailableDates,
  onToggleDate,
  savingDate,
}: {
  visible: boolean;
  onClose: () => void;
  bookedDates: Set<string>;
  unavailableDates: Set<string>;
  onToggleDate: (dateStr: string) => void;
  savingDate: string | null;
}) {
  const insets = useSafeAreaInsets();
  const [monthAnchor, setMonthAnchor] = useState(() => dayjs().startOf('month'));

  const weeks = useMemo(() => buildMonthGrid(monthAnchor), [monthAnchor]);
  const todayStr = dayjs().format('YYYY-MM-DD');
  const isPastMonth = monthAnchor.isBefore(dayjs().startOf('month'), 'month');

  // Confirms before both blocking AND restoring a date, so the guide
  // never changes their availability by accident.
  const handleDatePress = (dateStr: string, isCurrentlyBlocked: boolean) => {
    const friendlyDate = dayjs(dateStr).format('dddd, MMMM D, YYYY');

    if (isCurrentlyBlocked) {
      Alert.alert(
        'Restore Availability?',
        `You will be marked available again on ${friendlyDate}, and tourists will be able to book you for this date.`,
        [
          { text: 'Cancel', style: 'cancel' },
          { text: 'Confirm', onPress: () => onToggleDate(dateStr) },
        ],
      );
      return;
    }

    Alert.alert(
      'Mark as Unavailable?',
      `You will be marked unavailable on ${friendlyDate}. Tourists won't be able to book you for this date until you make it available again.`,
      [
        { text: 'Cancel', style: 'cancel' },
        { text: 'Confirm', style: 'destructive', onPress: () => onToggleDate(dateStr) },
      ],
    );
  };

  return (
    <Modal visible={visible} transparent animationType="slide">
      <View style={cm.overlay}>
        <View style={[cm.card, { paddingBottom: insets.bottom + 16 }]}>
          <View style={cm.strip} />

          <View style={cm.header}>
            <TouchableOpacity style={cm.closeBtn} onPress={onClose}>
              <Ionicons name="close" size={20} color={T.ink3} />
            </TouchableOpacity>
            <Text style={cm.title}>Manage Availability</Text>
            <Text style={cm.sub}>
              Tap a date to mark it unavailable. Booked dates can't be changed here.
            </Text>
          </View>

          {/* Month nav */}
          <View style={cm.monthNav}>
            <TouchableOpacity
              style={cm.navBtn}
              onPress={() => setMonthAnchor(m => m.subtract(1, 'month'))}
              disabled={isPastMonth}
            >
              <Ionicons name="chevron-back" size={20} color={isPastMonth ? T.border : T.coral} />
            </TouchableOpacity>
            <Text style={cm.monthLabel}>{monthAnchor.format('MMMM YYYY')}</Text>
            <TouchableOpacity
              style={cm.navBtn}
              onPress={() => setMonthAnchor(m => m.add(1, 'month'))}
            >
              <Ionicons name="chevron-forward" size={20} color={T.coral} />
            </TouchableOpacity>
          </View>

          {/* Weekday labels */}
          <View style={cm.weekRow}>
            {WEEKDAY_LABELS.map((w, i) => (
              <Text key={i} style={cm.weekdayTxt}>{w}</Text>
            ))}
          </View>

          {/* Grid */}
          {weeks.map((week, wi) => (
            <View key={wi} style={cm.weekRow}>
              {week.map((day, di) => {
                if (!day) return <View key={di} style={cm.cell} />;

                const dateStr    = day.format('YYYY-MM-DD');
                const isBooked   = bookedDates.has(dateStr);
                const isBlocked  = unavailableDates.has(dateStr);
                const isPast     = day.isBefore(dayjs(), 'day');
                const isToday    = dateStr === todayStr;
                const isSaving   = savingDate === dateStr;
                const disabled   = isBooked || isPast || isSaving;

                let cellStyle: StyleProp<ViewStyle>[] = [cm.cell, cm.dayCell];
                let txtStyle: any = cm.dayTxt;
                if (isPast)          { cellStyle.push(cm.dayPast); txtStyle = cm.dayTxtPast; }
                if (isBooked)        { cellStyle.push(cm.dayBooked); txtStyle = cm.dayTxtOnColor; }
                else if (isBlocked)  { cellStyle.push(cm.dayBlocked); txtStyle = cm.dayTxtOnColor; }
                if (isToday && !isBooked && !isBlocked) cellStyle.push(cm.dayToday);

                return (
                  <TouchableOpacity
                    key={di}
                    style={cellStyle}
                    disabled={disabled}
                    onPress={() => handleDatePress(dateStr, isBlocked)}
                    activeOpacity={0.7}
                  >
                    {isSaving
                      ? <ActivityIndicator size="small" color={T.coral} />
                      : <Text style={txtStyle}>{day.date()}</Text>
                    }
                  </TouchableOpacity>
                );
              })}
            </View>
          ))}

          {/* Legend */}
          <View style={cm.legend}>
            <View style={cm.legendItem}>
              <View style={[cm.legendDot, { backgroundColor: T.success }]} />
              <Text style={cm.legendTxt}>Booked</Text>
            </View>
            <View style={cm.legendItem}>
              <View style={[cm.legendDot, { backgroundColor: T.ink3 }]} />
              <Text style={cm.legendTxt}>Unavailable</Text>
            </View>
            <View style={cm.legendItem}>
              <View style={[cm.legendDot, { backgroundColor: T.white, borderWidth: 1.5, borderColor: T.border }]} />
              <Text style={cm.legendTxt}>Available</Text>
            </View>
          </View>
        </View>
      </View>
    </Modal>
  );
});

const cm = StyleSheet.create({
  overlay:       { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  card:          { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, paddingHorizontal: 20, overflow: 'hidden' },
  strip:         { height: 4, backgroundColor: T.coral, width: 40, borderRadius: 2, alignSelf: 'center', marginTop: 10, marginBottom: 4 },
  header:        { alignItems: 'center', paddingTop: 10, paddingBottom: 14 },
  closeBtn:      { position: 'absolute', top: 4, right: 0, width: 32, height: 32, borderRadius: 16, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  title:         { fontSize: 18, fontWeight: '800', color: T.ink },
  sub:           { fontSize: 12, color: T.ink3, textAlign: 'center', marginTop: 4, lineHeight: 17, paddingHorizontal: 20 },
  monthNav:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 12 },
  navBtn:        { width: 36, height: 36, borderRadius: 18, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  monthLabel:    { fontSize: 15, fontWeight: '800', color: T.ink },
  weekRow:       { flexDirection: 'row', justifyContent: 'space-between', marginBottom: 4 },
  weekdayTxt:    { flex: 1, textAlign: 'center', fontSize: 11, fontWeight: '700', color: T.ink3, textTransform: 'uppercase' },
  cell:          { flex: 1, aspectRatio: 1, justifyContent: 'center', alignItems: 'center', margin: 2 },
  dayCell:       { borderRadius: 10 },
  dayTxt:        { fontSize: 13, fontWeight: '700', color: T.ink },
  dayTxtPast:    { fontSize: 13, fontWeight: '600', color: T.border },
  dayTxtOnColor: { fontSize: 13, fontWeight: '800', color: T.white },
  dayPast:       { opacity: 0.5 },
  dayBooked:     { backgroundColor: T.success },
  dayBlocked:    { backgroundColor: T.ink3 },
  dayToday:      { borderWidth: 1.5, borderColor: T.coral },
  legend:        { flexDirection: 'row', justifyContent: 'center', gap: 18, marginTop: 16, marginBottom: 4 },
  legendItem:    { flexDirection: 'row', alignItems: 'center', gap: 6 },
  legendDot:     { width: 10, height: 10, borderRadius: 5 },
  legendTxt:     { fontSize: 11, color: T.ink3, fontWeight: '600' },
});

// One scheduled tour on one day. memo: opening the calendar or pull-to-refresh doesn't redraw every card.
const ScheduleCard = memo(function ScheduleCard({ booking, onOpen }: { booking: any; onOpen: (b: any) => void }) {
  return (
    <TouchableOpacity
      style={s.card}
      onPress={() => onOpen(booking)}
      activeOpacity={0.88}
    >
      <View style={s.cardTimeCol}>
        <Text style={s.cardTime}>
          {booking.start_time ?? 'All day'}
        </Text>
        <View style={s.cardTimeDot} />
      </View>

      <View style={s.cardBody}>
        <View style={s.cardTopRow}>
          <Text style={s.cardLabel} numberOfLines={1}>{booking.label ?? '—'}</Text>
          <StatusBadge status={booking.status} />
        </View>
        <Text style={s.cardType}>
          {booking.booking_type === 'package' ? '📦 Package'
            : booking.booking_type === 'custom' ? '🗺️ Custom Tour'
            : '🔧 Service'}
          {booking.__totalDays > 1 ? `  ·  Day ${booking.__dayNumber} of ${booking.__totalDays}` : ''}
        </Text>

        <View style={s.cardDetailRow}>
          <Ionicons name="person-outline" size={13} color={T.ink3} />
          <Text style={s.cardDetailTxt} numberOfLines={1}>{booking.tourist_name ?? '—'}</Text>
        </View>
        <View style={s.cardDetailRow}>
          <Ionicons name="people-outline" size={13} color={T.ink3} />
          <Text style={s.cardDetailTxt}>
            {booking.group_size} {booking.group_size === 1 ? 'person' : 'people'}
          </Text>
        </View>
        {booking.meeting_point && (
          <View style={s.cardDetailRow}>
            <Ionicons name="location-outline" size={13} color={T.ink3} />
            <Text style={s.cardDetailTxt} numberOfLines={1}>{booking.meeting_point}</Text>
          </View>
        )}
      </View>

      <Ionicons name="chevron-forward" size={18} color={T.ink3} />
    </TouchableOpacity>
  );
});

// ── Main Screen ───────────────────────────────────
export default function GuideScheduleScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();

  const [bookings, setBookings]         = useState<any[]>([]);
  const [availability, setAvailability] = useState<{ date: string; status: string }[]>([]);
  const [loading, setLoading]           = useState(true);
  const [refreshing, setRefreshing]     = useState(false);
  const [calendarOpen, setCalendarOpen] = useState(false);
  const [savingDate, setSavingDate]     = useState<string | null>(null);
  const savingRef = useRef(false);

  const alive  = useRef(true);
  const bkSig  = useRef('');   // an unchanged answer from the server redraws nothing
  const avSig  = useRef('');
  useEffect(() => { alive.current = true; return () => { alive.current = false; }; }, []);

  const load = useCallback(async () => {
    try {
      const [bookingsRes, availRes] = await Promise.allSettled([
        guideApi.getBookings(),
        guideApi.getAvailability(),
      ]);
      if (!alive.current) return;
      if (bookingsRes.status === 'fulfilled') {
        const data = bookingsRes.value.data?.data ?? bookingsRes.value.data ?? [];
        const list = Array.isArray(data) ? data : [];
        const sig  = list.map((b: any) => `${b.id}|${b.status}|${b.updated_at ?? ''}|${b.booking_date}|${b.end_date ?? ''}`).join(',');
        if (sig !== bkSig.current) { bkSig.current = sig; setBookings(list); }
      }
      if (availRes.status === 'fulfilled') {
        const data = availRes.value.data ?? [];
        const list = Array.isArray(data) ? data : [];
        const sig  = list.map((a: any) => `${a.date}|${a.status}`).join(',');
        if (sig !== avSig.current) { avSig.current = sig; setAvailability(list); }
      }
    } catch (err) {
      console.warn('Failed to load schedule:', err);
    }
    if (!alive.current) return;
    setLoading(false);
    setRefreshing(false);
  }, []);

  // Reload every time the screen comes back into view, so a tour you just completed (or a request you just
  // answered) is reflected here at once instead of waiting for a pull-to-refresh.
  useFocusEffect(useCallback(() => { load(); }, [load]));

  // Only PAID tours that still have a day to go belong on the schedule (see
  // isScheduled) — one entry per remaining day, so a multi-day tour stays on the
  // schedule until its last day. Completed / rejected / unpaid don't need a slot.
  const upcoming = useMemo(() => expandScheduled(bookings), [bookings]);

  const sections = useMemo(() => groupByDate(upcoming), [upcoming]);

  // How many distinct tours are coming up (a multi-day tour counts once).
  const upcomingCount = useMemo(() => new Set(upcoming.map(e => e.id)).size, [upcoming]);

  // All booked dates, used to block the calendar from letting the guide mark an
  // already-booked day unavailable. EVERY day of a multi-day tour counts — a paid
  // custom tour blocks the guide's whole date range, not just its first day.
  const bookedDates = useMemo(() => {
    const set = new Set<string>();
    bookings.forEach(b => {
      if (isScheduled(b) || b.status === 'completed') {
        bookingDays(b).forEach(d => set.add(d.format('YYYY-MM-DD')));
      }
    });
    return set;
  }, [bookings]);

  const unavailableDates = useMemo(() => {
    const set = new Set<string>();
    availability.forEach(a => {
      if (a.status === 'blocked') set.add(dayjs(a.date).format('YYYY-MM-DD'));
    });
    return set;
  }, [availability]);

  const toggleDate = useCallback(async (dateStr: string) => {
    if (bookedDates.has(dateStr) || savingRef.current) return;   // one change at a time
    savingRef.current = true;

    const isCurrentlyBlocked = unavailableDates.has(dateStr);
    const newStatus: 'available' | 'blocked' = isCurrentlyBlocked ? 'available' : 'blocked';

    setSavingDate(dateStr);
    try {
      await guideApi.setAvailability([dateStr], newStatus);
      if (!alive.current) return;
      setAvailability(prev => {
        const withoutThisDate = prev.filter(a => dayjs(a.date).format('YYYY-MM-DD') !== dateStr);
        return newStatus === 'blocked'
          ? [...withoutThisDate, { date: dateStr, status: 'blocked' }]
          : withoutThisDate;
      });
    } catch (err: any) {
      Alert.alert('Error', err?.response?.data?.message ?? 'Failed to update availability.');
    } finally {
      savingRef.current = false;
      if (alive.current) setSavingDate(null);
    }
  }, [bookedDates, unavailableDates]);

  const openDetail = useCallback((booking: any) => {
    // Hand the detail screen the real booking, without the per-day fields the
    // schedule adds for display.
    const { __dayISO, __dayNumber, __totalDays, ...original } = booking;
    router.push({
      pathname: `/(guide)/bookings/${original.id}` as any,
      params: { booking: JSON.stringify(original) },
    });
  }, [router]);

  const renderItem = useCallback(({ item }: { item: any }) => <ScheduleCard booking={item} onOpen={openDetail} />, [openDetail]);
  const renderSectionHeader = useCallback(({ section }: any) => (
    <View style={s.sectionHeader}>
      <Text style={s.sectionHeaderTxt}>{formatSectionHeader(section.dateObj)}</Text>
      <Text style={s.sectionHeaderSub}>
        {section.dateObj.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })}
      </Text>
    </View>
  ), []);
  const onRefresh   = useCallback(() => { setRefreshing(true); load(); }, [load]);
  const closeCal    = useCallback(() => setCalendarOpen(false), []);

  if (loading) {
    return (
      <View style={s.center}>
        <ActivityIndicator size="large" color={T.coral} />
      </View>
    );
  }

  return (
    <View style={[s.root, { paddingTop: insets.top }]}>
      <LinearGradient colors={['#7a1a1a', '#c73e2f']} style={s.header}>
        <View style={s.headerRow}>
          <TouchableOpacity style={s.backBtn} onPress={() => router.back()}>
            <Ionicons name="arrow-back" size={22} color={T.white} />
          </TouchableOpacity>
          <Text style={s.headerTitle}>Schedule</Text>
          <TouchableOpacity style={s.calBtn} onPress={() => setCalendarOpen(true)}>
            <Ionicons name="calendar-outline" size={20} color={T.white} />
          </TouchableOpacity>
        </View>
        <Text style={s.headerSub}>
          {upcomingCount} upcoming {upcomingCount === 1 ? 'tour' : 'tours'}
        </Text>
      </LinearGradient>

      {/* Manage Availability button */}
      <TouchableOpacity style={s.manageBtn} onPress={() => setCalendarOpen(true)} activeOpacity={0.85}>
        <Ionicons name="calendar-outline" size={16} color={T.coral} />
        <Text style={s.manageBtnTxt}>Manage Availability</Text>
        <Ionicons name="chevron-forward" size={16} color={T.coral} />
      </TouchableOpacity>

      <SectionList
        sections={sections}
        // A multi-day tour appears once per day, so the id alone isn't unique.
        keyExtractor={item => `${item.id}_${item.__dayISO}`}
        contentContainerStyle={s.list}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={onRefresh}
            tintColor={T.coral}
          />
        }
        renderSectionHeader={renderSectionHeader}
        ListEmptyComponent={
          <View style={s.empty}>
            <Ionicons name="calendar-outline" size={48} color={T.ink3} />
            <Text style={s.emptyTitle}>Nothing scheduled</Text>
            <Text style={s.emptySub}>
              Your paid tours will show up here, grouped by day.
            </Text>
          </View>
        }
        renderItem={renderItem}
        initialNumToRender={8}
        windowSize={7}
        removeClippedSubviews
      />

      <CalendarModal
        visible={calendarOpen}
        onClose={closeCal}
        bookedDates={bookedDates}
        unavailableDates={unavailableDates}
        onToggleDate={toggleDate}
        savingDate={savingDate}
      />
    </View>
  );
}

const s = StyleSheet.create({
  root:             { flex: 1, backgroundColor: T.bg },
  center:           { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:           { paddingHorizontal: 16, paddingBottom: 16, paddingTop: 12 },
  headerRow:        { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  backBtn:          { width: 42, height: 42, justifyContent: 'center', alignItems: 'center' },
  headerTitle:      { fontSize: 17, fontWeight: '700', color: T.white },
  calBtn:           { width: 42, height: 42, justifyContent: 'center', alignItems: 'center' },
  headerSub:        { fontSize: 12, color: 'rgba(255,255,255,0.8)', fontWeight: '600', textAlign: 'center', marginTop: 6 },
  manageBtn:        { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: T.white, marginHorizontal: 16, marginTop: 14, borderRadius: 12, paddingVertical: 12, paddingHorizontal: 14, borderWidth: 1.5, borderColor: T.border },
  manageBtnTxt:     { flex: 1, fontSize: 13, fontWeight: '700', color: T.coral },
  list:             { padding: 16, paddingBottom: 32 },
  sectionHeader:    { flexDirection: 'row', alignItems: 'baseline', gap: 8, marginTop: 18, marginBottom: 10 },
  sectionHeaderTxt: { fontSize: 15, fontWeight: '800', color: T.ink },
  sectionHeaderSub: { fontSize: 12, color: T.ink3, fontWeight: '600' },
  empty:            { alignItems: 'center', paddingVertical: 60 },
  emptyTitle:       { fontSize: 16, fontWeight: '700', color: T.ink, marginTop: 12 },
  emptySub:         { fontSize: 13, color: T.ink3, textAlign: 'center', marginTop: 6, lineHeight: 20, paddingHorizontal: 24 },
  card:             { flexDirection: 'row', alignItems: 'flex-start', gap: 12, backgroundColor: T.white, borderRadius: 16, padding: 14, borderWidth: 1, borderColor: T.border, marginBottom: 10, shadowColor: '#000', shadowOffset: { width: 0, height: 1 }, shadowOpacity: 0.05, shadowRadius: 4, elevation: 2 },
  cardTimeCol:      { alignItems: 'center', width: 44, paddingTop: 2 },
  cardTime:         { fontSize: 11, fontWeight: '800', color: T.coral, marginBottom: 4, textAlign: 'center' },
  cardTimeDot:      { width: 8, height: 8, borderRadius: 4, backgroundColor: T.coral },
  cardBody:         { flex: 1, gap: 4 },
  cardTopRow:       { flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between', gap: 8 },
  cardLabel:        { fontSize: 14, fontWeight: '800', color: T.ink, flex: 1 },
  cardType:         { fontSize: 11, color: T.ink3, marginBottom: 2 },
  cardDetailRow:    { flexDirection: 'row', alignItems: 'center', gap: 6 },
  cardDetailTxt:    { fontSize: 12, color: T.ink2, flex: 1 },
});