import React, { useState, useEffect, useCallback, useRef, useMemo, memo } from 'react';
import {
  View, Text, ScrollView, StyleSheet, TouchableOpacity,
  ActivityIndicator, Dimensions, Alert, FlatList, Animated, AppState,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useLocalSearchParams, useFocusEffect } from 'expo-router';
import { eventsApi } from '../../../services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';
import dayjs from 'dayjs';

const { width: SW } = Dimensions.get('window');
const HERO_H = 320;

// ── Collapsible text block ──────────────────────────────────────
// Whether "See more" appears at all is driven by onTextLayout — the
// ACTUAL rendered line count — rather than a guessed character count.
// A description made of many short words can wrap past 3 lines well
// under any character threshold, which would otherwise leave it
// silently clipped with no way to expand it at all.
function ExpandableText({ text, expanded, onToggle, style }: {
  text: string; expanded: boolean; onToggle: () => void; style: any;
}) {
  const [isTruncated, setIsTruncated] = useState(false);
  return (
    <View>
      <Text
        style={style}
        numberOfLines={expanded ? undefined : 3}
        onTextLayout={(e) => {
          if (!expanded && e.nativeEvent.lines.length > 3) {
            setIsTruncated(true);
          }
        }}
      >
        {text}
      </Text>
      {isTruncated && (
        <TouchableOpacity onPress={onToggle} activeOpacity={0.7} style={{ marginTop: 6 }}>
          <Text style={{ color: COLORS.primary, fontWeight: '700', fontSize: 12 }}>
            {expanded ? 'See less' : 'See more'}
          </Text>
        </TouchableOpacity>
      )}
    </View>
  );
}

// ── Event Image Hero — auto-advancing swipeable slider ──────────
// Combines the poster photo + gallery images into ONE slider (not a
// separate "Gallery" section further down the page) — same pattern as
// the Spot detail screen's hero: auto-plays every 4s, swipeable,
// vertical dots on the right (elongated when active), a progress bar
// tracking time-until-next-slide, and an image counter pill. Slightly
// zooms in/out as the page scrolls, tied to the parent ScrollView's
// scrollY value.
const EventImageHero = memo(function EventImageHero({
  images, event, onBack, insetTop, scrollY, active,
}: {
  images: string[]; event: any; onBack: () => void; insetTop: number; scrollY: Animated.Value; active: boolean;
}) {
  const flatRef  = useRef<FlatList>(null);
  const curr     = useRef(0);
  const [dot, setDot] = useState(0);
  const progress = useRef(new Animated.Value(0)).current;
  const animRef  = useRef<Animated.CompositeAnimation | null>(null);

  // Progress bar runs on the native thread (translateX), not the JS thread.
  const startProgress = useCallback(() => {
    animRef.current?.stop();
    progress.setValue(0);
    animRef.current = Animated.timing(progress, { toValue: 1, duration: 4000, useNativeDriver: true });
    animRef.current.start();
  }, [progress]);

  // Auto-advances only while this screen is on top and the app is open.
  useEffect(() => {
    if (images.length <= 1 || !active) {
      animRef.current?.stop();
      return;
    }
    startProgress();
    const timer = setInterval(() => {
      curr.current = (curr.current + 1) % images.length;
      flatRef.current?.scrollToIndex({ index: curr.current, animated: true });
      setDot(curr.current);
      startProgress();
    }, 4000);
    return () => {
      clearInterval(timer);
      animRef.current?.stop();
    };
  }, [images, active, startProgress]);

  const onScroll = (e: any) => {
    const idx = Math.round(e.nativeEvent.contentOffset.x / SW);
    if (idx !== curr.current) {
      curr.current = idx;
      setDot(idx);
      if (active && images.length > 1) startProgress();
    }
  };

  const heroScale = scrollY.interpolate({
    inputRange: [-100, 0],
    outputRange: [1.1, 1],
    extrapolate: 'clamp',
  });

  const isPast     = event.is_past;
  const isActivity = event.type === 'activity';
  const typeColor  = isActivity ? COLORS.success : COLORS.primary;

  return (
    <View style={{ height: HERO_H, overflow: 'hidden' }}>
      <Animated.View style={[StyleSheet.absoluteFillObject, { transform: [{ scale: heroScale }] }]}>
        {images.length > 0 ? (
          <>
            <FlatList
              ref={flatRef}
              data={images}
              horizontal
              pagingEnabled
              showsHorizontalScrollIndicator={false}
              onMomentumScrollEnd={onScroll}
              keyExtractor={(uri, i) => `${i}-${uri}`}
              getItemLayout={(_, index) => ({ length: SW, offset: SW * index, index })}
              initialNumToRender={1}
              maxToRenderPerBatch={2}
              windowSize={3}
              renderItem={({ item }) => (
                <View style={{ width: SW, height: HERO_H }}>
                  <Image source={{ uri: item }} style={StyleSheet.absoluteFillObject} contentFit="cover" transition={250} cachePolicy="memory-disk" />
                  <LinearGradient
                    colors={['rgba(0,0,0,0)', 'rgba(0,0,0,0.15)', 'rgba(0,0,0,0.75)']}
                    locations={[0, 0.45, 1]}
                    style={StyleSheet.absoluteFillObject}
                  />
                </View>
              )}
            />

            {images.length > 1 && (
              <View style={ih.dots}>
                {images.map((_, i) => (
                  <View key={i} style={[ih.dot, i === dot && ih.dotActive]} />
                ))}
              </View>
            )}

            {images.length > 1 && (
              <View style={ih.progressTrack}>
                <Animated.View style={[ih.progressBar, {
                  width: SW,
                  transform: [{ translateX: progress.interpolate({ inputRange: [0, 1], outputRange: [-SW, 0] }) }],
                }]} />
              </View>
            )}

            {images.length > 1 && (
              <View style={[ih.counterPill, { top: insetTop + 10 }]}>
                <Ionicons name="images-outline" size={11} color="rgba(255,255,255,0.85)" />
                <Text style={ih.counterTxt}>{dot + 1} / {images.length}</Text>
              </View>
            )}
          </>
        ) : (
          <LinearGradient colors={COLORS.gradient} style={StyleSheet.absoluteFillObject}>
            <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}>
              <Text style={{ fontSize: 72 }}>🎉</Text>
            </View>
          </LinearGradient>
        )}
      </Animated.View>

      <TouchableOpacity style={[s.heroBack, { top: insetTop + 10 }]} onPress={onBack} activeOpacity={0.85}>
        <View style={s.heroBackCircle}>
          <Ionicons name="arrow-back" size={20} color="#fff" />
        </View>
      </TouchableOpacity>

      <View style={s.heroBottom}>
        <View style={s.heroTitleBlock}>
          <View style={{ flexDirection: 'row', gap: 6, marginBottom: 6 }}>
            <View style={[s.typePill, { backgroundColor: typeColor }]}>
              <Text style={s.typePillTxt}>{event.type_label ?? (isActivity ? 'Activity' : 'Event')}</Text>
            </View>
          </View>
          <Text style={s.heroName} numberOfLines={3} adjustsFontSizeToFit minimumFontScale={0.7}>
            {event.name}
          </Text>
          {event.location && (
            <View style={s.heroLocRow}>
              <Ionicons name="location" size={12} color="rgba(255,255,255,0.8)" />
              <Text style={s.heroLoc} numberOfLines={1}>{event.location}</Text>
            </View>
          )}
        </View>
        <View style={[s.heroBadge, isPast && { backgroundColor: 'rgba(255,255,255,0.25)' }]}>
          <Text style={s.heroBadgeTxt}>{event.status}</Text>
        </View>
      </View>
    </View>
  );
});

export default function EventDetailScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const { id, from } = useLocalSearchParams<{ id: string; from?: string }>();

  const [event, setEvent]     = useState<any>(null);
  const [loading, setLoading] = useState(true);
  const [isNotified, setIsNotified]   = useState(false);
  const [notifyPending, setNotifyPending] = useState(false);
  const [aboutExpanded, setAboutExpanded] = useState(false);
  const scrollY = useRef(new Animated.Value(0)).current;

  // Ignore a late response if the screen was closed or the event changed.
  const reqId = useRef(0);
  useEffect(() => () => { reqId.current++; }, []);

  const load = useCallback(async () => {
    const my = ++reqId.current;
    try {
      const res = await eventsApi.show(String(id));
      if (my === reqId.current) setEvent(res.data ?? null);
    } catch {
    } finally {
      if (my === reqId.current) setLoading(false);
    }
  }, [id]);

  const loadNotified = useCallback(async () => {
    try {
      const res = await eventsApi.notifiedIds();
      const ids: string[] = res.data?.event_ids ?? [];
      setIsNotified(ids.includes(String(id)));
    } catch {
      // Not logged in, or request failed — leave as not-subscribed.
    }
  }, [id]);

  useEffect(() => { load(); loadNotified(); }, [load, loadNotified]);

  const performToggleNotify = async () => {
    if (notifyPending) return;
    setNotifyPending(true);
    const was = isNotified;
    setIsNotified(!was);
    try {
      const res = await eventsApi.toggleNotify(String(id));
      setIsNotified(!!res.data?.subscribed);
    } catch (err: any) {
      setIsNotified(was);
      if (err?.response?.status === 401) {
        Alert.alert('Login Required', 'Please log in to get notified about this event.');
      } else {
        Alert.alert('Error', 'Could not update notification preference. Please try again.');
      }
    } finally {
      setNotifyPending(false);
    }
  };

  const toggleNotify = () => {
    if (isNotified) {
      Alert.alert(
        'Turn Off Notifications?',
        "You'll stop receiving reminders for this event.",
        [
          { text: 'Cancel', style: 'cancel' },
          { text: 'Turn Off', style: 'destructive', onPress: performToggleNotify },
        ]
      );
    } else {
      Alert.alert(
        'Get Notified?',
        "You'll get an email and an in-app notification before this event.",
        [
          { text: 'Cancel', style: 'cancel' },
          { text: 'Notify Me', onPress: performToggleNotify },
        ]
      );
    }
  };

  // Poster + gallery combined into one slider. Rebuilt only when the URLs
  // actually change - it used to be a brand-new array on every render, which
  // restarted the slideshow each time the Notify button changed state.
  const heroKey = event
    ? Array.from(new Set(
        [event.poster_url, ...(Array.isArray(event.images) ? event.images : [])]
          .filter((u: any) => typeof u === 'string' && u),
      )).join('\n')
    : '';
  const heroImages = useMemo<string[]>(() => (heroKey ? heroKey.split('\n') : []), [heroKey]);

  // The hero only auto-advances while this screen is on top and the app is open.
  const [focused, setFocused]     = useState(true);
  const [appActive, setAppActive] = useState(true);
  useFocusEffect(useCallback(() => {
    setFocused(true);
    return () => setFocused(false);
  }, []));
  useEffect(() => {
    const sub = AppState.addEventListener('change', st => setAppActive(st === 'active'));
    return () => sub.remove();
  }, []);

  const goBack = useCallback(() => {
    router.back();
  }, [router, from]);

  if (loading) {
    return <View style={s.center}><ActivityIndicator size="large" color={COLORS.primary} /></View>;
  }

  if (!event) {
    return (
      <View style={s.center}>
        <Ionicons name="alert-circle-outline" size={48} color={COLORS.textMuted} />
        <Text style={{ fontSize: FONTS.sizes.md, fontWeight: '700', color: COLORS.text, marginTop: SPACING.sm }}>Event not found</Text>
        <TouchableOpacity onPress={goBack} style={{ marginTop: SPACING.md }}>
          <Text style={{ color: COLORS.primary, fontWeight: '700' }}>Go back</Text>
        </TouchableOpacity>
      </View>
    );
  }

  const isPast      = event.is_past;
  const isOngoing   = (event.status ?? '').toLowerCase() === 'ongoing';
  const isCancelled = (event.status ?? '').toLowerCase() === 'cancelled';
  const start    = dayjs(event.start_date);
  const end      = dayjs(event.end_date);
  const sameDay  = start.isSame(end, 'day');
  const hasContact = event.contact_person || event.contact_phone || event.contact_email;

  return (
    <Animated.ScrollView
      style={s.root}
      showsVerticalScrollIndicator={false}
      scrollEventThrottle={16}
      onScroll={Animated.event([{ nativeEvent: { contentOffset: { y: scrollY } } }], { useNativeDriver: true })}
    >
      <EventImageHero
        images={heroImages}
        event={event}
        onBack={goBack}
        insetTop={insets.top}
        scrollY={scrollY}
        active={focused && appActive}
      />

      <View style={s.body}>

        {/* ── Total check-ins (past events only) ── */}
        {isPast && (
          <View style={[s.attendeeBox, { backgroundColor: COLORS.success + '15' }]}>
            <Ionicons name="people" size={22} color={COLORS.success} />
            <View style={{ flex: 1 }}>
              <Text style={[s.attendeeCount, { color: COLORS.success }]}>{event.total_check_ins ?? 0}</Text>
              <Text style={s.attendeeLabel}>people checked in via QR scan</Text>
            </View>
          </View>
        )}

        {/* ── About (collapsible) ── */}
        {event.description ? (
          <View style={s.section}>
            <Text style={s.sectionTitle}>About</Text>
            <ExpandableText
              text={event.description}
              expanded={aboutExpanded}
              onToggle={() => setAboutExpanded(v => !v)}
              style={s.description}
            />
          </View>
        ) : null}

        {/* ── Details card ── */}
        <View style={s.detailCard}>
          <Text style={s.detailCardTitle}>📋 Details</Text>

          <View style={s.detailRow}>
            <View style={s.detailIcon}><Ionicons name="calendar-outline" size={15} color={COLORS.primary} /></View>
            <View style={{ flex: 1 }}>
              <Text style={s.detailLabel}>Date</Text>
              <Text style={s.detailValue}>
                {sameDay
                  ? start.format('MMMM D, YYYY')
                  : `${start.format('MMM D')} – ${end.format('MMM D, YYYY')}`
                }
              </Text>
              <Text style={s.detailSub}>
                {start.format('h:mm A')}{sameDay ? ` – ${end.format('h:mm A')}` : ''}
              </Text>
            </View>
          </View>

          {event.location && (
            <View style={s.detailRow}>
              <View style={s.detailIcon}><Ionicons name="location-outline" size={15} color={COLORS.primary} /></View>
              <View style={{ flex: 1 }}>
                <Text style={s.detailLabel}>Location</Text>
                <Text style={s.detailValue}>{event.location}</Text>
                {event.venue && <Text style={s.detailSub}>{event.venue}</Text>}
              </View>
            </View>
          )}

          {hasContact && (
            <View style={s.detailRow}>
              <View style={s.detailIcon}><Ionicons name="call-outline" size={15} color={COLORS.primary} /></View>
              <View style={{ flex: 1 }}>
                <Text style={s.detailLabel}>Contact</Text>
                {event.contact_person && <Text style={s.detailValue}>{event.contact_person}</Text>}
                {event.contact_phone && <Text style={s.detailSub}>{event.contact_phone}</Text>}
                {event.contact_email && <Text style={s.detailSub}>{event.contact_email}</Text>}
              </View>
            </View>
          )}

          {event.max_attendees && (
            <View style={s.detailRow}>
              <View style={s.detailIcon}><Ionicons name="people-outline" size={15} color={COLORS.primary} /></View>
              <View style={{ flex: 1 }}>
                <Text style={s.detailLabel}>Capacity</Text>
                <Text style={s.detailValue}>{event.max_attendees} max attendees</Text>
              </View>
            </View>
          )}
        </View>

        {isCancelled && (
          <View style={s.cancelledBanner}>
            <Ionicons name="close-circle" size={20} color="#dc3545" />
            <Text style={s.cancelledBannerTxt}>{event.cancellation_note ?? 'This event has been cancelled.'}</Text>
          </View>
        )}

        {!isPast && !isOngoing && !isCancelled && (
          <TouchableOpacity
            style={[s.notifyBtn, isNotified && s.notifyBtnActive]}
            onPress={toggleNotify}
            activeOpacity={0.85}
            disabled={notifyPending}
          >
            {notifyPending
              ? <ActivityIndicator size="small" color={isNotified ? COLORS.white : COLORS.primary} />
              : <>
                  <Ionicons name={isNotified ? 'notifications' : 'notifications-outline'} size={18} color={isNotified ? COLORS.white : COLORS.primary} />
                  <Text style={[s.notifyTxt, isNotified && s.notifyTxtActive]}>
                    {isNotified ? 'Notifications On' : 'Notify Me'}
                  </Text>
                </>
            }
          </TouchableOpacity>
        )}

        {isOngoing && !isCancelled && (
          <View style={s.liveBanner}>
            <Ionicons name="radio-button-on" size={12} color={COLORS.success} />
            <Text style={s.liveBannerTxt}>This event is happening now</Text>
          </View>
        )}

        {!isPast && !isCancelled && (
          <View style={[s.qrNote, { backgroundColor: COLORS.primary + '10' }]}>
            <Ionicons name="qr-code-outline" size={18} color={COLORS.primary} />
            <Text style={[s.qrNoteTxt, { color: COLORS.primary }]}>Look for the QR poster at the event to check in and be counted as an attendee.</Text>
          </View>
        )}

        <View style={{ height: SPACING.xl }} />
      </View>
    </Animated.ScrollView>
  );
}

const s = StyleSheet.create({
  root:            { flex: 1, backgroundColor: COLORS.background },
  center:          { flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: COLORS.background },

  // ── Hero ──
  heroBack:        { position: 'absolute', left: 16, zIndex: 10 },
  heroBackCircle:  { width: 40, height: 40, borderRadius: 20, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'center', alignItems: 'center' },
  heroBottom:      { position: 'absolute', bottom: 0, left: 0, right: 0, flexDirection: 'row', alignItems: 'flex-end', paddingHorizontal: 16, paddingBottom: 36, gap: 10 },
  heroTitleBlock:  { flex: 1 },
  typePill:        { alignSelf: 'flex-start', borderRadius: RADIUS.full, paddingHorizontal: 10, paddingVertical: 4 },
  typePillTxt:     { color: '#fff', fontSize: 11, fontWeight: '700' },
  heroName:        { color: '#fff', fontWeight: '800', fontSize: 26, lineHeight: 31, textShadowColor: 'rgba(0,0,0,0.6)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 6 },
  heroLocRow:      { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 6 },
  heroLoc:         { color: 'rgba(255,255,255,0.8)', fontSize: 12 },
  heroBadge:       { backgroundColor: COLORS.primary, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6, marginBottom: 4 },
  heroBadgeTxt:    { color: '#fff', fontWeight: '800', fontSize: 12, textTransform: 'capitalize' },

  body:            { padding: SPACING.md, gap: SPACING.md },

  attendeeBox:     { flexDirection: 'row', alignItems: 'center', gap: SPACING.sm, borderRadius: RADIUS.lg, padding: SPACING.md },
  attendeeCount:   { fontSize: FONTS.sizes.xl, fontWeight: '800' },
  attendeeLabel:   { fontSize: FONTS.sizes.sm, color: COLORS.textMuted, marginTop: 1 },

  section:         { backgroundColor: COLORS.white, borderRadius: RADIUS.lg, padding: SPACING.md, ...SHADOW },
  sectionTitle:    { fontSize: FONTS.sizes.md, fontWeight: '700', color: COLORS.text, marginBottom: 10 },
  description:     { fontSize: FONTS.sizes.sm, color: COLORS.textMuted, lineHeight: 21 },

  // ── Details card (icon-box rows) ──
  detailCard:      { backgroundColor: COLORS.white, borderRadius: RADIUS.lg, padding: SPACING.md, gap: 14, ...SHADOW },
  detailCardTitle: { fontSize: 14, fontWeight: '700', color: COLORS.text, marginBottom: 2 },
  detailRow:       { flexDirection: 'row', alignItems: 'flex-start', gap: 12 },
  detailIcon:      { width: 36, height: 36, borderRadius: 10, backgroundColor: COLORS.primary + '12', justifyContent: 'center', alignItems: 'center' },
  detailLabel:     { color: COLORS.textMuted, fontSize: 11, fontWeight: '600', marginBottom: 2, textTransform: 'uppercase', letterSpacing: 0.3 },
  detailValue:     { color: COLORS.text, fontSize: 13, fontWeight: '600', marginTop: 1 },
  detailSub:       { color: COLORS.textMuted, fontSize: 12, marginTop: 1 },

  cancelledBanner: { flexDirection: 'row', alignItems: 'flex-start', gap: 10, backgroundColor: 'rgba(220,53,69,.08)', borderRadius: RADIUS.lg, padding: SPACING.md, borderWidth: 1, borderColor: 'rgba(220,53,69,.2)' },
  cancelledBannerTxt: { flex: 1, color: '#dc3545', fontWeight: '600', fontSize: FONTS.sizes.sm, lineHeight: 19 },
  liveBanner:      { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: COLORS.success + '12', borderRadius: RADIUS.lg, padding: SPACING.md },
  liveBannerTxt:   { color: COLORS.success, fontWeight: '700', fontSize: FONTS.sizes.sm },
  qrNote:          { flexDirection: 'row', alignItems: 'flex-start', gap: SPACING.sm, borderRadius: RADIUS.lg, padding: SPACING.md },
  qrNoteTxt:       { flex: 1, fontSize: FONTS.sizes.sm, fontWeight: '600', lineHeight: 18 },

  notifyBtn:       { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, borderWidth: 1.5, borderColor: COLORS.primary, borderRadius: RADIUS.lg, paddingVertical: 13 },
  notifyBtnActive: { backgroundColor: COLORS.primary, borderColor: COLORS.primary },
  notifyTxt:       { color: COLORS.primary, fontWeight: '700', fontSize: FONTS.sizes.md },
  notifyTxtActive: { color: COLORS.white },
});

const ih = StyleSheet.create({
  // Exact same fixed values as the Spot detail screen — the earlier
  // adjusted offsets (and the dynamic-measurement attempt after that)
  // were solving the wrong problem. The real cause was heroBottom's
  // paddingBottom being smaller here (20) than Spot's (36) — with that
  // corrected below, Spot's original numbers work unmodified.
  dots:         { position: 'absolute', bottom: 40, right: 16, flexDirection: 'column', gap: 5 },
  dot:          { width: 3, height: 3, borderRadius: 2, backgroundColor: 'rgba(255,255,255,0.3)' },
  dotActive:    { height: 18, backgroundColor: '#e85d4f' },
  progressTrack:{ position: 'absolute', bottom: 28, left: 0, right: 0, height: 2, backgroundColor: 'rgba(255,255,255,0.1)', overflow: 'hidden' },
  progressBar:  { height: 2, backgroundColor: '#e85d4f', opacity: 0.85 },
  counterPill:  { position: 'absolute', right: 14, flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(0,0,0,0.45)', borderRadius: 999, paddingHorizontal: 9, paddingVertical: 5 },
  counterTxt:   { color: 'rgba(255,255,255,0.9)', fontSize: 11, fontWeight: '700' },
});