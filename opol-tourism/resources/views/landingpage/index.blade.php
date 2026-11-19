<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Wonderful Opol — Coast, Highland, and Everything Between</title>
<meta name="description" content="Opol Tourism — coastal barangays, hinterland trails, and living culture in Misamis Oriental.">
<link rel="preload" href="{{ asset('fonts/Montserrat.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('css/bootstrap-icons.min.css') }}">
<style>
@include('landingpage.partials.styles')

</style>
</head>

<body>

<canvas id="particleField"></canvas>

@if(!empty($music['url']))
    {{-- Hidden audio element for the site's background music — the ONE
         track an admin has marked active via Content Manager. No native
         controls (the speaker button below is the only control surface);
         preload="auto" so it's ready to play the moment autoplay is
         attempted, without waiting on a user interaction to even start
         fetching it. --}}
    <audio id="bgMusicPlayer" src="{{ $music['url'] }}" loop preload="none" style="display:none;"></audio>
@endif

<nav class="nav" id="mainNav">
    <div class="nav-brand">
        <img src="{{ asset('storage/images/logo-opol-animated.webp') }}" alt="Opol Tourism" class="nav-brand-logo" onerror="if(!this.dataset.fb){this.dataset.fb=1;this.src='{{ asset('storage/images/logo_opol.png') }}';}else{this.style.display='none';this.nextElementSibling.style.display='inline-block';}">
        <span class="nav-brand-dot" style="display:none;"></span>
        Wonderful Opol
    </div>
    <div class="nav-links" id="navLinks">
        <a class="nl" href="#news"><i class="bi bi-newspaper"></i> News</a>
        <a class="nl" href="#barangays"><i class="bi bi-map"></i> Barangays</a>
        <a class="nl" href="#events"><i class="bi bi-calendar-event"></i> Events</a>
        <a class="nl" href="#about"><i class="bi bi-info-circle"></i> About</a>
        <a class="nl" href="#highlights"><i class="bi bi-images"></i> Highlights</a>
        <a class="nl" href="#spots"><i class="bi bi-geo-alt"></i> Spots</a>
        <a class="nl" href="#get-app"><i class="bi bi-qr-code"></i> Get the App</a>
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
            <a href="#news" class="dropdown-item"><i class="bi bi-newspaper"></i> News</a>
            <a href="#barangays" class="dropdown-item"><i class="bi bi-map"></i> Barangays</a>
            <a href="#about" class="dropdown-item"><i class="bi bi-info-circle"></i> About Opol</a>
            <a href="#highlights" class="dropdown-item"><i class="bi bi-images"></i> Highlights</a>
            <a href="#get-app" class="dropdown-item"><i class="bi bi-qr-code"></i> Get the App</a>
            <div class="dropdown-divider"></div>
            <a href="{{ route('login') }}" class="dropdown-item dropdown-item-muted"><i class="bi bi-gear"></i> Staff Portal</a>
        </div>
    </div>
</nav>

<div class="stack-wrap" style="height:130vh;">

@php
    // Uploaded video files are routed through /media/... (a Laravel route
    // that supports HTTP Range requests) instead of the raw /storage/...
    // URL. `php artisan serve` serves static files WITHOUT Range support,
    // which is exactly what breaks seeking (rewinding / skipping ahead)
    // in a <video>. The result is also host-relative, so it loads the same
    // whether the page was opened on 127.0.0.1 or the ngrok URL.
    // Non-video URLs (images, YouTube/Vimeo links) pass through untouched.
    $videoUrl = function ($url) {
        if (!$url || !preg_match('/\.(mp4|webm|mov|m4v)(\?.*)?$/i', $url)) return $url;
        $path = parse_url($url, PHP_URL_PATH) ?: '';
        return str_starts_with($path, '/storage/')
            ? '/media/' . substr($path, strlen('/storage/'))
            : $url;
    };

    $heroMediaType = $hero['media_type'] ?? 'none';
    $heroHasMedia  = !empty($hero['media_url']);
    $heroVideoIsBackground = $heroMediaType === 'video' && $heroHasMedia
        && preg_match('/\.(mp4|webm|mov|m4v)(\?.*)?$/i', $hero['media_url']);
    $heroHasMediaBg = $heroHasMedia && ($heroMediaType === 'image' || $heroVideoIsBackground);
@endphp

@if($heroMediaType === 'image' && $heroHasMedia)
    <div class="hero-sticky-media">
        <div class="hero-panel-photo-bg" style="background-image:url('{{ $hero['media_url'] }}');background-size:cover;background-position:center;"></div>
    </div>
@endif
@if($heroVideoIsBackground)
    <div class="hero-sticky-media">
        <video class="hero-bg-video" src="{{ $videoUrl($hero['media_url']) }}" autoplay muted loop playsinline preload="auto" data-hero-video></video>
        <div class="hero-bg-video-overlay"></div>
    </div>
@endif

<div class="stack-panel" id="panel1" style="z-index:1;@if($heroHasMediaBg) background:transparent; @endif">

@php
    // Same text-only / photo / video pattern as Hero, generalized so it
    // can be reused for About, Highlights, Spots, and Get the App too.
    // $sectionMedia is expected from the controller as e.g.
    // ['about' => ['media_type' => 'image', 'media_url' => '...'], ...].
    // Falls back to 'none' for any section the backend hasn't wired up
    // yet, so this template doesn't break before that migration lands.
    $sectionMediaData = $sectionMedia ?? [];

    $resolveSectionMedia = function ($key) use ($sectionMediaData, $videoUrl) {
        $entry = $sectionMediaData[$key] ?? [];
        $type  = $entry['media_type'] ?? 'none';
        $url   = $entry['media_url'] ?? null;
        $hasMedia  = !empty($url);
        $isVideoBg = $type === 'video' && $hasMedia
            && preg_match('/\.(mp4|webm|mov|m4v)(\?.*)?$/i', $url);
        return [
            'type'        => $type,
            'url'         => $videoUrl($url),
            'hasMedia'    => $hasMedia,
            'isVideoBg'   => $isVideoBg,
            // Text fields weren't originally part of this closure's
            // output at all (it only ever handled media) — passed
            // through now so section headings can be admin-edited too.
            'eyebrow'     => $entry['eyebrow'] ?? '',
            'title'       => $entry['title'] ?? '',
            'description' => $entry['description'] ?? '',
        ];
    };
@endphp

<section class="hero">
    <div class="hero-eyebrow"><i class="bi bi-compass"></i> {{ $hero['eyebrow'] ?? 'Misamis Oriental, Philippines' }}</div>
    <h1>{{ $hero['title'] ?? 'Coast, plains, and hinterland — all one municipality.' }}</h1>
    @if(!empty($hero['subtitle']))
        <p class="hero-sub">{{ $hero['subtitle'] }}</p>
    @endif
    <div class="hero-actions">
        <a href="#get-app" class="btn-primary"><i class="bi bi-qr-code"></i> Get the Tourist App</a>
        <a href="#barangays" class="btn-ghost"><i class="bi bi-map"></i> Explore Opol</a>
        @if($heroMediaType === 'video' && $heroHasMedia && !$heroVideoIsBackground)
            <a href="javascript:void(0)" class="btn-ghost" onclick="openVideoLightbox('{{ $videoUrl($hero['media_url']) }}', 'Opol')"><i class="bi bi-play-circle"></i> Watch Video</a>
        @else
            <a href="#highlights" class="btn-ghost"><i class="bi bi-images"></i> See the Highlights</a>
        @endif
    </div>
</section>
</div>
</div>

<section class="glance" id="glance"><div class="glance-in"><div class="g-eyebrow">Wonderful Opol</div><h2>Opol at a glance</h2>
<div class="stats">
    <div class="stat-item reveal">
        <div class="stat-val mono" data-count="{{ $stats['total_spots'] }}">0</div>
        <div class="stat-lbl">Tourist Spots</div>
    </div>
    <div class="stat-item reveal reveal-delay-1">
        <div class="stat-val mono" data-count="{{ $stats['total_visits'] }}">0</div>
        <div class="stat-lbl">Recorded Visits</div>
    </div>
    <div class="stat-item reveal reveal-delay-2">
        <div class="stat-val mono" data-count="{{ $stats['total_guides'] }}">0</div>
        <div class="stat-lbl">Local Guides</div>
    </div>
    <div class="stat-item reveal reveal-delay-3">
        <div class="stat-val mono" data-decimal="{{ $stats['avg_rating'] }}">0.0</div>
        <div class="stat-lbl">Avg. Guide Rating</div>
    </div>
</div>
</div></section>

@php
    $newsList = collect($news ?? [])->values();
    $nf = $newsList->first();
    $nr = $newsList->slice(1, 3);
@endphp
@if($nf)
<section class="news-sec" id="news">
    <div class="news-in">
        <div class="news-top">
            <div><div class="news-eyebrow">News Updates</div><h2>What's happening now</h2></div>
            <a class="news-all" href="{{ route('landing.news') }}">View all</a>
        </div>
        <article class="news-feat">
            <a class="news-img" href="{{ $nf['url'] }}" @if(!empty($nf['image'])) style="background-image:url('{{ $nf['image'] }}')" @endif aria-label="{{ $nf['title'] }}"></a>
            <div>
                <span class="news-tag">{{ $nf['tag'] ?: 'Featured news' }}</span>
                <h3><a href="{{ $nf['url'] }}">{{ $nf['title'] }}</a></h3>
                @if(!empty($nf['date']))<div class="news-date">{{ $nf['date'] }}</div>@endif
                <p class="news-ex">{{ $nf['excerpt'] }}</p>
                <a class="news-btn" href="{{ $nf['url'] }}">Read more</a>
            </div>
        </article>
        @if($nr->count())
        <div class="news-grid">
            @foreach($nr as $n)
            <a class="news-card" href="{{ $n['url'] }}">
                <span class="news-img" @if(!empty($n['image'])) style="background-image:url('{{ $n['image'] }}')" @endif></span>
                <h4>{{ $n['title'] }}</h4>
                @if(!empty($n['date']))<span class="news-date" style="margin:0">{{ $n['date'] }}</span>@endif
            </a>
            @endforeach
        </div>
        @endif
    </div>
</section>
@endif

{{-- ═══ BARANGAY MAP — hover a barangay to see its name, click for details; "Show on the Opol Map" filters the map below ═══ --}}
<section class="bm-section" id="barangays">
    <div class="bm-wrap">
        <div class="bm-text">
            <h2>Explore Opol!</h2>
            <p class="section-lede">See the wonders of each barangay in Opol. Click on the map to find out more.</p>
        </div>
        <div class="bm-mapcard" id="bmMapCard">
            <svg id="bmSvg" viewBox="-40 -40 1080 360" preserveAspectRatio="xMidYMid meet" role="img" aria-label="Map of the barangays of Opol">
                <text x="40" y="290" class="bm-sea">Macajalar Bay</text>
                <g id="bmG"><path class="bm-p" data-name="Awang" data-cx="675" data-cy="66" d="M636.1 15.4L688.4 26.7L776.7 44.6L763.4 78.4L777.4 88.5L778.4 104.9L789.1 115.7L765.0 124.7L728.7 113.3L705.0 121.0L671.6 101.2L613.8 107.6L561.8 7.5L590.1 7.0L616.8 10.5L636.1 15.4Z"/><path class="bm-p" data-name="Bagocboc" data-cx="529" data-cy="141" d="M588.1 241.7L589.7 260.0L584.6 272.2L571.9 280.4L560.3 279.0L551.0 276.2L550.2 273.7L553.2 268.9L557.8 265.0L559.6 259.5L557.4 256.2L552.1 258.1L547.2 263.9L535.1 270.0L523.8 272.2L510.5 267.6L504.1 259.1L505.4 250.2L513.4 246.7L519.1 241.1L518.7 237.2L513.1 233.7L506.2 232.9L498.7 229.8L495.8 226.2L497.7 218.2L503.2 210.9L505.8 202.2L503.7 197.8L497.4 196.4L491.0 199.0L479.0 197.8L461.9 190.8L462.6 185.4L460.8 183.9L455.7 185.9L445.5 158.8L463.1 153.0L449.0 130.0L451.6 113.9L443.5 86.6L451.7 82.5L450.8 71.1L458.4 69.0L465.3 58.2L470.1 45.0L485.5 32.2L513.2 25.7L513.7 9.4L519.8 0.9L561.8 7.5L613.8 107.6L602.6 220.4L583.5 220.6L580.8 229.7L588.1 241.7Z"/><path class="bm-p" data-name="Barra" data-cx="961" data-cy="217" d="M996.8 210.4L1000.0 223.9L992.4 231.8L975.8 237.5L961.1 237.2L947.9 238.8L944.9 241.3L936.4 234.2L927.9 222.3L921.5 211.1L921.7 205.8L975.9 193.0L996.8 210.4Z"/><path class="bm-p" data-name="Bonbon" data-cx="921" data-cy="103" d="M909.8 105.7L909.8 101.8L909.9 96.8L932.9 97.1L930.2 107.1L909.8 110.0L909.8 105.7ZM933.2 97.2L933.8 97.3L934.5 97.3L934.3 97.3L932.9 97.1L933.2 97.2Z"/><path class="bm-p" data-name="Cauyonan" data-cx="158" data-cy="158" d="M106.7 187.9L86.8 165.8L41.9 100.1L261.5 100.9L254.7 116.9L265.7 131.7L259.8 132.6L258.5 146.7L250.1 144.3L272.3 166.2L273.5 185.9L266.6 195.8L256.7 197.7L248.6 200.4L247.6 202.1L249.9 206.2L253.8 210.0L249.7 214.5L240.4 216.5L235.3 212.2L237.9 204.4L232.9 201.8L223.7 206.2L215.3 206.1L213.2 201.5L208.8 197.2L205.1 196.0L205.4 192.2L209.5 188.2L208.0 183.6L201.9 181.4L194.6 181.5L191.0 183.8L183.3 185.4L176.8 185.3L176.1 181.6L181.8 176.8L185.3 166.3L184.1 157.0L177.9 153.6L170.8 158.3L163.7 158.8L161.5 155.0L157.5 154.3L154.5 157.2L146.0 156.1L137.7 151.7L131.5 154.1L131.4 161.6L130.0 169.2L128.0 171.8L121.1 173.7L113.7 173.7L107.5 179.8L106.7 187.9Z"/><path class="bm-p" data-name="Igpit" data-cx="928" data-cy="184" d="M896.5 206.1L884.0 199.5L879.9 183.7L887.3 183.5L908.9 167.1L927.9 161.2L950.9 163.9L975.9 193.0L921.7 205.8L896.5 206.1Z"/><path class="bm-p" data-name="Limonda" data-cx="143" data-cy="62" d="M41.9 100.1L0.0 49.4L74.2 25.6L197.1 22.9L285.2 23.6L275.4 30.2L258.4 61.7L256.3 88.1L261.5 100.9L41.9 100.1Z"/><path class="bm-p" data-name="Luyongbonbon" data-cx="933" data-cy="87" d="M926.4 78.3L941.5 81.9L952.1 84.6L956.7 90.5L952.1 95.5L937.1 98.5L909.9 96.8L909.6 74.6L926.4 78.3Z"/><path class="bm-p" data-name="Malanang" data-cx="758" data-cy="162" d="M810.4 194.1L798.9 198.5L789.5 195.5L780.6 196.2L777.9 200.1L769.2 201.9L760.0 200.4L751.3 201.6L748.8 204.7L745.5 205.5L743.5 203.4L738.1 203.6L732.9 205.8L723.1 204.7L715.3 201.1L699.0 204.5L685.1 212.8L669.5 217.6L662.6 215.9L657.6 216.3L657.7 218.7L648.4 219.7L636.0 218.7L624.3 220.0L621.3 222.6L614.0 223.3L602.6 220.4L613.8 107.6L671.6 101.2L705.0 121.0L728.7 113.3L765.0 124.7L789.1 115.7L801.3 127.7L811.6 122.1L823.7 128.5L832.1 126.2L841.5 131.7L855.1 147.0L913.4 126.8L879.9 183.7L859.0 182.7L847.6 180.7L844.5 178.7L839.0 179.4L834.8 182.5L828.5 183.0L824.3 180.5L816.6 185.2L810.4 194.1Z"/><path class="bm-p" data-name="Nangcaon" data-cx="324" data-cy="124" d="M329.0 207.9L316.5 206.3L304.0 198.8L294.7 202.7L294.6 215.5L291.5 227.4L287.5 230.5L280.3 222.5L274.7 208.8L271.1 188.8L272.3 166.2L250.1 144.3L258.5 146.7L259.8 132.6L265.7 131.7L254.7 116.9L261.5 100.9L256.3 88.1L258.4 61.7L275.4 30.2L284.1 25.7L287.4 21.8L286.8 19.1L294.3 18.0L305.0 19.2L326.3 25.4L344.2 32.4L369.3 37.4L384.7 37.1L392.6 44.0L384.0 60.5L397.9 83.8L396.9 105.6L349.8 103.7L330.2 116.5L331.4 148.2L360.9 165.4L352.6 179.7L343.6 184.5L336.5 182.6L328.0 182.4L323.9 184.1L325.4 189.4L331.6 194.7L333.1 202.6L329.0 207.9Z"/><path class="bm-p" data-name="Patag" data-cx="838" data-cy="96" d="M776.7 44.6L909.6 74.6L908.4 101.1L909.6 116.7L913.4 126.8L855.1 147.0L839.6 131.0L830.2 125.4L823.7 128.5L811.6 122.1L801.3 127.7L778.4 104.9L777.4 88.5L763.4 78.4L776.7 44.6Z"/><path class="bm-p" data-name="Poblacion" data-cx="920" data-cy="117" d="M909.8 110.0L930.2 107.1L929.5 123.1L913.4 126.8L909.8 110.0Z"/><path class="bm-p" data-name="Taboc" data-cx="915" data-cy="153" d="M950.9 163.9L926.8 161.4L907.7 167.3L887.3 183.5L879.9 183.7L913.4 126.8L929.5 123.1L930.3 132.6L936.7 144.9L950.9 163.9Z"/><path class="bm-p" data-name="Tingalan" data-cx="424" data-cy="116" d="M471.9 195.2L472.2 203.7L466.8 212.5L450.0 214.2L433.0 207.7L414.6 198.4L407.0 192.5L398.9 188.4L395.8 188.8L391.0 193.9L387.8 200.4L387.5 210.8L390.5 218.2L390.7 226.5L388.0 230.0L383.9 231.9L381.1 230.7L378.5 225.1L377.8 218.9L372.2 212.7L365.4 210.5L359.7 202.1L359.0 193.2L355.8 184.0L352.3 180.8L353.1 174.4L360.9 165.4L331.4 148.2L328.7 122.6L329.8 108.4L332.9 104.1L347.3 103.0L363.4 105.7L381.9 107.1L396.9 105.6L397.9 83.8L384.0 60.5L392.1 42.1L420.8 23.8L454.4 10.0L491.7 0.0L519.8 0.9L513.7 9.4L513.2 25.7L483.7 33.3L469.4 44.0L467.2 54.0L461.1 64.4L450.8 71.1L451.7 82.5L443.5 86.6L451.6 113.9L449.0 130.0L463.1 153.0L445.5 158.8L455.7 185.9L459.5 182.6L461.3 184.1L461.9 190.8L471.9 195.2Z"/></g>
            </svg>
            <div class="bm-tag" id="bmTag" hidden></div>
        </div>
    </div>
    <div class="bm-pop" id="bmPop" hidden role="dialog" aria-modal="true" aria-labelledby="bmName">
        <div class="bm-pop-card">
            <button type="button" class="bm-pop-x" id="bmPopX" aria-label="Close"><i class="bi bi-x-lg"></i></button>
            <div class="bm-pop-img" id="bmImg"><i class="bi bi-image"></i></div>
            <div class="bm-pop-body">
                <div class="bm-pop-eyebrow">Barangay</div>
                <h3 class="bm-pop-name" id="bmName"></h3>
                <p class="bm-pop-desc" id="bmDesc"></p>
                <div class="bm-counts" id="bmCounts"></div>
                <div class="bm-pop-top" id="bmTop"></div>
                <button type="button" class="btn-primary bm-go" id="bmGo"><i class="bi bi-arrow-right-circle"></i> Explore this barangay</button>
            </div>
        </div>
    </div>
</section>

<div class="stack-wrap" style="height:100vh;">
@php $eventsMedia = $resolveSectionMedia('events'); @endphp

@if($eventsMedia['type']==='image' && $eventsMedia['hasMedia'])
    <div class="hero-sticky-media" style="z-index:2;">
        <div class="section-panel-photo-bg" style="background-image:url('{{ $eventsMedia['url'] }}');background-size:cover;background-position:center;"></div>
    </div>
@endif
@if($eventsMedia['isVideoBg'])
    <div class="hero-sticky-media" style="z-index:2;">
        <video class="section-bg-video" src="{{ $eventsMedia['url'] }}" muted loop playsinline preload="none" data-lazy-video></video>
        <div class="section-bg-video-overlay-flat"></div>
    </div>
@endif

<div class="stack-panel" id="panel2" style="z-index:2;@if(($eventsMedia['type']==='image' || $eventsMedia['isVideoBg']) && $eventsMedia['hasMedia']) background:transparent; @endif">

<section class="section" id="events">
    <div class="section-eyebrow">{{ $eventsMedia['eyebrow'] }}</div>
    <h2>{{ $eventsMedia['title'] }}</h2>
    <p class="section-lede">
        @if($events->count() > 0)
            {{ $events->count() }} ongoing or upcoming {{ Str::plural('event', $events->count()) }} — tap a card for details.
        @else
            Nothing on the calendar right now — check back soon.
        @endif
    </p>

    @if($events->isEmpty())
        <p style="color:var(--mist);">No events or activities right now — check back soon.</p>
    @else
        <div class="ev-grid reveal" id="evGrid">
            @foreach($events as $i => $ev)
            <div class="ev-card" data-index="{{ $i }}" data-name="{{ $ev['name'] }}" data-start="{{ \Carbon\Carbon::parse($ev['start_date'])->toIso8601String() }}" data-end="{{ !empty($ev['end_date']) ? \Carbon\Carbon::parse($ev['end_date'])->endOfDay()->toIso8601String() : '' }}" role="button" tabindex="0">
                <div class="ev-img">
                    @if($ev['poster_url'])<img src="{{ $ev['poster_url'] }}" alt="{{ $ev['name'] }}" loading="lazy" decoding="async" onerror="this.style.display='none';">@endif
                    <i class="bi bi-calendar-event"></i>
                </div>
                <div class="event-card-badges">
                    <span class="event-badge event-badge-type event-badge-{{ $ev['type'] }}">{{ $ev['type_label'] }}</span>
                    <span class="event-badge event-badge-status event-badge-status-{{ strtolower($ev['status']) }}">{{ $ev['status'] }}</span>
                </div>
                <div class="ev-cap"><b>{{ $ev['name'] }}</b><span><i class="bi bi-calendar3"></i> {{ \Carbon\Carbon::parse($ev['start_date'])->format('M j') }}@if($ev['location']) · {{ $ev['location'] }}@endif</span></div>
            </div>
            @endforeach
        </div>
        <div class="carousel-wrap reveal" id="eventsCarouselWrap">
            <button class="carousel-arrow carousel-arrow-left" onclick="eventsCarouselMove(-1)" aria-label="Previous"><i class="bi bi-chevron-left"></i></button>
            <div class="carousel-track" id="eventsCarouselTrack">
                @foreach($events as $i => $ev)
                <div class="carousel-card" data-index="{{ $i }}" onclick="eventsCardClick({{ $i }})">
                    @if($ev['poster_url'])
                        <img src="{{ $ev['poster_url'] }}" alt="{{ $ev['name'] }}" loading="lazy" decoding="async" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                        <div class="carousel-fallback" style="display:none;"><i class="bi bi-calendar-event"></i></div>
                    @else
                        <div class="carousel-fallback"><i class="bi bi-calendar-event"></i></div>
                    @endif
                    <div class="event-card-badges">
                        <span class="event-badge event-badge-type event-badge-{{ $ev['type'] }}">{{ $ev['type_label'] }}</span>
                        <span class="event-badge event-badge-status event-badge-status-{{ strtolower($ev['status']) }}">{{ $ev['status'] }}</span>
                    </div>
                    <div class="carousel-caption">
                        <div class="carousel-caption-title">{{ $ev['name'] }}</div>
                        <div class="carousel-caption-desc"><i class="bi bi-calendar3"></i> {{ \Carbon\Carbon::parse($ev['start_date'])->format('M j') }}@if($ev['location']) · {{ $ev['location'] }}@endif</div>
                    </div>
                </div>
                @endforeach
            </div>
            <button class="carousel-arrow carousel-arrow-right" onclick="eventsCarouselMove(1)" aria-label="Next"><i class="bi bi-chevron-right"></i></button>
        </div>
        <div class="carousel-dots" id="eventsCarouselDots">
            @foreach($events as $i => $ev)
                <button class="carousel-dot {{ $i === 0 ? 'active' : '' }}" onclick="eventsCarouselGoTo({{ $i }})" aria-label="Go to slide {{ $i + 1 }}"></button>
            @endforeach
        </div>
    @endif
</section>

</div>
</div>

<div class="stack-wrap" style="height:130vh;">
@php $aboutMedia = $resolveSectionMedia('about'); @endphp

@if($aboutMedia['type']==='image' && $aboutMedia['hasMedia'])
    <div class="hero-sticky-media" style="z-index:3;">
        <div class="section-panel-photo-bg" style="background-image:url('{{ $aboutMedia['url'] }}');background-size:cover;background-position:center;"></div>
    </div>
@endif
@if($aboutMedia['isVideoBg'])
    <div class="hero-sticky-media" style="z-index:3;">
        <video class="section-bg-video" src="{{ $aboutMedia['url'] }}" muted loop playsinline preload="none" data-lazy-video></video>
        <div class="section-bg-video-overlay-flat"></div>
    </div>
@endif

<div class="stack-panel" id="panel3" style="z-index:3;@if(($aboutMedia['type']==='image' || $aboutMedia['isVideoBg']) && $aboutMedia['hasMedia']) background:transparent; @endif">

<section class="section" id="about">
    <div class="section-eyebrow">{{ $aboutMedia['eyebrow'] }}</div>
    <h2>{{ $aboutMedia['title'] }}</h2>
    <div class="about-copy reveal">
        @if($aboutMedia['description'])
            {!! nl2br(e($aboutMedia['description'])) !!}
        @else
        <p>Opol sits along <strong>Macajalar Bay</strong> in Misamis Oriental, but the bay is only one edge of it. Moving inland, the terrain flattens into <strong>farmland and residential plains</strong>, then rises again through <strong>hinterland barangays</strong> in the highlands — three genuinely different landscapes inside one municipality.</p>
        <p>This app is how it's actually tracked: <strong>real check-ins</strong> at real attractions across all three terrains, <strong>rated tour guides</strong> you can book directly, and packages built around what's genuinely here.</p>
        @endif
    </div>
    <div class="terrain-grid">
        @foreach($terrainCards as $i => $card)
        <div class="terrain-card reveal reveal-delay-{{ $i }}">
            <div class="terrain-icon"><i class="bi {{ $card['icon'] }}"></i></div>
            <h4>{{ $card['title'] }}</h4>
            <p>{{ $card['description'] }}</p>
        </div>
        @endforeach
    </div>
</section>

</div>
</div>

<div class="stack-wrap" style="height:130vh;">
@php $highlightsMedia = $resolveSectionMedia('highlights'); @endphp

@if($highlightsMedia['type']==='image' && $highlightsMedia['hasMedia'])
    <div class="hero-sticky-media" style="z-index:4;">
        <div class="section-panel-photo-bg" style="background-image:url('{{ $highlightsMedia['url'] }}');background-size:cover;background-position:center;"></div>
    </div>
@endif
@if($highlightsMedia['isVideoBg'])
    <div class="hero-sticky-media" style="z-index:4;">
        <video class="section-bg-video" src="{{ $highlightsMedia['url'] }}" muted loop playsinline preload="none" data-lazy-video></video>
        <div class="section-bg-video-overlay-flat"></div>
    </div>
@endif

<div class="stack-panel" id="panel4" style="z-index:4;@if(($highlightsMedia['type']==='image' || $highlightsMedia['isVideoBg']) && $highlightsMedia['hasMedia']) background:transparent; @endif">

<section class="section" id="highlights">
    <div class="section-eyebrow">{{ $highlightsMedia['eyebrow'] }}</div>
    <h2>{{ $highlightsMedia['title'] }}</h2>
    @if(!empty($highlightsMedia['description']))
    <p class="section-lede">{{ $highlightsMedia['description'] }}</p>
    @endif

    @php
        $carouselItems = $highlights->take(12)->map(function ($item) use ($videoUrl) {
            // Uploaded videos go through the Range-capable /media route so
            // the lightbox player's seek bar (rewind / skip ahead) works.
            $item['url'] = $videoUrl($item['url']);

            $thumb = ['type' => 'generic', 'src' => null];
            if ($item['media_type'] === 'image') {
                $thumb = ['type' => 'image', 'src' => $item['url']];
            } elseif (preg_match('/\.(mp4|webm|mov|m4v)(\?.*)?$/i', $item['url'])) {
                $thumb = ['type' => 'video-frame', 'src' => $item['url']];
            } elseif (preg_match('/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([a-zA-Z0-9_-]{11})/', $item['url'], $m)) {
                $thumb = ['type' => 'image', 'src' => "https://img.youtube.com/vi/{$m[1]}/hqdefault.jpg"];
            }
            $item['thumb'] = $thumb;
            return $item;
        });
    @endphp

    @if($carouselItems->isEmpty())
        <p style="color:var(--mist);">Highlights are being curated — check back soon.</p>
    @else
        <div class="carousel-wrap reveal">
            <button class="carousel-arrow carousel-arrow-left" onclick="carouselMove(-1)" aria-label="Previous"><i class="bi bi-chevron-left"></i></button>
            <div class="carousel-track" id="carouselTrack">
                @foreach($carouselItems as $i => $item)
                <div class="carousel-card" data-index="{{ $i }}"
                     onclick="carouselCardClick({{ $i }}, {{ $item['media_type'] === 'video' ? 'true' : 'false' }}, '{{ $item['url'] }}', '{{ addslashes($item['title']) }}')">
                    @if($item['thumb']['type'] === 'image')
                        <img src="{{ $item['thumb']['src'] }}" alt="{{ $item['title'] }}" loading="lazy" decoding="async" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                        <div class="carousel-fallback" style="display:none;"><i class="bi bi-image"></i></div>
                    @elseif($item['thumb']['type'] === 'video-frame')
                        <video src="{{ $item['thumb']['src'] }}" preload="metadata" muted playsinline></video>
                        <div class="carousel-play-badge"><i class="bi bi-play-fill"></i></div>
                    @else
                        <div class="carousel-fallback"><i class="bi bi-play-circle-fill"></i></div>
                    @endif
                    <div class="carousel-caption">
                        <div class="carousel-caption-title">{{ $item['title'] }}</div>
                        @if(!empty($item['description']))
                            <div class="carousel-caption-desc">{{ $item['description'] }}</div>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
            <button class="carousel-arrow carousel-arrow-right" onclick="carouselMove(1)" aria-label="Next"><i class="bi bi-chevron-right"></i></button>
        </div>
        <div class="carousel-dots" id="carouselDots">
            @foreach($carouselItems as $i => $item)
                <button class="carousel-dot {{ $i === 0 ? 'active' : '' }}" onclick="carouselGoTo({{ $i }})" aria-label="Go to slide {{ $i + 1 }}"></button>
            @endforeach
        </div>
    @endif
</section>

</div>
</div>

<div class="stack-wrap" style="height:130vh;">
@php $spotsMedia = $resolveSectionMedia('spots'); @endphp

@if($spotsMedia['type']==='image' && $spotsMedia['hasMedia'])
    <div class="hero-sticky-media" style="z-index:5;">
        <div class="section-panel-photo-bg" style="background-image:url('{{ $spotsMedia['url'] }}');background-size:cover;background-position:center;"></div>
    </div>
@endif
@if($spotsMedia['isVideoBg'])
    <div class="hero-sticky-media" style="z-index:5;">
        <video class="section-bg-video" src="{{ $spotsMedia['url'] }}" muted loop playsinline preload="none" data-lazy-video></video>
        <div class="section-bg-video-overlay-flat"></div>
    </div>
@endif

<div class="stack-panel" id="panel5" style="z-index:5;@if(($spotsMedia['type']==='image' || $spotsMedia['isVideoBg']) && $spotsMedia['hasMedia']) background:transparent; @endif">

<section class="section" id="spots">
    <div class="section-eyebrow">{{ $spotsMedia['eyebrow'] }}</div>
    <h2>{{ $spotsMedia['title'] }}</h2>
    <p class="section-lede">{{ $spotsMedia['description'] }}</p>
    <div class="spots-slider reveal" id="spotsSlider">
    <button type="button" class="sp-arrow sp-prev" aria-label="Previous spots"><i class="bi bi-chevron-left"></i></button>
    <button type="button" class="sp-arrow sp-next" aria-label="Next spots"><i class="bi bi-chevron-right"></i></button>
    <div class="spots-viewport">
    <div class="spots-grid">
        @forelse($featuredSpots as $i => $spot)
        <div class="spot-card" data-id="{{ $spot->id }}">
            @if(!empty($spot->img))
                <img src="{{ $spot->img }}" alt="{{ $spot->name }}" loading="lazy" decoding="async" onerror="this.closest('.spot-card').style.display='none'">
            @else
                <div class="spot-ph">🏝️</div>
            @endif
            <div class="spot-overlay">
                <div class="spot-name">{{ $spot->name }}</div>
                @php $sr = $spotModal[$spot->id] ?? null; @endphp
                @if(!empty($sr['rating_count']))
                    <div class="spot-rate"><i class="bi bi-star-fill"></i> {{ number_format($sr['rating_avg'], 1) }} <span>({{ $sr['rating_count'] }} review{{ $sr['rating_count'] == 1 ? '' : 's' }})</span></div>
                @endif
                @if($spot->visit_count > 0)
                    <div class="spot-meta"><i class="bi bi-broadcast"></i> {{ number_format($spot->visit_count) }} visits logged</div>
                @else
                    <div class="spot-meta"><i class="bi bi-sparkle"></i> Newly listed</div>
                @endif
            </div>
        </div>
        @empty
        <p style="color:var(--mist);">Spots are being added — check back soon.</p>
        @endforelse
    </div>
    </div>
    <div class="sp-dots"></div>
    </div>
</section>

</div>
</div>

<section class="sep-band" aria-label="Get the app">
    <div class="sep-in">
        <div class="sep-eyebrow">Wonderful Opol</div>
        <h3>Found your spot? Take Opol with you.</h3>
        <p>Book local guides, check in at every spot and keep your own travel history, all in one app.</p>
        <a class="sep-btn" href="#get-app"><i class="bi bi-phone"></i> Get the app</a>
    </div>
</section>

<div class="stack-wrap" style="height:100vh;">

@php $appBandMedia = $resolveSectionMedia('get-app'); @endphp
@php $appCardMedia = $resolveSectionMedia('get-app-card'); @endphp

@if($appBandMedia['type']==='image' && $appBandMedia['hasMedia'])
    <div class="hero-sticky-media" style="z-index:6;">
        <div class="section-panel-photo-bg" style="background-image:url('{{ $appBandMedia['url'] }}');background-size:cover;background-position:center;"></div>
    </div>
@endif
@if($appBandMedia['isVideoBg'])
    <div class="hero-sticky-media" style="z-index:6;">
        <video class="section-bg-video" src="{{ $appBandMedia['url'] }}" muted loop playsinline preload="none" data-lazy-video></video>
        <div class="section-bg-video-overlay"></div>
    </div>
@endif

<div class="stack-panel" id="panel6" style="z-index:6;@if(($appBandMedia['type']==='image' || $appBandMedia['isVideoBg']) && $appBandMedia['hasMedia']) background:transparent; @endif">

<div class="app-band reveal" id="get-app">
    @if($appCardMedia['type']==='image' && $appCardMedia['hasMedia'])
        <div class="app-band-card-bg" style="background-image:url('{{ $appCardMedia['url'] }}');background-size:cover;background-position:center;"></div>
    @endif
    @if($appCardMedia['isVideoBg'])
        <video class="app-band-card-bg-video" src="{{ $appCardMedia['url'] }}" muted loop playsinline preload="none" data-lazy-video></video>
        <div class="app-band-card-bg-overlay"></div>
    @endif
    <div class="app-band-inner">
        <div class="app-copy">
            <div class="section-eyebrow" style="margin-bottom:12px;">{{ $appBandMedia['eyebrow'] }}</div>
            <h2>{{ $appBandMedia['title'] }}</h2>
            <p>{{ $appBandMedia['description'] }}</p>
            <div class="app-features">
                <div class="app-feature"><i class="bi bi-check-circle"></i> Book guides &amp; packages directly</div>
                <div class="app-feature"><i class="bi bi-check-circle"></i> QR check-in at every listed spot</div>
                <div class="app-feature"><i class="bi bi-check-circle"></i> Rate guides after your tour</div>
            </div>
        </div>
        <div class="app-qr-side">
            <a href="{{ $appDownloadUrl ?? url('/download') }}" class="app-qr-box" style="display:block;text-decoration:none;" title="Click to open the download link, or scan with your phone">
                @if($appQrSvg)
                    <img src="{{ $appQrSvg }}" alt="Scan or click to download the Wonderful Opol app" width="150" height="150">
                @else
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=300x300&data={{ urlencode($appDownloadUrl ?? url('/download')) }}" alt="Scan or click to download the Wonderful Opol app" width="150" height="150">
                @endif
            </a>
            <div class="app-qr-label"><strong>SCAN TO DOWNLOAD</strong>Wonderful Opol — Tourist App</div>
        </div>
    </div>
</div>

</div>
</div>

<div id="fxProgress"></div>
<button type="button" class="fx-top" id="fxTop" aria-label="Back to top"><i class="bi bi-arrow-up"></i></button>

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
window.OPOL_MAP = @json($brgyData ?? ['barangays' => []]);
window.OPOL_SPOTS = @json((object) ($spotModal ?? []), JSON_HEX_TAG);
</script>

<div class="video-lightbox" id="videoLightbox" onclick="closeVideoLightbox(event)">
    <div class="video-lightbox-inner">
        <button class="video-lightbox-close" onclick="closeVideoLightbox(event)"><i class="bi bi-x-lg"></i></button>
        <div id="videoLightboxFrame"></div>
    </div>
</div>

<div class="events-modal" id="eventsModal" onclick="closeEventsModal(event)">
    <div class="events-modal-inner">
        <button class="events-modal-close" onclick="closeEventsModal(event)"><i class="bi bi-x-lg"></i></button>
        <div id="eventsModalBody"></div>
    </div>
</div>

<script>
window.EVENTS_DATA = @json($events);
</script>

<footer class="footer">
    <div class="footer-row">
        <div class="footer-brand"><img src="{{ asset('storage/images/logo-opol-animated.webp') }}" alt="Opol Tourism" class="nav-brand-logo" onerror="if(!this.dataset.fb){this.dataset.fb=1;this.src='{{ asset('storage/images/logo_opol.png') }}';}else{this.style.display='none';this.nextElementSibling.style.display='inline-block';}"><span class="nav-brand-dot" style="display:none;"></span> Wonderful Opol</div>
        <div class="footer-links">
            <a href="#news">News</a>
            <a href="#barangays">Barangays</a>
            <a href="#about">About</a>
            <a href="#highlights">Highlights</a>
            <a href="#get-app">Get the App</a>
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
(function () {
    const track = document.getElementById('carouselTrack');
    if (!track) return;

    const cards = Array.from(track.querySelectorAll('.carousel-card'));
    const dots  = Array.from(document.querySelectorAll('.carousel-dot'));
    let activeIndex = 0;

    const wrap = document.querySelector('.carousel-wrap');

    function updateCarousel() {
        const n = cards.length;
        // Computed directly from the section's own CSS rules (max-width:
        // 1280px, padding: 6vw) rather than measuring wrap.offsetWidth —
        // that measurement was coming back far narrower than the section's
        // actual rendered width, which was the real cause of the cards
        // staying clustered/overlapping in the middle.
        const sidePadding = Math.max(24, window.innerWidth * 0.06);
        const containerWidth = Math.min(window.innerWidth, 1280) - sidePadding * 2;
        const cardHalf = (cards[0]?.offsetWidth || 250) / 2;
        const arrowSpace = 64;
        const spread = Math.max(130, containerWidth / 2 - cardHalf - arrowSpace);
        cards.forEach((card, i) => {
            let offset = i - activeIndex;
            if (offset > n / 2) offset -= n;
            if (offset < -n / 2) offset += n;

            const abs = Math.abs(offset);
            if (abs > 3) {
                card.style.opacity = '0';
                card.style.pointerEvents = 'none';
                card.style.zIndex = 0;
                return;
            }
            const translateX = offset * spread;
            const rotateY    = offset * -32;
            const translateZ = -abs * 90;
            const scale      = 1 - abs * 0.14;
            const opacity    = 1 - abs * 0.3;
            card.style.transform = `translateX(${translateX}px) translateZ(${translateZ}px) rotateY(${rotateY}deg) scale(${scale})`;
            card.style.opacity = String(Math.max(opacity, 0.15));
            card.style.zIndex = String(100 - abs);
            card.style.pointerEvents = 'auto';
        });
        dots.forEach((dot, i) => dot.classList.toggle('active', i === activeIndex));
    }

    window.carouselMove = function (direction) {
        activeIndex = (activeIndex + direction + cards.length) % cards.length;
        updateCarousel();
    };
    window.carouselGoTo = function (index) {
        activeIndex = index;
        updateCarousel();
    };
    window.carouselCardClick = function (index, isVideo, url, title) {
        if (index !== activeIndex) {
            activeIndex = index;
            updateCarousel();
            return;
        }
        if (isVideo) openVideoLightbox(url, title);
    };

    let startX = 0, isDragging = false, dragMoved = false;
    function dragStart(x) { startX = x; isDragging = true; dragMoved = false; }
    function dragEnd(x) {
        if (!isDragging) return;
        const diff = startX - x;
        if (Math.abs(diff) > 40) {
            dragMoved = true;
            carouselMove(diff > 0 ? 1 : -1);
        }
        isDragging = false;
    }

    track.addEventListener('touchstart', e => dragStart(e.touches[0].clientX), { passive: true });
    track.addEventListener('touchend', e => dragEnd(e.changedTouches[0].clientX));

    track.addEventListener('mousedown', e => { dragStart(e.clientX); e.preventDefault(); });
    window.addEventListener('mouseup', e => { if (isDragging) dragEnd(e.clientX); });

    track.addEventListener('click', e => {
        if (dragMoved) { e.stopPropagation(); dragMoved = false; }
    }, true);

    let autoTimer = null;
    let resumeTimer = null;

    function startAuto() {
        clearInterval(autoTimer);
        autoTimer = setInterval(() => { if (!document.hidden) carouselMove(1); }, 4000);
    }
    function pauseAuto() {
        clearInterval(autoTimer);
        clearTimeout(resumeTimer);
        resumeTimer = setTimeout(startAuto, 5000);
    }

    wrap.addEventListener('mouseenter', pauseAuto);
    wrap.addEventListener('touchstart', pauseAuto, { passive: true });
    const _move = window.carouselMove, _goTo = window.carouselGoTo;
    window.carouselMove = (d) => { _move(d); pauseAuto(); };
    window.carouselGoTo = (i) => { _goTo(i); pauseAuto(); };

    window.addEventListener('resize', updateCarousel);

    startAuto();
    updateCarousel();
})();

function toEmbedUrl(url) {
    const yt = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([a-zA-Z0-9_-]{11})/);
    if (yt) return `https://www.youtube.com/embed/${yt[1]}?autoplay=1`;
    const vimeo = url.match(/vimeo\.com\/(\d+)/);
    if (vimeo) return `https://player.vimeo.com/video/${vimeo[1]}?autoplay=1`;
    return url;
}

function isUploadedVideoFile(url) {
    return /\.(mp4|webm|mov|m4v)(\?.*)?$/i.test(url);
}

function openVideoLightbox(url, title) {
    // Pause the site's background music while a video is playing —
    // it's resumed automatically when the lightbox closes (see
    // closeVideoLightboxNow below and window.bgMusic further down).
    if (window.bgMusic) window.bgMusic.pauseForVideo();
    const frame = document.getElementById('videoLightboxFrame');
    if (isUploadedVideoFile(url)) {
        frame.innerHTML = `<video src="${url}" title="${title}" controls autoplay playsinline style="width:100%;height:100%;background:#000;"></video>`;
    } else {
        frame.innerHTML = `<iframe src="${toEmbedUrl(url)}" title="${title}" allow="autoplay; fullscreen" allowfullscreen></iframe>`;
    }
    document.getElementById('videoLightbox').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeVideoLightboxNow() {
    const lb = document.getElementById('videoLightbox');
    const wasOpen = lb.classList.contains('open');
    lb.classList.remove('open');
    document.getElementById('videoLightboxFrame').innerHTML = '';
    document.body.style.overflow = '';
    // Only resume the music if a video was actually open, and only if
    // it was playing before the video started (the resume function
    // checks that itself — a track the visitor stopped stays stopped).
    if (wasOpen && window.bgMusic) window.bgMusic.resumeAfterVideo();
}
function closeVideoLightbox(e) {
    if (e.target.id !== 'videoLightbox' && !e.target.closest('.video-lightbox-close')) return;
    closeVideoLightboxNow();
}
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closeVideoLightboxNow();
});

// ── Events carousel ── same 3D coverflow mechanics as the
// Highlights carousel above, duplicated with its own scoped element IDs
// rather than generalizing the existing IIFE into a shared multi-instance
// component — keeps the already-working Highlights carousel completely
// untouched while this one gets its own independent state.
(function () {
    const track = document.getElementById('eventsCarouselTrack');
    if (!track) return;

    const cards = Array.from(track.querySelectorAll('.carousel-card'));
    const dots  = Array.from(document.querySelectorAll('#eventsCarouselDots .carousel-dot'));
    let activeIndex = 0;

    const wrap = document.getElementById('eventsCarouselWrap');

    function updateCarousel() {
        const n = cards.length;
        const sidePadding = Math.max(24, window.innerWidth * 0.06);
        const containerWidth = Math.min(window.innerWidth, 1280) - sidePadding * 2;
        const cardHalf = (cards[0]?.offsetWidth || 250) / 2;
        const arrowSpace = 64;
        const spread = Math.max(130, containerWidth / 2 - cardHalf - arrowSpace);
        cards.forEach((card, i) => {
            let offset = i - activeIndex;
            if (offset > n / 2) offset -= n;
            if (offset < -n / 2) offset += n;

            const abs = Math.abs(offset);
            if (abs > 3) {
                card.style.opacity = '0';
                card.style.pointerEvents = 'none';
                card.style.zIndex = 0;
                return;
            }
            const translateX = offset * spread;
            const rotateY    = offset * -32;
            const translateZ = -abs * 90;
            const scale      = 1 - abs * 0.14;
            const opacity    = 1 - abs * 0.3;
            card.style.transform = `translateX(${translateX}px) translateZ(${translateZ}px) rotateY(${rotateY}deg) scale(${scale})`;
            card.style.opacity = String(Math.max(opacity, 0.15));
            card.style.zIndex = String(100 - abs);
            card.style.pointerEvents = 'auto';
        });
        dots.forEach((dot, i) => dot.classList.toggle('active', i === activeIndex));
    }

    window.eventsCarouselMove = function (direction) {
        activeIndex = (activeIndex + direction + cards.length) % cards.length;
        updateCarousel();
    };
    window.eventsCarouselGoTo = function (index) {
        activeIndex = index;
        updateCarousel();
    };
    window.eventsCardClick = function (index) {
        if (index !== activeIndex) {
            activeIndex = index;
            updateCarousel();
            return;
        }
        openEventsModal(index);
    };

    let startX = 0, isDragging = false, dragMoved = false;
    function dragStart(x) { startX = x; isDragging = true; dragMoved = false; }
    function dragEnd(x) {
        if (!isDragging) return;
        const diff = startX - x;
        if (Math.abs(diff) > 40) {
            dragMoved = true;
            eventsCarouselMove(diff > 0 ? 1 : -1);
        }
        isDragging = false;
    }

    track.addEventListener('touchstart', e => dragStart(e.touches[0].clientX), { passive: true });
    track.addEventListener('touchend', e => dragEnd(e.changedTouches[0].clientX));

    track.addEventListener('mousedown', e => { dragStart(e.clientX); e.preventDefault(); });
    window.addEventListener('mouseup', e => { if (isDragging) dragEnd(e.clientX); });

    track.addEventListener('click', e => {
        if (dragMoved) { e.stopPropagation(); dragMoved = false; }
    }, true);

    let autoTimer = null;
    let resumeTimer = null;

    function startAuto() {
        clearInterval(autoTimer);
        autoTimer = setInterval(() => { if (!document.hidden) eventsCarouselMove(1); }, 4500);
    }
    function pauseAuto() {
        clearInterval(autoTimer);
        clearTimeout(resumeTimer);
        resumeTimer = setTimeout(startAuto, 5000);
    }

    if (wrap) {
        wrap.addEventListener('mouseenter', pauseAuto);
        wrap.addEventListener('touchstart', pauseAuto, { passive: true });
    }
    const _move = window.eventsCarouselMove, _goTo = window.eventsCarouselGoTo;
    window.eventsCarouselMove = (d) => { _move(d); pauseAuto(); };
    window.eventsCarouselGoTo = (i) => { _goTo(i); pauseAuto(); };

    window.addEventListener('resize', updateCarousel);

    startAuto();
    updateCarousel();
})();

// ── Events details modal ──
function openEventsModal(index) {
    const ev = (window.EVENTS_DATA || [])[index];
    if (!ev) return;

    const start = new Date(ev.start_date);
    const end   = new Date(ev.end_date);
    const sameDay = start.toDateString() === end.toDateString();
    const dateFmt = (d) => d.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
    const timeFmt = (d) => d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });

    const dateLine = sameDay
        ? `${dateFmt(start)} · ${timeFmt(start)}–${timeFmt(end)}`
        : `${dateFmt(start)} – ${dateFmt(end)}`;

    const typeBadgeClass = ev.type === 'activity' ? 'event-badge-type-activity' : 'event-badge-type-event';
    const statusBadgeClass = ev.status.toLowerCase() === 'ongoing' ? 'event-badge-status-ongoing' : 'event-badge-status-upcoming';

    const images = Array.isArray(ev.images) && ev.images.length > 0 ? ev.images : (ev.poster_url ? [ev.poster_url] : []);

    let photoHtml;
    if (images.length === 0) {
        photoHtml = `<div class="events-modal-photo-fallback"><i class="bi bi-calendar-event"></i></div>`;
    } else if (images.length === 1) {
        photoHtml = `<div class="events-modal-photo-slider"><img src="${images[0]}" alt="${ev.name}" style="height:260px;"></div>`;
    } else {
        const slides = images.map(url => `<img src="${url}" alt="${ev.name}">`).join('');
        const dots = images.map((_, i) => `<button class="events-modal-slider-dot${i === 0 ? ' active' : ''}" onclick="modalSliderGoTo(${i})" aria-label="Photo ${i + 1}"></button>`).join('');
        photoHtml = `
        <div class="events-modal-photo-slider">
            <button class="events-modal-slider-arrow events-modal-slider-arrow-left" onclick="modalSliderMove(-1)" aria-label="Previous photo"><i class="bi bi-chevron-left"></i></button>
            <div class="events-modal-photo-track" id="modalPhotoTrack">${slides}</div>
            <button class="events-modal-slider-arrow events-modal-slider-arrow-right" onclick="modalSliderMove(1)" aria-label="Next photo"><i class="bi bi-chevron-right"></i></button>
            <div class="events-modal-slider-dots" id="modalPhotoDots">${dots}</div>
        </div>`;
    }
    window._modalSlideCount = images.length;
    window._modalSlideIndex = 0;

    const locationRow = ev.location ? `
        <div class="events-modal-row">
            <i class="bi bi-geo-alt"></i>
            <div>
                <div class="events-modal-row-label">Location</div>
                <div class="events-modal-row-value">${ev.location}${ev.venue ? ' — ' + ev.venue : ''}</div>
            </div>
        </div>` : '';

    const contactRow = (ev.contact_person || ev.contact_phone) ? `
        <div class="events-modal-row">
            <i class="bi bi-telephone"></i>
            <div>
                <div class="events-modal-row-label">Contact</div>
                <div class="events-modal-row-value">${ev.contact_person || ''}${ev.contact_person && ev.contact_phone ? ' · ' : ''}${ev.contact_phone || ''}</div>
            </div>
        </div>` : '';

    const descHtml = ev.description ? `<p class="events-modal-desc">${ev.description}</p>` : '';

    document.getElementById('eventsModalBody').innerHTML = `
        ${photoHtml}
        <div class="events-modal-body">
            <div class="events-modal-badges">
                <span class="event-badge ${typeBadgeClass}">${ev.type_label}</span>
                <span class="event-badge ${statusBadgeClass}">${ev.status}</span>
            </div>
            <div class="events-modal-title">${ev.name}</div>
            <div class="events-modal-row">
                <i class="bi bi-calendar3"></i>
                <div>
                    <div class="events-modal-row-label">Date</div>
                    <div class="events-modal-row-value">${dateLine}</div>
                </div>
            </div>
            ${locationRow}
            ${contactRow}
            ${descHtml}
        </div>
    `;

    document.getElementById('eventsModal').classList.add('open');
    document.body.style.overflow = 'hidden';
    startModalAutoSlide();
}
function closeEventsModal(e) {
    if (e.target.id !== 'eventsModal' && !e.target.closest('.events-modal-close')) return;
    document.getElementById('eventsModal').classList.remove('open');
    document.body.style.overflow = '';
    stopModalAutoSlide();
}
// Same 4s auto-advance as the mobile app's event detail slider. Manual
// interaction (arrow/dot click) resets the timer rather than fighting
// it, same as swiping does on mobile — see modalSliderGoTo below.
function startModalAutoSlide() {
    stopModalAutoSlide();
    if ((window._modalSlideCount || 0) <= 1) return;
    window._modalSlideTimer = setInterval(() => modalSliderMove(1), 4000);
}
function stopModalAutoSlide() {
    clearInterval(window._modalSlideTimer);
}
function modalSliderGoTo(index) {
    const track = document.getElementById('modalPhotoTrack');
    if (!track) return;
    const count = window._modalSlideCount || 1;
    window._modalSlideIndex = ((index % count) + count) % count;
    track.style.transform = `translateX(-${window._modalSlideIndex * 100}%)`;
    document.querySelectorAll('#modalPhotoDots .events-modal-slider-dot').forEach((dot, i) => {
        dot.classList.toggle('active', i === window._modalSlideIndex);
    });
    startModalAutoSlide(); // resets the 4s timer on every advance, manual or automatic
}
function modalSliderMove(direction) {
    modalSliderGoTo((window._modalSlideIndex || 0) + direction);
}
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        const modal = document.getElementById('eventsModal');
        if (modal) {
            modal.classList.remove('open');
            document.body.style.overflow = '';
        }
    }
});

const navSettingsBtn = document.getElementById('navSettingsBtn');
const navDropdown = document.getElementById('navDropdown');
navSettingsBtn.addEventListener('click', (e) => {
    e.stopPropagation();
    const isOpen = navDropdown.classList.toggle('open');
    navSettingsBtn.classList.toggle('open', isOpen);
    navSettingsBtn.setAttribute('aria-expanded', isOpen);
});
document.addEventListener('click', (e) => {
    if (!navDropdown.contains(e.target) && e.target !== navSettingsBtn) {
        navDropdown.classList.remove('open');
        navSettingsBtn.classList.remove('open');
        navSettingsBtn.setAttribute('aria-expanded', 'false');
    }
});
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        navDropdown.classList.remove('open');
        navSettingsBtn.classList.remove('open');
    }
});
navDropdown.querySelectorAll('a[href^="#"]').forEach(link => {
    link.addEventListener('click', () => {
        navDropdown.classList.remove('open');
        navSettingsBtn.classList.remove('open');
    });
});

// ── Background music: 3-state speaker button ──────────────────────
// Cycle: Playing (unmuted) -> Muted (still playing, silent) -> Stopped
// (paused entirely, resumes from wherever it left off) -> Playing...
// Deliberately three distinct states, not a plain on/off toggle — a
// visitor might want to keep the ambience running quietly in another
// tab (muted) without fully stopping playback, or genuinely stop it
// (freeing the browser from decoding audio at all) rather than just
// silencing it.
(function () {
    const audio = document.getElementById('bgMusicPlayer');
    const btn   = document.getElementById('musicToggleBtn');
    const icon  = document.getElementById('musicToggleIcon');
    if (!audio || !btn || !icon) return; // no active track configured — nothing to wire up

    const ICONS = {
        playing: 'bi-volume-up-fill',
        muted:   'bi-volume-mute-fill',
        stopped: 'bi-volume-off',
    };
    let state = 'stopped'; // set for real once the initial autoplay attempt below resolves

    // ── Video-lightbox hooks ──
    // pauseForVideo() only pauses if the track is actually running
    // right now (playing OR muted-but-running) and remembers that it
    // did. resumeAfterVideo() only resumes in that case — so a track
    // the visitor had already stopped with the speaker button stays
    // stopped after the video closes. The speaker button's own state
    // (playing / muted / stopped) is left untouched throughout, so a
    // track that was muted resumes muted, and one that was playing
    // resumes playing.
    let pausedByVideo = false;
    window.bgMusic = {
        pauseForVideo() {
            if (!audio.paused) {
                audio.pause();
                pausedByVideo = true;
            }
        },
        resumeAfterVideo() {
            if (!pausedByVideo) return;
            pausedByVideo = false;
            audio.play().catch(() => {});
        },
    };

    function applyState(newState) {
        state = newState;
        icon.className = 'bi ' + ICONS[state];
        btn.classList.remove('state-playing', 'state-muted', 'state-stopped');
        btn.classList.add('state-' + state);
        const labels = { playing: 'Mute background music', muted: 'Stop background music', stopped: 'Play background music' };
        btn.setAttribute('aria-label', labels[state]);
        btn.title = labels[state];
    }

    // Attempt genuine autoplay (unmuted) on page load first. Most
    // browsers block this unless the visitor has already interacted
    // with the site before — expected, not an error. Rather than
    // giving up and sitting fully stopped, fall back to MUTED autoplay,
    // which is allowed by virtually every browser's autoplay policy
    // regardless of prior interaction. The track is then genuinely
    // running and looping from the moment the page loads (silently) —
    // the very next click just unmutes it instantly, rather than
    // needing to start playback from scratch.
    let pendingUnmute = false; // true only in the muted-autoplay-fallback case — the first click should simply unmute, not follow the normal muted -> stopped cycle step, since the visitor never chose to mute it themselves
    // The autoplay attempt waits for the page 'load' event so the mp3 never competes
    // with the hero video, fonts and first paint for bandwidth.
    function tryAutoplay() {
        audio.muted = false;
        const playAttempt = audio.play();
        if (playAttempt && typeof playAttempt.then === 'function') {
            playAttempt
                .then(() => applyState('playing'))
                .catch(() => {
                    audio.muted = true;
                    const mutedAttempt = audio.play();
                    if (mutedAttempt && typeof mutedAttempt.then === 'function') {
                        mutedAttempt
                            .then(() => { pendingUnmute = true; applyState('muted'); })
                            .catch(() => applyState('stopped')); // even muted autoplay was blocked (rare) — genuinely nothing playing
                    } else {
                        pendingUnmute = true;
                        applyState('muted');
                    }
                });
        } else {
            // Very old browsers without a Promise-returning play() — assume
            // it worked, since there's no reliable way to check otherwise.
            applyState('playing');
        }
    }
    if (document.readyState === 'complete') tryAutoplay();
    else window.addEventListener('load', tryAutoplay, { once: true });

    btn.addEventListener('click', () => {
        if (pendingUnmute) {
            // First click after a muted-autoplay fallback — just
            // unmute what's already running, rather than the normal
            // muted -> stopped step (which would pause a track the
            // visitor never actually chose to mute).
            pendingUnmute = false;
            audio.muted = false;
            applyState('playing');
            return;
        }
        if (state === 'playing') {
            audio.muted = true;
            applyState('muted');
        } else if (state === 'muted') {
            audio.pause(); // currentTime is left untouched, so resuming continues from here
            applyState('stopped');
        } else {
            // 'stopped' -> resume from audio.currentTime, unmuted. This
            // click is a genuine user gesture, so play() is guaranteed
            // to succeed here regardless of the earlier autoplay outcome.
            audio.muted = false;
            audio.play().catch(() => {
                // Should not realistically happen off a direct click,
                // but fall back to showing Stopped rather than a stuck
                // "Playing" button if it somehow does.
                applyState('stopped');
            });
            applyState('playing');
        }
    });
})();

const stackWraps = Array.from(document.querySelectorAll('.stack-wrap')).slice(0, -1).map(wrap => ({
    wrap, panel: wrap.querySelector('.stack-panel'), scrollable: 0, last: -1
}));

function measureStack() {
    const viewportH = window.innerHeight;
    stackWraps.forEach(w => { w.scrollable = w.wrap.offsetHeight - viewportH; w.last = -1; });
}

function updateStackDepth() {
    stackWraps.forEach(w => {
        if (!w.panel) return;
        if (w.scrollable <= 0) {
            if (w.last !== 0) { w.panel.style.transform = ''; w.panel.style.filter = ''; w.last = 0; }
            return;
        }
        const top = w.wrap.getBoundingClientRect().top;
        const progress = Math.min(Math.max(-top / w.scrollable, 0), 1);
        // Panels that are fully above/below the viewport sit at a constant 0 or 1 -
        // skip them instead of rewriting transform + filter on every scroll frame.
        const rounded = Math.round(progress * 200) / 200;
        if (rounded === w.last) return;
        w.last = rounded;
        w.panel.style.transform = `scale(${1 - rounded * 0.08})`;
        w.panel.style.filter = `brightness(${1 - rounded * 0})`;
    });
}

let stackTicking = false;
window.addEventListener('scroll', () => {
    if (stackTicking) return;
    stackTicking = true;
    requestAnimationFrame(() => { updateStackDepth(); stackTicking = false; });
}, { passive: true });
window.addEventListener('resize', () => { measureStack(); updateStackDepth(); });
measureStack();
updateStackDepth();

const nav = document.getElementById('mainNav');
window.addEventListener('scroll', () => {
    nav.classList.toggle('scrolled', window.scrollY > 40);
}, { passive: true });


const revealEls = document.querySelectorAll('.reveal');
const revealObserver = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            entry.target.classList.add('visible');
            revealObserver.unobserve(entry.target);
        }
    });
}, { threshold: 0.15, rootMargin: '0px 0px -60px 0px' });
revealEls.forEach(el => revealObserver.observe(el));

function animateCount(el, target, decimal = false) {
    const duration = 1400;
    const start = performance.now();
    function tick(now) {
        const progress = Math.min((now - start) / duration, 1);
        const eased = 1 - Math.pow(1 - progress, 3);
        const value = target * eased;
        el.textContent = decimal ? value.toFixed(1) : Math.floor(value).toLocaleString();
        if (progress < 1) requestAnimationFrame(tick);
        else el.textContent = decimal ? target.toFixed(1) : target.toLocaleString();
    }
    requestAnimationFrame(tick);
}
const counters = document.querySelectorAll('[data-count], [data-decimal]');
const countObserver = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            const el = entry.target;
            if (el.dataset.count) animateCount(el, parseInt(el.dataset.count, 10));
            else animateCount(el, parseFloat(el.dataset.decimal), true);
            countObserver.unobserve(el);
        }
    });
}, { threshold: 0.5 });
counters.forEach(el => countObserver.observe(el));

if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const canvas = document.getElementById('particleField');
    const ctx = canvas.getContext('2d');
    let particles = [];
    let running = true;

    // The canvas is position:fixed, so it only ever needs to cover the VIEWPORT.
    // (It used to be as tall as the whole page - several million pixels cleared
    // and redrawn every frame, almost all of it off screen.)
    function resize() {
        canvas.width = window.innerWidth;
        canvas.height = window.innerHeight;
    }

    function colors() {
        const styles = getComputedStyle(document.documentElement);
        return {
            teal:  styles.getPropertyValue('--glow-teal-rgb').trim()  || '232,93,79',
            coral: styles.getPropertyValue('--glow-coral-rgb').trim() || '199,62,47',
        };
    }

    // One pre-rendered glowing dot per colour, drawn with drawImage() - far cheaper
    // than ctx.shadowBlur on every particle on every frame.
    function makeSprite(rgb) {
        const size = 32, c = document.createElement('canvas');
        c.width = c.height = size;
        const g = c.getContext('2d');
        const grad = g.createRadialGradient(size / 2, size / 2, 0, size / 2, size / 2, size / 2);
        grad.addColorStop(0,   `rgba(${rgb},1)`);
        grad.addColorStop(0.25, `rgba(${rgb},0.55)`);
        grad.addColorStop(1,   `rgba(${rgb},0)`);
        g.fillStyle = grad;
        g.fillRect(0, 0, size, size);
        return c;
    }
    const col = colors();
    const sprites = { teal: makeSprite(col.teal), coral: makeSprite(col.coral) };

    function initParticles() {
        const count = Math.min(26, Math.max(10, Math.floor(window.innerWidth / 55)));
        particles = Array.from({ length: count }, () => ({
            x: Math.random() * canvas.width,
            y: Math.random() * canvas.height,
            r: Math.random() * 1.6 + 0.4,
            speed: Math.random() * 0.25 + 0.05,
            drift: Math.random() * 0.3 - 0.15,
            alpha: Math.random() * 0.5 + 0.15,
            coral: Math.random() > 0.82,
        }));
    }
    resize();
    initParticles();
    let resizeTimer = null;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => { resize(); initParticles(); }, 150);
    });

    function draw() {
        if (!running) return;
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        particles.forEach(p => {
            p.y -= p.speed;
            p.x += p.drift;
            if (p.y < -10) { p.y = canvas.height + 10; p.x = Math.random() * canvas.width; }
            const size = p.r * 7;
            ctx.globalAlpha = p.alpha;
            ctx.drawImage(p.coral ? sprites.coral : sprites.teal, p.x - size / 2, p.y - size / 2, size, size);
        });
        ctx.globalAlpha = 1;
        requestAnimationFrame(draw);
    }
    draw();

    // No animation frames while the tab is in the background
    document.addEventListener('visibilitychange', () => {
        const visible = !document.hidden;
        if (visible && !running) { running = true; draw(); }
        else if (!visible) running = false;
    });

    window.updateParticleTheme = () => {};
}

// ── Section background videos: load + play only while on screen ─────────
// Only the hero video starts immediately. Every other background video has
// preload="none" and is started when it scrolls near the viewport and paused
// when it leaves - so the page no longer downloads and decodes six videos at
// once. Skipped entirely for visitors who asked for reduced motion or Data Saver.
(function () {
    const lazyVideos = Array.from(document.querySelectorAll('video[data-lazy-video]'));
    const heroVideo  = document.querySelector('video[data-hero-video]');
    // Only Data Saver stops the muted background videos. (Windows "Show
    // animations: off" reports reduced-motion, and that used to silently
    // stop every video, so it is deliberately not checked here.)
    const saver  = navigator.connection && navigator.connection.saveData;

    // Hero: always start it (autoplay can be blocked until the file is ready).
    if (heroVideo && !saver) {
        const startHero = () => { heroVideo.muted = true; heroVideo.play().catch(() => {}); };
        startHero();
        heroVideo.addEventListener('canplay', startHero, { once: true });
        window.addEventListener('load', startHero, { once: true });
    }

    if (saver) {
        lazyVideos.forEach(v => { v.pause(); v.preload = 'none'; });
        return;
    }
    if (!('IntersectionObserver' in window)) { lazyVideos.forEach(v => { v.muted = true; v.play().catch(() => {}); }); return; }

    const io = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            const v = entry.target;
            if (entry.isIntersecting) { v.muted = true; v.play().catch(() => {}); }
            else v.pause();
        });
    }, { rootMargin: '300px 0px', threshold: 0 });
    lazyVideos.forEach(v => io.observe(v));
})();

// ═══════════════════════════════════════════════════════════
//  BARANGAY PICKER (landing) — hover a barangay = teal + name tag,
//  click = counts card, button opens that barangay's own page.
// ═══════════════════════════════════════════════════════════
(function () {
    const svg = document.getElementById('bmSvg'); if (!svg) return;
    const DATA = window.OPOL_MAP || {}, barangays = DATA.barangays || [];
    const $ = id => document.getElementById(id);
    const esc = v => String(v == null ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const mapCard = $('bmMapCard'), tag = $('bmTag'), pop = $('bmPop');
    const paths = Array.prototype.slice.call(svg.querySelectorAll('.bm-p'));
    const norm = s => String(s || '').toLowerCase().replace(/[^a-z]/g, '');
    function lev(a, b) { const m = []; for (let i = 0; i <= a.length; i++) m[i] = [i]; for (let j = 1; j <= b.length; j++) m[0][j] = j;
        for (let i = 1; i <= a.length; i++) for (let j = 1; j <= b.length; j++) m[i][j] = Math.min(m[i - 1][j] + 1, m[i][j - 1] + 1, m[i - 1][j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
        return m[a.length][b.length]; }
    function dbMatch(name) {
        const n = norm(name); let best = null, bd = 99;
        barangays.forEach(b => { const d = lev(n, norm(b.name)); if (d < bd) { bd = d; best = b; } });
        return bd <= 2 ? best : null;
    }
    let sel = null;
    const nameOf = p => p.getAttribute('data-name');
    function placeTag(p, ev) {
        const r = mapCard.getBoundingClientRect();
        let x, y;
        if (ev) { x = ev.clientX - r.left; y = ev.clientY - r.top; }
        else { const pt = svg.createSVGPoint(); pt.x = +p.dataset.cx; pt.y = +p.dataset.cy; const sp = pt.matrixTransform(svg.getScreenCTM()); x = sp.x - r.left; y = sp.y - r.top; }
        tag.textContent = nameOf(p); tag.hidden = false; tag.style.left = x + 'px'; tag.style.top = y + 'px';
    }
    function hideTag() { tag.hidden = true; }
    function openPop(p) {
        sel = p;
        paths.forEach(x => x.classList.toggle('sel', x === p));
        const b = dbMatch(nameOf(p)), c = b || { spots: 0, services: 0, products: 0 };
        $('bmName').textContent = nameOf(p);
        $('bmDesc').textContent = (b && b.description) ? b.description : nameOf(p) + ' is one of the barangays of Opol, Misamis Oriental. Explore its tourist spots, local services and products.';
        const img = $('bmImg');
        if (b && b.image) { img.style.backgroundImage = "url('" + String(b.image).replace(/'/g, '%27') + "')"; img.classList.add('has'); }
        else { img.style.backgroundImage = ''; img.classList.remove('has'); }
        $('bmCounts').innerHTML =
            `<span><i class="bi bi-geo-alt-fill" style="color:#EC1D23"></i> ${c.spots || 0} spot${c.spots === 1 ? '' : 's'}</span>` +
            `<span><i class="bi bi-wrench" style="color:#FDB515"></i> ${c.services || 0} service${c.services === 1 ? '' : 's'}</span>` +
            `<span><i class="bi bi-bag" style="color:#36B449"></i> ${c.products || 0} product${c.products === 1 ? '' : 's'}</span>`;
        $('bmTop').innerHTML = (b && b.highlights && b.highlights.length) ? '<b>Don\'t miss:</b> ' + b.highlights.map(esc).join(' · ') : '';
        const go = $('bmGo'); go.hidden = !b; go.dataset.url = b ? b.url : '';
        hideTag(); pop.hidden = false; $('bmPopX').focus();
    }
    function closePop() { pop.hidden = true; sel = null; paths.forEach(x => x.classList.remove('sel')); }
    paths.forEach(p => {
        p.addEventListener('pointermove', e => placeTag(p, e));
        p.addEventListener('pointerleave', hideTag);
        p.addEventListener('click', () => (window.bmFlagDrop ? window.bmFlagDrop(p, () => openPop(p)) : openPop(p)));
    });
    $('bmPopX').addEventListener('click', closePop);
    pop.addEventListener('click', e => { if (e.target === pop) closePop(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && !pop.hidden) closePop(); });
    $('bmGo').addEventListener('click', () => { const u = $('bmGo').dataset.url; if (u) window.location.href = u; });
})();

// ═══════════════════════════════════════════════════════════
//  SPOT DETAILS MODAL (landing "Most Visited" cards) — same modal as the map pages
// ═══════════════════════════════════════════════════════════
(function () {
    if (!document.getElementById('omModal')) return;
    const SPOTS = window.OPOL_SPOTS || {};
    const $ = id => document.getElementById(id);
    const TYPES = { spots: { label: 'Tourist Spot', color: '#EC1D23' } };
    function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
    function peso(n) { return '₱' + parseFloat(n).toLocaleString(); }
    let current = null, focused = false;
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

    $('omMRoute').addEventListener('click', () => { if (!current) return; const it = current.it; if (it.latitude && it.longitude) window.open('https://www.google.com/maps/dir/?api=1&destination=' + it.latitude + ',' + it.longitude, '_blank', 'noopener'); });
    document.addEventListener('keydown', e => {
        if (!modal.classList.contains('show') && !lb.classList.contains('show')) return;
        if (e.key === 'Escape') { if (lb.classList.contains('show')) closeLb(); else closeModal(); }
        else if (lb.classList.contains('show')) { if (e.key === 'ArrowLeft') lbGo(-1); else if (e.key === 'ArrowRight') lbGo(1); }
        else { if (e.key === 'ArrowLeft') showSlide(idx - 1); else if (e.key === 'ArrowRight') showSlide(idx + 1); }
    });
    document.addEventListener('click', e => {
        const c = e.target.closest && e.target.closest('.spot-card[data-id]'); if (!c) return;
        const it = SPOTS[c.dataset.id]; if (!it) return;
        current = { it: it, k: 'spots' }; openModal();
    });
})();


// ═══════════════════════════════════════════════════════════
//  SPOTS SLIDER — flips to the next 4 spots automatically (fade, no cut-off cards),
//  loops forever, with clickable progress dots
// ═══════════════════════════════════════════════════════════
(function () {
    const wrap = document.getElementById('spotsSlider'); if (!wrap) return;
    const track = wrap.querySelector('.spots-grid'), dotsEl = wrap.querySelector('.sp-dots');
    const prevB = wrap.querySelector('.sp-prev'), nextB = wrap.querySelector('.sp-next');
    const cards = Array.prototype.slice.call(track.children), n = cards.length;
    const AUTO = 5000, FADE = 360;
    let page = 0, pages = 1, per = 4, timer = null, busy = false;
    const pv = () => parseInt(getComputedStyle(wrap).getPropertyValue('--pv'), 10) || 4;
    const startOf = p => Math.max(0, Math.min(p * per, n - per));   // last page is filled with the final cards
    function show(p) {
        page = p;
        const x = cards[startOf(p)].offsetLeft - cards[0].offsetLeft;
        track.style.transform = 'translateX(' + (-x) + 'px)';
        dotsEl.querySelectorAll('button').forEach((d, i) => { d.classList.toggle('on', i === p); });
        // restart the progress fill on the active dot
        const on = dotsEl.querySelector('button.on'); if (on) { on.classList.remove('run'); void on.offsetWidth; on.classList.add('run'); }
    }
    function goTo(p) {
        p = (p + pages) % pages;
        if (busy || p === page) return;
        busy = true; track.classList.add('sp-out');
        setTimeout(() => { show(p); track.classList.remove('sp-out'); setTimeout(() => { busy = false; }, FADE); }, FADE);
        restart();
    }
    function restart() { clearInterval(timer); if (pages > 1) timer = setInterval(() => { if (!document.hidden && !wrap.matches(':hover')) goTo(page + 1); }, AUTO); }
    function setup() {
        per = pv(); pages = Math.ceil(n / per);
        wrap.classList.toggle('sp-static', pages <= 1);
        dotsEl.innerHTML = '';
        for (let i = 0; i < pages; i++) { const d = document.createElement('button'); d.type = 'button'; d.setAttribute('aria-label', 'Spots page ' + (i + 1)); d.innerHTML = '<i></i>'; d.addEventListener('click', () => goTo(i)); dotsEl.appendChild(d); }
        busy = false; track.classList.remove('sp-out'); show(0); restart();
    }
    nextB.addEventListener('click', () => goTo(page + 1));
    prevB.addEventListener('click', () => goTo(page - 1));
    let sx = null;
    wrap.addEventListener('touchstart', e => { sx = e.touches[0].clientX; }, { passive: true });
    wrap.addEventListener('touchend', e => { if (sx === null) return; const dx = e.changedTouches[0].clientX - sx; sx = null; if (Math.abs(dx) > 40) goTo(page + (dx < 0 ? 1 : -1)); });
    let rt; window.addEventListener('resize', () => { clearTimeout(rt); rt = setTimeout(setup, 200); });
    setup();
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
(function () {
    function go() {
        var sel = '.g-eyebrow, .glance-in > h2, .news-eyebrow, .news-top h2, .bm-text h2, .bm-text p, .section-eyebrow, .section > h2, .section > .section-lede, .section > p, .app-band h2, .app-band p, .cp-side > *';
        var els = document.querySelectorAll(sel), seq = 0, last = null, n = 0;
        var io = ('IntersectionObserver' in window) ? new IntersectionObserver(function (es) {
            es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
        }, { threshold: 0.15 }) : null;
        els.forEach(function (el) {
            if (el.closest('.hero')) return;
            var p = el.parentElement; if (p !== last) { last = p; seq = 0; } else if (seq < 3) seq++;
            el.classList.add('txt-fade'); el.style.transitionDelay = (seq * 0.35) + 's'; n++;
            if (io) io.observe(el); else el.classList.add('in');
        });
        console.log('[fade] animating ' + n + ' text blocks');
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', go); else go();
})();
</script>
<script>
// ═══ SPOTS COMPASS — needle follows the cursor; the hub spins a lucky-draw wheel; cards expand; click opens details ═══
(function () {
    const slider = document.getElementById('spotsSlider'); if (!slider) return;
    const origs = Array.prototype.slice.call(slider.querySelectorAll('.spot-card[data-id]')).slice(0, 12);
    if (!origs.length) return;
    const COLORS = ['#EC1D23', '#FDB515', '#36B449', '#28A9E2'];
    const n = origs.length, STEP = 360 / n;
    const touch = window.matchMedia && window.matchMedia('(hover: none)').matches;

    const DIAL = '<svg viewBox="0 0 400 400" aria-hidden="true"><defs><linearGradient id="cpBrass" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff0b8"/><stop offset=".28" stop-color="#d9a73c"/><stop offset=".55" stop-color="#8c5d12"/><stop offset=".8" stop-color="#e9c46a"/><stop offset="1" stop-color="#a8741c"/></linearGradient><linearGradient id="cpBrass2" x1="1" y1="1" x2="0" y2="0"><stop offset="0" stop-color="#fff0b8"/><stop offset=".35" stop-color="#c8952e"/><stop offset=".7" stop-color="#7a4f0e"/><stop offset="1" stop-color="#e7c367"/></linearGradient><radialGradient id="cpFace" cx=".5" cy=".42" r=".62"><stop offset="0" stop-color="#fffef9"/><stop offset=".7" stop-color="#f5edda"/><stop offset="1" stop-color="#e6d9bb"/></radialGradient><radialGradient id="cpGlass" cx=".34" cy=".25" r=".8"><stop offset="0" stop-color="#fff" stop-opacity=".7"/><stop offset=".45" stop-color="#fff" stop-opacity=".08"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></radialGradient><radialGradient id="cpShade" cx=".5" cy=".5" r=".5"><stop offset=".8" stop-color="#000" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity=".28"/></radialGradient></defs><circle cx="200" cy="200" r="199" fill="url(#cpBrass)"/><circle cx="200" cy="200" r="188" fill="url(#cpBrass2)"/><circle cx="200" cy="200" r="178" fill="#2a2118"/><circle cx="200" cy="200" r="172" fill="url(#cpFace)"/><circle cx="200" cy="200" r="172" fill="url(#cpShade)"/><circle cx="200" cy="200" r="150" fill="none" stroke="#b9a67a" stroke-width="1"/><circle cx="200" cy="200" r="123" fill="none" stroke="#b9a67a" stroke-width=".8" stroke-dasharray="3 3"/><line x1="200" y1="32" x2="200" y2="48" stroke="#2a2118" stroke-width="2.2" transform="rotate(0 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(5 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(10 200 200)"/><line x1="200" y1="32" x2="200" y2="42" stroke="#2a2118" stroke-width="1.4" transform="rotate(15 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(20 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(25 200 200)"/><line x1="200" y1="32" x2="200" y2="42" stroke="#2a2118" stroke-width="1.4" transform="rotate(30 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(35 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(40 200 200)"/><line x1="200" y1="32" x2="200" y2="48" stroke="#2a2118" stroke-width="2.2" transform="rotate(45 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(50 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(55 200 200)"/><line x1="200" y1="32" x2="200" y2="42" stroke="#2a2118" stroke-width="1.4" transform="rotate(60 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(65 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(70 200 200)"/><line x1="200" y1="32" x2="200" y2="42" stroke="#2a2118" stroke-width="1.4" transform="rotate(75 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(80 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(85 200 200)"/><line x1="200" y1="32" x2="200" y2="48" stroke="#2a2118" stroke-width="2.2" transform="rotate(90 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(95 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(100 200 200)"/><line x1="200" y1="32" x2="200" y2="42" stroke="#2a2118" stroke-width="1.4" transform="rotate(105 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(110 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(115 200 200)"/><line x1="200" y1="32" x2="200" y2="42" stroke="#2a2118" stroke-width="1.4" transform="rotate(120 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(125 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(130 200 200)"/><line x1="200" y1="32" x2="200" y2="48" stroke="#2a2118" stroke-width="2.2" transform="rotate(135 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(140 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(145 200 200)"/><line x1="200" y1="32" x2="200" y2="42" stroke="#2a2118" stroke-width="1.4" transform="rotate(150 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(155 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(160 200 200)"/><line x1="200" y1="32" x2="200" y2="42" stroke="#2a2118" stroke-width="1.4" transform="rotate(165 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(170 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(175 200 200)"/><line x1="200" y1="32" x2="200" y2="48" stroke="#2a2118" stroke-width="2.2" transform="rotate(180 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(185 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(190 200 200)"/><line x1="200" y1="32" x2="200" y2="42" stroke="#2a2118" stroke-width="1.4" transform="rotate(195 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(200 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(205 200 200)"/><line x1="200" y1="32" x2="200" y2="42" stroke="#2a2118" stroke-width="1.4" transform="rotate(210 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(215 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(220 200 200)"/><line x1="200" y1="32" x2="200" y2="48" stroke="#2a2118" stroke-width="2.2" transform="rotate(225 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(230 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(235 200 200)"/><line x1="200" y1="32" x2="200" y2="42" stroke="#2a2118" stroke-width="1.4" transform="rotate(240 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(245 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(250 200 200)"/><line x1="200" y1="32" x2="200" y2="42" stroke="#2a2118" stroke-width="1.4" transform="rotate(255 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(260 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(265 200 200)"/><line x1="200" y1="32" x2="200" y2="48" stroke="#2a2118" stroke-width="2.2" transform="rotate(270 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(275 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(280 200 200)"/><line x1="200" y1="32" x2="200" y2="42" stroke="#2a2118" stroke-width="1.4" transform="rotate(285 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(290 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(295 200 200)"/><line x1="200" y1="32" x2="200" y2="42" stroke="#2a2118" stroke-width="1.4" transform="rotate(300 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(305 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(310 200 200)"/><line x1="200" y1="32" x2="200" y2="48" stroke="#2a2118" stroke-width="2.2" transform="rotate(315 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(320 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(325 200 200)"/><line x1="200" y1="32" x2="200" y2="42" stroke="#2a2118" stroke-width="1.4" transform="rotate(330 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(335 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(340 200 200)"/><line x1="200" y1="32" x2="200" y2="42" stroke="#2a2118" stroke-width="1.4" transform="rotate(345 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(350 200 200)"/><line x1="200" y1="32" x2="200" y2="37" stroke="#2a2118" stroke-width="0.8" transform="rotate(355 200 200)"/><text x="269" y="80.49" font-size="10" fill="#5a4a32" text-anchor="middle" dominant-baseline="central" font-family="Georgia,serif" transform="rotate(30 269 80.49)">30</text><text x="319.51" y="131" font-size="10" fill="#5a4a32" text-anchor="middle" dominant-baseline="central" font-family="Georgia,serif" transform="rotate(60 319.51 131)">60</text><text x="319.51" y="269" font-size="10" fill="#5a4a32" text-anchor="middle" dominant-baseline="central" font-family="Georgia,serif" transform="rotate(120 319.51 269)">120</text><text x="269" y="319.51" font-size="10" fill="#5a4a32" text-anchor="middle" dominant-baseline="central" font-family="Georgia,serif" transform="rotate(150 269 319.51)">150</text><text x="131" y="319.51" font-size="10" fill="#5a4a32" text-anchor="middle" dominant-baseline="central" font-family="Georgia,serif" transform="rotate(210 131 319.51)">210</text><text x="80.49" y="269" font-size="10" fill="#5a4a32" text-anchor="middle" dominant-baseline="central" font-family="Georgia,serif" transform="rotate(240 80.49 269)">240</text><text x="80.49" y="131" font-size="10" fill="#5a4a32" text-anchor="middle" dominant-baseline="central" font-family="Georgia,serif" transform="rotate(300 80.49 131)">300</text><text x="131" y="80.49" font-size="10" fill="#5a4a32" text-anchor="middle" dominant-baseline="central" font-family="Georgia,serif" transform="rotate(330 131 80.49)">330</text><polygon points="257.98,142.02 200,200 190.81,190.81" fill="#f3ead6" stroke="#2a2118" stroke-width=".7"/><polygon points="257.98,142.02 200,200 209.19,209.19" fill="#b9a67a" stroke="#2a2118" stroke-width=".7"/><polygon points="257.98,257.98 200,200 209.19,190.81" fill="#f3ead6" stroke="#2a2118" stroke-width=".7"/><polygon points="257.98,257.98 200,200 190.81,209.19" fill="#b9a67a" stroke="#2a2118" stroke-width=".7"/><polygon points="142.02,257.98 200,200 209.19,209.19" fill="#f3ead6" stroke="#2a2118" stroke-width=".7"/><polygon points="142.02,257.98 200,200 190.81,190.81" fill="#b9a67a" stroke="#2a2118" stroke-width=".7"/><polygon points="142.02,142.02 200,200 190.81,209.19" fill="#f3ead6" stroke="#2a2118" stroke-width=".7"/><polygon points="142.02,142.02 200,200 209.19,190.81" fill="#b9a67a" stroke="#2a2118" stroke-width=".7"/><polygon points="200,80 200,200 183,200" fill="#ff4a50" stroke="#2a2118" stroke-width=".7"/><polygon points="200,80 200,200 217,200" fill="#a50f15" stroke="#2a2118" stroke-width=".7"/><polygon points="320,200 200,200 200,183" fill="#ffd25c" stroke="#2a2118" stroke-width=".7"/><polygon points="320,200 200,200 200,217" fill="#c9920c" stroke="#2a2118" stroke-width=".7"/><polygon points="200,320 200,200 217,200" fill="#5fd274" stroke="#2a2118" stroke-width=".7"/><polygon points="200,320 200,200 183,200" fill="#25883a" stroke="#2a2118" stroke-width=".7"/><polygon points="80,200 200,200 200,217" fill="#62c6ef" stroke="#2a2118" stroke-width=".7"/><polygon points="80,200 200,200 200,183" fill="#1b7fb0" stroke="#2a2118" stroke-width=".7"/><text x="200" y="60" font-size="24" font-weight="800" fill="#EC1D23" text-anchor="middle" dominant-baseline="central" font-family="Georgia,serif">N</text><text x="340" y="200" font-size="24" font-weight="800" fill="#2a2118" text-anchor="middle" dominant-baseline="central" font-family="Georgia,serif">E</text><text x="200" y="340" font-size="24" font-weight="800" fill="#2a2118" text-anchor="middle" dominant-baseline="central" font-family="Georgia,serif">S</text><text x="60" y="200" font-size="24" font-weight="800" fill="#2a2118" text-anchor="middle" dominant-baseline="central" font-family="Georgia,serif">W</text><text x="274.95" y="125.05" font-size="10.5" font-weight="700" fill="#6b5a3c" text-anchor="middle" dominant-baseline="central" font-family="Georgia,serif">NE</text><text x="274.95" y="274.95" font-size="10.5" font-weight="700" fill="#6b5a3c" text-anchor="middle" dominant-baseline="central" font-family="Georgia,serif">SE</text><text x="125.05" y="274.95" font-size="10.5" font-weight="700" fill="#6b5a3c" text-anchor="middle" dominant-baseline="central" font-family="Georgia,serif">SW</text><text x="125.05" y="125.05" font-size="10.5" font-weight="700" fill="#6b5a3c" text-anchor="middle" dominant-baseline="central" font-family="Georgia,serif">NW</text><circle cx="200" cy="200" r="16" fill="url(#cpBrass)" stroke="#6b4a0e" stroke-width="1"/><ellipse cx="146" cy="104" rx="104" ry="48" transform="rotate(-32 146 104)" fill="#fff" opacity=".2"/><circle cx="200" cy="200" r="172" fill="url(#cpGlass)"/></svg>';
    const NEEDLE = '<svg viewBox="0 0 400 400" aria-hidden="true"><defs><linearGradient id="cpNR" x1="0" x2="1"><stop offset="0" stop-color="#9c0e14"/><stop offset=".5" stop-color="#ff4b52"/><stop offset="1" stop-color="#c8141b"/></linearGradient><linearGradient id="cpNS" x1="0" x2="1"><stop offset="0" stop-color="#9aa3ad"/><stop offset=".5" stop-color="#ffffff"/><stop offset="1" stop-color="#aab2bb"/></linearGradient></defs><polygon points="200,44 217,200 183,200" fill="url(#cpNR)" stroke="#6e0a0e" stroke-width=".8"/><polygon points="200,356 217,200 183,200" fill="url(#cpNS)" stroke="#7d8791" stroke-width=".8"/><line x1="200" y1="56" x2="200" y2="196" stroke="#fff" stroke-opacity=".35" stroke-width="1.4"/></svg>';
    // ── build ──
    const wrap = document.createElement('div'); wrap.className = 'cp-wrap';
    const stage = document.createElement('div'); stage.className = 'cp-stage';
    stage.innerHTML = '<div class="cp-ring-bg"></div>' +
        '<div class="cp-dial">'+DIAL+'</div>' +
        '<div class="cp-needle" id="cpNeedle">'+NEEDLE+'</div>' +
        '<button type="button" class="cp-hub" id="cpHub" aria-label="Spin the compass to pick a random spot"></button>' +
        '<div class="cp-hint">Spin! 🎲</div>';
    const cards = origs.map(function (o, i) {
        const a = i * STEP * Math.PI / 180, b = document.createElement('button'); b.type = 'button'; b.className = 'cp-card';
        b.style.left = (50 + 43 * Math.sin(a)) + '%'; b.style.top = (50 - 43 * Math.cos(a)) + '%'; b.style.setProperty('--cpc', COLORS[i % 4]);
        const img = o.querySelector('img'), nm = o.querySelector('.spot-name'), rt = o.querySelector('.spot-rate'), mt = o.querySelector('.spot-meta');
        const name = nm ? nm.textContent.trim() : 'Spot';
        b.setAttribute('aria-label', name + ' — view details');
        b.innerHTML = (img ? '<img alt="" loading="lazy" decoding="async" src="' + img.getAttribute('src') + '">' : '<div class="cp-ph">🏝️</div>') +
            '<div class="cp-info"><div class="cp-name"></div><div class="cp-more">' + (rt ? '<div>' + rt.innerHTML + '</div>' : '') + (mt ? '<div>' + mt.innerHTML + '</div>' : '') + '<b>View details →</b></div></div>';
        b.querySelector('.cp-name').textContent = name;
        const im = b.querySelector('img'); if (im) im.addEventListener('error', function () { im.outerHTML = '<div class="cp-ph">🏝️</div>'; });
        stage.appendChild(b);
        return b;
    });
    const canvas = document.createElement('canvas'); canvas.className = 'cp-conf'; stage.appendChild(canvas);
    const banner = document.createElement('div'); banner.className = 'cp-banner'; banner.setAttribute('aria-live', 'polite');
    const tip = document.createElement('p'); tip.className = 'cp-tip'; tip.textContent = "Can't decide where to go? Let the compass choose for you — tap the golden button in the middle and spin to your next Opol adventure! 🧭";
    wrap.appendChild(stage); wrap.appendChild(banner); wrap.appendChild(tip);
    const sec = slider.closest('section') || slider.parentNode;
    const eyebrow = sec.querySelector(':scope > .section-eyebrow'), h2 = sec.querySelector(':scope > h2'), lede = sec.querySelector(':scope > .section-lede');
    const layout = document.createElement('div'); layout.className = 'cp-layout';
    const sl = document.createElement('div'); sl.className = 'cp-side cp-sl'; const sr = document.createElement('div'); sr.className = 'cp-side cp-sr';
    if (eyebrow) sl.appendChild(eyebrow); if (h2) sl.appendChild(h2);
    if (eyebrow) { const e2 = eyebrow.cloneNode(false); e2.textContent = 'Spin the compass'; e2.classList.remove('txt-fade', 'in'); e2.removeAttribute('style'); sr.appendChild(e2); }
    if (lede) { sr.appendChild(lede); if (h2) { const hs = getComputedStyle(h2); lede.style.fontFamily = hs.fontFamily; lede.style.color = hs.color; tip.style.color = hs.color; } }
    sr.appendChild(banner); sr.appendChild(tip);
    layout.appendChild(sl); layout.appendChild(wrap); layout.appendChild(sr);
    slider.parentNode.insertBefore(layout, slider); slider.classList.add('cp-off');

    const needle = stage.querySelector('#cpNeedle'), hub = stage.querySelector('#cpHub');

    // ── needle motion ──
    let ang = 0, desired = 0, mode = 'idle', lastMove = 0, visible = false, raf = 0, spinning = false, lastWin = -1, near = -1;
    const norm = d => ((d % 360) + 360) % 360, short = d => { d = norm(d); return d > 180 ? d - 360 : d; };
    function pointAt(x, y) {
        const r = stage.getBoundingClientRect(), dx = x - (r.left + r.width / 2), dy = y - (r.top + r.height / 2);
        if (Math.abs(dx) + Math.abs(dy) < 6) return; desired = Math.atan2(dx, -dy) * 180 / Math.PI; mode = 'follow'; lastMove = performance.now();
    }
    window.addEventListener('pointermove', e => { if (!spinning && visible) pointAt(e.clientX, e.clientY); }, { passive: true });
    stage.addEventListener('pointerdown', e => { if (!spinning) pointAt(e.clientX, e.clientY); });
    function nearest() { return Math.round(norm(ang) / STEP) % n; }
    function frame(t) {
        raf = 0; if (!visible) return;
        if (!spinning) {
            if (mode === 'follow' && t - lastMove > 3500) mode = 'idle';
            if (mode === 'idle') desired = ang + Math.sin(t / 900) * 0.6 + 0.0; // tiny breathing
            ang += short(desired - ang) * (mode === 'follow' ? 0.16 : 0.02);
            if (mode === 'idle') ang += Math.sin(t / 700) * 0.15;
        }
        needle.style.transform = 'rotate(' + ang.toFixed(2) + 'deg)';
        if (spinning) { const k = nearest(); if (k !== near) { if (near >= 0) cards[near].classList.remove('cp-near'); cards[k].classList.add('cp-near'); near = k; } }
        raf = requestAnimationFrame(frame);
    }
    function kick() { if (!raf && visible) raf = requestAnimationFrame(frame); }
    if ('IntersectionObserver' in window) new IntersectionObserver(es => { visible = es[0].isIntersecting; kick(); }, { threshold: 0.05 }).observe(stage); else { visible = true; kick(); }

    // ── card interactions ──
    cards.forEach(function (c, i) {
        c.addEventListener('pointerenter', () => { if (!spinning) { desired = i * STEP; mode = 'follow'; lastMove = performance.now(); } });
        c.addEventListener('click', function (e) {
            if (spinning) return;
            if (touch && !c.classList.contains('open')) { cards.forEach(x => x.classList.remove('open')); c.classList.add('open'); desired = i * STEP; mode = 'follow'; lastMove = performance.now(); return; }
            origs[i].click();
        });
    });
    document.addEventListener('click', e => { if (touch && !e.target.closest('.cp-card')) cards.forEach(x => x.classList.remove('open')); });

    // ── confetti ──
    const ctx = canvas.getContext('2d'); let parts = [], crun = false;
    function size() { const r = canvas.getBoundingClientRect(), d = Math.min(2, window.devicePixelRatio || 1); canvas.width = r.width * d; canvas.height = r.height * d; ctx.setTransform(d, 0, 0, d, 0, 0); }
    function confetti(fx, fy) {
        size(); const r = canvas.getBoundingClientRect(), pal = COLORS.concat(['#ffffff', '#ffd87a']);
        for (let i = 0; i < 150; i++) { const a = Math.random() * Math.PI * 2, s = 3 + Math.random() * 9; parts.push({ x: fx, y: fy, vx: Math.cos(a) * s, vy: Math.sin(a) * s - 4, w: 5 + Math.random() * 7, h: 3 + Math.random() * 5, r: Math.random() * 6, vr: (Math.random() - .5) * .4, c: pal[i % pal.length], life: 0, max: 90 + Math.random() * 60 }); }
        if (!crun) { crun = true; requestAnimationFrame(cf); }
    }
    function cf() {
        const r = canvas.getBoundingClientRect(); ctx.clearRect(0, 0, r.width, r.height);
        parts = parts.filter(p => p.life < p.max);
        parts.forEach(p => { p.life++; p.vy += .28; p.vx *= .985; p.x += p.vx; p.y += p.vy; p.r += p.vr; ctx.save(); ctx.globalAlpha = Math.max(0, 1 - p.life / p.max); ctx.translate(p.x, p.y); ctx.rotate(p.r); ctx.fillStyle = p.c; ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h); ctx.restore(); });
        if (parts.length) requestAnimationFrame(cf); else { crun = false; ctx.clearRect(0, 0, r.width, r.height); }
    }

    // ── the hidden spinner ──
    function say(txt, color) { banner.style.setProperty('--cpc', color || '#FDB515'); banner.textContent = txt; banner.classList.add('on'); }
    hub.addEventListener('click', function () {
        if (spinning) return; spinning = true; hub.disabled = true; cards.forEach(c => c.classList.remove('cp-win', 'cp-near', 'open')); near = -1;
        let k; do { k = Math.floor(Math.random() * n); } while (n > 1 && k === lastWin); lastWin = k;
        const a0 = ang, total = 360 * (4 + Math.floor(Math.random() * 3)) + norm(k * STEP - norm(a0)) , dur = 5200, t0 = performance.now();
        say('Spinning… 🎡', '#28A9E2'); kick();
        (function spin(now) {
            const p = Math.min(1, (now - t0) / dur), e = 1 - Math.pow(1 - p, 4);   // ease-out: fast start, slow settle
            ang = a0 + total * e;
            if (p < 1) { requestAnimationFrame(spin); return; }
            ang = a0 + total; spinning = false;
            cards.forEach(c => c.classList.remove('cp-near')); cards[k].classList.add('cp-win'); near = -1;
            const nm = cards[k].querySelector('.cp-name').textContent; say('🎉 ' + nm + '!', COLORS[k % 4]);
            const sr = stage.getBoundingClientRect(), cr = cards[k].getBoundingClientRect(), br = canvas.getBoundingClientRect();
            confetti(cr.left + cr.width / 2 - br.left, cr.top + cr.height / 2 - br.top); setTimeout(() => confetti(br.width / 2, br.height / 2), 260);
            mode = 'idle';
            setTimeout(function () { hub.disabled = false; origs[k].click(); setTimeout(() => banner.classList.remove('on'), 1500); }, 1500);
        })(performance.now());
    });
    window.addEventListener('resize', () => { if (crun) size(); });
})();
</script>
<script>
// ═══ HIGHLIGHTS SCRAPBOOK — tilted polaroids you can drag around, shuffle, and tap to open ═══
(function () {
    const track = document.getElementById('carouselTrack'); if (!track) return;
    const old = track.closest('.carousel-wrap'), dots = document.getElementById('carouselDots');
    const items = Array.prototype.slice.call(track.querySelectorAll('.carousel-card')).map(function (c, i) {
        const oc = c.getAttribute('onclick') || '', m = oc.match(/carouselCardClick\(\d+,\s*(true|false),\s*'([^']*)',\s*'((?:[^'\\]|\\.)*)'\)/);
        const img = c.querySelector('img'), vid = c.querySelector('video'), t = c.querySelector('.carousel-caption-title'), d = c.querySelector('.carousel-caption-desc');
        return { i: i, video: !!(m && m[1] === 'true'), url: m ? m[2] : '', img: img ? img.getAttribute('src') : null, vframe: vid ? vid.getAttribute('src') : null,
                 title: t ? t.textContent.trim() : '', desc: d ? d.textContent.trim() : '' };
    });
    if (!items.length || !old) return;
    const TAPE = ['#EC1D23', '#FDB515', '#36B449', '#28A9E2'], SHOW = 8;
    const wrap = document.createElement('div'); wrap.className = 'sb-wrap';
    wrap.innerHTML = '<div class="sb-board"></div>';
    old.parentNode.insertBefore(wrap, old); old.classList.add('sb-off'); if (dots) dots.classList.add('sb-off');
    const board = wrap.querySelector('.sb-board');
    const STK = [['🌴', 3, 4, 1.1], ['☀️', 90, 2, 1.2], ['📍', 92, 86, 1], ['🥥', 6, 24, .9], ['🐚', 5, 80, .95], ['⛰️', 20, 90, 1.1], ['🌊', 72, 92, 1.1], ['📸', 2, 42, 1], ['🧭', 95, 44, 1.05], ['🍍', 36, 92, .95], ['🦜', 93, 24, 1], ['⭐', 14, 8, .8], ['🏖️', 94, 66, .9], ['🪁', 4, 62, .95]];
    STK.forEach(function (s, k) { const e = document.createElement('div'); e.className = 'sb-sticker'; e.innerHTML = '<span>' + s[0] + '</span>'; const sp = e.querySelector('span'); sp.style.animationDelay = (-k * 0.9) + 's'; sp.style.animationDuration = (4 + (k % 4) * 0.8) + 's'; e.style.left = s[1] + '%'; e.style.top = s[2] + '%'; e.style.fontSize = 'calc(clamp(1.5rem,2.8vw,2.4rem) * ' + s[3] + ')'; board.appendChild(e); });

    let z = 100, pool = items.slice(), shown = [];
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function pick() {
        const a = items.slice(); for (let i = a.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); const t = a[i]; a[i] = a[j]; a[j] = t; }
        return a.slice(0, SHOW);
    }
    function render(first) {
        board.querySelectorAll('.sb-card').forEach(function (c) { c.remove(); });
        shown = first ? items.slice(0, SHOW) : pick();
        shown.forEach(function (it, k) {
            const c = document.createElement('div'); c.className = 'sb-card pop'; c.tabIndex = 0; c.setAttribute('role', 'button'); c.setAttribute('aria-label', it.title + ' — open');
            const r = (Math.random() * 10 - 5).toFixed(1);
            c.style.setProperty('--r', r + 'deg'); c.style.setProperty('--tr', (Math.random() * 10 - 5).toFixed(1) + 'deg'); c.style.setProperty('--tape', TAPE[(k + (first ? 0 : Math.floor(Math.random() * 4))) % 4]);
            c.style.setProperty('--m', ((k % 2) * 16 - 4) + 'px'); c.style.setProperty('--d', (k * 0.07) + 's');
            const media = it.img ? '<img alt="" loading="lazy" decoding="async" src="' + esc(it.img) + '">' : (it.vframe ? '<video src="' + esc(it.vframe) + '#t=0.5" preload="metadata" muted playsinline></video>' : '<div class="sb-ph">🏝️</div>');
            c.innerHTML = '<div class="sb-photo">' + media + (it.video ? '<span class="sb-play"><i class="bi bi-play-fill"></i></span>' : '') + '</div><div class="sb-cap">' + esc(it.title) + '</div>';
            c._it = it; c.addEventListener('animationend', function () { c.classList.remove('pop'); }); board.appendChild(c);
        });
    }
    const sec = wrap.closest('section') || document, ttl = sec.querySelector('h2 .hl') || sec.querySelector('h2');
    if (ttl) { ttl.classList.add('sb-secret'); ttl.addEventListener('click', function () { ttl.classList.remove('sb-jig'); void ttl.offsetWidth; ttl.classList.add('sb-jig'); render(false); }); ttl.addEventListener('animationend', function () { ttl.classList.remove('sb-jig'); }); }

    // ── drag + simple physics: cards and stickers knock each other away ──
    function P(el) { return el._p || (el._p = { x: parseFloat(el.style.getPropertyValue('--x')) || 0, y: parseFloat(el.style.getPropertyValue('--y')) || 0, vx: 0, vy: 0, r: parseFloat(el.style.getPropertyValue('--r')) || 0, vr: 0, light: el.classList.contains('sb-sticker') }); }
    function put(el) { const p = el._p; el.classList.add('moving'); el.style.setProperty('--x', p.x.toFixed(1) + 'px'); el.style.setProperty('--y', p.y.toFixed(1) + 'px'); if (!p.light) el.style.setProperty('--r', p.r.toFixed(1) + 'deg'); }
    let drag = null, looping = false, dv = { x: 0, y: 0 };
    function shift(bx, dx, dy) { bx.l += dx; bx.r += dx; bx.t += dy; bx.b += dy; }
    function loop() {
        const els = Array.prototype.slice.call(board.querySelectorAll('.sb-card, .sb-sticker')), br = board.getBoundingClientRect(), dragEl = drag && drag.moved ? drag.c : null;
        const bx = els.map(function (e) { const r = e.getBoundingClientRect(), sw = r.width * 0.14, sh = r.height * 0.14; return { l: r.left + sw, r: r.right - sw, t: r.top + sh, b: r.bottom - sh }; });
        const touched = new Set(), pr = els.map(P);
        els.forEach(function (e, i) {
            if (e === dragEl) return; const p = pr[i]; if (Math.abs(p.vx) + Math.abs(p.vy) + Math.abs(p.vr) < 0.05) { p.vx = p.vy = p.vr = 0; e.classList.remove('moving'); return; }
            p.x += p.vx; p.y += p.vy; shift(bx[i], p.vx, p.vy); p.vx *= 0.93; p.vy *= 0.93; p.r = Math.max(-16, Math.min(16, p.r + p.vr)); p.vr *= 0.88; touched.add(i);
            const L = br.left - 4, R = br.right + 4, T = br.top - 4, B = br.bottom + 4;   // keep everything on the board
            if (bx[i].l < L) { const d = L - bx[i].l; p.x += d; shift(bx[i], d, 0); p.vx = Math.abs(p.vx) * 0.6; }
            if (bx[i].r > R) { const d = bx[i].r - R; p.x -= d; shift(bx[i], -d, 0); p.vx = -Math.abs(p.vx) * 0.6; }
            if (bx[i].t < T) { const d = T - bx[i].t; p.y += d; shift(bx[i], 0, d); p.vy = Math.abs(p.vy) * 0.6; }
            if (bx[i].b > B) { const d = bx[i].b - B; p.y -= d; shift(bx[i], 0, -d); p.vy = -Math.abs(p.vy) * 0.6; }
        });
        for (let i = 0; i < els.length; i++) for (let j = i + 1; j < els.length; j++) {
            const a = bx[i], b = bx[j], pa = pr[i], pb = pr[j]; if (pa.light && pb.light) continue;
            const ox = Math.min(a.r, b.r) - Math.max(a.l, b.l), oy = Math.min(a.b, b.b) - Math.max(a.t, b.t); if (ox <= 0 || oy <= 0) continue;
            const ax = ox < oy, pen = ax ? ox : oy, s = ax ? (((a.l + a.r) / 2) < ((b.l + b.r) / 2) ? 1 : -1) : (((a.t + a.b) / 2) < ((b.t + b.b) / 2) ? 1 : -1);
            const di = els[i] === dragEl, dj = els[j] === dragEl;
            function kick(p, sign, strength) { if (ax) { p.vx = sign * strength; p.vy += (Math.random() - 0.5) * 3; } else { p.vy = sign * strength; p.vx += (Math.random() - 0.5) * 3; } p.vr = (Math.random() - 0.5) * 16; }
            function move(idx, sign, amt) { const p = pr[idx]; if (ax) { p.x += sign * amt; shift(bx[idx], sign * amt, 0); } else { p.y += sign * amt; shift(bx[idx], 0, sign * amt); } touched.add(idx); }
            if (di || dj) { const o = di ? j : i, sg = di ? s : -s, sp = Math.hypot(dv.x, dv.y); move(o, sg, pen); kick(pr[o], sg, Math.max(6, sp * 0.9)); if (!pr[o].light) { pr[o].vx += dv.x * 0.35; pr[o].vy += dv.y * 0.35; } }
            else if (pa.light || pb.light) { const L = pa.light ? i : j, sg = pa.light ? -s : s; move(L, sg, pen); kick(pr[L], sg, 5); }
            else { move(i, -s, pen / 2); move(j, s, pen / 2); const va = ax ? pa.vx : pa.vy, vb = ax ? pb.vx : pb.vy; kick(pa, -s, Math.max(3, Math.abs(vb) * 0.7)); kick(pb, s, Math.max(3, Math.abs(va) * 0.7)); }
        }
        touched.forEach(function (i) { put(els[i]); });
        dv.x *= 0.8; dv.y *= 0.8;
        if (dragEl || pr.some(function (p) { return Math.abs(p.vx) + Math.abs(p.vy) + Math.abs(p.vr) > 0.05; })) requestAnimationFrame(loop); else looping = false;
    }
    function wake() { if (!looping) { looping = true; requestAnimationFrame(loop); } }
    board.addEventListener('pointerdown', function (e) {
        const c = e.target.closest('.sb-card'); if (!c || e.pointerType === 'touch' || e.button !== 0) return;
        const p = P(c); drag = { c: c, sx: e.clientX, sy: e.clientY, ox: p.x, oy: p.y, lx: e.clientX, ly: e.clientY, moved: false }; c.setPointerCapture(e.pointerId);
    });
    board.addEventListener('pointermove', function (e) {
        if (!drag) return; const dx = e.clientX - drag.sx, dy = e.clientY - drag.sy;
        if (!drag.moved && Math.abs(dx) + Math.abs(dy) < 6) return;
        if (!drag.moved) { drag.moved = true; drag.c.classList.add('drag', 'moving'); drag.c.style.zIndex = ++z; }
        dv.x = dv.x * 0.4 + (e.clientX - drag.lx) * 0.6; dv.y = dv.y * 0.4 + (e.clientY - drag.ly) * 0.6; drag.lx = e.clientX; drag.ly = e.clientY;
        const p = P(drag.c); p.x = drag.ox + dx; p.y = drag.oy + dy; p.r = 0; put(drag.c); wake();
    });
    function end() { if (!drag) return; const d = drag; drag = null; d.c.classList.remove('drag'); if (d.moved) { const p = P(d.c); p.vx = dv.x * 0.5; p.vy = dv.y * 0.5; d.c._justDragged = true; setTimeout(function () { d.c._justDragged = false; }, 60); wake(); } }
    board.addEventListener('pointerup', end); board.addEventListener('pointercancel', end);
    board.addEventListener('click', function (e) { const c = e.target.closest('.sb-card'); if (!c || c._justDragged) return; openItem(c._it); });
    board.addEventListener('keydown', function (e) { if ((e.key === 'Enter' || e.key === ' ') && e.target.classList.contains('sb-card')) { e.preventDefault(); openItem(e.target._it); } });

    // viewer
    const lb = document.createElement('div'); lb.className = 'sb-lb'; lb.setAttribute('role', 'dialog'); lb.setAttribute('aria-modal', 'true');
    lb.innerHTML = '<div class="sb-lb-card"><button type="button" class="sb-lb-x" aria-label="Close"><i class="bi bi-x-lg"></i></button><button type="button" class="sb-lb-n p" aria-label="Previous"><i class="bi bi-chevron-left"></i></button><img class="sb-lb-img" alt=""><div class="sb-lb-t"></div><p class="sb-lb-d"></p><button type="button" class="sb-lb-n nx" aria-label="Next"><i class="bi bi-chevron-right"></i></button></div>';
    document.body.appendChild(lb);
    const lImg = lb.querySelector('.sb-lb-img'), lT = lb.querySelector('.sb-lb-t'), lD = lb.querySelector('.sb-lb-d');
    let cur = -1; const photos = items.filter(function (i) { return !i.video && i.img; });
    function showPhoto(k) { cur = (k + photos.length) % photos.length; const it = photos[cur]; lImg.src = it.img; lT.textContent = it.title; lD.textContent = it.desc; lD.style.display = it.desc ? '' : 'none'; lb.classList.add('show'); }
    function closeLb() { lb.classList.remove('show'); lImg.removeAttribute('src'); }
    function openItem(it) {
        if (it.video && it.url) { if (window.openVideoLightbox) window.openVideoLightbox(it.url, it.title); return; }
        if (!it.img) return; showPhoto(photos.indexOf(it));
    }
    lb.addEventListener('click', function (e) { if (e.target === lb) closeLb(); });
    lb.querySelector('.sb-lb-x').addEventListener('click', closeLb);
    lb.querySelector('.p').addEventListener('click', function () { showPhoto(cur - 1); }); lb.querySelector('.nx').addEventListener('click', function () { showPhoto(cur + 1); });
    document.addEventListener('keydown', function (e) { if (!lb.classList.contains('show')) return; if (e.key === 'Escape') closeLb(); else if (e.key === 'ArrowLeft') showPhoto(cur - 1); else if (e.key === 'ArrowRight') showPhoto(cur + 1); });

    // render when it scrolls into view so the cards pop in
    render(true); board.classList.add('wait'); board.querySelectorAll('.sb-card').forEach(function (c) { c.style.animationPlayState = 'paused'; c.style.opacity = '0'; });
    function go() { board.querySelectorAll('.sb-card').forEach(function (c) { c.style.animationPlayState = ''; c.style.opacity = ''; }); }
    if ('IntersectionObserver' in window) { const io = new IntersectionObserver(function (es) { if (es[0].isIntersecting) { go(); io.disconnect(); } }, { threshold: 0.15 }); io.observe(board); } else go();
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
<script>
// ═══ VIDEO PLAYER — caption + colour per video ═══
(function () {
    const inner = document.querySelector('#videoLightbox .video-lightbox-inner'); if (!inner || typeof window.openVideoLightbox !== 'function') return;
    const cap = document.createElement('div'); cap.className = 'vl-cap'; const stamp = document.createElement('div'); stamp.className = 'vl-stamp'; stamp.textContent = 'Video';
    inner.appendChild(cap); inner.appendChild(stamp);
    const COLORS = ['#EC1D23', '#FDB515', '#36B449', '#28A9E2']; let n = 0;
    const orig = window.openVideoLightbox;
    window.openVideoLightbox = function (url, title) {
        cap.textContent = title || ''; const c = COLORS[n++ % 4]; inner.style.setProperty('--vc', c);
        return orig.apply(this, arguments);
    };
})();
</script>
<script>
// ═══ HOME TITLE — letters hop in a wave under the cursor (and once on load) ═══
(function () {
    const h = document.querySelector('.hero h1'); if (!h || h.dataset.wave) return; h.dataset.wave = '1';
    const label = h.textContent.replace(/\s+/g, ' ').trim(); h.setAttribute('aria-label', label);
    const PAL = ['#EC1D23', '#FDB515', '#36B449', '#28A9E2'], letters = [];
    function split(node) {
        Array.prototype.slice.call(node.childNodes).forEach(function (n) {
            if (n.nodeType === 3) {
                const frag = document.createDocumentFragment(); let word = null;
                n.textContent.split(/(\s+)/).forEach(function (part) {
                    if (!part) return;
                    if (/^\s+$/.test(part)) { frag.appendChild(document.createTextNode(' ')); word = null; return; }
                    word = document.createElement('span'); word.className = 'hw'; word.setAttribute('aria-hidden', 'true');
                    Array.from(part).forEach(function (ch) { const c = document.createElement('span'); c.className = 'hc'; c.textContent = ch; c.style.setProperty('--hc', PAL[letters.length % 4]); letters.push(c); word.appendChild(c); });
                    frag.appendChild(word);
                });
                node.replaceChild(frag, n);
            } else if (n.nodeType === 1 && !n.classList.contains('hw')) split(n);
        });
    }
    split(h);
    letters.forEach(function (c, i) { c.classList.add('intro'); c.style.setProperty('--hd', (1.3 + i * 0.045) + 's'); });
    h.classList.add('hw-ready');
    setTimeout(function () { letters.forEach(function (c) { c.classList.remove('intro'); }); }, 1300 + letters.length * 45 + 1100);

    const R = 120; let px = null, py = null, raf = 0, active = false;
    function frame() {
        raf = 0; if (px === null) return;
        letters.forEach(function (c) {
            const r = c.getBoundingClientRect(); if (!r.width) return;
            const cx = r.left + r.width / 2, cy = r.top + r.height / 2 - (parseFloat(c._ty) || 0), dx = px - cx, dy = py - cy, d = Math.hypot(dx, dy);
            if (d < R) { const f = 1 - d / R, f2 = f * f * (3 - 2 * f); c._ty = -f2 * 26; c.style.transform = 'translateY(' + c._ty.toFixed(1) + 'px) scale(' + (1 + f2 * 0.2).toFixed(3) + ') rotate(' + (-dx / R * 7).toFixed(1) + 'deg)'; c.classList.toggle('hot', f > 0.45); }
            else if (c._ty) { c._ty = 0; c.style.transform = ''; c.classList.remove('hot'); }
        });
    }
    function queue() { if (!raf) raf = requestAnimationFrame(frame); }
    function near(e) { const r = h.getBoundingClientRect(); return e.clientX > r.left - 140 && e.clientX < r.right + 140 && e.clientY > r.top - 140 && e.clientY < r.bottom + 140; }
    window.addEventListener('pointermove', function (e) { if (near(e)) { px = e.clientX; py = e.clientY; active = true; queue(); } else if (active) { active = false; px = -9999; py = -9999; queue(); setTimeout(function () { if (!active) px = null; }, 80); } }, { passive: true });
    h.addEventListener('pointerdown', function (e) { px = e.clientX; py = e.clientY; active = true; queue(); });
    window.addEventListener('pointerup', function (e) { if (e.pointerType === 'touch') { px = -9999; py = -9999; queue(); } });
})();
</script>
<script>
// (button magnet removed — buttons no longer move)
</script>
<script>
// ═══ HOVER — stat tiles replay their count-up ═══
(function () {
    if (typeof window.animateCount !== 'function') return;
    document.querySelectorAll('.glance .stat-item').forEach(function (t) {
        const v = t.querySelector('.stat-val'); if (!v) return; let last = 0;
        t.addEventListener('pointerenter', function () {
            const now = Date.now(); if (now - last < 1800) return; last = now;
            if (v.dataset.count) window.animateCount(v, parseInt(v.dataset.count, 10)); else if (v.dataset.decimal) window.animateCount(v, parseFloat(v.dataset.decimal), true);
        });
    });
})();
</script>
<script>
// ═══ BARANGAY MAP — flag drops on click, title rises, picked barangay enlarges ═══
(function () {
    const svg = document.getElementById('bmSvg'), g = document.getElementById('bmG'); if (!svg || !g) return;
    const NS = 'http://www.w3.org/2000/svg', COL = ['#EC1D23', '#FDB515', '#36B449', '#28A9E2'];
    const paths = Array.prototype.slice.call(g.querySelectorAll('.bm-p'));
    let flag = null, busy = false;
    function flagSvg(cx, cy) {
        const f = document.createElementNS(NS, 'g'); f.setAttribute('class', 'bm-flag'); f.setAttribute('transform', 'translate(' + cx + ',' + cy + ')');
        f.innerHTML = '<ellipse class="fl-sh" cx="0" cy="0" rx="16" ry="4.5" fill="rgba(0,0,0,.32)" opacity="0"/><g class="fl-drop"><g class="fl-sway">' +
            '<line x1="0" y1="0" x2="0" y2="-78" stroke="#5a3b1e" stroke-width="4" stroke-linecap="round"/><circle cx="0" cy="-80" r="4.5" fill="#FDB515" stroke="#b9820a" stroke-width="1.2"/>' +
            '<g class="fl-cloth"><path d="M2 -76 H58 V-48 H2 Z" fill="#EC1D23"/><path d="M2 -76 H58 V-62 H2 Z" fill="#28A9E2"/><path d="M2 -76 L30 -62 L2 -48 Z" fill="#fff"/>' +
            '<circle cx="9" cy="-62" r="3.4" fill="#FDB515"/><path d="M2 -76 H58 V-48 H2 Z" fill="none" stroke="rgba(0,0,0,.18)" stroke-width="1"/></g></g></g>';
        const sw = svg.getBoundingClientRect().width || 1080, sc = Math.min(3.6, Math.max(1.4, 95 / (78 * sw / 1080)));
        f.setAttribute('transform', 'translate(' + cx + ',' + cy + ') scale(' + sc.toFixed(2) + ')');
        const ring = document.createElementNS(NS, 'ellipse'); ring.setAttribute('cx', 0); ring.setAttribute('cy', 0); ring.setAttribute('fill', 'none'); ring.setAttribute('stroke', '#fff'); ring.setAttribute('stroke-width', 2.5); ring.setAttribute('opacity', 0); f.insertBefore(ring, f.firstChild);
        const drop = f.querySelector('.fl-drop'), sway = f.querySelector('.fl-sway'), cloth = f.querySelector('.fl-cloth'), sh = f.querySelector('.fl-sh');
        const T0 = performance.now(), FALL = 800, H = 240 * Math.max(1, sc / 1.4);
        function tick(now) {
            if (!f.isConnected) return;
            const t = now - T0, k = Math.min(t / FALL, 1), air = t < FALL;
            let y = air ? -H * (1 - Math.pow(k, 1.8)) : 0, x = 0, ang, org = '0 -78', sy = 1;
            if (air) {
                ang = 40 * (1 - .45 * k) * Math.cos(t / 90); x = 18 * (1 - k) * Math.sin(t / 240 + 1);
            } else {
                const s = t - FALL; org = '0 0'; ang = 11 * Math.exp(-s / 200) * Math.cos(s / 50);
                sy = s < 160 ? 1 - .1 * Math.sin(s / 160 * Math.PI) : 1;
                ring.setAttribute('rx', (8 + s * .06).toFixed(1)); ring.setAttribute('ry', (2.5 + s * .018).toFixed(1)); ring.setAttribute('opacity', Math.max(0, .85 - s / 700).toFixed(2));
            }
            drop.setAttribute('transform', 'translate(' + x.toFixed(1) + ',' + y.toFixed(1) + ') scale(1 ' + sy + ')');
            drop.setAttribute('opacity', Math.min(1, t / 250).toFixed(2));
            sway.setAttribute('transform', 'rotate(' + ang.toFixed(2) + ' ' + org + ')');
            const w = Math.sin(t / 130), sk = 6 * w, sx = 0.93 + 0.07 * Math.cos(t / 130);
            cloth.setAttribute('transform', 'translate(2 -62) skewY(' + sk.toFixed(2) + ') scale(' + sx.toFixed(3) + ' 1) translate(-2 62)');
            sh.setAttribute('opacity', (air ? Math.pow(k, 1.8) : 1).toFixed(2)); sh.setAttribute('rx', (5 + 11 * Math.pow(k, 1.8)).toFixed(1));
            requestAnimationFrame(tick);
        }
        requestAnimationFrame(tick);
        return f;
    }
    window.bmFlagDrop = function (p, open) {
        if (busy) return; busy = true;
        paths.forEach(function (x) { x.classList.remove('picked'); });
        p.classList.add('picked'); g.appendChild(p);
        if (flag) flag.remove();
        flag = flagSvg(p.dataset.cx, p.dataset.cy); svg.appendChild(flag); document.getElementById('bmMapCard').classList.add('bm-fall');
        setTimeout(function () { busy = false; open(); }, 1250);
    };
    // title letters
    const h2 = document.querySelector('.bm-text h2');
    if (h2 && !h2.dataset.bm) {
        h2.dataset.bm = 1; let n = 0;
        (function walk(node) {
            Array.prototype.slice.call(node.childNodes).forEach(function (ch) {
                if (ch.nodeType === 3) {
                    const frag = document.createDocumentFragment();
                    ch.textContent.split(/(\s+)/).forEach(function (w) {
                        if (!w) return; if (/^\s+$/.test(w)) { frag.appendChild(document.createTextNode(' ')); return; }
                        const ws = document.createElement('span'); ws.className = 'bw';
                        w.split('').forEach(function (l) { const s = document.createElement('span'); s.className = 'bc'; s.style.setProperty('--i', n++); s.textContent = l; ws.appendChild(s); });
                        frag.appendChild(ws);
                    });
                    node.replaceChild(frag, ch);
                } else if (ch.nodeType === 1) walk(ch);
            });
        })(h2);
        h2.setAttribute('aria-label', h2.textContent.replace(/\s+/g, ' ').trim()); h2.classList.add('bm-split');
    }
    const card = document.getElementById('bmMapCard'), sec = document.getElementById('barangays');
    let done = false;
    function go() { if (done) return; done = true; card.classList.add('bm-go-in'); if (h2) { h2.classList.add('in'); setTimeout(function () { h2.classList.add('rest'); }, 2600); } }
    if ('IntersectionObserver' in window) { new IntersectionObserver(function (e, o) { if (e[0].isIntersecting) { go(); o.disconnect(); } }, { threshold: .35 }).observe(sec); } else go();
    console.log('[bmap] ready');
})();
</script>
<script>
// ═══ EVENTS — bunting, flip dates, countdown, confetti ═══
(function () {
    const sec = document.getElementById('events'); if (!sec) return;
    const COL = ['#EC1D23', '#FDB515', '#36B449', '#28A9E2'], NS = 'http://www.w3.org/2000/svg';
    // bunting
    const bun = document.createElement('div'); bun.className = 'ev-bunting'; bun.setAttribute('aria-hidden', 'true'); sec.insertBefore(bun, sec.firstChild);
    function build() {
        const w = bun.clientWidth || sec.clientWidth, n = Math.max(6, Math.floor(w / 58)), sag = 12;
        bun.innerHTML = '<svg viewBox="0 0 1000 46" preserveAspectRatio="none"><path d="M0 4 Q500 ' + (4 + 2 * sag) + ' 1000 4"/></svg>';
        for (let i = 0; i < n; i++) {
            const t = (i + .5) / n, f = document.createElement('span'); f.className = 'ev-flag';
            f.style.left = (t * 100) + '%'; f.style.top = (4 + 4 * sag * t * (1 - t) + 1) + 'px'; f.style.background = COL[i % 4];
            f.style.animationDelay = (-(i * .37) % 2.6).toFixed(2) + 's'; bun.appendChild(f);
        }
    }
    build(); let rt; window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(build, 200); });
    // flip date tiles + pills
    const cards = Array.prototype.slice.call(sec.querySelectorAll('.ev-card[data-start]'));
    const MON = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'], now = Date.now();
    cards.forEach(function (c, i) {
        const s = new Date(c.dataset.start), e = c.dataset.end ? new Date(c.dataset.end) : s; if (isNaN(s)) return;
        const tile = document.createElement('div'); tile.className = 'ev-tile'; tile.style.setProperty('--k', i);
        tile.innerHTML = '<span class="ev-mon">' + MON[s.getMonth()] + '</span><span class="ev-day">' + s.getDate() + '</span>'; c.appendChild(tile);
        const live = s <= now && e >= now, soon = s > now && (s - now) < 7 * 864e5;
        if (live || soon) { const p = document.createElement('div'); p.className = 'ev-pill' + (live ? ' live' : ''); p.textContent = live ? 'Live now' : 'Happening soon'; c.appendChild(p); }
    });
    const wrap = document.getElementById('evGrid');
    if (wrap) { const go = function () { wrap.classList.add('ev-in'); }; if ('IntersectionObserver' in window) new IntersectionObserver(function (en, o) { if (en[0].isIntersecting) { go(); o.disconnect(); } }, { threshold: .25 }).observe(wrap); else go(); }
    // countdown
    const lede = sec.querySelector('.section-lede');
    if (lede && cards.length) {
        const box = document.createElement('div'); box.className = 'ev-count'; box.hidden = true; lede.insertAdjacentElement('afterend', box);
        const list = cards.map(function (c) { return { n: c.dataset.name, s: new Date(c.dataset.start), e: c.dataset.end ? new Date(c.dataset.end) : new Date(c.dataset.start) }; }).filter(function (x) { return !isNaN(x.s); });
        const pad = function (v) { return String(v).padStart(2, '0'); };
        function tick() {
            const t = Date.now(); let tgt = null, live = false;
            list.forEach(function (x) { if (x.s <= t && x.e >= t) { if (!live || x.e < tgt.e) tgt = x; live = true; } });
            if (!live) list.forEach(function (x) { if (x.s > t && (!tgt || x.s < tgt.s)) tgt = x; });
            if (!tgt) { box.hidden = true; return; }
            const d = Math.max(0, (live ? tgt.e : tgt.s) - t), dd = Math.floor(d / 864e5), hh = Math.floor(d % 864e5 / 36e5), mm = Math.floor(d % 36e5 / 6e4), ss = Math.floor(d % 6e4 / 1e3);
            box.hidden = false; box.classList.toggle('live', live);
            box.innerHTML = '<span class="ev-count-lbl">' + (live ? 'Happening now' : 'Next up') + '</span><b>' + tgt.n.replace(/[<>&]/g, '') + '</b><span class="ev-units"><i><u>' + pad(dd) + '</u>days</i><i><u>' + pad(hh) + '</u>hrs</i><i><u>' + pad(mm) + '</u>min</i><i><u>' + pad(ss) + '</u>sec</i></span>' + (live ? '<small style="font-weight:700;color:#5f6368">left</small>' : '');
        }
        tick(); setInterval(tick, 1000);
    }
    // confetti on open
    function confetti() {
        const cx = innerWidth / 2, cy = innerHeight * .42;
        for (let i = 0; i < 46; i++) {
            const p = document.createElement('i'), a = Math.random() * Math.PI * 2, v = 160 + Math.random() * 300, w = 6 + Math.random() * 7;
            p.style.cssText = 'position:fixed;z-index:5000;left:' + cx + 'px;top:' + cy + 'px;width:' + w + 'px;height:' + (w * (Math.random() > .5 ? 1 : .5)) + 'px;background:' + COL[i % 4] + ';border-radius:' + (Math.random() > .6 ? '50%' : '2px') + ';pointer-events:none';
            document.body.appendChild(p);
            const dx = Math.cos(a) * v, dy = Math.sin(a) * v - 120;
            p.animate([{ transform: 'translate(0,0) rotate(0)', opacity: 1 }, { transform: 'translate(' + dx + 'px,' + dy + 'px) rotate(' + (Math.random() * 720 - 360) + 'deg)', opacity: 1, offset: .55 }, { transform: 'translate(' + dx * 1.15 + 'px,' + (dy + 380) + 'px) rotate(' + (Math.random() * 900 - 450) + 'deg)', opacity: 0 }], { duration: 1500 + Math.random() * 700, easing: 'cubic-bezier(.2,.7,.4,1)' }).onfinish = function () { p.remove(); };
        }
    }
    cards.forEach(function (c) {
        c.addEventListener('click', function () {
            const i = parseInt(c.dataset.index, 10), m = document.querySelector('.events-modal');
            if (typeof window.eventsCardClick !== 'function') return;
            window.eventsCardClick(i); if (m && !m.classList.contains('open')) window.eventsCardClick(i);
            confetti();
        });
    });
    console.log('[events] ' + cards.length + ' cards');
})();
</script>
@include('landingpage.partials.mobile-fixes')
</body>
</html>