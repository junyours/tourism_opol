import React, { useState, useEffect, useCallback } from 'react';
import {
  View, Text, FlatList, TouchableOpacity, StyleSheet,
  ScrollView, ActivityIndicator, Modal, Alert, TextInput,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router } from 'expo-router';
import { bookingApi, servicesApi } from '../../../services/api';
import { T, getAvailableDates, fmtDate, displayDate, formatPeso } from './bookingShared';

type Step = 'services' | 'datetime' | 'summary';

interface Service {
  id: string; name: string; description?: string;
  price_min?: number; price_max?: number; unit?: string;
  provider_name?: string; contact_phone?: string;
  image_url?: string; barangay?: string; category?: string;
}

function StepBar({ current }: { current: number }) {
  const steps = ['Service', 'Date & Time', 'Summary'];
  return (
    <View style={sb.wrap}>
      {steps.map((s, i) => (
        <React.Fragment key={s}>
          <View style={sb.step}>
            <View style={[sb.dot, i <= current && { backgroundColor: T.coral }]}>
              {i < current
                ? <Ionicons name="checkmark" size={12} color={T.white} />
                : <Text style={[sb.dotTxt, i === current && { color: T.white }]}>{i + 1}</Text>
              }
            </View>
            <Text style={[sb.lbl, i === current && { color: T.coral, fontWeight: '700' }]}>{s}</Text>
          </View>
          {i < steps.length - 1 && <View style={[sb.line, i < current && { backgroundColor: T.coral }]} />}
        </React.Fragment>
      ))}
    </View>
  );
}

const sb = StyleSheet.create({
  wrap:   { flexDirection: 'row', alignItems: 'center', paddingHorizontal: 20, paddingVertical: 14, backgroundColor: T.white, borderBottomWidth: 1, borderBottomColor: T.border },
  step:   { alignItems: 'center', gap: 4 },
  dot:    { width: 26, height: 26, borderRadius: 13, backgroundColor: T.border, justifyContent: 'center', alignItems: 'center' },
  dotTxt: { fontSize: 11, fontWeight: '700', color: T.ink3 },
  lbl:    { fontSize: 10, color: T.ink3, fontWeight: '600' },
  line:   { flex: 1, height: 2, backgroundColor: T.border, marginBottom: 14 },
});

export default function ServiceBookingScreen() {
  const insets = useSafeAreaInsets();
  const [step, setStep] = useState<Step>('services');

  const [services,  setServices]  = useState<Service[]>([]);
  const [loading,   setLoading]   = useState(true);
  const [submitting, setSubmitting] = useState(false);

  const [selectedService, setSelectedService] = useState<Service | null>(null);
  const [selectedDate,    setSelectedDate]    = useState('');
  const [startTime,       setStartTime]       = useState('08:00');
  const [groupSize,       setGroupSize]       = useState(1);
  const [notes,           setNotes]           = useState('');
  const [paymentType,     setPaymentType]     = useState<'online' | 'cash'>('cash');
  const [previewService,  setPreviewService]  = useState<Service | null>(null);

  const stepIndex = { services: 0, datetime: 1, summary: 2 }[step];
  const dates = getAvailableDates(30);

  const load = useCallback(async () => {
    try {
      const res = await servicesApi.list({ per_page: 50 });
      setServices(res.data?.data ?? []);
    } catch (e) { console.warn('ServiceBooking load error', e); }
    finally { setLoading(false); }
  }, []);

  useEffect(() => { load(); }, [load]);

  const computeTotal = () => selectedService?.price_min ?? 0;
  const downpayment  = () => Math.round(computeTotal() * 0.1);

  const handleSubmit = async () => {
    if (!selectedService || !selectedDate) return;
    setSubmitting(true);
    try {
      await bookingApi.createServiceOnly({
        service_id:   selectedService.id,
        booking_date: selectedDate,
        start_time:   startTime,
        group_size:   groupSize,
        notes:        notes || null,
        payment_type: paymentType,
        total_price:  computeTotal(),
      });
      router.replace('/(tourist)/bookings/BookingSuccessScreen' as any);
    } catch (e: any) {
      Alert.alert('Booking Failed', e?.response?.data?.message ?? 'Something went wrong.');
    } finally { setSubmitting(false); }
  };

  // ── Step 1: Services ──────────────────────────────────────
  const renderServices = () => (
    <FlatList
      data={services}
      keyExtractor={s => s.id}
      contentContainerStyle={s2.list}
      showsVerticalScrollIndicator={false}
      ListEmptyComponent={
        <View style={s2.empty}>
          <Text style={{ fontSize: 48 }}>🛠️</Text>
          <Text style={s2.emptyTitle}>No services available</Text>
        </View>
      }
      renderItem={({ item }) => (
        <TouchableOpacity
          style={[s2.svcCard, selectedService?.id === item.id && s2.svcCardActive]}
          onPress={() => setSelectedService(item)}
          activeOpacity={0.85}
        >
          {item.image_url
            ? <Image source={{ uri: item.image_url }} style={s2.svcImg} contentFit="cover" />
            : <View style={[s2.svcImg, s2.svcImgPlaceholder]}><Text style={{ fontSize: 28 }}>🛠️</Text></View>
          }
          <View style={s2.svcBody}>
            <Text style={[s2.svcName, selectedService?.id === item.id && { color: T.teal }]} numberOfLines={1}>{item.name}</Text>
            {item.provider_name && <Text style={s2.svcProvider}>By {item.provider_name}</Text>}
            {item.category && (
              <View style={s2.svcMeta}>
                <Ionicons name="grid-outline" size={11} color={T.ink3} />
                <Text style={s2.svcMetaTxt}>{item.category}</Text>
              </View>
            )}
            <Text style={s2.svcPrice}>
              {item.price_min === item.price_max
                ? formatPeso(item.price_min ?? 0)
                : `${formatPeso(item.price_min ?? 0)} – ${formatPeso(item.price_max ?? 0)}`
              }
              {item.unit ? ` / ${item.unit}` : ''}
            </Text>
          </View>
          <View style={s2.svcRight}>
            <TouchableOpacity style={s2.detailBtn} onPress={() => setPreviewService(item)}>
              <Ionicons name="eye-outline" size={14} color={T.ink3} />
            </TouchableOpacity>
            <View style={[s2.check, selectedService?.id === item.id && s2.checkActive]}>
              {selectedService?.id === item.id && <Ionicons name="checkmark" size={14} color={T.white} />}
            </View>
          </View>
        </TouchableOpacity>
      )}
      ListFooterComponent={
        selectedService ? (
          <TouchableOpacity style={s2.nextBtn} onPress={() => setStep('datetime')}>
            <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
              <Text style={s2.nextBtnTxt}>Continue with {selectedService.name}</Text>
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
      <View style={s2.selectedBox}>
        <Text style={s2.selectedBoxTitle}>🛠️ Selected Service</Text>
        <Text style={s2.selectedBoxVal}>{selectedService?.name}</Text>
        <Text style={s2.selectedBoxPrice}>{formatPeso(selectedService?.price_min ?? 0)}</Text>
      </View>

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

      <Text style={s2.fieldLabel}>Notes (Optional)</Text>
      <TextInput
        style={[s2.textInput, { minHeight: 72, textAlignVertical: 'top' }]}
        value={notes}
        onChangeText={setNotes}
        placeholder="Any special requests…"
        placeholderTextColor={T.ink3}
        multiline
      />

      <TouchableOpacity
        style={[s2.nextBtn, !selectedDate && { opacity: 0.5 }]}
        disabled={!selectedDate}
        onPress={() => setStep('summary')}
      >
        <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
          <Text style={s2.nextBtnTxt}>Review Summary</Text>
          <Ionicons name="arrow-forward" size={18} color={T.white} />
        </LinearGradient>
      </TouchableOpacity>
    </ScrollView>
  );

  // ── Step 3: Summary ───────────────────────────────────────
  const renderSummary = () => (
    <ScrollView contentContainerStyle={[s2.list, { gap: 12 }]} showsVerticalScrollIndicator={false}>
      <Text style={s2.summaryHeading}>📋 Booking Summary</Text>

      <View style={s2.summarySection}>
        <Text style={s2.summarySectionTitle}>Service</Text>
        <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Name</Text><Text style={s2.summaryVal}>{selectedService?.name}</Text></View>
        {selectedService?.provider_name && (
          <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Provider</Text><Text style={s2.summaryVal}>{selectedService.provider_name}</Text></View>
        )}
        <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Price</Text><Text style={[s2.summaryVal, { color: T.coral }]}>{formatPeso(selectedService?.price_min ?? 0)}</Text></View>
      </View>

      <View style={s2.summarySection}>
        <Text style={s2.summarySectionTitle}>Schedule</Text>
        <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Date</Text><Text style={s2.summaryVal}>{displayDate(selectedDate)}</Text></View>
        <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Start Time</Text><Text style={s2.summaryVal}>{startTime}</Text></View>
        <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Group Size</Text><Text style={s2.summaryVal}>{groupSize} pax</Text></View>
      </View>

      <View style={s2.summarySection}>
        <Text style={s2.summarySectionTitle}>Payment Method</Text>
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
      </View>

      <View style={s2.totalBox}>
        <Text style={s2.totalLabel}>Total Amount</Text>
        <Text style={s2.totalVal}>{formatPeso(computeTotal())}</Text>
        {paymentType === 'online' && (
          <Text style={s2.totalDown}>Downpayment (10%): {formatPeso(downpayment())}</Text>
        )}
      </View>

      <View style={s2.waitingNote}>
        <Ionicons name="information-circle-outline" size={16} color={T.teal} />
        <Text style={s2.waitingNoteTxt}>After submitting, your booking will be sent to the provider for approval.</Text>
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
        <TouchableOpacity
          onPress={() => step === 'services' ? router.back() : setStep(step === 'summary' ? 'datetime' : 'services')}
          style={s2.backBtn}
        >
          <Ionicons name="arrow-back" size={22} color={T.white} />
        </TouchableOpacity>
        <Text style={s2.headerTitle}>Service Booking</Text>
        <View style={{ width: 36 }} />
      </LinearGradient>

      <StepBar current={stepIndex} />

      {loading
        ? <View style={s2.center}><ActivityIndicator size="large" color={T.coral} /></View>
        : step === 'services' ? renderServices()
        : step === 'datetime' ? renderDateTime()
        : renderSummary()
      }

      {/* Service Detail Modal */}
      <Modal visible={!!previewService} transparent animationType="slide" onRequestClose={() => setPreviewService(null)}>
        <View style={md.overlay}>
          <View style={md.sheet}>
            <View style={md.handle} />
            <ScrollView>
              {previewService?.image_url && (
                <Image source={{ uri: previewService.image_url }} style={md.heroImg} contentFit="cover" />
              )}
              <View style={md.body}>
                <Text style={md.title}>{previewService?.name}</Text>
                {previewService?.provider_name && <Text style={md.sub}>By {previewService.provider_name}</Text>}
                {previewService?.description && <Text style={md.desc}>{previewService.description}</Text>}
                <Text style={md.price}>
                  {previewService?.price_min === previewService?.price_max
                    ? formatPeso(previewService?.price_min ?? 0)
                    : `${formatPeso(previewService?.price_min ?? 0)} – ${formatPeso(previewService?.price_max ?? 0)}`
                  }
                  {previewService?.unit ? ` / ${previewService.unit}` : ''}
                </Text>
                {previewService?.contact_phone && (
                  <View style={md.contactRow}>
                    <Ionicons name="call-outline" size={14} color={T.teal} />
                    <Text style={md.contactTxt}>{previewService.contact_phone}</Text>
                  </View>
                )}
                <TouchableOpacity
                  style={s2.nextBtn}
                  onPress={() => { setSelectedService(previewService!); setPreviewService(null); }}
                >
                  <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                    <Text style={s2.nextBtnTxt}>
                      {selectedService?.id === previewService?.id ? '✓ Selected' : 'Select This Service'}
                    </Text>
                  </LinearGradient>
                </TouchableOpacity>
              </View>
            </ScrollView>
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
  empty:  { alignItems: 'center', paddingTop: 60, gap: 8 },
  emptyTitle: { fontSize: 17, fontWeight: '700', color: T.ink },

  // Service card
  svcCard:           { flexDirection: 'row', alignItems: 'center', backgroundColor: T.white, borderRadius: 14, overflow: 'hidden', borderWidth: 1.5, borderColor: T.border },
  svcCardActive:     { borderColor: T.teal },
  svcImg:            { width: 80, height: 80 },
  svcImgPlaceholder: { backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  svcBody:           { flex: 1, padding: 10, gap: 3 },
  svcName:           { fontSize: 14, fontWeight: '700', color: T.ink },
  svcProvider:       { fontSize: 11, color: T.ink3 },
  svcMeta:           { flexDirection: 'row', alignItems: 'center', gap: 3 },
  svcMetaTxt:        { fontSize: 11, color: T.ink3 },
  svcPrice:          { fontSize: 12, color: T.coral, fontWeight: '700' },
  svcRight:          { padding: 10, gap: 8, alignItems: 'center' },

  check:       { width: 26, height: 26, borderRadius: 13, borderWidth: 2, borderColor: T.border, justifyContent: 'center', alignItems: 'center' },
  checkActive: { backgroundColor: T.teal, borderColor: T.teal },
  detailBtn:   { width: 30, height: 30, borderRadius: 15, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },

  selectedBox:      { backgroundColor: T.teal + '12', borderRadius: 12, padding: 14, borderLeftWidth: 3, borderLeftColor: T.teal },
  selectedBoxTitle: { fontSize: 11, fontWeight: '700', color: T.teal, textTransform: 'uppercase' },
  selectedBoxVal:   { fontSize: 16, fontWeight: '800', color: T.ink, marginTop: 2 },
  selectedBoxPrice: { fontSize: 13, color: T.coral, fontWeight: '700', marginTop: 2 },

  fieldLabel: { fontSize: 14, fontWeight: '700', color: T.ink },
  fieldSub:   { fontSize: 12, color: T.ink3, marginTop: -8 },
  dateGrid:   { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  dateChip:   { alignItems: 'center', paddingHorizontal: 10, paddingVertical: 10, borderRadius: 12, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.border, minWidth: 58 },
  dateChipActive:    { backgroundColor: T.coral, borderColor: T.coral },
  dateChipDay:       { fontSize: 10, fontWeight: '600', color: T.ink3 },
  dateChipNum:       { fontSize: 18, fontWeight: '800', color: T.ink },
  dateChipMon:       { fontSize: 10, color: T.ink3 },
  dateChipTxtActive: { color: T.white },

  timeRow:     { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  timeChip:    { paddingHorizontal: 14, paddingVertical: 8, borderRadius: 10, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.border },
  timeChipActive: { backgroundColor: T.teal, borderColor: T.teal },
  timeChipTxt: { fontSize: 13, fontWeight: '600', color: T.ink },

  counterRow:  { flexDirection: 'row', alignItems: 'center', gap: 14 },
  counterBtn:  { width: 40, height: 40, borderRadius: 20, backgroundColor: T.coral + '15', justifyContent: 'center', alignItems: 'center' },
  counterVal:  { fontSize: 24, fontWeight: '800', color: T.ink, minWidth: 36, textAlign: 'center' },
  counterUnit: { fontSize: 13, color: T.ink3 },
  textInput:   { backgroundColor: T.white, borderRadius: 12, padding: 13, borderWidth: 1, borderColor: T.border, fontSize: 14, color: T.ink },

  summaryHeading:      { fontSize: 20, fontWeight: '800', color: T.ink, textAlign: 'center' },
  summarySection:      { backgroundColor: T.white, borderRadius: 14, padding: 14, gap: 6 },
  summarySectionTitle: { fontSize: 11, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', marginBottom: 4, paddingBottom: 6, borderBottomWidth: 1, borderBottomColor: T.border },
  summaryRow:    { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  summaryLabel:  { fontSize: 12, color: T.ink3, fontWeight: '600', flex: 1 },
  summaryVal:    { fontSize: 13, color: T.ink, fontWeight: '600', flex: 2, textAlign: 'right' },

  paymentRow:        { flexDirection: 'row', gap: 8 },
  paymentOpt:        { flex: 1, flexDirection: 'row', alignItems: 'center', gap: 6, padding: 12, borderRadius: 12, borderWidth: 1.5, borderColor: T.border, backgroundColor: T.sand },
  paymentOptActive:  { backgroundColor: T.teal, borderColor: T.teal },
  paymentOptTxt:     { fontSize: 11, fontWeight: '700', color: T.ink3, flex: 1 },

  totalBox:   { backgroundColor: T.teal, borderRadius: 16, padding: 20, alignItems: 'center', gap: 4 },
  totalLabel: { fontSize: 13, color: 'rgba(255,255,255,0.7)', fontWeight: '600' },
  totalVal:   { fontSize: 28, fontWeight: '800', color: T.white },
  totalDown:  { fontSize: 12, color: 'rgba(255,255,255,0.75)', marginTop: 2 },

  waitingNote:    { flexDirection: 'row', alignItems: 'flex-start', gap: 8, backgroundColor: T.teal + '12', borderRadius: 12, padding: 12 },
  waitingNoteTxt: { flex: 1, fontSize: 12, color: T.teal, fontWeight: '600', lineHeight: 18 },

  nextBtn:     { borderRadius: 14, overflow: 'hidden', marginTop: 4 },
  nextBtnGrad: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 15 },
  nextBtnTxt:  { color: T.white, fontWeight: '800', fontSize: 15 },
});

const md = StyleSheet.create({
  overlay:    { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  sheet:      { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, maxHeight: '85%' },
  handle:     { width: 40, height: 4, borderRadius: 2, backgroundColor: T.border, alignSelf: 'center', marginTop: 12 },
  heroImg:    { width: '100%', height: 200 },
  body:       { padding: 20, gap: 12 },
  title:      { fontSize: 20, fontWeight: '800', color: T.ink, textAlign: 'center' },
  sub:        { fontSize: 12, color: T.ink3, textAlign: 'center' },
  desc:       { fontSize: 13, color: T.ink3, lineHeight: 20, textAlign: 'center' },
  price:      { fontSize: 18, fontWeight: '800', color: T.coral, textAlign: 'center' },
  contactRow: { flexDirection: 'row', alignItems: 'center', gap: 6, justifyContent: 'center' },
  contactTxt: { fontSize: 13, color: T.teal, fontWeight: '600' },
});