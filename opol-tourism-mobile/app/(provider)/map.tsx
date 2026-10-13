import React, {
  useEffect, useState, useRef, useCallback, forwardRef,
  useImperativeHandle, useMemo, memo,
} from 'react';
import {
  View, Text, StyleSheet, ActivityIndicator, TouchableOpacity,
  ScrollView, Linking, TextInput, FlatList, Animated,
  Dimensions, Alert, Modal,
} from 'react-native';
import { Image } from 'expo-image';
import { WebView } from 'react-native-webview';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useLocalSearchParams } from 'expo-router';
import * as Location from 'expo-location';
// FIX: this file lives at app/(provider)/map.tsx — 2 folders up reaches
// the project root, where the confirmed real location is root/src/... (per
// ProviderLayout's own working import of '../../src/constants/theme').
// Previously missing the 'src' segment, which caused "Unable to resolve"
// bundling errors.
import { spotsApi, productsApi, servicesApi, BASE_URL } from '../../src/services/api';
import { getMapboxToken } from '../../src/services/routeMapShared';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../src/constants/theme';

// Provider accent (coral) — replaces the theme's default primary on this screen.
const PRIMARY = '#e85d4f';

const { width: SW, height: SH } = Dimensions.get('window');

const PIN_CFG = {
  spot:    { color: PRIMARY, icon: '🏖️', label: 'Attractions'    },
  service: { color: '#f59e0b',      icon: '🛎️', label: 'Services' },
  product: { color: COLORS.success, icon: '🛍️', label: 'Products' },
} as const;

type PinType = keyof typeof PIN_CFG;

interface MapItem {
  id: string; name: string; type: PinType;
  barangay?: string; latitude?: number; longitude?: number;
  image_url?: string; description?: string;
  category?: { name: string }; price?: number;
  entrance_fee?: number; contact_phone?: string;
}

// Headers required so ngrok free-tier tunnels don't return their
// HTML "you are about to visit..." interstitial instead of the
// actual image bytes. Harmless / ignored on non-ngrok hosts.
const IMAGE_FETCH_HEADERS = { 'ngrok-skip-browser-warning': 'true' };

// Normalize image URL to always match current BASE_URL host
const normalizeUrl = (url: string | null | undefined): string | null => {
  if (!url) return null;
  if (url.startsWith('http')) {
    const apiHost = BASE_URL.replace(/\/api.*$/, '');
    return url.replace(/^https?:\/\/[^/]+/, apiHost);
  }
  return `${BASE_URL.replace(/\/api.*$/, '')}/storage/${url}`;
};

// Fetch an image with the ngrok bypass header and convert it to a
// base64 data URI. This is required for map pins specifically,
// because CSS `background-image: url(...)` inside the WebView has
// no way to attach custom headers — a plain <img>/CSS request to an
// ngrok URL would otherwise hit the warning interstitial instead of
// the real image. expo-image (used elsewhere) can send headers
// directly, so this conversion is only needed for the WebView pins.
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

// Kept for the life of the app so coming back to the map does not download
// and re-encode every pin photo (or ask for the Mapbox token) again.
const imageDataUriCache = new Map<string, string>();
let cachedMapboxToken = '';

function extractList(result: PromiseSettledResult<any>): any[] {
  if (result.status !== 'fulfilled') return [];
  const data = result.value?.data;
  if (Array.isArray(data)) return data;
  if (Array.isArray(data?.data)) return data.data;
  return [];
}

// NOTE: the page is built ONCE (token + the list of pins) and then kept up to date by
// messages — the user's location, the pin photos, filters and routes are all PUSHED into
// it. Baking any of those into this HTML would make React Native treat every GPS fix or
// finished photo as a brand-new page and reload the whole map (wiping the route, filters
// and zoom). See TransportRoutePickerModal for the same pattern.
function generateMapHtml(
  token: string,
  pins: any[],
) {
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
    .custom-marker {
      width: 44px; height: 44px; border-radius: 22px;
      display: flex; align-items: center; justify-content: center;
      font-size: 18px; border: 2.5px solid #fff; cursor: pointer;
      box-shadow: 0 2px 10px rgba(0,0,0,0.35);
      transition: transform 0.15s ease;
      overflow: hidden;
      background-size: cover;
      background-position: center;
    }
    .custom-marker:active { transform: scale(0.92); }
    .custom-marker .pin-emoji {
      font-size: 20px;
      line-height: 1;
    }
    .custom-marker .pin-type-dot {
      position: absolute;
      bottom: 0; right: 0;
      width: 14px; height: 14px; border-radius: 7px;
      border: 1.5px solid #fff;
      display: flex; align-items: center; justify-content: center;
      font-size: 8px;
    }
    .user-dot {
      width: 18px; height: 18px; border-radius: 9px;
      background: #3b82f6; border: 3px solid #fff;
      box-shadow: 0 0 0 4px rgba(59,130,246,0.3);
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
      center: [124.565, 8.51],
      zoom: 13,
    });

    map.addControl(new mapboxgl.NavigationControl(), 'bottom-right');

    let pinsData = ${JSON.stringify(pins)};
    let allMarkers = [];
    let currentRouteLayer = null;
    let currentRouteGeometry = null;
    let startMarker = null;
    let visibleTypes = { spot: true, service: true, product: true };
    let lastRoute = null;
    let photos = {};            // 'id|type' -> data-URI, pushed in after the page has loaded
    let userMarker = null;
    let didFlyToUser = false;

    function sendToRN(obj) {
      window.ReactNativeWebView.postMessage(JSON.stringify(obj));
    }

    function createMarkerEl(color, icon, imageUrl) {
      const el = document.createElement('div');
      el.className = 'custom-marker';
      el.style.borderColor = color;

      if (imageUrl) {
        el.style.backgroundImage = 'url(' + imageUrl + ')';
        el.style.backgroundColor = color;
      } else {
        el.style.backgroundColor = color;
        const emoji = document.createElement('span');
        emoji.className = 'pin-emoji';
        emoji.textContent = icon;
        el.appendChild(emoji);
      }

      return el;
    }

    let filteredIds = null;

    function shouldShow(pin) {
      if (!visibleTypes[pin.type]) return false;
      if (filteredIds !== null && !filteredIds.has(pin.id + '|' + pin.type)) return false;
      return true;
    }

    function addMarkers() {
      allMarkers.forEach(m => m.remove());
      allMarkers = [];
      pinsData.forEach(pin => {
        const el = createMarkerEl(pin.color, pin.icon, photos[pin.id + '|' + pin.type] || pin.image_url);
        el.addEventListener('click', () => {
          sendToRN({ id: pin.id, type: pin.type });
        });
        el.style.display = shouldShow(pin) ? 'flex' : 'none';
        const marker = new mapboxgl.Marker({ element: el })
          .setLngLat([pin.lng, pin.lat])
          .addTo(map);
        allMarkers.push(marker);
      });
    }

    function applyVisibility() {
      allMarkers.forEach((marker, idx) => {
        const pin = pinsData[idx];
        if (!pin) return;
        marker.getElement().style.display = shouldShow(pin) ? 'flex' : 'none';
      });
    }

    function updateMarkerVisibility(newVisibleTypes) {
      visibleTypes = newVisibleTypes;
      applyVisibility();
    }

    function updateFilteredIds(ids) {
      filteredIds = ids ? new Set(ids) : null;
      applyVisibility();
    }

    // Photos arrive AFTER the map is up, a few at a time (never baked into the page).
    function applyPhotos(images) {
      Object.assign(photos, images);
      pinsData.forEach((pin, idx) => {
        const url = images[pin.id + '|' + pin.type];
        const marker = allMarkers[idx];
        if (!url || !marker) return;
        const el = marker.getElement();
        el.style.backgroundImage = 'url(' + url + ')';
        el.style.backgroundColor = pin.color;
        const emoji = el.querySelector('.pin-emoji');
        if (emoji) emoji.remove();
      });
    }

    // The blue "you are here" dot. Moved if it already exists; the map only flies to
    // the user the FIRST time, so a later GPS update never yanks the view away.
    function showUser(lat, lng) {
      if (!userMarker) {
        const userEl = document.createElement('div');
        userEl.className = 'user-dot';
        userMarker = new mapboxgl.Marker({ element: userEl }).setLngLat([lng, lat]).addTo(map);
      } else {
        userMarker.setLngLat([lng, lat]);
      }
      if (!didFlyToUser) {
        didFlyToUser = true;
        map.flyTo({ center: [lng, lat], zoom: 14, duration: 1000 });
      }
    }

    function addRouteToMap(geometry, mode) {
      // A route that comes back while the map style is still (re)loading would throw
      // "Style is not done loading" — wait for the style, then draw it.
      if (!map.isStyleLoaded()) {
        map.once('style.load', () => addRouteToMap(geometry, mode));
        return;
      }
      if (map.getLayer('route')) map.removeLayer('route');
      if (map.getSource('route')) map.removeSource('route');
      map.addSource('route', { type: 'geojson', data: geometry });
      map.addLayer({
        id: 'route',
        type: 'line',
        source: 'route',
        layout: { 'line-join': 'round', 'line-cap': 'round' },
        paint: {
          'line-color': mode === 'driving' ? '#4a90e2' : mode === 'walking' ? '#2ecc71' : '#f39c12',
          'line-width': 5,
          'line-opacity': 0.8,
        },
      });
    }

    function setMapStyle(style) {
      map.setStyle(style);
      map.once('style.load', () => {
        addMarkers();
        if (currentRouteGeometry && lastRoute) {
          addRouteToMap(currentRouteGeometry, lastRoute.mode);
        }
        if (startMarker) startMarker.addTo(map);
      });
    }

    async function drawRoute(startLng, startLat, endLng, endLat, mode) {
      lastRoute = { startLng, startLat, endLng, endLat, mode };

      if (map.getLayer('route')) map.removeLayer('route');
      if (map.getSource('route')) map.removeSource('route');
      currentRouteLayer = null;
      currentRouteGeometry = null;

      const url = 'https://api.mapbox.com/directions/v5/mapbox/' + mode + '/' +
        startLng + ',' + startLat + ';' + endLng + ',' + endLat +
        '?geometries=geojson&access_token=${token}';
      try {
        const response = await fetch(url);
        const data = await response.json();
        if (!data.routes || data.routes.length === 0) throw new Error('No route');
        const route = data.routes[0];
        const geometry = route.geometry;

        currentRouteGeometry = geometry;
        currentRouteLayer = route;
        addRouteToMap(geometry, mode);

        const coords = geometry.coordinates;
        const bounds = coords.reduce(
          (b, c) => b.extend(c),
          new mapboxgl.LngLatBounds(coords[0], coords[0])
        );
        map.fitBounds(bounds, { padding: 80 });
        sendToRN({ type: 'routeInfo', distance: route.distance, duration: route.duration, mode: mode });
      } catch (err) {
        sendToRN({ type: 'routeError' });
      }
    }

    function setStartMarker(lng, lat, isGps) {
      if (startMarker) startMarker.remove();
      const el = document.createElement('div');
      el.style.cssText = 'width:20px;height:20px;background:' +
        (isGps ? '#4a90e2' : '#f39c12') +
        ';border-radius:50%;border:3px solid white;box-shadow:0 0 0 4px rgba(0,0,0,0.2);';
      startMarker = new mapboxgl.Marker({ element: el }).setLngLat([lng, lat]).addTo(map);
    }

    function handleRNMessage(event) {
      let data;
      try {
        data = typeof event.data === 'string' ? JSON.parse(event.data) : event.data;
      } catch (e) { return; }

      if (data.type === 'updateFilteredIds') {
        updateFilteredIds(data.ids);
      } else if (data.type === 'updatePinImages') {
        applyPhotos(data.images || {});
      } else if (data.type === 'showUserLocation') {
        if (data.lat && data.lng) showUser(data.lat, data.lng);
      } else if (data.type === 'toggleStyle') {
        const newStyle = data.isSatellite
          ? 'mapbox://styles/mapbox/satellite-streets-v12'
          : 'mapbox://styles/mapbox/streets-v12';
        setMapStyle(newStyle);
      } else if (data.type === 'updateVisibility') {
        updateMarkerVisibility(data.visibleTypes);
      } else if (data.type === 'fitAll') {
        // Zoom out just enough to show every pin that is currently visible — a pin far
        // from the town (e.g. 20 km away) is otherwise off-screen and looks "missing".
        const vis = pinsData.filter(shouldShow);
        if (vis.length > 0) {
          const b = vis.reduce((bb, p) => bb.extend([p.lng, p.lat]), new mapboxgl.LngLatBounds([vis[0].lng, vis[0].lat], [vis[0].lng, vis[0].lat]));
          map.fitBounds(b, { padding: 70, maxZoom: 16, duration: 800 });
        }
      } else if (data.type === 'centerToUser') {
        if (data.lat && data.lng) map.flyTo({ center: [data.lng, data.lat], zoom: 15, duration: 800 });
      } else if (data.type === 'routeFromUser') {
        if (data.userLat && data.userLng && data.destLat && data.destLng) {
          setStartMarker(data.userLng, data.userLat, true);
          // FIX: the 5th argument (destination LATITUDE) was data.destLng — the longitude was
          // sent twice, so every "get directions" asked Mapbox for a route to latitude ~124
          // (which doesn't exist) and always failed.
          drawRoute(data.userLng, data.userLat, data.destLng, data.destLat, data.mode);
        }
      } else if (data.type === 'recalculateRoute') {
        if (lastRoute) {
          setStartMarker(lastRoute.startLng, lastRoute.startLat, true);
          drawRoute(lastRoute.startLng, lastRoute.startLat, lastRoute.endLng, lastRoute.endLat, data.mode);
        }
      } else if (data.type === 'clearRoute') {
        if (map.getLayer('route')) map.removeLayer('route');
        if (map.getSource('route')) map.removeSource('route');
        if (startMarker) { startMarker.remove(); startMarker = null; }
        currentRouteLayer = null;
        currentRouteGeometry = null;
        lastRoute = null;
        sendToRN({ type: 'routeCleared' });
      }
    }
    window.addEventListener('message', handleRNMessage);
    document.addEventListener('message', handleRNMessage);

    map.on('load', () => {
      addMarkers();
      // Tells the app the page is ready to receive messages — anything it wanted to
      // send earlier (user location, photos, filters, a route) is replayed now.
      sendToRN({ type: 'mapReady' });
    });
  </script>
</body>
</html>
  `;
}

// ─────────────────────────────────────────────────────────────
// MapboxWebView
// ─────────────────────────────────────────────────────────────
const MapboxWebView = forwardRef(({
  items,
  onPin,
  userLat,
  userLng,
  token,
  onRouteReady,
}: {
  items: MapItem[];
  onPin: (item: MapItem) => void;
  userLat?: number;
  userLng?: number;
  token: string;
  onRouteReady?: (info: { distance: number; duration: number; mode: string } | null) => void;
}, ref) => {
  const webRef = useRef<any>(null);
  const itemsRef = useRef(items);
  useEffect(() => { itemsRef.current = items; }, [items]);

  // ── Keeping the page in sync WITHOUT ever reloading it ──────────────
  // `desired` is what the page SHOULD be showing. Every change updates it and, if the page
  // is ready, is sent straight away; if the page isn't ready yet (still loading, or it
  // reloaded) nothing is lost — the page says 'mapReady' and everything is replayed.
  const readyRef = useRef(false);
  const desired = useRef<{
    user?: { lat: number; lng: number };
    images?: Record<string, string>;
    visibleTypes?: { spot: boolean; service: boolean; product: boolean };
    filteredIds?: string[] | null;
    satellite?: boolean;
    route?: { userLat: number; userLng: number; destLat: number; destLng: number; mode: string } | null;
  }>({});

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

  const send = useCallback((obj: object) => { if (readyRef.current) inject(obj); }, [inject]);

  // Photos go over a few at a time — one giant message can stall the page.
  const sendImages = useCallback((images: Record<string, string>) => {
    const entries = Object.entries(images);
    for (let i = 0; i < entries.length; i += 4) {
      inject({ type: 'updatePinImages', images: Object.fromEntries(entries.slice(i, i + 4)) });
    }
  }, [inject]);

  const replay = useCallback(() => {
    const d = desired.current;
    if (d.satellite) inject({ type: 'toggleStyle', isSatellite: true });
    if (d.visibleTypes) inject({ type: 'updateVisibility', visibleTypes: d.visibleTypes });
    if (d.filteredIds !== undefined) inject({ type: 'updateFilteredIds', ids: d.filteredIds });
    if (d.images) sendImages(d.images);
    if (d.user) inject({ type: 'showUserLocation', lat: d.user.lat, lng: d.user.lng });
    if (d.route) inject({ type: 'routeFromUser', ...d.route });
  }, [inject, sendImages]);

  useImperativeHandle(ref, () => ({
    requestRoute: (uLat: number, uLng: number, dLat: number, dLng: number, mode: string) => {
      const route = { userLat: uLat, userLng: uLng, destLat: dLat, destLng: dLng, mode };
      desired.current.route = route;
      send({ type: 'routeFromUser', ...route });
    },
    clearRoute: () => { desired.current.route = null; send({ type: 'clearRoute' }); },
    fitAll: () => send({ type: 'fitAll' }),
    centerToUser: (lat: number, lng: number) => send({ type: 'centerToUser', lat, lng }),
    toggleSatellite: (isSatellite: boolean) => {
      desired.current.satellite = isSatellite;
      send({ type: 'toggleStyle', isSatellite });
    },
    updateVisibleTypes: (vt: { spot: boolean; service: boolean; product: boolean }) => {
      desired.current.visibleTypes = vt;
      send({ type: 'updateVisibility', visibleTypes: vt });
    },
    updateFilteredIds: (ids: string[] | null) => {
      desired.current.filteredIds = ids;
      send({ type: 'updateFilteredIds', ids });
    },
  }));

  // GPS arrived / moved -> push the dot into the page (the page is NOT rebuilt).
  useEffect(() => {
    if (!userLat || !userLng) return;
    desired.current.user = { lat: userLat, lng: userLng };
    send({ type: 'showUserLocation', lat: userLat, lng: userLng });
  }, [userLat, userLng, send]);

  // Pin photos: already-known ones go in straight away; the rest download four at
  // a time and each is pushed into the page the moment it arrives.
  useEffect(() => {
    const byUrl = new Map<string, string[]>();
    const known: Record<string, string> = {};
    items.forEach((i) => {
      if (!i.image_url || !i.latitude || !i.longitude) return;
      const key = `${i.id}|${i.type}`;
      const cached = imageDataUriCache.get(i.image_url);
      if (cached) { known[key] = cached; return; }
      const list = byUrl.get(i.image_url) ?? [];
      list.push(key);
      byUrl.set(i.image_url, list);
    });

    if (Object.keys(known).length > 0) {
      desired.current.images = { ...(desired.current.images ?? {}), ...known };
      if (readyRef.current) sendImages(known);
    }
    if (byUrl.size === 0) return;

    let cancelled = false;
    const queue = Array.from(byUrl.keys());

    const worker = async () => {
      while (queue.length && !cancelled) {
        const url = queue.shift()!;
        const dataUri = await fetchImageAsDataUri(url);
        if (cancelled) return;
        if (!dataUri) continue;
        imageDataUriCache.set(url, dataUri);
        const batch: Record<string, string> = {};
        (byUrl.get(url) ?? []).forEach((k) => { batch[k] = dataUri; });
        // Remembered so a page reload can replay it; sent now if the page is up.
        desired.current.images = { ...(desired.current.images ?? {}), ...batch };
        if (readyRef.current) inject({ type: 'updatePinImages', images: batch });
      }
    };
    Promise.all([worker(), worker(), worker(), worker()]);

    return () => { cancelled = true; };
  }, [items, sendImages, inject]);

  // The pins baked into the page: position/colour/icon only. NO photos and NO user
  // location in here — those are pushed above, so this only changes if the list itself does.
  const pins = useMemo(() =>
    items
      .filter(i => i.latitude && i.longitude)
      .map(i => ({
        id: i.id, type: i.type, name: i.name,
        lat: i.latitude, lng: i.longitude,
        color: PIN_CFG[i.type].color, icon: PIN_CFG[i.type].icon,
        image_url: null,
      })),
  [items]);

  const html = useMemo(() => generateMapHtml(token, pins), [token, pins]);

  const handleMessage = useCallback((event: any) => {
    try {
      const data = JSON.parse(event.nativeEvent.data);
      if (data.id && data.type) {
        const found = itemsRef.current.find(
          i => String(i.id) === String(data.id) && i.type === data.type
        );
        if (found) onPin(found);
      } else if (data.type === 'routeInfo') {
        onRouteReady?.({ distance: data.distance, duration: data.duration, mode: data.mode });
      } else if (data.type === 'mapReady') {
        readyRef.current = true;
        replay();
      } else if (data.type === 'routeError') {
        onRouteReady?.(null);
      } else if (data.type === 'routeCleared') {
        onRouteReady?.(null);
      }
    } catch (e) {}
  }, [onPin, onRouteReady, replay]);

  return (
    <View style={{ flex: 1 }}>
      <WebView
        ref={webRef}
        source={{ html }}
        style={{ flex: 1 }}
        onMessage={handleMessage}
        onLoadStart={() => { readyRef.current = false; }}
        javaScriptEnabled
        domStorageEnabled
        startInLoadingState
        renderLoading={() => (
          <View style={[StyleSheet.absoluteFillObject, { justifyContent: 'center', alignItems: 'center', backgroundColor: '#dde8d0' }]}>
            <ActivityIndicator size="large" color={PRIMARY} />
            <Text style={{ marginTop: 8, color: COLORS.textMuted, fontSize: 13 }}>Loading map…</Text>
          </View>
        )}
      />
    </View>
  );
});

// ─────────────────────────────────────────────────────────────
// Service / product details — shown INSIDE the pin popup, laid out the way a tourist
// sees them (photos, rating, price, availability, About, Details, reviews). There is no
// separate provider-side detail screen for these, so the popup carries everything.
// ─────────────────────────────────────────────────────────────
const peso = (n: any) => `₱${Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const nameOf = (v: any): string | null => (v && typeof v === 'object' ? (v.name ?? null) : (v ?? null));

// Transport is priced by distance (base fare + per km); everything else by price / unit.
function priceText(it: any): string | null {
  const unit = it.unit ? ` / ${it.unit}` : '';
  if (it.base_fare != null || it.price_per_km != null) {
    const parts: string[] = [];
    if (Number(it.base_fare) > 0)    parts.push(`${peso(it.base_fare)} base`);
    if (Number(it.price_per_km) > 0) parts.push(`${peso(it.price_per_km)}/km`);
    return parts.length ? parts.join(' + ') : null;
  }
  if (Number(it.price_min) > 0 || Number(it.price_max) > 0) {
    return `${peso(it.price_min ?? 0)}${it.price_max ? ` – ${peso(it.price_max)}` : ''}${unit}`;
  }
  if (Number(it.price) > 0) return `${peso(it.price)}${unit}`;
  return null;
}

// Where a product can be bought — `location` text and/or a `locations` list.
function locationsOf(it: any): string[] {
  const out: string[] = [];
  if (typeof it.location === 'string' && it.location.trim()) out.push(it.location.trim());
  let loc = it.locations;
  if (typeof loc === 'string') { try { loc = JSON.parse(loc); } catch { loc = null; } }
  if (Array.isArray(loc)) {
    loc.forEach((l: any) => { const t = typeof l === 'string' ? l : (l?.name ?? l?.address ?? l?.label ?? null); if (t) out.push(String(t)); });
  }
  return Array.from(new Set(out));
}

function StarRow({ rating, size = 12 }: { rating: number; size?: number }) {
  return (
    <View style={{ flexDirection: 'row', gap: 1 }}>
      {[1, 2, 3, 4, 5].map(i => (
        <Ionicons key={i} name={i <= Math.round(rating) ? 'star' : 'star-outline'} size={size} color="#fbbf24" />
      ))}
    </View>
  );
}

function ItemDetailsSheet({ item, onClose, onDirections }: {
  item: MapItem; onClose: () => void; onDirections: (i: MapItem) => void;
}) {
  const isService = item.type === 'service';
  const cfg = PIN_CFG[item.type];
  const [full, setFull]       = useState<any>(item);
  const [imgIdx, setImgIdx]   = useState(0);
  const [reviews, setReviews] = useState<any[]>([]);
  const [rvMeta, setRvMeta]   = useState<{ avg: number | null; count: number }>({ avg: null, count: 0 });
  const [rvPage, setRvPage]   = useState(1);
  const [rvMore, setRvMore]   = useState(false);
  const [rvLoading, setRvLoading]           = useState(false);
  const [rvLoadingMore, setRvLoadingMore]   = useState(false);

  // The list already carries most fields; ask for the full record as well (extra photos,
  // e-mail…). If that fails the details still show, just from what the list had.
  useEffect(() => {
    let alive = true;
    setFull(item); setImgIdx(0);
    (async () => {
      try {
        const res: any = isService ? await servicesApi.show(item.id) : await productsApi.show(item.id);
        const body = res?.data?.data ?? res?.data;
        if (alive && body && typeof body === 'object') setFull({ ...item, ...body, type: item.type });
      } catch {}
    })();
    return () => { alive = false; };
  }, [item.id, item.type]);

  // Reviews exist for services only (the same paginated list the tourist sees).
  const loadReviews = useCallback(async (page: number) => {
    if (!isService) return;
    if (page === 1) setRvLoading(true); else setRvLoadingMore(true);
    try {
      const res: any = await servicesApi.reviews(item.id, page);
      const body = res?.data ?? {};
      const rows = body.data ?? [];
      setReviews(prev => (page === 1 ? rows : [...prev, ...rows]));
      setRvMeta({ avg: body.average_rating ?? null, count: body.review_count ?? rows.length });
      const cur = body.meta?.current_page ?? page;
      setRvPage(cur); setRvMore(cur < (body.meta?.last_page ?? cur));
    } catch { if (page === 1) setReviews([]); }
    finally { setRvLoading(false); setRvLoadingMore(false); }
  }, [item.id, isService]);
  useEffect(() => { setReviews([]); setRvMore(false); loadReviews(1); }, [loadReviews]);

  // Photos: the main one first, then the gallery, without repeats.
  const gallery: string[] = [];
  const addImg = (u: any) => {
    const n = normalizeUrl(typeof u === 'string' ? u : (u?.url ?? u?.image_url));
    if (n && !gallery.includes(n)) gallery.push(n);
  };
  addImg(full.image_url);
  (Array.isArray(full.images) ? full.images : []).forEach(addImg);

  const category   = nameOf(full.category);
  const barangay   = nameOf(full.barangay);
  const isActive   = full.is_active !== false && full.is_active !== 0;
  const avg        = Number(rvMeta.avg ?? full.average_rating ?? 0);
  const count      = isService && !rvLoading ? rvMeta.count : Number(full.review_count ?? 0);
  const price      = priceText(full);
  const stock      = full.stock_quantity ?? full.stock ?? null;
  const where      = item.type === 'product' ? locationsOf(full) : [];
  const phone      = full.contact_phone;
  const vehicle    = full.vehicle_type ? String(full.vehicle_type).replace(/^\w/, (c: string) => c.toUpperCase()) : null;

  const rows = [
    { icon: 'pricetag-outline', label: 'Price',        value: price },
    { icon: 'grid-outline',     label: 'Category',     value: category },
    { icon: 'resize-outline',   label: 'Unit',         value: full.unit },
    { icon: 'cube-outline',     label: 'In stock',     value: item.type === 'product' && stock != null ? `${stock}${full.unit ? ` ${full.unit}` : ''}` : null },
    { icon: 'people-outline',   label: 'Capacity',     value: full.max_passengers ? `Up to ${full.max_passengers} passengers` : null },
    { icon: 'car-outline',      label: 'Vehicle',      value: vehicle },
    { icon: 'location-outline', label: 'Location',     value: barangay ? `${barangay}, Opol` : null },
    { icon: 'storefront-outline', label: 'Available at', value: where.length ? where.join('\n') : null },
    { icon: 'person-outline',   label: 'Contact',      value: full.contact_person },
    { icon: 'call-outline',     label: 'Phone',        value: phone },
    { icon: 'mail-outline',     label: 'Email',        value: full.contact_email },
  ].filter(r => r.value);

  return (
    <View style={d.sheet}>
      <View style={s.popupHandle} />
      <ScrollView style={d.scroll} nestedScrollEnabled showsVerticalScrollIndicator={false} contentContainerStyle={{ paddingBottom: 12 }}>
        {/* ── Photos ── */}
        <View>
          {gallery.length > 0 ? (
            <ScrollView
              horizontal pagingEnabled nestedScrollEnabled directionalLockEnabled showsHorizontalScrollIndicator={false}
              onMomentumScrollEnd={e => setImgIdx(Math.round(e.nativeEvent.contentOffset.x / SW))}
            >
              {gallery.map(uri => (
                <Image key={uri} source={{ uri, headers: IMAGE_FETCH_HEADERS }} style={d.heroImg} contentFit="cover" />
              ))}
            </ScrollView>
          ) : (
            <LinearGradient colors={COLORS.gradient} style={[d.heroImg, { justifyContent: 'center', alignItems: 'center' }]}>
              <Text style={{ fontSize: 48 }}>{cfg.icon}</Text>
            </LinearGradient>
          )}
          <View style={[s.popupTypeBadgeFloat, { backgroundColor: cfg.color }]}>
            <Text style={s.popupTypeBadgeFloatTxt}>{cfg.icon} {cfg.label}</Text>
          </View>
          <TouchableOpacity style={d.closeBtn} onPress={onClose} hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}>
            <Ionicons name="close" size={18} color="#fff" />
          </TouchableOpacity>
          {gallery.length > 1 ? (
            <View style={d.imgCount}><Text style={d.imgCountTxt}>{imgIdx + 1} / {gallery.length}</Text></View>
          ) : null}
        </View>

        <View style={d.body}>
          <Text style={s.popupName}>{full.name}</Text>

          {/* ── Rating · price · category · availability ── */}
          <ScrollView horizontal nestedScrollEnabled directionalLockEnabled showsHorizontalScrollIndicator={false} contentContainerStyle={d.pillRow}>
            {avg > 0 ? (
              <View style={[d.pill, { backgroundColor: '#fbbf2418' }]}>
                <Ionicons name="star" size={12} color="#fbbf24" />
                <Text style={[d.pillTxt, { color: '#92660a' }]}>{avg.toFixed(1)} ({count})</Text>
              </View>
            ) : null}
            {price ? (
              <View style={[d.pill, { backgroundColor: PRIMARY + '15' }]}>
                <Ionicons name="pricetag-outline" size={12} color={PRIMARY} />
                <Text style={[d.pillTxt, { color: PRIMARY }]}>{price}</Text>
              </View>
            ) : null}
            {category ? (
              <View style={[d.pill, { backgroundColor: '#e0f2fe' }]}>
                <Ionicons name="grid-outline" size={12} color="#0284c7" />
                <Text style={[d.pillTxt, { color: '#0284c7' }]}>{category}</Text>
              </View>
            ) : null}
            <View style={[d.pill, { backgroundColor: isActive ? COLORS.success + '15' : '#ef444418' }]}>
              <Ionicons name="checkmark-circle-outline" size={12} color={isActive ? COLORS.success : '#ef4444'} />
              <Text style={[d.pillTxt, { color: isActive ? COLORS.success : '#ef4444' }]}>{isActive ? 'Available' : 'Currently Unavailable'}</Text>
            </View>
          </ScrollView>

          {!isActive && full.available_until ? (
            <View style={d.unavail}>
              <Ionicons name="time-outline" size={14} color={PRIMARY} />
              <Text style={d.unavailTxt}>
                Available again on {new Date(full.available_until).toLocaleDateString('en-PH', { month: 'long', day: 'numeric', year: 'numeric' })}
              </Text>
            </View>
          ) : null}

          {/* ── Actions: no "View Details" — everything is on this panel ── */}
          <View style={s.popupActions}>
            {item.latitude && item.longitude ? (
              <TouchableOpacity style={s.actionBtnOutline} onPress={() => onDirections(item)} activeOpacity={0.8}>
                <Ionicons name="navigate-outline" size={16} color={PRIMARY} />
                <Text style={s.actionBtnOutlineTxt}>Directions</Text>
              </TouchableOpacity>
            ) : null}
            {phone ? (
              <TouchableOpacity style={[s.actionBtnOutline, { borderColor: COLORS.success + '60' }]} onPress={() => Linking.openURL(`tel:${phone}`)} activeOpacity={0.8}>
                <Ionicons name="call-outline" size={16} color={COLORS.success} />
                <Text style={[s.actionBtnOutlineTxt, { color: COLORS.success }]}>Call</Text>
              </TouchableOpacity>
            ) : null}
          </View>

          {/* ── About ── */}
          {full.description ? (
            <View style={d.section}>
              <Text style={d.sectionTitle}>About this {isService ? 'Service' : 'Product'}</Text>
              <Text style={d.description}>{full.description}</Text>
            </View>
          ) : null}

          {/* ── Details ── */}
          {rows.length > 0 ? (
            <View style={d.detailCard}>
              <Text style={d.detailCardTitle}>📋 Details</Text>
              {rows.map(r => (
                <View key={r.label} style={d.detailRow}>
                  <View style={d.detailIcon}><Ionicons name={r.icon as any} size={15} color={PRIMARY} /></View>
                  <View style={{ flex: 1 }}>
                    <Text style={d.detailLabel}>{r.label}</Text>
                    <Text style={d.detailValue}>{r.value}</Text>
                  </View>
                </View>
              ))}
            </View>
          ) : null}

          {/* ── Reviews (services) ── */}
          {isService ? (
            <View style={d.section}>
              <View style={d.reviewsHead}>
                <Text style={d.sectionTitle}>⭐ Reviews</Text>
                {count > 0 ? (
                  <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
                    <StarRow rating={avg} size={13} />
                    <Text style={d.reviewsSummary}>{avg.toFixed(1)} · {count} review{count !== 1 ? 's' : ''}</Text>
                  </View>
                ) : null}
              </View>
              {rvLoading ? (
                <ActivityIndicator size="small" color={PRIMARY} style={{ marginVertical: 18 }} />
              ) : reviews.length === 0 ? (
                <View style={d.reviewsEmpty}>
                  <Ionicons name="chatbubble-ellipses-outline" size={24} color={COLORS.textMuted} />
                  <Text style={d.reviewsEmptyTxt}>No reviews yet</Text>
                </View>
              ) : (
                <View style={{ gap: 10 }}>
                  {reviews.map((r: any) => (
                    <View key={r.id} style={d.reviewCard}>
                      <View style={d.reviewHead}>
                        <Text style={d.reviewName} numberOfLines={1}>
                          {r.is_anonymous ? (r.anonymous_name ?? 'Anonymous Traveler') : (r.tourist_name ?? 'Tourist')}
                        </Text>
                        {r.created_at ? (
                          <Text style={d.reviewDate}>
                            {new Date(r.created_at).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })}
                          </Text>
                        ) : null}
                      </View>
                      <StarRow rating={r.rating ?? 0} />
                      {r.comment ? <Text style={d.reviewComment}>{r.comment}</Text> : null}
                    </View>
                  ))}
                  {rvMore ? (
                    <TouchableOpacity style={d.moreBtn} onPress={() => { if (!rvLoadingMore) loadReviews(rvPage + 1); }} disabled={rvLoadingMore} activeOpacity={0.8}>
                      {rvLoadingMore ? <ActivityIndicator size="small" color={PRIMARY} /> : <Text style={d.moreBtnTxt}>Show more reviews</Text>}
                    </TouchableOpacity>
                  ) : null}
                </View>
              )}
            </View>
          ) : null}
        </View>
      </ScrollView>
    </View>
  );
}

const d = StyleSheet.create({
  sheet:       { },
  scroll:      { maxHeight: SH * 0.88 },
  heroImg:     { width: SW, height: 200, backgroundColor: '#f1f5f9' },
  closeBtn:    { position: 'absolute', top: 26, right: 12, width: 30, height: 30, borderRadius: 15, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'center', alignItems: 'center' },
  imgCount:    { position: 'absolute', bottom: 10, right: 12, backgroundColor: 'rgba(0,0,0,0.5)', borderRadius: 10, paddingHorizontal: 8, paddingVertical: 3 },
  imgCountTxt: { color: '#fff', fontSize: 11, fontWeight: '700' },
  body:        { paddingHorizontal: 16, paddingTop: 14, paddingBottom: 28 },
  pillRow:     { gap: 8, paddingBottom: 12 },
  pill:        { flexDirection: 'row', alignItems: 'center', gap: 5, paddingHorizontal: 10, paddingVertical: 5, borderRadius: 999 },
  pillTxt:     { fontSize: 12, fontWeight: '700' },
  unavail:     { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: PRIMARY + '12', borderRadius: 10, padding: 10, marginBottom: 10 },
  unavailTxt:  { flex: 1, color: PRIMARY, fontSize: 12.5, fontWeight: '600' },
  section:     { marginTop: 18 },
  sectionTitle:{ fontSize: 16, fontWeight: '800', color: COLORS.text, marginBottom: 8 },
  description: { fontSize: 13.5, lineHeight: 20, color: '#64748b' },
  detailCard:  { marginTop: 18, backgroundColor: '#f8fafc', borderRadius: 14, padding: 14, borderWidth: 1, borderColor: '#eef2f6' },
  detailCardTitle: { fontSize: 14, fontWeight: '800', color: COLORS.text, marginBottom: 10 },
  detailRow:   { flexDirection: 'row', alignItems: 'flex-start', gap: 10, paddingVertical: 7 },
  detailIcon:  { width: 28, height: 28, borderRadius: 8, backgroundColor: PRIMARY + '12', justifyContent: 'center', alignItems: 'center' },
  detailLabel: { fontSize: 11, color: COLORS.textMuted, fontWeight: '600' },
  detailValue: { fontSize: 13.5, color: COLORS.text, fontWeight: '600', marginTop: 1 },
  reviewsHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 6, marginBottom: 8 },
  reviewsSummary: { fontSize: 12, color: COLORS.textMuted, fontWeight: '600' },
  reviewsEmpty:   { alignItems: 'center', paddingVertical: 20, gap: 6 },
  reviewsEmptyTxt:{ color: COLORS.textMuted, fontSize: 13 },
  reviewCard:  { backgroundColor: '#f8fafc', borderRadius: 12, padding: 12, gap: 4, borderWidth: 1, borderColor: '#eef2f6' },
  reviewHead:  { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  reviewName:  { flex: 1, fontSize: 13, fontWeight: '700', color: COLORS.text },
  reviewDate:  { fontSize: 11, color: COLORS.textMuted },
  reviewComment: { fontSize: 13, color: '#475569', lineHeight: 19, marginTop: 2 },
  moreBtn:     { alignItems: 'center', paddingVertical: 10, borderRadius: 10, borderWidth: 1.5, borderColor: PRIMARY + '40' },
  moreBtnTxt:  { color: PRIMARY, fontWeight: '700', fontSize: 13 },
});

// ─────────────────────────────────────────────────────────────
// List row (memoised so typing / filtering does not redraw every row)
// ─────────────────────────────────────────────────────────────
const listKey = (i: MapItem) => `${i.type}-${i.id}`;

const ListRow = memo(function ListRow({ item, onOpen, onDirections }: {
  item: MapItem;
  onOpen: (item: MapItem) => void;
  onDirections: (item: MapItem) => void;
}) {
  const cfg = PIN_CFG[item.type];
  return (
    <TouchableOpacity style={s.listCard} onPress={() => onOpen(item)} activeOpacity={0.9}>
      {item.image_url ? (
        <Image
          source={{
            uri: item.image_url,
            headers: IMAGE_FETCH_HEADERS,
          }}
          style={s.listImg}
          contentFit="cover"
          cachePolicy="memory-disk"
          recyclingKey={`${item.type}-${item.id}`}
          transition={200}
        />
      ) : (
        <View style={[s.listImgFallback, { backgroundColor: cfg.color + '18' }]}>
          <Text style={{ fontSize: 28 }}>{cfg.icon}</Text>
        </View>
      )}

      <View style={{ flex: 1 }}>
        <View style={s.listMetaRow}>
          <View style={[s.listTypeBadge, { backgroundColor: cfg.color + '18' }]}>
            <Text style={[s.listTypeTxt, { color: cfg.color }]}>{cfg.icon} {cfg.label}</Text>
          </View>
        </View>
        <Text style={s.listName} numberOfLines={1}>{item.name}</Text>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 2 }}>
          <Ionicons name="location-outline" size={11} color={COLORS.textMuted} />
          <Text style={s.listMeta}>{item.barangay ?? '—'}</Text>
        </View>
        {(item.entrance_fee ?? 0) > 0 ? (
          <Text style={[s.listMeta, { color: PRIMARY, fontWeight: '700', marginTop: 2 }]}>
            ₱{item.entrance_fee} entrance
          </Text>
        ) : null}
        {(item.price ?? 0) > 0 ? (
          <Text style={[s.listMeta, { color: PRIMARY, fontWeight: '700', marginTop: 2 }]}>
            ₱{item.price}
          </Text>
        ) : null}
      </View>

      {!item.latitude || !item.longitude ? (
        <Text style={[s.listMeta, { color: '#ef4444', fontWeight: '700' }]}>No location</Text>
      ) : null}
      {item.latitude ? (
        <TouchableOpacity
          style={[s.navBtn, { borderColor: cfg.color + '60' }]}
          onPress={() => onDirections(item)}
        >
          <Ionicons name="navigate" size={15} color={cfg.color} />
        </TouchableOpacity>
      ) : null}
    </TouchableOpacity>

  );
});

// ─────────────────────────────────────────────────────────────
// Main Screen — Provider Map
// ─────────────────────────────────────────────────────────────
export default function ProviderMapScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();

  const { lat, lng, name: paramName, getRoute } = useLocalSearchParams<{
    lat?: string; lng?: string; name?: string; getRoute?: string;
  }>();

  const [allItems, setAllItems]         = useState<MapItem[]>([]);
  const [barangays, setBarangays]       = useState<string[]>([]);
  const [mapboxToken, setMapboxToken]   = useState(cachedMapboxToken);
  const [loading, setLoading]           = useState(true);
  const [loadError, setLoadError]       = useState(false);
  const [retryKey, setRetryKey]         = useState(0);
  const [selectedItem, setSelectedItem] = useState<MapItem | null>(null);
  const [showPopup, setShowPopup]       = useState(false);
  const [showList, setShowList]         = useState(false);
  const [showBarangayPicker, setShowBarangayPicker] = useState(false);
  const [userLat, setUserLat]           = useState<number | undefined>();
  const [userLng, setUserLng]           = useState<number | undefined>();
  const [typeFilter, setTypeFilter]     = useState<'all' | PinType>('all');
  const [barangayFilter, setBarangayFilter] = useState('all');
  const [search, setSearch]             = useState('');
  const [query, setQuery]               = useState('');   // debounced search
  const [isSatellite, setIsSatellite]   = useState(false);
  const [routeInfo, setRouteInfo]       = useState<{ distance: number; duration: number; mode: string } | null>(null);
  const [routeDest, setRouteDest]       = useState<{ lat: number; lng: number } | null>(null);
  const [travelMode, setTravelMode]     = useState<'driving' | 'walking' | 'cycling'>('driving');
  const [travelDropdownOpen, setTravelDropdownOpen] = useState(false);

  const popupAnim = useRef(new Animated.Value(0)).current;
  const mapWebViewRef = useRef<any>(null);
  const getRouteTriggered = useRef(false);

  useEffect(() => {
    setLoading(true);
    setLoadError(false);
    const controller = new AbortController();

    (async () => {
      try {
        const [sR, svR, pR, cfgR, bR] = await Promise.allSettled([
          spotsApi.list({ per_page: 200 }),
          servicesApi.list({ per_page: 200 }),
          productsApi.list({ per_page: 200 }),
          getMapboxToken(),   // shared cache: fetched once per app run
          spotsApi.barangays(),
        ]);

        if (controller.signal.aborted) return;

        const spots    = extractList(sR).map((x: any)  => ({ ...x, type: 'spot'    as PinType, image_url: normalizeUrl(x.image_url) }));
        const services = extractList(svR).map((x: any) => ({ ...x, type: 'service' as PinType, image_url: normalizeUrl(x.image_url) }));
        const products = extractList(pR).map((x: any)  => ({ ...x, type: 'product' as PinType, image_url: normalizeUrl(x.image_url) }));

        if (cfgR.status === 'fulfilled') { const tok = (cfgR.value as string) ?? ''; if (tok) cachedMapboxToken = tok; setMapboxToken(tok); }

        const all = [...spots, ...services, ...products];
        if (all.length === 0) {
          setLoadError(true);
        } else {
          setAllItems(all);
        }

        if (bR.status === 'fulfilled') {
          const bList: { id: number; name: string }[] = (bR.value as any)?.data?.data ?? [];
          if (bList.length > 0) setBarangays(bList.map((b: any) => b.name).sort());
        }
      } catch (e: any) {
        if (e?.name === 'AbortError') return;
        setLoadError(true);
      }

      setLoading(false);
    })();

    return () => controller.abort();
  }, [retryKey]);

  useEffect(() => {
    (async () => {
      try {
        const { status } = await Location.requestForegroundPermissionsAsync();
        if (status !== 'granted') return;
        // Show the last known spot straight away, then refine it.
        const last = await Location.getLastKnownPositionAsync();
        if (last) {
          setUserLat(last.coords.latitude);
          setUserLng(last.coords.longitude);
        }
        const loc = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced });
        setUserLat(loc.coords.latitude);
        setUserLng(loc.coords.longitude);
      } catch {}
    })();
  }, []);

  useEffect(() => {
    if (!lat || !lng || allItems.length === 0) return;

    const destLat = parseFloat(lat as string);
    const destLng = parseFloat(lng as string);

    if (getRoute === 'true') {
      if (userLat && userLng && mapWebViewRef.current) {
        getRouteTriggered.current = true;
        setRouteDest({ lat: destLat, lng: destLng });
        mapWebViewRef.current.requestRoute(userLat, userLng, destLat, destLng, travelMode);
      }
      return;
    }

    const match = allItems.find(
      i => i.type === 'spot' &&
      Math.abs((i.latitude ?? 0) - destLat) < 0.0001 &&
      Math.abs((i.longitude ?? 0) - destLng) < 0.0001
    );
    if (match) openPopup(match);
    else if (paramName) {
      const byName = allItems.find(
        i => i.type === 'spot' && i.name === decodeURIComponent(paramName as string)
      );
      if (byName) openPopup(byName);
    }
  }, [lat, lng, allItems]);

  useEffect(() => {
    if (
      getRoute !== 'true' ||
      !lat || !lng ||
      !userLat || !userLng ||
      !mapWebViewRef.current ||
      getRouteTriggered.current
    ) return;

    getRouteTriggered.current = true;
    const destLat = parseFloat(lat as string);
    const destLng = parseFloat(lng as string);
    setRouteDest({ lat: destLat, lng: destLng });
    mapWebViewRef.current.requestRoute(userLat, userLng, destLat, destLng, travelMode);
  }, [userLat, userLng, getRoute, lat, lng]);

  // Wait for a pause in typing before filtering.
  useEffect(() => {
    const t = setTimeout(() => setQuery(search.trim().toLowerCase()), 200);
    return () => clearTimeout(t);
  }, [search]);

  const filtered = useMemo(() => {
    let r = allItems;
    if (typeFilter !== 'all')     r = r.filter(i => i.type === typeFilter);
    if (barangayFilter !== 'all') r = r.filter(i => i.barangay === barangayFilter);
    if (query)                    r = r.filter(i => i.name.toLowerCase().includes(query));
    return r;
  }, [allItems, typeFilter, barangayFilter, query]);

  useEffect(() => {
    const vt = {
      spot:    typeFilter === 'all' || typeFilter === 'spot',
      service: typeFilter === 'all' || typeFilter === 'service',
      product: typeFilter === 'all' || typeFilter === 'product',
    };
    mapWebViewRef.current?.updateVisibleTypes(vt);

    const needsIdFilter = barangayFilter !== 'all' || query !== '';
    if (needsIdFilter) {
      mapWebViewRef.current?.updateFilteredIds(filtered.map(i => `${i.id}|${i.type}`));
    } else {
      mapWebViewRef.current?.updateFilteredIds(null);
    }
  }, [typeFilter, barangayFilter, query, filtered]);

  const openPopup = useCallback((item: MapItem) => {
    setSelectedItem(item);
    setShowPopup(true);
    Animated.spring(popupAnim, { toValue: 1, useNativeDriver: true, tension: 80, friction: 10 }).start();
  }, [popupAnim]);

  const closePopup = useCallback(() => {
    Animated.timing(popupAnim, { toValue: 0, duration: 200, useNativeDriver: true }).start(() => {
      setShowPopup(false); setSelectedItem(null);
    });
  }, [popupAnim]);

  const openDirections = useCallback((item: MapItem) => {
    if (!item.latitude || !item.longitude) return;
    closePopup();
    if (userLat && userLng && mapWebViewRef.current) {
      setRouteDest({ lat: item.latitude, lng: item.longitude });
      mapWebViewRef.current.requestRoute(userLat, userLng, item.latitude, item.longitude, travelMode);
    } else {
      Alert.alert('Location not available', 'Please enable GPS to get directions.');
    }
  }, [userLat, userLng, travelMode, closePopup]);

  const handleTravelModeChange = useCallback((mode: 'driving' | 'walking' | 'cycling') => {
    setTravelMode(mode);
    setTravelDropdownOpen(false);
    if (routeInfo && routeDest && userLat && userLng && mapWebViewRef.current) {
      mapWebViewRef.current.requestRoute(userLat, userLng, routeDest.lat, routeDest.lng, mode);
    }
  }, [routeInfo, routeDest, userLat, userLng]);

  // ── Provider-specific navigation ──────────────────────────
  // Tourist app links out to /(tourist)/spots/... and /(tourist)/shop,
  // neither of which exist for providers. Spots route to the provider
  // spot-detail screen; service/product pins have no provider-facing
  // detail screen yet, so "View More" is hidden for those types below
  // instead of guessing at a route.
  //
  // FIX: was `/(provider)/spots/${item.id}` — that assumes a dynamic
  // route file like spots/[id].tsx, which doesn't exist. The actual
  // detail screen is spots/LocalSpotDetailScreen.tsx, a static filename,
  // so it only matches its exact path with `id` passed as a query param —
  // same convention already used (and commented) inside that screen's
  // own "nearby spots" navigation.
  const goToDetail = (item: MapItem) => {
    closePopup();
    // navigate (not push): the spots screen lives in its own hidden tab whose stack stays
    // alive in the background — push would stack a NEW copy on top every time a spot is
    // opened, so Back would walk through spots opened earlier instead of returning here.
    // navigate reuses the existing detail screen (new id) and never piles them up.
    if (item.type === 'spot') router.navigate(`/(provider)/spots/LocalSpotDetailScreen?id=${item.id}` as any);
  };

  const resetFilters = () => { setTypeFilter('all'); setBarangayFilter('all'); setSearch(''); };
  const hasFilter = typeFilter !== 'all' || barangayFilter !== 'all' || !!search.trim();

  const handleRouteInfo = useCallback((info: { distance: number; duration: number; mode: string } | null) => {
    setRouteInfo(info);
  }, []);

  const centerToUser = useCallback(() => {
    if (userLat && userLng && mapWebViewRef.current) {
      mapWebViewRef.current.centerToUser(userLat, userLng);
    }
  }, [userLat, userLng]);

  const toggleSatellite = useCallback(() => {
    const newVal = !isSatellite;
    setIsSatellite(newVal);
    mapWebViewRef.current?.toggleSatellite(newVal);
  }, [isSatellite]);

  const clearRoute = useCallback(() => {
    mapWebViewRef.current?.clearRoute();
    setRouteDest(null);
  }, []);

  const renderListItem = useCallback(
    ({ item }: { item: MapItem }) => (
      <ListRow item={item} onOpen={openPopup} onDirections={openDirections} />
    ),
    [openPopup, openDirections]
  );

  const travelModeIcon = (mode: 'driving' | 'walking' | 'cycling') => {
    if (mode === 'driving') return 'car-outline';
    if (mode === 'walking') return 'walk-outline';
    return 'bicycle-outline';
  };

  const travelModeLabel = (mode: 'driving' | 'walking' | 'cycling') => {
    if (mode === 'driving') return 'Drive';
    if (mode === 'walking') return 'Walk';
    return 'Cycle';
  };

  const formatDistance = (m: number) =>
    m < 1000 ? `${Math.round(m)} m` : `${(m / 1000).toFixed(1)} km`;

  const formatDuration = (secs: number) => {
    const mins = Math.ceil(secs / 60);
    if (mins < 60) return `${mins} min`;
    const h = Math.floor(mins / 60);
    const m = mins % 60;
    return m > 0 ? `${h}h ${m}m` : `${h}h`;
  };

  if (loading) return (
    <View style={s.center}>
      <ActivityIndicator size="large" color={PRIMARY} />
      <Text style={s.loadTxt}>Loading map…</Text>
    </View>
  );

  if (loadError) return (
    <View style={s.center}>
      <Ionicons name="wifi-outline" size={56} color={COLORS.textMuted} />
      <Text style={s.errTitle}>Failed to load map</Text>
      <Text style={s.errSub}>Check your connection and try again</Text>
      <TouchableOpacity style={s.retryBtn} onPress={() => setRetryKey(k => k + 1)} activeOpacity={0.85}>
        <Ionicons name="refresh-outline" size={18} color="#fff" />
        <Text style={s.retryBtnTxt}>Retry</Text>
      </TouchableOpacity>
    </View>
  );

  const barangayLabel = barangayFilter === 'all' ? 'All Barangays' : barangayFilter;
  // An item can only be drawn as a pin if it has coordinates. The count used to be every
  // matching item, so "9 results" could show only 8 pins — the 9th had no location.
  const hasCoords   = (i: MapItem) => !!(i.latitude && i.longitude);
  const pinnedCount = filtered.filter(hasCoords).length;
  const noPinCount  = filtered.length - pinnedCount;

  return (
    <View style={s.root}>
      <LinearGradient
        colors={COLORS.gradient}
        style={[s.header, { paddingTop: insets.top + 6 }]}
      >
        <View style={s.hRow}>
          <View>
            <Text style={s.hTitle}>🗺️ Opol Map</Text>
            <Text style={s.hSub}>
              {`${allItems.filter(i => i.type === 'spot' && !!(i.latitude && i.longitude)).length} attractions · ${allItems.filter(i => i.type === 'service' && !!(i.latitude && i.longitude)).length} services · ${allItems.filter(i => i.type === 'product' && !!(i.latitude && i.longitude)).length} products`}
            </Text>
          </View>
          {/* Provider-specific: routes to /(provider)/spots, matching the
              tourist app's shortcut. */}
          <TouchableOpacity style={s.navFab} onPress={() => router.push('/(provider)/spots/LocalSpotScreen' as any)} activeOpacity={0.85}>
            <LinearGradient colors={['rgba(255,255,255,0.35)', 'rgba(255,255,255,0.15)']} style={s.navFabInner} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }}>
              <Ionicons name="location" size={18} color="#fff" />
              <Text style={s.navFabTxt}>Attractions</Text>
            </LinearGradient>
          </TouchableOpacity>
        </View>

        <View style={s.searchRow}>
          <Ionicons name="search-outline" size={15} color={COLORS.textMuted} />
          <TextInput
            style={s.searchInput}
            placeholder="Search by name…"
            placeholderTextColor={COLORS.textMuted}
            value={search}
            onChangeText={setSearch}
          />
          {search ? (
            <TouchableOpacity onPress={() => setSearch('')}>
              <Ionicons name="close-circle" size={15} color={COLORS.textMuted} />
            </TouchableOpacity>
          ) : null}
          <TouchableOpacity style={s.listToggle} onPress={() => setShowList(v => !v)}>
            <Ionicons name={showList ? 'map-outline' : 'list-outline'} size={17} color={PRIMARY} />
          </TouchableOpacity>
        </View>

        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={s.typeTabsRow}>
          {(['all', 'spot', 'service', 'product'] as const).map(t => {
            const active = typeFilter === t;
            const cfg = t !== 'all' ? PIN_CFG[t] : null;
            return (
              <TouchableOpacity
                key={t}
                style={[
                  s.typeTab,
                  active && s.typeTabActive,
                  active && cfg ? { borderColor: cfg.color, borderLeftWidth: 3 } : {},
                ]}
                onPress={() => setTypeFilter(t)}
                activeOpacity={0.75}
              >
                {cfg ? <Text style={{ fontSize: 12 }}>{cfg.icon}</Text> : null}
                <Text style={[s.typeTabTxt, active && s.typeTabTxtActive, active && cfg ? { color: cfg.color } : {}]}>
                  {t === 'all' ? 'All' : cfg!.label}
                </Text>
                {active && cfg ? (
                  <View style={[s.typeTabDot, { backgroundColor: cfg.color }]} />
                ) : null}
              </TouchableOpacity>
            );
          })}
        </ScrollView>

        <TouchableOpacity
          style={[s.barangayBtn, barangayFilter !== 'all' && s.barangayBtnActive]}
          onPress={() => setShowBarangayPicker(true)}
          activeOpacity={0.85}
        >
          <Ionicons name="location-outline" size={14} color={barangayFilter !== 'all' ? PRIMARY : 'rgba(255,255,255,0.8)'} />
          <Text style={[s.barangayBtnTxt, barangayFilter !== 'all' && s.barangayBtnTxtActive]} numberOfLines={1}>
            {barangayLabel}
          </Text>
          <Ionicons name="chevron-down" size={13} color={barangayFilter !== 'all' ? PRIMARY : 'rgba(255,255,255,0.8)'} />
        </TouchableOpacity>

        {hasFilter ? (
          <View style={s.activeBar}>
            <Text style={s.activeTxt}>
              {`Showing `}
              <Text style={s.activeCount}>{pinnedCount}</Text>
              {`${pinnedCount !== 1 ? ' results' : ' result'} on the map${barangayFilter !== 'all' ? ` in ${barangayFilter}` : ''}${typeFilter !== 'all' ? ` · ${PIN_CFG[typeFilter].label}` : ''}${noPinCount > 0 ? ` · ${noPinCount} without a location (see list)` : ''}`}
            </Text>
            <TouchableOpacity onPress={resetFilters} style={s.resetBtn}>
              <Ionicons name="close" size={11} color="#fff" />
              <Text style={s.resetTxt}>Clear all</Text>
            </TouchableOpacity>
          </View>
        ) : null}
      </LinearGradient>

      <Modal visible={showBarangayPicker} transparent animationType="fade" onRequestClose={() => setShowBarangayPicker(false)}>
        <TouchableOpacity style={s.modalBackdrop} activeOpacity={1} onPress={() => setShowBarangayPicker(false)}>
          <View style={s.modalSheet}>
            <View style={s.modalHandle} />
            <ScrollView style={{ maxHeight: 320 }} showsVerticalScrollIndicator={false}>
              {['all', ...barangays].map(b => {
                const isActive = b === barangayFilter;
                return (
                  <TouchableOpacity
                    key={b}
                    style={[s.dropdownRow, isActive && s.dropdownRowActive]}
                    onPress={() => { setBarangayFilter(b); setShowBarangayPicker(false); }}
                    activeOpacity={0.75}
                  >
                    <Text style={[s.dropdownRowTxt, isActive && s.dropdownRowTxtActive]}>
                      {b === 'all' ? 'All Barangays' : b}
                    </Text>
                    {isActive ? <Ionicons name="checkmark-circle" size={16} color={PRIMARY} /> : null}
                  </TouchableOpacity>
                );
              })}
            </ScrollView>
          </View>
        </TouchableOpacity>
      </Modal>

      <View style={{ flex: 1 }}>
        <FlatList
          style={{ display: showList ? 'flex' : 'none', flex: 1 }}
          data={filtered}
          keyExtractor={listKey}
          initialNumToRender={10}
          maxToRenderPerBatch={10}
          windowSize={7}
          removeClippedSubviews
          contentContainerStyle={s.listWrap}
          ListEmptyComponent={
            <View style={s.emptyWrap}>
              <Text style={{ fontSize: 40 }}>🔍</Text>
              <Text style={s.emptyTxt}>No results found.</Text>
              {hasFilter ? (
                <TouchableOpacity onPress={resetFilters}>
                  <Text style={s.emptyLink}>Clear filters</Text>
                </TouchableOpacity>
              ) : null}
            </View>
          }
          renderItem={renderListItem}
        />

        <View style={{ display: showList ? 'none' : 'flex', flex: 1 }}>
          {mapboxToken ? (
            <MapboxWebView
              ref={mapWebViewRef}
              items={allItems}
              onPin={openPopup}
              userLat={userLat}
              userLng={userLng}
              token={mapboxToken}
              onRouteReady={handleRouteInfo}
            />
          ) : (
            <View style={s.center}>
              <Ionicons name="map-outline" size={48} color={COLORS.textMuted} />
              <Text style={s.loadTxt}>Map unavailable</Text>
            </View>
          )}

          <View style={s.ctrlStack}>
            <TouchableOpacity
              style={[s.ctrlBtn, isSatellite && s.ctrlBtnActive]}
              onPress={toggleSatellite}
              activeOpacity={0.85}
            >
              <Ionicons name={isSatellite ? 'map' : 'globe-outline'} size={20} color={isSatellite ? '#fff' : PRIMARY} />
            </TouchableOpacity>

            <TouchableOpacity style={s.ctrlBtn} onPress={() => mapWebViewRef.current?.fitAll()} activeOpacity={0.85}>
              <Ionicons name="scan-outline" size={20} color={PRIMARY} />
            </TouchableOpacity>

            {userLat && userLng ? (
              <TouchableOpacity style={s.ctrlBtn} onPress={centerToUser} activeOpacity={0.85}>
                <Ionicons name="locate-outline" size={20} color={PRIMARY} />
              </TouchableOpacity>
            ) : null}

            <TouchableOpacity
              style={[s.ctrlBtn, travelDropdownOpen && s.ctrlBtnActive]}
              onPress={() => setTravelDropdownOpen(v => !v)}
              activeOpacity={0.85}
            >
              <Ionicons name={travelModeIcon(travelMode)} size={20} color={travelDropdownOpen ? '#fff' : PRIMARY} />
            </TouchableOpacity>
          </View>

          {travelDropdownOpen ? (
            <View style={s.travelDropdown}>
              {(['driving', 'walking', 'cycling'] as const).map(mode => (
                <TouchableOpacity
                  key={mode}
                  style={[s.travelOpt, travelMode === mode && s.travelOptActive]}
                  onPress={() => handleTravelModeChange(mode)}
                  activeOpacity={0.8}
                >
                  <Ionicons name={travelModeIcon(mode)} size={16} color={travelMode === mode ? '#fff' : PRIMARY} />
                  <Text style={[s.travelOptTxt, travelMode === mode && s.travelOptTxtActive]}>
                    {travelModeLabel(mode)}
                  </Text>
                  {routeInfo && travelMode !== mode ? (
                    <View style={s.recalcBadge}>
                      <Ionicons name="refresh-outline" size={10} color={PRIMARY} />
                    </View>
                  ) : null}
                </TouchableOpacity>
              ))}
            </View>
          ) : null}

          {routeInfo ? (
            <View style={s.routeInfoCard}>
              <View style={s.routeModeIcon}>
                <Ionicons name={travelModeIcon(travelMode)} size={18} color="#fff" />
              </View>
              <View style={s.routeDetails}>
                <Text style={s.routeDistance}>{formatDistance(routeInfo.distance)}</Text>
                <Text style={s.routeDuration}>{formatDuration(routeInfo.duration)}</Text>
              </View>
              <View style={s.routeModeChip}>
                <Text style={s.routeModeChipTxt}>{travelModeLabel(travelMode)}</Text>
              </View>
              <TouchableOpacity onPress={clearRoute} style={s.clearRouteBtn} hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}>
                <Ionicons name="close-circle" size={20} color="rgba(255,255,255,0.8)" />
              </TouchableOpacity>
            </View>
          ) : null}
        </View>
      </View>

      {showPopup && selectedItem ? (
        <View style={s.overlay}>
          {/* The dimmed area behind the panel. It is a SIBLING of the panel (not a wrapper
              around it): a tappable parent competes with the panel's scrolling for the
              finger, which is what made the details panel stiff to scroll. */}
          <TouchableOpacity style={StyleSheet.absoluteFillObject} activeOpacity={1} onPress={closePopup} />
          <Animated.View style={[s.popup, {
            transform: [{ translateY: popupAnim.interpolate({ inputRange: [0, 1], outputRange: [340, 0] }) }],
            opacity: popupAnim,
          }]}>
            {selectedItem.type !== 'spot' ? (
                <ItemDetailsSheet item={selectedItem} onClose={closePopup} onDirections={openDirections} />
              ) : (
              <>
              <View style={s.popupHandle} />

              {selectedItem.image_url ? (
                <Image
                  source={{
                    uri: selectedItem.image_url,
                    headers: IMAGE_FETCH_HEADERS,
                  }}
                  style={s.popupImg}
                  contentFit="cover"
                  cachePolicy="memory-disk"
                />
              ) : (
                <LinearGradient colors={COLORS.gradient} style={s.popupImgFallback}>
                  <Text style={{ fontSize: 48 }}>{PIN_CFG[selectedItem.type].icon}</Text>
                </LinearGradient>
              )}

              <View style={[s.popupTypeBadgeFloat, { backgroundColor: PIN_CFG[selectedItem.type].color }]}>
                <Text style={s.popupTypeBadgeFloatTxt}>
                  {PIN_CFG[selectedItem.type].icon} {PIN_CFG[selectedItem.type].label}
                </Text>
              </View>

              <View style={s.popupBody}>
                <Text style={s.popupName} numberOfLines={2}>{selectedItem.name}</Text>

                <View style={s.popupMetaRow}>
                  {selectedItem.barangay ? (
                    <View style={s.popupMetaChip}>
                      <Ionicons name="location-outline" size={12} color={COLORS.textMuted} />
                      <Text style={s.popupMetaChipTxt}>{selectedItem.barangay}</Text>
                    </View>
                  ) : null}
                  {selectedItem.category?.name ? (
                    <View style={s.popupMetaChip}>
                      <Ionicons name="pricetag-outline" size={12} color={COLORS.textMuted} />
                      <Text style={s.popupMetaChipTxt}>{selectedItem.category.name}</Text>
                    </View>
                  ) : null}
                </View>

                {selectedItem.description ? (
                  <Text style={s.popupDesc} numberOfLines={2}>{selectedItem.description}</Text>
                ) : null}

                {(selectedItem.entrance_fee ?? 0) > 0 ? (
                  <View style={s.popupPriceRow}>
                    <Ionicons name="ticket-outline" size={14} color={PRIMARY} />
                    <Text style={s.popupPrice}>₱{selectedItem.entrance_fee} entrance</Text>
                  </View>
                ) : null}
                {(selectedItem.price ?? 0) > 0 ? (
                  <View style={s.popupPriceRow}>
                    <Ionicons name="cash-outline" size={14} color={PRIMARY} />
                    <Text style={s.popupPrice}>₱{selectedItem.price}</Text>
                  </View>
                ) : null}

                <View style={s.popupActions}>
                  {selectedItem.latitude ? (
                    <TouchableOpacity style={s.actionBtnOutline} onPress={() => openDirections(selectedItem)} activeOpacity={0.8}>
                      <Ionicons name="navigate-outline" size={16} color={PRIMARY} />
                      <Text style={s.actionBtnOutlineTxt}>Directions</Text>
                    </TouchableOpacity>
                  ) : null}
                  {selectedItem.contact_phone ? (
                    <TouchableOpacity
                      style={[s.actionBtnOutline, { borderColor: COLORS.success + '60' }]}
                      onPress={() => Linking.openURL(`tel:${selectedItem.contact_phone}`)}
                      activeOpacity={0.8}
                    >
                      <Ionicons name="call-outline" size={16} color={COLORS.success} />
                      <Text style={[s.actionBtnOutlineTxt, { color: COLORS.success }]}>Call</Text>
                    </TouchableOpacity>
                  ) : null}
                  {/* Provider spot-detail route only — service/product pins
                      have no provider-facing detail screen yet, so this
                      button is hidden for those types rather than pointing
                      at a route that doesn't exist. */}
                  {selectedItem.type === 'spot' ? (
                    <TouchableOpacity style={s.actionBtnPrimary} onPress={() => goToDetail(selectedItem)} activeOpacity={0.85}>
                      <LinearGradient colors={COLORS.gradient} style={s.actionBtnPrimaryGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                        <Text style={s.actionBtnPrimaryTxt}>View More</Text>
                        <Ionicons name="arrow-forward" size={14} color="#fff" />
                      </LinearGradient>
                    </TouchableOpacity>
                  ) : null}
                </View>
              </View>
              </>
              )}
          </Animated.View>
        </View>
      ) : null}
    </View>
  );
}

const s = StyleSheet.create({
  root:   { flex: 1, backgroundColor: COLORS.background },
  center: { flex: 1, justifyContent: 'center', alignItems: 'center', gap: SPACING.sm },
  loadTxt:   { marginTop: SPACING.sm, color: COLORS.textMuted, fontSize: FONTS.sizes.sm },
  errTitle:  { fontSize: FONTS.sizes.lg, fontWeight: '700', color: COLORS.text },
  errSub:    { color: COLORS.textMuted, fontSize: FONTS.sizes.sm, textAlign: 'center', paddingHorizontal: SPACING.xl },
  retryBtn:    { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: PRIMARY, borderRadius: RADIUS.lg, paddingHorizontal: SPACING.xl, paddingVertical: SPACING.sm, marginTop: SPACING.sm },
  retryBtnTxt: { color: '#fff', fontWeight: '700', fontSize: FONTS.sizes.md },
  header: { paddingHorizontal: SPACING.md, paddingBottom: SPACING.sm },
  hRow:   { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: SPACING.sm },
  hTitle: { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.xxl },
  hSub:   { color: 'rgba(255,255,255,0.72)', fontSize: FONTS.sizes.xs, marginTop: 2 },
  navFab:      { borderRadius: RADIUS.xl, overflow: 'hidden', borderWidth: 1.5, borderColor: 'rgba(255,255,255,0.4)' },
  navFabInner: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: SPACING.md, paddingVertical: 9 },
  navFabTxt:   { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.sm },
  searchRow:  { flexDirection: 'row', alignItems: 'center', backgroundColor: '#fff', borderRadius: RADIUS.lg, paddingHorizontal: SPACING.md, paddingVertical: 8, gap: SPACING.sm, marginBottom: SPACING.sm },
  searchInput: { flex: 1, fontSize: FONTS.sizes.sm, color: COLORS.text, paddingVertical: 0 },
  listToggle:  { padding: 4 },
  typeTabsRow:      { flexDirection: 'row', gap: 6, paddingVertical: SPACING.xs, paddingRight: SPACING.sm },
  typeTab:          { flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 12, paddingVertical: 7, borderRadius: RADIUS.full, backgroundColor: 'rgba(255,255,255,0.18)', borderWidth: 1.5, borderColor: 'transparent' },
  typeTabActive:    { backgroundColor: '#fff' },
  typeTabTxt:       { fontSize: FONTS.sizes.xs, fontWeight: '600', color: 'rgba(255,255,255,0.85)' },
  typeTabTxtActive: { color: PRIMARY },
  typeTabDot:       { width: 6, height: 6, borderRadius: 3, marginLeft: 2 },
  barangayBtn:          { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: SPACING.md, paddingVertical: 9, borderRadius: RADIUS.lg, backgroundColor: 'rgba(255,255,255,0.2)', marginTop: 6, borderWidth: 1, borderColor: 'rgba(255,255,255,0.3)' },
  barangayBtnActive:    { backgroundColor: '#fff', borderColor: PRIMARY },
  barangayBtnTxt:       { flex: 1, fontSize: FONTS.sizes.sm, fontWeight: '600', color: 'rgba(255,255,255,0.9)' },
  barangayBtnTxtActive: { color: PRIMARY },
  modalBackdrop: { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  modalSheet:    { backgroundColor: '#1e1e32', borderTopLeftRadius: RADIUS.xl, borderTopRightRadius: RADIUS.xl, paddingBottom: 32, paddingTop: 8 },
  modalHandle:   { width: 40, height: 4, borderRadius: 2, backgroundColor: 'rgba(255,255,255,0.2)', alignSelf: 'center', marginBottom: 12 },
  dropdownRow:          { flexDirection: 'row', alignItems: 'center', paddingHorizontal: SPACING.md, paddingVertical: 13, borderBottomWidth: 1, borderBottomColor: 'rgba(255,255,255,0.08)' },
  dropdownRowActive:    { backgroundColor: 'rgba(102,126,234,0.3)' },
  dropdownRowTxt:       { flex: 1, fontSize: FONTS.sizes.sm, color: 'rgba(255,255,255,0.85)', fontWeight: '500' },
  dropdownRowTxtActive: { color: '#fff', fontWeight: '700' },
  activeBar:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: SPACING.sm, backgroundColor: 'rgba(255,255,255,0.15)', borderRadius: RADIUS.md, paddingHorizontal: SPACING.sm, paddingVertical: 5 },
  activeTxt:    { color: 'rgba(255,255,255,0.9)', fontSize: FONTS.sizes.xs },
  activeCount:  { fontWeight: '800', color: '#fff' },
  resetBtn:     { flexDirection: 'row', alignItems: 'center', gap: 3, backgroundColor: 'rgba(255,255,255,0.25)', paddingHorizontal: SPACING.sm, paddingVertical: 3, borderRadius: RADIUS.full },
  resetTxt:     { color: '#fff', fontSize: FONTS.sizes.xs, fontWeight: '700' },
  ctrlStack: { position: 'absolute', right: 14, bottom: 170, alignItems: 'center', gap: 10 },
  ctrlBtn:       { width: 44, height: 44, borderRadius: 22, backgroundColor: '#fff', justifyContent: 'center', alignItems: 'center', shadowColor: '#000', shadowOffset: { width: 0, height: 1 }, shadowOpacity: 0.18, shadowRadius: 4, elevation: 4, borderWidth: 0.5, borderColor: 'rgba(0,0,0,0.08)' },
  ctrlBtnActive: { backgroundColor: PRIMARY },
  travelDropdown: { position: 'absolute', right: 66, bottom: 170, backgroundColor: '#fff', borderRadius: 12, padding: 6, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.15, shadowRadius: 8, elevation: 6, borderWidth: 0.5, borderColor: 'rgba(0,0,0,0.08)', minWidth: 120 },
  travelOpt:          { flexDirection: 'row', alignItems: 'center', gap: 8, paddingHorizontal: 10, paddingVertical: 9, borderRadius: 8 },
  travelOptActive:    { backgroundColor: PRIMARY },
  travelOptTxt:       { flex: 1, fontSize: 13, fontWeight: '600', color: PRIMARY },
  travelOptTxtActive: { color: '#fff' },
  recalcBadge:        { width: 16, height: 16, borderRadius: 8, backgroundColor: PRIMARY + '20', justifyContent: 'center', alignItems: 'center' },
  routeInfoCard: { position: 'absolute', bottom: 24, left: 14, right: 14, backgroundColor: PRIMARY, borderRadius: 20, paddingVertical: 12, paddingHorizontal: 14, flexDirection: 'row', alignItems: 'center', gap: 10, shadowColor: '#000', shadowOffset: { width: 0, height: 3 }, shadowOpacity: 0.25, shadowRadius: 8, elevation: 6 },
  routeModeIcon:    { width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.2)', justifyContent: 'center', alignItems: 'center' },
  routeDetails:     { flex: 1, gap: 1 },
  routeDistance:    { color: '#fff', fontWeight: '800', fontSize: 15 },
  routeDuration:    { color: 'rgba(255,255,255,0.75)', fontSize: 12, fontWeight: '500' },
  routeModeChip:    { backgroundColor: 'rgba(255,255,255,0.22)', borderRadius: 10, paddingHorizontal: 9, paddingVertical: 4 },
  routeModeChipTxt: { color: '#fff', fontSize: 11, fontWeight: '700' },
  clearRouteBtn:    { padding: 2 },
  listWrap:     { padding: SPACING.md, paddingBottom: 100 },
  listCard:     { flexDirection: 'row', alignItems: 'flex-start', backgroundColor: '#fff', borderRadius: RADIUS.lg, padding: SPACING.md, marginBottom: SPACING.sm, gap: SPACING.sm, ...SHADOW },
  listImg:      { width: 74, height: 74, borderRadius: RADIUS.md, backgroundColor: '#f1f5f9' },
  listImgFallback: { width: 74, height: 74, borderRadius: RADIUS.md, justifyContent: 'center', alignItems: 'center' },
  listName:     { fontWeight: '700', fontSize: FONTS.sizes.md, color: COLORS.text, marginTop: 2 },
  listMetaRow:  { flexDirection: 'row', alignItems: 'center', gap: 5 },
  listMeta:     { color: COLORS.textMuted, fontSize: FONTS.sizes.xs },
  listTypeBadge: { paddingHorizontal: 7, paddingVertical: 3, borderRadius: RADIUS.full },
  listTypeTxt:   { fontSize: 10, fontWeight: '700' },
  navBtn:        { width: 36, height: 36, borderRadius: RADIUS.md, borderWidth: 1.5, justifyContent: 'center', alignItems: 'center', marginTop: 4 },
  emptyWrap:     { alignItems: 'center', marginTop: 60, gap: SPACING.sm },
  emptyTxt:      { color: COLORS.textMuted, fontSize: FONTS.sizes.md },
  emptyLink:     { color: PRIMARY, fontWeight: '700', fontSize: FONTS.sizes.sm },
  overlay: { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end', zIndex: 100 },
  popup:   { backgroundColor: '#fff', borderTopLeftRadius: 24, borderTopRightRadius: 24, overflow: 'hidden' },
  popupHandle: { width: 36, height: 4, borderRadius: 2, backgroundColor: '#e2e8f0', alignSelf: 'center', marginTop: 10, marginBottom: 2 },
  popupImg:         { width: '100%', height: 160 },
  popupImgFallback: { width: '100%', height: 160, justifyContent: 'center', alignItems: 'center' },
  popupTypeBadgeFloat:    { position: 'absolute', top: 30, left: 14, flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 10, paddingVertical: 4, borderRadius: 20 },
  popupTypeBadgeFloatTxt: { color: '#fff', fontSize: 11, fontWeight: '700' },
  popupBody:       { paddingHorizontal: 16, paddingTop: 14, paddingBottom: 24 },
  popupName:       { fontSize: 18, fontWeight: '800', color: COLORS.text, marginBottom: 8, lineHeight: 24 },
  popupMetaRow:    { flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginBottom: 10 },
  popupMetaChip:   { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: '#f1f5f9', borderRadius: 10, paddingHorizontal: 8, paddingVertical: 4 },
  popupMetaChipTxt:{ color: COLORS.textMuted, fontSize: 12, fontWeight: '500' },
  popupDesc:       { color: '#64748b', fontSize: 13, lineHeight: 19, marginBottom: 10 },
  popupPriceRow:   { flexDirection: 'row', alignItems: 'center', gap: 5, marginBottom: 4 },
  popupPrice:      { color: PRIMARY, fontWeight: '700', fontSize: 14 },
  popupActions:        { flexDirection: 'row', gap: 8, marginTop: 14, flexWrap: 'wrap' },
  actionBtnOutline:    { flexDirection: 'row', alignItems: 'center', gap: 5, paddingHorizontal: 14, paddingVertical: 10, borderWidth: 1.5, borderColor: PRIMARY + '50', borderRadius: 12, backgroundColor: PRIMARY + '08' },
  actionBtnOutlineTxt: { fontWeight: '700', fontSize: 13, color: PRIMARY },
  actionBtnPrimary:    { flex: 1, borderRadius: 12, overflow: 'hidden', minWidth: 110 },
  actionBtnPrimaryGrad:{ flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 11, paddingHorizontal: 14 },
  actionBtnPrimaryTxt: { color: '#fff', fontWeight: '700', fontSize: 13 },
});