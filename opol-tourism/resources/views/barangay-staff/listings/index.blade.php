@extends('layouts.app')

@section('title', 'Listing Management - Opol Tourism')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">

        {{-- ── Header ── --}}
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div>
                <h2 class="fw-bold mb-0">Listing Management</h2>
                <p class="text-muted mb-0">Manage your barangay's services and products</p>
            </div>

            <div class="d-flex gap-2" id="headerActions">
                {{-- Archived Services button --}}
                <button id="archivedServicesBtn"
                        class="btn btn-outline-secondary"
                        onclick="openArchivedModal('services')">
                    <i class="bi bi-archive me-1"></i> Archived Services
                    @if($archivedServiceCount > 0)
                        <span class="badge bg-secondary ms-1">{{ $archivedServiceCount }}</span>
                    @endif
                </button>

                {{-- Archived Products button --}}
                <button id="archivedProductsBtn"
                        class="btn btn-outline-secondary"
                        style="display:none;"
                        onclick="openArchivedModal('products')">
                    <i class="bi bi-archive me-1"></i> Archived Products
                    @if($archivedProductCount > 0)
                        <span class="badge bg-secondary ms-1">{{ $archivedProductCount }}</span>
                    @endif
                </button>

                {{-- Add Product button --}}
                <button class="btn btn-primary" id="addProductBtn"
                        style="display:none;"
                        data-bs-toggle="modal" data-bs-target="#addProductModal">
                    <i class="bi bi-plus-circle me-1"></i> Add Product
                </button>
            </div>
        </div>

        {{-- ── Alerts ── --}}
        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        {{-- ── Stats ── --}}
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-primary bg-opacity-10 text-primary me-3">
                            <i class="bi bi-wrench"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ $services->count() }}</h3>
                            <p class="text-muted mb-0 small">Total Services</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-success bg-opacity-10 text-success me-3">
                            <i class="bi bi-bag"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ $products->count() }}</h3>
                            <p class="text-muted mb-0 small">Total Products</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-info bg-opacity-10 text-info me-3">
                            <i class="bi bi-list-check"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ $services->count() + $products->count() }}</h3>
                            <p class="text-muted mb-0 small">Total Listings</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-warning bg-opacity-10 text-warning me-3">
                            <i class="bi bi-eye"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">
                                {{ $services->where('is_active', true)->count() + $products->where('is_active', true)->count() }}
                            </h3>
                            <p class="text-muted mb-0 small">Visible to Tourists</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ── Main Card with Tabs ── --}}
        <div class="card">
            <div class="card-body pb-0">
                <ul class="nav nav-tabs border-0 mb-0">
                    <li class="nav-item">
                        <button class="nav-link active fw-semibold" id="servicesTab"
                                onclick="switchTab('services')">
                            <i class="bi bi-wrench me-1"></i>Services
                            <span class="badge bg-primary ms-1">{{ $services->count() }}</span>
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" id="productsTab"
                                onclick="switchTab('products')">
                            <i class="bi bi-bag me-1"></i>Products
                            <span class="badge bg-success ms-1">{{ $products->count() }}</span>
                        </button>
                    </li>
                </ul>
            </div>

            {{-- ════════ SERVICES TABLE ════════ --}}
            <div id="servicesSection">
                @if($services->isEmpty())
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-wrench display-1 mb-3 d-block"></i>
                        <p>No services yet. Services are added by local providers via the mobile app.</p>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Image</th>
                                    <th>Name</th>
                                    <th>Category</th>
                                    <th>Price Range</th>
                                    <th>Location</th>
                                    <th>Active</th>
                                    <th class="text-end pe-4">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($services as $service)
                                @php
                                    $svcPriceDisplay = ($service->base_fare !== null || $service->price_per_km !== null)
                                        ? '₱' . number_format($service->base_fare ?? 0, 2) . ' + ₱' . number_format($service->price_per_km ?? 0, 2) . '/km'
                                        : '₱' . number_format($service->price ?? 0, 2);
                                @endphp
                                <tr>
                                    <td class="ps-4">
                                        @if($service->image_url)
                                            <img src="{{ asset('storage/' . $service->image_url) }}" loading="lazy" decoding="async" width="50" height="50"
                                                 style="width:50px;height:50px;object-fit:cover;border-radius:8px;" alt="">
                                        @else
                                            <div style="width:50px;height:50px;background:#f0f0f0;border-radius:8px;
                                                        display:flex;align-items:center;justify-content:center;">
                                                <i class="bi bi-image text-muted"></i>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="fw-semibold">{{ $service->name }}</td>
                                    <td>{{ $service->category->name ?? 'N/A' }}</td>
                                    <td>{{ $svcPriceDisplay }}</td>
                                    <td>
                                        @if($service->latitude && $service->longitude)
                                            <span class="badge bg-success">
                                                <i class="bi bi-geo-alt me-1"></i>Mapped
                                            </span>
                                        @else
                                            <span class="badge bg-secondary">No GPS</span>
                                        @endif
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('barangay.services.toggle', $service->id) }}">
                                            @csrf
                                            <button type="submit"
                                                    class="btn btn-sm btn-{{ $service->is_active ? 'success' : 'secondary' }}">
                                                {{ $service->is_active ? 'Active' : 'Inactive' }}
                                            </button>
                                        </form>
                                    </td>
                                    <td class="text-end pe-4">
                                        {{-- View — goes straight to the full detail page
                                             (basic info + ratings/reviews/bookings all in
                                             one place), same as admin/spots does for
                                             attractions. No modal for services. --}}
                                        <a href="{{ route('barangay.services.show', $service->id) }}"
                                           class="btn btn-sm btn-outline-info" title="View Details">
                                            <i class="bi bi-eye"></i>
                                        </a>

                                        {{-- Edit Location only --}}
                                        <button class="btn btn-sm btn-outline-primary"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editServiceModal"
                                                data-id="{{ $service->id }}"
                                                data-name="{{ $service->name }}"
                                                data-latitude="{{ $service->latitude }}"
                                                data-longitude="{{ $service->longitude }}">
                                            <i class="bi bi-geo-alt"></i>
                                        </button>

                                        {{-- Archive --}}
                                        <button class="btn btn-sm btn-outline-warning js-archive"
                                                data-type="service" data-id="{{ $service->id }}" data-name="{{ $service->name }}">
                                            <i class="bi bi-archive"></i>
                                        </button>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- ════════ PRODUCTS TABLE ════════ --}}
            <div id="productsSection" style="display:none;">
                @if($products->isEmpty())
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-bag display-1 mb-3 d-block"></i>
                        <p>No products yet. Click <strong>Add Product</strong> to get started!</p>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Image</th>
                                    <th>Name</th>
                                    <th>Category</th>
                                    <th>Price</th>
                                    <th class="text-end pe-4">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($products as $product)
                                <tr>
                                    <td class="ps-4">
                                        @if($product->image_url)
                                            <img src="{{ asset('storage/' . $product->image_url) }}" loading="lazy" decoding="async" width="50" height="50"
                                                 style="width:50px;height:50px;object-fit:cover;border-radius:8px;" alt="">
                                        @else
                                            <div style="width:50px;height:50px;background:#f0f0f0;border-radius:8px;
                                                        display:flex;align-items:center;justify-content:center;">
                                                <i class="bi bi-image text-muted"></i>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="fw-semibold">{{ $product->name }}</td>
                                    <td>{{ $product->category->name ?? 'N/A' }}</td>
                                    <td>₱{{ number_format($product->price,2) }}</td>
                                    <td class="text-end pe-4">
                                        {{-- View --}}
                                        <button class="btn btn-sm btn-outline-info js-view-product"
                                                data-view="{{ json_encode([
                                                    'name'           => $product->name,
                                                    'description'    => $product->description ?? '',
                                                    'category'       => $product->category->name ?? 'N/A',
                                                    'price'          => '₱' . number_format($product->price, 2),
                                                    'unit'           => $product->unit ?? '',
                                                    'contact_person' => $product->contact_person ?? '',
                                                    'contact_phone'  => $product->contact_phone ?? '',
                                                    'contact_email'  => $product->contact_email ?? '',
                                                    'barangay'       => $product->barangay?->name ?? '',
                                                    'latitude'       => $product->latitude ?? '',
                                                    'longitude'      => $product->longitude ?? '',
                                                    'image_url'      => $product->image_url ?? '',
                                                    'images'         => $product->images ?? [],
                                                    'created_at'     => $product->created_at->format('M d, Y'),
                                                ], JSON_UNESCAPED_UNICODE) }}">
                                            <i class="bi bi-eye"></i>
                                        </button>

                                        {{-- Edit --}}
                                        {{-- Note: data-gallery uses single quotes so JSON double-quotes are preserved --}}
                                        <button class="btn btn-sm btn-outline-primary"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editProductModal"
                                                data-id="{{ $product->id }}"
                                                data-name="{{ e($product->name) }}"
                                                data-description="{{ e($product->description) }}"
                                                data-category="{{ $product->category_id }}"
                                                data-price="{{ $product->price }}"
                                                data-unit="{{ e($product->unit) }}"
                                                data-latitude="{{ $product->latitude }}"
                                                data-longitude="{{ $product->longitude }}"
                                                data-contact-person="{{ e($product->contact_person) }}"
                                                data-contact-phone="{{ e($product->contact_phone) }}"
                                                data-contact-email="{{ e($product->contact_email) }}"
                                                data-image="{{ e($product->image_url ?? '') }}"
                                                data-gallery='{{ json_encode($product->images ?? []) }}'>
                                            <i class="bi bi-pencil"></i>
                                        </button>

                                        {{-- Archive --}}
                                        <button class="btn btn-sm btn-outline-warning js-archive"
                                                data-type="product" data-id="{{ $product->id }}" data-name="{{ $product->name }}">
                                            <i class="bi bi-archive"></i>
                                        </button>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

        </div>{{-- end .card --}}
    </div>
</div>

{{-- ════════ MODALS ════════ --}}
@include('barangay-staff.listings.modals.add-product')
@include('barangay-staff.listings.modals.edit-product')
@include('barangay-staff.listings.modals.edit-service')
@include('barangay-staff.listings.modals.view-listing')
@include('barangay-staff.listings.modals.archive-confirm')
@include('barangay-staff.listings.modals.add-category')
@include('barangay-staff.listings.modals.archived-listings')

{{-- ════════ JAVASCRIPT ════════ --}}
<script>
// ── Delegated row actions (replaces a long inline onclick on every row) ───────
document.addEventListener('click', function (e) {
    var arch = e.target.closest('.js-archive');
    if (arch) { openArchiveModal(arch.dataset.type, arch.dataset.id, arch.dataset.name); return; }
    var view = e.target.closest('.js-view-product');
    if (view) {
        try { viewListing('product', JSON.parse(view.dataset.view)); } catch (err) { console.error(err); }
    }
});

// ── Browser-side photo shrink ─────────────────────────────────────────────────
// Phone photos are 3–10 MB, but the server rejects anything over 2 MB (and the
// upload is slow). Re-encode big pictures to max 2400px JPEG before they are
// added; small files and anything that fails are left untouched.
window.shrinkImage = async function (file) {
    try {
        if (!file || !/^image\/(jpeg|png|webp)$/.test(file.type) || file.size < 600 * 1024) return file;
        var bmp   = await createImageBitmap(file);
        var scale = Math.min(1, 2400 / Math.max(bmp.width, bmp.height));
        var w = Math.round(bmp.width * scale), h = Math.round(bmp.height * scale);
        var c = document.createElement('canvas'); c.width = w; c.height = h;
        var ctx = c.getContext('2d');
        ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, w, h);
        ctx.drawImage(bmp, 0, 0, w, h);
        if (bmp.close) bmp.close();
        var blob = await new Promise(function (r) { c.toBlob(r, 'image/jpeg', 0.85); });
        if (!blob || blob.size >= file.size) return file;
        return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
    } catch (err) { return file; }
};

// ── Tab switching ─────────────────────────────────────────────────────────────
function switchTab(tab) {
    ['services', 'products'].forEach(function(t) {
        document.getElementById(t + 'Section').style.display = (t === tab) ? 'block' : 'none';
        document.getElementById(t + 'Tab').classList.toggle('active',      t === tab);
        document.getElementById(t + 'Tab').classList.toggle('fw-semibold', t === tab);
    });
    document.getElementById('archivedServicesBtn').style.display = (tab === 'services') ? '' : 'none';
    document.getElementById('archivedProductsBtn').style.display = (tab === 'products') ? '' : 'none';
    document.getElementById('addProductBtn').style.display       = (tab === 'products') ? '' : 'none';
}

// ── Init: restore tab from URL ?tab= param ────────────────────────────────────
(function () {
    var params = new URLSearchParams(window.location.search);
    switchTab(params.get('tab') === 'products' ? 'products' : 'services');
})();

// ── Archived modal ────────────────────────────────────────────────────────────
function openArchivedModal(tab) {
    switchArchivedTab(tab);
    bootstrap.Modal.getOrCreateInstance(document.getElementById('archivedModal')).show();
}

function switchArchivedTab(tab) {
    document.getElementById('archivedServicesSection').style.display = (tab === 'services') ? 'block' : 'none';
    document.getElementById('archivedProductsSection').style.display = (tab === 'products') ? 'block' : 'none';
    document.getElementById('archivedServicesTab').classList.toggle('active',      tab === 'services');
    document.getElementById('archivedServicesTab').classList.toggle('fw-semibold', tab === 'services');
    document.getElementById('archivedProductsTab').classList.toggle('active',      tab === 'products');
    document.getElementById('archivedProductsTab').classList.toggle('fw-semibold', tab === 'products');
}

// ── Add Product image uploader ────────────────────────────────────────────────
function setupImageUpload(prefix) {
    var dropZone    = document.getElementById(prefix + 'DropZone');
    var input       = document.getElementById(prefix + 'Image');
    var placeholder = document.getElementById(prefix + 'Placeholder');
    var preview     = document.getElementById(prefix + 'Preview');
    var previewImg  = document.getElementById(prefix + 'PreviewImg');
    if (!dropZone) return;
    dropZone.addEventListener('click', function() { input.click(); });
    input.addEventListener('change', function(e) {
        if (e.target.files.length > 0) {
            var reader = new FileReader();
            reader.onload = function(ev) {
                previewImg.src = ev.target.result;
                placeholder.classList.add('d-none');
                preview.classList.remove('d-none');
            };
            reader.readAsDataURL(e.target.files[0]);
        }
    });
}

function clearPreview(prefix) {
    var input = document.getElementById(prefix + 'Image');
    if (input) input.value = '';
    var ph = document.getElementById(prefix + 'Placeholder');
    var pr = document.getElementById(prefix + 'Preview');
    if (ph) ph.classList.remove('d-none');
    if (pr) pr.classList.add('d-none');
}

setupImageUpload('addProduct');

document.getElementById('addProductModal').addEventListener('hidden.bs.modal', function() {
    clearPreview('addProduct');
    document.getElementById('addProductForm').reset();
});

// ── View listing modal ────────────────────────────────────────────────────────
function viewListing(type, data) {
    document.getElementById('viewModalTitle').innerHTML =
        '<i class="bi bi-eye me-2 text-info"></i>' +
        (type === 'service' ? 'Service' : 'Product') + ' Details';

    var storageBase = '{{ asset("storage") }}/';
    var allImages   = [];

    if (data.image_url) {
        var featured = data.image_url.startsWith('http')
            ? data.image_url
            : storageBase + data.image_url;
        allImages.push(featured);
    }

    if (data.images && Array.isArray(data.images)) {
        data.images.forEach(function (img) {
            if (!img) return;
            var fullUrl = img.startsWith('http') ? img : storageBase + img;
            if (!allImages.includes(fullUrl)) allImages.push(fullUrl);
        });
    }

    if (typeof vlmInit === 'function') {
        vlmInit(allImages, data.name || '', data.category || '');
    }

    document.getElementById('viewName').textContent          = data.name           || '—';
    document.getElementById('viewCategory').textContent      = data.category       || '—';
    document.getElementById('viewPrice').textContent         = data.price          || '—';
    document.getElementById('viewBarangay').textContent      = data.barangay       || '—';
    document.getElementById('viewDescription').textContent   = data.description    || 'No description.';
    document.getElementById('viewContactPerson').textContent = data.contact_person || '—';
    document.getElementById('viewContactPhone').textContent  = data.contact_phone  || '—';
    document.getElementById('viewContactEmail').textContent  = data.contact_email  || '—';
    document.getElementById('viewCreatedAt').textContent     = data.created_at     || '—';

    var gpsWrap = document.getElementById('viewGpsWrap');
    if (data.latitude && data.longitude) {
        document.getElementById('viewGps').innerHTML =
            '<a href="https://maps.google.com/?q=' + data.latitude + ',' + data.longitude +
            '" target="_blank" class="text-primary">' +
            '<i class="bi bi-geo-alt me-1"></i>' +
            data.latitude + ', ' + data.longitude + '</a>';
        gpsWrap.classList.remove('d-none');
    } else {
        gpsWrap.classList.add('d-none');
    }

    var stockBadge = document.getElementById('viewStockBadge');
    if (type === 'product') {
        stockBadge.textContent   = (data.unit ? data.unit : '');
        stockBadge.classList.remove('d-none');
    } else {
        stockBadge.classList.add('d-none');
    }

    bootstrap.Modal.getOrCreateInstance(document.getElementById('viewListingModal')).show();
}

// ── Archive confirm modal ─────────────────────────────────────────────────────
function openArchiveModal(type, id, name) {
    document.getElementById('archiveItemName').textContent = name;
    var tab  = (type === 'service') ? 'services' : 'products';
    var base = (type === 'service') ? '/barangay/services/' + id : '/barangay/products/' + id;
    document.getElementById('archiveForm').action = base + '?tab=' + tab;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('archiveConfirmModal')).show();
}

// ── Add Category modal ────────────────────────────────────────────────────────
function openAddCategoryModal(type, context) {
    context = context || 'add';
    document.getElementById('newCategoryName').value        = '';
    document.getElementById('categoryError').style.display = 'none';
    document.getElementById('newCategoryType').value        = type;
    document.getElementById('newCategoryContext').value     = context;
    document.getElementById('addCategoryModalTitle').innerHTML =
        '<i class="bi bi-plus-circle me-2 text-primary"></i>Add New ' +
        (type === 'service' ? 'Service' : 'Product') + ' Category';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('addCategoryModal')).show();
}

function saveNewCategory() {
    var name    = document.getElementById('newCategoryName').value.trim();
    var type    = document.getElementById('newCategoryType').value;
    var context = document.getElementById('newCategoryContext').value;
    var errDiv  = document.getElementById('categoryError');

    if (!name) {
        errDiv.textContent   = 'Please enter a category name.';
        errDiv.style.display = 'block';
        return;
    }

    fetch('{{ route("barangay.categories.store") }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}'
        },
        body: JSON.stringify({ name: name, type: type })
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) {
            var cat = data.category;
            if (type === 'product') {
                document.getElementById('addProductCategory').add(new Option(cat.name, cat.id));
                document.getElementById('editProductCategory').add(new Option(cat.name, cat.id));
                if (context === 'add') document.getElementById('addProductCategory').value = cat.id;
                else                   document.getElementById('editProductCategory').value = cat.id;
            }
            bootstrap.Modal.getOrCreateInstance(document.getElementById('addCategoryModal')).hide();
        } else {
            errDiv.textContent   = data.message || 'Failed to save category.';
            errDiv.style.display = 'block';
        }
    })
    .catch(function(e) {
        errDiv.textContent   = 'Error: ' + e.message;
        errDiv.style.display = 'block';
    });
}

// ── Edit Service Modal (GPS only) ─────────────────────────────────────────────
document.getElementById('editServiceModal').addEventListener('show.bs.modal', function(e) {
    var btn = e.relatedTarget;
    document.getElementById('editServiceForm').action             = '/barangay/services/' + btn.dataset.id;
    document.getElementById('editServiceNameDisplay').textContent = btn.dataset.name      || '—';
    document.getElementById('editServiceLatitude').value          = btn.dataset.latitude  || '';
    document.getElementById('editServiceLongitude').value         = btn.dataset.longitude || '';
});

// ── Edit Product Modal ────────────────────────────────────────────────────────
document.getElementById('editProductModal').addEventListener('show.bs.modal', function(e) {
    var btn = e.relatedTarget;
    if (!btn) return;

    document.getElementById('editProductForm').action         = '/barangay/products/' + btn.dataset.id;
    document.getElementById('editProductName').value          = btn.dataset.name          || '';
    document.getElementById('editProductDescription').value   = btn.dataset.description   || '';
    document.getElementById('editProductCategory').value      = btn.dataset.category      || '';
    document.getElementById('editProductPrice').value         = btn.dataset.price         || '';
    document.getElementById('editProductUnit').value          = btn.dataset.unit          || '';
    document.getElementById('editProductLatitude').value      = btn.dataset.latitude      || '';
    document.getElementById('editProductLongitude').value     = btn.dataset.longitude     || '';
    document.getElementById('editProductContactPerson').value = btn.dataset.contactPerson || '';
    document.getElementById('editProductContactPhone').value  = btn.dataset.contactPhone  || '';
    document.getElementById('editProductContactEmail').value  = btn.dataset.contactEmail  || '';

    // Load existing images into the multi-image uploader
    epLoad(btn.dataset.image || '', btn.dataset.gallery || '[]');
});
</script>

<style>
.stat-card {
    background: white;
    border-radius: 12px;
    padding: 1.5rem 1rem;
    box-shadow: 0 1px 3px rgba(0,0,0,.1);
    transition: transform .2s, box-shadow .2s;
}
.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 6px rgba(0,0,0,.1);
}
.icon {
    width: 48px;
    height: 48px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    font-size: 1.5rem;
    flex-shrink: 0;
}
.main-content {
    padding: 24px;
    height: 100vh;
    overflow-y: auto;
}
</style>
@endsection