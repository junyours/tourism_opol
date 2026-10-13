@extends('layouts.app')
@section('title', 'Map - Opol Tourism')
@push('styles')
<link href="{{ asset('css/mapbox/mapbox-gl.css') }}" rel="stylesheet">
<style>
    .main-content { height: 100vh; overflow: hidden; }
    .map-page-wrap { display: flex; flex-direction: column; height: 100vh; padding: 16px 16px 16px 0; overflow: hidden; position: relative; }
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
    .details-panel.open { width: 260px; min-width: 260px; opacity: 1; }
    .details-panel-inner { width: 260px; height: 100%; overflow-y: auto; overflow-x: hidden; padding: 12px 10px; display: flex; flex-direction: column; }
    .collapse-arrow-right { position: absolute; right: 0; top: 50%; transform: translateY(-50%); z-index: 200; background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); border-right: none; border-radius: 8px 0 0 8px; width: 20px; height: 52px; display: none; align-items: center; justify-content: center; cursor: pointer; box-shadow: -2px 0 6px rgba(0,0,0,0.07); }
    .collapse-arrow-right.visible { display: flex; }
    .collapse-arrow-right i { font-size: 11px; color: #6c757d; }
    .details-panel.open ~ .collapse-arrow-right { right: 260px; }

    /* ── Map overlays ── */
    .map-placeholder { position: absolute; inset: 0; display: none; flex-direction: column; align-items: center; justify-content: center; color: #aaa; background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%); z-index: 5; }
    .map-placeholder i { font-size: 72px; opacity: 0.3; }
    .opol-center-notification { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); z-index: 1000; pointer-events: none; opacity: 0; transition: opacity 0.3s ease; background: rgba(0,0,0,0.75); padding: 8px 16px; border-radius: 30px; }
    .opol-center-notification.show { opacity: 1; }
    .opol-center-notification .message { font-size: 13px; font-weight: 500; color: white; white-space: nowrap; }

    /* ── Map control group ── */
    .map-ctrl-group {
        position: absolute;
        bottom: 32px;
        left: 50%;
        transform: translateX(-50%);
        z-index: 999;
        background: #ffffff;
        border: 1.5px solid rgba(0,0,0,0.22);
        border-radius: 10px;
        box-shadow: 0 3px 14px rgba(0,0,0,0.25);
        display: flex;
        flex-direction: row;
        overflow: hidden;
    }
    .map-ctrl-btn {
        width: 40px; height: 40px; border: none; background: #ffffff;
        display: flex; align-items: center; justify-content: center;
        cursor: pointer; font-size: 17px; color: #1a1a1a;
        transition: background 0.15s, color 0.15s; padding: 0;
    }
    .map-ctrl-btn:hover { background: #f0f0f0; color: #e85d4f; }
    .map-ctrl-btn.active { color: #4a90e2; background: #eef4fd; }
    .map-ctrl-divider { width: 1px; height: 24px; align-self: center; background: rgba(0,0,0,0.1); margin: 0; }

    /* ── Route info floating pill ── */
    .route-float-bar {
        position: absolute; bottom: 60px; left: 50%;
        transform: translateX(-50%) translateY(16px);
        z-index: 200; background: rgba(255,255,255,0.97);
        backdrop-filter: blur(14px); border-radius: 40px;
        padding: 10px 18px; box-shadow: 0 6px 24px rgba(0,0,0,0.16);
        display: flex; align-items: center; gap: 14px;
        opacity: 0; pointer-events: none;
        transition: opacity .5s ease, transform .7s cubic-bezier(.22,1,.36,1);
        white-space: nowrap; border: 1px solid rgba(0,0,0,0.06);
    }
    .route-float-bar.show { opacity: 1; pointer-events: auto; transform: translateX(-50%) translateY(0); }
    .route-float-bar .rmode  { font-size: 20px; line-height: 1; }
    .route-float-bar .ritem  { display: flex; flex-direction: column; align-items: center; gap: 1px; }
    .route-float-bar .rlabel { font-size: 9px; text-transform: uppercase; letter-spacing: 0.7px; color: #999; font-weight: 600; }
    .route-float-bar .rvalue { font-size: 14px; font-weight: 800; color: #1a1a1a; }
    .route-float-bar .rdivider { width: 1px; height: 28px; background: #e0e0e0; flex-shrink: 0; }
    .route-float-bar .rclose { width: 28px; height: 28px; border-radius: 50%; background: #f0f0f0; border: none; display: flex; align-items: center; justify-content: center; cursor: pointer; font-size: 13px; color: #555; transition: all 0.2s; flex-shrink: 0; padding: 0; }
    .route-float-bar .rclose:hover { background: #e85d4f; color: white; }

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
    .pin-item .item-sub  { font-size: 11px; color: #aaa; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .pin-item .item-arrow { font-size: 10px; color: #ccc; }
    .empty-state { text-align: center; color: #ccc; padding: 14px; font-size: 12px; }

    /* ── Details panel ── */
    .details-panel .type-badge { font-size: 10px; padding: 3px 10px; border-radius: 20px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
    #detailMeta .small { font-size: 11px; }

    /* ── Travel mode ── */
    .travel-modes-row { display: flex; gap: 5px; width: 100%; }
    .travel-mode-btn { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px; padding: 7px 2px; border-radius: 10px; border: 1.5px solid var(--bs-border-color); background: var(--bs-body-bg); cursor: pointer; transition: all 0.18s; font-size: 10px; font-weight: 600; color: #888; line-height: 1; }
    .travel-mode-btn i { font-size: 17px; }
    .travel-mode-btn:hover { border-color: #aaa; color: #444; background: var(--bs-tertiary-bg); }
    .travel-mode-btn.active.drive  { border-color: #4a90e2; background: rgba(74,144,226,0.1);  color: #4a90e2; }
    .travel-mode-btn.active.walk   { border-color: #2ecc71; background: rgba(46,204,113,0.1);  color: #2ecc71; }
    .travel-mode-btn.active.cycle  { border-color: #f39c12; background: rgba(243,156,18,0.1);  color: #f39c12; }

    /* ── Direction source ── */
    .dir-row { display: flex; gap: 5px; width: 100%; margin-top: 6px; }
    .dir-btn { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px; padding: 8px 2px; border-radius: 10px; border: 1.5px solid var(--bs-border-color); background: var(--bs-body-bg); cursor: pointer; transition: all 0.18s; font-size: 9px; font-weight: 600; color: #888; line-height: 1.2; text-align: center; }
    .dir-btn i { font-size: 18px; }
    .dir-btn.gps:hover  { border-color: #4a90e2; background: rgba(74,144,226,0.08); color: #4a90e2; }
    .dir-btn.addr:hover { border-color: #f39c12; background: rgba(243,156,18,0.08); color: #f39c12; }
    .dir-btn.pick:hover { border-color: #2ecc71; background: rgba(46,204,113,0.08); color: #2ecc71; }
    .dir-btn.active-gps  { border-color: #4a90e2; background: rgba(74,144,226,0.12); color: #4a90e2; }
    .dir-btn.active-addr { border-color: #f39c12; background: rgba(243,156,18,0.12); color: #f39c12; }
    .dir-btn.active-pick { border-color: #2ecc71; background: rgba(46,204,113,0.12); color: #2ecc71; }

    /* ── Address input ── */
    .address-search-box { display: none; margin-top: 8px; }
    .address-search-box.show { display: block; }
    .pick-map-hint { display: none; margin-top: 6px; padding: 7px 10px; background: #fff3cd; border-radius: 8px; font-size: 11px; color: #856404; }
    .pick-map-hint.show { display: block; }

    .mapboxgl-popup-content { border-radius: 10px; padding: 12px; min-width: 180px; box-shadow: 0 4px 20px rgba(0,0,0,0.15); }

    /* ── Barangay dropdown ── */
    .barangay-dropdown-wrap { position: relative; }
    .barangay-dropdown-btn { display: flex; align-items: center; gap: 8px; background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); border-radius: 8px; padding: 6px 12px; font-size: 12px; font-weight: 600; cursor: pointer; transition: all 0.2s; white-space: nowrap; min-width: 160px; }
    .barangay-dropdown-btn:hover { border-color: #e85d4f; color: #e85d4f; }
    .barangay-dropdown-menu { position: absolute; top: calc(100% + 6px); left: 0; z-index: 1000; background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); border-radius: 10px; box-shadow: 0 8px 24px rgba(0,0,0,0.12); min-width: 200px; padding: 6px; display: none; max-height: 320px; overflow-y: auto; }
    .barangay-dropdown-menu.show { display: block; }
    .barangay-option { padding: 7px 10px; border-radius: 6px; font-size: 12px; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: background 0.15s; }
    .barangay-option:hover { background: var(--bs-tertiary-bg); }
    .barangay-option.active { background: rgba(232,93,79,0.1); color: #e85d4f; font-weight: 600; }
    .barangay-option .dot { width: 8px; height: 8px; border-radius: 50%; background: #e85d4f; flex-shrink: 0; opacity: 0; }
    .barangay-option.active .dot { opacity: 1; }

    /* ── Image marker ── */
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
                    <p class="text-muted mb-0 small">All tourist spots, services and products across Opol</p>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="barangay-dropdown-wrap" id="barangayDropdownWrap">
                        <div class="barangay-dropdown-btn" onclick="toggleBarangayDropdown()">
                            <i class="bi bi-pin-map-fill text-danger"></i>
                            <span id="barangayDropdownLabel">All Barangays</span>
                            <i class="bi bi-chevron-down ms-auto" style="font-size:10px;"></i>
                        </div>
                        <div class="barangay-dropdown-menu" id="barangayDropdownMenu">
                            <div class="barangay-option active" onclick="selectBarangay(null, 'All Barangays')" id="optAll">
                                <span class="dot"></span>
                                <i class="bi bi-globe me-1"></i> All Barangays
                            </div>
                            <hr class="my-1">
                            @foreach($barangays as $b)
                            <div class="barangay-option" data-name="{{ $b->name }}" onclick="selectBarangay({{ $b->id }}, this.dataset.name)" id="opt{{ $b->id }}">
                                <span class="dot"></span>
                                {{ $b->name }}
                            </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="vr mx-1"></div>
                    <button class="btn btn-sm btn-danger  filter-btn" onclick="toggleFilter('spots')"    id="filterSpots"><i class="bi bi-geo-alt-fill me-1"></i>Spots</button>
                    <button class="btn btn-sm btn-primary filter-btn" onclick="toggleFilter('services')" id="filterServices"><i class="bi bi-wrench me-1"></i>Services</button>
                    <button class="btn btn-sm btn-success filter-btn" onclick="toggleFilter('products')" id="filterProducts"><i class="bi bi-bag me-1"></i>Products</button>
                </div>
            </div>

            {{-- Ctrl group OUTSIDE map-wrapper so overflow:hidden never clips it --}}
            <div class="map-ctrl-group" id="mapCtrlGroup">
                <button class="map-ctrl-btn" onclick="toggleMapStyle()" id="mapStyleBtn" title="Toggle Satellite">
                    <i id="mapStyleIcon" class="bi bi-globe2"></i>
                </button>
                <div class="map-ctrl-divider"></div>
                <button class="map-ctrl-btn" onclick="centerToOpol()" title="Return to Opol">
                    <i class="bi bi-house-heart-fill"></i>
                </button>
                <div class="map-ctrl-divider"></div>
                <button class="map-ctrl-btn" onclick="fitAllPins()" title="Show all pins">
                    <i class="bi bi-arrows-fullscreen"></i>
                </button>
                <div class="map-ctrl-divider"></div>
                <button class="map-ctrl-btn" onclick="goToMyLocation()" id="myLocationBtn" title="Go to My Location">
                    <i class="bi bi-crosshair2"></i>
                </button>
            </div>

            <div class="map-wrapper" id="mapWrapper">

                {{-- LEFT: List Panel --}}
                <div class="map-list collapsed" id="mapList">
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

                        <div id="opolCenterNotification" class="opol-center-notification">
                            <div class="message">Centering map...</div>
                        </div>

                        <div class="route-float-bar" id="routeFloatBar">
                            <span class="rmode" id="rfMode">🚗</span>
                            <div class="rdivider"></div>
                            <div class="ritem">
                                <span class="rlabel">Distance</span>
                                <span class="rvalue" id="rfDistance">—</span>
                            </div>
                            <div class="rdivider"></div>
                            <div class="ritem">
                                <span class="rlabel">Time</span>
                                <span class="rvalue" id="rfTime">—</span>
                            </div>
                            <div class="rdivider"></div>
                            <button class="rclose" onclick="clearRoute()" title="Clear route">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="collapse-arrow-right" onclick="toggleRightPanel()" id="collapseArrowRight">
                    <i class="bi bi-chevron-right"></i>
                </div>

                {{-- RIGHT: Details Panel --}}
                <div class="details-panel" id="detailsPanel">
                    <div class="details-panel-inner">

                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span id="detailTypeBadge" class="type-badge"></span>
                            <button class="btn btn-sm btn-outline-secondary" onclick="closeDetails()"><i class="bi bi-x-lg"></i></button>
                        </div>

                        <div id="detailImage" class="mb-2" style="display:none;">
                            <img id="detailImg" src="" alt="" class="w-100 rounded" style="height:110px;object-fit:cover;">
                        </div>

                        <h6 class="fw-bold mb-1" id="detailName" style="font-size:0.9rem;"></h6>
                        <p class="text-muted mb-2" id="detailDescription" style="font-size:11px;line-height:1.4;"></p>

                        <div id="detailMeta" class="mb-2"></div>

                        <hr class="my-2">

                        <p class="fw-semibold mb-1" style="font-size:11px;"><i class="bi bi-signpost-2 me-1"></i>Get Directions</p>

                        <div class="travel-modes-row mb-2">
                            <button class="travel-mode-btn drive active" onclick="setTravelMode('driving')" id="modeDriving">
                                <i class="bi bi-car-front-fill"></i>Drive
                            </button>
                            <button class="travel-mode-btn walk" onclick="setTravelMode('walking')" id="modeWalking">
                                <i class="bi bi-person-walking"></i>Walk
                            </button>
                            <button class="travel-mode-btn cycle" onclick="setTravelMode('cycling')" id="modeCycling">
                                <i class="bi bi-bicycle"></i>Cycle
                            </button>
                        </div>

                        <div class="dir-row">
                            <button class="dir-btn gps"  onclick="routeFromMyLocation()" id="dirGps"  title="Use my GPS">
                                <i class="bi bi-crosshair2"></i>My GPS
                            </button>
                            <button class="dir-btn addr" onclick="toggleAddressSearch()" id="dirAddr" title="Type address">
                                <i class="bi bi-search"></i>Address
                            </button>
                            <button class="dir-btn pick" onclick="togglePickOnMap()"     id="dirPick" title="Pick on map">
                                <i class="bi bi-pin-map-fill"></i>Pick
                            </button>
                        </div>

                        <div class="address-search-box" id="addressSearchBox">
                            <input type="text" id="addressInput" class="form-control form-control-sm mb-2 mt-2" placeholder="e.g. Opol Public Market">
                            <button class="btn btn-sm btn-warning w-100" onclick="routeFromAddress()">
                                <i class="bi bi-arrow-right me-1"></i>Get Route
                            </button>
                        </div>

                        <div class="pick-map-hint" id="pickMapHint">
                            <i class="bi bi-cursor me-1"></i>Click anywhere on the map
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
const MAPBOX_TOKEN = '{{ $mapboxToken ?? '' }}';
const IS_TOKEN_SET = MAPBOX_TOKEN && MAPBOX_TOKEN.startsWith('pk.');
const OPOL_CENTER  = [124.5975, 8.5080];
const OPOL_ZOOM    = 11;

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
let activeBarangayId  = null;

// ── Barangay dropdown ─────────────────────────────────────────────────────────
function toggleBarangayDropdown() {
    document.getElementById('barangayDropdownMenu').classList.toggle('show');
}
document.addEventListener('click', function(e) {
    if (!document.getElementById('barangayDropdownWrap').contains(e.target))
        document.getElementById('barangayDropdownMenu').classList.remove('show');
});
function selectBarangay(id, name) {
    activeBarangayId = id;
    document.getElementById('barangayDropdownLabel').textContent = name;
    document.querySelectorAll('.barangay-option').forEach(el => el.classList.remove('active'));
    const target = id === null ? document.getElementById('optAll') : document.getElementById('opt' + id);
    if (target) target.classList.add('active');
    document.getElementById('barangayDropdownMenu').classList.remove('show');
    listStale = true;
    if (!document.getElementById('mapList').classList.contains('collapsed')) ensureList();
    if (IS_TOKEN_SET) addMarkers();
    closeDetails();
}

// The left list is closed when the page opens, so it is only built when it is
// first opened (or re-built when the barangay changes while it is open).
// Building it up front made the browser download a thumbnail for every spot,
// service and product even though nobody could see them yet.
let listStale = true;
function ensureList() {
    if (!listStale) return;
    renderList();
    listStale = false;
}

// Text that came from the database goes into HTML here, so make it inert.
function esc(v) {
    return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}
// Look an item up by type + id (the list used to embed each item's whole JSON in
// an onclick attribute, which also broke on any name/description with an apostrophe).
function findItem(type, id) {
    const pool = { spot: allSpots, service: allServices, product: allProducts }[type] || [];
    return pool.find(i => String(i.id) === String(id));
}

// ── Filtered data ─────────────────────────────────────────────────────────────
function getFiltered() {
    if (activeBarangayId === null) return { spots: allSpots, services: allServices, products: allProducts };
    return {
        spots:    allSpots.filter(s => s.barangay_id == activeBarangayId),
        services: allServices.filter(s => s.barangay_id == activeBarangayId),
        products: allProducts.filter(p => p.barangay_id == activeBarangayId),
    };
}

// ── Render list ───────────────────────────────────────────────────────────────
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
                <span class="dot" style="background:${dot};"></span>${title}
                <span class="badge ${badgeClass} ms-auto" title="${items.filter(i => i.latitude && i.longitude).length} on the map">${items.filter(i => i.latitude && i.longitude).length}${items.some(i => !i.latitude || !i.longitude) ? ' / ' + items.length : ''}</span>
            </div>
            ${items.length
                ? items.map(i => makeItem(i, type, icon, color)).join('')
                : `<div class="empty-state"><i class="bi bi-${icon} mb-1 d-block"></i>No ${title.toLowerCase()} found.</div>`}
        </div>`;

    container.innerHTML =
        makeSection('Tourist Spots', '#e74c3c', 'bg-danger',  spots,    'spot',    'geo-alt-fill', '#e74c3c', 'spotsList') +
        '<div class="mx-3"><hr class="my-1"></div>' +
        makeSection('Services',      '#3498db', 'bg-primary', services, 'service', 'wrench',       '#3498db', 'servicesList') +
        '<div class="mx-3"><hr class="my-1"></div>' +
        makeSection('Products',      '#2ecc71', 'bg-success', products, 'product', 'bag',          '#2ecc71', 'productsList');

    ['spots', 'services', 'products'].forEach(type => {
        const list = document.getElementById(type + 'List');
        if (list) list.style.display = filters[type] ? 'block' : 'none';
    });
}

// ── Map init ──────────────────────────────────────────────────────────────────
if (!IS_TOKEN_SET) {
    document.getElementById('mapPlaceholder').style.display = 'flex';
} else {
    mapboxgl.accessToken = MAPBOX_TOKEN;
    map = new mapboxgl.Map({
        container: 'map',
        style: 'mapbox://styles/mapbox/streets-v12',
        center: OPOL_CENTER,
        zoom: OPOL_ZOOM
    });
    map.addControl(new mapboxgl.NavigationControl(), 'top-left');
    map.addControl(new mapboxgl.ScaleControl(), 'bottom-left');

    let pendingUserLocation = null;
    let mapLoaded = false;

    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(pos => {
            const lng = pos.coords.longitude;
            const lat = pos.coords.latitude;
            if (mapLoaded) {
                placeUserDot(lng, lat);
            } else {
                pendingUserLocation = { lng, lat };
            }
        });
    }

    map.on('load', () => {
        mapLoaded = true;
        addMarkers();
        if (pendingUserLocation) {
            placeUserDot(pendingUserLocation.lng, pendingUserLocation.lat);
            pendingUserLocation = null;
        }
    });

    map.on('click', function(e) {
        if (!pickingOnMap) return;
        setStartMarker(e.lngLat.lng, e.lngLat.lat);
        pickingOnMap = false;
        document.getElementById('pickMapHint').classList.remove('show');
        document.getElementById('dirPick').classList.remove('active-pick');
        map.getCanvas().style.cursor = '';
        if (selectedItem) drawRoute(e.lngLat.lng, e.lngLat.lat);
    });
}

// ── ✅ FIXED: createMarkerEl — shows actual image if available ────────────────
function createMarkerEl(color, icon, imageUrl) {
    const el = document.createElement('div');
    el.className = 'map-marker-wrap';
    el.style.borderColor = color;
    el.style.background  = color;

    if (imageUrl) {
        const img = document.createElement('img');
        img.loading  = 'lazy';
        img.decoding = 'async';
        img.src = imageUrl;
        img.alt = '';
        img.onerror = function() {
            // Fallback to icon if image fails to load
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

// ── Markers ───────────────────────────────────────────────────────────────────
function addMarkers() {
    Object.values(markers).forEach(arr => arr.forEach(m => m.remove()));
    markers = { spots: [], services: [], products: [] };
    const { spots, services, products } = getFiltered();

    // ✅ Pass item.image_url as third argument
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

// ── Smooth camera moves ───────────────────────────────────────────────────────
// Every camera move (select a place, centre on Opol, show all pins, go to my location,
// frame a route) uses the same slow, eased glide, and always plays even when the
// computer has animations turned down.
const CAM_MS = { select: 2400, opol: 2400, all: 2200, me: 2400, route: 2400 };
const camEase = t => t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;   // slow start, slow stop
function glideTo(opts, ms) {
    if (!map) return;
    map.stop();                                   // interrupt a move in progress cleanly, then continue from where the camera is
    map.flyTo({ curve: 1.25, speed: 0.6, easing: camEase, essential: true, duration: ms, ...opts });
}
function glideToBounds(bounds, opts, ms) {
    if (!map) return;
    map.stop();
    map.fitBounds(bounds, { easing: camEase, essential: true, duration: ms, ...opts });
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

    document.getElementById('addressSearchBox').classList.remove('show');
    document.getElementById('pickMapHint').classList.remove('show');
    document.getElementById('clearRouteBtn').style.display = 'none';
    document.getElementById('dirAddr').classList.remove('active-addr');
    document.getElementById('dirPick').classList.remove('active-pick');
    pickingOnMap = false;
    hideRouteFloatBar();

    const panel = document.getElementById('detailsPanel');
    const panelWasOpen = panel.classList.contains('open');
    panel.classList.add('open');
    document.getElementById('collapseArrowRight').classList.add('visible');

    if (IS_TOKEN_SET && item.latitude && item.longitude) {
        // The details panel slides open over 0.3 s and shrinks the map. Resize once that is
        // done, then glide, so the camera doesn't jump while the map is changing size.
        const go = () => { map.resize(); glideTo({ center: [item.longitude, item.latitude], zoom: 15 }, CAM_MS.select); };
        if (panelWasOpen) go(); else setTimeout(go, 330);
    }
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
    const list = document.getElementById('mapList');
    list.classList.toggle('collapsed');
    if (!list.classList.contains('collapsed')) ensureList();
    setTimeout(() => { if (map) map.resize(); }, 320);
}
function toggleRightPanel() {
    document.getElementById('detailsPanel').classList.toggle('open');
    setTimeout(() => { if (map) map.resize(); }, 320);
}

// ── Map style toggle ──────────────────────────────────────────────────────────
function toggleMapStyle() {
    if (!map) return;
    isSatellite = !isSatellite;
    map.setStyle(isSatellite
        ? 'mapbox://styles/mapbox/satellite-v9'
        : 'mapbox://styles/mapbox/streets-v12');

    document.getElementById('mapStyleIcon').className =
        isSatellite ? 'bi bi-map' : 'bi bi-globe2';

    map.once('style.load', () => {
        addMarkers();
        if (myLocationMarker) {
            const lngLat = myLocationMarker.getLngLat();
            placeUserDot(lngLat.lng, lngLat.lat);
        }
        if (startMarker && selectedItem && selectedItem.latitude && selectedItem.longitude) {
            const lngLat = startMarker.getLngLat();
            currentRoute = null;                        // the style change wiped the line
            drawRoute(lngLat.lng, lngLat.lat, false);   // restore instantly after a style change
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

// ── My location marker ────────────────────────────────────────────────────────
let myLocationMarker = null;

function placeUserDot(lng, lat) {
    if (myLocationMarker) { myLocationMarker.remove(); myLocationMarker = null; }
    myLocationMarker = new mapboxgl.Marker({ element: createMyLocationEl(), anchor: 'center' })
        .setLngLat([lng, lat])
        .addTo(map);
}

function createMyLocationEl() {
    const wrapper = document.createElement('div');
    wrapper.style.cssText = 'position:relative;width:22px;height:22px;';
    const pulse = document.createElement('div');
    pulse.style.cssText = `position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:44px;height:44px;border-radius:50%;background:rgba(66,133,244,0.2);animation:locationPulse 2s ease-out infinite;`;
    const dot = document.createElement('div');
    dot.style.cssText = `position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:18px;height:18px;border-radius:50%;background:#4285F4;border:3px solid #ffffff;box-shadow:0 2px 8px rgba(66,133,244,0.6);`;
    wrapper.appendChild(pulse);
    wrapper.appendChild(dot);
    return wrapper;
}

(function() {
    const style = document.createElement('style');
    style.textContent = `@keyframes locationPulse {
        0%   { transform:translate(-50%,-50%) scale(0.5); opacity:1; }
        100% { transform:translate(-50%,-50%) scale(2.2); opacity:0; }
    }`;
    document.head.appendChild(style);
})();

function goToMyLocation() {
    if (!IS_TOKEN_SET)          { alert('Mapbox token required.'); return; }
    if (!navigator.geolocation) { alert('Geolocation not supported.'); return; }
    const btn = document.getElementById('myLocationBtn');
    btn.classList.add('active');
    navigator.geolocation.getCurrentPosition(
        pos => {
            placeUserDot(pos.coords.longitude, pos.coords.latitude);
            glideTo({ center: [pos.coords.longitude, pos.coords.latitude], zoom: 15 }, CAM_MS.me);
            btn.classList.remove('active');
        },
        () => { alert('Unable to get your location.'); btn.classList.remove('active'); }
    );
}

// ── Travel mode ───────────────────────────────────────────────────────────────
function setTravelMode(mode) {
    currentTravelMode = mode;
    document.querySelectorAll('.travel-mode-btn').forEach(b => b.classList.remove('active'));
    const idMap = { driving: 'modeDriving', walking: 'modeWalking', cycling: 'modeCycling' };
    const cls   = { driving: 'drive', walking: 'walk', cycling: 'cycle' };
    document.getElementById(idMap[mode]).classList.add('active', cls[mode]);
    if (startMarker && selectedItem) drawRoute(startMarker.getLngLat().lng, startMarker.getLngLat().lat);
}

// ── Route float bar ───────────────────────────────────────────────────────────
function showRouteFloatBar(distance, duration, mode) {
    const emoji = { driving: '🚗', walking: '🚶', cycling: '🚲' };
    document.getElementById('rfMode').textContent     = emoji[mode] || '🚗';
    document.getElementById('rfDistance').textContent = formatDistance(distance);
    document.getElementById('rfTime').textContent     = formatTravelTime(duration);
    document.getElementById('routeFloatBar').classList.add('show');
    document.getElementById('clearRouteBtn').style.display = 'block';
}
function hideRouteFloatBar() {
    document.getElementById('routeFloatBar').classList.remove('show');
}
function formatTravelTime(s) {
    return s >= 3600 ? `${Math.floor(s/3600)}h ${Math.floor((s%3600)/60)}m` : `${Math.ceil(s/60)} min`;
}
function formatDistance(m) {
    return m >= 1000 ? `${(m/1000).toFixed(1)} km` : `${Math.round(m)} m`;
}

// ── Direction sources ─────────────────────────────────────────────────────────
function routeFromMyLocation() {
    if (!IS_TOKEN_SET)          { alert('Mapbox token required.'); return; }
    if (!navigator.geolocation) { alert('Geolocation not supported.'); return; }
    const btn = document.getElementById('dirGps');
    btn.classList.add('active-gps');
    navigator.geolocation.getCurrentPosition(
        pos => {
            setStartMarker(pos.coords.longitude, pos.coords.latitude, true);
            if (selectedItem) drawRoute(pos.coords.longitude, pos.coords.latitude);
            btn.classList.remove('active-gps');
        },
        () => { alert('Unable to get your location.'); btn.classList.remove('active-gps'); }
    );
}

function toggleAddressSearch() {
    const box    = document.getElementById('addressSearchBox');
    const isOpen = box.classList.toggle('show');
    document.getElementById('dirAddr').classList.toggle('active-addr', isOpen);
    document.getElementById('pickMapHint').classList.remove('show');
    document.getElementById('dirPick').classList.remove('active-pick');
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
            document.getElementById('dirAddr').classList.remove('active-addr');
        });
}

function togglePickOnMap() {
    pickingOnMap = !pickingOnMap;
    document.getElementById('pickMapHint').classList.toggle('show', pickingOnMap);
    document.getElementById('dirPick').classList.toggle('active-pick', pickingOnMap);
    document.getElementById('addressSearchBox').classList.remove('show');
    document.getElementById('dirAddr').classList.remove('active-addr');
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

// ── Smooth route drawing ─────────────────────────────────────────────────────
// How it works (all of it runs on the GPU, so it stays smooth):
//  • Every route is its own line layer with a "gradient mask" — the line is revealed
//    from the start point to the destination by sliding that mask along it.
//  • When the route changes (another mode, start point or place), the OLD line fades
//    out while the NEW one draws itself in, so the two overlap instead of cutting.
//  • Clearing fades the line out. The camera glides along the whole time.
const ROUTE_COLORS    = { driving: '#4a90e2', walking: '#2ecc71', cycling: '#f39c12' };
// If Windows/macOS has "reduce motion" / "show animations" turned off, browsers report it and
// both our animation and Mapbox's own camera moves would be skipped, so everything looks instant.
// This is an admin map where the transitions are wanted, so they always play. Set to true to respect it.
const RESPECT_REDUCED_MOTION = false;
const REDUCED_MOTION  = RESPECT_REDUCED_MOTION && window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const ROUTE_REVEAL_MS = 2400;  // new line draws in
const ROUTE_FADE_MS   = 1200;  // old line fades out
const ROUTE_CAMERA_MS = 2400;  // camera glide
let routeReq   = 0;            // bumped on every new/cleared route so stale responses are ignored
let routeAnimId = 0;           // bumped to stop a reveal in progress
let routeSeq   = 0;
let currentRoute = null;       // { id } of the line that is on the map now

const easeInOut    = t => t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
const easeOutCubic = t => 1 - Math.pow(1 - t, 3);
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
    }, REDUCED_MOTION ? 0 : ROUTE_FADE_MS + 80);
}

function revealRoute(r, color, animate) {
    const id = ++routeAnimId;
    if (!animate || REDUCED_MOTION) {
        map.setPaintProperty(r.id, 'line-gradient', routeGradient(color, 1));
        return;
    }
    const t0 = performance.now();
    (function frame(now) {
        if (id !== routeAnimId || !map.getLayer(r.id)) return;      // cancelled by a newer route / clear
        const t = Math.min((now - t0) / ROUTE_REVEAL_MS, 1);
        map.setPaintProperty(r.id, 'line-gradient', routeGradient(color, easeInOut(t)));
        if (t < 1) requestAnimationFrame(frame);
    })(t0);
}

function drawRoute(startLng, startLat, animate = true) {
    if (!selectedItem?.latitude || !selectedItem?.longitude) {
        alert('This item has no location set.'); return;
    }
    const mode = currentTravelMode;
    const req  = ++routeReq;
    // overview=full returns every bend of the road (the default is a simplified line
    // with few points, which looks angular and jumpy when it animates).
    fetch(`https://api.mapbox.com/directions/v5/mapbox/${mode}/${startLng},${startLat};${selectedItem.longitude},${selectedItem.latitude}?geometries=geojson&overview=full&access_token=${MAPBOX_TOKEN}`)
        .then(r => r.json())
        .then(data => {
            if (req !== routeReq) return;                      // a newer request (or Clear) won
            if (!data.routes?.length) { alert(`No route found for ${mode}.`); return; }
            const route  = data.routes[0];
            const coords = route.geometry.coordinates;
            const color  = ROUTE_COLORS[mode] || '#4a90e2';
            showRouteFloatBar(route.distance, route.duration, mode);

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
            if (animate) glideToBounds(routeBounds, { padding: 80, maxZoom: 17 }, ROUTE_CAMERA_MS);
            else         map.fitBounds(routeBounds, { padding: 80, maxZoom: 17, duration: 0 });
        })
        .catch(() => {});
}

function clearRoute() {
    routeReq++;          // ignore any route response still on its way
    routeAnimId++;       // stop a reveal in progress
    if (currentRoute) { fadeOutRoute(currentRoute); currentRoute = null; }
    if (startMarker) { startMarker.remove(); startMarker = null; }
    document.getElementById('clearRouteBtn').style.display = 'none';
    hideRouteFloatBar();
    pickingOnMap = false;
    document.getElementById('dirPick').classList.remove('active-pick');
    document.getElementById('dirAddr').classList.remove('active-addr');
    document.getElementById('dirGps').classList.remove('active-gps');
    document.getElementById('addressSearchBox').classList.remove('show');
    document.getElementById('pickMapHint').classList.remove('show');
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
document.getElementById('searchInput').addEventListener('input', function() {
    const q = this.value.toLowerCase();
    document.querySelectorAll('.pin-item').forEach(el => {
        el.style.display = (el.querySelector('.item-name')?.textContent.toLowerCase() || '').includes(q) ? 'flex' : 'none';
    });
});

// ── List clicks (one listener for the whole list) ─────────────────────────────
document.getElementById('listContainer').addEventListener('click', function (e) {
    const row = e.target.closest('.pin-item');
    if (!row) return;
    const item = findItem(row.dataset.type, row.dataset.id);
    if (item) selectItem(item, row.dataset.type);
});

// ── Init ──────────────────────────────────────────────────────────────────────
// The list panel starts collapsed, so it is built the first time it is opened.
</script>
@endpush