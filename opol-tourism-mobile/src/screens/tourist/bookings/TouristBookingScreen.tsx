import React, { useState, useEffect, useCallback, useRef } from 'react';
import {
  View, Text, FlatList, TouchableOpacity, StyleSheet,
  ActivityIndicator, RefreshControl, Animated,
  Dimensions, ScrollView, Platform,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router } from 'expo-router';
import { bookingApi } from '../../../services/api';

const { height: SH } = Dimensions.get('window');

const T = {
  coral:     '#e85d4f',
  coralDark: '#c73e2f',
  teal:      '#e85d4f',   // ← updated
  tealLight: '#c73e2f',   // ← updated
  ink:       '#2d1f1c',
  ink2:      '#5c4038',
  ink3:      '#9b7b6e',
  warmWhite: '#fefcf8',
  sand:      '#fff0ee',   // ← updated
  border:    '#fce4e1',   // ← updated
  success:   '#0e9f6e',
  white:     '#ffffff',
  bg:        '#fff8f7',   // ← updated
  amber:     '#f59e0b',
  amberBg:   '#fef3c7',
  red:       '#ef4444',
  redBg:     '#fee2e2',
  purple:    '#7c3aed',
  purpleBg:  '#ede9fe',
  blue:      '#3b82f6',
  blueBg:    '#dbeafe',
};

const STATUS_CONFIG = {
  pending:   { color: T.amber,     bg: T.amberBg,  label: 'Pending',   icon: 'time-outline' },
  approved:  { color: T.coral,     bg: '#fee2d5',  label: 'Approved',  icon: 'checkmark-circle-outline' }, // ← updated
  rejected:  { color: T.red,       bg: T.redBg,    label: 'Rejected',  icon: 'close-circle-outline' },
  completed: { color: T.purple,    bg: T.purpleBg, label: 'Completed', icon: 'ribbon-outline' },
  paid:      { color: T.blue,      bg: T.blueBg,   label: 'Paid',      icon: 'card-outline' },
};

const TYPE_CONFIG = {
  package:      { label: 'Package',      icon: '🗺️', color: T.coral     }, // ← updated
  custom:       { label: 'Custom',       icon: '✏️', color: T.coralDark },
  service_only: { label: 'Service Only', icon: '⚙️', color: T.amber     },
};

const TYPE_ROUTES: Record<string, string> = {
  package:      '/(tourist)/bookings/PackageBookingScreen',
  custom:       '/(tourist)/bookings/CustomBookingScreen',
  service_only: '/(tourist)/bookings/ServiceBookingScreen',
};

function BookingTypeSheet({ visible, onClose }: { visible: boolean; onClose: () => void }) {
  const slideAnim = useRef(new Animated.Value(400)).current;
  const fadeAnim  = useRef(new Animated.Value(0)).current;

  useEffect(() => {
    if (visible) {
      Animated.parallel([
        Animated.timing(fadeAnim,  { toValue: 1, duration: 200, useNativeDriver: true }),
        Animated.spring(slideAnim, { toValue: 0, tension: 70, friction: 12, useNativeDriver: true }),
      ]).start();
    } else {
      Animated.parallel([
        Animated.timing(fadeAnim,  { toValue: 0, duration: 160, useNativeDriver: true }),
        Animated.timing(slideAnim, { toValue: 400, duration: 180, useNativeDriver: true }),
      ]).start();
    }
  }, [visible]);

  if (!visible) return null;

  const types = [
    {
      key:   'package',
      icon:  '🗺️',
      title: 'Package Booking',
      desc:  'Choose from ready-made tour packages with spots & inclusions.',
      color: T.coral,       // ← updated
      bg:    '#fee2d5',     // ← updated
      route: TYPE_ROUTES.package,
    },
    {
      key:   'custom',
      icon:  '✏️',
      title: 'Custom Booking',
      desc:  'Build your own tour — pick 1 to 3 spots, a guide & add-on services.',
      color: T.coralDark,   // ← updated
      bg:    '#fce4e1',     // ← updated
      route: TYPE_ROUTES.custom,
    },
    {
      key:   'service_only',
      icon:  '⚙️',
      title: 'Services Only',
      desc:  'Book a single local service from our providers.',
      color: T.amber,
      bg:    T.amberBg,
      route: TYPE_ROUTES.service_only,
    },
  ];

  return (
    <Animated.View style={[StyleSheet.absoluteFillObject, { opacity: fadeAnim, zIndex: 999 }]}>
      <TouchableOpacity
        style={[StyleSheet.absoluteFillObject, { backgroundColor: 'rgba(0,0,0,0.45)' }]}
        activeOpacity={1}
        onPress={onClose}
      />
      <Animated.View style={[sh.sheet, { transform: [{ translateY: slideAnim }] }]}>
        <View style={sh.handle} />
        <Text style={sh.sheetTitle}>What would you like to book?</Text>
        <Text style={sh.sheetSub}>Choose a booking type to get started</Text>

        <View style={sh.typeList}>
          {types.map(t => (
            <TouchableOpacity
              key={t.key}
              style={sh.typeCard}
              onPress={() => { onClose(); router.push(t.route as any); }}
              activeOpacity={0.8}
            >
              <View style={[sh.typeIconBox, { backgroundColor: t.bg }]}>
                <Text style={sh.typeIcon}>{t.icon}</Text>
              </View>
              <View style={sh.typeInfo}>
                <Text style={[sh.typeTitle, { color: t.color }]}>{t.title}</Text>
                <Text style={sh.typeDesc}>{t.desc}</Text>
              </View>
              <Ionicons name="chevron-forward" size={18} color={T.ink3} />
            </TouchableOpacity>
          ))}
        </View>

        <TouchableOpacity style={sh.cancelBtn} onPress={onClose}>
          <Text style={sh.cancelTxt}>Cancel</Text>
        </TouchableOpacity>
      </Animated.View>
    </Animated.View>
  );
}

function BookingCard({ item }: { item: any }) {
  const st = STATUS_CONFIG[item.status as keyof typeof STATUS_CONFIG] || STATUS_CONFIG.pending;
  const tp = TYPE_CONFIG[item.booking_type as keyof typeof TYPE_CONFIG] || TYPE_CONFIG.custom;

  return (
    <View style={[c.card, { borderLeftColor: st.color }]}>
      <View style={c.cardTop}>
        <View style={[c.typePill, { backgroundColor: tp.color + '18' }]}>
          <Text style={c.typePillIcon}>{tp.icon}</Text>
          <Text style={[c.typePillTxt, { color: tp.color }]}>{tp.label}</Text>
        </View>
        <View style={[c.statusPill, { backgroundColor: st.bg }]}>
          <Ionicons name={st.icon as any} size={11} color={st.color} />
          <Text style={[c.statusTxt, { color: st.color }]}>{st.label}</Text>
        </View>
      </View>

      <Text style={c.cardLabel} numberOfLines={1}>{item.label}</Text>

      <View style={c.cardMeta}>
        <View style={c.cardMetaLeft}>
          <Ionicons name="calendar-outline" size={12} color={T.ink3} />
          <Text style={c.cardMetaTxt}>{item.booking_date}</Text>
        </View>
        <Text style={[c.cardTotal, { color: tp.color }]}>
          ₱{Number(item.total_price).toLocaleString()}
        </Text>
      </View>

      {item.status === 'rejected' && item.rejection_reason && (
        <View style={c.rejectionBox}>
          <Ionicons name="alert-circle-outline" size={13} color={T.red} />
          <Text style={c.rejectionTxt} numberOfLines={3}>{item.rejection_reason}</Text>
        </View>
      )}

      <View style={c.actionRow}>
        {item.status === 'rejected' && (
          <TouchableOpacity
            style={[c.actionBtn, { backgroundColor: T.amberBg, borderColor: T.amber }]}
            onPress={() => router.push(`${TYPE_ROUTES[item.booking_type]}?resubmit=${item.id}` as any)}
            activeOpacity={0.8}
          >
            <Ionicons name="refresh-outline" size={14} color={T.amber} />
            <Text style={[c.actionTxt, { color: '#b45309' }]}>Resubmit</Text>
          </TouchableOpacity>
        )}
        {item.status === 'approved' && (
          <TouchableOpacity
            style={[c.actionBtn, { backgroundColor: T.coral, borderColor: T.coral, flex: 1 }]}
            onPress={() => router.push(`/(tourist)/bookings/PaymentScreen?booking_id=${item.id}` as any)}
            activeOpacity={0.8}
          >
            <Ionicons name="card-outline" size={14} color={T.white} />
            <Text style={[c.actionTxt, { color: T.white }]}>Proceed to Payment</Text>
          </TouchableOpacity>
        )}
        <TouchableOpacity
          style={[c.actionBtn, { backgroundColor: T.sand, borderColor: T.border }]}
          onPress={() => router.push(`/(tourist)/bookings/BookingDetailScreen?id=${item.id}` as any)}
          activeOpacity={0.8}
        >
          <Ionicons name="eye-outline" size={14} color={T.ink3} />
          <Text style={[c.actionTxt, { color: T.ink3 }]}>View</Text>
        </TouchableOpacity>
      </View>
    </View>
  );
}

function FilterChip({ label, active, onPress, color }: {
  label: string; active: boolean; onPress: () => void; color: string;
}) {
  return (
    <TouchableOpacity
      style={[f.chip, active && { backgroundColor: color || T.coral, borderColor: color || T.coral }]}
      onPress={onPress}
      activeOpacity={0.8}
    >
      <Text style={[f.chipTxt, active && { color: T.white }]}>{label}</Text>
    </TouchableOpacity>
  );
}

export default function TouristBookingScreen() {
  const insets = useSafeAreaInsets();

  const [bookings,     setBookings]     = useState<any[]>([]);
  const [loading,      setLoading]      = useState(false);
  const [refreshing,   setRefreshing]   = useState(false);
  const [sheetVisible, setSheetVisible] = useState(false);
  const [typeFilter,   setTypeFilter]   = useState('all');
  const [statusFilter, setStatusFilter] = useState('all');

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await bookingApi.mine();
      setBookings(res.data?.data ?? []);
    } catch (e) {
      console.warn('BookingScreen load error', e);
      setBookings([]);
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => { load(); }, [load]);

  const filtered = bookings.filter(b => {
    const typeMatch   = typeFilter   === 'all' || b.booking_type === typeFilter;
    const statusMatch = statusFilter === 'all' || b.status       === statusFilter;
    return typeMatch && statusMatch;
  });

  const pendingCount  = bookings.filter(b => b.status === 'pending').length;
  const approvedCount = bookings.filter(b => b.status === 'approved').length;
  const totalCount    = bookings.length;

  const TYPE_FILTERS = [
    { key: 'all',          label: 'All Types',    color: T.ink       },
    { key: 'package',      label: '🗺️ Package',   color: T.coral     },
    { key: 'custom',       label: '✏️ Custom',     color: T.coralDark },
    { key: 'service_only', label: '⚙️ Service',    color: T.amber     },
  ];

  const STATUS_FILTERS = [
    { key: 'all',       label: 'All Status', color: T.ink    },
    { key: 'pending',   label: 'Pending',    color: T.amber  },
    { key: 'approved',  label: 'Approved',   color: T.coral  },
    { key: 'rejected',  label: 'Rejected',   color: T.red    },
    { key: 'completed', label: 'Completed',  color: T.purple },
    { key: 'paid',      label: 'Paid',       color: T.blue   },
  ];

  return (
    <View style={s.root}>
      <LinearGradient colors={['#7a1a1a', '#c73e2f']} style={[s.header, { paddingTop: insets.top + 12 }]}>
        <View style={s.headerRow}>
          <View>
            <Text style={s.headerTitle}>
              <Text style={{ fontWeight: '800', color: T.white }}>My </Text>
              <Text style={{ fontStyle: 'italic', color: 'rgba(255,255,255,0.75)' }}>Bookings.</Text>
            </Text>
            <Text style={s.headerSub}>Opol Tourism</Text>
          </View>
          <TouchableOpacity style={s.bookNowBtn} onPress={() => setSheetVisible(true)} activeOpacity={0.85}>
            <LinearGradient colors={['rgba(255,255,255,0.25)', 'rgba(255,255,255,0.1)']} style={s.bookNowGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
              <Ionicons name="add" size={16} color={T.white} />
              <Text style={s.bookNowTxt}>Book Now</Text>
            </LinearGradient>
          </TouchableOpacity>
        </View>

        <View style={s.statsRow}>
          <View style={s.statBox}>
            <Text style={s.statNum}>{totalCount}</Text>
            <Text style={s.statLbl}>Total</Text>
          </View>
          <View style={s.statDivider} />
          <View style={s.statBox}>
            <Text style={[s.statNum, { color: T.amber }]}>{pendingCount}</Text>
            <Text style={s.statLbl}>Pending</Text>
          </View>
          <View style={s.statDivider} />
          <View style={s.statBox}>
            <Text style={[s.statNum, { color: 'rgba(255,255,255,0.85)' }]}>{approvedCount}</Text>
            <Text style={s.statLbl}>Approved</Text>
          </View>
        </View>
      </LinearGradient>

      <View style={s.filtersWrap}>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={f.row}>
          {TYPE_FILTERS.map(ft => (
            <FilterChip key={ft.key} label={ft.label} active={typeFilter === ft.key} onPress={() => setTypeFilter(ft.key)} color={ft.color} />
          ))}
        </ScrollView>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={[f.row, { paddingTop: 0 }]}>
          {STATUS_FILTERS.map(fs => (
            <FilterChip key={fs.key} label={fs.label} active={statusFilter === fs.key} onPress={() => setStatusFilter(fs.key)} color={fs.color} />
          ))}
        </ScrollView>
      </View>

      {loading ? (
        <View style={s.center}><ActivityIndicator size="large" color={T.coral} /></View>
      ) : (
        <FlatList
          data={filtered}
          keyExtractor={item => item.id}
          contentContainerStyle={s.listContent}
          showsVerticalScrollIndicator={false}
          refreshControl={
            <RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={T.coral} />
          }
          ListEmptyComponent={
            <View style={s.emptyBox}>
              <Text style={s.emptyIcon}>🗓️</Text>
              <Text style={s.emptyTitle}>No bookings found</Text>
              <Text style={s.emptySub}>
                {typeFilter !== 'all' || statusFilter !== 'all' ? 'Try changing your filters' : 'Tap Book Now to get started'}
              </Text>
              {(typeFilter !== 'all' || statusFilter !== 'all') && (
                <TouchableOpacity style={s.clearBtn} onPress={() => { setTypeFilter('all'); setStatusFilter('all'); }}>
                  <Text style={s.clearBtnTxt}>Clear Filters</Text>
                </TouchableOpacity>
              )}
            </View>
          }
          renderItem={({ item }) => <BookingCard item={item} />}
        />
      )}

      <BookingTypeSheet visible={sheetVisible} onClose={() => setSheetVisible(false)} />
    </View>
  );
}

const s = StyleSheet.create({
  root:        { flex: 1, backgroundColor: T.bg },
  center:      { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:      { paddingHorizontal: 20, paddingBottom: 18 },
  headerRow:   { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 16 },
  headerTitle: { fontSize: 24, lineHeight: 30 },
  headerSub:   { color: 'rgba(255,255,255,0.55)', fontSize: 11, marginTop: 1 },
  bookNowBtn:  { borderRadius: 20, overflow: 'hidden', borderWidth: 1.5, borderColor: 'rgba(255,255,255,0.4)' },
  bookNowGrad: { flexDirection: 'row', alignItems: 'center', gap: 5, paddingHorizontal: 16, paddingVertical: 10 },
  bookNowTxt:  { color: T.white, fontWeight: '800', fontSize: 13 },
  statsRow:    { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.1)', borderRadius: 14, padding: 12, alignItems: 'center' },
  statBox:     { flex: 1, alignItems: 'center' },
  statNum:     { fontSize: 22, fontWeight: '800', color: T.white },
  statLbl:     { fontSize: 10, color: 'rgba(255,255,255,0.6)', marginTop: 1, fontWeight: '600' },
  statDivider: { width: 1, height: 32, backgroundColor: 'rgba(255,255,255,0.2)' },
  filtersWrap: { backgroundColor: T.warmWhite, paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: T.border },
  listContent: { padding: 16, paddingBottom: 100, gap: 10 },
  emptyBox:    { alignItems: 'center', paddingTop: 60, gap: 8 },
  emptyIcon:   { fontSize: 52 },
  emptyTitle:  { fontSize: 17, fontWeight: '700', color: T.ink },
  emptySub:    { fontSize: 13, color: T.ink3, textAlign: 'center' },
  clearBtn:    { marginTop: 8, backgroundColor: T.coral, borderRadius: 20, paddingHorizontal: 20, paddingVertical: 8 },
  clearBtnTxt: { color: T.white, fontWeight: '700', fontSize: 13 },
});

const f = StyleSheet.create({
  row:     { paddingHorizontal: 16, paddingVertical: 6, gap: 6, flexDirection: 'row' },
  chip:    { paddingHorizontal: 12, paddingVertical: 6, borderRadius: 20, backgroundColor: T.sand, borderWidth: 1.5, borderColor: T.border },
  chipTxt: { fontSize: 12, fontWeight: '600', color: T.ink2 },
});

const c = StyleSheet.create({
  card:         { backgroundColor: T.white, borderRadius: 16, padding: 14, borderLeftWidth: 4, gap: 8, elevation: 2, shadowColor: '#000', shadowOffset: { width: 0, height: 1 }, shadowOpacity: 0.07, shadowRadius: 4 },
  cardTop:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  typePill:     { flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 8, paddingVertical: 4, borderRadius: 8 },
  typePillIcon: { fontSize: 11 },
  typePillTxt:  { fontSize: 11, fontWeight: '700' },
  statusPill:   { flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 8, paddingVertical: 4, borderRadius: 8 },
  statusTxt:    { fontSize: 11, fontWeight: '700' },
  cardLabel:    { fontSize: 15, fontWeight: '800', color: T.ink, letterSpacing: -0.2 },
  cardMeta:     { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  cardMetaLeft: { flexDirection: 'row', alignItems: 'center', gap: 4 },
  cardMetaTxt:  { fontSize: 12, color: T.ink3 },
  cardTotal:    { fontSize: 15, fontWeight: '800' },
  rejectionBox: { flexDirection: 'row', alignItems: 'flex-start', gap: 6, backgroundColor: T.redBg, borderRadius: 10, padding: 10 },
  rejectionTxt: { flex: 1, fontSize: 12, color: '#991b1b', lineHeight: 17 },
  actionRow:    { flexDirection: 'row', gap: 8, marginTop: 2 },
  actionBtn:    { flexDirection: 'row', alignItems: 'center', gap: 5, paddingHorizontal: 12, paddingVertical: 7, borderRadius: 10, borderWidth: 1.5 },
  actionTxt:    { fontSize: 12, fontWeight: '700' },
});

const sh = StyleSheet.create({
  sheet:       { position: 'absolute', bottom: 0, left: 0, right: 0, backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, paddingHorizontal: 20, paddingBottom: Platform.OS === 'ios' ? 40 : 24 },
  handle:      { width: 40, height: 4, borderRadius: 2, backgroundColor: T.border, alignSelf: 'center', marginTop: 12, marginBottom: 8 },
  sheetTitle:  { fontSize: 20, fontWeight: '800', color: T.ink, textAlign: 'center', marginBottom: 4 },
  sheetSub:    { fontSize: 13, color: T.ink3, textAlign: 'center', marginBottom: 16 },
  typeList:    { gap: 10 },
  typeCard:    { flexDirection: 'row', alignItems: 'center', backgroundColor: T.sand, borderRadius: 16, padding: 14, gap: 12 },
  typeIconBox: { width: 52, height: 52, borderRadius: 14, alignItems: 'center', justifyContent: 'center' },
  typeIcon:    { fontSize: 24 },
  typeInfo:    { flex: 1 },
  typeTitle:   { fontSize: 15, fontWeight: '800', marginBottom: 2 },
  typeDesc:    { fontSize: 12, color: T.ink3, lineHeight: 17 },
  cancelBtn:   { alignItems: 'center', paddingVertical: 16, marginTop: 8 },
  cancelTxt:   { fontSize: 14, fontWeight: '600', color: T.ink3 },
});