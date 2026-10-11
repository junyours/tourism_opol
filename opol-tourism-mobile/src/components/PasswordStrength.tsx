import React from 'react';
import { View, Text, StyleSheet } from 'react-native';
import { Ionicons } from '@expo/vector-icons';

const C = {
  coral: '#e85d4f',
  amber: '#e8a13a',
  green: '#2d6a4f',
  track: '#f0e4dc',
  ink3:  '#9b7b6e',
};

export type PasswordCheck = {
  length: boolean;
  upper: boolean;
  number: boolean;
  special: boolean;
};

export function checkPassword(pw: string): PasswordCheck {
  return {
    length:  pw.length >= 8,
    upper:   /[A-Z]/.test(pw),
    number:  /[0-9]/.test(pw),
    special: /[^A-Za-z0-9]/.test(pw),
  };
}

export function isPasswordValid(pw: string): boolean {
  const c = checkPassword(pw);
  return c.length && c.upper && c.number && c.special;
}

/** 0 = empty, 1 = Weak, 2 = Good, 3 = Strong */
export function passwordLevel(pw: string): 0 | 1 | 2 | 3 {
  if (!pw) return 0;
  if (!isPasswordValid(pw)) return 1;
  return pw.length >= 12 ? 3 : 2;
}

const LEVELS = {
  1: { label: 'Weak',   color: C.coral },
  2: { label: 'Good',   color: C.amber },
  3: { label: 'Strong', color: C.green },
} as const;

export default function PasswordStrength({ password }: { password: string }) {
  const level = passwordLevel(password);
  const checks = checkPassword(password);
  const meta = level ? LEVELS[level] : null;

  const rules: { ok: boolean; text: string }[] = [
    { ok: checks.length,  text: 'At least 8 characters' },
    { ok: checks.upper,   text: 'One capital letter (A–Z)' },
    { ok: checks.number,  text: 'One number (0–9)' },
    { ok: checks.special, text: 'One special character (! @ # $ …)' },
  ];

  return (
    <View style={s.wrap}>
      <View style={s.barRow}>
        <View style={s.bars}>
          {[1, 2, 3].map(i => (
            <View
              key={i}
              style={[s.seg, { backgroundColor: meta && level >= i ? meta.color : C.track }]}
            />
          ))}
        </View>
        <Text style={[s.label, { color: meta ? meta.color : C.ink3 }]}>
          {meta ? meta.label : 'Enter a password'}
        </Text>
      </View>

      <View style={s.rules}>
        {rules.map(r => (
          <View key={r.text} style={s.ruleRow}>
            <Ionicons
              name={r.ok ? 'checkmark-circle' : 'ellipse-outline'}
              size={13}
              color={r.ok ? C.green : C.ink3}
            />
            <Text style={[s.ruleText, r.ok && { color: C.green }]}>{r.text}</Text>
          </View>
        ))}
      </View>
    </View>
  );
}

const s = StyleSheet.create({
  wrap:     { marginTop: 8 },
  barRow:   { flexDirection: 'row', alignItems: 'center', gap: 10 },
  bars:     { flex: 1, flexDirection: 'row', gap: 4 },
  seg:      { flex: 1, height: 5, borderRadius: 999 },
  label:    { fontSize: 11, fontWeight: '700', minWidth: 76, textAlign: 'right' },
  rules:    { marginTop: 8, gap: 4 },
  ruleRow:  { flexDirection: 'row', alignItems: 'center', gap: 6 },
  ruleText: { fontSize: 11, color: C.ink3 },
});