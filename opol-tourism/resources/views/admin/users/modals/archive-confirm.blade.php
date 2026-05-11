{{-- ════════════════════════════════════════
     ARCHIVE CONFIRM MODAL
     Include with: @include('admin.users.modals.archive-confirm')
════════════════════════════════════════ --}}
<div class="modal fade" id="archiveConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow">
            <div class="modal-body text-center px-4 pt-4 pb-2">
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-warning bg-opacity-10 mb-3"
                      style="width:60px;height:60px;">
                    <i class="bi bi-archive-fill text-warning" style="font-size:1.5rem;"></i>
                </span>
                <h6 class="fw-bold mb-1">Archive User?</h6>
                <p class="text-muted small mb-0">
                    <strong id="archiveConfirmName" class="text-dark"></strong> will be moved to the archive.
                    You can restore them at any time.
                </p>
            </div>
            <div class="modal-footer border-0 justify-content-center gap-2 pb-4 pt-3">
                <button type="button" class="btn btn-outline-secondary btn-sm px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-warning btn-sm px-4" id="archiveConfirmBtn">
                    <i class="bi bi-archive me-1"></i>Archive
                </button>
            </div>
        </div>
    </div>
</div>