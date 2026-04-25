import React, { useState, useRef } from 'react';
import {
  View, Text, TextInput, TouchableOpacity, StyleSheet,
  KeyboardAvoidingView, Platform, ScrollView, Alert,
  ActivityIndicator, StatusBar,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import { useAuthStore } from '../../stores/authStore';

const T = {
  coral:     '#e85d4f',
  coralDark: '#c73e2f',
  teal:      '#2d6a4f',
  ink:       '#2d1f1c',
  ink2:      '#5c4038',
  ink3:      '#9b7b6e',
  warmWhite: '#fefcf8',
  sand:      '#f0ebe0',
  border:    '#f0e4dc',
};

const OVERLAP = 28;

const ORIGIN_OPTIONS = [
  { value: 'opol',             label: 'Opol (This Municipality)' },
  { value: 'misamis_oriental', label: 'Misamis Oriental (This Province)' },
  { value: 'other_province',   label: 'Other Province' },
  { value: 'foreign',          label: 'Foreign Country' },
] as const;

type Origin = typeof ORIGIN_OPTIONS[number]['value'];

export default function RegisterScreen() {
  // Refs for text values — avoids re-render on every keystroke
  const fullNameVal    = useRef('');
  const emailVal       = useRef('');
  const phoneVal       = useRef('');
  const passwordVal    = useRef('');
  const confirmVal     = useRef('');

  // Refs for input elements — for focus chaining
  const fullNameRef    = useRef<TextInput>(null);
  const emailRef       = useRef<TextInput>(null);
  const phoneRef       = useRef<TextInput>(null);
  const passwordRef    = useRef<TextInput>(null);
  const confirmRef     = useRef<TextInput>(null);

  const [showPass, setShowPass] = useState({ password: false, confirm: false });
  const [sex,    setSex]        = useState<'male' | 'female' | ''>('');
  const [origin, setOrigin]     = useState<Origin | ''>('');
  const { register, isLoading } = useAuthStore();
  const router                  = useRouter();

  const handleRegister = async () => {
    const full_name            = fullNameVal.current.trim();
    const email                = emailVal.current.trim();
    const phone                = phoneVal.current.trim();
    const password             = passwordVal.current;
    const password_confirmation = confirmVal.current;

    if (!full_name || !email || !password) {
      Alert.alert('Missing Fields', 'Please fill in all required fields.'); return;
    }
    if (password !== password_confirmation) {
      Alert.alert('Password Mismatch', 'Passwords do not match.'); return;
    }
    if (!sex)    { Alert.alert('Missing Field', 'Please select your sex.'); return; }
    if (!origin) { Alert.alert('Missing Field', 'Please select your origin.'); return; }

    try {
      await register({ full_name, email, phone, password, password_confirmation, sex, origin, role: 'tourist', barangay_id: null });
    } catch (err: any) {
      const errors = err.response?.data?.errors;
      const msg = errors ? Object.values(errors).flat().join('\n') : err.response?.data?.message ?? 'Registration failed.';
      Alert.alert('Registration Failed', msg);
    }
  };

  return (
    <View style={{ flex: 1, backgroundColor: '#1a3a2a' }}>
      <StatusBar barStyle="light-content" />
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView contentContainerStyle={{ flexGrow: 1 }} keyboardShouldPersistTaps="handled" showsVerticalScrollIndicator={false}>

          <LinearGradient colors={['#1a3a2a', '#2d5a40']} style={hdr.wrap}>
            <TouchableOpacity style={hdr.back} onPress={() => router.back()}>
              <View style={hdr.backCircle}>
                <Ionicons name="arrow-back" size={18} color="#fff" />
              </View>
            </TouchableOpacity>

            <View style={hdr.heroRow}>
              <View style={hdr.logoMark}>
                <Image source={require('../../../assets/images/logo_opol.png')} style={{ width: 52, height: 52 }} contentFit="contain" />
              </View>
              <View style={{ flex: 1 }}>
                <Text style={hdr.wonderfulLine}>
                  <Text style={hdr.wonderfulBold}>Wonderful </Text>
                  <Text style={hdr.wonderfulAccent}>Opol.</Text>
                </Text>
                <Text style={hdr.createLine}>Create Account</Text>
                <Text style={hdr.heroSub}>Explore tourist spots, services{'\n'}and products in Opol.</Text>
              </View>
            </View>
          </LinearGradient>

          <View style={frm.wrap}>
            <View style={frm.divider}>
              <View style={frm.dividerLine} />
              <Text style={frm.dividerText}>Tourist Registration</Text>
              <View style={frm.dividerLine} />
            </View>

            {/* Full Name */}
            <View style={frm.fieldWrap}>
              <Text style={frm.label}>Full Name *</Text>
              <View style={frm.inputRow}>
                <Ionicons name="person-outline" size={15} color={T.ink3} style={{ marginRight: 8 }} />
                <TextInput
                  ref={fullNameRef}
                  style={[frm.input, { flex: 1 }]}
                  placeholder="Full Name"
                  placeholderTextColor={T.ink3}
                  defaultValue=""
                  onChangeText={v => { fullNameVal.current = v; }}
                  autoCapitalize="words"
                  returnKeyType="next"
                  autoCorrect={false}
                  onSubmitEditing={() => emailRef.current?.focus()}
                />
              </View>
            </View>

            {/* Email */}
            <View style={frm.fieldWrap}>
              <Text style={frm.label}>Email Address *</Text>
              <View style={frm.inputRow}>
                <Ionicons name="mail-outline" size={15} color={T.ink3} style={{ marginRight: 8 }} />
                <TextInput
                  ref={emailRef}
                  style={[frm.input, { flex: 1 }]}
                  placeholder="Email Address"
                  placeholderTextColor={T.ink3}
                  defaultValue=""
                  onChangeText={v => { emailVal.current = v; }}
                  autoCapitalize="none"
                  keyboardType="email-address"
                  returnKeyType="next"
                  autoCorrect={false}
                  textContentType="emailAddress"
                  onSubmitEditing={() => phoneRef.current?.focus()}
                />
              </View>
            </View>

            {/* Phone */}
            <View style={frm.fieldWrap}>
              <Text style={frm.label}>Phone (optional)</Text>
              <View style={frm.inputRow}>
                <Ionicons name="call-outline" size={15} color={T.ink3} style={{ marginRight: 8 }} />
                <TextInput
                  ref={phoneRef}
                  style={[frm.input, { flex: 1 }]}
                  placeholder="Phone (optional)"
                  placeholderTextColor={T.ink3}
                  defaultValue=""
                  onChangeText={v => { phoneVal.current = v; }}
                  autoCapitalize="none"
                  keyboardType="phone-pad"
                  returnKeyType="next"
                  onSubmitEditing={() => passwordRef.current?.focus()}
                />
              </View>
            </View>

            {/* Password */}
            <View style={frm.fieldWrap}>
              <Text style={frm.label}>Password *</Text>
              <View style={frm.inputRow}>
                <Ionicons name="lock-closed-outline" size={15} color={T.ink3} style={{ marginRight: 8 }} />
                <TextInput
                  ref={passwordRef}
                  style={[frm.input, { flex: 1 }]}
                  placeholder="Password"
                  placeholderTextColor={T.ink3}
                  defaultValue=""
                  onChangeText={v => { passwordVal.current = v; }}
                  secureTextEntry={!showPass.password}
                  autoCapitalize="none"
                  returnKeyType="next"
                  autoCorrect={false}
                  textContentType="newPassword"
                  onSubmitEditing={() => confirmRef.current?.focus()}
                />
                <TouchableOpacity onPress={() => setShowPass(p => ({ ...p, password: !p.password }))}>
                  <Ionicons name={showPass.password ? 'eye-off-outline' : 'eye-outline'} size={15} color={T.ink3} />
                </TouchableOpacity>
              </View>
            </View>

            {/* Confirm Password */}
            <View style={frm.fieldWrap}>
              <Text style={frm.label}>Confirm Password *</Text>
              <View style={frm.inputRow}>
                <Ionicons name="lock-closed-outline" size={15} color={T.ink3} style={{ marginRight: 8 }} />
                <TextInput
                  ref={confirmRef}
                  style={[frm.input, { flex: 1 }]}
                  placeholder="Confirm Password"
                  placeholderTextColor={T.ink3}
                  defaultValue=""
                  onChangeText={v => { confirmVal.current = v; }}
                  secureTextEntry={!showPass.confirm}
                  autoCapitalize="none"
                  returnKeyType="done"
                  autoCorrect={false}
                  textContentType="newPassword"
                  onSubmitEditing={handleRegister}
                />
                <TouchableOpacity onPress={() => setShowPass(p => ({ ...p, confirm: !p.confirm }))}>
                  <Ionicons name={showPass.confirm ? 'eye-off-outline' : 'eye-outline'} size={15} color={T.ink3} />
                </TouchableOpacity>
              </View>
            </View>

            {/* Sex */}
            <Text style={frm.sectionLabel}>Sex *</Text>
            <View style={frm.sexRow}>
              {(['male', 'female'] as const).map(opt => (
                <TouchableOpacity key={opt} style={[frm.sexBtn, sex === opt && frm.sexBtnActive]} onPress={() => setSex(opt)} activeOpacity={0.8}>
                  <Ionicons name={opt === 'male' ? 'man-outline' : 'woman-outline'} size={18} color={sex === opt ? T.coral : T.ink3} />
                  <Text style={[frm.sexText, sex === opt && frm.sexTextActive]}>{opt === 'male' ? 'Male' : 'Female'}</Text>
                  {sex === opt && <Ionicons name="checkmark-circle" size={14} color={T.coral} />}
                </TouchableOpacity>
              ))}
            </View>

            {/* Origin */}
            <Text style={frm.sectionLabel}>Where are you from? *</Text>
            <View style={frm.originWrap}>
              {ORIGIN_OPTIONS.map(opt => (
                <TouchableOpacity key={opt.value} style={[frm.originBtn, origin === opt.value && frm.originBtnActive]} onPress={() => setOrigin(opt.value)} activeOpacity={0.8}>
                  <View style={[frm.originDot, { backgroundColor: origin === opt.value ? T.coral : T.border }]} />
                  <Text style={[frm.originText, origin === opt.value && frm.originTextActive]}>{opt.label}</Text>
                  {origin === opt.value && <Ionicons name="checkmark-circle" size={14} color={T.coral} />}
                </TouchableOpacity>
              ))}
            </View>

            <TouchableOpacity onPress={handleRegister} disabled={isLoading} activeOpacity={0.88} style={{ borderRadius: 12, overflow: 'hidden', marginTop: 8, marginBottom: 20 }}>
              <LinearGradient colors={[T.coral, T.coralDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={frm.btn}>
                {isLoading
                  ? <ActivityIndicator color="#fff" />
                  : <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                      <Ionicons name="person-add-outline" size={17} color="#fff" />
                      <Text style={frm.btnText}>Create Account</Text>
                    </View>
                }
              </LinearGradient>
            </TouchableOpacity>

            <View style={frm.loginRow}>
              <Text style={frm.loginLabel}>Already have an account? </Text>
              <TouchableOpacity onPress={() => router.push('/(auth)/login')}>
                <Text style={frm.loginLink}>Sign In</Text>
              </TouchableOpacity>
            </View>
          </View>

        </ScrollView>
      </KeyboardAvoidingView>
    </View>
  );
}

const hdr = StyleSheet.create({
  wrap:            { paddingTop: 56, paddingBottom: OVERLAP + 24, paddingHorizontal: 28 },
  back:            { marginBottom: 20, alignSelf: 'flex-start' },
  backCircle:      { width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },
  heroRow:         { flexDirection: 'row', alignItems: 'center', gap: 16 },
  logoMark:        { width: 80, height: 80, borderRadius: 40, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center', borderWidth: 1.5, borderColor: 'rgba(255,255,255,0.2)' },
  wonderfulLine:   { fontSize: 20, lineHeight: 24, marginBottom: 2 },
  wonderfulBold:   { fontWeight: '800', color: '#fff' },
  wonderfulAccent: { fontWeight: '700', fontStyle: 'italic', color: T.coral },
  createLine:      { fontSize: 26, fontWeight: '800', color: '#fff', lineHeight: 30, marginBottom: 6 },
  heroSub:         { fontSize: 11, color: 'rgba(255,255,255,0.5)', lineHeight: 17, fontWeight: '300' },
});

const frm = StyleSheet.create({
  wrap:             { backgroundColor: T.warmWhite, borderTopLeftRadius: 28, borderTopRightRadius: 28, marginTop: -OVERLAP, paddingHorizontal: 28, paddingTop: 28, paddingBottom: 48 },
  divider:          { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 20 },
  dividerLine:      { flex: 1, height: 1, backgroundColor: T.sand },
  dividerText:      { fontSize: 10, color: T.ink3, letterSpacing: 0.8, textTransform: 'uppercase' },
  fieldWrap:        { marginBottom: 12 },
  label:            { fontSize: 10, fontWeight: '700', letterSpacing: 1, textTransform: 'uppercase', color: T.ink2, marginBottom: 6 },
  inputRow:         { flexDirection: 'row', alignItems: 'center', borderWidth: 1.5, borderColor: T.border, borderRadius: 10, paddingHorizontal: 13, paddingVertical: 11, backgroundColor: '#fff' },
  input:            { fontSize: 14, color: T.ink, paddingVertical: 0 },
  sectionLabel:     { fontSize: 12, fontWeight: '700', color: T.ink, marginTop: 6, marginBottom: 10 },
  sexRow:           { flexDirection: 'row', gap: 10, marginBottom: 14 },
  sexBtn:           { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 7, paddingVertical: 12, borderRadius: 10, borderWidth: 1.5, borderColor: T.border, backgroundColor: 'rgba(255,255,255,0.85)' },
  sexBtnActive:     { borderColor: T.coral, backgroundColor: 'rgba(232,93,79,0.06)' },
  sexText:          { fontSize: 13, fontWeight: '600', color: T.ink3 },
  sexTextActive:    { color: T.coral },
  originWrap:       { gap: 8, marginBottom: 18 },
  originBtn:        { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 12, paddingHorizontal: 14, borderRadius: 10, borderWidth: 1.5, borderColor: T.border, backgroundColor: 'rgba(255,255,255,0.85)' },
  originBtnActive:  { borderColor: T.coral, backgroundColor: 'rgba(232,93,79,0.06)' },
  originDot:        { width: 8, height: 8, borderRadius: 4 },
  originText:       { flex: 1, fontSize: 13, color: T.ink3, fontWeight: '500' },
  originTextActive: { color: T.coral, fontWeight: '700' },
  btn:              { paddingVertical: 14, alignItems: 'center', justifyContent: 'center' },
  btnText:          { color: '#fff', fontWeight: '700', fontSize: 15, letterSpacing: 0.3 },
  loginRow:         { flexDirection: 'row', justifyContent: 'center' },
  loginLabel:       { fontSize: 12, color: T.ink3 },
  loginLink:        { fontSize: 12, fontWeight: '700', color: T.coral },
});
