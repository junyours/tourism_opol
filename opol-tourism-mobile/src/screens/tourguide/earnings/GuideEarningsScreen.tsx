import React, { useState, useCallback } from 'react';
import { View, Text, StyleSheet, ScrollView, TouchableOpacity, ActivityIndicator, RefreshControl } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router, useFocusEffect } from 'expo-router';
import { guideApi } from '../../../services/guideApi';

const T = {
  coral: '#e85d4f', coralDk: '#c73e2f', ink: '#2d1f1c', ink2: '#5c4038', ink3: '#9b7b6e',
  sand: '#fff0ee', border: '#fce4e1', white: '#ffffff', bg: '#fff8f7', success: '#0e9f6e',
};


// Builds the Year/Month picker options from whatever months actually have
// data — so the filter never offers a year/month with nothing in it, and
// needs no server round-trip since the full breakdown is already loaded.
function useMonthFilter(months: any[]) {
  const [year, setYear]   = useState<string>('all');
  const [month, setMonth] = useState<string>('all');

  const years = Array.from(new Set(months.map((m) => m.month.slice(0, 4)))).sort().reverse();
  const monthsInYear = year === 'all'
    ? []
    : months.filter((m) => m.month.slice(0, 4) === year).map((m) => m.month.slice(5, 7)).sort();

  const filtered = months.filter((m) => {
    if (year !== 'all' && m.month.slice(0, 4) !== year) return false;
    if (month !== 'all' && m.month.slice(5, 7) !== month) return false;
    return true;
  });

  return { year, setYear, month, setMonth, years, monthsInYear, filtered };
}

const MONTH_LABELS: Record<string, string> = {
  '01': 'Jan', '02': 'Feb', '03': 'Mar', '04': 'Apr', '05': 'May', '06': 'Jun',
  '07': 'Jul', '08': 'Aug', '09': 'Sep', '10': 'Oct', '11': 'Nov', '12': 'Dec',
};

const peso = (n: number) => `₱${Number(n ?? 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

export default function GuideEarningsScreen() {
  const insets = useSafeAreaInsets();
  const [months, setMonths] = useState<any[]>([]);
  const [totals, setTotals] = useState<any>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [expanded, setExpanded] = useState<string | null>(null);
  const filter = useMonthFilter(months);

  const load = useCallback(async () => {
    try {
      const res = await guideApi.getEarnings();
      setMonths(res.data?.months ?? []);
      setTotals(res.data?.totals ?? null);
    } catch (e) {
      console.warn('GuideEarnings load error', e);
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useFocusEffect(useCallback(() => { load(); }, [load]));

  if (loading) {
    return <View style={s.center}><ActivityIndicator size="large" color={T.coral} /></View>;
  }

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
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={T.coral} />}
      >
        {/* ── Whole totals ─────────────────────────────────── */}
        <View style={s.wholeCard}>
          <Text style={s.wholeLabel}>Whole (all-time)</Text>
          <Text style={s.wholeAmount}>{peso(totals?.whole ?? 0)}</Text>
          <View style={s.wholeSplitRow}>
            <View style={s.wholeSplitItem}>
              <Text style={s.wholeSplitLabel}>Salary (Packages)</Text>
              <Text style={s.wholeSplitValue}>{peso(totals?.salary ?? 0)}</Text>
            </View>
            <View style={s.wholeSplitDivider} />
            <View style={s.wholeSplitItem}>
              <Text style={s.wholeSplitLabel}>Earning (Custom)</Text>
              <Text style={s.wholeSplitValue}>{peso(totals?.earning_total ?? 0)}</Text>
            </View>
          </View>
        </View>

        {/* ── In-system vs on-hand, for the custom-tour earning only ── */}
        <View style={s.subRow}>
          <View style={[s.subCard, { borderColor: '#bbf7d0' }]}>
            <Ionicons name="phone-portrait-outline" size={16} color={T.success} />
            <Text style={s.subLabel}>In-System (20%)</Text>
            <Text style={[s.subValue, { color: T.success }]}>{peso(totals?.earning_in_system ?? 0)}</Text>
          </View>
          <View style={[s.subCard, { borderColor: '#fde68a' }]}>
            <Ionicons name="cash-outline" size={16} color="#b45309" />
            <Text style={s.subLabel}>On-Hand (80%)</Text>
            <Text style={[s.subValue, { color: '#b45309' }]}>{peso(totals?.earning_on_hand ?? 0)}</Text>
          </View>
        </View>
        <Text style={s.subNote}>
          Salary is your full 20% package commission, already paid in full through the app. The In-System / On-Hand split applies only to Custom Tour earnings — 20% comes through the app as the downpayment, 80% you collect in person from the tourist.
        </Text>


        {/* ── Year / Month filter ──────────────────────────── */}
        {months.length > 0 && (
          <View style={s.filterRow}>
            <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }}>
              <TouchableOpacity
                style={[s.filterChip, filter.year === 'all' && s.filterChipActive]}
                onPress={() => { filter.setYear('all'); filter.setMonth('all'); }}
              >
                <Text style={[s.filterChipTxt, filter.year === 'all' && s.filterChipTxtActive]}>All Years</Text>
              </TouchableOpacity>
              {filter.years.map((y) => (
                <TouchableOpacity
                  key={y}
                  style={[s.filterChip, filter.year === y && s.filterChipActive]}
                  onPress={() => { filter.setYear(y); filter.setMonth('all'); }}
                >
                  <Text style={[s.filterChipTxt, filter.year === y && s.filterChipTxtActive]}>{y}</Text>
                </TouchableOpacity>
              ))}
            </ScrollView>
            {filter.year !== 'all' && filter.monthsInYear.length > 1 && (
              <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8, marginTop: 8 }}>
                <TouchableOpacity
                  style={[s.filterChip, filter.month === 'all' && s.filterChipActive]}
                  onPress={() => filter.setMonth('all')}
                >
                  <Text style={[s.filterChipTxt, filter.month === 'all' && s.filterChipTxtActive]}>All Months</Text>
                </TouchableOpacity>
                {filter.monthsInYear.map((mo) => (
                  <TouchableOpacity
                    key={mo}
                    style={[s.filterChip, filter.month === mo && s.filterChipActive]}
                    onPress={() => filter.setMonth(mo)}
                  >
                    <Text style={[s.filterChipTxt, filter.month === mo && s.filterChipTxtActive]}>{MONTH_LABELS[mo]}</Text>
                  </TouchableOpacity>
                ))}
              </ScrollView>
            )}
          </View>
        )}

        {/* ── Monthly breakdown ────────────────────────────── */}
        <Text style={s.sectionTitle}>By Month</Text>

        {filter.filtered.length === 0 && months.length > 0 && (
          <View style={s.empty}>
            <Ionicons name="filter-outline" size={44} color={T.ink3} />
            <Text style={s.emptyTitle}>No earnings for this period</Text>
            <Text style={s.emptySub}>Try a different year or month.</Text>
          </View>
        )}

        {months.length === 0 && (
          <View style={s.empty}>
            <Ionicons name="wallet-outline" size={44} color={T.ink3} />
            <Text style={s.emptyTitle}>No earnings yet</Text>
            <Text style={s.emptySub}>Paid tours will show up here, grouped by month.</Text>
          </View>
        )}

        {filter.filtered.map((m) => {
          const isOpen = expanded === m.month;
          return (
            <TouchableOpacity
              key={m.month}
              style={s.monthCard}
              onPress={() => setExpanded(isOpen ? null : m.month)}
              activeOpacity={0.85}
            >
              <View style={s.monthTopRow}>
                <Text style={s.monthLabel}>{m.month_label}</Text>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                  <Text style={s.monthTotal}>{peso(m.sub_total)}</Text>
                  <Ionicons name={isOpen ? 'chevron-up' : 'chevron-down'} size={16} color={T.ink3} />
                </View>
              </View>

              {isOpen && (
                <View style={s.monthDetail}>
                  <View style={s.monthDetailRow}>
                    <Text style={s.monthDetailLabel}>Salary (Packages)</Text>
                    <Text style={s.monthDetailValue}>{peso(m.salary)}</Text>
                  </View>
                  <View style={s.monthDetailRow}>
                    <Text style={s.monthDetailLabel}>Earning (Custom)</Text>
                    <Text style={s.monthDetailValue}>{peso(m.earning_total)}</Text>
                  </View>
                  <View style={[s.monthDetailRow, { paddingLeft: 12 }]}>
                    <Text style={[s.monthDetailLabel, { fontSize: 12 }]}>· In-System (20%)</Text>
                    <Text style={[s.monthDetailValue, { fontSize: 12, color: T.success }]}>{peso(m.earning_in_system)}</Text>
                  </View>
                  <View style={[s.monthDetailRow, { paddingLeft: 12 }]}>
                    <Text style={[s.monthDetailLabel, { fontSize: 12 }]}>· On-Hand (80%)</Text>
                    <Text style={[s.monthDetailValue, { fontSize: 12, color: '#b45309' }]}>{peso(m.earning_on_hand)}</Text>
                  </View>
                  <View style={s.monthDivider} />
                  <View style={s.monthDetailRow}>
                    <Text style={[s.monthDetailLabel, { fontWeight: '800', color: T.ink }]}>Sub-total</Text>
                    <Text style={[s.monthDetailValue, { fontWeight: '800', color: T.ink }]}>{peso(m.sub_total)}</Text>
                  </View>
                </View>
              )}
            </TouchableOpacity>
          );
        })}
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

  scroll: { padding: 16, paddingBottom: 40, gap: 4 },

  wholeCard: { backgroundColor: T.white, borderRadius: 18, padding: 20, alignItems: 'center', borderWidth: 1, borderColor: T.border, marginBottom: 12 },
  wholeLabel: { fontSize: 12, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', letterSpacing: 0.5 },
  wholeAmount: { fontSize: 32, fontWeight: '900', color: T.ink, marginTop: 4 },
  wholeSplitRow: { flexDirection: 'row', marginTop: 16, width: '100%' },
  wholeSplitItem: { flex: 1, alignItems: 'center' },
  wholeSplitDivider: { width: 1, backgroundColor: T.border, marginHorizontal: 12 },
  wholeSplitLabel: { fontSize: 11, color: T.ink3, fontWeight: '600' },
  wholeSplitValue: { fontSize: 15, fontWeight: '800', color: T.ink, marginTop: 2 },

  subRow: { flexDirection: 'row', gap: 10, marginBottom: 8 },
  subCard: { flex: 1, backgroundColor: T.white, borderRadius: 14, padding: 12, borderWidth: 1.5, gap: 4 },
  subLabel: { fontSize: 11, color: T.ink3, fontWeight: '700' },
  subValue: { fontSize: 15, fontWeight: '800' },
  subNote: { fontSize: 11.5, color: T.ink3, lineHeight: 16, marginBottom: 16, fontStyle: 'italic' },

  sectionTitle: { fontSize: 13, fontWeight: '800', color: T.ink3, textTransform: 'uppercase', letterSpacing: 0.5, marginBottom: 10 },

  empty: { alignItems: 'center', paddingVertical: 40 },
  emptyTitle: { fontSize: 15, fontWeight: '700', color: T.ink, marginTop: 10 },
  emptySub: { fontSize: 12.5, color: T.ink3, marginTop: 4, textAlign: 'center' },

  monthCard: { backgroundColor: T.white, borderRadius: 14, padding: 14, borderWidth: 1, borderColor: T.border, marginBottom: 10 },
  monthTopRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  monthLabel: { fontSize: 14.5, fontWeight: '800', color: T.ink },
  monthTotal: { fontSize: 15, fontWeight: '800', color: T.coral },
  monthDetail: { marginTop: 12, paddingTop: 12, borderTopWidth: 1, borderTopColor: T.border, gap: 8 },
  monthDetailRow: { flexDirection: 'row', justifyContent: 'space-between' },
  monthDetailLabel: { fontSize: 13, color: T.ink2 },
  monthDetailValue: { fontSize: 13, fontWeight: '700', color: T.ink2 },
  monthDivider: { height: 1, backgroundColor: T.border, marginVertical: 2 },

  filterRow:      { marginBottom: 12 },
  filterChip:     { paddingHorizontal: 14, paddingVertical: 7, borderRadius: 999, backgroundColor: T.white, borderWidth: 1, borderColor: T.border },
  filterChipActive: { backgroundColor: T.coral, borderColor: T.coral },
  filterChipTxt:  { fontSize: 12.5, fontWeight: '700', color: T.ink2 },
  filterChipTxtActive: { color: T.white },
});