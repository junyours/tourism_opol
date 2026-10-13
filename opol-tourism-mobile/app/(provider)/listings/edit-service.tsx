import { useEffect, useState, useRef, useCallback, memo } from 'react';
import {
  View, Text, StyleSheet, ScrollView, TextInput,
  TouchableOpacity, ActivityIndicator, Alert, Image,
  Dimensions, Modal, StatusBar, Platform,
} from 'react-native';
import { useRouter, useLocalSearchParams } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import * as Location from 'expo-location';
import * as ImagePicker from 'expo-image-picker';
import { WebView } from 'react-native-webview';
import { providerApi, BASE_URL } from '../../../src/services/providerApi';
import { useAuthStore } from '../../../src/stores/authStore';
import { getMapboxToken } from '../../../src/services/routeMapShared';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../../src/constants/theme';

// ── Config ────────────────────────────────────────────────────────────────────
const MAX_IMAGES   = 10;
const SCREEN_WIDTH = Dimensions.get('window').width;
const FEATURED_H   = 220;
const THUMB_SIZE   = 80;
const THUMB_GAP    = 8;

const DAYS = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];

const QUICK_SCHEDULES = [
  { label: 'Mon – Fri',  days: ['Mon','Tue','Wed','Thu','Fri'] },
  { label: 'Mon – Sat',  days: ['Mon','Tue','Wed','Thu','Fri','Sat'] },
  { label: 'Weekends',   days: ['Sat','Sun'] },
  { label: 'Every day',  days: ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] },
];

// NOTE: kept as-is — this keyword heuristic on category NAME predates
// this pricing rework and wasn't part of the requested fix. The real
// backend identifies transportation reliably via category_id === 24
// (confirmed against the actual categories table) — this heuristic
// could theoretically mismatch (e.g. a non-transport category whose
// name happens to contain one of these words). Flagging as a known,
// separate gap rather than silently changing matching behavior here.
// Transportation is reliably identified by its stable category_id (24)
// — confirmed directly against the real categories table, and now
// that only 2 service categories exist at all (Accommodation,
// Transportation), this is an even cleaner check than the keyword
// heuristic this replaced, which matched on category NAME text and
// could have missed a future category whose name didn't happen to
// contain a recognized word.
const TRANSPORTATION_CATEGORY_ID = '24';
const ACCOMMODATION_CATEGORY_ID = '23';
const isTransport = (categoryId: string) => categoryId === TRANSPORTATION_CATEGORY_ID;
const isAccommodation = (categoryId: string) => categoryId === ACCOMMODATION_CATEGORY_ID;

// ── Build a file object from a local URI ──────────────────────────────────────
const uriToFile = (uri: string, index: number) => {
  const filename = uri.split('/').pop() ?? `image_${index}.jpg`;
  const match    = /\.(\w+)$/.exec(filename);
  const type     = match ? `image/${match[1].toLowerCase()}` : 'image/jpeg';
  return { uri, name: filename, type };
};

// ── Check if a URI is a local device file (not a server URL) ─────────────────
const isLocalUri = (uri: string) =>
  uri.startsWith('file://') || uri.startsWith('content://') || uri.startsWith('/');

// ── Normalize server image URL to current BASE_URL host ──────────────────────
const normalizeImageUrl = (url: string | null | undefined): string | null => {
  if (!url) return null;
  if (url.startsWith('http')) {
    const apiHost = BASE_URL.replace(/\/api.*$/, '');
    return url.replace(/^https?:\/\/[^/]+/, apiHost);
  }
  return url;
};

// ── Map HTML ──────────────────────────────────────────────────────────────────
const getMapHtml = (
  pin: { latitude: number; longitude: number } | null,
  token: string,
  tokenSet: boolean,
) => {
  if (!tokenSet) return `<!DOCTYPE html><html>
<head><meta name="viewport" content="width=device-width,initial-scale=1">
<style>*{margin:0;padding:0}body{width:100vw;height:100vh;display:flex;flex-direction:column;
align-items:center;justify-content:center;background:#f1f3f5;font-family:sans-serif;gap:8px;}
.icon{font-size:36px;opacity:.4}.t{font-size:13px;font-weight:700;color:#adb5bd}
.s{font-size:11px;color:#ced4da;text-align:center;padding:0 24px;line-height:1.6}
</style></head><body>
<div class="icon">🗺️</div>
<div class="t">Loading map…</div>
<div class="s">If this persists, check your connection or enter coordinates manually.</div>
</body></html>`;

  const centerLng = pin?.longitude ?? 124.5975;
  const centerLat = pin?.latitude  ?? 8.5080;
  const markerJs  = pin
    ? `marker = new mapboxgl.Marker({color:'#e85d4f',draggable:true})
        .setLngLat([${pin.longitude},${pin.latitude}]).addTo(map);
       marker.on('dragend',function(){
         var ll=marker.getLngLat();
         updatePill(ll.lat,ll.lng);
         window.ReactNativeWebView.postMessage(JSON.stringify({lat:ll.lat.toFixed(7),lng:ll.lng.toFixed(7)}));
       });`
    : '';

  return `<!DOCTYPE html><html>
<head><meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">
<link href="https://api.mapbox.com/mapbox-gl-js/v3.2.0/mapbox-gl.css" rel="stylesheet">
<script src="https://api.mapbox.com/mapbox-gl-js/v3.2.0/mapbox-gl.js"></script>
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{width:100vw;height:100vh;overflow:hidden;font-family:-apple-system,sans-serif}
#map{width:100vw;height:100vh}
#pill{position:absolute;bottom:20px;left:50%;transform:translateX(-50%);background:rgba(0,0,0,.78);color:#fff;padding:8px 22px;border-radius:24px;font-size:13px;font-weight:600;letter-spacing:.3px;white-space:nowrap;z-index:10;pointer-events:none;box-shadow:0 2px 12px rgba(0,0,0,.35)}
#searchbar{position:absolute;top:14px;left:14px;right:66px;display:flex;align-items:center;gap:8px;background:rgba(255,255,255,.97);border-radius:14px;padding:0 14px;height:44px;box-shadow:0 2px 14px rgba(0,0,0,.22);z-index:10}
#searchbar input{flex:1;border:none;outline:none;font-size:14px;color:#222;background:transparent}
.s-icon{font-size:16px;color:#999}.s-clear{font-size:16px;color:#aaa;cursor:pointer;padding:2px;display:none}.s-clear.show{display:block}
#results{position:absolute;top:66px;left:14px;right:14px;background:#fff;border-radius:14px;box-shadow:0 4px 24px rgba(0,0,0,.18);z-index:20;max-height:240px;overflow-y:auto;display:none}
#results.show{display:block}
.r-item{padding:12px 16px;font-size:13px;color:#222;border-bottom:1px solid #f0f0f0;cursor:pointer;line-height:1.4}.r-item:last-child{border-bottom:none}
.r-place{font-weight:700}.r-addr{font-size:11px;color:#888;margin-top:2px}
#toolbar{position:absolute;top:14px;right:14px;display:flex;flex-direction:column;gap:8px;z-index:10}
.tb-btn{width:44px;height:44px;border-radius:14px;border:none;cursor:pointer;display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,.96);box-shadow:0 2px 12px rgba(0,0,0,.2);font-size:20px;transition:transform .12s,background .15s;-webkit-tap-highlight-color:transparent}
.tb-btn:active{transform:scale(.88)}.tb-btn.active{background:#e85d4f}
#zoom-ctrl{position:absolute;bottom:64px;right:14px;display:flex;flex-direction:column;z-index:10;border-radius:14px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.2)}
.z-btn{width:44px;height:44px;border:none;cursor:pointer;background:rgba(255,255,255,.96);font-size:24px;font-weight:300;color:#333;display:flex;align-items:center;justify-content:center;-webkit-tap-highlight-color:transparent}
.z-btn:active{background:#e9e9e9}.z-sep{height:1px;background:rgba(0,0,0,.1)}
#style-badge{position:absolute;bottom:20px;left:14px;background:rgba(0,0,0,.65);color:#fff;padding:6px 14px;border-radius:20px;font-size:11px;font-weight:700;letter-spacing:.5px;z-index:10;pointer-events:none;text-transform:uppercase}
#toast{position:absolute;top:72px;left:50%;transform:translateX(-50%);background:rgba(0,0,0,.72);color:#fff;padding:8px 20px;border-radius:20px;font-size:12px;font-weight:600;z-index:30;pointer-events:none;opacity:0;transition:opacity .3s;white-space:nowrap}
#toast.show{opacity:1}
.mapboxgl-ctrl-logo,.mapboxgl-ctrl-attrib,.mapboxgl-ctrl-group{display:none!important}
</style></head><body>
<div id="map"></div>
<div id="searchbar"><span class="s-icon">🔍</span><input id="search-input" type="text" placeholder="Search place or address…" autocomplete="off"><span class="s-clear" id="s-clear" onclick="clearSearch()">✕</span></div>
<div id="results"></div>
<div id="toolbar">
  <button class="tb-btn" id="btn-satellite" onclick="toggleStyle()" title="Map Style">🛰️</button>
  <button class="tb-btn" id="btn-compass"   onclick="resetBearing()" title="Reset North">🧭</button>
  <button class="tb-btn" id="btn-locate"    onclick="requestLocation()" title="My Location">📍</button>
  <button class="tb-btn" id="btn-3d"        onclick="toggle3D()" title="3D View">🏔️</button>
</div>
<div id="zoom-ctrl"><button class="z-btn" onclick="map.zoomIn()">＋</button><div class="z-sep"></div><button class="z-btn" onclick="map.zoomOut()">－</button></div>
<div id="pill">${pin ? `${pin.latitude.toFixed(6)},  ${pin.longitude.toFixed(6)}` : 'Tap anywhere to drop a pin'}</div>
<div id="style-badge">Streets</div>
<div id="toast"></div>
<script>
mapboxgl.accessToken='${token}';
var STYLES={streets:'mapbox://styles/mapbox/streets-v12',satellite:'mapbox://styles/mapbox/satellite-streets-v12',outdoors:'mapbox://styles/mapbox/outdoors-v12'};
var styleCycle=['streets','satellite','outdoors'],styleLabels={streets:'Streets',satellite:'Satellite',outdoors:'Outdoors'},styleIcons={streets:'🗺️',satellite:'🛰️',outdoors:'🌲'};
var styleIdx=0,is3D=false,marker=null,searchTimer=null;
var map=new mapboxgl.Map({container:'map',style:STYLES.streets,center:[${centerLng},${centerLat}],zoom:15,pitchWithRotate:true,touchZoomRotate:true});
map.touchZoomRotate.enableRotation();
${markerJs}
map.on('click',function(e){var lat=e.lngLat.lat,lng=e.lngLat.lng;placeMarker(lat,lng);updatePill(lat,lng);window.ReactNativeWebView.postMessage(JSON.stringify({lat:lat.toFixed(7),lng:lng.toFixed(7)}));});
function placeMarker(lat,lng){if(marker){marker.setLngLat([lng,lat]);}else{marker=new mapboxgl.Marker({color:'#e85d4f',draggable:true}).setLngLat([lng,lat]).addTo(map);marker.on('dragend',function(){var ll=marker.getLngLat();updatePill(ll.lat,ll.lng);window.ReactNativeWebView.postMessage(JSON.stringify({lat:ll.lat.toFixed(7),lng:ll.lng.toFixed(7)}));});}}
function updatePill(lat,lng){document.getElementById('pill').textContent=parseFloat(lat).toFixed(6)+',  '+parseFloat(lng).toFixed(6);}
function showToast(msg){var t=document.getElementById('toast');t.textContent=msg;t.classList.add('show');setTimeout(function(){t.classList.remove('show');},2000);}
function toggleStyle(){styleIdx=(styleIdx+1)%styleCycle.length;var s=styleCycle[styleIdx];map.setStyle(STYLES[s]);document.getElementById('style-badge').textContent=styleLabels[s];document.getElementById('btn-satellite').textContent=styleIcons[s];document.getElementById('btn-satellite').classList.toggle('active',s!=='streets');map.once('styledata',function(){if(marker){var ll=marker.getLngLat();marker.remove();marker=null;placeMarker(ll.lat,ll.lng);}});showToast(styleLabels[s]+' view');}
function resetBearing(){map.easeTo({bearing:0,pitch:0,duration:450});showToast('Facing North');}
function toggle3D(){is3D=!is3D;map.easeTo({pitch:is3D?55:0,duration:500});document.getElementById('btn-3d').classList.toggle('active',is3D);showToast(is3D?'3D on':'3D off');}
function requestLocation(){var btn=document.getElementById('btn-locate');btn.textContent='⏳';btn.disabled=true;showToast('Getting location…');window.ReactNativeWebView.postMessage(JSON.stringify({action:'requestLocation'}));}
function receiveLocation(lat,lng){var btn=document.getElementById('btn-locate');btn.textContent='📍';btn.disabled=false;map.flyTo({center:[lng,lat],zoom:17,duration:1000});placeMarker(lat,lng);updatePill(lat,lng);window.ReactNativeWebView.postMessage(JSON.stringify({lat:lat.toFixed(7),lng:lng.toFixed(7)}));showToast('Moved to your location');}
function receiveLocationError(){var btn=document.getElementById('btn-locate');btn.textContent='📍';btn.disabled=false;showToast('Location unavailable');}
var searchInput=document.getElementById('search-input'),resultsBox=document.getElementById('results'),clearBtn=document.getElementById('s-clear');
searchInput.addEventListener('input',function(){var q=this.value.trim();clearBtn.classList.toggle('show',q.length>0);if(searchTimer)clearTimeout(searchTimer);if(q.length<2){hideResults();return;}searchTimer=setTimeout(function(){doSearch(q);},400);});
searchInput.addEventListener('keydown',function(e){if(e.key==='Enter'){var q=searchInput.value.trim();if(q)doSearch(q);}});
function doSearch(q){var c=map.getCenter();fetch('https://api.mapbox.com/geocoding/v5/mapbox.places/'+encodeURIComponent(q)+'.json?access_token='+mapboxgl.accessToken+'&proximity='+c.lng+','+c.lat+'&limit=5&country=ph').then(function(r){return r.json();}).then(function(d){if(!d.features||d.features.length===0){showResults([{place_name:'No results found',geometry:null}]);return;}showResults(d.features);}).catch(function(){hideResults();});}
function showResults(features){resultsBox.innerHTML='';features.forEach(function(f){var item=document.createElement('div');item.className='r-item';var parts=(f.place_name||'').split(',');var place=parts[0]||'';var addr=parts.slice(1).join(',').trim();item.innerHTML='<div class="r-place">'+place+'</div>'+(addr?'<div class="r-addr">'+addr+'</div>':'');if(f.geometry){item.onclick=function(){var lng=f.geometry.coordinates[0],lat=f.geometry.coordinates[1];map.flyTo({center:[lng,lat],zoom:16,duration:800});placeMarker(lat,lng);updatePill(lat,lng);window.ReactNativeWebView.postMessage(JSON.stringify({lat:lat.toFixed(7),lng:lng.toFixed(7)}));searchInput.value=place;clearBtn.classList.add('show');hideResults();};}resultsBox.appendChild(item);});resultsBox.classList.add('show');}
function hideResults(){resultsBox.classList.remove('show');}
function clearSearch(){searchInput.value='';clearBtn.classList.remove('show');hideResults();}
map.on('click',function(){hideResults();});
</script></body></html>`;
};

// ── Map Modal ─────────────────────────────────────────────────────────────────
function MapModal({
  visible, initialHtml, pin, onMessage, onConfirm, onClose, webViewRef,
}: {
  visible: boolean; initialHtml: string;
  pin: { latitude: number; longitude: number } | null;
  onMessage: (e: any) => void; onConfirm: () => void;
  onClose: () => void; webViewRef: React.RefObject<any>;
}) {
  return (
    <Modal visible={visible} animationType="slide" statusBarTranslucent onRequestClose={onClose}>
      <StatusBar barStyle="light-content" backgroundColor="#1a1a2e" />
      <View style={ms.header}>
        <TouchableOpacity style={ms.headerBtn} onPress={onClose}>
          <Ionicons name="close" size={22} color="#fff" />
        </TouchableOpacity>
        <View style={ms.headerCenter}>
          <Text style={ms.headerTitle}>Pin Location</Text>
          <Text style={ms.headerSub}>
            {pin ? `${pin.latitude.toFixed(5)}, ${pin.longitude.toFixed(5)}` : 'Tap the map to drop a pin'}
          </Text>
        </View>
        <TouchableOpacity
          style={[ms.confirmBtn, !pin && ms.confirmBtnDisabled]}
          onPress={onConfirm} disabled={!pin}>
          <Ionicons name="checkmark" size={18} color="#fff" />
          <Text style={ms.confirmBtnText}>Done</Text>
        </TouchableOpacity>
      </View>
      <View style={ms.tips}>
        {[
          { icon: '👆', label: 'Tap to pin' },
          { icon: '✋', label: 'Drag pin' },
          { icon: '🤏', label: 'Pinch zoom' },
          { icon: '🔄', label: '2-finger rotate' },
          { icon: '🛰️', label: 'Satellite' },
          { icon: '🏔️', label: '3D mode' },
        ].map(t => (
          <View key={t.label} style={ms.tip}>
            <Text style={ms.tipIcon}>{t.icon}</Text>
            <Text style={ms.tipLabel}>{t.label}</Text>
          </View>
        ))}
      </View>
      <WebView
        ref={webViewRef}
        source={{ html: initialHtml }}
        style={{ flex: 1 }}
        onMessage={onMessage}
        javaScriptEnabled
        scrollEnabled={false}
        originWhitelist={['*']}
      />
      <View style={ms.bottomBar}>
        {pin ? (
          <>
            <View style={ms.coordRow}>
              <Ionicons name="location" size={15} color={COLORS.primary} />
              <Text style={ms.coordText}>{pin.latitude.toFixed(6)},  {pin.longitude.toFixed(6)}</Text>
            </View>
            <TouchableOpacity style={ms.doneBtn} onPress={onConfirm}>
              <Ionicons name="checkmark-circle" size={20} color="#fff" />
              <Text style={ms.doneBtnText}>Confirm Location</Text>
            </TouchableOpacity>
          </>
        ) : (
          <Text style={ms.noPinText}>Tap anywhere on the map or search for an address to drop a pin</Text>
        )}
      </View>
    </Modal>
  );
}

const ms = StyleSheet.create({
  header:             { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', backgroundColor: '#1a1a2e', paddingTop: Platform.OS === 'ios' ? 54 : 40, paddingBottom: 12, paddingHorizontal: 16, gap: 10 },
  headerBtn:          { width: 38, height: 38, borderRadius: 10, backgroundColor: 'rgba(255,255,255,.12)', alignItems: 'center', justifyContent: 'center' },
  headerCenter:       { flex: 1, alignItems: 'center' },
  headerTitle:        { color: '#fff', fontSize: 16, fontWeight: '700' },
  headerSub:          { color: 'rgba(255,255,255,.55)', fontSize: 11, marginTop: 2 },
  confirmBtn:         { flexDirection: 'row', alignItems: 'center', gap: 5, backgroundColor: COLORS.primary, paddingHorizontal: 14, paddingVertical: 8, borderRadius: 10 },
  confirmBtnDisabled: { backgroundColor: 'rgba(255,255,255,.18)' },
  confirmBtnText:     { color: '#fff', fontWeight: '700', fontSize: 13 },
  tips:               { flexDirection: 'row', justifyContent: 'space-around', alignItems: 'center', backgroundColor: '#f8f9fa', paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: '#e9ecef' },
  tip:                { alignItems: 'center', gap: 2 },
  tipIcon:            { fontSize: 13 },
  tipLabel:           { fontSize: 9, color: '#868e96', fontWeight: '600' },
  bottomBar:          { backgroundColor: '#fff', paddingHorizontal: 16, paddingVertical: 14, paddingBottom: Platform.OS === 'ios' ? 28 : 14, borderTopWidth: 1, borderTopColor: '#e9ecef', gap: 10 },
  coordRow:           { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: COLORS.primary + '10', borderRadius: 10, paddingHorizontal: 12, paddingVertical: 8 },
  coordText:          { flex: 1, fontSize: 13, fontWeight: '700', color: COLORS.primary },
  doneBtn:            { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, backgroundColor: COLORS.primary, borderRadius: 12, paddingVertical: 14 },
  doneBtnText:        { color: '#fff', fontWeight: '700', fontSize: 15 },
  noPinText:          { textAlign: 'center', color: '#868e96', fontSize: 13, lineHeight: 20 },
});

// ── Photo Grid ────────────────────────────────────────────────────────────────
// memo: typing in a text field no longer redraws the whole photo gallery.
const PhotoGrid = memo(function PhotoGrid({
  images, onReorder, onRemove, onAdd,
}: {
  images: string[]; onReorder: (from: number, to: number) => void;
  onRemove: (idx: number) => void; onAdd: () => void;
}) {
  return (
    <View>
      {images.length > 0 ? (
        <View style={pg.featuredWrap}>
          <Image source={{ uri: images[0] }} style={pg.featuredImg} />
          <View style={pg.featuredBadge}>
            <Ionicons name="star" size={11} color="#fff" />
            <Text style={pg.featuredBadgeText}>  Featured</Text>
          </View>
          <TouchableOpacity style={pg.featuredRemove} onPress={() => onRemove(0)}>
            <Ionicons name="close-circle" size={26} color="rgba(255,255,255,.9)" />
          </TouchableOpacity>
        </View>
      ) : (
        <TouchableOpacity style={pg.emptyFeatured} onPress={onAdd}>
          <Ionicons name="images-outline" size={36} color={COLORS.primary} />
          <Text style={pg.emptyFeaturedText}>Tap to add photos</Text>
          <Text style={pg.emptyFeaturedSub}>First photo becomes featured · up to {MAX_IMAGES}</Text>
        </TouchableOpacity>
      )}
      <ScrollView horizontal showsHorizontalScrollIndicator={false}
        contentContainerStyle={pg.strip} style={{ marginTop: THUMB_GAP }}>
        {images.map((uri, idx) => (
          <View key={uri + idx} style={[pg.thumb, idx === 0 && pg.thumbFeatured]}>
            <Image source={{ uri }} style={pg.thumbImg} />
            {idx === 0 && (
              <View style={pg.thumbStarBadge}><Ionicons name="star" size={9} color="#fff" /></View>
            )}
            {idx > 0 && (
              <TouchableOpacity style={pg.thumbMakeFeat} onPress={() => onReorder(idx, 0)}>
                <Ionicons name="star-outline" size={10} color="#fff" />
              </TouchableOpacity>
            )}
            <TouchableOpacity style={pg.thumbRemove} onPress={() => onRemove(idx)}>
              <Ionicons name="close-circle" size={18} color="rgba(255,255,255,.95)" />
            </TouchableOpacity>
            <View style={pg.thumbArrows}>
              {idx > 0 && (
                <TouchableOpacity style={pg.arrowBtn} onPress={() => onReorder(idx, idx - 1)}>
                  <Ionicons name="chevron-back" size={10} color="#fff" />
                </TouchableOpacity>
              )}
              {idx < images.length - 1 && (
                <TouchableOpacity style={pg.arrowBtn} onPress={() => onReorder(idx, idx + 1)}>
                  <Ionicons name="chevron-forward" size={10} color="#fff" />
                </TouchableOpacity>
              )}
            </View>
          </View>
        ))}
        {images.length < MAX_IMAGES && (
          <TouchableOpacity style={pg.addThumb} onPress={onAdd}>
            <Ionicons name="add" size={24} color={COLORS.primary} />
            <Text style={pg.addThumbText}>{images.length === 0 ? 'Add' : 'More'}</Text>
          </TouchableOpacity>
        )}
      </ScrollView>
      {images.length > 1 && (
        <Text style={pg.hint}>Tap ← → to reorder · Tap ★ on any thumbnail to make it featured</Text>
      )}
    </View>
  );
});

const pg = StyleSheet.create({
  featuredWrap:      { width: '100%', height: FEATURED_H, borderRadius: RADIUS.lg, overflow: 'hidden', backgroundColor: '#e9ecef', ...SHADOW },
  featuredImg:       { width: '100%', height: '100%', resizeMode: 'cover' },
  featuredBadge:     { position: 'absolute', bottom: 0, left: 0, right: 0, backgroundColor: 'rgba(232,93,79,.82)', paddingVertical: 7, flexDirection: 'row', alignItems: 'center', justifyContent: 'center' },
  featuredBadgeText: { color: '#fff', fontSize: 12, fontWeight: '700' },
  featuredRemove:    { position: 'absolute', top: 8, right: 8 },
  emptyFeatured:     { width: '100%', height: FEATURED_H, borderRadius: RADIUS.lg, borderWidth: 1.5, borderColor: COLORS.primary, borderStyle: 'dashed', backgroundColor: COLORS.primary + '08', alignItems: 'center', justifyContent: 'center', gap: 8 },
  emptyFeaturedText: { fontSize: FONTS.sizes.md, fontWeight: '700', color: COLORS.primary },
  emptyFeaturedSub:  { fontSize: FONTS.sizes.xs, color: COLORS.textMuted },
  strip:             { flexDirection: 'row', gap: THUMB_GAP, paddingHorizontal: 2, paddingBottom: 4, paddingTop: 2 },
  thumb:             { width: THUMB_SIZE, height: THUMB_SIZE, borderRadius: RADIUS.md, overflow: 'hidden', backgroundColor: '#dee2e6', borderWidth: 2, borderColor: 'transparent' },
  thumbFeatured:     { borderColor: COLORS.primary },
  thumbImg:          { width: '100%', height: '100%', resizeMode: 'cover' },
  thumbStarBadge:    { position: 'absolute', top: 3, left: 3, backgroundColor: 'rgba(232,93,79,.85)', borderRadius: 6, padding: 3 },
  thumbMakeFeat:     { position: 'absolute', top: 3, left: 3, backgroundColor: 'rgba(0,0,0,.5)', borderRadius: 6, padding: 3 },
  thumbRemove:       { position: 'absolute', top: 1, right: 1 },
  thumbArrows:       { position: 'absolute', bottom: 2, left: 0, right: 0, flexDirection: 'row', justifyContent: 'center', gap: 4 },
  arrowBtn:          { backgroundColor: 'rgba(0,0,0,.55)', borderRadius: 5, padding: 3 },
  addThumb:          { width: THUMB_SIZE, height: THUMB_SIZE, borderRadius: RADIUS.md, borderWidth: 1.5, borderColor: COLORS.primary, borderStyle: 'dashed', backgroundColor: COLORS.primary + '08', alignItems: 'center', justifyContent: 'center', gap: 3 },
  addThumbText:      { fontSize: 9, fontWeight: '700', color: COLORS.primary },
  hint:              { fontSize: 10, color: COLORS.textMuted, textAlign: 'center', marginTop: 6, lineHeight: 15 },
});

// ── Main Screen ───────────────────────────────────────────────────────────────
export default function EditServiceScreen() {
  const router         = useRouter();
  const { id }         = useLocalSearchParams<{ id: string }>();
  const { user }       = useAuthStore();
  const webViewRef     = useRef<any>(null);
  const mapHtml        = useRef('');
  const alive = useRef(true);
  useEffect(() => { alive.current = true; return () => { alive.current = false; }; }, []);

  const [categories, setCategories]   = useState<any[]>([]);
  const [loading, setLoading]         = useState(true);
  const [submitting, setSubmitting]   = useState(false);
  const [mapVisible, setMapVisible]   = useState(false);
  const [images, setImages]           = useState<string[]>([]);
  const [openDays, setOpenDays]       = useState<string[]>([]);
  const [usePerDay, setUsePerDay]     = useState(false);
  const [perDayHours, setPerDayHours] = useState<Record<string, { open: string; close: string }>>({});
  const [pin, setPin]                 = useState<{ latitude: number; longitude: number } | null>(null);
  const [pendingPin, setPendingPin]   = useState<{ latitude: number; longitude: number } | null>(null);
  const [locating, setLocating]       = useState(false);
  const [mapboxToken, setMapboxToken] = useState('');

  const [form, setForm] = useState({
    name: '', description: '', category_id: '', category_name: '',
    // price: single exact price for regular services.
    // base_fare/price_per_km/max_passengers: transportation-only —
    // price_min/price_max no longer exist on the backend at all.
    price: '', base_fare: '', price_per_km: '', max_passengers: '',
    unit: '', provider_name: '', address: '',
    contact_person: '', contact_phone: '', contact_email: '',
    open_time: '', close_time: '', latitude: '', longitude: '',
    // Transportation-only — vehicle type + credential expiry dates.
    // The actual credential IMAGES are tracked separately below
    // (licenseImage/vehicleRegImage), matching how the main gallery
    // `images` array is already kept outside this text-field object.
    vehicle_type: '', license_expiry: '', vehicle_registration_expiry: '',
  });
  const set = (k: string) => (v: string) => setForm(f => ({ ...f, [k]: v }));

  // licenseImage/vehicleRegImage hold either the existing server URL
  // (loaded below) or a freshly-picked local file:// URI — isLocalUri()
  // (already used for the main featured image above) tells these apart
  // at submit time, so an untouched credential isn't needlessly
  // re-uploaded.
  const [licenseImage, setLicenseImage]       = useState<string | null>(null);
  const [vehicleRegImage, setVehicleRegImage] = useState<string | null>(null);

  const VEHICLE_TYPES: { key: string; label: string; icon: keyof typeof Ionicons.glyphMap }[] = [
    { key: 'motorcycle', label: 'Motorcycle', icon: 'bicycle' },
    { key: 'tricycle',   label: 'Tricycle',   icon: 'car-sport' },
    { key: 'van',        label: 'Van',        icon: 'car' },
    { key: 'jeep',       label: 'Jeep',       icon: 'bus' },
  ];

  const showTransportFields = isTransport(form.category_id);
  const showCapacityField = showTransportFields || isAccommodation(form.category_id);
  const isTokenSet          = mapboxToken.length > 0;

  const goBack = () => router.replace('/(provider)/listings' as any);

  // The Mapbox token is fetched once per app run (shared cache), not on every open of this screen.
  useEffect(() => {
    getMapboxToken().then(t => { if (alive.current) setMapboxToken(t); });
  }, []);

  useEffect(() => {
    const load = async () => {
      try {
        const [serviceRes, catRes] = await Promise.all([
          providerApi.getService(id),
          providerApi.getCategories('service'),
        ]);
        if (!alive.current) return;   // left the screen while loading
        const s       = serviceRes.data;
        const catData = catRes.data;
        const cats    = Array.isArray(catData) ? catData : catData?.data ?? [];
        setCategories(cats);

        const allImages: string[] = [];
        if (s.image_url) { const n = normalizeImageUrl(s.image_url); if (n) allImages.push(n); }
        if (Array.isArray(s.images)) {
          s.images.forEach((img: string) => { const n = normalizeImageUrl(img); if (n) allImages.push(n); });
        }
        setImages(allImages);

        const hours = s.operating_hours ?? {};
        if (hours.per_day) {
          setUsePerDay(true);
          setOpenDays(Object.keys(hours.per_day));
          setPerDayHours(hours.per_day);
        } else {
          setUsePerDay(false);
          setOpenDays(hours.days ?? []);
        }

        const matchedCat = cats.find((c: any) => String(c.id) === String(s.category_id));
        if (s.latitude && s.longitude) {
          const coords = { latitude: parseFloat(s.latitude), longitude: parseFloat(s.longitude) };
          setPin(coords); setPendingPin(coords);
        }

        setForm({
          name:            s.name            ?? '',
          description:     s.description     ?? '',
          category_id:     s.category_id     ? String(s.category_id) : '',
          category_name:   matchedCat?.name  ?? '',
          price:           s.price           != null ? String(s.price)           : '',
          base_fare:       s.base_fare       != null ? String(s.base_fare)       : '',
          price_per_km:    s.price_per_km    != null ? String(s.price_per_km)    : '',
          max_passengers:  s.max_passengers  != null ? String(s.max_passengers)  : '',
          unit:            s.unit            ?? '',
          provider_name:   s.provider_name   ?? '',
          address:         s.address         ?? '',
          contact_person:  s.contact_person  ?? '',
          contact_phone:   s.contact_phone   ?? '',
          contact_email:   s.contact_email   ?? '',
          open_time:       hours.open_time   ?? '',
          close_time:      hours.close_time  ?? '',
          latitude:        s.latitude        ? String(s.latitude)  : '',
          longitude:       s.longitude       ? String(s.longitude) : '',
          vehicle_type:                 s.vehicle_type                 ?? '',
          license_expiry:               s.license_expiry               ?? '',
          vehicle_registration_expiry:  s.vehicle_registration_expiry  ?? '',
        });

        if (s.license_image) {
          const n = normalizeImageUrl(s.license_image);
          if (n) setLicenseImage(n);
        }
        if (s.vehicle_registration_image) {
          const n = normalizeImageUrl(s.vehicle_registration_image);
          if (n) setVehicleRegImage(n);
        }
      } catch {
        if (!alive.current) return;
        Alert.alert('Error', 'Failed to load service.');
        goBack();
      } finally {
        if (alive.current) setLoading(false);
      }
    };
    load();
  }, [id]);

  // pickImages / removeImage / reorderImages are stable (they read the latest list through a ref), so the
  // memoised PhotoGrid only redraws when the photos themselves change.
  const imagesRef = useRef<string[]>([]);
  imagesRef.current = images;

  const pickImages = useCallback(async () => {
    const perm = await ImagePicker.requestMediaLibraryPermissionsAsync();
    if (!perm.granted) { Alert.alert('Permission needed', 'Please allow photo library access in Settings.'); return; }
    const result = await ImagePicker.launchImageLibraryAsync({
      mediaTypes: ['images'], allowsMultipleSelection: true,
      selectionLimit: MAX_IMAGES - imagesRef.current.length, quality: 0.85,
    });
    if (!result.canceled)
      setImages(prev => [...prev, ...result.assets.map(a => a.uri)].slice(0, MAX_IMAGES));
  }, []);

  const removeImage   = useCallback((idx: number) => setImages(prev => prev.filter((_, i) => i !== idx)), []);
  const reorderImages = useCallback((from: number, to: number) => {
    setImages(prev => { const arr = [...prev]; const item = arr.splice(from, 1)[0]; arr.splice(to, 0, item); return arr; });
  }, []);

  // Single-document pickers for the two transportation credentials —
  // one file each, not a gallery, so these are separate from pickImages()
  // above rather than reusing its multi-select logic.
  const pickCredentialImage = async (setter: (uri: string) => void) => {
    const perm = await ImagePicker.requestMediaLibraryPermissionsAsync();
    if (!perm.granted) { Alert.alert('Permission needed', 'Please allow photo library access in Settings.'); return; }
    const result = await ImagePicker.launchImageLibraryAsync({
      mediaTypes: ['images'], allowsMultipleSelection: false, quality: 0.85,
    });
    if (!result.canceled && result.assets[0]) setter(result.assets[0].uri);
  };

  const injectLocationToMap = async () => {
    setLocating(true);
    try {
      const { status: existing } = await Location.getForegroundPermissionsAsync();
      let finalStatus = existing;
      if (existing !== 'granted') {
        const { status } = await Location.requestForegroundPermissionsAsync();
        finalStatus = status;
      }
      if (finalStatus !== 'granted') {
        webViewRef.current?.injectJavaScript(`receiveLocationError(); true;`);
        Alert.alert('Location Permission Required',
          'Go to Settings → Apps → [this app] → Permissions → Location and enable it.',
          [{ text: 'OK' }]);
        return;
      }
      const loc = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced });
      const { latitude, longitude } = loc.coords;
      webViewRef.current?.injectJavaScript(`receiveLocation(${latitude}, ${longitude}); true;`);
      setPendingPin({ latitude, longitude });
    } catch {
      webViewRef.current?.injectJavaScript(`receiveLocationError(); true;`);
      Alert.alert('Location Unavailable', 'Could not get your location. Enter coordinates manually.');
    } finally {
      setLocating(false);
    }
  };

  const handleWebViewMessage = (event: any) => {
    try {
      const data = JSON.parse(event.nativeEvent.data);
      if (data.action === 'requestLocation') { injectLocationToMap(); return; }
      if (data.lat && data.lng) {
        setPendingPin({ latitude: parseFloat(data.lat), longitude: parseFloat(data.lng) });
      }
    } catch {}
  };

  const openMap = () => {
    setPendingPin(pin);
    mapHtml.current = getMapHtml(pin, mapboxToken, isTokenSet);
    setMapVisible(true);
  };

  const confirmPin = () => {
    if (!pendingPin) return;
    setPin(pendingPin);
    setForm(f => ({ ...f, latitude: String(pendingPin.latitude), longitude: String(pendingPin.longitude) }));
    setMapVisible(false);
  };

  const closeMap = () => { setPendingPin(pin); setMapVisible(false); };

  const useMyLocation = async () => {
    setLocating(true);
    try {
      const { status: existing } = await Location.getForegroundPermissionsAsync();
      let finalStatus = existing;
      if (existing !== 'granted') {
        const { status } = await Location.requestForegroundPermissionsAsync();
        finalStatus = status;
      }
      if (finalStatus !== 'granted') {
        Alert.alert('Location Permission Required',
          'Go to Settings → Apps → [this app] → Permissions → Location and enable it.',
          [{ text: 'OK' }]);
        return;
      }
      const loc    = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced });
      const coords = { latitude: loc.coords.latitude, longitude: loc.coords.longitude };
      setPin(coords); setPendingPin(coords);
      setForm(f => ({ ...f, latitude: String(coords.latitude), longitude: String(coords.longitude) }));
      mapHtml.current = getMapHtml(coords, mapboxToken, isTokenSet);
      setMapVisible(true);
    } catch {
      Alert.alert('Location Unavailable', 'Could not get your location. Enter coordinates manually below.');
    } finally {
      setLocating(false);
    }
  };

  const toggleDay   = (day: string) =>
    setOpenDays(prev => prev.includes(day) ? prev.filter(d => d !== day) : [...prev, day]);
  const applyQuick  = (days: string[]) => setOpenDays(days);
  const setDayHours = (day: string, field: 'open' | 'close', val: string) =>
    setPerDayHours(prev => ({ ...prev, [day]: { ...(prev[day] ?? { open: '', close: '' }), [field]: val } }));

  // ── Submit ──────────────────────────────────────────────────────────────────
  const handleSubmit = async () => {
    if (submitting) return;   // a double tap can't send the form twice
    if (!form.name.trim())                 return Alert.alert('Required', 'Service name is required.');
    if (!form.latitude || !form.longitude) return Alert.alert('Required', 'Please set a location.');
    if (showTransportFields) {
      if (!form.vehicle_type)                    return Alert.alert('Required', 'Please select a vehicle type.');
      if (!licenseImage)                          return Alert.alert('Required', "Please upload a photo of the driver's license.");
      if (!form.license_expiry)                   return Alert.alert('Required', "Please enter the driver's license expiry date.");
      if (!vehicleRegImage)                        return Alert.alert('Required', 'Please upload a photo of the vehicle registration (CR).');
      if (!form.vehicle_registration_expiry)       return Alert.alert('Required', 'Please enter the vehicle registration expiry date.');
    }

    setSubmitting(true);
    try {
      const operating_hours = usePerDay
        ? { per_day: Object.fromEntries(openDays.map(d => [d, perDayHours[d] ?? { open: '', close: '' }])) }
        : { days: openDays, open_time: form.open_time, close_time: form.close_time };

      const formData = new FormData();
      formData.append('name',            form.name);
      formData.append('description',     form.description);
      formData.append('category_id',     form.category_id || '');

      // Pricing — exactly one of these two shapes, never price_min/price_max.
      if (showTransportFields) {
        formData.append('base_fare',      String(parseFloat(form.base_fare) || 0));
        formData.append('price_per_km',   String(parseFloat(form.price_per_km) || 0));
      } else {
        formData.append('price', String(parseFloat(form.price) || 0));
      }
      // Capacity limit — independent of pricing shape, applies to
      // accommodation just as much as transportation.
      if (showCapacityField && form.max_passengers) {
        formData.append('max_passengers', String(parseInt(form.max_passengers, 10) || 0));
      }

      // Vehicle type + credentials — transportation only. Images are
      // only sent as new files when isLocalUri() confirms they were
      // actually re-picked (a fresh local file, not the existing server
      // URL loaded on open) — an unchanged credential is simply omitted
      // so the backend's handleImage() preserves what's already on file
      // rather than treating "nothing new sent" as "delete this".
      if (showTransportFields) {
        formData.append('vehicle_type', form.vehicle_type);
        formData.append('license_expiry', form.license_expiry);
        formData.append('vehicle_registration_expiry', form.vehicle_registration_expiry);
        if (licenseImage && isLocalUri(licenseImage)) {
          formData.append('license_image', uriToFile(licenseImage, 0) as any);
        }
        if (vehicleRegImage && isLocalUri(vehicleRegImage)) {
          formData.append('vehicle_registration_image', uriToFile(vehicleRegImage, 0) as any);
        }
      }

      formData.append('unit',            form.unit);
      formData.append('provider_name',   form.provider_name);
      formData.append('address',         form.address);
      formData.append('contact_person',  form.contact_person);
      formData.append('contact_phone',   form.contact_phone);
      formData.append('contact_email',   form.contact_email);
      formData.append('latitude',        form.latitude);
      formData.append('longitude',       form.longitude);
      formData.append('operating_hours', JSON.stringify(operating_hours));

      // ── Image handling strategy ───────────────────────────────────────────
      //
      // Every field is typed-clean — no key ever mixes file uploads and plain
      // strings, which avoids Laravel's multipart parser silently dropping strings.
      //
      //   image_url           (file)    → new local image at featured slot
      //   featured_image_url  (string)  → existing server image promoted to featured
      //   demoted_image_url   (string)  → old featured pushed to gallery when a new
      //                                   local file takes the featured slot
      //   images[]            (file)    → new local images added to gallery
      //   existing_images[]   (string)  → existing server gallery images to keep
      //                                   (NEVER mixed with file uploads)
      //
      const [featuredUri, ...galleryUris] = images;

      // 1. Featured slot
      if (featuredUri) {
        if (isLocalUri(featuredUri)) {
          // New local image becomes featured.
          formData.append('image_url', uriToFile(featuredUri, 0) as any);

          // If the old featured image (a server URL) is now in the gallery,
          // send it via a dedicated field so Laravel can reliably keep it.
          const oldFeatured = galleryUris.find(uri => !isLocalUri(uri));
          if (oldFeatured) {
            formData.append('demoted_image_url', oldFeatured);
          }
        } else {
          // Existing server image promoted to featured.
          formData.append('featured_image_url', featuredUri);
        }
      }

      // 2. Gallery slots — split by type so keys are never mixed
      galleryUris.forEach((uri, idx) => {
        if (isLocalUri(uri)) {
          // New local image → file upload key
          formData.append('images[]', uriToFile(uri, idx + 1) as any);
        } else {
          // Existing server image → plain-string-only key (never mixed with files)
          formData.append('existing_images[]', uri);
        }
      });

      await providerApi.updateService(id, formData);
      Alert.alert('Updated!', 'Your service has been updated.', [{
        text: 'OK',
        onPress: () => router.replace('/(provider)/listings' as any),
      }]);
    } catch (e: any) {
      // Same reasoning as AddServiceScreen.tsx: Laravel validation
      // errors (422) already have a clean, user-facing message.
      // Anything else — especially a raw database exception like the
      // SQLSTATE error that surfaced when max_passengers once accepted
      // an out-of-range value — should never be shown to a user
      // directly.
      const isValidationError = e?.response?.status === 422;
      const rawMessage = e?.response?.data?.message ?? '';
      const looksLikeRawError = /SQLSTATE|Illuminate\\|Symfony\\/.test(rawMessage);

      Alert.alert(
        'Error',
        isValidationError && !looksLikeRawError
          ? rawMessage || 'Please check the form and try again.'
          : 'Something went wrong while updating. Please check your entries and try again.'
      );
    } finally {
      setSubmitting(false);
    }
  };

  const DAY_BTN = Math.floor((SCREEN_WIDTH - SPACING.md * 2 - 6 * 6) / 7);

  if (loading) {
    return (
      <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: COLORS.background }}>
        <ActivityIndicator size="large" color={COLORS.primary} />
        <Text style={{ marginTop: 12, color: COLORS.textMuted, fontSize: FONTS.sizes.sm }}>Loading service…</Text>
      </View>
    );
  }

  return (
    <View style={styles.container}>
      <MapModal
        visible={mapVisible} initialHtml={mapHtml.current} pin={pendingPin}
        onMessage={handleWebViewMessage} onConfirm={confirmPin}
        onClose={closeMap} webViewRef={webViewRef}
      />
      <View style={styles.header}>
        <TouchableOpacity onPress={goBack} style={styles.backBtn}>
          <Ionicons name="arrow-back" size={22} color={COLORS.text} />
        </TouchableOpacity>
        <Text style={styles.headerTitle}>Edit Service</Text>
        <View style={{ width: 36 }} />
      </View>

      <ScrollView contentContainerStyle={{ padding: SPACING.md, paddingBottom: 56 }} keyboardShouldPersistTaps="handled">
        <View style={styles.sectionRow}>
          <Text style={styles.sectionTitle}>Photos</Text>
          <Text style={styles.countBadge}>{images.length} / {MAX_IMAGES}</Text>
        </View>
        <PhotoGrid images={images} onReorder={reorderImages} onRemove={removeImage} onAdd={pickImages} />

        <Text style={styles.sectionTitle}>Basic Information</Text>
        <Text style={styles.label}>Service Name <Text style={styles.req}>*</Text></Text>
        <TextInput style={styles.input} placeholder="e.g. Massage Therapy" value={form.name} onChangeText={set('name')} />
        <Text style={styles.label}>Description</Text>
        <TextInput style={[styles.input, styles.textarea]} placeholder="Describe your service..."
          value={form.description} onChangeText={set('description')} multiline numberOfLines={4} textAlignVertical="top" />
        <Text style={styles.label}>Provider / Business Name</Text>
        <TextInput style={styles.input} placeholder="Your name or business" value={form.provider_name} onChangeText={set('provider_name')} />

        <Text style={styles.sectionTitle}>Category</Text>
        <View style={styles.chipRow}>
          {categories.map(cat => (
            <TouchableOpacity key={cat.id}
              style={[styles.chip, form.category_id === String(cat.id) && styles.chipActive]}
              onPress={() => setForm(f => ({ ...f, category_id: String(cat.id), category_name: cat.name }))}>
              <Text style={[styles.chipText, form.category_id === String(cat.id) && styles.chipTextActive]}>{cat.name}</Text>
            </TouchableOpacity>
          ))}
        </View>

        <Text style={styles.sectionTitle}>Pricing</Text>
        {showTransportFields ? (
          <>
            <Text style={styles.hint}>Transportation is priced by a starting fare plus a per-kilometer rate, calculated against the actual route when a tourist books.</Text>
            <View style={styles.row}>
              <View style={styles.flex1}>
                <Text style={styles.label}>Base Fare (₱)</Text>
                <TextInput style={styles.input} placeholder="0.00" value={form.base_fare} onChangeText={set('base_fare')} keyboardType="decimal-pad" />
              </View>
              <View style={styles.flex1}>
                <Text style={styles.label}>Price per KM (₱)</Text>
                <TextInput style={styles.input} placeholder="0.00" value={form.price_per_km} onChangeText={set('price_per_km')} keyboardType="decimal-pad" />
              </View>
            </View>
          </>
        ) : (
          <>
            <Text style={styles.label}>Price (₱)</Text>
            <TextInput style={styles.input} placeholder="0.00" value={form.price} onChangeText={set('price')} keyboardType="decimal-pad" />
          </>
        )}
        {showCapacityField && (
          <>
            <Text style={styles.label}>{showTransportFields ? 'Max Passengers' : 'Max Guests'}</Text>
            <Text style={styles.hint}>
              {showTransportFields
                ? "Bookings above this many people won't be allowed — this is a hard limit, not an extra charge."
                : "The real maximum this room/space can hold — bookings above this many guests won't be allowed."}
            </Text>
            <View style={styles.counterRow}>
              <TouchableOpacity
                style={styles.counterBtn}
                onPress={() => setForm(f => ({ ...f, max_passengers: String(Math.max(1, (parseInt(f.max_passengers, 10) || 1) - 1)) }))}
              >
                <Ionicons name="remove" size={18} color={COLORS.primary} />
              </TouchableOpacity>
              <Text style={styles.counterVal}>{form.max_passengers || '4'}</Text>
              <TouchableOpacity
                style={styles.counterBtn}
                onPress={() => setForm(f => ({ ...f, max_passengers: String(Math.min(10, (parseInt(f.max_passengers, 10) || 4) + 1)) }))}
              >
                <Ionicons name="add" size={18} color={COLORS.primary} />
              </TouchableOpacity>
              <Text style={styles.counterUnit}>{showTransportFields ? 'passengers' : 'guests'} (max 10)</Text>
            </View>
          </>
        )}

        {showTransportFields && (
          <>
            <Text style={styles.sectionTitle}>Vehicle & Credentials <Text style={styles.req}>*</Text></Text>
            <Text style={styles.hint}>Required for transportation services — your barangay will review these before this service can accept bookings. Changing any of these sends this service back for re-approval.</Text>

            <Text style={styles.label}>Vehicle Type</Text>
            <View style={styles.chipRow}>
              {VEHICLE_TYPES.map(vt => (
                <TouchableOpacity
                  key={vt.key}
                  style={[styles.chip, form.vehicle_type === vt.key && styles.chipActive]}
                  onPress={() => setForm(f => ({ ...f, vehicle_type: vt.key }))}>
                  <Ionicons name={vt.icon} size={14} color={form.vehicle_type === vt.key ? COLORS.white : COLORS.textMuted} style={{ marginRight: 4 }} />
                  <Text style={[styles.chipText, form.vehicle_type === vt.key && styles.chipTextActive]}>{vt.label}</Text>
                </TouchableOpacity>
              ))}
            </View>

            <Text style={styles.label}>Driver's License</Text>
            <TouchableOpacity style={styles.credentialUpload} onPress={() => pickCredentialImage(setLicenseImage)}>
              {licenseImage ? (
                <Image source={{ uri: licenseImage }} style={styles.credentialPreview} resizeMode="cover" />
              ) : (
                <View style={styles.credentialPlaceholder}>
                  <Ionicons name="camera-outline" size={22} color={COLORS.textMuted} />
                  <Text style={styles.credentialPlaceholderText}>Upload license photo</Text>
                </View>
              )}
            </TouchableOpacity>
            <Text style={styles.label}>License Expiry Date</Text>
            <TextInput style={styles.input} placeholder="YYYY-MM-DD" value={form.license_expiry} onChangeText={set('license_expiry')} />

            <Text style={styles.label}>Vehicle Registration (CR)</Text>
            <TouchableOpacity style={styles.credentialUpload} onPress={() => pickCredentialImage(setVehicleRegImage)}>
              {vehicleRegImage ? (
                <Image source={{ uri: vehicleRegImage }} style={styles.credentialPreview} resizeMode="cover" />
              ) : (
                <View style={styles.credentialPlaceholder}>
                  <Ionicons name="camera-outline" size={22} color={COLORS.textMuted} />
                  <Text style={styles.credentialPlaceholderText}>Upload vehicle registration photo</Text>
                </View>
              )}
            </TouchableOpacity>
            <Text style={styles.label}>Vehicle Registration Expiry Date</Text>
            <TextInput style={styles.input} placeholder="YYYY-MM-DD" value={form.vehicle_registration_expiry} onChangeText={set('vehicle_registration_expiry')} />
          </>
        )}

        {!showTransportFields && (
          <>
            <Text style={styles.label}>Unit / Per</Text>
            <TextInput style={styles.input} placeholder="hour, session, person, trip..." value={form.unit} onChangeText={set('unit')} />
          </>
        )}

        <Text style={styles.sectionTitle}>Operating Hours</Text>
        <Text style={styles.label}>Quick Schedule</Text>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.quickRow}>
          {QUICK_SCHEDULES.map(qs => {
            const active = JSON.stringify([...openDays].sort()) === JSON.stringify([...qs.days].sort());
            return (
              <TouchableOpacity key={qs.label} style={[styles.quickChip, active && styles.quickChipActive]} onPress={() => applyQuick(qs.days)}>
                <Text style={[styles.quickChipText, active && styles.quickChipTextActive]}>{qs.label}</Text>
              </TouchableOpacity>
            );
          })}
        </ScrollView>
        <Text style={styles.label}>Open Days</Text>
        <View style={styles.dayRow}>
          {DAYS.map(day => (
            <TouchableOpacity key={day}
              style={[styles.dayBtn, { width: DAY_BTN, height: DAY_BTN, borderRadius: DAY_BTN / 2 }, openDays.includes(day) && styles.dayBtnActive]}
              onPress={() => toggleDay(day)}>
              <Text style={[styles.dayBtnText, openDays.includes(day) && styles.dayBtnTextActive]}>{day.slice(0, 2)}</Text>
            </TouchableOpacity>
          ))}
        </View>
        {openDays.length > 0 && (
          <>
            <View style={styles.hoursToggleRow}>
              <TouchableOpacity style={[styles.hoursToggleBtn, !usePerDay && styles.hoursToggleBtnActive]} onPress={() => setUsePerDay(false)}>
                <Text style={[styles.hoursToggleBtnText, !usePerDay && styles.hoursToggleBtnTextActive]}>Same hours all days</Text>
              </TouchableOpacity>
              <TouchableOpacity style={[styles.hoursToggleBtn, usePerDay && styles.hoursToggleBtnActive]} onPress={() => setUsePerDay(true)}>
                <Text style={[styles.hoursToggleBtnText, usePerDay && styles.hoursToggleBtnTextActive]}>Different per day</Text>
              </TouchableOpacity>
            </View>
            {!usePerDay && (
              <View style={styles.row}>
                <View style={styles.flex1}>
                  <Text style={styles.label}>Open</Text>
                  <TextInput style={styles.input} placeholder="08:00 AM" value={form.open_time} onChangeText={set('open_time')} />
                </View>
                <View style={styles.flex1}>
                  <Text style={styles.label}>Close</Text>
                  <TextInput style={styles.input} placeholder="05:00 PM" value={form.close_time} onChangeText={set('close_time')} />
                </View>
              </View>
            )}
            {usePerDay && (
              <View style={styles.perDayContainer}>
                {openDays.map(day => (
                  <View key={day} style={styles.perDayRow}>
                    <Text style={styles.perDayLabel}>{day}</Text>
                    <TextInput style={[styles.input, styles.perDayInput]} placeholder="08:00 AM"
                      value={perDayHours[day]?.open ?? ''} onChangeText={v => setDayHours(day, 'open', v)} />
                    <Text style={styles.perDaySep}>–</Text>
                    <TextInput style={[styles.input, styles.perDayInput]} placeholder="05:00 PM"
                      value={perDayHours[day]?.close ?? ''} onChangeText={v => setDayHours(day, 'close', v)} />
                  </View>
                ))}
              </View>
            )}
          </>
        )}

        <Text style={styles.sectionTitle}>Contact Details</Text>
        <Text style={styles.label}>Contact Person</Text>
        <TextInput style={styles.input} placeholder="Full name" value={form.contact_person} onChangeText={set('contact_person')} />
        <Text style={styles.label}>Phone</Text>
        <TextInput style={styles.input} placeholder="+63..." value={form.contact_phone} onChangeText={set('contact_phone')} keyboardType="phone-pad" />
        <Text style={styles.label}>Email</Text>
        <TextInput style={styles.input} placeholder="email@example.com" value={form.contact_email} onChangeText={set('contact_email')} keyboardType="email-address" autoCapitalize="none" />

        <Text style={styles.sectionTitle}>Location <Text style={styles.req}>*</Text></Text>
        <Text style={styles.label}>Address</Text>
        <TextInput style={styles.input} placeholder="Street, Barangay, City" value={form.address} onChangeText={set('address')} />

        {form.latitude && form.longitude ? (
          <View style={styles.coordCard}>
            <View style={styles.coordIconWrap}><Ionicons name="location" size={18} color={COLORS.primary} /></View>
            <View style={{ flex: 1 }}>
              <Text style={styles.coordLabel}>Pinned Location</Text>
              <Text style={styles.coordValue}>{parseFloat(form.latitude).toFixed(6)},  {parseFloat(form.longitude).toFixed(6)}</Text>
            </View>
            <TouchableOpacity style={styles.coordEditBtn} onPress={openMap}>
              <Ionicons name="pencil-outline" size={14} color={COLORS.primary} />
              <Text style={styles.coordEditText}>Edit</Text>
            </TouchableOpacity>
            <TouchableOpacity onPress={() => { setForm(f => ({ ...f, latitude: '', longitude: '' })); setPin(null); setPendingPin(null); }}>
              <Ionicons name="close-circle-outline" size={20} color={COLORS.textMuted} />
            </TouchableOpacity>
          </View>
        ) : (
          <View style={styles.coordEmpty}>
            <Ionicons name="location-outline" size={14} color={COLORS.textMuted} />
            <Text style={styles.coordEmptyText}>No location pinned yet</Text>
          </View>
        )}

        <View style={styles.row}>
          <View style={styles.flex1}>
            <Text style={styles.label}>Latitude</Text>
            <TextInput style={styles.input} placeholder="8.5080" value={form.latitude}
              onChangeText={v => { set('latitude')(v); const lat=parseFloat(v),lng=parseFloat(form.longitude); if(!isNaN(lat)&&!isNaN(lng))setPin({latitude:lat,longitude:lng}); }} keyboardType="decimal-pad" />
          </View>
          <View style={styles.flex1}>
            <Text style={styles.label}>Longitude</Text>
            <TextInput style={styles.input} placeholder="124.5975" value={form.longitude}
              onChangeText={v => { set('longitude')(v); const lat=parseFloat(form.latitude),lng=parseFloat(v); if(!isNaN(lat)&&!isNaN(lng))setPin({latitude:lat,longitude:lng}); }} keyboardType="decimal-pad" />
          </View>
        </View>

        <TouchableOpacity style={[styles.locBtn, locating && { opacity: 0.6 }]} onPress={useMyLocation} disabled={locating}>
          {locating ? <ActivityIndicator size="small" color={COLORS.primary} /> : <Ionicons name="locate" size={18} color={COLORS.primary} />}
          <Text style={styles.locBtnText}>{locating ? 'Getting location…' : 'Use My Current Location'}</Text>
        </TouchableOpacity>
        <TouchableOpacity style={styles.mapBtn} onPress={openMap}>
          <Ionicons name="map" size={18} color="#fff" />
          <Text style={styles.mapBtnText}>{pin ? 'Edit Pin on Map' : 'Pin on Map'}</Text>
          {pin && <Ionicons name="checkmark-circle" size={18} color="#4ade80" style={{ marginLeft: 4 }} />}
        </TouchableOpacity>

        <TouchableOpacity style={[styles.submitBtn, submitting && { opacity: 0.7 }]} onPress={handleSubmit} disabled={submitting}>
          {submitting ? <ActivityIndicator color={COLORS.white} /> : (
            <><Ionicons name="save-outline" size={18} color={COLORS.white} /><Text style={styles.submitBtnText}>Save Changes</Text></>
          )}
        </TouchableOpacity>
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  container:    { flex: 1, backgroundColor: COLORS.background },
  header:       { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingTop: 60, paddingHorizontal: SPACING.md, paddingBottom: SPACING.md, backgroundColor: COLORS.white, borderBottomWidth: 1, borderBottomColor: COLORS.border },
  backBtn:      { width: 36, height: 36, justifyContent: 'center' },
  headerTitle:  { fontSize: FONTS.sizes.lg, fontWeight: '700', color: COLORS.text },
  sectionRow:   { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: SPACING.lg, marginBottom: SPACING.sm },
  sectionTitle: { fontSize: FONTS.sizes.md, fontWeight: '700', color: COLORS.text, marginTop: SPACING.lg, marginBottom: SPACING.sm },
  countBadge:   { fontSize: FONTS.sizes.sm, color: COLORS.textMuted, fontWeight: '600' },
  req:          { color: COLORS.danger },
  label:        { fontSize: FONTS.sizes.sm, fontWeight: '600', color: COLORS.text, marginBottom: 4, marginTop: SPACING.sm },
  hint:         { fontSize: FONTS.sizes.sm, color: COLORS.textMuted, marginBottom: SPACING.sm, lineHeight: 20 },
  input:        { backgroundColor: COLORS.white, borderRadius: RADIUS.md, borderWidth: 1, borderColor: COLORS.border, paddingHorizontal: 12, paddingVertical: 10, fontSize: FONTS.sizes.sm, color: COLORS.text },
  textarea:     { height: 100 },
  row:          { flexDirection: 'row', gap: 12 },
  flex1:        { flex: 1 },
  counterRow:   { flexDirection: 'row', alignItems: 'center', gap: 12, marginTop: 4 },
  counterBtn:   { width: 38, height: 38, borderRadius: 19, backgroundColor: COLORS.primary + '12', justifyContent: 'center', alignItems: 'center' },
  counterVal:   { fontSize: 20, fontWeight: '800', color: COLORS.text, minWidth: 28, textAlign: 'center' },
  counterUnit:  { fontSize: FONTS.sizes.xs, color: COLORS.textMuted },
  credentialUpload:            { height: 140, borderRadius: RADIUS.md, borderWidth: 1, borderColor: COLORS.border, borderStyle: 'dashed', overflow: 'hidden', marginTop: 4 },
  credentialPreview:           { width: '100%', height: '100%' },
  credentialPlaceholder:       { flex: 1, justifyContent: 'center', alignItems: 'center', gap: 6, backgroundColor: COLORS.background },
  credentialPlaceholderText:   { fontSize: FONTS.sizes.xs, color: COLORS.textMuted },
  chipRow:           { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 4 },
  chip:              { borderRadius: RADIUS.full, borderWidth: 1, borderColor: COLORS.border, paddingHorizontal: 12, paddingVertical: 6, backgroundColor: COLORS.white },
  chipActive:        { backgroundColor: COLORS.primary, borderColor: COLORS.primary },
  chipText:          { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, fontWeight: '600' },
  chipTextActive:    { color: COLORS.white },
  quickRow:            { flexDirection: 'row', gap: 8, paddingBottom: 4 },
  quickChip:           { borderRadius: RADIUS.full, borderWidth: 1, borderColor: COLORS.border, paddingHorizontal: 14, paddingVertical: 7, backgroundColor: COLORS.white },
  quickChipActive:     { backgroundColor: COLORS.primary + '15', borderColor: COLORS.primary },
  quickChipText:       { fontSize: FONTS.sizes.xs, color: COLORS.textMuted, fontWeight: '600' },
  quickChipTextActive: { color: COLORS.primary },
  dayRow:           { flexDirection: 'row', justifyContent: 'space-between', marginBottom: SPACING.sm },
  dayBtn:           { borderWidth: 1, borderColor: COLORS.border, justifyContent: 'center', alignItems: 'center', backgroundColor: COLORS.white },
  dayBtnActive:     { backgroundColor: COLORS.primary, borderColor: COLORS.primary },
  dayBtnText:       { fontSize: 11, fontWeight: '700', color: COLORS.textMuted },
  dayBtnTextActive: { color: COLORS.white },
  hoursToggleRow:           { flexDirection: 'row', gap: 8, marginBottom: SPACING.sm },
  hoursToggleBtn:           { flex: 1, paddingVertical: 9, borderRadius: RADIUS.md, borderWidth: 1, borderColor: COLORS.border, alignItems: 'center', backgroundColor: COLORS.white },
  hoursToggleBtnActive:     { backgroundColor: COLORS.primary + '12', borderColor: COLORS.primary },
  hoursToggleBtnText:       { fontSize: FONTS.sizes.xs, fontWeight: '600', color: COLORS.textMuted },
  hoursToggleBtnTextActive: { color: COLORS.primary },
  perDayContainer: { gap: 8, marginBottom: SPACING.sm },
  perDayRow:       { flexDirection: 'row', alignItems: 'center', gap: 8 },
  perDayLabel:     { width: 32, fontSize: FONTS.sizes.xs, fontWeight: '700', color: COLORS.text },
  perDayInput:     { flex: 1, paddingVertical: 8 },
  perDaySep:       { fontSize: FONTS.sizes.sm, color: COLORS.textMuted },
  coordCard:      { flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: COLORS.primary + '10', borderRadius: RADIUS.md, padding: 12, marginBottom: SPACING.sm, marginTop: SPACING.sm },
  coordIconWrap:  { width: 32, height: 32, borderRadius: 10, backgroundColor: COLORS.primary + '20', alignItems: 'center', justifyContent: 'center' },
  coordLabel:     { fontSize: 9, color: COLORS.primary, fontWeight: '700', textTransform: 'uppercase', letterSpacing: 0.5 },
  coordValue:     { fontSize: FONTS.sizes.sm, color: COLORS.primary, fontWeight: '700', marginTop: 1 },
  coordEditBtn:   { flexDirection: 'row', alignItems: 'center', gap: 3, backgroundColor: COLORS.primary + '15', paddingHorizontal: 8, paddingVertical: 5, borderRadius: 8 },
  coordEditText:  { fontSize: 11, color: COLORS.primary, fontWeight: '700' },
  coordEmpty:     { flexDirection: 'row', alignItems: 'center', gap: 6, borderRadius: RADIUS.md, padding: 10, marginBottom: SPACING.sm, marginTop: SPACING.sm, borderWidth: 1, borderColor: COLORS.border, borderStyle: 'dashed' },
  coordEmptyText: { fontSize: FONTS.sizes.xs, color: COLORS.textMuted },
  locBtn:        { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: SPACING.sm, padding: 12, borderWidth: 1, borderColor: COLORS.primary, borderRadius: RADIUS.md, backgroundColor: COLORS.primary + '08' },
  locBtnText:    { color: COLORS.primary, fontWeight: '600', fontSize: FONTS.sizes.sm },
  mapBtn:        { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, marginTop: SPACING.sm, padding: 14, borderRadius: RADIUS.md, backgroundColor: COLORS.primary },
  mapBtnText:    { color: '#fff', fontWeight: '700', fontSize: FONTS.sizes.sm },
  submitBtn:     { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, backgroundColor: COLORS.primary, borderRadius: RADIUS.lg, paddingVertical: 16, marginTop: SPACING.lg },
  submitBtnText: { color: COLORS.white, fontSize: FONTS.sizes.md, fontWeight: '700' },
});