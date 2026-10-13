import React, { useEffect, useMemo, useState } from 'react';
import {
  View, Text, Modal, ScrollView, TouchableOpacity, StyleSheet, ActivityIndicator, TextInput,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { servicesApi } from '../../../services/api';
import { T, formatPeso } from './bookingShared';

// Picks a service to ADD to a custom tour that is still being decided, or —
// when swapping out a declined one — to take its place.
//
// A tour can have ONE ride and ONE stay at most (any other kind of service
// has no limit). So this list only ever shows what can actually be added:
//   - adding: a ride is hidden if the tour already has one, a stay likewise;
//   - swapping: only the SAME kind is shown — a ride for a ride, a stay for a
//     stay, another service for another service — which keeps the limit intact.
// Services already on the tour are hidden. The chosen service is then given its
// date/time/route in the schedule sheet.

type Kind = 'transport' | 'stay' | 'other';

interface Props {
  visible: boolean;
  swapKind?: Kind | null;        // set when replacing a declined service: only this kind is offered
  excludeIds: string[];          // services already on the tour
  hasTransport: boolean;         // the tour keeps a ride after any swap
  hasAccommodation: boolean;     // the tour keeps a stay after any swap
  onClose: () => void;
  onPick: (service: any) => void;
}

const kindOf = (s: any): Kind =>
  s.is_transport ? 'transport' : s.is_accommodation ? 'stay' : 'other';

const KIND_LABEL: Record<Kind, string> = { transport: 'ride', stay: 'stay', other: 'service' };

export default function AddCustomServiceModal({
  visible, swapKind = null, excludeIds, hasTransport, hasAccommodation, onClose, onPick,
}: Props) {
  const insets = useSafeAreaInsets();
  const [services, setServices] = useState<any[]>([]);
  const [loading, setLoading] = useState(false);
  const [q, setQ] = useState('');

  useEffect(() => {
    if (!visible) return;
    let cancelled = false;
    setQ('');
    setLoading(true);
    servicesApi.list({ per_page: 50 })
      .then(res => { if (!cancelled) setServices(res.data?.data ?? []); })
      .catch(() => { if (!cancelled) setServices([]); })
      .finally(() => { if (!cancelled) setLoading(false); });
    return () => { cancelled = true; };
  }, [visible]);

  // Recomputed only when the inputs change (typing in the search box
  // shouldn't re-enrich and re-filter on unrelated renders).
  const shown = useMemo(() => {
    const exclude = new Set(excludeIds);
    const needle = q.trim().toLowerCase();
    return services
      .filter(s => !exclude.has(s.id))
      .filter(s => !needle || String(s.name ?? '').toLowerCase().includes(needle))
      .map(s => ({
        ...s,
        is_transport: s.base_fare != null || s.price_per_km != null,
        is_accommodation: Number(s.category_id) === 23,
      }))
      .filter(s => {
        const k = kindOf(s);
        if (swapKind) return k === swapKind;          // swap: like for like
        if (k === 'transport') return !hasTransport;  // add: one ride at most
        if (k === 'stay') return !hasAccommodation;   // add: one stay at most
        return true;
      });
  }, [services, excludeIds, q, swapKind, hasTransport, hasAccommodation]);

  const emptyText = swapKind
    ? `No other ${KIND_LABEL[swapKind]} available to swap in.`
    : (hasTransport && hasAccommodation
        ? 'Your tour already has a ride and a stay, and no other services are available to add.'
        : 'No other services to add.');

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <View style={st.backdrop}>
        <View style={st.sheet}>
          <View style={st.header}>
            <View style={{ flex: 1 }}>
              <Text style={st.title}>{swapKind ? 'Choose a different service' : 'Add a service'}</Text>
              <Text style={st.sub}>
                {swapKind
                  ? `Pick a replacement ${KIND_LABEL[swapKind]}, then set its date and time.`
                  : 'One ride and one stay at most — any other service can be added.'}
              </Text>
            </View>
            <TouchableOpacity onPress={onClose} hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}>
              <Ionicons name="close" size={22} color={T.ink3} />
            </TouchableOpacity>
          </View>

          <View style={st.searchWrap}>
            <Ionicons name="search" size={16} color={T.ink3} />
            <TextInput
              style={st.search}
              value={q}
              onChangeText={setQ}
              placeholder="Search services"
              placeholderTextColor={T.ink3}
            />
          </View>

          {loading ? (
            <View style={st.center}><ActivityIndicator color={T.coral} /></View>
          ) : shown.length === 0 ? (
            <View style={st.center}>
              <Ionicons name="construct-outline" size={30} color={T.ink3} />
              <Text style={st.empty}>{emptyText}</Text>
            </View>
          ) : (
            <ScrollView style={{ flexShrink: 1 }} contentContainerStyle={{ padding: 16, gap: 10, paddingBottom: Math.max(insets.bottom, 16) }} showsVerticalScrollIndicator={false}>
              {shown.map(s => {
                const price = s.is_transport
                  ? `${formatPeso(Number(s.base_fare ?? 0))} base + ${formatPeso(Number(s.price_per_km ?? 0))}/km`
                  : `${formatPeso(Number(s.price ?? 0))}${s.unit ? ` / ${s.unit}` : ''}`;
                return (
                  <TouchableOpacity key={s.id} style={st.card} onPress={() => onPick(s)} activeOpacity={0.85}>
                    <View style={{ flex: 1 }}>
                      <Text style={st.name} numberOfLines={2}>{s.name}</Text>
                      <Text style={st.meta} numberOfLines={1}>
                        {s.is_transport ? '🚗 Ride' : s.is_accommodation ? '🏨 Stay' : '🛎️ Service'}
                        {s.provider_name ? ` · ${s.provider_name}` : ''}
                      </Text>
                      <Text style={st.price}>{price}</Text>
                    </View>
                    <Ionicons name="chevron-forward" size={18} color={T.ink3} />
                  </TouchableOpacity>
                );
              })}
            </ScrollView>
          )}
        </View>
      </View>
    </Modal>
  );
}

const st = StyleSheet.create({
  backdrop:   { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  sheet:      { backgroundColor: T.white, borderTopLeftRadius: 20, borderTopRightRadius: 20, maxHeight: '88%' },
  header:     { flexDirection: 'row', alignItems: 'flex-start', gap: 12, paddingHorizontal: 16, paddingTop: 16, paddingBottom: 10 },
  title:      { fontSize: 16, fontWeight: '800', color: T.ink },
  sub:        { fontSize: 12, color: T.ink3, marginTop: 2 },
  searchWrap: { flexDirection: 'row', alignItems: 'center', gap: 8, marginHorizontal: 16, marginBottom: 4, paddingHorizontal: 12, borderRadius: 12, borderWidth: 1, borderColor: T.border },
  search:     { flex: 1, paddingVertical: 10, fontSize: 14, color: T.ink },
  center:     { alignItems: 'center', justifyContent: 'center', gap: 8, padding: 40 },
  empty:      { fontSize: 13, color: T.ink3, textAlign: 'center' },
  card:       { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 12, borderRadius: 14, borderWidth: 1, borderColor: T.border, backgroundColor: T.white },
  name:       { fontSize: 14, fontWeight: '800', color: T.ink },
  meta:       { fontSize: 11, color: T.ink3, marginTop: 2, fontWeight: '600' },
  price:      { fontSize: 12, color: T.coral, fontWeight: '700', marginTop: 3 },
});