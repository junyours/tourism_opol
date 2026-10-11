import { create } from 'zustand';
import * as SecureStore from '../utils/secureStorage';
import { authApi } from '../services/api';
import { router } from 'expo-router';

export interface User {
  id:                  string;
  full_name:           string;
  email:               string;
  phone?:              string;
  role:                'tourist' | 'tour_guide' | 'local_provider';
  avatar_url?:         string;
  barangay?:           string;
  barangay_id?:        number;
  bio?:                string;
  must_change_password?: boolean;
  approval_status?:    'pending' | 'approved' | 'rejected';
  rejection_reason?:   string;
}

interface AuthState {
  user:            User | null;
  token:           string | null;
  isLoading:       boolean;
  isAuthenticated: boolean;
  loadStoredAuth:  () => Promise<void>;
  login:           (email: string, password: string) => Promise<void>;
  register:        (data: FormData) => Promise<{ pending?: boolean; registered?: boolean; email?: string }>;
  logout:          () => Promise<void>;
  updateUser:      (data: Partial<User>) => void;
}

export const useAuthStore = create<AuthState>((set, get) => ({
  user:            null,
  token:           null,
  isLoading:       false,
  isAuthenticated: false,

  loadStoredAuth: async () => {
    try {
      const token   = await SecureStore.getItemAsync('auth_token');
      const userStr = await SecureStore.getItemAsync('auth_user');
      if (token && userStr) {
        const user = JSON.parse(userStr) as User;
        set({ token, user, isAuthenticated: true });

        // If local_provider was approved after app restart, route correctly
        if (user.role === 'local_provider') {
          if (user.approval_status === 'pending') {
            setTimeout(() => router.replace({
              pathname: '/(auth)/waiting-approval',
              params:   { email: user.email },
            }), 100);
            return;
          }
          if (user.approval_status === 'rejected') {
            setTimeout(() => router.replace({
              pathname: '/(auth)/rejected',
              params:   { email: user.email, reason: user.rejection_reason ?? '' },
            }), 100);
            return;
          }
        }
      }
    } catch {
      await SecureStore.deleteItemAsync('auth_token');
      await SecureStore.deleteItemAsync('auth_user');
      set({ user: null, token: null, isAuthenticated: false });
    }
  },

  login: async (email, password) => {
    set({ isLoading: true });
    try {
      const res = await authApi.login({ email, password });
      const { token, user } = res.data;

      await SecureStore.setItemAsync('auth_token', token);
      await SecureStore.setItemAsync('auth_user', JSON.stringify(user));
      set({ token, user, isAuthenticated: true });

      if (user.must_change_password) {
        setTimeout(() => router.replace('/(auth)/change-password'), 100);
        return;
      }

      // Normal routing handled by app's root layout
    } catch (err: any) {
      const data           = err.response?.data;
      const approvalStatus = data?.approval_status;

      // Pending — redirect to waiting page silently, no alert
      if (approvalStatus === 'pending') {
        const userEmail = data?.user?.email ?? email;
        if (data?.user) {
          await SecureStore.setItemAsync('pending_user', JSON.stringify(data.user));
        }
        setTimeout(() => router.replace({
          pathname: '/(auth)/waiting-approval',
          params:   { email: userEmail },
        }), 100);
        return;
      }

      // Rejected — redirect to rejected page silently, no alert
      if (approvalStatus === 'rejected') {
        const userEmail = data?.user?.email ?? email;
        setTimeout(() => router.replace({
          pathname: '/(auth)/rejected',
          params:   { email: userEmail, reason: data?.rejection_reason ?? '' },
        }), 100);
        return;
      }

      // All other errors — re-throw so login screen shows the alert
      throw err;
    } finally {
      set({ isLoading: false });
    }
  },

  // Returns { pending: true, email } for local_provider (register screen goes to
  // waiting-approval) or { registered: true } for tourist (success message, then Sign In).
  // Neither stores a token.
  register: async (formData: FormData) => {
    set({ isLoading: true });
    try {
      const { BASE_URL } = require('../services/api');
      const res = await fetch(`${BASE_URL}/auth/register`, {
        method:  'POST',
        headers: { 'Accept': 'application/json' },
        body:    formData,
      });

      const data = await res.json();

      if (!res.ok) {
        const errors = data?.errors;
        const msg = errors
          ? Object.values(errors).flat().join('\n')
          : data?.message ?? 'Registration failed.';
        throw new Error(msg);
      }

      // Local Provider — pending, no token yet
      if (data.approval_status === 'pending') {
        // Store minimal user info so waiting screen can show name
        await SecureStore.setItemAsync('pending_user', JSON.stringify(data.user));
        return { pending: true, email: data.user.email };
      }

      // Tourist — account created, NOT signed in; the register screen shows a
      // success message and sends them to Sign In
      return { registered: true, email: data.user?.email };
    } finally {
      set({ isLoading: false });
    }
  },

  logout: async () => {
    try { await authApi.logout(); } catch {}
    await SecureStore.deleteItemAsync('auth_token');
    await SecureStore.deleteItemAsync('auth_user');
    await SecureStore.deleteItemAsync('pending_user');
    set({ user: null, token: null, isAuthenticated: false });
  },

  updateUser: (data) => {
    const updated = { ...get().user, ...data } as User;
    set({ user: updated });
    SecureStore.setItemAsync('auth_user', JSON.stringify(updated));
  },
}));