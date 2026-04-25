import React, { useState, useEffect, useCallback } from 'react';
import {
  View, Text, ScrollView, TouchableOpacity, StyleSheet,
  Alert, ActivityIndicator, RefreshControl,
  Modal, TextInput, KeyboardAvoidingView, Platform,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useAuthStore } from '../../../stores/authStore';
import { guideApi } from '../../../services/guideApi';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';

const MONTH_NAMES = [
  'January','February','March','April','May','June',
  'July','August','September','October','November','December',
];

type Review = {
  id: string;
  rating: number;
  comment: string | null;
  created_at: string;
  tourist_name: string;
  tourist_avatar: string | null;
  package_name: string;
};

type RatingsData = {
  avg_rating: number;
  total: number;
  breakdown: Record<number, number>;
  reviews: Review[];
};

function StarRow({ rating, count, total }: { rating: number; count: number; total: number }) {
  const pct = total > 0 ? (count / total) * 100 : 0;
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6, marginBottom: 4 }}>
      <Text style={{ fontSize: 12, color: COLORS.textMuted, width: 14 }}>{rating}</Text>
      <Ionicons name="star" size={12} color="#f59e0b" />
      <View style={{ flex: 1, height: 6, backgroundColor: '#f3f4f6', borderRadius: 3, overflow: 'hidden' }}>
        <View style={{ width: `${pct}%`, height: '100%', backgroundColor: '#f59e0b', borderRadius: 3 }} />
      </View>
      <Text style={{ fontSize: 12, color: COLORS.textMuted, width: 20, textAlign: 'right' }}>{count}</Text>
    </View>
  );
}

function ReviewCard({ item }: { item: Review }) {
  const initials = item.tourist_name?.split(' ').map(n => n[0]).slice(0, 2).join('').toUpperCase() ?? '?';
  const date = new Date(item.created_at).toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' });
  return (
    <View style={rv.card}>
      <View style={rv.row}>
        <View style={rv.avatar}>
          <Text style={rv.avatarText}>{initials}</Text>
        </View>
        <View style={{ flex: 1 }}>
          <Text style={rv.name}>{item.tourist_name}</Text>
          <Text style={rv.pkg}>{item.package_name}</Text>
        </View>
        <View style={{ alignItems: 'flex-end' }}>
          <View style={rv.stars}>
            {[1,2,3,4,5].map(s => (
              <Ionicons key={s} name="star" size={12} color={s <= item.rating ? '#f59e0b' : '#e5e7eb'} />
            ))}
          </View>
          <Text style={rv.date}>{date}</Text>
        </View>
      </View>
      {item.comment ? (
        <Text style={rv.comment}>"{item.comment}"</Text>
      ) : null}
    </View>
  );
}

export default function GuideProfileScreen() {
  const insets = useSafeAreaInsets();
  const { user, logout, updateUser } = useAuthStore();

  const initials = user?.full_name
    ?.split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase() ?? '?';

  const [summary,    setSummary]    = useState<any>(null);
  const [history,    setHistory]    = useState<any[]>([]);
  const [ratingsData, setRatingsData] = useState<RatingsData | null>(null);
  const [loading,    setLoading]    = useState(true);
  const [refreshing, setRefreshing] = useState(false);

  // Edit modal
  const [editVisible, setEditVisible] = useState(false);
  const [editName,    setEditName]    = useState('');
  const [editPhone,   setEditPhone]   = useState('');
  const [editBio,     setEditBio]     = useState('');
  const [saving,      setSaving]      = useState(false);

  const load = useCallback(async () => {
    try {
      const [sumRes, histRes, ratRes] = await Promise.all([
        guideApi.getEarningsSummary(),
        guideApi.getEarningsHistory(),
        guideApi.getMyRatings(),
      ]);
      setSummary(sumRes.data);
      setHistory(histRes.data ?? []);
      setRatingsData(ratRes.data ?? null);
    } catch {
      // silent
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => { load(); }, []);
  const onRefresh = () => { setRefreshing(true); load(); };

  const openEdit = () => {
    setEditName(user?.full_name ?? '');
    setEditPhone(user?.phone ?? '');
    setEditBio(user?.bio ?? '');
    setEditVisible(true);
  };

  const saveProfile = async () => {
    if (!editName.trim()) { Alert.alert('Validation', 'Full name is required.'); return; }
    setSaving(true);
    try {
      await guideApi.updateProfile({ full_name: editName.trim(), phone: editPhone.trim(), bio: editBio.trim() });
      updateUser({ full_name: editName.trim(), phone: editPhone.trim(), bio: editBio.trim() });
      setEditVisible(false);
      Alert.alert('Success', 'Profile updated successfully.');
    } catch {
      Alert.alert('Error', 'Failed to update profile. Please try again.');
    } finally { setSaving(false); }
  };

  const handleLogout = () =>
    Alert.alert('Logout', 'Are you sure?', [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Logout', style: 'destructive', onPress: logout },
    ]);

  const isPaid       = summary?.payment_status === 'paid';
  const currentMonth = MONTH_NAMES[(summary?.month ?? new Date().getMonth() + 1) - 1];
  const currentYear  = summary?.year ?? new Date().getFullYear();

  return (
    <>
      <ScrollView
        style={gp.container}
        showsVerticalScrollIndicator={false}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={COLORS.primaryDark} />}
      >
        {/* ── Header ── */}
        <LinearGradient colors={COLORS.guideGradient} style={[gp.header, { paddingTop: insets.top + SPACING.md }]}>
          <View style={gp.avatarCircle}>
            <Text style={gp.avatarText}>{initials}</Text>
          </View>
          <Text style={gp.name}>{user?.full_name}</Text>
          <Text style={gp.email}>{user?.email}</Text>
          {user?.phone ? <Text style={gp.phone}>{user.phone}</Text> : null}

          {/* ── Avg rating in header ── */}
          {ratingsData && ratingsData.total > 0 && (
            <View style={gp.ratingBadge}>
              <Ionicons name="star" size={13} color="#f59e0b" />
              <Text style={gp.ratingBadgeText}>
                {ratingsData.avg_rating} · {ratingsData.total} review{ratingsData.total !== 1 ? 's' : ''}
              </Text>
            </View>
          )}

          <View style={gp.roleBadge}>
            <Text style={gp.roleText}>🧭 Tourist Guide</Text>
          </View>
          <TouchableOpacity style={gp.editBtn} onPress={openEdit} activeOpacity={0.85}>
            <Ionicons name="pencil-outline" size={14} color={COLORS.primaryDark} />
            <Text style={gp.editBtnTxt}>Edit Profile</Text>
          </TouchableOpacity>
        </LinearGradient>

        <View style={gp.body}>

          {/* ── This month earnings ── */}
          <View style={gp.section}>
            <Text style={gp.sectionTitle}>💰 {currentMonth} {currentYear} Earnings</Text>
            {loading ? (
              <ActivityIndicator color={COLORS.primaryDark} style={{ marginVertical: SPACING.md }} />
            ) : (
              <View style={gp.statsRow}>
                <View style={gp.statCard}>
                  <Text style={[gp.statValue, { color: COLORS.primaryDark }]}>{summary?.total_packages ?? 0}</Text>
                  <Text style={gp.statLabel}>Packages{'\n'}Completed</Text>
                </View>
                <View style={gp.statCard}>
                  <Text style={[gp.statValue, { color: COLORS.success, fontSize: FONTS.sizes.xl }]}>
                    ₱{Number(summary?.total_earnings ?? 0).toLocaleString()}
                  </Text>
                  <Text style={gp.statLabel}>Total{'\n'}Earnings</Text>
                </View>
                <View style={gp.statCard}>
                  <Text style={[gp.statValue, { color: isPaid ? COLORS.success : COLORS.warning, fontSize: FONTS.sizes.sm, textAlign: 'center' }]}>
                    {isPaid ? 'PAID' : 'PENDING'}
                  </Text>
                  <Text style={gp.statLabel}>Payment{'\n'}Status</Text>
                </View>
              </View>
            )}
          </View>

          {/* ── ⭐ Ratings & Reviews ── */}
          <View style={gp.section}>
            <Text style={gp.sectionTitle}>⭐ Ratings & Reviews</Text>
            {loading ? (
              <ActivityIndicator color={COLORS.primaryDark} style={{ marginVertical: SPACING.md }} />
            ) : !ratingsData || ratingsData.total === 0 ? (
              <View style={gp.emptyHistory}>
                <Text style={{ fontSize: 32 }}>💬</Text>
                <Text style={gp.emptyTxt}>No reviews yet</Text>
              </View>
            ) : (
              <>
                {/* Summary row */}
                <View style={rv.summary}>
                  <View style={{ alignItems: 'center', marginRight: SPACING.lg }}>
                    <Text style={rv.bigRating}>{ratingsData.avg_rating}</Text>
                    <View style={{ flexDirection: 'row', gap: 2, marginVertical: 4 }}>
                      {[1,2,3,4,5].map(s => (
                        <Ionicons key={s} name="star" size={14} color={s <= Math.round(ratingsData.avg_rating) ? '#f59e0b' : '#e5e7eb'} />
                      ))}
                    </View>
                    <Text style={rv.totalText}>{ratingsData.total} review{ratingsData.total !== 1 ? 's' : ''}</Text>
                  </View>
                  <View style={{ flex: 1 }}>
                    {[5,4,3,2,1].map(s => (
                      <StarRow key={s} rating={s} count={ratingsData.breakdown[s] ?? 0} total={ratingsData.total} />
                    ))}
                  </View>
                </View>

                {/* Individual reviews */}
                {ratingsData.reviews.map(r => <ReviewCard key={r.id} item={r} />)}
              </>
            )}
          </View>

          {/* ── Activity history ── */}
          <View style={gp.section}>
            <Text style={gp.sectionTitle}>📊 Activity History</Text>
            {loading ? (
              <ActivityIndicator color={COLORS.primaryDark} style={{ marginVertical: SPACING.md }} />
            ) : history.length === 0 ? (
              <View style={gp.emptyHistory}>
                <Text style={{ fontSize: 32 }}>📭</Text>
                <Text style={gp.emptyTxt}>No activity yet</Text>
              </View>
            ) : (
              history.map((item, idx) => {
                const monthName = MONTH_NAMES[(item.month ?? 1) - 1];
                const itemPaid  = item.is_paid;
                return (
                  <View key={`${item.year}-${item.month}`} style={[gp.histRow, idx < history.length - 1 && gp.histRowBorder]}>
                    <View style={{ flex: 1 }}>
                      <Text style={gp.histMonth}>{monthName} {item.year}</Text>
                      <Text style={gp.histSub}>{item.total_packages} package{item.total_packages !== 1 ? 's' : ''}</Text>
                    </View>
                    <View style={gp.histRight}>
                      <Text style={gp.histEarnings}>₱{Number(item.total_earnings ?? 0).toLocaleString()}</Text>
                      <View style={[gp.histBadge, { backgroundColor: itemPaid ? COLORS.success + '20' : COLORS.warning + '20' }]}>
                        <Text style={[gp.histBadgeTxt, { color: itemPaid ? COLORS.success : COLORS.warning }]}>
                          {itemPaid ? 'PAID' : 'PENDING'}
                        </Text>
                      </View>
                    </View>
                  </View>
                );
              })
            )}
          </View>

          {/* ── Account settings ── */}
          <View style={gp.section}>
            <Text style={gp.sectionTitle}>⚙️ Account Settings</Text>
            {[
              { icon: 'key-outline',         label: 'Change Password', onPress: () => Alert.alert('Coming Soon', 'Change Password will be available soon.') },
              { icon: 'help-circle-outline', label: 'Help & Support',  onPress: () => Alert.alert('Coming Soon', 'Help & Support will be available soon.') },
            ].map((item, idx, arr) => (
              <TouchableOpacity
                key={item.label}
                style={[gp.menuRow, idx === arr.length - 1 && { borderBottomWidth: 0 }]}
                onPress={item.onPress}
                activeOpacity={0.75}
              >
                <Ionicons name={item.icon as any} size={20} color={COLORS.text} />
                <Text style={gp.menuLabel}>{item.label}</Text>
                <Ionicons name="chevron-forward-outline" size={16} color={COLORS.textMuted} />
              </TouchableOpacity>
            ))}
          </View>

          {/* ── About ── */}
          <View style={gp.section}>
            <Text style={gp.sectionTitle}>ℹ️ About Opol Tourism</Text>
            <Text style={gp.aboutText}>
              Municipality of Opol, Northern Mindanao, Philippines{'\n\n'}
              As a Tourist Guide, you help tourists discover the beautiful destinations of Opol.
            </Text>
          </View>

          {/* ── Logout ── */}
          <TouchableOpacity style={gp.logoutBtn} onPress={handleLogout} activeOpacity={0.85}>
            <Ionicons name="log-out-outline" size={20} color={COLORS.white} />
            <Text style={gp.logoutText}>Logout</Text>
          </TouchableOpacity>

          <View style={{ height: SPACING.xxl }} />
        </View>
      </ScrollView>

      {/* ── Edit Profile Modal ── */}
      <Modal visible={editVisible} animationType="slide" transparent onRequestClose={() => setEditVisible(false)}>
        <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
          <TouchableOpacity style={gp.modalBackdrop} activeOpacity={1} onPress={() => setEditVisible(false)} />
          <View style={gp.modalSheet}>
            <View style={gp.modalHandle} />
            <Text style={gp.modalTitle}>Edit Profile</Text>

            <Text style={gp.inputLabel}>Full Name *</Text>
            <TextInput style={gp.input} value={editName} onChangeText={setEditName} placeholder="Your full name" placeholderTextColor={COLORS.textMuted} />

            <Text style={gp.inputLabel}>Phone</Text>
            <TextInput style={gp.input} value={editPhone} onChangeText={setEditPhone} placeholder="e.g. 09XXXXXXXXX" placeholderTextColor={COLORS.textMuted} keyboardType="phone-pad" />

            <Text style={gp.inputLabel}>Bio</Text>
            <TextInput style={[gp.input, gp.bioInput]} value={editBio} onChangeText={setEditBio} placeholder="Tell tourists about yourself..." placeholderTextColor={COLORS.textMuted} multiline numberOfLines={4} textAlignVertical="top" />

            <TouchableOpacity style={gp.saveBtn} onPress={saveProfile} activeOpacity={0.85} disabled={saving}>
              {saving ? <ActivityIndicator color="#fff" /> : (
                <>
                  <Ionicons name="checkmark" size={18} color="#fff" />
                  <Text style={gp.saveBtnTxt}>Save Changes</Text>
                </>
              )}
            </TouchableOpacity>
          </View>
        </KeyboardAvoidingView>
      </Modal>
    </>
  );
}

// ── Review card styles ──
const rv = StyleSheet.create({
  summary:    { flexDirection: 'row', alignItems: 'center', marginBottom: SPACING.md, paddingBottom: SPACING.md, borderBottomWidth: 1, borderBottomColor: COLORS.border },
  bigRating:  { fontSize: 42, fontWeight: '800', color: COLORS.text, lineHeight: 48 },
  totalText:  { fontSize: 11, color: COLORS.textMuted, textAlign: 'center' },
  card:       { backgroundColor: '#f8fafc', borderRadius: RADIUS.md, padding: SPACING.sm, marginBottom: SPACING.sm },
  row:        { flexDirection: 'row', alignItems: 'flex-start', gap: SPACING.sm, marginBottom: 6 },
  avatar:     { width: 36, height: 36, borderRadius: 18, backgroundColor: COLORS.primaryDark + '20', justifyContent: 'center', alignItems: 'center' },
  avatarText: { fontSize: 13, fontWeight: '700', color: COLORS.primaryDark },
  name:       { fontWeight: '700', fontSize: FONTS.sizes.sm, color: COLORS.text },
  pkg:        { fontSize: 11, color: COLORS.textMuted, marginTop: 1 },
  stars:      { flexDirection: 'row', gap: 1 },
  date:       { fontSize: 10, color: COLORS.textMuted, marginTop: 2 },
  comment:    { fontSize: 13, color: COLORS.text, fontStyle: 'italic', lineHeight: 18, paddingLeft: 44 },
});

// ── Main styles (unchanged from original) ──
const gp = StyleSheet.create({
  container:      { flex: 1, backgroundColor: COLORS.background },
  header:         { alignItems: 'center', paddingBottom: SPACING.xl, paddingHorizontal: SPACING.md },
  avatarCircle:   { width: 88, height: 88, borderRadius: 44, backgroundColor: 'rgba(255,255,255,0.25)', justifyContent: 'center', alignItems: 'center', marginBottom: SPACING.sm },
  avatarText:     { fontSize: FONTS.sizes.h1, fontWeight: '800', color: COLORS.white },
  name:           { fontSize: FONTS.sizes.xxl, fontWeight: '800', color: COLORS.white },
  email:          { color: 'rgba(255,255,255,0.8)', fontSize: FONTS.sizes.sm, marginTop: 2 },
  phone:          { color: 'rgba(255,255,255,0.8)', fontSize: FONTS.sizes.sm },
  ratingBadge:    { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(255,255,255,0.2)', borderRadius: RADIUS.full, paddingHorizontal: SPACING.md, paddingVertical: 4, marginTop: SPACING.sm },
  ratingBadgeText:{ color: COLORS.white, fontSize: FONTS.sizes.xs, fontWeight: '700' },
  roleBadge:      { backgroundColor: 'rgba(255,255,255,0.2)', borderRadius: RADIUS.full, paddingHorizontal: SPACING.md, paddingVertical: 4, marginTop: SPACING.sm },
  roleText:       { color: COLORS.white, fontSize: FONTS.sizes.xs, fontWeight: '700' },
  editBtn:        { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: '#fff', borderRadius: RADIUS.lg, paddingHorizontal: SPACING.md, paddingVertical: 8, marginTop: SPACING.md },
  editBtnTxt:     { fontWeight: '700', fontSize: FONTS.sizes.sm, color: COLORS.primaryDark },
  body:           { padding: SPACING.md },
  statsRow:       { flexDirection: 'row', gap: SPACING.sm },
  statCard:       { flex: 1, minWidth: 0, backgroundColor: COLORS.white, borderRadius: RADIUS.lg, padding: SPACING.sm, alignItems: 'center', ...SHADOW },
  statValue:      { fontSize: FONTS.sizes.xxl, fontWeight: '800', textAlign: 'center', width: '100%' },
  statLabel:      { fontSize: 10, color: COLORS.textMuted, textAlign: 'center', marginTop: 2, lineHeight: 14 },
  section:        { backgroundColor: COLORS.white, borderRadius: RADIUS.lg, padding: SPACING.md, marginBottom: SPACING.md, ...SHADOW },
  sectionTitle:   { fontWeight: '700', fontSize: FONTS.sizes.md, color: COLORS.text, marginBottom: SPACING.sm },
  histRow:        { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: SPACING.sm },
  histRowBorder:  { borderBottomWidth: 1, borderBottomColor: COLORS.border },
  histMonth:      { fontWeight: '700', fontSize: FONTS.sizes.sm, color: COLORS.text },
  histSub:        { color: COLORS.textMuted, fontSize: FONTS.sizes.xs, marginTop: 2 },
  histRight:      { alignItems: 'flex-end', gap: 4 },
  histEarnings:   { fontWeight: '800', fontSize: FONTS.sizes.md, color: COLORS.primaryDark },
  histBadge:      { borderRadius: RADIUS.full, paddingHorizontal: 8, paddingVertical: 3 },
  histBadgeTxt:   { fontWeight: '700', fontSize: FONTS.sizes.xs },
  emptyHistory:   { alignItems: 'center', paddingVertical: SPACING.lg, gap: SPACING.sm },
  emptyTxt:       { color: COLORS.textMuted, fontSize: FONTS.sizes.sm },
  menuRow:        { flexDirection: 'row', alignItems: 'center', gap: SPACING.md, paddingVertical: 13, borderBottomWidth: 1, borderBottomColor: COLORS.border },
  menuLabel:      { flex: 1, fontSize: FONTS.sizes.md, color: COLORS.text },
  aboutText:      { color: COLORS.textMuted, fontSize: FONTS.sizes.sm, lineHeight: 20 },
  logoutBtn:      { backgroundColor: COLORS.danger, borderRadius: RADIUS.lg, padding: SPACING.md, flexDirection: 'row', justifyContent: 'center', alignItems: 'center', gap: SPACING.sm },
  logoutText:     { color: COLORS.white, fontWeight: '700', fontSize: FONTS.sizes.md },
  modalBackdrop:  { flex: 1, backgroundColor: 'rgba(0,0,0,0.35)' },
  modalSheet:     { backgroundColor: '#fff', borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: SPACING.lg, paddingBottom: SPACING.xl },
  modalHandle:    { width: 40, height: 4, backgroundColor: COLORS.border, borderRadius: RADIUS.full, alignSelf: 'center', marginBottom: SPACING.md },
  modalTitle:     { fontWeight: '800', fontSize: FONTS.sizes.xl, color: COLORS.text, marginBottom: SPACING.md },
  inputLabel:     { fontWeight: '600', fontSize: FONTS.sizes.sm, color: COLORS.text, marginBottom: 4 },
  input:          { backgroundColor: COLORS.background, borderRadius: RADIUS.lg, paddingHorizontal: SPACING.md, paddingVertical: 13, fontSize: FONTS.sizes.sm, color: COLORS.text, borderWidth: 1, borderColor: COLORS.border, marginBottom: SPACING.md },
  bioInput:       { height: 100, paddingTop: SPACING.sm },
  saveBtn:        { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: SPACING.sm, backgroundColor: COLORS.primaryDark, borderRadius: RADIUS.xl, paddingVertical: 15, marginTop: SPACING.xs },
  saveBtnTxt:     { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.md },
});