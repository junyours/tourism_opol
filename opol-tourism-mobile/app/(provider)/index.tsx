import { useEffect, useState, useCallback } from 'react';
import {
  View,
  Text,
  ScrollView,
  StyleSheet,
  TouchableOpacity,
  RefreshControl,
  ActivityIndicator,
  Modal,
  FlatList,
  ListRenderItemInfo,
} from 'react-native';
import { useRouter } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { LinearGradient } from 'expo-linear-gradient';
import { useAuthStore } from '../../src/stores/authStore';
import { providerApi } from '../../src/services/providerApi';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../src/constants/theme';

interface Notification {
  id:      string;
  type:    'booking' | 'info';
  title:   string;
  message: string;
  read:    boolean;
  time:    string;
}

interface Stats {
  services:     number;
  bookings:     number;
  new_bookings: number;
  total_views:  number;
}

const EMPTY_STATS: Stats = {
  services: 0, bookings: 0, new_bookings: 0, total_views: 0,
};

export default function ProviderHomeScreen() {
  const { user } = useAuthStore();
  const router   = useRouter();

  const [stats, setStats]           = useState<Stats>(EMPTY_STATS);
  const [loading, setLoading]       = useState<boolean>(true);
  const [refreshing, setRefreshing] = useState<boolean>(false);
  const [notifModal, setNotifModal] = useState<boolean>(false);
  const [notifs, setNotifs]         = useState<Notification[]>([]);
  const [prevStats, setPrevStats]   = useState<Stats | null>(null);

  const generateNotifs = (current: Stats, previous: Stats | null): Notification[] => {
    const list: Notification[] = [];
    if (!previous) return list;
    if (current.new_bookings > (previous.new_bookings ?? 0)) {
      const count = current.new_bookings - (previous.new_bookings ?? 0);
      list.push({
        id:      Date.now().toString(),
        type:    'booking',
        title:   'New Booking! 📋',
        message: `You have ${count} new booking request${count > 1 ? 's' : ''}. Check your bookings to respond.`,
        read:    false,
        time:    'Just now',
      });
    }
    return list;
  };

  const load = useCallback(async (): Promise<void> => {
    try {
      const res = await providerApi.getStats();
      if (res.data) {
        const newNotifs = generateNotifs(res.data, prevStats);
        if (newNotifs.length > 0) setNotifs((prev) => [...newNotifs, ...prev]);
        setPrevStats(res.data);
        setStats(res.data);
      }
    } catch (_e) { /* silent */ }
    finally { setLoading(false); setRefreshing(false); }
  }, [prevStats]);

  useEffect(() => { load(); }, [load]);

  const unreadCount = notifs.filter((n) => !n.read).length;
  const markAllRead = () => setNotifs((prev) => prev.map((n) => ({ ...n, read: true })));

  // Booking rate: bookings per service, capped at 100
  const bookingRate = stats.services > 0
    ? Math.min(Math.round((stats.bookings / (stats.services * 10)) * 100), 100)
    : 0;

  const quickActions = [
    { label: 'Add Service', icon: 'construct-outline', route: '/(provider)/listings/add-service', color: COLORS.secondary },
    { label: 'My Services', icon: 'grid-outline',      route: '/(provider)/listings',             color: COLORS.primary   },
    { label: 'Bookings',    icon: 'receipt-outline',   route: '/(provider)/bookings',             color: COLORS.success   },
    { label: 'My Profile',  icon: 'person-outline',    route: '/(provider)/profile',              color: COLORS.warning   },
  ];

  const renderNotif = ({ item }: ListRenderItemInfo<Notification>) => {
    const meta = item.type === 'booking'
      ? { icon: 'receipt',           color: COLORS.secondary }
      : { icon: 'information-circle', color: COLORS.primary  };
    return (
      <View style={[styles.notifItem, !item.read && styles.notifItemUnread]}>
        <View style={[styles.notifIconWrap, { backgroundColor: meta.color + '18' }]}>
          <Ionicons name={meta.icon as any} size={20} color={meta.color} />
        </View>
        <View style={styles.notifContent}>
          <Text style={styles.notifTitle}>{item.title}</Text>
          <Text style={styles.notifMessage}>{item.message}</Text>
          <Text style={styles.notifTime}>{item.time}</Text>
        </View>
        {!item.read && <View style={styles.unreadDot} />}
      </View>
    );
  };

  if (loading) {
    return (
      <View style={styles.center}>
        <ActivityIndicator size="large" color={COLORS.primary} />
      </View>
    );
  }

  const isEmpty = stats.services === 0 && stats.bookings === 0;

  return (
    <>
      <ScrollView
        style={styles.container}
        contentContainerStyle={{ paddingBottom: 48 }}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => { setRefreshing(true); load(); }}
            tintColor={COLORS.primary}
          />
        }
      >
        {/* ── Header gradient ─────────────────────────────────── */}
        <LinearGradient colors={COLORS.gradient} style={styles.header}>
          <View style={styles.headerTop}>
            <View style={styles.headerLeft}>
              <Text style={styles.greeting}>Welcome back,</Text>
              <Text style={styles.name}>{user?.full_name ?? 'Provider'}</Text>
              <View style={styles.badgeRow}>
                <View style={styles.badge}>
                  <Ionicons name="construct-outline" size={11} color={COLORS.white} />
                  <Text style={styles.badgeText}>Service Provider</Text>
                </View>
                {user?.barangay && (
                  <View style={styles.badge}>
                    <Ionicons name="location-outline" size={11} color={COLORS.white} />
                    <Text style={styles.badgeText}>{user.barangay}</Text>
                  </View>
                )}
              </View>
            </View>

            <TouchableOpacity
              style={styles.notifBtn}
              onPress={() => { setNotifModal(true); markAllRead(); }}
            >
              <Ionicons name="notifications-outline" size={22} color={COLORS.white} />
              {unreadCount > 0 && (
                <View style={styles.notifBadge}>
                  <Text style={styles.notifBadgeText}>{unreadCount > 9 ? '9+' : unreadCount}</Text>
                </View>
              )}
            </TouchableOpacity>
          </View>

          {/* Stat chips */}
          <View style={styles.statsRow}>
            {([
              { label: 'Services',  value: stats.services,     icon: 'construct-outline' },
              { label: 'Bookings',  value: stats.bookings,     icon: 'receipt-outline'   },
              { label: 'New Today', value: stats.new_bookings, icon: 'star-outline'      },
              { label: 'Views',     value: stats.total_views,  icon: 'eye-outline'       },
            ] as { label: string; value: number; icon: string }[]).map((s) => (
              <View key={s.label} style={styles.statItem}>
                <Ionicons name={s.icon as any} size={13} color="rgba(255,255,255,0.85)" />
                <Text style={styles.statValue}>{s.value ?? 0}</Text>
                <Text style={styles.statLabel}>{s.label}</Text>
              </View>
            ))}
          </View>
        </LinearGradient>

        {/* ── New Bookings Banner ─────────────────────────────── */}
        {stats.new_bookings > 0 && (
          <TouchableOpacity
            style={styles.bookingBanner}
            onPress={() => router.push('/(provider)/bookings' as any)}
            activeOpacity={0.8}
          >
            <View style={styles.bannerLeft}>
              <View style={styles.bannerIconWrap}>
                <Ionicons name="receipt-outline" size={16} color={COLORS.primary} />
              </View>
              <Text style={styles.bookingBannerText}>
                <Text style={{ fontWeight: '800' }}>{stats.new_bookings}</Text>
                {' '}new booking{stats.new_bookings > 1 ? 's' : ''} today!
              </Text>
            </View>
            <Ionicons name="chevron-forward" size={16} color={COLORS.primary} />
          </TouchableOpacity>
        )}

        {/* ── Quick Actions ───────────────────────────────────── */}
        <View style={styles.section}>
          <Text style={styles.sectionTitle}>Quick Actions</Text>
          <View style={styles.actionsGrid}>
            {quickActions.map((a) => (
              <TouchableOpacity
                key={a.label}
                style={styles.actionCard}
                onPress={() => router.push(a.route as any)}
                activeOpacity={0.75}
              >
                <View style={[styles.actionIconWrap, { backgroundColor: a.color + '18' }]}>
                  <Ionicons name={a.icon as any} size={26} color={a.color} />
                </View>
                <Text style={styles.actionLabel}>{a.label}</Text>
              </TouchableOpacity>
            ))}
          </View>
        </View>

        {/* ── Performance Cards ───────────────────────────────── */}
        {!isEmpty && (
          <View style={styles.section}>
            <Text style={styles.sectionTitle}>Your Performance</Text>

            {/* Row 1 */}
            <View style={styles.cardRow}>

              {/* Services Listed */}
              <View style={[styles.perfCard, { borderTopColor: COLORS.secondary }]}>
                <View style={[styles.perfIconWrap, { backgroundColor: COLORS.secondary + '15' }]}>
                  <Ionicons name="construct-outline" size={22} color={COLORS.secondary} />
                </View>
                <Text style={styles.perfValue}>{stats.services}</Text>
                <Text style={styles.perfLabel}>Services Listed</Text>
                <View style={styles.perfDivider} />
                <Text style={styles.perfSub}>
                  {stats.services === 1 ? '1 active listing' : `${stats.services} active listings`}
                </Text>
              </View>

              {/* Total Bookings */}
              <View style={[styles.perfCard, { borderTopColor: COLORS.primary }]}>
                <View style={[styles.perfIconWrap, { backgroundColor: COLORS.primary + '15' }]}>
                  <Ionicons name="receipt-outline" size={22} color={COLORS.primary} />
                </View>
                <Text style={styles.perfValue}>{stats.bookings}</Text>
                <Text style={styles.perfLabel}>Total Bookings</Text>
                <View style={styles.perfDivider} />
                <Text style={[styles.perfSub, stats.new_bookings > 0 && { color: COLORS.success, fontWeight: '700' }]}>
                  {stats.new_bookings > 0 ? `+${stats.new_bookings} new today` : 'No new bookings today'}
                </Text>
              </View>

            </View>

            {/* Row 2 */}
            <View style={[styles.cardRow, { marginTop: 10 }]}>

              {/* Profile Views */}
              <View style={[styles.perfCard, { borderTopColor: COLORS.warning }]}>
                <View style={[styles.perfIconWrap, { backgroundColor: COLORS.warning + '15' }]}>
                  <Ionicons name="eye-outline" size={22} color={COLORS.warning} />
                </View>
                <Text style={styles.perfValue}>{stats.total_views}</Text>
                <Text style={styles.perfLabel}>Profile Views</Text>
                <View style={styles.perfDivider} />
                <Text style={styles.perfSub}>Tourist impressions</Text>
              </View>

              {/* Booking Rate with progress bar */}
              <View style={[styles.perfCard, { borderTopColor: COLORS.success }]}>
                <View style={[styles.perfIconWrap, { backgroundColor: COLORS.success + '15' }]}>
                  <Ionicons name="trending-up-outline" size={22} color={COLORS.success} />
                </View>
                <Text style={styles.perfValue}>{bookingRate}%</Text>
                <Text style={styles.perfLabel}>Booking Rate</Text>
                <View style={styles.perfDivider} />
                <View style={styles.miniBarTrack}>
                  <View
                    style={[
                      styles.miniBarFill,
                      {
                        width: `${bookingRate}%` as any,
                        backgroundColor: bookingRate >= 60 ? COLORS.success : bookingRate >= 30 ? COLORS.warning : COLORS.primary,
                      },
                    ]}
                  />
                </View>
                <Text style={[styles.perfSub, { marginTop: 4 }]}>
                  {bookingRate >= 60 ? '🔥 Great performance' : bookingRate >= 30 ? '📈 Growing' : 'Keep adding services'}
                </Text>
              </View>

            </View>
          </View>
        )}

        {/* ── Empty State ─────────────────────────────────────── */}
        {isEmpty && (
          <View style={styles.emptyState}>
            <View style={styles.emptyIconWrap}>
              <Ionicons name="construct-outline" size={36} color={COLORS.textMuted} />
            </View>
            <Text style={styles.emptyTitle}>Nothing here yet</Text>
            <Text style={styles.emptySub}>
              Add your first service to start receiving bookings from tourists in Opol.
            </Text>
            <TouchableOpacity
              style={styles.emptyBtn}
              onPress={() => router.push('/(provider)/listings/add-service' as any)}
            >
              <Ionicons name="add-circle-outline" size={16} color={COLORS.white} />
              <Text style={styles.emptyBtnText}>Add Your First Service</Text>
            </TouchableOpacity>
          </View>
        )}

      </ScrollView>

      {/* ── Notification Modal ───────────────────────────────── */}
      <Modal visible={notifModal} transparent animationType="slide">
        <View style={styles.modalOverlay}>
          <View style={styles.modalCard}>
            <View style={styles.modalHandle} />

            <View style={styles.modalHeader}>
              <View>
                <Text style={styles.modalTitle}>Notifications</Text>
                {unreadCount > 0 && (
                  <Text style={styles.modalSubtitle}>{unreadCount} unread</Text>
                )}
              </View>
              <TouchableOpacity style={styles.modalCloseBtn} onPress={() => setNotifModal(false)}>
                <Ionicons name="close" size={18} color={COLORS.text} />
              </TouchableOpacity>
            </View>

            {notifs.length === 0 ? (
              <View style={styles.notifEmpty}>
                <View style={styles.notifEmptyIconWrap}>
                  <Ionicons name="notifications-off-outline" size={36} color={COLORS.textMuted} />
                </View>
                <Text style={styles.notifEmptyText}>No notifications yet</Text>
                <Text style={styles.notifEmptySubtext}>
                  You'll be notified when you receive new booking requests.
                </Text>
              </View>
            ) : (
              <FlatList<Notification>
                data={notifs}
                keyExtractor={(item) => item.id}
                renderItem={renderNotif}
                contentContainerStyle={{ paddingBottom: 20 }}
                showsVerticalScrollIndicator={false}
              />
            )}
          </View>
        </View>
      </Modal>
    </>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: COLORS.background },
  center:    { flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: COLORS.background },

  // Header
  header:     { paddingTop: 60, paddingBottom: 28, paddingHorizontal: SPACING.lg },
  headerTop:  { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: SPACING.lg },
  headerLeft: { flex: 1, marginRight: SPACING.sm },
  greeting:   { color: 'rgba(255,255,255,0.75)', fontSize: FONTS.sizes.sm, marginBottom: 2 },
  name:       { color: COLORS.white, fontSize: FONTS.sizes.xxl, fontWeight: '800', marginBottom: 8, letterSpacing: -0.5 },
  badgeRow:   { flexDirection: 'row', gap: 6, flexWrap: 'wrap' },
  badge:      { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(255,255,255,0.22)', borderRadius: RADIUS.full, paddingHorizontal: 9, paddingVertical: 4 },
  badgeText:  { color: COLORS.white, fontSize: 10, fontWeight: '600' },

  notifBtn:       { width: 40, height: 40, borderRadius: 20, backgroundColor: 'rgba(255,255,255,0.22)', justifyContent: 'center', alignItems: 'center' },
  notifBadge:     { position: 'absolute', top: -3, right: -3, backgroundColor: COLORS.text, borderRadius: RADIUS.full, minWidth: 18, height: 18, justifyContent: 'center', alignItems: 'center', paddingHorizontal: 4, borderWidth: 1.5, borderColor: COLORS.primary },
  notifBadgeText: { color: COLORS.white, fontSize: 9, fontWeight: '800' },

  statsRow:  { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.16)', borderRadius: RADIUS.lg, padding: SPACING.sm, gap: 2 },
  statItem:  { flex: 1, alignItems: 'center', gap: 3 },
  statValue: { color: COLORS.white, fontSize: FONTS.sizes.md, fontWeight: '800' },
  statLabel: { color: 'rgba(255,255,255,0.75)', fontSize: 8, fontWeight: '600', textTransform: 'uppercase', letterSpacing: 0.3, textAlign: 'center' },

  // Banner
  bookingBanner:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginHorizontal: SPACING.md, marginTop: SPACING.md, backgroundColor: COLORS.warmWhite, borderWidth: 1, borderColor: COLORS.primary + '40', borderRadius: RADIUS.lg, padding: SPACING.md, ...SHADOW },
  bannerLeft:       { flexDirection: 'row', alignItems: 'center', gap: 10, flex: 1 },
  bannerIconWrap:   { width: 32, height: 32, borderRadius: 16, backgroundColor: COLORS.primary + '18', justifyContent: 'center', alignItems: 'center' },
  bookingBannerText:{ fontSize: FONTS.sizes.sm, color: COLORS.primary, flex: 1, fontWeight: '500' },

  // Section
  section:      { paddingHorizontal: SPACING.md, marginTop: SPACING.lg },
  sectionTitle: { fontSize: FONTS.sizes.md, fontWeight: '800', color: COLORS.text, marginBottom: SPACING.md, letterSpacing: -0.3 },

  // Quick actions
  actionsGrid:    { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  actionCard:     { flex: 1, minWidth: '44%', backgroundColor: COLORS.white, borderRadius: RADIUS.lg, padding: SPACING.md, alignItems: 'center', gap: 8, ...SHADOW },
  actionIconWrap: { width: 50, height: 50, borderRadius: 25, justifyContent: 'center', alignItems: 'center' },
  actionLabel:    { fontSize: FONTS.sizes.xs, fontWeight: '700', color: COLORS.text, textAlign: 'center' },

  // Performance cards
  cardRow:      { flexDirection: 'row', gap: 10 },
  perfCard:     { flex: 1, backgroundColor: COLORS.white, borderRadius: RADIUS.lg, padding: SPACING.md, alignItems: 'center', borderTopWidth: 3, ...SHADOW },
  perfIconWrap: { width: 44, height: 44, borderRadius: 22, justifyContent: 'center', alignItems: 'center', marginBottom: 6 },
  perfValue:    { fontSize: FONTS.sizes.xl, fontWeight: '800', color: COLORS.text },
  perfLabel:    { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, fontWeight: '600', textAlign: 'center', marginTop: 2 },
  perfDivider:  { width: '100%', height: 1, backgroundColor: COLORS.border, marginVertical: 8 },
  perfSub:      { fontSize: 10, color: COLORS.textMuted, textAlign: 'center', fontWeight: '500' },
  miniBarTrack: { width: '100%', height: 6, backgroundColor: COLORS.border, borderRadius: RADIUS.full, overflow: 'hidden' },
  miniBarFill:  { height: '100%', borderRadius: RADIUS.full },

  // Empty state
  emptyState:    { margin: SPACING.md, marginTop: SPACING.lg, backgroundColor: COLORS.white, borderRadius: RADIUS.xl, padding: SPACING.xl, alignItems: 'center', ...SHADOW },
  emptyIconWrap: { width: 72, height: 72, borderRadius: 36, backgroundColor: COLORS.sand, justifyContent: 'center', alignItems: 'center', marginBottom: SPACING.md },
  emptyTitle:    { fontSize: FONTS.sizes.md, fontWeight: '800', color: COLORS.text, marginBottom: 6 },
  emptySub:      { fontSize: FONTS.sizes.sm, color: COLORS.textMuted, textAlign: 'center', lineHeight: 20, marginBottom: SPACING.lg },
  emptyBtn:      { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: COLORS.primary, borderRadius: RADIUS.full, paddingHorizontal: SPACING.lg, paddingVertical: SPACING.sm + 2 },
  emptyBtnText:  { color: COLORS.white, fontSize: FONTS.sizes.sm, fontWeight: '700' },

  // Modal
  modalOverlay:  { flex: 1, backgroundColor: 'rgba(45,31,28,0.55)', justifyContent: 'flex-end' },
  modalCard:     { backgroundColor: COLORS.warmWhite, borderTopLeftRadius: RADIUS.xl, borderTopRightRadius: RADIUS.xl, padding: SPACING.lg, paddingBottom: 40, maxHeight: '80%' },
  modalHandle:   { width: 36, height: 4, borderRadius: 2, backgroundColor: COLORS.border, alignSelf: 'center', marginBottom: SPACING.md },
  modalHeader:   { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: SPACING.md },
  modalTitle:    { fontSize: FONTS.sizes.lg, fontWeight: '800', color: COLORS.text },
  modalSubtitle: { fontSize: FONTS.sizes.xs, color: COLORS.primary, fontWeight: '600', marginTop: 2 },
  modalCloseBtn: { width: 32, height: 32, borderRadius: 16, backgroundColor: COLORS.sand, justifyContent: 'center', alignItems: 'center' },

  notifItem:         { flexDirection: 'row', alignItems: 'flex-start', gap: 12, paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: COLORS.border },
  notifItemUnread:   { backgroundColor: COLORS.primary + '07' },
  notifIconWrap:     { width: 40, height: 40, borderRadius: 20, justifyContent: 'center', alignItems: 'center', flexShrink: 0 },
  notifContent:      { flex: 1 },
  notifTitle:        { fontSize: FONTS.sizes.sm, fontWeight: '700', color: COLORS.text, marginBottom: 2 },
  notifMessage:      { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, lineHeight: 18 },
  notifTime:         { fontSize: 10, color: COLORS.textMuted, marginTop: 4, fontWeight: '500' },
  unreadDot:         { width: 8, height: 8, borderRadius: 4, backgroundColor: COLORS.primary, marginTop: 6, flexShrink: 0 },

  notifEmpty:         { alignItems: 'center', paddingVertical: 48 },
  notifEmptyIconWrap: { width: 72, height: 72, borderRadius: 36, backgroundColor: COLORS.sand, justifyContent: 'center', alignItems: 'center', marginBottom: SPACING.md },
  notifEmptyText:     { fontSize: FONTS.sizes.md, fontWeight: '700', color: COLORS.text, marginBottom: 6 },
  notifEmptySubtext:  { fontSize: FONTS.sizes.sm, color: COLORS.textMuted, textAlign: 'center', lineHeight: 20, paddingHorizontal: SPACING.lg },
});