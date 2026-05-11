import axios from 'axios';
import * as SecureStore from 'expo-secure-store';
export { BASE_URL } from './api';
import { BASE_URL } from './api';

const getAuthHeader = async () => {
  const token = await SecureStore.getItemAsync('auth_token');
  return { Authorization: `Bearer ${token}` };
};

export const providerApi = {

  // ── Stats ─────────────────────────────────────────────────────────────────
  getStats: async () => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/stats`, { headers });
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

  // Returns only is_archived = true services
  getArchivedServices: async () => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/services/archived`, { headers });
  },

  getService: async (id: string) => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/services/${id}`, { headers });
  },

  // Multipart form upload (add)
  createService: async (formData: FormData) => {
    const headers = await getAuthHeader();
    return axios.post(`${BASE_URL}/provider/services`, formData, {
      headers: {
        ...headers,
        'Content-Type': 'multipart/form-data',
      },
    });
  },

  // Multipart form upload (edit) — uses POST + _method=PUT for Laravel
  updateService: async (id: string, data: FormData | Record<string, any>) => {
    const headers = await getAuthHeader();

    // If it's a FormData (image update), send as multipart
    if (data instanceof FormData) {
      data.append('_method', 'PUT');
      return axios.post(`${BASE_URL}/provider/services/${id}`, data, {
        headers: {
          ...headers,
          'Content-Type': 'multipart/form-data',
        },
      });
    }

    // Plain JSON (e.g. availability toggle from listings screen)
    return axios.put(`${BASE_URL}/provider/services/${id}`, data, { headers });
  },

  // Archive (soft — hidden from tourists, data preserved)
  archiveService: async (id: string) => {
    const headers = await getAuthHeader();
    return axios.patch(`${BASE_URL}/provider/services/${id}/archive`, {}, { headers });
  },

  // Restore an archived service (sets is_archived = false, is_active = true)
  restoreService: async (id: string) => {
    const headers = await getAuthHeader();
    return axios.patch(`${BASE_URL}/provider/services/${id}/restore`, {}, { headers });
  },

  // ── Bookings ──────────────────────────────────────────────────────────────
  getMyBookings: async () => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/bookings`, { headers });
  },

  updateBookingStatus: async (id: string, status: string, cancelReason?: string) => {
    const headers = await getAuthHeader();
    return axios.put(
      `${BASE_URL}/provider/bookings/${id}/status`,
      { status, cancel_reason: cancelReason ?? null },
      { headers }
    );
  },
};