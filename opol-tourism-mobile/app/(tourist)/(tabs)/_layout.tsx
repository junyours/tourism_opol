import { Tabs } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { View, StyleSheet } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { COLORS, FONTS } from '../../../src/constants/theme';
import { useRecoverPendingPayments } from '../../../src/hooks/useRecoverPendingPayments';

export default function TouristTabsLayout() {
  const insets = useSafeAreaInsets();
  useRecoverPendingPayments(); // finishes any payment made while the app was closed

  return (
    <Tabs
      backBehavior="history"
      screenOptions={{
        headerShown: false,
        tabBarStyle: {
          backgroundColor: COLORS.white,
          borderTopColor:  COLORS.border,
          paddingBottom:   insets.bottom + 4,
          paddingTop:      4,
          height:          60 + insets.bottom,
        },
        tabBarActiveTintColor:   COLORS.primary,
        tabBarInactiveTintColor: COLORS.textMuted,
        tabBarLabelStyle: { fontSize: FONTS.sizes.xs, fontWeight: '600' },
      }}
    >
      {/* ── Visible tabs ── */}
      <Tabs.Screen
        name="index"
        options={{
          title: 'Home',
          tabBarIcon: ({ focused, color, size }) => (
            <Ionicons name={focused ? 'home' : 'home-outline'} size={size} color={color} />
          ),
        }}
      />
      <Tabs.Screen
        name="map"
        options={{
          title: 'Map',
          tabBarIcon: ({ focused, color, size }) => (
            <Ionicons name={focused ? 'map' : 'map-outline'} size={size} color={color} />
          ),
        }}
      />
      <Tabs.Screen
        name="scanner"
        options={{
          title: '',
          tabBarIcon: () => (
            <View style={styles.scannerBtn}>
              <Ionicons name="qr-code-outline" size={28} color={COLORS.white} />
            </View>
          ),
        }}
      />
      <Tabs.Screen
        name="bookings"
        options={{
          title: 'Bookings',
          tabBarIcon: ({ focused, color, size }) => (
            <Ionicons name={focused ? 'calendar' : 'calendar-outline'} size={size} color={color} />
          ),
        }}
      />
      <Tabs.Screen
        name="profile"
        options={{
          title: 'Profile',
          tabBarIcon: ({ focused, color, size }) => (
            <Ionicons name={focused ? 'person' : 'person-outline'} size={size} color={color} />
          ),
        }}
      />

      {/* ── Hidden screens ──
          NOTE: 'spots', 'products', 'services', and 'packages' were all
          REMOVED from this list — they live as siblings of (tabs) at the
          root app/(tourist)/_layout.tsx level instead (confirmed via a
          folder search: app/(tourist)/packages exists, there is no
          app/(tourist)/(tabs)/packages at all). Declaring 'packages'
          here was pointing at a route that simply doesn't exist inside
          this Tabs navigator — that mismatch is exactly what caused the
          "Too many screens defined... extraneous" warning, regardless of
          how the name was spelled ('packages/[id]' or plain 'packages').

          'events' is a FOLDER (events/index.tsx + events/[id].tsx), not
          a flat file — Expo Router auto-registers folder children as
          their own nested routes named 'events/index' and 'events/[id]',
          neither of which matches the plain name 'events'. A bare
          `name="events"` entry silently hides nothing (it points at a
          route that doesn't exist), which is exactly why both nested
          screens were showing up as two separate duplicate tabs. Each
          actual leaf route has to be referenced by its full nested name
          to be hidden — hence the two entries below instead of one.

          The remaining ones (browse, logs, shop) are left exactly as
          they were — only move one of these out the same way if it
          turns out to have the same "back goes to an old screen"
          symptom. */}
      <Tabs.Screen name="browse" options={{ href: null }} />
      <Tabs.Screen name="logs"   options={{ href: null }} />
      <Tabs.Screen name="shop"   options={{ href: null }} />
      <Tabs.Screen name="events/index" options={{ href: null }} />
      <Tabs.Screen name="events/[id]"  options={{ href: null }} />
    </Tabs>
  );
}

const styles = StyleSheet.create({
  scannerBtn: {
    width:           58,
    height:          58,
    borderRadius:    29,
    backgroundColor: COLORS.primary,
    justifyContent:  'center',
    alignItems:      'center',
    marginBottom:    20,
    shadowColor:     COLORS.primary,
    shadowOffset:    { width: 0, height: 4 },
    shadowOpacity:   0.4,
    shadowRadius:    8,
    elevation:       8,
  },
});