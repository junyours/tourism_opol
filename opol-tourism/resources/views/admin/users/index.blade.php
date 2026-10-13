@extends('layouts.app')

@section('title', 'User Accounts - Opol Tourism')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">
        <div class="container-fluid py-4">

            {{-- Header --}}
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h4 class="fw-bold mb-1" style="color:#2d1f1c;font-family:'Playfair Display',serif;">
                        <i class="bi bi-people-fill me-2" style="color:#e85d4f"></i>User Accounts
                    </h4>
                    <p class="mb-0 small" style="color:#9b7b6e">
                        Manage system users and their roles.
                    </p>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-light" style="border:1px solid #f0e4dc;color:#5c4038;" onclick="openArchivedModal()">
                        <i class="bi bi-archive me-1"></i> Archived
                        @if($counts['archived'] > 0)
                            <span class="badge rounded-pill ms-1" style="background:#9b7b6e;">{{ $counts['archived'] }}</span>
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

            {{-- Stat pills — small, warm-toned, matching Events index --}}
            <style>
                .stat-pill {
                    transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease;
                    cursor: default;
                }
                .stat-pill:hover {
                    transform: translateY(-3px);
                    box-shadow: 0 6px 14px rgba(0,0,0,.09);
                }
            </style>
            <div class="row g-2 mb-4">
                @foreach([
                    ['label' => 'Barangay Staff', 'value' => $counts['barangay_staff'] ?? 0, 'icon' => 'geo-alt-fill', 'color' => '#0d9488', 'bg' => 'rgba(13,148,136,.07)',  'border' => 'rgba(13,148,136,.25)'],
                    ['label' => 'Tour Guides',    'value' => $counts['tour_guide'] ?? 0,     'icon' => 'compass-fill', 'color' => '#5c4038', 'bg' => 'rgba(92,64,56,.06)',    'border' => 'rgba(92,64,56,.2)'],
                    ['label' => 'Local Providers','value' => $counts['local_provider'] ?? 0, 'icon' => 'shop',         'color' => '#e85d4f', 'bg' => 'rgba(232,93,79,.07)',   'border' => 'rgba(232,93,79,.25)'],
                    ['label' => 'Tourists',       'value' => $counts['tourist'] ?? 0,        'icon' => 'person-fill',  'color' => '#9b7b6e', 'bg' => 'rgba(155,123,110,.08)', 'border' => 'rgba(155,123,110,.28)'],
                ] as $card)
                <div class="col-md-3 col-6">
                    <div class="stat-pill d-flex align-items-center gap-2 px-3 py-2 justify-content-center" style="background:{{ $card['bg'] }};border:1px solid {{ $card['border'] }};border-radius:999px;">
                        <i class="bi bi-{{ $card['icon'] }}" style="color:{{ $card['color'] }};font-size:.9rem;"></i>
                        <span class="small" style="color:#9b7b6e;">{{ $card['label'] }}</span>
                        <span class="fw-bold" style="color:{{ $card['color'] }};font-size:.95rem;">{{ $card['value'] }}</span>
                    </div>
                </div>
                @endforeach
            </div>

            {{-- Main Card --}}
            <div class="card" style="border-radius:14px;border:1px solid #f0e4dc;">
                <div class="card-body pb-0">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">

                        {{-- Role Tabs --}}
                        <ul class="nav nav-tabs border-0 mb-0">
                            <li class="nav-item">
                                <a class="nav-link {{ $tab === 'all' ? 'active fw-semibold' : '' }}"
                                   style="{{ $tab === 'all' ? 'color:#e85d4f;border-color:#f0e4dc #f0e4dc #fff;' : 'color:#9b7b6e;' }}"
                                   href="{{ route('admin.users.index', array_merge(request()->query(), ['tab' => 'all'])) }}">
                                    All <span class="badge rounded-pill ms-1" style="background:#f0e4dc;color:#5c4038;">{{ $counts['all'] }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ $tab === 'barangay_staff' ? 'active fw-semibold' : '' }}"
                                   style="{{ $tab === 'barangay_staff' ? 'color:#0d9488;border-color:#f0e4dc #f0e4dc #fff;' : 'color:#9b7b6e;' }}"
                                   href="{{ route('admin.users.index', array_merge(request()->query(), ['tab' => 'barangay_staff'])) }}">
                                    <i class="bi bi-geo-alt-fill me-1" style="color:#0d9488;"></i>Barangay Staff
                                    <span class="badge rounded-pill ms-1" style="background:rgba(13,148,136,.12);color:#0d9488;">{{ $counts['barangay_staff'] ?? 0 }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ $tab === 'tour_guide' ? 'active fw-semibold' : '' }}"
                                   style="{{ $tab === 'tour_guide' ? 'color:#5c4038;border-color:#f0e4dc #f0e4dc #fff;' : 'color:#9b7b6e;' }}"
                                   href="{{ route('admin.users.index', array_merge(request()->query(), ['tab' => 'tour_guide'])) }}">
                                    <i class="bi bi-compass-fill me-1" style="color:#5c4038;"></i>Tour Guides
                                    <span class="badge rounded-pill ms-1" style="background:rgba(92,64,56,.1);color:#5c4038;">{{ $counts['tour_guide'] ?? 0 }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ $tab === 'local_provider' ? 'active fw-semibold' : '' }}"
                                   style="{{ $tab === 'local_provider' ? 'color:#e85d4f;border-color:#f0e4dc #f0e4dc #fff;' : 'color:#9b7b6e;' }}"
                                   href="{{ route('admin.users.index', array_merge(request()->query(), ['tab' => 'local_provider'])) }}">
                                    <i class="bi bi-shop me-1" style="color:#e85d4f;"></i>Local Providers
                                    <span class="badge rounded-pill ms-1" style="background:rgba(232,93,79,.1);color:#e85d4f;">{{ $counts['local_provider'] ?? 0 }}</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ $tab === 'tourist' ? 'active fw-semibold' : '' }}"
                                   style="{{ $tab === 'tourist' ? 'color:#9b7b6e;border-color:#f0e4dc #f0e4dc #fff;' : 'color:#9b7b6e;' }}"
                                   href="{{ route('admin.users.index', array_merge(request()->query(), ['tab' => 'tourist'])) }}">
                                    <i class="bi bi-person-fill me-1" style="color:#9b7b6e;"></i>Tourists
                                    <span class="badge rounded-pill ms-1" style="background:rgba(155,123,110,.12);color:#9b7b6e;">{{ $counts['tourist'] ?? 0 }}</span>
                                </a>
                            </li>
                        </ul>

                        {{-- Search --}}
                        <form method="GET" action="{{ route('admin.users.index') }}" class="d-flex gap-2">
                            <input type="hidden" name="tab" value="{{ $tab }}">
                            <input type="text" name="search" value="{{ $search }}"
                                   class="form-control form-control-sm"
                                   placeholder="Search name, email..." style="min-width:220px;">
                            <button class="btn btn-sm btn-outline-secondary" type="submit" style="border-color:#f0e4dc;color:#5c4038;"><i class="bi bi-search"></i></button>
                            @if($search)
                            <a href="{{ route('admin.users.index', ['tab' => $tab]) }}" class="btn btn-sm btn-light" style="border:1px solid #f0e4dc;color:#5c4038;">
                                <i class="bi bi-x-lg"></i>
                            </a>
                            @endif
                        </form>
                    </div>
                </div>

                {{-- Table --}}
                @if($users->isEmpty())
                    <div class="text-center py-5" style="color:#9b7b6e;">
                        <i class="bi bi-person-x display-4" style="color:#f0e4dc;"></i>
                        <p class="mt-2 mb-2">No users found.</p>
                        @if($search)
                            <a href="{{ route('admin.users.index', ['tab' => $tab]) }}" class="btn btn-sm btn-light" style="border:1px solid #f0e4dc;color:#5c4038;">Clear Search</a>
                        @endif
                    </div>
                @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead style="background:#fefcf8;">
                            <tr>
                                <th class="ps-4">User</th>

                                @if($tab === 'all')
                                    <th>Role</th>
                                @endif

                                @if($tab === 'barangay_staff')
                                    <th>Barangay</th>
                                @endif

                                @if($tab === 'tourist')
                                    <th>Origin</th>
                                    <th>Sex</th>
                                @endif

                                <th>Phone</th>

                                @if($tab === 'tour_guide')
                                    <th>Avg Rating</th>
                                @endif

                                @if(in_array($tab, ['barangay_staff', 'tour_guide', 'local_provider']))
                                    <th>Status</th>
                                @endif

                                <th class="text-end pe-4">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($users as $user)
                            @php
                                $rb = match($user->role) {
                                    'barangay_staff' => ['rgba(13,148,136,.1)',  '#0d9488', 'bi-geo-alt-fill', 'Barangay Staff'],
                                    'tour_guide'     => ['rgba(92,64,56,.1)',    '#5c4038', 'bi-compass-fill', 'Tour Guide'],
                                    'local_provider' => ['rgba(232,93,79,.1)',  '#e85d4f', 'bi-shop',         'Local Provider'],
                                    'tourist'        => ['rgba(155,123,110,.12)','#9b7b6e', 'bi-person-fill',  'Tourist'],
                                    default          => ['#f0e4dc', '#5c4038', 'bi-person', ucfirst(str_replace('_', ' ', $user->role))],
                                };
                                $canEdit        = auth()->user()->isAdmin();
                                $originMap      = [
                                    'opol'             => 'Opol',
                                    'misamis_oriental' => 'Misamis Oriental',
                                    'other_province'   => 'Other Province',
                                    'foreign'          => 'Foreign',
                                ];
                                $showEditBtn    = $canEdit && in_array($user->role, ['barangay_staff', 'tour_guide', 'local_provider']);
                                $showArchiveBtn = $canEdit && $user->id !== auth()->id() && $user->role !== 'admin';
                            @endphp
                            <tr>
                                {{-- User cell --}}
                                <td class="ps-4">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="rounded-circle flex-shrink-0 overflow-hidden"
                                             style="width:38px;height:38px;min-width:38px;border:2px solid {{ $user->is_active ? '#0d9488' : '#e6d9d0' }};">
                                            <img src="{{ $user->avatar_url ?? 'https://ui-avatars.com/api/?name='.urlencode($user->full_name).'&background=e85d4f&color=fff&size=128' }}"
                                                 alt="{{ $user->full_name }}"
                                                 style="width:100%;height:100%;object-fit:cover;object-position:center top;display:block;">
                                        </div>
                                        <div>
                                            <div class="fw-semibold" style="color:#2d1f1c;">{{ $user->full_name }}</div>
                                            <div class="small" style="color:#9b7b6e;">{{ $user->email }}</div>
                                        </div>
                                    </div>
                                </td>

                                @if($tab === 'all')
                                    <td>
                                        <span class="badge rounded-pill" style="background:{{ $rb[0] }};color:{{ $rb[1] }};">
                                            <i class="bi {{ $rb[2] }} me-1"></i>{{ $rb[3] }}
                                        </span>
                                    </td>
                                @endif

                                @if($tab === 'barangay_staff')
                                    <td class="small" style="color:#5c4038;">
                                        {!! $user->barangay?->name ?? '<span class="fst-italic" style="color:#b8860b;">Not set</span>' !!}
                                    </td>
                                @endif

                                @if($tab === 'tourist')
                                    <td class="small" style="color:#5c4038;">
                                        @if($user->origin)
                                            {{ $originMap[$user->origin] ?? ucfirst($user->origin) }}
                                        @else
                                            <span class="fst-italic" style="color:#b8860b;">Not set</span>
                                        @endif
                                    </td>
                                    <td class="small" style="color:#5c4038;">
                                        @if($user->sex)
                                            {{ ucfirst($user->sex) }}
                                        @else
                                            <span class="fst-italic" style="color:#b8860b;">Not set</span>
                                        @endif
                                    </td>
                                @endif

                                <td class="small" style="color:#5c4038;">
                                    @if($user->phone)
                                        {{ $user->phone }}
                                    @else
                                        <span class="fst-italic" style="color:#b8860b;">Not set</span>
                                    @endif
                                </td>

                                @if($tab === 'tour_guide')
                                    <td>
                                        @if(($user->avg_rating ?? 0) > 0)
                                            <span style="color:#e8a13d;">
                                                <i class="bi bi-star-fill" style="font-size:12px;"></i>
                                            </span>
                                            <span class="fw-semibold" style="color:#2d1f1c;">{{ number_format($user->avg_rating, 1) }}</span>
                                        @else
                                            <span class="fst-italic" style="font-size:12px;color:#9b7b6e;">No ratings yet</span>
                                        @endif
                                    </td>
                                @endif

                                @if(in_array($tab, ['barangay_staff', 'tour_guide', 'local_provider']))
                                    <td>
                                        @if($user->is_active)
                                            <span class="badge rounded-pill" style="background:rgba(13,148,136,.1);color:#0d9488;">
                                                <i class="bi bi-circle-fill me-1" style="font-size:8px;"></i>Active
                                            </span>
                                        @else
                                            <span class="badge rounded-pill" style="background:rgba(220,53,69,.1);color:#dc3545;">
                                                <i class="bi bi-circle-fill me-1" style="font-size:8px;"></i>Inactive
                                            </span>
                                        @endif
                                    </td>
                                @endif

                                <td class="text-end pe-4">
                                    <div class="d-flex justify-content-end gap-1">
                                        <button type="button" class="btn btn-sm btn-light btn-view-user" title="View Profile" style="border:1px solid #f0e4dc;color:#5c4038;"
                                                data-id="{{ $user->id }}"
                                                data-name="{{ $user->full_name }}"
                                                data-email="{{ $user->email }}"
                                                data-phone="{{ $user->phone ?? '' }}"
                                                data-role="{{ $user->role }}"
                                                data-sex="{{ $user->sex ?? '' }}"
                                                data-origin="{{ $user->origin ?? '' }}"
                                                data-barangay-id="{{ $user->barangay_id ?? '' }}"
                                                data-barangay="{{ $user->barangay?->name ?? '' }}"
                                                data-is-active="{{ $user->is_active ? '1' : '0' }}"
                                                data-updated="{{ $user->updated_at->format('F d, Y \a\t h:i A') }}"
                                                data-avg-rating="{{ $user->role === 'tour_guide' ? number_format($user->avg_rating ?? 0, 1) : '' }}"
                                                data-guide-rate="{{ $user->role === 'tour_guide' ? ($user->guide_rate ?? 50) : '' }}"
                                                data-photo="{{ $user->avatar_url ?? 'https://ui-avatars.com/api/?name='.urlencode($user->full_name).'&background=e85d4f&color=fff&size=128' }}">
                                            <i class="bi bi-eye"></i>
                                        </button>

                                        @if($showEditBtn)
                                        <button type="button" class="btn btn-sm btn-light" title="Edit" style="border:1px solid #f0e4dc;color:#0d9488;"
                                                onclick="openEditModal(
                                                    '{{ $user->id }}',
                                                    '{{ addslashes($user->full_name) }}',
                                                    '{{ $user->email }}',
                                                    '{{ $user->phone ?? '' }}',
                                                    '{{ $user->role }}',
                                                    {{ $user->barangay_id ?? 'null' }},
                                                    {{ $user->is_active ? 'true' : 'false' }},
                                                    '{{ $tab }}',
                                                    {{ $user->guide_rate ?? 50 }}
                                                )">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        @endif

                                        @if($canEdit && in_array($user->id, $lockedIds ?? []))
                                        <button type="button" class="btn btn-sm btn-light" title="Clear login lock" style="border:1px solid #f0e4dc;color:#e8a13d;"
                                                onclick="clearLock('{{ $user->id }}','{{ addslashes($user->full_name) }}',this)">
                                            <i class="bi bi-unlock-fill"></i>
                                        </button>
                                        @endif

                                        @if($showArchiveBtn)
                                        <button type="button" class="btn btn-sm btn-light" title="Archive" style="border:1px solid #f0e4dc;color:#e85d4f;"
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

                {{-- ↓ PAGINATION FIX: replaced plain links() with Bootstrap-styled pagination --}}
                @if($users->hasPages())
                <div class="px-4 py-3 d-flex align-items-center justify-content-between flex-wrap gap-2" style="border-top:1px solid #f0e4dc;">
                    <div class="small" style="color:#9b7b6e;">
                        Showing {{ $users->firstItem() }} to {{ $users->lastItem() }} of {{ $users->total() }} results
                    </div>
                    <div>
                        {{ $users->appends(request()->query())->links() }}
                    </div>
                </div>
                @endif
                {{-- ↑ END PAGINATION FIX --}}

                @endif
            </div>
        </div>
    </div>
</div>

{{-- ── Modals ───────────────────────────────────────────────────────────── --}}
@include('admin.users.modals.view-profile')
@include('admin.users.modals.create-user')
@include('admin.users.modals.edit-user')
@include('admin.users.modals.archive-confirm')
@include('admin.users.modals.restore-confirm')
@include('admin.users.modals.archived-users')

<form method="POST" action="" id="toggleForm"  style="display:none;">@csrf</form>
<form method="POST" action="" id="archiveForm" style="display:none;">@csrf</form>
<form method="POST" action="" id="restoreForm" style="display:none;">@csrf</form>
<form method="POST" action="" id="unlockForm"  style="display:none;">@csrf</form>

<script>
const CURRENT_USER_ID = '{{ auth()->id() }}';
const IS_ADMIN        = {{ auth()->user()->isAdmin() ? 'true' : 'false' }};
const csrfToken       = '{{ csrf_token() }}';

let _archivePendingId  = null;
let _archivePendingBtn = null;
let _restorePendingId  = null;
let _restorePendingBtn = null;

function updateEditStatusLabel(checked) {
    const lbl = document.getElementById('editStatusLabel');
    lbl.innerHTML = checked
        ? '<span class="text-success"><i class="bi bi-check-circle-fill me-1"></i>Active</span>'
        : '<span class="text-danger"><i class="bi bi-x-circle-fill me-1"></i>Inactive</span>';
}

function confirmArchive(id, name, btn) {
    _archivePendingId  = id;
    _archivePendingBtn = btn;
    document.getElementById('archiveConfirmName').textContent = name;
    new bootstrap.Modal(document.getElementById('archiveConfirmModal')).show();
}

function confirmRestore(id, name, btn) {
    _restorePendingId  = id;
    _restorePendingBtn = btn;
    document.getElementById('restoreConfirmName').textContent = name;

    const archivedEl   = document.getElementById('archivedModal');
    const archivedInst = bootstrap.Modal.getInstance(archivedEl);

    function showRestoreModal() {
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

function clearLock(id, name, btn) {
    if (!confirm('Clear the login lock for ' + name + '? They will be able to sign in right away.')) return;
    if (btn) btnSpinner(btn);
    const f  = document.getElementById('unlockForm');
    f.action = '{{ url("admin/users") }}/' + id + '/clear-lock';
    f.submit();
}

function btnSpinner(btn, label = '') {
    btn.disabled  = true;
    btn.innerHTML = `<span class="spinner-border spinner-border-sm"></span>${label ? ' ' + label : ''}`;
}

function roleBadgeHtml(role) {
    const map = {
        barangay_staff: ['rgba(13,148,136,.1)',   '#0d9488', 'bi-geo-alt-fill', 'Barangay Staff'],
        tour_guide:     ['rgba(92,64,56,.1)',      '#5c4038', 'bi-compass-fill', 'Tour Guide'],
        local_provider: ['rgba(232,93,79,.1)',    '#e85d4f', 'bi-shop',         'Local Provider'],
        tourist:        ['rgba(155,123,110,.12)', '#9b7b6e', 'bi-person-fill',  'Tourist'],
    };
    const b = map[role] || ['#f0e4dc', '#5c4038', 'bi-person', role.replace(/_/g, ' ')];
    return `<span class="badge rounded-pill" style="background:${b[0]};color:${b[1]};"><i class="bi ${b[2]} me-1"></i>${b[3]}</span>`;
}

function roleDisplayHtml(role) {
    const map = {
        barangay_staff: { icon: 'bi-geo-alt-fill',  color: '#0d9488', label: 'Barangay Staff' },
        tour_guide:     { icon: 'bi-compass-fill',   color: '#5c4038', label: 'Tour Guide'     },
        local_provider: { icon: 'bi-shop',           color: '#e85d4f', label: 'Local Provider' },
        tourist:        { icon: 'bi-person-fill',    color: '#9b7b6e', label: 'Tourist'        },
    };
    const r = map[role] || { icon: 'bi-person', color: '#5c4038', label: role.replace(/_/g, ' ') };
    return `<i class="bi ${r.icon} me-1" style="color:${r.color};"></i><span>${r.label}</span>`;
}

function formatOrigin(o) {
    return ({ opol: 'Opol (This Municipality)', misamis_oriental: 'Misamis Oriental (This Province)',
              other_province: 'Other Province', foreign: 'Foreign Country' })[o] || o || '—';
}

function notSet() {
    return '<span class="fst-italic fw-normal small" style="color:#b8860b;">Not set</span>';
}

function field(label, val, full) {
    return `<div class="col-sm-${full ? 12 : 6}">
        <p class="mb-1" style="font-size:10px;font-weight:600;text-transform:uppercase;letter-spacing:.5px;color:#9b7b6e;">${label}</p>
        <div>${val}</div>
    </div>`;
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
        document.getElementById('archivedTableBody').innerHTML = users.map(u => `
            <tr>
                <td class="ps-4">
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-circle flex-shrink-0 overflow-hidden"
                             style="width:38px;height:38px;min-width:38px;border:2px solid #e6d9d0;">
                            <img src="${u.avatar}" alt="${u.full_name}"
                                 style="width:100%;height:100%;object-fit:cover;object-position:center top;display:block;">
                        </div>
                        <div>
                            <div class="fw-semibold">${u.full_name}</div>
                            <div class="text-muted small">${u.email}</div>
                        </div>
                    </div>
                </td>
                <td>${roleBadgeHtml(u.role)}</td>
                <td class="text-muted small">${u.archived_at}</td>
                <td class="text-end pe-4">
                    <button type="button" class="btn btn-sm btn-light" style="border:1px solid #f0e4dc;color:#0d9488;"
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

function openViewModal(u) {
    const av     = document.getElementById('vAvatar');
    const bgBlur = document.getElementById('vBgBlur');

    av.innerHTML        = '';
    av.style.background = '#e85d4f';

    const photoSrc = (u.photo && u.photo.trim() !== '') ? u.photo : null;

    if (photoSrc) {
        const img         = document.createElement('img');
        img.src           = photoSrc;
        img.alt           = u.name;
        img.style.cssText = 'width:100%;height:100%;object-fit:cover;object-position:top center;display:block;';
        img.onerror       = function () {
            av.innerHTML        = u.name.charAt(0).toUpperCase();
            av.style.background = u.isActive ? '#0d9488' : '#9b7b6e';
            bgBlur.style.backgroundImage = '';
        };
        av.appendChild(img);
        bgBlur.style.backgroundImage = `url('${photoSrc}')`;
    } else {
        av.innerHTML        = u.name.charAt(0).toUpperCase();
        av.style.background = u.isActive ? '#0d9488' : '#9b7b6e';
        bgBlur.style.backgroundImage = '';
    }

    document.getElementById('vName').textContent    = u.name;
    document.getElementById('vRoleBadge').innerHTML = roleBadgeHtml(u.role);

    const statusEl = document.getElementById('vStatusBadge');
    if (['barangay_staff', 'tour_guide', 'local_provider'].includes(u.role)) {
        statusEl.innerHTML = u.isActive
            ? `<span class="badge rounded-pill" style="background:rgba(13,148,136,.1);color:#0d9488;font-size:11px;">
                   <i class="bi bi-circle-fill me-1" style="font-size:7px;"></i>Active
               </span>`
            : `<span class="badge rounded-pill" style="background:rgba(220,53,69,.1);color:#dc3545;font-size:11px;">
                   <i class="bi bi-circle-fill me-1" style="font-size:7px;"></i>Inactive
               </span>`;
    } else {
        statusEl.innerHTML = '';
    }

    let html = '';
    if (u.role === 'barangay_staff') {
        html += field('Email',        `<span class="small">${u.email}</span>`);
        html += field('Phone',        u.phone || notSet());
        html += field('Barangay',     u.barangay
                          ? `<i class="bi bi-geo-alt-fill me-1" style="color:#0d9488;"></i>${u.barangay}`
                          : notSet());
        html += field('Last Updated', `<span class="small" style="color:#9b7b6e;">${u.updated}</span>`);
    } else if (u.role === 'tour_guide') {
        html += field('Email',        `<span class="small">${u.email}</span>`);
        html += field('Phone',        u.phone || notSet());
        html += field('Avg Rating',   u.avgRating && parseFloat(u.avgRating) > 0
            ? `<span style="color:#e8a13d;"><i class="bi bi-star-fill" style="font-size:12px;"></i></span> <span class="fw-semibold">${u.avgRating}</span>`
            : `<span class="fst-italic small" style="color:#9b7b6e;">No ratings yet</span>`);
        html += field('Exceeding Rate (per hour)', u.guideRate
            ? `<span class="fw-semibold">₱${Number(u.guideRate).toLocaleString('en-PH',{minimumFractionDigits:2})}</span> <span class="small" style="color:#9b7b6e;">/ hr</span>`
            : `<span class="fst-italic small" style="color:#9b7b6e;">Not set</span>`);
        html += field('Last Updated', `<span class="small" style="color:#9b7b6e;">${u.updated}</span>`);
    } else if (u.role === 'local_provider') {
        html += field('Email',        `<span class="small">${u.email}</span>`);
        html += field('Phone',        u.phone || notSet());
        html += field('Last Updated', `<span class="small" style="color:#9b7b6e;">${u.updated}</span>`, true);
    } else if (u.role === 'tourist') {
        html += field('Email',        `<span class="small">${u.email}</span>`);
        html += field('Phone',        u.phone || notSet());
        html += field('Sex',          u.sex
                          ? u.sex.charAt(0).toUpperCase() + u.sex.slice(1)
                          : notSet());
        html += field('Origin',       u.origin ? formatOrigin(u.origin) : notSet());
        html += field('Last Updated', `<span class="small" style="color:#9b7b6e;">${u.updated}</span>`);
    }

    document.getElementById('vDetailGrid').innerHTML = html;
    new bootstrap.Modal(document.getElementById('viewUserModal')).show();
}

function openEditModal(id, name, email, phone, role, barangayId, isActive, tab, guideRate) {
    document.getElementById('editUserForm').action = '{{ url("admin/users") }}/' + id;
    document.getElementById('editTabInput').value  = tab || 'all';
    document.getElementById('editName').value      = name;
    document.getElementById('editEmail').value     = email;
    document.getElementById('editPhone').value     = phone;
    document.getElementById('editRoleInput').value       = role;
    document.getElementById('editRoleDisplay').innerHTML = roleDisplayHtml(role);

    const barField = document.getElementById('editBarangayField');
    const barSel   = document.getElementById('editBarangaySelect');
    if (role === 'barangay_staff') {
        barField.classList.remove('d-none');
        barSel.required = true;
        if (barangayId) barSel.value = barangayId;
    } else {
        barField.classList.add('d-none');
        barSel.required = false;
    }

    // Exceeding Rate (per hour) — only relevant for tour guide accounts.
    // Falls back to 50 if the guide record somehow has no rate at all
    // (e.g. an older account created before this field existed).
    const rateField = document.getElementById('editGuideRateField');
    const rateInput = document.getElementById('editGuideRate');
    if (role === 'tour_guide') {
        rateField.classList.remove('d-none');
        rateInput.value = (guideRate !== undefined && guideRate !== null) ? guideRate : 50;
    } else {
        rateField.classList.add('d-none');
    }

    const toggle   = document.getElementById('editIsActive');
    toggle.checked = isActive;
    updateEditStatusLabel(isActive);

    new bootstrap.Modal(document.getElementById('editUserModal')).show();
}

function submitToggle(id, name, activate, btn) {
    if (!confirm((activate ? 'Activate' : 'Deactivate') + ' ' + name + '?')) return;
    if (btn) btnSpinner(btn);
    const f  = document.getElementById('toggleForm');
    f.action = '{{ url("admin/users") }}/' + id + '/toggle';
    f.submit();
}

document.addEventListener('DOMContentLoaded', function () {

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-view-user');
        if (!btn) return;
        openViewModal({
            id:        btn.dataset.id,
            name:      btn.dataset.name,
            email:     btn.dataset.email,
            phone:     btn.dataset.phone,
            role:      btn.dataset.role,
            sex:       btn.dataset.sex,
            origin:    btn.dataset.origin,
            barangay:  btn.dataset.barangay,
            isActive:  btn.dataset.isActive === '1',
            updated:   btn.dataset.updated,
            photo:     btn.dataset.photo || '',
            avgRating: btn.dataset.avgRating || '',
            guideRate: btn.dataset.guideRate || '',
        });
    });

    document.getElementById('archiveConfirmBtn').addEventListener('click', function () {
        if (!_archivePendingId) return;
        bootstrap.Modal.getInstance(document.getElementById('archiveConfirmModal'))?.hide();
        if (_archivePendingBtn) btnSpinner(_archivePendingBtn, 'Archiving...');
        const f  = document.getElementById('archiveForm');
        f.action = '{{ url("admin/users") }}/' + _archivePendingId + '/archive';
        f.submit();
    });

    document.getElementById('restoreConfirmBtn').addEventListener('click', function () {
        if (!_restorePendingId) return;
        bootstrap.Modal.getInstance(document.getElementById('restoreConfirmModal'))?.hide();
        if (_restorePendingBtn) btnSpinner(_restorePendingBtn, 'Restoring...');
        const f  = document.getElementById('restoreForm');
        f.action = '{{ url("admin/users") }}/' + _restorePendingId + '/restore';
        f.submit();
    });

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

    // ── Create modal: role-dependent field toggling ────────────────────
    // Handles BOTH cases: a real <select id="createRoleSelect"> (when the
    // admin has multiple allowed roles to choose from), AND a fixed
    // <input type="hidden" name="role"> (when $allowedRoles->count() === 1,
    // e.g. a barangay_staff admin who can only ever create tour_guide
    // accounts — in that case there's no select to read from at all, so
    // relying solely on cRoleSelect would leave the Exceeding Rate field
    // permanently hidden even though every account created here IS a
    // tour_guide).
    const cRoleSelect = document.getElementById('createRoleSelect');
    const cRoleHidden  = document.querySelector('#createUserForm input[type="hidden"][name="role"]');
    const cBar         = document.getElementById('createBarangayField');
    const cRate        = document.getElementById('createGuideRateField');

    function currentCreateRole() {
        if (cRoleSelect) return cRoleSelect.value;
        if (cRoleHidden) return cRoleHidden.value;
        return '';
    }

    function updateCreate() {
        const role = currentCreateRole();
        cBar.classList.toggle('d-none', role !== 'barangay_staff');
        const bs = cBar.querySelector('select');
        if (bs) bs.required = role === 'barangay_staff';

        cRate.classList.toggle('d-none', role !== 'tour_guide');
    }

    if (cRoleSelect) cRoleSelect.addEventListener('change', updateCreate);
    updateCreate(); // run once on load regardless of select vs fixed hidden role

    document.getElementById('createTogglePassword')?.addEventListener('click', function () {
        const p = document.getElementById('createPassword');
        const i = document.getElementById('createEyeIcon');
        p.type      = p.type === 'text' ? 'password' : 'text';
        i.className = p.type === 'text' ? 'bi bi-eye-slash' : 'bi bi-eye';
    });

    @if($errors->any() && old('name') && !old('_method'))
        new bootstrap.Modal(document.getElementById('createUserModal')).show();
    @endif

    document.getElementById('createUserForm').addEventListener('submit', function () {
        const btn     = document.getElementById('createSubmitBtn');
        btn.disabled  = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Creating...';
    });

    document.getElementById('editIsActive').addEventListener('change', function () {
        updateEditStatusLabel(this.checked);
    });
});
</script>

@endsection