{{--
    Shared form fields for Create and Edit Event pages.
    Expects (from the including view): $event (null on create), $mode ('create'|'edit')
--}}
<style>
    .type-opt-active { border-color: #0d9488 !important; background: rgba(13,148,136,.05); }
    .type-opt:has(input:checked) { border-color: #0d9488 !important; background: rgba(13,148,136,.05); }
    .type-opt-icon {
        width: 36px; height: 36px; border-radius: 10px; display: flex; align-items: center;
        justify-content: center; flex-shrink: 0; font-size: 1rem;
    }
</style>
@php
    $e = $event ?? null;
    $val = fn($field, $default = '') => old($field, $e?->{$field} ?? $default);
@endphp

<div class="card mb-3" style="border-radius:14px;border:1px solid #f0e4dc;">
    <div class="card-body p-4">
        <h6 class="fw-bold mb-3" style="color:#2d1f1c;">Basic Details</h6>

        <div class="mb-3">
            <label class="form-label small fw-semibold">Event/Activity Name <span style="color:#e85d4f">*</span></label>
            <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ $val('name') }}" required maxlength="255">
            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>


                <div class="mb-3">
                    <label class="form-label small fw-semibold">Type <span style="color:#e85d4f">*</span></label>
                    <div class="d-flex gap-2">
                        <label class="flex-fill border rounded-3 p-2 d-flex align-items-center gap-2 type-opt {{ $val('type', 'event') === 'event' ? 'type-opt-active' : '' }}" style="cursor:pointer;">
                            <input class="form-check-input m-0" type="radio" name="type" value="event" {{ $val('type', 'event') === 'event' ? 'checked' : '' }}>
                            <span class="type-opt-icon" style="background:rgba(232,93,79,.1);"><i class="bi bi-stars" style="color:#e85d4f;"></i></span>
                            <span class="fw-semibold small">Event</span>
                        </label>
                        <label class="flex-fill border rounded-3 p-2 d-flex align-items-center gap-2 type-opt {{ $val('type') === 'activity' ? 'type-opt-active' : '' }}" style="cursor:pointer;">
                            <input class="form-check-input m-0" type="radio" name="type" value="activity" {{ $val('type') === 'activity' ? 'checked' : '' }}>
                            <span class="type-opt-icon" style="background:rgba(13,148,136,.1);"><i class="bi bi-tree" style="color:#0d9488;"></i></span>
                            <span class="fw-semibold small">Activity</span>
                        </label>
                    </div>
                    @error('type') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Description</label>
                    <textarea name="description" class="form-control" rows="4">{{ $val('description') }}</textarea>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Start Date & Time <span style="color:#e85d4f">*</span></label>
                        <input type="datetime-local" name="start_date" class="form-control event-start-input @error('start_date') is-invalid @enderror"
                               value="{{ old('start_date', $e?->start_date?->format('Y-m-d\TH:i')) }}" required>
                        @error('start_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">End Date & Time <span style="color:#e85d4f">*</span></label>
                        <input type="datetime-local" name="end_date" class="form-control event-end-input @error('end_date') is-invalid @enderror"
                               value="{{ old('end_date', $e?->end_date?->format('Y-m-d\TH:i')) }}" required>
                        @error('end_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <div class="form-text event-date-warning text-danger d-none">End must be on or after the start date/time.</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3" style="border-radius:14px;border:1px solid #f0e4dc;">
            <div class="card-body p-4">
                <h6 class="fw-bold mb-3" style="color:#2d1f1c;">Location</h6>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Location <span class="text-muted">(shown on QR poster)</span></label>
                        <input type="text" name="location" class="form-control" value="{{ $val('location') }}" placeholder="e.g. Opol, Misamis Oriental" maxlength="255">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Venue</label>
                        <input type="text" name="venue" class="form-control" value="{{ $val('venue') }}" placeholder="e.g. Municipal Grandstand">
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3" style="border-radius:14px;border:1px solid #f0e4dc;">
            <div class="card-body p-4">
                <h6 class="fw-bold mb-3" style="color:#2d1f1c;">Contact</h6>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Contact Person</label>
                        <input type="text" name="contact_person" class="form-control" value="{{ $val('contact_person') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Contact Phone</label>
                        <input type="text" name="contact_phone" class="form-control" value="{{ $val('contact_phone') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Contact Email</label>
                        <input type="email" name="contact_email" class="form-control" value="{{ $val('contact_email') }}">
                    </div>
                </div>

                {{-- Status only matters once an event already exists — a
                     brand new one is always just "Upcoming" by default,
                     there's nothing to cancel yet. --}}
                @if($mode === 'edit')
                <div class="mt-3">
                    <label class="form-label small fw-semibold">Status</label>
                    <select name="status" class="form-select" style="max-width:320px;">
                        <option value="upcoming"  {{ $val('status', 'upcoming') === 'upcoming' ? 'selected' : '' }}>Normal (auto-computed by date)</option>
                        <option value="cancelled" {{ $val('status') === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                    </select>
                    <div class="form-text">"Normal" lets Upcoming/Ongoing/Past show automatically based on the dates above.</div>
                </div>
                @endif
            </div>
        </div>

        {{-- Photos — full width section, matching the Tourist
             Attractions layout (this card lives in the same wide column
             as everything else there, not squeezed into a narrow
             sidebar). First photo = featured/poster; the rest = gallery.
             At least one photo is required. Click, or drag-and-drop, any
             gallery photo onto the featured box to swap it in — the
             previous featured photo moves into the gallery. Gallery
             photos can also be dragged onto each other to reorder. --}}
        <div class="card mb-3 event-img-card" style="border-radius:14px;border:1px solid #f0e4dc;overflow:hidden;">
            <div class="d-flex align-items-center justify-content-between py-2 px-3" style="background:#fefcf8;border-bottom:1px solid #f0e4dc;">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-images text-muted" style="font-size:15px;"></i>
                    <span class="fw-semibold" style="font-size:14px;color:#2d1f1c;">Photos <span style="color:#e85d4f">*</span></span>
                </div>
                <span class="badge bg-light text-secondary border event-img-count" style="font-size:11px;font-weight:500;">0 / 8</span>
            </div>

            <div class="p-3">
                {{-- Empty state --}}
                <div class="event-img-dropzone rounded-3 text-center py-3 px-3" style="border:1.5px dashed #ced4da;cursor:pointer;transition:border-color .18s,background .18s;">
                    <div class="mx-auto mb-2 rounded-circle bg-light d-flex align-items-center justify-content-center" style="width:52px;height:52px;">
                        <i class="bi bi-cloud-arrow-up text-secondary" style="font-size:22px;"></i>
                    </div>
                    <p class="mb-1 fw-semibold" style="font-size:14px;">Click to browse or drag &amp; drop</p>
                    <small class="text-muted">JPG or PNG · First photo becomes the featured image · At least 1 required</small>
                </div>

                {{-- Has-images layout --}}
                <div class="event-img-has-images" style="display:none;">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <span class="text-uppercase fw-semibold text-muted d-block mb-2" style="font-size:9px;letter-spacing:.5px;">
                                <i class="bi bi-star-fill me-1" style="color:#0d9488;font-size:8px;"></i>Featured photo
                            </span>
                            <div class="event-img-featured-box position-relative rounded-3 overflow-hidden" style="width:100%;height:150px;background:#f1f3f5;border:2px solid #0d9488;cursor:pointer;">
                                <img class="event-img-featured-img" src="" alt="Featured" style="width:100%;height:100%;object-fit:cover;display:none;">
                            </div>
                            <div class="form-text">Click to replace, or click any gallery photo to swap it in.</div>
                        </div>
                        <div class="col-md-6">
                            <span class="text-uppercase fw-semibold text-muted d-block mb-2" style="font-size:9px;letter-spacing:.5px;">
                                <i class="bi bi-grid me-1" style="font-size:8px;"></i>Gallery
                            </span>
                            <div class="event-img-gallery-grid d-grid gap-2" style="grid-template-columns:repeat(auto-fill,minmax(64px,1fr));max-height:150px;overflow-y:auto;"></div>
                        </div>
                    </div>
                </div>

                <div class="event-img-required-warning text-danger small mt-2 d-none">Please add at least one photo.</div>
                @error('poster_image') <div class="text-danger small mt-2">{{ $message }}</div> @enderror
                @error('gallery_images.*') <div class="text-danger small mt-2">{{ $message }}</div> @enderror

                {{-- Hidden real inputs the browser actually submits — the
                     visible UI above is just a client-side staging area
                     that gets synced into these right before submit. --}}
                <input type="file" name="poster_image" class="d-none event-img-poster-input" accept="image/jpeg,image/png,image/jpg">
                <input type="file" name="gallery_images[]" class="d-none event-img-gallery-input" accept="image/jpeg,image/png,image/jpg" multiple>
                <div class="event-img-remove-inputs"></div>
            </div>
        </div>

{{-- Submit spans the full width, bottom of the form — not tucked into
     the side column anymore. --}}
<div class="mt-2">
    <button type="submit" class="btn btn-primary w-100 py-2">
        <i class="bi bi-check-lg me-1"></i> {{ $mode === 'edit' ? 'Save Changes' : 'Create Event & Generate QR' }}
    </button>
</div>

<script>
// Scoped to THIS specific form instance via document.currentScript —
// this partial is included multiple times per page (Add modal + one
// Edit modal per row), so a plain document.querySelector would only
// ever wire up the first occurrence found in the whole page instead of
// each modal's own fields.
(function () {
    const formEl = document.currentScript.closest('form');
    if (!formEl) return;

    const startInput = formEl.querySelector('.event-start-input');
    const endInput    = formEl.querySelector('.event-end-input');
    const warning     = formEl.querySelector('.event-date-warning');

    function syncEndMin() {
        if (!startInput.value) return;
        endInput.min = startInput.value;
        if (endInput.value && endInput.value < startInput.value) {
            endInput.value = startInput.value;
        }
        warning.classList.add('d-none');
    }

    function validateOnSubmit(e) {
        if (startInput.value && endInput.value && endInput.value < startInput.value) {
            e.preventDefault();
            warning.classList.remove('d-none');
            endInput.focus();
        }
    }

    startInput.addEventListener('change', syncEndMin);
    endInput.addEventListener('change', syncEndMin);
    formEl.addEventListener('submit', validateOnSubmit);
    syncEndMin(); // apply immediately for pre-filled Edit values
})();
</script>

<script>
// Unified Photos manager — same drop-zone/featured/gallery-grid pattern
// as the Tourist Attractions form, adapted for this simpler one-shot
// submit context (no partial saves, so unlike Attractions' version
// there's no "save first before promoting" case to handle — the whole
// form, new and existing photos alike, always goes out together in one
// POST/PUT). Scoped via document.currentScript.closest('form') for the
// same reason as the date script above: this partial renders once per
// modal on the page.
</script>
@php
    // Precomputed here (plain PHP, not inline inside @json()) because
    // Blade's @directive(...) argument parser does simple bracket-
    // matching, not real PHP parsing — a ternary + closures + nested
    // array literals all inside one @json() call breaks it ("Unclosed
    // '[' does not match ')'"). Keeping the logic in a @php block and
    // only @json()-ing a plain variable sidesteps that entirely.
    //
    // Each existing item also carries its raw storage PATH (not just
    // the display URL) — needed so the swap-to-featured feature can
    // tell the backend exactly which already-uploaded file moved into
    // the featured slot, without re-uploading it. $e->poster_url /
    // $e->images have already been mutated into full URLs by the
    // controller by the time this partial runs, so the raw path is
    // recovered by stripping the storage URL prefix back off.
    $eventStorageBase = rtrim(asset('storage'), '/') . '/';
    $toRawPath = fn($url) => str_starts_with($url ?? '', $eventStorageBase)
        ? substr($url, strlen($eventStorageBase))
        : $url;

    $eventImgSeedItems = [];
    if ($mode === 'edit') {
        if (!empty($e?->poster_url)) {
            $eventImgSeedItems[] = ['type' => 'existing', 'src' => $e->poster_url, 'path' => $toRawPath($e->poster_url)];
        }
        foreach (($e?->images ?? []) as $i => $img) {
            $eventImgSeedItems[] = ['type' => 'existing', 'src' => $img, 'path' => $toRawPath($img), 'origIndex' => $i];
        }
    }
@endphp
<script>
(function () {
    'use strict';
    const MAX = 8;

    const formEl = document.currentScript.closest('form');
    if (!formEl) return;

    const dropZone   = formEl.querySelector('.event-img-dropzone');
    const hasImages  = formEl.querySelector('.event-img-has-images');
    const featBox    = formEl.querySelector('.event-img-featured-box');
    const featImgEl  = formEl.querySelector('.event-img-featured-img');
    const galGrid    = formEl.querySelector('.event-img-gallery-grid');
    const countPill  = formEl.querySelector('.event-img-count');
    const posterIn   = formEl.querySelector('.event-img-poster-input');
    const galleryIn  = formEl.querySelector('.event-img-gallery-input');
    const removeBox  = formEl.querySelector('.event-img-remove-inputs');

    // Seeded from the server for Edit mode — existing DB images, oldest
    // (featured) first. Empty array on Create, nothing to seed.
    let items = @json($eventImgSeedItems);

    // ── In-browser photo shrinking (NEW photos only) ─────────────────────
    // Longest side 1600 px, JPEG ~82%. Saved photos are never touched.
    // On ANY failure the original file is used. Defined once per page.
    window.__evtShrink = window.__evtShrink || async function (file) {
        try {
            if (file.size < 400 * 1024 || !window.createImageBitmap) return file;
            const bmp   = await createImageBitmap(file, { imageOrientation: 'from-image' });
            const scale = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
            const w = Math.round(bmp.width * scale), h = Math.round(bmp.height * scale);
            const canvas = document.createElement('canvas');
            canvas.width = w; canvas.height = h;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, w, h);
            ctx.drawImage(bmp, 0, 0, w, h);
            if (bmp.close) bmp.close();
            const blob = await new Promise(res => canvas.toBlob(res, 'image/jpeg', 0.82));
            if (!blob || blob.size >= file.size) return file;
            return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
        } catch (e) { return file; }
    };
    let busy = 0, submitWaiting = false;
    function doneBusy() {
        busy--;
        if (busy === 0 && submitWaiting) { submitWaiting = false; formEl.requestSubmit(); }
    }

    // Index currently being dragged, if any — plain JS variable rather
    // than dataTransfer.setData(), since everything happens within the
    // same page/tab and this avoids the serialization overhead/quirks
    // of the DataTransfer API for something this simple.
    let dragSrcIdx = null;

    function openPicker(multiple) {
        const tmp = document.createElement('input');
        tmp.type = 'file';
        tmp.accept = 'image/jpeg,image/jpg,image/png';
        tmp.multiple = multiple;
        tmp.onchange = e => addFiles(Array.from(e.target.files));
        tmp.click();
    }

    function addFiles(newFiles) {
        const slots  = MAX - items.length;
        const picked = newFiles.slice(0, slots).filter(f => f.type.startsWith('image/'));
        if (!picked.length) return;
        busy++;
        Promise.all(picked.map(window.__evtShrink)).then(small => {
            small.forEach(f => { if (items.length < MAX) items.push({ type: 'new', file: f }); });
            render();
            sync();
        }).finally(doneBusy);
    }

    function removeItem(idx) {
        if (items[idx]?._url) URL.revokeObjectURL(items[idx]._url);
        items.splice(idx, 1);
        render();
        sync();
    }

    // Swaps any two positions in items — used for both "drop a gallery
    // photo onto the featured box" (idx 0 involved) and "drop a gallery
    // photo onto another gallery photo" (pure reorder, idx 0 not
    // involved). Works identically for click-to-promote and drag/drop.
    function swapPositions(a, b) {
        if (a === b) return;
        const tmp = items[a];
        items[a] = items[b];
        items[b] = tmp;
        render();
        sync();
    }

    function promoteToFeatured(idx) {
        if (idx === 0) return;
        swapPositions(0, idx);
    }

    function srcOf(item) {
        if (item.type === 'existing') return item.src;
        if (!item._url) item._url = URL.createObjectURL(item.file);
        return item._url;
    }

    function sync() {
        // Featured (position 0)
        const feat = items[0] || null;
        const fd = new DataTransfer();
        if (feat && feat.type === 'new') fd.items.add(feat.file);
        posterIn.files = fd.files; // empty file list = no NEW upload for featured

        // New gallery uploads (position 1+, type=new only)
        const gd = new DataTransfer();
        items.slice(1).filter(i => i.type === 'new').forEach(i => gd.items.add(i.file));
        galleryIn.files = gd.files;

        // Existing-image bookkeeping — sent as a complete authoritative
        // list every time (not a subtractive "remove these" list), which
        // is what makes swap-to-featured work correctly: whichever
        // existing image currently sits at position 0 becomes
        // existing_featured_path, and every OTHER existing image
        // currently in the gallery (in its current order) goes into
        // existing_gallery_paths[] — covers plain removal, reordering,
        // and promoting a gallery photo to featured, all with the same
        // one mechanism instead of three separate ones.
        removeBox.innerHTML = '';

        if (feat && feat.type === 'existing') {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'existing_featured_path';
            inp.value = feat.path;
            removeBox.appendChild(inp);
        }

        items.slice(1).filter(i => i.type === 'existing').forEach(i => {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'existing_gallery_paths[]';
            inp.value = i.path;
            removeBox.appendChild(inp);
        });
    }

    function render() {
        countPill.textContent = items.length + ' / ' + MAX;

        if (items.length === 0) {
            dropZone.style.display = '';
            hasImages.style.display = 'none';
            return;
        }
        dropZone.style.display = 'none';
        hasImages.style.display = 'block';

        featImgEl.src = srcOf(items[0]);
        featImgEl.style.display = 'block';

        galGrid.innerHTML = '';
        items.slice(1).forEach((item, i) => {
            const ri = i + 1;
            const div = document.createElement('div');
            div.className = 'event-img-gal-thumb';
            div.draggable = true;
            div.style.cssText = 'position:relative;aspect-ratio:1;border-radius:8px;overflow:hidden;background:#f1f3f5;border:.5px solid rgba(0,0,0,.1);cursor:grab;';
            div.title = 'Drag onto the featured photo to swap it in, or onto another gallery photo to reorder — or just click to feature it.';
            div.innerHTML = `
                <img src="${srcOf(item)}" style="width:100%;height:100%;object-fit:cover;display:block;pointer-events:none;">
                <div class="event-img-promote-hint" style="position:absolute;inset:0;background:rgba(13,148,136,.75);display:flex;align-items:center;justify-content:center;opacity:0;transition:opacity .15s;pointer-events:none;">
                    <i class="bi bi-star-fill text-white" style="font-size:16px;"></i>
                </div>
                <button type="button" data-idx="${ri}" class="event-img-rm-btn"
                        style="position:absolute;top:3px;right:3px;width:20px;height:20px;border-radius:50%;background:rgba(0,0,0,.5);color:#fff;border:none;font-size:11px;display:flex;align-items:center;justify-content:center;cursor:pointer;z-index:2;">
                    <i class="bi bi-x"></i>
                </button>`;
            div.addEventListener('mouseenter', () => { div.querySelector('.event-img-promote-hint').style.opacity = '1'; });
            div.addEventListener('mouseleave', () => { div.querySelector('.event-img-promote-hint').style.opacity = '0'; });
            div.addEventListener('click', () => promoteToFeatured(ri));

            div.addEventListener('dragstart', (e) => {
                dragSrcIdx = ri;
                div.style.opacity = '.4';
                e.dataTransfer.effectAllowed = 'move';
            });
            div.addEventListener('dragend', () => {
                div.style.opacity = '';
                dragSrcIdx = null;
            });
            div.addEventListener('dragover', (e) => {
                e.preventDefault();
                if (dragSrcIdx !== null && dragSrcIdx !== ri) div.style.outline = '2px solid #0d9488';
            });
            div.addEventListener('dragleave', () => { div.style.outline = ''; });
            div.addEventListener('drop', (e) => {
                e.preventDefault();
                div.style.outline = '';
                if (dragSrcIdx !== null && dragSrcIdx !== ri) swapPositions(dragSrcIdx, ri);
            });

            galGrid.appendChild(div);
        });

        if (items.length < MAX) {
            const tile = document.createElement('div');
            tile.style.cssText = 'aspect-ratio:1;border-radius:8px;border:1.5px dashed rgba(0,0,0,.18);display:flex;flex-direction:column;align-items:center;justify-content:center;cursor:pointer;color:#aaa;';
            tile.innerHTML = '<i class="bi bi-plus-circle" style="font-size:16px;"></i>';
            tile.addEventListener('click', () => openPicker(true));
            galGrid.appendChild(tile);
        }

        galGrid.querySelectorAll('.event-img-rm-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                removeItem(parseInt(btn.dataset.idx));
            });
        });
    }

    function changeFeatured() {
        const tmp = document.createElement('input');
        tmp.type = 'file';
        tmp.accept = 'image/jpeg,image/jpg,image/png';
        tmp.onchange = e => {
            const orig = e.target.files[0];
            if (!orig || !orig.type.startsWith('image/')) return;
            busy++;
            window.__evtShrink(orig).then(f => {
                if (items[0]?._url) URL.revokeObjectURL(items[0]._url);
                if (items.length === 0) items.push({ type: 'new', file: f });
                else items[0] = { type: 'new', file: f };
                render();
                sync();
            }).finally(doneBusy);
        };
        tmp.click();
    }

    dropZone.addEventListener('click', () => openPicker(true));
    dropZone.addEventListener('dragover', e => { e.preventDefault(); dropZone.style.borderColor = '#0d9488'; });
    dropZone.addEventListener('dragleave', () => { dropZone.style.borderColor = '#ced4da'; });
    dropZone.addEventListener('drop', e => {
        e.preventDefault();
        dropZone.style.borderColor = '#ced4da';
        addFiles(Array.from(e.dataTransfer.files));
    });
    featBox.addEventListener('click', changeFeatured);

    // Drop a gallery photo directly onto the featured box to swap it in.
    featBox.addEventListener('dragover', (e) => {
        e.preventDefault();
        if (dragSrcIdx !== null) featBox.style.outline = '3px solid #0d9488';
    });
    featBox.addEventListener('dragleave', () => { featBox.style.outline = ''; });
    featBox.addEventListener('drop', (e) => {
        e.preventDefault();
        featBox.style.outline = '';
        if (dragSrcIdx !== null) promoteToFeatured(dragSrcIdx);
    });

    // At least one photo is required — blocks submit and points the
    // admin at the upload card instead of letting a photo-less event
    // through to the server only to bounce back with a generic error.
    const warning = formEl.querySelector('.event-img-required-warning');
    const imgCard = formEl.querySelector('.event-img-card');
    formEl.addEventListener('submit', function (e) {
        // A photo is still being shrunk: hold the submit, resend when ready.
        if (busy > 0) { e.preventDefault(); submitWaiting = true; return; }
        if (items.length === 0) {
            e.preventDefault();
            warning.classList.remove('d-none');
            imgCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
            imgCard.style.outline = '2px solid #dc3545';
            setTimeout(() => { imgCard.style.outline = ''; }, 2600);
        }
    });

    // Don't build the thumbnails (and download every saved photo) for all
    // the per-row Edit modals when the list page loads — only when a modal
    // is actually opened. sync() is cheap and runs right away so the hidden
    // inputs are always correct.
    let rendered = false;
    function ensureRendered() { if (rendered) return; rendered = true; render(); }
    const modalEl = formEl.closest('.modal');
    if (modalEl) modalEl.addEventListener('show.bs.modal', ensureRendered, { once: true });
    else ensureRendered();
    sync();
})();
</script>