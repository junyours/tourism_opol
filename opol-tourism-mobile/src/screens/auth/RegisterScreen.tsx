import React, { useState, useRef, useEffect } from 'react';
import {
  View, Text, TextInput, TouchableOpacity, StyleSheet,
  KeyboardAvoidingView, Platform, ScrollView, Alert, Keyboard,
  ActivityIndicator, StatusBar, Image, Modal,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import * as ImagePicker from 'expo-image-picker';
import { useAuthStore } from '../../../src/stores/authStore';
import TermsModal from '../../../src/components/TermsModal';
import CountryPickerModal from '../../../src/components/CountryPickerModal';
import PasswordStrength, { isPasswordValid } from '../../../src/components/PasswordStrength';

const T = {
  coral:     '#e85d4f',
  coralDark: '#c73e2f',
  teal:      '#e85d4f',   // was green — now the app coral
  ok:        '#2d6a4f',   // success ticks only (e.g. passwords match)
  ink:       '#2d1f1c',
  ink2:      '#5c4038',
  ink3:      '#9b7b6e',
  warmWhite: '#fefcf8',
  sand:      '#f0ebe0',
  border:    '#f0e4dc',
};

const OVERLAP = 28;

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

const ORIGIN_OPTIONS = [
  { value: 'opol',             label: 'Opol (This Municipality)' },
  { value: 'misamis_oriental', label: 'Misamis Oriental (This Province)' },
  { value: 'other_province',   label: 'Other Province' },
  { value: 'foreign',          label: 'Foreign Country' },
];

type Role     = 'tourist' | 'local_provider';
type DocImage = { uri: string; name: string; type: string } | null;

export default function RegisterScreen() {
  const [role, setRole]                         = useState<Role>('tourist');
  const [showRoleDropdown, setShowRoleDropdown] = useState(false);

  const fullNameVal = useRef('');
  const emailVal    = useRef('');
  const phoneVal    = useRef('');
  const passwordVal = useRef('');
  const confirmVal  = useRef('');

  const fullNameRef = useRef<TextInput>(null);
  const emailRef    = useRef<TextInput>(null);
  const phoneRef    = useRef<TextInput>(null);
  const passwordRef = useRef<TextInput>(null);
  const confirmRef  = useRef<TextInput>(null);

  const [showPass, setShowPass]         = useState({ password: false, confirm: false });
  const [sex, setSex]                   = useState<'male' | 'female' | ''>('');
  const [origin, setOrigin]             = useState('');
  const [country, setCountry]           = useState('');
  const [showCountry, setShowCountry]   = useState(false);
  const [barangayId, setBarangayId]     = useState<number | null>(null);
  const [showBarangay, setShowBarangay] = useState(false);
  const [phoneText, setPhoneText]       = useState('');
  const [pwText, setPwText]             = useState('');
  const [confirmText, setConfirmText]     = useState('');
  const [successVisible, setSuccessVisible] = useState(false);

  const [barangayClearance, setBarangayClearance] = useState<DocImage>(null);
  const [validId, setValidId]                     = useState<DocImage>(null);

  // ── Terms state ───────────────────────────────────────────
  const [termsAgreed, setTermsAgreed]     = useState(false);
  const [showTermsModal, setShowTermsModal] = useState(false);

  const { register, isLoading } = useAuthStore();
  const router = useRouter();

  // ── Keyboard: lift the form above the keyboard and scroll the tapped field into view ──
  const scrollRef = useRef<ScrollView>(null);
  const [kb, setKb] = useState(0);
  useEffect(() => {
    const show = Keyboard.addListener('keyboardDidShow', e => setKb(e.endCoordinates?.height ?? 0));
    const hide = Keyboard.addListener('keyboardDidHide', () => setKb(0));
    return () => { show.remove(); hide.remove(); };
  }, []);
  const scrollToInput = (input: React.RefObject<any>) => {
    setTimeout(() => {
      const inner = (scrollRef.current as any)?.getInnerViewRef?.();
      if (!input.current || !inner) return;
      input.current.measureLayout(
        inner,
        (_x: number, y: number) => scrollRef.current?.scrollTo({ y: Math.max(0, y - 140), animated: true }),
        () => {},
      );
    }, 250);
  };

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

  const handleRegister = async () => {
    const full_name             = fullNameVal.current.trim();
    const email                 = emailVal.current.trim();
    const phone                 = phoneVal.current.trim();
    const password              = passwordVal.current;
    const password_confirmation = confirmVal.current;

    if (!full_name || !email || !password) {
      Alert.alert('Missing Fields', 'Please fill in all required fields.'); return;
    }
    if (!email.toLowerCase().endsWith('@gmail.com')) {
      Alert.alert('Invalid Email', 'Only Gmail addresses are accepted (e.g. yourname@gmail.com).'); return;
    }
    if (!isPasswordValid(password)) {
      Alert.alert('Weak Password', 'Your password needs at least 8 characters, one capital letter, one number and one special character.'); return;
    }
    if (password !== password_confirmation) {
      Alert.alert('Password Mismatch', 'Passwords do not match.'); return;
    }
    if (!phone) {
      Alert.alert('Missing Field', 'Phone number is required.'); return;
    }
    if (phone.length !== 11) {
      Alert.alert('Invalid Phone', 'Phone number must be exactly 11 digits.'); return;
    }
    if (role === 'tourist') {
      if (!sex)    { Alert.alert('Missing Field', 'Please select your sex.'); return; }
      if (!origin) { Alert.alert('Missing Field', 'Please select your origin.'); return; }
      if (origin === 'foreign' && !country) { Alert.alert('Missing Field', 'Please select your country.'); return; }
    }
    if (role === 'local_provider') {
      if (!barangayId)        { Alert.alert('Missing Field', 'Please select your barangay.'); return; }
      if (!barangayClearance) { Alert.alert('Missing Document', 'Please upload your Barangay Clearance.'); return; }
      if (!validId)           { Alert.alert('Missing Document', 'Please upload your Valid ID.'); return; }
    }
    if (!termsAgreed) {
      Alert.alert('Terms Required', 'Please read and agree to the Terms & Conditions to continue.');
      return;
    }

    try {
      const formData = new FormData();
      formData.append('full_name',             full_name);
      formData.append('email',                 email);
      formData.append('phone',                 phone);
      formData.append('password',              password);
      formData.append('password_confirmation', password_confirmation);
      formData.append('role',                  role);

      if (role === 'tourist') {
        formData.append('sex',    sex);
        formData.append('origin', origin);
        if (origin === 'foreign') formData.append('country', country);
      }

      if (role === 'local_provider') {
        formData.append('barangay_id', String(barangayId));
        if (barangayClearance) {
          formData.append('documents[0]', { uri: barangayClearance.uri, name: barangayClearance.name, type: barangayClearance.type } as any);
        }
        if (validId) {
          formData.append('documents[1]', { uri: validId.uri, name: validId.name, type: validId.type } as any);
        }
      }

      const result = await register(formData);

      if (result?.pending) {
        router.replace({
          pathname: '/(auth)/waiting-approval',
          params:   { email },
        });
      } else {
        // Tourist: account is created but not signed in — show a confirmation, then go to Sign In
        setSuccessVisible(true);
      }
    } catch (err: any) {
      const errors = err?.response?.data?.errors;
      if (errors?.phone) {
        Alert.alert('Phone Already Registered', 'This phone number is already linked to an existing account. Please use a different number.');
      } else if (errors?.email) {
        Alert.alert('Email Already Registered', 'This email address is already linked to an existing account.');
      } else {
        Alert.alert('Registration Failed', err?.response?.data?.message ?? err?.message ?? 'Something went wrong. Please try again.');
      }
    }
  };

  const ImageSlot = ({
    label, sublabel, icon, slot, image,
  }: {
    label: string; sublabel: string; icon: string;
    slot: 'barangay_clearance' | 'valid_id'; image: DocImage;
  }) => (
    <View style={frm.imageSlotWrap}>
      <View style={frm.imageSlotHeader}>
        <View style={frm.imageSlotIconWrap}>
          <Ionicons name={icon as any} size={14} color={T.teal} />
        </View>
        <View style={{ flex: 1 }}>
          <Text style={frm.imageSlotLabel}>{label}</Text>
          <Text style={frm.imageSlotSub}>{sublabel}</Text>
        </View>
        {image && (
          <TouchableOpacity onPress={() => removeImage(slot)} hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}>
            <Ionicons name="close-circle" size={20} color={T.coral} />
          </TouchableOpacity>
        )}
      </View>

      {image ? (
        <TouchableOpacity onPress={() => pickImage(slot)} activeOpacity={0.85} style={frm.imagePreviewWrap}>
          <Image source={{ uri: image.uri }} style={frm.imagePreview} resizeMode="cover" />
          <View style={frm.imagePreviewOverlay}>
            <Ionicons name="camera-outline" size={18} color="#fff" />
            <Text style={frm.imagePreviewChangeText}>Tap to change</Text>
          </View>
        </TouchableOpacity>
      ) : (
        <TouchableOpacity style={frm.imageUploadSlot} onPress={() => pickImage(slot)} activeOpacity={0.8}>
          <View style={frm.imageUploadIcon}>
            <Ionicons name="cloud-upload-outline" size={22} color={T.teal} />
          </View>
          <Text style={frm.imageUploadText}>Tap to upload</Text>
          <Text style={frm.imageUploadSub}>JPG or PNG only · Max 5MB</Text>
        </TouchableOpacity>
      )}
    </View>
  );

  return (
    <View style={{ flex: 1, backgroundColor: '#c73e2f' }}>
      <StatusBar barStyle="light-content" />
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView ref={scrollRef} contentContainerStyle={{ flexGrow: 1, paddingBottom: Platform.OS === 'android' ? kb : 0 }} keyboardShouldPersistTaps="handled" showsVerticalScrollIndicator={false}>

          <LinearGradient colors={['#c73e2f', '#e85d4f']} style={hdr.wrap}>
            <TouchableOpacity style={hdr.back} onPress={() => router.back()}>
              <View style={hdr.backCircle}>
                <Ionicons name="arrow-back" size={18} color="#fff" />
              </View>
            </TouchableOpacity>
            <View style={hdr.heroRow}>
              <View style={hdr.logoMark}>
                <Image source={require('../../../assets/images/logo_opol.png')} style={{ width: 52, height: 52 }} resizeMode="contain" />
              </View>
              <View style={{ flex: 1 }}>
                <Text style={hdr.wonderfulLine}>
                  <Text style={hdr.wonderfulBold}>Wonderful </Text>
                  <Text style={hdr.wonderfulAccent}>Opol.</Text>
                </Text>
                <Text style={hdr.createLine}>Create Account</Text>
                <Text style={hdr.heroSub}>Join as a Tourist or Local Provider{'\n'}in Opol, Misamis Oriental.</Text>
              </View>
            </View>
          </LinearGradient>

          <View style={frm.wrap}>

            <Text style={frm.sectionLabel}>Register as</Text>
            <View style={frm.roleDropdown}>
              <TouchableOpacity
                style={frm.roleDropdownBtn}
                onPress={() => setShowRoleDropdown(p => !p)}
                activeOpacity={0.85}
              >
                <View style={frm.roleDropdownLeft}>
                  <View style={[frm.roleIconWrap, {
                    backgroundColor: role === 'tourist' ? 'rgba(232,93,79,0.1)' : 'rgba(232,93,79,0.1)',
                  }]}>
                    <Ionicons
                      name={role === 'tourist' ? 'person-outline' : 'storefront-outline'}
                      size={18}
                      color={role === 'tourist' ? T.coral : T.teal}
                    />
                  </View>
                  <View>
                    <Text style={frm.roleDropdownValue}>{role === 'tourist' ? 'Tourist' : 'Local Provider'}</Text>
                    <Text style={frm.roleDropdownSub}>{role === 'tourist' ? "Explore Opol's attractions" : 'Offer services & products'}</Text>
                  </View>
                </View>
                <Ionicons name={showRoleDropdown ? 'chevron-up' : 'chevron-down'} size={16} color={T.ink3} />
              </TouchableOpacity>

              {showRoleDropdown && (
                <View style={frm.roleOptions}>
                  {([
                    { value: 'tourist',        label: 'Tourist',        sub: "Explore Opol's attractions",  icon: 'person-outline'     },
                    { value: 'local_provider', label: 'Local Provider', sub: 'Offer services & products',   icon: 'storefront-outline' },
                  ] as { value: Role; label: string; sub: string; icon: string }[]).map(opt => (
                    <TouchableOpacity
                      key={opt.value}
                      style={[frm.roleOption, role === opt.value && frm.roleOptionActive]}
                      onPress={() => {
                        setRole(opt.value);
                        setShowRoleDropdown(false);
                        setTermsAgreed(false); // reset terms when role changes
                      }}
                      activeOpacity={0.8}
                    >
                      <View style={[frm.roleIconWrap, {
                        backgroundColor: role === opt.value
                          ? (opt.value === 'tourist' ? 'rgba(232,93,79,0.1)' : 'rgba(232,93,79,0.1)')
                          : 'rgba(0,0,0,0.04)',
                      }]}>
                        <Ionicons
                          name={opt.icon as any}
                          size={18}
                          color={role === opt.value ? (opt.value === 'tourist' ? T.coral : T.teal) : T.ink3}
                        />
                      </View>
                      <View style={{ flex: 1 }}>
                        <Text style={[frm.roleOptionLabel, role === opt.value && { color: opt.value === 'tourist' ? T.coral : T.teal }]}>
                          {opt.label}
                        </Text>
                        <Text style={frm.roleOptionSub}>{opt.sub}</Text>
                      </View>
                      {role === opt.value && (
                        <Ionicons name="checkmark-circle" size={18} color={opt.value === 'tourist' ? T.coral : T.teal} />
                      )}
                    </TouchableOpacity>
                  ))}
                </View>
              )}
            </View>

            <View style={frm.divider}>
              <View style={frm.dividerLine} />
              <Text style={frm.dividerText}>{role === 'tourist' ? 'Tourist' : 'Local Provider'} Registration</Text>
              <View style={frm.dividerLine} />
            </View>

            {role === 'local_provider' && (
              <View style={frm.infoBanner}>
                <Ionicons name="information-circle-outline" size={16} color={T.teal} />
                <Text style={frm.infoBannerText}>
                  Local Provider accounts require approval from your Barangay Staff before you can log in.
                </Text>
              </View>
            )}

            {/* Full Name */}
            <View style={frm.fieldWrap}>
              <Text style={frm.label}>Full Name *</Text>
              <View style={frm.inputRow}>
                <Ionicons name="person-outline" size={15} color={T.ink3} style={{ marginRight: 8 }} />
                <TextInput
                  ref={fullNameRef}
                  onFocus={() => scrollToInput(fullNameRef)}
                  style={[frm.input, { flex: 1 }]}
                  placeholder="Full Name"
                  placeholderTextColor={T.ink3}
                  defaultValue=""
                  onChangeText={v => { fullNameVal.current = v; }}
                  autoCapitalize="words"
                  returnKeyType="next"
                  autoCorrect={false}
                  onSubmitEditing={() => emailRef.current?.focus()}
                />
              </View>
            </View>

            {/* Email */}
            <View style={frm.fieldWrap}>
              <Text style={frm.label}>Email Address *</Text>
              <View style={frm.inputRow}>
                <Ionicons name="mail-outline" size={15} color={T.ink3} style={{ marginRight: 8 }} />
                <TextInput
                  ref={emailRef}
                  onFocus={() => scrollToInput(emailRef)}
                  style={[frm.input, { flex: 1 }]}
                  placeholder="yourname@gmail.com"
                  placeholderTextColor={T.ink3}
                  defaultValue=""
                  onChangeText={v => { emailVal.current = v; }}
                  autoCapitalize="none"
                  keyboardType="email-address"
                  returnKeyType="next"
                  autoCorrect={false}
                  textContentType="emailAddress"
                  onSubmitEditing={() => phoneRef.current?.focus()}
                />
              </View>
              <Text style={frm.fieldHint}>Only Gmail addresses are accepted (@gmail.com)</Text>
            </View>

            {/* Phone */}
            <View style={frm.fieldWrap}>
              <Text style={frm.label}>Phone Number *</Text>
              <View style={frm.inputRow}>
                <Ionicons name="call-outline" size={15} color={T.ink3} style={{ marginRight: 8 }} />
                <TextInput
                  ref={phoneRef}
                  onFocus={() => scrollToInput(phoneRef)}
                  style={[frm.input, { flex: 1 }]}
                  placeholder="11-digit phone number"
                  placeholderTextColor={T.ink3}
                  defaultValue=""
                  onChangeText={v => { phoneVal.current = v; setPhoneText(v); }}
                  keyboardType="phone-pad"
                  returnKeyType="next"
                  maxLength={11}
                  onSubmitEditing={() => passwordRef.current?.focus()}
                />
                {phoneText.length > 0 && (
                  <Text style={{ fontSize: 11, color: phoneText.length === 11 ? T.ok : T.ink3, marginLeft: 4 }}>
                    {phoneText.length}/11
                  </Text>
                )}
              </View>
            </View>

            {/* Password */}
            <View style={frm.fieldWrap}>
              <Text style={frm.label}>Password *</Text>
              <View style={frm.inputRow}>
                <Ionicons name="lock-closed-outline" size={15} color={T.ink3} style={{ marginRight: 8 }} />
                <TextInput
                  ref={passwordRef}
                  onFocus={() => scrollToInput(passwordRef)}
                  style={[frm.input, { flex: 1 }]}
                  placeholder="Create a strong password"
                  placeholderTextColor={T.ink3}
                  defaultValue=""
                  onChangeText={v => { passwordVal.current = v; setPwText(v); }}
                  secureTextEntry={!showPass.password}
                  autoCapitalize="none"
                  returnKeyType="next"
                  autoCorrect={false}
                  textContentType="newPassword"
                  onSubmitEditing={() => confirmRef.current?.focus()}
                />
                <TouchableOpacity onPress={() => setShowPass(p => ({ ...p, password: !p.password }))}>
                  <Ionicons name={showPass.password ? 'eye-off-outline' : 'eye-outline'} size={15} color={T.ink3} />
                </TouchableOpacity>
              </View>
              <PasswordStrength password={pwText} />
            </View>

            {/* Confirm Password */}
            <View style={frm.fieldWrap}>
              <Text style={frm.label}>Confirm Password *</Text>
              <View style={frm.inputRow}>
                <Ionicons name="lock-closed-outline" size={15} color={T.ink3} style={{ marginRight: 8 }} />
                <TextInput
                  ref={confirmRef}
                  onFocus={() => scrollToInput(confirmRef)}
                  style={[frm.input, { flex: 1 }]}
                  placeholder="Confirm Password"
                  placeholderTextColor={T.ink3}
                  defaultValue=""
                  onChangeText={v => { confirmVal.current = v; setConfirmText(v); }}
                  secureTextEntry={!showPass.confirm}
                  autoCapitalize="none"
                  returnKeyType="done"
                  autoCorrect={false}
                  textContentType="newPassword"
                  onSubmitEditing={handleRegister}
                />
                <TouchableOpacity onPress={() => setShowPass(p => ({ ...p, confirm: !p.confirm }))}>
                  <Ionicons name={showPass.confirm ? 'eye-off-outline' : 'eye-outline'} size={15} color={T.ink3} />
                </TouchableOpacity>
              </View>
              {confirmText.length > 0 && (
                <Text style={[frm.fieldHint, { color: confirmText === pwText ? T.ok : T.coral, fontWeight: '600' }]}>
                  {confirmText === pwText ? 'Passwords match' : 'Passwords do not match'}
                </Text>
              )}
            </View>

            {/* Tourist-only fields */}
            {role === 'tourist' && (
              <>
                <Text style={frm.sectionLabel}>Sex *</Text>
                <View style={frm.sexRow}>
                  {(['male', 'female'] as const).map(opt => (
                    <TouchableOpacity key={opt} style={[frm.sexBtn, sex === opt && frm.sexBtnActive]} onPress={() => setSex(opt)} activeOpacity={0.8}>
                      <Ionicons name={opt === 'male' ? 'man-outline' : 'woman-outline'} size={18} color={sex === opt ? T.coral : T.ink3} />
                      <Text style={[frm.sexText, sex === opt && frm.sexTextActive]}>{opt === 'male' ? 'Male' : 'Female'}</Text>
                      {sex === opt && <Ionicons name="checkmark-circle" size={14} color={T.coral} />}
                    </TouchableOpacity>
                  ))}
                </View>

                <Text style={frm.sectionLabel}>Where are you from? *</Text>
                <View style={frm.originWrap}>
                  {ORIGIN_OPTIONS.map(opt => (
                    <TouchableOpacity key={opt.value} style={[frm.originBtn, origin === opt.value && frm.originBtnActive]} onPress={() => {
                      setOrigin(opt.value);
                      if (opt.value === 'foreign') setShowCountry(true);
                      else setCountry('');
                    }} activeOpacity={0.8}>
                      <View style={[frm.originDot, { backgroundColor: origin === opt.value ? T.coral : T.border }]} />
                      <Text style={[frm.originText, origin === opt.value && frm.originTextActive]}>
                        {opt.value === 'foreign' && origin === 'foreign' && country ? `Foreign Country · ${country}` : opt.label}
                      </Text>
                      {opt.value === 'foreign' && origin === 'foreign' && country ? (
                        <Text style={frm.originChange} onPress={() => setShowCountry(true)}>Change</Text>
                      ) : null}
                      {origin === opt.value && <Ionicons name="checkmark-circle" size={14} color={T.coral} />}
                    </TouchableOpacity>
                  ))}
                </View>
              </>
            )}

            {/* Local Provider-only fields */}
            {role === 'local_provider' && (
              <>
                <View style={frm.fieldWrap}>
                  <Text style={frm.label}>Barangay *</Text>
                  <TouchableOpacity style={frm.inputRow} onPress={() => setShowBarangay(!showBarangay)} activeOpacity={0.8}>
                    <Ionicons name="location-outline" size={15} color={T.ink3} style={{ marginRight: 8 }} />
                    <Text style={[frm.input, { flex: 1, paddingVertical: 2 }, !selectedBarangay && { color: T.ink3 }]}>
                      {selectedBarangay ? selectedBarangay.name : 'Select Barangay'}
                    </Text>
                    <Ionicons name={showBarangay ? 'chevron-up' : 'chevron-down'} size={15} color={T.ink3} />
                  </TouchableOpacity>

                  {showBarangay && (
                    <View style={frm.dropdown}>
                      {BARANGAYS.map(b => (
                        <TouchableOpacity
                          key={b.id}
                          style={[frm.dropdownItem, barangayId === b.id && frm.dropdownItemActive]}
                          onPress={() => { setBarangayId(b.id); setShowBarangay(false); }}
                          activeOpacity={0.8}
                        >
                          <Text style={[frm.dropdownText, barangayId === b.id && frm.dropdownTextActive]}>{b.name}</Text>
                          {barangayId === b.id && <Ionicons name="checkmark" size={14} color={T.coral} />}
                        </TouchableOpacity>
                      ))}
                    </View>
                  )}
                </View>

                <View style={frm.fieldWrap}>
                  <Text style={frm.label}>Required Documents *</Text>
                  <Text style={frm.hint}>Upload one JPG or PNG image per document for identity verification</Text>

                  <View style={frm.docStatusRow}>
                    <View style={[frm.docStatusPill, barangayClearance ? frm.docStatusPillDone : frm.docStatusPillPending]}>
                      <Ionicons name={barangayClearance ? 'checkmark-circle' : 'ellipse-outline'} size={12} color={barangayClearance ? T.teal : T.ink3} />
                      <Text style={[frm.docStatusText, barangayClearance && frm.docStatusTextDone]}>Barangay Clearance</Text>
                    </View>
                    <View style={[frm.docStatusPill, validId ? frm.docStatusPillDone : frm.docStatusPillPending]}>
                      <Ionicons name={validId ? 'checkmark-circle' : 'ellipse-outline'} size={12} color={validId ? T.teal : T.ink3} />
                      <Text style={[frm.docStatusText, validId && frm.docStatusTextDone]}>Valid ID</Text>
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
                </View>
              </>
            )}

            {/* ── Terms & Conditions checkbox ── */}
            <View style={frm.termsRow}>
              <TouchableOpacity
                style={[frm.checkbox, termsAgreed && frm.checkboxActive]}
                onPress={() => {
                  if (!termsAgreed) {
                    setShowTermsModal(true);
                  } else {
                    setTermsAgreed(false);
                  }
                }}
                activeOpacity={0.8}
              >
                {termsAgreed && <Ionicons name="checkmark" size={14} color="#fff" />}
              </TouchableOpacity>
              <Text style={frm.termsText}>
                I have read and agree to the{' '}
                <Text
                  style={frm.termsLink}
                  onPress={() => setShowTermsModal(true)}
                >
                  Terms & Conditions
                </Text>
              </Text>
            </View>

            {/* Register button */}
            <TouchableOpacity
              onPress={handleRegister}
              disabled={isLoading || !termsAgreed}
              activeOpacity={0.88}
              style={{ borderRadius: 12, overflow: 'hidden', marginTop: 8, marginBottom: 20, opacity: termsAgreed ? 1 : 0.5 }}
            >
              <LinearGradient colors={[T.coral, T.coralDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={frm.btn}>
                {isLoading
                  ? <ActivityIndicator color="#fff" />
                  : <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                      <Ionicons name={role === 'local_provider' ? 'storefront-outline' : 'person-add-outline'} size={17} color="#fff" />
                      <Text style={frm.btnText}>
                        {role === 'local_provider' ? 'Submit for Approval' : 'Create Account'}
                      </Text>
                    </View>
                }
              </LinearGradient>
            </TouchableOpacity>

            <View style={frm.loginRow}>
              <Text style={frm.loginLabel}>Already have an account? </Text>
              <TouchableOpacity onPress={() => router.push('/(auth)/login')}>
                <Text style={frm.loginLink}>Sign In</Text>
              </TouchableOpacity>
            </View>

          </View>
        </ScrollView>
      </KeyboardAvoidingView>

      {/* ── Account created ── */}
      <Modal visible={successVisible} transparent animationType="fade" statusBarTranslucent onRequestClose={() => {}}>
        <View style={ok.backdrop}>
          <View style={ok.card}>
            <View style={ok.iconWrap}>
              <Ionicons name="checkmark" size={38} color="#fff" />
            </View>
            <Text style={ok.title}>You're all set!</Text>
            <Text style={ok.sub}>
              Your account has been created successfully.{'\n'}Sign in to start exploring Opol.
            </Text>
            <TouchableOpacity
              activeOpacity={0.88}
              style={{ borderRadius: 12, overflow: 'hidden', alignSelf: 'stretch' }}
              onPress={() => { setSuccessVisible(false); router.replace('/(auth)/login'); }}
            >
              <LinearGradient colors={[T.coral, T.coralDark]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={frm.btn}>
                <Text style={frm.btnText}>Go to Sign In</Text>
              </LinearGradient>
            </TouchableOpacity>
          </View>
        </View>
      </Modal>

      {/* ── Country picker (Foreign Country) ── */}
      <CountryPickerModal
        visible={showCountry}
        selected={country}
        onSelect={c => { setCountry(c); setShowCountry(false); }}
        onClose={() => {
          setShowCountry(false);
          if (!country) setOrigin('');   // closed without choosing → undo "Foreign Country"
        }}
      />

      {/* ── Terms Modal ── */}
      <TermsModal
        visible={showTermsModal}
        type={role === 'tourist' ? 'tourist' : 'provider'}
        onClose={() => setShowTermsModal(false)}
        onAgree={() => {
          setTermsAgreed(true);
          setShowTermsModal(false);
        }}
      />
    </View>
  );
}

const ok = StyleSheet.create({
  backdrop: { flex: 1, backgroundColor: 'rgba(0,0,0,0.55)', justifyContent: 'center', alignItems: 'center', padding: 28 },
  card:     { width: '100%', maxWidth: 360, backgroundColor: T.warmWhite, borderRadius: 24, paddingHorizontal: 24, paddingTop: 32, paddingBottom: 24, alignItems: 'center', gap: 10 },
  iconWrap: { width: 72, height: 72, borderRadius: 36, backgroundColor: T.teal, justifyContent: 'center', alignItems: 'center', marginBottom: 6 },
  title:    { fontSize: 22, fontWeight: '800', color: T.ink },
  sub:      { fontSize: 13, color: T.ink3, textAlign: 'center', lineHeight: 20, marginBottom: 14 },
});

const hdr = StyleSheet.create({
  wrap:            { paddingTop: 56, paddingBottom: OVERLAP + 24, paddingHorizontal: 28 },
  back:            { marginBottom: 20, alignSelf: 'flex-start' },
  backCircle:      { width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center' },
  heroRow:         { flexDirection: 'row', alignItems: 'center', gap: 16 },
  logoMark:        { width: 80, height: 80, borderRadius: 40, backgroundColor: 'rgba(255,255,255,0.15)', justifyContent: 'center', alignItems: 'center', borderWidth: 1.5, borderColor: 'rgba(255,255,255,0.2)' },
  wonderfulLine:   { fontSize: 20, lineHeight: 24, marginBottom: 2 },
  wonderfulBold:   { fontWeight: '800', color: '#fff' },
  wonderfulAccent: { fontWeight: '700', fontStyle: 'italic', color: '#ffd9d3' },
  createLine:      { fontSize: 26, fontWeight: '800', color: '#fff', lineHeight: 30, marginBottom: 6 },
  heroSub:         { fontSize: 11, color: 'rgba(255,255,255,0.5)', lineHeight: 17, fontWeight: '300' },
});

const frm = StyleSheet.create({
  wrap:              { backgroundColor: T.warmWhite, borderTopLeftRadius: 28, borderTopRightRadius: 28, marginTop: -OVERLAP, paddingHorizontal: 28, paddingTop: 28, paddingBottom: 48 },
  divider:           { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 20 },
  dividerLine:       { flex: 1, height: 1, backgroundColor: T.sand },
  dividerText:       { fontSize: 10, color: T.ink3, letterSpacing: 0.8, textTransform: 'uppercase' },
  sectionLabel:      { fontSize: 12, fontWeight: '700', color: T.ink, marginTop: 6, marginBottom: 10 },
  roleDropdown:      { marginBottom: 20, borderWidth: 1.5, borderColor: T.border, borderRadius: 14, backgroundColor: '#fff', overflow: 'hidden' },
  roleDropdownBtn:   { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 14, paddingVertical: 12 },
  roleDropdownLeft:  { flexDirection: 'row', alignItems: 'center', gap: 12 },
  roleIconWrap:      { width: 38, height: 38, borderRadius: 10, justifyContent: 'center', alignItems: 'center' },
  roleDropdownValue: { fontSize: 14, fontWeight: '700', color: T.ink },
  roleDropdownSub:   { fontSize: 11, color: T.ink3, marginTop: 1 },
  roleOptions:       { borderTopWidth: 1, borderTopColor: T.border },
  roleOption:        { flexDirection: 'row', alignItems: 'center', gap: 12, paddingHorizontal: 14, paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: T.sand },
  roleOptionActive:  { backgroundColor: 'rgba(0,0,0,0.02)' },
  roleOptionLabel:   { fontSize: 14, fontWeight: '700', color: T.ink },
  roleOptionSub:     { fontSize: 11, color: T.ink3, marginTop: 1 },
  infoBanner:        { flexDirection: 'row', gap: 8, backgroundColor: 'rgba(232,93,79,0.08)', borderRadius: 10, padding: 12, marginBottom: 16, alignItems: 'flex-start' },
  infoBannerText:    { flex: 1, fontSize: 12, color: T.teal, lineHeight: 18 },
  fieldWrap:         { marginBottom: 12 },
  label:             { fontSize: 10, fontWeight: '700', letterSpacing: 1, textTransform: 'uppercase', color: T.ink2, marginBottom: 6 },
  hint:              { fontSize: 11, color: T.ink3, marginBottom: 8, lineHeight: 16 },
  fieldHint:         { fontSize: 11, color: T.ink3, marginTop: 5, lineHeight: 16 },
  inputRow:          { flexDirection: 'row', alignItems: 'center', borderWidth: 1.5, borderColor: T.border, borderRadius: 10, paddingHorizontal: 13, paddingVertical: 11, backgroundColor: '#fff' },
  input:             { fontSize: 14, color: T.ink, paddingVertical: 0 },
  dropdown:          { borderWidth: 1.5, borderColor: T.border, borderRadius: 10, backgroundColor: '#fff', marginTop: 4, overflow: 'hidden' },
  dropdownItem:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 14, paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: T.sand },
  dropdownItemActive:{ backgroundColor: 'rgba(232,93,79,0.05)' },
  dropdownText:      { fontSize: 14, color: T.ink3 },
  dropdownTextActive:{ color: T.coral, fontWeight: '700' },
  docStatusRow:         { flexDirection: 'row', gap: 8, marginBottom: 12 },
  docStatusPill:        { flexDirection: 'row', alignItems: 'center', gap: 5, paddingHorizontal: 10, paddingVertical: 5, borderRadius: 20, borderWidth: 1 },
  docStatusPillPending: { backgroundColor: 'rgba(0,0,0,0.03)', borderColor: T.border },
  docStatusPillDone:    { backgroundColor: 'rgba(232,93,79,0.08)', borderColor: 'rgba(232,93,79,0.25)' },
  docStatusText:        { fontSize: 11, color: T.ink3, fontWeight: '500' },
  docStatusTextDone:    { color: T.teal, fontWeight: '600' },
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
  sexRow:           { flexDirection: 'row', gap: 10, marginBottom: 14 },
  sexBtn:           { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 7, paddingVertical: 12, borderRadius: 10, borderWidth: 1.5, borderColor: T.border, backgroundColor: 'rgba(255,255,255,0.85)' },
  sexBtnActive:     { borderColor: T.coral, backgroundColor: 'rgba(232,93,79,0.06)' },
  sexText:          { fontSize: 13, fontWeight: '600', color: T.ink3 },
  sexTextActive:    { color: T.coral },
  originWrap:       { gap: 8, marginBottom: 18 },
  originBtn:        { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 12, paddingHorizontal: 14, borderRadius: 10, borderWidth: 1.5, borderColor: T.border, backgroundColor: 'rgba(255,255,255,0.85)' },
  originBtnActive:  { borderColor: T.coral, backgroundColor: 'rgba(232,93,79,0.06)' },
  originDot:        { width: 8, height: 8, borderRadius: 4 },
  originText:       { flex: 1, fontSize: 13, color: T.ink3, fontWeight: '500' },
  originTextActive: { color: T.coral, fontWeight: '700' },
  originChange:     { fontSize: 11, color: T.coral, fontWeight: '700', textDecorationLine: 'underline' },

  // ── Terms ─────────────────────────────────────────────────
  termsRow:         { flexDirection: 'row', alignItems: 'center', gap: 12, marginTop: 8, marginBottom: 4 },
  checkbox:         { width: 22, height: 22, borderRadius: 6, borderWidth: 2, borderColor: T.border, backgroundColor: '#fff', justifyContent: 'center', alignItems: 'center' },
  checkboxActive:   { backgroundColor: T.coral, borderColor: T.coral },
  termsText:        { flex: 1, fontSize: 13, color: T.ink3, lineHeight: 20 },
  termsLink:        { color: T.coral, fontWeight: '700', textDecorationLine: 'underline' },

  btn:              { paddingVertical: 14, alignItems: 'center', justifyContent: 'center' },
  btnText:          { color: '#fff', fontWeight: '700', fontSize: 15, letterSpacing: 0.3 },
  loginRow:         { flexDirection: 'row', justifyContent: 'center' },
  loginLabel:       { fontSize: 12, color: T.ink3 },
  loginLink:        { fontSize: 12, fontWeight: '700', color: T.coral },
});