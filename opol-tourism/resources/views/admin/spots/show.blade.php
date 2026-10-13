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
                                        <img src="{{ $img['url'] }}" alt="{{ $img['caption'] }}" decoding="async" @if($i > 0) loading="lazy" @else fetchpriority="high" @endif>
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
                                    <img src="{{ $img['url'] }}" alt="thumb {{ $i + 1 }}" loading="lazy" decoding="async">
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

                    <!-- Basic Info — now also carries what used to be the
                         separate "Spot Info" card (Category, Coordinates)
                         so that card doesn't need to exist on its own. -->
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
                                <div class="col-md-6">
                                    <div class="p-3 bg-light rounded">
                                        <small class="text-muted d-block mb-1">
                                            <i class="bi bi-tag-fill text-primary"></i> <strong>Category</strong>
                                        </small>
                                        <div>{{ $spot->category->name ?? 'N/A' }}</div>
                                    </div>
                                </div>
                                @if($spot->latitude && $spot->longitude)
                                    <div class="col-md-6">
                                        <div class="p-3 bg-light rounded">
                                            <small class="text-muted d-block mb-1">
                                                <i class="bi bi-pin-map-fill text-danger"></i> <strong>Coordinates</strong>
                                            </small>
                                            <div>{{ $spot->latitude }}, {{ $spot->longitude }}</div>
                                        </div>
                                    </div>
                                @endif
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

                    <!-- Recent Visitors — one row per check-in; click a row with a
                         chevron to see the companions who came with them. -->
                    @if(count($recentVisits) > 0)
                        @php
                            $svTypes = [
                                'solo'              => ['Solo',   'sv-solo',  'bi-person-fill'],
                                'me_and_companions' => ['Group',  'sv-group', 'bi-people-fill'],
                                'others_only'       => ['Guests', 'sv-guest', 'bi-people'],
                            ];
                            $svOrigin = function ($origin, $country = null) {
                                if (!$origin) return null;
                                $t = (string) \Illuminate\Support\Str::of($origin)->replace('_', ' ')->title();
                                return ($origin === 'foreign' && $country) ? $t . ' · ' . $country : $t;
                            };
                        @endphp
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">👥 Recent Visitors</h5>
                            </div>
                            <div class="card-body p-0">
                                @foreach($recentVisits as $i => $visit)
                                    @php
                                        $type = $svTypes[$visit->visit_type ?? 'solo'] ?? $svTypes['solo'];
                                        $hasComp = $visit->companions->count() > 0;
                                        $rid = 'sv-' . $i;
                                        $vName = ($visit->full_name ?? 'Anonymous') . (($visit->kind ?? '') === 'guests' ? ' (scanner)' : '');
                                        $vMeta = collect([$visit->sex ?? null, $svOrigin($visit->origin ?? null, $visit->country ?? null)])->filter()->implode(' · ');
                                    @endphp
                                    <div class="sv-row {{ $hasComp ? 'has-comp' : '' }}" @if($hasComp) onclick="toggleSpotVisit('{{ $rid }}')" @endif>
                                        <div class="sv-av">{{ strtoupper(substr($visit->full_name ?? 'A', 0, 1)) }}</div>
                                        <div class="sv-main">
                                            <div class="sv-name">{{ $vName }}</div>
                                            @if($vMeta)<div class="sv-meta">{{ $vMeta }}</div>@endif
                                        </div>
                                        <span class="sv-type {{ $type[1] }}"><i class="bi {{ $type[2] }}"></i> {{ $type[0] }}@if($hasComp) · {{ $visit->companions->count() }}@endif</span>
                                        <small class="text-muted sv-time">{{ \Carbon\Carbon::parse($visit->visited_at)->format('M d, Y h:i A') }}</small>
                                        @if($hasComp)<i class="bi bi-chevron-down sv-chevron"></i>@endif
                                    </div>
                                    @if($hasComp)
                                        <div class="sv-comps" id="{{ $rid }}-comps">
                                            @foreach($visit->companions as $c)
                                                @php $cMeta = collect([$c->sex ?? null, $svOrigin($c->origin ?? null, $c->country ?? null)])->filter()->implode(' · '); @endphp
                                                <div class="sv-comp">
                                                    <div class="sv-comp-av">{{ strtoupper(substr($c->companion_name, 0, 1)) }}</div>
                                                    <div class="sv-comp-name">{{ $c->companion_name }}</div>
                                                    <div class="sv-comp-meta">{{ $cMeta }}</div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                @endforeach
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

                    <!-- Reviews — moved here from the left column (where the
                         old standalone "Spot Info" card used to be) so the
                         page reads shorter; search/pagination/delete below
                         are all wired to fetch() so this card updates in
                         place without a full page reload. -->
                    <div class="card mb-4">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">⭐ Reviews (<span id="reviewsCount">{{ $reviews->total() }}</span>)</h5>
                        </div>
                        <div class="card-body p-0">
                            <div class="p-2 border-bottom">
                                <form method="GET" action="{{ route('admin.spots.show', $spot->id) }}" id="reviewsSearchForm" class="d-flex gap-2">
                                    <input type="text" name="reviews_search" value="{{ request('reviews_search') }}"
                                           class="form-control form-control-sm" placeholder="Search reviews...">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-search"></i>
                                    </button>
                                    <button type="button" id="reviewsClearBtn" class="btn btn-sm btn-outline-secondary {{ request('reviews_search') ? '' : 'd-none' }}">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </form>
                            </div>

                            <div id="reviewsContainer" style="transition:opacity .15s ease;">
                                @include('admin.spots._reviews_list', compact('reviews', 'spot'))
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
</div>

<!-- Review Detail Modal — shared by every "View" button in the
     Reviews list; openReviewModal() below fills it in from the
     clicked button's data-* attributes rather than one modal per
     review, which keeps the list itself thin. -->
<div class="modal fade" id="reviewDetailModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="reviewDetailName"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="text-warning mb-2" id="reviewDetailStars" style="letter-spacing:2px;"></div>
                <div class="alert alert-danger py-2 px-3 small d-none" id="reviewDetailFlagged"></div>
                <h6 class="fw-semibold d-none" id="reviewDetailTitle"></h6>
                <p class="mb-2" id="reviewDetailComment" style="white-space:pre-wrap;"></p>
                <div class="d-flex flex-wrap gap-2 mb-2" id="reviewDetailImages"></div>
                <small class="text-muted" id="reviewDetailDate"></small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" id="reviewDetailDeleteBtn" class="btn btn-outline-danger">
                    <i class="bi bi-trash"></i> Delete Review
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Delete Review Confirmation Modal — replaces the native confirm()
     dialog. js-delete-review buttons in the reviews partial just open
     this instead of deleting directly; the actual delete fires from
     #confirmDeleteReviewBtn, which remembers which button triggered it. -->
<div class="modal fade" id="deleteReviewModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-exclamation-triangle text-danger me-2"></i>Delete Review?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-0 text-muted">This will remove the review from public view. This action cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="confirmDeleteReviewBtn" class="btn btn-danger">
                    <i class="bi bi-trash"></i> Delete Review
                </button>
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

function openReviewModal(btn) {
    const d = btn.dataset;

    document.getElementById('reviewDetailName').textContent = d.name || 'Anonymous';

    let stars = '';
    const rating = parseInt(d.rating, 10) || 0;
    for (let i = 1; i <= 5; i++) stars += i <= rating ? '⭐' : '☆';
    document.getElementById('reviewDetailStars').textContent = stars;

    const titleEl = document.getElementById('reviewDetailTitle');
    if (d.title) {
        titleEl.textContent = d.title;
        titleEl.classList.remove('d-none');
    } else {
        titleEl.classList.add('d-none');
    }

    document.getElementById('reviewDetailComment').textContent = d.comment || 'No written comment.';

    const flaggedEl = document.getElementById('reviewDetailFlagged');
    if (d.flagged === '1') {
        flaggedEl.textContent = '🚩 Flagged: ' + (d.flaggedReason || 'No reason given.');
        flaggedEl.classList.remove('d-none');
    } else {
        flaggedEl.classList.add('d-none');
    }

    const imagesWrap = document.getElementById('reviewDetailImages');
    imagesWrap.innerHTML = '';
    try {
        const images = JSON.parse(d.images || '[]');
        images.forEach(src => {
            const img = document.createElement('img');
            img.src = src;
            img.style.cssText = 'width:72px;height:72px;object-fit:cover;border-radius:8px;border:1px solid #eee;';
            imagesWrap.appendChild(img);
        });
    } catch (e) { /* no images */ }

    document.getElementById('reviewDetailDate').textContent = d.date || '';
    document.getElementById('reviewDetailDeleteBtn').dataset.url = d.deleteUrl || '';

    new bootstrap.Modal(document.getElementById('reviewDetailModal')).show();
}

function toggleSpotVisit(id) {
    const box = document.getElementById(id + '-comps');
    if (!box) return;
    const row = box.previousElementSibling;
    const open = box.classList.toggle('open');
    if (row) row.classList.toggle('expanded', open);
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

// ── Reviews: search / pagination / delete, all via fetch() ───
// Nothing here does a normal navigation — every interaction inside
// #reviewsContainer (and the search form above it) fires a fetch()
// to the same show() route with an X-Requested-With header, which
// makes the controller return { html, total } instead of the full
// page. We swap #reviewsContainer's innerHTML and update the count
// badge, and push the new URL so back/refresh/sharing still works.
(function () {
    const searchForm   = document.getElementById('reviewsSearchForm');
    const clearBtn      = document.getElementById('reviewsClearBtn');
    const container     = document.getElementById('reviewsContainer');
    const countEl        = document.getElementById('reviewsCount');
    if (!container) return;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
    let pendingDeleteBtn = null;
    let pendingDeleteUrl = null;

    function setLoading(isLoading) {
        container.style.opacity = isLoading ? '0.5' : '1';
    }

    function loadReviews(url, pushUrl, triggerEl) {
        setLoading(true);

        let restoreTrigger = null;
        if (triggerEl) {
            restoreTrigger = triggerEl.innerHTML;
            triggerEl.classList.add('disabled');
            triggerEl.setAttribute('aria-disabled', 'true');
            triggerEl.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        }

        return fetch(url, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
        })
        .then(res => res.json())
        .then(data => {
            container.innerHTML = data.html;
            if (countEl) countEl.textContent = data.total;
            if (clearBtn) {
                const hasSearch = new URL(url, window.location.origin).searchParams.get('reviews_search');
                clearBtn.classList.toggle('d-none', !hasSearch);
            }
            if (pushUrl !== false) history.pushState({}, '', url);
        })
        .catch(() => {
            // Container wasn't replaced (still holds the old content), so
            // any trigger inside it (a pagination link) needs its spinner
            // manually restored. Triggers outside the container (search
            // submit / clear) always need restoring, success or not.
            if (triggerEl && restoreTrigger !== null) {
                triggerEl.classList.remove('disabled');
                triggerEl.removeAttribute('aria-disabled');
                triggerEl.innerHTML = restoreTrigger;
            }
        })
        .finally(() => setLoading(false));
    }

    // Search submit
    searchForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        const submitBtn = searchForm.querySelector('button[type="submit"]');
        const params = new URLSearchParams(new FormData(searchForm));
        const url = searchForm.action + (params.toString() ? '?' + params.toString() : '');
        runWithButtonSpinner(submitBtn, () => loadReviews(url));
    });

    // Clear search
    clearBtn?.addEventListener('click', function () {
        searchForm.reset();
        runWithButtonSpinner(clearBtn, () => loadReviews(searchForm.action));
    });

    // Shows a spinner on a button outside #reviewsContainer for the
    // duration of an async action, then always restores it — unlike a
    // pagination link inside the container, this button isn't replaced
    // by the innerHTML swap on success, so nothing else will reset it.
    function runWithButtonSpinner(btn, action) {
        if (!btn) { action(); return; }
        const original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        Promise.resolve(action()).finally(() => {
            btn.disabled = false;
            btn.innerHTML = original;
        });
    }

    // Pagination links rendered inside the reviews partial
    container.addEventListener('click', function (e) {
        const link = e.target.closest('.pagination a.page-link');
        if (link && link.href) {
            e.preventDefault();
            loadReviews(link.href, true, link);
            return;
        }

        // Delete review — the trash button inside the partial opens the
        // confirmation modal instead of deleting immediately.
        const deleteBtn = e.target.closest('.js-delete-review');
        if (deleteBtn) {
            requestReviewDelete(deleteBtn.dataset.url, deleteBtn);
        }
    });

    // Delete button inside the review detail modal — deletes directly,
    // no confirmation modal. Clicking Delete from inside a modal you
    // already opened to review the content is a deliberate action on
    // its own; a second "are you sure?" on top of it is redundant.
    document.getElementById('reviewDetailDeleteBtn')?.addEventListener('click', function () {
        const url = this.dataset.url;
        if (!url) return;
        const btn = this;
        performDeleteReview(url, btn).then(success => {
            if (success) bootstrap.Modal.getInstance(document.getElementById('reviewDetailModal'))?.hide();
        });
    });

    // Opens the confirmation modal for the given review's delete URL.
    // Used only by the row trash icon, where there's no other context
    // confirming intent — unlike the detail modal's Delete button above.
    function requestReviewDelete(url, triggerBtn) {
        if (!url) return;
        pendingDeleteUrl = url;
        pendingDeleteBtn = triggerBtn;
        new bootstrap.Modal(document.getElementById('deleteReviewModal')).show();
    }

    document.getElementById('confirmDeleteReviewBtn')?.addEventListener('click', function () {
        if (!pendingDeleteUrl) return;
        const url = pendingDeleteUrl;
        const deleteBtn = pendingDeleteBtn;
        const confirmBtn = this;
        const modalEl = document.getElementById('deleteReviewModal');
        const originalConfirmHtml = confirmBtn.innerHTML;

        confirmBtn.disabled = true;
        confirmBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Deleting...';

        performDeleteReview(url, deleteBtn).then(success => {
            confirmBtn.disabled = false;
            confirmBtn.innerHTML = originalConfirmHtml;
            pendingDeleteUrl = null;
            pendingDeleteBtn = null;
            if (success) bootstrap.Modal.getInstance(modalEl)?.hide();
        });
    });

    // Shared delete call used by both paths above. Spins/disables btn
    // (if given) for the duration of the request and always restores
    // it afterward. Resolves true on success (and refreshes the list),
    // false on failure (caller decides whether to close its modal).
    function performDeleteReview(url, btn) {
        const original = btn ? btn.innerHTML : null;
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        }

        return fetch(url, {
            method: 'DELETE',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                loadReviews(window.location.href, false);
                return true;
            }
            alert(data.message || 'Failed to delete review.');
            return false;
        })
        .catch(() => {
            alert('Failed to delete review. Please try again.');
            return false;
        })
        .finally(() => {
            if (btn) { btn.disabled = false; btn.innerHTML = original; }
        });
    }
})();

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
/* ── Reviews list (compact rows) ───────────────────────────── */
.review-row { padding: 8px 12px; }
.review-avatar {
    width: 28px; height: 28px; border-radius: 50%;
    background: #f0f4ff; color: #4a6fa5;
    display: flex; align-items: center; justify-content: center;
    font-size: .65rem; font-weight: 700;
}
.review-meta { font-size: .8rem; line-height: 1.1; }
.review-stars { font-size: .65rem; letter-spacing: 1px; }
.review-date { font-size: .68rem; }
.review-snippet { font-size: .76rem; max-width: 100%; }
.btn-icon {
    width: 26px; height: 26px; padding: 0;
    display: inline-flex; align-items: center; justify-content: center;
    line-height: 1;
}
.review-row .text-truncate { max-width: 100%; }

/* ── Recent Visitors (expandable rows) ─────────────────────── */
.sv-row { display:flex; align-items:center; gap:10px; padding:10px 16px; border-bottom:1px solid #f0e4dc; }
.sv-row.has-comp { cursor:pointer; }
.sv-row.has-comp:hover { background:#fff8f7; }
.sv-av { width:32px; height:32px; border-radius:9px; flex-shrink:0; background:linear-gradient(135deg,#c73e2f,#e85d4f); color:#fff; display:flex; align-items:center; justify-content:center; font-size:.75rem; font-weight:800; }
.sv-main { flex:1; min-width:0; }
.sv-name { font-size:.88rem; font-weight:600; color:#2d1f1c; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.sv-meta { font-size:.72rem; color:#9b7b6e; }
.sv-type { font-size:.66rem; font-weight:700; padding:2px 8px; border-radius:999px; border:1px solid transparent; flex-shrink:0; }
.sv-solo  { background:rgba(45,106,79,.1);  color:#2d6a4f; border-color:rgba(45,106,79,.25); }
.sv-group { background:rgba(185,28,28,.08); color:#b91c1c; border-color:#fecaca; }
.sv-guest { background:rgba(124,58,237,.1); color:#7c3aed; border-color:rgba(124,58,237,.25); }
.sv-time { flex-shrink:0; white-space:nowrap; }
.sv-chevron { color:#9b7b6e; font-size:.75rem; transition:transform .2s; flex-shrink:0; }
.sv-row.expanded .sv-chevron { transform:rotate(180deg); }
.sv-comps { display:none; background:#fefcf8; border-bottom:1px solid #f0e4dc; padding:4px 16px 8px 58px; }
.sv-comps.open { display:block; }
.sv-comp { display:flex; align-items:center; gap:10px; padding:6px 0; border-top:1px dashed #f0e4dc; }
.sv-comp:first-child { border-top:none; }
.sv-comp-av { width:24px; height:24px; border-radius:7px; background:#f0e4dc; color:#c73e2f; display:flex; align-items:center; justify-content:center; font-size:.65rem; font-weight:800; flex-shrink:0; }
.sv-comp-name { font-size:.82rem; font-weight:600; color:#2d1f1c; flex:1; }
.sv-comp-meta { font-size:.72rem; color:#9b7b6e; }
@media (max-width: 575px) { .sv-time { display:none; } .sv-comps { padding-left:16px; } }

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