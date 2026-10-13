<div class="modal fade" id="addProductModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-plus-circle me-2 text-success"></i>Add New Product
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="addProductForm" method="POST" action="{{ route('barangay.products.store') }}"
                  enctype="multipart/form-data">
                @csrf

                {{-- Hidden file inputs — JS populates via DataTransfer --}}
                <input type="file" id="_apFeatInput" name="image"            class="d-none" accept="image/jpeg,image/jpg,image/png">
                <input type="file" id="_apGalInput"  name="gallery_images[]" class="d-none" accept="image/jpeg,image/jpg,image/png" multiple>

                <div class="modal-body" style="overflow-y:auto; max-height:65vh;">

                    {{-- ── IMAGE UPLOADER ── --}}
                    <div class="mb-3" id="apImgCard">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <label class="form-label fw-semibold mb-0">
                                Photos <span class="text-danger">*</span>
                            </label>
                            <span class="badge bg-light text-secondary border" id="apImgCount"
                                  style="font-size:11px;font-weight:500;">0 / 10</span>
                        </div>

                        {{-- EMPTY STATE --}}
                        <div id="apDropZone"
                             class="rounded-3 text-center py-4 px-3"
                             style="border:1.5px dashed #ced4da;cursor:pointer;transition:border-color .18s,background .18s;">
                            <div class="mx-auto mb-2 rounded-circle bg-light d-flex align-items-center justify-content-center"
                                 style="width:48px;height:48px;">
                                <i class="bi bi-cloud-arrow-up text-secondary" style="font-size:20px;"></i>
                            </div>
                            <p class="mb-1 fw-semibold" style="font-size:14px;">Click to browse or drag &amp; drop</p>
                            <small class="text-muted">JPG or PNG &middot; First photo becomes the featured image &middot; Up to 10 total</small>
                        </div>

                        {{-- HAS-IMAGES STATE --}}
                        <div id="apHasImages" style="display:none;">

                            {{-- FEATURED SLOT --}}
                            <div class="mb-1">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <span class="text-uppercase fw-semibold text-muted"
                                          style="font-size:10px;letter-spacing:.6px;">
                                        <i class="bi bi-star-fill me-1" style="color:#198754;font-size:9px;"></i>Featured photo
                                    </span>
                                    <div class="d-flex gap-1">
                                        <button type="button" id="apFeatChangeBtn"
                                                class="btn btn-sm btn-light border"
                                                style="font-size:11px;padding:2px 8px;">
                                            <i class="bi bi-arrow-repeat me-1"></i>Change
                                        </button>
                                        <button type="button"
                                                class="btn btn-sm btn-light border text-danger"
                                                style="font-size:11px;padding:2px 8px;"
                                                onclick="apImgRemove(0)">
                                            <i class="bi bi-trash3 me-1"></i>Remove
                                        </button>
                                    </div>
                                </div>

                                <div id="apFeaturedBox"
                                     class="position-relative rounded-3 overflow-hidden"
                                     style="width:100%;aspect-ratio:16/9;background:#f1f3f5;border:2px solid #198754;">
                                    <div id="apFeatPH"
                                         class="d-flex flex-column align-items-center justify-content-center h-100 gap-2"
                                         style="color:#adb5bd;">
                                        <i class="bi bi-image" style="font-size:2rem;opacity:.5;"></i>
                                    </div>
                                    <img id="apFeatImg" src="" alt="Featured"
                                         style="width:100%;height:100%;object-fit:cover;display:none;
                                                pointer-events:none;position:absolute;top:0;left:0;">
                                    <span id="apFeatBadge"
                                          style="display:none;position:absolute;top:8px;left:8px;
                                                 background:rgba(25,135,84,.9);color:#fff;
                                                 font-size:10px;font-weight:600;letter-spacing:.5px;text-transform:uppercase;
                                                 padding:3px 10px;border-radius:20px;z-index:2;">
                                        <i class="bi bi-star-fill me-1" style="font-size:8px;"></i>Featured
                                    </span>
                                    <span id="apFeatHint"
                                          style="display:none;position:absolute;bottom:8px;left:50%;transform:translateX(-50%);
                                                 background:rgba(0,0,0,.45);color:#fff;font-size:10px;
                                                 padding:2px 10px;border-radius:20px;white-space:nowrap;z-index:2;">
                                        <i class="bi bi-grip-horizontal me-1"></i>Drag gallery photo here to swap
                                    </span>
                                </div>
                            </div>

                            <hr class="my-3" style="border-color:rgba(0,0,0,.07);">

                            {{-- GALLERY --}}
                            <div class="d-flex align-items-center mb-2">
                                <span class="text-uppercase fw-semibold text-muted"
                                      style="font-size:10px;letter-spacing:.6px;">
                                    <i class="bi bi-grid me-1" style="font-size:9px;"></i>Gallery photos
                                </span>
                            </div>

                            <div id="apGalGrid"
                                 class="d-grid gap-2"
                                 style="grid-template-columns:repeat(auto-fill,minmax(100px,1fr));">
                            </div>

                            <p class="text-center text-muted mt-2 mb-0" style="font-size:11px;">
                                <i class="bi bi-grip-horizontal me-1"></i>
                                Drag to reorder &middot; Click a gallery photo to make it featured
                            </p>
                        </div>

                        <div id="apImgError" class="text-danger small mt-1" style="display:none;">
                            <i class="bi bi-exclamation-circle me-1"></i>Please upload at least one product photo.
                        </div>
                    </div>
                    {{-- ── END IMAGE UPLOADER ── --}}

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
                            <button type="button" class="btn btn-sm btn-outline-success"
                                    onclick="openAddCategoryModal('product', 'add')">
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
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Price (₱) <span class="text-danger">*</span></label>
                            <input type="number" name="price" class="form-control" min="0" step="0.01" required>
                        </div>
                        <div class="col-md-6 mb-3">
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
                    <small class="text-muted d-block mb-3">
                        <i class="bi bi-info-circle me-1"></i>GPS coordinates allow tourists to find this on the map.
                    </small>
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
                    <button type="button" class="btn btn-success" onclick="apHandleSubmit(this)">
                        <i class="bi bi-save me-1"></i>Save Product
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ════════ ADD-PRODUCT MULTI-IMAGE UPLOADER ════════ --}}
<script>
(function () {
    const MAX     = 10;
    let apFiles   = [];
    let apDragSrc = null;

    const dropZone  = document.getElementById('apDropZone');
    const hasImages = document.getElementById('apHasImages');
    const featBox   = document.getElementById('apFeaturedBox');
    const featImg   = document.getElementById('apFeatImg');
    const featBadge = document.getElementById('apFeatBadge');
    const featHint  = document.getElementById('apFeatHint');
    const featPH    = document.getElementById('apFeatPH');
    const featChgBtn= document.getElementById('apFeatChangeBtn');
    const galGrid   = document.getElementById('apGalGrid');
    const countPill = document.getElementById('apImgCount');
    const featInput = document.getElementById('_apFeatInput');
    const galInput  = document.getElementById('_apGalInput');
    const errDiv    = document.getElementById('apImgError');

    // ── pickers ───────────────────────────────────────────────
    function openAddPicker() {
        const tmp    = document.createElement('input');
        tmp.type     = 'file';
        tmp.accept   = 'image/jpeg,image/jpg,image/png';
        tmp.multiple = true;
        tmp.onchange = e => addFiles(Array.from(e.target.files));
        tmp.click();
    }

    // Phone photos are often > 2 MB (the server limit) — shrink big ones in the
    // browser first (window.shrinkImage lives in listings/index.blade.php).
    async function addFiles(newFiles) {
        const shrink = window.shrinkImage || (f => Promise.resolve(f));
        const picked = newFiles.filter(f => f.type.startsWith('image/')).slice(0, MAX - apFiles.length);
        const done   = await Promise.all(picked.map(shrink));
        done.slice(0, MAX - apFiles.length).forEach(f => apFiles.push(f));
        if (apFiles.length > 0) errDiv.style.display = 'none';
        render(); sync();
    }

    // ── remove / swap ─────────────────────────────────────────
    window.apImgRemove = function (idx) {
        if (apFiles[idx] && apFiles[idx]._url) {
            URL.revokeObjectURL(apFiles[idx]._url);
            apFiles[idx]._url = null;
        }
        apFiles.splice(idx, 1);
        render(); sync();
    };

    function apSwapToFeatured(idx) {
        const item = apFiles.splice(idx, 1)[0];
        apFiles.unshift(item);
        render(); sync();
    }
    window.apGalMakeFeat = function (idx) { apSwapToFeatured(idx); };

    // ── sync to hidden inputs ─────────────────────────────────
    function sync() {
        const fd = new DataTransfer();
        if (apFiles.length > 0) fd.items.add(apFiles[0]);
        featInput.files = fd.files;

        const gd = new DataTransfer();
        apFiles.slice(1).forEach(f => gd.items.add(f));
        galInput.files = gd.files;
    }

    function showFeatured() {
        featImg.style.display   = 'block';
        featPH.style.display    = 'none';
        featBadge.style.display = 'inline-block';
        featHint.style.display  = 'block';
    }

    // ── render ────────────────────────────────────────────────
    function render() {
        countPill.textContent = apFiles.length + ' / ' + MAX;

        if (apFiles.length === 0) {
            dropZone.style.display  = '';
            hasImages.style.display = 'none';
            featImg.src             = '';
            featImg.style.display   = 'none';
            featPH.style.display    = '';
            featBadge.style.display = 'none';
            featHint.style.display  = 'none';
            return;
        }

        dropZone.style.display  = 'none';
        hasImages.style.display = 'block';

        // featured
        if (!apFiles[0]._url) apFiles[0]._url = URL.createObjectURL(apFiles[0]);
        featImg.onload = featImg.onerror = null;
        featImg.onload  = function () { showFeatured(); featImg.onload = featImg.onerror = null; };
        featImg.onerror = function () { featPH.style.display = ''; featImg.style.display = 'none'; featImg.onload = featImg.onerror = null; };
        featImg.style.display = 'none';
        featPH.style.display  = '';
        featImg.src = apFiles[0]._url;
        if (featImg.complete && featImg.naturalWidth > 0) { showFeatured(); featImg.onload = featImg.onerror = null; }

        // gallery
        galGrid.innerHTML = '';
        apFiles.slice(1).forEach(function (f, i) {
            if (!f._url) f._url = URL.createObjectURL(f);
            const ri  = i + 1;
            const div = document.createElement('div');
            div.className   = 'ap-gal-item';
            div.dataset.idx = ri;
            div.innerHTML   = `
                <img src="${f._url}" alt="" decoding="async">
                <span class="ap-gal-badge">Gallery</span>
                <span class="ap-gal-num">${ri + 1}</span>
                <button class="ap-gal-make-feat" type="button"
                        onclick="event.stopPropagation();apGalMakeFeat(${ri})">
                    <i class="bi bi-star" style="font-size:9px;"></i>&nbsp;Featured
                </button>
                <button class="ap-gal-rm" type="button"
                        onclick="event.stopPropagation();apImgRemove(${ri})">
                    <i class="bi bi-x"></i>
                </button>`;
            apAttachDrag(div, ri);
            galGrid.appendChild(div);
        });

        // add tile
        if (apFiles.length < MAX) {
            const tile     = document.createElement('div');
            tile.className = 'ap-gal-add-tile';
            tile.innerHTML = `<i class="bi bi-plus-circle" style="font-size:18px;"></i><span style="font-size:10px;">Add photo</span>`;
            tile.onclick   = openAddPicker;
            galGrid.appendChild(tile);
        }
    }

    // ── drag-to-reorder ───────────────────────────────────────
    function apAttachDrag(el, idx) {
        el.draggable = true;
        el.addEventListener('dragstart', e => {
            apDragSrc = idx;
            el.classList.add('ap-gal-dragging');
            e.dataTransfer.effectAllowed = 'move';
        });
        el.addEventListener('dragend', () => {
            el.classList.remove('ap-gal-dragging');
            document.querySelectorAll('.ap-gal-item').forEach(w => w.classList.remove('ap-gal-drag-target'));
            apDragSrc = null;
        });
        el.addEventListener('dragover', e => {
            e.preventDefault();
            if (apDragSrc !== null && apDragSrc !== idx) el.classList.add('ap-gal-drag-target');
        });
        el.addEventListener('dragleave', () => el.classList.remove('ap-gal-drag-target'));
        el.addEventListener('drop', e => {
            e.preventDefault();
            el.classList.remove('ap-gal-drag-target');
            const dest = parseInt(el.dataset.idx);
            if (apDragSrc === null || apDragSrc === dest) return;
            const moved = apFiles.splice(apDragSrc, 1)[0];
            apFiles.splice(dest, 0, moved);
            apDragSrc = null;
            render(); sync();
        });
    }

    // ── featured box: drag gallery photo here to swap ─────────
    featBox.addEventListener('dragover', e => {
        e.preventDefault();
        if (apDragSrc !== null && apDragSrc !== 0)
            featBox.style.boxShadow = 'inset 0 0 0 3px #198754';
    });
    featBox.addEventListener('dragleave', () => featBox.style.boxShadow = '');
    featBox.addEventListener('drop', e => {
        e.preventDefault();
        featBox.style.boxShadow = '';
        if (apDragSrc !== null && apDragSrc !== 0) apSwapToFeatured(apDragSrc);
    });

    // ── drop zone events ──────────────────────────────────────
    dropZone.addEventListener('click', openAddPicker);
    dropZone.addEventListener('dragover', e => {
        e.preventDefault();
        dropZone.style.borderColor = '#198754';
        dropZone.style.background  = '#f0fff4';
    });
    dropZone.addEventListener('dragleave', () => {
        dropZone.style.borderColor = '';
        dropZone.style.background  = '';
    });
    dropZone.addEventListener('drop', e => {
        e.preventDefault();
        dropZone.style.borderColor = '';
        dropZone.style.background  = '';
        addFiles(Array.from(e.dataTransfer.files));
    });

    // ── change featured only ──────────────────────────────────
    featChgBtn.addEventListener('click', () => {
        const tmp    = document.createElement('input');
        tmp.type     = 'file';
        tmp.accept   = 'image/jpeg,image/jpg,image/png';
        tmp.multiple = false;
        tmp.onchange = e => {
            const f = e.target.files[0];
            if (!f || !f.type.startsWith('image/')) return;
            (window.shrinkImage || (x => Promise.resolve(x)))(f).then(f2 => {
                if (apFiles[0] && apFiles[0]._url) { URL.revokeObjectURL(apFiles[0]._url); apFiles[0]._url = null; }
                apFiles[0] = f2;
                render(); sync();
            });
        };
        tmp.click();
    });

    // ── submit guard ──────────────────────────────────────────
    window.apHandleSubmit = function (btn) {
        if (apFiles.length === 0) {
            errDiv.style.display = 'block';
            const card = document.getElementById('apImgCard');
            card.scrollIntoView({ behavior: 'smooth', block: 'center' });
            card.style.outline = '2px solid #dc3545';
            setTimeout(() => card.style.outline = '', 2500);
            return;
        }
        btn.disabled  = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';
        document.getElementById('addProductForm').submit();
    };

    // ── reset on close ────────────────────────────────────────
    document.getElementById('addProductModal').addEventListener('hidden.bs.modal', function () {
        apFiles.forEach(f => { if (f._url) URL.revokeObjectURL(f._url); });
        apFiles = [];
        render(); sync();
        errDiv.style.display = 'none';
        document.getElementById('addProductForm').reset();
    });
})();
</script>

<style>
#apDropZone:hover { border-color:#198754 !important; background:#f0fff4; }

.ap-gal-item {
    position:relative; aspect-ratio:4/3; border-radius:8px; overflow:hidden;
    background:#f1f3f5; cursor:grab; border:.5px solid rgba(0,0,0,.1);
    transition:box-shadow .15s,transform .1s;
}
.ap-gal-item:hover              { box-shadow:0 0 0 2px #198754; }
.ap-gal-item.ap-gal-dragging    { opacity:.4; transform:scale(.96); cursor:grabbing; }
.ap-gal-item.ap-gal-drag-target { box-shadow:inset 0 0 0 3px #198754; }
.ap-gal-item img { width:100%; height:100%; object-fit:cover; display:block; pointer-events:none; }

.ap-gal-badge {
    position:absolute; bottom:4px; left:4px; background:rgba(0,0,0,.42); color:#fff;
    font-size:9px; padding:1px 5px; border-radius:10px; pointer-events:none;
}
.ap-gal-num {
    position:absolute; bottom:4px; right:4px; background:rgba(0,0,0,.42); color:#fff;
    font-size:9px; padding:1px 5px; border-radius:10px; pointer-events:none;
}
.ap-gal-make-feat {
    position:absolute; top:4px; left:4px;
    background:rgba(25,135,84,.85); color:#fff; border:none;
    font-size:9px; padding:2px 6px; border-radius:10px; cursor:pointer;
    display:none; align-items:center; gap:3px; transition:background .15s;
}
.ap-gal-item:hover .ap-gal-make-feat { display:flex; }
.ap-gal-make-feat:hover               { background:rgba(25,135,84,1); }

.ap-gal-rm {
    position:absolute; top:4px; right:4px; width:22px; height:22px;
    border-radius:50%; background:rgba(0,0,0,.48); color:#fff; border:none;
    font-size:12px; display:flex; align-items:center; justify-content:center;
    cursor:pointer; opacity:0; transition:opacity .15s,background .15s;
}
.ap-gal-item:hover .ap-gal-rm { opacity:1; }
.ap-gal-rm:hover                { background:rgba(210,38,38,.9); }

.ap-gal-add-tile {
    aspect-ratio:4/3; border-radius:8px; border:1.5px dashed rgba(0,0,0,.18);
    display:flex; flex-direction:column; align-items:center; justify-content:center;
    cursor:pointer; gap:4px; transition:border-color .15s,background .15s; color:#aaa;
}
.ap-gal-add-tile:hover { border-color:#198754; background:#f0fff4; color:#198754; }
</style>