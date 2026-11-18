import { useEffect, useState } from 'react';
import { Slot, useRouter, useSegments } from 'expo-router';
import { GestureHandlerRootView } from 'react-native-gesture-handler';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';
import { View, ActivityIndicator, LogBox } from 'react-native';
import * as SplashScreen from 'expo-splash-screen';
import Toast from 'react-native-toast-message';
import {
  useFonts,
  Quicksand_300Light,
  Quicksand_400Regular,
  Quicksand_500Medium,
  Quicksand_600SemiBold,
  Quicksand_700Bold,
} from '@expo-google-fonts/quicksand';
import { useAuthStore } from '../src/stores/authStore';
import { COLORS } from '../src/constants/theme';
import AnimatedSplash from '../src/components/AnimatedSplash';
import { applyQuicksand } from '../src/utils/applyFont';

// Keep the native (static) splash visible until AnimatedSplash mounts and
// takes over, so there is no blank flash between the two.
SplashScreen.preventAutoHideAsync().catch(() => {});

// Every <Text>/<TextInput> in the app now uses Quicksand (weight-matched).
applyQuicksand();

// Development-only noise: React Native logs this when a finger lifts without a
// matching touch-down it recorded (two fingers at once, a touch that begins in a
// modal or outside the window, a fast swipe over a horizontal tab bar). It is
// harmless, doesn't appear in release builds, and isn't tied to any screen's own
// code. This hides the on-screen banner; Metro may still print it in the terminal.
LogBox.ignoreLogs(['Cannot record touch end without a touch start']);

function AuthGuard() {
  const { isAuthenticated, user, loadStoredAuth } = useAuthStore();
  const [booting, setBooting] = useState(true);
  const router   = useRouter();
  const segments = useSegments();

  useEffect(() => {
    loadStoredAuth().finally(() => setBooting(false));
  }, []);

  useEffect(() => {
    if (booting) return;

    const inAuth = segments[0] === '(auth)';

    if (!isAuthenticated && !inAuth) {
      router.replace('/(auth)/login');
    } else if (isAuthenticated && inAuth) {
      // ── Whitelist these screens — don't redirect away from them ──
      const allowedAuthScreens = ['change-password', 'reset-password', 'verify-otp'];
      if (allowedAuthScreens.includes(segments[1] as string)) return;

      switch (user?.role) {
        case 'tour_guide':
          router.replace('/(guide)/(tabs)');
          break;
        case 'local_provider':
          router.replace('/(provider)');
          break;
        case 'tourist':
        default:
          router.replace('/(tourist)/(tabs)');
          break;
      }
    } else if (isAuthenticated && !inAuth) {
      // ── If must change password, force back to change-password ──
      if (user?.must_change_password) {
        router.replace('/(auth)/change-password');
      }
    }
  }, [booting, isAuthenticated, user, segments]);

  if (booting) {
    return (
      <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: COLORS.background }}>
        <ActivityIndicator size="large" color={COLORS.primary} />
      </View>
    );
  }

  return <Slot />;
}

export default function RootLayout() {
  // Animated splash (swaying palms) shown on top of the app on every launch.
  // AuthGuard keeps booting underneath it, so by the time it fades out the
  // app is usually ready.
  const [showSplash, setShowSplash] = useState(true);

  // Quicksand must be loaded before anything renders; the native splash stays
  // up meanwhile (preventAutoHideAsync above), so there is no unstyled flash.
  const [fontsLoaded, fontError] = useFonts({
    Quicksand_300Light,
    Quicksand_400Regular,
    Quicksand_500Medium,
    Quicksand_600SemiBold,
    Quicksand_700Bold,
  });
  if (!fontsLoaded && !fontError) return null;

  // FIX: previously short-circuited here with `if (Platform.OS ===
  // 'web') return <restriction message>` — deliberately blocking the
  // entire app (AuthGuard, all screens, everything) from ever
  // rendering at all on web, no matter what route was requested.
  // Removed so the app renders normally on every platform again.
  return (
    <GestureHandlerRootView style={{ flex: 1 }}>
      <SafeAreaProvider>
        <StatusBar style="light" />
        <AuthGuard />
        <Toast />
        {showSplash && <AnimatedSplash onFinish={() => setShowSplash(false)} />}
      </SafeAreaProvider>
    </GestureHandlerRootView>
  );
}