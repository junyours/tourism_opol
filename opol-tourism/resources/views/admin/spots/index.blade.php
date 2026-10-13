@extends('layouts.app')

@section('title', 'Tourist Spots - Admin')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">
        <div class="container-fluid py-4">

            <!-- Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2 class="mb-1">Tourist Attractions</h2>
                    <p class="text-muted mb-0">Manage tourist destinations in Opol</p>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary" onclick="openArchivedModal()">
                        <i class="bi bi-archive"></i> Archived (<span id="archivedCount">{{ $stats['archived'] }}</span>)
                    </button>
                    <a href="{{ route('admin.spots.create') }}" class="btn btn-primary">
                        <i class="bi bi-plus-circle"></i> Add New Attraction
                    </a>
                </div>
            </div>

            <!-- Stat pills — 3 columns x 2 rows -->
            <style>
                .stat-pill {
                    transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease;
                    cursor: default;
                }
                .stat-pill:hover {
                    transform: translateY(-3px);
                    box-shadow: 0 6px 14px rgba(0,0,0,.09);
                }
            </style>
            <div class="row g-2 mb-4">
                <div class="col-4">
                    <div class="stat-pill d-flex align-items-center gap-2 px-3 py-2 justify-content-center" style="background:rgba(13,110,253,.07);border:1px solid rgba(13,110,253,.25);border-radius:999px;">
                        <i class="bi bi-geo-alt" style="color:#0d6efd;font-size:.9rem;"></i>
                        <span class="small" style="color:#5c6370;">Total Attractions</span>
                        <span class="fw-bold" style="font-size:.95rem;color:#0d6efd;">{{ $stats['total'] }}</span>
                    </div>
                </div>
                <div class="col-4">
                    <div class="stat-pill d-flex align-items-center gap-2 px-3 py-2 justify-content-center" style="background:rgba(13,202,240,.08);border:1px solid rgba(13,202,240,.3);border-radius:999px;">
                        <i class="bi bi-eye" style="color:#0dcaf0;font-size:.9rem;"></i>
                        <span class="small" style="color:#5c6370;">Total Visits</span>
                        <span class="fw-bold" id="liveVisitsCount" style="font-size:.95rem;color:#0dcaf0;">{{ number_format($totalVisits ?? 0) }}</span>
                    </div>
                </div>
                <div class="col-4">
                    <div class="stat-pill d-flex align-items-center gap-2 px-3 py-2 justify-content-center" style="background:rgba(255,193,7,.1);border:1px solid rgba(255,193,7,.35);border-radius:999px;">
                        <i class="bi bi-star-fill" style="color:#e0a800;font-size:.9rem;"></i>
                        <span class="small" style="color:#5c6370;">Avg. Rating</span>
                        <span class="fw-bold" style="font-size:.95rem;color:#c69500;">{{ number_format($averageRating ?? 0, 1) }}</span>
                    </div>
                </div>
                <div class="col-4">
                    <div class="stat-pill d-flex align-items-center gap-2 px-3 py-2 justify-content-center" style="background:rgba(111,66,193,.07);border:1px solid rgba(111,66,193,.25);border-radius:999px;">
                        <i class="bi bi-chat-square-text" style="color:#6f42c1;font-size:.9rem;"></i>
                        <span class="small" style="color:#5c6370;">Total Reviews</span>
                        <span class="fw-bold" style="font-size:.95rem;color:#6f42c1;">{{ $totalReviews ?? 0 }}</span>
                    </div>
                </div>
                @if(isset($mostPopularSpot))
                <div class="col-4">
                    <div class="stat-pill d-flex align-items-center gap-2 px-3 py-2 justify-content-center" style="background:rgba(220,53,69,.06);border:1px solid rgba(220,53,69,.25);border-radius:999px;">
                        <i class="bi bi-trophy" style="color:#dc3545;font-size:.9rem;flex-shrink:0;"></i>
                        <span class="small flex-shrink-0" style="color:#5c6370;">Most Popular:</span>
                        <span class="fw-bold text-truncate" style="font-size:.85rem;color:#dc3545;">{{ $mostPopularSpot->name ?? 'No visits yet' }}</span>
                    </div>
                </div>
                @endif
                @if(isset($highestRatedSpot))
                <div class="col-4">
                    <div class="stat-pill d-flex align-items-center gap-2 px-3 py-2 justify-content-center" style="background:rgba(25,135,84,.07);border:1px solid rgba(25,135,84,.25);border-radius:999px;">
                        <i class="bi bi-star" style="color:#198754;font-size:.9rem;flex-shrink:0;"></i>
                        <span class="small flex-shrink-0" style="color:#5c6370;">Highest Rated:</span>
                        <span class="fw-bold text-truncate" style="font-size:.85rem;color:#198754;">{{ $highestRatedSpot->name ?? 'No ratings yet' }}</span>
                    </div>
                </div>
                @endif
            </div>

            <!-- Flash Messages -->
            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle me-2"></i>{{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if(session('error'))
                <div class="alert alert-warning alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle me-2"></i>{{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            <!-- Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" action="{{ route('admin.spots.index') }}" id="filterForm">
                        <input type="hidden" name="page" value="1">

                        <div class="row g-3 align-items-end">
                            <div class="col-md-4">
                                <div class="input-group">
                                    <input type="text" name="search" class="form-control"
                                           placeholder="Search Attractions..."
                                           value="{{ request('search') }}"
                                           id="searchInput">
                                    <button type="submit" class="btn btn-primary" id="searchBtn">
                                        <i class="bi bi-search"></i>
                                    </button>
                                    @if(request('search'))
                                        <a href="{{ route('admin.spots.index', array_merge(request()->except('search', 'page'), [])) }}"
                                           class="btn btn-outline-secondary" title="Clear search">
                                            <i class="bi bi-x-lg"></i>
                                        </a>
                                    @endif
                                </div>
                            </div>

                            <div class="col-md-3">
                                <select name="category" class="form-select auto-filter">
                                    <option value="">All Categories</option>
                                    @foreach($categories as $category)
                                        <option value="{{ $category->id }}"
                                            {{ request('category') == $category->id ? 'selected' : '' }}>
                                            {{ $category->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-3">
                                <select name="barangay_id" class="form-select auto-filter">
                                    <option value="">All Barangays</option>
                                    @foreach($barangays as $barangay)
                                        <option value="{{ $barangay->id }}"
                                            {{ request('barangay_id') == $barangay->id ? 'selected' : '' }}>
                                            {{ $barangay->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-2">
                                <select name="status" class="form-select auto-filter">
                                    <option value="">All Status</option>
                                    <option value="active"   {{ request('status') === 'active'   ? 'selected' : '' }}>Active</option>
                                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Inactive</option>
                                </select>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Active filter badges -->
            @if(request('search') || request('category') || request('barangay_id') || request('status'))
                <div class="mb-3 d-flex flex-wrap gap-2 align-items-center">
                    <span class="text-muted small">Active filters:</span>
                    @if(request('search'))
                        <span class="badge bg-secondary">Search: "{{ request('search') }}"</span>
                    @endif
                    @if(request('category'))
                        <span class="badge" style="background:rgba(13,110,253,.1);color:#0d6efd;">Category: {{ $categories->firstWhere('id', request('category'))?->name }}</span>
                    @endif
                    @if(request('barangay_id'))
                        <span class="badge" style="background:rgba(13,110,253,.1);color:#0d6efd;">Barangay: {{ $barangays->firstWhere('id', request('barangay_id'))?->name }}</span>
                    @endif
                    @if(request('status'))
                        <span class="badge text-capitalize" style="background:rgba(13,110,253,.1);color:#0d6efd;">Status: {{ request('status') }}</span>
                    @endif
                    <a href="{{ route('admin.spots.index') }}" class="text-danger small">Clear all</a>
                </div>
            @endif

            <!-- Spots Table -->
            <div class="card">
                <div class="card-body">
                    @if($spots->count() > 0)
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th style="width:30%">Name</th>
                                        <th>Barangay</th>
                                        <th>Category</th>
                                        <th>Status</th>
                                        <th>Total Visits</th>
                                        <th>Rating</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($spots as $spot)
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    @if($spot->image_url)
                                                        <img src="{{ $spot->image_url }}" alt="{{ $spot->name }}" loading="lazy" decoding="async" width="50" height="50"
                                                             style="width:50px;height:50px;object-fit:cover;border-radius:8px;margin-right:10px;">
                                                    @else
                                                        <div style="width:50px;height:50px;background:#f0f0f0;border-radius:8px;margin-right:10px;display:flex;align-items:center;justify-content:center;">
                                                            <i class="bi bi-image text-muted"></i>
                                                        </div>
                                                    @endif
                                                    <div>
                                                        <div class="fw-bold">{{ $spot->name }}</div>
                                                        <small class="text-muted">{{ Str::limit($spot->description, 50) }}</small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>{{ $spot->barangay?->name ?? 'N/A' }}</td>
                                            <td><span class="badge" style="background:rgba(13,110,253,.1);color:#0d6efd;font-weight:600;">{{ $spot->category->name ?? 'N/A' }}</span></td>
                                            <td>
                                                @if($spot->is_active)
                                                    <span class="badge bg-success">Active</span>
                                                @else
                                                    <span class="badge bg-secondary">Inactive</span>
                                                @endif
                                            </td>
                                            <td>
                                                <span class="live-visits" data-spot-id="{{ $spot->id }}">
                                                    {{ $spot->visits_count ?? 0 }}
                                                </span>
                                            </td>
                                            <td>
                                                @if(($spot->rating_avg ?? 0) > 0)
                                                    ⭐ {{ number_format(($spot->rating_avg ?? 0), 1) }}
                                                @else
                                                    <span class="text-muted">No reviews</span>
                                                @endif
                                            </td>
                                            <td>
                                                <div class="btn-group btn-group-sm">
                                                    <a href="{{ route('admin.spots.show', $spot->id) }}"
                                                       class="btn btn-outline-primary" title="View">
                                                        <i class="bi bi-eye"></i>
                                                    </a>
                                                    <a href="{{ route('admin.spots.edit', $spot->id) }}"
                                                       class="btn btn-outline-secondary" title="Edit">
                                                        <i class="bi bi-pencil"></i>
                                                    </a>
                                                    @if($spot->qr_code_data)
                                                        <button type="button" class="btn btn-outline-success" title="Download QR"
                                                            onclick="openQRPosterFromIndex(
                                                                '{{ $spot->id }}',
                                                                '{{ addslashes($spot->name) }}',
                                                                '{{ addslashes($spot->category->name ?? 'N/A') }}',
                                                                '{{ addslashes($spot->barangay?->name ?? 'N/A') }}',
                                                                '{{ $spot->qr_code_url }}'
                                                            )">
                                                            <i class="bi bi-qr-code"></i>
                                                        </button>
                                                    @endif
                                                    <button type="button" class="btn btn-outline-danger" title="Archive"
                                                            onclick="confirmArchive('{{ $spot->id }}', '{{ addslashes($spot->name) }}', this)">
                                                        <i class="bi bi-archive"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="mt-3">
                            {{ $spots->appends(request()->query())->links() }}
                        </div>
                    @else
                        <div class="text-center py-5">
                            <i class="bi bi-geo-alt display-1 text-muted mb-3"></i>
                            <h5>No tourist spots found</h5>
                            <p class="text-muted">
                                @if(request('search') || request('category') || request('barangay_id') || request('status'))
                                    No spots match your current filters.
                                    <a href="{{ route('admin.spots.index') }}">Clear all filters</a>
                                @else
                                    Get started by adding your first tourist spot!
                                @endif
                            </p>
                            @if(!request('search') && !request('category'))
                                <a href="{{ route('admin.spots.create') }}" class="btn btn-primary mt-2">
                                    <i class="bi bi-plus-circle"></i> Add First Spot
                                </a>
                            @endif
                        </div>
                    @endif
                </div>
            </div>

        </div>
    </div>
</div>

{{-- TOAST --}}
<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index:9999;">
    <div id="appToast" class="toast align-items-center border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body d-flex align-items-center gap-2">
                <i id="toastIcon" class="bi"></i>
                <span id="toastMessage"></span>
            </div>
            <button type="button" class="btn-close me-2 m-auto" id="toastClose" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

{{-- CONFIRMATION MODAL --}}
<div class="modal fade" id="confirmationModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="confirmationModalTitle">Confirm Action</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="confirmationModalBody">Are you sure?</div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmActionBtn">Confirm</button>
            </div>
        </div>
    </div>
</div>

{{-- ARCHIVED SPOTS MODAL --}}
<div class="modal fade" id="archivedModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px;overflow:hidden;">
            <div class="modal-header border-0 px-4 pt-4 pb-3" style="background:linear-gradient(135deg,#1a1a2e 0%,#16213e 100%);">
                <div>
                    <h5 class="modal-title text-white mb-0 d-flex align-items-center gap-2">
                        <span style="background:rgba(255,255,255,0.1);padding:6px 10px;border-radius:8px;">🗃️</span>
                        Archived Tourist Spots
                    </h5>
                    <p class="text-white-50 small mb-0 mt-1">Restore spots to make them visible to tourists again</p>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="px-4 py-3" style="background:#f8f9fc;border-bottom:1px solid #eee;">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white border-end-0">
                        <i class="bi bi-search text-muted"></i>
                    </span>
                    <input type="text" id="archivedSearch" class="form-control border-start-0 ps-0"
                           placeholder="Filter archived spots..." style="box-shadow:none;">
                </div>
                <div class="d-flex justify-content-between align-items-center mt-2">
                    <small class="text-muted" id="archivedResultCount"></small>
                    <small class="text-muted">{{ $stats['archived'] }} total archived</small>
                </div>
            </div>
            <div class="modal-body p-0" id="archivedContent" style="min-height:300px;max-height:500px;overflow-y:auto;">
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="text-muted mt-3 mb-0">Loading archived spots...</p>
                </div>
            </div>
            <div class="modal-footer border-0 px-4 py-3" style="background:#f8f9fc;">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- QR POSTER MODAL --}}
<div class="modal fade" id="qrPosterModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-body p-0">
                <div id="qrPoster" style="background:#fff;padding:40px 32px;text-align:center;font-family:'Segoe UI',sans-serif;">
                    <div style="margin-bottom:8px;">
                        <span style="font-size:0.75rem;letter-spacing:3px;text-transform:uppercase;color:#888;font-weight:600;">Opol Tourism</span>
                    </div>
                    <h2 id="posterSpotName" style="font-size:1.6rem;font-weight:800;color:#1a1a2e;margin:0 0 4px 0;line-height:1.2;"></h2>
                    <div style="margin-bottom:24px;">
                        <span id="posterSpotCategory" style="display:inline-block;background:#f0f4ff;color:#4a6fa5;font-size:0.75rem;font-weight:600;padding:3px 10px;border-radius:20px;margin-right:4px;"></span>
                        <span style="display:inline-block;background:#f0fff4;color:#2d6a4f;font-size:0.75rem;font-weight:600;padding:3px 10px;border-radius:20px;">
                            📍 Brgy. <span id="posterSpotBarangay"></span>
                        </span>
                    </div>
                    <div style="width:40px;height:3px;background:linear-gradient(90deg,#667eea,#764ba2);margin:0 auto 24px;border-radius:2px;"></div>
                    <div style="display:inline-block;padding:16px;border:2px solid #f0f0f0;border-radius:12px;margin-bottom:24px;background:#fff;">
                        <img id="posterQRImage" src="" style="width:200px;height:200px;display:block;">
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
                <button type="button" class="btn btn-success px-4" onclick="downloadQRPoster()">
                    <i class="bi bi-download"></i> Download
                </button>
            </div>
        </div>
    </div>
</div>

<script>
const CSRF = '{{ csrf_token() }}';

function jsonFetch(url, method, body) {
    return fetch(url, {
        method: method || 'GET',
        headers: {
            'X-CSRF-TOKEN':     CSRF,
            'Accept':           'application/json',
            'Content-Type':     'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: body ? JSON.stringify(body) : undefined,
    }).then(function (res) {
        return res.json().then(function (data) {
            if (!res.ok) throw data;
            return data;
        });
    });
}

function showToast(type, message) {
    const toastEl  = document.getElementById('appToast');
    const iconEl   = document.getElementById('toastIcon');
    const msgEl    = document.getElementById('toastMessage');
    const closeBtn = document.getElementById('toastClose');

    toastEl.className = 'toast align-items-center border-0';

    if (type === 'success') {
        toastEl.classList.add('bg-success', 'text-white');
        iconEl.className   = 'bi bi-check-circle-fill';
        closeBtn.className = 'btn-close btn-close-white me-2 m-auto';
    } else if (type === 'warning') {
        toastEl.classList.add('bg-warning', 'text-dark');
        iconEl.className   = 'bi bi-exclamation-triangle-fill';
        closeBtn.className = 'btn-close me-2 m-auto';
    } else {
        toastEl.classList.add('bg-secondary', 'text-white');
        iconEl.className   = 'bi bi-info-circle-fill';
        closeBtn.className = 'btn-close btn-close-white me-2 m-auto';
    }

    msgEl.textContent = message;
    bootstrap.Toast.getOrCreateInstance(toastEl, { delay: 3500 }).show();
}

let pendingArchiveData = null;

function showConfirmDialog(title, message, btnText, callback) {
    const modal = new bootstrap.Modal(document.getElementById('confirmationModal'));
    document.getElementById('confirmationModalTitle').innerText = title;
    document.getElementById('confirmationModalBody').innerHTML  = message;

    const old = document.getElementById('confirmActionBtn');
    const btn = old.cloneNode(true);
    old.parentNode.replaceChild(btn, old);
    btn.innerText = btnText || 'Confirm';
    btn.addEventListener('click', function () { modal.hide(); callback && callback(); });
    modal.show();
}

function confirmArchive(id, name, btn) {
    pendingArchiveData = { id, name, btn };
    showConfirmDialog(
        'Archive Tourist Spot',
        `Are you sure you want to archive <strong>${escapeHtml(name)}</strong>?<br>This spot will be moved to the archived list.`,
        'Yes, Archive',
        executeArchive
    );
}

function executeArchive() {
    if (!pendingArchiveData) return;
    const { id, btn } = pendingArchiveData;
    pendingArchiveData = null;

    const row  = btn.closest('tr');
    const orig = btn.innerHTML;
    btn.disabled  = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

    jsonFetch(`/admin/spots/${id}/archive`, 'POST', { _method: 'DELETE' })
        .then(function (data) {
            if (data.success) {
                row.style.transition = 'opacity 0.4s';
                row.style.opacity    = '0';
                setTimeout(function () { row.remove(); }, 400);
                updateArchivedCount(+1);
                showToast('success', 'Spot archived successfully.');
                setTimeout(function () { location.reload(); }, 3800);
            } else {
                showToast('warning', data.message || 'Failed to archive spot.');
                btn.disabled  = false;
                btn.innerHTML = orig;
            }
        })
        .catch(function () {
            showToast('warning', 'An error occurred while archiving. Please try again.');
            btn.disabled  = false;
            btn.innerHTML = orig;
        });
}

function restoreSpot(spotId, btn) {
    btn.disabled  = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

    jsonFetch(`/admin/spots/${spotId}/restore`, 'PUT')
        .then(function (data) {
            if (data.success) {
                const el = document.getElementById('archived-spot-' + spotId);
                if (el) {
                    el.style.transition = 'all 0.3s';
                    el.style.opacity    = '0';
                    el.style.transform  = 'translateX(20px)';
                    setTimeout(function () {
                        el.remove();
                        allArchivedSpots = allArchivedSpots.filter(function (s) { return s.id != spotId; });
                        var c = allArchivedSpots.length;
                        document.getElementById('archivedResultCount').textContent =
                            c + ' spot' + (c !== 1 ? 's' : '') + ' found';
                        if (c === 0) renderArchivedSpots([]);
                    }, 300);
                }
                updateArchivedCount(-1);
                showToast('success', 'Spot restored and now visible to tourists!');
                setTimeout(function () { location.reload(); }, 3800);
            } else {
                showToast('warning', 'Failed to restore spot. Please try again.');
                btn.disabled  = false;
                btn.innerHTML = '<i class="bi bi-arrow-counterclockwise"></i> <span>Restore</span>';
            }
        })
        .catch(function () {
            showToast('warning', 'An error occurred. Please try again.');
            btn.disabled  = false;
            btn.innerHTML = '<i class="bi bi-arrow-counterclockwise"></i> <span>Restore</span>';
        });
}

function refreshLiveVisits() {
    jsonFetch('{{ route('admin.spots.index') }}?live_visits=1')
        .then(function (data) {
            if (data.totalVisits !== undefined) {
                document.getElementById('liveVisitsCount').textContent =
                    Number(data.totalVisits).toLocaleString();
            }
            if (data.spotVisits) {
                document.querySelectorAll('.live-visits').forEach(function (el) {
                    var sid = el.dataset.spotId;
                    if (data.spotVisits[sid] !== undefined) el.textContent = data.spotVisits[sid];
                });
            }
        })
        .catch(function () {});
}
setInterval(refreshLiveVisits, 30000);

var archivedModal;
var allArchivedSpots = [];

function openArchivedModal() {
    if (!archivedModal) archivedModal = new bootstrap.Modal(document.getElementById('archivedModal'));
    archivedModal.show();
    loadArchivedSpots();
}

function loadArchivedSpots() {
    document.getElementById('archivedContent').innerHTML =
        '<div class="text-center py-5"><div class="spinner-border text-primary" role="status"></div>' +
        '<p class="text-muted mt-3 mb-0">Loading archived spots...</p></div>';
    document.getElementById('archivedResultCount').textContent = '';

    jsonFetch('{{ route('admin.spots.archived') }}')
        .then(function (data) {
            allArchivedSpots = data.spots || [];
            renderArchivedSpots(allArchivedSpots);
        })
        .catch(function () {
            document.getElementById('archivedContent').innerHTML =
                '<div class="text-center py-5 text-danger">' +
                '<i class="bi bi-exclamation-triangle display-4 mb-3 d-block"></i>' +
                '<p class="mb-0">Failed to load archived spots.</p>' +
                '<button class="btn btn-sm btn-outline-danger mt-3" onclick="loadArchivedSpots()">' +
                '<i class="bi bi-arrow-clockwise me-1"></i> Retry</button></div>';
        });
}

document.getElementById('archivedSearch').addEventListener('input', function () {
    var q = this.value.toLowerCase().trim();
    var filtered = q
        ? allArchivedSpots.filter(function (s) {
            return s.name.toLowerCase().includes(q) ||
                   (s.barangay || '').toLowerCase().includes(q) ||
                   (s.category || '').toLowerCase().includes(q);
          })
        : allArchivedSpots;
    renderArchivedSpots(filtered);
});

function renderArchivedSpots(spots) {
    var content = document.getElementById('archivedContent');
    var countEl = document.getElementById('archivedResultCount');
    countEl.textContent = spots.length + ' spot' + (spots.length !== 1 ? 's' : '') + ' found';

    if (!spots.length) {
        content.innerHTML =
            '<div class="text-center py-5">' +
            '<div style="font-size:3rem;opacity:0.3;margin-bottom:12px;">🗃️</div>' +
            '<h6 class="text-muted">No archived spots found</h6>' +
            '<p class="text-muted small mb-0">Try a different search term or all spots are active!</p></div>';
        return;
    }

    var html = '<div class="archived-list">';
    spots.forEach(function (spot, i) {
        // ✅ Show image thumbnail if available, fallback to placeholder icon
        var thumb = spot.image_url
            ? '<img src="' + escapeHtml(spot.image_url) + '" alt="' + escapeHtml(spot.name) + '" class="archived-thumb">'
            : '<div class="archived-thumb archived-thumb-empty"><i class="bi bi-image"></i></div>';

        html +=
            '<div class="archived-item" id="archived-spot-' + spot.id + '" style="animation-delay:' + (i * 40) + 'ms">' +
            '<div class="archived-item-body">' +
            thumb +
            '<div class="archived-item-info flex-grow-1">' +
            '<div class="archived-item-name">' + escapeHtml(spot.name) + '</div>' +
            '<div class="archived-item-meta">' +
            '<span><i class="bi bi-geo-alt"></i> ' + escapeHtml(spot.barangay) + '</span>' +
            '<span><i class="bi bi-tag"></i> ' + escapeHtml(spot.category || 'N/A') + '</span>' +
            '<span><i class="bi bi-calendar3"></i> ' + escapeHtml(spot.archived_at) + '</span>' +
            '</div>' +
            '</div>' +
            '<div class="archived-item-actions">' +
            '<button onclick="restoreSpot(\'' + spot.id + '\', this)" class="btn btn-sm btn-restore">' +
            '<i class="bi bi-arrow-counterclockwise"></i> <span>Restore</span></button>' +
            '</div></div></div>';
    });
    html += '</div>';
    content.innerHTML = html;
}

function updateArchivedCount(delta) {
    var el = document.getElementById('archivedCount');
    if (el) el.textContent = Math.max(0, parseInt(el.textContent || '0') + delta);
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/[&<>"']/g, function (m) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
    });
}

function openQRPosterFromIndex(id, name, category, barangay, qrUrl) {
    document.getElementById('posterSpotName').textContent     = name;
    document.getElementById('posterSpotCategory').textContent = category;
    document.getElementById('posterSpotBarangay').textContent = barangay;
    document.getElementById('posterQRImage').src              = qrUrl;
    new bootstrap.Modal(document.getElementById('qrPosterModal')).show();
}
function downloadQRPoster() { window.print(); }

document.querySelectorAll('.auto-filter').forEach(function (select) {
    select.addEventListener('change', function () {
        select.style.opacity = '0.6';
        document.querySelector('#filterForm input[name="page"]').value = '1';
        document.getElementById('filterForm').submit();
        select.disabled = true;
    });
});

document.getElementById('filterForm').addEventListener('submit', function () {
    var btn = document.getElementById('searchBtn');
    if (btn && !btn.disabled) {
        btn.disabled  = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>';
    }
});
</script>

<style>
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
.stat-card {
    background: white; border-radius: 12px; padding: 1rem;
    box-shadow: 0 1px 3px rgba(0,0,0,.1);
    transition: transform .2s, box-shadow .2s;
}
.stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 6px rgba(0,0,0,.1); }
.bg-purple  { background-color: #6f42c1 !important; }
.text-purple { color: #6f42c1 !important; }
.icon {
    width: 48px; height: 48px; display: flex; align-items: center;
    justify-content: center; border-radius: 12px; font-size: 1.5rem; flex-shrink: 0;
}
.auto-filter:disabled { cursor: wait; }
.archived-list { padding: 12px; display: flex; flex-direction: column; gap: 8px; }
.archived-item {
    background: #fff; border: 1px solid #eef0f4; border-radius: 12px;
    overflow: hidden; animation: fadeSlideIn .25s ease both;
    transition: border-color .2s, box-shadow .2s;
}
.archived-item:hover { border-color: #d0d7e8; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
@keyframes fadeSlideIn {
    from { opacity: 0; transform: translateY(8px); }
    to   { opacity: 1; transform: translateY(0); }
}
.archived-item-body { display: flex; align-items: center; gap: 12px; padding: 12px 16px; }

/* ✅ Thumbnail styles */
.archived-thumb {
    width: 56px; height: 56px; object-fit: cover;
    border-radius: 10px; flex-shrink: 0;
    border: 1px solid #eef0f4;
}
.archived-thumb-empty {
    width: 56px; height: 56px; flex-shrink: 0;
    border-radius: 10px; background: #f4f5f8;
    border: 1px solid #eef0f4;
    display: flex; align-items: center; justify-content: center;
    color: #c0c4cc; font-size: 1.3rem;
}

.archived-item-name { font-weight: 600; color: #1a1a2e; font-size: .95rem; margin-bottom: 4px; }
.archived-item-meta { display: flex; flex-wrap: wrap; gap: 10px; font-size: .75rem; color: #888; }
.archived-item-meta span { display: flex; align-items: center; gap: 3px; }
.archived-item-actions { flex-shrink: 0; display: flex; align-items: center; margin-left: auto; }
.btn-restore {
    background: #f0fdf4; border: 1px solid #bbf7d0; color: #16a34a;
    border-radius: 8px; padding: 6px 14px; font-size: .8rem; font-weight: 600;
    display: flex; align-items: center; gap: 5px; white-space: nowrap; transition: all .15s;
}
.btn-restore:hover:not(:disabled) { background: #16a34a; color: #fff; border-color: #16a34a; }
.btn-restore:disabled { opacity: .6; cursor: not-allowed; }
#archivedSearch:focus { box-shadow: none; border-color: #ced4da; }
</style>
@endsection