<div class="modal fade" id="addCategoryModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="addCategoryModalTitle">
                    <i class="bi bi-plus-circle me-2 text-primary"></i>Add New Category
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Category Name <span class="text-danger">*</span></label>
                    <input type="text" id="newCategoryName" class="form-control"
                           placeholder="e.g., Handicrafts">
                    <div id="categoryError" class="text-danger small mt-1" style="display:none;"></div>
                </div>
                <input type="hidden" id="newCategoryType">
                <input type="hidden" id="newCategoryContext">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="saveNewCategory()">
                    <i class="bi bi-check-circle me-1"></i>Add & Use
                </button>
            </div>
        </div>
    </div>
</div>