import React, { useState, useEffect, useCallback, useMemo, useRef, memo } from 'react';
import {
  View, Text, StyleSheet, SectionList, TouchableOpacity,
  ActivityIndicator, RefreshControl, Modal, ScrollView,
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
  purple:  '#7c3aed',
  ink:     '#2d1f1c',
  ink2:    '#5c4038',
  ink3:    '#9b7b6e',
  sand:    '#fff0ee',
  border:  '#fce4e1',
  white:   '#ffffff',
  bg:      '#fff8f7',
};

const TYPE_CONFIG: Record<string, { label: string; icon: string; color: string; bg: string }> = {
  package:      { label: 'Package',      icon: '📦', color: T.coral,   bg: '#fee2d5' },
  custom:       { label: 'Custom Tour',  icon: '🗺️', color: T.coralDk, bg: '#fce4e1' },
  service_only: { label: 'Service',      icon: '🔧', color: T.warning, bg: '#fef3c7' },
};

const MONTH_NAMES = [
  'January','February','March','April','May','June',
  'July','August','September','October','November','December',
];

function formatTourDate(dateStr?: string | null): string {
  if (!dateStr) return '—';
  const d = new Date(dateStr);
  if (isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' });
}

const peso = (n: number) =>
  `₱${Number(n ?? 0).toLocaleString('en-PH', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 })}`;


// Groups completed bookings into sections keyed by "Month Year" (e.g. "July 2026"),
// most recent month first, bookings within a month sorted most recent first.
function groupByMonth(bookings: any[]) {
  const map = new Map<string, { monthKey: string; month: number; year: number; sortTime: number; data: any[] }>();

  bookings.forEach(b => {
    if (!b.booking_date) return;
    const d = new Date(b.booking_date);
    if (isNaN(d.getTime())) return;
    const monthKey = d.toLocaleDateString('en-PH', { month: 'long', year: 'numeric' });
    if (!map.has(monthKey)) {
      map.set(monthKey, {
        monthKey,
        month: d.getMonth() + 1,
        year: d.getFullYear(),
        sortTime: new Date(d.getFullYear(), d.getMonth(), 1).getTime(),
        data: [],
      });
    }
    map.get(monthKey)!.data.push(b);
  });

  return Array.from(map.values())
    .map(section => ({
      ...section,
      data: section.data.sort((a, b) => new Date(b.booking_date).getTime() - new Date(a.booking_date).getTime()),
    }))
    .map(section => ({ ...section, total: sumEarnings(section.data) }))   // worked out once here, not on every redraw
    .sort((a, b) => b.sortTime - a.sortTime);
}

// What the guide actually earns from these tours — each booking's `__share` (a package's salary, a custom
// tour's earning; the same per-booking figures as the Earnings screen), NOT the full price the tourist paid.
function sumEarnings(bookings: any[]): number {
  return bookings.reduce((sum, b) => sum + Number(b.__share ?? 0), 0);
}

// Rolls monthly sections up into years, most recent year first, months within a year most recent first.
// Each year and month carries its own total-earnings figure for the filter dropdown.
function groupYears(monthSections: ReturnType<typeof groupByMonth>) {
  const map = new Map<number, typeof monthSections>();
  monthSections.forEach(sec => {
    if (!map.has(sec.year)) map.set(sec.year, []);
    map.get(sec.year)!.push(sec);
  });
  return Array.from(map.entries())
    .map(([year, months]) => ({
      year,
      months,
      earnings: months.reduce((sum, m) => sum + m.total, 0),
    }))
    .sort((a, b) => b.year - a.year);
}

type FilterMode =
  | { type: 'all' }
  | { type: 'year'; year: number }
  | { type: 'month'; monthKey: string };

function filterLabel(f: FilterMode): string {
  if (f.type === 'all') return 'All Time';
  if (f.type === 'year') return String(f.year);
  return f.monthKey;
}

// ── Filter dropdown sheet ───────────────────────────────────────
const FilterSheet = memo(function FilterSheet({
  visible, onClose, years, current, onSelect,
}: {
  visible: boolean;
  onClose: () => void;
  years: { year: number; months: ReturnType<typeof groupByMonth>; earnings: number }[];
  current: FilterMode;
  onSelect: (f: FilterMode) => void;
}) {
  const isActive = (f: FilterMode) =>
    (f.type === 'all' && current.type === 'all') ||
    (f.type === 'year' && current.type === 'year' && current.year === f.year) ||
    (f.type === 'month' && current.type === 'month' && current.monthKey === f.monthKey);

  return (
    <Modal visible={visible} transparent animationType="fade" onRequestClose={onClose}>
      <TouchableOpacity style={fs.overlay} activeOpacity={1} onPress={onClose}>
        <TouchableOpacity activeOpacity={1} style={fs.sheet}>
          <View style={fs.handle} />
          <Text style={fs.title}>Filter by period</Text>
          <ScrollView showsVerticalScrollIndicator={false} style={{ maxHeight: 420 }}>
            <TouchableOpacity
              style={[fs.row, isActive({ type: 'all' }) && fs.rowActive]}
              onPress={() => { onSelect({ type: 'all' }); onClose(); }}
            >
              <Text style={[fs.rowTxt, isActive({ type: 'all' }) && fs.rowTxtActive]}>All Time</Text>
              {isActive({ type: 'all' }) && <Ionicons name="checkmark" size={16} color={T.coral} />}
            </TouchableOpacity>

            {years.map(y => (
              <View key={y.year} style={fs.yearGroup}>
                <TouchableOpacity
                  style={[fs.row, isActive({ type: 'year', year: y.year }) && fs.rowActive]}
                  onPress={() => { onSelect({ type: 'year', year: y.year }); onClose(); }}
                >
                  <Text style={[fs.yearTxt, isActive({ type: 'year', year: y.year }) && fs.rowTxtActive]}>{y.year}</Text>
                  {isActive({ type: 'year', year: y.year }) && <Ionicons name="checkmark" size={16} color={T.coral} />}
                </TouchableOpacity>
                {y.months.map(m => (
                  <TouchableOpacity
                    key={m.monthKey}
                    style={[fs.subRow, isActive({ type: 'month', monthKey: m.monthKey }) && fs.rowActive]}
                    onPress={() => { onSelect({ type: 'month', monthKey: m.monthKey }); onClose(); }}
                  >
                    <Text style={[fs.rowTxt, isActive({ type: 'month', monthKey: m.monthKey }) && fs.rowTxtActive]}>
                      {MONTH_NAMES[m.month - 1]}
                    </Text>
                    {isActive({ type: 'month', monthKey: m.monthKey }) && <Ionicons name="checkmark" size={16} color={T.coral} />}
                  </TouchableOpacity>
                ))}
              </View>
            ))}
          </ScrollView>
        </TouchableOpacity>
      </TouchableOpacity>
    </Modal>
  );
});

const fs = StyleSheet.create({
  overlay:      { flex: 1, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'flex-end' },
  sheet:        { backgroundColor: T.white, borderTopLeftRadius: 20, borderTopRightRadius: 20, padding: 18, paddingBottom: 28 },
  handle:       { width: 36, height: 4, backgroundColor: T.border, borderRadius: 999, alignSelf: 'center', marginBottom: 14 },
  title:        { fontSize: 15, fontWeight: '800', color: T.ink, marginBottom: 10 },
  row:          { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 11, paddingHorizontal: 10, borderRadius: 10 },
  subRow:       { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 9, paddingHorizontal: 10, marginLeft: 16, borderRadius: 10 },
  rowActive:    { backgroundColor: T.sand },
  rowTxt:       { fontSize: 13, color: T.ink2, fontWeight: '600' },
  rowTxtActive: { color: T.coral, fontWeight: '800' },
  yearGroup:    { marginTop: 4 },
  yearTxt:      { fontSize: 14, color: T.ink, fontWeight: '800' },
});

// One finished tour. memo: changing the period filter only redraws the cards that appear or disappear.
const HistoryCard = memo(function HistoryCard({ booking, onOpen }: { booking: any; onOpen: (b: any) => void }) {
  const type = TYPE_CONFIG[booking.booking_type] ?? TYPE_CONFIG.custom;
  return (
    <TouchableOpacity
      style={s.card}
      onPress={() => onOpen(booking)}
      activeOpacity={0.85}
    >
      <View style={[s.cardIcon, { backgroundColor: type.bg }]}>
        <Text style={s.cardIconTxt}>{type.icon}</Text>
      </View>
      <View style={{ flex: 1 }}>
        <Text style={s.cardLabel} numberOfLines={1}>{booking.label ?? '—'}</Text>
        <Text style={s.cardDate}>{formatTourDate(booking.booking_date)}{booking.end_date && booking.end_date !== booking.booking_date ? ` – ${formatTourDate(booking.end_date)}` : ''}</Text>
      </View>
      <View style={s.cardRight}>
        <Text style={s.cardPrice}>{booking.__share != null ? peso(booking.__share) : '—'}</Text>
        <Text style={s.shareCap}>your share</Text>
        <View style={s.viewRow}>
          <Text style={s.viewTxt}>View</Text>
          <Ionicons name="chevron-forward" size={12} color={T.ink3} />
        </View>
      </View>
    </TouchableOpacity>
  );
});

export default function GuideBookingHistoryScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  // Optional deep-link params from Profile — pre-selects a specific month
  // when tapping an individual month row there (e.g. month=7&year=2026).
  const params = useLocalSearchParams<{ month?: string; year?: string }>();

  const [bookings, setBookings]     = useState<any[]>([]);
  const [loading, setLoading]       = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [filterOpen, setFilterOpen] = useState(false);
  const [loadFailed, setLoadFailed] = useState(false);

  const initialFilter: FilterMode = params.month && params.year
    ? { type: 'month', monthKey: `${MONTH_NAMES[Number(params.month) - 1]} ${params.year}` }
    : { type: 'all' };
  const [filter, setFilter] = useState<FilterMode>(initialFilter);
  // Opened again from the Profile for a different month while this screen is still around: follow it.
  useEffect(() => {
    if (params.month && params.year) setFilter({ type: 'month', monthKey: `${MONTH_NAMES[Number(params.month) - 1]} ${params.year}` });
  }, [params.month, params.year]);

  const alive = useRef(true);
  const sig   = useRef('');   // an unchanged answer from the server redraws nothing
  useEffect(() => { alive.current = true; return () => { alive.current = false; }; }, []);

  const load = useCallback(async () => {
    const [bkRes, earnRes] = await Promise.allSettled([
      guideApi.getBookings('completed'),
      guideApi.getEarnings(),          // the same endpoint (and numbers) as the Earnings screen
    ]);
    if (!alive.current) return;
    if (bkRes.status === 'fulfilled') {
      const data = bkRes.value.data?.data ?? bkRes.value.data ?? [];
      // what the guide earns from each booking: a package's salary, or a custom tour's earning
      const earned = new Map<string, number>();
      if (earnRes.status === 'fulfilled') {
        (earnRes.value.data?.months ?? []).forEach((m: any) =>
          (m.bookings ?? []).forEach((b: any) => earned.set(String(b.id), Number(b.salary ?? b.earning ?? 0))));
      }
      const list = (Array.isArray(data) ? data : []).map((b: any) => ({ ...b, __share: earned.has(String(b.id)) ? earned.get(String(b.id)) : null }));
      const next = list.map((b: any) => `${b.id}|${b.status}|${b.updated_at ?? ''}|${b.__share}`).join(',');
      if (next !== sig.current) { sig.current = next; setBookings(list); }
      setLoadFailed(false);
    } else {
      setLoadFailed(true);
    }
    setLoading(false);
    setRefreshing(false);
  }, []);


  // Reload every time the screen comes back into view, so a tour you just completed shows up at once.
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const allSections = useMemo(() => groupByMonth(bookings), [bookings]);
  const years        = useMemo(() => groupYears(allSections), [allSections]);

  const sections = useMemo(() => {
    if (filter.type === 'all') return allSections;
    if (filter.type === 'year') return allSections.filter(sec => sec.year === filter.year);
    return allSections.filter(sec => sec.monthKey === filter.monthKey);
  }, [allSections, filter]);

  const filteredBookings = useMemo(
    () => sections.flatMap(s => s.data),
    [sections]
  );

  const totalEarnings   = useMemo(() => sumEarnings(filteredBookings), [filteredBookings]);

  const openDetail = useCallback((booking: any) => {
    router.push({
      pathname: `/(guide)/bookings/${booking.id}` as any,
      params: { booking: JSON.stringify(booking) },
    });
  }, [router]);

  const renderItem = useCallback(({ item }: { item: any }) => <HistoryCard booking={item} onOpen={openDetail} />, [openDetail]);

  const filterType = filter.type;
  const renderSectionHeader = useCallback(({ section }: any) => (
    <View style={s.sectionHeader}>
      <View style={{ flex: 1 }}>
        <Text style={s.sectionHeaderTxt}>
          {filterType === 'year' ? MONTH_NAMES[section.month - 1] : section.monthKey}
        </Text>
        <Text style={s.sectionHeaderCount}>
          {section.data.length} {section.data.length === 1 ? 'tour' : 'tours'}
        </Text>
      </View>
      <Text style={s.sectionHeaderAmt}>{peso(section.total)}</Text>
    </View>
  ), [filterType]);

  const closeFilter = useCallback(() => setFilterOpen(false), []);
  const onRefresh   = useCallback(() => { setRefreshing(true); load(); }, [load]);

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
          <Text style={s.headerTitle}>Booking History</Text>
          <View style={{ width: 42 }} />
        </View>

        <View style={s.summaryRow}>
          <View style={s.summaryPill}>
            <Text style={s.summaryVal}>{filteredBookings.length}</Text>
            <Text style={s.summaryLbl}>Completed Tours</Text>
          </View>
          <View style={s.summaryDivider} />
          <View style={s.summaryPill}>
            <Text style={s.summaryVal}>{peso(totalEarnings)}</Text>
            <Text style={s.summaryLbl}>Total Earned</Text>
          </View>
        </View>
      </LinearGradient>

      {/* Period filter dropdown trigger */}
      {allSections.length > 0 && (
        <View style={s.filterBar}>
          <TouchableOpacity style={s.filterTrigger} onPress={() => setFilterOpen(true)} activeOpacity={0.8}>
            <Ionicons name="calendar-outline" size={14} color={T.coral} />
            <Text style={s.filterTriggerTxt}>{filterLabel(filter)}</Text>
            <Ionicons name="chevron-down" size={14} color={T.ink3} />
          </TouchableOpacity>
        </View>
      )}

      <FilterSheet
        visible={filterOpen}
        onClose={closeFilter}
        years={years}
        current={filter}
        onSelect={setFilter}
      />

      <SectionList
        sections={sections}
        keyExtractor={item => item.id}
        contentContainerStyle={s.list}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={onRefresh}
            tintColor={T.coral}
          />
        }
        renderSectionHeader={filterType === 'all' || filterType === 'year' ? renderSectionHeader : undefined}
        ListEmptyComponent={
          loadFailed ? (
            <TouchableOpacity style={s.empty} onPress={() => { setLoading(true); load(); }} activeOpacity={0.8}>
              <Ionicons name="cloud-offline-outline" size={48} color={T.ink3} />
              <Text style={s.emptyTitle}>Couldn’t load your history</Text>
              <Text style={s.emptySub}>Check your connection and tap to try again.</Text>
            </TouchableOpacity>
          ) : (
            <View style={s.empty}>
              <Ionicons name="trophy-outline" size={48} color={T.ink3} />
              <Text style={s.emptyTitle}>
                {filter.type === 'all' ? 'No completed tours yet' : `No tours in ${filterLabel(filter)}`}
              </Text>
              <Text style={s.emptySub}>
                {filter.type === 'all'
                  ? 'Tours you finish will show up here, grouped by month.'
                  : 'Try a different period, or view All Time.'}
              </Text>
            </View>
          )
        }

        renderItem={renderItem}
        initialNumToRender={10}
        windowSize={7}
        removeClippedSubviews
      />
    </View>
  );
}

const s = StyleSheet.create({
  root:              { flex: 1, backgroundColor: T.bg },
  center:            { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:            { paddingHorizontal: 16, paddingBottom: 16, paddingTop: 12 },
  headerRow:         { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 14 },
  backBtn:           { width: 42, height: 42, justifyContent: 'center', alignItems: 'center' },
  headerTitle:       { fontSize: 17, fontWeight: '700', color: T.white },

  summaryRow:        { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.15)', borderRadius: 14, padding: 12, alignItems: 'center' },
  summaryPill:       { flex: 1, alignItems: 'center', gap: 2 },
  summaryVal:        { fontSize: 18, fontWeight: '800', color: T.white },
  summaryLbl:        { fontSize: 10, color: 'rgba(255,255,255,0.65)', fontWeight: '600' },
  summaryDivider:    { width: 1, height: 30, backgroundColor: 'rgba(255,255,255,0.2)' },

  filterBar:         { backgroundColor: T.white, borderBottomWidth: 1, borderBottomColor: T.border, paddingHorizontal: 16, paddingVertical: 10 },
  filterTrigger:     { flexDirection: 'row', alignItems: 'center', gap: 7, alignSelf: 'flex-start', backgroundColor: T.sand, borderWidth: 1.5, borderColor: T.border, borderRadius: 999, paddingHorizontal: 13, paddingVertical: 7 },
  filterTriggerTxt:  { fontSize: 12.5, fontWeight: '700', color: T.ink },

  list:              { padding: 16, paddingBottom: 32 },
  sectionHeader:     { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: 18, marginBottom: 10, gap: 8 },
  sectionHeaderTxt:  { fontSize: 15, fontWeight: '800', color: T.ink },
  sectionHeaderCount:{ fontSize: 12, color: T.ink3, fontWeight: '600', marginTop: 1 },
  sectionHeaderAmt:  { fontSize: 14, fontWeight: '800', color: T.coral },

  empty:             { alignItems: 'center', paddingVertical: 60 },
  emptyTitle:        { fontSize: 16, fontWeight: '700', color: T.ink, marginTop: 12 },
  emptySub:          { fontSize: 13, color: T.ink3, textAlign: 'center', marginTop: 6, lineHeight: 20, paddingHorizontal: 24 },

  card:              { flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: T.white, borderRadius: 12, padding: 10, borderWidth: 1, borderColor: T.border, marginBottom: 8 },
  cardIcon:          { width: 36, height: 36, borderRadius: 10, justifyContent: 'center', alignItems: 'center' },
  cardIconTxt:       { fontSize: 16 },
  cardLabel:         { fontSize: 13.5, fontWeight: '700', color: T.ink },
  cardDate:          { fontSize: 11.5, color: T.ink3, marginTop: 1 },
  cardRight:         { alignItems: 'flex-end', gap: 2 },
  cardPrice:         { fontSize: 14, fontWeight: '800', color: T.coral },
  viewRow:           { flexDirection: 'row', alignItems: 'center', gap: 2 },
  viewTxt:           { fontSize: 10.5, color: T.ink3, fontWeight: '600' },
  shareCap:          { fontSize: 9.5, color: T.ink3, fontWeight: '600' },
});