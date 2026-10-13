import React, { useState, useEffect, useCallback, useMemo, useRef } from 'react';
import {
  View, Text, FlatList, TouchableOpacity, StyleSheet,
  ScrollView, ActivityIndicator, Modal, Alert, TextInput, Dimensions,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router } from 'expo-router';
import { bookingApi, spotsApi, servicesApi, BASE_URL } from '../../../services/api';
import { T, getAvailableDates, fmtDate, displayDate, formatPeso } from './bookingShared';
import TransportRoutePickerModal from './TransportRoutePickerModal';

const { width: SW } = Dimensions.get('window');
import GuideDetailModal from './GuideDetailModal';

const STORAGE_BASE = BASE_URL.replace(/\/api\/?$/, '') + '/storage/';
function storageUrl(path?: string | null): string | null {
  if (!path) return null;
  if (path.startsWith('http://') || path.startsWith('https://')) return path;
  const cleanPath = path.replace(/^\/?storage\//, '');
  return STORAGE_BASE + cleanPath;
}

type Step = 'dates' | 'itinerary' | 'guide' | 'services' | 'summary';

interface Spot {
  id: string; name: string; description?: string; image_url?: string;
  barangay?: string; average_rating?: number; entrance_fee?: number;
}
// Richer shape returned by spotsApi.show(id) — fetched on demand when the
// eye icon is tapped, since the list endpoint (spotsApi.list()) only ever
// returns the lighter Spot shape above, not enough for a real detail view.
interface SpotDetail extends Spot {
  images?: string[];
  category?: string | { name: string };
  operating_hours?: any;
  contact_phone?: string;
  contact_email?: string;
  amenities?: (string | { name: string })[];
  activities?: (string | { name: string })[];
  barangay_name?: string;
}
interface Service {
  id: string; name: string; description?: string;
  price?: number; unit?: string;
  base_fare?: number; price_per_km?: number; category_id?: number;
  provider_name?: string; contact_phone?: string; max_passengers?: number;
  image_url?: string; category?: string; average_rating?: number | null; review_count?: number;
  vehicle_type?: string;
}
interface Guide {
  id: string; full_name: string; bio?: string; avatar_url?: string;
  guide_rate: number; avg_rating?: number; total_tours?: number; phone?: string;
}
interface DayEntry { date: string; spot_ids: string[]; }

// ── Constants — kept identical to CustomBookingController's own
// values, so the price preview shown here never disagrees with what
// the backend will actually charge at submit time.
const MAX_DAYS = 7;
const MIN_SPOTS_PER_DAY = 1;
const MAX_SPOTS_PER_DAY = 3;
const ITINERARY_RATE_PER_DAY = 500;
const DOWNPAYMENT_RATE = 0.20;
// Same 3-day approval lead time pattern used elsewhere (service_only) —
// gives the guide a realistic window to actually respond before the
// trip would start.
const MIN_LEAD_DAYS = 3;
// Category id confirmed from the backend (isAccommodation checks) —
// same convention already used in ServiceBookingScreen/
// ServiceOnlyBookingController.
const ACCOMMODATION_CATEGORY_ID = 23;
// Same 4 vehicle types service_only's own transportation sub-filter
// uses (see AddServiceScreen.tsx's VEHICLE_TYPES) — display labels for
// the stored lowercase key.
const VEHICLE_TYPE_LABELS: Record<string, string> = {
  motorcycle: 'Motorcycle',
  tricycle:   'Tricycle',
  van:        'Van',
  jeep:       'Jeep',
};

function StepBar({ current }: { current: number }) {
  const steps = ['Dates', 'Itinerary', 'Guide', 'Services', 'Summary'];
  return (
    <View style={sb.wrap}>
      {steps.map((s, i) => (
        <React.Fragment key={s}>
          <View style={sb.step}>
            <View style={[sb.dot, i <= current && { backgroundColor: T.coral }]}>
              {i < current
                ? <Ionicons name="checkmark" size={11} color={T.white} />
                : <Text style={[sb.dotTxt, i === current && { color: T.white }]}>{i + 1}</Text>
              }
            </View>
            <Text style={[sb.lbl, i === current && { color: T.coral, fontWeight: '700' }]} numberOfLines={1}>{s}</Text>
          </View>
          {i < steps.length - 1 && <View style={[sb.line, i < current && { backgroundColor: T.coral }]} />}
        </React.Fragment>
      ))}
    </View>
  );
}

const sb = StyleSheet.create({
  wrap:    { flexDirection: 'row', alignItems: 'center', paddingHorizontal: 12, paddingVertical: 12, backgroundColor: T.white, borderBottomWidth: 1, borderBottomColor: T.border },
  step:    { alignItems: 'center', gap: 3 },
  dot:     { width: 22, height: 22, borderRadius: 11, backgroundColor: T.border, justifyContent: 'center', alignItems: 'center' },
  dotTxt:  { fontSize: 10, fontWeight: '700', color: T.ink3 },
  lbl:     { fontSize: 8.5, color: T.ink3, fontWeight: '600' },
  line:    { flex: 1, height: 2, backgroundColor: T.border, marginBottom: 12, marginHorizontal: 2 },
});

// ── Month calendar with tap-to-select range ─────────────────────
// Built from scratch — confirmed no existing calendar grid component
// anywhere in this codebase (ServiceBookingScreen and this screen's own
// old date picker both just used a flat scrolling list of date chips).
// Tap a start date, then tap an end date; the range between them
// highlights, same interaction pattern as a hotel-booking app.
const WEEKDAY_LABELS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];

function CalendarMonth({
  viewYear, viewMonth, minDate, maxDate, rangeStart, rangeEnd, onDayPress, onNavigate,
}: {
  viewYear: number; viewMonth: number; minDate: Date; maxDate: Date;
  rangeStart: string; rangeEnd: string;
  onDayPress: (dateStr: string) => void;
  onNavigate: (direction: -1 | 1) => void;
}) {
  const firstOfMonth = new Date(viewYear, viewMonth, 1);
  const daysInMonth  = new Date(viewYear, viewMonth + 1, 0).getDate();
  const leadingBlanks = firstOfMonth.getDay();

  const cells: (Date | null)[] = [
    ...Array(leadingBlanks).fill(null),
    ...Array.from({ length: daysInMonth }, (_, i) => new Date(viewYear, viewMonth, i + 1)),
  ];

  const minStr = fmtDate(minDate);
  const maxStr = fmtDate(maxDate);
  const canGoPrev = new Date(viewYear, viewMonth, 0) >= new Date(minDate.getFullYear(), minDate.getMonth(), 1);
  const canGoNext = new Date(viewYear, viewMonth + 1, 1) <= maxDate;

  return (
    <View style={cal.wrap}>
      <View style={cal.header}>
        <TouchableOpacity onPress={() => onNavigate(-1)} disabled={!canGoPrev} style={[cal.navBtn, !canGoPrev && { opacity: 0.3 }]}>
          <Ionicons name="chevron-back" size={18} color={T.ink} />
        </TouchableOpacity>
        <Text style={cal.headerTxt}>{firstOfMonth.toLocaleDateString('en-PH', { month: 'long', year: 'numeric' })}</Text>
        <TouchableOpacity onPress={() => onNavigate(1)} disabled={!canGoNext} style={[cal.navBtn, !canGoNext && { opacity: 0.3 }]}>
          <Ionicons name="chevron-forward" size={18} color={T.ink} />
        </TouchableOpacity>
      </View>

      <View style={cal.weekRow}>
        {WEEKDAY_LABELS.map(d => <Text key={d} style={cal.weekLbl}>{d}</Text>)}
      </View>

      <View style={cal.grid}>
        {cells.map((date, i) => {
          if (!date) return <View key={`b${i}`} style={cal.cell} />;
          const str = fmtDate(date);
          const disabled = str < minStr || str > maxStr;
          const isStart = str === rangeStart;
          const isEnd = str === rangeEnd && rangeEnd !== rangeStart;
          const inRange = !!rangeStart && !!rangeEnd && str > rangeStart && str < rangeEnd;

          return (
            <TouchableOpacity
              key={str}
              style={cal.cell}
              disabled={disabled}
              onPress={() => onDayPress(str)}
              activeOpacity={0.7}
            >
              <View style={[
                cal.dayInner,
                inRange && cal.dayInRange,
                (isStart || isEnd) && cal.dayEndpoint,
                isStart && rangeEnd && rangeEnd !== rangeStart && cal.dayStartShape,
                isEnd && cal.dayEndShape,
              ]}>
                <Text style={[
                  cal.dayTxt,
                  disabled && cal.dayTxtDisabled,
                  (isStart || isEnd) && cal.dayTxtEndpoint,
                ]}>
                  {date.getDate()}
                </Text>
              </View>
            </TouchableOpacity>
          );
        })}
      </View>
    </View>
  );
}

const cal = StyleSheet.create({
  wrap:    { backgroundColor: T.white, borderRadius: 16, padding: 12, borderWidth: 1, borderColor: T.border },
  header:  { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 },
  navBtn:  { width: 32, height: 32, borderRadius: 16, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  headerTxt: { fontSize: 14, fontWeight: '800', color: T.ink },
  weekRow: { flexDirection: 'row', marginBottom: 4 },
  weekLbl: { flex: 1, textAlign: 'center', fontSize: 11, fontWeight: '700', color: T.ink3 },
  grid:    { flexDirection: 'row', flexWrap: 'wrap' },
  cell:    { width: `${100 / 7}%`, aspectRatio: 1, justifyContent: 'center', alignItems: 'center', paddingVertical: 2 },
  dayInner:   { width: '82%', height: '82%', justifyContent: 'center', alignItems: 'center', borderRadius: 999 },
  dayInRange: { backgroundColor: T.coral + '18', borderRadius: 0 },
  dayEndpoint:{ backgroundColor: T.coral },
  // Range endpoints keep a fully rounded look on their own outer edge but
  // flatten the inner edge, so the highlighted band reads as one
  // continuous shape rather than three disconnected pills.
  dayStartShape: { borderTopRightRadius: 0, borderBottomRightRadius: 0 },
  dayEndShape:   { borderTopLeftRadius: 0, borderBottomLeftRadius: 0 },
  dayTxt:        { fontSize: 13, fontWeight: '600', color: T.ink },
  dayTxtDisabled:{ color: T.border },
  dayTxtEndpoint:{ color: T.white, fontWeight: '800' },
});

export default function CustomBookingScreen() {
  const insets = useSafeAreaInsets();
  const [step, setStep] = useState<Step>('dates');
  // Sub-step within 'services' — 'select' is a clean pick-only list
  // (no inline expansion at all), 'datetime' is a separate page for
  // setting up date/time/route on whatever was already chosen, same
  // two-step split service_only itself uses.
  const [servicesSubStep, setServicesSubStep] = useState<'select' | 'datetime'>('select');

  // ── Data ────────────────────────────────────────────────
  const [spots,    setSpots]    = useState<Spot[]>([]);
  const [services, setServices] = useState<Service[]>([]);
  const [guides,   setGuides]   = useState<Guide[]>([]);
  // Admin-configurable per-day itinerary rate — fetched from the
  // backend (see admin's own "Set Custom Tour Daily Rate" button)
  // rather than a hardcoded constant, so the price preview here always
  // reflects the real, current rate. Falls back to the same default
  // the backend itself falls back to if the fetch fails.
  const [itineraryRatePerDay, setItineraryRatePerDay] = useState(ITINERARY_RATE_PER_DAY);
  // Which attractions are closed on which dates across the trip range
  // — date string -> spot id -> reason. Fetched once for the whole
  // range, same pattern as available guides.
  const [blockedByDate, setBlockedByDate] = useState<Record<string, Record<string, string>>>({});
  const [loading,  setLoading]  = useState(true);
  const [loadingGuides, setLoadingGuides] = useState(false);
  const [submitting, setSubmitting] = useState(false);

  // ── Step 1: Date range ───────────────────────────────────
  const [startDate, setStartDate] = useState('');
  const [numDays,   setNumDays]   = useState(1);
  // Tracks whether the NEXT tap on the calendar starts a fresh range
  // (false) or completes the current one as its end date (true) — tap
  // start, then tap end, same interaction as a hotel-booking app.
  const [isSelectingEnd, setIsSelectingEnd] = useState(false);

  const minSelectableDate = useMemo(() => {
    const d = new Date();
    d.setDate(d.getDate() + MIN_LEAD_DAYS);
    return d;
  }, []);
  // 90-day booking horizon — generous enough to plan ahead without an
  // unbounded calendar that scrolls forever.
  const maxSelectableDate = useMemo(() => {
    const d = new Date();
    d.setDate(d.getDate() + 90);
    return d;
  }, []);

  const [viewYear,  setViewYear]  = useState(minSelectableDate.getFullYear());
  const [viewMonth, setViewMonth] = useState(minSelectableDate.getMonth());

  const handleCalendarNavigate = (direction: -1 | 1) => {
    setViewMonth(m => {
      let next = m + direction;
      let y = viewYear;
      if (next < 0) { next = 11; y -= 1; }
      if (next > 11) { next = 0; y += 1; }
      setViewYear(y);
      return next;
    });
  };

  const handleDayPress = (dateStr: string) => {
    if (!isSelectingEnd) {
      // Starting a fresh range.
      setStartDate(dateStr);
      setNumDays(1);
      setIsSelectingEnd(true);
      return;
    }
    if (dateStr <= startDate) {
      // Tapped on or before the current start — restart from here
      // instead, still waiting for the actual end tap.
      setStartDate(dateStr);
      setNumDays(1);
      return;
    }
    const diffDays = Math.round((new Date(dateStr).getTime() - new Date(startDate).getTime()) / 86400000) + 1;
    if (diffDays > MAX_DAYS) {
      Alert.alert('Max 7 days', `A custom tour can span at most ${MAX_DAYS} days. Pick a closer end date.`);
      return;
    }
    setNumDays(diffDays);
    setIsSelectingEnd(false);
  };

  const endDate = useMemo(() => {
    if (!startDate) return '';
    const d = new Date(startDate);
    d.setDate(d.getDate() + numDays - 1);
    return fmtDate(d);
  }, [startDate, numDays]);

  const tripDates = useMemo(() => {
    if (!startDate) return [] as string[];
    const list: string[] = [];
    const cursor = new Date(startDate);
    for (let i = 0; i < numDays; i++) {
      list.push(fmtDate(cursor));
      cursor.setDate(cursor.getDate() + 1);
    }
    return list;
  }, [startDate, numDays]);

  // ── Step 2: Per-day itinerary ────────────────────────────
  // date -> selected spot ids for that day. Rebuilt (dates added/
  // dropped) whenever tripDates changes, e.g. the tourist goes back
  // and adjusts numDays — existing selections for dates still in range
  // are preserved, not wiped.
  const [itinerary, setItinerary] = useState<Record<string, string[]>>({});
  const [activeDayIdx, setActiveDayIdx] = useState(0);

  useEffect(() => {
    setItinerary(prev => {
      const next: Record<string, string[]> = {};
      for (const d of tripDates) next[d] = prev[d] ?? [];
      return next;
    });
    setActiveDayIdx(idx => Math.min(idx, Math.max(0, tripDates.length - 1)));
  }, [tripDates.join(',')]);

  const activeDayDate = tripDates[activeDayIdx] ?? '';
  const activeDaySpotIds = itinerary[activeDayDate] ?? [];

  const everyDayFilled = tripDates.length > 0 && tripDates.every(d => (itinerary[d] ?? []).length >= MIN_SPOTS_PER_DAY);

  // ── Step 3: Guide ─────────────────────────────────────────
  const [selectedGuide, setSelectedGuide] = useState<Guide | null>(null);

  // ── Shared trip fields ────────────────────────────────────
  const [groupSize,    setGroupSize]    = useState(1);
  const [meetingPoint, setMeetingPoint] = useState('');
  const [notes,        setNotes]        = useState('');

  // ── Step 4: Optional services ────────────────────────────
  const [selectedServices, setSelectedServices] = useState<Service[]>([]);
  // Category filter — built dynamically from whatever categories
  // actually exist in the loaded services, same as service_only's own
  // pattern. null = "All".
  const [categoryFilter,   setCategoryFilter]   = useState<string | null>(null);
  // Sub-filter, only shown/meaningful once categoryFilter === 'Transportation'.
  const [vehicleTypeFilter, setVehicleTypeFilter] = useState<string | null>(null);
  // Per-service date fields, keyed by service id — mirrors the shape
  // CustomBookingController::store() actually validates
  // (date / check_in / check_out), not a full route-distance picker,
  // since the backend doesn't yet compute a distance-based transport
  // fare for custom bookings (flat base_fare/price only, see that
  // controller's own comment on this).
  const [serviceDates, setServiceDates] = useState<Record<string, {
    date?: string; time?: string; check_in?: string; check_out?: string;
    route?: { pickup: { lat: number; lng: number }; destination: { lat: number; lng: number }; distanceKm: number; durationMin: number };
  }>>({});
  // Which specific transport service is currently picking a route —
  // null when the modal is closed. Per-service (not one shared
  // picker), since a custom booking can have more than one transport
  // service, each needing its own separate route.
  const [routePickerForServiceId, setRoutePickerForServiceId] = useState<string | null>(null);
  // Lets the "Review Summary" button scroll straight to whichever
  // service card still needs something, rather than just staying
  // disabled with no way to find out which one — same "jump to what's
  // wrong" pattern many form-heavy apps use on a blocked submit.
  const servicesScrollRef = useRef<ScrollView>(null);
  const [serviceCardY, setServiceCardY] = useState<Record<string, number>>({});
  // Whether morning/afternoon are actually free for each transport
  // service's currently-picked date — keyed by service id since more
  // than one transport service can exist in a custom booking, each on
  // its own date. Matches service_only's own periodAvail pattern.
  const [periodAvail, setPeriodAvail] = useState<Record<string, { morning: boolean; afternoon: boolean }>>({});

  // ── Modals ────────────────────────────────────────────────
  const [previewSpot,    setPreviewSpot]    = useState<Spot | null>(null);
  // Fetched on demand via spotsApi.show() the moment previewSpot is set —
  // the list endpoint's Spot shape has nowhere near enough for a real
  // detail view (no images[], hours, contact, amenities, activities).
  const [previewSpotDetail,  setPreviewSpotDetail]  = useState<SpotDetail | null>(null);
  const [previewSpotLoading, setPreviewSpotLoading] = useState(false);
  const [previewService, setPreviewService] = useState<Service | null>(null);
  const [previewGuide,   setPreviewGuide]   = useState<Guide | null>(null);

  useEffect(() => {
    if (!previewSpot) { setPreviewSpotDetail(null); return; }
    let cancelled = false;
    setPreviewSpotLoading(true);
    setPreviewSpotDetail(null);
    (async () => {
      try {
        const res = await spotsApi.show(previewSpot.id);
        const data = res.data?.spot ?? res.data?.data ?? res.data;
        if (!cancelled) setPreviewSpotDetail(data);
      } catch (e) {
        console.warn('Failed to load spot detail', e);
        // Falls back to whatever the list already had — better than an
        // empty modal, even though it'll be missing the richer fields.
        if (!cancelled) setPreviewSpotDetail(previewSpot as SpotDetail);
      } finally {
        if (!cancelled) setPreviewSpotLoading(false);
      }
    })();
    return () => { cancelled = true; };
  }, [previewSpot?.id]);

  const stepIndex = { dates: 0, itinerary: 1, guide: 2, services: 3, summary: 4 }[step];

  const load = useCallback(async () => {
    try {
      const [spotsRes, servicesRes] = await Promise.all([
        spotsApi.list({ per_page: 50 }),
        servicesApi.list({ per_page: 50 }),
      ]);
      setSpots(spotsRes.data?.data ?? []);
      setServices(servicesRes.data?.data ?? []);
    } catch (e) { console.warn('CustomBooking load error', e); }
    finally { setLoading(false); }
  }, []);

  useEffect(() => { load(); }, [load]);

  useEffect(() => {
    bookingApi.getItineraryRate()
      .then(res => { if (res.data?.rate != null) setItineraryRatePerDay(Number(res.data.rate)); })
      .catch(() => { /* keep the fallback constant */ });
  }, []);

  // Fetches guides available across the WHOLE range only once both
  // dates are settled — re-fires if the tourist goes back and changes
  // the range, clearing any previously selected guide since that pick
  // may no longer be valid for the new range.
  useEffect(() => {
    if (!startDate || !endDate) return;
    let cancelled = false;
    setLoadingGuides(true);
    setSelectedGuide(null);
    (async () => {
      try {
        const res = await bookingApi.getAvailableGuidesForCustom(startDate, endDate);
        if (!cancelled) {
          const raw = res.data?.data ?? [];
          // Backend genuinely sends avg_rating: null for a guide with no
          // ratings yet — convert to undefined here, since the shared
          // Guide type (bookingShared.ts, used by GuideDetailModal)
          // only allows number | undefined, not null.
          setGuides(raw.map((g: any) => ({ ...g, avg_rating: g.avg_rating ?? undefined })));
        }
      } catch (e) {
        console.warn('Failed to load available guides', e);
        if (!cancelled) setGuides([]);
      } finally {
        if (!cancelled) setLoadingGuides(false);
      }
    })();
    return () => { cancelled = true; };
  }, [startDate, endDate]);

  // Fetches which attractions are closed on which dates across the
  // whole trip range, once both dates are settled — same "one request
  // for the whole range" pattern as the guide-loading effect above.
  useEffect(() => {
    if (!startDate || !endDate) return;
    let cancelled = false;
    (async () => {
      try {
        const res = await bookingApi.getAttractionBlockedDatesInRange(startDate, endDate);
        if (!cancelled) setBlockedByDate(res.data?.blocked_by_date ?? {});
      } catch (e) {
        console.warn('Failed to load attraction availability', e);
        // Advisory only — a failure here just means nothing shows as
        // blocked client-side; the real, authoritative check still
        // happens server-side at Submit.
        if (!cancelled) setBlockedByDate({});
      }
    })();
    return () => { cancelled = true; };
  }, [startDate, endDate]);

  const isTransportService = (s: Service) => s.category === 'Transportation' || s.base_fare != null || s.price_per_km != null;
  const isAccommodationService = (s: Service) => s.category === 'Accommodation' || s.category_id === ACCOMMODATION_CATEGORY_ID;

  // ── Per-service availability across the trip range ───────────
  // Which dates each service can't be booked on (and, for transport,
  // which half-days) — fetched once the trip dates settle, then used to
  // gray out unavailable services/dates so they can't be picked at all,
  // instead of failing at submit. Guarded on endDate: this runs every
  // render, including before any dates exist.
  const tripExtraDay = useMemo(
    () => (endDate ? fmtDate(new Date(new Date(endDate).getTime() + 86400000)) : ''),
    [endDate],
  );
  const [serviceBlocked, setServiceBlocked] = useState<Record<string, { blocked: string[]; morning_blocked: string[]; afternoon_blocked: string[] }>>({});

  useEffect(() => {
    if (!startDate || !endDate || !tripExtraDay) return;
    let cancelled = false;
    (async () => {
      try {
        const res = await bookingApi.getServiceBlockedDatesInRange(startDate, tripExtraDay);
        if (!cancelled) setServiceBlocked(res.data?.services ?? {});
      } catch (e) {
        console.warn('Failed to load service availability', e);
        // Advisory only — the server still rejects a blocked date at submit.
        if (!cancelled) setServiceBlocked({});
      }
    })();
    return () => { cancelled = true; };
  }, [startDate, endDate]);

  const isSvcDateBlocked = (id: string, date: string) => !!serviceBlocked[id]?.blocked?.includes(date);
  const isSvcHalfBlocked = (id: string, date: string, half: 'morning' | 'afternoon') =>
    !!(half === 'morning' ? serviceBlocked[id]?.morning_blocked : serviceBlocked[id]?.afternoon_blocked)?.includes(date);

  // Keeps the current time if its half-day is free, otherwise falls back
  // to the other half; undefined only if both are booked.
  const pickTransportTime = (id: string, date: string, current?: string): string | undefined => {
    if (current) {
      const half = current < '12:00' ? 'morning' : 'afternoon';
      if (!isSvcHalfBlocked(id, date, half)) return current;
    }
    if (!isSvcHalfBlocked(id, date, 'morning')) return '08:00';
    if (!isSvcHalfBlocked(id, date, 'afternoon')) return '14:00';
    return undefined;
  };

  // The dates a service could ever be booked on within this trip.
  // Accommodation is per NIGHT, so only the trip's own days count;
  // transport can also run on the day after the last day.
  const bookableDatesFor = (svc: Service): string[] =>
    (isTransportService(svc) ? [...tripDates, tripExtraDay] : tripDates).filter(Boolean);

  // True when EVERY bookable date is blocked — nothing to pick from.
  const isServiceUnavailableForTrip = (svc: Service) => {
    const dates = bookableDatesFor(svc);
    return dates.length > 0 && dates.every(d => isSvcDateBlocked(svc.id, d));
  };

  // First-available defaults for a newly selected service, so it never
  // starts on a blocked date. null = nothing bookable.
  const defaultsForService = (svc: Service) => {
    if (isAccommodationService(svc)) {
      const startIdx = tripDates.findIndex(d => !isSvcDateBlocked(svc.id, d));
      if (startIdx === -1) return null;
      // Longest free run from that night; check-out is the day after it.
      let last = startIdx;
      while (last + 1 < tripDates.length && !isSvcDateBlocked(svc.id, tripDates[last + 1])) last++;
      return { check_in: tripDates[startIdx], check_out: last + 1 < tripDates.length ? tripDates[last + 1] : tripExtraDay };
    }
    if (isTransportService(svc)) {
      const d = [...tripDates, tripExtraDay].find(x => x && !isSvcDateBlocked(svc.id, x));
      if (!d) return null;
      return { date: d, time: pickTransportTime(svc.id, d, '08:00') };
    }
    const d = tripDates.find(x => !isSvcDateBlocked(svc.id, x));
    return d ? { date: d } : null;
  };

  // Fetches whether morning/afternoon are actually free for each
  // selected transport service's own currently-picked date — lets the
  // time chips within a blocked half be disabled proactively, same
  // reasoning service_only's own periodAvail effect documents for
  // itself. Keyed per-service since more than one transport service
  // can exist here, each on its own date.
  const transportServiceDateKey = selectedServices
    .filter(isTransportService)
    .map(s => `${s.id}:${serviceDates[s.id]?.date ?? ''}`)
    .join(',');
  useEffect(() => {
    const transportServicesWithDate = selectedServices.filter(s => isTransportService(s) && serviceDates[s.id]?.date);
    if (transportServicesWithDate.length === 0) return;
    let cancelled = false;
    (async () => {
      const results: Record<string, { morning: boolean; afternoon: boolean }> = {};
      await Promise.all(transportServicesWithDate.map(async svc => {
        try {
          const res = await bookingApi.checkServicePeriodAvailability({
            service_ids: [svc.id],
            booking_date: serviceDates[svc.id]!.date,
          });
          results[svc.id] = {
            morning: res.data?.morning_available ?? true,
            afternoon: res.data?.afternoon_available ?? true,
          };
        } catch {
          // Advisory only — a failure here just means no proactive
          // disabling shows; the real, authoritative check still
          // happens server-side at Submit.
          results[svc.id] = { morning: true, afternoon: true };
        }
      }));
      if (!cancelled) setPeriodAvail(prev => ({ ...prev, ...results }));
    })();
    return () => { cancelled = true; };
  }, [transportServiceDateKey]);

  const toggleSpotForActiveDay = (spot: Spot) => {
    setItinerary(prev => {
      const current = prev[activeDayDate] ?? [];
      const already = current.includes(spot.id);
      if (already) {
        return { ...prev, [activeDayDate]: current.filter(id => id !== spot.id) };
      }
      if (current.length >= MAX_SPOTS_PER_DAY) {
        Alert.alert('Max 3 per day', 'You can select up to 3 attractions for this day.');
        return prev;
      }
      return { ...prev, [activeDayDate]: [...current, spot.id] };
    });
  };

  // Matches service_only's own rule — at most one transportation
  // service and one accommodation service at a time, since each would
  // otherwise need its own separate handling (a second stay, a second
  // route) that isn't supported. Catches it here, at the point of
  // selection, with a Replace confirmation, rather than letting the
  // tourist pick both and only finding out later.
  const toggleService = (svc: Service) => {
    const alreadySelected = selectedServices.find(s => s.id === svc.id);
    if (alreadySelected) {
      setSelectedServices(prev => prev.filter(s => s.id !== svc.id));
      setServiceDates(sd => { const next = { ...sd }; delete next[svc.id]; return next; });
      return;
    }

    const isTransport = isTransportService(svc);
    const isAccommodation = isAccommodationService(svc);

    // Can't pick a service that's unavailable on every date of the trip.
    const defaults = defaultsForService(svc);
    if (!defaults) {
      Alert.alert('Not available', `${svc.name} isn't available on any of your trip dates.`);
      return;
    }

    const conflicting = isTransport
      ? selectedServices.find(isTransportService)
      : isAccommodation
        ? selectedServices.find(isAccommodationService)
        : undefined;

    const addService = (replacingId?: string) => {
      setSelectedServices(prev => replacingId ? [...prev.filter(s => s.id !== replacingId), svc] : [...prev, svc]);
      // Auto-filled with a reasonable default from the trip's own
      // fixed date range — the tourist can still adjust each service's
      // own date/time manually below, this is just a starting point so
      // an unselected field isn't the very first thing they see.
      setServiceDates(sd => {
        const next = { ...sd };
        if (replacingId) delete next[replacingId];
        next[svc.id] = defaults;
        return next;
      });
    };

    if (conflicting) {
      Alert.alert(
        isTransport ? 'Only One Ride at a Time' : 'Only One Stay at a Time',
        `You can only add ${isTransport ? 'one transportation service' : 'one accommodation'} per trip. Replace "${conflicting.name}" with "${svc.name}"?`,
        [
          { text: 'Cancel', style: 'cancel' },
          { text: 'Replace', onPress: () => addService(conflicting.id) },
        ]
      );
      return;
    }

    addService();
  };

  // ── Pricing — matches CustomBookingController::store() exactly ──
  // FIX: same bug service_only's own computeTotal() already found and
  // fixed - Laravel's decimal cast returns numeric fields as strings
  // (e.g. "50.00"), and string + number arithmetic in JS doesn't
  // reliably add, silently producing "₱NaN" in the summary. Explicit
  // Number() conversion on every field that could come back as a string.
  // No separate guide_rate x hours charge — guide_rate is specifically
  // Package's own overtime rate, not a general fee; the guide's
  // compensation for a custom tour comes entirely from the itinerary
  // rate below, which covers both their time and the attraction-
  // visiting service as one flat daily charge.
  const itineraryTotal = () => itineraryRatePerDay * numDays;
  const servicesTotal = () => selectedServices.reduce((sum, s) => {
    const d = serviceDates[s.id] ?? {};
    if (isTransportService(s)) {
      // Same formula service_only uses — 0 until a route is actually
      // picked, since there's genuinely no fare to charge before then.
      if (!d.route) return sum;
      return sum + Number(s.base_fare ?? 0) + Number(s.price_per_km ?? 0) * d.route.distanceKm;
    }
    if (isAccommodationService(s)) {
      // FIX: same bug already found and fixed on the backend — this
      // was using a flat, un-multiplied price regardless of how many
      // nights the stay actually was.
      const nights = (d.check_in && d.check_out)
        ? Math.max(1, Math.round((new Date(d.check_out).getTime() - new Date(d.check_in).getTime()) / 86400000))
        : 1;
      return sum + Number(s.price ?? 0) * nights;
    }
    return sum + Number(s.price ?? 0);
  }, 0);
  const computeTotal = () => itineraryTotal() + servicesTotal();
  // Rounded to CENTAVOS, matching the server (round(total x 20%, 2)). It used to
  // round to whole pesos, so a small total's downpayment (say ₱0.40) showed as ₱0.
  const downpayment  = () => Math.round(computeTotal() * DOWNPAYMENT_RATE * 100) / 100;
  // Estimate only — the real, exact fee is authoritatively computed by
  // the backend at actual payment time (once the guide accepts), using
  // whatever the live PayMongo QR Ph rate is then. Shown here purely
  // so the tourist isn't surprised later by a slightly higher charge
  // than the raw 20% figure alone would suggest. Matches
  // service_only's own identical estimate exactly.
  const QRPH_FEE_RATE_ESTIMATE = 0.015;
  const estimatedServiceFee = () => Math.round((downpayment() / (1 - QRPH_FEE_RATE_ESTIMATE) - downpayment()) * 100) / 100;
  const estimatedTotalCharge = () => Math.round((downpayment() + estimatedServiceFee()) * 100) / 100;

  const handleSubmit = async () => {
    if (!selectedGuide || !everyDayFilled) return;
    setSubmitting(true);
    try {
      const days: DayEntry[] = tripDates.map(d => ({ date: d, spot_ids: itinerary[d] ?? [] }));
      await bookingApi.createCustom({
        tour_guide_id: selectedGuide.id,
        booking_date:  startDate,
        end_date:      endDate,
        days,
        group_size:    groupSize,
        meeting_point: meetingPoint || null,
        notes:         notes || null,
        services: selectedServices.map(s => {
          const d = serviceDates[s.id] ?? {};
          if (isAccommodationService(s)) {
            return { service_id: s.id, check_in: d.check_in, check_out: d.check_out };
          }
          if (isTransportService(s)) {
            return {
              service_id: s.id,
              date: d.date,
              time: d.time,
              distance_km: d.route?.distanceKm,
              meeting_point: d.route ? JSON.stringify({
                pickup: d.route.pickup,
                destination: d.route.destination,
                distance_km: d.route.distanceKm,
                duration_min: d.route.durationMin,
              }) : undefined,
            };
          }
          return { service_id: s.id, date: d.date };
        }),
      });
      router.replace('/(tourist)/bookings/BookingSuccessScreen' as any);
    } catch (e: any) {
      // Dev aid: the tourist only ever sees the safe message below, but
      // the real status/response is printed to the Metro console so a
      // failure like a 500 can be diagnosed without digging through
      // server logs.
      console.warn('Custom booking submit failed →', e?.response?.status, JSON.stringify(e?.response?.data ?? e?.message));
      const rawMessage = e?.response?.data?.message ?? '';
      const looksLikeRawError = /SQLSTATE|Illuminate\\|Symfony\\/.test(rawMessage);
      Alert.alert(
        'Booking Failed',
        (rawMessage && !looksLikeRawError) ? rawMessage : 'Something went wrong while submitting. Please check your entries and try again.'
      );
    } finally { setSubmitting(false); }
  };

  // ── Step 1: Dates ─────────────────────────────────────────
  const renderDates = () => (
    <ScrollView contentContainerStyle={[s2.list, { gap: 16 }]} showsVerticalScrollIndicator={false}>
      <View style={s2.infoBox}>
        <Ionicons name="information-circle-outline" size={16} color={T.teal} />
        <Text style={s2.infoTxt}>Pick a start date and how many days your trip will run — up to {MAX_DAYS} days.</Text>
      </View>

      <Text style={s2.fieldLabel}>Select Your Trip Dates <Text style={{ color: T.coral }}>*</Text></Text>
      <Text style={s2.fieldSub}>
        {!isSelectingEnd
          ? `Tap a start date — must be at least ${MIN_LEAD_DAYS} days ahead`
          : 'Now tap an end date (up to 7 days from start)'}
      </Text>
      <CalendarMonth
        viewYear={viewYear}
        viewMonth={viewMonth}
        minDate={minSelectableDate}
        maxDate={maxSelectableDate}
        rangeStart={startDate}
        rangeEnd={endDate}
        onDayPress={handleDayPress}
        onNavigate={handleCalendarNavigate}
      />

      {startDate && (
        <View style={s2.selectedBox}>
          <Text style={s2.selectedBoxTitle}>Your Trip</Text>
          <Text style={s2.selectedBoxItem}>
            {displayDate(startDate)}{numDays > 1 ? ` → ${displayDate(endDate)}` : ''} · {numDays} day{numDays !== 1 ? 's' : ''}
          </Text>
        </View>
      )}

      <Text style={s2.fieldLabel}>Group Size</Text>
      <View style={s2.counterRow}>
        <TouchableOpacity style={s2.counterBtn} onPress={() => setGroupSize(v => Math.max(1, v - 1))}>
          <Ionicons name="remove" size={20} color={T.coral} />
        </TouchableOpacity>
        <Text style={s2.counterVal}>{groupSize}</Text>
        <TouchableOpacity style={s2.counterBtn} onPress={() => setGroupSize(v => v + 1)}>
          <Ionicons name="add" size={20} color={T.coral} />
        </TouchableOpacity>
        <Text style={s2.counterUnit}>persons</Text>
      </View>

      <Text style={s2.fieldLabel}>Meeting Point (Optional)</Text>
      <TextInput
        style={s2.textInput}
        value={meetingPoint}
        onChangeText={setMeetingPoint}
        placeholder="e.g. Opol Municipal Hall entrance"
        placeholderTextColor={T.ink3}
      />

      <Text style={s2.fieldLabel}>Notes (Optional)</Text>
      <TextInput
        style={[s2.textInput, { minHeight: 72, textAlignVertical: 'top' }]}
        value={notes}
        onChangeText={setNotes}
        placeholder="Any special requests or notes…"
        placeholderTextColor={T.ink3}
        multiline
      />

      <TouchableOpacity
        style={[s2.nextBtn, !startDate && { opacity: 0.5 }]}
        disabled={!startDate}
        onPress={() => setStep('itinerary')}
      >
        <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
          <Text style={s2.nextBtnTxt}>Build Itinerary</Text>
          <Ionicons name="arrow-forward" size={18} color={T.white} />
        </LinearGradient>
      </TouchableOpacity>
    </ScrollView>
  );

  // ── Step 2: Per-day itinerary ─────────────────────────────
  const renderItinerary = () => (
    <ScrollView style={{ flex: 1 }} contentContainerStyle={s2.list} showsVerticalScrollIndicator={false}>
      <ScrollView
        horizontal
        showsHorizontalScrollIndicator={false}
        style={[s2.dayTabsWrap, { marginHorizontal: -16, marginTop: -16 }]}
        contentContainerStyle={[s2.dayTabsContent, { paddingHorizontal: 16 }]}
      >
        {tripDates.map((d, i) => {
          const filled = (itinerary[d] ?? []).length >= MIN_SPOTS_PER_DAY;
          const active = i === activeDayIdx;
          return (
            <TouchableOpacity
              key={d}
              style={[s2.dayTab, active && s2.dayTabActive]}
              onPress={() => setActiveDayIdx(i)}
              activeOpacity={0.85}
            >
              <Text style={[s2.dayTabTxt, active && { color: T.white }]}>Day {i + 1}</Text>
              <Text style={[s2.dayTabDate, active && { color: 'rgba(255,255,255,0.8)' }]}>
                {new Date(d).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' })}
              </Text>
              {filled && (
                <Ionicons name="checkmark-circle" size={13} color={active ? T.white : T.success} style={{ marginTop: 2 }} />
              )}
            </TouchableOpacity>
          );
        })}
      </ScrollView>

      <View style={[s2.infoBox, { marginTop: 14 }]}>
        <Ionicons name="information-circle-outline" size={16} color={T.teal} />
        <Text style={s2.infoTxt}>Select 1 to 3 attractions for Day {activeDayIdx + 1}</Text>
        <Text style={s2.infoCount}>{activeDaySpotIds.length}/{MAX_SPOTS_PER_DAY}</Text>
      </View>

      {spots.map(item => {
        const selected = activeDaySpotIds.includes(item.id);
        const blockReason = blockedByDate[activeDayDate]?.[item.id];
        const isBlocked = !!blockReason;
        return (
          <TouchableOpacity
            key={item.id}
            style={[s2.spotCard, selected && s2.spotCardActive, isBlocked && s2.spotCardBlocked]}
            onPress={() => { if (!isBlocked) toggleSpotForActiveDay(item); }}
            activeOpacity={isBlocked ? 1 : 0.85}
            disabled={isBlocked}
          >
            {item.image_url
              ? <Image source={{ uri: item.image_url }} style={[s2.spotImg, isBlocked && { opacity: 0.5 }]} contentFit="cover" cachePolicy="memory-disk" recyclingKey={item.id} />
              : <View style={[s2.spotImg, s2.spotImgPlaceholder]}><Text style={{ fontSize: 28 }}>🏖️</Text></View>
            }
            <View style={s2.spotBody}>
              <Text style={[s2.spotName, selected && { color: T.teal }, isBlocked && { color: T.ink3 }]} numberOfLines={1}>{item.name}</Text>
              {isBlocked ? (
                <Text style={s2.spotBlockedTxt} numberOfLines={2}>Closed this day: {blockReason}</Text>
              ) : (
                <>
                  {item.barangay && (
                    <View style={s2.spotMeta}>
                      <Ionicons name="location-outline" size={11} color={T.ink3} />
                      <Text style={s2.spotMetaTxt}>{item.barangay}</Text>
                    </View>
                  )}
                  {Number(item.average_rating) > 0 && (
                    <View style={s2.spotMeta}>
                      <Ionicons name="star" size={11} color="#fbbf24" />
                      <Text style={s2.spotMetaTxt}>{Number(item.average_rating).toFixed(1)}</Text>
                    </View>
                  )}
                </>
              )}
            </View>
            <View style={s2.spotRight}>
              <TouchableOpacity style={s2.detailBtn} onPress={(e) => { e.stopPropagation(); setPreviewSpot(item); }}>
                <Ionicons name="eye-outline" size={14} color={T.ink3} />
              </TouchableOpacity>
              {!isBlocked && (
                <View style={[s2.check, selected && s2.checkActive]}>
                  {selected && <Ionicons name="checkmark" size={14} color={T.white} />}
                </View>
              )}
            </View>
          </TouchableOpacity>
        );
      })}

      <View style={{ gap: 10, marginTop: 8 }}>
        {(() => {
          const currentDayFilled = activeDaySpotIds.length >= MIN_SPOTS_PER_DAY;
          const isLastDay = activeDayIdx === tripDates.length - 1;

          if (!currentDayFilled) {
            // Clear, specific reason why nothing is tappable yet —
            // rather than a single global button silently greyed
            // out with no context on what to actually do.
            return (
              <View style={s2.dayHintBox}>
                <Ionicons name="information-circle-outline" size={15} color="#b45309" />
                <Text style={s2.dayHintTxt}>Select at least 1 attraction for Day {activeDayIdx + 1} to continue.</Text>
              </View>
            );
          }

          if (!isLastDay) {
            // Confirms THIS day and auto-advances to the next
            // unfilled one — the tourist tapping the day tabs
            // themselves is still always free (unchanged), this
            // button is just a guided shortcut through them.
            return (
              <TouchableOpacity
                style={s2.nextBtn}
                onPress={() => {
                  const nextUnfilled = tripDates.findIndex((d, i) => i > activeDayIdx && (itinerary[d] ?? []).length < MIN_SPOTS_PER_DAY);
                  setActiveDayIdx(nextUnfilled !== -1 ? nextUnfilled : activeDayIdx + 1);
                }}
              >
                <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                  <Text style={s2.nextBtnTxt}>Confirm Day {activeDayIdx + 1}, Continue</Text>
                  <Ionicons name="arrow-forward" size={18} color={T.white} />
                </LinearGradient>
              </TouchableOpacity>
            );
          }

          return (
            <TouchableOpacity
              style={[s2.nextBtn, !everyDayFilled && { opacity: 0.5 }]}
              disabled={!everyDayFilled}
              onPress={() => setStep('guide')}
            >
              <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                <Text style={s2.nextBtnTxt}>Choose Guide</Text>
                <Ionicons name="arrow-forward" size={18} color={T.white} />
              </LinearGradient>
            </TouchableOpacity>
          );
        })()}
      </View>
    </ScrollView>
  );

  // ── Step 3: Guide ─────────────────────────────────────────
  const renderGuide = () => (
    <FlatList
      data={guides}
      keyExtractor={g => g.id}
      contentContainerStyle={s2.list}
      showsVerticalScrollIndicator={false}
      initialNumToRender={8}
      maxToRenderPerBatch={8}
      windowSize={7}
      removeClippedSubviews
      ListHeaderComponent={
        <View style={s2.selectedBox}>
          <Text style={s2.selectedBoxTitle}>
            📅 {displayDate(startDate)}{numDays > 1 ? ` → ${displayDate(endDate)}` : ''} · {numDays} day{numDays !== 1 ? 's' : ''} · {groupSize} pax
          </Text>
          <Text style={[s2.selectedBoxItem, { marginTop: 4 }]}>Only guides free for every day of the trip are shown below.</Text>
        </View>
      }
      ListEmptyComponent={
        loadingGuides ? (
          <View style={{ paddingTop: 40 }}><ActivityIndicator size="large" color={T.coral} /></View>
        ) : (
          <View style={s2.empty}>
            <Text style={{ fontSize: 40 }}>🧭</Text>
            <Text style={s2.emptyTitle}>No guides available</Text>
            <Text style={s2.emptySub}>Try a shorter trip or a different start date</Text>
          </View>
        )
      }
      renderItem={({ item: g }) => (
        <TouchableOpacity
          style={[s2.guideCard, selectedGuide?.id === g.id && s2.guideCardActive]}
          onPress={() => setSelectedGuide(g)}
          activeOpacity={0.85}
        >
          <View style={s2.guideAvatar}>
            {storageUrl(g.avatar_url)
              ? <Image source={{ uri: storageUrl(g.avatar_url)! }} style={{ width: 54, height: 54, borderRadius: 27 }} contentFit="cover" cachePolicy="memory-disk" recyclingKey={g.id} />
              : <Text style={s2.guideInitials}>{g.full_name.split(' ').map((n: string) => n[0]).slice(0, 2).join('').toUpperCase()}</Text>
            }
          </View>
          <View style={{ flex: 1 }}>
            <Text style={s2.guideName}>{g.full_name}</Text>
            {g.avg_rating ? (
              <View style={s2.guideRating}>
                <Ionicons name="star" size={11} color="#fbbf24" />
                <Text style={s2.guideRatingTxt}>{Number(g.avg_rating).toFixed(1)} · {g.total_tours} tours</Text>
              </View>
            ) : null}
          </View>
          <View style={s2.guideBtns}>
            <TouchableOpacity
              style={s2.detailBtn}
              onPress={(e) => { e.stopPropagation(); setPreviewGuide(g); }}
            >
              <Ionicons name="eye-outline" size={14} color={T.ink3} />
            </TouchableOpacity>
            <View style={[s2.selectBtn, selectedGuide?.id === g.id && s2.selectBtnActive]}>
              <Text style={[s2.selectBtnTxt, selectedGuide?.id === g.id && { color: T.white }]}>
                {selectedGuide?.id === g.id ? '✓' : 'Pick'}
              </Text>
            </View>
          </View>
        </TouchableOpacity>
      )}
      ListFooterComponent={
        selectedGuide ? (
          <TouchableOpacity style={s2.nextBtn} onPress={() => setStep('services')}>
            <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
              <Text style={s2.nextBtnTxt}>Add Services</Text>
              <Ionicons name="arrow-forward" size={18} color={T.white} />
            </LinearGradient>
          </TouchableOpacity>
        ) : null
      }
    />
  );

  // ── Step 4: Optional services ─────────────────────────────
  // Distinct categories actually present in the loaded services, in
  // the order first seen — matches service_only's own pattern.
  const categories = useMemo(
    () => Array.from(new Set(services.map(s => s.category).filter((c): c is string => !!c))),
    [services],
  );
  const vehicleTypesAvailable = useMemo(
    () => Object.keys(VEHICLE_TYPE_LABELS).filter(vt =>
      services.some(s => s.category === 'Transportation' && s.vehicle_type === vt)
    ),
    [services],
  );
  const filteredServices = useMemo(() => services.filter(s => {
    if (categoryFilter && s.category !== categoryFilter) return false;
    if (categoryFilter === 'Transportation' && vehicleTypeFilter && s.vehicle_type !== vehicleTypeFilter) return false;
    return true;
  }), [services, categoryFilter, vehicleTypeFilter]);
  const selectedServiceIds = useMemo(() => new Set(selectedServices.map(s => s.id)), [selectedServices]);

  // ── Step 4a: Services — pick which ones (clean list, no expansion) ──
  const renderServicesSelect = () => (
    <FlatList
      data={filteredServices}
      keyExtractor={s => s.id}
      contentContainerStyle={s2.list}
      showsVerticalScrollIndicator={false}
      initialNumToRender={8}
      maxToRenderPerBatch={8}
      windowSize={7}
      removeClippedSubviews
      ListHeaderComponent={
        <View>
          {categories.length > 0 && (
            <ScrollView horizontal showsHorizontalScrollIndicator={false} style={s2.filterRow} contentContainerStyle={{ gap: 8 }}>
              <TouchableOpacity
                style={[s2.filterChip, categoryFilter === null && s2.filterChipActive]}
                onPress={() => { setCategoryFilter(null); setVehicleTypeFilter(null); }}
              >
                <Text style={[s2.filterChipTxt, categoryFilter === null && s2.filterChipTxtActive]}>All</Text>
              </TouchableOpacity>
              {categories.map(cat => (
                <TouchableOpacity
                  key={cat}
                  style={[s2.filterChip, categoryFilter === cat && s2.filterChipActive]}
                  onPress={() => { setCategoryFilter(cat); if (cat !== 'Transportation') setVehicleTypeFilter(null); }}
                >
                  <Text style={[s2.filterChipTxt, categoryFilter === cat && s2.filterChipTxtActive]}>{cat}</Text>
                </TouchableOpacity>
              ))}
            </ScrollView>
          )}
          {categoryFilter === 'Transportation' && vehicleTypesAvailable.length > 0 && (
            <ScrollView horizontal showsHorizontalScrollIndicator={false} style={[s2.filterRow, { marginTop: -4 }]} contentContainerStyle={{ gap: 8 }}>
              <TouchableOpacity
                style={[s2.filterChipSub, vehicleTypeFilter === null && s2.filterChipSubActive]}
                onPress={() => setVehicleTypeFilter(null)}
              >
                <Text style={[s2.filterChipSubTxt, vehicleTypeFilter === null && s2.filterChipSubTxtActive]}>All</Text>
              </TouchableOpacity>
              {vehicleTypesAvailable.map(vt => (
                <TouchableOpacity
                  key={vt}
                  style={[s2.filterChipSub, vehicleTypeFilter === vt && s2.filterChipSubActive]}
                  onPress={() => setVehicleTypeFilter(vt)}
                >
                  <Text style={[s2.filterChipSubTxt, vehicleTypeFilter === vt && s2.filterChipSubTxtActive]}>{VEHICLE_TYPE_LABELS[vt]}</Text>
                </TouchableOpacity>
              ))}
            </ScrollView>
          )}
          {selectedServices.length > 0 && (
            <View style={s2.infoBox}>
              <Ionicons name="information-circle-outline" size={16} color={T.teal} />
              <Text style={s2.infoTxt}>Select one or more services</Text>
              <Text style={s2.infoCount}>{selectedServices.length} selected</Text>
            </View>
          )}
        </View>
      }
      ListEmptyComponent={
        <View style={s2.empty}>
          <Text style={{ fontSize: 40 }}>🛠️</Text>
          <Text style={s2.emptyTitle}>No services available</Text>
        </View>
      }
      renderItem={({ item: svc }) => {
        const isSelected = selectedServiceIds.has(svc.id);
        const unavailable = isServiceUnavailableForTrip(svc);
        return (
          <TouchableOpacity
            style={[s2.svcCard, isSelected && s2.svcCardActive, unavailable && s2.svcCardBlocked]}
            onPress={() => { if (!unavailable) toggleService(svc); }}
            disabled={unavailable}
            activeOpacity={unavailable ? 1 : 0.85}
          >
            {svc.image_url
              ? <Image source={{ uri: svc.image_url }} style={s2.svcImg} contentFit="cover" cachePolicy="memory-disk" recyclingKey={svc.id} />
              : <View style={[s2.svcImg, s2.svcImgPlaceholder]}><Text style={{ fontSize: 26 }}>🛠️</Text></View>
            }
            <View style={s2.svcBody}>
              <Text style={[s2.svcName, isSelected && { color: T.teal }, unavailable && { color: T.ink3 }]} numberOfLines={1}>{svc.name}</Text>
              {unavailable && <Text style={s2.svcUnavailBadge}>Unavailable for your dates</Text>}
              {svc.provider_name && <Text style={s2.svcProvider}>By {svc.provider_name}</Text>}
              {svc.average_rating != null && (
                <View style={s2.svcMeta}>
                  <Ionicons name="star" size={11} color="#fbbf24" />
                  <Text style={s2.svcMetaTxt}>{svc.average_rating.toFixed(1)} ({svc.review_count})</Text>
                </View>
              )}
              <Text style={s2.svcPrice}>
                {isTransportService(svc)
                  ? `${formatPeso(Number(svc.base_fare ?? 0))} base + ${formatPeso(Number(svc.price_per_km ?? 0))}/km`
                  : `${formatPeso(Number(svc.price ?? 0))}${svc.unit ? ` / ${svc.unit}` : ''}`
                }
              </Text>
            </View>
            <View style={s2.svcRight}>
              <TouchableOpacity style={s2.detailBtn} onPress={(e) => { e.stopPropagation(); setPreviewService(svc); }}>
                <Ionicons name="eye-outline" size={14} color={T.ink3} />
              </TouchableOpacity>
              <View style={[s2.check, isSelected && s2.checkActive]}>
                {isSelected && <Ionicons name="checkmark" size={14} color={T.white} />}
              </View>
            </View>
          </TouchableOpacity>
        );
      }}
      ListFooterComponent={
        <TouchableOpacity
          style={[s2.nextBtn, { marginTop: 8 }]}
          onPress={() => selectedServices.length > 0 ? setServicesSubStep('datetime') : setStep('summary')}
        >
          <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
            <Text style={s2.nextBtnTxt}>
              {selectedServices.length > 0 ? `Continue with ${selectedServices.length} service(s)` : 'Skip, review summary'}
            </Text>
            <Ionicons name="arrow-forward" size={18} color={T.white} />
          </LinearGradient>
        </TouchableOpacity>
      }
    />
  );

  // ── Step 4b: Services — Date & Time — a separate page, not inline.
  // Shows the trip's own already-made selections at top (so nothing
  // feels lost while setting up services), then the selected services
  // themselves, then dedicated date/time/route setup for each one.
  // Mirrors ServiceBookingScreen's own renderDateTime() structure.
  const renderServicesDateTime = () => (
    <ScrollView ref={servicesScrollRef} contentContainerStyle={[s2.list, { gap: 14 }]} showsVerticalScrollIndicator={false}>
      {/* Your Trip — the itinerary/guide selections already made. */}
      <View style={s2.selectedBox}>
        <Text style={s2.selectedBoxTitle}>📅 Your Trip</Text>
        <Text style={s2.selectedBoxItem}>
          {displayDate(startDate)}{numDays > 1 ? ` → ${displayDate(endDate)}` : ''} · {numDays} day{numDays !== 1 ? 's' : ''} · {groupSize} pax
        </Text>
        {selectedGuide && (
          <Text style={s2.selectedBoxItem}>🧭 Guide: {selectedGuide.full_name}</Text>
        )}
        {tripDates.map((d, i) => (
          <Text key={d} style={[s2.selectedBoxItem, { marginTop: 2 }]}>
            Day {i + 1}: {(itinerary[d] ?? []).map(spotId => spots.find(s => s.id === spotId)?.name ?? 'Attraction').join(', ')}
          </Text>
        ))}
      </View>

      {/* Selected Services — what was just chosen on the previous page. */}
      <View style={[s2.selectedBox, { borderLeftColor: T.coral }]}>
        <Text style={[s2.selectedBoxTitle, { color: T.coral }]}>🛠️ Selected Services ({selectedServices.length})</Text>
        {selectedServices.map(sv => {
          const d = serviceDates[sv.id] ?? {};
          return (
            <Text key={sv.id} style={s2.selectedBoxItem}>
              {sv.name} — {isTransportService(sv)
                ? (d.route ? formatPeso(Number(sv.base_fare ?? 0) + Number(sv.price_per_km ?? 0) * d.route.distanceKm) : 'Pick a route below')
                : formatPeso(Number(sv.price ?? 0))
              }
            </Text>
          );
        })}
      </View>

      <TouchableOpacity onPress={() => setServicesSubStep('select')} style={{ alignSelf: 'flex-start' }}>
        <Text style={{ fontSize: 12.5, fontWeight: '700', color: T.coral }}>← Change selected services</Text>
      </TouchableOpacity>

      {selectedServices.map(svc => {
        const isAccommodation = isAccommodationService(svc);
        const isTransport = isTransportService(svc);
        const dateInfo = serviceDates[svc.id] ?? {};
        // Both transport and accommodation can extend one day past the
        // trip's own end date — transport for a departure ride the
        // morning after the last itinerary day, accommodation for
        // check-out the morning after the last night's stay (a 3-day
        // trip needs 3 nights, so check-out must be able to land on
        // day 4, not capped at day 3 which would only cover 2 nights).
        const extraDay = fmtDate(new Date(new Date(endDate).getTime() + 86400000));
        const pickableDates = (isTransport || isAccommodation) ? [...tripDates, extraDay] : tripDates;

        return (
          <View
            key={svc.id}
            style={s2.svcDateCard}
            onLayout={(e) => {
              const y = e.nativeEvent.layout.y;
              setServiceCardY(prev => ({ ...prev, [svc.id]: y }));
            }}
          >
            <Text style={s2.svcDateCardTitle}>{svc.name}</Text>

            {isAccommodation ? (
              <>
                <Text style={s2.fieldSub}>Check-in / Check-out — check-out can be the day after your last day</Text>
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10, marginTop: 4 }}>
                  {pickableDates.map(d => {
                    const pickedIn = dateInfo.check_in === d;
                    const pickedOut = dateInfo.check_out === d;
                    const picked = pickedIn || pickedOut;
                    const inRange = !!dateInfo.check_in && !!dateInfo.check_out && d > dateInfo.check_in && d < dateInfo.check_out;
                    const dateObj = new Date(d);
                    // Is the next tap starting/restarting a stay, or choosing its check-out?
                    const waitingForOut = !!dateInfo.check_in && !dateInfo.check_out;
                    const isStartTap = !waitingForOut || d <= dateInfo.check_in!;
                    // A stay occupies every NIGHT from check-in up to (not including)
                    // check-out, so only those nights need to be free.
                    const nightsFree = (from: string, to: string) => {
                      let c = new Date(from);
                      const end = new Date(to);
                      while (c < end) {
                        if (isSvcDateBlocked(svc.id, fmtDate(c))) return false;
                        c = new Date(c.getTime() + 86400000);
                      }
                      return true;
                    };
                    const unavailable = isStartTap
                      ? (d === tripExtraDay || isSvcDateBlocked(svc.id, d))   // can't start a stay on a taken night, or on the day after the trip
                      : !nightsFree(dateInfo.check_in!, d);                  // can't check out past a taken night
                    const showNA = unavailable && !picked && (isSvcDateBlocked(svc.id, d) || !isStartTap);
                    return (
                      <TouchableOpacity
                        key={d}
                        style={[
                          s2.miniDateChip,
                          { position: 'relative' },
                          inRange && s2.miniDateChipInRange,
                          picked && s2.miniDateChipActive,
                          unavailable && !picked && s2.miniDateChipBlocked,
                        ]}
                        disabled={unavailable && !picked}
                        onPress={() => {
                          if (isStartTap) {
                            if (unavailable) return;
                            setServiceDates(prev => ({ ...prev, [svc.id]: { ...prev[svc.id], check_in: d, check_out: undefined } }));
                            return;
                          }
                          if (unavailable) {
                            Alert.alert('Not available', `${svc.name} is already booked on one of the nights before ${displayDate(d)}. Pick an earlier check-out date.`);
                            return;
                          }
                          setServiceDates(prev => ({ ...prev, [svc.id]: { ...prev[svc.id], check_out: d } }));
                        }}
                      >
                        {picked && (
                          <View style={s2.miniDateBadge}>
                            <Text style={s2.miniDateBadgeTxt}>{pickedIn ? 'IN' : 'OUT'}</Text>
                          </View>
                        )}
                        {showNA && (
                          <View style={[s2.miniDateBadge, s2.miniDateBadgeBlocked]}>
                            <Text style={s2.miniDateBadgeTxt}>N/A</Text>
                          </View>
                        )}
                        <Text style={[s2.miniDateChipTxt, picked && { color: T.white }, unavailable && !picked && s2.miniDateChipTxtBlocked]}>
                          {dateObj.getDate()}
                        </Text>
                      </TouchableOpacity>
                    );
                  })}
                </View>
                {pickableDates.some(d => isSvcDateBlocked(svc.id, d)) && (
                  <Text style={s2.fieldSub}>Grayed dates (N/A) are already booked. A grayed date can still be your check-out day if the nights before it are free.</Text>
                )}
                {dateInfo.check_in && (
                  <Text style={s2.fieldSub}>
                    {displayDate(dateInfo.check_in)}{dateInfo.check_out ? ` → ${displayDate(dateInfo.check_out)}` : ' (tap another date for check-out)'}
                  </Text>
                )}
              </>
            ) : (
              <>
                <Text style={s2.fieldSub}>Date {isTransport ? '(can be on or after your last day too)' : ''}</Text>
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                  {pickableDates.map(d => {
                    const picked = dateInfo.date === d;
                    const blocked = isSvcDateBlocked(svc.id, d);
                    return (
                      <TouchableOpacity
                        key={d}
                        style={[s2.miniDateChip, { position: 'relative' }, picked && s2.miniDateChipActive, blocked && s2.miniDateChipBlocked]}
                        disabled={blocked}
                        onPress={() => setServiceDates(prev => ({
                          ...prev,
                          [svc.id]: {
                            ...prev[svc.id],
                            date: d,
                            // Moving a ride to another day can land its picked
                            // time in a booked half — re-pick a free one.
                            ...(isTransport ? { time: pickTransportTime(svc.id, d, prev[svc.id]?.time) } : {}),
                          },
                        }))}
                      >
                        {blocked && (
                          <View style={[s2.miniDateBadge, s2.miniDateBadgeBlocked]}>
                            <Text style={s2.miniDateBadgeTxt}>N/A</Text>
                          </View>
                        )}
                        <Text style={[s2.miniDateChipTxt, picked && { color: T.white }, blocked && s2.miniDateChipTxtBlocked]}>{new Date(d).getDate()}</Text>
                      </TouchableOpacity>
                    );
                  })}
                </View>
                {pickableDates.some(d => isSvcDateBlocked(svc.id, d)) && (
                  <Text style={s2.fieldSub}>Grayed dates (N/A) are unavailable for this service.</Text>
                )}
              </>
            )}

            {isTransport && (
              <>
                <Text style={[s2.fieldSub, { marginTop: 6 }]}>Pickup & Destination <Text style={{ color: T.coral }}>*</Text></Text>
                <TouchableOpacity
                  style={[s2.routeBtn, dateInfo.route && s2.routeBtnDone]}
                  onPress={() => setRoutePickerForServiceId(svc.id)}
                >
                  <Ionicons name={dateInfo.route ? 'checkmark-circle' : 'navigate-outline'} size={18} color={dateInfo.route ? T.white : T.coral} />
                  <Text style={[s2.routeBtnTxt, dateInfo.route && { color: T.white }]}>
                    {dateInfo.route
                      ? `${dateInfo.route.distanceKm.toFixed(1)} km · ${dateInfo.route.durationMin} min · Tap to change`
                      : 'Pick Pickup & Destination'
                    }
                  </Text>
                </TouchableOpacity>

                <Text style={[s2.fieldSub, { marginTop: 6 }]}>Departure Time</Text>
                {(() => {
                  const avail = periodAvail[svc.id] ?? { morning: true, afternoon: true };
                  return (
                    <>
                      <View style={s2.periodLabelRow}>
                        <Text style={s2.periodLabel}>☀️ Morning</Text>
                        {!avail.morning && <Text style={s2.periodNotAvTxt}>Not available</Text>}
                      </View>
                      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                        {['06:00','08:00','10:00'].map(t => {
                          const picked = dateInfo.time === t;
                          return (
                            <TouchableOpacity
                              key={t}
                              style={[s2.miniTimeChip, picked && s2.miniDateChipActive, !avail.morning && s2.miniTimeChipDisabled]}
                              onPress={() => { if (avail.morning) setServiceDates(prev => ({ ...prev, [svc.id]: { ...prev[svc.id], time: t } })); }}
                              disabled={!avail.morning}
                            >
                              <Text style={[s2.miniDateChipTxt, picked && { color: T.white }, !avail.morning && s2.miniTimeChipTxtDisabled]}>{t}</Text>
                            </TouchableOpacity>
                          );
                        })}
                      </View>

                      <View style={[s2.periodLabelRow, { marginTop: 8 }]}>
                        <Text style={s2.periodLabel}>🌤️ Afternoon</Text>
                        {!avail.afternoon && <Text style={s2.periodNotAvTxt}>Not available</Text>}
                      </View>
                      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                        {['12:00','14:00','16:00'].map(t => {
                          const picked = dateInfo.time === t;
                          return (
                            <TouchableOpacity
                              key={t}
                              style={[s2.miniTimeChip, picked && s2.miniDateChipActive, !avail.afternoon && s2.miniTimeChipDisabled]}
                              onPress={() => { if (avail.afternoon) setServiceDates(prev => ({ ...prev, [svc.id]: { ...prev[svc.id], time: t } })); }}
                              disabled={!avail.afternoon}
                            >
                              <Text style={[s2.miniDateChipTxt, picked && { color: T.white }, !avail.afternoon && s2.miniTimeChipTxtDisabled]}>{t}</Text>
                            </TouchableOpacity>
                          );
                        })}
                      </View>
                    </>
                  );
                })()}
              </>
            )}
          </View>
        );
      })}

      <View style={{ gap: 10, marginTop: 4 }}>
        {(() => {
          const incompleteServices = selectedServices
            .map(svc => {
              const d = serviceDates[svc.id] ?? {};
              const missing: string[] = [];
              if (isAccommodationService(svc)) {
                if (!d.check_in) missing.push('check-in date');
                if (!d.check_out) missing.push('check-out date');
              } else if (isTransportService(svc)) {
                if (!d.date) missing.push('date');
                else if (isSvcDateBlocked(svc.id, d.date)) missing.push('an available date');
                if (!d.time) missing.push('departure time');
                else if (d.date && isSvcHalfBlocked(svc.id, d.date, d.time < '12:00' ? 'morning' : 'afternoon')) missing.push('an available departure time');
                if (!d.route) missing.push('pickup & destination');
              } else {
                if (!d.date) missing.push('date');
                else if (isSvcDateBlocked(svc.id, d.date)) missing.push('an available date');
              }
              return { svc, missing };
            })
            .filter(({ missing }) => missing.length > 0);

          const goToSummaryOrFirstIncomplete = () => {
            if (incompleteServices.length > 0) {
              const first = incompleteServices[0];
              const y = serviceCardY[first.svc.id];
              if (y != null) {
                servicesScrollRef.current?.scrollTo({ y: Math.max(0, y - 16), animated: true });
              }
              Alert.alert('Almost there', `${first.svc.name} still needs: ${first.missing.join(', ')}.`);
              return;
            }
            setStep('summary');
          };

          return (
            <>
              {incompleteServices.length > 0 && (
                <View style={s2.dayHintBox}>
                  <Ionicons name="information-circle-outline" size={15} color="#b45309" />
                  <Text style={s2.dayHintTxt}>
                    {incompleteServices.map(({ svc, missing }) => `${svc.name} needs ${missing.join(', ')}`).join(' · ')}
                  </Text>
                </View>
              )}
              <TouchableOpacity style={s2.nextBtn} onPress={goToSummaryOrFirstIncomplete}>
                <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                  <Text style={s2.nextBtnTxt}>Review Summary</Text>
                  <Ionicons name="arrow-forward" size={18} color={T.white} />
                </LinearGradient>
              </TouchableOpacity>
            </>
          );
        })()}
      </View>
    </ScrollView>
  );

  // ── Step 5: Summary — mirrors ServiceBookingScreen's own summary
  // layout and 20% downpayment wording exactly, per confirmed scope.
  const renderSummary = () => (
    <ScrollView contentContainerStyle={[s2.list, { gap: 12 }]} showsVerticalScrollIndicator={false}>
      <Text style={s2.summaryHeading}>📋 Booking Summary</Text>

      <View style={s2.summarySection}>
        <Text style={s2.summarySectionTitle}>Itinerary ({tripDates.length} day{tripDates.length !== 1 ? 's' : ''})</Text>
        {tripDates.map((d, i) => (
          <View key={d} style={{ marginBottom: i < tripDates.length - 1 ? 8 : 0 }}>
            <Text style={[s2.summaryLabel, { fontWeight: '700', color: T.ink }]}>
              Day {i + 1} · {new Date(d).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' })}
            </Text>
            {(itinerary[d] ?? []).map(spotId => {
              const spot = spots.find(s => s.id === spotId);
              return <Text key={spotId} style={s2.summaryLabel}>📍 {spot?.name ?? 'Attraction'}</Text>;
            })}
          </View>
        ))}
      </View>

      <View style={s2.summarySection}>
        <Text style={s2.summarySectionTitle}>Tour Guide</Text>
        <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Name</Text><Text style={s2.summaryVal}>{selectedGuide?.full_name}</Text></View>
      </View>

      <View style={s2.summarySection}>
        <Text style={s2.summarySectionTitle}>Itinerary Charge (Guide + Attractions)</Text>
        <View style={s2.summaryRow}><Text style={s2.summaryLabel}>{formatPeso(itineraryRatePerDay)}/day × {numDays}</Text><Text style={s2.summaryVal}>{formatPeso(itineraryTotal())}</Text></View>
      </View>

      {selectedServices.length > 0 && (
        <View style={s2.summarySection}>
          <Text style={s2.summarySectionTitle}>Services ({selectedServices.length})</Text>
          {selectedServices.map(svc => {
            const d = serviceDates[svc.id] ?? {};
            const isAcc = isAccommodationService(svc);
            const isTrn = isTransportService(svc);
            // Real, correctly-multiplied cost — FIX: previously showed
            // a flat, un-multiplied base_fare/price regardless of
            // nights or route distance, same bug already fixed in
            // servicesTotal() but never applied to this display.
            const nights = (isAcc && d.check_in && d.check_out)
              ? Math.max(1, Math.round((new Date(d.check_out).getTime() - new Date(d.check_in).getTime()) / 86400000))
              : 1;
            const svcCost = isTrn
              ? (d.route ? Number(svc.base_fare ?? 0) + Number(svc.price_per_km ?? 0) * d.route.distanceKm : 0)
              : isAcc
                ? Number(svc.price ?? 0) * nights
                : Number(svc.price ?? 0);
            return (
              <View key={svc.id} style={{ marginBottom: 6 }}>
                <View style={s2.summaryRow}>
                  <Text style={s2.summaryLabel}>{svc.name}</Text>
                  <Text style={s2.summaryVal}>{formatPeso(svcCost)}</Text>
                </View>
                {isAcc && (
                  <Text style={[s2.summaryLabel, { textAlign: 'right' }]}>
                    {nights} night{nights !== 1 ? 's' : ''} × {formatPeso(Number(svc.price ?? 0))}
                  </Text>
                )}
                {isTrn && (
                  <Text style={[s2.summaryLabel, { textAlign: 'right' }]}>
                    {d.route
                      ? `${formatPeso(Number(svc.base_fare ?? 0))} base + ${formatPeso(Number(svc.price_per_km ?? 0))}/km × ${d.route.distanceKm.toFixed(1)} km`
                      : 'Route not set'
                    }
                  </Text>
                )}
                <Text style={[s2.summaryLabel, { textAlign: 'right' }]}>
                  {isAccommodationService(svc)
                    ? (d.check_in ? `${displayDate(d.check_in)} → ${displayDate(d.check_out ?? d.check_in)}` : '—')
                    : isTransportService(svc)
                      ? `${d.date ? displayDate(d.date) : '—'}${d.time ? ` · ${d.time}` : ''}`
                      : (d.date ? displayDate(d.date) : '—')
                  }
                </Text>
              </View>
            );
          })}
        </View>
      )}

      <View style={s2.totalBox}>
        <Text style={s2.totalLabel}>Total Amount</Text>
        <Text style={s2.totalVal}>{formatPeso(computeTotal())}</Text>
        <Text style={s2.totalDown}>20% Downpayment (once the guide accepts): {formatPeso(downpayment())}</Text>
        <Text style={s2.totalDown}>+ Service Fee (est.): {formatPeso(estimatedServiceFee())}</Text>
        <Text style={[s2.totalDown, { fontWeight: '800' }]}>You'll be charged (est.): {formatPeso(estimatedTotalCharge())}</Text>
      </View>

      <View style={s2.waitingNote}>
        <Ionicons name="information-circle-outline" size={16} color={T.teal} />
        <Text style={s2.waitingNoteTxt}>After submitting, your guide and each service provider review your trip. You'll pay the 20% downpayment only once all of them approve.</Text>
      </View>

      <TouchableOpacity
        style={[s2.nextBtn, submitting && { opacity: 0.7 }]}
        onPress={handleSubmit}
        disabled={submitting}
      >
        {submitting
          ? <View style={s2.nextBtnGrad}><ActivityIndicator color={T.white} /></View>
          : <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
              <Text style={s2.nextBtnTxt}>Submit Booking</Text>
              <Ionicons name="arrow-forward" size={18} color={T.white} />
            </LinearGradient>
        }
      </TouchableOpacity>
    </ScrollView>
  );

  return (
    <View style={s2.root}>
      <LinearGradient colors={[T.coral, T.coralDark]} style={[s2.header, { paddingTop: insets.top + 12 }]}>
        <TouchableOpacity
          onPress={() => {
            if (step === 'dates') { router.back(); return; }
            if (step === 'services' && servicesSubStep === 'datetime') { setServicesSubStep('select'); return; }
            setStep((['dates','itinerary','guide','services','summary'] as Step[])[stepIndex - 1]);
          }}
          style={s2.backBtn}
        >
          <Ionicons name="arrow-back" size={22} color={T.white} />
        </TouchableOpacity>
        <Text style={s2.headerTitle}>Custom Tour</Text>
        <View style={{ width: 36 }} />
      </LinearGradient>

      <StepBar current={stepIndex} />

      {loading
        ? <View style={s2.center}><ActivityIndicator size="large" color={T.coral} /></View>
        : step === 'dates'     ? renderDates()
        : step === 'itinerary' ? renderItinerary()
        : step === 'guide'     ? renderGuide()
        : step === 'services'  ? (servicesSubStep === 'select' ? renderServicesSelect() : renderServicesDateTime())
        : renderSummary()
      }

      {/* Spot detail modal — richer preview matching SpotDetailScreen's
          own visual structure (image gallery, pills, details card,
          amenities, activities), fetched via spotsApi.show() rather than
          navigating to that screen directly, since navigating away would
          lose all progress in this multi-step booking flow. Deliberately
          skips SpotDetailScreen's review-writing/pagination — not
          relevant here, since the tourist hasn't visited yet. */}
      <Modal visible={!!previewSpot} transparent animationType="slide" onRequestClose={() => setPreviewSpot(null)}>
        <View style={md.overlay}>
          <View style={[md.sheet, { maxHeight: '90%' }]}>
            <View style={md.handle} />
            <TouchableOpacity style={md.closeBtn} onPress={() => setPreviewSpot(null)} activeOpacity={0.8}>
              <Ionicons name="close" size={20} color={T.ink3} />
            </TouchableOpacity>
            {previewSpotLoading ? (
              <View style={{ paddingVertical: 60, alignItems: 'center' }}>
                <ActivityIndicator size="large" color={T.coral} />
              </View>
            ) : (() => {
              const detail = previewSpotDetail;
              if (!detail) return null;
              const images: string[] = Array.isArray(detail.images) && detail.images.length > 0
                ? detail.images
                : (detail.image_url ? [detail.image_url] : []);
              const category = typeof detail.category === 'object' ? detail.category?.name : detail.category;
              const hasFee = Number(detail.entrance_fee ?? 0) > 0;
              const rating = Number(detail.average_rating ?? 0);
              const isSelected = activeDaySpotIds.includes(detail.id);

              let hoursEntries: [string, any][] = [];
              if (detail.operating_hours) {
                try {
                  const days = typeof detail.operating_hours === 'string' ? JSON.parse(detail.operating_hours) : detail.operating_hours;
                  hoursEntries = Object.entries(days).filter(([, v]) => v != null && v !== '');
                } catch { /* leave empty — malformed hours shouldn't crash the preview */ }
              }

              return (
                <ScrollView showsVerticalScrollIndicator={false}>
                  {images.length > 0 ? (
                    <ScrollView horizontal pagingEnabled showsHorizontalScrollIndicator={false} style={md.gallery}>
                      {images.map((uri, i) => (
                        <Image key={i} source={{ uri }} style={md.galleryImg} contentFit="cover" />
                      ))}
                    </ScrollView>
                  ) : (
                    <View style={[md.galleryImg, { backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' }]}>
                      <Text style={{ fontSize: 48 }}>🏖️</Text>
                    </View>
                  )}

                  <View style={md.body}>
                    <Text style={md.title}>{detail.name}</Text>
                    {(detail.barangay || detail.barangay_name) && (
                      <Text style={md.sub}>📍 {detail.barangay ?? detail.barangay_name}, Opol</Text>
                    )}

                    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }} style={{ marginTop: 4 }}>
                      {category && (
                        <View style={md.pill}>
                          <Ionicons name="pricetag-outline" size={12} color={T.coral} />
                          <Text style={md.pillTxt}>{category}</Text>
                        </View>
                      )}
                      {rating > 0 && (
                        <View style={[md.pill, { backgroundColor: '#fef9c3' }]}>
                          <Ionicons name="star" size={12} color="#eab308" />
                          <Text style={[md.pillTxt, { color: '#92400e' }]}>{rating.toFixed(1)}</Text>
                        </View>
                      )}
                      {hasFee && (
                        <View style={[md.pill, { backgroundColor: '#dcfce7' }]}>
                          <Ionicons name="ticket-outline" size={12} color={T.success} />
                          <Text style={[md.pillTxt, { color: T.success }]}>{formatPeso(detail.entrance_fee!)} entrance</Text>
                        </View>
                      )}
                    </ScrollView>

                    {detail.description && <Text style={md.descLeft}>{detail.description}</Text>}

                    {(hasFee || hoursEntries.length > 0 || detail.contact_phone || detail.contact_email) && (
                      <View style={md.detailCard}>
                        <Text style={md.detailCardTitle}>Details</Text>
                        {hasFee && (
                          <View style={md.detailRow}>
                            <Ionicons name="ticket-outline" size={14} color={T.coral} />
                            <Text style={md.detailTxt}>Entrance: {formatPeso(detail.entrance_fee!)}</Text>
                          </View>
                        )}
                        {hoursEntries.length > 0 && (
                          <View style={md.detailRow}>
                            <Ionicons name="time-outline" size={14} color={T.coral} />
                            <View style={{ flex: 1 }}>
                              {hoursEntries.map(([day, hrs]) => (
                                <Text key={day} style={md.detailTxt}>{day.charAt(0).toUpperCase() + day.slice(1)}: {String(hrs)}</Text>
                              ))}
                            </View>
                          </View>
                        )}
                        {detail.contact_phone && (
                          <View style={md.detailRow}>
                            <Ionicons name="call-outline" size={14} color={T.coral} />
                            <Text style={md.detailTxt}>{detail.contact_phone}</Text>
                          </View>
                        )}
                        {detail.contact_email && (
                          <View style={md.detailRow}>
                            <Ionicons name="mail-outline" size={14} color={T.coral} />
                            <Text style={md.detailTxt}>{detail.contact_email}</Text>
                          </View>
                        )}
                      </View>
                    )}

                    {Array.isArray(detail.amenities) && detail.amenities.length > 0 && (
                      <View style={{ marginTop: 14 }}>
                        <Text style={md.sectionTitle}>Amenities</Text>
                        <View style={md.tagRow}>
                          {detail.amenities.map((a, i) => (
                            <View key={i} style={md.tag}>
                              <Text style={md.tagTxt}>{typeof a === 'object' ? a.name : a}</Text>
                            </View>
                          ))}
                        </View>
                      </View>
                    )}

                    {Array.isArray(detail.activities) && detail.activities.length > 0 && (
                      <View style={{ marginTop: 14 }}>
                        <Text style={md.sectionTitle}>Activities</Text>
                        <View style={md.tagRow}>
                          {detail.activities.map((a, i) => (
                            <View key={i} style={[md.tag, { backgroundColor: T.coral + '12' }]}>
                              <Text style={[md.tagTxt, { color: T.coral }]}>{typeof a === 'object' ? a.name : a}</Text>
                            </View>
                          ))}
                        </View>
                      </View>
                    )}

                    <TouchableOpacity style={[s2.nextBtn, { marginTop: 18 }]} onPress={() => { toggleSpotForActiveDay(detail as Spot); setPreviewSpot(null); }}>
                      <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                        <Text style={s2.nextBtnTxt}>{isSelected ? 'Remove from This Day' : 'Add to This Day'}</Text>
                      </LinearGradient>
                    </TouchableOpacity>
                  </View>
                </ScrollView>
              );
            })()}
          </View>
        </View>
      </Modal>

      {/* Service detail modal */}
      <Modal visible={!!previewService} transparent animationType="slide" onRequestClose={() => setPreviewService(null)}>
        <View style={md.overlay}>
          <View style={md.sheet}>
            <View style={md.handle} />
            <TouchableOpacity style={md.closeBtn} onPress={() => setPreviewService(null)} activeOpacity={0.8}>
              <Ionicons name="close" size={20} color={T.ink3} />
            </TouchableOpacity>
            <View style={md.body}>
              <Text style={md.title}>{previewService?.name}</Text>
              {previewService?.description && <Text style={md.desc}>{previewService.description}</Text>}
              {previewService?.provider_name && <Text style={md.sub}>By {previewService.provider_name}</Text>}
              <Text style={md.price}>
                {previewService && isTransportService(previewService)
                  ? `${formatPeso(previewService.base_fare ?? 0)} base + ${formatPeso(previewService.price_per_km ?? 0)}/km`
                  : `${formatPeso(previewService?.price ?? 0)}${previewService?.unit ? ` / ${previewService.unit}` : ''}`
                }
              </Text>
              {previewService?.contact_phone && <Text style={md.sub}>📞 {previewService.contact_phone}</Text>}
              <TouchableOpacity style={s2.nextBtn} onPress={() => { toggleService(previewService!); setPreviewService(null); }}>
                <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                  <Text style={s2.nextBtnTxt}>{selectedServices.find(s => s.id === previewService?.id) ? 'Remove Service' : 'Add Service'}</Text>
                </LinearGradient>
              </TouchableOpacity>
            </View>
          </View>
        </View>
      </Modal>

      <GuideDetailModal
        previewGuide={previewGuide}
        onClose={() => setPreviewGuide(null)}
        onConfirm={(guide) => { setSelectedGuide(guide as Guide); setPreviewGuide(null); }}
      />

      <TransportRoutePickerModal
        visible={!!routePickerForServiceId}
        onClose={() => setRoutePickerForServiceId(null)}
        onConfirm={(result) => {
          if (routePickerForServiceId) {
            setServiceDates(prev => ({ ...prev, [routePickerForServiceId]: { ...prev[routePickerForServiceId], route: result } }));
          }
          setRoutePickerForServiceId(null);
        }}
        initialPickup={routePickerForServiceId ? serviceDates[routePickerForServiceId]?.route?.pickup ?? null : null}
        initialDestination={routePickerForServiceId ? serviceDates[routePickerForServiceId]?.route?.destination ?? null : null}
      />
    </View>
  );
}

const s2 = StyleSheet.create({
  root:   { flex: 1, backgroundColor: T.bg },
  center: { flex: 1, justifyContent: 'center', alignItems: 'center' },
  header: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingBottom: 16 },
  headerTitle: { color: T.white, fontWeight: '800', fontSize: 17 },
  backBtn: { width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },
  list:   { padding: 16, paddingBottom: 40, gap: 10 },
  empty:  { alignItems: 'center', paddingTop: 40, gap: 8 },
  emptyTitle: { fontSize: 16, fontWeight: '700', color: T.ink },
  emptySub:   { fontSize: 12, color: T.ink3 },

  infoBox:   { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: T.teal + '12', borderRadius: 12, padding: 12 },
  infoTxt:   { flex: 1, fontSize: 12, color: T.teal, fontWeight: '600' },
  infoCount: { fontSize: 13, fontWeight: '800', color: T.coral },
  dayHintBox: { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: '#fffbeb', borderWidth: 1, borderColor: '#fde68a', borderRadius: 12, padding: 12 },
  dayHintTxt: { flex: 1, fontSize: 12.5, fontWeight: '600', color: '#b45309' },

  fieldLabel: { fontSize: 14, fontWeight: '700', color: T.ink },
  fieldSub:   { fontSize: 12, color: T.ink3, marginTop: -6 },
  dateGrid:   { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  dateChip:   { alignItems: 'center', paddingHorizontal: 10, paddingVertical: 10, borderRadius: 12, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.border, minWidth: 56 },
  dateChipActive: { backgroundColor: T.coral, borderColor: T.coral },
  dateChipDay:    { fontSize: 10, fontWeight: '600', color: T.ink3 },
  dateChipNum:    { fontSize: 18, fontWeight: '800', color: T.ink },
  dateChipMon:    { fontSize: 10, color: T.ink3 },
  dateChipTxtActive: { color: T.white },

  // Compact, horizontally-scrolling date picker — replaces the old
  // wrapping grid (30 dates × 3 stacked lines each, very tall) with a
  // single scrollable row of smaller chips, same pattern already used
  // for the itinerary step's day tabs.
  dateScrollWrap:    { marginTop: -4 },
  dateScrollContent: { gap: 6, paddingRight: 8 },
  dateChipCompact:   { alignItems: 'center', paddingHorizontal: 8, paddingVertical: 6, borderRadius: 10, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.border, minWidth: 42 },
  dateChipDayCompact: { fontSize: 9, fontWeight: '600', color: T.ink3 },
  dateChipNumCompact: { fontSize: 14, fontWeight: '800', color: T.ink },
  dateChipMonCompact: { fontSize: 9, color: T.ink3 },

  counterRow:  { flexDirection: 'row', alignItems: 'center', gap: 14 },
  counterBtn:  { width: 40, height: 40, borderRadius: 20, backgroundColor: T.coral + '15', justifyContent: 'center', alignItems: 'center' },
  counterVal:  { fontSize: 24, fontWeight: '800', color: T.ink, minWidth: 36, textAlign: 'center' },
  counterUnit: { fontSize: 13, color: T.ink3 },
  textInput:   { backgroundColor: T.white, borderRadius: 12, padding: 13, borderWidth: 1, borderColor: T.border, fontSize: 14, color: T.ink },

  // Day tabs — itinerary step
  dayTabsWrap:    { backgroundColor: T.white, borderBottomWidth: 1, borderBottomColor: T.border },
  dayTabsContent: { paddingHorizontal: 12, paddingVertical: 10, gap: 8 },
  dayTab:      { alignItems: 'center', paddingHorizontal: 14, paddingVertical: 8, borderRadius: 12, backgroundColor: T.sand, minWidth: 72 },
  dayTabActive:{ backgroundColor: T.coral },
  dayTabTxt:   { fontSize: 12, fontWeight: '700', color: T.ink },
  dayTabDate:  { fontSize: 10, color: T.ink3, marginTop: 1 },

  // Spot card
  spotCard:        { flexDirection: 'row', alignItems: 'center', backgroundColor: T.white, borderRadius: 14, overflow: 'hidden', borderWidth: 1.5, borderColor: T.border },
  spotCardActive:  { borderColor: T.teal },
  spotCardBlocked: { backgroundColor: '#f5f5f5', borderColor: '#e0e0e0', opacity: 0.75 },
  spotBlockedTxt:  { fontSize: 11, color: T.coral, fontWeight: '600', marginTop: 2 },
  spotImg:         { width: 72, height: 72 },
  spotImgPlaceholder: { backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  spotBody:        { flex: 1, padding: 10, gap: 3 },
  spotName:        { fontSize: 14, fontWeight: '700', color: T.ink },
  spotMeta:        { flexDirection: 'row', alignItems: 'center', gap: 3 },
  spotMetaTxt:     { fontSize: 11, color: T.ink3 },
  spotRight:       { padding: 10, gap: 8, alignItems: 'center' },

  check:       { width: 26, height: 26, borderRadius: 13, borderWidth: 2, borderColor: T.border, justifyContent: 'center', alignItems: 'center' },
  checkActive: { backgroundColor: T.teal, borderColor: T.teal },
  detailBtn:   { width: 30, height: 30, borderRadius: 15, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },

  // Guide
  guideCard:      { flexDirection: 'row', alignItems: 'center', backgroundColor: T.white, borderRadius: 16, padding: 14, gap: 12, borderWidth: 1.5, borderColor: T.border },
  guideCardActive:{ borderColor: T.teal, backgroundColor: T.teal + '08' },
  guideAvatar:    { width: 54, height: 54, borderRadius: 27, backgroundColor: T.teal, justifyContent: 'center', alignItems: 'center' },
  guideInitials:  { color: T.white, fontWeight: '800', fontSize: 18 },
  guideName:      { fontWeight: '700', fontSize: 14, color: T.ink },
  guideRating:    { flexDirection: 'row', alignItems: 'center', gap: 3, marginTop: 2 },
  guideRatingTxt: { fontSize: 11, color: T.ink3, fontWeight: '600' },
  guideRate:      { fontSize: 11, color: T.coral, fontWeight: '700', marginTop: 3 },
  guideBtns:      { gap: 6, alignItems: 'center' },
  selectBtn:      { width: 48, height: 28, borderRadius: 14, backgroundColor: T.sand, borderWidth: 1.5, borderColor: T.border, justifyContent: 'center', alignItems: 'center' },
  selectBtnActive:{ backgroundColor: T.teal, borderColor: T.teal },
  selectBtnTxt:   { fontSize: 11, fontWeight: '700', color: T.ink3 },

  // Services
  svcCard:       { flexDirection: 'row', alignItems: 'center', backgroundColor: T.white, borderRadius: 14, overflow: 'hidden', borderWidth: 1.5, borderColor: T.border },
  svcCardActive: { borderColor: T.teal },
  svcImg:            { width: 80, height: 80 },
  svcImgPlaceholder: { backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  svcBody:       { flex: 1 },
  svcName:       { fontSize: 14, fontWeight: '700', color: T.ink, marginLeft: 10 },
  svcProvider:   { fontSize: 11, color: T.ink3, marginTop: 2, marginLeft: 10 },
  svcMeta:       { flexDirection: 'row', alignItems: 'center', gap: 3, marginLeft: 10 },
  svcMetaTxt:    { fontSize: 11, color: T.ink3 },
  svcPrice:      { fontSize: 12, color: T.coral, fontWeight: '700', marginTop: 3, marginLeft: 10 },
  svcRight:      { padding: 10, gap: 8, alignItems: 'center' },
  svcDateCard:      { backgroundColor: T.white, borderRadius: 14, padding: 14, borderWidth: 1.5, borderColor: T.border, gap: 8 },
  svcDateCardTitle: { fontSize: 14, fontWeight: '800', color: T.ink, marginBottom: 2 },
  svcDateNote:   { fontSize: 11, color: T.teal, fontWeight: '600', marginTop: 3, marginLeft: 10 },
  // Category filter row — matches service_only's own pattern exactly.
  filterRow:       { marginBottom: 10 },
  routeBtn:        { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.coral, borderRadius: 12, paddingVertical: 12 },
  routeBtnDone:    { backgroundColor: T.coral, borderColor: T.coral },
  routeBtnTxt:     { fontSize: 13, fontWeight: '700', color: T.coral },
  filterChip:      { paddingHorizontal: 14, paddingVertical: 8, borderRadius: 999, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.border },
  filterChipActive:{ backgroundColor: T.coral, borderColor: T.coral },
  filterChipTxt:      { fontSize: 12, fontWeight: '700', color: T.ink3 },
  filterChipTxtActive:{ color: T.white },
  // Vehicle-type sub-filter — visually smaller/subordinate to the main
  // category chips (teal instead of coral, less padding), same as
  // service_only.
  filterChipSub:         { paddingHorizontal: 11, paddingVertical: 6, borderRadius: 999, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.border },
  filterChipSubActive:   { backgroundColor: T.teal, borderColor: T.teal },
  filterChipSubTxt:      { fontSize: 11, fontWeight: '600', color: T.ink3 },
  filterChipSubTxtActive:{ color: T.white },
  miniDateChip:      { width: 34, height: 34, borderRadius: 8, backgroundColor: T.sand, borderWidth: 1.5, borderColor: T.border, justifyContent: 'center', alignItems: 'center' },
  miniDateBadge:     { position: 'absolute', top: -9, alignSelf: 'center', backgroundColor: '#c73e2f', borderRadius: 6, paddingHorizontal: 5, paddingVertical: 1.5, borderWidth: 1.5, borderColor: T.white, minWidth: 26 },
  miniDateChipBlocked:    { backgroundColor: '#f1f1f1', borderColor: '#e0e0e0', opacity: 0.65 },
  miniDateChipTxtBlocked: { color: '#a8a8a8' },
  miniDateBadgeBlocked:   { backgroundColor: '#9ca3af' },
  svcCardBlocked:         { backgroundColor: '#f5f5f5', borderColor: '#e0e0e0', opacity: 0.7 },
  svcUnavailBadge:        { alignSelf: 'flex-start', marginLeft: 10, marginTop: 3, backgroundColor: '#fee2e2', color: '#b91c1c', fontSize: 10, fontWeight: '700', paddingHorizontal: 8, paddingVertical: 2, borderRadius: 999, overflow: 'hidden' },
  miniDateBadgeTxt:  { fontSize: 8, fontWeight: '800', color: T.white, letterSpacing: 0.2, textAlign: 'center' },
  miniTimeChip:      { paddingHorizontal: 12, paddingVertical: 8, borderRadius: 8, backgroundColor: T.sand, borderWidth: 1.5, borderColor: T.border, justifyContent: 'center', alignItems: 'center' },
  miniTimeChipDisabled:    { backgroundColor: '#f1f1f1', borderColor: '#e0e0e0', opacity: 0.55 },
  miniTimeChipTxtDisabled: { color: '#a8a8a8' },
  periodLabelRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  periodLabel:    { fontSize: 12, fontWeight: '700', color: T.ink2, marginBottom: 6 },
  periodNotAvTxt: { fontSize: 11, fontWeight: '700', color: T.coral, marginBottom: 6 },
  miniDateChipActive:{ backgroundColor: T.teal, borderColor: T.teal },
  miniDateChipInRange:{ backgroundColor: T.coral + '18', borderColor: T.coral + '50' },
  miniDateChipTxt:   { fontSize: 12, fontWeight: '700', color: T.ink },

  // Selected box
  selectedBox:      { backgroundColor: T.teal + '12', borderRadius: 12, padding: 12, borderLeftWidth: 3, borderLeftColor: T.teal },
  selectedBoxTitle: { fontSize: 12, fontWeight: '700', color: T.teal, marginBottom: 4 },
  selectedBoxItem:  { fontSize: 13, color: T.ink, lineHeight: 20 },

  // Summary
  summaryHeading: { fontSize: 20, fontWeight: '800', color: T.ink, textAlign: 'center' },
  summarySection: { backgroundColor: T.white, borderRadius: 14, padding: 14, gap: 6 },
  summarySectionTitle: { fontSize: 11, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', marginBottom: 4, paddingBottom: 6, borderBottomWidth: 1, borderBottomColor: T.border },
  summaryRow:     { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  summaryLabel:   { fontSize: 12, color: T.ink3, fontWeight: '600', flex: 1 },
  summaryVal:     { fontSize: 13, color: T.ink, fontWeight: '600', flex: 2, textAlign: 'right' },

  waitingNote:    { flexDirection: 'row', alignItems: 'flex-start', gap: 8, backgroundColor: T.teal + '12', borderRadius: 12, padding: 12 },
  waitingNoteTxt: { flex: 1, fontSize: 12, color: T.teal, fontWeight: '600', lineHeight: 18 },

  // Total
  totalBox:   { backgroundColor: T.teal, borderRadius: 16, padding: 20, alignItems: 'center', gap: 4 },
  totalLabel: { fontSize: 13, color: 'rgba(255,255,255,0.7)', fontWeight: '600' },
  totalVal:   { fontSize: 28, fontWeight: '800', color: T.white },
  totalDown:  { fontSize: 12, color: 'rgba(255,255,255,0.75)', marginTop: 2 },

  // Next button
  nextBtn:        { borderRadius: 14, overflow: 'hidden', marginTop: 4 },
  nextBtnGrad:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 15 },
  nextBtnTxt:     { color: T.white, fontWeight: '800', fontSize: 15 },
});

const md = StyleSheet.create({
  overlay:     { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  sheet:       { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, maxHeight: '85%' },
  handle:      { width: 40, height: 4, borderRadius: 2, backgroundColor: T.border, alignSelf: 'center', marginTop: 12 },
  closeBtn:    { position: 'absolute', top: 14, right: 14, width: 32, height: 32, borderRadius: 16, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center', zIndex: 10 },
  heroImg:     { width: '100%', height: 200 },
  body:        { padding: 20, gap: 12 },
  title:       { fontSize: 20, fontWeight: '800', color: T.ink, textAlign: 'center' },
  desc:        { fontSize: 13, color: T.ink3, lineHeight: 20, textAlign: 'center' },
  sub:         { fontSize: 12, color: T.ink3, textAlign: 'center' },
  price:       { fontSize: 17, fontWeight: '800', color: T.coral, textAlign: 'center' },

  // ── Richer spot detail preview (matches SpotDetailScreen's own
  // visual structure — gallery, pills, details card, tags) ──
  gallery:      { width: '100%', height: 220 },
  galleryImg:   { width: SW, height: 220 },
  descLeft:     { fontSize: 13, color: T.ink2, lineHeight: 20, marginTop: 14 },
  pill:         { flexDirection: 'row', alignItems: 'center', gap: 5, backgroundColor: T.coral + '12', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 5 },
  pillTxt:      { color: T.coral, fontSize: 11, fontWeight: '700' },
  detailCard:   { backgroundColor: T.sand, borderRadius: 14, padding: 14, marginTop: 14, gap: 10 },
  detailCardTitle: { fontSize: 12, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', letterSpacing: 0.4 },
  detailRow:    { flexDirection: 'row', alignItems: 'flex-start', gap: 8 },
  detailTxt:    { fontSize: 12.5, color: T.ink, fontWeight: '600', flex: 1 },
  sectionTitle: { fontSize: 13, fontWeight: '700', color: T.ink, marginBottom: 8 },
  tagRow:       { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  tag:          { backgroundColor: T.sand, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 6 },
  tagTxt:       { fontSize: 12, color: T.ink, fontWeight: '600' },
});