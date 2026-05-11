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
            <button class="archive-trigger-btn"
                    data-bs-toggle="modal" data-bs-target="#archiveAccountsModal">
                <i class="bi bi-archive"></i> Archived Accounts
                @if($archivedProviderCount > 0)
                    <span class="archive-count-badge">{{ $archivedProviderCount }}</span>
                @endif
            </button>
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
            @endif
        </div>

        @include('barangay-staff.providers.modals.archived-accounts')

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
</style>

<script>
(function () {

    // ── Filter ─────────────────────────────────────────────────
    window._acctFilter = 'pending';
    var _acctSearch = '';

    window.filterAccounts = function (status) {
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
        var url = new URL(window.location);
        url.searchParams.set('filter', status);
        window.history.replaceState({}, '', url);
        applyFilter();
    };

    function applyFilter() {
        var visible = 0;
        document.querySelectorAll('.acct-row').forEach(function (row) {
            var show = (window._acctFilter === 'all' || row.dataset.status === window._acctFilter)
                    && (!_acctSearch || row.dataset.name.includes(_acctSearch));
            row.style.display = show ? '' : 'none';
            if (show) visible++;
        });
        var empty = document.getElementById('accountsEmpty');
        if (empty) empty.style.display = visible === 0 ? '' : 'none';
    }

    // ── Search ─────────────────────────────────────────────────
    var searchEl = document.getElementById('accountSearch');
    if (searchEl) {
        searchEl.addEventListener('input', function () {
            _acctSearch = this.value.toLowerCase().trim();
            document.getElementById('accountSearchClear').style.display = _acctSearch ? '' : 'none';
            applyFilter();
        });
    }

    window.clearClientSearch = function (inputId) {
        var el = document.getElementById(inputId);
        if (el) { el.value = ''; el.dispatchEvent(new Event('input')); }
    };

    // ── Init from URL ──────────────────────────────────────────
    var initFilter = new URLSearchParams(window.location.search).get('filter') || 'pending';
    // Hide Submitted column immediately before paint if not pending
    if (initFilter !== 'pending') {
        document.querySelectorAll('.col-submitted').forEach(function (el) {
            el.style.display = 'none';
        });
    }
    filterAccounts(initFilter);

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
</script>

@endsection