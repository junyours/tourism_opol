import { Stack } from 'expo-router';

// This replaces the old Tabs-only layout. The actual Tabs navigator now
// lives one level deeper, at app/(tourist)/(tabs)/_layout.tsx.
//
// WHY: 'spots' was previously registered as a hidden tab (options={{ href:
// null }}) inside the Tabs navigator. Tabs in React Navigation/Expo Router
// keep their own internal stack alive in the background even when you
// switch to a different tab — that stack is never reset. So every time a
// spot was opened from a DIFFERENT tab (Home, a notification, etc.), it
// kept PUSHING onto that same persistent 'spots' stack rather than
// resetting it. Over time this stack silently accumulated every spot ever
// visited across the whole session, so pressing "back" could pop all the
// way down to a spot opened much earlier — exactly the reported bug.
//
// By moving 'spots' OUT of the Tabs and making it a sibling Stack screen
// at this root level instead, opening a spot from any tab pushes a fresh
// screen onto THIS root stack (which reflects real, current navigation
// history) rather than onto a tab-specific stack that persists forever in
// the background. "Back" now correctly returns to whichever screen you
// actually came from.
//
// FIX: 'packages/[id]' added here too. A folder search confirmed its
// actual location on disk is app/(tourist)/packages/[id].tsx (a sibling
// of (tabs)) — and critically, Expo Router's own error message confirmed
// there is NO index.tsx inside that folder, only [id].tsx, so
// "packages/[id]" (not a bare "packages") is the real, exact route name
// that exists. It was previously declared as a hidden Tabs.Screen inside
// (tabs)/_layout.tsx, pointing at a route that never existed there at
// all — that mismatch (not the exact spelling) was the actual cause of
// the persistent "Too many screens... extraneous" / "No route named...
// exists" warnings the whole time. Registering it here with its correct
// full name, in the layout where its folder actually lives, resolves it.
//
// FIX: 'payment-history' moved here from (tabs)/bookings/. Inside the
// Bookings tab, opening it from Profile switched to the Bookings tab, so
// "back" had no Profile to return to and fell through to Home. As a
// root-level Stack screen it stacks on top of whichever tab opened it,
// so "back" returns to that tab (Profile).
export default function TouristRootLayout() {
  return (
    <Stack screenOptions={{ headerShown: false }}>
      <Stack.Screen name="(tabs)" />
      <Stack.Screen name="spots" options={{ animation: 'slide_from_right' }} />
      <Stack.Screen name="products" options={{ animation: 'slide_from_right' }} />
      <Stack.Screen name="services" options={{ animation: 'slide_from_right' }} />
      <Stack.Screen name="packages/[id]" options={{ animation: 'slide_from_right' }} />
      <Stack.Screen name="payment-history" options={{ animation: 'slide_from_right' }} />
    </Stack>
  );
}