import React, { useEffect, useState, useCallback, useRef } from 'react';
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
import { profileApi, authApi, BASE_URL } from '../../../services/api';
import FootprintDetailModal from '../../../components/FootprintDetailModal';
import ContactModal from '../../../components/ContactModal'; // ← NEW
import PasswordStrength, { isPasswordValid } from '../../../components/PasswordStrength';
import dayjs from 'dayjs';
import relativeTime from 'dayjs/plugin/relativeTime';
import { COLORS } from '../../../constants/theme'; // ← import your theme

dayjs.extend(relativeTime);

const { width: SW, height: SH } = Dimensions.get('window');

// ── derive base server URL from BASE_URL (strips /api suffix) ─
const SERVER = BASE_URL.replace(/\/api\/?$/, '');

// ── resolve avatar_url to a full http URL ─────────────────────
function resolveAvatar(url?: string | null): string | null {
  if (!url) return null;
  if (url.startsWith('http')) return url;
  return `${SERVER}${url.startsWith('/') ? '' : '/'}${url}`;
}

const CHECK_IN_ICON: Record<string, string> = {
  qr:     'qr-code-outline',
  manual: 'hand-left-outline',
};

// ── Star Rating ───────────────────────────────────────────────
function StarRating({ rating, size = 14 }: { rating: number; size?: number }) {
  return (
    <View style={{ flexDirection: 'row', gap: 2 }}>
      {[1, 2, 3, 4, 5].map(s => (
        <Ionicons
          key={s}
          name={rating >= s ? 'star' : rating >= s - 0.5 ? 'star-half' : 'star-outline'}
          size={size}
          color={COLORS.warning}
        />
      ))}
    </View>
  );
}

// ── Full-screen Image Viewer ──────────────────────────────────
function ImageViewerModal({ uri, visible, onClose }: { uri: string | null; visible: boolean; onClose: () => void }) {
  if (!uri) return null;
  return (
    <Modal visible={visible} transparent animationType="fade" onRequestClose={onClose}>
      <View style={iv.overlay}>
        <TouchableOpacity style={iv.closeBtn} onPress={onClose}>
          <Ionicons name="close-circle" size={36} color={COLORS.white} />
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

// ── Change Password Modal ─────────────────────────────────────
type CPStep = 'method' | 'current' | 'otp' | 'newpass' | 'done';

function ChangePasswordModal({
  visible, user, onClose,
}: {
  visible: boolean;
  user: any;
  onClose: () => void;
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
        setStep('otp');
        setCountdown(60); setCanResend(false);
      } catch (err: any) {
        Alert.alert('Error', err?.response?.data?.message ?? 'Failed to send OTP.');
      } finally {
        setLoading(false);
      }
    } else {
      setStep('current');
    }
  };

  const handleVerifyCurrent = async () => {
    if (!currentPass.trim()) { Alert.alert('Required', 'Please enter your current password.'); return; }
    setLoading(true);
    try {
      await authApi.login({ email: user.email, password: currentPass });
      setStep('newpass');
    } catch {
      Alert.alert('Incorrect Password', 'Your current password is incorrect.');
    } finally {
      setLoading(false);
    }
  };

  const handleOtpChange = (val: string, idx: number) => {
    const clean = val.replace(/[^0-9]/g, '');
    const next  = [...otp]; next[idx] = clean; setOtp(next);
    if (clean && idx < 5) otpInputs.current[idx + 1]?.focus();
  };

  const handleOtpKeyPress = (e: any, idx: number) => {
    if (e.nativeEvent.key === 'Backspace' && !otp[idx] && idx > 0) otpInputs.current[idx - 1]?.focus();
  };

  const handleVerifyOtp = async () => {
    const code = otp.join('');
    if (code.length < 6) { Alert.alert('Incomplete', 'Please enter the complete 6-digit OTP.'); return; }
    setLoading(true);
    try {
      await authApi.verifyOtp({ email: user.email, otp: code });
      setStep('newpass');
    } catch (err: any) {
      Alert.alert('Invalid OTP', err?.response?.data?.message ?? 'Invalid or expired OTP.');
      setOtp(['', '', '', '', '', '']);
      otpInputs.current[0]?.focus();
    } finally {
      setLoading(false);
    }
  };

  const handleResendOtp = async () => {
    if (!canResend) return;
    setResending(true);
    try {
      await authApi.sendOtp({ email: user.email });
      setCanResend(false); setCountdown(60);
      setOtp(['', '', '', '', '', '']);
      otpInputs.current[0]?.focus();
      Alert.alert('OTP Sent', 'A new OTP has been sent to your email.');
    } catch (err: any) {
      Alert.alert('Error', err?.response?.data?.message ?? 'Failed to resend OTP.');
    } finally {
      setResending(false);
    }
  };

  const handleSavePassword = async () => {
    if (!newPass || !confirmPass) { Alert.alert('Required', 'Please fill in all fields.'); return; }
    if (!isPasswordValid(newPass)) { Alert.alert('Weak Password', 'Your password needs at least 8 characters, one capital letter, one number and one special character.'); return; }
    if (newPass !== confirmPass)   { Alert.alert('Mismatch', 'Passwords do not match.'); return; }
    setLoading(true);
    try {
      if (method === 'otp') {
        await authApi.changePasswordWithOtp({
          email: user.email, otp: otp.join(''),
          password: newPass, password_confirmation: confirmPass,
        });
      } else {
        await authApi.changePasswordWithCurrent({
          current_password: currentPass,
          password: newPass, password_confirmation: confirmPass,
        });
      }
      setStep('done');
    } catch (err: any) {
      Alert.alert('Error', err?.response?.data?.message ?? 'Could not change password.');
    } finally {
      setLoading(false);
    }
  };

  const renderContent = () => {
    if (step === 'method') return (
      <View>
        <Text style={cp.sectionLabel}>How would you like to verify?</Text>
        <TouchableOpacity style={cp.methodCard} onPress={() => handleSelectMethod('otp')} disabled={loading} activeOpacity={0.85}>
          <View style={[cp.methodIcon, { backgroundColor: COLORS.primary + '18' }]}>
            <Ionicons name="mail-outline" size={22} color={COLORS.primary} />
          </View>
          <View style={{ flex: 1 }}>
            <Text style={cp.methodTitle}>Send OTP to Email</Text>
            <Text style={cp.methodSub}>We'll send a 6-digit code to{'\n'}{user?.email}</Text>
          </View>
          {loading && method === 'otp'
            ? <ActivityIndicator size="small" color={COLORS.primary} />
            : <Ionicons name="chevron-forward" size={18} color={COLORS.textMuted} />}
        </TouchableOpacity>
        <TouchableOpacity style={cp.methodCard} onPress={() => handleSelectMethod('current')} disabled={loading} activeOpacity={0.85}>
          <View style={[cp.methodIcon, { backgroundColor: COLORS.secondary + '18' }]}>
            <Ionicons name="lock-closed-outline" size={22} color={COLORS.secondary} />
          </View>
          <View style={{ flex: 1 }}>
            <Text style={cp.methodTitle}>Use Current Password</Text>
            <Text style={cp.methodSub}>Verify with your existing password</Text>
          </View>
          <Ionicons name="chevron-forward" size={18} color={COLORS.textMuted} />
        </TouchableOpacity>
      </View>
    );

    if (step === 'current') return (
      <View>
        <Text style={cp.sectionLabel}>Enter Current Password</Text>
        <View style={cp.inputRow}>
          <Ionicons name="lock-closed-outline" size={16} color={COLORS.textMuted} style={{ marginRight: 8 }} />
          <TextInput style={[cp.input, { flex: 1 }]} placeholder="Your current password" placeholderTextColor={COLORS.textMuted}
            value={currentPass} onChangeText={setCurrentPass} secureTextEntry={!showCurrent}
            autoCapitalize="none" returnKeyType="done" onSubmitEditing={handleVerifyCurrent} />
          <TouchableOpacity onPress={() => setShowCurrent(p => !p)}>
            <Ionicons name={showCurrent ? 'eye-off-outline' : 'eye-outline'} size={16} color={COLORS.textMuted} />
          </TouchableOpacity>
        </View>
        <TouchableOpacity style={[cp.btn, loading && { opacity: 0.6 }]} onPress={handleVerifyCurrent} disabled={loading} activeOpacity={0.85}>
          <LinearGradient colors={[COLORS.secondary, COLORS.primaryDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={cp.btnGrad}>
            {loading ? <ActivityIndicator color={COLORS.white} /> : <><Ionicons name="checkmark-circle-outline" size={16} color={COLORS.white} /><Text style={cp.btnText}>Verify Password</Text></>}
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
          <LinearGradient colors={COLORS.gradient} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={cp.btnGrad}>
            {loading ? <ActivityIndicator color={COLORS.white} /> : <><Ionicons name="shield-checkmark-outline" size={16} color={COLORS.white} /><Text style={cp.btnText}>Verify OTP</Text></>}
          </LinearGradient>
        </TouchableOpacity>
        <View style={cp.resendRow}>
          <Text style={cp.resendLabel}>Didn't receive the code? </Text>
          {canResend ? (
            <TouchableOpacity onPress={handleResendOtp} disabled={resending}>
              {resending ? <ActivityIndicator size="small" color={COLORS.primary} /> : <Text style={cp.resendLink}>Resend OTP</Text>}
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
          <Ionicons name="lock-closed-outline" size={16} color={COLORS.textMuted} style={{ marginRight: 8 }} />
          <TextInput style={[cp.input, { flex: 1 }]} placeholder="Create a strong password" placeholderTextColor={COLORS.textMuted}
            value={newPass} onChangeText={setNewPass} secureTextEntry={!showNew} autoCapitalize="none" returnKeyType="next" />
          <TouchableOpacity onPress={() => setShowNew(p => !p)}>
            <Ionicons name={showNew ? 'eye-off-outline' : 'eye-outline'} size={16} color={COLORS.textMuted} />
          </TouchableOpacity>
        </View>
        <PasswordStrength password={newPass} />
        <Text style={[cp.fieldLabel, { marginTop: 12 }]}>Confirm Password</Text>
        <View style={cp.inputRow}>
          <Ionicons name="lock-closed-outline" size={16} color={COLORS.textMuted} style={{ marginRight: 8 }} />
          <TextInput style={[cp.input, { flex: 1 }]} placeholder="Re-enter new password" placeholderTextColor={COLORS.textMuted}
            value={confirmPass} onChangeText={setConfirmPass} secureTextEntry={!showConf}
            autoCapitalize="none" returnKeyType="done" onSubmitEditing={handleSavePassword} />
          <TouchableOpacity onPress={() => setShowConf(p => !p)}>
            <Ionicons name={showConf ? 'eye-off-outline' : 'eye-outline'} size={16} color={COLORS.textMuted} />
          </TouchableOpacity>
        </View>
        {confirmPass.length > 0 && (
          <View style={cp.matchRow}>
            <Ionicons name={newPass === confirmPass ? 'checkmark-circle' : 'close-circle'} size={16} color={newPass === confirmPass ? COLORS.success : COLORS.primary} />
            <Text style={[cp.matchText, { color: newPass === confirmPass ? COLORS.success : COLORS.primary }]}>
              {newPass === confirmPass ? 'Passwords match' : 'Passwords do not match'}
            </Text>
          </View>
        )}
        <TouchableOpacity style={[cp.btn, { marginTop: 20 }, loading && { opacity: 0.6 }]} onPress={handleSavePassword} disabled={loading} activeOpacity={0.85}>
          <LinearGradient colors={COLORS.gradient} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={cp.btnGrad}>
            {loading ? <ActivityIndicator color={COLORS.white} /> : <><Ionicons name="lock-open-outline" size={16} color={COLORS.white} /><Text style={cp.btnText}>Save New Password</Text></>}
          </LinearGradient>
        </TouchableOpacity>
      </View>
    );

    if (step === 'done') return (
      <View style={{ alignItems: 'center', paddingVertical: 16 }}>
        <Ionicons name="checkmark-circle" size={72} color={COLORS.success} />
        <Text style={cp.doneTitle}>Password Changed!</Text>
        <Text style={cp.doneSub}>Your password has been updated successfully.</Text>
        <TouchableOpacity style={[cp.btn, { width: '100%', marginTop: 24 }]} onPress={onClose} activeOpacity={0.85}>
          <LinearGradient colors={[COLORS.secondary, COLORS.primaryDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={cp.btnGrad}>
            <Ionicons name="checkmark-outline" size={16} color={COLORS.white} />
            <Text style={cp.btnText}>Done</Text>
          </LinearGradient>
        </TouchableOpacity>
      </View>
    );
  };

  const stepTitle: Record<CPStep, string> = {
    method: 'Change Password', current: 'Verify Identity',
    otp: 'Verify OTP', newpass: 'New Password', done: 'All Done!',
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
                        <Ionicons name="arrow-back" size={20} color={COLORS.text} />
                      </TouchableOpacity>
                    )}
                    <Text style={cp.modalTitle}>{stepTitle[step]}</Text>
                  </View>
                  <TouchableOpacity onPress={onClose} style={cp.closeBtn}>
                    <Ionicons name="close" size={22} color={COLORS.text} />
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
  sheet:          { backgroundColor: COLORS.warmWhite, borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: 20, paddingBottom: 36, maxHeight: '90%' },
  handle:         { width: 40, height: 4, backgroundColor: COLORS.border, borderRadius: 999, alignSelf: 'center', marginBottom: 16 },
  modalHeader:    { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 },
  modalTitle:     { fontSize: 18, fontWeight: '800', color: COLORS.text },
  closeBtn:       { width: 34, height: 34, borderRadius: 17, backgroundColor: COLORS.sand, justifyContent: 'center', alignItems: 'center' },
  stepBar:        { flexDirection: 'row', gap: 6, marginBottom: 20 },
  stepDot:        { height: 4, flex: 1, borderRadius: 999, backgroundColor: COLORS.border },
  stepDotActive:  { backgroundColor: COLORS.primary },
  sectionLabel:   { fontSize: 13, fontWeight: '700', color: COLORS.textSecondary, marginBottom: 16 },
  otpHint:        { fontSize: 12, color: COLORS.textMuted, marginBottom: 16, marginTop: -8 },
  methodCard:     { flexDirection: 'row', alignItems: 'center', gap: 14, backgroundColor: COLORS.white, borderRadius: 14, padding: 16, marginBottom: 12, borderWidth: 1, borderColor: COLORS.border },
  methodIcon:     { width: 44, height: 44, borderRadius: 12, justifyContent: 'center', alignItems: 'center' },
  methodTitle:    { fontSize: 14, fontWeight: '700', color: COLORS.text, marginBottom: 2 },
  methodSub:      { fontSize: 11, color: COLORS.textMuted, lineHeight: 16 },
  fieldLabel:     { fontSize: 10, fontWeight: '700', letterSpacing: 1, textTransform: 'uppercase', color: COLORS.textSecondary, marginBottom: 6 },
  inputRow:       { flexDirection: 'row', alignItems: 'center', borderWidth: 1.5, borderColor: COLORS.border, borderRadius: 10, paddingHorizontal: 13, paddingVertical: 11, backgroundColor: COLORS.white },
  input:          { fontSize: 14, color: COLORS.text, paddingVertical: 0 },
  otpRow:         { flexDirection: 'row', justifyContent: 'space-between', marginBottom: 24 },
  otpInput:       { width: 46, height: 56, borderWidth: 1.5, borderColor: COLORS.border, borderRadius: 10, fontSize: 24, fontWeight: '700', color: COLORS.text, backgroundColor: COLORS.white },
  otpInputFilled: { borderColor: COLORS.primary, backgroundColor: COLORS.primary + '0D' },
  resendRow:      { flexDirection: 'row', justifyContent: 'center', alignItems: 'center', marginTop: 14 },
  resendLabel:    { fontSize: 12, color: COLORS.textMuted },
  resendLink:     { fontSize: 12, fontWeight: '700', color: COLORS.primary },
  countdown:      { fontSize: 12, color: COLORS.textMuted, fontWeight: '600' },
  matchRow:       { flexDirection: 'row', alignItems: 'center', gap: 6, marginTop: 8 },
  matchText:      { fontSize: 12, fontWeight: '600' },
  btn:            { borderRadius: 12, overflow: 'hidden', marginTop: 12 },
  btnGrad:        { paddingVertical: 14, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 },
  btnText:        { color: COLORS.white, fontWeight: '700', fontSize: 15 },
  doneTitle:      { fontSize: 24, fontWeight: '800', color: COLORS.text, marginTop: 16, marginBottom: 8 },
  doneSub:        { fontSize: 13, color: COLORS.textMuted, textAlign: 'center', lineHeight: 20 },
});

// ── helper: pick image from gallery ──────────────────────────
async function pickImage(): Promise<ImagePicker.ImagePickerAsset | null> {
  const { status } = await ImagePicker.requestMediaLibraryPermissionsAsync();
  if (status !== 'granted') { Alert.alert('Permission needed', 'Please allow access to your photo library.'); return null; }
  const result = await ImagePicker.launchImageLibraryAsync({
    mediaTypes: 'images', allowsEditing: true, aspect: [1, 1], quality: 0.8,
  });
  if (result.canceled) return null;
  return result.assets[0];
}

// ── Edit Profile Modal ────────────────────────────────────────
function EditProfileModal({ visible, user, onClose, onSaved }: {
  visible: boolean; user: any; onClose: () => void; onSaved: (updated: any) => void;
}) {
  const [fullName, setFullName]               = useState('');
  const [phone, setPhone]                     = useState('');
  const [bio, setBio]                         = useState('');
  const [avatarUri, setAvatarUri]             = useState<string | null>(null);
  const [avatarAsset, setAvatarAsset]         = useState<ImagePicker.ImagePickerAsset | null>(null);
  const [saving, setSaving]                   = useState(false);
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
        const avatarRes = await profileApi.uploadAvatar(form);
        updatedUser = avatarRes.data.user;
        setUploadingAvatar(false);
      }
      const profileRes = await profileApi.update({ full_name: fullName.trim(), phone: phone.trim(), bio: bio.trim() });
      updatedUser = profileRes.data.user;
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
          <View style={e.overlay}>
            <TouchableWithoutFeedback>
              <View style={e.sheet}>
                <View style={e.handle} />
                <View style={e.modalHeader}>
                  <Text style={e.modalTitle}>Edit Profile</Text>
                  <TouchableOpacity onPress={onClose} style={e.closeBtn}>
                    <Ionicons name="close" size={22} color={COLORS.text} />
                  </TouchableOpacity>
                </View>
                <ScrollView showsVerticalScrollIndicator={false} keyboardShouldPersistTaps="handled">
                  <View style={e.avatarSection}>
                    <TouchableOpacity style={e.avatarWrap} onPress={handlePickAvatar} activeOpacity={0.8}>
                      {avatarUri
                        ? <Image source={{ uri: avatarUri }} style={e.avatarImg} contentFit="cover" cachePolicy="memory-disk" />
                        : <LinearGradient colors={COLORS.gradientDark} style={e.avatarFallback}>
                            <Text style={e.avatarInitials}>{initials}</Text>
                          </LinearGradient>}
                      <View style={e.cameraOverlay}><Ionicons name="camera" size={18} color={COLORS.white} /></View>
                    </TouchableOpacity>
                    <Text style={e.avatarHint}>Tap to change photo</Text>
                  </View>
                  <Text style={e.label}>Full Name <Text style={e.required}>*</Text></Text>
                  <View style={e.inputWrap}>
                    <Ionicons name="person-outline" size={18} color={COLORS.textMuted} style={e.inputIcon} />
                    <TextInput style={e.input} value={fullName} onChangeText={setFullName} placeholder="Enter your full name" placeholderTextColor={COLORS.textMuted} autoCapitalize="words" returnKeyType="next" />
                  </View>
                  <Text style={e.label}>Phone Number</Text>
                  <View style={e.inputWrap}>
                    <Ionicons name="call-outline" size={18} color={COLORS.textMuted} style={e.inputIcon} />
                    <TextInput style={e.input} value={phone} onChangeText={setPhone} placeholder="e.g. 09171234567" placeholderTextColor={COLORS.textMuted} keyboardType="phone-pad" returnKeyType="next" />
                  </View>
                  <Text style={e.label}>Bio</Text>
                  <View style={[e.inputWrap, e.textAreaWrap]}>
                    <TextInput style={[e.input, e.textArea]} value={bio} onChangeText={setBio} placeholder="Tell us a little about yourself..." placeholderTextColor={COLORS.textMuted} multiline numberOfLines={4} maxLength={500} textAlignVertical="top" />
                  </View>
                  <Text style={e.charCount}>{bio.length}/500</Text>
                  <TouchableOpacity style={[e.saveBtn, saving && e.saveBtnDisabled]} onPress={handleSave} disabled={saving} activeOpacity={0.85}>
                    {saving
                      ? <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                          <ActivityIndicator color={COLORS.white} size="small" />
                          <Text style={e.saveBtnText}>{uploadingAvatar ? 'Uploading photo...' : 'Saving...'}</Text>
                        </View>
                      : <><Ionicons name="checkmark-circle-outline" size={20} color={COLORS.white} /><Text style={e.saveBtnText}>Save Changes</Text></>}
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

const e = StyleSheet.create({
  overlay:        { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  sheet:          { backgroundColor: COLORS.white, borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: 20, paddingBottom: 36, maxHeight: '90%' },
  handle:         { width: 40, height: 4, backgroundColor: COLORS.border, borderRadius: 999, alignSelf: 'center', marginBottom: 16 },
  modalHeader:    { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 8 },
  modalTitle:     { fontSize: 18, fontWeight: '800', color: COLORS.text },
  closeBtn:       { width: 34, height: 34, borderRadius: 17, backgroundColor: COLORS.sand, justifyContent: 'center', alignItems: 'center' },
  avatarSection:  { alignItems: 'center', paddingVertical: 16 },
  avatarWrap:     { position: 'relative', width: 90, height: 90 },
  avatarImg:      { width: 90, height: 90, borderRadius: 45 },
  avatarFallback: { width: 90, height: 90, borderRadius: 45, justifyContent: 'center', alignItems: 'center' },
  avatarInitials: { fontSize: 30, fontWeight: '800', color: COLORS.white },
  cameraOverlay:  { position: 'absolute', bottom: 0, right: 0, width: 28, height: 28, borderRadius: 14, backgroundColor: COLORS.primary, justifyContent: 'center', alignItems: 'center', borderWidth: 2, borderColor: COLORS.white },
  avatarHint:     { fontSize: 12, color: COLORS.textMuted, marginTop: 8 },
  label:          { fontSize: 12, fontWeight: '700', color: COLORS.textMuted, marginBottom: 6, marginTop: 14, textTransform: 'uppercase', letterSpacing: 0.5 },
  required:       { color: COLORS.primary },
  inputWrap:      { flexDirection: 'row', alignItems: 'center', backgroundColor: COLORS.sand, borderRadius: 12, borderWidth: 1, borderColor: COLORS.border, paddingHorizontal: 12 },
  inputIcon:      { marginRight: 8 },
  input:          { flex: 1, fontSize: 14, color: COLORS.text, paddingVertical: 13 },
  textAreaWrap:   { alignItems: 'flex-start', paddingTop: 12 },
  textArea:       { minHeight: 90, paddingVertical: 0 },
  charCount:      { fontSize: 11, color: COLORS.textMuted, textAlign: 'right', marginTop: 4 },
  saveBtn:        { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, backgroundColor: COLORS.secondary, borderRadius: 14, padding: 15, marginTop: 24 },
  saveBtnDisabled:{ opacity: 0.6 },
  saveBtnText:    { color: COLORS.white, fontWeight: '700', fontSize: 15 },
});

// ── Main Profile Screen ───────────────────────────────────────
export default function ProfileScreen() {
  const insets                       = useSafeAreaInsets();
  const router                       = useRouter();
  const { user, logout, updateUser } = useAuthStore();
  const [profile, setProfile]               = useState<any>(null);
  const [loading, setLoading]               = useState(true);
  const [refreshing, setRefreshing]         = useState(false);
  const [editModal, setEditModal]           = useState(false);
  const [cpModal, setCpModal]               = useState(false);
  const [contactModal, setContactModal]     = useState(false); // ← NEW
  const [avatarUploading, setAvatarUploading] = useState(false);
  const [viewerVisible, setViewerVisible]   = useState(false);
  const [footprintSpotId, setFootprintSpotId] = useState<string | null>(null);
  const [footprintVisible, setFootprintVisible] = useState(false);

  const avatarUrl = resolveAvatar(user?.avatar_url);

  // When the profile was last fetched - lets the tab refresh itself (quietly)
  // when you come back to it, without refetching every single time.
  const lastLoadAt = useRef(0);

  const load = useCallback(async () => {
    lastLoadAt.current = Date.now();
    try {
      const res = await profileApi.show();
      setProfile(res.data);
    } catch {}
    finally { setLoading(false); setRefreshing(false); }
  }, []);

  // First open loads; coming back later refreshes the stats (a check-in or
  // review made elsewhere) if the data is more than 30 seconds old.
  useFocusEffect(useCallback(() => {
    if (Date.now() - lastLoadAt.current < 30_000) return;
    load();
  }, [load]));

  const openFootprint = (spotId: string) => {
    setFootprintSpotId(spotId);
    setFootprintVisible(true);
  };

  const handleLogout = () =>
    Alert.alert('Logout', 'Are you sure you want to log out?', [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Logout', style: 'destructive', onPress: logout },
    ]);

  const handleProfileSaved = (updatedUser: any) => { updateUser(updatedUser); load(); };

  const handleQuickAvatarPick = async () => {
    const asset = await pickImage();
    if (!asset) return;
    setAvatarUploading(true);
    try {
      const form = new FormData();
      form.append('avatar', { uri: asset.uri, name: asset.fileName ?? 'avatar.jpg', type: asset.mimeType ?? 'image/jpeg' } as any);
      const res = await profileApi.uploadAvatar(form);
      updateUser(res.data.user);
      load();
    } catch {
      Alert.alert('Error', 'Could not upload photo. Please try again.');
    } finally { setAvatarUploading(false); }
  };

  const initials = user?.full_name?.split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase() ?? '?';
  const { stats, recent_visits, recent_activity } = profile ?? {};

  if (loading) return (
    <View style={p.center}><ActivityIndicator size="large" color={COLORS.secondary} /></View>
  );

  return (
    <>
      <ScrollView
        style={p.container}
        showsVerticalScrollIndicator={false}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={COLORS.secondary} />}
      >
        <LinearGradient colors={COLORS.gradientDark} style={[p.header, { paddingTop: insets.top + 12 }]}>
          <View style={p.avatarWrap}>
            {avatarUploading ? (
              <View style={p.avatarCircle}>
                <ActivityIndicator color={COLORS.white} />
              </View>
            ) : avatarUrl ? (
              <TouchableOpacity onPress={() => setViewerVisible(true)} activeOpacity={0.85}>
                <Image
                  source={{ uri: avatarUrl }}
                  style={p.avatarImg}
                  contentFit="cover"
                  cachePolicy="memory-disk"
                />
              </TouchableOpacity>
            ) : (
              <View style={p.avatarCircle}>
                <Text style={p.avatarText}>{initials}</Text>
              </View>
            )}
            <TouchableOpacity style={p.avatarEditBtn} onPress={handleQuickAvatarPick} disabled={avatarUploading}>
              <Ionicons name="camera" size={12} color={COLORS.white} />
            </TouchableOpacity>
          </View>

          <Text style={p.name}>{user?.full_name}</Text>
          <Text style={p.email}>{user?.email}</Text>
          {user?.phone && <Text style={p.phone}>{user.phone}</Text>}
          {user?.bio   && <Text style={p.bio}>{user.bio}</Text>}

          <View style={p.roleBadge}>
            <Ionicons name="checkmark-circle" size={13} color={COLORS.white} />
            <Text style={p.roleText}>Tourist Account</Text>
          </View>

          <View style={p.statsBar}>
            {[
              { label: 'Visited',   value: stats?.visited_spots  ?? 0 },
              { label: 'Check-ins', value: stats?.total_visits   ?? 0 },
              { label: 'Reviews',   value: stats?.total_reviews  ?? 0 },
            ].map((st, i) => (
              <View key={st.label} style={[p.statPill, i < 2 && p.statPillBorder]}>
                <Text style={p.statValue}>{st.value}</Text>
                <Text style={p.statLabel}>{st.label}</Text>
              </View>
            ))}
          </View>
        </LinearGradient>

        <View style={p.body}>

          {/* ── Spot Footprints ── */}
          <View style={p.card}>
            <View style={p.rowBetween}>
              <Text style={p.sectionTitle}>Visit Attraction History</Text>
              <TouchableOpacity onPress={() => router.push('/(tourist)/logs' as any)}>
                <Text style={p.seeAll}>See All</Text>
              </TouchableOpacity>
            </View>

            {!recent_visits?.length ? (
              <View style={p.emptyBox}>
                <Text style={{ fontSize: 36 }}>🗺️</Text>
                <Text style={p.emptyTitle}>No footprints yet</Text>
                <Text style={p.emptySub}>Start exploring spots to leave your mark!</Text>
                <TouchableOpacity style={p.exploreBtn} onPress={() => router.push('/(tourist)/spots' as any)} activeOpacity={0.85}>
                  <Text style={p.exploreBtnTxt}>Explore Spots</Text>
                </TouchableOpacity>
              </View>
            ) : (
              recent_visits.slice(0, 3).map((v: any, i: number) => (
                <TouchableOpacity
                  key={v.spot_id}
                  style={[p.footprintCard, i < Math.min(recent_visits.length, 3) - 1 && p.footprintBorder]}
                  onPress={() => openFootprint(String(v.spot_id))}
                  activeOpacity={0.82}
                >
                  <View style={p.imgWrap}>
                    {v.image_url
                      ? <Image source={{ uri: v.image_url }} style={p.img} contentFit="cover" cachePolicy="memory-disk" />
                      : <LinearGradient colors={COLORS.gradientDark} style={p.imgFallback}>
                          <Text style={{ fontSize: 20 }}>🏖️</Text>
                        </LinearGradient>}
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text style={p.footprintName} numberOfLines={1}>{v.spot_name}</Text>
                    <View style={p.metaRow}>
                      <Ionicons name="location-outline" size={11} color={COLORS.textMuted} />
                      <Text style={p.metaTxt}>{v.barangay_name ?? '—'}</Text>
                    </View>
                    <View style={p.metaRow}>
                      <Ionicons name="footsteps-outline" size={11} color={COLORS.textMuted} />
                      <Text style={p.metaTxt}>{v.visit_count} visit{v.visit_count !== 1 ? 's' : ''} · {dayjs(v.visited_at).fromNow()}</Text>
                    </View>
                  </View>
                  <View style={p.visitedBadge}>
                    <Ionicons name="checkmark-circle" size={16} color={COLORS.success} />
                    <Text style={p.visitedBadgeTxt}>Visited</Text>
                  </View>
                </TouchableOpacity>
              ))
            )}
          </View>

          {/* ── Recent Activity ── */}
          {recent_activity?.length > 0 && (
            <View style={p.card}>
              <Text style={[p.sectionTitle, { marginBottom: 10 }]}>🕐 Recent Activity</Text>
              {recent_activity.slice(0, 2).map((v: any, i: number) => (
                <View
                  key={v.id}
                  style={[p.activityRow, i < Math.min(recent_activity.length, 2) - 1 && p.footprintBorder]}
                >
                  <View style={p.activityIconWrap}>
                    <Ionicons
                      name={(CHECK_IN_ICON[v.check_in_method] ?? 'checkmark-circle-outline') as any}
                      size={18} color={COLORS.secondary}
                    />
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text style={p.footprintName} numberOfLines={1}>{v.spot_name}</Text>
                    <Text style={p.metaTxt}>
                      {v.check_in_method === 'qr' ? 'QR scan' : 'Manual'} · {dayjs(v.visited_at).fromNow()}
                    </Text>
                  </View>
                  <TouchableOpacity
                    style={p.footprintBtn}
                    onPress={() => openFootprint(String(v.spot_id))}
                    activeOpacity={0.8}
                  >
                    <Text style={p.footprintBtnIcon}>👣</Text>
                  </TouchableOpacity>
                </View>
              ))}
            </View>
          )}

          {/* ── Account Settings ── */}
          <View style={p.card}>
            <Text style={[p.sectionTitle, { marginBottom: 4 }]}>⚙️ Account Settings</Text>
            {[
              { icon: 'person-outline',  label: 'Edit Profile',    action: () => setEditModal(true) },
              { icon: 'key-outline',     label: 'Change Password', action: () => setCpModal(true) },
              { icon: 'receipt-outline', label: 'Payment History', action: () => router.push('/(tourist)/payment-history' as any) },
              { icon: 'call-outline',    label: 'Contact Us',      action: () => setContactModal(true) }, // ← NEW
            ].map((item, i, arr) => (
              <TouchableOpacity
                key={item.label}
                style={[p.menuRow, i < arr.length - 1 && p.menuRowBorder]}
                onPress={item.action}
                activeOpacity={0.75}
              >
                <View style={p.menuIconBox}>
                  <Ionicons name={item.icon as any} size={18} color={COLORS.secondary} />
                </View>
                <Text style={p.menuLabel}>{item.label}</Text>
                <Ionicons name="chevron-forward-outline" size={16} color={COLORS.textMuted} />
              </TouchableOpacity>
            ))}
          </View>

          {/* ── Logout ── */}
          <TouchableOpacity style={p.logoutBtn} onPress={handleLogout} activeOpacity={0.85}>
            <Ionicons name="log-out-outline" size={20} color={COLORS.white} />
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

      <FootprintDetailModal
        spotId={footprintSpotId}
        visible={footprintVisible}
        onClose={() => { setFootprintVisible(false); setFootprintSpotId(null); }}
      />
    </>
  );
}

const p = StyleSheet.create({
  container:        { flex: 1, backgroundColor: COLORS.background },
  center:           { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:           { alignItems: 'center', paddingBottom: 20, paddingHorizontal: 20 },
  avatarWrap:       { position: 'relative', marginBottom: 10 },
  avatarCircle:     { width: 90, height: 90, borderRadius: 45, backgroundColor: 'rgba(255,255,255,0.25)', justifyContent: 'center', alignItems: 'center', borderWidth: 3, borderColor: 'rgba(255,255,255,0.5)' },
  avatarImg:        { width: 90, height: 90, borderRadius: 45, borderWidth: 3, borderColor: 'rgba(255,255,255,0.5)' },
  avatarText:       { fontSize: 32, fontWeight: '800', color: COLORS.white },
  avatarEditBtn:    { position: 'absolute', bottom: 0, right: 0, width: 26, height: 26, borderRadius: 13, backgroundColor: COLORS.primary, justifyContent: 'center', alignItems: 'center', borderWidth: 2, borderColor: COLORS.white },
  name:             { fontSize: 22, fontWeight: '800', color: COLORS.white, marginBottom: 2, textAlign: 'center', alignSelf: 'stretch' },
  email:            { color: 'rgba(255,255,255,0.8)', fontSize: 13, textAlign: 'center', alignSelf: 'stretch' },
  phone:            { color: 'rgba(255,255,255,0.75)', fontSize: 12, marginTop: 2, textAlign: 'center', alignSelf: 'stretch' },
  bio:              { color: 'rgba(255,255,255,0.7)', fontSize: 12, marginTop: 4, textAlign: 'center', paddingHorizontal: 20, lineHeight: 18 },
  roleBadge:        { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(255,255,255,0.22)', borderRadius: 999, paddingHorizontal: 14, paddingVertical: 5, marginTop: 10, marginBottom: 14 },
  roleText:         { color: COLORS.white, fontSize: 12, fontWeight: '700' },
  statsBar:         { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.12)', borderRadius: 14, padding: 10, width: '100%' },
  statPill:         { flex: 1, alignItems: 'center', gap: 2 },
  statPillBorder:   { borderRightWidth: 1, borderRightColor: 'rgba(255,255,255,0.25)' },
  statValue:        { fontSize: 18, fontWeight: '800', color: COLORS.white },
  statLabel:        { fontSize: 10, color: 'rgba(255,255,255,0.65)' },
  body:             { padding: 16 },
  card:             { backgroundColor: COLORS.white, borderRadius: 16, padding: 14, marginBottom: 16, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 8, elevation: 3 },
  rowBetween:       { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 10 },
  sectionTitle:     { fontWeight: '700', fontSize: 14, color: COLORS.text },
  seeAll:           { color: COLORS.primary, fontSize: 13, fontWeight: '600' },
  emptyBox:         { alignItems: 'center', paddingVertical: 24, gap: 6 },
  emptyTitle:       { fontWeight: '700', fontSize: 14, color: COLORS.text },
  emptySub:         { color: COLORS.textMuted, fontSize: 12, textAlign: 'center' },
  exploreBtn:       { marginTop: 6, backgroundColor: COLORS.secondary, borderRadius: 999, paddingHorizontal: 20, paddingVertical: 8 },
  exploreBtnTxt:    { color: COLORS.white, fontWeight: '700', fontSize: 13 },
  footprintCard:    { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 10 },
  footprintBorder:  { borderBottomWidth: 1, borderBottomColor: COLORS.border },
  imgWrap:          { width: 52, height: 52, borderRadius: 10, overflow: 'hidden', backgroundColor: COLORS.sand },
  img:              { width: 52, height: 52, borderRadius: 10 },
  imgFallback:      { width: 52, height: 52, borderRadius: 10, justifyContent: 'center', alignItems: 'center' },
  footprintName:    { fontWeight: '700', fontSize: 13, color: COLORS.text },
  metaRow:          { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 2 },
  metaTxt:          { color: COLORS.textMuted, fontSize: 11 },
  visitedBadge:     { flexDirection: 'row', alignItems: 'center', gap: 3, backgroundColor: COLORS.success + '18', borderRadius: 999, paddingHorizontal: 8, paddingVertical: 4 },
  visitedBadgeTxt:  { color: COLORS.success, fontSize: 10, fontWeight: '700' },
  activityRow:      { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 10 },
  activityIconWrap: { width: 38, height: 38, borderRadius: 10, backgroundColor: COLORS.secondary + '18', justifyContent: 'center', alignItems: 'center' },
  footprintBtn:     { width: 36, height: 36, borderRadius: 10, backgroundColor: COLORS.sand, justifyContent: 'center', alignItems: 'center', borderWidth: 1, borderColor: COLORS.border },
  footprintBtnIcon: { fontSize: 17 },
  menuRow:          { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 13 },
  menuRowBorder:    { borderBottomWidth: 1, borderBottomColor: COLORS.border },
  menuIconBox:      { width: 36, height: 36, borderRadius: 10, backgroundColor: COLORS.secondary + '18', justifyContent: 'center', alignItems: 'center' },
  menuLabel:        { flex: 1, fontSize: 14, color: COLORS.text },
  logoutBtn:        { backgroundColor: COLORS.primary, borderRadius: 14, padding: 14, flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: 8, marginBottom: 8 },
  logoutText:       { color: COLORS.white, fontWeight: '700', fontSize: 15 },
  version:          { textAlign: 'center', color: COLORS.textMuted, fontSize: 10, marginTop: 4 },
});