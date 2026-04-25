import React, { useEffect, useState, useCallback } from 'react';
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
import { spotsApi, visitsApi, notificationsApi, productsApi, servicesApi } from '../../../services/api';

const { width: W } = Dimensions.get('window');

const T = {
  coral:     '#e85d4f',
  coralDark: '#c73e2f',
  teal:      '#2d6a4f',
  tealLight: '#40916c',
  ink:       '#2d1f1c',
  ink2:      '#5c4038',
  ink3:      '#9b7b6e',
  warmWhite: '#fefcf8',
  sand:      '#f0ebe0',
  border:    '#f0e4dc',
  success:   '#0e9f6e',
  white:     '#ffffff',
};

const CARD_W = W - 48;
const CARD_H = 200;
const ITEM_W = W * 0.62;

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

  if (loading) {
    return (
      <View style={w.wrap}>
        <ActivityIndicator size="small" color={T.coral} />
      </View>
    );
  }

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
  wrap:     { backgroundColor: T.white, borderRadius: 16, padding: 14, marginBottom: 16, flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 8, elevation: 3, borderWidth: 1, borderColor: T.border },
  left:     { flexDirection: 'row', alignItems: 'center', gap: 10 },
  icon:     { fontSize: 36 },
  temp:     { fontSize: 22, fontWeight: '800', color: T.ink },
  desc:     { fontSize: 11, color: T.ink3, maxWidth: 100 },
  right:    { alignItems: 'flex-end', gap: 3 },
  statRow:  { flexDirection: 'row', alignItems: 'center', gap: 4 },
  statText: { fontSize: 11, color: T.ink3 },
  location: { fontSize: 10, color: T.coral, fontWeight: '600', marginTop: 2 },
});

// ── Main Home Screen ──────────────────────────────────────────
export default function HomeScreen() {
  const insets = useSafeAreaInsets();
  const { user } = useAuthStore();
  const router = useRouter();
  const [stats, setStats] = useState<any>(null);
  const [suggested, setSuggested] = useState<any[]>([]);
  const [recent, setRecent] = useState<any[]>([]);
  const [products, setProducts] = useState<any[]>([]);
  const [services, setServices] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [notifModal, setNotifModal] = useState(false);
  const [notifs, setNotifs] = useState<any[]>([]);
  const [hasUnread, setHasUnread] = useState(false);
  const [expandedId, setExpandedId] = useState<string | null>(null);

  const load = useCallback(async () => {
    try {
      const [statsRes, spotsRes, visitsRes, productsRes, servicesRes] = await Promise.all([
        visitsApi.stats(),
        spotsApi.list({ per_page: 8 }),
        visitsApi.list({ per_page: 3 }),
        productsApi.list({ per_page: 6 }),
        servicesApi.list({ per_page: 5 }),
      ]);
      setStats(statsRes.data);
      setSuggested(spotsRes.data.data ?? []);
      setRecent(visitsRes.data.data ?? []);
      setProducts(productsRes.data.data ?? []);
      setServices(servicesRes.data.data ?? []);
    } catch {}
    finally { setLoading(false); setRefreshing(false); }
  }, []);

  const loadNotifs = useCallback(async () => {
    try {
      const res = await notificationsApi.list();
      const list = res.data.data ?? res.data ?? [];
      setNotifs(list);
      setHasUnread(list.some((n: any) => !n.read_at));
    } catch {}
  }, []);

  useEffect(() => { load(); loadNotifs(); }, []);

  const openNotifs = async () => {
    await loadNotifs();
    setNotifModal(true);
  };

  const handleDeleteOne = async (id: string) => {
    Alert.alert('Delete', 'Delete this notification?', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Delete',
        style: 'destructive',
        onPress: async () => {
          try {
            await notificationsApi.delete(id);
            const updated = notifs.filter(n => n.id !== id);
            setNotifs(updated);
            setHasUnread(updated.some(n => !n.read_at));
            if (expandedId === id) setExpandedId(null);
          } catch (err) {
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
        text: 'Delete All',
        style: 'destructive',
        onPress: async () => {
          try {
            await notificationsApi.deleteAll();
            setNotifs([]);
            setHasUnread(false);
            setExpandedId(null);
          } catch (err) {
            Alert.alert('Error', 'Could not delete all notifications');
          }
        },
      },
    ]);
  };

  const handleMarkAsRead = async (id: string) => {
    try {
      await notificationsApi.markRead(id);
      const updated = notifs.map(n =>
        n.id === id ? { ...n, read_at: new Date().toISOString() } : n
      );
      setNotifs(updated);
      setHasUnread(updated.some(n => !n.read_at));
    } catch (err) {
      console.error('Failed to mark as read', err);
    }
  };

  const handleLater = async (item: any) => {
    if (!item.read_at) await handleMarkAsRead(item.id);
    setExpandedId(null);
  };

  // Navigate to spot detail with autoReview flag (only for check-in)
  const handleReview = (item: any) => {
    if (item.type === 'checkin' && item.related_id) {
      setNotifModal(false);
      router.push(`/(tourist)/spots/${item.related_id}?autoReview=true` as any);
    }
  };

  // When expanding a notification, mark it as read automatically
  const handleExpand = (item: any) => {
    if (!item.read_at) {
      handleMarkAsRead(item.id);
    }
    setExpandedId(expandedId === item.id ? null : item.id);
  };

  const firstName = user?.full_name?.split(' ')[0] ?? 'Explorer';
  const completion = stats?.completion_percent ?? 0;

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
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => { setRefreshing(true); load(); loadNotifs(); }}
            tintColor={T.coral}
          />
        }
      >
        {/* Header */}
        <LinearGradient
          colors={['#1a3a2a', '#2d5a40']}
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
                  <Text style={{ fontStyle: 'italic', color: T.coral }}>Opol.</Text>
                </Text>
                <Text style={s.brandSub}>{firstName}'s Journey</Text>
              </View>
            </View>
            <View style={s.headerActions}>
              <TouchableOpacity style={s.iconBtn} onPress={openNotifs}>
                <Ionicons name="notifications-outline" size={20} color={T.white} />
                {hasUnread && <View style={s.redDot} />}
              </TouchableOpacity>
              <TouchableOpacity
                style={s.iconBtn}
                onPress={() => router.push('/(tourist)/profile' as any)}
              >
                {user?.avatar_url
                  ? <Image source={{ uri: user.avatar_url }} style={s.avatarImg} contentFit="cover" />
                  : <Ionicons name="person" size={20} color={T.white} />
                }
              </TouchableOpacity>
            </View>
          </View>

          {/* Stats row */}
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

          {/* Progress */}
          <View style={s.card}>
            <View style={s.rowBetween}>
              <Text style={s.sectionTitle}>🏆 Exploration Progress</Text>
              <Text style={s.progressCount}>{stats?.visited_spots ?? 0}/{stats?.total_spots ?? 0}</Text>
            </View>
            <View style={s.progressTrack}>
              <LinearGradient
                colors={[T.coral, T.teal]}
                style={[s.progressFill, { width: `${Math.max(completion, 2)}%` as any }]}
                start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
              >
                {completion > 10 && <Text style={s.progressLabel}>{completion}%</Text>}
              </LinearGradient>
            </View>
            <Text style={s.progressHint}>
              {completion === 100
                ? '🎉 You\'ve visited all spots in Opol!'
                : `Visit ${(stats?.total_spots ?? 0) - (stats?.visited_spots ?? 0)} more spot(s) to complete!`
              }
            </Text>
          </View>

          {/* Suggested Spots */}
          {suggested.length > 0 && (
            <>
              <View style={s.rowBetween}>
                <Text style={s.sectionHeader}>⭐ Suggested for You</Text>
                <TouchableOpacity onPress={() => router.push('/(tourist)/spots' as any)}>
                  <Text style={s.seeAll}>See All</Text>
                </TouchableOpacity>
              </View>
              <ScrollView
                horizontal
                showsHorizontalScrollIndicator={false}
                style={{ marginHorizontal: -16 }}
                contentContainerStyle={{ paddingHorizontal: 16, gap: 12, paddingBottom: 4 }}
              >
                {suggested.map(spot => (
                  <TouchableOpacity
                    key={spot.id}
                    style={s.spotCard}
                    onPress={() => router.push(`/(tourist)/spots/${spot.id}` as any)}
                    activeOpacity={0.9}
                  >
                    {spot.image_url
                      ? <Image source={{ uri: spot.image_url }} style={StyleSheet.absoluteFillObject} contentFit="cover" />
                      : <View style={s.imgPlaceholder}><Text style={{ fontSize: 40 }}>🏖️</Text></View>
                    }
                    <LinearGradient
                      colors={['transparent', 'rgba(0,0,0,0.75)']}
                      locations={[0.35, 1]}
                      style={StyleSheet.absoluteFillObject}
                    />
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
                ))}
              </ScrollView>
            </>
          )}

          {/* Local Products */}
          {products.length > 0 && (
            <>
              <View style={[s.rowBetween, { marginTop: 20 }]}>
                <Text style={s.sectionHeader}>🛍️ Local Products</Text>
                <TouchableOpacity onPress={() => router.push('/(tourist)/products' as any)}>
                  <Text style={s.seeAll}>See All</Text>
                </TouchableOpacity>
              </View>
              <ScrollView
                horizontal
                showsHorizontalScrollIndicator={false}
                style={{ marginHorizontal: -16 }}
                contentContainerStyle={{ paddingHorizontal: 16, gap: 12, paddingBottom: 4 }}
              >
                {products.map(product => (
                  <TouchableOpacity
                    key={product.id}
                    style={s.serviceCard}
                    onPress={() => router.push(`/(tourist)/products/${product.id}` as any)}
                    activeOpacity={0.9}
                  >
                    {product.image_url
                      ? <Image source={{ uri: product.image_url }} style={StyleSheet.absoluteFillObject} contentFit="cover" />
                      : <View style={s.imgPlaceholder}><Text style={{ fontSize: 28 }}>📦</Text></View>
                    }
                    <LinearGradient
                      colors={['transparent', 'rgba(0,0,0,0.75)']}
                      locations={[0.3, 1]}
                      style={StyleSheet.absoluteFillObject}
                    />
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
                ))}
              </ScrollView>
            </>
          )}

          {/* Services */}
          {services.length > 0 && (
            <>
              <View style={[s.rowBetween, { marginTop: 20 }]}>
                <Text style={s.sectionHeader}>🔧 Local Services</Text>
                <TouchableOpacity onPress={() => router.push('/(tourist)/services' as any)}>
                  <Text style={s.seeAll}>See All</Text>
                </TouchableOpacity>
              </View>
              <ScrollView
                horizontal
                showsHorizontalScrollIndicator={false}
                style={{ marginHorizontal: -16 }}
                contentContainerStyle={{ paddingHorizontal: 16, gap: 12, paddingBottom: 4 }}
              >
                {services.map(service => (
                  <TouchableOpacity
                    key={service.id}
                    style={s.serviceCard}
                    onPress={() => router.push(`/(tourist)/services/${service.id}` as any)}
                    activeOpacity={0.9}
                  >
                    {service.image_url
                      ? <Image source={{ uri: service.image_url }} style={StyleSheet.absoluteFillObject} contentFit="cover" />
                      : <View style={s.imgPlaceholder}><Text style={{ fontSize: 28 }}>🛠️</Text></View>
                    }
                    <LinearGradient
                      colors={['transparent', 'rgba(0,0,0,0.75)']}
                      locations={[0.3, 1]}
                      style={StyleSheet.absoluteFillObject}
                    />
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
                ))}
              </ScrollView>
            </>
          )}

          {/* Recent Activity */}
          {recent.length > 0 && (
            <>
              <View style={[s.rowBetween, { marginTop: 20 }]}>
                <Text style={s.sectionHeader}>🕐 Recent Activity</Text>
                <TouchableOpacity onPress={() => router.push('/(tourist)/logs' as any)}>
                  <Text style={s.seeAll}>See All</Text>
                </TouchableOpacity>
              </View>
              <View style={s.card}>
                {recent.map((v, i) => (
                  <TouchableOpacity
                    key={v.id}
                    style={[s.recentItem, i < recent.length - 1 && s.recentItemBorder]}
                    onPress={() => router.push(`/(tourist)/spots/${v.spot_id}` as any)}
                  >
                    <View style={s.recentIcon}>
                      <Ionicons name="checkmark-circle" size={20} color={T.success} />
                    </View>
                    <View style={{ flex: 1 }}>
                      <Text style={s.recentName}>{v.spot_name}</Text>
                      <Text style={s.recentMeta}>{v.barangay}</Text>
                    </View>
                    <View style={s.visitedTag}>
                      <Text style={s.visitedTagText}>Visited</Text>
                    </View>
                  </TouchableOpacity>
                ))}
              </View>
            </>
          )}

          {/* Footer */}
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

      {/* Notification Modal */}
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
                  const isUnread = !item.read_at;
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
                            name={item.type === 'checkin' ? 'checkmark-circle' : 'notifications-outline'}
                            size={18}
                            color={T.coral}
                          />
                        </View>
                        <View style={s.notifContent}>
                          <Text style={s.notifTitle}>{item.title ?? 'Notification'}</Text>
                          <Text style={s.notifMessage} numberOfLines={isExpanded ? undefined : 2}>
                            {item.body ?? ''}
                          </Text>
                          <Text style={s.notifTime}>
                            {item.created_at ? new Date(item.created_at).toLocaleDateString() : ''}
                          </Text>
                        </View>
                        {isUnread && <View style={s.unreadDot} />}
                        <TouchableOpacity
                          onPress={() => handleDeleteOne(item.id)}
                          style={{ padding: 4, marginLeft: 8 }}
                        >
                          <Ionicons name="close-outline" size={20} color={T.ink3} />
                        </TouchableOpacity>
                      </TouchableOpacity>

                      {isExpanded && (
                        <View style={s.expandedActions}>
                          {item.type === 'checkin' && (
                            <TouchableOpacity
                              style={s.reviewActionBtn}
                              onPress={() => handleReview(item)}
                            >
                              <Ionicons name="star-outline" size={18} color={T.coral} />
                              <Text style={s.reviewActionText}>Review this spot</Text>
                            </TouchableOpacity>
                          )}
                          {/* Only show "Later" for check‑in notifications, not for review notifications */}
                          {item.type === 'checkin' && (
                            <TouchableOpacity
                              style={s.laterActionBtn}
                              onPress={() => handleLater(item)}
                            >
                              <Ionicons name="time-outline" size={18} color={T.ink3} />
                              <Text style={s.laterActionText}>Later</Text>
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

// ── Styles ─────────────────────────────────────────────────────
const s = StyleSheet.create({
  container:       { flex: 1, backgroundColor: '#f5f0eb' },
  center:          { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:          { paddingHorizontal: 20, paddingBottom: 20 },
  headerTop:       { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 16 },
  headerBrand:     { flexDirection: 'row', alignItems: 'center', gap: 10 },
  brandLine:       { fontSize: 20, lineHeight: 24 },
  brandSub:        { fontSize: 11, color: 'rgba(255,255,255,0.6)', marginTop: 1 },
  headerActions:   { flexDirection: 'row', alignItems: 'center', gap: 10 },
  iconBtn:         { width: 38, height: 38, borderRadius: 19, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center', overflow: 'hidden' },
  avatarImg:       { width: 38, height: 38, borderRadius: 19 },
  redDot:          { position: 'absolute', top: 4, right: 4, width: 10, height: 10, borderRadius: 5, backgroundColor: T.coral, borderWidth: 1, borderColor: T.white },
  statRow:         { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.12)', borderRadius: 14, padding: 10 },
  statPill:        { flex: 1, alignItems: 'center', gap: 2 },
  statValue:       { fontSize: 18, fontWeight: '800', color: T.white },
  statLabel:       { fontSize: 10, color: 'rgba(255,255,255,0.65)' },
  body:            { padding: 16 },
  card:            { backgroundColor: T.white, borderRadius: 16, padding: 14, marginBottom: 16, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 8, elevation: 3 },
  rowBetween:      { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 },
  sectionTitle:    { fontWeight: '700', fontSize: 14, color: T.ink },
  sectionHeader:   { fontWeight: '700', fontSize: 16, color: T.ink },
  seeAll:          { color: T.coral, fontSize: 13, fontWeight: '600' },
  progressCount:   { fontSize: 12, color: T.ink3, fontWeight: '600' },
  progressTrack:   { height: 10, backgroundColor: T.sand, borderRadius: 999, overflow: 'hidden', marginBottom: 6 },
  progressFill:    { height: '100%', borderRadius: 999, justifyContent: 'center', alignItems: 'center', minWidth: 20 },
  progressLabel:   { color: T.white, fontSize: 8, fontWeight: '700' },
  progressHint:    { fontSize: 11, color: T.ink3 },
  spotCard:        { width: CARD_W, height: CARD_H, borderRadius: 16, overflow: 'hidden', backgroundColor: T.sand },
  imgPlaceholder:  { ...StyleSheet.absoluteFillObject, justifyContent: 'center', alignItems: 'center', backgroundColor: T.sand },
  ratingBadge:     { position: 'absolute', top: 10, right: 10, flexDirection: 'row', alignItems: 'center', gap: 3, backgroundColor: 'rgba(0,0,0,0.55)', borderRadius: 999, paddingHorizontal: 7, paddingVertical: 3 },
  ratingText:      { color: '#fbbf24', fontSize: 11, fontWeight: '700' },
  feeBadge:        { position: 'absolute', top: 10, left: 10, backgroundColor: 'rgba(14,159,110,0.9)', borderRadius: 999, paddingHorizontal: 8, paddingVertical: 3 },
  feeText:         { color: T.white, fontSize: 10, fontWeight: '700' },
  spotBottom:      { position: 'absolute', bottom: 0, left: 0, right: 0, padding: 12 },
  spotName:        { color: T.white, fontWeight: '800', fontSize: 15, marginBottom: 2 },
  spotLoc:         { color: 'rgba(255,255,255,0.8)', fontSize: 11 },
  serviceCard:     { width: ITEM_W, height: 160, borderRadius: 16, overflow: 'hidden', backgroundColor: T.sand },
  serviceBottom:   { position: 'absolute', bottom: 0, left: 0, right: 0, padding: 12 },
  serviceName:     { color: T.white, fontWeight: '700', fontSize: 13, marginBottom: 2 },
  serviceLoc:      { color: 'rgba(255,255,255,0.8)', fontSize: 10, marginBottom: 4 },
  servicePrice:    { fontSize: 11, fontWeight: '700', color: 'rgba(255,255,255,0.9)', backgroundColor: 'rgba(0,0,0,0.3)', alignSelf: 'flex-start', paddingHorizontal: 8, paddingVertical: 2, borderRadius: 999 },
  recentItem:      { flexDirection: 'row', alignItems: 'center', paddingVertical: 10, gap: 10 },
  recentItemBorder:{ borderBottomWidth: 1, borderBottomColor: T.border },
  recentIcon:      { width: 34, height: 34, backgroundColor: T.success + '18', borderRadius: 10, justifyContent: 'center', alignItems: 'center' },
  recentName:      { fontWeight: '600', fontSize: 13, color: T.ink },
  recentMeta:      { fontSize: 11, color: T.ink3, marginTop: 1 },
  visitedTag:      { backgroundColor: T.success + '18', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 3 },
  visitedTagText:  { color: T.success, fontSize: 10, fontWeight: '600' },
  footer:          { alignItems: 'center', paddingVertical: 32, borderTopWidth: 1, borderTopColor: T.border, marginTop: 20 },
  footerTitle:     { fontSize: 15, fontWeight: '800', color: T.ink, marginTop: 8, marginBottom: 4 },
  footerSub:       { fontSize: 12, color: T.ink3, textAlign: 'center', lineHeight: 18, marginBottom: 8 },
  footerCopy:      { fontSize: 10, color: T.ink3, opacity: 0.6 },
  modalOverlay:    { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  modalCard:       { backgroundColor: T.white, borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: 20, paddingBottom: 40, maxHeight: '80%' },
  modalHeader:     { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 16 },
  modalTitle:      { fontSize: 17, fontWeight: '700', color: T.ink },
  notifEmpty:      { alignItems: 'center', paddingVertical: 40 },
  notifEmptyText:  { fontSize: 15, fontWeight: '600', color: T.ink3, marginTop: 12 },
  notifEmptySub:   { fontSize: 13, color: T.ink3, textAlign: 'center', marginTop: 6, lineHeight: 20, paddingHorizontal: 20 },
  notifItem:       { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: T.border },
  notifItemUnread: { backgroundColor: T.coral + '08' },
  notifIcon:       { width: 38, height: 38, borderRadius: 19, backgroundColor: T.coral + '18', justifyContent: 'center', alignItems: 'center', flexShrink: 0 },
  notifContent:    { flex: 1 },
  notifTitle:      { fontSize: 13, fontWeight: '700', color: T.ink, marginBottom: 2 },
  notifMessage:    { fontSize: 12, color: T.ink3, lineHeight: 18 },
  notifTime:       { fontSize: 10, color: T.ink3, marginTop: 4 },
  unreadDot:       { width: 8, height: 8, borderRadius: 4, backgroundColor: T.coral, marginTop: 4 },
  expandedActions: { flexDirection: 'row', justifyContent: 'flex-end', gap: 16, paddingHorizontal: 12, paddingBottom: 12, backgroundColor: T.white, borderBottomWidth: 1, borderBottomColor: T.border },
  reviewActionBtn: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingVertical: 8, paddingHorizontal: 12, borderRadius: 20, backgroundColor: T.coral + '10' },
  reviewActionText:{ color: T.coral, fontWeight: '600', fontSize: 13 },
  laterActionBtn:  { flexDirection: 'row', alignItems: 'center', gap: 6, paddingVertical: 8, paddingHorizontal: 12, borderRadius: 20, backgroundColor: T.sand },
  laterActionText: { color: T.ink3, fontWeight: '600', fontSize: 13 },
});