import React, { useEffect, useState, useCallback, useRef, memo } from 'react';
import {
  View, Text, FlatList, TextInput, TouchableOpacity,
  StyleSheet, ActivityIndicator, RefreshControl,
  ScrollView, Dimensions,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter } from 'expo-router';
import { spotsApi } from '../../../services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';

const { width: SW } = Dimensions.get('window');

// ── Facebook-style Spot Card (guide colours) ──────────────────
// memo + a shared onOpen(id): typing or filtering only redraws cards whose data changed.
const SpotCard = memo(function SpotCard({ item, onOpen }: { item: any; onOpen: (id: any) => void }) {
  return (
    <TouchableOpacity style={s.card} onPress={() => onOpen(item.id)} activeOpacity={0.92}>

      {/* Hero Image */}
      <View style={s.heroWrap}>
        {item.image_url ? (
          <Image source={{ uri: item.image_url }} style={StyleSheet.absoluteFillObject} contentFit="cover" cachePolicy="memory-disk" transition={200} recyclingKey={String(item.id)} />
        ) : (
          <LinearGradient colors={COLORS.guideGradient} style={StyleSheet.absoluteFillObject}>
            <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}>
              <Text style={{ fontSize: 56 }}>🏖️</Text>
            </View>
          </LinearGradient>
        )}
        <LinearGradient colors={['transparent', 'rgba(0,0,0,0.65)']} style={StyleSheet.absoluteFillObject} />

        {/* Badges */}
        {Number(item.average_rating) > 0 && (
          <View style={s.ratingBadge}>
            <Ionicons name="star" size={11} color="#fbbf24" />
            <Text style={s.ratingText}>{Number(item.average_rating).toFixed(1)}</Text>
          </View>
        )}
        {Number(item.entrance_fee) > 0 ? (
          <View style={s.feeBadge}>
            <Text style={s.feeText}>₱{item.entrance_fee}</Text>
          </View>
        ) : (
          <View style={[s.feeBadge, { backgroundColor: COLORS.success }]}>
            <Text style={s.feeText}>Free</Text>
          </View>
        )}

        {/* Bottom overlay: name + location */}
        <View style={s.heroBottom}>
          <Text style={s.heroName} numberOfLines={1}>{item.name}</Text>
          <View style={s.heroMeta}>
            <Ionicons name="location-outline" size={12} color="rgba(255,255,255,0.85)" />
            <Text style={s.heroLoc} numberOfLines={1}>{item.barangay ?? '—'}</Text>
          </View>
        </View>
      </View>

      {/* Card Body */}
      <View style={s.cardBody}>
        <View style={s.bodyRow}>
          {item.category && (
            <View style={s.catPill}>
              <Text style={s.catPillTxt}>
                {typeof item.category === 'object' ? item.category.name : item.category}
              </Text>
            </View>
          )}
          <View style={{ flex: 1 }} />
          <View style={s.statsRow}>
            <View style={s.statItem}>
              <Ionicons name="eye-outline" size={13} color={COLORS.textMuted} />
              <Text style={s.statTxt}>{item.total_visits ?? 0}</Text>
            </View>
            {Number(item.average_rating) > 0 && (
              <View style={s.statItem}>
                <Ionicons name="star-outline" size={13} color={COLORS.textMuted} />
                <Text style={s.statTxt}>{Number(item.average_rating).toFixed(1)}</Text>
              </View>
            )}
          </View>
        </View>

        {item.description ? (
          <Text style={s.desc} numberOfLines={2}>{item.description}</Text>
        ) : null}

        <View style={s.ctaRow}>
          <View style={s.ctaLeft}>
            <Ionicons name="compass-outline" size={14} color={COLORS.primaryDark} />
            <Text style={s.ctaTxt}>Explore this spot</Text>
          </View>
          <View style={s.ctaArrow}>
            <Ionicons name="arrow-forward" size={14} color="#fff" />
          </View>
        </View>
      </View>
    </TouchableOpacity>
  );
});

export default function GuideSpotsScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();

  const [spots, setSpots]           = useState<any[]>([]);
  const [categories, setCategories] = useState<any[]>([]);
  const [barangays, setBarangays]   = useState<{ id: number; name: string }[]>([]);
  const [search, setSearch]         = useState('');
  const [catId, setCatId]           = useState('');
  const [brgyId, setBrgyId]         = useState<number | ''>('');
  const [loading, setLoading]       = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [showBrgyPicker, setShowBrgyPicker] = useState(false);
  const [headerH, setHeaderH]       = useState(0);

  const alive = useRef(true);
  const seq   = useRef(0);
  useEffect(() => { alive.current = true; return () => { alive.current = false; }; }, []);

  // Typing in the search box waits 350 ms before asking the server.
  const [query, setQuery] = useState('');
  useEffect(() => {
    const t = setTimeout(() => setQuery(search.trim()), 350);
    return () => clearTimeout(t);
  }, [search]);

  // Only the newest request may update the screen, and a filter change keeps the current
  // list visible instead of flashing a full-screen spinner.
  const load = useCallback(async () => {
    const mine = ++seq.current;
    try {
      const res = await spotsApi.list({ search: query, category_id: catId, barangay_id: brgyId, per_page: 50 });
      if (!alive.current || mine !== seq.current) return;
      setSpots(res.data.data ?? []);
    } catch {}
    finally {
      if (alive.current && mine === seq.current) { setLoading(false); setRefreshing(false); }
    }
  }, [query, catId, brgyId]);

  useEffect(() => {
    spotsApi.categories().then(r => { if (alive.current) setCategories(r.data.data ?? r.data ?? []); }).catch(() => {});
    spotsApi.barangays().then(r => { if (alive.current) setBarangays(r.data.data ?? []); }).catch(() => {});
  }, []);

  useEffect(() => { load(); }, [load]);

  const openSpot   = useCallback((id: any) => router.push(`/(guide)/spots/${id}` as any), [router]);
  const renderItem = useCallback(({ item }: { item: any }) => <SpotCard item={item} onOpen={openSpot} />, [openSpot]);
  const onRefresh  = useCallback(() => { setRefreshing(true); load(); }, [load]);

  const hasFilter = !!catId || !!brgyId || !!search.trim();
  const brgyLabel = brgyId
    ? (barangays.find(b => b.id === brgyId)?.name ?? 'Barangay')
    : 'All Barangays';

  return (
    <View style={s.root}>

      {/* ── Header ── */}
      <LinearGradient
        colors={COLORS.guideGradient}
        style={[s.header, { paddingTop: insets.top + SPACING.sm }]}
        onLayout={e => setHeaderH(e.nativeEvent.layout.height)}
      >
        <View style={s.titleRow}>
          <View>
            <Text style={s.title}>📍 Tourist Spots</Text>
            <Text style={s.subtitle}>{spots.length} spots in Opol</Text>
          </View>
          {/* ✅ Navigates to guide map */}
          <TouchableOpacity
            style={s.navFab}
            onPress={() => router.push('/(guide)/map' as any)}
            activeOpacity={0.85}
          >
            <LinearGradient
              colors={['rgba(255,255,255,0.35)', 'rgba(255,255,255,0.15)']}
              style={s.navFabInner}
              start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }}
            >
              <Ionicons name="map" size={18} color="#fff" />
              <Text style={s.navFabTxt}>Map</Text>
            </LinearGradient>
          </TouchableOpacity>
        </View>

        {/* Search */}
        <View style={s.searchBar}>
          <Ionicons name="search-outline" size={16} color="rgba(255,255,255,0.8)" />
          <TextInput
            style={s.searchInput}
            placeholder="Search spots…"
            placeholderTextColor="rgba(255,255,255,0.55)"
            value={search}
            onChangeText={setSearch}
          />
          {search.length > 0 && (
            <TouchableOpacity onPress={() => setSearch('')}>
              <Ionicons name="close-circle" size={16} color="rgba(255,255,255,0.7)" />
            </TouchableOpacity>
          )}
        </View>

        {/* Category chips */}
        <FlatList
          horizontal
          showsHorizontalScrollIndicator={false}
          data={[{ id: 'all', name: 'All' }, ...categories]}
          keyExtractor={(_, i) => `cat-${i}`}
          contentContainerStyle={s.chipRow}
          renderItem={({ item }) => {
            const active = item.id === 'all' ? catId === '' : catId === String(item.id);
            return (
              <TouchableOpacity
                style={[s.chip, active && s.chipActive]}
                onPress={() => setCatId(item.id === 'all' ? '' : (catId === String(item.id) ? '' : String(item.id)))}
                activeOpacity={0.8}
              >
                <Text style={[s.chipTxt, active && s.chipTxtActive]}>{item.name}</Text>
              </TouchableOpacity>
            );
          }}
        />

        {/* Barangay filter */}
        <TouchableOpacity
          style={[s.brgyBtn, !!brgyId && s.brgyBtnActive]}
          onPress={() => setShowBrgyPicker(v => !v)}
          activeOpacity={0.85}
        >
          <Ionicons name="location-outline" size={14} color={brgyId ? COLORS.primaryDark : 'rgba(255,255,255,0.85)'} />
          <Text style={[s.brgyBtnTxt, !!brgyId && s.brgyBtnTxtActive]} numberOfLines={1}>{brgyLabel}</Text>
          <Ionicons name={showBrgyPicker ? 'chevron-up' : 'chevron-down'} size={13} color={brgyId ? COLORS.primaryDark : 'rgba(255,255,255,0.85)'} />
        </TouchableOpacity>

        {hasFilter && (
          <View style={s.activeBar}>
            <Text style={s.activeTxt}>
              <Text style={{ fontWeight: '800' }}>{spots.length}</Text> result{spots.length !== 1 ? 's' : ''}
              {brgyId ? ` · ${barangays.find(b => b.id === brgyId)?.name ?? ''}` : ''}
              {catId ? ` · ${categories.find(c => String(c.id) === catId)?.name ?? ''}` : ''}
            </Text>
            <TouchableOpacity onPress={() => { setCatId(''); setBrgyId(''); setSearch(''); }}>
              <Text style={s.clearTxt}>Clear all</Text>
            </TouchableOpacity>
          </View>
        )}
      </LinearGradient>

      {/* ── Barangay Dropdown ── */}
      {showBrgyPicker && (
        <>
          <TouchableOpacity style={s.dropBackdrop} activeOpacity={1} onPress={() => setShowBrgyPicker(false)} />
          <View style={[s.dropList, { top: headerH }]}>
            <ScrollView style={{ maxHeight: 260 }} showsVerticalScrollIndicator={false}>
              {[{ id: '' as any, name: 'All Barangays' }, ...barangays].map(b => {
                const isActive = b.id === brgyId;
                return (
                  <TouchableOpacity
                    key={String(b.id)}
                    style={[s.dropRow, isActive && s.dropRowActive]}
                    onPress={() => { setBrgyId(b.id === '' ? '' : b.id); setShowBrgyPicker(false); }}
                    activeOpacity={0.75}
                  >
                    <View style={[s.dropDot, { backgroundColor: isActive ? COLORS.primaryDark : COLORS.border }]} />
                    <Text style={[s.dropTxt, isActive && s.dropTxtActive]}>{b.name}</Text>
                    {isActive && <Ionicons name="checkmark-circle" size={16} color={COLORS.primaryDark} />}
                  </TouchableOpacity>
                );
              })}
            </ScrollView>
          </View>
        </>
      )}

      {/* ── Feed ── */}
      {loading ? (
        <View style={s.center}>
          <ActivityIndicator size="large" color={COLORS.primaryDark} />
        </View>
      ) : (
        <FlatList
          data={spots}
          keyExtractor={i => String(i.id)}
          renderItem={renderItem}
          initialNumToRender={4}
          maxToRenderPerBatch={4}
          windowSize={7}
          removeClippedSubviews
          keyboardShouldPersistTaps="handled"
          contentContainerStyle={s.list}
          showsVerticalScrollIndicator={false}
          refreshControl={
            <RefreshControl
              refreshing={refreshing}
              onRefresh={onRefresh}
              tintColor={COLORS.primaryDark}
            />
          }
          ListEmptyComponent={
            <View style={s.empty}>
              <Text style={{ fontSize: 56 }}>🔍</Text>
              <Text style={s.emptyTitle}>No spots found</Text>
              <Text style={s.emptySub}>Try different filters</Text>
              {hasFilter && (
                <TouchableOpacity style={s.clearBtn} onPress={() => { setCatId(''); setBrgyId(''); setSearch(''); }}>
                  <Text style={s.clearBtnTxt}>Clear filters</Text>
                </TouchableOpacity>
              )}
            </View>
          }
        />
      )}
    </View>
  );
}

const s = StyleSheet.create({
  root:             { flex: 1, backgroundColor: '#f0f2f5' },
  center:           { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:           { paddingHorizontal: SPACING.md, paddingBottom: SPACING.sm },
  titleRow:         { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: SPACING.sm },
  title:            { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.xxl },
  subtitle:         { color: 'rgba(255,255,255,0.7)', fontSize: FONTS.sizes.xs, marginTop: 2 },
  navFab:           { borderRadius: RADIUS.xl, overflow: 'hidden', borderWidth: 1.5, borderColor: 'rgba(255,255,255,0.4)' },
  navFabInner:      { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: SPACING.md, paddingVertical: 9 },
  navFabTxt:        { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.sm },
  searchBar:        { flexDirection: 'row', alignItems: 'center', backgroundColor: 'rgba(255,255,255,0.18)', borderRadius: RADIUS.lg, paddingHorizontal: SPACING.md, paddingVertical: 10, gap: SPACING.sm, marginBottom: SPACING.sm, borderWidth: 1, borderColor: 'rgba(255,255,255,0.25)' },
  searchInput:      { flex: 1, fontSize: FONTS.sizes.sm, color: '#fff', paddingVertical: 0 },
  chipRow:          { gap: 6, paddingRight: SPACING.sm, marginBottom: SPACING.sm },
  chip:             { paddingHorizontal: 12, paddingVertical: 6, borderRadius: RADIUS.full, backgroundColor: 'rgba(255,255,255,0.18)', borderWidth: 1, borderColor: 'rgba(255,255,255,0.25)' },
  chipActive:       { backgroundColor: '#fff', borderColor: '#fff' },
  chipTxt:          { fontSize: FONTS.sizes.xs, color: 'rgba(255,255,255,0.85)', fontWeight: '600' },
  chipTxtActive:    { color: COLORS.primaryDark, fontWeight: '800' },
  brgyBtn:          { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: 'rgba(255,255,255,0.18)', borderRadius: RADIUS.lg, paddingHorizontal: SPACING.md, paddingVertical: 9, borderWidth: 1, borderColor: 'rgba(255,255,255,0.25)', marginBottom: SPACING.xs },
  brgyBtnActive:    { backgroundColor: '#fff', borderColor: COLORS.primaryDark },
  brgyBtnTxt:       { flex: 1, fontSize: FONTS.sizes.sm, fontWeight: '600', color: 'rgba(255,255,255,0.9)' },
  brgyBtnTxtActive: { color: COLORS.primaryDark },
  activeBar:        { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', backgroundColor: 'rgba(255,255,255,0.15)', borderRadius: RADIUS.md, paddingHorizontal: SPACING.sm, paddingVertical: 5, marginTop: SPACING.xs },
  activeTxt:        { color: 'rgba(255,255,255,0.9)', fontSize: FONTS.sizes.xs },
  clearTxt:         { color: '#fff', fontSize: FONTS.sizes.xs, fontWeight: '700', textDecorationLine: 'underline' },
  dropBackdrop:     { ...StyleSheet.absoluteFillObject, zIndex: 50 },
  dropList:         { position: 'absolute', left: SPACING.md, right: SPACING.md, backgroundColor: '#fff', borderRadius: RADIUS.lg, zIndex: 100, ...SHADOW, overflow: 'hidden' },
  dropRow:          { flexDirection: 'row', alignItems: 'center', paddingHorizontal: SPACING.md, paddingVertical: 13, borderBottomWidth: 1, borderBottomColor: COLORS.border, gap: SPACING.sm },
  dropRowActive:    { backgroundColor: COLORS.primaryDark + '0D' },
  dropDot:          { width: 8, height: 8, borderRadius: 4 },
  dropTxt:          { flex: 1, fontSize: FONTS.sizes.sm, color: COLORS.text },
  dropTxtActive:    { fontWeight: '700', color: COLORS.primaryDark },
  list:             { paddingVertical: SPACING.sm, paddingBottom: 100, gap: 10 },
  card:             { backgroundColor: '#fff', borderRadius: RADIUS.xl, overflow: 'hidden', marginHorizontal: SPACING.sm, ...SHADOW },
  heroWrap:         { width: '100%', height: SW * 0.58, backgroundColor: COLORS.primaryDark + '15', justifyContent: 'center', alignItems: 'center' },
  heroBottom:       { position: 'absolute', bottom: 0, left: 0, right: 0, padding: 14 },
  heroName:         { fontSize: 20, fontWeight: '800', color: '#fff', marginBottom: 4, textShadowColor: 'rgba(0,0,0,0.4)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 4 },
  heroMeta:         { flexDirection: 'row', alignItems: 'center', gap: 4 },
  heroLoc:          { color: 'rgba(255,255,255,0.85)', fontSize: 12, fontWeight: '500' },
  ratingBadge:      { position: 'absolute', top: 12, right: 12, flexDirection: 'row', alignItems: 'center', gap: 3, backgroundColor: 'rgba(0,0,0,0.55)', borderRadius: RADIUS.full, paddingHorizontal: 8, paddingVertical: 4 },
  ratingText:       { color: '#fff', fontSize: 11, fontWeight: '700' },
  feeBadge:         { position: 'absolute', top: 12, left: 12, backgroundColor: COLORS.primaryDark, borderRadius: RADIUS.full, paddingHorizontal: 9, paddingVertical: 4 },
  feeText:          { color: '#fff', fontSize: 11, fontWeight: '700' },
  cardBody:         { padding: 14 },
  bodyRow:          { flexDirection: 'row', alignItems: 'center', marginBottom: 8 },
  catPill:          { backgroundColor: COLORS.primaryDark + '15', borderRadius: RADIUS.full, paddingHorizontal: 10, paddingVertical: 4 },
  catPillTxt:       { color: COLORS.primaryDark, fontSize: 11, fontWeight: '700' },
  statsRow:         { flexDirection: 'row', alignItems: 'center', gap: 12 },
  statItem:         { flexDirection: 'row', alignItems: 'center', gap: 4 },
  statTxt:          { color: COLORS.textMuted, fontSize: 12, fontWeight: '600' },
  desc:             { fontSize: 13, color: COLORS.textMuted, lineHeight: 19, marginBottom: 12 },
  ctaRow:           { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', borderTopWidth: 1, borderTopColor: COLORS.border, paddingTop: 10, marginTop: 4 },
  ctaLeft:          { flexDirection: 'row', alignItems: 'center', gap: 6 },
  ctaTxt:           { color: COLORS.primaryDark, fontWeight: '700', fontSize: 13 },
  ctaArrow:         { width: 28, height: 28, borderRadius: 14, backgroundColor: COLORS.primaryDark, justifyContent: 'center', alignItems: 'center' },
  empty:            { alignItems: 'center', paddingTop: SPACING.xxl, gap: SPACING.sm },
  emptyTitle:       { fontSize: FONTS.sizes.xl, fontWeight: '700', color: COLORS.text },
  emptySub:         { color: COLORS.textMuted, fontSize: FONTS.sizes.sm },
  clearBtn:         { marginTop: SPACING.sm, backgroundColor: COLORS.primaryDark, borderRadius: RADIUS.full, paddingHorizontal: SPACING.lg, paddingVertical: SPACING.sm },
  clearBtnTxt:      { color: '#fff', fontWeight: '700', fontSize: FONTS.sizes.sm },
});