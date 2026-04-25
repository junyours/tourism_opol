import React, { useState, useEffect, useCallback } from 'react';
import {
  View, Text, ScrollView, TouchableOpacity,
  StyleSheet, ActivityIndicator, RefreshControl,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter } from 'expo-router';
import { useAuthStore } from '../../../stores/authStore';
import { guideApi } from '../../../services/guideApi';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';

const MONTH_NAMES = [
  'January','February','March','April','May','June',
  'July','August','September','October','November','December',
];

function formatDate(dateStr: string) {
  if (!dateStr) return '—';
  const d = new Date(dateStr);
  return `${MONTH_NAMES[d.getMonth()]} ${d.getDate()}, ${d.getFullYear()}`;
}

function formatTime(timeStr: string) {
  if (!timeStr) return '';
  const [h, m] = timeStr.split(':');
  const hour = parseInt(h, 10);
  const suffix = hour >= 12 ? 'PM' : 'AM';
  const display = hour % 12 === 0 ? 12 : hour % 12;
  return `${display}:${m} ${suffix}`;
}

export default function GuideHomeScreen() {
  const insets       = useSafeAreaInsets();
  const router       = useRouter();
  const { user }     = useAuthStore();

  const [summary,       setSummary]       = useState<any>(null);
  const [upcoming,      setUpcoming]      = useState<any[]>([]);
  const [pendingCount,  setPendingCount]  = useState(0);
  const [loading,       setLoading]       = useState(true);
  const [refreshing,    setRefreshing]    = useState(false);

  const firstName = user?.full_name?.split(' ')[0] ?? 'Guide';
  const initials  = user?.full_name
    ?.split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase() ?? '?';

  const load = useCallback(async () => {
    try {
      const [sumRes, upRes, pendingRes] = await Promise.all([
        guideApi.getEarningsSummary(),
        guideApi.getUpcomingBookings(),
        guideApi.getBookings('pending'),
      ]);
      setSummary(sumRes.data);
      setUpcoming(upRes.data ?? []);
      setPendingCount((pendingRes.data ?? []).length);
    } catch {
      // silent
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => { load(); }, []);

  const onRefresh = () => { setRefreshing(true); load(); };

  const currentMonth = MONTH_NAMES[new Date().getMonth()];
  const isPaid       = summary?.payment_status === 'paid';

  return (
    <View style={s.root}>
      <ScrollView
        showsVerticalScrollIndicator={false}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={COLORS.primaryDark} />
        }
        contentContainerStyle={{ paddingBottom: 100 }}
      >
        {/* ── Header ── */}
        <LinearGradient
          colors={COLORS.guideGradient}
          style={[s.header, { paddingTop: insets.top + SPACING.md }]}
        >
          <View style={s.headerRow}>
            <View style={{ flex: 1 }}>
              <Text style={s.headerTitle}>🧭 Tour Guide</Text>
              <Text style={s.headerSub}>Welcome back, {firstName}!</Text>
            </View>

            {/* Notification Bell */}
            <TouchableOpacity
              style={s.notifBtn}
              onPress={() => router.push('/(guide)/bookings' as any)}
              activeOpacity={0.85}
            >
              <Ionicons name="notifications-outline" size={22} color="#fff" />
              {pendingCount > 0 && (
                <View style={s.badge}>
                  <Text style={s.badgeTxt}>
                    {pendingCount > 99 ? '99+' : pendingCount}
                  </Text>
                </View>
              )}
            </TouchableOpacity>

            {/* Avatar */}
            <TouchableOpacity
              style={s.avatarBtn}
              onPress={() => router.push('/(guide)/profile' as any)}
              activeOpacity={0.85}
            >
              <Text style={s.avatarText}>{initials}</Text>
            </TouchableOpacity>
          </View>

          {/* Stats bar */}
          <View style={s.statsBar}>
            <View style={s.statItem}>
              <Text style={s.statValue}>{summary?.total_packages ?? 0}</Text>
              <Text style={s.statLabel}>This Month</Text>
            </View>
            <View style={s.statDivider} />
            <View style={s.statItem}>
              <Text style={s.statValue}>
                ₱{Number(summary?.total_earnings ?? 0).toLocaleString()}
              </Text>
              <Text style={s.statLabel}>Earnings</Text>
            </View>
            <View style={s.statDivider} />
            <View style={s.statItem}>
              <Text style={[s.statValue, { color: isPaid ? '#86efac' : '#fde68a' }]}>
                {isPaid ? 'PAID' : 'PENDING'}
              </Text>
              <Text style={s.statLabel}>Payment</Text>
            </View>
          </View>
        </LinearGradient>

        {/* ── This month summary ── */}
        <View style={s.section}>
          <Text style={s.sectionTitle}>{currentMonth} Summary</Text>
          {loading ? (
            <View style={s.loadingBox}>
              <ActivityIndicator color={COLORS.primaryDark} />
            </View>
          ) : (
            <View style={s.summaryRow}>
              <SummaryCard
                icon="briefcase-outline"
                value={String(summary?.total_packages ?? 0)}
                label={`Package${summary?.total_packages !== 1 ? 's' : ''} Completed`}
                gradient={['#764ba2', '#667eea']}
              />
              <SummaryCard
                icon="cash-outline"
                value={`₱${Number(summary?.total_earnings ?? 0).toLocaleString()}`}
                label="Total Earnings"
                gradient={['#22c55e', '#16a34a']}
              />
            </View>
          )}
        </View>

        {/* ── Quick actions (Profile removed) ── */}
        <View style={s.section}>
          <Text style={s.sectionTitle}>Quick Actions</Text>
          <View style={s.actionGrid}>
            <ActionBtn
              icon="calendar"
              label="Bookings"
              color={COLORS.primaryDark}
              badge={pendingCount}
              onPress={() => router.push('/(guide)/bookings' as any)}
            />
            <ActionBtn
              icon="map"
              label="Map"
              color="#667eea"
              onPress={() => router.push('/(guide)/spots' as any)}
            />
            <ActionBtn
              icon="list"
              label="Spots"
              color={COLORS.success}
              onPress={() => router.push('/(guide)/map' as any)}
            />
          </View>
        </View>

        {/* ── Upcoming bookings ── */}
        <View style={s.section}>
          <View style={s.sectionHeader}>
            <Text style={s.sectionTitle}>Upcoming Bookings</Text>
            <TouchableOpacity onPress={() => router.push('/(guide)/bookings' as any)}>
              <Text style={s.seeAll}>See all →</Text>
            </TouchableOpacity>
          </View>

          {loading ? (
            <ActivityIndicator color={COLORS.primaryDark} style={{ marginVertical: SPACING.md }} />
          ) : upcoming.length === 0 ? (
            <View style={s.emptyCard}>
              <Text style={{ fontSize: 36 }}>📅</Text>
              <Text style={s.emptyTitle}>No upcoming bookings</Text>
              <Text style={s.emptySub}>Accepted bookings will appear here</Text>
            </View>
          ) : (
            upcoming.map(b => (
              <TouchableOpacity
                key={b.id}
                style={s.bookingCard}
                onPress={() => router.push('/(guide)/bookings' as any)}
                activeOpacity={0.88}
              >
                <View style={s.bookingAccent} />
                <View style={{ flex: 1 }}>
                  <View style={s.bookingTopRow}>
                    <Text style={s.bookingPackage} numberOfLines={1}>{b.package_name}</Text>
                    <Text style={s.bookingPrice}>₱{Number(b.total_price ?? 0).toLocaleString()}</Text>
                  </View>
                  <View style={s.bookingMeta}>
                    <Ionicons name="person-outline" size={11} color={COLORS.textMuted} />
                    <Text style={s.metaTxt}>{b.tourist_name}</Text>
                    <Text style={s.dot}>·</Text>
                    <Ionicons name="people-outline" size={11} color={COLORS.textMuted} />
                    <Text style={s.metaTxt}>{b.group_size} pax</Text>
                  </View>
                  <View style={s.bookingMeta}>
                    <Ionicons name="calendar-outline" size={11} color={COLORS.textMuted} />
                    <Text style={s.metaTxt}>{formatDate(b.booking_date)}</Text>
                    {b.start_time ? (
                      <>
                        <Text style={s.dot}>·</Text>
                        <Ionicons name="time-outline" size={11} color={COLORS.textMuted} />
                        <Text style={s.metaTxt}>{formatTime(b.start_time)}</Text>
                      </>
                    ) : null}
                  </View>
                  {b.meeting_point ? (
                    <View style={s.bookingMeta}>
                      <Ionicons name="location-outline" size={11} color={COLORS.textMuted} />
                      <Text style={s.metaTxt} numberOfLines={1}>{b.meeting_point}</Text>
                    </View>
                  ) : null}
                </View>
                <Ionicons name="chevron-forward" size={16} color={COLORS.primaryDark} />
              </TouchableOpacity>
            ))
          )}
        </View>
      </ScrollView>
    </View>
  );
}

/* ── Sub-components ── */

function SummaryCard({ icon, value, label, gradient }: {
  icon: any; value: string; label: string; gradient: [string, string];
}) {
  return (
    <View style={s.summaryCard}>
      <LinearGradient colors={gradient} style={s.summaryIcon}>
        <Ionicons name={icon} size={20} color="#fff" />
      </LinearGradient>
      <Text style={s.summaryValue}>{value}</Text>
      <Text style={s.summaryLabel}>{label}</Text>
    </View>
  );
}

function ActionBtn({ icon, label, color, onPress, badge }: {
  icon: any; label: string; color: string; onPress: () => void; badge?: number;
}) {
  return (
    <TouchableOpacity style={s.actionBtn} onPress={onPress} activeOpacity={0.85}>
      <View style={{ position: 'relative' }}>
        <View style={[s.actionIcon, { backgroundColor: color + '18' }]}>
          <Ionicons name={icon} size={24} color={color} />
        </View>
        {badge && badge > 0 ? (
          <View style={s.actionBadge}>
            <Text style={s.actionBadgeTxt}>{badge > 99 ? '99+' : badge}</Text>
          </View>
        ) : null}
      </View>
      <Text style={s.actionLabel}>{label}</Text>
    </TouchableOpacity>
  );
}

/* ── Styles ── */
const s = StyleSheet.create({
  root:          { flex: 1, backgroundColor: COLORS.background },

  header:        { paddingHorizontal: SPACING.md, paddingBottom: SPACING.lg },
  headerRow:     { flexDirection: 'row', alignItems: 'center', marginBottom: SPACING.md, gap: SPACING.sm },
  headerTitle:   { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.xl },
  headerSub:     { color: 'rgba(255,255,255,0.8)', fontSize: FONTS.sizes.sm, marginTop: 2 },

  notifBtn:      { position: 'relative', width: 40, height: 40, borderRadius: RADIUS.full, backgroundColor: 'rgba(255,255,255,0.2)', justifyContent: 'center', alignItems: 'center' },
  badge:         { position: 'absolute', top: -4, right: -4, backgroundColor: COLORS.danger, borderRadius: RADIUS.full, minWidth: 18, height: 18, justifyContent: 'center', alignItems: 'center', paddingHorizontal: 4, borderWidth: 2, borderColor: COLORS.primaryDark },
  badgeTxt:      { color: '#fff', fontSize: 9, fontWeight: '800' },

  avatarBtn:     { width: 40, height: 40, borderRadius: RADIUS.full, backgroundColor: 'rgba(255,255,255,0.25)', justifyContent: 'center', alignItems: 'center' },
  avatarText:    { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.md },

  statsBar:      { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.15)', borderRadius: RADIUS.lg, padding: SPACING.sm },
  statItem:      { flex: 1, alignItems: 'center' },
  statValue:     { fontSize: FONTS.sizes.md, fontWeight: '800', color: '#fff' },
  statLabel:     { fontSize: 10, color: 'rgba(255,255,255,0.75)', marginTop: 2 },
  statDivider:   { width: 1, backgroundColor: 'rgba(255,255,255,0.25)', marginVertical: 4 },

  section:       { paddingHorizontal: SPACING.md, marginTop: SPACING.md },
  sectionHeader: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: SPACING.sm },
  sectionTitle:  { fontWeight: '800', fontSize: FONTS.sizes.lg, color: COLORS.text, marginBottom: SPACING.sm },
  seeAll:        { fontSize: FONTS.sizes.sm, color: COLORS.primaryDark, fontWeight: '700' },
  loadingBox:    { padding: SPACING.xl, alignItems: 'center' },

  summaryRow:    { flexDirection: 'row', gap: SPACING.sm },
  summaryCard:   { flex: 1, backgroundColor: '#fff', borderRadius: RADIUS.xl, padding: SPACING.md, alignItems: 'center', gap: 6, ...SHADOW },
  summaryIcon:   { width: 44, height: 44, borderRadius: RADIUS.full, justifyContent: 'center', alignItems: 'center' },
  summaryValue:  { fontWeight: '800', fontSize: FONTS.sizes.lg, color: COLORS.text },
  summaryLabel:  { color: COLORS.textMuted, fontSize: FONTS.sizes.xs, textAlign: 'center' },

  actionGrid:    { flexDirection: 'row', gap: SPACING.sm },
  actionBtn:     { flex: 1, backgroundColor: '#fff', borderRadius: RADIUS.xl, paddingVertical: SPACING.md, alignItems: 'center', gap: 6, ...SHADOW },
  actionIcon:    { width: 48, height: 48, borderRadius: RADIUS.full, justifyContent: 'center', alignItems: 'center' },
  actionLabel:   { fontWeight: '700', fontSize: FONTS.sizes.xs, color: COLORS.text },
  actionBadge:   { position: 'absolute', top: -4, right: -4, backgroundColor: COLORS.danger, borderRadius: RADIUS.full, minWidth: 18, height: 18, justifyContent: 'center', alignItems: 'center', paddingHorizontal: 4, borderWidth: 2, borderColor: '#fff' },
  actionBadgeTxt:{ color: '#fff', fontSize: 9, fontWeight: '800' },

  bookingCard:   { backgroundColor: '#fff', borderRadius: RADIUS.xl, padding: SPACING.md, marginBottom: SPACING.sm, flexDirection: 'row', alignItems: 'center', gap: SPACING.sm, ...SHADOW },
  bookingAccent: { width: 4, alignSelf: 'stretch', borderRadius: RADIUS.full, backgroundColor: COLORS.primaryDark },
  bookingTopRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 5 },
  bookingPackage:{ fontWeight: '700', fontSize: FONTS.sizes.sm, color: COLORS.text, flex: 1 },
  bookingPrice:  { fontWeight: '800', fontSize: FONTS.sizes.md, color: COLORS.primaryDark, marginLeft: SPACING.sm },
  bookingMeta:   { flexDirection: 'row', alignItems: 'center', gap: 4, marginBottom: 3 },
  metaTxt:       { color: COLORS.textMuted, fontSize: FONTS.sizes.xs },
  dot:           { color: COLORS.border, fontSize: FONTS.sizes.xs },

  emptyCard:     { backgroundColor: '#fff', borderRadius: RADIUS.xl, padding: SPACING.xl, alignItems: 'center', gap: SPACING.sm, ...SHADOW },
  emptyTitle:    { fontWeight: '700', fontSize: FONTS.sizes.md, color: COLORS.text },
  emptySub:      { color: COLORS.textMuted, fontSize: FONTS.sizes.sm, textAlign: 'center' },
});
