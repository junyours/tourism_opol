import axios from 'axios';
import * as SecureStore from 'expo-secure-store';
import { BASE_URL } from './api';

const getAuthHeader = async () => {
  const token = await SecureStore.getItemAsync('auth_token');
  return { Authorization: `Bearer ${token}` };
};

export const providerApi = {

  getStats: async () => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/stats`, { headers });
  },
  getBarangays: async () => {
  const headers = await getAuthHeader();
  return axios.get(`${BASE_URL}/barangays`, { headers });
},

  getCategories: async (type?: string) => {
    const headers = await getAuthHeader();
    const params  = type ? { type } : {};
    return axios.get(`${BASE_URL}/provider/categories`, { headers, params });
  },

  getMyProducts: async () => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/products`, { headers });
  },

  createProduct: async (data: any) => {
    const headers = await getAuthHeader();
    return axios.post(`${BASE_URL}/provider/products`, data, { headers });
  },

  updateProduct: async (id: string, data: any) => {
    const headers = await getAuthHeader();
    return axios.put(`${BASE_URL}/provider/products/${id}`, data, { headers });
  },

  deleteProduct: async (id: string) => {
    const headers = await getAuthHeader();
    return axios.delete(`${BASE_URL}/provider/products/${id}`, { headers });
  },

  getProduct: async (id: string) => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/products/${id}`, { headers });
  },

  getMyServices: async () => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/services`, { headers });
  },

  createService: async (data: any) => {
    const headers = await getAuthHeader();
    return axios.post(`${BASE_URL}/provider/services`, data, { headers });
  },

  updateService: async (id: string, data: any) => {
    const headers = await getAuthHeader();
    return axios.put(`${BASE_URL}/provider/services/${id}`, data, { headers });
  },

  deleteService: async (id: string) => {
    const headers = await getAuthHeader();
    return axios.delete(`${BASE_URL}/provider/services/${id}`, { headers });
  },

  getService: async (id: string) => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/services/${id}`, { headers });
  },

  getMyBookings: async () => {
    const headers = await getAuthHeader();
    return axios.get(`${BASE_URL}/provider/bookings`, { headers });
  },

  // cancel_reason is now supported
  updateBookingStatus: async (id: string, status: string, cancelReason?: string) => {
    const headers = await getAuthHeader();
    return axios.put(
      `${BASE_URL}/provider/bookings/${id}/status`,
      { status, cancel_reason: cancelReason ?? null },
      { headers }
    );
  },
};
