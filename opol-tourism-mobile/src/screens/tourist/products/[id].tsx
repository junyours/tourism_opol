import React, { useEffect, useState, useCallback, useRef, memo } from 'react';
import {
  View, Text, StyleSheet, ScrollView, TouchableOpacity,
  ActivityIndicator, StatusBar, Animated,
  Dimensions, Linking, FlatList,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useLocalSearchParams, useRouter, useFocusEffect } from 'expo-router';
import { productsApi } from '../../../services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';

const { width: SW, height: SH } = Dimensions.get('window');
const HERO_H = SH * 0.52;

const T = {
  coral:     '#e85d4f',
  coralDk:   '#c73e2f',
  teal:      '#2d6a4f',
  tealLight: '#40916c',
  success:   '#0e9f6e',
  ink:       '#2d1f1c',
  ink2:      '#5c4038',
  ink3:      '#9b7b6e',
  warmWhite: '#fefcf8',
  sand:      '#f0ebe0',
  border:    '#f0e4dc',
  white:     '#ffffff',
  bg:        '#f5f0eb',
  danger:    '#ef4444',
};

// ── Price text ─────────────────────────────────────────────────
// ProductApiController::format() returns price AND price_min/price_max. A
// product priced as a range has price = 0, so reading only `price` showed no
// price at all. Same wording and rules as the Browse screen.
function fmtPeso(value: number | string): string {
  const n = Number(value) || 0;
  const hasCents = Math.round(n * 100) % 100 !== 0;
  return n.toLocaleString('en-PH', {
    minimumFractionDigits: hasCents ? 2 : 0,
    maximumFractionDigits: 2,
  });
}

function getProductPrice(p: any): string | null {
  if (!p) return null;
  const unit     = p.unit ? ` / ${p.unit}` : '';
  const price    = p.price != null ? Number(p.price) : null;
  const priceMin = p.price_min != null ? Number(p.price_min) : null;
  const priceMax = p.price_max != null ? Number(p.price_max) : null;
  const hasRealRange = (priceMin !== null && priceMin > 0) || (priceMax !== null && priceMax > 0);

  if (price !== null && price > 0) return `₱${fmtPeso(price)}${unit}`;
  if (hasRealRange) {
    if (priceMin !== null && priceMax !== null) {
      return priceMin === priceMax
        ? `₱${fmtPeso(priceMin)}${unit}`
        : `₱${fmtPeso(priceMin)} – ₱${fmtPeso(priceMax)}${unit}`;
    }
    if (priceMin !== null) return `From ₱${fmtPeso(priceMin)}${unit}`;
    if (priceMax !== null) return `Up to ₱${fmtPeso(priceMax)}${unit}`;
  }
  return null;
}

// ── Image Slider Hero ──────────────────────────────────────────
const ProductImageHero = memo(function ProductImageHero({
  images, product, onBack, insetTop, scrollY, focused, priceText,
}: {
  images: string[]; product: any; onBack: () => void;
  insetTop: number; scrollY: Animated.Value;
  focused: boolean; priceText: string | null;
}) {
  const flatRef = useRef<FlatList>(null);
  const timer   = useRef<ReturnType<typeof setInterval> | null>(null);
  const curr    = useRef(0);
  const [dot, setDot] = useState(0);
  const progress = useRef(new Animated.Value(0)).current;
  const animRef  = useRef<Animated.CompositeAnimation | null>(null);

  const startProgress = () => {
    progress.setValue(0);
    animRef.current = Animated.timing(progress, { toValue: 1, duration: 4000, useNativeDriver: true });
    animRef.current.start();
  };

  // Slides and the progress bar only run while this screen is on top.
  useEffect(() => {
    if (!images.length || !focused) return;
    startProgress();
    if (images.length <= 1) return;
    timer.current = setInterval(() => {
      curr.current = (curr.current + 1) % images.length;
      flatRef.current?.scrollToIndex({ index: curr.current, animated: true });
      setDot(curr.current);
      startProgress();
    }, 4000);
    return () => {
      if (timer.current) clearInterval(timer.current);
      if (animRef.current) animRef.current.stop();
    };
  }, [images, focused]);

  const onScroll = (e: any) => {
    const idx = Math.round(e.nativeEvent.contentOffset.x / SW);
    if (idx !== curr.current) { curr.current = idx; setDot(idx); startProgress(); }
  };

  const heroScale = scrollY.interpolate({ inputRange: [-100, 0], outputRange: [1.1, 1], extrapolate: 'clamp' });
  const inStock = product?.stock_quantity == null || product?.stock_quantity > 0;

  return (
    <View style={{ height: HERO_H, overflow: 'hidden' }}>
      <Animated.View style={[StyleSheet.absoluteFillObject, { transform: [{ scale: heroScale }] }]}>
        {images.length > 0 ? (
          <>
            <FlatList
              ref={flatRef} data={images} horizontal pagingEnabled
              showsHorizontalScrollIndicator={false}
              getItemLayout={(_, index) => ({ length: SW, offset: SW * index, index })}
              initialNumToRender={1}
              windowSize={3}
              onMomentumScrollEnd={onScroll}
              keyExtractor={(_, i) => `img-${i}`}
              renderItem={({ item }) => (
                <View style={{ width: SW, height: HERO_H }}>
                  <Image source={{ uri: item }} style={StyleSheet.absoluteFillObject} contentFit="cover" cachePolicy="memory-disk" transition={300} />
                  <LinearGradient colors={['rgba(0,0,0,0)', 'rgba(0,0,0,0.15)', 'rgba(0,0,0,0.75)']} locations={[0, 0.45, 1]} style={StyleSheet.absoluteFillObject} />
                </View>
              )}
            />
            {images.length > 1 && <View style={ih.dots}>{images.map((_, i) => <View key={i} style={[ih.dot, i === dot && ih.dotActive]} />)}</View>}
            {images.length > 1 && <View style={ih.progressTrack}><Animated.View style={[ih.progressBar, { transform: [{ translateX: progress.interpolate({ inputRange: [0, 1], outputRange: [-SW, 0] }) }] }]} /></View>}
            {images.length > 1 && <View style={[ih.counterPill, { top: insetTop + 10 }]}><Ionicons name="images-outline" size={11} color="rgba(255,255,255,0.85)" /><Text style={ih.counterTxt}>{dot + 1} / {images.length}</Text></View>}
          </>
        ) : (
          <LinearGradient colors={[T.coral, T.coralDk]} style={StyleSheet.absoluteFillObject}>
            <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}><Text style={{ fontSize: 80 }}>🛍️</Text></View>
            <LinearGradient colors={['rgba(0,0,0,0)', 'rgba(0,0,0,0.15)', 'rgba(0,0,0,0.75)']} locations={[0, 0.45, 1]} style={StyleSheet.absoluteFillObject} />
          </LinearGradient>
        )}
      </Animated.View>

      <TouchableOpacity style={[s.heroBack, { top: insetTop + 10 }]} onPress={onBack} activeOpacity={0.85}>
        <View style={s.heroBackCircle}><Ionicons name="arrow-back" size={20} color={T.white} /></View>
      </TouchableOpacity>

      <View style={[s.heroBadge, { top: insetTop + 10 }, { backgroundColor: inStock ? 'rgba(14,159,110,0.88)' : 'rgba(239,68,68,0.88)' }]}>
        <View style={s.heroBadgeDot} />
        <Text style={s.heroBadgeTxt}>{inStock ? 'In Stock' : 'Out of Stock'}</Text>
      </View>

      <View style={s.heroBottom}>
        <View style={s.heroTitleBlock}>
          {product?.category?.name || product?.category ? (
            <Text style={s.heroCat}>{typeof product.category === 'object' ? product.category.name : product.category}</Text>
          ) : null}
          <Text style={s.heroName} numberOfLines={3} adjustsFontSizeToFit minimumFontScale={0.7}>{product?.name}</Text>
          {product?.barangay && (
            <View style={s.heroLocRow}>
              <Ionicons name="location" size={12} color="rgba(255,255,255,0.8)" />
              <Text style={s.heroLoc} numberOfLines={1}>{product.barangay}, Opol</Text>
            </View>
          )}
        </View>
        {priceText ? (
          <View style={s.heroPriceBadge}>
            <Text style={s.heroPriceTxt}>{priceText}</Text>
          </View>
        ) : null}
      </View>
    </View>
  );
});

export default function ProductDetailScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const { id }  = useLocalSearchParams<{ id: string }>();

  const [product, setProduct] = useState<any>(null);
  const [loading, setLoading] = useState(true);
  const [error,   setError]   = useState(false);

  // True only while this screen is the one being shown (drives the slideshow).
  const [focused, setFocused] = useState(true);
  useFocusEffect(useCallback(() => {
    setFocused(true);
    return () => setFocused(false);
  }, []));

  const goBack = useCallback(() => { router.back(); }, [router]);

  const scrollY = useRef(new Animated.Value(0)).current;
  const headerOpacity = scrollY.interpolate({ inputRange: [HERO_H - 100, HERO_H - 30], outputRange: [0, 1], extrapolate: 'clamp' });

  const load = useCallback(async () => {
    if (!id) return;
    try {
      const res = await productsApi.show(id);
      setProduct(res.data?.data ?? res.data);
    } catch { setError(true); }
    finally { setLoading(false); }
  }, [id]);

  useEffect(() => { load(); }, [load]);

  if (loading) return <View style={s.center}><ActivityIndicator size="large" color={T.coral} /></View>;
  if (error || !product) return (
    <View style={s.center}>
      <Text style={{ fontSize: 52 }}>😕</Text>
      <Text style={s.errTitle}>Product not found</Text>
      <TouchableOpacity style={s.errBtn} onPress={() => router.back()}><Text style={s.errBtnTxt}>Go Back</Text></TouchableOpacity>
    </View>
  );

  const images: string[] = [];
  if (product.images?.length) {
    product.images.forEach((i: any) => { const url = i.url ?? i.image_url ?? i; if (typeof url === 'string') images.push(url); });
  }
  if (product.image_url && !images.includes(product.image_url)) images.unshift(product.image_url);

  const categoryName = typeof product.category === 'object' ? product.category?.name : product.category;
  const priceText    = getProductPrice(product);
  const inStock      = product.stock_quantity == null || product.stock_quantity > 0;
  const hasPhone     = !!product.contact_phone;
  const hasMap       = !!product.latitude && !!product.longitude;

  // ── Get Route: opens in-app Mapbox map and auto-starts directions ──────────
  // Passes getRoute=true so the map screen skips the popup and fires
  // requestRoute() immediately using your existing Mapbox directions system.
  const handleGetRoute = () => {
    router.push(
      `/(tourist)/map?lat=${product.latitude}&lng=${product.longitude}&name=${encodeURIComponent(product.name)}&getRoute=true` as any
    );
  };

  return (
    <View style={s.root}>
      <StatusBar barStyle="light-content" />

      <Animated.View style={[s.stickyHeader, { paddingTop: insets.top, opacity: headerOpacity }]}>
        <LinearGradient colors={[T.coral, T.coralDk]} style={StyleSheet.absoluteFillObject} />
        <TouchableOpacity style={s.stickyBack} onPress={goBack}>
          <Ionicons name="arrow-back" size={20} color={T.white} />
        </TouchableOpacity>
        <Text style={s.stickyTitle} numberOfLines={1}>{product.name}</Text>
        <View style={{ width: 42 }} />
      </Animated.View>

      <Animated.ScrollView
        showsVerticalScrollIndicator={false}
        onScroll={Animated.event([{ nativeEvent: { contentOffset: { y: scrollY } } }], { useNativeDriver: true })}
        scrollEventThrottle={16}
        contentContainerStyle={{ paddingBottom: 60 }}
      >
        <ProductImageHero images={images} product={product} onBack={goBack} insetTop={insets.top} scrollY={scrollY} focused={focused} priceText={priceText} />

        <View style={s.content}>
          <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginBottom: 16 }} contentContainerStyle={{ gap: 8 }}>
            {priceText ? (
              <View style={[s.pill, { backgroundColor: T.coral + '15' }]}>
                <Ionicons name="pricetag-outline" size={12} color={T.coral} />
                <Text style={[s.pillTxt, { color: T.coral }]}>{priceText}</Text>
              </View>
            ) : null}
            {categoryName && (
              <View style={[s.pill, { backgroundColor: '#e0f2fe' }]}>
                <Ionicons name="grid-outline" size={12} color="#0284c7" />
                <Text style={[s.pillTxt, { color: '#0284c7' }]}>{categoryName}</Text>
              </View>
            )}
            {product.stock_quantity != null && (
              <View style={[s.pill, { backgroundColor: inStock ? T.success + '15' : T.danger + '12' }]}>
                <Ionicons name="cube-outline" size={12} color={inStock ? T.success : T.danger} />
                <Text style={[s.pillTxt, { color: inStock ? T.success : T.danger }]}>
                  {inStock ? `${product.stock_quantity} in stock` : 'Out of stock'}
                </Text>
              </View>
            )}
          </ScrollView>

          <View style={s.actionRow}>
            {hasMap && (
              <TouchableOpacity style={s.actionBtn} onPress={handleGetRoute} activeOpacity={0.85}>
                <LinearGradient colors={[T.coral, T.coralDk]} style={s.actionBtnInner} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                  <Ionicons name="navigate" size={17} color={T.white} />
                  <Text style={s.actionBtnTxt}>Get Route</Text>
                </LinearGradient>
              </TouchableOpacity>
            )}
            {hasPhone && (
              <TouchableOpacity style={s.actionBtnOutline} onPress={() => Linking.openURL(`tel:${product.contact_phone}`)} activeOpacity={0.85}>
                <Ionicons name="call-outline" size={17} color={T.coral} />
                <Text style={s.actionBtnOutlineTxt}>Call</Text>
              </TouchableOpacity>
            )}
          </View>

          <View style={s.divider} />

          {product.description ? (
            <View style={s.section}>
              <Text style={s.sectionTitle}>About</Text>
              <Text style={s.description}>{product.description}</Text>
            </View>
          ) : null}

          <View style={s.detailCard}>
            <Text style={s.detailCardTitle}>📋 Details</Text>
            {[
              { icon: 'pricetag-outline', label: 'Price',    value: priceText },
              { icon: 'grid-outline',     label: 'Category', value: categoryName },
              { icon: 'cube-outline',     label: 'Stock',    value: product.stock_quantity != null ? `${product.stock_quantity} unit${product.stock_quantity !== 1 ? 's' : ''}` : null },
              { icon: 'location-outline', label: 'Location', value: product.barangay ? `${product.barangay}, Opol` : null },
              { icon: 'person-outline',   label: 'Contact',  value: product.contact_person },
              { icon: 'call-outline',     label: 'Phone',    value: product.contact_phone },
              { icon: 'mail-outline',     label: 'Email',    value: product.contact_email },
            ].filter(d => d.value).map(d => (
              <View key={d.label} style={s.detailRow}>
                <View style={s.detailIcon}><Ionicons name={d.icon as any} size={15} color={T.coral} /></View>
                <View style={{ flex: 1 }}>
                  <Text style={s.detailLabel}>{d.label}</Text>
                  <Text style={s.detailValue}>{d.value}</Text>
                </View>
              </View>
            ))}
          </View>
        </View>
      </Animated.ScrollView>
    </View>
  );
}

const ih = StyleSheet.create({
  dots:          { position: 'absolute', bottom: 40, right: 16, flexDirection: 'column', gap: 5 },
  dot:           { width: 3, height: 3, borderRadius: 2, backgroundColor: 'rgba(255,255,255,0.3)' },
  dotActive:     { height: 18, backgroundColor: T.coral },
  progressTrack: { position: 'absolute', bottom: 28, left: 0, right: 0, height: 2, backgroundColor: 'rgba(255,255,255,0.1)', overflow: 'hidden' },
  progressBar:   { width: '100%', height: 2, backgroundColor: T.coral, opacity: 0.85 },
  counterPill:   { position: 'absolute', right: 14, flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(0,0,0,0.45)', borderRadius: 999, paddingHorizontal: 9, paddingVertical: 5 },
  counterTxt:    { color: 'rgba(255,255,255,0.9)', fontSize: 11, fontWeight: '700' },
});

const s = StyleSheet.create({
  root:   { flex: 1, backgroundColor: T.bg },
  center: { flex: 1, justifyContent: 'center', alignItems: 'center', gap: 10 },
  errTitle: { fontSize: 18, fontWeight: '700', color: T.ink },
  errBtn:   { marginTop: 12, backgroundColor: T.coral, borderRadius: 999, paddingHorizontal: 28, paddingVertical: 11 },
  errBtnTxt:{ color: T.white, fontWeight: '700', fontSize: 14 },
  stickyHeader: { position: 'absolute', top: 0, left: 0, right: 0, zIndex: 99, flexDirection: 'row', alignItems: 'center', paddingHorizontal: 16, paddingBottom: 12 },
  stickyBack:   { width: 42, height: 42, borderRadius: 21, justifyContent: 'center', alignItems: 'center' },
  stickyTitle:  { flex: 1, color: T.white, fontWeight: '800', fontSize: 15, textAlign: 'center' },
  heroBack:       { position: 'absolute', left: 16, zIndex: 10 },
  heroBackCircle: { width: 40, height: 40, borderRadius: 20, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'center', alignItems: 'center' },
  heroBadge:      { position: 'absolute', right: 16, zIndex: 10, flexDirection: 'row', alignItems: 'center', gap: 5, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 5 },
  heroBadgeDot:   { width: 5, height: 5, borderRadius: 3, backgroundColor: T.white },
  heroBadgeTxt:   { color: T.white, fontSize: 11, fontWeight: '700' },
  heroBottom:      { position: 'absolute', bottom: 0, left: 0, right: 0, flexDirection: 'row', alignItems: 'flex-end', paddingHorizontal: 16, paddingBottom: 36, gap: 10 },
  heroTitleBlock:  { flex: 1 },
  heroCat:         { fontSize: 10, fontWeight: '700', color: 'rgba(255,255,255,0.72)', textTransform: 'uppercase', letterSpacing: 0.6, marginBottom: 5 },
  heroName:        { color: T.white, fontWeight: '800', fontSize: 26, lineHeight: 32, textShadowColor: 'rgba(0,0,0,0.6)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 6, marginBottom: 5 },
  heroLocRow:      { flexDirection: 'row', alignItems: 'center', gap: 4 },
  heroLoc:         { color: 'rgba(255,255,255,0.8)', fontSize: 12 },
  heroPriceBadge:  { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(0,0,0,0.55)', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6, marginBottom: 4 },
  heroPriceTxt:    { color: T.white, fontWeight: '800', fontSize: 14 },
  content:     { backgroundColor: T.bg, borderTopLeftRadius: 28, borderTopRightRadius: 28, marginTop: -20, paddingHorizontal: 16, paddingTop: 20 },
  pill:    { flexDirection: 'row', alignItems: 'center', gap: 5, backgroundColor: T.coral + '12', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 5 },
  pillTxt: { color: T.coral, fontSize: 11, fontWeight: '700' },
  actionRow:           { flexDirection: 'row', gap: 10, marginBottom: 4, flexWrap: 'wrap' },
  actionBtn:           { flex: 1, borderRadius: 14, overflow: 'hidden', minWidth: 120 },
  actionBtnInner:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 13 },
  actionBtnTxt:        { color: T.white, fontWeight: '700', fontSize: 13 },
  actionBtnOutline:    { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 16, paddingVertical: 13, borderRadius: 14, borderWidth: 1.5, borderColor: T.coral + '60' },
  actionBtnOutlineTxt: { color: T.coral, fontWeight: '700', fontSize: 13 },
  divider:      { height: 1, backgroundColor: T.border, marginVertical: 20 },
  section:      { marginBottom: 24 },
  sectionTitle: { fontSize: 17, fontWeight: '800', color: T.ink, marginBottom: 10 },
  description:  { color: T.ink2, fontSize: 14, lineHeight: 23 },
  detailCard:      { backgroundColor: T.white, borderRadius: 18, padding: 16, marginBottom: 24, gap: 14, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 10, elevation: 3 },
  detailCardTitle: { fontSize: 14, fontWeight: '700', color: T.ink, marginBottom: 4 },
  detailRow:       { flexDirection: 'row', alignItems: 'flex-start', gap: 12 },
  detailIcon:      { width: 36, height: 36, borderRadius: 10, backgroundColor: T.coral + '12', justifyContent: 'center', alignItems: 'center', flexShrink: 0 },
  detailLabel:     { color: T.ink3, fontSize: 11, fontWeight: '600', marginBottom: 2, textTransform: 'uppercase', letterSpacing: 0.4 },
  detailValue:     { color: T.ink, fontSize: 13, fontWeight: '600', marginTop: 1 },
});