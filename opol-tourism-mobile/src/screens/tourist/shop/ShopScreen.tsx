import React, { useEffect, useState, useCallback } from 'react';
import {
  View, Text, FlatList, StyleSheet, ActivityIndicator,
  TouchableOpacity, RefreshControl, TextInput, Linking, Alert, Image,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { productsApi } from '../../../services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';

// FIX: Number(price).toLocaleString() with no fraction-digit options
// produces inconsistent decimal formatting — a price like 150.50 shows
// as "150.5" (silently dropping the trailing zero), which reads as a
// typo. Matches the same formatPeso() convention already established
// elsewhere in this app: force 2 decimals only when a real fractional
// part exists, leave whole numbers clean (150 stays "150", not
// "150.00").
function formatPrice(value: number | string): string {
  const n = Number(value) || 0;
  const hasCents = Math.round(n * 100) % 100 !== 0;
  return n.toLocaleString('en-PH', {
    minimumFractionDigits: hasCents ? 2 : 0,
    maximumFractionDigits: 2,
  });
}

// FIX: ProductApiController::format() returns THREE separate price
// fields — price (a fixed price) AND price_min/price_max (a range) —
// a product uses one or the other, never both reliably populated.
//
// Confirmed via testing that item.price comes back as a literal 0
// (not null) for affected products — meaning the price DB column
// almost certainly defaults to 0.00 rather than NULL, for products
// that were actually meant to use the price_min/price_max range
// instead. A plain != null check can't tell "a genuine free product"
// apart from "an unset column that happens to default to zero" — both
// look identical as raw data. This heuristic treats a price of
// exactly 0 as "possibly unset" and prefers the range fields when
// they hold a real, positive value, since that's almost certainly the
// actual intended price. It's a pragmatic frontend workaround, not a
// true fix — the real fix is making the price column nullable at the
// database level (NULL default, not 0.00), so this ambiguity can't
// occur in the first place. A genuinely free product with NO range
// set at all still correctly shows "₱0" via the final fallback below.
function getProductPriceDisplay(item: any): string | null {
  const price    = item.price != null ? Number(item.price) : null;
  const priceMin = item.price_min != null ? Number(item.price_min) : null;
  const priceMax = item.price_max != null ? Number(item.price_max) : null;
  const hasRealRange = (priceMin !== null && priceMin > 0) || (priceMax !== null && priceMax > 0);

  if (price !== null && (price > 0 || !hasRealRange)) {
    return `₱${formatPrice(price)}`;
  }
  if (priceMin !== null && priceMax !== null) {
    if (priceMin === priceMax) return `₱${formatPrice(priceMin)}`;
    return `₱${formatPrice(priceMin)} – ₱${formatPrice(priceMax)}`;
  }
  if (priceMin !== null) return `From ₱${formatPrice(priceMin)}`;
  if (priceMax !== null) return `Up to ₱${formatPrice(priceMax)}`;
  return null; // genuinely no price data anywhere — caller shows a "Price not set" fallback instead of a misleading ₱0
}

export default function ShopScreen() {
  const insets                      = useSafeAreaInsets();
  const [products, setProducts]     = useState<any[]>([]);
  const [filtered, setFiltered]     = useState<any[]>([]);
  const [categories, setCategories] = useState<string[]>(['All']);
  const [selectedCat, setCat]       = useState('All');
  const [search, setSearch]         = useState('');
  const [loading, setLoading]       = useState(true);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    try {
      const res  = await productsApi.list();
      const data = res.data.data ?? [];
      setProducts(data);
      const cats = ['All', ...Array.from(new Set<string>(data.map((p: any) => p.category_name ?? p.category ?? 'Other')))];
      setCategories(cats);
    } catch {}
    finally { setLoading(false); setRefreshing(false); }
  }, []);

  useEffect(() => { load(); }, []);

  useEffect(() => {
    let r = products;
    if (selectedCat !== 'All') r = r.filter(p => (p.category_name ?? p.category) === selectedCat);
    if (search) r = r.filter(p => p.name?.toLowerCase().includes(search.toLowerCase()));
    setFiltered(r);
  }, [selectedCat, search, products]);

  const contactSeller = (phone: string, name: string) =>
    Alert.alert(`Contact Seller`, `About "${name}"`, [
      { text: 'Cancel', style: 'cancel' },
      { text: '📞 Call',     onPress: () => Linking.openURL(`tel:${phone}`) },
      { text: '💬 WhatsApp', onPress: () => Linking.openURL(`https://wa.me/${phone.replace(/\D/g, '')}`) },
    ]);

  if (loading) return (
    <View style={sh.center}>
      <ActivityIndicator size="large" color={COLORS.primary} />
    </View>
  );

  return (
    <View style={sh.container}>
      <FlatList
        data={filtered}
        keyExtractor={i => String(i.id)}
        numColumns={2}
        columnWrapperStyle={sh.row}
        contentContainerStyle={[sh.list, { paddingBottom: insets.bottom + SPACING.xl }]}
        showsVerticalScrollIndicator={false}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => { setRefreshing(true); load(); }}
            tintColor={COLORS.primary}
          />
        }
        ListHeaderComponent={
          <>
            {/* ── Header ── */}
            <LinearGradient
              colors={COLORS.gradient}
              style={[sh.header, { paddingTop: insets.top + SPACING.sm }]}
              start={{ x: 0, y: 0 }}
              end={{ x: 1, y: 1 }}
            >
              <View style={sh.heroRow}>
                <Text style={sh.heroEmoji}>🛍️</Text>
                <View>
                  <Text style={sh.headerTitle}>Local Marketplace</Text>
                  <Text style={sh.headerSub}>Support authentic Opol businesses</Text>
                </View>
              </View>

              {/* Search */}
              <View style={sh.searchBar}>
                <Ionicons name="search-outline" size={16} color={COLORS.textMuted} />
                <TextInput
                  style={sh.searchInput}
                  placeholder="Search products..."
                  placeholderTextColor={COLORS.textMuted}
                  value={search}
                  onChangeText={setSearch}
                />
                {search.length > 0 && (
                  <TouchableOpacity onPress={() => setSearch('')}>
                    <Ionicons name="close-circle" size={16} color={COLORS.textMuted} />
                  </TouchableOpacity>
                )}
              </View>
            </LinearGradient>

            {/* ── Category chips ── */}
            <View style={sh.chipsWrap}>
              <FlatList
                data={categories}
                horizontal
                showsHorizontalScrollIndicator={false}
                keyExtractor={c => c}
                contentContainerStyle={sh.chips}
                renderItem={({ item: cat }) => (
                  <TouchableOpacity
                    style={[sh.chip, selectedCat === cat && sh.chipActive]}
                    onPress={() => setCat(cat)}
                  >
                    <Text style={[sh.chipText, selectedCat === cat && sh.chipTextActive]}>{cat}</Text>
                  </TouchableOpacity>
                )}
              />
            </View>

            {/* Result count */}
            {filtered.length > 0 && (
              <Text style={sh.resultCount}>{filtered.length} product{filtered.length !== 1 ? 's' : ''}</Text>
            )}
          </>
        }
        ListEmptyComponent={
          <View style={sh.empty}>
            <Text style={{ fontSize: 52 }}>🛒</Text>
            <Text style={sh.emptyTitle}>No products found</Text>
            <Text style={sh.emptySub}>
              {search ? `No results for "${search}"` : 'Check back soon!'}
            </Text>
            {search ? (
              <TouchableOpacity style={sh.clearBtn} onPress={() => setSearch('')}>
                <Text style={sh.clearBtnTxt}>Clear Search</Text>
              </TouchableOpacity>
            ) : null}
          </View>
        }
        renderItem={({ item }) => {
          const outOfStock = item.stock_quantity === 0;
          const priceDisplay = getProductPriceDisplay(item);
          return (
            <View style={sh.card}>
              {/* Image */}
              <View style={sh.cardImg}>
                {item.image_url
                  ? <Image source={{ uri: item.image_url }} style={StyleSheet.absoluteFillObject} resizeMode="cover" />
                  : (
                    <LinearGradient colors={[COLORS.primary + '20', COLORS.primary + '08']} style={StyleSheet.absoluteFillObject}>
                      <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}>
                        <Text style={{ fontSize: 40 }}>🛍️</Text>
                      </View>
                    </LinearGradient>
                  )
                }

                {/* Category tag */}
                {(item.category_name ?? item.category) && (
                  <View style={sh.catTag}>
                    <Text style={sh.catTagTxt} numberOfLines={1}>
                      {item.category_name ?? item.category}
                    </Text>
                  </View>
                )}

                {/* Out of stock overlay */}
                {outOfStock && (
                  <View style={sh.outOverlay}>
                    <Text style={sh.outTxt}>Out of Stock</Text>
                  </View>
                )}
              </View>

              {/* Body */}
              <View style={sh.cardBody}>
                <Text style={sh.productName} numberOfLines={2}>{item.name}</Text>

                <View style={sh.priceRow}>
                  {priceDisplay ? (
                    <Text style={sh.price}>{priceDisplay}</Text>
                  ) : (
                    <Text style={[sh.price, sh.priceUnset]}>Price not set</Text>
                  )}
                  {item.unit && <Text style={sh.unit}>/{item.unit}</Text>}
                </View>

                <View style={sh.metaRow}>
                  <Ionicons name="location-outline" size={11} color={COLORS.textMuted} />
                  <Text style={sh.metaTxt} numberOfLines={1}>{item.barangay ?? '—'}</Text>
                </View>

                {item.seller_name && (
                  <View style={sh.metaRow}>
                    <Ionicons name="storefront-outline" size={11} color={COLORS.textMuted} />
                    <Text style={sh.metaTxt} numberOfLines={1}>{item.seller_name}</Text>
                  </View>
                )}

                <TouchableOpacity
                  style={[sh.contactBtn, outOfStock && sh.contactBtnDisabled]}
                  disabled={outOfStock}
                  onPress={() =>
                    item.contact_phone
                      ? contactSeller(item.contact_phone, item.name)
                      : Alert.alert('No contact info available')
                  }
                  activeOpacity={0.85}
                >
                  {outOfStock ? (
                    <Text style={sh.contactBtnText}>Unavailable</Text>
                  ) : (
                    <>
                      <Ionicons name="call-outline" size={13} color="#fff" />
                      <Text style={sh.contactBtnText}>Contact Seller</Text>
                    </>
                  )}
                </TouchableOpacity>
              </View>
            </View>
          );
        }}
      />
    </View>
  );
}

const sh = StyleSheet.create({
  container:         { flex: 1, backgroundColor: '#F5F6FA' },
  center:            { flex: 1, justifyContent: 'center', alignItems: 'center' },

  header:            { paddingHorizontal: SPACING.md, paddingBottom: SPACING.md },
  heroRow:           { flexDirection: 'row', alignItems: 'center', gap: SPACING.sm, marginBottom: SPACING.sm },
  heroEmoji:         { fontSize: 36 },
  headerTitle:       { color: '#fff', fontWeight: '800', fontSize: 22, letterSpacing: 0.2 },
  headerSub:         { color: 'rgba(255,255,255,0.8)', fontSize: 12, marginTop: 1 },

  searchBar:         { flexDirection: 'row', alignItems: 'center', backgroundColor: '#fff', borderRadius: 14, paddingHorizontal: SPACING.md, paddingVertical: 11, gap: SPACING.xs },
  searchInput:       { flex: 1, fontSize: 14, color: COLORS.text },

  chipsWrap:         { backgroundColor: '#F5F6FA' },
  chips:             { paddingHorizontal: SPACING.md, paddingVertical: SPACING.sm, gap: SPACING.xs },
  chip:              { borderRadius: RADIUS.full, paddingHorizontal: 14, paddingVertical: 7, backgroundColor: '#fff', borderWidth: 1.5, borderColor: '#E5E7EB' },
  chipActive:        { backgroundColor: COLORS.primary, borderColor: COLORS.primary },
  chipText:          { fontSize: 13, color: COLORS.textMuted, fontWeight: '600' },
  chipTextActive:    { color: '#fff' },

  resultCount:       { paddingHorizontal: SPACING.md, paddingBottom: SPACING.xs, fontSize: 12, color: COLORS.textMuted, fontWeight: '600', textTransform: 'uppercase', letterSpacing: 0.5 },

  list:              { paddingHorizontal: SPACING.md },
  row:               { gap: SPACING.sm, marginBottom: SPACING.sm },

  card:              {
    flex: 1,
    backgroundColor: '#fff',
    borderRadius: 18,
    overflow: 'hidden',
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 2 },
    shadowOpacity: 0.07,
    shadowRadius: 10,
    elevation: 3,
  },

  cardImg:           { height: 140, backgroundColor: '#EEF0F5', justifyContent: 'center', alignItems: 'center' },
  catTag:            { position: 'absolute', top: 8, left: 8, backgroundColor: 'rgba(0,0,0,0.45)', borderRadius: RADIUS.full, paddingHorizontal: 8, paddingVertical: 3, maxWidth: '80%' },
  catTagTxt:         { color: '#fff', fontSize: 10, fontWeight: '700' },
  outOverlay:        { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'center', alignItems: 'center' },
  outTxt:            { color: '#fff', fontWeight: '800', fontSize: 13, letterSpacing: 0.5 },

  cardBody:          { padding: SPACING.sm, gap: 4 },
  productName:       { fontWeight: '700', fontSize: 13, color: COLORS.text, lineHeight: 18 },
  priceRow:          { flexDirection: 'row', alignItems: 'baseline', gap: 2 },
  price:             { fontSize: 18, fontWeight: '800', color: COLORS.primary },
  priceUnset:        { fontSize: 13, fontWeight: '600', color: COLORS.textMuted, fontStyle: 'italic' },
  unit:              { fontSize: 11, color: COLORS.textMuted },
  metaRow:           { flexDirection: 'row', alignItems: 'center', gap: 4 },
  metaTxt:           { fontSize: 11, color: COLORS.textMuted, flex: 1 },

  contactBtn:        { backgroundColor: COLORS.primary, borderRadius: 10, paddingVertical: 9, flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: 5, marginTop: 4 },
  contactBtnDisabled:{ backgroundColor: '#D1D5DB' },
  contactBtnText:    { color: '#fff', fontSize: 12, fontWeight: '700' },

  empty:             { alignItems: 'center', paddingTop: 60, paddingHorizontal: SPACING.xl, gap: SPACING.sm },
  emptyTitle:        { fontSize: 20, fontWeight: '800', color: COLORS.text },
  emptySub:          { fontSize: 13, color: COLORS.textMuted, textAlign: 'center' },
  clearBtn:          { marginTop: SPACING.sm, backgroundColor: COLORS.primary + '15', borderRadius: RADIUS.full, paddingHorizontal: SPACING.lg, paddingVertical: 10 },
  clearBtnTxt:       { color: COLORS.primary, fontWeight: '700', fontSize: 14 },
});