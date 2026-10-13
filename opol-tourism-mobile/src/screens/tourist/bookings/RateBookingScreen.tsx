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

export default function RateBookingScreen() {
  const insets = useSafeAreaInsets();
  const { id, returnTo } = useLocalSearchParams<{ id: string; returnTo?: string }>();

  // FIX: this screen lives inside the Bookings tab's own nested stack —
  // navigating to it from a DIFFERENT tab (e.g. Home) switches the active
  // tab as a side effect of entering that nested stack. A plain
  // router.back() afterward only pops within whichever tab is now active
  // (Bookings), not back to wherever the tourist actually started (e.g.
  // Home, if they got here via a notification). Using the explicit
  // returnTo param (when the caller provided one) via router.replace()
  // correctly returns to the real origin instead; falls back to normal
  // back navigation when no returnTo was given (e.g. reached directly
  // from within the Bookings tab itself, where back navigation already
  // behaves correctly).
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

  const [rating,  setRating]  = useState(0);
  const [comment, setComment] = useState('');
  const [isAnonymous, setIsAnonymous]     = useState(false);
  const [anonymousName, setAnonymousName] = useState('');
  const [shuffling, setShuffling]         = useState(false);

  const load = useCallback(async () => {
    try {
      if (submittedRef.current) return;
      const res = await bookingApi.mine();
      const all = res.data?.data ?? [];
      const found = all.find((b: any) => b.id === id);
      setBooking(found ?? null);

      // Already-rated check — previously this only surfaced as a 422
      // error from the backend after filling out the whole form and
      // hitting Submit. Checking booking.rating (sent by formatBooking()
      // as non-null once a rating exists) up front means the tourist
      // never even sees a form for something they've already reviewed.
      if (found?.rating !== null && found?.rating !== undefined) {
        setAlreadyRated(true);
        Alert.alert(
          'Already Rated',
          'You have already rated this tour. Thank you for your feedback!',
          [{ text: 'OK', onPress: () => goBack() }]
        );
      }
    } catch (e) {
      console.warn('RateBooking load error', e);
    } finally {
      setLoading(false);
    }
  }, [id]);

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

  // Fetch an initial alias the moment anonymity is turned on.
  useEffect(() => {
    if (isAnonymous && !anonymousName) {
      shuffleAnonymousName();
    }
  }, [isAnonymous]);

  const handleSubmit = async () => {
    if (rating === 0) {
      Alert.alert('Rating Required', 'Please select at least 1 star before submitting.');
      return;
    }
    setSubmitting(true);
    try {
      await bookingApi.rate(id!, {
        rating,
        comment: comment.trim() || null,
        is_anonymous: isAnonymous,
        // The exact alias previewed/shuffled to below — sent as-is so
        // what the tourist saw is exactly what gets posted.
        anonymous_name: isAnonymous ? anonymousName : null,
      });
      submittedRef.current = true;
      setCelebrate(true);
      // Let the chime and confetti play before the dialog covers the screen.
      thanksTimer.current = setTimeout(() => {
        Alert.alert('Thank You! 🌟', 'Your rating has been submitted.', [
          { text: 'OK', onPress: () => goBack() },
        ]);
      }, 1500);
    } catch (e: any) {
      Alert.alert('Submission Failed', e?.response?.data?.message ?? 'Could not submit your rating. Please try again.');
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

  // Never render the rating form once we know it's already been rated —
  // the Alert above is already navigating back; this just prevents the
  // form from flashing on screen underneath that alert in the meantime.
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
        {/* Header */}
        <LinearGradient colors={[T.coral, T.coralDark]} style={[s.header, { paddingTop: insets.top + 12 }]}>
          <TouchableOpacity onPress={() => router.back()} style={s.backBtn}>
            <Ionicons name="arrow-back" size={22} color={T.white} />
          </TouchableOpacity>
          <Text style={s.headerTitle}>Rate Your Guide</Text>
          <View style={{ width: 36 }} />
        </LinearGradient>

        <ScrollView contentContainerStyle={s.list} showsVerticalScrollIndicator={false}>

          {/* Guide info */}
          <View style={s.guideCard}>
            <View style={s.guideAvatar}>
              <Ionicons name="person" size={32} color={T.white} />
            </View>
            <Text style={s.guideName}>{booking.guide_name ?? 'Your Tour Guide'}</Text>
            {booking.booking_date && (
              <Text style={s.guideDate}>Tour on {displayDate(booking.booking_date)}</Text>
            )}
          </View>

          {/* Star picker */}
          <View style={s.section}>
            <Text style={s.sectionTitle}>How was your experience?</Text>
            <View style={s.starsRow}>
              {[1, 2, 3, 4, 5].map(i => (
                <TouchableOpacity key={i} onPress={() => setRating(i)} activeOpacity={0.7} style={s.starBtn}>
                  <Ionicons
                    name={i <= rating ? 'star' : 'star-outline'}
                    size={38}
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
          </View>

          {/* Comment */}
          <View style={s.section}>
            <Text style={s.sectionTitle}>Leave a comment (optional)</Text>
            <TextInput
              style={s.textInput}
              value={comment}
              onChangeText={setComment}
              placeholder="Tell us about your tour experience…"
              placeholderTextColor={T.ink3}
              multiline
              numberOfLines={4}
            />
          </View>

          {/* Post anonymously */}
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
                  ? 'Your review will show under a random tourism-themed name instead of your real name.'
                  : 'Your review will show your real name and photo.'}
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

          {/* Submit */}
          <TouchableOpacity
            style={[s.submitBtn, (submitting || rating === 0) && { opacity: 0.6 }]}
            onPress={handleSubmit}
            disabled={submitting || rating === 0}
          >
            {submitting
              ? <View style={s.submitBtnGrad}><ActivityIndicator color={T.white} /></View>
              : <LinearGradient colors={[T.coral, T.teal]} style={s.submitBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                  <Ionicons name="checkmark-circle-outline" size={18} color={T.white} />
                  <Text style={s.submitBtnTxt}>Submit Rating</Text>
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

  guideCard:   { alignItems: 'center', backgroundColor: T.white, borderRadius: 16, padding: 20, gap: 6 },
  guideAvatar: { width: 64, height: 64, borderRadius: 32, backgroundColor: T.teal, justifyContent: 'center', alignItems: 'center', marginBottom: 4 },
  guideName:   { fontSize: 17, fontWeight: '800', color: T.ink },
  guideDate:   { fontSize: 12, color: T.ink3 },

  section:      { backgroundColor: T.white, borderRadius: 14, padding: 16, gap: 10 },
  sectionTitle: { fontSize: 13, fontWeight: '700', color: T.ink, textAlign: 'center' },

  starsRow:    { flexDirection: 'row', justifyContent: 'center', gap: 6 },
  starBtn:     { padding: 2 },
  ratingLabel: { fontSize: 13, fontWeight: '700', color: T.coral, textAlign: 'center' },

  textInput: { backgroundColor: T.bg, borderRadius: 12, padding: 13, borderWidth: 1, borderColor: T.border, fontSize: 14, color: T.ink, minHeight: 90, textAlignVertical: 'top' },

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