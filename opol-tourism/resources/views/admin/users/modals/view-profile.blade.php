{{-- ════════════════════════════════════════
     VIEW PROFILE MODAL
     Include with: @include('admin.users.modals.view-profile')
════════════════════════════════════════ --}}

<div class="modal fade" id="viewUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:560px;">
        <div class="modal-content border-0 shadow-lg" style="border-radius:20px;overflow:hidden;">

            {{-- ── Hero banner ── --}}
            <div class="position-relative" style="height:180px;background:linear-gradient(135deg,#1e3a5f 0%,#2d6a9f 100%);">

                {{-- Blurred background photo --}}
                <div id="vBgBlur"
                     style="position:absolute;inset:0;
                            background-size:cover;background-position:center;
                            filter:blur(16px) brightness(.45) saturate(1.3);
                            transform:scale(1.12);
                            transition:background-image .3s;">
                </div>

                {{-- Scrim --}}
                <div style="position:absolute;inset:0;
                            background:linear-gradient(to bottom,transparent 40%,rgba(0,0,0,.45) 100%);">
                </div>

                {{-- Close button --}}
                <div class="position-absolute top-0 end-0 m-2" style="z-index:10;">
                    <button type="button"
                            data-bs-dismiss="modal"
                            class="d-flex align-items-center justify-content-center"
                            style="background:rgba(0,0,0,.45);border:none;border-radius:8px;
                                   width:32px;height:32px;color:#fff;font-size:18px;cursor:pointer;">
                        &times;
                    </button>
                </div>

                {{-- Avatar wrapper — position:relative so the click zone can overlay it --}}
                <div class="position-absolute start-50 translate-middle-x"
                     style="bottom:-56px;z-index:5;width:112px;height:112px;">

                    {{-- The avatar itself (existing JS fills this) --}}
                    <div id="vAvatar"
                         style="width:112px;height:112px;border-radius:50%;
                                border:4px solid #fff;
                                box-shadow:0 4px 20px rgba(0,0,0,.25);
                                overflow:hidden;
                                display:flex;align-items:center;justify-content:center;
                                font-size:38px;font-weight:700;color:#fff;
                                background:#667eea;position:relative;">
                    </div>

                    {{-- Hover zoom overlay — sibling of vAvatar, not child --}}
                    <div id="vAvatarHover"
                         style="position:absolute;inset:0;background:rgba(0,0,0,0);
                                border-radius:50%;display:none;z-index:6;
                                align-items:center;justify-content:center;
                                transition:background .2s;
                                pointer-events:none;">
                        <svg id="vZoomIcon" width="22" height="22" viewBox="0 0 24 24"
                             fill="none" stroke="white" stroke-width="2"
                             style="opacity:0;transition:opacity .2s;">
                            <circle cx="11" cy="11" r="8"/>
                            <path d="m21 21-4.35-4.35M11 8v6M8 11h6"/>
                        </svg>
                    </div>

                    {{-- Click zone — sibling on top of everything, not clipped by overflow:hidden --}}
                    <div id="vAvatarClickZone"
                         style="position:absolute;inset:0;z-index:7;
                                border-radius:50%;cursor:default;
                                background:transparent;">
                    </div>

                </div>
            </div>

            {{-- ── Name / role / status ── --}}
            <div class="text-center px-4 pb-2" style="padding-top:72px;">
                <h5 class="fw-semibold mb-2" id="vName"
                    style="font-size:1.2rem;color:#1e293b;"></h5>
                <div class="d-flex align-items-center justify-content-center gap-2 flex-wrap">
                    <div id="vRoleBadge"></div>
                    <div id="vStatusBadge"></div>
                </div>
            </div>

            {{-- ── Detail grid ── --}}
            <div class="modal-body px-4 pt-2 pb-3">
                <hr class="mt-2 mb-3" style="border-color:rgba(0,0,0,.08);">
                <div class="row g-2" id="vDetailGrid"></div>
            </div>

            {{-- ── Footer ── --}}
            <div class="modal-footer border-0 px-4 pb-4 pt-0 justify-content-end">
                <button type="button"
                        class="btn btn-outline-secondary btn-sm px-4"
                        data-bs-dismiss="modal">
                    Close
                </button>
            </div>

        </div>
    </div>
</div>

{{-- ── Full-screen photo viewer ── --}}
<div id="vPhotoViewer"
     style="display:none;position:fixed;inset:0;
            background:rgba(0,0,0,.88);z-index:9999;
            align-items:center;justify-content:center;
            flex-direction:column;gap:16px;">

    <button id="vPhotoViewerClose"
            type="button"
            style="position:absolute;top:20px;right:20px;
                   background:rgba(255,255,255,.15);border:none;border-radius:50%;
                   width:40px;height:40px;color:#fff;font-size:22px;cursor:pointer;
                   display:flex;align-items:center;justify-content:center;line-height:1;">
        &times;
    </button>

    <img id="vPhotoViewerImg"
         src="" alt="Full profile photo"
         style="max-width:min(480px,90vw);max-height:72vh;
                border-radius:12px;object-fit:contain;
                box-shadow:0 8px 40px rgba(0,0,0,.6);">

    <p id="vPhotoViewerName"
       style="color:rgba(255,255,255,.65);font-size:13px;margin:0;"></p>
</div>

@push('scripts')
<script>
(function () {

    const _originalOpenViewModal = window.openViewModal;

    window.openViewModal = function (u) {
        _originalOpenViewModal(u);

        const photoSrc     = (u.photo && u.photo.trim() !== '') ? u.photo : null;
        const hasRealPhoto = photoSrc && !photoSrc.includes('ui-avatars.com');

        const clickZone = document.getElementById('vAvatarClickZone');
        const avatarHov = document.getElementById('vAvatarHover');
        const zoomIcon  = document.getElementById('vZoomIcon');

        document.getElementById('vPhotoViewerImg').src           = hasRealPhoto ? photoSrc : '';
        document.getElementById('vPhotoViewerName').textContent  = u.name;

        if (hasRealPhoto) {
            clickZone.style.cursor  = 'pointer';
            avatarHov.style.display = 'flex';

            clickZone.onmouseenter = function () {
                avatarHov.style.background = 'rgba(0,0,0,.38)';
                zoomIcon.style.opacity     = '1';
            };
            clickZone.onmouseleave = function () {
                avatarHov.style.background = 'rgba(0,0,0,0)';
                zoomIcon.style.opacity     = '0';
            };
            clickZone.onclick = function () {
                openPhotoViewer();
            };
        } else {
            clickZone.style.cursor  = 'default';
            avatarHov.style.display = 'none';
            clickZone.onmouseenter  = null;
            clickZone.onmouseleave  = null;
            clickZone.onclick       = null;
        }
    };

    function openPhotoViewer() {
        const img = document.getElementById('vPhotoViewerImg');
        if (!img.src || img.src === window.location.href) return;
        document.getElementById('vPhotoViewer').style.display = 'flex';
    }

    function closePhotoViewer() {
        document.getElementById('vPhotoViewer').style.display = 'none';
    }

    window.openPhotoViewer  = openPhotoViewer;
    window.closePhotoViewer = closePhotoViewer;

    document.getElementById('vPhotoViewerClose')
        .addEventListener('click', closePhotoViewer);

    document.getElementById('vPhotoViewer')
        .addEventListener('click', function (e) {
            if (e.target === this) closePhotoViewer();
        });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closePhotoViewer();
    });

})();
</script>
@endpush