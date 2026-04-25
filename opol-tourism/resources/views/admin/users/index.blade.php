@extends('layouts.app')

@section('title', 'User Accounts - Opol Tourism')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">

        {{-- Header --}}
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div>
                <h2 class="fw-bold mb-0">User Accounts</h2>
                <p class="text-muted mb-0">Manage system users and their roles</p>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-secondary" onclick="openArchivedModal()">
                    <i class="bi bi-archive me-1"></i> Archived
                    @if($counts['archived'] > 0)
                        ({{ $counts['archived'] }})
                    @endif
                </button>
                @if(auth()->user()->isAdmin())
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createUserModal">
                    <i class="bi bi-person-plus-fill me-1"></i> Add User
                </button>
                @endif
            </div>
        </div>

        {{-- Alerts --}}
        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ $errors->first() }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        {{-- Stats Cards --}}
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-primary bg-opacity-10 text-primary me-3">
                            <i class="bi bi-people-fill"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ $counts['all'] }}</h3>
                            <p class="text-muted mb-0 small">Total Users</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-info bg-opacity-10 text-info me-3">
                            <i class="bi bi-geo-alt-fill"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ $counts['barangay_staff'] ?? 0 }}</h3>
                            <p class="text-muted mb-0 small">Barangay Staff</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-secondary bg-opacity-10 text-secondary me-3">
                            <i class="bi bi-compass-fill"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ $counts['tour_guide'] ?? 0 }}</h3>
                            <p class="text-muted mb-0 small">Tour Guides</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-success bg-opacity-10 text-success me-3">
                            <i class="bi bi-person-fill"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ $counts['tourist'] ?? 0 }}</h3>
                            <p class="text-muted mb-0 small">Tourists</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Main Card --}}
        <div class="card">
            <div class="card-body pb-0">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">

                    {{-- Role Tabs --}}
                    <ul class="nav nav-tabs border-0 mb-0">
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'all' ? 'active fw-semibold' : '' }}"
                               href="{{ route('admin.users.index', array_merge(request()->query(), ['tab' => 'all'])) }}">
                                All <span class="badge bg-secondary ms-1">{{ $counts['all'] }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'admin' ? 'active fw-semibold' : '' }}"
                               href="{{ route('admin.users.index', array_merge(request()->query(), ['tab' => 'admin'])) }}">
                                <i class="bi bi-shield-fill text-danger me-1"></i>Admin
                                <span class="badge bg-danger ms-1">{{ $counts['admin'] ?? 0 }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'barangay_staff' ? 'active fw-semibold' : '' }}"
                               href="{{ route('admin.users.index', array_merge(request()->query(), ['tab' => 'barangay_staff'])) }}">
                                <i class="bi bi-geo-alt-fill text-info me-1"></i>Barangay Staff
                                <span class="badge bg-info ms-1">{{ $counts['barangay_staff'] ?? 0 }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'tour_guide' ? 'active fw-semibold' : '' }}"
                               href="{{ route('admin.users.index', array_merge(request()->query(), ['tab' => 'tour_guide'])) }}">
                                <i class="bi bi-compass-fill text-secondary me-1"></i>Tour Guides
                                <span class="badge bg-secondary ms-1">{{ $counts['tour_guide'] ?? 0 }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tab === 'tourist' ? 'active fw-semibold' : '' }}"
                               href="{{ route('admin.users.index', array_merge(request()->query(), ['tab' => 'tourist'])) }}">
                                <i class="bi bi-person-fill text-success me-1"></i>Tourists
                                <span class="badge bg-success ms-1">{{ $counts['tourist'] ?? 0 }}</span>
                            </a>
                        </li>
                    </ul>

                    {{-- Search --}}
                    <form method="GET" action="{{ route('admin.users.index') }}" class="d-flex gap-2">
                        <input type="hidden" name="tab" value="{{ $tab }}">
                        <input type="text" name="search" value="{{ $search }}"
                               class="form-control form-control-sm"
                               placeholder="Search name, email..." style="min-width:220px;">
                        <button class="btn btn-sm btn-outline-primary" type="submit"><i class="bi bi-search"></i></button>
                        @if($search)
                        <a href="{{ route('admin.users.index', ['tab' => $tab]) }}" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-x-lg"></i>
                        </a>
                        @endif
                    </form>
                </div>
            </div>

            {{-- Table --}}
            @if($users->isEmpty())
                <div class="text-center py-5">
                    <i class="bi bi-person-x display-4 text-muted"></i>
                    <p class="text-muted mt-2">No users found.</p>
                    @if($search)
                        <a href="{{ route('admin.users.index', ['tab' => $tab]) }}" class="btn btn-outline-secondary btn-sm">Clear Search</a>
                    @endif
                </div>
            @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">User</th>
                            <th>Role</th>
                            <th>Barangay</th>
                            <th>Phone</th>
                            <th>Status</th>
                            <th>Joined</th>
                            <th class="text-end pe-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($users as $user)
                        @php
                            $rb = match($user->role) {
                                'admin'          => ['bg-danger',    'bi-shield-fill',  'Admin'],
                                'barangay_staff' => ['bg-info',      'bi-geo-alt-fill', 'Barangay Staff'],
                                'tour_guide'     => ['bg-secondary', 'bi-compass-fill', 'Tour Guide'],
                                'tourist'        => ['bg-success',   'bi-person-fill',  'Tourist'],
                                default          => ['bg-secondary', 'bi-person',       ucfirst(str_replace('_', ' ', $user->role))],
                            };
                            $canEdit = auth()->user()->isAdmin();
                        @endphp
                        <tr>
                            <td class="ps-4">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="rounded-circle d-flex align-items-center justify-content-center fw-bold text-white"
                                         style="width:40px;height:40px;background:{{ $user->is_active ? '#0d6efd' : '#adb5bd' }};flex-shrink:0;font-size:15px;">
                                        {{ strtoupper(substr($user->full_name, 0, 1)) }}
                                    </div>
                                    <div>
                                        <div class="fw-semibold">{{ $user->full_name }}</div>
                                        <div class="text-muted small">{{ $user->email }}</div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge {{ $rb[0] }}">
                                    <i class="bi {{ $rb[1] }} me-1"></i>{{ $rb[2] }}
                                </span>
                            </td>
                            <td class="text-muted small">{{ $user->barangay?->name ?? '—' }}</td>
                            <td class="text-muted small">{{ $user->phone ?? '—' }}</td>
                            <td>
                                @if($user->is_active)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">
                                        <i class="bi bi-circle-fill me-1" style="font-size:8px;"></i>Active
                                    </span>
                                @else
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                        <i class="bi bi-circle-fill me-1" style="font-size:8px;"></i>Inactive
                                    </span>
                                @endif
                            </td>
                            <td class="text-muted small">{{ $user->created_at->format('M d, Y') }}</td>
                            <td class="text-end pe-4">
                                <div class="d-flex justify-content-end gap-1">
                                    <button type="button" class="btn btn-sm btn-outline-primary" title="View Profile"
                                            onclick="openViewModal({
                                                id:          '{{ $user->id }}',
                                                name:        '{{ addslashes($user->full_name) }}',
                                                email:       '{{ $user->email }}',
                                                phone:       '{{ $user->phone ?? '' }}',
                                                role:        '{{ $user->role }}',
                                                sex:         '{{ $user->sex ?? '' }}',
                                                origin:      '{{ addslashes($user->origin ?? '') }}',
                                                barangay_id: {{ $user->barangay_id ?? 'null' }},
                                                barangay:    '{{ addslashes($user->barangay?->name ?? '') }}',
                                                isActive:    {{ $user->is_active ? 'true' : 'false' }},
                                                joined:      '{{ $user->created_at->format('F d, Y \a\t h:i A') }}',
                                                updated:     '{{ $user->updated_at->format('F d, Y \a\t h:i A') }}'
                                            })">
                                        <i class="bi bi-eye"></i>
                                    </button>

                                    @if($canEdit)
                                    <button type="button" class="btn btn-sm btn-outline-secondary" title="Edit"
                                            onclick="openEditModal(
                                                '{{ $user->id }}',
                                                '{{ addslashes($user->full_name) }}',
                                                '{{ $user->email }}',
                                                '{{ $user->phone ?? '' }}',
                                                '{{ $user->role }}',
                                                {{ $user->barangay_id ?? 'null' }}
                                            )">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    @endif

                                    @if($user->id !== auth()->id() && $canEdit)
                                    <button type="button" class="btn btn-sm btn-outline-warning" title="Archive"
                                            onclick="submitArchive('{{ $user->id }}','{{ addslashes($user->full_name) }}',this)">
                                        <i class="bi bi-archive"></i>
                                    </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($users->hasPages())
            <div class="px-4 py-3 border-top">{{ $users->links() }}</div>
            @endif
            @endif
        </div>
    </div>
</div>

{{-- ARCHIVED MODAL --}}
<div class="modal fade" id="archivedModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-archive me-2 text-secondary"></i>Archived Users
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div id="archivedLoading" class="text-center py-5">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="mt-3 text-muted">Loading archived users...</p>
                </div>
                <div id="archivedEmpty" class="text-center py-5 d-none">
                    <i class="bi bi-archive display-4 text-muted"></i>
                    <p class="mt-3 text-muted">No archived users found.</p>
                </div>
                <div id="archivedTableWrap" class="d-none">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">User</th>
                                    <th>Role</th>
                                    <th>Barangay</th>
                                    <th>Archived</th>
                                    <th class="text-end pe-4">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="archivedTableBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- VIEW PROFILE MODAL --}}
<div class="modal fade" id="viewUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-person-circle me-2 text-primary"></i>User Profile
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-4">
                    <div class="col-md-4 text-center border-end">
                        <div id="vAvatar"
                             class="rounded-circle d-flex align-items-center justify-content-center fw-bold text-white mx-auto mb-3"
                             style="width:80px;height:80px;font-size:32px;"></div>
                        <h5 class="fw-bold mb-1" id="vName"></h5>
                        <p class="text-muted small mb-2" id="vEmail"></p>
                        <div id="vRoleBadge" class="mb-2"></div>
                        <div id="vStatusBadge" class="mb-2"></div>
                        <div class="text-muted small mb-1" id="vBarangay"></div>
                        <div class="text-muted small mb-1" id="vSex"></div>
                        <div class="text-muted small mb-3" id="vOrigin"></div>
                        <div class="text-muted small mb-3" id="vJoined"></div>
                        <div class="d-grid gap-2" id="vActions"></div>
                    </div>
                    <div class="col-md-8">
                        <h6 class="text-muted text-uppercase fw-semibold mb-3" style="font-size:11px;letter-spacing:1px;">
                            <i class="bi bi-info-circle me-1"></i>Account Details
                        </h6>
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <div class="text-muted small fw-semibold text-uppercase" style="font-size:10px;">Full Name</div>
                                <div class="fw-semibold" id="vDetailName"></div>
                            </div>
                            <div class="col-sm-6">
                                <div class="text-muted small fw-semibold text-uppercase" style="font-size:10px;">Email</div>
                                <div class="small" id="vDetailEmail"></div>
                            </div>
                            <div class="col-sm-6">
                                <div class="text-muted small fw-semibold text-uppercase" style="font-size:10px;">Role</div>
                                <div id="vDetailRole"></div>
                            </div>
                            <div class="col-sm-6">
                                <div class="text-muted small fw-semibold text-uppercase" style="font-size:10px;">Phone</div>
                                <div id="vDetailPhone"></div>
                            </div>
                            <div class="col-sm-6">
                                <div class="text-muted small fw-semibold text-uppercase" style="font-size:10px;">Barangay</div>
                                <div id="vDetailBarangay"></div>
                            </div>
                            <div class="col-sm-6">
                                <div class="text-muted small fw-semibold text-uppercase" style="font-size:10px;">Sex</div>
                                <div id="vDetailSex"></div>
                            </div>
                            <div class="col-sm-6">
                                <div class="text-muted small fw-semibold text-uppercase" style="font-size:10px;">Origin</div>
                                <div id="vDetailOrigin"></div>
                            </div>
                            <div class="col-sm-6">
                                <div class="text-muted small fw-semibold text-uppercase" style="font-size:10px;">Status</div>
                                <div id="vDetailStatus"></div>
                            </div>
                            <div class="col-sm-6">
                                <div class="text-muted small fw-semibold text-uppercase" style="font-size:10px;">Registered</div>
                                <div class="small" id="vDetailJoined"></div>
                            </div>
                            <div class="col-sm-6">
                                <div class="text-muted small fw-semibold text-uppercase" style="font-size:10px;">Last Updated</div>
                                <div class="small" id="vDetailUpdated"></div>
                            </div>
                            <div class="col-sm-12">
                                <div class="text-muted small fw-semibold text-uppercase" style="font-size:10px;">User ID</div>
                                <div class="small font-monospace text-muted" id="vDetailId"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary d-none" id="vEditBtn">
                    <i class="bi bi-pencil me-1"></i> Edit This User
                </button>
            </div>
        </div>
    </div>
</div>

{{-- CREATE USER MODAL --}}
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

                    {{-- Tourist Additional Fields (matches mobile registration) --}}
                    <div id="createTouristFields" class="d-none">
                        <div class="mb-3">
    <label class="form-label fw-semibold">Sex <span class="text-danger">*</span></label>
    <div class="d-flex gap-3">
        <div class="form-check">
            <input class="form-check-input" type="radio" name="sex" id="sexMale" value="male" {{ old('sex') === 'male' ? 'checked' : '' }}>
            <label class="form-check-label" for="sexMale">Male</label>
        </div>
        <div class="form-check">
            <input class="form-check-input" type="radio" name="sex" id="sexFemale" value="female" {{ old('sex') === 'female' ? 'checked' : '' }}>
            <label class="form-check-label" for="sexFemale">Female</label>
        </div>
    </div>
</div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Origin <span class="text-danger">*</span></label>
                            <select name="origin" class="form-select">
                                <option value="">-- Where are you from? --</option>
                                <option value="opol" {{ old('origin') === 'opol' ? 'selected' : '' }}>Opol (This Municipality)</option>
                                <option value="misamis_oriental" {{ old('origin') === 'misamis_oriental' ? 'selected' : '' }}>Misamis Oriental (This Province)</option>
                                <option value="other_province" {{ old('origin') === 'other_province' ? 'selected' : '' }}>Other Province</option>
                                <option value="foreign" {{ old('origin') === 'foreign' ? 'selected' : '' }}>Foreign Country</option>
                            </select>
                            <small class="text-muted">Select your place of origin</small>
                        </div>
                    </div>

                    {{-- Barangay Field (only for barangay_staff) --}}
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

{{-- EDIT USER MODAL --}}
<div class="modal fade" id="editUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="" id="editUserForm">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-pencil me-2 text-secondary"></i>Edit User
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
                            <select name="role" id="editRoleSelect" class="form-select" required>
                                @foreach($allowedRoles as $role)
                                    <option value="{{ $role->name }}">{{ $role->display_name }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Full Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="editName" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
                        <input type="email" name="email" id="editEmail" class="form-control" required>
                    </div>
                    <div class="mb-3" id="editPhoneField">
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

{{-- Hidden action forms --}}
<form method="POST" action="" id="toggleForm"  style="display:none;">@csrf</form>
<form method="POST" action="" id="archiveForm" style="display:none;">@csrf</form>
<form method="POST" action="" id="restoreForm" style="display:none;">@csrf</form>
<form method="POST" action="" id="deleteForm"  style="display:none;">@csrf @method('DELETE')</form>
<form method="POST" action="" id="resetPwForm" style="display:none;">@csrf</form>

<script>
const CURRENT_USER_ID = '{{ auth()->id() }}';
const IS_ADMIN        = {{ auth()->user()->isAdmin() ? 'true' : 'false' }};
const csrfToken       = '{{ csrf_token() }}';

function roleBadgeHtml(role) {
    const map = {
        admin:          ['bg-danger',    'bi-shield-fill',  'Admin'],
        barangay_staff: ['bg-info',      'bi-geo-alt-fill', 'Barangay Staff'],
        tour_guide:     ['bg-secondary', 'bi-compass-fill', 'Tour Guide'],
        tourist:        ['bg-success',   'bi-person-fill',  'Tourist'],
    };
    const b = map[role] || ['bg-secondary', 'bi-person', role.replace(/_/g,' ')];
    return `<span class="badge ${b[0]}"><i class="bi ${b[1]} me-1"></i>${b[2]}</span>`;
}

function openArchivedModal() {
    document.getElementById('archivedLoading').classList.remove('d-none');
    document.getElementById('archivedEmpty').classList.add('d-none');
    document.getElementById('archivedTableWrap').classList.add('d-none');
    new bootstrap.Modal(document.getElementById('archivedModal')).show();

    fetch('{{ route('admin.users.archived') }}', {
        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
    })
    .then(r => r.json())
    .then(users => {
        document.getElementById('archivedLoading').classList.add('d-none');
        if (!users.length) {
            document.getElementById('archivedEmpty').classList.remove('d-none');
            return;
        }
        const tbody = document.getElementById('archivedTableBody');
        tbody.innerHTML = users.map(u => `
            <tr>
                <td class="ps-4">
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-circle d-flex align-items-center justify-content-center fw-bold text-white"
                             style="width:38px;height:38px;background:#adb5bd;flex-shrink:0;font-size:14px;">
                            ${u.full_name.charAt(0).toUpperCase()}
                        </div>
                        <div>
                            <div class="fw-semibold">${u.full_name}</div>
                            <div class="text-muted small">${u.email}</div>
                        </div>
                    </div>
                </td>
                <td>${roleBadgeHtml(u.role)}</td>
                <td class="text-muted small">${u.barangay || '—'}</td>
                <td class="text-muted small">${u.archived_at}</td>
                <td class="text-end pe-4">
                    <div class="d-flex justify-content-end gap-1">
                        <button type="button" class="btn btn-sm btn-outline-success"
                                onclick="submitRestore('${u.id}','${u.full_name.replace(/'/g,"\\'")}',this)">
                            <i class="bi bi-arrow-counterclockwise"></i> Restore
                        </button>
                        ${IS_ADMIN ? `
                        <button type="button" class="btn btn-sm btn-outline-danger"
                                onclick="submitDelete('${u.id}','${u.full_name.replace(/'/g,"\\'")}',this)">
                            <i class="bi bi-trash"></i>
                        </button>` : ''}
                    </div>
                </td>
            </tr>
        `).join('');
        document.getElementById('archivedTableWrap').classList.remove('d-none');
    })
    .catch(() => {
        document.getElementById('archivedLoading').classList.add('d-none');
        document.getElementById('archivedEmpty').classList.remove('d-none');
    });
}

function openViewModal(u) {
    const av = document.getElementById('vAvatar');
    av.textContent      = u.name.charAt(0).toUpperCase();
    av.style.background = u.isActive ? '#0d6efd' : '#adb5bd';

    document.getElementById('vName').textContent    = u.name;
    document.getElementById('vEmail').textContent   = u.email;
    document.getElementById('vRoleBadge').innerHTML = roleBadgeHtml(u.role);
    document.getElementById('vBarangay').innerHTML  = u.barangay
        ? `<i class="bi bi-geo-alt-fill text-info me-1"></i>${u.barangay}` : '';
    document.getElementById('vSex').innerHTML       = u.sex
        ? `<i class="bi bi-gender-ambiguous me-1"></i>Sex: ${u.sex.charAt(0).toUpperCase() + u.sex.slice(1)}` : '';
    document.getElementById('vOrigin').innerHTML    = u.origin
        ? `<i class="bi bi-pin-map me-1"></i>Origin: ${formatOrigin(u.origin)}` : '';
    document.getElementById('vJoined').innerHTML    = `<i class="bi bi-calendar3 me-1"></i>Joined ${(u.joined||'').split(' at')[0]}`;

    document.getElementById('vStatusBadge').innerHTML = u.isActive
        ? `<span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2"><i class="bi bi-circle-fill me-1" style="font-size:8px;"></i>Active</span>`
        : `<span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2"><i class="bi bi-circle-fill me-1" style="font-size:8px;"></i>Deactivated</span>`;

    document.getElementById('vDetailName').textContent     = u.name;
    document.getElementById('vDetailEmail').textContent    = u.email;
    document.getElementById('vDetailRole').innerHTML       = roleBadgeHtml(u.role);
    document.getElementById('vDetailPhone').textContent    = u.phone || '—';
    document.getElementById('vDetailBarangay').textContent = u.barangay || '—';
    document.getElementById('vDetailSex').textContent      = u.sex ? u.sex.charAt(0).toUpperCase() + u.sex.slice(1) : '—';
    document.getElementById('vDetailOrigin').textContent   = formatOrigin(u.origin);
    document.getElementById('vDetailStatus').innerHTML     = u.isActive
        ? `<span class="text-success"><i class="bi bi-check-circle-fill me-1"></i>Active</span>`
        : `<span class="text-danger"><i class="bi bi-x-circle-fill me-1"></i>Deactivated</span>`;
    document.getElementById('vDetailJoined').textContent   = u.joined || '';
    document.getElementById('vDetailUpdated').textContent  = u.updated || '';
    document.getElementById('vDetailId').textContent       = u.id;

    let actions = '';
    if (IS_ADMIN) {
        actions += `<button type="button" class="btn btn-outline-primary btn-sm"
            onclick="switchToEdit('${u.id}','${u.name.replace(/'/g,"\\'")}','${u.email}','${u.phone||''}','${u.role}',${u.barangay_id||'null'})">
            <i class="bi bi-pencil me-1"></i>Edit User</button>`;
        if (u.id !== CURRENT_USER_ID) {
            actions += u.isActive
                ? `<button type="button" class="btn btn-outline-danger btn-sm"
                    onclick="submitToggle('${u.id}','${u.name.replace(/'/g,"\\'")}',false)">
                    <i class="bi bi-slash-circle me-1"></i>Deactivate</button>`
                : `<button type="button" class="btn btn-outline-success btn-sm"
                    onclick="submitToggle('${u.id}','${u.name.replace(/'/g,"\\'")}',true)">
                    <i class="bi bi-check-circle me-1"></i>Activate</button>`;
        }
    }
    document.getElementById('vActions').innerHTML = actions;

    const editBtn = document.getElementById('vEditBtn');
    if (IS_ADMIN) {
        editBtn.classList.remove('d-none');
        editBtn.onclick = () => switchToEdit(u.id, u.name, u.email, u.phone||'', u.role, u.barangay_id||null);
    } else {
        editBtn.classList.add('d-none');
    }

    new bootstrap.Modal(document.getElementById('viewUserModal')).show();
}

function formatOrigin(origin) {
    const originMap = {
        'opol': 'Opol (This Municipality)',
        'misamis_oriental': 'Misamis Oriental (This Province)',
        'other_province': 'Other Province',
        'foreign': 'Foreign Country'
    };
    return originMap[origin] || origin || '—';
}

function switchToEdit(id, name, email, phone, role, barangayId) {
    bootstrap.Modal.getInstance(document.getElementById('viewUserModal'))?.hide();
    setTimeout(() => openEditModal(id, name, email, phone, role, barangayId), 300);
}

function openEditModal(id, name, email, phone, role, barangayId) {
    document.getElementById('editUserForm').action = '{{ url("admin/users") }}/' + id;
    document.getElementById('editName').value  = name;
    document.getElementById('editEmail').value = email;
    document.getElementById('editPhone').value = phone;

    const roleSelect = document.getElementById('editRoleSelect');
    if (roleSelect) {
        roleSelect.value = role;
        roleSelect.dispatchEvent(new Event('change'));
    }

    const bSelect = document.getElementById('editBarangaySelect');
    if (bSelect && barangayId) bSelect.value = barangayId;

    new bootstrap.Modal(document.getElementById('editUserModal')).show();
}

function btnSpinner(btn, label = '') {
    btn.disabled  = true;
    btn.innerHTML = `<span class="spinner-border spinner-border-sm"></span>${label ? ' ' + label : ''}`;
}

function submitToggle(id, name, activate, btn) {
    if (!confirm((activate ? 'Activate' : 'Deactivate') + ' ' + name + '?')) return;
    if (btn) btnSpinner(btn);
    const f = document.getElementById('toggleForm');
    f.action = '{{ url("admin/users") }}/' + id + '/toggle';
    f.submit();
}

function submitArchive(id, name, btn) {
    if (!confirm('Archive ' + name + '?')) return;
    if (btn) btnSpinner(btn, 'Archiving...');
    const f = document.getElementById('archiveForm');
    f.action = '{{ url("admin/users") }}/' + id + '/archive';
    f.submit();
}

function submitRestore(id, name, btn) {
    if (!confirm('Restore ' + name + '?')) return;
    if (btn) btnSpinner(btn, 'Restoring...');
    const f = document.getElementById('restoreForm');
    f.action = '{{ url("admin/users") }}/' + id + '/restore';
    f.submit();
}

function submitDelete(id, name, btn) {
    if (!confirm('PERMANENTLY DELETE ' + name + '? This cannot be undone!')) return;
    if (btn) btnSpinner(btn, 'Deleting...');
    const f = document.getElementById('deleteForm');
    f.action = '{{ url("admin/users") }}/' + id;
    f.submit();
}

function submitResetPw(id, email, btn) {
    if (!confirm('Send password reset email to ' + email + '?')) return;
    if (btn) btnSpinner(btn, 'Sending...');
    const f = document.getElementById('resetPwForm');
    f.action = '{{ url("admin/users") }}/' + id + '/reset-password';
    f.submit();
}

document.addEventListener('DOMContentLoaded', function () {
    const cRole     = document.getElementById('createRoleSelect');
    const cBarangay = document.getElementById('createBarangayField');
    const cPhone    = document.getElementById('createPhoneField');
    const cTouristFields = document.getElementById('createTouristFields');

    function updateCreate() {
        if (!cRole) return;
        const val = cRole.value;
        
        // Handle Barangay field
        cBarangay.classList.toggle('d-none', val !== 'barangay_staff');
        
        // Handle Tourist fields (Sex & Origin)
        if (cTouristFields) {
            cTouristFields.classList.toggle('d-none', val !== 'tourist');
        }
        
        // Phone field is always visible
        if (cPhone) {
            cPhone.classList.toggle('d-none', false);
        }
        
        // Make fields required based on role
        const sexRadios = document.querySelectorAll('input[name="sex"]');
        const originSelect = document.querySelector('select[name="origin"]');
        const barangaySelect = document.querySelector('select[name="barangay_id"]');
        
        if (val === 'tourist') {
            sexRadios.forEach(radio => radio.required = true);
            if (originSelect) originSelect.required = true;
            if (barangaySelect) barangaySelect.required = false;
        } else if (val === 'barangay_staff') {
            sexRadios.forEach(radio => radio.required = false);
            if (originSelect) originSelect.required = false;
            if (barangaySelect) barangaySelect.required = true;
        } else {
            sexRadios.forEach(radio => radio.required = false);
            if (originSelect) originSelect.required = false;
            if (barangaySelect) barangaySelect.required = false;
        }
    }
    
    if (cRole) { 
        cRole.addEventListener('change', updateCreate); 
        updateCreate(); 
    }

    document.getElementById('createTogglePassword')?.addEventListener('click', function() {
        const p = document.getElementById('createPassword');
        const i = document.getElementById('createEyeIcon');
        p.type      = p.type === 'text' ? 'password' : 'text';
        i.className = p.type === 'text' ? 'bi bi-eye-slash' : 'bi bi-eye';
    });

    @if($errors->any() && old('name') && !old('_method'))
        new bootstrap.Modal(document.getElementById('createUserModal')).show();
    @endif

    document.getElementById('createUserForm').addEventListener('submit', function() {
        const btn = document.getElementById('createSubmitBtn');
        btn.disabled  = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Creating...';
    });

    const eRole     = document.getElementById('editRoleSelect');
    const eBarangay = document.getElementById('editBarangayField');
    const ePhone    = document.getElementById('editPhoneField');

    function updateEdit() {
        if (!eRole) return;
        const val = eRole.value;
        eBarangay.classList.toggle('d-none', val !== 'barangay_staff');
        ePhone.classList.toggle('d-none', val === '');
        if (val !== 'barangay_staff' && document.getElementById('editBarangaySelect'))
            document.getElementById('editBarangaySelect').value = '';
    }
    if (eRole) eRole.addEventListener('change', updateEdit);
});
</script>

@endsection