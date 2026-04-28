import React, { useEffect, useState, useCallback } from 'react';
import {
  View, Text, FlatList, StyleSheet, ActivityIndicator,
  TouchableOpacity, RefreshControl,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter } from 'expo-router';
import { profileApi, visitsApi } from '../../../services/api';
import FootprintDetailModal from '../../../components/FootprintDetailModal';
import dayjs from 'dayjs';
import relativeTime from 'dayjs/plugin/relativeTime';
dayjs.extend(relativeTime);

const T = {
  coral:     '#e85d4f',
  teal:      '#2d6a4f',
  ink:       '#2d1f1c',
  ink3:      '#9b7b6e',
  warmWhite: '#fefcf8',
  sand:      '#f0ebe0',
  border:    '#f0e4dc',
  success:   '#0e9f6e',
  white:     '#ffffff',
  bg:        '#f5f0eb',
};

function SpotCard({ item, onPress }: { item: any; onPress: () => void }) {
  return (
    <TouchableOpacity
      style={l.footprintCard}
      onPress={onPress}
      activeOpacity={0.82}
    >
      <View style={l.imgWrap}>
        {item.image_url ? (
          <Image
            source={{ uri: item.image_url }}
            style={l.img}
            contentFit="cover"
            cachePolicy="memory-disk"
          />
        ) : (
          <LinearGradient colors={['#1a3a2a', '#2d5a40']} style={l.imgFallback}>
            <Text style={{ fontSize: 20 }}>🏖️</Text>
          </LinearGradient>
        )}
      </View>
      <View style={{ flex: 1 }}>
        <Text style={l.footprintName} numberOfLines={1}>{item.spot_name}</Text>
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
      </View>
      <View style={l.visitedBadge}>
        <Ionicons name="checkmark-circle" size={16} color={T.success} />
        <Text style={l.visitedBadgeTxt}>Visited</Text>
      </View>
    </TouchableOpacity>
  );
}

export default function LogsScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const [spots, setSpots] = useState<any[]>([]);
  const [stats, setStats] = useState<any>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [footprintSpotId, setFootprintSpotId] = useState<string | null>(null);
  const [footprintVisible, setFootprintVisible] = useState(false);

  const openFootprint = (spotId: string) => {
    setFootprintSpotId(spotId);
    setFootprintVisible(true);
  };

  const closeFootprint = () => {
    setFootprintVisible(false);
    setFootprintSpotId(null);
  };

  const goBack = () => {
    router.replace('/(tourist)/profile' as any);
  };

  const load = useCallback(async () => {
    try {
      const [logsRes, statsRes] = await Promise.all([profileApi.logs(), visitsApi.stats()]);
      setSpots(logsRes.data.spots ?? []);
      setStats(statsRes.data);
    } catch (err) {
      console.error('Failed to load logs:', err);
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => { load(); }, []);

  const visited    = stats?.visited_spots ?? 0;
  const total      = stats?.total_spots   ?? 0;
  const completion = total > 0 ? Math.min(100, Math.round((visited / total) * 100)) : 0;

  if (loading) return (
    <View style={l.center}>
      <ActivityIndicator size="large" color={T.coral} />
    </View>
  );

  return (
    <View style={l.container}>
      <LinearGradient
        colors={['#1a3a2a', '#2d5a40']}
        style={[l.header, { paddingTop: insets.top + 12 }]}
      >
        <View style={l.headerTop}>
          <TouchableOpacity style={l.iconBtn} onPress={goBack} activeOpacity={0.85}>
            <Ionicons name="arrow-back" size={20} color={T.white} />
          </TouchableOpacity>
          <View style={l.headerBrand}>
            <Text style={l.brandLine}>
              <Text style={{ fontWeight: '800', color: T.white }}>Spot </Text>
              <Text style={{ fontStyle: 'italic', color: T.coral }}>Footprints.</Text>
            </Text>
            <Text style={l.brandSub}>Every place you've explored in Opol</Text>
          </View>
          <View style={{ width: 38 }} />
        </View>

        <View style={l.statRow}>
          {[
            { label: 'Visits',   value: stats?.total_visits  ?? 0, icon: 'checkmark-circle' },
            { label: 'Spots',    value: total > 0 ? `${visited}/${total}` : `${visited}`, icon: 'location' },
            { label: 'Reviews',  value: stats?.total_reviews ?? 0, icon: 'star' },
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
                colors={[T.coral, T.teal]}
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
        keyExtractor={item => String(item.spot_id)}
        contentContainerStyle={[l.list, { paddingBottom: insets.bottom + 32 }]}
        showsVerticalScrollIndicator={false}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => { setRefreshing(true); load(); }}
            tintColor={T.coral}
          />
        }
        ListHeaderComponent={
          spots.length > 0
            ? <View style={l.sectionHeader}>
                <Text style={l.sectionTitle}>👣 {spots.length} Spot{spots.length !== 1 ? 's' : ''} Visited</Text>
              </View>
            : null
        }
        ListEmptyComponent={
          <View style={[l.emptyCard]}>
            <Text style={{ fontSize: 52, marginBottom: 8 }}>🗺️</Text>
            <Text style={l.emptyTitle}>No footprints yet</Text>
            <Text style={l.emptySub}>Start exploring spots around Opol!</Text>
            <TouchableOpacity
              style={l.exploreBtn}
              onPress={() => router.push('/(tourist)/spots' as any)}
              activeOpacity={0.85}
            >
              <LinearGradient
                colors={[T.coral, T.teal]}
                style={l.exploreBtnInner}
                start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
              >
                <Ionicons name="compass-outline" size={15} color={T.white} />
                <Text style={l.exploreBtnText}>Explore Spots</Text>
              </LinearGradient>
            </TouchableOpacity>
          </View>
        }
        renderItem={({ item }) => (
          <SpotCard item={item} onPress={() => openFootprint(String(item.spot_id))} />
        )}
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
  container:       { flex: 1, backgroundColor: T.bg },
  center:          { flex: 1, justifyContent: 'center', alignItems: 'center' },
  list:            { paddingHorizontal: 16, paddingTop: 8 },
  header:          { width: '100%', paddingHorizontal: 20, paddingBottom: 20 },
  headerTop:       { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 16 },
  headerBrand:     { alignItems: 'center' },
  brandLine:       { fontSize: 20, lineHeight: 24 },
  brandSub:        { fontSize: 11, color: 'rgba(255,255,255,0.6)', marginTop: 1 },
  iconBtn:         { width: 38, height: 38, borderRadius: 19, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },
  statRow:         { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.12)', borderRadius: 14, padding: 10 },
  statPill:        { flex: 1, alignItems: 'center', gap: 2 },
  statValue:       { fontSize: 18, fontWeight: '800', color: T.white },
  statLabel:       { fontSize: 10, color: 'rgba(255,255,255,0.65)' },
  progressWrap:    { marginTop: 12 },
  progressTrack:   { height: 10, backgroundColor: 'rgba(255,255,255,0.2)', borderRadius: 999, overflow: 'hidden', marginBottom: 6 },
  progressFill:    { height: '100%', borderRadius: 999, justifyContent: 'center', alignItems: 'center', minWidth: 20 },
  progressLabel:   { color: T.white, fontSize: 8, fontWeight: '700' },
  progressHint:    { fontSize: 11, color: 'rgba(255,255,255,0.75)', textAlign: 'center', fontWeight: '600' },
  sectionHeader:   { paddingHorizontal: 4, paddingTop: 16, paddingBottom: 8 },
  sectionTitle:    { fontWeight: '700', fontSize: 16, color: T.ink },

  // ── Card — matches profile footprintCard exactly ──────────
  footprintCard:   { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 12, paddingHorizontal: 14, backgroundColor: T.white, borderRadius: 16, marginBottom: 10, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 8, elevation: 3, borderWidth: 1, borderColor: T.border },
  imgWrap:         { width: 52, height: 52, borderRadius: 10, overflow: 'hidden', backgroundColor: T.sand },
  img:             { width: 52, height: 52, borderRadius: 10 },
  imgFallback:     { width: 52, height: 52, borderRadius: 10, justifyContent: 'center', alignItems: 'center' },
  footprintName:   { fontWeight: '700', fontSize: 13, color: T.ink, marginBottom: 2 },
  metaRow:         { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 2 },
  metaTxt:         { fontSize: 11, color: T.ink3 },
  visitedBadge:    { flexDirection: 'row', alignItems: 'center', gap: 3, backgroundColor: T.success + '18', borderRadius: 999, paddingHorizontal: 8, paddingVertical: 4 },
  visitedBadgeTxt: { color: T.success, fontSize: 10, fontWeight: '700' },

  // ── Empty state ───────────────────────────────────────────
  emptyCard:       { alignItems: 'center', paddingVertical: 40, marginTop: 16, backgroundColor: T.white, borderRadius: 16, marginHorizontal: 0, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 8, elevation: 3, borderWidth: 1, borderColor: T.border },
  emptyTitle:      { fontSize: 18, fontWeight: '800', color: T.ink, marginBottom: 6 },
  emptySub:        { fontSize: 13, color: T.ink3, textAlign: 'center', lineHeight: 20 },
  exploreBtn:      { marginTop: 16, borderRadius: 999, overflow: 'hidden' },
  exploreBtnInner: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingVertical: 12, paddingHorizontal: 24 },
  exploreBtnText:  { color: T.white, fontWeight: '700', fontSize: 14 },
});