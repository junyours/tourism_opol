import React, { useEffect, useState, useCallback, useRef, memo } from 'react';
import {
  View, Text, ScrollView, TouchableOpacity, StyleSheet,
  Alert, ActivityIndicator, RefreshControl, Modal,
  TextInput, KeyboardAvoidingView, Platform,
  TouchableWithoutFeedback, Keyboard, Dimensions,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useFocusEffect } from 'expo-router';
import * as ImagePicker from 'expo-image-picker';
import { useAuthStore } from '../../../stores/authStore';
import { guideApi } from '../../../services/guideApi';
import { authApi, BASE_URL } from '../../../services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';
import GuideOwnReviewsModal from './GuideOwnReviewsModal';
import ContactModal from '../../../components/ContactModal'; // ← NEW
import PasswordStrength, { isPasswordValid } from '../../../components/PasswordStrength';

const { width: SW, height: SH } = Dimensions.get('window');
const SERVER = BASE_URL.replace(/\/api\/?$/, '');

function resolveAvatar(url?: string | null): string | null {
  if (!url) return null;
  if (url.startsWith('http')) return url;
  return `${SERVER}${url.startsWith('/') ? '' : '/'}${url}`;
}

const T = {
  coral:     '#e85d4f',
  coralDark: '#c73e2f',
  teal:      '#e85d4f',   // was green — now the app coral
  ok:        '#2d6a4f',   // success ticks only
  ink:       '#2d1f1c',
  ink2:      '#5c4038',
  ink3:      '#9b7b6e',
  sand:      '#f0ebe0',
  border:    '#f0e4dc',
  success:   '#0e9f6e',
  white:     '#ffffff',
  warmWhite: '#fefcf8',
  gold:      '#f59e0b',
};

const MONTH_NAMES = [
  'January','February','March','April','May','June',
  'July','August','September','October','November','December',
];

// The server sends each review's booking type ('package' / 'custom'), no longer a package name.
const tourLabel = (t?: string | null) =>
  t === 'custom' ? 'Custom tour' : t === 'package' ? 'Package tour' : t === 'service_only' ? 'Service' : '';

// One row per month (by tour date) for tours that really happened or are paid and coming up — NOT every
// booking ever made (rejected / cancelled / unanswered ones never took place). The money is what the guide
// actually earns from those tours: the very same per-booking figures as the Earnings screen
// (a package's salary = 20%, a custom tour's earning), not the full price the tourist paid.
function monthlyHistory(bookings: any[], earned: Map<string, number>) {
  const rows = new Map<string, any>();
  bookings
    .filter(b => (b.status === 'paid' || b.status === 'completed') && b.booking_date)
    .forEach(b => {
      const key = String(b.booking_date).slice(0, 7);                    // YYYY-MM
      const r = rows.get(key) ?? { year: Number(key.slice(0, 4)), month: Number(key.slice(5, 7)), completed_bookings: 0, total_bookings: 0, total_earnings: 0 };
      r.total_bookings += 1;
      if (b.status === 'completed') r.completed_bookings += 1;
      r.total_earnings += earned.get(String(b.id)) ?? 0;
      rows.set(key, r);
    });
  return [...rows.entries()].sort((a, b) => b[0].localeCompare(a[0])).map(([, r]) => r);
}


type Review = {
  id: string; rating: number; comment: string | null;
  created_at: string; tourist_name: string;
  tourist_avatar: string | null; booking_type?: string | null;
};

type RatingsData = {
  avg_rating: number; total: number;
  breakdown: Record<number, number>; reviews: Review[];
};

// ── helpers ───────────────────────────────────────────────────
async function pickImage(): Promise<ImagePicker.ImagePickerAsset | null> {
  const { status } = await ImagePicker.requestMediaLibraryPermissionsAsync();
  if (status !== 'granted') {
    Alert.alert('Permission needed', 'Please allow access to your photo library.');
    return null;
  }
  const result = await ImagePicker.launchImageLibraryAsync({
    mediaTypes: 'images', allowsEditing: true, aspect: [1, 1], quality: 0.8,
  });
  if (result.canceled) return null;
  return result.assets[0];
}

// ── Full-screen Image Viewer ──────────────────────────────────
function ImageViewerModal({ uri, visible, onClose }: { uri: string | null; visible: boolean; onClose: () => void }) {
  if (!uri) return null;
  return (
    <Modal visible={visible} transparent animationType="fade" onRequestClose={onClose}>
      <View style={iv.overlay}>
        <TouchableOpacity style={iv.closeBtn} onPress={onClose}>
          <Ionicons name="close-circle" size={36} color={T.white} />
        </TouchableOpacity>
        <Image source={{ uri }} style={iv.image} contentFit="contain" />
      </View>
    </Modal>
  );
}
const iv = StyleSheet.create({
  overlay:  { flex: 1, backgroundColor: 'rgba(0,0,0,0.92)', justifyContent: 'center', alignItems: 'center' },
  closeBtn: { position: 'absolute', top: 52, right: 20, zIndex: 10 },
  image:    { width: SW, height: SH * 0.75 },
});

// ── Star bar row ──────────────────────────────────────────────
const StarRow = memo(function StarRow({ rating, count, total }: { rating: number; count: number; total: number }) {
  const pct = total > 0 ? (count / total) * 100 : 0;
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6, marginBottom: 4 }}>
      <Text style={{ fontSize: 12, color: T.ink3, width: 14 }}>{rating}</Text>
      <Ionicons name="star" size={12} color={T.gold} />
      <View style={{ flex: 1, height: 6, backgroundColor: '#f3f4f6', borderRadius: 3, overflow: 'hidden' }}>
        <View style={{ width: `${pct}%`, height: '100%', backgroundColor: T.gold, borderRadius: 3 }} />
      </View>
      <Text style={{ fontSize: 12, color: T.ink3, width: 20, textAlign: 'right' }}>{count}</Text>
    </View>
  );
});

// ── Review card ───────────────────────────────────────────────
const ReviewCard = memo(function ReviewCard({ item }: { item: Review }) {
  const initials = item.tourist_name?.split(' ').map(n => n[0]).slice(0, 2).join('').toUpperCase() ?? '?';
  const date = new Date(item.created_at).toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' });
  return (
    <View style={rv.card}>
      <View style={rv.row}>
        <View style={rv.avatar}>
          <Text style={rv.avatarText}>{initials}</Text>
        </View>
        <View style={{ flex: 1 }}>
          <Text style={rv.name}>{item.tourist_name}</Text>
          <Text style={rv.pkg}>{tourLabel(item.booking_type)}</Text>
        </View>
        <View style={{ alignItems: 'flex-end' }}>
          <View style={{ flexDirection: 'row', gap: 1 }}>
            {[1,2,3,4,5].map(s => (
              <Ionicons key={s} name="star" size={12} color={s <= item.rating ? T.gold : '#e5e7eb'} />
            ))}
          </View>
          <Text style={rv.date}>{date}</Text>
        </View>
      </View>
      {item.comment ? <Text style={rv.comment}>"{item.comment}"</Text> : null}
    </View>
  );
});
const rv = StyleSheet.create({
  card:       { backgroundColor: '#f8fafc', borderRadius: RADIUS.md, padding: SPACING.sm, marginBottom: SPACING.sm },
  row:        { flexDirection: 'row', alignItems: 'flex-start', gap: SPACING.sm, marginBottom: 6 },
  avatar:     { width: 36, height: 36, borderRadius: 18, backgroundColor: T.teal + '20', justifyContent: 'center', alignItems: 'center' },
  avatarText: { fontSize: 13, fontWeight: '700', color: T.teal },
  name:       { fontWeight: '700', fontSize: FONTS.sizes.sm, color: T.ink },
  pkg:        { fontSize: 11, color: T.ink3, marginTop: 1 },
  date:       { fontSize: 10, color: T.ink3, marginTop: 2 },
  comment:    { fontSize: 13, color: T.ink, fontStyle: 'italic', lineHeight: 18, paddingLeft: 44 },
});

// ── Change Password Modal ─────────────────────────────────────
type CPStep = 'method' | 'current' | 'otp' | 'newpass' | 'done';

function ChangePasswordModal({ visible, user, onClose }: { visible: boolean; user: any; onClose: () => void }) {
  const [step,        setStep]        = useState<CPStep>('method');
  const [method,      setMethod]      = useState<'otp' | 'current' | null>(null);
  const [currentPass, setCurrentPass] = useState('');
  const [showCurrent, setShowCurrent] = useState(false);
  const [otp,         setOtp]         = useState(['', '', '', '', '', '']);
  const [newPass,     setNewPass]     = useState('');
  const [confirmPass, setConfirmPass] = useState('');
  const [showNew,     setShowNew]     = useState(false);
  const [showConf,    setShowConf]    = useState(false);
  const [loading,     setLoading]     = useState(false);
  const [resending,   setResending]   = useState(false);
  const [countdown,   setCountdown]   = useState(60);
  const [canResend,   setCanResend]   = useState(false);
  const otpInputs = React.useRef<(TextInput | null)[]>([]);

  useEffect(() => {
    if (visible) {
      setStep('method'); setMethod(null);
      setCurrentPass(''); setOtp(['', '', '', '', '', '']);
      setNewPass(''); setConfirmPass('');
      setShowCurrent(false); setShowNew(false); setShowConf(false);
      setCountdown(60); setCanResend(false);
    }
  }, [visible]);

  useEffect(() => {
    if (step !== 'otp') return;
    if (countdown <= 0) { setCanResend(true); return; }
    const t = setTimeout(() => setCountdown(c => c - 1), 1000);
    return () => clearTimeout(t);
  }, [countdown, step]);

  const handleSelectMethod = async (m: 'otp' | 'current') => {
    if (loading) return;
    setMethod(m);
    if (m === 'otp') {
      setLoading(true);
      try {
        await authApi.sendOtp({ email: user.email });
        setStep('otp'); setCountdown(60); setCanResend(false);
      } catch (err: any) {
        Alert.alert('Error', err?.response?.data?.message ?? 'Failed to send OTP.');
      } finally { setLoading(false); }
    } else { setStep('current'); }
  };

  const handleVerifyCurrent = async () => {
    if (loading) return;
    if (!currentPass.trim()) { Alert.alert('Required', 'Please enter your current password.'); return; }
    setLoading(true);
    try {
      await authApi.login({ email: user.email, password: currentPass });
      setStep('newpass');
    } catch { Alert.alert('Incorrect Password', 'Your current password is incorrect.'); }
    finally { setLoading(false); }
  };

  const handleOtpChange = (val: string, idx: number) => {
    const clean = val.replace(/[^0-9]/g, '');
    const next = [...otp]; next[idx] = clean; setOtp(next);
    if (clean && idx < 5) otpInputs.current[idx + 1]?.focus();
  };

  const handleOtpKeyPress = (e: any, idx: number) => {
    if (e.nativeEvent.key === 'Backspace' && !otp[idx] && idx > 0) otpInputs.current[idx - 1]?.focus();
  };

  const handleVerifyOtp = async () => {
    if (loading) return;
    const code = otp.join('');
    if (code.length < 6) { Alert.alert('Incomplete', 'Please enter the complete 6-digit OTP.'); return; }
    setLoading(true);
    try {
      await authApi.verifyOtp({ email: user.email, otp: code });
      setStep('newpass');
    } catch (err: any) {
      Alert.alert('Invalid OTP', err?.response?.data?.message ?? 'Invalid or expired OTP.');
      setOtp(['', '', '', '', '', '']); otpInputs.current[0]?.focus();
    } finally { setLoading(false); }
  };

  const handleResendOtp = async () => {
    if (!canResend) return;
    setResending(true);
    try {
      await authApi.sendOtp({ email: user.email });
      setCanResend(false); setCountdown(60);
      setOtp(['', '', '', '', '', '']); otpInputs.current[0]?.focus();
      Alert.alert('OTP Sent', 'A new OTP has been sent to your email.');
    } catch (err: any) {
      Alert.alert('Error', err?.response?.data?.message ?? 'Failed to resend OTP.');
    } finally { setResending(false); }
  };

  const handleSavePassword = async () => {
    if (loading) return;
    if (!newPass || !confirmPass) { Alert.alert('Required', 'Please fill in all fields.'); return; }
    if (!isPasswordValid(newPass)) { Alert.alert('Weak Password', 'Your password needs at least 8 characters, one capital letter, one number and one special character.'); return; }
    if (newPass !== confirmPass) { Alert.alert('Mismatch', 'Passwords do not match.'); return; }
    setLoading(true);
    try {
      if (method === 'otp') {
        await authApi.changePasswordWithOtp({ email: user.email, otp: otp.join(''), password: newPass, password_confirmation: confirmPass });
      } else {
        await authApi.changePasswordWithCurrent({ current_password: currentPass, password: newPass, password_confirmation: confirmPass });
      }
      setStep('done');
    } catch (err: any) {
      Alert.alert('Error', err?.response?.data?.message ?? 'Could not change password.');
    } finally { setLoading(false); }
  };

  const stepTitle: Record<CPStep, string> = {
    method: 'Change Password', current: 'Verify Identity',
    otp: 'Verify OTP', newpass: 'New Password', done: 'All Done!',
  };

  const renderContent = () => {
    if (step === 'method') return (
      <View>
        <Text style={cp.sectionLabel}>How would you like to verify?</Text>
        <TouchableOpacity style={cp.methodCard} onPress={() => handleSelectMethod('otp')} disabled={loading} activeOpacity={0.85}>
          <View style={[cp.methodIcon, { backgroundColor: T.coral + '18' }]}>
            <Ionicons name="mail-outline" size={22} color={T.coral} />
          </View>
          <View style={{ flex: 1 }}>
            <Text style={cp.methodTitle}>Send OTP to Email</Text>
            <Text style={cp.methodSub}>We'll send a 6-digit code to{'\n'}{user?.email}</Text>
          </View>
          {loading && method === 'otp' ? <ActivityIndicator size="small" color={T.coral} /> : <Ionicons name="chevron-forward" size={18} color={T.ink3} />}
        </TouchableOpacity>
        <TouchableOpacity style={cp.methodCard} onPress={() => handleSelectMethod('current')} disabled={loading} activeOpacity={0.85}>
          <View style={[cp.methodIcon, { backgroundColor: T.teal + '18' }]}>
            <Ionicons name="lock-closed-outline" size={22} color={T.teal} />
          </View>
          <View style={{ flex: 1 }}>
            <Text style={cp.methodTitle}>Use Current Password</Text>
            <Text style={cp.methodSub}>Verify with your existing password</Text>
          </View>
          <Ionicons name="chevron-forward" size={18} color={T.ink3} />
        </TouchableOpacity>
      </View>
    );

    if (step === 'current') return (
      <View>
        <Text style={cp.sectionLabel}>Enter Current Password</Text>
        <View style={cp.inputRow}>
          <Ionicons name="lock-closed-outline" size={16} color={T.ink3} style={{ marginRight: 8 }} />
          <TextInput style={[cp.input, { flex: 1 }]} placeholder="Your current password" placeholderTextColor={T.ink3}
            value={currentPass} onChangeText={setCurrentPass} secureTextEntry={!showCurrent} autoCapitalize="none" returnKeyType="done" onSubmitEditing={handleVerifyCurrent} />
          <TouchableOpacity onPress={() => setShowCurrent(p => !p)}>
            <Ionicons name={showCurrent ? 'eye-off-outline' : 'eye-outline'} size={16} color={T.ink3} />
          </TouchableOpacity>
        </View>
        <TouchableOpacity style={[cp.btn, loading && { opacity: 0.6 }]} onPress={handleVerifyCurrent} disabled={loading} activeOpacity={0.85}>
          <LinearGradient colors={[T.coral, T.coralDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={cp.btnGrad}>
            {loading ? <ActivityIndicator color={T.white} /> : <><Ionicons name="checkmark-circle-outline" size={16} color={T.white} /><Text style={cp.btnText}>Verify Password</Text></>}
          </LinearGradient>
        </TouchableOpacity>
      </View>
    );

    if (step === 'otp') return (
      <View>
        <Text style={cp.sectionLabel}>Enter OTP Code</Text>
        <Text style={cp.otpHint}>Sent to {user?.email}</Text>
        <View style={cp.otpRow}>
          {otp.map((digit, idx) => (
            <TextInput key={idx} ref={r => { otpInputs.current[idx] = r; }}
              style={[cp.otpInput, digit ? cp.otpInputFilled : null]}
              value={digit} onChangeText={val => handleOtpChange(val, idx)}
              onKeyPress={e => handleOtpKeyPress(e, idx)}
              keyboardType="number-pad" maxLength={1} selectTextOnFocus textAlign="center" />
          ))}
        </View>
        <TouchableOpacity style={[cp.btn, loading && { opacity: 0.6 }]} onPress={handleVerifyOtp} disabled={loading} activeOpacity={0.85}>
          <LinearGradient colors={[T.coral, T.coralDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={cp.btnGrad}>
            {loading ? <ActivityIndicator color={T.white} /> : <><Ionicons name="shield-checkmark-outline" size={16} color={T.white} /><Text style={cp.btnText}>Verify OTP</Text></>}
          </LinearGradient>
        </TouchableOpacity>
        <View style={cp.resendRow}>
          <Text style={cp.resendLabel}>Didn't receive the code? </Text>
          {canResend ? (
            <TouchableOpacity onPress={handleResendOtp} disabled={resending}>
              {resending ? <ActivityIndicator size="small" color={T.coral} /> : <Text style={cp.resendLink}>Resend OTP</Text>}
            </TouchableOpacity>
          ) : <Text style={cp.countdown}>Resend in {countdown}s</Text>}
        </View>
      </View>
    );

    if (step === 'newpass') return (
      <View>
        <Text style={cp.sectionLabel}>Create New Password</Text>
        <Text style={cp.fieldLabel}>New Password</Text>
        <View style={cp.inputRow}>
          <Ionicons name="lock-closed-outline" size={16} color={T.ink3} style={{ marginRight: 8 }} />
          <TextInput style={[cp.input, { flex: 1 }]} placeholder="Create a strong password" placeholderTextColor={T.ink3}
            value={newPass} onChangeText={setNewPass} secureTextEntry={!showNew} autoCapitalize="none" returnKeyType="next" />
          <TouchableOpacity onPress={() => setShowNew(p => !p)}>
            <Ionicons name={showNew ? 'eye-off-outline' : 'eye-outline'} size={16} color={T.ink3} />
          </TouchableOpacity>
        </View>
        <PasswordStrength password={newPass} />
        <Text style={[cp.fieldLabel, { marginTop: 12 }]}>Confirm Password</Text>
        <View style={cp.inputRow}>
          <Ionicons name="lock-closed-outline" size={16} color={T.ink3} style={{ marginRight: 8 }} />
          <TextInput style={[cp.input, { flex: 1 }]} placeholder="Re-enter new password" placeholderTextColor={T.ink3}
            value={confirmPass} onChangeText={setConfirmPass} secureTextEntry={!showConf}
            autoCapitalize="none" returnKeyType="done" onSubmitEditing={handleSavePassword} />
          <TouchableOpacity onPress={() => setShowConf(p => !p)}>
            <Ionicons name={showConf ? 'eye-off-outline' : 'eye-outline'} size={16} color={T.ink3} />
          </TouchableOpacity>
        </View>
        {confirmPass.length > 0 && (
          <View style={cp.matchRow}>
            <Ionicons name={newPass === confirmPass ? 'checkmark-circle' : 'close-circle'} size={16} color={newPass === confirmPass ? T.ok : T.coral} />
            <Text style={[cp.matchText, { color: newPass === confirmPass ? T.ok : T.coral }]}>
              {newPass === confirmPass ? 'Passwords match' : 'Passwords do not match'}
            </Text>
          </View>
        )}
        <TouchableOpacity style={[cp.btn, { marginTop: 20 }, loading && { opacity: 0.6 }]} onPress={handleSavePassword} disabled={loading} activeOpacity={0.85}>
          <LinearGradient colors={[T.coral, T.coralDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={cp.btnGrad}>
            {loading ? <ActivityIndicator color={T.white} /> : <><Ionicons name="lock-open-outline" size={16} color={T.white} /><Text style={cp.btnText}>Save New Password</Text></>}
          </LinearGradient>
        </TouchableOpacity>
      </View>
    );

    if (step === 'done') return (
      <View style={{ alignItems: 'center', paddingVertical: 16 }}>
        <Ionicons name="checkmark-circle" size={72} color={T.ok} />
        <Text style={cp.doneTitle}>Password Changed!</Text>
        <Text style={cp.doneSub}>Your password has been updated successfully.</Text>
        <TouchableOpacity style={[cp.btn, { width: '100%', marginTop: 24 }]} onPress={onClose} activeOpacity={0.85}>
          <LinearGradient colors={[T.coral, T.coralDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={cp.btnGrad}>
            <Ionicons name="checkmark-outline" size={16} color={T.white} />
            <Text style={cp.btnText}>Done</Text>
          </LinearGradient>
        </TouchableOpacity>
      </View>
    );
  };

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : 'height'}>
        <TouchableWithoutFeedback onPress={Keyboard.dismiss}>
          <View style={cp.overlay}>
            <TouchableWithoutFeedback>
              <View style={cp.sheet}>
                <View style={cp.handle} />
                <View style={cp.modalHeader}>
                  <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                    {step !== 'method' && step !== 'done' && (
                      <TouchableOpacity onPress={() => setStep(step === 'otp' || step === 'current' ? 'method' : step === 'newpass' ? (method === 'otp' ? 'otp' : 'current') : 'method')}>
                        <Ionicons name="arrow-back" size={20} color={T.ink} />
                      </TouchableOpacity>
                    )}
                    <Text style={cp.modalTitle}>{stepTitle[step]}</Text>
                  </View>
                  <TouchableOpacity onPress={onClose} style={cp.closeBtn}>
                    <Ionicons name="close" size={22} color={T.ink} />
                  </TouchableOpacity>
                </View>
                {step !== 'done' && (
                  <View style={cp.stepBar}>
                    {(['method', 'otp', 'newpass'] as CPStep[]).map((s, i) => (
                      <View key={s} style={[cp.stepDot,
                        (step === s || (step === 'current' && s === 'otp') || (step === 'newpass' && i <= 2))
                          ? cp.stepDotActive : null]} />
                    ))}
                  </View>
                )}
                <ScrollView showsVerticalScrollIndicator={false} keyboardShouldPersistTaps="handled">
                  <View style={{ paddingBottom: 32 }}>{renderContent()}</View>
                </ScrollView>
              </View>
            </TouchableWithoutFeedback>
          </View>
        </TouchableWithoutFeedback>
      </KeyboardAvoidingView>
    </Modal>
  );
}

const cp = StyleSheet.create({
  overlay:        { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  sheet:          { backgroundColor: T.warmWhite, borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: 20, paddingBottom: 36, maxHeight: '90%' },
  handle:         { width: 40, height: 4, backgroundColor: T.border, borderRadius: 999, alignSelf: 'center', marginBottom: 16 },
  modalHeader:    { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 },
  modalTitle:     { fontSize: 18, fontWeight: '800', color: T.ink },
  closeBtn:       { width: 34, height: 34, borderRadius: 17, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  stepBar:        { flexDirection: 'row', gap: 6, marginBottom: 20 },
  stepDot:        { height: 4, flex: 1, borderRadius: 999, backgroundColor: T.border },
  stepDotActive:  { backgroundColor: T.coral },
  sectionLabel:   { fontSize: 13, fontWeight: '700', color: T.ink2, marginBottom: 16 },
  otpHint:        { fontSize: 12, color: T.ink3, marginBottom: 16, marginTop: -8 },
  methodCard:     { flexDirection: 'row', alignItems: 'center', gap: 14, backgroundColor: T.white, borderRadius: 14, padding: 16, marginBottom: 12, borderWidth: 1, borderColor: T.border },
  methodIcon:     { width: 44, height: 44, borderRadius: 12, justifyContent: 'center', alignItems: 'center' },
  methodTitle:    { fontSize: 14, fontWeight: '700', color: T.ink, marginBottom: 2 },
  methodSub:      { fontSize: 11, color: T.ink3, lineHeight: 16 },
  fieldLabel:     { fontSize: 10, fontWeight: '700', letterSpacing: 1, textTransform: 'uppercase', color: T.ink2, marginBottom: 6 },
  inputRow:       { flexDirection: 'row', alignItems: 'center', borderWidth: 1.5, borderColor: T.border, borderRadius: 10, paddingHorizontal: 13, paddingVertical: 11, backgroundColor: T.white },
  input:          { fontSize: 14, color: T.ink, paddingVertical: 0 },
  otpRow:         { flexDirection: 'row', justifyContent: 'space-between', marginBottom: 24 },
  otpInput:       { width: 46, height: 56, borderWidth: 1.5, borderColor: T.border, borderRadius: 10, fontSize: 24, fontWeight: '700', color: T.ink, backgroundColor: T.white },
  otpInputFilled: { borderColor: T.coral, backgroundColor: 'rgba(232,93,79,0.05)' },
  resendRow:      { flexDirection: 'row', justifyContent: 'center', alignItems: 'center', marginTop: 14 },
  resendLabel:    { fontSize: 12, color: T.ink3 },
  resendLink:     { fontSize: 12, fontWeight: '700', color: T.coral },
  countdown:      { fontSize: 12, color: T.ink3, fontWeight: '600' },
  matchRow:       { flexDirection: 'row', alignItems: 'center', gap: 6, marginTop: 8 },
  matchText:      { fontSize: 12, fontWeight: '600' },
  btn:            { borderRadius: 12, overflow: 'hidden', marginTop: 12 },
  btnGrad:        { paddingVertical: 14, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 },
  btnText:        { color: T.white, fontWeight: '700', fontSize: 15 },
  doneTitle:      { fontSize: 24, fontWeight: '800', color: T.ink, marginTop: 16, marginBottom: 8 },
  doneSub:        { fontSize: 13, color: T.ink3, textAlign: 'center', lineHeight: 20 },
});

// ── Edit Profile Modal ────────────────────────────────────────
function EditProfileModal({ visible, user, onClose, onSaved }: {
  visible: boolean; user: any; onClose: () => void; onSaved: (u: any) => void;
}) {
  const [fullName,      setFullName]      = useState('');
  const [phone,         setPhone]         = useState('');
  const [bio,           setBio]           = useState('');
  const [avatarUri,     setAvatarUri]     = useState<string | null>(null);
  const [avatarAsset,   setAvatarAsset]   = useState<ImagePicker.ImagePickerAsset | null>(null);
  const [saving,        setSaving]        = useState(false);
  const [uploadingAvatar, setUploadingAvatar] = useState(false);

  useEffect(() => {
    if (visible && user) {
      setFullName(user.full_name ?? '');
      setPhone(user.phone ?? '');
      setBio(user.bio ?? '');
      setAvatarUri(resolveAvatar(user.avatar_url));
      setAvatarAsset(null);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [visible]);

  const handlePickAvatar = async () => {
    const asset = await pickImage();
    if (!asset) return;
    setAvatarUri(asset.uri);
    setAvatarAsset(asset);
  };

  const handleSave = async () => {
    if (saving) return;
    if (!fullName.trim()) { Alert.alert('Required', 'Full name cannot be empty.'); return; }
    setSaving(true);
    try {
      let updatedUser: any = null;
      if (avatarAsset) {
        setUploadingAvatar(true);
        const form = new FormData();
        form.append('avatar', { uri: avatarAsset.uri, name: avatarAsset.fileName ?? 'avatar.jpg', type: avatarAsset.mimeType ?? 'image/jpeg' } as any);
        const avatarRes = await guideApi.uploadAvatar(form);
        updatedUser = avatarRes.data.user;
        setUploadingAvatar(false);
      }
      const profileRes = await guideApi.updateProfile({ full_name: fullName.trim(), phone: phone.trim(), bio: bio.trim() });
      updatedUser = profileRes.data.user ?? updatedUser;
      onSaved(updatedUser);
      onClose();
    } catch (err: any) {
      setUploadingAvatar(false);
      Alert.alert('Error', err?.response?.data?.message ?? 'Could not save profile.');
    } finally { setSaving(false); }
  };

  const initials = user?.full_name?.split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase() ?? '?';

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : 'height'}>
        <TouchableWithoutFeedback onPress={Keyboard.dismiss}>
          <View style={em.overlay}>
            <TouchableWithoutFeedback>
              <View style={em.sheet}>
                <View style={em.handle} />
                <View style={em.modalHeader}>
                  <Text style={em.modalTitle}>Edit Profile</Text>
                  <TouchableOpacity onPress={onClose} style={em.closeBtn}>
                    <Ionicons name="close" size={22} color={T.ink} />
                  </TouchableOpacity>
                </View>
                <ScrollView showsVerticalScrollIndicator={false} keyboardShouldPersistTaps="handled">
                  <View style={em.avatarSection}>
                    <TouchableOpacity style={em.avatarWrap} onPress={handlePickAvatar} activeOpacity={0.8}>
                      {avatarUri
                        ? <Image source={{ uri: avatarUri }} style={em.avatarImg} contentFit="cover" cachePolicy="memory-disk" />
                        : <LinearGradient colors={['#c73e2f', '#e85d4f']} style={em.avatarFallback}>
                            <Text style={em.avatarInitials}>{initials}</Text>
                          </LinearGradient>}
                      <View style={em.cameraOverlay}>
                        <Ionicons name="camera" size={18} color={T.white} />
                      </View>
                    </TouchableOpacity>
                    <Text style={em.avatarHint}>Tap to change photo</Text>
                  </View>

                  <Text style={em.label}>Full Name <Text style={{ color: T.coral }}>*</Text></Text>
                  <View style={em.inputWrap}>
                    <Ionicons name="person-outline" size={18} color={T.ink3} style={{ marginRight: 8 }} />
                    <TextInput style={em.input} value={fullName} onChangeText={setFullName}
                      placeholder="Enter your full name" placeholderTextColor={T.ink3}
                      autoCapitalize="words" returnKeyType="next" />
                  </View>

                  <Text style={em.label}>Phone Number</Text>
                  <View style={em.inputWrap}>
                    <Ionicons name="call-outline" size={18} color={T.ink3} style={{ marginRight: 8 }} />
                    <TextInput style={em.input} value={phone} onChangeText={setPhone}
                      placeholder="e.g. 09171234567" placeholderTextColor={T.ink3}
                      keyboardType="phone-pad" returnKeyType="next" />
                  </View>

                  <Text style={em.label}>Bio</Text>
                  <View style={[em.inputWrap, { alignItems: 'flex-start', paddingTop: 12 }]}>
                    <TextInput
                      style={[em.input, { minHeight: 90, paddingVertical: 0 }]}
                      value={bio} onChangeText={setBio}
                      placeholder="Tell tourists about yourself..."
                      placeholderTextColor={T.ink3}
                      multiline numberOfLines={4} maxLength={500} textAlignVertical="top" />
                  </View>
                  <Text style={{ fontSize: 11, color: T.ink3, textAlign: 'right', marginTop: 4 }}>{bio.length}/500</Text>

                  <TouchableOpacity
                    style={[em.saveBtn, saving && { opacity: 0.6 }]}
                    onPress={handleSave} disabled={saving} activeOpacity={0.85}>
                    {saving
                      ? <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                          <ActivityIndicator color={T.white} size="small" />
                          <Text style={em.saveBtnText}>{uploadingAvatar ? 'Uploading photo...' : 'Saving...'}</Text>
                        </View>
                      : <><Ionicons name="checkmark-circle-outline" size={20} color={T.white} /><Text style={em.saveBtnText}>Save Changes</Text></>}
                  </TouchableOpacity>
                  <View style={{ height: 24 }} />
                </ScrollView>
              </View>
            </TouchableWithoutFeedback>
          </View>
        </TouchableWithoutFeedback>
      </KeyboardAvoidingView>
    </Modal>
  );
}

const em = StyleSheet.create({
  overlay:        { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  sheet:          { backgroundColor: T.white, borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: 20, paddingBottom: 36, maxHeight: '90%' },
  handle:         { width: 40, height: 4, backgroundColor: T.border, borderRadius: 999, alignSelf: 'center', marginBottom: 16 },
  modalHeader:    { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 8 },
  modalTitle:     { fontSize: 18, fontWeight: '800', color: T.ink },
  closeBtn:       { width: 34, height: 34, borderRadius: 17, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  avatarSection:  { alignItems: 'center', paddingVertical: 16 },
  avatarWrap:     { position: 'relative', width: 90, height: 90 },
  avatarImg:      { width: 90, height: 90, borderRadius: 45 },
  avatarFallback: { width: 90, height: 90, borderRadius: 45, justifyContent: 'center', alignItems: 'center' },
  avatarInitials: { fontSize: 30, fontWeight: '800', color: T.white },
  cameraOverlay:  { position: 'absolute', bottom: 0, right: 0, width: 28, height: 28, borderRadius: 14, backgroundColor: T.coral, justifyContent: 'center', alignItems: 'center', borderWidth: 2, borderColor: T.white },
  avatarHint:     { fontSize: 12, color: T.ink3, marginTop: 8 },
  label:          { fontSize: 12, fontWeight: '700', color: T.ink3, marginBottom: 6, marginTop: 14, textTransform: 'uppercase', letterSpacing: 0.5 },
  inputWrap:      { flexDirection: 'row', alignItems: 'center', backgroundColor: T.sand, borderRadius: 12, borderWidth: 1, borderColor: T.border, paddingHorizontal: 12 },
  input:          { flex: 1, fontSize: 14, color: T.ink, paddingVertical: 13 },
  saveBtn:        { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, backgroundColor: T.teal, borderRadius: 14, padding: 15, marginTop: 24 },
  saveBtnText:    { color: T.white, fontWeight: '700', fontSize: 15 },
});

// ── Main Screen ───────────────────────────────────────────────
export default function GuideProfileScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const { user, logout, updateUser } = useAuthStore();

  const [completedTotal, setCompletedTotal] = useState<number>(0);   // every tour this guide has completed
  const [history,      setHistory]      = useState<any[]>([]);
  const [ratingsData,  setRatingsData]  = useState<RatingsData | null>(null);
  const [loading,      setLoading]      = useState(true);
  const [refreshing,   setRefreshing]   = useState(false);
  const [editModal,    setEditModal]    = useState(false);
  const [cpModal,      setCpModal]      = useState(false);
  const [contactModal, setContactModal] = useState(false); // ← NEW
  const [viewerVisible, setViewerVisible] = useState(false);
  const [avatarUploading, setAvatarUploading] = useState(false);
  const [reviewsModalVisible, setReviewsModalVisible] = useState(false);

  const avatarUrl = resolveAvatar(user?.avatar_url);
  const initials  = user?.full_name?.split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase() ?? '?';

  const alive = useRef(true);
  const busy  = useRef(false);   // one load at a time
  const bkSig = useRef('');      // an unchanged answer from the server redraws nothing
  const rtSig = useRef('');
  useEffect(() => { alive.current = true; return () => { alive.current = false; }; }, []);

  const load = useCallback(async () => {
    if (busy.current) { if (alive.current) setRefreshing(false); return; }
    busy.current = true;
    try {
      const [bkRes, earnRes, ratRes] = await Promise.allSettled([
        guideApi.getBookings(),
        guideApi.getEarnings(),      // the same endpoint (and numbers) as the Earnings screen
        guideApi.getMyRatings(),
      ]);
      if (!alive.current) return;
      if (bkRes.status === 'fulfilled') {
        const list     = bkRes.value.data?.data ?? bkRes.value.data ?? [];
        const bookings = Array.isArray(list) ? list : [];
        // what the guide earns from each booking: a package's salary, or a custom tour's earning
        const earned = new Map<string, number>();
        if (earnRes.status === 'fulfilled') {
          (earnRes.value.data?.months ?? []).forEach((m: any) =>
            (m.bookings ?? []).forEach((b: any) => earned.set(String(b.id), Number(b.salary ?? b.earning ?? 0))));
        }
        const done = bookings.filter(b => b.status === 'completed').length;
        const hist = monthlyHistory(bookings, earned);
        const sig  = JSON.stringify([done, hist]);
        if (sig !== bkSig.current) { bkSig.current = sig; setCompletedTotal(done); setHistory(hist); }
      }
      if (ratRes.status === 'fulfilled') {
        const rd  = ratRes.value.data ?? null;
        const sig = JSON.stringify(rd);
        if (sig !== rtSig.current) { rtSig.current = sig; setRatingsData(rd); }
      }
    } catch {}
    finally {
      busy.current = false;
      if (alive.current) { setLoading(false); setRefreshing(false); }
    }
  }, []);
  const onRefresh = useCallback(() => { setRefreshing(true); load(); }, [load]);

  // Reload every time the screen comes back into view, so the numbers reflect tours you just completed.
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const handleProfileSaved = (updatedUser: any) => {
    updateUser(updatedUser);
  };

  const handleQuickAvatarPick = async () => {
    const asset = await pickImage();
    if (!asset) return;
    setAvatarUploading(true);
    try {
      const form = new FormData();
      form.append('avatar', { uri: asset.uri, name: asset.fileName ?? 'avatar.jpg', type: asset.mimeType ?? 'image/jpeg' } as any);
      const res = await guideApi.uploadAvatar(form);
      updateUser(res.data.user);
    } catch {
      Alert.alert('Error', 'Could not upload photo. Please try again.');
    } finally { setAvatarUploading(false); }
  };

  const handleLogout = () =>
    Alert.alert('Logout', 'Are you sure?', [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Logout', style: 'destructive', onPress: logout },
    ]);

  return (
    <>
      <ScrollView
        style={s.container}
        showsVerticalScrollIndicator={false}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={T.teal} />}
      >
        {/* ── Header (compact) ── */}
        <LinearGradient colors={['#c73e2f', '#e85d4f']} style={[s.header, { paddingTop: insets.top + 10 }]}>
          <View style={s.headerTopRow}>
            <View style={s.avatarWrap}>
              {avatarUploading ? (
                <View style={s.avatarCircle}><ActivityIndicator color={T.white} /></View>
              ) : avatarUrl ? (
                <TouchableOpacity onPress={() => setViewerVisible(true)} activeOpacity={0.85}>
                  <Image source={{ uri: avatarUrl }} style={s.avatarImg} contentFit="cover" cachePolicy="memory-disk" />
                </TouchableOpacity>
              ) : (
                <View style={s.avatarCircle}>
                  <Text style={s.avatarText}>{initials}</Text>
                </View>
              )}
              <TouchableOpacity style={s.avatarEditBtn} onPress={handleQuickAvatarPick} disabled={avatarUploading}>
                <Ionicons name="camera" size={11} color={T.white} />
              </TouchableOpacity>
            </View>

            <View style={{ flex: 1 }}>
              <Text style={s.name} numberOfLines={1}>{user?.full_name}</Text>
              <Text style={s.email} numberOfLines={1}>{user?.email}</Text>
              <View style={s.badgeRow}>
                <View style={s.roleBadge}>
                  <Ionicons name="compass-outline" size={11} color={T.white} />
                  <Text style={s.roleText}>Tour Guide</Text>
                </View>
                {ratingsData && ratingsData.total > 0 && (
                  <View style={s.ratingBadge}>
                    <Ionicons name="star" size={11} color={T.gold} />
                    <Text style={s.ratingBadgeText}>{ratingsData.avg_rating} ({ratingsData.total})</Text>
                  </View>
                )}
              </View>
            </View>
          </View>

          <View style={s.statsBar}>
            {[
              { label: 'Completed', value: completedTotal },
              { label: 'Ratings',  value: ratingsData?.total ?? 0 },
            ].map((st, i, arr) => (
              <View key={st.label} style={[s.statPill, i < arr.length - 1 && s.statPillBorder]}>
                <Text style={s.statValue} numberOfLines={1}>{st.value}</Text>
                <Text style={s.statLabel}>{st.label}</Text>
              </View>
            ))}
          </View>
        </LinearGradient>

        <View style={s.body}>

          {/* ── Ratings ── */}
          <View style={s.card}>
            <View style={s.histCardHeader}>
              <Text style={s.sectionTitle}>⭐ Feedback & Ratings</Text>
              {ratingsData && ratingsData.total > 3 && (
                <TouchableOpacity onPress={() => setReviewsModalVisible(true)}>
                  <Text style={s.histViewAll}>See All</Text>
                </TouchableOpacity>
              )}
            </View>
            {loading ? <ActivityIndicator color={T.teal} style={{ marginVertical: 16 }} /> :
             !ratingsData || ratingsData.total === 0 ? (
              <View style={s.emptyBox}>
                <Text style={{ fontSize: 32 }}>💬</Text>
                <Text style={s.emptyTitle}>No reviews yet</Text>
              </View>
            ) : (
              <>
                <View style={{ flexDirection: 'row', alignItems: 'center', marginBottom: 16, paddingBottom: 16, borderBottomWidth: 1, borderBottomColor: T.border }}>
                  <View style={{ alignItems: 'center', marginRight: 20 }}>
                    <Text style={{ fontSize: 42, fontWeight: '800', color: T.ink, lineHeight: 48 }}>{ratingsData.avg_rating}</Text>
                    <View style={{ flexDirection: 'row', gap: 2, marginVertical: 4 }}>
                      {[1,2,3,4,5].map(st => (
                        <Ionicons key={st} name="star" size={14} color={st <= Math.round(ratingsData.avg_rating) ? T.gold : '#e5e7eb'} />
                      ))}
                    </View>
                    <Text style={{ fontSize: 11, color: T.ink3 }}>{ratingsData.total} review{ratingsData.total !== 1 ? 's' : ''}</Text>
                  </View>
                  <View style={{ flex: 1 }}>
                    {[5,4,3,2,1].map(st => (
                      <StarRow key={st} rating={st} count={ratingsData.breakdown[st] ?? 0} total={ratingsData.total} />
                    ))}
                  </View>
                </View>
                {/* FIX: previously rendered EVERY review inline — for a
                    guide with many reviews, this made the card grow
                    extremely long. Now shows only the latest 3, with
                    "See All" (in the header above) opening a dedicated
                    paginated modal for the rest. */}
                {ratingsData.reviews.slice(0, 3).map(r => <ReviewCard key={r.id} item={r} />)}
              </>
            )}
          </View>

          {/* ── Activity History ── */}
          <View style={s.card}>
            <View style={s.histCardHeader}>
              <Text style={s.sectionTitle}>📊 Booking History</Text>
              <TouchableOpacity onPress={() => router.push('/(guide)/bookings/history' as any)}>
                <Text style={s.histViewAll}>View All</Text>
              </TouchableOpacity>
            </View>
            {loading ? <ActivityIndicator color={T.teal} style={{ marginVertical: 16 }} /> :
             history.length === 0 ? (
              <View style={s.emptyBox}>
                <Text style={{ fontSize: 32 }}>📭</Text>
                <Text style={s.emptyTitle}>No activity yet</Text>
              </View>
            ) : (
              history.map((item, idx) => (
                <TouchableOpacity
                  key={`${item.year}-${item.month}`}
                  style={[s.histRow, idx < history.length - 1 && s.histRowBorder]}
                  onPress={() => router.push({
                    pathname: '/(guide)/bookings/history' as any,
                    params: { month: String(item.month), year: String(item.year) },
                  })}
                  activeOpacity={0.7}
                >
                  <View style={{ flex: 1 }}>
                    <Text style={s.histMonth}>{MONTH_NAMES[(item.month ?? 1) - 1]} {item.year}</Text>
                    <Text style={s.histSub}>{item.completed_bookings}/{item.total_bookings} completed</Text>
                  </View>
                  <View style={{ alignItems: 'flex-end', gap: 4 }}>
                    <Text style={s.histEarnings}>₱{Number(item.total_earnings ?? 0).toLocaleString('en-PH', { minimumFractionDigits: item.total_earnings % 1 ? 2 : 0, maximumFractionDigits: 2 })}</Text>
                  </View>
                </TouchableOpacity>
              ))
            )}
          </View>

          {/* ── Account Settings ── */}
          <View style={s.card}>
            <Text style={[s.sectionTitle, { marginBottom: 4 }]}>⚙️ Account Settings</Text>
            {[
              { icon: 'person-outline', label: 'Edit Profile',    action: () => setEditModal(true) },
              { icon: 'key-outline',    label: 'Change Password', action: () => setCpModal(true) },
              { icon: 'wallet-outline', label: 'Salary & Earnings', action: () => router.push('/(guide)/earnings' as any) },
              { icon: 'call-outline',   label: 'Contact Us',        action: () => setContactModal(true) }, // ← NEW
            ].map((item, i, arr) => (
              <TouchableOpacity
                key={item.label}
                style={[s.menuRow, i < arr.length - 1 && s.menuRowBorder]}
                onPress={item.action}
                activeOpacity={0.75}
              >
                <View style={s.menuIconBox}>
                  <Ionicons name={item.icon as any} size={18} color={T.teal} />
                </View>
                <Text style={s.menuLabel}>{item.label}</Text>
                <Ionicons name="chevron-forward-outline" size={16} color={T.ink3} />
              </TouchableOpacity>
            ))}
          </View>

          {/* ── Logout ── */}
          <TouchableOpacity style={s.logoutBtn} onPress={handleLogout} activeOpacity={0.85}>
            <Ionicons name="log-out-outline" size={20} color={T.white} />
            <Text style={s.logoutText}>Logout</Text>
          </TouchableOpacity>

          <Text style={s.version}>Opol Tourism App · v1.0.0</Text>
          <View style={{ height: 40 }} />
        </View>
      </ScrollView>

      <ImageViewerModal uri={avatarUrl} visible={viewerVisible} onClose={() => setViewerVisible(false)} />
      <EditProfileModal visible={editModal} user={user} onClose={() => setEditModal(false)} onSaved={handleProfileSaved} />
      <ChangePasswordModal visible={cpModal} user={user} onClose={() => setCpModal(false)} />
      <GuideOwnReviewsModal visible={reviewsModalVisible} onClose={() => setReviewsModalVisible(false)} />
      <ContactModal visible={contactModal} onClose={() => setContactModal(false)} />
    </>
  );
}

const s = StyleSheet.create({
  container:      { flex: 1, backgroundColor: '#f5f0eb' },
  header:         { paddingBottom: 14, paddingHorizontal: 16 },
  headerTopRow:   { flexDirection: 'row', alignItems: 'center', gap: 12, marginBottom: 12 },
  avatarWrap:     { position: 'relative' },
  avatarCircle:   { width: 62, height: 62, borderRadius: 31, backgroundColor: 'rgba(255,255,255,0.25)', justifyContent: 'center', alignItems: 'center', borderWidth: 2, borderColor: 'rgba(255,255,255,0.5)' },
  avatarImg:      { width: 62, height: 62, borderRadius: 31, borderWidth: 2, borderColor: 'rgba(255,255,255,0.5)' },
  avatarText:     { fontSize: 22, fontWeight: '800', color: T.white },
  avatarEditBtn:  { position: 'absolute', bottom: -2, right: -2, width: 22, height: 22, borderRadius: 11, backgroundColor: T.coral, justifyContent: 'center', alignItems: 'center', borderWidth: 2, borderColor: T.white },
  name:           { fontSize: 17, fontWeight: '800', color: T.white },
  email:          { color: 'rgba(255,255,255,0.75)', fontSize: 12, marginTop: 1 },
  badgeRow:       { flexDirection: 'row', gap: 6, marginTop: 6 },
  ratingBadge:    { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(255,255,255,0.18)', borderRadius: 999, paddingHorizontal: 9, paddingVertical: 3 },
  ratingBadgeText:{ color: T.white, fontSize: 11, fontWeight: '700' },
  roleBadge:      { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(255,255,255,0.25)', borderRadius: 999, paddingHorizontal: 9, paddingVertical: 3 },
  roleText:       { color: T.white, fontSize: 11, fontWeight: '700' },
  statsBar:       { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.12)', borderRadius: 12, padding: 8 },
  statPill:       { flex: 1, alignItems: 'center', gap: 2 },
  statPillBorder: { borderRightWidth: 1, borderRightColor: 'rgba(255,255,255,0.25)' },
  statValue:      { fontSize: 15, fontWeight: '800', color: T.white },
  statLabel:      { fontSize: 9, color: 'rgba(255,255,255,0.65)' },
  body:           { padding: 16 },
  card:           { backgroundColor: T.white, borderRadius: 16, padding: 14, marginBottom: 16, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 8, elevation: 3 },
  sectionTitle:   { fontWeight: '700', fontSize: 14, color: T.ink, marginBottom: 2 },
  histCardHeader: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 4 },
  histViewAll:    { fontSize: 12, fontWeight: '700', color: T.teal },
  statCard:       { flex: 1, backgroundColor: '#f8fafc', borderRadius: 12, padding: 10, alignItems: 'center' },
  statCardValue:  { fontSize: 15, fontWeight: '800', textAlign: 'center' },
  statCardLabel:  { fontSize: 10, color: T.ink3, textAlign: 'center', marginTop: 3, lineHeight: 14 },
  histRow:        { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 10 },
  histRowBorder:  { borderBottomWidth: 1, borderBottomColor: T.border },
  histMonth:      { fontWeight: '700', fontSize: FONTS.sizes.sm, color: T.ink },
  histSub:        { color: T.ink3, fontSize: FONTS.sizes.xs, marginTop: 2 },
  histEarnings:   { fontWeight: '800', fontSize: FONTS.sizes.md, color: T.teal },
  histBadge:      { borderRadius: 999, paddingHorizontal: 8, paddingVertical: 3 },
  histBadgeTxt:   { fontWeight: '700', fontSize: FONTS.sizes.xs },
  emptyBox:       { alignItems: 'center', paddingVertical: 24, gap: 6 },
  emptyTitle:     { color: T.ink3, fontSize: FONTS.sizes.sm },
  menuRow:        { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 13 },
  menuRowBorder:  { borderBottomWidth: 1, borderBottomColor: T.border },
  menuIconBox:    { width: 36, height: 36, borderRadius: 10, backgroundColor: T.teal + '18', justifyContent: 'center', alignItems: 'center' },
  menuLabel:      { flex: 1, fontSize: 14, color: T.ink },
  logoutBtn:      { backgroundColor: T.coral, borderRadius: 14, padding: 14, flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: 8, marginBottom: 8 },
  logoutText:     { color: T.white, fontWeight: '700', fontSize: 15 },
  version:        { textAlign: 'center', color: T.ink3, fontSize: 10, marginTop: 4 },
});