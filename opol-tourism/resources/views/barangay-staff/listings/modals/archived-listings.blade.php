<div class="modal fade" id="archivedModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-archive me-2 text-secondary"></i>Archived Listings
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body p-0">

                {{-- ── Inner tab bar ── --}}
                <div class="px-4 pt-3 pb-0 border-bottom">
                    <ul class="nav nav-tabs border-0 mb-0">
                        <li class="nav-item">
                            <button class="nav-link active fw-semibold" id="archivedServicesTab"
                                    onclick="switchArchivedTab('services')">
                                <i class="bi bi-wrench me-1"></i>Services
                                @if($archivedServiceCount > 0)
                                    <span class="badge bg-secondary ms-1">{{ $archivedServiceCount }}</span>
                                @endif
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="archivedProductsTab"
                                    onclick="switchArchivedTab('products')">
                                <i class="bi bi-bag me-1"></i>Products
                                @if($archivedProductCount > 0)
                                    <span class="badge bg-secondary ms-1">{{ $archivedProductCount }}</span>
                                @endif
                            </button>
                        </li>
                    </ul>
                </div>

                {{-- ════════ ARCHIVED SERVICES ════════ --}}
                <div id="archivedServicesSection">
                    @if($archivedServices->isEmpty())
                        <div class="text-center text-muted py-5">
                            <i class="bi bi-wrench display-4 mb-2 d-block opacity-25"></i>
                            <p class="mb-0">No archived services.</p>
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-4" style="width:64px;">Image</th>
                                        <th>Name</th>
                                        <th>Category</th>
                                        <th>Price Range</th>
                                        <th>Archived On</th>
                                        <th class="text-end pe-4">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($archivedServices as $service)
                                    <tr>
                                        <td class="ps-4">
                                            @if($service->image_url)
                                                <img src="{{ asset('storage/' . $service->image_url) }}" loading="lazy" decoding="async" width="44" height="44" alt=""
                                                     style="width:44px;height:44px;object-fit:cover;
                                                            border-radius:8px;opacity:.65;">
                                            @else
                                                <div style="width:44px;height:44px;background:#f0f0f0;
                                                            border-radius:8px;display:flex;
                                                            align-items:center;justify-content:center;">
                                                    <i class="bi bi-image text-muted"></i>
                                                </div>
                                            @endif
                                        </td>
                                        <td class="fw-semibold text-muted">{{ $service->name }}</td>
                                        <td class="text-muted">{{ $service->category->name ?? 'N/A' }}</td>
                                        <td class="text-muted">
                                            ₱{{ number_format($service->price_min,2) }} – ₱{{ number_format($service->price_max,2) }}
                                        </td>
                                        <td class="text-muted small">
                                            {{ $service->updated_at->format('M d, Y') }}
                                        </td>
                                        <td class="text-end pe-4">
                                            {{-- Restore --}}
                                            <form method="POST"
                                                  action="{{ route('barangay.services.restore', $service->id) }}"
                                                  class="d-inline">
                                                @csrf @method('PATCH')
                                                <button type="submit"
                                                        class="btn btn-sm btn-outline-success">
                                                    <i class="bi bi-arrow-counterclockwise me-1"></i>Restore
                                                </button>
                                            </form>
                                            {{-- Delete permanently --}}
                                            <form method="POST"
                                                  action="{{ route('barangay.services.forceDelete', $service->id) }}"
                                                  class="d-inline"
                                                  data-confirm="Permanently delete &quot;{{ $service->name }}&quot;? This cannot be undone."
                                                  onsubmit="return confirm(this.dataset.confirm)">
                                                @csrf @method('DELETE')
                                                <button type="submit"
                                                        class="btn btn-sm btn-outline-danger">
                                                    <i class="bi bi-trash3"></i>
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

                {{-- ════════ ARCHIVED PRODUCTS ════════ --}}
                <div id="archivedProductsSection" style="display:none;">
                    @if($archivedProducts->isEmpty())
                        <div class="text-center text-muted py-5">
                            <i class="bi bi-bag display-4 mb-2 d-block opacity-25"></i>
                            <p class="mb-0">No archived products.</p>
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-4" style="width:64px;">Image</th>
                                        <th>Name</th>
                                        <th>Category</th>
                                        <th>Price</th>
                                        <th>Archived On</th>
                                        <th class="text-end pe-4">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($archivedProducts as $product)
                                    <tr>
                                        <td class="ps-4">
                                            @if($product->image_url)
                                                <img src="{{ asset('storage/' . $product->image_url) }}" loading="lazy" decoding="async" width="44" height="44" alt=""
                                                     style="width:44px;height:44px;object-fit:cover;
                                                            border-radius:8px;opacity:.65;">
                                            @else
                                                <div style="width:44px;height:44px;background:#f0f0f0;
                                                            border-radius:8px;display:flex;
                                                            align-items:center;justify-content:center;">
                                                    <i class="bi bi-image text-muted"></i>
                                                </div>
                                            @endif
                                        </td>
                                        <td class="fw-semibold text-muted">{{ $product->name }}</td>
                                        <td class="text-muted">{{ $product->category->name ?? 'N/A' }}</td>
                                        <td class="text-muted">₱{{ number_format($product->price,2) }}</td>
                                        <td class="text-muted small">
                                            {{ $product->updated_at->format('M d, Y') }}
                                        </td>
                                        <td class="text-end pe-4">
                                            {{-- Restore --}}
                                            <form method="POST"
                                                  action="{{ route('barangay.products.restore', $product->id) }}"
                                                  class="d-inline">
                                                @csrf @method('PATCH')
                                                <button type="submit"
                                                        class="btn btn-sm btn-outline-success">
                                                    <i class="bi bi-arrow-counterclockwise me-1"></i>Restore
                                                </button>
                                            </form>
                                            {{-- Delete permanently --}}
                                            <form method="POST"
                                                  action="{{ route('barangay.products.forceDelete', $product->id) }}"
                                                  class="d-inline"
                                                  data-confirm="Permanently delete &quot;{{ $product->name }}&quot;? This cannot be undone."
                                                  onsubmit="return confirm(this.dataset.confirm)">
                                                @csrf @method('DELETE')
                                                <button type="submit"
                                                        class="btn btn-sm btn-outline-danger">
                                                    <i class="bi bi-trash3"></i>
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

            </div>{{-- end modal-body --}}

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary"
                        data-bs-dismiss="modal">Close</button>
            </div>

        </div>
    </div>
</div>