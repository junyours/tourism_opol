@extends('layouts.app')
@section('title', 'Map - Opol Tourism')

@push('styles')
<link href="{{ asset('css/mapbox/mapbox-gl.css') }}" rel="stylesheet">
<style>
    .main-content { height: 100vh; overflow: hidden; }
    .map-page-wrap { display: flex; flex-direction: column; height: 100vh; padding: 16px 16px 16px 0; overflow: hidden; }
    .map-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; flex-shrink: 0; }
    .map-wrapper { display: flex; gap: 0; flex: 1; min-height: 0; position: relative; border-radius: 12px; overflow: hidden; box-shadow: 0 2px 16px rgba(0,0,0,0.08); }

    /* ── Left list panel ── */
    .map-list { width: 280px; min-width: 280px; height: 100%; overflow: hidden; background: var(--bs-body-bg); border-right: 1px solid var(--bs-border-color); display: flex; flex-direction: column; transition: width 0.3s ease, min-width 0.3s ease, opacity 0.3s ease; position: relative; z-index: 10; flex-shrink: 0; }
    .map-list.collapsed { width: 0; min-width: 0; opacity: 0; overflow: hidden; }
    .map-list-inner { width: 280px; height: 100%; display: flex; flex-direction: column; overflow: hidden; }
    .map-list-scroll { flex: 1; overflow-y: auto; padding: 0 0 12px; }
    .collapse-arrow-left { position: absolute; left: 280px; top: 50%; transform: translateY(-50%); z-index: 200; background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); border-left: none; border-radius: 0 8px 8px 0; width: 20px; height: 52px; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: left 0.3s ease; box-shadow: 2px 0 6px rgba(0,0,0,0.07); }
    .collapse-arrow-left:hover { width: 24px; background: var(--bs-tertiary-bg); }
    .collapse-arrow-left i { font-size: 11px; color: #6c757d; transition: transform 0.3s ease; }
    .map-list.collapsed ~ .collapse-arrow-left { left: 0; }
    .map-list.collapsed ~ .collapse-arrow-left i { transform: rotate(180deg); }

    /* ── Map container ── */
    .map-container { flex: 1; position: relative; min-width: 0; height: 100%; }
    #map { width: 100%; height: 100%; }

    /* ── Right details panel ── */
    .details-panel { width: 0; min-width: 0; height: 100%; overflow: hidden; transition: width 0.3s ease, min-width 0.3s ease, opacity 0.3s ease; background: var(--bs-body-bg); border-left: 1px solid var(--bs-border-color); opacity: 0; position: relative; z-index: 10; flex-shrink: 0; }
    .details-panel.open { width: 290px; min-width: 290px; opacity: 1; }
    .details-panel-inner { width: 290px; height: 100%; overflow-y: auto; padding: 14px; }
    .collapse-arrow-right { position: absolute; right: 0; top: 50%; transform: translateY(-50%); z-index: 200; background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); border-right: none; border-radius: 8px 0 0 8px; width: 20px; height: 52px; display: none; align-items: center; justify-content: center; cursor: pointer; box-shadow: -2px 0 6px rgba(0,0,0,0.07); }
    .collapse-arrow-right.visible { display: flex; }
    .collapse-arrow-right i { font-size: 11px; color: #6c757d; transition: transform 0.3s ease; }
    .details-panel.open ~ .collapse-arrow-right { right: 290px; }

    /* ── Map overlays ── */
    .map-placeholder { position: absolute; inset: 0; display: none; flex-direction: column; align-items: center; justify-content: center; color: #aaa; background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%); z-index: 5; }
    .map-placeholder i { font-size: 72px; opacity: 0.3; }
    .floating-opol-btn { position: absolute; bottom: 20px; right: 20px; z-index: 100; background: rgba(255,255,255,0.95); backdrop-filter: blur(8px); border: 1px solid rgba(232,93,79,0.3); border-radius: 40px; padding: 8px 16px; font-size: 12px; font-weight: 500; color: #e85d4f; box-shadow: 0 2px 8px rgba(0,0,0,0.1); cursor: pointer; transition: all 0.2s ease; display: flex; align-items: center; gap: 8px; }
    .floating-opol-btn:hover { background: #e85d4f; color: white; transform: translateY(-2px); border-color: transparent; }
    .map-style-btn { position: absolute; top: 12px; right: 12px; z-index: 100; background: rgba(255,255,255,0.95); backdrop-filter: blur(8px); border: 1px solid rgba(0,0,0,0.1); border-radius: 8px; padding: 7px 12px; font-size: 12px; font-weight: 500; color: #333; box-shadow: 0 2px 8px rgba(0,0,0,0.1); cursor: pointer; transition: all 0.2s ease; display: flex; align-items: center; gap: 6px; }
    .map-style-btn:hover { background: white; box-shadow: 0 4px 12px rgba(0,0,0,0.15); }
    .opol-center-notification { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); z-index: 1000; pointer-events: none; opacity: 0; transition: opacity 0.3s ease; background: rgba(0,0,0,0.75); padding: 8px 16px; border-radius: 30px; }
    .opol-center-notification.show { opacity: 1; }
    .opol-center-notification .message { font-size: 13px; font-weight: 500; color: white; white-space: nowrap; }

    /* ── List items ── */
    .section-label { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; color: #aaa; padding: 10px 12px 5px; display: flex; align-items: center; gap: 6px; }
    .section-label .dot { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
    .pin-item { cursor: pointer; transition: all 0.15s; border-left: 3px solid transparent; padding: 8px 12px; display: flex; align-items: center; gap: 10px; margin: 2px 6px; border-radius: 8px; }
    .pin-item:hover { background: var(--bs-tertiary-bg); transform: translateX(2px); }
    .pin-item.active { background: var(--bs-tertiary-bg); border-left-color: currentColor; }
    .pin-item .item-icon { width: 36px; height: 36px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 14px; flex-shrink: 0; }
    .pin-item .item-thumb { width: 36px; height: 36px; border-radius: 8px; background-size: cover; background-position: center; background-color: var(--bs-tertiary-bg); flex-shrink: 0; border: 1px solid var(--bs-border-color); }
    .pin-item .item-info { flex: 1; min-width: 0; }
    .pin-item .item-name { font-size: 12px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .pin-item .item-sub { font-size: 11px; color: #aaa; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .pin-item .item-arrow { font-size: 10px; color: #ccc; }
    .empty-state { text-align: center; color: #ccc; padding: 14px; font-size: 12px; }

    /* ── Details panel ── */
    .details-panel .type-badge { font-size: 10px; padding: 3px 10px; border-radius: 20px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
    .route-option { border: 1px solid var(--bs-border-color); border-radius: 10px; padding: 9px 12px; cursor: pointer; transition: all 0.2s; margin-bottom: 7px; display: flex; align-items: center; gap: 10px; }
    .route-option:hover { background: var(--bs-tertiary-bg); border-color: #4a90e2; }
    .route-option .route-icon { width: 34px; height: 34px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 15px; flex-shrink: 0; }
    .route-info { background: #e8f5e9; border-radius: 10px; padding: 9px 12px; margin-bottom: 10px; display: flex; justify-content: space-between; }
    .route-info-item { text-align: center; flex: 1; }
    .route-info-item .label { font-size: 9px; color: #6b8c78; text-transform: uppercase; }
    .route-info-item .value { font-size: 12px; font-weight: 700; color: #2d6a4f; }
    .travel-mode-btn { flex: 1; transition: all 0.2s; font-size: 11px; padding: 5px 6px; }
    .travel-mode-btn.active { background: #e85d4f; border-color: #e85d4f; color: white; }
    .address-search-box { display: none; margin-top: 8px; }
    .address-search-box.show { display: block; }
    .pick-map-hint { display: none; margin-top: 8px; padding: 8px 12px; background: #fff3cd; border-radius: 8px; font-size: 12px; color: #856404; }
    .pick-map-hint.show { display: block; }
    .mapboxgl-popup-content { border-radius: 10px; padding: 12px; min-width: 180px; box-shadow: 0 4px 20px rgba(0,0,0,0.15); }

    /* ── Barangay dropdown ── */
    .barangay-dropdown-wrap { position: relative; }
    .barangay-dropdown-btn { display: flex; align-items: center; gap: 8px; background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); border-radius: 8px; padding: 6px 12px; font-size: 12px; font-weight: 600; cursor: pointer; transition: all 0.2s; white-space: nowrap; min-width: 170px; }
    .barangay-dropdown-btn:hover { border-color: #e85d4f; color: #e85d4f; }
    .barangay-dropdown-menu { position: absolute; top: calc(100% + 6px); left: 0; z-index: 1000; background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); border-radius: 10px; box-shadow: 0 8px 24px rgba(0,0,0,0.12); min-width: 210px; padding: 6px; display: none; max-height: 320px; overflow-y: auto; }
    .barangay-dropdown-menu.show { display: block; }
    .barangay-option { padding: 7px 10px; border-radius: 6px; font-size: 12px; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: background 0.15s; }
    .barangay-option:hover { background: var(--bs-tertiary-bg); }
    .barangay-option.active { background: rgba(232,93,79,0.1); color: #e85d4f; font-weight: 600; }
    .barangay-option .dot { width: 8px; height: 8px; border-radius: 50%; background: #e85d4f; flex-shrink: 0; opacity: 0; }
    .barangay-option.active .dot { opacity: 1; }

    /* ── Image-based circular map markers ── */
    .map-marker-wrap {
        width: 44px; height: 44px; border-radius: 50%;
        border: 3px solid white;
        box-shadow: 0 2px 8px rgba(0,0,0,0.3);
        cursor: pointer; overflow: hidden;
        display: flex; align-items: center; justify-content: center;
        flex-shrink: 0;
        transition: transform 0.15s;
    }
    .map-marker-wrap:hover { transform: scale(1.12); }
    .map-marker-wrap img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .map-marker-wrap .marker-icon { color: white; font-size: 16px; }
</style>
@endpush

@section('content')
<div class="d-flex" style="height:100vh;overflow:hidden;">
    @include('components.sidebar')

    <div class="main-content flex-grow-1 d-flex flex-column" style="overflow:hidden;min-width:0;">
        <div class="map-page-wrap">

            {{-- Header --}}
            <div class="map-header">
                <div>
                    <h2 class="fw-bold mb-0" style="font-size:1.4rem;">Map</h2>
                    <p class="text-muted mb-0 small">{{ $barangayName }} · Opol Tourism</p>
                </div>
                <div class="d-flex align-items-center gap-2">

                    {{-- Barangay Dropdown --}}
                    <div class="barangay-dropdown-wrap" id="barangayDropdownWrap">
                        <div class="barangay-dropdown-btn" onclick="toggleBarangayDropdown()">
                            <i class="bi bi-pin-map-fill text-danger"></i>
                            <span id="barangayDropdownLabel">{{ $barangayName }}</span>
                            <i class="bi bi-chevron-down ms-auto" style="font-size:10px;"></i>
                        </div>
                        <div class="barangay-dropdown-menu" id="barangayDropdownMenu">
                            <div class="barangay-option" onclick="selectBarangay(null, 'All Barangays')" id="optAll">
                                <span class="dot"></span>
                                <i class="bi bi-globe me-1"></i> All Barangays
                            </div>
                            <hr class="my-1">
                            @foreach($barangays as $b)
                            <div class="barangay-option {{ $b->id == $barangayId ? 'active' : '' }}"
                                 data-id="{{ $b->id }}" data-name="{{ $b->name }}"
                                 onclick="selectBarangay({{ $b->id }}, this.dataset.name)"
                                 id="opt{{ $b->id }}">
                                <span class="dot"></span>
                                {{ $b->name }}
                            </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="vr mx-1"></div>

                    <button class="btn btn-sm btn-danger  filter-btn" onclick="toggleFilter('spots')"    id="filterSpots">
                        <i class="bi bi-geo-alt-fill me-1"></i>Attractions
                    </button>
                    <button class="btn btn-sm btn-primary filter-btn" onclick="toggleFilter('services')" id="filterServices">
                        <i class="bi bi-wrench me-1"></i>Services
                    </button>
                    <button class="btn btn-sm btn-success filter-btn" onclick="toggleFilter('products')" id="filterProducts">
                        <i class="bi bi-bag me-1"></i>Products
                    </button>
                </div>
            </div>

            <div class="map-wrapper" id="mapWrapper">

                {{-- LEFT: List Panel --}}
                <div class="map-list" id="mapList">
                    <div class="map-list-inner">
                        <div class="p-3 pb-2" style="flex-shrink:0;">
                            <input type="text" id="searchInput" class="form-control form-control-sm" placeholder="Search...">
                        </div>
                        <div class="map-list-scroll" id="listContainer"></div>
                    </div>
                </div>

                <div class="collapse-arrow-left" onclick="toggleLeftSidebar()">
                    <i class="bi bi-chevron-left"></i>
                </div>

                {{-- CENTER: Map --}}
                <div class="map-container">
                    <div id="map">
                        <div class="map-placeholder" id="mapPlaceholder">
                            <i class="bi bi-map"></i>
                            <h5 class="mt-3 fw-bold" style="color:#ccc;">Map Not Available</h5>
                            <p class="small text-center px-4 mb-3" style="color:#bbb;">Add your Mapbox token to enable the map</p>
                            <code style="background:#e9ecef;padding:6px 12px;border-radius:6px;font-size:12px;color:#666;">MAPBOX_TOKEN=your_token</code>
                        </div>
                        <button class="map-style-btn" onclick="toggleMapStyle()" id="mapStyleBtn">
                            <i class="bi bi-satellite"></i> Satellite
                        </button>
                        <div id="opolCenterNotification" class="opol-center-notification">
                            <div class="message">Centering map...</div>
                        </div>
                        <button class="floating-opol-btn" onclick="centerToOpol()">
                            <i class="bi bi-house-heart-fill"></i><span>Return to Opol</span>
                        </button>
                        <button class="floating-opol-btn" style="right:190px;" onclick="fitAllPins()" title="Zoom out to show every pin">
                            <i class="bi bi-arrows-fullscreen"></i><span>Show all pins</span>
                        </button>
                    </div>
                </div>

                <div class="collapse-arrow-right" onclick="toggleRightPanel()" id="collapseArrowRight">
                    <i class="bi bi-chevron-right"></i>
                </div>

                {{-- RIGHT: Details Panel --}}
                <div class="details-panel" id="detailsPanel">
                    <div class="details-panel-inner">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <span id="detailTypeBadge" class="type-badge"></span>
                            <button class="btn btn-sm btn-outline-secondary" onclick="closeDetails()">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                        <div id="detailImage" class="mb-3" style="display:none;">
                            <img id="detailImg" src="" alt="" class="w-100 rounded" style="height:130px;object-fit:cover;">
                        </div>
                        <h5 class="fw-bold mb-1" id="detailName" style="font-size:1rem;"></h5>
                        <p class="text-muted small mb-2" id="detailDescription"></p>
                        <div id="detailMeta" class="mb-2"></div>

                        <div class="mb-2">
                            <label class="fw-semibold small mb-1 d-block">
                                <i class="bi bi-car-front me-1"></i>Travel Mode
                            </label>
                            <div class="d-flex gap-1">
                                <button class="btn btn-sm btn-outline-primary travel-mode-btn active" onclick="setTravelMode('driving')" id="modeDriving">
                                    <i class="bi bi-car-front"></i> Drive
                                </button>
                                <button class="btn btn-sm btn-outline-success travel-mode-btn" onclick="setTravelMode('walking')" id="modeWalking">
                                    <i class="bi bi-person-walking"></i> Walk
                                </button>
                                <button class="btn btn-sm btn-outline-warning travel-mode-btn" onclick="setTravelMode('cycling')" id="modeCycling">
                                    <i class="bi bi-bicycle"></i> Cycle
                                </button>
                            </div>
                        </div>

                        <div id="routeInfo" style="display:none;">
                            <hr class="my-2">
                            <div class="route-info">
                                <div class="route-info-item">
                                    <div class="label">Mode</div>
                                    <div class="value" id="routeModeDisplay">🚗</div>
                                </div>
                                <div class="route-info-item">
                                    <div class="label">Distance</div>
                                    <div class="value" id="routeDistance">-</div>
                                </div>
                                <div class="route-info-item">
                                    <div class="label">Time</div>
                                    <div class="value" id="routeTime">-</div>
                                </div>
                            </div>
                        </div>

                        <hr class="my-2">
                        <p class="fw-semibold small mb-2">
                            <i class="bi bi-signpost-2 me-1"></i>Get Directions
                        </p>
                        <div class="route-option" onclick="routeFromMyLocation()">
                            <div class="route-icon bg-primary bg-opacity-10 text-primary"><i class="bi bi-crosshair"></i></div>
                            <div>
                                <div class="fw-semibold small">From My Location</div>
                                <div class="text-muted" style="font-size:11px;">Use GPS to get directions</div>
                            </div>
                        </div>
                        <div class="route-option" onclick="toggleAddressSearch()">
                            <div class="route-icon bg-warning bg-opacity-10 text-warning"><i class="bi bi-search"></i></div>
                            <div>
                                <div class="fw-semibold small">Type an Address</div>
                                <div class="text-muted" style="font-size:11px;">Search for a starting point</div>
                            </div>
                        </div>
                        <div class="address-search-box" id="addressSearchBox">
                            <input type="text" id="addressInput" class="form-control form-control-sm mb-2" placeholder="e.g. Opol Public Market">
                            <button class="btn btn-sm btn-warning w-100" onclick="routeFromAddress()">
                                <i class="bi bi-arrow-right me-1"></i>Get Route
                            </button>
                        </div>
                        <div class="route-option" onclick="togglePickOnMap()">
                            <div class="route-icon bg-success bg-opacity-10 text-success"><i class="bi bi-pin-map"></i></div>
                            <div>
                                <div class="fw-semibold small">Pick on Map</div>
                                <div class="text-muted" style="font-size:11px;">Click anywhere on the map</div>
                            </div>
                        </div>
                        <div class="pick-map-hint" id="pickMapHint">
                            <i class="bi bi-cursor me-1"></i>Click anywhere on the map to set your start point
                        </div>
                        <button class="btn btn-sm btn-outline-danger w-100 mt-2" onclick="clearRoute()" id="clearRouteBtn" style="display:none;">
                            <i class="bi bi-x-circle me-1"></i>Clear Route
                        </button>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/mapbox/mapbox-gl.js') }}"></script>
<script>
const MAPBOX_TOKEN   = '{{ $mapboxToken ?? '' }}';
const IS_TOKEN_SET   = MAPBOX_TOKEN && MAPBOX_TOKEN.startsWith('pk.');
const OPOL_CENTER    = [124.5975, 8.5080];
const OPOL_ZOOM      = 12;
const MY_BARANGAY_ID = {{ $barangayId ?? 'null' }};

// Escapes text before it goes into innerHTML (names with < > & ' " were breaking the list).
const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
// List clicks look the item up by id instead of embedding its whole JSON in an onclick
// attribute (which broke on apostrophes and bloated the page).
const TYPE_KEY = { spot: 'spots', service: 'services', product: 'products' };

const allSpots    = @json($spots);
const allServices = @json($services);
const allProducts = @json($products);

let map, startMarker;
let markers           = { spots: [], services: [], products: [] };
let filters           = { spots: true, services: true, products: true };
let selectedItem      = null;
let pickingOnMap      = false;
let currentTravelMode = 'driving';
let isSatellite       = false;
let activeBarangayId  = MY_BARANGAY_ID;

// ── Smooth camera moves ───────────────────────────────────────────────────────
// Every camera move (select a place, centre on Opol, show all pins, frame a route) uses the
// same slow, eased glide, and always plays even when the computer has animations turned down.
const CAM_MS = { select: 2400, opol: 2400, all: 2200, route: 2400 };
const camEase = t => t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;   // slow start, slow stop
function glideTo(opts, ms) {
    if (!map) return;
    map.stop();                                   // interrupt a move in progress cleanly
    map.flyTo({ curve: 1.25, speed: 0.6, easing: camEase, essential: true, duration: ms, ...opts });
}
function glideToBounds(bounds, opts, ms) {
    if (!map) return;
    map.stop();
    map.fitBounds(bounds, { easing: camEase, essential: true, duration: ms, ...opts });
}

// ── Barangay dropdown ─────────────────────────────────────────────────────────
function toggleBarangayDropdown() {
    document.getElementById('barangayDropdownMenu').classList.toggle('show');
}
document.addEventListener('click', function(e) {
    if (!document.getElementById('barangayDropdownWrap').contains(e.target)) {
        document.getElementById('barangayDropdownMenu').classList.remove('show');
    }
});

function selectBarangay(id, name) {
    activeBarangayId = id;
    document.getElementById('barangayDropdownLabel').textContent = name;
    document.querySelectorAll('.barangay-option').forEach(el => el.classList.remove('active'));
    const target = id === null
        ? document.getElementById('optAll')
        : document.getElementById('opt' + id);
    if (target) target.classList.add('active');
    document.getElementById('barangayDropdownMenu').classList.remove('show');
    renderList();
    if (IS_TOKEN_SET) addMarkers();
    closeDetails();
}

// ── Filtered data ─────────────────────────────────────────────────────────────
function getFiltered() {
    if (activeBarangayId === null) {
        return { spots: allSpots, services: allServices, products: allProducts };
    }
    return {
        spots:    allSpots.filter(s    => s.barangay_id == activeBarangayId),
        services: allServices.filter(s => s.barangay_id == activeBarangayId),
        products: allProducts.filter(p => p.barangay_id == activeBarangayId),
    };
}

// ── Render list panel ─────────────────────────────────────────────────────────
function renderList() {
    const { spots, services, products } = getFiltered();
    const container = document.getElementById('listContainer');

    const makeItem = (item, type, icon, color) => `
        <div class="pin-item" data-type="${type}" data-id="${esc(item.id)}">
            ${item.image_url
                ? `<div class="item-thumb" style="background-image:url('${esc(item.image_url)}');"></div>`
                : `<div class="item-icon" style="background:${color}20;color:${color};"><i class="bi bi-${icon}"></i></div>`
            }
            <div class="item-info">
                <div class="item-name">${esc(item.name)}</div>
                <div class="item-sub">${esc(item.barangay || '')}${(!item.latitude || !item.longitude) ? ' <span style="color:#e74c3c;font-weight:600;">· No location</span>' : ''}</div>
            </div>
            <i class="bi bi-chevron-right item-arrow"></i>
        </div>`;

    const makeSection = (title, dot, badgeClass, items, type, icon, color, listId) => `
        <div id="${listId}">
            <div class="section-label">
                <span class="dot" style="background:${dot};"></span>
                ${title}
                <span class="badge ${badgeClass} ms-auto" title="${items.filter(i => i.latitude && i.longitude).length} on the map">${items.filter(i => i.latitude && i.longitude).length}${items.some(i => !i.latitude || !i.longitude) ? ' / ' + items.length : ''}</span>
            </div>
            ${items.length
                ? items.map(i => makeItem(i, type, icon, color)).join('')
                : `<div class="empty-state"><i class="bi bi-${icon} mb-1 d-block"></i>No ${title.toLowerCase()} found.</div>`
            }
        </div>`;

    container.innerHTML =
        makeSection('Tourist Attractions', '#e74c3c', 'bg-danger',  spots,    'spot',    'geo-alt-fill', '#e74c3c', 'spotsList') +
        '<div class="mx-3"><hr class="my-1"></div>' +
        makeSection('Services',      '#3498db', 'bg-primary', services, 'service', 'wrench',       '#3498db', 'servicesList') +
        '<div class="mx-3"><hr class="my-1"></div>' +
        makeSection('Products',      '#2ecc71', 'bg-success', products, 'product', 'bag',          '#2ecc71', 'productsList');

    ['spots', 'services', 'products'].forEach(type => {
        const list = document.getElementById(type + 'List');
        if (list) list.style.display = filters[type] ? 'block' : 'none';
    });
}

// One delegated listener for every list row.
document.getElementById('listContainer').addEventListener('click', function (e) {
    const row = e.target.closest('.pin-item');
    if (!row) return;
    const type = row.dataset.type;
    const item = (getFiltered()[TYPE_KEY[type]] || []).find(i => String(i.id) === row.dataset.id);
    if (item) selectItem(item, type);
});

// ── Map init ──────────────────────────────────────────────────────────────────
if (!IS_TOKEN_SET) {
    document.getElementById('mapPlaceholder').style.display = 'flex';
} else {
    mapboxgl.accessToken = MAPBOX_TOKEN;
    map = new mapboxgl.Map({
        container: 'map',
        style:     'mapbox://styles/mapbox/streets-v12',
        center:    OPOL_CENTER,
        zoom:      OPOL_ZOOM
    });
    map.addControl(new mapboxgl.NavigationControl(), 'top-left');
    map.addControl(new mapboxgl.ScaleControl(), 'bottom-left');
    map.on('load', addMarkers);
    map.on('click', function(e) {
        if (!pickingOnMap) return;
        setStartMarker(e.lngLat.lng, e.lngLat.lat);
        pickingOnMap = false;
        document.getElementById('pickMapHint').classList.remove('show');
        map.getCanvas().style.cursor = '';
        if (selectedItem) drawRoute(e.lngLat.lng, e.lngLat.lat);
    });
}

// ── Create marker element (image-based circular, with icon fallback) ───────────
function createMarkerEl(color, icon, imageUrl) {
    const el = document.createElement('div');
    el.className = 'map-marker-wrap';
    el.style.borderColor = color;
    el.style.background  = color;

    if (imageUrl) {
        const img = document.createElement('img');
        img.src = imageUrl;
        img.alt = '';
        img.loading = 'lazy';
        img.decoding = 'async';
        img.onerror = function() {
            // If image fails to load, fall back to icon
            this.remove();
            const i = document.createElement('i');
            i.className = `bi bi-${icon} marker-icon`;
            el.appendChild(i);
        };
        el.appendChild(img);
    } else {
        const i = document.createElement('i');
        i.className = `bi bi-${icon} marker-icon`;
        el.appendChild(i);
    }

    return el;
}

// ── Add markers to map ────────────────────────────────────────────────────────
function addMarkers() {
    Object.values(markers).forEach(arr => arr.forEach(m => m.remove()));
    markers = { spots: [], services: [], products: [] };
    const { spots, services, products } = getFiltered();

    spots.forEach(item => {
        if (!item.latitude || !item.longitude) return;
        const el = createMarkerEl('#e74c3c', 'geo-alt-fill', item.image_url);
        const m  = new mapboxgl.Marker(el).setLngLat([item.longitude, item.latitude]).addTo(map);
        el.addEventListener('click', () => selectItem(item, 'spot'));
        markers.spots.push(m);
    });

    services.forEach(item => {
        if (!item.latitude || !item.longitude) return;
        const el = createMarkerEl('#3498db', 'wrench', item.image_url);
        const m  = new mapboxgl.Marker(el).setLngLat([item.longitude, item.latitude]).addTo(map);
        el.addEventListener('click', () => selectItem(item, 'service'));
        markers.services.push(m);
    });

    products.forEach(item => {
        if (!item.latitude || !item.longitude) return;
        const el = createMarkerEl('#2ecc71', 'bag', item.image_url);
        const m  = new mapboxgl.Marker(el).setLngLat([item.longitude, item.latitude]).addTo(map);
        el.addEventListener('click', () => selectItem(item, 'product'));
        markers.products.push(m);
    });

    ['spots', 'services', 'products'].forEach(type => {
        markers[type].forEach(m => m.getElement().style.display = filters[type] ? 'flex' : 'none');
    });
}

// ── Select item ───────────────────────────────────────────────────────────────
function selectItem(item, type) {
    selectedItem = { ...item, type };
    document.querySelectorAll('.pin-item').forEach(el => el.classList.remove('active'));

    const colors = { spot: '#e74c3c', service: '#3498db', product: '#2ecc71' };
    const labels = { spot: 'Tourist Spot', service: 'Service', product: 'Product' };
    const badge  = document.getElementById('detailTypeBadge');
    badge.textContent      = labels[type];
    badge.style.background = colors[type] + '20';
    badge.style.color      = colors[type];

    document.getElementById('detailImage').style.display = item.image_url ? 'block' : 'none';
    if (item.image_url) document.getElementById('detailImg').src = item.image_url;

    document.getElementById('detailName').textContent        = item.name || '';
    document.getElementById('detailDescription').textContent = item.description || 'No description available.';

    let meta = '';
    if (item.barangay)      meta += `<div class="small mb-1"><i class="bi bi-geo-alt me-2 text-muted"></i>${esc(item.barangay)}</div>`;
    if (item.contact_phone) meta += `<div class="small mb-1"><i class="bi bi-telephone me-2 text-muted"></i>${esc(item.contact_phone)}</div>`;
    if (item.contact_email) meta += `<div class="small mb-1"><i class="bi bi-envelope me-2 text-muted"></i>${esc(item.contact_email)}</div>`;
    // Transportation is priced by base fare + per km, not a single price.
    if (item.base_fare != null || item.price_per_km != null) {
        const parts = [];
        if (parseFloat(item.base_fare) > 0)    parts.push('₱' + parseFloat(item.base_fare).toLocaleString() + ' base');
        if (parseFloat(item.price_per_km) > 0) parts.push('₱' + parseFloat(item.price_per_km).toLocaleString() + '/km');
        if (parts.length) meta += `<div class="small mb-1"><i class="bi bi-tag me-2 text-success"></i>${parts.join(' + ')}</div>`;
    }
    if (item.price)         meta += `<div class="small mb-1"><i class="bi bi-tag me-2 text-success"></i>₱${parseFloat(item.price).toLocaleString()}</div>`;
    if (item.entrance_fee)  meta += `<div class="small mb-1"><i class="bi bi-ticket me-2 text-warning"></i>₱${parseFloat(item.entrance_fee).toLocaleString()} entrance</div>`;
    if (item.price_min)     meta += `<div class="small mb-1"><i class="bi bi-tag me-2 text-success"></i>₱${parseFloat(item.price_min).toLocaleString()} – ₱${parseFloat(item.price_max||0).toLocaleString()}</div>`;
    document.getElementById('detailMeta').innerHTML = meta;

    hideRouteInfo();

    const panel = document.getElementById('detailsPanel');
    const arrow = document.getElementById('collapseArrowRight');
    const panelWasOpen = panel.classList.contains('open');
    panel.classList.add('open');
    arrow.classList.add('visible');

    if (IS_TOKEN_SET && item.latitude && item.longitude) {
        // The details panel slides open over 0.3 s and shrinks the map. Resize once that is
        // done, then glide, so the camera doesn't jump while the map is changing size.
        const go = () => { map.resize(); glideTo({ center: [item.longitude, item.latitude], zoom: 15 }, CAM_MS.select); };
        if (panelWasOpen) go(); else setTimeout(go, 330);
    }

    document.getElementById('addressSearchBox').classList.remove('show');
    document.getElementById('pickMapHint').classList.remove('show');
    document.getElementById('clearRouteBtn').style.display = 'none';
    pickingOnMap = false;
}

function closeDetails() {
    document.getElementById('detailsPanel').classList.remove('open');
    document.getElementById('collapseArrowRight').classList.remove('visible');
    selectedItem = null;
    clearRoute();
    setTimeout(() => map && map.resize(), 320);
}

// ── Sidebar toggles ───────────────────────────────────────────────────────────
function toggleLeftSidebar() {
    document.getElementById('mapList').classList.toggle('collapsed');
    setTimeout(() => { if (map) map.resize(); }, 320);
}
function toggleRightPanel() {
    document.getElementById('detailsPanel').classList.toggle('open');
    setTimeout(() => { if (map) map.resize(); }, 320);
}

// ── Map style ─────────────────────────────────────────────────────────────────
function toggleMapStyle() {
    if (!map) return;
    const btn = document.getElementById('mapStyleBtn');
    isSatellite = !isSatellite;
    map.setStyle(isSatellite ? 'mapbox://styles/mapbox/satellite-v9' : 'mapbox://styles/mapbox/streets-v12');
    btn.innerHTML = isSatellite ? '<i class="bi bi-map"></i> Streets' : '<i class="bi bi-satellite"></i> Satellite';
    map.once('style.load', () => {
        addMarkers();
        if (startMarker && selectedItem && selectedItem.latitude && selectedItem.longitude) {
            const ll = startMarker.getLngLat();
            currentRoute = null;                      // the style change wiped the line
            drawRoute(ll.lng, ll.lat, false);         // restore it instantly
        }
    });
}

// Zoom out just enough to show every pin that is currently shown — a pin far from the
// rest (e.g. 20 km away) is otherwise off-screen and looks "missing".
function fitAllPins() {
    if (!map) return;
    const b = new mapboxgl.LngLatBounds();
    let n = 0;
    ['spots', 'services', 'products'].forEach(t => {
        if (!filters[t]) return;
        markers[t].forEach(m => { b.extend(m.getLngLat()); n++; });
    });
    if (n > 0) glideToBounds(b, { padding: 70, maxZoom: 16 }, CAM_MS.all);
}

function centerToOpol() {
    if (!map) return;
    const n = document.getElementById('opolCenterNotification');
    n.classList.add('show');
    glideTo({ center: OPOL_CENTER, zoom: OPOL_ZOOM, bearing: 0, pitch: 0 }, CAM_MS.opol);
    setTimeout(() => n.classList.remove('show'), CAM_MS.opol);
}

// ── Routing helpers ───────────────────────────────────────────────────────────
function formatTravelTime(s) {
    if (s >= 3600) {
        const h = Math.floor(s / 3600);
        const m = Math.floor((s % 3600) / 60);
        return m > 0 ? `${h}h ${m}m` : `${h}h`;
    }
    return `${Math.ceil(s / 60)} min`;
}
function formatDistance(m) {
    return m >= 1000 ? `${(m / 1000).toFixed(1)} km` : `${Math.round(m)} m`;
}

function showRouteInfo(distance, duration, mode) {
    const names = { driving: '🚗', walking: '🚶', cycling: '🚲' };
    document.getElementById('routeDistance').textContent  = formatDistance(distance);
    document.getElementById('routeTime').textContent      = formatTravelTime(duration);
    document.getElementById('routeModeDisplay').innerHTML = names[mode] || '🚗';
    document.getElementById('routeInfo').style.display    = 'block';
}
function hideRouteInfo() {
    document.getElementById('routeInfo').style.display = 'none';
}

function setTravelMode(mode) {
    currentTravelMode = mode;
    document.querySelectorAll('.travel-mode-btn').forEach(b => b.classList.remove('active'));
    document.getElementById('mode' + mode.charAt(0).toUpperCase() + mode.slice(1)).classList.add('active');
    if (startMarker && selectedItem) drawRoute(startMarker.getLngLat().lng, startMarker.getLngLat().lat);
}

function routeFromMyLocation() {
    if (!IS_TOKEN_SET)          { alert('Mapbox token required.'); return; }
    if (!navigator.geolocation) { alert('Geolocation not supported.'); return; }
    navigator.geolocation.getCurrentPosition(
        pos => {
            setStartMarker(pos.coords.longitude, pos.coords.latitude, true);
            if (selectedItem) drawRoute(pos.coords.longitude, pos.coords.latitude);
        },
        () => alert('Unable to get your location.')
    );
}

function toggleAddressSearch() {
    document.getElementById('addressSearchBox').classList.toggle('show');
    document.getElementById('pickMapHint').classList.remove('show');
    pickingOnMap = false;
    if (map) map.getCanvas().style.cursor = '';
}

function routeFromAddress() {
    const query = document.getElementById('addressInput').value.trim();
    if (!query) { alert('Please enter an address.'); return; }
    fetch(`https://api.mapbox.com/geocoding/v5/mapbox.places/${encodeURIComponent(query)}.json?access_token=${MAPBOX_TOKEN}&country=PH`)
        .then(r => r.json())
        .then(data => {
            if (!data.features?.length) { alert('Address not found.'); return; }
            const [lng, lat] = data.features[0].center;
            setStartMarker(lng, lat);
            if (selectedItem) drawRoute(lng, lat);
            document.getElementById('addressSearchBox').classList.remove('show');
        });
}

function togglePickOnMap() {
    pickingOnMap = !pickingOnMap;
    document.getElementById('pickMapHint').classList.toggle('show', pickingOnMap);
    document.getElementById('addressSearchBox').classList.remove('show');
    if (map) map.getCanvas().style.cursor = pickingOnMap ? 'crosshair' : '';
}

function setStartMarker(lng, lat, isGps = false) {
    if (startMarker) startMarker.remove();
    const el = document.createElement('div');
    el.style.cssText = `width:20px;height:20px;background:${isGps ? '#4a90e2' : '#f39c12'};border-radius:50%;border:3px solid white;box-shadow:0 0 0 4px ${isGps ? 'rgba(74,144,226,0.3)' : 'rgba(243,156,18,0.3)'};`;
    startMarker = new mapboxgl.Marker(el)
        .setLngLat([lng, lat])
        .setPopup(new mapboxgl.Popup().setHTML(`<b>${isGps ? 'Your Location' : 'Start Point'}</b>`))
        .addTo(map);
}

// ── Route drawing ─────────────────────────────────────────────────────────────
//  • A new route draws in along its length (GPU line-gradient, so it stays smooth).
//  • The line it replaces fades out at the same time.
//  • Clearing fades the line out. The camera glides along the whole time.
const ROUTE_COLORS    = { driving: '#4a90e2', walking: '#2ecc71', cycling: '#f39c12' };
const ROUTE_REVEAL_MS = 2400;  // new line draws in
const ROUTE_FADE_MS   = 1200;  // old line fades out
let routeReq     = 0;          // bumped on every new/cleared route so stale responses are ignored
let routeAnimId  = 0;          // bumped to stop a reveal in progress
let routeSeq     = 0;
let currentRoute = null;       // { id } of the line that is on the map now

const lineOf = coords => ({ type: 'Feature', geometry: { type: 'LineString', coordinates: coords }, properties: {} });
function hexToRgba(hex, a) {
    const n = parseInt(hex.slice(1), 16);
    return `rgba(${(n >> 16) & 255},${(n >> 8) & 255},${n & 255},${a})`;
}
// Colour the first p (0..1) of the line, leave the rest invisible.
function routeGradient(color, p) {
    if (p >= 0.999) return ['interpolate', ['linear'], ['line-progress'], 0, color, 1, color];
    const q = Math.max(p, 0.001);
    return ['interpolate', ['linear'], ['line-progress'],
        0, color, q, color, Math.min(q + 0.0005, 0.9995), hexToRgba(color, 0), 1, hexToRgba(color, 0)];
}
function fadeOutRoute(r) {
    if (!r || !map) return;
    if (map.getLayer(r.id)) map.setPaintProperty(r.id, 'line-opacity', 0);
    setTimeout(() => {
        if (map.getLayer(r.id))  map.removeLayer(r.id);
        if (map.getSource(r.id)) map.removeSource(r.id);
    }, ROUTE_FADE_MS + 80);
}
function revealRoute(r, color, animate) {
    const id = ++routeAnimId;
    if (!animate) {
        map.setPaintProperty(r.id, 'line-gradient', routeGradient(color, 1));
        return;
    }
    const t0 = performance.now();
    (function frame(now) {
        if (id !== routeAnimId || !map.getLayer(r.id)) return;      // cancelled by a newer route / clear
        const t = Math.min((now - t0) / ROUTE_REVEAL_MS, 1);
        map.setPaintProperty(r.id, 'line-gradient', routeGradient(color, camEase(t)));
        if (t < 1) requestAnimationFrame(frame);
    })(t0);
}

function drawRoute(startLng, startLat, animate = true) {
    if (!selectedItem?.latitude || !selectedItem?.longitude) {
        alert('This item has no location set.'); return;
    }
    const mode = currentTravelMode;
    const req  = ++routeReq;
    // overview=full returns every bend of the road (the default is a simplified, angular line).
    fetch(`https://api.mapbox.com/directions/v5/mapbox/${mode}/${startLng},${startLat};${selectedItem.longitude},${selectedItem.latitude}?geometries=geojson&overview=full&access_token=${MAPBOX_TOKEN}`)
        .then(r => r.json())
        .then(data => {
            if (req !== routeReq) return;                      // a newer request (or Clear) won
            if (!data.routes?.length) { alert(`No route found for ${mode}.`); return; }
            const route  = data.routes[0];
            const coords = route.geometry.coordinates;
            const color  = ROUTE_COLORS[mode] || '#4a90e2';
            showRouteInfo(route.distance, route.duration, mode);

            // Old line fades away while the new one draws in.
            if (currentRoute) fadeOutRoute(currentRoute);

            const id = 'route-' + (++routeSeq);
            map.addSource(id, { type: 'geojson', lineMetrics: true, data: lineOf(coords) });
            map.addLayer({
                id, type: 'line', source: id,
                layout: { 'line-join': 'round', 'line-cap': 'round' },
                paint: {
                    'line-color': color,
                    'line-width': 5,
                    'line-opacity': 0.85,
                    'line-opacity-transition': { duration: ROUTE_FADE_MS },
                    'line-gradient': routeGradient(color, animate ? 0 : 1),
                }
            });
            currentRoute = { id };
            revealRoute(currentRoute, color, animate);

            // Camera glides to frame the whole route while the line draws.
            const routeBounds = coords.reduce((b, c) => b.extend(c), new mapboxgl.LngLatBounds(coords[0], coords[0]));
            if (animate) glideToBounds(routeBounds, { padding: 80, maxZoom: 17 }, CAM_MS.route);
            else         map.fitBounds(routeBounds, { padding: 80, maxZoom: 17, duration: 0 });
            document.getElementById('clearRouteBtn').style.display = 'block';
        })
        .catch(() => {});
}

function clearRoute() {
    routeReq++;          // ignore any route response still on its way
    routeAnimId++;       // stop a reveal in progress
    if (currentRoute) { fadeOutRoute(currentRoute); currentRoute = null; }
    if (startMarker) { startMarker.remove(); startMarker = null; }
    document.getElementById('clearRouteBtn').style.display = 'none';
    hideRouteInfo();
    pickingOnMap = false;
    if (map) map.getCanvas().style.cursor = '';
}

// ── Filter ────────────────────────────────────────────────────────────────────
function toggleFilter(type) {
    filters[type] = !filters[type];
    document.getElementById('filter' + type.charAt(0).toUpperCase() + type.slice(1)).style.opacity = filters[type] ? '1' : '0.4';
    markers[type].forEach(m => m.getElement().style.display = filters[type] ? 'flex' : 'none');
    const list = document.getElementById(type + 'List');
    if (list) list.style.display = filters[type] ? 'block' : 'none';
}

// ── Search ────────────────────────────────────────────────────────────────────
let searchTimer = null;
document.getElementById('searchInput').addEventListener('input', function() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        const q = this.value.toLowerCase();
        document.querySelectorAll('.pin-item').forEach(el => {
            el.style.display = (el.querySelector('.item-name')?.textContent.toLowerCase() || '').includes(q) ? 'flex' : 'none';
        });
    }, 120);
});

// ── Init ──────────────────────────────────────────────────────────────────────
renderList();
</script>
@endpush