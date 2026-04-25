import React, { useState, useEffect, useCallback, useRef } from 'react';
import {
  View, Text, FlatList, TouchableOpacity, StyleSheet,
  ActivityIndicator, RefreshControl, Image, Modal,
  ScrollView, Dimensions, Alert, Animated, TextInput,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useAuthStore } from '../../../stores/authStore';
import { bookingApi } from '../../../services/api';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../constants/theme';

const { height: SH } = Dimensions.get('window');

// ─────────────────────────────────────────────────────────────
// Types
// ─────────────────────────────────────────────────────────────
interface Package {
  id: string;
  name: string;
  description?: string;
  price: number;
  duration_hours: number;
  max_group_size: number;
  meeting_point?: string;
  spots_included?: string[];
  tour_guide_id?: string | null;
  is_active: boolean;
}

interface Guide {
  id: string;
  full_name: string;
  email: string;
  phone?: string;
  bio?: string;
  avatar_url?: string;
  avg_rating?: number;
  total_tours?: number;
}

interface MyBooking {
  id: string;
  package_name: string;
  guide_name: string;
  guide_avatar?: string;
  booking_date: string;
  group_size: number;
  total_price: number;
  status: 'pending' | 'accepted' | 'rejected' | 'completed' | 'cancelled' | 'pending_confirmation';
  meeting_point?: string;
  rejection_reason?: string;
  rating?: number;
  review?: string;
}

type Step = 'list' | 'package_detail' | 'guide_select' | 'guide_detail' | 'form';

const STATUS_COLOR: Record<string, string> = {
  pending:              '#f59e0b',
  accepted:             '#667eea',
  completed:            '#22c55e',
  rejected:             '#ef4444',
  cancelled:            '#6b7280',
  pending_confirmation: '#7c3aed',
};

const STATUS_LABEL: Record<string, string> = {
  pending:              'PENDING',
  accepted:             'ACCEPTED',
  completed:            'COMPLETED',
  rejected:             'REJECTED',
  cancelled:            'CANCELLED',
  pending_confirmation: 'AWAITING CONFIRMATION',
};

// ─────────────────────────────────────────────────────────────
// Date helpers
// ─────────────────────────────────────────────────────────────
function getNext14Days() {
  const days = [];
  for (let i = 1; i <= 14; i++) {
    const d = new Date();
    d.setDate(d.getDate() + i);
    days.push(d);
  }
  return days;
}

function fmtDate(d: Date) {
  return d.toISOString().split('T')[0];
}

function displayDate(dateStr: string) {
  return new Date(dateStr).toLocaleDateString('en-PH', {
    weekday: 'short', month: 'short', day: 'numeric', year: 'numeric',
  });
}

// ─────────────────────────────────────────────────────────────
// Main Screen
// ─────────────────────────────────────────────────────────────
export default function TouristBookingScreen() {
  const insets = useSafeAreaInsets();
  const { user } = useAuthStore();

  // ── Data state ──
  const [packages, setPackages]       = useState<Package[]>([]);
  const [myBookings, setMyBookings]   = useState<MyBooking[]>([]);
  const [guides, setGuides]           = useState<Guide[]>([]);
  const [loading, setLoading]         = useState(true);
  const [refreshing, setRefreshing]   = useState(false);
  const [submitting, setSubmitting]   = useState(false);

  // ── Flow state ──
  const [step, setStep]                       = useState<Step>('list');
  const [selectedPackage, setSelectedPackage] = useState<Package | null>(null);
  const [selectedGuide, setSelectedGuide]     = useState<Guide | null>(null);
  const [previewGuide, setPreviewGuide]       = useState<Guide | null>(null);
  const [selectedDate, setSelectedDate]       = useState<string>('');
  const [groupSize, setGroupSize]             = useState(1);
  const [notes, setNotes]                     = useState('');
  const [showSummary, setShowSummary]         = useState(false);

  // ── Tab ──
  const [activeTab, setActiveTab] = useState<'packages' | 'mybookings'>('packages');

  // ── Confirm modal ──
  const [confirmingId, setConfirmingId]   = useState<string | null>(null);
  const [confirming, setConfirming]       = useState(false);

  // ── Rate modal ──
  const [rateBooking, setRateBooking]     = useState<MyBooking | null>(null);
  const [rateStars, setRateStars]         = useState(0);
  const [rateComment, setRateComment]     = useState('');
  const [ratingSubmitting, setRatingSubmitting] = useState(false);

  const slideAnim = useRef(new Animated.Value(SH)).current;

  const openSheet = () => {
    Animated.spring(slideAnim, { toValue: 0, useNativeDriver: true, tension: 80, friction: 12 }).start();
  };

  const closeSheet = () => {
    Animated.timing(slideAnim, { toValue: SH, duration: 220, useNativeDriver: true }).start(() => {
      setStep('list');
      setSelectedPackage(null);
      setSelectedGuide(null);
      setPreviewGuide(null);
      setSelectedDate('');
      setGroupSize(1);
      setNotes('');
    });
  };

  // ── Load data ──
  const load = useCallback(async () => {
    try {
      const [pkgRes, bookRes] = await Promise.all([
        bookingApi.packages(),
        bookingApi.mine(),
      ]);
      setPackages(pkgRes.data?.data ?? pkgRes.data ?? []);
      setMyBookings(bookRes.data?.data ?? bookRes.data ?? []);
    } catch (e) {
      console.warn('TouristBooking load error', e);
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => { load(); }, [load]);

  // ── Open package detail ──
  const openPackage = async (pkg: Package) => {
    setSelectedPackage(pkg);
    setStep('package_detail');
    openSheet();
    try {
      const res = await bookingApi.packageGuides(pkg.id);
      setGuides(res.data?.data ?? res.data ?? []);
    } catch {
      setGuides([]);
    }
  };

  // ── Confirm booking ──
  const confirmBooking = async () => {
    if (!selectedPackage || !selectedGuide || !selectedDate) return;
    setSubmitting(true);
    try {
      await bookingApi.create({
        package_id:    selectedPackage.id,
        tour_guide_id: selectedGuide.id,
        booking_date:  selectedDate,
        group_size:    groupSize,
        notes:         notes,
        meeting_point: selectedPackage.meeting_point,
      });
      setShowSummary(false);
      await load();
      closeSheet();
      setActiveTab('mybookings');
    } catch (e: any) {
      Alert.alert('Booking Failed', e?.response?.data?.message ?? 'Something went wrong. Please try again.');
    } finally {
      setSubmitting(false);
    }
  };

  // ── Confirm tour completion ──
  const handleConfirmDone = async () => {
    if (!confirmingId) return;
    setConfirming(true);
    try {
      await bookingApi.confirmComplete(confirmingId);
      setConfirmingId(null);
      await load();
    } catch (err: any) {
      console.log('❌ confirm error:', err?.response?.status, JSON.stringify(err?.response?.data));
      Alert.alert('Error', 'Failed to confirm. Please try again.');
    } finally {
      setConfirming(false);
    }
  };

  // ── Submit rating ──
  const handleSubmitRating = async () => {
    if (!rateBooking || rateStars === 0) {
      Alert.alert('Select a rating', 'Please tap a star to rate your guide.');
      return;
    }
    setRatingSubmitting(true);
    try {
      await bookingApi.rate(rateBooking.id, { rating: rateStars, comment: rateComment.trim() || undefined });
      setRateBooking(null);
      setRateStars(0);
      setRateComment('');
      await load();
    } catch (err: any) {
      Alert.alert('Error', err?.response?.data?.message ?? 'Failed to submit rating.');
    } finally {
      setRatingSubmitting(false);
    }
  };

  // ─────────────────────────────────────────────────────────
  // Render: Package card
  // ─────────────────────────────────────────────────────────
  const renderPackage = ({ item }: { item: Package }) => (
    <TouchableOpacity style={s.pkgCard} onPress={() => openPackage(item)} activeOpacity={0.88}>
      <LinearGradient
        colors={COLORS.gradient ?? ['#667eea', '#764ba2']}
        style={s.pkgCardGrad}
        start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }}
      >
        <View style={s.pkgCardInner}>
          <View style={{ flex: 1 }}>
            <Text style={s.pkgName} numberOfLines={2}>{item.name}</Text>
            <View style={s.pkgMeta}>
              <Ionicons name="time-outline" size={13} color="rgba(255,255,255,0.8)" />
              <Text style={s.pkgMetaTxt}>{item.duration_hours}h</Text>
              <Ionicons name="people-outline" size={13} color="rgba(255,255,255,0.8)" />
              <Text style={s.pkgMetaTxt}>Max {item.max_group_size}</Text>
            </View>
            {item.description ? (
              <Text style={s.pkgDesc} numberOfLines={2}>{item.description}</Text>
            ) : null}
          </View>
          <View style={s.pkgPriceBox}>
            <Text style={s.pkgPrice}>₱{Number(item.price).toLocaleString()}</Text>
            <Text style={s.pkgPriceLbl}>per group</Text>
            <View style={s.pkgArrow}>
              <Ionicons name="arrow-forward" size={16} color="#fff" />
            </View>
          </View>
        </View>
      </LinearGradient>
    </TouchableOpacity>
  );

  // ─────────────────────────────────────────────────────────
  // Render: My booking card
  // ─────────────────────────────────────────────────────────
  const renderMyBooking = ({ item }: { item: MyBooking }) => {
    const color = STATUS_COLOR[item.status] ?? '#6b7280';
    const label = STATUS_LABEL[item.status] ?? item.status.toUpperCase();

    return (
      <View style={s.myBookCard}>
        <View style={s.myBookHeader}>
          <View style={s.myBookIconBox}>
            <Ionicons name="calendar" size={20} color={COLORS.primary} />
          </View>
          <View style={{ flex: 1 }}>
            <Text style={s.myBookPkg} numberOfLines={1}>{item.package_name}</Text>
            <Text style={s.myBookGuide}>Guide: {item.guide_name}</Text>
          </View>
          <View style={[s.statusBadge, { backgroundColor: color + '1A' }]}>
            <Text style={[s.statusTxt, { color }]}>{label}</Text>
          </View>
        </View>

        <View style={s.myBookMeta}>
          <Ionicons name="calendar-outline" size={12} color={COLORS.textMuted} />
          <Text style={s.myBookMetaTxt}>{displayDate(item.booking_date)}</Text>
          <Ionicons name="people-outline" size={12} color={COLORS.textMuted} />
          <Text style={s.myBookMetaTxt}>{item.group_size} pax</Text>
        </View>

        {item.meeting_point ? (
          <View style={s.myBookMeta}>
            <Ionicons name="location-outline" size={12} color={COLORS.textMuted} />
            <Text style={s.myBookMetaTxt}>{item.meeting_point}</Text>
          </View>
        ) : null}

        {/* Rejection reason */}
        {item.status === 'rejected' && item.rejection_reason ? (
          <View style={s.rejectionBox}>
            <Ionicons name="close-circle-outline" size={13} color="#ef4444" />
            <Text style={s.rejectionText}>Reason: {item.rejection_reason}</Text>
          </View>
        ) : null}

        {/* Awaiting confirmation notice */}
        {item.status === 'pending_confirmation' ? (
          <View style={s.awaitingBox}>
            <Ionicons name="hourglass-outline" size={13} color="#7c3aed" />
            <Text style={s.awaitingText}>Your guide marked this tour as done. Please confirm to complete it.</Text>
          </View>
        ) : null}

        <View style={s.myBookFooter}>
          <Text style={s.myBookAmount}>₱{Number(item.total_price).toLocaleString()}</Text>

          {/* Confirm done button */}
          {item.status === 'pending_confirmation' && (
            <TouchableOpacity
              style={s.confirmBtn}
              onPress={() => setConfirmingId(item.id)}
              activeOpacity={0.85}
            >
              <Ionicons name="checkmark-circle-outline" size={14} color="#fff" />
              <Text style={s.confirmBtnTxt}>Confirm Done</Text>
            </TouchableOpacity>
          )}

          {/* Rate button */}
          {item.status === 'completed' && !item.rating && (
            <TouchableOpacity
              style={s.rateBtn}
              onPress={() => {
                setRateBooking(item);
                setRateStars(0);
                setRateComment('');
              }}
              activeOpacity={0.85}
            >
              <Ionicons name="star-outline" size={14} color={COLORS.primary} />
              <Text style={s.rateBtnTxt}>Rate Guide</Text>
            </TouchableOpacity>
          )}

          {/* Existing rating */}
          {item.rating ? (
            <View style={s.ratingRow}>
              {Array.from({ length: 5 }).map((_, i) => (
                <Ionicons key={i} name="star" size={12}
                  color={i < item.rating! ? '#fbbf24' : COLORS.border} />
              ))}
            </View>
          ) : null}
        </View>
      </View>
    );
  };

  // ─────────────────────────────────────────────────────────
  // Sheet content by step
  // ─────────────────────────────────────────────────────────
  const renderSheetContent = () => {
    if (!selectedPackage) return null;

    // ── Package Detail ──
    if (step === 'package_detail') return (
      <View style={{ flex: 1 }}>
        <LinearGradient
          colors={COLORS.gradient ?? ['#667eea', '#764ba2']}
          style={sh.pkgHero}
          start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }}
        >
          <TouchableOpacity style={sh.closeBtn} onPress={closeSheet}>
            <Ionicons name="close" size={22} color="#fff" />
          </TouchableOpacity>
          <Text style={sh.pkgHeroName}>{selectedPackage.name}</Text>
          <Text style={sh.pkgHeroPrice}>₱{Number(selectedPackage.price).toLocaleString()}</Text>
        </LinearGradient>

        <ScrollView style={sh.body} showsVerticalScrollIndicator={false}>
          <View style={sh.detailRow}>
            <View style={sh.detailItem}>
              <Ionicons name="time-outline" size={18} color={COLORS.primary} />
              <Text style={sh.detailVal}>{selectedPackage.duration_hours}h</Text>
              <Text style={sh.detailLbl}>Duration</Text>
            </View>
            <View style={sh.detailItem}>
              <Ionicons name="people-outline" size={18} color={COLORS.primary} />
              <Text style={sh.detailVal}>{selectedPackage.max_group_size}</Text>
              <Text style={sh.detailLbl}>Max Group</Text>
            </View>
            {selectedPackage.meeting_point ? (
              <View style={sh.detailItem}>
                <Ionicons name="location-outline" size={18} color={COLORS.primary} />
                <Text style={sh.detailVal} numberOfLines={1}>{selectedPackage.meeting_point}</Text>
                <Text style={sh.detailLbl}>Meeting Point</Text>
              </View>
            ) : null}
          </View>

          {selectedPackage.description ? (
            <View style={sh.section}>
              <Text style={sh.sectionTitle}>About this package</Text>
              <Text style={sh.desc}>{selectedPackage.description}</Text>
            </View>
          ) : null}

          <View style={{ height: 100 }} />
        </ScrollView>

        <View style={sh.footer}>
          <TouchableOpacity style={sh.bookNowBtn} onPress={() => setStep('guide_select')} activeOpacity={0.88}>
            <LinearGradient
              colors={COLORS.gradient ?? ['#667eea', '#764ba2']}
              style={sh.bookNowGrad}
              start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
            >
              <Text style={sh.bookNowTxt}>Book Now</Text>
              <Ionicons name="arrow-forward" size={18} color="#fff" />
            </LinearGradient>
          </TouchableOpacity>
        </View>
      </View>
    );

    // ── Guide Selection ──
    if (step === 'guide_select') return (
      <View style={{ flex: 1 }}>
        <View style={sh.sheetHeader}>
          <TouchableOpacity onPress={() => setStep('package_detail')} style={sh.backBtn}>
            <Ionicons name="arrow-back" size={20} color={COLORS.text} />
          </TouchableOpacity>
          <Text style={sh.sheetTitle}>Choose a Guide</Text>
          <TouchableOpacity onPress={closeSheet}>
            <Ionicons name="close" size={20} color={COLORS.textMuted} />
          </TouchableOpacity>
        </View>

        {guides.length === 0 ? (
          <View style={sh.emptyBox}>
            <Text style={{ fontSize: 40 }}>🧭</Text>
            <Text style={sh.emptyTxt}>No guides available for this package</Text>
          </View>
        ) : (
          <FlatList
            data={guides}
            keyExtractor={g => g.id}
            contentContainerStyle={{ padding: SPACING.md, paddingBottom: 100 }}
            renderItem={({ item: g }) => (
              <View style={sh.guideCard}>
                <TouchableOpacity
                  style={sh.guideCardInner}
                  onPress={() => { setPreviewGuide(g); setStep('guide_detail'); }}
                  activeOpacity={0.88}
                >
                  <View style={sh.guideAvatar}>
                    {g.avatar_url
                      ? <Image source={{ uri: g.avatar_url }} style={sh.guideAvatarImg} />
                      : <Text style={sh.guideAvatarTxt}>
                          {g.full_name.split(' ').map(n => n[0]).slice(0, 2).join('').toUpperCase()}
                        </Text>
                    }
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text style={sh.guideName}>{g.full_name}</Text>
                    {g.avg_rating ? (
                      <View style={sh.guideRatingRow}>
                        <Ionicons name="star" size={12} color="#fbbf24" />
                        <Text style={sh.guideRatingTxt}>{Number(g.avg_rating).toFixed(1)}</Text>
                        {g.total_tours ? <Text style={sh.guideToursTxt}>· {g.total_tours} tours</Text> : null}
                      </View>
                    ) : null}
                    {g.bio ? <Text style={sh.guideBio} numberOfLines={2}>{g.bio}</Text> : null}
                  </View>
                  <Ionicons name="chevron-forward" size={16} color={COLORS.textMuted} />
                </TouchableOpacity>

                <TouchableOpacity
                  style={sh.selectGuideBtn}
                  onPress={() => { setSelectedGuide(g); setStep('form'); }}
                  activeOpacity={0.85}
                >
                  <Text style={sh.selectGuideTxt}>Select</Text>
                </TouchableOpacity>
              </View>
            )}
          />
        )}
      </View>
    );

    // ── Guide Detail ──
    if (step === 'guide_detail' && previewGuide) return (
      <View style={{ flex: 1 }}>
        <View style={sh.sheetHeader}>
          <TouchableOpacity onPress={() => { setStep('guide_select'); setPreviewGuide(null); }} style={sh.backBtn}>
            <Ionicons name="arrow-back" size={20} color={COLORS.text} />
          </TouchableOpacity>
          <Text style={sh.sheetTitle}>Guide Details</Text>
          <TouchableOpacity onPress={closeSheet}>
            <Ionicons name="close" size={20} color={COLORS.textMuted} />
          </TouchableOpacity>
        </View>

        <ScrollView contentContainerStyle={{ padding: SPACING.md, paddingBottom: 120 }}>
          <View style={sh.guideDetailHeader}>
            <View style={sh.guideDetailAvatar}>
              {previewGuide.avatar_url
                ? <Image source={{ uri: previewGuide.avatar_url }} style={sh.guideDetailAvatarImg} />
                : <Text style={sh.guideDetailAvatarTxt}>
                    {previewGuide.full_name.split(' ').map(n => n[0]).slice(0, 2).join('').toUpperCase()}
                  </Text>
              }
            </View>
            <Text style={sh.guideDetailName}>{previewGuide.full_name}</Text>
            {previewGuide.avg_rating ? (
              <View style={sh.guideDetailRatingRow}>
                {Array.from({ length: 5 }).map((_, i) => (
                  <Ionicons key={i} name="star" size={14}
                    color={i < Math.round(previewGuide.avg_rating!) ? '#fbbf24' : COLORS.border} />
                ))}
                <Text style={sh.guideDetailRatingTxt}>{Number(previewGuide.avg_rating).toFixed(1)}</Text>
              </View>
            ) : null}
            {previewGuide.total_tours ? (
              <Text style={sh.guideDetailTours}>{previewGuide.total_tours} tours completed</Text>
            ) : null}
          </View>

          {previewGuide.bio ? (
            <View style={sh.section}>
              <Text style={sh.sectionTitle}>About</Text>
              <Text style={sh.desc}>{previewGuide.bio}</Text>
            </View>
          ) : null}

          {previewGuide.phone ? (
            <View style={sh.contactRow}>
              <Ionicons name="call-outline" size={16} color={COLORS.primary} />
              <Text style={sh.contactTxt}>{previewGuide.phone}</Text>
            </View>
          ) : null}
        </ScrollView>

        <View style={sh.footer}>
          <TouchableOpacity
            style={sh.bookNowBtn}
            onPress={() => { setSelectedGuide(previewGuide); setStep('form'); }}
            activeOpacity={0.88}
          >
            <LinearGradient
              colors={COLORS.gradient ?? ['#667eea', '#764ba2']}
              style={sh.bookNowGrad}
              start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
            >
              <Text style={sh.bookNowTxt}>Select this Guide</Text>
              <Ionicons name="checkmark-circle" size={18} color="#fff" />
            </LinearGradient>
          </TouchableOpacity>
        </View>
      </View>
    );

    // ── Booking Form ──
    if (step === 'form') {
      const days = getNext14Days();
      return (
        <View style={{ flex: 1 }}>
          <View style={sh.sheetHeader}>
            <TouchableOpacity onPress={() => setStep('guide_select')} style={sh.backBtn}>
              <Ionicons name="arrow-back" size={20} color={COLORS.text} />
            </TouchableOpacity>
            <Text style={sh.sheetTitle}>Booking Details</Text>
            <TouchableOpacity onPress={closeSheet}>
              <Ionicons name="close" size={20} color={COLORS.textMuted} />
            </TouchableOpacity>
          </View>

          <ScrollView contentContainerStyle={{ padding: SPACING.md, paddingBottom: 120 }} showsVerticalScrollIndicator={false}>
            <View style={sh.summaryBar}>
              <Text style={sh.summaryBarPkg} numberOfLines={1}>{selectedPackage.name}</Text>
              <Text style={sh.summaryBarGuide}>Guide: {selectedGuide?.full_name}</Text>
            </View>

            <Text style={sh.fieldLabel}>Select Date <Text style={{ color: COLORS.danger }}>*</Text></Text>
            <ScrollView horizontal showsHorizontalScrollIndicator={false} style={sh.dateScroll}>
              {days.map(d => {
                const str = fmtDate(d);
                const isSelected = selectedDate === str;
                return (
                  <TouchableOpacity
                    key={str}
                    style={[sh.dateChip, isSelected && sh.dateChipActive]}
                    onPress={() => setSelectedDate(str)}
                    activeOpacity={0.8}
                  >
                    <Text style={[sh.dateChipDay, isSelected && sh.dateChipTxtActive]}>
                      {d.toLocaleDateString('en-PH', { weekday: 'short' })}
                    </Text>
                    <Text style={[sh.dateChipNum, isSelected && sh.dateChipTxtActive]}>
                      {d.getDate()}
                    </Text>
                    <Text style={[sh.dateChipMon, isSelected && sh.dateChipTxtActive]}>
                      {d.toLocaleDateString('en-PH', { month: 'short' })}
                    </Text>
                  </TouchableOpacity>
                );
              })}
            </ScrollView>

            <Text style={[sh.fieldLabel, { marginTop: SPACING.md }]}>Group Size</Text>
            <View style={sh.counterRow}>
              <TouchableOpacity style={sh.counterBtn} onPress={() => setGroupSize(v => Math.max(1, v - 1))}>
                <Ionicons name="remove" size={20} color={COLORS.primary} />
              </TouchableOpacity>
              <Text style={sh.counterVal}>{groupSize}</Text>
              <TouchableOpacity style={sh.counterBtn} onPress={() => setGroupSize(v => Math.min(selectedPackage.max_group_size, v + 1))}>
                <Ionicons name="add" size={20} color={COLORS.primary} />
              </TouchableOpacity>
              <Text style={sh.counterMax}>/ {selectedPackage.max_group_size} max</Text>
            </View>

            <Text style={[sh.fieldLabel, { marginTop: SPACING.md }]}>Notes (Optional)</Text>
            <View style={sh.notesInput}>
              <Text
                style={[sh.notesText, !notes && { color: COLORS.textMuted }]}
                onPress={() => Alert.prompt?.('Notes', 'Add any special requests', (txt) => setNotes(txt ?? ''), 'plain-text', notes)}
              >
                {notes || 'Add any special requests or notes…'}
              </Text>
            </View>
          </ScrollView>

          <View style={sh.footer}>
            <TouchableOpacity
              style={[sh.bookNowBtn, !selectedDate && sh.bookNowDisabled]}
              onPress={() => {
                if (!selectedDate) {
                  Alert.alert('Select a date', 'Please pick a booking date to continue.');
                  return;
                }
                setShowSummary(true);
              }}
              disabled={!selectedDate}
              activeOpacity={0.88}
            >
              <LinearGradient
                colors={selectedDate ? (COLORS.gradient ?? ['#667eea', '#764ba2']) : ['#d1d5db', '#9ca3af']}
                style={sh.bookNowGrad}
                start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
              >
                <Text style={sh.bookNowTxt}>Review Booking</Text>
                <Ionicons name="arrow-forward" size={18} color="#fff" />
              </LinearGradient>
            </TouchableOpacity>
          </View>
        </View>
      );
    }

    return null;
  };

  // ─────────────────────────────────────────────────────────
  // Main render
  // ─────────────────────────────────────────────────────────
  return (
    <View style={s.root}>

      {/* ── Header ── */}
      <LinearGradient
        colors={COLORS.gradient ?? ['#667eea', '#764ba2']}
        style={[s.header, { paddingTop: insets.top + SPACING.sm }]}
      >
        <Text style={s.hTitle}>🧳 Bookings</Text>
        <Text style={s.hSub}>Browse packages & manage your tours</Text>

        <View style={s.tabBar}>
          {(['packages', 'mybookings'] as const).map(tab => (
            <TouchableOpacity
              key={tab}
              style={[s.tabBtn, activeTab === tab && s.tabBtnActive]}
              onPress={() => setActiveTab(tab)}
              activeOpacity={0.8}
            >
              <Text style={[s.tabTxt, activeTab === tab && s.tabTxtActive]}>
                {tab === 'packages' ? 'Packages' : 'My Bookings'}
              </Text>
              {tab === 'mybookings' && myBookings.length > 0 && (
                <View style={[s.tabBadge, activeTab === tab && s.tabBadgeActive]}>
                  <Text style={[s.tabBadgeTxt, activeTab === tab && s.tabBadgeTxtActive]}>
                    {myBookings.length}
                  </Text>
                </View>
              )}
            </TouchableOpacity>
          ))}
        </View>
      </LinearGradient>

      {/* ── Content ── */}
      {loading ? (
        <View style={s.center}>
          <ActivityIndicator size="large" color={COLORS.primary} />
        </View>
      ) : activeTab === 'packages' ? (
        <FlatList
          data={packages}
          keyExtractor={p => p.id}
          renderItem={renderPackage}
          contentContainerStyle={s.list}
          showsVerticalScrollIndicator={false}
          refreshControl={
            <RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={COLORS.primary} />
          }
          ListEmptyComponent={
            <View style={s.emptyWrap}>
              <Text style={{ fontSize: 52 }}>📦</Text>
              <Text style={s.emptyTitle}>No packages available</Text>
              <Text style={s.emptySub}>Check back soon</Text>
            </View>
          }
        />
      ) : (
        <FlatList
          data={myBookings}
          keyExtractor={b => b.id}
          renderItem={renderMyBooking}
          contentContainerStyle={s.list}
          showsVerticalScrollIndicator={false}
          refreshControl={
            <RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={COLORS.primary} />
          }
          ListEmptyComponent={
            <View style={s.emptyWrap}>
              <Text style={{ fontSize: 52 }}>📭</Text>
              <Text style={s.emptyTitle}>No bookings yet</Text>
              <Text style={s.emptySub}>Browse packages to get started</Text>
              <TouchableOpacity style={s.emptyBtn} onPress={() => setActiveTab('packages')}>
                <Text style={s.emptyBtnTxt}>Browse Packages</Text>
              </TouchableOpacity>
            </View>
          }
        />
      )}

      {/* ── Sliding Sheet ── */}
      {step !== 'list' && (
        <View style={StyleSheet.absoluteFillObject}>
          <TouchableOpacity style={sh.backdrop} activeOpacity={1} onPress={closeSheet} />
          <Animated.View style={[sh.sheet, { transform: [{ translateY: slideAnim }] }]}>
            <View style={sh.handle} />
            {renderSheetContent()}
          </Animated.View>
        </View>
      )}

      {/* ── Booking Summary Modal ── */}
      <Modal visible={showSummary} transparent animationType="fade" onRequestClose={() => setShowSummary(false)}>
        <View style={sm.overlay}>
          <View style={sm.card}>
            <Text style={sm.title}>📋 Booking Summary</Text>
            <View style={sm.row}>
              <Text style={sm.label}>Package</Text>
              <Text style={sm.val}>{selectedPackage?.name}</Text>
            </View>
            <View style={sm.row}>
              <Text style={sm.label}>Guide</Text>
              <Text style={sm.val}>{selectedGuide?.full_name}</Text>
            </View>
            <View style={sm.row}>
              <Text style={sm.label}>Date</Text>
              <Text style={sm.val}>{selectedDate ? displayDate(selectedDate) : '—'}</Text>
            </View>
            <View style={sm.row}>
              <Text style={sm.label}>Group Size</Text>
              <Text style={sm.val}>{groupSize} pax</Text>
            </View>
            {selectedPackage?.meeting_point ? (
              <View style={sm.row}>
                <Text style={sm.label}>Meeting Point</Text>
                <Text style={sm.val}>{selectedPackage.meeting_point}</Text>
              </View>
            ) : null}
            {notes ? (
              <View style={sm.row}>
                <Text style={sm.label}>Notes</Text>
                <Text style={sm.val}>{notes}</Text>
              </View>
            ) : null}
            <View style={sm.divider} />
            <View style={sm.row}>
              <Text style={[sm.label, { fontWeight: '800' }]}>Total</Text>
              <Text style={sm.totalVal}>₱{Number(selectedPackage?.price ?? 0).toLocaleString()}</Text>
            </View>
            <Text style={sm.notice}>Your booking will be sent to the guide for confirmation.</Text>
            <View style={sm.btnRow}>
              <TouchableOpacity style={sm.cancelBtn} onPress={() => setShowSummary(false)} disabled={submitting}>
                <Text style={sm.cancelTxt}>Cancel</Text>
              </TouchableOpacity>
              <TouchableOpacity
                style={[sm.okBtn, submitting && { opacity: 0.7 }]}
                onPress={confirmBooking}
                disabled={submitting}
                activeOpacity={0.88}
              >
                {submitting
                  ? <ActivityIndicator size="small" color="#fff" style={{ paddingVertical: 12 }} />
                  : <LinearGradient
                      colors={COLORS.gradient ?? ['#667eea', '#764ba2']}
                      style={sm.okGrad}
                      start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
                    >
                      <Text style={sm.okTxt}>Okay, Book it!</Text>
                    </LinearGradient>
                }
              </TouchableOpacity>
            </View>
          </View>
        </View>
      </Modal>

      {/* ── Confirm Completion Modal ── */}
      <Modal visible={!!confirmingId} transparent animationType="fade" onRequestClose={() => setConfirmingId(null)}>
        <View style={sm.overlay}>
          <View style={sm.card}>
            <Text style={sm.title}>✅ Confirm Tour Done?</Text>
            <Text style={sm.notice}>
              Please confirm that your tour with the guide has been completed. This will unlock the rating option.
            </Text>
            <View style={sm.btnRow}>
              <TouchableOpacity style={sm.cancelBtn} onPress={() => setConfirmingId(null)} disabled={confirming}>
                <Text style={sm.cancelTxt}>Cancel</Text>
              </TouchableOpacity>
              <TouchableOpacity
                style={[sm.okBtn, confirming && { opacity: 0.7 }]}
                onPress={handleConfirmDone}
                disabled={confirming}
                activeOpacity={0.88}
              >
                {confirming
                  ? <ActivityIndicator size="small" color="#fff" style={{ paddingVertical: 12 }} />
                  : <LinearGradient
                      colors={['#16a34a', '#15803d']}
                      style={sm.okGrad}
                      start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
                    >
                      <Text style={sm.okTxt}>Yes, Confirm</Text>
                    </LinearGradient>
                }
              </TouchableOpacity>
            </View>
          </View>
        </View>
      </Modal>

      {/* ── Rate Guide Modal ── */}
      <Modal visible={!!rateBooking} transparent animationType="fade" onRequestClose={() => setRateBooking(null)}>
        <View style={sm.overlay}>
          <View style={sm.card}>
            <Text style={sm.title}>⭐ Rate Your Guide</Text>
            {rateBooking ? (
              <Text style={[sm.notice, { marginBottom: SPACING.sm }]}>
                How was your experience with {rateBooking.guide_name}?
              </Text>
            ) : null}

            {/* Star selector */}
            <View style={rt.starRow}>
              {[1, 2, 3, 4, 5].map(star => (
                <TouchableOpacity key={star} onPress={() => setRateStars(star)} activeOpacity={0.7}>
                  <Ionicons
                    name={star <= rateStars ? 'star' : 'star-outline'}
                    size={36}
                    color={star <= rateStars ? '#fbbf24' : COLORS.border}
                  />
                </TouchableOpacity>
              ))}
            </View>

            <TextInput
              style={rt.commentInput}
              value={rateComment}
              onChangeText={setRateComment}
              placeholder="Leave a comment (optional)"
              placeholderTextColor={COLORS.textMuted}
              multiline
              numberOfLines={3}
              textAlignVertical="top"
            />

            <View style={sm.btnRow}>
              <TouchableOpacity style={sm.cancelBtn} onPress={() => setRateBooking(null)} disabled={ratingSubmitting}>
                <Text style={sm.cancelTxt}>Cancel</Text>
              </TouchableOpacity>
              <TouchableOpacity
                style={[sm.okBtn, ratingSubmitting && { opacity: 0.7 }]}
                onPress={handleSubmitRating}
                disabled={ratingSubmitting}
                activeOpacity={0.88}
              >
                {ratingSubmitting
                  ? <ActivityIndicator size="small" color="#fff" style={{ paddingVertical: 12 }} />
                  : <LinearGradient
                      colors={COLORS.gradient ?? ['#667eea', '#764ba2']}
                      style={sm.okGrad}
                      start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
                    >
                      <Text style={sm.okTxt}>Submit Rating</Text>
                    </LinearGradient>
                }
              </TouchableOpacity>
            </View>
          </View>
        </View>
      </Modal>

    </View>
  );
}

// ─────────────────────────────────────────────────────────────
// Styles
// ─────────────────────────────────────────────────────────────
const s = StyleSheet.create({
  root:           { flex: 1, backgroundColor: COLORS.background },
  center:         { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:         { paddingHorizontal: SPACING.md, paddingBottom: SPACING.sm },
  hTitle:         { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.xxl },
  hSub:           { color: 'rgba(255,255,255,0.75)', fontSize: FONTS.sizes.xs, marginTop: 2, marginBottom: SPACING.sm },
  tabBar:         { flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.15)', borderRadius: RADIUS.lg, padding: 3, gap: 3 },
  tabBtn:         { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 5, paddingVertical: 8, borderRadius: RADIUS.md },
  tabBtnActive:   { backgroundColor: '#fff' },
  tabTxt:         { fontSize: FONTS.sizes.xs, fontWeight: '600', color: 'rgba(255,255,255,0.85)' },
  tabTxtActive:   { color: COLORS.primary, fontWeight: '800' },
  tabBadge:       { backgroundColor: 'rgba(255,255,255,0.3)', borderRadius: RADIUS.full, paddingHorizontal: 5, paddingVertical: 1 },
  tabBadgeActive: { backgroundColor: COLORS.primary },
  tabBadgeTxt:    { fontSize: 9, fontWeight: '800', color: 'rgba(255,255,255,0.9)' },
  tabBadgeTxtActive: { color: '#fff' },

  list:           { padding: SPACING.md, paddingBottom: 100 },

  pkgCard:        { borderRadius: RADIUS.xl, overflow: 'hidden', marginBottom: SPACING.md, ...SHADOW },
  pkgCardGrad:    { padding: 1, borderRadius: RADIUS.xl },
  pkgCardInner:   { flexDirection: 'row', padding: SPACING.md, gap: SPACING.sm },
  pkgName:        { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.lg, marginBottom: 6 },
  pkgMeta:        { flexDirection: 'row', alignItems: 'center', gap: 6, marginBottom: 6 },
  pkgMetaTxt:     { color: 'rgba(255,255,255,0.8)', fontSize: FONTS.sizes.xs },
  pkgDesc:        { color: 'rgba(255,255,255,0.7)', fontSize: FONTS.sizes.xs, lineHeight: 18 },
  pkgPriceBox:    { alignItems: 'flex-end', justifyContent: 'space-between' },
  pkgPrice:       { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.xl },
  pkgPriceLbl:    { color: 'rgba(255,255,255,0.7)', fontSize: 10 },
  pkgArrow:       { width: 32, height: 32, borderRadius: 16, backgroundColor: 'rgba(255,255,255,0.2)', justifyContent: 'center', alignItems: 'center' },

  myBookCard:     { backgroundColor: COLORS.white, borderRadius: RADIUS.xl, padding: SPACING.md, marginBottom: SPACING.md, ...SHADOW },
  myBookHeader:   { flexDirection: 'row', alignItems: 'center', gap: SPACING.sm, marginBottom: SPACING.sm },
  myBookIconBox:  { width: 40, height: 40, borderRadius: RADIUS.md, backgroundColor: COLORS.primary + '12', justifyContent: 'center', alignItems: 'center' },
  myBookPkg:      { fontWeight: '800', fontSize: FONTS.sizes.md, color: COLORS.text },
  myBookGuide:    { color: COLORS.textMuted, fontSize: FONTS.sizes.xs, marginTop: 1 },
  statusBadge:    { paddingHorizontal: SPACING.sm, paddingVertical: 4, borderRadius: RADIUS.full },
  statusTxt:      { fontSize: 10, fontWeight: '800' },
  myBookMeta:     { flexDirection: 'row', alignItems: 'center', gap: 5, marginBottom: 3 },
  myBookMetaTxt:  { color: COLORS.textMuted, fontSize: FONTS.sizes.xs },
  myBookFooter:   { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: SPACING.sm, paddingTop: SPACING.sm, borderTopWidth: 1, borderTopColor: COLORS.border },
  myBookAmount:   { color: COLORS.primary, fontWeight: '800', fontSize: FONTS.sizes.md },

  rejectionBox:   { flexDirection: 'row', alignItems: 'flex-start', gap: 5, backgroundColor: '#fee2e2', borderRadius: RADIUS.md, padding: SPACING.sm, marginBottom: SPACING.sm },
  rejectionText:  { color: '#ef4444', fontSize: FONTS.sizes.xs, flex: 1, lineHeight: 16, fontWeight: '600' },

  awaitingBox:    { flexDirection: 'row', alignItems: 'flex-start', gap: 5, backgroundColor: '#ede9fe', borderRadius: RADIUS.md, padding: SPACING.sm, marginBottom: SPACING.sm },
  awaitingText:   { color: '#7c3aed', fontSize: FONTS.sizes.xs, flex: 1, lineHeight: 16, fontWeight: '600' },

  confirmBtn:     { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: '#7c3aed', borderRadius: RADIUS.full, paddingHorizontal: SPACING.sm, paddingVertical: 7 },
  confirmBtnTxt:  { color: '#fff', fontSize: FONTS.sizes.xs, fontWeight: '700' },

  rateBtn:        { flexDirection: 'row', alignItems: 'center', gap: 4, borderWidth: 1.5, borderColor: COLORS.primary + '50', borderRadius: RADIUS.full, paddingHorizontal: SPACING.sm, paddingVertical: 4 },
  rateBtnTxt:     { color: COLORS.primary, fontSize: FONTS.sizes.xs, fontWeight: '700' },
  ratingRow:      { flexDirection: 'row', gap: 2 },

  emptyWrap:      { alignItems: 'center', marginTop: 80, gap: SPACING.sm },
  emptyTitle:     { fontSize: FONTS.sizes.xl, fontWeight: '700', color: COLORS.text },
  emptySub:       { color: COLORS.textMuted, fontSize: FONTS.sizes.sm },
  emptyBtn:       { marginTop: SPACING.sm, backgroundColor: COLORS.primary, borderRadius: RADIUS.full, paddingHorizontal: SPACING.lg, paddingVertical: SPACING.sm },
  emptyBtnTxt:    { color: '#fff', fontWeight: '700', fontSize: FONTS.sizes.sm },
});

const sh = StyleSheet.create({
  backdrop:       { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(0,0,0,0.45)' },
  sheet:          { position: 'absolute', bottom: 0, left: 0, right: 0, height: SH * 0.88, backgroundColor: COLORS.white, borderTopLeftRadius: RADIUS.xl, borderTopRightRadius: RADIUS.xl, overflow: 'hidden' },
  handle:         { width: 40, height: 4, borderRadius: 2, backgroundColor: COLORS.border, alignSelf: 'center', marginTop: SPACING.sm, marginBottom: 4 },
  sheetHeader:    { flexDirection: 'row', alignItems: 'center', paddingHorizontal: SPACING.md, paddingVertical: SPACING.sm, borderBottomWidth: 1, borderBottomColor: COLORS.border },
  backBtn:        { width: 36, height: 36, borderRadius: 18, justifyContent: 'center', alignItems: 'center', backgroundColor: COLORS.background },
  sheetTitle:     { flex: 1, textAlign: 'center', fontWeight: '800', fontSize: FONTS.sizes.md, color: COLORS.text },
  body:           { flex: 1 },
  footer:         { padding: SPACING.md, borderTopWidth: 1, borderTopColor: COLORS.border },

  pkgHero:        { padding: SPACING.lg, paddingTop: SPACING.xl, position: 'relative' },
  closeBtn:       { position: 'absolute', top: SPACING.md, right: SPACING.md, width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.2)', justifyContent: 'center', alignItems: 'center' },
  pkgHeroName:    { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.xxl, marginBottom: 4 },
  pkgHeroPrice:   { color: 'rgba(255,255,255,0.85)', fontSize: FONTS.sizes.xl, fontWeight: '700' },

  detailRow:      { flexDirection: 'row', padding: SPACING.md, gap: SPACING.sm },
  detailItem:     { flex: 1, alignItems: 'center', backgroundColor: COLORS.background, borderRadius: RADIUS.lg, padding: SPACING.sm },
  detailVal:      { fontWeight: '800', fontSize: FONTS.sizes.md, color: COLORS.text, marginTop: 4 },
  detailLbl:      { fontSize: 10, color: COLORS.textMuted, marginTop: 2 },

  section:        { paddingHorizontal: SPACING.md, marginBottom: SPACING.md },
  sectionTitle:   { fontWeight: '800', fontSize: FONTS.sizes.md, color: COLORS.text, marginBottom: SPACING.xs },
  desc:           { color: COLORS.textMuted, fontSize: FONTS.sizes.sm, lineHeight: 20 },

  bookNowBtn:     { borderRadius: RADIUS.lg, overflow: 'hidden' },
  bookNowDisabled:{ opacity: 0.6 },
  bookNowGrad:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 14 },
  bookNowTxt:     { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.md },

  guideCard:      { backgroundColor: COLORS.background, borderRadius: RADIUS.lg, marginBottom: SPACING.sm, overflow: 'hidden' },
  guideCardInner: { flexDirection: 'row', alignItems: 'center', gap: SPACING.sm, padding: SPACING.md },
  guideAvatar:    { width: 48, height: 48, borderRadius: 24, backgroundColor: COLORS.primary, justifyContent: 'center', alignItems: 'center' },
  guideAvatarImg: { width: 48, height: 48, borderRadius: 24 },
  guideAvatarTxt: { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.md },
  guideName:      { fontWeight: '800', fontSize: FONTS.sizes.md, color: COLORS.text },
  guideRatingRow: { flexDirection: 'row', alignItems: 'center', gap: 3, marginTop: 2 },
  guideRatingTxt: { color: COLORS.text, fontSize: FONTS.sizes.xs, fontWeight: '700' },
  guideToursTxt:  { color: COLORS.textMuted, fontSize: FONTS.sizes.xs },
  guideBio:       { color: COLORS.textMuted, fontSize: FONTS.sizes.xs, marginTop: 3, lineHeight: 16 },
  selectGuideBtn: { backgroundColor: COLORS.primary + '12', paddingVertical: 10, alignItems: 'center', borderTopWidth: 1, borderTopColor: COLORS.border },
  selectGuideTxt: { color: COLORS.primary, fontWeight: '800', fontSize: FONTS.sizes.sm },

  guideDetailHeader:    { alignItems: 'center', padding: SPACING.lg, paddingBottom: SPACING.md },
  guideDetailAvatar:    { width: 80, height: 80, borderRadius: 40, backgroundColor: COLORS.primary, justifyContent: 'center', alignItems: 'center', marginBottom: SPACING.sm },
  guideDetailAvatarImg: { width: 80, height: 80, borderRadius: 40 },
  guideDetailAvatarTxt: { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.xxl },
  guideDetailName:      { fontWeight: '800', fontSize: FONTS.sizes.xl, color: COLORS.text },
  guideDetailRatingRow: { flexDirection: 'row', alignItems: 'center', gap: 3, marginTop: 4 },
  guideDetailRatingTxt: { color: COLORS.text, fontSize: FONTS.sizes.sm, fontWeight: '700', marginLeft: 4 },
  guideDetailTours:     { color: COLORS.textMuted, fontSize: FONTS.sizes.xs, marginTop: 4 },
  contactRow:           { flexDirection: 'row', alignItems: 'center', gap: SPACING.sm, padding: SPACING.md, backgroundColor: COLORS.background, borderRadius: RADIUS.lg, marginHorizontal: SPACING.md },
  contactTxt:           { color: COLORS.text, fontSize: FONTS.sizes.sm },

  emptyBox:       { alignItems: 'center', padding: 40, gap: SPACING.sm },
  emptyTxt:       { color: COLORS.textMuted, fontSize: FONTS.sizes.md, textAlign: 'center' },

  summaryBar:     { backgroundColor: COLORS.primary + '0F', borderRadius: RADIUS.lg, padding: SPACING.md, marginBottom: SPACING.md, borderLeftWidth: 3, borderLeftColor: COLORS.primary },
  summaryBarPkg:  { fontWeight: '800', fontSize: FONTS.sizes.md, color: COLORS.text },
  summaryBarGuide:{ color: COLORS.textMuted, fontSize: FONTS.sizes.xs, marginTop: 2 },

  fieldLabel:     { fontWeight: '700', fontSize: FONTS.sizes.sm, color: COLORS.text, marginBottom: SPACING.xs },
  dateScroll:     { marginBottom: SPACING.sm },
  dateChip:       { alignItems: 'center', paddingHorizontal: 12, paddingVertical: 10, borderRadius: RADIUS.lg, backgroundColor: COLORS.background, marginRight: SPACING.sm, borderWidth: 1.5, borderColor: COLORS.border, minWidth: 60 },
  dateChipActive: { backgroundColor: COLORS.primary, borderColor: COLORS.primary },
  dateChipDay:    { fontSize: 10, fontWeight: '600', color: COLORS.textMuted },
  dateChipNum:    { fontSize: FONTS.sizes.xl, fontWeight: '800', color: COLORS.text },
  dateChipMon:    { fontSize: 10, color: COLORS.textMuted },
  dateChipTxtActive: { color: '#fff' },

  counterRow:     { flexDirection: 'row', alignItems: 'center', gap: SPACING.md },
  counterBtn:     { width: 40, height: 40, borderRadius: 20, backgroundColor: COLORS.primary + '15', justifyContent: 'center', alignItems: 'center' },
  counterVal:     { fontSize: FONTS.sizes.xxl, fontWeight: '800', color: COLORS.text, minWidth: 40, textAlign: 'center' },
  counterMax:     { color: COLORS.textMuted, fontSize: FONTS.sizes.xs },

  notesInput:     { backgroundColor: COLORS.background, borderRadius: RADIUS.lg, padding: SPACING.md, minHeight: 80, borderWidth: 1, borderColor: COLORS.border },
  notesText:      { color: COLORS.text, fontSize: FONTS.sizes.sm, lineHeight: 20 },
});

const sm = StyleSheet.create({
  overlay:  { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'center', alignItems: 'center', padding: SPACING.md },
  card:     { backgroundColor: COLORS.white, borderRadius: RADIUS.xl, padding: SPACING.lg, width: '100%', ...SHADOW },
  title:    { fontWeight: '800', fontSize: FONTS.sizes.lg, color: COLORS.text, textAlign: 'center', marginBottom: SPACING.md },
  row:      { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: COLORS.border },
  label:    { color: COLORS.textMuted, fontSize: FONTS.sizes.xs, fontWeight: '600', flex: 1 },
  val:      { color: COLORS.text, fontSize: FONTS.sizes.sm, fontWeight: '600', flex: 2, textAlign: 'right' },
  divider:  { height: 1, backgroundColor: COLORS.border, marginVertical: SPACING.sm },
  totalVal: { color: COLORS.primary, fontWeight: '800', fontSize: FONTS.sizes.lg, flex: 2, textAlign: 'right' },
  notice:   { color: COLORS.textMuted, fontSize: FONTS.sizes.xs, textAlign: 'center', marginTop: SPACING.md, lineHeight: 18 },
  btnRow:   { flexDirection: 'row', gap: SPACING.sm, marginTop: SPACING.md },
  cancelBtn:{ flex: 1, paddingVertical: 12, borderRadius: RADIUS.lg, borderWidth: 1.5, borderColor: COLORS.border, alignItems: 'center' },
  cancelTxt:{ color: COLORS.textMuted, fontWeight: '700', fontSize: FONTS.sizes.sm },
  okBtn:    { flex: 2, borderRadius: RADIUS.lg, overflow: 'hidden' },
  okGrad:   { paddingVertical: 12, alignItems: 'center', justifyContent: 'center' },
  okTxt:    { color: '#fff', fontWeight: '800', fontSize: FONTS.sizes.sm },
});

const rt = StyleSheet.create({
  starRow:      { flexDirection: 'row', justifyContent: 'center', gap: 8, marginVertical: SPACING.md },
  commentInput: { backgroundColor: COLORS.background, borderRadius: RADIUS.lg, padding: SPACING.md, minHeight: 80, borderWidth: 1, borderColor: COLORS.border, fontSize: FONTS.sizes.sm, color: COLORS.text, textAlignVertical: 'top', marginBottom: SPACING.md },
});
