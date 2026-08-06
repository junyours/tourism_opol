import { useLocalSearchParams } from 'expo-router';
import SpotDetailScreen from '../../../src/screens/tourist/spots/SpotDetailScreen';

// Forces a full remount per spot id via React's key prop — guarantees all
// state (spot data, hasVisited, myVisits, reviewExpanded, refs, etc.)
// resets correctly every time a different spot is opened.
export default function SpotDetailRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <SpotDetailScreen key={id} />;
}