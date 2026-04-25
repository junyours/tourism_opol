import { useEffect, useState, useCallback } from 'react';
import {
  View, Text, ScrollView, StyleSheet,
  TouchableOpacity, RefreshControl, ActivityIndicator,
  Modal, FlatList,
} from 'react-native';
import { useRouter } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { LinearGradient } from 'expo-linear-gradient';
import { useAuthStore } from '../../src/stores/authStore';
import { providerApi } from '../../src/services/providerApi';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../src/constants/theme';

interface Notification {
  id:      string;
  type:    'approved' | 'rejected' | 'booking';
  title:   string;
  message: string;
  read:    boolean;
  time:    string;
}

interface Stats {
  products:     number;
  services:     number;
  pending:      number;
  approved:     number;
  bookings:     number;
  new_bookings: number;
}

export default function ProviderHomeScreen() {
  const { user } = useAuthStore();
  const router   = useRouter();

  const [stats, setStats]           = useState<Stats>({ products: 0, services: 0, pending: 0, approved: 0, bookings: 0, new_bookings: 0 });
  const [loading, setLoading]       = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [notifModal, setNotifModal] = useState(false);
  const [notifs, setNotifs]         = useState<Notification[]>([]);
  const [prevStats, setPrevStats]   = useState<Stats | null>(null);

  const generateNotifs = (current: Stats, previous: Stats | null): Notification[] => {
    const list: Notification[] = [];
    if (!previous) return list;

    // Approved notification
    if (current.approved > previous.approved) {
      const count = current.approved - previous.approved;
      list.push({
        id:      Date.now().toString(),
        type:    'approved',
        title:   'Listing Approved! 🎉',
        message: `${count} of your listing${count > 1 ? 's were' : ' was'} approved by barangay staff and is now live.`,
        read:    false,
        time:    'Just now',
      });
    }

    // Rejected notification
    if (current.pending < previous.pending && current.approved === previous.approved) {
      list.push({
        id:      (Date.now() + 1).toString(),
        type:    'rejected',
        title:   'Listing Rejected',
        message: 'One of your listings was rejected. Check your listings for the reason.',
        read:    false,
        time:    'Just now',
      });
    }

    // Booking notification
    if (current.new_bookings > (previous.new_bookings ?? 0)) {
      const count = current.new_bookings - (previous.new_bookings ?? 0);
      list.push({
        id:      (Date.now() + 2).toString(),
        type:    'booking',
        title:   'New Booking! 📦',
        message: `You have ${count} new booking request${count > 1 ? 's' : ''}. Check your bookings to respond.`,
        read:    false,
        time:    'Just now',
      });
    }

    return list;
  };

  const load = useCallback(async () => {
    try {
      const res = await providerApi.getStats();
      if (res.data) {
        const newNotifs = generateNotifs(res.data, prevStats);
        if (newNotifs.length > 0) {
          setNotifs(prev => [...newNotifs, ...prev]);
        }
        setPrevStats(res.data);
        setStats(res.data);
      }
    } catch {}
    finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, [prevStats]);

  useEffect(() => { load(); }, [load]);

  const unreadCount = notifs.filter(n => !n.read).length;

  const markAllRead = () => setNotifs(prev => prev.map(n => ({ ...n, read: true })));

  const quickActions = [
    { label: 'Add Product', icon: 'cube-outline',      route: '/(provider)/listings/add-product', color: COLORS.primary     },
    { label: 'Add Service', icon: 'construct-outline', route: '/(provider)/listings/add-service', color: COLORS.primaryDark },
    { label: 'My Listings', icon: 'grid-outline',      route: '/(provider)/listings',             color: COLORS.warning     },
    { label: 'Bookings',    icon: 'receipt-outline',   route: '/(provider)/bookings',             color: COLORS.success     },
  ];

  const NOTIF_ICONS: Record<string, { icon: string; color: string }> = {
    approved: { icon: 'checkmark-circle', color: COLORS.success },
    rejected: { icon: 'close-circle',     color: COLORS.danger  },
    booking:  { icon: 'receipt',          color: COLORS.primary },
  };

  if (loading) {
    return (
      <View style={styles.center}>
        <ActivityIndicator size="large" color={COLORS.primary} />
      </View>
    );
  }

  return (
    <>
      <ScrollView
        style={styles.container}
        contentContainerStyle={{ paddingBottom: 32 }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} />}
      >
        {/* Header */}
        <LinearGradient colors={COLORS.gradient} style={styles.header}>
          <View style={styles.headerTop}>
            <View style={styles.headerLeft}>
              <Text style={styles.greeting}>Welcome back,</Text>
              <Text style={styles.name}>{user?.full_name ?? 'Provider'}</Text>
              <View style={styles.badgeRow}>
                <View style={styles.badge}>
                  <Ionicons name="storefront-outline" size={11} color={COLORS.white} />
                  <Text style={styles.badgeText}>Local Provider</Text>
                </View>
                {user?.barangay && (
                  <View style={styles.badge}>
                    <Ionicons name="location-outline" size={11} color={COLORS.white} />
                    <Text style={styles.badgeText}>{user.barangay}</Text>
                  </View>
                )}
              </View>
            </View>

            {/* Notification Bell */}
            <TouchableOpacity
              style={styles.notifBtn}
              onPress={() => { setNotifModal(true); markAllRead(); }}
            >
              <Ionicons name="notifications-outline" size={22} color={COLORS.white} />
              {unreadCount > 0 && (
                <View style={styles.notifBadge}>
                  <Text style={styles.notifBadgeText}>
                    {unreadCount > 9 ? '9+' : unreadCount}
                  </Text>
                </View>
              )}
            </TouchableOpacity>
          </View>

          {/* Stats Row */}
          <View style={styles.statsRow}>
            {[
              { label: 'Products', value: stats.products,    icon: 'cube-outline'             },
              { label: 'Services', value: stats.services,    icon: 'construct-outline'        },
              { label: 'Pending',  value: stats.pending,     icon: 'time-outline'             },
              { label: 'Approved', value: stats.approved,    icon: 'checkmark-circle-outline' },
              { label: 'Bookings', value: stats.bookings,    icon: 'receipt-outline'          },
            ].map(s => (
              <View key={s.label} style={styles.statItem}>
                <Ionicons name={s.icon as any} size={14} color="rgba(255,255,255,0.85)" />
                <Text style={styles.statValue}>{s.value ?? 0}</Text>
                <Text style={styles.statLabel}>{s.label}</Text>
              </View>
            ))}
          </View>
        </LinearGradient>

        {/* Pending Alert Banner */}
        {stats.pending > 0 && (
          <TouchableOpacity
            style={styles.pendingBanner}
            onPress={() => router.push('/(provider)/listings')}
          >
            <View style={styles.pendingBannerLeft}>
              <Ionicons name="time-outline" size={18} color={COLORS.warning} />
              <Text style={styles.pendingBannerText}>
                You have <Text style={{ fontWeight: '700' }}>{stats.pending}</Text> listing{stats.pending > 1 ? 's' : ''} waiting for approval
              </Text>
            </View>
            <Ionicons name="chevron-forward" size={16} color={COLORS.warning} />
          </TouchableOpacity>
        )}

        {/* New Bookings Banner */}
        {stats.new_bookings > 0 && (
          <TouchableOpacity
            style={styles.bookingBanner}
            onPress={() => router.push('/(provider)/bookings')}
          >
            <View style={styles.pendingBannerLeft}>
              <Ionicons name="receipt-outline" size={18} color={COLORS.primary} />
              <Text style={styles.bookingBannerText}>
                You have <Text style={{ fontWeight: '700' }}>{stats.new_bookings}</Text> new booking{stats.new_bookings > 1 ? 's' : ''} today!
              </Text>
            </View>
            <Ionicons name="chevron-forward" size={16} color={COLORS.primary} />
          </TouchableOpacity>
        )}

        {/* Quick Actions */}
        <View style={styles.section}>
          <Text style={styles.sectionTitle}>Quick Actions</Text>
          <View style={styles.actionsGrid}>
            {quickActions.map(action => (
              <TouchableOpacity
                key={action.label}
                style={styles.actionCard}
                onPress={() => router.push(action.route as any)}
              >
                <View style={[styles.actionIcon, { backgroundColor: action.color + '15' }]}>
                  <Ionicons name={action.icon as any} size={24} color={action.color} />
                </View>
                <Text style={styles.actionLabel}>{action.label}</Text>
              </TouchableOpacity>
            ))}
          </View>
        </View>

        {/* Info Banner */}
        <View style={styles.infoBanner}>
          <Ionicons name="information-circle-outline" size={18} color={COLORS.primary} />
          <Text style={styles.infoText}>
            All submitted products and services go to Barangay Staff for approval before going live.
          </Text>
        </View>
      </ScrollView>

      {/* Notification Modal */}
      <Modal visible={notifModal} transparent animationType="slide">
        <View style={styles.modalOverlay}>
          <View style={styles.modalCard}>
            <View style={styles.modalHeader}>
              <Text style={styles.modalTitle}>Notifications</Text>
              <TouchableOpacity onPress={() => setNotifModal(false)}>
                <Ionicons name="close" size={22} color={COLORS.text} />
              </TouchableOpacity>
            </View>

            {notifs.length === 0 ? (
              <View style={styles.notifEmpty}>
                <Ionicons name="notifications-off-outline" size={48} color={COLORS.textMuted} />
                <Text style={styles.notifEmptyText}>No notifications yet</Text>
                <Text style={styles.notifEmptySubtext}>
                  You'll be notified when your listings are approved, rejected, or when you receive a booking.
                </Text>
              </View>
            ) : (
              <FlatList
                data={notifs}
                keyExtractor={item => item.id}
                renderItem={({ item }) => {
                  const meta = NOTIF_ICONS[item.type] ?? NOTIF_ICONS.booking;
                  return (
                    <View style={[styles.notifItem, !item.read && styles.notifItemUnread]}>
                      <View style={[styles.notifIcon, { backgroundColor: meta.color + '15' }]}>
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
                }}
                contentContainerStyle={{ paddingBottom: 20 }}
              />
            )}
          </View>
        </View>
      </Modal>
    </>
  );
}

const styles = StyleSheet.create({
  container:         { flex: 1, backgroundColor: COLORS.background },
  center:            { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:            { paddingTop: 60, paddingBottom: 24, paddingHorizontal: SPACING.lg },
  headerTop:         { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: SPACING.lg },
  headerLeft:        { flex: 1 },
  greeting:          { color: 'rgba(255,255,255,0.75)', fontSize: FONTS.sizes.sm },
  name:              { color: COLORS.white, fontSize: FONTS.sizes.xl, fontWeight: '700', marginBottom: 6 },
  badgeRow:          { flexDirection: 'row', gap: 6, flexWrap: 'wrap' },
  badge:             { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(255,255,255,0.2)', borderRadius: RADIUS.full, paddingHorizontal: 8, paddingVertical: 3 },
  badgeText:         { color: COLORS.white, fontSize: 10 },
  notifBtn:          { width: 38, height: 38, borderRadius: 19, backgroundColor: 'rgba(255,255,255,0.2)', justifyContent: 'center', alignItems: 'center' },
  notifBadge:        { position: 'absolute', top: -2, right: -2, backgroundColor: COLORS.danger, borderRadius: 10, minWidth: 18, height: 18, justifyContent: 'center', alignItems: 'center', paddingHorizontal: 4 },
  notifBadgeText:    { color: COLORS.white, fontSize: 10, fontWeight: '700' },
  statsRow:          { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.15)', borderRadius: RADIUS.lg, padding: SPACING.sm },
  statItem:          { flex: 1, alignItems: 'center', gap: 2 },
  statValue:         { color: COLORS.white, fontSize: FONTS.sizes.md, fontWeight: '700' },
  statLabel:         { color: 'rgba(255,255,255,0.75)', fontSize: 9, fontWeight: '600' },
  pendingBanner:     { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginHorizontal: SPACING.md, marginTop: SPACING.md, backgroundColor: COLORS.warning + '15', borderWidth: 1, borderColor: COLORS.warning + '40', borderRadius: RADIUS.lg, padding: SPACING.md },
  bookingBanner:     { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginHorizontal: SPACING.md, marginTop: SPACING.sm, backgroundColor: COLORS.primary + '15', borderWidth: 1, borderColor: COLORS.primary + '40', borderRadius: RADIUS.lg, padding: SPACING.md },
  pendingBannerLeft: { flexDirection: 'row', alignItems: 'center', gap: 8, flex: 1 },
  pendingBannerText: { fontSize: FONTS.sizes.sm, color: COLORS.warning, flex: 1 },
  bookingBannerText: { fontSize: FONTS.sizes.sm, color: COLORS.primary, flex: 1 },
  section:           { paddingHorizontal: SPACING.md, marginTop: SPACING.md },
  sectionTitle:      { fontSize: FONTS.sizes.md, fontWeight: '700', color: COLORS.text, marginBottom: SPACING.md },
  actionsGrid:       { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  actionCard:        { flex: 1, minWidth: '44%', backgroundColor: COLORS.white, borderRadius: RADIUS.lg, padding: SPACING.md, alignItems: 'center', gap: 8, ...SHADOW },
  actionIcon:        { width: 46, height: 46, borderRadius: 23, justifyContent: 'center', alignItems: 'center' },
  actionLabel:       { fontSize: FONTS.sizes.xs, fontWeight: '600', color: COLORS.text, textAlign: 'center' },
  infoBanner:        { margin: SPACING.md, backgroundColor: COLORS.primary + '12', borderRadius: RADIUS.lg, padding: SPACING.md, flexDirection: 'row', gap: 8, alignItems: 'flex-start' },
  infoText:          { flex: 1, fontSize: FONTS.sizes.xs, color: COLORS.primary, lineHeight: 18 },
  modalOverlay:      { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  modalCard:         { backgroundColor: COLORS.white, borderTopLeftRadius: RADIUS.xl, borderTopRightRadius: RADIUS.xl, padding: SPACING.lg, paddingBottom: 40, maxHeight: '80%' },
  modalHeader:       { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: SPACING.md },
  modalTitle:        { fontSize: FONTS.sizes.lg, fontWeight: '700', color: COLORS.text },
  notifEmpty:        { alignItems: 'center', paddingVertical: 40 },
  notifEmptyText:    { fontSize: FONTS.sizes.md, fontWeight: '600', color: COLORS.textMuted, marginTop: 12 },
  notifEmptySubtext: { fontSize: FONTS.sizes.sm, color: COLORS.textMuted, textAlign: 'center', marginTop: 6, lineHeight: 20, paddingHorizontal: SPACING.md },
  notifItem:         { flexDirection: 'row', alignItems: 'flex-start', gap: 12, paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: COLORS.border },
  notifItemUnread:   { backgroundColor: COLORS.primary + '05' },
  notifIcon:         { width: 40, height: 40, borderRadius: 20, justifyContent: 'center', alignItems: 'center', flexShrink: 0 },
  notifContent:      { flex: 1 },
  notifTitle:        { fontSize: FONTS.sizes.sm, fontWeight: '700', color: COLORS.text, marginBottom: 2 },
  notifMessage:      { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, lineHeight: 18 },
  notifTime:         { fontSize: 10, color: COLORS.textMuted, marginTop: 4 },
  unreadDot:         { width: 8, height: 8, borderRadius: 4, backgroundColor: COLORS.primary, marginTop: 4 },
});
