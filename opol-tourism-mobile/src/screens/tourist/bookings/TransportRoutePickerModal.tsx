import React, { useRef, useState, useCallback, useEffect, useMemo } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity, Modal,
  ActivityIndicator, Alert, TextInput, ScrollView,
} from 'react-native';
import { Image } from 'expo-image';
import { WebView } from 'react-native-webview';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import * as Location from 'expo-location';
import { BASE_URL, spotsApi, servicesApi, productsApi } from '../../../services/api';

// Headers required so ngrok free-tier tunnels don't return their HTML
// warning interstitial instead of the actual image bytes — same as
// MapScreen.tsx.
const IMAGE_FETCH_HEADERS = { 'ngrok-skip-browser-warning': 'true' };

// Same color/icon scheme as MapScreen.tsx, for visual consistency
// between the two maps.
const PIN_CFG = {
  spot:    { color: '#0e9f6e', icon: '🏖️' },
  service: { color: '#f59e0b', icon: '🛎️' },
  product: { color: '#0e9f6e', icon: '🛍️' },
} as const;

// Same normalization MapScreen.tsx uses — API responses may return
// either a relative storage path or a stale-host absolute URL, neither
// of which can be used directly.
function normalizeImageUrl(url: string | null | undefined): string | null {
  if (!url) return null;
  if (url.startsWith('http')) {
    const apiHost = BASE_URL.replace(/\/api.*$/, '');
    return url.replace(/^https?:\/\/[^/]+/, apiHost);
  }
  return `${BASE_URL.replace(/\/api.*$/, '')}/storage/${url}`;
}

// Fetches an image with the ngrok bypass header and converts it to a
// base64 data URI — same reasoning as MapScreen.tsx: CSS
// background-image inside the WebView has no way to attach custom
// headers, so a plain URL request to an ngrok host would hit the
// warning interstitial instead of the real image bytes.
async function fetchImageAsDataUri(url: string): Promise<string | null> {
  try {
    const res = await fetch(url, { headers: IMAGE_FETCH_HEADERS });
    if (!res.ok) return null;
    const blob = await res.blob();
    return await new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onloadend = () => resolve(reader.result as string);
      reader.onerror = reject;
      reader.readAsDataURL(blob);
    });
  } catch {
    return null;
  }
}

function extractList(result: PromiseSettledResult<any>): any[] {
  if (result.status !== 'fulfilled') return [];
  const data = result.value?.data;
  if (Array.isArray(data)) return data;
  if (Array.isArray(data?.data)) return data.data;
  return [];
}

interface RouteResult {
  pickup: { lat: number; lng: number };
  destination: { lat: number; lng: number };
  distanceKm: number;
  durationMin: number;
}

interface Props {
  visible: boolean;
  onClose: () => void;
  onConfirm: (result: RouteResult) => void;
  // Optional starting center — falls back to a reasonable Opol-area
  // default if not provided (matches the existing MapScreen's default).
  initialLat?: number;
  initialLng?: number;
  // Seeds the map with a previously-picked route (e.g. when
  // resubmitting a rejected transport service that already had a
  // route chosen) — without this, the modal always started completely
  // blank regardless of what the tourist had already picked before.
  initialPickup?: { lat: number; lng: number } | null;
  initialDestination?: { lat: number; lng: number } | null;
}

// Generates the map HTML — deliberately much simpler than the main
// MapScreen's version: no pre-loaded pins array, no type filters, no
// satellite toggle. Just two tap-to-place, drag-to-adjust markers and
// the same Directions API call MapScreen's drawRoute() already uses.
function generateRoutePickerHtml(token: string, centerLat: number, centerLng: number, contextPins: any[], initialPickup: { lat: number; lng: number } | null, initialDestination: { lat: number; lng: number } | null) {
  return `
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no" />
  <script src='https://api.mapbox.com/mapbox-gl-js/v3.3.0/mapbox-gl.js'></script>
  <link href='https://api.mapbox.com/mapbox-gl-js/v3.3.0/mapbox-gl.css' rel='stylesheet' />
  <style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { width: 100vw; height: 100vh; overflow: hidden; }
    #map { width: 100%; height: 100%; }
    .mapboxgl-ctrl-logo, .mapboxgl-ctrl-attrib { display: none !important; }
    .pin-marker {
      width: 36px; height: 36px; border-radius: 18px 18px 18px 2px;
      transform: rotate(-45deg);
      display: flex; align-items: center; justify-content: center;
      border: 2.5px solid #fff;
      box-shadow: 0 2px 8px rgba(0,0,0,0.35);
      cursor: grab;
    }
    .pin-marker .pin-inner {
      transform: rotate(45deg);
      font-size: 15px;
    }
    .pin-pickup { background: #0e9f6e; }
    .pin-dest   { background: #dc2626; }
    .context-marker {
      width: 26px; height: 26px; border-radius: 13px;
      display: flex; align-items: center; justify-content: center;
      font-size: 12px; border: 2px solid #fff;
      box-shadow: 0 1px 4px rgba(0,0,0,0.3);
      opacity: 0.85;
    }
  </style>
</head>
<body>
  <div id="map"></div>
  <script>
    mapboxgl.accessToken = '${token}';
    const map = new mapboxgl.Map({
      container: 'map',
      style: 'mapbox://styles/mapbox/streets-v12',
      center: [${centerLng}, ${centerLat}],
      zoom: 14,
    });
    map.addControl(new mapboxgl.NavigationControl(), 'bottom-right');

    let pickupMarker = null;
    let destMarker = null;
    let userLocationMarker = null;
    let currentRouteGeometry = null;
    let isSatellite = false;
    // 'pickup' | 'destination' — which pin the NEXT tap will place/move.
    // Starts on pickup; automatically advances to destination once
    // pickup is set, so the tourist doesn't have to manually switch modes.
    let placingMode = 'pickup';

    // Existing spots/services/products, shown as smaller, semi-
    // transparent reference markers so the tourist has landmarks to
    // orient by. Tapping one places a pickup/destination pin at that
    // exact location too — a known landmark is a perfectly valid
    // pickup or destination point, not just decoration.
    const contextPins = ${JSON.stringify(contextPins)};
    const contextMarkersById = {};
    contextPins.forEach(pin => {
      const el = document.createElement('div');
      el.className = 'context-marker';
      el.style.backgroundColor = pin.color;
      el.textContent = pin.icon;
      el.addEventListener('click', (e) => {
        e.stopPropagation(); // don't also fire the underlying map click
        // Was instant placement — now surfaces the pin's full details
        // to RN instead, which shows a card with a confirm button. The
        // actual placement only happens if the tourist explicitly taps
        // "Use as Pickup/Destination" on that card (see 'placePinAt'
        // in handleRNMessage below).
        sendToRN({ type: 'showPinDetails', pin: pin });
      });
      const marker = new mapboxgl.Marker({ element: el }).setLngLat([pin.lng, pin.lat]).addTo(map);
      contextMarkersById[pin.id] = marker;
    });

    // Called from RN whenever search text or the type filter changes.
    // visibleIds === null means "show everything" (no active filter).
    function updateContextPinVisibility(visibleIds) {
      Object.keys(contextMarkersById).forEach(id => {
        const marker = contextMarkersById[id];
        const show = visibleIds === null || visibleIds.indexOf(id) !== -1;
        marker.getElement().style.display = show ? 'flex' : 'none';
      });
    }

    // Called from RN once a pin's photo has resolved to a base64 data
    // URI — swaps the marker's emoji fallback for the real photo
    // in-place, via injectedJavaScript, rather than passing images
    // through the initial HTML (which would force the whole WebView
    // to reload — and any pins the tourist already placed — every
    // time a new photo resolves).
    function updatePinImages(images) {
      Object.keys(images).forEach(id => {
        const marker = contextMarkersById[id];
        if (!marker) return;
        const el = marker.getElement();
        el.style.backgroundImage = 'url(' + images[id] + ')';
        el.style.backgroundSize = 'cover';
        el.style.backgroundPosition = 'center';
        el.textContent = '';
      });
    }

    function sendToRN(obj) {
      window.ReactNativeWebView.postMessage(JSON.stringify(obj));
    }

    function createPinEl(kind) {
      const el = document.createElement('div');
      el.className = 'pin-marker ' + (kind === 'pickup' ? 'pin-pickup' : 'pin-dest');
      const inner = document.createElement('span');
      inner.className = 'pin-inner';
      inner.textContent = kind === 'pickup' ? '🟢' : '🔴';
      el.appendChild(inner);
      return el;
    }

    function reportPositions() {
      const pickup = pickupMarker ? pickupMarker.getLngLat() : null;
      const dest = destMarker ? destMarker.getLngLat() : null;
      sendToRN({
        type: 'positions',
        pickup: pickup ? { lat: pickup.lat, lng: pickup.lng } : null,
        destination: dest ? { lat: dest.lat, lng: dest.lng } : null,
      });
    }

    function placeOrMovePin(kind, lngLat) {
      const el = createPinEl(kind);
      const marker = new mapboxgl.Marker({ element: el, draggable: true })
        .setLngLat(lngLat)
        .addTo(map);
      marker.on('dragend', reportPositions);

      if (kind === 'pickup') {
        if (pickupMarker) pickupMarker.remove();
        pickupMarker = marker;
      } else {
        if (destMarker) destMarker.remove();
        destMarker = marker;
      }
      reportPositions();
    }

    // FIX: previously the map always started completely blank, even
    // when the tourist had already picked a route, closed this modal,
    // and reopened it to adjust something — the underlying WebView
    // gets recreated by React Native's own Modal component when it
    // toggles visible, which resets all in-page JS state (including
    // any placed markers) even though the React-level pickup/
    // destination state itself survives. Restoring both pins here (and
    // the route line + placingMode, if both existed) makes reopening
    // feel like picking up where the tourist left off, not starting
    // over. drawRoute is a function declaration further below, and
    // JS hoists those, so calling it here before its lexical position
    // in the file is safe.
    const initialPickup = ${initialPickup ? JSON.stringify(initialPickup) : 'null'};
    const initialDestination = ${initialDestination ? JSON.stringify(initialDestination) : 'null'};
    if (initialPickup) placeOrMovePin('pickup', [initialPickup.lng, initialPickup.lat]);
    if (initialDestination) placeOrMovePin('destination', [initialDestination.lng, initialDestination.lat]);
    if (initialPickup && initialDestination) {
      placingMode = 'destination';
      drawRoute(initialPickup.lng, initialPickup.lat, initialDestination.lng, initialDestination.lat);
    } else if (initialPickup) {
      placingMode = 'destination';
    }

    map.on('click', (e) => {
      placeOrMovePin(placingMode, e.lngLat);
      // Auto-advance pickup → destination on first tap; stays on
      // destination for subsequent taps so re-tapping just moves it
      // rather than accidentally resetting pickup.
      if (placingMode === 'pickup') placingMode = 'destination';
    });

    // Same Directions API pattern as MapScreen's drawRoute() —
    // deliberately kept close to that implementation for consistency,
    // since it's already proven working there.
    // Pure layer-adding, split out of drawRoute() so it can also be
    // called after a style change (toggleSatelliteStyle below) without
    // re-running the whole fetch/calculate step.
    function addRouteLayer(geometry) {
      map.addSource('route', { type: 'geojson', data: geometry });
      map.addLayer({
        id: 'route', type: 'line', source: 'route',
        layout: { 'line-join': 'round', 'line-cap': 'round' },
        paint: { 'line-color': '#4a90e2', 'line-width': 5, 'line-opacity': 0.8 },
      });
    }

    // Markers (pickup/destination/context pins/user location) are DOM
    // overlays, not part of the map style — they survive setStyle()
    // automatically and need no special handling here. Only the route
    // LINE (a real style layer) gets wiped and needs re-adding once the
    // new style finishes loading.
    // Takes the EXPLICIT desired state rather than flipping its own
    // internal boolean — every inject() call fires handleRNMessage
    // TWICE (dispatched on both window and document, listened for on
    // both), which is harmless for most message types but was exactly
    // what broke a toggle: flipping a boolean twice cancels itself
    // out, which is why this appeared to "change for a moment then
    // revert." Setting the same explicit value twice is a no-op, so
    // this is immune to that double-fire regardless of the cause.
    function setSatelliteStyle(shouldBeSatellite) {
      isSatellite = shouldBeSatellite;
      const style = isSatellite
        ? 'mapbox://styles/mapbox/satellite-streets-v12'
        : 'mapbox://styles/mapbox/streets-v12';
      map.setStyle(style);
      map.once('style.load', () => {
        if (currentRouteGeometry) addRouteLayer(currentRouteGeometry);
      });
      sendToRN({ type: 'satelliteToggled', isSatellite });
    }

    async function drawRoute(startLng, startLat, endLng, endLat) {
      if (map.getLayer('route')) map.removeLayer('route');
      if (map.getSource('route')) map.removeSource('route');

      const url = 'https://api.mapbox.com/directions/v5/mapbox/driving/' +
        startLng + ',' + startLat + ';' + endLng + ',' + endLat +
        '?geometries=geojson&access_token=${token}';

      let route;
      try {
        const response = await fetch(url);
        const data = await response.json();
        if (!data.routes || data.routes.length === 0) throw new Error('No route');
        route = data.routes[0];
      } catch (err) {
        // Only a genuine failure to find a route reaches here — the
        // fetch itself failed, or Mapbox returned zero routes. Real
        // "can't calculate" case.
        sendToRN({ type: 'routeError' });
        return;
      }

      // Report success immediately once a real route is confirmed —
      // before touching the map at all. A route was genuinely found;
      // whether the line renders cleanly afterward is a separate
      // concern that should never turn a real success into a
      // misleading "can't calculate" alert (this exact bug: the route
      // line was visibly drawn, but a later map.fitBounds() failure
      // was being caught by the same try/catch and incorrectly firing
      // routeError anyway).
      sendToRN({ type: 'routeInfo', distance: route.distance, duration: route.duration });

      // Stored so addRouteLayer() can re-add this exact line after a
      // map style change (e.g. toggling satellite) — Mapbox GL wipes
      // all custom sources/layers on setStyle(), unlike markers (DOM
      // overlays, not part of the style spec), which survive on their
      // own automatically.
      currentRouteGeometry = route.geometry;

      try {
        addRouteLayer(currentRouteGeometry);
        const coords = currentRouteGeometry.coordinates;
        const bounds = coords.reduce(
          (b, c) => b.extend(c),
          new mapboxgl.LngLatBounds(coords[0], coords[0])
        );
        map.fitBounds(bounds, { padding: 60 });
      } catch (err) {
        // Rendering/fitBounds failed, but the route itself was real
        // and already reported above — nothing to send to RN here,
        // the line may just not be perfectly framed/visible.
      }
    }

    function handleRNMessage(event) {
      let data;
      try {
        data = typeof event.data === 'string' ? JSON.parse(event.data) : event.data;
      } catch (e) { return; }

      if (data.type === 'calculateRoute') {
        if (pickupMarker && destMarker) {
          const p = pickupMarker.getLngLat();
          const d = destMarker.getLngLat();
          drawRoute(p.lng, p.lat, d.lng, d.lat);
        }
      } else if (data.type === 'reset') {
        if (pickupMarker) { pickupMarker.remove(); pickupMarker = null; }
        if (destMarker) { destMarker.remove(); destMarker = null; }
        if (map.getLayer('route')) map.removeLayer('route');
        if (map.getSource('route')) map.removeSource('route');
        placingMode = 'pickup';
        reportPositions();
      } else if (data.type === 'updateVisibility') {
        updateContextPinVisibility(data.visibleIds);
      } else if (data.type === 'placePinAt') {
        placeOrMovePin(data.kind, { lng: data.lng, lat: data.lat });
        if (data.kind === 'pickup') placingMode = 'destination';
      } else if (data.type === 'updatePinImages') {
        updatePinImages(data.images);
      } else if (data.type === 'showUserLocation') {
        // Same blue-dot pattern as MapScreen.tsx — a plain marker, not
        // draggable/tappable, purely so the tourist can see where they
        // actually are relative to the pins they're placing.
        if (userLocationMarker) userLocationMarker.remove();
        const el = document.createElement('div');
        el.style.cssText = 'width:18px;height:18px;border-radius:9px;background:#3b82f6;border:3px solid #fff;box-shadow:0 0 0 4px rgba(59,130,246,0.3);';
        userLocationMarker = new mapboxgl.Marker({ element: el })
          .setLngLat([data.lng, data.lat])
          .addTo(map);
        map.flyTo({ center: [data.lng, data.lat], zoom: 15, duration: 800 });
      } else if (data.type === 'toggleSatellite') {
        setSatelliteStyle(data.shouldBeSatellite);
      } else if (data.type === 'centerOnOpol') {
        map.flyTo({ center: [${centerLng}, ${centerLat}], zoom: 11.5, duration: 800 });
      }
    }
    window.addEventListener('message', handleRNMessage);
    document.addEventListener('message', handleRNMessage);
  </script>
</body>
</html>
  `;
}

export default function TransportRoutePickerModal({ visible, onClose, onConfirm, initialLat, initialLng, initialPickup, initialDestination }: Props) {
  const insets = useSafeAreaInsets();
  const webRef = useRef<any>(null);

  const [mapboxToken, setMapboxToken] = useState('');
  const [loading, setLoading]         = useState(true);
  const [contextPins, setContextPins] = useState<any[]>([]);
  // Cache of resolved image_url -> base64 data URI, so re-renders
  // (e.g. from search/filter changes) don't re-fetch/re-encode images
  // already resolved — same pattern as MapScreen.tsx.
  const dataUriCache = useRef<Map<string, string>>(new Map());
  const [resolvedImageMap, setResolvedImageMap] = useState<Map<string, string>>(new Map());
  const [pickup, setPickup]           = useState<{ lat: number; lng: number } | null>(null);
  const [destination, setDestination] = useState<{ lat: number; lng: number } | null>(null);
  const [routeInfo, setRouteInfo]     = useState<{ distance: number; duration: number } | null>(null);
  const [calculating, setCalculating] = useState(false);

  // Seeds pickup/destination from the parent's initialPickup/
  // initialDestination props once they become available — e.g. when
  // resubmitting a rejected transport service, the parent screen's own
  // route data can arrive asynchronously (fetched after this modal has
  // already mounted, since it's always rendered, just toggling
  // visible), so a plain useState initializer alone would miss it.
  // Only fires while this modal's own state is still empty, so it can
  // never clobber a route the tourist is actively picking themselves.
  useEffect(() => {
    if (!pickup && !destination && initialPickup && initialDestination) {
      setPickup(initialPickup);
      setDestination(initialDestination);
    }
  }, [initialPickup, initialDestination]);
  const [locating, setLocating] = useState(false);
  const [isSatellite, setIsSatellite] = useState(false);
  const [selectedPin, setSelectedPin] = useState<any>(null);
  const [search, setSearch]           = useState('');
  const [typeFilter, setTypeFilter]   = useState<'all' | 'spot' | 'service' | 'product'>('all');

  useEffect(() => {
    if (!visible) return;
    setLoading(true);

    Promise.allSettled([
      fetch(`${BASE_URL}/config`).then(r => r.json()),
      spotsApi.list({ per_page: 200 }),
      servicesApi.list({ per_page: 200 }),
      productsApi.list({ per_page: 200 }),
    ]).then(([cfgR, spotsR, svcR, prodR]) => {
      if (cfgR.status === 'fulfilled') setMapboxToken(cfgR.value?.mapbox_token ?? '');

      const spots    = extractList(spotsR).map((x: any) => ({ ...x, kind: 'spot' }));
      const services = extractList(svcR).map((x: any)   => ({ ...x, kind: 'service' }));
      const products = extractList(prodR).map((x: any)  => ({ ...x, kind: 'product' }));

      const pins = [...spots, ...services, ...products]
        .filter(p => p.latitude && p.longitude)
        .map(p => ({
          id: `${p.kind}-${p.id}`,
          name: p.name,
          kind: p.kind,
          description: p.description ?? null,
          barangay: p.barangay ?? null,
          image_url: normalizeImageUrl(p.image_url),
          lat: p.latitude, lng: p.longitude,
          color: PIN_CFG[p.kind as keyof typeof PIN_CFG].color,
          icon: PIN_CFG[p.kind as keyof typeof PIN_CFG].icon,
        }));
      setContextPins(pins);
    }).finally(() => setLoading(false));
  }, [visible]);

  // Resolves each context pin's image to a base64 data URI, same
  // pattern as MapScreen.tsx. Pins render with the emoji fallback
  // immediately, then upgrade to real photos as each resolves.
  useEffect(() => {
    const urlsToResolve = contextPins
      .map(p => p.image_url)
      .filter((u): u is string => !!u && !dataUriCache.current.has(u));

    if (urlsToResolve.length === 0) return;

    let cancelled = false;
    (async () => {
      const uniqueUrls = Array.from(new Set(urlsToResolve));
      const results = await Promise.all(
        uniqueUrls.map(async url => {
          const dataUri = await fetchImageAsDataUri(url);
          return [url, dataUri] as const;
        }),
      );
      if (cancelled) return;

      results.forEach(([url, dataUri]) => {
        if (dataUri) dataUriCache.current.set(url, dataUri);
      });
      setResolvedImageMap(new Map(dataUriCache.current));
    })();

    return () => { cancelled = true; };
  }, [contextPins]);

  const inject = useCallback((obj: object) => {
    const json = JSON.stringify(JSON.stringify(obj));
    webRef.current?.injectJavaScript(`
      (function(){
        var e = new MessageEvent('message', { data: ${json} });
        window.dispatchEvent(e);
        document.dispatchEvent(e);
      })(); true;
    `);
  }, []);

  // Recomputes which context pins should be visible whenever the
  // search text or type filter changes, and tells the map to show/hide
  // accordingly — matches MapScreen.tsx's own filter pattern, sending
  // just the list of visible ids rather than reloading the whole map.
  useEffect(() => {
    if (search.trim() === '' && typeFilter === 'all') {
      inject({ type: 'updateVisibility', visibleIds: null });
      return;
    }
    const visibleIds = contextPins
      .filter(p => typeFilter === 'all' || p.kind === typeFilter)
      .filter(p => search.trim() === '' || p.name?.toLowerCase().includes(search.toLowerCase()))
      .map(p => p.id);
    inject({ type: 'updateVisibility', visibleIds });
  }, [search, typeFilter, contextPins, inject]);

  // Pushes newly-resolved pin photos into the already-loaded WebView
  // as they arrive, keyed by pin id — never touches the WebView's
  // source/HTML itself, so this can't trigger a reload that would
  // wipe out pins the tourist has already placed.
  useEffect(() => {
    if (resolvedImageMap.size === 0) return;
    const images: Record<string, string> = {};
    contextPins.forEach(p => {
      if (p.image_url && resolvedImageMap.has(p.image_url)) {
        images[p.id] = resolvedImageMap.get(p.image_url)!;
      }
    });
    if (Object.keys(images).length > 0) {
      inject({ type: 'updatePinImages', images });
    }
  }, [resolvedImageMap, contextPins, inject]);

  // Memoized deliberately — this was previously called inline in the
  // WebView's source prop, meaning it re-ran on EVERY render, including
  // ones triggered by completely unrelated state (like isSatellite
  // itself, right after toggling). A new string every render made
  // React Native's WebView treat it as a genuinely new source and
  // silently reload from scratch — which is exactly what undid the
  // satellite toggle a moment after applying it. Now only recomputes
  // when something that should actually matter changes.
  const routePickerHtml = useMemo(
    () => generateRoutePickerHtml(mapboxToken, initialLat ?? 8.51, initialLng ?? 124.565, contextPins, pickup, destination),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [mapboxToken, initialLat, initialLng, contextPins, visible, initialPickup, initialDestination]
  );

  const handleMessage = useCallback((event: any) => {
    try {
      const data = JSON.parse(event.nativeEvent.data);
      if (data.type === 'positions') {
        setPickup(data.pickup);
        setDestination(data.destination);
        setRouteInfo(null); // clear stale route when pins move
      } else if (data.type === 'routeInfo') {
        setRouteInfo({ distance: data.distance, duration: data.duration });
        setCalculating(false);
      } else if (data.type === 'routeError') {
        setCalculating(false);
        Alert.alert('Route Error', 'Could not calculate a route between these points. Try adjusting the pins.');
      } else if (data.type === 'showPinDetails') {
        setSelectedPin(data.pin);
      } else if (data.type === 'satelliteToggled') {
        setIsSatellite(data.isSatellite);
      }
    } catch {}
  }, []);

  const handleCalculate = () => {
    if (!pickup || !destination) return;
    setCalculating(true);
    inject({ type: 'calculateRoute' });
  };

  const handleReset = () => {
    inject({ type: 'reset' });
    setPickup(null);
    setDestination(null);
    setRouteInfo(null);
  };

  // Same permission-request pattern as MapScreen.tsx — purely to show
  // the tourist where they actually are on the map, not tied to
  // placing pins at all (they can still tap anywhere regardless).
  const handleMyLocation = async () => {
    setLocating(true);
    try {
      const { status } = await Location.requestForegroundPermissionsAsync();
      if (status !== 'granted') {
        Alert.alert('Location Permission', 'Enable location access to see yourself on the map.');
        return;
      }
      const loc = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced });
      inject({ type: 'showUserLocation', lat: loc.coords.latitude, lng: loc.coords.longitude });
    } catch {
      Alert.alert('Location Unavailable', 'Could not get your current location.');
    } finally {
      setLocating(false);
    }
  };

  const handleConfirm = () => {
    if (!pickup || !destination || !routeInfo) return;
    onConfirm({
      pickup,
      destination,
      distanceKm: routeInfo.distance / 1000,
      durationMin: Math.ceil(routeInfo.duration / 60),
    });
  };

  const handleUsePin = (kind: 'pickup' | 'destination') => {
    if (!selectedPin) return;
    inject({ type: 'placePinAt', kind, lat: selectedPin.lat, lng: selectedPin.lng });
    setSelectedPin(null);
  };

  const canCalculate = !!pickup && !!destination && !routeInfo && !calculating;
  const canConfirm = !!routeInfo;

  return (
    <Modal visible={visible} animationType="slide" onRequestClose={onClose}>
      <View style={s.root}>
        <View style={[s.header, { paddingTop: insets.top + 10 }]}>
          <TouchableOpacity onPress={onClose} style={s.closeBtn}>
            <Ionicons name="close" size={22} color="#fff" />
          </TouchableOpacity>
          <Text style={s.headerTitle}>Pick Pickup & Destination</Text>
          <View style={{ width: 36 }} />
        </View>

        <View style={s.instructionBar}>
          <Ionicons
            name={!pickup ? 'radio-button-on' : !destination ? 'radio-button-on' : 'checkmark-circle'}
            size={16}
            color={!pickup ? '#0e9f6e' : !destination ? '#dc2626' : '#0e9f6e'}
          />
          <Text style={s.instructionTxt}>
            {!pickup
              ? 'Tap the map to set your pickup point'
              : !destination
              ? 'Tap the map to set your destination'
              : 'Drag either pin to adjust, or calculate the route'}
          </Text>
        </View>

        <View style={s.searchRow}>
          <Ionicons name="search-outline" size={15} color="#94a3b8" />
          <TextInput
            style={s.searchInput}
            placeholder="Search landmarks…"
            placeholderTextColor="#94a3b8"
            value={search}
            onChangeText={setSearch}
          />
          {search ? (
            <TouchableOpacity onPress={() => setSearch('')}>
              <Ionicons name="close-circle" size={15} color="#94a3b8" />
            </TouchableOpacity>
          ) : null}
        </View>

        <ScrollView horizontal showsHorizontalScrollIndicator={false} style={s.filterRow} contentContainerStyle={{ gap: 8, paddingHorizontal: 16 }}>
          {([
            { key: 'all',     label: 'All' },
            { key: 'spot',    label: '🏖️ Attractions' },
            { key: 'service', label: '🛎️ Services' },
            { key: 'product', label: '🛍️ Products' },
          ] as const).map(opt => (
            <TouchableOpacity
              key={opt.key}
              style={[s.filterChip, typeFilter === opt.key && s.filterChipActive]}
              onPress={() => setTypeFilter(opt.key)}
            >
              <Text style={[s.filterChipTxt, typeFilter === opt.key && s.filterChipTxtActive]}>{opt.label}</Text>
            </TouchableOpacity>
          ))}
        </ScrollView>

        <View style={{ flex: 1 }}>
          {loading ? (
            <View style={s.center}><ActivityIndicator size="large" color="#0e9f6e" /></View>
          ) : mapboxToken ? (
            <>
              <WebView
                ref={webRef}
                source={{ html: routePickerHtml }}
                style={{ flex: 1 }}
                onMessage={handleMessage}
                javaScriptEnabled
                domStorageEnabled
              />
              <TouchableOpacity style={s.myLocationBtn} onPress={handleMyLocation} disabled={locating} activeOpacity={0.85}>
                {locating
                  ? <ActivityIndicator size="small" color="#0e9f6e" />
                  : <Ionicons name="locate" size={20} color="#0e9f6e" />
                }
              </TouchableOpacity>
              <TouchableOpacity
                style={[s.satelliteBtn, isSatellite && s.satelliteBtnActive]}
                onPress={() => inject({ type: 'toggleSatellite', shouldBeSatellite: !isSatellite })}
                activeOpacity={0.85}
              >
                <Ionicons name={isSatellite ? 'map' : 'globe-outline'} size={20} color={isSatellite ? '#fff' : '#0e9f6e'} />
              </TouchableOpacity>
              <TouchableOpacity
                style={s.recenterBtn}
                onPress={() => inject({ type: 'centerOnOpol' })}
                activeOpacity={0.85}
              >
                <Ionicons name="home-outline" size={20} color="#0e9f6e" />
              </TouchableOpacity>
            </>
          ) : (
            <View style={s.center}>
              <Ionicons name="map-outline" size={48} color="#94a3b8" />
              <Text style={s.errTxt}>Map unavailable</Text>
            </View>
          )}
        </View>

        {routeInfo && (
          <View style={s.routeCard}>
            <View style={s.routeCardRow}>
              <Ionicons name="navigate-outline" size={18} color="#0e9f6e" />
              <Text style={s.routeCardTxt}>
                {(routeInfo.distance / 1000).toFixed(1)} km · {Math.ceil(routeInfo.duration / 60)} min
              </Text>
            </View>
          </View>
        )}

        {/* Pin details card — shown on tap instead of instant
            placement, so the tourist can actually see what a landmark
            is (photo/name/description) before deciding to use it. */}
        <Modal visible={!!selectedPin} transparent animationType="slide" onRequestClose={() => setSelectedPin(null)}>
          <TouchableOpacity style={s.pinModalBackdrop} activeOpacity={1} onPress={() => setSelectedPin(null)}>
            <TouchableOpacity activeOpacity={1} style={s.pinCard}>
              <View style={s.pinCardHandle} />

              {selectedPin?.image_url ? (
                <Image
                  source={{ uri: selectedPin.image_url, headers: IMAGE_FETCH_HEADERS }}
                  style={s.pinCardImg}
                  contentFit="cover"
                  transition={200}
                />
              ) : (
                <View style={[s.pinCardImgFallback, { backgroundColor: (selectedPin?.color ?? '#94a3b8') + '20' }]}>
                  <Text style={{ fontSize: 40 }}>{selectedPin?.icon}</Text>
                </View>
              )}

              <View style={s.pinCardBody}>
                <Text style={s.pinCardName} numberOfLines={2}>{selectedPin?.name}</Text>
                {selectedPin?.barangay ? (
                  <View style={s.pinCardMetaRow}>
                    <Ionicons name="location-outline" size={12} color="#94a3b8" />
                    <Text style={s.pinCardMetaTxt}>{selectedPin.barangay}</Text>
                  </View>
                ) : null}
                {selectedPin?.description ? (
                  <Text style={s.pinCardDesc} numberOfLines={3}>{selectedPin.description}</Text>
                ) : null}

                <View style={s.pinCardActions}>
                  {!pickup ? (
                    <TouchableOpacity style={[s.pinCardBtn, { backgroundColor: '#0e9f6e' }]} onPress={() => handleUsePin('pickup')}>
                      <Text style={s.pinCardBtnTxt}>Use as Pickup</Text>
                    </TouchableOpacity>
                  ) : !destination ? (
                    <TouchableOpacity style={[s.pinCardBtn, { backgroundColor: '#dc2626' }]} onPress={() => handleUsePin('destination')}>
                      <Text style={s.pinCardBtnTxt}>Use as Destination</Text>
                    </TouchableOpacity>
                  ) : (
                    <>
                      <TouchableOpacity style={[s.pinCardBtn, { backgroundColor: '#0e9f6e', flex: 1 }]} onPress={() => handleUsePin('pickup')}>
                        <Text style={s.pinCardBtnTxt}>Replace Pickup</Text>
                      </TouchableOpacity>
                      <TouchableOpacity style={[s.pinCardBtn, { backgroundColor: '#dc2626', flex: 1 }]} onPress={() => handleUsePin('destination')}>
                        <Text style={s.pinCardBtnTxt}>Replace Destination</Text>
                      </TouchableOpacity>
                    </>
                  )}
                </View>
              </View>
            </TouchableOpacity>
          </TouchableOpacity>
        </Modal>

        <View style={[s.footer, { paddingBottom: insets.bottom + 14 }]}>
          <TouchableOpacity style={s.resetBtn} onPress={handleReset}>
            <Text style={s.resetBtnTxt}>Reset</Text>
          </TouchableOpacity>

          {canCalculate ? (
            <TouchableOpacity style={s.calcBtn} onPress={handleCalculate} disabled={calculating}>
              {calculating
                ? <ActivityIndicator color="#fff" size="small" />
                : <Text style={s.calcBtnTxt}>Calculate Route</Text>
              }
            </TouchableOpacity>
          ) : (
            <TouchableOpacity
              style={[s.calcBtn, !canConfirm && { opacity: 0.5 }]}
              onPress={handleConfirm}
              disabled={!canConfirm}
            >
              <Text style={s.calcBtnTxt}>Confirm Route</Text>
            </TouchableOpacity>
          )}
        </View>
      </View>
    </Modal>
  );
}

const s = StyleSheet.create({
  root:   { flex: 1, backgroundColor: '#fff' },
  center: { flex: 1, justifyContent: 'center', alignItems: 'center', gap: 8 },
  errTxt: { color: '#94a3b8', fontSize: 13 },

  header:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingBottom: 14, backgroundColor: '#1a3a2a' },
  closeBtn:    { width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },
  headerTitle: { color: '#fff', fontWeight: '800', fontSize: 16 },

  instructionBar: { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: '#f0fdf4', paddingHorizontal: 16, paddingVertical: 10, borderBottomWidth: 1, borderBottomColor: '#dcfce7' },
  instructionTxt: { flex: 1, fontSize: 13, color: '#166534', fontWeight: '600' },

  searchRow:   { flexDirection: 'row', alignItems: 'center', backgroundColor: '#f8fafc', borderRadius: 12, marginHorizontal: 16, marginTop: 10, paddingHorizontal: 12, paddingVertical: 9, gap: 8, borderWidth: 1, borderColor: '#e5e7eb' },
  searchInput: { flex: 1, fontSize: 14, color: '#1e293b', paddingVertical: 0 },

  filterRow:       { flexGrow: 0, paddingVertical: 10 },
  filterChip:      { paddingHorizontal: 13, paddingVertical: 7, borderRadius: 999, backgroundColor: '#f8fafc', borderWidth: 1.5, borderColor: '#e5e7eb' },
  filterChipActive:{ backgroundColor: '#0e9f6e', borderColor: '#0e9f6e' },
  filterChipTxt:      { fontSize: 12, fontWeight: '700', color: '#64748b' },
  filterChipTxtActive:{ color: '#fff' },

  routeCard:    { backgroundColor: '#f0fdf4', marginHorizontal: 16, marginTop: 10, borderRadius: 12, padding: 12, borderWidth: 1, borderColor: '#dcfce7' },
  routeCardRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  routeCardTxt: { fontSize: 14, fontWeight: '700', color: '#166534' },

  footer:    { flexDirection: 'row', gap: 10, paddingHorizontal: 16, paddingTop: 12, borderTopWidth: 1, borderTopColor: '#e5e7eb' },
  resetBtn:    { paddingHorizontal: 20, paddingVertical: 14, borderRadius: 14, borderWidth: 1.5, borderColor: '#e5e7eb', justifyContent: 'center' },
  resetBtnTxt: { fontSize: 14, fontWeight: '700', color: '#64748b' },
  calcBtn:     { flex: 1, backgroundColor: '#0e9f6e', borderRadius: 14, justifyContent: 'center', alignItems: 'center', paddingVertical: 14 },
  calcBtnTxt:  { color: '#fff', fontWeight: '800', fontSize: 14 },
  myLocationBtn: { position: 'absolute', top: 16, right: 16, width: 44, height: 44, borderRadius: 22, backgroundColor: '#fff', justifyContent: 'center', alignItems: 'center', shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.2, shadowRadius: 6, elevation: 5 },
  satelliteBtn:  { position: 'absolute', top: 68, right: 16, width: 44, height: 44, borderRadius: 22, backgroundColor: '#fff', justifyContent: 'center', alignItems: 'center', shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.2, shadowRadius: 6, elevation: 5 },
  satelliteBtnActive: { backgroundColor: '#0e9f6e' },
  recenterBtn: { position: 'absolute', top: 120, right: 16, width: 44, height: 44, borderRadius: 22, backgroundColor: '#fff', justifyContent: 'center', alignItems: 'center', shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.2, shadowRadius: 6, elevation: 5 },

  pinModalBackdrop: { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  pinCard:          { backgroundColor: '#fff', borderTopLeftRadius: 24, borderTopRightRadius: 24, overflow: 'hidden' },
  pinCardHandle:    { width: 36, height: 4, borderRadius: 2, backgroundColor: '#e2e8f0', alignSelf: 'center', marginTop: 10, marginBottom: 2 },
  pinCardImg:         { width: '100%', height: 160 },
  pinCardImgFallback: { width: '100%', height: 160, justifyContent: 'center', alignItems: 'center' },
  pinCardBody: { padding: 16, paddingBottom: 24 },
  pinCardName: { fontSize: 18, fontWeight: '800', color: '#1e293b', marginBottom: 6 },
  pinCardMetaRow: { flexDirection: 'row', alignItems: 'center', gap: 4, marginBottom: 8 },
  pinCardMetaTxt: { fontSize: 12, color: '#94a3b8', fontWeight: '500' },
  pinCardDesc: { fontSize: 13, color: '#64748b', lineHeight: 19, marginBottom: 14 },
  pinCardActions: { flexDirection: 'row', gap: 8 },
  pinCardBtn: { paddingVertical: 13, borderRadius: 14, alignItems: 'center', paddingHorizontal: 16 },
  pinCardBtnTxt: { color: '#fff', fontWeight: '800', fontSize: 14 },
});