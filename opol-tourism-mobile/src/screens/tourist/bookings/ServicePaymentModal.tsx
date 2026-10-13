import React, { useState, useCallback, useRef } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity, Modal,
  ActivityIndicator, Alert,
} from 'react-native';
import { WebView } from 'react-native-webview';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { bookingApi } from '../../../services/api';
import { T, formatPeso } from './bookingShared';
import PaymentCelebration from '../../../../components/PaymentCelebration'; // adjust path

interface Props {
  visible: boolean;
  bookingId: string | null;
  onClose: () => void;
  onSuccess: () => void;
}

// Small delay helper for the retry loop below — same pattern as
// PackageBookingScreen.tsx's own payment flow.
const sleep = (ms: number) => new Promise(resolve => setTimeout(resolve, ms));

// Deliberately isolated from Package's own payment screen — this talks
// to ServiceOnlyBookingController's dedicated payment routes
// (createServicePaymentLink/confirmServicePayment), not the shared
// package draft flow. The key structural difference: Package has no
// real booking until payment succeeds (a cache-only draft, confirmed
// via a link_id); here the booking already exists (created 'pending',
// approved by the provider) — payment confirms against its real,
// already-known booking id instead.
export default function ServicePaymentModal({ visible, bookingId, onClose, onSuccess }: Props) {
  const insets = useSafeAreaInsets();

  const [loading, setLoading]         = useState(false);
  const [checkoutUrl, setCheckoutUrl] = useState<string | null>(null);
  const [checkingPay, setCheckingPay] = useState(false);
  const [downpayment, setDownpayment] = useState<number | null>(null);
  const [paid, setPaid]               = useState(false);
  const doneTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  // The parent may pass new onClose/onSuccess functions on every render. Kept
  // in refs so that can never restart the payment (which would create a second
  // payment link while the first is still open).
  const onCloseRef   = useRef(onClose);
  const onSuccessRef = useRef(onSuccess);
  onCloseRef.current   = onClose;
  onSuccessRef.current = onSuccess;
  const startedFor = useRef<string | null>(null);   // booking a link was already requested for, this open
  const verifying  = useRef(false);                 // a confirm is already running

  // Payment confirmed: show a short success moment (chime + confetti)
  // INSIDE the modal, then hand over to the parent. Calling onSuccess()
  // straight away would close the modal before anything could play.
  const finishPaid = useCallback(() => {
    setPaid(true);
    if (doneTimer.current) clearTimeout(doneTimer.current);
    doneTimer.current = setTimeout(() => onSuccessRef.current(), 2200);
  }, []);

  React.useEffect(() => () => { if (doneTimer.current) clearTimeout(doneTimer.current); }, []);

  // Fires once the modal becomes visible with a real booking id —
  // immediately requests a fresh payment link rather than waiting for
  // a separate "Start Payment" tap, since opening this modal at all
  // already represents that intent.
  const startPayment = useCallback(async () => {
    if (!bookingId) return;
    if (startedFor.current === bookingId) return;
    startedFor.current = bookingId;
    setLoading(true);
    try {
      const res = await bookingApi.createServicePaymentLink(bookingId);
      setDownpayment(res.data?.downpayment ?? null);
      setCheckoutUrl(res.data?.checkout_url ?? null);
    } catch (e: any) {
      startedFor.current = null;
      Alert.alert('Error', e?.response?.data?.message ?? 'Could not start payment. Please try again.');
      onCloseRef.current();
    } finally {
      setLoading(false);
    }
  }, [bookingId]);

  React.useEffect(() => {
    if (visible && bookingId) startPayment();
    if (!visible) { setCheckoutUrl(null); setDownpayment(null); setPaid(false); startedFor.current = null; verifying.current = false; }
  }, [visible, bookingId, startPayment]);

  // ── X button / Android back while WebView is open ──────────
  // Checks actual payment status before assuming anything — same
  // reasoning as PackageBookingScreen.tsx: the tourist may have
  // already completed payment right before tapping X.
  const handleWebViewClose = async () => {
    if (!bookingId || verifying.current) return;
    verifying.current = true;
    setCheckoutUrl(null);
    setCheckingPay(true);
    try {
      await bookingApi.confirmServicePayment(bookingId);
      setCheckingPay(false);
      finishPaid();
    } catch (e: any) {
      verifying.current = false;
      setCheckingPay(false);
      const msg = (e?.response?.data?.message ?? '').toLowerCase();
      if (msg.includes('expired')) {
        Alert.alert('⏱️ Session Expired', 'Your payment session has expired. You have not been charged.\n\nYou can try again anytime.', [{ text: 'OK', onPress: () => onCloseRef.current() }]);
      } else if (msg.includes('cancelled') || msg.includes('canceled')) {
        Alert.alert('❌ Payment Cancelled', 'You cancelled the payment. You have not been charged.', [{ text: 'OK', onPress: () => onCloseRef.current() }]);
      } else {
        Alert.alert('💳 Payment Not Completed', 'Your payment was not completed. You have not been charged.\n\nYou can try again anytime.', [{ text: 'OK', onPress: () => onCloseRef.current() }]);
      }
    }
  };

  // ── WebView navigation handler ──────────────────────────────
  // Same reasoning as PackageBookingScreen.tsx: PayMongo only ever
  // redirects to our own configured success_url/cancel_url — anything
  // else is still mid-checkout (bank 3DS pages, etc.) and should be
  // ignored. Retries a few times specifically on the success path,
  // since PayMongo's own backend can take a few seconds to finish
  // marking the payment as succeeded even after redirecting here.
  const handleWebViewNav = async (url: string) => {
    if (!bookingId) return;
    const reachedSuccessUrl = url.includes('/payment/success');
    const reachedCancelUrl  = url.includes('/payment/cancel');
    if (!reachedSuccessUrl && !reachedCancelUrl) return;
    // The checkout can report the redirect more than once — verify only once.
    if (verifying.current) return;
    verifying.current = true;

    setCheckoutUrl(null);
    setCheckingPay(true);

    const maxAttempts = reachedSuccessUrl ? 5 : 1;
    const retryDelayMs = 2500;

    for (let attempt = 1; attempt <= maxAttempts; attempt++) {
      try {
        await bookingApi.confirmServicePayment(bookingId);
        setCheckingPay(false);
        finishPaid();
        return;
      } catch (e: any) {
        const msg = (e?.response?.data?.message ?? '').toLowerCase();
        const isJustNotConfirmedYet = msg.includes('not completed yet');

        if (isJustNotConfirmedYet && attempt < maxAttempts) {
          await sleep(retryDelayMs);
          continue;
        }

        if (msg.includes('expired')) {
          Alert.alert('⏱️ Session Expired', 'Your payment session has expired. You have not been charged.\n\nPlease try again.', [{ text: 'OK', onPress: () => onCloseRef.current() }]);
        } else if (msg.includes('cancelled') || msg.includes('canceled')) {
          Alert.alert('❌ Payment Cancelled', 'You cancelled the payment. You have not been charged.', [{ text: 'OK', onPress: () => onCloseRef.current() }]);
        } else if (isJustNotConfirmedYet) {
          // Exhausted retries on the SUCCESS path specifically —
          // deliberately does not suggest trying again, since the
          // payment may well have gone through and just hasn't
          // finished confirming yet. A second attempt here risks a
          // real double-charge.
          Alert.alert(
            '⏳ Still Verifying Your Payment',
            "We're taking a bit longer than usual to confirm your payment. If you completed it, please do NOT pay again — check your bookings in a few minutes, or contact support with your payment reference.",
            [{ text: 'OK', onPress: () => onCloseRef.current() }]
          );
        } else {
          Alert.alert('⚠️ Payment Failed', e?.response?.data?.message ?? 'Your payment was not successful. You have not been charged.', [{ text: 'OK', onPress: () => onCloseRef.current() }]);
        }
        break;
      }
    }
    verifying.current = false;
    setCheckingPay(false);
  };

  return (
    <Modal visible={visible} animationType="slide" onRequestClose={checkoutUrl ? handleWebViewClose : () => onCloseRef.current()}>
      <View style={{ flex: 1, backgroundColor: T.bg }}>
        <LinearGradient colors={[T.coral, T.coralDark]} style={[s.header, { paddingTop: insets.top + 12 }]}>
          <TouchableOpacity onPress={checkoutUrl ? handleWebViewClose : () => onCloseRef.current()} style={s.backBtn}>
            <Ionicons name="close" size={22} color={T.white} />
          </TouchableOpacity>
          <Text style={s.headerTitle}>Payment</Text>
          <View style={{ width: 36 }} />
        </LinearGradient>

        {paid && (
          <View style={s.center}>
            <View style={s.paidCircle}><Ionicons name="checkmark" size={40} color={T.white} /></View>
            <Text style={s.paidTitle}>Payment Successful</Text>
            {downpayment != null && <Text style={s.paidAmt}>{formatPeso(downpayment)}</Text>}
          </View>
        )}

        {!paid && (loading || checkingPay) && (
          <View style={s.center}>
            <ActivityIndicator size="large" color={T.coral} />
            <Text style={s.loadingTxt}>{checkingPay ? 'Verifying your payment…' : 'Preparing payment…'}</Text>
          </View>
        )}

        {!paid && !loading && !checkingPay && checkoutUrl && (
          <>
            {downpayment != null && (
              <View style={s.amountBar}>
                <Text style={s.amountLabel}>Downpayment (20%)</Text>
                <Text style={s.amountVal}>{formatPeso(downpayment)}</Text>
              </View>
            )}
            <WebView
              source={{ uri: checkoutUrl }}
              onNavigationStateChange={(navState) => handleWebViewNav(navState.url)}
              startInLoadingState
              renderLoading={() => (
                <View style={s.center}><ActivityIndicator size="large" color={T.coral} /></View>
              )}
              // Same fix as PackageBookingScreen.tsx — PayMongo's own
              // hosted checkout page renders too wide for the WebView
              // by default, forcing horizontal scrolling to see the QR
              // code. Injected before content loads so it applies from
              // the very first paint.
              injectedJavaScriptBeforeContentLoaded={`
                (function() {
                  var meta = document.querySelector('meta[name="viewport"]');
                  if (!meta) {
                    meta = document.createElement('meta');
                    meta.name = 'viewport';
                    document.getElementsByTagName('head')[0].appendChild(meta);
                  }
                  meta.content = 'width=device-width, initial-scale=1, maximum-scale=1';
                })();
                true;
              `}
            />
          </>
        )}

        {paid && <PaymentCelebration />}
      </View>
    </Modal>
  );
}

const s = StyleSheet.create({
  header:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingBottom: 16 },
  headerTitle: { color: T.white, fontWeight: '800', fontSize: 17 },
  backBtn:     { width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },
  center:      { flex: 1, justifyContent: 'center', alignItems: 'center', gap: 12 },
  paidCircle:  { width: 72, height: 72, borderRadius: 36, backgroundColor: T.teal, justifyContent: 'center', alignItems: 'center' },
  paidTitle:   { fontSize: 15, fontWeight: '600', color: T.ink3 },
  paidAmt:     { fontSize: 32, fontWeight: '800', color: T.ink },
  loadingTxt:  { fontSize: 13, color: T.ink3, fontWeight: '600' },
  amountBar:   { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', backgroundColor: T.teal + '12', paddingHorizontal: 16, paddingVertical: 12 },
  amountLabel: { fontSize: 13, color: T.teal, fontWeight: '700' },
  amountVal:   { fontSize: 16, color: T.teal, fontWeight: '800' },
});