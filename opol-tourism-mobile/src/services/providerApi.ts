import api, { cachedGet } from './api';
export { BASE_URL } from './api';

// Provider endpoints now go through the shared `api` client (same base URL,
// same auth header, same 401 handling, same 15 s timeout, one quiet retry on
// a network blip) instead of building a raw axios request - and re-reading
// the token from storage - on every call. Endpoints and responses unchanged.
const multipart = { headers: { 'Content-Type': 'multipart/form-data' } };

export const providerApi = {

  // ── Profile ───────────────────────────────────────────────────────────────
  updateProfile: (data: { full_name: string; phone?: string; bio?: string }) =>
    api.put('/provider/profile', data),

  uploadAvatar: (form: FormData) =>
    api.post('/provider/profile/avatar', form, multipart),

  // ── Stats ─────────────────────────────────────────────────────────────────
  getStats: () => api.get('/provider/stats'),

  // ── Earnings summary (monthly, 20% in-system / 80% on-hand split) ───────
  getEarnings: () => api.get('/provider/earnings'),

  // ── Barangays (public, cached 10 min) ─────────────────────────────────────
  getBarangays: () => cachedGet('/barangays', undefined, 600_000),

  // ── Categories (cached 5 min) ─────────────────────────────────────────────
  getCategories: (type?: string) =>
    cachedGet('/provider/categories', type ? { type } : undefined, 300_000),

  // ── Services ──────────────────────────────────────────────────────────────
  getMyServices: () => api.get('/provider/services'),

  getArchivedServices: () => api.get('/provider/services/archived'),

  getService: (id: string) => api.get(`/provider/services/${id}`),

  createService: (formData: FormData) =>
    api.post('/provider/services', formData, multipart),

  updateService: (id: string, data: FormData | Record<string, any>) => {
    if (data instanceof FormData) {
      data.append('_method', 'PUT');
      return api.post(`/provider/services/${id}`, data, multipart);
    }
    return api.put(`/provider/services/${id}`, data);
  },

  archiveService: (id: string) => api.patch(`/provider/services/${id}/archive`, {}),

  restoreService: (id: string) => api.patch(`/provider/services/${id}/restore`, {}),

  // ── Bookings ──────────────────────────────────────────────────────────────
  getMyBookings: () => api.get('/provider/bookings'),

  updateBookingStatus: (id: string, status: string, rejectionReason?: string, serviceId?: string) =>
    api.put(`/provider/bookings/${id}/status`, {
      status,
      rejection_reason: rejectionReason ?? null,
      service_id: serviceId ?? null,
    }),

  // ── Availability (per-service) ──────────────────────────────
  // period is optional: omitted blocks/restores the whole day;
  // 'morning'/'afternoon' only affects that half (transportation services).
  getServiceAvailability: (serviceId: string) =>
    api.get(`/provider/services/${serviceId}/availability`),

  setServiceAvailability: (serviceId: string, dates: string[], status: 'available' | 'blocked', period?: 'morning' | 'afternoon') =>
    api.post(`/provider/services/${serviceId}/availability`, { dates, status, period: period ?? null }),
};