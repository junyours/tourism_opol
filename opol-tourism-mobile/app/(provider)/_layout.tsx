import { Tabs } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { COLORS, FONTS } from '../../src/constants/theme';

const TABS = [
  { name: 'index',    title: 'Home',     icon: ['home',    'home-outline']    },
  { name: 'listings', title: 'Listings', icon: ['grid',    'grid-outline']    },
  { name: 'bookings', title: 'Bookings', icon: ['receipt', 'receipt-outline'] },
  { name: 'profile',  title: 'Profile',  icon: ['person',  'person-outline']  },
] as const;

export default function ProviderLayout() {
  return (
    <Tabs
      screenOptions={({ route }) => {
        const tab = TABS.find(t => t.name === route.name);
        return {
          headerShown: false,
          tabBarStyle: {
            backgroundColor: COLORS.white,
            borderTopColor:  COLORS.border,
            paddingBottom:   8,
            paddingTop:      4,
            height:          60,
          },
          tabBarActiveTintColor:   COLORS.primary,
          tabBarInactiveTintColor: COLORS.textMuted,
          tabBarLabelStyle: { fontSize: FONTS.sizes.xs, fontWeight: '600' },
          tabBarIcon: ({ focused, color, size }) => {
            const [active, inactive] = tab?.icon ?? ['ellipse', 'ellipse-outline'];
            return <Ionicons name={(focused ? active : inactive) as any} size={size} color={color} />;
          },
        };
      }}
    >
      {TABS.map(tab => (
        <Tabs.Screen key={tab.name} name={tab.name} options={{ title: tab.title }} />
      ))}
      <Tabs.Screen name="listings/add-product" options={{ href: null }} />
      <Tabs.Screen name="listings/add-service" options={{ href: null }} />
      <Tabs.Screen name="listings/edit-product" options={{ href: null }} />
      <Tabs.Screen name="listings/edit-service" options={{ href: null }} />
    </Tabs>
  );
}