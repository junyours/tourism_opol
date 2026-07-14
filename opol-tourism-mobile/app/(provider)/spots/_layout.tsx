import { Stack } from 'expo-router';

// Wraps the spots segment in its own Stack so pushing from the spots list
// into the detail screen (and detail → detail via "Nearby Spots") creates
// real navigation history. Without this, both screens sat as flat entries
// directly inside the parent Tabs navigator, which has no history to pop —
// so router.back() from LocalSpotDetailScreen fell through to whatever the
// Tabs navigator considers its default route (Home), instead of returning
// to the spots list. Mirrors the same fix already applied to the guide app.
export default function SpotsLayout() {
  return (
    <Stack screenOptions={{ headerShown: false }}>
      <Stack.Screen name="LocalSpotScreen" />
      <Stack.Screen name="LocalSpotDetailScreen" />
    </Stack>
  );
}