import React, { useState, useEffect, useCallback } from 'react';
import {
  View, Text, StyleSheet, FlatList, TouchableOpacity,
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
const pill = StyleSheet.create({
  wrap: { paddingHorizontal: 9, paddingVertical: 3, borderRadius: 999, alignSelf: 'flex-start' },
  txt:  { fontSize: 11, fontWeight: '700' },
});

export default function PaymentHistoryScreen() {
  const insets = useSafeAreaInsets();
  const [rows, setRows] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [selected, setSelected] = useState<any>(null);

  const load = useCallback(async () => {
    try {
      const res = await bookingApi.paymentHistory();
      setRows(res.data?.data ?? []);
    } catch (e) {
      console.warn('PaymentHistory load error', e);
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useFocusEffect(useCallback(() => { load(); }, [load]));

  const shareReceipt = async (row: any) => {
    await Share.share({
      message:
        `Payment Receipt\n${row.title}\n${row.type_label}\n\n` +
        `Amount paid: ${formatPeso(row.amount)}\n` +
        `Method: ${methodLabel(row.payment_method)}\n` +
        `Reference: ${row.payment_reference ?? '—'}\n` +
        `Paid on: ${row.paid_at ? displayDate(row.paid_at) : '—'}`,
    });
  };

  if (loading) {
    return (
      <View style={s.loadingRoot}>
        <ActivityIndicator size="large" color={T.coral} />
      </View>
    );
  }

  return (
    <View style={s.root}>
      <LinearGradient colors={[T.coralDark, T.coral]} style={[s.header, { paddingTop: insets.top + 12 }]}>
        <TouchableOpacity onPress={() => router.back()} style={s.backBtn}>
          <Ionicons name="arrow-back" size={22} color={T.white} />
        </TouchableOpacity>
        <Text style={s.headerTitle}>Payment History</Text>
        <View style={{ width: 36 }} />
      </LinearGradient>

      <FlatList
        data={rows}
        keyExtractor={(item) => item.id}
        contentContainerStyle={s.list}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} tintColor={T.coral} />
        }
        ListEmptyComponent={
          <View style={s.empty}>
            <Ionicons name="receipt-outline" size={48} color={T.ink3} />
            <Text style={s.emptyTitle}>No payments yet</Text>
            <Text style={s.emptySub}>Your paid bookings will show up here.</Text>
          </View>
        }
        renderItem={({ item }) => (
          <TouchableOpacity style={s.card} onPress={() => setSelected(item)} activeOpacity={0.85}>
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
        )}
      />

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

            <View style={s.detailBody}>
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
            </View>

            <View style={s.detailFooter}>
              <TouchableOpacity style={s.footerBtnOutline} onPress={() => shareReceipt(selected)}>
                <Ionicons name="share-outline" size={16} color={T.coral} />
                <Text style={s.footerBtnOutlineTxt}>Share receipt</Text>
              </TouchableOpacity>
              <TouchableOpacity
                style={s.footerBtnSolid}
                onPress={() => { setSelected(null); router.push(`/(tourist)/(tabs)/bookings/${selected.id}` as any); }}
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
  detailBody: { flex: 1, padding: 16 },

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
});