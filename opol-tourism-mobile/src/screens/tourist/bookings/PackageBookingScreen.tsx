import React, { useState, useEffect, useCallback, useRef, useMemo } from 'react';
import {
  View, Text, FlatList, TouchableOpacity, StyleSheet,
  ScrollView, ActivityIndicator, Modal, Alert, BackHandler, Linking, Dimensions,
} from 'react-native';
import { Image } from 'expo-image';
import { WebView } from 'react-native-webview';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { packagesApi, bookingApi, BASE_URL } from '../../../services/api';
import { T, getAvailableDates, fmtDate, displayDate, formatPeso } from './bookingShared';
import GuideDetailModal from './GuideDetailModal';
import TermsModal from '../../../../src/components/TermsModal';

const STORAGE_BASE = BASE_URL.replace(/\/api\/?$/, '') + '/storage/';
const { width: SW } = Dimensions.get('window');

function storageUrl(path?: string | null): string | null {
  if (!path) return null;
  if (path.startsWith('http://') || path.startsWith('https://')) return path;
  // Guide avatars come back with '/storage/' already baked into the path
  // (e.g. Laravel's Storage::url() style) — unlike spot/package images,
  // which return a bare relative path expecting the frontend to add the
  // prefix. Blindly prepending STORAGE_BASE regardless produced a
  // doubled '/storage//storage/...' path that 404'd, showing blank/white
  // avatars for every guide that actually had one uploaded.
  const cleanPath = path.replace(/^\/?storage\//, '');
  return STORAGE_BASE + cleanPath;
}

// Combines a spot's main image_url with its images[] gallery into one
// de-duped list of full storage URLs — matches PackageDetailScreen.tsx's
// buildGallery() exactly, so both screens show the same complete photo
// set instead of PackageBookingScreen only ever showing one image.
function buildGallery(spot: Spot | null | undefined): string[] {
  const raw: (string | null | undefined)[] = [spot?.image_url, ...(spot?.images ?? [])];
  const seen = new Set<string>();
  const urls: string[] = [];
  raw.forEach(p => {
    const full = storageUrl(p);
    if (full && !seen.has(full)) { seen.add(full); urls.push(full); }
  });
  return urls;
}

// operating_hours can come back as an object keyed by day, a plain array
// of strings, or a single string — normalize whatever shape it is into
// display-ready lines rather than assuming one format.
function formatOperatingHours(hours: Spot['operating_hours']): string[] {
  if (!hours) return [];
  if (Array.isArray(hours)) return hours.filter(Boolean);
  if (typeof hours === 'string') return [hours];
  if (typeof hours === 'object') {
    return Object.entries(hours)
      .filter(([, val]) => !!val)
      .map(([day, val]) => `${day.charAt(0).toUpperCase()}${day.slice(1)}: ${val}`);
  }
  return [];
}

// ── Swipeable image slider for a spot's full photo set ─────────
// Mirrors the hero pattern in SpotDetailScreen.tsx (dots + counter pill)
// so a spot with multiple images is actually browsable here too, instead
// of only ever showing image_url.
function SpotImageSlider({ images, height = 220 }: { images: string[]; height?: number }) {
  const [index, setIndex] = useState(0);

  useEffect(() => { setIndex(0); }, [images]);

  const onScrollEnd = (e: any) => {
    const idx = Math.round(e.nativeEvent.contentOffset.x / SW);
    if (idx !== index) setIndex(idx);
  };

  if (images.length === 0) {
    return (
      <LinearGradient colors={[T.coral, T.coralDark]} style={{ width: '100%', height, justifyContent: 'center', alignItems: 'center' }}>
        <Ionicons name="location" size={56} color="rgba(255,255,255,0.5)" />
      </LinearGradient>
    );
  }

  return (
    <View style={{ height }}>
      <ScrollView
        horizontal
        pagingEnabled
        showsHorizontalScrollIndicator={false}
        onMomentumScrollEnd={onScrollEnd}
      >
        {images.map((uri, i) => (
          <Image key={i} source={{ uri }} style={{ width: SW, height }} contentFit="cover" cachePolicy="memory-disk" transition={200} />
        ))}
      </ScrollView>
      {images.length > 1 && (
        <>
          <View style={{ position: 'absolute', bottom: 10, alignSelf: 'center', flexDirection: 'row', gap: 5 }}>
            {images.map((_, i) => (
              <View
                key={i}
                style={{
                  width: i === index ? 16 : 6, height: 6, borderRadius: 3,
                  backgroundColor: i === index ? T.white : 'rgba(255,255,255,0.5)',
                }}
              />
            ))}
          </View>
          <View style={{ position: 'absolute', top: 10, right: 10, flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(0,0,0,0.45)', borderRadius: 999, paddingHorizontal: 8, paddingVertical: 4 }}>
            <Ionicons name="images-outline" size={11} color="rgba(255,255,255,0.9)" />
            <Text style={{ color: 'rgba(255,255,255,0.9)', fontSize: 11, fontWeight: '700' }}>{index + 1}/{images.length}</Text>
          </View>
        </>
      )}
    </View>
  );
}

type Step = 'packages' | 'date' | 'guide' | 'summary';
const STEP_ORDER: Step[] = ['packages', 'date', 'guide', 'summary'];

interface Spot {
  id: string;
  name: string;
  description?: string | null;
  image_url?: string | null;
  images?: string[];
  address?: string | null;
  full_address?: string | null;
  barangay_name?: string | null;
  category_name?: string | null;
  entrance_fee?: number | null;
  operating_hours?: Record<string, string> | string[] | string | null;
  contact_person?: string | null;
  contact_phone?: string | null;
  google_maps_link?: string | null;
}

interface Package {
  id: string; name: string; description?: string; price: number;
  image_url?: string; inclusions?: string; spot_ids?: string[];
  spots?: Spot[];
  duration_days?: number; max_pax?: number;
  // Additive — absent on an older cached response means "unknown",
  // treated as available (see isPackageAvailable() below), not blocked.
  is_available?: boolean;
  unavailable_reason?: string | null;
}

interface Guide {
  id: string; full_name: string; bio?: string; avatar_url?: string;
  email?: string; phone?: string;
  guide_rate: number; avg_rating?: number; total_tours?: number;
}

// Whether a package can actually be selected/booked right now — absence
// of is_available (older cached data, or a backend not yet carrying the
// field) is treated as available, since the field is purely additive.
function isPackageAvailable(pkg: Package): boolean {
  return pkg.is_available !== false;
}

function Initials({ name, size = 54 }: { name: string; size?: number }) {
  const initials = name.split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase();
  return (
    <View style={{ width: size, height: size, borderRadius: size / 2, backgroundColor: T.teal, justifyContent: 'center', alignItems: 'center' }}>
      <Text style={{ color: T.white, fontWeight: '800', fontSize: size * 0.33 }}>{initials}</Text>
    </View>
  );
}

function StepBar({ current, onGoToStep }: { current: number; onGoToStep: (i: number) => void }) {
  const steps = ['Package', 'Date', 'Guide', 'Summary'];
  return (
    <View style={sb.wrap}>
      <View style={sb.stepsRow}>
        {steps.map((label, i) => (
          <React.Fragment key={label}>
            <TouchableOpacity
              style={sb.step}
              onPress={() => i < current && onGoToStep(i)}
              disabled={i >= current}
              activeOpacity={i < current ? 0.7 : 1}
            >
              <View style={[sb.dot, i < current && { backgroundColor: T.teal }, i === current && { backgroundColor: T.coral }]}>
                {i < current
                  ? <Ionicons name="checkmark" size={12} color={T.white} />
                  : <Text style={[sb.dotTxt, i === current && { color: T.white }]}>{i + 1}</Text>
                }
              </View>
              <Text style={[sb.lbl, i === current && { color: T.coral, fontWeight: '700' }, i < current && { color: T.teal }]}>{label}</Text>
            </TouchableOpacity>
            {i < steps.length - 1 && <View style={[sb.line, i < current && { backgroundColor: T.teal }]} />}
          </React.Fragment>
        ))}
      </View>
    </View>
  );
}

const sb = StyleSheet.create({
  wrap:     { backgroundColor: T.white, borderBottomWidth: 1, borderBottomColor: T.border, paddingVertical: 12, paddingHorizontal: 16 },
  stepsRow: { flexDirection: 'row', alignItems: 'center' },
  step:     { alignItems: 'center', gap: 4 },
  dot:      { width: 26, height: 26, borderRadius: 13, backgroundColor: T.border, justifyContent: 'center', alignItems: 'center' },
  dotTxt:   { fontSize: 11, fontWeight: '700', color: T.ink3 },
  lbl:      { fontSize: 10, color: T.ink3, fontWeight: '600' },
  line:     { flex: 1, height: 2, backgroundColor: T.border, marginBottom: 14 },
});

// ── Package Detail Modal ────────────────────────────────────────
// FIX: previously these three modals were defined as functions INSIDE
// PackageBookingScreen's own render body (e.g. `const PackageDetailModal
// = () => {...}`). Since a new function is created on every single
// re-render of the parent, React sees a "different" component type each
// time and fully unmounts + remounts the whole modal — restarting its
// slide-in animation from scratch. The guide reviews effect fires several
// rapid state updates right when that modal opens (marking it as viewed,
// then loading → loaded), each one forcing a fresh remount — exactly the
// "loads once, then loads again" stutter that was reported. Moving these
// to stable, top-level components (receiving their data via props
// instead of closures) means React correctly recognizes them as the SAME
// component across re-renders, so opening a modal mounts it once and
// subsequent state updates simply update its content in place.
function PackageDetailModal({
  previewPackage, onClose, onSelectSpot, onBookPackage,
}: {
  previewPackage: Package | null;
  onClose: () => void;
  onSelectSpot: (spot: Spot) => void;
  onBookPackage: (pkg: Package) => void;
}) {
  const imgUri = storageUrl(previewPackage?.image_url);
  const spots  = previewPackage?.spots ?? [];
  const available = previewPackage ? isPackageAvailable(previewPackage) : true;

  return (
    <Modal visible={!!previewPackage} transparent animationType="slide" onRequestClose={onClose}>
      <View style={m.overlay}>
        <TouchableOpacity style={m.backdrop} activeOpacity={1} onPress={onClose} />
        <View style={m.sheet}>
          <View style={m.handleRow}>
            <View style={m.handle} />
          </View>
          <TouchableOpacity style={m.closeBtn} onPress={onClose}>
            <Ionicons name="close" size={20} color={T.ink3} />
          </TouchableOpacity>
          <ScrollView showsVerticalScrollIndicator={false}>
            {imgUri
              ? <Image source={{ uri: imgUri }} style={m.heroImg} contentFit="cover" cachePolicy="memory-disk" transition={200} />
              : <LinearGradient colors={[T.coral, T.coralDark]} style={m.heroPlaceholder}>
                  <Text style={{ fontSize: 64 }}>🗺️</Text>
                </LinearGradient>
            }
            <View style={m.body}>
              <Text style={m.title}>{previewPackage?.name}</Text>
              <Text style={m.price}>{formatPeso(previewPackage?.price ?? 0)}</Text>

              {/* Unavailable reason — shown right under the price, before
                  the description, since it's the single most important
                  thing to know about this package right now. */}
              {!available && previewPackage?.unavailable_reason && (
                <View style={m.unavailableBanner}>
                  <Ionicons name="alert-circle" size={16} color="#b8860b" />
                  <Text style={m.unavailableBannerTxt}>{previewPackage.unavailable_reason}</Text>
                </View>
              )}

              {previewPackage?.description && <Text style={m.desc}>{previewPackage.description}</Text>}
              <View style={m.metaRow}>
                {previewPackage?.duration_days && (
                  <View style={m.metaItem}>
                    <Ionicons name="time-outline" size={16} color={T.teal} />
                    <Text style={m.metaTxt}>{previewPackage.duration_days} Day(s)</Text>
                  </View>
                )}
                {previewPackage?.max_pax && (
                  <View style={m.metaItem}>
                    <Ionicons name="people-outline" size={16} color={T.teal} />
                    <Text style={m.metaTxt}>Max {previewPackage.max_pax} pax</Text>
                  </View>
                )}
              </View>
              {previewPackage?.inclusions && (
                <View style={m.section}>
                  <Text style={m.sectionTitle}>✅ What's Included</Text>
                  <Text style={m.sectionBody}>{previewPackage.inclusions}</Text>
                </View>
              )}

              {spots.length > 0 && (
                <View style={m.section}>
                  <Text style={m.sectionTitle}>🗺️ Included Attractions ({spots.length})</Text>
                  <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={m.spotCardRow}>
                    {spots.map(spot => {
                      const spotImgUri = storageUrl(spot.image_url);
                      return (
                        <TouchableOpacity
                          key={spot.id}
                          style={m.spotCard}
                          onPress={() => onSelectSpot(spot)}
                          activeOpacity={0.85}
                        >
                          {spotImgUri
                            ? <Image source={{ uri: spotImgUri }} style={m.spotCardImg} contentFit="cover" cachePolicy="memory-disk" transition={200} />
                            : <View style={[m.spotCardImg, m.spotCardImgPlaceholder]}>
                                <Ionicons name="image-outline" size={22} color={T.ink3} />
                              </View>
                          }
                          <View style={m.spotCardBody}>
                            <Text style={m.spotCardName} numberOfLines={2}>{spot.name}</Text>
                            <View style={m.spotCardViewRow}>
                              <Text style={m.spotCardViewTxt}>View</Text>
                              <Ionicons name="chevron-forward" size={11} color={T.teal} />
                            </View>
                          </View>
                        </TouchableOpacity>
                      );
                    })}
                  </ScrollView>
                </View>
              )}

              {/* Disabled and relabeled, not hidden, when unavailable —
                  same "viewable but not selectable" convention as the
                  package list cards below. */}
              <TouchableOpacity
                style={s.nextBtn}
                onPress={() => { if (previewPackage && available) onBookPackage(previewPackage); }}
                disabled={!available}
                activeOpacity={available ? 0.85 : 1}
              >
                {available ? (
                  <LinearGradient colors={[T.coral, T.teal]} style={s.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                    <Text style={s.nextBtnTxt}>Book This Package</Text>
                    <Ionicons name="arrow-forward" size={16} color={T.white} />
                  </LinearGradient>
                ) : (
                  <View style={[s.nextBtnGrad, { backgroundColor: '#d8d0c8' }]}>
                    <Ionicons name="lock-closed-outline" size={15} color="#8a7f74" />
                    <Text style={[s.nextBtnTxt, { color: '#8a7f74' }]}>Not Available Right Now</Text>
                  </View>
                )}
              </TouchableOpacity>
            </View>
          </ScrollView>
        </View>
      </View>
    </Modal>
  );
}

// ── Spot (Attraction) Detail Modal ─────────────────────────────
function SpotDetailModal({ previewSpot, onClose }: { previewSpot: Spot | null; onClose: () => void }) {
  const hoursLines = formatOperatingHours(previewSpot?.operating_hours);
  const spotImages = buildGallery(previewSpot);

  return (
    <Modal visible={!!previewSpot} transparent animationType="slide" onRequestClose={onClose}>
      <View style={m.overlay}>
        <TouchableOpacity style={m.backdrop} activeOpacity={1} onPress={onClose} />
        <View style={m.sheet}>
          <View style={m.handleRow}>
            <View style={m.handle} />
          </View>
          <TouchableOpacity style={m.closeBtn} onPress={onClose}>
            <Ionicons name="close" size={20} color={T.ink3} />
          </TouchableOpacity>
          <ScrollView showsVerticalScrollIndicator={false}>
            <SpotImageSlider images={spotImages} />
            <View style={m.body}>
              <Text style={m.title}>{previewSpot?.name}</Text>

              {(previewSpot?.category_name || previewSpot?.barangay_name) && (
                <View style={m.metaRow}>
                  {previewSpot?.category_name && (
                    <View style={m.metaItem}>
                      <Ionicons name="pricetag-outline" size={14} color={T.teal} />
                      <Text style={m.metaTxt}>{previewSpot.category_name}</Text>
                    </View>
                  )}
                  {previewSpot?.barangay_name && (
                    <View style={m.metaItem}>
                      <Ionicons name="map-outline" size={14} color={T.teal} />
                      <Text style={m.metaTxt}>Brgy. {previewSpot.barangay_name}</Text>
                    </View>
                  )}
                </View>
              )}

              <View style={m.section}>
                <Text style={m.sectionTitle}>ℹ️ About This Spot</Text>
                <Text style={m.sectionBody}>
                  {previewSpot?.description ?? 'No additional details available for this spot yet.'}
                </Text>
              </View>

              {(previewSpot?.full_address || previewSpot?.address) && (
                <View style={m.section}>
                  <Text style={m.sectionTitle}>📍 Location</Text>
                  <Text style={m.sectionBody}>{previewSpot?.full_address ?? previewSpot?.address}</Text>
                </View>
              )}

              {previewSpot?.entrance_fee !== null && previewSpot?.entrance_fee !== undefined && (
                <View style={m.section}>
                  <Text style={m.sectionTitle}>🎟️ Entrance Fee</Text>
                  <Text style={m.sectionBody}>
                    {previewSpot.entrance_fee > 0 ? formatPeso(previewSpot.entrance_fee) : 'Free entry'}
                  </Text>
                </View>
              )}

              {hoursLines.length > 0 && (
                <View style={m.section}>
                  <Text style={m.sectionTitle}>🕒 Operating Hours</Text>
                  {hoursLines.map((line, i) => (
                    <Text key={i} style={m.sectionBody}>{line}</Text>
                  ))}
                </View>
              )}

              {(previewSpot?.contact_person || previewSpot?.contact_phone) && (
                <View style={m.section}>
                  <Text style={m.sectionTitle}>📞 Contact</Text>
                  {previewSpot?.contact_person && <Text style={m.sectionBody}>{previewSpot.contact_person}</Text>}
                  {previewSpot?.contact_phone && <Text style={m.sectionBody}>{previewSpot.contact_phone}</Text>}
                </View>
              )}
            </View>
          </ScrollView>
        </View>
      </View>
    </Modal>
  );
}


export default function PackageBookingScreen() {
  const insets = useSafeAreaInsets();
  const [step, setStep] = useState<Step>('packages');

  // Deep-link param from PackageDetailScreen's "Book Now" — the id of the
  // package the tourist already viewed and decided on before tapping.
  //
  // Guarded by lastAppliedPackageId (not a plain boolean) because this
  // screen instance can be reused across separate "Book Now" navigations
  // — a one-shot boolean ref would fire once and then permanently block
  // every later deep link, which is exactly the "works once, then stuck
  // on package list" bug. Comparing against the specific id lets a new
  // (or repeated) navigation re-apply, while still not fighting the
  // tourist if they manually go back to step 1 via changeStep(0) without
  // the param changing.
  const { packageId, bookingRequestId, preselectedGuideId, guideRequestId } = useLocalSearchParams<{
    packageId?: string; bookingRequestId?: string;
    // Set when arriving from GuideListScreen's "Book Now" flow — the
    // tourist already chose a guide before choosing what to book.
    preselectedGuideId?: string; guideRequestId?: string;
  }>();
  const lastHandledGuideRequestId = useRef<string | undefined>(undefined);
  const lastHandledRequestId = useRef<string | undefined>(undefined);

  const [packages,   setPackages]   = useState<Package[]>([]);
  const [guides,     setGuides]     = useState<Guide[]>([]);
  const [loading,    setLoading]    = useState(true);
  const [submitting, setSubmitting] = useState(false);

  const [myBlockedDates,    setMyBlockedDates]    = useState<Set<string>>(new Set());
  const [blockedGuideIds,   setBlockedGuideIds]   = useState<string[]>([]);
  const [guideAvailLoading, setGuideAvailLoading] = useState(false);
  const [guidesLoaded,      setGuidesLoaded]      = useState(false);

  // ── Range-wide guide availability, for the whole visible Date grid ──
  // Maps a date string ('YYYY-MM-DD') to the array of guide ids blocked
  // that day, fetched once in a single request instead of one call per
  // date. Used to gray out fully-booked dates and show a per-date
  // "X guides available" count on each chip.
  const [blockedByDate, setBlockedByDate] = useState<Record<string, string[]>>({});
  const [rangeLoading, setRangeLoading]   = useState(false);

  // ── Range-wide PACKAGE attraction availability, for the same Date grid ──
  // Separate from blockedByDate above — that's about guide bookings,
  // this is about the selected package's own attractions being closed
  // on a specific date (recurring weekday or one-off block set by an
  // admin). Maps date string → the reason text, so a date can be greyed
  // out AND explained, not just blocked with no context.
  const [packageBlockedByDate, setPackageBlockedByDate] = useState<Record<string, string>>({});
  const [packageRangeLoading, setPackageRangeLoading]   = useState(false);

  const [selectedPackage, setSelectedPackage] = useState<Package | null>(null);
  const [selectedDate,    setSelectedDate]    = useState('');
  const [groupSize,       setGroupSize]       = useState(1);
  const [selectedGuide,   setSelectedGuide]   = useState<Guide | null>(null);
  // Guide ids whose full detail modal has actually been opened at least
  // once (either via the card's "Info" button, or forced open by tapping
  // "Select Guide" before ever viewing details). Gates the transition to
  // Summary — a tourist can't skip straight past a guide's details
  // without having seen them at least once.
  const [viewedGuideIds,  setViewedGuideIds]  = useState<Set<string>>(new Set());

  const [previewPackage, setPreviewPackage] = useState<Package | null>(null);
  const [previewGuide,   setPreviewGuide]   = useState<Guide | null>(null);
  // Which attraction card was tapped — opens its own detail sheet.
  const [previewSpot,    setPreviewSpot]    = useState<Spot | null>(null);

  // ── Payment flow state ───────────────────────────────────
  const [checkoutUrl, setCheckoutUrl] = useState<string | null>(null);
  const [linkId,      setLinkId]      = useState<string | null>(null);
  const [checkingPay, setCheckingPay] = useState(false);

  // ── Terms & Conditions state ─────────────────────────────
  const [termsAgreed,    setTermsAgreed]    = useState(false);
  const [showTermsModal, setShowTermsModal] = useState(false);

  const stepIndex = STEP_ORDER.indexOf(step);
  const dates     = useMemo(() => getAvailableDates(30), []);   // same list every render (was rebuilt each time)
  const maxPax    = selectedPackage?.max_pax ?? 20;

  const availableGuides = useMemo(() => {
    if (!selectedDate) return guides;
    const blocked = new Set(blockedGuideIds);
    return guides.filter(g => !blocked.has(g.id));
  }, [guides, blockedGuideIds, selectedDate]);

  // ── Per-date available guide count, from the range-wide fetch ──────
  const availableGuideCountForDate = (dateStr: string): number => {
    const blocked = blockedByDate[dateStr] ?? [];
    return Math.max(0, guides.length - blocked.length);
  };

  const goBack = () => {
    if (stepIndex > 0) setStep(STEP_ORDER[stepIndex - 1]);
    else router.back();
  };

  const changeStep = (index: number) => {
    setTermsAgreed(false); // reset terms whenever leaving Summary for an earlier step
    if (index <= 0) { setSelectedPackage(null); setSelectedDate(''); setGroupSize(1); setSelectedGuide(null); setViewedGuideIds(new Set()); }
    else if (index <= 1) { setSelectedDate(''); setGroupSize(1); setSelectedGuide(null); setViewedGuideIds(new Set()); }
    else if (index <= 2) { setSelectedGuide(null); setViewedGuideIds(new Set()); }
    setStep(STEP_ORDER[index]);
  };

  const closePackagePreview = () => {
    setPreviewPackage(null);
  };

  useEffect(() => {
    const handler = BackHandler.addEventListener('hardwareBackPress', () => {
      if (checkoutUrl)    { handleWebViewClose(); return true; }
      if (previewSpot)    { setPreviewSpot(null);    return true; }
      if (previewPackage) { closePackagePreview();   return true; }
      if (previewGuide)   { setPreviewGuide(null);   return true; }
      if (stepIndex > 0)  { goBack(); return true; }
      return false;
    });
    return () => handler.remove();
  }, [stepIndex, previewPackage, previewGuide, previewSpot, checkoutUrl]);

  const loadedOnce = useRef(false);
  const load = useCallback(async () => {
    try {
      const pkgRes = await packagesApi.list();
      setPackages(pkgRes.data?.data ?? []);
    } catch (e) {
      console.warn('PackageBooking load error', e);
    } finally {
      loadedOnce.current = true;
      setLoading(false);
    }
  }, []);

  const loadGuidesAndMyBookings = useCallback(async () => {
    try {
      const [guideRes, myBookingsRes] = await Promise.all([
        bookingApi.guides(),
        bookingApi.mine(),
      ]);
      setGuides(guideRes.data?.data ?? []);
      const myBookings: any[] = myBookingsRes.data?.data ?? [];
      const blocked = new Set<string>();
      myBookings.forEach((b: any) => {
        if (['paid', 'approved', 'pending'].includes(b.status) && b.booking_date) {
          blocked.add(b.booking_date);
        }
      });
      setMyBlockedDates(blocked);
      setGuidesLoaded(true);
    } catch (e) {
      console.warn('loadGuidesAndMyBookings error', e);
    }
  }, []);

  const loadBlockedGuidesForDate = useCallback(async (date: string) => {
    if (!date) { setBlockedGuideIds([]); return; }
    setGuideAvailLoading(true);
    try {
      const res = await bookingApi.guidesBlockedOnDate(date);
      setBlockedGuideIds(res.data?.blocked_guide_ids ?? []);
    } catch (e) {
      console.warn('loadBlockedGuidesForDate error', e);
      setBlockedGuideIds([]);
    } finally {
      setGuideAvailLoading(false);
    }
  }, []);

  // ── Fetch blocked-guide info for the WHOLE visible date range in one
  // call, so every date chip can show its own "X guides available" count
  // and fully-booked dates can be grayed out immediately — no need to
  // wait for the tourist to tap a date first. ──
  const loadBlockedGuidesInRange = useCallback(async () => {
    if (dates.length === 0) return;
    setRangeLoading(true);
    try {
      const start = fmtDate(dates[0]);
      const end   = fmtDate(dates[dates.length - 1]);
      const res = await bookingApi.guidesBlockedInRange(start, end);
      setBlockedByDate(res.data?.blocked_by_date ?? {});
    } catch (e) {
      console.warn('loadBlockedGuidesInRange error', e);
      setBlockedByDate({});
    } finally {
      setRangeLoading(false);
    }
  }, []);

  // ── Fetch which dates in the visible range are blocked for the
  // SELECTED PACKAGE specifically (one of its own attractions closed
  // that day) — separate call from the guide one above, since this is
  // about the package's attractions, not guide bookings. No-ops with an
  // empty result if no package is selected yet (nothing to check). ──
  const loadPackageBlockedDatesInRange = useCallback(async () => {
    if (!selectedPackage?.id || dates.length === 0) { setPackageBlockedByDate({}); return; }
    setPackageRangeLoading(true);
    try {
      const start = fmtDate(dates[0]);
      const end   = fmtDate(dates[dates.length - 1]);
      const res = await packagesApi.blockedDatesInRange(selectedPackage.id, start, end);
      setPackageBlockedByDate(res.data?.blocked_dates ?? {});
    } catch (e) {
      console.warn('loadPackageBlockedDatesInRange error', e);
      setPackageBlockedByDate({});
    } finally {
      setPackageRangeLoading(false);
    }
  }, [selectedPackage?.id]);

  useFocusEffect(
    useCallback(() => {
      // Spinner only the very first time — coming back (e.g. from a package
      // detail) refreshes quietly instead of blanking the screen.
      if (!loadedOnce.current) setLoading(true);
      load();
    }, [load])
  );

  useFocusEffect(
    useCallback(() => {
      if (step === 'date' || step === 'guide') {
        loadGuidesAndMyBookings();
        loadBlockedGuidesInRange();
        loadPackageBlockedDatesInRange();
      }
    }, [step, loadGuidesAndMyBookings, loadBlockedGuidesInRange, loadPackageBlockedDatesInRange])
  );

  useEffect(() => {
    if (selectedDate) {
      loadBlockedGuidesForDate(selectedDate);
    } else {
      setBlockedGuideIds([]);
    }
  }, [selectedDate, loadBlockedGuidesForDate]);

  // Marks a guide's details as "viewed" the moment their info modal opens,
  // whether that's from tapping the card's Info button (browsing) or from
  // the footer's Select Guide button force-opening it (verification gate)
  // — either way, once they've actually seen it, they shouldn't be forced
  // to see it again for the same guide.
  useEffect(() => {
    if (previewGuide) {
      setViewedGuideIds(prev => {
        if (prev.has(previewGuide.id)) return prev;
        const next = new Set(prev);
        next.add(previewGuide.id);
        return next;
      });
    }
  }, [previewGuide]);

  // ── Deep-link: preselect package from "Book Now" on the detail screen ──
  // If we arrived here with a packageId param (tourist already viewed the
  // package and tapped Book Now), find it in the loaded list, select it,
  // and skip straight to the Date step instead of making them pick again.
  // Guarded so a package the backend now reports as unavailable (e.g. it
  // changed between viewing the detail screen and tapping through) can't
  // be silently preselected into a state the tourist could never have
  // reached by picking it from this screen's own list.
  useEffect(() => {
    if (!packageId || !bookingRequestId || packages.length === 0) return;
    if (lastHandledRequestId.current === bookingRequestId) return;
    const found = packages.find(p => p.id === packageId);
    if (found && isPackageAvailable(found)) {
      setSelectedPackage(found);
      setStep('date');
    } else if (found) {
      Alert.alert('Package Unavailable', found.unavailable_reason ?? 'This package is currently unavailable.');
    }
    lastHandledRequestId.current = bookingRequestId;
  }, [packageId, bookingRequestId, packages]);

  // ── Deep-link: preselect guide from "Book Now" in GuideListScreen ──
  // The tourist already chose a guide via Meet the Guides, before picking
  // what to book at all. Once the guides list loads, find and select
  // them — the actual step-skipping (going straight from Date to
  // Summary instead of Guide) happens in the Date step's Next button,
  // and unavailable dates get grayed out using this same guide's id
  // against the already-fetched blockedByDate range data.
  useEffect(() => {
    if (!preselectedGuideId || !guideRequestId || guides.length === 0) return;
    if (lastHandledGuideRequestId.current === guideRequestId) return;
    const found = guides.find(g => g.id === preselectedGuideId);
    if (found) {
      setSelectedGuide(found);
    }
    lastHandledGuideRequestId.current = guideRequestId;
  }, [preselectedGuideId, guideRequestId, guides]);

  const computeTotal = () => (selectedPackage?.price ?? 0) * groupSize;

  // ── Fee preview (client-side estimate) ────────────────────
  // Mirrors the backend's QR Ph gross-up formula so the tourist sees
  // the real total BEFORE tapping Confirm & Pay, not just on the
  // receipt afterward. The backend is still the source of truth —
  // this is only a preview using the same published rate.
  const QRPH_FEE_RATE = 0.015; // 1.5%
  const computeChargedTotal = () => {
    const subtotal = computeTotal();
    return Math.round((subtotal / (1 - QRPH_FEE_RATE)) * 100) / 100;
  };
  const computeFeePreview = () => {
    return Math.round((computeChargedTotal() - computeTotal()) * 100) / 100;
  };

  // ── Shared receipt navigation helper ─────────────────────
  const goToReceipt = (booking: any) => {
    router.replace({
      pathname: '/(tourist)/bookings/PackageBookingSuccessScreen' as any,
      params: {
        bookingId:        booking.id,
        packageName:      booking.package?.name    ?? selectedPackage?.name    ?? '',
        guideName:        booking.guide_name        ?? selectedGuide?.full_name ?? '',
        bookingDate:      booking.booking_date,
        groupSize:        String(booking.group_size),
        totalPrice:       String(booking.total_price),
        pricePerPax:      String(selectedPackage?.price ?? 0),
        // These come from the backend's fee-gross-up calculation
        // (TourGuideBooking::feeAmount()/chargedAmount() accessors) —
        // previously never passed here, so the receipt always fell
        // back to totalPrice and showed no fee at all.
        feeAmount:        String(booking.fee_amount ?? 0),
        chargedAmount:    String(booking.charged_amount ?? booking.total_price),
        paymentReference: booking.payment_reference ?? booking.paymongo_link_id ?? '',
      },
    });
  };

  // ── Confirm & Pay — creates payment link, NO booking yet ──
  const handleSubmit = async () => {
    if (!selectedPackage || !selectedDate || !selectedGuide) return;
    setSubmitting(true);
    try {
      const res = await bookingApi.createPackagePaymentLink({
        package_id:    selectedPackage.id,
        tour_guide_id: selectedGuide.id,
        booking_date:  selectedDate,
        group_size:    groupSize,
      });
      setLinkId(res.data.link_id);
      setCheckoutUrl(res.data.checkout_url);
    } catch (e: any) {
      Alert.alert('Booking Failed', e?.response?.data?.message ?? 'Something went wrong.');
    } finally {
      setSubmitting(false);
    }
  };

  // ── Confirm & Pay tap gate ───────────────────────────────────
  // Stays tappable even before the terms are agreed to (no disabled
  // state) — tapping without having agreed intercepts with a nudge
  // alert offering to open the terms, instead of silently doing
  // nothing. Only actually submits once termsAgreed is already true.
  const handleConfirmPress = () => {
    if (!termsAgreed) {
      Alert.alert(
        'Review Booking & Payment Terms',
        'Please read and agree to the Booking & Payment Terms before proceeding.',
        [
          { text: 'Decline', style: 'cancel' },
          { text: 'Read Terms', onPress: () => setShowTermsModal(true) },
        ]
      );
      return;
    }
    handleSubmit();
  };

  // ── X button / Android back while WebView is open ────────
  // Checks actual payment status — if paid, goes to receipt.
  // Otherwise shows a clear explanation of what happened.
  const verifyingPay = useRef(false);   // a payment check is already running
  const handleWebViewClose = async () => {
    if (verifyingPay.current) return;
    verifyingPay.current = true;
    setCheckoutUrl(null);
    setCheckingPay(true);
    try {
      const res     = await bookingApi.confirmPackageDraft(linkId!);
      const booking = res.data?.data;
      // Payment was completed before they tapped X — go to receipt
      goToReceipt(booking);
    } catch (e: any) {
      const msg = (e?.response?.data?.message ?? '').toLowerCase();
      if (msg.includes('expired')) {
        Alert.alert(
          '⏱️ Session Expired',
          'Your payment session has expired. No booking was made and you have not been charged.\n\nYou can go back and try again anytime.',
          [{ text: 'OK' }]
        );
      } else if (msg.includes('cancelled') || msg.includes('canceled')) {
        Alert.alert(
          '❌ Payment Cancelled',
          'You cancelled the payment. No booking was made.\n\nYou can try again anytime.',
          [{ text: 'OK' }]
        );
      } else {
        Alert.alert(
          '💳 Payment Not Completed',
          'Your payment was not completed. No booking was made and you have not been charged.\n\nYou can go back and try again anytime.',
          [{ text: 'OK' }]
        );
      }
    } finally {
      verifyingPay.current = false;
      setCheckingPay(false);
    }
  };

  // ── WebView navigation handler ────────────────────────────
  // PayMongo only ever redirects to ONE of the two URLs we configured
  // ourselves (see PayMongoService::createPaymentLink — success_url and
  // cancel_url). There is no distinct "expired" or "failed" redirect at
  // all. The specific reason (expired vs cancelled vs failed) is
  // determined by asking the backend, which checks PayMongo's real
  // session/payment status — exactly like handleWebViewClose (the X
  // button) already correctly does below.
  //
  // FIX: this previously tried to guess success/cancel/expired/failed
  // directly from generic keywords anywhere in the URL — including
  // url.includes('payment_intent'), which never appears in either
  // configured redirect URL at all. PayMongo's hosted checkout flow
  // passes through several of ITS OWN intermediate pages first (bank
  // 3DS/OTP authentication, etc.), and those pages very plausibly
  // reference "payment_intent" or contain "success" internally as part
  // of PayMongo's own UI — triggering this handler to call
  // confirmPackageDraft() prematurely, before the payment had actually
  // gone through. The backend then correctly rejected it (nothing was
  // paid yet), producing exactly the "contact support if you were
  // charged" message even on tours that DID end up paying successfully
  // moments later.
  // Small delay helper for the retry loop below.
  const sleep = (ms: number) => new Promise(resolve => setTimeout(resolve, ms));

  const handleWebViewNav = async (url: string) => {
    const reachedSuccessUrl = url.includes('/payment/success');
    const reachedCancelUrl  = url.includes('/payment/cancel');

    // Still somewhere mid-checkout (PayMongo's own hosted pages, bank
    // authentication steps, etc.) — not a real outcome yet, ignore it.
    if (!reachedSuccessUrl && !reachedCancelUrl) return;

    // The checkout can report the redirect several times — verify only once.
    if (verifyingPay.current) return;
    verifyingPay.current = true;

    setCheckoutUrl(null);
    setCheckingPay(true);

    // FIX: PayMongo's checkout page can redirect to OUR success_url the
    // instant the payment method is submitted — but PayMongo's own
    // backend can take a few extra seconds to actually finish marking
    // the underlying payment_intent as "succeeded". Calling
    // confirmPackageDraft() exactly once, immediately on redirect, could
    // see a stale "not paid yet" (422) status on a payment that had
    // genuinely already gone through — which is exactly what happened:
    // the tourist was charged, saw "Payment Failed", and only saw the
    // real booking appear after manually refreshing later (once
    // PayMongo's status had caught up). Retrying a few times with a
    // short delay — but ONLY when we're on the success path and the
    // specific reason is "not confirmed yet" — gives PayMongo's backend
    // time to catch up before we give up and show an error.
    const maxAttempts = reachedSuccessUrl ? 5 : 1;
    const retryDelayMs = 2500;

    for (let attempt = 1; attempt <= maxAttempts; attempt++) {
      try {
        const res     = await bookingApi.confirmPackageDraft(linkId!);
        const booking = res.data?.data;
        goToReceipt(booking);
        setCheckingPay(false);
        return;
      } catch (e: any) {
        const msg = (e?.response?.data?.message ?? '').toLowerCase();
        const isJustNotConfirmedYet = msg.includes('not completed yet');

        // Only keep retrying for the specific "still processing" case,
        // and only while attempts remain — anything else (expired,
        // cancelled, a genuine decline) fails immediately, no point
        // retrying those.
        if (isJustNotConfirmedYet && attempt < maxAttempts) {
          await sleep(retryDelayMs);
          continue;
        }

        if (msg.includes('expired')) {
          Alert.alert(
            '⏱️ Session Expired',
            'Your payment session has expired. No booking was made and you have not been charged.\n\nPlease go back and try again.',
            [{ text: 'OK' }]
          );
        } else if (msg.includes('cancelled') || msg.includes('canceled')) {
          Alert.alert(
            '❌ Payment Cancelled',
            'You cancelled the payment. No booking was made and you have not been charged.\n\nYou can go back and try again anytime.',
            [{ text: 'OK' }]
          );
        } else if (isJustNotConfirmedYet) {
          // Exhausted all retries specifically on the SUCCESS path —
          // deliberately does NOT say "try again" or suggest the
          // payment didn't work, since it may well have gone through
          // and just hasn't finished confirming on PayMongo's side yet.
          // Encouraging a second payment attempt here risks a real
          // double-charge.
          Alert.alert(
            '⏳ Still Verifying Your Payment',
            "We're taking a bit longer than usual to confirm your payment with PayMongo. If you completed the payment, please do NOT pay again — check your Bookings list in a few minutes, or contact support with your payment reference if it doesn't appear.",
            [{ text: 'OK' }]
          );
        } else {
          Alert.alert(
            '⚠️ Payment Failed',
            e?.response?.data?.message ?? 'Your payment was not successful. No booking was made and you have not been charged.\n\nPlease try again or use a different payment method.',
            [{ text: 'Try Again' }]
          );
        }
        break;
      }
    }

    verifyingPay.current = false;
    setCheckingPay(false);
  };

  // ── Payment WebView screen ────────────────────────────────
  if (checkoutUrl) {
    return (
      <View style={StyleSheet.absoluteFillObject}>
        <View style={{ flex: 1, backgroundColor: T.bg }}>
          <LinearGradient colors={[T.coral, T.coralDark]} style={[s.header, { paddingTop: insets.top + 12 }]}>
            <TouchableOpacity onPress={handleWebViewClose} style={s.backBtn}>
              <Ionicons name="close" size={22} color={T.white} />
            </TouchableOpacity>
            <Text style={s.headerTitle}>Payment</Text>
            <View style={{ width: 36 }} />
          </LinearGradient>
          <WebView
            source={{ uri: checkoutUrl }}
            onNavigationStateChange={(navState) => handleWebViewNav(navState.url)}
            startInLoadingState
            // FIX: PayMongo's hosted checkout page (their own external
            // content, not something we control the source of) renders its
            // text and QR code too large to fit the screen width, forcing
            // the tourist to scroll around just to see the full QR code.
            // Injected BEFORE the page's own content/scripts run, so it
            // takes effect from the very first paint rather than fighting
            // PayMongo's own viewport setup after the fact.
            injectedJavaScriptBeforeContentLoaded={`
              (function() {
                var meta = document.querySelector('meta[name="viewport"]');
                if (!meta) {
                  meta = document.createElement('meta');
                  meta.setAttribute('name', 'viewport');
                  document.head && document.head.appendChild(meta);
                }
                meta.setAttribute('content', 'width=device-width, initial-scale=0.6, maximum-scale=2.0, user-scalable=yes');
              })();
              true;
            `}
            // FIX: the top "Package Booking / ₱ amount / Subtotal / Fees"
            // info card has generous padding baked into PayMongo's own
            // page, pushing the QR code further down than the screen has
            // room for. We can't inspect PayMongo's actual HTML to target
            // it by class name, so instead of guessing selectors, this
            // measures every element's ACTUAL computed padding/margin
            // once the page has loaded and shrinks anything unusually
            // large (over 14px) to about 40% of its original size —
            // reacting to real rendered values rather than assumed class
            // names, so it should hold up even if PayMongo changes their
            // page's markup later. Runs once, a beat after load, to give
            // the page's own layout a moment to settle first.
            injectedJavaScript={`
              (function() {
                setTimeout(function() {
                  var all = document.querySelectorAll('body *');
                  for (var i = 0; i < all.length; i++) {
                    var el = all[i];
                    // Skip anything containing an image/canvas — almost
                    // certainly the QR code itself, or close to it. QR
                    // codes need a minimum white "quiet zone" border to
                    // stay scannable, so we deliberately leave padding
                    // around them alone rather than risk breaking that.
                    if (el.querySelector && el.querySelector('img, canvas, svg')) continue;
                    var cs = window.getComputedStyle(el);
                    ['paddingTop','paddingBottom','paddingLeft','paddingRight','marginTop','marginBottom'].forEach(function(prop) {
                      var val = parseFloat(cs[prop]);
                      if (val > 14) {
                        el.style[prop] = (val * 0.4) + 'px';
                      }
                    });
                  }
                }, 400);

                // FIX: the page initially shows a collapsed "Payment
                // Method" selector with a Continue button — the QR code
                // itself only renders once the tourist taps to select/
                // expand that option. Rather than trying to shrink the
                // top info card at that exact moment (fragile without
                // knowing PayMongo's real markup or the precise timing
                // of their own expand animation), this watches for a
                // QR-code-sized image/canvas/svg to actually appear
                // anywhere on the page, and scrolls it fully into view
                // the moment it does — a much more reliable signal than
                // guessing when "expanded" happened.
                var qrScrolledIntoView = false;
                var observer = new MutationObserver(function() {
                  if (qrScrolledIntoView) return;
                  var candidates = document.querySelectorAll('img, canvas, svg');
                  for (var j = 0; j < candidates.length; j++) {
                    var el = candidates[j];
                    var rect = el.getBoundingClientRect();
                    // A QR code is roughly square and reasonably large —
                    // filters out small icons/logos (like the QRPh badge
                    // near the top) so we only react to the real code.
                    if (rect.width > 150 && rect.height > 150 && Math.abs(rect.width - rect.height) < 30) {
                      qrScrolledIntoView = true;
                      setTimeout(function() {
                        el.scrollIntoView({ block: 'center', behavior: 'smooth' });
                      }, 150);
                      break;
                    }
                  }
                });
                observer.observe(document.body, { childList: true, subtree: true });
              })();
              true;
            `}
            // Android — scales the whole rendered page to fit the WebView's
            // width, as a fallback for pages that don't fully respect the
            // injected viewport meta tag above.
            scalesPageToFit
            renderLoading={() => (
              <View style={s.center}>
                <ActivityIndicator size="large" color={T.coral} />
                <Text style={{ color: T.ink3, marginTop: 12, fontSize: 13 }}>Loading payment page...</Text>
              </View>
            )}
          />
        </View>
      </View>
    );
  }

  if (checkingPay) {
    return (
      <View style={s.center}>
        <ActivityIndicator size="large" color={T.coral} />
        <Text style={{ color: T.ink3, marginTop: 12, fontSize: 13 }}>Confirming your booking...</Text>
      </View>
    );
  }

  // ── Step: Packages ────────────────────────────────────────
  const renderPackages = () => (
    <FlatList
      data={packages}
      keyExtractor={p => p.id}
      initialNumToRender={4}
      maxToRenderPerBatch={4}
      windowSize={5}
      removeClippedSubviews
      contentContainerStyle={s.list}
      showsVerticalScrollIndicator={false}
      ListHeaderComponent={
        <View style={s.stepHint}>
          <Ionicons name="information-circle-outline" size={15} color={T.teal} />
          <Text style={s.stepHintTxt}>Select a package to begin your booking</Text>
        </View>
      }
      ListEmptyComponent={
        <View style={s.empty}>
          <Text style={s.emptyIcon}>🗺️</Text>
          <Text style={s.emptyTitle}>No packages available</Text>
          <Text style={s.emptySub}>Check back soon</Text>
        </View>
      }
      renderItem={({ item }) => {
        const imgUri = storageUrl(item.image_url);
        const available = isPackageAvailable(item);
        return (
          <View style={[s.pkgCard, selectedPackage?.id === item.id && s.pkgCardActive, !available && s.pkgCardUnavailable]}>
            {imgUri
              ? <Image source={{ uri: imgUri }} style={s.pkgImg} contentFit="cover" cachePolicy="memory-disk" transition={300} />
              : <LinearGradient colors={[T.coral, T.coralDark]} style={[s.pkgImg, s.pkgImgPlaceholder]}>
                  <Text style={{ fontSize: 48 }}>🗺️</Text>
                  <Text style={{ color: 'rgba(255,255,255,0.6)', fontSize: 12, marginTop: 6 }}>No image</Text>
                </LinearGradient>
            }
            {/* Dims the photo without hiding it — the package stays fully
                viewable, just visually signaled as not currently
                bookable, same convention as PackageDetailScreen's hero. */}
            {!available && <View style={s.pkgImgDim} />}
            {selectedPackage?.id === item.id && (
              <View style={s.selectedBadge}>
                <Ionicons name="checkmark-circle" size={14} color={T.white} />
                <Text style={s.selectedBadgeTxt}>Selected</Text>
              </View>
            )}
            {!available && (
              <View style={s.unavailableBadge}>
                <Ionicons name="pause-circle" size={12} color="#fff" />
                <Text style={s.unavailableBadgeTxt}>Unavailable</Text>
              </View>
            )}
            <View style={s.pkgBody}>
              <Text style={s.pkgName}>{item.name}</Text>
              {item.description && <Text style={s.pkgDesc} numberOfLines={2}>{item.description}</Text>}

              {/* Reason shown directly on the card — no need to open
                  Details just to find out why it's greyed out. */}
              {!available && item.unavailable_reason && (
                <View style={s.pkgUnavailableRow}>
                  <Ionicons name="alert-circle-outline" size={12} color="#b8860b" />
                  <Text style={s.pkgUnavailableTxt} numberOfLines={2}>{item.unavailable_reason}</Text>
                </View>
              )}

              <View style={s.pkgMeta}>
                {item.duration_days && (
                  <View style={s.pkgMetaItem}>
                    <Ionicons name="time-outline" size={12} color={T.teal} />
                    <Text style={s.pkgMetaTxt}>{item.duration_days} Day{item.duration_days > 1 ? 's' : ''}</Text>
                  </View>
                )}
                {item.max_pax && (
                  <View style={s.pkgMetaItem}>
                    <Ionicons name="people-outline" size={12} color={T.teal} />
                    <Text style={s.pkgMetaTxt}>Max {item.max_pax} pax</Text>
                  </View>
                )}
                {(item.spots?.length ?? item.spot_ids?.length ?? 0) > 0 && (
                  <View style={s.pkgMetaItem}>
                    <Ionicons name="location-outline" size={12} color={T.teal} />
                    <Text style={s.pkgMetaTxt}>
                      {item.spots?.length ?? item.spot_ids?.length} Spot{(item.spots?.length ?? item.spot_ids?.length ?? 0) !== 1 ? 's' : ''}
                    </Text>
                  </View>
                )}
                {item.inclusions && (
                  <View style={s.pkgMetaItem}>
                    <Ionicons name="checkmark-circle-outline" size={12} color={T.teal} />
                    <Text style={s.pkgMetaTxt}>Inclusions</Text>
                  </View>
                )}
              </View>
              <View style={s.pkgFooter}>
                <Text style={s.pkgPrice}>{formatPeso(item.price)}</Text>
                <View style={s.pkgBtns}>
                  <TouchableOpacity style={s.viewBtn} onPress={() => setPreviewPackage(item)}>
                    <Ionicons name="eye-outline" size={13} color={T.ink3} />
                    <Text style={s.viewBtnTxt}>Details</Text>
                  </TouchableOpacity>
                  {/* Disabled, not hidden — the package stays viewable via
                      Details above, it's only Select that's blocked. */}
                  <TouchableOpacity
                    style={[s.selectBtn, !available && s.selectBtnDisabled]}
                    disabled={!available}
                    onPress={() => { if (available) { setSelectedPackage(item); setStep('date'); } }}
                  >
                    {available ? (
                      <LinearGradient colors={[T.coral, T.teal]} style={s.selectBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                        <Text style={s.selectBtnTxt}>Select</Text>
                        <Ionicons name="arrow-forward" size={13} color={T.white} />
                      </LinearGradient>
                    ) : (
                      <View style={[s.selectBtnGrad, { backgroundColor: '#d8d0c8' }]}>
                        <Ionicons name="lock-closed-outline" size={12} color="#8a7f74" />
                        <Text style={[s.selectBtnTxt, { color: '#8a7f74' }]}>Unavailable</Text>
                      </View>
                    )}
                  </TouchableOpacity>
                </View>
              </View>
            </View>
          </View>
        );
      }}
    />
  );

  // ── Step: Date + Group Size ───────────────────────────────
  const renderDate = () => (
    <ScrollView contentContainerStyle={s.list} showsVerticalScrollIndicator={false}>
      <View style={s.recapCard}>
        <View style={s.recapLeft}>
          <Text style={s.recapLabel}>📦 Package</Text>
          <Text style={s.recapVal}>{selectedPackage?.name}</Text>
        </View>
        <TouchableOpacity style={s.changeBtn} onPress={() => changeStep(0)}>
          <Text style={s.changeBtnTxt}>Change</Text>
        </TouchableOpacity>
      </View>

      <View style={s.sectionCard}>
        <View style={s.sectionHead}>
          <Ionicons name="calendar-outline" size={16} color={T.teal} />
          <Text style={s.sectionTitle}>Select Date</Text>
          <Text style={s.sectionSub}>Min. 1 day ahead</Text>
        </View>

        <View style={s.legendRow}>
          <View style={s.legendItem}>
            <View style={[s.legendDot, { backgroundColor: T.coral }]} />
            <Text style={s.legendTxt}>Selected</Text>
          </View>
          <View style={s.legendItem}>
            <View style={[s.legendDot, { backgroundColor: T.ink3 + '35', borderWidth: 1, borderColor: T.ink3 + '80' }]} />
            <Text style={s.legendTxt}>Booked / No Guides / Closed</Text>
          </View>
          <View style={s.legendItem}>
            <View style={[s.legendDot, { backgroundColor: T.coral + '40', borderWidth: 1, borderColor: T.coral }]} />
            <Text style={s.legendTxt}>Weekend</Text>
          </View>
          <View style={s.legendItem}>
            <View style={s.legendBadgeSwatch}>
              <View style={s.legendBadgeSwatchInner} />
            </View>
            <Text style={s.legendTxt}>Few Guides Left</Text>
          </View>
        </View>

        {(rangeLoading || packageRangeLoading) && guides.length === 0 && (
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6, paddingVertical: 4 }}>
            <ActivityIndicator size="small" color={T.teal} />
            <Text style={{ fontSize: 11, color: T.ink3 }}>Checking availability across dates…</Text>
          </View>
        )}

        {(() => {
          const groups: { label: string; dates: Date[] }[] = [];
          dates.forEach(d => {
            const label = d.toLocaleDateString('en-PH', { month: 'long', year: 'numeric' });
            const last = groups[groups.length - 1];
            if (last && last.label === label) last.dates.push(d);
            else groups.push({ label, dates: [d] });
          });
          return groups.map(g => {
            // Chunk this month's dates into rows of 7. Each chip below uses
            // flex:1 so every row — including a short final row — always
            // stretches to fill the full card width evenly, instead of
            // fixed-width chips wrapping unevenly and leaving empty space
            // on the right.
            const weeks: Date[][] = [];
            for (let i = 0; i < g.dates.length; i += 7) {
              weeks.push(g.dates.slice(i, i + 7));
            }
            return (
              <View key={g.label} style={{ gap: 8 }}>
                <Text style={s.monthLabel}>{g.label}</Text>
                {weeks.map((week, wi) => (
                  <View key={wi} style={s.compactDateRow}>
                    {week.map(d => {
                      const str        = fmtDate(d);
                      const isSelected = selectedDate === str;
                      const isBlocked  = myBlockedDates.has(str);
                      const availCount = availableGuideCountForDate(str);
                      // Only treat "0 available guides" as a hard block once we
                      // actually know how many guides exist AND have loaded the
                      // range data — otherwise every date would look fully
                      // booked during the brief initial loading window.
                      const noGuides   = !rangeLoading && guides.length > 0 && availCount === 0;
                      // This package's own attraction(s) closed on this
                      // specific date — a genuinely different reason than
                      // "no guides", so it gets its own alert message
                      // rather than being folded into the same generic one.
                      const packageClosedReason = packageBlockedByDate[str];
                      const packageClosed = !!packageClosedReason;
                      // A guide arrived pre-selected via GuideListScreen's
                      // "Book Now" flow — gray out any date THIS specific
                      // guide isn't free for, reusing the same range-wide
                      // blockedByDate data already fetched for the guide
                      // step's own filtering.
                      const isPreselectedGuideBlocked = !!preselectedGuideId
                        && (blockedByDate[str] ?? []).includes(preselectedGuideId);
                      const disabled   = isBlocked || noGuides || isPreselectedGuideBlocked || packageClosed;
                      const weekday    = d.toLocaleDateString('en-PH', { weekday: 'short' });
                      const isWeekend  = weekday === 'Sat' || weekday === 'Sun';
                      return (
                        <TouchableOpacity
                          key={str}
                          style={[
                            s.compactChip,
                            isSelected && s.compactChipActive,
                            disabled && s.compactChipBlocked,
                            isWeekend && !isSelected && !disabled && s.compactChipWeekend,
                          ]}
                          onPress={() => {
                            if (isBlocked) {
                              Alert.alert('Date Unavailable', 'You already have a booking on this date.');
                              return;
                            }
                            if (packageClosed) {
                              Alert.alert('Package Unavailable This Date', packageClosedReason);
                              return;
                            }
                            if (isPreselectedGuideBlocked) {
                              Alert.alert('Guide Unavailable', 'Your selected guide is not available on this date. Please choose another date.');
                              return;
                            }
                            if (noGuides) {
                              Alert.alert('No Guides Available', 'All guides are already booked on this date. Please choose another date.');
                              return;
                            }
                            setSelectedDate(str);
                            // Only clear guide selection when it WASN'T a
                            // pre-selected one — normally picking a new
                            // date resets guide choice (guide is picked
                            // AFTER date, based on who's free), but a
                            // guide chosen via Meet the Guides should
                            // stick with the tourist across date changes.
                            if (!preselectedGuideId) setSelectedGuide(null);
                          }}
                          activeOpacity={disabled ? 0.4 : 0.75}
                        >
                          {/* Notification-bell-style badge — top-right corner,
                              only shown for open dates once guide data has
                              loaded. Coral once guides are down to 2 or fewer
                              (scarcity warning), teal otherwise. */}
                          {!disabled && !rangeLoading && guides.length > 0 && (
                            <View style={[s.compactChipBadge, availCount <= 2 && s.compactChipBadgeLow]}>
                              <Text style={[s.compactChipBadgeTxt, availCount <= 2 && s.compactChipBadgeTxtLow]}>{availCount}</Text>
                            </View>
                          )}

                          <Text style={[
                            s.compactChipDay,
                            isSelected && s.compactChipTxtActive,
                            disabled  && s.compactChipTxtBlocked,
                            isWeekend && !isSelected && !disabled && { color: T.coral },
                          ]}>
                            {weekday}
                          </Text>
                          <Text style={[
                            s.compactChipNum,
                            isSelected && s.compactChipTxtActive,
                            disabled  && s.compactChipTxtBlocked,
                          ]}>
                            {d.getDate()}
                          </Text>
                          {disabled && <Ionicons name="close" size={9} color={T.ink3} />}
                        </TouchableOpacity>
                      );
                    })}
                  </View>
                ))}
              </View>
            );
          });
        })()}

        {selectedDate && (
          <View style={s.selectedDateBanner}>
            <Ionicons name="checkmark-circle" size={15} color={T.teal} />
            <Text style={s.selectedDateTxt}>
              <Text style={{ fontWeight: '800' }}>{displayDate(selectedDate)}</Text>
            </Text>
          </View>
        )}
      </View>

      <View style={s.sectionCard}>
        <View style={s.sectionHead}>
          <Ionicons name="people-outline" size={16} color={T.teal} />
          <Text style={s.sectionTitle}>Group Size</Text>
          {selectedPackage?.max_pax && <Text style={s.sectionSub}>Max {selectedPackage.max_pax} pax</Text>}
        </View>
        <View style={s.groupSizeRow}>
          <TouchableOpacity
            style={[s.gsBtn, groupSize <= 1 && s.gsBtnDisabled]}
            onPress={() => setGroupSize(g => Math.max(1, g - 1))}
            disabled={groupSize <= 1}
            activeOpacity={0.75}
          >
            <Ionicons name="remove" size={20} color={groupSize <= 1 ? T.border : T.ink} />
          </TouchableOpacity>
          <View style={s.gsDisplay}>
            <Text style={s.gsNum}>{groupSize}</Text>
            <Text style={s.gsPaxLbl}>pax</Text>
          </View>
          <TouchableOpacity
            style={[s.gsBtn, groupSize >= maxPax && s.gsBtnDisabled]}
            onPress={() => setGroupSize(g => Math.min(maxPax, g + 1))}
            disabled={groupSize >= maxPax}
            activeOpacity={0.75}
          >
            <Ionicons name="add" size={20} color={groupSize >= maxPax ? T.border : T.ink} />
          </TouchableOpacity>
        </View>
        <ScrollView
          horizontal
          showsHorizontalScrollIndicator={false}
          contentContainerStyle={s.gsPresets}
        >
          {Array.from({ length: maxPax }, (_, i) => i + 1).map(n => (
            <TouchableOpacity
              key={n}
              style={[s.gsPreset, groupSize === n && s.gsPresetActive]}
              onPress={() => setGroupSize(n)}
            >
              <Text style={[s.gsPresetTxt, groupSize === n && s.gsPresetTxtActive]}>{n}</Text>
            </TouchableOpacity>
          ))}
        </ScrollView>
      </View>

      <TouchableOpacity
        style={[s.nextBtn, !selectedDate && s.nextBtnDisabled]}
        disabled={!selectedDate}
        onPress={() => setStep(selectedGuide ? 'summary' : 'guide')}
      >
        <LinearGradient
          colors={selectedDate ? [T.coral, T.teal] : ['#ccc', '#aaa']}
          style={s.nextBtnGrad}
          start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
        >
          <Text style={s.nextBtnTxt}>{selectedGuide ? 'Continue to Summary' : 'Choose Guide'}</Text>
          <Ionicons name="arrow-forward" size={18} color={T.white} />
        </LinearGradient>
      </TouchableOpacity>
    </ScrollView>
  );

  // ── Step: Guide ───────────────────────────────────────────
  const renderGuide = () => {
    if (!guidesLoaded || guideAvailLoading) {
      return (
        <View style={s.center}>
          <ActivityIndicator size="large" color={T.coral} />
          <Text style={{ color: T.ink3, marginTop: 10, fontSize: 13 }}>Checking guide availability...</Text>
        </View>
      );
    }

    return (
      <FlatList
        data={availableGuides}
        keyExtractor={g => g.id}
        initialNumToRender={8}
        maxToRenderPerBatch={8}
        windowSize={7}
        removeClippedSubviews
        contentContainerStyle={s.list}
        showsVerticalScrollIndicator={false}
        ListHeaderComponent={
          <View style={{ gap: 10 }}>
            <View style={s.recapRow}>
              <View style={[s.recapCard, { flex: 1 }]}>
                <View style={s.recapLeft}>
                  <Text style={s.recapLabel}>📦 Package</Text>
                  <Text style={s.recapVal} numberOfLines={1}>{selectedPackage?.name}</Text>
                </View>
              </View>
              <View style={[s.recapCard, { flex: 1 }]}>
                <View style={s.recapLeft}>
                  <Text style={s.recapLabel}>📅 Date · 👥 Pax</Text>
                  <Text style={s.recapVal}>{displayDate(selectedDate)} · {groupSize}</Text>
                </View>
              </View>
            </View>
            <View style={s.stepHint}>
              <Ionicons name="information-circle-outline" size={15} color={T.teal} />
              <Text style={s.stepHintTxt}>
                {availableGuides.length} guide{availableGuides.length !== 1 ? 's' : ''} available on {displayDate(selectedDate)}
              </Text>
            </View>
          </View>
        }
        ListEmptyComponent={
          <View style={s.empty}>
            <Text style={s.emptyIcon}>🧭</Text>
            <Text style={s.emptyTitle}>No guides available</Text>
            <Text style={s.emptySub}>All guides are booked on this date.{'\n'}Try a different date.</Text>
            <TouchableOpacity style={s.backDateBtn} onPress={() => setStep('date')}>
              <Text style={s.backDateBtnTxt}>← Change Date</Text>
            </TouchableOpacity>
          </View>
        }
        renderItem={({ item: g }) => {
          const isSelected = selectedGuide?.id === g.id;
          const avatarUri  = storageUrl(g.avatar_url);
          return (
            <TouchableOpacity
              style={[s.guideCard, isSelected && s.guideCardActive]}
              onPress={() => setSelectedGuide(g)}
              activeOpacity={0.85}
            >
              {avatarUri
                ? <Image source={{ uri: avatarUri }} style={{ width: 54, height: 54, borderRadius: 27 }} contentFit="cover" cachePolicy="memory-disk" transition={200} />
                : <Initials name={g.full_name} size={54} />
              }
              <View style={{ flex: 1, gap: 2 }}>
                <Text style={s.guideName}>{g.full_name}</Text>
                {g.avg_rating
                  ? <View style={s.guideRating}>
                      {[1,2,3,4,5].map(i => (
                        <Ionicons key={i} name="star" size={10} color={i <= Math.round(g.avg_rating!) ? '#fbbf24' : T.border} />
                      ))}
                      <Text style={s.guideRatingTxt}>{Number(g.avg_rating).toFixed(1)}</Text>
                      {g.total_tours ? <Text style={s.guideRatingTxt}>· {g.total_tours} tours</Text> : null}
                    </View>
                  : <Text style={s.guideRatingTxt}>No ratings yet</Text>
                }
                {g.bio ? <Text style={s.guideBio} numberOfLines={1}>{g.bio}</Text> : null}
                {g.phone ? (
                  <View style={{ flexDirection: 'row', alignItems: 'center', gap: 3, marginTop: 1 }}>
                    <Ionicons name="call-outline" size={10} color={T.ink3} />
                    <Text style={s.guideRatingTxt}>{g.phone}</Text>
                  </View>
                ) : null}
              </View>
              <View style={s.guideBtns}>
                <TouchableOpacity style={s.viewBtn} onPress={() => setPreviewGuide(g)}>
                  <Ionicons name="eye-outline" size={13} color={T.ink3} />
                  <Text style={s.viewBtnTxt}>Info</Text>
                </TouchableOpacity>
                <View style={[s.guideSelectIndicator, isSelected && s.guideSelectIndicatorActive]}>
                  {isSelected
                    ? <Ionicons name="checkmark" size={16} color={T.white} />
                    : <Ionicons name="radio-button-off" size={16} color={T.ink3} />
                  }
                </View>
              </View>
            </TouchableOpacity>
          );
        }}
        ListFooterComponent={
          selectedGuide ? (
            <View style={{ gap: 10, marginTop: 4 }}>
              <View style={s.selectedGuideBanner}>
                <Initials name={selectedGuide.full_name} size={32} />
                <View style={{ flex: 1 }}>
                  <Text style={s.selectedGuideTxt}>Guide Selected</Text>
                  <Text style={s.selectedGuideName}>{selectedGuide.full_name}</Text>
                </View>
                <TouchableOpacity onPress={() => setSelectedGuide(null)}>
                  <Text style={{ color: T.coral, fontWeight: '700', fontSize: 12 }}>Change</Text>
                </TouchableOpacity>
              </View>
              <TouchableOpacity
                style={s.nextBtn}
                onPress={() => {
                  if (viewedGuideIds.has(selectedGuide.id)) {
                    setStep('summary');
                  } else {
                    // Haven't viewed this guide's full details yet — show
                    // them the info modal first instead of letting them
                    // skip straight to Summary blind. The modal's own
                    // "Confirm Guide" button is what actually proceeds.
                    setPreviewGuide(selectedGuide);
                  }
                }}
              >
                <LinearGradient colors={[T.coral, T.teal]} style={s.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                  <Text style={s.nextBtnTxt}>Select Guide</Text>
                  <Ionicons name="arrow-forward" size={18} color={T.white} />
                </LinearGradient>
              </TouchableOpacity>
            </View>
          ) : null
        }
      />
    );
  };

  // ── Step: Summary ─────────────────────────────────────────
  const renderSummary = () => (
    <ScrollView contentContainerStyle={s.list} showsVerticalScrollIndicator={false}>
      <View style={s.summaryHeader}>
        <Text style={s.summaryHeading}>📋 Review Your Booking</Text>
        <Text style={s.summarySub}>Please confirm all details before paying</Text>
      </View>

      <View style={s.summarySection}>
        <View style={s.summarySectionHead}>
          <Text style={s.summarySectionTitle}>📦 Package</Text>
        </View>
        <View style={s.summaryRow}><Text style={s.summaryLabel}>Name</Text><Text style={s.summaryVal}>{selectedPackage?.name}</Text></View>
        {selectedPackage?.inclusions && (
          <View style={s.summaryRow}><Text style={s.summaryLabel}>Inclusions</Text><Text style={s.summaryVal}>{selectedPackage.inclusions}</Text></View>
        )}
        {selectedPackage?.duration_days && (
          <View style={s.summaryRow}><Text style={s.summaryLabel}>Duration</Text><Text style={s.summaryVal}>{selectedPackage.duration_days} day(s)</Text></View>
        )}
        <View style={s.summaryRow}><Text style={s.summaryLabel}>Price per pax</Text><Text style={s.summaryVal}>{formatPeso(selectedPackage?.price ?? 0)}</Text></View>
        <View style={s.summaryRow}><Text style={s.summaryLabel}>Group Size</Text><Text style={s.summaryVal}>{groupSize} pax</Text></View>
      </View>

      <View style={s.summarySection}>
        <View style={s.summarySectionHead}>
          <Text style={s.summarySectionTitle}>📅 Schedule</Text>
        </View>
        <View style={s.summaryRow}><Text style={s.summaryLabel}>Date</Text><Text style={s.summaryVal}>{displayDate(selectedDate)}</Text></View>
      </View>

      <View style={s.summarySection}>
        <View style={s.summarySectionHead}>
          <Text style={s.summarySectionTitle}>🧭 Tour Guide</Text>
        </View>
        <View style={s.summaryGuideRow}>
          {storageUrl(selectedGuide?.avatar_url)
            ? <Image source={{ uri: storageUrl(selectedGuide?.avatar_url)! }} style={{ width: 40, height: 40, borderRadius: 20 }} contentFit="cover" cachePolicy="memory-disk" transition={200} />
            : <Initials name={selectedGuide?.full_name ?? ''} size={40} />
          }
          <View style={{ flex: 1 }}>
            <Text style={s.guideName}>{selectedGuide?.full_name}</Text>
            {selectedGuide?.avg_rating ? (
              <View style={s.guideRating}>
                <Ionicons name="star" size={11} color="#fbbf24" />
                <Text style={s.guideRatingTxt}>{Number(selectedGuide.avg_rating).toFixed(1)}</Text>
              </View>
            ) : null}
          </View>
        </View>
      </View>

      <View style={s.totalBox}>
        <Text style={s.totalLabel}>Total Amount</Text>
        <Text style={s.totalVal}>{formatPeso(computeChargedTotal())}</Text>
        <View style={s.totalBreakdown}>
          <Text style={s.totalBreakdownTxt}>
            {formatPeso(selectedPackage?.price ?? 0)} × {groupSize} pax = {formatPeso(computeTotal())}
          </Text>
        </View>
        <View style={s.feeBreakdownRow}>
          <View style={s.feeBreakdownItem}>
            <Text style={s.feeBreakdownLabel}>Subtotal</Text>
            <Text style={s.feeBreakdownVal}>{formatPeso(computeTotal())}</Text>
          </View>
          <View style={s.feeBreakdownItem}>
            <Text style={s.feeBreakdownLabel}>Service fee</Text>
            <Text style={s.feeBreakdownVal}>{formatPeso(computeFeePreview())}</Text>
          </View>
        </View>
        <View style={s.totalNoteBadge}>
          <Ionicons name="card-outline" size={13} color="rgba(255,255,255,0.8)" />
          <Text style={s.totalNote}>Your booking is created only after payment</Text>
        </View>
      </View>

      {/* ── Terms & Conditions ── */}
      <View style={s.termsRow}>
        <TouchableOpacity
          style={[s.checkbox, termsAgreed && s.checkboxActive]}
          onPress={() => {
            if (!termsAgreed) setShowTermsModal(true);
            else setTermsAgreed(false);
          }}
          activeOpacity={0.8}
        >
          {termsAgreed && <Ionicons name="checkmark" size={14} color={T.white} />}
        </TouchableOpacity>
        <Text style={s.termsText}>
          I have read and agree to the{' '}
          <Text style={s.termsLink} onPress={() => setShowTermsModal(true)}>
            Booking & Payment Terms
          </Text>
        </Text>
      </View>

      <TouchableOpacity
        style={[s.nextBtn, submitting && { opacity: 0.5 }]}
        onPress={handleConfirmPress}
        disabled={submitting}
      >
        {submitting
          ? <View style={[s.nextBtnGrad, { backgroundColor: T.teal, borderRadius: 14 }]}>
              <ActivityIndicator color={T.white} />
              <Text style={s.nextBtnTxt}>Preparing payment...</Text>
            </View>
          : <LinearGradient colors={[T.coral, T.teal]} style={s.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
              <Ionicons name="card-outline" size={18} color={T.white} />
              <Text style={s.nextBtnTxt}>Confirm & Pay</Text>
            </LinearGradient>
        }
      </TouchableOpacity>
    </ScrollView>
  );

  // ── Root render ───────────────────────────────────────────
  return (
    <View style={s.root}>
      <LinearGradient colors={[T.coral, T.coralDark]} style={[s.header, { paddingTop: insets.top + 12 }]}>
        <TouchableOpacity onPress={goBack} style={s.backBtn}>
          <Ionicons name="arrow-back" size={22} color={T.white} />
        </TouchableOpacity>
        <Text style={s.headerTitle}>Package Booking</Text>
        <View style={{ width: 36 }} />
      </LinearGradient>

      <StepBar current={stepIndex} onGoToStep={(i) => changeStep(i)} />

      {loading
        ? <View style={s.center}><ActivityIndicator size="large" color={T.coral} /></View>
        : step === 'packages' ? renderPackages()
        : step === 'date'     ? renderDate()
        : step === 'guide'    ? renderGuide()
        : renderSummary()
      }

      <PackageDetailModal
        previewPackage={previewPackage}
        onClose={closePackagePreview}
        onSelectSpot={(spot) => setPreviewSpot(spot)}
        onBookPackage={(pkg) => {
          closePackagePreview();
          setSelectedPackage(pkg);
          setStep('date');
        }}
      />
      <SpotDetailModal
        previewSpot={previewSpot}
        onClose={() => setPreviewSpot(null)}
      />
      <GuideDetailModal
        previewGuide={previewGuide}
        onClose={() => setPreviewGuide(null)}
        onConfirm={(guide) => {
          setPreviewGuide(null);
          setSelectedGuide(guide);
          setStep('summary');
        }}
      />

      <TermsModal
        visible={showTermsModal}
        type="booking"
        onClose={() => setShowTermsModal(false)}
        onAgree={() => {
          setTermsAgreed(true);
          setShowTermsModal(false);
        }}
      />
    </View>
  );
}

// ── Styles ────────────────────────────────────────────────────
const s = StyleSheet.create({
  root:        { flex: 1, backgroundColor: T.bg },
  center:      { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingBottom: 16 },
  headerTitle: { color: T.white, fontWeight: '800', fontSize: 17 },
  backBtn:     { width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },
  list:        { padding: 16, paddingBottom: 48, gap: 12 },
  empty:       { alignItems: 'center', paddingTop: 60, gap: 8 },
  emptyIcon:   { fontSize: 48 },
  emptyTitle:  { fontSize: 17, fontWeight: '700', color: T.ink },
  emptySub:    { fontSize: 13, color: T.ink3, textAlign: 'center' },

  backDateBtn:    { marginTop: 12, backgroundColor: T.coral + '15', borderRadius: 20, paddingHorizontal: 20, paddingVertical: 8 },
  backDateBtnTxt: { color: T.coral, fontWeight: '700', fontSize: 13 },

  stepHint:    { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: T.teal + '12', borderRadius: 10, padding: 10 },
  stepHintTxt: { fontSize: 12, color: T.teal, fontWeight: '600', flex: 1 },

  legendRow:   { flexDirection: 'row', gap: 14, flexWrap: 'wrap' },
  legendItem:  { flexDirection: 'row', alignItems: 'center', gap: 5 },
  legendDot:   { width: 10, height: 10, borderRadius: 5 },
  legendBadgeSwatch:      { width: 14, height: 14, borderRadius: 7, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  legendBadgeSwatchInner: { width: 9, height: 9, borderRadius: 4.5, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.coral },
  legendTxt:   { fontSize: 11, color: T.ink3, fontWeight: '600' },

  pkgCard:            { backgroundColor: T.white, borderRadius: 16, overflow: 'hidden', elevation: 2, shadowColor: '#000', shadowOffset: { width: 0, height: 1 }, shadowOpacity: 0.07, shadowRadius: 4, borderWidth: 1.5, borderColor: 'transparent' },
  pkgCardActive:      { borderColor: T.teal },
  pkgCardUnavailable: { opacity: 0.92 },
  pkgImg:            { width: '100%', height: 170 },
  pkgImgDim:         { position: 'absolute', top: 0, left: 0, right: 0, height: 170, backgroundColor: 'rgba(0,0,0,0.28)' },
  pkgImgPlaceholder: { justifyContent: 'center', alignItems: 'center' },
  selectedBadge:     { position: 'absolute', top: 12, right: 12, flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: T.teal, borderRadius: 20, paddingHorizontal: 10, paddingVertical: 4 },
  selectedBadgeTxt:  { color: T.white, fontSize: 11, fontWeight: '700' },
  unavailableBadge:    { position: 'absolute', top: 12, left: 12, flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(184,134,11,0.92)', borderRadius: 20, paddingHorizontal: 10, paddingVertical: 4 },
  unavailableBadgeTxt: { color: T.white, fontSize: 11, fontWeight: '700' },
  pkgUnavailableRow:   { flexDirection: 'row', alignItems: 'flex-start', gap: 5, backgroundColor: '#fdf6e3', borderRadius: 8, padding: 7, marginTop: 2 },
  pkgUnavailableTxt:   { flex: 1, fontSize: 11, color: '#7a5c00', lineHeight: 15 },
  pkgBody:           { padding: 14, gap: 6 },
  pkgName:           { fontSize: 16, fontWeight: '800', color: T.ink },
  pkgDesc:           { fontSize: 12, color: T.ink3, lineHeight: 18 },
  pkgMeta:           { flexDirection: 'row', gap: 8, flexWrap: 'wrap' },
  pkgMetaItem:       { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: T.teal + '12', paddingHorizontal: 8, paddingVertical: 3, borderRadius: 8 },
  pkgMetaTxt:        { fontSize: 11, color: T.teal, fontWeight: '600' },
  pkgFooter:         { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: 4 },
  pkgPrice:          { fontSize: 20, fontWeight: '800', color: T.coral },
  pkgBtns:           { flexDirection: 'row', gap: 8 },

  viewBtn:       { flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: 12, paddingVertical: 7, borderRadius: 10, borderWidth: 1.5, borderColor: T.border },
  viewBtnTxt:    { fontSize: 12, fontWeight: '700', color: T.ink3 },
  selectBtn:         { borderRadius: 10, overflow: 'hidden' },
  selectBtnDisabled: { opacity: 0.95 },
  selectBtnGrad: { paddingHorizontal: 14, paddingVertical: 8, flexDirection: 'row', alignItems: 'center', gap: 5 },
  selectBtnTxt:  { color: T.white, fontWeight: '700', fontSize: 12 },

  recapRow:     { flexDirection: 'row', gap: 10 },
  recapCard:    { backgroundColor: T.white, borderRadius: 12, padding: 12, borderLeftWidth: 3, borderLeftColor: T.coral, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  recapLeft:    { flex: 1 },
  recapLabel:   { fontSize: 10, fontWeight: '700', color: T.ink3, textTransform: 'uppercase' },
  recapVal:     { fontSize: 13, fontWeight: '800', color: T.ink, marginTop: 2 },
  changeBtn:    { paddingHorizontal: 10, paddingVertical: 4, borderRadius: 8, backgroundColor: T.coral + '15' },
  changeBtnTxt: { fontSize: 11, fontWeight: '700', color: T.coral },

  sectionCard:  { backgroundColor: T.white, borderRadius: 14, padding: 14, gap: 12 },
  sectionHead:  { flexDirection: 'row', alignItems: 'center', gap: 6 },
  sectionTitle: { fontSize: 14, fontWeight: '700', color: T.ink, flex: 1 },
  sectionSub:   { fontSize: 11, color: T.ink3, fontWeight: '600' },

  monthLabel:            { fontSize: 11, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', letterSpacing: 0.5 },
  compactDateRow:        { flexDirection: 'row', gap: 8 },
  compactChip:           { flex: 1, alignItems: 'center', paddingHorizontal: 6, paddingVertical: 8, borderRadius: 10, backgroundColor: T.bg, borderWidth: 1.5, borderColor: T.border, position: 'relative', overflow: 'visible' },
  compactChipActive:     { backgroundColor: T.coral, borderColor: T.coral },
  compactChipBlocked:    { backgroundColor: T.border + '40', borderColor: T.border, opacity: 0.5 },
  compactChipWeekend:    { borderColor: T.coral + '50', backgroundColor: T.coral + '08' },
  compactChipDay:        { fontSize: 9, fontWeight: '700', color: T.ink3 },
  compactChipNum:        { fontSize: 15, fontWeight: '800', color: T.ink },
  compactChipBadge:      { position: 'absolute', top: -6, right: -6, minWidth: 16, height: 16, borderRadius: 8, backgroundColor: T.white, justifyContent: 'center', alignItems: 'center', paddingHorizontal: 3, borderWidth: 1.5, borderColor: T.teal, zIndex: 5 },
  compactChipBadgeLow:   { borderColor: T.coral },
  compactChipBadgeTxt:   { fontSize: 8, fontWeight: '800', color: T.teal },
  compactChipBadgeTxtLow:{ color: T.coral },
  compactChipTxtActive:  { color: T.white },
  compactChipTxtBlocked: { color: T.ink3 },

  selectedDateBanner: { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: T.teal + '15', borderRadius: 10, padding: 10 },
  selectedDateTxt:    { fontSize: 13, color: T.teal, flex: 1 },

  groupSizeRow:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 20 },
  gsBtn:             { width: 40, height: 40, borderRadius: 20, borderWidth: 1.5, borderColor: T.border, justifyContent: 'center', alignItems: 'center', backgroundColor: T.white },
  gsBtnDisabled:     { borderColor: T.border, opacity: 0.4 },
  gsDisplay:         { alignItems: 'center', minWidth: 56 },
  gsNum:             { fontSize: 32, fontWeight: '800', color: T.ink, lineHeight: 36 },
  gsPaxLbl:          { fontSize: 11, color: T.ink3, fontWeight: '600' },
  gsPresets:         { flexDirection: 'row', gap: 8, paddingHorizontal: 2 },
  gsPreset:          { paddingHorizontal: 14, paddingVertical: 6, borderRadius: 20, borderWidth: 1.5, borderColor: T.border, backgroundColor: T.bg },
  gsPresetActive:    { backgroundColor: T.teal, borderColor: T.teal },
  gsPresetTxt:       { fontSize: 13, fontWeight: '700', color: T.ink3 },
  gsPresetTxtActive: { color: T.white },

  guideCard:                  { flexDirection: 'row', alignItems: 'center', backgroundColor: T.white, borderRadius: 16, padding: 14, gap: 12, borderWidth: 1.5, borderColor: T.border },
  guideCardActive:            { borderColor: T.teal, backgroundColor: T.teal + '08' },
  guideName:                  { fontWeight: '700', fontSize: 14, color: T.ink },
  guideRating:                { flexDirection: 'row', alignItems: 'center', gap: 3, marginTop: 2 },
  guideRatingTxt:             { fontSize: 11, color: T.ink3, fontWeight: '600' },
  guideBio:                   { fontSize: 11, color: T.ink3, marginTop: 1 },
  guideRate:                  { fontSize: 11, color: T.teal, fontWeight: '700', marginTop: 2 },
  guideBtns:                  { gap: 8, alignItems: 'center' },
  guideSelectIndicator:       { width: 28, height: 28, borderRadius: 14, borderWidth: 2, borderColor: T.border, justifyContent: 'center', alignItems: 'center' },
  guideSelectIndicatorActive: { backgroundColor: T.teal, borderColor: T.teal },
  selectedGuideBanner:        { flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: T.teal + '15', borderRadius: 12, padding: 12 },
  selectedGuideTxt:           { fontSize: 11, color: T.teal, fontWeight: '600' },
  selectedGuideName:          { fontSize: 14, color: T.teal, fontWeight: '800' },

  summaryHeader:       { alignItems: 'center', gap: 4 },
  summaryHeading:      { fontSize: 20, fontWeight: '800', color: T.ink },
  summarySub:          { fontSize: 12, color: T.ink3 },
  summarySection:      { backgroundColor: T.white, borderRadius: 14, padding: 14, gap: 6 },
  summarySectionHead:  { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', borderBottomWidth: 1, borderBottomColor: T.border, paddingBottom: 8, marginBottom: 2 },
  summarySectionTitle: { fontSize: 12, fontWeight: '700', color: T.ink3, textTransform: 'uppercase' },
  editLink:            { fontSize: 12, color: T.coral, fontWeight: '700' },
  summaryRow:          { flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 3 },
  summaryLabel:        { fontSize: 13, color: T.ink3, fontWeight: '600', flex: 1 },
  summaryVal:          { fontSize: 13, color: T.ink, fontWeight: '600', flex: 2, textAlign: 'right' },
  summaryGuideRow:     { flexDirection: 'row', alignItems: 'center', gap: 10 },

  totalBox:          { backgroundColor: T.teal, borderRadius: 16, padding: 20, alignItems: 'center', gap: 6 },
  totalLabel:        { fontSize: 13, color: 'rgba(255,255,255,0.7)', fontWeight: '600' },
  totalVal:          { fontSize: 32, fontWeight: '800', color: T.white },
  totalBreakdown:    { backgroundColor: 'rgba(255,255,255,0.1)', borderRadius: 10, paddingHorizontal: 12, paddingVertical: 4 },
  totalBreakdownTxt: { fontSize: 11, color: 'rgba(255,255,255,0.7)', fontWeight: '600' },
  feeBreakdownRow:   { flexDirection: 'row', gap: 16, marginTop: 2 },
  feeBreakdownItem:  { alignItems: 'center' },
  feeBreakdownLabel: { fontSize: 10, color: 'rgba(255,255,255,0.6)', fontWeight: '600', textTransform: 'uppercase' },
  feeBreakdownVal:   { fontSize: 13, color: 'rgba(255,255,255,0.95)', fontWeight: '700', marginTop: 1 },
  totalNoteBadge:    { flexDirection: 'row', alignItems: 'center', gap: 5, backgroundColor: 'rgba(255,255,255,0.15)', borderRadius: 20, paddingHorizontal: 12, paddingVertical: 5 },
  totalNote:         { fontSize: 11, color: 'rgba(255,255,255,0.85)', fontWeight: '600' },

  // ── Terms ─────────────────────────────────────────────────
  termsRow:      { flexDirection: 'row', alignItems: 'center', gap: 12, marginTop: 4 },
  checkbox:      { width: 22, height: 22, borderRadius: 6, borderWidth: 2, borderColor: T.border, backgroundColor: T.white, justifyContent: 'center', alignItems: 'center' },
  checkboxActive:{ backgroundColor: T.coral, borderColor: T.coral },
  termsText:     { flex: 1, fontSize: 13, color: T.ink3, lineHeight: 20 },
  termsLink:     { color: T.coral, fontWeight: '700', textDecorationLine: 'underline' },

  nextBtn:         { borderRadius: 14, overflow: 'hidden', marginTop: 4 },
  nextBtnDisabled: { opacity: 0.4 },
  nextBtnGrad:     { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 15 },
  nextBtnTxt:      { color: T.white, fontWeight: '800', fontSize: 15 },
});

const m = StyleSheet.create({
  overlay:         { flex: 1, justifyContent: 'flex-end' },
  backdrop:        { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(0,0,0,0.5)' },
  sheet:           { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, maxHeight: '88%' },
  handleRow:       { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', paddingTop: 12, paddingHorizontal: 16, marginBottom: 4 },
  handle:          { width: 40, height: 4, borderRadius: 2, backgroundColor: T.border },
  closeBtn:        { position: 'absolute', right: 16, top: 8, width: 32, height: 32, borderRadius: 16, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center', zIndex: 20, elevation: 20 },
  heroImg:         { width: '100%', height: 220 },
  heroPlaceholder: { width: '100%', height: 220, justifyContent: 'center', alignItems: 'center' },
  body:            { padding: 20, gap: 14 },
  title:           { fontSize: 22, fontWeight: '800', color: T.ink, textAlign: 'center' },
  price:           { fontSize: 20, fontWeight: '800', color: T.coral, textAlign: 'center' },
  desc:            { fontSize: 13, color: T.ink3, lineHeight: 20, textAlign: 'center' },
  unavailableBanner:    { flexDirection: 'row', alignItems: 'flex-start', gap: 8, backgroundColor: '#fdf6e3', borderColor: '#f0dca0', borderWidth: 1, borderRadius: 12, padding: 12 },
  unavailableBannerTxt: { flex: 1, fontSize: 12.5, color: '#7a5c00', lineHeight: 18 },
  section:         { backgroundColor: T.sand, borderRadius: 12, padding: 14 },
  sectionTitle:    { fontSize: 12, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', marginBottom: 8 },
  sectionBody:     { fontSize: 13, color: T.ink, lineHeight: 20 },
  metaRow:         { flexDirection: 'row', gap: 16, justifyContent: 'center', flexWrap: 'wrap' },
  metaItem:        { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: T.teal + '15', borderRadius: 10, paddingHorizontal: 12, paddingVertical: 6 },
  metaTxt:         { fontSize: 13, fontWeight: '600', color: T.teal },
  guideHeader:     { alignItems: 'center', gap: 10 },
  ratingRow:       { flexDirection: 'row', alignItems: 'center', gap: 4 },
  reviewItem:      { backgroundColor: T.white, borderRadius: 10, padding: 10, borderWidth: 1, borderColor: T.border },
  reviewHead:      { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 3 },
  reviewName:      { fontSize: 12.5, fontWeight: '700', color: T.ink },
  reviewMeta:      { fontSize: 10.5, color: T.teal, fontWeight: '600', marginBottom: 3 },
  reviewComment:   { fontSize: 12.5, color: T.ink3, fontStyle: 'italic', lineHeight: 18 },
  ratingTxt:       { fontSize: 13, color: T.ink3, fontWeight: '600', marginLeft: 4 },

  // ── Included attractions card list ─────────────────────────
  spotCardRow:            { gap: 10, paddingRight: 4 },
  spotCard:               { width: 130, backgroundColor: T.white, borderRadius: 12, borderWidth: 1, borderColor: T.border, overflow: 'hidden' },
  spotCardImg:            { width: '100%', height: 90 },
  spotCardImgPlaceholder: { backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  spotCardBody:           { padding: 8, gap: 4 },
  spotCardName:           { fontSize: 12, fontWeight: '700', color: T.ink, lineHeight: 16 },
  spotCardViewRow:        { flexDirection: 'row', alignItems: 'center', gap: 2 },
  spotCardViewTxt:        { fontSize: 10, fontWeight: '700', color: T.teal },
});