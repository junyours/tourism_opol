import axios from 'axios';
import * as SecureStore from 'expo-secure-store';
export { BASE_URL } from './api';
import { BASE_URL } from './api';

const getAuthHeader = async () => {
  const token = await SecureStore.getItemAsync('auth_token');
  return { Authorization: `Bearer ${token}` };
};

export const providerApi = {

  // ── Profile ───────────────────────────────────────────────────────────────
  updateProfile: async (data: { full_name: string; phone?: string; bio?: string }) => {
    const headers = await getAuthHeader();
    return axios.put(`${BASE_URL}/provider/profile`, data, { headers });
  },

  uploadAvatar: async (form: FormData) => {
    const headers = await getAuthHeader();
    return axios.post(`${BASE_URL}/provider/profile/avatar`, form, {
      headers: {
        ...headers,
        'Content-Type': 'multipart/form-data',
      },
    });
  },

  // ── Stats ─────────────────────────────────────────────────────────────────
  getStats: async () => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/stats`, { headers });
  },

  // ── Earnings summary (monthly, 20% in-system / 80% on-hand split) ───────
  getEarnings: async () => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/earnings`, { headers });
  },

  // ── Barangays (public) ────────────────────────────────────────────────────
  getBarangays: async () => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/barangays`, { headers });
  },

  // ── Categories ────────────────────────────────────────────────────────────
  getCategories: async (type?: string) => {
    const headers = await getAuthHeader();
    const params  = type ? { type } : {};
    return axios.get(`${BASE_URL}/provider/categories`, { headers, params });
  },

  // ── Services ──────────────────────────────────────────────────────────────
  getMyServices: async () => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/services`, { headers });
  },

  getArchivedServices: async () => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/services/archived`, { headers });
  },

  getService: async (id: string) => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/services/${id}`, { headers });
  },

  createService: async (formData: FormData) => {
    const headers = await getAuthHeader();
    return axios.post(`${BASE_URL}/provider/services`, formData, {
      headers: {
        ...headers,
        'Content-Type': 'multipart/form-data',
      },
    });
  },

  updateService: async (id: string, data: FormData | Record<string, any>) => {
    const headers = await getAuthHeader();

    if (data instanceof FormData) {
      data.append('_method', 'PUT');
      return axios.post(`${BASE_URL}/provider/services/${id}`, data, {
        headers: {
          ...headers,
          'Content-Type': 'multipart/form-data',
        },
      });
    }

    return axios.put(`${BASE_URL}/provider/services/${id}`, data, { headers });
  },

  archiveService: async (id: string) => {
    const headers = await getAuthHeader();
    return axios.patch(`${BASE_URL}/provider/services/${id}/archive`, {}, { headers });
  },

  restoreService: async (id: string) => {
    const headers = await getAuthHeader();
    return axios.patch(`${BASE_URL}/provider/services/${id}/restore`, {}, { headers });
  },

  // ── Bookings ──────────────────────────────────────────────────────────────
  getMyBookings: async () => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/bookings`, { headers });
  },

  updateBookingStatus: async (id: string, status: string, rejectionReason?: string, serviceId?: string) => {
    const headers = await getAuthHeader();
    return axios.put(
      `${BASE_URL}/provider/bookings/${id}/status`,
      { status, rejection_reason: rejectionReason ?? null, service_id: serviceId ?? null },
      { headers }
    );
  },

  // ── Availability (per-service) ──────────────────────────────
  // Reworked from a provider-account-wide model to per-service — a
  // provider offering both a transportation service and an
  // accommodation service shouldn't have blocking one affect the
  // other at all. period is optional: omitted blocks/restores the
  // whole day; 'morning'/'afternoon' only affects that half, for
  // transportation services specifically.
  getServiceAvailability: async (serviceId: string) => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/services/${serviceId}/availability`, { headers });
  },

  setServiceAvailability: async (serviceId: string, dates: string[], status: 'available' | 'blocked', period?: 'morning' | 'afternoon') => {
    const headers = await getAuthHeader();
    return axios.post(
      `${BASE_URL}/provider/services/${serviceId}/availability`,
      { dates, status, period: period ?? null },
      { headers }
    );
  },
};