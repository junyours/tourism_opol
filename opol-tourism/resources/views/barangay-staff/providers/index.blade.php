@extends('layouts.app')

@section('title', 'Provider Approvals - Opol Tourism')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">

        {{-- Page Header --}}
        <div class="page-header-row mb-4">
            <div>
                <h2 class="fw-bold mb-0">Provider Approvals</h2>
                <p class="text-muted mb-0">Review and manage local provider accounts for your barangay</p>
            </div>
            <button class="archive-trigger-btn" id="archivedAccountsBtn"
                    data-bs-toggle="modal" data-bs-target="#archiveAccountsModal">
                <i class="bi bi-archive"></i> Archived Accounts
                @if($archivedProviderCount > 0)
                    <span class="archive-count-badge">{{ $archivedProviderCount }}</span>
                @endif
            </button>
        </div>

        {{-- Section Tabs — segregates account-level approval (User::
             approval_status, is this person allowed to be a provider at
             all) from service credential approval (Service::status, is
             THIS transportation service's vehicle/license/CR valid) —
             two genuinely different models/workflows kept visually
             separate rather than merged into one list. --}}
        <div class="section-tabs mb-4">
            <button type="button" class="section-tab-btn section-tab-active" id="accountsTabBtn" onclick="switchSection('accounts')">
                <i class="bi bi-person-badge"></i> Accounts
                @if($counts->pending > 0)
                    <span class="section-tab-badge">{{ $counts->pending }}</span>
                @endif
            </button>
            <button type="button" class="section-tab-btn" id="servicesTabBtn" onclick="switchSection('services')">
                <i class="bi bi-truck"></i> Services
                @if($serviceCounts->pending > 0)
                    <span class="section-tab-badge">{{ $serviceCounts->pending }}</span>
                @endif
            </button>
        </div>

        <div id="accountsSection">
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

        {{-- Filter Bar --}}
        <div class="filter-bar mb-3">
            <div class="search-wrap">
                <i class="bi bi-search search-icon"></i>
                <input type="text" id="accountSearch" class="search-input" placeholder="Search by name...">
                <button type="button" class="search-clear" id="accountSearchClear" style="display:none;"
                        onclick="clearClientSearch('accountSearch')">
                    <i class="bi bi-x"></i>
                </button>
            </div>
            <div class="status-pills" id="accountPills">
                <button class="pill-btn" onclick="filterAccounts('all')">All</button>
                <button class="pill-btn pill-active pill-pending" onclick="filterAccounts('pending')">
                    Pending <span class="pill-num">{{ $counts->pending }}</span>
                </button>
                <button class="pill-btn" onclick="filterAccounts('approved')">
                    Approved <span class="pill-num">{{ $counts->approved }}</span>
                </button>
                <button class="pill-btn" onclick="filterAccounts('rejected')">
                    Rejected <span class="pill-num">{{ $counts->rejected }}</span>
                </button>
            </div>
        </div>

        {{-- Accounts Table --}}
        <div class="approval-card">
            @if($accounts->isEmpty())
                <div class="empty-state">
                    <i class="bi bi-person-x"></i>
                    <p>No account submissions found.</p>
                </div>
            @else
            <div class="table-responsive">
                <table class="approval-table" id="accountsTable">
                    <thead>
                        <tr>
                            <th>Provider</th>
                            <th>Email</th>
                            <th>Contact Number</th>
                            <th class="col-submitted">Submitted</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($accounts as $account)
                        @php
                            $isPending  = $account->approval_status === 'pending';
                            $isApproved = $account->approval_status === 'approved';
                            $sc    = match($account->approval_status) { 'approved'=>'success','rejected'=>'danger',default=>'warning' };
                            $name  = $account->full_name ?? 'Unknown';
                            $email = $account->email ?? '—';
                            $phone = $account->phone ?? null;
                        @endphp
                        <tr class="{{ $isPending ? 'row-clickable' : '' }} acct-row"
                            data-status="{{ $account->approval_status }}"
                            data-name="{{ strtolower($name) }} {{ strtolower($email) }}"
                            @if($isPending) onclick="openModal('acctModal{{ $account->id }}')" @endif>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <div class="avatar-circle avatar-primary">{{ strtoupper(substr($name,0,1)) }}</div>
                                    <div><div class="row-title">{{ $name }}</div></div>
                                </div>
                            </td>
                            <td><div class="row-sub">{{ $email }}</div></td>
                            <td><div class="row-sub">{{ $phone ?? '—' }}</div></td>
                            <td class="col-submitted">
                                <span class="row-sub">{{ $account->created_at->format('M d, Y') }}</span>
                            </td>
                            <td>
                                <span class="status-badge status-{{ $sc }}">{{ ucfirst($account->approval_status) }}</span>
                                @if($account->approval_status === 'rejected' && $account->rejection_reason)
                                    <div class="reject-reason">{{ Str::limit($account->rejection_reason, 45) }}</div>
                                @endif
                            </td>
                            <td class="text-end" onclick="event.stopPropagation()">
                                <div class="action-group">
                                    @if($isPending)
                                        <span class="row-sub fst-italic">Click row to review</span>
                                    @elseif($isApproved)
                                        <button type="button" class="action-btn action-view"
                                                onclick="openModal('acctModal{{ $account->id }}')" title="View details">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                        <form method="POST" action="{{ route('barangay.approvals.accounts.archive', $account->id) }}"
                                              id="archiveAcctForm{{ $account->id }}">
                                            @csrf @method('PATCH')
                                            <button type="button" class="action-btn action-archive" title="Archive"
                                                    onclick="showArchivePopup('archiveAcctForm{{ $account->id }}', '{{ addslashes($name) }}')">
                                                <i class="bi bi-archive"></i>
                                            </button>
                                        </form>
                                    @else
                                        <button type="button" class="action-btn action-view"
                                                onclick="openModal('acctModal{{ $account->id }}')">
                                            <i class="bi bi-eye"></i> Review
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @include('barangay-staff.providers.modals.account-detail', [
                            'account'    => $account,
                            'isPending'  => $isPending,
                            'isApproved' => $isApproved,
                            'sc'         => $sc,
                            'name'       => $name,
                            'email'      => $email,
                            'phone'      => $phone,
                        ])
                        @endforeach
                    </tbody>
                </table>
                <div id="accountsEmpty" class="empty-state" style="display:none;">
                    <i class="bi bi-person-x"></i><p>No accounts found.</p>
                </div>
            </div>

            {{-- Pagination (10 per page, driven by the client-side filter/search) --}}
            <div id="accountsPagination" class="pagination-bar" style="display:none;">
                <div id="accountsPageInfo" class="pagination-info"></div>
                <div id="accountsPageBtns" class="pagination-btns"></div>
            </div>
            @endif
        </div>

        @include('barangay-staff.providers.modals.archived-accounts')

        </div>{{-- end #accountsSection --}}

        <div id="servicesSection" style="display:none;">
            {{-- Filter Bar --}}
            <div class="filter-bar mb-3">
                <div class="search-wrap">
                    <i class="bi bi-search search-icon"></i>
                    <input type="text" id="serviceSearch" class="search-input" placeholder="Search by service or provider...">
                    <button type="button" class="search-clear" id="serviceSearchClear" style="display:none;"
                            onclick="clearClientSearch('serviceSearch')">
                        <i class="bi bi-x"></i>
                    </button>
                </div>
                <div class="status-pills" id="servicePills">
                    <button class="pill-btn" onclick="filterServices('all')">All</button>
                    <button class="pill-btn pill-active pill-pending" onclick="filterServices('pending')">
                        Pending <span class="pill-num">{{ $serviceCounts->pending }}</span>
                    </button>
                    <button class="pill-btn" onclick="filterServices('approved')">
                        Approved <span class="pill-num">{{ $serviceCounts->approved }}</span>
                    </button>
                    <button class="pill-btn" onclick="filterServices('rejected')">
                        Rejected <span class="pill-num">{{ $serviceCounts->rejected }}</span>
                    </button>
                </div>
            </div>

            {{-- Services Table --}}
            <div class="approval-card">
                @if($services->isEmpty())
                    <div class="empty-state">
                        <i class="bi bi-truck"></i>
                        <p>No transportation service submissions found.</p>
                    </div>
                @else
                <div class="table-responsive">
                    <table class="approval-table" id="servicesTable">
                        <thead>
                            <tr>
                                <th>Service</th>
                                <th>Provider</th>
                                <th>Vehicle</th>
                                <th class="col-svc-submitted">Submitted</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($services as $service)
                            @php
                                $svcIsPending  = $service->status === 'pending';
                                $svcIsApproved = $service->status === 'approved';
                                $svcSc   = match($service->status) { 'approved'=>'success','rejected'=>'danger',default=>'warning' };
                                $svcName = $service->name ?? 'Unnamed Service';
                                $provName = $service->provider?->full_name ?? $service->provider_name ?? 'Unknown';
                                $vehicleLabels = ['motorcycle'=>'Motorcycle','tricycle'=>'Tricycle','van'=>'Van','jeep'=>'Jeep'];
                                $vehicleLabel  = $vehicleLabels[$service->vehicle_type] ?? '—';
                            @endphp
                            <tr class="{{ $svcIsPending ? 'row-clickable' : '' }} svc-row"
                                data-status="{{ $service->status }}"
                                data-name="{{ strtolower($svcName) }} {{ strtolower($provName) }}"
                                @if($svcIsPending) onclick="openModal('svcModal{{ $service->id }}')" @endif>
                                <td>
                                    <div class="row-title">{{ $svcName }}</div>
                                </td>
                                <td><div class="row-sub">{{ $provName }}</div></td>
                                <td><div class="row-sub">{{ $vehicleLabel }}</div></td>
                                <td class="col-svc-submitted">
                                    <span class="row-sub">{{ $service->updated_at->format('M d, Y') }}</span>
                                </td>
                                <td>
                                    <span class="status-badge status-{{ $svcSc }}">{{ ucfirst($service->status) }}</span>
                                    @if($service->status === 'rejected' && $service->rejection_reason)
                                        <div class="reject-reason">{{ Str::limit($service->rejection_reason, 45) }}</div>
                                    @endif
                                </td>
                                <td class="text-end" onclick="event.stopPropagation()">
                                    <div class="action-group">
                                        @if($svcIsPending)
                                            <span class="row-sub fst-italic">Click row to review</span>
                                        @else
                                            <button type="button" class="action-btn action-view"
                                                    onclick="openModal('svcModal{{ $service->id }}')">
                                                <i class="bi bi-eye"></i> View
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @include('barangay-staff.providers.modals.service-detail', [
                                'service'       => $service,
                                'isPending'     => $svcIsPending,
                                'isApproved'    => $svcIsApproved,
                                'sc'            => $svcSc,
                                'svcName'       => $svcName,
                                'provName'      => $provName,
                                'vehicleLabel'  => $vehicleLabel,
                            ])
                            @endforeach
                        </tbody>
                    </table>
                    <div id="servicesEmpty" class="empty-state" style="display:none;">
                        <i class="bi bi-truck"></i><p>No services found.</p>
                    </div>
                </div>

                {{-- Pagination (10 per page, driven by the client-side filter/search) --}}
                <div id="servicesPagination" class="pagination-bar" style="display:none;">
                    <div id="servicesPageInfo" class="pagination-info"></div>
                    <div id="servicesPageBtns" class="pagination-btns"></div>
                </div>
                @endif
            </div>
        </div>{{-- end #servicesSection --}}

    </div>
</div>

{{-- ARCHIVE CONFIRMATION POPUP --}}
<div id="archivePopupOverlay"
     style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,0.45);align-items:center;justify-content:center;">
    <div onclick="event.stopPropagation()"
         style="background:#fff;border-radius:16px;padding:28px 28px 20px;max-width:380px;width:90%;box-shadow:0 20px 60px rgba(0,0,0,0.2);text-align:center;">
        <div style="width:52px;height:52px;background:#faf5ff;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;">
            <i class="bi bi-archive" style="font-size:1.5rem;color:#7c3aed;"></i>
        </div>
        <h6 style="font-weight:700;color:#1e293b;margin-bottom:6px;">Archive this account?</h6>
        <p id="archivePopupMsg" style="font-size:0.875rem;color:#64748b;margin-bottom:20px;"></p>
        <div style="display:flex;gap:8px;justify-content:center;">
            <button onclick="closeArchivePopup()"
                    style="padding:9px 22px;border-radius:8px;border:1.5px solid #e2e8f0;background:#fff;color:#475569;font-weight:600;font-size:0.875rem;cursor:pointer;">
                Cancel
            </button>
            <button id="archivePopupConfirmBtn"
                    style="padding:9px 22px;border-radius:8px;border:none;background:#7c3aed;color:#fff;font-weight:600;font-size:0.875rem;cursor:pointer;">
                Archive
            </button>
        </div>
    </div>
</div>

<style>
.main-content { padding: 28px 24px; height: 100vh; overflow-y: auto; }
.section-tabs { display: flex; gap: 8px; border-bottom: 1.5px solid #e2e8f0; }
.section-tab-btn { display: inline-flex; align-items: center; gap: 7px; padding: 10px 18px; border: none; background: transparent; font-size: 0.9rem; font-weight: 600; color: #64748b; cursor: pointer; border-bottom: 2.5px solid transparent; margin-bottom: -1.5px; transition: all 0.15s; }
.section-tab-btn:hover { color: #334155; }
.section-tab-active { color: #0f172a; border-bottom-color: #0f172a; }
.section-tab-badge { background: #f59e0b; color: #fff; border-radius: 100px; padding: 1px 8px; font-size: 0.72rem; font-weight: 700; }
.page-header-row { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 1.5rem; }
.archive-trigger-btn { display: inline-flex; align-items: center; gap: 7px; padding: 8px 16px; border-radius: 10px; border: 1.5px solid #e2e8f0; background: #fff; font-size: 0.85rem; font-weight: 600; color: #64748b; cursor: pointer; transition: all 0.15s; position: relative; white-space: nowrap; }
.archive-trigger-btn:hover { border-color: #94a3b8; color: #334155; background: #f8fafc; }
.archive-count-badge { position: absolute; top: -7px; right: -7px; background: #ef4444; color: #fff; border-radius: 50%; width: 20px; height: 20px; font-size: 0.7rem; font-weight: 700; display: flex; align-items: center; justify-content: center; }
.filter-bar { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
.search-wrap { position: relative; width: 230px; }
.search-icon { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 0.85rem; pointer-events: none; }
.search-input { width: 100%; padding: 8px 32px; border: 1.5px solid #e2e8f0; border-radius: 8px; font-size: 0.875rem; background: #fff; outline: none; transition: border-color 0.15s; }
.search-input:focus { border-color: #0f172a; }
.search-clear { position: absolute; right: 8px; top: 50%; transform: translateY(-50%); background: none; border: none; color: #94a3b8; cursor: pointer; padding: 2px 4px; font-size: 1rem; line-height: 1; display: flex; align-items: center; border-radius: 4px; }
.search-clear:hover { color: #334155; }
.status-pills { display: flex; gap: 6px; }
.pill-btn { display: inline-flex; align-items: center; gap: 6px; padding: 7px 16px; border-radius: 100px; border: 1.5px solid #e2e8f0; background: #fff; font-size: 0.83rem; font-weight: 500; color: #64748b; cursor: pointer; transition: all 0.15s; }
.pill-btn:hover { border-color: #94a3b8; color: #334155; }
.pill-num { background: #f1f5f9; border-radius: 20px; padding: 1px 7px; font-size: 0.75rem; font-weight: 700; color: #64748b; }
.pill-active.pill-all      { background: #0f172a; border-color: #0f172a; color: #fff; }
.pill-active.pill-all .pill-num { background: rgba(255,255,255,0.2); color: #fff; }
.pill-active.pill-pending  { background: #fffbeb; border-color: #f59e0b; color: #92400e; }
.pill-active.pill-pending .pill-num  { background: #fde68a; color: #92400e; }
.pill-active.pill-approved { background: #f0fdf4; border-color: #22c55e; color: #14532d; }
.pill-active.pill-approved .pill-num { background: #bbf7d0; color: #14532d; }
.pill-active.pill-rejected { background: #fef2f2; border-color: #ef4444; color: #7f1d1d; }
.pill-active.pill-rejected .pill-num { background: #fecaca; color: #7f1d1d; }
.approval-card { background: #fff; border-radius: 14px; border: 1px solid #e2e8f0; overflow: hidden; }
.approval-table { width: 100%; border-collapse: collapse; }
.approval-table thead tr { border-bottom: 1px solid #e2e8f0; background: #f8fafc; }
.approval-table th { padding: 11px 16px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #94a3b8; }
.approval-table tbody tr { border-bottom: 1px solid #f1f5f9; transition: background 0.12s; }
.approval-table tbody tr:last-child { border-bottom: none; }
.approval-table tbody tr:hover { background: #f8fafc; }
.approval-table td { padding: 13px 16px; vertical-align: middle; }
.row-clickable { cursor: pointer; }
.row-clickable:hover { background: #f0f9ff !important; }
.row-clickable:hover .row-title { color: #0369a1; }
.avatar-circle { width: 38px; height: 38px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.9rem; flex-shrink: 0; }
.avatar-primary { background: #e0e7ff; color: #3730a3; }
.row-title { font-weight: 600; font-size: 0.9rem; color: #1e293b; }
.row-sub   { font-size: 0.8rem; color: #94a3b8; margin-top: 1px; }
.status-badge { display: inline-block; padding: 3px 11px; border-radius: 100px; font-size: 0.78rem; font-weight: 600; }
.status-success { background: #dcfce7; color: #14532d; }
.status-warning { background: #fef9c3; color: #78350f; }
.status-danger  { background: #fee2e2; color: #7f1d1d; }
.reject-reason  { font-size: 0.75rem; color: #ef4444; margin-top: 3px; max-width: 180px; }
.action-group { display: flex; align-items: center; justify-content: flex-end; gap: 6px; }
.action-btn { display: inline-flex; align-items: center; gap: 5px; padding: 6px 13px; border-radius: 8px; font-size: 0.82rem; font-weight: 600; cursor: pointer; border: 1.5px solid transparent; transition: all 0.15s; }
.action-view    { background: #f8fafc; border-color: #e2e8f0; color: #475569; }
.action-view:hover    { background: #f1f5f9; }
.action-archive { background: #faf5ff; border-color: #d8b4fe; color: #6b21a8; }
.action-archive:hover { background: #f3e8ff; }
.empty-state { text-align: center; padding: 3rem 1rem; color: #94a3b8; }
.empty-state i { font-size: 3rem; display: block; margin-bottom: 0.75rem; }
.empty-state p { margin: 0; font-size: 0.9rem; }

/* ── Pagination ── */
.pagination-bar { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding: 12px 16px; border-top: 1px solid #f1f5f9; background: #fff; }
.pagination-info { font-size: 0.8rem; color: #94a3b8; }
.pagination-btns { display: flex; align-items: center; gap: 4px; flex-wrap: wrap; }
.page-btn { min-width: 34px; height: 34px; padding: 0 10px; border-radius: 8px; border: 1.5px solid #e2e8f0; background: #fff; font-size: 0.82rem; font-weight: 600; color: #475569; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; transition: all 0.15s; }
.page-btn:hover:not(:disabled):not(.page-active) { border-color: #94a3b8; background: #f8fafc; }
.page-btn.page-active { background: #0f172a; border-color: #0f172a; color: #fff; cursor: default; }
.page-btn:disabled { opacity: 0.45; cursor: not-allowed; }
.page-ellipsis { padding: 0 4px; color: #94a3b8; font-size: 0.82rem; }
</style>

<script>
(function () {

    var PER_PAGE = 10;

    // ── Filter + pagination state ──────────────────────────────
    window._acctFilter = 'pending';
    var _acctSearch = '';
    var _acctPage   = 1;

    window.filterAccounts = function (status, keepPage) {
        window._acctFilter = status;
        var labels = ['all', 'pending', 'approved', 'rejected'];
        document.querySelectorAll('#accountPills .pill-btn').forEach(function (btn, i) {
            btn.className = 'pill-btn';
            if (labels[i] === status) btn.classList.add('pill-active', 'pill-' + status);
        });
        // Show Submitted column only on pending filter
        var showSubmitted = status === 'pending';
        document.querySelectorAll('.col-submitted').forEach(function (el) {
            el.style.display = showSubmitted ? '' : 'none';
        });
        if (!keepPage) _acctPage = 1;
        applyFilter();
    };

    function syncUrl() {
        var url = new URL(window.location);
        url.searchParams.set('filter', window._acctFilter);
        if (_acctPage > 1) url.searchParams.set('page', _acctPage);
        else url.searchParams.delete('page');
        window.history.replaceState({}, '', url);
    }

    function applyFilter() {
        var matched = [];
        document.querySelectorAll('.acct-row').forEach(function (row) {
            var show = (window._acctFilter === 'all' || row.dataset.status === window._acctFilter)
                    && (!_acctSearch || row.dataset.name.includes(_acctSearch));
            row.style.display = 'none';
            if (show) matched.push(row);
        });

        var total = matched.length;
        var pages = Math.max(1, Math.ceil(total / PER_PAGE));
        if (_acctPage > pages) _acctPage = pages;
        if (_acctPage < 1)     _acctPage = 1;

        var start = (_acctPage - 1) * PER_PAGE;
        matched.slice(start, start + PER_PAGE).forEach(function (row) {
            row.style.display = '';
        });

        var empty = document.getElementById('accountsEmpty');
        if (empty) empty.style.display = total === 0 ? '' : 'none';

        renderPagination(total, pages);
        syncUrl();
    }

    // ── Pagination UI ──────────────────────────────────────────
    function pageBtn(label, page, opts) {
        opts = opts || {};
        var cls = 'page-btn' + (opts.active ? ' page-active' : '');
        var dis = opts.disabled ? ' disabled' : '';
        return '<button type="button" class="' + cls + '"' + dis +
               ' onclick="goToAccountPage(' + page + ')">' + label + '</button>';
    }

    function pageList(current, pages) {
        // Show everything when short; otherwise first, last, and current ±1 with ellipses.
        if (pages <= 7) {
            var all = [];
            for (var i = 1; i <= pages; i++) all.push(i);
            return all;
        }
        var set = {};
        [1, pages, current - 1, current, current + 1].forEach(function (p) {
            if (p >= 1 && p <= pages) set[p] = true;
        });
        var nums = Object.keys(set).map(Number).sort(function (a, b) { return a - b; });
        var out = [];
        nums.forEach(function (n, idx) {
            if (idx > 0 && n - nums[idx - 1] > 1) out.push('…');
            out.push(n);
        });
        return out;
    }

    function renderPagination(total, pages) {
        var bar = document.getElementById('accountsPagination');
        if (!bar) return;
        if (total <= PER_PAGE) { bar.style.display = 'none'; return; }
        bar.style.display = '';

        var from = (_acctPage - 1) * PER_PAGE + 1;
        var to   = Math.min(_acctPage * PER_PAGE, total);
        document.getElementById('accountsPageInfo').textContent =
            'Showing ' + from + '–' + to + ' of ' + total;

        var html = pageBtn('<i class="bi bi-chevron-left"></i>', _acctPage - 1, { disabled: _acctPage === 1 });
        pageList(_acctPage, pages).forEach(function (p) {
            html += (p === '…')
                ? '<span class="page-ellipsis">…</span>'
                : pageBtn(p, p, { active: p === _acctPage });
        });
        html += pageBtn('<i class="bi bi-chevron-right"></i>', _acctPage + 1, { disabled: _acctPage === pages });
        document.getElementById('accountsPageBtns').innerHTML = html;
    }

    window.goToAccountPage = function (page) {
        _acctPage = page;
        applyFilter();
        var card = document.querySelector('.approval-card');
        if (card) card.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    // ── Search ─────────────────────────────────────────────────
    var searchEl = document.getElementById('accountSearch');
    if (searchEl) {
        searchEl.addEventListener('input', function () {
            _acctSearch = this.value.toLowerCase().trim();
            document.getElementById('accountSearchClear').style.display = _acctSearch ? '' : 'none';
            _acctPage = 1;
            applyFilter();
        });
    }

    window.clearClientSearch = function (inputId) {
        var el = document.getElementById(inputId);
        if (el) { el.value = ''; el.dispatchEvent(new Event('input')); }
    };

    // ── Init from URL ──────────────────────────────────────────
    var params     = new URLSearchParams(window.location.search);
    var initFilter = params.get('filter') || 'pending';
    _acctPage      = parseInt(params.get('page'), 10) || 1;
    // Hide Submitted column immediately before paint if not pending
    if (initFilter !== 'pending') {
        document.querySelectorAll('.col-submitted').forEach(function (el) {
            el.style.display = 'none';
        });
    }
    filterAccounts(initFilter, true);

    // ── Modal ──────────────────────────────────────────────────
    window.openModal = function (id) {
        var el = document.getElementById(id);
        if (el) bootstrap.Modal.getOrCreateInstance(el).show();
    };

    window.toggleReject = function (prefix, id) {
        var wrap    = document.getElementById('reject' + prefix + 'Wrap' + id);
        var main    = document.getElementById('main' + prefix + 'Actions' + id);
        var confirm = document.getElementById('reject' + prefix + 'Confirm' + id);
        var showing = wrap.style.display !== 'none';
        wrap.style.display    = showing ? 'none' : '';
        main.style.display    = showing ? ''     : 'none';
        confirm.style.display = showing ? 'none' : '';
    };

    window.submitForm = function (formId) {
        var f = document.getElementById(formId);
        if (f) f.submit();
    };

    // ── Archive popup ──────────────────────────────────────────
    var _archiveFormId = null;

    window.showArchivePopup = function (formId, name) {
        _archiveFormId = formId;
        document.getElementById('archivePopupMsg').textContent =
            'Are you sure you want to archive "' + name + '"? You can restore it later.';
        document.getElementById('archivePopupOverlay').style.display = 'flex';
        document.getElementById('archivePopupConfirmBtn').onclick = function () {
            var f = document.getElementById(_archiveFormId);
            if (f) f.submit();
        };
    };

    window.closeArchivePopup = function () {
        document.getElementById('archivePopupOverlay').style.display = 'none';
        _archiveFormId = null;
    };

    document.getElementById('archivePopupOverlay').addEventListener('click', function (e) {
        if (e.target === this) window.closeArchivePopup();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') window.closeArchivePopup();
    });

})();

// ── Section tab switching (Accounts / Services) ──────────────────
function switchSection(section) {
    document.getElementById('accountsSection').style.display = (section === 'accounts') ? '' : 'none';
    document.getElementById('servicesSection').style.display = (section === 'services') ? '' : 'none';
    document.getElementById('accountsTabBtn').classList.toggle('section-tab-active', section === 'accounts');
    document.getElementById('servicesTabBtn').classList.toggle('section-tab-active', section === 'services');
    // FIX: "Archived Accounts" is an accounts-only concept (services
    // archiving/restoring lives entirely in the provider's own mobile
    // app Listings tab, not here) — this button previously sat in the
    // page header outside both section divs, so it stayed visible on
    // the Services tab too. It now hides itself whenever Services is
    // the active section.
    var archiveBtn = document.getElementById('archivedAccountsBtn');
    if (archiveBtn) archiveBtn.style.display = (section === 'accounts') ? '' : 'none';
    var url = new URL(window.location);
    url.searchParams.set('section', section);
    window.history.replaceState({}, '', url);
}
(function () {
    var initSection = new URLSearchParams(window.location.search).get('section') || 'accounts';
    switchSection(initSection);
})();

// ── Services tab: filter + search + pagination ────────────────────
// Mirrors the accounts IIFE above exactly, scoped to the services
// table — kept as a fully separate, independent state (its own filter/
// search/page) rather than sharing variables with the accounts tab, so
// switching tabs never resets or interferes with the other tab's view.
(function () {

    var PER_PAGE = 10;
    window._svcFilter = 'pending';
    var _svcSearch = '';
    var _svcPage   = 1;

    window.filterServices = function (status, keepPage) {
        window._svcFilter = status;
        var labels = ['all', 'pending', 'approved', 'rejected'];
        document.querySelectorAll('#servicePills .pill-btn').forEach(function (btn, i) {
            btn.className = 'pill-btn';
            if (labels[i] === status) btn.classList.add('pill-active', 'pill-' + status);
        });
        var showSubmitted = status === 'pending';
        document.querySelectorAll('.col-svc-submitted').forEach(function (el) {
            el.style.display = showSubmitted ? '' : 'none';
        });
        if (!keepPage) _svcPage = 1;
        applyServiceFilter();
    };

    function applyServiceFilter() {
        var matched = [];
        document.querySelectorAll('.svc-row').forEach(function (row) {
            var show = (window._svcFilter === 'all' || row.dataset.status === window._svcFilter)
                    && (!_svcSearch || row.dataset.name.includes(_svcSearch));
            row.style.display = 'none';
            if (show) matched.push(row);
        });

        var total = matched.length;
        var pages = Math.max(1, Math.ceil(total / PER_PAGE));
        if (_svcPage > pages) _svcPage = pages;
        if (_svcPage < 1)     _svcPage = 1;

        var start = (_svcPage - 1) * PER_PAGE;
        matched.slice(start, start + PER_PAGE).forEach(function (row) {
            row.style.display = '';
        });

        var empty = document.getElementById('servicesEmpty');
        if (empty) empty.style.display = total === 0 ? '' : 'none';

        renderServicePagination(total, pages);
    }

    function svcPageBtn(label, page, opts) {
        opts = opts || {};
        var cls = 'page-btn' + (opts.active ? ' page-active' : '');
        var dis = opts.disabled ? ' disabled' : '';
        return '<button type="button" class="' + cls + '"' + dis +
               ' onclick="goToServicePage(' + page + ')">' + label + '</button>';
    }

    function svcPageList(current, pages) {
        if (pages <= 7) {
            var all = [];
            for (var i = 1; i <= pages; i++) all.push(i);
            return all;
        }
        var set = {};
        [1, pages, current - 1, current, current + 1].forEach(function (p) {
            if (p >= 1 && p <= pages) set[p] = true;
        });
        var nums = Object.keys(set).map(Number).sort(function (a, b) { return a - b; });
        var out = [];
        nums.forEach(function (n, idx) {
            if (idx > 0 && n - nums[idx - 1] > 1) out.push('…');
            out.push(n);
        });
        return out;
    }

    function renderServicePagination(total, pages) {
        var bar = document.getElementById('servicesPagination');
        if (!bar) return;
        if (total <= PER_PAGE) { bar.style.display = 'none'; return; }
        bar.style.display = '';

        var from = (_svcPage - 1) * PER_PAGE + 1;
        var to   = Math.min(_svcPage * PER_PAGE, total);
        document.getElementById('servicesPageInfo').textContent =
            'Showing ' + from + '–' + to + ' of ' + total;

        var html = svcPageBtn('<i class="bi bi-chevron-left"></i>', _svcPage - 1, { disabled: _svcPage === 1 });
        svcPageList(_svcPage, pages).forEach(function (p) {
            html += (p === '…')
                ? '<span class="page-ellipsis">…</span>'
                : svcPageBtn(p, p, { active: p === _svcPage });
        });
        html += svcPageBtn('<i class="bi bi-chevron-right"></i>', _svcPage + 1, { disabled: _svcPage === pages });
        document.getElementById('servicesPageBtns').innerHTML = html;
    }

    window.goToServicePage = function (page) {
        _svcPage = page;
        applyServiceFilter();
        var card = document.querySelector('#servicesSection .approval-card');
        if (card) card.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    var svcSearchEl = document.getElementById('serviceSearch');
    if (svcSearchEl) {
        svcSearchEl.addEventListener('input', function () {
            _svcSearch = this.value.toLowerCase().trim();
            document.getElementById('serviceSearchClear').style.display = _svcSearch ? '' : 'none';
            _svcPage = 1;
            applyServiceFilter();
        });
    }

    // Initial render — same default (pending) as the accounts tab.
    if (document.getElementById('servicesTable')) {
        filterServices('pending', true);
    }

})();
</script>

@endsection