{{-- ════════════════════════════════════════
     CREATE USER MODAL
     Include with: @include('admin.users.modals.create-user')
════════════════════════════════════════ --}}
<div class="modal fade" id="createUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('admin.users.store') }}" id="createUserForm">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-person-plus-fill me-2 text-primary"></i>Add New User
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body px-4 py-3">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Role <span class="text-danger">*</span></label>
                        @if($allowedRoles->count() === 1)
                            <input type="hidden" name="role" value="{{ $allowedRoles->first()->name }}">
                            <input type="text" class="form-control bg-light" value="{{ $allowedRoles->first()->display_name }}" disabled>
                        @else
                            <select name="role" id="createRoleSelect" class="form-select" required>
                                <option value="">-- Select Role --</option>
                                @foreach($allowedRoles as $role)
                                    <option value="{{ $role->name }}" {{ old('role') === $role->name ? 'selected' : '' }}>
                                        {{ $role->display_name }}
                                    </option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Full Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" value="{{ old('name') }}"
                               class="form-control @error('name') is-invalid @enderror"
                               placeholder="Enter full name" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
                        <input type="email" name="email" value="{{ old('email') }}"
                               class="form-control @error('email') is-invalid @enderror"
                               placeholder="user@example.com" required>
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3" id="createPhoneField">
                        <label class="form-label fw-semibold">Phone Number</label>
                        <input type="text" name="phone" value="{{ old('phone') }}"
                               class="form-control" placeholder="e.g. 09123456789">
                    </div>
                    <div class="mb-3 d-none" id="createBarangayField">
                        <label class="form-label fw-semibold">Barangay <span class="text-danger">*</span></label>
                        <select name="barangay_id" class="form-select @error('barangay_id') is-invalid @enderror">
                            <option value="">-- Select Barangay --</option>
                            @foreach($barangays as $barangay)
                                <option value="{{ $barangay->id }}" {{ old('barangay_id') == $barangay->id ? 'selected' : '' }}>
                                    {{ $barangay->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('barangay_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    {{-- ── Exceeding Rate (per hour) — tour guides only ──
                         Shown/hidden by updateCreate() in index.blade.php,
                         same pattern as the barangay field above. Defaults
                         to 50 if the admin leaves it untouched, matching
                         UserController::store()'s fallback. --}}
                    <div class="mb-3 d-none" id="createGuideRateField">
                        <label class="form-label fw-semibold">Exceeding Rate (per hour)</label>
                        <div class="input-group">
                            <span class="input-group-text">₱</span>
                            <input type="number" name="guide_rate" step="0.01" min="0"
                                   value="{{ old('guide_rate', 50) }}"
                                   class="form-control @error('guide_rate') is-invalid @enderror"
                                   placeholder="50.00">
                            <span class="input-group-text">/ hour</span>
                        </div>
                        <small class="text-muted">Charged for custom tour hours beyond the first 5. Defaults to ₱50 if left blank.</small>
                        @error('guide_rate')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <hr class="my-3">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Password <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" name="password" id="createPassword"
                                   class="form-control @error('password') is-invalid @enderror"
                                   placeholder="Minimum 8 characters" required>
                            <button class="btn btn-outline-secondary" type="button" id="createTogglePassword">
                                <i class="bi bi-eye" id="createEyeIcon"></i>
                            </button>
                        </div>
                        @error('password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Confirm Password <span class="text-danger">*</span></label>
                        <input type="password" name="password_confirmation" class="form-control"
                               placeholder="Re-enter password" required>
                    </div>
                </div>
                <div class="modal-footer px-4">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="createSubmitBtn">
                        <i class="bi bi-person-plus-fill me-1"></i> Create User
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>