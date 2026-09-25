@extends('layouts.app')

@section('title', 'Tour Guide Bookings - Admin')

@push('styles')
<style>
:root {
    --red:       #b91c1c;
    --red-dark:  #7f1d1d;
    --red-mid:   #dc2626;
    --red-light: #fef2f2;
    --white:     #ffffff;
    --off-white: #f5f5f7;
    --border:    #e8e8ed;
    --ink:       #18181b;
    --ink-2:     #52525b;
    --ink-3:     #a1a1aa;
    --success:   #16a34a;
    --amber:     #d97706;
    --amber-light: #fffbeb;
    --amber-border: #fde68a;
    --blue:      #2563eb;
    --purple:    #7c3aed;
    --card-r:    14px;
}
/* FIX: .main-content is a flex child of .d-flex (flex-grow-1) — flex
   items default to min-width:auto, meaning they refuse to shrink below
   their content's natural width unless told otherwise. With a wide
   table inside, that meant .main-content (and the whole page) grew to
   fit the table, causing a page-level horizontal scroll — visible
   below the sidebar itself, not contained to the table area. min-width:0
   lets this column actually shrink to the available space, so the
   .table-scroll wrapper (see below) is what handles the overflow
   instead of the whole page. overflow-x:hidden is a safety net in case
   anything else ever tries to push width the same way.
*/
.main-content { background: var(--off-white) !important; padding: 20px 16px 48px !important; min-width: 0; overflow-x: hidden; }

.page-head { display:flex; align-items:center; justify-content:space-between; margin-bottom:20px; flex-wrap:wrap; gap:10px; }
.page-head h4 { font-size:1.15rem; font-weight:800; color:var(--ink); margin:0; }
.page-head p  { font-size:.74rem; color:var(--ink-3); margin:2px 0 0; }

/* ── Status stat cards ── */
.stat-row { display:grid; grid-template-columns:repeat(5,1fr); gap:10px; margin-bottom:16px; }
.stat-card { background:var(--white); border-radius:var(--card-r); border:1px solid var(--border); padding:12px 14px; display:flex; align-items:center; gap:10px; cursor:pointer; transition:all .15s; text-decoration:none; }
.stat-card:hover { transform:translateY(-2px); box-shadow:0 4px 14px rgba(0,0,0,.08); text-decoration:none; }
.stat-card.active { border-color:var(--red); background:var(--red-light); }
.stat-icon { width:34px; height:34px; border-radius:9px; display:flex; align-items:center; justify-content:center; font-size:14px; flex-shrink:0; }
.stat-icon.all  { background:var(--off-white); color:var(--ink-3); }
.stat-icon.new  { background:#dcfce7; color:var(--success); }
.stat-icon.acc  { background:rgba(37,99,235,.1); color:var(--blue); }
.stat-icon.done { background:rgba(124,58,237,.1); color:var(--purple); }
.stat-icon.arch { background:var(--off-white); color:var(--ink-2); }
.type-tab.reassign-tab { border-color:var(--amber-border); color:var(--amber); background:var(--amber-light); }
.type-tab.reassign-tab:hover { border-color:var(--amber); background:#fef3c7; color:var(--amber); }
.type-tab.reassign-tab.active { background:var(--amber); border-color:var(--amber); color:#fff; }
.type-tab.reassign-tab .tab-count { background:rgba(217,119,6,.14); color:var(--amber); }
.type-tab.reassign-tab.active .tab-count { background:rgba(255,255,255,.25); color:#fff; }
.stat-val { font-size:1.3rem; font-weight:900; color:var(--ink); line-height:1; }
.stat-lbl { font-size:.6rem; font-weight:700; color:var(--ink-3); text-transform:uppercase; letter-spacing:.5px; margin-top:2px; }

/* ── Type / status tabs ── */
.filter-group-label { font-size:.63rem; font-weight:800; color:var(--ink-3); text-transform:uppercase; letter-spacing:.6px; margin:0 0 6px 2px; display:flex; align-items:center; gap:5px; }
.type-tabs { display:flex; gap:6px; margin-bottom:16px; flex-wrap:wrap; }
.status-tabs { margin-bottom:16px; }
.type-tab { display:inline-flex; align-items:center; gap:5px; padding:6px 16px; border-radius:999px; font-size:.74rem; font-weight:700; border:1.5px solid var(--border); background:var(--white); color:var(--ink-3); cursor:pointer; text-decoration:none; transition:all .12s; }
.type-tab:hover { border-color:var(--red); color:var(--red); background:var(--red-light); text-decoration:none; }
.type-tab.active { background:var(--red); border-color:var(--red); color:#fff; }
.type-tab .tab-count { background:rgba(255,255,255,.25); border-radius:999px; padding:1px 7px; font-size:.65rem; }
.type-tab:not(.active) .tab-count { background:var(--off-white); color:var(--ink-3); }

/* ── Search ── */
.search-bar { display:flex; align-items:center; gap:10px; margin-bottom:16px; }
.search-input-wrap { flex:1; position:relative; }
.search-input-wrap i { position:absolute; left:12px; top:50%; transform:translateY(-50%); color:var(--ink-3); font-size:.82rem; }
.search-input { width:100%; border:1.5px solid var(--border); border-radius:999px; padding:8px 14px 8px 34px; font-size:.8rem; color:var(--ink); outline:none; background:var(--white); }
.search-input:focus { border-color:var(--red); }

/* ── Table ── */
.table-card { background:var(--white); border-radius:var(--card-r); border:1px solid var(--border); overflow:hidden; box-shadow:0 1px 5px rgba(0,0,0,.04); }
/* FIX: previously the <table> sat directly inside .table-card, which
   itself has overflow:hidden (needed so the table header's background
   respects the card's own rounded corners). With no scrollable
   container anywhere, a table wider than the viewport had nowhere to
   scroll — its overflow was silently clipped/cut off instead. This
   wrapper carries its own overflow-x:auto so ONLY the table area
   scrolls horizontally when needed, while .table-card's rounded-corner
   clipping (and the pagination footer below the table) stay
   unaffected. */
.table-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; }
/* FIX: width:100% previously forced this table to always fit exactly
   within its container, regardless of column count — meaning it never
   actually got wide enough to overflow the .table-scroll wrapper, so
   there was nothing to scroll to. The browser squeezed every column to
   fit instead, and the last column (Actions, with the CRUD buttons)
   got squeezed down to nothing. min-width forces the table to keep a
   comfortable natural width; .table-scroll's overflow-x:auto now has
   real overflow to actually scroll through when the viewport is
   narrower than this. */
.table-card table { min-width: 1050px; width: max-content; border-collapse:collapse; }
.table-card th { font-size:.63rem; font-weight:700; color:var(--ink-3); text-transform:uppercase; letter-spacing:.5px; padding:8px 9px; background:var(--off-white); border-bottom:1px solid var(--border); text-align:left; white-space:nowrap; }
.table-card td { font-size:.78rem; color:var(--ink); padding:8px 9px; border-bottom:1px solid var(--border); vertical-align:middle; }
.table-card tr:last-child td { border-bottom:none; }
.table-card tr:hover td { background:var(--red-light); }
.table-card tr.reassign-row td { background:rgba(217,119,6,.04); }
.table-card tr.archived-row td { opacity:.6; }

/* ── Badges ── */
.badge { display:inline-flex; align-items:center; gap:4px; padding:3px 10px; border-radius:999px; font-size:.67rem; font-weight:700; white-space:nowrap; }
.badge-paid      { background:#dcfce7; color:#15803d; }
.badge-accepted  { background:rgba(37,99,235,.1); color:var(--blue); }
.badge-reassign  { background:#fef3c7; color:var(--amber); }
.badge-completed { background:rgba(124,58,237,.1); color:var(--purple); }
.badge-pending   { background:#fef9c3; color:#b45309; }
.badge-cancelled { background:var(--off-white); color:var(--ink-3); }
.badge-confirming{ background:#fef9c3; color:#b45309; }
.badge-archived  { background:var(--off-white); color:var(--ink-3); border:1px solid var(--border); }
.type-badge { display:inline-flex; align-items:center; gap:3px; padding:2px 8px; border-radius:999px; font-size:.62rem; font-weight:700; }
.type-package { background:rgba(37,99,235,.08); color:var(--blue); }
.type-custom  { background:rgba(124,58,237,.08); color:var(--purple); }
.type-service { background:rgba(22,163,74,.08); color:var(--success); }

/* ── Countdown timer (auto-cancel, service_only pending only) ── */
.timer-chip {
    display:inline-flex; align-items:center; gap:4px;
    padding:2px 8px; border-radius:999px; font-size:.63rem; font-weight:700;
    background:#fffbeb; color:#b45309; border:1px solid #fde68a;
    margin-top:3px; white-space:nowrap;
}
.timer-chip.timer-urgent { background:var(--red-light); color:var(--red); border-color:#fecaca; }

/* ── Icon-only action buttons ── */
.btn-icon { display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border-radius:9px; border:1.5px solid var(--border); background:var(--white); color:var(--ink-2); cursor:pointer; transition:all .12s; font-size:.82rem; position:relative; }
.btn-icon:hover { transform:translateY(-1px); }
.btn-icon.icon-view    { color:var(--ink-2); }
.btn-icon.icon-view:hover    { border-color:var(--ink-2); background:var(--off-white); }
.btn-icon.icon-approve { color:#15803d; }
.btn-icon.icon-approve:hover { background:#dcfce7; border-color:#bbf7d0; }
.btn-icon.icon-archive  { color:var(--red); }
.btn-icon.icon-archive:hover  { background:var(--red-light); border-color:#fecaca; }
.btn-icon.icon-restore  { color:var(--blue); }
.btn-icon.icon-restore:hover  { background:rgba(37,99,235,.08); border-color:rgba(37,99,235,.3); }

/* ── Timestamps ── */
.ts-tour { font-size:.72rem; font-weight:700; color:var(--ink); }
.ts-time { font-size:.67rem; color:var(--blue); font-weight:600; }
.ts-sub  { font-size:.63rem; color:var(--ink-3); }

/* ── Booking / payment ref columns ── */
.ref-hint { font-weight:600; color:var(--ink-3); cursor:default; display:inline-flex; align-items:center; gap:5px; font-size:.72rem; }
/* Truncates long text with an ellipsis rather than letting it stretch
   the column — paired with a title="..." attribute on the same
   element in the HTML, which shows the full text as a native browser
   tooltip on hover, no JS needed. */
.truncate-cell { max-width: 150px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

/* ── Modals ── */
.modal-bd { position:fixed; inset:0; background:rgba(0,0,0,.5); backdrop-filter:blur(4px); z-index:9999; display:none; align-items:center; justify-content:center; padding:20px; }
.modal-bd.open { display:flex; }
.modal-box { background:var(--white); border-radius:18px; width:100%; max-width:500px; overflow:hidden; box-shadow:0 24px 64px rgba(0,0,0,.2); animation:mIn .2s ease; max-height:90vh; overflow-y:auto; }
/* Wider than the default modal, but deliberately capped — just enough
   to comfortably fit this modal's content (which is denser than the
   others, especially with the per-service breakdown) without becoming
   an oversized, mostly-empty box on larger screens. Taller max-height
   too, paired with the more compact .view-* spacing below, so the
   typical booking fits without needing to scroll at all — the
   overflow-y stays only as a safety net for unusually long content
   (many services, a long rejection reason, etc.), not the expected case. */
#viewModal .modal-box { max-width:640px; max-height:95vh; }
#viewModal .modal-body { padding:16px 20px; }
@keyframes mIn { from{transform:scale(.95) translateY(10px);opacity:0} to{transform:scale(1) translateY(0);opacity:1} }
/* FIX: Bootstrap's own built-in .modal-header class defaults to
   display:flex (row direction) — since this file reuses that exact
   class name, that flex behavior was forcing the h5 title and p
   subtitle onto the same line side-by-side, regardless of setting
   display:block on the children themselves (flex items don't respect
   their own display property once inside a flex container; the
   container's direction wins). Explicitly overriding display:block
   here, on the container itself, is what actually stacks them. */
.modal-header { display:block; background:var(--white); padding:20px 24px; border-bottom:1px solid var(--border); }
.modal-header h5 { display:block; font-size:1.05rem; font-weight:800; color:var(--ink); margin:0 0 4px; line-height:1.3; }
.modal-header h5 i { color:var(--red); }
.modal-header p  { display:block; font-size:.8rem; color:var(--ink-3); margin:0; line-height:1.4; }
.modal-body   { padding:20px; }
.modal-footer { padding:14px 20px; border-top:1px solid var(--border); display:flex; gap:8px; justify-content:flex-end; }
.guide-option { display:flex; align-items:center; gap:10px; padding:10px 12px; border-radius:10px; border:1.5px solid var(--border); margin-bottom:8px; cursor:pointer; transition:all .12s; }
.guide-option:hover { border-color:var(--red); background:var(--red-light); }
.guide-option.selected { border-color:var(--red); background:var(--red-light); }
.guide-option input[type=radio] { accent-color:var(--red); width:16px; height:16px; flex-shrink:0; }
.guide-name { font-size:.82rem; font-weight:700; color:var(--ink); }
.guide-meta { font-size:.7rem; color:var(--ink-3); margin-top:1px; }
.reason-box { background:var(--amber-light); border:1px solid var(--amber-border); border-radius:10px; padding:10px 12px; margin-bottom:14px; font-size:.75rem; color:#92400e; }
.reason-box strong { display:block; margin-bottom:2px; }
.guide-availability-note { font-size:.72rem; color:var(--ink-3); margin-bottom:10px; display:flex; align-items:center; gap:6px; }

/* ── Spinner + top loading bar (processing feedback) ── */
.spinner-ring {
    width:14px; height:14px;
    border:2px solid rgba(0,0,0,.15);
    border-top-color: currentColor;
    border-radius:50%;
    display:inline-block;
    vertical-align:middle;
    animation: spin-ring .6s linear infinite;
    flex-shrink:0;
}
@keyframes spin-ring { to { transform: rotate(360deg); } }

#pageLoadingBar {
    position:fixed; top:0; left:0; height:3px; width:0%;
    background:linear-gradient(90deg, var(--red), var(--amber));
    z-index:100000;
    box-shadow:0 0 8px rgba(185,28,28,.6);
    transition:width .25s ease, opacity .3s ease .15s;
    opacity:0;
}
#pageLoadingBar.active {
    opacity:1;
    width:75%;
    transition:width 5s cubic-bezier(0.1,0.7,0.7,1), opacity .2s ease;
}

/* ── View modal ── */
.view-row { display:flex; gap:12px; }
.view-section { margin-bottom:11px; }
.view-label { font-size:.6rem; font-weight:700; color:var(--ink-3); text-transform:uppercase; letter-spacing:.5px; margin-bottom:2px; }
.view-value { font-size:.82rem; font-weight:700; color:var(--ink); }
.view-sub { font-size:.7rem; color:var(--ink-3); margin-top:1px; }

/* ── Confirm modal (replaces native confirm() dialogs) ── */
.modal-sm { background:var(--white); border-radius:18px; width:100%; max-width:400px; overflow:hidden; box-shadow:0 24px 64px rgba(0,0,0,.2); animation:mIn .2s ease; padding:30px 26px 24px; text-align:center; }
.confirm-icon-wrap { width:58px; height:58px; border-radius:50%; display:flex; align-items:center; justify-content:center; margin:0 auto 16px; font-size:1.5rem; }
.confirm-title { font-size:1.05rem; font-weight:800; color:var(--ink); margin:0 0 8px; }
.confirm-message { font-size:.82rem; color:var(--ink-3); line-height:1.55; margin:0 0 22px; }
.confirm-actions { display:flex; gap:10px; }
.confirm-actions button { flex:1; border-radius:999px; padding:11px 16px; font-size:.82rem; font-weight:700; border:none; cursor:pointer; transition:all .12s; }
.confirm-btn-cancel { background:var(--off-white); color:var(--ink-2); border:1.5px solid var(--border) !important; }
.confirm-btn-cancel:hover { background:var(--border); }
.confirm-btn-action:hover { filter:brightness(0.92); }

@media(max-width:1300px) { .stat-row{grid-template-columns:repeat(3,1fr)} }
@media(max-width:700px)  { .stat-row{grid-template-columns:repeat(2,1fr)} }
</style>
@endpush

@section('content')
<div id="pageLoadingBar"></div>
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">

        <div class="page-head">
            <div>
                <h4><i class="bi bi-calendar-check me-2" style="color:var(--red);"></i>Tour Guide Bookings</h4>
                <p>Manage all tour bookings · approve, complete, reassign, archive</p>
            </div>
        </div>

        @if(session('success'))
        <div class="alert alert-success d-flex align-items-center gap-2 mb-3" style="border-radius:10px;font-size:.82rem;">
            <i class="bi bi-check-circle-fill"></i> {{ session('success') }}
        </div>
        @endif
        @if(session('error'))
        <div class="alert alert-danger d-flex align-items-center gap-2 mb-3" style="border-radius:10px;font-size:.82rem;">
            <i class="bi bi-exclamation-circle-fill"></i> {{ session('error') }}
        </div>
        @endif


        {{-- Booking type tabs — filters by booking_type only, status is preserved --}}
        <div class="filter-group-label"><i class="bi bi-funnel"></i> Type</div>
        <div class="type-tabs">
            <a href="{{ request()->fullUrlWithQuery(['type'=>'all','status'=>$status]) }}"
               class="type-tab {{ $type==='all' ?'active':'' }}">
                <i class="bi bi-grid"></i> All Types
            </a>
            <a href="{{ request()->fullUrlWithQuery(['type'=>'package','status'=>$status]) }}"
               class="type-tab {{ $type==='package' ?'active':'' }}">
                <i class="bi bi-box-seam"></i> Package
            </a>
            <a href="{{ request()->fullUrlWithQuery(['type'=>'custom','status'=>$status]) }}"
               class="type-tab {{ $type==='custom' ?'active':'' }}">
                <i class="bi bi-map"></i> Custom Tour
            </a>
            <a href="{{ request()->fullUrlWithQuery(['type'=>'service_only','status'=>$status]) }}"
               class="type-tab {{ $type==='service_only' ?'active':'' }}">
                <i class="bi bi-tools"></i> Service Only
            </a>
        </div>

        {{-- Secondary status filter — filters by status only, type is preserved --}}
        <div class="filter-group-label"><i class="bi bi-funnel"></i> Status</div>
        <div class="type-tabs status-tabs">
            <a href="{{ request()->fullUrlWithQuery(['status'=>'all','type'=>$type]) }}"
               class="type-tab {{ $status==='all' ?'active':'' }}">
                <i class="bi bi-list-ul"></i> All Statuses
                <span class="tab-count">{{ $counts['all'] }}</span>
            </a>
            <a href="{{ request()->fullUrlWithQuery(['status'=>'pending','type'=>$type]) }}"
               class="type-tab {{ $status==='pending' ?'active':'' }}">
                <i class="bi bi-hourglass-split"></i> Pending
                <span class="tab-count">{{ $counts['pending'] }}</span>
            </a>
            <a href="{{ request()->fullUrlWithQuery(['status'=>'paid','type'=>$type]) }}"
               class="type-tab {{ $status==='paid' ?'active':'' }}">
                <i class="bi bi-cash-coin"></i> Paid
                <span class="tab-count">{{ $counts['paid'] }}</span>
            </a>
            @if($type === 'service_only')
            <a href="{{ request()->fullUrlWithQuery(['status'=>'approved','type'=>$type]) }}"
               class="type-tab {{ $status==='approved' ?'active':'' }}">
                <i class="bi bi-check-circle"></i> Approved
                <span class="tab-count">{{ $counts['approved'] }}</span>
            </a>
            @else
            <a href="{{ request()->fullUrlWithQuery(['status'=>'accepted','type'=>$type]) }}"
               class="type-tab {{ $status==='accepted' ?'active':'' }}">
                <i class="bi bi-check-circle"></i> Accepted
                <span class="tab-count">{{ $counts['accepted'] }}</span>
            </a>
            @endif
            <a href="{{ request()->fullUrlWithQuery(['status'=>'rejected','type'=>$type]) }}"
               class="type-tab {{ $type !== 'service_only' ? 'reassign-tab' : '' }} {{ $status==='rejected' ?'active':'' }}">
                @if($type === 'service_only')
                <i class="bi bi-x-circle"></i> Rejected
                @else
                <i class="bi bi-arrow-repeat"></i> Reassigning
                @endif
                <span class="tab-count">{{ $counts['rejected'] }}</span>
            </a>
            <a href="{{ request()->fullUrlWithQuery(['status'=>'cancelled','type'=>$type]) }}"
               class="type-tab {{ $status==='cancelled' ?'active':'' }}">
                <i class="bi bi-slash-circle"></i> Cancelled
                <span class="tab-count">{{ $counts['cancelled'] ?? 0 }}</span>
            </a>
            <a href="{{ request()->fullUrlWithQuery(['status'=>'completed','type'=>$type]) }}"
               class="type-tab {{ $status==='completed' ?'active':'' }}">
                <i class="bi bi-trophy"></i> Completed
                <span class="tab-count">{{ $counts['completed'] }}</span>
            </a>
            <a href="{{ request()->fullUrlWithQuery(['status'=>'archived','type'=>$type]) }}"
               class="type-tab {{ $status==='archived' ?'active':'' }}">
                <i class="bi bi-archive"></i> Archived
                <span class="tab-count">{{ $counts['archived'] }}</span>
            </a>
        </div>

        {{-- Search --}}
        <form method="GET" action="{{ route('admin.tour-guide-bookings.index') }}" class="search-bar">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="hidden" name="type"   value="{{ $type }}">
            <div class="search-input-wrap">
                <i class="bi bi-search"></i>
                <input type="text" name="search" class="search-input"
                    placeholder="Search by tourist, guide, booking ref, or payment ref..."
                    value="{{ $search }}">
            </div>
            <button type="submit" class="btn-sm btn-primary" style="border-radius:999px;padding:8px 16px;border:none;background:var(--red);color:#fff;font-size:.78rem;font-weight:700;display:inline-flex;align-items:center;gap:5px;">
                <i class="bi bi-search"></i> Search
            </button>
            @if($search)
            <a href="{{ route('admin.tour-guide-bookings.index', ['status'=>$status,'type'=>$type]) }}" style="border-radius:999px;padding:8px 16px;border:1.5px solid var(--border);color:var(--ink-2);font-size:.78rem;font-weight:700;text-decoration:none;display:inline-flex;align-items:center;gap:5px;">
                <i class="bi bi-x"></i> Clear
            </a>
            @endif
        </form>

        {{-- Table --}}
        <div class="table-card">
            <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Tourist</th>
                        <th>Booking</th>
                        @if($type !== 'service_only')
                        <th>Guide</th>
                        @endif
                        <th>Tour Date</th>
                        <th>Submitted</th>
                        <th>Pax</th>
                        <th>Total</th>
                        <th>Booking Ref #</th>
                        <th>Payment Ref #</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($bookings as $booking)
                    @php
                        // Payment transaction reference to display/search on
                        // this row — prefer the human-facing payment_reference,
                        // fall back to the PayMongo link id if that's all we
                        // have. Can be null/empty for unpaid bookings.
                        $paymentRef = $booking->payment_reference ?? $booking->paymongo_link_id;
                    @endphp
                    <tr class="{{ ($booking->status === 'rejected' && $booking->booking_type !== 'service_only') ? 'reassign-row' : '' }} {{ $booking->is_archived ? 'archived-row' : '' }}">
                        <td>
                            <div class="truncate-cell" style="font-weight:700;" title="{{ $booking->tourist?->full_name ?? '—' }}">{{ $booking->tourist?->full_name ?? '—' }}</div>
                        </td>
                        <td>
                            {{-- Type badge --}}
                            @php
                                $typeCls = match($booking->booking_type) {
                                    'package'      => 'type-package',
                                    'custom'       => 'type-custom',
                                    'service_only' => 'type-service',
                                    default        => 'type-package',
                                };
                                $typeIcon = match($booking->booking_type) {
                                    'package'      => 'box-seam',
                                    'custom'       => 'map',
                                    'service_only' => 'tools',
                                    default        => 'box-seam',
                                };
                                $typeLabel = match($booking->booking_type) {
                                    'package'      => 'Package',
                                    'custom'       => 'Custom Tour',
                                    'service_only' => 'Service Only',
                                    default        => ucfirst($booking->booking_type),
                                };
                            @endphp
                            <span class="type-badge {{ $typeCls }}">
                                <i class="bi bi-{{ $typeIcon }}"></i> {{ $typeLabel }}
                            </span>
                            @php
                                // FIX: meeting_point was previously shown
                                // raw — fine for an actual plain-text
                                // meeting point (package/custom bookings),
                                // but for service_only transportation
                                // bookings this column now stores the
                                // route as a JSON string instead (see
                                // ServiceOnlyBookingController). Showing
                                // that raw JSON string forced this
                                // column far wider than every other row
                                // needed, since all cells in one column
                                // share the same width. Detect it and
                                // show a short, clean summary instead.
                                $meetingDisplay = null;
                                if ($booking->meeting_point) {
                                    $decoded = json_decode($booking->meeting_point, true);
                                    if (is_array($decoded) && isset($decoded['distance_km'])) {
                                        $meetingDisplay = number_format($decoded['distance_km'], 1) . ' km route';
                                    } else {
                                        $meetingDisplay = $booking->meeting_point;
                                    }
                                }
                                // Same reasoning as the km route summary above,
                                // just for accommodation's own equivalent detail
                                // — how many nights, rather than nothing at all.
                                // Only computed when there's an actual
                                // accommodation service in this booking (checked
                                // via $serviceDetails above), since booking_date/
                                // end_date alone can't distinguish "no accommodation
                                // at all" from "a transport-only booking that
                                // happens to have an end_date for other reasons".
                                $nightsDisplay = null;
                                if ($booking->booking_type === 'service_only' && $booking->end_date) {
                                    $hasAccommodation = \App\Models\Service::whereIn('id', $booking->services ?? [])
                                        ->whereNull('base_fare')->whereNull('price_per_km')->exists();
                                    if ($hasAccommodation) {
                                        $nights = max(1, \Carbon\Carbon::parse($booking->booking_date)->diffInDays(\Carbon\Carbon::parse($booking->end_date)));
                                        $nightsDisplay = $nights . ' night' . ($nights !== 1 ? 's' : '');
                                    }
                                }
                            @endphp
                            @if($meetingDisplay)
                            <div class="ts-sub truncate-cell" style="margin-top:2px;" title="{{ $meetingDisplay }}">
                                <i class="bi bi-geo-alt me-1"></i>{{ $meetingDisplay }}
                            </div>
                            @endif
                            @if($nightsDisplay)
                            <div class="ts-sub truncate-cell" style="margin-top:2px;" title="{{ $nightsDisplay }}">
                                <i class="bi bi-moon-stars me-1"></i>{{ $nightsDisplay }}
                            </div>
                            @endif
                            @if($booking->booking_type === 'custom' && !empty($booking->spot_ids))
                            <div class="ts-sub" style="margin-top:2px;">
                                <i class="bi bi-pin-map me-1"></i>{{ count($booking->spot_ids) }} spot(s)
                            </div>
                            @endif
                            {{-- Auto-cancel countdown — service_only pending only.
                                 Deadline is created_at + 12h, computed here in PHP
                                 (Carbon) so the client just reads a fixed timestamp. --}}
                            @if($booking->booking_type === 'service_only' && $booking->status === 'pending')
                            <div class="timer-chip" data-deadline="{{ \Carbon\Carbon::parse($booking->created_at)->addHours(12)->toIso8601String() }}">
                                <i class="bi bi-hourglass-split"></i> <span class="timer-text">—</span>
                            </div>
                            @endif
                        </td>
                        @if($type !== 'service_only')
                        <td>
                            @if($booking->tourGuide)
                                <div class="truncate-cell" style="font-weight:600;" title="{{ $booking->tourGuide->full_name }}">{{ $booking->tourGuide->full_name }}</div>
                            @elseif($booking->booking_type === 'service_only')
                                <span style="color:var(--ink-3);">—</span>
                            @else
                                <span style="color:var(--ink-3);">No guide assigned</span>
                            @endif
                        </td>
                        @endif
                        <td>
                            <div class="ts-tour">
                                {{ \Carbon\Carbon::parse($booking->booking_date)->format('M d, Y') }}
                            </div>
                        </td>
                        <td>
                            <div class="ts-sub">{{ \Carbon\Carbon::parse($booking->created_at)->format('M d, Y') }}</div>
                            <div class="ts-sub">{{ \Carbon\Carbon::parse($booking->created_at)->diffForHumans() }}</div>
                        </td>
                        <td>{{ $booking->group_size }} pax</td>
                        <td style="font-weight:700;color:var(--red);">
                            ₱{{ number_format($booking->total_price, 2) }}
                        </td>
                        <td>
                            <span class="ref-hint" title="{{ $booking->id }}">
                                <i class="bi bi-bookmark"></i>…{{ Str::substr($booking->id, -5) }}
                            </span>
                        </td>
                        <td>
                            @if($paymentRef)
                            <span class="ref-hint" title="{{ $paymentRef }}">
                                <i class="bi bi-receipt"></i>…{{ Str::substr($paymentRef, -5) }}
                            </span>
                            @else
                            <span style="color:var(--ink-3);">—</span>
                            @endif
                        </td>
                        <td>
                            @php
                                // FIX: $booking->service (singular) can only
                                // ever resolve to ONE service — for a
                                // combined service_only booking (e.g.
                                // transport + accommodation together), the
                                // second service was completely invisible
                                // here, silently dropped from the admin
                                // view entirely. Built from the actual
                                // services array (every service_id in this
                                // booking), not the legacy single relation.
                                $serviceNamesLabel = $booking->booking_type === 'service_only'
                                    ? \App\Models\Service::whereIn('id', $booking->services ?? [])->pluck('name')->implode(' + ')
                                    : null;
                                // Richer per-service breakdown — same
                                // Accommodation/Transportation split already
                                // built for the tourist's own booking detail
                                // screen, so the admin sees each service's
                                // own status and dates individually, not
                                // just a joined name string with no detail.
                                $serviceDetailsJson = null;
                                if ($booking->booking_type === 'service_only') {
                                    $svcModels = \App\Models\Service::whereIn('id', $booking->services ?? [])->get()->keyBy('id');
                                    $statusRows = \App\Models\BookingServiceStatus::where('booking_id', $booking->id)->get()->keyBy('service_id');
                                    // Same amount formula the mobile provider
                                    // app already uses — base_fare +
                                    // price_per_km * distance for transport,
                                    // price * nights for accommodation — so
                                    // the admin sees a consistent breakdown,
                                    // not a second, potentially-diverging
                                    // calculation.
                                    $routeDistanceKm = 0;
                                    if ($booking->meeting_point) {
                                        $decodedRoute = json_decode($booking->meeting_point, true);
                                        if (is_array($decodedRoute) && isset($decodedRoute['distance_km'])) {
                                            $routeDistanceKm = (float) $decodedRoute['distance_km'];
                                        }
                                    }
                                    $stayNights = $booking->end_date
                                        ? max(1, \Carbon\Carbon::parse($booking->booking_date)->diffInDays(\Carbon\Carbon::parse($booking->end_date)))
                                        : 1;
                                    $serviceDetails = $svcModels->map(function ($svc) use ($statusRows, $booking, $routeDistanceKm, $stayNights) {
                                        $row = $statusRows->get($svc->id);
                                        $isTransport = $svc->base_fare !== null || $svc->price_per_km !== null;
                                        $amount = $isTransport
                                            ? (float) ($svc->base_fare ?? 0) + (float) ($svc->price_per_km ?? 0) * $routeDistanceKm
                                            : (float) ($svc->price ?? 0) * $stayNights;
                                        return [
                                            'name'        => $svc->name,
                                            'is_transport'=> $isTransport,
                                            'status'      => $row->status ?? 'pending',
                                            'reason'      => $row->rejection_reason ?? null,
                                            'amount'      => $amount,
                                            'date'        => $isTransport
                                                ? \Carbon\Carbon::parse($booking->transport_date ?? $booking->booking_date)->format('M d, Y')
                                                : \Carbon\Carbon::parse($booking->booking_date)->format('M d, Y'),
                                            'end_date'    => (!$isTransport && $booking->end_date) ? \Carbon\Carbon::parse($booking->end_date)->format('M d, Y') : null,
                                            'time'        => $isTransport && $booking->start_time ? \Carbon\Carbon::parse($booking->start_time)->format('g:i A') : null,
                                        ];
                                    })->values();
                                    // FIX: the per-service 'amount' fields
                                    // above are recomputed from CURRENT
                                    // service pricing (base_fare/
                                    // price_per_km/price) — if a provider
                                    // changes their rates after a booking
                                    // was made, this drifts from what was
                                    // actually charged. The real Total/
                                    // Downpayment/Cash split must come from
                                    // $booking->total_price (the actual,
                                    // stored, historical value) — not a sum
                                    // of these per-service estimates, which
                                    // would otherwise show two different,
                                    // disagreeing totals on the same screen.
                                    $serviceDetailsJson = json_encode([
                                        'services'    => $serviceDetails,
                                        'total_price' => (float) $booking->total_price,
                                    ]);
                                }
                                $badgeClass = match($booking->status) {
                                    'paid'                 => 'badge-paid',
                                    // Same styling as fully 'paid' — see badgeLabel below for why.
                                    'partially_paid'       => 'badge-paid',
                                    'accepted'             => 'badge-accepted',
                                    // service_only's own equivalent of 'accepted' — same styling.
                                    // Previously fell through to the 'default' case below
                                    // (badge-cancelled), which visually looked like a rejected
                                    // booking even though the text correctly read "Approved".
                                    'approved'             => 'badge-accepted',
                                    // "Needs Reassignment" styling only makes sense for
                                    // package/custom, which actually use tour guides —
                                    // service_only has no guide concept at all, so a rejected
                                    // service_only booking gets plain rejected styling instead,
                                    // not one implying a guide needs reassigning.
                                    'rejected'             => $booking->booking_type === 'service_only' ? 'badge-cancelled' : 'badge-reassign',
                                    // 'cancelled' is a real, distinct status (confirmed from
                                    // ServiceOnlyBookingController::cancel()) — separate from
                                    // 'rejected' since that's a provider's own decision, while
                                    // this is the booking simply being given up on (by the
                                    // tourist, or automatically after 12h with no response).
                                    'cancelled'            => 'badge-cancelled',
                                    'completed'            => 'badge-completed',
                                    'pending'              => 'badge-pending',
                                    'pending_confirmation' => 'badge-confirming',
                                    default                => 'badge-cancelled',
                                };
                                $badgeLabel = match($booking->status) {
                                    'rejected'             => $booking->booking_type === 'service_only' ? 'Rejected' : 'Needs Reassignment',
                                    'cancelled'            => 'Cancelled',
                                    'paid'                 => 'Paid',
                                    // Shown as "Paid" here specifically — not "Partially Paid" as
                                    // the tourist correctly sees it. The 20% downpayment IS the
                                    // entire online-payment obligation; the remaining 80% is cash,
                                    // collected entirely outside the system by the provider. From
                                    // the admin's own tracking concern (what went through the
                                    // system), this booking's payment is genuinely complete, not
                                    // partial — the tourist-side wording exists for a different
                                    // reason (so THEY know cash is still due on-site).
                                    'partially_paid'       => 'Paid',
                                    'approved'              => 'Approved',
                                    'pending_confirmation' => 'Confirming',
                                    default                => ucfirst($booking->status),
                                };
                            @endphp
                            <span class="badge {{ $badgeClass }}">{{ $badgeLabel }}</span>
                            @if($booking->is_archived)
                            <span class="badge badge-archived" style="margin-top:3px;display:inline-flex;"><i class="bi bi-archive"></i> Archived</span>
                            @endif
                        </td>
                        <td>
                            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">

                                <button
                                    type="button"
                                    class="btn-icon icon-view"
                                    title="View details"
                                    onclick="openView(
                                        '{{ $booking->id }}',
                                        '{{ addslashes($booking->tourist?->full_name ?? '—') }}',
                                        '{{ addslashes($booking->tourist?->email ?? '') }}',
                                        '{{ addslashes($typeLabel) }}',
                                        '{{ addslashes($serviceNamesLabel ?? ($booking->package?->name ?? $booking->service?->name ?? 'Custom Tour')) }}',
                                        '{{ addslashes($meetingDisplay ?? '') }}',
                                        '{{ $booking->booking_type === 'custom' && !empty($booking->spot_ids) ? count($booking->spot_ids) : '' }}',
                                        '{{ addslashes($booking->tourGuide?->full_name ?? '') }}',
                                        '{{ addslashes($booking->tourGuide?->email ?? '') }}',
                                        '{{ \Carbon\Carbon::parse($booking->booking_date)->format('M d, Y') }}',
                                        '{{ \Carbon\Carbon::parse($booking->created_at)->format('M d, Y') }}',
                                        '{{ $booking->group_size }}',
                                        '{{ number_format($booking->total_price, 2) }}',
                                        '{{ addslashes($badgeLabel) }}',
                                        '{{ $badgeClass }}',
                                        '{{ addslashes($booking->rejection_reason ?? '') }}',
                                        '{{ addslashes($booking->notes ?? '') }}',
                                        '{{ $booking->booking_date }}',
                                        '{{ $booking->tour_guide_id }}',
                                        {{ (!$booking->is_archived && $booking->booking_type !== 'service_only' && in_array($booking->status, ['rejected', 'paid'])) ? 'true' : 'false' }},
                                        {{ (!$booking->is_archived && (
                                            ($booking->booking_type === 'package' && $booking->status === 'paid')
                                            || ($booking->booking_type === 'custom' && $booking->status === 'accepted')
                                            || ($booking->booking_type === 'service_only' && $booking->status === 'paid')
                                        )) ? 'true' : 'false' }},
                                        {{ (
                                            ($booking->booking_type === 'service_only' && $booking->status === 'pending')
                                            || ($booking->booking_type === 'custom' && in_array($booking->status, ['paid', 'pending']))
                                        ) ? 'true' : 'false' }},
                                        '{{ $booking->id }}',
                                        '{{ addslashes($paymentRef ?? '') }}',
                                        '{{ $booking->booking_type }}',
                                        '{{ $serviceDetailsJson ? base64_encode($serviceDetailsJson) : '' }}',
                                        '{{ ($booking->booking_type === 'service_only' && $booking->status === 'pending') ? \Carbon\Carbon::parse($booking->created_at)->addHours(12)->toIso8601String() : '' }}'
                                    )"
                                ><i class="bi bi-eye"></i></button>

                                {{-- Approve moved into the "View Details" modal — see
                                     viewApproveBtn below, for consistency with Mark
                                     Completed and Reassign Guide, which already only
                                     ever lived inside the modal, not as a separate
                                     row-level action. --}}

                                {{-- Archive / Restore: replaces the old Reject + Cancel/Delete buttons --}}
                                @if($booking->is_archived)
                                <form method="POST" action="{{ route('admin.tour-guide-bookings.unarchive', $booking->id) }}">
                                    @csrf
                                    <button type="submit" class="btn-icon icon-restore" title="Restore"><i class="bi bi-box-arrow-up"></i></button>
                                </form>
                                @else
                                <form method="POST" action="{{ route('admin.tour-guide-bookings.archive', $booking->id) }}" id="archiveForm{{ $booking->id }}">
                                    @csrf
                                    <button type="button" class="btn-icon icon-archive" title="Archive" onclick="confirmArchive(this)"><i class="bi bi-archive"></i></button>
                                </form>
                                @endif

                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="11" style="text-align:center;color:var(--ink-3);padding:32px;">
                            <i class="bi bi-calendar-x" style="font-size:2rem;display:block;margin-bottom:8px;"></i>
                            No bookings found.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
            </div>

            @if($bookings->hasPages())
            <div style="padding:14px;display:flex;justify-content:center;">
                {{ $bookings->links() }}
            </div>
            @endif
        </div>

    </div>
</div>

{{-- ── Reassign Modal ── --}}
<div class="modal-bd" id="reassignModal" onclick="if(event.target===this)closeReassign()">
    <div class="modal-box">
        <div class="modal-header">
            <h5><i class="bi bi-arrow-repeat me-2"></i>Reassign Tour Guide</h5>
            <p id="modalBookingInfo">Select a new guide for this booking</p>
        </div>
        <div class="modal-body">
            <div id="declineReasonBox" class="reason-box" style="display:none;">
                <strong><i class="bi bi-exclamation-circle me-1"></i>Decline Reason:</strong>
                <span id="declineReasonTxt"></span>
            </div>
            <p style="font-size:.78rem;color:var(--ink-3);margin-bottom:6px;">Select a new tour guide:</p>
            <div id="guideAvailabilityNote" class="guide-availability-note" style="display:none;">
                <span class="spinner-ring" style="width:12px;height:12px;"></span> <span>Checking availability for this date…</span>
            </div>
            <form id="reassignForm" method="POST">
                @csrf
                <div id="guideList">
                    @forelse($guides as $guide)
                    <label class="guide-option" onclick="selectGuide(this)">
                        <input type="radio" name="tour_guide_id" value="{{ $guide->id }}" required>
                        <div style="flex:1;">
                            <div class="guide-name">{{ $guide->full_name }}</div>
                            <div class="guide-meta" data-original="{{ $guide->email }}">{{ $guide->email }}</div>
                        </div>
                        <i class="bi bi-check-circle-fill check-icon" style="color:var(--red);display:none;"></i>
                    </label>
                    @empty
                    <div style="text-align:center;color:var(--ink-3);font-size:.8rem;padding:16px;">No available guides.</div>
                    @endforelse
                </div>
                <div class="modal-footer" style="padding:0;margin-top:16px;">
                    <button type="button" class="btn-sm btn-outline" onclick="closeReassign()" style="border-radius:999px;padding:8px 16px;border:1.5px solid var(--border);background:none;color:var(--ink-2);font-size:.78rem;font-weight:700;">Cancel</button>
                    <button type="submit" class="btn-sm btn-primary" style="border-radius:999px;padding:8px 16px;border:none;background:var(--red);color:#fff;font-size:.78rem;font-weight:700;display:inline-flex;align-items:center;gap:5px;">
                        <i class="bi bi-arrow-repeat"></i> Confirm Reassignment
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ── View Details Modal ── --}}
<div class="modal-bd" id="viewModal" onclick="if(event.target===this)closeView()">
    <div class="modal-box">
        <div class="modal-header" style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px;">
            <div>
                <h5><i class="bi bi-eye me-2"></i>Booking Details</h5>
                <p id="viewSubtitle">Full booking information</p>
            </div>
            <span class="badge" id="viewStatusBadge" style="flex-shrink:0;margin-top:2px;">—</span>
        </div>
        <div class="modal-body">
            <div id="viewTimerBox" class="timer-chip" style="display:none;margin-bottom:12px;">
                <i class="bi bi-hourglass-split"></i> Auto-cancels in <span class="timer-text">—</span> if the provider doesn't respond
            </div>
            <div class="view-row">
                <div class="view-section" style="flex:1;">
                    <div class="view-label">Tourist</div>
                    <div class="view-value" id="viewTouristName">—</div>
                    <div class="view-sub" id="viewTouristEmail"></div>
                </div>
                <div class="view-section" style="flex:1;">
                    <div class="view-label">Booking</div>
                    <div class="view-value"><span id="viewTypeLabel"></span> · <span id="viewPackageName"></span></div>
                    <div class="view-sub" id="viewMeetingPoint" style="display:none;"><i class="bi bi-geo-alt me-1"></i><span></span></div>
                    <div class="view-sub" id="viewSpotCount" style="display:none;"><i class="bi bi-pin-map me-1"></i><span></span> spot(s)</div>
                </div>
            </div>

            <div class="view-section" id="viewServicesSection" style="display:none;">
                <div class="view-label">Services</div>
                <div id="viewServicesList"></div>
            </div>

            <div class="view-row">
                <div class="view-section" id="viewGuideSection" style="flex:1;">
                    <div class="view-label">Tour Guide</div>
                    <div class="view-value" id="viewGuideName">No guide assigned</div>
                    <div class="view-sub" id="viewGuideEmail"></div>
                </div>
                <div class="view-section" style="flex:1;">
                    <div class="view-label">Tour Date</div>
                    <div class="view-value" id="viewTourDate">—</div>
                </div>
            </div>

            <div class="view-row">
                <div class="view-section" style="flex:1;">
                    <div class="view-label">Submitted</div>
                    <div class="view-value" id="viewSubmitted">—</div>
                </div>
                <div class="view-section" style="flex:1;">
                    <div class="view-label">Pax</div>
                    <div class="view-value" id="viewPax">—</div>
                </div>
                <div class="view-section" id="viewTotalSection" style="flex:1;">
                    <div class="view-label">Total</div>
                    <div class="view-value" style="color:var(--red);" id="viewTotal">—</div>
                </div>
            </div>

            {{-- Booking Ref # (always present) + Payment Ref # (only if paid) --}}
            <div class="view-row">
                <div class="view-section" style="flex:1;">
                    <div class="view-label">Booking Ref #</div>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <div class="view-value" style="font-family:monospace;font-size:.78rem;font-weight:600;" id="viewBookingRefTxt">—</div>
                        <button type="button" title="Copy" onclick="copyRefField('viewBookingRefTxt', this)"
                            style="border:1.5px solid var(--border);background:var(--off-white);color:var(--ink-2);border-radius:8px;width:26px;height:26px;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;font-size:.72rem;">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                </div>
                <div class="view-section" id="viewPaymentRefBox" style="flex:1;display:none;">
                    <div class="view-label">Payment Ref #</div>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <div class="view-value" style="font-family:monospace;font-size:.78rem;font-weight:600;" id="viewPaymentRefTxt">—</div>
                        <button type="button" title="Copy" onclick="copyRefField('viewPaymentRefTxt', this)"
                            style="border:1.5px solid var(--border);background:var(--off-white);color:var(--ink-2);border-radius:8px;width:26px;height:26px;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;font-size:.72rem;">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                </div>
            </div>

            <div id="viewRejectionBox" class="reason-box" style="display:none;">
                <strong><i class="bi bi-exclamation-circle me-1"></i>Decline Reason:</strong>
                <span id="viewRejectionTxt"></span>
            </div>

            <div id="viewNotesBox" class="view-section" style="display:none;">
                <div class="view-label">Notes</div>
                <div class="view-value" style="font-weight:500;" id="viewNotesTxt"></div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn-sm btn-outline" onclick="closeView()" style="border-radius:999px;padding:8px 16px;border:1.5px solid var(--border);background:none;color:var(--ink-2);font-size:.78rem;font-weight:700;">Close</button>
            <button type="button" id="viewApproveBtn" onclick="approveFromView()" style="display:none;border-radius:999px;padding:8px 16px;border:none;background:#15803d;color:#fff;font-size:.78rem;font-weight:700;align-items:center;gap:5px;">
                <i class="bi bi-check-circle"></i> Approve
            </button>
            <button type="button" id="viewCompleteBtn" onclick="completeFromView()" style="display:none;border-radius:999px;padding:8px 16px;border:none;background:var(--purple);color:#fff;font-size:.78rem;font-weight:700;align-items:center;gap:5px;">
                <i class="bi bi-trophy"></i> Mark Completed
            </button>
            <button type="button" id="viewReassignBtn" onclick="reassignFromView()" style="display:none;border-radius:999px;padding:8px 16px;border:none;background:var(--amber);color:#fff;font-size:.78rem;font-weight:700;align-items:center;gap:5px;">
                <i class="bi bi-arrow-repeat"></i> <span id="viewReassignBtnLabel">Reassign Guide</span>
            </button>
        </div>
    </div>
</div>

{{-- ── Confirm Modal (replaces native confirm() dialogs) ── --}}
<div class="modal-bd" id="confirmModal" onclick="if(event.target===this)closeConfirm()">
    <div class="modal-sm">
        <div class="confirm-icon-wrap" id="confirmIconWrap">
            <i class="bi" id="confirmIcon"></i>
        </div>
        <h5 class="confirm-title" id="confirmTitle">Are you sure?</h5>
        <p class="confirm-message" id="confirmMessage"></p>
        <div class="confirm-actions">
            <button type="button" class="confirm-btn-cancel" onclick="closeConfirm()">Cancel</button>
            <button type="button" class="confirm-btn-action" id="confirmActionBtn">Confirm</button>
        </div>
    </div>
</div>

<form id="completeForm" method="POST" style="display:none;">
    @csrf
    <input type="hidden" name="status" value="completed">
</form>

<form id="approveForm" method="POST" style="display:none;">
    @csrf
    <input type="hidden" name="status" value="accepted">
</form>

<script>
// ── Global "something is happening" feedback ────────────────────────
// Laravel's non-AJAX forms/links cause a full page reload, which gives
// zero feedback while the server processes — this adds a top loading
// bar for ANY outgoing navigation (links, form submits), plus swaps
// the specific clicked button's content for a spinner so it's obvious
// exactly what's in flight.

function showLoadingBar() {
    const bar = document.getElementById('pageLoadingBar');
    if (!bar) return;
    bar.classList.remove('active');
    // Force reflow so the width:0% resets before re-adding the class,
    // otherwise re-triggering the animation on rapid clicks is a no-op.
    void bar.offsetWidth;
    bar.classList.add('active');
}

function spinButton(btn) {
    if (!btn || btn.dataset.spinning === '1') return;
    btn.dataset.spinning = '1';
    btn.dataset.originalHtml = btn.innerHTML;
    const isIconOnly = btn.classList.contains('btn-icon');
    btn.innerHTML = isIconOnly
        ? '<span class="spinner-ring"></span>'
        : '<span class="spinner-ring"></span> Processing...';
    btn.disabled = true;
    btn.style.opacity = '0.75';
    btn.style.pointerEvents = 'none';
}

// Any real navigation link (stat cards, type tabs, status tabs, pagination,
// "Clear" search link) — skip anchors that are just in-page hooks (#) or
// that already have their own onclick handler opening a modal.
document.addEventListener('click', (e) => {
    const a = e.target.closest('a[href]');
    if (!a) return;
    const href = a.getAttribute('href');
    if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;
    showLoadingBar();
});

// Any form submit — search, approve, restore, reassign, and the hidden
// complete-booking form all funnel through here automatically, whether
// triggered by a real click or a programmatic form.submit() call.
document.addEventListener('submit', (e) => {
    showLoadingBar();
    const form = e.target;
    const btn = form.querySelector('button[type=submit]:not([disabled])');
    if (btn) spinButton(btn);
});
</script>

<script>
let currentViewBooking = null;
function reassignFromView() {
    if (!currentViewBooking) return;
    closeView();
    openReassign(
        currentViewBooking.id,
        currentViewBooking.touristName,
        currentViewBooking.packageName,
        currentViewBooking.tourDateRaw,
        currentViewBooking.rejectionReason,
        currentViewBooking.tourGuideId
    );
}
function completeFromView() {
    if (!currentViewBooking) return;
    openConfirm({
        icon: 'bi-trophy',
        iconColor: 'var(--purple)',
        iconBg: 'rgba(124,58,237,.1)',
        title: 'Mark as Completed?',
        message: 'This confirms the tour was conducted. The tourist will be notified and can leave a rating for their guide. This cannot be undone.',
        confirmLabel: 'Mark Completed',
        confirmColor: 'var(--purple)',
        onConfirm: () => {
            const form = document.getElementById('completeForm');
            form.action = `/admin/tour-guide-bookings/${currentViewBooking.id}/status`;
            form.submit();
        }
    });
}
function approveFromView() {
    if (!currentViewBooking) return;
    // FIX: previously always submitted status=accepted regardless of
    // booking type — correct for custom, but service_only uses
    // 'approved' as its actual status string (a deliberately different
    // term from 'accepted', confirmed elsewhere in this app's own
    // status vocabulary). Submitting the wrong string here wouldn't
    // move a service_only booking into its real next state at all.
    const approveStatus = currentViewBooking.bookingType === 'service_only' ? 'approved' : 'accepted';
    openConfirm({
        icon: 'bi-check-circle',
        iconColor: '#15803d',
        iconBg: '#dcfce7',
        title: 'Approve this booking?',
        message: 'The tourist will be notified that their booking has been approved.',
        confirmLabel: 'Approve',
        confirmColor: '#15803d',
        onConfirm: () => {
            const form = document.getElementById('approveForm');
            form.querySelector('input[name=status]').value = approveStatus;
            form.action = `/admin/tour-guide-bookings/${currentViewBooking.id}/status`;
            form.submit();
        }
    });
}

// Generic copy-to-clipboard helper — works for either ref field by
// element id, used by both Booking Ref # and Payment Ref # copy buttons.
function copyRefField(elementId, btn) {
    const txt = document.getElementById(elementId).textContent;
    if (!txt || txt === '—') return;
    navigator.clipboard.writeText(txt).then(() => {
        const original = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check2"></i>';
        setTimeout(() => { btn.innerHTML = original; }, 1200);
    }).catch(() => {});
}
</script>

<script>
// ── Generic confirm modal (replaces native confirm()) ──────
let confirmCallback = null;
function openConfirm({ icon, iconColor, iconBg, title, message, confirmLabel, confirmColor, onConfirm }) {
    document.getElementById('confirmIcon').className = 'bi ' + icon;
    const iconWrap = document.getElementById('confirmIconWrap');
    iconWrap.style.color = iconColor;
    iconWrap.style.background = iconBg;
    document.getElementById('confirmTitle').textContent = title;
    document.getElementById('confirmMessage').textContent = message;
    const btn = document.getElementById('confirmActionBtn');
    // Reset in case a previous confirm left it spinning/disabled
    btn.disabled = false;
    btn.dataset.spinning = '';
    btn.textContent = confirmLabel;
    btn.style.background = confirmColor;
    btn.style.color = '#fff';
    document.querySelector('.confirm-btn-cancel').disabled = false;
    confirmCallback = onConfirm;
    document.getElementById('confirmModal').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeConfirm() {
    document.getElementById('confirmModal').classList.remove('open');
    document.body.style.overflow = '';
    confirmCallback = null;
}
document.getElementById('confirmActionBtn').addEventListener('click', function () {
    // Spin in place instead of closing immediately — the modal staying
    // open with a spinner is the feedback that something is happening,
    // right up until the page actually navigates away from the submit.
    this.disabled = true;
    this.dataset.spinning = '1';
    this.innerHTML = '<span class="spinner-ring" style="border-color:rgba(255,255,255,.35);border-top-color:#fff;"></span> Processing...';
    document.querySelector('.confirm-btn-cancel').disabled = true;
    showLoadingBar();
    if (confirmCallback) confirmCallback();
});

// Archive button — replaces the old onsubmit="return confirm(...)"
function confirmArchive(btn) {
    const form = btn.closest('form');
    openConfirm({
        icon: 'bi-archive',
        iconColor: 'var(--red)',
        iconBg: 'var(--red-light)',
        title: 'Archive this booking?',
        message: 'It will be hidden from the active list but not deleted — you can restore it later from the Archived tab.',
        confirmLabel: 'Archive',
        confirmColor: 'var(--red)',
        onConfirm: () => form.submit(),
    });
}
</script>

<script>
function openView(bookingId, touristName, touristEmail, typeLabel, packageName, meetingPoint, spotCount, guideName, guideEmail, tourDate, submitted, pax, total, statusLabel, statusClass, rejectionReason, notes, tourDateRaw, tourGuideId, canReassign, canComplete, canApprove, bookingRef, paymentRef, bookingType, serviceDetailsB64, autoCancelDeadline) {
    currentViewBooking = {
        id: bookingId,
        touristName: touristName,
        packageName: packageName,
        tourDateRaw: tourDateRaw,
        rejectionReason: rejectionReason,
        tourGuideId: tourGuideId,
        bookingType: bookingType,
    };

    const reassignBtn = document.getElementById('viewReassignBtn');
    if (canReassign) {
        reassignBtn.style.display = 'inline-flex';
        document.getElementById('viewReassignBtnLabel').textContent = statusClass === 'badge-reassign' ? 'Reassign Guide' : 'Change Guide';
    } else {
        reassignBtn.style.display = 'none';
    }

    const completeBtn = document.getElementById('viewCompleteBtn');
    completeBtn.style.display = canComplete ? 'inline-flex' : 'none';

    const approveBtn = document.getElementById('viewApproveBtn');
    approveBtn.style.display = canApprove ? 'inline-flex' : 'none';

    document.getElementById('viewSubtitle').textContent = `${touristName} · ${packageName} · ${tourDate}`;
    document.getElementById('viewTouristName').textContent = touristName || '—';
    document.getElementById('viewTouristEmail').textContent = touristEmail || '';
    document.getElementById('viewTypeLabel').textContent = typeLabel || '';
    document.getElementById('viewPackageName').textContent = packageName || '';

    const meetingBox = document.getElementById('viewMeetingPoint');
    if (meetingPoint) {
        meetingBox.style.display = 'block';
        meetingBox.querySelector('span').textContent = meetingPoint;
    } else {
        meetingBox.style.display = 'none';
    }

    // Auto-cancel countdown — service_only pending only
    const timerBox = document.getElementById('viewTimerBox');
    if (autoCancelDeadline) {
        timerBox.style.display = 'flex';
        timerBox.dataset.deadline = autoCancelDeadline;
        updateTimerChip(timerBox);
    } else {
        timerBox.style.display = 'none';
        delete timerBox.dataset.deadline;
    }

    const spotBox = document.getElementById('viewSpotCount');
    if (spotCount) {
        spotBox.style.display = 'block';
        spotBox.querySelector('span').textContent = spotCount;
    } else {
        spotBox.style.display = 'none';
    }

    // service_only has no guide concept at all — hide this section
    // entirely rather than show misleading "No guide assigned" text,
    // which implies a guide could be assigned when that's never true
    // for this booking type.
    const guideSection = document.getElementById('viewGuideSection');
    if (bookingType === 'service_only') {
        guideSection.style.display = 'none';
    } else {
        guideSection.style.display = '';
        document.getElementById('viewGuideName').textContent = guideName || 'No guide assigned';
        document.getElementById('viewGuideEmail').textContent = guideEmail || '';
    }
    document.getElementById('viewTourDate').textContent = tourDate || '—';

    // Per-service breakdown — same Accommodation/Transportation split
    // already built for the tourist's own booking detail screen. Only
    // meaningful for service_only, which is the only booking type that
    // can have more than one independently-tracked service at all.
    const servicesSection = document.getElementById('viewServicesSection');
    const servicesList = document.getElementById('viewServicesList');
    servicesList.innerHTML = '';
    if (serviceDetailsB64) {
        try {
            const parsed = JSON.parse(atob(serviceDetailsB64));
            const services = parsed.services ?? [];
            const totalPrice = parsed.total_price ?? 0;
            const statusColors = { approved: '#15803d', rejected: '#b91c1c', pending: '#b45309' };
            const esc = (s) => { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; };
            const formatPeso = (n) => {
                // Same fix as the mobile app's own formatPeso — this
                // previously used maximumFractionDigits: 0, meaning
                // decimals were NEVER shown at all, always rounding to
                // the nearest whole peso and losing centavos entirely.
                const num = Number(n);
                const hasCents = Math.round(num * 100) % 100 !== 0;
                return '₱' + num.toLocaleString('en-PH', hasCents ? { minimumFractionDigits: 2, maximumFractionDigits: 2 } : { minimumFractionDigits: 0 });
            };
            // Faded dotted line between a row's label and its value —
            // makes it easy to trace across the gap to the right value,
            // same leader-line pattern a printed receipt/invoice uses.
            const leader = () => '<span style="flex:1;border-bottom:1px dotted #c7cdd6;margin:0 6px 3px;"></span>';
            services.forEach(svc => {
                const row = document.createElement('div');
                row.style.cssText = 'padding:6px 0;border-bottom:1px solid var(--border);';
                const dateLine = svc.is_transport
                    ? `Ride date: ${svc.date}${svc.time ? ' · ' + svc.time : ''}`
                    : `Check-in: ${svc.date}${svc.end_date ? ' · Check-out: ' + svc.end_date : ''}`;
                row.innerHTML = `
                    <div style="display:flex;align-items:baseline;">
                        <span style="font-weight:700;font-size:.8rem;">${svc.is_transport ? '🚗' : '🏨'} ${esc(svc.name)}</span>
                        ${leader()}
                        <span style="font-size:.72rem;font-weight:700;color:${statusColors[svc.status] || '#6b7280'};text-transform:capitalize;">${svc.status}</span>
                    </div>
                    <div style="display:flex;align-items:baseline;margin-top:2px;">
                        <span style="font-size:.75rem;color:var(--ink-3);">${dateLine}</span>
                        ${leader()}
                        <span style="font-size:.78rem;font-weight:700;">${formatPeso(svc.amount ?? 0)}</span>
                    </div>
                    ${svc.reason ? `<div style="font-size:.72rem;color:#b91c1c;font-style:italic;margin-top:2px;">"${esc(svc.reason)}"</div>` : ''}
                `;
                servicesList.appendChild(row);
            });
            // Payment breakdown — only meaningful with at least one
            // service, and shown once below the whole list rather than
            // per-service, since the 20%/80% split applies to the total,
            // not to each service individually. Uses the real, stored
            // total_price (see FIX above) rather than summing the
            // per-service amounts shown above, which are independently
            // recomputed from current pricing and can drift from what
            // was actually charged.
            if (services.length > 0) {
                const breakdown = document.createElement('div');
                breakdown.style.cssText = 'padding-top:8px;margin-top:4px;border-top:2px solid var(--border);';
                breakdown.innerHTML = `
                    <div style="display:flex;align-items:baseline;background:#fef3c7;border-radius:8px;padding:8px 10px;margin-bottom:4px;">
                        <span style="font-size:.85rem;font-weight:800;color:#78350f;">Total</span>
                        ${leader()}
                        <span style="font-size:1rem;font-weight:800;color:#78350f;">${formatPeso(totalPrice)}</span>
                    </div>
                    <div style="display:flex;align-items:baseline;padding:3px 10px;">
                        <span style="font-size:.75rem;color:var(--ink-3);">Downpayment (20%, via app)</span>
                        ${leader()}
                        <span style="font-size:.78rem;font-weight:700;">${formatPeso(totalPrice * 0.2)}</span>
                    </div>
                    <div style="display:flex;align-items:baseline;padding:3px 10px;">
                        <span style="font-size:.75rem;font-weight:700;">Collect in Cash</span>
                        ${leader()}
                        <span style="font-size:.78rem;font-weight:700;color:#0e9f6e;">${formatPeso(totalPrice * 0.8)}</span>
                    </div>
                `;
                servicesList.appendChild(breakdown);
            }
            servicesSection.style.display = services.length > 0 ? '' : 'none';
        } catch {
            servicesSection.style.display = 'none';
        }
    } else {
        servicesSection.style.display = 'none';
    }
    document.getElementById('viewSubmitted').textContent = submitted || '—';
    document.getElementById('viewPax').textContent = pax ? `${pax} pax` : '—';
    // Redundant for service_only — the payment breakdown in the
    // Services section already shows this exact total (plus
    // downpayment/cash context), so showing a plainer duplicate here
    // too just adds clutter. package/custom have no such breakdown at
    // all, so this stays the only place they show their total.
    document.getElementById('viewTotalSection').style.display = bookingType === 'service_only' ? 'none' : '';
    document.getElementById('viewTotal').textContent = total ? `₱${total}` : '—';

    const badge = document.getElementById('viewStatusBadge');
    badge.textContent = statusLabel || '—';
    badge.className = 'badge ' + (statusClass || 'badge-cancelled');

    const rejectionBox = document.getElementById('viewRejectionBox');
    if (rejectionReason) {
        rejectionBox.style.display = 'block';
        document.getElementById('viewRejectionTxt').textContent = rejectionReason;
    } else {
        rejectionBox.style.display = 'none';
    }

    const notesBox = document.getElementById('viewNotesBox');
    if (notes) {
        notesBox.style.display = 'block';
        document.getElementById('viewNotesTxt').textContent = notes;
    } else {
        notesBox.style.display = 'none';
    }

    // Booking Ref # always exists (it's the booking's own id)
    document.getElementById('viewBookingRefTxt').textContent = bookingRef || '—';

    // Payment Ref # only shown once a payment actually exists
    const paymentRefBox = document.getElementById('viewPaymentRefBox');
    if (paymentRef) {
        paymentRefBox.style.display = 'block';
        document.getElementById('viewPaymentRefTxt').textContent = paymentRef;
    } else {
        paymentRefBox.style.display = 'none';
    }

    document.getElementById('viewModal').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeView() {
    document.getElementById('viewModal').classList.remove('open');
    document.body.style.overflow = '';
}
</script>

<script>
async function openReassign(bookingId, touristName, packageName, bookingDate, reason, currentGuideId) {
    document.getElementById('modalBookingInfo').textContent =
        `${touristName} · ${packageName} · ${bookingDate}`;
    const reasonBox = document.getElementById('declineReasonBox');
    if (reason) {
        document.getElementById('declineReasonTxt').textContent = reason;
        reasonBox.style.display = 'block';
    } else {
        reasonBox.style.display = 'none';
    }
    document.getElementById('reassignForm').action =
        `/admin/tour-guide-bookings/${bookingId}/reassign`;

    // Reset every guide option to a clean, neutral state first — this also
    // clears any "Not available" labeling left over from a previously
    // opened booking with a different date.
    document.querySelectorAll('.guide-option').forEach(opt => {
        const input = opt.querySelector('input[type=radio]');
        const icon  = opt.querySelector('.check-icon');
        const meta  = opt.querySelector('.guide-meta');
        opt.style.opacity = '1';
        opt.style.pointerEvents = 'auto';
        opt.title = '';
        opt.classList.remove('selected');
        if (icon) icon.style.display = 'none';
        if (meta) meta.textContent = meta.dataset.original;
        input.checked = false;
    });

    document.getElementById('reassignModal').classList.add('open');
    document.body.style.overflow = 'hidden';

    // Grey out the currently-assigned guide immediately — no need to wait
    // on the availability fetch for this one, we already know it.
    document.querySelectorAll('.guide-option').forEach(opt => {
        const input = opt.querySelector('input[type=radio]');
        if (input.value === currentGuideId) {
            opt.style.opacity = '0.4';
            opt.style.pointerEvents = 'none';
            opt.title = 'Current guide';
        }
    });

    // ── Filter out guides already booked/blocked on this tour date ──────
    // Without this, admin could pick a guide who's unavailable, the
    // reassignment would get rejected server-side, and the booking would
    // land right back in "Needs Reassignment" — same problem, one more
    // round trip. Disabling them up front prevents that dead end.
    //
    // bookingDate can arrive as a full datetime string (e.g. from Eloquent's
    // raw cast, "2026-07-01 00:00:00") rather than a plain date — strip
    // everything after the date portion so it matches how Availability
    // rows are actually stored/queried on the backend.
    const dateOnly = String(bookingDate).split(' ')[0].split('T')[0];

    const noteEl = document.getElementById('guideAvailabilityNote');
    noteEl.style.display = 'flex';
    try {
        const res  = await fetch(`/admin/tour-guide-bookings/blocked-guides?date=${encodeURIComponent(dateOnly)}`);
        if (!res.ok) throw new Error(`Request failed: ${res.status}`);
        const data = await res.json();
        const blockedIds = (data.blocked_guide_ids || []).map(String);

        document.querySelectorAll('.guide-option').forEach(opt => {
            const input = opt.querySelector('input[type=radio]');
            const meta  = opt.querySelector('.guide-meta');
            if (input.value === currentGuideId) return; // already handled above

            if (blockedIds.includes(String(input.value))) {
                opt.style.opacity = '0.4';
                opt.style.pointerEvents = 'none';
                opt.title = 'Not available on this date';
                if (meta) meta.textContent = meta.dataset.original + ' · Not available on this date';
            }
        });
    } catch (e) {
        console.warn('Failed to load guide availability for', dateOnly, e);
    } finally {
        noteEl.style.display = 'none';
    }
}
function closeReassign() {
    document.getElementById('reassignModal').classList.remove('open');
    document.body.style.overflow = '';
}
function selectGuide(label) {
    document.querySelectorAll('.guide-option').forEach(opt => {
        opt.classList.remove('selected');
        const icon = opt.querySelector('.check-icon');
        if (icon) icon.style.display = 'none';
    });
    label.classList.add('selected');
    const icon = label.querySelector('.check-icon');
    if (icon) icon.style.display = 'inline-block';
}
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { closeReassign(); closeView(); closeConfirm(); }
});
</script>

{{-- ── Countdown timer engine — updates every timer-chip element (both
     the table rows and the View Details modal) once per minute.
     Deadline is created_at + 12h, computed server-side in PHP so this
     purely reads a fixed timestamp rather than guessing at booking age
     from anything client-side. --}}
<script>
function updateTimerChip(el) {
    const deadline = el.dataset.deadline;
    if (!deadline) return;
    const textEl = el.querySelector('.timer-text');
    const diffMs = new Date(deadline).getTime() - Date.now();

    if (diffMs <= 0) {
        if (textEl) textEl.textContent = 'Expired — refresh to update';
        el.classList.add('timer-urgent');
        return;
    }

    const totalMinutes = Math.floor(diffMs / 60000);
    const hours   = Math.floor(totalMinutes / 60);
    const minutes = totalMinutes % 60;
    const label = hours > 0 ? `${hours}h ${minutes}m left` : `${minutes}m left`;

    if (textEl) textEl.textContent = label;
    el.classList.toggle('timer-urgent', hours < 2);
}

function tickAllTimers() {
    document.querySelectorAll('.timer-chip[data-deadline]').forEach(updateTimerChip);
}

tickAllTimers();
setInterval(tickAllTimers, 60000);
</script>
@endsection