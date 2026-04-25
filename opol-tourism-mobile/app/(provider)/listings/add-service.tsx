import { useEffect, useState } from 'react';
import {
  View, Text, StyleSheet, ScrollView, TextInput,
  TouchableOpacity, ActivityIndicator, Alert, Image,
} from 'react-native';
import { Picker } from '@react-native-picker/picker';
import { useRouter } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import * as Location from 'expo-location';
import * as ImagePicker from 'expo-image-picker';
import { WebView } from 'react-native-webview';
import { providerApi } from '../../../src/services/providerApi';
import { useAuthStore } from '../../../src/stores/authStore';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../src/constants/theme';

const MAPBOX_TOKEN: string = '';
const IS_TOKEN_SET = MAPBOX_TOKEN !== '' && MAPBOX_TOKEN.startsWith('pk.');
const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

const getMapHtml = (token: string, pin: { latitude: number; longitude: number } | null) => {
  if (!IS_TOKEN_SET) return `
<!DOCTYPE html><html>
<head><meta name="viewport" content="width=device-width,initial-scale=1">
<style>*{margin:0;padding:0}body{width:100vw;height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;background:linear-gradient(135deg,#f8f9fa,#e9ecef);border:2px dashed #dee2e6;font-family:sans-serif}.icon{font-size:52px;margin-bottom:12px;opacity:.35}.title{font-size:15px;font-weight:700;color:#adb5bd;margin-bottom:6px}.sub{font-size:12px;color:#ced4da;text-align:center;padding:0 24px;line-height:1.6}code{background:#e9ecef;padding:3px 10px;border-radius:6px;font-size:11px;color:#868e96;margin-top:10px;display:block}</style>
</head><body>
<div class="icon">🗺️</div>
<div class="title">Map Not Available</div>
<div class="sub">Add your Mapbox token to enable the interactive map</div>
<code>MAPBOX_TOKEN=pk.your_token</code>
</body></html>`;

  return `
<!DOCTYPE html><html>
<head>
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">
<link href="https://api.mapbox.com/mapbox-gl-js/v3.2.0/mapbox-gl.css" rel="stylesheet">
<script src="https://api.mapbox.com/mapbox-gl-js/v3.2.0/mapbox-gl.js"></script>
<style>*{margin:0;padding:0}#map{width:100vw;height:100vh}#hint{position:absolute;bottom:12px;left:50%;transform:translateX(-50%);background:rgba(0,0,0,.65);color:#fff;padding:7px 16px;border-radius:20px;font-size:13px;z-index:999;white-space:nowrap;font-family:sans-serif}</style>
</head><body>
<div id="map"></div>
<div id="hint">Tap to pin your location</div>
<script>
mapboxgl.accessToken='${token}';
const map=new mapboxgl.Map({container:'map',style:'mapbox://styles/mapbox/streets-v12',center:[${pin?.longitude??124.5975},${pin?.latitude??8.5080}],zoom:14});
map.addControl(new mapboxgl.NavigationControl(),'top-right');
let marker=${pin?`new mapboxgl.Marker({color:'#6366f1'}).setLngLat([${pin.longitude},${pin.latitude}]).addTo(map)`:'null'};
map.on('click',function(e){
  const lat=e.lngLat.lat.toFixed(7),lng=e.lngLat.lng.toFixed(7);
  if(marker)marker.setLngLat([e.lngLat.lng,e.lngLat.lat]);
  else marker=new mapboxgl.Marker({color:'#6366f1'}).setLngLat([e.lngLat.lng,e.lngLat.lat]).addTo(map);
  document.getElementById('hint').textContent=lat+', '+lng;
  window.ReactNativeWebView.postMessage(JSON.stringify({lat,lng}));
});
</script></body></html>`;
};

export default function AddServiceScreen() {
  const router = useRouter();
  const { user } = useAuthStore();

  const [categories, setCategories] = useState<any[]>([]);
  const [barangays, setBarangays]   = useState<any[]>([]);
  const [submitting, setSubmitting] = useState(false);
  const [showMap, setShowMap]       = useState(false);
  const [image, setImage]           = useState<string | null>(null);
  const [openDays, setOpenDays]     = useState<string[]>([]);
  const [pin, setPin]               = useState<{ latitude: number; longitude: number } | null>(null);

  const [form, setForm] = useState({
    name: '', description: '', category_id: '', price_min: '', price_max: '',
    unit: '', provider_name: '', address: '', contact_person: '',
    contact_phone: '', contact_email: '', open_time: '', close_time: '',
    latitude: '', longitude: '', barangay: '',
  });

  useEffect(() => {
    providerApi.getCategories('service').then(res => {
      const data = res.data;
      setCategories(Array.isArray(data) ? data : data?.data ?? []);
    }).catch(() => {});
    providerApi.getBarangays().then(res => {
      const data = res.data;
      setBarangays(Array.isArray(data) ? data : data?.data ?? []);
    }).catch(() => {});
  }, []);

  const handleWebViewMessage = (event: any) => {
    try {
      const { lat, lng } = JSON.parse(event.nativeEvent.data);
      setPin({ latitude: parseFloat(lat), longitude: parseFloat(lng) });
      setForm(f => ({ ...f, latitude: lat, longitude: lng }));
    } catch {}
  };

  const pickLocation = async () => {
    const { status } = await Location.requestForegroundPermissionsAsync();
    if (status !== 'granted') {
      Alert.alert('Permission needed', 'Location permission is required.');
      return;
    }
    try {
      const loc = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Lowest });
      const coords = { latitude: loc.coords.latitude, longitude: loc.coords.longitude };
      setPin(coords);
      setForm(f => ({ ...f, latitude: coords.latitude.toString(), longitude: coords.longitude.toString() }));
      setShowMap(true);
    } catch {
      Alert.alert('Location Unavailable', 'Could not get your location. Please type coordinates manually or use the map.', [{ text: 'OK' }]);
    }
  };

  const pickImage = async () => {
    const result = await ImagePicker.launchImageLibraryAsync({
      mediaTypes: ['images'],
      allowsEditing: true,
      aspect: [4, 3],
      quality: 0.8,
    });
    if (!result.canceled) setImage(result.assets[0].uri);
  };

  const toggleDay = (day: string) =>
    setOpenDays(prev => prev.includes(day) ? prev.filter(d => d !== day) : [...prev, day]);

  const handleSubmit = async () => {
    if (!form.name.trim())  return Alert.alert('Validation', 'Service name is required.');
    if (!form.barangay)     return Alert.alert('Validation', 'Please select a barangay.');
    if (!form.latitude || !form.longitude) return Alert.alert('Validation', 'Location is required. Pin your location or type coordinates manually.');
    setSubmitting(true);
    try {
      await providerApi.createService({
        ...form,
        barangay:        form.barangay,
        status:          'pending',
        image_url:       image,
        operating_hours: { days: openDays, open_time: form.open_time, close_time: form.close_time },
        created_by:      user?.id,
        latitude:        form.latitude  ? parseFloat(form.latitude)  : null,
        longitude:       form.longitude ? parseFloat(form.longitude) : null,
      });
      Alert.alert('Submitted!', 'Your service has been sent for barangay staff approval.',
        [{ text: 'OK', onPress: () => router.back() }]);
    } catch (e: any) {
      Alert.alert('Error', e?.response?.data?.message ?? 'Failed to submit service.');
    } finally { setSubmitting(false); }
  };

  const set = (key: string) => (val: string) => setForm(f => ({ ...f, [key]: val }));

  return (
    <View style={styles.container}>
      <View style={styles.header}>
        <TouchableOpacity onPress={() => router.back()} style={styles.backBtn}>
          <Ionicons name="arrow-back" size={22} color={COLORS.text} />
        </TouchableOpacity>
        <Text style={styles.headerTitle}>Add Service</Text>
        <View style={{ width: 36 }} />
      </View>

      <ScrollView contentContainerStyle={{ padding: SPACING.md, paddingBottom: 40 }}>

        {/* Image Picker */}
        <TouchableOpacity style={styles.imagePicker} onPress={pickImage}>
          {image
            ? <Image source={{ uri: image }} style={styles.imagePreview} />
            : <View style={styles.imagePlaceholder}>
                <Ionicons name="camera-outline" size={36} color={COLORS.textMuted} />
                <Text style={styles.imagePlaceholderText}>Tap to add photo</Text>
              </View>
          }
        </TouchableOpacity>

        {/* Basic Info */}
        <Text style={styles.sectionTitle}>Basic Information</Text>
        <Text style={styles.label}>Service Name *</Text>
        <TextInput style={styles.input} placeholder="e.g. Massage Therapy" value={form.name} onChangeText={set('name')} />
        <Text style={styles.label}>Description</Text>
        <TextInput style={[styles.input, styles.textarea]} placeholder="Describe your service..." value={form.description} onChangeText={set('description')} multiline numberOfLines={4} textAlignVertical="top" />
        <Text style={styles.label}>Provider / Business Name</Text>
        <TextInput style={styles.input} placeholder="Your business name" value={form.provider_name} onChangeText={set('provider_name')} />

        {/* Barangay Dropdown */}
        <Text style={styles.sectionTitle}>Barangay *</Text>
        <Text style={styles.hint}>Select which barangay this service is located in.</Text>
        <View style={styles.pickerContainer}>
          <Picker
            selectedValue={form.barangay}
            onValueChange={(val) => setForm(f => ({ ...f, barangay: val }))}
            style={styles.picker}
          >
            <Picker.Item label="-- Select Barangay --" value="" />
            {barangays.map((b) => (
              <Picker.Item key={b.id} label={b.name} value={b.name} />
            ))}
          </Picker>
        </View>
        {form.barangay ? (
          <View style={styles.coordPreview}>
            <Ionicons name="location" size={14} color={COLORS.primary} />
            <Text style={styles.coordPreviewText}>Selected: {form.barangay}</Text>
          </View>
        ) : null}

        {/* Category */}
        <Text style={styles.sectionTitle}>Category</Text>
        <View style={styles.chipRow}>
          {categories.map((cat, index) => (
            <TouchableOpacity
              key={cat.id ?? index}
              style={[styles.chip, form.category_id === String(cat.id) && styles.chipActive]}
              onPress={() => setForm(f => ({ ...f, category_id: String(cat.id) }))}
            >
              <Text style={[styles.chipText, form.category_id === String(cat.id) && styles.chipTextActive]}>
                {cat.name}
              </Text>
            </TouchableOpacity>
          ))}
        </View>

        {/* Pricing */}
        <Text style={styles.sectionTitle}>Pricing</Text>
        <View style={styles.row}>
          <View style={styles.flex1}>
            <Text style={styles.label}>Min Price (₱)</Text>
            <TextInput style={styles.input} placeholder="0.00" value={form.price_min} onChangeText={set('price_min')} keyboardType="decimal-pad" />
          </View>
          <View style={styles.flex1}>
            <Text style={styles.label}>Max Price (₱)</Text>
            <TextInput style={styles.input} placeholder="0.00" value={form.price_max} onChangeText={set('price_max')} keyboardType="decimal-pad" />
          </View>
        </View>
        <Text style={styles.label}>Unit / Per</Text>
        <TextInput style={styles.input} placeholder="hour, session, person..." value={form.unit} onChangeText={set('unit')} />

        {/* Operating Hours */}
        <Text style={styles.sectionTitle}>Operating Hours</Text>
        <Text style={styles.label}>Open Days</Text>
        <View style={styles.chipRow}>
          {DAYS.map(day => (
            <TouchableOpacity
              key={day}
              style={[styles.chip, openDays.includes(day) && styles.chipActive]}
              onPress={() => toggleDay(day)}
            >
              <Text style={[styles.chipText, openDays.includes(day) && styles.chipTextActive]}>{day}</Text>
            </TouchableOpacity>
          ))}
        </View>
        <View style={styles.row}>
          <View style={styles.flex1}>
            <Text style={styles.label}>Open Time</Text>
            <TextInput style={styles.input} placeholder="08:00 AM" value={form.open_time} onChangeText={set('open_time')} />
          </View>
          <View style={styles.flex1}>
            <Text style={styles.label}>Close Time</Text>
            <TextInput style={styles.input} placeholder="05:00 PM" value={form.close_time} onChangeText={set('close_time')} />
          </View>
        </View>

        {/* Contact */}
        <Text style={styles.sectionTitle}>Contact Details</Text>
        <Text style={styles.label}>Contact Person</Text>
        <TextInput style={styles.input} placeholder="Full name" value={form.contact_person} onChangeText={set('contact_person')} />
        <Text style={styles.label}>Phone</Text>
        <TextInput style={styles.input} placeholder="+63..." value={form.contact_phone} onChangeText={set('contact_phone')} keyboardType="phone-pad" />
        <Text style={styles.label}>Email</Text>
        <TextInput style={styles.input} placeholder="email@example.com" value={form.contact_email} onChangeText={set('contact_email')} keyboardType="email-address" autoCapitalize="none" />

        {/* Location */}
        <Text style={styles.sectionTitle}>Location</Text>
        <Text style={styles.hint}>📍 Location is required. Pin your exact location so it appears on the map.</Text>
        <Text style={styles.label}>Address</Text>
        <TextInput style={styles.input} placeholder="Street, Barangay, City" value={form.address} onChangeText={set('address')} />
        <View style={styles.row}>
          <View style={styles.flex1}>
            <Text style={styles.label}>Latitude</Text>
            <TextInput style={styles.input} placeholder="8.5080" value={form.latitude} onChangeText={set('latitude')} keyboardType="decimal-pad" />
          </View>
          <View style={styles.flex1}>
            <Text style={styles.label}>Longitude</Text>
            <TextInput style={styles.input} placeholder="124.5975" value={form.longitude} onChangeText={set('longitude')} keyboardType="decimal-pad" />
          </View>
        </View>

        {form.latitude && form.longitude ? (
          <View style={styles.coordPreview}>
            <Ionicons name="pin" size={14} color={COLORS.primary} />
            <Text style={styles.coordPreviewText}>Pin: {parseFloat(form.latitude).toFixed(5)}, {parseFloat(form.longitude).toFixed(5)}</Text>
          </View>
        ) : null}

        <TouchableOpacity style={styles.mapBtn} onPress={pickLocation}>
          <Ionicons name="locate-outline" size={18} color={COLORS.primary} />
          <Text style={styles.mapBtnText}>Use My Current Location</Text>
        </TouchableOpacity>
        <TouchableOpacity style={styles.mapBtn} onPress={() => setShowMap(v => !v)}>
          <Ionicons name="map-outline" size={18} color={COLORS.primary} />
          <Text style={styles.mapBtnText}>{showMap ? 'Hide Map' : 'Pin on Map'}</Text>
        </TouchableOpacity>

        {showMap && (
          <View style={styles.mapContainer}>
            <WebView
              source={{ html: getMapHtml(MAPBOX_TOKEN, pin) }}
              style={styles.map}
              onMessage={handleWebViewMessage}
              javaScriptEnabled
              scrollEnabled={false}
            />
            {!IS_TOKEN_SET && (
              <Text style={styles.mapTokenNote}>
                📍 Use the coordinate fields above to set your location manually until Mapbox is configured.
              </Text>
            )}
          </View>
        )}

        {/* Submit */}
        <TouchableOpacity style={[styles.submitBtn, submitting && { opacity: 0.7 }]} onPress={handleSubmit} disabled={submitting}>
          {submitting
            ? <ActivityIndicator color={COLORS.white} />
            : <><Ionicons name="send-outline" size={18} color={COLORS.white} /><Text style={styles.submitBtnText}>Submit for Approval</Text></>
          }
        </TouchableOpacity>
        <Text style={styles.submitNote}>Your service will be reviewed by Barangay Staff before it goes live.</Text>

      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  container:            { flex: 1, backgroundColor: COLORS.background },
  header:               { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingTop: 60, paddingHorizontal: SPACING.md, paddingBottom: SPACING.md, backgroundColor: COLORS.white, borderBottomWidth: 1, borderBottomColor: COLORS.border },
  backBtn:              { width: 36, height: 36, justifyContent: 'center' },
  headerTitle:          { fontSize: FONTS.sizes.lg, fontWeight: '700', color: COLORS.text },
  imagePicker:          { borderRadius: RADIUS.lg, overflow: 'hidden', marginBottom: SPACING.md, ...SHADOW },
  imagePreview:         { width: '100%', height: 200 },
  imagePlaceholder:     { height: 180, backgroundColor: COLORS.white, justifyContent: 'center', alignItems: 'center', gap: 8 },
  imagePlaceholderText: { color: COLORS.textMuted, fontSize: FONTS.sizes.sm },
  sectionTitle:         { fontSize: FONTS.sizes.md, fontWeight: '700', color: COLORS.text, marginTop: SPACING.lg, marginBottom: SPACING.sm },
  label:                { fontSize: FONTS.sizes.sm, fontWeight: '600', color: COLORS.text, marginBottom: 4, marginTop: SPACING.sm },
  hint:                 { fontSize: FONTS.sizes.sm, color: COLORS.textMuted, marginBottom: SPACING.sm, lineHeight: 20 },
  input:                { backgroundColor: COLORS.white, borderRadius: RADIUS.md, borderWidth: 1, borderColor: COLORS.border, paddingHorizontal: 12, paddingVertical: 10, fontSize: FONTS.sizes.sm, color: COLORS.text },
  textarea:             { height: 100 },
  row:                  { flexDirection: 'row', gap: 12 },
  flex1:                { flex: 1 },
  pickerContainer:      { backgroundColor: COLORS.white, borderRadius: RADIUS.md, borderWidth: 1, borderColor: COLORS.border, marginBottom: 4, overflow: 'hidden' },
  picker:               { height: 50, color: COLORS.text },
  chipRow:              { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 4 },
  chip:                 { borderRadius: 20, borderWidth: 1, borderColor: COLORS.border, paddingHorizontal: 12, paddingVertical: 6, backgroundColor: COLORS.white },
  chipActive:           { backgroundColor: COLORS.primary, borderColor: COLORS.primary },
  chipText:             { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, fontWeight: '600' },
  chipTextActive:       { color: COLORS.white },
  coordPreview:         { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: COLORS.primary + '10', borderRadius: RADIUS.sm, padding: SPACING.sm, marginTop: 4, marginBottom: 4 },
  coordPreviewText:     { fontSize: 12, color: COLORS.primary, fontWeight: '600' },
  mapBtn:               { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: SPACING.sm, padding: 10, borderWidth: 1, borderColor: COLORS.primary, borderRadius: RADIUS.md, backgroundColor: COLORS.primary + '10' },
  mapBtnText:           { color: COLORS.primary, fontWeight: '600', fontSize: FONTS.sizes.sm },
  mapContainer:         { marginTop: SPACING.sm, borderRadius: RADIUS.lg, overflow: 'hidden', ...SHADOW },
  map:                  { width: '100%', height: 280 },
  mapTokenNote:         { backgroundColor: '#fff3cd', padding: 10, textAlign: 'center', fontSize: FONTS.sizes.xs, color: '#856404', lineHeight: 18 },
  submitBtn:            { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, backgroundColor: COLORS.primary, borderRadius: RADIUS.lg, paddingVertical: 16, marginTop: SPACING.lg },
  submitBtnText:        { color: COLORS.white, fontSize: FONTS.sizes.md, fontWeight: '700' },
  submitNote:           { textAlign: 'center', color: COLORS.textMuted, fontSize: FONTS.sizes.xs, marginTop: 10 },
});