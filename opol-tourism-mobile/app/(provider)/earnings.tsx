import React, { useState, useCallback } from 'react';
import { View, Text, StyleSheet, ScrollView, TouchableOpacity, ActivityIndicator, RefreshControl } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router, useFocusEffect } from 'expo-router';
import { providerApi } from '../../src/services/providerApi';
import { COLORS } from '../../src/constants/theme';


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

export default function ProviderEarningsScreen() {
  const insets = useSafeAreaInsets();
  const [months, setMonths] = useState<any[]>([]);
  const [totals, setTotals] = useState<any>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [expanded, setExpanded] = useState<string | null>(null);
  const filter = useMonthFilter(months);

  const load = useCallback(async () => {
    try {
      const res = await providerApi.getEarnings();
      setMonths(res.data?.months ?? []);
      setTotals(res.data?.totals ?? null);
    } catch (e) {
      console.warn('ProviderEarnings load error', e);
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useFocusEffect(useCallback(() => { load(); }, [load]));

  if (loading) {
    return <View style={s.center}><ActivityIndicator size="large" color={COLORS.primary} /></View>;
  }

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
        {/* ── Whole total ──────────────────────────────────── */}
        <View style={s.wholeCard}>
          <Text style={s.wholeLabel}>Whole (all-time)</Text>
          <Text style={s.wholeAmount}>{peso(totals?.earning_total ?? 0)}</Text>
        </View>

        {/* ── In-system vs on-hand ─────────────────────────── */}
        <View style={s.subRow}>
          <View style={[s.subCard, { borderColor: '#bbf7d0' }]}>
            <Ionicons name="phone-portrait-outline" size={16} color="#0e9f6e" />
            <Text style={s.subLabel}>In-System (20%)</Text>
            <Text style={[s.subValue, { color: '#0e9f6e' }]}>{peso(totals?.earning_in_system ?? 0)}</Text>
          </View>
          <View style={[s.subCard, { borderColor: '#fde68a' }]}>
            <Ionicons name="cash-outline" size={16} color="#b45309" />
            <Text style={s.subLabel}>On-Hand (80%)</Text>
            <Text style={[s.subValue, { color: '#b45309' }]}>{peso(totals?.earning_on_hand ?? 0)}</Text>
          </View>
        </View>
        <Text style={s.subNote}>
          20% is the downpayment collected through the app for your service. The remaining 80% is what you collect in person from the tourist.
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
            <Ionicons name="filter-outline" size={44} color={COLORS.textMuted} />
            <Text style={s.emptyTitle}>No earnings for this period</Text>
            <Text style={s.emptySub}>Try a different year or month.</Text>
          </View>
        )}

        {months.length === 0 && (
          <View style={s.empty}>
            <Ionicons name="wallet-outline" size={44} color={COLORS.textMuted} />
            <Text style={s.emptyTitle}>No earnings yet</Text>
            <Text style={s.emptySub}>Paid bookings for your services will show up here, grouped by month.</Text>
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
                  <Text style={s.monthTotal}>{peso(m.earning_total)}</Text>
                  <Ionicons name={isOpen ? 'chevron-up' : 'chevron-down'} size={16} color={COLORS.textMuted} />
                </View>
              </View>

              {isOpen && (
                <View style={s.monthDetail}>
                  <View style={s.monthDetailRow}>
                    <Text style={s.monthDetailLabel}>In-System (20%)</Text>
                    <Text style={[s.monthDetailValue, { color: '#0e9f6e' }]}>{peso(m.earning_in_system)}</Text>
                  </View>
                  <View style={s.monthDetailRow}>
                    <Text style={s.monthDetailLabel}>On-Hand (80%)</Text>
                    <Text style={[s.monthDetailValue, { color: '#b45309' }]}>{peso(m.earning_on_hand)}</Text>
                  </View>
                  <View style={s.monthDivider} />
                  <View style={s.monthDetailRow}>
                    <Text style={[s.monthDetailLabel, { fontWeight: '800', color: COLORS.text }]}>Sub-total</Text>
                    <Text style={[s.monthDetailValue, { fontWeight: '800', color: COLORS.text }]}>{peso(m.earning_total)}</Text>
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
  root: { flex: 1, backgroundColor: '#f8f9fa' },
  center: { flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: '#f8f9fa' },
  header: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingVertical: 14, backgroundColor: '#fff', borderBottomWidth: 1, borderBottomColor: '#eee' },
  headerTitle: { fontWeight: '800', fontSize: 17, color: '#1a1a1a' },
  backBtn: { width: 36, height: 36, borderRadius: 18, backgroundColor: '#f4f4f5', justifyContent: 'center', alignItems: 'center' },

  scroll: { padding: 16, paddingBottom: 40 },

  wholeCard: { backgroundColor: '#fff', borderRadius: 18, padding: 20, alignItems: 'center', borderWidth: 1, borderColor: '#eee', marginBottom: 12 },
  wholeLabel: { fontSize: 12, fontWeight: '700', color: '#9b9b9b', textTransform: 'uppercase', letterSpacing: 0.5 },
  wholeAmount: { fontSize: 32, fontWeight: '900', color: '#1a1a1a', marginTop: 4 },

  subRow: { flexDirection: 'row', gap: 10, marginBottom: 8 },
  subCard: { flex: 1, backgroundColor: '#fff', borderRadius: 14, padding: 12, borderWidth: 1.5, gap: 4 },
  subLabel: { fontSize: 11, color: '#9b9b9b', fontWeight: '700' },
  subValue: { fontSize: 15, fontWeight: '800' },
  subNote: { fontSize: 11.5, color: '#9b9b9b', lineHeight: 16, marginBottom: 16, fontStyle: 'italic' },

  sectionTitle: { fontSize: 13, fontWeight: '800', color: '#9b9b9b', textTransform: 'uppercase', letterSpacing: 0.5, marginBottom: 10 },

  empty: { alignItems: 'center', paddingVertical: 40 },
  emptyTitle: { fontSize: 15, fontWeight: '700', color: '#1a1a1a', marginTop: 10 },
  emptySub: { fontSize: 12.5, color: '#9b9b9b', marginTop: 4, textAlign: 'center' },

  monthCard: { backgroundColor: '#fff', borderRadius: 14, padding: 14, borderWidth: 1, borderColor: '#eee', marginBottom: 10 },
  monthTopRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  monthLabel: { fontSize: 14.5, fontWeight: '800', color: '#1a1a1a' },
  monthTotal: { fontSize: 15, fontWeight: '800', color: '#dc2626' },
  monthDetail: { marginTop: 12, paddingTop: 12, borderTopWidth: 1, borderTopColor: '#eee', gap: 8 },
  monthDetailRow: { flexDirection: 'row', justifyContent: 'space-between' },
  monthDetailLabel: { fontSize: 13, color: '#444' },
  monthDetailValue: { fontSize: 13, fontWeight: '700', color: '#444' },
  monthDivider: { height: 1, backgroundColor: '#eee', marginVertical: 2 },

  filterRow:      { marginBottom: 12 },
  filterChip:     { paddingHorizontal: 14, paddingVertical: 7, borderRadius: 999, backgroundColor: '#fff', borderWidth: 1, borderColor: '#eee' },
  filterChipActive: { backgroundColor: COLORS.primary, borderColor: COLORS.primary },
  filterChipTxt:  { fontSize: 12.5, fontWeight: '700', color: '#444' },
  filterChipTxtActive: { color: '#fff' },
});