{{-- ════════════════════════════════════════
     EDIT USER MODAL
     Include with: @include('admin.users.modals.edit-user')
════════════════════════════════════════ --}}
<div class="modal fade" id="editUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="" id="editUserForm">
                @csrf
                @method('PUT')

                <input type="hidden" name="role" id="editRoleInput">
                <input type="hidden" name="tab" id="editTabInput" value="all">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-pencil me-2 text-secondary"></i>Edit User
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body px-4 py-3">

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Role</label>
                        <div id="editRoleDisplay"
                             class="form-control bg-light text-muted d-flex align-items-center gap-2"
                             style="cursor:default;pointer-events:none;">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Full Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="editName" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
                        <input type="email" name="email" id="editEmail" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Phone Number</label>
                        <input type="text" name="phone" id="editPhone" class="form-control" placeholder="e.g. 09123456789">
                    </div>

                    <div class="mb-3 d-none" id="editBarangayField">
                        <label class="form-label fw-semibold">Barangay <span class="text-danger">*</span></label>
                        <select name="barangay_id" id="editBarangaySelect" class="form-select">
                            <option value="">-- Select Barangay --</option>
                            @foreach($barangays as $barangay)
                                <option value="{{ $barangay->id }}">{{ $barangay->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- ── Exceeding Rate (per hour) — tour guides only ──
                         Shown/hidden and pre-filled by openEditModal() in
                         index.blade.php, mirroring the barangay field above.
                         Falls back to 50 if the guide never had a rate set. --}}
                    <div class="mb-3 d-none" id="editGuideRateField">
                        <label class="form-label fw-semibold">Exceeding Rate (per hour)</label>
                        <div class="input-group">
                            <span class="input-group-text">₱</span>
                            <input type="number" name="guide_rate" id="editGuideRate"
                                   step="0.01" min="0" class="form-control" placeholder="50.00">
                            <span class="input-group-text">/ hour</span>
                        </div>
                        <small class="text-muted">Charged for custom tour hours beyond the first 5.</small>
                    </div>

                    <div class="mb-1">
                        <label class="form-label fw-semibold">Account Status</label>
                        <div class="d-flex align-items-center gap-3 p-3 rounded border bg-light">
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox"
                                       role="switch" id="editIsActive"
                                       name="is_active" value="1"
                                       style="width:2.5em;height:1.3em;cursor:pointer;">
                            </div>
                            <div>
                                <div id="editStatusLabel" class="fw-semibold small"></div>
                                <div class="text-muted" style="font-size:11px;">
                                    Toggle to activate or deactivate this account
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
                <div class="modal-footer px-4">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-save me-1"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>