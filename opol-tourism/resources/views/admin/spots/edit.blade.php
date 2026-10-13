@extends('layouts.app')

@section('title', 'Edit Tourist Spot - Admin')

@push('styles')
<link href="{{ asset('css/mapbox/mapbox-gl.css') }}" rel="stylesheet">
@endpush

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
                    @php $isActive = old('is_active', $spot->is_active); @endphp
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

            {{-- Inactive reason banner — visible whenever the spot is
                 currently inactive, so the admin can see WHY without
                 needing to remember or re-open the toggle modal. --}}
            @if(!$isActive && $spot->inactive_reason)
            <div class="alert alert-warning d-flex align-items-start gap-2 mb-4" id="inactiveReasonBanner">
                <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                <div>
                    <strong>This spot is currently inactive.</strong>
                    <div class="small mt-1">Reason: <span id="inactiveReasonBannerTxt">{{ $spot->inactive_reason }}</span></div>
                </div>
            </div>
            @endif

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

                <input type="hidden" name="status"    value="{{ $spot->status }}">
                <input type="hidden" name="is_active" id="is_active" value="{{ $isActive ? '1' : '0' }}">
                {{-- The reason given when marking this spot inactive — required
                     before the toggle above is actually allowed to flip off,
                     enforced client-side by the modal below. Pre-filled with
                     the spot's existing reason so re-editing works too. --}}
                <input type="hidden" name="inactive_reason" id="inactive_reason" value="{{ old('inactive_reason', $spot->inactive_reason) }}">

                {{-- Hidden file inputs — JS populates via DataTransfer for new uploads --}}
                <input type="file" id="_newFeatInput" name="featured_image"   class="d-none" accept="image/jpeg,image/jpg,image/png">
                <input type="file" id="_newGalInput"  name="gallery_images[]" class="d-none" accept="image/jpeg,image/jpg,image/png" multiple>

                {{--
                    PROTOCOL (sent on every submit):
                    keep_featured_image         "1" = original featured unchanged, "0" = changed
                    featured_from_gallery_index origIndex of gallery item promoted to featured, or ""
                    demote_featured_to_gallery  "1" = old featured must be moved into gallery (swap),
                                                "0" = old featured is discarded (direct replace)
                    demoted_featured_path       storage path of the old featured image being demoted
                                                (only meaningful when demote_featured_to_gallery="1")
                    gallery_order[]             ordered list of slots; each value is either:
                                                  an origIndex integer string  → existing kept gallery image
                                                  "__demoted__"               → slot for the demoted featured
                                                  "__new__"                   → slot for a new file upload
                    remove_gallery[]            origIndex values to delete from DB gallery
                    gallery_images[] (files)    new gallery file uploads
                    featured_image (file)       new featured file upload (if any)
                --}}
                <input type="hidden" name="keep_featured_image"         id="keepFeaturedImage"    value="1">
                <input type="hidden" name="featured_from_gallery_index" id="featFromGalleryIndex" value="">
                <input type="hidden" name="demote_featured_to_gallery"  id="demoteFeatToGallery"  value="0">
                <input type="hidden" name="demoted_featured_path"       id="demotedFeatPath"      value="">
                <div id="removeGalleryInputs"></div>
                <div id="galleryOrderInputs"></div>

                <div class="row">

                    <!-- ═══ LEFT COLUMN ═══ -->
                    <div class="col-lg-8">

                        <!-- ─── IMAGES CARD ─────────────────────────────── -->
                        <div class="card mb-4" id="imgCard">
                            <div class="card-header d-flex align-items-center justify-content-between py-2 px-3">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="bi bi-images text-muted" style="font-size:15px;"></i>
                                    <span class="fw-semibold" style="font-size:14px;">Photos</span>
                                </div>
                                <span class="badge bg-light text-secondary border" id="imgCount" style="font-size:11px;font-weight:500;">0 / 11</span>
                            </div>

                            <div class="card-body p-3">

                                {{-- EMPTY STATE --}}
                                <div id="imgDropZone"
                                     class="rounded-3 text-center py-5 px-3"
                                     style="border:1.5px dashed #ced4da;cursor:pointer;transition:border-color .18s,background .18s;display:none;">
                                    <div class="mx-auto mb-3 rounded-circle bg-light d-flex align-items-center justify-content-center"
                                         style="width:52px;height:52px;">
                                        <i class="bi bi-cloud-arrow-up text-secondary" style="font-size:22px;"></i>
                                    </div>
                                    <p class="mb-1 fw-semibold" style="font-size:14px;">Click to browse or drag &amp; drop</p>
                                    <small class="text-muted">JPG or PNG &middot; First photo becomes the featured image &middot; Up to 11 total</small>
                                </div>

                                {{-- HAS-IMAGES LAYOUT --}}
                                <div id="imgHasImages">

                                    {{-- FEATURED SLOT --}}
                                    <div class="mb-1">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <span class="text-uppercase fw-semibold text-muted" style="font-size:10px;letter-spacing:.6px;">
                                                <i class="bi bi-star-fill me-1" style="color:#185FA5;font-size:9px;"></i>Featured photo
                                            </span>
                                            <div class="d-flex gap-1">
                                                <button type="button" id="featChangeBtn"
                                                        class="btn btn-sm btn-light border"
                                                        style="font-size:11px;padding:2px 8px;">
                                                    <i class="bi bi-arrow-repeat me-1"></i>Change
                                                </button>
                                                <button type="button" id="featRemoveBtn"
                                                        class="btn btn-sm btn-light border text-danger"
                                                        style="font-size:11px;padding:2px 8px;"
                                                        onclick="imgRemove(0)">
                                                    <i class="bi bi-trash3 me-1"></i>Remove
                                                </button>
                                            </div>
                                        </div>

                                        <div id="featuredBox"
                                             class="position-relative rounded-3 overflow-hidden"
                                             style="width:100%;aspect-ratio:16/9;background:#f1f3f5;border:2px solid #378ADD;">
                                            <div id="featPlaceholder"
                                                 class="d-flex flex-column align-items-center justify-content-center h-100 gap-2"
                                                 style="color:#85B7EB;display:none!important;">
                                                <i class="bi bi-image" style="font-size:2rem;opacity:.5;"></i>
                                                <span style="font-size:12px;opacity:.7;">Featured photo</span>
                                            </div>
                                            <img id="featImg" src=""
                                                 style="width:100%;height:100%;object-fit:cover;pointer-events:none;position:absolute;top:0;left:0;"
                                                 alt="Featured">
                                            <span id="featBadge"
                                                  style="position:absolute;top:10px;left:10px;
                                                         background:rgba(24,95,165,.92);color:#fff;
                                                         font-size:10px;font-weight:600;letter-spacing:.5px;text-transform:uppercase;
                                                         padding:3px 10px;border-radius:20px;z-index:2;">
                                                <i class="bi bi-star-fill me-1" style="font-size:8px;"></i>Featured
                                            </span>
                                            <span id="featDragHint"
                                                  style="position:absolute;bottom:8px;left:50%;transform:translateX(-50%);
                                                         background:rgba(0,0,0,.48);color:#fff;font-size:10px;
                                                         padding:2px 10px;border-radius:20px;white-space:nowrap;z-index:2;">
                                                <i class="bi bi-grip-horizontal me-1"></i>Drag gallery photo here to swap
                                            </span>
                                        </div>
                                    </div>

                                    <hr class="my-3" style="border-color:rgba(0,0,0,.07);">

                                    {{-- GALLERY SECTION --}}
                                    <div class="d-flex align-items-center mb-2">
                                        <span class="text-uppercase fw-semibold text-muted" style="font-size:10px;letter-spacing:.6px;">
                                            <i class="bi bi-grid me-1" style="font-size:9px;"></i>Gallery photos
                                        </span>
                                    </div>

                                    <div id="galleryGrid"
                                         class="d-grid gap-2"
                                         style="grid-template-columns:repeat(auto-fill,minmax(110px,1fr));">
                                    </div>

                                    <p class="text-center text-muted mt-2 mb-0" style="font-size:11px;">
                                        <i class="bi bi-grip-horizontal me-1"></i>
                                        Drag to reorder &middot; Click a gallery photo to make it featured
                                    </p>

                                </div>

                                @error('featured_image')
                                    <div class="text-danger small mt-2"><i class="bi bi-exclamation-circle me-1"></i>{{ $message }}</div>
                                @enderror
                                @error('gallery_images.*')
                                    <div class="text-danger small mt-2"><i class="bi bi-exclamation-circle me-1"></i>{{ $message }}</div>
                                @enderror

                            </div>
                        </div>
                        <!-- ─── END IMAGES CARD ─────────────────────────── -->

                        <!-- Basic Information -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">📝 Basic Information</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-12 mb-3">
                                        <label class="form-label">Spot Name <span class="text-danger">*</span></label>
                                        <input type="text" name="name"
                                               class="form-control @error('name') is-invalid @enderror"
                                               value="{{ old('name', $spot->name) }}" required>
                                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>

                                    <div class="col-md-12 mb-3">
                                        <label class="form-label">Description <span class="text-danger">*</span></label>
                                        <textarea name="description" rows="5"
                                                  class="form-control @error('description') is-invalid @enderror"
                                                  required>{{ old('description', $spot->description) }}</textarea>
                                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        <small class="text-muted">Provide a detailed description to help tourists know what to expect.</small>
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
                                        @error('category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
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
                                        @error('barangay_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Location -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">📍 Location</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-12 mb-3">
                                        <label class="form-label">Address <span class="text-danger">*</span></label>
                                        <input type="text" name="address" id="spotAddressField"
                                               class="form-control @error('address') is-invalid @enderror"
                                               value="{{ old('address', $spot->address) }}" required>
                                        @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>

                                    <div class="col-md-12 mb-2">
                                        <label class="form-label">Find on Map</label>
                                        <div class="input-group">
                                            <input type="text" id="spotGeoSearch" class="form-control"
                                                   placeholder="Search address or landmark (e.g. Opol Public Market)">
                                            <button type="button" class="btn btn-outline-primary" id="spotGeoSearchBtn">
                                                <i class="bi bi-search"></i>
                                            </button>
                                        </div>
                                        <small class="text-muted">Search, click the map, use "My Location", or drag the pin to update the exact location.</small>
                                    </div>

                                    <div class="col-md-12 mb-2">
                                        <div id="spotLocationMap" style="height:320px;border-radius:10px;overflow:hidden;position:relative;background:#f1f3f5;">
                                            <div id="spotMapPlaceholder"
                                                 style="display:none;position:absolute;inset:0;flex-direction:column;align-items:center;justify-content:center;color:#aaa;">
                                                <i class="bi bi-map" style="font-size:2.5rem;opacity:.4;"></i>
                                                <p class="small mt-2 mb-0">Map unavailable — Mapbox token not configured</p>
                                            </div>

                                            {{-- ── Custom map controls: locate-me + satellite toggle ── --}}
                                            <div id="mapControlsOverlay" class="map-ctrl-group">
                                                <button type="button" id="mapLocateBtn" class="map-ctrl-btn" title="Use my current location">
                                                    <i class="bi bi-crosshair"></i>
                                                </button>
                                                <button type="button" id="mapSatelliteBtn" class="map-ctrl-btn" title="Switch to satellite view">
                                                    <i class="bi bi-globe-americas"></i>
                                                </button>
                                            </div>

                                            {{-- ── Recenter button — appears when panned far from the pin ── --}}
                                            <button type="button" id="mapRecenterBtn" class="map-recenter-btn" style="display:none;">
                                                <i class="bi bi-arrow-counterclockwise"></i> Recenter
                                            </button>
                                        </div>
                                        <div id="spotAddressSuggestion" class="mt-2" style="display:none;">
                                            <small class="text-muted">
                                                Suggested address: <strong id="spotSuggestedAddressTxt"></strong>
                                                <button type="button" class="btn btn-sm btn-link p-0 ms-1" id="spotUseSuggestedBtn">Use this</button>
                                            </small>
                                        </div>
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Latitude</label>
                                        <input type="number" step="any" name="latitude" id="spotLatField"
                                               class="form-control @error('latitude') is-invalid @enderror"
                                               value="{{ old('latitude', $spot->latitude) }}" placeholder="e.g., 8.5333">
                                        @error('latitude')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        <small class="text-muted">Auto-filled by the map — or type manually</small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Longitude</label>
                                        <input type="number" step="any" name="longitude" id="spotLngField"
                                               class="form-control @error('longitude') is-invalid @enderror"
                                               value="{{ old('longitude', $spot->longitude) }}" placeholder="e.g., 124.5667">
                                        @error('longitude')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        <small class="text-muted">Auto-filled by the map — or type manually</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Contact -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">📞 Contact Information</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Contact Person</label>
                                        <input type="text" name="contact_person"
                                               class="form-control @error('contact_person') is-invalid @enderror"
                                               value="{{ old('contact_person', $spot->contact_person) }}" placeholder="Full name">
                                        @error('contact_person')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Phone Number</label>
                                        <input type="text" name="contact_phone"
                                               class="form-control @error('contact_phone') is-invalid @enderror"
                                               value="{{ old('contact_phone', $spot->contact_phone) }}" placeholder="09XX-XXX-XXXX">
                                        @error('contact_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Email Address</label>
                                        <input type="email" name="contact_email"
                                               class="form-control @error('contact_email') is-invalid @enderror"
                                               value="{{ old('contact_email', $spot->contact_email) }}" placeholder="email@example.com">
                                        @error('contact_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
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
                                        <input type="number" step="0.01" name="entrance_fee"
                                               class="form-control @error('entrance_fee') is-invalid @enderror"
                                               value="{{ old('entrance_fee', $spot->entrance_fee ?? 0) }}" placeholder="0.00">
                                        @error('entrance_fee')<div class="invalid-feedback">{{ $message }}</div>@enderror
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
                                            @php $selectedAmenities = old('amenities', $spot->amenities->pluck('name')->toArray() ?? []); @endphp
                                            @foreach($amenitiesList as $amenity)
                                                <div class="col-md-3 mb-2">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox"
                                                               name="amenities[]" value="{{ $amenity->name }}"
                                                               id="amenity{{ $amenity->id }}"
                                                               {{ in_array($amenity->name, $selectedAmenities) ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="amenity{{ $amenity->id }}">{{ $amenity->name }}</label>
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
                                            @php $selectedActivities = old('activities', $spot->activities->pluck('name')->toArray() ?? []); @endphp
                                            @foreach($activitiesList as $activity)
                                                <div class="col-md-3 mb-2">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox"
                                                               name="activities[]" value="{{ $activity->name }}"
                                                               id="activity{{ $activity->id }}"
                                                               {{ in_array($activity->name, $selectedActivities) ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="activity{{ $activity->id }}">{{ $activity->name }}</label>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>

                                    <!-- Operating Hours -->
                                    <div class="col-md-12 mb-0">
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <label class="form-label mb-0">🕐 Operating Hours</label>
                                            <div class="d-flex gap-2">
                                                <button type="button" class="btn btn-sm btn-outline-success" onclick="setAllHours('8:00 AM - 5:00 PM')">
                                                    <i class="bi bi-sun"></i> Set All Daytime
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-info" onclick="setAllHours('Open 24 hours')">
                                                    <i class="bi bi-clock"></i> Set All 24 Hours
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="clearAllHours()">
                                                    <i class="bi bi-x-circle"></i> Clear All
                                                </button>
                                            </div>
                                        </div>
                                        <div class="border rounded overflow-hidden">
                                            @php
                                                $days = [
                                                    'monday'    => ['label' => 'Monday'],
                                                    'tuesday'   => ['label' => 'Tuesday'],
                                                    'wednesday' => ['label' => 'Wednesday'],
                                                    'thursday'  => ['label' => 'Thursday'],
                                                    'friday'    => ['label' => 'Friday'],
                                                    'saturday'  => ['label' => 'Saturday'],
                                                    'sunday'    => ['label' => 'Sunday'],
                                                ];
                                                $existingHours = $spot->operating_hours ?? [];
                                            @endphp
                                            @foreach($days as $key => $day)
                                                @php
                                                    $currentVal    = old('operating_hours.' . $key, $existingHours[$key] ?? '');
                                                    $isWeekend     = in_array($key, ['saturday', 'sunday']);
                                                    $closedChecked = ($currentVal === 'Closed');
                                                @endphp
                                                <div class="d-flex align-items-center gap-3 px-3 py-2 {{ !$loop->last ? 'border-bottom' : '' }} {{ $isWeekend ? 'bg-light' : '' }}">
                                                    <div style="width:110px;flex-shrink:0;">
                                                        <span class="fw-semibold" style="color:#2d1f1c;">{{ $day['label'] }}</span>
                                                        @if($isWeekend)
                                                            <span class="badge ms-1" style="font-size:9px;background-color:#e8f5e9;color:#2d6a4f;">Weekend</span>
                                                        @endif
                                                    </div>
                                                    <div class="form-check form-switch mb-0" style="flex-shrink:0;">
                                                        <input class="form-check-input" type="checkbox"
                                                               id="closed_{{ $key }}"
                                                               onchange="toggleDay('{{ $key }}', this.checked)"
                                                               {{ $closedChecked ? 'checked' : '' }}>
                                                        <label class="form-check-label small fw-semibold text-secondary" for="closed_{{ $key }}">Closed</label>
                                                    </div>
                                                    <div class="flex-grow-1">
                                                        <input type="text"
                                                               name="operating_hours[{{ $key }}]"
                                                               id="hours_{{ $key }}"
                                                               class="form-control form-control-sm"
                                                               placeholder="e.g. 8:00 AM – 5:00 PM"
                                                               value="{{ !$closedChecked ? $currentVal : '' }}"
                                                               {{ $closedChecked ? 'disabled' : '' }}>
                                                    </div>
                                                    <div class="d-flex gap-1" id="presets_{{ $key }}" {{ $closedChecked ? 'style=opacity:.3;pointer-events:none' : '' }}>
                                                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size:11px;"
                                                                onclick="setHour('{{ $key }}','8:00 AM - 5:00 PM')">8–5</button>
                                                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size:11px;"
                                                                onclick="setHour('{{ $key }}','9:00 AM - 6:00 PM')">9–6</button>
                                                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size:11px;"
                                                                onclick="setHour('{{ $key }}','Open 24 hours')">24hr</button>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                        <small class="text-muted mt-1 d-block">Leave blank if hours are not applicable for that day.</small>
                                    </div>

                                </div>
                            </div>
                        </div>

                        <!-- Blocked Dates -->
                        <div class="card mb-4" id="blockedDatesCard">
                            <div class="card-header d-flex align-items-center justify-content-between">
                                <h5 class="mb-0">🚫 Blocked Dates</h5>
                                <span class="text-muted small">Blocks this spot — and any package including it — on these dates</span>
                            </div>
                            <div class="card-body">
                                <div class="row g-4">
                                    <!-- Calendar -->
                                    <div class="col-md-7">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <button type="button" class="btn btn-sm btn-light border" id="bdPrevMonth"><i class="bi bi-chevron-left"></i></button>
                                            <span class="fw-semibold" id="bdMonthLabel" style="color:#2d1f1c;"></span>
                                            <button type="button" class="btn btn-sm btn-light border" id="bdNextMonth"><i class="bi bi-chevron-right"></i></button>
                                        </div>
                                        <div id="bdCalendarGrid" class="d-grid" style="grid-template-columns:repeat(7,1fr);gap:4px;"></div>
                                        <div class="d-flex gap-3 mt-2 flex-wrap">
                                            <div class="d-flex align-items-center gap-1"><span style="width:10px;height:10px;border-radius:3px;background:#f8d7da;display:inline-block;"></span><small class="text-muted">Blocked</small></div>
                                            <div class="d-flex align-items-center gap-1"><span style="width:10px;height:10px;border-radius:3px;background:#fff3cd;display:inline-block;"></span><small class="text-muted">Recurring weekday</small></div>
                                        </div>
                                        <small class="text-muted d-block mt-2">Click an open date to block it. Click a blocked date to view or remove its reason.</small>
                                    </div>

                                    <!-- Recurring weekdays + upcoming list -->
                                    <div class="col-md-5">
                                        <p class="fw-semibold small mb-2" style="color:#5c4038;">Recurring Weekly Closures</p>
                                        <div id="bdRecurringList" class="mb-3"></div>

                                        <p class="fw-semibold small mb-2" style="color:#5c4038;">Upcoming Blocked Dates</p>
                                        <div id="bdUpcomingList" style="max-height:220px;overflow-y:auto;">
                                            <p class="text-muted small mb-0" id="bdUpcomingEmpty">No upcoming blocked dates.</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                    <!-- ═══ END LEFT COLUMN ═══ -->

                    <!-- ═══ RIGHT COLUMN ═══ -->
                    <div class="col-lg-4">
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">⚙️ Status &amp; Settings</h5>
                            </div>
                            <div class="card-body">
                                <div class="mb-0">
                                    <p class="text-muted small mb-1">Use the <strong>Active / Inactive</strong> toggle in the header to change status.</p>
                                </div>
                                <hr>
                                <div class="alert alert-info mb-0">
                                    <h6 class="alert-heading"><i class="bi bi-qr-code me-2"></i>QR Code</h6>
                                    <p class="small mb-0">The QR code for this spot was generated when it was created and will not change on update.</p>
                                </div>
                            </div>
                        </div>

                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">💡 Tips</h5>
                            </div>
                            <div class="card-body">
                                <ul class="small mb-0">
                                    <li class="mb-2">Click <strong>Change</strong> next to the featured photo to replace only the cover image</li>
                                    <li class="mb-2">Click any gallery photo to instantly promote it to featured</li>
                                    <li class="mb-2">Drag gallery thumbnails to reorder them</li>
                                    <li class="mb-2">Click the <strong>×</strong> on any thumbnail to remove it</li>
                                    <li class="mb-2">Use the <strong>+ Add photo</strong> tile to upload more images</li>
                                    <li class="mb-2">Search, click, or drag the pin on the map to update the location</li>
                                    <li class="mb-0">Use the <strong>crosshair</strong> button to jump to your current location, and the <strong>globe</strong> button to switch to satellite view</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <!-- ═══ END RIGHT COLUMN ═══ -->

                </div>

                <!-- Action Buttons -->
                <div class="row mt-2">
                    <div class="col-lg-8">
                        <div class="card">
                            <div class="card-body py-3">
                                <div class="d-flex justify-content-center gap-3">
                                    <button type="button" class="btn btn-primary px-5" id="submitBtn" onclick="handleSubmit(this)">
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

{{-- ══════════════════════════════════════════════════════
     "MARK INACTIVE" MODAL — requires a reason before the
     Active/Inactive toggle is actually allowed to flip off.
     No plain confirm() — a proper form field, since the
     reason is stored data (shown to tourists and admins
     wherever this spot's unavailability needs explaining),
     not just a one-time confirmation prompt.
══════════════════════════════════════════════════════ --}}
<div class="modal fade" id="markInactiveModal" tabindex="-1" aria-labelledby="markInactiveModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered" style="max-width:440px;">
        <div class="modal-content border-0 shadow-sm rounded-3">
            <div class="modal-body px-4 pt-4 pb-2">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <div class="d-flex align-items-center justify-content-center rounded-circle flex-shrink-0"
                         style="width:40px;height:40px;background:#fff3cd;">
                        <i class="bi bi-toggle-off" style="font-size:18px;color:#856404;"></i>
                    </div>
                    <h5 class="fw-semibold mb-0" id="markInactiveModalLabel">Mark this spot inactive?</h5>
                </div>
                <p class="text-muted mb-3" style="font-size:13.5px;line-height:1.5;">
                    Tourists won't be able to book this spot (or any package that includes it) while it's inactive.
                    Please give a reason — it will be shown wherever this affects availability.
                </p>
                <label class="form-label fw-semibold small">Reason <span class="text-danger">*</span></label>
                <textarea id="inactiveReasonInput" class="form-control" rows="3"
                          placeholder="e.g. Under maintenance, temporarily closed for repairs..."></textarea>
                <div id="inactiveReasonError" class="text-danger small mt-1" style="display:none;">Please provide a reason.</div>
            </div>
            <div class="modal-footer border-0 pt-3 pb-4 px-4 gap-2">
                <button type="button" class="btn btn-light border px-4" id="cancelMarkInactiveBtn">Cancel</button>
                <button type="button" class="btn btn-warning px-4" id="confirmMarkInactiveBtn" style="color:#5c4038;">
                    <i class="bi bi-toggle-off me-1"></i> Mark Inactive
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ══════════════════════════════════════════════════════
     "BLOCK DATE" MODAL — reused for both blocking a new date
     (reason required) and viewing/removing an existing block.
══════════════════════════════════════════════════════ --}}
<div class="modal fade" id="blockDateModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered" style="max-width:420px;">
        <div class="modal-content border-0 shadow-sm rounded-3">
            <div class="modal-body px-4 pt-4 pb-2">
                <h5 class="fw-semibold mb-1" id="blockDateModalTitle">Block this date?</h5>
                <p class="text-muted small mb-3" id="blockDateModalDate"></p>

                <div id="blockDateNewForm">
                    <label class="form-label fw-semibold small">Reason <span class="text-danger">*</span></label>
                    <textarea id="blockDateReasonInput" class="form-control" rows="3"
                              placeholder="e.g. Fiesta closure, private event, road repair..."></textarea>
                    <div id="blockDateReasonError" class="text-danger small mt-1" style="display:none;">Please provide a reason.</div>
                </div>

                <div id="blockDateExistingView" style="display:none;">
                    <div class="alert alert-warning small mb-0" id="blockDateExistingReasonBox"></div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-3 pb-4 px-4 gap-2">
                <button type="button" class="btn btn-light border px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger px-4" id="blockDateRemoveBtn" style="display:none;">
                    <i class="bi bi-trash3 me-1"></i> Remove Block
                </button>
                <button type="button" class="btn btn-warning px-4" id="blockDateConfirmBtn" style="color:#5c4038;">
                    <i class="bi bi-calendar-x me-1"></i> Block Date
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ══════════════════════════════════════════════════════
     "SAVE FIRST" MODAL — shown when user tries to promote
     an unsaved (newly added) gallery photo to featured.
     No alert() — clean Bootstrap modal with two actions.
══════════════════════════════════════════════════════ --}}
<div class="modal fade" id="saveFirstModal" tabindex="-1" aria-labelledby="saveFirstModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:400px;">
        <div class="modal-content border-0 shadow-sm rounded-3">
            <div class="modal-body text-center px-4 pt-4 pb-2">
                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle"
                     style="width:56px;height:56px;background:#fff3cd;">
                    <i class="bi bi-cloud-upload" style="font-size:24px;color:#856404;"></i>
                </div>
                <h5 class="fw-semibold mb-2" id="saveFirstModalLabel">Photo not uploaded yet</h5>
                <p class="text-muted mb-0" style="font-size:13.5px;line-height:1.55;">
                    This photo hasn't been saved to the server yet.<br>
                    <strong>Save your changes first</strong>, then you can promote it to the featured slot.
                </p>
            </div>
            <div class="modal-footer justify-content-center border-0 pt-3 pb-4 gap-2">
                <button type="button" class="btn btn-primary px-4"
                        onclick="bootstrap.Modal.getInstance(document.getElementById('saveFirstModal')).hide(); handleSubmit(document.getElementById('submitBtn'));">
                    <i class="bi bi-check-circle me-1"></i> Save Now
                </button>
                <button type="button" class="btn btn-light border px-4" data-bs-dismiss="modal">
                    <i class="bi bi-x me-1"></i> Dismiss
                </button>
            </div>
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
                    <i class="bi bi-check-circle"></i> Add &amp; Use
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
                    <i class="bi bi-check-circle"></i> Add &amp; Use
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ════════════════════════════════════════════════════
     STYLES  (identical to the working version you sent,
     plus one new class for the amber drag-over ring,
     plus the map control styles copied from create.blade.php)
════════════════════════════════════════════════════ --}}
<style>
#imgDropZone:hover             { border-color:#378ADD !important; background:#f0f7ff; }
#imgDropZone.img-drag-over     { border-color:#0d6efd !important; background:#e8f1ff; }
#featuredBox.img-feat-dragover { box-shadow:inset 0 0 0 3px #0d6efd; }

/* NEW — amber warning ring when an unsaved item is dragged over the featured box */
#featuredBox.img-feat-dragover-warn { box-shadow:inset 0 0 0 3px #ffc107; }

.gal-item {
    position:relative; aspect-ratio:4/3; border-radius:8px; overflow:hidden;
    background:#f1f3f5; cursor:grab; border:0.5px solid rgba(0,0,0,.1);
    transition:box-shadow .15s, transform .1s;
}
.gal-item:hover              { box-shadow:0 0 0 2px #378ADD; }
.gal-item.img-dragging       { opacity:.4; transform:scale(.96); cursor:grabbing; }
.gal-item.img-drag-target    { box-shadow:inset 0 0 0 3px #0d6efd; }
.gal-item img { width:100%; height:100%; object-fit:cover; display:block; pointer-events:none; }

.gal-badge {
    position:absolute; bottom:4px; left:4px; background:rgba(0,0,0,.42); color:#fff;
    font-size:9px; padding:1px 5px; border-radius:10px; pointer-events:none;
}
.gal-num {
    position:absolute; bottom:4px; right:4px; background:rgba(0,0,0,.42); color:#fff;
    font-size:9px; padding:1px 5px; border-radius:10px; pointer-events:none;
}
.gal-make-feat {
    position:absolute; top:4px; left:4px;
    background:rgba(24,95,165,.85); color:#fff; border:none;
    font-size:9px; padding:2px 6px; border-radius:10px; cursor:pointer;
    display:none; align-items:center; gap:3px; transition:background .15s;
}
.gal-item:hover .gal-make-feat { display:flex; }
.gal-make-feat:hover            { background:rgba(24,95,165,1); }

.gal-rm {
    position:absolute; top:4px; right:4px; width:22px; height:22px;
    border-radius:50%; background:rgba(0,0,0,.48); color:#fff; border:none;
    font-size:12px; display:flex; align-items:center; justify-content:center;
    cursor:pointer; opacity:0; transition:opacity .15s, background .15s;
}
.gal-item:hover .gal-rm { opacity:1; }
.gal-rm:hover            { background:rgba(210,38,38,.9); }

.gal-add-tile {
    aspect-ratio:4/3; border-radius:8px; border:1.5px dashed rgba(0,0,0,.18);
    display:flex; flex-direction:column; align-items:center; justify-content:center;
    cursor:pointer; gap:4px; transition:border-color .15s, background .15s; color:#aaa;
}
.gal-add-tile:hover { border-color:#378ADD; background:#f0f7ff; color:#185FA5; }

/* New (unsaved) gallery items — visually distinct */
.gal-item--new { border: 1.5px dashed #f0ad4e !important; }
.gal-item--new::after {
    content: ''; position:absolute; inset:0;
    background:rgba(255,165,0,.06); pointer-events:none;
}
.gal-badge--new { background:rgba(240,113,30,.72) !important; }

/* ── Custom map controls (locate-me / satellite / recenter) ───────────── */
.map-ctrl-group {
    position:absolute; top:10px; left:10px; z-index:5;
    display:flex; flex-direction:column; gap:6px;
}
.map-ctrl-btn {
    width:32px; height:32px; border-radius:6px; border:none;
    background:#fff; color:#333; box-shadow:0 1px 4px rgba(0,0,0,.25);
    display:flex; align-items:center; justify-content:center;
    font-size:15px; cursor:pointer; transition:background .15s, color .15s;
}
.map-ctrl-btn:hover     { background:#f0f7ff; color:#185FA5; }
.map-ctrl-btn.active-map-btn { background:#185FA5; color:#fff; }
.map-ctrl-btn:disabled  { opacity:.6; cursor:default; }

.map-recenter-btn {
    position:absolute; bottom:12px; left:50%; transform:translateX(-50%);
    z-index:5; border:none; border-radius:20px;
    background:#212529; color:#fff; font-size:12px; font-weight:600;
    padding:6px 14px; display:flex; align-items:center; gap:6px;
    box-shadow:0 2px 8px rgba(0,0,0,.35); cursor:pointer;
    animation:mapRecenterPulse 1.8s ease-in-out infinite;
}
.map-recenter-btn:hover { background:#000; }
@keyframes mapRecenterPulse {
    0%, 100% { box-shadow:0 2px 8px rgba(0,0,0,.35); }
    50%      { box-shadow:0 2px 14px rgba(24,95,165,.55); }
}
</style>

{{-- ════════════════════════════════════════════════════
     SCRIPTS  (identical to the working version you sent,
     with ONLY the 4 small changes marked NEW below)
════════════════════════════════════════════════════ --}}
<script>
// ─── Image manager ────────────────────────────────────────────────────────────
(function () {
    'use strict';

    const MAX = 11;

    // ── Build initial state from server-rendered data ─────────────────────────
    @php
        // image_url is already converted to a full URL by edit() before passing to view.
        // We also need the raw storage path for the controller protocol.
        $jsFeaturedUrl  = $spot->image_url ?? null;          // full URL (for display)
        $jsFeaturedPath = $spot->getRawOriginal('image_url') // storage path (for protocol)
                          ?? $spot->image_url
                          ?? null;
        $jsGallery      = $spot->images ?? [];               // array of full URLs
        // Raw storage paths for the gallery (parallel to $jsGallery)
        $jsGalleryRaw   = $spot->getRawOriginal('images')
                          ? json_decode($spot->getRawOriginal('images'), true)
                          : ($spot->images ?? []);
    @endphp

    let items = [];

    @if($jsFeaturedUrl)
    items.push({
        type: 'existing',
        src:  @json($jsFeaturedUrl),
        path: @json($jsFeaturedPath),
        role: 'featured'
        // origIndex intentionally absent — featured comes from image_url, not images[]
    });
    @endif

    @foreach($jsGallery as $idx => $imgUrl)
    items.push({
        type:      'existing',
        src:       @json($imgUrl),
        path:      @json($jsGalleryRaw[$idx] ?? $imgUrl),
        role:      'gallery',
        origIndex: {{ $idx }}
    });
    @endforeach

    // ── Shrink NEW photos in the browser before upload ───────────────────────
    // Longest side capped at 1600 px, JPEG ~82%. Existing (already saved)
    // photos are never touched. On ANY failure the original file is used.
    window.__imgBusy = 0;
    const SHRINK_MAX_SIDE = 1600, SHRINK_QUALITY = 0.82, SHRINK_SKIP_BELOW = 400 * 1024;
    async function shrink(file) {
        try {
            if (file.size < SHRINK_SKIP_BELOW || !window.createImageBitmap) return file;
            const bmp   = await createImageBitmap(file, { imageOrientation: 'from-image' });
            const scale = Math.min(1, SHRINK_MAX_SIDE / Math.max(bmp.width, bmp.height));
            const w = Math.round(bmp.width * scale), h = Math.round(bmp.height * scale);
            const canvas = document.createElement('canvas');
            canvas.width = w; canvas.height = h;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, w, h);
            ctx.drawImage(bmp, 0, 0, w, h);
            if (bmp.close) bmp.close();
            const blob = await new Promise(res => canvas.toBlob(res, 'image/jpeg', SHRINK_QUALITY));
            if (!blob || blob.size >= file.size) return file;
            return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
        } catch (e) {
            return file;
        }
    }

    // ── DOM refs ──────────────────────────────────────────────────────────────
    const dropZone   = document.getElementById('imgDropZone');
    const hasImages  = document.getElementById('imgHasImages');
    const featBox    = document.getElementById('featuredBox');
    const featImgEl  = document.getElementById('featImg');
    const featBadge  = document.getElementById('featBadge');
    const featHint   = document.getElementById('featDragHint');
    const featPH     = document.getElementById('featPlaceholder');
    const featChgBtn = document.getElementById('featChangeBtn');
    const galGrid    = document.getElementById('galleryGrid');
    const countPill  = document.getElementById('imgCount');
    const newFeatIn  = document.getElementById('_newFeatInput');
    const newGalIn   = document.getElementById('_newGalInput');

    // ── Drop zone ─────────────────────────────────────────────────────────────
    dropZone.addEventListener('click', openAddPicker);
    dropZone.addEventListener('dragover',  e => { e.preventDefault(); dropZone.classList.add('img-drag-over'); });
    dropZone.addEventListener('dragleave', ()  => dropZone.classList.remove('img-drag-over'));
    dropZone.addEventListener('drop', e => {
        e.preventDefault();
        dropZone.classList.remove('img-drag-over');
        addFiles(Array.from(e.dataTransfer.files));
    });

    // ── Featured box: drag-over ───────────────────────────────────────────────
    // CHANGED: new items now show an amber ring instead of blocking the drag;
    // the actual intercept happens in the 'drop' handler below.
    featBox.addEventListener('dragover', e => {
        e.preventDefault();
        if (dragSrc === null || dragSrc === 0) return;
        if (items[dragSrc] && items[dragSrc].type === 'new') {
            // [NEW] unsaved item — amber warning ring
            featBox.classList.remove('img-feat-dragover');
            featBox.classList.add('img-feat-dragover-warn');
        } else if (items[dragSrc] && items[dragSrc].type === 'existing') {
            // saved item — normal blue ring
            featBox.classList.remove('img-feat-dragover-warn');
            featBox.classList.add('img-feat-dragover');
        }
    });
    featBox.addEventListener('dragleave', () => {
        featBox.classList.remove('img-feat-dragover');
        featBox.classList.remove('img-feat-dragover-warn'); // [NEW]
    });
    featBox.addEventListener('drop', e => {
        e.preventDefault();
        featBox.classList.remove('img-feat-dragover');
        featBox.classList.remove('img-feat-dragover-warn'); // [NEW]
        if (dragSrc === null || dragSrc === 0) return;
        if (items[dragSrc] && items[dragSrc].type === 'new') {
            // [NEW] unsaved item dropped on featured — show modal, do NOT swap
            new bootstrap.Modal(document.getElementById('saveFirstModal')).show();
        } else if (items[dragSrc] && items[dragSrc].type === 'existing') {
            swapToFeatured(dragSrc);
        }
    });

    // ── Change button: replace ONLY the featured photo (discard old) ──────────
    featChgBtn.addEventListener('click', () => {
        const tmp = document.createElement('input');
        tmp.type = 'file'; tmp.accept = 'image/jpeg,image/jpg,image/png'; tmp.multiple = false;
        tmp.onchange = e => {
            const orig = e.target.files[0];
            if (!orig || !orig.type.startsWith('image/')) return;
            window.__imgBusy++;
            shrink(orig).then(f => {
                if (items[0] && items[0]._url) { URL.revokeObjectURL(items[0]._url); }
                items[0] = { type: 'new', file: f, role: 'featured' };
                render(); sync();
            }).finally(() => { window.__imgBusy--; });
        };
        tmp.click();
    });

    // ── Add picker ────────────────────────────────────────────────────────────
    function openAddPicker() {
        const tmp = document.createElement('input');
        tmp.type = 'file'; tmp.accept = 'image/jpeg,image/jpg,image/png'; tmp.multiple = true;
        tmp.onchange = e => addFiles(Array.from(e.target.files));
        tmp.click();
    }
    window.imgOpenPicker = openAddPicker;

    function addFiles(newFiles) {
        const slots  = MAX - items.length;
        const picked = newFiles.slice(0, slots).filter(f => f.type.startsWith('image/'));
        if (!picked.length) return;
        window.__imgBusy++;
        Promise.all(picked.map(shrink)).then(small => {
            small.forEach(f => {
                if (items.length < MAX) items.push({ type: 'new', file: f, role: 'gallery' });
            });
            render(); sync();
        }).finally(() => { window.__imgBusy--; });
    }

    // ── Remove ────────────────────────────────────────────────────────────────
    window.imgRemove = function (idx) {
        if (items[idx] && items[idx]._url) { URL.revokeObjectURL(items[idx]._url); }
        items.splice(idx, 1);
        render(); sync();
    };

    // ── Swap a saved gallery item into the featured slot (TRUE SWAP) ──────────
    function swapToFeatured(idx) {
        const promoted = items.splice(idx, 1)[0];
        delete promoted._wasFeatured;

        if (items[0]) {
            items[0].role = 'gallery';
            items[0]._wasFeatured = true;
            const demoted = items.splice(0, 1)[0];
            items.splice(idx - 1, 0, demoted);
        }

        items.unshift(promoted);
        render(); sync();
    }

    // ── galMakeFeat — called from the hover button on each gallery thumbnail ──
    // CHANGED: new items show the modal; saved items perform the swap as before.
    window.galMakeFeat = function (idx) {
        if (items[idx] && items[idx].type === 'new') {
            // [NEW] unsaved — show the "save first" modal
            new bootstrap.Modal(document.getElementById('saveFirstModal')).show();
        } else {
            swapToFeatured(idx);
        }
    };

    // ── Resolve a display URL for an item ─────────────────────────────────────
    function srcOf(item) {
        if (item.type === 'existing') return item.src;
        if (!item._url) item._url = URL.createObjectURL(item.file);
        return item._url;
    }

    // ── sync() — write hidden inputs so the controller knows the full desired state
    function sync() {
        const feat = items[0] || null;

        const demotedItem = items.slice(1).find(i => i._wasFeatured === true && i.type === 'existing');
        document.getElementById('demoteFeatToGallery').value = demotedItem ? '1' : '0';
        document.getElementById('demotedFeatPath').value     = demotedItem ? (demotedItem.path || '') : '';

        const clearFeatFile = () => { const fd = new DataTransfer(); newFeatIn.files = fd.files; };

        if (!feat) {
            clearFeatFile();
            document.getElementById('keepFeaturedImage').value    = '0';
            document.getElementById('featFromGalleryIndex').value = '';
        } else if (feat.type === 'new') {
            const fd = new DataTransfer(); fd.items.add(feat.file); newFeatIn.files = fd.files;
            document.getElementById('keepFeaturedImage').value    = '0';
            document.getElementById('featFromGalleryIndex').value = '';
        } else if (feat.type === 'existing' && feat.origIndex === undefined && !feat._wasFeatured) {
            clearFeatFile();
            document.getElementById('keepFeaturedImage').value    = '1';
            document.getElementById('featFromGalleryIndex').value = '';
        } else if (feat.type === 'existing' && feat.origIndex !== undefined && feat.origIndex !== null) {
            clearFeatFile();
            document.getElementById('keepFeaturedImage').value    = '0';
            document.getElementById('featFromGalleryIndex').value = String(feat.origIndex);
        } else {
            clearFeatFile();
            document.getElementById('keepFeaturedImage').value    = '0';
            document.getElementById('featFromGalleryIndex').value = '';
        }

        const gd = new DataTransfer();
        items.slice(1).filter(i => i.type === 'new').forEach(i => gd.items.add(i.file));
        newGalIn.files = gd.files;

        @php $originalGalleryIndexes = array_keys($jsGallery); @endphp
        const originalIndexes = @json($originalGalleryIndexes);
        const keptOrigIndexes  = items
            .filter(i => i.type === 'existing' && i.origIndex !== undefined && i.origIndex !== null)
            .map(i => i.origIndex);

        const removeContainer = document.getElementById('removeGalleryInputs');
        removeContainer.innerHTML = '';
        originalIndexes.forEach(oi => {
            if (!keptOrigIndexes.includes(oi)) {
                const inp = document.createElement('input');
                inp.type = 'hidden'; inp.name = 'remove_gallery[]'; inp.value = oi;
                removeContainer.appendChild(inp);
            }
        });

        const orderContainer = document.getElementById('galleryOrderInputs');
        orderContainer.innerHTML = '';
        items.slice(1).forEach(item => {
            const inp = document.createElement('input');
            inp.type = 'hidden'; inp.name = 'gallery_order[]';
            if (item._wasFeatured === true) {
                inp.value = '__demoted__';
            } else if (item.type === 'existing' && item.origIndex !== undefined && item.origIndex !== null) {
                inp.value = String(item.origIndex);
            } else {
                inp.value = '__new__';
            }
            orderContainer.appendChild(inp);
        });
    }

    // ── Render ────────────────────────────────────────────────────────────────
    function render() {
        countPill.textContent = items.length + ' / ' + MAX;

        if (items.length === 0) {
            dropZone.style.display  = '';
            hasImages.style.display = 'none';
            return;
        }

        dropZone.style.display  = 'none';
        hasImages.style.display = 'block';

        featImgEl.src           = srcOf(items[0]);
        featImgEl.style.display = 'block';
        featPH.style.display    = 'none';
        featBadge.style.display = 'inline-block';
        featHint.style.display  = 'block';

        galGrid.innerHTML = '';
        items.slice(1).forEach((item, i) => {
            const ri    = i + 1;
            const src   = srcOf(item);
            const isNew = item.type === 'new';
            const div   = document.createElement('div');
            div.className   = 'gal-item' + (isNew ? ' gal-item--new' : '');
            div.dataset.idx = ri;

            // New (unsaved) items show a different badge and NO blue "Featured" button.
            // Instead they show a cursor-pointer hint; clicking calls galMakeFeat which
            // now shows the modal rather than performing a swap.
            const featBtn = isNew
                ? `<button class="gal-make-feat" type="button"
                        style="background:rgba(133,100,4,.82);"
                        title="Save changes first to set as featured"
                        onclick="event.stopPropagation();galMakeFeat(${ri})">
                        <i class="bi bi-cloud-upload" style="font-size:9px;"></i>&nbsp;Save first
                   </button>`
                : `<button class="gal-make-feat" type="button"
                        onclick="event.stopPropagation();galMakeFeat(${ri})">
                        <i class="bi bi-star" style="font-size:9px;"></i>&nbsp;Featured
                   </button>`;

            const badge = isNew
                ? `<span class="gal-badge gal-badge--new">Unsaved</span>`
                : `<span class="gal-badge">Gallery</span>`;

            div.innerHTML = `
                <img src="${src}" alt="">
                ${badge}
                <span class="gal-num">${ri + 1}</span>
                ${featBtn}
                <button class="gal-rm" type="button"
                        onclick="event.stopPropagation();imgRemove(${ri})">
                    <i class="bi bi-x"></i>
                </button>`;

            attachDrag(div, ri);
            galGrid.appendChild(div);
        });

        if (items.length < MAX) {
            const tile     = document.createElement('div');
            tile.className = 'gal-add-tile';
            tile.innerHTML = `<i class="bi bi-plus-circle" style="font-size:18px;"></i><span style="font-size:10px;">Add photo</span>`;
            tile.onclick   = openAddPicker;
            galGrid.appendChild(tile);
        }
    }

    // ── Drag-to-reorder within gallery ────────────────────────────────────────
    let dragSrc = null;

    function attachDrag(el, idx) {
        el.draggable = true;

        el.addEventListener('dragstart', e => {
            dragSrc = idx;
            el.classList.add('img-dragging');
            e.dataTransfer.effectAllowed = 'move';
        });
        el.addEventListener('dragend', () => {
            el.classList.remove('img-dragging');
            document.querySelectorAll('.gal-item').forEach(w => w.classList.remove('img-drag-target'));
            // [NEW] always clean up both ring classes on drag end
            featBox.classList.remove('img-feat-dragover');
            featBox.classList.remove('img-feat-dragover-warn');
            dragSrc = null;
        });
        el.addEventListener('dragover', e => {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            if (dragSrc !== null && dragSrc !== idx) el.classList.add('img-drag-target');
        });
        el.addEventListener('dragleave', () => el.classList.remove('img-drag-target'));
        el.addEventListener('drop', e => {
            e.preventDefault();
            el.classList.remove('img-drag-target');
            const dest = parseInt(el.dataset.idx);
            if (dragSrc === null || dragSrc === dest) return;
            const moved = items.splice(dragSrc, 1)[0];
            items.splice(dest, 0, moved);
            dragSrc = null;
            render(); sync();
        });

        // Touch reorder
        let ts = null;
        el.addEventListener('touchstart', e => {
            ts = { x: e.touches[0].clientX, y: e.touches[0].clientY, idx };
        }, { passive: true });
        el.addEventListener('touchend', e => {
            if (!ts) return;
            const dx = Math.abs(e.changedTouches[0].clientX - ts.x);
            const dy = Math.abs(e.changedTouches[0].clientY - ts.y);
            if (dx < 10 && dy < 10) { ts = null; return; }
            const target = document.elementFromPoint(e.changedTouches[0].clientX, e.changedTouches[0].clientY);
            const dest   = target ? target.closest('.gal-item') : null;
            // [NEW] touch drag onto featured box
            const onFeat = target ? target.closest('#featuredBox') : null;
            if (onFeat) {
                if (items[ts.idx] && items[ts.idx].type === 'new') {
                    new bootstrap.Modal(document.getElementById('saveFirstModal')).show();
                } else if (items[ts.idx] && items[ts.idx].type === 'existing') {
                    swapToFeatured(ts.idx);
                }
                ts = null; return;
            }
            if (dest) {
                const di = parseInt(dest.dataset.idx);
                if (ts.idx !== di) {
                    const m = items.splice(ts.idx, 1)[0];
                    items.splice(di, 0, m);
                    render(); sync();
                }
            }
            ts = null;
        }, { passive: true });
    }

    // ── Initial render ────────────────────────────────────────────────────────
    render();
    sync();
})();

// ─── Submit ───────────────────────────────────────────────────────────────────
function handleSubmit(btn) {
    // Wait for in-browser photo shrinking to finish before submitting
    if (window.__imgBusy > 0) { setTimeout(() => handleSubmit(btn), 200); return; }
    btn.disabled  = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Saving...';
    document.getElementById('editSpotForm').submit();
}

// ─── Operating Hours ──────────────────────────────────────────────────────────
function toggleDay(day, isClosed) {
    const i = document.getElementById('hours_' + day);
    const p = document.getElementById('presets_' + day);
    if (isClosed) { i.value = 'Closed'; i.disabled = true;  p.style.opacity = '.3'; p.style.pointerEvents = 'none'; }
    else          { i.value = '';       i.disabled = false; p.style.opacity = '1';  p.style.pointerEvents = 'auto'; }
}
function setHour(day, val) {
    const c = document.getElementById('closed_' + day);
    if (c.checked) { c.checked = false; toggleDay(day, false); }
    document.getElementById('hours_' + day).value = val;
}
function setAllHours(val) {
    ['monday','tuesday','wednesday','thursday','friday','saturday','sunday'].forEach(d => setHour(d, val));
}
function clearAllHours() {
    ['monday','tuesday','wednesday','thursday','friday','saturday','sunday'].forEach(d => {
        const c = document.getElementById('closed_' + d);
        const p = document.getElementById('presets_' + d);
        const i = document.getElementById('hours_' + d);
        c.checked = false; i.disabled = false; i.value = '';
        p.style.opacity = '1'; p.style.pointerEvents = 'auto';
    });
}

// ─── Active Toggle ────────────────────────────────────────────────────────────
// FIX: previously flipped instantly on click, both directions, with no way
// to record WHY a spot was being taken offline — an admin could silently
// switch it to Inactive with zero explanation left behind anywhere. Turning
// OFF now requires a reason via a proper modal before the button (and the
// underlying hidden input) actually changes state at all; turning back ON
// still flips instantly, since re-activating needs no justification, and
// clears the stored reason since it no longer applies.
const toggleBtn         = document.getElementById('toggleActiveBtn');
const activeInput       = document.getElementById('is_active');
const inactiveReasonInp = document.getElementById('inactive_reason');
const markInactiveModalEl = document.getElementById('markInactiveModal');
// FIX: was `new bootstrap.Modal(markInactiveModalEl)` evaluated immediately
// here, at script-parse time. If Bootstrap's own <script> tag hadn't
// finished executing yet by this point (depending on where it's placed in
// layouts.app relative to this inline block), `bootstrap` was undefined,
// throwing ReferenceError and halting the ENTIRE rest of this shared
// script tag — silently skipping every script block after it, including
// the whole Blocked Dates calendar section below, with nothing on the
// page itself hinting at why. Every other bootstrap.Modal(...) call in
// this file is already lazy (created inside a click handler, which only
// ever fires well after the page has fully loaded); this makes the two
// exceptions (this one and the Blocked Dates one further down) match
// that same safe pattern — created on first actual use, not at parse time.
let _markInactiveModal = null;
function getMarkInactiveModal() {
    if (!markInactiveModalEl) return null;
    if (!_markInactiveModal) _markInactiveModal = new bootstrap.Modal(markInactiveModalEl);
    return _markInactiveModal;
}

function applyToggleState(newActive) {
    toggleBtn.className      = `btn ${newActive ? 'btn-success' : 'btn-outline-secondary'}`;
    toggleBtn.innerHTML      = `<i class="bi bi-toggle-${newActive ? 'on' : 'off'} me-1"></i> ${newActive ? 'Active' : 'Inactive'}`;
    toggleBtn.dataset.active = newActive ? '1' : '0';
    activeInput.value        = newActive ? '1' : '0';
}

if (toggleBtn) {
    toggleBtn.addEventListener('click', function () {
        const turningOn = this.dataset.active !== '1';
        if (turningOn) {
            // Re-activating needs no justification — flip immediately and
            // clear whatever reason was previously stored, since it no
            // longer applies once the spot is active again.
            applyToggleState(true);
            inactiveReasonInp.value = '';
        } else {
            // Turning OFF — don't flip yet. Pre-fill the textarea with
            // any existing reason (re-editing case) and show the modal;
            // the actual state change happens only on confirm below.
            document.getElementById('inactiveReasonInput').value = inactiveReasonInp.value || '';
            document.getElementById('inactiveReasonError').style.display = 'none';
            const modal = getMarkInactiveModal();
            if (modal) modal.show();
        }
    });
}

document.getElementById('confirmMarkInactiveBtn')?.addEventListener('click', function () {
    const reason = document.getElementById('inactiveReasonInput').value.trim();
    if (!reason) {
        document.getElementById('inactiveReasonError').style.display = 'block';
        return;
    }
    inactiveReasonInp.value = reason;
    applyToggleState(false);
    getMarkInactiveModal()?.hide();
});

document.getElementById('cancelMarkInactiveBtn')?.addEventListener('click', function () {
    // Cancelling leaves the toggle exactly as it was — still Active,
    // since applyToggleState(false) never ran.
    getMarkInactiveModal()?.hide();
});

// ─── Blocked Dates ────────────────────────────────────────────────────────────
(function () {
    'use strict';

    const spotId = '{{ $spot->id }}';
    const storeUrl   = '{{ route("admin.spots.blocked-dates.store", $spot->id) }}';
    const destroyUrlTpl = '{{ route("admin.spots.blocked-dates.destroy", [$spot->id, "__ID__"]) }}';
    const csrfToken  = '{{ csrf_token() }}';

    // Server-rendered initial state — no separate fetch needed, since
    // blocked_dates is a plain JSON column already loaded with the spot
    // itself (no relationship or eager-load involved), and its stored
    // shape already matches exactly what this JS expects.
    let blocks = @json($spot->blocked_dates ?? []);

    const WEEKDAY_NAMES = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];

    let viewYear  = new Date().getFullYear();
    let viewMonth = new Date().getMonth(); // 0-11

    const monthLabel   = document.getElementById('bdMonthLabel');
    const calendarGrid = document.getElementById('bdCalendarGrid');
    const recurringList = document.getElementById('bdRecurringList');
    const upcomingList  = document.getElementById('bdUpcomingList');
    const upcomingEmpty = document.getElementById('bdUpcomingEmpty');

    function todayStr() {
        const d = new Date();
        return d.getFullYear() + '-' + String(d.getMonth()+1).padStart(2,'0') + '-' + String(d.getDate()).padStart(2,'0');
    }

    function specificBlockFor(dateStr) {
        return blocks.find(b => b.type === 'specific_date' && b.blocked_date === dateStr) || null;
    }
    function recurringBlockFor(weekday) {
        return blocks.find(b => b.type === 'recurring_weekday' && b.weekday === weekday) || null;
    }

    // ── Calendar rendering ──────────────────────────────────────────────────
    function renderCalendar() {
        monthLabel.textContent = new Date(viewYear, viewMonth, 1).toLocaleDateString('en-PH', { month: 'long', year: 'numeric' });
        calendarGrid.innerHTML = '';

        ['S','M','T','W','T','F','S'].forEach(d => {
            const el = document.createElement('div');
            el.className = 'text-center text-muted small fw-semibold';
            el.textContent = d;
            calendarGrid.appendChild(el);
        });

        const firstDay   = new Date(viewYear, viewMonth, 1).getDay();
        const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
        const today = todayStr();

        for (let i = 0; i < firstDay; i++) {
            calendarGrid.appendChild(document.createElement('div'));
        }

        for (let day = 1; day <= daysInMonth; day++) {
            const dateObj = new Date(viewYear, viewMonth, day);
            const dateStr = viewYear + '-' + String(viewMonth+1).padStart(2,'0') + '-' + String(day).padStart(2,'0');
            const weekday = dateObj.getDay();
            const isPast  = dateStr < today;

            const specific  = specificBlockFor(dateStr);
            const recurring = recurringBlockFor(weekday);
            const blocked   = specific || recurring;

            const cell = document.createElement('div');
            cell.textContent = day;
            cell.className = 'text-center py-2 rounded';
            cell.style.fontSize = '.8rem';
            cell.style.cursor = isPast ? 'default' : 'pointer';

            if (isPast) {
                cell.style.color = '#ccc';
            } else if (specific) {
                cell.style.background = '#f8d7da'; cell.style.color = '#842029'; cell.style.fontWeight = '700';
            } else if (recurring) {
                cell.style.background = '#fff3cd'; cell.style.color = '#856404'; cell.style.fontWeight = '700';
            } else {
                cell.style.background = '#f8f9fa';
            }

            if (!isPast) {
                cell.addEventListener('click', () => openBlockModal(specific || recurring, dateStr));
            }
            calendarGrid.appendChild(cell);
        }
    }

    document.getElementById('bdPrevMonth').addEventListener('click', () => {
        viewMonth--; if (viewMonth < 0) { viewMonth = 11; viewYear--; }
        renderCalendar();
    });
    document.getElementById('bdNextMonth').addEventListener('click', () => {
        viewMonth++; if (viewMonth > 11) { viewMonth = 0; viewYear++; }
        renderCalendar();
    });

    // ── Recurring weekday checkboxes ─────────────────────────────────────────
    function renderRecurring() {
        recurringList.innerHTML = WEEKDAY_NAMES.map((name, idx) => {
            const block = recurringBlockFor(idx);
            return `
                <div class="d-flex align-items-center justify-content-between py-1">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" id="bdWeekday${idx}" ${block ? 'checked' : ''}>
                        <label class="form-check-label small" for="bdWeekday${idx}">${name}</label>
                    </div>
                    ${block ? `<button type="button" class="btn btn-sm btn-link text-muted p-0" style="font-size:11px;" onclick="bdViewRecurring(${idx})"><i class="bi bi-info-circle"></i> reason</button>` : ''}
                </div>`;
        }).join('');

        WEEKDAY_NAMES.forEach((name, idx) => {
            document.getElementById('bdWeekday' + idx).addEventListener('change', function (e) {
                if (this.checked) {
                    openBlockModal(null, null, idx); // recurring mode
                } else {
                    const block = recurringBlockFor(idx);
                    if (block) removeBlock(block.id);
                    else this.checked = false;
                }
            });
        });
    }
    window.bdViewRecurring = function (weekday) {
        const block = recurringBlockFor(weekday);
        if (block) openBlockModal(block, null, weekday);
    };

    // ── Upcoming list ─────────────────────────────────────────────────────
    function renderUpcoming() {
        const today = todayStr();
        const upcoming = blocks
            .filter(b => b.type === 'specific_date' && b.blocked_date >= today)
            .sort((a, b) => a.blocked_date.localeCompare(b.blocked_date));

        upcomingEmpty.style.display = upcoming.length === 0 ? '' : 'none';
        upcomingList.querySelectorAll('.bd-upcoming-item').forEach(el => el.remove());

        upcoming.forEach(b => {
            const row = document.createElement('div');
            row.className = 'bd-upcoming-item d-flex align-items-start justify-content-between py-2 border-bottom';
            row.innerHTML = `
                <div>
                    <div class="fw-semibold small" style="color:#2d1f1c;">${new Date(b.blocked_date + 'T00:00:00').toLocaleDateString('en-PH',{month:'short',day:'numeric',year:'numeric'})}</div>
                    <div class="text-muted" style="font-size:11.5px;">${b.reason}</div>
                </div>
                <button type="button" class="btn btn-sm btn-link text-danger p-0" style="font-size:11px;" onclick="bdRemove('${b.id}')"><i class="bi bi-trash3"></i></button>`;
            upcomingList.appendChild(row);
        });
    }
    window.bdRemove = function (id) { removeBlock(id); };

    // ── Block-date modal ─────────────────────────────────────────────────
    const modalEl = document.getElementById('blockDateModal');
    // FIX: same issue as markInactiveModal above - was evaluated
    // immediately here at script-parse time, which throws if Bootstrap's
    // own script hasn't finished loading yet. Lazy + memoized instead.
    let _blockDateModal = null;
    function getBlockDateModal() {
        if (!_blockDateModal) _blockDateModal = new bootstrap.Modal(modalEl);
        return _blockDateModal;
    }
    let pendingContext = null; // { mode: 'new'|'view', dateStr, weekday }

    function openBlockModal(existingBlock, dateStr, weekday) {
        document.getElementById('blockDateReasonInput').value = '';
        document.getElementById('blockDateReasonError').style.display = 'none';

        const displayDate = dateStr
            ? new Date(dateStr + 'T00:00:00').toLocaleDateString('en-PH', { month: 'long', day: 'numeric', year: 'numeric' })
            : ('Every ' + WEEKDAY_NAMES[weekday]);

        if (existingBlock) {
            // Viewing/removing an existing block
            document.getElementById('blockDateModalTitle').textContent = 'Blocked Date';
            // Clicked via the calendar on a date covered by a RECURRING
            // pattern (not a one-off block for that exact date) — make
            // this explicit, since removing it removes the whole weekly
            // pattern, not just the one date that was clicked.
            document.getElementById('blockDateModalDate').textContent = (dateStr && existingBlock.type === 'recurring_weekday')
                ? `${displayDate} — blocked because every ${WEEKDAY_NAMES[existingBlock.weekday]} is closed`
                : displayDate;
            document.getElementById('blockDateExistingReasonBox').textContent = existingBlock.reason;
            document.getElementById('blockDateNewForm').style.display = 'none';
            document.getElementById('blockDateExistingView').style.display = '';
            document.getElementById('blockDateConfirmBtn').style.display = 'none';
            document.getElementById('blockDateRemoveBtn').style.display = '';
            pendingContext = { mode: 'view', id: existingBlock.id };
        } else {
            // Blocking a new date/weekday — reason required
            document.getElementById('blockDateModalTitle').textContent = 'Block this date?';
            document.getElementById('blockDateModalDate').textContent = dateStr ? displayDate : (displayDate + ' (recurring)');
            document.getElementById('blockDateNewForm').style.display = '';
            document.getElementById('blockDateExistingView').style.display = 'none';
            document.getElementById('blockDateConfirmBtn').style.display = '';
            document.getElementById('blockDateRemoveBtn').style.display = 'none';
            pendingContext = { mode: 'new', dateStr, weekday };
        }
        getBlockDateModal().show();
    }

    document.getElementById('blockDateConfirmBtn').addEventListener('click', function () {
        const reason = document.getElementById('blockDateReasonInput').value.trim();
        if (!reason) {
            document.getElementById('blockDateReasonError').style.display = 'block';
            return;
        }
        const payload = pendingContext.dateStr
            ? { type: 'specific_date', blocked_date: pendingContext.dateStr, reason }
            : { type: 'recurring_weekday', weekday: pendingContext.weekday, reason };
        addBlock(payload);
    });

    document.getElementById('blockDateRemoveBtn').addEventListener('click', function () {
        removeBlock(pendingContext.id);
        getBlockDateModal().hide();
    });

    // Reverts a recurring checkbox that was optimistically checked but the
    // modal was cancelled without confirming — otherwise it'd stay checked
    // with no actual block behind it until the next full page reload.
    modalEl.addEventListener('hidden.bs.modal', function () {
        if (pendingContext && pendingContext.mode === 'new' && pendingContext.weekday !== undefined) {
            const cb = document.getElementById('bdWeekday' + pendingContext.weekday);
            if (cb && !recurringBlockFor(pendingContext.weekday)) cb.checked = false;
        }
        pendingContext = null;
    });

    function addBlock(payload) {
        fetch(storeUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            body: JSON.stringify(payload),
        })
        .then(async r => ({ ok: r.ok, json: await r.json().catch(() => null) }))
        .then(({ ok, json }) => {
            if (ok && json?.success) {
                blocks.push(json.block);
                getBlockDateModal().hide();
                renderAll();
            } else {
                document.getElementById('blockDateReasonError').textContent = json?.message || 'Something went wrong.';
                document.getElementById('blockDateReasonError').style.display = 'block';
            }
        })
        .catch(() => {
            document.getElementById('blockDateReasonError').textContent = 'Network error. Please try again.';
            document.getElementById('blockDateReasonError').style.display = 'block';
        });
    }

    function removeBlock(id) {
        fetch(destroyUrlTpl.replace('__ID__', id), {
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
        })
        .then(r => r.json())
        .then(json => {
            if (json?.success) {
                blocks = blocks.filter(b => b.id !== id);
                renderAll();
            }
        })
        .catch(() => {});
    }

    function renderAll() {
        renderCalendar();
        renderRecurring();
        renderUpcoming();
    }

    renderAll();
})();

// ─── Amenity modal ────────────────────────────────────────────────────────────
function openAddAmenityModal() {
    document.getElementById('newAmenityName').value = '';
    document.getElementById('amenityError').style.display = 'none';
    new bootstrap.Modal(document.getElementById('addAmenityModal')).show();
}
function saveAmenity() {
    const name = document.getElementById('newAmenityName').value.trim();
    const err  = document.getElementById('amenityError');
    if (!name) { err.textContent = 'Please enter an amenity name'; err.style.display = 'block'; return; }
    fetch('{{ route("admin.amenities.store") }}', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        body: JSON.stringify({ name })
    }).then(r => r.json()).then(d => {
        if (d.success) {
            const a = d.amenity;
            document.getElementById('amenitiesList').insertAdjacentHTML('beforeend',
                `<div class="col-md-3 mb-2"><div class="form-check">
                    <input class="form-check-input" type="checkbox" name="amenities[]" value="${a.name}" id="amenity${a.id}" checked>
                    <label class="form-check-label" for="amenity${a.id}">${a.name}</label>
                </div></div>`);
            bootstrap.Modal.getInstance(document.getElementById('addAmenityModal')).hide();
        }
    }).catch(e => { err.textContent = 'Error: ' + e.message; err.style.display = 'block'; });
}

// ─── Activity modal ───────────────────────────────────────────────────────────
function openAddActivityModal() {
    document.getElementById('newActivityName').value = '';
    document.getElementById('activityError').style.display = 'none';
    new bootstrap.Modal(document.getElementById('addActivityModal')).show();
}
function saveActivity() {
    const name = document.getElementById('newActivityName').value.trim();
    const err  = document.getElementById('activityError');
    if (!name) { err.textContent = 'Please enter an activity name'; err.style.display = 'block'; return; }
    fetch('{{ route("admin.activities.store") }}', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        body: JSON.stringify({ name })
    }).then(r => r.json()).then(d => {
        if (d.success) {
            const a = d.activity;
            document.getElementById('activitiesList').insertAdjacentHTML('beforeend',
                `<div class="col-md-3 mb-2"><div class="form-check">
                    <input class="form-check-input" type="checkbox" name="activities[]" value="${a.name}" id="activity${a.id}" checked>
                    <label class="form-check-label" for="activity${a.id}">${a.name}</label>
                </div></div>`);
            bootstrap.Modal.getInstance(document.getElementById('addActivityModal')).hide();
        }
    }).catch(e => { err.textContent = 'Error: ' + e.message; err.style.display = 'block'; });
}
</script>

{{-- ════════════════════════════════════════════════════
     LOCATION PICKER MAP — search, click, drag, locate-me,
     satellite toggle, and recenter-when-panned-far
     (copied from create.blade.php; only the initial-center
     comment differs since edit starts from saved coords)
════════════════════════════════════════════════════ --}}
<script src="{{ asset('js/mapbox/mapbox-gl.js') }}"></script>
<script>
(function () {
    const MAPBOX_TOKEN = '{{ $mapboxToken ?? '' }}';
    const IS_TOKEN_SET = MAPBOX_TOKEN && MAPBOX_TOKEN.startsWith('pk.');
    const OPOL_CENTER  = [124.5975, 8.5080];
    const OPOL_ZOOM    = 13;
    const STREETS_STYLE   = 'mapbox://styles/mapbox/streets-v12';
    const SATELLITE_STYLE = 'mapbox://styles/mapbox/satellite-streets-v12';
    const FAR_THRESHOLD_KM = 15; // distance from pin/Opol before "Recenter" appears

    const latField        = document.getElementById('spotLatField');
    const lngField        = document.getElementById('spotLngField');
    const addressField    = document.getElementById('spotAddressField');
    const searchInput     = document.getElementById('spotGeoSearch');
    const searchBtn       = document.getElementById('spotGeoSearchBtn');
    const suggestBox      = document.getElementById('spotAddressSuggestion');
    const suggestTxt      = document.getElementById('spotSuggestedAddressTxt');
    const useSuggestedBtn = document.getElementById('spotUseSuggestedBtn');
    const controlsOverlay = document.getElementById('mapControlsOverlay');
    const locateBtn       = document.getElementById('mapLocateBtn');
    const satelliteBtn    = document.getElementById('mapSatelliteBtn');
    const recenterBtn     = document.getElementById('mapRecenterBtn');

    if (!IS_TOKEN_SET) {
        document.getElementById('spotMapPlaceholder').style.display = 'flex';
        if (controlsOverlay) controlsOverlay.style.display = 'none';
        if (recenterBtn)     recenterBtn.style.display = 'none';
        return;
    }

    mapboxgl.accessToken = MAPBOX_TOKEN;

    // Start at the spot's existing lat/lng — always present here on edit
    // (unless the spot never had coordinates set), otherwise center on Opol.
    const initialLat = parseFloat(latField.value) || null;
    const initialLng = parseFloat(lngField.value) || null;
    const startCenter = (initialLat && initialLng) ? [initialLng, initialLat] : OPOL_CENTER;
    const startZoom   = (initialLat && initialLng) ? 15 : OPOL_ZOOM;

    const map = new mapboxgl.Map({
        container: 'spotLocationMap',
        style: STREETS_STYLE,
        center: startCenter,
        zoom: startZoom,
    });
    map.addControl(new mapboxgl.NavigationControl(), 'top-right');

    const marker = new mapboxgl.Marker({ color: '#e85d4f', draggable: true })
        .setLngLat(startCenter);

    let markerPlaced = false;
    if (initialLat && initialLng) {
        marker.addTo(map);
        markerPlaced = true;
    }

    function setLocation(lng, lat, { fly = true, reverseGeocode = true } = {}) {
        latField.value = lat.toFixed(6);
        lngField.value = lng.toFixed(6);
        marker.setLngLat([lng, lat]);
        if (!markerPlaced) {
            marker.addTo(map);
            markerPlaced = true;
        }
        if (fly) map.flyTo({ center: [lng, lat], zoom: 15, duration: 1000 });
        if (reverseGeocode) reverseGeocodeAndSuggest(lng, lat);
    }

    // ── Click on map to drop/move the pin ──────────────────────────────────
    map.on('click', (e) => {
        setLocation(e.lngLat.lng, e.lngLat.lat, { fly: false });
    });

    // ── Drag the pin to fine-tune ───────────────────────────────────────────
    marker.on('dragend', () => {
        const { lng, lat } = marker.getLngLat();
        setLocation(lng, lat, { fly: false });
    });

    // ── Manual lat/lng typing keeps the pin in sync ────────────────────────
    function onManualCoordChange() {
        const lat = parseFloat(latField.value);
        const lng = parseFloat(lngField.value);
        if (isNaN(lat) || isNaN(lng)) return;
        setLocation(lng, lat, { fly: true, reverseGeocode: false });
    }
    latField.addEventListener('change', onManualCoordChange);
    lngField.addEventListener('change', onManualCoordChange);

    // ── Address / landmark search (Mapbox Geocoding, biased to Opol area) ──
    function runSearch() {
        const query = searchInput.value.trim();
        if (!query) return;
        searchBtn.disabled = true;
        searchBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        fetch(`https://api.mapbox.com/geocoding/v5/mapbox.places/${encodeURIComponent(query)}.json?access_token=${MAPBOX_TOKEN}&country=PH&proximity=${OPOL_CENTER[0]},${OPOL_CENTER[1]}&limit=1`)
            .then(r => r.json())
            .then(data => {
                if (!data.features || !data.features.length) {
                    alert('Location not found. Try a different search term.');
                    return;
                }
                const [lng, lat] = data.features[0].center;
                setLocation(lng, lat, { fly: true, reverseGeocode: true });
            })
            .catch(() => alert('Search failed. Please try again.'))
            .finally(() => {
                searchBtn.disabled = false;
                searchBtn.innerHTML = '<i class="bi bi-search"></i>';
            });
    }
    searchBtn.addEventListener('click', runSearch);
    searchInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') { e.preventDefault(); runSearch(); }
    });

    // ── Reverse geocode the dropped pin → offer to fill the Address field ──
    // We never overwrite what the admin typed automatically; it's always an
    // explicit "Use this" click, so manual address edits are never clobbered.
    let reverseGeocodeToken = 0;
    function reverseGeocodeAndSuggest(lng, lat) {
        const myToken = ++reverseGeocodeToken;
        fetch(`https://api.mapbox.com/geocoding/v5/mapbox.places/${lng},${lat}.json?access_token=${MAPBOX_TOKEN}&limit=1`)
            .then(r => r.json())
            .then(data => {
                if (myToken !== reverseGeocodeToken) return; // stale response, a newer pin move superseded it
                if (!data.features || !data.features.length) { suggestBox.style.display = 'none'; return; }
                suggestTxt.textContent = data.features[0].place_name;
                suggestBox.style.display = 'block';
            })
            .catch(() => { suggestBox.style.display = 'none'; });
    }
    useSuggestedBtn.addEventListener('click', () => {
        addressField.value = suggestTxt.textContent;
        suggestBox.style.display = 'none';
    });

    // ── Satellite / street toggle ───────────────────────────────────────────
    // Marker + NavigationControl are separate from the style, so they persist
    // across setStyle() calls without needing to be re-added.
    let isSatellite = false;
    if (satelliteBtn) {
        satelliteBtn.addEventListener('click', () => {
            isSatellite = !isSatellite;
            map.setStyle(isSatellite ? SATELLITE_STYLE : STREETS_STYLE);
            satelliteBtn.classList.toggle('active-map-btn', isSatellite);
            satelliteBtn.innerHTML = isSatellite
                ? '<i class="bi bi-map"></i>'
                : '<i class="bi bi-globe-americas"></i>';
            satelliteBtn.title = isSatellite ? 'Switch to street map' : 'Switch to satellite view';
        });
    }

    // ── Use my current location ─────────────────────────────────────────────
    if (locateBtn) {
        locateBtn.addEventListener('click', () => {
            if (!navigator.geolocation) {
                alert('Geolocation is not supported by your browser.');
                return;
            }
            locateBtn.disabled  = true;
            const originalHtml  = locateBtn.innerHTML;
            locateBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    const { latitude, longitude } = pos.coords;
                    setLocation(longitude, latitude, { fly: true, reverseGeocode: true });
                    locateBtn.disabled  = false;
                    locateBtn.innerHTML = originalHtml;
                },
                (err) => {
                    alert('Could not get your location: ' + err.message);
                    locateBtn.disabled  = false;
                    locateBtn.innerHTML = originalHtml;
                },
                { enableHighAccuracy: true, timeout: 10000 }
            );
        });
    }

    // ── Recenter button — appears when the map is panned far from the pin ──
    function haversineKm(lng1, lat1, lng2, lat2) {
        const R = 6371;
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLng = (lng2 - lng1) * Math.PI / 180;
        const a = Math.sin(dLat / 2) ** 2 +
                  Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * Math.sin(dLng / 2) ** 2;
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }
    function referencePoint() {
        // Prefer the placed pin; fall back to Opol center
        return markerPlaced ? marker.getLngLat().toArray() : OPOL_CENTER;
    }
    function checkRecenterVisibility() {
        if (!recenterBtn) return;
        const center = map.getCenter();
        const [refLng, refLat] = referencePoint();
        const dist = haversineKm(center.lng, center.lat, refLng, refLat);
        recenterBtn.style.display = dist > FAR_THRESHOLD_KM ? 'flex' : 'none';
    }
    map.on('moveend', checkRecenterVisibility);
    if (recenterBtn) {
        recenterBtn.addEventListener('click', () => {
            const [refLng, refLat] = referencePoint();
            map.flyTo({ center: [refLng, refLat], zoom: markerPlaced ? 15 : OPOL_ZOOM, duration: 800 });
        });
    }
})();
</script>

@endsection