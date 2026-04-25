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
                    @if($spot->qr_code_data)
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

                    <!-- Featured Image + Gallery -->
                    <div class="card mb-4">
                        <div class="card-body p-0">
                            @if($spot->image_url)
                                <div class="position-relative">
                                    <img src="{{ $spot->image_url }}" alt="{{ $spot->name }}"
                                         class="img-fluid w-100 rounded-top"
                                         style="max-height: 400px; object-fit: cover;">
                                    <div class="position-absolute top-0 end-0 m-3">
                                        @if($spot->status === 'approved')
                                            <span class="badge bg-success fs-6">✅ Approved</span>
                                        @elseif($spot->status === 'pending')
                                            <span class="badge bg-warning fs-6">⏳ Pending</span>
                                        @else
                                            <span class="badge bg-danger fs-6">❌ Rejected</span>
                                        @endif
                                        @if(!$spot->is_active)
                                            <span class="badge bg-secondary fs-6 ms-1">Inactive</span>
                                        @endif
                                    </div>
                                    <div class="position-absolute top-0 start-0 m-3">
                                        <span class="badge bg-primary fs-6">{{ $spot->category->name ?? 'N/A' }}</span>
                                    </div>
                                </div>
                            @else
                                <div class="bg-light rounded-top d-flex align-items-center justify-content-center" style="height: 250px;">
                                    <div class="text-center text-muted">
                                        <i class="bi bi-image display-1"></i>
                                        <p class="mt-2">No featured image</p>
                                        <a href="{{ route('admin.spots.edit', $spot->id) }}" class="btn btn-sm btn-primary" onclick="btnSpinner(this)">
                                            <i class="bi bi-upload"></i> Add Image
                                        </a>
                                    </div>
                                </div>
                            @endif

                            @if($spot->images && count($spot->images) > 0)
                                <div class="p-3">
                                    <h6 class="mb-3"><i class="bi bi-images me-2"></i>Gallery</h6>
                                    <div class="row g-2">
                                        @foreach($spot->images as $image)
                                            <div class="col-md-3 col-4">
                                                <img src="{{ $image }}" alt="Gallery"
                                                     class="img-fluid rounded"
                                                     style="height: 100px; object-fit: cover; width: 100%; cursor: pointer;"
                                                     onclick="openImageModal('{{ $image }}')">
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>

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
                                                <a href="https://www.google.com/maps?q={{ $spot->latitude }},{{ $spot->longitude }}"
                                                   target="_blank" class="btn btn-sm btn-outline-primary">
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
                            <div class="card-body">
                                <div class="row g-2">
                                    @foreach(['monday','tuesday','wednesday','thursday','friday','saturday','sunday'] as $day)
                                        @if(!empty($spot->operating_hours[$day]))
                                            <div class="col-md-6">
                                                <div class="d-flex justify-content-between p-2 bg-light rounded">
                                                    <span class="fw-bold text-capitalize">{{ $day }}</span>
                                                    <span>{{ $spot->operating_hours[$day] }}</span>
                                                </div>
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
                                         style="width: 180px; height: 180px; display: block;">
                                </div>
                                <p class="small text-muted mb-1">Tourists scan this to check in</p>
                                <p class="mb-3">
                                    <code class="small bg-light px-2 py-1 rounded">{{ $spot->qr_code_data }}</code>
                                </p>
                            @else
                                <div class="py-3">
                                    <i class="bi bi-qr-code" style="font-size: 5rem; color: #dee2e6;"></i>
                                    <p class="text-muted mt-2 mb-3 small">QR code file not found.<br>Click below to generate.</p>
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

                    <!-- Spot Meta -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0">ℹ️ Spot Info</h5>
                        </div>
                        <div class="card-body">
                            <ul class="list-unstyled mb-0 small">
                                <li class="mb-2 d-flex justify-content-between">
                                    <span class="text-muted">Status</span>
                                    @if($spot->status === 'approved')
                                        <span class="badge bg-success">Approved</span>
                                    @elseif($spot->status === 'pending')
                                        <span class="badge bg-warning">Pending</span>
                                    @else
                                        <span class="badge bg-danger">Rejected</span>
                                    @endif
                                </li>
                                <li class="mb-2 d-flex justify-content-between">
                                    <span class="text-muted">Active</span>
                                    <span class="badge {{ $spot->is_active ? 'bg-success' : 'bg-secondary' }}">
                                        {{ $spot->is_active ? 'Yes' : 'No' }}
                                    </span>
                                </li>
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
                                <li class="mb-2 d-flex justify-content-between">
                                    <span class="text-muted">Created by</span>
                                    <span>{{ $spot->creator->name ?? 'N/A' }}</span>
                                </li>
                                <li class="mb-2 d-flex justify-content-between">
                                    <span class="text-muted">Created</span>
                                    <span>{{ $spot->created_at->format('M d, Y') }}</span>
                                </li>
                                @if($spot->approved_at)
                                    <li class="mb-2 d-flex justify-content-between">
                                        <span class="text-muted">Approved by</span>
                                        <span>{{ $spot->approver->name ?? 'N/A' }}</span>
                                    </li>
                                    <li class="mb-2 d-flex justify-content-between">
                                        <span class="text-muted">Approved</span>
                                        <span>{{ $spot->approved_at->format('M d, Y') }}</span>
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

<!-- Image Modal -->
<div class="modal fade" id="imageModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content bg-transparent border-0">
            <div class="modal-body p-0 text-center">
                <img id="modalImage" src="" alt="Gallery Image" class="img-fluid rounded">
                <button type="button" class="btn btn-light mt-2" data-bs-dismiss="modal">Close</button>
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
                    <h2 style="font-size:1.6rem; font-weight:800; color:#1a1a2e; margin:0 0 4px 0; line-height:1.2;">
                        {{ $spot->name }}
                    </h2>
                    <div style="margin-bottom: 24px;">
                        <span style="display:inline-block; background:#f0f4ff; color:#4a6fa5; font-size:0.75rem; font-weight:600; padding:3px 10px; border-radius:20px; margin-right:4px;">
                            {{ $spot->category->name ?? '' }}
                        </span>
                        <span style="display:inline-block; background:#f0fff4; color:#2d6a4f; font-size:0.75rem; font-weight:600; padding:3px 10px; border-radius:20px;">
                            📍 Brgy. {{ $spot->barangay?->name ?? 'N/A' }}
                        </span>
                    </div>
                    <div style="width:40px; height:3px; background:linear-gradient(90deg,#667eea,#764ba2); margin:0 auto 24px; border-radius:2px;"></div>
                    <div style="display:inline-block; padding:16px; border:2px solid #f0f0f0; border-radius:12px; margin-bottom:24px; background:#fff;">
                        <img src="{{ $spot->qr_code_url }}" style="width:200px; height:200px; display:block;">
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
                <button type="button" id="downloadBtn" class="btn btn-success px-4" onclick="downloadQRPoster()">
                    <i class="bi bi-download"></i> Download
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function btnSpinner(btn, label = '') {
    btn.disabled = true;
    btn.innerHTML = `<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>${label ? ' ' + label : ''}`;
}

function submitWithSpinner(formId, btn, label, confirmMsg) {
    if (!confirm(confirmMsg)) return;
    btnSpinner(btn, label);
    document.getElementById(formId).submit();
}

function confirmRegenerate(form) {
    const msg = '{{ $spot->qr_code_url ? 'Regenerate QR code? The old one will stop working.' : 'Generate QR code for this spot?' }}';
    if (!confirm(msg)) return false;
    btnSpinner(document.getElementById('regenerateQRBtn'), 'Processing...');
    return true;
}

function openImageModal(src) {
    document.getElementById('modalImage').src = src;
    new bootstrap.Modal(document.getElementById('imageModal')).show();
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
</style>
@endsection