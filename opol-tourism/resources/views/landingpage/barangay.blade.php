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
        <a class="nl" href="{{ route('landing.news') }}"><i class="bi bi-newspaper"></i> News</a>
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
            <a href="{{ route('landing.news') }}" class="dropdown-item"><i class="bi bi-newspaper"></i> News</a>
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
    <figure class="bp-photo" id="bpPhoto"><div class="bp-herotitle">
        <div class="bp-crumb"><a href="{{ url('/') }}">Home</a> &gt; <span class="bp-name">{{ $barangay['name'] }}</span></div>
        <h1><button type="button" class="bp-h1btn" id="bpTitleBtn" aria-haspopup="listbox" title="Choose another barangay"><span class="bp-name">{{ $barangay['name'] }}</span><i class="bi bi-chevron-down"></i></button><div class="bp-title-menu" id="bpTitleMenu"></div></h1>
</div><figcaption><i class="bi bi-geo-alt-fill"></i> <span id="bpPhotoCap"></span></figcaption></figure>
    <section class="bp-hero">
        <div class="bp-hero-grid">
          <div class="bp-hero-text">
        <p class="bp-desc" id="bpDesc">{{ $barangay['description'] ?: ($barangay['name'] . ' is one of the barangays of Opol, Misamis Oriental. Browse its tourist spots, local services and products below, or explore them on the map.') }}</p>
        <button type="button" class="bp-more" id="bpMore" style="display:none">Read more <i class="bi bi-chevron-down"></i></button>
        <div class="bp-counts" id="bpCounts"></div>
          </div>
        </div>
    </section>

    <section class="bp-seesec" id="bpSecSpots"><h2>See</h2><div class="bp-cards" id="bpGridSpots"></div></section>
    <section class="bp-seesec" id="bpSecServices"><h2>Services</h2><div class="bp-cards" id="bpGridServices"></div></section>
    <section class="bp-seesec" id="bpSecProducts"><h2>Products</h2><div class="bp-cards" id="bpGridProducts"></div></section>
    <section class="bp-seesec" id="bpNone" style="display:none"><div class="bp-empty">Nothing listed here yet — check back soon.</div></section>

    <section class="bp-appcta">
        <div>
            <div><strong>Want to book or check in?</strong><span>Bookings, routes and check-ins are available in the Wonderful Opol app.</span></div>
            <a class="btn-primary" href="{{ url('/') }}#get-app"><i class="bi bi-qr-code"></i> Get the Tourist App</a>
        </div>
    </section>
<section class="bp-others" id="bpOthersSec">
        <div class="bp-others-in"><div class="bp-others-eyebrow">More like this</div><h2>Explore other barangays</h2><div class="bp-othgrid" id="bpOthers"></div></div>
    </section>
</main>

<footer class="footer">
    <div class="footer-row">
        <div class="footer-brand"><img src="{{ asset('storage/images/logo-opol-animated.webp') }}" alt="Opol Tourism" class="nav-brand-logo" onerror="if(!this.dataset.fb){this.dataset.fb=1;this.src='{{ asset('storage/images/logo_opol.png') }}';}else{this.style.display='none';this.nextElementSibling.style.display='inline-block';}"><span class="nav-brand-dot" style="display:none;"></span> Wonderful Opol</div>
        <div class="footer-links">
            <a href="{{ route('landing.news') }}">News</a>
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
                <div class="om-d-note"><i class="bi bi-box-arrow-up-right"></i> Opens Google Maps</div>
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


<script>
window.OPOL_PAGE = @json($pageData);
</script>
<script>
(function(){var nav=document.getElementById('mainNav');var f=function(){nav.classList.toggle('scrolled',window.scrollY>40)};window.addEventListener('scroll',f,{passive:true});f();
var b=document.getElementById('navSettingsBtn'),d=document.getElementById('navDropdown');if(b&&d){b.addEventListener('click',function(e){e.stopPropagation();var o=d.classList.toggle('open');b.classList.toggle('open',o);b.setAttribute('aria-expanded',o)});document.addEventListener('click',function(e){if(!d.contains(e.target)&&e.target!==b){d.classList.remove('open');b.classList.remove('open');b.setAttribute('aria-expanded','false')}})}})();
// ═══════════════════════════════════════════════════════════
//  BARANGAY PAGE (no map) — title picker switches the whole page on the spot,
//  cards open the full details modal, "Get Directions" opens Google Maps at the pin.
// ═══════════════════════════════════════════════════════════
(function () {
    const DATA = window.OPOL_PAGE || {};
    const pool = { spots: DATA.spots || [], services: DATA.services || [], products: DATA.products || [] };
    const barangays = DATA.barangays || [];
    const TYPES = {
        spots:    { one: 'spot',    label: 'Tourist Spot', title: 'Tourist Spots', color: '#EC1D23', icon: 'geo-alt-fill' },
        services: { one: 'service', label: 'Service',      title: 'Services',      color: '#28A9E2', icon: 'wrench' },
        products: { one: 'product', label: 'Product',      title: 'Products',      color: '#36B449', icon: 'bag' },
    };
    const $ = id => document.getElementById(id);
    function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
    function peso(n) { return '₱' + parseFloat(n).toLocaleString(); }
    let current = null, focused = false;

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
        $('omMRoute').style.display = (it.latitude && it.longitude) ? '' : 'none';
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

    // ── Directions: Google Maps at the pinned location ──
    $('omMRoute').addEventListener('click', () => {
        if (!current) return; const it = current.it;
        if (it.latitude && it.longitude) window.open('https://www.google.com/maps/dir/?api=1&destination=' + it.latitude + ',' + it.longitude, '_blank', 'noopener');
    });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') { if (lb.classList.contains('show')) closeLb(); else if (modal.classList.contains('show')) closeModal(); return; }
        if (lb.classList.contains('show')) { if (e.key === 'ArrowLeft') lbGo(-1); else if (e.key === 'ArrowRight') lbGo(1); }
        else if (modal.classList.contains('show')) { if (e.key === 'ArrowLeft') showSlide(idx - 1); else if (e.key === 'ArrowRight') showSlide(idx + 1); }
    });

    // ── Title picker: switch barangay (or All of Opol) without leaving the page ──
    const slugOf = n => String(n || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    let pageBid = (DATA.barangay && DATA.barangay.id != null) ? String(DATA.barangay.id) : null;
    const tBtn = $('bpTitleBtn'), tMenu = $('bpTitleMenu');
    if (tBtn && tMenu) {
        tMenu.innerHTML = '<button type="button" class="bp-title-opt" data-id=""><i class="bi bi-globe"></i> All of Opol</button>' + barangays.map(b => `<button type="button" class="bp-title-opt" data-id="${esc(b.id)}">${esc(b.name)}</button>`).join('');
        const sync = () => tMenu.querySelectorAll('.bp-title-opt').forEach(o => o.classList.toggle('on', o.dataset.id === (pageBid === null ? '' : String(pageBid))));
        tBtn.addEventListener('click', e => { e.stopPropagation(); tMenu.classList.toggle('show'); tBtn.classList.toggle('open', tMenu.classList.contains('show')); sync(); });
        document.addEventListener('click', () => { tMenu.classList.remove('show'); tBtn.classList.remove('open'); });
        tMenu.addEventListener('click', e => { const o = e.target.closest('.bp-title-opt'); if (!o) return; e.stopPropagation(); tMenu.classList.remove('show'); tBtn.classList.remove('open'); applyBrgy(o.dataset.id === '' ? null : o.dataset.id); });
    }
    function fitBio() {
        const d = $('bpDesc'), m = $('bpMore'); if (!d || !m) return;
        d.classList.remove('open'); m.style.display = 'none'; d.classList.remove('clamp');
        if (d.textContent.length > 520) { d.classList.add('clamp'); m.style.display = ''; m.innerHTML = 'Read more <i class="bi bi-chevron-down"></i>'; }
    }
    if ($('bpMore')) $('bpMore').addEventListener('click', () => { const d = $('bpDesc'), o = d.classList.toggle('open'); $('bpMore').innerHTML = o ? 'Show less <i class="bi bi-chevron-up"></i>' : 'Read more <i class="bi bi-chevron-down"></i>'; });
    function applyBrgy(id) {
        pageBid = id === null ? null : String(id);
        const cur = pageBid === null ? null : barangays.filter(b => String(b.id) === pageBid)[0];
        const name = cur ? cur.name : 'All of Opol';
        document.querySelectorAll('.bp-name').forEach(el => { el.textContent = name; });
        document.title = name + ' \u2014 Wonderful Opol';
        const d = $('bpDesc');
        if (d) {  d.dataset.nm = name; const txt = (cur && cur.description) ? cur.description : (cur ? cur.name + ' is a barangay of Opol, Misamis Oriental. Browse its tourist spots, local services and products below.' : 'Browse every tourist spot, local service and product across the barangays of Opol.');
            d.innerHTML = esc(txt).replace(/^(Fiesta|Festival|Patron|Patron saint|Founded|Population)\s*:/gmi, '<b>$1:</b>'); }
        const sel = x => pageBid === null ? true : String(x.barangay_id) === pageBid;
        const n = k => pool[k].filter(sel).length, c = $('bpCounts');
        if (c) c.innerHTML = '<span><i class="bi bi-geo-alt-fill" style="color:#EC1D23"></i> ' + n('spots') + ' tourist spot' + (n('spots') === 1 ? '' : 's') + '</span>' +
            '<span><i class="bi bi-wrench" style="color:#FDB515"></i> ' + n('services') + ' service' + (n('services') === 1 ? '' : 's') + '</span>' +
            '<span><i class="bi bi-bag" style="color:#36B449"></i> ' + n('products') + ' product' + (n('products') === 1 ? '' : 's') + '</span>';
        if (window.__bpRefresh) window.__bpRefresh();
        fitBio();
        try { const base = location.pathname.replace(/[^/]*\/?$/, ''); history.replaceState(null, '', base + (cur ? (cur.slug || slugOf(cur.name)) : 'all')); } catch (e) {}
    }

    // ── Sections: attractions / services / products, each with its own title ──
    (function () {
        const here = k => pool[k].filter(i => pageBid === null || String(i.barangay_id) === String(pageBid)).map(i => ({ it: i, k: k }));
        const nm = () => { const c = pageBid === null ? null : barangays.filter(b => String(b.id) === pageBid)[0]; return c ? c.name : null; };
        const SEC = {
            spots:    { sec: 'bpSecSpots',    grid: 'bpGridSpots',    title: n => n ? 'See ' + n : 'See Opol' },
            services: { sec: 'bpSecServices', grid: 'bpGridServices', title: n => n ? 'Services in ' + n : 'Services across Opol' },
            products: { sec: 'bpSecProducts', grid: 'bpGridProducts', title: n => n ? 'Products from ' + n : 'Products from Opol' },
        };
        function card(x, n) {
            const t = TYPES[x.k], img = x.it.image_url;
            return `<button type="button" class="bp-card" data-n="${n}">
                <span class="bp-card-img" style="${img ? `background-image:url('${esc(img).replace(/'/g, '%27')}')` : ''}">${img ? '' : `<i class="bi bi-${t.icon}"></i>`}</span>
                <span class="bp-card-name">${esc(x.it.name)}</span>${x.it.rating_count ? `<span class="bp-card-rate"><i class="bi bi-star-fill"></i> ${Number(x.it.rating_avg).toFixed(1)} <em>(${x.it.rating_count})</em></span>` : ''}</button>`;
        }
        function render() {
            Object.keys(SEC).forEach(k => {
                const s = SEC[k], sec = $(s.sec), grid = $(s.grid), list = here(k);
                sec.style.display = list.length ? '' : 'none';
                sec.querySelector('h2').textContent = s.title(nm());
                grid.innerHTML = list.map(card.bind(null)).join(''); grid._list = list;
            });
            const none = !['spots', 'services', 'products'].some(k => here(k).length);
            $('bpNone').style.display = none ? '' : 'none';
            // "More like this": the other barangays
            const others = barangays.filter(b => pageBid === null || String(b.id) !== pageBid);
            $('bpOthers').innerHTML = others.map(b => {
                const sp = pool.spots.concat(pool.products, pool.services).filter(i => String(i.barangay_id) === String(b.id) && i.image_url)[0];
                return `<button type="button" class="bp-oth" data-id="${esc(b.id)}"><span class="bp-oth-img" style="${sp ? `background-image:url('${esc(sp.image_url).replace(/'/g, '%27')}')` : ''}">${sp ? '' : '<i class="bi bi-geo-alt-fill"></i>'}</span><span class="bp-oth-name">${esc(b.name)}</span></button>`;
            }).join('');
            $('bpOthersSec').style.display = others.length ? '' : 'none';
        }
        Object.keys(SEC).forEach(k => $(SEC[k].grid).addEventListener('click', e => {
            const c = e.target.closest('.bp-card'); if (!c) return; const g = $(SEC[k].grid), x = g._list[parseInt(c.dataset.n, 10)]; if (x) { current = { it: x.it, k: x.k }; openModal(); }
        }));
        $('bpOthers').addEventListener('click', e => { const c = e.target.closest('.bp-oth'); if (!c) return; applyBrgy(c.dataset.id); window.scrollTo({ top: 0, behavior: 'smooth' }); });
        // ── Hero photo + "Famous attractions" (top-rated spots of the selected barangay) ──
        const photo = $('bpPhoto'); let bannerCur = null;
        function famous() {
            const src = [here('spots'), here('products'), here('services')].filter(l => l.length)[0] || [];
            const s = src.slice().sort((a, b) => (parseFloat(b.it.rating_avg) || 0) * Math.min(parseInt(b.it.rating_count, 10) || 0, 10) - (parseFloat(a.it.rating_avg) || 0) * Math.min(parseInt(a.it.rating_count, 10) || 0, 10) || (b.it.image_url ? 1 : 0) - (a.it.image_url ? 1 : 0));
            return s.slice(0, 3);
        }
        function renderFamous() {
            const f = famous(), withImg = f.filter(x => x.it.image_url)[0];
            if (photo) {
                const cur0 = pageBid === null ? null : barangays.filter(b => String(b.id) === pageBid)[0];
                const banners = DATA.banners || {}, slug = cur0 ? (cur0.slug || slugOf(cur0.name)) : 'all';
                const fixedUrl = banners[slug] || null;
                let imgs = f.filter(x => x.it.image_url);
                if (fixedUrl) imgs = [{ it: { image_url: fixedUrl, name: '' }, k: null }].concat(imgs);
                if (!imgs.length) {
                    const any = DATA.defaultBanner || (pool.spots.concat(pool.products, pool.services).filter(i => i.image_url)[0] || {}).image_url;
                    if (any) imgs = [{ it: { image_url: any, name: '' }, k: null }];
                }
                photo.style.display = '';
                document.body.classList.add('has-banner'); document.querySelector('.bp').style.paddingTop = '0';
                clearInterval(photo._t);
                photo.querySelectorAll('.bp-slide,.bp-dots').forEach(e => e.remove());
                const cap = $('bpPhotoCap'), capBox = cap.parentNode; let cur = 0;
                capBox.style.display = 'none'; bannerCur = null;
                if (imgs.length) {
                    imgs.forEach((x, n) => { const s = document.createElement('div'); s.className = 'bp-slide' + (n ? '' : ' on'); s.style.backgroundImage = "url('" + String(x.it.image_url).replace(/'/g, '%27') + "')"; photo.insertBefore(s, photo.firstChild); });
                    const slides = [].slice.call(photo.querySelectorAll('.bp-slide')).reverse();
                    const dots = document.createElement('div'); dots.className = 'bp-dots'; dots.innerHTML = imgs.length > 1 ? imgs.map((x, n) => '<button type="button" aria-label="Photo ' + (n + 1) + '"></button>').join('') : ''; photo.appendChild(dots);
                    const go = n => { cur = (n + imgs.length) % imgs.length; slides.forEach((s, q) => s.classList.toggle('on', q === cur)); [].forEach.call(dots.children, (d, q) => d.classList.toggle('on', q === cur)); const x = imgs[cur]; bannerCur = x.k ? x : null; capBox.style.display = x.k ? '' : 'none'; cap.textContent = x.it.name || ''; };
                    capBox.onclick = () => { if (bannerCur) { current = { it: bannerCur.it, k: bannerCur.k }; openModal(); } };
                    dots.addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; go([].indexOf.call(dots.children, b)); clearInterval(photo._t); start(); });
                    const start = () => { if (imgs.length > 1) photo._t = setInterval(() => go(cur + 1), 5000); };
                    go(0); start();
                }
            }
        }
        window.__bpRefresh = () => { render(); renderFamous(); };
        render(); renderFamous();
    })();

    applyBrgy(pageBid);
})();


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
<script>
// ═══ DETAILS WINDOW — colour/sticker by kind (spot / service / product) ═══
(function () {
    const badge = document.getElementById('omMBadge'), card = document.querySelector('#omModal .om-modal-card'); if (!badge || !card) return;
    function sync() { const t = (badge.textContent || '').toLowerCase(); card.dataset.kind = /service/.test(t) ? 'service' : (/product/.test(t) ? 'product' : 'spot'); }
    new MutationObserver(sync).observe(badge, { childList: true, characterData: true, subtree: true }); sync();
})();
</script>
</body>
</html>