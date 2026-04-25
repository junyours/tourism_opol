@extends('layouts.app')

@section('title', 'Archived Listings - Opol Tourism')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div>
                <h2 class="fw-bold mb-0">Archived Listings</h2>
                <p class="text-muted mb-0">Restore or permanently delete archived services and products</p>
            </div>
            <a href="{{ route('barangay.listings.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-2"></i>Back to Listings
            </a>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        {{-- Toggle Tabs --}}
        <div class="card">
            <div class="card-body pb-0">
                <ul class="nav nav-tabs border-0 mb-3">
                    <li class="nav-item">
                        <button class="nav-link active fw-semibold" id="archivedServicesTab" onclick="switchArchivedTab('services')">
                            <i class="bi bi-wrench me-1"></i>Services
                            <span class="badge bg-secondary ms-1">{{ $services->count() }}</span>
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" id="archivedProductsTab" onclick="switchArchivedTab('products')">
                            <i class="bi bi-bag me-1"></i>Products
                            <span class="badge bg-secondary ms-1">{{ $products->count() }}</span>
                        </button>
                    </li>
                </ul>
            </div>

            {{-- Archived Services --}}
            <div id="archivedServicesSection">
                @if($services->isEmpty())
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
                                @foreach($services as $service)
                                <tr>
                                    <td class="ps-4 fw-semibold">{{ $service->name }}</td>
                                    <td>{{ $service->category->name ?? 'N/A' }}</td>
                                    <td>₱{{ number_format($service->price_min, 2) }} - ₱{{ number_format($service->price_max, 2) }}</td>
                                    <td class="text-muted small">{{ $service->updated_at->format('M d, Y') }}</td>
                                    <td class="text-end pe-4">
                                        <form method="POST" action="{{ route('barangay.services.restore', $service->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-success"
                                                onclick="return confirm('Restore this service?')">
                                                <i class="bi bi-arrow-counterclockwise"></i> Restore
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('barangay.services.forceDelete', $service->id) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                                onclick="return confirm('Permanently delete this service? This cannot be undone!')">
                                                <i class="bi bi-trash"></i> Delete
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

            {{-- Archived Products --}}
            <div id="archivedProductsSection" style="display:none;">
                @if($products->isEmpty())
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
                                @foreach($products as $product)
                                <tr>
                                    <td class="ps-4 fw-semibold">{{ $product->name }}</td>
                                    <td>{{ $product->category->name ?? 'N/A' }}</td>
                                    <td>₱{{ number_format($product->price, 2) }}</td>
                                    <td class="text-muted small">{{ $product->updated_at->format('M d, Y') }}</td>
                                    <td class="text-end pe-4">
                                        <form method="POST" action="{{ route('barangay.products.restore', $product->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-success"
                                                onclick="return confirm('Restore this product?')">
                                                <i class="bi bi-arrow-counterclockwise"></i> Restore
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('barangay.products.forceDelete', $product->id) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                                onclick="return confirm('Permanently delete this product? This cannot be undone!')">
                                                <i class="bi bi-trash"></i> Delete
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
        </div>
    </div>
</div>

<script>
function switchArchivedTab(tab) {
    const servicesSection = document.getElementById('archivedServicesSection');
    const productsSection = document.getElementById('archivedProductsSection');
    const servicesTab     = document.getElementById('archivedServicesTab');
    const productsTab     = document.getElementById('archivedProductsTab');

    if (tab === 'services') {
        servicesSection.style.display = 'block';
        productsSection.style.display = 'none';
        servicesTab.classList.add('active', 'fw-semibold');
        productsTab.classList.remove('active', 'fw-semibold');
    } else {
        servicesSection.style.display = 'none';
        productsSection.style.display = 'block';
        productsTab.classList.add('active', 'fw-semibold');
        servicesTab.classList.remove('active', 'fw-semibold');
    }
}
</script>
@endsection