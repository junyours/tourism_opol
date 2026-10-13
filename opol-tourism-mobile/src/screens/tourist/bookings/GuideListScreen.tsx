import React, { useState, useEffect, useCallback, useMemo, memo } from 'react';
import {
  View, Text, FlatList, TouchableOpacity, StyleSheet,
  ActivityIndicator, RefreshControl, TextInput, Modal,
} from 'react-native';
import { Image } from 'expo-image';
import { Ionicons } from '@expo/vector-icons';
import { LinearGradient } from 'expo-linear-gradient';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router } from 'expo-router';
import { bookingApi, BASE_URL } from '../../../services/api';
import { T, formatPeso } from './bookingShared';
import GuideDetailModal from './GuideDetailModal';

// Same per-file storageUrl() pattern used elsewhere (PackageBookingScreen,
// GuideDetailModal, CustomBookingScreen) — guide avatars come back with
// '/storage/' already baked into the path.
const STORAGE_BASE = BASE_URL.replace(/\/api\/?$/, '') + '/storage/';
function storageUrl(path?: string | null): string | null {
  if (!path) return null;
  if (path.startsWith('http://') || path.startsWith('https://')) return path;
  const cleanPath = path.replace(/^\/?storage\//, '');
  return STORAGE_BASE + cleanPath;
}

const Initials = memo(function Initials({ name, size = 52 }: { name: string; size?: number }) {
  const initials = name.split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase();
  return (
    <View style={{ width: size, height: size, borderRadius: size / 2, backgroundColor: T.teal, justifyContent: 'center', alignItems: 'center' }}>
      <Text style={{ color: T.white, fontWeight: '800', fontSize: size * 0.36 }}>{initials}</Text>
    </View>
  );
});

// One guide row — memoised so typing in search doesn't redraw every card.
const GuideCard = memo(function GuideCard({ g, onPress }: { g: any; onPress: (g: any) => void }) {
  const avatarUri = storageUrl(g.avatar_url);
  return (
    <TouchableOpacity style={s.card} onPress={() => onPress(g)} activeOpacity={0.85}>
      {avatarUri
        ? <Image source={{ uri: avatarUri }} style={s.avatarImg} contentFit="cover" cachePolicy="memory-disk" recyclingKey={String(g.id)} transition={200} />
        : <Initials name={g.full_name ?? ''} size={52} />
      }
      <View style={{ flex: 1 }}>
        <Text style={s.name} numberOfLines={1}>{g.full_name}</Text>
        {g.avg_rating ? (
          <View style={s.ratingRow}>
            <Ionicons name="star" size={12} color="#fbbf24" />
            <Text style={s.ratingTxt}>{Number(g.avg_rating).toFixed(1)} · {g.total_tours ?? 0} tours</Text>
          </View>
        ) : (
          <Text style={s.ratingTxt}>No ratings yet</Text>
        )}
        <Text style={s.rate}>{formatPeso(g.guide_rate ?? 0)}/hr</Text>
      </View>
      <Ionicons name="chevron-forward" size={18} color={T.ink3} />
    </TouchableOpacity>
  );
});

// ── Meet the Guides ───────────────────────────────
// Standalone guide directory — browsable independent of any active
// booking flow. Reached from the Bookings tab's guide-icon button.
// Tapping a guide opens the same shared GuideDetailModal used mid-
// booking, but in 'booknow' mode: the button says "Book Now" and
// navigates onward (booking-type picker → booking flow with this guide
// pre-selected) instead of just setting local state like the
// mid-booking 'preview' mode does.
export default function GuideListScreen() {
  const insets = useSafeAreaInsets();
  const [guides, setGuides]     = useState<any[]>([]);
  const [loading, setLoading]   = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [search, setSearch]     = useState('');
  const [previewGuide, setPreviewGuide] = useState<any>(null);
  // Guide chosen via "Book Now" — kept separate from previewGuide so the
  // detail modal can close while the booking-type sheet takes over,
  // without losing track of which guide was actually selected.
  const [bookingGuide, setBookingGuide] = useState<any>(null);

  const load = useCallback(async () => {
    try {
      const res = await bookingApi.guides();
      setGuides(res.data?.data ?? []);
    } catch (e) {
      console.warn('GuideList load error', e);
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => { load(); }, [load]);

  // Debounced so filtering + sorting doesn't run on every keystroke.
  const [query, setQuery] = useState('');
  useEffect(() => {
    const t = setTimeout(() => setQuery(search.trim().toLowerCase()), 200);
    return () => clearTimeout(t);
  }, [search]);

  const filtered = useMemo(() => {
    const list = query ? guides.filter(g => g.full_name?.toLowerCase().includes(query)) : guides.slice();
    return list.sort((a, b) => (b.avg_rating ?? 0) - (a.avg_rating ?? 0));
  }, [guides, query]);

  const onRefresh = useCallback(() => { setRefreshing(true); load(); }, [load]);
  const keyExtractor = useCallback((g: any) => g.id, []);
  const renderItem = useCallback(({ item }: { item: any }) => <GuideCard g={item} onPress={setPreviewGuide} />, []);

  if (loading) {
    return (
      <View style={s.center}>
        <ActivityIndicator size="large" color={T.coral} />
      </View>
    );
  }

  return (
    <View style={s.root}>
      <LinearGradient colors={['#7a1a1a', '#c73e2f']} style={[s.header, { paddingTop: insets.top + 12 }]}>
        <View style={s.headerRow}>
          <TouchableOpacity onPress={() => router.back()} style={s.backBtn}>
            <Ionicons name="arrow-back" size={22} color={T.white} />
          </TouchableOpacity>
          <Text style={s.headerTitle}>Meet the Guides</Text>
          <View style={{ width: 36 }} />
        </View>
        <View style={s.searchWrap}>
          <Ionicons name="search-outline" size={15} color="rgba(255,255,255,0.7)" />
          <TextInput
            style={s.searchInput}
            placeholder="Search guides..."
            placeholderTextColor="rgba(255,255,255,0.55)"
            value={search}
            onChangeText={setSearch}
          />
          {search.length > 0 && (
            <TouchableOpacity onPress={() => setSearch('')}>
              <Ionicons name="close-circle" size={15} color="rgba(255,255,255,0.7)" />
            </TouchableOpacity>
          )}
        </View>
      </LinearGradient>

      <FlatList
        data={filtered}
        keyExtractor={keyExtractor}
        contentContainerStyle={s.list}
        showsVerticalScrollIndicator={false}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={T.coral} />
        }
        ListEmptyComponent={
          <View style={s.empty}>
            <Ionicons name={search ? 'search-outline' : 'people-outline'} size={44} color={T.ink3} />
            <Text style={s.emptyTitle}>{search ? 'No guides match your search' : 'No guides available'}</Text>
          </View>
        }
        renderItem={renderItem}
        initialNumToRender={8}
        maxToRenderPerBatch={8}
        windowSize={7}
        removeClippedSubviews
        keyboardShouldPersistTaps="handled"
      />

      {/* Shared modal, in 'booknow' mode — button says "Book Now". Closes
          this preview and opens the booking-type sheet below with the
          guide carried over, rather than just setting local state like
          the mid-booking 'preview' mode does. */}
      <GuideDetailModal
        previewGuide={previewGuide}
        mode="booknow"
        onClose={() => setPreviewGuide(null)}
        onConfirm={(guide) => {
          setPreviewGuide(null);
          setBookingGuide(guide);
        }}
      />

      {/* Booking-type picker — only Package is wired up to actually carry
          the pre-selected guide through right now. Custom and Service
          Only are shown as "Coming Soon" rather than let someone start a
          flow that still has known, unfixed submission issues. */}
      <Modal visible={!!bookingGuide} transparent animationType="slide" onRequestClose={() => setBookingGuide(null)}>
        <View style={bt.overlay}>
          <TouchableOpacity style={bt.backdrop} activeOpacity={1} onPress={() => setBookingGuide(null)} />
          <View style={bt.sheet}>
            <View style={bt.handle} />
            <Text style={bt.title}>Book {bookingGuide?.full_name}</Text>
            <Text style={bt.sub}>Choose a booking type to get started</Text>

            <TouchableOpacity
              style={bt.typeCard}
              activeOpacity={0.85}
              onPress={() => {
                const guideId = bookingGuide.id;
                setBookingGuide(null);
                router.push({
                  pathname: '/(tourist)/bookings/PackageBookingScreen',
                  // FIX: guideRequestId was missing entirely — PackageBookingScreen's
                  // pre-selection effect requires BOTH params to proceed
                  // (guideRequestId is used the same way bookingRequestId
                  // already is, for the package pre-selection: a unique
                  // value per navigation so the effect can tell "this is a
                  // fresh request" apart from "I already handled this one").
                  // Without it, that effect's guard clause returned
                  // immediately every time, so the guide never actually got
                  // pre-selected.
                  params: { preselectedGuideId: guideId, guideRequestId: `${guideId}-${Date.now()}` },
                } as any);
              }}
            >
              <View style={[bt.typeIcon, { backgroundColor: T.coral + '18' }]}>
                <Ionicons name="map-outline" size={22} color={T.coral} />
              </View>
              <View style={{ flex: 1 }}>
                <Text style={bt.typeTitle}>Package Booking</Text>
                <Text style={bt.typeDesc}>Choose a ready-made tour package with this guide.</Text>
              </View>
              <Ionicons name="chevron-forward" size={18} color={T.ink3} />
            </TouchableOpacity>

            {[
              { title: 'Custom Booking', desc: 'Build your own tour with this guide.', icon: 'create-outline' },
              { title: 'Services Only', desc: 'Book a standalone local service.', icon: 'construct-outline' },
            ].map(item => (
              <View key={item.title} style={[bt.typeCard, bt.typeCardDisabled]}>
                <View style={[bt.typeIcon, { backgroundColor: T.ink3 + '18' }]}>
                  <Ionicons name={item.icon as any} size={22} color={T.ink3} />
                </View>
                <View style={{ flex: 1 }}>
                  <Text style={[bt.typeTitle, { color: T.ink3 }]}>{item.title}</Text>
                  <Text style={bt.typeDesc}>{item.desc}</Text>
                </View>
                <View style={bt.comingSoonPill}>
                  <Text style={bt.comingSoonTxt}>Coming Soon</Text>
                </View>
              </View>
            ))}

            <TouchableOpacity style={bt.cancelBtn} onPress={() => setBookingGuide(null)}>
              <Text style={bt.cancelTxt}>Cancel</Text>
            </TouchableOpacity>
          </View>
        </View>
      </Modal>
    </View>
  );
}

const s = StyleSheet.create({
  root:        { flex: 1, backgroundColor: T.bg },
  center:      { flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: T.bg },
  header:      { paddingHorizontal: 16, paddingBottom: 16 },
  headerRow:   { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 14 },
  headerTitle: { color: T.white, fontWeight: '800', fontSize: 17 },
  backBtn:     { width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },
  searchWrap:  { flexDirection: 'row', alignItems: 'center', gap: 7, backgroundColor: 'rgba(255,255,255,0.15)', borderRadius: 10, paddingHorizontal: 11, paddingVertical: 7 },
  searchInput: { flex: 1, color: T.white, fontSize: 13 },
  list:        { padding: 16, gap: 10 },
  empty:       { alignItems: 'center', paddingTop: 60, gap: 8 },
  emptyTitle:  { fontSize: 15, fontWeight: '600', color: T.ink3 },
  card:        { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: T.white, borderRadius: 14, padding: 12, borderWidth: 1, borderColor: T.border },
  avatarImg:   { width: 52, height: 52, borderRadius: 26 },
  name:        { fontSize: 15, fontWeight: '700', color: T.ink },
  ratingRow:   { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 2 },
  ratingTxt:   { fontSize: 12, color: T.ink3 },
  rate:        { fontSize: 12, fontWeight: '700', color: T.coral, marginTop: 3 },
});

const bt = StyleSheet.create({
  overlay:      { flex: 1, justifyContent: 'flex-end' },
  backdrop:     { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(0,0,0,0.45)' },
  sheet:        { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, paddingHorizontal: 20, paddingTop: 12, paddingBottom: 36 },
  handle:       { width: 40, height: 4, borderRadius: 2, backgroundColor: T.border, alignSelf: 'center', marginBottom: 12 },
  title:        { fontSize: 19, fontWeight: '800', color: T.ink, textAlign: 'center' },
  sub:          { fontSize: 13, color: T.ink3, textAlign: 'center', marginTop: 4, marginBottom: 18 },
  typeCard:     { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: T.sand, borderRadius: 16, padding: 14, marginBottom: 10 },
  typeCardDisabled: { opacity: 0.6 },
  typeIcon:     { width: 48, height: 48, borderRadius: 13, justifyContent: 'center', alignItems: 'center' },
  typeTitle:    { fontSize: 15, fontWeight: '800', color: T.ink, marginBottom: 2 },
  typeDesc:     { fontSize: 12, color: T.ink3, lineHeight: 17 },
  comingSoonPill: { backgroundColor: '#fef3c7', borderRadius: 8, paddingHorizontal: 8, paddingVertical: 4 },
  comingSoonTxt:  { fontSize: 10, fontWeight: '800', color: '#92610a' },
  cancelBtn:    { alignItems: 'center', paddingVertical: 14, marginTop: 4 },
  cancelTxt:    { fontSize: 14, fontWeight: '600', color: T.ink3 },
});