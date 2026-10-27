@extends('layouts.app')

@section('title', 'Content Manager - Opol Tourism')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">
        <div class="container-fluid py-4">

            {{-- Header --}}
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h4 class="fw-bold mb-1" style="color:#2d1f1c;font-family:'Playfair Display',serif;">
                        <i class="bi bi-collection-play me-2" style="color:#e85d4f"></i>Content Manager
                    </h4>
                    <p class="mb-0 small" style="color:#9b7b6e">
                        Manage login page slideshows and the public landing page's highlights, in one place.
                    </p>
                </div>
                <button class="btn btn-primary" id="headerAddBtn" data-bs-toggle="modal" data-bs-target="#addSlideModal">
                    <i class="bi bi-plus-lg me-1"></i> Add Photo
                </button>
            </div>

            {{-- Alerts --}}
            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="bi bi-check-circle me-2"></i>{{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="bi bi-exclamation-triangle me-2"></i>{{ $errors->first() }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            {{-- Platform tabs --}}
            <ul class="nav mb-0" id="platformTabs" role="tablist"
                style="border-bottom: 2px solid #f0e4dc; gap: 4px;">
                <li class="nav-item" role="presentation">
                    <button class="nav-link d-flex align-items-center gap-2 {{ session('active_tab', 'web') === 'web' ? 'active' : '' }}"
                            id="web-tab" data-bs-toggle="tab" data-bs-target="#webPanel"
                            type="button" role="tab" data-add-target="slide" data-add-platform="web"
                            style="border:none;border-radius:10px 10px 0 0;font-weight:600;font-size:0.9rem;padding:10px 20px;color:#9b7b6e;background:transparent;">
                        <i class="bi bi-display"></i> Web
                        <span style="display:inline-flex;align-items:center;justify-content:center;min-width:22px;height:22px;padding:0 7px;border-radius:999px;font-size:0.72rem;font-weight:700;background:rgba(232,93,79,0.12);color:#c73e2f;">{{ count($webSlides) }}</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link d-flex align-items-center gap-2 {{ session('active_tab') === 'mobile' ? 'active' : '' }}"
                            id="mobile-tab" data-bs-toggle="tab" data-bs-target="#mobilePanel"
                            type="button" role="tab" data-add-target="slide" data-add-platform="mobile"
                            style="border:none;border-radius:10px 10px 0 0;font-weight:600;font-size:0.9rem;padding:10px 20px;color:#9b7b6e;background:transparent;">
                        <i class="bi bi-phone"></i> Mobile
                        <span style="display:inline-flex;align-items:center;justify-content:center;min-width:22px;height:22px;padding:0 7px;border-radius:999px;font-size:0.72rem;font-weight:700;background:rgba(232,93,79,0.12);color:#c73e2f;">{{ count($mobileSlides) }}</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link d-flex align-items-center gap-2 {{ session('active_tab') === 'landing' ? 'active' : '' }}"
                            id="landing-tab" data-bs-toggle="tab" data-bs-target="#landingPanel"
                            type="button" role="tab" data-add-target="highlight"
                            style="border:none;border-radius:10px 10px 0 0;font-weight:600;font-size:0.9rem;padding:10px 20px;color:#9b7b6e;background:transparent;">
                        <i class="bi bi-stars"></i> Landing Page
                        <span style="display:inline-flex;align-items:center;justify-content:center;min-width:22px;height:22px;padding:0 7px;border-radius:999px;font-size:0.72rem;font-weight:700;background:rgba(45,212,191,0.15);color:#1a8a7d;">{{ count($highlights) }}</span>
                    </button>
                </li>
            </ul>

            {{-- Tab active style --}}
            <style>
                #platformTabs .nav-link.active { background:#ffffff !important; color:#2d1f1c !important; border-bottom:2px solid #e85d4f !important; margin-bottom:-2px; }
                #platformTabs .nav-link:hover:not(.active) { background:rgba(240,235,224,0.6) !important; color:#2d1f1c !important; }
                .form-switch .form-check-input:checked { background-color:#2d6a4f; border-color:#2d6a4f; }
                .tag-btn.btn-secondary, .edit-tag-btn.btn-secondary { background:#e85d4f !important; border-color:#e85d4f !important; color:white !important; }
                .platform-opt.active-platform { border-color:#2d6a4f !important; background:rgba(45,106,79,0.05) !important; }
                .media-opt.active-media { border-color:#1a8a7d !important; background:rgba(45,212,191,0.06) !important; }
                .landing-section-head { display:flex; align-items:center; gap:12px; margin-bottom:14px; scroll-margin-top:90px; }
                html { scroll-behavior:smooth; }
                .landing-subnav {
                    position:sticky; top:0; z-index:10; display:flex; flex-wrap:wrap; gap:8px;
                    background:#fefcf8; padding:12px 0 16px; margin-bottom:8px; border-bottom:1px solid #f0e4dc;
                }
                .landing-subnav a {
                    font-size:.8rem; font-weight:600; color:#5c4038; text-decoration:none;
                    padding:6px 12px; border-radius:999px; border:1px solid #f0e4dc; background:#fff;
                    transition:background-color .15s, border-color .15s, color .15s;
                }
                .landing-subnav a:hover { background:rgba(13,148,136,.08); border-color:#0d9488; color:#0d9488; }
                .landing-section-num { width:28px; height:28px; border-radius:50%; background:#0d9488; color:#fff; font-weight:800; font-size:.85rem; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
                .landing-edit-card { background:#fefcf8; border:1px solid #f0e4dc; border-radius:10px; padding:14px; }
                .landing-section-card { border-radius:14px; padding:18px 18px 22px; margin-bottom:18px; border:1px solid; }
                .landing-section-card-hero       { background:#fefcf8; border-color:#f0e4dc; }
                .landing-section-card-news       { background:rgba(40,169,226,.06); border-color:rgba(40,169,226,.22); }
                .landing-section-card-events     { background:rgba(232,93,79,.05); border-color:rgba(232,93,79,.18); }
                .landing-section-card-terrain    { background:rgba(13,148,136,.05); border-color:rgba(13,148,136,.18); }
                .landing-section-card-highlights { background:rgba(232,161,61,.08); border-color:rgba(232,161,61,.22); }
                .landing-section-card-spots      { background:rgba(45,106,79,.05); border-color:rgba(45,106,79,.18); }
                .landing-section-card-getapp     { background:rgba(111,66,193,.05); border-color:rgba(111,66,193,.18); }
                .landing-section-card-music      { background:rgba(37,99,235,.05); border-color:rgba(37,99,235,.18); }
                /* ── Admin music preview mini-bar — fixed to the bottom of
                   the viewport, shown only while a track row's own native
                   player is playing. Mirrors that element rather than
                   playing its own separate audio (see the JS below). ── */
                .admin-music-bar {
                    position:fixed; left:50%; bottom:20px; transform:translateX(-50%);
                    z-index:1050; display:none; align-items:center; gap:12px;
                    background:#2d1f1c; color:#fff; border-radius:999px;
                    padding:8px 16px 8px 8px; box-shadow:0 12px 30px -8px rgba(0,0,0,.35);
                    max-width:min(420px, calc(100vw - 40px));
                }
                .admin-music-bar.visible { display:flex; }
                .admin-music-bar-btn {
                    flex-shrink:0; width:34px; height:34px; border-radius:50%; border:none;
                    background:rgba(37,99,235,.25); color:#7ba8ff; font-size:.95rem; cursor:pointer;
                    display:flex; align-items:center; justify-content:center;
                }
                .admin-music-bar-btn:hover { background:rgba(37,99,235,.4); }
                .admin-music-bar-info { display:flex; flex-direction:column; gap:4px; min-width:0; flex:1; }
                .admin-music-bar-title { font-size:.74rem; font-weight:600; color:#fff; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
                .admin-music-bar-progress-row { display:flex; align-items:center; gap:7px; }
                .admin-music-bar-time { font-size:.62rem; color:rgba(255,255,255,.6); flex-shrink:0; width:30px; }
                .admin-music-bar-time.time-end { text-align:right; }
                .admin-music-bar-scrubber {
                    -webkit-appearance:none; appearance:none; flex:1; height:4px; border-radius:2px;
                    background:rgba(255,255,255,.2); cursor:pointer; outline:none;
                }
                .admin-music-bar-scrubber::-webkit-slider-thumb {
                    -webkit-appearance:none; width:11px; height:11px; border-radius:50%;
                    background:#2563eb; cursor:pointer; box-shadow:0 0 6px 1px rgba(37,99,235,.7);
                }
                .admin-music-bar-scrubber::-moz-range-thumb { width:11px; height:11px; border-radius:50%; border:none; background:#2563eb; cursor:pointer; }
                .admin-music-bar-scrubber::-moz-range-progress { background:#2563eb; height:4px; border-radius:2px; }
                .admin-music-bar-close {
                    flex-shrink:0; width:26px; height:26px; border-radius:50%; border:none;
                    background:rgba(255,255,255,.08); color:rgba(255,255,255,.7); font-size:.85rem; cursor:pointer;
                    display:flex; align-items:center; justify-content:center;
                }
                .admin-music-bar-close:hover { background:rgba(255,255,255,.18); color:#fff; }
                .landing-section-card .landing-edit-card { background:#fff; }
                .landing-section-card .sec-bg-card { background:#fff; }
                .hero-media-row { display:flex; gap:8px; }
                .hero-media-card {
                    flex:1; display:flex; flex-direction:column; align-items:center; gap:4px;
                    padding:10px 8px; border:1.5px solid #f0e4dc; border-radius:10px;
                    cursor:pointer; transition:all .15s; background:#fff;
                }
                .hero-media-card i { font-size:1.05rem; color:#9b7b6e; transition:color .15s; }
                .hero-media-card span { font-size:.72rem; font-weight:600; color:#5c4038; }
                .hero-media-card:hover { border-color:#0d9488; background:rgba(13,148,136,0.04); }
                .hero-media-card.active-media-sm { border-color:#0d9488; background:rgba(13,148,136,0.08); box-shadow:0 0 0 3px rgba(13,148,136,0.1); }
                .hero-media-card.active-media-sm i { color:#0d9488; }
                .hero-current-photo { display:flex; align-items:center; gap:10px; margin-bottom:10px; padding:8px; background:#fff; border:1px solid #f0e4dc; border-radius:10px; }
                .hero-current-photo img { width:70px; height:48px; object-fit:cover; border-radius:6px; }
                .hero-current-photo span { font-size:.76rem; color:#2d6a4f; font-weight:600; display:flex; align-items:center; gap:5px; }
                .hero-upload-zone { border:2px dashed #f0e4dc; border-radius:10px; padding:16px 12px; text-align:center; cursor:pointer; transition:all .15s; background:#fefcf8; }
                .hero-upload-zone:hover, .hero-upload-zone.dragover { border-color:#0d9488; background:rgba(13,148,136,0.04); }
                .hero-upload-zone i { font-size:1.6rem; color:#9b7b6e; }
                .hero-upload-zone p { font-size:.82rem; color:#5c4038; font-weight:600; margin-top:8px; }
                .hero-upload-hint { font-size:.72rem !important; color:#9b7b6e !important; font-weight:400 !important; margin-top:3px !important; }
                .hero-video-input { display:flex; align-items:center; gap:8px; border:1.5px solid #f0e4dc; border-radius:10px; padding:10px 12px; background:#fff; transition:border-color .15s; }
                .hero-video-input:focus-within { border-color:#0d9488; }
                .hero-video-input i { color:#9b7b6e; font-size:1.1rem; }
                .hero-video-input input { border:none; outline:none; flex:1; font-size:.85rem; background:transparent; }
                .video-source-toggle { display:flex; gap:8px; margin-bottom:10px; }
                .video-source-btn { flex:1; display:flex; align-items:center; justify-content:center; gap:6px; padding:9px; border:1.5px solid #f0e4dc; border-radius:9px; background:#fff; font-size:.78rem; font-weight:600; color:#9b7b6e; cursor:pointer; transition:all .15s; }
                .video-source-btn:hover { border-color:#0d9488; color:#5c4038; }
                .video-source-btn.active { border-color:#0d9488; background:rgba(13,148,136,0.08); color:#0d9488; }
                /* Section-background picker cards (About/Highlights/Spots/Get the App) — a
                   smaller, self-contained variant of the Hero media picker above, one per
                   section, each posting independently to its own section key. */
                .sec-bg-card { border:1px dashed #e0cfc4; background:#fffefb; }
                .sec-bg-card .landing-edit-card { background:#fff; }
            </style>

            <div class="tab-content">

                {{-- ── WEB PANEL ── --}}
                <div class="tab-pane fade {{ session('active_tab', 'web') === 'web' ? 'show active' : '' }}" id="webPanel" role="tabpanel">
                    <div class="card" style="border-radius:0 12px 12px 12px;border:1px solid #f0e4dc;border-top:none;">
                        <div class="card-body p-0">
                            @include('admin.slideshow._table', ['slides' => $webSlides, 'platform' => 'web'])
                        </div>
                    </div>
                </div>

                {{-- ── MOBILE PANEL ── --}}
                <div class="tab-pane fade {{ session('active_tab') === 'mobile' ? 'show active' : '' }}" id="mobilePanel" role="tabpanel">
                    <div class="card" style="border-radius:0 12px 12px 12px;border:1px solid #f0e4dc;border-top:none;">
                        <div class="card-body p-0">
                            @include('admin.slideshow._table', ['slides' => $mobileSlides, 'platform' => 'mobile'])
                        </div>
                    </div>
                </div>

                {{-- ── LANDING PAGE PANEL ── --}}
                <div class="tab-pane fade {{ session('active_tab') === 'landing' ? 'show active' : '' }}" id="landingPanel" role="tabpanel">
                    <div class="card" style="border-radius:0 12px 12px 12px;border:1px solid #f0e4dc;border-top:none;">
                        <div class="card-body p-4">

                            <div class="d-flex align-items-center gap-2 mb-4 p-3"
                                 style="background:rgba(13,148,136,0.08);border:1px solid rgba(13,148,136,0.2);border-radius:12px;">
                                <i class="bi bi-eye flex-shrink-0" style="color:#0d9488"></i>
                                <span class="small" style="color:#0d9488">
                                    This mirrors the public landing page top to bottom — each numbered section below controls the matching section there.
                                    <a href="{{ url('/') }}" target="_blank" style="color:#0d9488;font-weight:700;text-decoration:underline;">Preview the live page <i class="bi bi-box-arrow-up-right"></i></a>
                                </span>
                            </div>


                            <!-- Sub-navigation — jumps straight to a section instead of scrolling through the whole long tab -->
                            <div class="landing-subnav">
                                <a href="#section-hero">1. Hero</a>
                                <a href="#section-news">2. News</a>
                                <a href="#section-events">3. Events</a>
                                <a href="#section-terrain">4. About / Terrain</a>
                                <a href="#section-highlights">5. Highlights</a>
                                <a href="#section-spots">6. Spots</a>
                                <a href="#section-getapp">7. Get the App</a>
                                <a href="#section-music">8. Background Music</a>
                            </div>

                            {{-- Reusable partial-in-place for the 4 section-background pickers
                                 (About, Highlights, Spots, Get the App). Each one posts
                                 independently to admin.slideshow.section.update with its own
                                 $bgKey, so saving one never touches the others. --}}
                            @php
                                $sectionBgLabels = [
                                    'events'       => 'Events & Activities',
                                    'about'        => 'About / Terrain',
                                    'highlights'   => 'Highlights Gallery',
                                    'spots'        => 'Featured Spots',
                                    'get-app'      => 'Get the App',
                                    'get-app-card' => 'Get the App — Card Background',
                                ];
                            @endphp

                            {{-- ── 1. HERO ── --}}
                            <div class="landing-section-card landing-section-card-hero">
                            <div class="landing-section-head" id="section-hero">
                                <span class="landing-section-num">1</span>
                                <div>
                                    <h6 class="fw-bold mb-0" style="color:#2d1f1c;">Hero Section</h6>
                                    <p class="small mb-0" style="color:#9b7b6e;">The very top of the page — first thing every visitor sees.</p>
                                </div>
                            </div>

                            <form method="POST" action="{{ route('admin.slideshow.hero.update') }}" enctype="multipart/form-data" class="landing-edit-card mb-4" id="heroForm">
                                @csrf
                                @method('PUT')

                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Eyebrow label</label>
                                    <input type="text" name="eyebrow" class="form-control" value="{{ $hero['eyebrow'] ?? '' }}" placeholder="e.g. Misamis Oriental, Philippines" maxlength="255">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Main headline <span style="color:#e85d4f">*</span></label>
                                    <input type="text" name="title" class="form-control" value="{{ $hero['title'] ?? '' }}" required maxlength="255">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Subtitle</label>
                                    <textarea name="subtitle" class="form-control" rows="2" maxlength="1000">{{ $hero['subtitle'] ?? '' }}</textarea>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Hero media (optional)</label>
                                    <div class="hero-media-row">
                                        <label class="hero-media-card {{ ($hero['media_type'] ?? 'none') === 'none' ? 'active-media-sm' : '' }}" for="heroMediaNone">
                                            <input class="d-none" type="radio" name="media_type" value="none" id="heroMediaNone" {{ ($hero['media_type'] ?? 'none') === 'none' ? 'checked' : '' }}>
                                            <i class="bi bi-fonts"></i>
                                            <span>Text only</span>
                                        </label>
                                        <label class="hero-media-card {{ ($hero['media_type'] ?? '') === 'image' ? 'active-media-sm' : '' }}" for="heroMediaImage">
                                            <input class="d-none" type="radio" name="media_type" value="image" id="heroMediaImage" {{ ($hero['media_type'] ?? '') === 'image' ? 'checked' : '' }}>
                                            <i class="bi bi-image"></i>
                                            <span>Photo</span>
                                        </label>
                                        <label class="hero-media-card {{ ($hero['media_type'] ?? '') === 'video' ? 'active-media-sm' : '' }}" for="heroMediaVideo">
                                            <input class="d-none" type="radio" name="media_type" value="video" id="heroMediaVideo" {{ ($hero['media_type'] ?? '') === 'video' ? 'checked' : '' }}>
                                            <i class="bi bi-camera-reels"></i>
                                            <span>Video link</span>
                                        </label>
                                    </div>

                                    <div id="heroImageField" class="mt-3 {{ ($hero['media_type'] ?? '') === 'image' ? '' : 'd-none' }}">
                                        @if(!empty($hero['display_url']) && ($hero['media_type'] ?? '') === 'image')
                                            <div class="hero-current-photo">
                                                <img src="{{ $hero['display_url'] }}" loading="lazy" decoding="async" alt="Current hero photo">
                                                <span><i class="bi bi-check-circle-fill"></i> Current photo</span>
                                            </div>
                                        @endif
                                        <div class="hero-upload-zone" onclick="document.getElementById('heroImageInput').click()"
                                             ondragover="event.preventDefault();this.classList.add('dragover')"
                                             ondragleave="this.classList.remove('dragover')"
                                             ondrop="handleHeroDrop(event)">
                                            <div id="heroUploadPreview">
                                                <i class="bi bi-cloud-upload"></i>
                                                <p class="mb-0">Click or drag a new photo to replace it</p>
                                                <p class="hero-upload-hint mb-0">Leave empty to keep the current photo · JPG, PNG, WEBP</p>
                                            </div>
                                        </div>
                                        <input type="file" id="heroImageInput" name="image" accept="image/jpeg,image/png,image/webp" class="d-none" onchange="previewHeroImage(this)">
                                    </div>

                                    @php
                                        $heroIsVideo = ($hero['media_type'] ?? '') === 'video';
                                        $heroVideoIsUpload = $heroIsVideo && !empty($hero['media_url']) && !str_starts_with($hero['media_url'], 'http');
                                    @endphp
                                    <div id="heroVideoField" class="mt-3 {{ $heroIsVideo ? '' : 'd-none' }}">
                                        @if($heroIsVideo && !empty($hero['media_url']))
                                            <div class="hero-current-photo">
                                                <div style="width:70px;height:48px;border-radius:6px;background:#0a1a24;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                                    <i class="bi bi-play-fill" style="color:#2dd4bf;"></i>
                                                </div>
                                                <span><i class="bi bi-check-circle-fill"></i> Current clip uploaded</span>
                                            </div>
                                        @endif
                                        <div class="hero-upload-zone" onclick="document.getElementById('heroVideoFileInput').click()"
                                             ondragover="event.preventDefault();this.classList.add('dragover')"
                                             ondragleave="this.classList.remove('dragover')"
                                             ondrop="handleHeroVideoDrop(event)">
                                            <div id="heroVideoUploadPreview">
                                                <i class="bi bi-camera-reels"></i>
                                                <p class="mb-0">Click or drag a short clip{{ ($heroIsVideo && !empty($hero['media_url'])) ? ' to replace it' : '' }}</p>
                                                <p class="hero-upload-hint mb-0">MP4, WebM, MOV · max 50MB · up to 90 seconds</p>
                                            </div>
                                        </div>
                                        <p class="small mt-1 mb-0" id="heroVideoDurationError" style="color:#dc3545;display:none;"></p>
                                        <input type="file" id="heroVideoFileInput" name="video_file" accept="video/mp4,video/webm,video/quicktime" class="d-none" onchange="previewHeroVideoFile(this)">
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-sm btn-primary px-3"><i class="bi bi-check-lg me-1"></i> Save Hero Section</button>
                                @if(!empty($hero['updated_by_name']))
                                    <span class="small ms-2" style="color:#9b7b6e">Last updated by {{ $hero['updated_by_name'] }}</span>
                                @endif
                            </form>

                            @include('admin.slideshow._media_library', ['libraryItems' => $mediaLibrary['hero'] ?? [], 'libraryContext' => 'hero'])

                            {{-- ── 2. EVENTS & ACTIVITIES ── --}}
                            </div>

                            {{-- ── 2. NEWS ── --}}
                            @include('admin.slideshow._news')

                            <div class="landing-section-card landing-section-card-events">
                            <div class="landing-section-head" id="section-events">
                                <span class="landing-section-num">3</span>
                                <div>
                                    <h6 class="fw-bold mb-0" style="color:#2d1f1c;">Events & Activities</h6>
                                    <p class="small mb-0" style="color:#9b7b6e;">Shows the 7 soonest ongoing/upcoming events automatically — managed in the Events admin page, not here. This only controls the section's background.</p>
                                </div>
                            </div>

                            @include('admin.slideshow._section_bg', ['bgKey' => 'events', 'bgLabel' => $sectionBgLabels['events'], 'bg' => $sectionBackgrounds['events'] ?? ['media_type' => 'none', 'media_url' => null, 'display_url' => null]])

{{-- ── 3. TERRAIN CARDS ── --}}
                            </div>

                            <div class="landing-section-card landing-section-card-terrain">
                            <div class="landing-section-head" id="section-terrain">
                                <span class="landing-section-num">4</span>
                                <div>
                                    <h6 class="fw-bold mb-0" style="color:#2d1f1c;">Terrain Cards</h6>
                                    <p class="small mb-0" style="color:#9b7b6e;">The 3 cards in the "About" section — Coastal, Plains, Hinterland. Icons are fixed; title and description are editable.</p>
                                </div>
                            </div>

                            {{-- About section's own optional background — text only / photo / video,
                                 shown behind the whole About/Terrain section on the public page. --}}
                            @include('admin.slideshow._section_bg', ['bgKey' => 'about', 'bgLabel' => $sectionBgLabels['about'], 'bg' => $sectionBackgrounds['about'] ?? ['media_type' => 'none', 'media_url' => null, 'display_url' => null]])

                            <div class="row g-3 mb-4">
                                @foreach($terrainCards as $card)
                                <div class="col-md-4">
                                    <form method="POST" action="{{ route('admin.slideshow.terrain.update', $card['id']) }}" class="landing-edit-card h-100 d-flex flex-column">
                                        @csrf
                                        @method('PUT')
                                        <div class="d-flex align-items-center gap-2 mb-3">
                                            <div style="width:36px;height:36px;border-radius:10px;background:rgba(13,148,136,.1);display:flex;align-items:center;justify-content:center;">
                                                <i class="bi {{ $card['icon'] }}" style="color:#0d9488"></i>
                                            </div>
                                            <span class="small fw-bold" style="color:#9b7b6e;text-transform:uppercase;">Card {{ $card['sort_order'] }}</span>
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label small fw-semibold">Title</label>
                                            <input type="text" name="title" class="form-control form-control-sm" value="{{ $card['title'] }}" required maxlength="100">
                                        </div>
                                        <div class="mb-3 flex-grow-1">
                                            <label class="form-label small fw-semibold">Description</label>
                                            <textarea name="description" class="form-control form-control-sm" rows="3" required maxlength="300">{{ $card['description'] }}</textarea>
                                        </div>
                                        <button type="submit" class="btn btn-sm btn-primary w-100"><i class="bi bi-check-lg me-1"></i> Save</button>
                                    </form>
                                </div>
                                @endforeach
                            </div>

                            {{-- ── 4. HIGHLIGHTS GALLERY ── --}}
                            </div>

                            <div class="landing-section-card landing-section-card-highlights">
                            <div class="landing-section-head" id="section-highlights">
                                <span class="landing-section-num">5</span>
                                <div class="flex-grow-1">
                                    <h6 class="fw-bold mb-0" style="color:#2d1f1c;">Highlights Gallery</h6>
                                    <p class="small mb-0" style="color:#9b7b6e;">The "Beauty of Opol" photo/video gallery, further down the page.</p>
                                </div>
                            </div>

                            @include('admin.slideshow._section_bg', ['bgKey' => 'highlights', 'bgLabel' => $sectionBgLabels['highlights'], 'bg' => $sectionBackgrounds['highlights'] ?? ['media_type' => 'none', 'media_url' => null, 'display_url' => null]])

                        </div>
                        <div class="card-body pt-3 pb-0 px-4 d-flex align-items-center justify-content-between" style="border-top:1px solid #f0e4dc;">
                            <span class="small fw-bold" style="color:#5c4038;"><i class="bi bi-images me-1"></i> Highlight items</span>
                            <button type="button" class="btn btn-sm"
                                    data-bs-toggle="modal" data-bs-target="#addHighlightModal"
                                    style="background:#1a8a7d;border-color:#1a8a7d;color:#fff;white-space:nowrap;">
                                <i class="bi bi-plus-lg me-1"></i> Add Highlight
                            </button>
                        </div>
                        <div class="card-body p-0" style="border-top:1px solid #f0e4dc;">
                            @include('admin.slideshow._highlights_table', ['highlights' => $highlights])
                        </div>
                        <div class="card-body p-4" style="border-top:1px solid #f0e4dc;">

                            {{-- ── 5. FEATURED SPOTS ── --}}
                            </div>

                            <div class="landing-section-card landing-section-card-spots">
                            <div class="landing-section-head" id="section-spots">
                                <span class="landing-section-num">6</span>
                                <div>
                                    <h6 class="fw-bold mb-0" style="color:#2d1f1c;">Featured Spots</h6>
                                    <p class="small mb-0" style="color:#9b7b6e;">"Most Visited" section — the spots themselves are pulled automatically from real visit data; only the section background is editable here.</p>
                                </div>
                            </div>

                            @include('admin.slideshow._section_bg', ['bgKey' => 'spots', 'bgLabel' => $sectionBgLabels['spots'], 'bg' => $sectionBackgrounds['spots'] ?? ['media_type' => 'none', 'media_url' => null, 'display_url' => null]])

                            {{-- ── 6. GET THE APP ── --}}
                            </div>

                            <div class="landing-section-card landing-section-card-getapp">
                            <div class="landing-section-head" id="section-getapp">
                                <span class="landing-section-num">7</span>
                                <div>
                                    <h6 class="fw-bold mb-0" style="color:#2d1f1c;">Get the App</h6>
                                    <p class="small mb-0" style="color:#9b7b6e;">The QR download band at the bottom of the page. Only the section background is editable here.</p>
                                </div>
                            </div>

                            @include('admin.slideshow._section_bg', ['bgKey' => 'get-app', 'bgLabel' => $sectionBgLabels['get-app'], 'bg' => $sectionBackgrounds['get-app'] ?? ['media_type' => 'none', 'media_url' => null, 'display_url' => null]])

                            @include('admin.slideshow._section_bg', ['bgKey' => 'get-app-card', 'bgLabel' => $sectionBgLabels['get-app-card'], 'bg' => $sectionBackgrounds['get-app-card'] ?? ['media_type' => 'none', 'media_url' => null, 'display_url' => null]])

                            <div class="landing-edit-card mt-3">
                                <div class="d-flex align-items-center gap-2 mb-3">
                                    <i class="bi bi-qr-code" style="color:#6f42c1;font-size:.9rem;"></i>
                                    <span class="small fw-bold" style="color:#5c4038;">Download Link — drives the QR code shown on the public page</span>
                                </div>
                                <div class="row g-3 align-items-start">
                                    <div class="col-md-8">
                                        <form method="POST" action="{{ route('admin.slideshow.appDownloadUrl') }}">
                                            @csrf
                                            <label class="form-label small fw-semibold">Where should the QR (and clicking it) send visitors?</label>
                                            <div class="d-flex gap-2">
                                                <input type="url" name="url" class="form-control form-control-sm" value="{{ $appDownloadUrl }}" placeholder="https://..." required maxlength="500">
                                                <button type="submit" class="btn btn-sm btn-primary px-3"><i class="bi bi-check-lg me-1"></i> Save</button>
                                            </div>
                                            <p class="small mt-2 mb-0" style="color:#9b7b6e;">e.g. your Play Store / App Store listing, or a custom download page.</p>
                                        </form>
                                    </div>
                                    <div class="col-md-4 text-center">
                                        @if($appQrPreview)
                                            <img src="{{ $appQrPreview }}" alt="Current QR preview" style="width:110px;height:110px;background:#fff;padding:8px;border-radius:10px;border:1px solid #f0e4dc;">
                                        @else
                                            <div style="width:110px;height:110px;margin:0 auto;background:#fff;border:1px dashed #f0e4dc;border-radius:10px;display:flex;align-items:center;justify-content:center;color:#9b7b6e;font-size:.7rem;">Preview unavailable</div>
                                        @endif
                                        <p class="small mt-2 mb-0" style="color:#9b7b6e;">Live preview</p>
                                    </div>
                                </div>
                            </div>

                            <div class="landing-edit-card mt-3">
                                <div class="d-flex align-items-center gap-2 mb-3">
                                    <i class="bi bi-headset" style="color:#6f42c1;font-size:.9rem;"></i>
                                    <span class="small fw-bold" style="color:#5c4038;">Footer Support Contact — shown at the bottom of the public page</span>
                                </div>
                                <form method="POST" action="{{ route('admin.slideshow.supportContact') }}" class="row g-3">
                                    @csrf
                                    <div class="col-md-6">
                                        <label class="form-label small fw-semibold">Support Email</label>
                                        <input type="email" name="support_email" class="form-control form-control-sm" value="{{ $supportEmail ?? '' }}" placeholder="support@opoltourism.gov.ph" maxlength="255">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-semibold">Support Phone</label>
                                        <input type="text" name="support_phone" class="form-control form-control-sm" value="{{ $supportPhone ?? '' }}" placeholder="09XX-XXX-XXXX" maxlength="50">
                                    </div>
                                    <div class="col-12">
                                        <button type="submit" class="btn btn-sm btn-primary px-3"><i class="bi bi-check-lg me-1"></i> Save</button>
                                        <span class="small ms-2" style="color:#9b7b6e;">Leave a field blank to hide it from the footer.</span>
                                    </div>
                                </form>
                            </div>

                            </div>

                        </div>
                        <div class="card-body pt-3 pb-0 px-4 d-flex align-items-center justify-content-between" style="border-top:1px solid #f0e4dc;">
                            <div class="landing-section-head mb-0" id="section-music">
                                <span class="landing-section-num" style="background:#2563eb;">8</span>
                                <div class="flex-grow-1">
                                    <h6 class="fw-bold mb-0" style="color:#2d1f1c;">Background Music</h6>
                                    <p class="small mb-0" style="color:#9b7b6e;">Up to 10 MP3 tracks. Only one plays on the live site at a time — pick which below.</p>
                                </div>
                            </div>
                            <button type="button" class="btn btn-sm"
                                    data-bs-toggle="modal" data-bs-target="#addMusicModal"
                                    {{ count($musicTracks) >= 10 ? 'disabled' : '' }}
                                    style="background:#2563eb;border-color:#2563eb;color:#fff;white-space:nowrap;">
                                <i class="bi bi-upload me-1"></i> Add Track
                            </button>
                        </div>
                        <div class="card-body p-0" style="border-top:1px solid #f0e4dc;">
                            @if(count($musicTracks) === 0)
                                <div class="p-4 text-center">
                                    <p class="small mb-0" style="color:#9b7b6e;">No tracks uploaded yet.</p>
                                </div>
                            @else
                                <div class="table-responsive">
                                    <table class="table align-middle mb-0">
                                        <thead style="background:#fefcf8;">
                                            <tr>
                                                <th class="ps-4" style="width:36px;"></th>
                                                <th>Title</th>
                                                <th style="width:240px;">Preview</th>
                                                <th style="width:110px;">Status</th>
                                                <th class="text-end pe-4" style="width:150px;">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($musicTracks as $track)
                                            <tr data-track-id="{{ $track['id'] }}">
                                                <td class="ps-4"><i class="bi bi-music-note-beamed" style="color:#2563eb;"></i></td>
                                                <td>
                                                    <span class="music-title-display fw-semibold" style="color:#2d1f1c;">{{ $track['title'] }}</span>
                                                    <input type="text" class="form-control form-control-sm music-title-input d-none" value="{{ $track['title'] }}" style="max-width:220px;">
                                                </td>
                                                <td>
                                                    <audio controls preload="none" src="{{ $track['display_url'] }}"
                                                           class="track-audio-player" data-title="{{ $track['title'] }}"
                                                           style="height:32px;width:100%;max-width:230px;"></audio>
                                                </td>
                                                <td>
                                                    @if($track['is_active'])
                                                        <span class="badge rounded-pill" style="background:rgba(13,148,136,.12);color:#0d9488;"><i class="bi bi-play-fill me-1"></i>Playing</span>
                                                    @else
                                                        <span class="badge rounded-pill" style="background:rgba(155,123,110,.12);color:#9b7b6e;">Idle</span>
                                                    @endif
                                                </td>
                                                <td class="text-end pe-4">
                                                    <div class="d-flex justify-content-end gap-1">
                                                        @if(!$track['is_active'])
                                                            <button type="button" class="btn btn-sm btn-light music-activate-btn" title="Set as the site's playing track" style="border:1px solid #f0e4dc;color:#0d9488;">
                                                                <i class="bi bi-play-fill"></i>
                                                            </button>
                                                        @else
                                                            <button type="button" class="btn btn-sm btn-light music-deactivate-btn" title="Turn off background music" style="border:1px solid #f0e4dc;color:#9b7b6e;">
                                                                <i class="bi bi-stop-fill"></i>
                                                            </button>
                                                        @endif
                                                        <button type="button" class="btn btn-sm btn-light music-rename-btn" title="Rename" style="border:1px solid #f0e4dc;color:#5c4038;">
                                                            <i class="bi bi-pencil"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-sm btn-light music-delete-btn" title="Delete"
                                                                data-title="{{ $track['title'] }}"
                                                                data-action="{{ route('admin.slideshow.music.destroy', $track['id']) }}"
                                                                style="border:1px solid #f0e4dc;color:#e85d4f;">
                                                            <i class="bi bi-trash3"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>

                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

{{-- ── Add Slide Modal (Web/Mobile) ── --}}
<div class="modal fade" id="addSlideModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="border-bottom:1px solid #f0e4dc;">
                <h5 class="modal-title fw-bold" style="color:#2d1f1c;">
                    <i class="bi bi-plus-circle me-2" style="color:#e85d4f"></i>Add new slide
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="{{ route('admin.slideshow.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-body pt-3">
                    <div class="mb-3">
                        <label class="form-label">Platform <span style="color:#e85d4f">*</span></label>
                        <div class="d-flex gap-2">
                            <div class="form-check flex-fill border rounded-3 p-3 platform-opt active-platform" style="cursor:pointer">
                                <input class="form-check-input" type="radio" name="platform" value="web" id="platWeb" checked>
                                <label class="form-check-label w-100" for="platWeb" style="cursor:pointer;color:#2d1f1c">
                                    <i class="bi bi-display me-1" style="color:#2d6a4f"></i> <strong>Web</strong>
                                    <div class="small" style="color:#9b7b6e">Login page slideshow</div>
                                </label>
                            </div>
                            <div class="form-check flex-fill border rounded-3 p-3 platform-opt" style="cursor:pointer;border-color:#f0e4dc!important">
                                <input class="form-check-input" type="radio" name="platform" value="mobile" id="platMobile">
                                <label class="form-check-label w-100" for="platMobile" style="cursor:pointer;color:#2d1f1c">
                                    <i class="bi bi-phone me-1" style="color:#2d6a4f"></i> <strong>Mobile</strong>
                                    <div class="small" style="color:#9b7b6e">App login hero strip</div>
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Photo <span style="color:#e85d4f">*</span></label>
                        <div class="upload-zone text-center p-4"
                             style="border:2px dashed #f0e4dc;border-radius:12px;cursor:pointer;transition:background .2s"
                             onclick="document.getElementById('imageInput').click()"
                             ondragover="event.preventDefault();this.style.borderColor='#e85d4f';this.style.background='rgba(232,93,79,0.04)'"
                             ondragleave="this.style.borderColor='#f0e4dc';this.style.background=''"
                             ondrop="handleDrop(event)">
                            <div id="uploadPreview">
                                <i class="bi bi-cloud-upload" style="font-size:2rem;color:#9b7b6e"></i>
                                <p class="mb-1 mt-2 fw-semibold" style="color:#5c4038">Click or drag to upload</p>
                                <p class="small mb-0" style="color:#9b7b6e">JPG, PNG, WEBP · max 5MB</p>
                            </div>
                        </div>
                        <input type="file" id="imageInput" name="image" accept="image/jpeg,image/png,image/webp" class="d-none" onchange="previewImage(this)">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Title <span style="color:#e85d4f">*</span></label>
                        <input type="text" name="title" class="form-control" placeholder="e.g. Mangrove Forest" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Subtitle</label>
                        <input type="text" name="subtitle" class="form-control" placeholder="e.g. Lush coastal ecosystems">
                    </div>
                    <div class="mb-1">
                        <label class="form-label">Tag</label>
                        <div class="d-flex flex-wrap gap-2" id="tagButtons">
                            @foreach(['Nature','Beach','Festival','Culture','Food','Adventure','Heritage'] as $t)
                                <button type="button" class="btn btn-sm btn-outline-secondary tag-btn" data-tag="{{ $t }}" onclick="selectTag('{{ $t }}')" style="border-radius:999px;border-color:#f0e4dc;color:#5c4038;font-size:0.78rem;">{{ $t }}</button>
                            @endforeach
                        </div>
                        <input type="hidden" name="tag" id="tagInput">
                    </div>
                </div>
                <div class="modal-footer" style="border-top:1px solid #f0e4dc;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-color:#f0e4dc;color:#5c4038;border-radius:10px;">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4"><i class="bi bi-cloud-upload me-1"></i> Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ── Edit Slide Modal ── --}}
<div class="modal fade" id="editSlideModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="border-bottom:1px solid #f0e4dc;">
                <h5 class="modal-title fw-bold" style="color:#2d1f1c;"><i class="bi bi-pencil-square me-2" style="color:#2d6a4f"></i>Edit slide</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="editForm">
                @csrf
                @method('PUT')
                <input type="hidden" name="platform" id="editPlatform">
                <div class="modal-body pt-3">
                    <div class="mb-3">
                        <label class="form-label">Title <span style="color:#e85d4f">*</span></label>
                        <input type="text" name="title" id="editTitle" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Subtitle</label>
                        <input type="text" name="subtitle" id="editSubtitle" class="form-control">
                    </div>
                    <div class="mb-1">
                        <label class="form-label">Tag</label>
                        <div class="d-flex flex-wrap gap-2" id="editTagButtons">
                            @foreach(['Nature','Beach','Festival','Culture','Food','Adventure','Heritage'] as $t)
                                <button type="button" class="btn btn-sm btn-outline-secondary edit-tag-btn" data-tag="{{ $t }}" onclick="selectEditTag('{{ $t }}')" style="border-radius:999px;border-color:#f0e4dc;color:#5c4038;font-size:0.78rem;">{{ $t }}</button>
                            @endforeach
                        </div>
                        <input type="hidden" name="tag" id="editTagInput">
                    </div>
                </div>
                <div class="modal-footer" style="border-top:1px solid #f0e4dc;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-color:#f0e4dc;color:#5c4038;border-radius:10px;">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4">Save changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ── Delete Slide Modal ── --}}
<div class="modal fade" id="deleteSlideModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-body text-center py-4">
                <div style="width:64px;height:64px;border-radius:50%;background:rgba(232,93,79,0.1);display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
                    <i class="bi bi-trash3" style="font-size:1.75rem;color:#e85d4f"></i>
                </div>
                <h5 class="fw-bold mb-1" style="color:#2d1f1c;">Delete slide?</h5>
                <p class="small mb-3" style="color:#9b7b6e">"<span id="deleteSlideTitle"></span>" will be permanently removed.</p>
                <form method="POST" id="deleteForm">
                    @csrf
                    @method('DELETE')
                    <div class="d-flex gap-2 justify-content-center">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-color:#f0e4dc;color:#5c4038;border-radius:10px;">Cancel</button>
                        <button type="submit" class="btn btn-danger">Yes, delete</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- ── Add Highlight Modal (Landing Page) ── --}}
<div class="modal fade" id="addHighlightModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="border-bottom:1px solid #f0e4dc;">
                <h5 class="modal-title fw-bold" style="color:#2d1f1c;"><i class="bi bi-stars me-2" style="color:#1a8a7d"></i>Add landing page highlight</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="{{ route('admin.slideshow.highlights.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-body pt-3">

                    <div class="mb-3">
                        <label class="form-label">Media Type <span style="color:#e85d4f">*</span></label>
                        <div class="d-flex gap-2">
                            <div class="form-check flex-fill border rounded-3 p-3 media-opt active-media" style="cursor:pointer">
                                <input class="form-check-input" type="radio" name="media_type" value="image" id="mediaImage" checked>
                                <label class="form-check-label w-100" for="mediaImage" style="cursor:pointer;color:#2d1f1c">
                                    <i class="bi bi-image me-1" style="color:#1a8a7d"></i> <strong>Photo</strong>
                                    <div class="small" style="color:#9b7b6e">Upload an image</div>
                                </label>
                            </div>
                            <div class="form-check flex-fill border rounded-3 p-3 media-opt" style="cursor:pointer;border-color:#f0e4dc!important">
                                <input class="form-check-input" type="radio" name="media_type" value="video" id="mediaVideo">
                                <label class="form-check-label w-100" for="mediaVideo" style="cursor:pointer;color:#2d1f1c">
                                    <i class="bi bi-camera-reels me-1" style="color:#1a8a7d"></i> <strong>Video</strong>
                                    <div class="small" style="color:#9b7b6e">Link to an external video</div>
                                </label>
                            </div>
                        </div>
                    </div>

                    {{-- Image upload — shown when media_type=image --}}
                    <div class="mb-3" id="highlightImageField">
                        <label class="form-label">Photo <span style="color:#e85d4f">*</span></label>
                        <div class="upload-zone text-center p-4"
                             style="border:2px dashed #f0e4dc;border-radius:12px;cursor:pointer;transition:background .2s"
                             onclick="document.getElementById('highlightImageInput').click()"
                             ondragover="event.preventDefault();this.style.borderColor='#1a8a7d';this.style.background='rgba(45,212,191,0.04)'"
                             ondragleave="this.style.borderColor='#f0e4dc';this.style.background=''"
                             ondrop="handleHighlightDrop(event)">
                            <div id="highlightUploadPreview">
                                <i class="bi bi-cloud-upload" style="font-size:2rem;color:#9b7b6e"></i>
                                <p class="mb-1 mt-2 fw-semibold" style="color:#5c4038">Click or drag to upload</p>
                                <p class="small mb-0" style="color:#9b7b6e">JPG, PNG, WEBP · max 20MB</p>
                            </div>
                        </div>
                        <input type="file" id="highlightImageInput" name="image" accept="image/jpeg,image/png,image/webp" class="d-none" onchange="previewHighlightImage(this)">
                    </div>

                    {{-- Video — shown when media_type=video --}}
                    <div class="mb-3 d-none" id="highlightVideoField">
                        <label class="form-label">Video <span style="color:#e85d4f">*</span></label>
                        <div class="hero-upload-zone" onclick="document.getElementById('highlightVideoFileInput').click()"
                             ondragover="event.preventDefault();this.classList.add('dragover')"
                             ondragleave="this.classList.remove('dragover')"
                             ondrop="handleHighlightVideoDrop(event)">
                            <div id="highlightVideoUploadPreview">
                                <i class="bi bi-camera-reels"></i>
                                <p class="mb-0">Click or drag a clip</p>
                                <p class="hero-upload-hint mb-0">MP4, WebM, MOV · max 250MB · up to 5 minutes</p>
                            </div>
                        </div>
                        <p class="small mt-1 mb-0" id="highlightVideoDurationError" style="color:#dc3545;display:none;"></p>
                        <input type="file" id="highlightVideoFileInput" name="video_file" accept="video/mp4,video/webm,video/quicktime" class="d-none" onchange="previewHighlightVideoFile(this)">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Title <span style="color:#e85d4f">*</span></label>
                        <input type="text" name="title" class="form-control" placeholder="e.g. Sunset at Awang Beach" required>
                    </div>

                    <div class="mb-1">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="2" maxlength="500" placeholder="A short line shown on hover, on the landing page."></textarea>
                    </div>

                </div>
                <div class="modal-footer" style="border-top:1px solid #f0e4dc;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-color:#f0e4dc;color:#5c4038;border-radius:10px;">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4" style="background:#1a8a7d;border-color:#1a8a7d;"><i class="bi bi-stars me-1"></i> Add to Landing Page</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ── Add Track Modal (Background Music) ── --}}
<div class="modal fade" id="addMusicModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="border-bottom:1px solid #f0e4dc;">
                <h5 class="modal-title fw-bold" style="color:#2d1f1c;"><i class="bi bi-music-note-beamed me-2" style="color:#2563eb"></i>Add a track</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="{{ route('admin.slideshow.music.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-body pt-3">

                    <div class="mb-3">
                        <label class="form-label">MP3 file <span style="color:#e85d4f">*</span></label>
                        <div class="upload-zone text-center p-4"
                             style="border:2px dashed #f0e4dc;border-radius:12px;cursor:pointer;transition:background .2s"
                             onclick="document.getElementById('musicFileInput').click()"
                             ondragover="event.preventDefault();this.style.borderColor='#2563eb';this.style.background='rgba(37,99,235,0.04)'"
                             ondragleave="this.style.borderColor='#f0e4dc';this.style.background=''"
                             ondrop="handleMusicDrop(event)">
                            <div id="musicUploadPreview">
                                <i class="bi bi-cloud-upload" style="font-size:2rem;color:#9b7b6e"></i>
                                <p class="mb-1 mt-2 fw-semibold" style="color:#5c4038">Click or drag to upload</p>
                                <p class="small mb-0" style="color:#9b7b6e">.mp3 only · max 10MB</p>
                            </div>
                        </div>
                        <p class="small mt-1 mb-0" id="musicFileError" style="color:#dc3545;display:none;"></p>
                        <input type="file" id="musicFileInput" name="audio" accept="audio/mpeg,.mp3" class="d-none" required onchange="previewMusicFile(this)">
                    </div>

                    <div class="mb-1">
                        <label class="form-label">Track title <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" name="title" class="form-control" placeholder="Defaults to the file name" maxlength="255">
                    </div>

                </div>
                <div class="modal-footer" style="border-top:1px solid #f0e4dc;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-color:#f0e4dc;color:#5c4038;border-radius:10px;">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4" style="background:#2563eb;border-color:#2563eb;"><i class="bi bi-upload me-1"></i> Upload Track</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ── Admin Music Preview Mini-Bar ── mirrors whichever track row's
     own native player is currently playing (a "remote control", not a
     separate audio source) — clicking Play on any row's native
     <audio controls> both plays it AND shows this bar in sync, so the
     admin can still see/scrub progress after scrolling away from the
     table, without ever having two audio streams playing at once. --}}
<div class="admin-music-bar" id="adminMusicBar">
    <button type="button" class="admin-music-bar-btn" id="adminMusicBarBtn" aria-label="Play/Pause">
        <i class="bi bi-play-fill" id="adminMusicBarIcon"></i>
    </button>
    <div class="admin-music-bar-info">
        <div class="admin-music-bar-title" id="adminMusicBarTitle"></div>
        <div class="admin-music-bar-progress-row">
            <span class="admin-music-bar-time" id="adminMusicBarCurrent">0:00</span>
            <input type="range" class="admin-music-bar-scrubber" id="adminMusicBarScrubber" min="0" max="100" value="0" step="0.1" aria-label="Seek">
            <span class="admin-music-bar-time time-end" id="adminMusicBarDuration">0:00</span>
        </div>
    </div>
    <button type="button" class="admin-music-bar-close" id="adminMusicBarClose" aria-label="Stop preview">
        <i class="bi bi-x-lg"></i>
    </button>
</div>

{{-- ── Edit Highlight Modal ── --}}
<div class="modal fade" id="editHighlightModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="border-bottom:1px solid #f0e4dc;">
                <h5 class="modal-title fw-bold" style="color:#2d1f1c;"><i class="bi bi-pencil-square me-2" style="color:#1a8a7d"></i>Edit highlight</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="editHighlightForm">
                @csrf
                @method('PUT')
                <div class="modal-body pt-3">
                    <div class="mb-3">
                        <label class="form-label">Title <span style="color:#e85d4f">*</span></label>
                        <input type="text" name="title" id="editHighlightTitle" class="form-control" required>
                    </div>
                    <div class="mb-1">
                        <label class="form-label">Description</label>
                        <textarea name="description" id="editHighlightDescription" class="form-control" rows="2" maxlength="500"></textarea>
                    </div>
                    <p class="small mt-2 mb-0" style="color:#9b7b6e"><i class="bi bi-info-circle me-1"></i>To change the photo or video itself, delete this entry and add a new one.</p>
                </div>
                <div class="modal-footer" style="border-top:1px solid #f0e4dc;">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-color:#f0e4dc;color:#5c4038;border-radius:10px;">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4" style="background:#1a8a7d;border-color:#1a8a7d;">Save changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ── Delete Highlight Modal ── --}}
<div class="modal fade" id="deleteHighlightModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-body text-center py-4">
                <div style="width:64px;height:64px;border-radius:50%;background:rgba(232,93,79,0.1);display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
                    <i class="bi bi-trash3" style="font-size:1.75rem;color:#e85d4f"></i>
                </div>
                <h5 class="fw-bold mb-1" style="color:#2d1f1c;">Delete highlight?</h5>
                <p class="small mb-3" style="color:#9b7b6e">"<span id="deleteHighlightTitle"></span>" will be removed from the landing page.</p>
                <form method="POST" id="deleteHighlightForm">
                    @csrf
                    @method('DELETE')
                    <div class="d-flex gap-2 justify-content-center">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-color:#f0e4dc;color:#5c4038;border-radius:10px;">Cancel</button>
                        <button type="submit" class="btn btn-danger">Yes, delete</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- ── Delete Media Library Item Modal ── shared by every "reuse or delete"
     list across Hero + the 4 section backgrounds. Deletion here is
     permanent — it removes the file from disk, not just the DB row —
     so this gets its own explicit warning rather than a raw confirm(). --}}
<div class="modal fade" id="deleteLibraryModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-body text-center py-4">
                <div style="width:64px;height:64px;border-radius:50%;background:rgba(232,93,79,0.1);display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
                    <i class="bi bi-trash3" style="font-size:1.75rem;color:#e85d4f"></i>
                </div>
                <h5 class="fw-bold mb-1" style="color:#2d1f1c;">Delete this file permanently?</h5>
                <p class="small mb-3" style="color:#9b7b6e">This removes it from disk, not just from this list. If it's currently in use, that section will revert to text-only. This cannot be undone.</p>
                <form method="POST" id="deleteLibraryForm">
                    @csrf
                    @method('DELETE')
                    <div class="d-flex gap-2 justify-content-center">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-color:#f0e4dc;color:#5c4038;border-radius:10px;">Cancel</button>
                        <button type="submit" class="btn btn-danger">Yes, delete permanently</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- ── Delete Track Modal (Background Music) ── --}}
<div class="modal fade" id="deleteMusicModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-body text-center py-4">
                <div style="width:64px;height:64px;border-radius:50%;background:rgba(232,93,79,0.1);display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
                    <i class="bi bi-trash3" style="font-size:1.75rem;color:#e85d4f"></i>
                </div>
                <h5 class="fw-bold mb-1" style="color:#2d1f1c;">Delete track?</h5>
                <p class="small mb-3" style="color:#9b7b6e">"<span id="deleteMusicTitle"></span>" will be permanently removed. If it's the playing track, background music will stop.</p>
                <form method="POST" id="deleteMusicForm">
                    @csrf
                    @method('DELETE')
                    <div class="d-flex gap-2 justify-content-center">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-color:#f0e4dc;color:#5c4038;border-radius:10px;">Cancel</button>
                        <button type="submit" class="btn btn-danger">Yes, delete</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>


@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
// ── Header "Add" button — swaps its target/label based on active tab ──
const headerAddBtn = document.getElementById('headerAddBtn');
function setHeaderAddButton(tabButton) {
    const target = tabButton.dataset.addTarget;
    if (target === 'highlight') {
        headerAddBtn.setAttribute('data-bs-target', '#addHighlightModal');
        headerAddBtn.innerHTML = '<i class="bi bi-plus-lg me-1"></i> Add Highlight';
    } else {
        headerAddBtn.setAttribute('data-bs-target', '#addSlideModal');
        headerAddBtn.innerHTML = '<i class="bi bi-plus-lg me-1"></i> Add Photo';
        // Pre-select the matching platform radio in the slide modal.
        const platform = tabButton.dataset.addPlatform;
        if (platform) {
            const radio = document.getElementById(platform === 'mobile' ? 'platMobile' : 'platWeb');
            if (radio) { radio.checked = true; radio.dispatchEvent(new Event('change')); }
        }
    }
}
document.querySelectorAll('#platformTabs button[data-bs-toggle="tab"]').forEach(btn => {
    btn.addEventListener('shown.bs.tab', () => setHeaderAddButton(btn));
});
// Set correctly on initial page load too, matching whichever tab is active.
setHeaderAddButton(document.querySelector('#platformTabs button.active') || document.getElementById('web-tab'));

// ── Sortable — slides (web/mobile) ──
['web', 'mobile'].forEach(platform => {
    const tbody = document.getElementById('sortable-' + platform);
    if (!tbody) return;
    Sortable.create(tbody, {
        handle: '.drag-handle',
        animation: 150,
        onEnd() {
            const ids = [...tbody.querySelectorAll('tr[data-id]')].map(r => r.dataset.id);
            fetch('{{ route('admin.slideshow.reorder') }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                body: JSON.stringify({ order: ids, platform })
            });
        }
    });
});

// ── Sortable — highlights ──
(function () {
    const tbody = document.getElementById('sortable-highlights');
    if (!tbody) return;
    Sortable.create(tbody, {
        handle: '.drag-handle',
        animation: 150,
        onEnd() {
            const ids = [...tbody.querySelectorAll('tr[data-id]')].map(r => r.dataset.id);
            fetch('{{ route('admin.slideshow.highlights.reorder') }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                body: JSON.stringify({ order: ids })
            });
        }
    });
})();

document.querySelectorAll('.toggle-active').forEach(toggle => {
    toggle.addEventListener('change', function () {
        const previousState = !this.checked; // in case we need to revert
        this.disabled = true;
        this.closest('td').style.opacity = '.5';

        fetch(`/admin/slideshow/${this.dataset.id}/toggle`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            body: JSON.stringify({ is_active: this.checked, platform: this.dataset.platform })
        })
        .then(res => { if (!res.ok) throw new Error(); })
        .catch(() => {
            // Previously this failure was completely silent — the switch
            // stayed showing the NEW state even if the save never
            // actually happened server-side. Now it visibly reverts and
            // says so.
            this.checked = previousState;
            alert('Could not update — please try again.');
        })
        .finally(() => {
            this.disabled = false;
            this.closest('td').style.opacity = '';
        });
    });
});

document.querySelectorAll('.toggle-highlight-active').forEach(toggle => {
    toggle.addEventListener('change', function () {
        const previousState = !this.checked;
        this.disabled = true;
        this.closest('td').style.opacity = '.5';

        fetch(`/admin/slideshow/highlights/${this.dataset.id}/toggle`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            body: JSON.stringify({ is_active: this.checked })
        })
        .then(res => { if (!res.ok) throw new Error(); })
        .catch(() => {
            this.checked = previousState;
            alert('Could not update — please try again.');
        })
        .finally(() => {
            this.disabled = false;
            this.closest('td').style.opacity = '';
        });
    });
});

document.querySelectorAll('.edit-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        document.getElementById('editTitle').value    = this.dataset.title;
        document.getElementById('editSubtitle').value = this.dataset.subtitle;
        document.getElementById('editTagInput').value = this.dataset.tag;
        document.getElementById('editPlatform').value = this.dataset.platform;
        document.getElementById('editForm').action    = `/admin/slideshow/${this.dataset.id}`;
        document.querySelectorAll('.edit-tag-btn').forEach(b => {
            b.classList.toggle('btn-secondary', b.dataset.tag === this.dataset.tag);
            b.classList.toggle('btn-outline-secondary', b.dataset.tag !== this.dataset.tag);
        });
        new bootstrap.Modal(document.getElementById('editSlideModal')).show();
    });
});

document.querySelectorAll('.delete-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        document.getElementById('deleteSlideTitle').textContent = this.dataset.title;
        document.getElementById('deleteForm').action = `/admin/slideshow/${this.dataset.id}?platform=${this.dataset.platform}`;
        new bootstrap.Modal(document.getElementById('deleteSlideModal')).show();
    });
});

document.querySelectorAll('.edit-highlight-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        document.getElementById('editHighlightTitle').value       = this.dataset.title;
        document.getElementById('editHighlightDescription').value = this.dataset.description;
        document.getElementById('editHighlightForm').action       = `/admin/slideshow/highlights/${this.dataset.id}`;
        new bootstrap.Modal(document.getElementById('editHighlightModal')).show();
    });
});

document.querySelectorAll('.delete-highlight-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        document.getElementById('deleteHighlightTitle').textContent = this.dataset.title;
        document.getElementById('deleteHighlightForm').action = `/admin/slideshow/highlights/${this.dataset.id}`;
        new bootstrap.Modal(document.getElementById('deleteHighlightModal')).show();
    });
});

// ── Background Music: delete confirmation (modal, not confirm()/alert()) ──
// The trash button carries the track's title and its destroy URL as
// data attributes; this just loads them into the shared modal + form.
// If the deleted track was the playing one, background music simply
// stops (the row is gone, so nothing is active any more).
document.querySelectorAll('.music-delete-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        document.getElementById('deleteMusicTitle').textContent = this.dataset.title;
        document.getElementById('deleteMusicForm').action = this.dataset.action;
        new bootstrap.Modal(document.getElementById('deleteMusicModal')).show();
    });
});

// ── Media library: delete confirmation (Hero + all 4 section backgrounds) ──
// One shared modal/form for every "reuse or delete" list on the page —
// the reuse buttons submit their own small forms directly (no
// confirmation needed, it's non-destructive), but delete is permanent
// (removes the file from disk) so it routes through this modal instead
// of a plain confirm().
document.querySelectorAll('.lib-delete-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        document.getElementById('deleteLibraryForm').action = this.dataset.action;
        new bootstrap.Modal(document.getElementById('deleteLibraryModal')).show();
    });
});

function previewImage(input) {
    if (!input.files[0]) return;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('uploadPreview').innerHTML =
            `<img src="${e.target.result}" style="max-height:120px;border-radius:8px;object-fit:cover"><p class="small mt-2 mb-0" style="color:#9b7b6e">${input.files[0].name}</p>`;
    };
    reader.readAsDataURL(input.files[0]);
}
function handleDrop(e) {
    e.preventDefault();
    e.currentTarget.style.borderColor = '#f0e4dc';
    e.currentTarget.style.background  = '';
    const file = e.dataTransfer.files[0];
    if (file) {
        const dt = new DataTransfer(); dt.items.add(file);
        const inp = document.getElementById('imageInput');
        inp.files = dt.files; previewImage(inp);
    }
}

function previewHighlightImage(input) {
    if (!input.files[0]) return;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('highlightUploadPreview').innerHTML =
            `<img src="${e.target.result}" style="max-height:120px;border-radius:8px;object-fit:cover"><p class="small mt-2 mb-0" style="color:#9b7b6e">${input.files[0].name}</p>`;
    };
    reader.readAsDataURL(input.files[0]);
}
function handleHighlightDrop(e) {
    e.preventDefault();
    e.currentTarget.style.borderColor = '#f0e4dc';
    e.currentTarget.style.background  = '';
    const file = e.dataTransfer.files[0];
    if (file) {
        const dt = new DataTransfer(); dt.items.add(file);
        const inp = document.getElementById('highlightImageInput');
        inp.files = dt.files; previewHighlightImage(inp);
    }
}

// ── Background Music upload preview + drag/drop ──
// Client-side check here is UX polish only (catches an obviously wrong
// file before even submitting) — the real security validation is
// server-side in storeMusic(), which inspects the file's actual content
// via finfo rather than trusting the extension the browser reports.
const MUSIC_MAX_MB = 10;
function validateMusicFile(file) {
    const errorEl = document.getElementById('musicFileError');
    errorEl.style.display = 'none';
    const isMp3 = file.type === 'audio/mpeg' || file.type === 'audio/mp3' || /\.mp3$/i.test(file.name);
    if (!isMp3) {
        errorEl.textContent = 'Only .mp3 files are accepted.';
        errorEl.style.display = 'block';
        return false;
    }
    const sizeMB = file.size / (1024 * 1024);
    if (sizeMB > MUSIC_MAX_MB) {
        errorEl.textContent = `That file is ${sizeMB.toFixed(1)}MB — the limit is ${MUSIC_MAX_MB}MB.`;
        errorEl.style.display = 'block';
        return false;
    }
    return true;
}
function previewMusicFile(input) {
    if (!input.files[0]) return;
    const file = input.files[0];
    if (!validateMusicFile(file)) { input.value = ''; return; }
    const sizeMB = (file.size / (1024 * 1024)).toFixed(1);
    document.getElementById('musicUploadPreview').innerHTML =
        `<i class="bi bi-file-earmark-music-fill" style="font-size:2rem;color:#2563eb"></i><p class="small mt-2 mb-0 fw-semibold" style="color:#5c4038">${file.name}</p><p class="small mb-0" style="color:#9b7b6e">${sizeMB} MB</p>`;
}
function handleMusicDrop(e) {
    e.preventDefault();
    e.currentTarget.style.borderColor = '#f0e4dc';
    e.currentTarget.style.background  = '';
    const file = e.dataTransfer.files[0];
    if (file) {
        const dt = new DataTransfer(); dt.items.add(file);
        const inp = document.getElementById('musicFileInput');
        inp.files = dt.files; previewMusicFile(inp);
    }
}

function selectTag(tag) {
    document.getElementById('tagInput').value = tag;
    document.querySelectorAll('.tag-btn').forEach(b => {
        b.classList.toggle('btn-secondary', b.dataset.tag === tag);
        b.classList.toggle('btn-outline-secondary', b.dataset.tag !== tag);
    });
}
function selectEditTag(tag) {
    document.getElementById('editTagInput').value = tag;
    document.querySelectorAll('.edit-tag-btn').forEach(b => {
        b.classList.toggle('btn-secondary', b.dataset.tag === tag);
        b.classList.toggle('btn-outline-secondary', b.dataset.tag !== tag);
    });
}

// ── Loading state on every form's submit button ──
// Generic and automatic — applies to every form on this page (Hero,
// Terrain cards, Add/Edit slide, Add/Edit/Delete highlight, and now the
// 4 section-background forms too), including any added later, rather
// than wiring each one individually.
document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', function () {
        const btn = this.querySelector('button[type="submit"]');
        if (!btn || btn.disabled) return;
        btn.dataset.originalHtml = btn.innerHTML;
        btn.disabled = true;
        const isDelete = btn.classList.contains('btn-danger');
        const label = isDelete ? 'Deleting...' : (this.enctype === 'multipart/form-data' ? 'Uploading...' : 'Saving...');
        btn.innerHTML = `<span class="spinner-border spinner-border-sm me-2" role="status"></span>${label}`;
    });
});

// ── Preserve scroll position across the reload every save causes ──
// Every form on this page submits via a normal POST -> redirect ->
// full-page GET reload (Laravel's back()->with(...) pattern), which by
// default lands back at the very top of the page — annoying on a long
// page like this Landing Page tab, where you're often editing something
// well below the fold. Remembers the scroll position right before
// submit, restores it once the reloaded page has fully rendered.
document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', () => {
        sessionStorage.setItem('slideshowScrollY', String(window.scrollY));
    });
});
window.addEventListener('load', () => {
    const y = sessionStorage.getItem('slideshowScrollY');
    if (y !== null) {
        sessionStorage.removeItem('slideshowScrollY');
        const target = parseInt(y, 10);
        // Manual animated scroll instead of window.scrollTo({behavior:
        // 'smooth'}) — some browsers silently downgrade the native
        // smooth option to an instant jump (Chrome does this when the
        // OS-level "reduce motion" setting is on, for example), which is
        // why the previous version still felt like a hard cut for some
        // users. This version always animates regardless of that setting.
        setTimeout(() => {
            const start = window.scrollY;
            const distance = target - start;
            const duration = 650;
            const startTime = performance.now();
            // easeOutQuint — starts quick, decelerates gradually and
            // gently into the final position rather than easing in AND
            // out symmetrically, so the stop at the end reads as smooth
            // rather than abrupt.
            function easeOutQuint(t) { return 1 - Math.pow(1 - t, 5); }
            function step(now) {
                const elapsed = Math.min((now - startTime) / duration, 1);
                window.scrollTo(0, start + distance * easeOutQuint(elapsed));
                if (elapsed < 1) requestAnimationFrame(step);
            }
            requestAnimationFrame(step);
        }, 80);
    }
});

document.querySelectorAll('input[name="platform"]').forEach(r => {
    r.addEventListener('change', function () {
        document.querySelectorAll('.platform-opt').forEach(o => { o.classList.remove('active-platform'); o.style.borderColor = '#f0e4dc'; });
        this.closest('.platform-opt').classList.add('active-platform');
    });
});

// ── Highlight modal: toggle image-upload vs video-url fields ──
document.querySelectorAll('#addHighlightModal input[name="media_type"]').forEach(r => {
    r.addEventListener('change', function () {
        document.querySelectorAll('#addHighlightModal .media-opt').forEach(o => { o.classList.remove('active-media'); o.style.borderColor = '#f0e4dc'; });
        this.closest('.media-opt').classList.add('active-media');

        const isVideo = this.value === 'video';
        document.getElementById('highlightImageField').classList.toggle('d-none', isVideo);
        document.getElementById('highlightVideoField').classList.toggle('d-none', !isVideo);
    });
});

// ── Hero section form: same image-vs-video toggle, separately scoped ──
document.querySelectorAll('#heroForm input[name="media_type"]').forEach(r => {
    r.addEventListener('change', function () {
        document.querySelectorAll('.hero-media-card').forEach(o => o.classList.remove('active-media-sm'));
        this.closest('.hero-media-card').classList.add('active-media-sm');

        document.getElementById('heroImageField').classList.toggle('d-none', this.value !== 'image');
        document.getElementById('heroVideoField').classList.toggle('d-none', this.value !== 'video');
    });
});

function previewHeroImage(input) {
    if (!input.files[0]) return;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('heroUploadPreview').innerHTML =
            `<img src="${e.target.result}" style="max-height:110px;border-radius:8px;object-fit:cover"><p class="mb-0 mt-2">${input.files[0].name}</p>`;
    };
    reader.readAsDataURL(input.files[0]);
}
function handleHeroDrop(e) {
    e.preventDefault();
    e.currentTarget.classList.remove('dragover');
    const file = e.dataTransfer.files[0];
    if (file) {
        const dt = new DataTransfer(); dt.items.add(file);
        const inp = document.getElementById('heroImageInput');
        inp.files = dt.files; previewHeroImage(inp);
    }
}

// ── Hero: video Link vs Upload sub-toggle ──
// Shared by all 3 video upload points (Hero, section backgrounds,
// Highlight gallery items). Checks file size AND actual clip duration
// — duration can only be verified client-side, by loading the file into
// a hidden <video> element and reading its real .duration once metadata
// loads. There's no reliable server-side duration check without adding
// a new PHP video-processing dependency (ffprobe/getID3), so this is a
// UX safeguard rather than a hard security boundary — a technically
// inclined user could bypass it by disabling JS. Acceptable tradeoff
// for a single-admin CMS, not a public-facing form.
// Default limits — used by Hero and the 4 section backgrounds.
const MAX_VIDEO_MB = 50;
const MAX_VIDEO_SECONDS = 90;

// Highlights-only limits — the Highlights Gallery allows longer/larger
// clips than everywhere else on this page, so it gets its own pair of
// constants passed explicitly into validateVideoFile() rather than
// touching the shared defaults above.
const HIGHLIGHT_MAX_VIDEO_MB = 250;
const HIGHLIGHT_MAX_VIDEO_SECONDS = 300; // 5 minutes

function validateVideoFile(file, input, errorEl, onValid, maxMB = MAX_VIDEO_MB, maxSeconds = MAX_VIDEO_SECONDS) {
    if (errorEl) { errorEl.style.display = 'none'; errorEl.textContent = ''; }
    const sizeMB = (file.size / 1024 / 1024).toFixed(1);

    if (file.size > maxMB * 1024 * 1024) {
        input.value = '';
        if (errorEl) {
            errorEl.textContent = `"${file.name}" is ${sizeMB} MB — over the ${maxMB} MB limit. Please choose a shorter or more compressed clip.`;
            errorEl.style.display = 'block';
        }
        return;
    }

    const probe = document.createElement('video');
    probe.preload = 'metadata';
    probe.onloadedmetadata = function () {
        window.URL.revokeObjectURL(probe.src);
        const duration = probe.duration;
        if (duration > maxSeconds) {
            input.value = '';
            if (errorEl) {
                const limitLabel = maxSeconds % 60 === 0 ? `${maxSeconds / 60} minute${maxSeconds > 60 ? 's' : ''}` : `${maxSeconds} seconds`;
                errorEl.textContent = `This clip is ${Math.round(duration)}s long — must be ${limitLabel} or shorter.`;
                errorEl.style.display = 'block';
            }
            return;
        }
        onValid(sizeMB, Math.round(duration));
    };
    probe.onerror = function () {
        // Couldn't read duration (unsupported codec, corrupt file,
        // etc.) — let it through rather than blocking on a check that
        // itself failed; server-side mimetype validation still catches
        // genuinely invalid files.
        onValid(sizeMB, null);
    };
    probe.src = URL.createObjectURL(file);
}

function previewHeroVideoFile(input) {
    if (!input.files[0]) return;
    const file = input.files[0];
    validateVideoFile(file, input, document.getElementById('heroVideoDurationError'), (sizeMB, duration) => {
        document.getElementById('heroVideoUploadPreview').innerHTML =
            `<i class="bi bi-camera-reels-fill" style="color:#0d9488;"></i><p class="mb-0">${file.name}</p><p class="hero-upload-hint mb-0">${sizeMB} MB${duration ? ' · ' + duration + 's' : ''}</p>`;
    });
}
function handleHeroVideoDrop(e) {
    e.preventDefault();
    e.currentTarget.classList.remove('dragover');
    const file = e.dataTransfer.files[0];
    if (file) {
        const dt = new DataTransfer(); dt.items.add(file);
        const inp = document.getElementById('heroVideoFileInput');
        inp.files = dt.files; previewHeroVideoFile(inp);
    }
}

function previewHighlightVideoFile(input) {
    if (!input.files[0]) return;
    const file = input.files[0];
    validateVideoFile(file, input, document.getElementById('highlightVideoDurationError'), (sizeMB, duration) => {
        document.getElementById('highlightVideoUploadPreview').innerHTML =
            `<i class="bi bi-camera-reels-fill" style="color:#1a8a7d;"></i><p class="mb-0">${file.name}</p><p class="hero-upload-hint mb-0">${sizeMB} MB${duration ? ' · ' + duration + 's' : ''}</p>`;
    }, HIGHLIGHT_MAX_VIDEO_MB, HIGHLIGHT_MAX_VIDEO_SECONDS);
}
function handleHighlightVideoDrop(e) {
    e.preventDefault();
    e.currentTarget.classList.remove('dragover');
    const file = e.dataTransfer.files[0];
    if (file) {
        const dt = new DataTransfer(); dt.items.add(file);
        const inp = document.getElementById('highlightVideoFileInput');
        inp.files = dt.files; previewHighlightVideoFile(inp);
    }
}

// ── Section-background pickers (About / Highlights / Spots / Get the App) ──
// Generic delegation over every [data-section-media] block instead of
// four near-duplicate copies of the Hero's own wiring above — each
// block carries its own scoped upload zones, radios, and video-source
// toggle, addressed via closest()/querySelector() rather than hardcoded
// per-section IDs.
document.querySelectorAll('[data-section-media]').forEach(container => {
    container.querySelectorAll('.sec-media-radio').forEach(r => {
        r.addEventListener('change', function () {
            container.querySelectorAll('.sec-media-card').forEach(c => c.classList.remove('active-media-sm'));
            this.closest('.sec-media-card').classList.add('active-media-sm');
            container.querySelector('.sec-image-field')?.classList.toggle('d-none', this.value !== 'image');
            container.querySelector('.sec-video-field')?.classList.toggle('d-none', this.value !== 'video');
        });
    });

    const linkBtn = container.querySelector('.sec-video-link-btn');
    const uploadBtn = container.querySelector('.sec-video-upload-btn');
    [linkBtn, uploadBtn].forEach(btn => {
        if (!btn) return;
        btn.addEventListener('click', function () {
            const mode = this.dataset.mode;
            linkBtn?.classList.toggle('active', mode === 'link');
            uploadBtn?.classList.toggle('active', mode === 'upload');
            container.querySelector('.sec-video-link-mode')?.classList.toggle('d-none', mode !== 'link');
            container.querySelector('.sec-video-upload-mode')?.classList.toggle('d-none', mode !== 'upload');
        });
    });

    const imgZone = container.querySelector('.sec-upload-zone');
    if (imgZone) {
        const imgInput = document.getElementById(imgZone.dataset.input);
        imgZone.addEventListener('click', () => imgInput?.click());
        imgZone.addEventListener('dragover', e => { e.preventDefault(); imgZone.classList.add('dragover'); });
        imgZone.addEventListener('dragleave', () => imgZone.classList.remove('dragover'));
        imgZone.addEventListener('drop', e => {
            e.preventDefault(); imgZone.classList.remove('dragover');
            const file = e.dataTransfer.files[0];
            if (file && imgInput) {
                const dt = new DataTransfer(); dt.items.add(file);
                imgInput.files = dt.files;
                previewSecImage(imgInput, imgZone);
            }
        });
        imgInput?.addEventListener('change', function () { previewSecImage(this, imgZone); });
    }

    const vidZone = container.querySelector('.sec-video-upload-zone');
    if (vidZone) {
        const vidInput = document.getElementById(vidZone.dataset.input);
        vidZone.addEventListener('click', () => vidInput?.click());
        vidZone.addEventListener('dragover', e => { e.preventDefault(); vidZone.classList.add('dragover'); });
        vidZone.addEventListener('dragleave', () => vidZone.classList.remove('dragover'));
        vidZone.addEventListener('drop', e => {
            e.preventDefault(); vidZone.classList.remove('dragover');
            const file = e.dataTransfer.files[0];
            if (file && vidInput) {
                const dt = new DataTransfer(); dt.items.add(file);
                vidInput.files = dt.files;
                previewSecVideo(vidInput, vidZone);
            }
        });
        vidInput?.addEventListener('change', function () { previewSecVideo(this, vidZone); });
    }
});

function previewSecImage(input, zone) {
    if (!input.files[0]) return;
    const reader = new FileReader();
    reader.onload = e => {
        zone.querySelector('.sec-upload-preview').innerHTML =
            `<img src="${e.target.result}" style="max-height:110px;border-radius:8px;object-fit:cover"><p class="mb-0 mt-2">${input.files[0].name}</p>`;
    };
    reader.readAsDataURL(input.files[0]);
}
function previewSecVideo(input, zone) {
    if (!input.files[0]) return;
    const file = input.files[0];
    const errorEl = zone.parentElement.querySelector('.sec-video-duration-error');
    validateVideoFile(file, input, errorEl, (sizeMB, duration) => {
        zone.querySelector('.sec-video-upload-preview').innerHTML =
            `<i class="bi bi-camera-reels-fill" style="color:#0d9488;"></i><p class="mb-0">${file.name}</p><p class="hero-upload-hint mb-0">${sizeMB} MB${duration ? ' · ' + duration + 's' : ''}</p>`;
    });
}

// ── Background Music: activate / deactivate / rename ──
// Activate and deactivate both reload the page on success rather than
// patching the DOM — setActiveMusic() on the server deactivates every
// OTHER music row in the same atomic transaction, so this table's
// "Playing"/"Idle" badges all need to reflect that new reality at once,
// not just the one row that was clicked. The server also flashes
// active_tab=landing on these two endpoints, so the reload reopens the
// Landing Page tab instead of falling back to Web.
document.querySelectorAll('.music-activate-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        const row = this.closest('tr');
        const id  = row.dataset.trackId;
        this.disabled = true;
        const originalHtml = this.innerHTML;
        this.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span>';
        // Same mechanism every other form on this page already relies on
        // (see the scroll-preservation listener above) — but that one
        // only fires on a real form 'submit' event, which this button's
        // direct fetch() call never triggers, so it has to be saved here
        // explicitly. Without this, the reload below would always land
        // back at the very top of the page instead of Section 7.
        sessionStorage.setItem('slideshowScrollY', String(window.scrollY));
        fetch(`{{ url('admin/slideshow/music') }}/${id}/activate`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
        })
        .then(r => r.json())
        .then(json => {
            if (json.success) window.location.reload();
            else { this.disabled = false; this.innerHTML = originalHtml; alert(json.message || 'Could not activate this track.'); }
        })
        .catch(() => { this.disabled = false; this.innerHTML = originalHtml; alert('Network error. Please try again.'); });
    });
});
document.querySelectorAll('.music-deactivate-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        this.disabled = true;
        const originalHtml = this.innerHTML;
        this.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span>';
        sessionStorage.setItem('slideshowScrollY', String(window.scrollY));
        fetch('{{ route("admin.slideshow.music.deactivate") }}', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
        })
        .then(r => r.json())
        .then(json => {
            if (json.success) window.location.reload();
            else { this.disabled = false; this.innerHTML = originalHtml; alert(json.message || 'Could not turn off background music.'); }
        })
        .catch(() => { this.disabled = false; this.innerHTML = originalHtml; alert('Network error. Please try again.'); });
    });
});
// Rename: swaps the display span for an inline input, submitting a real
// form on blur/Enter through the normal updateMusic() controller action
// (title-only, same validation as every other rename flow on this page)
// rather than a separate ad-hoc AJAX endpoint.
document.querySelectorAll('.music-rename-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        const row     = this.closest('tr');
        const display = row.querySelector('.music-title-display');
        const input   = row.querySelector('.music-title-input');
        display.classList.add('d-none');
        input.classList.remove('d-none');
        input.focus();
        input.select();

        const commit = () => {
            const newTitle = input.value.trim();
            if (!newTitle || newTitle === display.textContent.trim()) {
                input.classList.add('d-none');
                display.classList.remove('d-none');
                return;
            }
            const id = row.dataset.trackId;
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = `{{ url('admin/slideshow/music') }}/${id}`;
            const csrfInput = document.createElement('input');
            csrfInput.type = 'hidden'; csrfInput.name = '_token'; csrfInput.value = '{{ csrf_token() }}';
            const methodInput = document.createElement('input');
            methodInput.type = 'hidden'; methodInput.name = '_method'; methodInput.value = 'PUT';
            const titleInput = document.createElement('input');
            titleInput.type = 'hidden'; titleInput.name = 'title'; titleInput.value = newTitle;
            form.append(csrfInput, methodInput, titleInput);
            document.body.appendChild(form);
            form.submit();
        };

        input.addEventListener('blur', commit, { once: true });
        input.addEventListener('keydown', e => {
            if (e.key === 'Enter') { e.preventDefault(); input.blur(); }
            if (e.key === 'Escape') {
                input.value = display.textContent.trim();
                input.classList.add('d-none');
                display.classList.remove('d-none');
            }
        });
    });
});

// ── Admin music preview mini-bar ──
// Mirrors whichever track row's own native <audio controls> is
// currently playing — a "remote control" for that element, not a
// separate duplicate audio source. This avoids ever having two audio
// streams playing simultaneously if the admin clicks a different row's
// native play button while another is already going.
(function () {
    const bar       = document.getElementById('adminMusicBar');
    const btn       = document.getElementById('adminMusicBarBtn');
    const icon      = document.getElementById('adminMusicBarIcon');
    const titleEl   = document.getElementById('adminMusicBarTitle');
    const scrubber  = document.getElementById('adminMusicBarScrubber');
    const curTimeEl = document.getElementById('adminMusicBarCurrent');
    const durEl     = document.getElementById('adminMusicBarDuration');
    const closeBtn  = document.getElementById('adminMusicBarClose');
    if (!bar) return;

    function formatTime(seconds) {
        if (!isFinite(seconds) || seconds < 0) return '0:00';
        const m = Math.floor(seconds / 60);
        const s = Math.floor(seconds % 60);
        return m + ':' + String(s).padStart(2, '0');
    }

    let current    = null;  // the native <audio> element currently mirrored
    let isDragging = false;

    function syncFromCurrent() {
        if (!current) return;
        scrubber.max = current.duration || 0;
        durEl.textContent = formatTime(current.duration);
        if (!isDragging) {
            scrubber.value = current.currentTime;
            curTimeEl.textContent = formatTime(current.currentTime);
        }
        icon.className = current.paused ? 'bi bi-play-fill' : 'bi bi-pause-fill';
    }

    // Under php artisan serve, plain /storage/ files are served with no
    // HTTP Range support, so the browser can't seek inside them —
    // setting currentTime just snaps back to the start, which is what
    // made the scrubber above look broken. Fix that here instead of on
    // the server: the first time a track is played, cancel the native
    // stream (so the single-threaded dev server only ever handles ONE
    // request for the file, not a stream plus a fetch fighting each
    // other), download the mp3 once (capped at 10MB), and play it from
    // an in-memory blob: URL, which is always fully seekable. If
    // anything goes wrong the player falls back to the plain direct URL,
    // so playback itself can never end up worse than before.
    function makeSeekable(player) {
        if (player.dataset.seekable) return; // already done, in progress, or failed
        player.dataset.seekable = 'loading';
        const originalSrc = player.getAttribute('src');

        player.pause();
        player.removeAttribute('src');
        player.load();                       // aborts the native request
        icon.className = 'bi bi-hourglass-split';

        fetch(originalSrc)
            .then(res => { if (!res.ok) throw new Error('HTTP ' + res.status); return res.blob(); })
            .then(blob => {
                player.src = URL.createObjectURL(new Blob([blob], { type: 'audio/mpeg' }));
                player.dataset.seekable = 'done';
                player.play().catch(() => {});
            })
            .catch(err => {
                console.warn('Could not load track as a blob, using the direct URL instead:', err);
                player.dataset.seekable = 'failed';
                player.src = originalSrc;
                player.play().catch(() => {});
            });
    }

    // Every native player gets its own listeners — 'play'/'timeupdate'/
    // etc. don't bubble, so delegation from a parent wouldn't catch
    // these at all; each element needs to be wired individually.
    document.querySelectorAll('.track-audio-player').forEach(player => {
        player.addEventListener('play', () => {
            // A different row started playing while this one (or
            // another) was already going — stop it, since only one
            // track should ever actually be audible at a time.
            if (current && current !== player && !current.paused) {
                current.pause();
            }
            current = player;
            titleEl.textContent = player.dataset.title || '';
            bar.classList.add('visible');
            syncFromCurrent();
            makeSeekable(player);
        });
        player.addEventListener('timeupdate',     () => { if (current === player) syncFromCurrent(); });
        player.addEventListener('loadedmetadata', () => { if (current === player) syncFromCurrent(); });
        player.addEventListener('pause', () => { if (current === player) icon.className = 'bi bi-play-fill'; });
        player.addEventListener('ended', () => {
            if (current === player) {
                icon.className = 'bi bi-play-fill';
                scrubber.value = 0;
                curTimeEl.textContent = '0:00';
            }
        });
        player.addEventListener('error', () => {
            // Surfaces load failures instead of leaving a silent 0:00 —
            // the code (4 = source not found/unsupported, 2 = network,
            // 3 = decode) plus the URL in the console pinpoints why.
            const code = player.error ? player.error.code : '?';
            console.error('Track failed to load', { src: player.currentSrc || player.src, code });
            current = player;
            titleEl.textContent = "Couldn't load this track (error " + code + ")";
            bar.classList.add('visible');
            icon.className = 'bi bi-play-fill';
        });
    });

    let dragClearTimer = null;
    function clearDragSoon() {
        if (dragClearTimer) clearTimeout(dragClearTimer);
        // Wait for the seek to actually settle before letting timeupdate
        // sync the scrubber again — clearing isDragging the instant the
        // pointer lifts risks a stale, pre-seek timeupdate event landing
        // right after and snapping the thumb back to where it was.
        dragClearTimer = setTimeout(() => { isDragging = false; dragClearTimer = null; }, 250);
    }
    // Tracks the user's actual physical grip on the slider (pointerdown/
    // pointerup) rather than the range input's own 'change'/'blur'
    // events — those fire based on the input's internal semantics and
    // can land in timing orders that don't reliably protect a quick
    // single click-to-seek (as opposed to an actual drag motion) from
    // the race above. Listening on window for pointerup (not just the
    // scrubber) also correctly catches a release that happens outside
    // the scrubber's own bounds, which is a completely normal way to
    // finish a drag.
    scrubber.addEventListener('pointerdown', () => {
        isDragging = true;
        if (dragClearTimer) { clearTimeout(dragClearTimer); dragClearTimer = null; }
    });
    window.addEventListener('pointerup', () => {
        if (isDragging) clearDragSoon();
    });
    scrubber.addEventListener('input', () => {
        if (!current) return;
        isDragging = true;
        if (dragClearTimer) { clearTimeout(dragClearTimer); dragClearTimer = null; }
        current.currentTime = parseFloat(scrubber.value);
        curTimeEl.textContent = formatTime(current.currentTime);
    });
    scrubber.addEventListener('change', clearDragSoon);
    scrubber.addEventListener('blur', clearDragSoon);

    btn.addEventListener('click', () => {
        if (!current) return;
        if (current.paused) current.play();
        else current.pause();
    });

    closeBtn.addEventListener('click', () => {
        if (current) current.pause();
        bar.classList.remove('visible');
        current = null;
    });
})();

// ═══════════════════════════════════════════════════════════
//  Photo shrinking before upload
//  Phone/camera photos are often 5–20 MB. The server resizes them anyway
//  (and re-encodes to JPEG), so the browser does the same first: longest
//  side capped at 2400 px, JPEG quality 0.85. The upload becomes a small
//  fraction of the size and the server has far less to decode. Applies to
//  EVERY photo input on this page (name="image"): slides, hero, section
//  backgrounds and highlights. Small files are left alone, and if anything
//  goes wrong the original file is uploaded unchanged.
// ═══════════════════════════════════════════════════════════
(function () {
    const MAX_SIDE = 2400, QUALITY = 0.85, SKIP_UNDER = 600 * 1024;
    let busy = 0;
    let waitingForm = null;

    async function shrink(file) {
        if (!file || !file.type.startsWith('image/') || file.size < SKIP_UNDER) return file;
        if (typeof createImageBitmap !== 'function') return file;
        try {
            const bmp = await createImageBitmap(file);
            const scale = Math.min(1, MAX_SIDE / Math.max(bmp.width, bmp.height));
            const w = Math.round(bmp.width * scale), h = Math.round(bmp.height * scale);
            const canvas = document.createElement('canvas');
            canvas.width = w; canvas.height = h;
            canvas.getContext('2d').drawImage(bmp, 0, 0, w, h);
            if (bmp.close) bmp.close();
            const blob = await new Promise(res => canvas.toBlob(res, 'image/jpeg', QUALITY));
            if (!blob || blob.size >= file.size) return file;   // not smaller → keep original
            return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
        } catch (e) {
            return file;
        }
    }

    document.addEventListener('change', async function (e) {
        const input = e.target;
        if (!(input instanceof HTMLInputElement) || input.type !== 'file' || input.name !== 'image') return;
        const original = input.files && input.files[0];
        if (!original) return;
        busy++;
        try {
            const small = await shrink(original);
            if (small !== original && input.files[0] === original) {
                const dt = new DataTransfer();
                dt.items.add(small);
                input.files = dt.files;
            }
        } finally {
            busy--;
            if (busy === 0 && waitingForm) {
                const f = waitingForm; waitingForm = null;
                f.requestSubmit();
            }
        }
    }, true);

    // If someone hits Save while a photo is still being shrunk, hold the
    // submit for a moment and send it as soon as the file is ready.
    document.addEventListener('submit', function (e) {
        if (busy > 0) {
            e.preventDefault();
            e.stopImmediatePropagation();
            waitingForm = e.target;
        }
    }, true);
})();
</script>
@endpush

@endsection