import api from './api';

export const guideApi = {
  getProfile: () =>
    api.get('/guide/profile'),

  updateProfile: (data: { full_name: string; phone?: string; bio?: string }) =>
    api.put('/guide/profile', data),

  getBookings: (status?: string) =>
    api.get('/guide/bookings', { params: status ? { status } : {} }),

  getUpcomingBookings: () =>
    api.get('/guide/bookings', { params: { upcoming: true } }),

  updateBookingStatus: (
    id: string | number,
    status: 'accepted' | 'rejected' | 'completed' | 'pending_confirmation',  // ← added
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

  getMyRatings: () =>                    // ← added
    api.get('/guide/ratings'),
};