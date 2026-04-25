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
                    <h2 class="mb-1">🏝️ Tourist Spots</h2>
                    <p class="text-muted mb-0">Manage tourist destinations in Opol</p>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary" onclick="openArchivedModal()">
                        <i class="bi bi-archive"></i> Archived (<span id="archivedCount">{{ $stats['archived'] }}</span>)
                    </button>
                    <a href="{{ route('admin.spots.create') }}" class="btn btn-primary">
                        <i class="bi bi-plus-circle"></i> Add New Spot
                    </a>
                </div>
            </div>

            <!-- Stats Cards - Row 1 -->
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="stat-card">
                        <div class="d-flex align-items-center">
                            <div class="icon bg-primary bg-opacity-10 text-primary me-3">
                                <i class="bi bi-geo-alt"></i>
                            </div>
                            <div>
                                <div class="h3 mb-0">{{ $stats['total'] }}</div>
                                <div class="text-muted small">Total Spots</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card">
                        <div class="d-flex align-items-center">
                            <div class="icon bg-info bg-opacity-10 text-info me-3">
                                <i class="bi bi-eye"></i>
                            </div>
                            <div>
                                <div class="h3 mb-0">{{ number_format($totalVisits ?? 0) }}</div>
                                <div class="text-muted small">Total Visits</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card">
                        <div class="d-flex align-items-center">
                            <div class="icon bg-warning bg-opacity-10 text-warning me-3">
                                <i class="bi bi-star-fill"></i>
                            </div>
                            <div>
                                <div class="h3 mb-0">{{ number_format($averageRating ?? 0, 1) }}</div>
                                <div class="text-muted small">Avg. Rating</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Stats Cards - Row 2 (Performance Metrics) -->
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="stat-card">
                        <div class="d-flex align-items-center">
                            <div class="icon bg-danger bg-opacity-10 text-danger me-3">
                                <i class="bi bi-trophy"></i>
                            </div>
                            <div class="flex-grow-1">
                                <div class="fw-bold">{{ $mostPopularSpot->name ?? 'No visits yet' }}</div>
                                <div class="text-muted small">Most Popular Spot</div>
                                @if(isset($mostPopularSpot) && $mostPopularSpot->visits_count > 0)
                                    <small class="text-muted">{{ $mostPopularSpot->visits_count }} total visits</small>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card">
                        <div class="d-flex align-items-center">
                            <div class="icon bg-success bg-opacity-10 text-success me-3">
                                <i class="bi bi-star"></i>
                            </div>
                            <div class="flex-grow-1">
                                <div class="fw-bold">{{ $highestRatedSpot->name ?? 'No ratings yet' }}</div>
                                <div class="text-muted small">Highest Rated</div>
                                @if(isset($highestRatedSpot) && $highestRatedSpot->average_rating > 0)
                                    <small class="text-muted">⭐ {{ number_format($highestRatedSpot->average_rating, 1) }} / 5.0</small>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card">
                        <div class="d-flex align-items-center">
                            <div class="icon bg-purple bg-opacity-10 text-purple me-3" style="font-size: 1.8rem;">
                                📝
                            </div>
                            <div>
                                <div class="h3 mb-0">{{ $totalReviews ?? 0 }}</div>
                                <div class="text-muted small">Total Reviews</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Success/Error Messages -->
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

            <!-- Search and Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" action="{{ route('admin.spots.index') }}">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <input type="text" name="search" class="form-control" placeholder="Search spots..." value="{{ request('search') }}">
                            </div>
                            <div class="col-md-2">
                                <select name="category" class="form-select">
                                    <option value="">All Categories</option>
                                    @foreach($categories as $category)
                                        <option value="{{ $category->id }}" {{ request('category') == $category->id ? 'selected' : '' }}>
                                            {{ $category->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <select name="barangay_id" class="form-select">
                                    <option value="">All Barangays</option>
                                    @foreach($barangays as $barangay)
                                        <option value="{{ $barangay->id }}" {{ request('barangay_id') == $barangay->id ? 'selected' : '' }}>
                                            {{ $barangay->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <select name="status" class="form-select">
                                    <option value="">All Status</option>
                                    <option value="approved" {{ request('status') == 'approved' ? 'selected' : '' }}>Approved</option>
                                    <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>Pending</option>
                                    <option value="rejected" {{ request('status') == 'rejected' ? 'selected' : '' }}>Rejected</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100" id="searchBtn"
                                        onclick="btnSpinner(this, 'Searching...')">
                                    <i class="bi bi-search"></i> Search
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Spots Table -->
            <div class="card">
                <div class="card-body">
                    @if($spots->count() > 0)
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th style="width: 25%">Name</th>
                                        <th>Barangay</th>
                                        <th>Category</th>
                                        <th>Status</th>
                                        <th>QR Code</th>
                                        <th>Visits</th>
                                        <th>Rating</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($spots as $spot)
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    @if($spot->image_url)
                                                        <img src="{{ $spot->image_url }}" 
                                                             alt="{{ $spot->name }}" 
                                                             style="width: 50px; height: 50px; object-fit: cover; border-radius: 8px; margin-right: 10px;">
                                                    @else
                                                        <div style="width: 50px; height: 50px; background: #f0f0f0; border-radius: 8px; margin-right: 10px; display: flex; align-items: center; justify-content: center;">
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
                                            <td>
                                                <span class="badge bg-info">{{ $spot->category->name ?? 'N/A' }}</span>
                                            </td>
                                            <td>
                                                @if($spot->status === 'approved')
                                                    <span class="badge bg-success">Approved</span>
                                                @elseif($spot->status === 'pending')
                                                    <span class="badge bg-warning">Pending</span>
                                                @else
                                                    <span class="badge bg-danger">Rejected</span>
                                                @endif
                                                
                                                @if(!$spot->is_active)
                                                    <span class="badge bg-secondary">Inactive</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if($spot->qr_code_data)
                                                    <span class="badge bg-success">
                                                        <i class="bi bi-qr-code"></i> Generated
                                                    </span>
                                                @else
                                                    <span class="badge bg-secondary">No QR</span>
                                                @endif
                                            </td>
                                            <td>{{ $spot->visits_count ?? 0 }}</td>
                                            <td>
                                                @if($spot->average_rating > 0)
                                                    ⭐ {{ number_format($spot->average_rating, 1) }}
                                                @else
                                                    <span class="text-muted">No reviews</span>
                                                @endif
                                            </td>
                                            <td>
                                                <small>{{ $spot->created_at->format('M d, Y') }}</small>
                                            </td>
                                            <td>
                                                <div class="btn-group btn-group-sm">
                                                    <a href="{{ route('admin.spots.show', $spot->id) }}"
                                                       class="btn btn-outline-primary" title="View"
                                                       onclick="btnSpinner(this)">
                                                        <i class="bi bi-eye"></i>
                                                    </a>
                                                    <a href="{{ route('admin.spots.edit', $spot->id) }}"
                                                       class="btn btn-outline-secondary" title="Edit"
                                                       onclick="btnSpinner(this)">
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
                                                        <i class="bi bi-download"></i>
                                                    </button>
                                                    @endif
                                                    <button type="button" class="btn btn-outline-danger" title="Archive"
                                                            onclick="submitArchiveSpot('{{ $spot->id }}', '{{ addslashes($spot->name) }}', this)">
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
                            {{ $spots->links() }}
                        </div>
                    @else
                        <div class="text-center py-5">
                            <i class="bi bi-geo-alt display-1 text-muted mb-3"></i>
                            <h5>No tourist spots found</h5>
                            <p class="text-muted">
                                @if(request()->has('search') || request()->has('category') || request()->has('barangay_id'))
                                    Try different search filters or <a href="{{ route('admin.spots.index') }}">clear filters</a>
                                @else
                                    Get started by adding your first tourist spot!
                                @endif
                            </p>
                            @if(!request()->has('search') && !request()->has('category'))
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

{{-- Hidden archive form --}}
<form method="POST" id="archiveSpotForm" style="display:none;">
    @csrf
    @method('DELETE')
</form>

<!-- ARCHIVED SPOTS MODAL -->
<div class="modal fade" id="archivedModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-archive me-2"></i>Archived Tourist Spots
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="archivedContent">
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="text-muted mt-2">Loading archived spots...</p>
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
                <div id="qrPoster" style="background:#fff; padding: 40px 32px; text-align:center; font-family: 'Segoe UI', sans-serif;">
                    <div style="margin-bottom: 8px;">
                        <span style="font-size:0.75rem; letter-spacing:3px; text-transform:uppercase; color:#888; font-weight:600;">Opol Tourism</span>
                    </div>
                    <h2 id="posterSpotName" style="font-size:1.6rem; font-weight:800; color:#1a1a2e; margin:0 0 4px 0; line-height:1.2;"></h2>
                    <div style="margin-bottom: 24px;">
                        <span id="posterSpotCategory" style="display:inline-block; background:#f0f4ff; color:#4a6fa5; font-size:0.75rem; font-weight:600; padding:3px 10px; border-radius:20px; margin-right:4px;"></span>
                        <span style="display:inline-block; background:#f0fff4; color:#2d6a4f; font-size:0.75rem; font-weight:600; padding:3px 10px; border-radius:20px;">
                            📍 Brgy. <span id="posterSpotBarangay"></span>
                        </span>
                    </div>
                    <div style="width:40px; height:3px; background:linear-gradient(90deg,#667eea,#764ba2); margin:0 auto 24px; border-radius:2px;"></div>
                    <div style="display:inline-block; padding:16px; border:2px solid #f0f0f0; border-radius:12px; margin-bottom:24px; background:#fff;">
                        <img id="posterQRImage" src="" style="width:200px; height:200px; display:block;">
                    </div>
                    <p style="font-size:0.85rem; color:#666; margin:0 0 6px 0; font-weight:500;">📱 Scan to check in & explore</p>
                    <p style="font-size:0.72rem; color:#aaa; margin:0;">Point your camera at the QR code to get started</p>
                    <div style="margin-top:24px; padding-top:16px; border-top:1px solid #f0f0f0;">
                        <span style="font-size:0.7rem; color:#ccc; letter-spacing:1px; text-transform:uppercase;">Opol, Misamis Oriental</span>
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
// ── SPINNER HELPER ────────────────────────────────────────────
function btnSpinner(btn, label = '') {
    btn.disabled = true;
    btn.innerHTML = `<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>${label ? ' ' + label : ''}`;
}

// ── ARCHIVE SPOT (table button → hidden form) ─────────────────
function submitArchiveSpot(id, name, btn) {
    if (!confirm('Archive "' + name + '"? It will be hidden from tourists.')) return;
    btnSpinner(btn, 'Archiving...');
    const f = document.getElementById('archiveSpotForm');
    f.action = '/admin/spots/' + id + '/archive';
    f.submit();
}

// ── ARCHIVED MODAL ────────────────────────────────────────────
let archivedModal;

function openArchivedModal() {
    if (!archivedModal) {
        archivedModal = new bootstrap.Modal(document.getElementById('archivedModal'));
    }
    archivedModal.show();
    loadArchivedSpots();
}

function loadArchivedSpots() {
    document.getElementById('archivedContent').innerHTML = `
        <div class="text-center py-5">
            <div class="spinner-border text-primary" role="status"></div>
            <p class="text-muted mt-2">Loading archived spots...</p>
        </div>`;

    fetch('{{ route('admin.spots.archived') }}', {
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
        }
    })
    .then(response => response.json())
    .then(data => displayArchivedSpots(data.spots))
    .catch(() => {
        document.getElementById('archivedContent').innerHTML = `
            <div class="alert alert-danger">
                <i class="bi bi-exclamation-triangle me-2"></i>Failed to load archived spots. Please try again.
            </div>`;
    });
}

function displayArchivedSpots(spots) {
    const content = document.getElementById('archivedContent');
    
    if (spots.length === 0) {
        content.innerHTML = `
            <div class="text-center py-5">
                <i class="bi bi-archive display-1 text-muted mb-3"></i>
                <h5>No Archived Spots</h5>
                <p class="text-muted">All your tourist spots are active!</p>
            </div>`;
        return;
    }
    
    let html = '<div class="list-group">';
    spots.forEach(spot => {
        html += `
            <div class="list-group-item" id="archived-spot-${spot.id}">
                <div class="d-flex justify-content-between align-items-start">
                    <div class="flex-grow-1">
                        <h6 class="mb-1">${spot.name}</h6>
                        <p class="mb-1 small text-muted">${spot.description ? spot.description.substring(0, 100) : 'No description'}...</p>
                        <small class="text-muted">
                            <i class="bi bi-geo-alt"></i> ${spot.barangay} &bull; 
                            <i class="bi bi-tag"></i> ${spot.category || 'N/A'} &bull;
                            Archived: ${spot.archived_at}
                        </small>
                    </div>
                    <div class="d-flex gap-2 ms-3">
                        <button onclick="restoreSpot('${spot.id}', this)" class="btn btn-sm btn-outline-success" title="Restore">
                            <i class="bi bi-arrow-counterclockwise"></i> Restore
                        </button>
                        <button onclick="permanentlyDeleteSpot('${spot.id}', '${spot.name.replace(/'/g,"\\'")}', this)" class="btn btn-sm btn-outline-danger" title="Delete Forever">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </div>
            </div>`;
    });
    html += '</div>';
    content.innerHTML = html;
}

function restoreSpot(spotId, btn) {
    if (!confirm('Restore this spot? It will be visible to tourists again.')) return;
    if (btn) btnSpinner(btn, 'Restoring...');
    
    fetch(`/admin/spots/${spotId}/restore`, {
        method: 'PUT',
        headers: {
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Accept': 'application/json',
            'Content-Type': 'application/json'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            document.getElementById(`archived-spot-${spotId}`).remove();
            updateArchivedCount(-1);
            showAlert('success', 'Spot restored successfully!');
            setTimeout(() => location.reload(), 1000);
        } else {
            showAlert('danger', 'Failed to restore spot.');
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-arrow-counterclockwise"></i> Restore'; }
        }
    })
    .catch(() => {
        showAlert('danger', 'An error occurred. Please try again.');
        if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-arrow-counterclockwise"></i> Restore'; }
    });
}

function permanentlyDeleteSpot(spotId, spotName, btn) {
    if (!confirm(`Permanently delete "${spotName}"? This action cannot be undone and will remove all images from storage!`)) return;
    if (btn) btnSpinner(btn);

    fetch(`/admin/spots/${spotId}/force-delete`, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Accept': 'application/json',
            'Content-Type': 'application/json'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            document.getElementById(`archived-spot-${spotId}`).remove();
            updateArchivedCount(-1);
            showAlert('success', 'Spot permanently deleted!');
            const remainingItems = document.querySelectorAll('.list-group-item').length;
            if (remainingItems === 0) displayArchivedSpots([]);
        } else {
            showAlert('danger', 'Failed to delete spot.');
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-trash"></i>'; }
        }
    })
    .catch(() => {
        showAlert('danger', 'An error occurred. Please try again.');
        if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-trash"></i>'; }
    });
}

function updateArchivedCount(change) {
    ['archivedCount', 'archivedStatCount'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.textContent = Math.max(0, parseInt(el.textContent) + change);
    });
}

function showAlert(type, message) {
    const alertHtml = `
        <div class="alert alert-${type} alert-dismissible fade show" role="alert">
            <i class="bi bi-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>`;
    const container = document.querySelector('.container-fluid');
    const firstCard = container.querySelector('.row.g-3');
    firstCard.insertAdjacentHTML('afterend', alertHtml);
    setTimeout(() => {
        const alert = container.querySelector('.alert');
        if (alert) alert.remove();
    }, 3000);
}

// ── QR POSTER ─────────────────────────────────────────────────
let currentQRSpot = null;

function openQRPosterFromIndex(spotId, spotName, spotCategory, spotBarangay, spotQrUrl) {
    currentQRSpot = { id: spotId, name: spotName, category: spotCategory, barangay: spotBarangay, qr_url: spotQrUrl };
    document.getElementById('posterSpotName').textContent = spotName;
    document.getElementById('posterSpotCategory').textContent = spotCategory;
    document.getElementById('posterSpotBarangay').textContent = spotBarangay;
    document.getElementById('posterQRImage').src = spotQrUrl;
    new bootstrap.Modal(document.getElementById('qrPosterModal')).show();
}

function downloadQRPoster() {
    window.print();
}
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
    transition: transform 0.2s;
    background: white;
    border-radius: 12px;
    padding: 1rem;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}
.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 6px rgba(0,0,0,0.1);
}
.bg-purple {
    background-color: #6f42c1 !important;
}
.text-purple {
    color: #6f42c1 !important;
}
.icon {
    width: 48px;
    height: 48px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    font-size: 1.5rem;
}
</style>
@endsection