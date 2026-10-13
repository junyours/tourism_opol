@extends('layouts.app')

@section('title', $service->name . ' - Listing Detail')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">
        <div class="container-fluid py-4">

            <!-- Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2 class="fw-bold mb-1">🛠️ {{ $service->name }}</h2>
                    <p class="text-muted mb-0">
                        <i class="bi bi-geo-alt"></i> Barangay {{ $service->barangay?->name ?? 'N/A' }}, Opol, Misamis Oriental
                    </p>
                </div>
                <a href="{{ route('barangay.listings.index', ['tab' => 'services']) }}" class="btn btn-outline-secondary" onclick="btnSpinner(this)">
                    <i class="bi bi-arrow-left"></i> Back to Listings
                </a>
            </div>

            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle me-2"></i>{{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle me-2"></i>{{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            <div class="row g-4">
                <!-- Left Column -->
                <div class="col-lg-7">

                    <!-- ══════════════════════════════════════
                         SLIDESHOW — featured + gallery images
                         Same mechanic as the attraction detail page
                    ══════════════════════════════════════ -->
                    @php
                        $svcAllImages = [];
                        if ($service->image_url) {
                            $svcAllImages[] = [
                                'url'     => asset('storage/' . $service->image_url),
                                'caption' => $service->name,
                                'tag'     => $service->category->name ?? null,
                            ];
                        }
                        foreach (($service->images ?? []) as $img) {
                            if (!$img) continue;
                            $svcAllImages[] = [
                                'url'     => str_starts_with($img, 'http') ? $img : asset('storage/' . $img),
                                'caption' => $service->name . ' — Gallery',
                                'tag'     => 'Gallery',
                            ];
                        }
                    @endphp

                    @if(count($svcAllImages) > 0)
                    <div class="svc-card mb-4 overflow-hidden">
                        <div class="svc-slideshow" id="svcSlideshow">
                            <div class="svc-slides" id="svcSlides">
                                @foreach($svcAllImages as $i => $img)
                                    <div class="svc-slide {{ $i === 0 ? 'active' : '' }}" data-index="{{ $i }}">
                                        <img src="{{ $img['url'] }}" alt="{{ $img['caption'] }}" decoding="async" @if($i > 0) loading="lazy" @endif>
                                        <div class="svc-slide-overlay"></div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="position-absolute top-0 end-0 m-3" style="z-index:20;">
                                @if($service->is_active)
                                    <span class="badge bg-success fs-6">Active</span>
                                @else
                                    <span class="badge bg-secondary fs-6">Inactive</span>
                                @endif
                            </div>

                            <div class="svc-caption" id="svcCaption"></div>

                            @if(count($svcAllImages) > 1)
                            <div class="svc-dots" id="svcDots">
                                @foreach($svcAllImages as $i => $img)
                                    <button class="svc-dot {{ $i === 0 ? 'active' : '' }}" data-goto="{{ $i }}"></button>
                                @endforeach
                            </div>
                            @endif

                            <div class="svc-progress" id="svcProgress"></div>

                            @if(count($svcAllImages) > 1)
                            <button class="svc-arrow svc-arrow-prev" id="svcPrev"><i class="bi bi-chevron-left"></i></button>
                            <button class="svc-arrow svc-arrow-next" id="svcNext"><i class="bi bi-chevron-right"></i></button>
                            @endif
                        </div>

                        @if(count($svcAllImages) > 1)
                        <div class="svc-thumbs" id="svcThumbs">
                            @foreach($svcAllImages as $i => $img)
                                <div class="svc-thumb {{ $i === 0 ? 'active' : '' }}" data-goto="{{ $i }}">
                                    <img src="{{ $img['url'] }}" alt="thumb {{ $i + 1 }}" loading="lazy" decoding="async">
                                </div>
                            @endforeach
                        </div>
                        @endif
                    </div>
                    @else
                    <div class="svc-card mb-4">
                        <div class="d-flex align-items-center justify-content-center" style="height:200px;background:#f8f9fc;">
                            <div class="text-center text-muted">
                                <i class="bi bi-image display-1"></i>
                                <p class="mt-2 mb-0">No photos uploaded</p>
                            </div>
                        </div>
                    </div>
                    @endif

                    <!-- Basic Info -->
                    <div class="svc-card mb-4 p-4">
                        <div class="svc-section-label mb-3"><i class="bi bi-file-text me-2"></i>Service Details</div>
                        <h4 class="fw-bold mb-2">{{ $service->name }}</h4>
                        <p class="text-muted" style="line-height:1.7;">{{ $service->description ?? 'No description provided.' }}</p>
                        <hr class="my-4" style="border-color:#f1f1f4;">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="svc-info-tile">
                                    <div class="svc-info-icon bg-danger bg-opacity-10 text-danger"><i class="bi bi-geo-alt-fill"></i></div>
                                    <div>
                                        <div class="svc-info-label">Location</div>
                                        <div class="fw-semibold">{{ $service->address ?? '—' }}</div>
                                        <small class="text-muted">Barangay {{ $service->barangay?->name ?? 'N/A' }}</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="svc-info-tile">
                                    <div class="svc-info-icon bg-success bg-opacity-10 text-success"><i class="bi bi-cash"></i></div>
                                    <div>
                                        <div class="svc-info-label">Price</div>
                                        <div class="fw-bold text-success">
                                            @if($service->base_fare !== null || $service->price_per_km !== null)
                                                ₱{{ $service->base_fare ?? 0 }} + ₱{{ $service->price_per_km ?? 0 }}/km
                                            @elseif($service->price > 0)
                                                ₱{{ number_format($service->price, 2) }}{{ $service->unit ? ' / ' . $service->unit : '' }}
                                            @else
                                                <span class="text-muted fw-normal">Not set</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="svc-info-tile">
                                    <div class="svc-info-icon bg-primary bg-opacity-10 text-primary"><i class="bi bi-tag-fill"></i></div>
                                    <div>
                                        <div class="svc-info-label">Category</div>
                                        <div class="fw-semibold">{{ $service->category->name ?? 'N/A' }}</div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="svc-info-tile">
                                    <div class="svc-info-icon bg-primary bg-opacity-10 text-primary"><i class="bi bi-person-badge-fill"></i></div>
                                    <div>
                                        <div class="svc-info-label">Provider</div>
                                        <div class="fw-semibold">{{ $service->provider?->full_name ?? $service->provider_name ?? 'Unknown' }}</div>
                                    </div>
                                </div>
                            </div>
                            @if($service->contact_person || $service->contact_phone || $service->contact_email)
                                <div class="col-12">
                                    <div class="svc-info-tile" style="align-items:flex-start;">
                                        <div class="svc-info-icon bg-primary bg-opacity-10 text-primary"><i class="bi bi-person-fill"></i></div>
                                        <div class="flex-grow-1">
                                            <div class="svc-info-label mb-2">Contact Information</div>
                                            <div class="row g-2">
                                                @if($service->contact_person)
                                                    <div class="col-md-3"><small class="text-muted d-block">Person</small>{{ $service->contact_person }}</div>
                                                @endif
                                                @if($service->contact_phone)
                                                    <div class="col-md-4"><small class="text-muted d-block">Phone</small><a href="tel:{{ $service->contact_phone }}">{{ $service->contact_phone }}</a></div>
                                                @endif
                                                @if($service->contact_email)
                                                    <div class="col-md-5" style="word-break:break-word;overflow-wrap:anywhere;"><small class="text-muted d-block">Email</small><a href="mailto:{{ $service->contact_email }}" style="word-break:break-word;overflow-wrap:anywhere;">{{ $service->contact_email }}</a></div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- Recent Bookings -->
                    <div class="svc-card mb-4">
                        <div class="svc-card-header d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-calendar3 me-2 text-primary"></i>Recent Bookings <span class="text-muted fw-normal">(<span id="bookingsCount">{{ $bookings->total() }}</span>)</span></span>
                        </div>
                        <div class="p-2 border-bottom" style="border-color:#f1f1f4 !important;">
                            <form method="GET" action="{{ route('barangay.services.show', $service->id) }}" id="bookingsSearchForm" class="d-flex gap-2">
                                <input type="text" name="bookings_search" value="{{ request('bookings_search') }}"
                                       class="form-control form-control-sm" placeholder="Search by tourist name...">
                                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i></button>
                                <button type="button" id="bookingsClearBtn" class="btn btn-sm btn-outline-secondary {{ request('bookings_search') ? '' : 'd-none' }}"><i class="bi bi-x-lg"></i></button>
                            </form>
                        </div>
                        <div id="bookingsContainer" style="transition:opacity .15s ease;">
                            @include('barangay-staff.listings._bookings_list', compact('bookings', 'service'))
                        </div>
                    </div>

                </div>

                <!-- Right Column -->
                <div class="col-lg-5">

                    <!-- Stats -->
                    <div class="row g-3 mb-4">
                        <div class="col-4">
                            <div class="svc-stat">
                                <div class="svc-stat-num text-primary">{{ $stats['total_bookings'] }}</div>
                                <div class="svc-stat-label">Bookings</div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="svc-stat">
                                <div class="svc-stat-num text-warning">{{ $stats['total_reviews'] }}</div>
                                <div class="svc-stat-label">Reviews</div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="svc-stat">
                                <div class="svc-stat-num text-danger">
                                    @if($stats['average_rating'] > 0)
                                        {{ number_format($stats['average_rating'], 1) }}
                                    @else
                                        —
                                    @endif
                                </div>
                                <div class="svc-stat-label">Avg Rating</div>
                                @if($stats['average_rating'] > 0)
                                    <div class="text-warning" style="font-size:.8rem;letter-spacing:1px;">
                                        @for($i = 1; $i <= 5; $i++)
                                            @if($i <= round($stats['average_rating']))⭐@endif
                                        @endfor
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Reviews -->
                    <div class="svc-card mb-4">
                        <div class="svc-card-header d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-star-fill me-2 text-warning"></i>Reviews <span class="text-muted fw-normal">(<span id="reviewsCount">{{ $reviews->total() }}</span>)</span></span>
                        </div>
                        <div class="p-2 border-bottom" style="border-color:#f1f1f4 !important;">
                            <form method="GET" action="{{ route('barangay.services.show', $service->id) }}" id="reviewsSearchForm" class="d-flex gap-2">
                                <input type="text" name="reviews_search" value="{{ request('reviews_search') }}"
                                       class="form-control form-control-sm" placeholder="Search reviews...">
                                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i></button>
                                <button type="button" id="reviewsClearBtn" class="btn btn-sm btn-outline-secondary {{ request('reviews_search') ? '' : 'd-none' }}"><i class="bi bi-x-lg"></i></button>
                            </form>
                        </div>
                        <div id="reviewsContainer" style="transition:opacity .15s ease;">
                            @include('barangay-staff.listings._reviews_list', compact('reviews', 'service'))
                        </div>
                    </div>

                </div>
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

// ── Shared AJAX list loader for both Reviews and Bookings ─────
function makeListController(kind) {
    var searchForm = document.getElementById(kind + 'SearchForm');
    var clearBtn    = document.getElementById(kind + 'ClearBtn');
    var container   = document.getElementById(kind + 'Container');
    var countEl     = document.getElementById(kind + 'Count');
    if (!container) return;

    function setLoading(isLoading) { container.style.opacity = isLoading ? '0.5' : '1'; }

    function ensurePartialParam(url) {
        var u = new URL(url, window.location.origin);
        u.searchParams.set('partial', kind);
        return u.toString();
    }

    var ctrl = null;   // only the newest request may update the list

    function load(url, pushUrl, triggerEl) {
        url = ensurePartialParam(url);
        if (ctrl) ctrl.abort();
        ctrl = new AbortController();
        var mine = ctrl;
        setLoading(true);

        var restoreTrigger = null;
        if (triggerEl) {
            restoreTrigger = triggerEl.innerHTML;
            triggerEl.classList.add('disabled');
            triggerEl.setAttribute('aria-disabled', 'true');
            triggerEl.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        }

        return fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            signal: mine.signal,
        })
        .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
        .then(function (data) {
            container.innerHTML = data.html;
            if (countEl) countEl.textContent = data.total;
            if (clearBtn) {
                var hasSearch = new URL(url, window.location.origin).searchParams.get(kind + '_search');
                clearBtn.classList.toggle('d-none', !hasSearch);
            }
            if (pushUrl !== false) history.pushState({}, '', url.replace(/[?&]partial=[^&]*/, ''));
        })
        .catch(function (err) {
            if (err && err.name === 'AbortError') return;
            if (triggerEl && restoreTrigger !== null) {
                triggerEl.classList.remove('disabled');
                triggerEl.removeAttribute('aria-disabled');
                triggerEl.innerHTML = restoreTrigger;
            }
        })
        .finally(function () { if (mine === ctrl) setLoading(false); });
    }

    searchForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        var submitBtn = searchForm.querySelector('button[type="submit"]');
        var params = new URLSearchParams(new FormData(searchForm));
        var url = searchForm.action + (params.toString() ? '?' + params.toString() : '');
        runWithButtonSpinner(submitBtn, function () { return load(url); });
    });

    clearBtn?.addEventListener('click', function () {
        searchForm.reset();
        runWithButtonSpinner(clearBtn, function () { return load(searchForm.action); });
    });

    function runWithButtonSpinner(btn, action) {
        if (!btn) { action(); return; }
        var original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        Promise.resolve(action()).finally(function () {
            btn.disabled = false;
            btn.innerHTML = original;
        });
    }

    container.addEventListener('click', function (e) {
        var tg = e.target.closest('[data-review-toggle]');
        if (tg) { svcReviewToggle(tg.dataset.reviewToggle); return; }
        var del = e.target.closest('[data-review-delete]');
        if (del) { svcDeleteReview(del, del.dataset.reviewDelete); return; }

        var link = e.target.closest('.pagination a.page-link');
        if (link && link.href) { e.preventDefault(); load(link.href, true, link); }
    });

    return { reload: function () { load(window.location.href, false); } };
}

var reviewsCtl  = makeListController('reviews');
var bookingsCtl = makeListController('bookings');

function svcReviewToggle(reviewId) {
    var snippet = document.getElementById(reviewId + '_snippet');
    var toggle  = document.getElementById(reviewId + '_toggle');
    if (!snippet) return;
    var expanded = snippet.style.maxHeight === 'none';
    snippet.style.maxHeight = expanded ? '2.7em' : 'none';
    if (toggle) toggle.textContent = expanded ? 'Show more' : 'Show less';
}

function svcDeleteReview(btn, url) {
    if (!confirm('Permanently delete this review? This cannot be undone.')) return;

    var csrfMeta  = document.querySelector('meta[name="csrf-token"]');
    var csrfToken = csrfMeta ? csrfMeta.content : '';
    var original  = btn.innerHTML;
    btn.disabled  = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

    fetch(url, {
        method: 'DELETE',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        if (data.success) {
            reviewsCtl.reload();
        } else {
            alert(data.message || 'Failed to delete review.');
            btn.disabled  = false;
            btn.innerHTML = original;
        }
    })
    .catch(function () {
        alert('Failed to delete review. Please try again.');
        btn.disabled  = false;
        btn.innerHTML = original;
    });
}

// ── Slideshow — same mechanics as the attraction detail page ──
(function () {
    const INTERVAL = 4000;

    const slidesWrap = document.getElementById('svcSlides');
    const dotsWrap    = document.getElementById('svcDots');
    const thumbsWrap  = document.getElementById('svcThumbs');
    const caption     = document.getElementById('svcCaption');
    const progress    = document.getElementById('svcProgress');
    const prevBtn     = document.getElementById('svcPrev');
    const nextBtn     = document.getElementById('svcNext');

    if (!slidesWrap) return;

    const slideEls = Array.from(slidesWrap.querySelectorAll('.svc-slide'));
    const dotEls   = dotsWrap   ? Array.from(dotsWrap.querySelectorAll('.svc-dot'))    : [];
    const thumbEls = thumbsWrap ? Array.from(thumbsWrap.querySelectorAll('.svc-thumb')) : [];
    const slides   = @json($svcAllImages);

    if (!slideEls.length) return;

    let current = 0;
    let timer   = null;

    function esc(v) { var d = document.createElement('div'); d.textContent = v == null ? '' : v; return d.innerHTML; }

    function showCaption(s) {
        if (!caption) return;
        caption.classList.remove('on');
        setTimeout(() => {
            caption.innerHTML =
                (s.tag ? `<div class="svc-caption-kicker">${esc(s.tag)}</div>` : '') +
                `<div class="svc-caption-title">${esc(s.caption)}</div>`;
            caption.classList.add('on');
        }, 220);
    }

    function syncDots(n)   { dotEls.forEach((d, i) => d.classList.toggle('active', i === n)); }
    function syncThumbs(n) { thumbEls.forEach((t, i) => t.classList.toggle('active', i === n)); }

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

    dotEls.forEach((d, i)   => d.addEventListener('click', () => { goTo(i); startAuto(); }));
    thumbEls.forEach((t, i) => t.addEventListener('click', () => { goTo(i); startAuto(); }));
    prevBtn?.addEventListener('click', () => { goTo(current - 1); startAuto(); });
    nextBtn?.addEventListener('click', () => { goTo(current + 1); startAuto(); });

    showCaption(slides[0]);
    startProgress();
    startAuto();
})();
</script>

<style>
/* ── Cleaner card shell used throughout this page ────────── */
.svc-card {
    background: #fff;
    border-radius: 14px;
    border: 1px solid #eef0f4;
    box-shadow: 0 1px 3px rgba(16,24,40,.04);
}
.svc-card-header {
    padding: 14px 18px;
    font-weight: 600;
    font-size: .95rem;
    border-bottom: 1px solid #f1f1f4;
}

/* ── Stat tiles ───────────────────────────────────────────── */
.svc-stat {
    background: #fff;
    border: 1px solid #eef0f4;
    border-radius: 14px;
    box-shadow: 0 1px 3px rgba(16,24,40,.04);
    text-align: center;
    padding: 16px 8px;
}
.svc-stat-num   { font-size: 1.7rem; font-weight: 800; line-height: 1.1; }
.svc-stat-label { font-size: .72rem; color: #8a8fa3; margin-top: 2px; letter-spacing: .3px; }

/* ── Info tiles inside Service Details ───────────────────── */
.svc-section-label { font-size: .78rem; font-weight: 700; color: #8a8fa3; text-transform: uppercase; letter-spacing: .5px; }
.svc-info-tile {
    display: flex; align-items: center; gap: 12px;
    background: #f8f9fc; border-radius: 12px; padding: 12px 14px;
    height: 100%;
}
.svc-info-icon {
    width: 38px; height: 38px; border-radius: 10px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center; font-size: 1rem;
}
.svc-info-label { font-size: .7rem; color: #8a8fa3; text-transform: uppercase; letter-spacing: .4px; margin-bottom: 1px; }

/* ── Reviews list ─────────────────────────────────────────── */
.review-row { padding: 10px 16px; }
.review-avatar {
    width: 28px; height: 28px; border-radius: 50%;
    background: #f0f4ff; color: #4a6fa5;
    display: flex; align-items: center; justify-content: center;
    font-size: .65rem; font-weight: 700;
}
.review-meta { font-size: .8rem; line-height: 1.1; }
.review-stars { font-size: .65rem; letter-spacing: 1px; }
.review-date { font-size: .68rem; }
.review-snippet { font-size: .8rem; max-width: 100%; }
.btn-icon { width: 26px; height: 26px; padding: 0; display: inline-flex; align-items: center; justify-content: center; line-height: 1; }
.review-row .text-truncate { max-width: 100%; }

/* ══════════════════════════════════════════════════════════
   Slideshow — same mechanics as admin/spots/show.blade.php,
   svc- prefix to keep this page's styles self-contained.
══════════════════════════════════════════════════════════ */
.svc-slideshow { position: relative; overflow: hidden; border-radius: 14px 14px 0 0; background: #1a3a2a; height: 340px; }
.svc-slides { position: absolute; inset: 0; }
.svc-slide  { position: absolute; inset: 0; opacity: 0; transition: opacity 1.4s ease; }
.svc-slide img { width: 100%; height: 100%; object-fit: cover; display: block; }
.svc-slide.active { opacity: 1; }
.svc-slide-overlay {
    position: absolute; inset: 0;
    background: linear-gradient(to top, rgba(0,0,0,.72) 0%, rgba(0,0,0,.12) 50%, transparent 74%);
}
.svc-caption {
    position: absolute; bottom: 30px; left: 20px; right: 80px; z-index: 20; color: #fff;
    opacity: 0; transform: translateY(10px); transition: opacity .65s ease, transform .65s ease;
}
.svc-caption.on { opacity: 1; transform: translateY(0); }
.svc-caption-kicker { font-size: 9px; font-weight: 600; letter-spacing: .15em; text-transform: uppercase; color: #e85d4f; margin-bottom: 6px; }
.svc-caption-title { font-size: 18px; font-weight: 700; line-height: 1.25; text-shadow: 0 1px 4px rgba(0,0,0,.4); }
.svc-dots { position: absolute; bottom: 30px; right: 16px; z-index: 20; display: flex; flex-direction: column; gap: 5px; }
.svc-dot { width: 3px; height: 3px; border-radius: 2px; background: rgba(255,255,255,.3); border: none; padding: 0; cursor: pointer; transition: all .35s ease; }
.svc-dot.active { height: 18px; background: #e85d4f; }
.svc-progress { position: absolute; left: 0; bottom: 0; height: 2px; background: #e85d4f; z-index: 20; width: 0%; }
.svc-arrow {
    position: absolute; top: 50%; transform: translateY(-50%); z-index: 20;
    background: rgba(0,0,0,.35); border: none; color: #fff; width: 36px; height: 36px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center; font-size: 1rem; cursor: pointer;
    backdrop-filter: blur(4px); transition: background .2s;
}
.svc-arrow:hover { background: rgba(232,93,79,.75); }
.svc-arrow-prev { left: 12px; }
.svc-arrow-next { right: 12px; }
.svc-thumbs { display: flex; gap: 6px; padding: 10px 12px; background: #f8f9fc; overflow-x: auto; border-radius: 0 0 14px 14px; scrollbar-width: thin; }
.svc-thumb { flex-shrink: 0; width: 64px; height: 52px; border-radius: 8px; overflow: hidden; border: 2px solid transparent; cursor: pointer; transition: border-color .2s, transform .2s; opacity: .65; }
.svc-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
.svc-thumb:hover { opacity: 1; transform: translateY(-2px); }
.svc-thumb.active { border-color: #e85d4f; opacity: 1; box-shadow: 0 2px 8px rgba(232,93,79,.35); }

/* ── Soft status badges — Recent Bookings ────────────────── */
.svc-status-badge { display: inline-block; padding: 3px 11px; border-radius: 100px; font-size: .78rem; font-weight: 600; }
.svc-status-success { background: #dcfce7; color: #14532d; }
.svc-status-warning  { background: #fef9c3; color: #78350f; }
.svc-status-danger   { background: #fee2e2; color: #7f1d1d; }
</style>
@endsection