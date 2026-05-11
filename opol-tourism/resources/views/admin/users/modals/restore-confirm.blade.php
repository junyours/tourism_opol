{{-- ════════════════════════════════════════
     RESTORE CONFIRM MODAL
     Include with: @include('admin.users.modals.restore-confirm')
════════════════════════════════════════ --}}
<div class="modal fade" id="restoreConfirmModal" tabindex="-1" aria-hidden="true" style="z-index:1060;">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow">
            <div class="modal-body text-center px-4 pt-4 pb-2">
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success bg-opacity-10 mb-3"
                      style="width:60px;height:60px;">
                    <i class="bi bi-arrow-counterclockwise text-success" style="font-size:1.5rem;"></i>
                </span>
                <h6 class="fw-bold mb-1">Restore User?</h6>
                <p class="text-muted small mb-0">
                    <strong id="restoreConfirmName" class="text-dark"></strong> will be restored and visible in the active list again.
                </p>
            </div>
            <div class="modal-footer border-0 justify-content-center gap-2 pb-4 pt-3">
                <button type="button" class="btn btn-outline-secondary btn-sm px-4" id="restoreCancelBtn">Cancel</button>
                <button type="button" class="btn btn-success btn-sm px-4" id="restoreConfirmBtn">
                    <i class="bi bi-arrow-counterclockwise me-1"></i>Restore
                </button>
            </div>
        </div>
    </div>
</div>