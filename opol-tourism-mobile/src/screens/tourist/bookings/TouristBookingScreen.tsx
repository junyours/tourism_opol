import React, { useState, useEffect, useCallback, useRef } from 'react';
import {
  View, Text, FlatList, TouchableOpacity, StyleSheet,
  ActivityIndicator, RefreshControl, Modal,
  ScrollView, Dimensions, Alert, Animated, TextInput,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { bookingApi, spotsApi, servicesApi } from '../../../services/api';

const { height: SH } = Dimensions.get('window');

// ── Design tokens ─────────────────────────────────────────────
const T = {
  coral:     '#e85d4f',
  coralDark: '#c73e2f',
  teal:      '#2d6a4f',
  tealLight: '#40916c',
  ink:       '#2d1f1c',
  ink2:      '#5c4038',
  ink3:      '#9b7b6e',
  warmWhite: '#fefcf8',
  sand:      '#f0ebe0',
  border:    '#f0e4dc',
  success:   '#0e9f6e',
  white:     '#ffffff',
  bg:        '#f5f0eb',
};

// ── Types ─────────────────────────────────────────────────────
interface Spot {
  id: string;
  name: string;
  barangay: string;
  image_url?: string;
  average_rating?: number;
}

interface Guide {
  id: string;
  full_name: string;
  bio?: string;
  avatar_url?: string;
  guide_rate: number;
  avg_rating?: number;
  total_tours?: number;
}

interface Service {
  id: string;
  name: string;
  price: number;
  barangay?: string;
}

interface MyBooking {
  id: string;
  spot_name: string;
  spot_image?: string;
  guide_name: string;
  guide_avatar?: string;
  guide_rate: number;
  booking_date: string;
  start_time?: string;
  group_size: number;
  meeting_point?: string;
  notes?: string;
  services: { id: string; name: string; price_at_booking: number }[];
  total_price: number;
  status: 'pending' | 'accepted' | 'rejected' | 'completed' | 'pending_confirmation';
  rejection_reason?: string;
  rating?: number;
  review?: string;
}

type Step = 'list' | 'spot_select' | 'guide_select' | 'service_select' | 'form';

const STATUS_COLOR: Record<string, string> = {
  pending:              '#f59e0b',
  accepted:             '#667eea',
  completed:            '#22c55e',
  rejected:             '#ef4444',
  pending_confirmation: '#7c3aed',
};

const STATUS_LABEL: Record<string, string> = {
  pending:              'PENDING',
  accepted:             'ACCEPTED',
  completed:            'COMPLETED',
  rejected:             'REJECTED',
  pending_confirmation: 'AWAITING CONFIRMATION',
};

// ── Helpers ───────────────────────────────────────────────────
function getNext14Days() {
  const days = [];
  for (let i = 1; i <= 14; i++) {
    const d = new Date();
    d.setDate(d.getDate() + i);
    days.push(d);
  }
  return days;
}

function fmtDate(d: Date) {
  return d.toISOString().split('T')[0];
}

function displayDate(dateStr: string) {
  return new Date(dateStr).toLocaleDateString('en-PH', {
    weekday: 'short', month: 'short', day: 'numeric', year: 'numeric',
  });
}

// ── Main Screen ───────────────────────────────────────────────
export default function TouristBookingScreen() {
  const insets = useSafeAreaInsets();

  // ── Data ──
  const [spots, setSpots]           = useState<Spot[]>([]);
  const [guides, setGuides]         = useState<Guide[]>([]);
  const [services, setServices]     = useState<Service[]>([]);
  const [myBookings, setMyBookings] = useState<MyBooking[]>([]);
  const [loading, setLoading]       = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [submitting, setSubmitting] = useState(false);

  // ── Flow ──
  const [step, setStep]                     = useState<Step>('list');
  const [selectedSpot, setSelectedSpot]     = useState<Spot | null>(null);
  const [selectedGuide, setSelectedGuide]   = useState<Guide | null>(null);
  const [selectedServices, setSelectedServices] = useState<Service[]>([]);
  const [selectedDate, setSelectedDate]     = useState('');
  const [groupSize, setGroupSize]           = useState(1);
  const [meetingPoint, setMeetingPoint]     = useState('');
  const [notes, setNotes]                   = useState('');
  const [showSummary, setShowSummary]       = useState(false);

  // ── Tab ──
  const [activeTab, setActiveTab] = useState<'browse' | 'mybookings'>('browse');

  // ── Confirm ──
  const [confirmingId, setConfirmingId] = useState<string | null>(null);
  const [confirming, setConfirming]     = useState(false);

  // ── Rate ──
  const [rateBooking, setRateBooking]           = useState<MyBooking | null>(null);
  const [rateStars, setRateStars]               = useState(0);
  const [rateComment, setRateComment]           = useState('');
  const [ratingSubmitting, setRatingSubmitting] = useState(false);

  const slideAnim = useRef(new Animated.Value(SH)).current;

  const openSheet = () =>
    Animated.spring(slideAnim, { toValue: 0, useNativeDriver: true, tension: 80, friction: 12 }).start();

  const closeSheet = () =>
    Animated.timing(slideAnim, { toValue: SH, duration: 220, useNativeDriver: true }).start(() => {
      setStep('list');
      setSelectedSpot(null);
      setSelectedGuide(null);
      setSelectedServices([]);
      setSelectedDate('');
      setGroupSize(1);
      setMeetingPoint('');
      setNotes('');
    });

  // ── Load ──
  const load = useCallback(async () => {
    try {
      const [spotsRes, guidesRes, bookRes] = await Promise.all([
        spotsApi.list({ per_page: 20 }),
        bookingApi.guides(),
        bookingApi.mine(),
      ]);
      setSpots(spotsRes.data?.data ?? []);
      setGuides(guidesRes.data?.data ?? []);
      setMyBookings(bookRes.data?.data ?? []);
    } catch (e) {
      console.warn('TouristBooking load error', e);
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => { load(); }, [load]);

  // Load services when guide is selected
  const loadServices = async () => {
    try {
      const res = await servicesApi.list({ per_page: 20 });
      setServices(res.data?.data ?? []);
    } catch {
      setServices([]);
    }
  };

  // ── Toggle service selection ──
  const toggleService = (svc: Service) => {
    setSelectedServices(prev =>
      prev.find(s => s.id === svc.id)
        ? prev.filter(s => s.id !== svc.id)
        : [...prev, svc]
    );
  };

  // ── Compute total ──
  const computeTotal = () => {
    const guideTotal = (selectedGuide?.guide_rate ?? 0) * groupSize;
    const servicesTotal = selectedServices.reduce((sum, s) => sum + s.price, 0);
    return guideTotal + servicesTotal;
  };

  // ── Confirm booking ──
  const confirmBooking = async () => {
    if (!selectedSpot || !selectedGuide || !selectedDate) return;
    setSubmitting(true);
    try {
      await bookingApi.create({
        tour_guide_id: selectedGuide.id,
        spot_id:       selectedSpot.id,
        booking_date:  selectedDate,
        group_size:    groupSize,
        meeting_point: meetingPoint || null,
        notes:         notes || null,
        services:      selectedServices.map(s => ({
          id:               s.id,
          name:             s.name,
          price_at_booking: s.price,
        })),
      });
      setShowSummary(false);
      await load();
      closeSheet();
      setActiveTab('mybookings');
    } catch (e: any) {
      Alert.alert('Booking Failed', e?.response?.data?.message ?? 'Something went wrong. Please try again.');
    } finally {
      setSubmitting(false);
    }
  };

  // ── Confirm tour done ──
  const handleConfirmDone = async () => {
    if (!confirmingId) return;
    setConfirming(true);
    try {
      await bookingApi.confirmComplete(confirmingId);
      setConfirmingId(null);
      await load();
    } catch {
      Alert.alert('Error', 'Failed to confirm. Please try again.');
    } finally {
      setConfirming(false);
    }
  };

  // ── Submit rating ──
  const handleSubmitRating = async () => {
    if (!rateBooking || rateStars === 0) {
      Alert.alert('Select a rating', 'Please tap a star to rate your guide.');
      return;
    }
    setRatingSubmitting(true);
    try {
      await bookingApi.rate(rateBooking.id, { rating: rateStars, comment: rateComment.trim() || undefined });
      setRateBooking(null);
      setRateStars(0);
      setRateComment('');
      await load();
    } catch (err: any) {
      Alert.alert('Error', err?.response?.data?.message ?? 'Failed to submit rating.');
    } finally {
      setRatingSubmitting(false);
    }
  };

  // ── Sheet content ─────────────────────────────────────────
  const renderSheetContent = () => {

    // Step 1: Select a spot
    if (step === 'spot_select') return (
      <View style={{ flex: 1 }}>
        <View style={sh.sheetHeader}>
          <TouchableOpacity style={sh.backBtn} onPress={closeSheet}>
            <Ionicons name="close" size={20} color={T.ink} />
          </TouchableOpacity>
          <Text style={sh.sheetTitle}>Choose a Spot</Text>
          <View style={{ width: 36 }} />
        </View>
        <FlatList
          data={spots}
          keyExtractor={s => s.id}
          contentContainerStyle={{ padding: 16, paddingBottom: 40 }}
          renderItem={({ item }) => (
            <TouchableOpacity
              style={sh.spotCard}
              onPress={() => { setSelectedSpot(item); setStep('guide_select'); }}
              activeOpacity={0.88}
            >
              <View style={sh.spotThumb}>
                {item.image_url
                  ? <Image source={{ uri: item.image_url }} style={{ width: 64, height: 64, borderRadius: 12 }} contentFit="cover" cachePolicy="memory-disk" />
                  : <LinearGradient colors={['#1a3a2a', '#2d5a40']} style={{ width: 64, height: 64, borderRadius: 12, justifyContent: 'center', alignItems: 'center' }}>
                      <Text style={{ fontSize: 24 }}>🏖️</Text>
                    </LinearGradient>
                }
              </View>
              <View style={{ flex: 1 }}>
                <Text style={sh.spotName} numberOfLines={1}>{item.name}</Text>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 3 }}>
                  <Ionicons name="location-outline" size={11} color={T.ink3} />
                  <Text style={sh.spotLoc}>{item.barangay}</Text>
                </View>
                {Number(item.average_rating) > 0 && (
                  <View style={{ flexDirection: 'row', alignItems: 'center', gap: 3, marginTop: 3 }}>
                    <Ionicons name="star" size={11} color="#fbbf24" />
                    <Text style={{ fontSize: 11, color: T.ink3, fontWeight: '600' }}>
                      {Number(item.average_rating).toFixed(1)}
                    </Text>
                  </View>
                )}
              </View>
              <Ionicons name="chevron-forward" size={16} color={T.ink3} />
            </TouchableOpacity>
          )}
        />
      </View>
    );

    // Step 2: Select a guide
    if (step === 'guide_select') return (
      <View style={{ flex: 1 }}>
        <View style={sh.sheetHeader}>
          <TouchableOpacity style={sh.backBtn} onPress={() => setStep('spot_select')}>
            <Ionicons name="arrow-back" size={20} color={T.ink} />
          </TouchableOpacity>
          <Text style={sh.sheetTitle}>Choose a Guide</Text>
          <TouchableOpacity onPress={closeSheet}>
            <Ionicons name="close" size={20} color={T.ink3} />
          </TouchableOpacity>
        </View>

        {/* Selected spot bar */}
        <View style={sh.selectedBar}>
          <Ionicons name="location" size={14} color={T.coral} />
          <Text style={sh.selectedBarTxt}>{selectedSpot?.name}</Text>
        </View>

        {guides.length === 0 ? (
          <View style={sh.emptyBox}>
            <Text style={{ fontSize: 40 }}>🧭</Text>
            <Text style={sh.emptyTxt}>No guides available</Text>
          </View>
        ) : (
          <FlatList
            data={guides}
            keyExtractor={g => g.id}
            contentContainerStyle={{ padding: 16, paddingBottom: 40 }}
            renderItem={({ item: g }) => (
              <TouchableOpacity
                style={sh.guideCard}
                onPress={() => {
                  setSelectedGuide(g);
                  loadServices();
                  setStep('service_select');
                }}
                activeOpacity={0.88}
              >
                <View style={sh.guideAvatar}>
                  {g.avatar_url
                    ? <Image source={{ uri: g.avatar_url }} style={{ width: 52, height: 52, borderRadius: 26 }} contentFit="cover" />
                    : <Text style={sh.guideAvatarTxt}>
                        {g.full_name.split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase()}
                      </Text>
                  }
                </View>
                <View style={{ flex: 1 }}>
                  <Text style={sh.guideName}>{g.full_name}</Text>
                  {g.avg_rating ? (
                    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 3, marginTop: 2 }}>
                      <Ionicons name="star" size={11} color="#fbbf24" />
                      <Text style={{ fontSize: 11, color: T.ink3, fontWeight: '600' }}>{Number(g.avg_rating).toFixed(1)}</Text>
                      {g.total_tours ? <Text style={{ fontSize: 11, color: T.ink3 }}>· {g.total_tours} tours</Text> : null}
                    </View>
                  ) : null}
                  {g.bio ? <Text style={sh.guideBio} numberOfLines={1}>{g.bio}</Text> : null}
                  <Text style={sh.guideRate}>₱{Number(g.guide_rate).toLocaleString()} / person</Text>
                </View>
                <Ionicons name="chevron-forward" size={16} color={T.ink3} />
              </TouchableOpacity>
            )}
          />
        )}
      </View>
    );

    // Step 3: Select optional services
    if (step === 'service_select') return (
      <View style={{ flex: 1 }}>
        <View style={sh.sheetHeader}>
          <TouchableOpacity style={sh.backBtn} onPress={() => setStep('guide_select')}>
            <Ionicons name="arrow-back" size={20} color={T.ink} />
          </TouchableOpacity>
          <Text style={sh.sheetTitle}>Add-on Services</Text>
          <TouchableOpacity onPress={closeSheet}>
            <Ionicons name="close" size={20} color={T.ink3} />
          </TouchableOpacity>
        </View>

        <View style={sh.selectedBar}>
          <Ionicons name="person" size={14} color={T.teal} />
          <Text style={sh.selectedBarTxt}>{selectedGuide?.full_name} · ₱{Number(selectedGuide?.guide_rate).toLocaleString()}/person</Text>
        </View>

        <FlatList
          data={services}
          keyExtractor={s => s.id}
          contentContainerStyle={{ padding: 16, paddingBottom: 100 }}
          ListHeaderComponent={
            <Text style={{ fontSize: 12, color: T.ink3, marginBottom: 12 }}>
              Optionally add local services to your tour (prices locked at booking time)
            </Text>
          }
          ListEmptyComponent={
            <View style={sh.emptyBox}>
              <Text style={{ fontSize: 36 }}>🛠️</Text>
              <Text style={sh.emptyTxt}>No services available</Text>
            </View>
          }
          renderItem={({ item: svc }) => {
            const isSelected = !!selectedServices.find(s => s.id === svc.id);
            return (
              <TouchableOpacity
                style={[sh.svcCard, isSelected && sh.svcCardActive]}
                onPress={() => toggleService(svc)}
                activeOpacity={0.88}
              >
                <View style={{ flex: 1 }}>
                  <Text style={[sh.svcName, isSelected && { color: T.teal }]}>{svc.name}</Text>
                  {svc.barangay ? <Text style={sh.svcLoc}>📍 {svc.barangay}</Text> : null}
                </View>
                <Text style={[sh.svcPrice, isSelected && { color: T.teal }]}>
                  ₱{Number(svc.price).toLocaleString()}
                </Text>
                <View style={[sh.svcCheck, isSelected && sh.svcCheckActive]}>
                  {isSelected && <Ionicons name="checkmark" size={14} color={T.white} />}
                </View>
              </TouchableOpacity>
            );
          }}
        />

        <View style={sh.footer}>
          <TouchableOpacity
            style={sh.bookNowBtn}
            onPress={() => setStep('form')}
            activeOpacity={0.88}
          >
            <LinearGradient colors={[T.coral, T.teal]} style={sh.bookNowGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
              <Text style={sh.bookNowTxt}>
                {selectedServices.length > 0
                  ? `Continue with ${selectedServices.length} service(s)`
                  : 'Continue without services'}
              </Text>
              <Ionicons name="arrow-forward" size={18} color={T.white} />
            </LinearGradient>
          </TouchableOpacity>
        </View>
      </View>
    );

    // Step 4: Booking form
    if (step === 'form') {
      const days = getNext14Days();
      return (
        <View style={{ flex: 1 }}>
          <View style={sh.sheetHeader}>
            <TouchableOpacity style={sh.backBtn} onPress={() => setStep('service_select')}>
              <Ionicons name="arrow-back" size={20} color={T.ink} />
            </TouchableOpacity>
            <Text style={sh.sheetTitle}>Booking Details</Text>
            <TouchableOpacity onPress={closeSheet}>
              <Ionicons name="close" size={20} color={T.ink3} />
            </TouchableOpacity>
          </View>

          <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 120 }} showsVerticalScrollIndicator={false}>
            {/* Summary bar */}
            <View style={sh.summaryBar}>
              <Text style={sh.summaryBarSpot} numberOfLines={1}>📍 {selectedSpot?.name}</Text>
              <Text style={sh.summaryBarGuide}>Guide: {selectedGuide?.full_name}</Text>
              {selectedServices.length > 0 && (
                <Text style={sh.summaryBarServices}>
                  +{selectedServices.length} service(s): {selectedServices.map(s => s.name).join(', ')}
                </Text>
              )}
            </View>

            {/* Date picker */}
            <Text style={sh.fieldLabel}>Select Date <Text style={{ color: T.coral }}>*</Text></Text>
            <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginBottom: 16 }}>
              {days.map(d => {
                const str = fmtDate(d);
                const isSelected = selectedDate === str;
                return (
                  <TouchableOpacity
                    key={str}
                    style={[sh.dateChip, isSelected && sh.dateChipActive]}
                    onPress={() => setSelectedDate(str)}
                    activeOpacity={0.8}
                  >
                    <Text style={[sh.dateChipDay, isSelected && sh.dateChipTxtActive]}>
                      {d.toLocaleDateString('en-PH', { weekday: 'short' })}
                    </Text>
                    <Text style={[sh.dateChipNum, isSelected && sh.dateChipTxtActive]}>
                      {d.getDate()}
                    </Text>
                    <Text style={[sh.dateChipMon, isSelected && sh.dateChipTxtActive]}>
                      {d.toLocaleDateString('en-PH', { month: 'short' })}
                    </Text>
                  </TouchableOpacity>
                );
              })}
            </ScrollView>

            {/* Group size */}
            <Text style={sh.fieldLabel}>Group Size</Text>
            <View style={sh.counterRow}>
              <TouchableOpacity style={sh.counterBtn} onPress={() => setGroupSize(v => Math.max(1, v - 1))}>
                <Ionicons name="remove" size={20} color={T.coral} />
              </TouchableOpacity>
              <Text style={sh.counterVal}>{groupSize}</Text>
              <TouchableOpacity style={sh.counterBtn} onPress={() => setGroupSize(v => v + 1)}>
                <Ionicons name="add" size={20} color={T.coral} />
              </TouchableOpacity>
              <Text style={{ fontSize: 11, color: T.ink3 }}>persons</Text>
            </View>

            {/* Meeting point */}
            <Text style={[sh.fieldLabel, { marginTop: 16 }]}>Meeting Point (Optional)</Text>
            <TextInput
              style={sh.textInput}
              value={meetingPoint}
              onChangeText={setMeetingPoint}
              placeholder="e.g. Opol Municipal Hall entrance"
              placeholderTextColor={T.ink3}
            />

            {/* Notes */}
            <Text style={[sh.fieldLabel, { marginTop: 12 }]}>Notes (Optional)</Text>
            <TextInput
              style={[sh.textInput, { minHeight: 72, textAlignVertical: 'top' }]}
              value={notes}
              onChangeText={setNotes}
              placeholder="Any special requests or notes…"
              placeholderTextColor={T.ink3}
              multiline
              numberOfLines={3}
            />
          </ScrollView>

          <View style={sh.footer}>
            <TouchableOpacity
              style={[sh.bookNowBtn, !selectedDate && { opacity: 0.5 }]}
              onPress={() => {
                if (!selectedDate) { Alert.alert('Select a date', 'Please pick a booking date to continue.'); return; }
                setShowSummary(true);
              }}
              disabled={!selectedDate}
              activeOpacity={0.88}
            >
              <LinearGradient colors={[T.coral, T.teal]} style={sh.bookNowGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                <Text style={sh.bookNowTxt}>Review Booking · ₱{computeTotal().toLocaleString()}</Text>
                <Ionicons name="arrow-forward" size={18} color={T.white} />
              </LinearGradient>
            </TouchableOpacity>
          </View>
        </View>
      );
    }

    return null;
  };

  // ── Main render ───────────────────────────────────────────
  return (
    <View style={s.root}>

      {/* Header */}
      <LinearGradient
        colors={['#1a3a2a', '#2d5a40']}
        style={[s.header, { paddingTop: insets.top + 12 }]}
      >
        <Text style={s.hTitle}>
          <Text style={{ fontWeight: '800', color: T.white }}>Tour </Text>
          <Text style={{ fontStyle: 'italic', color: T.coral }}>Bookings.</Text>
        </Text>
        <Text style={s.hSub}>Book a guide for your Opol adventure</Text>

        <View style={s.tabBar}>
          {(['browse', 'mybookings'] as const).map(tab => (
            <TouchableOpacity
              key={tab}
              style={[s.tabBtn, activeTab === tab && s.tabBtnActive]}
              onPress={() => setActiveTab(tab)}
              activeOpacity={0.8}
            >
              <Text style={[s.tabTxt, activeTab === tab && s.tabTxtActive]}>
                {tab === 'browse' ? '🧭 Browse Guides' : '📋 My Bookings'}
              </Text>
              {tab === 'mybookings' && myBookings.length > 0 && (
                <View style={[s.tabBadge, activeTab === tab && s.tabBadgeActive]}>
                  <Text style={s.tabBadgeTxt}>{myBookings.length}</Text>
                </View>
              )}
            </TouchableOpacity>
          ))}
        </View>
      </LinearGradient>

      {loading ? (
        <View style={s.center}><ActivityIndicator size="large" color={T.coral} /></View>
      ) : activeTab === 'browse' ? (

        // ── Browse guides ──
        <FlatList
          data={guides}
          keyExtractor={g => g.id}
          contentContainerStyle={s.list}
          showsVerticalScrollIndicator={false}
          refreshControl={
            <RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={T.coral} />
          }
          ListHeaderComponent={
            <TouchableOpacity
              style={s.bookBtn}
              onPress={() => { setStep('spot_select'); openSheet(); }}
              activeOpacity={0.88}
            >
              <LinearGradient colors={[T.coral, T.teal]} style={s.bookBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                <Ionicons name="add-circle-outline" size={20} color={T.white} />
                <Text style={s.bookBtnTxt}>Book a Tour Guide</Text>
              </LinearGradient>
            </TouchableOpacity>
          }
          ListEmptyComponent={
            <View style={s.emptyWrap}>
              <Text style={{ fontSize: 52 }}>🧭</Text>
              <Text style={s.emptyTitle}>No guides available</Text>
              <Text style={s.emptySub}>Check back soon</Text>
            </View>
          }
          renderItem={({ item: g }) => (
            <View style={s.guideCard}>
              <View style={s.guideCardLeft}>
                <View style={s.guideAvatar}>
                  {g.avatar_url
                    ? <Image source={{ uri: g.avatar_url }} style={{ width: 54, height: 54, borderRadius: 27 }} contentFit="cover" />
                    : <Text style={s.guideAvatarTxt}>
                        {g.full_name.split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase()}
                      </Text>
                  }
                </View>
              </View>
              <View style={{ flex: 1 }}>
                <Text style={s.guideName}>{g.full_name}</Text>
                {g.avg_rating ? (
                  <View style={{ flexDirection: 'row', alignItems: 'center', gap: 3, marginTop: 2 }}>
                    <Ionicons name="star" size={12} color="#fbbf24" />
                    <Text style={{ fontSize: 12, color: T.ink3, fontWeight: '600' }}>{Number(g.avg_rating).toFixed(1)}</Text>
                    {g.total_tours ? <Text style={{ fontSize: 11, color: T.ink3 }}>· {g.total_tours} tours</Text> : null}
                  </View>
                ) : null}
                {g.bio ? <Text style={s.guideBio} numberOfLines={2}>{g.bio}</Text> : null}
                <Text style={s.guideRate}>₱{Number(g.guide_rate).toLocaleString()} / person</Text>
              </View>
              <TouchableOpacity
                style={s.guideBookBtn}
                onPress={() => {
                  setSelectedGuide(g);
                  setStep('spot_select');
                  openSheet();
                }}
                activeOpacity={0.85}
              >
                <Text style={s.guideBookBtnTxt}>Book</Text>
              </TouchableOpacity>
            </View>
          )}
        />

      ) : (

        // ── My Bookings ──
        <FlatList
          data={myBookings}
          keyExtractor={b => b.id}
          contentContainerStyle={s.list}
          showsVerticalScrollIndicator={false}
          refreshControl={
            <RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={T.coral} />
          }
          ListEmptyComponent={
            <View style={s.emptyWrap}>
              <Text style={{ fontSize: 52 }}>📭</Text>
              <Text style={s.emptyTitle}>No bookings yet</Text>
              <Text style={s.emptySub}>Browse guides to get started</Text>
              <TouchableOpacity style={s.emptyBtn} onPress={() => setActiveTab('browse')}>
                <Text style={s.emptyBtnTxt}>Browse Guides</Text>
              </TouchableOpacity>
            </View>
          }
          renderItem={({ item }) => {
            const color = STATUS_COLOR[item.status] ?? '#6b7280';
            const label = STATUS_LABEL[item.status] ?? item.status.toUpperCase();
            return (
              <View style={s.myBookCard}>
                <View style={s.myBookHeader}>
                  <View style={s.myBookIconBox}>
                    <Ionicons name="calendar" size={20} color={T.teal} />
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text style={s.myBookSpot} numberOfLines={1}>{item.spot_name}</Text>
                    <Text style={s.myBookGuide}>Guide: {item.guide_name}</Text>
                  </View>
                  <View style={[s.statusBadge, { backgroundColor: color + '1A' }]}>
                    <Text style={[s.statusTxt, { color }]}>{label}</Text>
                  </View>
                </View>

                <View style={s.myBookMeta}>
                  <Ionicons name="calendar-outline" size={12} color={T.ink3} />
                  <Text style={s.myBookMetaTxt}>{displayDate(item.booking_date)}</Text>
                  <Ionicons name="people-outline" size={12} color={T.ink3} />
                  <Text style={s.myBookMetaTxt}>{item.group_size} pax</Text>
                </View>

                {item.meeting_point ? (
                  <View style={s.myBookMeta}>
                    <Ionicons name="location-outline" size={12} color={T.ink3} />
                    <Text style={s.myBookMetaTxt}>{item.meeting_point}</Text>
                  </View>
                ) : null}

                {/* Add-on services */}
                {item.services?.length > 0 && (
                  <View style={s.servicesList}>
                    <Text style={s.servicesLabel}>Add-ons:</Text>
                    {item.services.map(svc => (
                      <Text key={svc.id} style={s.serviceItem}>
                        · {svc.name} — ₱{Number(svc.price_at_booking).toLocaleString()}
                      </Text>
                    ))}
                  </View>
                )}

                {/* Rejection */}
                {item.status === 'rejected' && item.rejection_reason ? (
                  <View style={s.rejectionBox}>
                    <Ionicons name="close-circle-outline" size={13} color="#ef4444" />
                    <Text style={s.rejectionText}>Reason: {item.rejection_reason}</Text>
                  </View>
                ) : null}

                {/* Awaiting confirmation */}
                {item.status === 'pending_confirmation' ? (
                  <View style={s.awaitingBox}>
                    <Ionicons name="hourglass-outline" size={13} color="#7c3aed" />
                    <Text style={s.awaitingText}>Your guide marked this tour as done. Please confirm to complete it.</Text>
                  </View>
                ) : null}

                <View style={s.myBookFooter}>
                  <Text style={s.myBookAmount}>₱{Number(item.total_price).toLocaleString()}</Text>

                  {item.status === 'pending_confirmation' && (
                    <TouchableOpacity style={s.confirmBtn} onPress={() => setConfirmingId(item.id)} activeOpacity={0.85}>
                      <Ionicons name="checkmark-circle-outline" size={14} color={T.white} />
                      <Text style={s.confirmBtnTxt}>Confirm Done</Text>
                    </TouchableOpacity>
                  )}

                  {item.status === 'completed' && !item.rating && (
                    <TouchableOpacity style={s.rateBtn} onPress={() => { setRateBooking(item); setRateStars(0); setRateComment(''); }} activeOpacity={0.85}>
                      <Ionicons name="star-outline" size={14} color={T.coral} />
                      <Text style={s.rateBtnTxt}>Rate Guide</Text>
                    </TouchableOpacity>
                  )}

                  {item.rating ? (
                    <View style={{ flexDirection: 'row', gap: 2 }}>
                      {Array.from({ length: 5 }).map((_, i) => (
                        <Ionicons key={i} name="star" size={12} color={i < item.rating! ? '#fbbf24' : T.border} />
                      ))}
                    </View>
                  ) : null}
                </View>
              </View>
            );
          }}
        />
      )}

      {/* Sliding Sheet */}
      {step !== 'list' && (
        <View style={StyleSheet.absoluteFillObject}>
          <TouchableOpacity style={sh.backdrop} activeOpacity={1} onPress={closeSheet} />
          <Animated.View style={[sh.sheet, { transform: [{ translateY: slideAnim }] }]}>
            <View style={sh.handle} />
            {renderSheetContent()}
          </Animated.View>
        </View>
      )}

      {/* Booking Summary Modal */}
      <Modal visible={showSummary} transparent animationType="fade" onRequestClose={() => setShowSummary(false)}>
        <View style={sm.overlay}>
          <View style={sm.card}>
            <Text style={sm.title}>📋 Booking Summary</Text>
            <View style={sm.row}>
              <Text style={sm.label}>Spot</Text>
              <Text style={sm.val}>{selectedSpot?.name}</Text>
            </View>
            <View style={sm.row}>
              <Text style={sm.label}>Guide</Text>
              <Text style={sm.val}>{selectedGuide?.full_name}</Text>
            </View>
            <View style={sm.row}>
              <Text style={sm.label}>Date</Text>
              <Text style={sm.val}>{selectedDate ? displayDate(selectedDate) : '—'}</Text>
            </View>
            <View style={sm.row}>
              <Text style={sm.label}>Group Size</Text>
              <Text style={sm.val}>{groupSize} pax</Text>
            </View>
            <View style={sm.row}>
              <Text style={sm.label}>Guide Rate</Text>
              <Text style={sm.val}>₱{Number(selectedGuide?.guide_rate ?? 0).toLocaleString()} × {groupSize}</Text>
            </View>
            {selectedServices.length > 0 && selectedServices.map(svc => (
              <View key={svc.id} style={sm.row}>
                <Text style={sm.label}>{svc.name}</Text>
                <Text style={sm.val}>₱{Number(svc.price).toLocaleString()}</Text>
              </View>
            ))}
            {meetingPoint ? (
              <View style={sm.row}>
                <Text style={sm.label}>Meeting Point</Text>
                <Text style={sm.val}>{meetingPoint}</Text>
              </View>
            ) : null}
            <View style={sm.divider} />
            <View style={sm.row}>
              <Text style={[sm.label, { fontWeight: '800' }]}>Total</Text>
              <Text style={sm.totalVal}>₱{computeTotal().toLocaleString()}</Text>
            </View>
            <Text style={sm.notice}>Your booking will be sent to the guide for confirmation.</Text>
            <View style={sm.btnRow}>
              <TouchableOpacity style={sm.cancelBtn} onPress={() => setShowSummary(false)} disabled={submitting}>
                <Text style={sm.cancelTxt}>Cancel</Text>
              </TouchableOpacity>
              <TouchableOpacity
                style={[sm.okBtn, submitting && { opacity: 0.7 }]}
                onPress={confirmBooking}
                disabled={submitting}
                activeOpacity={0.88}
              >
                {submitting
                  ? <ActivityIndicator size="small" color={T.white} style={{ paddingVertical: 12 }} />
                  : <LinearGradient colors={[T.coral, T.teal]} style={sm.okGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                      <Text style={sm.okTxt}>Confirm Booking</Text>
                    </LinearGradient>
                }
              </TouchableOpacity>
            </View>
          </View>
        </View>
      </Modal>

      {/* Confirm Done Modal */}
      <Modal visible={!!confirmingId} transparent animationType="fade" onRequestClose={() => setConfirmingId(null)}>
        <View style={sm.overlay}>
          <View style={sm.card}>
            <Text style={sm.title}>✅ Confirm Tour Done?</Text>
            <Text style={sm.notice}>Please confirm that your tour has been completed. This will unlock the rating option.</Text>
            <View style={sm.btnRow}>
              <TouchableOpacity style={sm.cancelBtn} onPress={() => setConfirmingId(null)} disabled={confirming}>
                <Text style={sm.cancelTxt}>Cancel</Text>
              </TouchableOpacity>
              <TouchableOpacity style={[sm.okBtn, confirming && { opacity: 0.7 }]} onPress={handleConfirmDone} disabled={confirming} activeOpacity={0.88}>
                {confirming
                  ? <ActivityIndicator size="small" color={T.white} style={{ paddingVertical: 12 }} />
                  : <LinearGradient colors={['#16a34a', '#15803d']} style={sm.okGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                      <Text style={sm.okTxt}>Yes, Confirm</Text>
                    </LinearGradient>
                }
              </TouchableOpacity>
            </View>
          </View>
        </View>
      </Modal>

      {/* Rate Guide Modal */}
      <Modal visible={!!rateBooking} transparent animationType="fade" onRequestClose={() => setRateBooking(null)}>
        <View style={sm.overlay}>
          <View style={sm.card}>
            <Text style={sm.title}>⭐ Rate Your Guide</Text>
            {rateBooking && <Text style={[sm.notice, { marginBottom: 8 }]}>How was your experience with {rateBooking.guide_name}?</Text>}
            <View style={{ flexDirection: 'row', justifyContent: 'center', gap: 8, marginVertical: 16 }}>
              {[1, 2, 3, 4, 5].map(star => (
                <TouchableOpacity key={star} onPress={() => setRateStars(star)} activeOpacity={0.7}>
                  <Ionicons name={star <= rateStars ? 'star' : 'star-outline'} size={36} color={star <= rateStars ? '#fbbf24' : T.border} />
                </TouchableOpacity>
              ))}
            </View>
            <TextInput
              style={sm.commentInput}
              value={rateComment}
              onChangeText={setRateComment}
              placeholder="Leave a comment (optional)"
              placeholderTextColor={T.ink3}
              multiline
              numberOfLines={3}
              textAlignVertical="top"
            />
            <View style={sm.btnRow}>
              <TouchableOpacity style={sm.cancelBtn} onPress={() => setRateBooking(null)} disabled={ratingSubmitting}>
                <Text style={sm.cancelTxt}>Cancel</Text>
              </TouchableOpacity>
              <TouchableOpacity style={[sm.okBtn, ratingSubmitting && { opacity: 0.7 }]} onPress={handleSubmitRating} disabled={ratingSubmitting} activeOpacity={0.88}>
                {ratingSubmitting
                  ? <ActivityIndicator size="small" color={T.white} style={{ paddingVertical: 12 }} />
                  : <LinearGradient colors={[T.coral, T.teal]} style={sm.okGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                      <Text style={sm.okTxt}>Submit Rating</Text>
                    </LinearGradient>
                }
              </TouchableOpacity>
            </View>
          </View>
        </View>
      </Modal>

    </View>
  );
}

// ── Styles ────────────────────────────────────────────────────
const s = StyleSheet.create({
  root:           { flex: 1, backgroundColor: T.bg },
  center:         { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:         { paddingHorizontal: 20, paddingBottom: 16 },
  hTitle:         { fontSize: 22, lineHeight: 28, marginBottom: 2 },
  hSub:           { color: 'rgba(255,255,255,0.7)', fontSize: 12, marginBottom: 14 },
  tabBar:         { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.15)', borderRadius: 14, padding: 3, gap: 3 },
  tabBtn:         { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 5, paddingVertical: 8, borderRadius: 11 },
  tabBtnActive:   { backgroundColor: T.white },
  tabTxt:         { fontSize: 12, fontWeight: '600', color: 'rgba(255,255,255,0.85)' },
  tabTxtActive:   { color: T.teal, fontWeight: '800' },
  tabBadge:       { backgroundColor: T.coral, borderRadius: 999, paddingHorizontal: 6, paddingVertical: 1 },
  tabBadgeActive: { backgroundColor: T.coral },
  tabBadgeTxt:    { fontSize: 9, fontWeight: '800', color: T.white },
  list:           { padding: 16, paddingBottom: 100 },

  bookBtn:        { borderRadius: 14, overflow: 'hidden', marginBottom: 16 },
  bookBtnGrad:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 14 },
  bookBtnTxt:     { color: T.white, fontWeight: '800', fontSize: 15 },

  guideCard:      { flexDirection: 'row', alignItems: 'center', backgroundColor: T.white, borderRadius: 16, padding: 14, marginBottom: 10, gap: 12, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 8, elevation: 3, borderWidth: 1, borderColor: T.border },
  guideCardLeft:  {},
  guideAvatar:    { width: 54, height: 54, borderRadius: 27, backgroundColor: T.teal, justifyContent: 'center', alignItems: 'center' },
  guideAvatarTxt: { color: T.white, fontWeight: '800', fontSize: 18 },
  guideName:      { fontWeight: '700', fontSize: 14, color: T.ink },
  guideBio:       { fontSize: 11, color: T.ink3, marginTop: 3, lineHeight: 16 },
  guideRate:      { fontSize: 12, color: T.coral, fontWeight: '700', marginTop: 4 },
  guideBookBtn:   { backgroundColor: T.coral + '15', borderRadius: 999, paddingHorizontal: 14, paddingVertical: 7, borderWidth: 1, borderColor: T.coral + '40' },
  guideBookBtnTxt:{ color: T.coral, fontWeight: '700', fontSize: 12 },

  myBookCard:     { backgroundColor: T.white, borderRadius: 16, padding: 14, marginBottom: 10, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 8, elevation: 3, borderWidth: 1, borderColor: T.border },
  myBookHeader:   { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 8 },
  myBookIconBox:  { width: 40, height: 40, borderRadius: 12, backgroundColor: T.teal + '15', justifyContent: 'center', alignItems: 'center' },
  myBookSpot:     { fontWeight: '800', fontSize: 14, color: T.ink },
  myBookGuide:    { color: T.ink3, fontSize: 11, marginTop: 1 },
  statusBadge:    { paddingHorizontal: 8, paddingVertical: 4, borderRadius: 999 },
  statusTxt:      { fontSize: 9, fontWeight: '800' },
  myBookMeta:     { flexDirection: 'row', alignItems: 'center', gap: 5, marginBottom: 3 },
  myBookMetaTxt:  { color: T.ink3, fontSize: 11 },
  myBookFooter:   { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 10, paddingTop: 10, borderTopWidth: 1, borderTopColor: T.border },
  myBookAmount:   { color: T.teal, fontWeight: '800', fontSize: 15 },

  servicesList:   { backgroundColor: T.sand, borderRadius: 10, padding: 10, marginTop: 6, marginBottom: 4 },
  servicesLabel:  { fontSize: 10, fontWeight: '700', color: T.ink3, marginBottom: 4, textTransform: 'uppercase' },
  serviceItem:    { fontSize: 11, color: T.ink2, lineHeight: 18 },

  rejectionBox:   { flexDirection: 'row', alignItems: 'flex-start', gap: 5, backgroundColor: '#fee2e2', borderRadius: 10, padding: 10, marginBottom: 8 },
  rejectionText:  { color: '#ef4444', fontSize: 11, flex: 1, lineHeight: 16, fontWeight: '600' },
  awaitingBox:    { flexDirection: 'row', alignItems: 'flex-start', gap: 5, backgroundColor: '#ede9fe', borderRadius: 10, padding: 10, marginBottom: 8 },
  awaitingText:   { color: '#7c3aed', fontSize: 11, flex: 1, lineHeight: 16, fontWeight: '600' },

  confirmBtn:     { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: '#7c3aed', borderRadius: 999, paddingHorizontal: 12, paddingVertical: 7 },
  confirmBtnTxt:  { color: T.white, fontSize: 11, fontWeight: '700' },
  rateBtn:        { flexDirection: 'row', alignItems: 'center', gap: 4, borderWidth: 1.5, borderColor: T.coral + '50', borderRadius: 999, paddingHorizontal: 12, paddingVertical: 5 },
  rateBtnTxt:     { color: T.coral, fontSize: 11, fontWeight: '700' },

  emptyWrap:      { alignItems: 'center', marginTop: 80, gap: 8 },
  emptyTitle:     { fontSize: 18, fontWeight: '700', color: T.ink },
  emptySub:       { color: T.ink3, fontSize: 13 },
  emptyBtn:       { marginTop: 8, backgroundColor: T.coral, borderRadius: 999, paddingHorizontal: 24, paddingVertical: 10 },
  emptyBtnTxt:    { color: T.white, fontWeight: '700', fontSize: 13 },
});

const sh = StyleSheet.create({
  backdrop:       { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(0,0,0,0.45)' },
  sheet:          { position: 'absolute', bottom: 0, left: 0, right: 0, height: SH * 0.88, backgroundColor: T.white, borderTopLeftRadius: 24, borderTopRightRadius: 24, overflow: 'hidden' },
  handle:         { width: 40, height: 4, borderRadius: 2, backgroundColor: T.border, alignSelf: 'center', marginTop: 10, marginBottom: 4 },
  sheetHeader:    { flexDirection: 'row', alignItems: 'center', paddingHorizontal: 16, paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: T.border },
  backBtn:        { width: 36, height: 36, borderRadius: 18, justifyContent: 'center', alignItems: 'center', backgroundColor: T.sand },
  sheetTitle:     { flex: 1, textAlign: 'center', fontWeight: '800', fontSize: 15, color: T.ink },
  footer:         { padding: 16, borderTopWidth: 1, borderTopColor: T.border },
  bookNowBtn:     { borderRadius: 14, overflow: 'hidden' },
  bookNowGrad:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 14 },
  bookNowTxt:     { color: T.white, fontWeight: '800', fontSize: 14 },

  selectedBar:    { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: T.sand, paddingHorizontal: 16, paddingVertical: 10, borderBottomWidth: 1, borderBottomColor: T.border },
  selectedBarTxt: { fontSize: 13, fontWeight: '600', color: T.ink, flex: 1 },

  spotCard:       { flexDirection: 'row', alignItems: 'center', backgroundColor: T.white, borderRadius: 16, padding: 12, marginBottom: 10, gap: 12, borderWidth: 1, borderColor: T.border },
  spotThumb:      {},
  spotName:       { fontWeight: '700', fontSize: 14, color: T.ink },
  spotLoc:        { fontSize: 11, color: T.ink3 },

  guideCard:      { flexDirection: 'row', alignItems: 'center', backgroundColor: T.sand, borderRadius: 16, padding: 14, marginBottom: 10, gap: 12 },
  guideAvatar:    { width: 52, height: 52, borderRadius: 26, backgroundColor: T.teal, justifyContent: 'center', alignItems: 'center' },
  guideAvatarTxt: { color: T.white, fontWeight: '800', fontSize: 16 },
  guideName:      { fontWeight: '700', fontSize: 14, color: T.ink },
  guideBio:       { fontSize: 11, color: T.ink3, marginTop: 2 },
  guideRate:      { fontSize: 12, color: T.coral, fontWeight: '700', marginTop: 4 },

  svcCard:        { flexDirection: 'row', alignItems: 'center', backgroundColor: T.sand, borderRadius: 14, padding: 14, marginBottom: 8, gap: 10, borderWidth: 1.5, borderColor: T.border },
  svcCardActive:  { borderColor: T.teal, backgroundColor: T.teal + '0C' },
  svcName:        { fontWeight: '700', fontSize: 13, color: T.ink },
  svcLoc:         { fontSize: 11, color: T.ink3, marginTop: 2 },
  svcPrice:       { fontWeight: '700', fontSize: 13, color: T.ink2 },
  svcCheck:       { width: 24, height: 24, borderRadius: 12, borderWidth: 2, borderColor: T.border, justifyContent: 'center', alignItems: 'center' },
  svcCheckActive: { backgroundColor: T.teal, borderColor: T.teal },

  emptyBox:       { alignItems: 'center', padding: 40, gap: 10 },
  emptyTxt:       { color: T.ink3, fontSize: 14, textAlign: 'center' },

  summaryBar:     { backgroundColor: T.teal + '0F', borderRadius: 14, padding: 14, marginBottom: 16, borderLeftWidth: 3, borderLeftColor: T.teal },
  summaryBarSpot: { fontWeight: '800', fontSize: 14, color: T.ink },
  summaryBarGuide:{ color: T.ink3, fontSize: 12, marginTop: 2 },
  summaryBarServices: { color: T.teal, fontSize: 11, marginTop: 4, fontWeight: '600' },

  fieldLabel:     { fontWeight: '700', fontSize: 13, color: T.ink, marginBottom: 8 },
  dateChip:       { alignItems: 'center', paddingHorizontal: 12, paddingVertical: 10, borderRadius: 14, backgroundColor: T.sand, marginRight: 8, borderWidth: 1.5, borderColor: T.border, minWidth: 60 },
  dateChipActive: { backgroundColor: T.coral, borderColor: T.coral },
  dateChipDay:    { fontSize: 10, fontWeight: '600', color: T.ink3 },
  dateChipNum:    { fontSize: 20, fontWeight: '800', color: T.ink },
  dateChipMon:    { fontSize: 10, color: T.ink3 },
  dateChipTxtActive: { color: T.white },
  counterRow:     { flexDirection: 'row', alignItems: 'center', gap: 16 },
  counterBtn:     { width: 40, height: 40, borderRadius: 20, backgroundColor: T.coral + '15', justifyContent: 'center', alignItems: 'center' },
  counterVal:     { fontSize: 24, fontWeight: '800', color: T.ink, minWidth: 40, textAlign: 'center' },
  textInput:      { backgroundColor: T.sand, borderRadius: 12, padding: 13, borderWidth: 1, borderColor: T.border, fontSize: 14, color: T.ink },
});

const sm = StyleSheet.create({
  overlay:      { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'center', alignItems: 'center', padding: 16 },
  card:         { backgroundColor: T.white, borderRadius: 24, padding: 20, width: '100%', shadowColor: '#000', shadowOffset: { width: 0, height: 4 }, shadowOpacity: 0.1, shadowRadius: 16, elevation: 8 },
  title:        { fontWeight: '800', fontSize: 17, color: T.ink, textAlign: 'center', marginBottom: 16 },
  row:          { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: T.border },
  label:        { color: T.ink3, fontSize: 12, fontWeight: '600', flex: 1 },
  val:          { color: T.ink, fontSize: 13, fontWeight: '600', flex: 2, textAlign: 'right' },
  divider:      { height: 1, backgroundColor: T.border, marginVertical: 8 },
  totalVal:     { color: T.teal, fontWeight: '800', fontSize: 17, flex: 2, textAlign: 'right' },
  notice:       { color: T.ink3, fontSize: 12, textAlign: 'center', marginTop: 12, lineHeight: 18 },
  btnRow:       { flexDirection: 'row', gap: 10, marginTop: 16 },
  cancelBtn:    { flex: 1, paddingVertical: 12, borderRadius: 14, borderWidth: 1.5, borderColor: T.border, alignItems: 'center' },
  cancelTxt:    { color: T.ink3, fontWeight: '700', fontSize: 14 },
  okBtn:        { flex: 2, borderRadius: 14, overflow: 'hidden' },
  okGrad:       { paddingVertical: 12, alignItems: 'center', justifyContent: 'center' },
  okTxt:        { color: T.white, fontWeight: '800', fontSize: 14 },
  commentInput: { backgroundColor: T.sand, borderRadius: 12, padding: 13, minHeight: 80, borderWidth: 1, borderColor: T.border, fontSize: 13, color: T.ink, textAlignVertical: 'top', marginBottom: 12 },
});