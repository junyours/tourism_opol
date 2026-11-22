import axios, { AxiosResponse } from 'axios';
import * as SecureStore from 'expo-secure-store';

// export const BASE_URL = 'http://192.168.254.105:8000/api'; // ← balay wifi
// export const BASE_URL = 'http://10.172.52.74:8000/api'; // ← dabdab wifi
// export const BASE_URL = 'http://10.74.92.74:8000/api'; // ←
export const BASE_URL = 'http://192.168.254.107:8000/api'; // ← wifi
// export const BASE_URL = 'http://192.168.1.48:8000/api'; //
// export const BASE_URL = 'https://crust-divisible-savior.ngrok-free.dev/api'; // ← ngrok (live payment testing)
// export const BASE_URL =
//   process.env.EXPO_PUBLIC_API_URL ?? 'https://suroy-opol.classtrackapp.io/api';
// export const BASE_URL =
//   process.env.EXPO_PUBLIC_API_URL ?? 'https://precious-pink-mantis-38.hostingersite.com/api';
const api = axios.create({
  baseURL: BASE_URL,
  headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
  timeout: 15000,
});

api.interceptors.request.use(async (config) => {
  const token = await SecureStore.getItemAsync('auth_token');
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});

api.interceptors.response.use(
  (res) => res,
  async (err) => {
    if (err.response?.status === 401) {
      await SecureStore.deleteItemAsync('auth_token');
      clearApiCache();
    }

    // One quiet retry for GET requests that failed because the phone's
    // connection blipped (no response at all) or the server was briefly
    // unavailable. GET is safe to repeat; POST/PUT/DELETE are never retried.
    const cfg: any = err.config;
    const status = err.response?.status;
    const blip = (!err.response && err.code === 'ERR_NETWORK') || status === 502 || status === 503 || status === 504;
    if (cfg && (cfg.method || '').toLowerCase() === 'get' && !cfg.__retried && blip) {
      cfg.__retried = true;
      await new Promise((r) => setTimeout(r, 700));
      return api.request(cfg);
    }
    return Promise.reject(err);
  }
);

// ── Short-lived GET cache ───────────────────────────────────────────────
// Public lists (spots, events, packages, guides, categories, barangays)
// were re-downloaded every time a tab or screen opened. cachedGet() keeps
// the last answer for a short time and shares one request between screens
// that ask for the same thing at the same moment.
//   - Pass { fresh: true } (pull-to-refresh) to skip the cache.
//   - The cache is wiped on login, logout and any 401, so one account never
//     sees another account's data.
//   - Every caller gets its own copy of the data, so editing/sorting the
//     result can't corrupt the cache.
type CacheEntry = { at: number; res: AxiosResponse; body: string };
const cache = new Map<string, CacheEntry>();
const inflight = new Map<string, Promise<CacheEntry>>();

const stable = (v: any): string =>
  v && typeof v === 'object'
    ? JSON.stringify(Object.keys(v).sort().reduce((o: any, k) => { o[k] = v[k]; return o; }, {}))
    : String(v ?? '');

export function clearApiCache(urlPrefix?: string) {
  if (!urlPrefix) { cache.clear(); return; }
  for (const k of Array.from(cache.keys())) if (k.startsWith(urlPrefix)) cache.delete(k);
}

// Ratings shown on lists change after a review is saved.
function clearRatingCaches() {
  clearApiCache('/spots'); clearApiCache('/guides'); clearApiCache('/services'); clearApiCache('/packages');
}

export function cachedGet(
  url: string,
  params?: any,
  ttlMs: number = 45_000,
  opts?: { fresh?: boolean },
): Promise<AxiosResponse<any>> {
  const key = url + '?' + stable(params);
  const copy = (e: CacheEntry): AxiosResponse<any> => ({ ...e.res, data: JSON.parse(e.body) });

  const hit = cache.get(key);
  if (!opts?.fresh && hit && Date.now() - hit.at < ttlMs) return Promise.resolve(copy(hit));

  if (!opts?.fresh) {
    const pending = inflight.get(key);
    if (pending) return pending.then(copy);
  }

  const p = api.get(url, { params }).then((res) => {
    const entry: CacheEntry = { at: Date.now(), res, body: JSON.stringify(res.data) };
    cache.set(key, entry);
    return entry;
  });
  inflight.set(key, p);
  const done = () => { if (inflight.get(key) === p) inflight.delete(key); };
  p.then(done, done);
  return p.then(copy);
}

export const authApi = {
  login:            (data: { email: string; password: string }) => { clearApiCache(); return api.post('/auth/login', data); },
  register:         (data: any)                => { clearApiCache(); return api.post('/auth/register', data); },
  logout:           ()                         => { clearApiCache(); return api.post('/auth/logout').finally(() => clearApiCache()); },
  me:               ()                         => api.get('/auth/me'),
  forgotPassword:   (data: { email: string })  => api.post('/auth/forgot-password', data),
  sendOtp:          (data: { email: string })  => api.post('/auth/send-otp', data),
  verifyOtp:        (data: { email: string; otp: string }) => api.post('/auth/verify-otp', data),
  resetPasswordOtp: (data: { email: string; otp: string; password: string; password_confirmation: string }) =>
    api.post('/auth/reset-password-otp', data),
  changePasswordWithOtp: (data: { email: string; otp: string; password: string; password_confirmation: string }) =>
    api.post('/auth/change-password/otp', data),
  changePasswordWithCurrent: (data: { current_password: string; password: string; password_confirmation: string }) =>
    api.post('/auth/change-password/current', data),
  changePasswordFirstLogin: (data: { password: string; password_confirmation: string }) =>
    api.post('/auth/change-password/first-login', data),
};

export const spotsApi = {
  list:       (params?: any, opts?: { fresh?: boolean }) => cachedGet('/spots', params, 45_000, opts),
  show:       (id: string, params?: any)  => api.get(`/spots/${id}`, { params }),
  checkIn:    (id: string, data?: any) => api.post(`/spots/${id}/checkin`, data).then((r) => { clearApiCache('/spots'); return r; }),
  categories: (opts?: { fresh?: boolean }) => cachedGet('/categories', undefined, 600_000, opts),
  barangays:  (opts?: { fresh?: boolean }) => cachedGet('/barangays', undefined, 600_000, opts),
  // Fetches any page of a spot's public reviews (page 1 already comes
  // bundled with show(), so this is really only called for page 2+).
  reviews:    (id: string, page: number) => api.get(`/spots/${id}/reviews`, { params: { page } }),
};

// ── Saved companions & groups ───────────────────────────────────
// Backed by the 'companions' table (persons + named groups). Used by the
// check-in setup modal to offer tap-to-select cards instead of retyping
// companion details every scan, and to let the tourist edit/delete their
// saved companions or manage group membership.
export const companionsApi = {
  list:   ()                      => api.get('/companions'),
  create: (data: any)              => api.post('/companions', data),
  update: (id: string, data: any)  => api.put(`/companions/${id}`, data),
  delete: (id: string)             => api.delete(`/companions/${id}`),
};

export const visitsApi = {
  list:  (params?: any) => api.get('/visits', { params }),
  stats: ()             => api.get('/visits/stats'),
};

export const reviewsApi = {
  store:  (data: any)             => api.post('/reviews', data).then((r) => { clearRatingCaches(); return r; }),
  update: (id: string, data: any) => api.put(`/reviews/${id}`, data).then((r) => { clearRatingCaches(); return r; }),
  mine:   ()                      => api.get('/reviews/mine'),
  delete: (id: string)            => api.delete(`/reviews/${id}`).then((r) => { clearRatingCaches(); return r; }),
  // Preview/reshuffle a random anonymous alias before submitting — shared
  // by both the spot-review and guide-rating forms.
  randomAnonymousName: () => api.get('/reviews/random-anonymous-name'),
};

export const profileApi = {
  show:         ()           => api.get('/profile'),
  update:       (data: any)  => api.put('/profile', data),
  uploadAvatar: (data: any)  => api.post('/profile/avatar', data, {
    headers: { 'Content-Type': 'multipart/form-data' },
  }),
  logs:         ()                        => api.get('/profile/logs'),
  footprint:    (spotId: string | number) => api.get(`/profile/footprint/${spotId}`),
};

export const productsApi = {
  list: (params?: any, opts?: { fresh?: boolean }) => cachedGet('/products', params, 45_000, opts),
  show: (id: string)   => api.get(`/products/${id}`),
};

// ── Events & Activities (read-only for the mobile app) ──────────
// Check-in itself never happens through the app — the QR opens a
// public web page in the phone's own browser (see routes/web.php:
// /events/checkin/{id}), no login involved. These two endpoints only
// power the Home banner and the "See All" list/detail screens.
export const eventsApi = {
  // No params → soonest upcoming/ongoing events first (what the Home
  // screen's EventsBanner uses). Pass { scope: 'past' } for the Past
  // section of the "See All" screen.
  list: (params?: any, opts?: { fresh?: boolean }) => cachedGet('/events', params, 45_000, opts),
  show: (id: string)   => api.get(`/events/${id}`),
  // Which event ids the logged-in tourist is subscribed to — call once
  // per screen load and merge locally; 401s if not logged in (caller
  // should catch and just treat that as "nothing subscribed").
  notifiedIds:   () => api.get('/events/notified-ids'),
  toggleNotify:  (id: string) => api.post(`/events/${id}/notify`),
};

export const notificationsApi = {
  // Paged (20 per page). Response also carries meta.unread_count.
  list:        (page: number = 1) => api.get('/notifications', { params: { page } }),
  // Tiny { count } response - used by Home's background red-dot check.
  unreadCount: ()           => api.get('/notifications/unread-count'),
  markRead:    (id: string) => api.post(`/notifications/${id}/read`),
  markAllRead: ()           => api.post('/notifications/read-all'),
  delete:      (id: string) => api.delete(`/notifications/${id}`),
  deleteAll:   ()           => api.delete('/notifications'),
};

export const servicesApi = {
  list: (params?: any, opts?: { fresh?: boolean }) => cachedGet('/services', params, 45_000, opts),
  show: (id: string)   => api.get(`/services/${id}`),
  // Paginated 10/page (ServiceApiController::reviews()) — matches
  // bookingApi.guideReviews()'s own signature below.
  reviews: (id: string, page: number = 1) => api.get(`/services/${id}/reviews`, { params: { page } }),
};

// ── Packages (public) ─────────────────────────────────────────
export const packagesApi = {
  list: (params?: any, opts?: { fresh?: boolean }) => cachedGet('/packages', params, 45_000, opts),
  show: (id: string)   => api.get(`/packages/${id}`),
  // Range-wide: which dates in [start, end] are blocked for THIS
  // package specifically — because one of its included attractions has
  // a specific_date or recurring_weekday block on that date (see
  // Package::isAvailableOnDate() / TouristBookingApiController::
  // packageBlockedDatesInRange()). Mirrors bookingApi.
  // guidesBlockedInRange()'s one-request-for-the-whole-range shape, but
  // scoped to one package's own attractions rather than guide bookings.
  // Response shape: { blocked_dates: Record<string, string> } — date
  // string → the reason text, so the calendar can show why, not just
  // that a date is unavailable.
  blockedDatesInRange: (id: string, start: string, end: string) =>
    api.get(`/packages/${id}/blocked-dates-in-range`, { params: { start, end } }),
};

// ── Bookings ──────────────────────────────────────────────────
export const bookingApi = {
  // Guides
  guides: (opts?: { fresh?: boolean }) => cachedGet('/guides', undefined, 45_000, opts),

  // Get blocked dates for a specific guide (used to filter unavailable dates)
  guideBlockedDates: (guideId: string) => api.get(`/guides/${guideId}/blocked-dates`),

  // Public review history for a guide (masked tourist names) — shown in
  // the guide detail view before booking. Paginated (10/page) — matches
  // spotsApi.reviews() above. FIX: previously took no page argument at
  // all, silently ignoring it if passed, so every "page 2+" request from
  // GuideDetailModal.tsx was actually just re-fetching page 1 again.
  guideReviews: (guideId: string, page: number = 1) =>
    api.get(`/guides/${guideId}/reviews`, { params: { page } }),

  // Batched: get all guide IDs blocked on a specific date (1 request instead of N)
  guidesBlockedOnDate: (date: string) => api.get('/guides/blocked-on-date', { params: { date } }),

  // Range-wide: get blocked guide ids for EVERY date in [start, end] in one
  // request, so the Date step can show per-date availability counts and
  // gray out fully-booked dates without one request per date.
  guidesBlockedInRange: (start: string, end: string) =>
    api.get('/guides/blocked-in-range', { params: { start, end } }),

  // ── New: available guides across a whole date range, for the
  // multi-day custom booking flow (CustomBookingController::
  // availableGuides()) — distinct from guidesBlockedInRange() above,
  // which just reports raw blocked-date data for the caller to filter
  // itself. This does the filtering server-side and returns
  // ready-to-display guide objects (same shape as guides() above),
  // already excluding anyone with a conflict on even one day in range.
  getAvailableGuidesForCustom: (booking_date: string, end_date: string) =>
    api.get('/bookings/custom/available-guides', { params: { booking_date, end_date } }),

  // Which attractions are closed on which dates across the whole trip
  // range, in one request — same reasoning as getAvailableGuidesForCustom
  // above, so the itinerary step can gray out unavailable attractions
  // the moment the active day changes, without a fresh request each time.
  // Response: { blocked_by_date: { "2026-10-01": { "<spot_id>": "reason" } } }
  getAttractionBlockedDatesInRange: (start_date: string, end_date: string) =>
    api.get('/bookings/custom/attraction-blocked-dates', { params: { start_date, end_date } }),

  // Which dates each service is unavailable across the whole trip
  // range, in one request — lets the services steps gray out services
  // and dates that can't be booked instead of letting the tourist pick
  // them and fail at submit.
  // Response: { services: { "<service_id>": { blocked: [...dates],
  //   morning_blocked: [...], afternoon_blocked: [...] } } }
  getServiceBlockedDatesInRange: (start_date: string, end_date: string) =>
    api.get('/bookings/custom/service-blocked-dates', { params: { start_date, end_date } }),

  // The admin-configurable per-day rate for a custom tour's own
  // itinerary (guide's time + attraction-visiting service, one flat
  // daily charge) — set via the admin's own "Set Custom Tour Daily
  // Rate" button, read here so the booking flow's live price preview
  // reflects the real, current rate rather than a stale hardcoded one.
  getItineraryRate: (opts?: { fresh?: boolean }) => cachedGet('/bookings/custom/itinerary-rate', undefined, 300_000, opts),

  // Drops a declined/unanswered service from a custom tour and takes its
  // cost off the total — the tourist's way out when a provider says no.
  removeCustomService: (id: string, serviceId: string) =>
    api.post(`/bookings/custom/${id}/remove-service`, { service_id: serviceId }),

  // Sends a declined service back to the same provider, optionally with a
  // new date/time/route (anything left out keeps its old value).
  resubmitCustomService: (id: string, serviceId: string, details: Record<string, any> = {}) =>
    api.post(`/bookings/custom/${id}/resubmit-service`, { service_id: serviceId, ...details }),

  // Every booking this tourist has actually PAID for — feeds Payment History.
  // 10 per page; the optional params narrow it on the server, across ALL pages:
  //   page, search, year, month, day  (year/month/day = the date the payment was made)
  paymentHistory: (params?: { page?: number; search?: string; year?: number; month?: number; day?: number }) =>
    api.get('/bookings/payment-history', { params }),

  // Rates the add-on services of a completed custom tour (the guide is rated
  // separately with rate()). Same payload as rateService().
  rateCustomServices: (id: string, data: any) =>
    api.post(`/bookings/custom/${id}/rate-services`, data),

  // Gives up on a whole custom tour (only before it is paid).
  cancelCustom: (id: string) => api.post(`/bookings/custom/${id}/cancel`),

  // A rejected (or auto-rejected) custom tour handed to a DIFFERENT guide.
  changeCustomGuide: (id: string, guideId: string) =>
    api.post(`/bookings/custom/${id}/change-guide`, { tour_guide_id: guideId }),

  // Adds a service to a custom tour, or — with replaceServiceId — swaps a
  // declined/unanswered one for a different service.
  addCustomService: (id: string, serviceId: string, details: Record<string, any> = {}, replaceServiceId?: string) =>
    api.post(`/bookings/custom/${id}/add-service`, {
      service_id: serviceId,
      ...(replaceServiceId ? { replace_service_id: replaceServiceId } : {}),
      ...details,
    }),

  // My bookings list
  mine: () => api.get('/bookings/mine'),

  // Create — Package now uses the draft-payment flow below (no upfront create).
  createCustom:      (data: any) => api.post('/bookings/custom',       data),
  createServiceOnly: (data: any) => api.post('/bookings/service-only', data),

  // ServiceOnlyBookingController::checkAvailability() — advisory only,
  // called while browsing dates before ever submitting the real booking.
  checkServiceAvailability: (data: any) =>
    api.post('/bookings/service-only/check-availability', data),

  // checkAvailabilityRange() — checks a whole visible date range at
  // once (e.g. the 30 dates shown in the grid), so conflicting dates
  // can be grayed out before the tourist ever taps one, rather than
  // finding out only after submitting.
  checkServiceAvailabilityRange: (data: any) =>
    api.post('/bookings/service-only/check-availability-range', data),

  // checkPeriodAvailability() — checks BOTH morning and afternoon at
  // once for a specific date, so the time picker can proactively
  // disable whichever half is blocked before the tourist taps a
  // specific time, rather than only warning after they've picked one.
  checkServicePeriodAvailability: (data: any) =>
    api.post('/bookings/service-only/check-period-availability', data),

  // confirmPayment — sets booking status → 'paid'
  // Custom:       called after guide + providers approve, tourist pays
  // Service Only: called after provider approves, tourist pays
  // (Package no longer uses this — see createPackagePaymentLink / confirmPackageDraft below)
  confirmPayment: (id: string, data?: any) =>
    api.post(`/bookings/${id}/confirm-payment`, data ?? {}),

  // ── Service-only payment (isolated from the shared trio above) ──
  // Fully separate routes/controller (ServiceOnlyBookingController) so
  // the 20%-downpayment logic here can never affect Package/Custom's
  // own payment behavior, which stays on the shared methods above.
  createServicePaymentLink: (id: string) =>
    api.post(`/bookings/service-only/${id}/payment-link`),
  checkServicePaymentStatus: (id: string) =>
    api.post(`/bookings/service-only/${id}/check-payment`),
  confirmServicePayment: (id: string, data?: any) =>
    api.post(`/bookings/service-only/${id}/confirm-payment`, data ?? {}),
  // Separate from the shared `rate()` below (which rates a single
  // guide) — a service_only booking can have multiple services, each
  // rated independently in one submission.
  rateService: (id: string, data: any) =>
    api.post(`/bookings/service-only/${id}/rate`, data),

  // Per-service rejection resolution — resubmits, removes, or cancels
  // the whole booking, distinct from the generic package/custom
  // resubmit() below, which operates on the whole booking's single
  // status rather than one specific service within it.
  resubmitService: (id: string, serviceId: string, details?: any) =>
    api.post(`/bookings/service-only/${id}/resubmit-service`, { service_id: serviceId, ...(details ?? {}) }),
  removeService: (id: string, serviceId: string) =>
    api.post(`/bookings/service-only/${id}/remove-service`, { service_id: serviceId }),
  cancelServiceOnly: (id: string) =>
    api.post(`/bookings/service-only/${id}/cancel`),

  // ── Custom payment (isolated from the shared trio too) ──────────
  // Same reasoning as the service-only pair above — 'accepted' (custom's
  // real post-guide-approval status) never matches the shared
  // createPaymentLink/checkPayment's own status filter, so this stays
  // fully separate rather than risk breaking package's existing flow
  // on the shared methods below.
  createCustomPaymentLink: (id: string) =>
    api.post(`/bookings/custom/${id}/payment-link`),
  checkCustomPaymentStatus: (id: string) =>
    api.post(`/bookings/custom/${id}/check-payment`),

  // Actions
  confirm:  (id: string)            => api.post(`/bookings/${id}/confirm`),
  resubmit: (id: string)            => api.post(`/bookings/${id}/resubmit`),
  rate:     (id: string, data: any) => api.post(`/bookings/${id}/rate`, data),

  // Keep old create for backward compat
  create: (data: any) => api.post('/bookings', data),

// PayMongo
createPaymentLink: (id: string) => api.post(`/bookings/${id}/payment-link`),
checkPayment:      (id: string) => api.post(`/bookings/${id}/check-payment`),

// ── Package draft payment (booking created only after payment) ──
createPackagePaymentLink: (data: any) => api.post('/bookings/package/payment-link', data),
confirmPackageDraft:      (linkId: string) => api.post('/bookings/package/confirm-draft', { link_id: linkId }),
recoverPendingPackagePayments: () => api.get('/bookings/package/recover-pending'),
};

export default api;