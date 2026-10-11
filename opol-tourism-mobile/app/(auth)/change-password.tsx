import React, { useState, useRef, useEffect } from 'react';
import {
  View, Text, TextInput, TouchableOpacity, StyleSheet,
  KeyboardAvoidingView, Platform, ScrollView, Alert,
  ActivityIndicator, StatusBar, Keyboard,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import { useAuthStore } from '../../src/stores/authStore';
import { authApi } from '../../src/services/api';
import PasswordStrength, { isPasswordValid } from '../../src/components/PasswordStrength';

const T = {
  coral: '#e85d4f', coralDark: '#c73e2f', teal: '#2d6a4f',
  ink: '#2d1f1c', ink2: '#5c4038', ink3: '#9b7b6e',
  warmWhite: '#fefcf8', sand: '#f0ebe0', border: '#f0e4dc',
};

const OVERLAP = 28;

export default function ChangePasswordScreen() {
  const passwordVal   = useRef('');
  const confirmVal    = useRef('');
  const passwordRef   = useRef<TextInput>(null);
  const confirmRef    = useRef<TextInput>(null);

  const [showPass, setShowPass]         = useState(false);
  const [showConf, setShowConf]         = useState(false);
  const [confirmText, setConfirmText]   = useState('');
  const [passwordText, setPasswordText] = useState('');
  const [loading, setLoading]           = useState(false);
  const [success, setSuccess]           = useState(false);

  const { updateUser, logout } = useAuthStore();
  const router                 = useRouter();

  // ── Keyboard: lift the form above the keyboard and scroll the tapped field into view ──
  const scrollRef = useRef<ScrollView>(null);
  const [kb, setKb] = useState(0);
  useEffect(() => {
    const show = Keyboard.addListener('keyboardDidShow', e => setKb(e.endCoordinates?.height ?? 0));
    const hide = Keyboard.addListener('keyboardDidHide', () => setKb(0));
    return () => { show.remove(); hide.remove(); };
  }, []);
  const scrollToInput = (input: React.RefObject<any>) => {
    // run twice: once as the keyboard starts opening, again once it has settled
    [250, 650].forEach(ms => setTimeout(() => {
      const inner = (scrollRef.current as any)?.getInnerViewRef?.();
      if (!input.current || !inner) return;
      input.current.measureLayout(
        inner,
        (_x: number, y: number) => scrollRef.current?.scrollTo({ y: Math.max(0, y - 180), animated: true }),
        () => {},
      );
    }, ms));
  };

  const handleBack = async () => {
    await logout();
    router.replace('/(auth)/login');
  };

  const handleSubmit = async () => {
    const password              = passwordVal.current;
    const password_confirmation = confirmVal.current;
    if (!password || !password_confirmation) { Alert.alert('Missing Fields', 'Please fill in all fields.'); return; }
    if (!isPasswordValid(password)) { Alert.alert('Weak Password', 'Your password needs at least 8 characters, one capital letter, one number and one special character.'); return; }
    if (password !== password_confirmation) { Alert.alert('Password Mismatch', 'Passwords do not match.'); return; }

    setLoading(true);
    try {
      await authApi.changePasswordFirstLogin({ password, password_confirmation });
      updateUser({ must_change_password: false });
      setSuccess(true);
    } catch (err: any) {
      Alert.alert('Error', err.response?.data?.message ?? 'Something went wrong. Please try again.');
    } finally {
      setLoading(false);
    }
  };

  if (success) {
    return (
      <View style={{ flex: 1, backgroundColor: '#c73e2f' }}>
        <StatusBar barStyle="light-content" />
        <LinearGradient colors={['#c73e2f', '#e85d4f']} style={{ flex: 1, justifyContent: 'center', alignItems: 'center', padding: 28 }}>
          <View style={s.successCard}>
            <View style={s.successStrip} />
            <View style={s.successBody}>
              <View style={s.successLogoRow}>
                <View style={s.successLogoMark}>
                  <Image source={require('../../assets/images/logo_opol.png')} style={{ width: 32, height: 32 }} contentFit="contain" />
                </View>
                <Text style={s.successBrand}>
                  <Text style={{ fontWeight: '800', color: T.ink }}>Wonderful </Text>
                  <Text style={{ fontWeight: '700', fontStyle: 'italic', color: T.coral }}>Opol.</Text>
                </Text>
              </View>
              <View style={s.successIcon}>
                <Ionicons name="checkmark-circle" size={64} color={T.coral} />
              </View>
              <Text style={s.successTitle}>Password Set!</Text>
              <Text style={s.successSub}>Your password has been updated. You can now continue to your dashboard.</Text>
              <TouchableOpacity onPress={() => router.replace('/(guide)' as any)} activeOpacity={0.88} style={{ borderRadius: 12, overflow: 'hidden', width: '100%' }}>
                <LinearGradient colors={[T.coral, T.coralDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={s.btn}>
                  <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                    <Ionicons name="arrow-forward-outline" size={16} color="#fff" />
                    <Text style={s.btnText}>Go to Dashboard</Text>
                  </View>
                </LinearGradient>
              </TouchableOpacity>
            </View>
          </View>
        </LinearGradient>
      </View>
    );
  }

  return (
    <View style={{ flex: 1, backgroundColor: '#c73e2f' }}>
      <StatusBar barStyle="light-content" />
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView ref={scrollRef} contentContainerStyle={{ flexGrow: 1, paddingBottom: kb > 0 ? kb + 80 : 0 }} keyboardShouldPersistTaps="handled">

          <LinearGradient colors={['#c73e2f', '#e85d4f']} style={s.header}>

            {/* Back / Logout button */}
            <TouchableOpacity style={s.back} onPress={handleBack}>
              <View style={s.backCircle}>
                <Ionicons name="arrow-back" size={18} color="#fff" />
              </View>
            </TouchableOpacity>

            <View style={s.heroRow}>
              <View style={s.logoMark}>
                <Image source={require('../../assets/images/logo_opol.png')} style={{ width: 52, height: 52 }} contentFit="contain" />
              </View>
              <View style={{ flex: 1 }}>
                <Text style={s.wonderfulLine}>
                  <Text style={s.wonderfulBold}>Wonderful </Text>
                  <Text style={s.wonderfulAccent}>Opol.</Text>
                </Text>
                <Text style={s.heroTitle}>Set Your Password.</Text>
                <Text style={s.heroSub}>Required before continuing. Use a strong password.</Text>
              </View>
            </View>
          </LinearGradient>

          <View style={s.card}>
            <View style={s.divider}>
              <View style={s.dividerLine} />
              <Text style={s.dividerText}>Change Password</Text>
              <View style={s.dividerLine} />
            </View>

            {/* New Password */}
            <View style={s.fieldWrap}>
              <Text style={s.label}>New Password</Text>
              <View style={s.inputRow}>
                <Ionicons name="lock-closed-outline" size={16} color={T.ink3} style={{ marginRight: 8 }} />
                <TextInput
                  ref={passwordRef}
                  onFocus={() => scrollToInput(passwordRef)}
                  style={[s.input, { flex: 1 }]}
                  placeholder="Create a strong password"
                  placeholderTextColor={T.ink3}
                  defaultValue=""
                  onChangeText={v => { passwordVal.current = v; setPasswordText(v); }}
                  secureTextEntry={!showPass}
                  autoCapitalize="none"
                  returnKeyType="next"
                  autoCorrect={false}
                  textContentType="newPassword"
                  onSubmitEditing={() => confirmRef.current?.focus()}
                />
                <TouchableOpacity onPress={() => setShowPass(p => !p)}>
                  <Ionicons name={showPass ? 'eye-off-outline' : 'eye-outline'} size={16} color={T.ink3} />
                </TouchableOpacity>
              </View>
              <PasswordStrength password={passwordText} />
            </View>

            {/* Confirm Password */}
            <View style={s.fieldWrap}>
              <Text style={s.label}>Confirm Password</Text>
              <View style={s.inputRow}>
                <Ionicons name="lock-closed-outline" size={16} color={T.ink3} style={{ marginRight: 8 }} />
                <TextInput
                  ref={confirmRef}
                  onFocus={() => scrollToInput(confirmRef)}
                  style={[s.input, { flex: 1 }]}
                  placeholder="Re-enter new password"
                  placeholderTextColor={T.ink3}
                  defaultValue=""
                  onChangeText={v => { confirmVal.current = v; setConfirmText(v); }}
                  secureTextEntry={!showConf}
                  autoCapitalize="none"
                  returnKeyType="done"
                  autoCorrect={false}
                  textContentType="newPassword"
                  onSubmitEditing={handleSubmit}
                />
                <TouchableOpacity onPress={() => setShowConf(p => !p)}>
                  <Ionicons name={showConf ? 'eye-off-outline' : 'eye-outline'} size={16} color={T.ink3} />
                </TouchableOpacity>
              </View>
            </View>

            {/* Match indicator */}
            {confirmText.length > 0 && (
              <View style={s.matchRow}>
                <Ionicons
                  name={passwordText === confirmText ? 'checkmark-circle' : 'close-circle'}
                  size={16}
                  color={passwordText === confirmText ? T.teal : T.coral}
                />
                <Text style={[s.matchText, { color: passwordText === confirmText ? T.teal : T.coral }]}>
                  {passwordText === confirmText ? 'Passwords match' : 'Passwords do not match'}
                </Text>
              </View>
            )}

            <TouchableOpacity onPress={handleSubmit} disabled={loading} activeOpacity={0.88} style={{ borderRadius: 12, overflow: 'hidden', marginTop: 16, marginBottom: 16 }}>
              <LinearGradient colors={[T.coral, T.coralDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={s.btn}>
                {loading
                  ? <ActivityIndicator color="#fff" />
                  : <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                      <Ionicons name="checkmark-circle-outline" size={16} color="#fff" />
                      <Text style={s.btnText}>Save & Continue</Text>
                    </View>
                }
              </LinearGradient>
            </TouchableOpacity>
          </View>

        </ScrollView>
      </KeyboardAvoidingView>
    </View>
  );
}

const s = StyleSheet.create({
  header:          { paddingTop: 56, paddingBottom: OVERLAP + 24, paddingHorizontal: 28 },
  back:            { marginBottom: 20, alignSelf: 'flex-start' },
  backCircle:      { width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },
  heroRow:         { flexDirection: 'row', alignItems: 'center', gap: 16 },
  logoMark:        { width: 80, height: 80, borderRadius: 40, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center', borderWidth: 1.5, borderColor: 'rgba(255,255,255,0.2)' },
  wonderfulLine:   { fontSize: 16, lineHeight: 20, marginBottom: 2 },
  wonderfulBold:   { fontWeight: '800', color: '#fff' },
  wonderfulAccent: { fontWeight: '700', fontStyle: 'italic', color: '#ffd9d3' },
  heroTitle:       { fontSize: 22, fontWeight: '800', color: '#fff', lineHeight: 26, marginBottom: 4 },
  heroSub:         { fontSize: 11, color: 'rgba(255,255,255,0.5)', lineHeight: 16, fontWeight: '300' },
  card:            { backgroundColor: T.warmWhite, borderTopLeftRadius: 28, borderTopRightRadius: 28, marginTop: -OVERLAP, paddingHorizontal: 28, paddingTop: 28, paddingBottom: 48, flex: 1 },
  divider:         { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 20 },
  dividerLine:     { flex: 1, height: 1, backgroundColor: T.sand },
  dividerText:     { fontSize: 10, color: T.ink3, letterSpacing: 0.8, textTransform: 'uppercase' },
  fieldWrap:       { marginBottom: 14 },
  label:           { fontSize: 10, fontWeight: '700', letterSpacing: 1, textTransform: 'uppercase', color: T.ink2, marginBottom: 6 },
  inputRow:        { flexDirection: 'row', alignItems: 'center', borderWidth: 1.5, borderColor: T.border, borderRadius: 10, paddingHorizontal: 13, paddingVertical: 11, backgroundColor: '#fff' },
  input:           { fontSize: 14, color: T.ink, paddingVertical: 0 },
  matchRow:        { flexDirection: 'row', alignItems: 'center', gap: 6, marginBottom: 8, marginTop: -6 },
  matchText:       { fontSize: 12, fontWeight: '600' },
  btn:             { paddingVertical: 14, alignItems: 'center', justifyContent: 'center' },
  btnText:         { color: '#fff', fontWeight: '700', fontSize: 15, letterSpacing: 0.3 },
  successCard:     { backgroundColor: T.warmWhite, borderRadius: 24, overflow: 'hidden', width: '100%', shadowColor: '#000', shadowOffset: { width: 0, height: 8 }, shadowOpacity: 0.15, shadowRadius: 20, elevation: 8 },
  successStrip:    { height: 5, backgroundColor: T.coral },
  successBody:     { padding: 32, alignItems: 'center' },
  successLogoRow:  { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 24, alignSelf: 'flex-start' },
  successLogoMark: { width: 48, height: 48, borderRadius: 24, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  successBrand:    { fontSize: 20 },
  successIcon:     { marginBottom: 16 },
  successTitle:    { fontSize: 26, fontWeight: '800', color: T.ink, marginBottom: 10 },
  successSub:      { fontSize: 13, color: T.ink3, textAlign: 'center', lineHeight: 20, marginBottom: 24 },
});