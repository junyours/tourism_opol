import React, { useState, useEffect, useCallback, useMemo, useRef } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity,
  ActivityIndicator, RefreshControl, ScrollView, Modal, Alert,
  StyleProp, ViewStyle, Switch,
} from 'react-native';
import dayjs from 'dayjs';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useLocalSearchParams } from 'expo-router';
import { providerApi } from '../../../src/services/providerApi';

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

const WEEKDAY_LABELS = ['S', 'M', 'T', 'W', 'T', 'F', 'S'];

function buildMonthGrid(monthAnchor: dayjs.Dayjs) {
  const startOfMonth = monthAnchor.startOf('month');
  const endOfMonth   = monthAnchor.endOf('month');
  const startWeekday = startOfMonth.day();

  const cells: (dayjs.Dayjs | null)[] = [];
  for (let i = 0; i < startWeekday; i++) cells.push(null);
  for (let d = 0; d < endOfMonth.date(); d++) cells.push(startOfMonth.add(d, 'day'));
  while (cells.length % 7 !== 0) cells.push(null);

  const weeks: (dayjs.Dayjs | null)[][] = [];
  for (let i = 0; i < cells.length; i += 7) weeks.push(cells.slice(i, i + 7));
  return weeks;
}

type PeriodState = { morning: boolean; afternoon: boolean }; // true = blocked

// ── Day Detail Sheet — transportation only, morning/afternoon toggles ──
function DayDetailSheet({
  visible, dateStr, state, booked, onClose, onToggle, saving,
  }: {
  visible: boolean;
  dateStr: string | null;
  state: PeriodState;
  booked: PeriodState;   // true = a tourist has PAID for this half-day (can't be freed)
  onClose: () => void;
  onToggle: (period: 'morning' | 'afternoon') => void;
  saving: 'morning' | 'afternoon' | null;
}) {
  const insets = useSafeAreaInsets();
  if (!dateStr) return null;
  const friendly = dayjs(dateStr).format('dddd, MMMM D, YYYY');

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <View style={ds.overlay}>
        <View style={[ds.card, { paddingBottom: insets.bottom + 20 }]}>
          <View style={ds.strip} />
          <TouchableOpacity style={ds.closeBtn} onPress={onClose}>
            <Ionicons name="close" size={20} color={T.ink3} />
          </TouchableOpacity>
          <Text style={ds.title}>{friendly}</Text>
          <Text style={ds.sub}>Toggle each half of the day independently</Text>

          {([
            { key: 'morning' as const,   label: 'Morning',   icon: 'sunny-outline' },
            { key: 'afternoon' as const, label: 'Afternoon', icon: 'partly-sunny-outline' },
          ]).map(p => {
            const isBlocked = state[p.key];
            const isBooked  = booked[p.key];
            const isSaving  = saving === p.key;
            return (
              <View key={p.key} style={ds.row}>
                <View style={ds.rowLeft}>
                  <View style={[ds.rowIcon, { backgroundColor: isBlocked ? T.ink3 + '18' : T.success + '18' }]}>
                    <Ionicons name={p.icon as any} size={18} color={isBlocked ? T.ink3 : T.success} />
                  </View>
                  <View>
                    <Text style={ds.rowLabel}>{p.label}</Text>
                    <Text style={[ds.rowStatus, { color: isBooked ? T.coral : isBlocked ? T.ink3 : T.success }]}>
                      {isBooked ? 'Booked by a tourist' : isBlocked ? 'Unavailable' : 'Available'}
                    </Text>
                  </View>
                </View>
                {isSaving
                  ? <ActivityIndicator size="small" color={T.coral} style={{ width: 51 }} />
                  : <Switch
                  value={!isBlocked}
                  disabled={isBooked}
                  onValueChange={() => onToggle(p.key)}
                      trackColor={{ false: T.border, true: T.success + '60' }}
                      thumbColor={isBlocked ? T.ink3 : T.success}
                      ios_backgroundColor={T.border}
                    />
                }
              </View>
            );
          })}
        </View>
      </View>
    </Modal>
  );
}

const ds = StyleSheet.create({
  overlay:  { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  card:     { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, paddingHorizontal: 20, paddingTop: 4 },
  strip:    { height: 4, backgroundColor: T.coral, width: 40, borderRadius: 2, alignSelf: 'center', marginTop: 10, marginBottom: 4 },
  closeBtn: { position: 'absolute', top: 14, right: 16, width: 32, height: 32, borderRadius: 16, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  title:    { fontSize: 17, fontWeight: '800', color: T.ink, textAlign: 'center', marginTop: 12 },
  sub:      { fontSize: 12, color: T.ink3, textAlign: 'center', marginTop: 4, marginBottom: 18 },
  row:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 12, borderTopWidth: 1, borderTopColor: T.border },
  rowLeft:  { flexDirection: 'row', alignItems: 'center', gap: 12 },
  rowIcon:  { width: 40, height: 40, borderRadius: 12, justifyContent: 'center', alignItems: 'center' },
  rowLabel: { fontSize: 14, fontWeight: '700', color: T.ink },
  rowStatus:{ fontSize: 12, fontWeight: '600', marginTop: 1 },
});

// ── Month Calendar ──────────────────────────────────
function MonthCalendar({
  monthAnchor, setMonthAnchor, dayStates, bookedDays, onDayPress, isTransport,
  }: {
  monthAnchor: dayjs.Dayjs;
  setMonthAnchor: (fn: (m: dayjs.Dayjs) => dayjs.Dayjs) => void;
  dayStates: Map<string, PeriodState>;
  bookedDays: Map<string, PeriodState>;   // days (or half-days) a tourist has already PAID for
  onDayPress: (dateStr: string) => void;
  isTransport: boolean;
}) {
  const weeks = useMemo(() => buildMonthGrid(monthAnchor), [monthAnchor]);
  const todayStr = dayjs().format('YYYY-MM-DD');
  const isPastMonth = monthAnchor.isBefore(dayjs().startOf('month'), 'month');

  return (
    <View style={cal.wrap}>
      <View style={cal.monthNav}>
        <TouchableOpacity
          style={cal.navBtn}
          onPress={() => setMonthAnchor(m => m.subtract(1, 'month'))}
          disabled={isPastMonth}
        >
          <Ionicons name="chevron-back" size={20} color={isPastMonth ? T.border : T.coral} />
        </TouchableOpacity>
        <Text style={cal.monthLabel}>{monthAnchor.format('MMMM YYYY')}</Text>
        <TouchableOpacity style={cal.navBtn} onPress={() => setMonthAnchor(m => m.add(1, 'month'))}>
          <Ionicons name="chevron-forward" size={20} color={T.coral} />
        </TouchableOpacity>
      </View>

      <View style={cal.weekRow}>
        {WEEKDAY_LABELS.map((w, i) => <Text key={i} style={cal.weekdayTxt}>{w}</Text>)}
      </View>

      {weeks.map((week, wi) => (
        <View key={wi} style={cal.weekRow}>
          {week.map((day, di) => {
            if (!day) return <View key={di} style={cal.cell} />;

            const dateStr  = day.format('YYYY-MM-DD');
            const state    = dayStates.get(dateStr) ?? { morning: false, afternoon: false };
            const isPast   = day.isBefore(dayjs(), 'day');
            const isToday  = dateStr === todayStr;
            const fullyBlocked = state.morning && state.afternoon;
            // Only transportation actually distinguishes a half-blocked
            // day visually — accommodation's model is whole-day only,
            // so any block at all just reads as fully blocked for it.
            const partiallyBlocked = isTransport && (state.morning || state.afternoon) && !fullyBlocked;

            let cellStyle: StyleProp<ViewStyle>[] = [cal.cell, cal.dayCell];
            let txtStyle: any = cal.dayTxt;
            if (isPast) { cellStyle.push(cal.dayPast); txtStyle = cal.dayTxtPast; }
            if (bookedDays.has(dateStr)) { cellStyle.push(cal.dayBooked); txtStyle = cal.dayTxtOnColor; }   // a paid booking beats a plain block
            else if (fullyBlocked)     { cellStyle.push(cal.dayFullyBlocked); txtStyle = cal.dayTxtOnColor; }
            else if (partiallyBlocked) { cellStyle.push(cal.dayPartial); txtStyle = cal.dayTxtOnColor; }
            if (isToday && !fullyBlocked && !partiallyBlocked && !bookedDays.has(dateStr)) cellStyle.push(cal.dayToday);

            return (
              <TouchableOpacity
                key={di}
                style={cellStyle}
                disabled={isPast}
                onPress={() => onDayPress(dateStr)}
                activeOpacity={0.7}
              >
                <Text style={txtStyle}>{day.date()}</Text>
              </TouchableOpacity>
            );
          })}
        </View>
      ))}

      <View style={cal.legend}>
        <View style={cal.legendItem}>
          <View style={[cal.legendDot, { backgroundColor: T.white, borderWidth: 1.5, borderColor: T.border }]} />
          <Text style={cal.legendTxt}>Available</Text>
        </View>
        {isTransport && (
          <View style={cal.legendItem}>
            <View style={[cal.legendDot, { backgroundColor: T.warning }]} />
            <Text style={cal.legendTxt}>Half Blocked</Text>
          </View>
        )}
        <View style={cal.legendItem}>
          <View style={[cal.legendDot, { backgroundColor: T.ink3 }]} />
          <Text style={cal.legendTxt}>{isTransport ? 'Fully Blocked' : 'Blocked'}</Text>
        </View>
        <View style={cal.legendItem}>
          <View style={[cal.legendDot, { backgroundColor: T.coral }]} />
          <Text style={cal.legendTxt}>Booked</Text>
        </View>
      </View>
    </View>
  );
}

const cal = StyleSheet.create({
  wrap:          { paddingHorizontal: 16 },
  monthNav:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 12 },
  navBtn:        { width: 36, height: 36, borderRadius: 18, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  monthLabel:    { fontSize: 15, fontWeight: '800', color: T.ink },
  weekRow:       { flexDirection: 'row', justifyContent: 'space-between', marginBottom: 4 },
  weekdayTxt:    { flex: 1, textAlign: 'center', fontSize: 11, fontWeight: '700', color: T.ink3, textTransform: 'uppercase' },
  cell:          { flex: 1, aspectRatio: 1, justifyContent: 'center', alignItems: 'center', margin: 2 },
  dayCell:       { borderRadius: 10 },
  dayTxt:        { fontSize: 13, fontWeight: '700', color: T.ink },
  dayTxtPast:    { fontSize: 13, fontWeight: '600', color: T.ink3 },
  dayTxtOnColor: { fontSize: 13, fontWeight: '800', color: T.white },
  dayPast:       { backgroundColor: T.sand },
  dayFullyBlocked: { backgroundColor: T.ink3 },
  dayPartial:      { backgroundColor: T.warning },
  dayBooked:       { backgroundColor: T.coral },
  dayToday:      { borderWidth: 1.5, borderColor: T.coral },
  legend:        { flexDirection: 'row', justifyContent: 'center', gap: 16, marginTop: 16, marginBottom: 8, flexWrap: 'wrap' },
  legendItem:    { flexDirection: 'row', alignItems: 'center', gap: 6 },
  legendDot:     { width: 10, height: 10, borderRadius: 5 },
  legendTxt:     { fontSize: 11, color: T.ink3, fontWeight: '600' },
});

// ── Main Screen ───────────────────────────────────
export default function ServiceAvailabilityCalendarScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const params = useLocalSearchParams<{ serviceId: string; serviceName?: string; isTransport?: string }>();

  const serviceId    = params.serviceId;
  const serviceName  = params.serviceName ?? 'Service';
  const isTransport  = params.isTransport === '1';

  const [loading, setLoading]         = useState(true);
  const [refreshing, setRefreshing]   = useState(false);
  const [monthAnchor, setMonthAnchor] = useState(() => dayjs().startOf('month'));
  const [rawRows, setRawRows]         = useState<{ date: string; period: string | null; booked?: boolean }[]>([]);
  const [detailDate, setDetailDate]   = useState<string | null>(null);
  const [saving, setSaving]           = useState<'morning' | 'afternoon' | null>(null);

  const alive = useRef(true);
  useEffect(() => { alive.current = true; return () => { alive.current = false; }; }, []);

  const load = useCallback(async () => {
    if (!serviceId) { setLoading(false); return; }
    try {
      const res = await providerApi.getServiceAvailability(serviceId);
      if (!alive.current) return;
      setRawRows(Array.isArray(res.data) ? res.data : []);
    } catch (err) {
      console.warn('Failed to load service availability:', err);
    }
    if (alive.current) { setLoading(false); setRefreshing(false); }
  }, [serviceId]);

  useEffect(() => { load(); }, [load]);

  const dayStates = useMemo(() => {
    const map = new Map<string, PeriodState>();
    rawRows.forEach(r => {
      const existing = map.get(r.date) ?? { morning: false, afternoon: false };
      if (r.period === 'morning') existing.morning = true;
      else if (r.period === 'afternoon') existing.afternoon = true;
      else { existing.morning = true; existing.afternoon = true; } // null or 'full_day'
      map.set(r.date, existing);
    });
    return map;
  }, [rawRows]);

  // Days (and half-days) a tourist has already PAID for. The server marks them `booked`; they are not the
  // provider's own blocks, so they can't be freed (the server refuses it too).
  const bookedDays = useMemo(() => {
    const map = new Map<string, PeriodState>();
    rawRows.filter(r => r.booked).forEach(r => {
      const e = map.get(r.date) ?? { morning: false, afternoon: false };
      if (r.period === 'morning') e.morning = true;
      else if (r.period === 'afternoon') e.afternoon = true;
      else { e.morning = true; e.afternoon = true; }
      map.set(r.date, e);
    });
    return map;
  }, [rawRows]);

  const tellBooked = (dateStr: string) =>
    Alert.alert('Already booked', `A tourist has already paid for ${serviceName} on ${dayjs(dateStr).format('dddd, MMMM D, YYYY')}. That day can't be changed.`);


  const detailState = detailDate
    ? (dayStates.get(detailDate) ?? { morning: false, afternoon: false })
    : { morning: false, afternoon: false };

  // Transportation: toggle just one half via the detail sheet.
  const handleTogglePeriod = async (period: 'morning' | 'afternoon') => {
    if (!detailDate || !serviceId || saving) return;   // one save at a time — a second tap can't race the first
    if (bookedDays.get(detailDate)?.[period]) { tellBooked(detailDate); return; }
    const isCurrentlyBlocked = detailState[period];
    const newStatus: 'available' | 'blocked' = isCurrentlyBlocked ? 'available' : 'blocked';

    setSaving(period);
    try {
      await providerApi.setServiceAvailability(serviceId, [detailDate], newStatus, period);
      setRawRows(prev => {
        const withoutThis = prev.filter(r => !(r.date === detailDate && r.period === period));
        return newStatus === 'blocked'
          ? [...withoutThis, { date: detailDate, period }]
          : withoutThis;
      });
    } catch (err: any) {
      Alert.alert('Error', err?.response?.data?.message ?? 'Failed to update availability.');
    } finally {
      setSaving(null);
    }
  };

  // Non-transportation (accommodation, etc.): a single whole-day
  // toggle with a confirm alert, matching the guide's own simpler
  // calendar pattern — no morning/afternoon distinction, since that
  // has no logical meaning for a room.
  const handleToggleWholeDay = (dateStr: string) => {
  if (bookedDays.has(dateStr)) { tellBooked(dateStr); return; }
  const state = dayStates.get(dateStr) ?? { morning: false, afternoon: false };
    const isCurrentlyBlocked = state.morning || state.afternoon;
    const friendly = dayjs(dateStr).format('dddd, MMMM D, YYYY');

    if (isCurrentlyBlocked) {
      Alert.alert(
        'Restore Availability?',
        `${serviceName} will be marked available again on ${friendly}.`,
        [
          { text: 'Cancel', style: 'cancel' },
          { text: 'Confirm', onPress: () => applyWholeDayToggle(dateStr, 'available') },
        ],
      );
    } else {
      Alert.alert(
        'Mark as Unavailable?',
        `${serviceName} will be marked unavailable on ${friendly}. Tourists won't be able to book it for this date.`,
        [
          { text: 'Cancel', style: 'cancel' },
          { text: 'Confirm', style: 'destructive', onPress: () => applyWholeDayToggle(dateStr, 'blocked') },
        ],
      );
    }
  };

  const applyWholeDayToggle = async (dateStr: string, newStatus: 'available' | 'blocked') => {
    if (!serviceId || saving) return;
    setSaving('morning'); // reuse as a generic "saving" flag for the whole-day case
    try {
      await providerApi.setServiceAvailability(serviceId, [dateStr], newStatus);
      setRawRows(prev => {
        const withoutThis = prev.filter(r => r.date !== dateStr);
        return newStatus === 'blocked' ? [...withoutThis, { date: dateStr, period: null }] : withoutThis;
      });
    } catch (err: any) {
      Alert.alert('Error', err?.response?.data?.message ?? 'Failed to update availability.');
    } finally {
      setSaving(null);
    }
  };

  const handleDayPress = (dateStr: string) => {
    if (isTransport) {
      setDetailDate(dateStr);
    } else {
      handleToggleWholeDay(dateStr);
    }
  };

  if (loading) {
    return (
      <View style={s.center}>
        <ActivityIndicator size="large" color={T.coral} />
      </View>
    );
  }

  return (
    <View style={[s.root, { paddingTop: insets.top }]}>
      <LinearGradient colors={['#e85d4f', '#c73e2f']} style={s.header}>
        <View style={s.headerRow}>
          <TouchableOpacity style={s.backBtn} onPress={() => router.back()}>
            <Ionicons name="arrow-back" size={22} color={T.white} />
          </TouchableOpacity>
          <Text style={s.headerTitle} numberOfLines={1}>{serviceName}</Text>
          <View style={{ width: 42 }} />
        </View>
        <Text style={s.headerSub}>
          {isTransport
            ? "Tap a date to set morning/afternoon"
            : "Tap a date to block or restore the whole day"}
        </Text>
      </LinearGradient>

      <ScrollView
        contentContainerStyle={{ paddingTop: 16, paddingBottom: 40 }}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={T.coral} />
        }
      >
        <MonthCalendar
          monthAnchor={monthAnchor}
          setMonthAnchor={setMonthAnchor}
          dayStates={dayStates}
          bookedDays={bookedDays}
          onDayPress={handleDayPress}
          isTransport={isTransport}
        />
      </ScrollView>

      {isTransport && (
        <DayDetailSheet
          visible={!!detailDate}
          dateStr={detailDate}
          state={detailState}
          booked={detailDate ? (bookedDays.get(detailDate) ?? { morning: false, afternoon: false }) : { morning: false, afternoon: false }}
          onClose={() => setDetailDate(null)}
          onToggle={handleTogglePeriod}
          saving={saving}
        />
      )}
    </View>
  );
}

const s = StyleSheet.create({
  root:        { flex: 1, backgroundColor: T.bg },
  center:      { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:      { paddingHorizontal: 16, paddingBottom: 16, paddingTop: 12 },
  headerRow:   { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  backBtn:     { width: 42, height: 42, justifyContent: 'center', alignItems: 'center' },
  headerTitle: { fontSize: 17, fontWeight: '700', color: T.white, flex: 1, textAlign: 'center', marginHorizontal: 8 },
  headerSub:   { fontSize: 12, color: 'rgba(255,255,255,0.8)', fontWeight: '600', textAlign: 'center', marginTop: 8, paddingHorizontal: 20, lineHeight: 17 },
});