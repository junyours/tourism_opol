// src/components/ContactModal.tsx
// "Contact Us" bottom sheet: emergency hotlines, other public hotlines,
// Opol Tourism contacts. Compact on purpose so it never needs scrolling.
// Rows with an empty `value` are hidden, so unfilled numbers never show.
import React from 'react';
import {
  View, Text, TouchableOpacity, StyleSheet, Modal,
  TouchableWithoutFeedback, Linking, Alert,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { COLORS } from '../constants/theme';

type Item  = { label: string; value: string; href: string };
type Group = { title: string; icon: string; urgent?: boolean; items: Item[] };

// ── EDIT YOUR CONTACTS HERE ──────────────────────────────────
// Leave value/href as '' to hide a row until you have the real number.
export const CONTACT_GROUPS: Group[] = [
  {
    title: 'Emergency', icon: 'alert-circle', urgent: true,
    items: [
      { label: 'National Emergency Hotline', value: '911',            href: 'tel:911' },
      { label: 'Philippine Red Cross',       value: '143',            href: 'tel:143' },
      { label: 'PNP Hotline',                value: '117',            href: 'tel:117' },
      { label: 'NDRRMC Operations Center',   value: '(02) 8911-1406', href: 'tel:+63289111406' },
      { label: 'Opol MDRRMO',                value: '', href: '' },
      { label: 'Opol Police Station',        value: '', href: '' },
      { label: 'Opol Fire Station (BFP)',    value: '', href: '' },
    ],
  },
  {
    title: 'Other public hotlines', icon: 'call',
    items: [
      { label: 'DOH Health Hotline',  value: '1555', href: 'tel:1555' },
      { label: 'DOT Tourist Hotline', value: '1-3-3', href: 'tel:133' },
      { label: 'Opol Municipal Hall', value: '', href: '' },
      { label: 'Opol Rural Health Unit', value: '', href: '' },
    ],
  },
  {
    title: 'Opol Tourism', icon: 'compass',
    items: [
      { label: 'Contact number', value: '0977 108 7973',                href: 'tel:+639771087973' },
      { label: 'Email',          value: 'Opol.Tourism.Office@gmail.com', href: 'mailto:Opol.Tourism.Office@gmail.com' },
    ],
  },
];

async function open(href: string) {
  try {
    await Linking.openURL(href);
  } catch {
    Alert.alert('Unable to open', href.startsWith('tel:')
      ? 'This device cannot place calls.'
      : 'No email app is set up on this device.');
  }
}

export default function ContactModal({ visible, onClose }: { visible: boolean; onClose: () => void }) {
  const insets = useSafeAreaInsets();

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <TouchableWithoutFeedback onPress={onClose}>
        <View style={s.overlay}>
          <TouchableWithoutFeedback>
            <View style={[s.sheet, { paddingBottom: Math.max(insets.bottom, 12) + 4 }]}>
              <View style={s.handle} />

              <View style={s.header}>
                <Text style={s.title}>Contact Us</Text>
                <TouchableOpacity onPress={onClose} style={s.closeBtn} hitSlop={8}>
                  <Ionicons name="close" size={20} color={COLORS.text} />
                </TouchableOpacity>
              </View>

              {CONTACT_GROUPS.map(g => {
                const items = g.items.filter(i => i.value && i.href);
                if (!items.length) return null;
                const accent = g.urgent ? COLORS.primary : COLORS.textSecondary;
                return (
                  <View key={g.title} style={s.group}>
                    <View style={s.groupHead}>
                      <Ionicons name={g.icon as any} size={13} color={accent} />
                      <Text style={[s.groupTitle, { color: accent }]}>{g.title}</Text>
                    </View>
                    {items.map(i => (
                      <TouchableOpacity
                        key={i.label}
                        style={[s.row, g.urgent && s.rowUrgent]}
                        onPress={() => open(i.href)}
                        activeOpacity={0.7}
                      >
                        <Text style={s.label} numberOfLines={1}>{i.label}</Text>
                        <Text style={[s.value, g.urgent && { color: COLORS.primary }]} numberOfLines={1}>{i.value}</Text>
                      </TouchableOpacity>
                    ))}
                  </View>
                );
              })}

              <Text style={s.note}>In an emergency, call 911 first.</Text>
            </View>
          </TouchableWithoutFeedback>
        </View>
      </TouchableWithoutFeedback>
    </Modal>
  );
}

const s = StyleSheet.create({
  overlay:    { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  sheet:      { backgroundColor: COLORS.white, borderTopLeftRadius: 22, borderTopRightRadius: 22, paddingHorizontal: 16, paddingTop: 10 },
  handle:     { width: 40, height: 4, backgroundColor: COLORS.border, borderRadius: 999, alignSelf: 'center', marginBottom: 10 },
  header:     { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 2 },
  title:      { fontSize: 17, fontWeight: '800', color: COLORS.text },
  closeBtn:   { width: 30, height: 30, borderRadius: 15, backgroundColor: COLORS.sand, justifyContent: 'center', alignItems: 'center' },
  group:      { marginTop: 10 },
  groupHead:  { flexDirection: 'row', alignItems: 'center', gap: 5, marginBottom: 4 },
  groupTitle: { fontSize: 11, fontWeight: '800', letterSpacing: 0.6, textTransform: 'uppercase' },
  row:        { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 10, paddingVertical: 7, paddingHorizontal: 10, marginBottom: 3, borderRadius: 10, borderWidth: 1, borderColor: COLORS.border, backgroundColor: COLORS.white },
  rowUrgent:  { backgroundColor: COLORS.primary + '0D', borderColor: COLORS.primary + '2E' },
  label:      { flex: 1, fontSize: 12.5, fontWeight: '600', color: COLORS.text },
  value:      { fontSize: 12.5, fontWeight: '600', color: COLORS.text, flexShrink: 1, textAlign: 'right' },
  note:       { fontSize: 11, color: COLORS.textMuted, marginTop: 8, textAlign: 'center' },
});