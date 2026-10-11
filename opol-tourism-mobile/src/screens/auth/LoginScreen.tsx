import React, { useState, useEffect, useRef, memo } from 'react';
import {
  View, Text, TextInput, TouchableOpacity, StyleSheet,
  KeyboardAvoidingView, Platform, ScrollView, Alert, Keyboard,
  ActivityIndicator, Dimensions, FlatList, StatusBar, Animated,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import { useAuthStore } from '../../stores/authStore';
import { BASE_URL } from '../../services/api';

const T = {
  coral:     '#e85d4f',
  coralDark: '#c73e2f',
  teal:      '#2d6a4f',
  ink:       '#2d1f1c',
  ink2:      '#5c4038',
  ink3:      '#9b7b6e',
  warmWhite: '#fefcf8',
  sand:      '#f0ebe0',
  border:    '#f0e4dc',
};

interface Slide {
  id: string; title: string; subtitle?: string; tag?: string; image_url: string;
}

const { width: W, height: H } = Dimensions.get('window');
const HERO_H  = H * 0.42;
const OVERLAP = 32;

// ── Wrapped in memo so it NEVER re-renders when login form state changes ──
const SlideHero = memo(function SlideHero({ slides, loading }: { slides: Slide[]; loading: boolean }) {
  const flatRef  = useRef<FlatList>(null);
  const timer    = useRef<ReturnType<typeof setInterval> | null>(null);
  const curr     = useRef(0);
  const [dot, setDot] = useState(0);
  const progress = useRef(new Animated.Value(0)).current;
  const animRef  = useRef<Animated.CompositeAnimation | null>(null);

  const startProgress = () => {
    progress.setValue(0);
    animRef.current = Animated.timing(progress, { toValue: 1, duration: 4000, useNativeDriver: false });
    animRef.current.start();
  };

  useEffect(() => {
    if (!slides.length) return;
    startProgress();
    if (slides.length <= 1) return;
    timer.current = setInterval(() => {
      curr.current = (curr.current + 1) % slides.length;
      flatRef.current?.scrollToIndex({ index: curr.current, animated: true });
      setDot(curr.current);
      startProgress();
    }, 4000);
    return () => {
      if (timer.current) clearInterval(timer.current);
      if (animRef.current) animRef.current.stop();
    };
  }, [slides]);

  const onScroll = (e: any) => {
    const idx = Math.round(e.nativeEvent.contentOffset.x / W);
    if (idx !== curr.current) { curr.current = idx; setDot(idx); startProgress(); }
  };

  if (loading) {
    return (
      <View style={[hero.wrap, { justifyContent: 'center', alignItems: 'center' }]}>
        <ActivityIndicator color={T.coral} size="large" />
      </View>
    );
  }

  if (!slides.length) {
    return (
      <LinearGradient colors={['#c73e2f', '#e85d4f']} style={hero.wrap}>
        <View style={hero.caption}>
          <Text style={[hero.kicker, { color: '#ffd9d3' }]}>WONDERFUL OPOL</Text>
          <Text style={hero.title}>Explore{'\n'}Opol.</Text>
          <Text style={hero.sub}>A coastal gem in Mindanao</Text>
        </View>
      </LinearGradient>
    );
  }

  return (
    <View style={hero.wrap}>
      <FlatList
        ref={flatRef}
        data={slides}
        horizontal pagingEnabled
        showsHorizontalScrollIndicator={false}
        onMomentumScrollEnd={onScroll}
        keyExtractor={i => i.id}
        renderItem={({ item }) => (
          <View style={{ width: W, height: HERO_H }}>
            <Image source={{ uri: item.image_url }} style={StyleSheet.absoluteFill} contentFit="cover" transition={900} />
            <LinearGradient colors={['transparent', 'rgba(0,0,0,0.2)', 'rgba(0,0,0,0.85)']} locations={[0.3, 0.6, 1]} style={StyleSheet.absoluteFill} />
            <View style={hero.caption}>
              {item.tag ? <Text style={hero.kicker}>{item.tag.toUpperCase()}</Text> : null}
              <Text style={hero.title}>{item.title}</Text>
              {item.subtitle ? <Text style={hero.sub}>{item.subtitle}</Text> : null}
            </View>
          </View>
        )}
      />
      <View style={hero.brand}>
        <View style={hero.brandMark}>
          <Image source={require('../../../assets/images/logo_opol.png')} style={{ width: 26, height: 26 }} contentFit="contain" />
        </View>
        <View>
          <Text style={hero.brandName}>Opol Tourism</Text>
          <Text style={hero.brandSub}>MONITORING SYSTEM</Text>
        </View>
      </View>
      {slides.length > 1 && (
        <View style={hero.dots}>
          {slides.map((_, i) => (
            <View key={i} style={[hero.dot, i === dot && hero.dotActive]} />
          ))}
        </View>
      )}
      <View style={hero.progressTrack}>
        <Animated.View style={[hero.progressBar, {
          width: progress.interpolate({ inputRange: [0, 1], outputRange: ['0%', '100%'] }),
        }]} />
      </View>
    </View>
  );
});

export default function LoginScreen() {
  const emailRef    = useRef<TextInput>(null);
  const passwordRef = useRef<TextInput>(null);

  // Use refs for values to avoid re-render on every keystroke
  const emailVal    = useRef('');
  const passwordVal = useRef('');

  // Only used for controlled display — updated via ref trick
  const [emailDisplay,    setEmailDisplay]    = useState('');
  const [passwordDisplay, setPasswordDisplay] = useState('');
  const [showPass, setShowP]   = useState(false);
  const [slides, setSlides]    = useState<Slide[]>([]);
  const [loadingSlides, setLS] = useState(true);
  const { login, isLoading }   = useAuthStore();
  const [lockLeft,     setLockLeft]     = useState(0);      // seconds left on the login lock
  const [attemptsLeft, setAttemptsLeft] = useState<number | null>(null);

  // Countdown while locked
  useEffect(() => {
    if (lockLeft <= 0) return;
    const id = setInterval(() => setLockLeft(v => (v <= 1 ? 0 : v - 1)), 1000);
    return () => clearInterval(id);
  }, [lockLeft > 0]);
  const fmtLock = `${Math.floor(lockLeft / 60)}:${String(lockLeft % 60).padStart(2, '0')}`;
  const router                 = useRouter();

  // ── Keyboard: lift the form above the keyboard and scroll the tapped field into view ──
  const scrollRef = useRef<ScrollView>(null);
  const [kb, setKb] = useState(0);
  useEffect(() => {
    const show = Keyboard.addListener('keyboardDidShow', e => setKb(e.endCoordinates?.height ?? 0));
    const hide = Keyboard.addListener('keyboardDidHide', () => setKb(0));
    return () => { show.remove(); hide.remove(); };
  }, []);
  const scrollToInput = (input: React.RefObject<any>) => {
    // run twice: once as the keyboard starts opening, again once it has settled
    [250, 650].forEach(ms => setTimeout(() => {
      const inner = (scrollRef.current as any)?.getInnerViewRef?.();
      if (!input.current || !inner) return;
      input.current.measureLayout(
        inner,
        (_x: number, y: number) => scrollRef.current?.scrollTo({ y: Math.max(0, y - 180), animated: true }),
        () => {},
      );
    }, ms));
  };

  useEffect(() => {
    fetch(`${BASE_URL}/auth/login-slides/mobile`)
      .then(r => r.json())
      .then((data: Slide[]) => setSlides(Array.isArray(data) ? data : []))
      .catch(() => setSlides([]))
      .finally(() => setLS(false));
  }, []);

  const handleLogin = async () => {
    const email    = emailVal.current.trim();
    const password = passwordVal.current;
    if (!email || !password) {
      Alert.alert('Missing Fields', 'Please enter your email and password.');
      return;
    }
    if (lockLeft > 0) return;
    try {
      await login(email.toLowerCase(), password);
      setAttemptsLeft(null);
    } catch (err: any) {
      const data = err.response?.data;
      if (err.response?.status === 429 && data?.locked) {
        setAttemptsLeft(null);
        setLockLeft(Math.max(1, Number(data.retry_after) || 300));
        return;
      }
      if (typeof data?.attempts_left === 'number') setAttemptsLeft(data.attempts_left);
      Alert.alert('Login Failed', data?.message ?? err.message ?? 'Something went wrong.');
    }
  };

  return (
    <View style={{ flex: 1, backgroundColor: '#c73e2f' }}>
      <StatusBar barStyle="light-content" />
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView
          ref={scrollRef}
          contentContainerStyle={{ flexGrow: 1, paddingBottom: kb > 0 ? kb + 80 : 0 }}
          keyboardShouldPersistTaps="handled"
          showsVerticalScrollIndicator={false}
        >
          <SlideHero slides={slides} loading={loadingSlides} />

          <View style={card.wrap}>

            {/* Logo + Wonderful Opol */}
            <View style={card.logoRow}>
              <View style={card.logoMark}>
                <Image
                  source={require('../../../assets/images/logo_opol.png')}
                  style={{ width: 44, height: 44 }}
                  contentFit="contain"
                />
              </View>
              <Text style={card.wonderfulLine}>
                <Text style={card.wonderfulNormal}>Wonderful </Text>
                <Text style={card.wonderfulAccent}>Opol.</Text>
              </Text>
            </View>

            {/* Divider */}
            <View style={card.divider}>
              <View style={card.dividerLine} />
              <Text style={card.dividerText}>Sign in to continue</Text>
              <View style={card.dividerLine} />
            </View>

            {/* Email */}
            <View style={card.fieldWrap}>
              <Text style={card.label}>Email Address</Text>
              <View style={card.inputRow}>
                <Ionicons name="mail-outline" size={16} color={T.ink3} style={{ marginRight: 8 }} />
                <TextInput
                  ref={emailRef}
                  onFocus={() => scrollToInput(emailRef)}
                  style={[card.input, { flex: 1 }]}
                  placeholder="you@example.com"
                  placeholderTextColor={T.ink3}
                  defaultValue=""
                  onChangeText={v => { emailVal.current = v; setEmailDisplay(v); }}
                  autoCapitalize="none"
                  keyboardType="email-address"
                  returnKeyType="next"
                  textContentType="emailAddress"
                  autoCorrect={false}
                  onSubmitEditing={() => passwordRef.current?.focus()}
                />
              </View>
            </View>

            {/* Password */}
            <View style={card.fieldWrap}>
              <Text style={card.label}>Password</Text>
              <View style={card.inputRow}>
                <Ionicons name="lock-closed-outline" size={16} color={T.ink3} style={{ marginRight: 8 }} />
                <TextInput
                  ref={passwordRef}
                  onFocus={() => scrollToInput(passwordRef)}
                  style={[card.input, { flex: 1 }]}
                  placeholder="••••••••"
                  placeholderTextColor={T.ink3}
                  defaultValue=""
                  onChangeText={v => { passwordVal.current = v; setPasswordDisplay(v); }}
                  secureTextEntry={!showPass}
                  returnKeyType="done"
                  textContentType="password"
                  autoCorrect={false}
                  onSubmitEditing={handleLogin}
                />
                <TouchableOpacity onPress={() => setShowP(p => !p)}>
                  <Ionicons name={showPass ? 'eye-off-outline' : 'eye-outline'} size={16} color={T.ink3} />
                </TouchableOpacity>
              </View>
            </View>

            {/* Extras */}
            <View style={card.extras}>
              <Text style={card.rememberText}>Remember me</Text>
              <TouchableOpacity onPress={() => router.push('/(auth)/forgot-password')}>
                <Text style={card.forgotText}>Forgot password?</Text>
              </TouchableOpacity>
            </View>

            {lockLeft > 0 && (
              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: 'rgba(232,93,79,0.10)', borderRadius: 10, padding: 12, marginBottom: 14, borderWidth: 1, borderColor: 'rgba(232,93,79,0.35)' }}>
                <Ionicons name="lock-closed" size={18} color={T.coralDark} />
                <Text style={{ flex: 1, color: T.coralDark, fontSize: 13, fontWeight: '600' }}>
                  Too many failed attempts. Try again in {fmtLock}
                </Text>
              </View>
            )}
            {lockLeft <= 0 && attemptsLeft !== null && attemptsLeft > 0 && (
              <Text style={{ color: T.coralDark, fontSize: 12, fontWeight: '600', marginBottom: 12, textAlign: 'center' }}>
                {attemptsLeft} attempt{attemptsLeft === 1 ? '' : 's'} left before your login is locked
              </Text>
            )}

            {/* Sign In */}
            <TouchableOpacity onPress={handleLogin} disabled={isLoading || lockLeft > 0} activeOpacity={0.88} style={{ borderRadius: 12, overflow: 'hidden', marginBottom: 20, opacity: lockLeft > 0 ? 0.5 : 1 }}>
              <LinearGradient colors={[T.coral, T.coralDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={card.btn}>
                {isLoading
                  ? <ActivityIndicator color="#fff" />
                  : <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                      <Ionicons name="log-in-outline" size={18} color="#fff" />
                      <Text style={card.btnText}>Sign In</Text>
                    </View>
                }
              </LinearGradient>
            </TouchableOpacity>

            {/* <View style={card.divider}>
              <View style={card.dividerLine} />
              <Text style={card.dividerText}>Tourist & Tour Guide Portal</Text>
              <View style={card.dividerLine} />
            </View> */}

            <View style={card.registerRow}>
              <Text style={card.registerLabel}>Don't have an account? </Text>
              <TouchableOpacity onPress={() => router.push('/(auth)/register')}>
                <Text style={card.registerLink}>Register</Text>
              </TouchableOpacity>
            </View>

            <View style={card.footer}>
              <Ionicons name="shield-checkmark-outline" size={12} color={T.coral} />
              <Text style={card.footerText}>{'  '}Tourist, Tour Guide  and Local Provider Portal</Text>
            </View>

          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </View>
  );
}

const hero = StyleSheet.create({
  wrap:          { width: W, height: HERO_H, backgroundColor: '#c73e2f' },
  caption:       { position: 'absolute', bottom: OVERLAP + 14, left: 20, right: 52 },
  kicker:        { fontSize: 9, fontWeight: '700', letterSpacing: 2, color: T.coral, marginBottom: 6 },
  title:         { fontSize: 22, fontWeight: '800', color: '#fff', lineHeight: 28, marginBottom: 4 },
  sub:           { fontSize: 11, color: 'rgba(255,255,255,0.55)', lineHeight: 16 },
  brand:         { position: 'absolute', top: 48, left: 18, flexDirection: 'row', alignItems: 'center', gap: 9 },
  brandMark:     { width: 40, height: 40, borderRadius: 20, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'center', alignItems: 'center' },
  brandName:     { fontSize: 13, fontWeight: '700', color: '#fff', lineHeight: 16 },
  brandSub:      { fontSize: 8, color: 'rgba(255,255,255,0.5)', letterSpacing: 0.8, marginTop: 1 },
  dots:          { position: 'absolute', bottom: OVERLAP + 12, right: 16, flexDirection: 'column', gap: 5 },
  dot:           { width: 3, height: 3, borderRadius: 2, backgroundColor: 'rgba(255,255,255,0.3)' },
  dotActive:     { height: 18, backgroundColor: T.coral },
  progressTrack: { position: 'absolute', bottom: OVERLAP, left: 0, right: 0, height: 2, backgroundColor: 'rgba(255,255,255,0.1)' },
  progressBar:   { height: 2, backgroundColor: T.coral, opacity: 0.8 },
});

const card = StyleSheet.create({
  wrap:            { backgroundColor: T.warmWhite, borderTopLeftRadius: 28, borderTopRightRadius: 28, marginTop: -OVERLAP, flex: 1, paddingHorizontal: 28, paddingTop: 28, paddingBottom: 40 },
  logoRow:         { flexDirection: 'row', alignItems: 'center', gap: 14, marginBottom: 24 },
  logoMark:        { width: 64, height: 64, borderRadius: 32, backgroundColor: '#fff', borderWidth: 1.5, borderColor: T.border, justifyContent: 'center', alignItems: 'center', shadowColor: T.coral, shadowOffset: { width: 0, height: 3 }, shadowOpacity: 0.14, shadowRadius: 8, elevation: 4 },
  wonderfulLine:   { fontSize: 26, lineHeight: 30 },
  wonderfulNormal: { fontWeight: '800', color: T.ink },
  wonderfulAccent: { fontWeight: '700', fontStyle: 'italic', color: T.coral },
  divider:         { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 20 },
  dividerLine:     { flex: 1, height: 1, backgroundColor: T.sand },
  dividerText:     { fontSize: 10, color: T.ink3, letterSpacing: 0.8, textTransform: 'uppercase' },
  fieldWrap:       { marginBottom: 14 },
  label:           { fontSize: 10, fontWeight: '700', letterSpacing: 1, textTransform: 'uppercase', color: T.ink2, marginBottom: 6 },
  inputRow:        { flexDirection: 'row', alignItems: 'center', borderWidth: 1.5, borderColor: T.border, borderRadius: 10, paddingHorizontal: 13, paddingVertical: 12, backgroundColor: '#fff' },
  input:           { fontSize: 14, color: T.ink, paddingVertical: 0 },
  extras:          { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 22, marginTop: 4 },
  rememberText:    { fontSize: 12, color: T.ink3 },
  forgotText:      { fontSize: 12, fontWeight: '700', color: T.coral },
  btn:             { paddingVertical: 15, alignItems: 'center', justifyContent: 'center' },
  btnText:         { color: '#fff', fontWeight: '700', fontSize: 15, letterSpacing: 0.3 },
  registerRow:     { flexDirection: 'row', justifyContent: 'center', marginBottom: 14, marginTop: 8 },
  registerLabel:   { fontSize: 12, color: T.ink3 },
  registerLink:    { fontSize: 12, fontWeight: '700', color: T.coral , marginTop: -2 },
  footer:          { flexDirection: 'row', justifyContent: 'center', alignItems: 'center', marginTop: 4 },
  footerText:      { fontSize: 10, color: T.ink3, textAlign: 'center' },
});