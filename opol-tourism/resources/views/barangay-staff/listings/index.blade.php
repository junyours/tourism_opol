@extends('layouts.app')

@section('title', 'Listing Management - Opol Tourism')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">

        {{-- Header --}}
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div>
                <h2 class="fw-bold mb-0">Listing Management</h2>
                <p class="text-muted mb-0">Manage your barangay's services and products</p>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addListingModal">
                    <i class="bi bi-plus-circle me-1"></i> Add Listing
                </button>
            </div>
        </div>

        {{-- Alerts --}}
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

        {{-- Stats --}}
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-primary bg-opacity-10 text-primary me-3"><i class="bi bi-wrench"></i></div>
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
                        <div class="icon bg-success bg-opacity-10 text-success me-3"><i class="bi bi-bag"></i></div>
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
                        <div class="icon bg-info bg-opacity-10 text-info me-3"><i class="bi bi-list-check"></i></div>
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
                        <div class="icon bg-warning bg-opacity-10 text-warning me-3"><i class="bi bi-eye"></i></div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ $services->where('is_active',true)->count() + $products->where('is_active',true)->count() }}</h3>
                            <p class="text-muted mb-0 small">Visible to Tourists</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Tabs --}}
        <div class="card">
            <div class="card-body pb-0">
                <ul class="nav nav-tabs border-0 mb-0">
                    <li class="nav-item">
                        <button class="nav-link active fw-semibold" id="servicesTab" onclick="switchTab('services')">
                            <i class="bi bi-wrench me-1"></i>Services
                            <span class="badge bg-primary ms-1">{{ $services->count() }}</span>
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" id="productsTab" onclick="switchTab('products')">
                            <i class="bi bi-bag me-1"></i>Products
                            <span class="badge bg-success ms-1">{{ $products->count() }}</span>
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" id="archivedTab" onclick="switchTab('archived')">
                            <i class="bi bi-archive me-1"></i>Archived
                            @if($archivedCount > 0)
                                <span class="badge bg-secondary ms-1">{{ $archivedCount }}</span>
                            @endif
                        </button>
                    </li>
                </ul>
            </div>

            {{-- Services Table --}}
            <div id="servicesSection">
                @if($services->isEmpty())
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-wrench display-1 mb-3"></i>
                        <p>No services yet. Click <strong>Add Listing</strong> to get started!</p>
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
                                <tr>
                                    <td class="ps-4">
                                        @if($service->image_url)
                                            <img src="{{ asset('storage/' . $service->image_url) }}" style="width:50px;height:50px;object-fit:cover;border-radius:8px;">
                                        @else
                                            <div style="width:50px;height:50px;background:#f0f0f0;border-radius:8px;display:flex;align-items:center;justify-content:center;">
                                                <i class="bi bi-image text-muted"></i>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="fw-semibold">{{ $service->name }}</td>
                                    <td>{{ $service->category->name ?? 'N/A' }}</td>
                                    <td>₱{{ number_format($service->price_min,2) }} - ₱{{ number_format($service->price_max,2) }}</td>
                                    <td>
                                        @if($service->latitude && $service->longitude)
                                            <span class="badge bg-success"><i class="bi bi-geo-alt me-1"></i>Mapped</span>
                                        @else
                                            <span class="badge bg-secondary">No GPS</span>
                                        @endif
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('barangay.services.toggle', $service->id) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-{{ $service->is_active ? 'success' : 'secondary' }}">
                                                {{ $service->is_active ? 'Active' : 'Inactive' }}
                                            </button>
                                        </form>
                                    </td>
                                    <td class="text-end pe-4">
                                        <button class="btn btn-sm btn-outline-info" onclick="viewListing('service', {
                                            name: '{{ addslashes($service->name) }}',
                                            description: '{{ addslashes($service->description ?? '') }}',
                                            category: '{{ addslashes($service->category->name ?? 'N/A') }}',
                                            price: '₱{{ number_format($service->price_min,2) }} - ₱{{ number_format($service->price_max,2) }}',
                                            contact_person: '{{ addslashes($service->contact_person ?? '') }}',
                                            contact_phone: '{{ $service->contact_phone ?? '' }}',
                                            contact_email: '{{ $service->contact_email ?? '' }}',
                                            barangay: '{{ $service->barangay?->name ?? '' }}',
                                            latitude: '{{ $service->latitude ?? '' }}',
                                            longitude: '{{ $service->longitude ?? '' }}',
                                            image_url: '{{ $service->image_url ?? '' }}',
                                            created_at: '{{ $service->created_at->format('M d, Y') }}'
                                        })"><i class="bi bi-eye"></i></button>
                                        <button class="btn btn-sm btn-outline-primary"
                                            data-bs-toggle="modal" data-bs-target="#editServiceModal"
                                            data-id="{{ $service->id }}"
                                            data-name="{{ $service->name }}"
                                            data-description="{{ $service->description }}"
                                            data-category="{{ $service->category_id }}"
                                            data-price-min="{{ $service->price_min }}"
                                            data-price-max="{{ $service->price_max }}"
                                            data-latitude="{{ $service->latitude }}"
                                            data-longitude="{{ $service->longitude }}"
                                            data-contact-person="{{ $service->contact_person }}"
                                            data-contact-phone="{{ $service->contact_phone }}"
                                            data-contact-email="{{ $service->contact_email }}"
                                            data-image="{{ $service->image_url ?? '' }}">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <button class="btn btn-sm btn-outline-danger"
                                            onclick="openArchiveModal('service', '{{ $service->id }}', '{{ addslashes($service->name) }}')">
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

            {{-- Products Table --}}
            <div id="productsSection" style="display:none;">
                @if($products->isEmpty())
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-bag display-1 mb-3"></i>
                        <p>No products yet. Click <strong>Add Listing</strong> to get started!</p>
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
                                    <th>Stock</th>
                                    <th>Location</th>
                                    <th>Active</th>
                                    <th class="text-end pe-4">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($products as $product)
                                <tr>
                                    <td class="ps-4">
                                        @if($product->image_url)
                                            <img src="{{ asset('storage/' . $product->image_url) }}" style="width:50px;height:50px;object-fit:cover;border-radius:8px;">
                                        @else
                                            <div style="width:50px;height:50px;background:#f0f0f0;border-radius:8px;display:flex;align-items:center;justify-content:center;">
                                                <i class="bi bi-image text-muted"></i>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="fw-semibold">{{ $product->name }}</td>
                                    <td>{{ $product->category->name ?? 'N/A' }}</td>
                                    <td>₱{{ number_format($product->price,2) }}</td>
                                    <td>{{ $product->stock_quantity ?? 0 }}</td>
                                    <td>
                                        @if($product->latitude && $product->longitude)
                                            <span class="badge bg-success"><i class="bi bi-geo-alt me-1"></i>Mapped</span>
                                        @else
                                            <span class="badge bg-secondary">No GPS</span>
                                        @endif
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('barangay.products.toggle', $product->id) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-{{ $product->is_active ? 'success' : 'secondary' }}">
                                                {{ $product->is_active ? 'Active' : 'Inactive' }}
                                            </button>
                                        </form>
                                    </td>
                                    <td class="text-end pe-4">
                                        <button class="btn btn-sm btn-outline-info" onclick="viewListing('product', {
                                            name: '{{ addslashes($product->name) }}',
                                            description: '{{ addslashes($product->description ?? '') }}',
                                            category: '{{ addslashes($product->category->name ?? 'N/A') }}',
                                            price: '₱{{ number_format($product->price,2) }}',
                                            stock: '{{ $product->stock_quantity ?? 0 }}',
                                            unit: '{{ $product->unit ?? '' }}',
                                            contact_person: '{{ addslashes($product->contact_person ?? '') }}',
                                            contact_phone: '{{ $product->contact_phone ?? '' }}',
                                            contact_email: '{{ $product->contact_email ?? '' }}',
                                            barangay: '{{ $product->barangay?->name ?? '' }}',
                                            latitude: '{{ $product->latitude ?? '' }}',
                                            longitude: '{{ $product->longitude ?? '' }}',
                                            image_url: '{{ $product->image_url ?? '' }}',
                                            created_at: '{{ $product->created_at->format('M d, Y') }}'
                                        })"><i class="bi bi-eye"></i></button>
                                        <button class="btn btn-sm btn-outline-primary"
                                            data-bs-toggle="modal" data-bs-target="#editProductModal"
                                            data-id="{{ $product->id }}"
                                            data-name="{{ $product->name }}"
                                            data-description="{{ $product->description }}"
                                            data-category="{{ $product->category_id }}"
                                            data-price="{{ $product->price }}"
                                            data-stock="{{ $product->stock_quantity }}"
                                            data-unit="{{ $product->unit }}"
                                            data-latitude="{{ $product->latitude }}"
                                            data-longitude="{{ $product->longitude }}"
                                            data-contact-person="{{ $product->contact_person }}"
                                            data-contact-phone="{{ $product->contact_phone }}"
                                            data-contact-email="{{ $product->contact_email }}"
                                            data-image="{{ $product->image_url ?? '' }}">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <button class="btn btn-sm btn-outline-danger"
                                            onclick="openArchiveModal('product', '{{ $product->id }}', '{{ addslashes($product->name) }}')">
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

            {{-- Archived Section --}}
            <div id="archivedSection" style="display:none;">
                <div class="card-body pb-0 pt-3">
                    <ul class="nav nav-pills mb-3">
                        <li class="nav-item">
                            <button class="nav-link active" id="archivedServicesTab" onclick="switchArchivedTab('services')">
                                <i class="bi bi-wrench me-1"></i>Services
                                <span class="badge bg-secondary ms-1">{{ $archivedServices->count() }}</span>
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="archivedProductsTab" onclick="switchArchivedTab('products')">
                                <i class="bi bi-bag me-1"></i>Products
                                <span class="badge bg-secondary ms-1">{{ $archivedProducts->count() }}</span>
                            </button>
                        </li>
                    </ul>
                </div>

                {{-- Archived Services --}}
                <div id="archivedServicesSection">
                    @if($archivedServices->isEmpty())
                        <div class="text-center text-muted py-5">
                            <i class="bi bi-archive display-1 mb-3"></i>
                            <p>No archived services.</p>
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-4">Name</th>
                                        <th>Category</th>
                                        <th>Price Range</th>
                                        <th>Archived At</th>
                                        <th class="text-end pe-4">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($archivedServices as $service)
                                    <tr>
                                        <td class="ps-4 fw-semibold">{{ $service->name }}</td>
                                        <td>{{ $service->category->name ?? 'N/A' }}</td>
                                        <td>₱{{ number_format($service->price_min, 2) }} - ₱{{ number_format($service->price_max, 2) }}</td>
                                        <td class="text-muted small">{{ $service->updated_at->format('M d, Y') }}</td>
                                        <td class="text-end pe-4">
                                            <button class="btn btn-sm btn-outline-success"
                                                onclick="openRestoreModal('service', '{{ $service->id }}', '{{ addslashes($service->name) }}')">
                                                <i class="bi bi-arrow-counterclockwise"></i> Restore
                                            </button>
                                            <button class="btn btn-sm btn-outline-danger"
                                                onclick="openDeleteModal('service', '{{ $service->id }}', '{{ addslashes($service->name) }}')">
                                                <i class="bi bi-trash"></i> Delete
                                            </button>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                {{-- Archived Products --}}
                <div id="archivedProductsSection" style="display:none;">
                    @if($archivedProducts->isEmpty())
                        <div class="text-center text-muted py-5">
                            <i class="bi bi-archive display-1 mb-3"></i>
                            <p>No archived products.</p>
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-4">Name</th>
                                        <th>Category</th>
                                        <th>Price</th>
                                        <th>Archived At</th>
                                        <th class="text-end pe-4">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($archivedProducts as $product)
                                    <tr>
                                        <td class="ps-4 fw-semibold">{{ $product->name }}</td>
                                        <td>{{ $product->category->name ?? 'N/A' }}</td>
                                        <td>₱{{ number_format($product->price, 2) }}</td>
                                        <td class="text-muted small">{{ $product->updated_at->format('M d, Y') }}</td>
                                        <td class="text-end pe-4">
                                            <button class="btn btn-sm btn-outline-success"
                                                onclick="openRestoreModal('product', '{{ $product->id }}', '{{ addslashes($product->name) }}')">
                                                <i class="bi bi-arrow-counterclockwise"></i> Restore
                                            </button>
                                            <button class="btn btn-sm btn-outline-danger"
                                                onclick="openDeleteModal('product', '{{ $product->id }}', '{{ addslashes($product->name) }}')">
                                                <i class="bi bi-trash"></i> Delete
                                            </button>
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
</div>

{{-- ADD LISTING MODAL --}}
<div class="modal fade" id="addListingModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-plus-circle me-2 text-primary"></i>Add New Listing
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="px-4 pt-3 pb-2 border-bottom">
                <div class="btn-group w-100" role="group">
                    <input type="radio" class="btn-check" name="listingType" id="typeService" autocomplete="off" checked>
                    <label class="btn btn-outline-primary" for="typeService">
                        <i class="bi bi-wrench me-1"></i> Service
                    </label>
                    <input type="radio" class="btn-check" name="listingType" id="typeProduct" autocomplete="off">
                    <label class="btn btn-outline-success" for="typeProduct">
                        <i class="bi bi-bag me-1"></i> Product
                    </label>
                </div>
            </div>

            {{-- SERVICE FORM --}}
            <form id="addServiceForm" method="POST" action="{{ route('barangay.services.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-body" style="overflow-y:auto; max-height:65vh;">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Image <span class="text-muted small">(Optional)</span></label>
                        <div class="border rounded p-3 text-center" id="addServiceDropZone" style="cursor:pointer;border-style:dashed!important;">
                            <input type="file" name="image" id="addServiceImage" class="d-none" accept="image/jpeg,image/jpg,image/png">
                            <div id="addServicePlaceholder">
                                <i class="bi bi-cloud-upload fs-2 text-muted"></i>
                                <p class="mb-0 small text-muted">Click to upload (JPG/PNG, max 2MB)</p>
                            </div>
                            <div id="addServicePreview" class="d-none">
                                <img id="addServicePreviewImg" src="" class="img-fluid rounded" style="max-height:160px;">
                                <button type="button" class="btn btn-sm btn-danger mt-2 d-block mx-auto" onclick="clearPreview('addService')">
                                    <i class="bi bi-trash"></i> Remove
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Description</label>
                        <textarea name="description" class="form-control" rows="3"></textarea>
                    </div>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-semibold mb-0">Category <span class="text-danger">*</span></label>
                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="openAddCategoryModal('service')">
                                <i class="bi bi-plus-circle me-1"></i>Add New
                            </button>
                        </div>
                        <select name="category_id" id="addServiceCategory" class="form-select" required>
                            <option value="">-- Select Service Category --</option>
                            @foreach($serviceCategories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Min Price (₱)</label>
                            <input type="number" name="price_min" class="form-control" min="0" step="0.01">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Max Price (₱)</label>
                            <input type="number" name="price_max" class="form-control" min="0" step="0.01">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Latitude <span class="text-muted small">(Optional)</span></label>
                            <input type="number" step="any" name="latitude" class="form-control" placeholder="e.g. 8.5333">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Longitude <span class="text-muted small">(Optional)</span></label>
                            <input type="number" step="any" name="longitude" class="form-control" placeholder="e.g. 124.5667">
                        </div>
                    </div>
                    <small class="text-muted d-block mb-3"><i class="bi bi-info-circle me-1"></i>GPS coordinates allow tourists to find this on the map.</small>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Contact Person</label>
                            <input type="text" name="contact_person" class="form-control">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Contact Phone</label>
                            <input type="text" name="contact_phone" class="form-control">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Contact Email</label>
                            <input type="email" name="contact_email" class="form-control">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save Service</button>
                </div>
            </form>

            {{-- PRODUCT FORM --}}
            <form id="addProductForm" method="POST" action="{{ route('barangay.products.store') }}" enctype="multipart/form-data" style="display:none;">
                @csrf
                <div class="modal-body" style="overflow-y:auto; max-height:65vh;">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Image <span class="text-muted small">(Optional)</span></label>
                        <div class="border rounded p-3 text-center" id="addProductDropZone" style="cursor:pointer;border-style:dashed!important;">
                            <input type="file" name="image" id="addProductImage" class="d-none" accept="image/jpeg,image/jpg,image/png">
                            <div id="addProductPlaceholder">
                                <i class="bi bi-cloud-upload fs-2 text-muted"></i>
                                <p class="mb-0 small text-muted">Click to upload (JPG/PNG, max 2MB)</p>
                            </div>
                            <div id="addProductPreview" class="d-none">
                                <img id="addProductPreviewImg" src="" class="img-fluid rounded" style="max-height:160px;">
                                <button type="button" class="btn btn-sm btn-danger mt-2 d-block mx-auto" onclick="clearPreview('addProduct')">
                                    <i class="bi bi-trash"></i> Remove
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Description</label>
                        <textarea name="description" class="form-control" rows="3"></textarea>
                    </div>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-semibold mb-0">Category <span class="text-danger">*</span></label>
                            <button type="button" class="btn btn-sm btn-outline-success" onclick="openAddCategoryModal('product')">
                                <i class="bi bi-plus-circle me-1"></i>Add New
                            </button>
                        </div>
                        <select name="category_id" id="addProductCategory" class="form-select" required>
                            <option value="">-- Select Product Category --</option>
                            @foreach($productCategories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Price (₱) <span class="text-danger">*</span></label>
                            <input type="number" name="price" class="form-control" min="0" step="0.01" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Stock Quantity</label>
                            <input type="number" name="stock_quantity" class="form-control" min="0" value="0">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Unit</label>
                            <input type="text" name="unit" class="form-control" placeholder="e.g., kg, piece">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Latitude <span class="text-muted small">(Optional)</span></label>
                            <input type="number" step="any" name="latitude" class="form-control" placeholder="e.g. 8.5333">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Longitude <span class="text-muted small">(Optional)</span></label>
                            <input type="number" step="any" name="longitude" class="form-control" placeholder="e.g. 124.5667">
                        </div>
                    </div>
                    <small class="text-muted d-block mb-3"><i class="bi bi-info-circle me-1"></i>GPS coordinates allow tourists to find this on the map.</small>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Contact Person</label>
                            <input type="text" name="contact_person" class="form-control">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Contact Phone</label>
                            <input type="text" name="contact_phone" class="form-control">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Contact Email</label>
                            <input type="email" name="contact_email" class="form-control">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success"><i class="bi bi-save me-1"></i>Save Product</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- VIEW MODAL --}}
<div class="modal fade" id="viewListingModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold" id="viewModalTitle"><i class="bi bi-eye me-2 text-info"></i>Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div id="viewImageWrap" class="mb-4 d-none">
                    <img id="viewImage" src="" class="img-fluid rounded-3 w-100" style="max-height:260px;object-fit:cover;">
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="text-muted small fw-semibold" style="font-size:10px;">NAME</div>
                        <div class="fw-semibold" id="viewName"></div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small fw-semibold" style="font-size:10px;">CATEGORY</div>
                        <div id="viewCategory"></div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small fw-semibold" style="font-size:10px;">PRICE</div>
                        <div class="fw-semibold text-success" id="viewPrice"></div>
                    </div>
                    <div class="col-md-6" id="viewStockWrap">
                        <div class="text-muted small fw-semibold" style="font-size:10px;">STOCK / UNIT</div>
                        <div id="viewStock"></div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small fw-semibold" style="font-size:10px;">BARANGAY</div>
                        <div id="viewBarangay"></div>
                    </div>
                    <div class="col-md-6" id="viewGpsWrap">
                        <div class="text-muted small fw-semibold" style="font-size:10px;">GPS</div>
                        <div id="viewGps"></div>
                    </div>
                    <div class="col-12">
                        <div class="text-muted small fw-semibold" style="font-size:10px;">DESCRIPTION</div>
                        <div id="viewDescription" class="text-muted small" style="line-height:1.6;"></div>
                    </div>
                </div>
                <hr class="my-3">
                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="text-muted small fw-semibold" style="font-size:10px;">CONTACT PERSON</div>
                        <div id="viewContactPerson"></div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small fw-semibold" style="font-size:10px;">PHONE</div>
                        <div id="viewContactPhone"></div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small fw-semibold" style="font-size:10px;">EMAIL</div>
                        <div id="viewContactEmail"></div>
                    </div>
                </div>
                <div class="text-muted small mt-3"><i class="bi bi-calendar3 me-1"></i>Added: <span id="viewCreatedAt"></span></div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- EDIT SERVICE MODAL --}}
<div class="modal fade" id="editServiceModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil me-2"></i>Edit Service</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="editServiceForm" enctype="multipart/form-data">
                @csrf @method('PUT')
                <div class="modal-body" style="overflow-y:auto; max-height:65vh;">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Image</label>
                        <div id="editServiceCurrentImg" class="mb-2 d-none">
                            <img id="editServiceCurrentImgSrc" src="" style="height:100px;object-fit:cover;border-radius:8px;">
                            <p class="small text-muted mt-1">Current image — upload new to replace</p>
                        </div>
                        <input type="file" name="image" class="form-control" accept="image/jpeg,image/jpg,image/png">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="editServiceName" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Description</label>
                        <textarea name="description" id="editServiceDescription" class="form-control" rows="3"></textarea>
                    </div>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-semibold mb-0">Category <span class="text-danger">*</span></label>
                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="openAddCategoryModal('service', 'edit')">
                                <i class="bi bi-plus-circle me-1"></i>Add New
                            </button>
                        </div>
                        <select name="category_id" id="editServiceCategory" class="form-select" required>
                            <option value="">-- Select Category --</option>
                            @foreach($serviceCategories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Min Price (₱)</label>
                            <input type="number" name="price_min" id="editServicePriceMin" class="form-control" min="0" step="0.01">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Max Price (₱)</label>
                            <input type="number" name="price_max" id="editServicePriceMax" class="form-control" min="0" step="0.01">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Latitude</label>
                            <input type="number" step="any" name="latitude" id="editServiceLatitude" class="form-control" placeholder="e.g. 8.5333">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Longitude</label>
                            <input type="number" step="any" name="longitude" id="editServiceLongitude" class="form-control" placeholder="e.g. 124.5667">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Contact Person</label>
                            <input type="text" name="contact_person" id="editServiceContactPerson" class="form-control">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Contact Phone</label>
                            <input type="text" name="contact_phone" id="editServiceContactPhone" class="form-control">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Contact Email</label>
                            <input type="email" name="contact_email" id="editServiceContactEmail" class="form-control">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Update Service</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- EDIT PRODUCT MODAL --}}
<div class="modal fade" id="editProductModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil me-2"></i>Edit Product</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="editProductForm" enctype="multipart/form-data">
                @csrf @method('PUT')
                <div class="modal-body" style="overflow-y:auto; max-height:65vh;">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Image</label>
                        <div id="editProductCurrentImg" class="mb-2 d-none">
                            <img id="editProductCurrentImgSrc" src="" style="height:100px;object-fit:cover;border-radius:8px;">
                            <p class="small text-muted mt-1">Current image — upload new to replace</p>
                        </div>
                        <input type="file" name="image" class="form-control" accept="image/jpeg,image/jpg,image/png">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="editProductName" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Description</label>
                        <textarea name="description" id="editProductDescription" class="form-control" rows="3"></textarea>
                    </div>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-semibold mb-0">Category <span class="text-danger">*</span></label>
                            <button type="button" class="btn btn-sm btn-outline-success" onclick="openAddCategoryModal('product', 'edit')">
                                <i class="bi bi-plus-circle me-1"></i>Add New
                            </button>
                        </div>
                        <select name="category_id" id="editProductCategory" class="form-select" required>
                            <option value="">-- Select Category --</option>
                            @foreach($productCategories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Price (₱)</label>
                            <input type="number" name="price" id="editProductPrice" class="form-control" min="0" step="0.01">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Stock Quantity</label>
                            <input type="number" name="stock_quantity" id="editProductStock" class="form-control" min="0">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Unit</label>
                            <input type="text" name="unit" id="editProductUnit" class="form-control" placeholder="e.g., kg, piece">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Latitude</label>
                            <input type="number" step="any" name="latitude" id="editProductLatitude" class="form-control" placeholder="e.g. 8.5333">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Longitude</label>
                            <input type="number" step="any" name="longitude" id="editProductLongitude" class="form-control" placeholder="e.g. 124.5667">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Contact Person</label>
                            <input type="text" name="contact_person" id="editProductContactPerson" class="form-control">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Contact Phone</label>
                            <input type="text" name="contact_phone" id="editProductContactPhone" class="form-control">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Contact Email</label>
                            <input type="email" name="contact_email" id="editProductContactEmail" class="form-control">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Update Product</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ADD CATEGORY MODAL --}}
<div class="modal fade" id="addCategoryModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="addCategoryModalTitle">
                    <i class="bi bi-plus-circle me-2 text-primary"></i>Add New Category
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Category Name <span class="text-danger">*</span></label>
                    <input type="text" id="newCategoryName" class="form-control" placeholder="e.g., Wellness & Spa">
                    <div id="categoryError" class="text-danger small mt-1" style="display:none;"></div>
                </div>
                <input type="hidden" id="newCategoryType">
                <input type="hidden" id="newCategoryContext">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="saveNewCategory()">
                    <i class="bi bi-check-circle me-1"></i>Add & Use
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ARCHIVE CONFIRM MODAL --}}
<div class="modal fade" id="archiveConfirmModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-archive me-2 text-warning"></i>Archive Listing
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center py-4">
                <div class="mb-3">
                    <i class="bi bi-exclamation-circle text-warning" style="font-size:3rem;"></i>
                </div>
                <h6 class="fw-semibold mb-1">Are you sure you want to archive</h6>
                <p class="text-muted mb-0"><strong id="archiveItemName"></strong>?</p>
                <p class="text-muted small mt-2">You can restore it later from the Archived tab.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                <form id="archiveForm" method="POST" class="d-inline">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-warning px-4">
                        <i class="bi bi-archive me-1"></i>Yes, Archive
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- RESTORE CONFIRM MODAL --}}
<div class="modal fade" id="restoreConfirmModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-arrow-counterclockwise me-2 text-success"></i>Restore Listing
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center py-4">
                <div class="mb-3">
                    <i class="bi bi-check-circle text-success" style="font-size:3rem;"></i>
                </div>
                <h6 class="fw-semibold mb-1">Restore this listing?</h6>
                <p class="text-muted mb-0"><strong id="restoreItemName"></strong></p>
                <p class="text-muted small mt-2">It will be visible again in active listings.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                <form id="restoreForm" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-success px-4">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Yes, Restore
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- DELETE CONFIRM MODAL --}}
<div class="modal fade" id="deleteConfirmModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-trash me-2 text-danger"></i>Permanently Delete
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center py-4">
                <div class="mb-3">
                    <i class="bi bi-exclamation-triangle text-danger" style="font-size:3rem;"></i>
                </div>
                <h6 class="fw-semibold mb-1">This action cannot be undone!</h6>
                <p class="text-muted mb-0">Delete <strong id="deleteItemName"></strong> permanently?</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                <form id="deleteForm" method="POST" class="d-inline">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-danger px-4">
                        <i class="bi bi-trash me-1"></i>Yes, Delete
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
// ── Type toggle inside Add modal ──────────────────────────────
document.querySelectorAll('input[name="listingType"]').forEach(radio => {
    radio.addEventListener('change', function() {
        const isProduct = this.id === 'typeProduct';
        document.getElementById('addServiceForm').style.display = isProduct ? 'none' : 'block';
        document.getElementById('addProductForm').style.display = isProduct ? 'block' : 'none';
    });
});

document.getElementById('addListingModal').addEventListener('hidden.bs.modal', function() {
    document.getElementById('typeService').checked = true;
    document.getElementById('addServiceForm').style.display = 'block';
    document.getElementById('addProductForm').style.display = 'none';
    clearPreview('addService');
    clearPreview('addProduct');
});

// ── Image upload preview ──────────────────────────────────────
function setupImageUpload(prefix) {
    const dropZone    = document.getElementById(prefix + 'DropZone');
    const input       = document.getElementById(prefix + 'Image');
    const placeholder = document.getElementById(prefix + 'Placeholder');
    const preview     = document.getElementById(prefix + 'Preview');
    const previewImg  = document.getElementById(prefix + 'PreviewImg');
    if (!dropZone) return;
    dropZone.addEventListener('click', () => input.click());
    input.addEventListener('change', e => {
        if (e.target.files.length > 0) {
            const reader = new FileReader();
            reader.onload = ev => {
                previewImg.src = ev.target.result;
                placeholder.classList.add('d-none');
                preview.classList.remove('d-none');
            };
            reader.readAsDataURL(e.target.files[0]);
        }
    });
}

function clearPreview(prefix) {
    const input = document.getElementById(prefix + 'Image');
    if (input) input.value = '';
    document.getElementById(prefix + 'Placeholder')?.classList.remove('d-none');
    document.getElementById(prefix + 'Preview')?.classList.add('d-none');
}

setupImageUpload('addService');
setupImageUpload('addProduct');

// ── Tab switching ─────────────────────────────────────────────
function switchTab(tab) {
    ['services', 'products', 'archived'].forEach(t => {
        document.getElementById(t + 'Section').style.display = t === tab ? 'block' : 'none';
        document.getElementById(t + 'Tab').classList.toggle('active', t === tab);
        document.getElementById(t + 'Tab').classList.toggle('fw-semibold', t === tab);
    });
}

function switchArchivedTab(tab) {
    ['services', 'products'].forEach(t => {
        const key = 'archived' + t.charAt(0).toUpperCase() + t.slice(1);
        document.getElementById(key + 'Section').style.display = t === tab ? 'block' : 'none';
        document.getElementById(key + 'Tab').classList.toggle('active', t === tab);
    });
}

// ── View Listing ──────────────────────────────────────────────
function viewListing(type, data) {
    document.getElementById('viewModalTitle').innerHTML =
        `<i class="bi bi-eye me-2 text-info"></i>${type === 'service' ? 'Service' : 'Product'} Details`;

    const imgWrap = document.getElementById('viewImageWrap');
    if (data.image_url) {
        document.getElementById('viewImage').src = '{{ asset("storage") }}/' + data.image_url;
        imgWrap.classList.remove('d-none');
    } else {
        imgWrap.classList.add('d-none');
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

    const gpsWrap = document.getElementById('viewGpsWrap');
    if (data.latitude && data.longitude) {
        document.getElementById('viewGps').innerHTML =
            `<a href="https://maps.google.com/?q=${data.latitude},${data.longitude}" target="_blank" class="text-primary">
                <i class="bi bi-geo-alt me-1"></i>${data.latitude}, ${data.longitude}
            </a>`;
        gpsWrap.classList.remove('d-none');
    } else {
        gpsWrap.classList.add('d-none');
    }

    const stockWrap = document.getElementById('viewStockWrap');
    if (type === 'product') {
        stockWrap.classList.remove('d-none');
        document.getElementById('viewStock').textContent = (data.stock || '0') + (data.unit ? ' ' + data.unit : '');
    } else {
        stockWrap.classList.add('d-none');
    }

    new bootstrap.Modal(document.getElementById('viewListingModal')).show();
}

// ── Archive Modal ─────────────────────────────────────────────
function openArchiveModal(type, id, name) {
    document.getElementById('archiveItemName').textContent = name;
    document.getElementById('archiveForm').action =
        type === 'service' ? `/barangay/services/${id}` : `/barangay/products/${id}`;
    new bootstrap.Modal(document.getElementById('archiveConfirmModal')).show();
}

// ── Restore Modal ─────────────────────────────────────────────
function openRestoreModal(type, id, name) {
    document.getElementById('restoreItemName').textContent = name;
    document.getElementById('restoreForm').action =
        type === 'service' ? `/barangay/services/${id}/restore` : `/barangay/products/${id}/restore`;
    new bootstrap.Modal(document.getElementById('restoreConfirmModal')).show();
}

// ── Delete Modal ──────────────────────────────────────────────
function openDeleteModal(type, id, name) {
    document.getElementById('deleteItemName').textContent = name;
    document.getElementById('deleteForm').action =
        type === 'service' ? `/barangay/services/${id}/force-delete` : `/barangay/products/${id}/force-delete`;
    new bootstrap.Modal(document.getElementById('deleteConfirmModal')).show();
}

// ── Add New Category ──────────────────────────────────────────
function openAddCategoryModal(type, context = 'add') {
    document.getElementById('newCategoryName').value = '';
    document.getElementById('categoryError').style.display = 'none';
    document.getElementById('newCategoryType').value    = type;
    document.getElementById('newCategoryContext').value = context;
    document.getElementById('addCategoryModalTitle').innerHTML =
        `<i class="bi bi-plus-circle me-2 text-primary"></i>Add New ${type === 'service' ? 'Service' : 'Product'} Category`;
    new bootstrap.Modal(document.getElementById('addCategoryModal')).show();
}

function saveNewCategory() {
    const name    = document.getElementById('newCategoryName').value.trim();
    const type    = document.getElementById('newCategoryType').value;
    const context = document.getElementById('newCategoryContext').value;
    const errDiv  = document.getElementById('categoryError');

    if (!name) { errDiv.textContent = 'Please enter a category name.'; errDiv.style.display = 'block'; return; }

    fetch('{{ route("barangay.categories.store") }}', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        body: JSON.stringify({ name, type })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const cat = data.category;
            if (type === 'service') {
                document.getElementById('addServiceCategory').add(new Option(cat.name, cat.id));
                document.getElementById('editServiceCategory').add(new Option(cat.name, cat.id));
                if (context === 'add') document.getElementById('addServiceCategory').value = cat.id;
                else document.getElementById('editServiceCategory').value = cat.id;
            } else {
                document.getElementById('addProductCategory').add(new Option(cat.name, cat.id));
                document.getElementById('editProductCategory').add(new Option(cat.name, cat.id));
                if (context === 'add') document.getElementById('addProductCategory').value = cat.id;
                else document.getElementById('editProductCategory').value = cat.id;
            }
            bootstrap.Modal.getInstance(document.getElementById('addCategoryModal')).hide();
        } else {
            errDiv.textContent = data.message || 'Failed to save category.';
            errDiv.style.display = 'block';
        }
    })
    .catch(e => { errDiv.textContent = 'Error: ' + e.message; errDiv.style.display = 'block'; });
}

// ── Edit Service Modal ────────────────────────────────────────
document.getElementById('editServiceModal').addEventListener('show.bs.modal', function(e) {
    const btn = e.relatedTarget;
    document.getElementById('editServiceForm').action         = `/barangay/services/${btn.dataset.id}`;
    document.getElementById('editServiceName').value          = btn.dataset.name;
    document.getElementById('editServiceDescription').value   = btn.dataset.description;
    document.getElementById('editServiceCategory').value      = btn.dataset.category;
    document.getElementById('editServicePriceMin').value      = btn.dataset.priceMin;
    document.getElementById('editServicePriceMax').value      = btn.dataset.priceMax;
    document.getElementById('editServiceLatitude').value      = btn.dataset.latitude || '';
    document.getElementById('editServiceLongitude').value     = btn.dataset.longitude || '';
    document.getElementById('editServiceContactPerson').value = btn.dataset.contactPerson;
    document.getElementById('editServiceContactPhone').value  = btn.dataset.contactPhone;
    document.getElementById('editServiceContactEmail').value  = btn.dataset.contactEmail;

    const imgWrap = document.getElementById('editServiceCurrentImg');
    if (btn.dataset.image) {
        document.getElementById('editServiceCurrentImgSrc').src = '{{ asset("storage") }}/' + btn.dataset.image;
        imgWrap.classList.remove('d-none');
    } else { imgWrap.classList.add('d-none'); }
});

// ── Edit Product Modal ────────────────────────────────────────
document.getElementById('editProductModal').addEventListener('show.bs.modal', function(e) {
    const btn = e.relatedTarget;
    document.getElementById('editProductForm').action         = `/barangay/products/${btn.dataset.id}`;
    document.getElementById('editProductName').value          = btn.dataset.name;
    document.getElementById('editProductDescription').value   = btn.dataset.description;
    document.getElementById('editProductCategory').value      = btn.dataset.category;
    document.getElementById('editProductPrice').value         = btn.dataset.price;
    document.getElementById('editProductStock').value         = btn.dataset.stock;
    document.getElementById('editProductUnit').value          = btn.dataset.unit || '';
    document.getElementById('editProductLatitude').value      = btn.dataset.latitude || '';
    document.getElementById('editProductLongitude').value     = btn.dataset.longitude || '';
    document.getElementById('editProductContactPerson').value = btn.dataset.contactPerson;
    document.getElementById('editProductContactPhone').value  = btn.dataset.contactPhone;
    document.getElementById('editProductContactEmail').value  = btn.dataset.contactEmail;

    const imgWrap = document.getElementById('editProductCurrentImg');
    if (btn.dataset.image) {
        document.getElementById('editProductCurrentImgSrc').src = '{{ asset("storage") }}/' + btn.dataset.image;
        imgWrap.classList.remove('d-none');
    } else { imgWrap.classList.add('d-none'); }
});
</script>

<style>
.stat-card {
    transition: transform 0.2s;
    background: white;
    border-radius: 12px;
    padding: 1.5rem 1rem;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}
.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 6px rgba(0,0,0,0.1);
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
.main-content {
    padding: 24px;
    height: 100vh;
    overflow-y: auto;
}
</style>
@endsection