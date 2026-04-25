import React, { useEffect, useState, useCallback } from 'react';
import {
  View, Text, FlatList, StyleSheet, ActivityIndicator,
  TouchableOpacity, RefreshControl,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { eventsApi } from '../../../services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';
import dayjs from 'dayjs';

export default function EventsScreen() {
  const insets                      = useSafeAreaInsets();
  const [events, setEvents]         = useState<any[]>([]);
  const [loading, setLoading]       = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [notified, setNotified]     = useState<Set<string>>(new Set());

  const load = useCallback(async () => {
    try {
      const res = await eventsApi.list();
      setEvents(res.data.data ?? []);
    } catch {}
    finally { setLoading(false); setRefreshing(false); }
  }, []);

  useEffect(() => { load(); }, []);

  const toggleNotify = (id: string) =>
    setNotified(prev => { const n = new Set(prev); n.has(id) ? n.delete(id) : n.add(id); return n; });

  const statusColor = (s: string) =>
    s === 'ongoing' ? COLORS.success : s === 'past' ? COLORS.textMuted : COLORS.primary;

  if (loading) return <View style={e.center}><ActivityIndicator size="large" color={COLORS.primary} /></View>;

  return (
    <View style={e.container}>
      <FlatList
        data={events}
        keyExtractor={i => i.id}
        showsVerticalScrollIndicator={false}
        contentContainerStyle={e.list}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={COLORS.primary} />}
        ListHeaderComponent={
          <LinearGradient colors={COLORS.gradient} style={[e.header, { paddingTop: insets.top + SPACING.sm }]}>
            <Text style={e.headerTitle}>📅 Events</Text>
            <Text style={e.headerSub}>Upcoming events in Opol</Text>
          </LinearGradient>
        }
        ListEmptyComponent={
          <View style={e.empty}>
            <Ionicons name="calendar-outline" size={64} color={COLORS.textMuted} />
            <Text style={e.emptyTitle}>No Events Yet</Text>
            <Text style={e.emptySub}>Check back soon!</Text>
          </View>
        }
        renderItem={({ item }) => {
          const isNotified = notified.has(item.id);
          const start      = dayjs(item.start_date);
          const end        = dayjs(item.end_date);
          const color      = statusColor(item.status);
          return (
            <View style={e.card}>
              <View style={e.cardTop}>
                <LinearGradient colors={COLORS.gradient} style={e.dateBlock} start={{ x: 0, y: 0 }} end={{ x: 0, y: 1 }}>
                  <Text style={e.dateMonth}>{start.format('MMM').toUpperCase()}</Text>
                  <Text style={e.dateDay}>{start.format('D')}</Text>
                </LinearGradient>
                <View style={e.cardInfo}>
                  <View style={e.cardInfoTop}>
                    <Text style={e.eventName} numberOfLines={2}>{item.name}</Text>
                    <View style={[e.statusBadge, { backgroundColor: color + '20' }]}>
                      <Text style={[e.statusText, { color }]}>{item.status}</Text>
                    </View>
                  </View>
                  <Text style={e.eventDate}>
                    <Ionicons name="calendar-outline" size={12} color={COLORS.textMuted} />{' '}
                    {start.format('ddd, MMM D')}
                    {!start.isSame(end, 'day') ? ` – ${end.format('MMM D')}` : ''}
                  </Text>
                  {item.location && (
                    <Text style={e.eventLocation} numberOfLines={1}>
                      <Ionicons name="location-outline" size={12} color={COLORS.textMuted} /> {item.location}
                    </Text>
                  )}
                </View>
              </View>
              {item.description && <Text style={e.description} numberOfLines={3}>{item.description}</Text>}
              <TouchableOpacity
                style={[e.notifyBtn, isNotified && e.notifyBtnActive]}
                onPress={() => toggleNotify(item.id)}
                activeOpacity={0.85}
              >
                <Ionicons name={isNotified ? 'notifications' : 'notifications-outline'} size={16} color={isNotified ? COLORS.white : COLORS.primary} />
                <Text style={[e.notifyText, isNotified && e.notifyTextActive]}>
                  {isNotified ? 'Notifications On' : 'Notify Me'}
                </Text>
              </TouchableOpacity>
            </View>
          );
        }}
      />
    </View>
  );
}

const e = StyleSheet.create({
  container:       { flex: 1, backgroundColor: COLORS.background },
  center:          { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:          { paddingHorizontal: SPACING.md, paddingBottom: SPACING.lg },
  headerTitle:     { color: COLORS.white, fontWeight: '800', fontSize: FONTS.sizes.xl },
  headerSub:       { color: 'rgba(255,255,255,0.8)', fontSize: FONTS.sizes.sm, marginTop: 2 },
  list:            { paddingHorizontal: SPACING.md, paddingTop: SPACING.md, paddingBottom: SPACING.xxl },
  card:            { backgroundColor: COLORS.white, borderRadius: RADIUS.lg, padding: SPACING.md, marginBottom: SPACING.md, ...SHADOW },
  cardTop:         { flexDirection: 'row', gap: SPACING.md, marginBottom: SPACING.sm },
  dateBlock:       { width: 52, borderRadius: RADIUS.md, alignItems: 'center', justifyContent: 'center', paddingVertical: SPACING.sm },
  dateMonth:       { color: 'rgba(255,255,255,0.85)', fontSize: 10, fontWeight: '700', letterSpacing: 1 },
  dateDay:         { color: COLORS.white, fontSize: FONTS.sizes.xxl, fontWeight: '800', lineHeight: 28 },
  cardInfo:        { flex: 1 },
  cardInfoTop:     { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', gap: SPACING.xs, marginBottom: 4 },
  eventName:       { flex: 1, fontWeight: '700', fontSize: FONTS.sizes.md, color: COLORS.text, lineHeight: 20 },
  statusBadge:     { borderRadius: RADIUS.full, paddingHorizontal: SPACING.xs, paddingVertical: 2 },
  statusText:      { fontSize: 10, fontWeight: '700', textTransform: 'capitalize' },
  eventDate:       { color: COLORS.textMuted, fontSize: FONTS.sizes.xs, marginBottom: 2 },
  eventLocation:   { color: COLORS.textMuted, fontSize: FONTS.sizes.xs },
  description:     { color: COLORS.text, fontSize: FONTS.sizes.sm, lineHeight: 20, marginBottom: SPACING.sm },
  notifyBtn:       { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, borderWidth: 1.5, borderColor: COLORS.primary, borderRadius: RADIUS.md, paddingVertical: 10 },
  notifyBtnActive: { backgroundColor: COLORS.primary, borderColor: COLORS.primary },
  notifyText:      { color: COLORS.primary, fontWeight: '700', fontSize: FONTS.sizes.sm },
  notifyTextActive:{ color: COLORS.white },
  empty:           { alignItems: 'center', paddingTop: SPACING.xxl },
  emptyTitle:      { fontSize: FONTS.sizes.xl, fontWeight: '700', color: COLORS.text, marginTop: SPACING.md },
  emptySub:        { color: COLORS.textMuted, fontSize: FONTS.sizes.sm, marginTop: SPACING.xs },
});