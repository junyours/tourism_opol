import React, { useState, useEffect, useCallback, useMemo } from 'react';
import {
  View, Text, FlatList, TouchableOpacity, StyleSheet,
  ScrollView, ActivityIndicator, Modal, Alert, TextInput,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router, useLocalSearchParams } from 'expo-router';
import { bookingApi, servicesApi } from '../../../services/api';
import { T, getAvailableDates, fmtDate, displayDate, formatPeso } from './bookingShared';
import TransportRoutePickerModal from './TransportRoutePickerModal';

type Step = 'services' | 'datetime' | 'summary';

interface Service {
  id: string; name: string; description?: string;
  price?: number; unit?: string;
  base_fare?: number; price_per_km?: number; max_passengers?: number;
  provider_name?: string; contact_phone?: string;
  image_url?: string; barangay?: string; category?: string;
  average_rating?: number | null; review_count?: number;
  // Transportation-only — set by ProviderApiController::storeService()/
  // updateService() at registration, exposed here by
  // ServiceApiController::format() specifically for this screen's
  // vehicle-type sub-filter (see categoryFilter/vehicleTypeFilter below).
  vehicle_type?: string;
}

function StepBar({ current }: { current: number }) {
  const steps = ['Services', 'Date & Time', 'Summary'];
  return (
    <View style={sb.wrap}>
      {steps.map((s, i) => (
        <React.Fragment key={s}>
          <View style={sb.step}>
            <View style={[sb.dot, i <= current && { backgroundColor: T.coral }]}>
              {i < current
                ? <Ionicons name="checkmark" size={12} color={T.white} />
                : <Text style={[sb.dotTxt, i === current && { color: T.white }]}>{i + 1}</Text>
              }
            </View>
            <Text style={[sb.lbl, i === current && { color: T.coral, fontWeight: '700' }]}>{s}</Text>
          </View>
          {i < steps.length - 1 && <View style={[sb.line, i < current && { backgroundColor: T.coral }]} />}
        </React.Fragment>
      ))}
    </View>
  );
}

const sb = StyleSheet.create({
  wrap:   { flexDirection: 'row', alignItems: 'center', paddingHorizontal: 20, paddingVertical: 14, backgroundColor: T.white, borderBottomWidth: 1, borderBottomColor: T.border },
  step:   { alignItems: 'center', gap: 4 },
  dot:    { width: 26, height: 26, borderRadius: 13, backgroundColor: T.border, justifyContent: 'center', alignItems: 'center' },
  dotTxt: { fontSize: 11, fontWeight: '700', color: T.ink3 },
  lbl:    { fontSize: 10, color: T.ink3, fontWeight: '600' },
  line:   { flex: 1, height: 2, backgroundColor: T.border, marginBottom: 14 },
});

// 3-day approval lead time — matches the same minimum enforced
// server-side in ServiceOnlyBookingController::store(). Computed here
// too so the date picker doesn't even show dates the backend would
// reject anyway, rather than letting the tourist pick one and only
// finding out it's too soon after submitting.
const MIN_LEAD_DAYS = 3;

// A transportation service has base_fare/price_per_km set instead of a
// flat price — its cost depends on a real route distance, picked via
// TransportRoutePickerModal, not knowable until then.
// FIX: previously only checked base_fare/price_per_km being set —
// unlike isAccommodationService below, which reliably checks the
// explicit category field. A transport service missing those two
// pricing fields (however that happened) was silently classified as
// "not transport" by this check alone, which meant toggleService's
// one-transport-service conflict detection never even ran for it,
// letting multiple transportation services get selected at once.
// Checking category first, matching the reliable pattern already used
// for accommodation, with the original fields kept as a fallback.
const isTransportService = (s: Service) => s.category === 'Transportation' || s.base_fare != null || s.price_per_km != null;

// Accommodation is a multi-night stay, not a single-date booking — the
// tourist needs to pick a check-in AND check-out date, up to 7 nights.
// Category-name check, same pattern as needsStartTime already uses for
// transportation.
const isAccommodationService = (s: Service) => s.category === 'Accommodation';

// Transportation's real cost isn't knowable until a route is picked
// (base_fare + price_per_km × distance) — this shows the pricing
// formula itself as a label when browsing/previewing, before that
// calculation is possible. Same pattern as the provider-side screens'
// own formatServicePrice() helper.
const formatServicePriceLabel = (s: Service) => {
  const base = s.base_fare != null ? `${formatPeso(Number(s.base_fare))}` : '—';
  const perKm = s.price_per_km != null ? ` + ${formatPeso(Number(s.price_per_km))}/km` : '';
  return `${base}${perKm}`;
};

// Same 4 vehicle types a local provider picks from when registering a
// transportation service (see AddServiceScreen.tsx's VEHICLE_TYPES) —
// display labels for the stored lowercase key.
const VEHICLE_TYPE_LABELS: Record<string, string> = {
  motorcycle: 'Motorcycle',
  tricycle:   'Tricycle',
  van:        'Van',
  jeep:       'Jeep',
};

export default function ServiceBookingScreen() {
  const insets = useSafeAreaInsets();
  // Present only when navigated here to resubmit a specific rejected
  // service (see BookingDetailScreen.tsx's handleResubmitService) —
  // this screen reuses the exact same date/time/route/group-size UI
  // tourists already know from creating a booking, rather than
  // silently resending the exact details that just got rejected.
  const { resubmitBookingId, resubmitServiceId } = useLocalSearchParams<{ resubmitBookingId?: string; resubmitServiceId?: string }>();
  const isResubmitMode = !!resubmitBookingId && !!resubmitServiceId;
  const [step, setStep] = useState<Step>('services');

  const [services,  setServices]  = useState<Service[]>([]);
  const [loading,   setLoading]   = useState(true);
  const [submitting, setSubmitting] = useState(false);

  // Multi-select — was a single Service | null before. Every reference
  // throughout this screen now works off this array instead of one
  // value, matching ServiceOnlyBookingController's service_ids (plural)
  // API shape.
  const [selectedServices, setSelectedServices] = useState<Service[]>([]);
  const [selectedDate,     setSelectedDate]     = useState('');
  const [startTime,        setStartTime]        = useState('08:00');
  const [groupSize,        setGroupSize]        = useState(1);
  // Only meaningful for a combined booking — for anything else,
  // groupSize alone covers whichever single service is selected. When
  // combined, groupSize means "how many are staying" (accommodation's
  // capacity) and this means "how many are riding" (transportation's
  // capacity) — genuinely different numbers that shouldn't be forced
  // to match.
  const [rideGroupSize,    setRideGroupSize]    = useState(1);
  const [notes,            setNotes]            = useState('');
  const [previewService,   setPreviewService]   = useState<Service | null>(null);
  // Lazy-loaded only when the preview modal actually opens for a
  // specific service, rather than bundling every service's full
  // reviews into the main browse list.
  const [serviceReviews, setServiceReviews] = useState<any[]>([]);
  const [reviewsLoading, setReviewsLoading] = useState(false);

  useEffect(() => {
    if (!previewService) { setServiceReviews([]); return; }
    let cancelled = false;
    setReviewsLoading(true);
    servicesApi.reviews(previewService.id)
      .then(res => { if (!cancelled) setServiceReviews(res.data?.data ?? []); })
      .catch(() => { if (!cancelled) setServiceReviews([]); })
      .finally(() => { if (!cancelled) setReviewsLoading(false); });
    return () => { cancelled = true; };
  }, [previewService]);
  const [routePickerVisible, setRoutePickerVisible] = useState(false);
  const [routeResult, setRouteResult] = useState<{
    pickup: { lat: number; lng: number };
    destination: { lat: number; lng: number };
    distanceKm: number;
    durationMin: number;
  } | null>(null);
  const [blockedDates, setBlockedDates] = useState<Set<string>>(new Set());
  // Dates where exactly one half (morning/afternoon) is blocked for a
  // transportation service — distinct from blockedDates above (fully
  // gone). Shown as a genuine half-faded split on the date chip,
  // rather than either fully-open or fully-grayed.
  // Split into two sets rather than one generic "partial" flag — needed
  // so the fade can be correctly oriented (morning blocked fades the
  // left/earlier side, afternoon blocked fades the right/later side),
  // matching what the backend now reports.
  const [partiallyBlockedMorningDates, setPartiallyBlockedMorningDates] = useState<Set<string>>(new Set());
  const [partiallyBlockedAfternoonDates, setPartiallyBlockedAfternoonDates] = useState<Set<string>>(new Set());
  const [checkingAvailability, setCheckingAvailability] = useState(false);
  // Tracks a conflict specifically for the picked start_time — distinct
  // from blockedDates above, which only knows whether the WHOLE date
  // has any opening at all. A date can correctly show as available
  // (afternoon free) while the specific morning time the tourist picked
  // is still blocked — this catches that case before Submit instead of
  // after.
  const [timeConflictNames, setTimeConflictNames] = useState<string[] | null>(null);
  // Whether morning/afternoon are actually free for the currently
  // picked date — fetched once when the date changes, so the time
  // chips within a blocked half can be disabled proactively (grayed
  // out, un-tappable) rather than only warning after the tourist picks
  // a specific time inside it.
  const [periodAvail, setPeriodAvail] = useState<{ morning: boolean; afternoon: boolean }>({ morning: true, afternoon: true });
  // selectedDate serves as check-in when accommodation is selected;
  // this is check-out specifically. Cleared automatically if
  // accommodation gets deselected, same reasoning as routeResult
  // clearing when transportation is deselected.
  const [checkOutDate, setCheckOutDate] = useState('');
  // Resubmit mode only — the booking's own current data (fetched
  // separately from the services list, since this screen normally has
  // no reason to know an existing booking's details at all), and the
  // date-conflict confirmation flow for when the OTHER service in a
  // combined booking is already approved with dates that would no
  // longer align once this one changes.
  const [existingBooking, setExistingBooking] = useState<any>(null);
  const [bookingFetched, setBookingFetched] = useState(false);
  // Set true only once the pre-selection effect below has actually
  // run and settled — whether it found the service and jumped to
  // 'datetime', or genuinely couldn't and is falling back to normal
  // service selection. bookingFetched alone isn't enough to gate the
  // loading spinner on: it becomes true one render before this effect
  // has had a chance to run at all (useEffect fires after paint), so
  // relying on it alone still let the 'services' step flash visibly,
  // with its back button briefly able to exit the whole screen.
  const [resubmitReady, setResubmitReady] = useState(false);
  const [originalDates, setOriginalDates] = useState<{
    date: string; endDate: string; transportDate: string;
    startTime: string; groupSize: number; rideGroupSize: number | null; distanceKm: number | null;
  } | null>(null);
  const [otherApprovedService, setOtherApprovedService] = useState<any>(null);
  const [syncOtherServiceDate, setSyncOtherServiceDate] = useState(false);
  // Only meaningful for a combined booking (accommodation +
  // transportation together) — which specific day within the stay the
  // ride happens on. Defaults to check-in day; empty string means
  // "use check-in," kept separate from selectedDate so changing the
  // stay's check-in doesn't silently move an explicitly-picked ride
  // date along with it without the tourist noticing.
  const [transportDate, setTransportDate] = useState('');
  // How many consecutive nights the tourist wants (accommodation only,
  // max 7). Picked FIRST, then tapping a single start date auto-checks
  // and selects that many consecutive available days from there —
  // replaces an earlier 2-tap check-in/check-out design that had a
  // real bug (state briefly showed both dates, then reset itself).
  // This single-tap-plus-validation approach is simpler and has no
  // equivalent race condition to get wrong.
  const [nightsWanted, setNightsWanted] = useState(1);
  // Category filter — built dynamically from whatever categories
  // actually exist in the loaded services, not hardcoded to just
  // Transportation/Accommodation, so it scales to however many real
  // categories your data actually has.
  const [categoryFilter,   setCategoryFilter]   = useState<string | null>(null); // null = "All"
  // Sub-filter, only shown/meaningful once categoryFilter === 'Transportation'
  // — filters further by vehicle_type (motorcycle/tricycle/van/jeep).
  // null = "All" vehicle types, same convention as categoryFilter itself.
  const [vehicleTypeFilter, setVehicleTypeFilter] = useState<string | null>(null);

  const stepIndex = { services: 0, datetime: 1, summary: 2 }[step];
  // Only offers dates that already meet the 3-day minimum — see
  // MIN_LEAD_DAYS above.
  const dates = useMemo(() => getAvailableDates(30).filter(d => {
    const diffDays = Math.ceil((d.getTime() - Date.now()) / 86400000);
    return diffDays >= MIN_LEAD_DAYS;
  }), []);

  // Distinct categories actually present in the loaded services, in
  // the order first seen — "All" is always prepended separately below.
  const categories = useMemo(
    () => Array.from(new Set(services.map(s => s.category).filter((c): c is string => !!c))),
    [services],
  );
  // Distinct vehicle types actually present among transportation
  // services, in the fixed VEHICLE_TYPE_LABELS order.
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

  // Transportation needs a departure time (a tricycle/boat leaves at a
  // specific time); accommodation and most other types don't (a hotel
  // stay is booked by date, not a time slot). Shown only when at least
  // one selected service actually needs it, rather than always showing
  // a field that's meaningless for what was picked.
  const needsStartTime = selectedServices.some(s => s.category === 'Transportation');

  // Deliberately a DIFFERENT check than needsStartTime above — this one
  // checks the actual pricing fields (base_fare/price_per_km), not the
  // category name. A service could technically be categorized as
  // Transportation before its provider has filled in real pricing —
  // needsStartTime still shows the time field either way (reasonable
  // for the category), but route-picking specifically depends on
  // whether there's a real distance-based fare to calculate.
  const transportService = selectedServices.find(isTransportService);
  const needsRoute = !!transportService;

  // Split by service type rather than one shared minimum across
  // everything — a group fitting a 5-guest room but not a 2-passenger
  // tricycle needs two separate numbers, not one forced to the smaller
  // of the two. servicesWithCap kept as the combined list too, since
  // the group-size hint text under both counters still wants to show
  // every capped service by name.
  const servicesWithCap = selectedServices.filter(s => s.max_passengers != null);
  const stayServicesWithCap = servicesWithCap.filter(s => !isTransportService(s));
  const rideServicesWithCap = servicesWithCap.filter(isTransportService);
  const maxGroupSize = stayServicesWithCap.length > 0
    ? Math.min(...stayServicesWithCap.map(s => s.max_passengers!))
    : (rideServicesWithCap.length > 0 && !selectedServices.some(isAccommodationService)
      ? Math.min(...rideServicesWithCap.map(s => s.max_passengers!))
      : undefined);
  const maxRideGroupSize = rideServicesWithCap.length > 0
    ? Math.min(...rideServicesWithCap.map(s => s.max_passengers!))
    : undefined;

  const accommodationService = selectedServices.find(isAccommodationService);
  const needsDateRange = !!accommodationService;
  // True only when BOTH transportation and accommodation are selected
  // together — the one case that actually needs a separate "which day
  // does the ride happen" picker at all. Either alone just uses
  // selectedDate directly, no extra UI needed.
  const isCombinedBooking = needsRoute && needsDateRange;
  // The actual date to use for the ride — explicit pick if one's been
  // made, otherwise defaults to check-in day.
  const effectiveTransportDate = transportDate || selectedDate;
  // Nights between check-in and check-out, only meaningful once both
  // are actually picked — matches the backend's own diffInDays
  // calculation exactly, so the price preview here agrees with what
  // Submit will actually charge.
  const nights = (needsDateRange && selectedDate && checkOutDate)
    ? Math.round((new Date(checkOutDate).getTime() - new Date(selectedDate).getTime()) / 86400000)
    : 1;

  // Tries to select `startStr` as check-in for `wantedNights` nights —
  // validates every night in the implied range is actually free before
  // committing to anything. Shared by the date-tap handler and the
  // nights-stepper effect below, so adjusting the nights count
  // re-validates from the same start date rather than forcing a
  // re-tap, and a failure in either path shows the same clear message.
  const tryStartRange = useCallback((startStr: string, wantedNights: number, { silent = false }: { silent?: boolean } = {}) => {
    const proposedNights: string[] = [];
    let cursor = new Date(startStr);
    for (let i = 0; i < wantedNights; i++) {
      proposedNights.push(fmtDate(cursor));
      cursor = new Date(cursor.getTime() + 86400000);
    }
    const anyBlocked = proposedNights.some(d2 => blockedDates.has(d2));
    if (anyBlocked) {
      if (!silent) {
        Alert.alert(
          'Not Available',
          `${wantedNights} consecutive night${wantedNights !== 1 ? 's' : ''} starting ${displayDate(startStr)} isn't fully available — one or more of those nights is already blocked. Try a different start date or fewer nights.`
        );
      }
      return false;
    }
    setSelectedDate(startStr);
    const lastNight = proposedNights[proposedNights.length - 1];
    setCheckOutDate(fmtDate(new Date(new Date(lastNight).getTime() + 86400000)));
    return true;
  }, [blockedDates]);

  const load = useCallback(async () => {
    try {
      const res = await servicesApi.list({ per_page: 50 });
      setServices(res.data?.data ?? []);
    } catch (e) { console.warn('ServiceBooking load error', e); }
    finally { setLoading(false); }
  }, []);

  useEffect(() => { load(); }, [load]);

  // Resubmit mode only — fetches the booking's own current data (not
  // just the services list), so the form can start pre-filled with
  // what was already there instead of blank, and so the other
  // service's approval status can be checked (needed for the date-
  // conflict confirmation below).
  useEffect(() => {
    if (!isResubmitMode) return;
    bookingApi.mine().then(res => {
      const all = res.data?.data ?? [];
      const found = all.find((b: any) => b.id === resubmitBookingId);
      if (!found) return;
      setExistingBooking(found);
      let parsedDistanceKm: number | null = null;
      if (found.meeting_point) {
        try {
          const parsed = JSON.parse(found.meeting_point);
          if (parsed?.pickup && parsed?.destination) {
            parsedDistanceKm = parsed.distance_km ?? 0;
            setRouteResult({
              pickup: parsed.pickup,
              destination: parsed.destination,
              distanceKm: parsed.distance_km ?? 0,
              durationMin: parsed.duration_min ?? 0,
            });
          }
        } catch { /* not route JSON — a plain-text meeting point, ignore */ }
      }
      setOriginalDates({
        date: found.booking_date ? fmtDate(new Date(found.booking_date)) : '',
        endDate: found.end_date ? fmtDate(new Date(found.end_date)) : '',
        transportDate: (found.transport_date ?? found.booking_date ?? '').slice(0, 10),
        startTime: (found.start_time ?? '').slice(0, 5),
        groupSize: found.group_size ?? 1,
        rideGroupSize: found.ride_group_size ?? null,
        distanceKm: parsedDistanceKm,
      });
      if (found.booking_date) setSelectedDate(fmtDate(new Date(found.booking_date)));
      if (found.end_date) setCheckOutDate(fmtDate(new Date(found.end_date)));
      // FIX: previously never pre-filled at all — effectiveTransportDate
      // falls back to selectedDate (check-in) whenever this is empty,
      // so a ride originally scheduled on a genuinely different day
      // than check-in would silently default back to check-in day
      // instead. Only set when it actually differs from booking_date,
      // matching the same "empty means same as check-in" convention
      // used everywhere else on this screen.
      if (found.transport_date) {
        const transportDateFmt = fmtDate(new Date(found.transport_date));
        const bookingDateFmt = found.booking_date ? fmtDate(new Date(found.booking_date)) : '';
        if (transportDateFmt !== bookingDateFmt) {
          setTransportDate(transportDateFmt);
        }
      }
      if (found.start_time) setStartTime(found.start_time.slice(0, 5));
      if (found.group_size) setGroupSize(found.group_size);
      if (found.ride_group_size) setRideGroupSize(found.ride_group_size);
      // The OTHER service in this booking (not the one being
      // resubmitted) — only relevant when it's already approved, since
      // that's the only case where a date change here could break
      // alignment with something the provider already committed to.
      const other = (found.service_statuses ?? []).find(
        (ss: any) => ss.service_id !== resubmitServiceId && ss.status === 'approved'
      );
      setOtherApprovedService(other ?? null);
    }).catch(() => {}).finally(() => setBookingFetched(true));
  }, [isResubmitMode, resubmitBookingId, resubmitServiceId]);

  // Pre-selects the specific service being resubmitted, once the full
  // services list has loaded, and skips straight past the "pick a
  // service" step entirely — that choice was already made when the
  // original booking was created; resubmitting is about fixing
  // whatever got it rejected (usually the date/route/group size), not
  // picking a different service.
  useEffect(() => {
    if (!isResubmitMode || services.length === 0 || !bookingFetched || selectedServices.length > 0) return;
    const svc = services.find(s => s.id === resubmitServiceId);
    if (!svc) { setResubmitReady(true); return; }
    // Combined booking with an already-approved other service — pre-
    // select BOTH, so the existing combined-booking UI (which already
    // knows how to show a route picker, time picker, and separate
    // group-size steppers when both a transport and an accommodation
    // service are selected together) naturally surfaces every relevant
    // field for the other service too, instead of needing a second,
    // parallel set of controls built just for this case.
    const otherSvc = otherApprovedService ? services.find(s => s.id === otherApprovedService.service_id) : null;
    setSelectedServices(otherSvc ? [svc, otherSvc] : [svc]);
    setStep('datetime');
    setResubmitReady(true);
  }, [isResubmitMode, services, resubmitServiceId, selectedServices.length, bookingFetched, otherApprovedService]);

  // If the tourist goes back and deselects the transportation service
  // after already picking a route, that route is no longer meaningful
  // — reset it rather than silently keep charging for a trip tied to
  // a service that's no longer part of the booking.
  useEffect(() => {
    // Guards against wiping out a route just fetched for resubmit mode
    // — on that same commit, selectedServices may not have caught up
    // to include the transport service yet (that happens in a
    // separate effect further below), so needsRoute would still
    // read false for a brief moment even though a route genuinely
    // does apply here. Not a real "tourist deselected transport"
    // situation, so don't treat it as one.
    if (isResubmitMode && selectedServices.length === 0) return;
    if (!needsRoute && routeResult) setRouteResult(null);
  }, [needsRoute, routeResult, isResubmitMode, selectedServices.length]);

  useEffect(() => {
    // Same guard as the route-reset effect above, same reasoning.
    if (isResubmitMode && selectedServices.length === 0) return;
    if (!needsDateRange && checkOutDate) setCheckOutDate('');
  }, [needsDateRange, checkOutDate, isResubmitMode, selectedServices.length]);

  // Resets transportDate back to the default (check-in) if it falls
  // outside the current stay range — e.g. the tourist picked day 3 of
  // a 5-night stay, then went back and shortened it to 2 nights.
  // Check-out day itself counts as valid (a departure ride), matching
  // the same inclusive range the date picker above actually shows.
  useEffect(() => {
    // Same guard as the other resubmit-mode race conditions above —
    // without this, transportDate (freshly pre-filled with the
    // original ride date) could get evaluated against selectedDate/
    // checkOutDate before all three have genuinely settled together in
    // the same commit, incorrectly appearing "out of range" and being
    // wiped back to empty before the tourist ever sees it.
    if (isResubmitMode && !resubmitReady) return;
    if (transportDate && selectedDate && checkOutDate) {
      if (transportDate < selectedDate || transportDate > checkOutDate) {
        setTransportDate('');
      }
    }
  }, [selectedDate, checkOutDate, transportDate, isResubmitMode, resubmitReady]);

  // Clamps groupSize down if it's already above a newly-selected
  // service's max_passengers — e.g. tourist set 6 people, then adds a
  // 4-passenger service. Doesn't fire the other direction (removing a
  // capped service doesn't grow groupSize back up), since that's a
  // reasonable value the tourist already chose deliberately.
  useEffect(() => {
    // Same guard as the route/checkout-reset effects above — during
    // resubmit mode's brief pre-selection window, maxGroupSize could
    // be temporarily based on an incomplete selectedServices, which
    // would otherwise incorrectly clamp the just-fetched, pre-filled
    // group size down before pre-selection has actually settled.
    if (isResubmitMode && selectedServices.length === 0) return;
    if (maxGroupSize != null && groupSize > maxGroupSize) {
      setGroupSize(maxGroupSize);
    }
  }, [maxGroupSize, isResubmitMode, selectedServices.length]);

  useEffect(() => {
    if (isResubmitMode && selectedServices.length === 0) return;
    if (maxRideGroupSize != null && rideGroupSize > maxRideGroupSize) {
      setRideGroupSize(maxRideGroupSize);
    }
  }, [maxRideGroupSize, isResubmitMode, selectedServices.length]);

  // Fetches which dates in the visible 30-day range are actually
  // blocked for the currently selected services, so the date grid can
  // gray them out before the tourist ever taps one — rather than only
  // finding out after Submit. Re-fires whenever the actual set of
  // selected services changes (compared by joined ids, since the
  // `dates` array itself is recomputed fresh every render and isn't a
  // stable dependency).
  const selectedServiceIds = selectedServices.map(s => s.id).join(',');
  const selectedIdSet = useMemo(() => new Set(selectedServices.map(s => s.id)), [selectedServices]);
  useEffect(() => {
    if (selectedServices.length === 0) { setBlockedDates(new Set()); return; }
    let cancelled = false;
    setCheckingAvailability(true);
    (async () => {
      try {
        const rangeDates = getAvailableDates(30).filter(d => {
          const diffDays = Math.ceil((d.getTime() - Date.now()) / 86400000);
          return diffDays >= MIN_LEAD_DAYS;
        });
        if (rangeDates.length === 0) return;
        const res = await bookingApi.checkServiceAvailabilityRange({
          service_ids: selectedServices.map(s => s.id),
          start_date: fmtDate(rangeDates[0]),
          end_date: fmtDate(rangeDates[rangeDates.length - 1]),
        });
        if (!cancelled) {
          const blocked = new Set<string>(res.data?.blocked_dates ?? []);
          setBlockedDates(blocked);
          setPartiallyBlockedMorningDates(new Set<string>(res.data?.partially_blocked_morning_dates ?? []));
          setPartiallyBlockedAfternoonDates(new Set<string>(res.data?.partially_blocked_afternoon_dates ?? []));
          // A previously-picked date can become blocked if the
          // tourist goes back and adds another conflicting service —
          // clear it rather than silently letting Submit fail on a
          // date the grid itself now shows as unavailable. Functional
          // update reads the actual current value rather than a
          // possibly-stale one captured when this effect was created.
          setSelectedDate(prev => (prev && blocked.has(prev)) ? '' : prev);
        }
      } catch {
        // Advisory only — if this fails, dates just show as
        // selectable, matching the previous behavior. Submit still
        // does the real, authoritative check.
        if (!cancelled) setBlockedDates(new Set());
      } finally {
        if (!cancelled) setCheckingAvailability(false);
      }
    })();
    return () => { cancelled = true; };
  }, [selectedServiceIds]);

  // Re-checks specifically for the picked start_time whenever it (or
  // the date, or the selected services) changes — catches the case
  // blockedDates above can't: a date can correctly show as available
  // overall (afternoon free) while the specific time the tourist just
  // picked is still blocked (that time falls in the blocked morning).
  useEffect(() => {
    if (!needsStartTime || !effectiveTransportDate || selectedServices.length === 0) {
      setTimeConflictNames(null);
      return;
    }
    const transportServicesOnly = selectedServices.filter(isTransportService);
    if (transportServicesOnly.length === 0) {
      setTimeConflictNames(null);
      return;
    }
    let cancelled = false;
    (async () => {
      try {
        const res = await bookingApi.checkServiceAvailability({
          service_ids: transportServicesOnly.map(s => s.id),
          booking_date: effectiveTransportDate,
          start_time: startTime,
        });
        if (cancelled) return;
        const conflicting = (res.data?.services ?? [])
          .filter((s: any) => !s.available)
          .map((s: any) => s.name);
        setTimeConflictNames(conflicting.length > 0 ? conflicting : null);
      } catch {
        // Advisory only, same reasoning as the blockedDates check above
        // — a failure here just means no proactive warning shows; the
        // real, authoritative check still happens at Submit.
        if (!cancelled) setTimeConflictNames(null);
      }
    })();
    return () => { cancelled = true; };
  }, [needsStartTime, effectiveTransportDate, startTime, selectedServiceIds]);

  // Fetches whether morning/afternoon are actually free the moment a
  // date is picked — lets the time chips within a blocked half be
  // disabled proactively, and auto-selects the first available time so
  // the tourist isn't left having to figure out which ones are safe to
  // tap themselves.
  useEffect(() => {
    if (!needsStartTime || !effectiveTransportDate || selectedServices.length === 0) {
      setPeriodAvail({ morning: true, afternoon: true });
      return;
    }
    let cancelled = false;
    (async () => {
      try {
        const res = await bookingApi.checkServicePeriodAvailability({
          service_ids: selectedServices.map(s => s.id),
          booking_date: effectiveTransportDate,
        });
        if (cancelled) return;
        const morning = res.data?.morning_available ?? true;
        const afternoon = res.data?.afternoon_available ?? true;
        setPeriodAvail({ morning, afternoon });

        // Auto-select the first available time if the currently picked
        // one (or the default) now falls in a blocked half.
        const currentIsMorning = startTime < '12:00';
        const currentBlocked = (currentIsMorning && !morning) || (!currentIsMorning && !afternoon);
        if (currentBlocked) {
          if (morning) setStartTime('06:00');
          else if (afternoon) setStartTime('12:00');
        }
      } catch {
        // Advisory only — a failure here just means no proactive
        // disabling shows; the real, authoritative check still happens
        // via the existing timeConflictNames check and at Submit.
        if (!cancelled) setPeriodAvail({ morning: true, afternoon: true });
      }
    })();
    return () => { cancelled = true; };
  }, [needsStartTime, effectiveTransportDate, selectedServiceIds]);

  // Enforces at most one transportation service and one accommodation
  // service selected at a time — matches the backend's own rule
  // (ServiceOnlyBookingController rejects more than one transport
  // service at submit time), but catching it HERE means the tourist
  // finds out immediately, at the point of selection, rather than
  // after going through the entire date/time/summary flow only to hit
  // a rejection on the final Submit tap. A combined booking can still
  // have exactly one of each (transport + accommodation together) —
  // this only blocks a SECOND of the same type.
  const toggleService = (svc: Service) => {
    const alreadySelected = selectedServices.find(s => s.id === svc.id);
    if (alreadySelected) {
      setSelectedServices(prev => prev.filter(s => s.id !== svc.id));
      return;
    }

    const isTransport = isTransportService(svc);
    const isAccommodation = isAccommodationService(svc);
    const conflicting = isTransport
      ? selectedServices.find(isTransportService)
      : isAccommodation
        ? selectedServices.find(isAccommodationService)
        : undefined;

    if (conflicting) {
      Alert.alert(
        isTransport ? 'Only One Ride at a Time' : 'Only One Stay at a Time',
        `You can only book ${isTransport ? 'one transportation service' : 'one accommodation'} per booking. Replace "${conflicting.name}" with "${svc.name}"?`,
        [
          { text: 'Cancel', style: 'cancel' },
          {
            text: 'Replace',
            onPress: () => setSelectedServices(prev => [...prev.filter(s => s.id !== conflicting.id), svc]),
          },
        ]
      );
      return;
    }

    setSelectedServices(prev => [...prev, svc]);
  };

  // Sum across every selected service's exact price — matches the
  // same sum ServiceOnlyBookingController computes server-side.
  // Transportation is the one exception: its `price` field is always
  // null, so its cost comes from base_fare + (price_per_km × the
  // picked route's distance) instead — 0 until a route is actually
  // picked, since there's genuinely no fare to show before then.
  const computeTotal = () => selectedServices.reduce((sum, s) => {
    if (isTransportService(s)) {
      if (!routeResult) return sum;
      // Explicit Number() conversion — Laravel's decimal cast returns
      // these as strings (e.g. "30.00"), confirmed directly via Tinker
      // earlier this session. String + number arithmetic in JS doesn't
      // reliably add — this was producing "₱NaN" in the summary box.
      return sum + Number(s.base_fare ?? 0) + Number(s.price_per_km ?? 0) * routeResult.distanceKm;
    }
    if (isAccommodationService(s)) {
      return sum + Number(s.price ?? 0) * nights;
    }
    return sum + Number(s.price ?? 0);
  }, 0);
  const downpayment  = () => Math.round(computeTotal() * 0.20); // 20%, not 10% — matches the real backend rate
  // Estimate only — the real, exact fee is authoritatively computed by
  // the backend at actual payment time (once approved), using
  // whatever the live PayMongo QR Ph rate is then. Shown here purely
  // so the tourist isn't surprised later by a slightly higher charge
  // than the raw 20% figure alone would suggest.
  const QRPH_FEE_RATE_ESTIMATE = 0.015;
  const estimatedServiceFee = () => Math.round((downpayment() / (1 - QRPH_FEE_RATE_ESTIMATE) - downpayment()) * 100) / 100;
  const estimatedTotalCharge = () => Math.round((downpayment() + estimatedServiceFee()) * 100) / 100;

  const handleSubmit = async () => {
    if (selectedServices.length === 0 || !selectedDate) return;
    if (needsRoute && !routeResult) {
      Alert.alert('Route Required', 'Please pick a pickup and destination for the transportation service before submitting.');
      return;
    }
    if (needsDateRange && !checkOutDate) {
      Alert.alert('Check-out Required', 'Please pick a check-out date for your stay before submitting.');
      return;
    }
    if (timeConflictNames) {
      Alert.alert('Time Not Available', `${timeConflictNames.join(', ')} ${timeConflictNames.length === 1 ? 'is' : 'are'} not available at this time. Please pick a different time or date.`);
      return;
    }

    // Resubmit mode only — if the tourist actually changed the date
    // AND the booking's OTHER service is already approved, that
    // approval was based on dates that no longer hold. Ask before
    // proceeding, rather than either silently leaving the mismatch or
    // silently forcing a reset the tourist never agreed to.
    if (isResubmitMode && otherApprovedService && originalDates) {
      // Checks specifically the fields that belong to the OTHER
      // service, based on its own type — not a generic "did any date
      // change" check, since the main service being resubmitted is
      // ALSO on this same form now and its fields are expected to
      // change (that's the whole point of resubmitting it).
      // Compares each field relevant to the other service's own type
      // against what it originally was — all fields on both sides are
      // now consistently timezone-corrected (see the fetch effect
      // above), so this only flags a genuine, real change.
      const otherChanged = otherApprovedService.is_transport
        ? (needsRoute ? effectiveTransportDate : '') !== originalDates.transportDate
          || startTime !== originalDates.startTime
          || (originalDates.rideGroupSize != null && rideGroupSize !== originalDates.rideGroupSize)
          || (routeResult?.distanceKm ?? null) !== originalDates.distanceKm
        : selectedDate !== originalDates.date
          || (checkOutDate || '') !== (originalDates.endDate || '')
          || groupSize !== originalDates.groupSize;

      if (otherChanged) {
        Alert.alert(
          'Update the Other Service Too?',
          `${otherApprovedService.service_name} is already approved, but something about it changed here. Would you like to update it to match as well? It'll need the provider's approval again.`,
          [
            { text: 'Cancel', style: 'cancel' },
            {
              text: 'No, Leave It',
              onPress: () => { setSyncOtherServiceDate(false); performResubmit(false); },
            },
            {
              text: 'Yes, Update It Too',
              onPress: () => { setSyncOtherServiceDate(true); performResubmit(true); },
            },
          ]
        );
        return;
      }
    }

    performResubmit(syncOtherServiceDate);
  };

  const performResubmit = async (syncOther: boolean) => {
    setSubmitting(true);
    try {
      const routeJson = routeResult ? JSON.stringify({
        pickup: routeResult.pickup,
        destination: routeResult.destination,
        distance_km: routeResult.distanceKm,
        duration_min: routeResult.durationMin,
      }) : null;

      if (isResubmitMode) {
        // Resubmits with whatever the tourist adjusted here — only the
        // fields that are actually meaningful for this one service are
        // sent; the backend only updates fields it actually receives.
        // Both services are pre-selected together on this same screen
        // (see the pre-selection effect), so these fields already
        // correctly represent both — needsDateRange/needsRoute/
        // isCombinedBooking are all derived from selectedServices,
        // which includes the other service too when relevant.
        await bookingApi.resubmitService(resubmitBookingId!, resubmitServiceId!, {
          booking_date:    selectedDate,
          end_date:        needsDateRange ? (checkOutDate || null) : null,
          transport_date:  needsRoute ? effectiveTransportDate : null,
          start_time:      startTime,
          group_size:      groupSize,
          ride_group_size: isCombinedBooking ? rideGroupSize : null,
          distance_km:     routeResult?.distanceKm ?? null,
          meeting_point:   routeJson,
          also_reset_service_id: syncOther ? otherApprovedService?.service_id : null,
        });

        router.replace({
          pathname: '/(tourist)/bookings/BookingDetailScreen',
          params: { id: resubmitBookingId },
        } as any);
        return;
      }

      const res = await bookingApi.createServiceOnly({
        service_ids:  selectedServices.map(s => s.id),
        booking_date: selectedDate,
        end_date:     needsDateRange ? (checkOutDate || null) : null,
        transport_date: needsRoute ? effectiveTransportDate : null,
        start_time:   startTime,
        group_size:   groupSize,
        ride_group_size: isCombinedBooking ? rideGroupSize : null,
        notes:        notes || null,
        distance_km:  routeResult?.distanceKm ?? null,
        // Reuses meeting_point (confirmed unused for service_only
        // bookings) to carry the actual pickup/destination coordinates
        // and duration — this was previously never saved anywhere at
        // all, meaning the route the tourist picked was completely
        // lost the moment the booking was created. No migration for
        // this, deliberately — see the provider's "View Route" button
        // that reads this same field back.
        meeting_point: routeJson,
      });

      // No payment happens here — the booking is created as 'pending'
      // and waits for provider approval first (see
      // ServiceOnlyBookingController::store()). Payment only becomes
      // possible once a provider accepts, via a separate screen/step
      // calling createPaymentLink for this booking's id — not part of
      // this screen's flow.
      router.replace({
        pathname: '/(tourist)/bookings/BookingSuccessScreen',
        params: { pendingApproval: '1' },
      } as any);

    } catch (e: any) {
      // ServiceOnlyBookingController returns a 'conflicts' array on a
      // 422 when a service isn't available on the chosen date — surface
      // that specifically rather than just the generic message, so the
      // tourist knows WHICH service to fix rather than guessing.
      const conflicts = e?.response?.data?.conflicts;
      if (conflicts?.length) {
        const names = conflicts.map((c: any) => c.name).join(', ');
        Alert.alert('Not Available', `${names} ${conflicts.length === 1 ? 'is' : 'are'} not available on this date. Please pick a different date or remove ${conflicts.length === 1 ? 'it' : 'them'}.`);
      } else {
        // Same protection as AddServiceScreen.tsx/EditServiceScreen.tsx
        // — a validation error (422) already has a clean, user-facing
        // message; anything else (especially a raw database exception
        // like the earlier SQLSTATE bug) should never be shown to the
        // tourist directly.
        const isValidationError = e?.response?.status === 422;
        const rawMessage = e?.response?.data?.message ?? '';
        const looksLikeRawError = /SQLSTATE|Illuminate\\|Symfony\\/.test(rawMessage);

        Alert.alert(
          'Booking Failed',
          isValidationError && !looksLikeRawError
            ? rawMessage || 'Please check your entries and try again.'
            : 'Something went wrong while submitting. Please check your entries and try again.'
        );
      }
    } finally { setSubmitting(false); }
  };

  // ── Step 1: Services (multi-select) ────────────────────────
  const renderServices = () => (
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
          <Text style={{ fontSize: 48 }}>🛠️</Text>
          <Text style={s2.emptyTitle}>No services available</Text>
        </View>
      }
      renderItem={({ item }) => {
        const isSelected = selectedIdSet.has(item.id);
        return (
          <TouchableOpacity
            style={[s2.svcCard, isSelected && s2.svcCardActive]}
            onPress={() => toggleService(item)}
            activeOpacity={0.85}
          >
            {item.image_url
              ? <Image source={{ uri: item.image_url }} style={s2.svcImg} contentFit="cover" cachePolicy="memory-disk" recyclingKey={item.id} />
              : <View style={[s2.svcImg, s2.svcImgPlaceholder]}><Text style={{ fontSize: 28 }}>🛠️</Text></View>
            }
            <View style={s2.svcBody}>
              <Text style={[s2.svcName, isSelected && { color: T.teal }]} numberOfLines={1}>{item.name}</Text>
              {item.provider_name && <Text style={s2.svcProvider}>By {item.provider_name}</Text>}
              {item.average_rating != null && (
                <View style={s2.svcMeta}>
                  <Ionicons name="star" size={11} color="#fbbf24" />
                  <Text style={s2.svcMetaTxt}>{item.average_rating.toFixed(1)} ({item.review_count})</Text>
                </View>
              )}
              {item.category && (
                <View style={s2.svcMeta}>
                  <Ionicons name="grid-outline" size={11} color={T.ink3} />
                  <Text style={s2.svcMetaTxt}>{item.category}</Text>
                </View>
              )}
              <Text style={s2.svcPrice}>
                {isTransportService(item)
                  ? formatServicePriceLabel(item)
                  : `${formatPeso(item.price ?? 0)}${item.unit ? ` / ${item.unit}` : ''}`
                }
              </Text>
            </View>
            <View style={s2.svcRight}>
              <TouchableOpacity style={s2.detailBtn} onPress={() => setPreviewService(item)}>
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
        selectedServices.length > 0 ? (
          <TouchableOpacity style={s2.nextBtn} onPress={() => setStep('datetime')}>
            <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
              <Text style={s2.nextBtnTxt}>Continue with {selectedServices.length} service{selectedServices.length > 1 ? 's' : ''}</Text>
              <Ionicons name="arrow-forward" size={18} color={T.white} />
            </LinearGradient>
          </TouchableOpacity>
        ) : null
      }
    />
  );

  // ── Step 2: Date & Time ───────────────────────────────────
  // NOTE: this shows the total combined price and a simple date grid.
  // It does NOT yet show per-service availability conflicts (the
  // "date works for some services but not others" UX) — that's real
  // remaining work, calling the new checkAvailability endpoint, tracked
  // separately rather than folded into this pass.
  const renderDateTime = () => (
    <ScrollView contentContainerStyle={[s2.list, { gap: 16 }]} showsVerticalScrollIndicator={false}>
      <View style={s2.selectedBox}>
        <Text style={s2.selectedBoxTitle}>🛠️ Selected Services ({selectedServices.length})</Text>
        {selectedServices.map(sv => (
          <Text key={sv.id} style={s2.selectedBoxItem}>
            {sv.name} — {isTransportService(sv)
              ? (routeResult ? formatPeso(Number(sv.base_fare ?? 0) + Number(sv.price_per_km ?? 0) * routeResult.distanceKm) : 'Pick a route below')
              : isAccommodationService(sv)
                ? (checkOutDate ? `${formatPeso(Number(sv.price ?? 0) * nights)} (${nights} night${nights !== 1 ? 's' : ''})` : 'Pick check-out above')
                : formatPeso(Number(sv.price ?? 0))
            }
          </Text>
        ))}
      </View>

      {/* Resubmit mode only — shows the OTHER service's already-
          approved date visibly throughout, so the tourist can easily
          compare it against whatever they're changing here, rather
          than only finding out about a potential mismatch via the
          confirmation alert at submit time. */}
      {isResubmitMode && otherApprovedService && (
        <View style={s2.approvedInfoBox}>
          <Text style={s2.approvedInfoTitle}>
            ✓ {otherApprovedService.service_name} is already approved
          </Text>
          <Text style={s2.approvedInfoHint}>
            It's included below too, so you can review or adjust its own date, time, or group size right here. Changing anything about it will ask the provider to approve it again.
          </Text>
        </View>
      )}

      {needsRoute && (
        <View>
          <Text style={s2.fieldLabel}>Pickup & Destination <Text style={{ color: T.coral }}>*</Text></Text>
          <Text style={s2.fieldSub}>Required for transportation — fare is calculated from the actual route distance</Text>
          <TouchableOpacity
            style={[s2.routeBtn, routeResult && s2.routeBtnDone]}
            onPress={() => setRoutePickerVisible(true)}
          >
            <Ionicons name={routeResult ? 'checkmark-circle' : 'navigate-outline'} size={18} color={routeResult ? T.white : T.coral} />
            <Text style={[s2.routeBtnTxt, routeResult && { color: T.white }]}>
              {routeResult
                ? `${routeResult.distanceKm.toFixed(1)} km · ${routeResult.durationMin} min · Tap to change`
                : 'Pick Pickup & Destination'
              }
            </Text>
          </TouchableOpacity>
        </View>
      )}

      <Text style={s2.fieldLabel}>Select Date <Text style={{ color: T.coral }}>*</Text></Text>
      <Text style={s2.fieldSub}>
        Must be at least {MIN_LEAD_DAYS} days ahead, for provider approval
        {checkingAvailability ? ' · checking availability…' : ''}
      </Text>

      {needsDateRange && (
        <>
          {isCombinedBooking && <Text style={s2.sectionHeader}>🏨 Your Stay</Text>}
          <Text style={s2.fieldLabel}>How many nights?</Text>
          <Text style={s2.fieldSub}>Up to 7 nights per stay</Text>
          <View style={s2.counterRow}>
            <TouchableOpacity
              style={s2.counterBtn}
              onPress={() => {
                const newVal = Math.max(1, nightsWanted - 1);
                // Shrinking an already-valid range to fewer nights from
                // the same start can never newly fail (it's a strict
                // subset of already-confirmed-free dates) — safe to
                // commit unconditionally.
                setNightsWanted(newVal);
                if (selectedDate) tryStartRange(selectedDate, newVal, { silent: true });
              }}
            >
              <Ionicons name="remove" size={20} color={T.coral} />
            </TouchableOpacity>
            <Text style={s2.counterVal}>{nightsWanted}</Text>
            <TouchableOpacity
              style={[s2.counterBtn, nightsWanted >= 7 && { opacity: 0.4 }]}
              onPress={() => {
                const newVal = Math.min(7, nightsWanted + 1);
                // Growing the range CAN genuinely fail if the extra
                // night is blocked — only commit the new count if
                // validation actually succeeds (or nothing's selected
                // yet), so the stepper's number never shows a value the
                // actual selected range doesn't match.
                if (!selectedDate) { setNightsWanted(newVal); return; }
                if (tryStartRange(selectedDate, newVal)) setNightsWanted(newVal);
              }}
              disabled={nightsWanted >= 7}
            >
              <Ionicons name="add" size={20} color={T.coral} />
            </TouchableOpacity>
            <Text style={s2.counterUnit}>night{nightsWanted !== 1 ? 's' : ''}</Text>
          </View>

          <Text style={s2.fieldSub}>
            {!checkOutDate
              ? `Tap a check-in date below — we'll check if all ${nightsWanted} night${nightsWanted !== 1 ? 's' : ''} are available`
              : `Check-in ${displayDate(selectedDate)} → Check-out ${displayDate(checkOutDate)} · tap a new date to change`}
          </Text>
        </>
      )}

      <View style={s2.dateGrid}>
        {dates.map(d => {
          const str = fmtDate(d);
          const isBlocked = blockedDates.has(str);
          const isWeekend = d.getDay() === 0 || d.getDay() === 6;

          const isCheckIn  = needsDateRange && selectedDate === str;
          const isCheckOut = needsDateRange && checkOutDate === str;
          const isInRange  = needsDateRange && selectedDate && checkOutDate
            && str > selectedDate && str < checkOutDate;
          const isSelected = !needsDateRange && selectedDate === str;

          const isMorningBlocked   = partiallyBlockedMorningDates.has(str);
          const isAfternoonBlocked = partiallyBlockedAfternoonDates.has(str);
          // Advisory only, unlike isBlocked — the date is still
          // genuinely bookable (one half remains free), just visually
          // flagged so the tourist knows before tapping in. Suppressed
          // once the date is actually the active selection — the solid
          // selected-state color should take priority at that point,
          // and layering the (light) gradient on top of that dark
          // background was making the (white) selected text invisible.
          const isPartial = !isBlocked && !isSelected && !isCheckIn && !isCheckOut
            && (isMorningBlocked || isAfternoonBlocked);

          const handlePress = () => {
            if (isBlocked) return;
            if (!needsDateRange) { setSelectedDate(str); return; }
            tryStartRange(str, nightsWanted);
          };

          return (
            <TouchableOpacity
              key={str}
              style={[
                s2.dateChip,
                isWeekend && !isSelected && !isCheckIn && !isCheckOut && !isInRange && !isBlocked && s2.dateChipWeekend,
                isSelected && s2.dateChipActive,
                isCheckIn && s2.dateChipCheckIn,
                isCheckOut && s2.dateChipCheckOut,
                isInRange && s2.dateChipInRange,
                isBlocked && s2.dateChipBlocked,
              ]}
              onPress={handlePress}
              activeOpacity={isBlocked ? 1 : 0.8}
              disabled={isBlocked}
            >
              {isPartial && (
                <LinearGradient
                  colors={isMorningBlocked
                    ? ['#e5e5e5', '#e5e5e5', T.white, T.white]   // morning (earlier/left) faded
                    : [T.white, T.white, '#e5e5e5', '#e5e5e5']} // afternoon (later/right) faded
                  locations={[0, 0.5, 0.5, 1]}
                  start={{ x: 0, y: 0 }}
                  end={{ x: 1, y: 0 }}
                  style={[StyleSheet.absoluteFillObject, { borderRadius: 8.5, overflow: 'hidden' }]}
                />
              )}
              {(isCheckIn || isCheckOut) && (
                <View style={s2.dateChipBadge}>
                  <Text style={s2.dateChipBadgeTxt}>{isCheckIn ? 'IN' : 'OUT'}</Text>
                </View>
              )}
              <Text style={[s2.dateChipDay, isCheckIn && s2.dateChipTxtActive, isSelected && s2.dateChipTxtActive, isBlocked && s2.dateChipTxtBlocked]}>{d.toLocaleDateString('en-PH', { weekday: 'short' })}</Text>
              <Text style={[s2.dateChipNum, isCheckIn && s2.dateChipTxtActive, isSelected && s2.dateChipTxtActive, isBlocked && s2.dateChipTxtBlocked]}>{d.getDate()}</Text>
              <Text style={[s2.dateChipMon, isCheckIn && s2.dateChipTxtActive, isSelected && s2.dateChipTxtActive, isBlocked && s2.dateChipTxtBlocked]}>{d.toLocaleDateString('en-PH', { month: 'short' })}</Text>
            </TouchableOpacity>
          );
        })}
      </View>

      {needsDateRange && (
        <View style={s2.legendRow}>
          <View style={s2.legendItem}><View style={[s2.legendDot, s2.dateChipCheckIn]} /><Text style={s2.legendTxt}>Check-in</Text></View>
          <View style={s2.legendItem}><View style={[s2.legendDot, s2.dateChipInRange]} /><Text style={s2.legendTxt}>Stay nights</Text></View>
          <View style={s2.legendItem}><View style={[s2.legendDot, s2.dateChipCheckOut]} /><Text style={s2.legendTxt}>Check-out</Text></View>
          <View style={s2.legendItem}><View style={[s2.legendDot, s2.dateChipBlocked]} /><Text style={s2.legendTxt}>Unavailable</Text></View>
        </View>
      )}

      {needsStartTime && (
        <View style={s2.legendRow}>
          <View style={s2.legendItem}>
            <LinearGradient
              colors={[T.white, T.white, '#e5e5e5', '#e5e5e5']}
              locations={[0, 0.5, 0.5, 1]}
              start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
              style={[s2.legendDot, { borderRadius: 4 }]}
            />
            <Text style={s2.legendTxt}>Half-day booked</Text>
          </View>
          <View style={s2.legendItem}><View style={[s2.legendDot, s2.dateChipBlocked]} /><Text style={s2.legendTxt}>Fully booked</Text></View>
        </View>
      )}

      {needsStartTime && (
        <>
          {isCombinedBooking && <Text style={s2.sectionHeader}>🚗 Your Ride</Text>}

          {isCombinedBooking && (
            <>
              <Text style={s2.fieldLabel}>Which day of your stay?</Text>
              <Text style={s2.fieldSub}>Defaults to check-in — includes check-out day too, for a departure ride</Text>
              <View style={s2.dateGrid}>
                {(() => {
                  const stayDays: string[] = [];
                  if (selectedDate && checkOutDate) {
                    let cursor = new Date(selectedDate);
                    // Includes check-out itself, not just the nights of
                    // the stay — a tourist should be able to book a
                    // departure ride the morning they actually leave.
                    const end = new Date(checkOutDate);
                    while (cursor <= end) {
                      stayDays.push(fmtDate(cursor));
                      cursor = new Date(cursor.getTime() + 86400000);
                    }
                  }
                  return stayDays.map(str => {
                    const isPicked = effectiveTransportDate === str;
                    const d = new Date(str);
                    return (
                      <TouchableOpacity
                        key={str}
                        style={[s2.dateChip, isPicked && s2.dateChipActive]}
                        onPress={() => setTransportDate(str)}
                        activeOpacity={0.8}
                      >
                        <Text style={[s2.dateChipDay, isPicked && s2.dateChipTxtActive]}>{d.toLocaleDateString('en-PH', { weekday: 'short' })}</Text>
                        <Text style={[s2.dateChipNum, isPicked && s2.dateChipTxtActive]}>{d.getDate()}</Text>
                        <Text style={[s2.dateChipMon, isPicked && s2.dateChipTxtActive]}>{d.toLocaleDateString('en-PH', { month: 'short' })}</Text>
                      </TouchableOpacity>
                    );
                  });
                })()}
              </View>
            </>
          )}

          <Text style={s2.fieldLabel}>Start Time</Text>
          <Text style={s2.fieldSub}>Departure time for your transportation service</Text>

          <View style={s2.periodLabelRow}>
            <Text style={s2.periodLabel}>☀️ Morning</Text>
            {!periodAvail.morning && <Text style={s2.periodNotAvTxt}>Not available</Text>}
          </View>
          <View style={s2.timeRow}>
            {['06:00','07:00','08:00','09:00','10:00','11:00'].map(t => (
              <TouchableOpacity
                key={t}
                style={[s2.timeChip, startTime === t && s2.timeChipActive, !periodAvail.morning && s2.timeChipDisabled]}
                onPress={() => { if (periodAvail.morning) setStartTime(t); }}
                disabled={!periodAvail.morning}
              >
                <Text style={[s2.timeChipTxt, startTime === t && { color: T.white }, !periodAvail.morning && s2.timeChipTxtDisabled]}>{t}</Text>
              </TouchableOpacity>
            ))}
          </View>

          <View style={[s2.periodLabelRow, { marginTop: 10 }]}>
            <Text style={s2.periodLabel}>🌤️ Afternoon</Text>
            {!periodAvail.afternoon && <Text style={s2.periodNotAvTxt}>Not available</Text>}
          </View>
          <View style={s2.timeRow}>
            {['12:00','13:00','14:00','15:00','16:00'].map(t => (
              <TouchableOpacity
                key={t}
                style={[s2.timeChip, startTime === t && s2.timeChipActive, !periodAvail.afternoon && s2.timeChipDisabled]}
                onPress={() => { if (periodAvail.afternoon) setStartTime(t); }}
                disabled={!periodAvail.afternoon}
              >
                <Text style={[s2.timeChipTxt, startTime === t && { color: T.white }, !periodAvail.afternoon && s2.timeChipTxtDisabled]}>{t}</Text>
              </TouchableOpacity>
            ))}
          </View>

          {timeConflictNames && (
            <View style={s2.timeConflictBox}>
              <Ionicons name="warning-outline" size={16} color="#d97706" />
              <Text style={s2.timeConflictTxt}>
                {timeConflictNames.join(', ')} {timeConflictNames.length === 1 ? 'is' : 'are'} not available at this time — try a different time or date.
              </Text>
            </View>
          )}
        </>
      )}

      <Text style={s2.fieldLabel}>{isCombinedBooking ? 'How many are staying?' : 'Group Size'}</Text>
      {stayServicesWithCap.length > 0 && (
        <View style={{ marginBottom: 2 }}>
          {stayServicesWithCap.map(s => (
            <Text key={s.id} style={s2.fieldSub}>
              Max {s.max_passengers} {s.max_passengers !== 1 ? 'people' : 'person'} for {s.name}
            </Text>
          ))}
        </View>
      )}
      {!isCombinedBooking && rideServicesWithCap.length > 0 && (
        <View style={{ marginBottom: 2 }}>
          {rideServicesWithCap.map(s => (
            <Text key={s.id} style={s2.fieldSub}>
              Max {s.max_passengers} {s.max_passengers !== 1 ? 'people' : 'person'} for {s.name}
            </Text>
          ))}
        </View>
      )}
      <View style={s2.counterRow}>
        <TouchableOpacity style={s2.counterBtn} onPress={() => setGroupSize(v => Math.max(1, v - 1))}>
          <Ionicons name="remove" size={20} color={T.coral} />
        </TouchableOpacity>
        <Text style={s2.counterVal}>{groupSize}</Text>
        <TouchableOpacity
          style={[s2.counterBtn, maxGroupSize != null && groupSize >= maxGroupSize && { opacity: 0.4 }]}
          onPress={() => setGroupSize(v => maxGroupSize != null ? Math.min(maxGroupSize, v + 1) : v + 1)}
          disabled={maxGroupSize != null && groupSize >= maxGroupSize}
        >
          <Ionicons name="add" size={20} color={T.coral} />
        </TouchableOpacity>
        <Text style={s2.counterUnit}>persons</Text>
      </View>

      {isCombinedBooking && (
        <>
          <Text style={[s2.fieldLabel, { marginTop: 14 }]}>How many are riding?</Text>
          {rideServicesWithCap.length > 0 && (
            <View style={{ marginBottom: 2 }}>
              {rideServicesWithCap.map(s => (
                <Text key={s.id} style={s2.fieldSub}>
                  Max {s.max_passengers} {s.max_passengers !== 1 ? 'people' : 'person'} for {s.name}
                </Text>
              ))}
            </View>
          )}
          <Text style={s2.fieldSub}>Can be fewer than your stay group — not everyone has to ride</Text>
          <View style={s2.counterRow}>
            <TouchableOpacity style={s2.counterBtn} onPress={() => setRideGroupSize(v => Math.max(1, v - 1))}>
              <Ionicons name="remove" size={20} color={T.coral} />
            </TouchableOpacity>
            <Text style={s2.counterVal}>{rideGroupSize}</Text>
            <TouchableOpacity
              style={[s2.counterBtn, maxRideGroupSize != null && rideGroupSize >= maxRideGroupSize && { opacity: 0.4 }]}
              onPress={() => setRideGroupSize(v => maxRideGroupSize != null ? Math.min(maxRideGroupSize, v + 1) : v + 1)}
              disabled={maxRideGroupSize != null && rideGroupSize >= maxRideGroupSize}
            >
              <Ionicons name="add" size={20} color={T.coral} />
            </TouchableOpacity>
            <Text style={s2.counterUnit}>persons</Text>
          </View>
        </>
      )}

      <Text style={s2.fieldLabel}>Notes (Optional)</Text>
      <TextInput
        style={[s2.textInput, { minHeight: 72, textAlignVertical: 'top' }]}
        value={notes}
        onChangeText={setNotes}
        placeholder="Any special requests…"
        placeholderTextColor={T.ink3}
        multiline
      />

      <TouchableOpacity
        style={[s2.nextBtn, (!selectedDate || (needsRoute && !routeResult) || (needsDateRange && !checkOutDate) || !!timeConflictNames) && { opacity: 0.5 }]}
        disabled={!selectedDate || (needsRoute && !routeResult) || (needsDateRange && !checkOutDate) || !!timeConflictNames}
        onPress={() => setStep('summary')}
      >
        <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
          <Text style={s2.nextBtnTxt}>Review Summary</Text>
          <Ionicons name="arrow-forward" size={18} color={T.white} />
        </LinearGradient>
      </TouchableOpacity>
    </ScrollView>
  );

  // ── Step 3: Summary ───────────────────────────────────────
  // Payment method choice removed — service-only bookings don't pay at
  // submission time at all anymore. They're created as 'pending' and
  // wait for provider approval; payment (20% downpayment via PayMongo)
  // only happens afterward, on a separate screen not part of this flow.
  const renderSummary = () => (
    <ScrollView contentContainerStyle={[s2.list, { gap: 12 }]} showsVerticalScrollIndicator={false}>
      <Text style={s2.summaryHeading}>📋 Booking Summary</Text>

      <View style={s2.summarySection}>
        <Text style={s2.summarySectionTitle}>Services ({selectedServices.length})</Text>
        {selectedServices.map(sv => (
          <View key={sv.id} style={s2.summaryRow}>
            <Text style={s2.summaryLabel}>{sv.name}</Text>
            <Text style={s2.summaryVal}>
              {isTransportService(sv) && routeResult
                ? formatPeso(Number(sv.base_fare ?? 0) + Number(sv.price_per_km ?? 0) * routeResult.distanceKm)
                : isAccommodationService(sv)
                  ? `${formatPeso(Number(sv.price ?? 0) * nights)} (${nights} night${nights !== 1 ? 's' : ''})`
                  : formatPeso(Number(sv.price ?? 0))
              }
            </Text>
          </View>
        ))}
        {needsDateRange && checkOutDate && (
          <Text style={s2.summaryLabel}>
            Check-in {displayDate(selectedDate)} → Check-out {displayDate(checkOutDate)}
          </Text>
        )}
        {isCombinedBooking && effectiveTransportDate !== selectedDate && (
          <Text style={s2.summaryLabel}>
            Ride on {displayDate(effectiveTransportDate)}
          </Text>
        )}
        {transportService && routeResult && (
          <Text style={s2.summaryLabel}>
            {routeResult.distanceKm.toFixed(1)} km route · {routeResult.durationMin} min
          </Text>
        )}
      </View>

      <View style={s2.summarySection}>
        <Text style={s2.summarySectionTitle}>Schedule</Text>
        <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Date</Text><Text style={s2.summaryVal}>{displayDate(selectedDate)}</Text></View>
        {needsStartTime && (
          <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Start Time</Text><Text style={s2.summaryVal}>{startTime}</Text></View>
        )}
        <View style={s2.summaryRow}><Text style={s2.summaryLabel}>{isCombinedBooking ? 'Staying' : 'Group Size'}</Text><Text style={s2.summaryVal}>{groupSize} pax</Text></View>
        {isCombinedBooking && (
          <View style={s2.summaryRow}><Text style={s2.summaryLabel}>Riding</Text><Text style={s2.summaryVal}>{rideGroupSize} pax</Text></View>
        )}
      </View>

      <View style={s2.totalBox}>
        <Text style={s2.totalLabel}>Total Amount</Text>
        <Text style={s2.totalVal}>{formatPeso(computeTotal())}</Text>
        <Text style={s2.totalDown}>20% Downpayment (once approved): {formatPeso(downpayment())}</Text>
        <Text style={s2.totalDown}>+ Service Fee (est.): {formatPeso(estimatedServiceFee())}</Text>
        <Text style={[s2.totalDown, { fontWeight: '800' }]}>You'll be charged (est.): {formatPeso(estimatedTotalCharge())}</Text>
      </View>

      {/* Sets expectations up front about slot conflicts, matching the
          "first to approve + pay wins" resolution rule discussed for
          this flow — so this isn't a surprise if it happens. */}
      <View style={s2.warningNote}>
        <Ionicons name="alert-circle-outline" size={16} color="#c0392b" />
        <Text style={s2.warningNoteTxt}>If another tourist books the same slot, priority goes to whoever gets approved and pays first — not whoever submitted first.</Text>
      </View>

      <View style={s2.waitingNote}>
        <Ionicons name="information-circle-outline" size={16} color={T.teal} />
        <Text style={s2.waitingNoteTxt}>After submitting, each provider has 24 hours to approve or decline. You'll be notified either way.</Text>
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
            // In resubmit mode, 'services' was never a real step at all
            // — the service is fixed, never meant to be re-picked, so
            // there's nothing meaningful to go "back" to there. Back
            // from 'datetime' (where this mode starts) should exit the
            // screen entirely instead, same as it already does for a
            // normal booking's own first step.
            if (step === 'services' || (isResubmitMode && step === 'datetime')) {
              router.back();
              return;
            }
            setStep(step === 'summary' ? 'datetime' : 'services');
          }}
          style={s2.backBtn}
        >
          <Ionicons name="arrow-back" size={22} color={T.white} />
        </TouchableOpacity>
        <Text style={s2.headerTitle}>Service Booking</Text>
        <View style={{ width: 36 }} />
      </LinearGradient>

      <StepBar current={stepIndex} />

      {(loading || (isResubmitMode && !resubmitReady))
        ? <View style={s2.center}><ActivityIndicator size="large" color={T.coral} /></View>
        : step === 'services' ? renderServices()
        : step === 'datetime' ? renderDateTime()
        : renderSummary()
      }

      {/* Service Detail Modal */}
      <Modal visible={!!previewService} transparent animationType="slide" onRequestClose={() => setPreviewService(null)}>
        <View style={md.overlay}>
          <View style={md.sheet}>
            <View style={md.handle} />
            <TouchableOpacity style={md.closeBtn} onPress={() => setPreviewService(null)} activeOpacity={0.8}>
              <Ionicons name="close" size={20} color={T.ink3} />
            </TouchableOpacity>
            <ScrollView>
              {previewService?.image_url && (
                <Image source={{ uri: previewService.image_url }} style={md.heroImg} contentFit="cover" cachePolicy="memory-disk" />
              )}
              <View style={md.body}>
                <Text style={md.title}>{previewService?.name}</Text>
                {previewService?.provider_name && <Text style={md.sub}>By {previewService.provider_name}</Text>}
                {previewService?.average_rating != null && (
                  <View style={{ flexDirection: 'row', alignItems: 'center', gap: 5, marginTop: 4 }}>
                    <Ionicons name="star" size={14} color="#fbbf24" />
                    <Text style={{ fontSize: 13, fontWeight: '800', color: T.ink }}>{previewService.average_rating.toFixed(1)}</Text>
                    <Text style={{ fontSize: 12, color: T.ink3 }}>
                      ({previewService.review_count} review{previewService.review_count !== 1 ? 's' : ''})
                    </Text>
                  </View>
                )}
                {previewService?.description && <Text style={md.desc}>{previewService.description}</Text>}
                <Text style={md.price}>
                  {previewService && isTransportService(previewService)
                    ? formatServicePriceLabel(previewService)
                    : `${formatPeso(previewService?.price ?? 0)}${previewService?.unit ? ` / ${previewService.unit}` : ''}`
                  }
                </Text>
                {previewService?.contact_phone && (
                  <View style={md.contactRow}>
                    <Ionicons name="call-outline" size={14} color={T.teal} />
                    <Text style={md.contactTxt}>{previewService.contact_phone}</Text>
                  </View>
                )}

                {/* Reviews — same style/pattern as the spot review
                    system's review cards, kept minimal here (no
                    pagination/edit/expand, since services don't have
                    the same visit-tracking concept spots do). */}
                <View style={{ marginTop: 16 }}>
                  <Text style={{ fontSize: 15, fontWeight: '800', color: T.ink, marginBottom: 8 }}>
                    💬 Reviews {serviceReviews.length > 0 ? `(${serviceReviews.length})` : ''}
                  </Text>
                  {reviewsLoading ? (
                    <ActivityIndicator size="small" color={T.coral} />
                  ) : serviceReviews.length === 0 ? (
                    <Text style={{ fontSize: 12, color: T.ink3 }}>No reviews yet.</Text>
                  ) : (
                    serviceReviews.map((r: any) => (
                      <View key={r.id} style={{ backgroundColor: T.sand, borderRadius: 12, padding: 12, marginBottom: 8 }}>
                        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, marginBottom: 4 }}>
                          <View style={{ flexDirection: 'row' }}>
                            {[1, 2, 3, 4, 5].map(i => (
                              <Ionicons key={i} name={i <= r.rating ? 'star' : 'star-outline'} size={12} color="#fbbf24" />
                            ))}
                          </View>
                          <Text style={{ fontSize: 12, fontWeight: '700', color: T.ink, flex: 1 }} numberOfLines={1}>
                            {r.is_anonymous ? (r.anonymous_name || 'Anonymous Traveler') : (r.tourist_name || 'Tourist')}
                          </Text>
                          {r.created_at && (
                            <Text style={{ fontSize: 10, color: T.ink3 }}>
                              {new Date(r.created_at).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' })}
                            </Text>
                          )}
                        </View>
                        {r.comment && <Text style={{ fontSize: 12.5, color: T.ink2, lineHeight: 18 }}>{r.comment}</Text>}
                      </View>
                    ))
                  )}
                </View>

                <TouchableOpacity
                  style={s2.nextBtn}
                  onPress={() => { toggleService(previewService!); setPreviewService(null); }}
                >
                  <LinearGradient colors={[T.coral, T.teal]} style={s2.nextBtnGrad} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                    <Text style={s2.nextBtnTxt}>
                      {selectedServices.find(s => s.id === previewService?.id) ? '✓ Remove from Selection' : 'Add to Selection'}
                    </Text>
                  </LinearGradient>
                </TouchableOpacity>
              </View>
            </ScrollView>
          </View>
        </View>
      </Modal>

      <TransportRoutePickerModal
        visible={routePickerVisible}
        onClose={() => setRoutePickerVisible(false)}
        onConfirm={(result) => {
          setRouteResult(result);
          setRoutePickerVisible(false);
        }}
        initialPickup={routeResult?.pickup ?? null}
        initialDestination={routeResult?.destination ?? null}
      />

      {/* Full-screen submitting overlay — a booking submission is a
          meaningful, blocking moment (a real request going to the
          server), not something that should feel like just a spinner
          inside a button. Blocks interaction with the rest of the
          screen entirely while in flight, with a clear label rather
          than a bare spinner with no context. */}
      <Modal visible={submitting} transparent animationType="fade">
        <View style={s2.submitOverlay}>
          <View style={s2.submitCard}>
            <ActivityIndicator size="large" color={T.coral} />
            <Text style={s2.submitTitle}>Submitting your booking…</Text>
            <Text style={s2.submitSub}>This will only take a moment</Text>
          </View>
        </View>
      </Modal>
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
  empty:  { alignItems: 'center', paddingTop: 60, gap: 8 },
  emptyTitle: { fontSize: 17, fontWeight: '700', color: T.ink },

  infoBox:   { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: T.teal + '12', borderRadius: 12, padding: 12, marginBottom: 4 },
  infoTxt:   { flex: 1, fontSize: 12, color: T.teal, fontWeight: '600' },
  infoCount: { fontSize: 13, fontWeight: '800', color: T.coral },

  filterRow:       { marginBottom: 10 },
  routeBtn:        { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.coral, borderRadius: 12, paddingVertical: 14 },
  routeBtnDone:    { backgroundColor: T.coral, borderColor: T.coral },
  routeBtnTxt:     { fontSize: 14, fontWeight: '700', color: T.coral },
  filterChip:      { paddingHorizontal: 14, paddingVertical: 8, borderRadius: 999, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.border },
  filterChipActive:{ backgroundColor: T.coral, borderColor: T.coral },
  filterChipTxt:      { fontSize: 12, fontWeight: '700', color: T.ink3 },
  filterChipTxtActive:{ color: T.white },
  // Vehicle-type sub-filter — visually smaller/subordinate to the main
  // category chips above (teal instead of coral, less padding), so it
  // reads as "a filter within a filter" rather than a second row of
  // equal-weight options.
  filterChipSub:         { paddingHorizontal: 11, paddingVertical: 6, borderRadius: 999, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.border },
  filterChipSubActive:   { backgroundColor: T.teal, borderColor: T.teal },
  filterChipSubTxt:      { fontSize: 11, fontWeight: '600', color: T.ink3 },
  filterChipSubTxtActive:{ color: T.white },

  // Service card
  svcCard:           { flexDirection: 'row', alignItems: 'center', backgroundColor: T.white, borderRadius: 14, overflow: 'hidden', borderWidth: 1.5, borderColor: T.border },
  svcCardActive:     { borderColor: T.teal },
  svcImg:            { width: 80, height: 80 },
  svcImgPlaceholder: { backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  svcBody:           { flex: 1, padding: 10, gap: 3 },
  svcName:           { fontSize: 14, fontWeight: '700', color: T.ink },
  svcProvider:       { fontSize: 11, color: T.ink3 },
  svcMeta:           { flexDirection: 'row', alignItems: 'center', gap: 3 },
  svcMetaTxt:        { fontSize: 11, color: T.ink3 },
  svcPrice:          { fontSize: 12, color: T.coral, fontWeight: '700' },
  svcRight:          { padding: 10, gap: 8, alignItems: 'center' },

  check:       { width: 26, height: 26, borderRadius: 13, borderWidth: 2, borderColor: T.border, justifyContent: 'center', alignItems: 'center' },
  checkActive: { backgroundColor: T.teal, borderColor: T.teal },
  detailBtn:   { width: 30, height: 30, borderRadius: 15, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },

  selectedBox:      { backgroundColor: T.teal + '12', borderRadius: 12, padding: 14, borderLeftWidth: 3, borderLeftColor: T.teal },
  selectedBoxTitle: { fontSize: 11, fontWeight: '700', color: T.teal, textTransform: 'uppercase', marginBottom: 4 },
  selectedBoxItem:  { fontSize: 13, color: T.ink, lineHeight: 20 },
  approvedInfoBox: { backgroundColor: T.success + '10', borderRadius: 12, padding: 12, borderWidth: 1, borderColor: T.success + '30' },
  approvedInfoTitle: { fontSize: 13, fontWeight: '700', color: T.success, marginBottom: 4 },
  approvedInfoHint: { fontSize: 11, color: T.ink3, lineHeight: 15 },

  sectionHeader: { fontSize: 16, fontWeight: '800', color: T.coral, marginTop: 18, marginBottom: 4 },
  fieldLabel: { fontSize: 14, fontWeight: '700', color: T.ink },
  fieldSub:   { fontSize: 12, color: T.ink3, marginTop: 3, marginBottom: 6 },
  periodLabel:{ fontSize: 12, fontWeight: '700', color: T.ink2, marginBottom: 6 },
  periodLabelRow:  { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  periodNotAvTxt:  { fontSize: 11, fontWeight: '700', color: T.coral, marginBottom: 6 },
  timeChipDisabled:   { backgroundColor: '#f1f1f1', borderColor: '#e0e0e0', opacity: 0.55 },
  timeChipTxtDisabled:{ color: '#a8a8a8' },
  dateGrid:   { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  dateChip:   { alignItems: 'center', paddingHorizontal: 7, paddingVertical: 7, borderRadius: 10, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.border, minWidth: 46, position: 'relative' },
  dateChipActive:    { backgroundColor: T.coral, borderColor: T.coral },
  dateChipBlocked:   { backgroundColor: '#f1f1f1', borderColor: '#e0e0e0', opacity: 0.55 },
  dateChipWeekend:   { backgroundColor: T.teal + '08', borderColor: T.teal + '20' },
  dateChipInRange:   { backgroundColor: T.coral + '18', borderColor: T.coral + '50', borderWidth: 1.5 },
  dateChipCheckIn:   { backgroundColor: T.coralDark, borderColor: T.coralDark },
  // Check-out is deliberately NOT a solid fill like check-in — a bold
  // border on a light background instead, so the two ends of the stay
  // read as clearly different treatments, not just different colors.
  dateChipCheckOut:  { backgroundColor: T.sand, borderColor: T.coralDark, borderWidth: 2.5 },
  dateChipBadge:     { position: 'absolute', top: -9, alignSelf: 'center', backgroundColor: T.coralDark, borderRadius: 6, paddingHorizontal: 5, paddingVertical: 1.5, borderWidth: 1.5, borderColor: T.white, minWidth: 30 },
  dateChipBadgeTxt:  { fontSize: 8, fontWeight: '800', color: T.white, letterSpacing: 0.2, textAlign: 'center' },
  legendRow:  { flexDirection: 'row', flexWrap: 'wrap', gap: 14, marginTop: 10, marginBottom: 4 },
  legendItem: { flexDirection: 'row', alignItems: 'center', gap: 5 },
  legendDot:  { width: 12, height: 12, borderRadius: 4, borderWidth: 1, borderColor: T.border },
  legendTxt:  { fontSize: 11, color: T.ink3, fontWeight: '600' },
  timeConflictBox:   { flexDirection: 'row', alignItems: 'flex-start', gap: 8, backgroundColor: '#fef3c7', borderRadius: 10, padding: 10, marginTop: 8 },
  timeConflictTxt:   { flex: 1, fontSize: 12, color: '#92400e', fontWeight: '600', lineHeight: 17 },
  dateChipDay:       { fontSize: 9, fontWeight: '600', color: T.ink3 },
  dateChipNum:       { fontSize: 15, fontWeight: '800', color: T.ink },
  dateChipMon:       { fontSize: 9, color: T.ink3 },
  dateChipTxtActive: { color: T.white },
  dateChipTxtBlocked:{ color: '#a8a8a8' },

  timeRow:     { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  timeChip:    { paddingHorizontal: 14, paddingVertical: 8, borderRadius: 10, backgroundColor: T.white, borderWidth: 1.5, borderColor: T.border },
  timeChipActive: { backgroundColor: T.teal, borderColor: T.teal },
  timeChipTxt: { fontSize: 13, fontWeight: '600', color: T.ink },

  counterRow:  { flexDirection: 'row', alignItems: 'center', gap: 14 },
  counterBtn:  { width: 40, height: 40, borderRadius: 20, backgroundColor: T.coral + '15', justifyContent: 'center', alignItems: 'center' },
  counterVal:  { fontSize: 24, fontWeight: '800', color: T.ink, minWidth: 36, textAlign: 'center' },
  counterUnit: { fontSize: 13, color: T.ink3 },
  textInput:   { backgroundColor: T.white, borderRadius: 12, padding: 13, borderWidth: 1, borderColor: T.border, fontSize: 14, color: T.ink },

  summaryHeading:      { fontSize: 20, fontWeight: '800', color: T.ink, textAlign: 'center' },
  summarySection:      { backgroundColor: T.white, borderRadius: 14, padding: 14, gap: 6 },
  summarySectionTitle: { fontSize: 11, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', marginBottom: 4, paddingBottom: 6, borderBottomWidth: 1, borderBottomColor: T.border },
  summaryRow:    { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  summaryLabel:  { fontSize: 12, color: T.ink3, fontWeight: '600', flex: 1 },
  summaryVal:    { fontSize: 13, color: T.ink, fontWeight: '600', flex: 2, textAlign: 'right' },

  totalBox:   { backgroundColor: T.teal, borderRadius: 16, padding: 20, alignItems: 'center', gap: 4 },
  totalLabel: { fontSize: 13, color: 'rgba(255,255,255,0.7)', fontWeight: '600' },
  totalVal:   { fontSize: 28, fontWeight: '800', color: T.white },
  totalDown:  { fontSize: 12, color: 'rgba(255,255,255,0.75)', marginTop: 2 },

  warningNote:    { flexDirection: 'row', alignItems: 'flex-start', gap: 8, backgroundColor: '#c0392b12', borderRadius: 12, padding: 12 },
  warningNoteTxt: { flex: 1, fontSize: 12, color: '#c0392b', fontWeight: '600', lineHeight: 18 },

  waitingNote:    { flexDirection: 'row', alignItems: 'flex-start', gap: 8, backgroundColor: T.teal + '12', borderRadius: 12, padding: 12 },
  waitingNoteTxt: { flex: 1, fontSize: 12, color: T.teal, fontWeight: '600', lineHeight: 18 },

  nextBtn:     { borderRadius: 14, overflow: 'hidden', marginTop: 4 },
  nextBtnGrad: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 15 },
  nextBtnTxt:  { color: T.white, fontWeight: '800', fontSize: 15 },
  submitOverlay: { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'center', alignItems: 'center' },
  submitCard:    { backgroundColor: T.white, borderRadius: 20, paddingVertical: 32, paddingHorizontal: 36, alignItems: 'center', gap: 10, maxWidth: 280 },
  submitTitle:   { fontSize: 15, fontWeight: '800', color: T.ink, marginTop: 6, textAlign: 'center' },
  submitSub:     { fontSize: 12, color: T.ink3, textAlign: 'center' },
});

const md = StyleSheet.create({
  overlay:    { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  sheet:      { backgroundColor: T.white, borderTopLeftRadius: 28, borderTopRightRadius: 28, maxHeight: '85%' },
  handle:     { width: 40, height: 4, borderRadius: 2, backgroundColor: T.border, alignSelf: 'center', marginTop: 12 },
  closeBtn:   { position: 'absolute', top: 14, right: 14, width: 32, height: 32, borderRadius: 16, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center', zIndex: 10 },
  heroImg:    { width: '100%', height: 200 },
  body:       { padding: 20, gap: 12 },
  title:      { fontSize: 20, fontWeight: '800', color: T.ink, textAlign: 'center' },
  sub:        { fontSize: 12, color: T.ink3, textAlign: 'center' },
  desc:       { fontSize: 13, color: T.ink3, lineHeight: 20, textAlign: 'center' },
  price:      { fontSize: 18, fontWeight: '800', color: T.coral, textAlign: 'center' },
  contactRow: { flexDirection: 'row', alignItems: 'center', gap: 6, justifyContent: 'center' },
  contactTxt: { fontSize: 13, color: T.teal, fontWeight: '600' },
});