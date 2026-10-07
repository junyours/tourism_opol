import { useEffect, useRef } from 'react';
import { AppState, Alert } from 'react-native';
import { router } from 'expo-router';
import { bookingApi } from '../services/api'; // adjust if your api file lives elsewhere

/**
 * If the app was closed, reloaded or killed while the tourist paid in
 * GCash / Maya / QR, the booking never got created on the app side.
 * This asks the server to finish any paid-but-unconfirmed package payments
 * on launch and whenever the app returns to the foreground.
 */
export function useRecoverPendingPayments(enabled: boolean = true) {
  const busy = useRef(false);

  useEffect(() => {
    if (!enabled) return;

    const check = async () => {
      if (busy.current) return;
      busy.current = true;
      try {
        const res = await bookingApi.recoverPendingPackagePayments();
        const found = res.data?.recovered ?? [];
        if (found.length > 0) {
          Alert.alert(
            'Payment received',
            found.length === 1
              ? 'Your payment went through and your booking is now confirmed.'
              : `${found.length} payments went through and your bookings are now confirmed.`,
            [{ text: 'View bookings', onPress: () => router.push('/(tourist)/bookings' as any) },
             { text: 'OK', style: 'cancel' }],
          );
        }
      } catch {
        // Silent: this is a background safety net, not a user action.
      } finally {
        busy.current = false;
      }
    };

    check();
    const sub = AppState.addEventListener('change', s => { if (s === 'active') check(); });
    return () => sub.remove();
  }, [enabled]);
}