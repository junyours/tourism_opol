@extends('layouts.app')
@section('title', 'Tour Packages')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">

        {{-- Header --}}
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold mb-1"> Tour Packages</h2>
                <p class="text-muted mb-0">Manage packages available to all tour guides.</p>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-outline-secondary" id="btnArchived">
                    <i class="bi bi-archive me-1"></i> Archived
                    @if($packages->where('is_archived', true)->count() > 0)
                        <span class="badge bg-secondary ms-1">{{ $packages->where('is_archived', true)->count() }}</span>
                    @endif
                </button>
                <button class="btn btn-outline-primary" id="btnTourGuides">
                    <i class="bi bi-person-badge me-1"></i> Tour Guides
                </button>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal">
                    <i class="bi bi-plus-lg me-1"></i> New Package
                </button>
            </div>
        </div>

        {{-- Stats --}}
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="stat-card text-center">
                    <h4 class="fw-bold mb-0">{{ $packages->count() }}</h4>
                    <small class="text-muted">Total Packages</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card text-center">
                    <h4 class="fw-bold mb-0">{{ $packages->where('is_archived', false)->count() }}</h4>
                    <small class="text-muted">Active Packages</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card text-center">
                    <h4 class="fw-bold mb-0">{{ $packages->where('is_archived', true)->count() }}</h4>
                    <small class="text-muted">Archived Packages</small>
                </div>
            </div>
        </div>

        {{-- Active Packages Table --}}
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0">Active Packages</h6>
            </div>
            <div class="card-body p-0">
                @php $activePackages = $packages->where('is_archived', false); @endphp
                @if($activePackages->isEmpty())
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-box-seam" style="font-size:3rem"></i>
                        <p class="mt-2">No active packages yet. Create one!</p>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover mb-0" id="packagesTable">
                            <thead class="table-light">
                                <tr>
                                    <th>Package</th>
                                    <th>Attraction</th>
                                    <th>Price</th>
                                    <th>Duration</th>
                                    <th>Max Pax</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($activePackages as $pkg)
                                @php
                                    $spotIds  = is_array($pkg->spot_ids) ? $pkg->spot_ids : (json_decode($pkg->spot_ids, true) ?? []);
                                    $imageUrl = $pkg->image_url ? Storage::url($pkg->image_url) : '';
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
                                        imageUrl:     {{ json_encode($imageUrl) }}
                                    })">
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            @if($pkg->image_url)
                                                <img src="{{ Storage::url($pkg->image_url) }}" width="40" height="40" class="rounded" style="object-fit:cover">
                                            @else
                                                <div class="rounded bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center" style="width:40px;height:40px">
                                                    <i class="bi bi-box-seam"></i>
                                                </div>
                                            @endif
                                            <div>
                                                <div class="fw-semibold">{{ $pkg->name }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        @if(count($spotIds) > 0)
                                            <span class="badge bg-info bg-opacity-10 text-info">{{ count($spotIds) }} spot{{ count($spotIds) != 1 ? 's' : '' }}</span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="fw-bold text-primary">₱{{ number_format($pkg->price, 2) }}</td>
                                    <td>{{ $pkg->duration_days }} day{{ $pkg->duration_days != 1 ? 's' : '' }}</td>
                                    <td>{{ $pkg->max_pax ? $pkg->max_pax . ' pax' : '—' }}</td>
                                    <td onclick="event.stopPropagation()">
                                        <div class="d-flex gap-1">
                                            <button class="btn btn-sm btn-outline-primary"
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
                                                title="Edit">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <form action="{{ route('admin.tourguides.packages.archive', $pkg->id) }}" method="POST" class="d-inline archive-form">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-warning" title="Archive">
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
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">📦 Package Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-4">
                    <div class="col-12" id="viewImageWrap" style="display:none">
                        <img id="viewImage" src="" alt="" class="w-100 rounded" style="max-height:220px;object-fit:cover">
                    </div>
                    <div class="col-12 d-flex align-items-center justify-content-between">
                        <h4 class="fw-bold mb-0" id="viewName"></h4>
                        <span id="viewStatusBadge"></span>
                    </div>
                    <div class="col-12" id="viewDescWrap">
                        <p class="text-muted mb-0" id="viewDescription"></p>
                    </div>
                    <div class="col-12">
                        <div class="d-flex flex-wrap gap-2">
                            <span style="display:inline-flex;align-items:center;gap:6px;background:#f1f5f9;color:#475569;border-radius:8px;padding:6px 14px;font-size:13px;font-weight:600;">
                                <i class="bi bi-cash" style="color:#64748b"></i>₱<span id="viewPrice"></span>
                            </span>
                            <span style="display:inline-flex;align-items:center;gap:6px;background:#f1f5f9;color:#475569;border-radius:8px;padding:6px 14px;font-size:13px;font-weight:600;">
                                <i class="bi bi-clock" style="color:#64748b"></i><span id="viewDuration"></span>
                            </span>
                            <span id="viewMaxPaxWrap" style="display:inline-flex;align-items:center;gap:6px;background:#f1f5f9;color:#475569;border-radius:8px;padding:6px 14px;font-size:13px;font-weight:600;">
                                <i class="bi bi-people" style="color:#64748b"></i><span id="viewMaxPax"></span>
                            </span>
                            <span id="viewSpotsWrap" style="display:inline-flex;align-items:center;gap:6px;background:#f1f5f9;color:#475569;border-radius:8px;padding:6px 14px;font-size:13px;font-weight:600;">
                                <i class="bi bi-geo-alt" style="color:#64748b"></i><span id="viewSpots"></span>
                            </span>
                        </div>
                    </div>
                    <div class="col-12" id="viewInclusionsWrap">
                        <h6 class="fw-bold mb-2"><i class="bi bi-check2-square me-1 text-success"></i>Inclusions</h6>
                        <div class="bg-light rounded p-3" id="viewInclusions" style="white-space:pre-line;font-size:14px;"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- ── Create Package Modal ── --}}
<div class="modal fade" id="createModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="createForm" enctype="multipart/form-data">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">📦 New Tour Package</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="createErrors" class="alert alert-danger d-none"></div>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-semibold">Package Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Description</label>
                            <textarea name="description" class="form-control" rows="3"></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Price (₱) <span class="text-danger">*</span></label>
                            <input type="number" name="price" class="form-control" step="0.01" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Duration (days) <span class="text-danger">*</span></label>
                            <input type="number" name="duration_days" class="form-control" min="1" value="1" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Max Pax</label>
                            <input type="number" name="max_pax" class="form-control" min="1">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Inclusions</label>
                            <textarea name="inclusions" class="form-control" rows="2" placeholder="e.g. Lunch, Tour Guide Fee, Entrance Fees..."></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Cover Image</label>
                            <input type="file" name="image_url" class="form-control" accept="image/*">
                            <small class="text-muted">Max 4MB. JPG, PNG, WEBP.</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Gallery Images</label>
                            <input type="file" name="images[]" class="form-control" accept="image/*" multiple>
                            <small class="text-muted">Max 4MB each.</small>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Spots Included</label>
                            <div class="border rounded p-3" style="max-height:200px;overflow-y:auto">
                                @forelse($spots as $spot)
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="spot_ids[]" value="{{ $spot->id }}" id="spot_{{ $spot->id }}">
                                        <label class="form-check-label" for="spot_{{ $spot->id }}">{{ $spot->name }}</label>
                                    </div>
                                @empty
                                    <small class="text-muted">No approved spots available.</small>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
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
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="editForm" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="_method" value="PUT">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">✏️ Edit Package</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="editErrors" class="alert alert-danger d-none"></div>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-semibold">Package Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="edit_name" class="form-control" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Description</label>
                            <textarea name="description" id="edit_description" class="form-control" rows="3"></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Price (₱) <span class="text-danger">*</span></label>
                            <input type="number" name="price" id="edit_price" class="form-control" step="0.01" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Duration (days) <span class="text-danger">*</span></label>
                            <input type="number" name="duration_days" id="edit_duration" class="form-control" min="1" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Max Pax</label>
                            <input type="number" name="max_pax" id="edit_maxpax" class="form-control" min="1">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Inclusions</label>
                            <textarea name="inclusions" id="edit_inclusions" class="form-control" rows="2"></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Cover Image</label>
                            <div id="edit_current_image" class="mb-2"></div>
                            <input type="file" name="image_url" class="form-control" accept="image/*">
                            <small class="text-muted">Max 4MB. Leave blank to keep current.</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Add Gallery Images</label>
                            <input type="file" name="images[]" class="form-control" accept="image/*" multiple>
                            <small class="text-muted">Max 4MB each.</small>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Spots Included</label>
                            <div class="border rounded p-3" style="max-height:200px;overflow-y:auto">
                                @forelse($spots as $spot)
                                    <div class="form-check">
                                        <input class="form-check-input edit-spot-check" type="checkbox" name="spot_ids[]" value="{{ $spot->id }}" id="edit_spot_{{ $spot->id }}">
                                        <label class="form-check-label" for="edit_spot_{{ $spot->id }}">{{ $spot->name }}</label>
                                    </div>
                                @empty
                                    <small class="text-muted">No approved spots available.</small>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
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
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-archive me-2"></i>Archived Packages</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                @php $archivedPackages = $packages->where('is_archived', true); @endphp
                @if($archivedPackages->isEmpty())
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-archive" style="font-size:3rem"></i>
                        <p class="mt-2 mb-0">No archived packages.</p>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Package</th>
                                    <th>Spots</th>
                                    <th>Price</th>
                                    <th>Duration</th>
                                    <th>Max Pax</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($archivedPackages as $pkg)
                                @php
                                    $spotIds  = is_array($pkg->spot_ids) ? $pkg->spot_ids : (json_decode($pkg->spot_ids, true) ?? []);
                                    $imageUrl = $pkg->image_url ? Storage::url($pkg->image_url) : '';
                                @endphp
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            @if($pkg->image_url)
                                                <img src="{{ Storage::url($pkg->image_url) }}" width="40" height="40" class="rounded" style="object-fit:cover;opacity:0.6">
                                            @else
                                                <div class="rounded bg-secondary bg-opacity-10 text-secondary d-flex align-items-center justify-content-center" style="width:40px;height:40px">
                                                    <i class="bi bi-box-seam"></i>
                                                </div>
                                            @endif
                                            <div>
                                                <div class="fw-semibold text-muted">{{ $pkg->name }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        @if(count($spotIds) > 0)
                                            <span class="badge bg-secondary bg-opacity-25 text-secondary">{{ count($spotIds) }} spot{{ count($spotIds) != 1 ? 's' : '' }}</span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="text-muted">₱{{ number_format($pkg->price, 2) }}</td>
                                    <td class="text-muted">{{ $pkg->duration_days }} day{{ $pkg->duration_days != 1 ? 's' : '' }}</td>
                                    <td class="text-muted">{{ $pkg->max_pax ? $pkg->max_pax . ' pax' : '—' }}</td>
                                    <td>
                                        <form action="{{ route('admin.tourguides.packages.restore', $pkg->id) }}" method="POST" class="d-inline restore-form">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-success" title="Restore to active">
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
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- ── Tour Guides Modal ── --}}
<div class="modal fade modal-xl" id="guidesModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-person-badge me-2"></i>Tour Guides</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div id="guidesLoading" class="text-center py-5">
                    <div class="spinner-border text-primary"></div>
                    <p class="mt-2 text-muted">Loading guides...</p>
                </div>
                <div id="guidesContent" style="display:none">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Tour Guide</th>
                                    <th>Completed Tours</th>
                                    <th>Avg Rating</th>
                                    <th>This Month</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="guidesTableBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- ── Guide Detail Modal ── --}}
<div class="modal fade modal-xl" id="guideDetailModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <div class="d-flex align-items-center gap-3">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="backToGuides">
                        <i class="bi bi-arrow-left"></i>
                    </button>
                    <div id="guideDetailHeader"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="guideDetailLoading" class="text-center py-5">
                    <div class="spinner-border text-primary"></div>
                    <p class="mt-2 text-muted">Loading guide details...</p>
                </div>
                <div id="guideDetailContent" style="display:none">
                    <div class="row g-3 mb-4" id="guideDetailStats"></div>
                    <div class="row g-4">
                        <div class="col-md-4">
                            <div class="card border-0 shadow-sm">
                                <div class="card-header bg-white border-0 py-3">
                                    <h6 class="fw-bold mb-0"><i class="bi bi-bar-chart me-2"></i>Monthly Earnings</h6>
                                </div>
                                <div class="card-body p-0" id="guideMonthlyStats"></div>
                            </div>
                        </div>
                        <div class="col-md-8">
                            <div class="card border-0 shadow-sm mb-3">
                                <div class="card-header bg-white border-0 py-3">
                                    <h6 class="fw-bold mb-0"><i class="bi bi-star me-2"></i>Ratings & Reviews</h6>
                                </div>
                                <div class="card-body p-0" id="guideRatings"></div>
                            </div>
                            <div class="card border-0 shadow-sm">
                                <div class="card-header bg-white border-0 py-3">
                                    <h6 class="fw-bold mb-0"><i class="bi bi-calendar-week me-2"></i>Recent Bookings</h6>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive">
                                        <table class="table table-hover mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Tourist</th><th>Package</th><th>Date</th>
                                                    <th>Group</th><th>Amount</th><th>Status</th>
                                                </tr>
                                            </thead>
                                            <tbody id="guideBookings"></tbody>
                                        </table>
                                    </div>
                                </div>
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
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold">Archive Package?</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-2">
                <p class="text-muted mb-0">This package will be hidden from tourists but can be restored anytime.</p>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-warning btn-sm" id="archiveConfirmBtn">
                    <i class="bi bi-archive me-1"></i> Archive
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ── Restore Confirm Modal ── --}}
<div class="modal fade" id="restoreConfirmModal" tabindex="-1">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold">Restore Package?</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-2">
                <p class="text-muted mb-0">This package will be made active and visible to tourists again.</p>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success btn-sm" id="restoreConfirmBtn">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Restore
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
        imgWrap.style.display = 'none';
    }
    document.getElementById('viewName').textContent = pkg.name;
    document.getElementById('viewStatusBadge').innerHTML = pkg.status === 'active'
        ? '<span class="badge bg-success">Active</span>'
        : '<span class="badge bg-secondary">Archived</span>';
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

// ── AJAX submit ────────────────────────────────────────────────
function ajaxSubmit({ form, url, errorBoxId, submitBtnId, originalHtml }) {
    setBtn(submitBtnId, '<span class="spinner-border spinner-border-sm me-1"></span> Saving...', true);
    hideModalErrors(errorBoxId);
    fetch(url, {
        method:  'POST',
        headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
        body:    new FormData(form),
    })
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
        ? `<img src="${btn.dataset.image}" height="60" class="rounded border" style="object-fit:cover">
           <small class="text-muted ms-2">Current image</small>`
        : '<small class="text-muted">No current image.</small>';
    const selectedSpots = JSON.parse(btn.dataset.spots || '[]');
    document.querySelectorAll('.edit-spot-check').forEach(cb => {
        cb.checked = selectedSpots.includes(cb.value);
    });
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
let guidesLoaded     = false;

document.getElementById('btnTourGuides').addEventListener('click', function() {
    new bootstrap.Modal(document.getElementById('guidesModal')).show();
    if (!guidesLoaded) loadGuides();
});

function loadGuides() {
    document.getElementById('guidesLoading').style.display = '';
    document.getElementById('guidesContent').style.display = 'none';
    fetch(guidesJsonUrl)
        .then(r => r.json())
        .then(guides => {
            const tbody = document.getElementById('guidesTableBody');
            tbody.innerHTML = guides.length
                ? guides.map(g => `
                    <tr style="cursor:pointer" onclick="loadGuideDetail('${g.id}')">
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                ${g.avatar_url
                                    ? `<img src="${g.avatar_url}" class="rounded-circle" width="36" height="36" style="object-fit:cover">`
                                    : `<div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold" style="width:36px;height:36px;font-size:14px">${g.full_name.charAt(0).toUpperCase()}</div>`}
                                <div>
                                    <div class="fw-semibold">${g.full_name}</div>
                                    <small class="text-muted">${g.email}</small>
                                </div>
                            </div>
                        </td>
                        <td>${g.total_bookings}</td>
                        <td>${g.average_rating > 0 ? `<span class="text-warning">★</span> ${g.average_rating}` : '<span class="text-muted">—</span>'}</td>
                        <td class="fw-semibold text-success">₱${Number(g.this_month_earnings).toLocaleString('en-PH',{minimumFractionDigits:2})}</td>
                        <td>${g.is_active ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>'}</td>
                    </tr>`).join('')
                : '<tr><td colspan="5" class="text-center text-muted py-4">No tour guides registered yet.</td></tr>';
            document.getElementById('guidesLoading').style.display = 'none';
            document.getElementById('guidesContent').style.display = '';
            guidesLoaded = true;
        })
        .catch(() => {
            document.getElementById('guidesLoading').innerHTML = '<p class="text-danger py-4 text-center">Failed to load guides.</p>';
        });
}

function loadGuideDetail(id) {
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
                    ${g.avatar_url
                        ? `<img src="${g.avatar_url}" class="rounded-circle" width="48" height="48" style="object-fit:cover">`
                        : `<div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold fs-5" style="width:48px;height:48px">${g.full_name.charAt(0).toUpperCase()}</div>`}
                    <div>
                        <h5 class="fw-bold mb-0">${g.full_name}</h5>
                        <small class="text-muted">${g.email} · ${g.phone ?? '—'} · ₱${Number(g.guide_rate ?? 50).toLocaleString('en-PH',{minimumFractionDigits:2})}/hr</small>
                    </div>
                </div>`;
            document.getElementById('guideDetailStats').innerHTML = `
                <div class="col-md-3"><div class="stat-card text-center"><div class="text-warning fs-3"><i class="bi bi-star-fill"></i></div><h4 class="fw-bold mb-0">${data.avg_rating}</h4><small class="text-muted">Average Rating</small></div></div>
                <div class="col-md-3"><div class="stat-card text-center"><div class="text-info fs-3"><i class="bi bi-calendar-check"></i></div><h4 class="fw-bold mb-0">${data.total_bookings}</h4><small class="text-muted">Total Bookings</small></div></div>
                <div class="col-md-3"><div class="stat-card text-center"><div class="text-success fs-3"><i class="bi bi-cash-coin"></i></div><h4 class="fw-bold mb-0">₱${Number(data.total_earnings).toLocaleString('en-PH',{minimumFractionDigits:2})}</h4><small class="text-muted">Total Earnings</small></div></div>
                <div class="col-md-3"><div class="stat-card text-center"><div class="text-primary fs-3"><i class="bi bi-star"></i></div><h4 class="fw-bold mb-0">${data.ratings.length}</h4><small class="text-muted">Total Reviews</small></div></div>
                <div class="col-md-3"><div class="stat-card text-center"><div class="text-secondary fs-3"><i class="bi bi-cash-stack"></i></div><h4 class="fw-bold mb-0">₱${Number(g.guide_rate ?? 50).toLocaleString('en-PH',{minimumFractionDigits:2})}</h4><small class="text-muted">Exceeding Rate / hr</small></div></div>`;
            document.getElementById('guideMonthlyStats').innerHTML = data.monthly_stats.length
                ? data.monthly_stats.map(s => `
                    <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                        <div><div class="fw-semibold">${s.month_name}</div><small class="text-muted">${s.total_bookings} tour${s.total_bookings!=1?'s':''}</small></div>
                        <div class="text-end"><div class="fw-bold text-success">₱${Number(s.total_earnings).toLocaleString('en-PH',{minimumFractionDigits:2})}</div>${s.is_paid?'<span class="badge bg-success">Paid</span>':'<span class="badge bg-warning text-dark">Pending</span>'}</div>
                    </div>`).join('')
                : '<div class="text-center text-muted py-4">No completed tours yet.</div>';
            document.getElementById('guideRatings').innerHTML = data.ratings.length
                ? data.ratings.map(r => `
                    <div class="px-3 py-3 border-bottom">
                        <div class="d-flex justify-content-between align-items-start">
                            <div><div class="fw-semibold">${r.tourist_name}</div><small class="text-muted">${r.package_name}</small></div>
                            <div class="text-end"><div>${[1,2,3,4,5].map(i=>`<i class="bi bi-star-fill ${i<=r.rating?'text-warning':'text-muted opacity-25'}" style="font-size:12px"></i>`).join('')}</div><small class="text-muted">${r.created_at}</small></div>
                        </div>
                        ${r.comment?`<p class="text-muted small mb-0 mt-1 fst-italic">"${r.comment}"</p>`:''}
                    </div>`).join('')
                : '<div class="text-center text-muted py-4">No ratings yet.</div>';
            const sb = {pending:'warning text-dark',accepted:'info',completed:'success',rejected:'danger',cancelled:'secondary'};
            document.getElementById('guideBookings').innerHTML = data.bookings.length
                ? data.bookings.map(b => `
                    <tr>
                        <td>${b.tourist_name}</td><td>${b.package_name}</td><td>${b.booking_date??'—'}</td>
                        <td>${b.group_size} pax</td><td>₱${Number(b.total_price).toLocaleString('en-PH',{minimumFractionDigits:2})}</td>
                        <td>${b.status==='pending_confirmation'
                            ?'<span class="badge" style="background:#7c3aed">Awaiting Confirmation</span>'
                            :`<span class="badge bg-${sb[b.status]??'secondary'}">${b.status.replace('_',' ').replace(/\b\w/g,l=>l.toUpperCase())}</span>`}</td>
                    </tr>`).join('')
                : '<tr><td colspan="6" class="text-center text-muted py-4">No bookings yet.</td></tr>';
            document.getElementById('guideDetailLoading').style.display = 'none';
            document.getElementById('guideDetailContent').style.display = '';
        })
        .catch(() => {
            document.getElementById('guideDetailLoading').innerHTML = '<p class="text-danger py-4 text-center">Failed to load guide details.</p>';
        });
}

document.getElementById('backToGuides').addEventListener('click', function() {
    bootstrap.Modal.getInstance(document.getElementById('guideDetailModal')).hide();
    new bootstrap.Modal(document.getElementById('guidesModal')).show();
});
</script>
@endpush

@endsection