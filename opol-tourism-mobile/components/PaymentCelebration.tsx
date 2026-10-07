import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Animated, Easing, AccessibilityInfo, StyleSheet, View, useWindowDimensions } from 'react-native';
import * as Haptics from 'expo-haptics';
import { createAudioPlayer, setAudioModeAsync } from 'expo-audio';

/**
 * Drop-in "payment went through" moment: a confetti burst, a short rising
 * chime and a success haptic — all fired ONCE when the component mounts.
 *
 *   <PaymentCelebration />                      // payment (default)
 *   <PaymentCelebration variant="scan" />        // check-in
 *   <PaymentCelebration variant="review" />      // review submitted
 *
 * - Confetti is pure React Native Animated (native driver) — no extra library.
 * - Sounds sit next to this file: payment-success.wav, scan-success.wav, review-thanks.wav
 *   (needs `npx expo install expo-audio`).
 * - Respects the phone's silent switch (no forced audio), and skips the confetti
 *   when the user has "Reduce Motion" turned on.
 * - Never blocks or crashes the screen: every step is wrapped in try/catch.
 */

// What kind of moment this is. Each has its own sound and amount of confetti:
//   payment : long chime, full confetti, strong haptic      (a booking was paid)
//   scan    : short ding, no confetti, light haptic          (spot / event check-in)
//   review  : soft two-note chime, gentle confetti           (a review was submitted)
//   repeat  : low two-note "bloop" + warning buzz, no confetti (already checked in)
export type Variant = 'payment' | 'scan' | 'review' | 'repeat';

type Props = {
  variant?: Variant;
  /** Leave undefined to use the variant's default. */
  confetti?: boolean;
  sound?: boolean;
  haptic?: boolean;
  onDone?: () => void;
};

const VARIANTS: Record<Variant, { confetti: boolean; cannon: number; rain: number; haptic: 'success' | 'light' | 'warning' }> = {
  payment: { confetti: true,  cannon: 56, rain: 36, haptic: 'success' },
  scan:    { confetti: false, cannon: 0,  rain: 0,  haptic: 'light'   },
  review:  { confetti: true,  cannon: 22, rain: 16, haptic: 'success' },
  repeat:  { confetti: false, cannon: 0,  rain: 0,  haptic: 'warning' },
};

// ── Confetti geometry (pure functions: exported so they can be tested) ──────
export type Piece = {
  color: string; w: number; h: number; round: boolean;
  delay: number; duration: number;
  xs: number[]; ys: number[]; rot: number[]; flip: number[];
};

const PALETTE = ['#e85d4f', '#0d9488', '#f5b942', '#5aa9e6', '#f28fad', '#7bd389', '#9b8cf0'];
export const SAMPLES = 16;                       // keyframes per piece
const rand = (a: number, b: number) => a + Math.random() * (b - a);
const pick = <T,>(arr: T[]) => arr[Math.floor(Math.random() * arr.length)];

export function buildPieces(width: number, height: number, cannon = 56, rain = 36): Piece[] {
  const pieces: Piece[] = [];
  const steps = Array.from({ length: SAMPLES }, (_, i) => i / (SAMPLES - 1));

  const base = (): Pick<Piece, 'color' | 'w' | 'h' | 'round'> => {
    const round = Math.random() < 0.28;
    const w = rand(6, 11);
    return { color: pick(PALETTE), w, h: round ? w : rand(9, 16), round };
  };

  // Two cannons in the bottom corners, shooting up and inward.
  for (let i = 0; i < cannon; i++) {
    const dir = i % 2 === 0 ? 1 : -1;                         // +1 = left cannon (shoots right)
    const ox = dir === 1 ? -6 : width + 6;
    const oy = height + 12;
    const apex = rand(0.38, 0.85) * height;                   // how high it climbs
    const tApex = rand(0.28, 0.4);                            // fraction of the flight spent rising
    const g = (2 * apex) / (tApex * tApex);
    const vx = dir * rand(0.4, 1.0) * width;
    const sway = rand(6, 18), phase = rand(0, Math.PI * 2), swayFreq = rand(1.5, 3);
    const spin = rand(360, 900) * (Math.random() < 0.5 ? 1 : -1), flipFreq = rand(3, 7);
    pieces.push({
      ...base(),
      delay: rand(0, 160),
      duration: rand(2600, 3500),
      xs: steps.map(t => ox + vx * t * (1 - 0.4 * t) + Math.sin(phase + t * Math.PI * 2 * swayFreq) * sway * t),
      ys: steps.map(t => oy - g * tApex * t + 0.5 * g * t * t),
      rot: steps.map(t => t * spin),
      flip: steps.map(t => Math.abs(Math.cos(t * Math.PI * flipFreq))),
    });
  }

  // A gentle rain from the top so the screen keeps sparkling after the burst.
  for (let i = 0; i < rain; i++) {
    const x0 = rand(0, width);
    const sway = rand(14, 34), phase = rand(0, Math.PI * 2), swayFreq = rand(1.2, 2.4);
    const spin = rand(300, 800) * (Math.random() < 0.5 ? 1 : -1), flipFreq = rand(3, 6);
    pieces.push({
      ...base(),
      delay: rand(150, 900),
      duration: rand(3200, 4600),
      xs: steps.map(t => x0 + Math.sin(phase + t * Math.PI * 2 * swayFreq) * sway),
      ys: steps.map(t => -24 + t * (height + 60)),
      rot: steps.map(t => t * spin),
      flip: steps.map(t => Math.abs(Math.cos(t * Math.PI * flipFreq))),
    });
  }
  return pieces;
}

// ── Sound ───────────────────────────────────────────────────────────────────
// Loaded at the top level (not inside try/catch) so a missing file is a clear
// bundler error instead of a silent runtime failure.
const TONES: Partial<Record<Variant, any>> = {
  payment: require('./payment-success.wav'),
  scan:    require('./scan-success.wav'),
  review:  require('./review-thanks.wav'),
  repeat:  require('./already-visited.wav'),
};

function playTone(variant: Variant) {
  if (!TONES[variant]) return;
  try {
    // Make sure nothing in the app's audio setup mutes this, then load the
    // file and play it only once it is actually loaded. Calling play() on a
    // player that has not finished loading is silent on some devices.
    setAudioModeAsync({ playsInSilentMode: true, interruptionMode: 'mixWithOthers' }).catch(() => {});

    const player = createAudioPlayer(TONES[variant]);
    player.volume = 1;

    let started = false;
    let released = false;
    const release = () => { if (released) return; released = true; try { player.release(); } catch {} };
    const start = () => {
      if (started || released) return;
      started = true;
      try { player.play(); } catch (e) { console.warn('Payment tone play failed', e); }
    };

    try {
      player.addListener('playbackStatusUpdate', (st: any) => {
        if (st?.isLoaded) start();
        if (st?.didJustFinish) release();
      });
    } catch {}

    if ((player as any).isLoaded) start();
    setTimeout(start, 700);                        // fallback if the loaded event never arrives
    setTimeout(release, 5000);                     // safety net
  } catch (e) {
    console.warn('Payment tone failed', e);
  }
}

// ── Component ───────────────────────────────────────────────────────────────
export default function PaymentCelebration({ variant = 'payment', confetti, sound = true, haptic, onDone }: Props) {
  const { width, height } = useWindowDimensions();
  const cfg = VARIANTS[variant];
  const wantConfetti = confetti ?? cfg.confetti;
  const wantHaptic   = haptic ?? true;
  const fired = useRef(false);
  const [reduceMotion, setReduceMotion] = useState<boolean | null>(null);
  const [finished, setFinished] = useState(false);

  useEffect(() => {
    let alive = true;
    AccessibilityInfo.isReduceMotionEnabled().then(v => alive && setReduceMotion(!!v)).catch(() => alive && setReduceMotion(false));
    return () => { alive = false; };
  }, []);

  // Sound + haptic: once, immediately (don't wait on the motion check).
  useEffect(() => {
    if (fired.current) return;
    fired.current = true;
    if (wantHaptic) {
      (cfg.haptic === 'light'
        ? Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Light)
        : cfg.haptic === 'warning'
          ? Haptics.notificationAsync(Haptics.NotificationFeedbackType.Warning)
          : Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success)
      ).catch(() => {});
    }
    if (sound) playTone(variant);
  }, []);

  const pieces = useMemo(() => (wantConfetti ? buildPieces(width, height, cfg.cannon || 28, cfg.rain) : []), []);          // eslint-disable-line react-hooks/exhaustive-deps
  const values = useMemo(() => pieces.map(() => new Animated.Value(0)), [pieces]);

  const showConfetti = wantConfetti && reduceMotion === false && !finished;

  useEffect(() => {
    if (!wantConfetti) {                       // sound/haptic only: report done after the sound
      const t = setTimeout(() => onDone?.(), 1200);
      return () => clearTimeout(t);
    }
    if (!showConfetti) { if (reduceMotion === true) onDone?.(); return; }
    const anim = Animated.parallel(values.map((v, i) =>
      Animated.timing(v, { toValue: 1, duration: pieces[i].duration, delay: pieces[i].delay, easing: Easing.linear, useNativeDriver: true })
    ));
    anim.start(({ finished: ok }) => { if (ok) { setFinished(true); onDone?.(); } });
    return () => anim.stop();
  }, [showConfetti]);                                                    // eslint-disable-line react-hooks/exhaustive-deps

  if (!showConfetti) return null;

  const input = Array.from({ length: SAMPLES }, (_, i) => i / (SAMPLES - 1));
  return (
    <View pointerEvents="none" style={[StyleSheet.absoluteFill, { zIndex: 999, elevation: 999 }]}>
      {pieces.map((p, i) => {
        const v = values[i];
        return (
          <Animated.View
            key={i}
            style={{
              position: 'absolute', left: 0, top: 0, width: p.w, height: p.h,
              backgroundColor: p.color, borderRadius: p.round ? p.w / 2 : 2,
              opacity: v.interpolate({ inputRange: [0, 0.001, 0.8, 1], outputRange: [0, 1, 1, 0] }),
              transform: [
                { translateX: v.interpolate({ inputRange: input, outputRange: p.xs }) },
                { translateY: v.interpolate({ inputRange: input, outputRange: p.ys }) },
                { rotate: v.interpolate({ inputRange: input, outputRange: p.rot.map(d => `${d}deg`) }) },
                { scaleY: v.interpolate({ inputRange: input, outputRange: p.flip.map(f => Math.max(0.15, f)) }) },
              ],
            }}
          />
        );
      })}
    </View>
  );
}