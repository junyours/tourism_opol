import React, { useEffect, useState, useCallback, useMemo, useRef } from 'react';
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
import PasswordStrength, { isPasswordValid } from '../../src/components/PasswordStrength';
import ContactModal from '../../src/components/ContactModal'; // ← NEW
import { useAuthStore } from '../../src/stores/authStore';
import { providerApi } from '../../src/services/providerApi';
import { authApi, BASE_URL } from '../../src/services/api';
import dayjs from 'dayjs';
import relativeTime from 'dayjs/plugin/relativeTime';

dayjs.extend(relativeTime);

const { width: SW, height: SH } = Dimensions.get('window');
const SERVER = BASE_URL.replace(/\/api\/?$/, '');

const T = {
  coral:     '#e85d4f',
  coralDark: '#c73e2f',
  teal:      '#e85d4f',
  ok:        '#2d6a4f',
  ink:       '#2d1f1c',
  ink2:      '#5c4038',
  ink3:      '#9b7b6e',
  sand:      '#f0ebe0',
  border:    '#f0e4dc',
  success:   '#0e9f6e',
  white:     '#ffffff',
  warmWhite: '#fefcf8',
  danger:    '#ef4444',
  gold:      '#f59e0b',
  purple:    '#6366f1',
};

// Real, current status vocabulary — matches ProviderApiController /
// ProviderBookingsScreen.tsx / ServiceOnlyBookingController exactly.
// This screen previously used an even older 'confirmed'/'cancelled'
// vocabulary that predates even the 'accepted'/'approved' mismatch
// fixed elsewhere this session — every real booking would have shown
// the wrong color here.
const STATUS_COLORS: Record<string, string> = {
  pending:        T.gold,
  approved:       T.ok,
  rejected:       T.danger,
  completed:      T.purple,
  paid:           T.success,
  partially_paid: T.success,
};

// Transportation services are priced by base_fare + price_per_km, not
// a flat exact price — price_min/price_max no longer exist on the
// backend at all (removed in favor of a single exact `price` field).
function formatServicePrice(item: any): string {
  if (item.base_fare != null || item.price_per_km != null) {
    const base = item.base_fare != null ? `₱${item.base_fare}` : '—';
    const perKm = item.price_per_km != null ? ` + ₱${item.price_per_km}/km` : '';
    return `${base}${perKm}`;
  }
  return `₱${item.price ?? '0'}`;
}

function resolveAvatar(url?: string | null): string | null {
  if (!url) return null;
  if (url.startsWith('http')) return url;
  return `${SERVER}${url.startsWith('/') ? '' : '/'}${url}`;
}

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
function ImageViewerModal({ uri, visible, onClose }: {
  uri: string | null; visible: boolean; onClose: () => void;
}) {
  if (!uri) return null;
  return (
    <Modal visible={visible} transparent animationType="fade" onRequestClose={onClose}>
      <View style={iv.overlay}>
        <TouchableOpacity style={iv.closeBtn} onPress={onClose}>
          <Ionicons name="close-circle" size={36} color={T.white} />
        </TouchableOpacity>
        <Image source={{ uri }} style={iv.image} contentFit="contain" cachePolicy="memory-disk" />
      </View>
    </Modal>
  );
}
const iv = StyleSheet.create({
  overlay:  { flex: 1, backgroundColor: 'rgba(0,0,0,0.92)', justifyContent: 'center', alignItems: 'center' },
  closeBtn: { position: 'absolute', top: 52, right: 20, zIndex: 10 },
  image:    { width: SW, height: SH * 0.75 },
});

// ── Change Password Modal ─────────────────────────────────────
type CPStep = 'method' | 'current' | 'otp' | 'newpass' | 'done';

function ChangePasswordModal({ visible, user, onClose }: {
  visible: boolean; user: any; onClose: () => void;
}) {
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
    if (!currentPass.trim()) { Alert.alert('Required', 'Enter your current password.'); return; }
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
    const code = otp.join('');
    if (code.length < 6) { Alert.alert('Incomplete', 'Enter the complete 6-digit OTP.'); return; }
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
    if (!newPass || !confirmPass) { Alert.alert('Required', 'Fill in all fields.'); return; }
    if (!isPasswordValid(newPass)) { Alert.alert('Weak Password', 'Use at least 8 characters with a capital letter, a number and a special character.'); return; }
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
          {loading && method === 'otp'
            ? <ActivityIndicator size="small" color={T.coral} />
            : <Ionicons name="chevron-forward" size={18} color={T.ink3} />}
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
          <TextInput style={[cp.input, { flex: 1 }]} placeholder="Your current password"
            placeholderTextColor={T.ink3} value={currentPass} onChangeText={setCurrentPass}
            secureTextEntry={!showCurrent} autoCapitalize="none" returnKeyType="done"
            onSubmitEditing={handleVerifyCurrent} />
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
          {canResend
            ? <TouchableOpacity onPress={handleResendOtp} disabled={resending}>
                {resending ? <ActivityIndicator size="small" color={T.coral} /> : <Text style={cp.resendLink}>Resend OTP</Text>}
              </TouchableOpacity>
            : <Text style={cp.countdown}>Resend in {countdown}s</Text>}
        </View>
      </View>
    );

    if (step === 'newpass') return (
      <View>
        <Text style={cp.sectionLabel}>Create New Password</Text>
        <Text style={cp.fieldLabel}>New Password</Text>
        <View style={cp.inputRow}>
          <Ionicons name="lock-closed-outline" size={16} color={T.ink3} style={{ marginRight: 8 }} />
          <TextInput style={[cp.input, { flex: 1 }]} placeholder="Create a strong password"
            placeholderTextColor={T.ink3} value={newPass} onChangeText={setNewPass}
            secureTextEntry={!showNew} autoCapitalize="none" returnKeyType="next" />
          <TouchableOpacity onPress={() => setShowNew(p => !p)}>
            <Ionicons name={showNew ? 'eye-off-outline' : 'eye-outline'} size={16} color={T.ink3} />
          </TouchableOpacity>
        </View>
        <PasswordStrength password={newPass} />
        <Text style={[cp.fieldLabel, { marginTop: 12 }]}>Confirm Password</Text>
        <View style={cp.inputRow}>
          <Ionicons name="lock-closed-outline" size={16} color={T.ink3} style={{ marginRight: 8 }} />
          <TextInput style={[cp.input, { flex: 1 }]} placeholder="Re-enter new password"
            placeholderTextColor={T.ink3} value={confirmPass} onChangeText={setConfirmPass}
            secureTextEntry={!showConf} autoCapitalize="none" returnKeyType="done"
            onSubmitEditing={handleSavePassword} />
          <TouchableOpacity onPress={() => setShowConf(p => !p)}>
            <Ionicons name={showConf ? 'eye-off-outline' : 'eye-outline'} size={16} color={T.ink3} />
          </TouchableOpacity>
        </View>
        {confirmPass.length > 0 && (
          <View style={cp.matchRow}>
            <Ionicons name={newPass === confirmPass ? 'checkmark-circle' : 'close-circle'} size={16}
              color={newPass === confirmPass ? T.ok : T.coral} />
            <Text style={[cp.matchText, { color: newPass === confirmPass ? T.ok : T.coral }]}>
              {newPass === confirmPass ? 'Passwords match' : 'Passwords do not match'}
            </Text>
          </View>
        )}
        <TouchableOpacity style={[cp.btn, { marginTop: 20 }, loading && { opacity: 0.6 }]}
          onPress={handleSavePassword} disabled={loading} activeOpacity={0.85}>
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
                      <TouchableOpacity onPress={() => setStep(
                        step === 'otp' || step === 'current' ? 'method'
                        : step === 'newpass' ? (method === 'otp' ? 'otp' : 'current')
                        : 'method'
                      )}>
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
  }, [visible, user]);

  const handlePickAvatar = async () => {
    const asset = await pickImage();
    if (!asset) return;
    setAvatarUri(asset.uri); setAvatarAsset(asset);
  };

  const handleSave = async () => {
    if (!fullName.trim()) { Alert.alert('Required', 'Full name cannot be empty.'); return; }
    setSaving(true);
    try {
      let updatedUser: any = null;
      if (avatarAsset) {
        setUploadingAvatar(true);
        const form = new FormData();
        form.append('avatar', { uri: avatarAsset.uri, name: avatarAsset.fileName ?? 'avatar.jpg', type: avatarAsset.mimeType ?? 'image/jpeg' } as any);
        const avatarRes = await providerApi.uploadAvatar(form);
        updatedUser = avatarRes.data.user;
        setUploadingAvatar(false);
      }
      const profileRes = await providerApi.updateProfile({ full_name: fullName.trim(), phone: phone.trim(), bio: bio.trim() });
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
                        ? <Image source={{ uri: avatarUri }} style={em.avatarImg} contentFit="cover" />
                        : <LinearGradient colors={[T.coralDark, T.coral]} style={em.avatarFallback}>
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
                    <TextInput style={[em.input, { minHeight: 90, paddingVertical: 0 }]}
                      value={bio} onChangeText={setBio}
                      placeholder="Tell customers about your services..."
                      placeholderTextColor={T.ink3}
                      multiline numberOfLines={4} maxLength={500} textAlignVertical="top" />
                  </View>
                  <Text style={{ fontSize: 11, color: T.ink3, textAlign: 'right', marginTop: 4 }}>{bio.length}/500</Text>

                  <TouchableOpacity style={[em.saveBtn, saving && { opacity: 0.6 }]}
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

// ── Main Provider Profile Screen ──────────────────────────────
export default function ProviderProfileScreen() {
  const insets                       = useSafeAreaInsets();
  const router                       = useRouter();
  const { user, logout, updateUser } = useAuthStore();

  const [stats,           setStats]           = useState<any>(null);
  const [services,        setServices]        = useState<any[]>([]);
  const [bookings,        setBookings]        = useState<any[]>([]);
  const [loading,         setLoading]         = useState(true);
  const [refreshing,      setRefreshing]      = useState(false);
  const [editModal,       setEditModal]       = useState(false);
  const [cpModal,         setCpModal]         = useState(false);
  const [contactModal,    setContactModal]    = useState(false); // ← NEW
  const [avatarUploading, setAvatarUploading] = useState(false);
  const [viewerVisible,   setViewerVisible]   = useState(false);

  const avatarUrl = resolveAvatar(user?.avatar_url);
  const initials  = user?.full_name?.split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase() ?? '?';

  const loadedOnce = useRef(false);   // spinner only on the first load; coming back to the tab refreshes silently
  const loadSeq    = useRef(0);
  const alive      = useRef(true);
  useEffect(() => { alive.current = true; return () => { alive.current = false; }; }, []);

  const load = useCallback(async () => {
    const seq = ++loadSeq.current;
    try {
      const [statsRes, servicesRes, bookingsRes] = await Promise.allSettled([
        providerApi.getStats(),
        providerApi.getMyServices(),
        providerApi.getMyBookings(),
      ]);
      if (!alive.current || seq !== loadSeq.current) return;
      if (statsRes.status === 'fulfilled')    setStats(statsRes.value.data);
      if (servicesRes.status === 'fulfilled') {
        const sv = servicesRes.value.data?.data ?? servicesRes.value.data ?? [];
        setServices(Array.isArray(sv) ? sv : []);
      }
      // FIX: ProviderApiController::myBookings() returns { data: [...] },
      // not a bare array — this previously read bookingsRes.value.data
      // directly, which set `bookings` state to an object instead of an
      // array, causing bookings.slice() to crash. Same defensive
      // ?? fallback pattern as the services line just above, in case
      // the shape is ever a bare array instead.
      if (bookingsRes.status === 'fulfilled') {
        const bk = bookingsRes.value.data?.data ?? bookingsRes.value.data ?? [];
        setBookings(Array.isArray(bk) ? bk : []);
      }
      loadedOnce.current = true;
    } catch {}
    finally {
      if (alive.current && seq === loadSeq.current) { setLoading(false); setRefreshing(false); }
    }
  }, []);

  useFocusEffect(useCallback(() => { load(); }, [load]));

  const handleProfileSaved = (updatedUser: any) => { updateUser(updatedUser); };

  const handleQuickAvatarPick = async () => {
    const asset = await pickImage();
    if (!asset) return;
    setAvatarUploading(true);
    try {
      const form = new FormData();
      form.append('avatar', { uri: asset.uri, name: asset.fileName ?? 'avatar.jpg', type: asset.mimeType ?? 'image/jpeg' } as any);
      const res = await providerApi.uploadAvatar(form);
      updateUser(res.data.user);
    } catch {
      Alert.alert('Error', 'Could not upload photo. Please try again.');
    } finally { setAvatarUploading(false); }
  };

  const handleLogout = () =>
    Alert.alert('Logout', 'Are you sure you want to log out?', [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Logout', style: 'destructive', onPress: logout },
    ]);

  if (loading) return (
    <View style={p.center}><ActivityIndicator size="large" color={T.teal} /></View>
  );

  // (these two are computed after the early return below, so they are plain slices — cheap, 3 rows)
  const recentServices = services.slice(0, 3);
  const recentBookings = bookings.slice(0, 3);

  return (
    <>
      <ScrollView
        style={p.container}
        showsVerticalScrollIndicator={false}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={T.teal} />}
      >
        {/* ── Header — same as tourist profile ── */}
        <LinearGradient colors={[T.coralDark, T.coral]} style={[p.header, { paddingTop: insets.top + 12 }]}>
          <View style={p.avatarWrap}>
            {avatarUploading ? (
              <View style={p.avatarCircle}><ActivityIndicator color={T.white} /></View>
            ) : avatarUrl ? (
              <TouchableOpacity onPress={() => setViewerVisible(true)} activeOpacity={0.85}>
                <Image source={{ uri: avatarUrl }} style={p.avatarImg} contentFit="cover" cachePolicy="memory-disk" />
              </TouchableOpacity>
            ) : (
              <View style={p.avatarCircle}>
                <Text style={p.avatarText}>{initials}</Text>
              </View>
            )}
            <TouchableOpacity style={p.avatarEditBtn} onPress={handleQuickAvatarPick} disabled={avatarUploading}>
              <Ionicons name="camera" size={12} color={T.white} />
            </TouchableOpacity>
          </View>

          <Text style={p.name}>{user?.full_name}</Text>
          <Text style={p.email}>{user?.email}</Text>
          {user?.phone ? <Text style={p.phone}>{user.phone}</Text> : null}
          {user?.bio   ? <Text style={p.bio}>{user.bio}</Text>     : null}

          <View style={p.roleBadge}>
            <Ionicons name="storefront-outline" size={13} color={T.white} />
            <Text style={p.roleText}>Local Provider</Text>
          </View>

          {/* Stats bar — mirrors tourist profile */}
          <View style={p.statsBar}>
            {[
              { label: 'Services', value: stats?.services   ?? services.length },
              { label: 'Bookings', value: stats?.bookings   ?? bookings.length },
              { label: 'Active',   value: stats?.approved   ?? services.filter(s => s.is_active).length },
            ].map((st, i) => (
              <View key={st.label} style={[p.statPill, i < 2 && p.statPillBorder]}>
                <Text style={p.statValue}>{st.value}</Text>
                <Text style={p.statLabel}>{st.label}</Text>
              </View>
            ))}
          </View>
        </LinearGradient>

        <View style={p.body}>

          {/* ── My Services ── */}
          <View style={p.card}>
            <View style={p.rowBetween}>
              <Text style={p.sectionTitle}>🛎️ My Services</Text>
              <TouchableOpacity onPress={() => router.push('/(provider)/listings' as any)}>
                <Text style={p.seeAll}>See All</Text>
              </TouchableOpacity>
            </View>

            {services.length === 0 ? (
              <View style={p.emptyBox}>
                <Text style={{ fontSize: 36 }}>🛍️</Text>
                <Text style={p.emptyTitle}>No services yet</Text>
                <Text style={p.emptySub}>Add your first service to get discovered by tourists!</Text>
                <TouchableOpacity style={p.exploreBtn}
                  onPress={() => router.push('/(provider)/listings/add-service' as any)}
                  activeOpacity={0.85}>
                  <Text style={p.exploreBtnTxt}>Add Service</Text>
                </TouchableOpacity>
              </View>
            ) : (
              recentServices.map((item, i) => {
                const imgUrl = item.image_url ? resolveAvatar(item.image_url) : null;
                return (
                  <TouchableOpacity
                    key={item.id}
                    style={[p.itemRow, i < recentServices.length - 1 && p.itemBorder]}
                    onPress={() => router.push({ pathname: '/(provider)/listings/edit-service', params: { id: item.id } } as any)}
                    activeOpacity={0.82}
                  >
                    <View style={p.imgWrap}>
                      {imgUrl
                        ? <Image source={{ uri: imgUrl }} style={p.img} contentFit="cover" cachePolicy="memory-disk" recyclingKey={String(item.id)} />
                        : <LinearGradient colors={[T.coralDark, T.coral]} style={p.imgFallback}>
                            <Text style={{ fontSize: 20 }}>🛎️</Text>
                          </LinearGradient>}
                    </View>
                    <View style={{ flex: 1 }}>
                      <Text style={p.itemName} numberOfLines={1}>{item.name}</Text>
                      <View style={p.metaRow}>
                        <Ionicons name="pricetag-outline" size={11} color={T.ink3} />
                        <Text style={p.metaTxt}>
                          {formatServicePrice(item)}
                          {item.base_fare == null && item.price_per_km == null && item.unit ? ` / ${item.unit}` : ''}
                        </Text>
                      </View>
                      {item.category ? (
                        <View style={p.metaRow}>
                          <Ionicons name="grid-outline" size={11} color={T.ink3} />
                          <Text style={p.metaTxt}>{item.category}</Text>
                        </View>
                      ) : null}
                    </View>
                    <View style={[p.statusBadge, { backgroundColor: item.is_active ? T.success + '18' : T.danger + '12' }]}>
                      <Ionicons name={item.is_active ? 'checkmark-circle' : 'pause-circle'} size={14}
                        color={item.is_active ? T.success : T.danger} />
                      <Text style={[p.statusTxt, { color: item.is_active ? T.success : T.danger }]}>
                        {item.is_active ? 'Active' : 'Inactive'}
                      </Text>
                    </View>
                  </TouchableOpacity>
                );
              })
            )}
          </View>

          {/* ── Recent Bookings ── */}
          {bookings.length > 0 && (
            <View style={p.card}>
              <View style={p.rowBetween}>
                <Text style={p.sectionTitle}>📋 Recent Bookings</Text>
                <TouchableOpacity onPress={() => router.push('/(provider)/bookings' as any)}>
                  <Text style={p.seeAll}>See All</Text>
                </TouchableOpacity>
              </View>
              {recentBookings.map((item, i) => {
                const statusColor = STATUS_COLORS[item.status] ?? T.gold;
                const initials = (item.tourist_name ?? 'T').charAt(0).toUpperCase();
                return (
                  <View key={item.id} style={[p.itemRow, i < recentBookings.length - 1 && p.itemBorder]}>
                    <View style={[p.avatarCircle, { width: 44, height: 44, borderRadius: 22, backgroundColor: T.coral + '20' }]}>
                      <Text style={{ fontSize: 14, fontWeight: '700', color: T.coral }}>{initials}</Text>
                    </View>
                    <View style={{ flex: 1 }}>
                      <Text style={p.itemName}>{item.tourist_name ?? 'Tourist'}</Text>
                      <Text style={p.metaTxt}>{dayjs(item.created_at).fromNow()}</Text>
                    </View>
                    <View style={[p.statusBadge, { backgroundColor: statusColor + '20' }]}>
                      <Text style={[p.statusTxt, { color: statusColor }]}>
                        {(item.status ?? 'pending').replace('_', ' ').toUpperCase()}
                      </Text>
                    </View>
                  </View>
                );
              })}
            </View>
          )}

          {/* ── Account Settings — same as tourist profile ── */}
          <View style={p.card}>
            <Text style={[p.sectionTitle, { marginBottom: 4 }]}>⚙️ Account Settings</Text>
            {[
              { icon: 'person-outline',   label: 'Edit Profile',    action: () => setEditModal(true) },
              { icon: 'key-outline',      label: 'Change Password', action: () => setCpModal(true) },
              { icon: 'calendar-outline', label: 'Availability',    action: () => router.push('/(provider)/availability' as any) },
              { icon: 'wallet-outline',   label: 'Earnings',        action: () => router.push('/(provider)/earnings' as any) },
              { icon: 'call-outline',     label: 'Contact Us',      action: () => setContactModal(true) }, // ← NEW
            ].map((item, i, arr) => (
              <TouchableOpacity
                key={item.label}
                style={[p.menuRow, i < arr.length - 1 && p.menuRowBorder]}
                onPress={item.action}
                activeOpacity={0.75}
              >
                <View style={p.menuIconBox}>
                  <Ionicons name={item.icon as any} size={18} color={T.teal} />
                </View>
                <Text style={p.menuLabel}>{item.label}</Text>
                <Ionicons name="chevron-forward-outline" size={16} color={T.ink3} />
              </TouchableOpacity>
            ))}
          </View>

          {/* ── Logout ── */}
          <TouchableOpacity style={p.logoutBtn} onPress={handleLogout} activeOpacity={0.85}>
            <Ionicons name="log-out-outline" size={20} color={T.white} />
            <Text style={p.logoutText}>Logout</Text>
          </TouchableOpacity>

          <Text style={p.version}>Opol Tourism App · v1.0.0</Text>
          <View style={{ height: 40 }} />
        </View>
      </ScrollView>

      <ImageViewerModal uri={avatarUrl} visible={viewerVisible} onClose={() => setViewerVisible(false)} />
      <EditProfileModal visible={editModal} user={user} onClose={() => setEditModal(false)} onSaved={handleProfileSaved} />
      <ChangePasswordModal visible={cpModal} user={user} onClose={() => setCpModal(false)} />
      <ContactModal visible={contactModal} onClose={() => setContactModal(false)} />
    </>
  );
}

const p = StyleSheet.create({
  container:      { flex: 1, backgroundColor: '#f5f0eb' },
  center:         { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:         { alignItems: 'center', paddingBottom: 20, paddingHorizontal: 20 },
  avatarWrap:     { position: 'relative', marginBottom: 10 },
  avatarCircle:   { width: 90, height: 90, borderRadius: 45, backgroundColor: 'rgba(255,255,255,0.25)', justifyContent: 'center', alignItems: 'center', borderWidth: 3, borderColor: 'rgba(255,255,255,0.5)' },
  avatarImg:      { width: 90, height: 90, borderRadius: 45, borderWidth: 3, borderColor: 'rgba(255,255,255,0.5)' },
  avatarText:     { fontSize: 32, fontWeight: '800', color: T.white },
  avatarEditBtn:  { position: 'absolute', bottom: 0, right: 0, width: 26, height: 26, borderRadius: 13, backgroundColor: T.coral, justifyContent: 'center', alignItems: 'center', borderWidth: 2, borderColor: T.white },
  name:           { fontSize: 22, fontWeight: '800', color: T.white, marginBottom: 2 },
  email:          { color: 'rgba(255,255,255,0.8)', fontSize: 13 },
  phone:          { color: 'rgba(255,255,255,0.75)', fontSize: 12, marginTop: 2 },
  bio:            { color: 'rgba(255,255,255,0.7)', fontSize: 12, marginTop: 4, textAlign: 'center', paddingHorizontal: 20, lineHeight: 18 },
  roleBadge:      { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(255,255,255,0.22)', borderRadius: 999, paddingHorizontal: 14, paddingVertical: 5, marginTop: 10, marginBottom: 14 },
  roleText:       { color: T.white, fontSize: 12, fontWeight: '700' },
  statsBar:       { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.12)', borderRadius: 14, padding: 10, width: '100%' },
  statPill:       { flex: 1, alignItems: 'center', gap: 2 },
  statPillBorder: { borderRightWidth: 1, borderRightColor: 'rgba(255,255,255,0.25)' },
  statValue:      { fontSize: 18, fontWeight: '800', color: T.white },
  statLabel:      { fontSize: 10, color: 'rgba(255,255,255,0.65)' },
  body:           { padding: 16 },
  card:           { backgroundColor: T.white, borderRadius: 16, padding: 14, marginBottom: 16, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 8, elevation: 3 },
  rowBetween:     { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 10 },
  sectionTitle:   { fontWeight: '700', fontSize: 14, color: T.ink },
  seeAll:         { color: T.coral, fontSize: 13, fontWeight: '600' },
  emptyBox:       { alignItems: 'center', paddingVertical: 24, gap: 6 },
  emptyTitle:     { fontWeight: '700', fontSize: 14, color: T.ink },
  emptySub:       { color: T.ink3, fontSize: 12, textAlign: 'center' },
  exploreBtn:     { marginTop: 6, backgroundColor: T.teal, borderRadius: 999, paddingHorizontal: 20, paddingVertical: 8 },
  exploreBtnTxt:  { color: T.white, fontWeight: '700', fontSize: 13 },
  itemRow:        { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 10 },
  itemBorder:     { borderBottomWidth: 1, borderBottomColor: T.border },
  imgWrap:        { width: 52, height: 52, borderRadius: 10, overflow: 'hidden', backgroundColor: T.sand },
  img:            { width: 52, height: 52 },
  imgFallback:    { width: 52, height: 52, justifyContent: 'center', alignItems: 'center' },
  itemName:       { fontWeight: '700', fontSize: 13, color: T.ink },
  metaRow:        { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 2 },
  metaTxt:        { fontSize: 11, color: T.ink3 },
  statusBadge:    { flexDirection: 'row', alignItems: 'center', gap: 3, borderRadius: 999, paddingHorizontal: 8, paddingVertical: 4 },
  statusTxt:      { fontSize: 10, fontWeight: '700' },
  menuRow:        { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 13 },
  menuRowBorder:  { borderBottomWidth: 1, borderBottomColor: T.border },
  menuIconBox:    { width: 36, height: 36, borderRadius: 10, backgroundColor: T.teal + '18', justifyContent: 'center', alignItems: 'center' },
  menuLabel:      { flex: 1, fontSize: 14, color: T.ink },
  logoutBtn:      { backgroundColor: T.coral, borderRadius: 14, padding: 14, flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: 8, marginBottom: 8 },
  logoutText:     { color: T.white, fontWeight: '700', fontSize: 15 },
  version:        { textAlign: 'center', color: T.ink3, fontSize: 10, marginTop: 4 },
});