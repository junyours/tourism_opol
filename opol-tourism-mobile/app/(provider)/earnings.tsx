import React, { useState, useCallback, useMemo, useRef, useEffect, memo } from 'react';
import {
  View, Text, StyleSheet, ScrollView, TouchableOpacity, ActivityIndicator,
  RefreshControl, useWindowDimensions,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router, useFocusEffect } from 'expo-router';
import { providerApi } from '../../src/services/providerApi';
import { COLORS } from '../../src/constants/theme';

const P = {
  cus: '#2563eb',      // a service on a Custom Booking
  svc: '#7c3aed',      // a plain Service Booking
  inSys: '#c73e2f',    // 20% — paid through the app
  onHand: '#b45309',   // 80% — collected in person
  teal: '#c73e2f',
  border: '#eee',
  card: '#ffffff',
  bg: '#f8f9fa',
};

type Booking = {
  id: string; booking_type: 'custom' | 'service_only'; label: string;
  booking_date: string | null; end_date: string | null;
  services: { name: string; amount: number }[];
  amount: number; in_system: number; on_hand: number;
};

type Month = {
  month: string; month_label: string;
  earning_total: number; earning_in_system: number; earning_on_hand: number;
  custom_count: number;  custom_total: number;  custom_in_system: number;  custom_on_hand: number;
  service_count: number; service_total: number; service_in_system: number; service_on_hand: number;
  bookings: Booking[];
};

const peso = (n: number) =>
  `₱${Number(n ?? 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

const MONTH_LABELS: Record<string, string> = {
  '01': 'Jan', '02': 'Feb', '03': 'Mar', '04': 'Apr', '05': 'May', '06': 'Jun',
  '07': 'Jul', '08': 'Aug', '09': 'Sep', '10': 'Oct', '11': 'Nov', '12': 'Dec',
};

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
  const z = { cusCount: 0, cus: 0, cusIn: 0, cusOn: 0, svcCount: 0, svc: 0, svcIn: 0, svcOn: 0, total: 0, inSystem: 0, onHand: 0 };
  for (const m of ms) {
    // The overall figures come from the three fields EVERY version of the server sends,
    // so an app newer than the server still shows the right money (just without the
    // per-type boxes, which need the newer fields below).
    z.total += m.earning_total ?? 0;  z.inSystem += m.earning_in_system ?? 0;  z.onHand += m.earning_on_hand ?? 0;
    z.cusCount += m.custom_count ?? 0;  z.cus += m.custom_total ?? 0;  z.cusIn += m.custom_in_system ?? 0;  z.cusOn += m.custom_on_hand ?? 0;
    z.svcCount += m.service_count ?? 0; z.svc += m.service_total ?? 0; z.svcIn += m.service_in_system ?? 0; z.svcOn += m.service_on_hand ?? 0;
  }
  const r = (n: number) => Math.round(n * 100) / 100;
  return {
    cusCount: z.cusCount, cus: r(z.cus), cusIn: r(z.cusIn), cusOn: r(z.cusOn),
    svcCount: z.svcCount, svc: r(z.svc), svcIn: r(z.svcIn), svcOn: r(z.svcOn),
    total: r(z.total), inSystem: r(z.inSystem), onHand: r(z.onHand),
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

// Cyan = Custom Booking, purple = Service Booking: how big each share of the total is.
function SplitBar({ cus, svc, thin }: { cus: number; svc: number; thin?: boolean }) {
  if (cus + svc <= 0) return null;
  return (
    <View style={[s.bar, thin && s.barThin]}>
      {cus > 0 && <View style={{ flex: cus, backgroundColor: P.cus }} />}
      {svc > 0 && <View style={{ flex: svc, backgroundColor: P.svc }} />}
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

// One box per kind of booking: the full amount, the 20% paid through the app
// (In-System) and the 80% you collect in person (On-Hand). Only kinds that exist show.
function Tiles({ n }: { n: Sum }) {
  const { width } = useWindowDimensions();
  const wide = width >= 560;                       // tablet: side by side; phone: stacked
  if (!n.cusCount && !n.svcCount) return null;

  const tile = (kind: 'cus' | 'svc') => {
    const isCus = kind === 'cus';
    const color = isCus ? P.cus : P.svc;
    const count = isCus ? n.cusCount : n.svcCount;
    return (
      <View
        key={kind}
        style={[s.tile, { backgroundColor: isCus ? 'rgba(37,99,235,0.05)' : 'rgba(124,58,237,0.05)',
                          borderColor: isCus ? 'rgba(37,99,235,0.22)' : 'rgba(124,58,237,0.22)' }, wide && { flex: 1 }]}
      >
        <View style={s.tileHead}>
          <View style={s.tileTitleRow}>
            <Ionicons name={isCus ? 'map-outline' : 'construct-outline'} size={15} color={color} />
            <Text style={[s.tileTitle, { color }]}>{isCus ? 'Custom Booking' : 'Service Booking'}</Text>
          </View>
          <View style={[s.count, { borderColor: color }]}><Text style={[s.countTxt, { color }]}>{count}</Text></View>
        </View>
        <Line main label="Full earning" value={peso(isCus ? n.cus : n.svc)} />
        <Line pct="20%" pctColor={P.inSys} label="In-System" value={peso(isCus ? n.cusIn : n.svcIn)} valueColor={P.inSys} />
        <Line pct="80%" pctColor={P.onHand} label="On-Hand" value={peso(isCus ? n.cusOn : n.svcOn)} valueColor={P.onHand} />
      </View>
    );
  };

  return (
    <View style={[s.tiles, wide && s.tilesRow]}>
      {n.cusCount > 0 && tile('cus')}
      {n.svcCount > 0 && tile('svc')}
    </View>
  );
}

// One short row per booking, written as a formula:
//   Custom Booking        Sep 10 – Sep 12, 2026
//   Van Transfer + Beach Hotel
//   ₱2,000.00 × 20% = ₱400.00 · 80% = ₱1,600.00
const BookingRow = memo(function BookingRow({ b }: { b: Booking }) {
  const isCus = b.booking_type === 'custom';
  const accent = isCus ? P.cus : P.svc;
  const names = (b.services ?? []).map((x) => x.name).join(' + ');
  return (
    <View style={[s.book, { borderLeftColor: accent }]}>
      <View style={s.bookTop}>
        <Text style={[s.bookName, { color: accent }]} numberOfLines={1}>{isCus ? 'Custom Booking' : 'Service Booking'}</Text>
        <Text style={s.bookDate}>{fmtRange(b.booking_date, b.end_date)}</Text>
      </View>
      {!!names && <Text style={s.bookServices} numberOfLines={1}>{names}</Text>}
      <Text style={s.bookFormula}>
        {`${peso(b.amount)} × 20% = `}
        <Text style={{ fontWeight: '800', color: P.inSys }}>{peso(b.in_system)}</Text>
        {' · '}<Text style={{ color: P.onHand }}>{`80% = ${peso(b.on_hand)}`}</Text>
      </Text>
    </View>
  );
});

// memo: opening one month no longer re-renders every other month card (onToggle takes the month key).
const MonthCard = memo(function MonthCard({ m, open, onToggle }: { m: Month; open: boolean; onToggle: (key: string) => void }) {
  const n = useMemo(() => sumMonths([m]), [m]);
  const count = n.cusCount + n.svcCount;
  return (
    <View style={s.monthCard}>
      <TouchableOpacity style={s.monthHead} onPress={() => onToggle(m.month)} activeOpacity={0.8}>
        <View style={[s.chev, open && s.chevOpen]}>
          <Ionicons name={open ? 'chevron-down' : 'chevron-forward'} size={13} color={open ? '#fff' : COLORS.textMuted} />
        </View>
        <View style={{ flex: 1 }}>
          <Text style={s.monthName}>{m.month_label}</Text>
          {count > 0 && <Text style={s.monthSub}>{count} booking{count !== 1 ? 's' : ''}</Text>}
        </View>
        <Text style={s.monthTotal}>{peso(n.total)}</Text>
      </TouchableOpacity>

      <View style={s.monthMid}><SplitBar cus={n.cus} svc={n.svc} thin /></View>
      <View style={s.legend}>
        <View style={s.legendItem}><View style={[s.dot, { backgroundColor: P.inSys }]} /><Text style={s.legendTxt}>20% <Text style={s.legendB}>{peso(n.inSystem)}</Text></Text></View>
        <View style={s.legendItem}><View style={[s.dot, { backgroundColor: P.onHand }]} /><Text style={s.legendTxt}>80% <Text style={s.legendB}>{peso(n.onHand)}</Text></Text></View>
      </View>

      {open && (
        <View style={s.monthBody}>
          <Tiles n={n} />
          <View style={s.sumTotal}>
            <Text style={s.sumTotalLabel}>Total Earnings</Text>
            <Text style={s.sumTotalVal}>
              <Text style={{ color: P.inSys }}>{peso(n.inSystem)}</Text>
              {' + '}
              <Text style={{ color: P.onHand }}>{peso(n.onHand)}</Text>
              {' = '}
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
export default function ProviderEarningsScreen() {
  const insets = useSafeAreaInsets();
  const [months, setMonths] = useState<Month[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [expanded, setExpanded] = useState<string | null>(null);
  const filter = useMonthFilter(months);

  const loadSeq = useRef(0);   // a slow older reply must never overwrite a newer one
  const alive   = useRef(true);
  useEffect(() => { alive.current = true; return () => { alive.current = false; }; }, []);

  // Silent: the spinner only shows on the very first load (`loading` starts true and is never set again).
  const load = useCallback(async () => {
    const seq = ++loadSeq.current;
    try {
      const res = await providerApi.getEarnings();
      if (!alive.current || seq !== loadSeq.current) return;
      const list = res.data?.months;
      setMonths(Array.isArray(list) ? list : []);
    } catch (e) {
      console.warn('ProviderEarnings load error', e);
    } finally {
      if (alive.current && seq === loadSeq.current) { setLoading(false); setRefreshing(false); }
    }
  }, []);

  useFocusEffect(useCallback(() => { load(); }, [load]));

  const toggleMonth = useCallback((key: string) => setExpanded(cur => (cur === key ? null : key)), []);

  // (hooks stay above the early return)
  const shown = filter.filtered;
  const sum = useMemo(() => sumMonths(shown), [shown]);

  if (loading) {
    return <View style={s.center}><ActivityIndicator size="large" color={COLORS.primary} /></View>;
  }

  const scope = filter.year === 'all' ? 'All time'
    : filter.month === 'all' ? filter.year
    : `${MONTH_LABELS[filter.month]} ${filter.year}`;
  const bookingCount = sum.cusCount + sum.svcCount;

  return (
    <View style={[s.root, { paddingTop: insets.top }]}>
      <View style={s.header}>
        <TouchableOpacity onPress={() => router.back()} style={s.backBtn}>
          <Ionicons name="arrow-back" size={22} color={COLORS.text} />
        </TouchableOpacity>
        <Text style={s.headerTitle}>Earnings Summary</Text>
        <View style={{ width: 36 }} />
      </View>

      <ScrollView
        contentContainerStyle={s.scroll}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={COLORS.primary} />}
      >
        {months.length === 0 ? (
          <View style={s.empty}>
            <Ionicons name="wallet-outline" size={44} color={COLORS.textMuted} />
            <Text style={s.emptyTitle}>No earnings yet</Text>
            <Text style={s.emptySub}>Paid bookings for your services will show up here, grouped by month.</Text>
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
                  <Text style={s.totalLabel}>TOTAL EARNINGS</Text>
                  <Text style={s.totalValue}>{peso(sum.total)}</Text>
                </View>
              </View>
              <SplitBar cus={sum.cus} svc={sum.svc} />
              <View style={s.splitRow}>
                <View style={[s.splitBox, { borderColor: 'rgba(199,62,47,0.25)', backgroundColor: 'rgba(199,62,47,0.06)' }]}>
                  <Text style={[s.splitPct, { color: P.inSys }]}>20% In-System</Text>
                  <Text style={[s.splitVal, { color: P.inSys }]}>{peso(sum.inSystem)}</Text>
                </View>
                <View style={[s.splitBox, { borderColor: 'rgba(180,83,9,0.25)', backgroundColor: 'rgba(180,83,9,0.06)' }]}>
                  <Text style={[s.splitPct, { color: P.onHand }]}>80% On-Hand</Text>
                  <Text style={[s.splitVal, { color: P.onHand }]}>{peso(sum.onHand)}</Text>
                </View>
              </View>
              <Tiles n={sum} />
              <Text style={s.note}>20% is the downpayment paid through the app for your service · the other 80% you collect in person from the tourist</Text>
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
                <Ionicons name="filter-outline" size={40} color={COLORS.textMuted} />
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
  root: { flex: 1, backgroundColor: P.bg },
  center: { flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: P.bg },
  header: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingVertical: 14, backgroundColor: '#fff', borderBottomWidth: 1, borderBottomColor: P.border },
  headerTitle: { fontWeight: '800', fontSize: 17, color: '#1a1a1a' },
  backBtn: { width: 36, height: 36, borderRadius: 18, backgroundColor: '#f4f4f5', justifyContent: 'center', alignItems: 'center' },
  scroll: { padding: 16, paddingBottom: 40 },

  // summary card
  sumCard: { backgroundColor: P.card, borderRadius: 20, padding: 16, borderWidth: 1, borderColor: P.border, marginBottom: 14,
             shadowColor: '#000', shadowOpacity: 0.06, shadowRadius: 12, shadowOffset: { width: 0, height: 4 }, elevation: 3 },
  sumHead: { flexDirection: 'row', alignItems: 'flex-end', gap: 10 },
  sumTitle: { fontSize: 17, fontWeight: '800', color: '#1a1a1a' },
  sumSub: { fontSize: 11.5, color: '#9b9b9b', marginTop: 2 },
  totalLabel: { fontSize: 9.5, fontWeight: '700', letterSpacing: 0.6, color: '#9b9b9b' },
  totalValue: { fontSize: 24, fontWeight: '900', color: P.teal, lineHeight: 28 },
  note: { fontSize: 10.5, color: '#9b9b9b', marginTop: 10, lineHeight: 15 },
  splitRow: { flexDirection: 'row', gap: 10, marginBottom: 10 },
  splitBox: { flex: 1, borderWidth: 1, borderRadius: 12, paddingVertical: 8, paddingHorizontal: 12 },
  splitPct: { fontSize: 11, fontWeight: '800' },
  splitVal: { fontSize: 15, fontWeight: '900', marginTop: 1 },

  bar: { flexDirection: 'row', height: 8, borderRadius: 99, overflow: 'hidden', backgroundColor: '#eef0f2', marginVertical: 12 },
  barThin: { height: 5, marginVertical: 2 },

  // tiles
  tiles: { gap: 10 },
  tilesRow: { flexDirection: 'row' },
  tile: { borderRadius: 14, borderWidth: 1, padding: 12 },
  tileHead: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 6 },
  tileTitleRow: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  tileTitle: { fontSize: 13, fontWeight: '800' },
  count: { minWidth: 20, paddingHorizontal: 6, borderRadius: 99, borderWidth: 1, backgroundColor: '#fff', alignItems: 'center' },
  countTxt: { fontSize: 10.5, fontWeight: '800' },
  line: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 3 },
  lineMain: { borderBottomWidth: 1, borderBottomColor: 'rgba(0,0,0,0.1)', paddingBottom: 6, marginBottom: 3 },
  lineLeft: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  pct: { fontSize: 12, fontWeight: '900', minWidth: 30 },
  lineLabel: { fontSize: 12.5, color: '#444' },
  lineLabelMain: { fontWeight: '700' },
  lineValue: { fontSize: 12.5, fontWeight: '800', color: '#444' },
  lineValueMain: { fontSize: 14, color: '#1a1a1a' },

  // filter
  filterWrap: { marginBottom: 14 },
  chip: { paddingHorizontal: 14, paddingVertical: 7, borderRadius: 99, backgroundColor: '#fff', borderWidth: 1, borderColor: P.border },
  chipActive: { backgroundColor: COLORS.primary, borderColor: COLORS.primary },
  chipTxt: { fontSize: 12.5, fontWeight: '700', color: '#444' },
  chipTxtActive: { color: '#fff' },
  sectionTitle: { fontSize: 11, fontWeight: '800', color: '#9b9b9b', letterSpacing: 0.8, marginBottom: 10 },

  empty: { alignItems: 'center', paddingVertical: 36 },
  emptyTitle: { fontSize: 15, fontWeight: '700', color: '#1a1a1a', marginTop: 10 },
  emptySub: { fontSize: 12.5, color: '#9b9b9b', marginTop: 4, textAlign: 'center' },

  // month card
  monthCard: { backgroundColor: P.card, borderRadius: 16, borderWidth: 1, borderColor: P.border, marginBottom: 10, overflow: 'hidden' },
  monthHead: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 14, paddingTop: 13, paddingBottom: 6 },
  chev: { width: 24, height: 24, borderRadius: 12, backgroundColor: '#f1f2f4', justifyContent: 'center', alignItems: 'center' },
  chevOpen: { backgroundColor: P.teal },
  monthName: { fontSize: 15, fontWeight: '800', color: '#1a1a1a' },
  monthSub: { fontSize: 11, color: '#9b9b9b' },
  monthTotal: { fontSize: 16, fontWeight: '900', color: P.teal },
  monthMid: { paddingHorizontal: 14, paddingLeft: 48 },
  legend: { flexDirection: 'row', flexWrap: 'wrap', gap: 14, paddingHorizontal: 14, paddingLeft: 48, paddingTop: 4, paddingBottom: 12 },
  legendItem: { flexDirection: 'row', alignItems: 'center' },
  dot: { width: 7, height: 7, borderRadius: 4, marginRight: 5 },
  legendTxt: { fontSize: 11.5, color: '#666' },
  legendB: { fontWeight: '800', color: '#1a1a1a' },
  monthBody: { paddingHorizontal: 14, paddingBottom: 14, paddingTop: 10, borderTopWidth: 1, borderTopColor: P.border, borderStyle: 'dashed', backgroundColor: '#fafbfc' },
  sumTotal: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 6, marginTop: 10,
              paddingHorizontal: 12, paddingVertical: 8, borderRadius: 12, backgroundColor: 'rgba(199,62,47,0.08)', borderWidth: 1, borderColor: 'rgba(199,62,47,0.2)' },
  sumTotalLabel: { fontSize: 12, fontWeight: '700', color: P.teal },
  sumTotalVal: { fontSize: 12.5, fontWeight: '600', color: P.teal },
  sec: { fontSize: 10, fontWeight: '800', letterSpacing: 0.8, color: '#9b9b9b', marginTop: 14 },

  // booking row
  book: { borderLeftWidth: 3, borderRadius: 10, backgroundColor: '#fff', paddingVertical: 8, paddingHorizontal: 11, marginTop: 8,
          shadowColor: '#000', shadowOpacity: 0.05, shadowRadius: 4, shadowOffset: { width: 0, height: 1 }, elevation: 1 },
  bookTop: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 6 },
  bookName: { fontSize: 13, fontWeight: '800', flexShrink: 1 },
  bookDate: { fontSize: 11, color: '#9b9b9b' },
  bookServices: { fontSize: 11.5, color: '#666', marginTop: 2 },
  bookFormula: { fontSize: 12, color: '#444', lineHeight: 18, marginTop: 2 },
});