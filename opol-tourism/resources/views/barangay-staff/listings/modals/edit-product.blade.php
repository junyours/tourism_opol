<div class="modal fade" id="editProductModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-pencil me-2"></i>Edit Product
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="editProductForm" enctype="multipart/form-data">
                @csrf
                {{-- _method PUT is injected via fd.set() in epHandleSubmit --}}

                {{-- slot_map encodes the full ordered slot list so the server
                     can reconstruct image_url + images[] in the exact user-arranged order,
                     regardless of featured/gallery swaps. --}}
                <input type="hidden" id="_epSlotMap" name="slot_map" value="[]">

                <div class="modal-body" style="overflow-y:auto; max-height:70vh;">

                    {{-- ════════ IMAGE UPLOADER ════════ --}}
                    <div class="mb-3">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <label class="form-label fw-semibold mb-0">
                                Photos <span class="text-muted small fw-normal">(first = featured · drag to reorder)</span>
                            </label>
                            <span class="badge bg-light text-secondary border" id="epImgCount"
                                  style="font-size:11px;font-weight:500;">0 / 10</span>
                        </div>

                        {{-- EMPTY STATE --}}
                        <div id="epDropZone"
                             class="rounded-3 text-center py-4 px-3"
                             style="border:1.5px dashed #ced4da;cursor:pointer;
                                    transition:border-color .18s,background .18s;">
                            <div class="mx-auto mb-2 rounded-circle bg-light d-flex align-items-center justify-content-center"
                                 style="width:48px;height:48px;">
                                <i class="bi bi-cloud-arrow-up text-secondary" style="font-size:20px;"></i>
                            </div>
                            <p class="mb-1 fw-semibold" style="font-size:14px;">Click to browse or drag &amp; drop</p>
                            <small class="text-muted">JPG or PNG &middot; Up to 10 total &middot; Max 2 MB each</small>
                        </div>

                        {{-- HAS-IMAGES STATE --}}
                        <div id="epHasImages" style="display:none;">

                            {{-- FEATURED SLOT --}}
                            <div class="mb-1">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <span class="text-uppercase fw-semibold text-muted"
                                          style="font-size:10px;letter-spacing:.6px;">
                                        <i class="bi bi-star-fill me-1" style="color:#0d6efd;font-size:9px;"></i>Featured photo
                                    </span>
                                    <div class="d-flex gap-1">
                                        <button type="button" id="epFeatChangeBtn"
                                                class="btn btn-sm btn-light border"
                                                style="font-size:11px;padding:2px 8px;">
                                            <i class="bi bi-arrow-repeat me-1"></i>Change
                                        </button>
                                        <button type="button"
                                                class="btn btn-sm btn-light border text-danger"
                                                style="font-size:11px;padding:2px 8px;"
                                                onclick="epImgRemove(0)">
                                            <i class="bi bi-trash3 me-1"></i>Remove
                                        </button>
                                    </div>
                                </div>

                                <div id="epFeaturedBox"
                                     class="position-relative rounded-3 overflow-hidden"
                                     style="width:100%;height:200px;background:#f1f3f5;
                                            border:2px solid #0d6efd;">
                                    <div id="epFeatPH"
                                         class="d-flex flex-column align-items-center justify-content-center h-100 gap-2"
                                         style="color:#adb5bd;">
                                        <i class="bi bi-image" style="font-size:2rem;opacity:.5;"></i>
                                    </div>
                                    <img id="epFeatImg" src="" alt="Featured"
                                         style="width:100%;height:100%;object-fit:cover;display:none;
                                                pointer-events:none;position:absolute;top:0;left:0;">
                                    <span id="epFeatBadge"
                                          style="display:none;position:absolute;top:8px;left:8px;
                                                 background:rgba(13,110,253,.9);color:#fff;
                                                 font-size:10px;font-weight:600;letter-spacing:.5px;
                                                 text-transform:uppercase;padding:3px 10px;
                                                 border-radius:20px;z-index:2;">
                                        <i class="bi bi-star-fill me-1" style="font-size:8px;"></i>Featured
                                    </span>
                                    <span id="epFeatHint"
                                          style="display:none;position:absolute;bottom:8px;left:50%;
                                                 transform:translateX(-50%);background:rgba(0,0,0,.45);
                                                 color:#fff;font-size:10px;padding:2px 10px;
                                                 border-radius:20px;white-space:nowrap;z-index:2;">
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
                            <div id="epGalGrid"
                                 class="d-grid gap-2"
                                 style="grid-template-columns:repeat(auto-fill,minmax(100px,1fr));"></div>
                            <p class="text-center text-muted mt-2 mb-0" style="font-size:11px;">
                                <i class="bi bi-grip-horizontal me-1"></i>
                                Drag to reorder &middot; Click ★ to make featured
                            </p>
                        </div>
                    </div>
                    {{-- ════════ END IMAGE UPLOADER ════════ --}}

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="editProductName" class="form-control" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Description</label>
                        <textarea name="description" id="editProductDescription"
                                  class="form-control" rows="3"></textarea>
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-semibold mb-0">
                                Category <span class="text-danger">*</span>
                            </label>
                            <button type="button" class="btn btn-sm btn-outline-success"
                                    onclick="openAddCategoryModal('product', 'edit')">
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
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Price (₱) <span class="text-danger">*</span></label>
                            <input type="number" name="price" id="editProductPrice"
                                   class="form-control" min="0" step="0.01" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Unit</label>
                            <input type="text" name="unit" id="editProductUnit"
                                   class="form-control" placeholder="e.g., kg, piece">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Latitude</label>
                            <input type="number" step="any" name="latitude" id="editProductLatitude"
                                   class="form-control" placeholder="e.g. 8.5333">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Longitude</label>
                            <input type="number" step="any" name="longitude" id="editProductLongitude"
                                   class="form-control" placeholder="e.g. 124.5667">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Contact Person</label>
                            <input type="text" name="contact_person" id="editProductContactPerson"
                                   class="form-control">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Contact Phone</label>
                            <input type="text" name="contact_phone" id="editProductContactPhone"
                                   class="form-control">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-semibold">Contact Email</label>
                            <input type="email" name="contact_email" id="editProductContactEmail"
                                   class="form-control">
                        </div>
                    </div>

                </div>{{-- end modal-body --}}

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary"
                            data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="epSubmitBtn"
                            onclick="epHandleSubmit(this)">
                        <i class="bi bi-save me-1"></i>Update Product
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ════════ EDIT-PRODUCT MULTI-IMAGE UPLOADER JS ════════ --}}
<script>
(function () {
    const MAX     = 10;
    const STORAGE = '{{ asset("storage") }}/';

    let epSlots   = [];
    let epDragSrc = null;

    const dropZone   = document.getElementById('epDropZone');
    const hasImages  = document.getElementById('epHasImages');
    const featBox    = document.getElementById('epFeaturedBox');
    const featImg    = document.getElementById('epFeatImg');
    const featBadge  = document.getElementById('epFeatBadge');
    const featHint   = document.getElementById('epFeatHint');
    const featPH     = document.getElementById('epFeatPH');
    const featChgBtn = document.getElementById('epFeatChangeBtn');
    const galGrid    = document.getElementById('epGalGrid');
    const countPill  = document.getElementById('epImgCount');
    const slotMapEl  = document.getElementById('_epSlotMap');

    // ── Path helpers ──────────────────────────────────────────────────────────

    function toPreview(raw) {
        if (!raw) return '';
        if (raw.startsWith('http://') || raw.startsWith('https://')) return raw;
        if (raw.startsWith('/')) return raw;
        return STORAGE + raw.replace(/^storage\//, '');
    }

    function toRawPath(raw) {
        if (!raw) return '';
        try {
            const u = new URL(raw);
            return u.pathname.replace(/^\/storage\//, '').replace(/^\//, '');
        } catch (e) {
            return raw.replace(/^\/storage\//, '').replace(/^storage\//, '').replace(/^\//, '');
        }
    }

    // ── Load ──────────────────────────────────────────────────────────────────

    function epLoad(featuredRaw, galleryJson) {
        epSlots.forEach(function(s) {
            if (s.type === 'new' && s._url) URL.revokeObjectURL(s._url);
        });
        epSlots = [];

        if (featuredRaw) {
            const p = toRawPath(featuredRaw);
            epSlots.push({ type: 'existing', url: p, preview: toPreview(p) });
        }

        let gallery = [];
        try { gallery = JSON.parse(galleryJson || '[]'); } catch(e) {}
        (Array.isArray(gallery) ? gallery : []).forEach(function(path) {
            if (!path) return;
            const p = toRawPath(path);
            epSlots.push({ type: 'existing', url: p, preview: toPreview(p) });
        });

        render();
        sync();
    }
    window.epLoad = epLoad;

    // ── Add files ─────────────────────────────────────────────────────────────

    function openAddPicker() {
        const tmp    = document.createElement('input');
        tmp.type     = 'file';
        tmp.accept   = 'image/jpeg,image/jpg,image/png';
        tmp.multiple = true;
        tmp.onchange = function(e) { addFiles(Array.from(e.target.files)); };
        tmp.click();
    }

    // Shrink big phone photos in the browser first, THEN apply the 2 MB check
    // (window.shrinkImage lives in listings/index.blade.php).
    async function addFiles(files) {
        const shrink = window.shrinkImage || function(f) { return Promise.resolve(f); };
        const picked = files.filter(function(f) { return f.type.startsWith('image/'); })
                            .slice(0, MAX - epSlots.length);
        const done   = await Promise.all(picked.map(shrink));
        done.forEach(function(f) {
            if (epSlots.length >= MAX) return;
            if (f.size > 2 * 1024 * 1024) { alert(f.name + ' exceeds 2 MB.'); return; }
            const blobUrl = URL.createObjectURL(f);
            epSlots.push({ type: 'new', file: f, preview: blobUrl, _url: blobUrl });
        });
        render(); sync();
    }

    // ── Remove ────────────────────────────────────────────────────────────────

    window.epImgRemove = function(idx) {
        const s = epSlots[idx];
        if (s && s.type === 'new' && s._url) URL.revokeObjectURL(s._url);
        epSlots.splice(idx, 1);
        render(); sync();
    };

    // ── Swap to featured ──────────────────────────────────────────────────────

    function epSwapToFeatured(idx) {
        const item = epSlots.splice(idx, 1)[0];
        epSlots.unshift(item);
        render(); sync();
    }
    window.epGalMakeFeat = function(idx) { epSwapToFeatured(idx); };

    // ── Sync slot_map ─────────────────────────────────────────────────────────

    function sync() {
        let newFileCounter = 0;
        const map = epSlots.map(function(s) {
            if (s.type === 'existing') {
                return { kind: 'existing', path: s.url };
            } else {
                return { kind: 'new', fileIndex: newFileCounter++ };
            }
        });
        slotMapEl.value = JSON.stringify(map);
    }

    // ── Featured display ──────────────────────────────────────────────────────

    function showFeatured() {
        featImg.style.display   = 'block';
        featPH.style.display    = 'none';
        featBadge.style.display = 'inline-block';
        featHint.style.display  = 'block';
    }
    function hideFeatured() {
        featImg.style.display   = 'none';
        featPH.style.display    = '';
        featBadge.style.display = 'none';
        featHint.style.display  = 'none';
    }

    // ── Render ────────────────────────────────────────────────────────────────

    function render() {
        countPill.textContent = epSlots.length + ' / ' + MAX;

        if (epSlots.length === 0) {
            dropZone.style.display  = '';
            hasImages.style.display = 'none';
            featImg.src = '';
            featImg.removeAttribute('data-ep-src');
            hideFeatured();
            return;
        }

        dropZone.style.display  = 'none';
        hasImages.style.display = 'block';

        // Featured
        const feat       = epSlots[0];
        const newPreview = feat.preview;

        if (featImg.getAttribute('data-ep-src') !== newPreview) {
            featImg.setAttribute('data-ep-src', newPreview);
            hideFeatured();
            featImg.onload  = function() { showFeatured(); featImg.onload = featImg.onerror = null; };
            featImg.onerror = function() { hideFeatured(); featImg.onload = featImg.onerror = null; };
            featImg.src     = newPreview;
            if (featImg.complete && featImg.naturalWidth > 0) {
                showFeatured();
                featImg.onload = featImg.onerror = null;
            }
        } else if (featImg.complete && featImg.naturalWidth > 0) {
            showFeatured();
        }

        // Gallery grid
        galGrid.innerHTML = '';
        epSlots.slice(1).forEach(function(slot, i) {
            const ri  = i + 1;
            const div = document.createElement('div');
            div.className   = 'ep-gal-item';
            div.dataset.idx = ri;

            const img   = document.createElement('img');
            img.alt     = '';
            img.decoding = 'async';
            img.src     = slot.preview;
            img.onerror = function() { img.style.display = 'none'; div.style.background = '#e9ecef'; };

            const badge       = document.createElement('span');
            badge.className   = 'ep-gal-badge';
            badge.textContent = slot.type === 'existing' ? 'Saved' : 'New';

            const num         = document.createElement('span');
            num.className     = 'ep-gal-num';
            num.textContent   = ri + 1;

            const mkBtn     = document.createElement('button');
            mkBtn.className = 'ep-gal-make-feat';
            mkBtn.type      = 'button';
            mkBtn.innerHTML = '<i class="bi bi-star" style="font-size:9px;"></i>&nbsp;Featured';
            mkBtn.onclick   = function(e) { e.stopPropagation(); epGalMakeFeat(ri); };

            const rmBtn     = document.createElement('button');
            rmBtn.className = 'ep-gal-rm';
            rmBtn.type      = 'button';
            rmBtn.innerHTML = '<i class="bi bi-x"></i>';
            rmBtn.onclick   = function(e) { e.stopPropagation(); epImgRemove(ri); };

            div.appendChild(img);
            div.appendChild(badge);
            div.appendChild(num);
            div.appendChild(mkBtn);
            div.appendChild(rmBtn);
            epAttachDrag(div, ri);
            galGrid.appendChild(div);
        });

        // Add-photo tile
        if (epSlots.length < MAX) {
            const tile     = document.createElement('div');
            tile.className = 'ep-gal-add-tile';
            tile.innerHTML = '<i class="bi bi-plus-circle" style="font-size:18px;"></i>' +
                             '<span style="font-size:10px;">Add photo</span>';
            tile.onclick   = openAddPicker;
            galGrid.appendChild(tile);
        }
    }

    // ── Drag to reorder ───────────────────────────────────────────────────────

    function epAttachDrag(el, idx) {
        el.draggable = true;
        el.addEventListener('dragstart', function(e) {
            epDragSrc = idx;
            el.classList.add('ep-gal-dragging');
            e.dataTransfer.effectAllowed = 'move';
        });
        el.addEventListener('dragend', function() {
            el.classList.remove('ep-gal-dragging');
            document.querySelectorAll('.ep-gal-item').forEach(function(w) {
                w.classList.remove('ep-gal-drag-target');
            });
            epDragSrc = null;
        });
        el.addEventListener('dragover', function(e) {
            e.preventDefault();
            if (epDragSrc !== null && epDragSrc !== idx) el.classList.add('ep-gal-drag-target');
        });
        el.addEventListener('dragleave', function() { el.classList.remove('ep-gal-drag-target'); });
        el.addEventListener('drop', function(e) {
            e.preventDefault();
            el.classList.remove('ep-gal-drag-target');
            const dest = parseInt(el.dataset.idx);
            if (epDragSrc === null || epDragSrc === dest) return;
            const moved = epSlots.splice(epDragSrc, 1)[0];
            epSlots.splice(dest, 0, moved);
            epDragSrc = null;
            render(); sync();
        });
    }

    // ── Drag onto featured box ────────────────────────────────────────────────

    featBox.addEventListener('dragover', function(e) {
        e.preventDefault();
        if (epDragSrc !== null && epDragSrc !== 0) featBox.style.boxShadow = 'inset 0 0 0 3px #0d6efd';
    });
    featBox.addEventListener('dragleave', function() { featBox.style.boxShadow = ''; });
    featBox.addEventListener('drop', function(e) {
        e.preventDefault();
        featBox.style.boxShadow = '';
        if (epDragSrc !== null && epDragSrc !== 0) epSwapToFeatured(epDragSrc);
    });

    // ── Drop zone (empty state) ───────────────────────────────────────────────

    dropZone.addEventListener('click', openAddPicker);
    dropZone.addEventListener('dragover', function(e) {
        e.preventDefault();
        dropZone.style.borderColor = '#0d6efd';
        dropZone.style.background  = '#f0f5ff';
    });
    dropZone.addEventListener('dragleave', function() {
        dropZone.style.borderColor = '';
        dropZone.style.background  = '';
    });
    dropZone.addEventListener('drop', function(e) {
        e.preventDefault();
        dropZone.style.borderColor = '';
        dropZone.style.background  = '';
        addFiles(Array.from(e.dataTransfer.files));
    });

    // ── Change featured button ────────────────────────────────────────────────

    featChgBtn.addEventListener('click', function() {
        const tmp    = document.createElement('input');
        tmp.type     = 'file';
        tmp.accept   = 'image/jpeg,image/jpg,image/png';
        tmp.multiple = false;
        tmp.onchange = function(e) {
            const f = e.target.files[0];
            if (!f || !f.type.startsWith('image/')) return;
            (window.shrinkImage || function(x) { return Promise.resolve(x); })(f).then(function(f2) {
                if (f2.size > 2 * 1024 * 1024) { alert('Image is too large. Max 2 MB.'); return; }
                if (epSlots[0] && epSlots[0].type === 'new' && epSlots[0]._url) {
                    URL.revokeObjectURL(epSlots[0]._url);
                }
                const blobUrl = URL.createObjectURL(f2);
                epSlots[0] = { type: 'new', file: f2, preview: blobUrl, _url: blobUrl };
                render(); sync();
            });
        };
        tmp.click();
    });

    // ── Submit ────────────────────────────────────────────────────────────────

    window.epHandleSubmit = function(btn) {
        sync();
        btn.disabled  = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';

        const form = document.getElementById('editProductForm');
        const fd   = new FormData(form);

        fd.set('_method', 'PUT');
        fd.delete('image');
        fd.delete('gallery_images[]');

        let newFileCounter = 0;
        epSlots.forEach(function(s) {
            if (s.type === 'new') {
                fd.append('new_file_' + newFileCounter, s.file, s.file.name);
                newFileCounter++;
            }
        });

        fetch(form.action, {
            method:  'POST',
            body:    fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function(response) {
            if (response.redirected) {
                window.location.href = response.url;
            } else {
                window.location.reload();
            }
        })
        .catch(function(err) {
            console.error('Submit error:', err);
            btn.disabled  = false;
            btn.innerHTML = '<i class="bi bi-save me-1"></i>Update Product';
            alert('Something went wrong. Please try again.');
        });
    };

    // ── Reset on modal close ──────────────────────────────────────────────────

    document.getElementById('editProductModal').addEventListener('hidden.bs.modal', function() {
        epSlots.forEach(function(s) {
            if (s.type === 'new' && s._url) URL.revokeObjectURL(s._url);
        });
        epSlots         = [];
        slotMapEl.value = '[]';
        featImg.removeAttribute('data-ep-src');
        featImg.src     = '';
        render();

        const submitBtn = document.getElementById('epSubmitBtn');
        if (submitBtn) {
            submitBtn.disabled  = false;
            submitBtn.innerHTML = '<i class="bi bi-save me-1"></i>Update Product';
        }
    });

})();
</script>

<style>
#epDropZone:hover { border-color:#0d6efd !important; background:#f0f5ff; }

.ep-gal-item {
    position:relative; aspect-ratio:4/3; border-radius:8px; overflow:hidden;
    background:#f1f3f5; cursor:grab; border:.5px solid rgba(0,0,0,.1);
    transition:box-shadow .15s, transform .1s;
}
.ep-gal-item:hover              { box-shadow:0 0 0 2px #0d6efd; }
.ep-gal-item.ep-gal-dragging    { opacity:.4; transform:scale(.96); cursor:grabbing; }
.ep-gal-item.ep-gal-drag-target { box-shadow:inset 0 0 0 3px #0d6efd; }
.ep-gal-item img { width:100%; height:100%; object-fit:cover; display:block; pointer-events:none; }

.ep-gal-badge {
    position:absolute; bottom:4px; left:4px; background:rgba(0,0,0,.42); color:#fff;
    font-size:9px; padding:1px 5px; border-radius:10px; pointer-events:none;
}
.ep-gal-num {
    position:absolute; bottom:4px; right:4px; background:rgba(0,0,0,.42); color:#fff;
    font-size:9px; padding:1px 5px; border-radius:10px; pointer-events:none;
}
.ep-gal-make-feat {
    position:absolute; top:4px; left:4px;
    background:rgba(13,110,253,.85); color:#fff; border:none;
    font-size:9px; padding:2px 6px; border-radius:10px; cursor:pointer;
    display:none; align-items:center; gap:3px; transition:background .15s;
}
.ep-gal-item:hover .ep-gal-make-feat { display:flex; }
.ep-gal-make-feat:hover               { background:rgba(13,110,253,1); }

.ep-gal-rm {
    position:absolute; top:4px; right:4px; width:22px; height:22px;
    border-radius:50%; background:rgba(0,0,0,.48); color:#fff; border:none;
    font-size:12px; display:flex; align-items:center; justify-content:center;
    cursor:pointer; opacity:0; transition:opacity .15s, background .15s;
}
.ep-gal-item:hover .ep-gal-rm { opacity:1; }
.ep-gal-rm:hover                { background:rgba(210,38,38,.9); }

.ep-gal-add-tile {
    aspect-ratio:4/3; border-radius:8px; border:1.5px dashed rgba(0,0,0,.18);
    display:flex; flex-direction:column; align-items:center; justify-content:center;
    cursor:pointer; gap:4px; transition:border-color .15s, background .15s; color:#aaa;
}
.ep-gal-add-tile:hover { border-color:#0d6efd; background:#f0f5ff; color:#0d6efd; }
</style>