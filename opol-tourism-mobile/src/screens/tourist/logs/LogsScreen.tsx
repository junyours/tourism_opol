import React, { useEffect, useState, useCallback } from 'react';
import { View, Text, FlatList, StyleSheet, ActivityIndicator, TouchableOpacity, RefreshControl } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter } from 'expo-router';
import { visitsApi } from '../../../services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';
import dayjs from 'dayjs';
import relativeTime from 'dayjs/plugin/relativeTime';
dayjs.extend(relativeTime);

export default function LogsScreen() {
  const insets                      = useSafeAreaInsets();
  const router                      = useRouter();
  const [visits, setVisits]         = useState<any[]>([]);
  const [stats, setStats]           = useState<any>(null);
  const [loading, setLoading]       = useState(true);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    try {
      const [vRes, sRes] = await Promise.all([visitsApi.list(), visitsApi.stats()]);
      setVisits(vRes.data.data ?? []);
      setStats(sRes.data);
    } catch {}
    finally { setLoading(false); setRefreshing(false); }
  }, []);

  useEffect(() => { load(); }, []);

  if (loading) return <View style={l.center}><ActivityIndicator size="large" color={COLORS.primary} /></View>;

  return (
    <View style={l.container}>
      <FlatList
        data={visits}
        keyExtractor={i => i.id}
        contentContainerStyle={l.list}
        showsVerticalScrollIndicator={false}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={COLORS.primary} />}
        ListHeaderComponent={
          <>
            <LinearGradient colors={COLORS.gradient} style={[l.header, { paddingTop: insets.top + SPACING.sm }]}>
              <Text style={l.headerTitle}>🕐 Visit History</Text>
              {stats && (
                <View style={l.statsRow}>
                  {[
                    { label: 'Total Visits', value: stats.total_visits },
                    { label: 'Spots',        value: `${stats.visited_spots}/${stats.total_spots}` },
                    { label: 'Reviews',      value: stats.total_reviews },
                  ].map(s => (
                    <View key={s.label} style={l.statItem}>
                      <Text style={l.statValue}>{s.value}</Text>
                      <Text style={l.statLabel}>{s.label}</Text>
                    </View>
                  ))}
                </View>
              )}
            </LinearGradient>
          </>
        }
        ListEmptyComponent={
          <View style={l.empty}>
            <Ionicons name="time-outline" size={64} color={COLORS.textMuted} />
            <Text style={l.emptyTitle}>No visits yet</Text>
            <Text style={l.emptySub}>Start exploring Opol!</Text>
            <TouchableOpacity style={l.exploreBtn} onPress={() => router.push('/(tourist)/spots')}>
              <LinearGradient colors={COLORS.gradient} style={l.exploreBtnInner} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                <Text style={l.exploreBtnText}>Explore Spots</Text>
              </LinearGradient>
            </TouchableOpacity>
          </View>
        }
        renderItem={({ item }) => (
          <TouchableOpacity style={l.card} onPress={() => router.push(`/(tourist)/spots/${item.spot_id}` as any)} activeOpacity={0.9}>
            <View style={l.cardIcon}>
              <Ionicons name={item.check_in_method === 'qr_scan' ? 'qr-code-outline' : 'location-outline'} size={22} color={COLORS.primary} />
            </View>
            <View style={{ flex: 1 }}>
              <Text style={l.cardName}>{item.spot_name}</Text>
              <Text style={l.cardMeta}><Ionicons name="location-outline" size={11} /> {item.barangay}</Text>
              <Text style={l.cardTime}>{dayjs(item.visited_at).fromNow()}</Text>
            </View>
            <View style={l.visitedBadge}>
              <Ionicons name="checkmark-circle" size={16} color={COLORS.success} />
              <Text style={l.visitedText}>Visited</Text>
            </View>
          </TouchableOpacity>
        )}
      />
    </View>
  );
}

const l = StyleSheet.create({
  container:       { flex: 1, backgroundColor: COLORS.background },
  center:          { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:          { paddingHorizontal: SPACING.md, paddingBottom: SPACING.md },
  headerTitle:     { color: COLORS.white, fontWeight: '800', fontSize: FONTS.sizes.xl, marginBottom: SPACING.sm },
  statsRow:        { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.15)', borderRadius: RADIUS.lg, padding: SPACING.sm },
  statItem:        { flex: 1, alignItems: 'center' },
  statValue:       { fontSize: FONTS.sizes.xl, fontWeight: '800', color: COLORS.white },
  statLabel:       { fontSize: FONTS.sizes.xs, color: 'rgba(255,255,255,0.75)' },
  list:            { padding: SPACING.md },
  card:            { flexDirection: 'row', alignItems: 'center', backgroundColor: COLORS.white, borderRadius: RADIUS.lg, padding: SPACING.md, marginBottom: SPACING.sm, gap: SPACING.sm, ...SHADOW },
  cardIcon:        { width: 46, height: 46, backgroundColor: COLORS.primary + '15', borderRadius: RADIUS.md, justifyContent: 'center', alignItems: 'center' },
  cardName:        { fontWeight: '700', fontSize: FONTS.sizes.md, color: COLORS.text },
  cardMeta:        { color: COLORS.textMuted, fontSize: FONTS.sizes.xs, marginTop: 1 },
  cardTime:        { color: COLORS.textMuted, fontSize: FONTS.sizes.xs, marginTop: 1 },
  visitedBadge:    { alignItems: 'center', gap: 2 },
  visitedText:     { color: COLORS.success, fontSize: 10, fontWeight: '600' },
  empty:           { alignItems: 'center', paddingTop: SPACING.xxl },
  emptyTitle:      { fontSize: FONTS.sizes.xl, fontWeight: '700', color: COLORS.text, marginTop: SPACING.md },
  emptySub:        { color: COLORS.textMuted, marginTop: SPACING.xs },
  exploreBtn:      { marginTop: SPACING.lg, borderRadius: RADIUS.md, overflow: 'hidden' },
  exploreBtnInner: { paddingVertical: 12, paddingHorizontal: SPACING.xl },
  exploreBtnText:  { color: COLORS.white, fontWeight: '700', fontSize: FONTS.sizes.md },
});
