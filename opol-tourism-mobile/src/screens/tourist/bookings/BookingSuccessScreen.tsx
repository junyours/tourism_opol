import React, { useEffect, useRef } from 'react';
import { View, Text, StyleSheet, TouchableOpacity, Animated } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router } from 'expo-router';
import { T } from './bookingShared';
import PaymentCelebration from '../../../../components/PaymentCelebration'; // adjust path

export default function BookingSuccessScreen() {
  const insets  = useSafeAreaInsets();
  const scale   = useRef(new Animated.Value(0)).current;
  const opacity = useRef(new Animated.Value(0)).current;

  useEffect(() => {
    Animated.sequence([
      Animated.timing(opacity, { toValue: 1, duration: 300, useNativeDriver: true }),
      Animated.spring(scale,   { toValue: 1, friction: 5, tension: 80, useNativeDriver: true }),
    ]).start();
  }, []);

  return (
    <LinearGradient colors={[T.coral, T.coralDark, '#8f2a1f']} style={[s.root, { paddingTop: insets.top }]}>
      <Animated.View style={[s.content, { opacity }]}>

        {/* Checkmark icon */}
        <Animated.View style={[s.iconWrap, { transform: [{ scale }] }]}>
          <LinearGradient colors={[T.white, '#fff1ee']} style={s.iconCircle}>
            <Ionicons name="checkmark" size={52} color={T.coral} />
          </LinearGradient>
        </Animated.View>

        <Text style={s.title}>Booking Submitted!</Text>
        <Text style={s.subtitle}>
          Your booking has been sent.{'\n'}
          Please wait for approval from the guide or provider.
        </Text>

        {/* Info cards */}
        <View style={s.infoCards}>
          <View style={s.infoCard}>
            <Ionicons name="time-outline" size={22} color={T.white} />
            <View style={{ flex: 1 }}>
              <Text style={s.infoCardTitle}>Pending Approval</Text>
              <Text style={s.infoCardDesc}>The guide or provider will review and approve your booking.</Text>
            </View>
          </View>
          <View style={s.infoCard}>
            <Ionicons name="notifications-outline" size={22} color="#fde68a" />
            <View style={{ flex: 1 }}>
              <Text style={s.infoCardTitle}>You'll be notified</Text>
              <Text style={s.infoCardDesc}>We'll send a notification once your booking is approved or rejected.</Text>
            </View>
          </View>
          <View style={s.infoCard}>
            <Ionicons name="refresh-outline" size={22} color={T.white} />
            <View style={{ flex: 1 }}>
              <Text style={s.infoCardTitle}>If Rejected</Text>
              <Text style={s.infoCardDesc}>You can view the reason and resubmit from your bookings list.</Text>
            </View>
          </View>
        </View>

        {/* Buttons */}
        <View style={s.btnGroup}>
          <TouchableOpacity
            style={s.primaryBtn}
            onPress={() => router.replace('/(tourist)/bookings' as any)}
          >
            <LinearGradient colors={[T.white, T.white]} style={s.primaryBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
              <Ionicons name="list-outline" size={18} color={T.coral} />
              <Text style={s.primaryBtnTxt}>View My Bookings</Text>
            </LinearGradient>
          </TouchableOpacity>

          <TouchableOpacity
            style={s.secondaryBtn}
            onPress={() => router.replace('/(tourist)' as any)}
          >
            <Text style={s.secondaryBtnTxt}>Back to Home</Text>
          </TouchableOpacity>
        </View>

      </Animated.View>

      {/* Submitted, not paid: confetti only, no payment chime or success haptic */}
      <PaymentCelebration sound={false} haptic={false} />
    </LinearGradient>
  );
}

const s = StyleSheet.create({
  root:    { flex: 1 },
  content: { flex: 1, alignItems: 'center', justifyContent: 'center', padding: 24, gap: 20 },

  iconWrap:   { marginBottom: 8 },
  iconCircle: { width: 110, height: 110, borderRadius: 55, justifyContent: 'center', alignItems: 'center' },

  title:    { fontSize: 28, fontWeight: '800', color: T.white, textAlign: 'center' },
  subtitle: { fontSize: 14, color: 'rgba(255,255,255,0.75)', textAlign: 'center', lineHeight: 22 },

  infoCards: { width: '100%', gap: 10 },
  infoCard:  { backgroundColor: 'rgba(255,255,255,0.1)', borderRadius: 16, padding: 14, flexDirection: 'row', alignItems: 'flex-start', gap: 12 },
  infoCardTitle: { fontSize: 13, fontWeight: '700', color: T.white, marginBottom: 2 },
  infoCardDesc:  { fontSize: 11, color: 'rgba(255,255,255,0.65)', lineHeight: 16 },

  btnGroup:       { width: '100%', gap: 10 },
  primaryBtn:     { borderRadius: 14, overflow: 'hidden' },
  primaryBtnGrad: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 15 },
  primaryBtnTxt:  { color: T.coral, fontWeight: '800', fontSize: 15 },

  secondaryBtn:    { paddingVertical: 14, alignItems: 'center' },
  secondaryBtnTxt: { color: 'rgba(255,255,255,0.7)', fontWeight: '700', fontSize: 14 },
});