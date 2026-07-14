import { Tabs } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { COLORS, FONTS } from '../../../src/constants/theme';

const TABS = [
  { name: 'index',    title: 'Home',     icon: ['home',     'home-outline']     },
  { name: 'map',      title: 'Map',      icon: ['map',      'map-outline']      },
  { name: 'bookings', title: 'Bookings', icon: ['calendar', 'calendar-outline'] },
  { name: 'profile',  title: 'Profile',  icon: ['person',   'person-outline']   },
] as const;

export default function GuideTabsLayout() {
  const insets = useSafeAreaInsets();
  return (
    <Tabs
      screenOptions={({ route }) => {
        const tab = TABS.find(t => t.name === route.name);
        return {
          headerShown: false,
          tabBarStyle: {
            backgroundColor: COLORS.white,
            borderTopColor:  COLORS.border,
            paddingBottom:   insets.bottom + 4,
            paddingTop:      4,
            height:          60 + insets.bottom,
          },
          tabBarActiveTintColor:   COLORS.primaryDark,
          tabBarInactiveTintColor: COLORS.textMuted,
          tabBarLabelStyle: { fontSize: FONTS.sizes.xs, fontWeight: '600' },
          tabBarIcon: ({ focused, color, size }) => {
            const [active, inactive] = tab?.icon ?? ['ellipse', 'ellipse-outline'];
            return (
              <Ionicons
                name={(focused ? active : inactive) as any}
                size={size}
                color={color}
              />
            );
          },
        };
      }}
    >
      {TABS.map(tab => (
        <Tabs.Screen key={tab.name} name={tab.name} options={{ title: tab.title }} />
      ))}

      {/* FIX: "spots" alone didn't match — the nested files register as
          spots/index and spots/[id], two separate route names. Both need
          to be hidden explicitly, or Expo Router shows them as their own
          tabs (visible in the screenshot as "spots/in..." and "spots/[id]"). */}
      <Tabs.Screen name="spots/index" options={{ href: null }} />
      <Tabs.Screen name="spots/[id]"  options={{ href: null }} />
    </Tabs>
  );
}