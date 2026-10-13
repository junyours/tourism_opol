import React, { useEffect, useState } from 'react';
import {
  View, Text, Modal, ScrollView, TouchableOpacity, StyleSheet, ActivityIndicator, Alert,
} from 'react-native';
import { Image } from 'expo-image';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { bookingApi, BASE_URL } from '../../../services/api';
import { T } from './bookingShared';

// Lets the tourist hand a rejected (or auto-rejected) custom tour to a
// DIFFERENT guide. Only guides who are free on every day of the tour are
// listed — the same rule the booking flow uses — and the guide the tour
// was already sent to is left out. The guide can be changed but never
// removed: a custom tour needs one.

const STORAGE_BASE = BASE_URL.replace(/\/api\/?$/, '') + '/storage/';
function storageUrl(path?: string | null): string | null {
  if (!path) return null;
  if (path.startsWith('http://') || path.startsWith('https://')) return path;
  return STORAGE_BASE + path.replace(/^\/?storage\//, '');
}

interface Props {
  visible: boolean;
  tripStart: string;            // 'YYYY-MM-DD'
  tripEnd: string;              // 'YYYY-MM-DD'
  currentGuideId?: string | null;
  submitting: boolean;
  onClose: () => void;
  onPick: (guideId: string) => void;
}

export default function ChangeGuideModal({
  visible, tripStart, tripEnd, currentGuideId, submitting, onClose, onPick,
}: Props) {
  const insets = useSafeAreaInsets();
  const [guides, setGuides] = useState<any[]>([]);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    if (!visible || !tripStart || !tripEnd) return;
    let cancelled = false;
    setLoading(true);
    bookingApi.getAvailableGuidesForCustom(tripStart, tripEnd)
      .then(res => { if (!cancelled) setGuides((res.data?.data ?? []).filter((g: any) => g.id !== currentGuideId)); })
      .catch(() => { if (!cancelled) setGuides([]); })
      .finally(() => { if (!cancelled) setLoading(false); });
    return () => { cancelled = true; };
  }, [visible, tripStart, tripEnd, currentGuideId]);

  const confirmPick = (g: any) => {
    Alert.alert(
      `Send to ${g.full_name}?`,
      'Your itinerary and services stay the same. They will have 12 hours to accept, or it is rejected automatically.',
      [
        { text: 'Cancel', style: 'cancel' },
        { text: 'Send', onPress: () => onPick(g.id) },
      ],
    );
  };

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <View style={st.backdrop}>
        <View style={st.sheet}>
          <View style={st.header}>
            <View style={{ flex: 1 }}>
              <Text style={st.title}>Choose another guide</Text>
              <Text style={st.sub}>Only guides free on every day of your tour are shown.</Text>
            </View>
            <TouchableOpacity onPress={onClose} hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}>
              <Ionicons name="close" size={22} color={T.ink3} />
            </TouchableOpacity>
          </View>

          {loading ? (
            <View style={st.center}><ActivityIndicator color={T.coral} /></View>
          ) : guides.length === 0 ? (
            <View style={st.center}>
              <Ionicons name="people-outline" size={30} color={T.ink3} />
              <Text style={st.empty}>No other guide is free for all of your dates.</Text>
            </View>
          ) : (
            <ScrollView style={{ flexShrink: 1 }} contentContainerStyle={{ padding: 16, gap: 10, paddingBottom: Math.max(insets.bottom, 16) }} showsVerticalScrollIndicator={false}>
              {guides.map(g => (
                <TouchableOpacity
                  key={g.id}
                  style={[st.card, submitting && { opacity: 0.5 }]}
                  disabled={submitting}
                  onPress={() => confirmPick(g)}
                  activeOpacity={0.85}
                >
                  <View style={st.avatar}>
                    {storageUrl(g.avatar_url)
                      ? <Image source={{ uri: storageUrl(g.avatar_url)! }} style={{ width: 48, height: 48, borderRadius: 24 }} contentFit="cover" cachePolicy="memory-disk" recyclingKey={g.id} />
                      : <Text style={st.initials}>{String(g.full_name ?? '?').split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase()}</Text>}
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text style={st.name}>{g.full_name}</Text>
                    {g.avg_rating ? (
                      <View style={st.ratingRow}>
                        <Ionicons name="star" size={11} color="#fbbf24" />
                        <Text style={st.ratingTxt}>{Number(g.avg_rating).toFixed(1)} · {g.total_tours ?? 0} tours</Text>
                      </View>
                    ) : null}
                  </View>
                  <Ionicons name="chevron-forward" size={18} color={T.ink3} />
                </TouchableOpacity>
              ))}
            </ScrollView>
          )}
        </View>
      </View>
    </Modal>
  );
}

const st = StyleSheet.create({
  backdrop:  { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  sheet:     { backgroundColor: T.white, borderTopLeftRadius: 20, borderTopRightRadius: 20, maxHeight: '85%' },
  header:    { flexDirection: 'row', alignItems: 'flex-start', gap: 12, paddingHorizontal: 16, paddingTop: 16, paddingBottom: 10, borderBottomWidth: 1, borderBottomColor: T.border },
  title:     { fontSize: 16, fontWeight: '800', color: T.ink },
  sub:       { fontSize: 12, color: T.ink3, marginTop: 2 },
  center:    { alignItems: 'center', justifyContent: 'center', gap: 8, padding: 40 },
  empty:     { fontSize: 13, color: T.ink3, textAlign: 'center' },
  card:      { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 12, borderRadius: 14, borderWidth: 1, borderColor: T.border, backgroundColor: T.white },
  avatar:    { width: 48, height: 48, borderRadius: 24, backgroundColor: T.coral + '20', alignItems: 'center', justifyContent: 'center', overflow: 'hidden' },
  initials:  { fontSize: 15, fontWeight: '800', color: T.coral },
  name:      { fontSize: 14, fontWeight: '800', color: T.ink },
  ratingRow: { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 2 },
  ratingTxt: { fontSize: 11, color: T.ink3, fontWeight: '600' },
});