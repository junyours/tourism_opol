import React, { useState, useCallback, useMemo, useRef } from 'react';
import {
  View, Text, FlatList, StyleSheet, ActivityIndicator,
  TouchableOpacity, RefreshControl,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useFocusEffect } from 'expo-router';
import { profileApi } from '../../../services/api';
import FootprintDetailModal from '../../../components/FootprintDetailModal';
import dayjs from 'dayjs';
import relativeTime from 'dayjs/plugin/relativeTime';
dayjs.extend(relativeTime);

const T = {
  coral:     '#e85d4f',
  coralDark: '#c73e2f',
  ink:       '#2d1f1c',
  ink3:      '#9b7b6e',
  warmWhite: '#fefcf8',
  sand:      '#f0ebe0',
  border:    '#f0e4dc',
  success:   '#0e9f6e',
  warning:   '#f59e0b',
  white:     '#ffffff',
  bg:        '#f5f0eb',
};

const SpotCard = React.memo(function SpotCard({ item, onPress }: { item: any; onPress: (id: string) => void }) {
  const isArchived = item.is_archived || !item.is_active;

  return (
    <TouchableOpacity
      style={[l.footprintCard, isArchived && l.footprintCardArchived]}
      onPress={() => onPress(String(item.spot_id))}
      activeOpacity={0.82}
    >
      <View style={l.imgWrap}>
        {item.image_url ? (
          <Image
            source={{ uri: item.image_url }}
            style={[l.img, isArchived && { opacity: 0.5 }]}
            contentFit="cover"
            cachePolicy="memory-disk"
            recyclingKey={String(item.spot_id)}
            transition={120}
          />
        ) : (
          <LinearGradient colors={[T.coral, T.coralDark]} style={l.imgFallback}>
            <Text style={{ fontSize: 20 }}>🏖️</Text>
          </LinearGradient>
        )}
        {isArchived && (
          <View style={l.archivedOverlay}>
            <Ionicons name="archive" size={16} color={T.white} />
          </View>
        )}
      </View>
      <View style={{ flex: 1 }}>
        <Text style={[l.footprintName, isArchived && { color: T.ink3 }]} numberOfLines={1}>
          {item.spot_name}
        </Text>
        <View style={l.metaRow}>
          <Ionicons name="location-outline" size={11} color={T.ink3} />
          <Text style={l.metaTxt}>{item.barangay_name ?? '—'}</Text>
        </View>
        <View style={l.metaRow}>
          <Ionicons name="footsteps-outline" size={11} color={T.ink3} />
          <Text style={l.metaTxt}>
            {item.visit_count} visit{item.visit_count !== 1 ? 's' : ''} · {dayjs(item.last_visited_at).fromNow()}
          </Text>
        </View>
        {isArchived && (
          <View style={l.archivedBadge}>
            <Ionicons name="archive-outline" size={10} color={T.warning} />
            <Text style={l.archivedBadgeTxt}>Archived</Text>
          </View>
        )}
      </View>
      {isArchived ? (
        <View style={l.archivedRightBadge}>
          <Ionicons name="archive-outline" size={14} color={T.warning} />
        </View>
      ) : (
        <View style={l.visitedBadge}>
          <Ionicons name="checkmark-circle" size={16} color={T.success} />
          <Text style={l.visitedBadgeTxt}>Visited</Text>
        </View>
      )}
    </TouchableOpacity>
  );
});

export default function LogsScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const [spots, setSpots]                       = useState<any[]>([]);
  const [stats, setStats]                       = useState<any>(null);
  const [loading, setLoading]                   = useState(true);
  const [refreshing, setRefreshing]             = useState(false);
  const [footprintSpotId, setFootprintSpotId]   = useState<string | null>(null);
  const [footprintVisible, setFootprintVisible] = useState(false);

  const openFootprint = useCallback((spotId: string) => {
    setFootprintSpotId(spotId);
    setFootprintVisible(true);
  }, []);

  const closeFootprint = useCallback(() => {
    setFootprintVisible(false);
    setFootprintSpotId(null);
  }, []);

  const goBack = useCallback(() => {
    router.replace('/(tourist)/profile' as any);
  }, [router]);

  const lastLoadAt = useRef(0);

  const load = useCallback(async () => {
    try {
      const res = await profileApi.logs();
      setSpots(res.data.spots ?? []);
      setStats(res.data.stats); // active-only stats from controller
      lastLoadAt.current = Date.now();
    } catch (err) {
      console.error('Failed to load logs:', err);
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  // Load on first focus; refresh when returning only if data is >30s old
  useFocusEffect(useCallback(() => {
    if (Date.now() - lastLoadAt.current > 30000) load();
  }, [load]));

  const onRefresh = useCallback(() => { setRefreshing(true); load(); }, [load]);

  const visited    = stats?.visited_spots ?? 0;
  const total      = stats?.total_spots   ?? 0;
  const completion = total > 0 ? Math.min(100, Math.round((visited / total) * 100)) : 0;

  const { activeCount, archivedCount } = useMemo(() => {
    let archived = 0;
    for (const s of spots) if (s.is_archived || !s.is_active) archived++;
    return { activeCount: spots.length - archived, archivedCount: archived };
  }, [spots]);

  const renderItem = useCallback(
    ({ item }: { item: any }) => <SpotCard item={item} onPress={openFootprint} />,
    [openFootprint],
  );
  const keyExtractor = useCallback((item: any) => String(item.spot_id), []);

  if (loading) return (
    <View style={l.center}>
      <ActivityIndicator size="large" color={T.coral} />
    </View>
  );

  return (
    <View style={l.container}>
      <LinearGradient
        colors={[T.coral, T.coralDark]}
        style={[l.header, { paddingTop: insets.top + 12 }]}
      >
        <View style={l.headerTop}>
          <TouchableOpacity style={l.iconBtn} onPress={goBack} activeOpacity={0.85}>
            <Ionicons name="arrow-back" size={20} color={T.white} />
          </TouchableOpacity>
          <View style={l.headerBrand}>
            <Text style={l.brandLine}>
              <Text style={{ fontWeight: '800', color: T.white }}>Spot </Text>
              <Text style={{ fontStyle: 'italic', color: '#ffe3dc' }}>Footprints.</Text>
            </Text>
            <Text style={l.brandSub}>Every place you've explored in Opol</Text>
          </View>
          <View style={{ width: 38 }} />
        </View>

        <View style={l.statRow}>
          {[
            { label: 'Visits',  value: stats?.total_visits  ?? 0, icon: 'checkmark-circle' },
            { label: 'Spots',   value: total > 0 ? `${visited}/${total}` : `${visited}`, icon: 'location' },
            { label: 'Reviews', value: stats?.total_reviews ?? 0, icon: 'star' },
          ].map(st => (
            <View key={st.label} style={l.statPill}>
              <Ionicons name={st.icon as any} size={14} color="rgba(255,255,255,0.7)" />
              <Text style={l.statValue}>{st.value}</Text>
              <Text style={l.statLabel}>{st.label}</Text>
            </View>
          ))}
        </View>

        {total > 0 && (
          <View style={l.progressWrap}>
            <View style={l.progressTrack}>
              <LinearGradient
                colors={['#ffe0b2', '#ffffff']}
                style={[l.progressFill, { width: `${Math.max(completion > 0 ? 2 : 0, completion)}%` as any }]}
                start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
              >
                {completion > 10 && <Text style={l.progressLabel}>{completion}%</Text>}
              </LinearGradient>
            </View>
            <Text style={l.progressHint}>
              {completion === 100
                ? '🎉 You\'ve visited all spots in Opol!'
                : `${completion}% of Opol explored · ${total - visited} spot(s) to go`}
            </Text>
          </View>
        )}
      </LinearGradient>

      <FlatList
        data={spots}
        keyExtractor={keyExtractor}
        renderItem={renderItem}
        initialNumToRender={8}
        maxToRenderPerBatch={8}
        windowSize={7}
        removeClippedSubviews
        contentContainerStyle={[l.list, { paddingBottom: insets.bottom + 32 }]}
        showsVerticalScrollIndicator={false}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={onRefresh}
            tintColor={T.coral}
          />
        }
        ListHeaderComponent={
          spots.length > 0 ? (
            <View style={l.sectionHeader}>
              <Text style={l.sectionTitle}>
                👣 {activeCount} Spot{activeCount !== 1 ? 's' : ''} Visited
              </Text>
              {archivedCount > 0 && (
                <View style={l.archivedCountBadge}>
                  <Ionicons name="archive-outline" size={11} color={T.warning} />
                  <Text style={l.archivedCountTxt}>
                    {archivedCount} archived
                  </Text>
                </View>
              )}
            </View>
          ) : null
        }
        ListEmptyComponent={
          <View style={l.emptyCard}>
            <Text style={{ fontSize: 52, marginBottom: 8 }}>🗺️</Text>
            <Text style={l.emptyTitle}>No footprints yet</Text>
            <Text style={l.emptySub}>Start exploring spots around Opol!</Text>
            <TouchableOpacity
              style={l.exploreBtn}
              onPress={() => router.push('/(tourist)/spots' as any)}
              activeOpacity={0.85}
            >
              <LinearGradient
                colors={[T.coral, T.coralDark]}
                style={l.exploreBtnInner}
                start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
              >
                <Ionicons name="compass-outline" size={15} color={T.white} />
                <Text style={l.exploreBtnText}>Explore Spots</Text>
              </LinearGradient>
            </TouchableOpacity>
          </View>
        }
      />

      <FootprintDetailModal
        spotId={footprintSpotId}
        visible={footprintVisible}
        onClose={closeFootprint}
      />
    </View>
  );
}

const l = StyleSheet.create({
  container:            { flex: 1, backgroundColor: T.bg },
  center:               { flex: 1, justifyContent: 'center', alignItems: 'center' },
  list:                 { paddingHorizontal: 16, paddingTop: 8 },
  header:               { width: '100%', paddingHorizontal: 20, paddingBottom: 20 },
  headerTop:            { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 16 },
  headerBrand:          { alignItems: 'center' },
  brandLine:            { fontSize: 20, lineHeight: 24 },
  brandSub:             { fontSize: 11, color: 'rgba(255,255,255,0.6)', marginTop: 1 },
  iconBtn:              { width: 38, height: 38, borderRadius: 19, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },
  statRow:              { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.12)', borderRadius: 14, padding: 10 },
  statPill:             { flex: 1, alignItems: 'center', gap: 2 },
  statValue:            { fontSize: 18, fontWeight: '800', color: T.white },
  statLabel:            { fontSize: 10, color: 'rgba(255,255,255,0.65)' },
  progressWrap:         { marginTop: 12 },
  progressTrack:        { height: 10, backgroundColor: 'rgba(255,255,255,0.2)', borderRadius: 999, overflow: 'hidden', marginBottom: 6 },
  progressFill:         { height: '100%', borderRadius: 999, justifyContent: 'center', alignItems: 'center', minWidth: 20 },
  progressLabel:        { color: T.coralDark, fontSize: 8, fontWeight: '700' },
  progressHint:         { fontSize: 11, color: 'rgba(255,255,255,0.75)', textAlign: 'center', fontWeight: '600' },
  sectionHeader:        { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 4, paddingTop: 16, paddingBottom: 8 },
  sectionTitle:         { fontWeight: '700', fontSize: 16, color: T.ink },
  archivedCountBadge:   { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: T.warning + '18', borderRadius: 999, paddingHorizontal: 8, paddingVertical: 3 },
  archivedCountTxt:     { fontSize: 11, fontWeight: '700', color: T.warning },

  // ── Card ─────────────────────────────────────────────────
  footprintCard:        { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 12, paddingHorizontal: 14, backgroundColor: T.white, borderRadius: 16, marginBottom: 10, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 8, elevation: 3, borderWidth: 1, borderColor: T.border },
  footprintCardArchived:{ backgroundColor: '#fafafa', borderColor: T.warning + '40' },
  imgWrap:              { width: 52, height: 52, borderRadius: 10, overflow: 'hidden', backgroundColor: T.sand },
  img:                  { width: 52, height: 52, borderRadius: 10 },
  imgFallback:          { width: 52, height: 52, borderRadius: 10, justifyContent: 'center', alignItems: 'center' },
  archivedOverlay:      { position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'center', alignItems: 'center', borderRadius: 10 },
  footprintName:        { fontWeight: '700', fontSize: 13, color: T.ink, marginBottom: 2 },
  metaRow:              { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 2 },
  metaTxt:              { fontSize: 11, color: T.ink3 },
  archivedBadge:        { flexDirection: 'row', alignItems: 'center', gap: 3, alignSelf: 'flex-start', backgroundColor: T.warning + '18', borderRadius: 999, paddingHorizontal: 6, paddingVertical: 2, marginTop: 4 },
  archivedBadgeTxt:     { fontSize: 10, fontWeight: '700', color: T.warning },
  archivedRightBadge:   { width: 32, height: 32, borderRadius: 16, backgroundColor: T.warning + '18', justifyContent: 'center', alignItems: 'center' },
  visitedBadge:         { flexDirection: 'row', alignItems: 'center', gap: 3, backgroundColor: T.success + '18', borderRadius: 999, paddingHorizontal: 8, paddingVertical: 4 },
  visitedBadgeTxt:      { color: T.success, fontSize: 10, fontWeight: '700' },

  // ── Empty state ───────────────────────────────────────────
  emptyCard:            { alignItems: 'center', paddingVertical: 40, marginTop: 16, backgroundColor: T.white, borderRadius: 16, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 8, elevation: 3, borderWidth: 1, borderColor: T.border },
  emptyTitle:           { fontSize: 18, fontWeight: '800', color: T.ink, marginBottom: 6 },
  emptySub:             { fontSize: 13, color: T.ink3, textAlign: 'center', lineHeight: 20 },
  exploreBtn:           { marginTop: 16, borderRadius: 999, overflow: 'hidden' },
  exploreBtnInner:      { flexDirection: 'row', alignItems: 'center', gap: 8, paddingVertical: 12, paddingHorizontal: 24 },
  exploreBtnText:       { color: T.white, fontWeight: '700', fontSize: 14 },
});