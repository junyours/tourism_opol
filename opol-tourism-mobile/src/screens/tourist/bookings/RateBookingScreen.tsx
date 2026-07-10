import React, { useState, useEffect, useCallback } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity, ScrollView,
  ActivityIndicator, Alert, TextInput, KeyboardAvoidingView, Platform,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router, useLocalSearchParams } from 'expo-router';
import { bookingApi } from '../../../services/api';
import { T, displayDate } from './bookingShared';

export default function RateBookingScreen() {
  const insets = useSafeAreaInsets();
  const { id } = useLocalSearchParams<{ id: string }>();

  const [booking,    setBooking]    = useState<any>(null);
  const [loading,    setLoading]    = useState(true);
  const [submitting, setSubmitting] = useState(false);

  const [rating,  setRating]  = useState(0);
  const [comment, setComment] = useState('');

  const load = useCallback(async () => {
    try {
      const res = await bookingApi.mine();
      const all = res.data?.data ?? [];
      const found = all.find((b: any) => b.id === id);
      setBooking(found ?? null);
    } catch (e) {
      console.warn('RateBooking load error', e);
    } finally {
      setLoading(false);
    }
  }, [id]);

  useEffect(() => { load(); }, [load]);

  const handleSubmit = async () => {
    if (rating === 0) {
      Alert.alert('Rating Required', 'Please select at least 1 star before submitting.');
      return;
    }
    setSubmitting(true);
    try {
      await bookingApi.rate(id!, { rating, comment: comment.trim() || null });
      Alert.alert('Thank You! 🌟', 'Your rating has been submitted.', [
        { text: 'OK', onPress: () => router.back() },
      ]);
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

  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <View style={s.root}>
        {/* Header */}
        <LinearGradient colors={['#1a3a2a', '#2d5a40']} style={[s.header, { paddingTop: insets.top + 12 }]}>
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

  submitBtn:     { borderRadius: 14, overflow: 'hidden', marginTop: 6 },
  submitBtnGrad: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 15 },
  submitBtnTxt:  { color: T.white, fontWeight: '800', fontSize: 15 },
});