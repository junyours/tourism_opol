import { Stack } from 'expo-router';

// Same fix already applied to spots/ elsewhere in this project: a
// hidden tab (href: null in the parent Tabs navigator) doesn't
// maintain real back-history on its own — router.back() from a screen
// pushed inside it has nowhere meaningful to pop to, and falls through
// to Home. A nested Stack layout gives this folder its own genuine
// push/pop history: index -> [serviceId] -> back correctly returns to
// index, not Home.
export default function AvailabilityLayout() {
  return (
    <Stack screenOptions={{ headerShown: false }}>
      <Stack.Screen name="index" />
      <Stack.Screen name="[serviceId]" />
    </Stack>
  );
}