import React, { useState, useEffect, useCallback, useMemo } from 'react';
import {
  View, Text, StyleSheet, SectionList, TouchableOpacity,
  ActivityIndicator, RefreshControl,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter } from 'expo-router';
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

// Groups a flat bookings array into SectionList sections keyed by calendar day.
function groupByDate(bookings: any[]) {
  const map = new Map<string, any[]>();

  bookings.forEach(b => {
    if (!b.booking_date) return;
    const dateKey = new Date(b.booking_date).toDateString();
    if (!map.has(dateKey)) map.set(dateKey, []);
    map.get(dateKey)!.push(b);
  });

  const sections = Array.from(map.entries())
    .map(([dateKey, items]) => ({
      dateKey,
      dateObj: new Date(dateKey),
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

export default function GuideScheduleScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();

  const [bookings, setBookings]     = useState<any[]>([]);
  const [loading, setLoading]       = useState(true);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    try {
      const res  = await guideApi.getBookings();
      const data = res.data?.data ?? res.data ?? [];
      setBookings(Array.isArray(data) ? data : []);
    } catch (err) {
      console.warn('Failed to load schedule:', err);
    }
    setLoading(false);
    setRefreshing(false);
  }, []);

  useEffect(() => { load(); }, [load]);

  // Only upcoming, still-actionable tours belong on the schedule —
  // completed/rejected bookings don't need a slot on the calendar.
  const upcoming = useMemo(() => {
    const today = new Date(); today.setHours(0, 0, 0, 0);
    return bookings.filter(b => {
      if (!['paid', 'accepted'].includes(b.status)) return false;
      if (!b.booking_date) return false;
      const d = new Date(b.booking_date); d.setHours(0, 0, 0, 0);
      return d.getTime() >= today.getTime();
    });
  }, [bookings]);

  const sections = useMemo(() => groupByDate(upcoming), [upcoming]);

  const openDetail = (booking: any) => {
    router.push({
      pathname: `/(guide)/bookings/${booking.id}` as any,
      params: { booking: JSON.stringify(booking) },
    });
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
      <LinearGradient colors={['#7a1a1a', '#c73e2f']} style={s.header}>
        <View style={s.headerRow}>
          <TouchableOpacity style={s.backBtn} onPress={() => router.back()}>
            <Ionicons name="arrow-back" size={22} color={T.white} />
          </TouchableOpacity>
          <Text style={s.headerTitle}>Schedule</Text>
          <View style={{ width: 42 }} />
        </View>
        <Text style={s.headerSub}>
          {upcoming.length} upcoming {upcoming.length === 1 ? 'tour' : 'tours'}
        </Text>
      </LinearGradient>

      <SectionList
        sections={sections}
        keyExtractor={item => item.id}
        contentContainerStyle={s.list}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => { setRefreshing(true); load(); }}
            tintColor={T.coral}
          />
        }
        renderSectionHeader={({ section }) => (
          <View style={s.sectionHeader}>
            <Text style={s.sectionHeaderTxt}>{formatSectionHeader(section.dateObj)}</Text>
            <Text style={s.sectionHeaderSub}>
              {section.dateObj.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })}
            </Text>
          </View>
        )}
        ListEmptyComponent={
          <View style={s.empty}>
            <Ionicons name="calendar-outline" size={48} color={T.ink3} />
            <Text style={s.emptyTitle}>Nothing scheduled</Text>
            <Text style={s.emptySub}>
              Your upcoming tours will show up here, grouped by day.
            </Text>
          </View>
        }
        renderItem={({ item: booking }) => (
          <TouchableOpacity
            style={s.card}
            onPress={() => openDetail(booking)}
            activeOpacity={0.88}
          >
            <View style={s.cardTimeCol}>
              <Text style={s.cardTime}>
                {booking.start_time ?? '—'}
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
        )}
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
  headerSub:        { fontSize: 12, color: 'rgba(255,255,255,0.8)', fontWeight: '600', textAlign: 'center', marginTop: 6 },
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