import React, { useEffect, useState, useRef, useCallback, useMemo } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity, Modal,
  ActivityIndicator,
} from 'react-native';
import { WebView } from 'react-native-webview';
import { Image } from 'expo-image';
import { Ionicons } from '@expo/vector-icons';
import { COLORS, SPACING, SHADOW } from '../../src/constants/theme';
import {
  IMAGE_FETCH_HEADERS, getMapboxToken, loadLandmarkPins, resolvePinImages,
  type LandmarkPin,
} from '../../src/services/routeMapShared';

// Read-only counterpart to the tourist-facing TransportRoutePickerModal —
// same Mapbox+WebView pattern for consistency, but no interactive
// tap-to-place pins, no satellite toggle, no route recalculation. Shows the
// two fixed points the tourist already picked.
function generateReadOnlyRouteHtml(token: string, pickup: { lat: number; lng: number }, destination: { lat: number; lng: number }) {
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

    // Landmarks (nearby spots/services/products) are NOT baked into this
    // HTML — they're fetched lazily the first time the viewer toggles them
    // on, then pushed in through setLandmarks(). This keeps the HTML string
    // stable so the WebView never reloads.
    const landmarkMarkersById = {};
    const landmarkEls = [];
    let landmarksVisible = false;
    function setLandmarks(pins) {
      if (landmarkEls.length) return;
      pins.forEach(pin => {
        const el = document.createElement('div');
        el.className = 'landmark-pin' + (landmarksVisible ? ' visible' : '');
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
    }
    // Explicit state (not a flip) — inject() fires handlers twice.
    function setLandmarksVisible(v) {
      landmarksVisible = !!v;
      landmarkEls.forEach(el => el.classList.toggle('visible', landmarksVisible));
    }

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
        if (data.type === 'setLandmarks') setLandmarks(data.pins);
        else if (data.type === 'setLandmarksVisible') setLandmarksVisible(data.visible);
        else if (data.type === 'updatePinImages') updatePinImages(data.images);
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

interface RouteData {
  pickup: { lat: number; lng: number };
  destination: { lat: number; lng: number };
  distance_km?: number;
  duration_min?: number;
}

function parseRoute(routeData: string | null | undefined): RouteData | null {
  if (!routeData) return null;
  try {
    const p = JSON.parse(routeData);
    if (p?.pickup && p?.destination) return p;
    return null;
  } catch {
    // Older bookings / plain-text meeting points: no route to show.
    return null;
  }
}

export default function ViewRouteModal({ visible, routeData, onClose }: {
  visible: boolean;
  // Raw meeting_point string from the booking — parsed here.
  routeData: string | null | undefined;
  onClose: () => void;
}) {
  const [mapboxToken, setMapboxToken] = useState('');
  const [loading, setLoading] = useState(true);
  const webViewRef = useRef<WebView>(null);
  const [webReady, setWebReady] = useState(false);
  const [showLandmarks, setShowLandmarks] = useState(false);
  const [selectedPin, setSelectedPin] = useState<LandmarkPin | null>(null);
  const pinsRef = useRef<LandmarkPin[] | null>(null);   // loaded for this open
  const pinsSentRef = useRef(false);

  const parsed = useMemo(() => parseRoute(routeData), [routeData]);

  // Token comes from a module cache — instant after the first open.
  useEffect(() => {
    if (!visible) return;
    let alive = true;
    setShowLandmarks(false);
    setWebReady(false);
    pinsRef.current = null;
    pinsSentRef.current = false;
    if (!mapboxToken) setLoading(true);
    getMapboxToken().then(t => {
      if (!alive) return;
      setMapboxToken(t);
      setLoading(false);
    });
    return () => { alive = false; };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [visible]);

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

  // Landmarks are fetched only when the viewer first toggles them on —
  // most people never do, so most opens now cost zero extra requests.
  useEffect(() => {
    if (!visible || !webReady) return;
    inject({ type: 'setLandmarksVisible', visible: showLandmarks });
    if (!showLandmarks || pinsSentRef.current) return;

    let cancelled = false;
    (async () => {
      const pins = pinsRef.current ?? await loadLandmarkPins();
      if (cancelled) return;
      pinsRef.current = pins;
      pinsSentRef.current = true;
      inject({ type: 'setLandmarks', pins });
      inject({ type: 'setLandmarksVisible', visible: true });
      resolvePinImages(
        pins,
        (images: Record<string, string>) => inject({ type: 'updatePinImages', images }),
        () => cancelled,
      );
    })();
    return () => { cancelled = true; };
  }, [showLandmarks, webReady, visible, inject]);

  // Stable string → the WebView only loads once per open instead of
  // reloading on every state change (toggle, pin tap, etc.).
  const pLat = parsed?.pickup.lat, pLng = parsed?.pickup.lng;
  const dLat = parsed?.destination.lat, dLng = parsed?.destination.lng;
  const html = useMemo(() => {
    if (!mapboxToken || pLat == null || pLng == null || dLat == null || dLng == null) return '';
    return generateReadOnlyRouteHtml(mapboxToken, { lat: pLat, lng: pLng }, { lat: dLat, lng: dLng });
  }, [mapboxToken, pLat, pLng, dLat, dLng]);

  const onWebMessage = useCallback((event: any) => {
    try {
      const data = JSON.parse(event.nativeEvent.data);
      if (data.type === 'showPinDetails') setSelectedPin(data.pin);
    } catch {}
  }, []);

  const closePin = useCallback(() => setSelectedPin(null), []);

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
                {loading || !mapboxToken || !html ? (
                  <View style={s.mapLoading}>
                    <ActivityIndicator size="large" color={COLORS.primary} />
                  </View>
                ) : (
                  <>
                    <WebView
                      ref={webViewRef}
                      source={{ html }}
                      style={{ flex: 1 }}
                      onLoadEnd={() => setWebReady(true)}
                      onMessage={onWebMessage}
                    />
                    <TouchableOpacity
                      style={s.fitBtn}
                      onPress={() => webViewRef.current?.injectJavaScript('window.fitRoute && window.fitRoute(); true;')}
                      activeOpacity={0.85}
                    >
                      <Ionicons name="scan-outline" size={20} color={COLORS.primary} />
                    </TouchableOpacity>

                    <TouchableOpacity
                      style={[s.fitBtn, s.landmarkBtn, showLandmarks && s.landmarkBtnActive]}
                      onPress={() => setShowLandmarks(v => !v)}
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

      {/* Landmark details — read-only card for a tapped pin. */}
      <Modal visible={!!selectedPin} transparent animationType="slide" onRequestClose={closePin}>
        <TouchableOpacity style={s.pinModalBackdrop} activeOpacity={1} onPress={closePin}>
          <TouchableOpacity activeOpacity={1} style={s.pinCard}>
            <View style={s.pinCardHandle} />

            {selectedPin?.image_url ? (
              <Image
                source={{ uri: selectedPin.image_url, headers: IMAGE_FETCH_HEADERS }}
                style={s.pinCardImg}
                contentFit="cover"
                cachePolicy="memory-disk"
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
              <TouchableOpacity style={s.pinCardCloseBtn} onPress={closePin}>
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