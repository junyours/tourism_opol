import React, { useMemo, useState } from 'react';
import {
  Modal, View, Text, TextInput, TouchableOpacity, FlatList, StyleSheet,
  Platform, KeyboardAvoidingView,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { COUNTRIES } from '../constants/countries';

const T = {
  coral: '#e85d4f', ink: '#2d1f1c', ink3: '#9b7b6e',
  warmWhite: '#fefcf8', sand: '#f0ebe0', border: '#f0e4dc',
};

type Props = {
  visible: boolean;
  selected?: string;
  title?: string;
  sub?: string;
  onSelect: (country: string) => void;
  onClose: () => void;
};

// Searchable "Which country are you from?" picker, shown when the tourist
// chooses "Foreign Country". Reused for the account, companions and profile.
export default function CountryPickerModal({ visible, selected, title, sub, onSelect, onClose }: Props) {
  const [q, setQ] = useState('');
  const list = useMemo(() => {
    const s = q.trim().toLowerCase();
    return s ? COUNTRIES.filter(c => c.toLowerCase().includes(s)) : COUNTRIES;
  }, [q]);

  const close = () => { setQ(''); onClose(); };
  const pick  = (c: string) => { setQ(''); onSelect(c); };

  return (
    <Modal visible={visible} animationType="slide" transparent onRequestClose={close}>
      <View style={s.backdrop}>
        <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={s.sheetWrap}>
          <View style={s.sheet}>
            <View style={s.head}>
              <View style={{ flex: 1 }}>
                <Text style={s.title}>{title ?? 'Which country are you from?'}</Text>
                <Text style={s.sub}>{sub ?? 'Pick your country from the list'}</Text>
              </View>
              <TouchableOpacity onPress={close} hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}>
                <Ionicons name="close" size={22} color={T.ink3} />
              </TouchableOpacity>
            </View>

            <View style={s.searchRow}>
              <Ionicons name="search-outline" size={15} color={T.ink3} style={{ marginRight: 8 }} />
              <TextInput
                style={s.searchInput}
                placeholder="Search country"
                placeholderTextColor={T.ink3}
                value={q}
                onChangeText={setQ}
                autoCorrect={false}
                autoCapitalize="none"
              />
            </View>

            <FlatList
              data={list}
              keyExtractor={c => c}
              keyboardShouldPersistTaps="handled"
              ListEmptyComponent={<Text style={s.empty}>No country found.</Text>}
              renderItem={({ item }) => {
                const on = item === selected;
                return (
                  <TouchableOpacity style={[s.item, on && s.itemOn]} onPress={() => pick(item)} activeOpacity={0.8}>
                    <Text style={[s.itemText, on && s.itemTextOn]}>{item}</Text>
                    {on && <Ionicons name="checkmark-circle" size={16} color={T.coral} />}
                  </TouchableOpacity>
                );
              }}
            />
          </View>
        </KeyboardAvoidingView>
      </View>
    </Modal>
  );
}

const s = StyleSheet.create({
  backdrop:  { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  sheetWrap: { maxHeight: '85%' },
  sheet:     { backgroundColor: T.warmWhite, borderTopLeftRadius: 24, borderTopRightRadius: 24, paddingTop: 18, paddingHorizontal: 20, paddingBottom: 12, height: '100%' },
  head:      { flexDirection: 'row', alignItems: 'center', marginBottom: 12 },
  title:     { fontSize: 16, fontWeight: '800', color: T.ink },
  sub:       { fontSize: 11, color: T.ink3, marginTop: 2 },
  searchRow: { flexDirection: 'row', alignItems: 'center', borderWidth: 1.5, borderColor: T.border, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 10, backgroundColor: '#fff', marginBottom: 8 },
  searchInput: { flex: 1, fontSize: 14, color: T.ink, paddingVertical: 0 },
  item:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 13, paddingHorizontal: 6, borderBottomWidth: 1, borderBottomColor: T.sand },
  itemOn:    { backgroundColor: 'rgba(232,93,79,0.05)' },
  itemText:  { fontSize: 14, color: T.ink },
  itemTextOn:{ color: T.coral, fontWeight: '700' },
  empty:     { textAlign: 'center', color: T.ink3, paddingVertical: 28, fontSize: 13 },
});