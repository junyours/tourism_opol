@extends('layouts.app')
@section('title', 'Tour Packages')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div class="d-flex align-items-center gap-3">
                <a href="{{ route('admin.tourguides.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left"></i>
                </a>
                <div>
                    <h2 class="fw-bold mb-1">📦 Tour Packages</h2>
                    <p class="text-muted mb-0">Packages are available to all tour guides by default. You can optionally assign to a specific guide.</p>
                </div>
            </div>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal">
                <i class="bi bi-plus-lg me-1"></i> New Package
            </button>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show">{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        @endif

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
                    <h4 class="fw-bold mb-0">{{ $packages->where('tour_guide_id', null)->count() }}</h4>
                    <small class="text-muted">Available to All Guides</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card text-center">
                    <h4 class="fw-bold mb-0">{{ $packages->whereNotNull('tour_guide_id')->count() }}</h4>
                    <small class="text-muted">Assigned to Specific Guide</small>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0">All Packages</h6>
                {{-- Filter tabs --}}
                <div class="btn-group btn-group-sm">
                    <button class="btn btn-outline-secondary active" onclick="filterPackages('all', this)">All</button>
                    <button class="btn btn-outline-secondary" onclick="filterPackages('general', this)">General</button>
                    <button class="btn btn-outline-secondary" onclick="filterPackages('assigned', this)">Assigned</button>
                </div>
            </div>
            <div class="card-body p-0">
                @if($packages->isEmpty())
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-box-seam" style="font-size:3rem"></i>
                        <p class="mt-2">No packages yet. Create one!</p>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover mb-0" id="packagesTable">
                            <thead class="table-light">
                                <tr>
                                    <th>Package</th>
                                    <th>Spots Included</th>
                                    <th>Assigned To</th>
                                    <th>Price</th>
                                    <th>Duration</th>
                                    <th>Group</th>
                                    <th>Bookings</th>
                                    <th>Status</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($packages as $pkg)
                                <tr data-type="{{ $pkg->tour_guide_id ? 'assigned' : 'general' }}">
                                    <td>
                                        <div class="fw-semibold">{{ $pkg->name }}</div>
                                        @if($pkg->description)
                                            <small class="text-muted">{{ Str::limit($pkg->description, 50) }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        @php $spotIds = is_array($pkg->spots_included) ? $pkg->spots_included : []; @endphp
                                        @if(count($spotIds) > 0)
                                            <span class="badge bg-info bg-opacity-10 text-info">{{ count($spotIds) }} spot{{ count($spotIds) != 1 ? 's' : '' }}</span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($pkg->tour_guide_id)
                                            <span class="badge bg-primary bg-opacity-10 text-primary">
                                                <i class="bi bi-person me-1"></i>{{ $pkg->tourGuide->full_name ?? '—' }}
                                            </span>
                                        @else
                                            <span class="badge bg-success bg-opacity-10 text-success">
                                                <i class="bi bi-people me-1"></i>All Guides
                                            </span>
                                        @endif
                                    </td>
                                    <td class="fw-bold text-primary">₱{{ number_format($pkg->price, 2) }}</td>
                                    <td>{{ $pkg->duration_hours ? $pkg->duration_hours . 'h' : '—' }}</td>
                                    <td>{{ $pkg->max_group_size }} pax</td>
                                    <td>{{ $pkg->completedBookings()->count() }}</td>
                                    <td>
                                        @if($pkg->is_active)
                                            <span class="badge bg-success">Active</span>
                                        @else
                                            <span class="badge bg-secondary">Inactive</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <button class="btn btn-sm btn-outline-primary"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editModal"
                                                data-id="{{ $pkg->id }}"
                                                data-name="{{ $pkg->name }}"
                                                data-description="{{ $pkg->description }}"
                                                data-price="{{ $pkg->price }}"
                                                data-duration="{{ $pkg->duration_hours }}"
                                                data-maxgroup="{{ $pkg->max_group_size }}"
                                                data-meeting="{{ $pkg->meeting_point }}"
                                                data-guide="{{ $pkg->tour_guide_id }}"
                                                data-active="{{ $pkg->is_active ? '1' : '0' }}"
                                                data-spots="{{ json_encode($pkg->spots_included ?? []) }}">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <form action="{{ route('admin.tourguides.packages.archive', $pkg->id) }}" method="POST" class="d-inline">
                                                @csrf @method('DELETE')
                                                <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Archive this package?')">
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

{{-- Create Modal --}}
<div class="modal fade" id="createModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form action="{{ route('admin.tourguides.packages.store') }}" method="POST">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">📦 New Tour Package</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">

                        {{-- Package Name --}}
                        <div class="col-12">
                            <label class="form-label fw-semibold">Package Name *</label>
                            <input type="text" name="name" class="form-control" placeholder="e.g. Opol Coastal Tour" required>
                        </div>

                        {{-- Description --}}
                        <div class="col-12">
                            <label class="form-label fw-semibold">Description</label>
                            <textarea name="description" class="form-control" rows="3" placeholder="What's included in this tour..."></textarea>
                        </div>

                        {{-- Price, Duration, Group --}}
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Price (₱) *</label>
                            <input type="number" name="price" class="form-control" step="0.01" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Duration (hours)</label>
                            <input type="number" name="duration_hours" class="form-control" min="1" placeholder="e.g. 4">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Max Group Size</label>
                            <input type="number" name="max_group_size" class="form-control" value="10" min="1">
                        </div>

                        {{-- Meeting Point --}}
                        <div class="col-12">
                            <label class="form-label fw-semibold">Meeting Point</label>
                            <input type="text" name="meeting_point" class="form-control" placeholder="e.g. Opol Municipal Hall Gate">
                        </div>

                        {{-- Spots --}}
                        <div class="col-12">
                            <label class="form-label fw-semibold">Spots Included</label>
                            <div class="border rounded p-3" style="max-height:200px;overflow-y:auto">
                                @foreach($spots as $spot)
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="spots_included[]" value="{{ $spot->id }}" id="spot_{{ $spot->id }}">
                                        <label class="form-check-label" for="spot_{{ $spot->id }}">
                                            {{ $spot->name }}
                                            <small class="text-muted">· {{ $spot->barangay }}</small>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- Assign to Guide (optional) --}}
                        <div class="col-12">
                            <label class="form-label fw-semibold">
                                Assign to Specific Tour Guide
                                <span class="badge bg-secondary ms-1">Optional</span>
                            </label>
                            <select name="tour_guide_id" class="form-select">
                                <option value="">— All Tour Guides (Default) —</option>
                                @foreach($guides as $guide)
                                    <option value="{{ $guide->id }}">{{ $guide->full_name }}</option>
                                @endforeach
                            </select>
                            <small class="text-muted">Leave blank to make this package available to all tour guides.</small>
                        </div>

                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-plus-lg me-1"></i> Create Package
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Edit Modal --}}
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="editForm" method="POST">
                @csrf @method('PUT')
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">✏️ Edit Package</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-semibold">Package Name *</label>
                            <input type="text" name="name" id="edit_name" class="form-control" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Description</label>
                            <textarea name="description" id="edit_description" class="form-control" rows="3"></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Price (₱) *</label>
                            <input type="number" name="price" id="edit_price" class="form-control" step="0.01" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Duration (hours)</label>
                            <input type="number" name="duration_hours" id="edit_duration" class="form-control" min="1">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Max Group Size</label>
                            <input type="number" name="max_group_size" id="edit_maxgroup" class="form-control" min="1">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Meeting Point</label>
                            <input type="text" name="meeting_point" id="edit_meeting" class="form-control">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Spots Included</label>
                            <div class="border rounded p-3" style="max-height:200px;overflow-y:auto" id="edit_spots_list">
                                @foreach($spots as $spot)
                                    <div class="form-check">
                                        <input class="form-check-input edit-spot-check" type="checkbox" name="spots_included[]" value="{{ $spot->id }}" id="edit_spot_{{ $spot->id }}">
                                        <label class="form-check-label" for="edit_spot_{{ $spot->id }}">
                                            {{ $spot->name }}
                                            <small class="text-muted">· {{ $spot->barangay }}</small>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">
                                Assign to Specific Tour Guide
                                <span class="badge bg-secondary ms-1">Optional</span>
                            </label>
                            <select name="tour_guide_id" id="edit_guide" class="form-select">
                                <option value="">— All Tour Guides (Default) —</option>
                                @foreach($guides as $guide)
                                    <option value="{{ $guide->id }}">{{ $guide->full_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_active" id="edit_active" value="1">
                                <label class="form-check-label fw-semibold" for="edit_active">Active</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
// Filter table
function filterPackages(type, btn) {
    document.querySelectorAll('.btn-group .btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    document.querySelectorAll('#packagesTable tbody tr').forEach(row => {
        if (type === 'all') row.style.display = '';
        else row.style.display = row.dataset.type === type ? '' : 'none';
    });
}

// Populate edit modal
document.getElementById('editModal').addEventListener('show.bs.modal', function(e) {
    const btn = e.relatedTarget;
    const id  = btn.dataset.id;

    document.getElementById('editForm').action = `/admin/tour-guides/packages/${id}`;
    document.getElementById('edit_name').value        = btn.dataset.name;
    document.getElementById('edit_description').value = btn.dataset.description || '';
    document.getElementById('edit_price').value       = btn.dataset.price;
    document.getElementById('edit_duration').value    = btn.dataset.duration || '';
    document.getElementById('edit_maxgroup').value    = btn.dataset.maxgroup || '';
    document.getElementById('edit_meeting').value     = btn.dataset.meeting || '';
    document.getElementById('edit_active').checked   = btn.dataset.active === '1';
    document.getElementById('edit_guide').value       = btn.dataset.guide || '';

    // Restore spot checkboxes
    const selectedSpots = JSON.parse(btn.dataset.spots || '[]');
    document.querySelectorAll('.edit-spot-check').forEach(cb => {
        cb.checked = selectedSpots.includes(cb.value);
    });
});
</script>
@endpush

@endsection