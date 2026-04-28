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

                            {{-- Role: all tabs except tourist --}}
                            @if($tab !== 'tourist')
                                <th>Role</th>
                            @endif

                            {{-- Barangay: barangay_staff only --}}
                            @if($tab === 'barangay_staff')
                                <th>Barangay</th>
                            @endif

                            {{-- Tourist-specific columns --}}
                            @if($tab === 'tourist')
                                <th>Origin</th>
                                <th>Sex</th>
                            @endif

                            {{-- Phone: always --}}
                            <th>Phone</th>

                            {{-- Status: barangay_staff and tour_guide --}}
                            @if(in_array($tab, ['barangay_staff', 'tour_guide']))
                                <th>Status</th>
                            @endif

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
                            $canEdit        = auth()->user()->isAdmin();
                            $originMap      = [
                                'opol'             => 'Opol',
                                'misamis_oriental' => 'Misamis Oriental',
                                'other_province'   => 'Other Province',
                                'foreign'          => 'Foreign',
                            ];
                            // Edit: barangay_staff and tour_guide only
                            $showEditBtn    = $canEdit && in_array($user->role, ['barangay_staff', 'tour_guide']);
                            // Archive: all except admin (tourists included); cannot archive self
                            $showArchiveBtn = $canEdit && $user->id !== auth()->id() && $user->role !== 'admin';
                        @endphp
                        <tr>
                            {{-- User cell --}}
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

                            {{-- Role --}}
                            @if($tab !== 'tourist')
                                <td>
                                    <span class="badge {{ $rb[0] }}">
                                        <i class="bi {{ $rb[1] }} me-1"></i>{{ $rb[2] }}
                                    </span>
                                </td>
                            @endif

                            {{-- Barangay --}}
                            @if($tab === 'barangay_staff')
                                <td class="text-muted small">
                                    {!! $user->barangay?->name ?? '<span class="text-warning fst-italic">Not set</span>' !!}
                                </td>
                            @endif

                            {{-- Tourist: Origin + Sex --}}
                            @if($tab === 'tourist')
                                <td class="text-muted small">
                                    @if($user->origin)
                                        {{ $originMap[$user->origin] ?? ucfirst($user->origin) }}
                                    @else
                                        <span class="text-warning fst-italic">Not set</span>
                                    @endif
                                </td>
                                <td class="text-muted small">
                                    @if($user->sex)
                                        {{ ucfirst($user->sex) }}
                                    @else
                                        <span class="text-warning fst-italic">Not set</span>
                                    @endif
                                </td>
                            @endif

                            {{-- Phone --}}
                            <td class="text-muted small">
                                @if($user->phone)
                                    {{ $user->phone }}
                                @else
                                    <span class="text-warning fst-italic">Not set</span>
                                @endif
                            </td>

                            {{-- Status --}}
                            @if(in_array($tab, ['barangay_staff', 'tour_guide']))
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
                            @endif

                            {{-- Actions --}}
                            <td class="text-end pe-4">
                                <div class="d-flex justify-content-end gap-1">
                                    {{-- View --}}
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
                                                updated:     '{{ $user->updated_at->format('F d, Y \a\t h:i A') }}'
                                            })">
                                        <i class="bi bi-eye"></i>
                                    </button>

                                    {{-- Edit: barangay_staff and tour_guide only --}}
                                    @if($showEditBtn)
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

                                    {{-- Archive: all except admin + self --}}
                                    @if($showArchiveBtn)
                                    <button type="button" class="btn btn-sm btn-outline-warning" title="Archive"
                                            onclick="confirmArchive('{{ $user->id }}','{{ addslashes($user->full_name) }}',this)">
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

{{-- ════════════════════════════════════════
     ARCHIVE CONFIRM MODAL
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

{{-- ════════════════════════════════════════
     RESTORE CONFIRM MODAL
     z-index 1060 keeps it above the archived modal backdrop (1055)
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

{{-- ════════════════════════════════════════
     ARCHIVED USERS MODAL
════════════════════════════════════════ --}}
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

{{-- ════════════════════════════════════════
     VIEW PROFILE MODAL  (clean, profile-pic-ready)
════════════════════════════════════════ --}}
<div class="modal fade" id="viewUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-sm overflow-hidden">

            {{-- Gradient header with avatar + identity --}}
            <div class="px-4 pt-4 pb-3 position-relative"
                 style="background:linear-gradient(135deg,#e8f0fe 0%,#f8f9ff 100%);border-bottom:1px solid #e9ecef;">
                <button type="button" class="btn-close position-absolute top-0 end-0 m-3"
                        data-bs-dismiss="modal"></button>
                <div class="d-flex align-items-center gap-3">
                    {{-- ── Profile picture placeholder.
                         Replace this div with <img> when profile pics are available:
                         <img src="{{ asset('storage/'.$user->avatar) }}"
                              class="rounded-circle object-fit-cover"
                              style="width:64px;height:64px;">
                    ── --}}
                    <div id="vAvatar"
                         class="rounded-circle d-flex align-items-center justify-content-center fw-bold text-white flex-shrink-0"
                         style="width:64px;height:64px;font-size:24px;box-shadow:0 2px 8px rgba(0,0,0,.15);"></div>

                    <div class="flex-grow-1 overflow-hidden">
                        <h5 class="fw-bold mb-0 text-truncate" id="vName"></h5>
                        <p class="text-muted small mb-2 text-truncate" id="vEmail"></p>
                        <div class="d-flex flex-wrap align-items-center gap-1">
                            <div id="vRoleBadge"></div>
                            <div id="vStatusBadge"></div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Detail grid --}}
            <div class="modal-body px-4 py-4">
                <div class="row g-3" id="vDetailGrid"></div>
            </div>

            <div class="modal-footer border-0 px-4 pb-3 pt-0">
                <button type="button" class="btn btn-outline-secondary btn-sm px-4"
                        data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- ════════════════════════════════════════
     CREATE USER MODAL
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

{{-- ════════════════════════════════════════
     EDIT USER MODAL
════════════════════════════════════════ --}}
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

<script>
const CURRENT_USER_ID = '{{ auth()->id() }}';
const IS_ADMIN        = {{ auth()->user()->isAdmin() ? 'true' : 'false' }};
const csrfToken       = '{{ csrf_token() }}';

let _archivePendingId  = null;
let _archivePendingBtn = null;
let _restorePendingId  = null;
let _restorePendingBtn = null;

/* ── Archive confirm ─────────────────────────────────────────── */
function confirmArchive(id, name, btn) {
    _archivePendingId  = id;
    _archivePendingBtn = btn;
    document.getElementById('archiveConfirmName').textContent = name;
    new bootstrap.Modal(document.getElementById('archiveConfirmModal')).show();
}

/* ── Restore confirm
     Close the archived modal first so the restore confirm isn't
     hidden behind it, then re-open archived if the user cancels.
──────────────────────────────────────────────────────────────── */
function confirmRestore(id, name, btn) {
    _restorePendingId  = id;
    _restorePendingBtn = btn;
    document.getElementById('restoreConfirmName').textContent = name;

    const archivedEl   = document.getElementById('archivedModal');
    const archivedInst = bootstrap.Modal.getInstance(archivedEl);

    function showRestoreModal() {
        // Also make sure the backdrop z-index is pushed up
        const backdrop = document.querySelector('.modal-backdrop');
        if (backdrop) backdrop.style.zIndex = '1055';
        new bootstrap.Modal(document.getElementById('restoreConfirmModal')).show();
    }

    if (archivedInst) {
        archivedEl.addEventListener('hidden.bs.modal', function handler() {
            archivedEl.removeEventListener('hidden.bs.modal', handler);
            showRestoreModal();
        });
        archivedInst.hide();
    } else {
        showRestoreModal();
    }
}

/* ── Helpers ─────────────────────────────────────────────────── */
function btnSpinner(btn, label = '') {
    btn.disabled  = true;
    btn.innerHTML = `<span class="spinner-border spinner-border-sm"></span>${label ? ' ' + label : ''}`;
}

function roleBadgeHtml(role) {
    const map = {
        admin:          ['bg-danger',    'bi-shield-fill',  'Admin'],
        barangay_staff: ['bg-info',      'bi-geo-alt-fill', 'Barangay Staff'],
        tour_guide:     ['bg-secondary', 'bi-compass-fill', 'Tour Guide'],
        tourist:        ['bg-success',   'bi-person-fill',  'Tourist'],
    };
    const b = map[role] || ['bg-secondary', 'bi-person', role.replace(/_/g, ' ')];
    return `<span class="badge ${b[0]}"><i class="bi ${b[1]} me-1"></i>${b[2]}</span>`;
}

function formatOrigin(o) {
    return ({ opol: 'Opol (This Municipality)', misamis_oriental: 'Misamis Oriental (This Province)',
              other_province: 'Other Province', foreign: 'Foreign Country' })[o] || o || '—';
}

function notSet() {
    return '<span class="text-warning fst-italic fw-normal small">Not set</span>';
}

function field(label, val, full) {
    return `<div class="col-sm-${full ? 12 : 6}">
        <p class="mb-1 text-muted" style="font-size:10px;font-weight:600;text-transform:uppercase;letter-spacing:.5px;">${label}</p>
        <div>${val}</div>
    </div>`;
}

/* ── Archived modal ──────────────────────────────────────────── */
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
        document.getElementById('archivedTableBody').innerHTML = users.map(u => `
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
                <td class="text-muted small">${u.barangay || '<span class="text-warning fst-italic">Not set</span>'}</td>
                <td class="text-muted small">${u.archived_at}</td>
                <td class="text-end pe-4">
                    <button type="button" class="btn btn-sm btn-outline-success"
                            onclick="confirmRestore('${u.id}','${u.full_name.replace(/'/g,"\\'")}',this)">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Restore
                    </button>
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

/* ── View profile modal ──────────────────────────────────────── */
function openViewModal(u) {
    // Avatar
    const av = document.getElementById('vAvatar');
    av.textContent      = u.name.charAt(0).toUpperCase();
    av.style.background = u.isActive ? '#0d6efd' : '#adb5bd';

    document.getElementById('vName').textContent    = u.name;
    document.getElementById('vEmail').textContent   = u.email;
    document.getElementById('vRoleBadge').innerHTML = roleBadgeHtml(u.role);

    // Status badge (staff & guide only)
    const statusEl = document.getElementById('vStatusBadge');
    if (['barangay_staff', 'tour_guide'].includes(u.role)) {
        statusEl.innerHTML = u.isActive
            ? `<span class="badge bg-success-subtle text-success border border-success-subtle">
                   <i class="bi bi-circle-fill me-1" style="font-size:7px;"></i>Active</span>`
            : `<span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                   <i class="bi bi-circle-fill me-1" style="font-size:7px;"></i>Deactivated</span>`;
    } else {
        statusEl.innerHTML = '';
    }

    // Detail grid — clean, no redundancy
    let html = '';

    if (u.role === 'admin') {
        html += field('Full Name',    `<span class="fw-semibold">${u.name}</span>`);
        html += field('Email',        `<span class="small">${u.email}</span>`);
        html += field('Phone',        u.phone || notSet());
        html += field('Last Updated', `<span class="small text-muted">${u.updated}</span>`);
    }

    else if (u.role === 'barangay_staff') {
        html += field('Full Name',    `<span class="fw-semibold">${u.name}</span>`);
        html += field('Email',        `<span class="small">${u.email}</span>`);
        html += field('Phone',        u.phone || notSet());
        html += field('Barangay',     u.barangay
                          ? `<i class="bi bi-geo-alt-fill text-info me-1"></i>${u.barangay}`
                          : notSet());
        html += field('Status',       u.isActive
                          ? `<span class="text-success small fw-semibold"><i class="bi bi-check-circle-fill me-1"></i>Active</span>`
                          : `<span class="text-danger small fw-semibold"><i class="bi bi-x-circle-fill me-1"></i>Deactivated</span>`);
        html += field('Last Updated', `<span class="small text-muted">${u.updated}</span>`);
    }

    else if (u.role === 'tour_guide') {
        html += field('Full Name',    `<span class="fw-semibold">${u.name}</span>`);
        html += field('Email',        `<span class="small">${u.email}</span>`);
        html += field('Phone',        u.phone || notSet());
        html += field('Role',         roleBadgeHtml(u.role));
        html += field('Status',       u.isActive
                          ? `<span class="text-success small fw-semibold"><i class="bi bi-check-circle-fill me-1"></i>Active</span>`
                          : `<span class="text-danger small fw-semibold"><i class="bi bi-x-circle-fill me-1"></i>Deactivated</span>`);
        html += field('Last Updated', `<span class="small text-muted">${u.updated}</span>`);
    }

    else if (u.role === 'tourist') {
        html += field('Full Name',    `<span class="fw-semibold">${u.name}</span>`);
        html += field('Email',        `<span class="small">${u.email}</span>`);
        html += field('Phone',        u.phone || notSet());
        html += field('Sex',          u.sex
                          ? u.sex.charAt(0).toUpperCase() + u.sex.slice(1)
                          : notSet());
        html += field('Origin',       u.origin ? formatOrigin(u.origin) : notSet());
        html += field('Last Updated', `<span class="small text-muted">${u.updated}</span>`);
    }

    document.getElementById('vDetailGrid').innerHTML = html;
    new bootstrap.Modal(document.getElementById('viewUserModal')).show();
}

/* ── Edit modal ──────────────────────────────────────────────── */
function openEditModal(id, name, email, phone, role, barangayId) {
    document.getElementById('editUserForm').action = '{{ url("admin/users") }}/' + id;
    document.getElementById('editName').value  = name;
    document.getElementById('editEmail').value = email;
    document.getElementById('editPhone').value = phone;
    const rs = document.getElementById('editRoleSelect');
    if (rs) { rs.value = role; rs.dispatchEvent(new Event('change')); }
    const bs = document.getElementById('editBarangaySelect');
    if (bs && barangayId) bs.value = barangayId;
    new bootstrap.Modal(document.getElementById('editUserModal')).show();
}

function submitToggle(id, name, activate, btn) {
    if (!confirm((activate ? 'Activate' : 'Deactivate') + ' ' + name + '?')) return;
    if (btn) btnSpinner(btn);
    const f = document.getElementById('toggleForm');
    f.action = '{{ url("admin/users") }}/' + id + '/toggle';
    f.submit();
}

/* ── DOMContentLoaded ────────────────────────────────────────── */
document.addEventListener('DOMContentLoaded', function () {

    /* Archive confirm → submit */
    document.getElementById('archiveConfirmBtn').addEventListener('click', function () {
        if (!_archivePendingId) return;
        bootstrap.Modal.getInstance(document.getElementById('archiveConfirmModal'))?.hide();
        if (_archivePendingBtn) btnSpinner(_archivePendingBtn, 'Archiving...');
        const f  = document.getElementById('archiveForm');
        f.action = '{{ url("admin/users") }}/' + _archivePendingId + '/archive';
        f.submit();
    });

    /* Restore confirm → submit */
    document.getElementById('restoreConfirmBtn').addEventListener('click', function () {
        if (!_restorePendingId) return;
        bootstrap.Modal.getInstance(document.getElementById('restoreConfirmModal'))?.hide();
        if (_restorePendingBtn) btnSpinner(_restorePendingBtn, 'Restoring...');
        const f  = document.getElementById('restoreForm');
        f.action = '{{ url("admin/users") }}/' + _restorePendingId + '/restore';
        f.submit();
    });

    /* Restore cancel → re-open archived modal */
    document.getElementById('restoreCancelBtn').addEventListener('click', function () {
        const restoreEl   = document.getElementById('restoreConfirmModal');
        const restoreInst = bootstrap.Modal.getInstance(restoreEl);
        if (restoreInst) {
            restoreEl.addEventListener('hidden.bs.modal', function handler() {
                restoreEl.removeEventListener('hidden.bs.modal', handler);
                openArchivedModal();
            });
            restoreInst.hide();
        } else {
            openArchivedModal();
        }
    });

    /* Create: role → barangay */
    const cRole = document.getElementById('createRoleSelect');
    const cBar  = document.getElementById('createBarangayField');
    function updateCreate() {
        if (!cRole) return;
        cBar.classList.toggle('d-none', cRole.value !== 'barangay_staff');
        const bs = cBar.querySelector('select');
        if (bs) bs.required = cRole.value === 'barangay_staff';
    }
    if (cRole) { cRole.addEventListener('change', updateCreate); updateCreate(); }

    /* Password toggle */
    document.getElementById('createTogglePassword')?.addEventListener('click', function () {
        const p = document.getElementById('createPassword');
        const i = document.getElementById('createEyeIcon');
        p.type      = p.type === 'text' ? 'password' : 'text';
        i.className = p.type === 'text' ? 'bi bi-eye-slash' : 'bi bi-eye';
    });

    /* Re-open create modal on validation error */
    @if($errors->any() && old('name') && !old('_method'))
        new bootstrap.Modal(document.getElementById('createUserModal')).show();
    @endif

    /* Create spinner on submit */
    document.getElementById('createUserForm').addEventListener('submit', function () {
        const btn = document.getElementById('createSubmitBtn');
        btn.disabled  = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Creating...';
    });

    /* Edit: role → barangay */
    const eRole = document.getElementById('editRoleSelect');
    const eBar  = document.getElementById('editBarangayField');
    const ePh   = document.getElementById('editPhoneField');
    function updateEdit() {
        if (!eRole) return;
        eBar.classList.toggle('d-none', eRole.value !== 'barangay_staff');
        ePh.classList.toggle('d-none', eRole.value === '');
        if (eRole.value !== 'barangay_staff') {
            const bs = document.getElementById('editBarangaySelect');
            if (bs) bs.value = '';
        }
    }
    if (eRole) eRole.addEventListener('change', updateEdit);
});
</script>

@endsection