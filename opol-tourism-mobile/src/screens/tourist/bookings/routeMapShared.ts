import { BASE_URL, spotsApi, servicesApi, productsApi } from '../../../services/api';

// Shared by TransportRoutePickerModal and ViewRouteModal. Everything here
// is cached at module level so reopening either map is instant instead of
// re-downloading the config + three 200-row lists + every landmark photo.

export const IMAGE_FETCH_HEADERS = { 'ngrok-skip-browser-warning': 'true' };

export const PIN_CFG = {
  spot:    { color: '#0e9f6e', icon: '🏖️' },
  service: { color: '#f59e0b', icon: '🛎️' },
  product: { color: '#0e9f6e', icon: '🛍️' },
} as const;

export interface LandmarkPin {
  id: string;
  name: string;
  kind: 'spot' | 'service' | 'product';
  description: string | null;
  barangay: string | null;
  image_url: string | null;
  lat: number;
  lng: number;
  color: string;
  icon: string;
}

export function normalizeImageUrl(url: string | null | undefined): string | null {
  if (!url) return null;
  if (url.startsWith('http')) {
    const apiHost = BASE_URL.replace(/\/api.*$/, '');
    return url.replace(/^https?:\/\/[^/]+/, apiHost);
  }
  return `${BASE_URL.replace(/\/api.*$/, '')}/storage/${url}`;
}

function extractList(result: PromiseSettledResult<any>): any[] {
  if (result.status !== 'fulfilled') return [];
  const data = (result.value as any)?.data;
  if (Array.isArray(data)) return data;
  if (Array.isArray(data?.data)) return data.data;
  return [];
}

// ── Mapbox token (never changes while the app runs) ──────────────────
let tokenCache = '';
let tokenInflight: Promise<string> | null = null;

export function getMapboxToken(): Promise<string> {
  if (tokenCache) return Promise.resolve(tokenCache);
  if (tokenInflight) return tokenInflight;
  tokenInflight = fetch(`${BASE_URL}/config`, { headers: IMAGE_FETCH_HEADERS })
    .then(r => r.json())
    .then(cfg => {
      tokenCache = cfg?.mapbox_token ?? '';
      return tokenCache;
    })
    .catch(() => '')
    .finally(() => { tokenInflight = null; });
  return tokenInflight;
}

// ── Landmark pins (spots / services / products with coordinates) ─────
const PINS_TTL_MS = 10 * 60 * 1000;
let pinsCache: LandmarkPin[] | null = null;
let pinsAt = 0;
let pinsInflight: Promise<LandmarkPin[]> | null = null;

export function loadLandmarkPins(): Promise<LandmarkPin[]> {
  if (pinsCache && Date.now() - pinsAt < PINS_TTL_MS) return Promise.resolve(pinsCache);
  if (pinsInflight) return pinsInflight;

  pinsInflight = Promise.allSettled([
    spotsApi.list({ per_page: 200 }),
    servicesApi.list({ per_page: 200 }),
    productsApi.list({ per_page: 200 }),
  ]).then(([spotsR, svcR, prodR]) => {
    const all = [
      ...extractList(spotsR).map((x: any) => ({ ...x, kind: 'spot' })),
      ...extractList(svcR).map((x: any) => ({ ...x, kind: 'service' })),
      ...extractList(prodR).map((x: any) => ({ ...x, kind: 'product' })),
    ];
    const pins: LandmarkPin[] = [];
    for (const p of all) {
      const lat = Number(p.latitude);
      const lng = Number(p.longitude);
      if (!p.latitude || !p.longitude || !isFinite(lat) || !isFinite(lng)) continue;
      const cfg = PIN_CFG[p.kind as keyof typeof PIN_CFG];
      pins.push({
        id: `${p.kind}-${p.id}`,
        name: p.name,
        kind: p.kind,
        description: p.description ?? null,
        barangay: p.barangay ?? null,
        image_url: normalizeImageUrl(p.image_url),
        lat, lng,
        color: cfg.color,
        icon: cfg.icon,
      });
    }
    // Only cache a useful result — if all three requests failed, let the
    // next open retry instead of serving an empty list for 10 minutes.
    if (pins.length > 0) { pinsCache = pins; pinsAt = Date.now(); }
    return pins;
  }).finally(() => { pinsInflight = null; });

  return pinsInflight;
}

// ── Landmark photos → base64 (CSS backgrounds can't send ngrok header) ─
const dataUriCache = new Map<string, string>();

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

/**
 * Resolves pin photos to data URIs, at most `concurrency` at a time, and
 * reports each finished chunk through `onChunk` (id → data URI) so pins
 * upgrade progressively instead of waiting for every photo. Photos already
 * resolved earlier are reported immediately. `isCancelled` lets the caller
 * stop the loop when the modal closes.
 */
export async function resolvePinImages(
  pins: LandmarkPin[],
  onChunk: (images: Record<string, string>) => void,
  isCancelled: () => boolean,
  concurrency = 4,
) {
  const ready: Record<string, string> = {};
  const todo: LandmarkPin[] = [];
  for (const p of pins) {
    if (!p.image_url) continue;
    const hit = dataUriCache.get(p.image_url);
    if (hit) ready[p.id] = hit; else todo.push(p);
  }
  if (Object.keys(ready).length) onChunk(ready);

  for (let i = 0; i < todo.length; i += concurrency) {
    if (isCancelled()) return;
    const slice = todo.slice(i, i + concurrency);
    const chunk: Record<string, string> = {};
    await Promise.all(slice.map(async p => {
      const url = p.image_url!;
      let uri = dataUriCache.get(url) ?? null;
      if (!uri) {
        uri = await fetchImageAsDataUri(url);
        if (uri) dataUriCache.set(url, uri);
      }
      if (uri) chunk[p.id] = uri;
    }));
    if (isCancelled()) return;
    if (Object.keys(chunk).length) onChunk(chunk);
  }
}