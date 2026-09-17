import { Platform } from 'react-native';

// expo-secure-store has no real implementation on web at all — there's
// no browser equivalent of native secure storage, and its web fallback
// throws ("ExpoSecureStore.default.deleteValueWithKeyAsync is not a
// function") the moment any of its methods are actually called.
//
// It's imported lazily here (only inside the native branch of each
// function below), rather than unconditionally at the top of this
// file, because an earlier version did `import * as SecureStore from
// 'expo-secure-store'` at the top level — and if that module throws
// anything during its OWN evaluation on web (not just when a method is
// called), it cascades upward and can break every module that imports
// this one, including authStore.ts, whose `useAuthStore` export then
// ends up undefined. require()'d this way, the module is never even
// loaded at all on web.
//
// This wrapper exposes the exact same async method names/shapes as
// expo-secure-store itself, so every existing
// `SecureStore.getItemAsync(...)`-style call elsewhere in the app
// keeps working completely unchanged — it just quietly uses
// localStorage instead, whenever running on web specifically.
//
// Security note: localStorage is NOT secure storage (any script on the
// page can read it) — acceptable here only because this is what makes
// the web build functional at all, not a claim that web storage is as
// safe as native SecureStore.
function getNativeSecureStore() {
  return require('expo-secure-store');
}

export async function getItemAsync(key: string): Promise<string | null> {
  if (Platform.OS === 'web') {
    try {
      return window.localStorage.getItem(key);
    } catch {
      return null;
    }
  }
  return getNativeSecureStore().getItemAsync(key);
}

export async function setItemAsync(key: string, value: string): Promise<void> {
  if (Platform.OS === 'web') {
    try {
      window.localStorage.setItem(key, value);
    } catch {
      // Non-fatal — e.g. private browsing mode blocking storage access.
    }
    return;
  }
  return getNativeSecureStore().setItemAsync(key, value);
}

export async function deleteItemAsync(key: string): Promise<void> {
  if (Platform.OS === 'web') {
    try {
      window.localStorage.removeItem(key);
    } catch {
      // Non-fatal.
    }
    return;
  }
  return getNativeSecureStore().deleteItemAsync(key);
}