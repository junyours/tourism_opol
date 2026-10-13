<div class="modal fade" id="viewListingModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:820px;">
        <div class="modal-content border-0 shadow-lg overflow-hidden">

            <div class="modal-header border-0 pb-0 px-4 pt-3">
                <h5 class="modal-title fw-bold" id="viewModalTitle">
                    <i class="bi bi-eye me-2 text-info"></i>Details
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body px-4 pt-3 pb-2">

                {{-- ── Slideshow (hidden when no images) ── --}}
                <div id="viewSlideshowWrap" class="d-none mb-3">
                    <div class="vlm-slideshow" id="vlmSlideshow">

                        {{-- Slides injected by JS --}}
                        <div class="vlm-slides" id="vlmSlides"></div>

                        {{-- Gradient overlay --}}
                        <div class="vlm-overlay"></div>

                        {{-- Caption bottom-left --}}
                        <div class="vlm-caption" id="vlmCaption"></div>

                        {{-- Vertical dots bottom-right --}}
                        <div class="vlm-dots" id="vlmDots"></div>

                        {{-- Progress bar --}}
                        <div class="vlm-progress" id="vlmProgress"></div>

                        {{-- Prev / Next arrows --}}
                        <button class="vlm-arrow vlm-arrow-prev d-none" id="vlmPrev">
                            <i class="bi bi-chevron-left"></i>
                        </button>
                        <button class="vlm-arrow vlm-arrow-next d-none" id="vlmNext">
                            <i class="bi bi-chevron-right"></i>
                        </button>
                    </div>

                    {{-- Thumbnail strip --}}
                    <div class="vlm-thumbs d-none" id="vlmThumbs"></div>
                </div>

                {{-- ── Core info ── --}}
                <div class="fw-bold mb-1" style="font-size:1.15rem;line-height:1.3;" id="viewName"></div>

                <div class="text-muted mb-2" id="viewDescription"
                     style="font-size:13px;line-height:1.6;"></div>

                {{-- Badges --}}
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="badge rounded-pill"
                          style="background:#e8f0fe;color:#1967d2;font-size:12px;font-weight:500;padding:5px 12px;"
                          id="viewCategory"></span>
                    <span class="badge rounded-pill"
                          style="background:#e6f4ea;color:#137333;font-size:13px;font-weight:600;padding:5px 12px;"
                          id="viewPrice"></span>
                    <span class="badge rounded-pill d-none"
                          style="background:#fce8e6;color:#c5221f;font-size:12px;font-weight:500;padding:5px 12px;"
                          id="viewStockBadge"></span>
                </div>

                {{-- Barangay + GPS --}}
                <div class="d-flex flex-wrap gap-4 mb-3" style="font-size:13px;">
                    <div>
                        <div class="text-uppercase text-muted fw-semibold mb-1"
                             style="font-size:9px;letter-spacing:.5px;">Barangay</div>
                        <div id="viewBarangay" class="fw-semibold">—</div>
                    </div>
                    <div id="viewGpsWrap" class="d-none">
                        <div class="text-uppercase text-muted fw-semibold mb-1"
                             style="font-size:9px;letter-spacing:.5px;">GPS</div>
                        <div id="viewGps"></div>
                    </div>
                </div>

                <hr class="my-3" style="border-color:rgba(0,0,0,.07);">

                {{-- Contact row --}}
                <div class="d-flex flex-wrap gap-4" style="font-size:13px;">
                    <div>
                        <div class="text-uppercase text-muted fw-semibold mb-1"
                             style="font-size:9px;letter-spacing:.5px;">Contact Person</div>
                        <div id="viewContactPerson">—</div>
                    </div>
                    <div>
                        <div class="text-uppercase text-muted fw-semibold mb-1"
                             style="font-size:9px;letter-spacing:.5px;">Phone</div>
                        <div id="viewContactPhone">—</div>
                    </div>
                    <div>
                        <div class="text-uppercase text-muted fw-semibold mb-1"
                             style="font-size:9px;letter-spacing:.5px;">Email</div>
                        <div id="viewContactEmail">—</div>
                    </div>
                    <div class="ms-auto align-self-end text-muted" style="font-size:11px;">
                        <i class="bi bi-calendar3 me-1"></i><span id="viewCreatedAt"></span>
                    </div>
                </div>

            </div>

            <div class="modal-footer border-0 pt-1 pb-3">
                <button type="button" class="btn btn-sm btn-outline-secondary"
                        data-bs-dismiss="modal">Close</button>
            </div>

        </div>
    </div>
</div>

{{-- ══════════════════════════════════════════════════════
     Slideshow CSS — mirrors spot detail page mechanics
══════════════════════════════════════════════════════ --}}
<style>
/* Container */
.vlm-slideshow {
    position: relative;
    overflow: hidden;
    border-radius: 12px;
    background: #1a3a2a;
    height: 320px;
}

/* Slides */
.vlm-slides { position: absolute; inset: 0; }
.vlm-slide  {
    position: absolute; inset: 0;
    opacity: 0;
    transition: opacity 1.4s ease;
}
.vlm-slide img {
    width: 100%; height: 100%;
    object-fit: cover; display: block;
}
.vlm-slide.active { opacity: 1; }

/* Gradient overlay */
.vlm-overlay {
    position: absolute; inset: 0;
    background: linear-gradient(to top,
        rgba(0,0,0,.65) 0%,
        rgba(0,0,0,.10) 50%,
        transparent 74%);
    pointer-events: none;
    z-index: 10;
}

/* Caption — mirrors .spot-caption */
.vlm-caption {
    position: absolute; bottom: 28px; left: 16px; right: 64px;
    z-index: 20; color: #fff;
    opacity: 0; transform: translateY(10px);
    transition: opacity .65s ease, transform .65s ease;
}
.vlm-caption.on { opacity: 1; transform: translateY(0); }
.vlm-caption-kicker {
    font-size: 9px; font-weight: 600; letter-spacing: .15em;
    text-transform: uppercase; color: #e85d4f; margin-bottom: 4px;
}
.vlm-caption-title {
    font-size: 16px; font-weight: 700; line-height: 1.25;
    text-shadow: 0 1px 4px rgba(0,0,0,.4);
}

/* Dots — mirrors .spot-dots */
.vlm-dots {
    position: absolute; bottom: 28px; right: 12px;
    z-index: 20; display: flex; flex-direction: column; gap: 5px;
}
.vlm-dot {
    width: 3px; height: 3px; border-radius: 2px;
    background: rgba(255,255,255,.3);
    border: none; padding: 0; cursor: pointer;
    transition: all .35s ease;
}
.vlm-dot.active { height: 18px; background: #e85d4f; }

/* Progress bar — mirrors .spot-progress */
.vlm-progress {
    position: absolute; left: 0; bottom: 0;
    height: 2px; background: #e85d4f;
    z-index: 20; width: 0%;
}

/* Arrows */
.vlm-arrow {
    position: absolute; top: 50%; transform: translateY(-50%);
    z-index: 20; background: rgba(0,0,0,.35); border: none;
    color: #fff; width: 32px; height: 32px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: .9rem; cursor: pointer; backdrop-filter: blur(4px);
    transition: background .2s;
}
.vlm-arrow:hover { background: rgba(232,93,79,.75); }
.vlm-arrow-prev { left: 10px; }
.vlm-arrow-next { right: 10px; }

/* Thumbnail strip */
.vlm-thumbs {
    display: flex; gap: 6px; padding: 8px 10px;
    background: #f8f9fc; overflow-x: auto;
    border-radius: 0 0 12px 12px;
    scrollbar-width: thin;
}
.vlm-thumb {
    flex-shrink: 0; width: 58px; height: 46px;
    border-radius: 7px; overflow: hidden;
    border: 2px solid transparent;
    cursor: pointer;
    transition: border-color .2s, transform .2s, opacity .2s;
    opacity: .6;
}
.vlm-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
.vlm-thumb:hover { opacity: 1; transform: translateY(-2px); }
.vlm-thumb.active {
    border-color: #e85d4f; opacity: 1;
    box-shadow: 0 2px 8px rgba(232,93,79,.35);
}
</style>

{{-- ══════════════════════════════════════════════════════
     Slideshow JS — same mechanics as spot detail page
     Called from viewListing() in index.blade.php
══════════════════════════════════════════════════════ --}}
<script>
(function () {
    const INTERVAL = 4000;
    let vlmTimer   = null;
    let vlmCurrent = 0;
    let vlmSlides  = [];

    // ── DOM refs ──────────────────────────────────────────────────────────────
    const wrap      = document.getElementById('viewSlideshowWrap');
    const slidesEl  = document.getElementById('vlmSlides');
    const dotsEl    = document.getElementById('vlmDots');
    const thumbsEl  = document.getElementById('vlmThumbs');
    const captionEl = document.getElementById('vlmCaption');
    const progressEl= document.getElementById('vlmProgress');
    const prevBtn   = document.getElementById('vlmPrev');
    const nextBtn   = document.getElementById('vlmNext');

    function esc(v) { var d = document.createElement('div'); d.textContent = v == null ? '' : v; return d.innerHTML.replace(/"/g, '&quot;'); }

    // ── Init slideshow with image array ──────────────────────────────────────
    window.vlmInit = function (images, itemName, category) {
        // Reset
        clearInterval(vlmTimer);
        vlmCurrent = 0;
        vlmSlides  = images;
        slidesEl.innerHTML  = '';
        dotsEl.innerHTML    = '';
        thumbsEl.innerHTML  = '';

        if (!images || images.length === 0) {
            wrap.classList.add('d-none');
            return;
        }

        wrap.classList.remove('d-none');

        // Build slides
        images.forEach(function (src, i) {
            var slide = document.createElement('div');
            slide.className = 'vlm-slide' + (i === 0 ? ' active' : '');
            slide.dataset.index = i;
            slide.innerHTML = '<img src="' + esc(src) + '" alt="' + esc(itemName) + '" decoding="async"' + (i > 0 ? ' loading="lazy"' : '') + '>';
            slidesEl.appendChild(slide);
        });

        // Build dots + arrows (only if >1 image)
        if (images.length > 1) {
            images.forEach(function (src, i) {
                var dot = document.createElement('button');
                dot.className = 'vlm-dot' + (i === 0 ? ' active' : '');
                dot.dataset.goto = i;
                dot.addEventListener('click', function () { vlmGoTo(i); vlmStartAuto(); });
                dotsEl.appendChild(dot);
            });

            prevBtn.classList.remove('d-none');
            nextBtn.classList.remove('d-none');

            // Build thumbnails
            thumbsEl.classList.remove('d-none');
            images.forEach(function (src, i) {
                var thumb = document.createElement('div');
                thumb.className = 'vlm-thumb' + (i === 0 ? ' active' : '');
                thumb.dataset.goto = i;
                thumb.innerHTML = '<img src="' + esc(src) + '" alt="thumb ' + (i+1) + '" loading="lazy" decoding="async">';
                thumb.addEventListener('click', function () { vlmGoTo(i); vlmStartAuto(); });
                thumbsEl.appendChild(thumb);
            });
        } else {
            prevBtn.classList.add('d-none');
            nextBtn.classList.add('d-none');
            thumbsEl.classList.add('d-none');
        }

        vlmShowCaption({ tag: category, caption: itemName });
        vlmStartProgress();
        vlmStartAuto();
    };

    // ── Navigation ────────────────────────────────────────────────────────────
    function vlmGoTo(n) {
        var slideEls = slidesEl.querySelectorAll('.vlm-slide');
        var dotEls   = dotsEl.querySelectorAll('.vlm-dot');
        var thumbEls = thumbsEl.querySelectorAll('.vlm-thumb');

        slideEls[vlmCurrent].classList.remove('active');
        vlmCurrent = (n + slideEls.length) % slideEls.length;
        slideEls[vlmCurrent].classList.add('active');

        dotEls.forEach(function (d, i)   { d.classList.toggle('active',   i === vlmCurrent); });
        thumbEls.forEach(function (t, i) { t.classList.toggle('active',   i === vlmCurrent); });

        // Scroll active thumb into view
        if (thumbEls[vlmCurrent]) {
            thumbEls[vlmCurrent].scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
        }

        vlmShowCaption({ tag: null, caption: vlmSlides.length > 1 ? (vlmCurrent + 1) + ' / ' + vlmSlides.length : '' });
        vlmStartProgress();
    }

    function vlmShowCaption(s) {
        if (!captionEl) return;
        captionEl.classList.remove('on');
        setTimeout(function () {
            captionEl.innerHTML =
                (s.tag ? '<div class="vlm-caption-kicker">' + esc(s.tag) + '</div>' : '') +
                (s.caption ? '<div class="vlm-caption-title">' + esc(s.caption) + '</div>' : '');
            captionEl.classList.add('on');
        }, 220);
    }

    function vlmStartProgress() {
        if (!progressEl) return;
        progressEl.style.transition = 'none';
        progressEl.style.width      = '0%';
        requestAnimationFrame(function () {
            progressEl.style.transition = 'width ' + INTERVAL + 'ms linear';
            progressEl.style.width      = '100%';
        });
    }

    function vlmStartAuto() {
        clearInterval(vlmTimer);
        if (vlmSlides.length > 1) {
            vlmTimer = setInterval(function () { vlmGoTo(vlmCurrent + 1); }, INTERVAL);
        }
    }

    // ── Wire arrows ───────────────────────────────────────────────────────────
    prevBtn.addEventListener('click', function () { vlmGoTo(vlmCurrent - 1); vlmStartAuto(); });
    nextBtn.addEventListener('click', function () { vlmGoTo(vlmCurrent + 1); vlmStartAuto(); });

    // ── Stop autoplay when modal closes ──────────────────────────────────────
    document.getElementById('viewListingModal').addEventListener('hidden.bs.modal', function () {
        clearInterval(vlmTimer);
        captionEl.classList.remove('on');
    });

})();
</script>