@extends('layouts.app')

@section('title', $spot->name . ' - Admin')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">
        <div class="container-fluid py-4">

            <!-- Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2 class="mb-1">🏝️ {{ $spot->name }}</h2>
                    <p class="text-muted mb-0">
                        <i class="bi bi-geo-alt"></i> Barangay {{ $spot->barangay?->name ?? 'N/A' }}, Opol, Misamis Oriental
                    </p>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ route('admin.spots.edit', $spot->id) }}" class="btn btn-primary" onclick="btnSpinner(this)">
                        <i class="bi bi-pencil"></i> Edit Spot
                    </a>
                    @if($spot->qr_code_url)
                        <button type="button" class="btn btn-success px-4" onclick="openQRPoster()">
                            <i class="bi bi-download"></i> Download QR
                        </button>
                    @endif
                    <a href="{{ route('admin.spots.index') }}" class="btn btn-outline-secondary" onclick="btnSpinner(this)">
                        <i class="bi bi-arrow-left"></i> Back to List
                    </a>
                </div>
            </div>

            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle me-2"></i>{{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            <div class="row g-4">
                <!-- Left Column -->
                <div class="col-lg-8">

                    <!-- ══════════════════════════════════════
                         SLIDESHOW — featured + gallery images
                         Same mechanic as login page
                    ══════════════════════════════════════ -->
                    @php
                        $allImages = [];
                        if ($spot->image_url) {
                            $allImages[] = [
                                'url'     => $spot->image_url,
                                'caption' => $spot->name,
                                'tag'     => $spot->category->name ?? null,
                            ];
                        }
                        if ($spot->images && count($spot->images) > 0) {
                            foreach ($spot->images as $i => $img) {
                                $allImages[] = [
                                    'url'     => $img,
                                    'caption' => $spot->name . ' — Gallery',
                                    'tag'     => 'Gallery',
                                ];
                            }
                        }
                    @endphp

                    @if(count($allImages) > 0)
                    <div class="card mb-4 overflow-hidden border-0 shadow-sm">
                        <div class="spot-slideshow" id="spotSlideshow">

                            <!-- Slides -->
                            <div class="spot-slides" id="spotSlides">
                                @foreach($allImages as $i => $img)
                                    <div class="spot-slide {{ $i === 0 ? 'active' : '' }}" data-index="{{ $i }}">
                                        <img src="{{ $img['url'] }}" alt="{{ $img['caption'] }}">
                                        <div class="spot-slide-overlay"></div>
                                    </div>
                                @endforeach
                            </div>

                            <!-- Category badge top-left -->
                            <div class="position-absolute top-0 start-0 m-3" style="z-index:20;">
                                <span class="badge bg-primary fs-6">{{ $spot->category->name ?? 'N/A' }}</span>
                            </div>

                            <!-- Status badge top-right -->
                            <div class="position-absolute top-0 end-0 m-3" style="z-index:20;">
                                @if($spot->is_active)
                                    <span class="badge bg-success fs-6">Active</span>
                                @else
                                    <span class="badge bg-secondary fs-6">Inactive</span>
                                @endif
                            </div>

                            <!-- Caption bottom-left (same as login) -->
                            <div class="spot-caption" id="spotCaption"></div>

                            <!-- Vertical dots bottom-right (same as login) -->
                            @if(count($allImages) > 1)
                            <div class="spot-dots" id="spotDots">
                                @foreach($allImages as $i => $img)
                                    <button class="spot-dot {{ $i === 0 ? 'active' : '' }}" data-goto="{{ $i }}"></button>
                                @endforeach
                            </div>
                            @endif

                            <!-- Progress bar (same as login) -->
                            <div class="spot-progress" id="spotProgress"></div>

                            <!-- Prev/Next arrows -->
                            @if(count($allImages) > 1)
                            <button class="spot-arrow spot-arrow-prev" id="spotPrev">
                                <i class="bi bi-chevron-left"></i>
                            </button>
                            <button class="spot-arrow spot-arrow-next" id="spotNext">
                                <i class="bi bi-chevron-right"></i>
                            </button>
                            @endif

                        </div><!-- /.spot-slideshow -->

                        <!-- Thumbnail strip below the slideshow -->
                        @if(count($allImages) > 1)
                        <div class="spot-thumbs" id="spotThumbs">
                            @foreach($allImages as $i => $img)
                                <div class="spot-thumb {{ $i === 0 ? 'active' : '' }}" data-goto="{{ $i }}">
                                    <img src="{{ $img['url'] }}" alt="thumb {{ $i + 1 }}">
                                </div>
                            @endforeach
                        </div>
                        @endif

                    </div><!-- /.card -->
                    @else
                    <div class="card mb-4">
                        <div class="card-body bg-light rounded d-flex align-items-center justify-content-center" style="height:250px;">
                            <div class="text-center text-muted">
                                <i class="bi bi-image display-1"></i>
                                <p class="mt-2">No featured image</p>
                                <a href="{{ route('admin.spots.edit', $spot->id) }}" class="btn btn-sm btn-primary" onclick="btnSpinner(this)">
                                    <i class="bi bi-upload"></i> Add Image
                                </a>
                            </div>
                        </div>
                    </div>
                    @endif

                    <!-- Basic Info -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0">📝 Spot Details</h5>
                        </div>
                        <div class="card-body">
                            <h4 class="fw-bold mb-2">{{ $spot->name }}</h4>
                            <p class="text-muted">{{ $spot->description }}</p>
                            <hr>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="p-3 bg-light rounded">
                                        <small class="text-muted d-block mb-1">
                                            <i class="bi bi-geo-alt-fill text-danger"></i> <strong>Location</strong>
                                        </small>
                                        <div>{{ $spot->address }}</div>
                                        <small class="text-muted">Barangay {{ $spot->barangay?->name ?? 'N/A' }}</small>
                                        @if($spot->latitude && $spot->longitude)
                                            <div class="mt-2">
                                                <a href="{{ route('admin.map.index', ['spot_id' => $spot->id, 'lat' => $spot->latitude, 'lng' => $spot->longitude]) }}"
                                                   class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-map"></i> View on Map
                                                </a>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="p-3 bg-light rounded">
                                        <small class="text-muted d-block mb-1">
                                            <i class="bi bi-cash text-success"></i> <strong>Entrance Fee</strong>
                                        </small>
                                        <div class="fs-5 fw-bold text-success">
                                            @if($spot->entrance_fee > 0)
                                                ₱{{ number_format($spot->entrance_fee, 2) }}
                                            @else
                                                <span class="text-muted">Free</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                                @if($spot->contact_person || $spot->contact_phone || $spot->contact_email)
                                    <div class="col-md-12">
                                        <div class="p-3 bg-light rounded">
                                            <small class="text-muted d-block mb-2">
                                                <i class="bi bi-person-fill text-primary"></i> <strong>Contact Information</strong>
                                            </small>
                                            <div class="row">
                                                @if($spot->contact_person)
                                                    <div class="col-md-4">
                                                        <small class="text-muted">Person</small>
                                                        <div>{{ $spot->contact_person }}</div>
                                                    </div>
                                                @endif
                                                @if($spot->contact_phone)
                                                    <div class="col-md-4">
                                                        <small class="text-muted">Phone</small>
                                                        <div><a href="tel:{{ $spot->contact_phone }}">{{ $spot->contact_phone }}</a></div>
                                                    </div>
                                                @endif
                                                @if($spot->contact_email)
                                                    <div class="col-md-4">
                                                        <small class="text-muted">Email</small>
                                                        <div><a href="mailto:{{ $spot->contact_email }}">{{ $spot->contact_email }}</a></div>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Amenities & Activities -->
                    @if(($spot->amenities && count($spot->amenities) > 0) || ($spot->activities && count($spot->activities) > 0))
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">🎯 Amenities & Activities</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    @if($spot->amenities && count($spot->amenities) > 0)
                                        <div class="col-md-6">
                                            <h6 class="fw-bold mb-3"><i class="bi bi-building me-2"></i>Amenities</h6>
                                            <div class="d-flex flex-wrap gap-2">
                                                @foreach($spot->amenities as $amenity)
                                                    <span class="badge bg-info text-dark px-3 py-2">{{ $amenity->name ?? $amenity }}</span>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                    @if($spot->activities && count($spot->activities) > 0)
                                        <div class="col-md-6">
                                            <h6 class="fw-bold mb-3"><i class="bi bi-activity me-2"></i>Activities</h6>
                                            <div class="d-flex flex-wrap gap-2">
                                                @foreach($spot->activities as $activity)
                                                    <span class="badge bg-success px-3 py-2">{{ $activity->name ?? $activity }}</span>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endif

                    <!-- Operating Hours -->
                    @if($spot->operating_hours && count(array_filter($spot->operating_hours)) > 0)
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">🕐 Operating Hours</h5>
                            </div>
                            <div class="card-body p-0">
                                <div class="border rounded overflow-hidden">
                                    @php $days = ['monday','tuesday','wednesday','thursday','friday','saturday','sunday']; @endphp
                                    @foreach($days as $day)
                                        @php $hours = $spot->operating_hours[$day] ?? null; @endphp
                                        @if(!empty($hours))
                                            @php $isWeekend = in_array($day, ['saturday','sunday']); @endphp
                                            <div class="d-flex align-items-center justify-content-between px-4 py-3
                                                {{ !$loop->last ? 'border-bottom' : '' }}"
                                                style="{{ $isWeekend ? 'background-color:#e8f5e9;' : '' }}">
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="fw-semibold text-capitalize" style="min-width:100px;color:#2d1f1c;">{{ ucfirst($day) }}</span>
                                                    @if($isWeekend)
                                                        <span class="badge ms-1" style="font-size:9px;background-color:#e8f5e9;color:#2d6a4f;">Weekend</span>
                                                    @endif
                                                </div>
                                                @if($hours === 'Closed')
                                                    <span class="badge bg-danger bg-opacity-10 text-danger px-3 py-2">Closed</span>
                                                @else
                                                    <span class="text-muted">{{ $hours }}</span>
                                                @endif
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endif

                    <!-- Recent Visits -->
                    @if(count($recentVisits) > 0)
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">👥 Recent Visitors</h5>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th>Visitor</th>
                                                <th>Date Visited</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($recentVisits as $visit)
                                                <tr>
                                                    <td>
                                                        <i class="bi bi-person-circle me-2 text-muted"></i>
                                                        {{ $visit->full_name ?? 'Anonymous' }}
                                                    </td>
                                                    <td>
                                                        <small class="text-muted">
                                                            {{ \Carbon\Carbon::parse($visit->visited_at)->format('M d, Y h:i A') }}
                                                        </small>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    @endif

                </div>

                <!-- Right Column -->
                <div class="col-lg-4">

                    <!-- Stats Cards -->
                    <div class="row g-3 mb-4">
                        <div class="col-6">
                            <div class="card text-center h-100">
                                <div class="card-body py-3">
                                    <div class="display-6 fw-bold text-primary">{{ $stats['total_visits'] }}</div>
                                    <small class="text-muted">Total Visits</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="card text-center h-100">
                                <div class="card-body py-3">
                                    <div class="display-6 fw-bold text-success">{{ $stats['unique_visitors'] }}</div>
                                    <small class="text-muted">Unique Visitors</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="card text-center h-100">
                                <div class="card-body py-3">
                                    <div class="display-6 fw-bold text-warning">{{ $stats['total_reviews'] }}</div>
                                    <small class="text-muted">Reviews</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="card text-center h-100">
                                <div class="card-body py-3">
                                    <div class="display-6 fw-bold text-danger">
                                        @if($stats['average_rating'] > 0)
                                            {{ number_format($stats['average_rating'], 1) }}
                                        @else
                                            —
                                        @endif
                                    </div>
                                    <small class="text-muted">Avg Rating</small>
                                    @if($stats['average_rating'] > 0)
                                        <div class="text-warning small">
                                            @for($i = 1; $i <= 5; $i++)
                                                @if($i <= round($stats['average_rating']))⭐@endif
                                            @endfor
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- QR Code -->
                    <div class="card mb-4">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="bi bi-qr-code me-2"></i>QR Code</h5>
                            @if($spot->qr_code_url)
                                <span class="badge bg-success">✅ Ready</span>
                            @else
                                <span class="badge bg-warning">⏳ Pending</span>
                            @endif
                        </div>
                        <div class="card-body text-center">
                            @if($spot->qr_code_url)
                                <div class="d-inline-block border rounded p-3 bg-white mb-3"
                                     style="box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                                    <img src="{{ $spot->qr_code_url }}" alt="QR Code"
                                         style="width:180px;height:180px;display:block;">
                                </div>
                                <p class="small text-muted mb-3">Tourists scan this to check in</p>
                            @else
                                <div class="py-3">
                                    <i class="bi bi-qr-code" style="font-size:5rem;color:#dee2e6;"></i>
                                    <p class="text-muted mt-2 mb-3 small">QR code not found.<br>Click below to generate.</p>
                                </div>
                            @endif
                            <div class="d-grid gap-2">
                                @if($spot->qr_code_url)
                                    <button type="button" class="btn btn-success w-100" onclick="openQRPoster()">
                                        <i class="bi bi-download"></i> Download QR Code
                                    </button>
                                @endif
                                <form method="POST" action="{{ route('admin.spots.regenerateQR', $spot->id) }}"
                                      id="regenerateQRForm" onsubmit="return confirmRegenerate(this)">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-secondary btn-sm w-100" id="regenerateQRBtn">
                                        <i class="bi bi-arrow-clockwise"></i>
                                        {{ $spot->qr_code_url ? 'Regenerate QR' : 'Generate QR Code' }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Spot Info -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0">ℹ️ Spot Info</h5>
                        </div>
                        <div class="card-body">
                            <ul class="list-unstyled mb-0 small">
                                <li class="mb-2 d-flex justify-content-between">
                                    <span class="text-muted">Category</span>
                                    <span>{{ $spot->category->name ?? 'N/A' }}</span>
                                </li>
                                @if($spot->entrance_fee > 0)
                                    <li class="mb-2 d-flex justify-content-between">
                                        <span class="text-muted">Entrance Fee</span>
                                        <span class="text-success fw-bold">₱{{ number_format($spot->entrance_fee, 2) }}</span>
                                    </li>
                                @endif
                                @if($spot->latitude && $spot->longitude)
                                    <li class="mb-0 d-flex justify-content-between">
                                        <span class="text-muted">Coordinates</span>
                                        <span>{{ $spot->latitude }}, {{ $spot->longitude }}</span>
                                    </li>
                                @endif
                            </ul>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
</div>

<!-- QR Poster Modal -->
<div class="modal fade" id="qrPosterModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-body p-0">
                <div id="qrPoster" style="background:#fff;padding:40px 32px;text-align:center;font-family:'Segoe UI',sans-serif;">
                    <div style="margin-bottom:8px;">
                        <span style="font-size:0.75rem;letter-spacing:3px;text-transform:uppercase;color:#888;font-weight:600;">Opol Tourism</span>
                    </div>
                    <h2 style="font-size:1.6rem;font-weight:800;color:#1a1a2e;margin:0 0 4px 0;line-height:1.2;">{{ $spot->name }}</h2>
                    <div style="margin-bottom:24px;">
                        <span style="display:inline-block;background:#f0f4ff;color:#4a6fa5;font-size:0.75rem;font-weight:600;padding:3px 10px;border-radius:20px;margin-right:4px;">{{ $spot->category->name ?? '' }}</span>
                        <span style="display:inline-block;background:#f0fff4;color:#2d6a4f;font-size:0.75rem;font-weight:600;padding:3px 10px;border-radius:20px;">📍 Brgy. {{ $spot->barangay?->name ?? 'N/A' }}</span>
                    </div>
                    <div style="width:40px;height:3px;background:linear-gradient(90deg,#667eea,#764ba2);margin:0 auto 24px;border-radius:2px;"></div>
                    <div style="display:inline-block;padding:16px;border:2px solid #f0f0f0;border-radius:12px;margin-bottom:24px;background:#fff;">
                        <img src="{{ $spot->qr_code_url }}" style="width:200px;height:200px;display:block;">
                    </div>
                    <p style="font-size:0.85rem;color:#666;margin:0 0 6px 0;font-weight:500;">📱 Scan to check in & explore</p>
                    <p style="font-size:0.72rem;color:#aaa;margin:0;">Point your camera at the QR code to get started</p>
                    <div style="margin-top:24px;padding-top:16px;border-top:1px solid #f0f0f0;">
                        <span style="font-size:0.7rem;color:#ccc;letter-spacing:1px;text-transform:uppercase;">Opol, Misamis Oriental</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 justify-content-center gap-2 pb-4">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">
                    <i class="bi bi-x"></i> Cancel
                </button>
                <button type="button" id="downloadBtn" class="btn btn-success px-4" onclick="downloadQRPoster()">
                    <i class="bi bi-download"></i> Download
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// ── Utilities ────────────────────────────────────────────────
function btnSpinner(btn, label) {
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>' + (label ? ' ' + label : '');
}

function confirmRegenerate(form) {
    const msg = '{{ $spot->qr_code_url ? 'Regenerate QR code? The old one will stop working.' : 'Generate QR code for this spot?' }}';
    if (!confirm(msg)) return false;
    btnSpinner(document.getElementById('regenerateQRBtn'), 'Processing...');
    return true;
}

function openQRPoster() {
    new bootstrap.Modal(document.getElementById('qrPosterModal')).show();
}

function downloadQRPoster() {
    const btn = document.getElementById('downloadBtn');
    btnSpinner(btn, 'Preparing...');
    setTimeout(() => {
        window.print();
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-download"></i> Download';
    }, 300);
}

// ── Slideshow — same mechanics as login page ─────────────────
(function () {
    const INTERVAL = 4000;

    const slidesWrap = document.getElementById('spotSlides');
    const dotsWrap   = document.getElementById('spotDots');
    const thumbsWrap = document.getElementById('spotThumbs');
    const caption    = document.getElementById('spotCaption');
    const progress   = document.getElementById('spotProgress');
    const prevBtn    = document.getElementById('spotPrev');
    const nextBtn    = document.getElementById('spotNext');

    if (!slidesWrap) return;

    // Build data from the DOM slides already rendered by Blade
    const slideEls  = Array.from(slidesWrap.querySelectorAll('.spot-slide'));
    const dotEls    = dotsWrap  ? Array.from(dotsWrap.querySelectorAll('.spot-dot'))    : [];
    const thumbEls  = thumbsWrap ? Array.from(thumbsWrap.querySelectorAll('.spot-thumb')) : [];

    const slides = @json($allImages);   // PHP → JS

    if (!slideEls.length) return;

    let current = 0;
    let timer   = null;

    // Caption (mirrors login lp-caption behaviour)
    function showCaption(s) {
        if (!caption) return;
        caption.classList.remove('on');
        setTimeout(() => {
            caption.innerHTML =
                (s.tag  ? `<div class="spot-caption-kicker">${s.tag}</div>` : '') +
                `<div class="spot-caption-title">${s.caption}</div>`;
            caption.classList.add('on');
        }, 220);
    }

    // Dots
    function syncDots(n) {
        dotEls.forEach((d, i) => d.classList.toggle('active', i === n));
    }

    // Thumbnails
    function syncThumbs(n) {
        thumbEls.forEach((t, i) => t.classList.toggle('active', i === n));
    }

    // Progress bar (mirrors login lp-progress)
    function startProgress() {
        if (!progress) return;
        progress.style.transition = 'none';
        progress.style.width = '0%';
        requestAnimationFrame(() => {
            progress.style.transition = `width ${INTERVAL}ms linear`;
            progress.style.width = '100%';
        });
    }

    function goTo(n) {
        slideEls[current].classList.remove('active');
        current = (n + slideEls.length) % slideEls.length;
        slideEls[current].classList.add('active');
        syncDots(current);
        syncThumbs(current);
        showCaption(slides[current]);
        startProgress();
    }

    function startAuto() {
        clearInterval(timer);
        if (slideEls.length > 1) timer = setInterval(() => goTo(current + 1), INTERVAL);
    }

    // Wire dots
    dotEls.forEach((d, i) => {
        d.addEventListener('click', () => { goTo(i); startAuto(); });
    });

    // Wire thumbnails
    thumbEls.forEach((t, i) => {
        t.addEventListener('click', () => { goTo(i); startAuto(); });
    });

    // Wire arrows
    prevBtn?.addEventListener('click', () => { goTo(current - 1); startAuto(); });
    nextBtn?.addEventListener('click', () => { goTo(current + 1); startAuto(); });

    // Keyboard
    document.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowLeft')  { goTo(current - 1); startAuto(); }
        if (e.key === 'ArrowRight') { goTo(current + 1); startAuto(); }
    });

    // Init
    showCaption(slides[0]);
    startProgress();
    startAuto();
})();
</script>

<style>
/* ── Print ──────────────────────────────────────────────────── */
@media print {
    @page { size: A4 portrait; margin: 0; }
    body > *:not(#qrPosterModal) { display: none !important; }
    .modal { position: static !important; display: block !important; padding: 0 !important; overflow: visible !important; }
    .modal-backdrop { display: none !important; }
    .modal-dialog { max-width: none !important; margin: 0 auto !important; width: 600px !important; }
    .modal-content { border: none !important; box-shadow: none !important; }
    .modal-footer { display: none !important; }
    #qrPoster { padding: 80px 60px !important; page-break-inside: avoid !important; }
}

/* ── Slideshow container ────────────────────────────────────── */
.spot-slideshow {
    position: relative;
    overflow: hidden;
    border-radius: 12px 12px 0 0;
    background: #1a3a2a;
    /* same height feel as login's left panel */
    height: 420px;
}

/* ── Slides — identical transition to login .lp-slide ─────── */
.spot-slides { position: absolute; inset: 0; }
.spot-slide  { position: absolute; inset: 0; opacity: 0; transition: opacity 1.4s ease; }
.spot-slide img { width: 100%; height: 100%; object-fit: cover; display: block; }
.spot-slide.active { opacity: 1; }

/* Gradient overlay (same as login .lp-slide::after) */
.spot-slide-overlay {
    position: absolute; inset: 0;
    background: linear-gradient(to top, rgba(0,0,0,.72) 0%, rgba(0,0,0,.12) 50%, transparent 74%);
}

/* ── Caption — mirrors .lp-caption ─────────────────────────── */
.spot-caption {
    position: absolute; bottom: 36px; left: 20px; right: 80px;
    z-index: 20; color: #fff;
    opacity: 0; transform: translateY(10px);
    transition: opacity .65s ease, transform .65s ease;
}
.spot-caption.on { opacity: 1; transform: translateY(0); }
.spot-caption-kicker {
    font-size: 9px; font-weight: 600; letter-spacing: .15em;
    text-transform: uppercase; color: #e85d4f; margin-bottom: 6px;
}
.spot-caption-title {
    font-size: 20px; font-weight: 700; line-height: 1.25;
    text-shadow: 0 1px 4px rgba(0,0,0,.4);
}

/* ── Dots — mirrors .lp-dots / .lp-dot ─────────────────────── */
.spot-dots {
    position: absolute; bottom: 36px; right: 16px;
    z-index: 20; display: flex; flex-direction: column; gap: 5px;
}
.spot-dot {
    width: 3px; height: 3px; border-radius: 2px;
    background: rgba(255,255,255,.3);
    border: none; padding: 0; cursor: pointer;
    transition: all .35s ease;
}
.spot-dot.active { height: 18px; background: #e85d4f; }

/* ── Progress bar — mirrors .lp-progress ───────────────────── */
.spot-progress {
    position: absolute; left: 0; bottom: 0;
    height: 2px; background: #e85d4f;
    z-index: 20; width: 0%;
}

/* ── Prev / Next arrows ─────────────────────────────────────── */
.spot-arrow {
    position: absolute; top: 50%; transform: translateY(-50%);
    z-index: 20; background: rgba(0,0,0,.35); border: none;
    color: #fff; width: 36px; height: 36px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 1rem; cursor: pointer; backdrop-filter: blur(4px);
    transition: background .2s;
}
.spot-arrow:hover { background: rgba(232,93,79,.75); }
.spot-arrow-prev { left: 12px; }
.spot-arrow-next { right: 12px; }

/* ── Thumbnail strip ────────────────────────────────────────── */
.spot-thumbs {
    display: flex; gap: 6px; padding: 10px 12px;
    background: #f8f9fc; overflow-x: auto;
    border-radius: 0 0 12px 12px;
    scrollbar-width: thin;
}
.spot-thumb {
    flex-shrink: 0; width: 64px; height: 52px;
    border-radius: 8px; overflow: hidden;
    border: 2px solid transparent;
    cursor: pointer; transition: border-color .2s, transform .2s;
    opacity: .65;
}
.spot-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
.spot-thumb:hover { opacity: 1; transform: translateY(-2px); }
.spot-thumb.active {
    border-color: #e85d4f; opacity: 1;
    box-shadow: 0 2px 8px rgba(232,93,79,.35);
}
</style>
@endsection