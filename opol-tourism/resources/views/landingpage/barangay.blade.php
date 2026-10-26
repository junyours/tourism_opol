<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $barangay['name'] }} — Wonderful Opol</title>
<meta name="description" content="{{ $barangay['name'] }}, Opol, Misamis Oriental — tourist spots, local services and products.">
<link rel="preload" href="{{ asset('fonts/Montserrat.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('css/bootstrap-icons.min.css') }}">
<style>
@include('landingpage.partials.styles')
</style>
</head>
<body>
<div id="fxProgress"></div>
<nav class="nav" id="mainNav">
    <div class="nav-brand">
        <img src="{{ asset('storage/images/logo-opol-animated.webp') }}" alt="Opol Tourism" class="nav-brand-logo" onerror="if(!this.dataset.fb){this.dataset.fb=1;this.src='{{ asset('storage/images/logo_opol.png') }}';}else{this.style.display='none';this.nextElementSibling.style.display='inline-block';}">
        <span class="nav-brand-dot" style="display:none;"></span>
        Wonderful Opol
    </div>
    <div class="nav-links" id="navLinks">
        <a class="nl" href="{{ url('/') }}#barangays"><i class="bi bi-map"></i> Barangays</a>
        <a class="nl" href="{{ url('/') }}#events"><i class="bi bi-calendar-event"></i> Events</a>
        <a class="nl" href="{{ url('/') }}#about"><i class="bi bi-info-circle"></i> About</a>
        <a class="nl" href="{{ url('/') }}#highlights"><i class="bi bi-images"></i> Highlights</a>
        <a class="nl" href="{{ url('/') }}#spots"><i class="bi bi-geo-alt"></i> Spots</a>
        <a class="nl" href="{{ url('/') }}#get-app"><i class="bi bi-qr-code"></i> Get the App</a>
    </div>
    <div class="nav-right">
        @if(!empty($music['url']))
            {{-- Speaker button — 3-state cycle: Playing (unmuted) → Muted
                 (still playing, silent) → Stopped (paused, resumes from
                 where it left off) → Playing... See the script block near
                 the end of this file for the actual state machine. --}}
            <button class="nav-music-btn" id="musicToggleBtn" aria-label="Toggle background music" title="Background music">
                <i class="bi bi-volume-up-fill" id="musicToggleIcon"></i>
            </button>
        @endif
        <button class="nav-settings-btn" id="navSettingsBtn" aria-label="Menu" aria-expanded="false">
            <i class="bi bi-list"></i>
        </button>
        <div class="nav-dropdown" id="navDropdown">
            <a href="{{ url('/') }}#barangays" class="dropdown-item"><i class="bi bi-map"></i> Barangays</a>
            <a href="{{ url('/') }}#about" class="dropdown-item"><i class="bi bi-info-circle"></i> About Opol</a>
            <a href="{{ url('/') }}#highlights" class="dropdown-item"><i class="bi bi-images"></i> Highlights</a>
            <a href="{{ url('/') }}#get-app" class="dropdown-item"><i class="bi bi-qr-code"></i> Get the App</a>
            <div class="dropdown-divider"></div>
            <a href="{{ route('login') }}" class="dropdown-item dropdown-item-muted"><i class="bi bi-gear"></i> Staff Portal</a>
        </div>
    </div>
</nav>

<main class="bp">
    <section class="bp-hero">
        <div class="bp-crumb"><a href="{{ url('/') }}">Home</a> &gt; <span class="bp-name">{{ $barangay['name'] }}</span></div>
        <h1><button type="button" class="bp-h1btn" id="bpTitleBtn" aria-haspopup="listbox" title="Choose another barangay"><span class="bp-name">{{ $barangay['name'] }}</span><i class="bi bi-chevron-down"></i></button><div class="bp-title-menu" id="bpTitleMenu"></div></h1>
        <p class="bp-desc" id="bpDesc">{{ $barangay['description'] ?: ($barangay['name'] . ' is one of the barangays of Opol, Misamis Oriental. Browse its tourist spots, local services and products below, or explore them on the map.') }}</p>
        <div class="bp-counts" id="bpCounts"></div>
    </section>

    <section class="bp-mapsec" id="opol-map">
        <h2>Explore <span class="bp-name">{{ $barangay['name'] }}</span> on the map</h2>
        <p class="bp-sub"><span class="bp-name">{{ $barangay['name'] }}</span> is highlighted, with only its pins showing. Use the filters or the barangay list to explore the rest of Opol.</p>
    <div class="om-slot bp-slot">
        <div class="om-card" id="omCard">
            <div class="om-toolbar">
                <div class="om-brgy" id="omBrgyWrap">
                    <button type="button" class="om-brgy-btn" id="omBrgyBtn" aria-haspopup="listbox">
                        <i class="bi bi-pin-map-fill"></i><span id="omBrgyLabel">All Barangays</span><i class="bi bi-chevron-down"></i>
                    </button>
                    <div class="om-brgy-menu" id="omBrgyMenu" role="listbox"></div>
                </div>
                <div class="om-filters">
                    <button type="button" class="om-filter on" data-type="spots"    style="--c:#e74c3c"><i class="bi bi-geo-alt-fill"></i> Spots <b>0</b></button>
                    <button type="button" class="om-filter on" data-type="services" style="--c:#3498db"><i class="bi bi-wrench"></i> Services <b>0</b></button>
                    <button type="button" class="om-filter on" data-type="products" style="--c:#2ecc71"><i class="bi bi-bag"></i> Products <b>0</b></button>
                </div>
                <div class="om-toolbar-spacer"></div>
                <button type="button" class="om-exit" id="omExit"><i class="bi bi-x-lg"></i> Close map</button>
            </div>

            <div class="om-body">
                <div id="omMap"></div>
                <div class="om-placeholder" id="omPlaceholder">
                    <i class="bi bi-map"></i>
                    <strong id="omPlaceholderTitle">Map coming soon</strong>
                    <span id="omPlaceholderText" style="font-size:.85rem;">The Opol map is being set up — check back soon.</span>
                </div>

                {{-- Left list --}}
                <div class="om-list" id="omList">
                    <div class="om-list-search"><input type="text" id="omSearch" placeholder="Search spots, services, products..." autocomplete="off"></div>
                    <div class="om-list-scroll" id="omListScroll"></div>
                </div>
                <button type="button" class="om-tab om-tab-left" id="omListToggle" aria-label="Toggle list"><i class="bi bi-chevron-right"></i></button>

                {{-- Right details --}}
                <div class="om-details" id="omDetails">
                    <div class="om-details-inner">
                        <div class="om-d-top">
                            <span class="om-badge" id="omDBadge"></span>
                            <button type="button" class="om-d-close" id="omDClose" aria-label="Close details"><i class="bi bi-x-lg"></i></button>
                        </div>
                        <img class="om-d-img" id="omDImg" src="" alt="">
                        <div class="om-d-name" id="omDName"></div>
                        <p class="om-d-desc" id="omDDesc"></p>
                        <div class="om-d-meta" id="omDMeta"></div>
                        <button type="button" class="om-d-more" id="omDMore"><i class="bi bi-images"></i> View full details &amp; photos</button>
                        <hr class="om-d-hr">
                        <div class="om-d-dirtitle"><i class="bi bi-signpost-2"></i> Get Directions</div>
                        <div class="om-modes">
                            <button type="button" data-route><i class="bi bi-car-front-fill"></i>Drive</button>
                            <button type="button" data-route><i class="bi bi-person-walking"></i>Walk</button>
                            <button type="button" data-route><i class="bi bi-bicycle"></i>Cycle</button>
                        </div>
                        <div class="om-srcs">
                            <button type="button" data-route><i class="bi bi-crosshair2"></i>My GPS</button>
                            <button type="button" data-route><i class="bi bi-search"></i>Address</button>
                            <button type="button" data-route><i class="bi bi-pin-map-fill"></i>Pick</button>
                        </div>
                        <div class="om-d-note"><i class="bi bi-phone"></i> Routes are available in the app</div>
                    </div>
                </div>

                {{-- Map controls --}}
                <div class="om-ctrl">
                    <button type="button" id="omStyleBtn" title="Toggle satellite"><i class="bi bi-globe2" id="omStyleIcon"></i></button>
                    <i class="sep"></i>
                    <button type="button" id="omHomeBtn" title="Explore Opol"><i class="bi bi-house-heart-fill"></i></button>
                    <i class="sep"></i>
                    <button type="button" id="omFitBtn" title="Show all pins"><i class="bi bi-arrows-fullscreen"></i></button>
                    <i class="sep"></i>
                    <button type="button" id="omMeBtn" title="Go to my location"><i class="bi bi-crosshair2"></i></button>
                </div>

                {{-- Click-to-explore cover (normal mode only) so the page can still scroll past the map --}}
                <button type="button" class="om-activate" id="omActivate" aria-label="Open the Opol map">
                    <span class="om-activate-pill"><i class="bi bi-cursor-fill"></i> Explore Opol</span>
                </button>
            </div>
        </div>
    </div>
    </section>

    <section class="bp-seesec">
        <h2>See <span class="bp-name">{{ $barangay['name'] }}</span></h2>
        <div class="bp-tabs">
            <button type="button" class="bp-tab on" data-tab="all">All <b>0</b></button>
            <button type="button" class="bp-tab" data-tab="spots">Tourist spots <b>0</b></button>
            <button type="button" class="bp-tab" data-tab="services">Services <b>0</b></button>
            <button type="button" class="bp-tab" data-tab="products">Products <b>0</b></button>
        </div>
        <div class="bp-cards" id="bpCards"></div>
    </section>

    <section class="bp-appcta">
        <div>
            <div><strong>Need directions or want to book?</strong><span>Routes, bookings and check-ins are available in the Wonderful Opol app.</span></div>
            <a class="btn-primary" href="{{ url('/') }}#get-app"><i class="bi bi-qr-code"></i> Get the Tourist App</a>
        </div>
    </section>
</main>

<footer class="footer">
    <div class="footer-row">
        <div class="footer-brand"><img src="{{ asset('storage/images/logo-opol-animated.webp') }}" alt="Opol Tourism" class="nav-brand-logo" onerror="if(!this.dataset.fb){this.dataset.fb=1;this.src='{{ asset('storage/images/logo_opol.png') }}';}else{this.style.display='none';this.nextElementSibling.style.display='inline-block';}"><span class="nav-brand-dot" style="display:none;"></span> Wonderful Opol</div>
        <div class="footer-links">
            <a href="{{ url('/') }}#barangays">Barangays</a>
            <a href="{{ url('/') }}#about">About</a>
            <a href="{{ url('/') }}#highlights">Highlights</a>
            <a href="{{ url('/') }}#get-app">Get the App</a>
        </div>
        @if(!empty($supportEmail) || !empty($supportPhone))
        <div class="footer-links footer-support">
            @if(!empty($supportEmail))
                <a href="mailto:{{ $supportEmail }}"><i class="bi bi-envelope"></i> {{ $supportEmail }}</a>
            @endif
            @if(!empty($supportPhone))
                <a href="tel:{{ $supportPhone }}"><i class="bi bi-telephone"></i> {{ $supportPhone }}</a>
            @endif
        </div>
        @endif
    </div>
    <div class="footer-fine">© {{ date('Y') }} Opol Tourism Office · Misamis Oriental, Philippines</div>
</footer>

<div class="om-dim" id="omDim"></div>
<div class="om-modal" id="omModal" role="dialog" aria-modal="true" aria-labelledby="omMName">
    <div class="om-modal-card">
        <button type="button" class="om-modal-close" id="omMClose" aria-label="Close"><i class="bi bi-x-lg"></i></button>
        <div class="om-m-gal">
            <div class="om-m-stage" id="omMStage">
                <div class="om-m-track" id="omMTrack"></div>
                <button type="button" class="om-m-arrow prev" id="omMPrev" aria-label="Previous photo"><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="om-m-arrow next" id="omMNext" aria-label="Next photo"><i class="bi bi-chevron-right"></i></button>
                <div class="om-m-count" id="omMCount"></div>
                <div class="om-m-hint"><i class="bi bi-arrows-fullscreen"></i> Click to view</div>
            </div>
            <div class="om-m-thumbs" id="omMThumbs"></div>
        </div>
        <div class="om-m-info">
            <span class="om-d-badge" id="omMBadge"></span>
            <h3 class="om-m-name" id="omMName"></h3>
            <div class="om-m-rating" id="omMRating"></div>
            <div class="om-m-meta" id="omMMeta"></div>
            <p class="om-m-desc" id="omMDesc"></p>
            <div class="om-m-reviews" id="omMReviews"></div>
            <div class="om-m-actions">
                <button type="button" class="btn-primary" id="omMRoute"><i class="bi bi-signpost-2"></i> Get Directions</button>
                <div class="om-d-note"><i class="bi bi-phone"></i> Routes are available in the app</div>
            </div>
        </div>
    </div>
</div>

<div class="om-lightbox" id="omLb" role="dialog" aria-modal="true" aria-label="Photo viewer">
    <button type="button" class="om-lb-close" id="omLbClose" aria-label="Close photo"><i class="bi bi-x-lg"></i></button>
    <button type="button" class="om-lb-arrow prev" id="omLbPrev" aria-label="Previous photo"><i class="bi bi-chevron-left"></i></button>
    <img id="omLbImg" src="" alt="">
    <button type="button" class="om-lb-arrow next" id="omLbNext" aria-label="Next photo"><i class="bi bi-chevron-right"></i></button>
    <div class="om-lb-count" id="omLbCount"></div>
</div>

<div class="app-prompt" id="appPrompt" role="dialog" aria-modal="true" aria-labelledby="appPromptTitle">
    <div class="app-prompt-card">
        <div class="app-prompt-icon"><i class="bi bi-phone"></i></div>
        <h3 id="appPromptTitle">Get directions in the app</h3>
        <p>Routes and directions are only available in the Wonderful Opol app. Do you want to download it now?</p>
        <div class="app-prompt-actions">
            <button type="button" class="btn-primary" id="appPromptYes"><i class="bi bi-download"></i> Yes, take me to the download</button>
            <button type="button" class="btn-ghost" id="appPromptNo">Not now</button>
        </div>
    </div>
</div>


<script>
window.OPOL_PAGE = @json($pageData);
</script>
<script>
(function(){var nav=document.getElementById('mainNav');var f=function(){nav.classList.toggle('scrolled',window.scrollY>40)};window.addEventListener('scroll',f,{passive:true});f();
var b=document.getElementById('navSettingsBtn'),d=document.getElementById('navDropdown');if(b&&d){b.addEventListener('click',function(e){e.stopPropagation();var o=d.classList.toggle('open');b.classList.toggle('open',o);b.setAttribute('aria-expanded',o)});document.addEventListener('click',function(e){if(!d.contains(e.target)&&e.target!==b){d.classList.remove('open');b.classList.remove('open');b.setAttribute('aria-expanded','false')}})}})();

// ═══════════════════════════════════════════════════════════
//  BARANGAY PAGE MAP — the chosen barangay is highlighted, only its pins
//  show at first (filters + barangay switcher like the admin map).
//  Routing is disabled: every route control opens the
//  "get the app" popup. Mapbox is loaded only when the section
//  is near the screen, so it never slows the first paint.
// ═══════════════════════════════════════════════════════════
(function () {
    const section = document.getElementById('opol-map');
    if (!section) return;

    const DATA = window.OPOL_PAGE || {};
    const pool = { spots: DATA.spots || [], services: DATA.services || [], products: DATA.products || [] };
    const barangays = DATA.barangays || [];
    const TOKEN = typeof DATA.token === 'string' ? DATA.token : '';
    const HAS_TOKEN = TOKEN.indexOf('pk.') === 0;
    const OPOL_CENTER = [124.5975, 8.5080], OPOL_ZOOM = 11;
    const MAPBOX_CSS = "{{ asset('css/mapbox/mapbox-gl.css') }}";
    const MAPBOX_JS  = "{{ asset('js/mapbox/mapbox-gl.js') }}";
    const TYPES = {
        spots:    { one: 'spot',    label: 'Tourist Spot', title: 'Tourist Spots', color: '#e74c3c', icon: 'geo-alt-fill' },
        services: { one: 'service', label: 'Service',      title: 'Services',      color: '#3498db', icon: 'wrench' },
        products: { one: 'product', label: 'Product',      title: 'Products',      color: '#2ecc71', icon: 'bag' },
    };
    const $ = id => document.getElementById(id);
    const card = $('omCard');
    const listEl = $('omList'), listScroll = $('omListScroll'), listToggle = $('omListToggle');
    const detailsEl = $('omDetails'), prompt = $('appPrompt');

    let map = null, mapStarting = false, mapboxPromise = null;
    let markers = { spots: [], services: [], products: [] };
    const filters = { spots: true, services: true, products: true };
    let activeBrgy = (DATA.barangay && DATA.barangay.id != null) ? String(DATA.barangay.id) : null, isSatellite = false, userMarker = null, focused = false, listStale = true;

    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }
    function filtered() {
        const out = {};
        Object.keys(pool).forEach(k => {
            out[k] = activeBrgy === null ? pool[k] : pool[k].filter(i => String(i.barangay_id) === String(activeBrgy));
        });
        return out;
    }
    function peso(n) { return '₱' + parseFloat(n).toLocaleString(); }

    // ── Counts on the filter buttons ──
    function updateCounts() {
        const f = filtered();
        document.querySelectorAll('.om-filter').forEach(b => {
            b.querySelector('b').textContent = f[b.dataset.type].length;
        });
    }

    // ── Barangay dropdown ──
    const brgyMenu = $('omBrgyMenu'), brgyBtn = $('omBrgyBtn');
    brgyMenu.innerHTML =
        '<div class="om-brgy-opt active" data-id=""><span class="dot"></span><i class="bi bi-globe"></i> All Barangays</div><hr>' +
        barangays.map(b => `<div class="om-brgy-opt" data-id="${esc(b.id)}" data-name="${esc(b.name)}"><span class="dot"></span>${esc(b.name)}</div>`).join('');
    (function () {
        const cur = activeBrgy === null ? null : barangays.filter(b => String(b.id) === String(activeBrgy))[0];
        $('omBrgyLabel').textContent = cur ? cur.name : 'All Barangays';
        brgyMenu.querySelectorAll('.om-brgy-opt').forEach(o => o.classList.toggle('active', o.dataset.id === (activeBrgy === null ? '' : String(activeBrgy))));
    })();
    brgyBtn.addEventListener('click', e => { e.stopPropagation(); brgyMenu.classList.toggle('show'); });
    document.addEventListener('click', e => { if (!$('omBrgyWrap').contains(e.target)) brgyMenu.classList.remove('show'); });
    const slugOf = n => String(n || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    let pageBid = activeBrgy;
    function applyMap(id) {
        activeBrgy = (id === null || id === '' || id === undefined) ? null : String(id);
        const cur = activeBrgy === null ? null : barangays.filter(b => String(b.id) === activeBrgy)[0];
        $('omBrgyLabel').textContent = cur ? cur.name : 'All Barangays';
        brgyMenu.querySelectorAll('.om-brgy-opt').forEach(o => o.classList.toggle('active', o.dataset.id === (activeBrgy === null ? '' : activeBrgy)));
        brgyMenu.classList.remove('show');
        updateCounts();
        listStale = true;
        if (listEl.classList.contains('open')) ensureList();
        addMarkers();
        closeDetails();
        updateBrgyLayers();
        fitBrgy();
    }
    // outside picker: changes the whole page AND the map
    function applyBrgy(id) {
        applyMap(id);
        const nid = (id === null || id === '' || id === undefined) ? null : String(id);
        updatePage(nid === null ? null : barangays.filter(b => String(b.id) === nid)[0]);
    }
    brgyMenu.addEventListener('click', e => {
        const opt = e.target.closest('.om-brgy-opt');
        if (!opt) return;
        applyMap(opt.dataset.id === '' ? null : opt.dataset.id);   // map picker only affects the map
    });
    // page header: the barangay name is a dropdown too — switches the whole page on the spot
    const tBtn = $('bpTitleBtn'), tMenu = $('bpTitleMenu');
    if (tBtn && tMenu) {
        tMenu.innerHTML = '<button type="button" class="bp-title-opt" data-id=""><i class="bi bi-globe"></i> All of Opol</button>' + barangays.map(b => `<button type="button" class="bp-title-opt" data-id="${esc(b.id)}">${esc(b.name)}</button>`).join('');
        const syncTitleMenu = () => tMenu.querySelectorAll('.bp-title-opt').forEach(o => o.classList.toggle('on', o.dataset.id === (pageBid === null ? '' : String(pageBid))));
        tBtn.addEventListener('click', e => { e.stopPropagation(); tMenu.classList.toggle('show'); tBtn.classList.toggle('open', tMenu.classList.contains('show')); syncTitleMenu(); });
        document.addEventListener('click', () => { tMenu.classList.remove('show'); tBtn.classList.remove('open'); });
        tMenu.addEventListener('click', e => { const o = e.target.closest('.bp-title-opt'); if (!o) return; e.stopPropagation(); tMenu.classList.remove('show'); tBtn.classList.remove('open'); applyBrgy(o.dataset.id === '' ? null : o.dataset.id); });
    }
    function updatePage(cur) {
        pageBid = cur ? String(cur.id) : null;
        const name = cur ? cur.name : 'All of Opol';
        document.querySelectorAll('.bp-name').forEach(el => { el.textContent = name; });
        document.title = name + ' \u2014 Wonderful Opol';
        const d = $('bpDesc');
        if (d) d.textContent = (cur && cur.description) ? cur.description : (cur ? cur.name + ' is one of the barangays of Opol, Misamis Oriental. Browse its tourist spots, local services and products below, or explore them on the map.' : 'Browse every tourist spot, local service and product across the barangays of Opol.');
        const sel = x => pageBid === null ? true : String(x.barangay_id) === String(pageBid);
        const n = k => pool[k].filter(sel).length, c = $('bpCounts');
        if (c) c.innerHTML = '<span><i class="bi bi-geo-alt-fill" style="color:#e74c3c"></i> ' + n('spots') + ' tourist spot' + (n('spots') === 1 ? '' : 's') + '</span>' +
            '<span><i class="bi bi-wrench" style="color:#3498db"></i> ' + n('services') + ' service' + (n('services') === 1 ? '' : 's') + '</span>' +
            '<span><i class="bi bi-bag" style="color:#2ecc71"></i> ' + n('products') + ' product' + (n('products') === 1 ? '' : 's') + '</span>';
        if (window.__bpRefresh) window.__bpRefresh();
        try { const base = location.pathname.replace(/[^/]*\/?$/, ''); history.replaceState(null, '', base + (cur ? (cur.slug || slugOf(cur.name)) : 'all')); } catch (e) {}
    }
    window.__bpInit = () => updatePage(pageBid === null ? null : barangays.filter(b => String(b.id) === String(pageBid))[0]);

    // ── Category filters ──
    document.querySelectorAll('.om-filter').forEach(btn => {
        btn.addEventListener('click', () => {
            const k = btn.dataset.type;
            filters[k] = !filters[k];
            btn.classList.toggle('on', filters[k]);
            markers[k].forEach(m => m.getElement().style.display = filters[k] ? 'flex' : 'none');
            const sec = $('omList_' + k);
            if (sec) sec.style.display = filters[k] ? 'block' : 'none';
        });
    });

    // ── Left list (built the first time it is opened) ──
    function ensureList() { if (!listStale) return; renderList(); listStale = false; }
    function renderList() {
        const f = filtered();
        const item = (it, k) => {
            const t = TYPES[k];
            return `<div class="om-pin" data-type="${k}" data-id="${esc(it.id)}">
                ${it.image_url
                    ? `<div class="thumb" style="background-image:url('${esc(it.image_url)}');"></div>`
                    : `<div class="ico" style="background:${t.color}20;color:${t.color};"><i class="bi bi-${t.icon}"></i></div>`}
                <div class="info"><div class="nm">${esc(it.name)}</div><div class="sb">${esc(it.barangay || '')}</div></div>
            </div>`;
        };
        listScroll.innerHTML = Object.keys(TYPES).map(k => {
            const t = TYPES[k], items = f[k];
            return `<div id="omList_${k}" style="display:${filters[k] ? 'block' : 'none'};">
                <div class="om-sec-label"><span class="dot" style="background:${t.color};"></span>${t.title}<span class="cnt">${items.length}</span></div>
                ${items.length ? items.map(i => item(i, k)).join('') : `<div class="om-empty">No ${t.title.toLowerCase()} found.</div>`}
            </div>`;
        }).join('');
    }
    listScroll.addEventListener('click', e => {
        const row = e.target.closest('.om-pin');
        if (!row) return;
        const k = row.dataset.type;
        const it = pool[k].find(i => String(i.id) === String(row.dataset.id));
        if (it) selectItem(it, k);
    });
    $('omSearch').addEventListener('input', function () {
        const q = this.value.toLowerCase();
        listScroll.querySelectorAll('.om-pin').forEach(el => {
            el.style.display = (el.querySelector('.nm').textContent.toLowerCase().includes(q)) ? 'flex' : 'none';
        });
    });
    listToggle.addEventListener('click', () => {
        const open = listEl.classList.toggle('open');
        listToggle.classList.toggle('open', open);
        if (open) ensureList();
    });

    // ── Mapbox (lazy) ──
    function loadMapbox() {
        if (mapboxPromise) return mapboxPromise;
        mapboxPromise = new Promise((resolve, reject) => {
            const css = document.createElement('link');
            css.rel = 'stylesheet'; css.href = MAPBOX_CSS; document.head.appendChild(css);
            const js = document.createElement('script');
            js.src = MAPBOX_JS; js.onload = resolve; js.onerror = reject; document.head.appendChild(js);
        });
        return mapboxPromise;
    }
    function showPlaceholder(title, text) {
        $('omPlaceholderTitle').textContent = title;
        $('omPlaceholderText').textContent = text;
        $('omPlaceholder').style.display = 'flex';
    }
    function ensureMap() {
        if (map || mapStarting) return;
        if (!HAS_TOKEN) { showPlaceholder('Map coming soon', 'The Opol map is being set up — check back soon.'); return; }
        mapStarting = true;
        loadMapbox().then(() => {
            mapboxgl.accessToken = TOKEN;
            map = new mapboxgl.Map({ container: 'omMap', style: 'mapbox://styles/mapbox/streets-v12', center: OPOL_CENTER, zoom: OPOL_ZOOM });
            map.addControl(new mapboxgl.NavigationControl({ showCompass: false }), 'top-right');
            map.addControl(new mapboxgl.ScaleControl(), 'bottom-left');
            map.on('load', () => { addMarkers(); loadGeo(); });
            map.on('style.load', () => { if (geo) addBrgyLayers(); });
        }).catch(() => {
            mapStarting = false; mapboxPromise = null;
            showPlaceholder('Map could not load', 'Please check your connection and reload the page.');
        });
    }
    if ('IntersectionObserver' in window) {
        const io = new IntersectionObserver(entries => {
            if (entries.some(e => e.isIntersecting)) { ensureMap(); io.disconnect(); }
        }, { rootMargin: '700px 0px' });
        io.observe(section);
    } else { ensureMap(); }

    // ── Markers ──
    function markerEl(color, icon, imageUrl) {
        const el = document.createElement('div');
        el.className = 'map-marker-wrap';
        el.style.borderColor = color;
        el.style.background = color;
        const fallback = () => { const i = document.createElement('i'); i.className = `bi bi-${icon} marker-icon`; el.appendChild(i); };
        if (imageUrl) {
            const img = document.createElement('img');
            img.loading = 'lazy'; img.decoding = 'async'; img.src = imageUrl; img.alt = '';
            img.onerror = function () { this.remove(); fallback(); };
            el.appendChild(img);
        } else { fallback(); }
        return el;
    }
    function addMarkers() {
        if (!map) return;
        Object.values(markers).forEach(arr => arr.forEach(m => m.remove()));
        markers = { spots: [], services: [], products: [] };
        const f = filtered();
        Object.keys(f).forEach(k => {
            f[k].forEach(it => {
                if (!it.latitude || !it.longitude) return;
                const el = markerEl(TYPES[k].color, TYPES[k].icon, it.image_url);
                el.addEventListener('click', e => { e.stopPropagation(); selectItem(it, k); });
                el.style.display = filters[k] ? 'flex' : 'none';
                markers[k].push(new mapboxgl.Marker(el).setLngLat([it.longitude, it.latitude]).addTo(map));
            });
        });
    }

    // ── Barangay boundaries: chosen barangay highlighted, others dimmed ──
    let geo = null, outlineGeo = null;
    function brgyIdFor(name) {
        const n = String(name || '').toLowerCase().replace(/[^a-z]/g, '');
        function lev(a, b) { const m = []; for (let i = 0; i <= a.length; i++) m[i] = [i]; for (let k = 1; k <= b.length; k++) m[0][k] = k;
            for (let i = 1; i <= a.length; i++) for (let k = 1; k <= b.length; k++) m[i][k] = Math.min(m[i - 1][k] + 1, m[i][k - 1] + 1, m[i - 1][k - 1] + (a[i - 1] === b[k - 1] ? 0 : 1)); return m[a.length][b.length]; }
        let best = null, bd = 99;
        barangays.forEach(b => { const d = lev(n, String(b.name).toLowerCase().replace(/[^a-z]/g, '')); if (d < bd) { bd = d; best = b; } });
        return bd <= 2 ? String(best.id) : '';
    }
    function loadGeo() {
        if (geo || !DATA.geoUrl) return;
        fetch(DATA.geoUrl).then(r => r.json()).then(g => {
            outlineGeo = g.features.filter(f => f.properties && f.properties.outline)[0] || null;
            g.features = g.features.filter(f => !(f.properties && f.properties.outline));
            g.features.forEach(f => { f.properties.bid = brgyIdFor(f.properties.NAME_3); f.properties.label = f.properties.NAME_3; });
            geo = g; addBrgyLayers(); fitBrgy(true);
        }).catch(() => {});
    }
    function dimFilter() { return activeBrgy === null ? ['==', ['get', 'bid'], '__none__'] : ['!=', ['get', 'bid'], String(activeBrgy)]; }
    function selFilter() { return ['==', ['get', 'bid'], activeBrgy === null ? '__none__' : String(activeBrgy)]; }
    function addBrgyLayers() {
        if (!map || !geo || map.getSource('brgys')) return;
        map.addSource('brgys', { type: 'geojson', data: geo });
        map.addLayer({ id: 'brgy-dim', type: 'fill', source: 'brgys', filter: dimFilter(), paint: { 'fill-color': '#ffffff', 'fill-opacity': 0.42 } });
        // Opol as a whole: a solid outline around the municipality's outer edge only
        map.addSource('opol-edge', { type: 'geojson', data: outlineGeo || { type: 'FeatureCollection', features: [] } });
        map.addLayer({ id: 'brgy-line', type: 'line', source: 'brgys', layout: { visibility: activeBrgy === null ? 'none' : 'visible' }, paint: { 'line-color': '#8a6f69', 'line-width': 1, 'line-opacity': 0.55, 'line-dasharray': [2, 2] } });
        map.addLayer({ id: 'brgy-sel-fill', type: 'fill', source: 'brgys', filter: selFilter(), paint: { 'fill-color': '#d6453d', 'fill-opacity': 0.2 } });
        map.addLayer({ id: 'brgy-sel-line', type: 'line', source: 'brgys', filter: selFilter(), paint: { 'line-color': '#d6453d', 'line-width': 3 } });
        map.addLayer({ id: 'opol-edge-line', type: 'line', source: 'opol-edge', layout: { 'line-join': 'round', 'line-cap': 'round' }, paint: { 'line-color': '#c73e2f', 'line-width': 1.8, 'line-opacity': 0.9 } });
        map.addLayer({ id: 'brgy-label', type: 'symbol', source: 'brgys', layout: { 'text-field': ['get', 'label'], 'text-size': 12, 'text-font': ['DIN Pro Medium', 'Arial Unicode MS Regular'] },
            paint: { 'text-color': '#6b4a45', 'text-halo-color': '#ffffff', 'text-halo-width': 1.6, 'text-opacity': 0.9 } });
        updateBrgyLayers();
    }
    function updateBrgyLayers() {
        if (!map || !map.getLayer('brgy-sel-fill')) return;
        map.setFilter('brgy-sel-fill', selFilter()); map.setFilter('brgy-sel-line', selFilter());
        map.setFilter('brgy-dim', dimFilter());
        if (map.getLayer('brgy-line')) map.setLayoutProperty('brgy-line', 'visibility', activeBrgy === null ? 'none' : 'visible');
    }
    function fitBrgy(first) {
        if (!map) return;
        if (activeBrgy === null || !geo) { if (!first) glideTo({ center: OPOL_CENTER, zoom: OPOL_ZOOM }, 1600); return; }
        const b = new mapboxgl.LngLatBounds(); let n = 0;
        function walk(c) { if (typeof c[0] === 'number') { b.extend(c); n++; } else c.forEach(walk); }
        geo.features.filter(f => String(f.properties.bid) === String(activeBrgy)).forEach(f => walk(f.geometry.coordinates));
        if (n) { map.stop(); map.fitBounds(b, { padding: 70, maxZoom: 14.5, duration: first ? 0 : 1600, easing: ease, essential: true }); }
    }

    // ── Camera (slow, eased glide — same feel as the admin map) ──
    const ease = t => t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
    function glideTo(opts, ms) { if (!map) return; map.stop(); map.flyTo(Object.assign({ curve: 1.25, speed: 0.6, easing: ease, essential: true, duration: ms }, opts)); }

    // ── Details panel ──
    function selectItem(it, k) {
        const t = TYPES[k];
        const badge = $('omDBadge');
        badge.textContent = t.label; badge.style.background = t.color + '20'; badge.style.color = t.color;
        const img = $('omDImg');
        if (it.image_url) { img.src = it.image_url; img.style.display = 'block'; } else { img.style.display = 'none'; }
        $('omDName').textContent = it.name || '';
        $('omDDesc').textContent = it.description || 'No description available.';
        let meta = '';
        if (it.barangay) meta += `<div class="row"><i class="bi bi-geo-alt"></i><span>${esc(it.barangay)}</span></div>`;
        if (it.base_fare != null || it.price_per_km != null) {
            const p = [];
            if (parseFloat(it.base_fare) > 0)    p.push(peso(it.base_fare) + ' base');
            if (parseFloat(it.price_per_km) > 0) p.push(peso(it.price_per_km) + '/km');
            if (p.length) meta += `<div class="row"><i class="bi bi-tag"></i><span>${p.join(' + ')}</span></div>`;
        }
        if (it.price)        meta += `<div class="row"><i class="bi bi-tag"></i><span>${peso(it.price)}</span></div>`;
        if (it.entrance_fee) meta += `<div class="row"><i class="bi bi-ticket"></i><span>${peso(it.entrance_fee)} entrance</span></div>`;
        $('omDMeta').innerHTML = meta;
        current = { it: it, k: k };
        detailsEl.classList.add('open');
        detailsEl.scrollTop = 0;
        if (map && it.latitude && it.longitude) glideTo({ center: [it.longitude, it.latitude], zoom: 15 }, 1800);
    }
    let current = null;
    function closeDetails() { detailsEl.classList.remove('open'); }
    $('omDClose').addEventListener('click', closeDetails);

    // ── Map controls ──
    $('omStyleBtn').addEventListener('click', (e) => {
        e.preventDefault(); e.stopPropagation();
        if (!map) return;
        const toSat = !isSatellite;
        const url = toSat ? 'mapbox://styles/mapbox/satellite-streets-v12' : 'mapbox://styles/mapbox/streets-v12';
        const onErr = (ev) => {
            if (!ev || !ev.error || !/style|satellite|401|403/i.test(String(ev.error.message || ev.error.status || ''))) return;
            map.off('error', onErr);
        };
        map.on('error', onErr);
        try { map.setStyle(url, { diff: false }); } catch (err) { return; }
        isSatellite = toSat;
        $('omStyleBtn').classList.toggle('active', isSatellite);
        $('omStyleIcon').className = isSatellite ? 'bi bi-map' : 'bi bi-globe2';
    });
    $('omHomeBtn').addEventListener('click', () => {
        // always frames the whole of Opol (outline), whichever barangay is selected
        if (map && outlineGeo) {
            const bb = new mapboxgl.LngLatBounds(); let n = 0;
            (function walk(c) { if (typeof c[0] === 'number') { bb.extend(c); n++; } else c.forEach(walk); })(outlineGeo.geometry.coordinates);
            if (n) { map.stop(); map.fitBounds(bb, { padding: 50, maxZoom: 14, duration: 1800, easing: ease, essential: true, bearing: 0, pitch: 0 }); return; }
        }
        glideTo({ center: OPOL_CENTER, zoom: OPOL_ZOOM, bearing: 0, pitch: 0 }, 1800);
    });
    $('omFitBtn').addEventListener('click', () => {
        if (!map) return;
        const b = new mapboxgl.LngLatBounds(); let n = 0;
        Object.keys(markers).forEach(k => { if (!filters[k]) return; markers[k].forEach(m => { b.extend(m.getLngLat()); n++; }); });
        if (n > 0) { map.stop(); map.fitBounds(b, { padding: 70, maxZoom: 16, duration: 1800, easing: ease, essential: true }); }
    });
    $('omMeBtn').addEventListener('click', () => {
        if (!map || !navigator.geolocation) return;
        navigator.geolocation.getCurrentPosition(pos => {
            const lng = pos.coords.longitude, lat = pos.coords.latitude;
            if (userMarker) userMarker.remove();
            const wrap = document.createElement('div');
            wrap.style.cssText = 'position:relative;width:22px;height:22px;';
            wrap.innerHTML = '<div style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:44px;height:44px;border-radius:50%;background:rgba(66,133,244,.2);"></div>' +
                '<div style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:18px;height:18px;border-radius:50%;background:#4285F4;border:3px solid #fff;box-shadow:0 2px 8px rgba(66,133,244,.6);"></div>';
            userMarker = new mapboxgl.Marker({ element: wrap, anchor: 'center' }).setLngLat([lng, lat]).addTo(map);
            glideTo({ center: [lng, lat], zoom: 15 }, 1800);
        }, () => {});
    });

    function resizeSoon() { setTimeout(() => map && map.resize(), 60); }

    // ── Full details modal + sliding photo gallery + full-screen viewer ──
    const modal = $('omModal'), track = $('omMTrack'), stage = $('omMStage'), thumbs = $('omMThumbs');
    const lb = $('omLb'), lbImg = $('omLbImg');
    let photos = [], idx = 0;

    function photoList(it) {
        const list = (it.images && it.images.length) ? it.images.slice() : (it.image_url ? [it.image_url] : []);
        return list.filter((v, i) => v && list.indexOf(v) === i);
    }
    function showSlide(n, instant) {
        if (!photos.length) return;
        idx = (n + photos.length) % photos.length;
        if (instant) track.style.transition = 'none';
        track.style.transform = 'translateX(' + (-idx * 100) + '%)';
        if (instant) { void track.offsetWidth; track.style.transition = ''; }
        $('omMCount').textContent = (idx + 1) + ' / ' + photos.length;
        thumbs.querySelectorAll('button').forEach((b, i) => b.classList.toggle('on', i === idx));
        const on = thumbs.children[idx]; if (on && on.scrollIntoView) on.scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' });
    }
    function stars(v) { let h = ''; for (let i = 1; i <= 5; i++) h += '<i class="bi bi-star' + (v >= i - 0.25 ? '-fill' : (v >= i - 0.75 ? '-half' : '')) + '"></i>'; return h; }
    function renderReviews(it, k) {
        const rt = $('omMRating'), rv = $('omMReviews'); if (!rt || !rv) return;
        const n = parseInt(it.rating_count, 10) || 0, avg = parseFloat(it.rating_avg) || 0;
        rt.innerHTML = n ? '<span class="om-stars">' + stars(avg) + '</span><b>' + avg.toFixed(1) + '</b><span class="om-rt-n">(' + n + ' review' + (n === 1 ? '' : 's') + ')</span>' : '';
        if (k === 'products') { rv.innerHTML = ''; return; }
        const list = it.reviews || [];
        rv.innerHTML = '<h4>Reviews &amp; ratings</h4>' + (list.length ? list.map(r =>
            '<div class="om-rv"><div class="om-rv-top"><b>' + esc(r.name || 'Guest') + '</b><span class="om-stars">' + stars(r.rating || 0) + '</span><em>' + esc(r.date || '') + '</em></div>' +
            (r.comment ? '<p>' + esc(r.comment) + '</p>' : '') + '</div>').join('') : '<p class="om-rv-empty">No reviews yet.</p>');
    }
    function openModal() {
        if (!current) return;
        const it = current.it, t = TYPES[current.k];
        photos = photoList(it);
        const badge = $('omMBadge');
        badge.textContent = t.label; badge.style.background = t.color + '20'; badge.style.color = t.color;
        $('omMName').textContent = it.name || '';
        $('omMDesc').textContent = it.description_full || it.description || 'No description available.';
        let meta = '';
        if (it.barangay) meta += `<div class="row"><i class="bi bi-geo-alt"></i><span>Brgy. ${esc(it.barangay)}, Opol, Misamis Oriental</span></div>`;
        if (it.entrance_fee != null && it.entrance_fee !== '') meta += `<div class="row"><i class="bi bi-ticket"></i><span>${parseFloat(it.entrance_fee) > 0 ? peso(it.entrance_fee) + ' entrance' : 'Free entrance'}</span></div>`;
        if (parseFloat(it.base_fare) > 0 || parseFloat(it.price_per_km) > 0) {
            const p = [];
            if (parseFloat(it.base_fare) > 0)    p.push(peso(it.base_fare) + ' base fare');
            if (parseFloat(it.price_per_km) > 0) p.push(peso(it.price_per_km) + ' per km');
            meta += `<div class="row"><i class="bi bi-tag"></i><span>${p.join(' + ')}</span></div>`;
        }
        if (it.price) meta += `<div class="row"><i class="bi bi-tag"></i><span>${peso(it.price)}</span></div>`;
        if (it.contact_phone) meta += `<div class="row"><i class="bi bi-telephone"></i><a href="tel:${esc(it.contact_phone)}">${esc(it.contact_phone)}</a></div>`;
        if (it.contact_email) meta += `<div class="row"><i class="bi bi-envelope"></i><a href="mailto:${esc(it.contact_email)}">${esc(it.contact_email)}</a></div>`;
        if (it.latitude && it.longitude) meta += `<div class="row"><i class="bi bi-pin-map"></i><span>${Number(it.latitude).toFixed(5)}, ${Number(it.longitude).toFixed(5)}</span></div>`;
        $('omMMeta').innerHTML = meta;
        renderReviews(it, current.k);
        track.innerHTML = photos.length
            ? photos.map(u => `<div style="background-image:url('${esc(u).replace(/'/g, '%27')}')"></div>`).join('')
            : '<div class="empty"><i class="bi bi-image"></i></div>';
        thumbs.innerHTML = photos.length > 1 ? photos.map((u, i) => `<button type="button" data-i="${i}" aria-label="Photo ${i + 1}" style="background-image:url('${esc(u).replace(/'/g, '%27')}')"></button>`).join('') : '';
        modal.classList.toggle('om-single', photos.length <= 1);
        modal.classList.add('show');
        document.documentElement.classList.add('map-locked');
        showSlide(0, true);
        $('omMClose').focus();
    }
    function closeModal() {
        modal.classList.remove('show');
        closeLb();
        if (!focused) document.documentElement.classList.remove('map-locked');
    }
    function openLb() {
        if (!photos.length) return;
        lb.classList.add('show'); lbImg.src = photos[idx];
        $('omLbCount').textContent = photos.length > 1 ? (idx + 1) + ' / ' + photos.length : '';
        lb.classList.toggle('om-single', photos.length <= 1);
    }
    function closeLb() { lb.classList.remove('show'); lbImg.removeAttribute('src'); }
    function lbGo(d) { showSlide(idx + d); lbImg.src = photos[idx]; $('omLbCount').textContent = (idx + 1) + ' / ' + photos.length; }

    $('omDMore').addEventListener('click', openModal);
    $('omMClose').addEventListener('click', closeModal);
    modal.addEventListener('click', e => { if (e.target === modal) closeModal(); });
    $('omMPrev').addEventListener('click', e => { e.stopPropagation(); showSlide(idx - 1); });
    $('omMNext').addEventListener('click', e => { e.stopPropagation(); showSlide(idx + 1); });
    thumbs.addEventListener('click', e => { const b = e.target.closest('button'); if (b) showSlide(parseInt(b.dataset.i, 10)); });
    // swipe / drag to slide; a plain click (no drag) opens the full-screen viewer
    let sx = 0, sy = 0, dragged = false, down = false;
    stage.addEventListener('pointerdown', e => { down = true; dragged = false; sx = e.clientX; sy = e.clientY; });
    stage.addEventListener('pointermove', e => { if (down && Math.abs(e.clientX - sx) > 8) dragged = true; });
    stage.addEventListener('pointerup', e => {
        if (!down) return; down = false;
        const dx = e.clientX - sx;
        if (dragged && Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(e.clientY - sy)) showSlide(idx + (dx < 0 ? 1 : -1));
        else if (!dragged && !e.target.closest('.om-m-arrow')) openLb();
    });
    stage.addEventListener('pointercancel', () => { down = false; });
    $('omLbClose').addEventListener('click', closeLb);
    $('omLbPrev').addEventListener('click', e => { e.stopPropagation(); lbGo(-1); });
    $('omLbNext').addEventListener('click', e => { e.stopPropagation(); lbGo(1); });
    lb.addEventListener('click', e => { if (e.target === lb) closeLb(); });
    $('omMRoute').addEventListener('click', openPrompt);

    // ── FOCUS MODE: click the cover to open the map full view (page stops scrolling) ──
    const activateBtn = $('omActivate'), exitBtn = $('omExit'), dim = $('omDim');
    const INERT_SEL = '#mainNav, .footer, .bp-hero, .bp-seesec, .bp-appcta, .bp-mapsec > h2, .bp-mapsec > .bp-sub';
    function enterFocus() {
        if (focused) return;
        focused = true;
        document.documentElement.classList.add('map-locked');
        document.body.classList.add('map-focus');
        card.classList.add('is-focus');
        document.querySelectorAll(INERT_SEL).forEach(el => el.setAttribute('inert', ''));
        resizeSoon(); setTimeout(() => { if (activeBrgy !== null && geo) fitBrgy(); }, 480);
    }
    function exitFocus() {
        if (!focused) return;
        focused = false;
        document.documentElement.classList.remove('map-locked');
        document.body.classList.remove('map-focus');
        card.classList.remove('is-focus');
        document.querySelectorAll(INERT_SEL).forEach(el => el.removeAttribute('inert'));
        const bm = $('omBrgyMenu'); if (bm) bm.classList.remove('show');
        resizeSoon();
    }
    if (activateBtn) activateBtn.addEventListener('click', enterFocus);
    if (exitBtn) exitBtn.addEventListener('click', exitFocus);
    if (dim) dim.addEventListener('click', () => { if (!prompt.classList.contains('show')) exitFocus(); });

    // ── "Routes are in the app" popup ──
    function openPrompt() { prompt.classList.add('show'); $('appPromptYes').focus(); }
    function closePrompt() { prompt.classList.remove('show'); }
    detailsEl.querySelectorAll('[data-route]').forEach(b => b.addEventListener('click', openPrompt));
    $('appPromptNo').addEventListener('click', closePrompt);
    prompt.addEventListener('click', e => { if (e.target === prompt) closePrompt(); });
    $('appPromptYes').addEventListener('click', () => {
        closePrompt();
        closeModal();
        exitFocus();
        window.location.href = DATA.appUrl || '/';
    });
    document.addEventListener('keydown', e => {
        if (e.key !== 'Escape') return;
        if (prompt.classList.contains('show')) closePrompt();
        else if (lb.classList.contains('show')) closeLb();
        else if (modal.classList.contains('show')) closeModal();
        else if (focused) exitFocus();
    });
    document.addEventListener('keydown', e => {
        if (lb.classList.contains('show')) { if (e.key === 'ArrowLeft') lbGo(-1); else if (e.key === 'ArrowRight') lbGo(1); }
        else if (modal.classList.contains('show')) { if (e.key === 'ArrowLeft') showSlide(idx - 1); else if (e.key === 'ArrowRight') showSlide(idx + 1); }
    });


    // ── "See <barangay>" cards (click = full details modal with photo slider) ──
    (function () {
        const grid = $('bpCards'); if (!grid) return;
        const here = k => pool[k].filter(i => pageBid === null || String(i.barangay_id) === String(pageBid)).map(i => ({ it: i, k: k }));
        let all = [];
        let tab = 'all';
        function build() { all = [].concat(here('spots'), here('services'), here('products')); document.querySelectorAll('.bp-tab').forEach(b => { const k = b.dataset.tab; b.querySelector('b').textContent = k === 'all' ? all.length : all.filter(x => x.k === k).length; }); }
        function render() {
            const list = all.filter(x => tab === 'all' || x.k === tab);
            grid.innerHTML = list.length ? list.map((x, n) => {
                const t = TYPES[x.k], img = x.it.image_url;
                return `<button type="button" class="bp-card" data-n="${n}">
                    <span class="bp-card-img" style="${img ? `background-image:url('${esc(img).replace(/'/g, '%27')}')` : ''}">${img ? '' : `<i class="bi bi-${t.icon}"></i>`}<span class="bp-card-badge" style="background:${t.color}">${t.label}</span></span>
                    <span class="bp-card-name">${esc(x.it.name)}</span>${x.it.rating_count ? `<span class="bp-card-rate"><i class="bi bi-star-fill"></i> ${Number(x.it.rating_avg).toFixed(1)} <em>(${x.it.rating_count})</em></span>` : ''}</button>`;
            }).join('') : '<div class="bp-empty">Nothing listed here yet — check back soon.</div>';
            grid._list = list;
        }
        build();
        document.querySelectorAll('.bp-tab').forEach(b => {
            const k = b.dataset.tab;
            b.addEventListener('click', () => { tab = k; document.querySelectorAll('.bp-tab').forEach(x => x.classList.toggle('on', x === b)); render(); });
        });
        grid.addEventListener('click', e => {
            const c = e.target.closest('.bp-card'); if (!c) return;
            const x = grid._list[parseInt(c.dataset.n, 10)]; if (!x) return;
            current = { it: x.it, k: x.k }; openModal();
        });
        window.__bpRefresh = () => { build(); render(); };
        render();
    })();

    updateCounts();
})();

window.__bpInit && window.__bpInit();

// ═══ INTERACTIVE LAYER: progress bar, section dots, back-to-top, card spotlight, magnetic buttons, parallax ═══
(function () {
    const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const bar = document.getElementById('fxProgress'), topBtn = document.getElementById('fxTop');
    const navLinks = Array.prototype.slice.call(document.querySelectorAll('#navLinks a'));
    navLinks.forEach(a => a.addEventListener('click', e => {
        const h = a.getAttribute('href') || ''; if (h.charAt(0) !== '#' || h.length < 2) return;
        const el = document.querySelector(h); if (!el) return; e.preventDefault();
        el.scrollIntoView({ behavior: 'smooth', block: a.getAttribute('href') === '#opol-map' ? 'start' : 'center' });
    }));
    if (topBtn) topBtn.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
    const medias = Array.prototype.slice.call(document.querySelectorAll('.hero-panel-photo-bg, .section-panel-photo-bg'));
    let ticking = false;
    function frame() {
        ticking = false;
        const y = window.scrollY, max = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
        if (bar) bar.style.transform = 'scaleX(' + Math.min(1, y / max) + ')';
        if (topBtn) topBtn.classList.toggle('show', y > 700);
        if (navLinks.length) {
            let cur = null; const mid = window.innerHeight * 0.5;
            navLinks.forEach(a => { const h = a.getAttribute('href') || ''; if (h.charAt(0) !== '#' || h.length < 2) return; const el = document.querySelector(h); if (el && el.getBoundingClientRect().top <= mid) cur = a; });
            navLinks.forEach(a => a.classList.toggle('on', a === cur));
        }
        if (!reduce && window.innerWidth > 900) {
            medias.forEach(m => {
                const w = m.closest('.stack-wrap'); if (!w) return;
                const p = (y - w.offsetTop) / Math.max(1, w.offsetHeight);
                m.style.setProperty('--py', Math.max(-40, Math.min(40, (0.5 - p) * 70)).toFixed(1) + 'px');
            });
        }
    }
    function onScroll() { if (!ticking) { ticking = true; requestAnimationFrame(frame); } }
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll);
    frame();

    if (window.matchMedia && window.matchMedia('(hover: hover)').matches && !reduce) {
        document.addEventListener('pointermove', e => {
            const card = e.target.closest && e.target.closest('.terrain-card, .spot-card');
            if (card) { const r = card.getBoundingClientRect(); card.style.setProperty('--mx', (e.clientX - r.left) + 'px'); card.style.setProperty('--my', (e.clientY - r.top) + 'px'); }
            const btn = e.target.closest && e.target.closest('.hero-actions .btn-primary, .hero-actions .btn-ghost, .app-band .btn-primary');
            document.querySelectorAll('.hero-actions .btn-primary, .hero-actions .btn-ghost').forEach(b => { if (b !== btn) { b.style.removeProperty('--tx'); b.style.removeProperty('--ty'); } });
            if (btn) { const r = btn.getBoundingClientRect(); btn.style.setProperty('--tx', ((e.clientX - r.left - r.width / 2) * 0.18).toFixed(1) + 'px'); btn.style.setProperty('--ty', ((e.clientY - r.top - r.height / 2) * 0.25).toFixed(1) + 'px'); }
        }, { passive: true });
    }
})();

// highlight the last word of the hero title in red (unless the title already has its own <em>)
(function () {
    const h = document.querySelector('.hero h1');
    if (!h || h.querySelector('em, .hl') || h.children.length) return;
    const t = h.textContent.trim().split(/\s+/);
    if (t.length < 2) return;
    const last = t.pop();
    h.innerHTML = '';
    h.appendChild(document.createTextNode(t.join(' ') + ' '));
    const s = document.createElement('span'); s.className = 'hl'; s.textContent = last; h.appendChild(s);
})();

// highlight the last word of every section title (Barabara) 
(function () {
    document.querySelectorAll('.section h2, .bm-text h2').forEach(h => {
        if (h.querySelector('em, .hl') || h.children.length) return;
        const t = h.textContent.trim().replace(/[.!?]+$/, '').split(/\s+/), tail = h.textContent.trim().match(/[.!?]+$/);
        if (t.length < 2) return;
        const last = t.pop();
        h.innerHTML = '';
        h.appendChild(document.createTextNode(t.join(' ') + ' '));
        const s = document.createElement('span'); s.className = 'hl'; s.textContent = last; h.appendChild(s);
        if (tail) h.appendChild(document.createTextNode(tail[0]));
    });
})();

// brand name pops in word by word (the logo itself is an animated image - nothing is drawn on top of it)
(function () {
    const brand = document.querySelector('.nav-brand'); if (!brand || brand.querySelector('.brand-text')) return;
    Array.prototype.slice.call(brand.childNodes).forEach(n => {
        if (n.nodeType === 3 && n.textContent.trim()) {
            const t = document.createElement('span'); t.className = 'brand-text';
            n.textContent.trim().split(/\s+/).forEach(w => { const s = document.createElement('span'); s.className = 'w'; s.textContent = w; t.appendChild(s); });
            brand.replaceChild(t, n);
        }
    });
})();

</script>
</body>
</html>