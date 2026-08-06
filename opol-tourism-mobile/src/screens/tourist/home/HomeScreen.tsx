import React, { useEffect, useState, useCallback, useRef } from 'react';
import {
  View, Text, ScrollView, TouchableOpacity, StyleSheet,
  RefreshControl, ActivityIndicator, Dimensions,
  FlatList, Modal, StatusBar, Alert,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter } from 'expo-router';
import { useAuthStore } from '../../../stores/authStore';
import { spotsApi, visitsApi, notificationsApi, productsApi, servicesApi, eventsApi, packagesApi } from '../../../services/api';
import { BASE_URL } from '../../../services/api';

const { width: W } = Dimensions.get('window');

const T = {
  coral:     '#e85d4f',
  coralDark: '#c73e2f',
  teal:      '#c73e2f',
  tealLight: '#e85d4f',
  ink:       '#2d1f1c',
  ink2:      '#5c4038',
  ink3:      '#9b7b6e',
  warmWhite: '#fefcf8',
  sand:      '#fff0ee',
  border:    '#fce4e1',
  success:   '#0e9f6e',
  white:     '#ffffff',
  bg:        '#fff8f7',
};

const CARD_W = W - 48;
const CARD_H = 200;
const ITEM_W = W * 0.62;

// How often to silently refresh stats/notifications in the background.
// No WebSocket involved — this is a plain polling interval.
const POLL_INTERVAL_MS = 15000;

// ── Storage URL helper ────────────────────────────────────────
// Several list endpoints (packages, and possibly spots/products/services
// depending on how their controllers format image_url) return the RAW
// storage column value — a relative path like "packages/abc.jpg" — not a
// full URL. Passing that straight into <Image source={{ uri }} /> silently
// fails since it isn't a resolvable network URI. This mirrors the exact
// helper already used in PackageBookingScreen.tsx for the same reason.
const STORAGE_BASE = BASE_URL.replace(/\/api\/?$/, '') + '/storage/';
function storageUrl(path?: string | null): string | null {
  if (!path) return null;
  if (path.startsWith('http://') || path.startsWith('https://')) return path;
  return STORAGE_BASE + path;
}

// ── Weather Widget ────────────────────────────────────────────
function WeatherWidget() {
  const [weather, setWeather] = useState<any>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    fetch('https://wttr.in/Opol,Misamis+Oriental,Philippines?format=j1')
      .then(r => r.json())
      .then(data => {
        const curr = data.current_condition?.[0];
        const area = data.nearest_area?.[0];
        setWeather({
          temp:      curr?.temp_C,
          feels:     curr?.FeelsLikeC,
          desc:      curr?.weatherDesc?.[0]?.value,
          humidity:  curr?.humidity,
          windspeed: curr?.windspeedKmph,
          icon:      getWeatherIcon(curr?.weatherCode),
          location:  area?.areaName?.[0]?.value ?? 'Opol',
        });
      })
      .catch(() => setWeather(null))
      .finally(() => setLoading(false));
  }, []);

  const getWeatherIcon = (code: string): string => {
    const c = parseInt(code ?? '0');
    if (c === 113) return '☀️';
    if (c === 116) return '⛅';
    if (c === 119 || c === 122) return '☁️';
    if ([143, 248, 260].includes(c)) return '🌫️';
    if ([176, 263, 266, 281, 284, 293, 296, 299, 302, 305, 308].includes(c)) return '🌧️';
    if ([179, 182, 185, 227, 230, 317, 320, 323, 326, 329, 332, 335, 338, 350, 353, 356, 359, 362, 365, 368, 371, 374, 377].includes(c)) return '🌨️';
    if ([200, 386, 389, 392, 395].includes(c)) return '⛈️';
    return '🌤️';
  };

  if (loading) return (
    <View style={w.wrap}>
      <ActivityIndicator size="small" color={T.coral} />
    </View>
  );

  if (!weather) return null;

  return (
    <View style={w.wrap}>
      <View style={w.left}>
        <Text style={w.icon}>{weather.icon}</Text>
        <View>
          <Text style={w.temp}>{weather.temp}°C</Text>
          <Text style={w.desc} numberOfLines={1}>{weather.desc}</Text>
        </View>
      </View>
      <View style={w.right}>
        <View style={w.statRow}>
          <Ionicons name="water-outline" size={11} color={T.ink3} />
          <Text style={w.statText}>{weather.humidity}%</Text>
        </View>
        <View style={w.statRow}>
          <Ionicons name="flag-outline" size={11} color={T.ink3} />
          <Text style={w.statText}>{weather.windspeed} km/h</Text>
        </View>
        <View style={w.statRow}>
          <Ionicons name="thermometer-outline" size={11} color={T.ink3} />
          <Text style={w.statText}>Feels {weather.feels}°C</Text>
        </View>
        <Text style={w.location}>📍 {weather.location}</Text>
      </View>
    </View>
  );
}

const w = StyleSheet.create({
  wrap:     { backgroundColor: T.white, borderRadius: 16, padding: 8, marginBottom: 10, flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 8, elevation: 3, borderWidth: 1, borderColor: T.border },
  left:     { flexDirection: 'row', alignItems: 'center', gap: 10 },
  icon:     { fontSize: 36 },
  temp:     { fontSize: 22, fontWeight: '800', color: T.ink },
  desc:     { fontSize: 11, color: T.ink3, maxWidth: 100 },
  right:    { alignItems: 'flex-end', gap: 3 },
  statRow:  { flexDirection: 'row', alignItems: 'center', gap: 4 },
  statText: { fontSize: 11, color: T.ink3 },
  location: { fontSize: 10, color: T.coral, fontWeight: '600', marginTop: 2 },
});

// ── Events Banner ─────────────────────────────────────────────
function EventsBanner({ events }: { events: any[] }) {
  const upcoming = events[0];

  return (
    <View style={ev.wrap}>
      <View style={ev.headerRow}>
        <View style={ev.headerLeft}>
          <Text style={ev.emoji}>🎉</Text>
          <View>
            <Text style={ev.sectionTitle}>Calendar of Activity</Text>
            <Text style={ev.sectionSub}>Upcoming celebrations in Opol</Text>
          </View>
        </View>
        <TouchableOpacity style={ev.comingSoonBadge} activeOpacity={0.8}>
          <Ionicons name="time-outline" size={11} color={T.coral} />
          <Text style={ev.comingSoonText}>Coming Soon</Text>
        </TouchableOpacity>
      </View>

      {upcoming ? (
        <TouchableOpacity style={ev.featuredCard} activeOpacity={0.88}>
          {upcoming.poster_url ? (
            <Image source={{ uri: upcoming.poster_url }} style={StyleSheet.absoluteFillObject} contentFit="cover" />
          ) : (
            <LinearGradient colors={['#7a1a1a', '#c73e2f']} style={StyleSheet.absoluteFillObject} />
          )}
          <LinearGradient colors={['transparent', 'rgba(0,0,0,0.82)']} locations={[0.3, 1]} style={StyleSheet.absoluteFillObject} />
          <View style={ev.featuredContent}>
            <View style={ev.dateBadge}>
              <Text style={ev.dateText}>
                {new Date(upcoming.start_date).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' })}
              </Text>
            </View>
            <Text style={ev.featuredTitle} numberOfLines={2}>{upcoming.name}</Text>
            {upcoming.location && (
              <View style={ev.locationRow}>
                <Ionicons name="location-outline" size={12} color="rgba(255,255,255,0.75)" />
                <Text style={ev.locationText} numberOfLines={1}>{upcoming.location}</Text>
              </View>
            )}
          </View>
        </TouchableOpacity>
      ) : (
        <View style={ev.placeholderCard}>
          <LinearGradient colors={['#7a1a1a', '#c73e2f']} style={StyleSheet.absoluteFillObject} />
          <View style={ev.deco1} />
          <View style={ev.deco2} />
          <View style={ev.deco3} />
          <View style={ev.placeholderContent}>
            <Text style={ev.placeholderEmoji}>🎊</Text>
            <Text style={ev.placeholderTitle}>Fiesta Season Coming!</Text>
            <Text style={ev.placeholderSub}>
              Stay tuned for upcoming festivals,{'\n'}cultural events & celebrations in Opol.
            </Text>
            <View style={ev.notifyRow}>
              <Ionicons name="notifications-outline" size={13} color="rgba(255,255,255,0.7)" />
              <Text style={ev.notifyText}>You'll be notified when events are added</Text>
            </View>
          </View>
        </View>
      )}

      {events.length > 1 && (
        <View style={ev.miniList}>
          {events.slice(1, 3).map((ev2, i) => (
            <View key={ev2.id} style={[ev.miniItem, i < events.slice(1, 3).length - 1 && ev.miniItemBorder]}>
              <View style={ev.miniDateBox}>
                <Text style={ev.miniMonth}>
                  {new Date(ev2.start_date).toLocaleDateString('en-PH', { month: 'short' })}
                </Text>
                <Text style={ev.miniDay}>{new Date(ev2.start_date).getDate()}</Text>
              </View>
              <View style={{ flex: 1 }}>
                <Text style={ev.miniName} numberOfLines={1}>{ev2.name}</Text>
                <Text style={ev.miniLoc} numberOfLines={1}>📍 {ev2.location ?? 'Opol'}</Text>
              </View>
              <View style={ev.miniStatusBadge}>
                <Text style={ev.miniStatusText}>{ev2.status ?? 'Upcoming'}</Text>
              </View>
            </View>
          ))}
        </View>
      )}
    </View>
  );
}

const ev = StyleSheet.create({
  wrap:              { backgroundColor: T.white, borderRadius: 20, padding: 16, marginTop: 20, marginBottom: 4, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 8, elevation: 3, borderWidth: 1, borderColor: T.border },
  headerRow:         { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 14 },
  headerLeft:        { flexDirection: 'row', alignItems: 'center', gap: 10 },
  emoji:             { fontSize: 24 },
  sectionTitle:      { fontSize: 15, fontWeight: '800', color: T.ink },
  sectionSub:        { fontSize: 11, color: T.ink3, marginTop: 1 },
  comingSoonBadge:   { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: T.coral + '12', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 5, borderWidth: 1, borderColor: T.coral + '30' },
  comingSoonText:    { fontSize: 11, fontWeight: '700', color: T.coral },
  featuredCard:      { height: 180, borderRadius: 16, overflow: 'hidden', backgroundColor: T.sand },
  featuredContent:   { position: 'absolute', bottom: 0, left: 0, right: 0, padding: 14 },
  dateBadge:         { alignSelf: 'flex-start', backgroundColor: T.coral, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 3, marginBottom: 8 },
  dateText:          { color: T.white, fontSize: 11, fontWeight: '700' },
  featuredTitle:     { color: T.white, fontSize: 17, fontWeight: '800', marginBottom: 6, lineHeight: 22 },
  locationRow:       { flexDirection: 'row', alignItems: 'center', gap: 4 },
  locationText:      { color: 'rgba(255,255,255,0.75)', fontSize: 11 },
  placeholderCard:   { height: 180, borderRadius: 16, overflow: 'hidden', justifyContent: 'center', alignItems: 'center' },
  deco1:             { position: 'absolute', width: 180, height: 180, borderRadius: 90, backgroundColor: 'rgba(255,255,255,0.04)', top: -60, right: -40 },
  deco2:             { position: 'absolute', width: 120, height: 120, borderRadius: 60, backgroundColor: 'rgba(255,255,255,0.04)', bottom: -30, left: -20 },
  deco3:             { position: 'absolute', width: 60, height: 60, borderRadius: 30, backgroundColor: 'rgba(232,93,79,0.15)', top: 20, left: 20 },
  placeholderContent:{ alignItems: 'center', paddingHorizontal: 24 },
  placeholderEmoji:  { fontSize: 40, marginBottom: 10 },
  placeholderTitle:  { color: T.white, fontSize: 17, fontWeight: '800', marginBottom: 6, textAlign: 'center' },
  placeholderSub:    { color: 'rgba(255,255,255,0.65)', fontSize: 12, textAlign: 'center', lineHeight: 18, marginBottom: 12 },
  notifyRow:         { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: 'rgba(255,255,255,0.1)', borderRadius: 999, paddingHorizontal: 12, paddingVertical: 6 },
  notifyText:        { color: 'rgba(255,255,255,0.7)', fontSize: 11 },
  miniList:          { marginTop: 12, borderTopWidth: 1, borderTopColor: T.border },
  miniItem:          { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 10 },
  miniItemBorder:    { borderBottomWidth: 1, borderBottomColor: T.border },
  miniDateBox:       { width: 40, height: 44, backgroundColor: T.sand, borderRadius: 10, alignItems: 'center', justifyContent: 'center' },
  miniMonth:         { fontSize: 9, fontWeight: '700', color: T.coral, textTransform: 'uppercase' },
  miniDay:           { fontSize: 18, fontWeight: '800', color: T.ink, lineHeight: 20 },
  miniName:          { fontSize: 13, fontWeight: '700', color: T.ink, marginBottom: 2 },
  miniLoc:           { fontSize: 11, color: T.ink3 },
  miniStatusBadge:   { backgroundColor: T.coral + '15', borderRadius: 999, paddingHorizontal: 8, paddingVertical: 3 },
  miniStatusText:    { fontSize: 10, fontWeight: '700', color: T.coral, textTransform: 'capitalize' },
});

// ── Main Home Screen ──────────────────────────────────────────
export default function HomeScreen() {
  const insets = useSafeAreaInsets();
  const { user } = useAuthStore();
  const router = useRouter();

  const [stats, setStats]           = useState<any>(null);
  const [suggested, setSuggested]   = useState<any[]>([]);
  const [products, setProducts]     = useState<any[]>([]);
  const [services, setServices]     = useState<any[]>([]);
  const [packages, setPackages]     = useState<any[]>([]);
  const [events, setEvents]         = useState<any[]>([]);
  const [loading, setLoading]       = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [notifModal, setNotifModal] = useState(false);
  const [notifs, setNotifs]         = useState<any[]>([]);
  const [hasUnread, setHasUnread]   = useState(false);
  const [expandedId, setExpandedId] = useState<string | null>(null);

  const load = useCallback(async () => {
    await Promise.allSettled([
      spotsApi.list({ per_page: 8 }).then(res => {
        const data = res.data?.data ?? res.data ?? [];
        setSuggested(Array.isArray(data) ? data : []);
      }).catch(() => {}),
      productsApi.list({ per_page: 6 }).then(res => {
        const data = res.data?.data ?? res.data ?? [];
        setProducts(Array.isArray(data) ? data : []);
      }).catch(() => {}),
      servicesApi.list({ per_page: 5 }).then(res => {
        const data = res.data?.data ?? res.data ?? [];
        setServices(Array.isArray(data) ? data : []);
      }).catch(() => {}),
      packagesApi.list({ per_page: 6 }).then(res => {
        const data = res.data?.data ?? res.data ?? [];
        setPackages(Array.isArray(data) ? data : []);
      }).catch(() => {}),
      eventsApi.list().then(res => {
        const data = res.data?.data ?? res.data ?? [];
        setEvents(Array.isArray(data) ? data : []);
      }).catch(() => {}),
    ]);
    try {
      const statsRes = await visitsApi.stats();
      setStats(statsRes.data);
    } catch {}
    setLoading(false);
    setRefreshing(false);
  }, []);

  const loadNotifs = useCallback(async () => {
    try {
      const res = await notificationsApi.list();
      const list = res.data.data ?? res.data ?? [];
      setNotifs(list);
      setHasUnread(list.some((n: any) => !n.read_at));
    } catch {}
  }, []);

  useEffect(() => {
    load();
    loadNotifs();
  }, []);

  // ── Background refresh ─────────────────────────────────────
  useEffect(() => {
    const interval = setInterval(() => {
      visitsApi.stats().then(res => setStats(res.data)).catch(() => {});
      loadNotifs();
    }, POLL_INTERVAL_MS);
    return () => clearInterval(interval);
  }, [loadNotifs]);

  const openNotifs = async () => {
    await loadNotifs();
    setNotifModal(true);
  };

  const handleDeleteOne = async (id: string) => {
    Alert.alert('Delete', 'Delete this notification?', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Delete', style: 'destructive',
        onPress: async () => {
          try {
            await notificationsApi.delete(id);
            const updated = notifs.filter(n => n.id !== id);
            setNotifs(updated);
            setHasUnread(updated.some(n => !n.read_at));
            if (expandedId === id) setExpandedId(null);
          } catch {
            Alert.alert('Error', 'Could not delete notification');
          }
        },
      },
    ]);
  };

  const handleDeleteAll = async () => {
    if (notifs.length === 0) return;
    Alert.alert('Delete All', 'Delete all notifications?', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Delete All', style: 'destructive',
        onPress: async () => {
          try {
            await notificationsApi.deleteAll();
            setNotifs([]);
            setHasUnread(false);
            setExpandedId(null);
          } catch {
            Alert.alert('Error', 'Could not delete all notifications');
          }
        },
      },
    ]);
  };

  const handleMarkAsRead = async (id: string) => {
    try {
      await notificationsApi.markRead(id);
      const updated = notifs.map(n => n.id === id ? { ...n, read_at: new Date().toISOString() } : n);
      setNotifs(updated);
      setHasUnread(updated.some(n => !n.read_at));
    } catch {}
  };

  const handleReview = (item: any) => {
    if (item.type === 'checkin' && item.related_id) {
      setNotifModal(false);
      // Using navigate() (not push()) here specifically because 'spots' is
      // a hidden shared tab (see app/(tourist)/_layout.tsx) with its own
      // persistent stack that survives switching away to other tabs.
      // push() from Home would keep stacking a fresh entry onto that
      // tab's stack on every single visit, so pressing "back" later could
      // walk through spots opened long ago instead of returning to Home —
      // navigate() reuses/settles into the target instead of accumulating.
      if (item.visit_id) {
        router.navigate({
          pathname: '/(tourist)/spots/[id]',
          params: { id: String(item.related_id), autoReview: 'true', visitId: String(item.visit_id) },
        } as any);
      } else {
        // Older notifications created before visit_id existed on this
        // table won't have one — still let them open the spot, just
        // without forcing the review prompt (they can review manually
        // from there if a recent, unreviewed visit exists).
        router.navigate({ pathname: '/(tourist)/spots/[id]', params: { id: String(item.related_id) } } as any);
      }
    }
  };

  const handleRateGuide = (item: any) => {
    if (item.type === 'rating' && item.related_id) {
      setNotifModal(false);
      router.navigate({
        pathname: '/(tourist)/bookings/RateBookingScreen',
        params: { id: String(item.related_id), returnTo: '/(tourist)/(tabs)' },
      } as any);
    }
  };

  const handleExpand = (item: any) => {
    if (!item.read_at) handleMarkAsRead(item.id);
    setExpandedId(expandedId === item.id ? null : item.id);
  };

  const firstName = user?.full_name?.split(' ')[0] ?? 'Explorer';

  if (loading) return (
    <View style={s.center}>
      <ActivityIndicator size="large" color={T.coral} />
    </View>
  );

  return (
    <>
      <StatusBar barStyle="light-content" />
      <ScrollView
        style={s.container}
        showsVerticalScrollIndicator={false}
        nestedScrollEnabled
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => { setRefreshing(true); load(); loadNotifs(); }}
            tintColor={T.coral}
          />
        }
      >
        {/* ── Header ── */}
        <LinearGradient
          colors={['#7a1a1a', '#c73e2f']}
          style={[s.header, { paddingTop: insets.top + 12 }]}
        >
          <View style={s.headerTop}>
            <View style={s.headerBrand}>
              <Image
                source={require('../../../../assets/images/logo_opol.png')}
                style={{ width: 36, height: 36 }}
                contentFit="contain"
              />
              <View>
                <Text style={s.brandLine}>
                  <Text style={{ fontWeight: '800', color: T.white }}>Wonderful </Text>
                  <Text style={{ fontStyle: 'italic', color: 'rgba(255,255,255,0.75)' }}>Opol.</Text>
                </Text>
                <Text style={s.brandSub}>{firstName}'s Journey</Text>
              </View>
            </View>
            <TouchableOpacity style={s.iconBtn} onPress={openNotifs}>
              <Ionicons name="notifications-outline" size={20} color={T.white} />
              {hasUnread && <View style={s.redDot} />}
            </TouchableOpacity>
          </View>

          <View style={s.statRow}>
            {[
              { label: 'Visited',   value: stats?.visited_spots ?? 0, icon: 'location' },
              { label: 'Check-ins', value: stats?.total_visits   ?? 0, icon: 'checkmark-circle' },
              { label: 'Reviews',   value: stats?.total_reviews  ?? 0, icon: 'star' },
            ].map(st => (
              <View key={st.label} style={s.statPill}>
                <Ionicons name={st.icon as any} size={14} color="rgba(255,255,255,0.7)" />
                <Text style={s.statValue}>{st.value}</Text>
                <Text style={s.statLabel}>{st.label}</Text>
              </View>
            ))}
          </View>
        </LinearGradient>

        <View style={s.body}>
          <WeatherWidget />

          {/* ── Suggested Spots ── */}
          {suggested.length > 0 && (
            <View style={s.section}>
              <View style={s.rowBetween}>
                <Text style={s.sectionHeader}>⭐ Suggested for You</Text>
                <TouchableOpacity onPress={() => router.push('/(tourist)/spots' as any)}>
                  <Text style={s.seeAll}>See All</Text>
                </TouchableOpacity>
              </View>
              <FlatList
                data={suggested}
                keyExtractor={item => String(item.id)}
                horizontal
                showsHorizontalScrollIndicator={false}
                scrollEnabled
                nestedScrollEnabled
                contentContainerStyle={{ gap: 12, paddingRight: 16 }}
                renderItem={({ item: spot }) => {
                  const spotImgUri = storageUrl(spot.image_url);
                  return (
                  <TouchableOpacity
                    style={s.spotCard}
                    onPress={() => router.navigate({ pathname: '/(tourist)/spots/[id]', params: { id: String(spot.id) } } as any)}
                    activeOpacity={0.9}
                  >
                    {spotImgUri
                      ? <Image source={{ uri: spotImgUri }} style={StyleSheet.absoluteFillObject} contentFit="cover" />
                      : <View style={s.imgPlaceholder}><Text style={{ fontSize: 40 }}>🏖️</Text></View>
                    }
                    <LinearGradient colors={['transparent', 'rgba(0,0,0,0.75)']} locations={[0.35, 1]} style={StyleSheet.absoluteFillObject} />
                    {Number(spot.average_rating) > 0 && (
                      <View style={s.ratingBadge}>
                        <Ionicons name="star" size={10} color="#fbbf24" />
                        <Text style={s.ratingText}>{Number(spot.average_rating).toFixed(1)}</Text>
                      </View>
                    )}
                    {spot.entrance_fee > 0 && (
                      <View style={s.feeBadge}>
                        <Text style={s.feeText}>₱{spot.entrance_fee}</Text>
                      </View>
                    )}
                    <View style={s.spotBottom}>
                      <Text style={s.spotName} numberOfLines={1}>{spot.name}</Text>
                      <Text style={s.spotLoc} numberOfLines={1}>📍 {spot.barangay}</Text>
                    </View>
                  </TouchableOpacity>
                  );
                }}
              />
            </View>
          )}

          {/* ── Local Products ── */}
          {products.length > 0 && (
            <View style={s.section}>
              <View style={s.rowBetween}>
                <Text style={s.sectionHeader}>🛍️ Local Products</Text>
                <TouchableOpacity onPress={() => router.push('/(tourist)/browse?tab=products' as any)}>
                  <Text style={s.seeAll}>See All</Text>
                </TouchableOpacity>
              </View>
              <FlatList
                data={products}
                keyExtractor={item => String(item.id)}
                horizontal
                showsHorizontalScrollIndicator={false}
                scrollEnabled
                nestedScrollEnabled
                contentContainerStyle={{ gap: 12, paddingRight: 16 }}
                renderItem={({ item: product }) => {
                  const productImgUri = storageUrl(product.image_url);
                  return (
                  <TouchableOpacity
                    style={s.serviceCard}
                    onPress={() => router.push(`/(tourist)/products/${product.id}` as any)}
                    activeOpacity={0.9}
                  >
                    {productImgUri
                      ? <Image source={{ uri: productImgUri }} style={StyleSheet.absoluteFillObject} contentFit="cover" />
                      : <View style={s.imgPlaceholder}><Text style={{ fontSize: 28 }}>📦</Text></View>
                    }
                    <LinearGradient colors={['transparent', 'rgba(0,0,0,0.75)']} locations={[0.3, 1]} style={StyleSheet.absoluteFillObject} />
                    <View style={s.serviceBottom}>
                      <Text style={s.serviceName} numberOfLines={1}>{product.name}</Text>
                      <Text style={s.serviceLoc} numberOfLines={1}>📍 {product.barangay}</Text>
                      {(product.price ?? product.price_min) > 0 && (
                        <Text style={s.servicePrice}>
                          ₱{product.price
                            ? parseFloat(product.price).toLocaleString()
                            : parseFloat(product.price_min).toLocaleString()}
                        </Text>
                      )}
                    </View>
                  </TouchableOpacity>
                  );
                }}
              />
            </View>
          )}

          {/* ── Local Services ── */}
          {services.length > 0 && (
            <View style={s.section}>
              <View style={s.rowBetween}>
                <Text style={s.sectionHeader}>🔧 Local Services</Text>
                <TouchableOpacity onPress={() => router.push('/(tourist)/browse?tab=services' as any)}>
                  <Text style={s.seeAll}>See All</Text>
                </TouchableOpacity>
              </View>
              <FlatList
                data={services}
                keyExtractor={item => String(item.id)}
                horizontal
                showsHorizontalScrollIndicator={false}
                scrollEnabled
                nestedScrollEnabled
                contentContainerStyle={{ gap: 12, paddingRight: 16 }}
                renderItem={({ item: service }) => {
                  const serviceImgUri = storageUrl(service.image_url);
                  return (
                  <TouchableOpacity
                    style={s.serviceCard}
                    onPress={() => router.push(`/(tourist)/services/${service.id}` as any)}
                    activeOpacity={0.9}
                  >
                    {serviceImgUri
                      ? <Image source={{ uri: serviceImgUri }} style={StyleSheet.absoluteFillObject} contentFit="cover" />
                      : <View style={s.imgPlaceholder}><Text style={{ fontSize: 28 }}>🛠️</Text></View>
                    }
                    <LinearGradient colors={['transparent', 'rgba(0,0,0,0.75)']} locations={[0.3, 1]} style={StyleSheet.absoluteFillObject} />
                    <View style={s.serviceBottom}>
                      <Text style={s.serviceName} numberOfLines={1}>{service.name}</Text>
                      <Text style={s.serviceLoc} numberOfLines={1}>📍 {service.barangay}</Text>
                      {(service.price_min > 0 || service.price_max > 0) && (
                        <Text style={s.servicePrice}>
                          ₱{parseFloat(service.price_min).toLocaleString()} – ₱{parseFloat(service.price_max).toLocaleString()}
                        </Text>
                      )}
                    </View>
                  </TouchableOpacity>
                  );
                }}
              />
            </View>
          )}

          {/* ── Tour Packages ── */}
          {packages.length > 0 && (
            <View style={s.section}>
              <View style={s.rowBetween}>
                <Text style={s.sectionHeader}>🗺️ Tour Packages</Text>
                <TouchableOpacity onPress={() => router.push('/(tourist)/bookings/PackageBookingScreen' as any)}>
                  <Text style={s.seeAll}>See All</Text>
                </TouchableOpacity>
              </View>
              <FlatList
                data={packages}
                keyExtractor={item => String(item.id)}
                horizontal
                showsHorizontalScrollIndicator={false}
                scrollEnabled
                nestedScrollEnabled
                contentContainerStyle={{ gap: 12, paddingRight: 16 }}
                renderItem={({ item: pkg }) => {
                  // FIX: pkg.image_url is a raw storage-relative path
                  // (e.g. "packages/abc.jpg"), not a full URL — passing it
                  // straight to <Image> silently fails to load. storageUrl()
                  // prepends the storage host, same fix already applied in
                  // PackageBookingScreen.tsx for this exact field.
                  const pkgImgUri = storageUrl(pkg.image_url);
                  return (
                  <TouchableOpacity
                    style={s.spotCard}
                    onPress={() => router.push(`/(tourist)/packages/${pkg.id}` as any)}
                    activeOpacity={0.9}
                  >
                    {pkgImgUri
                      ? <Image source={{ uri: pkgImgUri }} style={StyleSheet.absoluteFillObject} contentFit="cover" />
                      : <View style={s.imgPlaceholder}><Text style={{ fontSize: 40 }}>🗺️</Text></View>
                    }
                    <LinearGradient colors={['transparent', 'rgba(0,0,0,0.75)']} locations={[0.35, 1]} style={StyleSheet.absoluteFillObject} />
                    {(pkg.spots?.length ?? pkg.spot_ids?.length ?? 0) > 0 && (
                      <View style={s.ratingBadge}>
                        <Ionicons name="location-outline" size={10} color="#fbbf24" />
                        <Text style={s.ratingText}>{pkg.spots?.length ?? pkg.spot_ids?.length} spots</Text>
                      </View>
                    )}
                    {pkg.duration_days > 0 && (
                      <View style={s.feeBadge}>
                        <Text style={s.feeText}>{pkg.duration_days}d</Text>
                      </View>
                    )}
                    <View style={s.spotBottom}>
                      <Text style={s.spotName} numberOfLines={1}>{pkg.name}</Text>
                      <Text style={s.spotLoc} numberOfLines={1}>₱{Number(pkg.price ?? 0).toLocaleString()} / pax</Text>
                    </View>
                  </TouchableOpacity>
                  );
                }}
              />
            </View>
          )}

          <EventsBanner events={events} />

          <View style={s.footer}>
            <Image
              source={require('../../../../assets/images/logo_opol.png')}
              style={{ width: 40, height: 40, opacity: 0.5 }}
              contentFit="contain"
            />
            <Text style={s.footerTitle}>Wonderful Opol</Text>
            <Text style={s.footerSub}>Explore the beauty of Opol, Misamis Oriental</Text>
            <Text style={s.footerCopy}>© {new Date().getFullYear()} Opol Tourism Office</Text>
          </View>
        </View>
      </ScrollView>

      {/* ── Notification Modal ── */}
      <Modal visible={notifModal} transparent animationType="slide">
        <View style={s.modalOverlay}>
          <View style={s.modalCard}>
            <View style={s.modalHeader}>
              <Text style={s.modalTitle}>Notifications</Text>
              <View style={{ flexDirection: 'row', gap: 12 }}>
                {notifs.length > 0 && (
                  <TouchableOpacity onPress={handleDeleteAll}>
                    <Text style={{ color: T.coral, fontWeight: '600' }}>Clear All</Text>
                  </TouchableOpacity>
                )}
                <TouchableOpacity onPress={() => setNotifModal(false)}>
                  <Ionicons name="close" size={22} color={T.ink} />
                </TouchableOpacity>
              </View>
            </View>

            {notifs.length === 0 ? (
              <View style={s.notifEmpty}>
                <Ionicons name="notifications-off-outline" size={48} color={T.ink3} />
                <Text style={s.notifEmptyText}>No notifications yet</Text>
                <Text style={s.notifEmptySub}>You'll be notified about check-ins, reviews, and updates.</Text>
              </View>
            ) : (
              <FlatList
                data={notifs}
                keyExtractor={item => item.id}
                contentContainerStyle={{ paddingBottom: 20 }}
                renderItem={({ item }) => {
                  const isUnread   = !item.read_at;
                  const isExpanded = expandedId === item.id;
                  return (
                    <View>
                      <TouchableOpacity
                        style={[s.notifItem, isUnread && s.notifItemUnread]}
                        onPress={() => handleExpand(item)}
                        activeOpacity={0.7}
                      >
                        <View style={s.notifIcon}>
                          <Ionicons
                            name={
                              item.type === 'checkin' ? 'checkmark-circle'
                              : item.type === 'review' ? 'checkmark-done-circle'
                              : item.type === 'rating' ? 'star'
                              : item.type === 'rating_submitted' ? 'checkmark-done-circle'
                              : item.type === 'rating_received' ? 'star'
                              : 'notifications-outline'
                            }
                            size={18}
                            color={T.coral}
                          />
                        </View>
                        <View style={s.notifContent}>
                          <Text style={s.notifTitle}>{item.title ?? 'Notification'}</Text>
                          <Text style={s.notifMessage} numberOfLines={isExpanded ? undefined : 2}>{item.body ?? ''}</Text>
                          <Text style={s.notifTime}>{item.created_at ? new Date(item.created_at).toLocaleDateString() : ''}</Text>
                        </View>
                        {isUnread && <View style={s.unreadDot} />}
                        <TouchableOpacity onPress={() => handleDeleteOne(item.id)} style={{ padding: 4, marginLeft: 8 }}>
                          <Ionicons name="close-outline" size={20} color={T.ink3} />
                        </TouchableOpacity>
                      </TouchableOpacity>

                      {isExpanded && (
                        <View style={s.expandedActions}>
                          {item.type === 'checkin' && (
                            <TouchableOpacity style={s.reviewActionBtn} onPress={() => handleReview(item)}>
                              <Ionicons name="star-outline" size={18} color={T.coral} />
                              <Text style={s.reviewActionText}>Review this spot</Text>
                            </TouchableOpacity>
                          )}
                          {item.type === 'rating' && (
                            <TouchableOpacity style={s.reviewActionBtn} onPress={() => handleRateGuide(item)}>
                              <Ionicons name="star-outline" size={18} color={T.coral} />
                              <Text style={s.reviewActionText}>Rate your guide</Text>
                            </TouchableOpacity>
                          )}
                        </View>
                      )}
                    </View>
                  );
                }}
              />
            )}
          </View>
        </View>
      </Modal>
    </>
  );
}

const s = StyleSheet.create({
  container:        { flex: 1, backgroundColor: T.bg },
  center:           { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:           { paddingHorizontal: 20, paddingBottom: 20 },
  headerTop:        { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 16 },
  headerBrand:      { flexDirection: 'row', alignItems: 'center', gap: 10 },
  brandLine:        { fontSize: 20, lineHeight: 24 },
  brandSub:         { fontSize: 11, color: 'rgba(255,255,255,0.6)', marginTop: 1 },
  iconBtn:          { width: 38, height: 38, borderRadius: 19, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center', overflow: 'hidden' },
  redDot:           { position: 'absolute', top: 4, right: 4, width: 10, height: 10, borderRadius: 5, backgroundColor: T.white, borderWidth: 1, borderColor: T.coral },
  statRow:          { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.15)', borderRadius: 14, padding: 10 },
  statPill:         { flex: 1, alignItems: 'center', gap: 2 },
  statValue:        { fontSize: 18, fontWeight: '800', color: T.white },
  statLabel:        { fontSize: 10, color: 'rgba(255,255,255,0.65)' },
  body:             { padding: 12 },
  section:          { marginBottom: 20 },
  rowBetween:       { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 },
  sectionHeader:    { fontWeight: '700', fontSize: 16, color: T.ink },
  seeAll:           { color: T.coral, fontSize: 13, fontWeight: '600' },
  spotCard:         { width: CARD_W, height: CARD_H, borderRadius: 16, overflow: 'hidden', backgroundColor: T.sand },
  imgPlaceholder:   { ...StyleSheet.absoluteFillObject, justifyContent: 'center', alignItems: 'center', backgroundColor: T.sand },
  ratingBadge:      { position: 'absolute', top: 10, right: 10, flexDirection: 'row', alignItems: 'center', gap: 3, backgroundColor: 'rgba(0,0,0,0.55)', borderRadius: 999, paddingHorizontal: 7, paddingVertical: 3 },
  ratingText:       { color: '#fbbf24', fontSize: 11, fontWeight: '700' },
  feeBadge:         { position: 'absolute', top: 10, left: 10, backgroundColor: 'rgba(232,93,79,0.9)', borderRadius: 999, paddingHorizontal: 8, paddingVertical: 3 },
  feeText:          { color: T.white, fontSize: 10, fontWeight: '700' },
  spotBottom:       { position: 'absolute', bottom: 0, left: 0, right: 0, padding: 12 },
  spotName:         { color: T.white, fontWeight: '800', fontSize: 15, marginBottom: 2 },
  spotLoc:          { color: 'rgba(255,255,255,0.8)', fontSize: 11 },
  serviceCard:      { width: ITEM_W, height: 160, borderRadius: 16, overflow: 'hidden', backgroundColor: T.sand },
  serviceBottom:    { position: 'absolute', bottom: 0, left: 0, right: 0, padding: 12 },
  serviceName:      { color: T.white, fontWeight: '700', fontSize: 13, marginBottom: 2 },
  serviceLoc:       { color: 'rgba(255,255,255,0.8)', fontSize: 10, marginBottom: 4 },
  servicePrice:     { fontSize: 11, fontWeight: '700', color: 'rgba(255,255,255,0.9)', backgroundColor: 'rgba(0,0,0,0.3)', alignSelf: 'flex-start', paddingHorizontal: 8, paddingVertical: 2, borderRadius: 999 },
  footer:           { alignItems: 'center', paddingVertical: 32, borderTopWidth: 1, borderTopColor: T.border, marginTop: 20 },
  footerTitle:      { fontSize: 15, fontWeight: '800', color: T.ink, marginTop: 8, marginBottom: 4 },
  footerSub:        { fontSize: 12, color: T.ink3, textAlign: 'center', lineHeight: 18, marginBottom: 8 },
  footerCopy:       { fontSize: 10, color: T.ink3, opacity: 0.6 },
  modalOverlay:     { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  modalCard:        { backgroundColor: T.white, borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: 20, paddingBottom: 40, maxHeight: '80%' },
  modalHeader:      { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 16 },
  modalTitle:       { fontSize: 17, fontWeight: '700', color: T.ink },
  notifEmpty:       { alignItems: 'center', paddingVertical: 40 },
  notifEmptyText:   { fontSize: 15, fontWeight: '600', color: T.ink3, marginTop: 12 },
  notifEmptySub:    { fontSize: 13, color: T.ink3, textAlign: 'center', marginTop: 6, lineHeight: 20, paddingHorizontal: 20 },
  notifItem:        { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: T.border },
  notifItemUnread:  { backgroundColor: T.coral + '08' },
  notifIcon:        { width: 38, height: 38, borderRadius: 19, backgroundColor: T.coral + '18', justifyContent: 'center', alignItems: 'center', flexShrink: 0 },
  notifContent:     { flex: 1 },
  notifTitle:       { fontSize: 13, fontWeight: '700', color: T.ink, marginBottom: 2 },
  notifMessage:     { fontSize: 12, color: T.ink3, lineHeight: 18 },
  notifTime:        { fontSize: 10, color: T.ink3, marginTop: 4 },
  unreadDot:        { width: 8, height: 8, borderRadius: 4, backgroundColor: T.coral, marginTop: 4 },
  expandedActions:  { paddingHorizontal: 12, paddingBottom: 12, backgroundColor: T.white, borderBottomWidth: 1, borderBottomColor: T.border },
  reviewActionBtn:  { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 10, borderRadius: 12, backgroundColor: T.coral + '10' },
  reviewActionText: { color: T.coral, fontWeight: '600', fontSize: 13 },
});