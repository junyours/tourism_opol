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
import { spotsApi, productsApi, servicesApi, BASE_URL } from '../../../services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';

const { width: SW, height: SH } = Dimensions.get('window');

const PIN_CFG = {
  spot:    { color: COLORS.primary, icon: '🏖️', label: 'Attractions'    },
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

// Survive leaving/re-entering the Map tab: resolved pin photos and the
// Mapbox token are kept for the life of the app, so coming back to the map
// does not download and re-encode everything again.
const imageDataUriCache = new Map<string, string>();
let cachedMapboxToken = '';

function extractList(result: PromiseSettledResult<any>): any[] {
  if (result.status !== 'fulfilled') return [];
  const data = result.value?.data;
  if (Array.isArray(data)) return data;
  if (Array.isArray(data?.data)) return data.data;
  return [];
}

// The page is built ONCE per token. Pins, the user's position and pin photos
// are sent to it afterwards as messages (setPins / setUser / setPinImages),
// so the map never reloads when photos arrive or GPS is found.
function generateMapHtml(token: string) {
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

    let pinsData = [];
    let mapLoaded = false;
    let allMarkers = [];
    let currentRouteLayer = null;
    let currentRouteGeometry = null;
    let startMarker = null;
    let visibleTypes = { spot: true, service: true, product: true };
    let lastRoute = null;

    function sendToRN(obj) {
      window.ReactNativeWebView.postMessage(JSON.stringify(obj));
    }

    function createMarkerEl(color, icon, imageUrl) {
      const el = document.createElement('div');
      el.className = 'custom-marker';
      el.style.borderColor = color;

      if (imageUrl) {
        // imageUrl is a base64 data URI here (resolved on the RN side),
        // so it always renders regardless of tunnel/host.
        el.style.backgroundImage = 'url(' + imageUrl + ')';
        el.style.backgroundColor = color;
      } else {
        // Fallback: colored circle with emoji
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
        const el = createMarkerEl(pin.color, pin.icon, pin.image_url);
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

    let userMarker = null;
    let userFlown = false;
    function setUser(lat, lng) {
      if (userMarker) {
        userMarker.setLngLat([lng, lat]);
      } else {
        const userEl = document.createElement('div');
        userEl.className = 'user-dot';
        userMarker = new mapboxgl.Marker({ element: userEl }).setLngLat([lng, lat]).addTo(map);
      }
      if (!userFlown) {
        userFlown = true;
        map.flyTo({ center: [lng, lat], zoom: 14, duration: 1000 });
      }
    }

    // Photos arrive later than the pins: upgrade existing markers in place.
    function setPinImages(imgMap) {
      pinsData.forEach((pin, idx) => {
        const uri = imgMap[pin.id + '|' + pin.type];
        if (!uri || pin.image_url) return;
        pin.image_url = uri;
        const marker = allMarkers[idx];
        if (!marker) return;
        const el = marker.getElement();
        el.style.backgroundImage = 'url(' + uri + ')';
        const emoji = el.querySelector('.pin-emoji');
        if (emoji) emoji.remove();
      });
    }

    function addRouteToMap(geometry, mode) {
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

      if (data.type === 'setPins') {
        pinsData = data.pins || [];
        if (mapLoaded) addMarkers();
      } else if (data.type === 'setPinImages') {
        setPinImages(data.map || {});
      } else if (data.type === 'setUser') {
        if (data.lat && data.lng) setUser(data.lat, data.lng);
      } else if (data.type === 'updateFilteredIds') {
        updateFilteredIds(data.ids);
      } else if (data.type === 'toggleStyle') {
        const newStyle = data.isSatellite
          ? 'mapbox://styles/mapbox/satellite-streets-v12'
          : 'mapbox://styles/mapbox/streets-v12';
        setMapStyle(newStyle);
      } else if (data.type === 'updateVisibility') {
        updateMarkerVisibility(data.visibleTypes);
      } else if (data.type === 'fitAll') {
        // Zoom out just enough to show every pin that is currently visible — a pin far
        // from the town is otherwise off-screen and looks "missing".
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
      mapLoaded = true;
      if (pinsData.length > 0) addMarkers();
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

  // True once the page (and its message handlers) has finished loading.
  const [ready, setReady] = useState(false);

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

  useImperativeHandle(ref, () => ({
    requestRoute: (uLat: number, uLng: number, dLat: number, dLng: number, mode: string) => {
      inject({ type: 'routeFromUser', userLat: uLat, userLng: uLng, destLat: dLat, destLng: dLng, mode });
    },
    clearRoute: () => inject({ type: 'clearRoute' }),
    fitAll: () => inject({ type: 'fitAll' }),
    centerToUser: (lat: number, lng: number) => inject({ type: 'centerToUser', lat, lng }),
    toggleSatellite: (isSatellite: boolean) => inject({ type: 'toggleStyle', isSatellite }),
    updateVisibleTypes: (vt: { spot: boolean; service: boolean; product: boolean }) => {
      inject({ type: 'updateVisibility', visibleTypes: vt });
    },
    updateFilteredIds: (ids: string[] | null) => {
      inject({ type: 'updateFilteredIds', ids });
    },
  }));

  // Pins that can actually be drawn. Photos already resolved earlier (module
  // cache) go in straight away; the rest are filled in below as they arrive.
  const pins = useMemo(() =>
    items
      .filter(i => i.latitude && i.longitude)
      .map(i => ({
        id: i.id, type: i.type, name: i.name,
        lat: i.latitude, lng: i.longitude,
        color: PIN_CFG[i.type].color, icon: PIN_CFG[i.type].icon,
        image_url: i.image_url ? (imageDataUriCache.get(i.image_url) ?? null) : null,
      })),
  [items]);

  // The page itself only depends on the token, so it is built once.
  const html = useMemo(() => generateMapHtml(token), [token]);

  useEffect(() => {
    if (ready) inject({ type: 'setPins', pins });
  }, [ready, pins, inject]);

  useEffect(() => {
    if (ready && userLat && userLng) inject({ type: 'setUser', lat: userLat, lng: userLng });
  }, [ready, userLat, userLng, inject]);

  // Fetch the pin photos a few at a time and push each into the map as it
  // arrives (no map reload, no waiting for every photo).
  useEffect(() => {
    if (!ready) return;

    const byUrl = new Map<string, string[]>();
    items.forEach(i => {
      if (!i.image_url || !i.latitude || !i.longitude) return;
      if (imageDataUriCache.has(i.image_url)) return;
      const list = byUrl.get(i.image_url) ?? [];
      list.push(`${i.id}|${i.type}`);
      byUrl.set(i.image_url, list);
    });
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
        const imgMap: Record<string, string> = {};
        (byUrl.get(url) ?? []).forEach(k => { imgMap[k] = dataUri; });
        inject({ type: 'setPinImages', map: imgMap });
      }
    };
    Promise.all([worker(), worker(), worker(), worker()]);

    return () => { cancelled = true; };
  }, [ready, items, inject]);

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
      } else if (data.type === 'routeError') {
        onRouteReady?.(null);
      } else if (data.type === 'routeCleared') {
        onRouteReady?.(null);
      }
    } catch (e) {}
  }, [onPin, onRouteReady]);

  return (
    <View style={{ flex: 1 }}>
      <WebView
        ref={webRef}
        source={{ html }}
        style={{ flex: 1 }}
        onMessage={handleMessage}
        onLoadStart={() => setReady(false)}
        onLoadEnd={() => setReady(true)}
        javaScriptEnabled
        domStorageEnabled
        startInLoadingState
        renderLoading={() => (
          <View style={[StyleSheet.absoluteFillObject, { justifyContent: 'center', alignItems: 'center', backgroundColor: '#dde8d0' }]}>
            <ActivityIndicator size="large" color={COLORS.primary} />
            <Text style={{ marginTop: 8, color: COLORS.textMuted, fontSize: 13 }}>Loading map…</Text>
          </View>
        )}
      />
    </View>
  );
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

      {/* Thumbnail — expo-image caches across navigation.
          `headers` bypasses the ngrok free-tier warning page. */}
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

      {/* Info */}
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
          <Text style={[s.listMeta, { color: COLORS.primary, fontWeight: '700', marginTop: 2 }]}>
            ₱{item.entrance_fee} entrance
          </Text>
        ) : null}
        {(item.price ?? 0) > 0 ? (
          <Text style={[s.listMeta, { color: COLORS.primary, fontWeight: '700', marginTop: 2 }]}>
            ₱{item.price}
          </Text>
        ) : null}
      </View>

      {/* Navigate */}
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
// Main Screen
// ─────────────────────────────────────────────────────────────
export default function MapScreen() {
  const insets = useSafeAreaInsets();
  const router = useRouter();

  // ── Added `getRoute` param ────────────────────────────────────────────────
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
  const getRouteTriggered = useRef(false); // ← prevents double-fire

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
          cachedMapboxToken
            ? Promise.resolve({ mapbox_token: cachedMapboxToken })
            : fetch(`${BASE_URL}/config`, { signal: controller.signal }).then(r => r.json()),
          spotsApi.barangays(),
        ]);

        if (controller.signal.aborted) return;

        const spots    = extractList(sR).map((x: any)  => ({ ...x, type: 'spot'    as PinType, image_url: normalizeUrl(x.image_url) }));
        const services = extractList(svR).map((x: any) => ({ ...x, type: 'service' as PinType, image_url: normalizeUrl(x.image_url) }));
        const products = extractList(pR).map((x: any)  => ({ ...x, type: 'product' as PinType, image_url: normalizeUrl(x.image_url) }));

        if (cfgR.status === 'fulfilled') {
          const tok = cfgR.value?.mapbox_token ?? '';
          if (tok) cachedMapboxToken = tok;
          setMapboxToken(tok);
        }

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

  // ── Auto-open popup or auto-trigger route from params ─────────────────────
  useEffect(() => {
    if (!lat || !lng || allItems.length === 0) return;

    const destLat = parseFloat(lat as string);
    const destLng = parseFloat(lng as string);

    // getRoute=true → skip popup, go straight to directions
    if (getRoute === 'true') {
      if (userLat && userLng && mapWebViewRef.current) {
        getRouteTriggered.current = true;
        setRouteDest({ lat: destLat, lng: destLng });
        mapWebViewRef.current.requestRoute(userLat, userLng, destLat, destLng, travelMode);
      }
      // if GPS not ready yet, the effect below handles it
      return;
    }

    // Normal: open pin popup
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

  // ── Fire route once GPS arrives if it wasn't ready on first effect ────────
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

  const goToDetail = (item: MapItem) => {
    closePopup();
    if (item.type === 'spot') router.push(`/(tourist)/spots/${item.id}` as any);
    else router.push(`/(tourist)/browse?tab=${item.type === 'service' ? 'services' : 'products'}` as any);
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
      <ActivityIndicator size="large" color={COLORS.primary} />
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
      <TouchableOpacity style={s.backBtn} onPress={() => router.push('/(tourist)/spots' as any)}>
        <Text style={s.backBtnTxt}>Back to Attractions</Text>
      </TouchableOpacity>
    </View>
  );

  const barangayLabel = barangayFilter === 'all' ? 'All Barangays' : barangayFilter;
  // Only items with coordinates get a pin, so count those — otherwise "9 results" can
  // show 8 pins. Items without a location stay in the list, tagged "No location".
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
          <TouchableOpacity style={s.navFab} onPress={() => router.push('/(tourist)/spots' as any)} activeOpacity={0.85}>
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
            <Ionicons name={showList ? 'map-outline' : 'list-outline'} size={17} color={COLORS.primary} />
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
          <Ionicons name="location-outline" size={14} color={barangayFilter !== 'all' ? COLORS.primary : 'rgba(255,255,255,0.8)'} />
          <Text style={[s.barangayBtnTxt, barangayFilter !== 'all' && s.barangayBtnTxtActive]} numberOfLines={1}>
            {barangayLabel}
          </Text>
          <Ionicons name="chevron-down" size={13} color={barangayFilter !== 'all' ? COLORS.primary : 'rgba(255,255,255,0.8)'} />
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

      {/* Barangay picker modal */}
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
                    {isActive ? <Ionicons name="checkmark-circle" size={16} color={COLORS.primary} /> : null}
                  </TouchableOpacity>
                );
              })}
            </ScrollView>
          </View>
        </TouchableOpacity>
      </Modal>

      <View style={{ flex: 1 }}>
        {/* List view */}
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

        {/* Map view */}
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

          {/* Right-side control stack */}
          <View style={s.ctrlStack}>
            <TouchableOpacity
              style={[s.ctrlBtn, isSatellite && s.ctrlBtnActive]}
              onPress={toggleSatellite}
              activeOpacity={0.85}
            >
              <Ionicons name={isSatellite ? 'map' : 'globe-outline'} size={20} color={isSatellite ? '#fff' : COLORS.primary} />
            </TouchableOpacity>

            <TouchableOpacity style={s.ctrlBtn} onPress={() => mapWebViewRef.current?.fitAll()} activeOpacity={0.85}>
              <Ionicons name="scan-outline" size={20} color={COLORS.primary} />
            </TouchableOpacity>

            {userLat && userLng ? (
              <TouchableOpacity style={s.ctrlBtn} onPress={centerToUser} activeOpacity={0.85}>
                <Ionicons name="locate-outline" size={20} color={COLORS.primary} />
              </TouchableOpacity>
            ) : null}

            <TouchableOpacity
              style={[s.ctrlBtn, travelDropdownOpen && s.ctrlBtnActive]}
              onPress={() => setTravelDropdownOpen(v => !v)}
              activeOpacity={0.85}
            >
              <Ionicons name={travelModeIcon(travelMode)} size={20} color={travelDropdownOpen ? '#fff' : COLORS.primary} />
            </TouchableOpacity>
          </View>

          {/* Travel mode dropdown */}
          {travelDropdownOpen ? (
            <View style={s.travelDropdown}>
              {(['driving', 'walking', 'cycling'] as const).map(mode => (
                <TouchableOpacity
                  key={mode}
                  style={[s.travelOpt, travelMode === mode && s.travelOptActive]}
                  onPress={() => handleTravelModeChange(mode)}
                  activeOpacity={0.8}
                >
                  <Ionicons name={travelModeIcon(mode)} size={16} color={travelMode === mode ? '#fff' : COLORS.primary} />
                  <Text style={[s.travelOptTxt, travelMode === mode && s.travelOptTxtActive]}>
                    {travelModeLabel(mode)}
                  </Text>
                  {routeInfo && travelMode !== mode ? (
                    <View style={s.recalcBadge}>
                      <Ionicons name="refresh-outline" size={10} color={COLORS.primary} />
                    </View>
                  ) : null}
                </TouchableOpacity>
              ))}
            </View>
          ) : null}

          {/* Route info card */}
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

      {/* Pin popup */}
      {showPopup && selectedItem ? (
        <TouchableOpacity style={s.overlay} activeOpacity={1} onPress={closePopup}>
          <Animated.View style={[s.popup, {
            transform: [{ translateY: popupAnim.interpolate({ inputRange: [0, 1], outputRange: [340, 0] }) }],
            opacity: popupAnim,
          }]}>
            <TouchableOpacity activeOpacity={1}>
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
                    <Ionicons name="ticket-outline" size={14} color={COLORS.primary} />
                    <Text style={s.popupPrice}>₱{selectedItem.entrance_fee} entrance</Text>
                  </View>
                ) : null}
                {(selectedItem.price ?? 0) > 0 ? (
                  <View style={s.popupPriceRow}>
                    <Ionicons name="cash-outline" size={14} color={COLORS.primary} />
                    <Text style={s.popupPrice}>₱{selectedItem.price}</Text>
                  </View>
                ) : null}

                <View style={s.popupActions}>
                  {selectedItem.latitude ? (
                    <TouchableOpacity style={s.actionBtnOutline} onPress={() => openDirections(selectedItem)} activeOpacity={0.8}>
                      <Ionicons name="navigate-outline" size={16} color={COLORS.primary} />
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
                  <TouchableOpacity style={s.actionBtnPrimary} onPress={() => goToDetail(selectedItem)} activeOpacity={0.85}>
                    <LinearGradient colors={COLORS.gradient} style={s.actionBtnPrimaryGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                      <Text style={s.actionBtnPrimaryTxt}>View More</Text>
                      <Ionicons name="arrow-forward" size={14} color="#fff" />
                    </LinearGradient>
                  </TouchableOpacity>
                </View>
              </View>
            </TouchableOpacity>
          </Animated.View>
        </TouchableOpacity>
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
  retryBtn:    { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: COLORS.primary, borderRadius: RADIUS.lg, paddingHorizontal: SPACING.xl, paddingVertical: SPACING.sm, marginTop: SPACING.sm },
  retryBtnTxt: { color: '#fff', fontWeight: '700', fontSize: FONTS.sizes.md },
  backBtn:     { marginTop: SPACING.sm },
  backBtnTxt:  { color: COLORS.primary, fontWeight: '600', fontSize: FONTS.sizes.sm },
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
  typeTabTxtActive: { color: COLORS.primary },
  typeTabDot:       { width: 6, height: 6, borderRadius: 3, marginLeft: 2 },
  barangayBtn:          { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: SPACING.md, paddingVertical: 9, borderRadius: RADIUS.lg, backgroundColor: 'rgba(255,255,255,0.2)', marginTop: 6, borderWidth: 1, borderColor: 'rgba(255,255,255,0.3)' },
  barangayBtnActive:    { backgroundColor: '#fff', borderColor: COLORS.primary },
  barangayBtnTxt:       { flex: 1, fontSize: FONTS.sizes.sm, fontWeight: '600', color: 'rgba(255,255,255,0.9)' },
  barangayBtnTxtActive: { color: COLORS.primary },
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
  ctrlBtnActive: { backgroundColor: COLORS.primary },
  travelDropdown: { position: 'absolute', right: 66, bottom: 170, backgroundColor: '#fff', borderRadius: 12, padding: 6, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.15, shadowRadius: 8, elevation: 6, borderWidth: 0.5, borderColor: 'rgba(0,0,0,0.08)', minWidth: 120 },
  travelOpt:          { flexDirection: 'row', alignItems: 'center', gap: 8, paddingHorizontal: 10, paddingVertical: 9, borderRadius: 8 },
  travelOptActive:    { backgroundColor: COLORS.primary },
  travelOptTxt:       { flex: 1, fontSize: 13, fontWeight: '600', color: COLORS.primary },
  travelOptTxtActive: { color: '#fff' },
  recalcBadge:        { width: 16, height: 16, borderRadius: 8, backgroundColor: COLORS.primary + '20', justifyContent: 'center', alignItems: 'center' },
  routeInfoCard: { position: 'absolute', bottom: 24, left: 14, right: 14, backgroundColor: COLORS.primary, borderRadius: 20, paddingVertical: 12, paddingHorizontal: 14, flexDirection: 'row', alignItems: 'center', gap: 10, shadowColor: '#000', shadowOffset: { width: 0, height: 3 }, shadowOpacity: 0.25, shadowRadius: 8, elevation: 6 },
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
  emptyLink:     { color: COLORS.primary, fontWeight: '700', fontSize: FONTS.sizes.sm },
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
  popupPrice:      { color: COLORS.primary, fontWeight: '700', fontSize: 14 },
  popupActions:        { flexDirection: 'row', gap: 8, marginTop: 14, flexWrap: 'wrap' },
  actionBtnOutline:    { flexDirection: 'row', alignItems: 'center', gap: 5, paddingHorizontal: 14, paddingVertical: 10, borderWidth: 1.5, borderColor: COLORS.primary + '50', borderRadius: 12, backgroundColor: COLORS.primary + '08' },
  actionBtnOutlineTxt: { fontWeight: '700', fontSize: 13, color: COLORS.primary },
  actionBtnPrimary:    { flex: 1, borderRadius: 12, overflow: 'hidden', minWidth: 110 },
  actionBtnPrimaryGrad:{ flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 11, paddingHorizontal: 14 },
  actionBtnPrimaryTxt: { color: '#fff', fontWeight: '700', fontSize: 13 },
});