import React, { useState, useEffect, useCallback, useMemo, useRef } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity, ScrollView,
  ActivityIndicator, Alert, TextInput, KeyboardAvoidingView, Platform,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router, useLocalSearchParams, useFocusEffect } from 'expo-router';
import { bookingApi, reviewsApi } from '../../../services/api';
import { T, displayDate } from './bookingShared';
import PaymentCelebration from '../../../../components/PaymentCelebration'; // adjust path

// Same overall structure as RateBookingScreen.tsx (single guide rating),
// but a service_only booking can have multiple services in one booking
// (e.g. transportation + accommodation combined) — each rated
// independently in this one screen, submitted together in one request.
// The anonymity choice is shared across the whole submission rather than
// asked separately per service, since re-asking the same yes/no for
// every service in one sitting would be redundant friction.
export default function RateServiceBookingScreen() {
  const insets = useSafeAreaInsets();
  const { id, returnTo, kind } = useLocalSearchParams<{ id: string; returnTo?: string; kind?: string }>();
  const goBack = () => {
    if (returnTo) router.replace(returnTo as any);
    else router.back();
  };

  const [booking,    setBooking]    = useState<any>(null);
  const [loading,    setLoading]    = useState(true);
  const [submitting, setSubmitting] = useState(false);
  const [alreadyRated, setAlreadyRated] = useState(false);
  // Set once a rating was sent — stops a refocus-triggered reload from
  // popping the "Already Rated" alert on top of the Thank-you one, and lets
  // us cancel the pending timer if the screen unmounts first.
  const submittedRef = useRef(false);
  const thanksTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  useEffect(() => () => { if (thanksTimer.current) clearTimeout(thanksTimer.current); }, []);
  const [celebrate, setCelebrate] = useState(false);   // soft chime + gentle confetti after submitting

  // A CUSTOM tour's services are rated here too (the guide is rated on its own
  // screen). Some may already be rated — only the unrated ones are listed.
  // Decided from the BOOKING itself, not only from the `kind` this screen was opened
  // with: any other way in (a notification, an older screen) leaves `kind` out, and a
  // custom tour then went to the service-only endpoint, which answered "No query
  // results for model [TourGuideBooking]".
  const isCustom = kind === 'custom' || booking?.booking_type === 'custom';

  // Keyed by service id — each service gets its own independent rating
  // and comment, rather than one shared value for the whole booking.
  const [ratings,  setRatings]  = useState<Record<string, number>>({});
  const [comments, setComments] = useState<Record<string, string>>({});

  const [isAnonymous, setIsAnonymous]     = useState(false);
  const [anonymousName, setAnonymousName] = useState('');
  const [shuffling, setShuffling]         = useState(false);

  const services: any[] = useMemo(() => {
    const ratedIds = new Set<string>((booking?.my_service_ratings ?? []).map((r: any) => r.service_id));
    return (booking?.services ?? []).filter((svc: any) => !isCustom || !ratedIds.has(svc.id));
  }, [booking, isCustom]);
  const allRated = useMemo(
    () => services.length > 0 && services.every(svc => (ratings[svc.id] ?? 0) > 0),
    [services, ratings],
  );

  const load = useCallback(async () => {
    try {
      if (submittedRef.current) return;
      const res = await bookingApi.mine();
      const all = res.data?.data ?? [];
      const found = all.find((b: any) => b.id === id);
      setBooking(found ?? null);
      const custom = kind === 'custom' || found?.booking_type === 'custom';

      // Mirrors RateBookingScreen.tsx's same up-front already-rated
      // check — the tourist should never see a form for something
      // they've already reviewed, rather than finding out only after
      // filling it all out and hitting Submit.
      const remainingCustom = custom
        ? (found?.services ?? []).filter((svc: any) => !(found?.my_service_ratings ?? []).some((r: any) => r.service_id === svc.id))
        : [];
      if (custom ? (!!found && remainingCustom.length === 0) : found?.already_rated) {
        setAlreadyRated(true);
        Alert.alert(
          'Already Rated',
          'You have already rated the services in this booking. Thank you for your feedback!',
          [{ text: 'OK', onPress: () => goBack() }]
        );
      }
    } catch (e) {
      console.warn('RateServiceBooking load error', e);
    } finally {
      setLoading(false);
    }
  }, [id, kind]);

  useFocusEffect(
    useCallback(() => {
      load();
    }, [load])
  );

  const shuffleAnonymousName = async () => {
    setShuffling(true);
    try {
      const res = await reviewsApi.randomAnonymousName();
      setAnonymousName(res.data?.name ?? '');
    } catch {
      // Non-fatal — backend generates one server-side if none is sent.
    } finally {
      setShuffling(false);
    }
  };

  useEffect(() => {
    if (isAnonymous && !anonymousName) {
      shuffleAnonymousName();
    }
  }, [isAnonymous]);

  const handleSubmit = async () => {
    if (!allRated) {
      Alert.alert('Rating Required', 'Please rate every service before submitting.');
      return;
    }
    setSubmitting(true);
    try {
      await (isCustom ? bookingApi.rateCustomServices : bookingApi.rateService)(id!, {
        ratings: services.map(svc => ({
          service_id: svc.id,
          rating:     ratings[svc.id],
          comment:    comments[svc.id]?.trim() || null,
        })),
        is_anonymous:   isAnonymous,
        anonymous_name: isAnonymous ? anonymousName : null,
      });
      submittedRef.current = true;
      setCelebrate(true);
      // Let the chime and confetti play before the dialog covers the screen.
      thanksTimer.current = setTimeout(() => {
        Alert.alert('Thank You! 🌟', 'Your ratings have been submitted.', [
          { text: 'OK', onPress: () => goBack() },
        ]);
      }, 1500);
    } catch (e: any) {
      Alert.alert('Submission Failed', e?.response?.data?.message ?? 'Could not submit your ratings. Please try again.');
    } finally {
      setSubmitting(false);
    }
  };

  if (loading) {
    return (
      <View style={s.loadingRoot}>
        <ActivityIndicator size="large" color={T.coral} />
      </View>
    );
  }

  if (!booking) {
    return (
      <View style={s.loadingRoot}>
        <Text style={{ color: T.ink3, fontSize: 15 }}>Booking not found.</Text>
        <TouchableOpacity onPress={() => router.back()} style={{ marginTop: 16 }}>
          <Text style={{ color: T.coral, fontWeight: '700' }}>Go Back</Text>
        </TouchableOpacity>
      </View>
    );
  }

  // Prevents the form from flashing on screen underneath the Alert
  // above, same reasoning as RateBookingScreen.tsx.
  if (alreadyRated) {
    return (
      <View style={s.loadingRoot}>
        <ActivityIndicator size="large" color={T.coral} />
      </View>
    );
  }

  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <View style={s.root}>
        {celebrate && <PaymentCelebration variant="review" onDone={() => setCelebrate(false)} />}
        <LinearGradient colors={[T.coral, T.coralDark]} style={[s.header, { paddingTop: insets.top + 12 }]}>
          <TouchableOpacity onPress={() => router.back()} style={s.backBtn}>
            <Ionicons name="arrow-back" size={22} color={T.white} />
          </TouchableOpacity>
          <Text style={s.headerTitle}>{isCustom ? 'Rate Your Services' : 'Rate These Services'}</Text>
          <View style={{ width: 36 }} />
        </LinearGradient>

        <ScrollView contentContainerStyle={s.list} showsVerticalScrollIndicator={false}>

          {booking.booking_date && (
            <Text style={s.dateNote}>Booking on {displayDate(booking.booking_date)}</Text>
          )}

          {services.map(svc => {
            const rating = ratings[svc.id] ?? 0;
            return (
              <View key={svc.id} style={s.section}>
                <Text style={s.serviceName}>{svc.name}</Text>
                <View style={s.starsRow}>
                  {[1, 2, 3, 4, 5].map(i => (
                    <TouchableOpacity
                      key={i}
                      onPress={() => setRatings(prev => ({ ...prev, [svc.id]: i }))}
                      activeOpacity={0.7}
                      style={s.starBtn}
                    >
                      <Ionicons
                        name={i <= rating ? 'star' : 'star-outline'}
                        size={34}
                        color={i <= rating ? '#fbbf24' : T.border}
                      />
                    </TouchableOpacity>
                  ))}
                </View>
                {rating > 0 && (
                  <Text style={s.ratingLabel}>
                    {['Poor', 'Fair', 'Good', 'Very Good', 'Excellent'][rating - 1]}
                  </Text>
                )}
                <TextInput
                  style={s.textInput}
                  value={comments[svc.id] ?? ''}
                  onChangeText={(txt) => setComments(prev => ({ ...prev, [svc.id]: txt }))}
                  placeholder={`Tell us about ${svc.name} (optional)…`}
                  placeholderTextColor={T.ink3}
                  multiline
                  numberOfLines={3}
                />
              </View>
            );
          })}

          <TouchableOpacity
            style={s.anonRow}
            onPress={() => setIsAnonymous(p => !p)}
            activeOpacity={0.8}
          >
            <Ionicons
              name={isAnonymous ? 'checkbox' : 'square-outline'}
              size={22}
              color={isAnonymous ? T.teal : T.border}
            />
            <View style={{ flex: 1 }}>
              <Text style={s.anonTitle}>Post anonymously</Text>
              <Text style={s.anonSub}>
                {isAnonymous
                  ? 'Your reviews will show under a random tourism-themed name instead of your real name.'
                  : 'Your reviews will show your real name and photo.'}
              </Text>
            </View>
          </TouchableOpacity>

          {isAnonymous && (
            <View style={s.aliasRow}>
              <View style={{ flex: 1 }}>
                <Text style={s.aliasLabel}>You'll appear as</Text>
                {shuffling ? (
                  <ActivityIndicator size="small" color={T.coral} style={{ marginTop: 4, alignSelf: 'flex-start' }} />
                ) : (
                  <Text style={s.aliasName}>{anonymousName || '—'}</Text>
                )}
              </View>
              <TouchableOpacity
                style={s.shuffleBtn}
                onPress={shuffleAnonymousName}
                disabled={shuffling}
                activeOpacity={0.75}
              >
                <Ionicons name="shuffle" size={16} color={T.coral} />
                <Text style={s.shuffleBtnTxt}>Shuffle</Text>
              </TouchableOpacity>
            </View>
          )}

          <TouchableOpacity
            style={[s.submitBtn, (submitting || !allRated) && { opacity: 0.6 }]}
            onPress={handleSubmit}
            disabled={submitting || !allRated}
          >
            {submitting
              ? <View style={s.submitBtnGrad}><ActivityIndicator color={T.white} /></View>
              : <LinearGradient colors={[T.coral, T.teal]} style={s.submitBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                  <Ionicons name="checkmark-circle-outline" size={18} color={T.white} />
                  <Text style={s.submitBtnTxt}>Submit Ratings</Text>
                </LinearGradient>
            }
          </TouchableOpacity>

        </ScrollView>
      </View>
    </KeyboardAvoidingView>
  );
}

const s = StyleSheet.create({
  root:        { flex: 1, backgroundColor: T.bg },
  loadingRoot: { flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: T.bg },
  header:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingBottom: 16 },
  headerTitle: { color: T.white, fontWeight: '800', fontSize: 17 },
  backBtn:     { width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },
  list:        { padding: 16, paddingBottom: 48, gap: 14 },

  dateNote:    { fontSize: 12, color: T.ink3, textAlign: 'center', fontWeight: '600' },

  section:      { backgroundColor: T.white, borderRadius: 14, padding: 16, gap: 10 },
  serviceName:  { fontSize: 15, fontWeight: '800', color: T.ink, textAlign: 'center' },

  starsRow:    { flexDirection: 'row', justifyContent: 'center', gap: 6 },
  starBtn:     { padding: 2 },
  ratingLabel: { fontSize: 13, fontWeight: '700', color: T.coral, textAlign: 'center' },

  textInput: { backgroundColor: T.bg, borderRadius: 12, padding: 13, borderWidth: 1, borderColor: T.border, fontSize: 14, color: T.ink, minHeight: 70, textAlignVertical: 'top' },

  anonRow:  { flexDirection: 'row', alignItems: 'flex-start', gap: 10, backgroundColor: T.white, borderRadius: 14, padding: 14 },
  anonTitle:{ fontSize: 13.5, fontWeight: '700', color: T.ink },
  anonSub:  { fontSize: 11.5, color: T.ink3, marginTop: 2, lineHeight: 16 },
  aliasRow:    { flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.coral + '40', borderRadius: 14, padding: 14 },
  aliasLabel:  { fontSize: 10, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', letterSpacing: 0.3 },
  aliasName:   { fontSize: 16, fontWeight: '800', color: T.coral, marginTop: 2 },
  shuffleBtn:  { flexDirection: 'row', alignItems: 'center', gap: 4, borderWidth: 1.5, borderColor: T.coral, borderRadius: 20, paddingHorizontal: 12, paddingVertical: 8 },
  shuffleBtnTxt: { fontSize: 12, fontWeight: '700', color: T.coral },

  submitBtn:     { borderRadius: 14, overflow: 'hidden', marginTop: 6 },
  submitBtnGrad: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 15 },
  submitBtnTxt:  { color: T.white, fontWeight: '800', fontSize: 15 },
});