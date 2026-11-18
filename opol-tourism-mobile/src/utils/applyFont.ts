import React from 'react';
import { Text, TextInput, StyleSheet } from 'react-native';

// Quicksand has one font file per weight, and React Native needs the matching
// family name for each one — `fontWeight: '700'` alone would just show the
// Regular file (or a faked bold).
//
// React Native 0.81 (Expo SDK 54) makes <Text> a plain function component, so
// the old "patch Text.render" and "Text.defaultProps" tricks no longer work.
// Instead this wraps the JSX factory once: every <Text>/<TextInput> created
// anywhere in the app gets the right Quicksand family from its own fontWeight,
// with no per-screen edits. A style that sets its own fontFamily (icons,
// monospace, etc.) is left alone.
const FAMILY = {
  light:    'Quicksand_300Light',
  regular:  'Quicksand_400Regular',
  medium:   'Quicksand_500Medium',
  semibold: 'Quicksand_600SemiBold',
  bold:     'Quicksand_700Bold',
};

function familyFor(weight: any): string {
  if (weight === 'bold') return FAMILY.bold;
  const n = parseInt(String(weight), 10);
  if (!n || isNaN(n)) return FAMILY.regular;
  if (n >= 700) return FAMILY.bold;
  if (n >= 600) return FAMILY.semibold;
  if (n >= 500) return FAMILY.medium;
  if (n <= 300) return FAMILY.light;
  return FAMILY.regular;
}

function withFont(props: any) {
  if (!props) return { style: { fontFamily: FAMILY.regular } };
  const flat: any = StyleSheet.flatten(props.style) || {};
  if (flat.fontFamily) return props; // explicit font (icons etc.) — keep it
  const { fontWeight, ...rest } = flat;
  return { ...props, style: { ...rest, fontFamily: familyFor(fontWeight) } };
}

function wrap(fn: any) {
  return function (this: any, type: any, props: any, ...more: any[]) {
    if (type === Text || type === TextInput) props = withFont(props);
    return fn.call(this, type, props, ...more);
  };
}

let applied = false;

export function applyQuicksand() {
  if (applied) return;
  applied = true;
  try {
    const rt: any = require('react/jsx-runtime');
    rt.jsx = wrap(rt.jsx);
    rt.jsxs = wrap(rt.jsxs);
  } catch {}
  try {
    const dev: any = require('react/jsx-dev-runtime');
    if (dev.jsxDEV) dev.jsxDEV = wrap(dev.jsxDEV);
  } catch {}
  try {
    (React as any).createElement = wrap(React.createElement);
  } catch {}
}