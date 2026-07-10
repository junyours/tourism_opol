import React, { useState, useEffect, useCallback } from 'react';
import {
  View, Text, FlatList, TouchableOpacity, StyleSheet,
  ScrollView, ActivityIndicator, Modal, Alert, TextInput,
  Platform,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router } from 'expo-router';
import { bookingApi, spotsApi, servicesApi } from '../../../services/api';
import { T, getAvailableDates, fmtDate, displayDate, formatPeso } from './bookingShared';

type Step = 'spots' | 'datetime' | 'services' | 'guide' | 'summary';

interface Spot { id: string; name: string; description?: string; image_url?: string; barangay?: string; average_rating?: number; entrance_fee?: number; }
interface Service { id: string; name: string; description?: string; price_min?: number; price_max?: number; unit?: string; provider_name?: string; contact_phone?: string; provider_id?: string; }
interface Guide { id: string; full_name: string; bio?: string; avatar_url?: string; guide_rate: number; guide_rate_excess?: number; avg_rating?: number; total_tours?: number; phone?: string; }

const MIN_HOURS = 5;
const MAX_SPOTS = 3;

function StepBar({ current }: { current: number }) {
  const steps = ['Spots', 'Date & Time', 'Services', 'Guide', 'Summary'];
  return (
    <ScrollView horizontal showsHorizontalScrollIndicator={false} style={sb.wrap} contentContainerStyle={sb.content}>
      {steps.map((s, i) => (
        <React.Fragment key={s}>
          <View style={sb.step}>
            <View style={[sb.dot, i <= current && { backgroundColor: T.coral }]}>
              {i < current
                ? <Ionicons name="checkmark" size={11} color={T.white} />
                : <Text style={[sb.dotTxt, i === current && { color: T.white }]}>{i + 1}</Text>
              }
            </View>
            <Text style={[sb.lbl, i === current && { color: T.coral, fontWeight: '700' }]}>{s}</Text>
          </View>
          {i < steps.length - 1 && <View style={[sb.line, i < current && { backgroundColor: T.coral }]} />}
        </React.Fragment>
      ))}
    </ScrollView>
  );
}

const sb = StyleSheet.create({
  wrap:    { backgroundColor: T.white, borderBottomWidth: 1, borderBottomColor: T.border },
  content: { paddingHorizontal: 16, paddingVertical: 12, alignItems: 'center' },
  step:    { alignItems: 'center', gap: 3 },
  dot:     { width: 24, height: 24, borderRadius: 12, backgroundColor: T.border, justifyContent: 'center', alignItems: 'center' },
  dotTxt:  { fontSize: 10, fontWeight: '700', color: T.ink3 },
  lbl:     { fontSize: 9, color: T.ink3, fontWeight: '600' },
  line:    { width: 24, height: 2, backgroundColor: T.border, marginBottom: 12 },
});

export default function CustomBookingScreen() {
  const insets = useSafeAreaInsets();
  const [step, setStep] = useState<Step>('spots');

  // Data
  const [spots,    setSpots]    = useState<Spot[]>([]);
  const [services, setServices] = useState<Service[]>([]);
  const [guides,   setGuides]   = useState<Guide[]>([]);
  const [loading,  setLoading]  = useState(true);
  const [submitting, setSubmitting] = useState(false);

  // Selections
  const [selectedSpots,    setSelectedSpots]    = useState<Spot[]>([]);
  const [selectedDate,     setSelectedDate]     = useState('');
  const [startTime,        setStartTime]        = useState('08:00');
  const [hours,            setHours]            = useState(MIN_HOURS);
  const [groupSize,        setGroupSize]        = useState(1);
  const [meetingPoint,     setMeetingPoint]     = useState('');
  const [notes,            setNotes]            = useState('');
  const [selectedServices, setSelectedServices] = useState<Service[]>([]);
  const [selectedGuide,    setSelectedGuide]    = useState<Guide | null>(null);
  const [paymentType,      setPaymentType]      = useState<'online' | 'cash'>('cash');

  // Modals
  const [previewSpot,    setPreviewSpot]    = useState<Spot | null>(null);
  const [previewService, setPreviewService] = useState<Service | null>(null);
  const [previewGuide,   setPreviewGuide]   = useState<Guide | null>(null);

  const stepIndex = { spots: 0, datetime: 1, services: 2, guide: 3, summary: 4 }[step];
  const dates = getAvailableDates(30);
  const hasServices = selectedServices.length > 0;

  const load = useCallback(async () => {
    try {
      const [spotsRes, servicesRes, guidesRes] = await Promise.all([
        spotsApi.list({ per_page: 30 }),
        servicesApi.list({ per_page: 30 }),
        bookingApi.guides(),
      ]);
      setSpots(spotsRes.data?.data ?? []);
      setServices(servicesRes.data?.data ?? []);
      setGuides(guidesRes.data?.data ?? []);
    } catch (e) { console.warn('CustomBooking load error', e); }
    finally { setLoading(false); }
  }, []);

  useEffect(() => { load(); }, [load]);

  const toggleSpot = (spot: Spot) => {
    setSelectedSpots(prev => {
      if (prev.find(s => s.id === spot.id)) return prev.filter(s => s.id !== spot.id);
      if (prev.length >= MAX_SPOTS) { Alert.alert('Max 3 spots', 'You can select up to 3 spots only.'); return prev; }
      return [...prev, spot];
    });
  };

  const toggleService = (svc: Service) => {
    setSelectedServices(prev =>
      prev.find(s => s.id === svc.id) ? prev.filter(s => s.id !== svc.id) : [...prev, svc]
    );
  };

  const guideTotal = () => {
    const rate = selectedGuide?.guide_rate ?? 0;
    const excessRate = selectedGuide?.guide_rate_excess ?? rate;
    const base = rate * MIN_HOURS;
    const excess = hours > MIN_HOURS ? excessRate * (hours - MIN_HOURS) : 0;
    return base + excess;
  };

  const servicesTotal = () => selectedServices.reduce((sum, s) => sum + (s.price_min ?? 0), 0);
  const computeTotal  = () => guideTotal() + servicesTotal();
  const downpayment   = () => Math.round(computeTotal() * 0.1);

  const handleSubmit = async () => {
    if (!selectedDate || !selectedGuide || selectedSpots.length === 0) return;
    setSubmitting(true);
    try {
      await bookingApi.create({
        booking_type:  'custom',
        spot_ids:      selectedSpots.map(s => s.id),
        tour_guide_id: selectedGuide.id,
        booking_date:  selectedDate,
        start_time:    startTime,
        hours,
        group_size:    groupSize,
        meeting_point: meetingPoint || null,
        notes:         notes || null,
        services:      selectedServices.map(s => ({ id: s.id, name: s.name, price_at_booking: s.price_min ?? 0 })),
        payment_type:  paymentType,
        total_price:   computeTotal(),
      });
      router.replace('/(tourist)/bookings/BookingSuccessScreen' as any);
    } catch (e: any) {
      Alert.alert('Booking Failed', e?.response?.data?.message ?? 'Something went wrong.');
    } finally { setSubmitting(false); }
  };

  // ── Step 1: Spots ─────────────────────────────────────────
  const renderSpots = () => (
    <FlatList
      data={spots}
      keyExtractor={s => s.id}
      contentContainerStyle={s2.list}
      showsVerticalScrollIndicator={false}
      ListHeaderComponent={
        <View style={s2.infoBox}>
          <Ionicons name="information-circle-outline" size={16} color={T.teal} />
          <Text style={s2.infoTxt}>Select 1 to 3 spots for your custom tour</Text>
          <Text style={s2.infoCount}>{selectedSpots.length}/{MAX_SPOTS}</Text>
        </View>
      }
      renderItem={({ item }) => {
        const selected = !!selectedSpots.find(s => s.id === item.id);
        return (
          <TouchableOpacity
            style={[s2.spotCard, selected && s2.spotCardActive]}
            onPress={() => toggleSpot(item)}
            activeOpacity={0.85}
          >
            {item.image_url
              ? <Image source={{ uri: item.image_url }} style={s2.spotImg} contentFit="cover" cachePolicy="memory-disk" />
              : <View style={[s2.spotImg, s2.spotImgPlaceholder]}><Text style={{ fontSize: 28 }}>🏖️</Text></View>
            }
            <View style={s2.spotBody}>
              <Text style={[s2.spotName, selected && { color: T.teal }]} numberOfLines={1}>{item.name}</Text>
              {item.barangay && (
                <View style={s2.spotMeta}>
                  <Ionicons name="location-outline" size={11} color={T.ink3} />
                  <Text style={s2.spotMetaTxt}>{item.barangay}</Text>
                </View>
              )}
              {Number(item.average_rating) > 0 && (
                <View style={s2.spotMeta}>
                  <Ionicons name="star" size={11} color="#fbbf24" />
                  <Text style={s2.spotMetaTxt}>{Number(item.average_rating).toFixed(1)}</Text>
                </View>
              )}
              {item.entrance_fee ? <Text style={s2.spotFee}>Entrance: {formatPeso(item.entrance_fee)}</Text> : null}
            </View>
            <View style={s2.spotRight}>
              <TouchableOpacity style={s2.detailBtn} onPress={() => setPreviewSpot(item)}>
                <Ionicons name="eye-outline" size={14} color={T.ink3} />
              </TouchableOpacity>
              <View style={[s2.check, selected && s2.checkActive]}>
                {selected && <Ionicons name="checkmark" size={14} color={T.white} />}
              </View>
            </View>
          </TouchableOpacity>
        );
      }}
      ListFooterComponent={
        selectedSpots.length > 0 ? (
          <TouchableOpacity style={s2.nextBtn} onPress={() => setStep('datetime')}>
            <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
              <Text style={s2.nextBtnTxt}>Continue with {selectedSpots.length} spot(s)</Text>
              <Ionicons name="arrow-forward" size={18} color={T.white} />
            </LinearGradient>
          </TouchableOpacity>
        ) : null
      }
    />
  );

  // ── Step 2: Date & Time ───────────────────────────────────
  const renderDateTime = () => (
    <ScrollView contentContainerStyle={[s2.list, { gap: 16 }]} showsVerticalScrollIndicator={false}>
      {/* Selected spots summary */}
      <View style={s2.selectedBox}>
        <Text style={s2.selectedBoxTitle}>Selected Spots ({selectedSpots.length})</Text>
        {selectedSpots.map(sp => (
          <Text key={sp.id} style={s2.selectedBoxItem}>📍 {sp.name}</Text>
        ))}
      </View>

      {/* Date */}
      <Text style={s2.fieldLabel}>Select Date <Text style={{ color: T.coral }}>*</Text></Text>
      <Text style={s2.fieldSub}>Must be at least 1 day ahead</Text>
      <View style={s2.dateGrid}>
        {dates.map(d => {
          const str = fmtDate(d);
          const isSelected = selectedDate === str;
          return (
            <TouchableOpacity
              key={str}
              style={[s2.dateChip, isSelected && s2.dateChipActive]}
              onPress={() => setSelectedDate(str)}
              activeOpacity={0.8}
            >
              <Text style={[s2.dateChipDay, isSelected && s2.dateChipTxtActive]}>{d.toLocaleDateString('en-PH', { weekday: 'short' })}</Text>
              <Text style={[s2.dateChipNum, isSelected && s2.dateChipTxtActive]}>{d.getDate()}</Text>
              <Text style={[s2.dateChipMon, isSelected && s2.dateChipTxtActive]}>{d.toLocaleDateString('en-PH', { month: 'short' })}</Text>
            </TouchableOpacity>
          );
        })}
      </View>

      {/* Start time */}
      <Text style={s2.fieldLabel}>Start Time</Text>
      <View style={s2.timeRow}>
        {['06:00','07:00','08:00','09:00','10:00','11:00'].map(t => (
          <TouchableOpacity
            key={t}
            style={[s2.timeChip, startTime === t && s2.timeChipActive]}
            onPress={() => setStartTime(t)}
          >
            <Text style={[s2.timeChipTxt, startTime === t && { color: T.white }]}>{t}</Text>
          </TouchableOpacity>
        ))}
      </View>

      {/* Duration */}
      <Text style={s2.fieldLabel}>Duration (hours)</Text>
      <Text style={s2.fieldSub}>Minimum 5 hours</Text>
      <View style={s2.counterRow}>
        <TouchableOpacity style={s2.counterBtn} onPress={() => setHours(v => Math.max(MIN_HOURS, v - 1))}>
          <Ionicons name="remove" size={20} color={T.coral} />
        </TouchableOpacity>
        <Text style={s2.counterVal}>{hours}</Text>
        <TouchableOpacity style={s2.counterBtn} onPress={() => setHours(v => v + 1)}>
          <Ionicons name="add" size={20} color={T.coral} />
        </TouchableOpacity>
        <Text style={s2.counterUnit}>hours</Text>
      </View>

      {/* Group size */}
      <Text style={s2.fieldLabel}>Group Size</Text>
      <View style={s2.counterRow}>
        <TouchableOpacity style={s2.counterBtn} onPress={() => setGroupSize(v => Math.max(1, v - 1))}>
          <Ionicons name="remove" size={20} color={T.coral} />
        </TouchableOpacity>
        <Text style={s2.counterVal}>{groupSize}</Text>
        <TouchableOpacity style={s2.counterBtn} onPress={() => setGroupSize(v => v + 1)}>
          <Ionicons name="add" size={20} color={T.coral} />
        </TouchableOpacity>
        <Text style={s2.counterUnit}>persons</Text>
      </View>

      {/* Meeting point */}
      <Text style={s2.fieldLabel}>Meeting Point (Optional)</Text>
      <TextInput
        style={s2.textInput}
        value={meetingPoint}
        onChangeText={setMeetingPoint}
        placeholder="e.g. Opol Municipal Hall entrance"
        placeholderTextColor={T.ink3}
      />

      {/* Notes */}
      <Text style={s2.fieldLabel}>Notes (Optional)</Text>
      <TextInput
        style={[s2.textInput, { minHeight: 72, textAlignVertical: 'top' }]}
        value={notes}
        onChangeText={setNotes}
        placeholder="Any special requests or notes…"
        placeholderTextColor={T.ink3}
        multiline
      />

      <TouchableOpacity
        style={[s2.nextBtn, !selectedDate && { opacity: 0.5 }]}
        disabled={!selectedDate}
        onPress={() => setStep('services')}
      >
        <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
          <Text style={s2.nextBtnTxt}>Add Services</Text>
          <Ionicons name="arrow-forward" size={18} color={T.white} />
        </LinearGradient>
      </TouchableOpacity>
    </ScrollView>
  );

  // ── Step 3: Services ──────────────────────────────────────
  const renderServices = () => (
    <FlatList
      data={services}
      keyExtractor={s => s.id}
      contentContainerStyle={s2.list}
      showsVerticalScrollIndicator={false}
      ListHeaderComponent={
        <View style={s2.infoBox}>
          <Ionicons name="information-circle-outline" size={16} color={T.teal} />
          <Text style={s2.infoTxt}>Add local services to your tour (optional)</Text>
        </View>
      }
      ListEmptyComponent={
        <View style={s2.empty}>
          <Text style={{ fontSize: 40 }}>🛠️</Text>
          <Text style={s2.emptyTitle}>No services available</Text>
        </View>
      }
      renderItem={({ item: svc }) => {
        const isSelected = !!selectedServices.find(s => s.id === svc.id);
        return (
          <TouchableOpacity
            style={[s2.svcCard, isSelected && s2.svcCardActive]}
            onPress={() => toggleService(svc)}
            activeOpacity={0.85}
          >
            <View style={{ flex: 1 }}>
              <Text style={[s2.svcName, isSelected && { color: T.teal }]}>{svc.name}</Text>
              {svc.provider_name && <Text style={s2.svcProvider}>By {svc.provider_name}</Text>}
              <Text style={s2.svcPrice}>
                {svc.price_min === svc.price_max
                  ? formatPeso(svc.price_min ?? 0)
                  : `${formatPeso(svc.price_min ?? 0)} – ${formatPeso(svc.price_max ?? 0)}`
                }
                {svc.unit ? ` / ${svc.unit}` : ''}
              </Text>
            </View>
            <View style={s2.svcRight}>
              <TouchableOpacity style={s2.detailBtn} onPress={() => setPreviewService(svc)}>
                <Ionicons name="eye-outline" size={14} color={T.ink3} />
              </TouchableOpacity>
              <View style={[s2.check, isSelected && s2.checkActive]}>
                {isSelected && <Ionicons name="checkmark" size={14} color={T.white} />}
              </View>
            </View>
          </TouchableOpacity>
        );
      }}
      ListFooterComponent={
        <TouchableOpacity style={[s2.nextBtn, { marginTop: 8 }]} onPress={() => setStep('guide')}>
          <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
            <Text style={s2.nextBtnTxt}>
              {selectedServices.length > 0 ? `Continue with ${selectedServices.length} service(s)` : 'Skip, choose guide'}
            </Text>
            <Ionicons name="arrow-forward" size={18} color={T.white} />
          </LinearGradient>
        </TouchableOpacity>
      }
    />
  );

  // ── Step 4: Guide ─────────────────────────────────────────
  const renderGuide = () => (
    <FlatList
      data={guides}
      keyExtractor={g => g.id}
      contentContainerStyle={s2.list}
      showsVerticalScrollIndicator={false}
      ListHeaderComponent={
        <View style={s2.selectedBox}>
          <Text style={s2.selectedBoxTitle}>📅 {displayDate(selectedDate)} · {hours}hrs · {groupSize} pax</Text>
        </View>
      }
      ListEmptyComponent={
        <View style={s2.empty}>
          <Text style={{ fontSize: 40 }}>🧭</Text>
          <Text style={s2.emptyTitle}>No guides available</Text>
          <Text style={s2.emptySub}>Try a different date</Text>
        </View>
      }
      renderItem={({ item: g }) => (
        <View style={[s2.guideCard, selectedGuide?.id === g.id && s2.guideCardActive]}>
          <View style={s2.guideAvatar}>
            {g.avatar_url
              ? <Image source={{ uri: g.avatar_url }} style={{ width: 54, height: 54, borderRadius: 27 }} contentFit="cover" />
              : <Text style={s2.guideInitials}>{g.full_name.split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase()}</Text>
            }
          </View>
          <View style={{ flex: 1 }}>
            <Text style={s2.guideName}>{g.full_name}</Text>
            {g.avg_rating ? (
              <View style={s2.guideRating}>
                <Ionicons name="star" size={11} color="#fbbf24" />
                <Text style={s2.guideRatingTxt}>{Number(g.avg_rating).toFixed(1)} · {g.total_tours} tours</Text>
              </View>
            ) : null}
            <Text style={s2.guideRate}>{formatPeso(g.guide_rate)}/hr · min {MIN_HOURS}hrs</Text>
          </View>
          <View style={s2.guideBtns}>
            <TouchableOpacity style={s2.detailBtn} onPress={() => setPreviewGuide(g)}>
              <Ionicons name="eye-outline" size={14} color={T.ink3} />
            </TouchableOpacity>
            <TouchableOpacity
              style={[s2.selectBtn, selectedGuide?.id === g.id && s2.selectBtnActive]}
              onPress={() => setSelectedGuide(g)}
            >
              <Text style={[s2.selectBtnTxt, selectedGuide?.id === g.id && { color: T.white }]}>
                {selectedGuide?.id === g.id ? '✓' : 'Pick'}
              </Text>
            </TouchableOpacity>
          </View>
        </View>
      )}
      ListFooterComponent={
        selectedGuide ? (
          <TouchableOpacity style={s2.nextBtn} onPress={() => setStep('summary')}>
            <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
              <Text style={s2.nextBtnTxt}>Review Summary</Text>
              <Ionicons name="arrow-forward" size={18} color={T.white} />
            </LinearGradient>
          </TouchableOpacity>
        ) : null
      }
    />
  );

  // ── Step 5: Summary ───────────────────────────────────────
  const renderSummary = () => (
    <ScrollView contentContainerStyle={[s2.list, { gap: 12 }]} showsVerticalScrollIndicator={false}>
      <Text style={s2.summaryHeading}>📋 Booking Summary</Text>

      <View style={s2.summarySection}>
        <Text style={s2.summarySectionTitle}>Spots ({selectedSpots.length})</Text>
        {selectedSpots.map(sp => (
          <View key={sp.id} style={s2.summaryRow}>
            <Ionicons name="location-outline" size={13} color={T.ink3} />
            <Text style={s2.summaryVal}>{sp.name}</Text>
          </View>
        ))}
      </View>

      <View style={s2.summarySection}>
        <Text style={s2.summarySectionTitle}>Schedule</Text>
        <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Date</Text><Text style={s2.summaryVal}>{displayDate(selectedDate)}</Text></View>
        <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Start Time</Text><Text style={s2.summaryVal}>{startTime}</Text></View>
        <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Duration</Text><Text style={s2.summaryVal}>{hours} hours</Text></View>
        <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Group Size</Text><Text style={s2.summaryVal}>{groupSize} pax</Text></View>
      </View>

      <View style={s2.summarySection}>
        <Text style={s2.summarySectionTitle}>Tour Guide</Text>
        <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Name</Text><Text style={s2.summaryVal}>{selectedGuide?.full_name}</Text></View>
        <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Rate</Text><Text style={s2.summaryVal}>{formatPeso(selectedGuide?.guide_rate ?? 0)}/hr</Text></View>
        <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Base ({MIN_HOURS}hrs)</Text><Text style={s2.summaryVal}>{formatPeso((selectedGuide?.guide_rate ?? 0) * MIN_HOURS)}</Text></View>
        {hours > MIN_HOURS && (
          <View style={s2.summaryRow}>
            <Text style={s2.summaryLabel}>Excess ({hours - MIN_HOURS}hrs)</Text>
            <Text style={s2.summaryVal}>{formatPeso((selectedGuide?.guide_rate_excess ?? selectedGuide?.guide_rate ?? 0) * (hours - MIN_HOURS))}</Text>
          </View>
        )}
        <View style={s2.summaryRow}><Text style={[s2.summaryLabel, { fontWeight: '700' }]}>Guide Total</Text><Text style={[s2.summaryVal, { color: T.coral }]}>{formatPeso(guideTotal())}</Text></View>
      </View>

      {selectedServices.length > 0 && (
        <View style={s2.summarySection}>
          <Text style={s2.summarySectionTitle}>Services ({selectedServices.length})</Text>
          {selectedServices.map(svc => (
            <View key={svc.id} style={s2.summaryRow}>
              <Text style={s2.summaryLabel}>{svc.name}</Text>
              <Text style={s2.summaryVal}>{formatPeso(svc.price_min ?? 0)}</Text>
            </View>
          ))}
          <View style={s2.summaryRow}><Text style={[s2.summaryLabel, { fontWeight: '700' }]}>Services Total</Text><Text style={[s2.summaryVal, { color: T.coral }]}>{formatPeso(servicesTotal())}</Text></View>
        </View>
      )}

      {/* Payment type */}
      <View style={s2.summarySection}>
        <Text style={s2.summarySectionTitle}>Payment Method</Text>
        <Text style={s2.paymentNote}>
          {hasServices
            ? '10% downpayment online required (services + tour). Remaining paid on-hand.'
            : 'Choose how you will pay.'}
        </Text>
        {!hasServices && (
          <View style={s2.paymentRow}>
            {(['online', 'cash'] as const).map(type => (
              <TouchableOpacity
                key={type}
                style={[s2.paymentOpt, paymentType === type && s2.paymentOptActive]}
                onPress={() => setPaymentType(type)}
              >
                <Ionicons name={type === 'online' ? 'card-outline' : 'cash-outline'} size={18} color={paymentType === type ? T.white : T.ink3} />
                <Text style={[s2.paymentOptTxt, paymentType === type && { color: T.white }]}>
                  {type === 'online' ? 'Online (10% down)' : 'Cash on-hand'}
                </Text>
              </TouchableOpacity>
            ))}
          </View>
        )}
      </View>

      {/* Total */}
      <View style={s2.totalBox}>
        <Text style={s2.totalLabel}>Total Amount</Text>
        <Text style={s2.totalVal}>{formatPeso(computeTotal())}</Text>
        {(hasServices || paymentType === 'online') && (
          <Text style={s2.totalDown}>Downpayment (10%): {formatPeso(downpayment())}</Text>
        )}
      </View>

      <TouchableOpacity
        style={[s2.nextBtn, submitting && { opacity: 0.7 }]}
        onPress={handleSubmit}
        disabled={submitting}
      >
        {submitting
          ? <View style={s2.nextBtnGrad}><ActivityIndicator color={T.white} /></View>
          : <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
              <Text style={s2.nextBtnTxt}>Submit Booking</Text>
              <Ionicons name="arrow-forward" size={18} color={T.white} />
            </LinearGradient>
        }
      </TouchableOpacity>
    </ScrollView>
  );

  return (
    <View style={s2.root}>
      <LinearGradient colors={['#1a3a2a', '#2d5a40']} style={[s2.header, { paddingTop: insets.top + 12 }]}>
        <TouchableOpacity onPress={() => step === 'spots' ? router.back() : setStep((['spots','datetime','services','guide','summary'] as Step[])[stepIndex - 1])} style={s2.backBtn}>
          <Ionicons name="arrow-back" size={22} color={T.white} />
        </TouchableOpacity>
        <Text style={s2.headerTitle}>Custom Booking</Text>
        <View style={{ width: 36 }} />
      </LinearGradient>

      <StepBar current={stepIndex} />

      {loading
        ? <View style={s2.center}><ActivityIndicator size="large" color={T.coral} /></View>
        : step === 'spots'    ? renderSpots()
        : step === 'datetime' ? renderDateTime()
        : step === 'services' ? renderServices()
        : step === 'guide'    ? renderGuide()
        : renderSummary()
      }

      {/* Spot detail modal */}
      <Modal visible={!!previewSpot} transparent animationType="slide" onRequestClose={() => setPreviewSpot(null)}>
        <View style={md.overlay}>
          <View style={md.sheet}>
            <View style={md.handle} />
            <ScrollView>
              {previewSpot?.image_url && <Image source={{ uri: previewSpot.image_url }} style={md.heroImg} contentFit="cover" />}
              <View style={md.body}>
                <Text style={md.title}>{previewSpot?.name}</Text>
                {previewSpot?.description && <Text style={md.desc}>{previewSpot.description}</Text>}
                {previewSpot?.entrance_fee ? <Text style={md.price}>Entrance: {formatPeso(previewSpot.entrance_fee)}</Text> : null}
                <TouchableOpacity style={s2.nextBtn} onPress={() => { toggleSpot(previewSpot!); setPreviewSpot(null); }}>
                  <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                    <Text style={s2.nextBtnTxt}>{selectedSpots.find(s => s.id === previewSpot?.id) ? 'Deselect Spot' : 'Select Spot'}</Text>
                  </LinearGradient>
                </TouchableOpacity>
              </View>
            </ScrollView>
          </View>
        </View>
      </Modal>

      {/* Service detail modal */}
      <Modal visible={!!previewService} transparent animationType="slide" onRequestClose={() => setPreviewService(null)}>
        <View style={md.overlay}>
          <View style={md.sheet}>
            <View style={md.handle} />
            <View style={md.body}>
              <Text style={md.title}>{previewService?.name}</Text>
              {previewService?.description && <Text style={md.desc}>{previewService.description}</Text>}
              {previewService?.provider_name && <Text style={md.sub}>By {previewService.provider_name}</Text>}
              <Text style={md.price}>
                {previewService?.price_min === previewService?.price_max
                  ? formatPeso(previewService?.price_min ?? 0)
                  : `${formatPeso(previewService?.price_min ?? 0)} – ${formatPeso(previewService?.price_max ?? 0)}`
                }
                {previewService?.unit ? ` / ${previewService.unit}` : ''}
              </Text>
              {previewService?.contact_phone && <Text style={md.sub}>📞 {previewService.contact_phone}</Text>}
              <TouchableOpacity style={s2.nextBtn} onPress={() => { toggleService(previewService!); setPreviewService(null); }}>
                <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                  <Text style={s2.nextBtnTxt}>{selectedServices.find(s => s.id === previewService?.id) ? 'Remove Service' : 'Add Service'}</Text>
                </LinearGradient>
              </TouchableOpacity>
            </View>
          </View>
        </View>
      </Modal>

      {/* Guide detail modal */}
      <Modal visible={!!previewGuide} transparent animationType="slide" onRequestClose={() => setPreviewGuide(null)}>
        <View style={md.overlay}>
          <View style={md.sheet}>
            <View style={md.handle} />
            <View style={md.body}>
              <View style={md.guideHeader}>
                <View style={md.guideAvatar}>
                  {previewGuide?.avatar_url
                    ? <Image source={{ uri: previewGuide.avatar_url }} style={{ width: 80, height: 80, borderRadius: 40 }} contentFit="cover" />
                    : <Text style={md.guideInitials}>{previewGuide?.full_name.split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase()}</Text>
                  }
                </View>
                <Text style={md.title}>{previewGuide?.full_name}</Text>
                {previewGuide?.avg_rating ? (
                  <View style={md.ratingRow}>
                    {[1,2,3,4,5].map(i => (
                      <Ionicons key={i} name="star" size={16} color={i <= Math.round(previewGuide.avg_rating!) ? '#fbbf24' : T.border} />
                    ))}
                    <Text style={md.ratingTxt}>{Number(previewGuide.avg_rating).toFixed(1)} · {previewGuide.total_tours} tours</Text>
                  </View>
                ) : null}
              </View>
              {previewGuide?.bio && <Text style={md.desc}>{previewGuide.bio}</Text>}
              <View style={md.rateBox}>
                <Text style={md.rateLabel}>Rate</Text>
                <Text style={md.rateVal}>{formatPeso(previewGuide?.guide_rate ?? 0)} / hour</Text>
                {previewGuide?.guide_rate_excess && (
                  <Text style={md.rateExcess}>Excess rate: {formatPeso(previewGuide.guide_rate_excess)} / hour</Text>
                )}
                <Text style={md.rateNote}>Minimum {MIN_HOURS} hours</Text>
              </View>
              {previewGuide?.phone && <Text style={md.sub}>📞 {previewGuide.phone}</Text>}
              <TouchableOpacity style={s2.nextBtn} onPress={() => { setSelectedGuide(previewGuide!); setPreviewGuide(null); }}>
                <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                  <Text style={s2.nextBtnTxt}>Select This Guide</Text>
                </LinearGradient>
              </TouchableOpacity>
            </View>
          </View>
        </View>
      </Modal>
    </View>
  );
}

const s2 = StyleSheet.create({
  root:   { flex: 1, backgroundColor: T.bg },
  center: { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingBottom: 16 },
  headerTitle: { color: T.white, fontWeight: '800', fontSize: 17 },
  backBtn: { width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },
  list:   { padding: 16, paddingBottom: 40, gap: 10 },
  empty:  { alignItems: 'center', paddingTop: 40, gap: 8 },
  emptyTitle: { fontSize: 16, fontWeight: '700', color: T.ink },
  emptySub:   { fontSize: 12, color: T.ink3 },

  infoBox:   { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: T.teal + '12', borderRadius: 12, padding: 12 },
  infoTxt:   { flex: 1, fontSize: 12, color: T.teal, fontWeight: '600' },
  infoCount: { fontSize: 13, fontWeight: '800', color: T.coral },

  // Spot card
  spotCard:        { flexDirection: 'row', alignItems: 'center', backgroundColor: T.white, borderRadius: 14, overflow: 'hidden', borderWidth: 1.5, borderColor: T.border },
  spotCardActive:  { borderColor: T.teal },
  spotImg:         { width: 72, height: 72 },
  spotImgPlaceholder: { backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  spotBody:        { flex: 1, padding: 10, gap: 3 },
  spotName:        { fontSize: 14, fontWeight: '700', color: T.ink },
  spotMeta:        { flexDirection: 'row', alignItems: 'center', gap: 3 },
  spotMetaTxt:     { fontSize: 11, color: T.ink3 },
  spotFee:         { fontSize: 11, color: T.coral, fontWeight: '600' },
  spotRight:       { padding: 10, gap: 8, alignItems: 'center' },

  // Date
  fieldLabel: { fontSize: 14, fontWeight: '700', color: T.ink },
  fieldSub:   { fontSize: 12, color: T.ink3, marginTop: -6 },
  dateGrid:   { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  dateChip:   { alignItems: 'center', paddingHorizontal: 10, paddingVertical: 10, borderRadius: 12, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.border, minWidth: 56 },
  dateChipActive: { backgroundColor: T.coral, borderColor: T.coral },
  dateChipDay:    { fontSize: 10, fontWeight: '600', color: T.ink3 },
  dateChipNum:    { fontSize: 18, fontWeight: '800', color: T.ink },
  dateChipMon:    { fontSize: 10, color: T.ink3 },
  dateChipTxtActive: { color: T.white },

  // Time chips
  timeRow:     { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  timeChip:    { paddingHorizontal: 14, paddingVertical: 8, borderRadius: 10, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.border },
  timeChipActive: { backgroundColor: T.teal, borderColor: T.teal },
  timeChipTxt: { fontSize: 13, fontWeight: '600', color: T.ink },

  // Counter
  counterRow:  { flexDirection: 'row', alignItems: 'center', gap: 14 },
  counterBtn:  { width: 40, height: 40, borderRadius: 20, backgroundColor: T.coral + '15', justifyContent: 'center', alignItems: 'center' },
  counterVal:  { fontSize: 24, fontWeight: '800', color: T.ink, minWidth: 36, textAlign: 'center' },
  counterUnit: { fontSize: 13, color: T.ink3 },
  textInput:   { backgroundColor: T.white, borderRadius: 12, padding: 13, borderWidth: 1, borderColor: T.border, fontSize: 14, color: T.ink },

  // Service card
  svcCard:       { flexDirection: 'row', alignItems: 'center', backgroundColor: T.white, borderRadius: 14, padding: 14, borderWidth: 1.5, borderColor: T.border, gap: 10 },
  svcCardActive: { borderColor: T.teal, backgroundColor: T.teal + '08' },
  svcName:       { fontSize: 14, fontWeight: '700', color: T.ink },
  svcProvider:   { fontSize: 11, color: T.ink3, marginTop: 2 },
  svcPrice:      { fontSize: 12, color: T.coral, fontWeight: '700', marginTop: 3 },
  svcRight:      { gap: 8, alignItems: 'center' },

  // Check
  check:       { width: 26, height: 26, borderRadius: 13, borderWidth: 2, borderColor: T.border, justifyContent: 'center', alignItems: 'center' },
  checkActive: { backgroundColor: T.teal, borderColor: T.teal },
  detailBtn:   { width: 30, height: 30, borderRadius: 15, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },

  // Guide
  guideCard:      { flexDirection: 'row', alignItems: 'center', backgroundColor: T.white, borderRadius: 16, padding: 14, gap: 12, borderWidth: 1.5, borderColor: T.border },
  guideCardActive:{ borderColor: T.teal, backgroundColor: T.teal + '08' },
  guideAvatar:    { width: 54, height: 54, borderRadius: 27, backgroundColor: T.teal, justifyContent: 'center', alignItems: 'center' },
  guideInitials:  { color: T.white, fontWeight: '800', fontSize: 18 },
  guideName:      { fontWeight: '700', fontSize: 14, color: T.ink },
  guideRating:    { flexDirection: 'row', alignItems: 'center', gap: 3, marginTop: 2 },
  guideRatingTxt: { fontSize: 11, color: T.ink3, fontWeight: '600' },
  guideRate:      { fontSize: 11, color: T.coral, fontWeight: '700', marginTop: 3 },
  guideBtns:      { gap: 6, alignItems: 'center' },
  selectBtn:      { width: 48, height: 28, borderRadius: 14, backgroundColor: T.sand, borderWidth: 1.5, borderColor: T.border, justifyContent: 'center', alignItems: 'center' },
  selectBtnActive:{ backgroundColor: T.teal, borderColor: T.teal },
  selectBtnTxt:   { fontSize: 11, fontWeight: '700', color: T.ink3 },

  // Selected box
  selectedBox:      { backgroundColor: T.teal + '12', borderRadius: 12, padding: 12, borderLeftWidth: 3, borderLeftColor: T.teal },
  selectedBoxTitle: { fontSize: 12, fontWeight: '700', color: T.teal, marginBottom: 4 },
  selectedBoxItem:  { fontSize: 13, color: T.ink, lineHeight: 20 },

  // Summary
  summaryHeading: { fontSize: 20, fontWeight: '800', color: T.ink, textAlign: 'center' },
  summarySection: { backgroundColor: T.white, borderRadius: 14, padding: 14, gap: 6 },
  summarySectionTitle: { fontSize: 11, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', marginBottom: 4, paddingBottom: 6, borderBottomWidth: 1, borderBottomColor: T.border },
  summaryRow:     { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  summaryLabel:   { fontSize: 12, color: T.ink3, fontWeight: '600', flex: 1 },
  summaryVal:     { fontSize: 13, color: T.ink, fontWeight: '600', flex: 2, textAlign: 'right' },

  // Payment
  paymentNote:    { fontSize: 12, color: T.ink3, lineHeight: 18, marginBottom: 8 },
  paymentRow:     { flexDirection: 'row', gap: 8 },
  paymentOpt:     { flex: 1, flexDirection: 'row', alignItems: 'center', gap: 6, padding: 12, borderRadius: 12, borderWidth: 1.5, borderColor: T.border, backgroundColor: T.sand },
  paymentOptActive:{ backgroundColor: T.teal, borderColor: T.teal },
  paymentOptTxt:  { fontSize: 11, fontWeight: '700', color: T.ink3, flex: 1 },

  // Total
  totalBox:   { backgroundColor: T.teal, borderRadius: 16, padding: 20, alignItems: 'center', gap: 4 },
  totalLabel: { fontSize: 13, color: 'rgba(255,255,255,0.7)', fontWeight: '600' },
  totalVal:   { fontSize: 28, fontWeight: '800', color: T.white },
  totalDown:  { fontSize: 12, color: 'rgba(255,255,255,0.75)', marginTop: 2 },

  // Next button
  nextBtn:        { borderRadius: 14, overflow: 'hidden', marginTop: 4 },
  nextBtnGrad:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 15 },
  nextBtnTxt:     { color: T.white, fontWeight: '800', fontSize: 15 },
});

const md = StyleSheet.create({
  overlay:     { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  sheet:       { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, maxHeight: '85%' },
  handle:      { width: 40, height: 4, borderRadius: 2, backgroundColor: T.border, alignSelf: 'center', marginTop: 12 },
  heroImg:     { width: '100%', height: 200 },
  body:        { padding: 20, gap: 12 },
  title:       { fontSize: 20, fontWeight: '800', color: T.ink, textAlign: 'center' },
  desc:        { fontSize: 13, color: T.ink3, lineHeight: 20, textAlign: 'center' },
  sub:         { fontSize: 12, color: T.ink3, textAlign: 'center' },
  price:       { fontSize: 17, fontWeight: '800', color: T.coral, textAlign: 'center' },
  guideHeader: { alignItems: 'center', gap: 8 },
  guideAvatar: { width: 80, height: 80, borderRadius: 40, backgroundColor: T.teal, justifyContent: 'center', alignItems: 'center' },
  guideInitials:{ color: T.white, fontWeight: '800', fontSize: 28 },
  ratingRow:   { flexDirection: 'row', alignItems: 'center', gap: 4 },
  ratingTxt:   { fontSize: 12, color: T.ink3, fontWeight: '600' },
  rateBox:     { backgroundColor: T.sand, borderRadius: 12, padding: 14, alignItems: 'center', gap: 4 },
  rateLabel:   { fontSize: 11, color: T.ink3, fontWeight: '600', textTransform: 'uppercase' },
  rateVal:     { fontSize: 20, fontWeight: '800', color: T.coral },
  rateExcess:  { fontSize: 12, color: T.ink3 },
  rateNote:    { fontSize: 11, color: T.ink3 },
});