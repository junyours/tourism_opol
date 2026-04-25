import React, { useEffect, useState, useCallback } from 'react';
import {
  View, Text, ScrollView, TouchableOpacity, StyleSheet,
  Alert, ActivityIndicator, RefreshControl, Image, FlatList,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter } from 'expo-router';
import { useAuthStore } from '../../../stores/authStore';
import { profileApi } from '../../../services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';
import dayjs from 'dayjs';
import relativeTime from 'dayjs/plugin/relativeTime';

dayjs.extend(relativeTime);

const CHECK_IN_ICON: Record<string, string> = {
  qr:     'qr-code-outline',
  manual: 'hand-left-outline',
};

export default function ProfileScreen() {
  const insets               = useSafeAreaInsets();
  const router               = useRouter();
  const { user, logout }     = useAuthStore();
  const [profile, setProfile]       = useState<any>(null);
  const [loading, setLoading]       = useState(true);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    try {
      const res = await profileApi.show();
      setProfile(res.data);
    } catch {}
    finally { setLoading(false); setRefreshing(false); }
  }, []);

  useEffect(() => { load(); }, []);

  const handleLogout = () =>
    Alert.alert('Logout', 'Are you sure you want to log out?', [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Logout', style: 'destructive', onPress: logout },
    ]);

  const initials   = user?.full_name?.split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase() ?? '?';
  const { stats, recent_visits } = profile ?? {};
  const completion = stats?.completion_percent ?? 0;

  if (loading) return (
    <View style={p.center}>
      <ActivityIndicator size="large" color={COLORS.primary} />
    </View>
  );

  return (
    <ScrollView
      style={p.container}
      showsVerticalScrollIndicator={false}
      refreshControl={
        <RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={COLORS.primary} />
      }
    >
      {/* ── Header ── */}
      <LinearGradient
        colors={COLORS.gradient}
        style={[p.header, { paddingTop: insets.top + SPACING.sm }]}
      >
        {/* Back button */}
        <TouchableOpacity
          style={p.backBtn}
          onPress={() => router.push('/(tourist)/' as any)}
          activeOpacity={0.85}
        >
          <Ionicons name="arrow-back" size={20} color="#fff" />
        </TouchableOpacity>

        {/* Avatar */}
        <View style={p.avatarWrap}>
          {user?.avatar_url
            ? <Image source={{ uri: user.avatar_url }} style={p.avatarImg} />
            : <View style={p.avatarCircle}>
                <Text style={p.avatarText}>{initials}</Text>
              </View>
          }
          {/* Edit button overlay */}
          <TouchableOpacity
            style={p.avatarEditBtn}
            onPress={() => Alert.alert('Coming Soon', 'Edit profile will be available soon.')}
          >
            <Ionicons name="pencil" size={12} color="#fff" />
          </TouchableOpacity>
        </View>

        <Text style={p.name}>{user?.full_name}</Text>
        <Text style={p.email}>{user?.email}</Text>
        {user?.phone && <Text style={p.phone}>{user.phone}</Text>}

        <View style={p.roleBadge}>
          <Ionicons name="checkmark-circle" size={13} color="#fff" />
          <Text style={p.roleText}>Tourist Account</Text>
        </View>

        {/* Stats bar */}
        <View style={p.statsBar}>
          {[
            { label: 'Visited',   value: stats?.visited_spots ?? 0, icon: 'location'        },
            { label: 'Check-ins', value: stats?.total_visits   ?? 0, icon: 'qr-code-outline' },
            { label: 'Reviews',   value: stats?.total_reviews  ?? 0, icon: 'star-outline'    },
          ].map((st, i) => (
            <View key={st.label} style={[p.statItem, i < 2 && p.statItemBorder]}>
              <Text style={p.statValue}>{st.value}</Text>
              <Text style={p.statLabel}>{st.label}</Text>
            </View>
          ))}
        </View>
      </LinearGradient>

      <View style={p.body}>

        {/* ── Exploration progress ── */}
        <View style={p.section}>
          <View style={p.sectionRow}>
            <Text style={p.sectionTitle}>🏆 Exploration Progress</Text>
            <Text style={p.progressCount}>
              {stats?.visited_spots ?? 0}/{stats?.total_spots ?? 0} spots
            </Text>
          </View>
          <View style={p.progressTrack}>
            <LinearGradient
              colors={COLORS.gradient}
              style={[p.progressFill, { width: `${completion}%` as any }]}
              start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
            >
              {completion > 10 && (
                <Text style={p.progressLabel}>{completion}%</Text>
              )}
            </LinearGradient>
          </View>
          <Text style={p.progressHint}>
            {completion === 100
              ? '🎉 You\'ve explored all spots in Opol!'
              : `${(stats?.total_spots ?? 0) - (stats?.visited_spots ?? 0)} more spot(s) left to complete Opol!`
            }
          </Text>
        </View>

        {/* ── Spot Footprints ── */}
        <View style={p.section}>
          <View style={p.sectionRow}>
            <Text style={p.sectionTitle}>👣 Spot Footprints</Text>
            <TouchableOpacity onPress={() => router.push('/(tourist)/logs' as any)}>
              <Text style={p.viewAll}>See All</Text>
            </TouchableOpacity>
          </View>

          {!recent_visits?.length ? (
            <View style={p.emptyBox}>
              <Text style={{ fontSize: 36 }}>🗺️</Text>
              <Text style={p.emptyTitle}>No footprints yet</Text>
              <Text style={p.emptySub}>Start exploring spots to leave your mark!</Text>
              <TouchableOpacity
                style={p.exploreBtn}
                onPress={() => router.push('/(tourist)/spots' as any)}
                activeOpacity={0.85}
              >
                <Text style={p.exploreBtnTxt}>Explore Spots</Text>
              </TouchableOpacity>
            </View>
          ) : (
            recent_visits.slice(0, 5).map((v: any, i: number) => (
              <TouchableOpacity
                key={v.id}
                style={[p.footprintRow, i < Math.min(recent_visits.length, 5) - 1 && p.footprintBorder]}
                onPress={() => router.push(`/(tourist)/spots/${v.spot_id}` as any)}
                activeOpacity={0.85}
              >
                {/* Spot image or fallback */}
                <View style={p.footprintImg}>
                  {v.image_url
                    ? <Image source={{ uri: v.image_url }} style={StyleSheet.absoluteFillObject} resizeMode="cover" />
                    : <LinearGradient colors={COLORS.gradient} style={StyleSheet.absoluteFillObject}>
                        <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}>
                          <Text style={{ fontSize: 20 }}>🏖️</Text>
                        </View>
                      </LinearGradient>
                  }
                </View>

                <View style={{ flex: 1 }}>
                  <Text style={p.footprintName} numberOfLines={1}>{v.spot_name}</Text>
                  <View style={p.footprintMeta}>
                    <Ionicons name="location-outline" size={11} color={COLORS.textMuted} />
                    <Text style={p.footprintMetaTxt}>{v.barangay_name ?? v.barangay ?? '—'}</Text>
                  </View>
                  <View style={p.footprintMeta}>
                    <Ionicons
                      name={(CHECK_IN_ICON[v.check_in_method] ?? 'checkmark-circle-outline') as any}
                      size={11}
                      color={COLORS.textMuted}
                    />
                    <Text style={p.footprintMetaTxt}>
                      {v.check_in_method === 'qr' ? 'QR scan' : 'Manual'} · {dayjs(v.visited_at ?? v.created_at).fromNow()}
                    </Text>
                  </View>
                </View>

                <View style={p.visitedBadge}>
                  <Ionicons name="checkmark-circle" size={16} color={COLORS.success} />
                  <Text style={p.visitedBadgeTxt}>Visited</Text>
                </View>
              </TouchableOpacity>
            ))
          )}
        </View>

        {/* ── Account Settings ── */}
        <View style={p.section}>
          <Text style={p.sectionTitle}>⚙️ Account Settings</Text>
          {[
            { icon: 'person-outline',       label: 'Edit Profile',    action: () => Alert.alert('Coming Soon') },
            { icon: 'key-outline',           label: 'Change Password', action: () => Alert.alert('Coming Soon') },
            { icon: 'notifications-outline', label: 'Notifications',   action: () => Alert.alert('Coming Soon') },
            { icon: 'time-outline',          label: 'Visit History',   action: () => router.push('/(tourist)/logs' as any) },
          ].map((item, i, arr) => (
            <TouchableOpacity
              key={item.label}
              style={[p.menuRow, i < arr.length - 1 && p.menuRowBorder]}
              onPress={item.action}
              activeOpacity={0.75}
            >
              <View style={p.menuIconBox}>
                <Ionicons name={item.icon as any} size={18} color={COLORS.primary} />
              </View>
              <Text style={p.menuLabel}>{item.label}</Text>
              <Ionicons name="chevron-forward-outline" size={16} color={COLORS.textMuted} />
            </TouchableOpacity>
          ))}
        </View>

        {/* ── Logout ── */}
        <TouchableOpacity style={p.logoutBtn} onPress={handleLogout} activeOpacity={0.85}>
          <Ionicons name="log-out-outline" size={20} color={COLORS.white} />
          <Text style={p.logoutText}>Logout</Text>
        </TouchableOpacity>

        <Text style={p.version}>Opol Tourism App · v1.0.0</Text>

        <View style={{ height: SPACING.xxl }} />
      </View>
    </ScrollView>
  );
}

const p = StyleSheet.create({
  container:        { flex: 1, backgroundColor: COLORS.background },
  center:           { flex: 1, justifyContent: 'center', alignItems: 'center' },

  header:           { alignItems: 'center', paddingBottom: SPACING.xl, paddingHorizontal: SPACING.md },
  backBtn:          { alignSelf: 'flex-start', width: 38, height: 38, borderRadius: 19, backgroundColor: 'rgba(255,255,255,0.2)', justifyContent: 'center', alignItems: 'center', marginBottom: SPACING.sm },

  avatarWrap:       { position: 'relative', marginBottom: SPACING.sm },
  avatarCircle:     { width: 90, height: 90, borderRadius: 45, backgroundColor: 'rgba(255,255,255,0.25)', justifyContent: 'center', alignItems: 'center', borderWidth: 3, borderColor: 'rgba(255,255,255,0.5)' },
  avatarImg:        { width: 90, height: 90, borderRadius: 45, borderWidth: 3, borderColor: 'rgba(255,255,255,0.5)' },
  avatarText:       { fontSize: 32, fontWeight: '800', color: COLORS.white },
  avatarEditBtn:    { position: 'absolute', bottom: 0, right: 0, width: 26, height: 26, borderRadius: 13, backgroundColor: COLORS.primary, justifyContent: 'center', alignItems: 'center', borderWidth: 2, borderColor: '#fff' },

  name:             { fontSize: FONTS.sizes.xxl, fontWeight: '800', color: COLORS.white, marginBottom: 2 },
  email:            { color: 'rgba(255,255,255,0.8)', fontSize: FONTS.sizes.sm },
  phone:            { color: 'rgba(255,255,255,0.75)', fontSize: FONTS.sizes.xs, marginTop: 2 },
  roleBadge:        { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: COLORS.success, borderRadius: RADIUS.full, paddingHorizontal: SPACING.md, paddingVertical: 5, marginTop: SPACING.sm, marginBottom: SPACING.md },
  roleText:         { color: COLORS.white, fontSize: FONTS.sizes.xs, fontWeight: '700' },

  statsBar:         { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.15)', borderRadius: RADIUS.lg, paddingVertical: SPACING.sm, width: '100%' },
  statItem:         { flex: 1, alignItems: 'center' },
  statItemBorder:   { borderRightWidth: 1, borderRightColor: 'rgba(255,255,255,0.25)' },
  statValue:        { fontSize: FONTS.sizes.xl, fontWeight: '800', color: COLORS.white },
  statLabel:        { fontSize: 10, color: 'rgba(255,255,255,0.75)', marginTop: 1 },

  body:             { padding: SPACING.md },

  section:          { backgroundColor: COLORS.white, borderRadius: RADIUS.xl, padding: SPACING.md, marginBottom: SPACING.md, ...SHADOW },
  sectionRow:       { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: SPACING.sm },
  sectionTitle:     { fontWeight: '700', fontSize: FONTS.sizes.md, color: COLORS.text },
  viewAll:          { color: COLORS.primary, fontSize: FONTS.sizes.sm, fontWeight: '600' },

  progressCount:    { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, fontWeight: '600' },
  progressTrack:    { height: 12, backgroundColor: COLORS.border, borderRadius: RADIUS.full, overflow: 'hidden', marginBottom: SPACING.xs },
  progressFill:     { height: '100%', borderRadius: RADIUS.full, justifyContent: 'center', alignItems: 'center', minWidth: 20 },
  progressLabel:    { color: COLORS.white, fontSize: 9, fontWeight: '700' },
  progressHint:     { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, lineHeight: 18 },

  emptyBox:         { alignItems: 'center', paddingVertical: SPACING.lg, gap: SPACING.xs },
  emptyTitle:       { fontWeight: '700', fontSize: FONTS.sizes.md, color: COLORS.text },
  emptySub:         { color: COLORS.textMuted, fontSize: FONTS.sizes.xs, textAlign: 'center' },
  exploreBtn:       { marginTop: SPACING.xs, backgroundColor: COLORS.primary, borderRadius: RADIUS.full, paddingHorizontal: SPACING.lg, paddingVertical: SPACING.sm },
  exploreBtnTxt:    { color: '#fff', fontWeight: '700', fontSize: FONTS.sizes.sm },

  footprintRow:     { flexDirection: 'row', alignItems: 'center', gap: SPACING.sm, paddingVertical: SPACING.sm },
  footprintBorder:  { borderBottomWidth: 1, borderBottomColor: COLORS.border },
  footprintImg:     { width: 52, height: 52, borderRadius: RADIUS.md, overflow: 'hidden', backgroundColor: COLORS.primary + '15' },
  footprintName:    { fontWeight: '700', fontSize: FONTS.sizes.sm, color: COLORS.text },
  footprintMeta:    { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 2 },
  footprintMetaTxt: { color: COLORS.textMuted, fontSize: FONTS.sizes.xs },
  visitedBadge:     { flexDirection: 'row', alignItems: 'center', gap: 3, backgroundColor: COLORS.success + '12', borderRadius: RADIUS.full, paddingHorizontal: SPACING.sm, paddingVertical: 4 },
  visitedBadgeTxt:  { color: COLORS.success, fontSize: 10, fontWeight: '700' },

  menuRow:          { flexDirection: 'row', alignItems: 'center', gap: SPACING.md, paddingVertical: 13 },
  menuRowBorder:    { borderBottomWidth: 1, borderBottomColor: COLORS.border },
  menuIconBox:      { width: 36, height: 36, borderRadius: RADIUS.md, backgroundColor: COLORS.primary + '12', justifyContent: 'center', alignItems: 'center' },
  menuLabel:        { flex: 1, fontSize: FONTS.sizes.md, color: COLORS.text },

  logoutBtn:        { backgroundColor: COLORS.danger, borderRadius: RADIUS.lg, padding: SPACING.md, flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: SPACING.sm, marginBottom: SPACING.sm },
  logoutText:       { color: COLORS.white, fontWeight: '700', fontSize: FONTS.sizes.md },
  version:          { textAlign: 'center', color: COLORS.textMuted, fontSize: 10, marginTop: SPACING.xs },
});
