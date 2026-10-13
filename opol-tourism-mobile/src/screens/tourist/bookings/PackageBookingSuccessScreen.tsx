import React, { useEffect, useRef } from 'react';
import { View, Text, StyleSheet, TouchableOpacity, Animated, ScrollView } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router, useLocalSearchParams } from 'expo-router';
import { T, displayDate, formatPeso } from './bookingShared';
import PaymentCelebration from '../../../../components/PaymentCelebration'; // adjust path

// Defined once outside the screen (it was re-created on every render).
function Row({ label, value }: { label: string; value?: string | null }) {
  if (!value) return null;
  return (
    <View style={s.row}>
      <Text style={s.rowLabel}>{label}</Text>
      <Text style={s.rowValue} numberOfLines={1}>{value}</Text>
    </View>
  );
}

export default function PackageBookingSuccessScreen() {
  const insets = useSafeAreaInsets();
  const params = useLocalSearchParams<{
    bookingId: string;
    packageName: string;
    guideName: string;
    bookingDate: string;
    groupSize: string;
    totalPrice: string;
    pricePerPax: string;
    feeAmount: string;
    chargedAmount: string;
    paymentReference: string;
  }>();

  const scale   = useRef(new Animated.Value(0)).current;
  const opacity = useRef(new Animated.Value(0)).current;

  useEffect(() => {
    Animated.sequence([
      Animated.timing(opacity, { toValue: 1, duration: 250, useNativeDriver: true }),
      Animated.spring(scale,   { toValue: 1, friction: 5, tension: 80, useNativeDriver: true }),
    ]).start();
  }, []);

  const groupSize     = Number(params.groupSize ?? 1);
  const pricePerPax   = Number(params.pricePerPax ?? 0);
  const subtotal      = pricePerPax > 0 ? pricePerPax * groupSize : Number(params.totalPrice ?? 0);
  const feeAmount     = Number(params.feeAmount ?? 0);
  const chargedAmount = Number(params.chargedAmount ?? params.totalPrice ?? 0);
  const hasFee        = feeAmount > 0;
  const now           = useRef(new Date()).current;   // fixed at first render so the receipt time can't drift

  return (
    <View style={[s.root, { paddingTop: insets.top }]}>
      <ScrollView contentContainerStyle={s.scrollContent} showsVerticalScrollIndicator={false}>
        <Animated.View style={[s.content, { opacity }]}>

          {/* Checkmark */}
          <Animated.View style={{ transform: [{ scale }] }}>
            <View style={s.iconCircle}>
              <Ionicons name="checkmark" size={40} color={T.white} />
            </View>
          </Animated.View>

          <Text style={s.status}>Payment Successful</Text>
          <Text style={s.amount}>{formatPeso(chargedAmount)}</Text>
          <Text style={s.dateStamp}>
            {now.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })}
            {'  ·  '}
            {now.toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit' })}
          </Text>

          {/* Receipt card */}
          <View style={s.receipt}>
            <Row label="Package"       value={params.packageName} />
            <Row label="Tour Guide"    value={params.guideName} />
            <Row label="Tour Date"     value={params.bookingDate ? displayDate(params.bookingDate) : undefined} />
            <Row label="Group Size"    value={params.groupSize ? `${params.groupSize} pax` : undefined} />

            <View style={s.dashed} />

            <Row label="Subtotal" value={formatPeso(subtotal)} />
            {hasFee && <Row label="Service fee" value={formatPeso(feeAmount)} />}

            <View style={s.dashed} />

            <View style={s.row}>
              <Text style={s.totalLabel}>Total Paid</Text>
              <Text style={s.totalValue}>{formatPeso(chargedAmount)}</Text>
            </View>

            <View style={s.dashed} />

            <Row label="Booking Ref." value={params.bookingId} />
            <Row label="Payment Ref." value={params.paymentReference} />
          </View>

          {/* Buttons */}
          <View style={s.btnGroup}>
            <TouchableOpacity
              style={s.primaryBtn}
              onPress={() => router.replace('/(tourist)/bookings' as any)}
            >
              <Text style={s.primaryBtnTxt}>View My Bookings</Text>
            </TouchableOpacity>

            <TouchableOpacity
              style={s.secondaryBtn}
              onPress={() => router.replace('/(tourist)' as any)}
            >
              <Text style={s.secondaryBtnTxt}>Back to Home</Text>
            </TouchableOpacity>
          </View>

        </Animated.View>
      </ScrollView>

      {/* Paid: chime + haptic + confetti */}
      <PaymentCelebration />
    </View>
  );
}

const s = StyleSheet.create({
  root:          { flex: 1, backgroundColor: T.bg },
  scrollContent: { flexGrow: 1 },
  content:       { flex: 1, alignItems: 'center', padding: 24, paddingTop: 36, gap: 4 },

  iconCircle: {
    width: 72, height: 72, borderRadius: 36,
    backgroundColor: T.teal,
    justifyContent: 'center', alignItems: 'center',
    marginBottom: 14,
  },

  status:     { fontSize: 15, fontWeight: '600', color: T.ink3, marginBottom: 6 },
  amount:     { fontSize: 40, fontWeight: '800', color: T.ink, letterSpacing: -0.5 },
  dateStamp:  { fontSize: 12, color: T.ink3, marginTop: 4, marginBottom: 24 },

  receipt: {
    width: '100%',
    backgroundColor: T.white,
    borderRadius: 18,
    paddingVertical: 18,
    paddingHorizontal: 20,
    gap: 2,
    elevation: 1,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.06,
    shadowRadius: 6,
  },

  dashed: { borderBottomWidth: 1, borderStyle: 'dashed', borderColor: T.border, marginVertical: 10 },

  row:      { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 5 },
  rowLabel: { fontSize: 13, color: T.ink3, fontWeight: '500' },
  rowValue: { fontSize: 13, color: T.ink, fontWeight: '700', maxWidth: '60%', textAlign: 'right' },

  totalLabel: { fontSize: 14, color: T.ink, fontWeight: '800' },
  totalValue: { fontSize: 18, color: T.teal, fontWeight: '800' },

  btnGroup:        { width: '100%', gap: 10, marginTop: 28 },
  primaryBtn:      { backgroundColor: T.teal, borderRadius: 14, paddingVertical: 15, alignItems: 'center' },
  primaryBtnTxt:   { color: T.white, fontWeight: '800', fontSize: 15 },
  secondaryBtn:    { paddingVertical: 14, alignItems: 'center' },
  secondaryBtnTxt: { color: T.ink3, fontWeight: '700', fontSize: 14 },
});