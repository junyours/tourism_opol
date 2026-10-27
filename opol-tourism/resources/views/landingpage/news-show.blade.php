<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ isset($item) ? $item['title'] : 'News' }} — Wonderful Opol</title>

<link rel="preload" href="{{ asset('fonts/Montserrat.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('css/bootstrap-icons.min.css') }}">
<style>
@include('landingpage.partials.styles')
</style>
</head>
<body class="has-banner">
@php $pageTitle = $item['title']; @endphp
<div id="fxProgress"></div>
<nav class="nav" id="mainNav">
    <div class="nav-brand">
        <img src="{{ asset('storage/images/logo-opol-animated.webp') }}" alt="Opol Tourism" class="nav-brand-logo" onerror="if(!this.dataset.fb){this.dataset.fb=1;this.src='{{ asset('storage/images/logo_opol.png') }}';}else{this.style.display='none';this.nextElementSibling.style.display='inline-block';}">
        <span class="nav-brand-dot" style="display:none;"></span>
        Wonderful Opol
    </div>
    <div class="nav-links" id="navLinks">
        <a class="nl on" href="{{ route('landing.news') }}"><i class="bi bi-newspaper"></i> News</a>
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

<main class="np @if(!empty($item['image'])) has-photo @endif">
    @if(!empty($item['image']))<div class="np-banner" style="background-image:url('{{ $item['image'] }}')"></div>@endif
    <div class="np-wrap">
        <div class="np-crumb"><a href="{{ url('/') }}">Home</a> &gt; <a href="{{ route('landing.news') }}">News</a> &gt; {{ \Illuminate\Support\Str::limit($item['title'], 70) }}</div>
        <h1>{{ $item['title'] }}</h1>
        @if(!empty($item['date']))<div class="np-date">{{ $item['date'] }}</div>@endif
        <div class="np-body">{{ $item['description'] }}</div>
    </div>
    @if(count($related))
    <section class="np-more">
        <div class="np-more-in">
            <div class="g-eyebrow">More like this</div>
            <h2>Read related articles</h2>
            <div class="np-mgrid">
                @foreach($related as $n)
                    <a class="news-card" href="{{ $n['url'] }}">
                <span class="news-img" @if(!empty($n['image'])) style="background-image:url('{{ $n['image'] }}')" @endif></span>
                <h4>{{ $n['title'] }}</h4>
                @if(!empty($n['date']))<span class="news-date" style="margin:0">{{ $n['date'] }}</span>@endif
            </a>
                @endforeach
            </div>
        </div>
    </section>
    @endif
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
<script>
(function(){var nav=document.getElementById('mainNav');var f=function(){nav.classList.toggle('scrolled',window.scrollY>40)};window.addEventListener('scroll',f,{passive:true});f();
var b=document.getElementById('navSettingsBtn'),d=document.getElementById('navDropdown');if(b&&d){b.addEventListener('click',function(e){e.stopPropagation();var o=d.classList.toggle('open');b.classList.toggle('open',o);b.setAttribute('aria-expanded',o)});document.addEventListener('click',function(e){if(!d.contains(e.target)&&e.target!==b){d.classList.remove('open');b.classList.remove('open');b.setAttribute('aria-expanded','false')}})}})();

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
(function () {
    const h = document.querySelector('.np h1'); if (!h || h.children.length) return;
    const t = h.textContent.trim().replace(/\s+/g, ' ').split(' '); if (t.length < 2) return;
    const last = t.pop(); h.textContent = t.join(' ') + ' ';
    const s = document.createElement('span'); s.className = 'hl'; s.textContent = last; h.appendChild(s);
})();
</script>
</body>
</html>