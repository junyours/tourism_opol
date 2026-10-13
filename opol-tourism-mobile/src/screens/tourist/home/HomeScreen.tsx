import React, { useEffect, useState, useCallback, useRef, useMemo, memo } from 'react';
import {
  View, Text, ScrollView, TouchableOpacity, StyleSheet,
  RefreshControl, ActivityIndicator, Dimensions,
  FlatList, Modal, StatusBar, Alert, AppState,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useFocusEffect } from 'expo-router';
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
// Only runs while Home is the visible tab AND the app is in the foreground.
const POLL_INTERVAL_MS = 15000;

// ── Storage URL helper ────────────────────────────────────────
// List endpoints can return the RAW storage column value (a relative path
// like "packages/abc.jpg"), not a full URL - this turns it into one.
const STORAGE_BASE = BASE_URL.replace(/\/api\/?$/, '') + '/storage/';
function storageUrl(path?: string | null): string | null {
  if (!path) return null;
  if (path.startsWith('http://') || path.startsWith('https://')) return path;
  return STORAGE_BASE + path;
}

// Shared constants so memoized cards don't get a "new" prop on every render.
const GRAD = ['transparent', 'rgba(0,0,0,0.75)'] as const;
const LOC_35 = [0.35, 1] as const;
const LOC_30 = [0.3, 1] as const;
const HLIST_CONTENT = { gap: 12, paddingRight: 16 };
const keyOf = (item: any) => String(item.id);

const pickList = (res: any): any[] => {
  const d = res?.data?.data ?? res?.data ?? [];
  return Array.isArray(d) ? d : [];
};

// Only touch state when the data actually changed, so a background poll that
// returns the same thing doesn't re-render the whole screen.
const sameJson = (a: any, b: any) => {
  try { return JSON.stringify(a) === JSON.stringify(b); } catch { return false; }
};

// ── Weather Widget ────────────────────────────────────────────
// Cached for 15 min at module level, so returning to Home doesn't hit
// wttr.in again, and a slow/unreachable weather service can't hang forever.
let weatherCache: { at: number; data: any } | null = null;
const WEATHER_TTL_MS = 15 * 60 * 1000;

function getWeatherIcon(code: string): string {
  const c = parseInt(code ?? '0');
  if (c === 113) return '☀️';
  if (c === 116) return '⛅';
  if (c === 119 || c === 122) return '☁️';
  if ([143, 248, 260].includes(c)) return '🌫️';
  if ([176, 263, 266, 281, 284, 293, 296, 299, 302, 305, 308].includes(c)) return '🌧️';
  if ([179, 182, 185, 227, 230, 317, 320, 323, 326, 329, 332, 335, 338, 350, 353, 356, 359, 362, 365, 368, 371, 374, 377].includes(c)) return '🌨️';
  if ([200, 386, 389, 392, 395].includes(c)) return '⛈️';
  return '🌤️';
}

const WeatherWidget = memo(function WeatherWidget() {
  const [weather, setWeather] = useState<any>(weatherCache?.data ?? null);
  const [loading, setLoading] = useState(!weatherCache);

  useEffect(() => {
    if (weatherCache && Date.now() - weatherCache.at < WEATHER_TTL_MS) {
      setWeather(weatherCache.data);
      setLoading(false);
      return;
    }
    let alive = true;
    let ctrl: AbortController | null = null;
    let timer: ReturnType<typeof setTimeout> | null = null;

    // wttr.in can be slow, so allow 20 s per try and retry once before
    // giving up (a failed try still shows the last known weather, if any).
    const attempt = (n: number): Promise<void> => {
      ctrl = new AbortController();
      timer = setTimeout(() => ctrl && ctrl.abort(), 20000);
      return fetch('https://wttr.in/Opol,Misamis+Oriental,Philippines?format=j1', { signal: ctrl.signal })
        .then(r => r.json())
        .then(data => {
          const curr = data.current_condition?.[0];
          const area = data.nearest_area?.[0];
          const next = {
            temp:      curr?.temp_C,
            feels:     curr?.FeelsLikeC,
            desc:      curr?.weatherDesc?.[0]?.value,
            humidity:  curr?.humidity,
            windspeed: curr?.windspeedKmph,
            icon:      getWeatherIcon(curr?.weatherCode),
            location:  area?.areaName?.[0]?.value ?? 'Opol',
          };
          weatherCache = { at: Date.now(), data: next };
          if (alive) setWeather(next);
        })
        .catch(() => {
          if (alive && n < 1) return attempt(n + 1);
          if (alive) setWeather(weatherCache?.data ?? null);
        })
        .finally(() => { if (timer) clearTimeout(timer); });
    };

    attempt(0).finally(() => { if (alive) setLoading(false); });
    return () => { alive = false; if (timer) clearTimeout(timer); ctrl?.abort(); };
  }, []);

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
});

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


// ── Card images: cached on disk + memory, recycled safely in lists ──
const CardImage = memo(function CardImage({ uri }: { uri: string }) {
  return (
    <Image
      source={{ uri }}
      style={StyleSheet.absoluteFillObject}
      contentFit="cover"
      transition={150}
      cachePolicy="memory-disk"
      recyclingKey={uri}
    />
  );
});

// ── Cards (memoized: a notification poll no longer re-renders them) ──
const SpotCard = memo(function SpotCard({ spot, onPress }: { spot: any; onPress: (x: any) => void }) {
  const uri = storageUrl(spot.image_url);
  return (
    <TouchableOpacity style={s.spotCard} onPress={() => onPress(spot)} activeOpacity={0.9}>
      {uri
        ? <CardImage uri={uri} />
        : <View style={s.imgPlaceholder}><Text style={{ fontSize: 40 }}>🏖️</Text></View>
      }
      <LinearGradient colors={GRAD} locations={LOC_35} style={StyleSheet.absoluteFillObject} />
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
});

const ProductCard = memo(function ProductCard({ product, onPress }: { product: any; onPress: (x: any) => void }) {
  const uri = storageUrl(product.image_url);
  return (
    <TouchableOpacity style={s.serviceCard} onPress={() => onPress(product)} activeOpacity={0.9}>
      {uri
        ? <CardImage uri={uri} />
        : <View style={s.imgPlaceholder}><Text style={{ fontSize: 28 }}>📦</Text></View>
      }
      <LinearGradient colors={GRAD} locations={LOC_30} style={StyleSheet.absoluteFillObject} />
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
});

const ServiceCard = memo(function ServiceCard({ service, onPress }: { service: any; onPress: (x: any) => void }) {
  const uri = storageUrl(service.image_url);
  return (
    <TouchableOpacity style={s.serviceCard} onPress={() => onPress(service)} activeOpacity={0.9}>
      {uri
        ? <CardImage uri={uri} />
        : <View style={s.imgPlaceholder}><Text style={{ fontSize: 28 }}>🛠️</Text></View>
      }
      <LinearGradient colors={GRAD} locations={LOC_30} style={StyleSheet.absoluteFillObject} />
      {Number(service.average_rating) > 0 && (
        <View style={s.ratingBadge}>
          <Ionicons name="star" size={10} color="#fbbf24" />
          <Text style={s.ratingText}>{Number(service.average_rating).toFixed(1)}</Text>
        </View>
      )}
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
});

const PackageCard = memo(function PackageCard({ pkg, onPress }: { pkg: any; onPress: (x: any) => void }) {
  const uri = storageUrl(pkg.image_url);
  const spotCount = pkg.spots?.length ?? pkg.spot_ids?.length ?? 0;
  return (
    <TouchableOpacity style={s.spotCard} onPress={() => onPress(pkg)} activeOpacity={0.9}>
      {uri
        ? <CardImage uri={uri} />
        : <View style={s.imgPlaceholder}><Text style={{ fontSize: 40 }}>🗺️</Text></View>
      }
      <LinearGradient colors={GRAD} locations={LOC_35} style={StyleSheet.absoluteFillObject} />
      {spotCount > 0 && (
        <View style={s.ratingBadge}>
          <Ionicons name="location-outline" size={10} color="#fbbf24" />
          <Text style={s.ratingText}>{spotCount} spots</Text>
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
});

const EventCard = memo(function EventCard({ ev, onPress }: { ev: any; onPress: (x: any) => void }) {
  return (
    <TouchableOpacity style={s.spotCard} onPress={() => onPress(ev)} activeOpacity={0.9}>
      {ev.poster_url
        ? <CardImage uri={ev.poster_url} />
        : <View style={s.imgPlaceholder}><Text style={{ fontSize: 40 }}>🎉</Text></View>
      }
      <LinearGradient colors={GRAD} locations={LOC_35} style={StyleSheet.absoluteFillObject} />
      <View style={s.ratingBadge}>
        <Text style={s.ratingText}>{ev.type_label ?? (ev.type === 'activity' ? 'Activity' : 'Event')}</Text>
      </View>
      <View style={s.feeBadge}>
        <Text style={s.feeText}>
          {new Date(ev.start_date).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' })}
        </Text>
      </View>
      <View style={s.spotBottom}>
        <Text style={s.spotName} numberOfLines={1}>{ev.name}</Text>
        <Text style={s.spotLoc} numberOfLines={1}>📍 {ev.location ?? 'Opol'}</Text>
      </View>
    </TouchableOpacity>
  );
});

function HList({ data, renderItem }: { data: any[]; renderItem: (info: { item: any }) => React.ReactElement }) {
  return (
    <FlatList
      data={data}
      keyExtractor={keyOf}
      horizontal
      showsHorizontalScrollIndicator={false}
      nestedScrollEnabled
      contentContainerStyle={HLIST_CONTENT}
      renderItem={renderItem}
      initialNumToRender={3}
      maxToRenderPerBatch={3}
      windowSize={5}
    />
  );
}

function SectionHead({ title, onSeeAll }: { title: string; onSeeAll: () => void }) {
  return (
    <View style={s.rowBetween}>
      <Text style={s.sectionHeader}>{title}</Text>
      <TouchableOpacity onPress={onSeeAll}>
        <Text style={s.seeAll}>See All</Text>
      </TouchableOpacity>
    </View>
  );
}

// ── Placeholder shown while the first load is in flight ────────
function HomeSkeleton() {
  return (
    <>
      <View style={s.section}>
        <View style={s.skelBar} />
        <View style={{ flexDirection: 'row' }}><View style={s.skelCard} /></View>
      </View>
      <View style={s.section}>
        <View style={s.skelBar} />
        <View style={{ flexDirection: 'row', gap: 12 }}>
          <View style={s.skelCardSm} /><View style={s.skelCardSm} />
        </View>
      </View>
    </>
  );
}

// ── All the horizontal sections. Memoized on its data only, so opening
// the notification list or a background poll never re-renders these. ──
const HomeSections = memo(function HomeSections({
  suggested, products, services, packages, events,
}: { suggested: any[]; products: any[]; services: any[]; packages: any[]; events: any[] }) {
  const router = useRouter();

  const openSpot = useCallback((spot: any) =>
    router.navigate({ pathname: '/(tourist)/spots/[id]', params: { id: String(spot.id) } } as any), [router]);
  const openProduct = useCallback((p: any) => router.push(`/(tourist)/products/${p.id}` as any), [router]);
  const openService = useCallback((sv: any) => router.push(`/(tourist)/services/${sv.id}` as any), [router]);
  const openPackage = useCallback((pk: any) => router.push(`/(tourist)/packages/${pk.id}` as any), [router]);
  const openEvent = useCallback((ev: any) =>
    router.push({ pathname: '/(tourist)/events/[id]', params: { id: String(ev.id) } } as any), [router]);

  const renderSpot    = useCallback(({ item }: { item: any }) => <SpotCard spot={item} onPress={openSpot} />, [openSpot]);
  const renderProduct = useCallback(({ item }: { item: any }) => <ProductCard product={item} onPress={openProduct} />, [openProduct]);
  const renderService = useCallback(({ item }: { item: any }) => <ServiceCard service={item} onPress={openService} />, [openService]);
  const renderPackage = useCallback(({ item }: { item: any }) => <PackageCard pkg={item} onPress={openPackage} />, [openPackage]);
  const renderEvent   = useCallback(({ item }: { item: any }) => <EventCard ev={item} onPress={openEvent} />, [openEvent]);

  const eventList = useMemo(() => events.slice(0, 7), [events]);

  return (
    <>
      {suggested.length > 0 && (
        <View style={s.section}>
          <SectionHead title="⭐ Suggested for You" onSeeAll={() => router.push('/(tourist)/spots' as any)} />
          <HList data={suggested} renderItem={renderSpot} />
        </View>
      )}

      {products.length > 0 && (
        <View style={s.section}>
          <SectionHead title="🛍️ Local Products" onSeeAll={() => router.push('/(tourist)/browse?tab=products' as any)} />
          <HList data={products} renderItem={renderProduct} />
        </View>
      )}

      {services.length > 0 && (
        <View style={s.section}>
          <SectionHead title="🔧 Local Services" onSeeAll={() => router.push('/(tourist)/browse?tab=services' as any)} />
          <HList data={services} renderItem={renderService} />
        </View>
      )}

      {packages.length > 0 && (
        <View style={s.section}>
          <SectionHead title="🗺️ Tour Packages" onSeeAll={() => router.push('/(tourist)/bookings/PackageBookingScreen' as any)} />
          <HList data={packages} renderItem={renderPackage} />
        </View>
      )}

      {/* Events & Activities - always rendered, with a placeholder when empty.
          Finished events drop off by themselves: the server filters on
          end_date >= now() for scope=upcoming. */}
      <View style={s.section}>
        <SectionHead title="🎉 Events & Activities" onSeeAll={() => router.push('/(tourist)/events' as any)} />
        {eventList.length > 0 ? (
          <HList data={eventList} renderItem={renderEvent} />
        ) : (
          <View style={s.eventsEmptyCard}>
            <Text style={{ fontSize: 30 }}>📅</Text>
            <Text style={s.eventsEmptyTitle}>No events right now</Text>
            <Text style={s.eventsEmptySub}>Check back soon — you'll be notified when a new event or activity is added.</Text>
          </View>
        )}
      </View>
    </>
  );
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
  const [expandedId, setExpandedId] = useState<string | null>(null);

  // Red-dot count comes from a tiny server endpoint, not from downloading the list.
  const [unread, setUnread]               = useState(0);
  const [notifPage, setNotifPage]         = useState(1);
  const [notifLastPage, setNotifLastPage] = useState(1);
  const [notifLoading, setNotifLoading]   = useState(false);
  const [notifMore, setNotifMore]         = useState(false);
  const hasUnread = unread > 0;

  const applyStats = useCallback((data: any) => {
    setStats((prev: any) => (sameJson(prev, data) ? prev : data));
  }, []);

  // Everything now loads in parallel (stats used to wait for the five lists
  // to finish first). A failed request just leaves that section as it was.
  // fresh=true (pull-to-refresh) skips the short API cache.
  const load = useCallback(async (fresh: boolean = false) => {
    const opt = fresh ? { fresh: true } : undefined;
    await Promise.allSettled([
      spotsApi.list({ per_page: 8 }, opt).then(res => setSuggested(pickList(res))),
      productsApi.list({ per_page: 6 }, opt).then(res => setProducts(pickList(res))),
      servicesApi.list({ per_page: 5 }, opt).then(res => setServices(pickList(res))),
      packagesApi.list({ per_page: 6 }, opt).then(res => setPackages(pickList(res))),
      eventsApi.list({ scope: 'upcoming', per_page: 7 }, opt).then(res => setEvents(pickList(res))),
      visitsApi.stats().then(res => applyStats(res.data)),
    ]);
    setLoading(false);
    setRefreshing(false);
  }, [applyStats]);

  // Background check: a few bytes instead of the whole list.
  const refreshUnread = useCallback(async () => {
    try {
      const res = await notificationsApi.unreadCount();
      const c = Number(res.data?.count ?? 0);
      setUnread(prev => (prev === c ? prev : c));
    } catch (e: any) {
      // Server not updated yet (no /unread-count route): fall back to the list.
      if (e?.response?.status === 404) {
        try {
          const r = await notificationsApi.list(1);
          const l = r.data?.data ?? [];
          setUnread(l.filter((n: any) => !(n.read_at || n.is_read)).length);
        } catch {}
      }
    }
  }, []);

  // Full list, one page at a time - only fetched when the window is opened
  // (page 1) and as you scroll down (page 2+).
  const loadNotifs = useCallback(async (page: number = 1) => {
    try {
      const res = await notificationsApi.list(page);
      const list: any[] = res.data?.data ?? res.data ?? [];
      const meta = res.data?.meta;
      setNotifs(prev =>
        page === 1 ? list : [...prev, ...list.filter(n => !prev.some(p => p.id === n.id))]
      );
      setNotifPage(meta?.current_page ?? page);
      setNotifLastPage(meta?.last_page ?? page);
      if (page === 1 && meta?.unread_count != null) setUnread(Number(meta.unread_count));
    } catch {}
  }, []);

  const loadMoreNotifs = useCallback(async () => {
    if (notifMore || notifLoading || notifPage >= notifLastPage) return;
    setNotifMore(true);
    await loadNotifs(notifPage + 1);
    setNotifMore(false);
  }, [notifMore, notifLoading, notifPage, notifLastPage, loadNotifs]);

  useEffect(() => {
    load();
    refreshUnread();
  }, []);

  // ── Background refresh ─────────────────────────────────────
  // Only while Home is the focused tab and the app is in the foreground
  // (tabs stay mounted, so this used to keep polling from other tabs and
  // from the background). Refreshes straight away when coming back.
  const firstFocus = useRef(true);
  useFocusEffect(
    useCallback(() => {
      let timer: ReturnType<typeof setInterval> | null = null;
      const tick = () => {
        visitsApi.stats().then(res => applyStats(res.data)).catch(() => {});
        refreshUnread();
      };
      const start = () => { if (!timer) timer = setInterval(tick, POLL_INTERVAL_MS); };
      const stop  = () => { if (timer) { clearInterval(timer); timer = null; } };

      if (firstFocus.current) firstFocus.current = false; else tick();
      start();

      const sub = AppState.addEventListener('change', (st) => {
        if (st === 'active') { tick(); start(); } else { stop(); }
      });
      return () => { stop(); sub.remove(); };
    }, [applyStats, refreshUnread])
  );

  const onRefresh = useCallback(() => {
    setRefreshing(true);
    load(true);
    refreshUnread();
  }, [load, refreshUnread]);

  // Opens instantly, then fills in the latest page.
  const openNotifs = async () => {
    setNotifModal(true);
    setNotifLoading(true);
    await loadNotifs(1);
    setNotifLoading(false);
  };

  const handleDeleteOne = async (id: string) => {
    Alert.alert('Delete', 'Delete this notification?', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Delete', style: 'destructive',
        onPress: async () => {
          try {
            const was = notifs.find(n => n.id === id);
            await notificationsApi.delete(id);
            if (was && !(was.read_at || was.is_read)) setUnread(u => Math.max(0, u - 1));
            setNotifs(prev => prev.filter(n => n.id !== id));
            setExpandedId(cur => (cur === id ? null : cur));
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
            setUnread(0);
            setNotifs([]);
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
      setUnread(u => Math.max(0, u - 1));
      setNotifs(prev => prev.map(n => n.id === id ? { ...n, is_read: 1, read_at: new Date().toISOString() } : n));
    } catch {}
  };

  const handleReview = (item: any) => {
    if (item.type === 'checkin' && item.related_id) {
      setNotifModal(false);
      // navigate() (not push()) because 'spots' is a hidden shared tab with
      // its own persistent stack - push() would keep stacking entries on it.
      if (item.visit_id) {
        router.navigate({
          pathname: '/(tourist)/spots/[id]',
          params: { id: String(item.related_id), autoReview: 'true', visitId: String(item.visit_id) },
        } as any);
      } else {
        // Older notifications created before visit_id existed: open the spot
        // without forcing the review prompt.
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

  const handleViewEvent = (item: any) => {
    if (item.type === 'event_reminder' && item.related_id) {
      setNotifModal(false);
      router.push({ pathname: '/(tourist)/events/[id]', params: { id: String(item.related_id) } } as any);
    }
  };

  const handleExpand = (item: any) => {
    if (!(item.read_at || item.is_read)) handleMarkAsRead(item.id);
    setExpandedId(expandedId === item.id ? null : item.id);
  };

  const firstName = user?.full_name?.split(' ')[0] ?? 'Explorer';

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
            onRefresh={onRefresh}
            tintColor={T.coral}
          />
        }
      >
        {/* ── Header (shows immediately; only the cards below wait) ── */}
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

          {loading ? (
            <HomeSkeleton />
          ) : (
            <HomeSections
              suggested={suggested}
              products={products}
              services={services}
              packages={packages}
              events={events}
            />
          )}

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
      <Modal visible={notifModal} transparent animationType="slide" onRequestClose={() => setNotifModal(false)}>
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

            {notifs.length === 0 && notifLoading ? (
              <View style={s.notifEmpty}><ActivityIndicator size="small" color={T.coral} /></View>
            ) : notifs.length === 0 ? (
              <View style={s.notifEmpty}>
                <Ionicons name="notifications-off-outline" size={48} color={T.ink3} />
                <Text style={s.notifEmptyText}>No notifications yet</Text>
                <Text style={s.notifEmptySub}>You'll be notified about check-ins, reviews, and updates.</Text>
              </View>
            ) : (
              <FlatList
                data={notifs}
                keyExtractor={item => String(item.id)}
                contentContainerStyle={{ paddingBottom: 20 }}
                initialNumToRender={8}
                windowSize={7}
                onEndReached={loadMoreNotifs}
                onEndReachedThreshold={0.4}
                ListFooterComponent={notifMore ? <ActivityIndicator size="small" color={T.coral} style={{ marginVertical: 12 }} /> : null}
                renderItem={({ item }) => {
                  const isUnread   = !(item.read_at || item.is_read);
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
                              : item.type === 'event_reminder' ? 'calendar'
                              : 'notifications-outline'
                            }
                            size={18}
                            color={T.coral}
                          />
                        </View>
                        <View style={s.notifContent}>
                          <Text style={s.notifTitle}>{item.title ?? 'Notification'}</Text>
                          <Text style={s.notifMessage} numberOfLines={isExpanded ? undefined : 2}>{item.body ?? item.message ?? ''}</Text>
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
                          {item.type === 'event_reminder' && (
                            <TouchableOpacity style={s.reviewActionBtn} onPress={() => handleViewEvent(item)}>
                              <Ionicons name="calendar-outline" size={18} color={T.coral} />
                              <Text style={s.reviewActionText}>View event</Text>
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
  skelBar:          { height: 16, width: 150, borderRadius: 8, backgroundColor: T.border, marginBottom: 12 },
  skelCard:         { width: CARD_W, height: CARD_H, borderRadius: 16, backgroundColor: T.sand },
  skelCardSm:       { width: ITEM_W, height: 160, borderRadius: 16, backgroundColor: T.sand },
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
  eventsEmptyCard:  { backgroundColor: T.sand, borderRadius: 16, padding: 24, alignItems: 'center', gap: 4 },
  eventsEmptyTitle: { fontSize: 14, fontWeight: '700', color: T.ink, marginTop: 4 },
  eventsEmptySub:   { fontSize: 12, color: T.ink3, textAlign: 'center', lineHeight: 18, paddingHorizontal: 12, marginTop: 2 },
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