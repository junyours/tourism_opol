@extends('layouts.app')

@section('title', 'Edit Tourist Spot - Admin')

@section('content')
<div class="d-flex">
    @include('components.sidebar')
    
    <div class="main-content flex-grow-1">
        <div class="container-fluid py-4">
            <!-- Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2 class="mb-1">✏️ Edit Tourist Spot</h2>
                    <p class="text-muted mb-0">Update details for: <strong>{{ $spot->name }}</strong></p>
                </div>
                <div class="d-flex gap-2">
                    <!-- Active Toggle Button -->
                    @php
                        $isActive = old('is_active', $spot->is_active);
                    @endphp
                    <button type="button" id="toggleActiveBtn"
                            class="btn {{ $isActive ? 'btn-success' : 'btn-outline-secondary' }}"
                            data-active="{{ $isActive ? '1' : '0' }}">
                        <i class="bi {{ $isActive ? 'bi-toggle-on' : 'bi-toggle-off' }} me-1"></i>
                        <span id="toggleActiveLabel">{{ $isActive ? 'Active' : 'Inactive' }}</span>
                    </button>
                    <a href="{{ route('admin.spots.show', $spot->id) }}" class="btn btn-outline-primary">
                        <i class="bi bi-eye"></i> View Spot
                    </a>
                    <a href="{{ route('admin.spots.index') }}" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left"></i> Back to List
                    </a>
                </div>
            </div>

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

            <form method="POST" action="{{ route('admin.spots.update', $spot->id) }}" enctype="multipart/form-data" id="editSpotForm">
                @csrf
                @method('PUT')

                <!-- Hidden status & active fields -->
                <input type="hidden" name="status" value="{{ $spot->status }}">
                <input type="hidden" name="is_active" id="is_active" value="{{ $isActive ? '1' : '0' }}">

                <div class="row">
                    <!-- Full‑width column (no right sidebar) -->
                    <div class="col-lg-12">

                        <!-- Image Upload Section -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">📸 Images</h5>
                            </div>
                            <div class="card-body">
                                <!-- Featured Image -->
                                <div class="mb-4">
                                    <label class="form-label">Featured Image <span class="text-danger">*</span></label>
                                    @if($spot->image_url)
                                        <div class="mb-3" id="currentFeaturedWrapper">
                                            <p class="text-muted small mb-2">Current featured image:</p>
                                            <div class="position-relative d-inline-block">
                                                <img src="{{ $spot->image_url }}" alt="Current featured image"
                                                     class="img-fluid rounded" style="max-height: 200px; object-fit: cover;">
                                                <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-1"
                                                        onclick="showReplaceFeatureImage()" title="Replace image">
                                                    <i class="bi bi-pencil"></i> Replace
                                                </button>
                                            </div>
                                            <input type="hidden" name="keep_featured_image" id="keepFeaturedImage" value="1">
                                        </div>
                                        <div id="featuredReplaceWrapper" class="d-none">
                                            <p class="text-muted small mb-2">Upload a new featured image to replace the current one:</p>
                                            <div class="border-2 border-dashed rounded p-4 text-center"
                                                 style="border-color: #dee2e6; cursor: pointer;" id="featuredDropZone">
                                                <input type="file" name="featured_image" id="featuredImage"
                                                       class="d-none" accept="image/jpeg,image/jpg,image/png">
                                                <div id="featuredPlaceholder">
                                                    <i class="bi bi-cloud-upload" style="font-size: 3rem; color: #6c757d;"></i>
                                                    <p class="mb-1"><strong>Click to browse</strong> or drag & drop</p>
                                                    <small class="text-muted">JPG or PNG, max 5MB (1200x800px recommended)</small>
                                                </div>
                                                <div id="featuredPreview" class="d-none">
                                                    <img id="featuredPreviewImg" src="" alt="Preview"
                                                         class="img-fluid rounded" style="max-height: 300px;">
                                                    <button type="button" class="btn btn-sm btn-danger mt-2" onclick="removeFeaturedImage()">
                                                        <i class="bi bi-trash"></i> Remove
                                                    </button>
                                                </div>
                                            </div>
                                            <button type="button" class="btn btn-sm btn-outline-secondary mt-2" onclick="cancelReplaceFeatureImage()">
                                                <i class="bi bi-x"></i> Cancel Replace
                                            </button>
                                        </div>
                                    @else
                                        <div class="border-2 border-dashed rounded p-4 text-center"
                                             style="border-color: #dee2e6; cursor: pointer;" id="featuredDropZone">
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
                                                <button type="button" class="btn btn-sm btn-danger mt-2" onclick="removeFeaturedImage()">
                                                    <i class="bi bi-trash"></i> Remove
                                                </button>
                                            </div>
                                        </div>
                                    @endif
                                    @error('featured_image')
                                        <div class="text-danger small mt-1">{{ $message }}</div>
                                    @enderror
                                </div>

                                <!-- Gallery Images -->
                                <div class="mb-0">
                                    <label class="form-label">Gallery Images <span class="text-muted">(Optional - up to 10)</span></label>
                                    @if($spot->images && count($spot->images) > 0)
                                        <p class="text-muted small mb-2">Current gallery images (check to remove):</p>
                                        <div class="row mb-3" id="currentGalleryImages">
                                            @foreach($spot->images as $index => $imageUrl)
                                                <div class="col-md-3 mb-2" id="currentGallery{{ $index }}">
                                                    <div class="position-relative">
                                                        <img src="{{ $imageUrl }}" alt="Gallery image"
                                                             class="img-fluid rounded" style="height: 100px; object-fit: cover; width: 100%;">
                                                        <div class="form-check position-absolute top-0 start-0 m-1">
                                                            <input class="form-check-input" type="checkbox"
                                                                   name="remove_gallery[]" value="{{ $index }}"
                                                                   id="removeGallery{{ $index }}"
                                                                   onchange="toggleGalleryRemove({{ $index }})">
                                                            <label class="form-check-label text-white fw-bold small"
                                                                   for="removeGallery{{ $index }}"
                                                                   style="text-shadow: 1px 1px 2px black;">Remove</label>
                                                        </div>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                    <p class="text-muted small mb-2">Add new gallery images:</p>
                                    <div class="border-2 border-dashed rounded p-4 text-center"
                                         style="border-color: #dee2e6; cursor: pointer;" id="galleryDropZone">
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
                                        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                                               value="{{ old('name', $spot->name) }}" required>
                                        @error('name')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="col-md-12 mb-3">
                                        <label class="form-label">Description <span class="text-danger">*</span></label>
                                        <textarea name="description" rows="5" class="form-control @error('description') is-invalid @enderror"
                                                  required>{{ old('description', $spot->description) }}</textarea>
                                        @error('description')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Category <span class="text-danger">*</span></label>
                                        <select name="category_id" class="form-select @error('category_id') is-invalid @enderror" required>
                                            <option value="">Select Category</option>
                                            @foreach($categories as $category)
                                                <option value="{{ $category->id }}"
                                                    {{ old('category_id', $spot->category_id) == $category->id ? 'selected' : '' }}>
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
                                                <option value="{{ $barangay->id }}"
                                                    {{ old('barangay_id', $spot->barangay_id) == $barangay->id ? 'selected' : '' }}>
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
                                               value="{{ old('address', $spot->address) }}" required>
                                        @error('address')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Latitude</label>
                                        <input type="number" step="any" name="latitude" class="form-control @error('latitude') is-invalid @enderror"
                                               value="{{ old('latitude', $spot->latitude) }}" placeholder="e.g., 8.5333">
                                        @error('latitude')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Longitude</label>
                                        <input type="number" step="any" name="longitude" class="form-control @error('longitude') is-invalid @enderror"
                                               value="{{ old('longitude', $spot->longitude) }}" placeholder="e.g., 124.5667">
                                        @error('longitude')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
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
                                               value="{{ old('contact_person', $spot->contact_person) }}">
                                        @error('contact_person')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Phone Number</label>
                                        <input type="text" name="contact_phone" class="form-control @error('contact_phone') is-invalid @enderror"
                                               value="{{ old('contact_phone', $spot->contact_phone) }}">
                                        @error('contact_phone')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Email Address</label>
                                        <input type="email" name="contact_email" class="form-control @error('contact_email') is-invalid @enderror"
                                               value="{{ old('contact_email', $spot->contact_email) }}">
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
                                               value="{{ old('entrance_fee', $spot->entrance_fee ?? 0) }}">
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
                                            @php
                                                $selectedAmenities = old('amenities', $spot->amenities->pluck('name')->toArray() ?? []);
                                            @endphp
                                            @foreach($amenitiesList as $amenity)
                                                <div class="col-md-3 mb-2">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox"
                                                               name="amenities[]" value="{{ $amenity->name }}"
                                                               id="amenity{{ $amenity->id }}"
                                                               {{ in_array($amenity->name, $selectedAmenities) ? 'checked' : '' }}>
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
                                            @php
                                                $selectedActivities = old('activities', $spot->activities->pluck('name')->toArray() ?? []);
                                            @endphp
                                            @foreach($activitiesList as $activity)
                                                <div class="col-md-3 mb-2">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox"
                                                               name="activities[]" value="{{ $activity->name }}"
                                                               id="activity{{ $activity->id }}"
                                                               {{ in_array($activity->name, $selectedActivities) ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="activity{{ $activity->id }}">
                                                            {{ $activity->name }}
                                                        </label>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>

                                    <!-- Operating Hours — Improved UI from Create View -->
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
                                                $existingHours = $spot->operating_hours ?? [];
                                            @endphp

                                            @foreach($days as $key => $day)
                                                @php
                                                    $currentVal = old('operating_hours.' . $key, $existingHours[$key] ?? '');
                                                    $isWeekend = in_array($key, ['saturday', 'sunday']);
                                                    $closedChecked = ($currentVal === 'Closed');
                                                @endphp
                                                <div class="d-flex align-items-center gap-3 px-3 py-2 {{ !$loop->last ? 'border-bottom' : '' }} {{ $isWeekend ? 'bg-light' : '' }}">
                                                    <div style="width: 110px; flex-shrink: 0;">
                                                        <span class="fw-semibold" style="color:#2d1f1c;">{{ $day['label'] }}</span>
                                                        @if($isWeekend)
                                                            <span class="badge ms-1" style="font-size:9px; background-color:#e8f5e9; color:#2d6a4f;">Weekend</span>
                                                        @endif
                                                    </div>
                                                    <div class="form-check form-switch mb-0" style="flex-shrink:0;">
                                                        <input class="form-check-input"
                                                               type="checkbox"
                                                               id="closed_{{ $key }}"
                                                               onchange="toggleDay('{{ $key }}', this.checked)"
                                                               {{ $closedChecked ? 'checked' : '' }}>
                                                       <label class="form-check-label small fw-semibold" style="color:#495057;" for="closed_{{ $key }}">Closed</label>
                                                    </div>
                                                    <div class="flex-grow-1" id="hours_wrap_{{ $key }}">
                                                        <input type="text"
                                                               name="operating_hours[{{ $key }}]"
                                                               id="hours_{{ $key }}"
                                                               class="form-control form-control-sm"
                                                               placeholder="e.g. 8:00 AM – 5:00 PM"
                                                               value="{{ !$closedChecked ? $currentVal : '' }}"
                                                               {{ $closedChecked ? 'disabled' : '' }}>
                                                    </div>
                                                    <div class="d-flex gap-1" id="presets_{{ $key }}" {{ $closedChecked ? 'style=opacity:.3;pointer-events:none' : '' }}>
                                                        <button type="button"
                                                                class="btn btn-outline-secondary btn-sm py-0 px-2"
                                                                style="font-size:11px;"
                                                                onclick="setHour('{{ $key }}', '8:00 AM - 5:00 PM')">8–5</button>
                                                        <button type="button"
                                                                class="btn btn-outline-secondary btn-sm py-0 px-2"
                                                                style="font-size:11px;"
                                                                onclick="setHour('{{ $key }}', '9:00 AM - 6:00 PM')">9–6</button>
                                                        <button type="button"
                                                                class="btn btn-outline-secondary btn-sm py-0 px-2"
                                                                style="font-size:11px;"
                                                                onclick="setHour('{{ $key }}', 'Open 24 hours')">24hr</button>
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
                </div>

                <!-- Action Buttons (full width) -->
                <div class="row mt-2">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body py-3">
                                <div class="d-flex justify-content-center gap-3">
                                    <button type="submit" class="btn btn-primary px-5" id="submitBtn">
                                        <i class="bi bi-check-circle"></i> Save Changes
                                    </button>
                                    <a href="{{ route('admin.spots.index') }}" class="btn btn-outline-secondary px-5">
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
function btnSpinner(btn, label = '') {
    btn.disabled = true;
    btn.innerHTML = `<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>${label ? ' ' + label : ''}`;
}

function showReplaceFeatureImage() {
    document.getElementById('currentFeaturedWrapper').classList.add('d-none');
    document.getElementById('featuredReplaceWrapper').classList.remove('d-none');
    document.getElementById('keepFeaturedImage').value = '0';
    setupFeaturedDropZone();
}

function cancelReplaceFeatureImage() {
    document.getElementById('currentFeaturedWrapper').classList.remove('d-none');
    document.getElementById('featuredReplaceWrapper').classList.add('d-none');
    document.getElementById('keepFeaturedImage').value = '1';
    const input = document.getElementById('featuredImage');
    if (input) input.value = '';
    document.getElementById('featuredPlaceholder').classList.remove('d-none');
    document.getElementById('featuredPreview').classList.add('d-none');
}

function setupFeaturedDropZone() {
    const dropZone = document.getElementById('featuredDropZone');
    const input = document.getElementById('featuredImage');
    if (!dropZone || !input) return;

    dropZone.onclick = () => input.click();
    dropZone.ondragover = (e) => { e.preventDefault(); dropZone.style.borderColor = '#0d6efd'; };
    dropZone.ondragleave = () => { dropZone.style.borderColor = '#dee2e6'; };
    dropZone.ondrop = (e) => {
        e.preventDefault();
        dropZone.style.borderColor = '#dee2e6';
        if (e.dataTransfer.files.length > 0) {
            input.files = e.dataTransfer.files;
            previewFeaturedImage(e.dataTransfer.files[0]);
        }
    };
    input.onchange = (e) => { if (e.target.files.length > 0) previewFeaturedImage(e.target.files[0]); };
}

function previewFeaturedImage(file) {
    const reader = new FileReader();
    reader.onload = (e) => {
        document.getElementById('featuredPreviewImg').src = e.target.result;
        document.getElementById('featuredPlaceholder').classList.add('d-none');
        document.getElementById('featuredPreview').classList.remove('d-none');
    };
    reader.readAsDataURL(file);
}

function removeFeaturedImage() {
    document.getElementById('featuredImage').value = '';
    document.getElementById('featuredPlaceholder').classList.remove('d-none');
    document.getElementById('featuredPreview').classList.add('d-none');
}

function toggleGalleryRemove(index) {
    const wrapper = document.getElementById('currentGallery' + index);
    const checked = document.getElementById('removeGallery' + index).checked;
    if (wrapper) {
        wrapper.style.opacity = checked ? '0.4' : '1';
        const img = wrapper.querySelector('img');
        if (img) img.style.filter = checked ? 'grayscale(100%)' : '';
    }
}

// Gallery upload handling
const galleryDropZone = document.getElementById('galleryDropZone');
const galleryInput   = document.getElementById('galleryImages');
const galleryPreviews = document.getElementById('galleryPreviews');
let galleryFiles = [];

if (galleryDropZone) {
    galleryDropZone.onclick = () => galleryInput.click();
    galleryDropZone.ondragover = (e) => { e.preventDefault(); galleryDropZone.style.borderColor = '#0d6efd'; };
    galleryDropZone.ondragleave = () => { galleryDropZone.style.borderColor = '#dee2e6'; };
    galleryDropZone.ondrop = (e) => {
        e.preventDefault();
        galleryDropZone.style.borderColor = '#dee2e6';
        addGalleryImages(Array.from(e.dataTransfer.files));
    };
}

if (galleryInput) {
    galleryInput.onchange = (e) => addGalleryImages(Array.from(e.target.files));
}

function addGalleryImages(files) {
    files.forEach(file => {
        if (galleryFiles.length < 10 && file.type.startsWith('image/')) {
            galleryFiles.push(file);
        }
    });
    updateGalleryPreviews();
    updateGalleryInput();
}

function updateGalleryPreviews() {
    if (!galleryPreviews) return;
    galleryPreviews.innerHTML = '';
    galleryFiles.forEach((file, index) => {
        const reader = new FileReader();
        reader.onload = (e) => {
            const col = document.createElement('div');
            col.className = 'col-md-3';
            col.innerHTML = `
                <div class="position-relative">
                    <img src="${e.target.result}" class="img-fluid rounded" style="height:100px;object-fit:cover;width:100%;">
                    <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-1"
                            onclick="removeNewGalleryImage(${index})"><i class="bi bi-x"></i></button>
                    <span class="badge bg-primary position-absolute bottom-0 start-0 m-1">New</span>
                </div>`;
            galleryPreviews.appendChild(col);
        };
        reader.readAsDataURL(file);
    });
}

function removeNewGalleryImage(index) {
    galleryFiles.splice(index, 1);
    updateGalleryPreviews();
    updateGalleryInput();
}

function updateGalleryInput() {
    const dt = new DataTransfer();
    galleryFiles.forEach(f => dt.items.add(f));
    if (galleryInput) galleryInput.files = dt.files;
}

function openAddAmenityModal() {
    document.getElementById('newAmenityName').value = '';
    document.getElementById('amenityError').style.display = 'none';
    new bootstrap.Modal(document.getElementById('addAmenityModal')).show();
}

function openAddActivityModal() {
    document.getElementById('newActivityName').value = '';
    document.getElementById('activityError').style.display = 'none';
    new bootstrap.Modal(document.getElementById('addActivityModal')).show();
}

function saveAmenity() {
    const name = document.getElementById('newAmenityName').value.trim();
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

function saveActivity() {
    const name = document.getElementById('newActivityName').value.trim();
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

// ─── Operating Hours functions ───────────────────────────────────────────────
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

// ─── Active Toggle Button ──────────────────────────────────────────────────
const toggleBtn = document.getElementById('toggleActiveBtn');
const activeInput = document.getElementById('is_active');

if (toggleBtn) {
    toggleBtn.addEventListener('click', function() {
        const isActive = this.dataset.active === '1';
        const newActive = !isActive;
        
        // Update button appearance
        if (newActive) {
            this.classList.remove('btn-outline-secondary');
            this.classList.add('btn-success');
            this.innerHTML = '<i class="bi bi-toggle-on me-1"></i> <span id="toggleActiveLabel">Active</span>';
        } else {
            this.classList.remove('btn-success');
            this.classList.add('btn-outline-secondary');
            this.innerHTML = '<i class="bi bi-toggle-off me-1"></i> <span id="toggleActiveLabel">Inactive</span>';
        }
        
        this.dataset.active = newActive ? '1' : '0';
        activeInput.value = newActive ? '1' : '0';
    });
}

// Form submission
document.getElementById('submitBtn')?.addEventListener('click', function(e) {
    e.preventDefault();
    this.disabled = true;
    this.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span> Saving...';
    document.getElementById('editSpotForm').submit();
});

// Initialize featured drop zone on page load (when no existing image)
document.addEventListener('DOMContentLoaded', () => {
    const dropZone = document.getElementById('featuredDropZone');
    const input = document.getElementById('featuredImage');
    if (dropZone && input && !document.getElementById('currentFeaturedWrapper')) {
        setupFeaturedDropZone();
    }
});
</script>
@endsection