import axios from 'axios';
import * as SecureStore from 'expo-secure-store';

// export const BASE_URL = 'http://192.168.254.109:8000/api'; // ← balay wifi
export const BASE_URL = 'http://10.130.68.74:8000/api'; // ← dabdab wifi
  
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
    }
    return Promise.reject(err);
  }
);

export const authApi = {
  login:            (data: { email: string; password: string }) => api.post('/auth/login', data),
  register:         (data: any)                => api.post('/auth/register', data),
  logout:           ()                         => api.post('/auth/logout'),
  me:               ()                         => api.get('/auth/me'),
  forgotPassword:   (data: { email: string })  => api.post('/auth/forgot-password', data),

  sendOtp:          (data: { email: string })  => api.post('/auth/send-otp', data),
  verifyOtp:        (data: { email: string; otp: string }) => api.post('/auth/verify-otp', data),
  resetPasswordOtp: (data: {
    email: string;
    otp: string;
    password: string;
    password_confirmation: string;
  }) => api.post('/auth/reset-password-otp', data),

  changePasswordWithOtp: (data: {
    email: string;
    otp: string;
    password: string;
    password_confirmation: string;
  }) => api.post('/auth/change-password/otp', data),

  changePasswordWithCurrent: (data: {
    current_password: string;
    password: string;
    password_confirmation: string;
  }) => api.post('/auth/change-password/current', data),
};

export const spotsApi = {
  list:       (params?: any)           => api.get('/spots', { params }),
  show:       (id: string)             => api.get(`/spots/${id}`),
  checkIn:    (id: string, data?: any) => api.post(`/spots/${id}/checkin`, data),
  categories: ()                       => api.get('/categories'),
  barangays:  ()                       => api.get('/barangays'),
};

export const visitsApi = {
  list:  (params?: any) => api.get('/visits', { params }),
  stats: ()             => api.get('/visits/stats'),
};

export const reviewsApi = {
  store:  (data: any)             => api.post('/reviews', data),
  update: (id: string, data: any) => api.put(`/reviews/${id}`, data),
  mine:   ()                      => api.get('/reviews/mine'),
  delete: (id: string)            => api.delete(`/reviews/${id}`),
};

export const profileApi = {
  show:         ()           => api.get('/profile'),
  update:       (data: any)  => api.put('/profile', data),
  uploadAvatar: (data: any)  => api.post('/profile/avatar', data, {
    headers: { 'Content-Type': 'multipart/form-data' },
  }),
  logs:         ()                        => api.get('/profile/logs'),               // ← ADDED
  footprint:    (spotId: string | number) => api.get(`/profile/footprint/${spotId}`), // ← ADDED
};

export const productsApi = {
  list: (params?: any) => api.get('/products', { params }),
  show: (id: string)   => api.get(`/products/${id}`),
};

export const eventsApi = {
  list: ()             => api.get('/events'),
  show: (id: string)   => api.get(`/events/${id}`),
};

export const notificationsApi = {
  list:        ()           => api.get('/notifications'),
  markRead:    (id: string) => api.post(`/notifications/${id}/read`),
  markAllRead: ()           => api.post('/notifications/read-all'),
  delete:      (id: string) => api.delete(`/notifications/${id}`),
  deleteAll:   ()           => api.delete('/notifications'),
};

export const servicesApi = {
  list: (params?: any) => api.get('/services', { params }),
  show: (id: string)   => api.get(`/services/${id}`),
};

export const bookingApi = {
  // List all available tour guides (public)
  guides:          ()                      => api.get('/guides'),
  // Create a booking: guide + spot + optional services
  create:          (data: any)             => api.post('/bookings', data),
  // Get current tourist's bookings
  mine:            ()                      => api.get('/bookings/mine'),
  // Tourist confirms tour is done
  confirmComplete: (id: string)            => api.post(`/bookings/${id}/confirm`),
  // Rate a completed booking
  rate:            (id: string, data: any) => api.post(`/bookings/${id}/rate`, data),
};

export default api;