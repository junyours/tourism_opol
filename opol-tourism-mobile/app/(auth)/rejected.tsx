import React, { useState, useEffect } from 'react';
import {
  View, Text, StyleSheet, StatusBar, TouchableOpacity,
  ScrollView, TextInput, Alert, ActivityIndicator,
  KeyboardAvoidingView, Platform, Image, Keyboard,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useRouter, useLocalSearchParams } from 'expo-router';
import * as ImagePicker from 'expo-image-picker';
import { useAuthStore } from '../../src/stores/authStore';
import { BASE_URL } from '../../src/services/api';

const T = {
  coral:     '#e85d4f',
  coralDark: '#c73e2f',
  teal:      '#e85d4f',
  ink:       '#2d1f1c',
  ink2:      '#5c4038',
  ink3:      '#9b7b6e',
  warmWhite: '#fefcf8',
  sand:      '#f0ebe0',
  border:    '#f0e4dc',
};

const BARANGAYS = [
  { id: 1,  name: 'Awang' },
  { id: 2,  name: 'Bagocboc' },
  { id: 3,  name: 'Barra' },
  { id: 4,  name: 'Bonbon' },
  { id: 5,  name: 'Cauyonan' },
  { id: 6,  name: 'Igpit' },
  { id: 7,  name: 'Limonda' },
  { id: 8,  name: 'Luyong Bonbon' },
  { id: 9,  name: 'Malanang' },
  { id: 10, name: 'Nangcaon' },
  { id: 11, name: 'Patag' },
  { id: 12, name: 'Poblacion' },
  { id: 13, name: 'Taboc' },
  { id: 14, name: 'Tingalan' },
];

type DocImage = { uri: string; name: string; type: string } | null;

export default function RejectedScreen() {
  const { email, reason, full_name, phone: phoneParam, barangay_id } =
    useLocalSearchParams<{
      email: string;
      reason: string;
      full_name?: string;
      phone?: string;
      barangay_id?: string;
    }>();

  const router = useRouter();
  const { logout } = useAuthStore();

  // lift the form above the keyboard
  const [kb, setKb] = useState(0);
  useEffect(() => {
    const show = Keyboard.addListener('keyboardDidShow', e => setKb(e.endCoordinates?.height ?? 0));
    const hide = Keyboard.addListener('keyboardDidHide', () => setKb(0));
    return () => { show.remove(); hide.remove(); };
  }, []);

  const [editing, setEditing]       = useState(false);
  const [submitting, setSubmitting] = useState(false);

  // Pre-fill from params
  const [fullName, setFullName]     = useState(full_name ?? '');
  const [phone, setPhone]           = useState(phoneParam ?? '');
  const [barangayId, setBarangayId] = useState<number | null>(
    barangay_id ? parseInt(barangay_id) : null
  );
  const [showBarangay, setShowBarangay] = useState(false);

  // Two separate image slots — same as register
  const [barangayClearance, setBarangayClearance] = useState<DocImage>(null);
  const [validId, setValidId]                     = useState<DocImage>(null);

  const selectedBarangay = BARANGAYS.find(b => b.id === barangayId);
  const ALLOWED_MIME     = ['image/jpeg', 'image/jpg', 'image/png'];

  const pickImage = async (slot: 'barangay_clearance' | 'valid_id') => {
    const { status } = await ImagePicker.requestMediaLibraryPermissionsAsync();
    if (status !== 'granted') {
      Alert.alert('Permission Required', 'Please allow access to your photo library.');
      return;
    }
    const result = await ImagePicker.launchImageLibraryAsync({
      mediaTypes: ['images'] as any,
      allowsMultipleSelection: false,
      allowsEditing: false,
      quality: 0.85,
    });
    if (result.canceled || result.assets.length === 0) return;

    const a    = result.assets[0];
    const mime = a.mimeType ?? 'image/jpeg';

    if (!ALLOWED_MIME.includes(mime.toLowerCase())) {
      Alert.alert('Invalid File Type', 'Only JPG and PNG images are accepted.');
      return;
    }

    const doc: DocImage = {
      uri:  a.uri,
      name: a.fileName ?? `${slot}_${Date.now()}.jpg`,
      type: mime,
    };

    if (slot === 'barangay_clearance') setBarangayClearance(doc);
    else setValidId(doc);
  };

  const removeImage = (slot: 'barangay_clearance' | 'valid_id') => {
    if (slot === 'barangay_clearance') setBarangayClearance(null);
    else setValidId(null);
  };

  const handleResubmit = async () => {
    if (!fullName.trim())     { Alert.alert('Missing', 'Please enter your full name.'); return; }
    if (!phone.trim())        { Alert.alert('Missing', 'Phone number is required.'); return; }
    if (phone.trim().length !== 11) { Alert.alert('Invalid Phone', 'Phone number must be exactly 11 digits.'); return; }
    if (!barangayId)          { Alert.alert('Missing', 'Please select your barangay.'); return; }
    if (!barangayClearance)   { Alert.alert('Missing Document', 'Please upload your Barangay Clearance.'); return; }
    if (!validId)             { Alert.alert('Missing Document', 'Please upload your Valid ID.'); return; }

    try {
      setSubmitting(true);
      const formData = new FormData();
      formData.append('email',        email ?? '');
      formData.append('full_name',    fullName.trim());
      formData.append('phone',        phone.trim());
      formData.append('barangay_id',  String(barangayId));
      formData.append('documents[0]', { uri: barangayClearance.uri, name: barangayClearance.name, type: barangayClearance.type } as any);
      formData.append('documents[1]', { uri: validId.uri,           name: validId.name,           type: validId.type           } as any);

      const res  = await fetch(`${BASE_URL}/auth/resubmit`, {
        method:  'POST',
        headers: { 'Accept': 'application/json' },
        body:    formData,
      });
      const data = await res.json();

      if (!res.ok) { Alert.alert('Error', data?.message ?? 'Resubmission failed.'); return; }

      router.replace({
        pathname: '/(auth)/waiting-approval',
        params:   { email: email ?? '' },
      });
    } catch {
      Alert.alert('Error', 'Something went wrong. Please try again.');
    } finally {
      setSubmitting(false);
    }
  };

  const handleLogout = async () => {
    await logout();
    router.replace('/(auth)/login');
  };

  // Reusable image slot — same as register
  const ImageSlot = ({
    label, sublabel, icon, slot, image,
  }: {
    label: string; sublabel: string; icon: string;
    slot: 'barangay_clearance' | 'valid_id'; image: DocImage;
  }) => (
    <View style={s.imageSlotWrap}>
      <View style={s.imageSlotHeader}>
        <View style={s.imageSlotIconWrap}>
          <Ionicons name={icon as any} size={14} color={T.teal} />
        </View>
        <View style={{ flex: 1 }}>
          <Text style={s.imageSlotLabel}>{label}</Text>
          <Text style={s.imageSlotSub}>{sublabel}</Text>
        </View>
        {image && (
          <TouchableOpacity onPress={() => removeImage(slot)} hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}>
            <Ionicons name="close-circle" size={20} color={T.coral} />
          </TouchableOpacity>
        )}
      </View>
      {image ? (
        <TouchableOpacity onPress={() => pickImage(slot)} activeOpacity={0.85} style={s.imagePreviewWrap}>
          <Image source={{ uri: image.uri }} style={s.imagePreview} resizeMode="cover" />
          <View style={s.imagePreviewOverlay}>
            <Ionicons name="camera-outline" size={18} color="#fff" />
            <Text style={s.imagePreviewChangeText}>Tap to change</Text>
          </View>
        </TouchableOpacity>
      ) : (
        <TouchableOpacity style={s.imageUploadSlot} onPress={() => pickImage(slot)} activeOpacity={0.8}>
          <View style={s.imageUploadIcon}>
            <Ionicons name="cloud-upload-outline" size={22} color={T.teal} />
          </View>
          <Text style={s.imageUploadText}>Tap to upload</Text>
          <Text style={s.imageUploadSub}>JPG or PNG only · Max 5MB</Text>
        </TouchableOpacity>
      )}
    </View>
  );

  return (
    <View style={{ flex: 1, backgroundColor: '#c73e2f' }}>
      <StatusBar barStyle="light-content" />
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView contentContainerStyle={{ flexGrow: 1, paddingBottom: kb > 0 ? kb + 80 : 0 }} keyboardShouldPersistTaps="handled" showsVerticalScrollIndicator={false}>

          {/* ── Header ── */}
          <LinearGradient colors={['#c73e2f', '#e85d4f']} style={s.header}>
            <View style={s.logoRow}>
              <Ionicons name="leaf-outline" size={18} color="#ffd9d3" />
              <Text style={s.brandText}>Opol Tourism</Text>
            </View>
          </LinearGradient>

          {/* ── Card ── */}
          <View style={s.card}>

            <View style={s.iconWrap}>
              <LinearGradient colors={['#fff1f0', '#fde8e8']} style={s.iconCircle}>
                <Ionicons name="close-circle-outline" size={48} color={T.coral} />
              </LinearGradient>
            </View>

            <Text style={s.title}>Application Rejected</Text>
            <Text style={s.subtitle}>
              Your Local Provider account was not approved. Please review the reason below and resubmit with the correct information.
            </Text>

            {/* Reason Box */}
            {!!reason && (
              <View style={s.reasonCard}>
                <View style={s.reasonHeader}>
                  <Ionicons name="alert-circle" size={16} color={T.coral} />
                  <Text style={s.reasonTitle}>Reason for Rejection</Text>
                </View>
                <Text style={s.reasonText}>{reason}</Text>
              </View>
            )}

            {/* ── Edit Form ── */}
            {editing ? (
              <View>
                <Text style={s.formTitle}>Update Your Application</Text>

                {/* Full Name */}
                <Text style={s.label}>Full Name *</Text>
                <View style={s.inputRow}>
                  <Ionicons name="person-outline" size={15} color={T.ink3} style={{ marginRight: 8 }} />
                  <TextInput
                    style={[s.input, { flex: 1 }]}
                    placeholder="Full Name"
                    placeholderTextColor={T.ink3}
                    value={fullName}
                    onChangeText={setFullName}
                    autoCapitalize="words"
                  />
                </View>

                {/* Phone */}
                <Text style={s.label}>Phone Number *</Text>
                <View style={s.inputRow}>
                  <Ionicons name="call-outline" size={15} color={T.ink3} style={{ marginRight: 8 }} />
                  <TextInput
                    style={[s.input, { flex: 1 }]}
                    placeholder="11-digit phone number"
                    placeholderTextColor={T.ink3}
                    value={phone}
                    onChangeText={setPhone}
                    keyboardType="phone-pad"
                    maxLength={11}
                  />
                  {phone.length > 0 && (
                    <Text style={{ fontSize: 11, color: phone.length === 11 ? T.teal : T.ink3 }}>
                      {phone.length}/11
                    </Text>
                  )}
                </View>

                {/* Barangay */}
                <Text style={s.label}>Barangay *</Text>
                <TouchableOpacity style={s.inputRow} onPress={() => setShowBarangay(!showBarangay)} activeOpacity={0.8}>
                  <Ionicons name="location-outline" size={15} color={T.ink3} style={{ marginRight: 8 }} />
                  <Text style={[s.input, { flex: 1, paddingVertical: 2 }, !selectedBarangay && { color: T.ink3 }]}>
                    {selectedBarangay ? selectedBarangay.name : 'Select Barangay'}
                  </Text>
                  <Ionicons name={showBarangay ? 'chevron-up' : 'chevron-down'} size={15} color={T.ink3} />
                </TouchableOpacity>

                {showBarangay && (
                  <View style={s.dropdown}>
                    {BARANGAYS.map(b => (
                      <TouchableOpacity
                        key={b.id}
                        style={[s.dropdownItem, barangayId === b.id && s.dropdownItemActive]}
                        onPress={() => { setBarangayId(b.id); setShowBarangay(false); }}
                        activeOpacity={0.8}
                      >
                        <Text style={[s.dropdownText, barangayId === b.id && s.dropdownTextActive]}>{b.name}</Text>
                        {barangayId === b.id && <Ionicons name="checkmark" size={14} color={T.coral} />}
                      </TouchableOpacity>
                    ))}
                  </View>
                )}

                {/* Documents */}
                <Text style={s.label}>Updated Documents *</Text>
                <Text style={s.hint}>Upload your corrected Barangay Clearance and Valid ID</Text>

                {/* Status pills */}
                <View style={s.docStatusRow}>
                  <View style={[s.docStatusPill, barangayClearance ? s.docStatusPillDone : s.docStatusPillPending]}>
                    <Ionicons name={barangayClearance ? 'checkmark-circle' : 'ellipse-outline'} size={12} color={barangayClearance ? T.teal : T.ink3} />
                    <Text style={[s.docStatusText, barangayClearance && s.docStatusTextDone]}>Barangay Clearance</Text>
                  </View>
                  <View style={[s.docStatusPill, validId ? s.docStatusPillDone : s.docStatusPillPending]}>
                    <Ionicons name={validId ? 'checkmark-circle' : 'ellipse-outline'} size={12} color={validId ? T.teal : T.ink3} />
                    <Text style={[s.docStatusText, validId && s.docStatusTextDone]}>Valid ID</Text>
                  </View>
                </View>

                <ImageSlot
                  label="Barangay Clearance"
                  sublabel="Official clearance from your barangay"
                  icon="document-text-outline"
                  slot="barangay_clearance"
                  image={barangayClearance}
                />
                <ImageSlot
                  label="Valid ID"
                  sublabel="Government-issued ID (front side)"
                  icon="card-outline"
                  slot="valid_id"
                  image={validId}
                />

                <TouchableOpacity
                  onPress={handleResubmit}
                  disabled={submitting}
                  activeOpacity={0.88}
                  style={{ borderRadius: 12, overflow: 'hidden', marginTop: 20 }}
                >
                  <LinearGradient colors={[T.coral, T.coralDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={s.btn}>
                    {submitting
                      ? <ActivityIndicator color="#fff" />
                      : <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                          <Ionicons name="send-outline" size={17} color="#fff" />
                          <Text style={s.btnText}>Resubmit Application</Text>
                        </View>
                    }
                  </LinearGradient>
                </TouchableOpacity>

                <TouchableOpacity style={s.cancelBtn} onPress={() => setEditing(false)}>
                  <Text style={s.cancelText}>Cancel</Text>
                </TouchableOpacity>
              </View>

            ) : (
              <TouchableOpacity
                onPress={() => setEditing(true)}
                activeOpacity={0.88}
                style={{ borderRadius: 12, overflow: 'hidden', marginTop: 8 }}
              >
                <LinearGradient colors={[T.coral, T.coralDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={s.btn}>
                  <Ionicons name="create-outline" size={17} color="#fff" />
                  <Text style={s.btnText}>Edit &amp; Resubmit</Text>
                </LinearGradient>
              </TouchableOpacity>
            )}

            <TouchableOpacity onPress={handleLogout} style={s.logoutBtn}>
              <Text style={s.logoutText}>Back to Login</Text>
            </TouchableOpacity>

          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </View>
  );
}

const s = StyleSheet.create({
  header:            { paddingTop: 56, paddingBottom: 52, paddingHorizontal: 28 },
  logoRow:           { flexDirection: 'row', alignItems: 'center', gap: 8 },
  brandText:         { fontSize: 16, fontWeight: '700', color: '#fff' },
  card:              { flex: 1, backgroundColor: T.warmWhite, borderTopLeftRadius: 28, borderTopRightRadius: 28, marginTop: -20, paddingHorizontal: 28, paddingTop: 36, paddingBottom: 48 },
  iconWrap:          { alignSelf: 'center', marginBottom: 20 },
  iconCircle:        { width: 100, height: 100, borderRadius: 50, justifyContent: 'center', alignItems: 'center' },
  title:             { fontSize: 24, fontWeight: '800', color: T.ink, textAlign: 'center', marginBottom: 12 },
  subtitle:          { fontSize: 13, color: T.ink3, textAlign: 'center', lineHeight: 20, marginBottom: 24 },
  reasonCard:        { backgroundColor: 'rgba(232,93,79,0.07)', borderWidth: 1.5, borderColor: 'rgba(232,93,79,0.2)', borderRadius: 12, padding: 16, marginBottom: 24 },
  reasonHeader:      { flexDirection: 'row', alignItems: 'center', gap: 8, marginBottom: 8 },
  reasonTitle:       { fontSize: 13, fontWeight: '700', color: T.coral },
  reasonText:        { fontSize: 13, color: T.ink2, lineHeight: 20 },
  formTitle:         { fontSize: 16, fontWeight: '800', color: T.ink, marginBottom: 16 },
  label:             { fontSize: 10, fontWeight: '700', letterSpacing: 1, textTransform: 'uppercase', color: T.ink2, marginBottom: 6, marginTop: 12 },
  hint:              { fontSize: 11, color: T.ink3, marginBottom: 8, lineHeight: 16 },
  inputRow:          { flexDirection: 'row', alignItems: 'center', borderWidth: 1.5, borderColor: T.border, borderRadius: 10, paddingHorizontal: 13, paddingVertical: 11, backgroundColor: '#fff', marginBottom: 4 },
  input:             { fontSize: 14, color: T.ink, paddingVertical: 0 },
  dropdown:          { borderWidth: 1.5, borderColor: T.border, borderRadius: 10, backgroundColor: '#fff', marginTop: 4, marginBottom: 4, overflow: 'hidden' },
  dropdownItem:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 14, paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: T.sand },
  dropdownItemActive:{ backgroundColor: 'rgba(232,93,79,0.05)' },
  dropdownText:      { fontSize: 14, color: T.ink3 },
  dropdownTextActive:{ color: T.coral, fontWeight: '700' },

  // Doc status pills
  docStatusRow:         { flexDirection: 'row', gap: 8, marginBottom: 12 },
  docStatusPill:        { flexDirection: 'row', alignItems: 'center', gap: 5, paddingHorizontal: 10, paddingVertical: 5, borderRadius: 20, borderWidth: 1 },
  docStatusPillPending: { backgroundColor: 'rgba(0,0,0,0.03)', borderColor: T.border },
  docStatusPillDone:    { backgroundColor: 'rgba(232,93,79,0.08)', borderColor: 'rgba(232,93,79,0.25)' },
  docStatusText:        { fontSize: 11, color: T.ink3, fontWeight: '500' },
  docStatusTextDone:    { color: T.teal, fontWeight: '600' },

  // Image slots
  imageSlotWrap:          { borderWidth: 1.5, borderColor: T.border, borderRadius: 12, backgroundColor: '#fff', marginBottom: 12, overflow: 'hidden' },
  imageSlotHeader:        { flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 14, paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: T.sand },
  imageSlotIconWrap:      { width: 30, height: 30, borderRadius: 8, backgroundColor: 'rgba(232,93,79,0.08)', justifyContent: 'center', alignItems: 'center' },
  imageSlotLabel:         { fontSize: 13, fontWeight: '700', color: T.ink },
  imageSlotSub:           { fontSize: 11, color: T.ink3, marginTop: 1 },
  imageUploadSlot:        { paddingVertical: 24, alignItems: 'center', gap: 5 },
  imageUploadIcon:        { width: 44, height: 44, borderRadius: 22, backgroundColor: 'rgba(232,93,79,0.06)', justifyContent: 'center', alignItems: 'center', marginBottom: 4 },
  imageUploadText:        { fontSize: 13, fontWeight: '600', color: T.teal },
  imageUploadSub:         { fontSize: 11, color: T.ink3, marginTop: 1 },
  imagePreviewWrap:       { position: 'relative' },
  imagePreview:           { width: '100%', height: 160, backgroundColor: T.sand },
  imagePreviewOverlay:    { position: 'absolute', bottom: 0, left: 0, right: 0, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 8, backgroundColor: 'rgba(0,0,0,0.45)' },
  imagePreviewChangeText: { fontSize: 12, color: '#fff', fontWeight: '600' },

  btn:       { paddingVertical: 14, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 },
  btnText:   { color: '#fff', fontWeight: '700', fontSize: 15 },
  cancelBtn: { paddingVertical: 14, alignItems: 'center' },
  cancelText:{ fontSize: 14, color: T.ink3 },
  logoutBtn: { paddingVertical: 16, alignItems: 'center', marginTop: 8 },
  logoutText:{ fontSize: 13, color: T.ink3 },
});