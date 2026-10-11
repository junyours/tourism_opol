import React, { useEffect, useRef } from 'react';
import { Animated, Easing, StyleSheet } from 'react-native';
import { Image } from 'expo-image';
import * as SplashScreen from 'expo-splash-screen';

type Props = {
  onFinish: () => void;
  /** How long the swaying logo stays on screen before fading out (ms). */
  holdMs?: number;
};

/**
 * Animated in-app splash for SuroyOpol.
 * The native splash (static) stays visible until this component mounts,
 * then this one takes over: the logo fades in and the palm trees sway
 * (animated WebP), then the screen fades out and onFinish() is called.
 */
export default function AnimatedSplash({ onFinish, holdMs = 2400 }: Props) {
  const logoOpacity = useRef(new Animated.Value(0)).current;
  const logoScale = useRef(new Animated.Value(0.92)).current;
  const screenOpacity = useRef(new Animated.Value(1)).current;
  const started = useRef(false);

  const start = () => {
    if (started.current) return;
    started.current = true;

    // Hand over from the static native splash to this animated one.
    SplashScreen.hideAsync().catch(() => {});

    Animated.parallel([
      Animated.timing(logoOpacity, {
        toValue: 1,
        duration: 450,
        easing: Easing.out(Easing.cubic),
        useNativeDriver: true,
      }),
      Animated.spring(logoScale, {
        toValue: 1,
        friction: 6,
        tension: 70,
        useNativeDriver: true,
      }),
    ]).start();

    setTimeout(() => {
      Animated.timing(screenOpacity, {
        toValue: 0,
        duration: 400,
        easing: Easing.in(Easing.quad),
        useNativeDriver: true,
      }).start(() => onFinish());
    }, holdMs);
  };

  // Safety net: if the image never reports loaded, still continue.
  useEffect(() => {
    const t = setTimeout(start, 1200);
    return () => clearTimeout(t);
  }, []);

  return (
    <Animated.View style={[styles.container, { opacity: screenOpacity }]}>
      <Animated.View
        style={{ opacity: logoOpacity, transform: [{ scale: logoScale }] }}
      >
        <Image
          source={require('../../assets/images/logo-sway.webp')}
          style={styles.logo}
          contentFit="contain"
          autoplay
          onLoad={start}
        />
      </Animated.View>
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  container: {
    ...StyleSheet.absoluteFillObject,
    backgroundColor: '#ffffff',
    alignItems: 'center',
    justifyContent: 'center',
    zIndex: 999,
  },
  // matches the 520x446 animation
  logo: {
    width: 300,
    height: 257,
  },
});