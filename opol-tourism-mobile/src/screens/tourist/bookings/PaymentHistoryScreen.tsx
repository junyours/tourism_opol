import React, { useState, useEffect, useCallback, useRef, memo } from 'react';
import {
  View, Text, StyleSheet, FlatList, TouchableOpacity, TextInput, ScrollView,
  ActivityIndicator, Modal, Share, RefreshControl,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router, useFocusEffect } from 'expo-router';
import { bookingApi } from '../../../services/api';
import { T, displayDate, formatPeso } from './bookingShared';

// Labels a payment method code the way a tourist would recognize it. 'method'
// comes from PayMongo's own checkout session data (see PayMongoService::
// getLinkDetails) — this is best-effort on the server side, so an older
// payment made before that capture existed, or one PayMongo didn't report a
// method for, shows a generic label instead of leaving a blank space.
function methodLabel(method: string | null | undefined): string {
  const map: Record<string, string> = {
    gcash: 'GCash', card: 'Card', paymaya: 'Maya', qrph: 'QR Ph',
  };
  return (method && map[method]) || 'Online Payment';
}

function StatusPill({ status }: { status: string }) {
  const cfg: Record<string, { color: string; bg: string }> = {
    paid:      { color: T.success, bg: '#dcfce7' },
    completed: { color: T.purple,  bg: T.purpleBg },
  };
  const c = cfg[status] ?? { color: T.ink3, bg: '#f4f4f5' };
  return (
    <View style={[pill.wrap, { backgroundColor: c.bg }]}>
      <Text style={[pill.txt, { color: c.color }]}>{status.charAt(0).toUpperCase() + status.slice(1)}</Text>
    </View>
  );
}
const PaymentCard = memo(function PaymentCard({ item, onPress }: { item: any; onPress: (item: any) => void }) {
  return (
    <TouchableOpacity style={s.card} onPress={() => onPress(item)} activeOpacity={0.85}>
      <View style={s.cardTopRow}>
        <Text style={s.cardTitle} numberOfLines={1}>{item.title}</Text>
        <Text style={s.cardAmount}>{formatPeso(item.amount)}</Text>
      </View>
      <View style={s.cardMidRow}>
        <View style={s.typeBadge}><Text style={s.typeBadgeTxt}>{item.type_label}</Text></View>
        {!!item.guide_name && <Text style={s.cardGuide} numberOfLines={1}>Guide: {item.guide_name}</Text>}
        <StatusPill status={item.status} />
      </View>
      <Text style={s.cardSub}>
        {methodLabel(item.payment_method)} · {item.paid_at ? displayDate(item.paid_at) : '—'}
      </Text>
    </TouchableOpacity>
  );
});

const pill = StyleSheet.create({
  wrap: { paddingHorizontal: 9, paddingVertical: 3, borderRadius: 999, alignSelf: 'flex-start' },
  txt:  { fontSize: 11, fontWeight: '700' },
});

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const MONTHS_SHORT = MONTHS.map((m) => m.slice(0, 3));

type Meta = { current_page: number; last_page: number; per_page: number; total: number; from: number | null; to: number | null };

// How many days the chosen month has (31 until a month is picked; a leap year until a year is).
const daysIn = (year: number | null, month: number | null) => (month ? new Date(year ?? 2024, month, 0).getDate() : 31);

function dateLabel(y: number | null, m: number | null, d: number | null): string {
  if (!y && !m && !d) return 'Any date';
  const mo = m ? MONTHS_SHORT[m - 1] : '';
  if (y && m && d) return `${mo} ${d}, ${y}`;
  if (y && m) return `${mo} ${y}`;
  if (m && d) return `${mo} ${d}`;
  if (y && d) return `Day ${d}, ${y}`;
  if (y) return String(y);
  if (m) return MONTHS[m - 1];
  return `Day ${d}`;
}

// 1 … 4 5 6 … 12  — always the first, the last and the page you are on (± 1).
function pageWindow(cur: number, last: number): (number | '…')[] {
  const nums = Array.from(new Set([1, last, cur - 1, cur, cur + 1])).filter((n) => n >= 1 && n <= last).sort((a, b) => a - b);
  const out: (number | '…')[] = [];
  nums.forEach((n, i) => { if (i && n - nums[i - 1] > 1) out.push('…'); out.push(n); });
  return out;
}

// Only used when the server is OLDER than this app: it sends every payment at once and
// ignores search/date, so they are applied here instead. (A current server does it for
// all pages itself.)
function localFilter(rows: any[], text: string, y: number | null, m: number | null, d: number | null) {
  const t = text.trim().toLowerCase().replace(/^#/, '');
  return rows.filter((r) => {
    if (y || m || d) {
      const dt = r.paid_at ? new Date(r.paid_at) : null;
      if (!dt || isNaN(dt.getTime())) return false;
      if (y && dt.getFullYear() !== y) return false;
      if (m && dt.getMonth() + 1 !== m) return false;
      if (d && dt.getDate() !== d) return false;
    }
    if (!t) return true;
    const hay = [r.title, r.type_label, r.guide_name, r.payment_reference, methodLabel(r.payment_method), String(r.id)].join(' ').toLowerCase();
    return hay.includes(t);
  });
}

function Pager({ meta, onPage, disabled }: { meta: Meta; onPage: (p: number) => void; disabled: boolean }) {
  const cur = meta.current_page; const last = meta.last_page;
  return (
    <View style={s.pager}>
      <Text style={s.pagerInfo}>Showing {meta.from}–{meta.to} of {meta.total}</Text>
      <View style={s.pagerRow}>
        <TouchableOpacity disabled={disabled || cur <= 1} onPress={() => onPage(cur - 1)} style={[s.pgBtn, (disabled || cur <= 1) && s.pgBtnOff]}>
          <Ionicons name="chevron-back" size={16} color={T.ink2} />
        </TouchableOpacity>
        {pageWindow(cur, last).map((p, i) =>
          p === '…' ? (
            <Text key={`gap${i}`} style={s.pgDots}>…</Text>
          ) : (
            <TouchableOpacity key={p} disabled={disabled} onPress={() => onPage(p)} style={[s.pgBtn, p === cur && s.pgBtnOn]}>
              <Text style={[s.pgTxt, p === cur && s.pgTxtOn]}>{p}</Text>
            </TouchableOpacity>
          )
        )}
        <TouchableOpacity disabled={disabled || cur >= last} onPress={() => onPage(cur + 1)} style={[s.pgBtn, (disabled || cur >= last) && s.pgBtnOff]}>
          <Ionicons name="chevron-forward" size={16} color={T.ink2} />
        </TouchableOpacity>
      </View>
    </View>
  );
}

type Opt = { label: string; value: number | null };
function Col({ title, options, value, onPick }: { title: string; options: Opt[]; value: number | null; onPick: (v: number | null) => void }) {
  return (
    <View style={s.col}>
      <Text style={s.colTitle}>{title}</Text>
      <ScrollView style={s.colScroll} nestedScrollEnabled showsVerticalScrollIndicator={false}>
        {options.map((o) => (
          <TouchableOpacity key={String(o.value)} style={[s.opt, o.value === value && s.optOn]} onPress={() => onPick(o.value)}>
            <Text style={[s.optTxt, o.value === value && s.optTxtOn]}>{o.label}</Text>
          </TouchableOpacity>
        ))}
      </ScrollView>
    </View>
  );
}

// Year / Month / Day — each one optional ("Any"), so you can ask for a whole year,
// one month, or an exact day.
function DateSheet({ visible, years, initial, onApply, onClose }: {
  visible: boolean; years: number[]; initial: { y: number | null; m: number | null; d: number | null };
  onApply: (y: number | null, m: number | null, d: number | null) => void; onClose: () => void;
}) {
  const [y, setY] = useState<number | null>(initial.y);
  const [m, setM] = useState<number | null>(initial.m);
  const [d, setD] = useState<number | null>(initial.d);
  useEffect(() => { if (visible) { setY(initial.y); setM(initial.m); setD(initial.d); } }, [visible]);

  // A day that the chosen month doesn't have (31 + February) is dropped, not sent.
  const pickYear  = (v: number | null) => { setY(v); if (d && m && d > daysIn(v, m)) setD(null); };
  const pickMonth = (v: number | null) => { setM(v); if (d && d > daysIn(y, v)) setD(null); };

  const yearOpts: Opt[]  = [{ label: 'Any', value: null }, ...years.map((v) => ({ label: String(v), value: v }))];
  const monthOpts: Opt[] = [{ label: 'Any', value: null }, ...MONTHS.map((n, i) => ({ label: n, value: i + 1 }))];
  const dayOpts: Opt[]   = [{ label: 'Any', value: null }, ...Array.from({ length: daysIn(y, m) }, (_, i) => ({ label: String(i + 1), value: i + 1 }))];

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <View style={s.overlay}>
        <TouchableOpacity style={{ flex: 1 }} activeOpacity={1} onPress={onClose} />
        <View style={s.sheet}>
          <View style={s.sheetHead}>
            <Text style={s.sheetTitle}>Payment date</Text>
            <TouchableOpacity onPress={onClose} style={s.closeBtn}><Ionicons name="close" size={20} color={T.ink} /></TouchableOpacity>
          </View>
          <View style={s.cols}>
            <Col title="Year" options={yearOpts} value={y} onPick={pickYear} />
            <Col title="Month" options={monthOpts} value={m} onPick={pickMonth} />
            <Col title="Day" options={dayOpts} value={d} onPick={setD} />
          </View>
          <Text style={s.sheetPreview}>{dateLabel(y, m, d) === 'Any date' ? 'Showing payments from any date' : `Showing payments made: ${dateLabel(y, m, d)}`}</Text>
          <View style={s.sheetFoot}>
            <TouchableOpacity style={s.footerBtnOutline} onPress={() => onApply(null, null, null)}>
              <Text style={s.footerBtnOutlineTxt}>Clear</Text>
            </TouchableOpacity>
            <TouchableOpacity style={s.footerBtnSolid} onPress={() => onApply(y, m, d)}>
              <Text style={s.footerBtnSolidTxt}>Apply</Text>
            </TouchableOpacity>
          </View>
        </View>
      </View>
    </Modal>
  );
}

export default function PaymentHistoryScreen() {
  const insets = useSafeAreaInsets();
  const [rows, setRows] = useState<any[]>([]);
  const [meta, setMeta] = useState<Meta | null>(null);
  const [years, setYears] = useState<number[]>([]);
  const [loading, setLoading] = useState(true);        // the very first load only
  const [fetching, setFetching] = useState(false);     // every later load: the list dims, the search bar stays put
  const [refreshing, setRefreshing] = useState(false);
  const [failed, setFailed] = useState(false);
  const [selected, setSelected] = useState<any>(null);

  const [search, setSearch] = useState('');            // what is typed
  const [term, setTerm] = useState('');                // what is actually searched (after a short pause in typing)
  const [y, setY] = useState<number | null>(null);
  const [m, setM] = useState<number | null>(null);
  const [d, setD] = useState<number | null>(null);
  const [page, setPage] = useState(1);
  const [reloadKey, setReloadKey] = useState(0);
  const [sheet, setSheet] = useState(false);

  const reqId = useRef(0);
  const listRef = useRef<any>(null);
  const firstFocus = useRef(true);

  // Search as you type, but only after a short pause — not on every keystroke.
  useEffect(() => {
    const t = setTimeout(() => { setTerm(search.trim()); setPage(1); }, 350);
    return () => clearTimeout(t);
  }, [search]);

  // Re-fetch whenever the page, search or date changes (or the screen comes back into focus).
  useEffect(() => {
    const id = ++reqId.current;
    setFetching(true);
    bookingApi
      .paymentHistory({ page, search: term || undefined, year: y ?? undefined, month: m ?? undefined, day: d ?? undefined })
      .then((res: any) => {
        if (id !== reqId.current) return;                 // a newer request has replaced this one
        const body = res.data ?? {};
        const list = Array.isArray(body.data) ? body.data : [];
        const mt: Meta | null = body.meta ?? null;
        setRows(list); setMeta(mt); setFailed(false);
        if (Array.isArray(body.filters?.years)) setYears(body.filters.years);
        // e.g. a payment on the last page was removed: step back instead of showing an empty page
        if (mt && mt.last_page >= 1 && page > mt.last_page) setPage(mt.last_page);
      })
      .catch((e: any) => { if (id !== reqId.current) return; console.warn('PaymentHistory load error', e); setFailed(true); })
      .finally(() => { if (id !== reqId.current) return; setLoading(false); setFetching(false); setRefreshing(false); });
  }, [page, term, y, m, d, reloadKey]);

  // Coming back to this screen refreshes it (the first focus is the initial load above).
  useFocusEffect(useCallback(() => {
    if (firstFocus.current) { firstFocus.current = false; return; }
    setReloadKey((k) => k + 1);
  }, []));

  const keyExtractor = useCallback((item: any) => item.id, []);
  const renderItem   = useCallback(({ item }: { item: any }) => <PaymentCard item={item} onPress={setSelected} />, []);

  const goToPage = (p: number) => { setPage(p); listRef.current?.scrollToOffset?.({ offset: 0, animated: true }); };
  const applyDate = (ny: number | null, nm: number | null, nd: number | null) => { setY(ny); setM(nm); setD(nd); setPage(1); setSheet(false); };
  const clearAll = () => { setSearch(''); setTerm(''); setY(null); setM(null); setD(null); setPage(1); };

  const shareReceipt = async (row: any) => {
    try {
    await Share.share({
      message:
        `Payment Receipt\n${row.title}\n${row.type_label}\n\n` +
        `Amount paid: ${formatPeso(row.amount)}\n` +
        `Method: ${methodLabel(row.payment_method)}\n` +
        `Reference: ${row.payment_reference ?? '—'}\n` +
        `Paid on: ${row.paid_at ? displayDate(row.paid_at) : '—'}`,
    });
    } catch {}
  };

  const dateOn = !!(y || m || d);
  const hasFilters = !!(search.trim() || dateOn);
  // A server older than this app sends everything at once (no `meta`) — filter it here then.
  const shown = meta ? rows : localFilter(rows, search, y, m, d);
  const total = meta ? meta.total : shown.length;
  const yearChoices = years.length ? years : Array.from(new Set(rows.map((r) => (r.paid_at ? new Date(r.paid_at).getFullYear() : 0)).filter(Boolean))).sort((a, b) => b - a);

  return (
    <View style={s.root}>
      <LinearGradient colors={[T.coralDark, T.coral]} style={[s.header, { paddingTop: insets.top + 12 }]}>
        <TouchableOpacity onPress={() => router.back()} style={s.backBtn}>
          <Ionicons name="arrow-back" size={22} color={T.white} />
        </TouchableOpacity>
        <Text style={s.headerTitle}>Payment History</Text>
        <View style={{ width: 36 }} />
      </LinearGradient>

      {/* ── Search + date ── */}
      <View style={s.toolbar}>
        <View style={s.searchBox}>
          <Ionicons name="search" size={16} color={T.ink3} />
          <TextInput
            style={s.searchInput}
            placeholder="Search package, guide, reference…"
            placeholderTextColor={T.ink3}
            value={search}
            onChangeText={setSearch}
            returnKeyType="search"
            autoCorrect={false}
            autoCapitalize="none"
          />
          {!!search && (
            <TouchableOpacity onPress={() => setSearch('')} hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}>
              <Ionicons name="close-circle" size={17} color={T.ink3} />
            </TouchableOpacity>
          )}
        </View>
        <TouchableOpacity style={[s.dateBtn, dateOn && s.dateBtnOn]} onPress={() => setSheet(true)} activeOpacity={0.85}>
          <Ionicons name="calendar-outline" size={16} color={dateOn ? T.white : T.coral} />
          <Text style={[s.dateBtnTxt, dateOn && { color: T.white }]} numberOfLines={1}>{dateLabel(y, m, d)}</Text>
        </TouchableOpacity>
        {dateOn && (
          <TouchableOpacity style={s.dateX} onPress={() => applyDate(null, null, null)} hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}>
            <Ionicons name="close" size={14} color={T.coral} />
          </TouchableOpacity>
        )}
      </View>

      {!loading && (
        <View style={s.countRow}>
          <Text style={s.countTxt}>{total} payment{total !== 1 ? 's' : ''}{hasFilters ? ' found' : ''}</Text>
          {hasFilters && (
            <TouchableOpacity onPress={clearAll}><Text style={s.clearLink}>Clear filters</Text></TouchableOpacity>
          )}
        </View>
      )}

      {loading ? (
        <View style={s.loadingBody}><ActivityIndicator size="large" color={T.coral} /></View>
      ) : (
        <FlatList
          ref={listRef}
          data={shown}
          keyExtractor={keyExtractor}
          style={fetching ? { opacity: 0.55 } : undefined}
          contentContainerStyle={s.list}
          keyboardShouldPersistTaps="handled"
          refreshControl={
            <RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); setReloadKey((k) => k + 1); }} tintColor={T.coral} />
          }
          ListFooterComponent={meta && meta.last_page > 1 ? <Pager meta={meta} onPage={goToPage} disabled={fetching} /> : null}
          ListEmptyComponent={
            failed ? (
              <View style={s.empty}>
                <Ionicons name="cloud-offline-outline" size={48} color={T.ink3} />
                <Text style={s.emptyTitle}>Couldn't load payments</Text>
                <TouchableOpacity style={s.retryBtn} onPress={() => setReloadKey((k) => k + 1)}><Text style={s.retryTxt}>Try again</Text></TouchableOpacity>
              </View>
            ) : hasFilters ? (
              <View style={s.empty}>
                <Ionicons name="search-outline" size={48} color={T.ink3} />
                <Text style={s.emptyTitle}>No matching payments</Text>
                <Text style={s.emptySub}>Try a different word or date.</Text>
                <TouchableOpacity style={s.retryBtn} onPress={clearAll}><Text style={s.retryTxt}>Clear filters</Text></TouchableOpacity>
              </View>
            ) : (
              <View style={s.empty}>
                <Ionicons name="receipt-outline" size={48} color={T.ink3} />
                <Text style={s.emptyTitle}>No payments yet</Text>
                <Text style={s.emptySub}>Your paid bookings will show up here.</Text>
              </View>
            )
          }
          renderItem={renderItem}
          initialNumToRender={8}
          maxToRenderPerBatch={8}
          windowSize={7}
          removeClippedSubviews
        />
      )}

      <DateSheet visible={sheet} years={yearChoices.length ? yearChoices : [new Date().getFullYear()]} initial={{ y, m, d }} onApply={applyDate} onClose={() => setSheet(false)} />

      {/* ── Receipt detail ─────────────────────────────────────── */}
      <Modal visible={!!selected} animationType="slide" onRequestClose={() => setSelected(null)}>
        {selected && (
          <View style={[s.root, { paddingTop: insets.top }]}>
            <View style={s.detailHeader}>
              <Text style={s.detailHeaderTitle}>Payment Receipt</Text>
              <TouchableOpacity onPress={() => setSelected(null)} style={s.closeBtn}>
                <Ionicons name="close" size={20} color={T.ink} />
              </TouchableOpacity>
            </View>

            <ScrollView
              style={s.detailScroll}
              contentContainerStyle={s.detailBody}
              showsVerticalScrollIndicator={false}
            >
              <View style={s.receiptTop}>
                <Text style={s.receiptAmount}>{formatPeso(selected.amount)}</Text>
                <StatusPill status={selected.status} />
                <Text style={s.receiptPaidOn}>
                  Paid on {selected.paid_at ? new Date(selected.paid_at).toLocaleString('en-PH', {
                    year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit',
                  }) : '—'}
                </Text>
              </View>

              <Text style={s.sectionLabel}>BOOKING</Text>
              <View style={s.infoBlock}>
                <Row label="Type" value={selected.type_label} />
                <Row label={selected.booking_type === 'package' ? 'Package' : 'Booking'} value={selected.title} />
                <Row
                  label={selected.booking_type === 'custom' ? 'Tour dates' : 'Tour date'}
                  value={
                    selected.booking_type === 'custom' && selected.end_date && selected.end_date !== selected.booking_date
                      ? `${displayDate(selected.booking_date)} – ${displayDate(selected.end_date)}`
                      : (selected.booking_date ? displayDate(selected.booking_date) : '—')
                  }
                />
                {!!selected.guide_name && (
                  <Row
                    label="Guide"
                    value={selected.guide_rating ? `${selected.guide_name}  ★ ${Number(selected.guide_rating).toFixed(1)}` : selected.guide_name}
                  />
                )}
                {!!selected.group_size && <Row label="Guests" value={String(selected.group_size)} />}
                {!!selected.meeting_point && <Row label="Meeting point" value={selected.meeting_point} />}
              </View>

              <Text style={s.sectionLabel}>PAYMENT</Text>
              <View style={s.infoBlock}>
                <Row label="Method" value={methodLabel(selected.payment_method)} />
                <View style={s.rowLine}>
                  <Text style={s.rowLabel}>Reference no.</Text>
                  {/* Long-press to select and copy via the OS's own menu — no extra package needed. */}
                  <Text style={s.rowValue} numberOfLines={1} selectable>{selected.payment_reference ?? '—'}</Text>
                </View>
                <Row label="Booking ID" value={`#${String(selected.id).slice(0, 8).toUpperCase()}`} />
              </View>

              <Text style={s.sectionLabel}>PRICE BREAKDOWN</Text>
              <View style={s.infoBlock}>
                {selected.booking_type === 'package' ? (
                  <Row label="Package fee" value={formatPeso(selected.total_price)} />
                ) : (
                  <>
                    <Row label="Booking total" value={formatPeso(selected.total_price)} />
                    <Text style={s.breakdownNote}>
                      20% downpayment paid now — the rest is settled with the {selected.booking_type === 'custom' ? 'guide/provider' : 'provider'} in person.
                    </Text>
                  </>
                )}
                <View style={s.divider} />
                <Row label="Total paid" value={formatPeso(selected.amount)} bold />
              </View>
            </ScrollView>

            <View style={[s.detailFooter, { paddingBottom: insets.bottom + 16 }]}>
              <TouchableOpacity style={s.footerBtnOutline} onPress={() => shareReceipt(selected)}>
                <Ionicons name="share-outline" size={16} color={T.coral} />
                <Text style={s.footerBtnOutlineTxt}>Share receipt</Text>
              </TouchableOpacity>
              <TouchableOpacity
                style={s.footerBtnSolid}
                onPress={() => { setSelected(null); router.push(`/(tourist)/bookings/BookingDetailScreen?id=${selected.id}` as any); }}
              >
                <Text style={s.footerBtnSolidTxt}>View booking</Text>
              </TouchableOpacity>
            </View>
          </View>
        )}
      </Modal>
    </View>
  );
}

function Row({ label, value, bold }: { label: string; value: string; bold?: boolean }) {
  return (
    <View style={s.rowLine}>
      <Text style={s.rowLabel}>{label}</Text>
      <Text style={[s.rowValue, bold && { fontWeight: '800', color: T.ink }]} numberOfLines={2}>{value}</Text>
    </View>
  );
}

const s = StyleSheet.create({
  root:        { flex: 1, backgroundColor: T.bg },
  loadingRoot: { flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: T.bg },

  header:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingBottom: 16 },
  headerTitle: { color: T.white, fontWeight: '800', fontSize: 17 },
  backBtn:     { width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },

  list: { padding: 16, gap: 10, paddingBottom: 40 },
  empty: { alignItems: 'center', paddingVertical: 60 },
  emptyTitle: { fontSize: 16, fontWeight: '700', color: T.ink, marginTop: 12 },
  emptySub:   { fontSize: 13, color: T.ink3, marginTop: 6, textAlign: 'center' },

  card: { backgroundColor: T.white, borderRadius: 14, padding: 14, borderWidth: 1, borderColor: T.border, gap: 6 },
  cardTopRow:  { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', gap: 8 },
  cardTitle:   { fontSize: 14.5, fontWeight: '800', color: T.ink, flex: 1 },
  cardAmount:  { fontSize: 15, fontWeight: '800', color: T.coral },
  cardMidRow:  { flexDirection: 'row', alignItems: 'center', gap: 8, flexWrap: 'wrap' },
  typeBadge:   { backgroundColor: T.sand, borderRadius: 8, paddingHorizontal: 8, paddingVertical: 3 },
  typeBadgeTxt:{ fontSize: 11, fontWeight: '700', color: T.coral },
  cardGuide:   { fontSize: 12, color: T.ink3, flexShrink: 1 },
  cardSub:     { fontSize: 12, color: T.ink3 },

  detailHeader: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingVertical: 14, borderBottomWidth: 1, borderBottomColor: T.border },
  detailHeaderTitle: { fontSize: 17, fontWeight: '800', color: T.ink },
  closeBtn: { width: 32, height: 32, borderRadius: 16, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  detailScroll: { flex: 1 },
  detailBody: { padding: 16, paddingBottom: 24 },

  receiptTop: { alignItems: 'center', gap: 8, paddingVertical: 20 },
  receiptAmount: { fontSize: 30, fontWeight: '900', color: T.ink },
  receiptPaidOn: { fontSize: 12.5, color: T.ink3 },

  sectionLabel: { fontSize: 11, fontWeight: '800', color: T.ink3, letterSpacing: 0.5, marginTop: 18, marginBottom: 8 },
  infoBlock: { backgroundColor: T.white, borderRadius: 14, borderWidth: 1, borderColor: T.border, padding: 14, gap: 10 },
  rowLine: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 10 },
  rowLabel: { fontSize: 13, color: T.ink3 },
  rowValue: { fontSize: 13, fontWeight: '700', color: T.ink2, flexShrink: 1, textAlign: 'right' },
  divider: { height: 1, backgroundColor: T.border, marginVertical: 2 },
  breakdownNote: { fontSize: 11.5, color: T.ink3, lineHeight: 16, fontStyle: 'italic' },

  detailFooter: { flexDirection: 'row', gap: 10, padding: 16, borderTopWidth: 1, borderTopColor: T.border },
  footerBtnOutline: { flex: 1, flexDirection: 'row', gap: 6, alignItems: 'center', justifyContent: 'center', borderWidth: 1.5, borderColor: T.coral, borderRadius: 12, paddingVertical: 13 },
  footerBtnOutlineTxt: { fontSize: 13.5, fontWeight: '700', color: T.coral },
  footerBtnSolid: { flex: 1, backgroundColor: T.coral, borderRadius: 12, paddingVertical: 13, alignItems: 'center' },
  footerBtnSolidTxt: { fontSize: 13.5, fontWeight: '700', color: T.white },

  // search + date
  toolbar: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingHorizontal: 16, paddingTop: 12 },
  searchBox: { flex: 1, flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: T.white, borderRadius: 12, borderWidth: 1, borderColor: T.border, paddingHorizontal: 12, height: 42 },
  searchInput: { flex: 1, fontSize: 13.5, color: T.ink, paddingVertical: 0 },
  dateBtn: { flexDirection: 'row', alignItems: 'center', gap: 6, height: 42, paddingHorizontal: 12, borderRadius: 12, backgroundColor: T.white, borderWidth: 1, borderColor: T.border, maxWidth: 150 },
  dateBtnOn: { backgroundColor: T.coral, borderColor: T.coral },
  dateBtnTxt: { fontSize: 12.5, fontWeight: '700', color: T.coral, flexShrink: 1 },
  dateX: { width: 30, height: 30, borderRadius: 15, backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' },
  countRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingHorizontal: 18, paddingTop: 10 },
  countTxt: { fontSize: 12, color: T.ink3, fontWeight: '600' },
  clearLink: { fontSize: 12, color: T.coral, fontWeight: '800' },
  loadingBody: { flex: 1, justifyContent: 'center', alignItems: 'center' },
  retryBtn: { marginTop: 14, paddingHorizontal: 18, paddingVertical: 9, borderRadius: 999, borderWidth: 1.5, borderColor: T.coral },
  retryTxt: { fontSize: 13, fontWeight: '700', color: T.coral },

  // pager
  pager: { alignItems: 'center', gap: 10, paddingTop: 10 },
  pagerInfo: { fontSize: 11.5, color: T.ink3, fontWeight: '600' },
  pagerRow: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  pgBtn: { minWidth: 34, height: 34, borderRadius: 10, paddingHorizontal: 6, backgroundColor: T.white, borderWidth: 1, borderColor: T.border, justifyContent: 'center', alignItems: 'center' },
  pgBtnOn: { backgroundColor: T.coral, borderColor: T.coral },
  pgBtnOff: { opacity: 0.4 },
  pgTxt: { fontSize: 13, fontWeight: '700', color: T.ink2 },
  pgTxtOn: { color: T.white },
  pgDots: { fontSize: 14, color: T.ink3, paddingHorizontal: 2 },

  // date sheet
  overlay: { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  sheet: { backgroundColor: T.white, borderTopLeftRadius: 24, borderTopRightRadius: 24, paddingTop: 14, paddingBottom: 24, paddingHorizontal: 16 },
  sheetHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 10 },
  sheetTitle: { fontSize: 17, fontWeight: '800', color: T.ink },
  cols: { flexDirection: 'row', gap: 8 },
  col: { flex: 1 },
  colTitle: { fontSize: 11, fontWeight: '800', color: T.ink3, letterSpacing: 0.5, marginBottom: 6, textAlign: 'center' },
  colScroll: { height: 220, backgroundColor: T.bg, borderRadius: 12, borderWidth: 1, borderColor: T.border },
  opt: { paddingVertical: 9, paddingHorizontal: 8, alignItems: 'center' },
  optOn: { backgroundColor: T.coral, borderRadius: 8, margin: 3 },
  optTxt: { fontSize: 13, color: T.ink2, fontWeight: '600' },
  optTxtOn: { color: T.white, fontWeight: '800' },
  sheetPreview: { fontSize: 12, color: T.ink3, textAlign: 'center', marginTop: 12 },
  sheetFoot: { flexDirection: 'row', gap: 10, marginTop: 14 },
});