import { Tabs } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { View, StyleSheet } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { COLORS, FONTS } from '../../../src/constants/theme';

export default function TouristTabsLayout() {
  const insets = useSafeAreaInsets();

  return (
    <Tabs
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
          The remaining ones below (browse, logs, shop, events) are left
          exactly as they were — only move one of these out the same way
          if it turns out to have the same "back goes to an old screen"
          symptom. */}
      <Tabs.Screen name="browse" options={{ href: null }} />
      <Tabs.Screen name="logs"   options={{ href: null }} />
      <Tabs.Screen name="shop"   options={{ href: null }} />
      <Tabs.Screen name="events" options={{ href: null }} />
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