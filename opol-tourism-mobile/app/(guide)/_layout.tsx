import { Stack } from 'expo-router';

export default function GuideLayout() {
  return (
    <Stack screenOptions={{ headerShown: false }}>
      <Stack.Screen name="(tabs)" />
      <Stack.Screen name="bookings/[id]" />
      <Stack.Screen name="schedule" />
    </Stack>
  );
}