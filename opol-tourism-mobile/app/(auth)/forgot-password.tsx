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
import { authApi } from '../../src/services/api';

const T = {
  coral: '#e85d4f', coralDark: '#c73e2f', teal: '#2d6a4f',
  ink: '#2d1f1c', ink2: '#5c4038', ink3: '#9b7b6e',
  warmWhite: '#fefcf8', sand: '#f0ebe0', border: '#f0e4dc',
};

const OVERLAP = 28;

export default function ForgotPasswordScreen() {
  const emailVal      = useRef('');
  const emailRef      = useRef<TextInput>(null);
  const [loading, setLoading] = useState(false);
  const router        = useRouter();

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

  const handleSend = async () => {
    const email = emailVal.current.trim();
    if (!email) { Alert.alert('Missing Email', 'Please enter your email address.'); return; }
    setLoading(true);
    try {
      await authApi.sendOtp({ email: email.toLowerCase() });
      router.push(`/(auth)/verify-otp?email=${encodeURIComponent(email.toLowerCase())}`);
    } catch (err: any) {
      const msg    = err.response?.data?.message ?? 'Something went wrong. Please try again.';
      const status = err.response?.status;
      Alert.alert(status === 429 ? 'Too Many Requests' : 'Error', msg);
    } finally {
      setLoading(false);
    }
  };

  return (
    <View style={{ flex: 1, backgroundColor: '#c73e2f' }}>
      <StatusBar barStyle="light-content" />
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView ref={scrollRef} contentContainerStyle={{ flexGrow: 1, paddingBottom: kb > 0 ? kb + 80 : 0 }} keyboardShouldPersistTaps="handled">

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
                <Text style={s.heroTitle}>Forgot Password?</Text>
                <Text style={s.heroSub}>We'll send a 6-digit code to your email.</Text>
              </View>
            </View>
          </LinearGradient>

          <View style={s.card}>
            <View style={s.divider}>
              <View style={s.dividerLine} />
              <Text style={s.dividerText}>Reset Password</Text>
              <View style={s.dividerLine} />
            </View>

            <View style={s.fieldWrap}>
              <Text style={s.label}>Email Address</Text>
              <View style={s.inputRow}>
                <Ionicons name="mail-outline" size={16} color={T.ink3} style={{ marginRight: 8 }} />
                <TextInput
                  ref={emailRef}
                  onFocus={() => scrollToInput(emailRef)}
                  style={[s.input, { flex: 1 }]}
                  placeholder="you@example.com"
                  placeholderTextColor={T.ink3}
                  defaultValue=""
                  onChangeText={v => { emailVal.current = v; }}
                  autoCapitalize="none"
                  keyboardType="email-address"
                  returnKeyType="send"
                  autoCorrect={false}
                  textContentType="emailAddress"
                  onSubmitEditing={handleSend}
                />
              </View>
            </View>

            <TouchableOpacity onPress={handleSend} disabled={loading} activeOpacity={0.88} style={{ borderRadius: 12, overflow: 'hidden', marginBottom: 16 }}>
              <LinearGradient colors={[T.coral, T.coralDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={s.btn}>
                {loading
                  ? <ActivityIndicator color="#fff" />
                  : <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                      <Ionicons name="send-outline" size={16} color="#fff" />
                      <Text style={s.btnText}>Send OTP Code</Text>
                    </View>
                }
              </LinearGradient>
            </TouchableOpacity>

            <View style={s.loginRow}>
              <Text style={s.loginLabel}>Remember your password? </Text>
              <TouchableOpacity onPress={() => router.back()}>
                <Text style={s.loginLink}>Sign In</Text>
              </TouchableOpacity>
            </View>
          </View>

        </ScrollView>
      </KeyboardAvoidingView>
    </View>
  );
}

const s = StyleSheet.create({
  header:         { paddingTop: 56, paddingBottom: OVERLAP + 24, paddingHorizontal: 28 },
  back:           { marginBottom: 20, alignSelf: 'flex-start' },
  backCircle:     { width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },
  heroRow:        { flexDirection: 'row', alignItems: 'center', gap: 16 },
  logoMark:       { width: 80, height: 80, borderRadius: 40, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center', borderWidth: 1.5, borderColor: 'rgba(255,255,255,0.2)' },
  wonderfulLine:  { fontSize: 16, lineHeight: 20, marginBottom: 2 },
  wonderfulBold:  { fontWeight: '800', color: '#fff' },
  wonderfulAccent:{ fontWeight: '700', fontStyle: 'italic', color: '#ffd9d3' },
  heroTitle:      { fontSize: 24, fontWeight: '800', color: '#fff', lineHeight: 28, marginBottom: 4 },
  heroSub:        { fontSize: 11, color: 'rgba(255,255,255,0.5)', lineHeight: 16, fontWeight: '300' },
  card:           { backgroundColor: T.warmWhite, borderTopLeftRadius: 28, borderTopRightRadius: 28, marginTop: -OVERLAP, paddingHorizontal: 28, paddingTop: 28, paddingBottom: 48, flex: 1 },
  divider:        { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 20 },
  dividerLine:    { flex: 1, height: 1, backgroundColor: T.sand },
  dividerText:    { fontSize: 10, color: T.ink3, letterSpacing: 0.8, textTransform: 'uppercase' },
  fieldWrap:      { marginBottom: 16 },
  label:          { fontSize: 10, fontWeight: '700', letterSpacing: 1, textTransform: 'uppercase', color: T.ink2, marginBottom: 6 },
  inputRow:       { flexDirection: 'row', alignItems: 'center', borderWidth: 1.5, borderColor: T.border, borderRadius: 10, paddingHorizontal: 13, paddingVertical: 11, backgroundColor: '#fff' },
  input:          { fontSize: 14, color: T.ink, paddingVertical: 0 },
  btn:            { paddingVertical: 14, alignItems: 'center', justifyContent: 'center' },
  btnText:        { color: '#fff', fontWeight: '700', fontSize: 15, letterSpacing: 0.3 },
  loginRow:       { flexDirection: 'row', justifyContent: 'center', marginTop: 8 },
  loginLabel:     { fontSize: 12, color: T.ink3 },
  loginLink:      { fontSize: 12, fontWeight: '700', color: T.coral },
});