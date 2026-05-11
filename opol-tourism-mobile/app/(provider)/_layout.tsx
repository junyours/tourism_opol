import { Tabs } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { COLORS, FONTS } from '../../src/constants/theme';

export default function ProviderLayout() {
  return (
    <Tabs
      screenOptions={({ route }: { route: { name: string } }) => {
        const icons: Record<string, [string, string]> = {
          index:    ['home',    'home-outline'   ],
          listings: ['grid',    'grid-outline'   ],
          bookings: ['receipt', 'receipt-outline'],
          profile:  ['person',  'person-outline' ],
        };
        const titles: Record<string, string> = {
          index: 'Home', listings: 'Listings', bookings: 'Bookings', profile: 'Profile',
        };
        const [active, inactive] = icons[route.name] ?? ['ellipse', 'ellipse-outline'];
        return {
          headerShown: false,
          title: titles[route.name] ?? route.name,
          tabBarStyle: {
            backgroundColor: '#ffffff',
            borderTopColor: COLORS.border,
            borderTopWidth: 1,
            paddingBottom: 8,
            paddingTop: 4,
            height: 60,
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
      <Tabs.Screen name="listings" />
      <Tabs.Screen name="bookings" />
      <Tabs.Screen name="profile" />
      <Tabs.Screen
        name="listings/add-service"
        options={{ href: null, tabBarStyle: { display: 'none' } }}
      />
      <Tabs.Screen
        name="listings/edit-service"
        options={{ href: null, tabBarStyle: { display: 'none' } }}
      />
      <Tabs.Screen
        name="listings/archived"
        options={{ href: null, tabBarStyle: { display: 'none' } }}
      />
      <Tabs.Screen
        name="listings/service-detail"
        options={{ href: null, tabBarStyle: { display: 'none' } }}
      />
    </Tabs>
  );
}