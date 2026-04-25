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

  if (loading) return <View style={sh.center}><ActivityIndicator size="large" color={COLORS.primary} /></View>;

  return (
    <View style={sh.container}>
      <FlatList
        data={filtered}
        keyExtractor={i => i.id}
        numColumns={2}
        columnWrapperStyle={{ gap: SPACING.sm }}
        contentContainerStyle={sh.list}
        showsVerticalScrollIndicator={false}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={COLORS.primary} />}
        ListHeaderComponent={
          <>
            <LinearGradient colors={COLORS.gradient} style={[sh.header, { paddingTop: insets.top + SPACING.sm }]}>
              <Text style={sh.headerTitle}>🛍️ Local Marketplace</Text>
              <Text style={sh.headerSub}>Support authentic Opol businesses</Text>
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
            <View style={sh.chips}>
              {categories.map(cat => (
                <TouchableOpacity
                  key={cat}
                  style={[sh.chip, selectedCat === cat && sh.chipActive]}
                  onPress={() => setCat(cat)}
                >
                  <Text style={[sh.chipText, selectedCat === cat && sh.chipTextActive]}>{cat}</Text>
                </TouchableOpacity>
              ))}
            </View>
          </>
        }
        ListEmptyComponent={
          <View style={sh.empty}>
            <Ionicons name="bag-outline" size={64} color={COLORS.textMuted} />
            <Text style={sh.emptyTitle}>No products found</Text>
            <Text style={sh.emptySub}>Check back soon!</Text>
          </View>
        }
        renderItem={({ item }) => {
          const outOfStock = item.stock_quantity === 0;
          return (
            <View style={sh.card}>
              <View style={sh.cardImg}>
                {item.image_url
                  ? <Image source={{ uri: item.image_url }} style={StyleSheet.absoluteFillObject} resizeMode="cover" />
                  : <Text style={{ fontSize: 36 }}>🛍️</Text>
                }
                {outOfStock && (
                  <View style={sh.outOfStockOverlay}>
                    <Text style={sh.outOfStockText}>Out of Stock</Text>
                  </View>
                )}
              </View>
              <View style={sh.cardBody}>
                <Text style={sh.productName} numberOfLines={2}>{item.name}</Text>
                <Text style={sh.price}>
                  ₱{Number(item.price).toLocaleString()}
                  {item.unit ? <Text style={sh.unit}> /{item.unit}</Text> : null}
                </Text>
                <Text style={sh.brgy}><Ionicons name="location-outline" size={10} /> {item.barangay}</Text>
                <TouchableOpacity
                  style={[sh.contactBtn, outOfStock && sh.contactBtnDisabled]}
                  disabled={outOfStock}
                  onPress={() => item.contact_phone ? contactSeller(item.contact_phone, item.name) : Alert.alert('No contact info')}
                  activeOpacity={0.85}
                >
                  <Ionicons name="call-outline" size={13} color={COLORS.white} />
                  <Text style={sh.contactBtnText}>Contact Seller</Text>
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
  container:          { flex: 1, backgroundColor: COLORS.background },
  center:             { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:             { paddingHorizontal: SPACING.md, paddingBottom: SPACING.md },
  headerTitle:        { color: COLORS.white, fontWeight: '800', fontSize: FONTS.sizes.xl },
  headerSub:          { color: 'rgba(255,255,255,0.8)', fontSize: FONTS.sizes.xs, marginTop: 2, marginBottom: SPACING.sm },
  searchBar:          { flexDirection: 'row', alignItems: 'center', backgroundColor: COLORS.white, borderRadius: RADIUS.lg, paddingHorizontal: SPACING.md, paddingVertical: SPACING.sm, gap: SPACING.xs },
  searchInput:        { flex: 1, fontSize: FONTS.sizes.sm, color: COLORS.text },
  chips:              { flexDirection: 'row', flexWrap: 'wrap', padding: SPACING.md, paddingBottom: SPACING.sm, gap: SPACING.xs },
  chip:               { borderRadius: RADIUS.full, paddingHorizontal: SPACING.sm, paddingVertical: 5, backgroundColor: COLORS.white, borderWidth: 1, borderColor: COLORS.border },
  chipActive:         { backgroundColor: COLORS.primary, borderColor: COLORS.primary },
  chipText:           { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, fontWeight: '500' },
  chipTextActive:     { color: COLORS.white, fontWeight: '700' },
  list:               { paddingHorizontal: SPACING.md, paddingBottom: SPACING.xxl },
  card:               { flex: 1, backgroundColor: COLORS.white, borderRadius: RADIUS.lg, overflow: 'hidden', marginBottom: SPACING.sm, ...SHADOW },
  cardImg:            { height: 110, backgroundColor: COLORS.primary + '10', justifyContent: 'center', alignItems: 'center' },
  outOfStockOverlay:  { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'center', alignItems: 'center' },
  outOfStockText:     { color: COLORS.white, fontWeight: '700', fontSize: FONTS.sizes.xs },
  cardBody:           { padding: SPACING.sm },
  productName:        { fontWeight: '700', fontSize: FONTS.sizes.sm, color: COLORS.text, lineHeight: 18, marginBottom: 4 },
  price:              { fontSize: FONTS.sizes.lg, fontWeight: '800', color: COLORS.primary, marginBottom: 2 },
  unit:               { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, fontWeight: '400' },
  brgy:               { color: COLORS.textMuted, fontSize: 10, marginBottom: SPACING.xs },
  contactBtn:         { backgroundColor: COLORS.primary, borderRadius: RADIUS.md, paddingVertical: 8, flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: 4 },
  contactBtnDisabled: { backgroundColor: COLORS.textMuted },
  contactBtnText:     { color: COLORS.white, fontSize: FONTS.sizes.xs, fontWeight: '700' },
  empty:              { alignItems: 'center', paddingTop: SPACING.xxl },
  emptyTitle:         { fontSize: FONTS.sizes.xl, fontWeight: '700', color: COLORS.text, marginTop: SPACING.md },
  emptySub:           { color: COLORS.textMuted, fontSize: FONTS.sizes.sm, marginTop: SPACING.xs },
});