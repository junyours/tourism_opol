import React, { useState, useCallback, useEffect, useRef } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity, ScrollView,
  ActivityIndicator, Alert,
} from 'react-native';
import { WebView } from 'react-native-webview';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router, useLocalSearchParams, useFocusEffect } from 'expo-router';
import { bookingApi } from '../../../services/api';
import ViewRouteModal from './ViewRouteModal';
import ResubmitCustomServiceModal from './ResubmitCustomServiceModal';
import ChangeGuideModal from './ChangeGuideModal';
import AddCustomServiceModal from './AddCustomServiceModal';
import TermsModal from '../.././../../src/components/TermsModal';
import { T, fmtDate, displayDate, formatPeso } from './bookingShared';
import PaymentCelebration from '../../../../components/PaymentCelebration';

const STATUS_COLORS: Record<string, string> = {
  pending:   '#f59e0b',
  approved:  T.success,
  // A custom tour's status after its GUIDE accepts (still awaiting the
  // services' providers and payment) — was missing, so it fell back to
  // the generic grey with no icon.
  accepted:  T.success,
  rejected:  '#ef4444',
  completed: '#6366f1',
  paid:      '#10b981',
  // partially_paid didn't exist when this screen was first built —
  // service-only bookings can reach this state (20% downpayment paid,
  // remainder settled separately) but full "paid" never applies to
  // them. Falls back to T.ink3 without this entry; added so it gets a
  // real color instead of just the generic fallback.
  partially_paid: T.blue,
  // Distinct from 'rejected' (confirmed real value from
  // ServiceOnlyBookingController::cancel()) — a provider's decision vs.
  // the booking simply being given up on. Neutral gray, not red.
  cancelled: '#9ca3af',
};

// Per-service approve/reject status badges — distinct from
// STATUS_COLORS above, which is for the booking's own OVERALL status.
// Only ever pending/approved/rejected, unlike the booking-level status
// which also includes completed/partially_paid/paid.
const SERVICE_STATUS_META: Record<string, { label: string; color: string; bg: string }> = {
  pending:  { label: 'Pending',  color: '#d97706', bg: 'rgba(217,119,6,0.1)' },
  approved: { label: 'Approved', color: T.success,  bg: T.success + '15' },
  rejected: { label: 'Rejected', color: '#dc2626',  bg: 'rgba(220,38,38,0.1)' },
  // A custom tour's service the admin has marked as delivered
  completed: { label: 'Completed', color: '#7c3aed', bg: 'rgba(124,58,237,0.1)' },
};

const STATUS_ICONS: Record<string, string> = {
  pending:   'time-outline',
  approved:  'checkmark-circle-outline',
  accepted:  'checkmark-circle-outline',
  rejected:  'close-circle-outline',
  completed: 'trophy-outline',
  paid:      'card-outline',
  partially_paid: 'card-outline',
  cancelled: 'ban-outline',
};

const TYPE_LABELS: Record<string, string> = {
  package:      '🗺️ Package',
  custom:       '✏️ Custom',
  service_only: '⚙️ Service Only',
};

// Converts a raw 'HH:MM:SS' or 'HH:MM' time string (as stored/returned
// by the backend) into a readable 12-hour format like '6:00 AM' — the
// raw stored format isn't something a tourist reading their own
// booking details should have to parse themselves.
function formatTime12h(time: string): string {
  const [hStr, mStr] = time.split(':');
  const h24 = parseInt(hStr, 10);
  const period = h24 < 12 ? 'AM' : 'PM';
  const h12 = h24 % 12 === 0 ? 12 : h24 % 12;
  return `${h12}:${mStr} ${period}`;
}

// ── Auto-cancel countdown ────────────────────────────────────
// Only meaningful for a service_only booking still in 'pending'
// (awaiting provider approval, no payment made yet). Mirrors the same
// 12h deadline the backend's bookings:auto-cancel-pending command
// enforces (deadline = created_at + 12h), and the same tick-once-a-
// minute pattern used on the provider-side screen and the web admin/
// barangay pages.
function useCountdown(createdAt: string | null | undefined) {
  const [now, setNow] = useState(() => Date.now());

  useEffect(() => {
    if (!createdAt) return;
    const interval = setInterval(() => setNow(Date.now()), 60000);
    return () => clearInterval(interval);
  }, [createdAt]);

  if (!createdAt) return null;
  const deadlineMs = new Date(createdAt).getTime() + 12 * 60 * 60 * 1000;
  const diffMs = deadlineMs - now;

  if (diffMs <= 0) {
    return { label: 'Expired', urgent: true, expired: true };
  }

  const totalMinutes = Math.floor(diffMs / 60000);
  const hours = Math.floor(totalMinutes / 60);
  const minutes = totalMinutes % 60;
  const label = hours > 0 ? `${hours}h ${minutes}m left` : `${minutes}m left`;
  return { label, urgent: hours < 2, expired: false };
}

// Approved and ready to pay: live countdown to the payment deadline (48 h from
// approval), after which the booking is cancelled automatically.
function PaymentDueBanner({ dueAt }: { dueAt: string | null | undefined }) {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    if (!dueAt) return;
    const i = setInterval(() => setNow(Date.now()), 60000);
    return () => clearInterval(i);
  }, [dueAt]);
  if (!dueAt) return null;
  const diff = new Date(dueAt).getTime() - now;
  const mins = Math.max(0, Math.floor(diff / 60000));
  const h = Math.floor(mins / 60), m = mins % 60;
  const label = diff <= 0 ? 'any moment' : h > 0 ? `${h}h ${m}m` : `${m}m`;
  const urgent = diff < 6 * 3600000;
  const color = urgent ? '#dc2626' : '#b45309';
  return (
    <View style={[s.timerBanner, urgent && s.timerBannerUrgent]}>
      <Ionicons name="hourglass-outline" size={15} color={color} />
      <Text style={[s.timerBannerTxt, { color }]}>
        Pay within {label} or this booking is cancelled automatically
      </Text>
    </View>
  );
}

function AutoCancelTimerBanner({ createdAt }: { createdAt: string | null | undefined }) {
  const countdown = useCountdown(createdAt);
  if (!countdown) return null;
  return (
    <View style={[s.timerBanner, countdown.urgent && s.timerBannerUrgent]}>
      <Ionicons name="hourglass-outline" size={15} color={countdown.urgent ? '#dc2626' : '#b45309'} />
      <Text style={[s.timerBannerTxt, { color: countdown.urgent ? '#dc2626' : '#b45309' }]}>
        Auto-cancels in {countdown.label} if the provider doesn't respond
      </Text>
    </View>
  );
}

// Custom tour: live "auto-rejects in …" for ONE part still waiting for an answer
// (the guide, or a service). iso is that part's deadline.
function RespondCountdown({ iso }: { iso: string }) {
  const countdown = useCountdown(new Date(new Date(iso).getTime() - 12 * 60 * 60 * 1000).toISOString());
  if (!countdown) return null;
  return (
    <Text style={[s.svcRateSub, { marginTop: 2, fontWeight: '700', color: countdown.urgent ? '#dc2626' : '#b45309' }]}>
      ⏳ {countdown.expired ? 'Time is up — being auto-rejected' : `Auto-rejects in ${countdown.label}`}
    </Text>
  );
}

export default function BookingDetailScreen() {
  const insets = useSafeAreaInsets();
  const { id } = useLocalSearchParams<{ id: string }>();

  const [booking,      setBooking]      = useState<any>(null);
  const [loading,      setLoading]      = useState(true);
  const [resubmitting, setResubmitting] = useState(false);
  // Tracks which specific service (by id) currently has a
  // resubmit/remove action in flight — lets each rejected service's
  // own buttons show their own loading state independently, rather
  // than one shared spinner disabling every service's buttons at once.
  const [actingOnServiceId, setActingOnServiceId] = useState<string | null>(null);
  // Custom tour: the declined service currently being edited for resubmit
  const [resubmitSvc, setResubmitSvc] = useState<any | null>(null);
  const [resubmittingSvc, setResubmittingSvc] = useState(false);
  // Custom tour: choosing a different guide, or adding / swapping a service
  const [changeGuideOpen, setChangeGuideOpen] = useState(false);
  const [changingGuide, setChangingGuide] = useState(false);
  const [svcPickerOpen, setSvcPickerOpen] = useState(false);
  const [swapOutId, setSwapOutId] = useState<string | null>(null);   // the declined service being swapped out (null = plain add)
  const [newSvc, setNewSvc] = useState<any | null>(null);            // the service picked, waiting for its schedule
  const [addingSvc, setAddingSvc] = useState(false);
  const [expandedReasonId, setExpandedReasonId] = useState<string | null>(null);
  const [cancellingBooking, setCancellingBooking] = useState(false);
  const [routeModalVisible, setRouteModalVisible] = useState(false);
  const [payLoading,   setPayLoading]   = useState(false);
  const [checkoutUrl,  setCheckoutUrl]  = useState<string | null>(null);
  const [checkingPay,  setCheckingPay]  = useState(false);
  const [celebrate,    setCelebrate]    = useState(false);   // chime + confetti after a confirmed payment
  // Payment-detection helpers. The webhook can mark the booking paid BEFORE the
  // tourist returns to the app, so we detect the change ourselves, once.
  const payStartedRef  = useRef(false);   // true once the tourist tapped Pay on this screen
  const celebratedRef  = useRef(false);   // guards against celebrating twice
  const lastStatusRef  = useRef<string | null>(null);
  const celebrateTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const celebratePaid = useCallback(() => {
    if (celebratedRef.current) return;
    celebratedRef.current = true;
    setCelebrate(true);
    // Let the chime and confetti play before the dialog covers the screen.
    celebrateTimer.current = setTimeout(() => Alert.alert('✅ Payment Confirmed!', 'Your booking is now paid.'), 1800);
  }, []);
  useEffect(() => () => { if (celebrateTimer.current) clearTimeout(celebrateTimer.current); }, []);

  // ── Payment Terms gate ───────────────────────────────────
  // The "Pay 20% Downpayment" / "Proceed to Payment" button below is
  // this screen's actual payment trigger (unlike PackageBookingScreen,
  // where payment happens immediately at booking creation, here it
  // only becomes possible AFTER a provider has approved). Gated the
  // same checkbox+modal way, using TermsModal's generic 'payment' type
  // rather than 'booking' — 'booking' is written specifically for
  // package/guide bookings ("Guide Availability," "Guide
  // Reassignment"), which doesn't fit a service_only or custom
  // booking with no guide involved at all.
  const [termsAgreed,    setTermsAgreed]    = useState(false);
  const [showTermsModal, setShowTermsModal] = useState(false);

  // Spinner only on the very first load — refocusing the screen (back from
  // payment, a modal, etc.) refreshes quietly instead of blanking the page.
  const loadedOnce = useRef(false);
  const loadSeq = useRef(0);
  const load = useCallback(async () => {
    const seq = ++loadSeq.current;
    try {
      const res = await bookingApi.mine();
      if (seq !== loadSeq.current) return;   // a newer load already answered
      const all = res.data?.data ?? [];
      const found = all.find((b: any) => b.id === id);
      const before = lastStatusRef.current;
      lastStatusRef.current = found?.status ?? null;
      setBooking(found ?? null);
      // Paid while we were away (webhook beat us) → still celebrate.
      if (payStartedRef.current && before && before !== 'paid' && found?.status === 'paid') {
        celebratePaid();
      }
    } catch (e) { console.warn('BookingDetail load error', e); }
    finally { loadedOnce.current = true; setLoading(false); }
  }, [id, celebratePaid]);

  // Refetch every time this screen regains focus (e.g. returning from
  // payment, or navigating back into it), not just on first mount.
  useFocusEffect(
    useCallback(() => {
      if (!loadedOnce.current) setLoading(true);
      load();
    }, [load])
  );

  // While the PayMongo page is open, quietly watch for the booking turning paid.
  // A QR payment made in an e-wallet app never redirects the WebView, so without
  // this the tourist would sit on the checkout page after the webhook has paid.
  useEffect(() => {
    if (!checkoutUrl) return;
    let busy = false;
    const timer = setInterval(async () => {
      if (busy) return;   // don't stack requests on a slow connection
      busy = true;
      try {
        const res = await bookingApi.mine();
        const found = (res.data?.data ?? []).find((b: any) => b.id === id);
        if (found && (found.status === 'paid' || found.status === 'partially_paid')) {
          lastStatusRef.current = found.status;
          setBooking(found);
          setCheckoutUrl(null);
          celebratePaid();
        }
      } catch {} finally { busy = false; }
    }, 4000);
    return () => clearInterval(timer);
  }, [checkoutUrl, id, celebratePaid]);

  // ── Exit to bookings list — used by the X button ──────────
  const handleClose = () => {
    router.replace('/(tourist)/bookings' as any);
  };

  const handleResubmit = async () => {
    Alert.alert('Resubmit Booking', 'Are you sure you want to resubmit this booking?', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Resubmit',
        onPress: async () => {
          setResubmitting(true);
          try {
            await bookingApi.resubmit(id!);
            await load();
            Alert.alert('Success', 'Booking resubmitted successfully!');
          } catch (e: any) {
            Alert.alert('Error', e?.response?.data?.message ?? 'Failed to resubmit.');
          } finally { setResubmitting(false); }
        },
      },
    ]);
  };

  // ── Per-service rejection resolution (service_only only) ───────
  // Distinct from handleResubmit above, which operates on the whole
  // booking's single status — these three act on ONE specific
  // service within a combined booking, since a combined booking can
  // include services from different providers, each with their own
  // independent approve/reject decision (see BookingServiceStatus).
  const handleResubmitService = (serviceId: string, serviceName: string) => {
    // Navigates to the full date/time/route/group-size flow instead of
    // silently resending whatever just got rejected — a provider who
    // rejected for "not available this date" would likely just reject
    // the exact same request again if nothing about it actually
    // changed. No confirmation alert needed first; arriving at a full
    // form to fill in is itself a clear, deliberate action.
    router.push({
      pathname: '/(tourist)/bookings/ServiceBookingScreen',
      params: { resubmitBookingId: id, resubmitServiceId: serviceId },
    } as any);
  };

  const handleRemoveService = (serviceId: string, serviceName: string) => {
    Alert.alert(
      'Remove This Service?',
      `${serviceName} will be dropped from this booking. If it's the only service left, the whole booking will be cancelled instead.`,
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: 'Remove', style: 'destructive',
          onPress: async () => {
            setActingOnServiceId(serviceId);
            try {
              const res = await bookingApi.removeService(id!, serviceId);
              await load();
              Alert.alert('Done', res.data?.message ?? 'Service removed.');
            } catch (e: any) {
              Alert.alert('Error', e?.response?.data?.message ?? 'Failed to remove service.');
            } finally { setActingOnServiceId(null); }
          },
        },
      ]
    );
  };

  // Custom tour: drops a declined (or unanswered) service and takes its
  // cost off the total, so the booking isn't stuck waiting on something
  // that will never be approved.
  const handleRemoveCustomService = (serviceId: string, serviceName: string) => {
    Alert.alert(
      'Remove This Service?',
      `${serviceName} will be removed from your tour and its cost taken off your total.`,
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: 'Remove', style: 'destructive',
          onPress: async () => {
            setActingOnServiceId(serviceId);
            try {
              const res = await bookingApi.removeCustomService(id!, serviceId);
              await load();
              Alert.alert('Done', res.data?.message ?? 'Service removed.');
            } catch (e: any) {
              Alert.alert('Error', e?.response?.data?.message ?? 'Failed to remove service.');
            } finally { setActingOnServiceId(null); }
          },
        },
      ]
    );
  };

  // Custom tour: "responds by" text for the 12-hour rule.
  const fmtRespondBy = (iso?: string | null) =>
    iso ? new Date(iso).toLocaleString('en-PH', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';

  // Custom tour: hand a rejected (or auto-rejected) tour to a different guide.
  const submitChangeGuide = async (guideId: string) => {
    setChangingGuide(true);
    try {
      const res = await bookingApi.changeCustomGuide(id!, guideId);
      setChangeGuideOpen(false);
      await load();
      Alert.alert('Sent', res.data?.message ?? 'Sent to the new guide.');
    } catch (e: any) {
      Alert.alert('Could not change guide', e?.response?.data?.message ?? 'Please try again.');
    } finally { setChangingGuide(false); }
  };

  // Custom tour: add a service, or swap a declined one for a different service.
  const submitAddService = async (details: Record<string, any>) => {
    if (!newSvc) return;
    setAddingSvc(true);
    try {
      const res = await bookingApi.addCustomService(id!, newSvc.id, details, swapOutId ?? undefined);
      setNewSvc(null);
      setSwapOutId(null);
      await load();
      Alert.alert('Done', res.data?.message ?? 'Service added.');
    } catch (e: any) {
      Alert.alert('Could not add service', e?.response?.data?.message ?? 'Please check your entries and try again.');
    } finally { setAddingSvc(false); }
  };

  // Custom tour: sends a declined service back to the same provider with
  // whatever the tourist just changed (date/time/route, or check-in/out).
  const submitCustomServiceResubmit = async (details: Record<string, any>) => {
    if (!resubmitSvc) return;
    setResubmittingSvc(true);
    try {
      const res = await bookingApi.resubmitCustomService(id!, resubmitSvc.id, details);
      setResubmitSvc(null);
      await load();
      Alert.alert('Resubmitted', res.data?.message ?? 'Sent back to the provider.');
    } catch (e: any) {
      Alert.alert('Could not resubmit', e?.response?.data?.message ?? 'Please check your entries and try again.');
    } finally { setResubmittingSvc(false); }
  };

  const handleCancelServiceOnly = () => {
    Alert.alert(
      'Cancel This Booking?',
      'This gives up on the whole booking, including any services that were already approved. This cannot be undone.',
      [
        { text: 'Keep Booking', style: 'cancel' },
        {
          text: 'Cancel Booking', style: 'destructive',
          onPress: async () => {
            setCancellingBooking(true);
            try {
              if (booking?.booking_type === 'custom') await bookingApi.cancelCustom(id!);
              else await bookingApi.cancelServiceOnly(id!);
              await load();
            } catch (e: any) {
              Alert.alert('Error', e?.response?.data?.message ?? 'Failed to cancel.');
            } finally { setCancellingBooking(false); }
          },
        },
      ]
    );
  };

  // ── Create PayMongo link and open WebView ─────────────────
  // service_only bookings use the dedicated createServicePaymentLink
  // endpoint (charges the correct 20% downpayment) instead of the
  // shared createPaymentLink (which charges the full total_price —
  // wrong for this booking type).
  //
  // FIX: custom bookings now ALSO need their own dedicated endpoint —
  // the new guide-approval flow uses status='accepted' after the guide
  // approves, but the shared createPaymentLink() only allows
  // status IN ('pending','approved'). Without this branch, every
  // custom booking's payment attempt would silently fail with a 404
  // the moment the guide approved it, since 'accepted' never matches
  // that shared endpoint's own status check.
  //
  // Package is the only type still on the original shared endpoint,
  // completely unaffected.
  const handleProceedToPayment = async () => {
    payStartedRef.current = true;
    celebratedRef.current = false;
    setPayLoading(true);
    try {
      const res = booking.booking_type === 'service_only'
        ? await bookingApi.createServicePaymentLink(id!)
        : booking.booking_type === 'custom'
          ? await bookingApi.createCustomPaymentLink(id!)
          : await bookingApi.createPaymentLink(id!);
      setCheckoutUrl(res.data.checkout_url);
    } catch (e: any) {
      const rawMessage = e?.response?.data?.message ?? '';

      // PayMongo rejects amounts below its own minimum (roughly ₱100
      // worth in centavos) — a real, recognizable case for a small
      // test booking's 20% downpayment, not a bug. Detected by the
      // amount/range wording PayMongo's own error uses, so this gets a
      // clear, specific explanation instead of the raw API text.
      const looksLikeAmountTooSmall = /amount/i.test(rawMessage) && /(between|minimum|at least|must be)/i.test(rawMessage);

      // Same protection as the booking submit flow — a raw technical
      // exception (database error, framework internals) should never
      // be shown to the tourist directly.
      const looksLikeRawError = /SQLSTATE|Illuminate\\|Symfony\\/.test(rawMessage);

      let title = 'Payment Error';
      let message = 'Could not start the payment process. Please try again in a moment.';

      if (looksLikeAmountTooSmall) {
        title = 'Amount Too Small';
        message = 'This booking\'s total is too small for an actual payment — PayMongo requires a minimum amount per transaction. This is usually only an issue with small test bookings.';
      } else if (e?.response?.status === 422 && !looksLikeRawError && rawMessage) {
        message = rawMessage;
      }

      Alert.alert(title, message);
    } finally { setPayLoading(false); }
  };

  // ── Pay button tap gate ─────────────────────────────────────
  // The pay button itself stays tappable even before the terms are
  // agreed to (no disabled state) — tapping it without having agreed
  // intercepts with a nudge alert offering to open the terms, instead
  // of silently doing nothing. Only actually proceeds to payment once
  // termsAgreed is already true.
  const handlePayPress = () => {
    if (!termsAgreed) {
      Alert.alert(
        'Review Payment Terms',
        'Please read and agree to the Payment Terms before proceeding.',
        [
          { text: 'Decline', style: 'cancel' },
          { text: 'Read Terms', onPress: () => setShowTermsModal(true) },
        ]
      );
      return;
    }
    handleProceedToPayment();
  };

  // ── Called when WebView navigates — check if payment done ─
  // Same branching as above: service_only checks/confirms against its
  // own dedicated endpoint, everything else keeps the original shared
  // one, completely untouched.
  const handleWebViewNav = async (url: string) => {
    // PayMongo redirects to success/cancel URL after payment
    if (
      url.includes('success') ||
      url.includes('paid') ||
      url.includes('payment_intent') ||
      url.includes('paymongo.com/success')
    ) {
      setCheckoutUrl(null);
      setCheckingPay(true);
      try {
        // FIX: same reasoning as handleProceedToPayment above — custom
        // bookings must use the dedicated endpoint here too. The
        // shared checkPaymentStatus() has no status filter to conflict
        // with (unlike createPaymentLink()), but it also has no idea
        // about the services attached to a custom booking — only
        // CustomBookingController::checkPaymentStatus() actually runs
        // blockServicesForBooking() for them. Using the shared one
        // would silently skip blocking any attached service's
        // availability at all.
        const res = booking.booking_type === 'service_only'
          ? await bookingApi.checkServicePaymentStatus(id!)
          : booking.booking_type === 'custom'
            ? await bookingApi.checkCustomPaymentStatus(id!)
            : await bookingApi.checkPayment(id!);
        if (res.data.status === 'paid' || res.data.status === 'partially_paid' || res.data.already_paid) {
          await load();
          celebratePaid();
        } else {
          Alert.alert('Processing', 'Payment is being processed. Please check back shortly.');
          await load();
        }
      } catch {
        Alert.alert('Error', 'Could not verify payment. Please try again.');
      } finally { setCheckingPay(false); }
    } else if (url.includes('cancel') || url.includes('failed')) {
      setCheckoutUrl(null);
      Alert.alert('Payment Cancelled', 'You cancelled the payment. You can try again anytime.');
    }
  };

  // ── WebView payment screen ────────────────────────────────
  if (checkoutUrl) {
    return (
      <View style={{ flex: 1 }}>
        <LinearGradient colors={[T.coral, T.coralDark]} style={[s.header, { paddingTop: insets.top + 12 }]}>
          <TouchableOpacity onPress={() => setCheckoutUrl(null)} style={s.backBtn}>
            <Ionicons name="close" size={22} color={T.white} />
          </TouchableOpacity>
          <Text style={s.headerTitle}>Payment</Text>
          <View style={{ width: 36 }} />
        </LinearGradient>
        <WebView
          source={{ uri: checkoutUrl }}
          onNavigationStateChange={(navState) => handleWebViewNav(navState.url)}
          startInLoadingState
          // Copied exactly from PackageBookingScreen.tsx's own, proven
          // working fix — my own earlier attempt here (forcing scale=1
          // and a flexbox centering hack) was a different, less
          // effective approach that didn't actually solve this. This is
          // the real one: PayMongo's own hosted checkout page renders
          // its text and QR code too large to fit the screen width,
          // forcing the tourist to scroll around just to see the full
          // QR code. Injected BEFORE the page's own content/scripts
          // run, so it takes effect from the very first paint rather
          // than fighting PayMongo's own viewport setup after the fact.
          injectedJavaScriptBeforeContentLoaded={`
            (function() {
              var meta = document.querySelector('meta[name="viewport"]');
              if (!meta) {
                meta = document.createElement('meta');
                meta.setAttribute('name', 'viewport');
                document.head && document.head.appendChild(meta);
              }
              meta.setAttribute('content', 'width=device-width, initial-scale=0.6, maximum-scale=2.0, user-scalable=yes');
            })();
            true;
          `}
          // Copied exactly from PackageBookingScreen.tsx. The top info
          // card has generous padding baked into PayMongo's own page,
          // pushing the QR code further down than the screen has room
          // for. We can't inspect PayMongo's actual HTML to target it by
          // class name, so instead of guessing selectors, this measures
          // every element's ACTUAL computed padding/margin once the
          // page has loaded and shrinks anything unusually large (over
          // 14px) to about 40% of its original size — reacting to real
          // rendered values rather than assumed class names, so it
          // should hold up even if PayMongo changes their page's markup
          // later. Runs once, a beat after load, to give the page's own
          // layout a moment to settle first.
          injectedJavaScript={`
            (function() {
              setTimeout(function() {
                var all = document.querySelectorAll('body *');
                for (var i = 0; i < all.length; i++) {
                  var el = all[i];
                  // Skip anything containing an image/canvas — almost
                  // certainly the QR code itself, or close to it. QR
                  // codes need a minimum white "quiet zone" border to
                  // stay scannable, so we deliberately leave padding
                  // around them alone rather than risk breaking that.
                  if (el.querySelector && el.querySelector('img, canvas, svg')) continue;
                  var cs = window.getComputedStyle(el);
                  ['paddingTop','paddingBottom','paddingLeft','paddingRight','marginTop','marginBottom'].forEach(function(prop) {
                    var val = parseFloat(cs[prop]);
                    if (val > 14) {
                      el.style[prop] = (val * 0.4) + 'px';
                    }
                  });
                }
              }, 400);

              // The page initially shows a collapsed "Payment Method"
              // selector with a Continue button — the QR code itself
              // only renders once the tourist taps to select/expand
              // that option. Rather than trying to shrink the top info
              // card at that exact moment (fragile without knowing
              // PayMongo's real markup or the precise timing of their
              // own expand animation), this watches for a QR-code-sized
              // image/canvas/svg to actually appear anywhere on the
              // page, and scrolls it fully into view the moment it
              // does — a much more reliable signal than guessing when
              // "expanded" happened. This is the actual auto-scroll
              // behavior Package already has and service_only was
              // missing entirely.
              var qrScrolledIntoView = false;
              var observer = new MutationObserver(function() {
                if (qrScrolledIntoView) return;
                var candidates = document.querySelectorAll('img, canvas, svg');
                for (var j = 0; j < candidates.length; j++) {
                  var el = candidates[j];
                  var rect = el.getBoundingClientRect();
                  // A QR code is roughly square and reasonably large —
                  // filters out small icons/logos (like the QRPh badge
                  // near the top) so we only react to the real code.
                  if (rect.width > 150 && rect.height > 150 && Math.abs(rect.width - rect.height) < 30) {
                    qrScrolledIntoView = true;
                    setTimeout(function() {
                      el.scrollIntoView({ block: 'center', behavior: 'smooth' });
                    }, 150);
                    break;
                  }
                }
              });
              observer.observe(document.body, { childList: true, subtree: true });
            })();
            true;
          `}
          // Android — scales the whole rendered page to fit the
          // WebView's width, as a fallback for pages that don't fully
          // respect the injected viewport meta tag above.
          scalesPageToFit
          renderLoading={() => (
            <View style={s.loadingRoot}>
              <ActivityIndicator size="large" color={T.coral} />
              <Text style={{ color: T.ink3, marginTop: 12, fontSize: 13 }}>Loading payment page...</Text>
            </View>
          )}
        />
      </View>
    );
  }

  if (loading || checkingPay) {
    return (
      <View style={s.loadingRoot}>
        <ActivityIndicator size="large" color={T.coral} />
        {checkingPay && <Text style={{ color: T.ink3, marginTop: 12, fontSize: 13 }}>Verifying payment...</Text>}
      </View>
    );
  }

  if (!booking) {
    return (
      <View style={s.loadingRoot}>
        <Text style={{ color: T.ink3, fontSize: 15 }}>Booking not found.</Text>
        <TouchableOpacity onPress={handleClose} style={{ marginTop: 16 }}>
          <Text style={{ color: T.coral, fontWeight: '700' }}>Go Back</Text>
        </TouchableOpacity>
      </View>
    );
  }

  // Package bookings auto-reassign to a new guide when declined — same
  // rule as the list card. The tourist doesn't need to act, so this shows
  // an amber "Reassigning Guide" treatment instead of a red "Rejected" one.
  const isReassigningPackage = booking.status === 'rejected' && booking.booking_type === 'package';

  // 'cancelled' is a real, distinct status (confirmed from
  // ServiceOnlyBookingController::cancel()) — falls through to
  // STATUS_COLORS/STATUS_ICONS['cancelled'] naturally, no detection
  // hack needed. Kept as its own flag only because the status note
  // text below still needs to distinguish it from a plain rejection.
  const isCancelled = booking.status === 'cancelled';

  const statusColor = isReassigningPackage ? '#f59e0b' : (STATUS_COLORS[booking.status] ?? T.ink3);
  const statusIcon  = isReassigningPackage ? 'sync-outline' : (STATUS_ICONS[booking.status] ?? 'ellipse-outline');
  const statusLabel = isReassigningPackage
    ? 'REASSIGNING GUIDE'
    // The tourist should still see "PARTIALLY PAID" here — the stored
    // status is 'paid' (the 20% downpayment IS the entire online-
    // payment obligation, from the system's own tracking perspective),
    // but the tourist still has 80% due in cash, and needs that
    // reflected in what THEY read, regardless of what value gets
    // stored or how the admin panel separately labels the same status.
    : (booking.status === 'paid' && booking.booking_type === 'service_only')
      ? 'PARTIALLY PAID'
      : booking.status.replace('_', ' ').toUpperCase();
  const isPaid      = booking.status === 'paid';

  // For the receipt card — only relevant when isPaid
  const groupSize    = Number(booking.group_size ?? 1);
  const totalPrice   = Number(booking.total_price ?? 0);
  const pricePerPax  = groupSize > 0 ? totalPrice / groupSize : totalPrice;

  // ── Fee breakdown — backend's formatBooking() returns fee_amount and
  // charged_amount via model accessors on TourGuideBooking. total_price is
  // the base tour cost; charged_amount is what actually got charged
  // (tour price + service fee) via PayMongo.
  const isServiceOnlyBooking = booking.booking_type === 'service_only';
  // A custom tour pays the same 20% downpayment (once the guide accepts)
  // that service_only does, so the two share the downpayment/fee display.
  const isCustomBooking = booking.booking_type === 'custom';
  const hasDownpayment  = isServiceOnlyBooking || isCustomBooking;
  // A custom tour needs the guide AND every service's provider to
  // approve before it can be paid. The guide's decision is the booking's
  // own status ('accepted'); each provider's is on its service row.
  const customSvcStatuses = isCustomBooking ? (booking.service_statuses ?? []) : [];
  // The GUIDE's own part of the tour — separate from the tour's overall status,
  // which also depends on the services (a tour stays Pending while the guide
  // has declined but other parts are still pending or approved).
  const guideState: 'pending' | 'accepted' | 'rejected' = isCustomBooking
    ? ((booking.guide_status as any) ?? (booking.status === 'accepted' ? 'accepted' : booking.status === 'rejected' ? 'rejected' : 'pending'))
    : 'pending';
  // Custom tour, once completed: the services the tourist hasn't rated yet (the
  // guide and each service are rated separately).
  const unratedCustomServices: any[] = isCustomBooking
    ? (booking.services ?? []).filter((x: any) => x && typeof x === 'object'
        && !(booking.my_service_ratings ?? []).some((r: any) => r.service_id === x.id))
    : [];
  // Parts of this unpaid booking that can no longer be honoured (archived /
  // switched-off / blocked service, or a guide taken by someone else) — sent by
  // the server. While any exist the tourist can't pay and must fix or cancel.
  const blockers: any[] = Array.isArray(booking.unavailable) ? booking.unavailable : [];
  const hasBlockers = blockers.length > 0
    && (isServiceOnlyBooking || isCustomBooking)
    && ['pending', 'approved', 'accepted'].includes(booking.status);
  const customReadyToPay  = isCustomBooking && booking.status === 'accepted'
    && customSvcStatuses.every((ss: any) => ss.status === 'approved');
  // Detects which service types are actually present, so the schedule
  // can be split into clearly-labeled sections instead of one generic
  // list mixing accommodation's check-in/check-out with transport's
  // own ride date/time — previously all shown as bare "Date"/"Start
  // Time" rows with no indication of which service each belonged to,
  // which is exactly what made a combined booking hard to read.
  const hasTransportService = (booking.service_statuses ?? []).some((ss: any) => ss.is_transport);
  const hasAccommodationService = isServiceOnlyBooking && (booking.service_statuses ?? []).some((ss: any) => !ss.is_transport);
  const serviceFee    = Number(booking.fee_amount ?? 0);
  const amountCharged = Number(booking.charged_amount ?? (totalPrice + serviceFee));

  const bookingLabel = booking.booking_type === 'package'
    ? booking.package?.name
    : booking.booking_type === 'service_only'
      ? (booking.services?.length > 0
          ? booking.services.map((s: any) => s.name).filter(Boolean).join(' + ')
          : '—')
      : 'Custom Tour';
  const paidAtLabel = booking.paid_at
    ? new Date(booking.paid_at).toLocaleString('en-PH', {
        month: 'short', day: 'numeric', year: 'numeric',
        hour: '2-digit', minute: '2-digit',
      })
    : null;
  // Date the booking was originally created — distinct from paid_at
  // (when payment cleared) and booking_date (the actual tour date).
  const bookedOnLabel = booking.created_at
    ? new Date(booking.created_at).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })
    : null;

  return (
    <View style={s.root}>
      {celebrate && <PaymentCelebration onDone={() => setCelebrate(false)} />}
      {/* Header */}
      <LinearGradient colors={[T.coral, T.coralDark]} style={[s.header, { paddingTop: insets.top + 12 }]}>
        <TouchableOpacity onPress={handleClose} style={s.backBtn}>
          <Ionicons name="close" size={22} color={T.white} />
        </TouchableOpacity>
        <Text style={s.headerTitle}>Booking Detail</Text>
        <View style={{ width: 36 }} />
      </LinearGradient>

      <ScrollView contentContainerStyle={s.list} showsVerticalScrollIndicator={false}>

        {/* Status banner */}
        <View style={[s.statusBanner, { backgroundColor: statusColor + '18', borderColor: statusColor }]}>
          <Ionicons name={statusIcon as any} size={28} color={statusColor} />
          <View style={{ flex: 1 }}>
            <Text style={[s.statusLabel, { color: statusColor }]}>{statusLabel}</Text>
            {booking.status === 'pending' && (
              <Text style={s.statusNote}>Waiting for approval from guide or provider.</Text>
            )}
            {booking.status === 'approved' && (
              <Text style={s.statusNote}>Your booking is approved! Proceed to payment below.</Text>
            )}
            {booking.status === 'rejected' && isReassigningPackage && (
              <Text style={s.statusNote}>We're finding you a new guide — no action needed on your part.</Text>
            )}
            {isCancelled && (booking.rejection_reason ?? '').startsWith('Auto-cancelled') && (booking.rejection_reason ?? '').includes('not paid') && (
              <Text style={s.statusNote}>This booking was automatically cancelled because it wasn't paid within 48 hours of approval. You were not charged.</Text>
            )}
            {isCancelled && (booking.rejection_reason ?? '').startsWith('Auto-cancelled') && !(booking.rejection_reason ?? '').includes('not paid') && (
              <Text style={s.statusNote}>This booking was automatically cancelled because the provider didn't respond in time. No payment was taken.</Text>
            )}
            {isCancelled && !(booking.rejection_reason ?? '').startsWith('Auto-cancelled') && (
              <Text style={s.statusNote}>You cancelled this booking.</Text>
            )}
            {booking.status === 'rejected' && !isReassigningPackage && !isServiceOnlyBooking && (
              <Text style={s.statusNote}>Your booking was rejected. You can resubmit below.</Text>
            )}
            {booking.status === 'rejected' && isServiceOnlyBooking && (
              <Text style={s.statusNote}>A service in this booking was rejected — see below for your options.</Text>
            )}
            {isCustomBooking && booking.status === 'pending' && (
              <Text style={s.statusNote}>Waiting for your guide and your service providers to approve.</Text>
            )}
            {isCustomBooking && booking.status === 'accepted' && !customReadyToPay && (
              <Text style={s.statusNote}>Your guide accepted. Waiting on your service providers — you can pay once they've all approved.</Text>
            )}
            {customReadyToPay && (
              <Text style={s.statusNote}>Your guide and every provider approved! You can now pay the 20% downpayment.</Text>
            )}
            {booking.status === 'paid' && !isServiceOnlyBooking && !isCustomBooking && (
              <Text style={s.statusNote}>Payment confirmed! Your tour is booked. 🎉</Text>
            )}
            {booking.status === 'paid' && isCustomBooking && (
              <Text style={s.statusNote}>20% downpayment confirmed! Your custom tour is booked. 🎉</Text>
            )}
            {booking.status === 'paid' && isServiceOnlyBooking && (
              <Text style={s.statusNote}>20% downpayment confirmed! The remainder is settled with your provider directly.</Text>
            )}
            {booking.status === 'completed' && (
              <Text style={s.statusNote}>
                {isServiceOnlyBooking
                  ? `Service completed! ${!booking.already_rated ? 'You can now rate these services.' : ''}`
                  : isCustomBooking
                    ? `Tour completed! ${(!booking.rating || unratedCustomServices.length > 0) ? 'You can now rate your guide and your services.' : ''}`
                    : `Tour completed! ${!booking.rating ? 'You can now rate your guide.' : ''}`}
              </Text>
            )}
          </View>
        </View>

        {/* Auto-cancel countdown — only meaningful for a service_only
            booking still in 'pending' (awaiting provider approval,
            before any payment). Mirrors the same 12h deadline the
            backend's bookings:auto-cancel-pending command enforces. */}
        {isServiceOnlyBooking && booking.status === 'pending' && (
          <AutoCancelTimerBanner createdAt={booking.created_at} />
        )}

        {/* Payment deadline — only while the booking is ready to pay */}
        {(isServiceOnlyBooking || isCustomBooking) && !!booking.payment_due_at
          && (booking.status === 'approved' || customReadyToPay) && (
          <PaymentDueBanner dueAt={booking.payment_due_at} />
        )}

        {/* ── Action needed: something is no longer available ──
            Sits right under the status banner so it is the first thing seen.
            Each problem has its own fix button; cancelling is the quiet
            last resort at the bottom. */}
        {hasBlockers && (
          <View style={s.blockCard}>
            <View style={s.blockHead}>
              <View style={s.blockIcon}>
                <Ionicons name="alert" size={20} color="#dc2626" />
              </View>
              <View style={{ flex: 1 }}>
                <Text style={s.blockTitle}>Action needed</Text>
                <Text style={s.blockSub}>Payment is paused. You have not been charged.</Text>
              </View>
            </View>

            {blockers.map((bl: any) => (
              <View key={`${bl.kind}-${bl.id}`} style={s.blockItem}>
                <View style={s.blockItemTop}>
                  <Ionicons
                    name={bl.kind === 'guide' ? 'person-outline' : 'business-outline'}
                    size={16}
                    color="#b91c1c"
                    style={{ marginTop: 1 }}
                  />
                  <Text style={s.blockReason}>{bl.reason}</Text>
                </View>
                {bl.kind === 'service' ? (
                  <TouchableOpacity
                    style={[s.blockFixBtn, actingOnServiceId === bl.id && { opacity: 0.5 }]}
                    disabled={actingOnServiceId === bl.id}
                    onPress={() => isCustomBooking ? handleRemoveCustomService(bl.id, bl.name) : handleRemoveService(bl.id, bl.name)}
                    activeOpacity={0.8}
                  >
                    {actingOnServiceId === bl.id
                      ? <ActivityIndicator size="small" color={T.teal} />
                      : <>
                          <Ionicons name="remove-circle-outline" size={16} color={T.teal} />
                          <Text style={s.blockFixTxt}>Remove this service</Text>
                        </>}
                  </TouchableOpacity>
                ) : (
                  <TouchableOpacity
                    style={s.blockFixBtn}
                    onPress={() => setChangeGuideOpen(true)}
                    activeOpacity={0.8}
                  >
                    <Ionicons name="swap-horizontal-outline" size={16} color={T.teal} />
                    <Text style={s.blockFixTxt}>Choose another guide</Text>
                  </TouchableOpacity>
                )}
              </View>
            ))}

            <View style={s.blockDivider} />
            <TouchableOpacity
              style={[s.blockCancelBtn, cancellingBooking && { opacity: 0.5 }]}
              disabled={cancellingBooking}
              onPress={handleCancelServiceOnly}
              activeOpacity={0.7}
            >
              {cancellingBooking
                ? <ActivityIndicator size="small" color="#dc2626" />
                : <>
                    <Ionicons name="close-circle-outline" size={16} color="#dc2626" />
                    <Text style={s.blockCancelTxt}>Cancel the whole booking instead</Text>
                  </>}
            </TouchableOpacity>
          </View>
        )}

        {/* ── Receipt card — only for paid bookings ──────────────
            Replaces the old paidBox + plain totalBox with a unified,
            itemized receipt look matching the post-payment success screen. */}
        {isPaid && (
          <View style={s.receiptCard}>
            <View style={s.paidStamp}>
              <Ionicons name="checkmark-circle" size={14} color="#10b981" />
              <Text style={s.paidStampTxt}>PAID</Text>
            </View>

            <Text style={s.receiptHeading}>Payment Receipt</Text>
            {paidAtLabel && <Text style={s.receiptDate}>{paidAtLabel}</Text>}

            <View style={s.dashedDivider} />

            {bookingLabel ? (
              <View style={s.lineRow}>
                <Text style={s.lineLabel}>{booking.booking_type === 'package' ? 'Package' : booking.booking_type === 'service_only' ? 'Service' : 'Tour'}</Text>
                <Text style={s.lineVal} numberOfLines={1}>{bookingLabel}</Text>
              </View>
            ) : null}

            {booking.guide_name && booking.guide_name !== '—' ? (
              <View style={s.lineRow}>
                <Text style={s.lineLabel}>Tour Guide</Text>
                <Text style={s.lineVal} numberOfLines={1}>{booking.guide_name}</Text>
              </View>
            ) : null}

            {isServiceOnlyBooking ? (
              <>
                {hasAccommodationService && (
                  <>
                    <View style={s.lineRow}>
                      <Text style={s.lineLabel}>Check-in</Text>
                      <Text style={s.lineVal}>{displayDate(booking.booking_date)}</Text>
                    </View>
                    {booking.end_date && (
                      <View style={s.lineRow}>
                        <Text style={s.lineLabel}>Check-out</Text>
                        <Text style={s.lineVal}>{displayDate(booking.end_date)}</Text>
                      </View>
                    )}
                  </>
                )}
                {hasTransportService && (
                  <>
                    <View style={s.lineRow}>
                      <Text style={s.lineLabel}>Ride Date</Text>
                      <Text style={s.lineVal}>{displayDate(booking.transport_date ?? booking.booking_date)}</Text>
                    </View>
                    {booking.start_time && (
                      <View style={s.lineRow}>
                        <Text style={s.lineLabel}>Time</Text>
                        <Text style={s.lineVal}>{formatTime12h(booking.start_time)}</Text>
                      </View>
                    )}
                  </>
                )}
              </>
            ) : (
              <View style={s.lineRow}>
                <Text style={s.lineLabel}>Tour Date</Text>
                <Text style={s.lineVal}>{displayDate(booking.booking_date)}</Text>
              </View>
            )}

            {bookedOnLabel && (
              <View style={s.lineRow}>
                <Text style={s.lineLabel}>Booked On</Text>
                <Text style={s.lineVal}>{bookedOnLabel}</Text>
              </View>
            )}

            <View style={s.dashedDivider} />

            <View style={s.lineRow}>
              <Text style={s.lineLabel}>Price per pax</Text>
              <Text style={s.lineVal}>{formatPeso(pricePerPax)}</Text>
            </View>
            <View style={s.lineRow}>
              <Text style={s.lineLabel}>Group size</Text>
              <Text style={s.lineVal}>× {groupSize} pax</Text>
            </View>

            <View style={s.dashedDivider} />

            {/* ── Fee breakdown ──
                service_only only ever charges a 20% downpayment at this
                stage, not the full total — shown as its own line so the
                fee/total below it visually makes sense (based on the
                downpayment, not the full booking value). */}
            <View style={s.lineRow}>
              <Text style={s.lineLabel}>{hasDownpayment ? 'Booking Total' : 'Tour Price'}</Text>
              <Text style={s.lineVal}>{formatPeso(totalPrice)}</Text>
            </View>
            {hasDownpayment && (
              <View style={s.lineRow}>
                <Text style={s.lineLabel}>Downpayment (20%)</Text>
                <Text style={s.lineVal}>{formatPeso(totalPrice * 0.2)}</Text>
              </View>
            )}
            <View style={s.lineRow}>
              <Text style={s.lineLabel}>Service Fee</Text>
              <Text style={s.lineVal}>{formatPeso(serviceFee)}</Text>
            </View>

            <View style={s.dashedDivider} />

            <View style={s.totalLineRow}>
              <Text style={s.totalLineLabel}>{hasDownpayment ? 'TOTAL PAID (DOWNPAYMENT)' : 'TOTAL PAID'}</Text>
              <Text style={s.totalLineVal}>{formatPeso(amountCharged)}</Text>
            </View>

            <View style={s.dashedDivider} />

            <View style={s.refRow}>
              <Text style={s.refLabel}>Booking Reference</Text>
              <Text style={s.refVal}>{booking.id}</Text>
            </View>
            {booking.payment_reference ? (
              <View style={[s.refRow, { marginTop: 8 }]}>
                <Text style={s.refLabel}>Payment Reference</Text>
                <Text style={s.refVal}>{booking.payment_reference}</Text>
              </View>
            ) : null}
          </View>
        )}

        {/* Rejection reason — reframed as "no action needed" for package
            auto-reassign, same amber-tinted treatment as the list card. */}
        {booking.status === 'rejected' && booking.rejection_reason && (
          <View style={[s.rejectionBox, isReassigningPackage && s.reassignBox]}>
            <View style={s.rejectionHeader}>
              <Ionicons
                name={isReassigningPackage ? 'sync-outline' : 'alert-circle'}
                size={16}
                color={isReassigningPackage ? '#b45309' : '#ef4444'}
              />
              <Text style={[s.rejectionTitle, isReassigningPackage && { color: '#b45309' }]}>
                {isReassigningPackage ? 'Reassigning Guide' : 'Rejection Reason'}
              </Text>
            </View>
            <Text style={[s.rejectionReason, isReassigningPackage && { color: '#92610a' }]}>
              {isReassigningPackage
                ? `We're finding you a new guide — no action needed. Previous guide's note: ${booking.rejection_reason}`
                : booking.rejection_reason}
            </Text>
          </View>
        )}

        {/* Per-service rejection resolution — service_only only. A
            combined booking can include services from DIFFERENT
            providers, each with their own independent decision (see
            BookingServiceStatus), so the booking's overall status
            being 'rejected' doesn't mean every service was rejected —
            only that at least one was. Each rejected service gets its
            own resubmit/remove choice here, rather than one action for
            the whole booking. */}
        {isServiceOnlyBooking && booking.status === 'rejected' && (booking.service_statuses ?? []).some((ss: any) => ss.status === 'rejected') && (
          <View style={s.rejectionBox}>
            <View style={s.rejectionHeader}>
              <Ionicons name="alert-circle" size={16} color="#ef4444" />
              <Text style={s.rejectionTitle}>
                {(booking.service_statuses ?? []).filter((ss: any) => ss.status === 'rejected').length > 1
                  ? 'Some Services Were Rejected'
                  : 'A Service Was Rejected'}
              </Text>
            </View>

            {(booking.service_statuses ?? [])
              .filter((ss: any) => ss.status === 'rejected')
              .map((ss: any) => (
                <View key={ss.service_id} style={s.rejectedServiceCard}>
                  <Text style={s.rejectedServiceName}>{ss.service_name}</Text>
                  <TouchableOpacity
                    onPress={() => setExpandedReasonId(id => id === ss.service_id ? null : ss.service_id)}
                    activeOpacity={0.7}
                    style={{ marginTop: 6 }}
                  >
                    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 4 }}>
                      <Ionicons name={expandedReasonId === ss.service_id ? 'chevron-up' : 'chevron-down'} size={13} color="#ef4444" />
                      <Text style={s.viewReasonLink}>
                        {expandedReasonId === ss.service_id ? 'Hide Reason' : 'View Reason'}
                      </Text>
                    </View>
                    {expandedReasonId === ss.service_id && (
                      <Text style={s.rejectionReason}>
                        {ss.rejection_reason || 'No reason was provided.'}
                      </Text>
                    )}
                  </TouchableOpacity>
                  <View style={s.rejectedServiceBtnRow}>
                    <TouchableOpacity
                      style={[s.rejectedServiceBtn, s.resubmitServiceBtn]}
                      onPress={() => handleResubmitService(ss.service_id, ss.service_name)}
                      disabled={actingOnServiceId === ss.service_id}
                    >
                      {actingOnServiceId === ss.service_id
                        ? <ActivityIndicator size="small" color={T.teal} />
                        : <>
                            <Ionicons name="refresh-outline" size={14} color={T.teal} />
                            <Text style={[s.rejectedServiceBtnTxt, { color: T.teal }]}>Resubmit</Text>
                          </>
                      }
                    </TouchableOpacity>
                    <TouchableOpacity
                      style={[s.rejectedServiceBtn, s.removeServiceBtn]}
                      onPress={() => handleRemoveService(ss.service_id, ss.service_name)}
                      disabled={actingOnServiceId === ss.service_id}
                    >
                      {actingOnServiceId === ss.service_id
                        ? <ActivityIndicator size="small" color="#ef4444" />
                        : <>
                            <Ionicons name="close-circle-outline" size={14} color="#ef4444" />
                            <Text style={[s.rejectedServiceBtnTxt, { color: '#ef4444' }]}>Remove</Text>
                          </>
                      }
                    </TouchableOpacity>
                  </View>
                </View>
              ))}

            <TouchableOpacity
              style={s.cancelWholeBookingBtn}
              onPress={handleCancelServiceOnly}
              disabled={cancellingBooking}
            >
              {cancellingBooking
                ? <ActivityIndicator size="small" color={T.ink3} />
                : <Text style={s.cancelWholeBookingBtnTxt}>Cancel Whole Booking Instead</Text>
              }
            </TouchableOpacity>
          </View>
        )}

        {/* Merged Booking Info + Schedule into one section — these were
            two separate cards, each paying its own padding/title/gap
            overhead for what's really just a longer list of metadata
            rows. Reference ID shortened to 8 chars — the full UUID was
            wrapping to 2 lines and wasn't more useful than a short,
            still-unique-enough reference for support purposes. */}
        {!isPaid && (
          <View style={s.section}>
            <Text style={s.sectionTitle}>Booking Info</Text>
            <View style={s.row}><Text style={s.label}>Type</Text><Text style={s.val}>{TYPE_LABELS[booking.booking_type] ?? booking.booking_type}</Text></View>
            {bookedOnLabel && (
              <View style={s.row}><Text style={s.label}>Booked On</Text><Text style={s.val}>{bookedOnLabel}</Text></View>
            )}
            <View style={s.row}><Text style={s.label}>Reference</Text><Text style={[s.val, { fontSize: 11, color: T.ink3 }]}>{booking.id.slice(0, 8)}</Text></View>
            {isServiceOnlyBooking ? (
              <>
                {hasAccommodationService && (
                  <View style={s.scheduleSubSection}>
                    <Text style={s.scheduleSubTitle}>🏨 Accommodation</Text>
                    <View style={s.row}><Text style={s.label}>Check-in</Text><Text style={s.val}>{displayDate(booking.booking_date)}</Text></View>
                    {booking.end_date && <View style={s.row}><Text style={s.label}>Check-out</Text><Text style={s.val}>{displayDate(booking.end_date)}</Text></View>}
                  </View>
                )}
                {hasTransportService && (
                  <View style={s.scheduleSubSection}>
                    <Text style={s.scheduleSubTitle}>🚗 Transportation</Text>
                    <View style={s.row}><Text style={s.label}>Ride Date</Text><Text style={s.val}>{displayDate(booking.transport_date ?? booking.booking_date)}</Text></View>
                    {booking.start_time && <View style={s.row}><Text style={s.label}>Time</Text><Text style={s.val}>{formatTime12h(booking.start_time)}</Text></View>}
                  </View>
                )}
              </>
            ) : (
              <>
                <View style={s.row}><Text style={s.label}>Date</Text><Text style={s.val}>{displayDate(booking.booking_date)}</Text></View>
                {booking.end_date && <View style={s.row}><Text style={s.label}>End Date</Text><Text style={s.val}>{displayDate(booking.end_date)}</Text></View>}
                {booking.start_time && <View style={s.row}><Text style={s.label}>Start Time</Text><Text style={s.val}>{formatTime12h(booking.start_time)}</Text></View>}
              </>
            )}
            {booking.group_size && <View style={s.row}><Text style={s.label}>Group Size</Text><Text style={s.val}>{booking.group_size} pax</Text></View>}
            {/* Excludes service_only — for that type, meeting_point
                holds the route JSON (see ServiceBookingScreen.tsx's
                submit payload), not a plain-text location, and the
                dedicated "View Selected Route" button below already
                shows it properly as a real map instead of raw text. */}
            {booking.meeting_point && !isServiceOnlyBooking && <View style={s.row}><Text style={s.label}>Meeting Point</Text><Text style={s.val}>{booking.meeting_point}</Text></View>}
          </View>
        )}

        {/* Package details — hidden for paid (already shown in receipt) */}
        {!isPaid && booking.booking_type === 'package' && booking.package && (
          <View style={s.section}>
            <Text style={s.sectionTitle}>Package</Text>
            <View style={s.row}><Text style={s.label}>Name</Text><Text style={s.val}>{booking.package.name}</Text></View>
            {booking.package.inclusions && (
              <View style={s.row}><Text style={s.label}>Inclusions</Text><Text style={s.val}>{booking.package.inclusions}</Text></View>
            )}
            {booking.package.duration_days && (
              <View style={s.row}><Text style={s.label}>Duration</Text><Text style={s.val}>{booking.package.duration_days} day(s)</Text></View>
            )}
          </View>
        )}

        {/* Custom: per-day itinerary — replaces the old flat spot list
            (which only ever showed generic "Spot 1", "Spot 2" labels,
            not real names, and had no day breakdown at all). Falls
            back to that old flat list only if a booking genuinely has
            no itinerary data (e.g. a single-day custom booking created
            before this feature existed). */}
        {booking.booking_type === 'custom' && Array.isArray(booking.itinerary) && booking.itinerary.length > 0 ? (
          <View style={s.section}>
            <Text style={s.sectionTitle}>Itinerary ({booking.itinerary.length} day{booking.itinerary.length !== 1 ? 's' : ''})</Text>
            {booking.itinerary.map((day: any, i: number) => (
              <View key={day.date ?? i} style={s.dayCard}>
                <View style={s.dayHead}>
                  <View style={s.dayBadge}><Text style={s.dayBadgeTxt}>DAY {i + 1}</Text></View>
                  <Text style={s.dayDate}>{day.date ? displayDate(day.date) : '—'}</Text>
                  <Text style={s.dayCount}>{(day.spots ?? []).length} spot{(day.spots ?? []).length !== 1 ? 's' : ''}</Text>
                </View>
                {(day.spots ?? []).map((spot: any, j: number) => (
                  <View key={spot.id ?? j} style={s.daySpotRow}>
                    <View style={s.daySpotNum}><Text style={s.daySpotNumTxt}>{j + 1}</Text></View>
                    <Text style={s.daySpotName}>{spot.name}</Text>
                  </View>
                ))}
              </View>
            ))}
          </View>
        ) : booking.booking_type === 'custom' && booking.spot_ids?.length > 0 && (
          <View style={s.section}>
            <Text style={s.sectionTitle}>Spots ({booking.spot_ids.length})</Text>
            <Text style={[s.svcRateSub, { marginBottom: 4 }]}>Day-by-day details aren't available for this booking.</Text>
            {(booking.spot_ids ?? []).map((spotId: string, i: number) => (
              <View key={spotId} style={s.row}>
                <Ionicons name="location-outline" size={13} color={T.ink3} />
                <Text style={[s.val, { flex: 1 }]}>{booking.spots?.find((sp: any) => sp.id === spotId)?.name ?? `Spot ${i + 1}`}</Text>
              </View>
            ))}
          </View>
        )}

        {/* Removed the old singular "Service" block here — it only
            ever showed booking.service?.name (one service, even for a
            combined booking with multiple). The "Services (N)" block
            below now correctly handles service_only bookings too,
            after the backend fix resolving them into full objects. */}

        {/* Custom: how the itinerary charge is worked out — the admin-set
            per-day rate x the number of days. Shown in every status,
            including paid, unlike the total box which is hidden once paid. */}
        {isCustomBooking && booking.custom_pricing && (
          <View style={s.section}>
            <Text style={s.sectionTitle}>Itinerary Charge</Text>
            <View style={s.row}>
              <Text style={s.label}>
                {formatPeso(booking.custom_pricing.itinerary_rate_per_day)}/day × {booking.custom_pricing.days} day{booking.custom_pricing.days !== 1 ? 's' : ''}
              </Text>
              <Text style={s.val}>{formatPeso(booking.custom_pricing.itinerary_total)}</Text>
            </View>
          </View>
        )}

        {/* Guide — hidden for paid (already shown in receipt) */}
        {!isPaid && booking.guide_name && booking.guide_name !== '—' && (
          <View style={s.section}>
            <Text style={s.sectionTitle}>Tour Guide</Text>
            <View style={s.row}><Text style={s.label}>Name</Text><Text style={s.val}>{booking.guide_name}</Text></View>
            {booking.guide_rate > 0 && !isCustomBooking && <View style={s.row}><Text style={s.label}>Rate</Text><Text style={s.val}>{formatPeso(booking.guide_rate)}/hr</Text></View>}
          </View>
        )}

        {/* Services — used by both custom (add-on services) and
            service_only (the actual booked services) bookings.
            service_only now provides a real `amount` — each service's
            exact final cost (price × nights for accommodation, the
            actual charged fare for transportation) — rather than just
            the raw rate structure, so the total genuinely adds up and
            is verifiable at a glance. */}
        {booking.services?.length > 0 && (
          <View style={s.section}>
            <Text style={s.sectionTitle}>Services ({booking.services.length})</Text>
            {booking.services.map((svc: any, i: number) => {
              // Custom: the API now sends full per-service details (name,
              // its own status, schedule, route, cost) — the generic row
              // below expects service_only's shape and would show a blank
              // name and ₱0 for these.
              if (isCustomBooking && svc && typeof svc === 'object') {
                const cStatus = SERVICE_STATUS_META[svc.status] ?? null;
                const when = svc.is_accommodation
                  ? (svc.check_in ? `${displayDate(svc.check_in)} → ${displayDate(svc.check_out ?? svc.check_in)}` : '')
                  : [svc.date ? displayDate(svc.date) : '', svc.is_transport && svc.time ? formatTime12h(svc.time) : ''].filter(Boolean).join(' · ');
                return (
                  <View key={svc.id ?? i} style={[s.row, i > 0 && { borderTopWidth: 1, borderTopColor: T.border, paddingTop: 8, marginTop: 4 }]}>
                    <View style={{ flex: 1 }}>
                      <View style={s.svcNameRow}>
                        <Text style={s.svcName}>{svc.name}</Text>
                        {cStatus && (
                          <View style={[s.svcStatusBadge, { backgroundColor: cStatus.bg }]}>
                            <Text style={[s.svcStatusBadgeTxt, { color: cStatus.color }]}>{cStatus.label}</Text>
                          </View>
                        )}
                      </View>
                      {!!when && <Text style={[s.svcRateSub, { marginTop: 2 }]}>{when}</Text>}
                      {svc.is_accommodation && svc.nights != null && (
                        <Text style={[s.svcRateSub, { marginTop: 2 }]}>
                          {formatPeso(svc.price ?? 0)}/night × {svc.nights} night{svc.nights !== 1 ? 's' : ''}
                        </Text>
                      )}
                      {svc.is_transport && svc.distance_km != null && (
                        <Text style={[s.svcRateSub, { marginTop: 2 }]}>
                          {formatPeso(svc.base_fare ?? 0)} base + {formatPeso(svc.price_per_km ?? 0)}/km × {Number(svc.distance_km).toFixed(1)} km{svc.duration_min ? ` · about ${svc.duration_min} min` : ''}
                        </Text>
                      )}
                      {svc.status === 'rejected' && !!svc.rejection_reason && (
                        <Text style={[s.svcRateSub, { marginTop: 2, color: '#c0392b' }]}>Reason: {svc.rejection_reason}</Text>
                      )}
                    </View>
                    <Text style={s.svcAmount}>{formatPeso(svc.amount ?? 0)}</Text>
                  </View>
                );
              }
              const isTransport = svc.base_fare != null || svc.price_per_km != null;
              const isAccommodation = svc.category_id === 23;
              const finalAmount = svc.amount ?? svc.price_at_booking ?? svc.price ?? 0;
              // Same nights calculation the backend uses for its own
              // amount — computed here too so the subtitle can show it,
              // since the backend returns the final amount but not the
              // nights count itself.
              const nights = (isAccommodation && booking.booking_date && booking.end_date)
                ? Math.max(1, Math.round((new Date(booking.end_date).getTime() - new Date(booking.booking_date).getTime()) / 86400000))
                : null;
              // Each service's own independent approve/reject status —
              // shown regardless of the booking's overall status, so
              // the tourist can see e.g. "Transport: Approved,
              // Accommodation: still Pending" at a glance, not just
              // once something's been rejected (which is the only case
              // the section further below already covers).
              const svcStatus = isServiceOnlyBooking
                ? (booking.service_statuses ?? []).find((ss: any) => ss.service_id === svc.id)
                : null;
              const svcStatusMeta = svcStatus ? (SERVICE_STATUS_META[svcStatus.status] ?? null) : null;
              return (
                <View key={i} style={s.row}>
                  <View style={{ flex: 1 }}>
                    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                      <Text style={s.label}>{svc.name}</Text>
                      {svcStatusMeta && (
                        <View style={[s.svcStatusBadge, { backgroundColor: svcStatusMeta.bg }]}>
                          <Text style={[s.svcStatusBadgeTxt, { color: svcStatusMeta.color }]}>{svcStatusMeta.label}</Text>
                        </View>
                      )}
                    </View>
                    {isTransport && (
                      <Text style={[s.svcRateSub, { marginTop: 2 }]}>
                        {formatPeso(svc.base_fare ?? 0)} base + {formatPeso(svc.price_per_km ?? 0)}/km
                      </Text>
                    )}
                    {isAccommodation && nights != null && (
                      <Text style={[s.svcRateSub, { marginTop: 2 }]}>
                        {formatPeso(svc.price ?? 0)}/night × {nights} night{nights !== 1 ? 's' : ''}
                      </Text>
                    )}
                  </View>
                  <Text style={s.val}>{formatPeso(finalAmount)}</Text>
                </View>
              );
            })}

            {/* Shows the tourist their own already-picked pickup/
                destination route — only ever set for transportation
                bookings (see ServiceBookingScreen.tsx's submit
                payload), so its presence alone is a reliable signal
                there's a route worth showing here. */}
            {isServiceOnlyBooking && booking.meeting_point && (
              <TouchableOpacity
                style={s.viewRouteBtn}
                onPress={() => setRouteModalVisible(true)}
                activeOpacity={0.85}
              >
                <Ionicons name="map-outline" size={16} color={T.teal} />
                <Text style={s.viewRouteBtnTxt}>View Selected Route</Text>
                <Ionicons name="chevron-forward" size={16} color={T.teal} />
              </TouchableOpacity>
            )}
          </View>
        )}

        {/* Total — hidden for paid (already shown in receipt) */}
        {!isPaid && (
          <View style={s.totalBox}>
            <Text style={s.totalLabel}>{hasDownpayment ? 'Booking Total' : 'Total Amount'}</Text>
            <Text style={s.totalVal}>{formatPeso(booking.total_price)}</Text>

            {hasDownpayment && (
              <>
                <View style={s.totalDivider} />
                {isCustomBooking && booking.custom_pricing && (
                  <>
                    <View style={s.totalBreakRow}>
                      <Text style={s.totalBreakLabel}>
                        Itinerary · {booking.custom_pricing.days} day{booking.custom_pricing.days !== 1 ? 's' : ''} × {formatPeso(booking.custom_pricing.itinerary_rate_per_day)}
                      </Text>
                      <Text style={s.totalBreakVal}>{formatPeso(booking.custom_pricing.itinerary_total)}</Text>
                    </View>
                    {booking.custom_pricing.services_total > 0 && (
                      <View style={s.totalBreakRow}>
                        <Text style={s.totalBreakLabel}>Services</Text>
                        <Text style={s.totalBreakVal}>{formatPeso(booking.custom_pricing.services_total)}</Text>
                      </View>
                    )}
                    <View style={s.totalDivider} />
                  </>
                )}
                <View style={s.totalBreakRow}>
                  <Text style={s.totalBreakLabel}>Downpayment (20%)</Text>
                  <Text style={s.totalBreakVal}>{formatPeso(totalPrice * 0.2)}</Text>
                </View>
                <View style={s.totalBreakRow}>
                  <Text style={s.totalBreakLabel}>Service Fee</Text>
                  <Text style={s.totalBreakVal}>{formatPeso(serviceFee)}</Text>
                </View>
                <View style={s.totalChargeBox}>
                  <Text style={s.totalChargeLabel}>
                    {booking.status === 'pending'
                      ? (isCustomBooking ? "Once everyone approves, you'll pay" : "If approved, you'll pay")
                      : "You'll be charged"}
                  </Text>
                  <Text style={s.totalChargeVal}>{formatPeso(amountCharged)}</Text>
                </View>
              </>
            )}
          </View>
        )}

        {/* Rating */}
        {booking.status === 'completed' && !isServiceOnlyBooking && booking.rating && (
          <View style={s.section}>
            <Text style={s.sectionTitle}>Your Rating</Text>
            <View style={s.ratingRow}>
              {[1,2,3,4,5].map(i => (
                <Ionicons key={i} name="star" size={20} color={i <= booking.rating ? '#fbbf24' : T.border} />
              ))}
              <Text style={s.ratingVal}>{booking.rating}/5</Text>
            </View>
            {booking.comment && <Text style={s.ratingComment}>"{booking.comment}"</Text>}
          </View>
        )}

        {/* Per-service ratings — service_only can have more than one
            service in a single booking (e.g. transport + accommodation),
            each rated independently, so this shows each one under its
            own service name rather than a single combined rating. */}
        {booking.status === 'completed' && (isServiceOnlyBooking || isCustomBooking) && (booking.my_service_ratings ?? []).length > 0 && (
          <View style={s.section}>
            <Text style={s.sectionTitle}>Your Ratings</Text>
            {(booking.my_service_ratings ?? []).map((r: any) => {
              const svc = (booking.service_statuses ?? []).find((ss: any) => ss.service_id === r.service_id);
              return (
                <View key={r.service_id} style={s.serviceRatingBlock}>
                  <Text style={s.serviceRatingName}>{svc?.service_name ?? 'Service'}</Text>
                  <View style={s.ratingRow}>
                    {[1,2,3,4,5].map(i => (
                      <Ionicons key={i} name="star" size={18} color={i <= r.rating ? '#fbbf24' : T.border} />
                    ))}
                    <Text style={s.ratingVal}>{r.rating}/5</Text>
                  </View>
                  {r.comment && <Text style={s.ratingComment}>"{r.comment}"</Text>}
                </View>
              );
            })}
          </View>
        )}

        {/* Actions */}
        <View style={s.actions}>
          {booking.status === 'rejected' && !isReassigningPackage && !isServiceOnlyBooking && (
            <TouchableOpacity
              style={[s.actionBtn, resubmitting && { opacity: 0.7 }]}
              onPress={handleResubmit}
              disabled={resubmitting}
            >
              {resubmitting
                ? <View style={s.actionBtnGrad}><ActivityIndicator color={T.white} /></View>
                : <LinearGradient colors={[T.coral, T.teal]} style={s.actionBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                    <Ionicons name="refresh-outline" size={18} color={T.white} />
                    <Text style={s.actionBtnTxt}>Resubmit Booking</Text>
                  </LinearGradient>
              }
            </TouchableOpacity>
          )}

          {isCustomBooking && (booking.status === 'pending' || booking.status === 'accepted' || booking.status === 'rejected') && (
            <View style={s.section}>
              <Text style={s.sectionTitle}>Approvals</Text>
              <View style={s.approvalRow}>
                <Text style={s.svcName}>Tour guide</Text>
                <View style={[s.svcStatusBadge, { backgroundColor: guideState === 'accepted' ? T.success + '15' : guideState === 'rejected' ? 'rgba(220,38,38,0.1)' : 'rgba(217,119,6,0.1)' }]}>
                  <Text style={[s.svcStatusBadgeTxt, { color: guideState === 'accepted' ? T.success : guideState === 'rejected' ? '#dc2626' : '#d97706' }]}>
                    {guideState === 'accepted' ? 'Accepted' : guideState === 'rejected' ? 'Rejected' : 'Pending'}
                  </Text>
                </View>
              </View>
              {guideState === 'rejected' && (
                <>
                  {!!booking.rejection_reason && (
                    <Text style={[s.svcRateSub, { marginTop: 2, color: '#c0392b' }]}>Reason: {booking.rejection_reason}</Text>
                  )}
                  <TouchableOpacity
                    style={{ marginTop: 6, alignSelf: 'flex-start', paddingHorizontal: 12, paddingVertical: 7, borderRadius: 10, borderWidth: 1, borderColor: T.teal + '66', backgroundColor: T.teal + '12' }}
                    onPress={() => setChangeGuideOpen(true)}
                    activeOpacity={0.8}
                  >
                    <Text style={{ fontSize: 12, fontWeight: '700', color: T.teal }}>Choose another guide</Text>
                  </TouchableOpacity>
                </>
              )}
              {guideState === 'pending' && !!booking.guide_respond_by && (
                <RespondCountdown iso={booking.guide_respond_by} />
              )}
              {customSvcStatuses.map((ss: any) => {
                const meta = SERVICE_STATUS_META[ss.status] ?? null;
                return (
                  <View key={ss.service_id} style={s.approvalBlock}>
                    <View style={s.approvalRow}>
                      <Text style={s.svcName}>{ss.service_name}</Text>
                      {meta && (
                        <View style={[s.svcStatusBadge, { backgroundColor: meta.bg }]}>
                          <Text style={[s.svcStatusBadgeTxt, { color: meta.color }]}>{meta.label}</Text>
                        </View>
                      )}
                    </View>
                    {ss.status === 'rejected' && !!ss.rejection_reason && (
                      <Text style={[s.svcRateSub, { marginTop: 2, color: '#c0392b' }]}>Reason: {ss.rejection_reason}</Text>
                    )}
                    {ss.status === 'rejected' && (
                      <TouchableOpacity
                        style={{ marginTop: 6, alignSelf: 'flex-start', paddingHorizontal: 12, paddingVertical: 7, borderRadius: 10, borderWidth: 1, borderColor: T.teal + '66', backgroundColor: T.teal + '12' }}
                        onPress={() => setResubmitSvc((booking.services ?? []).find((x: any) => x && x.id === ss.service_id) ?? null)}
                        activeOpacity={0.8}
                      >
                        <Text style={{ fontSize: 12, fontWeight: '700', color: T.teal }}>Edit & resubmit</Text>
                      </TouchableOpacity>
                    )}
                    {ss.status === 'pending' && !!(booking.services ?? []).find((x: any) => x && x.id === ss.service_id)?.respond_by && (
                      <RespondCountdown iso={(booking.services ?? []).find((x: any) => x && x.id === ss.service_id)?.respond_by} />
                    )}
                    {ss.status === 'rejected' && (
                      <TouchableOpacity
                        style={{ marginTop: 6, alignSelf: 'flex-start', paddingHorizontal: 12, paddingVertical: 7, borderRadius: 10, borderWidth: 1, borderColor: T.coral + '66', backgroundColor: T.coral + '12' }}
                        onPress={() => { setSwapOutId(ss.service_id); setSvcPickerOpen(true); }}
                        activeOpacity={0.8}
                      >
                        <Text style={{ fontSize: 12, fontWeight: '700', color: T.coral }}>Choose a different service</Text>
                      </TouchableOpacity>
                    )}
                    {ss.status !== 'approved' && (
                      <TouchableOpacity
                        style={{ marginTop: 6, alignSelf: 'flex-start', paddingHorizontal: 12, paddingVertical: 7, borderRadius: 10, borderWidth: 1, borderColor: '#ef444450', backgroundColor: '#ef444410', opacity: actingOnServiceId === ss.service_id ? 0.5 : 1 }}
                        disabled={actingOnServiceId === ss.service_id}
                        onPress={() => handleRemoveCustomService(ss.service_id, ss.service_name)}
                        activeOpacity={0.8}
                      >
                        <Text style={{ fontSize: 12, fontWeight: '700', color: '#dc2626' }}>
                          {ss.status === 'rejected' ? 'Remove this service' : 'Remove from tour'}
                        </Text>
                      </TouchableOpacity>
                    )}
                  </View>
                );
              })}
              {/* A tour can hold at most one ride and one stay — once both are
                  there, there is nothing left to add, so the button goes away. */}
              {customSvcStatuses.some((x: any) => x.is_transport) && customSvcStatuses.some((x: any) => !x.is_transport) ? (
                <Text style={[s.svcRateSub, { marginTop: 10 }]}>Your tour already has a ride and a stay.</Text>
              ) : (
                <>
                  <TouchableOpacity
                    style={{ marginTop: 10, alignSelf: 'flex-start', paddingHorizontal: 12, paddingVertical: 7, borderRadius: 10, borderWidth: 1, borderColor: T.teal + '66', backgroundColor: T.teal + '12' }}
                    onPress={() => { setSwapOutId(null); setSvcPickerOpen(true); }}
                    activeOpacity={0.8}
                  >
                    <Text style={{ fontSize: 12, fontWeight: '700', color: T.teal }}>+ Add a service</Text>
                  </TouchableOpacity>
                  <Text style={[s.svcRateSub, { marginTop: 4 }]}>One ride and one stay at most.</Text>
                </>
              )}
            </View>
          )}

          {(booking.status === 'approved' || booking.status === 'pending' || customReadyToPay) && (
            <>
              {/* The full downpayment/fee/total breakdown already
                  shows higher on this screen (the "Total" section,
                  visible whenever !isPaid — see around line 510) — a
                  separate card here duplicated that exact same
                  information with slightly different labels. Removed
                  in favor of just the action itself; the tourist has
                  already seen the numbers by the time they scroll down
                  to this button. */}
              {(booking.status === 'approved' || customReadyToPay) && !hasBlockers && (
                <>
                  {/* ── Payment Terms checkbox ──
                      Gates the actual payment trigger below, same
                      pattern as PackageBookingScreen's Confirm & Pay —
                      but using TermsModal's 'payment' type, since this
                      button can fire for service_only (20% downpayment)
                      or custom (full payment) bookings, neither of
                      which involve a guide the way 'booking' type's
                      copy assumes. */}
                  <View style={s.termsRow}>
                    <TouchableOpacity
                      style={[s.checkbox, termsAgreed && s.checkboxActive]}
                      onPress={() => {
                        if (!termsAgreed) setShowTermsModal(true);
                        else setTermsAgreed(false);
                      }}
                      activeOpacity={0.8}
                    >
                      {termsAgreed && <Ionicons name="checkmark" size={14} color={T.white} />}
                    </TouchableOpacity>
                    <Text style={s.termsText}>
                      I have read and agree to the{' '}
                      <Text style={s.termsLink} onPress={() => setShowTermsModal(true)}>
                        Payment Terms
                      </Text>
                    </Text>
                  </View>

                  <TouchableOpacity
                    style={[s.actionBtn, payLoading && { opacity: 0.5 }]}
                    onPress={handlePayPress}
                    disabled={payLoading}
                  >
                    {payLoading
                      ? <View style={[s.actionBtnGrad, { backgroundColor: T.coral, borderRadius: 14 }]}>
                          <ActivityIndicator color={T.white} />
                          <Text style={s.actionBtnTxt}>Preparing secure payment...</Text>
                        </View>
                      : <LinearGradient colors={[T.coral, T.coralDark]} style={s.actionBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                          <Ionicons name="card-outline" size={18} color={T.white} />
                          <Text style={s.actionBtnTxt}>
                            {hasDownpayment ? 'Pay 20% Downpayment' : 'Proceed to Payment'}
                          </Text>
                        </LinearGradient>
                    }
                  </TouchableOpacity>
                </>
              )}
            </>
          )}

          {/* service_only has no guide at all (tour_guide_id is always
              null), so "Rate Your Guide" never made sense for it — this
              branches to the new per-service rating screen instead,
              checking already_rated (which tracks per-service ratings)
              rather than the singular rating field used by everything
              else. */}
          {booking.status === 'completed' && isServiceOnlyBooking && !booking.already_rated && (
            <TouchableOpacity
              style={s.actionBtn}
              onPress={() => router.push({ pathname: '/(tourist)/bookings/RateServiceBookingScreen' as any, params: { id: booking.id } })}
            >
              <LinearGradient colors={['#f59e0b', '#d97706']} style={s.actionBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                <Ionicons name="star-outline" size={18} color={T.white} />
                <Text style={s.actionBtnTxt}>Rate These Services</Text>
              </LinearGradient>
            </TouchableOpacity>
          )}

          {/* Custom tour: each service on the tour can be rated too, on top of the
              guide ("Rate Your Guide" below). */}
          {booking.status === 'completed' && isCustomBooking && unratedCustomServices.length > 0 && (
            <TouchableOpacity
              style={s.actionBtn}
              onPress={() => router.push({ pathname: '/(tourist)/bookings/RateServiceBookingScreen' as any, params: { id: booking.id, kind: 'custom' } })}
            >
              <LinearGradient colors={['#f59e0b', '#d97706']} style={s.actionBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                <Ionicons name="star-outline" size={18} color={T.white} />
                <Text style={s.actionBtnTxt}>Rate Your Services</Text>
              </LinearGradient>
            </TouchableOpacity>
          )}

          {booking.status === 'completed' && !isServiceOnlyBooking && !booking.rating && (
            <TouchableOpacity
              style={s.actionBtn}
              onPress={() => router.push({ pathname: '/(tourist)/bookings/RateBookingScreen' as any, params: { id: booking.id } })}
            >
              <LinearGradient colors={['#f59e0b', '#d97706']} style={s.actionBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                <Ionicons name="star-outline" size={18} color={T.white} />
                <Text style={s.actionBtnTxt}>Rate Your Guide</Text>
              </LinearGradient>
            </TouchableOpacity>
          )}
          {/* ── Cancel (before payment) — service-only and custom tours ──────
              Always available until the booking is paid, so the tourist is never stuck
              waiting for the 48-hour limit. The red "Action needed" card and the
              rejected-service card have their own cancel, so this one stays out of their way. */}
          {(isServiceOnlyBooking || isCustomBooking)
            && ['pending', 'approved', 'accepted'].includes(booking.status)
            && !hasBlockers
            && !(booking.service_statuses ?? []).some((x: any) => x.status === 'rejected') && (
            <TouchableOpacity
              style={[s.cancelWholeBookingBtn, cancellingBooking && { opacity: 0.5 }]}
              onPress={handleCancelServiceOnly}
              disabled={cancellingBooking}
              activeOpacity={0.7}
            >
              {cancellingBooking
                ? <ActivityIndicator size="small" color={T.ink3} />
                : <Text style={s.cancelWholeBookingBtnTxt}>Cancel this booking</Text>}
            </TouchableOpacity>
          )}
        </View>

      </ScrollView>

      <ViewRouteModal
        visible={routeModalVisible}
        routeData={booking.meeting_point}
        onClose={() => setRouteModalVisible(false)}
      />

      <ChangeGuideModal
        visible={changeGuideOpen}
        tripStart={booking.booking_date ? fmtDate(new Date(booking.booking_date)) : ''}
        tripEnd={(booking.end_date ?? booking.booking_date) ? fmtDate(new Date(booking.end_date ?? booking.booking_date)) : ''}
        currentGuideId={booking.tour_guide_id ?? null}
        submitting={changingGuide}
        onClose={() => setChangeGuideOpen(false)}
        onPick={submitChangeGuide}
      />

      <AddCustomServiceModal
        visible={svcPickerOpen}
        swapKind={(() => {
          const sw = swapOutId ? (booking.services ?? []).find((x: any) => x && x.id === swapOutId) : null;
          return sw ? (sw.is_transport ? 'transport' : sw.is_accommodation ? 'stay' : 'other') : null;
        })()}
        excludeIds={(booking.service_statuses ?? []).map((x: any) => x.service_id)}
        hasTransport={(booking.services ?? []).some((x: any) => x && x.id !== swapOutId && x.is_transport)}
        hasAccommodation={(booking.services ?? []).some((x: any) => x && x.id !== swapOutId && x.is_accommodation)}
        onClose={() => setSvcPickerOpen(false)}
        onPick={(svc: any) => {
          setSvcPickerOpen(false);
          // Give the first sheet a moment to dismiss — iOS can't present a
          // second modal in the same tick.
          setTimeout(() => setNewSvc(svc), 350);
        }}
      />

      {/* The picked service's schedule (date/time/route or check-in/out) */}
      <ResubmitCustomServiceModal
        mode="add"
        visible={!!newSvc}
        service={newSvc}
        reason={null}
        tripStart={booking.booking_date ? fmtDate(new Date(booking.booking_date)) : ''}
        tripEnd={(booking.end_date ?? booking.booking_date) ? fmtDate(new Date(booking.end_date ?? booking.booking_date)) : ''}
        submitting={addingSvc}
        onClose={() => setNewSvc(null)}
        onSubmit={submitAddService}
      />

      <ResubmitCustomServiceModal
        visible={!!resubmitSvc}
        service={resubmitSvc}
        reason={(booking.service_statuses ?? []).find((x: any) => x.service_id === resubmitSvc?.id)?.rejection_reason ?? null}
        tripStart={booking.booking_date ? fmtDate(new Date(booking.booking_date)) : ''}
        tripEnd={(booking.end_date ?? booking.booking_date) ? fmtDate(new Date(booking.end_date ?? booking.booking_date)) : ''}
        submitting={resubmittingSvc}
        onClose={() => setResubmitSvc(null)}
        onSubmit={submitCustomServiceResubmit}
      />

      <TermsModal
        visible={showTermsModal}
        type="payment"
        onClose={() => setShowTermsModal(false)}
        onAgree={() => {
          setTermsAgreed(true);
          setShowTermsModal(false);
        }}
      />
    </View>
  );
}

const s = StyleSheet.create({
  root:           { flex: 1, backgroundColor: T.bg },
  loadingRoot:    { flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: T.bg },
  header:         { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingBottom: 12 },
  headerTitle:    { color: T.white, fontWeight: '800', fontSize: 17 },
  backBtn:        { width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },
  list:           { padding: 12, paddingBottom: 24, gap: 6 },
  statusBanner:   { flexDirection: 'row', alignItems: 'center', gap: 8, borderRadius: 12, padding: 10, borderWidth: 1.5 },
  statusLabel:    { fontSize: 14, fontWeight: '800' },
  statusNote:     { fontSize: 12, color: T.ink3, marginTop: 2, lineHeight: 17 },

  // ── Action needed card (unavailable service / guide) ──────
  blockCard:      { backgroundColor: T.white, borderRadius: 14, padding: 14, gap: 10, borderLeftWidth: 4, borderLeftColor: '#dc2626', borderWidth: 1, borderColor: '#fecaca' },
  blockHead:      { flexDirection: 'row', alignItems: 'center', gap: 10 },
  blockIcon:      { width: 36, height: 36, borderRadius: 18, backgroundColor: '#fee2e2', alignItems: 'center', justifyContent: 'center' },
  blockTitle:     { fontSize: 15, fontWeight: '800', color: '#b91c1c' },
  blockSub:       { fontSize: 12, color: T.ink3, marginTop: 1 },
  blockItem:      { backgroundColor: '#fef2f2', borderRadius: 10, padding: 10, gap: 8 },
  blockItemTop:   { flexDirection: 'row', gap: 8, alignItems: 'flex-start' },
  blockReason:    { flex: 1, fontSize: 13, lineHeight: 18, color: '#7f1d1d', fontWeight: '600' },
  blockFixBtn:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 10, borderRadius: 10, borderWidth: 1, borderColor: T.teal + '66', backgroundColor: T.white },
  blockFixTxt:    { fontSize: 13, fontWeight: '700', color: T.teal },
  blockDivider:   { height: 1, backgroundColor: T.border },
  blockCancelBtn: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 6 },
  blockCancelTxt: { fontSize: 12.5, fontWeight: '700', color: '#dc2626' },

  // ── Receipt card (paid bookings) ───────────────────────────
  receiptCard: {
    backgroundColor: T.white,
    borderRadius: 14,
    padding: 14,
    gap: 3,
  },
  paidStamp: {
    position: 'absolute',
    top: 12,
    right: 12,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    backgroundColor: '#d1fae5',
    borderRadius: 20,
    paddingHorizontal: 10,
    paddingVertical: 4,
  },
  paidStampTxt:   { fontSize: 11, fontWeight: '800', color: '#047857', letterSpacing: 0.5 },
  receiptHeading: { fontSize: 16, fontWeight: '800', color: T.ink, marginTop: 2 },
  receiptDate:    { fontSize: 11, color: T.ink3, fontWeight: '600', marginBottom: 4 },
  dashedDivider:  { borderBottomWidth: 1, borderStyle: 'dashed', borderColor: T.border, marginVertical: 7 },
  lineRow:        { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', gap: 10, paddingVertical: 2 },
  lineLabel:      { fontSize: 12.5, color: T.ink3, fontWeight: '600', flex: 1 },
  lineVal:        { fontSize: 12.5, color: T.ink, fontWeight: '700', flex: 1.3, textAlign: 'right' },
  totalLineRow:   { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 3 },
  totalLineLabel: { fontSize: 13, fontWeight: '800', color: T.ink, letterSpacing: 0.3 },
  totalLineVal:   { fontSize: 22, fontWeight: '800', color: T.coral },
  refRow:         { gap: 2 },
  refLabel:       { fontSize: 10, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', letterSpacing: 0.4 },
  refVal:         { fontSize: 11, color: T.ink3, fontWeight: '600', fontFamily: 'monospace' },

  // ── Auto-cancel timer banner ──────────────────────────────
  timerBanner: { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: '#fffbeb', borderWidth: 1, borderColor: '#fde68a', borderRadius: 12, paddingHorizontal: 12, paddingVertical: 10 },
  timerBannerUrgent: { backgroundColor: '#fef2f2', borderColor: '#fecaca' },
  timerBannerTxt: { fontSize: 12.5, fontWeight: '700', flex: 1 },

  rejectionBox:   { backgroundColor: '#fef2f2', borderRadius: 12, padding: 12, borderLeftWidth: 3, borderLeftColor: '#ef4444' },
  reassignBox:    { backgroundColor: '#fef3c7', borderLeftColor: '#f59e0b' },
  rejectionHeader:{ flexDirection: 'row', alignItems: 'center', gap: 6, marginBottom: 4 },
  rejectionTitle: { fontSize: 13, fontWeight: '700', color: '#ef4444' },
  rejectionReason:{ fontSize: 13, color: '#7f1d1d', lineHeight: 19 },
  viewReasonLink:  { fontSize: 12.5, fontWeight: '700', color: '#ef4444' },
  rejectedServiceCard:  { backgroundColor: T.white, borderRadius: 12, padding: 12, marginTop: 10, borderWidth: 1, borderColor: '#fecaca' },
  rejectedServiceName:  { fontSize: 13, fontWeight: '700', color: T.ink, marginBottom: 3 },
  rejectedServiceBtnRow:{ flexDirection: 'row', gap: 8, marginTop: 10 },
  rejectedServiceBtn:   { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 5, paddingVertical: 9, borderRadius: 10, borderWidth: 1.5 },
  resubmitServiceBtn:   { borderColor: T.teal + '50', backgroundColor: T.teal + '10' },
  removeServiceBtn:     { borderColor: '#ef444450', backgroundColor: '#ef444410' },
  rejectedServiceBtnTxt:{ fontSize: 12.5, fontWeight: '700' },
  cancelWholeBookingBtn:{ alignSelf: 'center', marginTop: 14, paddingVertical: 6 },
  cancelWholeBookingBtnTxt: { fontSize: 12.5, color: T.ink3, fontWeight: '600', textDecorationLine: 'underline' },
  section:        { backgroundColor: T.white, borderRadius: 12, padding: 10, gap: 3 },
  sectionTitle:   { fontSize: 11, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', marginBottom: 2, paddingBottom: 4, borderBottomWidth: 1, borderBottomColor: T.border },
  scheduleSubSection: { marginTop: 6, marginBottom: 2 },
  scheduleSubTitle:   { fontSize: 12.5, fontWeight: '700', color: T.ink, marginBottom: 4 },
  viewRouteBtn: { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: T.teal + '10', borderRadius: 12, paddingHorizontal: 14, paddingVertical: 12, marginTop: 10 },
  viewRouteBtnTxt: { flex: 1, fontSize: 13, fontWeight: '700', color: T.teal },
  row:            { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', gap: 8 },
  label:          { fontSize: 12, color: T.ink3, fontWeight: '600', flex: 1 },
  svcRateSub:     { fontSize: 10, color: T.ink3 },
  svcStatusBadge:   { paddingHorizontal: 8, paddingVertical: 2, borderRadius: 999 },
  svcStatusBadgeTxt:{ fontSize: 10, fontWeight: '700' },
  val:            { fontSize: 13, color: T.ink, fontWeight: '600', flex: 2, textAlign: 'right' },
  // Custom itinerary — one card per day
  dayCard:        { borderWidth: 1, borderColor: T.border, borderRadius: 10, padding: 10, marginTop: 8, gap: 6, backgroundColor: T.white },
  dayHead:        { flexDirection: 'row', alignItems: 'center', gap: 8, paddingBottom: 6, borderBottomWidth: 1, borderBottomColor: T.border },
  dayBadge:       { backgroundColor: T.coral, borderRadius: 6, paddingHorizontal: 8, paddingVertical: 3 },
  dayBadgeTxt:    { color: T.white, fontSize: 10, fontWeight: '800', letterSpacing: 0.4 },
  dayDate:        { flex: 1, fontSize: 13, fontWeight: '700', color: T.ink },
  dayCount:       { fontSize: 10, color: T.ink3, fontWeight: '600' },
  daySpotRow:     { flexDirection: 'row', alignItems: 'flex-start', gap: 8 },
  daySpotNum:     { width: 18, height: 18, borderRadius: 9, backgroundColor: T.coral + '18', justifyContent: 'center', alignItems: 'center', marginTop: 1 },
  daySpotNumTxt:  { fontSize: 10, fontWeight: '800', color: T.coral },
  daySpotName:    { flex: 1, fontSize: 13, color: T.ink, fontWeight: '600', lineHeight: 18 },
  // Custom services — name takes the free width and wraps by word; the
  // status badge drops below it if there's no room; amount keeps its own width
  svcNameRow:     { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', columnGap: 8, rowGap: 4 },
  svcName:        { fontSize: 13, fontWeight: '700', color: T.ink, flexShrink: 1 },
  svcAmount:      { fontSize: 13, fontWeight: '700', color: T.ink, flexShrink: 0 },
  approvalRow:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
  approvalBlock:  { marginTop: 8, paddingTop: 8, borderTopWidth: 1, borderTopColor: T.border },
  totalBox:       { backgroundColor: T.teal, borderRadius: 14, padding: 13, alignItems: 'center', gap: 2 },
  totalLabel:     { fontSize: 13, color: 'rgba(255,255,255,0.7)', fontWeight: '600' },
  totalVal:       { fontSize: 26, fontWeight: '800', color: T.white },
  totalDivider:   { alignSelf: 'stretch', height: 1, backgroundColor: 'rgba(255,255,255,0.2)', marginTop: 6, marginBottom: 5 },
  totalBreakRow:  { flexDirection: 'row', justifyContent: 'space-between', alignSelf: 'stretch', marginBottom: 3 },
  totalBreakLabel:{ fontSize: 12, color: 'rgba(255,255,255,0.75)', fontWeight: '600' },
  totalBreakVal:  { fontSize: 12, color: 'rgba(255,255,255,0.95)', fontWeight: '700' },
  totalChargeBox: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', alignSelf: 'stretch', backgroundColor: 'rgba(255,255,255,0.15)', borderRadius: 10, paddingVertical: 8, paddingHorizontal: 12, marginTop: 4 },
  totalChargeLabel:{ fontSize: 12, color: T.white, fontWeight: '700', flex: 1, marginRight: 8 },
  totalChargeVal: { fontSize: 16, color: T.white, fontWeight: '800' },
  ratingRow:      { flexDirection: 'row', alignItems: 'center', gap: 4 },
  ratingVal:      { fontSize: 14, fontWeight: '700', color: T.ink, marginLeft: 6 },
  ratingComment:  { fontSize: 13, color: T.ink3, fontStyle: 'italic', lineHeight: 19, marginTop: 3 },
  serviceRatingBlock: { marginBottom: 12, paddingBottom: 12, borderBottomWidth: 1, borderBottomColor: T.border },
  serviceRatingName:  { fontSize: 13, fontWeight: '700', color: T.ink, marginBottom: 4 },
  actions:        { gap: 8 },
  actionBtn:      { borderRadius: 14, overflow: 'hidden' },
  actionBtnGrad:  { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 13 },
  actionBtnTxt:   { color: T.white, fontWeight: '800', fontSize: 15 },

  // ── Terms ─────────────────────────────────────────────────
  termsRow:      { flexDirection: 'row', alignItems: 'center', gap: 12, marginTop: 2, marginBottom: 2 },
  checkbox:      { width: 22, height: 22, borderRadius: 6, borderWidth: 2, borderColor: T.border, backgroundColor: T.white, justifyContent: 'center', alignItems: 'center' },
  checkboxActive:{ backgroundColor: T.coral, borderColor: T.coral },
  termsText:     { flex: 1, fontSize: 13, color: T.ink3, lineHeight: 20 },
  termsLink:     { color: T.coral, fontWeight: '700', textDecorationLine: 'underline' },
});