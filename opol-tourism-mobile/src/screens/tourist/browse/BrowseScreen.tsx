import React, { useState, useEffect, useCallback } from 'react';
import {
  View, Text, FlatList, TextInput, TouchableOpacity,
  StyleSheet, ActivityIndicator, RefreshControl, Image,
  Linking, Alert, Modal, ScrollView, Dimensions,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useLocalSearchParams } from 'expo-router';
import { productsApi, servicesApi } from '../../../services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';

// Same convention as formatPeso()/formatPrice() elsewhere in this app —
// force 2 decimals only when a real fractional part exists, leave whole
// numbers clean, rather than toLocaleString()'s inconsistent default
// (which silently drops trailing zeros: 150.50 -> "150.5").
function formatPrice(value: number | string): string {
  const n = Number(value) || 0;
  const hasCents = Math.round(n * 100) % 100 !== 0;
  return n.toLocaleString('en-PH', {
    minimumFractionDigits: hasCents ? 2 : 0,
    maximumFractionDigits: 2,
  });
}

// FIX: covers both bugs found in this file's two separate price-display
// blocks (the detail modal and the row card each had their own,
// differently-broken copy of this logic).
//
// Products: previously only ever read item.price, with no fallback to
// price_min/price_max at all — a product priced as a range (the more
// common case per ProductApiController::format(), which always returns
// price/price_min/price_max as three separate fields) showed either a
// misleading "₱0" (detail modal) or nothing whatsoever (row card, since
// `item.price > 0` being false meant priceText was simply null with no
// further fallback). Same DB-default ambiguity already found in
// ShopScreen.tsx: a price of exactly 0 could be a genuinely free
// product OR an unset column defaulting to 0.00 for a product that was
// actually meant to use the range fields — this prefers the range
// whenever it holds a real, positive value.
//
// Services: previously used `Number(item.price_min ?? 0)` unconditionally
// once either bound existed, so a service with only price_max set showed
// a misleading "₱0 – ₱X" instead of "Up to ₱X".
function getPriceDisplay(item: any, type: Tab): string | null {
  const unitSuffix = item.unit ? ` / ${item.unit}` : '';

  if (type === 'products') {
    const price    = item.price != null ? Number(item.price) : null;
    const priceMin = item.price_min != null ? Number(item.price_min) : null;
    const priceMax = item.price_max != null ? Number(item.price_max) : null;
    const hasRealRange = (priceMin !== null && priceMin > 0) || (priceMax !== null && priceMax > 0);

    if (price !== null && (price > 0 || !hasRealRange)) {
      return `₱${formatPrice(price)}${unitSuffix}`;
    }
    if (priceMin !== null && priceMax !== null) {
      return priceMin === priceMax
        ? `₱${formatPrice(priceMin)}${unitSuffix}`
        : `₱${formatPrice(priceMin)} – ₱${formatPrice(priceMax)}${unitSuffix}`;
    }
    if (priceMin !== null) return `From ₱${formatPrice(priceMin)}${unitSuffix}`;
    if (priceMax !== null) return `Up to ₱${formatPrice(priceMax)}${unitSuffix}`;
    return null;
  }

  // services — confirmed via ServiceApiController::format(): no
  // price_min/price_max exists here at all, only 'price' (fixed) and,
  // for transportation services specifically, 'base_fare'/'price_per_km'
  // (distance-based — the real total fare is only computable once a
  // route is chosen at booking time, via Service::computeTransportFare()
  // = base_fare + (price_per_km × distance)). Both components are shown
  // explicitly here rather than a vague "From ₱X", so it's clear how the
  // final price actually gets calculated, not just a starting number.
  if (item.base_fare != null || item.price_per_km != null) {
    const baseFare   = item.base_fare != null ? Number(item.base_fare) : null;
    const perKm      = item.price_per_km != null ? Number(item.price_per_km) : null;
    if (baseFare !== null && perKm !== null) {
      return `₱${formatPrice(baseFare)} + ₱${formatPrice(perKm)}/km`;
    }
    if (baseFare !== null) return `₱${formatPrice(baseFare)} base fare`;
    if (perKm !== null)    return `₱${formatPrice(perKm)}/km`;
    return null;
  }
  if (item.price != null) return `₱${formatPrice(item.price)}${unitSuffix}`;
  return null;
}

type Tab = 'products' | 'services';
const { height: SH } = Dimensions.get('window');

function StarRow({ rating, size = 12 }: { rating: number; size?: number }) {
  return (
    <View style={{ flexDirection: 'row', gap: 1 }}>
      {[1, 2, 3, 4, 5].map(i => (
        <Ionicons key={i} name={i <= Math.round(rating) ? 'star' : 'star-outline'} size={size} color="#fbbf24" />
      ))}
    </View>
  );
}

// ─────────────────────────────────────────────────────────────
// Detail Modal
// ─────────────────────────────────────────────────────────────
function DetailModal({ item, type, visible, onClose }: {
  item: any; type: Tab; visible: boolean; onClose: () => void;
}) {
  const router = useRouter();
  if (!item) return null;

  const hasRating = type === 'services' && Number(item.average_rating) > 0;

  const openMap = () => {
    if (!item.latitude || !item.longitude) return;
    onClose();
    router.push(
      `/(tourist)/map?lat=${item.latitude}&lng=${item.longitude}&name=${encodeURIComponent(item.name)}` as any
    );
  };

  const openPhone    = () => Linking.openURL(`tel:${item.contact_phone}`);
  const openWhatsApp = () => Linking.openURL(`https://wa.me/${item.contact_phone?.replace(/\D/g, '')}`);

  const openFullDetails = () => {
    onClose();
    router.push(`/(tourist)/services/${item.id}` as any);
  };

  const modalPriceText = getPriceDisplay(item, type);

  return (
    <Modal visible={visible} animationType="slide" transparent onRequestClose={onClose}>
      <TouchableOpacity style={dm.overlay} activeOpacity={1} onPress={onClose} />
      <View style={dm.sheet}>
        <View style={dm.handle} />

        {/* ── Close button ── */}
        <TouchableOpacity style={dm.closeBtn} onPress={onClose} activeOpacity={0.8}>
          <Ionicons name="close" size={20} color="#fff" />
        </TouchableOpacity>

        {item.image_url
          ? <Image source={{ uri: item.image_url }} style={dm.heroImg} resizeMode="cover" />
          : <LinearGradient colors={COLORS.gradient} style={dm.heroFallback}>
              <Text style={{ fontSize: 48 }}>{type === 'products' ? '🛍️' : '🛎️'}</Text>
            </LinearGradient>
        }

        <ScrollView style={dm.body} showsVerticalScrollIndicator={false}>
          <View style={dm.nameRow}>
            <View style={{ flex: 1 }}>
              <Text style={dm.name}>{item.name}</Text>
              {item.category?.name && (
                <View style={dm.catChip}>
                  <Text style={dm.catChipTxt}>{item.category.name}</Text>
                </View>
              )}
            </View>
            {type === 'products' && item.stock_quantity === 0 && (
              <View style={dm.outOfStockBadge}>
                <Text style={dm.outOfStockBadgeTxt}>Out of Stock</Text>
              </View>
            )}
          </View>

          {hasRating && (
            <TouchableOpacity style={dm.ratingRow} onPress={openFullDetails} activeOpacity={0.7}>
              <StarRow rating={Number(item.average_rating)} size={14} />
              <Text style={dm.ratingTxt}>
                {Number(item.average_rating).toFixed(1)} · {item.review_count ?? 0} review{(item.review_count ?? 0) !== 1 ? 's' : ''}
              </Text>
              <Ionicons name="chevron-forward" size={14} color={COLORS.textMuted} />
            </TouchableOpacity>
          )}

          {modalPriceText ? (
            <Text style={dm.price}>{modalPriceText}</Text>
          ) : (
            <Text style={[dm.price, { color: COLORS.textMuted, fontStyle: 'italic', fontSize: FONTS.sizes.sm }]}>Price not set</Text>
          )}

          {item.barangay && (
            <View style={dm.metaRow}>
              <Ionicons name="location-outline" size={14} color={COLORS.textMuted} />
              <Text style={dm.metaTxt}>{item.barangay}, Opol</Text>
            </View>
          )}

          {type === 'products' && item.stock_quantity != null && (
            <View style={dm.metaRow}>
              <Ionicons name="cube-outline" size={14} color={COLORS.textMuted} />
              <Text style={dm.metaTxt}>{item.stock_quantity} in stock</Text>
            </View>
          )}

          {item.description && (
            <View style={dm.section}>
              <Text style={dm.sectionTitle}>About</Text>
              <Text style={dm.desc}>{item.description}</Text>
            </View>
          )}

          <View style={dm.actions}>
            {item.latitude && item.longitude && (
              <TouchableOpacity style={dm.mapBtn} onPress={openMap} activeOpacity={0.85}>
                <LinearGradient colors={COLORS.gradient} style={dm.mapBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                  <Ionicons name="map" size={16} color="#fff" />
                  <Text style={dm.mapBtnTxt}>View on Map</Text>
                </LinearGradient>
              </TouchableOpacity>
            )}
            {item.contact_phone && (
              <TouchableOpacity style={dm.callBtn} onPress={openPhone} activeOpacity={0.85}>
                <Ionicons name="call-outline" size={16} color={COLORS.primary} />
                <Text style={dm.callBtnTxt}>Call</Text>
              </TouchableOpacity>
            )}
            {item.contact_phone && (
              <TouchableOpacity style={dm.waBtn} onPress={openWhatsApp} activeOpacity={0.85}>
                <Ionicons name="logo-whatsapp" size={16} color="#25D366" />
                <Text style={[dm.callBtnTxt, { color: '#25D366' }]}>WhatsApp</Text>
              </TouchableOpacity>
            )}
          </View>

          {(item.contact_person || item.contact_email) && (
            <View style={dm.section}>
              <Text style={dm.sectionTitle}>Contact</Text>
              {item.contact_person && (
                <View style={dm.metaRow}>
                  <Ionicons name="person-outline" size={14} color={COLORS.textMuted} />
                  <Text style={dm.metaTxt}>{item.contact_person}</Text>
                </View>
              )}
              {item.contact_email && (
                <View style={dm.metaRow}>
                  <Ionicons name="mail-outline" size={14} color={COLORS.textMuted} />
                  <Text style={dm.metaTxt}>{item.contact_email}</Text>
                </View>
              )}
            </View>
          )}

          {type === 'services' && (
            <TouchableOpacity style={dm.fullDetailsBtn} onPress={openFullDetails} activeOpacity={0.85}>
              <Text style={dm.fullDetailsBtnTxt}>
                {hasRating ? 'See all reviews & full details' : 'View full details'}
              </Text>
              <Ionicons name="arrow-forward" size={14} color={COLORS.primary} />
            </TouchableOpacity>
          )}

          <View style={{ height: 40 }} />
        </ScrollView>
      </View>
    </Modal>
  );
}

// ─────────────────────────────────────────────────────────────
// Shared Row Card
// ─────────────────────────────────────────────────────────────
function RowCard({ item, type, onView, onCall }: {
  item: any; type: Tab;
  onView: () => void;
  onCall?: () => void;
}) {
  const outOfStock = type === 'products' && item.stock_quantity === 0;
  const hasRating  = type === 'services' && Number(item.average_rating) > 0;

  const priceText = getPriceDisplay(item, type);

  const categoryName = type === 'products'
    ? item.category?.name
    : item.category;

  return (
    <View style={b.rowCard}>
      <View style={b.rowImgBox}>
        {item.image_url
          ? <Image source={{ uri: item.image_url }} style={StyleSheet.absoluteFillObject} resizeMode="cover" />
          : <LinearGradient colors={COLORS.gradient} style={StyleSheet.absoluteFillObject}>
              <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}>
                <Text style={{ fontSize: 32 }}>{type === 'products' ? '🛍️' : '🛎️'}</Text>
              </View>
            </LinearGradient>
        }
        {outOfStock && (
          <View style={b.outOfStockOverlay}>
            <Text style={b.outOfStockTxt}>Out of Stock</Text>
          </View>
        )}
        {hasRating && (
          <View style={b.ratingBadge}>
            <Ionicons name="star" size={9} color="#fbbf24" />
            <Text style={b.ratingBadgeTxt}>{Number(item.average_rating).toFixed(1)}</Text>
          </View>
        )}
      </View>

      <View style={b.rowBody}>
        <Text style={b.itemName} numberOfLines={1}>{item.name}</Text>

        {categoryName ? (
          <View style={b.catBadge}>
            <Text style={b.catBadgeTxt}>{categoryName}</Text>
          </View>
        ) : null}

        {priceText ? <Text style={b.price}>{priceText}</Text> : null}

        <View style={b.metaRow}>
          <Ionicons name="location-outline" size={10} color={COLORS.textMuted} />
          <Text style={b.metaTxt} numberOfLines={1}>{item.barangay ?? '—'}</Text>
        </View>

        <View style={b.rowBtns}>
          <TouchableOpacity style={b.viewBtn} onPress={onView} activeOpacity={0.85}>
            <Ionicons name="eye-outline" size={12} color={COLORS.primary} />
            <Text style={b.viewBtnTxt}>View</Text>
          </TouchableOpacity>
          {item.contact_phone ? (
            <TouchableOpacity
              style={[b.callBtn, outOfStock && b.callBtnDisabled]}
              disabled={outOfStock}
              onPress={onCall}
              activeOpacity={0.85}
            >
              <Ionicons name="call-outline" size={12} color="#fff" />
              <Text style={b.callBtnTxt}>Call</Text>
            </TouchableOpacity>
          ) : null}
        </View>
      </View>
    </View>
  );
}

// ─────────────────────────────────────────────────────────────
// Shared Header
// ─────────────────────────────────────────────────────────────
function ListHeader({ search, onSearch, categories, selectedCat, onSelectCat, placeholder }: {
  search: string; onSearch: (v: string) => void;
  categories: string[]; selectedCat: string; onSelectCat: (c: string) => void;
  placeholder: string;
}) {
  return (
    <View>
      <View style={b.tabSearch}>
        <Ionicons name="search-outline" size={15} color={COLORS.textMuted} />
        <TextInput
          style={b.tabSearchInput}
          placeholder={placeholder}
          placeholderTextColor={COLORS.textMuted}
          value={search}
          onChangeText={onSearch}
        />
        {search ? (
          <TouchableOpacity onPress={() => onSearch('')}>
            <Ionicons name="close-circle" size={15} color={COLORS.textMuted} />
          </TouchableOpacity>
        ) : null}
      </View>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={b.chipRow}>
        {categories.map(cat => (
          <TouchableOpacity
            key={cat}
            style={[b.chip, selectedCat === cat && b.chipActive]}
            onPress={() => onSelectCat(cat)}
            activeOpacity={0.8}
          >
            <Text style={[b.chipTxt, selectedCat === cat && b.chipTxtActive]}>{cat}</Text>
          </TouchableOpacity>
        ))}
      </ScrollView>
    </View>
  );
}

// ─────────────────────────────────────────────────────────────
// Products Tab
// ─────────────────────────────────────────────────────────────
function ProductsTab() {
  const [products, setProducts]         = useState<any[]>([]);
  const [filtered, setFiltered]         = useState<any[]>([]);
  const [categories, setCategories]     = useState<string[]>([]);
  const [selectedCat, setSelectedCat]   = useState('All');
  const [search, setSearch]             = useState('');
  const [loading, setLoading]           = useState(true);
  const [refreshing, setRefreshing]     = useState(false);
  const [selectedItem, setSelectedItem] = useState<any>(null);
  const [showModal, setShowModal]       = useState(false);

  const load = useCallback(async () => {
    try {
      const res  = await productsApi.list({ per_page: 100 });
      const data = res.data.data ?? res.data ?? [];
      setProducts(data);
      setFiltered(data);
      const cats = ['All', ...Array.from(new Set<string>(
        data.map((p: any) => p.category?.name).filter(Boolean)
      ))];
      setCategories(cats);
    } catch {}
    finally { setLoading(false); setRefreshing(false); }
  }, []);

  useEffect(() => { load(); }, []);

  useEffect(() => {
    let r = products;
    if (selectedCat !== 'All') r = r.filter(p => p.category?.name === selectedCat);
    if (search.trim()) r = r.filter(p => p.name?.toLowerCase().includes(search.toLowerCase()));
    setFiltered(r);
  }, [selectedCat, search, products]);

  if (loading) return <View style={b.center}><ActivityIndicator size="large" color={COLORS.primary} /></View>;

  return (
    <>
      <FlatList
        data={filtered}
        keyExtractor={i => String(i.id)}
        contentContainerStyle={[b.list, { paddingHorizontal: SPACING.md }]}
        showsVerticalScrollIndicator={false}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={COLORS.primary} />
        }
        ListHeaderComponent={
          <ListHeader
            search={search} onSearch={setSearch}
            categories={categories} selectedCat={selectedCat} onSelectCat={setSelectedCat}
            placeholder="Search products…"
          />
        }
        ListEmptyComponent={
          <View style={b.empty}>
            <Text style={{ fontSize: 48 }}>🛍️</Text>
            <Text style={b.emptyTitle}>No products found</Text>
            <Text style={b.emptySub}>Check back soon!</Text>
          </View>
        }
        renderItem={({ item }) => (
          <RowCard
            item={item}
            type="products"
            onView={() => { setSelectedItem(item); setShowModal(true); }}
            onCall={() => item.contact_phone
              ? Linking.openURL(`tel:${item.contact_phone}`)
              : Alert.alert('No contact info')}
          />
        )}
      />
      <DetailModal item={selectedItem} type="products" visible={showModal} onClose={() => setShowModal(false)} />
    </>
  );
}

// ─────────────────────────────────────────────────────────────
// Services Tab
// ─────────────────────────────────────────────────────────────
function ServicesTab() {
  const [services, setServices]         = useState<any[]>([]);
  const [filtered, setFiltered]         = useState<any[]>([]);
  const [categories, setCategories]     = useState<string[]>([]);
  const [selectedCat, setSelectedCat]   = useState('All');
  const [search, setSearch]             = useState('');
  const [loading, setLoading]           = useState(true);
  const [refreshing, setRefreshing]     = useState(false);
  const [selectedItem, setSelectedItem] = useState<any>(null);
  const [showModal, setShowModal]       = useState(false);

  const load = useCallback(async () => {
    try {
      const res  = await servicesApi.list({ per_page: 100 });
      const data = res.data.data ?? res.data ?? [];
      setServices(data);
      setFiltered(data);
      const cats = ['All', ...Array.from(new Set<string>(
        data.map((s: any) => s.category).filter(Boolean)
      ))];
      setCategories(cats);
    } catch {}
    finally { setLoading(false); setRefreshing(false); }
  }, []);

  useEffect(() => { load(); }, []);

  useEffect(() => {
    let r = services;
    if (selectedCat !== 'All') r = r.filter(s => s.category === selectedCat);
    if (search.trim()) r = r.filter(s => s.name?.toLowerCase().includes(search.toLowerCase()));
    setFiltered(r);
  }, [selectedCat, search, services]);

  if (loading) return <View style={b.center}><ActivityIndicator size="large" color={COLORS.primary} /></View>;

  return (
    <>
      <FlatList
        data={filtered}
        keyExtractor={i => String(i.id)}
        contentContainerStyle={[b.list, { paddingHorizontal: SPACING.md }]}
        showsVerticalScrollIndicator={false}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={COLORS.primary} />
        }
        ListHeaderComponent={
          <ListHeader
            search={search} onSearch={setSearch}
            categories={categories} selectedCat={selectedCat} onSelectCat={setSelectedCat}
            placeholder="Search services…"
          />
        }
        ListEmptyComponent={
          <View style={b.empty}>
            <Text style={{ fontSize: 48 }}>🛎️</Text>
            <Text style={b.emptyTitle}>No services found</Text>
            <Text style={b.emptySub}>Check back soon!</Text>
          </View>
        }
        renderItem={({ item }) => (
          <RowCard
            item={item}
            type="services"
            onView={() => { setSelectedItem(item); setShowModal(true); }}
            onCall={() => Linking.openURL(`tel:${item.contact_phone}`)}
          />
        )}
      />
      <DetailModal item={selectedItem} type="services" visible={showModal} onClose={() => setShowModal(false)} />
    </>
  );
}

// ─────────────────────────────────────────────────────────────
// Main Screen
// ─────────────────────────────────────────────────────────────
export default function BrowseScreen() {
  const insets = useSafeAreaInsets();
  const { tab } = useLocalSearchParams<{ tab?: string }>();

  const [activeTab, setActiveTab] = useState<Tab>(
    tab === 'services' ? 'services' : 'products'
  );

  useEffect(() => {
    if (tab === 'services') setActiveTab('services');
    else if (tab === 'products') setActiveTab('products');
  }, [tab]);

  return (
    <View style={b.root}>
      <LinearGradient colors={COLORS.gradient} style={[b.header, { paddingTop: insets.top + 6 }]}>
        <Text style={b.headerTitle}>🛒 Browse</Text>
        <Text style={b.headerSub}>Local products & services in Opol</Text>
        <View style={b.tabBar}>
          <TouchableOpacity style={b.tabBtn} onPress={() => setActiveTab('products')} activeOpacity={0.8}>
            <Text style={[b.tabTxt, activeTab === 'products' && b.tabTxtActive]}>🛍️ Products</Text>
            {activeTab === 'products' && <View style={b.tabIndicator} />}
          </TouchableOpacity>
          <TouchableOpacity style={b.tabBtn} onPress={() => setActiveTab('services')} activeOpacity={0.8}>
            <Text style={[b.tabTxt, activeTab === 'services' && b.tabTxtActive]}>🛎️ Services</Text>
            {activeTab === 'services' && <View style={b.tabIndicator} />}
          </TouchableOpacity>
        </View>
      </LinearGradient>

      {activeTab === 'products' ? <ProductsTab /> : <ServicesTab />}
    </View>
  );
}

// ─────────────────────────────────────────────────────────────
// Detail Modal Styles
// ─────────────────────────────────────────────────────────────
const dm = StyleSheet.create({
  overlay:            { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(0,0,0,0.45)' },
  sheet:              { position: 'absolute', bottom: 0, left: 0, right: 0, backgroundColor: '#fff', borderTopLeftRadius: RADIUS.xl, borderTopRightRadius: RADIUS.xl, maxHeight: SH * 0.88, overflow: 'hidden' },
  handle:             { width: 40, height: 4, borderRadius: 2, backgroundColor: COLORS.border, alignSelf: 'center', marginTop: SPACING.sm },
  closeBtn:           { position: 'absolute', top: 14, right: 14, zIndex: 10, width: 34, height: 34, borderRadius: 17, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'center', alignItems: 'center' },
  heroImg:            { width: '100%', height: 200 },
  heroFallback:       { width: '100%', height: 200, justifyContent: 'center', alignItems: 'center' },
  body:               { padding: SPACING.md },
  nameRow:            { flexDirection: 'row', alignItems: 'flex-start', gap: SPACING.sm, marginBottom: SPACING.xs },
  name:               { fontSize: FONTS.sizes.xl, fontWeight: '800', color: COLORS.text, flex: 1 },
  catChip:            { alignSelf: 'flex-start', backgroundColor: '#f59e0b18', borderRadius: RADIUS.full, paddingHorizontal: 8, paddingVertical: 3, marginTop: 4 },
  catChipTxt:         { color: '#f59e0b', fontSize: FONTS.sizes.xs, fontWeight: '700' },
  outOfStockBadge:    { backgroundColor: COLORS.danger + '15', borderRadius: RADIUS.full, paddingHorizontal: 8, paddingVertical: 3 },
  outOfStockBadgeTxt: { color: COLORS.danger, fontSize: FONTS.sizes.xs, fontWeight: '700' },
  ratingRow:          { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: '#fbbf2415', alignSelf: 'flex-start', borderRadius: RADIUS.full, paddingHorizontal: 10, paddingVertical: 6, marginBottom: SPACING.xs },
  ratingTxt:          { fontSize: FONTS.sizes.xs, fontWeight: '700', color: '#92660a' },
  price:              { fontSize: FONTS.sizes.lg, fontWeight: '800', color: COLORS.primary, marginBottom: SPACING.xs },
  metaRow:            { flexDirection: 'row', alignItems: 'center', gap: 5, marginBottom: 4 },
  metaTxt:            { color: COLORS.textMuted, fontSize: FONTS.sizes.sm },
  section:            { marginTop: SPACING.md },
  sectionTitle:       { fontSize: FONTS.sizes.md, fontWeight: '700', color: COLORS.text, marginBottom: SPACING.xs },
  desc:               { color: COLORS.text, fontSize: FONTS.sizes.sm, lineHeight: 20 },
  actions:            { flexDirection: 'row', gap: SPACING.sm, marginTop: SPACING.md, flexWrap: 'wrap' },
  mapBtn:             { flex: 1, borderRadius: RADIUS.lg, overflow: 'hidden', minWidth: 120 },
  mapBtnGrad:         { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 11 },
  mapBtnTxt:          { color: '#fff', fontWeight: '700', fontSize: FONTS.sizes.sm },
  callBtn:            { flexDirection: 'row', alignItems: 'center', gap: 5, paddingHorizontal: SPACING.md, paddingVertical: 11, borderRadius: RADIUS.lg, borderWidth: 1.5, borderColor: COLORS.primary + '50' },
  callBtnTxt:         { color: COLORS.primary, fontWeight: '700', fontSize: FONTS.sizes.sm },
  waBtn:              { flexDirection: 'row', alignItems: 'center', gap: 5, paddingHorizontal: SPACING.md, paddingVertical: 11, borderRadius: RADIUS.lg, borderWidth: 1.5, borderColor: '#25D36650' },
  fullDetailsBtn:     { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, marginTop: SPACING.md, paddingVertical: 12, borderRadius: RADIUS.lg, borderWidth: 1.5, borderColor: COLORS.primary + '40' },
  fullDetailsBtnTxt:  { color: COLORS.primary, fontWeight: '700', fontSize: FONTS.sizes.sm },
});

// ─────────────────────────────────────────────────────────────
// Main Styles
// ─────────────────────────────────────────────────────────────
const b = StyleSheet.create({
  root:              { flex: 1, backgroundColor: COLORS.background },
  center:            { flex: 1, justifyContent: 'center', alignItems: 'center', paddingTop: 60 },
  header:            { paddingHorizontal: SPACING.md, paddingBottom: 0 },
  headerTitle:       { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.xl },
  headerSub:         { color: 'rgba(255,255,255,0.72)', fontSize: FONTS.sizes.xs, marginTop: 2, marginBottom: SPACING.sm },
  tabBar:            { flexDirection: 'row' },
  tabBtn:            { flex: 1, alignItems: 'center', paddingVertical: SPACING.sm, position: 'relative' },
  tabTxt:            { color: 'rgba(255,255,255,0.65)', fontWeight: '600', fontSize: FONTS.sizes.sm },
  tabTxtActive:      { color: '#fff', fontWeight: '800' },
  tabIndicator:      { position: 'absolute', bottom: 0, left: '20%', right: '20%', height: 3, backgroundColor: '#fff', borderRadius: 2 },
  tabSearch:         { flexDirection: 'row', alignItems: 'center', backgroundColor: COLORS.white, borderRadius: RADIUS.lg, paddingHorizontal: SPACING.md, paddingVertical: 8, gap: SPACING.sm, marginVertical: SPACING.md, ...SHADOW },
  tabSearchInput:    { flex: 1, fontSize: FONTS.sizes.sm, color: COLORS.text, paddingVertical: 0 },
  chipRow:           { gap: 8, paddingBottom: SPACING.sm },
  chip:              { paddingHorizontal: 14, paddingVertical: 6, borderRadius: RADIUS.full, backgroundColor: COLORS.white, borderWidth: 1.5, borderColor: COLORS.border },
  chipActive:        { backgroundColor: COLORS.primary, borderColor: COLORS.primary },
  chipTxt:           { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, fontWeight: '600' },
  chipTxtActive:     { color: '#fff', fontWeight: '700' },
  list:              { paddingBottom: 100 },
  rowCard:           { flexDirection: 'row', backgroundColor: COLORS.white, borderRadius: RADIUS.lg, overflow: 'hidden', marginBottom: SPACING.sm, ...SHADOW },
  rowImgBox:         { width: 100, height: 120, backgroundColor: COLORS.primary + '10', justifyContent: 'center', alignItems: 'center' },
  outOfStockOverlay: { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'center', alignItems: 'center' },
  outOfStockTxt:     { color: '#fff', fontWeight: '700', fontSize: FONTS.sizes.xs },
  ratingBadge:       { position: 'absolute', top: 5, left: 5, flexDirection: 'row', alignItems: 'center', gap: 2, backgroundColor: 'rgba(0,0,0,0.55)', borderRadius: RADIUS.full, paddingHorizontal: 5, paddingVertical: 2 },
  ratingBadgeTxt:    { color: '#fbbf24', fontSize: 9, fontWeight: '800' },
  rowBody:           { flex: 1, padding: SPACING.sm },
  itemName:          { fontWeight: '700', fontSize: FONTS.sizes.sm, color: COLORS.text, marginBottom: 3 },
  catBadge:          { alignSelf: 'flex-start', backgroundColor: '#f59e0b18', borderRadius: RADIUS.full, paddingHorizontal: 6, paddingVertical: 2, marginBottom: 3 },
  catBadgeTxt:       { color: '#f59e0b', fontSize: 10, fontWeight: '700' },
  price:             { fontSize: FONTS.sizes.sm, fontWeight: '800', color: COLORS.primary, marginBottom: 2 },
  unit:              { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, fontWeight: '400' },
  metaRow:           { flexDirection: 'row', alignItems: 'center', gap: 3, marginBottom: SPACING.xs },
  metaTxt:           { color: COLORS.textMuted, fontSize: 10, flex: 1 },
  rowBtns:           { flexDirection: 'row', gap: SPACING.xs, marginTop: SPACING.xs },
  viewBtn:           { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 3, borderRadius: RADIUS.md, paddingVertical: 7, borderWidth: 1.5, borderColor: COLORS.primary + '50' },
  viewBtnTxt:        { color: COLORS.primary, fontSize: FONTS.sizes.xs, fontWeight: '700' },
  callBtn:           { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 3, backgroundColor: COLORS.primary, borderRadius: RADIUS.md, paddingVertical: 7 },
  callBtnDisabled:   { backgroundColor: COLORS.textMuted },
  callBtnTxt:        { color: '#fff', fontSize: FONTS.sizes.xs, fontWeight: '700' },
  empty:             { alignItems: 'center', paddingTop: 60, gap: SPACING.sm },
  emptyTitle:        { fontSize: FONTS.sizes.lg, fontWeight: '700', color: COLORS.text },
  emptySub:          { color: COLORS.textMuted, fontSize: FONTS.sizes.sm },
});