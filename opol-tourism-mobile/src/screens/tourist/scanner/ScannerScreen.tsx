import React, { useState, useEffect, useRef, useCallback } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity,
  ActivityIndicator, Animated, Vibration, Modal,
  TextInput, ScrollView, Alert,
} from 'react-native';
import { CameraView, useCameraPermissions } from 'expo-camera';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useFocusEffect } from 'expo-router';
import { spotsApi, reviewsApi } from '../../../services/api';

const T = {
  coral:   '#e85d4f',
  coralDk: '#c73e2f',
  success: '#0e9f6e',
  warning: '#f59e0b',
  danger:  '#e85d4f',
  ink:     '#2d1f1c',
  ink3:    '#9b7b6e',
  border:  '#f0e4dc',
  sand:    '#f0ebe0',
  white:   '#ffffff',
  muted:   '#9b7b6e',
};

const MAX_COMPANIONS = 10;

const ORIGIN_OPTIONS = [
  { value: 'opol',             label: 'Opol (This Municipality)' },
  { value: 'misamis_oriental', label: 'Misamis Oriental (This Province)' },
  { value: 'other_province',   label: 'Other Province' },
  { value: 'foreign',          label: 'Foreign Country' },
];

const SEX_OPTIONS = ['Male', 'Female'];

function parseQrData(raw: string): string | null {
  const trimmed = raw.trim();
  if (!trimmed) return null;
  if (/^SPOT-.+$/i.test(trimmed)) return trimmed;
  if (/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i.test(trimmed)) return trimmed;
  const urlMatch = trimmed.match(/\/spots\/([a-f0-9-]{36})/i);
  if (urlMatch) return urlMatch[1];
  return null;
}

type ScanState = 'idle' | 'scanning' | 'success' | 'error';
type VisitType = 'solo' | 'me_and_companions' | 'others_only';

interface Companion {
  name: string;
  sex: string;
  origin: string;
}

interface ReceiptEntry {
  name: string;
  status: 'checked_in' | 'already_visited';
}

// ── Star Rating ───────────────────────────────────────────────
function StarRating({ rating, onRate }: { rating: number; onRate: (r: number) => void }) {
  return (
    <View style={{ flexDirection: 'row', gap: 8, justifyContent: 'center', marginVertical: 12 }}>
      {[1, 2, 3, 4, 5].map(i => (
        <TouchableOpacity key={i} onPress={() => onRate(i)} activeOpacity={0.7}>
          <Ionicons
            name={i <= rating ? 'star' : 'star-outline'}
            size={36}
            color={i <= rating ? '#fbbf24' : T.border}
          />
        </TouchableOpacity>
      ))}
    </View>
  );
}

// ── Review Modal ──────────────────────────────────────────────
function ReviewModal({
  visible, spotId, spotName, onClose, onSubmit,
}: {
  visible: boolean; spotId: string; spotName: string;
  onClose: () => void; onSubmit: () => void;
}) {
  const [rating, setRating]   = useState(0);
  const [comment, setComment] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError]     = useState('');

  const handleSubmit = async () => {
    if (rating === 0) { setError('Please select a star rating.'); return; }
    setLoading(true); setError('');
    try {
      await reviewsApi.store({ tourist_spot_id: spotId, rating, comment: comment.trim() || null });
      onSubmit();
    } catch (err: any) {
      setError(err.response?.data?.message ?? 'Failed to submit review.');
    } finally { setLoading(false); }
  };

  return (
    <Modal visible={visible} transparent animationType="slide">
      <View style={rm.overlay}>
        <View style={rm.card}>
          <View style={rm.strip} />
          <ScrollView contentContainerStyle={rm.body} keyboardShouldPersistTaps="handled">
            <TouchableOpacity style={rm.closeBtn} onPress={onClose}>
              <Ionicons name="close" size={18} color={T.muted} />
            </TouchableOpacity>
            <Text style={rm.emoji}>⭐</Text>
            <Text style={rm.title}>Rate Your Visit</Text>
            <Text style={rm.sub}>
              How was your experience at{'\n'}
              <Text style={{ color: T.coral, fontWeight: '700' }}>{spotName}</Text>?
            </Text>
            <StarRating rating={rating} onRate={setRating} />
            {rating > 0 && (
              <Text style={rm.ratingLabel}>
                {['', 'Poor', 'Fair', 'Good', 'Very Good', 'Excellent'][rating]}
              </Text>
            )}
            <View style={rm.inputWrap}>
              <TextInput
                style={rm.input}
                placeholder="Share your experience (optional)..."
                placeholderTextColor={T.muted}
                value={comment}
                onChangeText={setComment}
                multiline numberOfLines={4} textAlignVertical="top"
              />
            </View>
            {!!error && <Text style={rm.error}>{error}</Text>}
            <TouchableOpacity onPress={handleSubmit} disabled={loading} activeOpacity={0.88} style={{ borderRadius: 12, overflow: 'hidden', marginTop: 8 }}>
              <LinearGradient colors={[T.coral, T.coralDk]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={rm.btn}>
                {loading ? <ActivityIndicator color={T.white} /> : (
                  <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                    <Ionicons name="send-outline" size={16} color={T.white} />
                    <Text style={rm.btnText}>Submit Review</Text>
                  </View>
                )}
              </LinearGradient>
            </TouchableOpacity>
            <TouchableOpacity style={rm.skipBtn} onPress={onClose}>
              <Text style={rm.skipText}>Maybe Later</Text>
            </TouchableOpacity>
          </ScrollView>
        </View>
      </View>
    </Modal>
  );
}

const rm = StyleSheet.create({
  overlay:     { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  card:        { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, overflow: 'hidden', maxHeight: '90%' },
  strip:       { height: 4, backgroundColor: T.coral },
  body:        { padding: 24, alignItems: 'center', paddingBottom: 40 },
  closeBtn:    { position: 'absolute', top: 12, right: 12, width: 32, height: 32, borderRadius: 16, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  emoji:       { fontSize: 48, marginTop: 8 },
  title:       { fontSize: 22, fontWeight: '800', color: T.ink, marginTop: 8 },
  sub:         { fontSize: 13, color: T.muted, textAlign: 'center', marginTop: 6, lineHeight: 20 },
  ratingLabel: { fontSize: 14, fontWeight: '700', color: T.coral, marginTop: -4 },
  inputWrap:   { width: '100%', borderWidth: 1.5, borderColor: T.border, borderRadius: 12, marginTop: 12, backgroundColor: '#fefcf8' },
  input:       { padding: 12, fontSize: 14, color: T.ink, minHeight: 90 },
  error:       { color: T.danger, fontSize: 12, marginTop: 8, textAlign: 'center' },
  btn:         { paddingVertical: 14, alignItems: 'center', justifyContent: 'center' },
  btnText:     { color: T.white, fontWeight: '700', fontSize: 15 },
  skipBtn:     { marginTop: 12 },
  skipText:    { color: T.muted, fontSize: 13, fontWeight: '600' },
});

// ── Origin Picker ─────────────────────────────────────────────
function OriginPicker({ value, onChange }: { value: string; onChange: (v: string) => void }) {
  const [open, setOpen] = useState(false);
  const selected = ORIGIN_OPTIONS.find(o => o.value === value);

  return (
    <View>
      <TouchableOpacity
        style={[cm.fieldInput, { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }]}
        onPress={() => setOpen(p => !p)}
        activeOpacity={0.8}
      >
        <Text style={{ fontSize: 14, color: value ? T.ink : T.muted, flex: 1 }}>
          {selected ? selected.label : 'Select origin...'}
        </Text>
        <Ionicons name={open ? 'chevron-up' : 'chevron-down'} size={14} color={T.muted} />
      </TouchableOpacity>
      {open && (
        <View style={cm.originDropdown}>
          {ORIGIN_OPTIONS.map(opt => (
            <TouchableOpacity
              key={opt.value}
              style={[cm.originOption, value === opt.value && cm.originOptionActive]}
              onPress={() => { onChange(opt.value); setOpen(false); }}
              activeOpacity={0.8}
            >
              <Text style={[cm.originOptionTxt, value === opt.value && cm.originOptionTxtActive]}>
                {opt.label}
              </Text>
              {value === opt.value && <Ionicons name="checkmark" size={14} color={T.coral} />}
            </TouchableOpacity>
          ))}
        </View>
      )}
    </View>
  );
}

// ── Check-in Setup Modal ──────────────────────────────────────
function CheckInSetupModal({
  visible, onStart, onClose,
}: {
  visible: boolean;
  onStart: (type: VisitType, companions: Companion[]) => void;
  onClose: () => void;
}) {
  const [visitType, setVisitType]   = useState<VisitType>('solo');
  const [companions, setCompanions] = useState<Companion[]>([]);

  const atMax = companions.length >= MAX_COMPANIONS;

  const addCompanion = () => {
    if (atMax) return;
    setCompanions(prev => [...prev, { name: '', sex: '', origin: '' }]);
  };

  const removeCompanion = (index: number) => {
    setCompanions(prev => prev.filter((_, i) => i !== index));
  };

  const updateCompanion = (index: number, field: keyof Companion, value: string) => {
    setCompanions(prev => prev.map((c, i) => i === index ? { ...c, [field]: value } : c));
  };

  const handleStart = () => {
    if (visitType !== 'solo') {
      if (companions.length === 0) {
        Alert.alert('Add People', 'Please add at least one person.');
        return;
      }
      if (companions.length > MAX_COMPANIONS) {
        Alert.alert('Too Many', `Maximum of ${MAX_COMPANIONS} companions per check-in.`);
        return;
      }
      for (let i = 0; i < companions.length; i++) {
        const c     = companions[i];
        const num   = i + 1;
        const label = c.name.trim() ? c.name : `Person ${num}`;
        if (!c.name.trim()) {
          Alert.alert('Missing Info', `Please fill in the name for person ${num}.`);
          return;
        }
        if (!c.sex) {
          Alert.alert('Missing Info', `Please select the sex for ${label}.`);
          return;
        }
        if (!c.origin) {
          Alert.alert('Missing Info', `Please select the origin for ${label}.`);
          return;
        }
      }
    }
    onStart(visitType, visitType === 'solo' ? [] : companions);
  };

  return (
    <Modal visible={visible} transparent animationType="slide">
      <View style={cm.overlay}>
        <View style={cm.card}>
          <View style={cm.strip} />
          <ScrollView contentContainerStyle={cm.body} keyboardShouldPersistTaps="handled">

            <TouchableOpacity style={cm.closeBtn} onPress={onClose}>
              <Ionicons name="arrow-back" size={18} color={T.muted} />
            </TouchableOpacity>

            <Text style={cm.emoji}>🏖️</Text>
            <Text style={cm.title}>Who is checking in?</Text>
            <Text style={cm.sub}>Fill up the details before scanning the QR code</Text>

            {/* Visit Type */}
            <View style={cm.typeRow}>
              {([
                { type: 'solo',              label: 'Just Me',     icon: 'person' },
                { type: 'me_and_companions', label: 'Me + Others', icon: 'people' },
                { type: 'others_only',       label: 'Others Only', icon: 'people-outline' },
              ] as { type: VisitType; label: string; icon: string }[]).map(opt => (
                <TouchableOpacity
                  key={opt.type}
                  style={[cm.typeBtn, visitType === opt.type && cm.typeBtnActive]}
                  onPress={() => {
                    setVisitType(opt.type);
                    if (opt.type === 'solo') setCompanions([]);
                  }}
                  activeOpacity={0.8}
                >
                  <Ionicons
                    name={opt.icon as any}
                    size={22}
                    color={visitType === opt.type ? T.white : T.coral}
                  />
                  <Text style={[cm.typeBtnTxt, visitType === opt.type && cm.typeBtnTxtActive]}>
                    {opt.label}
                  </Text>
                </TouchableOpacity>
              ))}
            </View>

            {/* Companion Forms */}
            {visitType !== 'solo' && (
              <View style={cm.companionsWrap}>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 }}>
                  <Text style={cm.companionsLabel}>
                    {visitType === 'me_and_companions' ? 'Companion Details' : 'Person Details'}
                  </Text>
                  <Text style={{ fontSize: 11, color: atMax ? T.danger : T.muted, fontWeight: '600' }}>
                    {companions.length}/{MAX_COMPANIONS}
                  </Text>
                </View>

                {companions.map((companion, index) => (
                  <View key={index} style={cm.companionCard}>
                    <View style={cm.companionHeader}>
                      <Text style={cm.companionNum}>
                        {visitType === 'me_and_companions' ? `Companion ${index + 1}` : `Person ${index + 1}`}
                      </Text>
                      <TouchableOpacity onPress={() => removeCompanion(index)}>
                        <Ionicons name="close-circle" size={20} color={T.danger} />
                      </TouchableOpacity>
                    </View>

                    <Text style={cm.fieldLabel}>Full Name *</Text>
                    <TextInput
                      style={cm.fieldInput}
                      placeholder="Enter full name"
                      placeholderTextColor={T.muted}
                      value={companion.name}
                      onChangeText={v => updateCompanion(index, 'name', v)}
                    />

                    <Text style={cm.fieldLabel}>Sex *</Text>
                    <View style={cm.sexRow}>
                      {SEX_OPTIONS.map(sex => (
                        <TouchableOpacity
                          key={sex}
                          style={[cm.sexBtn, companion.sex === sex && cm.sexBtnActive]}
                          onPress={() => updateCompanion(index, 'sex', sex)}
                          activeOpacity={0.8}
                        >
                          <Ionicons
                            name={sex === 'Male' ? 'male' : 'female'}
                            size={14}
                            color={companion.sex === sex ? T.white : T.muted}
                          />
                          <Text style={[cm.sexBtnTxt, companion.sex === sex && cm.sexBtnTxtActive]}>
                            {sex}
                          </Text>
                        </TouchableOpacity>
                      ))}
                    </View>

                    <Text style={cm.fieldLabel}>Origin *</Text>
                    <OriginPicker
                      value={companion.origin}
                      onChange={v => updateCompanion(index, 'origin', v)}
                    />
                  </View>
                ))}

                <TouchableOpacity
                  style={[cm.addBtn, atMax && { opacity: 0.4 }]}
                  onPress={atMax ? undefined : addCompanion}
                  activeOpacity={0.8}
                >
                  <Ionicons
                    name={atMax ? 'ban-outline' : 'add-circle-outline'}
                    size={20}
                    color={T.coral}
                  />
                  <Text style={cm.addBtnTxt}>
                    {atMax
                      ? `Maximum ${MAX_COMPANIONS} reached`
                      : companions.length === 0
                      ? (visitType === 'me_and_companions' ? 'Add Companion' : 'Add Person')
                      : 'Add Another'}
                  </Text>
                </TouchableOpacity>
              </View>
            )}

            {/* Scan Button */}
            <TouchableOpacity
              onPress={handleStart}
              activeOpacity={0.88}
              style={{ borderRadius: 12, overflow: 'hidden', marginTop: 20, width: '100%' }}
            >
              <LinearGradient
                colors={[T.coral, T.coralDk]}
                start={{ x: 0, y: 0 }}
                end={{ x: 1, y: 0 }}
                style={cm.scanBtn}
              >
                <Ionicons name="qr-code-outline" size={20} color={T.white} />
                <Text style={cm.scanBtnTxt}>Scan QR Code</Text>
              </LinearGradient>
            </TouchableOpacity>

            <View style={{ height: 20 }} />
          </ScrollView>
        </View>
      </View>
    </Modal>
  );
}

const cm = StyleSheet.create({
  overlay:               { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  card:                  { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, overflow: 'hidden', maxHeight: '92%' },
  strip:                 { height: 4, backgroundColor: T.coral },
  body:                  { padding: 24, alignItems: 'center', paddingBottom: 20 },
  closeBtn:              { position: 'absolute', top: 12, right: 12, width: 32, height: 32, borderRadius: 16, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center', zIndex: 10 },
  emoji:                 { fontSize: 48, marginTop: 8 },
  title:                 { fontSize: 22, fontWeight: '800', color: T.ink, marginTop: 8 },
  sub:                   { fontSize: 13, color: T.muted, textAlign: 'center', marginTop: 6, lineHeight: 20, marginBottom: 20 },
  typeRow:               { flexDirection: 'row', gap: 8, width: '100%', marginBottom: 20 },
  typeBtn:               { flex: 1, alignItems: 'center', gap: 6, paddingVertical: 12, borderRadius: 12, borderWidth: 1.5, borderColor: T.coral, backgroundColor: T.white },
  typeBtnActive:         { backgroundColor: T.coral, borderColor: T.coral },
  typeBtnTxt:            { fontSize: 11, fontWeight: '700', color: T.coral, textAlign: 'center' },
  typeBtnTxtActive:      { color: T.white },
  companionsWrap:        { width: '100%' },
  companionsLabel:       { fontSize: 14, fontWeight: '700', color: T.ink },
  companionCard:         { backgroundColor: '#fefcf8', borderRadius: 14, padding: 14, marginBottom: 12, borderWidth: 1, borderColor: T.border },
  companionHeader:       { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 },
  companionNum:          { fontSize: 13, fontWeight: '700', color: T.coral },
  fieldLabel:            { fontSize: 12, fontWeight: '600', color: T.muted, marginBottom: 6, marginTop: 8 },
  fieldInput:            { borderWidth: 1.5, borderColor: T.border, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 10, fontSize: 14, color: T.ink, backgroundColor: T.white },
  sexRow:                { flexDirection: 'row', gap: 8 },
  sexBtn:                { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 10, borderRadius: 8, borderWidth: 1.5, borderColor: T.border },
  sexBtnActive:          { backgroundColor: T.coral, borderColor: T.coral },
  sexBtnTxt:             { fontSize: 13, fontWeight: '600', color: T.muted },
  sexBtnTxtActive:       { color: T.white },
  addBtn:                { flexDirection: 'row', alignItems: 'center', gap: 8, paddingVertical: 12, paddingHorizontal: 16, borderRadius: 10, borderWidth: 1.5, borderColor: T.coral, borderStyle: 'dashed', width: '100%', justifyContent: 'center', marginTop: 4 },
  addBtnTxt:             { color: T.coral, fontWeight: '700', fontSize: 14 },
  scanBtn:               { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 10, paddingVertical: 16 },
  scanBtnTxt:            { color: T.white, fontWeight: '800', fontSize: 16 },
  originDropdown:        { borderWidth: 1.5, borderColor: T.border, borderRadius: 10, backgroundColor: T.white, marginTop: 4, overflow: 'hidden' },
  originOption:          { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 12, paddingVertical: 11, borderBottomWidth: 1, borderBottomColor: T.sand },
  originOptionActive:    { backgroundColor: 'rgba(232,93,79,0.05)' },
  originOptionTxt:       { fontSize: 13, color: T.muted, flex: 1 },
  originOptionTxtActive: { color: T.coral, fontWeight: '700' },
});

// ── Main Scanner Screen ───────────────────────────────────────
export default function ScannerScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const [permission, requestPermission] = useCameraPermissions();
  const [scanState, setScanState]       = useState<ScanState>('idle');
  const [cameraActive, setCameraActive] = useState(false);
  const [message, setMessage]           = useState('');
  const [spotName, setSpotName]         = useState('');
  const [spotId, setSpotId]             = useState('');
  const [showReview, setShowReview]     = useState(false);
  const [reviewDone, setReviewDone]     = useState(false);
  const [showSetup, setShowSetup]       = useState(true);
  const [visitType, setVisitType]       = useState<VisitType>('solo');
  const [companions, setCompanions]     = useState<Companion[]>([]);
  const [totalPeople, setTotalPeople]   = useState(1);
  const [receipt, setReceipt]           = useState<ReceiptEntry[]>([]);
  const pulseAnim  = useRef(new Animated.Value(1)).current;
  const resultAnim = useRef(new Animated.Value(0)).current;

  useEffect(() => {
    if (!permission?.granted) requestPermission();
  }, []);

  useEffect(() => {
    const pulse = Animated.loop(
      Animated.sequence([
        Animated.timing(pulseAnim, { toValue: 1.05, duration: 800, useNativeDriver: true }),
        Animated.timing(pulseAnim, { toValue: 1,    duration: 800, useNativeDriver: true }),
      ])
    );
    pulse.start();
    return () => pulse.stop();
  }, []);

  useFocusEffect(
    useCallback(() => {
      setScanState('idle');
      setMessage('');
      setSpotName('');
      setSpotId('');
      setReviewDone(false);
      setVisitType('solo');
      setCompanions([]);
      setTotalPeople(1);
      setReceipt([]);
      setCameraActive(false);
      setShowSetup(true);
    }, [])
  );

  const showResult = () => {
    Animated.spring(resultAnim, { toValue: 1, useNativeDriver: true, tension: 80, friction: 10 }).start();
  };

  const reset = () => {
    Animated.timing(resultAnim, { toValue: 0, duration: 180, useNativeDriver: true }).start(() => {
      setScanState('idle');
      setMessage('');
      setSpotName('');
      setSpotId('');
      setReviewDone(false);
      setVisitType('solo');
      setCompanions([]);
      setTotalPeople(1);
      setReceipt([]);
      setCameraActive(false);
      setShowSetup(true);
    });
  };

  const handleDone = () => {
    Animated.timing(resultAnim, { toValue: 0, duration: 180, useNativeDriver: true }).start(() => {
      setScanState('idle');
      setMessage('');
      setSpotName('');
      setSpotId('');
      setReviewDone(false);
      setVisitType('solo');
      setCompanions([]);
      setTotalPeople(1);
      setReceipt([]);
      setCameraActive(false);
      setShowSetup(false);
      router.back();
    });
  };

  const handleSetupDone = (type: VisitType, comps: Companion[]) => {
    setVisitType(type);
    setCompanions(comps);
    setShowSetup(false);
    setCameraActive(true);
  };

  const handleScan = async ({ data }: { data: string }) => {
    if (scanState !== 'idle' || !cameraActive) return;
    setScanState('scanning');
    setCameraActive(false);
    Vibration.vibrate(60);

    const qrData = parseQrData(data);
    if (!qrData) {
      setScanState('error');
      setMessage('This QR code is not a valid Opol tourist spot.');
      showResult();
      return;
    }

    try {
      const res = await spotsApi.checkIn(qrData, {
        method:     'qr_scan',
        visit_type: visitType,
        companions: companions.length > 0 ? companions : undefined,
      });

      setScanState('success');
      setSpotName(res.data.spot?.name ?? '');
      setSpotId(res.data.spot_id ?? res.data.spot?.id ?? '');
      setMessage(res.data.message ?? 'Check-in processed!');
      setTotalPeople(res.data.total_people ?? 0);
      setReceipt(res.data.receipt ?? []);

      Vibration.vibrate([0, 80, 60, 80]);
      showResult();
    } catch (err: any) {
      setScanState('error');
      setMessage(err.response?.data?.message ?? 'Check-in failed. Please try again.');
      showResult();
    }
  };

  const newCount = receipt.filter(r => r.status === 'checked_in').length;
  const dupCount = receipt.filter(r => r.status === 'already_visited').length;

  if (!permission?.granted) {
    return (
      <View style={[s.permWrap, { paddingTop: insets.top }]}>
        <LinearGradient colors={[T.coral, T.coralDk]} style={s.permIcon}>
          <Ionicons name="camera-outline" size={40} color={T.white} />
        </LinearGradient>
        <Text style={s.permTitle}>Camera Access Needed</Text>
        <Text style={s.permSub}>Allow camera access to scan QR codes at tourist spots.</Text>
        <TouchableOpacity style={s.permBtn} onPress={requestPermission} activeOpacity={0.85}>
          <LinearGradient colors={[T.coral, T.coralDk]} style={s.permBtnGrad}>
            <Text style={s.permBtnTxt}>Grant Permission</Text>
          </LinearGradient>
        </TouchableOpacity>
      </View>
    );
  }

  return (
    <View style={s.root}>
      <CameraView
        style={StyleSheet.absoluteFillObject}
        barcodeScannerSettings={{ barcodeTypes: ['qr'] }}
        onBarcodeScanned={cameraActive && scanState === 'idle' ? handleScan : undefined}
      />

      <View style={s.overlayTop} />
      <View style={s.overlayBottom} />
      <View style={s.overlayLeft} />
      <View style={s.overlayRight} />

      <LinearGradient colors={['rgba(0,0,0,0.7)', 'transparent']} style={[s.topBar, { paddingTop: insets.top }]}>
        <TouchableOpacity style={s.backBtn} onPress={() => router.back()}>
          <Ionicons name="arrow-back" size={22} color={T.white} />
        </TouchableOpacity>
        <Text style={s.topTitle}>Scan QR Code</Text>
        <View style={{ width: 42 }} />
      </LinearGradient>

      <View style={s.frameWrap}>
        <Text style={s.hint}>
          {!cameraActive ? 'Set up check-in type first' : 'Point camera at the QR code'}
        </Text>
        <Animated.View style={[s.frame, { transform: [{ scale: pulseAnim }] }]}>
          <View style={[s.corner, s.tl]} />
          <View style={[s.corner, s.tr]} />
          <View style={[s.corner, s.bl]} />
          <View style={[s.corner, s.br]} />
          {!cameraActive && scanState === 'idle' && (
            <View style={s.frameCenter}>
              <Ionicons name="people-outline" size={36} color="rgba(255,255,255,0.5)" />
              <Text style={s.frameHint}>Waiting for setup</Text>
            </View>
          )}
          {scanState === 'scanning' && (
            <View style={s.frameCenter}>
              <ActivityIndicator size="large" color={T.white} />
              <Text style={s.frameHint}>Checking in…</Text>
            </View>
          )}
        </Animated.View>

        {cameraActive && scanState === 'idle' && (
          <View style={s.visitTypeBadge}>
            <Ionicons name="people" size={14} color={T.white} />
            <Text style={s.visitTypeTxt}>
              {visitType === 'solo'
                ? 'Solo visit'
                : visitType === 'me_and_companions'
                ? `You + ${companions.length} companion(s)`
                : `${companions.length} other(s)`}
            </Text>
          </View>
        )}

        <Text style={s.subHint}>QR codes are displayed at each tourist spot entrance</Text>
      </View>

      {/* ── Result card ── */}
      {scanState !== 'idle' && scanState !== 'scanning' && (
        <Animated.View
          style={[
            s.resultCard,
            {
              paddingBottom: insets.bottom + 20,
              transform: [{ translateY: resultAnim.interpolate({ inputRange: [0, 1], outputRange: [300, 0] }) }],
              opacity: resultAnim,
            },
          ]}
        >
          {/* Close button — fixed outside scroll */}
          <TouchableOpacity style={s.closeBtn} onPress={reset} activeOpacity={0.8}>
            <Ionicons name="close" size={18} color={T.muted} />
          </TouchableOpacity>

          {/* Scrollable content */}
          <ScrollView
            showsVerticalScrollIndicator={false}
            contentContainerStyle={{ alignItems: 'center', paddingTop: 4, paddingBottom: 8, width: '100%' }}
            style={{ width: '100%' }}
          >
            <View style={[s.resultIcon, {
              backgroundColor: scanState === 'success'
                ? (dupCount > 0 && newCount === 0 ? T.warning + '20' : T.success + '20')
                : T.danger + '20',
            }]}>
              <Ionicons
                name={
                  scanState === 'success'
                    ? (dupCount > 0 && newCount === 0 ? 'time-outline' : 'checkmark-circle')
                    : 'close-circle'
                }
                size={48}
                color={
                  scanState === 'success'
                    ? (dupCount > 0 && newCount === 0 ? T.warning : T.success)
                    : T.danger
                }
              />
            </View>

            <Text style={s.resultTitle}>
              {scanState === 'success'
                ? (dupCount > 0 && newCount === 0 ? 'Already Visited' : 'Check-in Done!')
                : 'Check-in Failed'}
            </Text>

            {spotName ? <Text style={s.resultSpot}>{spotName}</Text> : null}
            <Text style={s.resultMsg}>{message}</Text>

            {/* Receipt */}
            {scanState === 'success' && receipt.length > 0 && (
              <View style={s.namesBox}>
                <View style={s.namesHeader}>
                  <Ionicons name="receipt-outline" size={14} color={T.ink} />
                  <Text style={s.namesHeaderTxt}>
                    {newCount > 0 && `${newCount} checked in`}
                    {newCount > 0 && dupCount > 0 && ' · '}
                    {dupCount > 0 && `${dupCount} already visited`}
                  </Text>
                </View>
                {receipt.map((entry, i) => {
                  const isNew = entry.status === 'checked_in';
                  return (
                    <View key={i} style={s.nameRow}>
                      <View style={[s.nameAvatar, { backgroundColor: isNew ? T.success + '20' : T.warning + '20' }]}>
                        <Text style={[s.nameAvatarTxt, { color: isNew ? T.success : T.warning }]}>
                          {entry.name.charAt(0).toUpperCase()}
                        </Text>
                      </View>
                      <Text style={s.nameTxt}>{entry.name}</Text>
                      <View style={[s.statusBadge, { backgroundColor: isNew ? T.success + '15' : T.warning + '15' }]}>
                        <Ionicons
                          name={isNew ? 'checkmark-circle' : 'time-outline'}
                          size={14}
                          color={isNew ? T.success : T.warning}
                        />
                        <Text style={[s.statusBadgeTxt, { color: isNew ? T.success : T.warning }]}>
                          {isNew ? 'Checked in' : 'Already visited'}
                        </Text>
                      </View>
                    </View>
                  );
                })}
              </View>
            )}

            {scanState === 'success' && !reviewDone && newCount > 0 && visitType !== 'others_only' && (
              <View style={s.reviewPrompt}>
                <Ionicons name="star-outline" size={16} color={T.coral} />
                <Text style={s.reviewPromptTxt}>Enjoyed your visit? Leave a review!</Text>
              </View>
            )}

            {scanState === 'success' && reviewDone && (
              <View style={[s.reviewPrompt, { backgroundColor: T.success + '15' }]}>
                <Ionicons name="checkmark-circle" size={16} color={T.success} />
                <Text style={[s.reviewPromptTxt, { color: T.success }]}>Review submitted! Thank you!</Text>
              </View>
            )}

            {/* Buttons */}
            <View style={s.resultBtns}>
              {scanState === 'success' && !reviewDone && newCount > 0 && visitType !== 'others_only' && (
                <>
                  <TouchableOpacity style={s.reviewBtn} onPress={() => setShowReview(true)} activeOpacity={0.88}>
                    <LinearGradient colors={[T.coral, T.coralDk]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={s.reviewBtnGrad}>
                      <Ionicons name="star-outline" size={16} color={T.white} />
                      <Text style={s.reviewBtnTxt}>Write a Review</Text>
                    </LinearGradient>
                  </TouchableOpacity>
                  <TouchableOpacity style={s.doneBtn} onPress={handleDone} activeOpacity={0.85}>
                    <Text style={s.doneBtnTxt}>Done</Text>
                  </TouchableOpacity>
                </>
              )}
              {scanState === 'success' && (reviewDone || visitType === 'others_only' || newCount === 0) && (
                <>
                  <TouchableOpacity style={s.scanAgainBtn} onPress={reset} activeOpacity={0.85}>
                    <Ionicons name="qr-code-outline" size={16} color={T.coral} />
                    <Text style={s.scanAgainTxt}>Scan Again</Text>
                  </TouchableOpacity>
                  <TouchableOpacity
                    style={[s.doneBtn, { borderColor: newCount > 0 ? T.success : '#e0e0e0' }]}
                    onPress={handleDone}
                    activeOpacity={0.85}
                  >
                    <Ionicons name="checkmark-outline" size={16} color={newCount > 0 ? T.success : T.muted} />
                    <Text style={[s.doneBtnTxt, { color: newCount > 0 ? T.success : T.muted }]}>Done</Text>
                  </TouchableOpacity>
                </>
              )}
              {scanState === 'error' && (
                <TouchableOpacity style={[s.scanAgainBtn, { flex: 1 }]} onPress={reset} activeOpacity={0.85}>
                  <Ionicons name="qr-code-outline" size={16} color={T.coral} />
                  <Text style={s.scanAgainTxt}>Scan Again</Text>
                </TouchableOpacity>
              )}
            </View>
          </ScrollView>
        </Animated.View>
      )}

      {(scanState === 'idle' || scanState === 'scanning') && (
        <LinearGradient
          colors={['transparent', 'rgba(0,0,0,0.7)']}
          style={[s.bottomBar, { paddingBottom: insets.bottom + 16 }]}
        >
          {cameraActive && scanState === 'idle' && (
            <TouchableOpacity
              style={s.setupBtn}
              onPress={() => { setCameraActive(false); setShowSetup(true); }}
              activeOpacity={0.88}
            >
              <LinearGradient colors={[T.coral, T.coralDk]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={s.setupBtnGrad}>
                <Ionicons name="people-outline" size={18} color={T.white} />
                <Text style={s.setupBtnTxt}>Change Check-in Type</Text>
              </LinearGradient>
            </TouchableOpacity>
          )}
          <View style={s.bottomInfo}>
            <Ionicons name="information-circle-outline" size={16} color="rgba(255,255,255,0.7)" />
            <Text style={s.bottomTxt}>Check in once per spot per day · Max {MAX_COMPANIONS} companions</Text>
          </View>
        </LinearGradient>
      )}

      <CheckInSetupModal
        visible={showSetup}
        onStart={handleSetupDone}
        onClose={() => router.back()}
      />

      {showReview && (
        <ReviewModal
          visible={showReview}
          spotId={spotId}
          spotName={spotName}
          onClose={() => setShowReview(false)}
          onSubmit={() => { setShowReview(false); setReviewDone(true); }}
        />
      )}
    </View>
  );
}

const FRAME_SIZE  = 250;
const CORNER_SIZE = 28;
const OVERLAY_C   = 'rgba(0,0,0,0.55)';

const s = StyleSheet.create({
  root:            { flex: 1, backgroundColor: '#000' },
  overlayTop:      { position: 'absolute', top: 0, left: 0, right: 0, height: '30%', backgroundColor: OVERLAY_C },
  overlayBottom:   { position: 'absolute', bottom: 0, left: 0, right: 0, height: '30%', backgroundColor: OVERLAY_C },
  overlayLeft:     { position: 'absolute', top: '30%', left: 0, width: '10%', height: '40%', backgroundColor: OVERLAY_C },
  overlayRight:    { position: 'absolute', top: '30%', right: 0, width: '10%', height: '40%', backgroundColor: OVERLAY_C },
  topBar:          { position: 'absolute', top: 0, left: 0, right: 0, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingBottom: 24 },
  backBtn:         { width: 42, height: 42, justifyContent: 'center', alignItems: 'center' },
  topTitle:        { color: T.white, fontWeight: '700', fontSize: 17 },
  frameWrap:       { flex: 1, justifyContent: 'center', alignItems: 'center' },
  hint:            { color: T.white, fontWeight: '700', fontSize: 15, marginBottom: 24, textShadowColor: 'rgba(0,0,0,0.8)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 4 },
  frame:           { width: FRAME_SIZE, height: FRAME_SIZE, justifyContent: 'center', alignItems: 'center' },
  corner:          { position: 'absolute', width: CORNER_SIZE, height: CORNER_SIZE, borderColor: T.white, borderWidth: 3 },
  tl:              { top: 0, left: 0, borderRightWidth: 0, borderBottomWidth: 0, borderTopLeftRadius: 4 },
  tr:              { top: 0, right: 0, borderLeftWidth: 0, borderBottomWidth: 0, borderTopRightRadius: 4 },
  bl:              { bottom: 0, left: 0, borderRightWidth: 0, borderTopWidth: 0, borderBottomLeftRadius: 4 },
  br:              { bottom: 0, right: 0, borderLeftWidth: 0, borderTopWidth: 0, borderBottomRightRadius: 4 },
  frameCenter:     { alignItems: 'center', gap: 8 },
  frameHint:       { color: 'rgba(255,255,255,0.6)', fontWeight: '600', fontSize: 13, marginTop: 8 },
  subHint:         { color: 'rgba(255,255,255,0.55)', fontSize: 11, textAlign: 'center', paddingHorizontal: 32, marginTop: 24 },
  visitTypeBadge:  { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: 'rgba(232,93,79,0.85)', borderRadius: 999, paddingHorizontal: 12, paddingVertical: 6, marginTop: 16 },
  visitTypeTxt:    { color: T.white, fontSize: 12, fontWeight: '700' },
  resultCard:      { position: 'absolute', bottom: 0, left: 0, right: 0, backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, padding: 24, maxHeight: '85%' },
  closeBtn:        { position: 'absolute', top: 14, right: 14, width: 32, height: 32, borderRadius: 16, backgroundColor: '#f0f0f0', justifyContent: 'center', alignItems: 'center', zIndex: 10 },
  resultIcon:      { width: 80, height: 80, borderRadius: 40, justifyContent: 'center', alignItems: 'center', marginBottom: 12, marginTop: 4 },
  resultTitle:     { fontSize: 20, fontWeight: '800', color: T.ink, marginBottom: 4 },
  resultSpot:      { fontSize: 15, fontWeight: '700', color: T.coral, marginBottom: 4 },
  resultMsg:       { fontSize: 13, color: T.muted, textAlign: 'center', marginBottom: 12 },
  namesBox:        { width: '100%', backgroundColor: '#fafafa', borderRadius: 12, padding: 12, marginBottom: 12, borderWidth: 1, borderColor: T.border },
  namesHeader:     { flexDirection: 'row', alignItems: 'center', gap: 6, marginBottom: 10 },
  namesHeaderTxt:  { fontSize: 13, fontWeight: '700', color: T.ink },
  nameRow:         { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 8, borderTopWidth: 1, borderTopColor: T.border },
  nameAvatar:      { width: 32, height: 32, borderRadius: 16, justifyContent: 'center', alignItems: 'center' },
  nameAvatarTxt:   { fontSize: 13, fontWeight: '800' },
  nameTxt:         { flex: 1, fontSize: 13, fontWeight: '600', color: T.ink },
  statusBadge:     { flexDirection: 'row', alignItems: 'center', gap: 4, borderRadius: 999, paddingHorizontal: 8, paddingVertical: 3 },
  statusBadgeTxt:  { fontSize: 10, fontWeight: '700' },
  reviewPrompt:    { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: T.coral + '12', borderRadius: 10, paddingHorizontal: 12, paddingVertical: 8, marginBottom: 16, width: '100%' },
  reviewPromptTxt: { flex: 1, fontSize: 12, color: T.coral, fontWeight: '600' },
  resultBtns:      { flexDirection: 'row', gap: 10, width: '100%' },
  reviewBtn:       { flex: 1, borderRadius: 12, overflow: 'hidden' },
  reviewBtnGrad:   { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 13 },
  reviewBtnTxt:    { color: T.white, fontWeight: '700', fontSize: 14 },
  doneBtn:         { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, borderWidth: 1.5, borderColor: '#e0e0e0', borderRadius: 12, paddingVertical: 13, paddingHorizontal: 20 },
  doneBtnTxt:      { color: T.muted, fontWeight: '700', fontSize: 14 },
  scanAgainBtn:    { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, borderWidth: 1.5, borderColor: T.coral, borderRadius: 12, paddingVertical: 13 },
  scanAgainTxt:    { color: T.coral, fontWeight: '700', fontSize: 14 },
  bottomBar:       { position: 'absolute', bottom: 0, left: 0, right: 0, paddingTop: 32, paddingHorizontal: 20 },
  setupBtn:        { borderRadius: 12, overflow: 'hidden', marginBottom: 12 },
  setupBtnGrad:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 14 },
  setupBtnTxt:     { color: T.white, fontWeight: '700', fontSize: 15 },
  bottomInfo:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6 },
  bottomTxt:       { color: 'rgba(255,255,255,0.7)', fontSize: 11 },
  permWrap:        { flex: 1, justifyContent: 'center', alignItems: 'center', padding: 32, backgroundColor: '#fefcf8' },
  permIcon:        { width: 90, height: 90, borderRadius: 45, justifyContent: 'center', alignItems: 'center', marginBottom: 24 },
  permTitle:       { fontSize: 20, fontWeight: '800', color: T.ink, marginBottom: 8 },
  permSub:         { color: T.muted, textAlign: 'center', marginBottom: 32, lineHeight: 22 },
  permBtn:         { borderRadius: 12, overflow: 'hidden', width: '100%' },
  permBtnGrad:     { paddingVertical: 14, alignItems: 'center' },
  permBtnTxt:      { color: T.white, fontWeight: '800', fontSize: 15 },
});