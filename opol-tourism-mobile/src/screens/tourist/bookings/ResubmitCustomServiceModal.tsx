import React, { useEffect, useMemo, useState } from 'react';
import {
  View, Text, Modal, ScrollView, TouchableOpacity, StyleSheet, ActivityIndicator,
} from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { LinearGradient } from 'expo-linear-gradient';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { bookingApi } from '../../../services/api';
import { T, fmtDate, displayDate } from './bookingShared';
import TransportRoutePickerModal from './TransportRoutePickerModal';

// Edit-and-resubmit sheet for ONE declined add-on service of a custom
// tour. The tourist changes whatever the provider couldn't do (date,
// departure time, route — or a stay's check-in/check-out) and it goes
// back to the same provider. Availability is shown the same way the
// booking flow shows it: dates and half-days that are already taken are
// grayed out with an N/A badge and can't be picked.

type Blocked = { blocked: string[]; morning_blocked: string[]; afternoon_blocked: string[] } | null;

interface Props {
  visible: boolean;
  service: any | null;       // one entry of a custom booking's `services`
  reason?: string | null;    // why the provider declined it
  tripStart: string;         // 'YYYY-MM-DD' — first day of the tour
  tripEnd: string;           // 'YYYY-MM-DD' — last day of the tour
  submitting: boolean;
  // 'resubmit' edits a declined service and sends it back; 'add' gives a
  // newly picked service its schedule (used for adding or swapping one).
  mode?: 'resubmit' | 'add';
  onClose: () => void;
  onSubmit: (details: Record<string, any>) => void;
}

const DAY = 86400000;
const DOW = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
// Same departure times the booking flow offers.
const MORNING_TIMES   = ['06:00', '08:00', '10:00'];
const AFTERNOON_TIMES = ['12:00', '14:00', '16:00'];
const halfOf = (t: string) => (t < '12:00' ? 'morning' : 'afternoon');

export default function ResubmitCustomServiceModal({
  visible, service, reason, tripStart, tripEnd, submitting, mode = 'resubmit', onClose, onSubmit,
}: Props) {
  const insets = useSafeAreaInsets();
  const isTransport     = !!service?.is_transport;
  const isAccommodation = !!service?.is_accommodation;

  const [date, setDate]         = useState('');
  const [time, setTime]         = useState('');
  const [checkIn, setCheckIn]   = useState('');
  const [checkOut, setCheckOut] = useState('');
  const [route, setRoute]       = useState<any | null>(null);   // { pickup, destination, distanceKm, durationMin }
  const [routeChanged, setRouteChanged]   = useState(false);
  const [routePickerOpen, setRoutePickerOpen] = useState(false);
  const [blocked, setBlocked]   = useState<Blocked>(null);

  // Tour days, plus the day after the last one (a ride or a check-out
  // may fall then).
  const tripDates = useMemo(() => {
    const out: string[] = [];
    if (tripStart && tripEnd) {
      let c = new Date(tripStart);
      const end = new Date(tripEnd);
      while (c <= end && out.length < 10) {
        out.push(fmtDate(c));
        c = new Date(c.getTime() + DAY);
      }
    }
    return out;
  }, [tripStart, tripEnd]);
  const extraDay = useMemo(
    () => (tripEnd ? fmtDate(new Date(new Date(tripEnd).getTime() + DAY)) : ''),
    [tripEnd],
  );
  const pickable = useMemo(
    () => ((isTransport || isAccommodation) && extraDay ? [...tripDates, extraDay] : tripDates),
    [isTransport, isAccommodation, extraDay, tripDates],
  );

  // Start from what was originally requested.
  useEffect(() => {
    if (!visible || !service) return;
    setDate(service.date ?? '');
    setTime(service.time ?? '');
    setCheckIn(service.check_in ?? '');
    setCheckOut(service.check_out ?? '');
    setRoute(service.distance_km != null
      ? {
          pickup: service.pickup ?? null,
          destination: service.destination ?? null,
          distanceKm: Number(service.distance_km),
          durationMin: Number(service.duration_min ?? 0),
        }
      : null);
    setRouteChanged(false);
  }, [visible, service?.id]);

  // What's already taken for THIS service across the tour.
  useEffect(() => {
    if (!visible || !service || !tripStart || !extraDay) return;
    let cancelled = false;
    (async () => {
      try {
        const res = await bookingApi.getServiceBlockedDatesInRange(tripStart, extraDay);
        if (!cancelled) setBlocked(res.data?.services?.[service.id] ?? null);
      } catch {
        // Advisory only — the server checks again on resubmit.
        if (!cancelled) setBlocked(null);
      }
    })();
    return () => { cancelled = true; };
  }, [visible, service?.id, tripStart, extraDay]);

  const isBlocked = (d: string) => !!blocked?.blocked?.includes(d);
  const halfBlocked = (d: string, t: string) =>
    !!(halfOf(t) === 'morning' ? blocked?.morning_blocked : blocked?.afternoon_blocked)?.includes(d);

  // A stay occupies every NIGHT from check-in up to (not including) check-out.
  const nightsFree = (from: string, to: string) => {
    let c = new Date(from);
    const end = new Date(to);
    while (c < end) {
      if (isBlocked(fmtDate(c))) return false;
      c = new Date(c.getTime() + DAY);
    }
    return true;
  };

  // Keeps the current time if its half-day is free on that date,
  // otherwise falls back to the middle slot of whichever half is free.
  const pickTime = (d: string, current: string) => {
    if (current && !halfBlocked(d, current)) return current;
    if (!halfBlocked(d, MORNING_TIMES[1])) return MORNING_TIMES[1];
    if (!halfBlocked(d, AFTERNOON_TIMES[1])) return AFTERNOON_TIMES[1];
    return '';
  };

  // ── accommodation: tap check-in, then check-out ──────────────
  const waitingForOut = !!checkIn && !checkOut;
  const isStartTap = (d: string) => !waitingForOut || d <= checkIn;
  const accUnavailable = (d: string) =>
    isStartTap(d) ? (d === extraDay || isBlocked(d)) : !nightsFree(checkIn, d);
  const onAccTap = (d: string) => {
    if (accUnavailable(d)) return;
    if (isStartTap(d)) { setCheckIn(d); setCheckOut(''); } else { setCheckOut(d); }
  };

  const onDateTap = (d: string) => {
    if (isBlocked(d)) return;
    setDate(d);
    if (isTransport) setTime(t => pickTime(d, t));
  };

  // What the tourist originally asked for — shown at the top so it's
  // clear what is being changed.
  const originalSummary = !service ? '' : isAccommodation
    ? (service.check_in ? `${displayDate(service.check_in)} → ${displayDate(service.check_out ?? service.check_in)}` : '')
    : [
        service.date ? displayDate(service.date) : '',
        isTransport && service.time ? service.time : '',
        isTransport && service.distance_km != null ? `${Number(service.distance_km).toFixed(1)} km` : '',
      ].filter(Boolean).join(' · ');

  const complete = !!service && (
    isAccommodation ? (!!checkIn && !!checkOut && checkOut > checkIn && nightsFree(checkIn, checkOut))
    : isTransport   ? (!!date && !isBlocked(date) && !!time && !halfBlocked(date, time) && !!route)
    :                 (!!date && !isBlocked(date))
  );

  const submit = () => {
    if (!complete || !service || submitting) return;
    if (isAccommodation) { onSubmit({ check_in: checkIn, check_out: checkOut }); return; }
    if (isTransport) {
      onSubmit({
        date,
        time,
        // Only sent when the route was actually re-picked — otherwise
        // the server keeps the one already saved.
        ...(routeChanged && route ? {
          distance_km: route.distanceKm,
          meeting_point: JSON.stringify({
            pickup: route.pickup,
            destination: route.destination,
            distance_km: route.distanceKm,
            duration_min: route.durationMin,
          }),
        } : {}),
      });
      return;
    }
    onSubmit({ date });
  };

  const renderChip = (
    d: string,
    o: { picked?: boolean; inRange?: boolean; gray?: boolean; badge?: string; onPress: () => void },
  ) => {
    const obj = new Date(d);
    const grayOut = !!o.gray && !o.picked;
    return (
      <TouchableOpacity
        key={d}
        style={[st.chip, o.inRange && st.chipRange, o.picked && st.chipActive, grayOut && st.chipGray]}
        disabled={grayOut}
        onPress={o.onPress}
        activeOpacity={0.8}
      >
        {!!o.badge && (
          <View style={[st.badge, o.badge === 'N/A' && st.badgeGray]}>
            <Text style={st.badgeTxt}>{o.badge}</Text>
          </View>
        )}
        <Text style={[st.chipDow, o.picked && { color: T.white }, grayOut && st.chipTxtGray]}>{DOW[obj.getDay()]}</Text>
        <Text style={[st.chipNum, o.picked && { color: T.white }, grayOut && st.chipTxtGray]}>{obj.getDate()}</Text>
      </TouchableOpacity>
    );
  };

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <View style={st.backdrop}>
        <View style={st.sheet}>
          <View style={st.header}>
            <Text style={st.title} numberOfLines={2}>{mode === 'add' ? 'Add' : 'Resubmit'} {service?.name ?? 'service'}</Text>
            <TouchableOpacity onPress={onClose} hitSlop={{ top: 10, bottom: 10, left: 10, right: 10 }}>
              <Ionicons name="close" size={22} color={T.ink3} />
            </TouchableOpacity>
          </View>

          <ScrollView style={{ flexShrink: 1 }} contentContainerStyle={st.body} showsVerticalScrollIndicator={false}>
            {!!reason && (
              <View style={st.reasonBox}>
                <Text style={st.reasonLbl}>Why it was declined</Text>
                <Text style={st.reasonTxt}>{reason}</Text>
              </View>
            )}

            {!!originalSummary && (
              <View style={st.originalBox}>
                <Text style={st.originalLbl}>You originally requested</Text>
                <Text style={st.originalTxt}>{originalSummary}</Text>
              </View>
            )}

            <Text style={st.hint}>
              {mode === 'add'
                ? 'Choose when you want this service. '
                : "Change whatever the provider couldn't do, then send it back to them. "}
              Grayed dates (N/A) are already taken.
            </Text>

            {isAccommodation ? (
              <>
                <Text style={st.label}>Check-in / Check-out</Text>
                <View style={st.chipRow}>
                  {pickable.map(d => renderChip(d, {
                    picked: d === checkIn || d === checkOut,
                    inRange: !!checkIn && !!checkOut && d > checkIn && d < checkOut,
                    gray: accUnavailable(d),
                    badge: (d === checkIn) ? 'IN' : (d === checkOut) ? 'OUT'
                      : (accUnavailable(d) && (isBlocked(d) || !isStartTap(d))) ? 'N/A' : undefined,
                    onPress: () => onAccTap(d),
                  }))}
                </View>
                <Text style={st.sub}>
                  {checkIn ? `${displayDate(checkIn)}${checkOut ? `  →  ${displayDate(checkOut)}` : '  (tap a check-out date)'}` : 'Tap a check-in date'}
                </Text>
              </>
            ) : (
              <>
                <Text style={st.label}>Date</Text>
                <View style={st.chipRow}>
                  {pickable.map(d => renderChip(d, {
                    picked: d === date,
                    gray: isBlocked(d),
                    badge: isBlocked(d) ? 'N/A' : undefined,
                    onPress: () => onDateTap(d),
                  }))}
                </View>
              </>
            )}

            {isTransport && (
              <>
                <Text style={st.label}>Departure time</Text>
                {([['☀️ Morning', MORNING_TIMES], ['🌤️ Afternoon', AFTERNOON_TIMES]] as const).map(([label, slots]) => {
                  const halfOff = !!date && halfBlocked(date, slots[0]);
                  const off = !date || halfOff;
                  return (
                    <View key={label} style={{ gap: 6 }}>
                      <View style={st.periodRow}>
                        <Text style={st.periodLbl}>{label}</Text>
                        {halfOff && <Text style={st.periodNa}>Not available</Text>}
                      </View>
                      <View style={st.timeRow}>
                        {slots.map(t => {
                          const picked = time === t;
                          return (
                            <TouchableOpacity
                              key={t}
                              style={[st.timeChip, picked && st.chipActive, off && !picked && st.chipGray]}
                              disabled={off && !picked}
                              onPress={() => setTime(t)}
                              activeOpacity={0.8}
                            >
                              <Text style={[st.timeTxt, picked && { color: T.white }, off && !picked && st.chipTxtGray]}>{t}</Text>
                            </TouchableOpacity>
                          );
                        })}
                      </View>
                    </View>
                  );
                })}

                <Text style={st.label}>Pickup & destination</Text>
                <TouchableOpacity
                  style={[st.routeBtn, !!route && st.routeBtnDone]}
                  onPress={() => setRoutePickerOpen(true)}
                  activeOpacity={0.85}
                >
                  <Ionicons name={route ? 'checkmark-circle' : 'navigate-outline'} size={18} color={route ? T.white : T.coral} />
                  <Text style={[st.routeTxt, !!route && { color: T.white }]}>
                    {route
                      ? `${Number(route.distanceKm).toFixed(1)} km${route.durationMin ? ` · ${route.durationMin} min` : ''} · Tap to change`
                      : 'Pick pickup & destination'}
                  </Text>
                </TouchableOpacity>
              </>
            )}
          </ScrollView>

          <View style={[st.footer, { paddingBottom: Math.max(insets.bottom, 12) }]}>
            <TouchableOpacity
              onPress={submit}
              disabled={!complete || submitting}
              activeOpacity={0.85}
              style={{ opacity: !complete || submitting ? 0.5 : 1 }}
            >
              <LinearGradient colors={[T.coral, T.teal]} style={st.submitBtn} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                {submitting
                  ? <ActivityIndicator color={T.white} />
                  : <>
                      <Ionicons name="paper-plane-outline" size={17} color={T.white} />
                      <Text style={st.submitTxt}>{mode === 'add' ? 'Send to provider' : 'Resubmit to provider'}</Text>
                    </>}
              </LinearGradient>
            </TouchableOpacity>
          </View>
        </View>

        {/* Inside this Modal (not beside it) so it can present on top of it on iOS. */}
        <TransportRoutePickerModal
          visible={routePickerOpen}
          onClose={() => setRoutePickerOpen(false)}
          onConfirm={(r: any) => { setRoute(r); setRouteChanged(true); setRoutePickerOpen(false); }}
          initialPickup={route?.pickup ?? null}
          initialDestination={route?.destination ?? null}
        />
      </View>
    </Modal>
  );
}

const st = StyleSheet.create({
  backdrop:   { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  sheet:      { backgroundColor: T.white, borderTopLeftRadius: 20, borderTopRightRadius: 20, maxHeight: '88%' },
  header:     { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 12, paddingHorizontal: 16, paddingTop: 16, paddingBottom: 10, borderBottomWidth: 1, borderBottomColor: T.border },
  title:      { flex: 1, fontSize: 16, fontWeight: '800', color: T.ink },
  body:       { padding: 16, gap: 10 },
  reasonBox:  { backgroundColor: '#fee2e2', borderRadius: 10, padding: 10, gap: 2 },
  reasonLbl:  { fontSize: 10, fontWeight: '800', color: '#b91c1c', textTransform: 'uppercase' },
  reasonTxt:  { fontSize: 13, color: '#7f1d1d' },
  hint:       { fontSize: 12, color: T.ink3 },
  label:      { fontSize: 12, fontWeight: '800', color: T.ink, marginTop: 6 },
  sub:        { fontSize: 12, color: T.ink3 },
  chipRow:    { flexDirection: 'row', flexWrap: 'wrap', gap: 10, paddingTop: 6 },
  chip:       { width: 50, height: 54, borderRadius: 10, borderWidth: 1, borderColor: T.border, backgroundColor: T.white, alignItems: 'center', justifyContent: 'center', position: 'relative' },
  chipRange:  { backgroundColor: T.teal + '18', borderColor: T.teal + '55' },
  chipActive: { backgroundColor: T.coral, borderColor: T.coral },
  chipGray:   { backgroundColor: '#f1f1f1', borderColor: '#e0e0e0', opacity: 0.65 },
  chipDow:    { fontSize: 10, fontWeight: '700', color: T.ink3 },
  chipNum:    { fontSize: 16, fontWeight: '800', color: T.ink },
  chipTxtGray:{ color: '#a8a8a8' },
  badge:      { position: 'absolute', top: -8, alignSelf: 'center', backgroundColor: T.teal, borderRadius: 6, paddingHorizontal: 5, paddingVertical: 1, zIndex: 2 },
  badgeGray:  { backgroundColor: '#9ca3af' },
  badgeTxt:   { fontSize: 8, fontWeight: '800', color: T.white },
  timeRow:    { flexDirection: 'row', gap: 10 },
  periodRow:  { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  periodLbl:  { fontSize: 12, fontWeight: '700', color: T.ink3 },
  periodNa:   { fontSize: 11, fontWeight: '700', color: '#b91c1c' },
  originalBox:{ backgroundColor: '#f1f5f4', borderRadius: 10, padding: 10, gap: 2 },
  originalLbl:{ fontSize: 10, fontWeight: '800', color: T.ink3, textTransform: 'uppercase' },
  originalTxt:{ fontSize: 13, fontWeight: '700', color: T.ink },
  timeChip:   { flex: 1, paddingVertical: 12, borderRadius: 10, borderWidth: 1, borderColor: T.border, alignItems: 'center', backgroundColor: T.white },
  timeTxt:    { fontSize: 13, fontWeight: '700', color: T.ink },
  routeBtn:   { flexDirection: 'row', alignItems: 'center', gap: 8, paddingVertical: 12, paddingHorizontal: 14, borderRadius: 10, borderWidth: 1, borderColor: T.coral + '66', backgroundColor: T.coral + '10' },
  routeBtnDone:{ backgroundColor: T.teal, borderColor: T.teal },
  routeTxt:   { flex: 1, fontSize: 13, fontWeight: '700', color: T.coral },
  footer:     { paddingHorizontal: 16, paddingTop: 10, borderTopWidth: 1, borderTopColor: T.border },
  submitBtn:  { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 14, borderRadius: 14 },
  submitTxt:  { color: T.white, fontSize: 15, fontWeight: '800' },
});