import React, { useState, useEffect, useRef } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity,
  ActivityIndicator, Animated, Vibration, Modal,
  TextInput, ScrollView,
} from 'react-native';
import { CameraView, useCameraPermissions } from 'expo-camera';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter } from 'expo-router';
import { spotsApi, reviewsApi } from '../../../services/api';

const T = {
  coral:   '#e85d4f',
  coralDk: '#c73e2f',
  teal:    '#2d6a4f',
  success: '#0e9f6e',
  warning: '#f59e0b',
  danger:  '#e85d4f',
  ink:     '#2d1f1c',
  ink3:    '#9b7b6e',
  border:  '#f0e4dc',
  sand:    '#f0ebe0',
  white:   '#ffffff',
  text:    '#2d1f1c',
  muted:   '#9b7b6e',
};

function parseQrData(raw: string): string | null {
  const trimmed = raw.trim();
  if (!trimmed) return null;
  if (/^SPOT-.+$/i.test(trimmed)) return trimmed;
  if (/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i.test(trimmed)) return trimmed;
  const urlMatch = trimmed.match(/\/spots\/([a-f0-9-]{36})/i);
  if (urlMatch) return urlMatch[1];
  return null;
}

type ScanState = 'idle' | 'scanning' | 'success' | 'error' | 'duplicate';

// Star Rating Component
function StarRating({ rating, onRate }: { rating: number; onRate: (r: number) => void }) {
  return (
    <View style={{ flexDirection: 'row', gap: 8, justifyContent: 'center', marginVertical: 12 }}>
      {[1, 2, 3, 4, 5].map(i => (
        <TouchableOpacity key={i} onPress={() => onRate(i)} activeOpacity={0.7}>
          <Ionicons
            name={i <= rating ? 'star' : 'star-outline'}
            size={36}
            color={i <= rating ? '#fbbf24' : T.border}
          />
        </TouchableOpacity>
      ))}
    </View>
  );
}

// Review Modal
function ReviewModal({
  visible,
  spotId,
  spotName,
  onClose,
  onSubmit,
}: {
  visible: boolean;
  spotId: string;
  spotName: string;
  onClose: () => void;
  onSubmit: () => void;
}) {
  const [rating, setRating] = useState(0);
  const [comment, setComment] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const handleSubmit = async () => {
    if (rating === 0) {
      setError('Please select a star rating.');
      return;
    }
    setLoading(true);
    setError('');
    try {
      await reviewsApi.store({
        tourist_spot_id: spotId,
        rating,
        comment: comment.trim() || null,
      });
      onSubmit();
    } catch (err: any) {
      setError(err.response?.data?.message ?? 'Failed to submit review.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <Modal visible={visible} transparent animationType="slide">
      <View style={rm.overlay}>
        <View style={rm.card}>
          <View style={rm.strip} />
          <ScrollView contentContainerStyle={rm.body} keyboardShouldPersistTaps="handled">
            <TouchableOpacity style={rm.closeBtn} onPress={onClose}>
              <Ionicons name="close" size={18} color={T.muted} />
            </TouchableOpacity>
            <Text style={rm.emoji}>⭐</Text>
            <Text style={rm.title}>Rate Your Visit</Text>
            <Text style={rm.sub}>
              How was your experience at{'\n'}
              <Text style={{ color: T.coral, fontWeight: '700' }}>{spotName}</Text>?
            </Text>
            <StarRating rating={rating} onRate={setRating} />
            {rating > 0 && (
              <Text style={rm.ratingLabel}>
                {['', 'Poor', 'Fair', 'Good', 'Very Good', 'Excellent'][rating]}
              </Text>
            )}
            <View style={rm.inputWrap}>
              <TextInput
                style={rm.input}
                placeholder="Share your experience (optional)..."
                placeholderTextColor={T.muted}
                value={comment}
                onChangeText={setComment}
                multiline
                numberOfLines={4}
                textAlignVertical="top"
              />
            </View>
            {!!error && <Text style={rm.error}>{error}</Text>}
            <TouchableOpacity onPress={handleSubmit} disabled={loading} activeOpacity={0.88} style={{ borderRadius: 12, overflow: 'hidden', marginTop: 8 }}>
              <LinearGradient colors={[T.coral, T.coralDk]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={rm.btn}>
                {loading ? (
                  <ActivityIndicator color={T.white} />
                ) : (
                  <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                    <Ionicons name="send-outline" size={16} color={T.white} />
                    <Text style={rm.btnText}>Submit Review</Text>
                  </View>
                )}
              </LinearGradient>
            </TouchableOpacity>
            <TouchableOpacity style={rm.skipBtn} onPress={onClose}>
              <Text style={rm.skipText}>Maybe Later</Text>
            </TouchableOpacity>
          </ScrollView>
        </View>
      </View>
    </Modal>
  );
}

const rm = StyleSheet.create({
  overlay:    { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  card:       { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, overflow: 'hidden', maxHeight: '90%' },
  strip:      { height: 4, backgroundColor: T.coral },
  body:       { padding: 24, alignItems: 'center', paddingBottom: 40 },
  closeBtn:   { position: 'absolute', top: 12, right: 12, width: 32, height: 32, borderRadius: 16, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  emoji:      { fontSize: 48, marginTop: 8 },
  title:      { fontSize: 22, fontWeight: '800', color: T.ink, marginTop: 8 },
  sub:        { fontSize: 13, color: T.muted, textAlign: 'center', marginTop: 6, lineHeight: 20 },
  ratingLabel:{ fontSize: 14, fontWeight: '700', color: T.coral, marginTop: -4 },
  inputWrap:  { width: '100%', borderWidth: 1.5, borderColor: T.border, borderRadius: 12, marginTop: 12, backgroundColor: '#fefcf8' },
  input:      { padding: 12, fontSize: 14, color: T.ink, minHeight: 90 },
  error:      { color: T.danger, fontSize: 12, marginTop: 8, textAlign: 'center' },
  btn:        { paddingVertical: 14, alignItems: 'center', justifyContent: 'center' },
  btnText:    { color: T.white, fontWeight: '700', fontSize: 15 },
  skipBtn:    { marginTop: 12 },
  skipText:   { color: T.muted, fontSize: 13, fontWeight: '600' },
});

export default function ScannerScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const [permission, requestPermission] = useCameraPermissions();
  const [scanState, setScanState] = useState<ScanState>('idle');
  const [message, setMessage] = useState('');
  const [spotName, setSpotName] = useState('');
  const [spotId, setSpotId] = useState('');
  const [showReview, setShowReview] = useState(false);
  const [reviewDone, setReviewDone] = useState(false);
  const pulseAnim = useRef(new Animated.Value(1)).current;
  const resultAnim = useRef(new Animated.Value(0)).current;

  useEffect(() => {
    if (!permission?.granted) requestPermission();
  }, []);

  useEffect(() => {
    const pulse = Animated.loop(
      Animated.sequence([
        Animated.timing(pulseAnim, { toValue: 1.05, duration: 800, useNativeDriver: true }),
        Animated.timing(pulseAnim, { toValue: 1, duration: 800, useNativeDriver: true }),
      ])
    );
    pulse.start();
    return () => pulse.stop();
  }, []);

  const showResult = () => {
    Animated.spring(resultAnim, { toValue: 1, useNativeDriver: true, tension: 80, friction: 10 }).start();
  };

  const reset = () => {
    Animated.timing(resultAnim, { toValue: 0, duration: 180, useNativeDriver: true }).start(() => {
      setScanState('idle');
      setMessage('');
      setSpotName('');
      setSpotId('');
      setReviewDone(false);
    });
  };

  const handleScan = async ({ data }: { data: string }) => {
    if (scanState !== 'idle') return;
    setScanState('scanning');
    Vibration.vibrate(60);

    const qrData = parseQrData(data);
    if (!qrData) {
      setScanState('error');
      setMessage('This QR code is not a valid Opol tourist spot.');
      showResult();
      return;
    }

    try {
      const res = await spotsApi.checkIn(qrData, { method: 'qr_scan' });
      setScanState('success');
      setSpotName(res.data.spot?.name ?? '');
      setSpotId(res.data.spot_id ?? res.data.spot?.id ?? '');
      setMessage(res.data.message ?? 'Check-in successful!');
      Vibration.vibrate([0, 80, 60, 80]);
      showResult();
    } catch (err: any) {
      const status = err.response?.status;
      const msg = err.response?.data?.message ?? 'Check-in failed. Please try again.';
      setScanState(status === 409 ? 'duplicate' : 'error');
      setMessage(msg);
      showResult();
    }
  };

  if (!permission?.granted) {
    return (
      <View style={[s.permWrap, { paddingTop: insets.top }]}>
        <LinearGradient colors={[T.coral, T.coralDk]} style={s.permIcon}>
          <Ionicons name="camera-outline" size={40} color={T.white} />
        </LinearGradient>
        <Text style={s.permTitle}>Camera Access Needed</Text>
        <Text style={s.permSub}>Allow camera access to scan QR codes at tourist spots.</Text>
        <TouchableOpacity style={s.permBtn} onPress={requestPermission} activeOpacity={0.85}>
          <LinearGradient colors={[T.coral, T.coralDk]} style={s.permBtnGrad}>
            <Text style={s.permBtnTxt}>Grant Permission</Text>
          </LinearGradient>
        </TouchableOpacity>
      </View>
    );
  }

  return (
    <View style={s.root}>
      <CameraView
        style={StyleSheet.absoluteFillObject}
        barcodeScannerSettings={{ barcodeTypes: ['qr'] }}
        onBarcodeScanned={scanState === 'idle' ? handleScan : undefined}
      />

      <View style={s.overlayTop} />
      <View style={s.overlayBottom} />
      <View style={s.overlayLeft} />
      <View style={s.overlayRight} />

      <LinearGradient colors={['rgba(0,0,0,0.7)', 'transparent']} style={[s.topBar, { paddingTop: insets.top }]}>
        <TouchableOpacity style={s.backBtn} onPress={() => router.back()}>
          <Ionicons name="arrow-back" size={22} color={T.white} />
        </TouchableOpacity>
        <Text style={s.topTitle}>Scan QR Code</Text>
        <View style={{ width: 42 }} />
      </LinearGradient>

      <View style={s.frameWrap}>
        <Text style={s.hint}>Point camera at the QR code</Text>
        <Animated.View style={[s.frame, { transform: [{ scale: pulseAnim }] }]}>
          <View style={[s.corner, s.tl]} />
          <View style={[s.corner, s.tr]} />
          <View style={[s.corner, s.bl]} />
          <View style={[s.corner, s.br]} />
          {scanState === 'scanning' && (
            <View style={s.frameCenter}>
              <ActivityIndicator size="large" color={T.white} />
              <Text style={s.frameHint}>Checking in…</Text>
            </View>
          )}
        </Animated.View>
        <Text style={s.subHint}>QR codes are displayed at each tourist spot entrance</Text>
      </View>

      {/* Result card */}
      {scanState !== 'idle' && scanState !== 'scanning' && (
        <Animated.View
          style={[
            s.resultCard,
            {
              paddingBottom: insets.bottom + 120,
              transform: [{ translateY: resultAnim.interpolate({ inputRange: [0, 1], outputRange: [300, 0] }) }],
              opacity: resultAnim,
            },
          ]}
        >
          <TouchableOpacity style={s.closeBtn} onPress={reset} activeOpacity={0.8}>
            <Ionicons name="close" size={18} color={T.muted} />
          </TouchableOpacity>

          <View
            style={[
              s.resultIcon,
              {
                backgroundColor:
                  scanState === 'success'
                    ? T.success + '20'
                    : scanState === 'duplicate'
                    ? T.warning + '20'
                    : T.danger + '20',
              },
            ]}
          >
            <Ionicons
              name={
                scanState === 'success'
                  ? 'checkmark-circle'
                  : scanState === 'duplicate'
                  ? 'time-outline'
                  : 'close-circle'
              }
              size={48}
              color={
                scanState === 'success'
                  ? T.success
                  : scanState === 'duplicate'
                  ? T.warning
                  : T.danger
              }
            />
          </View>

          <Text style={s.resultTitle}>
            {scanState === 'success'
              ? 'Checked In!'
              : scanState === 'duplicate'
              ? 'Already Visited'
              : 'Check-in Failed'}
          </Text>

          {spotName ? <Text style={s.resultSpot}>{spotName}</Text> : null}
          <Text style={s.resultMsg}>{message}</Text>

          {scanState === 'success' && !reviewDone && (
            <View style={s.reviewPrompt}>
              <Ionicons name="star-outline" size={16} color={T.coral} />
              <Text style={s.reviewPromptTxt}>Enjoyed your visit? Leave a review!</Text>
            </View>
          )}

          {scanState === 'success' && reviewDone && (
            <View style={[s.reviewPrompt, { backgroundColor: T.success + '15' }]}>
              <Ionicons name="checkmark-circle" size={16} color={T.success} />
              <Text style={[s.reviewPromptTxt, { color: T.success }]}>Review submitted! Thank you!</Text>
            </View>
          )}

          {scanState === 'duplicate' && (
            <View style={[s.tipBox, { backgroundColor: T.warning + '15' }]}>
              <Ionicons name="information-circle-outline" size={16} color={T.warning} />
              <Text style={s.tipTxt}>
                You can only check in once per spot per day. Come back tomorrow!
              </Text>
            </View>
          )}

          <View style={s.resultBtns}>
            {scanState === 'success' && !reviewDone && (
              <>
                <TouchableOpacity style={s.reviewBtn} onPress={() => setShowReview(true)} activeOpacity={0.88}>
                  <LinearGradient
                    colors={[T.coral, T.coralDk]}
                    start={{ x: 0, y: 0 }}
                    end={{ x: 1, y: 0 }}
                    style={s.reviewBtnGrad}
                  >
                    <Ionicons name="star-outline" size={16} color={T.white} />
                    <Text style={s.reviewBtnTxt}>Write a Review</Text>
                  </LinearGradient>
                </TouchableOpacity>
                <TouchableOpacity style={s.doneBtn} onPress={() => router.back()} activeOpacity={0.85}>
                  <Text style={s.doneBtnTxt}>Done</Text>
                </TouchableOpacity>
              </>
            )}
            {scanState === 'success' && reviewDone && (
              <TouchableOpacity
                style={[s.doneBtn, { flex: 1, borderColor: T.success }]}
                onPress={() => router.back()}
                activeOpacity={0.85}
              >
                <Ionicons name="checkmark-outline" size={16} color={T.success} />
                <Text style={[s.doneBtnTxt, { color: T.success }]}>Done</Text>
              </TouchableOpacity>
            )}
            {scanState === 'duplicate' && (
              <TouchableOpacity style={[s.doneBtn, { flex: 1 }]} onPress={() => router.back()} activeOpacity={0.85}>
                <Text style={s.doneBtnTxt}>Done</Text>
              </TouchableOpacity>
            )}
            {scanState === 'error' && (
              <TouchableOpacity style={s.scanAgainBtn} onPress={reset} activeOpacity={0.85}>
                <Ionicons name="qr-code-outline" size={16} color={T.coral} />
                <Text style={s.scanAgainTxt}>Scan Again</Text>
              </TouchableOpacity>
            )}
          </View>
        </Animated.View>
      )}

      <LinearGradient
        colors={['transparent', 'rgba(0,0,0,0.6)']}
        style={[s.bottomBar, { paddingBottom: insets.bottom + 16 }]}
      >
        <View style={s.bottomInfo}>
          <Ionicons name="information-circle-outline" size={16} color="rgba(255,255,255,0.7)" />
          <Text style={s.bottomTxt}>Check in once per spot per day</Text>
        </View>
      </LinearGradient>

      {/* Review Modal */}
      {showReview && (
        <ReviewModal
          visible={showReview}
          spotId={spotId}
          spotName={spotName}
          onClose={() => setShowReview(false)}
          onSubmit={() => {
            setShowReview(false);
            setReviewDone(true);
          }}
        />
      )}
    </View>
  );
}

const FRAME_SIZE = 250;
const CORNER_SIZE = 28;
const OVERLAY_C = 'rgba(0,0,0,0.55)';

const s = StyleSheet.create({
  root: { flex: 1, backgroundColor: '#000' },
  overlayTop: { position: 'absolute', top: 0, left: 0, right: 0, height: '30%', backgroundColor: OVERLAY_C },
  overlayBottom: { position: 'absolute', bottom: 0, left: 0, right: 0, height: '30%', backgroundColor: OVERLAY_C },
  overlayLeft: { position: 'absolute', top: '30%', left: 0, width: '10%', height: '40%', backgroundColor: OVERLAY_C },
  overlayRight: { position: 'absolute', top: '30%', right: 0, width: '10%', height: '40%', backgroundColor: OVERLAY_C },
  topBar: { position: 'absolute', top: 0, left: 0, right: 0, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingBottom: 24 },
  backBtn: { width: 42, height: 42, justifyContent: 'center', alignItems: 'center' },
  topTitle: { color: T.white, fontWeight: '700', fontSize: 17 },
  frameWrap: { flex: 1, justifyContent: 'center', alignItems: 'center' },
  hint: { color: T.white, fontWeight: '700', fontSize: 15, marginBottom: 24, textShadowColor: 'rgba(0,0,0,0.8)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 4 },
  frame: { width: FRAME_SIZE, height: FRAME_SIZE, justifyContent: 'center', alignItems: 'center' },
  corner: { position: 'absolute', width: CORNER_SIZE, height: CORNER_SIZE, borderColor: T.white, borderWidth: 3 },
  tl: { top: 0, left: 0, borderRightWidth: 0, borderBottomWidth: 0, borderTopLeftRadius: 4 },
  tr: { top: 0, right: 0, borderLeftWidth: 0, borderBottomWidth: 0, borderTopRightRadius: 4 },
  bl: { bottom: 0, left: 0, borderRightWidth: 0, borderTopWidth: 0, borderBottomLeftRadius: 4 },
  br: { bottom: 0, right: 0, borderLeftWidth: 0, borderTopWidth: 0, borderBottomRightRadius: 4 },
  frameCenter: { alignItems: 'center', gap: 8 },
  frameHint: { color: T.white, fontWeight: '600', fontSize: 13 },
  subHint: { color: 'rgba(255,255,255,0.55)', fontSize: 11, textAlign: 'center', paddingHorizontal: 32, marginTop: 24 },
  resultCard: { position: 'absolute', bottom: 0, left: 0, right: 0, backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, padding: 24, alignItems: 'center' },
  closeBtn: { position: 'absolute', top: 14, right: 14, width: 32, height: 32, borderRadius: 16, backgroundColor: '#f0f0f0', justifyContent: 'center', alignItems: 'center', zIndex: 10 },
  resultIcon: { width: 80, height: 80, borderRadius: 40, justifyContent: 'center', alignItems: 'center', marginBottom: 12, marginTop: 4 },
  resultTitle: { fontSize: 20, fontWeight: '800', color: T.ink, marginBottom: 4 },
  resultSpot: { fontSize: 15, fontWeight: '700', color: T.coral, marginBottom: 4 },
  resultMsg: { fontSize: 13, color: T.muted, textAlign: 'center', marginBottom: 12 },
  reviewPrompt: { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: T.coral + '12', borderRadius: 10, paddingHorizontal: 12, paddingVertical: 8, marginBottom: 16, width: '100%' },
  reviewPromptTxt: { flex: 1, fontSize: 12, color: T.coral, fontWeight: '600' },
  tipBox: { flexDirection: 'row', alignItems: 'flex-start', gap: 8, borderRadius: 10, padding: 10, marginBottom: 16, width: '100%' },
  tipTxt: { flex: 1, fontSize: 12, color: T.muted, lineHeight: 18 },
  resultBtns: { flexDirection: 'row', gap: 10, width: '100%' },
  reviewBtn: { flex: 1, borderRadius: 12, overflow: 'hidden' },
  reviewBtnGrad: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 13 },
  reviewBtnTxt: { color: T.white, fontWeight: '700', fontSize: 14 },
  doneBtn: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, borderWidth: 1.5, borderColor: '#e0e0e0', borderRadius: 12, paddingVertical: 13, paddingHorizontal: 20 },
  doneBtnTxt: { color: T.muted, fontWeight: '700', fontSize: 14 },
  scanAgainBtn: { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, borderWidth: 1.5, borderColor: T.coral, borderRadius: 12, paddingVertical: 13 },
  scanAgainTxt: { color: T.coral, fontWeight: '700', fontSize: 14 },
  bottomBar: { position: 'absolute', bottom: 0, left: 0, right: 0, paddingTop: 32 },
  bottomInfo: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6 },
  bottomTxt: { color: 'rgba(255,255,255,0.7)', fontSize: 11 },
  permWrap: { flex: 1, justifyContent: 'center', alignItems: 'center', padding: 32, backgroundColor: '#fefcf8' },
  permIcon: { width: 90, height: 90, borderRadius: 45, justifyContent: 'center', alignItems: 'center', marginBottom: 24 },
  permTitle: { fontSize: 20, fontWeight: '800', color: T.ink, marginBottom: 8 },
  permSub: { color: T.muted, textAlign: 'center', marginBottom: 32, lineHeight: 22 },
  permBtn: { borderRadius: 12, overflow: 'hidden', width: '100%' },
  permBtnGrad: { paddingVertical: 14, alignItems: 'center' },
  permBtnTxt: { color: T.white, fontWeight: '800', fontSize: 15 },
});