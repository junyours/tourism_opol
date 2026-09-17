import React, { useEffect, useState, useRef, useCallback } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity, Modal,
  ActivityIndicator,
} from 'react-native';
import { WebView } from 'react-native-webview';
import { Image } from 'expo-image';
import { Ionicons } from '@expo/vector-icons';
import { BASE_URL, spotsApi, servicesApi, productsApi } from '../../../services/api';
import { COLORS, SPACING, SHADOW } from '../../../constants/theme';

// Read-only counterpart to the tourist-facing TransportRoutePickerModal —
// same Mapbox+WebView pattern for consistency, but no interactive
// tap-to-place pins, no satellite toggle, no route recalculation. Just
// shows the two fixed points the tourist already picked, so the
// provider can inspect the actual route before deciding whether to
// approve a transportation booking. This tourist-facing copy shows the
// tourist their own already-picked route, e.g. to double-check it
// before paying, or just for reference afterward.
function generateReadOnlyRouteHtml(token: string, pickup: { lat: number; lng: number }, destination: { lat: number; lng: number }, contextPins: any[]) {
  const centerLat = (pickup.lat + destination.lat) / 2;
  const centerLng = (pickup.lng + destination.lng) / 2;

  return `
<!DOCTYPE html>
<html>
<head>
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" />
  <script src="https://api.mapbox.com/mapbox-gl-js/v3.3.0/mapbox-gl.js"></script>
  <link href="https://api.mapbox.com/mapbox-gl-js/v3.3.0/mapbox-gl.css" rel="stylesheet" />
  <style>
    body, html, #map { margin: 0; padding: 0; width: 100%; height: 100%; }
    .mapboxgl-ctrl-logo, .mapboxgl-ctrl-attrib { display: none !important; }
    .pin { width: 26px; height: 26px; border-radius: 13px; border: 3px solid #fff; box-shadow: 0 2px 6px rgba(0,0,0,0.3); }
    .pin-pickup { background: #2d6a4f; }
    .pin-dest { background: #e85d4f; }
    .landmark-pin { width: 22px; height: 22px; border-radius: 11px; border: 2px solid #fff; box-shadow: 0 1px 4px rgba(0,0,0,0.3); display: none; align-items: center; justify-content: center; font-size: 11px; }
    .landmark-pin.visible { display: flex; }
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
      zoom: 12,
    });
    map.addControl(new mapboxgl.NavigationControl(), 'bottom-right');

    const pickupEl = document.createElement('div');
    pickupEl.className = 'pin pin-pickup';
    new mapboxgl.Marker({ element: pickupEl }).setLngLat([${pickup.lng}, ${pickup.lat}]).addTo(map);

    const destEl = document.createElement('div');
    destEl.className = 'pin pin-dest';
    new mapboxgl.Marker({ element: destEl }).setLngLat([${destination.lng}, ${destination.lat}]).addTo(map);

    // Stored once computed, so window.fitRoute() (called later from
    // React Native via injectJavaScript, for the "recenter" button) can
    // re-run the exact same fit without needing to refetch directions
    // or recompute bounds from scratch every time it's tapped.
    let routeBounds = null;
    window.fitRoute = function() {
      if (routeBounds) map.fitBounds(routeBounds, { padding: 60, duration: 400 });
    };

    function sendToRN(obj) {
      window.ReactNativeWebView.postMessage(JSON.stringify(obj));
    }

    // Nearby spots/services/products, shown only once toggled on — help
    // the viewer recognize the actual area by known landmarks, rather
    // than just two bare pins and a line. Hidden by default (see the
    // .landmark-pin CSS above); window.toggleLandmarks() is called from
    // React Native via injectJavaScript when the toggle button is tapped.
    const landmarkPins = ${JSON.stringify(contextPins)};
    const landmarkMarkersById = {};
    const landmarkEls = [];
    landmarkPins.forEach(pin => {
      const el = document.createElement('div');
      el.className = 'landmark-pin';
      el.style.backgroundColor = pin.color;
      el.textContent = pin.icon;
      el.addEventListener('click', (e) => {
        e.stopPropagation();
        sendToRN({ type: 'showPinDetails', pin: pin });
      });
      const marker = new mapboxgl.Marker({ element: el }).setLngLat([pin.lng, pin.lat]).addTo(map);
      landmarkMarkersById[pin.id] = marker;
      landmarkEls.push(el);
    });
    let landmarksVisible = false;
    window.toggleLandmarks = function() {
      landmarksVisible = !landmarksVisible;
      landmarkEls.forEach(el => el.classList.toggle('visible', landmarksVisible));
    };

    // Called from React Native (via inject()) once a landmark's photo
    // has resolved to a base64 data URI — swaps the emoji fallback for
    // the real photo in-place. Never touches the WebView's source/HTML
    // itself, so it can't trigger a reload.
    function updatePinImages(images) {
      Object.keys(images).forEach(id => {
        const marker = landmarkMarkersById[id];
        if (!marker) return;
        const el = marker.getElement();
        el.style.backgroundImage = 'url(' + images[id] + ')';
        el.style.backgroundSize = 'cover';
        el.style.backgroundPosition = 'center';
        el.textContent = '';
      });
    }

    function handleRNMessage(event) {
      try {
        const data = JSON.parse(event.data);
        if (data.type === 'updatePinImages') {
          updatePinImages(data.images);
        }
      } catch {}
    }
    window.addEventListener('message', handleRNMessage);
    document.addEventListener('message', handleRNMessage);

    map.on('load', () => {
      // Fetch the actual road route (not just a straight line) so the
      // provider sees the real path — same directions API the tourist's
      // own route picker used to compute the distance in the first
      // place.
      fetch('https://api.mapbox.com/directions/v5/mapbox/driving/${pickup.lng},${pickup.lat};${destination.lng},${destination.lat}?geometries=geojson&access_token=${token}')
        .then(r => r.json())
        .then(data => {
          const route = data.routes?.[0]?.geometry;
          if (!route) return;
          map.addSource('route', { type: 'geojson', data: { type: 'Feature', geometry: route } });
          map.addLayer({
            id: 'route', type: 'line', source: 'route',
            layout: { 'line-join': 'round', 'line-cap': 'round' },
            paint: { 'line-color': '#e85d4f', 'line-width': 4 },
          });
          const bounds = new mapboxgl.LngLatBounds();
          route.coordinates.forEach(c => bounds.extend(c));
          routeBounds = bounds;
          map.fitBounds(bounds, { padding: 60, duration: 0 });
        })
        .catch(() => {
          // Fallback — a straight line is still better than no line at
          // all if the directions API call fails for any reason.
          map.addSource('route', {
            type: 'geojson',
            data: { type: 'Feature', geometry: { type: 'LineString', coordinates: [[${pickup.lng}, ${pickup.lat}], [${destination.lng}, ${destination.lat}]] } },
          });
          map.addLayer({
            id: 'route', type: 'line', source: 'route',
            paint: { 'line-color': '#e85d4f', 'line-width': 3, 'line-dasharray': [2, 2] },
          });
          const bounds = new mapboxgl.LngLatBounds();
          bounds.extend([${pickup.lng}, ${pickup.lat}]);
          bounds.extend([${destination.lng}, ${destination.lat}]);
          routeBounds = bounds;
          map.fitBounds(bounds, { padding: 60, duration: 0 });
        });
    });
  </script>
</body>
</html>`;
}

// Same helpers as the tourist-facing route picker, reused as-is so
// landmark pins look and behave identically from both sides.
function extractList(result: PromiseSettledResult<any>): any[] {
  if (result.status !== 'fulfilled') return [];
  const data = result.value?.data;
  if (Array.isArray(data)) return data;
  if (Array.isArray(data?.data)) return data.data;
  return [];
}

const IMAGE_FETCH_HEADERS = { 'ngrok-skip-browser-warning': 'true' };

function normalizeImageUrl(url: string | null | undefined): string | null {
  if (!url) return null;
  if (url.startsWith('http')) {
    const apiHost = BASE_URL.replace(/\/api.*$/, '');
    return url.replace(/^https?:\/\/[^/]+/, apiHost);
  }
  return `${BASE_URL.replace(/\/api.*$/, '')}/storage/${url}`;
}

// Fetches an image with the ngrok bypass header and converts it to a
// base64 data URI — CSS background-image inside the WebView has no way
// to attach custom headers, so a plain URL request to an ngrok host
// would hit the warning interstitial instead of the real image bytes.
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

const PIN_CFG: Record<string, { color: string; icon: string }> = {
  spot:    { color: '#0e9f6e', icon: '🏖️' },
  service: { color: '#f59e0b', icon: '🛎️' },
  product: { color: '#0e9f6e', icon: '🛍️' },
};

interface RouteData {
  pickup: { lat: number; lng: number };
  destination: { lat: number; lng: number };
  distance_km?: number;
  duration_min?: number;
}

export default function ViewRouteModal({ visible, routeData, onClose }: {
  visible: boolean;
  // Raw meeting_point string from the booking — parsed here so the
  // caller doesn't need to know or care about the JSON-in-a-repurposed-
  // column detail.
  routeData: string | null | undefined;
  onClose: () => void;
}) {
  const [mapboxToken, setMapboxToken] = useState('');
  const [loading, setLoading] = useState(true);
  const webViewRef = useRef<WebView>(null);
  const [landmarkPins, setLandmarkPins] = useState<any[]>([]);
  const [showLandmarks, setShowLandmarks] = useState(false);
  // Cache of resolved image_url -> base64 data URI — same pattern as
  // the tourist-facing route picker, so re-renders don't re-fetch
  // images already resolved.
  const dataUriCache = useRef<Map<string, string>>(new Map());
  const [resolvedImageMap, setResolvedImageMap] = useState<Map<string, string>>(new Map());
  const [selectedPin, setSelectedPin] = useState<any>(null);

  useEffect(() => {
    if (!visible) return;
    setLoading(true);
    setShowLandmarks(false);
    fetch(`${BASE_URL}/config`)
      .then(r => r.json())
      .then(cfg => setMapboxToken(cfg?.mapbox_token ?? ''))
      .catch(() => setMapboxToken(''))
      .finally(() => setLoading(false));

    // Landmarks are fetched once per modal open, alongside the token —
    // not lazy-loaded on first toggle, so tapping the button feels
    // instant rather than waiting on a fresh fetch at that moment.
    Promise.allSettled([
      spotsApi.list({ per_page: 200 }),
      servicesApi.list({ per_page: 200 }),
      productsApi.list({ per_page: 200 }),
    ]).then(([spotsR, svcR, prodR]) => {
      const spots    = extractList(spotsR).map((x: any) => ({ ...x, kind: 'spot' }));
      const services = extractList(svcR).map((x: any)   => ({ ...x, kind: 'service' }));
      const products = extractList(prodR).map((x: any)  => ({ ...x, kind: 'product' }));
      const pins = [...spots, ...services, ...products]
        .filter((p: any) => p.latitude != null && p.longitude != null)
        .map((p: any) => ({
          id: String(p.id),
          name: p.name,
          kind: p.kind,
          description: p.description ?? null,
          barangay: p.barangay ?? null,
          image_url: normalizeImageUrl(p.image_url),
          lat: Number(p.latitude),
          lng: Number(p.longitude),
          color: PIN_CFG[p.kind as keyof typeof PIN_CFG].color,
          icon: PIN_CFG[p.kind as keyof typeof PIN_CFG].icon,
        }));
      setLandmarkPins(pins);
    });
  }, [visible]);

  // Resolves each landmark's image to a base64 data URI — pins render
  // with the emoji fallback immediately, then upgrade to real photos
  // as each resolves, same pattern as the tourist-facing route picker.
  useEffect(() => {
    const urlsToResolve = landmarkPins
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
  }, [landmarkPins]);

  // Dispatches a message into the already-loaded WebView — never
  // touches its source/HTML, so this can't trigger a reload that would
  // undo anything already toggled (like landmark visibility).
  const inject = useCallback((obj: object) => {
    const json = JSON.stringify(JSON.stringify(obj));
    webViewRef.current?.injectJavaScript(`
      (function(){
        var e = new MessageEvent('message', { data: ${json} });
        window.dispatchEvent(e);
        document.dispatchEvent(e);
      })(); true;
    `);
  }, []);

  // Pushes newly-resolved landmark photos into the map as they arrive,
  // keyed by pin id.
  useEffect(() => {
    if (resolvedImageMap.size === 0) return;
    const images: Record<string, string> = {};
    landmarkPins.forEach(p => {
      if (p.image_url && resolvedImageMap.has(p.image_url)) {
        images[p.id] = resolvedImageMap.get(p.image_url)!;
      }
    });
    if (Object.keys(images).length > 0) {
      inject({ type: 'updatePinImages', images });
    }
  }, [resolvedImageMap, landmarkPins, inject]);

  let parsed: RouteData | null = null;
  try {
    parsed = routeData ? JSON.parse(routeData) : null;
  } catch {
    // meeting_point wasn't valid route JSON (e.g. an older booking from
    // before this feature existed, or a genuine plain-text meeting
    // point from a different booking type) — treated as "no route to
    // show" rather than crashing.
    parsed = null;
  }

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <View style={s.overlay}>
        <View style={s.sheet}>
          <View style={s.handle} />
          <View style={s.header}>
            <Text style={s.title}>Selected Route</Text>
            <TouchableOpacity onPress={onClose} style={s.closeBtn}>
              <Ionicons name="close" size={20} color={COLORS.textMuted} />
            </TouchableOpacity>
          </View>

          {!parsed ? (
            <View style={s.emptyState}>
              <Ionicons name="map-outline" size={40} color={COLORS.textMuted} />
              <Text style={s.emptyTxt}>No route information available for this booking.</Text>
            </View>
          ) : (
            <>
              <View style={s.mapWrap}>
                {loading || !mapboxToken ? (
                  <View style={s.mapLoading}>
                    <ActivityIndicator size="large" color={COLORS.primary} />
                  </View>
                ) : (
                  <>
                    <WebView
                      ref={webViewRef}
                      source={{ html: generateReadOnlyRouteHtml(mapboxToken, parsed.pickup, parsed.destination, landmarkPins) }}
                      style={{ flex: 1 }}
                      onMessage={(event) => {
                        try {
                          const data = JSON.parse(event.nativeEvent.data);
                          if (data.type === 'showPinDetails') {
                            setSelectedPin(data.pin);
                          }
                        } catch {}
                      }}
                    />
                    {/* Recenters the map on both pins in one tap — useful
                        after panning/zooming away, to quickly get back
                        to a view showing the whole route at a glance. */}
                    <TouchableOpacity
                      style={s.fitBtn}
                      onPress={() => webViewRef.current?.injectJavaScript('window.fitRoute && window.fitRoute(); true;')}
                      activeOpacity={0.85}
                    >
                      <Ionicons name="scan-outline" size={20} color={COLORS.primary} />
                    </TouchableOpacity>

                    {/* Toggles nearby spots/services/products on the map
                        — helps recognize the actual area by known
                        landmarks, not just two bare pins and a line.
                        Hidden by default; tapping again hides them. */}
                    <TouchableOpacity
                      style={[s.fitBtn, s.landmarkBtn, showLandmarks && s.landmarkBtnActive]}
                      onPress={() => {
                        setShowLandmarks(v => !v);
                        webViewRef.current?.injectJavaScript('window.toggleLandmarks && window.toggleLandmarks(); true;');
                      }}
                      activeOpacity={0.85}
                    >
                      <Ionicons name={showLandmarks ? 'eye-off-outline' : 'business-outline'} size={19} color={showLandmarks ? '#fff' : COLORS.primary} />
                    </TouchableOpacity>
                  </>
                )}
              </View>
              <View style={s.statsRow}>
                <View style={s.statBox}>
                  <Ionicons name="navigate-outline" size={16} color={COLORS.primary} />
                  <Text style={s.statVal}>{(parsed.distance_km ?? 0).toFixed(1)} km</Text>
                </View>
                {parsed.duration_min != null && (
                  <View style={s.statBox}>
                    <Ionicons name="time-outline" size={16} color={COLORS.primary} />
                    <Text style={s.statVal}>{parsed.duration_min} min</Text>
                  </View>
                )}
              </View>
              <View style={s.legendRow}>
                <View style={s.legendItem}>
                  <View style={[s.legendDot, { backgroundColor: '#2d6a4f' }]} />
                  <Text style={s.legendTxt}>Pickup</Text>
                </View>
                <View style={s.legendItem}>
                  <View style={[s.legendDot, { backgroundColor: '#e85d4f' }]} />
                  <Text style={s.legendTxt}>Destination</Text>
                </View>
              </View>
            </>
          )}
        </View>
      </View>

      {/* Landmark details — shown when a spot/service/product pin is
          tapped. Simplified from the tourist-facing route picker's own
          card: no "Use as Pickup/Destination" actions here, since this
          is a read-only view here too, not a picker. */}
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
                <Text style={s.pinCardDesc} numberOfLines={4}>{selectedPin.description}</Text>
              ) : null}
              <TouchableOpacity style={s.pinCardCloseBtn} onPress={() => setSelectedPin(null)}>
                <Text style={s.pinCardCloseBtnTxt}>Close</Text>
              </TouchableOpacity>
            </View>
          </TouchableOpacity>
        </TouchableOpacity>
      </Modal>
    </Modal>
  );
}

const s = StyleSheet.create({
  overlay: { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  sheet: { backgroundColor: '#fff', borderTopLeftRadius: 24, borderTopRightRadius: 24, paddingBottom: 24, maxHeight: '92%', ...SHADOW },
  handle: { width: 36, height: 4, borderRadius: 2, backgroundColor: COLORS.border, alignSelf: 'center', marginTop: 10, marginBottom: 8 },
  header: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: SPACING.md, marginBottom: 10 },
  title: { fontSize: 17, fontWeight: '800', color: COLORS.text },
  closeBtn: { width: 32, height: 32, borderRadius: 16, backgroundColor: COLORS.background, justifyContent: 'center', alignItems: 'center' },
  mapWrap: { height: 480, marginHorizontal: SPACING.md, borderRadius: 16, overflow: 'hidden', position: 'relative' },
  mapLoading: { flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: COLORS.background },
  fitBtn: { position: 'absolute', top: 10, right: 10, width: 38, height: 38, borderRadius: 19, backgroundColor: '#fff', justifyContent: 'center', alignItems: 'center', ...SHADOW },
  landmarkBtn: { top: 56 },
  landmarkBtnActive: { backgroundColor: COLORS.primary },
  statsRow: { flexDirection: 'row', gap: 10, paddingHorizontal: SPACING.md, marginTop: 14 },
  statBox: { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, backgroundColor: COLORS.background, borderRadius: 12, paddingVertical: 12 },
  statVal: { fontSize: 14, fontWeight: '800', color: COLORS.text },
  legendRow: { flexDirection: 'row', justifyContent: 'center', gap: 20, marginTop: 12 },
  legendItem: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  legendDot: { width: 10, height: 10, borderRadius: 5 },
  legendTxt: { fontSize: 12, fontWeight: '600', color: COLORS.textMuted },
  emptyState: { alignItems: 'center', paddingVertical: 50, paddingHorizontal: 30, gap: 12 },
  emptyTxt: { fontSize: 13, color: COLORS.textMuted, textAlign: 'center', lineHeight: 19 },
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
  pinCardCloseBtn: { alignSelf: 'stretch', backgroundColor: COLORS.background, borderRadius: 12, paddingVertical: 12, alignItems: 'center' },
  pinCardCloseBtnTxt: { fontSize: 14, fontWeight: '700', color: COLORS.textMuted },
});