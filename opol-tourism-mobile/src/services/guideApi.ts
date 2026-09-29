import api from './api';

export const guideApi = {
  getProfile: () =>
    api.get('/guide/profile'),

  updateProfile: (data: { full_name: string; phone?: string; bio?: string }) =>
    api.put('/guide/profile', data),

  uploadAvatar: (form: FormData) =>
    api.post('/guide/avatar', form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    }),

  getBookings: (status?: string) =>
    api.get('/guide/bookings', { params: status ? { status } : {} }),

  getUpcomingBookings: () =>
    api.get('/guide/bookings', { params: { upcoming: true } }),

  updateBookingStatus: (
    id: string | number,
    status: 'accepted' | 'rejected' | 'completed' | 'pending_confirmation',
    rejection_reason?: string,
  ) =>
    api.put(`/guide/bookings/${id}/status`, {
      status,
      ...(rejection_reason ? { rejection_reason } : {}),
    }),

  getEarningsSummary: () =>
    api.get('/guide/earnings/summary'),

  getEarningsHistory: () =>
    api.get('/guide/earnings/history'),

  // Salary (20% of package price) + Earning (custom tour itinerary, split
  // 20% in-system / 80% on-hand), grouped by month — a different, more
  // detailed breakdown than getEarningsSummary/getEarningsHistory above,
  // which report a plain monthly total_price sum with no split. Both
  // co-exist: this is what the "Salary & Earnings" screen calls; the
  // two above stay wired to the profile screen's existing cards.
  getEarnings: () =>
    api.get('/guide/earnings'),

  // FIX: previously took no arguments at all — the backend
  // (GuideApiController::ratings()) is already properly paginated
  // (returns reviews_meta.current_page/last_page/total), but this client
  // method never forwarded a page param, so GuideOwnReviewsModal's
  // page-2+ requests were silently just re-fetching page 1 every time.
  // Defaults to 1 so every existing call site (which never passed
  // anything) keeps working exactly as before.
  getMyRatings: (page: number = 1) =>
    api.get('/guide/ratings', { params: { page } }),

  // ── Availability ──────────────────────────────────────────
  // Returns array of { date: 'YYYY-MM-DD', status: 'available' | 'blocked' }.
  // Only 'blocked' dates are actually stored — days with no entry are
  // implicitly available.
  getAvailability: () =>
    api.get('/guide/availability'),

  // Marks one or more dates as available/blocked. Booked dates should
  // never be passed here — the calendar UI prevents that client-side,
  // and the backend's Availability::isAvailable() check independently
  // protects against double-booking regardless.
  setAvailability: (dates: string[], status: 'available' | 'blocked') =>
    api.post('/guide/availability', { dates, status }),
};