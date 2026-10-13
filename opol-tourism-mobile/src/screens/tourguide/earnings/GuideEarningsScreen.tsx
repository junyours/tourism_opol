import React, { useState, useCallback, useMemo, useRef, useEffect, memo } from 'react';
import {
  View, Text, StyleSheet, ScrollView, TouchableOpacity, ActivityIndicator,
  RefreshControl, useWindowDimensions,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router, useFocusEffect } from 'expo-router';
import { guideApi } from '../../../services/guideApi';

const T = {
  coral: '#e85d4f', coralDk: '#c73e2f', ink: '#2d1f1c', ink2: '#5c4038', ink3: '#9b7b6e',
  sand: '#fff0ee', border: '#fce4e1', white: '#ffffff', bg: '#fff8f7', success: '#0e9f6e',
  teal: '#c73e2f', pkg: '#7c3aed', cus: '#2563eb', onHand: '#b45309',
};

type Booking = {
  id: string; booking_type: 'package' | 'custom'; label: string;
  booking_date: string | null; end_date: string | null; total_price: number;
  // package
  salary?: number; remaining?: number;
  // custom booking
  earning?: number; services_total?: number; days?: number; rate_per_day?: number;
  in_system?: number; on_hand?: number; places?: string[];
};

type Month = {
  month: string; month_label: string;
  salary: number; package_sales: number; salary_remaining: number; package_count: number;
  earning_total: number; earning_in_system: number; earning_on_hand: number; services_total: number; custom_count: number;
  sub_total: number; bookings: Booking[];
};

const peso = (n: number) =>
  `₱${Number(n ?? 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

const MONTH_LABELS: Record<string, string> = {
  '01': 'Jan', '02': 'Feb', '03': 'Mar', '04': 'Apr', '05': 'May', '06': 'Jun',
  '07': 'Jul', '08': 'Aug', '09': 'Sep', '10': 'Oct', '11': 'Nov', '12': 'Dec',
};

// Builds the Year/Month picker options from whatever months actually have
// data — so the filter never offers a year/month with nothing in it, and
// needs no server round-trip since the full breakdown is already loaded.
function useMonthFilter(months: Month[]) {
  const [year, setYear]   = useState<string>('all');
  const [month, setMonth] = useState<string>('all');

  const years = useMemo(() => Array.from(new Set(months.map((m) => m.month.slice(0, 4)))).sort().reverse(), [months]);
  const monthsInYear = useMemo(() => year === 'all'
    ? []
    : months.filter((m) => m.month.slice(0, 4) === year).map((m) => m.month.slice(5, 7)).sort(), [months, year]);

  const filtered = useMemo(() => months.filter((m) => {
    if (year !== 'all' && m.month.slice(0, 4) !== year) return false;
    if (month !== 'all' && m.month.slice(5, 7) !== month) return false;
    return true;
  }), [months, year, month]);

  return { year, setYear, month, setMonth, years, monthsInYear, filtered };
}

// The summary card always describes exactly what is listed below it: add up the
// months currently shown (so picking a year or month re-scopes it too).
function sumMonths(ms: Month[]) {
  const z = { salary: 0, pkgSales: 0, remaining: 0, pkgCount: 0, earning: 0, inSystem: 0, onHand: 0, services: 0, cusCount: 0 };
  for (const m of ms) {
    z.salary += m.salary ?? 0;           z.pkgSales += m.package_sales ?? 0;
    z.remaining += m.salary_remaining ?? 0; z.pkgCount += m.package_count ?? 0;
    z.earning += m.earning_total ?? 0;   z.inSystem += m.earning_in_system ?? 0;
    z.onHand += m.earning_on_hand ?? 0;  z.services += m.services_total ?? 0;
    z.cusCount += m.custom_count ?? 0;
  }
  const r = (n: number) => Math.round(n * 100) / 100;
  return {
    salary: r(z.salary), pkgSales: r(z.pkgSales), remaining: r(z.remaining), pkgCount: z.pkgCount,
    earning: r(z.earning), inSystem: r(z.inSystem), onHand: r(z.onHand), services: r(z.services), cusCount: z.cusCount,
    total: r(z.salary + z.earning),
  };
}
type Sum = ReturnType<typeof sumMonths>;

// "Sep 10, 2026" + "Sep 12, 2026"  ->  "Sep 10 – Sep 12, 2026" (shorter on a phone)
function fmtRange(a: string | null, b: string | null): string {
  if (!a) return '—';
  if (!b || b === a) return a;
  const [a0, ay] = a.split(', '); const [b0, by] = b.split(', ');
  return ay && ay === by ? `${a0} – ${b0}, ${ay}` : `${a} – ${b}`;
}

// ── Small building blocks ─────────────────────────────────────────

// Purple = package, cyan = custom booking: how big each share of the total is.
function SplitBar({ pkg, custom, thin }: { pkg: number; custom: number; thin?: boolean }) {
  if (pkg + custom <= 0) return null;
  return (
    <View style={[s.bar, thin && s.barThin]}>
      {pkg > 0 && <View style={{ flex: pkg, backgroundColor: T.pkg }} />}
      {custom > 0 && <View style={{ flex: custom, backgroundColor: T.cus }} />}
    </View>
  );
}

function Line({ label, pct, pctColor, value, valueColor, main }: {
  label: string; pct?: string; pctColor?: string; value: string; valueColor?: string; main?: boolean;
}) {
  return (
    <View style={[s.line, main && s.lineMain]}>
      <View style={s.lineLeft}>
        {!!pct && <Text style={[s.pct, { color: pctColor }]}>{pct}</Text>}
        <Text style={[s.lineLabel, main && s.lineLabelMain]}>{label}</Text>
      </View>
      <Text style={[s.lineValue, main && s.lineValueMain, !!valueColor && { color: valueColor }]}>{value}</Text>
    </View>
  );
}

// The two boxes: Package Booking (total package, 20% salary, 80% remaining) and
// Custom Booking (full earning, 20% in-system, 80% on-hand). Only kinds that exist show.
const Tiles = memo(function Tiles({ n }: { n: Sum }) {
  const { width } = useWindowDimensions();
  const wide = width >= 560;                       // tablet: side by side; phone: stacked
  if (!n.pkgCount && !n.cusCount) return null;
  return (
    <View style={[s.tiles, wide && s.tilesRow]}>
      {n.pkgCount > 0 && (
        <View style={[s.tile, { backgroundColor: 'rgba(124,58,237,0.05)', borderColor: 'rgba(124,58,237,0.22)' }, wide && { flex: 1 }]}>
          <View style={s.tileHead}>
            <View style={s.tileTitleRow}><Ionicons name="cube-outline" size={15} color={T.pkg} /><Text style={[s.tileTitle, { color: T.pkg }]}>Package Booking</Text></View>
            <View style={[s.count, { borderColor: T.pkg }]}><Text style={[s.countTxt, { color: T.pkg }]}>{n.pkgCount}</Text></View>
          </View>
          <Line main label="Total package" value={peso(n.pkgSales)} />
          <Line pct="20%" pctColor={T.pkg} label="Salary" value={peso(n.salary)} valueColor={T.pkg} />
          <Line pct="80%" pctColor={T.ink3} label="Remaining" value={peso(n.remaining)} valueColor={T.ink3} />
        </View>
      )}
      {n.cusCount > 0 && (
        <View style={[s.tile, { backgroundColor: 'rgba(37,99,235,0.05)', borderColor: 'rgba(37,99,235,0.22)' }, wide && { flex: 1 }]}>
          <View style={s.tileHead}>
            <View style={s.tileTitleRow}><Ionicons name="map-outline" size={15} color={T.cus} /><Text style={[s.tileTitle, { color: T.cus }]}>Custom Booking</Text></View>
            <View style={[s.count, { borderColor: T.cus }]}><Text style={[s.countTxt, { color: T.cus }]}>{n.cusCount}</Text></View>
          </View>
          <Line main label="Full earning" value={peso(n.earning)} />
          <Line pct="20%" pctColor={T.teal} label="In-System" value={peso(n.inSystem)} valueColor={T.teal} />
          <Line pct="80%" pctColor={T.onHand} label="On-Hand" value={peso(n.onHand)} valueColor={T.onHand} />
        </View>
      )}
    </View>
  );
});

// One short row per booking, written as a formula:
//   Custom Booking      Sep 10 – Sep 12, 2026
//   3 days × ₱500.00 = ₱1,500.00 · 20% = ₱300.00 · 80% = ₱1,200.00
//   Island Hop          Sep 05, 2026
//   ₱2,000.00 × 20% = ₱400.00 · 80% = ₱1,600.00
const BookingRow = memo(function BookingRow({ b }: { b: Booking }) {
  const isCustom = b.booking_type === 'custom';
  const accent = isCustom ? T.cus : T.pkg;
  const places = b.places ?? [];
  const placesShort = places.length
    ? places.slice(0, 2).join(', ') + (places.length > 2 ? ` +${places.length - 2} more` : '')
    : '';
  return (
    <View style={[s.book, { borderLeftColor: accent }]}>
      <View style={s.bookTop}>
        <Text style={[s.bookName, { color: isCustom ? T.cus : T.ink }]} numberOfLines={1}>{isCustom ? 'Custom Booking' : b.label}</Text>
        <Text style={s.bookDate}>{fmtRange(b.booking_date, b.end_date)}</Text>
      </View>
      {isCustom ? (
        <Text style={s.bookFormula}>
          {`${b.days ?? 1} day${(b.days ?? 1) !== 1 ? 's' : ''} × ${peso(b.rate_per_day ?? 0)} = `}
          <Text style={{ fontWeight: '800', color: T.cus }}>{peso(b.earning ?? 0)}</Text>
          {' · '}<Text style={{ color: T.teal }}>{`20% = ${peso(b.in_system ?? 0)}`}</Text>
          {' · '}<Text style={{ color: T.onHand }}>{`80% = ${peso(b.on_hand ?? 0)}`}</Text>
        </Text>
      ) : (
        <Text style={s.bookFormula}>
          {`${peso(b.total_price)} × 20% = `}
          <Text style={{ fontWeight: '800', color: T.pkg }}>{peso(b.salary ?? 0)}</Text>
          {' · '}<Text style={{ color: T.ink3 }}>{`80% = ${peso(b.remaining ?? 0)}`}</Text>
        </Text>
      )}
      {isCustom && !!placesShort && (
        <View style={s.bookPlaces}>
          <Ionicons name="location-outline" size={11} color={T.ink3} />
          <Text style={s.bookPlacesTxt} numberOfLines={1}>{placesShort}</Text>
        </View>
      )}
    </View>
  );
});

const MonthCard = memo(function MonthCard({ m, open, onToggle }: { m: Month; open: boolean; onToggle: (key: string) => void }) {
  const n = useMemo(() => sumMonths([m]), [m]);
  const count = n.pkgCount + n.cusCount;
  return (
    <View style={s.monthCard}>
      <TouchableOpacity style={s.monthHead} onPress={() => onToggle(m.month)} activeOpacity={0.8}>
        <View style={[s.chev, open && s.chevOpen]}>
          <Ionicons name={open ? 'chevron-down' : 'chevron-forward'} size={13} color={open ? T.white : T.ink3} />
        </View>
        <View style={{ flex: 1 }}>
          <Text style={s.monthName}>{m.month_label}</Text>
          {count > 0 && <Text style={s.monthSub}>{count} booking{count !== 1 ? 's' : ''}</Text>}
        </View>
        <Text style={s.monthTotal}>{peso(n.total)}</Text>
      </TouchableOpacity>

      <View style={s.monthMid}><SplitBar pkg={n.salary} custom={n.earning} thin /></View>
      <View style={s.legend}>
        <View style={s.legendItem}><View style={[s.dot, { backgroundColor: T.pkg }]} /><Text style={s.legendTxt}>Salary <Text style={s.legendB}>{peso(n.salary)}</Text></Text></View>
        <View style={s.legendItem}><View style={[s.dot, { backgroundColor: T.cus }]} /><Text style={s.legendTxt}>Earning <Text style={s.legendB}>{peso(n.earning)}</Text></Text></View>
      </View>

      {open && (
        <View style={s.monthBody}>
          <Tiles n={n} />
          <View style={s.sumTotal}>
            <Text style={s.sumTotalLabel}>Total Salary/Earnings</Text>
            <Text style={s.sumTotalVal}>
              {n.pkgCount > 0 && n.cusCount > 0
                ? <>{peso(n.salary)} + {peso(n.earning)} = </>
                : null}
              <Text style={{ fontWeight: '800' }}>{peso(n.total)}</Text>
            </Text>
          </View>
          {/* Older servers don't send per-booking detail — then there is simply no list. */}
          {(m.bookings ?? []).length > 0 && (
            <>
              <Text style={s.sec}>BOOKINGS</Text>
              {(m.bookings ?? []).map((b) => <BookingRow key={b.id} b={b} />)}
            </>
          )}
        </View>
      )}
    </View>
  );
});

// ── Screen ────────────────────────────────────────────────────────
export default function GuideEarningsScreen() {
  const insets = useSafeAreaInsets();
  const [months, setMonths] = useState<Month[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [expanded, setExpanded] = useState<string | null>(null);
  const filter = useMonthFilter(months);

  const alive = useRef(true);
  const sig   = useRef('');   // an unchanged answer from the server redraws nothing
  useEffect(() => { alive.current = true; return () => { alive.current = false; }; }, []);

  const load = useCallback(async () => {
    try {
      const res = await guideApi.getEarnings();
      if (!alive.current) return;
      const list = res.data?.months ?? [];
      const next = JSON.stringify(list);
      if (next !== sig.current) { sig.current = next; setMonths(list); }
    } catch (e) {
      console.warn('GuideEarnings load error', e);
    } finally {
      if (alive.current) { setLoading(false); setRefreshing(false); }
    }
  }, []);

  useFocusEffect(useCallback(() => { load(); }, [load]));

  const shown = filter.filtered;
  const sum = useMemo(() => sumMonths(shown), [shown]);
  const toggleMonth = useCallback((key: string) => setExpanded(e => (e === key ? null : key)), []);
  const onRefresh = useCallback(() => { setRefreshing(true); load(); }, [load]);

  if (loading) {
    return <View style={s.center}><ActivityIndicator size="large" color={T.coral} /></View>;
  }

  const scope = filter.year === 'all' ? 'All time'
    : filter.month === 'all' ? filter.year
    : `${MONTH_LABELS[filter.month]} ${filter.year}`;
  const bookingCount = sum.pkgCount + sum.cusCount;

  return (
    <View style={[s.root, { paddingTop: insets.top }]}>
      <LinearGradient colors={[T.coralDk, T.coral]} style={s.header}>
        <TouchableOpacity onPress={() => router.back()} style={s.backBtn}>
          <Ionicons name="arrow-back" size={22} color={T.white} />
        </TouchableOpacity>
        <Text style={s.headerTitle}>Salary & Earnings</Text>
        <View style={{ width: 36 }} />
      </LinearGradient>

      <ScrollView
        contentContainerStyle={s.scroll}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={T.coral} />}
      >
        {months.length === 0 ? (
          <View style={s.empty}>
            <Ionicons name="wallet-outline" size={44} color={T.ink3} />
            <Text style={s.emptyTitle}>No earnings yet</Text>
            <Text style={s.emptySub}>Paid tours will show up here, grouped by month.</Text>
          </View>
        ) : (
          <>
            {/* ── Earnings Summary ── */}
            <View style={s.sumCard}>
              <View style={s.sumHead}>
                <View style={{ flex: 1 }}>
                  <Text style={s.sumTitle}>Earnings Summary</Text>
                  <Text style={s.sumSub}>{scope}{bookingCount > 0 ? ` · ${bookingCount} booking${bookingCount !== 1 ? 's' : ''}` : ''}</Text>
                </View>
                <View style={{ alignItems: 'flex-end' }}>
                  <Text style={s.totalLabel}>TOTAL SALARY/EARNINGS</Text>
                  <Text style={s.totalValue}>{peso(sum.total)}</Text>
                </View>
              </View>
              <SplitBar pkg={sum.salary} custom={sum.earning} />
              <Tiles n={sum} />
              <Text style={s.note}>Salary is 20% of package sales · a Custom Booking's earning is split 20% in-system / 80% on-hand</Text>
            </View>

            {/* ── Year / Month filter ── */}
            <View style={s.filterWrap}>
              <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }}>
                <TouchableOpacity
                  style={[s.chip, filter.year === 'all' && s.chipActive]}
                  onPress={() => { filter.setYear('all'); filter.setMonth('all'); }}
                >
                  <Text style={[s.chipTxt, filter.year === 'all' && s.chipTxtActive]}>All Years</Text>
                </TouchableOpacity>
                {filter.years.map((y) => (
                  <TouchableOpacity key={y} style={[s.chip, filter.year === y && s.chipActive]}
                    onPress={() => { filter.setYear(y); filter.setMonth('all'); }}>
                    <Text style={[s.chipTxt, filter.year === y && s.chipTxtActive]}>{y}</Text>
                  </TouchableOpacity>
                ))}
              </ScrollView>
              {filter.year !== 'all' && filter.monthsInYear.length > 1 && (
                <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8, marginTop: 8 }}>
                  <TouchableOpacity style={[s.chip, filter.month === 'all' && s.chipActive]} onPress={() => filter.setMonth('all')}>
                    <Text style={[s.chipTxt, filter.month === 'all' && s.chipTxtActive]}>All Months</Text>
                  </TouchableOpacity>
                  {filter.monthsInYear.map((mo) => (
                    <TouchableOpacity key={mo} style={[s.chip, filter.month === mo && s.chipActive]} onPress={() => filter.setMonth(mo)}>
                      <Text style={[s.chipTxt, filter.month === mo && s.chipTxtActive]}>{MONTH_LABELS[mo]}</Text>
                    </TouchableOpacity>
                  ))}
                </ScrollView>
              )}
            </View>

            {/* ── By month ── */}
            <Text style={s.sectionTitle}>BY MONTH</Text>
            {shown.length === 0 && (
              <View style={s.empty}>
                <Ionicons name="filter-outline" size={40} color={T.ink3} />
                <Text style={s.emptyTitle}>No earnings for this period</Text>
                <Text style={s.emptySub}>Try a different year or month.</Text>
              </View>
            )}
            {shown.map((m) => (
              <MonthCard key={m.month} m={m} open={expanded === m.month} onToggle={toggleMonth} />
            ))}
          </>
        )}
      </ScrollView>
    </View>
  );
}

const s = StyleSheet.create({
  root: { flex: 1, backgroundColor: T.bg },
  center: { flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: T.bg },
  header: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingVertical: 14 },
  headerTitle: { color: T.white, fontWeight: '800', fontSize: 17 },
  backBtn: { width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },
  scroll: { padding: 16, paddingBottom: 40 },

  // summary card
  sumCard: { backgroundColor: T.white, borderRadius: 20, padding: 16, borderWidth: 1, borderColor: T.border, marginBottom: 14,
             shadowColor: '#2d1f1c', shadowOpacity: 0.07, shadowRadius: 12, shadowOffset: { width: 0, height: 4 }, elevation: 3 },
  sumHead: { flexDirection: 'row', alignItems: 'flex-end', gap: 10 },
  sumTitle: { fontSize: 17, fontWeight: '800', color: T.ink },
  sumSub: { fontSize: 11.5, color: T.ink3, marginTop: 2 },
  totalLabel: { fontSize: 9.5, fontWeight: '700', letterSpacing: 0.6, color: T.ink3 },
  totalValue: { fontSize: 24, fontWeight: '900', color: T.teal, lineHeight: 28 },
  note: { fontSize: 10.5, color: T.ink3, marginTop: 10, lineHeight: 15 },

  bar: { flexDirection: 'row', height: 8, borderRadius: 99, overflow: 'hidden', backgroundColor: '#f3ece6', marginVertical: 12 },
  barThin: { height: 5, marginVertical: 2 },

  // tiles
  tiles: { gap: 10 },
  tilesRow: { flexDirection: 'row' },
  tile: { borderRadius: 14, borderWidth: 1, padding: 12 },
  tileHead: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 6 },
  tileTitleRow: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  tileTitle: { fontSize: 13, fontWeight: '800' },
  count: { minWidth: 20, paddingHorizontal: 6, borderRadius: 99, borderWidth: 1, backgroundColor: T.white, alignItems: 'center' },
  countTxt: { fontSize: 10.5, fontWeight: '800' },
  line: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 3 },
  lineMain: { borderBottomWidth: 1, borderBottomColor: 'rgba(45,31,28,0.12)', paddingBottom: 6, marginBottom: 3 },
  lineLeft: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  pct: { fontSize: 12, fontWeight: '900', minWidth: 30 },
  lineLabel: { fontSize: 12.5, color: T.ink2 },
  lineLabelMain: { fontWeight: '700' },
  lineValue: { fontSize: 12.5, fontWeight: '800', color: T.ink2 },
  lineValueMain: { fontSize: 14, color: T.ink },

  // filter
  filterWrap: { marginBottom: 14 },
  chip: { paddingHorizontal: 14, paddingVertical: 7, borderRadius: 99, backgroundColor: T.white, borderWidth: 1, borderColor: T.border },
  chipActive: { backgroundColor: T.coral, borderColor: T.coral },
  chipTxt: { fontSize: 12.5, fontWeight: '700', color: T.ink2 },
  chipTxtActive: { color: T.white },
  sectionTitle: { fontSize: 11, fontWeight: '800', color: T.ink3, letterSpacing: 0.8, marginBottom: 10 },

  empty: { alignItems: 'center', paddingVertical: 36 },
  emptyTitle: { fontSize: 15, fontWeight: '700', color: T.ink, marginTop: 10 },
  emptySub: { fontSize: 12.5, color: T.ink3, marginTop: 4, textAlign: 'center' },

  // month card
  monthCard: { backgroundColor: T.white, borderRadius: 16, borderWidth: 1, borderColor: T.border, marginBottom: 10, overflow: 'hidden' },
  monthHead: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 14, paddingTop: 13, paddingBottom: 6 },
  chev: { width: 24, height: 24, borderRadius: 12, backgroundColor: '#f5ede7', justifyContent: 'center', alignItems: 'center' },
  chevOpen: { backgroundColor: T.teal },
  monthName: { fontSize: 15, fontWeight: '800', color: T.ink },
  monthSub: { fontSize: 11, color: T.ink3 },
  monthTotal: { fontSize: 16, fontWeight: '900', color: T.teal },
  monthMid: { paddingHorizontal: 14, paddingLeft: 48 },
  legend: { flexDirection: 'row', flexWrap: 'wrap', gap: 14, paddingHorizontal: 14, paddingLeft: 48, paddingTop: 4, paddingBottom: 12 },
  legendItem: { flexDirection: 'row', alignItems: 'center' },
  dot: { width: 7, height: 7, borderRadius: 4, marginRight: 5 },
  legendTxt: { fontSize: 11.5, color: '#7a5f54' },
  legendB: { fontWeight: '800', color: T.ink },
  monthBody: { paddingHorizontal: 14, paddingBottom: 14, paddingTop: 10, borderTopWidth: 1, borderTopColor: T.border, borderStyle: 'dashed', backgroundColor: '#fefcf8' },
  sumTotal: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 6, marginTop: 10,
              paddingHorizontal: 12, paddingVertical: 8, borderRadius: 12, backgroundColor: 'rgba(199,62,47,0.08)', borderWidth: 1, borderColor: 'rgba(199,62,47,0.2)' },
  sumTotalLabel: { fontSize: 12, fontWeight: '700', color: T.teal },
  sumTotalVal: { fontSize: 12.5, fontWeight: '600', color: T.teal },
  sec: { fontSize: 10, fontWeight: '800', letterSpacing: 0.8, color: T.ink3, marginTop: 14 },

  // booking row
  book: { borderLeftWidth: 3, borderRadius: 10, backgroundColor: T.white, paddingVertical: 8, paddingHorizontal: 11, marginTop: 8,
          shadowColor: '#2d1f1c', shadowOpacity: 0.05, shadowRadius: 4, shadowOffset: { width: 0, height: 1 }, elevation: 1 },
  bookTop: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 6 },
  bookName: { fontSize: 13, fontWeight: '800', flexShrink: 1 },
  bookDate: { fontSize: 11, color: T.ink3 },
  bookFormula: { fontSize: 12, color: T.ink2, lineHeight: 18, marginTop: 2 },
  bookPlaces: { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 3 },
  bookPlacesTxt: { fontSize: 11, color: T.ink3, flex: 1 },
});