import { useEffect, useState } from 'react';
import { Slot, useRouter, useSegments } from 'expo-router';
import { GestureHandlerRootView } from 'react-native-gesture-handler';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';
import { View, ActivityIndicator, Platform, Text } from 'react-native';
import Toast from 'react-native-toast-message';
import { useAuthStore } from '../src/stores/authStore';
import { COLORS } from '../src/constants/theme';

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
          // FIX: '/(tourist)' alone is a bare route GROUP reference, not a
          // concrete leaf screen — Expo Router's typed-routes feature
          // generates its valid-path union type from actual leaf routes,
          // so a bare group path isn't recognized as valid at the type
          // level (hence the red underline), even though it happens to
          // still resolve correctly at runtime. Pointing at the actual
          // leaf screen instead, matching how '/(guide)/(tabs)' is
          // already written just above, resolves the type error.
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
  if (Platform.OS === 'web') {
    return (
      <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: 32 }}>
        <Text style={{ fontSize: 20, fontWeight: '500' }}>
          This experience is restricted on web.
        </Text>
        <Text style={{ color: 'gray', marginTop: 8, textAlign: 'center' }}>
          Please open this app on a mobile device to explore the features of Opol Tourism!
        </Text>
      </View>
    );
  }

  return (
    <GestureHandlerRootView style={{ flex: 1 }}>
      <SafeAreaProvider>
        <StatusBar style="light" />
        <AuthGuard />
        <Toast />
      </SafeAreaProvider>
    </GestureHandlerRootView>
  );
}