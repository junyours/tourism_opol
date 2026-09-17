@extends('layouts.app')

@section('title', 'Tour Packages - Opol Tourism')

@section('content')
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
            </style>
            <div class="row g-2 mb-4">
                @foreach([
                    ['label' => 'Total Packages',    'value' => $packages->count(),                              'icon' => 'box-seam',   'color' => '#5c4038', 'bg' => 'rgba(92,64,56,.06)',    'border' => 'rgba(92,64,56,.2)'],
                    ['label' => 'Active Packages',   'value' => $packages->where('is_archived', false)->count(), 'icon' => 'check-circle-fill', 'color' => '#0d9488', 'bg' => 'rgba(13,148,136,.07)',  'border' => 'rgba(13,148,136,.25)'],
                    ['label' => 'Archived Packages', 'value' => $packages->where('is_archived', true)->count(),  'icon' => 'archive-fill', 'color' => '#9b7b6e', 'bg' => 'rgba(155,123,110,.08)', 'border' => 'rgba(155,123,110,.28)'],
                ] as $card)
                <div class="col-md-4 col-12">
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
                                <th class="text-end pe-4">Actions</th>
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
                                <td class="ps-4">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="rounded flex-shrink-0 overflow-hidden d-flex align-items-center justify-content-center"
                                             style="width:38px;height:38px;min-width:38px;border:1px solid #f0e4dc;background:rgba(232,93,79,.07);">
                                            @if($pkg->image_url)
                                                <img src="{{ Storage::url($pkg->image_url) }}" alt="{{ $pkg->name }}"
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
                                            data-image="{{ $imageUrl }}">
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
                        <img id="viewImage" src="" alt="" class="w-100" style="max-height:220px;object-fit:cover;border-radius:12px;border:1px solid #f0e4dc;">
                    </div>
                    <div class="col-12 d-flex align-items-center justify-content-between">
                        <h4 class="fw-bold mb-0" id="viewName" style="color:#2d1f1c;font-family:'Playfair Display',serif;"></h4>
                        <span id="viewStatusBadge"></span>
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
                                    $imageUrl = $pkg->image_url ? Storage::url($pkg->image_url) : '';
                                @endphp
                                <tr>
                                    <td class="ps-4">
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="rounded flex-shrink-0 overflow-hidden d-flex align-items-center justify-content-center"
                                                 style="width:38px;height:38px;min-width:38px;border:1px solid #f0e4dc;background:rgba(155,123,110,.08);">
                                                @if($pkg->image_url)
                                                    <img src="{{ Storage::url($pkg->image_url) }}" alt="{{ $pkg->name }}"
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
                    <div class="row g-2 mb-4" id="guideDetailStats"></div>
                    <div class="row g-4">
                        <div class="col-md-4">
                            <div class="card" style="border-radius:14px;border:1px solid #f0e4dc;">
                                <div class="card-header bg-white border-0 py-3" style="border-radius:14px 14px 0 0;">
                                    <h6 class="fw-bold mb-0" style="color:#2d1f1c;"><i class="bi bi-bar-chart me-2" style="color:#0d9488"></i>Monthly Earnings</h6>
                                </div>
                                <div class="card-body p-0" id="guideMonthlyStats"></div>
                            </div>
                        </div>
                        <div class="col-md-8">
                            <div class="card mb-3" style="border-radius:14px;border:1px solid #f0e4dc;">
                                <div class="card-header bg-white border-0 py-3" style="border-radius:14px 14px 0 0;">
                                    <h6 class="fw-bold mb-0" style="color:#2d1f1c;"><i class="bi bi-star me-2" style="color:#e8a13d"></i>Ratings &amp; Reviews</h6>
                                </div>
                                <div class="card-body p-0" id="guideRatings"></div>
                            </div>
                            <div class="card" style="border-radius:14px;border:1px solid #f0e4dc;">
                                <div class="card-header bg-white border-0 py-3" style="border-radius:14px 14px 0 0;">
                                    <h6 class="fw-bold mb-0" style="color:#2d1f1c;"><i class="bi bi-calendar-week me-2" style="color:#e85d4f"></i>Recent Bookings</h6>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive">
                                        <table class="table align-middle mb-0">
                                            <thead style="background:#fefcf8;">
                                                <tr>
                                                    <th class="ps-4">Tourist</th><th>Package</th><th>Date</th>
                                                    <th>Group</th><th>Amount</th><th class="pe-4">Status</th>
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
        ? '<span class="badge rounded-pill" style="background:rgba(13,148,136,.1);color:#0d9488;"><i class="bi bi-circle-fill me-1" style="font-size:8px;"></i>Active</span>'
        : '<span class="badge rounded-pill" style="background:rgba(155,123,110,.12);color:#9b7b6e;"><i class="bi bi-circle-fill me-1" style="font-size:8px;"></i>Archived</span>';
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
        ? `<img src="${btn.dataset.image}" height="60" style="object-fit:cover;border-radius:10px;border:1px solid #f0e4dc;">
           <small class="ms-2" style="color:#9b7b6e;">Current image</small>`
        : '<small style="color:#9b7b6e;">No current image.</small>';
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
                : '<tr><td colspan="5" class="text-center py-4" style="color:#9b7b6e;">No tour guides registered yet.</td></tr>';
            document.getElementById('guidesLoading').style.display = 'none';
            document.getElementById('guidesContent').style.display = '';
            guidesLoaded = true;
        })
        .catch(() => {
            document.getElementById('guidesLoading').innerHTML = '<p class="py-4 text-center" style="color:#dc3545;">Couldn\'t load guides. Close this and try again.</p>';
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
            document.getElementById('guideDetailStats').innerHTML =
                pill('Average Rating', data.avg_rating, 'star-fill', '#e8a13d', 'rgba(232,161,61,.08)', 'rgba(232,161,61,.28)')
              + pill('Total Bookings', data.total_bookings, 'calendar-check', '#5c4038', 'rgba(92,64,56,.06)', 'rgba(92,64,56,.2)')
              + pill('Total Earnings', '₱' + Number(data.total_earnings).toLocaleString('en-PH',{minimumFractionDigits:2}), 'cash-coin', '#0d9488', 'rgba(13,148,136,.07)', 'rgba(13,148,136,.25)')
              + pill('Total Reviews', data.ratings.length, 'chat-left-text', '#9b7b6e', 'rgba(155,123,110,.08)', 'rgba(155,123,110,.28)')
              + pill('Exceeding Rate / hr', '₱' + Number(g.guide_rate ?? 50).toLocaleString('en-PH',{minimumFractionDigits:2}), 'cash-stack', '#e85d4f', 'rgba(232,93,79,.07)', 'rgba(232,93,79,.25)');
            document.getElementById('guideMonthlyStats').innerHTML = data.monthly_stats.length
                ? data.monthly_stats.map(s => `
                    <div class="d-flex justify-content-between align-items-center px-3 py-2" style="border-bottom:1px solid #f0e4dc;">
                        <div>
                            <div class="fw-semibold" style="color:#2d1f1c;">${s.month_name}</div>
                            <small style="color:#9b7b6e;">${s.total_bookings} tour${s.total_bookings!=1?'s':''}</small>
                        </div>
                        <div class="text-end">
                            <div class="fw-bold" style="color:#0d9488;">₱${Number(s.total_earnings).toLocaleString('en-PH',{minimumFractionDigits:2})}</div>
                            ${s.is_paid
                                ? '<span class="badge rounded-pill" style="background:rgba(13,148,136,.1);color:#0d9488;">Paid</span>'
                                : '<span class="badge rounded-pill" style="background:rgba(232,161,61,.12);color:#b8860b;">Pending</span>'}
                        </div>
                    </div>`).join('')
                : '<div class="text-center py-4" style="color:#9b7b6e;">No completed tours yet.</div>';
            document.getElementById('guideRatings').innerHTML = data.ratings.length
                ? data.ratings.map(r => `
                    <div class="px-3 py-3" style="border-bottom:1px solid #f0e4dc;">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="fw-semibold" style="color:#2d1f1c;">${r.tourist_name}</div>
                                <small style="color:#9b7b6e;">${r.package_name}</small>
                            </div>
                            <div class="text-end">
                                <div>${[1,2,3,4,5].map(i=>`<i class="bi bi-star-fill" style="font-size:12px;color:${i<=r.rating?'#e8a13d':'#f0e4dc'};"></i>`).join('')}</div>
                                <small style="color:#9b7b6e;">${r.created_at}</small>
                            </div>
                        </div>
                        ${r.comment?`<p class="small mb-0 mt-1 fst-italic" style="color:#5c4038;">"${r.comment}"</p>`:''}
                    </div>`).join('')
                : '<div class="text-center py-4" style="color:#9b7b6e;">No ratings yet.</div>';
            const sb = {
                pending:   ['rgba(232,161,61,.12)', '#b8860b'],
                accepted:  ['rgba(13,148,136,.1)',  '#0d9488'],
                completed: ['rgba(13,148,136,.1)',  '#0d9488'],
                rejected:  ['rgba(220,53,69,.1)',   '#dc3545'],
                cancelled: ['rgba(155,123,110,.12)','#9b7b6e'],
            };
            document.getElementById('guideBookings').innerHTML = data.bookings.length
                ? data.bookings.map(b => {
                    const c = sb[b.status] ?? ['rgba(155,123,110,.12)', '#9b7b6e'];
                    const label = b.status === 'pending_confirmation'
                        ? '<span class="badge rounded-pill" style="background:rgba(124,58,237,.1);color:#7c3aed;">Awaiting Confirmation</span>'
                        : `<span class="badge rounded-pill" style="background:${c[0]};color:${c[1]};">${b.status.replace('_',' ').replace(/\b\w/g,l=>l.toUpperCase())}</span>`;
                    return `
                    <tr>
                        <td class="ps-4 small" style="color:#2d1f1c;">${b.tourist_name}</td>
                        <td class="small" style="color:#5c4038;">${b.package_name}</td>
                        <td class="small" style="color:#5c4038;">${b.booking_date??'—'}</td>
                        <td class="small" style="color:#5c4038;">${b.group_size} pax</td>
                        <td class="fw-semibold" style="color:#e85d4f;">₱${Number(b.total_price).toLocaleString('en-PH',{minimumFractionDigits:2})}</td>
                        <td class="pe-4">${label}</td>
                    </tr>`;
                }).join('')
                : '<tr><td colspan="6" class="text-center py-4" style="color:#9b7b6e;">No bookings yet.</td></tr>';
            document.getElementById('guideDetailLoading').style.display = 'none';
            document.getElementById('guideDetailContent').style.display = '';
        })
        .catch(() => {
            document.getElementById('guideDetailLoading').innerHTML = '<p class="py-4 text-center" style="color:#dc3545;">Couldn\'t load guide details. Go back and try again.</p>';
        });
}

document.getElementById('backToGuides').addEventListener('click', function() {
    bootstrap.Modal.getInstance(document.getElementById('guideDetailModal')).hide();
    new bootstrap.Modal(document.getElementById('guidesModal')).show();
});
</script>
@endpush

@endsection