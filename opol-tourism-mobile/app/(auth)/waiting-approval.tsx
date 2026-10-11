import React, { useEffect, useRef } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity,
  StatusBar, Animated, Easing,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useRouter, useLocalSearchParams } from 'expo-router';
import { useAuthStore } from '../../src/stores/authStore';
import { BASE_URL } from '../../src/services/api';

const T = {
  coral:     '#e85d4f',
  coralDark: '#c73e2f',
  teal:      '#e85d4f',
  ink:       '#2d1f1c',
  ink2:      '#5c4038',
  ink3:      '#9b7b6e',
  warmWhite: '#fefcf8',
  sand:      '#f0ebe0',
  border:    '#f0e4dc',
};

export default function WaitingApprovalScreen() {
  const { email } = useLocalSearchParams<{ email: string }>();
  const router    = useRouter();
  const { logout } = useAuthStore();

  // Pulse animation for the clock icon
  const pulse = useRef(new Animated.Value(1)).current;

  useEffect(() => {
    const anim = Animated.loop(
      Animated.sequence([
        Animated.timing(pulse, { toValue: 1.12, duration: 900, easing: Easing.inOut(Easing.ease), useNativeDriver: true }),
        Animated.timing(pulse, { toValue: 1,    duration: 900, easing: Easing.inOut(Easing.ease), useNativeDriver: true }),
      ])
    );
    anim.start();
    return () => anim.stop();
  }, []);

  // Poll approval status every 15 seconds
  useEffect(() => {
    if (!email) return;
    const interval = setInterval(async () => {
      try {
        const res  = await fetch(`${BASE_URL}/auth/approval-status`, {
          method:  'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body:    JSON.stringify({ email }),
        });
        const data = await res.json();
        if (data.approval_status === 'approved') {
          clearInterval(interval);
          // Prompt user to log in now
          router.replace('/(auth)/login');
        } else if (data.approval_status === 'rejected') {
          clearInterval(interval);
          router.replace({
            pathname: '/(auth)/rejected',
            params:   { email, reason: data.rejection_reason ?? '' },
          });
        }
      } catch {}
    }, 15000);
    return () => clearInterval(interval);
  }, [email]);

  const handleLogout = async () => {
    await logout();
    router.replace('/(auth)/login');
  };

  return (
    <View style={{ flex: 1, backgroundColor: '#c73e2f' }}>
      <StatusBar barStyle="light-content" />

      <LinearGradient colors={['#c73e2f', '#e85d4f']} style={s.header}>
        <View style={s.logoRow}>
          <Ionicons name="leaf-outline" size={18} color="#ffd9d3" />
          <Text style={s.brandText}>Opol Tourism</Text>
        </View>
      </LinearGradient>

      <View style={s.card}>

        {/* Animated clock icon */}
        <Animated.View style={[s.iconWrap, { transform: [{ scale: pulse }] }]}>
          <LinearGradient colors={['#fff7ed', '#fef3c7']} style={s.iconCircle}>
            <Ionicons name="time-outline" size={48} color="#d97706" />
          </LinearGradient>
        </Animated.View>

        <Text style={s.title}>Waiting for Approval</Text>
        <Text style={s.subtitle}>
          Your Local Provider account has been submitted and is currently being reviewed by the Barangay Staff.
        </Text>

        {/* Steps */}
        <View style={s.steps}>
          <View style={s.step}>
            <View style={[s.stepDot, s.stepDotDone]}>
              <Ionicons name="checkmark" size={12} color="#fff" />
            </View>
            <View style={s.stepContent}>
              <Text style={s.stepTitle}>Registration Submitted</Text>
              <Text style={s.stepDesc}>Your documents have been uploaded successfully.</Text>
            </View>
          </View>

          <View style={s.stepLine} />

          <View style={s.step}>
            <View style={[s.stepDot, s.stepDotActive]}>
              <Ionicons name="hourglass-outline" size={12} color="#fff" />
            </View>
            <View style={s.stepContent}>
              <Text style={[s.stepTitle, { color: '#d97706' }]}>Barangay Staff Review</Text>
              <Text style={s.stepDesc}>Your Barangay Staff is reviewing your documents.</Text>
            </View>
          </View>

          <View style={s.stepLine} />

          <View style={s.step}>
            <View style={[s.stepDot, s.stepDotPending]}>
              <Ionicons name="lock-closed-outline" size={12} color={T.ink3} />
            </View>
            <View style={s.stepContent}>
              <Text style={[s.stepTitle, { color: T.ink3 }]}>Account Activated</Text>
              <Text style={s.stepDesc}>You will receive an email once approved.</Text>
            </View>
          </View>
        </View>

        {/* Email note */}
        <View style={s.emailNote}>
          <Ionicons name="mail-outline" size={15} color={T.teal} />
          <Text style={s.emailNoteText}>
            A notification email will be sent to{' '}
            <Text style={{ fontWeight: '700', color: T.teal }}>{email}</Text>
            {' '}once a decision is made.
          </Text>
        </View>

        {/* Back to login */}
        <TouchableOpacity onPress={handleLogout} activeOpacity={0.8} style={{ borderRadius: 12, overflow: 'hidden', marginTop: 8 }}>
          <LinearGradient colors={[T.coral, T.coralDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={s.btn}>
            <Ionicons name="log-out-outline" size={17} color="#fff" />
            <Text style={s.btnText}>Back to Login</Text>
          </LinearGradient>
        </TouchableOpacity>

      </View>
    </View>
  );
}

const s = StyleSheet.create({
  header:       { paddingTop: 56, paddingBottom: 32, paddingHorizontal: 28 },
  logoRow:      { flexDirection: 'row', alignItems: 'center', gap: 8 },
  brandText:    { fontSize: 16, fontWeight: '700', color: '#fff' },
  card:         { flex: 1, backgroundColor: T.warmWhite, borderTopLeftRadius: 28, borderTopRightRadius: 28, marginTop: -20, paddingHorizontal: 28, paddingTop: 36, paddingBottom: 48 },
  iconWrap:     { alignSelf: 'center', marginBottom: 20 },
  iconCircle:   { width: 100, height: 100, borderRadius: 50, justifyContent: 'center', alignItems: 'center' },
  title:        { fontSize: 24, fontWeight: '800', color: T.ink, textAlign: 'center', marginBottom: 12 },
  subtitle:     { fontSize: 13, color: T.ink3, textAlign: 'center', lineHeight: 20, marginBottom: 28 },
  steps:        { gap: 0, marginBottom: 24 },
  step:         { flexDirection: 'row', gap: 14, alignItems: 'flex-start' },
  stepDot:      { width: 28, height: 28, borderRadius: 14, justifyContent: 'center', alignItems: 'center', marginTop: 2 },
  stepDotDone:  { backgroundColor: T.teal },
  stepDotActive:{ backgroundColor: '#d97706' },
  stepDotPending:{ backgroundColor: T.sand, borderWidth: 1.5, borderColor: T.border },
  stepLine:     { width: 1.5, height: 20, backgroundColor: T.border, marginLeft: 13, marginVertical: 2 },
  stepContent:  { flex: 1, paddingBottom: 4 },
  stepTitle:    { fontSize: 13, fontWeight: '700', color: T.ink, marginBottom: 2 },
  stepDesc:     { fontSize: 11, color: T.ink3, lineHeight: 16 },
  emailNote:    { flexDirection: 'row', gap: 8, backgroundColor: 'rgba(232,93,79,0.08)', borderRadius: 10, padding: 14, marginBottom: 20, alignItems: 'flex-start' },
  emailNoteText:{ flex: 1, fontSize: 12, color: T.teal, lineHeight: 18 },
  btn:          { paddingVertical: 14, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 },
  btnText:      { color: '#fff', fontWeight: '700', fontSize: 15 },
});