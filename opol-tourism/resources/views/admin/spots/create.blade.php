@extends('layouts.app')

@section('title', 'Add Tourist Spot - Admin')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">
        <div class="container-fluid py-4">
            <!-- Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2 class="mb-1">➕ Add New Tourist Spot</h2>
                    <p class="text-muted mb-0">Create a new tourist destination</p>
                </div>
                <a href="{{ route('admin.spots.index') }}" class="btn btn-outline-secondary" onclick="btnSpinner(this)">
                    <i class="bi bi-arrow-left"></i> Back to List
                </a>
            </div>

            <!-- Error Messages -->
            @if($errors->any())
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <h6 class="alert-heading"><i class="bi bi-exclamation-triangle me-2"></i>Please fix the following errors:</h6>
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            <!-- Create Form -->
            <form method="POST" action="{{ route('admin.spots.store') }}" enctype="multipart/form-data" id="createSpotForm">
                @csrf

                <div class="row">

                    <!-- Left Column -->
                    <div class="col-lg-8">

                        <!-- Image Upload Section -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">📸 Images</h5>
                            </div>
                            <div class="card-body">
                                <!-- Featured Image -->
                                <div class="mb-4">
                                    <label class="form-label">Featured Image <span class="text-danger">*</span></label>
                                    <div class="border-2 border-dashed rounded p-4 text-center"
                                        style="border-color: #dee2e6; cursor: pointer;"
                                        id="featuredDropZone">
                                        <input type="file" name="featured_image" id="featuredImage"
                                            class="d-none" accept="image/jpeg,image/jpg,image/png" required>
                                        <div id="featuredPlaceholder">
                                            <i class="bi bi-cloud-upload" style="font-size: 3rem; color: #6c757d;"></i>
                                            <p class="mb-1"><strong>Click to browse</strong> or drag & drop</p>
                                            <small class="text-muted">JPG or PNG, max 5MB (1200x800px recommended)</small>
                                        </div>
                                        <div id="featuredPreview" class="d-none">
                                            <img id="featuredPreviewImg" src="" alt="Preview"
                                                class="img-fluid rounded" style="max-height: 300px;">
                                            <button type="button" class="btn btn-sm btn-danger mt-2"
                                                    onclick="removeFeaturedImage()">
                                                <i class="bi bi-trash"></i> Remove
                                            </button>
                                        </div>
                                    </div>
                                    @error('featured_image')
                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                    @enderror
                                </div>

                                <!-- Gallery Images -->
                                <div class="mb-0">
                                    <label class="form-label">Gallery Images <span class="text-muted">(Optional - up to 10)</span></label>
                                    <div class="border-2 border-dashed rounded p-4 text-center"
                                        style="border-color: #dee2e6; cursor: pointer;"
                                        id="galleryDropZone">
                                        <input type="file" name="gallery_images[]" id="galleryImages"
                                            class="d-none" accept="image/jpeg,image/jpg,image/png" multiple>
                                        <div id="galleryPlaceholder">
                                            <i class="bi bi-images" style="font-size: 3rem; color: #6c757d;"></i>
                                            <p class="mb-1"><strong>Click to browse</strong> or drag & drop</p>
                                            <small class="text-muted">JPG or PNG, max 2MB each, up to 10 images</small>
                                        </div>
                                    </div>
                                    <div id="galleryPreviews" class="row mt-3 g-2"></div>
                                    @error('gallery_images.*')
                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <!-- Basic Information -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">📝 Basic Information</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-12 mb-3">
                                        <label class="form-label">Spot Name <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <input type="text" name="name" id="spotName"
                                                class="form-control @error('name') is-invalid @enderror"
                                                value="{{ old('name') }}"
                                                placeholder="e.g., Opol Beach Resort"
                                                autocomplete="off"
                                                required>
                                            <span class="input-group-text d-none" id="nameCheckSpinner">
                                                <span class="spinner-border spinner-border-sm text-secondary" role="status"></span>
                                            </span>
                                        </div>
                                        <div class="invalid-feedback d-block" id="nameCheckFeedback">
                                            @error('name'){{ $message }}@enderror
                                        </div>
                                        <div class="valid-feedback d-block text-success d-none" id="nameCheckSuccess">
                                            <i class="bi bi-check-circle-fill"></i> Name is available
                                        </div>
                                    </div>

                                    <div class="col-md-12 mb-3">
                                        <label class="form-label">Description <span class="text-danger">*</span></label>
                                        <textarea name="description" rows="5" class="form-control @error('description') is-invalid @enderror"
                                                placeholder="Describe the tourist spot, its attractions, and what makes it special..." required>{{ old('description') }}</textarea>
                                        @error('description')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                        <small class="text-muted">Provide a detailed description to help tourists know what to expect.</small>
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Category <span class="text-danger">*</span></label>
                                        <select name="category_id" class="form-select @error('category_id') is-invalid @enderror" required>
                                            <option value="">Select Category</option>
                                            @foreach($categories as $category)
                                                <option value="{{ $category->id }}" {{ old('category_id') == $category->id ? 'selected' : '' }}>
                                                    {{ $category->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                        @error('category_id')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Barangay <span class="text-danger">*</span></label>
                                        <select name="barangay_id" class="form-select @error('barangay_id') is-invalid @enderror" required>
                                            <option value="">Select Barangay</option>
                                            @foreach($barangays as $barangay)
                                                <option value="{{ $barangay->id }}" {{ old('barangay_id') == $barangay->id ? 'selected' : '' }}>
                                                    {{ $barangay->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                        @error('barangay_id')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Location Information -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">📍 Location</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-12 mb-3">
                                        <label class="form-label">Address <span class="text-danger">*</span></label>
                                        <input type="text" name="address" class="form-control @error('address') is-invalid @enderror"
                                            value="{{ old('address') }}" placeholder="Street address or landmark" required>
                                        @error('address')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Latitude</label>
                                        <input type="number" step="any" name="latitude" class="form-control @error('latitude') is-invalid @enderror"
                                            value="{{ old('latitude') }}" placeholder="e.g., 8.5333">
                                        @error('latitude')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                        <small class="text-muted">Optional - for map integration</small>
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Longitude</label>
                                        <input type="number" step="any" name="longitude" class="form-control @error('longitude') is-invalid @enderror"
                                            value="{{ old('longitude') }}" placeholder="e.g., 124.5667">
                                        @error('longitude')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                        <small class="text-muted">Optional - for map integration</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Contact Information -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">📞 Contact Information</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Contact Person</label>
                                        <input type="text" name="contact_person" class="form-control @error('contact_person') is-invalid @enderror"
                                            value="{{ old('contact_person') }}" placeholder="Full name">
                                        @error('contact_person')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Phone Number</label>
                                        <input type="text" name="contact_phone" class="form-control @error('contact_phone') is-invalid @enderror"
                                            value="{{ old('contact_phone') }}" placeholder="09XX-XXX-XXXX">
                                        @error('contact_phone')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Email Address</label>
                                        <input type="email" name="contact_email" class="form-control @error('contact_email') is-invalid @enderror"
                                            value="{{ old('contact_email') }}" placeholder="email@example.com">
                                        @error('contact_email')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Additional Details -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">ℹ️ Additional Details</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-12 mb-3">
                                        <label class="form-label">Entrance Fee (PHP)</label>
                                        <input type="number" step="0.01" name="entrance_fee" class="form-control @error('entrance_fee') is-invalid @enderror"
                                            value="{{ old('entrance_fee', 0) }}" placeholder="0.00">
                                        @error('entrance_fee')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                        <small class="text-muted">Enter 0 if free entrance</small>
                                    </div>

                                    <div class="col-md-12 mb-3">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <label class="form-label mb-0">Amenities</label>
                                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="openAddAmenityModal()">
                                                <i class="bi bi-plus-circle"></i> Add New
                                            </button>
                                        </div>
                                        <div class="row" id="amenitiesList">
                                            @foreach($amenitiesList as $amenity)
                                                <div class="col-md-3 mb-2">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox"
                                                            name="amenities[]" value="{{ $amenity->name }}"
                                                            id="amenity{{ $amenity->id }}">
                                                        <label class="form-check-label" for="amenity{{ $amenity->id }}">
                                                            {{ $amenity->name }}
                                                        </label>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>

                                    <div class="col-md-12 mb-3">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <label class="form-label mb-0">Activities</label>
                                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="openAddActivityModal()">
                                                <i class="bi bi-plus-circle"></i> Add New
                                            </button>
                                        </div>
                                        <div class="row" id="activitiesList">
                                            @foreach($activitiesList as $activity)
                                                <div class="col-md-3 mb-2">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox"
                                                            name="activities[]" value="{{ $activity->name }}"
                                                            id="activity{{ $activity->id }}">
                                                        <label class="form-check-label" for="activity{{ $activity->id }}">
                                                            {{ $activity->name }}
                                                        </label>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>

                                    {{-- ── Operating Hours (improved UX) ── --}}
                                    <div class="col-md-12 mb-0">
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <label class="form-label mb-0">🕐 Operating Hours</label>
                                            <div class="d-flex gap-2">
                                                <button type="button" class="btn btn-sm btn-outline-success" onclick="setAllHours('8:00 AM - 5:00 PM')">
                                                    <i class="bi bi-sun"></i> Set All Daytime
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-info" onclick="setAllHours('Open 24 hours')">
                                                         <i class="bi bi-clock"> </i> Set All 24 Hours
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="clearAllHours()">
                                                    <i class="bi bi-x-circle"></i> Clear All
                                                </button>
                                            </div>
                                        </div>

                                        <div class="border rounded overflow-hidden">
                                            @php
                                                $days = [
                                                    'monday'    => ['label' => 'Monday',    'short' => 'Mon', 'icon' => '📅'],
                                                    'tuesday'   => ['label' => 'Tuesday',   'short' => 'Tue', 'icon' => '📅'],
                                                    'wednesday' => ['label' => 'Wednesday', 'short' => 'Wed', 'icon' => '📅'],
                                                    'thursday'  => ['label' => 'Thursday',  'short' => 'Thu', 'icon' => '📅'],
                                                    'friday'    => ['label' => 'Friday',    'short' => 'Fri', 'icon' => '📅'],
                                                    'saturday'  => ['label' => 'Saturday',  'short' => 'Sat', 'icon' => '🌅'],
                                                    'sunday'    => ['label' => 'Sunday',    'short' => 'Sun', 'icon' => '🌅'],
                                                ];
                                            @endphp

                                            @foreach($days as $key => $day)
                                                @php $isWeekend = in_array($key, ['saturday', 'sunday']); @endphp
                                                <div class="d-flex align-items-center gap-3 px-3 py-2 {{ !$loop->last ? 'border-bottom' : '' }} {{ $isWeekend ? 'bg-light' : '' }}">
                                                    {{-- Day label --}}
                                                    <div style="width: 110px; flex-shrink: 0;">
                                                        <span class="fw-semibold" style="color:#2d1f1c;">
    {{ $day['label'] }}
</span>
                                                        @if($isWeekend)
                                                            <span class="badge ms-1" style="font-size:9px; background-color:#e8f5e9; color:#2d6a4f;">Weekend</span>
                                                        @endif
                                                    </div>

                                                    {{-- Closed toggle --}}
                                                    <div class="form-check form-switch mb-0" style="flex-shrink:0;">
                                                        <input class="form-check-input"
                                                               type="checkbox"
                                                               id="closed_{{ $key }}"
                                                               onchange="toggleDay('{{ $key }}', this.checked)"
                                                               {{ old('operating_hours.' . $key) === 'Closed' ? 'checked' : '' }}>
                                                       <label class="form-check-label small fw-semibold" style="color:#495057;" for="closed_{{ $key }}">Closed</label>
                                                    </div>

                                                    {{-- Hours input --}}
                                                    <div class="flex-grow-1" id="hours_wrap_{{ $key }}">
                                                        <input type="text"
                                                               name="operating_hours[{{ $key }}]"
                                                               id="hours_{{ $key }}"
                                                               class="form-control form-control-sm"
                                                               placeholder="e.g. 8:00 AM – 5:00 PM"
                                                               value="{{ old('operating_hours.' . $key) !== 'Closed' ? old('operating_hours.' . $key) : '' }}"
                                                               {{ old('operating_hours.' . $key) === 'Closed' ? 'disabled' : '' }}>
                                                    </div>

                                                    {{-- Quick presets --}}
                                                    <div class="d-flex gap-1" id="presets_{{ $key }}" {{ old('operating_hours.' . $key) === 'Closed' ? 'style=opacity:.3;pointer-events:none' : '' }}>
                                                        <button type="button"
                                                                class="btn btn-outline-secondary btn-sm py-0 px-2"
                                                                style="font-size:11px;"
                                                                onclick="setHour('{{ $key }}', '8:00 AM - 5:00 PM')"
                                                                title="8AM–5PM">
                                                            8–5
                                                        </button>
                                                        <button type="button"
                                                                class="btn btn-outline-secondary btn-sm py-0 px-2"
                                                                style="font-size:11px;"
                                                                onclick="setHour('{{ $key }}', '9:00 AM - 6:00 PM')"
                                                                title="9AM–6PM">
                                                            9–6
                                                        </button>
                                                        <button type="button"
                                                                class="btn btn-outline-secondary btn-sm py-0 px-2"
                                                                style="font-size:11px;"
                                                                onclick="setHour('{{ $key }}', 'Open 24 hours')"
                                                                title="Open 24 hours">
                                                                         24hr
                                                        </button>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                        <small class="text-muted mt-1 d-block">Leave blank if hours are not applicable for that day.</small>
                                    </div>

                                </div>
                            </div>
                        </div>

                    </div>
                    <!-- End Left Column -->

                    <!-- Right Column -->
                    <div class="col-lg-4">
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">⚙️ Status & Settings</h5>
                            </div>
                            <div class="card-body">
                                <div class="mb-0">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="is_active"
                                            id="is_active" value="1" {{ old('is_active', true) ? 'checked' : '' }}>
                                        <label class="form-check-label" for="is_active">
                                            <strong>Active Status</strong>
                                        </label>
                                    </div>
                                    <small class="text-muted">Uncheck to save as draft (hidden from tourists)</small>
                                </div>

                                <hr>

                                <div class="alert alert-info mb-0">
                                    <h6 class="alert-heading"><i class="bi bi-qr-code me-2"></i>QR Code</h6>
                                    <p class="small mb-0">A unique QR code will be automatically generated when you save this spot.</p>
                                </div>
                            </div>
                        </div>

                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">💡 Tips</h5>
                            </div>
                            <div class="card-body">
                                <ul class="small mb-0">
                                    <li class="mb-2">Write a detailed description to attract more tourists</li>
                                    <li class="mb-2">Add accurate GPS coordinates for map integration</li>
                                    <li class="mb-2">Select all applicable amenities and activities</li>
                                    <li class="mb-0">Download and print the QR code to display at the location</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <!-- End Right Column -->

                </div>

                <!-- Action Buttons -->
                <div class="row mt-2">
                    <div class="col-lg-8">
                        <div class="card">
                            <div class="card-body py-3">
                                <div class="d-flex justify-content-center gap-3">
                                    <button type="button" class="btn btn-primary px-5" id="submitBtn"
                                            onclick="handleSubmit(this)">
                                        <i class="bi bi-check-circle"></i> Create Tourist Spot
                                    </button>
                                    <a href="{{ route('admin.spots.index') }}" class="btn btn-outline-secondary px-5"
                                       onclick="btnSpinner(this)">
                                        <i class="bi bi-x-circle"></i> Cancel
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </form>
        </div>
    </div>
</div>

<!-- Add Amenity Modal -->
<div class="modal fade" id="addAmenityModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Amenity</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Amenity Name</label>
                    <input type="text" id="newAmenityName" class="form-control" placeholder="e.g., Playground, Pet-friendly">
                    <div id="amenityError" class="text-danger small mt-1" style="display:none;"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="saveAmenity()">
                    <i class="bi bi-check-circle"></i> Add & Use
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Add Activity Modal -->
<div class="modal fade" id="addActivityModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Activity</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Activity Name</label>
                    <input type="text" id="newActivityName" class="form-control" placeholder="e.g., Kayaking, Snorkeling">
                    <div id="activityError" class="text-danger small mt-1" style="display:none;"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="saveActivity()">
                    <i class="bi bi-check-circle"></i> Add & Use
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// ─── Helpers ─────────────────────────────────────────────────────────────────
function btnSpinner(btn, label = '') {
    btn.disabled = true;
    btn.innerHTML = `<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>${label ? ' ' + label : ''}`;
}

// ─── Operating Hours ──────────────────────────────────────────────────────────
function toggleDay(day, isClosed) {
    const input   = document.getElementById('hours_' + day);
    const presets = document.getElementById('presets_' + day);
    if (isClosed) {
        input.value    = 'Closed';
        input.disabled = true;
        presets.style.opacity       = '0.3';
        presets.style.pointerEvents = 'none';
    } else {
        input.value    = '';
        input.disabled = false;
        presets.style.opacity       = '1';
        presets.style.pointerEvents = 'auto';
    }
}

function setHour(day, value) {
    const input   = document.getElementById('hours_' + day);
    const closed  = document.getElementById('closed_' + day);
    if (closed.checked) { closed.checked = false; toggleDay(day, false); }
    input.value = value;
}

function setAllHours(value) {
    ['monday','tuesday','wednesday','thursday','friday','saturday','sunday'].forEach(day => {
        setHour(day, value);
    });
}

function clearAllHours() {
    ['monday','tuesday','wednesday','thursday','friday','saturday','sunday'].forEach(day => {
        const input  = document.getElementById('hours_' + day);
        const closed = document.getElementById('closed_' + day);
        closed.checked = false;
        input.disabled = false;
        input.value    = '';
        const presets  = document.getElementById('presets_' + day);
        presets.style.opacity       = '1';
        presets.style.pointerEvents = 'auto';
    });
}

// ─── Add Amenity ──────────────────────────────────────────────────────────────
function openAddAmenityModal() {
    document.getElementById('newAmenityName').value = '';
    document.getElementById('amenityError').style.display = 'none';
    new bootstrap.Modal(document.getElementById('addAmenityModal')).show();
}

function saveAmenity() {
    const name     = document.getElementById('newAmenityName').value.trim();
    const errorDiv = document.getElementById('amenityError');
    if (!name) { errorDiv.textContent = 'Please enter an amenity name'; errorDiv.style.display = 'block'; return; }
    fetch('{{ route("admin.amenities.store") }}', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        body: JSON.stringify({ name })
    }).then(r => r.json()).then(data => {
        if (data.success) {
            const a = data.amenity;
            document.getElementById('amenitiesList').insertAdjacentHTML('beforeend', `
                <div class="col-md-3 mb-2"><div class="form-check">
                    <input class="form-check-input" type="checkbox" name="amenities[]" value="${a.name}" id="amenity${a.id}" checked>
                    <label class="form-check-label" for="amenity${a.id}">${a.name}</label>
                </div></div>`);
            bootstrap.Modal.getInstance(document.getElementById('addAmenityModal')).hide();
        }
    }).catch(e => { errorDiv.textContent = 'Error: ' + e.message; errorDiv.style.display = 'block'; });
}

// ─── Add Activity ─────────────────────────────────────────────────────────────
function openAddActivityModal() {
    document.getElementById('newActivityName').value = '';
    document.getElementById('activityError').style.display = 'none';
    new bootstrap.Modal(document.getElementById('addActivityModal')).show();
}

function saveActivity() {
    const name     = document.getElementById('newActivityName').value.trim();
    const errorDiv = document.getElementById('activityError');
    if (!name) { errorDiv.textContent = 'Please enter an activity name'; errorDiv.style.display = 'block'; return; }
    fetch('{{ route("admin.activities.store") }}', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        body: JSON.stringify({ name })
    }).then(r => r.json()).then(data => {
        if (data.success) {
            const a = data.activity;
            document.getElementById('activitiesList').insertAdjacentHTML('beforeend', `
                <div class="col-md-3 mb-2"><div class="form-check">
                    <input class="form-check-input" type="checkbox" name="activities[]" value="${a.name}" id="activity${a.id}" checked>
                    <label class="form-check-label" for="activity${a.id}">${a.name}</label>
                </div></div>`);
            bootstrap.Modal.getInstance(document.getElementById('addActivityModal')).hide();
        }
    }).catch(e => { errorDiv.textContent = 'Error: ' + e.message; errorDiv.style.display = 'block'; });
}

// ─── Featured Image ───────────────────────────────────────────────────────────
const featuredDropZone    = document.getElementById('featuredDropZone');
const featuredInput       = document.getElementById('featuredImage');
const featuredPlaceholder = document.getElementById('featuredPlaceholder');
const featuredPreview     = document.getElementById('featuredPreview');
const featuredPreviewImg  = document.getElementById('featuredPreviewImg');

featuredDropZone.addEventListener('click', () => featuredInput.click());
featuredDropZone.addEventListener('dragover', e => { e.preventDefault(); featuredDropZone.style.borderColor = '#0d6efd'; });
featuredDropZone.addEventListener('dragleave', () => { featuredDropZone.style.borderColor = '#dee2e6'; });
featuredDropZone.addEventListener('drop', e => {
    e.preventDefault();
    featuredDropZone.style.borderColor = '#dee2e6';
    if (e.dataTransfer.files.length > 0) {
        featuredInput.files = e.dataTransfer.files;
        previewFeaturedImage(e.dataTransfer.files[0]);
    }
});
featuredInput.addEventListener('change', e => { if (e.target.files.length > 0) previewFeaturedImage(e.target.files[0]); });

function previewFeaturedImage(file) {
    const reader = new FileReader();
    reader.onload = e => {
        featuredPreviewImg.src = e.target.result;
        featuredPlaceholder.classList.add('d-none');
        featuredPreview.classList.remove('d-none');
    };
    reader.readAsDataURL(file);
}
function removeFeaturedImage() {
    featuredInput.value = '';
    featuredPlaceholder.classList.remove('d-none');
    featuredPreview.classList.add('d-none');
}

// ─── Gallery Images ───────────────────────────────────────────────────────────
const galleryDropZone = document.getElementById('galleryDropZone');
const galleryInput    = document.getElementById('galleryImages');
const galleryPreviews = document.getElementById('galleryPreviews');
let galleryFiles = [];

galleryDropZone.addEventListener('click', () => galleryInput.click());
galleryDropZone.addEventListener('dragover', e => { e.preventDefault(); galleryDropZone.style.borderColor = '#0d6efd'; });
galleryDropZone.addEventListener('dragleave', () => { galleryDropZone.style.borderColor = '#dee2e6'; });
galleryDropZone.addEventListener('drop', e => { e.preventDefault(); galleryDropZone.style.borderColor = '#dee2e6'; addGalleryImages(Array.from(e.dataTransfer.files)); });
galleryInput.addEventListener('change', e => addGalleryImages(Array.from(e.target.files)));

function addGalleryImages(files) {
    files.forEach(file => {
        if (galleryFiles.length < 10 && file.type.startsWith('image/')) galleryFiles.push(file);
    });
    updateGalleryPreviews();
    updateGalleryInput();
}
function updateGalleryPreviews() {
    galleryPreviews.innerHTML = '';
    galleryFiles.forEach((file, index) => {
        const reader = new FileReader();
        reader.onload = e => {
            const col = document.createElement('div');
            col.className = 'col-md-3';
            col.innerHTML = `<div class="position-relative">
                <img src="${e.target.result}" class="img-fluid rounded" style="height:150px;object-fit:cover;width:100%;">
                <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-1"
                    onclick="removeGalleryImage(${index})"><i class="bi bi-x"></i></button>
            </div>`;
            galleryPreviews.appendChild(col);
        };
        reader.readAsDataURL(file);
    });
}
function removeGalleryImage(index) { galleryFiles.splice(index, 1); updateGalleryPreviews(); updateGalleryInput(); }
function updateGalleryInput() { const dt = new DataTransfer(); galleryFiles.forEach(f => dt.items.add(f)); galleryInput.files = dt.files; }

// ─── Duplicate Name Check ─────────────────────────────────────────────────────
const spotNameInput      = document.getElementById('spotName');
const nameCheckFeedback  = document.getElementById('nameCheckFeedback');
const nameCheckSuccess   = document.getElementById('nameCheckSuccess');
const nameCheckSpinner   = document.getElementById('nameCheckSpinner');
let nameCheckTimer       = null;
let nameIsValid          = true;

spotNameInput.addEventListener('input', function () {
    clearTimeout(nameCheckTimer);
    const name = this.value.trim();
    this.classList.remove('is-valid', 'is-invalid');
    nameCheckFeedback.textContent = '';
    nameCheckSuccess.classList.add('d-none');
    nameIsValid = true;
    if (name.length < 2) { nameCheckSpinner.classList.add('d-none'); return; }
    nameCheckSpinner.classList.remove('d-none');
    nameCheckTimer = setTimeout(() => {
        fetch(`{{ route('admin.spots.checkName') }}?name=${encodeURIComponent(name)}`)
            .then(r => r.json())
            .then(data => {
                nameCheckSpinner.classList.add('d-none');
                if (data.exists) {
                    spotNameInput.classList.add('is-invalid');
                    spotNameInput.classList.remove('is-valid');
                    nameCheckFeedback.textContent = 'A tourist spot with this name already exists.';
                    nameIsValid = false;
                } else {
                    spotNameInput.classList.add('is-valid');
                    spotNameInput.classList.remove('is-invalid');
                    nameCheckFeedback.textContent = '';
                    nameCheckSuccess.classList.remove('d-none');
                    nameIsValid = true;
                }
            })
            .catch(() => { nameCheckSpinner.classList.add('d-none'); nameIsValid = true; });
    }, 500);
});

// ─── Submit ───────────────────────────────────────────────────────────────────
function handleSubmit(btn) {
    if (!nameCheckSpinner.classList.contains('d-none')) { setTimeout(() => handleSubmit(btn), 300); return; }
    if (!nameIsValid) {
        spotNameInput.focus();
        spotNameInput.classList.add('is-invalid');
        nameCheckFeedback.textContent = 'A tourist spot with this name already exists.';
        return;
    }
    btnSpinner(btn, 'Creating...');
    document.getElementById('createSpotForm').submit();
}
</script>

@endsection