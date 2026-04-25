import React, { useEffect, useState, useRef, useCallback } from 'react';
import {
  View, Text, StyleSheet, ActivityIndicator, TouchableOpacity,
  ScrollView, Linking, TextInput, FlatList, Animated,
  Dimensions, Image,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter } from 'expo-router';
import { spotsApi } from '../../../services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';

const { width: SW, height: SH } = Dimensions.get('window');
const BOUNDS = { minLat: 8.46, maxLat: 8.56, minLng: 124.52, maxLng: 124.61 };

interface MapItem {
  id: string; name: string;
  barangay?: string; latitude?: number; longitude?: number;
  image_url?: string; description?: string;
  entrance_fee?: number; contact_phone?: string;
  average_rating?: number;
  category?: { name: string };
}

// ─────────────────────────────────────────────────────────────
// Map Placeholder
// ─────────────────────────────────────────────────────────────
function MapPlaceholder({ items, selected, onPin }: {
  items: MapItem[]; selected: MapItem | null; onPin: (i: MapItem) => void;
}) {
  const toXY = (lat: number, lng: number) => ({
    x: ((lng - BOUNDS.minLng) / (BOUNDS.maxLng - BOUNDS.minLng)) * (SW - 32),
    y: ((BOUNDS.maxLat - lat) / (BOUNDS.maxLat - BOUNDS.minLat)) * (SH * 0.5),
  });

  return (
    <View style={mp.wrap}>
      {Array.from({ length: 7 }).map((_, i) => (
        <View key={`h${i}`} style={[mp.line, { top: `${i * 16.6}%`, left: 0, right: 0, height: 1 }]} />
      ))}
      {Array.from({ length: 6 }).map((_, i) => (
        <View key={`v${i}`} style={[mp.line, { left: `${i * 20}%`, top: 0, bottom: 0, width: 1 }]} />
      ))}
      <View style={mp.label}>
        <Text style={mp.labelText}>📍 Opol, Misamis Oriental</Text>
        <Text style={mp.labelNote}>Mapbox integration coming soon</Text>
      </View>
      {items.map(item => {
        if (!item.latitude || !item.longitude) return null;
        const p = toXY(item.latitude, item.longitude);
        const isSel = selected?.id === item.id;
        return (
          <TouchableOpacity
            key={item.id}
            style={[mp.pin, { left: p.x - 18, top: p.y - 42, zIndex: isSel ? 99 : 2 }]}
            onPress={() => onPin(item)}
            activeOpacity={0.75}
          >
            <View style={[mp.bubble, {
              backgroundColor: COLORS.primaryDark,
              width: isSel ? 38 : 32,
              height: isSel ? 38 : 32,
              borderRadius: isSel ? 19 : 16,
            }]}>
              <Text style={{ fontSize: isSel ? 16 : 13 }}>🏖️</Text>
            </View>
            <View style={[mp.tail, { borderTopColor: COLORS.primaryDark }]} />
            {isSel && (
              <View style={[mp.nameTag, { backgroundColor: COLORS.primaryDark }]}>
                <Text style={mp.nameTagText} numberOfLines={1}>{item.name}</Text>
              </View>
            )}
          </TouchableOpacity>
        );
      })}
    </View>
  );
}

// ─────────────────────────────────────────────────────────────
// Main Screen
// ─────────────────────────────────────────────────────────────
export default function GuideMapScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();

  const [allItems, setAllItems]         = useState<MapItem[]>([]);
  const [filtered, setFiltered]         = useState<MapItem[]>([]);
  const [barangays, setBarangays]       = useState<string[]>([]);
  const [loading, setLoading]           = useState(true);
  const [selectedItem, setSelectedItem] = useState<MapItem | null>(null);
  const [showPopup, setShowPopup]       = useState(false);
  const [showList, setShowList]         = useState(false);
  const [showBarangayPicker, setShowBarangayPicker] = useState(false);
  const [headerHeight, setHeaderHeight] = useState(0);
  const [barangayFilter, setBarangayFilter] = useState('all');
  const [search, setSearch]             = useState('');

  const popupAnim = useRef(new Animated.Value(0)).current;

  useEffect(() => {
    (async () => {
      try {
        const sR = await spotsApi.list({ per_page: 200 });
        const spots = sR.data.data ?? [];
        setAllItems(spots);
        setFiltered(spots);
      } catch (e) {
        console.warn('Guide map load error', e);
      }
      try {
        const bRes = await spotsApi.barangays();
        const bList: { id: number; name: string }[] = bRes.data?.data ?? [];
        if (bList.length > 0) setBarangays(bList.map(b => b.name).sort());
      } catch (e) {
        console.warn('Barangay load error', e);
      }
      setLoading(false);
    })();
  }, []);

  useEffect(() => {
    let r = allItems;
    if (barangayFilter !== 'all') r = r.filter(i => i.barangay === barangayFilter);
    if (search.trim())            r = r.filter(i => i.name.toLowerCase().includes(search.toLowerCase()));
    setFiltered(r);
  }, [barangayFilter, search, allItems]);

  const openPopup = useCallback((item: MapItem) => {
    setSelectedItem(item);
    setShowPopup(true);
    Animated.spring(popupAnim, { toValue: 1, useNativeDriver: true, tension: 80, friction: 10 }).start();
  }, [popupAnim]);

  const closePopup = useCallback(() => {
    Animated.timing(popupAnim, { toValue: 0, duration: 180, useNativeDriver: true }).start(() => {
      setShowPopup(false); setSelectedItem(null);
    });
  }, [popupAnim]);

  const openDirections = (item: MapItem) => {
    if (!item.latitude || !item.longitude) return;
    Linking.openURL(`https://maps.google.com/?daddr=${item.latitude},${item.longitude}`);
  };

  const hasFilter = barangayFilter !== 'all' || !!search.trim();
  const resetFilters = () => { setBarangayFilter('all'); setSearch(''); };

  if (loading) return (
    <View style={s.center}>
      <ActivityIndicator size="large" color={COLORS.primaryDark} />
      <Text style={s.loadTxt}>Loading map…</Text>
    </View>
  );

  return (
    <View style={s.root}>

      {/* ── Header ── */}
      <LinearGradient
        colors={COLORS.guideGradient}
        style={[s.header, { paddingTop: insets.top + 6 }]}
        onLayout={e => setHeaderHeight(e.nativeEvent.layout.height)}
      >
        <View style={s.hRow}>
          <View>
            <Text style={s.hTitle}>🗺️ Spots Map</Text>
            <Text style={s.hSub}>{allItems.length} spots in Opol</Text>
          </View>

          {/* Spots List button */}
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
              <Ionicons name="list" size={18} color="#fff" />
              <Text style={s.navFabTxt}>Spots</Text>
            </LinearGradient>
          </TouchableOpacity>
        </View>

        {/* Search + list toggle */}
        <View style={s.searchRow}>
          <Ionicons name="search-outline" size={15} color={COLORS.textMuted} />
          <TextInput
            style={s.searchInput}
            placeholder="Search by name…"
            placeholderTextColor={COLORS.textMuted}
            value={search}
            onChangeText={setSearch}
          />
          {search ? (
            <TouchableOpacity onPress={() => setSearch('')}>
              <Ionicons name="close-circle" size={15} color={COLORS.textMuted} />
            </TouchableOpacity>
          ) : null}
          <TouchableOpacity style={s.listToggle} onPress={() => setShowList(v => !v)}>
            <Ionicons name={showList ? 'map-outline' : 'list-outline'} size={17} color={COLORS.primaryDark} />
          </TouchableOpacity>
        </View>

        {/* Barangay dropdown button */}
        <TouchableOpacity
          style={[s.barangayBtn, barangayFilter !== 'all' && s.barangayBtnActive]}
          onPress={() => setShowBarangayPicker(v => !v)}
          activeOpacity={0.85}
        >
          <Ionicons name="location-outline" size={14} color={barangayFilter !== 'all' ? COLORS.primaryDark : 'rgba(255,255,255,0.8)'} />
          <Text style={[s.barangayBtnTxt, barangayFilter !== 'all' && s.barangayBtnTxtActive]} numberOfLines={1}>
            {barangayFilter === 'all' ? 'All Barangays' : barangayFilter}
          </Text>
          <Ionicons
            name={showBarangayPicker ? 'chevron-up' : 'chevron-down'}
            size={13}
            color={barangayFilter !== 'all' ? COLORS.primaryDark : 'rgba(255,255,255,0.8)'}
          />
        </TouchableOpacity>

        {/* Active filter bar */}
        {hasFilter && (
          <View style={s.activeBar}>
            <Text style={s.activeTxt}>
              Showing <Text style={s.activeCount}>{filtered.length}</Text> spot{filtered.length !== 1 ? 's' : ''}
              {barangayFilter !== 'all' ? ` in ${barangayFilter}` : ''}
            </Text>
            <TouchableOpacity onPress={resetFilters} style={s.resetBtn}>
              <Ionicons name="close" size={11} color="#fff" />
              <Text style={s.resetTxt}>Clear</Text>
            </TouchableOpacity>
          </View>
        )}
      </LinearGradient>

      {/* ── Barangay dropdown ── */}
      {showBarangayPicker && (
        <>
          <TouchableOpacity style={s.dropdownBackdrop} activeOpacity={1} onPress={() => setShowBarangayPicker(false)} />
          <View style={[s.dropdownList, { top: headerHeight }]}>
            <ScrollView style={{ maxHeight: 260 }} showsVerticalScrollIndicator={false}>
              {['all', ...barangays].map(b => {
                const isActive = b === barangayFilter;
                return (
                  <TouchableOpacity
                    key={b}
                    style={[s.dropdownRow, isActive && s.dropdownRowActive]}
                    onPress={() => { setBarangayFilter(b); setShowBarangayPicker(false); }}
                    activeOpacity={0.75}
                  >
                    <Text style={[s.dropdownRowTxt, isActive && s.dropdownRowTxtActive]}>
                      {b === 'all' ? 'All Barangays' : b}
                    </Text>
                    {isActive && <Ionicons name="checkmark-circle" size={16} color="#fff" />}
                  </TouchableOpacity>
                );
              })}
            </ScrollView>
          </View>
        </>
      )}

      {/* ── Map / List ── */}
      {showList ? (
        <FlatList
          data={filtered}
          keyExtractor={i => String(i.id)}
          contentContainerStyle={s.listWrap}
          ListEmptyComponent={
            <View style={s.emptyWrap}>
              <Text style={{ fontSize: 40 }}>🔍</Text>
              <Text style={s.emptyTxt}>No spots found.</Text>
              {hasFilter && <TouchableOpacity onPress={resetFilters}><Text style={s.emptyLink}>Clear filters</Text></TouchableOpacity>}
            </View>
          }
          renderItem={({ item }) => (
            <TouchableOpacity style={s.listCard} onPress={() => openPopup(item)} activeOpacity={0.9}>
              <View style={[s.listIconBox, { backgroundColor: COLORS.primaryDark + '18' }]}>
                <Text style={{ fontSize: 22 }}>🏖️</Text>
              </View>
              <View style={{ flex: 1 }}>
                <Text style={s.listName} numberOfLines={1}>{item.name}</Text>
                <View style={s.listMetaRow}>
                  <Ionicons name="location-outline" size={11} color={COLORS.textMuted} />
                  <Text style={s.listMeta}>{item.barangay ?? '—'}</Text>
                </View>
              </View>
              {item.latitude && (
                <TouchableOpacity style={s.navBtn} onPress={() => openDirections(item)}>
                  <Ionicons name="navigate" size={15} color={COLORS.primaryDark} />
                </TouchableOpacity>
              )}
            </TouchableOpacity>
          )}
        />
      ) : (
        <View style={{ flex: 1 }}>
          <MapPlaceholder items={filtered} selected={selectedItem} onPin={openPopup} />
          <View style={s.countBadge}>
            <Text style={s.countTxt}>{filtered.length} pins</Text>
          </View>
        </View>
      )}

      {/* ── Detail Popup ── */}
      {showPopup && selectedItem && (
        <TouchableOpacity style={s.overlay} activeOpacity={1} onPress={closePopup}>
          <Animated.View style={[s.popup, {
            transform: [{ translateY: popupAnim.interpolate({ inputRange: [0, 1], outputRange: [320, 0] }) }],
            opacity: popupAnim,
          }]}>
            <TouchableOpacity activeOpacity={1}>
              <View style={s.popupHandle} />
              {selectedItem.image_url
                ? <Image source={{ uri: selectedItem.image_url }} style={s.popupImg} resizeMode="cover" />
                : <LinearGradient colors={COLORS.guideGradient} style={s.popupImgFallback}>
                    <Text style={{ fontSize: 44 }}>🏖️</Text>
                  </LinearGradient>
              }
              <View style={s.popupBody}>
                <Text style={s.popupName}>{selectedItem.name}</Text>
                <View style={s.popupMetaRow}>
                  {selectedItem.barangay && (
                    <View style={s.popupMetaItem}>
                      <Ionicons name="location-outline" size={13} color={COLORS.textMuted} />
                      <Text style={s.popupMetaTxt}>{selectedItem.barangay}</Text>
                    </View>
                  )}
                  {(selectedItem.average_rating ?? 0) > 0 && (
                    <View style={s.popupMetaItem}>
                      <Ionicons name="star" size={13} color="#fbbf24" />
                      <Text style={s.popupMetaTxt}>{Number(selectedItem.average_rating).toFixed(1)}</Text>
                    </View>
                  )}
                </View>
                {selectedItem.description
                  ? <Text style={s.popupDesc} numberOfLines={2}>{selectedItem.description}</Text>
                  : null
                }
                {(selectedItem.entrance_fee ?? 0) > 0 && (
                  <Text style={s.popupPrice}>₱{selectedItem.entrance_fee} entrance</Text>
                )}
                <View style={s.popupActions}>
                  {selectedItem.latitude && (
                    <TouchableOpacity style={s.outlineBtn} onPress={() => openDirections(selectedItem)}>
                      <Ionicons name="navigate-outline" size={16} color={COLORS.primaryDark} />
                      <Text style={s.outlineBtnTxt}>Directions</Text>
                    </TouchableOpacity>
                  )}
                  {selectedItem.contact_phone && (
                    <TouchableOpacity
                      style={[s.outlineBtn, { borderColor: COLORS.success + '60' }]}
                      onPress={() => Linking.openURL(`tel:${selectedItem.contact_phone}`)}
                    >
                      <Ionicons name="call-outline" size={16} color={COLORS.success} />
                      <Text style={[s.outlineBtnTxt, { color: COLORS.success }]}>Call</Text>
                    </TouchableOpacity>
                  )}
                  <TouchableOpacity
                    style={s.primaryBtn}
                    onPress={() => { closePopup(); router.push(`/(guide)/spots/${selectedItem.id}` as any); }}
                  >
                    <LinearGradient colors={COLORS.guideGradient} style={s.primaryBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                      <Text style={s.primaryBtnTxt}>View Details</Text>
                      <Ionicons name="arrow-forward" size={15} color="#fff" />
                    </LinearGradient>
                  </TouchableOpacity>
                </View>
              </View>
            </TouchableOpacity>
          </Animated.View>
        </TouchableOpacity>
      )}
    </View>
  );
}

const mp = StyleSheet.create({
  wrap:        { flex: 1, backgroundColor: '#dde8d0', position: 'relative', overflow: 'hidden' },
  line:        { position: 'absolute', backgroundColor: 'rgba(80,120,60,0.12)' },
  label:       { position: 'absolute', top: '42%', alignSelf: 'center', alignItems: 'center' },
  labelText:   { fontSize: 13, fontWeight: '700', color: '#4a6e3a', opacity: 0.45 },
  labelNote:   { fontSize: 10, color: '#4a6e3a', opacity: 0.3, marginTop: 3 },
  pin:         { position: 'absolute', alignItems: 'center' },
  bubble:      { justifyContent: 'center', alignItems: 'center', ...SHADOW },
  tail:        { width: 0, height: 0, borderLeftWidth: 5, borderRightWidth: 5, borderTopWidth: 7, borderLeftColor: 'transparent', borderRightColor: 'transparent', marginTop: -1 },
  nameTag:     { position: 'absolute', top: -20, paddingHorizontal: 6, paddingVertical: 2, borderRadius: RADIUS.sm, maxWidth: 110 },
  nameTagText: { color: '#fff', fontSize: 9, fontWeight: '700' },
});

const s = StyleSheet.create({
  root:                 { flex: 1, backgroundColor: COLORS.background },
  center:               { flex: 1, justifyContent: 'center', alignItems: 'center' },
  loadTxt:              { marginTop: SPACING.sm, color: COLORS.textMuted, fontSize: FONTS.sizes.sm },

  header:               { paddingHorizontal: SPACING.md, paddingBottom: SPACING.sm },
  hRow:                 { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: SPACING.sm },
  hTitle:               { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.xxl },
  hSub:                 { color: 'rgba(255,255,255,0.72)', fontSize: FONTS.sizes.xs, marginTop: 2 },

  navFab:               { borderRadius: RADIUS.xl, overflow: 'hidden', borderWidth: 1.5, borderColor: 'rgba(255,255,255,0.4)' },
  navFabInner:          { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: SPACING.md, paddingVertical: 9 },
  navFabTxt:            { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.sm },

  searchRow:            { flexDirection: 'row', alignItems: 'center', backgroundColor: '#fff', borderRadius: RADIUS.lg, paddingHorizontal: SPACING.md, paddingVertical: 8, gap: SPACING.sm, marginBottom: SPACING.sm },
  searchInput:          { flex: 1, fontSize: FONTS.sizes.sm, color: COLORS.text, paddingVertical: 0 },
  listToggle:           { padding: 4 },

  barangayBtn:          { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: SPACING.md, paddingVertical: 9, borderRadius: RADIUS.lg, backgroundColor: 'rgba(255,255,255,0.2)', marginTop: 6, borderWidth: 1, borderColor: 'rgba(255,255,255,0.3)' },
  barangayBtnActive:    { backgroundColor: '#fff', borderColor: COLORS.primaryDark },
  barangayBtnTxt:       { flex: 1, fontSize: FONTS.sizes.sm, fontWeight: '600', color: 'rgba(255,255,255,0.9)' },
  barangayBtnTxtActive: { color: COLORS.primaryDark },

  dropdownBackdrop:     { ...StyleSheet.absoluteFillObject, zIndex: 50 },
  dropdownList:         { position: 'absolute', left: SPACING.md, right: SPACING.md, backgroundColor: 'rgba(30,30,50,0.88)', borderRadius: RADIUS.lg, zIndex: 100, overflow: 'hidden' },
  dropdownRow:          { flexDirection: 'row', alignItems: 'center', paddingHorizontal: SPACING.md, paddingVertical: 13, borderBottomWidth: 1, borderBottomColor: 'rgba(255,255,255,0.08)' },
  dropdownRowActive:    { backgroundColor: 'rgba(102,126,234,0.3)' },
  dropdownRowTxt:       { flex: 1, fontSize: FONTS.sizes.sm, color: 'rgba(255,255,255,0.85)', fontWeight: '500' },
  dropdownRowTxtActive: { color: '#fff', fontWeight: '700' },

  activeBar:            { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: SPACING.sm, backgroundColor: 'rgba(255,255,255,0.15)', borderRadius: RADIUS.md, paddingHorizontal: SPACING.sm, paddingVertical: 5 },
  activeTxt:            { color: 'rgba(255,255,255,0.9)', fontSize: FONTS.sizes.xs },
  activeCount:          { fontWeight: '800', color: '#fff' },
  resetBtn:             { flexDirection: 'row', alignItems: 'center', gap: 3, backgroundColor: 'rgba(255,255,255,0.25)', paddingHorizontal: SPACING.sm, paddingVertical: 3, borderRadius: RADIUS.full },
  resetTxt:             { color: '#fff', fontSize: FONTS.sizes.xs, fontWeight: '700' },

  countBadge:           { position: 'absolute', bottom: SPACING.md, right: SPACING.md, backgroundColor: COLORS.primaryDark, borderRadius: RADIUS.full, paddingHorizontal: SPACING.md, paddingVertical: 5 },
  countTxt:             { color: '#fff', fontSize: FONTS.sizes.xs, fontWeight: '700' },

  listWrap:             { padding: SPACING.md, paddingBottom: 100 },
  listCard:             { flexDirection: 'row', alignItems: 'center', backgroundColor: '#fff', borderRadius: RADIUS.lg, padding: SPACING.md, marginBottom: SPACING.sm, gap: SPACING.sm, ...SHADOW },
  listIconBox:          { width: 46, height: 46, borderRadius: RADIUS.md, justifyContent: 'center', alignItems: 'center' },
  listName:             { fontWeight: '700', fontSize: FONTS.sizes.md, color: COLORS.text },
  listMetaRow:          { flexDirection: 'row', alignItems: 'center', gap: 5, marginTop: 2 },
  listMeta:             { color: COLORS.textMuted, fontSize: FONTS.sizes.xs },
  navBtn:               { width: 36, height: 36, borderRadius: RADIUS.md, borderWidth: 1.5, borderColor: COLORS.primaryDark + '60', justifyContent: 'center', alignItems: 'center' },
  emptyWrap:            { alignItems: 'center', marginTop: 60, gap: SPACING.sm },
  emptyTxt:             { color: COLORS.textMuted, fontSize: FONTS.sizes.md },
  emptyLink:            { color: COLORS.primaryDark, fontWeight: '700', fontSize: FONTS.sizes.sm },

  overlay:              { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(0,0,0,0.42)', justifyContent: 'flex-end', zIndex: 100 },
  popup:                { backgroundColor: '#fff', borderTopLeftRadius: RADIUS.xl, borderTopRightRadius: RADIUS.xl, overflow: 'hidden' },
  popupHandle:          { width: 40, height: 4, borderRadius: 2, backgroundColor: COLORS.border, alignSelf: 'center', marginTop: SPACING.sm },
  popupImg:             { width: '100%', height: 155 },
  popupImgFallback:     { width: '100%', height: 155, justifyContent: 'center', alignItems: 'center' },
  popupBody:            { padding: SPACING.md, paddingBottom: SPACING.xl },
  popupName:            { fontSize: FONTS.sizes.lg, fontWeight: '800', color: COLORS.text, marginBottom: 5 },
  popupMetaRow:         { flexDirection: 'row', flexWrap: 'wrap', gap: SPACING.md, marginBottom: 4 },
  popupMetaItem:        { flexDirection: 'row', alignItems: 'center', gap: 3 },
  popupMetaTxt:         { color: COLORS.textMuted, fontSize: FONTS.sizes.sm },
  popupDesc:            { color: COLORS.text, fontSize: FONTS.sizes.sm, lineHeight: 20, marginTop: 4 },
  popupPrice:           { color: COLORS.primaryDark, fontWeight: '700', fontSize: FONTS.sizes.md, marginTop: 5 },
  popupActions:         { flexDirection: 'row', gap: SPACING.sm, marginTop: SPACING.md, flexWrap: 'wrap' },
  outlineBtn:           { flexDirection: 'row', alignItems: 'center', gap: 5, paddingHorizontal: SPACING.md, paddingVertical: SPACING.sm, borderWidth: 1.5, borderColor: COLORS.primaryDark + '50', borderRadius: RADIUS.lg },
  outlineBtnTxt:        { fontWeight: '700', fontSize: FONTS.sizes.sm, color: COLORS.primaryDark },
  primaryBtn:           { flex: 1, borderRadius: RADIUS.lg, overflow: 'hidden' },
  primaryBtnGrad:       { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: SPACING.sm, paddingHorizontal: SPACING.md },
  primaryBtnTxt:        { color: '#fff', fontWeight: '700', fontSize: FONTS.sizes.sm },
});
