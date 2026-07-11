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

  getMyRatings: () =>
    api.get('/guide/ratings'),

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