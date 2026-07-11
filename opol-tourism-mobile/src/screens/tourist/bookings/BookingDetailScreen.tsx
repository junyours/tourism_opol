import React, { useState, useCallback } from 'react';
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
import { T, displayDate, formatPeso } from './bookingShared';

const STATUS_COLORS: Record<string, string> = {
  pending:   '#f59e0b',
  approved:  T.teal,
  rejected:  '#ef4444',
  completed: '#6366f1',
  paid:      '#10b981',
};

const STATUS_ICONS: Record<string, string> = {
  pending:   'time-outline',
  approved:  'checkmark-circle-outline',
  rejected:  'close-circle-outline',
  completed: 'trophy-outline',
  paid:      'card-outline',
};

const TYPE_LABELS: Record<string, string> = {
  package:      '🗺️ Package',
  custom:       '✏️ Custom',
  service_only: '⚙️ Service Only',
};

export default function BookingDetailScreen() {
  const insets = useSafeAreaInsets();
  const { id } = useLocalSearchParams<{ id: string }>();

  const [booking,      setBooking]      = useState<any>(null);
  const [loading,      setLoading]      = useState(true);
  const [resubmitting, setResubmitting] = useState(false);
  const [payLoading,   setPayLoading]   = useState(false);
  const [checkoutUrl,  setCheckoutUrl]  = useState<string | null>(null);
  const [checkingPay,  setCheckingPay]  = useState(false);

  const load = useCallback(async () => {
    try {
      const res = await bookingApi.mine();
      const all = res.data?.data ?? [];
      const found = all.find((b: any) => b.id === id);
      setBooking(found ?? null);
    } catch (e) { console.warn('BookingDetail load error', e); }
    finally { setLoading(false); }
  }, [id]);

  // Refetch every time this screen regains focus (e.g. returning from
  // payment, or navigating back into it), not just on first mount.
  useFocusEffect(
    useCallback(() => {
      setLoading(true);
      load();
    }, [load])
  );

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

  // ── Create PayMongo link and open WebView ─────────────────
  const handleProceedToPayment = async () => {
    setPayLoading(true);
    try {
      const res = await bookingApi.createPaymentLink(id!);
      setCheckoutUrl(res.data.checkout_url);
    } catch (e: any) {
      Alert.alert('Payment Error', e?.response?.data?.message ?? 'Could not create payment link.');
    } finally { setPayLoading(false); }
  };

  // ── Called when WebView navigates — check if payment done ─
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
        const res = await bookingApi.checkPayment(id!);
        if (res.data.status === 'paid' || res.data.already_paid) {
          await load();
          Alert.alert('✅ Payment Confirmed!', 'Your booking is now paid.');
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
        <LinearGradient colors={['#1a3a2a', '#2d5a40']} style={[s.header, { paddingTop: insets.top + 12 }]}>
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

  const statusColor = isReassigningPackage ? '#f59e0b' : (STATUS_COLORS[booking.status] ?? T.ink3);
  const statusIcon  = isReassigningPackage ? 'sync-outline' : (STATUS_ICONS[booking.status] ?? 'ellipse-outline');
  const statusLabel = isReassigningPackage
    ? 'REASSIGNING GUIDE'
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
  const serviceFee    = Number(booking.fee_amount ?? 0);
  const amountCharged = Number(booking.charged_amount ?? (totalPrice + serviceFee));

  const bookingLabel = booking.booking_type === 'package'
    ? booking.package?.name
    : booking.booking_type === 'service_only'
      ? booking.service?.name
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
      {/* Header */}
      <LinearGradient colors={['#1a3a2a', '#2d5a40']} style={[s.header, { paddingTop: insets.top + 12 }]}>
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
            {booking.status === 'rejected' && !isReassigningPackage && (
              <Text style={s.statusNote}>Your booking was rejected. You can resubmit below.</Text>
            )}
            {booking.status === 'paid' && (
              <Text style={s.statusNote}>Payment confirmed! Your tour is booked. 🎉</Text>
            )}
            {booking.status === 'completed' && (
              <Text style={s.statusNote}>Tour completed! {!booking.rating ? 'You can now rate your guide.' : ''}</Text>
            )}
          </View>
        </View>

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

            <View style={s.lineRow}>
              <Text style={s.lineLabel}>Tour Date</Text>
              <Text style={s.lineVal}>{displayDate(booking.booking_date)}</Text>
            </View>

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

            {/* ── Fee breakdown — tour price, service fee, total charged ── */}
            <View style={s.lineRow}>
              <Text style={s.lineLabel}>Tour Price</Text>
              <Text style={s.lineVal}>{formatPeso(totalPrice)}</Text>
            </View>
            <View style={s.lineRow}>
              <Text style={s.lineLabel}>Service Fee</Text>
              <Text style={s.lineVal}>{formatPeso(serviceFee)}</Text>
            </View>

            <View style={s.dashedDivider} />

            <View style={s.totalLineRow}>
              <Text style={s.totalLineLabel}>TOTAL PAID</Text>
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

        {/* Booking type — hidden for paid (already shown in receipt) */}
        {!isPaid && (
          <View style={s.section}>
            <Text style={s.sectionTitle}>Booking Info</Text>
            <View style={s.row}><Text style={s.label}>Type</Text><Text style={s.val}>{TYPE_LABELS[booking.booking_type] ?? booking.booking_type}</Text></View>
            {bookedOnLabel && (
              <View style={s.row}><Text style={s.label}>Booked On</Text><Text style={s.val}>{bookedOnLabel}</Text></View>
            )}
            <View style={s.row}><Text style={s.label}>Reference</Text><Text style={[s.val, { fontSize: 11, color: T.ink3 }]}>{booking.id}</Text></View>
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

        {/* Custom: spots */}
        {booking.booking_type === 'custom' && booking.spot_ids?.length > 0 && (
          <View style={s.section}>
            <Text style={s.sectionTitle}>Spots ({booking.spot_ids.length})</Text>
            {(booking.spot_ids ?? []).map((spotId: string, i: number) => (
              <View key={spotId} style={s.row}>
                <Ionicons name="location-outline" size={13} color={T.ink3} />
                <Text style={[s.val, { flex: 1 }]}>Spot {i + 1}</Text>
              </View>
            ))}
          </View>
        )}

        {/* Service only — hidden for paid (already shown in receipt) */}
        {!isPaid && booking.booking_type === 'service_only' && booking.service && (
          <View style={s.section}>
            <Text style={s.sectionTitle}>Service</Text>
            <View style={s.row}><Text style={s.label}>Name</Text><Text style={s.val}>{booking.service.name}</Text></View>
          </View>
        )}

        {/* Schedule — hidden for paid (already shown in receipt) */}
        {!isPaid && (
          <View style={s.section}>
            <Text style={s.sectionTitle}>Schedule</Text>
            <View style={s.row}><Text style={s.label}>Date</Text><Text style={s.val}>{displayDate(booking.booking_date)}</Text></View>
            {booking.end_date && <View style={s.row}><Text style={s.label}>End Date</Text><Text style={s.val}>{displayDate(booking.end_date)}</Text></View>}
            {booking.start_time && <View style={s.row}><Text style={s.label}>Start Time</Text><Text style={s.val}>{booking.start_time}</Text></View>}
            {booking.group_size && <View style={s.row}><Text style={s.label}>Group Size</Text><Text style={s.val}>{booking.group_size} pax</Text></View>}
            {booking.meeting_point && <View style={s.row}><Text style={s.label}>Meeting Point</Text><Text style={s.val}>{booking.meeting_point}</Text></View>}
          </View>
        )}

        {/* Guide — hidden for paid (already shown in receipt) */}
        {!isPaid && booking.guide_name && booking.guide_name !== '—' && (
          <View style={s.section}>
            <Text style={s.sectionTitle}>Tour Guide</Text>
            <View style={s.row}><Text style={s.label}>Name</Text><Text style={s.val}>{booking.guide_name}</Text></View>
            {booking.guide_rate > 0 && <View style={s.row}><Text style={s.label}>Rate</Text><Text style={s.val}>{formatPeso(booking.guide_rate)}/hr</Text></View>}
          </View>
        )}

        {/* Services (custom) */}
        {booking.services?.length > 0 && (
          <View style={s.section}>
            <Text style={s.sectionTitle}>Services ({booking.services.length})</Text>
            {booking.services.map((svc: any, i: number) => (
              <View key={i} style={s.row}>
                <Text style={s.label}>{svc.name}</Text>
                <Text style={s.val}>{formatPeso(svc.price_at_booking ?? svc.price ?? 0)}</Text>
              </View>
            ))}
          </View>
        )}

        {/* Total — hidden for paid (already shown in receipt) */}
        {!isPaid && (
          <View style={s.totalBox}>
            <Text style={s.totalLabel}>Total Amount</Text>
            <Text style={s.totalVal}>{formatPeso(booking.total_price)}</Text>
          </View>
        )}

        {/* Rating */}
        {booking.status === 'completed' && booking.rating && (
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

        {/* Actions */}
        <View style={s.actions}>
          {booking.status === 'rejected' && !isReassigningPackage && (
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

          {booking.status === 'approved' && (
            <TouchableOpacity
              style={[s.actionBtn, payLoading && { opacity: 0.7 }]}
              onPress={handleProceedToPayment}
              disabled={payLoading}
            >
              {payLoading
                ? <View style={[s.actionBtnGrad, { backgroundColor: '#10b981', borderRadius: 14 }]}>
                    <ActivityIndicator color={T.white} />
                    <Text style={s.actionBtnTxt}>Creating link...</Text>
                  </View>
                : <LinearGradient colors={['#10b981', '#059669']} style={s.actionBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                    <Ionicons name="card-outline" size={18} color={T.white} />
                    <Text style={s.actionBtnTxt}>Proceed to Payment</Text>
                  </LinearGradient>
              }
            </TouchableOpacity>
          )}

          {booking.status === 'completed' && !booking.rating && (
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
        </View>

      </ScrollView>
    </View>
  );
}

const s = StyleSheet.create({
  root:           { flex: 1, backgroundColor: T.bg },
  loadingRoot:    { flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: T.bg },
  header:         { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingBottom: 16 },
  headerTitle:    { color: T.white, fontWeight: '800', fontSize: 17 },
  backBtn:        { width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },
  list:           { padding: 16, paddingBottom: 48, gap: 12 },
  statusBanner:   { flexDirection: 'row', alignItems: 'center', gap: 12, borderRadius: 14, padding: 14, borderWidth: 1.5 },
  statusLabel:    { fontSize: 14, fontWeight: '800' },
  statusNote:     { fontSize: 12, color: T.ink3, marginTop: 2, lineHeight: 18 },

  // ── Receipt card (paid bookings) ───────────────────────────
  receiptCard: {
    backgroundColor: T.white,
    borderRadius: 16,
    padding: 20,
    gap: 4,
  },
  paidStamp: {
    position: 'absolute',
    top: 14,
    right: 14,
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
  receiptDate:    { fontSize: 11, color: T.ink3, fontWeight: '600', marginBottom: 6 },
  dashedDivider:  { borderBottomWidth: 1, borderStyle: 'dashed', borderColor: T.border, marginVertical: 10 },
  lineRow:        { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', gap: 10, paddingVertical: 3 },
  lineLabel:      { fontSize: 12.5, color: T.ink3, fontWeight: '600', flex: 1 },
  lineVal:        { fontSize: 12.5, color: T.ink, fontWeight: '700', flex: 1.3, textAlign: 'right' },
  totalLineRow:   { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 4 },
  totalLineLabel: { fontSize: 13, fontWeight: '800', color: T.ink, letterSpacing: 0.3 },
  totalLineVal:   { fontSize: 22, fontWeight: '800', color: T.coral },
  refRow:         { gap: 2 },
  refLabel:       { fontSize: 10, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', letterSpacing: 0.4 },
  refVal:         { fontSize: 11, color: T.ink3, fontWeight: '600', fontFamily: 'monospace' },

  rejectionBox:   { backgroundColor: '#fef2f2', borderRadius: 12, padding: 14, borderLeftWidth: 3, borderLeftColor: '#ef4444' },
  reassignBox:    { backgroundColor: '#fef3c7', borderLeftColor: '#f59e0b' },
  rejectionHeader:{ flexDirection: 'row', alignItems: 'center', gap: 6, marginBottom: 6 },
  rejectionTitle: { fontSize: 13, fontWeight: '700', color: '#ef4444' },
  rejectionReason:{ fontSize: 13, color: '#7f1d1d', lineHeight: 20 },
  section:        { backgroundColor: T.white, borderRadius: 14, padding: 14, gap: 6 },
  sectionTitle:   { fontSize: 11, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', marginBottom: 4, paddingBottom: 6, borderBottomWidth: 1, borderBottomColor: T.border },
  row:            { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', gap: 8 },
  label:          { fontSize: 12, color: T.ink3, fontWeight: '600', flex: 1 },
  val:            { fontSize: 13, color: T.ink, fontWeight: '600', flex: 2, textAlign: 'right' },
  totalBox:       { backgroundColor: T.teal, borderRadius: 16, padding: 20, alignItems: 'center', gap: 4 },
  totalLabel:     { fontSize: 13, color: 'rgba(255,255,255,0.7)', fontWeight: '600' },
  totalVal:       { fontSize: 28, fontWeight: '800', color: T.white },
  ratingRow:      { flexDirection: 'row', alignItems: 'center', gap: 4 },
  ratingVal:      { fontSize: 14, fontWeight: '700', color: T.ink, marginLeft: 6 },
  ratingComment:  { fontSize: 13, color: T.ink3, fontStyle: 'italic', lineHeight: 20, marginTop: 4 },
  actions:        { gap: 10 },
  actionBtn:      { borderRadius: 14, overflow: 'hidden' },
  actionBtnGrad:  { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 15 },
  actionBtnTxt:   { color: T.white, fontWeight: '800', fontSize: 15 },
});