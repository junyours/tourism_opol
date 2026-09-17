import React, { useState, useEffect, useCallback } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity, FlatList,
  ActivityIndicator, RefreshControl, TextInput, ScrollView,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter } from 'expo-router';
import { providerApi } from '../../../src/services/providerApi';
import { BASE_URL } from '../../../src/services/api';

const T = {
  coral:   '#e85d4f',
  coralDk: '#c73e2f',
  success: '#0e9f6e',
  ink:     '#2d1f1c',
  ink2:    '#5c4038',
  ink3:    '#9b7b6e',
  sand:    '#fff0ee',
  border:  '#fce4e1',
  white:   '#ffffff',
  bg:      '#fff8f7',
};

function resolveImage(url?: string | null): string | null {
  if (!url) return null;
  if (url.startsWith('http')) return url;
  return `${BASE_URL.replace(/\/api.*$/, '')}/storage/${url}`;
}

export default function ServiceAvailabilityListScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();

  const [services, setServices]     = useState<any[]>([]);
  const [loading, setLoading]       = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [search, setSearch]         = useState('');
  const [typeFilter, setTypeFilter] = useState<'all' | 'transport' | 'other'>('all');

  const load = useCallback(async () => {
    try {
      const res = await providerApi.getMyServices();
      const data = res.data?.data ?? res.data ?? [];
      setServices(Array.isArray(data) ? data : []);
    } catch (err) {
      console.warn('Failed to load services:', err);
    }
    setLoading(false);
    setRefreshing(false);
  }, []);

  useEffect(() => { load(); }, [load]);

  const isTransportService = (s: any) => s.base_fare != null || s.price_per_km != null;

  const filtered = services.filter(s => {
    const matchesSearch = search.trim() === '' || s.name?.toLowerCase().includes(search.toLowerCase());
    const matchesType =
      typeFilter === 'all' ? true :
      typeFilter === 'transport' ? isTransportService(s) :
      !isTransportService(s);
    return matchesSearch && matchesType;
  });

  const openServiceCalendar = (service: any) => {
    router.push({
      pathname: '/(provider)/availability/[serviceId]',
      params: {
        serviceId: service.id,
        serviceName: service.name,
        isTransport: isTransportService(service) ? '1' : '0',
      },
    } as any);
  };

  if (loading) {
    return (
      <View style={s.center}>
        <ActivityIndicator size="large" color={T.coral} />
      </View>
    );
  }

  return (
    <View style={[s.root, { paddingTop: insets.top }]}>
      <LinearGradient colors={['#7a1a1a', '#c73e2f']} style={s.header}>
        <View style={s.headerRow}>
          <TouchableOpacity style={s.backBtn} onPress={() => router.replace('/(provider)/profile' as any)}>
            <Ionicons name="arrow-back" size={22} color={T.white} />
          </TouchableOpacity>
          <Text style={s.headerTitle}>Availability</Text>
          <View style={{ width: 42 }} />
        </View>
        <Text style={s.headerSub}>Pick a service to manage its own schedule</Text>
      </LinearGradient>

      <View style={s.searchWrap}>
        <Ionicons name="search-outline" size={16} color={T.ink3} />
        <TextInput
          style={s.searchInput}
          placeholder="Search your services..."
          placeholderTextColor={T.ink3}
          value={search}
          onChangeText={setSearch}
        />
      </View>

      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={s.filterRow} style={{ flexGrow: 0 }}>
        {([
          { key: 'all' as const,       label: 'All' },
          { key: 'transport' as const, label: 'Transportation' },
          { key: 'other' as const,     label: 'Other Services' },
        ]).map(f => (
          <TouchableOpacity
            key={f.key}
            style={[s.filterChip, typeFilter === f.key && s.filterChipActive]}
            onPress={() => setTypeFilter(f.key)}
          >
            <Text style={[s.filterChipTxt, typeFilter === f.key && { color: T.white }]}>{f.label}</Text>
          </TouchableOpacity>
        ))}
      </ScrollView>

      <FlatList
        data={filtered}
        keyExtractor={item => item.id}
        contentContainerStyle={s.list}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={T.coral} />
        }
        ListEmptyComponent={
          <View style={s.empty}>
            <Ionicons name="calendar-outline" size={44} color={T.ink3} />
            <Text style={s.emptyTitle}>No services found</Text>
            <Text style={s.emptySub}>
              {services.length === 0 ? "You haven't added any services yet." : 'Try a different search or filter.'}
            </Text>
          </View>
        }
        renderItem={({ item }) => {
          const imgUrl = resolveImage(item.image_url);
          const isTransport = isTransportService(item);
          return (
            <TouchableOpacity style={s.card} onPress={() => openServiceCalendar(item)} activeOpacity={0.85}>
              <View style={s.imgWrap}>
                {imgUrl
                  ? <Image source={{ uri: imgUrl }} style={s.img} contentFit="cover" />
                  : <View style={s.imgFallback}><Ionicons name="storefront-outline" size={20} color={T.ink3} /></View>
                }
              </View>
              <View style={{ flex: 1 }}>
                <Text style={s.cardName} numberOfLines={1}>{item.name}</Text>
                <View style={s.cardMetaRow}>
                  <Ionicons name={isTransport ? 'car-outline' : 'business-outline'} size={12} color={T.ink3} />
                  <Text style={s.cardMetaTxt}>{isTransport ? 'Transportation' : 'Other Service'}</Text>
                </View>
              </View>
              <Ionicons name="chevron-forward" size={18} color={T.ink3} />
            </TouchableOpacity>
          );
        }}
      />
    </View>
  );
}

const s = StyleSheet.create({
  root:        { flex: 1, backgroundColor: T.bg },
  center:      { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:      { paddingHorizontal: 16, paddingBottom: 16, paddingTop: 12 },
  headerRow:   { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  backBtn:     { width: 42, height: 42, justifyContent: 'center', alignItems: 'center' },
  headerTitle: { fontSize: 17, fontWeight: '700', color: T.white },
  headerSub:   { fontSize: 12, color: 'rgba(255,255,255,0.8)', fontWeight: '600', textAlign: 'center', marginTop: 8 },
  searchWrap:  { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: T.white, marginHorizontal: 16, marginTop: 14, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 10, borderWidth: 1.5, borderColor: T.border },
  searchInput: { flex: 1, fontSize: 13, color: T.ink },
  filterRow:   { paddingHorizontal: 16, paddingVertical: 10, gap: 8, flexDirection: 'row', alignItems: 'flex-start' },
  filterChip:  { paddingHorizontal: 14, paddingVertical: 7, borderRadius: 20, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.border, alignSelf: 'flex-start' },
  filterChipActive: { backgroundColor: T.coral, borderColor: T.coral },
  filterChipTxt: { fontSize: 12, fontWeight: '600', color: T.ink2 },
  list:        { padding: 16, paddingTop: 4, gap: 10 },
  card:        { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: T.white, borderRadius: 14, padding: 12, borderWidth: 1, borderColor: T.border },
  imgWrap:     { width: 48, height: 48, borderRadius: 10, overflow: 'hidden', backgroundColor: T.sand },
  img:         { width: 48, height: 48 },
  imgFallback: { width: 48, height: 48, justifyContent: 'center', alignItems: 'center' },
  cardName:    { fontSize: 14, fontWeight: '700', color: T.ink },
  cardMetaRow: { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 3 },
  cardMetaTxt: { fontSize: 11, color: T.ink3 },
  empty:       { alignItems: 'center', paddingTop: 60, gap: 6 },
  emptyTitle:  { fontSize: 15, fontWeight: '700', color: T.ink, marginTop: 8 },
  emptySub:    { fontSize: 12, color: T.ink3, textAlign: 'center', paddingHorizontal: 30 },
});