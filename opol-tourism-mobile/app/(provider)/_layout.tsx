import { Tabs } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { COLORS, FONTS } from '../../src/constants/theme';

export default function ProviderLayout() {
  // FIX: this tab bar previously used a fixed height:60/paddingBottom:8
  // with no awareness of the device's own safe-area inset at all —
  // unlike the tourist side's own tab layout, which already correctly
  // adds insets.bottom to both. On any modern phone with gesture
  // navigation (no physical home button), that meant the tab bar sat
  // too low, crowded against or partially obscured by the system's own
  // bottom gesture area — and looked especially wrong next to modals
  // elsewhere in this app (like the booking detail sheet's sticky
  // action bar) that DO correctly pad for insets.bottom, making the
  // tab bar underneath look comparatively cramped/blocked.
  const insets = useSafeAreaInsets();

  return (
    <Tabs
      // Back goes to the tab you were just on. Without this a tab bar's back button
      // always jumps to the FIRST tab (Home) — so Profile -> Earnings -> back landed
      // on Home instead of returning to Profile.
      backBehavior="history"
      screenOptions={({ route }: { route: { name: string } }) => {
        const icons: Record<string, [string, string]> = {
          index:    ['home',    'home-outline'   ],
          map:      ['map',     'map-outline'    ],
          listings: ['grid',    'grid-outline'   ],
          bookings: ['receipt', 'receipt-outline'],
          profile:  ['person',  'person-outline' ],
        };
        const titles: Record<string, string> = {
          index: 'Home', map: 'Map', listings: 'Listings', bookings: 'Bookings', profile: 'Profile',
        };
        const [active, inactive] = icons[route.name] ?? ['ellipse', 'ellipse-outline'];
        return {
          headerShown: false,
          title: titles[route.name] ?? route.name,
          tabBarStyle: {
            backgroundColor: '#ffffff',
            borderTopColor: COLORS.border,
            borderTopWidth: 1,
            paddingBottom: insets.bottom + 4,
            paddingTop: 4,
            height: 60 + insets.bottom,
          },
          tabBarActiveTintColor: COLORS.primary,
          tabBarInactiveTintColor: COLORS.textMuted,
          tabBarLabelStyle: {
            fontSize: FONTS.sizes.xs,
            fontWeight: '600' as const,
          },
          tabBarIcon: ({ focused, color, size }: { focused: boolean; color: string; size: number }) => (
            <Ionicons
              name={(focused ? active : inactive) as any}
              size={size}
              color={color}
            />
          ),
        };
      }}
    >
      <Tabs.Screen name="index" />
      <Tabs.Screen name="map" />
      <Tabs.Screen name="listings" />
      <Tabs.Screen name="bookings" />
      <Tabs.Screen name="profile" />
      <Tabs.Screen name="listings/add-service" options={{ href: null }} />
      <Tabs.Screen name="listings/edit-service" options={{ href: null }} />
      <Tabs.Screen name="listings/archived" options={{ href: null }} />
      <Tabs.Screen name="listings/service-detail" options={{ href: null }} />
      {/* FIX: was two separate flat entries (spots/LocalSpotDetailScreen,
          spots/LocalSpotScreen) sitting directly in this Tabs navigator with
          no shared history — router.back() from the detail screen had
          nowhere to pop to, so it fell through to Home. Collapsed into one
          hidden tab pointing at the spots/ folder, which now has its own
          Stack layout (spots/_layout.tsx) giving the list → detail push
          real back-history. */}
      <Tabs.Screen name="spots" options={{ href: null }} />
      {/* Now has its own nested Stack layout (availability/_layout.tsx),
          same fix as spots/ above — collapses to one hidden tab entry
          instead of two separate ones, since the Stack absorbs
          index/[serviceId] as its own internal children with real
          back-history between them. */}
      <Tabs.Screen name="availability" options={{ href: null }} />
      {/* Reachable only from the profile's "Earnings" menu button
          (router.push), same pattern as availability/spots above —
          hidden from the tab bar so it doesn't appear as a stray 6th tab. */}
      <Tabs.Screen name="earnings" options={{ href: null }} />
      {/* Not a tab — a modal component imported directly by
          bookings.tsx (import ViewRouteModal from './ViewRouteModal').
          Registered here with href:null so it's excluded from the tab
          bar, same as every other non-tab file in this folder above. */}
      <Tabs.Screen name="ViewRouteModal" options={{ href: null }} />
    </Tabs>
  );
}