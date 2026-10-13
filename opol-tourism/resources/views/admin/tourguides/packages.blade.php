@extends('layouts.app')

@section('title', 'Tour Packages - Opol Tourism')

@section('content')
@php
    // Turn any stored image value into a host-relative path (e.g. /storage/...).
    // Storage::url() and full URLs both embed APP_URL / the ngrok host, which
    // breaks when the admin is opened from a different host (127.0.0.1 vs
    // ngrok). A relative path always resolves against whatever host the
    // page itself was loaded from.
    $localImg = function ($path) {
        if (!$path) return '';
        $url = preg_match('#^https?://#i', $path) ? $path : Storage::url($path);
        return parse_url($url, PHP_URL_PATH) ?: '';
    };
@endphp
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">
        <div class="container-fluid py-4">

            {{-- Header --}}
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h4 class="fw-bold mb-1" style="color:#2d1f1c;font-family:'Playfair Display',serif;">
                        <i class="bi bi-box-seam-fill me-2" style="color:#e85d4f"></i>Tour Packages
                    </h4>
                    <p class="mb-0 small" style="color:#9b7b6e">
                        Manage packages available to all tour guides.
                    </p>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-light" style="border:1px solid #f0e4dc;color:#5c4038;" id="btnArchived">
                        <i class="bi bi-archive me-1"></i> Archived
                        @if($packages->where('is_archived', true)->count() > 0)
                            <span class="badge rounded-pill ms-1" style="background:#9b7b6e;">{{ $packages->where('is_archived', true)->count() }}</span>
                        @endif
                    </button>
                    <button type="button" class="btn btn-light" style="border:1px solid #f0e4dc;color:#5c4038;" id="btnTourGuides">
                        <i class="bi bi-compass-fill me-1" style="color:#5c4038;"></i> Tour Guides
                    </button>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal">
                        <i class="bi bi-plus-lg me-1"></i> New Package
                    </button>
                </div>
            </div>

            {{-- Stat pills --}}
            <style>
                .stat-pill {
                    transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease;
                    cursor: default;
                }
                .stat-pill:hover {
                    transform: translateY(-3px);
                    box-shadow: 0 6px 14px rgba(0,0,0,.09);
                }
                #packagesTable tbody tr:hover,
                #archivedTable tbody tr:hover,
                #guidesTableBody tr:hover {
                    background: #fefcf8;
                }
                .guide-review-delete-btn {
                    width: 22px; height: 22px;
                    border-radius: 6px;
                    background: rgba(220,53,69,.08);
                    color: #dc3545;
                    font-size: .7rem;
                    transition: background .15s ease, transform .12s ease;
                }
                .guide-review-delete-btn:hover {
                    background: rgba(220,53,69,.18);
                    color: #b02a37;
                    transform: translateY(-1px);
                }
                .guide-review-delete-btn:disabled {
                    opacity: .5;
                    transform: none;
                }
                /* ── Guide earnings: summary card, month rows, booking rows ── */
                .g-sum-card { background:#fff; border:1px solid #f0e4dc; border-radius:16px; padding:16px 18px; box-shadow:0 2px 12px rgba(45,31,28,.05); }
                .g-sum-head { display:flex; justify-content:space-between; align-items:flex-end; gap:12px; flex-wrap:wrap; }
                .g-sum-title { font-family:'Playfair Display',serif; font-weight:700; color:#2d1f1c; font-size:1.05rem; line-height:1.1; }
                .g-sum-sub { font-size:.72rem; color:#9b7b6e; margin-top:2px; }
                .g-total { text-align:right; }
                .g-total-label { font-size:.64rem; letter-spacing:.07em; text-transform:uppercase; color:#9b7b6e; }
                .g-total-value { font-size:1.5rem; font-weight:800; color:#0d9488; line-height:1.05; }
                .g-sum-note { font-size:.68rem; color:#9b7b6e; margin-top:10px; }

                .g-bar { display:flex; height:8px; border-radius:999px; overflow:hidden; background:#f3ece6; margin:12px 0; }
                .g-bar.sm { height:5px; margin:2px 0 6px; }
                .g-bar span { display:block; height:100%; }
                .g-bar .seg-pkg { background:linear-gradient(90deg,#8b5cf6,#7c3aed); }
                .g-bar .seg-cus { background:linear-gradient(90deg,#22a6b8,#0e7490); }

                .g-tiles { display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:10px; }
                .g-tile { border-radius:12px; padding:10px 12px; border:1px solid; }
                .g-tile.pkg { background:rgba(124,58,237,.045); border-color:rgba(124,58,237,.2); }
                .g-tile.cus { background:rgba(14,116,144,.045); border-color:rgba(14,116,144,.2); }
                .g-tile-head { display:flex; align-items:center; justify-content:space-between; gap:6px; margin-bottom:6px; }
                .g-tile-title { display:flex; align-items:center; gap:6px; font-weight:700; font-size:.78rem; }
                .g-tile.pkg .g-tile-title { color:#7c3aed; }
                .g-tile.cus .g-tile-title { color:#0e7490; }
                .g-tile-count { font-size:.64rem; font-weight:700; padding:0 7px; border-radius:999px; background:#fff; border:1px solid currentColor; line-height:1.5; }
                .g-line { display:flex; justify-content:space-between; align-items:baseline; gap:8px; font-size:.74rem; padding:2px 0; color:#5c4038; }
                .g-line .v { font-weight:700; white-space:nowrap; }
                .g-line.main { border-bottom:1px dashed rgba(45,31,28,.14); padding-bottom:5px; margin-bottom:3px; font-weight:600; }
                .g-line.main .v { font-size:.84rem; color:#2d1f1c; }
                .g-pct { display:inline-block; min-width:32px; font-weight:800; }

                .g-month { border-bottom:1px solid #f0e4dc; }
                .g-month:last-child { border-bottom:0; }
                .g-month-head { display:flex; justify-content:space-between; align-items:center; gap:10px; padding:11px 14px 6px; cursor:pointer; transition:background .15s ease; }
                .g-month-head:hover { background:#fefcf8; }
                .g-chev { width:22px; height:22px; flex-shrink:0; border-radius:50%; background:#f5ede7; color:#9b7b6e; display:inline-flex; align-items:center; justify-content:center; font-size:.62rem; transition:transform .15s ease, background .15s ease, color .15s ease; }
                .g-month-head:not(.collapsed) .g-chev { transform:rotate(90deg); background:#0d9488; color:#fff; }
                .g-month-name { font-weight:700; color:#2d1f1c; font-size:.9rem; line-height:1.15; }
                .g-month-sub { font-size:.68rem; color:#9b7b6e; }
                .g-month-total { font-weight:800; color:#0d9488; font-size:.95rem; line-height:1.1; margin-bottom:3px; }
                .g-pill { display:inline-flex; align-items:center; gap:5px; font-size:.64rem; font-weight:700; padding:2px 9px; border-radius:999px; }
                .g-pill::before { content:''; width:6px; height:6px; border-radius:50%; background:currentColor; }
                .g-pill.paid { background:rgba(13,148,136,.1); color:#0d9488; }
                .g-pill.pending { background:rgba(232,161,61,.15); color:#b8860b; }
                .g-month-mid { padding:0 14px 0 46px; }
                .g-month-legend { display:flex; flex-wrap:wrap; gap:4px 14px; padding:2px 14px 10px 46px; font-size:.7rem; color:#7a5f54; }
                .g-month-legend b { font-weight:700; color:#2d1f1c; }
                .g-dot { display:inline-block; width:7px; height:7px; border-radius:50%; margin-right:5px; }

                .g-month-body { padding:4px 14px 14px; background:linear-gradient(#fefcf8,#fff); border-top:1px dashed #f0e4dc; }
                .g-sumtotal { display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-top:8px; padding:7px 12px; border-radius:10px; background:rgba(13,148,136,.08); border:1px solid rgba(13,148,136,.2); font-size:.76rem; font-weight:600; color:#0d9488; }
                .g-sec { font-size:.64rem; font-weight:700; letter-spacing:.07em; text-transform:uppercase; color:#9b7b6e; margin-top:12px; }
                .g-book { border-left:3px solid; border-radius:8px; background:#fff; padding:6px 10px; margin-top:6px; box-shadow:0 1px 3px rgba(45,31,28,.05); }
                .g-book.pkg { border-color:#7c3aed; }
                .g-book.cus { border-color:#0e7490; }
                .g-book-top { display:flex; justify-content:space-between; align-items:center; gap:8px; }
                .g-book-name { font-weight:700; font-size:.78rem; color:#2d1f1c; }
                .g-book.cus .g-book-name { color:#0e7490; }
                .g-book-date { font-size:.68rem; color:#9b7b6e; white-space:nowrap; }
                .g-book-formula { font-size:.72rem; color:#5c4038; line-height:1.4; }
            </style>
            <div class="row g-2 mb-4">
                @php
                    // "Active" now means visible AND bookable — not archived
                    // AND not manually toggled off. A package the admin has
                    // switched off (is_active = false) is neither archived
                    // nor fully active, so it gets its own stat rather than
                    // silently folding into one bucket or the other.
                    $notArchived        = $packages->where('is_archived', false);
                    $fullyActiveCount   = $notArchived->where('is_active', true)->count();
                    $unavailableCount   = $notArchived->where('is_active', false)->count();
                @endphp
                @foreach([
                    ['label' => 'Total Packages',    'value' => $packages->count(),        'icon' => 'box-seam',           'color' => '#5c4038', 'bg' => 'rgba(92,64,56,.06)',    'border' => 'rgba(92,64,56,.2)'],
                    ['label' => 'Active Packages',   'value' => $fullyActiveCount,          'icon' => 'check-circle-fill',  'color' => '#0d9488', 'bg' => 'rgba(13,148,136,.07)',  'border' => 'rgba(13,148,136,.25)'],
                    ['label' => 'Unavailable',       'value' => $unavailableCount,          'icon' => 'pause-circle-fill',  'color' => '#b8860b', 'bg' => 'rgba(184,134,11,.08)',  'border' => 'rgba(184,134,11,.28)'],
                    ['label' => 'Archived Packages', 'value' => $packages->where('is_archived', true)->count(), 'icon' => 'archive-fill', 'color' => '#9b7b6e', 'bg' => 'rgba(155,123,110,.08)', 'border' => 'rgba(155,123,110,.28)'],
                ] as $card)
                <div class="col-md-3 col-6">
                    <div class="stat-pill d-flex align-items-center gap-2 px-3 py-2 justify-content-center" style="background:{{ $card['bg'] }};border:1px solid {{ $card['border'] }};border-radius:999px;">
                        <i class="bi bi-{{ $card['icon'] }}" style="color:{{ $card['color'] }};font-size:.9rem;"></i>
                        <span class="small" style="color:#9b7b6e;">{{ $card['label'] }}</span>
                        <span class="fw-bold" style="color:{{ $card['color'] }};font-size:.95rem;">{{ $card['value'] }}</span>
                    </div>
                </div>
                @endforeach
            </div>

            {{-- Main Card --}}
            <div class="card" style="border-radius:14px;border:1px solid #f0e4dc;">
                <div class="card-body pb-0">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                        <h6 class="fw-bold mb-0" style="color:#2d1f1c;">Active Packages</h6>
                        <span class="small" style="color:#9b7b6e;">Click a row to view full details.</span>
                    </div>
                </div>

                @php $activePackages = $packages->where('is_archived', false); @endphp
                @if($activePackages->isEmpty())
                    <div class="text-center py-5" style="color:#9b7b6e;">
                        <i class="bi bi-box-seam display-4" style="color:#f0e4dc;"></i>
                        <p class="mt-2 mb-2">No active packages yet.</p>
                        <button type="button" class="btn btn-sm btn-light" style="border:1px solid #f0e4dc;color:#5c4038;" data-bs-toggle="modal" data-bs-target="#createModal">
                            <i class="bi bi-plus-lg me-1"></i> Create the first package
                        </button>
                    </div>
                @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0" id="packagesTable">
                        <thead style="background:#fefcf8;">
                            <tr>
                                <th class="ps-4">Package</th>
                                <th>Attraction</th>
                                <th>Price</th>
                                <th>Duration</th>
                                <th>Max Pax</th>
                                <th>Availability</th>
                                <th class="text-end pe-4">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($activePackages as $pkg)
                            @php
                                $spotIds  = is_array($pkg->spot_ids) ? $pkg->spot_ids : (json_decode($pkg->spot_ids, true) ?? []);
                                $imageUrl = $localImg($pkg->image_url);
                            @endphp
                            <tr style="cursor:pointer"
                                onclick="openViewModal({
                                    id:           '{{ $pkg->id }}',
                                    name:         {{ json_encode($pkg->name) }},
                                    description:  {{ json_encode($pkg->description) }},
                                    price:        '{{ number_format($pkg->price, 2) }}',
                                    duration:     {{ $pkg->duration_days }},
                                    maxPax:       '{{ $pkg->max_pax ?? '—' }}',
                                    inclusions:   {{ json_encode($pkg->inclusions) }},
                                    spotCount:    {{ count($spotIds) }},
                                    status:       'active',
                                    isActive:     {{ $pkg->is_active ? 'true' : 'false' }},
                                    imageUrl:     {{ json_encode($imageUrl) }}
                                })">
                                <td class="ps-4">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="rounded flex-shrink-0 overflow-hidden d-flex align-items-center justify-content-center"
                                             style="width:38px;height:38px;min-width:38px;border:1px solid #f0e4dc;background:rgba(232,93,79,.07);">
                                            @if($imageUrl)
                                                <img src="{{ $imageUrl }}" alt="{{ $pkg->name }}" loading="lazy" decoding="async"
                                                     style="width:100%;height:100%;object-fit:cover;display:block;">
                                            @else
                                                <i class="bi bi-box-seam" style="color:#e85d4f;"></i>
                                            @endif
                                        </div>
                                        <div>
                                            <div class="fw-semibold" style="color:#2d1f1c;">{{ $pkg->name }}</div>
                                            @if($pkg->description)
                                                <div class="small text-truncate" style="color:#9b7b6e;max-width:320px;">{{ $pkg->description }}</div>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    @if(count($spotIds) > 0)
                                        <span class="badge rounded-pill" style="background:rgba(13,148,136,.1);color:#0d9488;">
                                            <i class="bi bi-geo-alt-fill me-1"></i>{{ count($spotIds) }} spot{{ count($spotIds) != 1 ? 's' : '' }}
                                        </span>
                                    @else
                                        <span class="fst-italic small" style="color:#b8860b;">Not set</span>
                                    @endif
                                </td>
                                <td class="fw-semibold" style="color:#e85d4f;">₱{{ number_format($pkg->price, 2) }}</td>
                                <td class="small" style="color:#5c4038;">{{ $pkg->duration_days }} day{{ $pkg->duration_days != 1 ? 's' : '' }}</td>
                                <td class="small" style="color:#5c4038;">
                                    @if($pkg->max_pax)
                                        {{ $pkg->max_pax }} pax
                                    @else
                                        <span class="fst-italic" style="color:#b8860b;">Not set</span>
                                    @endif
                                </td>
                                <td onclick="event.stopPropagation()">
                                    <button type="button" class="btn btn-sm pkg-avail-toggle"
                                            data-pkg-id="{{ $pkg->id }}"
                                            data-active="{{ $pkg->is_active ? '1' : '0' }}"
                                            style="border:1px solid {{ $pkg->is_active ? 'rgba(13,148,136,.3)' : '#f0e4dc' }};color:{{ $pkg->is_active ? '#0d9488' : '#9b7b6e' }};background:{{ $pkg->is_active ? 'rgba(13,148,136,.08)' : 'rgba(155,123,110,.08)' }};">
                                        <i class="bi bi-toggle-{{ $pkg->is_active ? 'on' : 'off' }} me-1"></i>
                                        {{ $pkg->is_active ? 'Active' : 'Unavailable' }}
                                    </button>
                                </td>
                                <td class="text-end pe-4" onclick="event.stopPropagation()">
                                    <div class="d-flex justify-content-end gap-1">
                                        <button type="button" class="btn btn-sm btn-light" title="Edit" style="border:1px solid #f0e4dc;color:#0d9488;"
                                            data-bs-toggle="modal" data-bs-target="#editModal"
                                            data-id="{{ $pkg->id }}"
                                            data-name="{{ $pkg->name }}"
                                            data-description="{{ $pkg->description }}"
                                            data-price="{{ $pkg->price }}"
                                            data-duration="{{ $pkg->duration_days }}"
                                            data-maxpax="{{ $pkg->max_pax }}"
                                            data-inclusions="{{ $pkg->inclusions }}"
                                            data-spots="{{ json_encode($spotIds) }}"
                                            data-image="{{ $imageUrl }}"
                                            data-is-active="{{ $pkg->is_active ? '1' : '0' }}">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <form action="{{ route('admin.tourguides.packages.archive', $pkg->id) }}" method="POST" class="d-inline archive-form">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-light" title="Archive" style="border:1px solid #f0e4dc;color:#e85d4f;">
                                                <i class="bi bi-archive"></i>
                                            </button>
                                        </form>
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

{{-- ── View Package Modal ── --}}
<div class="modal fade" id="viewModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border-radius:14px;border:1px solid #f0e4dc;">
            <div class="modal-header" style="border-bottom:1px solid #f0e4dc;">
                <h5 class="modal-title fw-bold" style="color:#2d1f1c;font-family:'Playfair Display',serif;">
                    <i class="bi bi-box-seam-fill me-2" style="color:#e85d4f"></i>Package Details
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-4">
                    <div class="col-12" id="viewImageWrap" style="display:none">
                        {{-- No src attribute on purpose: an empty src="" makes the browser
                             re-request the current page URL as an image on every load. --}}
                        <img id="viewImage" alt="" class="w-100" style="max-height:220px;object-fit:cover;border-radius:12px;border:1px solid #f0e4dc;">
                    </div>
                    <div class="col-12 d-flex align-items-center justify-content-between">
                        <h4 class="fw-bold mb-0" id="viewName" style="color:#2d1f1c;font-family:'Playfair Display',serif;"></h4>
                        <div class="d-flex gap-2">
                            <span id="viewAvailBadge"></span>
                            <span id="viewStatusBadge"></span>
                        </div>
                    </div>
                    <div class="col-12" id="viewDescWrap">
                        <p class="mb-0" id="viewDescription" style="color:#9b7b6e;"></p>
                    </div>
                    <div class="col-12">
                        <div class="d-flex flex-wrap gap-2">
                            <span style="display:inline-flex;align-items:center;gap:6px;background:rgba(232,93,79,.07);border:1px solid rgba(232,93,79,.25);color:#e85d4f;border-radius:999px;padding:6px 14px;font-size:13px;font-weight:600;">
                                <i class="bi bi-cash"></i>₱<span id="viewPrice"></span>
                            </span>
                            <span style="display:inline-flex;align-items:center;gap:6px;background:rgba(92,64,56,.06);border:1px solid rgba(92,64,56,.2);color:#5c4038;border-radius:999px;padding:6px 14px;font-size:13px;font-weight:600;">
                                <i class="bi bi-clock"></i><span id="viewDuration"></span>
                            </span>
                            <span id="viewMaxPaxWrap" style="display:inline-flex;align-items:center;gap:6px;background:rgba(155,123,110,.08);border:1px solid rgba(155,123,110,.28);color:#9b7b6e;border-radius:999px;padding:6px 14px;font-size:13px;font-weight:600;">
                                <i class="bi bi-people"></i><span id="viewMaxPax"></span>
                            </span>
                            <span id="viewSpotsWrap" style="display:inline-flex;align-items:center;gap:6px;background:rgba(13,148,136,.07);border:1px solid rgba(13,148,136,.25);color:#0d9488;border-radius:999px;padding:6px 14px;font-size:13px;font-weight:600;">
                                <i class="bi bi-geo-alt-fill"></i><span id="viewSpots"></span>
                            </span>
                        </div>
                    </div>
                    <div class="col-12" id="viewInclusionsWrap">
                        <p class="mb-1" style="font-size:10px;font-weight:600;text-transform:uppercase;letter-spacing:.5px;color:#9b7b6e;">Inclusions</p>
                        <div id="viewInclusions" style="white-space:pre-line;font-size:14px;color:#5c4038;background:#fefcf8;border:1px solid #f0e4dc;border-radius:12px;padding:14px;"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer" style="border-top:1px solid #f0e4dc;">
                <button type="button" class="btn btn-light" style="border:1px solid #f0e4dc;color:#5c4038;" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- ── Create Package Modal ── --}}
<div class="modal fade" id="createModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border-radius:14px;border:1px solid #f0e4dc;">
            <form id="createForm" enctype="multipart/form-data">
                @csrf
                {{-- Hidden fallback, always present regardless of the visible
                     checkbox's checked state — ajaxSubmit() sends
                     new FormData(form) directly, and an unchecked plain
                     checkbox is simply absent from FormData with no
                     fallback, which the backend would then read as "field
                     not sent" rather than "explicitly turned off". --}}
                <input type="hidden" name="is_active" id="create_is_active" value="1">
                <div class="modal-header" style="border-bottom:1px solid #f0e4dc;">
                    <h5 class="modal-title fw-bold" style="color:#2d1f1c;font-family:'Playfair Display',serif;">
                        <i class="bi bi-plus-circle-fill me-2" style="color:#e85d4f"></i>New Tour Package
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="createErrors" class="alert alert-danger d-none"></div>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Package Name <span style="color:#e85d4f">*</span></label>
                            <input type="text" name="name" class="form-control" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Description</label>
                            <textarea name="description" class="form-control" rows="3"></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Price (₱) <span style="color:#e85d4f">*</span></label>
                            <input type="number" name="price" class="form-control" step="0.01" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Duration (days) <span style="color:#e85d4f">*</span></label>
                            <input type="number" name="duration_days" class="form-control" min="1" value="1" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Max Pax</label>
                            <input type="number" name="max_pax" class="form-control" min="1">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Inclusions</label>
                            <textarea name="inclusions" class="form-control" rows="2" placeholder="e.g. Lunch, Tour Guide Fee, Entrance Fees..."></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Cover Image</label>
                            <input type="file" name="image_url" class="form-control" accept="image/*">
                            <small style="color:#9b7b6e;">Max 4MB. JPG, PNG, WEBP.</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Gallery Images</label>
                            <input type="file" name="images[]" class="form-control" accept="image/*" multiple>
                            <small style="color:#9b7b6e;">Max 4MB each.</small>
                        </div>
                        <div class="col-12">
                            <div class="d-flex align-items-center justify-content-between p-3" style="background:#fefcf8;border:1px solid #f0e4dc;border-radius:12px;">
                                <div>
                                    <label class="form-label fw-semibold small mb-0" style="color:#5c4038;">Available for Booking</label>
                                    <div class="small" style="color:#9b7b6e;">Tourists can see and book this package once created.</div>
                                </div>
                                <button type="button" class="btn btn-sm pkg-toggle-btn" id="create_toggle_btn" data-target="create_is_active"
                                        style="border:1px solid rgba(13,148,136,.3);color:#0d9488;background:rgba(13,148,136,.08);">
                                    <i class="bi bi-toggle-on me-1"></i> Active
                                </button>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Spots Included</label>
                            <div style="max-height:200px;overflow-y:auto;border:1px solid #f0e4dc;border-radius:12px;padding:14px;background:#fefcf8;">
                                @forelse($spots as $spot)
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="spot_ids[]" value="{{ $spot->id }}" id="spot_{{ $spot->id }}">
                                        <label class="form-check-label small" style="color:#5c4038;" for="spot_{{ $spot->id }}">{{ $spot->name }}</label>
                                    </div>
                                @empty
                                    <small style="color:#9b7b6e;">No approved spots available.</small>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer" style="border-top:1px solid #f0e4dc;">
                    <button type="button" class="btn btn-light" style="border:1px solid #f0e4dc;color:#5c4038;" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="createSubmitBtn" class="btn btn-primary">
                        <i class="bi bi-plus-lg me-1"></i> Create Package
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ── Edit Package Modal ── --}}
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border-radius:14px;border:1px solid #f0e4dc;">
            <form id="editForm" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="_method" value="PUT">
                {{-- Same hidden-fallback reasoning as the create form above. --}}
                <input type="hidden" name="is_active" id="edit_is_active" value="1">
                <div class="modal-header" style="border-bottom:1px solid #f0e4dc;">
                    <h5 class="modal-title fw-bold" style="color:#2d1f1c;font-family:'Playfair Display',serif;">
                        <i class="bi bi-pencil-square me-2" style="color:#0d9488"></i>Edit Package
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="editErrors" class="alert alert-danger d-none"></div>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Package Name <span style="color:#e85d4f">*</span></label>
                            <input type="text" name="name" id="edit_name" class="form-control" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Description</label>
                            <textarea name="description" id="edit_description" class="form-control" rows="3"></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Price (₱) <span style="color:#e85d4f">*</span></label>
                            <input type="number" name="price" id="edit_price" class="form-control" step="0.01" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Duration (days) <span style="color:#e85d4f">*</span></label>
                            <input type="number" name="duration_days" id="edit_duration" class="form-control" min="1" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Max Pax</label>
                            <input type="number" name="max_pax" id="edit_maxpax" class="form-control" min="1">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Inclusions</label>
                            <textarea name="inclusions" id="edit_inclusions" class="form-control" rows="2"></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Cover Image</label>
                            <div id="edit_current_image" class="mb-2"></div>
                            <input type="file" name="image_url" class="form-control" accept="image/*">
                            <small style="color:#9b7b6e;">Max 4MB. Leave blank to keep current.</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Add Gallery Images</label>
                            <input type="file" name="images[]" class="form-control" accept="image/*" multiple>
                            <small style="color:#9b7b6e;">Max 4MB each.</small>
                        </div>
                        <div class="col-12">
                            <div class="d-flex align-items-center justify-content-between p-3" style="background:#fefcf8;border:1px solid #f0e4dc;border-radius:12px;">
                                <div>
                                    <label class="form-label fw-semibold small mb-0" style="color:#5c4038;">Available for Booking</label>
                                    <div class="small" style="color:#9b7b6e;">Turn off to hide this package from tourists without archiving it.</div>
                                </div>
                                <button type="button" class="btn btn-sm pkg-toggle-btn" id="edit_toggle_btn" data-target="edit_is_active"
                                        style="border:1px solid rgba(13,148,136,.3);color:#0d9488;background:rgba(13,148,136,.08);">
                                    <i class="bi bi-toggle-on me-1"></i> Active
                                </button>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold small" style="color:#5c4038;">Spots Included</label>
                            <div style="max-height:200px;overflow-y:auto;border:1px solid #f0e4dc;border-radius:12px;padding:14px;background:#fefcf8;">
                                @forelse($spots as $spot)
                                    <div class="form-check">
                                        <input class="form-check-input edit-spot-check" type="checkbox" name="spot_ids[]" value="{{ $spot->id }}" id="edit_spot_{{ $spot->id }}">
                                        <label class="form-check-label small" style="color:#5c4038;" for="edit_spot_{{ $spot->id }}">{{ $spot->name }}</label>
                                    </div>
                                @empty
                                    <small style="color:#9b7b6e;">No approved spots available.</small>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer" style="border-top:1px solid #f0e4dc;">
                    <button type="button" class="btn btn-light" style="border:1px solid #f0e4dc;color:#5c4038;" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="editSubmitBtn" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ── Archived Packages Modal ── --}}
<div class="modal fade" id="archivedModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content" style="border-radius:14px;border:1px solid #f0e4dc;">
            <div class="modal-header" style="border-bottom:1px solid #f0e4dc;">
                <h5 class="modal-title fw-bold" style="color:#2d1f1c;font-family:'Playfair Display',serif;">
                    <i class="bi bi-archive-fill me-2" style="color:#9b7b6e"></i>Archived Packages
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                @php $archivedPackages = $packages->where('is_archived', true); @endphp
                @if($archivedPackages->isEmpty())
                    <div class="text-center py-5" style="color:#9b7b6e;">
                        <i class="bi bi-archive display-4" style="color:#f0e4dc;"></i>
                        <p class="mt-2 mb-0">No archived packages.</p>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle mb-0" id="archivedTable">
                            <thead style="background:#fefcf8;">
                                <tr>
                                    <th class="ps-4">Package</th>
                                    <th>Spots</th>
                                    <th>Price</th>
                                    <th>Duration</th>
                                    <th>Max Pax</th>
                                    <th class="text-end pe-4">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($archivedPackages as $pkg)
                                @php
                                    $spotIds  = is_array($pkg->spot_ids) ? $pkg->spot_ids : (json_decode($pkg->spot_ids, true) ?? []);
                                    $imageUrl = $localImg($pkg->image_url);
                                @endphp
                                <tr>
                                    <td class="ps-4">
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="rounded flex-shrink-0 overflow-hidden d-flex align-items-center justify-content-center"
                                                 style="width:38px;height:38px;min-width:38px;border:1px solid #f0e4dc;background:rgba(155,123,110,.08);">
                                                @if($imageUrl)
                                                    <img src="{{ $imageUrl }}" alt="{{ $pkg->name }}" loading="lazy" decoding="async"
                                                         style="width:100%;height:100%;object-fit:cover;display:block;opacity:.6;">
                                                @else
                                                    <i class="bi bi-box-seam" style="color:#9b7b6e;"></i>
                                                @endif
                                            </div>
                                            <div class="fw-semibold" style="color:#9b7b6e;">{{ $pkg->name }}</div>
                                        </div>
                                    </td>
                                    <td>
                                        @if(count($spotIds) > 0)
                                            <span class="badge rounded-pill" style="background:rgba(155,123,110,.12);color:#9b7b6e;">
                                                <i class="bi bi-geo-alt-fill me-1"></i>{{ count($spotIds) }} spot{{ count($spotIds) != 1 ? 's' : '' }}
                                            </span>
                                        @else
                                            <span class="fst-italic small" style="color:#b8860b;">Not set</span>
                                        @endif
                                    </td>
                                    <td class="small" style="color:#9b7b6e;">₱{{ number_format($pkg->price, 2) }}</td>
                                    <td class="small" style="color:#9b7b6e;">{{ $pkg->duration_days }} day{{ $pkg->duration_days != 1 ? 's' : '' }}</td>
                                    <td class="small" style="color:#9b7b6e;">{{ $pkg->max_pax ? $pkg->max_pax . ' pax' : '—' }}</td>
                                    <td class="text-end pe-4">
                                        <form action="{{ route('admin.tourguides.packages.restore', $pkg->id) }}" method="POST" class="d-inline restore-form">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-light" title="Restore to active" style="border:1px solid #f0e4dc;color:#0d9488;">
                                                <i class="bi bi-arrow-counterclockwise me-1"></i> Restore
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
            <div class="modal-footer" style="border-top:1px solid #f0e4dc;">
                <button type="button" class="btn btn-light" style="border:1px solid #f0e4dc;color:#5c4038;" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- ── Tour Guides Modal ── --}}
<div class="modal fade" id="guidesModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content" style="border-radius:14px;border:1px solid #f0e4dc;">
            <div class="modal-header" style="border-bottom:1px solid #f0e4dc;">
                <h5 class="modal-title fw-bold" style="color:#2d1f1c;font-family:'Playfair Display',serif;">
                    <i class="bi bi-compass-fill me-2" style="color:#5c4038"></i>Tour Guides
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="px-3 pt-3 pb-2 d-flex gap-2" style="border-bottom:1px solid #f0e4dc;">
                <input type="text" id="guidesSearch" class="form-control form-control-sm" placeholder="Search by name or email..." style="max-width:280px;">
                <button type="button" class="btn btn-sm btn-light" id="guidesSearchBtn" style="border:1px solid #f0e4dc;"><i class="bi bi-search"></i></button>
            </div>
            <div class="modal-body p-0">
                <div id="guidesLoading" class="text-center py-5">
                    <div class="spinner-border" style="color:#e85d4f;"></div>
                    <p class="mt-2 mb-0 small" style="color:#9b7b6e;">Loading guides...</p>
                </div>
                <div id="guidesContent" style="display:none">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead style="background:#fefcf8;">
                                <tr>
                                    <th class="ps-4">Tour Guide</th>
                                    <th>Completed Tours</th>
                                    <th>Avg Rating</th>
                                    <th>This Month</th>
                                    <th class="pe-4">Status</th>
                                </tr>
                            </thead>
                            <tbody id="guidesTableBody"></tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-center py-3" id="guidesPagination"></div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- ── Guide Detail Modal ── --}}
<div class="modal fade" id="guideDetailModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content" style="border-radius:14px;border:1px solid #f0e4dc;">
            <div class="modal-header" style="border-bottom:1px solid #f0e4dc;">
                <div class="d-flex align-items-center gap-3">
                    <button type="button" class="btn btn-sm btn-light" id="backToGuides" style="border:1px solid #f0e4dc;color:#5c4038;">
                        <i class="bi bi-arrow-left"></i>
                    </button>
                    <div id="guideDetailHeader"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="guideDetailLoading" class="text-center py-5">
                    <div class="spinner-border" style="color:#e85d4f;"></div>
                    <p class="mt-2 mb-0 small" style="color:#9b7b6e;">Loading guide details...</p>
                </div>
                <div id="guideDetailContent" style="display:none">
                    <div class="row g-2 mb-3" id="guideDetailStats"></div>
                    <div id="guideEarningsSummary" class="mb-4"></div>
                    <div class="row g-4">
                        <div class="col-md-5">
                            <div class="card" style="border-radius:14px;border:1px solid #f0e4dc;">
                                <div class="card-header bg-white border-0 py-3" style="border-radius:14px 14px 0 0;">
                                    <h6 class="fw-bold mb-0" style="color:#2d1f1c;"><i class="bi bi-bar-chart me-2" style="color:#0d9488"></i>Monthly Earnings</h6>
                                </div>
                                <div class="card-body p-0" id="guideMonthlyStats"></div>
                            </div>
                        </div>
                        <div class="col-md-7">
                            <div class="card mb-3" style="border-radius:14px;border:1px solid #f0e4dc;">
                                <div class="card-header bg-white border-0 py-2" style="border-radius:14px 14px 0 0;">
                                    <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
                                        <h6 class="fw-bold mb-0" style="color:#2d1f1c;font-size:.88rem;"><i class="bi bi-star me-2" style="color:#e8a13d"></i>Ratings &amp; Reviews</h6>
                                        <div class="d-flex gap-1" style="max-width:220px;">
                                            <input type="text" id="guideRatingsSearch" class="form-control form-control-sm" placeholder="Search reviews..." style="font-size:.76rem;">
                                            <button type="button" class="btn btn-sm btn-light" id="guideRatingsSearchBtn" style="border:1px solid #f0e4dc;"><i class="bi bi-search" style="font-size:.72rem;"></i></button>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-body p-0" id="guideRatings"></div>
                                <div class="card-footer bg-white border-0 py-2 d-flex justify-content-center" id="guideRatingsPagination" style="border-radius:0 0 14px 14px;"></div>
                            </div>
                            <div class="card" style="border-radius:14px;border:1px solid #f0e4dc;">
                                <div class="card-header bg-white border-0 py-2" style="border-radius:14px 14px 0 0;">
                                    <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
                                        <h6 class="fw-bold mb-0" style="color:#2d1f1c;font-size:.88rem;"><i class="bi bi-calendar-week me-2" style="color:#e85d4f"></i>Recent Bookings</h6>
                                        <div class="d-flex gap-1" style="max-width:220px;">
                                            <input type="text" id="guideBookingsSearch" class="form-control form-control-sm" placeholder="Search bookings..." style="font-size:.76rem;">
                                            <button type="button" class="btn btn-sm btn-light" id="guideBookingsSearchBtn" style="border:1px solid #f0e4dc;"><i class="bi bi-search" style="font-size:.72rem;"></i></button>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive">
                                        <table class="table align-middle mb-0" style="font-size:.8rem;">
                                            <thead style="background:#fefcf8;">
                                                <tr>
                                                    <th class="ps-4 py-2">Tourist</th><th class="py-2">Booking Type</th><th class="py-2">Date</th>
                                                    <th class="py-2">Group</th><th class="py-2">Amount</th><th class="pe-4 py-2">Status</th>
                                                </tr>
                                            </thead>
                                            <tbody id="guideBookings"></tbody>
                                        </table>
                                    </div>
                                </div>
                                <div class="card-footer bg-white border-0 py-2 d-flex justify-content-center" id="guideBookingsPagination" style="border-radius:0 0 14px 14px;"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- ── Archive Confirm Modal ── --}}
<div class="modal fade" id="archiveConfirmModal" tabindex="-1">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content" style="border-radius:14px;border:1px solid #f0e4dc;">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold" style="color:#2d1f1c;">Archive package?</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-2">
                <p class="mb-0 small" style="color:#9b7b6e;">This package will be hidden from tourists. You can restore it anytime.</p>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-sm btn-light" style="border:1px solid #f0e4dc;color:#5c4038;" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary" id="archiveConfirmBtn">
                    <i class="bi bi-archive me-1"></i> Archive
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ── Restore Confirm Modal ── --}}
<div class="modal fade" id="restoreConfirmModal" tabindex="-1">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content" style="border-radius:14px;border:1px solid #f0e4dc;">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold" style="color:#2d1f1c;">Restore package?</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-2">
                <p class="mb-0 small" style="color:#9b7b6e;">This package becomes active and visible to tourists again.</p>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-sm btn-light" style="border:1px solid #f0e4dc;color:#5c4038;" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-light" id="restoreConfirmBtn" style="border:1px solid #f0e4dc;color:#0d9488;">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Restore
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ── Delete Review Confirm Modal ── --}}
<div class="modal fade" id="deleteReviewConfirmModal" tabindex="-1">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content" style="border-radius:14px;border:1px solid #f0e4dc;">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold" style="color:#2d1f1c;">
                    <i class="bi bi-exclamation-triangle-fill me-2" style="color:#dc3545"></i>Delete this review?
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-2">
                <p class="mb-0 small" style="color:#9b7b6e;">This will permanently remove the review. This action cannot be undone.</p>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-sm btn-light" style="border:1px solid #f0e4dc;color:#5c4038;" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm" id="deleteReviewConfirmBtn" style="border:1px solid rgba(220,53,69,.3);color:#fff;background:#dc3545;">
                    <i class="bi bi-trash me-1"></i> Delete
                </button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
// ── Archive confirm ────────────────────────────────────────────
let pendingArchiveForm = null;

document.querySelectorAll('.archive-form').forEach(form => {
    form.addEventListener('submit', function(e) {
        e.preventDefault();
        pendingArchiveForm = this;
        new bootstrap.Modal(document.getElementById('archiveConfirmModal')).show();
    });
});

document.getElementById('archiveConfirmBtn').addEventListener('click', function() {
    if (pendingArchiveForm) {
        bootstrap.Modal.getInstance(document.getElementById('archiveConfirmModal')).hide();
        pendingArchiveForm.submit();
        pendingArchiveForm = null;
    }
});

// ── Restore confirm ────────────────────────────────────────────
let pendingRestoreForm = null;

document.querySelectorAll('.restore-form').forEach(form => {
    form.addEventListener('submit', function(e) {
        e.preventDefault();
        pendingRestoreForm = this;
        // Close archived modal first, then show restore confirm
        const archivedModal = bootstrap.Modal.getInstance(document.getElementById('archivedModal'));
        if (archivedModal) archivedModal.hide();
        setTimeout(() => {
            new bootstrap.Modal(document.getElementById('restoreConfirmModal')).show();
        }, 300);
    });
});

document.getElementById('restoreConfirmBtn').addEventListener('click', function() {
    if (pendingRestoreForm) {
        bootstrap.Modal.getInstance(document.getElementById('restoreConfirmModal')).hide();
        pendingRestoreForm.submit();
        pendingRestoreForm = null;
    }
});

// Re-open archived modal if restore confirm is dismissed without confirming
document.getElementById('restoreConfirmModal').addEventListener('hidden.bs.modal', function() {
    if (pendingRestoreForm) {
        pendingRestoreForm = null;
        new bootstrap.Modal(document.getElementById('archivedModal')).show();
    }
});

// ── Archived Modal ─────────────────────────────────────────────
document.getElementById('btnArchived').addEventListener('click', function() {
    new bootstrap.Modal(document.getElementById('archivedModal')).show();
});

// ── View Package Modal ─────────────────────────────────────────
function openViewModal(pkg) {
    const imgWrap = document.getElementById('viewImageWrap');
    const img     = document.getElementById('viewImage');
    if (pkg.imageUrl) {
        img.src = pkg.imageUrl;
        imgWrap.style.display = '';
    } else {
        // Remove the attribute entirely rather than setting src="" —
        // an empty src makes the browser request the current page URL.
        img.removeAttribute('src');
        imgWrap.style.display = 'none';
    }
    document.getElementById('viewName').textContent = pkg.name;
    document.getElementById('viewStatusBadge').innerHTML = pkg.status === 'active'
        ? '<span class="badge rounded-pill" style="background:rgba(13,148,136,.1);color:#0d9488;"><i class="bi bi-circle-fill me-1" style="font-size:8px;"></i>Not Archived</span>'
        : '<span class="badge rounded-pill" style="background:rgba(155,123,110,.12);color:#9b7b6e;"><i class="bi bi-circle-fill me-1" style="font-size:8px;"></i>Archived</span>';
    // Separate badge for the manual is_active toggle — distinct from the
    // archive state above, since a package can be not-archived yet still
    // switched off from booking.
    document.getElementById('viewAvailBadge').innerHTML = pkg.isActive
        ? '<span class="badge rounded-pill" style="background:rgba(13,148,136,.1);color:#0d9488;"><i class="bi bi-toggle-on me-1"></i>Active</span>'
        : '<span class="badge rounded-pill" style="background:rgba(184,134,11,.12);color:#b8860b;"><i class="bi bi-toggle-off me-1"></i>Unavailable</span>';
    const descWrap = document.getElementById('viewDescWrap');
    if (pkg.description) {
        document.getElementById('viewDescription').textContent = pkg.description;
        descWrap.style.display = '';
    } else {
        descWrap.style.display = 'none';
    }
    document.getElementById('viewPrice').textContent    = pkg.price;
    document.getElementById('viewDuration').textContent = pkg.duration + ' day' + (pkg.duration != 1 ? 's' : '');
    const maxPaxWrap = document.getElementById('viewMaxPaxWrap');
    if (pkg.maxPax && pkg.maxPax !== '—') {
        document.getElementById('viewMaxPax').textContent = pkg.maxPax + ' pax';
        maxPaxWrap.style.display = '';
    } else {
        maxPaxWrap.style.display = 'none';
    }
    const spotsWrap = document.getElementById('viewSpotsWrap');
    if (pkg.spotCount > 0) {
        document.getElementById('viewSpots').textContent = pkg.spotCount + ' spot' + (pkg.spotCount != 1 ? 's' : '');
        spotsWrap.style.display = '';
    } else {
        spotsWrap.style.display = 'none';
    }
    const inclWrap = document.getElementById('viewInclusionsWrap');
    if (pkg.inclusions) {
        document.getElementById('viewInclusions').textContent = pkg.inclusions;
        inclWrap.style.display = '';
    } else {
        inclWrap.style.display = 'none';
    }
    new bootstrap.Modal(document.getElementById('viewModal')).show();
}

// ── Helpers ────────────────────────────────────────────────────
function showModalErrors(boxId, errors) {
    const box  = document.getElementById(boxId);
    const list = Object.values(errors).flat();
    box.innerHTML = '<ul class="mb-0">' + list.map(e => `<li>${e}</li>`).join('') + '</ul>';
    box.classList.remove('d-none');
    box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}
function hideModalErrors(boxId) {
    const box = document.getElementById(boxId);
    box.innerHTML = '';
    box.classList.add('d-none');
}
function setBtn(id, html, disabled = false) {
    const btn = document.getElementById(id);
    btn.disabled = disabled;
    btn.innerHTML = html;
}

// ── Available-for-Booking toggle (create/edit modals) ───────────
// Flips the hidden input's value and restyles the visible button —
// the same pattern as the spot edit page's Active/Inactive toggle,
// just without a required-reason step, since a package toggle is a
// plain on/off with no accompanying explanation to capture.
function setupPkgToggleBtn(btnId) {
    const btn = document.getElementById(btnId);
    if (!btn) return;
    btn.addEventListener('click', function () {
        const hidden = document.getElementById(this.dataset.target);
        const nowActive = hidden.value !== '1';
        hidden.value = nowActive ? '1' : '0';
        this.style.border = `1px solid ${nowActive ? 'rgba(13,148,136,.3)' : '#f0e4dc'}`;
        this.style.color  = nowActive ? '#0d9488' : '#9b7b6e';
        this.style.background = nowActive ? 'rgba(13,148,136,.08)' : 'rgba(155,123,110,.08)';
        this.innerHTML = `<i class="bi bi-toggle-${nowActive ? 'on' : 'off'} me-1"></i> ${nowActive ? 'Active' : 'Unavailable'}`;
    });
}
setupPkgToggleBtn('create_toggle_btn');
setupPkgToggleBtn('edit_toggle_btn');

// ── Quick availability toggle from the table row ────────────────
// A lighter-weight path than opening the full Edit modal just to flip
// one field — PUTs the package's current data plus the flipped
// is_active value. Reuses updatePackage()'s existing endpoint rather
// than adding a new one, since the payload shape it already expects
// covers this.
document.querySelectorAll('.pkg-avail-toggle').forEach(btn => {
    btn.addEventListener('click', function () {
        const pkgId     = this.dataset.pkgId;
        const nowActive = this.dataset.active !== '1';
        this.disabled = true;
        const original = this.innerHTML;
        this.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

        // updatePackage() validates name/price/duration_days as required
        // on every update — this quick toggle PUTs to that same full-update
        // endpoint (no partial-patch route exists), so it must resend them
        // too, not just is_active. The row's own Edit button already
        // carries every field's current value via data-* attributes, so
        // pull from there rather than re-deriving them from visible text.
        const editBtn = this.closest('tr').querySelector('[data-bs-target="#editModal"]');
        const fd = new FormData();
        fd.append('_method', 'PUT');
        fd.append('is_active', nowActive ? '1' : '0');
        fd.append('name', editBtn?.dataset.name ?? '');
        fd.append('description', editBtn?.dataset.description ?? '');
        fd.append('price', editBtn?.dataset.price ?? '0');
        fd.append('duration_days', editBtn?.dataset.duration ?? '1');
        if (editBtn?.dataset.maxpax) fd.append('max_pax', editBtn.dataset.maxpax);
        fd.append('inclusions', editBtn?.dataset.inclusions ?? '');
        JSON.parse(editBtn?.dataset.spots || '[]').forEach(id => fd.append('spot_ids[]', id));

        fetch(`/admin/tour-guides/packages/${pkgId}`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            body: fd,
        })
        .then(async res => ({ ok: res.ok, json: await res.json().catch(() => null) }))
        .then(({ ok, json }) => {
            if (ok && json?.success) {
                window.location.reload();
            } else {
                this.disabled = false;
                this.innerHTML = original;
                alert(json?.message || 'Could not update availability. Please use the Edit form instead.');
            }
        })
        .catch(() => {
            this.disabled = false;
            this.innerHTML = original;
            alert('Network error. Please use the Edit form instead.');
        });
    });
});

// ── AJAX submit ────────────────────────────────────────────────
// Shrinks big photos in the browser before upload (longest side 1600 px,
// JPEG ~82%). Falls back to the original file on any problem.
async function shrinkImage(file) {
    try {
        if (file.size < 400 * 1024 || !window.createImageBitmap) return file;
        const bmp   = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
        const w = Math.round(bmp.width * scale), h = Math.round(bmp.height * scale);
        const canvas = document.createElement('canvas');
        canvas.width = w; canvas.height = h;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, w, h);
        ctx.drawImage(bmp, 0, 0, w, h);
        if (bmp.close) bmp.close();
        const blob = await new Promise(res => canvas.toBlob(res, 'image/jpeg', 0.82));
        if (!blob || blob.size >= file.size) return file;
        return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
    } catch (e) { return file; }
}
async function buildShrunkFormData(form) {
    const out = new FormData();
    for (const [key, val] of new FormData(form).entries()) {
        if (val instanceof File && val.size > 0 && val.type.startsWith('image/')) {
            const small = await shrinkImage(val);
            out.append(key, small, small.name);
        } else {
            out.append(key, val);
        }
    }
    return out;
}

function ajaxSubmit({ form, url, errorBoxId, submitBtnId, originalHtml }) {
    setBtn(submitBtnId, '<span class="spinner-border spinner-border-sm me-1"></span> Saving...', true);
    hideModalErrors(errorBoxId);
    buildShrunkFormData(form).then(body => fetch(url, {
        method:  'POST',
        headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
        body:    body,
    }))
    .then(async res => {
        const json = await res.json().catch(() => null);
        if (res.ok && json?.success) {
            window.location.reload();
        } else if (res.status === 422 && json?.errors) {
            showModalErrors(errorBoxId, json.errors);
            setBtn(submitBtnId, originalHtml, false);
        } else {
            showModalErrors(errorBoxId, { error: [json?.message || 'Something went wrong. Please try again.'] });
            setBtn(submitBtnId, originalHtml, false);
        }
    })
    .catch(() => {
        showModalErrors(errorBoxId, { error: ['Network error. Please try again.'] });
        setBtn(submitBtnId, originalHtml, false);
    });
}

// ── Create ─────────────────────────────────────────────────────
document.getElementById('createForm').addEventListener('submit', function(e) {
    e.preventDefault();
    ajaxSubmit({
        form:         this,
        url:          "{{ route('admin.tourguides.packages.store') }}",
        errorBoxId:   'createErrors',
        submitBtnId:  'createSubmitBtn',
        originalHtml: '<i class="bi bi-plus-lg me-1"></i> Create Package',
    });
});
document.getElementById('createModal').addEventListener('hidden.bs.modal', function() {
    document.getElementById('createForm').reset();
    // reset() restores the hidden input's HTML-default value ("1"), but
    // the visible toggle button's own label/color were set via direct
    // style/innerHTML mutation, which reset() does NOT touch — without
    // this, closing and reopening the modal after toggling it off would
    // show the button still reading "Unavailable" while the hidden input
    // silently went back to "1" underneath it.
    const createToggle = document.getElementById('create_toggle_btn');
    createToggle.style.border = '1px solid rgba(13,148,136,.3)';
    createToggle.style.color  = '#0d9488';
    createToggle.style.background = 'rgba(13,148,136,.08)';
    createToggle.innerHTML = '<i class="bi bi-toggle-on me-1"></i> Active';
    hideModalErrors('createErrors');
    setBtn('createSubmitBtn', '<i class="bi bi-plus-lg me-1"></i> Create Package', false);
});

// ── Edit — populate ────────────────────────────────────────────
document.getElementById('editModal').addEventListener('show.bs.modal', function(e) {
    const btn = e.relatedTarget;
    if (!btn?.dataset?.id) return;
    document.getElementById('editForm').dataset.pkgId = btn.dataset.id;
    document.getElementById('edit_name').value        = btn.dataset.name        || '';
    document.getElementById('edit_description').value = btn.dataset.description || '';
    document.getElementById('edit_price').value       = btn.dataset.price       || '';
    document.getElementById('edit_duration').value    = btn.dataset.duration    || '';
    document.getElementById('edit_maxpax').value      = btn.dataset.maxpax      || '';
    document.getElementById('edit_inclusions').value  = btn.dataset.inclusions  || '';
    const imgBox = document.getElementById('edit_current_image');
    imgBox.innerHTML = btn.dataset.image
        ? `<img src="${btn.dataset.image}" height="60" style="object-fit:cover;border-radius:10px;border:1px solid #f0e4dc;">
           <small class="ms-2" style="color:#9b7b6e;">Current image</small>`
        : '<small style="color:#9b7b6e;">No current image.</small>';
    const selectedSpots = JSON.parse(btn.dataset.spots || '[]');
    document.querySelectorAll('.edit-spot-check').forEach(cb => {
        cb.checked = selectedSpots.includes(cb.value);
    });
    // Populate the availability toggle to match this package's current
    // state, rather than always defaulting to Active — otherwise opening
    // Edit on an already-unavailable package would silently flip it back
    // on the next save.
    const isActive = btn.dataset.isActive === '1';
    const editHidden = document.getElementById('edit_is_active');
    const editToggle  = document.getElementById('edit_toggle_btn');
    editHidden.value = isActive ? '1' : '0';
    editToggle.style.border = `1px solid ${isActive ? 'rgba(13,148,136,.3)' : '#f0e4dc'}`;
    editToggle.style.color  = isActive ? '#0d9488' : '#9b7b6e';
    editToggle.style.background = isActive ? 'rgba(13,148,136,.08)' : 'rgba(155,123,110,.08)';
    editToggle.innerHTML = `<i class="bi bi-toggle-${isActive ? 'on' : 'off'} me-1"></i> ${isActive ? 'Active' : 'Unavailable'}`;
    hideModalErrors('editErrors');
    setBtn('editSubmitBtn', '<i class="bi bi-check-lg me-1"></i> Save Changes', false);
});

// ── Edit — submit ──────────────────────────────────────────────
document.getElementById('editForm').addEventListener('submit', function(e) {
    e.preventDefault();
    ajaxSubmit({
        form:         this,
        url:          `/admin/tour-guides/packages/${this.dataset.pkgId}`,
        errorBoxId:   'editErrors',
        submitBtnId:  'editSubmitBtn',
        originalHtml: '<i class="bi bi-check-lg me-1"></i> Save Changes',
    });
});

// ── Tour Guides Modal ──────────────────────────────────────────
const guidesJsonUrl  = "{{ route('admin.tourguides.guides.json') }}";
const guideDetailUrl = "{{ route('admin.tourguides.guides.detail', ['id' => '__ID__']) }}";
const guideRatingsUrl  = "{{ route('admin.tourguides.guides.ratings', ['id' => '__ID__']) }}";
const guideBookingsUrl = "{{ route('admin.tourguides.guides.bookings', ['id' => '__ID__']) }}";
// NEW (this route wasn't needed before this modal had a delete button):
// deleteGuideRating() below builds this path directly rather than via a
// route()-with-placeholder string, since that pattern produced a broken
// URL — the DELETE request was landing on the current page itself
// instead of this endpoint.
let guidesLoaded     = false;
let currentGuideId   = null;

document.getElementById('btnTourGuides').addEventListener('click', function() {
    new bootstrap.Modal(document.getElementById('guidesModal')).show();
    if (!guidesLoaded) loadGuides(1, '');
});

let guidesSearchTerm = '';
function loadGuides(page, search) {
    if (search !== undefined) guidesSearchTerm = search;
    document.getElementById('guidesLoading').style.display = '';
    document.getElementById('guidesContent').style.display = 'none';
    const url = new URL(guidesJsonUrl, window.location.origin);
    url.searchParams.set('page', page);
    if (guidesSearchTerm) url.searchParams.set('search', guidesSearchTerm);

    fetch(url)
        .then(r => r.json())
        .then(result => {
            const guides = result.data;
            const tbody = document.getElementById('guidesTableBody');
            tbody.innerHTML = guides.length
                ? guides.map(g => `
                    <tr style="cursor:pointer" onclick="loadGuideDetail('${g.id}')">
                        <td class="ps-4">
                            <div class="d-flex align-items-center gap-3">
                                <div class="rounded-circle flex-shrink-0 overflow-hidden d-flex align-items-center justify-content-center fw-bold"
                                     style="width:38px;height:38px;min-width:38px;border:2px solid ${g.is_active ? '#0d9488' : '#e6d9d0'};background:#e85d4f;color:#fff;font-size:14px;">
                                    ${g.avatar_url
                                        ? `<img src="${g.avatar_url}" alt="${g.full_name}" style="width:100%;height:100%;object-fit:cover;object-position:center top;display:block;">`
                                        : g.full_name.charAt(0).toUpperCase()}
                                </div>
                                <div>
                                    <div class="fw-semibold" style="color:#2d1f1c;">${g.full_name}</div>
                                    <div class="small" style="color:#9b7b6e;">${g.email}</div>
                                </div>
                            </div>
                        </td>
                        <td class="small" style="color:#5c4038;">${g.total_bookings}</td>
                        <td>${g.average_rating > 0
                            ? `<span style="color:#e8a13d;"><i class="bi bi-star-fill" style="font-size:12px;"></i></span> <span class="fw-semibold" style="color:#2d1f1c;">${g.average_rating}</span>`
                            : '<span class="fst-italic small" style="color:#9b7b6e;">No ratings yet</span>'}</td>
                        <td class="fw-semibold" style="color:#0d9488;">₱${Number(g.this_month_earnings).toLocaleString('en-PH',{minimumFractionDigits:2})}</td>
                        <td class="pe-4">${g.is_active
                            ? '<span class="badge rounded-pill" style="background:rgba(13,148,136,.1);color:#0d9488;"><i class="bi bi-circle-fill me-1" style="font-size:8px;"></i>Active</span>'
                            : '<span class="badge rounded-pill" style="background:rgba(220,53,69,.1);color:#dc3545;"><i class="bi bi-circle-fill me-1" style="font-size:8px;"></i>Inactive</span>'}</td>
                    </tr>`).join('')
                : `<tr><td colspan="5" class="text-center py-4" style="color:#9b7b6e;">${guidesSearchTerm ? 'No tour guides match your search.' : 'No tour guides registered yet.'}</td></tr>`;
            buildGuidePagination('guidesPagination', result.current_page, result.last_page, (p) => loadGuides(p));
            document.getElementById('guidesLoading').style.display = 'none';
            document.getElementById('guidesContent').style.display = '';
            guidesLoaded = true;
        })
        .catch(() => {
            document.getElementById('guidesLoading').innerHTML = '<p class="py-4 text-center" style="color:#dc3545;">Couldn\'t load guides. Close this and try again.</p>';
        });
}

document.getElementById('guidesSearchBtn').addEventListener('click', () => {
    loadGuides(1, document.getElementById('guidesSearch').value.trim());
});
document.getElementById('guidesSearch').addEventListener('keydown', (e) => {
    if (e.key === 'Enter') { e.preventDefault(); loadGuides(1, e.target.value.trim()); }
});

function loadGuideDetail(id) {
    currentGuideId = id;
    document.getElementById('guideRatingsSearch').value = '';
    document.getElementById('guideBookingsSearch').value = '';
    bootstrap.Modal.getInstance(document.getElementById('guidesModal')).hide();
    new bootstrap.Modal(document.getElementById('guideDetailModal')).show();
    document.getElementById('guideDetailLoading').style.display = '';
    document.getElementById('guideDetailContent').style.display = 'none';
    fetch(guideDetailUrl.replace('__ID__', id))
        .then(r => r.json())
        .then(data => {
            const g = data.guide;
            document.getElementById('guideDetailHeader').innerHTML = `
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-circle flex-shrink-0 overflow-hidden d-flex align-items-center justify-content-center fw-bold"
                         style="width:48px;height:48px;min-width:48px;border:2px solid #f0e4dc;background:#e85d4f;color:#fff;font-size:18px;">
                        ${g.avatar_url
                            ? `<img src="${g.avatar_url}" alt="${g.full_name}" style="width:100%;height:100%;object-fit:cover;object-position:center top;display:block;">`
                            : g.full_name.charAt(0).toUpperCase()}
                    </div>
                    <div>
                        <h5 class="fw-bold mb-0" style="color:#2d1f1c;font-family:'Playfair Display',serif;">${g.full_name}</h5>
                        <small style="color:#9b7b6e;">${g.email} · ${g.phone ?? '—'} · ₱${Number(g.guide_rate ?? 50).toLocaleString('en-PH',{minimumFractionDigits:2})}/hr</small>
                    </div>
                </div>`;
            const pill = (label, value, icon, color, bg, border) => `
                <div class="col-md-4 col-6">
                    <div class="stat-pill d-flex align-items-center gap-2 px-3 py-2 justify-content-center" style="background:${bg};border:1px solid ${border};border-radius:999px;">
                        <i class="bi bi-${icon}" style="color:${color};font-size:.9rem;"></i>
                        <span class="small" style="color:#9b7b6e;">${label}</span>
                        <span class="fw-bold" style="color:${color};font-size:.95rem;">${value}</span>
                    </div>
                </div>`;
            // Rating, bookings and rate stay as quick pills. All the money lives in the
            // Earnings Summary card below (package / custom, 20% / 80%, total) and in the
            // expandable months, so the three never disagree on how a total is made up.
            document.getElementById('guideDetailStats').innerHTML =
                pill('Average Rating', data.avg_rating, 'star-fill', '#e8a13d', 'rgba(232,161,61,.08)', 'rgba(232,161,61,.28)')
              + pill('Total Bookings', data.total_bookings, 'calendar-check', '#5c4038', 'rgba(92,64,56,.06)', 'rgba(92,64,56,.2)')
              + pill('Exceeding Rate / hr', '₱' + Number(g.guide_rate ?? 50).toLocaleString('en-PH',{minimumFractionDigits:2}), 'cash-stack', '#e85d4f', 'rgba(232,93,79,.07)', 'rgba(232,93,79,.25)');
            document.getElementById('guideEarningsSummary').innerHTML = data.all_time ? gSummaryCard(data.all_time) : '';
            document.getElementById('guideMonthlyStats').innerHTML = data.monthly_stats.length
                ? data.monthly_stats.map(gMonthRow).join('')
                : '<div class="text-center py-4" style="color:#9b7b6e;">No completed tours yet.</div>';
            document.getElementById('guideDetailLoading').style.display = 'none';
            document.getElementById('guideDetailContent').style.display = '';
            // Ratings/bookings are fetched independently, paginated —
            // see loadGuideRatings()/loadGuideBookings() below.
            loadGuideRatings(1, '');
            loadGuideBookings(1, '');
        })
        .catch(() => {
            document.getElementById('guideDetailLoading').innerHTML = '<p class="py-4 text-center" style="color:#dc3545;">Couldn\'t load guide details. Go back and try again.</p>';
        });
}

// ── Guide earnings: summary card, expandable months, booking rows ────
const gFmt = (n) => '₱' + Number(n ?? 0).toLocaleString('en-PH', { minimumFractionDigits: 2 });
const gEsc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

// What a custom booking IS, in a few words — its places, e.g.
// "Hinulugang Taktak, Mat-i Falls +1 more". (A custom booking has no package name.)
const gPlacesShort = (places) => {
    const p = places ?? [];
    if (!p.length) return 'No places saved';
    return p.slice(0, 2).map(gEsc).join(', ') + (p.length > 2 ? ' +' + (p.length - 2) + ' more' : '');
};

// The all-time figures and a single month's figures use slightly different field
// names — bring both to one shape so the same tiles can draw either.
function gNorm(o) {
    return {
        pkgCount: o.package_count ?? 0, pkgSales: o.package_sales ?? 0, salary: o.salary ?? 0, remaining: o.salary_remaining ?? 0,
        cusCount: o.custom_count ?? 0,  earning: o.earning ?? 0, inSystem: o.earning_in_system ?? 0, onHand: o.earning_on_hand ?? 0,
        services: o.services_total ?? 0, total: o.total ?? o.total_earnings ?? 0,
    };
}

// Purple = package, cyan = custom booking: how big each share of the total is.
function gBar(pkg, custom, small = false) {
    const t = (pkg ?? 0) + (custom ?? 0);
    if (t <= 0) return '';
    const p = Math.round((pkg / t) * 1000) / 10, c = Math.round((100 - p) * 10) / 10;
    return `<div class="g-bar${small ? ' sm' : ''}" title="Package ${p}% · Custom Booking ${c}%">`
         + (pkg > 0 ? `<span class="seg-pkg" style="width:${p}%"></span>` : '')
         + (custom > 0 ? `<span class="seg-cus" style="width:${c}%"></span>` : '')
         + `</div>`;
}

// The two boxes: Package (total package, 20% salary, 80% remaining) and
// Custom Booking (full earning, 20% in-system, 80% on-hand). Only the kinds that exist show.
function gTiles(n) {
    const tiles = [];
    if (n.pkgCount > 0) {
        tiles.push(`
        <div class="g-tile pkg">
            <div class="g-tile-head"><span class="g-tile-title"><i class="bi bi-box-seam"></i>Package Booking</span><span class="g-tile-count">${n.pkgCount}</span></div>
            <div class="g-line main"><span>Total package</span><span class="v">${gFmt(n.pkgSales)}</span></div>
            <div class="g-line"><span><span class="g-pct" style="color:#7c3aed;">20%</span>Salary</span><span class="v" style="color:#7c3aed;">${gFmt(n.salary)}</span></div>
            <div class="g-line"><span><span class="g-pct" style="color:#9b7b6e;">80%</span>Remaining</span><span class="v" style="color:#9b7b6e;">${gFmt(n.remaining)}</span></div>
        </div>`);
    }
    if (n.cusCount > 0) {
        const tip = n.services ? ` title="${gEsc('Services paid to providers: ' + gFmt(n.services) + ' (not part of the guide earning)')}"` : '';
        tiles.push(`
        <div class="g-tile cus"${tip}>
            <div class="g-tile-head"><span class="g-tile-title"><i class="bi bi-map"></i>Custom Booking</span><span class="g-tile-count">${n.cusCount}</span></div>
            <div class="g-line main"><span>Full earning</span><span class="v">${gFmt(n.earning)}</span></div>
            <div class="g-line"><span><span class="g-pct" style="color:#0d9488;">20%</span>In-System</span><span class="v" style="color:#0d9488;">${gFmt(n.inSystem)}</span></div>
            <div class="g-line"><span><span class="g-pct" style="color:#b45309;">80%</span>On-Hand</span><span class="v" style="color:#b45309;">${gFmt(n.onHand)}</span></div>
        </div>`);
    }
    return tiles.length ? `<div class="g-tiles">${tiles.join('')}</div>` : '';
}

// All-time card, above the monthly list.
function gSummaryCard(a) {
    const n = gNorm(a);
    if (!n.pkgCount && !n.cusCount) {
        return `<div class="g-sum-card"><div class="g-sum-title">Earnings Summary</div><div class="g-sum-sub">No completed bookings yet.</div></div>`;
    }
    const cnt = n.pkgCount + n.cusCount;
    return `
    <div class="g-sum-card">
        <div class="g-sum-head">
            <div>
                <div class="g-sum-title">Earnings Summary</div>
                <div class="g-sum-sub">All time · ${cnt} completed booking${cnt != 1 ? 's' : ''}</div>
            </div>
            <div class="g-total">
                <div class="g-total-label">Total Salary/Earnings</div>
                <div class="g-total-value">${gFmt(n.total)}</div>
            </div>
        </div>
        ${gBar(n.salary, n.earning)}
        ${gTiles(n)}
        <div class="g-sum-note">Salary is 20% of package sales · a Custom Booking's earning is split 20% in-system / 80% on-hand</div>
    </div>`;
}

// One short row per booking, written as a formula:
//   Custom Booking   Sep 10 – Sep 12
//   3 days × ₱500 = ₱1,500 · 20% = ₱300 · 80% = ₱1,200
//   Island Hop       Sep 05
//   ₱2,000 × 20% = ₱400 · 80% = ₱1,600
// Places visited, services paid to providers and the tourist are in the hover tooltip.
function gBookingCard(bk) {
    const isCustom = bk.booking_type === 'custom';
    const when = bk.end_date && bk.end_date !== bk.booking_date
        ? gEsc(bk.booking_date) + ' – ' + gEsc(bk.end_date)
        : gEsc(bk.booking_date ?? '—');
    const name = isCustom ? 'Custom Booking' : gEsc(bk.label);

    const formula = isCustom
        ? `${bk.days} day${bk.days != 1 ? 's' : ''} × ${gFmt(bk.rate_per_day)} = <strong style="color:#0e7490;">${gFmt(bk.earning)}</strong>`
          + ` · <span style="color:#0d9488;">20% = ${gFmt(bk.in_system)}</span>`
          + ` · <span style="color:#b45309;">80% = ${gFmt(bk.on_hand)}</span>`
        : `${gFmt(bk.total_price)} × 20% = <strong style="color:#7c3aed;">${gFmt(bk.salary)}</strong>`
          + ` · <span style="color:#9b7b6e;">80% = ${gFmt(bk.remaining)}</span>`;

    const tipParts = [];
    if (isCustom && (bk.places ?? []).length) tipParts.push('Places: ' + bk.places.join(', '));
    if (isCustom && bk.services_total)        tipParts.push('Services paid to providers: ' + gFmt(bk.services_total));
    if (bk.tourist_name)                      tipParts.push('Tourist: ' + bk.tourist_name);
    const tip = tipParts.length ? ` title="${gEsc(tipParts.join(' | '))}"` : '';

    return `
    <div class="g-book ${isCustom ? 'cus' : 'pkg'}"${tip}>
        <div class="g-book-top"><span class="g-book-name">${name}</span><span class="g-book-date">${when}</span></div>
        <div class="g-book-formula">${formula}</div>
    </div>`;
}

// What opens when a month is clicked: the same two boxes for that month, the
// month total as a sum, then each booking.
function gMonthDetail(s) {
    const n = gNorm(s);
    const sum = (n.pkgCount && n.cusCount)
        ? `<span style="color:#7c3aed;">${gFmt(n.salary)}</span> + <span style="color:#0e7490;">${gFmt(n.earning)}</span> = <strong>${gFmt(n.total)}</strong>`
        : `<strong>${gFmt(n.total)}</strong>`;
    return `
    <div class="g-month-body">
        ${gTiles(n)}
        <div class="g-sumtotal"><span>Total Salary/Earnings</span><span>${sum}</span></div>
        <div class="g-sec">Bookings</div>
        ${(s.bookings ?? []).map(gBookingCard).join('')}
    </div>`;
}

// One month in the Monthly Earnings list (click to expand).
function gMonthRow(s) {
    const cid = 'guideMonth_' + s.year + '_' + s.month;
    const paid = !!s.is_paid;
    return `
    <div class="g-month">
        <div class="g-month-head collapsed" role="button" data-bs-toggle="collapse" data-bs-target="#${cid}" aria-expanded="false" aria-controls="${cid}">
            <div class="d-flex align-items-center gap-2">
                <span class="g-chev"><i class="bi bi-chevron-right"></i></span>
                <div>
                    <div class="g-month-name">${gEsc(s.month_name)}</div>
                    <div class="g-month-sub">${s.total_bookings} tour${s.total_bookings != 1 ? 's' : ''}</div>
                </div>
            </div>
            <div class="text-end">
                <div class="g-month-total">${gFmt(s.total_earnings)}</div>
                <span class="g-pill ${paid ? 'paid' : 'pending'}">${paid ? 'Paid' : 'Pending'}</span>
            </div>
        </div>
        <div class="g-month-mid">${gBar(s.salary, s.earning, true)}</div>
        <div class="g-month-legend">
            <span><i class="g-dot" style="background:#7c3aed;"></i>Salary <b>${gFmt(s.salary)}</b></span>
            <span><i class="g-dot" style="background:#0e7490;"></i>Earning <b>${gFmt(s.earning)}</b></span>
        </div>
        <div class="collapse" id="${cid}">${gMonthDetail(s)}</div>
    </div>`;
}

// ── Compact pagination control builder — shared by ratings/bookings ──
function buildGuidePagination(containerId, currentPage, lastPage, onGoto) {
    const el = document.getElementById(containerId);
    if (lastPage <= 1) { el.innerHTML = ''; return; }
    let html = '<div class="d-flex align-items-center gap-1">';
    html += `<button type="button" class="btn btn-sm btn-light" style="border:1px solid #f0e4dc;padding:2px 8px;" ${currentPage <= 1 ? 'disabled' : ''} data-page="${currentPage - 1}"><i class="bi bi-chevron-left" style="font-size:.7rem;"></i></button>`;
    html += `<span class="small mx-1" style="color:#9b7b6e;">${currentPage} / ${lastPage}</span>`;
    html += `<button type="button" class="btn btn-sm btn-light" style="border:1px solid #f0e4dc;padding:2px 8px;" ${currentPage >= lastPage ? 'disabled' : ''} data-page="${currentPage + 1}"><i class="bi bi-chevron-right" style="font-size:.7rem;"></i></button>`;
    html += '</div>';
    el.innerHTML = html;
    el.querySelectorAll('button[data-page]').forEach(btn => {
        btn.addEventListener('click', () => onGoto(parseInt(btn.dataset.page, 10)));
    });
}

// ── Ratings — paginated + searchable, with expand for long comments ──
let guideRatingsSearchTerm = '';
let guideRatingsCurrentPage = 1;
function loadGuideRatings(page, search) {
    if (search !== undefined) guideRatingsSearchTerm = search;
    guideRatingsCurrentPage = page;
    const box = document.getElementById('guideRatings');
    box.style.opacity = '0.5';
    const url = new URL(guideRatingsUrl.replace('__ID__', currentGuideId), window.location.origin);
    url.searchParams.set('page', page);
    if (guideRatingsSearchTerm) url.searchParams.set('search', guideRatingsSearchTerm);

    fetch(url)
        .then(r => r.json())
        .then(data => {
            box.innerHTML = data.data.length
                ? data.data.map((r, i) => {
                    const rid = `gr_${page}_${i}`;
                    const long = r.comment && r.comment.length > 60;
                    return `
                    <div class="px-2 py-1" style="border-bottom:1px solid #f0e4dc;">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-semibold" style="color:#2d1f1c;font-size:.78rem;">${r.tourist_name}</span>
                            <span class="d-flex align-items-center gap-1">
                                <span>${[1,2,3,4,5].map(i=>`<i class="bi bi-star-fill" style="font-size:10px;color:${i<=r.rating?'#e8a13d':'#f0e4dc'};"></i>`).join('')}</span>
                                <button type="button" class="btn p-0 d-inline-flex align-items-center justify-content-center guide-review-delete-btn" title="Delete review" onclick="deleteGuideRating(this, '${r.id}')">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center" style="font-size:.66rem;color:#9b7b6e;">
                            <span>${r.package_name}</span><span>${r.created_at}</span>
                        </div>
                        ${r.comment ? `
                        <div id="${rid}_snippet" class="fst-italic" style="color:#5c4038;font-size:.74rem;line-height:1.3;max-height:${long ? '1.3em' : 'none'};overflow:hidden;">"${r.comment}"</div>
                        ${long ? `<button type="button" class="btn btn-link btn-sm p-0" style="font-size:.64rem;line-height:1;" onclick="guideReviewToggle('${rid}')" id="${rid}_toggle">Show more</button>` : ''}
                        ` : ''}
                    </div>`;
                }).join('')
                : `<div class="text-center py-4" style="color:#9b7b6e;">${guideRatingsSearchTerm ? 'No reviews match your search.' : 'No ratings yet.'}</div>`;
            buildGuidePagination('guideRatingsPagination', data.current_page, data.last_page, (p) => loadGuideRatings(p));
        })
        .catch(() => { box.innerHTML = '<div class="text-center py-4" style="color:#dc3545;">Failed to load reviews.</div>'; })
        .finally(() => { box.style.opacity = '1'; });
}

function guideReviewToggle(id) {
    const snippet = document.getElementById(id + '_snippet');
    const toggle  = document.getElementById(id + '_toggle');
    if (!snippet) return;
    const expanded = snippet.style.maxHeight === 'none';
    snippet.style.maxHeight = expanded ? '1.3em' : 'none';
    if (toggle) toggle.textContent = expanded ? 'Show more' : 'Show less';
}

let pendingDeleteReview = null;

function deleteGuideRating(btn, ratingId) {
    pendingDeleteReview = { btn, ratingId };
    new bootstrap.Modal(document.getElementById('deleteReviewConfirmModal')).show();
}

document.getElementById('deleteReviewConfirmBtn').addEventListener('click', function() {
    if (!pendingDeleteReview) return;
    const { btn, ratingId } = pendingDeleteReview;
    const confirmBtn = this;
    const cancelBtn  = document.querySelector('#deleteReviewConfirmModal [data-bs-dismiss="modal"]');

    // Spinner shown INSIDE the confirmation modal itself, which stays
    // open until the request finishes — rather than closing immediately
    // and only spinning the small row-level trash icon.
    const originalConfirmHtml = confirmBtn.innerHTML;
    confirmBtn.disabled = true;
    cancelBtn.disabled  = true;
    confirmBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Deleting...';

    // FIX: built directly here (matching the pkg-avail-toggle pattern
    // already used elsewhere in this file) instead of the previous
    // route()-with-placeholder JS string, which was producing a broken
    // URL — the DELETE request was landing on this page's own URL
    // instead of the ratings endpoint.
    fetch(`/admin/tour-guides/ratings/${ratingId}`, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    })
    .then(async res => ({ ok: res.ok, json: await res.json().catch(() => null) }))
    .then(({ ok, json }) => {
        if (ok) {
            bootstrap.Modal.getInstance(document.getElementById('deleteReviewConfirmModal')).hide();
            loadGuideRatings(guideRatingsCurrentPage);
        } else {
            alert(json?.message || 'Failed to delete review.');
        }
    })
    .catch(() => {
        alert('Network error. Please try again.');
    })
    .finally(() => {
        confirmBtn.disabled = false;
        cancelBtn.disabled  = false;
        confirmBtn.innerHTML = originalConfirmHtml;
        pendingDeleteReview = null;
    });
});

document.getElementById('guideRatingsSearchBtn').addEventListener('click', () => {
    loadGuideRatings(1, document.getElementById('guideRatingsSearch').value.trim());
});
document.getElementById('guideRatingsSearch').addEventListener('keydown', (e) => {
    if (e.key === 'Enter') { e.preventDefault(); loadGuideRatings(1, e.target.value.trim()); }
});

// ── Bookings — paginated + searchable, compact rows ──
let guideBookingsSearchTerm = '';
function loadGuideBookings(page, search) {
    if (search !== undefined) guideBookingsSearchTerm = search;
    const tbody = document.getElementById('guideBookings');
    tbody.style.opacity = '0.5';
    const url = new URL(guideBookingsUrl.replace('__ID__', currentGuideId), window.location.origin);
    url.searchParams.set('page', page);
    if (guideBookingsSearchTerm) url.searchParams.set('search', guideBookingsSearchTerm);

    const sb = {
        pending:   ['rgba(232,161,61,.12)', '#b8860b'],
        accepted:  ['rgba(13,148,136,.1)',  '#0d9488'],
        completed: ['rgba(13,148,136,.1)',  '#0d9488'],
        rejected:  ['rgba(220,53,69,.1)',   '#dc3545'],
        cancelled: ['rgba(155,123,110,.12)','#9b7b6e'],
    };

    fetch(url)
        .then(r => r.json())
        .then(data => {
            tbody.innerHTML = data.data.length
                ? data.data.map(b => {
                    const c = sb[b.status] ?? ['rgba(155,123,110,.12)', '#9b7b6e'];
                    const label = b.status === 'pending_confirmation'
                        ? '<span class="badge rounded-pill" style="background:rgba(124,58,237,.1);color:#7c3aed;font-size:.68rem;">Confirming</span>'
                        : `<span class="badge rounded-pill" style="background:${c[0]};color:${c[1]};font-size:.68rem;">${b.status.replace('_',' ').replace(/\b\w/g,l=>l.toUpperCase())}</span>`;
                    return `
                    <tr>
                        <td class="ps-4 py-2" style="color:#2d1f1c;">${b.tourist_name}</td>
                        <td class="py-2" style="color:#5c4038;">${b.booking_type === 'custom'
                            ? '<span class="badge rounded-pill" style="background:rgba(14,116,144,.1);color:#0e7490;font-size:.68rem;">Custom Booking</span>'
                              + '<div style="font-size:.68rem;color:#9b7b6e;margin-top:2px;">' + gPlacesShort(b.places) + '</div>'
                            : b.booking_label}</td>
                        <td class="py-2" style="color:#5c4038;">${b.booking_date??'—'}</td>
                        <td class="py-2" style="color:#5c4038;">${b.group_size} pax</td>
                        <td class="py-2 fw-semibold" style="color:#e85d4f;">₱${Number(b.total_price).toLocaleString('en-PH',{minimumFractionDigits:2})}</td>
                        <td class="pe-4 py-2">${label}</td>
                    </tr>`;
                }).join('')
                : `<tr><td colspan="6" class="text-center py-4" style="color:#9b7b6e;">${guideBookingsSearchTerm ? 'No bookings match your search.' : 'No bookings yet.'}</td></tr>`;
            buildGuidePagination('guideBookingsPagination', data.current_page, data.last_page, (p) => loadGuideBookings(p));
        })
        .catch(() => { tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4" style="color:#dc3545;">Failed to load bookings.</td></tr>'; })
        .finally(() => { tbody.style.opacity = '1'; });
}

document.getElementById('guideBookingsSearchBtn').addEventListener('click', () => {
    loadGuideBookings(1, document.getElementById('guideBookingsSearch').value.trim());
});
document.getElementById('guideBookingsSearch').addEventListener('keydown', (e) => {
    if (e.key === 'Enter') { e.preventDefault(); loadGuideBookings(1, e.target.value.trim()); }
});

document.getElementById('backToGuides').addEventListener('click', function() {
    bootstrap.Modal.getInstance(document.getElementById('guideDetailModal')).hide();
    new bootstrap.Modal(document.getElementById('guidesModal')).show();
});
</script>
@endpush

@endsection