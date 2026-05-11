<div class="modal fade" id="archiveConfirmModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-archive me-2 text-warning"></i>Archive Listing
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center py-4">
                <i class="bi bi-exclamation-circle text-warning mb-3 d-block" style="font-size:3rem;"></i>
                <h6 class="fw-semibold mb-1">Are you sure you want to archive</h6>
                <p class="text-muted mb-0"><strong id="archiveItemName"></strong>?</p>
                <p class="text-muted small mt-2">You can restore it later from the Archived page.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
                <button type="button" class="btn btn-outline-secondary px-4"
                        data-bs-dismiss="modal">Cancel</button>
                <form id="archiveForm" method="POST" class="d-inline">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-warning px-4">
                        <i class="bi bi-archive me-1"></i>Yes, Archive
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>