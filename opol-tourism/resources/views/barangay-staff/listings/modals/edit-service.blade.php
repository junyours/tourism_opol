<div class="modal fade" id="editServiceModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-geo-alt me-2 text-primary"></i>Update Service Location
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="editServiceForm">
                @csrf @method('PUT')
                <div class="modal-body">

                    {{-- Read-only info so staff knows which service they're editing --}}
                    <div class="alert alert-info py-2 small mb-3">
                        <i class="bi bi-info-circle me-1"></i>
                        You can only update the GPS coordinates for services.
                        All other details are managed by the local provider.
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-semibold text-muted small">SERVICE NAME</label>
                        <p class="fw-semibold mb-0" id="editServiceNameDisplay">—</p>
                    </div>

                    <hr class="my-3">

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">
                                Latitude <span class="text-muted small">(Optional)</span>
                            </label>
                            <input type="number" step="any" name="latitude"
                                   id="editServiceLatitude" class="form-control"
                                   placeholder="e.g. 8.5333">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">
                                Longitude <span class="text-muted small">(Optional)</span>
                            </label>
                            <input type="number" step="any" name="longitude"
                                   id="editServiceLongitude" class="form-control"
                                   placeholder="e.g. 124.5667">
                        </div>
                    </div>
                    <small class="text-muted">
                        <i class="bi bi-info-circle me-1"></i>
                        GPS coordinates allow tourists to find this service on the map.
                        Leave blank to clear the location.
                    </small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary"
                            data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-save me-1"></i>Update Location
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>