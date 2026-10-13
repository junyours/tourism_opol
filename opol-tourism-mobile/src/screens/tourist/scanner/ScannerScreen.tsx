import React, { useState, useEffect, useRef, useCallback } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity,
  ActivityIndicator, Animated, Vibration, ScrollView,
} from 'react-native';
import { CameraView, useCameraPermissions } from 'expo-camera';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useFocusEffect } from 'expo-router';
import { spotsApi, companionsApi } from '../../../services/api';
import {
  T, MAX_COMPANIONS, parseQrData,
  CheckInSetupModal, ReviewModal,
  Companion, VisitType, ScanState, ReceiptEntry,
} from './CheckInComponents';
import PaymentCelebration from '../../../../components/PaymentCelebration'; // adjust path

// ── Main Scanner Screen ───────────────────────────────────────
export default function ScannerScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const [permission, requestPermission] = useCameraPermissions();
  const [scanState, setScanState]       = useState<ScanState>('idle');
  const [cameraActive, setCameraActive] = useState(false);
  const [message, setMessage]           = useState('');
  const [spotName, setSpotName]         = useState('');
  const [spotId, setSpotId]             = useState('');
  const [visitId, setVisitId]           = useState('');
  const [showReview, setShowReview]     = useState(false);
  const [reviewDone, setReviewDone]     = useState(false);
  const [reviewCelebrate, setReviewCelebrate] = useState(false);   // gentle chime + confetti after the review is sent
  const [showSetup, setShowSetup]       = useState(true);
  const [visitType, setVisitType]       = useState<VisitType>('solo');
  const [companions, setCompanions]     = useState<Companion[]>([]);
  // Fully resolved individual companion ids (from individual Recent
  // Companion selections AND from selected groups' members, with any
  // per-visit exclusions already applied) — the backend only ever
  // receives explicit companion_id values, never group_ids.
  const [selectedPersonIds, setSelectedPersonIds] = useState<string[]>([]);
  const [saveAsGroup, setSaveAsGroup]   = useState(false);
  const [newGroupName, setNewGroupName] = useState('');
  const [totalPeople, setTotalPeople]   = useState(1);
  const [receipt, setReceipt]           = useState<ReceiptEntry[]>([]);
  // True only while the Scan tab is the one on screen. The camera and the
  // pulsing frame are switched off otherwise, so they do not keep running
  // (heat, battery) while the tourist is on Home, Map or Bookings.
  const [focused, setFocused]           = useState(false);
  const pulseAnim  = useRef(new Animated.Value(1)).current;
  const resultAnim = useRef(new Animated.Value(0)).current;

  // Synchronous re-entrancy lock. CameraView's onBarcodeScanned can fire
  // multiple times in rapid succession for the same physical QR (it keeps
  // scanning every frame until the camera stops), and React state updates
  // (setScanState) don't take effect until the next render — so a plain
  // `if (scanState !== 'idle') return` guard has a race window where two
  // near-simultaneous callback firings both still see 'idle' and both
  // proceed, sending two separate check-in requests for one scan. A ref
  // updates immediately/synchronously, closing that race window entirely.
  const isScanningRef = useRef(false);

  useEffect(() => {
    if (!permission?.granted) requestPermission();
  }, []);

  useEffect(() => {
    if (!focused) return;
    const pulse = Animated.loop(
      Animated.sequence([
        Animated.timing(pulseAnim, { toValue: 1.05, duration: 800, useNativeDriver: true }),
        Animated.timing(pulseAnim, { toValue: 1,    duration: 800, useNativeDriver: true }),
      ])
    );
    pulse.start();
    return () => pulse.stop();
  }, [focused]);

  const resetAllState = () => {
    isScanningRef.current = false;
    setScanState('idle');
    setMessage('');
    setSpotName('');
    setSpotId('');
    setVisitId('');
    setReviewDone(false);
    setReviewCelebrate(false);
    setVisitType('solo');
    setCompanions([]);
    setSelectedPersonIds([]);
    setSaveAsGroup(false);
    setNewGroupName('');
    setTotalPeople(1);
    setReceipt([]);
    setCameraActive(false);
  };

  useFocusEffect(
    useCallback(() => {
      resetAllState();
      setShowSetup(true);
      setFocused(true);
      return () => setFocused(false);
    }, [])
  );

  const showResult = () => {
    Animated.spring(resultAnim, { toValue: 1, useNativeDriver: true, tension: 80, friction: 10 }).start();
  };

  const reset = () => {
    Animated.timing(resultAnim, { toValue: 0, duration: 180, useNativeDriver: true }).start(() => {
      resetAllState();
      setShowSetup(true);
    });
  };

  const handleDone = () => {
    Animated.timing(resultAnim, { toValue: 0, duration: 180, useNativeDriver: true }).start(() => {
      resetAllState();
      setShowSetup(false);
      router.back();
    });
  };

  const handleSetupDone = (
    type: VisitType,
    manualCompanions: Companion[],
    finalPersonIds: string[],
    wantsSaveAsGroup: boolean,
    groupName: string,
  ) => {
    setVisitType(type);
    setCompanions(manualCompanions);
    setSelectedPersonIds(finalPersonIds);
    setSaveAsGroup(wantsSaveAsGroup);
    setNewGroupName(groupName);
    setShowSetup(false);
    setCameraActive(true);
  };

  const handleScan = async ({ data }: { data: string }) => {
    // Ref check first — this is the actual reentrancy guard. The
    // scanState/cameraActive checks remain as a secondary sanity check,
    // but the ref is what actually prevents the double-submission race.
    if (isScanningRef.current || scanState !== 'idle' || !cameraActive) return;
    isScanningRef.current = true;

    setScanState('scanning');
    setCameraActive(false);
    Vibration.vibrate(60);

    const qrData = parseQrData(data);
    if (!qrData) {
      setScanState('error');
      setMessage('This QR code is not a valid Opol tourist spot.');
      showResult();
      isScanningRef.current = false;
      return;
    }

    // Manual ad-hoc companions + saved-person selections, all as explicit
    // individual entries — no group_ids sent at all, so any per-visit
    // exclusions made in the setup modal are always honored correctly.
    const companionsPayload = [
      ...companions.map(c => ({ name: c.name, sex: c.sex, origin: c.origin, country: c.country })),
      ...selectedPersonIds.map(id => ({ companion_id: id })),
    ];

    try {
      const res = await spotsApi.checkIn(qrData, {
        method:      'qr_scan',
        visit_type:  visitType,
        companions:  companionsPayload.length > 0 ? companionsPayload : undefined,
      });

      setScanState('success');
      setSpotName(res.data.spot?.name ?? '');
      setSpotId(res.data.spot_id ?? res.data.spot?.id ?? '');
      setVisitId(res.data.visit_id ?? '');
      setMessage(res.data.message ?? 'Check-in processed!');
      setTotalPeople(res.data.total_people ?? 0);
      setReceipt(res.data.receipt ?? []);

      // ── Save as group (if requested) ───────────────────────
      // Uses the ids the backend resolved for every companion actually
      // checked in — covers both saved companions reused and brand-new
      // ones just created — so the group reflects exactly who was in this
      // visit (post per-visit exclusions). Non-fatal if it fails: the
      // check-in itself already succeeded.
      if (saveAsGroup && newGroupName.trim()) {
        const ids: string[] = res.data.companion_ids ?? [];
        if (ids.length > 0) {
          try {
            await companionsApi.create({ type: 'group', name: newGroupName.trim(), member_ids: ids });
          } catch {
            console.warn('Failed to save group after check-in');
          }
        }
      }

      // Success buzz only when someone was actually checked in. A repeat
      // (everyone already visited) gets its own warning buzz instead.
      if ((res.data.receipt ?? []).some((r: any) => r.status === 'checked_in')) {
        Vibration.vibrate([0, 80, 60, 80]);
      }
      showResult();
    } catch (err: any) {
      setScanState('error');
      setMessage(err.response?.data?.message ?? 'Check-in failed. Please try again.');
      showResult();
    }
    // isScanningRef intentionally stays `true` after this point — the
    // camera is stopped once a scan resolves (success or error), and a
    // brand-new scan session only begins via resetAllState(), which
    // explicitly resets the lock back to false.
  };

  const newCount = receipt.filter(r => r.status === 'checked_in').length;
  const dupCount = receipt.filter(r => r.status === 'already_visited').length;

  // For the "you + N companion(s)" badge shown over the camera
  const companionCountForBadge = companions.length + selectedPersonIds.length;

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
      {focused ? (
        <CameraView
          style={StyleSheet.absoluteFillObject}
          barcodeScannerSettings={{ barcodeTypes: ['qr'] }}
          onBarcodeScanned={cameraActive && scanState === 'idle' ? handleScan : undefined}
        />
      ) : null}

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
        <Text style={s.hint}>
          {!cameraActive ? 'Set up check-in type first' : 'Point camera at the QR code'}
        </Text>
        <Animated.View style={[s.frame, { transform: [{ scale: pulseAnim }] }]}>
          <View style={[s.corner, s.tl]} />
          <View style={[s.corner, s.tr]} />
          <View style={[s.corner, s.bl]} />
          <View style={[s.corner, s.br]} />
          {!cameraActive && scanState === 'idle' && (
            <View style={s.frameCenter}>
              <Ionicons name="people-outline" size={36} color="rgba(255,255,255,0.5)" />
              <Text style={s.frameHint}>Waiting for setup</Text>
            </View>
          )}
          {scanState === 'scanning' && (
            <View style={s.frameCenter}>
              <ActivityIndicator size="large" color={T.white} />
              <Text style={s.frameHint}>Checking in…</Text>
            </View>
          )}
        </Animated.View>

        {cameraActive && scanState === 'idle' && (
          <View style={s.visitTypeBadge}>
            <Ionicons name="people" size={14} color={T.white} />
            <Text style={s.visitTypeTxt}>
              {visitType === 'solo'
                ? 'Solo visit'
                : visitType === 'me_and_companions'
                ? `You + ${companionCountForBadge} companion(s)`
                : `${companionCountForBadge} other(s)`}
            </Text>
          </View>
        )}

        <Text style={s.subHint}>QR codes are displayed at each tourist spot entrance</Text>
      </View>

      {/* ── Result card ── */}
      {scanState !== 'idle' && scanState !== 'scanning' && (
        <Animated.View
          style={[
            s.resultCard,
            {
              paddingBottom: insets.bottom + 20,
              transform: [{ translateY: resultAnim.interpolate({ inputRange: [0, 1], outputRange: [300, 0] }) }],
              opacity: resultAnim,
            },
          ]}
        >
          <TouchableOpacity style={s.closeBtn} onPress={reset} activeOpacity={0.8}>
            <Ionicons name="close" size={18} color={T.muted} />
          </TouchableOpacity>

          <ScrollView
            showsVerticalScrollIndicator={false}
            contentContainerStyle={{ alignItems: 'center', paddingTop: 4, paddingBottom: 8, width: '100%' }}
            style={{ width: '100%' }}
          >
            <View style={[s.resultIcon, {
              backgroundColor: scanState === 'success'
                ? (dupCount > 0 && newCount === 0 ? T.warning + '20' : T.success + '20')
                : T.danger + '20',
            }]}>
              <Ionicons
                name={
                  scanState === 'success'
                    ? (dupCount > 0 && newCount === 0 ? 'time-outline' : 'checkmark-circle')
                    : 'close-circle'
                }
                size={48}
                color={
                  scanState === 'success'
                    ? (dupCount > 0 && newCount === 0 ? T.warning : T.success)
                    : T.danger
                }
              />
            </View>

            <Text style={s.resultTitle}>
              {scanState === 'success'
                ? (dupCount > 0 && newCount === 0 ? 'Already Visited' : 'Check-in Done!')
                : 'Check-in Failed'}
            </Text>

            {spotName ? <Text style={s.resultSpot}>{spotName}</Text> : null}
            <Text style={s.resultMsg}>{message}</Text>

            {scanState === 'success' && receipt.length > 0 && (
              <View style={s.namesBox}>
                <View style={s.namesHeader}>
                  <Ionicons name="receipt-outline" size={14} color={T.ink} />
                  <Text style={s.namesHeaderTxt}>
                    {newCount > 0 && `${newCount} checked in`}
                    {newCount > 0 && dupCount > 0 && ' · '}
                    {dupCount > 0 && `${dupCount} already visited`}
                  </Text>
                </View>
                {receipt.map((entry, i) => {
                  const isNew = entry.status === 'checked_in';
                  return (
                    <View key={i} style={s.nameRow}>
                      <View style={[s.nameAvatar, { backgroundColor: isNew ? T.success + '20' : T.warning + '20' }]}>
                        <Text style={[s.nameAvatarTxt, { color: isNew ? T.success : T.warning }]}>
                          {entry.name.charAt(0).toUpperCase()}
                        </Text>
                      </View>
                      <Text style={s.nameTxt}>{entry.name}</Text>
                      <View style={[s.statusBadge, { backgroundColor: isNew ? T.success + '15' : T.warning + '15' }]}>
                        <Ionicons
                          name={isNew ? 'checkmark-circle' : 'time-outline'}
                          size={14}
                          color={isNew ? T.success : T.warning}
                        />
                        <Text style={[s.statusBadgeTxt, { color: isNew ? T.success : T.warning }]}>
                          {isNew ? 'Checked in' : 'Already visited'}
                        </Text>
                      </View>
                    </View>
                  );
                })}
              </View>
            )}

            {scanState === 'success' && !reviewDone && newCount > 0 && visitType !== 'others_only' && (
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

            <View style={s.resultBtns}>
              {scanState === 'success' && !reviewDone && newCount > 0 && visitType !== 'others_only' && (
                <>
                  <TouchableOpacity style={s.reviewBtn} onPress={() => setShowReview(true)} activeOpacity={0.88}>
                    <LinearGradient colors={[T.coral, T.coralDk]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={s.reviewBtnGrad}>
                      <Ionicons name="star-outline" size={16} color={T.white} />
                      <Text style={s.reviewBtnTxt}>Write a Review</Text>
                    </LinearGradient>
                  </TouchableOpacity>
                  <TouchableOpacity style={s.doneBtn} onPress={handleDone} activeOpacity={0.85}>
                    <Text style={s.doneBtnTxt}>Done</Text>
                  </TouchableOpacity>
                </>
              )}
              {scanState === 'success' && (reviewDone || visitType === 'others_only' || newCount === 0) && (
                <>
                  <TouchableOpacity style={s.scanAgainBtn} onPress={reset} activeOpacity={0.85}>
                    <Ionicons name="qr-code-outline" size={16} color={T.coral} />
                    <Text style={s.scanAgainTxt}>Scan Again</Text>
                  </TouchableOpacity>
                  <TouchableOpacity
                    style={[s.doneBtn, { borderColor: newCount > 0 ? T.success : '#e0e0e0' }]}
                    onPress={handleDone}
                    activeOpacity={0.85}
                  >
                    <Ionicons name="checkmark-outline" size={16} color={newCount > 0 ? T.success : T.muted} />
                    <Text style={[s.doneBtnTxt, { color: newCount > 0 ? T.success : T.muted }]}>Done</Text>
                  </TouchableOpacity>
                </>
              )}
              {scanState === 'error' && (
                <TouchableOpacity style={[s.scanAgainBtn, { flex: 1 }]} onPress={reset} activeOpacity={0.85}>
                  <Ionicons name="qr-code-outline" size={16} color={T.coral} />
                  <Text style={s.scanAgainTxt}>Scan Again</Text>
                </TouchableOpacity>
              )}
            </View>
          </ScrollView>
        </Animated.View>
      )}

      {(scanState === 'idle' || scanState === 'scanning') && (
        <LinearGradient
          colors={['transparent', 'rgba(0,0,0,0.7)']}
          style={[s.bottomBar, { paddingBottom: insets.bottom + 16 }]}
        >
          {cameraActive && scanState === 'idle' && (
            <TouchableOpacity
              style={s.setupBtn}
              onPress={() => { setCameraActive(false); setShowSetup(true); }}
              activeOpacity={0.88}
            >
              <LinearGradient colors={[T.coral, T.coralDk]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={s.setupBtnGrad}>
                <Ionicons name="people-outline" size={18} color={T.white} />
                <Text style={s.setupBtnTxt}>Change Check-in Type</Text>
              </LinearGradient>
            </TouchableOpacity>
          )}
          <View style={s.bottomInfo}>
            <Ionicons name="information-circle-outline" size={16} color="rgba(255,255,255,0.7)" />
            <Text style={s.bottomTxt}>Check in once per spot per day · Max {MAX_COMPANIONS} companions</Text>
          </View>
        </LinearGradient>
      )}

      <CheckInSetupModal
        visible={showSetup}
        onStart={handleSetupDone}
        onClose={() => router.back()}
      />

      {/* New check-in: short ding only (the scan already vibrates above, so no second haptic). */}
      {scanState === 'success' && newCount > 0 && <PaymentCelebration variant="scan" haptic={false} />}
      {/* Repeat scan: nobody new was checked in, so a low "bloop" and a warning buzz. */}
      {scanState === 'success' && newCount === 0 && dupCount > 0 && <PaymentCelebration variant="repeat" />}
      {reviewCelebrate && <PaymentCelebration variant="review" onDone={() => setReviewCelebrate(false)} />}

      {showReview && (
        <ReviewModal
          visible={showReview}
          spotId={spotId}
          spotName={spotName}
          visitId={visitId}
          onClose={() => setShowReview(false)}
          onSubmit={() => { setShowReview(false); setReviewDone(true); setReviewCelebrate(true); }}
        />
      )}
    </View>
  );
}

const FRAME_SIZE  = 250;
const CORNER_SIZE = 28;
const OVERLAY_C   = 'rgba(0,0,0,0.55)';

const s = StyleSheet.create({
  root:            { flex: 1, backgroundColor: '#000' },
  overlayTop:      { position: 'absolute', top: 0, left: 0, right: 0, height: '30%', backgroundColor: OVERLAY_C },
  overlayBottom:   { position: 'absolute', bottom: 0, left: 0, right: 0, height: '30%', backgroundColor: OVERLAY_C },
  overlayLeft:     { position: 'absolute', top: '30%', left: 0, width: '10%', height: '40%', backgroundColor: OVERLAY_C },
  overlayRight:    { position: 'absolute', top: '30%', right: 0, width: '10%', height: '40%', backgroundColor: OVERLAY_C },
  topBar:          { position: 'absolute', top: 0, left: 0, right: 0, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingBottom: 24 },
  backBtn:         { width: 42, height: 42, justifyContent: 'center', alignItems: 'center' },
  topTitle:        { color: T.white, fontWeight: '700', fontSize: 17 },
  frameWrap:       { flex: 1, justifyContent: 'center', alignItems: 'center' },
  hint:            { color: T.white, fontWeight: '700', fontSize: 15, marginBottom: 24, textShadowColor: 'rgba(0,0,0,0.8)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 4 },
  frame:           { width: FRAME_SIZE, height: FRAME_SIZE, justifyContent: 'center', alignItems: 'center' },
  corner:          { position: 'absolute', width: CORNER_SIZE, height: CORNER_SIZE, borderColor: T.white, borderWidth: 3 },
  tl:              { top: 0, left: 0, borderRightWidth: 0, borderBottomWidth: 0, borderTopLeftRadius: 4 },
  tr:              { top: 0, right: 0, borderLeftWidth: 0, borderBottomWidth: 0, borderTopRightRadius: 4 },
  bl:              { bottom: 0, left: 0, borderRightWidth: 0, borderTopWidth: 0, borderBottomLeftRadius: 4 },
  br:              { bottom: 0, right: 0, borderLeftWidth: 0, borderTopWidth: 0, borderBottomRightRadius: 4 },
  frameCenter:     { alignItems: 'center', gap: 8 },
  frameHint:       { color: 'rgba(255,255,255,0.6)', fontWeight: '600', fontSize: 13, marginTop: 8 },
  subHint:         { color: 'rgba(255,255,255,0.55)', fontSize: 11, textAlign: 'center', paddingHorizontal: 32, marginTop: 24 },
  visitTypeBadge:  { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: 'rgba(232,93,79,0.85)', borderRadius: 999, paddingHorizontal: 12, paddingVertical: 6, marginTop: 16 },
  visitTypeTxt:    { color: T.white, fontSize: 12, fontWeight: '700' },
  resultCard:      { position: 'absolute', bottom: 0, left: 0, right: 0, backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, padding: 24, maxHeight: '85%' },
  closeBtn:        { position: 'absolute', top: 14, right: 14, width: 32, height: 32, borderRadius: 16, backgroundColor: '#f0f0f0', justifyContent: 'center', alignItems: 'center', zIndex: 10 },
  resultIcon:      { width: 80, height: 80, borderRadius: 40, justifyContent: 'center', alignItems: 'center', marginBottom: 12, marginTop: 4 },
  resultTitle:     { fontSize: 20, fontWeight: '800', color: T.ink, marginBottom: 4 },
  resultSpot:      { fontSize: 15, fontWeight: '700', color: T.coral, marginBottom: 4 },
  resultMsg:       { fontSize: 13, color: T.muted, textAlign: 'center', marginBottom: 12 },
  namesBox:        { width: '100%', backgroundColor: '#fafafa', borderRadius: 12, padding: 12, marginBottom: 12, borderWidth: 1, borderColor: T.border },
  namesHeader:     { flexDirection: 'row', alignItems: 'center', gap: 6, marginBottom: 10 },
  namesHeaderTxt:  { fontSize: 13, fontWeight: '700', color: T.ink },
  nameRow:         { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 8, borderTopWidth: 1, borderTopColor: T.border },
  nameAvatar:      { width: 32, height: 32, borderRadius: 16, justifyContent: 'center', alignItems: 'center' },
  nameAvatarTxt:   { fontSize: 13, fontWeight: '800' },
  nameTxt:         { flex: 1, fontSize: 13, fontWeight: '600', color: T.ink },
  statusBadge:     { flexDirection: 'row', alignItems: 'center', gap: 4, borderRadius: 999, paddingHorizontal: 8, paddingVertical: 3 },
  statusBadgeTxt:  { fontSize: 10, fontWeight: '700' },
  reviewPrompt:    { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: T.coral + '12', borderRadius: 10, paddingHorizontal: 12, paddingVertical: 8, marginBottom: 16, width: '100%' },
  reviewPromptTxt: { flex: 1, fontSize: 12, color: T.coral, fontWeight: '600' },
  resultBtns:      { flexDirection: 'row', gap: 10, width: '100%' },
  reviewBtn:       { flex: 1, borderRadius: 12, overflow: 'hidden' },
  reviewBtnGrad:   { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 13 },
  reviewBtnTxt:    { color: T.white, fontWeight: '700', fontSize: 14 },
  doneBtn:         { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, borderWidth: 1.5, borderColor: '#e0e0e0', borderRadius: 12, paddingVertical: 13, paddingHorizontal: 20 },
  doneBtnTxt:      { color: T.muted, fontWeight: '700', fontSize: 14 },
  scanAgainBtn:    { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, borderWidth: 1.5, borderColor: T.coral, borderRadius: 12, paddingVertical: 13 },
  scanAgainTxt:    { color: T.coral, fontWeight: '700', fontSize: 14 },
  bottomBar:       { position: 'absolute', bottom: 0, left: 0, right: 0, paddingTop: 32, paddingHorizontal: 20 },
  setupBtn:        { borderRadius: 12, overflow: 'hidden', marginBottom: 12 },
  setupBtnGrad:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 14 },
  setupBtnTxt:     { color: T.white, fontWeight: '700', fontSize: 15 },
  bottomInfo:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6 },
  bottomTxt:       { color: 'rgba(255,255,255,0.7)', fontSize: 11 },
  permWrap:        { flex: 1, justifyContent: 'center', alignItems: 'center', padding: 32, backgroundColor: '#fefcf8' },
  permIcon:        { width: 90, height: 90, borderRadius: 45, justifyContent: 'center', alignItems: 'center', marginBottom: 24 },
  permTitle:       { fontSize: 20, fontWeight: '800', color: T.ink, marginBottom: 8 },
  permSub:         { color: T.muted, textAlign: 'center', marginBottom: 32, lineHeight: 22 },
  permBtn:         { borderRadius: 12, overflow: 'hidden', width: '100%' },
  permBtnGrad:     { paddingVertical: 14, alignItems: 'center' },
  permBtnTxt:      { color: T.white, fontWeight: '800', fontSize: 15 },
});