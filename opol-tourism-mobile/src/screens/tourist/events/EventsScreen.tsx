import React, { useEffect, useState, useCallback, useRef, memo } from 'react';
import {
  View, Text, FlatList, StyleSheet, ActivityIndicator,
  TouchableOpacity, RefreshControl, Alert, LayoutAnimation,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useFocusEffect } from 'expo-router';
import { eventsApi } from '../../../services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';
import dayjs from 'dayjs';

type Tab = 'upcoming' | 'past' | 'cancelled';
type TabData = { events: any[]; loaded: boolean; page: number; lastPage: number };
const emptyTabData = (): TabData => ({ events: [], loaded: false, page: 1, lastPage: 1 });

// ── Facebook-style Event Card ───────────────────────────────────
// Same visual language as the Facebook-style Spot card: tall hero photo
// with badges overlaid, a body section with a category-style pill +
// meta row, description preview, and a CTA row at the bottom. Notify Me
// lives as its own nested TouchableOpacity inside that CTA row — RN's
// touch responder system gives it priority over the outer card's
// onPress automatically, so tapping it toggles the subscription without
// also navigating to the detail screen.
// Memoized: switching tabs, toggling Notify on one card, or a refresh no
// longer re-renders every other card.
const EventCard = memo(function EventCard({
  item, isNotified, isPending, onPress, onToggleNotify,
}: {
  item: any; isNotified: boolean; isPending: boolean;
  onPress: (id: string) => void; onToggleNotify: (id: string) => void;
}) {
  const start = dayjs(item.start_date);
  const end   = dayjs(item.end_date);
  const isActivity = item.type === 'activity';
  const typeColor  = isActivity ? COLORS.success : COLORS.primary;
  // Using item.is_past (a stable boolean from the API) instead of
  // parsing item.status (the human-readable label) — that label can
  // change wording ("Past" → "Ended") without needing to also update
  // every place that used to string-match against it for logic.
  const isPast     = !!item.is_past;
  const isOngoing  = (item.status ?? '').toLowerCase() === 'ongoing';
  const isCancelled = (item.status ?? '').toLowerCase() === 'cancelled';

  return (
    <TouchableOpacity style={s.card} onPress={() => onPress(item.id)} activeOpacity={0.92}>

      {/* Hero Image */}
      <View style={s.heroWrap}>
        {item.poster_url ? (
          <Image source={{ uri: item.poster_url }} style={StyleSheet.absoluteFillObject} contentFit="cover" transition={150} cachePolicy="memory-disk" recyclingKey={String(item.id)} />
        ) : (
          <LinearGradient colors={COLORS.gradient} style={StyleSheet.absoluteFillObject}>
            <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}>
              <Text style={{ fontSize: 56 }}>🎉</Text>
            </View>
          </LinearGradient>
        )}
        <LinearGradient colors={['transparent', 'rgba(0,0,0,0.65)']} style={StyleSheet.absoluteFillObject} />

        {/* Top badges */}
        <View style={[s.statusBadge, isOngoing && { backgroundColor: COLORS.success }]}>
          <Text style={s.statusBadgeTxt}>{item.status}</Text>
        </View>
        <View style={s.dateBadge}>
          <Text style={s.dateBadgeTxt}>{start.format('MMM D')}</Text>
        </View>

        {/* Bottom-left: name + location overlaid on image */}
        <View style={s.heroBottom}>
          <Text style={s.heroName} numberOfLines={1}>{item.name}</Text>
          <View style={s.heroMeta}>
            <Ionicons name="location-outline" size={12} color="rgba(255,255,255,0.85)" />
            <Text style={s.heroLoc} numberOfLines={1}>{item.location ?? 'Opol'}</Text>
          </View>
        </View>
      </View>

      {/* Card Body */}
      <View style={s.cardBody}>
        <View style={s.bodyRow}>
          <View style={[s.catPill, { backgroundColor: typeColor + '15' }]}>
            <Text style={[s.catPillTxt, { color: typeColor }]}>
              {item.type_label ?? (isActivity ? 'Activity' : 'Event')}
            </Text>
          </View>

          <View style={{ flex: 1 }} />

          <View style={s.statsRow}>
            <View style={s.statItem}>
              <Ionicons name="calendar-outline" size={13} color={COLORS.textMuted} />
              <Text style={s.statTxt}>
                {start.format('ddd')}{!start.isSame(end, 'day') ? ` – ${end.format('MMM D')}` : ''}
              </Text>
            </View>
          </View>
        </View>

        {item.description ? (
          <Text style={s.desc} numberOfLines={2}>{item.description}</Text>
        ) : null}

        {/* CTA row */}
        <View style={s.ctaRow}>
          {isCancelled ? (
            <View style={s.ctaLeft}>
              <Ionicons name="close-circle-outline" size={14} color="#dc3545" />
              <Text style={[s.ctaTxt, { color: '#dc3545' }]}>Cancelled</Text>
            </View>
          ) : isPast ? (
            <View style={s.ctaLeft}>
              <Ionicons name="time-outline" size={14} color={COLORS.textMuted} />
              <Text style={[s.ctaTxt, { color: COLORS.textMuted }]}>This event has ended</Text>
            </View>
          ) : isOngoing ? (
            <View style={s.ctaLeft}>
              <Ionicons name="radio-button-on" size={12} color={COLORS.success} />
              <Text style={[s.ctaTxt, { color: COLORS.success }]}>Happening now</Text>
            </View>
          ) : (
            <TouchableOpacity
              style={[s.notifyBtnSmall, isNotified && s.notifyBtnSmallActive]}
              onPress={() => onToggleNotify(item.id)}
              disabled={isPending}
              activeOpacity={0.8}
            >
              {isPending ? (
                <ActivityIndicator size="small" color={isNotified ? COLORS.white : COLORS.primary} />
              ) : (
                <>
                  <Ionicons name={isNotified ? 'notifications' : 'notifications-outline'} size={14} color={isNotified ? COLORS.white : COLORS.primary} />
                  <Text style={[s.notifyTxtSmall, isNotified && s.notifyTxtSmallActive]}>
                    {isNotified ? 'Notified' : 'Notify Me'}
                  </Text>
                </>
              )}
            </TouchableOpacity>
          )}
          <View style={s.ctaArrow}>
            <Ionicons name="arrow-forward" size={14} color="#fff" />
          </View>
        </View>
      </View>
    </TouchableOpacity>
  );
});

export default function EventsScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();

  const [activeTab, setActiveTab] = useState<Tab>('upcoming');
  // Keyed by tab — each tab keeps its own fetched events, page cursor,
  // and "have we ever loaded this tab" flag. Switching tabs only reads
  // from this cache; it never clears the other tab's data or forces a
  // network request unless that specific tab has genuinely never been
  // loaded yet. This is what makes switching feel instant after the
  // first visit, instead of the old behavior of wiping and refetching
  // on every single tab switch.
  const [tabData, setTabData] = useState<Record<Tab, TabData>>({
    upcoming: emptyTabData(),
    past: emptyTabData(),
    cancelled: emptyTabData(),
  });
  const [loadingMore, setLoadingMore] = useState(false);
  const [refreshing, setRefreshing]   = useState(false);
  const [notified, setNotified]       = useState<Set<string>>(new Set());
  const [pendingNotify, setPendingNotify] = useState<Set<string>>(new Set());

  // Newest request per tab wins - a slow older response can't overwrite a
  // newer one. fresh=true (pull-to-refresh) skips the short API cache.
  const reqIds = useRef<Record<Tab, number>>({ upcoming: 0, past: 0, cancelled: 0 });

  const load = useCallback(async (targetTab: Tab, targetPage: number, append: boolean, fresh: boolean = false) => {
    const my = ++reqIds.current[targetTab];
    try {
      const res      = await eventsApi.list(
        { scope: targetTab, page: targetPage, per_page: 15 },
        fresh ? { fresh: true } : undefined,
      );
      if (my !== reqIds.current[targetTab]) return;
      const newItems: any[] = res.data?.data ?? [];
      const meta     = res.data?.meta ?? { last_page: 1 };
      setTabData(prev => ({
        ...prev,
        [targetTab]: {
          events: append
            ? [...prev[targetTab].events, ...newItems.filter(n => !prev[targetTab].events.some(e => e.id === n.id))]
            : newItems,
          loaded: true,
          page: targetPage,
          lastPage: meta.last_page ?? 1,
        },
      }));
    } catch {
      if (my === reqIds.current[targetTab]) {
        setTabData(prev => ({ ...prev, [targetTab]: { ...prev[targetTab], loaded: true } }));
      }
    } finally {
      setLoadingMore(false);
      setRefreshing(false);
    }
  }, []);

  const loadNotified = useCallback(async () => {
    try {
      const res = await eventsApi.notifiedIds();
      setNotified(new Set(res.data?.event_ids ?? []));
    } catch {
      // Not logged in, or request failed — leave as empty/unchanged.
    }
  }, []);

  // Only fetches a tab the FIRST time it's visited — the `loaded` flag
  // in tabData prevents this from firing again on subsequent switches
  // back to a tab that's already been fetched once.
  useEffect(() => {
    if (!tabData[activeTab].loaded) load(activeTab, 1, false);
  }, [activeTab]);

  // Re-checked every time this screen comes back into view, so a subscription
  // changed on the detail screen shows correctly here.
  useFocusEffect(useCallback(() => { loadNotified(); }, [loadNotified]));

  const switchTab = (t: Tab) => {
    if (t === activeTab) return;
    LayoutAnimation.configureNext(LayoutAnimation.Presets.easeInEaseOut);
    setActiveTab(t);
  };

  const current = tabData[activeTab];

  const loadMore = () => {
    if (loadingMore || current.page >= current.lastPage) return;
    setLoadingMore(true);
    load(activeTab, current.page + 1, true);
  };

  // Refs mirror the latest sets so the callbacks below can stay stable
  // (a stable callback lets memoized cards skip re-rendering).
  const notifiedRef = useRef(notified);
  notifiedRef.current = notified;
  const pendingRef = useRef(pendingNotify);
  pendingRef.current = pendingNotify;

  // Optimistic: flips the button instantly, then confirms/reverts based
  // on the actual server response — so a slow or failed request doesn't
  // leave the UI stuck showing the wrong state.
  const performToggleNotify = useCallback(async (id: string) => {
    if (pendingRef.current.has(id)) return;
    setPendingNotify(prev => new Set(prev).add(id));

    const wasNotified = notifiedRef.current.has(id);
    setNotified(prev => {
      const n = new Set(prev);
      wasNotified ? n.delete(id) : n.add(id);
      return n;
    });
    try {
      const res = await eventsApi.toggleNotify(id);
      const subscribed = !!res.data?.subscribed;
      setNotified(prev => {
        const n = new Set(prev);
        subscribed ? n.add(id) : n.delete(id);
        return n;
      });
    } catch (err: any) {
      setNotified(prev => {
        const n = new Set(prev);
        wasNotified ? n.add(id) : n.delete(id);
        return n;
      });
      if (err?.response?.status === 401) {
        Alert.alert('Login Required', 'Please log in to get notified about this event.');
      } else {
        Alert.alert('Error', 'Could not update notification preference. Please try again.');
      }
    } finally {
      setPendingNotify(prev => { const n = new Set(prev); n.delete(id); return n; });
    }
  }, []);

  // Confirms before actually subscribing/unsubscribing — wording
  // changes depending on which direction this tap is going.
  const toggleNotify = useCallback((id: string) => {
    const currentlyNotified = notifiedRef.current.has(id);
    if (currentlyNotified) {
      Alert.alert(
        'Turn Off Notifications?',
        "You'll stop receiving reminders for this event.",
        [
          { text: 'Cancel', style: 'cancel' },
          { text: 'Turn Off', style: 'destructive', onPress: () => performToggleNotify(id) },
        ]
      );
    } else {
      Alert.alert(
        'Get Notified?',
        "You'll get an email and an in-app notification before this event.",
        [
          { text: 'Cancel', style: 'cancel' },
          { text: 'Notify Me', onPress: () => performToggleNotify(id) },
        ]
      );
    }
  }, [performToggleNotify]);

  const openEvent = useCallback((id: string) => {
    router.push({ pathname: '/(tourist)/events/[id]', params: { id } } as any);
  }, [router]);

  const onRefresh = useCallback(() => {
    setRefreshing(true);
    load(activeTab, 1, false, true);
    loadNotified();
  }, [activeTab, load, loadNotified]);

  const renderEvent = useCallback(({ item }: { item: any }) => (
    <EventCard
      item={item}
      isNotified={notified.has(item.id)}
      isPending={pendingNotify.has(item.id)}
      onPress={openEvent}
      onToggleNotify={toggleNotify}
    />
  ), [notified, pendingNotify, openEvent, toggleNotify]);

  return (
    <View style={s.root}>
      <FlatList
        data={current.events}
        keyExtractor={i => String(i.id)}
        showsVerticalScrollIndicator={false}
        contentContainerStyle={s.list}
        initialNumToRender={3}
        maxToRenderPerBatch={3}
        windowSize={7}
        onEndReachedThreshold={0.4}
        onEndReached={loadMore}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={onRefresh}
            tintColor={COLORS.primary}
          />
        }
        ListHeaderComponent={
          <>
            <LinearGradient colors={COLORS.gradient} style={[s.header, { paddingTop: insets.top + SPACING.sm + 60, marginTop: -60 }]}>
              <View style={s.titleRow}>
                <View style={{ flex: 1 }}>
                  <Text style={s.title}>Events & Activities</Text>
                  <Text style={s.subtitle}>Fiestas, festivals, and community activities in Opol</Text>
                </View>
              </View>
              <View style={s.tabRow}>
                <TouchableOpacity
                  style={[s.chip, activeTab === 'upcoming' && s.chipActive]}
                  onPress={() => switchTab('upcoming')}
                  activeOpacity={0.85}
                >
                  <Text style={[s.chipTxt, activeTab === 'upcoming' && s.chipTxtActive]}>Upcoming</Text>
                </TouchableOpacity>
                <TouchableOpacity
                  style={[s.chip, activeTab === 'past' && s.chipActive]}
                  onPress={() => switchTab('past')}
                  activeOpacity={0.85}
                >
                  <Text style={[s.chipTxt, activeTab === 'past' && s.chipTxtActive]}>Ended</Text>
                </TouchableOpacity>
                <TouchableOpacity
                  style={[s.chip, activeTab === 'cancelled' && s.chipActive]}
                  onPress={() => switchTab('cancelled')}
                  activeOpacity={0.85}
                >
                  <Text style={[s.chipTxt, activeTab === 'cancelled' && s.chipTxtActive]}>Cancelled</Text>
                </TouchableOpacity>
              </View>
            </LinearGradient>
          </>
        }
        ListEmptyComponent={
          !current.loaded ? (
            <View style={s.center}><ActivityIndicator size="large" color={COLORS.primary} /></View>
          ) : (
            <View style={s.empty}>
              <Ionicons name="calendar-outline" size={56} color={COLORS.textMuted} />
              <Text style={s.emptyTitle}>
                {activeTab === 'upcoming' ? 'No Events Yet' : activeTab === 'cancelled' ? 'No Cancelled Events' : 'No Ended Events Yet'}
              </Text>
              <Text style={s.emptySub}>
                {activeTab === 'upcoming' ? 'Check back soon!' : activeTab === 'cancelled' ? 'Nothing has been cancelled.' : 'Finished events will show up here.'}
              </Text>
            </View>
          )
        }
        renderItem={renderEvent}
        ListFooterComponent={loadingMore ? <ActivityIndicator style={{ marginVertical: SPACING.md }} color={COLORS.primary} /> : null}
      />
    </View>
  );
}

const s = StyleSheet.create({
  root:             { flex: 1, backgroundColor: '#f0f2f5' },
  center:           { paddingTop: SPACING.xxl, alignItems: 'center' },

  // ── Header ──
  header:           { paddingHorizontal: SPACING.md, paddingBottom: SPACING.md },
  titleRow:         { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: SPACING.sm },
  title:            { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.xxl },
  subtitle:         { color: 'rgba(255,255,255,0.7)', fontSize: FONTS.sizes.xs, marginTop: 2 },
  tabRow:           { flexDirection: 'row', gap: 8 },
  chip:             { flex: 1, paddingHorizontal: 12, paddingVertical: 9, borderRadius: RADIUS.full, backgroundColor: 'rgba(255,255,255,0.18)', borderWidth: 1, borderColor: 'rgba(255,255,255,0.25)', alignItems: 'center' },
  chipActive:       { backgroundColor: '#fff', borderColor: '#fff' },
  chipTxt:          { fontSize: FONTS.sizes.xs, color: 'rgba(255,255,255,0.85)', fontWeight: '700' },
  chipTxtActive:    { color: COLORS.primary, fontWeight: '800' },

  // ── Feed list ──
  list:             { paddingVertical: SPACING.sm, paddingBottom: 100, gap: 10 },

  // ── Facebook-style Card ──
  card:             { backgroundColor: '#fff', borderRadius: RADIUS.xl, overflow: 'hidden', marginHorizontal: SPACING.sm, ...SHADOW },

  heroWrap:         { width: '100%', height: 170, backgroundColor: COLORS.primary + '15', justifyContent: 'center', alignItems: 'center' },
  heroBottom:       { position: 'absolute', bottom: 0, left: 0, right: 0, padding: 14 },
  heroName:         { fontSize: 18, fontWeight: '800', color: '#fff', marginBottom: 4, textShadowColor: 'rgba(0,0,0,0.4)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 4 },
  heroMeta:         { flexDirection: 'row', alignItems: 'center', gap: 4 },
  heroLoc:          { color: 'rgba(255,255,255,0.85)', fontSize: 12, fontWeight: '500' },

  statusBadge:      { position: 'absolute', top: 12, right: 12, backgroundColor: COLORS.primary, borderRadius: RADIUS.full, paddingHorizontal: 9, paddingVertical: 4 },
  statusBadgeTxt:   { color: '#fff', fontSize: 10, fontWeight: '700', textTransform: 'capitalize' },
  dateBadge:        { position: 'absolute', top: 12, left: 12, backgroundColor: 'rgba(0,0,0,0.55)', borderRadius: RADIUS.full, paddingHorizontal: 9, paddingVertical: 4 },
  dateBadgeTxt:     { color: '#fff', fontSize: 11, fontWeight: '700' },

  cardBody:         { padding: 14 },
  bodyRow:          { flexDirection: 'row', alignItems: 'center', marginBottom: 8 },
  catPill:          { borderRadius: RADIUS.full, paddingHorizontal: 10, paddingVertical: 4 },
  catPillTxt:       { fontSize: 11, fontWeight: '700' },
  statsRow:         { flexDirection: 'row', alignItems: 'center', gap: 12 },
  statItem:         { flexDirection: 'row', alignItems: 'center', gap: 4 },
  statTxt:          { color: COLORS.textMuted, fontSize: 12, fontWeight: '600' },
  desc:             { fontSize: 13, color: COLORS.textMuted, lineHeight: 19, marginBottom: 12 },

  ctaRow:           { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', borderTopWidth: 1, borderTopColor: COLORS.border, paddingTop: 10, marginTop: 4 },
  ctaLeft:          { flexDirection: 'row', alignItems: 'center', gap: 6 },
  ctaTxt:           { color: COLORS.primary, fontWeight: '700', fontSize: 13 },
  ctaArrow:         { width: 28, height: 28, borderRadius: 14, backgroundColor: COLORS.primary, justifyContent: 'center', alignItems: 'center' },

  notifyBtnSmall:      { flexDirection: 'row', alignItems: 'center', gap: 6, borderWidth: 1.5, borderColor: COLORS.primary, borderRadius: RADIUS.full, paddingHorizontal: 12, paddingVertical: 6 },
  notifyBtnSmallActive:{ backgroundColor: COLORS.primary },
  notifyTxtSmall:      { color: COLORS.primary, fontWeight: '700', fontSize: 12 },
  notifyTxtSmallActive:{ color: '#fff' },

  // Empty state
  empty:            { alignItems: 'center', paddingTop: SPACING.xxl, gap: SPACING.sm },
  emptyTitle:       { fontSize: FONTS.sizes.xl, fontWeight: '700', color: COLORS.text },
  emptySub:         { color: COLORS.textMuted, fontSize: FONTS.sizes.sm },
});