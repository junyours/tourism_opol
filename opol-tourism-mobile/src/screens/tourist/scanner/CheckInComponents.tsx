import React, { useState, useEffect, useCallback, useRef } from 'react';
import {
  View, Text, StyleSheet, TouchableOpacity,
  ActivityIndicator, Modal, TextInput, ScrollView, Alert, Animated,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { reviewsApi, companionsApi } from '../../../services/api';
import CountryPickerModal from '../../../components/CountryPickerModal';

export const T = {
  coral:   '#e85d4f',
  coralDk: '#c73e2f',
  success: '#0e9f6e',
  warning: '#f59e0b',
  danger:  '#e85d4f',
  ink:     '#2d1f1c',
  ink3:    '#9b7b6e',
  border:  '#f0e4dc',
  sand:    '#f0ebe0',
  white:   '#ffffff',
  muted:   '#9b7b6e',
};

export const MAX_COMPANIONS = 10;
const PAGE_SIZE = 10;

const ORIGIN_OPTIONS = [
  { value: 'opol',             label: 'Opol (This Municipality)' },
  { value: 'misamis_oriental', label: 'Misamis Oriental (This Province)' },
  { value: 'other_province',   label: 'Other Province' },
  { value: 'foreign',          label: 'Foreign Country' },
];

const SEX_OPTIONS = ['Male', 'Female'];

export function parseQrData(raw: string): string | null {
  const trimmed = raw.trim();
  if (!trimmed) return null;
  if (/^SPOT-.+$/i.test(trimmed)) return trimmed;
  if (/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i.test(trimmed)) return trimmed;
  const urlMatch = trimmed.match(/\/spots\/([a-f0-9-]{36})/i);
  if (urlMatch) return urlMatch[1];
  return null;
}

export type ScanState = 'idle' | 'scanning' | 'success' | 'error';
export type VisitType = 'solo' | 'me_and_companions' | 'others_only';

export interface Companion {
  name: string;
  sex: string;
  origin: string;
  country?: string;
}

export interface SavedPerson {
  id: string;
  type: 'person';
  name: string;
  sex: string;
  origin: string;
  country?: string | null;
  last_used_at?: string | null;
}

export interface GroupMember {
  id: string;
  name: string;
  sex: string;
  origin: string;
  country?: string | null;
}

export interface SavedGroup {
  id: string;
  type: 'group';
  name: string;
  member_ids: string[];
  members: GroupMember[];
  last_used_at?: string | null;
}

export interface ReceiptEntry {
  name: string;
  status: 'checked_in' | 'already_visited';
}

// ── Star Rating ───────────────────────────────────────────────
function StarRating({ rating, onRate }: { rating: number; onRate: (r: number) => void }) {
  return (
    <View style={{ flexDirection: 'row', gap: 8, justifyContent: 'center', marginVertical: 12 }}>
      {[1, 2, 3, 4, 5].map(i => (
        <TouchableOpacity key={i} onPress={() => onRate(i)} activeOpacity={0.7}>
          <Ionicons name={i <= rating ? 'star' : 'star-outline'} size={36} color={i <= rating ? '#fbbf24' : T.border} />
        </TouchableOpacity>
      ))}
    </View>
  );
}

// ── Animated submit button — subtle press-scale for better tactile
// feedback, plus a clear grayed-out disabled state (previously the button
// only visually reacted to `loading`, so a tourist could tap Submit with
// no star rating selected — or with no visitId at all — and only find
// out something was wrong from a raw backend error afterward). ──
function SubmitButton({
  loading, disabled, onPress, label = 'Submit Review',
}: {
  loading: boolean; disabled: boolean; onPress: () => void; label?: string;
}) {
  const scale = useRef(new Animated.Value(1)).current;

  const pressIn  = () => Animated.spring(scale, { toValue: 0.96, useNativeDriver: true, speed: 40, bounciness: 0 }).start();
  const pressOut = () => Animated.spring(scale, { toValue: 1,    useNativeDriver: true, speed: 20, bounciness: 8 }).start();

  return (
    <Animated.View style={{ width: '100%', transform: [{ scale }], marginTop: 8 }}>
      <TouchableOpacity
        onPress={onPress}
        onPressIn={pressIn}
        onPressOut={pressOut}
        disabled={disabled}
        activeOpacity={0.9}
        style={{ borderRadius: 12, overflow: 'hidden' }}
      >
        <LinearGradient
          colors={disabled ? ['#d9d0cb', '#c9beb7'] : [T.coral, T.coralDk]}
          start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
          style={rm.btn}
        >
          {loading ? <ActivityIndicator color={T.white} /> : (
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
              <Ionicons name="send-outline" size={16} color={T.white} />
              <Text style={rm.btnText}>{label}</Text>
            </View>
          )}
        </LinearGradient>
      </TouchableOpacity>
    </Animated.View>
  );
}

// ── Review Modal ──────────────────────────────────────────────
export function ReviewModal({
  visible, spotId, spotName, visitId, onClose, onSubmit,
}: {
  visible: boolean; spotId: string; spotName: string; visitId: string;
  onClose: () => void; onSubmit: () => void;
}) {
  const [rating, setRating]   = useState(0);
  const [comment, setComment] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError]     = useState('');
  const [isAnonymous, setIsAnonymous]     = useState(false);
  const [anonymousName, setAnonymousName] = useState('');
  const [shuffling, setShuffling]         = useState(false);

  const shuffleAnonymousName = async () => {
    setShuffling(true);
    try {
      const res = await reviewsApi.randomAnonymousName();
      setAnonymousName(res.data?.name ?? '');
    } catch {
      // Non-fatal — if this fails, the backend will just generate one
      // server-side instead when the review is actually submitted.
    } finally {
      setShuffling(false);
    }
  };

  // Fetch an initial alias the moment anonymity is turned on, so there's
  // always something to show (and reshuffle) right away.
  useEffect(() => {
    if (isAnonymous && !anonymousName) {
      shuffleAnonymousName();
    }
  }, [isAnonymous]);

  const handleSubmit = async () => {
    if (rating === 0) { setError('Please select a star rating.'); return; }
    if (!visitId) {
      setError('This review link is missing visit details. Please open it from a recent check-in instead.');
      return;
    }
    setLoading(true); setError('');
    try {
      await reviewsApi.store({
        tourist_spot_id: spotId,
        // Ties this review to the specific visit that earned it, so a
        // later separate visit to the same spot can get its own new
        // review instead of overwriting this one.
        visit_id: visitId,
        rating,
        comment: comment.trim() || null,
        is_anonymous: isAnonymous,
        // The exact alias previewed/shuffled to above — sent as-is so
        // what the tourist saw is exactly what gets posted.
        anonymous_name: isAnonymous ? anonymousName : null,
      });
      onSubmit();
    } catch (err: any) {
      setError(err.response?.data?.message ?? 'Failed to submit review.');
    } finally { setLoading(false); }
  };

  return (
    <Modal visible={visible} transparent animationType="slide">
      <View style={rm.overlay}>
        <View style={rm.card}>
          <View style={rm.strip} />
          <ScrollView contentContainerStyle={rm.body} keyboardShouldPersistTaps="handled">
            <TouchableOpacity style={rm.closeBtn} onPress={onClose}>
              <Ionicons name="close" size={18} color={T.muted} />
            </TouchableOpacity>
            <Text style={rm.emoji}>⭐</Text>
            <Text style={rm.title}>Rate Your Visit</Text>
            <Text style={rm.sub}>
              How was your experience at{'\n'}
              <Text style={{ color: T.coral, fontWeight: '700' }}>{spotName}</Text>?
            </Text>
            <StarRating rating={rating} onRate={setRating} />
            {rating > 0 && (
              <Text style={rm.ratingLabel}>{['', 'Poor', 'Fair', 'Good', 'Very Good', 'Excellent'][rating]}</Text>
            )}
            <View style={rm.inputWrap}>
              <TextInput
                style={rm.input}
                placeholder="Share your experience (optional)..."
                placeholderTextColor={T.muted}
                value={comment}
                onChangeText={setComment}
                multiline numberOfLines={4} textAlignVertical="top"
              />
            </View>
            <TouchableOpacity
              style={rm.anonRow}
              onPress={() => setIsAnonymous(p => !p)}
              activeOpacity={0.8}
            >
              <Ionicons
                name={isAnonymous ? 'checkbox' : 'square-outline'}
                size={20}
                color={isAnonymous ? T.coral : T.border}
              />
              <View style={{ flex: 1 }}>
                <Text style={rm.anonTitle}>Post anonymously</Text>
                <Text style={rm.anonSub}>
                  {isAnonymous
                    ? 'Shown under a random tourism-themed name instead of your real name.'
                    : 'Shown with your real name and photo.'}
                </Text>
              </View>
            </TouchableOpacity>

            {isAnonymous && (
              <View style={rm.aliasRow}>
                <View style={{ flex: 1 }}>
                  <Text style={rm.aliasLabel}>You'll appear as</Text>
                  {shuffling ? (
                    <ActivityIndicator size="small" color={T.coral} style={{ marginTop: 4, alignSelf: 'flex-start' }} />
                  ) : (
                    <Text style={rm.aliasName}>{anonymousName || '—'}</Text>
                  )}
                </View>
                <TouchableOpacity
                  style={rm.shuffleBtn}
                  onPress={shuffleAnonymousName}
                  disabled={shuffling}
                  activeOpacity={0.75}
                >
                  <Ionicons name="shuffle" size={16} color={T.coral} />
                  <Text style={rm.shuffleBtnTxt}>Shuffle</Text>
                </TouchableOpacity>
              </View>
            )}

            {!visitId && (
              <View style={rm.warnBanner}>
                <Ionicons name="alert-circle-outline" size={16} color={T.warning} />
                <Text style={rm.warnBannerTxt}>
                  This review link is missing visit details. Please open it from a recent check-in.
                </Text>
              </View>
            )}

            {!!error && <Text style={rm.error}>{error}</Text>}
            <SubmitButton
              loading={loading}
              disabled={loading || rating === 0 || !visitId}
              onPress={handleSubmit}
            />
            <TouchableOpacity style={rm.skipBtn} onPress={onClose}>
              <Text style={rm.skipText}>Maybe Later</Text>
            </TouchableOpacity>
          </ScrollView>
        </View>
      </View>
    </Modal>
  );
}

const rm = StyleSheet.create({
  overlay:     { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  card:        { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, overflow: 'hidden', maxHeight: '90%' },
  strip:       { height: 4, backgroundColor: T.coral },
  body:        { padding: 24, alignItems: 'center', paddingBottom: 40 },
  closeBtn:    { position: 'absolute', top: 12, right: 12, width: 32, height: 32, borderRadius: 16, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  emoji:       { fontSize: 48, marginTop: 8 },
  title:       { fontSize: 22, fontWeight: '800', color: T.ink, marginTop: 8 },
  sub:         { fontSize: 13, color: T.muted, textAlign: 'center', marginTop: 6, lineHeight: 20 },
  ratingLabel: { fontSize: 14, fontWeight: '700', color: T.coral, marginTop: -4 },
  inputWrap:   { width: '100%', borderWidth: 1.5, borderColor: T.border, borderRadius: 12, marginTop: 12, backgroundColor: '#fefcf8' },
  input:       { padding: 12, fontSize: 14, color: T.ink, minHeight: 90 },
  anonRow:     { flexDirection: 'row', alignItems: 'flex-start', gap: 8, width: '100%', marginTop: 12, backgroundColor: T.sand, borderRadius: 10, padding: 10 },
  anonTitle:   { fontSize: 12.5, fontWeight: '700', color: T.ink },
  anonSub:     { fontSize: 10.5, color: T.muted, marginTop: 1, lineHeight: 14 },
  aliasRow:    { flexDirection: 'row', alignItems: 'center', gap: 10, width: '100%', marginTop: 8, backgroundColor: '#fefcf8', borderWidth: 1.5, borderColor: T.coral + '40', borderRadius: 10, padding: 10 },
  aliasLabel:  { fontSize: 10, fontWeight: '700', color: T.muted, textTransform: 'uppercase', letterSpacing: 0.3 },
  aliasName:   { fontSize: 15, fontWeight: '800', color: T.coral, marginTop: 2 },
  shuffleBtn:  { flexDirection: 'row', alignItems: 'center', gap: 4, borderWidth: 1.5, borderColor: T.coral, borderRadius: 20, paddingHorizontal: 10, paddingVertical: 7 },
  shuffleBtnTxt: { fontSize: 11, fontWeight: '700', color: T.coral },
  warnBanner:    { flexDirection: 'row', alignItems: 'flex-start', gap: 8, width: '100%', marginTop: 12, backgroundColor: T.warning + '15', borderRadius: 10, padding: 10 },
  warnBannerTxt: { flex: 1, fontSize: 11.5, color: T.warning, fontWeight: '600', lineHeight: 16 },
  error:       { color: T.danger, fontSize: 12, marginTop: 8, textAlign: 'center' },
  btn:         { paddingVertical: 14, alignItems: 'center', justifyContent: 'center' },
  btnText:     { color: T.white, fontWeight: '700', fontSize: 15 },
  skipBtn:     { marginTop: 12 },
  skipText:    { color: T.muted, fontSize: 13, fontWeight: '600' },
});

// ── Origin Picker ─────────────────────────────────────────────
function OriginPicker({ value, onChange }: { value: string; onChange: (v: string) => void }) {
  const [open, setOpen] = useState(false);
  const selected = ORIGIN_OPTIONS.find(o => o.value === value);
  return (
    <View>
      <TouchableOpacity
        style={[cm.fieldInput, { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }]}
        onPress={() => setOpen(p => !p)}
        activeOpacity={0.8}
      >
        <Text style={{ fontSize: 14, color: value ? T.ink : T.muted, flex: 1 }}>
          {selected ? selected.label : 'Select origin...'}
        </Text>
        <Ionicons name={open ? 'chevron-up' : 'chevron-down'} size={14} color={T.muted} />
      </TouchableOpacity>
      {open && (
        <View style={cm.originDropdown}>
          {ORIGIN_OPTIONS.map(opt => (
            <TouchableOpacity
              key={opt.value}
              style={[cm.originOption, value === opt.value && cm.originOptionActive]}
              onPress={() => { onChange(opt.value); setOpen(false); }}
              activeOpacity={0.8}
            >
              <Text style={[cm.originOptionTxt, value === opt.value && cm.originOptionTxtActive]}>{opt.label}</Text>
              {value === opt.value && <Ionicons name="checkmark" size={14} color={T.coral} />}
            </TouchableOpacity>
          ))}
        </View>
      )}
    </View>
  );
}

function originLabel(value?: string | null): string {
  if (!value) return '—';
  return ORIGIN_OPTIONS.find(o => o.value === value)?.label ?? value;
}

// "Foreign Country · Japan" for foreign people who have a country saved.
function originText(origin?: string | null, country?: string | null): string {
  const base = originLabel(origin);
  return origin === 'foreign' && country ? `${base} · ${country}` : base;
}

// ── Country picker field — shown only when the origin is Foreign ──
function CountryField({ value, onChange }: { value: string; onChange: (c: string) => void }) {
  const [open, setOpen] = useState(false);
  return (
    <View>
      <Text style={cm.fieldLabel}>Country *</Text>
      <TouchableOpacity
        style={[cm.fieldInput, { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }]}
        onPress={() => setOpen(true)}
        activeOpacity={0.8}
      >
        <Text style={{ fontSize: 14, color: value ? T.ink : T.muted, flex: 1 }}>{value || 'Select country...'}</Text>
        <Ionicons name="chevron-down" size={14} color={T.muted} />
      </TouchableOpacity>
      <CountryPickerModal
        visible={open}
        selected={value}
        title="Which country is this person from?"
        sub="Pick the country from the list"
        onSelect={c => { onChange(c); setOpen(false); }}
        onClose={() => setOpen(false)}
      />
    </View>
  );
}

// Origin dropdown + (for Foreign) the country field. Switching to any other
// origin clears the country.
function OriginCountryFields({
  origin, country, onOrigin, onCountry,
}: {
  origin: string; country: string; onOrigin: (v: string) => void; onCountry: (c: string) => void;
}) {
  return (
    <>
      <Text style={cm.fieldLabel}>Origin *</Text>
      <OriginPicker value={origin} onChange={v => { onOrigin(v); if (v !== 'foreign') onCountry(''); }} />
      {origin === 'foreign' && <CountryField value={country} onChange={onCountry} />}
    </>
  );
}

// ── Collapsible section header (chevron + label + count + gear) ─
function SectionHeader({
  label, count, collapsed, onToggleCollapse, onOpenSettings,
}: {
  label: string; count: number; collapsed: boolean;
  onToggleCollapse: () => void; onOpenSettings: () => void;
}) {
  return (
    <View style={sh.row}>
      <TouchableOpacity style={sh.left} onPress={onToggleCollapse} activeOpacity={0.7}>
        <Ionicons name={collapsed ? 'chevron-forward' : 'chevron-down'} size={16} color={T.muted} />
        <Text style={sh.label}>{label}</Text>
        <View style={sh.countPill}><Text style={sh.countTxt}>{count}</Text></View>
      </TouchableOpacity>
      <TouchableOpacity style={sh.gearBtn} onPress={onOpenSettings} activeOpacity={0.7}>
        <Ionicons name="settings-outline" size={17} color={T.muted} />
      </TouchableOpacity>
    </View>
  );
}

const sh = StyleSheet.create({
  row:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 },
  left:     { flexDirection: 'row', alignItems: 'center', gap: 6, flex: 1 },
  label:    { fontSize: 12, fontWeight: '700', color: T.muted, textTransform: 'uppercase', letterSpacing: 0.4 },
  countPill:{ backgroundColor: T.sand, borderRadius: 999, paddingHorizontal: 7, paddingVertical: 1 },
  countTxt: { fontSize: 10, fontWeight: '700', color: T.ink3 },
  gearBtn:  { width: 30, height: 30, borderRadius: 15, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
});

// ── Small search box, reused for Persons and Groups sections ──
function SearchBox({ value, onChange, placeholder }: { value: string; onChange: (v: string) => void; placeholder: string }) {
  return (
    <View style={sb.wrap}>
      <Ionicons name="search-outline" size={15} color={T.muted} />
      <TextInput
        style={sb.input}
        value={value}
        onChangeText={onChange}
        placeholder={placeholder}
        placeholderTextColor={T.muted}
      />
      {value.length > 0 && (
        <TouchableOpacity onPress={() => onChange('')}>
          <Ionicons name="close-circle" size={16} color={T.muted} />
        </TouchableOpacity>
      )}
    </View>
  );
}

const sb = StyleSheet.create({
  wrap:  { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.border, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 8, marginBottom: 10 },
  input: { flex: 1, fontSize: 13, color: T.ink, padding: 0 },
});

function LoadMoreButton({ onPress, remaining }: { onPress: () => void; remaining: number }) {
  return (
    <TouchableOpacity style={lm.btn} onPress={onPress} activeOpacity={0.8}>
      <Ionicons name="chevron-down-circle-outline" size={15} color={T.coral} />
      <Text style={lm.txt}>Load {Math.min(remaining, PAGE_SIZE)} more</Text>
    </TouchableOpacity>
  );
}

const lm = StyleSheet.create({
  btn: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 8, marginTop: 2 },
  txt: { fontSize: 12, fontWeight: '700', color: T.coral },
});

// ── Companion card (person) — tap to select/unselect ──────────
function PersonCard({
  person, selected, onToggle, disabled,
}: {
  person: SavedPerson; selected: boolean; onToggle: () => void; disabled?: boolean;
}) {
  return (
    <TouchableOpacity
      style={[card.wrap, selected && card.wrapSelected]}
      onPress={onToggle}
      disabled={disabled && !selected}
      activeOpacity={0.85}
    >
      <View style={{ flex: 1 }}>
        <Text style={card.name} numberOfLines={1}>{person.name}</Text>
        <Text style={card.meta} numberOfLines={1}>{person.sex || '—'} · {originText(person.origin, person.country)}</Text>
      </View>
      <Ionicons name={selected ? 'checkmark-circle' : 'ellipse-outline'} size={22} color={selected ? T.success : T.border} />
    </TouchableOpacity>
  );
}

// ── Group card — tap to select/unselect the whole group ───────
function GroupCard({
  group, selected, onToggle, disabled,
}: {
  group: SavedGroup; selected: boolean; onToggle: () => void; disabled?: boolean;
}) {
  const memberNames = group.members.map(m => m.name).join(', ') || 'No members';
  return (
    <TouchableOpacity
      style={[card.wrap, selected && card.wrapSelected]}
      onPress={onToggle}
      disabled={disabled && !selected}
      activeOpacity={0.85}
    >
      <View style={card.groupIconWrap}>
        <Ionicons name="people" size={16} color={T.coral} />
      </View>
      <View style={{ flex: 1 }}>
        <Text style={card.name} numberOfLines={1}>{group.name}</Text>
        <Text style={card.meta} numberOfLines={1}>{group.members.length} people · {memberNames}</Text>
      </View>
      <Ionicons name={selected ? 'checkmark-circle' : 'ellipse-outline'} size={22} color={selected ? T.success : T.border} />
    </TouchableOpacity>
  );
}

const card = StyleSheet.create({
  wrap:          { flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: '#fefcf8', borderWidth: 1.5, borderColor: T.border, borderRadius: 12, paddingVertical: 10, paddingHorizontal: 12, marginBottom: 8 },
  wrapSelected:  { borderColor: T.success, backgroundColor: T.success + '0d' },
  name:          { fontSize: 14, fontWeight: '700', color: T.ink },
  meta:          { fontSize: 11, color: T.muted, marginTop: 2 },
  groupIconWrap: { width: 30, height: 30, borderRadius: 15, backgroundColor: T.coral + '15', justifyContent: 'center', alignItems: 'center' },
});

// ── Manage Persons modal ───────────────────────────────────────
function ManagePersonsModal({
  visible, persons, onClose, onEdit, onDelete,
}: {
  visible: boolean; persons: SavedPerson[]; onClose: () => void;
  onEdit: (p: SavedPerson) => void; onDelete: (p: SavedPerson) => void;
}) {
  return (
    <Modal visible={visible} transparent animationType="slide">
      <View style={mm.overlay}>
        <View style={mm.card}>
          <View style={mm.header}>
            <Text style={mm.title}>Manage Companions</Text>
            <TouchableOpacity onPress={onClose}><Ionicons name="close" size={22} color={T.muted} /></TouchableOpacity>
          </View>
          <ScrollView contentContainerStyle={mm.body}>
            {persons.length === 0 && (
              <Text style={mm.empty}>No saved companions yet. They'll appear here after your first check-in with them.</Text>
            )}
            {persons.map(p => (
              <View key={p.id} style={mm.row}>
                <View style={{ flex: 1 }}>
                  <Text style={mm.rowName}>{p.name}</Text>
                  <Text style={mm.rowMeta}>{p.sex || '—'} · {originText(p.origin, p.country)}</Text>
                </View>
                <TouchableOpacity style={mm.iconBtn} onPress={() => onEdit(p)}>
                  <Ionicons name="pencil-outline" size={17} color={T.coral} />
                </TouchableOpacity>
                <TouchableOpacity style={mm.iconBtn} onPress={() => onDelete(p)}>
                  <Ionicons name="trash-outline" size={17} color={T.danger} />
                </TouchableOpacity>
              </View>
            ))}
          </ScrollView>
        </View>
      </View>
    </Modal>
  );
}

// ── Manage Groups modal ────────────────────────────────────────
function ManageGroupsModal({
  visible, groups, onClose, onEdit, onDelete, onCreateNew,
}: {
  visible: boolean; groups: SavedGroup[]; onClose: () => void;
  onEdit: (g: SavedGroup) => void; onDelete: (g: SavedGroup) => void; onCreateNew: () => void;
}) {
  return (
    <Modal visible={visible} transparent animationType="slide">
      <View style={mm.overlay}>
        <View style={mm.card}>
          <View style={mm.header}>
            <Text style={mm.title}>Manage Groups</Text>
            <TouchableOpacity onPress={onClose}><Ionicons name="close" size={22} color={T.muted} /></TouchableOpacity>
          </View>
          <ScrollView contentContainerStyle={mm.body}>
            {groups.length === 0 && (
              <Text style={mm.empty}>No groups yet. Create one to check in your usual companions with a single tap.</Text>
            )}
            {groups.map(g => (
              <View key={g.id} style={mm.row}>
                <View style={{ flex: 1 }}>
                  <Text style={mm.rowName}>{g.name}</Text>
                  <Text style={mm.rowMeta} numberOfLines={1}>
                    {g.members.length} people · {g.members.map(m => m.name).join(', ') || 'No members'}
                  </Text>
                </View>
                <TouchableOpacity style={mm.iconBtn} onPress={() => onEdit(g)}>
                  <Ionicons name="pencil-outline" size={17} color={T.coral} />
                </TouchableOpacity>
                <TouchableOpacity style={mm.iconBtn} onPress={() => onDelete(g)}>
                  <Ionicons name="trash-outline" size={17} color={T.danger} />
                </TouchableOpacity>
              </View>
            ))}
            <TouchableOpacity style={mm.newGroupBtn} onPress={onCreateNew} activeOpacity={0.8}>
              <Ionicons name="add-circle-outline" size={18} color={T.coral} />
              <Text style={mm.newGroupTxt}>New Group</Text>
            </TouchableOpacity>
          </ScrollView>
        </View>
      </View>
    </Modal>
  );
}

const mm = StyleSheet.create({
  overlay:      { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  card:         { backgroundColor: T.white, borderTopLeftRadius: 24, borderTopRightRadius: 24, maxHeight: '80%' },
  header:       { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', padding: 18, borderBottomWidth: 1, borderBottomColor: T.border },
  title:        { fontSize: 17, fontWeight: '800', color: T.ink },
  body:         { padding: 18, paddingBottom: 32 },
  empty:        { fontSize: 13, color: T.muted, textAlign: 'center', paddingVertical: 20, lineHeight: 20 },
  row:          { flexDirection: 'row', alignItems: 'center', gap: 6, paddingVertical: 10, borderBottomWidth: 1, borderBottomColor: T.sand },
  rowName:      { fontSize: 14, fontWeight: '700', color: T.ink },
  rowMeta:      { fontSize: 11, color: T.muted, marginTop: 2 },
  iconBtn:      { width: 34, height: 34, borderRadius: 17, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  newGroupBtn:  { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, borderWidth: 1.5, borderColor: T.coral, borderStyle: 'dashed', borderRadius: 10, paddingVertical: 12, marginTop: 12 },
  newGroupTxt:  { color: T.coral, fontWeight: '700', fontSize: 14 },
});

// ── Edit Person modal ──────────────────────────────────────────
function EditPersonModal({
  visible, person, onClose, onSave,
}: {
  visible: boolean; person: SavedPerson | null; onClose: () => void;
  onSave: (data: { name: string; sex: string; origin: string; country: string }) => void;
}) {
  const [name, setName]     = useState('');
  const [sex, setSex]       = useState('');
  const [origin, setOrigin] = useState('');
  const [country, setCountry] = useState('');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (visible && person) {
      setName(person.name);
      setSex(person.sex ?? '');
      setOrigin(person.origin ?? '');
      setCountry(person.country ?? '');
    }
  }, [visible, person]);

  const handleSave = async () => {
    if (!name.trim() || !sex || !origin) {
      Alert.alert('Missing Info', 'Please fill in name, sex, and origin.');
      return;
    }
    if (origin === 'foreign' && !country) {
      Alert.alert('Missing Info', 'Please select the country.');
      return;
    }
    setSaving(true);
    try { await onSave({ name: name.trim(), sex, origin, country: origin === 'foreign' ? country : '' }); } finally { setSaving(false); }
  };

  return (
    <Modal visible={visible} transparent animationType="slide">
      <View style={em.overlay}>
        <View style={em.card}>
          <View style={em.header}>
            <Text style={em.title}>Edit Companion</Text>
            <TouchableOpacity onPress={onClose}><Ionicons name="close" size={22} color={T.muted} /></TouchableOpacity>
          </View>
          <ScrollView contentContainerStyle={em.body}>
            <Text style={cm.fieldLabel}>Full Name *</Text>
            <TextInput style={cm.fieldInput} value={name} onChangeText={setName} placeholder="Enter full name" placeholderTextColor={T.muted} />

            <Text style={cm.fieldLabel}>Sex *</Text>
            <View style={cm.sexRow}>
              {SEX_OPTIONS.map(opt => (
                <TouchableOpacity
                  key={opt}
                  style={[cm.sexBtn, sex === opt && cm.sexBtnActive]}
                  onPress={() => setSex(opt)}
                  activeOpacity={0.8}
                >
                  <Ionicons name={opt === 'Male' ? 'male' : 'female'} size={14} color={sex === opt ? T.white : T.muted} />
                  <Text style={[cm.sexBtnTxt, sex === opt && cm.sexBtnTxtActive]}>{opt}</Text>
                </TouchableOpacity>
              ))}
            </View>

            <OriginCountryFields origin={origin} country={country} onOrigin={setOrigin} onCountry={setCountry} />

            <TouchableOpacity onPress={handleSave} disabled={saving} activeOpacity={0.88} style={{ borderRadius: 12, overflow: 'hidden', marginTop: 20 }}>
              <LinearGradient colors={[T.coral, T.coralDk]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={cm.scanBtn}>
                {saving ? <ActivityIndicator color={T.white} /> : <Text style={cm.scanBtnTxt}>Save Changes</Text>}
              </LinearGradient>
            </TouchableOpacity>
          </ScrollView>
        </View>
      </View>
    </Modal>
  );
}

// ── Edit / Create Group modal ─────────────────────────────────
function EditGroupModal({
  visible, group, persons, onClose, onSave,
}: {
  visible: boolean; group: SavedGroup | 'new' | null; persons: SavedPerson[];
  onClose: () => void;
  onSave: (data: {
    name: string;
    memberIds: string[];
    updates: Record<string, { name: string; sex: string; origin: string; country: string }>;
    news: { slotId: string; fields: { name: string; sex: string; origin: string; country: string } }[];
  }) => void;
}) {
  const [name, setName]           = useState('');
  const [memberIds, setMemberIds] = useState<Set<string>>(new Set());
  const [personFields, setPersonFields] = useState<Record<string, { name: string; sex: string; origin: string; country: string }>>({});
  const [newPeople, setNewPeople] = useState<{ name: string; sex: string; origin: string; country: string }[]>([]);
  const [saving, setSaving] = useState(false);

  const isNew = group === 'new';

  useEffect(() => {
    if (!visible) return;
    const initialIds = group && group !== 'new' ? new Set(group.member_ids) : new Set<string>();
    setName(group && group !== 'new' ? group.name : '');
    setMemberIds(initialIds);
    setNewPeople([]);

    const seeded: Record<string, { name: string; sex: string; origin: string; country: string }> = {};
    persons.forEach(p => { seeded[p.id] = { name: p.name, sex: p.sex ?? '', origin: p.origin ?? '', country: p.country ?? '' }; });
    setPersonFields(seeded);
  }, [visible, group, persons]);

  const toggleMember = (id: string) => {
    setMemberIds(prev => {
      const next = new Set(prev);
      if (next.has(id)) next.delete(id); else next.add(id);
      return next;
    });
  };

  const updatePersonField = (id: string, field: 'name' | 'sex' | 'origin' | 'country', value: string) => {
    setPersonFields(prev => ({ ...prev, [id]: { ...prev[id], [field]: value } }));
  };

  const addNewPerson = () => setNewPeople(prev => [...prev, { name: '', sex: '', origin: '', country: '' }]);
  const updateNewPerson = (index: number, field: 'name' | 'sex' | 'origin' | 'country', value: string) =>
    setNewPeople(prev => prev.map((p, i) => i === index ? { ...p, [field]: value } : p));
  const removeNewPerson = (index: number) => setNewPeople(prev => prev.filter((_, i) => i !== index));

  const namesMatch = (a: string, b: string) => a.trim().toLowerCase() === b.trim().toLowerCase();

  const handleSave = async () => {
    if (!name.trim()) { Alert.alert('Missing Name', 'Please name this group.'); return; }
    for (let i = 0; i < newPeople.length; i++) {
      const p = newPeople[i];
      if (!p.name.trim() || !p.sex || !p.origin) {
        Alert.alert('Missing Info', `Please fill in name, sex, and origin for new companion ${i + 1}.`);
        return;
      }
      if (p.origin === 'foreign' && !p.country) {
        Alert.alert('Missing Info', `Please select the country for new companion ${i + 1}.`);
        return;
      }
    }
    for (const id of Array.from(memberIds)) {
      const f = personFields[id];
      if (f && f.origin === 'foreign' && !f.country) {
        Alert.alert('Missing Info', `Please select the country for ${f.name || 'a foreign member'}.`);
        return;
      }
    }
    if (memberIds.size === 0 && newPeople.length === 0) {
      Alert.alert('No Members', 'Please select or add at least one companion for this group.');
      return;
    }

    const updates: Record<string, { name: string; sex: string; origin: string; country: string }> = {};
    const news: { slotId: string; fields: { name: string; sex: string; origin: string; country: string } }[] = [];
    const finalMemberIds: string[] = [];

    memberIds.forEach(id => {
      const original = persons.find(p => p.id === id);
      const current   = personFields[id];
      if (!original || !current) { finalMemberIds.push(id); return; }

      const nameChanged = !namesMatch(current.name, original.name);
      if (nameChanged) {
        news.push({ slotId: id, fields: current });
        finalMemberIds.push(`__new__:${id}`);
      } else {
        const sexOrOriginChanged = current.sex !== (original.sex ?? '') || current.origin !== (original.origin ?? '') || current.country !== (original.country ?? '');
        if (sexOrOriginChanged) updates[id] = current;
        finalMemberIds.push(id);
      }
    });

    newPeople.forEach((p, i) => {
      const slotId = `direct-${i}`;
      news.push({ slotId, fields: p });
      finalMemberIds.push(`__new__:${slotId}`);
    });

    setSaving(true);
    try { await onSave({ name: name.trim(), memberIds: finalMemberIds, updates, news }); } finally { setSaving(false); }
  };

  return (
    <Modal visible={visible} transparent animationType="slide">
      <View style={em.overlay}>
        <View style={em.card}>
          <View style={em.header}>
            <Text style={em.title}>{isNew ? 'New Group' : 'Edit Group'}</Text>
            <TouchableOpacity onPress={onClose}><Ionicons name="close" size={22} color={T.muted} /></TouchableOpacity>
          </View>
          <ScrollView contentContainerStyle={em.body}>
            <Text style={cm.fieldLabel}>Group Name *</Text>
            <TextInput style={cm.fieldInput} value={name} onChangeText={setName} placeholder="e.g. My Family" placeholderTextColor={T.muted} />

            <Text style={[cm.fieldLabel, { marginTop: 16 }]}>Members *</Text>
            {persons.length === 0 && (
              <Text style={mm.empty}>You don't have any saved companions yet. Add a new one below, or check in with someone first.</Text>
            )}

            {persons.map(p => {
              const checked = memberIds.has(p.id);
              return (
                <TouchableOpacity
                  key={p.id}
                  style={[card.wrap, checked && card.wrapSelected]}
                  onPress={() => toggleMember(p.id)}
                  activeOpacity={0.85}
                >
                  <View style={{ flex: 1 }}>
                    <Text style={card.name} numberOfLines={1}>{p.name}</Text>
                    <Text style={card.meta} numberOfLines={1}>{p.sex || '—'} · {originText(p.origin, p.country)}</Text>
                  </View>
                  <Ionicons name={checked ? 'checkmark-circle' : 'ellipse-outline'} size={22} color={checked ? T.success : T.border} />
                </TouchableOpacity>
              );
            })}

            <Text style={[cm.fieldLabel, { marginTop: 20 }]}>Selected Member Details</Text>
            {memberIds.size === 0 && newPeople.length === 0 && (
              <Text style={mm.empty}>No one selected yet — tap a companion above or add a new one below.</Text>
            )}

            {Array.from(memberIds).map(id => {
              const original = persons.find(p => p.id === id);
              if (!original) return null;
              const fields = personFields[id] ?? { name: original.name, sex: original.sex ?? '', origin: original.origin ?? '', country: original.country ?? '' };
              const nameDiffers = !namesMatch(fields.name, original.name);
              return (
                <View key={id} style={cm.companionCard}>
                  <View style={cm.companionHeader}>
                    <Text style={cm.companionNum}>{original.name}</Text>
                    <TouchableOpacity onPress={() => toggleMember(id)}>
                      <Ionicons name="close-circle" size={20} color={T.danger} />
                    </TouchableOpacity>
                  </View>

                  <Text style={cm.fieldLabel}>Full Name *</Text>
                  <TextInput
                    style={cm.fieldInput}
                    value={fields.name}
                    onChangeText={v => updatePersonField(id, 'name', v)}
                    placeholder="Enter full name"
                    placeholderTextColor={T.muted}
                  />
                  {nameDiffers && (
                    <Text style={gm.newPersonNote}>
                      This will be saved as a new companion — "{original.name}"'s saved info stays unchanged.
                    </Text>
                  )}

                  <Text style={cm.fieldLabel}>Sex *</Text>
                  <View style={cm.sexRow}>
                    {SEX_OPTIONS.map(opt => (
                      <TouchableOpacity
                        key={opt}
                        style={[cm.sexBtn, fields.sex === opt && cm.sexBtnActive]}
                        onPress={() => updatePersonField(id, 'sex', opt)}
                        activeOpacity={0.8}
                      >
                        <Ionicons name={opt === 'Male' ? 'male' : 'female'} size={14} color={fields.sex === opt ? T.white : T.muted} />
                        <Text style={[cm.sexBtnTxt, fields.sex === opt && cm.sexBtnTxtActive]}>{opt}</Text>
                      </TouchableOpacity>
                    ))}
                  </View>

                  <OriginCountryFields
                    origin={fields.origin}
                    country={fields.country}
                    onOrigin={v => updatePersonField(id, 'origin', v)}
                    onCountry={v => updatePersonField(id, 'country', v)}
                  />
                </View>
              );
            })}

            {newPeople.map((p, index) => (
              <View key={index} style={cm.companionCard}>
                <View style={cm.companionHeader}>
                  <Text style={cm.companionNum}>New Person {index + 1}</Text>
                  <TouchableOpacity onPress={() => removeNewPerson(index)}>
                    <Ionicons name="close-circle" size={20} color={T.danger} />
                  </TouchableOpacity>
                </View>

                <Text style={cm.fieldLabel}>Full Name *</Text>
                <TextInput
                  style={cm.fieldInput}
                  value={p.name}
                  onChangeText={v => updateNewPerson(index, 'name', v)}
                  placeholder="Enter full name"
                  placeholderTextColor={T.muted}
                />

                <Text style={cm.fieldLabel}>Sex *</Text>
                <View style={cm.sexRow}>
                  {SEX_OPTIONS.map(opt => (
                    <TouchableOpacity
                      key={opt}
                      style={[cm.sexBtn, p.sex === opt && cm.sexBtnActive]}
                      onPress={() => updateNewPerson(index, 'sex', opt)}
                      activeOpacity={0.8}
                    >
                      <Ionicons name={opt === 'Male' ? 'male' : 'female'} size={14} color={p.sex === opt ? T.white : T.muted} />
                      <Text style={[cm.sexBtnTxt, p.sex === opt && cm.sexBtnTxtActive]}>{opt}</Text>
                    </TouchableOpacity>
                  ))}
                </View>

                <OriginCountryFields
                  origin={p.origin}
                  country={p.country}
                  onOrigin={v => updateNewPerson(index, 'origin', v)}
                  onCountry={v => updateNewPerson(index, 'country', v)}
                />
              </View>
            ))}

            <TouchableOpacity style={cm.addBtn} onPress={addNewPerson} activeOpacity={0.8}>
              <Ionicons name="add-circle-outline" size={20} color={T.coral} />
              <Text style={cm.addBtnTxt}>Add New Companion</Text>
            </TouchableOpacity>

            <TouchableOpacity onPress={handleSave} disabled={saving} activeOpacity={0.88} style={{ borderRadius: 12, overflow: 'hidden', marginTop: 20 }}>
              <LinearGradient colors={[T.coral, T.coralDk]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={cm.scanBtn}>
                {saving ? <ActivityIndicator color={T.white} /> : <Text style={cm.scanBtnTxt}>{isNew ? 'Create Group' : 'Save Changes'}</Text>}
              </LinearGradient>
            </TouchableOpacity>
          </ScrollView>
        </View>
      </View>
    </Modal>
  );
}

const em = StyleSheet.create({
  overlay: { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  card:    { backgroundColor: T.white, borderTopLeftRadius: 24, borderTopRightRadius: 24, maxHeight: '88%' },
  header:  { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', padding: 18, borderBottomWidth: 1, borderBottomColor: T.border },
  title:   { fontSize: 17, fontWeight: '800', color: T.ink },
  body:    { padding: 18, paddingBottom: 32 },
});

const gm = StyleSheet.create({
  newPersonNote: { fontSize: 11, color: T.warning, marginTop: 4, marginBottom: 4, fontStyle: 'italic' },
});

// ── Check-in Setup Modal ──────────────────────────────────────
export function CheckInSetupModal({
  visible, onStart, onClose,
}: {
  visible: boolean;
  onStart: (
    type: VisitType,
    manualCompanions: Companion[],
    finalPersonIds: string[], // fully resolved: individual selections + group members MINUS per-visit exclusions
    saveAsGroup: boolean,
    newGroupName: string,
  ) => void;
  onClose: () => void;
}) {
  const [visitType, setVisitType]   = useState<VisitType>('solo');
  const [companions, setCompanions] = useState<Companion[]>([]);

  const [persons, setPersons]       = useState<SavedPerson[]>([]);
  const [allPersons, setAllPersons] = useState<SavedPerson[]>([]);
  const [groups, setGroups]         = useState<SavedGroup[]>([]);
  const [loadingSaved, setLoadingSaved] = useState(false);

  const [selectedPersonIds, setSelectedPersonIds] = useState<Set<string>>(new Set());
  const [selectedGroupIds, setSelectedGroupIds]   = useState<Set<string>>(new Set());

  // Per-visit exclusion: groupId -> set of member ids excluded from THIS
  // check-in only. Does not alter the saved group definition — it only
  // resets when the group itself is unselected (a fresh re-selection
  // starts with everyone included again).
  const [groupExclusions, setGroupExclusions] = useState<Record<string, Set<string>>>({});

  const [personCorrections, setPersonCorrections] = useState<Record<string, { sex: string; origin: string; country: string }>>({});

  const [personsCollapsed, setPersonsCollapsed] = useState(false);
  const [groupsCollapsed, setGroupsCollapsed]   = useState(false);

  const [personSearch, setPersonSearch] = useState('');
  const [groupSearch, setGroupSearch]   = useState('');
  const [personDisplayCount, setPersonDisplayCount] = useState(PAGE_SIZE);
  const [groupDisplayCount, setGroupDisplayCount]   = useState(PAGE_SIZE);

  const [showManagePersons, setShowManagePersons] = useState(false);
  const [showManageGroups, setShowManageGroups]   = useState(false);
  const [editingPerson, setEditingPerson]         = useState<SavedPerson | null>(null);
  const [editingGroup, setEditingGroup]           = useState<SavedGroup | 'new' | null>(null);

  const [saveAsGroup, setSaveAsGroup]     = useState(false);
  const [newGroupName, setNewGroupName]   = useState('');

  // ── Unified list of every currently-included person (individual
  // selections + selected groups' members, with per-visit exclusions
  // applied) — this is what renders in "Add Someone New" and what
  // determines the true unique headcount. ──
  const unifiedSelectedMap = new Map<string, {
    id: string; name: string; sex: string; origin: string; country: string;
    individuallySelected: boolean; fromGroupIds: string[]; fromGroupNames: string[];
  }>();

  persons.filter(p => selectedPersonIds.has(p.id)).forEach(p => {
    unifiedSelectedMap.set(p.id, {
      id: p.id, name: p.name, sex: p.sex, origin: p.origin, country: p.country ?? '',
      individuallySelected: true, fromGroupIds: [], fromGroupNames: [],
    });
  });

  selectedGroupIds.forEach(gid => {
    const g = groups.find(x => x.id === gid);
    if (!g) return;
    const excluded = groupExclusions[gid] ?? new Set<string>();
    g.members.forEach(m => {
      if (excluded.has(m.id)) return; // excluded for this visit only
      const existing = unifiedSelectedMap.get(m.id);
      if (existing) {
        existing.fromGroupIds.push(gid);
        existing.fromGroupNames.push(g.name);
      } else {
        unifiedSelectedMap.set(m.id, {
          id: m.id, name: m.name, sex: m.sex, origin: m.origin, country: m.country ?? '',
          individuallySelected: false, fromGroupIds: [gid], fromGroupNames: [g.name],
        });
      }
    });
  });

  const unifiedSelectedPeople = Array.from(unifiedSelectedMap.values());

  const uniqueCompanionIds = new Set<string>();
  unifiedSelectedPeople.forEach(p => uniqueCompanionIds.add(p.id));
  companions.forEach(c => {
    const key = c.name.trim() ? `manual:${c.name.trim().toLowerCase()}` : `manual:__blank_${Math.random()}`;
    uniqueCompanionIds.add(key);
  });

  const totalCompanionCount = uniqueCompanionIds.size;
  const combinedAtMax = totalCompanionCount >= MAX_COMPANIONS;

  const loadSaved = useCallback(() => {
    setLoadingSaved(true);
    companionsApi.list()
      .then(res => {
        setPersons(res.data?.persons ?? []);
        setAllPersons(res.data?.all_persons ?? []);
        setGroups(res.data?.groups ?? []);
      })
      .catch(() => { setPersons([]); setAllPersons([]); setGroups([]); })
      .finally(() => setLoadingSaved(false));
  }, []);

  useEffect(() => {
    if (!visible) return;
    loadSaved();
    setSelectedPersonIds(new Set());
    setSelectedGroupIds(new Set());
    setGroupExclusions({});
    setCompanions([]);
    setPersonCorrections({});
    setSaveAsGroup(false);
    setNewGroupName('');
    setPersonSearch('');
    setGroupSearch('');
    setPersonDisplayCount(PAGE_SIZE);
    setGroupDisplayCount(PAGE_SIZE);
  }, [visible, loadSaved]);

  const togglePerson = (id: string) => {
    const isCurrentlySelected = selectedPersonIds.has(id);
    if (!isCurrentlySelected) {
      const simulatedIds = new Set(uniqueCompanionIds);
      simulatedIds.add(id);
      if (simulatedIds.size > MAX_COMPANIONS) {
        Alert.alert('Too Many Companions', `The maximum is ${MAX_COMPANIONS} companions per check-in.`);
        return;
      }
    }
    setSelectedPersonIds(prev => {
      const next = new Set(prev);
      if (next.has(id)) next.delete(id); else next.add(id);
      return next;
    });
  };

  const toggleGroup = (id: string) => {
    const isCurrentlySelected = selectedGroupIds.has(id);
    if (!isCurrentlySelected) {
      const g = groups.find(x => x.id === id);
      if (g) {
        const simulatedIds = new Set(uniqueCompanionIds);
        g.members.forEach(m => simulatedIds.add(m.id));
        if (simulatedIds.size > MAX_COMPANIONS) {
          Alert.alert(
            'Too Many Companions',
            `Selecting "${g.name}" would bring your total to ${simulatedIds.size} people, but the maximum is ${MAX_COMPANIONS}. Please unselect someone else first.`
          );
          return;
        }
      }
    }
    setSelectedGroupIds(prev => {
      const next = new Set(prev);
      if (next.has(id)) {
        next.delete(id);
        // Unselecting the group clears its per-visit exclusions, so a
        // fresh re-selection later starts with everyone included again.
        setGroupExclusions(ex => {
          const nextEx = { ...ex };
          delete nextEx[id];
          return nextEx;
        });
      } else {
        next.add(id);
      }
      return next;
    });
  };

  // Excludes ONE member from a specific selected group, for this check-in
  // only — the group card up top stays selected, and the saved group
  // definition is never touched.
  const excludeGroupMember = (groupId: string, personId: string) => {
    setGroupExclusions(prev => {
      const next = { ...prev };
      const set = new Set(next[groupId] ?? []);
      set.add(personId);
      next[groupId] = set;
      return next;
    });
  };

  // `base` seeds the correction with the person's saved values the first time
  // one field is changed, so touching only the country never blanks the rest.
  const updatePersonCorrection = (
    id: string,
    field: 'sex' | 'origin' | 'country',
    value: string,
    base: { sex: string; origin: string; country: string },
  ) => {
    setPersonCorrections(prev => {
      const cur = prev[id] ?? { sex: base.sex, origin: base.origin, country: base.country };
      const next = { ...cur, [field]: value } as { sex: string; origin: string; country: string };
      return { ...prev, [id]: next };
    });
  };

  const addCompanion = () => {
    if (combinedAtMax) return;
    setCompanions(prev => [...prev, { name: '', sex: '', origin: '', country: '' }]);
  };
  const removeCompanion = (index: number) => setCompanions(prev => prev.filter((_, i) => i !== index));
  const updateCompanion = (index: number, field: keyof Companion, value: string) =>
    setCompanions(prev => prev.map((c, i) => i === index ? { ...c, [field]: value } : c));

  const handleEditPerson = (data: { name: string; sex: string; origin: string; country: string }) => {
    if (!editingPerson) return Promise.resolve();
    return companionsApi.update(editingPerson.id, data)
      .then(() => { setEditingPerson(null); loadSaved(); })
      .catch(() => Alert.alert('Error', 'Could not save changes. Please try again.'));
  };

  const handleDeletePerson = (p: SavedPerson) => {
    Alert.alert(
      'Remove Companion',
      `Remove "${p.name}" from your saved companions? This won't affect your past visit records, and will also remove them from any groups.`,
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: 'Remove', style: 'destructive',
          onPress: () => {
            companionsApi.delete(p.id)
              .then(() => {
                loadSaved();
                setSelectedPersonIds(prev => { const n = new Set(prev); n.delete(p.id); return n; });
              })
              .catch(() => Alert.alert('Error', 'Could not remove this companion. Please try again.'));
          },
        },
      ]
    );
  };

  const handleSaveGroup = async (data: {
    name: string;
    memberIds: string[];
    updates: Record<string, { name: string; sex: string; origin: string; country: string }>;
    news: { slotId: string; fields: { name: string; sex: string; origin: string; country: string } }[];
  }) => {
    try {
      const updateIds = Object.keys(data.updates);
      if (updateIds.length > 0) {
        await Promise.all(updateIds.map(id => companionsApi.update(id, data.updates[id])));
      }
      const newIdBySlot: Record<string, string> = {};
      for (const n of data.news) {
        const res = await companionsApi.create({ type: 'person', ...n.fields });
        newIdBySlot[n.slotId] = res.data?.data?.id;
      }
      const finalIds = data.memberIds
        .map(id => id.startsWith('__new__:') ? newIdBySlot[id.replace('__new__:', '')] : id)
        .filter(Boolean) as string[];

      if (editingGroup && editingGroup !== 'new') {
        await companionsApi.update(editingGroup.id, { name: data.name, member_ids: finalIds });
      } else {
        await companionsApi.create({ type: 'group', name: data.name, member_ids: finalIds });
      }
      setEditingGroup(null);
      loadSaved();
    } catch {
      Alert.alert('Error', 'Could not save this group. Please try again.');
    }
  };

  const handleDeleteGroup = (g: SavedGroup) => {
    Alert.alert(
      'Delete Group',
      `Delete "${g.name}"? This only removes the group — the companions inside it stay saved individually.`,
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: 'Delete', style: 'destructive',
          onPress: () => {
            companionsApi.delete(g.id)
              .then(() => {
                loadSaved();
                setSelectedGroupIds(prev => { const n = new Set(prev); n.delete(g.id); return n; });
              })
              .catch(() => Alert.alert('Error', 'Could not delete this group. Please try again.'));
          },
        },
      ]
    );
  };

  const handleStart = async () => {
    if (visitType !== 'solo') {
      const hasAnySelection = companions.length > 0 || selectedPersonIds.size > 0 || selectedGroupIds.size > 0;
      if (!hasAnySelection) {
        Alert.alert('Add People', 'Please select or add at least one person.');
        return;
      }
      for (let i = 0; i < companions.length; i++) {
        const c     = companions[i];
        const num   = i + 1;
        const label = c.name.trim() ? c.name : `Person ${num}`;
        if (!c.name.trim()) { Alert.alert('Missing Info', `Please fill in the name for person ${num}.`); return; }
        if (!c.sex)         { Alert.alert('Missing Info', `Please select the sex for ${label}.`); return; }
        if (!c.origin)      { Alert.alert('Missing Info', `Please select the origin for ${label}.`); return; }
        if (c.origin === 'foreign' && !c.country) { Alert.alert('Missing Info', `Please select the country for ${label}.`); return; }
      }
      for (const entry of unifiedSelectedPeople) {
        const cur = personCorrections[entry.id] ?? { sex: entry.sex, origin: entry.origin, country: entry.country };
        if (cur.origin === 'foreign' && !cur.country) {
          Alert.alert('Missing Info', `Please select the country for ${entry.name}.`);
          return;
        }
      }
      if (saveAsGroup && !newGroupName.trim()) {
        Alert.alert('Group Name Required', 'Please name the group you want to save, or uncheck "Save as group".');
        return;
      }
    }

    const correctionIds = Object.keys(personCorrections).filter(id => unifiedSelectedMap.has(id));
    if (correctionIds.length > 0) {
      await Promise.all(
        correctionIds.map(id => {
          const entry = unifiedSelectedMap.get(id);
          if (!entry) return Promise.resolve();
          const c = personCorrections[id];
          return companionsApi.update(id, { name: entry.name, sex: c.sex, origin: c.origin, country: c.origin === 'foreign' ? c.country : '' });
        })
      );
    }

    // Final, exclusion-applied list of individual person ids — the backend
    // never receives group_ids at all, so per-visit exclusions are always
    // honored exactly as shown on screen.
    const finalPersonIds = unifiedSelectedPeople.map(p => p.id);

    onStart(
      visitType,
      visitType === 'solo' ? [] : companions,
      visitType === 'solo' ? [] : finalPersonIds,
      visitType === 'solo' ? false : saveAsGroup,
      visitType === 'solo' ? '' : newGroupName.trim(),
    );
  };

  // ── Filtered + paginated lists ──────────────────────────────
  const filteredPersons = persons.filter(p => p.name.toLowerCase().includes(personSearch.trim().toLowerCase()));
  const visiblePersons  = filteredPersons.slice(0, personDisplayCount);

  const filteredGroups = groups.filter(g => g.name.toLowerCase().includes(groupSearch.trim().toLowerCase()));
  const visibleGroups   = filteredGroups.slice(0, groupDisplayCount);

  return (
    <Modal visible={visible} transparent animationType="slide">
      <View style={cm.overlay}>
        <View style={cm.card}>
          <View style={cm.strip} />
          <ScrollView contentContainerStyle={cm.body} keyboardShouldPersistTaps="handled">

            <TouchableOpacity style={cm.closeBtn} onPress={onClose}>
              <Ionicons name="arrow-back" size={18} color={T.muted} />
            </TouchableOpacity>

            <Text style={cm.emoji}>🏖️</Text>
            <Text style={cm.title}>Who is checking in?</Text>
            <Text style={cm.sub}>Fill up the details before scanning the QR code</Text>

            <View style={cm.typeRow}>
              {([
                { type: 'solo',              label: 'Just Me',     icon: 'person' },
                { type: 'me_and_companions', label: 'Me + Others', icon: 'people' },
                { type: 'others_only',       label: 'Others Only', icon: 'people-outline' },
              ] as { type: VisitType; label: string; icon: string }[]).map(opt => (
                <TouchableOpacity
                  key={opt.type}
                  style={[cm.typeBtn, visitType === opt.type && cm.typeBtnActive]}
                  onPress={() => {
                    setVisitType(opt.type);
                    if (opt.type === 'solo') {
                      setCompanions([]);
                      setSelectedPersonIds(new Set());
                      setSelectedGroupIds(new Set());
                      setGroupExclusions({});
                      setPersonCorrections({});
                      setSaveAsGroup(false);
                      setNewGroupName('');
                    }
                  }}
                  activeOpacity={0.8}
                >
                  <Ionicons name={opt.icon as any} size={22} color={visitType === opt.type ? T.white : T.coral} />
                  <Text style={[cm.typeBtnTxt, visitType === opt.type && cm.typeBtnTxtActive]}>{opt.label}</Text>
                </TouchableOpacity>
              ))}
            </View>

            {visitType !== 'solo' && (
              <>
                {/* ── Groups ── */}
                <View style={{ width: '100%', marginBottom: 16 }}>
                  <SectionHeader
                    label="Groups"
                    count={groups.length}
                    collapsed={groupsCollapsed}
                    onToggleCollapse={() => setGroupsCollapsed(p => !p)}
                    onOpenSettings={() => setShowManageGroups(true)}
                  />
                  {!groupsCollapsed && groups.length > 0 && (
                    <SearchBox value={groupSearch} onChange={v => { setGroupSearch(v); setGroupDisplayCount(PAGE_SIZE); }} placeholder="Search groups..." />
                  )}
                  {loadingSaved && <ActivityIndicator size="small" color={T.coral} />}
                  {!loadingSaved && !groupsCollapsed && groups.length === 0 && (
                    <Text style={{ fontSize: 12, color: T.muted, marginBottom: 4 }}>No groups yet — tap the gear icon to create one.</Text>
                  )}
                  {!loadingSaved && !groupsCollapsed && filteredGroups.length === 0 && groups.length > 0 && (
                    <Text style={{ fontSize: 12, color: T.muted, marginBottom: 4 }}>No groups match "{groupSearch}".</Text>
                  )}
                  {!loadingSaved && !groupsCollapsed && visibleGroups.map(g => (
                    <GroupCard
                      key={g.id}
                      group={g}
                      selected={selectedGroupIds.has(g.id)}
                      onToggle={() => toggleGroup(g.id)}
                      disabled={combinedAtMax && !selectedGroupIds.has(g.id)}
                    />
                  ))}
                  {!loadingSaved && !groupsCollapsed && filteredGroups.length > groupDisplayCount && (
                    <LoadMoreButton
                      remaining={filteredGroups.length - groupDisplayCount}
                      onPress={() => setGroupDisplayCount(c => c + PAGE_SIZE)}
                    />
                  )}
                </View>

                {/* ── Recent Companions ── */}
                {(loadingSaved || persons.length > 0) && (
                  <View style={{ width: '100%', marginBottom: 16 }}>
                    <SectionHeader
                      label="Recent Companions"
                      count={persons.length}
                      collapsed={personsCollapsed}
                      onToggleCollapse={() => setPersonsCollapsed(p => !p)}
                      onOpenSettings={() => setShowManagePersons(true)}
                    />
                    {!personsCollapsed && persons.length > 0 && (
                      <SearchBox value={personSearch} onChange={v => { setPersonSearch(v); setPersonDisplayCount(PAGE_SIZE); }} placeholder="Search companions..." />
                    )}
                    {loadingSaved && <ActivityIndicator size="small" color={T.coral} />}
                    {!loadingSaved && !personsCollapsed && filteredPersons.length === 0 && persons.length > 0 && (
                      <Text style={{ fontSize: 12, color: T.muted, marginBottom: 4 }}>No companions match "{personSearch}".</Text>
                    )}
                    {!loadingSaved && !personsCollapsed && visiblePersons.map(p => (
                      <PersonCard
                        key={p.id}
                        person={p}
                        selected={selectedPersonIds.has(p.id)}
                        onToggle={() => togglePerson(p.id)}
                        disabled={combinedAtMax}
                      />
                    ))}
                    {!loadingSaved && !personsCollapsed && filteredPersons.length > personDisplayCount && (
                      <LoadMoreButton
                        remaining={filteredPersons.length - personDisplayCount}
                        onPress={() => setPersonDisplayCount(c => c + PAGE_SIZE)}
                      />
                    )}
                  </View>
                )}
              </>
            )}

            {/* ── Add Someone New ── */}
            {visitType !== 'solo' && (
              <View style={cm.companionsWrap}>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 }}>
                  <Text style={cm.companionsLabel}>Add Someone New</Text>
                  <Text style={{ fontSize: 11, color: combinedAtMax ? T.danger : T.muted, fontWeight: '600' }}>
                    {totalCompanionCount}/{MAX_COMPANIONS} companions
                  </Text>
                </View>

                {unifiedSelectedPeople.map(entry => {
                  const corrected = personCorrections[entry.id] ?? { sex: entry.sex, origin: entry.origin, country: entry.country };
                  return (
                    <View key={`sel-${entry.id}`} style={cm.companionCard}>
                      <View style={cm.companionHeader}>
                        <View style={{ flex: 1 }}>
                          <Text style={cm.companionNum}>{entry.name}</Text>
                          {entry.fromGroupNames.length > 0 && (
                            <Text style={cm.fromGroupNote}>From: {entry.fromGroupNames.join(', ')}</Text>
                          )}
                        </View>
                        <TouchableOpacity
                          onPress={() => {
                            // Individually selected → simple toggle off.
                            if (entry.individuallySelected) { togglePerson(entry.id); return; }
                            // From exactly ONE selected group → exclude just
                            // this person for this visit; the group stays
                            // selected and its saved definition is untouched.
                            if (entry.fromGroupIds.length === 1) {
                              excludeGroupMember(entry.fromGroupIds[0], entry.id);
                              return;
                            }
                            // From multiple overlapping groups → ambiguous
                            // which one to exclude from, so ask instead.
                            Alert.alert(
                              'Part of Multiple Groups',
                              `"${entry.name}" is included via ${entry.fromGroupIds.length} selected groups. Unselect the relevant group(s) above to remove them.`
                            );
                          }}
                        >
                          <Ionicons name="close-circle" size={20} color={T.danger} />
                        </TouchableOpacity>
                      </View>

                      <Text style={cm.fieldLabel}>Full Name</Text>
                      <View style={[cm.fieldInput, { justifyContent: 'center' }]}>
                        <Text style={{ fontSize: 14, color: T.ink }}>{entry.name}</Text>
                      </View>

                      <Text style={cm.fieldLabel}>Sex *</Text>
                      <View style={cm.sexRow}>
                        {SEX_OPTIONS.map(opt => (
                          <TouchableOpacity
                            key={opt}
                            style={[cm.sexBtn, corrected.sex === opt && cm.sexBtnActive]}
                            onPress={() => updatePersonCorrection(entry.id, 'sex', opt, entry)}
                            activeOpacity={0.8}
                          >
                            <Ionicons name={opt === 'Male' ? 'male' : 'female'} size={14} color={corrected.sex === opt ? T.white : T.muted} />
                            <Text style={[cm.sexBtnTxt, corrected.sex === opt && cm.sexBtnTxtActive]}>{opt}</Text>
                          </TouchableOpacity>
                        ))}
                      </View>

                      <OriginCountryFields
                        origin={corrected.origin}
                        country={corrected.country}
                        onOrigin={v => updatePersonCorrection(entry.id, 'origin', v, entry)}
                        onCountry={v => updatePersonCorrection(entry.id, 'country', v, entry)}
                      />
                    </View>
                  );
                })}

                {companions.map((companion, index) => (
                  <View key={`manual-${index}`} style={cm.companionCard}>
                    <View style={cm.companionHeader}>
                      <Text style={cm.companionNum}>Person {index + 1}</Text>
                      <TouchableOpacity onPress={() => removeCompanion(index)}>
                        <Ionicons name="close-circle" size={20} color={T.danger} />
                      </TouchableOpacity>
                    </View>

                    <Text style={cm.fieldLabel}>Full Name *</Text>
                    <TextInput
                      style={cm.fieldInput}
                      placeholder="Enter full name"
                      placeholderTextColor={T.muted}
                      value={companion.name}
                      onChangeText={v => updateCompanion(index, 'name', v)}
                    />

                    <Text style={cm.fieldLabel}>Sex *</Text>
                    <View style={cm.sexRow}>
                      {SEX_OPTIONS.map(sex => (
                        <TouchableOpacity
                          key={sex}
                          style={[cm.sexBtn, companion.sex === sex && cm.sexBtnActive]}
                          onPress={() => updateCompanion(index, 'sex', sex)}
                          activeOpacity={0.8}
                        >
                          <Ionicons name={sex === 'Male' ? 'male' : 'female'} size={14} color={companion.sex === sex ? T.white : T.muted} />
                          <Text style={[cm.sexBtnTxt, companion.sex === sex && cm.sexBtnTxtActive]}>{sex}</Text>
                        </TouchableOpacity>
                      ))}
                    </View>

                    <OriginCountryFields
                      origin={companion.origin}
                      country={companion.country ?? ''}
                      onOrigin={v => updateCompanion(index, 'origin', v)}
                      onCountry={v => updateCompanion(index, 'country', v)}
                    />
                  </View>
                ))}

                <TouchableOpacity
                  style={[cm.addBtn, combinedAtMax && { opacity: 0.4 }]}
                  onPress={combinedAtMax ? undefined : addCompanion}
                  activeOpacity={0.8}
                >
                  <Ionicons name={combinedAtMax ? 'ban-outline' : 'add-circle-outline'} size={20} color={T.coral} />
                  <Text style={cm.addBtnTxt}>{combinedAtMax ? `Maximum ${MAX_COMPANIONS} companions reached` : 'Add Person'}</Text>
                </TouchableOpacity>
              </View>
            )}

            {visitType !== 'solo' && (
              <TouchableOpacity style={cm.saveGroupRow} onPress={() => setSaveAsGroup(p => !p)} activeOpacity={0.8}>
                <Ionicons name={saveAsGroup ? 'checkbox' : 'square-outline'} size={20} color={saveAsGroup ? T.success : T.border} />
                <Text style={cm.saveGroupTxt}>Save everyone in this check-in as a group</Text>
              </TouchableOpacity>
            )}

            {visitType !== 'solo' && saveAsGroup && (
              <View style={{ width: '100%', marginBottom: 8 }}>
                <Text style={cm.fieldLabel}>Group Name *</Text>
                <TextInput style={cm.fieldInput} value={newGroupName} onChangeText={setNewGroupName} placeholder="e.g. My Family" placeholderTextColor={T.muted} />
              </View>
            )}

            <TouchableOpacity onPress={handleStart} activeOpacity={0.88} style={{ borderRadius: 12, overflow: 'hidden', marginTop: 20, width: '100%' }}>
              <LinearGradient colors={[T.coral, T.coralDk]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={cm.scanBtn}>
                <Ionicons name="qr-code-outline" size={20} color={T.white} />
                <Text style={cm.scanBtnTxt}>Scan QR Code</Text>
              </LinearGradient>
            </TouchableOpacity>

            <View style={{ height: 20 }} />
          </ScrollView>
        </View>
      </View>

      <ManagePersonsModal
        visible={showManagePersons}
        persons={persons}
        onClose={() => setShowManagePersons(false)}
        onEdit={p => setEditingPerson(p)}
        onDelete={handleDeletePerson}
      />
      <ManageGroupsModal
        visible={showManageGroups}
        groups={groups}
        onClose={() => setShowManageGroups(false)}
        onEdit={g => setEditingGroup(g)}
        onDelete={handleDeleteGroup}
        onCreateNew={() => setEditingGroup('new')}
      />
      <EditPersonModal
        visible={!!editingPerson}
        person={editingPerson}
        onClose={() => setEditingPerson(null)}
        onSave={handleEditPerson}
      />
      <EditGroupModal
        visible={!!editingGroup}
        group={editingGroup}
        persons={allPersons}
        onClose={() => setEditingGroup(null)}
        onSave={handleSaveGroup}
      />
    </Modal>
  );
}

const cm = StyleSheet.create({
  overlay:               { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  card:                  { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, overflow: 'hidden', maxHeight: '92%' },
  strip:                 { height: 4, backgroundColor: T.coral },
  body:                  { padding: 24, alignItems: 'center', paddingBottom: 20 },
  closeBtn:              { position: 'absolute', top: 12, right: 12, width: 32, height: 32, borderRadius: 16, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center', zIndex: 10 },
  emoji:                 { fontSize: 48, marginTop: 8 },
  title:                 { fontSize: 22, fontWeight: '800', color: T.ink, marginTop: 8 },
  sub:                   { fontSize: 13, color: T.muted, textAlign: 'center', marginTop: 6, lineHeight: 20, marginBottom: 20 },
  typeRow:               { flexDirection: 'row', gap: 8, width: '100%', marginBottom: 20 },
  typeBtn:               { flex: 1, alignItems: 'center', gap: 6, paddingVertical: 12, borderRadius: 12, borderWidth: 1.5, borderColor: T.coral, backgroundColor: T.white },
  typeBtnActive:         { backgroundColor: T.coral, borderColor: T.coral },
  typeBtnTxt:            { fontSize: 11, fontWeight: '700', color: T.coral, textAlign: 'center' },
  typeBtnTxtActive:      { color: T.white },
  companionsWrap:        { width: '100%' },
  companionsLabel:       { fontSize: 14, fontWeight: '700', color: T.ink },
  companionCard:         { backgroundColor: '#fefcf8', borderRadius: 14, padding: 14, marginBottom: 12, borderWidth: 1, borderColor: T.border },
  companionHeader:       { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: 12 },
  companionNum:          { fontSize: 13, fontWeight: '700', color: T.coral },
  fromGroupNote:         { fontSize: 10, color: T.muted, marginTop: 2 },
  fieldLabel:            { fontSize: 12, fontWeight: '600', color: T.muted, marginBottom: 6, marginTop: 8 },
  fieldInput:            { borderWidth: 1.5, borderColor: T.border, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 10, fontSize: 14, color: T.ink, backgroundColor: T.white },
  sexRow:                { flexDirection: 'row', gap: 8 },
  sexBtn:                { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 10, borderRadius: 8, borderWidth: 1.5, borderColor: T.border },
  sexBtnActive:          { backgroundColor: T.coral, borderColor: T.coral },
  sexBtnTxt:             { fontSize: 13, fontWeight: '600', color: T.muted },
  sexBtnTxtActive:       { color: T.white },
  addBtn:                { flexDirection: 'row', alignItems: 'center', gap: 8, paddingVertical: 12, paddingHorizontal: 16, borderRadius: 10, borderWidth: 1.5, borderColor: T.coral, borderStyle: 'dashed', width: '100%', justifyContent: 'center', marginTop: 4 },
  addBtnTxt:             { color: T.coral, fontWeight: '700', fontSize: 14 },
  scanBtn:               { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 10, paddingVertical: 16 },
  scanBtnTxt:            { color: T.white, fontWeight: '800', fontSize: 16 },
  originDropdown:        { borderWidth: 1.5, borderColor: T.border, borderRadius: 10, backgroundColor: T.white, marginTop: 4, overflow: 'hidden' },
  originOption:          { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 12, paddingVertical: 11, borderBottomWidth: 1, borderBottomColor: T.sand },
  originOptionActive:    { backgroundColor: 'rgba(232,93,79,0.05)' },
  originOptionTxt:       { fontSize: 13, color: T.muted, flex: 1 },
  originOptionTxtActive: { color: T.coral, fontWeight: '700' },
  saveGroupRow:          { flexDirection: 'row', alignItems: 'center', gap: 10, width: '100%', paddingVertical: 8, marginBottom: 4 },
  saveGroupTxt:          { fontSize: 13, fontWeight: '600', color: T.ink, flex: 1 },
});