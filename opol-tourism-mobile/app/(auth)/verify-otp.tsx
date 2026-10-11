import React, { useState, useEffect, useRef } from 'react';
import {
  View, Text, TextInput, TouchableOpacity, StyleSheet,
  KeyboardAvoidingView, Platform, ScrollView, Alert,
  ActivityIndicator, StatusBar, Keyboard,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useRouter, useLocalSearchParams } from 'expo-router';
import { authApi } from '../../src/services/api';

const T = {
  coral: '#e85d4f', coralDark: '#c73e2f', teal: '#2d6a4f',
  ink: '#2d1f1c', ink2: '#5c4038', ink3: '#9b7b6e',
  warmWhite: '#fefcf8', sand: '#f0ebe0', border: '#f0e4dc',
};

const OVERLAP = 28;

export default function VerifyOtpScreen() {
  const { email }             = useLocalSearchParams<{ email: string }>();
  const [otp, setOtp]         = useState(['', '', '', '', '', '']);
  const [loading, setLoading] = useState(false);
  const [resending, setRes]   = useState(false);
  const [countdown, setCount] = useState(60);
  const [canResend, setCan]   = useState(false);
  const inputs                = useRef<(TextInput | null)[]>([]);
  const router                = useRouter();

  // ── Keyboard: lift the form above the keyboard and scroll the tapped field into view ──
  const scrollRef = useRef<ScrollView>(null);
  const [kb, setKb] = useState(0);
  useEffect(() => {
    const show = Keyboard.addListener('keyboardDidShow', e => setKb(e.endCoordinates?.height ?? 0));
    const hide = Keyboard.addListener('keyboardDidHide', () => setKb(0));
    return () => { show.remove(); hide.remove(); };
  }, []);
  const scrollToInput = (input: React.RefObject<any>) => {
    setTimeout(() => {
      const inner = (scrollRef.current as any)?.getInnerViewRef?.();
      if (!input.current || !inner) return;
      input.current.measureLayout(
        inner,
        (_x: number, y: number) => scrollRef.current?.scrollTo({ y: Math.max(0, y - 140), animated: true }),
        () => {},
      );
    }, 250);
  };

  useEffect(() => {
    if (countdown <= 0) { setCan(true); return; }
    const t = setTimeout(() => setCount(c => c - 1), 1000);
    return () => clearTimeout(t);
  }, [countdown]);

  const handleChange = (val: string, idx: number) => {
    const clean = val.replace(/[^0-9]/g, '');
    const next  = [...otp]; next[idx] = clean; setOtp(next);
    if (clean && idx < 5) inputs.current[idx + 1]?.focus();
  };

  const handleKeyPress = (e: any, idx: number) => {
    if (e.nativeEvent.key === 'Backspace' && !otp[idx] && idx > 0) inputs.current[idx - 1]?.focus();
  };

  const handleVerify = async () => {
    const code = otp.join('');
    if (code.length < 6) { Alert.alert('Incomplete', 'Please enter the complete 6-digit OTP.'); return; }
    setLoading(true);
    try {
      await authApi.verifyOtp({ email, otp: code });
      router.push(`/(auth)/reset-password?email=${encodeURIComponent(email)}&otp=${encodeURIComponent(code)}`);
    } catch (err: any) {
      Alert.alert('Invalid OTP', err.response?.data?.message ?? 'Invalid or expired OTP code.');
      setOtp(['', '', '', '', '', '']);
      inputs.current[0]?.focus();
    } finally {
      setLoading(false);
    }
  };

  const handleResend = async () => {
    if (!canResend) return;
    setRes(true);
    try {
      await authApi.sendOtp({ email });
      setCan(false); setCount(60); setOtp(['', '', '', '', '', '']);
      inputs.current[0]?.focus();
      Alert.alert('OTP Sent', 'A new OTP code has been sent to your email.');
    } catch (err: any) {
      Alert.alert('Error', err.response?.data?.message ?? 'Failed to resend OTP.');
    } finally {
      setRes(false);
    }
  };

  return (
    <View style={{ flex: 1, backgroundColor: '#c73e2f' }}>
      <StatusBar barStyle="light-content" />
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView ref={scrollRef} contentContainerStyle={{ flexGrow: 1, paddingBottom: Platform.OS === 'android' ? kb : 0 }} keyboardShouldPersistTaps="handled">

          <LinearGradient colors={['#c73e2f', '#e85d4f']} style={s.header}>
            <TouchableOpacity style={s.back} onPress={() => router.back()}>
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
                <Text style={s.heroTitle}>Check Your Email.</Text>
                <Text style={s.heroSub}>We sent a 6-digit code to{'\n'}{email}</Text>
              </View>
            </View>
          </LinearGradient>

          <View style={s.card}>
            <View style={s.divider}>
              <View style={s.dividerLine} />
              <Text style={s.dividerText}>Enter OTP Code</Text>
              <View style={s.dividerLine} />
            </View>

            <View style={s.otpRow}>
              {otp.map((digit, idx) => (
                <TextInput
                  key={idx}
                  ref={r => { inputs.current[idx] = r; }}
                  style={[s.otpInput, digit ? s.otpInputFilled : null]}
                  value={digit}
                  onChangeText={val => handleChange(val, idx)}
                  onKeyPress={e => handleKeyPress(e, idx)}
                  keyboardType="number-pad"
                  maxLength={1}
                  selectTextOnFocus
                  textAlign="center"
                />
              ))}
            </View>

            <TouchableOpacity onPress={handleVerify} disabled={loading} activeOpacity={0.88} style={{ borderRadius: 12, overflow: 'hidden', marginBottom: 16 }}>
              <LinearGradient colors={[T.coral, T.coralDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={s.btn}>
                {loading
                  ? <ActivityIndicator color="#fff" />
                  : <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                      <Ionicons name="shield-checkmark-outline" size={16} color="#fff" />
                      <Text style={s.btnText}>Verify OTP</Text>
                    </View>
                }
              </LinearGradient>
            </TouchableOpacity>

            <View style={s.resendRow}>
              <Text style={s.resendLabel}>Didn't receive the code? </Text>
              {canResend ? (
                <TouchableOpacity onPress={handleResend} disabled={resending}>
                  {resending
                    ? <ActivityIndicator size="small" color={T.coral} />
                    : <Text style={s.resendLink}>Resend OTP</Text>
                  }
                </TouchableOpacity>
              ) : (
                <Text style={s.countdown}>Resend in {countdown}s</Text>
              )}
            </View>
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
  divider:         { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 24 },
  dividerLine:     { flex: 1, height: 1, backgroundColor: T.sand },
  dividerText:     { fontSize: 10, color: T.ink3, letterSpacing: 0.8, textTransform: 'uppercase' },
  otpRow:          { flexDirection: 'row', justifyContent: 'space-between', marginBottom: 28 },
  otpInput:        { width: 46, height: 56, borderWidth: 1.5, borderColor: T.border, borderRadius: 10, fontSize: 24, fontWeight: '700', color: T.ink, backgroundColor: '#fff' },
  otpInputFilled:  { borderColor: T.coral, backgroundColor: 'rgba(232,93,79,0.05)' },
  btn:             { paddingVertical: 14, alignItems: 'center', justifyContent: 'center' },
  btnText:         { color: '#fff', fontWeight: '700', fontSize: 15, letterSpacing: 0.3 },
  resendRow:       { flexDirection: 'row', justifyContent: 'center', alignItems: 'center' },
  resendLabel:     { fontSize: 12, color: T.ink3 },
  resendLink:      { fontSize: 12, fontWeight: '700', color: T.coral },
  countdown:       { fontSize: 12, color: T.ink3, fontWeight: '600' },
});