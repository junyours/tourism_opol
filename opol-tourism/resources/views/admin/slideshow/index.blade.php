@extends('layouts.app')

@section('title', 'Slideshow Manager - Opol Tourism')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">
        <div class="container-fluid py-4">

            {{-- Header --}}
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h4 class="fw-bold mb-1">
                        <i class="bi bi-images me-2 text-primary"></i>Slideshow Manager
                    </h4>
                    <p class="text-muted mb-0 small">
                        Manage login page photos separately for web and mobile.
                    </p>
                </div>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addSlideModal">
                    <i class="bi bi-plus-lg me-1"></i> Add Photo
                </button>
            </div>

            {{-- Alerts --}}
            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="bi bi-check-circle me-2"></i>{{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="bi bi-exclamation-triangle me-2"></i>{{ $errors->first() }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            {{-- Info banner --}}
            <div class="alert alert-info d-flex align-items-center gap-2 mb-3" style="border-radius:12px">
                <i class="bi bi-info-circle-fill flex-shrink-0"></i>
                <span class="small">
                    <strong>Web</strong> and <strong>Mobile</strong> slideshows are separate — you can have different photos and order on each platform.
                    Drag rows to reorder. Toggle to show or hide a slide.
                </span>
            </div>

            {{-- Platform tabs --}}
            <ul class="nav nav-tabs mb-0" id="platformTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link {{ session('active_tab', 'web') === 'web' ? 'active' : '' }} d-flex align-items-center gap-2"
                            id="web-tab" data-bs-toggle="tab" data-bs-target="#webPanel"
                            type="button" role="tab">
                        <i class="bi bi-display"></i> Web
                        <span class="badge bg-secondary bg-opacity-25 text-secondary ms-1">
                            {{ count($webSlides) }}
                        </span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link {{ session('active_tab') === 'mobile' ? 'active' : '' }} d-flex align-items-center gap-2"
                            id="mobile-tab" data-bs-toggle="tab" data-bs-target="#mobilePanel"
                            type="button" role="tab">
                        <i class="bi bi-phone"></i> Mobile
                        <span class="badge bg-secondary bg-opacity-25 text-secondary ms-1">
                            {{ count($mobileSlides) }}
                        </span>
                    </button>
                </li>
            </ul>

            <div class="tab-content">

                {{-- ── WEB PANEL ── --}}
                <div class="tab-pane fade {{ session('active_tab', 'web') === 'web' ? 'show active' : '' }}"
                     id="webPanel" role="tabpanel">
                    <div class="card shadow-sm" style="border-radius:0 8px 8px 8px;border-top:none">
                        <div class="card-body p-0">
                            @include('admin.slideshow._table', ['slides' => $webSlides, 'platform' => 'web'])
                        </div>
                    </div>
                </div>

                {{-- ── MOBILE PANEL ── --}}
                <div class="tab-pane fade {{ session('active_tab') === 'mobile' ? 'show active' : '' }}"
                     id="mobilePanel" role="tabpanel">
                    <div class="card shadow-sm" style="border-radius:0 8px 8px 8px;border-top:none">
                        <div class="card-body p-0">
                            @include('admin.slideshow._table', ['slides' => $mobileSlides, 'platform' => 'mobile'])
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

{{-- ── Add Slide Modal ── --}}
<div class="modal fade" id="addSlideModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:16px">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-plus-circle me-2 text-primary"></i>Add new slide
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="{{ route('admin.slideshow.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-body pt-3">

                    {{-- Platform picker --}}
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Platform <span class="text-danger">*</span></label>
                        <div class="d-flex gap-2">
                            <div class="form-check flex-fill border rounded-3 p-3 platform-opt" style="cursor:pointer">
                                <input class="form-check-input" type="radio" name="platform" value="web" id="platWeb" checked>
                                <label class="form-check-label w-100" for="platWeb" style="cursor:pointer">
                                    <i class="bi bi-display me-1"></i> <strong>Web</strong>
                                    <div class="small text-muted">Login page slideshow</div>
                                </label>
                            </div>
                            <div class="form-check flex-fill border rounded-3 p-3 platform-opt" style="cursor:pointer">
                                <input class="form-check-input" type="radio" name="platform" value="mobile" id="platMobile">
                                <label class="form-check-label w-100" for="platMobile" style="cursor:pointer">
                                    <i class="bi bi-phone me-1"></i> <strong>Mobile</strong>
                                    <div class="small text-muted">App login hero strip</div>
                                </label>
                            </div>
                        </div>
                    </div>

                    {{-- Image upload --}}
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Photo <span class="text-danger">*</span></label>
                        <div class="upload-zone text-center p-4"
                             style="border:2px dashed #dee2e6;border-radius:12px;cursor:pointer;transition:background .2s"
                             onclick="document.getElementById('imageInput').click()"
                             ondragover="event.preventDefault();this.style.background='#f8f9fa'"
                             ondragleave="this.style.background=''"
                             ondrop="handleDrop(event)">
                            <div id="uploadPreview">
                                <i class="bi bi-cloud-upload" style="font-size:2rem;color:#adb5bd"></i>
                                <p class="mb-1 mt-2 fw-semibold text-muted">Click or drag to upload</p>
                                <p class="small text-muted mb-0">JPG, PNG, WEBP · max 5MB</p>
                            </div>
                        </div>
                        <input type="file" id="imageInput" name="image"
                               accept="image/jpeg,image/png,image/webp"
                               class="d-none" onchange="previewImage(this)">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control" placeholder="e.g. Mangrove Forest" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Subtitle</label>
                        <input type="text" name="subtitle" class="form-control" placeholder="e.g. Lush coastal ecosystems">
                    </div>

                    <div class="mb-1">
                        <label class="form-label fw-semibold">Tag</label>
                        <div class="d-flex flex-wrap gap-2" id="tagButtons">
                            @foreach(['Nature','Beach','Festival','Culture','Food','Adventure','Heritage'] as $t)
                                <button type="button" class="btn btn-sm btn-outline-secondary tag-btn"
                                        data-tag="{{ $t }}" onclick="selectTag('{{ $t }}')">{{ $t }}</button>
                            @endforeach
                        </div>
                        <input type="hidden" name="tag" id="tagInput">
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                      <button type="submit" class="btn btn-primary px-4">
                       <i class="bi bi-cloud-upload me-1"></i> Save
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ── Edit Modal ── --}}
<div class="modal fade" id="editSlideModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:16px">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-pencil-square me-2 text-primary"></i>Edit slide
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="editForm">
                @csrf
                @method('PUT')
                <input type="hidden" name="platform" id="editPlatform">
                <div class="modal-body pt-3">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" id="editTitle" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Subtitle</label>
                        <input type="text" name="subtitle" id="editSubtitle" class="form-control">
                    </div>
                    <div class="mb-1">
                        <label class="form-label fw-semibold">Tag</label>
                        <div class="d-flex flex-wrap gap-2" id="editTagButtons">
                            @foreach(['Nature','Beach','Festival','Culture','Food','Adventure','Heritage'] as $t)
                                <button type="button" class="btn btn-sm btn-outline-secondary edit-tag-btn"
                                        data-tag="{{ $t }}" onclick="selectEditTag('{{ $t }}')">{{ $t }}</button>
                            @endforeach
                        </div>
                        <input type="hidden" name="tag" id="editTagInput">
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4">Save changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ── Delete Modal ── --}}
<div class="modal fade" id="deleteSlideModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content" style="border-radius:16px">
            <div class="modal-body text-center py-4">
                <i class="bi bi-trash3 text-danger" style="font-size:2rem"></i>
                <h5 class="fw-bold mt-3 mb-1">Delete slide?</h5>
                <p class="text-muted small mb-3">
                    "<span id="deleteSlideTitle"></span>" will be permanently removed.
                </p>
                <form method="POST" id="deleteForm">
                    @csrf
                    @method('DELETE')
                    <div class="d-flex gap-2 justify-content-center">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Yes, delete</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
['web', 'mobile'].forEach(platform => {
    const tbody = document.getElementById('sortable-' + platform);
    if (!tbody) return;
    Sortable.create(tbody, {
        handle: '.drag-handle',
        animation: 150,
        onEnd() {
            const ids = [...tbody.querySelectorAll('tr[data-id]')].map(r => r.dataset.id);
            fetch('{{ route('admin.slideshow.reorder') }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                body: JSON.stringify({ order: ids, platform })
            });
        }
    });
});

document.querySelectorAll('.toggle-active').forEach(toggle => {
    toggle.addEventListener('change', function () {
        fetch(`/admin/slideshow/${this.dataset.id}/toggle`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            body: JSON.stringify({ is_active: this.checked, platform: this.dataset.platform })
        });
    });
});

document.querySelectorAll('.edit-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        document.getElementById('editTitle').value    = this.dataset.title;
        document.getElementById('editSubtitle').value = this.dataset.subtitle;
        document.getElementById('editTagInput').value = this.dataset.tag;
        document.getElementById('editPlatform').value = this.dataset.platform;
        document.getElementById('editForm').action    = `/admin/slideshow/${this.dataset.id}`;
        document.querySelectorAll('.edit-tag-btn').forEach(b => {
            b.classList.toggle('btn-secondary', b.dataset.tag === this.dataset.tag);
            b.classList.toggle('btn-outline-secondary', b.dataset.tag !== this.dataset.tag);
        });
        new bootstrap.Modal(document.getElementById('editSlideModal')).show();
    });
});

document.querySelectorAll('.delete-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        document.getElementById('deleteSlideTitle').textContent = this.dataset.title;
        document.getElementById('deleteForm').action = `/admin/slideshow/${this.dataset.id}?platform=${this.dataset.platform}`;
        new bootstrap.Modal(document.getElementById('deleteSlideModal')).show();
    });
});

function previewImage(input) {
    if (!input.files[0]) return;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('uploadPreview').innerHTML =
            `<img src="${e.target.result}" style="max-height:120px;border-radius:8px;object-fit:cover">
             <p class="small text-muted mt-2 mb-0">${input.files[0].name}</p>`;
    };
    reader.readAsDataURL(input.files[0]);
}

function handleDrop(e) {
    e.preventDefault();
    e.currentTarget.style.background = '';
    const file = e.dataTransfer.files[0];
    if (file) {
        const dt = new DataTransfer(); dt.items.add(file);
        const inp = document.getElementById('imageInput');
        inp.files = dt.files; previewImage(inp);
    }
}

function selectTag(tag) {
    document.getElementById('tagInput').value = tag;
    document.querySelectorAll('.tag-btn').forEach(b => {
        b.classList.toggle('btn-secondary', b.dataset.tag === tag);
        b.classList.toggle('btn-outline-secondary', b.dataset.tag !== tag);
    });
}

function selectEditTag(tag) {
    document.getElementById('editTagInput').value = tag;
    document.querySelectorAll('.edit-tag-btn').forEach(b => {
        b.classList.toggle('btn-secondary', b.dataset.tag === tag);
        b.classList.toggle('btn-outline-secondary', b.dataset.tag !== tag);
    });
}

document.querySelectorAll('input[name="platform"]').forEach(r => {
    r.addEventListener('change', function () {
        document.querySelectorAll('.platform-opt').forEach(o => o.classList.remove('border-primary', 'bg-light'));
        this.closest('.platform-opt').classList.add('border-primary', 'bg-light');
    });
});
document.getElementById('platWeb')?.closest('.platform-opt').classList.add('border-primary', 'bg-light');
</script>
@endpush

@endsection