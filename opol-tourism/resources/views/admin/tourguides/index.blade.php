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
.type-tab.issue-tab { border-color:#fecaca; color:var(--red); background:var(--red-light); }
.type-tab.issue-tab:hover { border-color:var(--red); background:#fee2e2; color:var(--red); }
.type-tab.issue-tab.active { background:var(--red); border-color:var(--red); color:#fff; }
.issue-badge { background:#dc2626; color:#fff; border-radius:999px; min-width:18px; height:18px; padding:0 6px; display:inline-flex; align-items:center; justify-content:center; font-size:.65rem; font-weight:800; line-height:1; }
.type-tab.issue-tab.active .issue-badge { background:#fff; color:var(--red); }
.issue-why { max-width:260px; white-space:normal; font-size:.74rem; color:var(--ink-2); }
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
/* Reject-reason modal — the confirm modal's card with a text box in it */
.reason-field { width:100%; box-sizing:border-box; border:1.5px solid var(--border); border-radius:12px; padding:10px 12px; font-size:.85rem; font-family:inherit; color:var(--ink); resize:vertical; min-height:88px; background:var(--white); text-align:left; }
.reason-field:focus { outline:none; border-color:#b91c1c; box-shadow:0 0 0 3px rgba(185,28,28,.12); }
.reason-field.invalid { border-color:#dc2626; box-shadow:0 0 0 3px rgba(220,38,38,.15); }
.reason-error { display:none; color:#b91c1c; font-size:.76rem; font-weight:600; text-align:left; margin:6px 0 0; }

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
            {{-- Admin-configurable per-day rate charged for a Custom Tour's itinerary (guide's time + attraction-visiting service, one flat daily charge) -- see CustomBookingController's own pricing for why guide_rate/hr itself is no longer used for this. --}}
            <button type="button" class="btn btn-outline-danger d-flex align-items-center gap-2" style="border-radius:10px;font-size:.82rem;height:fit-content;" onclick="document.getElementById('customTourRateModal').classList.add('open')">
                <i class="bi bi-cash-coin"></i> Set Custom Tour Daily Rate
            </button>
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
            {{-- Packages that were paid but could not become a booking. The red
                 number is how many still need an admin; it disappears at 0. --}}
            <a href="{{ request()->fullUrlWithQuery(['type'=>'payment_issues','status'=>'all']) }}"
               class="type-tab issue-tab {{ $type==='payment_issues' ?'active':'' }}">
                <i class="bi bi-exclamation-triangle"></i> Payment Issues
                @if(($issueCount ?? 0) > 0)
                <span class="issue-badge">{{ $issueCount }}</span>
                @endif
            </a>
        </div>

        @if($type !== 'payment_issues')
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
               class="type-tab {{ $type === 'package' ? 'reassign-tab' : '' }} {{ $status==='rejected' ?'active':'' }}">
                {{-- Only PACKAGES are "reassigned" (paid up front, so the admin has to find a
                     replacement guide). Custom and service-only tours are simply Rejected. --}}
                @if($type === 'package')
                <i class="bi bi-arrow-repeat"></i> Reassigning
                @else
                <i class="bi bi-x-circle"></i> Rejected
                @endif
                <span class="tab-count">{{ $counts['rejected'] }}</span>
            </a>
            @if($type === 'custom')
            {{-- Paid custom tours that can still be handed to another guide — the ones with a
                 "Change guide" button. Before payment nothing is reassigned: the tourist
                 changes the guide themselves (that's the Rejected tab). --}}
            <a href="{{ request()->fullUrlWithQuery(['status'=>'reassigning','type'=>$type]) }}"
               class="type-tab reassign-tab {{ $status==='reassigning' ?'active':'' }}">
                <i class="bi bi-arrow-repeat"></i> Reassigning
                <span class="tab-count">{{ $counts['reassigning'] ?? 0 }}</span>
            </a>
            @endif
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
                                    $hasAccommodation = collect($booking->services ?? [])
                                        ->map(fn ($sid) => $serviceMap->get($sid))->filter()
                                        ->contains(fn ($sv) => $sv->base_fare === null && $sv->price_per_km === null);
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
                                {{-- Multi-day custom booking has its own end_date — same
                                     fix already applied to the modal, guide screens, and
                                     tourist's own list card. Previously this table row was
                                     the last remaining place still showing only the single
                                     start date, making a 7-day trip look like one day. --}}
                                @if($booking->end_date && $booking->end_date !== $booking->booking_date)
                                    <br><span style="font-size:.72rem;color:var(--ink-3);">→ {{ \Carbon\Carbon::parse($booking->end_date)->format('M d, Y') }}</span>
                                @endif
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
                                    ? collect($booking->services ?? [])->map(fn ($sid) => $serviceMap->get($sid)?->name)->filter()->implode(' + ')
                                    : null;
                                // Richer per-service breakdown — same
                                // Accommodation/Transportation split already
                                // built for the tourist's own booking detail
                                // screen, so the admin sees each service's
                                // own status and dates individually, not
                                // just a joined name string with no detail.
                                $serviceDetailsJson = null;
                                if ($booking->booking_type === 'service_only') {
                                    $svcModels = collect($booking->services ?? [])->map(fn ($sid) => $serviceMap->get($sid))->filter()->keyBy('id');
                                    $statusRows = ($statusMap->get($booking->id) ?? collect())->keyBy('service_id');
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

                                // Custom tour: each add-on service's own status, schedule,
                                // route and cost (kept on its BookingServiceStatus row — a
                                // custom tour has no single booking-level date/route), plus
                                // the price split into its parts. The itinerary charge is
                                // derived from the stored total so the lines always add up
                                // to what was actually charged.
                                if ($booking->booking_type === 'custom' && !empty($booking->services)) {
                                    $cSvcModels = collect($booking->services)->map(fn ($sid) => $serviceMap->get($sid))->filter()->keyBy('id');
                                    $cRows = $statusMap->get($booking->id) ?? collect();
                                    $cServices = $cRows->map(function ($row) use ($cSvcModels) {
                                        $svc = $cSvcModels->get($row->service_id);
                                        if (!$svc) return null;
                                        $isTransport = $svc->base_fare !== null || $svc->price_per_km !== null;
                                        $isAcc = (int) $svc->category_id === 23;
                                        $ci = $row->service_check_in ? \Carbon\Carbon::parse($row->service_check_in) : null;
                                        $co = $row->service_check_out ? \Carbon\Carbon::parse($row->service_check_out) : null;
                                        $nights = ($isAcc && $ci && $co) ? max(1, $ci->diffInDays($co)) : null;
                                        $km = $row->service_distance_km !== null ? (float) $row->service_distance_km : 0.0;
                                        $route = $row->service_meeting_point ? json_decode($row->service_meeting_point, true) : null;
                                        $amount = $isTransport
                                            ? (float) ($svc->computeTransportFare($km) ?? 0)
                                            : ($isAcc ? (float) ($svc->price ?? 0) * ($nights ?? 1) : (float) ($svc->price ?? 0));
                                        $dateSrc = $isAcc ? $ci : ($row->service_date ? \Carbon\Carbon::parse($row->service_date) : null);
                                        return [
                                            'service_id'       => $svc->id,
                                            'name'             => $svc->name,
                                            'is_transport'     => $isTransport,
                                            'is_accommodation' => $isAcc,
                                            'status'           => $row->status,
                                            'reason'           => $row->rejection_reason,
                                            'amount'           => round($amount, 2),
                                            'date'             => $dateSrc ? $dateSrc->format('M d, Y') : '—',
                                            'end_date'         => ($isAcc && $co) ? $co->format('M d, Y') : null,
                                            'time'             => ($isTransport && $row->service_time) ? \Carbon\Carbon::createFromFormat('H:i', substr($row->service_time, 0, 5))->format('g:i A') : null,
                                            'nights'           => $nights,
                                            'distance_km'      => $isTransport ? round($km, 1) : null,
                                        ];
                                    })->filter()->values();
                                    $cServicesTotal = round((float) $cServices->sum('amount'), 2);
                                    $cDays = max(1, \Carbon\Carbon::parse($booking->booking_date)->diffInDays(\Carbon\Carbon::parse($booking->end_date ?? $booking->booking_date)) + 1);
                                    $cItinTotal = max(0, round((float) $booking->total_price - $cServicesTotal, 2));
                                    $serviceDetailsJson = json_encode([
                                        'services'    => $cServices,
                                        'total_price' => (float) $booking->total_price,
                                        // The admin can only act while the tour is still being decided
                                        'can_act'     => !$booking->is_archived && in_array($booking->status, ['pending', 'accepted']),
                                        // Once paid, each service can be marked completed on its own
                                        'can_complete' => !$booking->is_archived && in_array($booking->status, ['paid', 'completed']),
                                        'custom'      => [
                                            'days'                   => $cDays,
                                            'itinerary_rate_per_day' => round($cItinTotal / $cDays, 2),
                                            'itinerary_total'        => $cItinTotal,
                                            'services_total'         => $cServicesTotal,
                                        ],
                                    ]);
                                }

                                // ── New: per-day itinerary breakdown for
                                // 'custom' bookings — resolves each day's
                                // spot_ids into actual attraction names,
                                // since the raw itinerary column only
                                // ever stores UUIDs. Same base64-encoded
                                // JSON pattern as $serviceDetailsJson
                                // above, just for a different booking type.
                                $itineraryJson = null;
                                // Decoded here because, if the model doesn't cast 'itinerary'
                                // to an array, it arrives as raw JSON text.
                                $itinRaw = $booking->itinerary;
                                if (is_string($itinRaw)) $itinRaw = json_decode($itinRaw, true);
                                if ($booking->booking_type === 'custom' && !empty($itinRaw)) {
                                    $allItinerarySpotIds = collect($itinRaw)->pluck('spot_ids')->flatten()->unique()->values()->all();
                                    $itinerarySpotNames = $spotNames; // preloaded for the whole page by the controller
                                    $itineraryDays = collect($itinRaw)->map(function ($day) use ($itinerarySpotNames) {
                                        return [
                                            'date'  => $day['date'] ?? null,
                                            'spots' => collect($day['spot_ids'] ?? [])
                                                ->map(fn($sid) => $itinerarySpotNames->get($sid, 'Unknown Spot'))
                                                ->values(),
                                        ];
                                    })->values();
                                    $itineraryJson = json_encode(['days' => $itineraryDays]);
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
                                    // A rejected CUSTOM tour isn't paid yet, so nobody needs to "reassign" it
                                    // — the tourist can pick another guide themselves — and it is shown
                                    // as plainly Rejected, like service_only. "Needs Reassignment" stays
                                    // for packages, which are paid up front.
                                    'rejected'             => in_array($booking->booking_type, ['service_only', 'custom']) ? 'badge-cancelled' : 'badge-reassign',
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
                                    'rejected'             => in_array($booking->booking_type, ['service_only', 'custom']) ? 'Rejected' : 'Needs Reassignment',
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
                                    data-view-booking="{{ $booking->id }}"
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
                                        '{{ (in_array($booking->status, ['rejected', 'cancelled']) || ($booking->booking_type === 'custom' && ($booking->guide_status ?? '') === 'rejected')) ? addslashes($booking->rejection_reason ?? '') : '' }}',
                                        '{{ addslashes($booking->notes ?? '') }}',
                                        '{{ $booking->booking_date }}',
                                        '{{ $booking->tour_guide_id }}',
                                        {{ (!$booking->is_archived && $booking->booking_type !== 'service_only' && ($booking->booking_type === 'custom' ? ($booking->status === 'paid' && ($booking->guide_status ?? '') !== 'completed') : in_array($booking->status, ['rejected', 'paid']))) ? 'true' : 'false' }},
                                        {{ (!$booking->is_archived && (
                                            ($booking->booking_type === 'package' && $booking->status === 'paid')
                                            || ($booking->booking_type === 'custom' && $booking->status === 'paid' && ($booking->guide_status ?? '') !== 'completed')
                                            || ($booking->booking_type === 'service_only' && $booking->status === 'paid')
                                        )) ? 'true' : 'false' }},
                                        {{ (
                                            ($booking->booking_type === 'service_only' && $booking->status === 'pending')
                                            || ($booking->booking_type === 'custom' && $booking->status === 'pending' && ($booking->guide_status ?? 'pending') === 'pending')
                                        ) ? 'true' : 'false' }},
                                        '{{ $booking->id }}',
                                        '{{ addslashes($paymentRef ?? '') }}',
                                        '{{ $booking->booking_type }}',
                                        '{{ $serviceDetailsJson ? base64_encode($serviceDetailsJson) : '' }}',
                                        '{{ ($booking->booking_type === 'service_only' && $booking->status === 'pending') ? \Carbon\Carbon::parse($booking->created_at)->addHours(12)->toIso8601String() : '' }}',
                                        '{{ $itineraryJson ? base64_encode($itineraryJson) : '' }}',
                                        {{ ($booking->booking_type === 'custom' && !$booking->is_archived && in_array($booking->status, ['pending', 'accepted']) && in_array($booking->guide_status ?? 'pending', ['pending', 'accepted'])) ? 'true' : 'false' }},
                                        '{{ ($booking->booking_type === 'custom' && in_array($booking->status, ['pending', 'accepted', 'rejected'])) ? ($booking->guide_status ?? 'pending') : (($booking->booking_type === 'custom' && $booking->status === 'paid' && ($booking->guide_status ?? '') === 'completed') ? 'completed' : $booking->status) }}'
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

        @else
        {{-- ── Payment Issues — paid packages that could not be booked ── --}}
        <div class="reason-box" style="margin-bottom:14px;">
            <strong><i class="bi bi-info-circle me-1"></i>What this is</strong>
            These tourists paid, but the guide they picked was booked by someone else first, so no booking was made.
            Assign a free guide to give them their tour, or mark it resolved if you handled it outside the system.
        </div>
        <div class="table-card">
            <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Tourist</th>
                        <th>Package</th>
                        <th>Guide (taken)</th>
                        <th>Tour Date</th>
                        <th>Pax</th>
                        <th>Paid</th>
                        <th>Why</th>
                        <th>Payment Ref #</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($issues as $issue)
                    <tr class="reassign-row">
                        <td>
                            <div style="font-weight:700;">{{ $issue->tourist_name }}</div>
                            <div style="font-size:.7rem;color:var(--ink-3);">{{ $issue->tourist_email }}</div>
                        </td>
                        <td>{{ $issue->package_name }}</td>
                        <td>{{ $issue->guide_name }}</td>
                        <td>{{ $issue->booking_date ? \Carbon\Carbon::parse($issue->booking_date)->format('M d, Y') : '—' }}</td>
                        <td>{{ $issue->group_size }}</td>
                        <td>₱{{ number_format($issue->amount, 2) }}</td>
                        <td class="issue-why">{{ $issue->reason ?? '—' }}</td>
                        <td style="font-size:.7rem;color:var(--ink-3);">{{ $issue->link_id }}</td>
                        <td>
                            <div style="display:flex;gap:6px;">
                                <button type="button" class="btn-icon icon-approve" title="Assign another guide"
                                    onclick="openIssueReassign(@js($issue->id), @js($issue->tourist_name), @js($issue->package_name), @js($issue->booking_date), @js($issue->reason), @js($issue->guide_id))">
                                    <i class="bi bi-person-check"></i>
                                </button>
                                <button type="button" class="btn-icon icon-view" title="Mark as resolved"
                                    onclick="resolveIssue(@js($issue->id))">
                                    <i class="bi bi-check2-all"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" style="text-align:center;color:var(--ink-3);padding:32px;">
                            <i class="bi bi-check-circle" style="font-size:2rem;display:block;margin-bottom:8px;"></i>
                            No payment issues. Every payment became a booking.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </div>
        @endif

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

{{-- ── Custom Tour Daily Rate Modal ──
     Admin-configurable rate charged per day for a Custom Tour's own
     itinerary (guide's time + attraction-visiting service, one flat
     daily charge) — see CustomBookingController's own pricing for why
     guide_rate/hr itself is no longer used for this. --}}
<div class="modal-bd" id="customTourRateModal" onclick="if(event.target===this)document.getElementById('customTourRateModal').classList.remove('open')">
    <div class="modal-box" style="max-width:420px;">
        <div class="modal-header">
            <h5><i class="bi bi-cash-coin me-2"></i>Custom Tour Daily Rate</h5>
            <p>Charged per day for every custom tour's itinerary (guide + attractions)</p>
        </div>
        <div class="modal-body">
            <form method="POST" action="{{ route('admin.tour-guide-bookings.custom-tour-rate.update') }}">
                @csrf
                <label for="customTourRateInput" class="view-label" style="display:block;margin-bottom:6px;">Rate per day (₱)</label>
                <input type="number" step="0.01" min="0" name="rate" id="customTourRateInput"
                       value="{{ $customTourRate }}" class="form-control" required
                       style="border-radius:10px;padding:10px 14px;font-size:.95rem;border:1px solid var(--border);width:100%;">
                <p class="view-sub" style="margin-top:8px;">
                    Applies to every day in a custom tour's date range, regardless of how many attractions (1-3) that day includes.
                </p>
                <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:16px;">
                    <button type="button" class="btn btn-outline-secondary" style="border-radius:10px;font-size:.85rem;"
                            onclick="document.getElementById('customTourRateModal').classList.remove('open')">Cancel</button>
                    <button type="submit" class="btn btn-danger" style="border-radius:10px;font-size:.85rem;">Save Rate</button>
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

            <div class="view-section" id="viewItinerarySection" style="display:none;">
                <div class="view-label">Itinerary</div>
                <div id="viewItineraryList"></div>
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
                <i class="bi bi-check-circle"></i> <span id="viewApproveBtnLabel">Approve</span>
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

{{-- ── Reject-reason modal — same card as the confirm modal, with a text box.
     Replaces the browser's prompt()/alert() for rejecting a custom tour or one of its services. --}}
<div class="modal-bd" id="reasonModal">
    <div class="modal-sm">
        <div class="confirm-icon-wrap" style="color:#b91c1c;background:#fee2e2;"><i class="bi bi-x-circle"></i></div>
        <h5 class="confirm-title" id="reasonTitle">Reject?</h5>
        <p class="confirm-message" id="reasonMessage" style="margin-bottom:14px;"></p>
        <textarea class="reason-field" id="reasonInput" rows="3" maxlength="500"></textarea>
        <p class="reason-error" id="reasonError"></p>
        <div class="confirm-actions" style="margin-top:18px;">
            <button type="button" class="confirm-btn-cancel" onclick="closeReason(null)">Cancel</button>
            <button type="button" class="confirm-btn-action" id="reasonConfirmBtn" style="background:#b91c1c;color:#fff;">Reject</button>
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

{{-- Custom tour: reject the guide's part (reason is shown to the tourist) --}}
<form id="rejectForm" method="POST" style="display:none;">
    @csrf
    <input type="hidden" name="status" value="rejected">
    <input type="hidden" name="rejection_reason" value="">
</form>

{{-- Payment Issues: mark one as resolved (note filled in by resolveIssue()) --}}
<form id="issueResolveForm" method="POST" style="display:none;">
    @csrf
    <input type="hidden" name="resolution_note" value="">
</form>

{{-- Custom tour: approve/reject ONE add-on service on its provider's behalf --}}
<form id="serviceStatusForm" method="POST" style="display:none;">
    @csrf
    <input type="hidden" name="service_id" value="">
    <input type="hidden" name="status" value="">
    <input type="hidden" name="reason" value="">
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
        onConfirm: async () => {
            const form = document.getElementById('completeForm');
            form.action = `/admin/tour-guide-bookings/${currentViewBooking.id}/status`;
            await submitInPlace(form);
            closeConfirm();
            if (document.getElementById('viewModal').classList.contains('open')) document.body.style.overflow = 'hidden';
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
        title: currentViewBooking.bookingType === 'custom' ? 'Approve the guide part?' : 'Approve this booking?',
        message: currentViewBooking.bookingType === 'custom'
            ? 'This accepts the tour on the guide side. The tourist is notified, but they can only pay once every service is approved too.'
            : 'The tourist will be notified that their booking has been approved.',
        confirmLabel: 'Approve',
        confirmColor: '#15803d',
        onConfirm: async () => {
            const form = document.getElementById('approveForm');
            form.querySelector('input[name=status]').value = approveStatus;
            form.action = `/admin/tour-guide-bookings/${currentViewBooking.id}/status`;
            await submitInPlace(form);
            closeConfirm();
            if (document.getElementById('viewModal').classList.contains('open')) document.body.style.overflow = 'hidden';
        }
    });
}

// ── Act without leaving the details window ──────────────────
// Approve / Reject / Complete used to submit a hidden form, which reloads
// the whole page — so the window vanished after every action, even when
// several services had to be approved one after another. Now the action is
// sent in the background. The server's usual redirect hands back the fresh
// page; from it we (1) swap this booking's table row for the updated one and
// (2) re-open the window from that row's own up-to-date data, so it stays
// open and shows the new state. If the booking no longer belongs in the
// current filtered list (e.g. it just moved to another status tab) there's
// no row to refresh from, so we fall back to a normal reload — carrying the
// message across so it isn't lost.
function hideLoadingBar() {
    const bar = document.getElementById('pageLoadingBar');
    if (bar) bar.classList.remove('active');
}
function showToast(message, ok) {
    if (!message) return;
    const t = document.createElement('div');
    t.textContent = message;
    t.style.cssText = 'position:fixed;top:20px;left:50%;transform:translateX(-50%);z-index:10050;max-width:90vw;padding:10px 18px;border-radius:12px;font-size:.82rem;font-weight:700;box-shadow:0 8px 24px rgba(0,0,0,.18);color:#fff;background:' + (ok ? '#15803d' : '#b91c1c') + ';';
    document.body.appendChild(t);
    setTimeout(() => {
        t.style.transition = 'opacity .3s';
        t.style.opacity = '0';
        setTimeout(() => t.remove(), 300);
    }, 3500);
}
// Looks a booking up by id across ALL tabs and types (the list's own
// search matches on id), returning its "view" button from the fresh page.
async function fetchRowAnywhere(bookingId) {
    try {
        const url = new URL(window.location.href);
        url.search = '';
        url.searchParams.set('status', 'all');
        url.searchParams.set('type', 'all');
        url.searchParams.set('search', bookingId);
        const res = await fetch(url.toString(), { credentials: 'same-origin' });
        const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
        return doc.querySelector(`[data-view-booking="${bookingId}"]`);
    } catch (e) {
        return null;
    }
}
async function submitInPlace(form) {
    const bookingId = currentViewBooking ? currentViewBooking.id : null;
    let ok = false;
    let message = '';
    try {
        showLoadingBar();
        const res = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin' });
        const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
        const success = doc.querySelector('.alert-success');
        const failure = doc.querySelector('.alert-danger');
        ok = !!success && !failure;
        message = ((success || failure) ? (success || failure).textContent.trim() : '')
            || 'The action may not have completed — please refresh and check.';

        const selector = bookingId ? `[data-view-booking="${bookingId}"]` : null;
        const freshBtn = selector ? doc.querySelector(selector) : null;
        const liveBtn  = selector ? document.querySelector(selector) : null;
        const liveRow  = liveBtn ? liveBtn.closest('tr') : null;
        const freshRow = freshBtn ? freshBtn.closest('tr') : null;

        if (liveRow && freshRow) {
            // Still in this tab: swap the row and re-render the window from it.
            console.info('[admin] refreshed in place (row still in this list)');
            liveRow.replaceWith(document.importNode(freshRow, true));
            document.querySelector(selector).click();
        } else {
            // The action moved the booking to another tab (say Pending ->
            // Accepted), so its row isn't in this list any more. Look it up
            // by id across every tab and re-draw the window from THAT row.
            // The list behind is now out of date, so it refreshes when the
            // window is closed.
            const found = bookingId ? await fetchRowAnywhere(bookingId) : null;
            if (found) {
                console.info('[admin] refreshed in place (booking found on another tab)');
                const holder = document.createElement('div');
                holder.style.display = 'none';
                holder.appendChild(document.importNode(found, true));
                document.body.appendChild(holder);
                holder.firstElementChild.click();   // runs its openView(...) with the fresh data
                holder.remove();
                window.__adminListStale = true;
            } else {
                console.warn('[admin] could not refresh in place — reloading');
                sessionStorage.setItem('adminToast', JSON.stringify({ message, ok }));
                window.location.reload();
                return ok;
            }
        }
    } catch (e) {
        message = 'Something went wrong — please try again.';
        ok = false;
    } finally {
        hideLoadingBar();
    }
    showToast(message, ok);
    return ok;
}
// Shows the message that was carried across a fallback reload.
(function () {
    const show = () => {
        try {
            const raw = sessionStorage.getItem('adminToast');
            if (!raw) return;
            sessionStorage.removeItem('adminToast');
            const t = JSON.parse(raw);
            showToast(t.message, t.ok);
        } catch (e) { /* ignore */ }
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', show); else show();
})();

// ── Reject-reason modal ─────────────────────────────────────
// Resolves to the trimmed reason, or null if cancelled. A real text box
// with an inline "required" message, instead of prompt() + alert().
let reasonResolve = null;
function openReason({ title, message, placeholder, confirmLabel, requiredMessage }) {
    return new Promise(resolve => {
        reasonResolve = resolve;
        document.getElementById('reasonTitle').textContent = title || 'Reject?';
        document.getElementById('reasonMessage').textContent = message || '';
        const input = document.getElementById('reasonInput');
        input.value = '';
        input.placeholder = placeholder || '';
        input.classList.remove('invalid');
        const err = document.getElementById('reasonError');
        err.style.display = 'none';
        err.textContent = requiredMessage || 'Please enter a reason.';
        document.getElementById('reasonConfirmBtn').textContent = confirmLabel || 'Reject';
        document.getElementById('reasonModal').classList.add('open');
        setTimeout(() => input.focus(), 30);
    });
}
function closeReason(value) {
    document.getElementById('reasonModal').classList.remove('open');
    const resolve = reasonResolve;
    reasonResolve = null;
    if (resolve) resolve(value);
}
document.getElementById('reasonConfirmBtn').addEventListener('click', () => {
    const input = document.getElementById('reasonInput');
    const value = input.value.trim();
    if (!value) {
        input.classList.add('invalid');
        document.getElementById('reasonError').style.display = 'block';
        input.focus();
        return;
    }
    closeReason(value);
});
document.getElementById('reasonInput').addEventListener('input', function () {
    this.classList.remove('invalid');
    document.getElementById('reasonError').style.display = 'none';
});
// Escape cancels ONLY this box (capture phase + stop), so it doesn't also
// close the booking details window behind it.
document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && document.getElementById('reasonModal').classList.contains('open')) {
        e.stopPropagation();
        e.preventDefault();
        closeReason(null);
    }
}, true);

// Custom tour: reject the guide's part. The reason is shown to the tourist.
async function rejectFromView() {
    if (!currentViewBooking) return;
    const booking = currentViewBooking;
    const reason = await openReason({
        title: 'Reject this custom tour?',
        message: 'The tourist will see this reason. They can then choose another guide or send it again.',
        placeholder: 'e.g. The guide is unavailable on these dates',
        confirmLabel: 'Reject Tour',
        requiredMessage: 'Please enter a reason for rejecting this tour.'
    });
    if (reason === null) return;   // cancelled
    const form = document.getElementById('rejectForm');
    form.querySelector('input[name=rejection_reason]').value = reason;
    form.action = `/admin/tour-guide-bookings/${booking.id}/status`;
    await submitInPlace(form);
}

// Custom tour: approve or reject ONE add-on service on its provider's behalf.
async function adminServiceAction(serviceId, status) {
    if (!currentViewBooking) return;
    const booking = currentViewBooking;
    const submit = async (reason) => {
        const form = document.getElementById('serviceStatusForm');
        form.querySelector('input[name=service_id]').value = serviceId;
        form.querySelector('input[name=status]').value = status;
        form.querySelector('input[name=reason]').value = reason || '';
        form.action = `/admin/tour-guide-bookings/${booking.id}/service-status`;
        await submitInPlace(form);
    };
    if (status === 'rejected') {
        const reason = await openReason({
            title: 'Reject this service?',
            message: 'The tourist will see this reason. They can then edit and resubmit it, choose a different service, or remove it.',
            placeholder: 'e.g. The provider cannot serve on that date',
            confirmLabel: 'Reject Service',
            requiredMessage: 'Please enter a reason for rejecting this service.'
        });
        if (reason === null) return;   // cancelled
        await submit(reason);
        return;
    }
    if (status === 'completed') {
        openConfirm({
            icon: 'bi-trophy',
            iconColor: 'var(--purple)',
            iconBg: 'rgba(124,58,237,.1)',
            title: 'Mark this service completed?',
            message: 'This confirms the service was delivered. This cannot be undone.',
            confirmLabel: 'Mark Completed',
            confirmColor: 'var(--purple)',
            onConfirm: async () => {
                await submit('');
                closeConfirm();
                if (document.getElementById('viewModal').classList.contains('open')) document.body.style.overflow = 'hidden';
            }
        });
        return;
    }
    openConfirm({
        icon: 'bi-check-circle',
        iconColor: '#15803d',
        iconBg: '#dcfce7',
        title: 'Approve this service?',
        message: 'This approves the service on its provider behalf. The tourist and the provider will be notified.',
        confirmLabel: 'Approve',
        confirmColor: '#15803d',
        onConfirm: async () => {
                await submit('');
                closeConfirm();
                if (document.getElementById('viewModal').classList.contains('open')) document.body.style.overflow = 'hidden';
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
function openView(bookingId, touristName, touristEmail, typeLabel, packageName, meetingPoint, spotCount, guideName, guideEmail, tourDate, submitted, pax, total, statusLabel, statusClass, rejectionReason, notes, tourDateRaw, tourGuideId, canReassign, canComplete, canApprove, bookingRef, paymentRef, bookingType, serviceDetailsB64, autoCancelDeadline, itineraryB64, canReject, bookingStatus) {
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
    if (canReassign && bookingType !== 'custom') {
        reassignBtn.style.display = 'inline-flex';
        document.getElementById('viewReassignBtnLabel').textContent = statusClass === 'badge-reassign' ? 'Reassign Guide' : 'Change Guide';
    } else {
        reassignBtn.style.display = 'none';
    }

    const completeBtn = document.getElementById('viewCompleteBtn');
    completeBtn.style.display = (canComplete && bookingType !== 'custom') ? 'inline-flex' : 'none';

    const approveBtn = document.getElementById('viewApproveBtn');
    // Custom tour: the guide's Approve / Reject / Complete sit in the guide's own
    // row of the Approvals list below, next to each service's, not down here.
    approveBtn.style.display = (canApprove && bookingType !== 'custom') ? 'inline-flex' : 'none';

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
    if (bookingType === 'service_only' || bookingType === 'custom') {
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
            const statusColors = { approved: '#15803d', rejected: '#b91c1c', pending: '#b45309', completed: '#7c3aed' };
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
                    ? `Ride date: ${svc.date}${svc.time ? ' · ' + svc.time : ''}${svc.distance_km ? ' · ' + svc.distance_km + ' km' : ''}`
                    : (svc.is_accommodation === false
                        ? `Date: ${svc.date}`   // a plain add-on service (custom tour only)
                        : `Check-in: ${svc.date}${svc.end_date ? ' · Check-out: ' + svc.end_date : ''}${svc.nights ? ' · ' + svc.nights + ' night' + (svc.nights !== 1 ? 's' : '') : ''}`);
                row.innerHTML = `
                    <div style="display:flex;align-items:baseline;">
                        <span style="font-weight:700;font-size:.8rem;">${svc.is_transport ? '🚗' : (svc.is_accommodation === false ? '🛎️' : '🏨')} ${esc(svc.name)}</span>
                        ${leader()}
                        <span style="font-size:.72rem;font-weight:700;color:${statusColors[svc.status] || '#6b7280'};text-transform:capitalize;">${svc.status}</span>
                    </div>
                    <div style="display:flex;align-items:baseline;margin-top:2px;">
                        <span style="font-size:.75rem;color:var(--ink-3);">${dateLine}</span>
                        ${leader()}
                        <span style="font-size:.78rem;font-weight:700;">${formatPeso(svc.amount ?? 0)}</span>
                    </div>
                    ${svc.reason ? `<div style="font-size:.72rem;color:#b91c1c;font-style:italic;margin-top:2px;">"${esc(svc.reason)}"</div>` : ''}
                    ${(parsed.can_act && svc.service_id) ? `<div style="display:flex;gap:6px;margin-top:6px;">
                        ${svc.status !== 'approved' ? `<button type="button" onclick="adminServiceAction('${svc.service_id}','approved')" style="border:none;border-radius:999px;padding:4px 12px;background:#15803d;color:#fff;font-size:.7rem;font-weight:700;">Approve</button>` : ''}
                        ${svc.status !== 'rejected' ? `<button type="button" onclick="adminServiceAction('${svc.service_id}','rejected')" style="border:none;border-radius:999px;padding:4px 12px;background:#b91c1c;color:#fff;font-size:.7rem;font-weight:700;">Reject</button>` : ''}
                    </div>` : ''}
                    ${(parsed.can_complete && svc.service_id && svc.status === 'approved') ? `<div style="display:flex;gap:6px;margin-top:6px;">
                        <button type="button" onclick="adminServiceAction('${svc.service_id}','completed')" style="border:none;border-radius:999px;padding:4px 12px;background:#7c3aed;color:#fff;font-size:.7rem;font-weight:700;">Mark completed</button>
                    </div>` : ''}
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
                // Custom tour: the price split into its parts (itinerary charge + services)
                const customRowsHtml = parsed.custom ? `
                    <div style="display:flex;align-items:baseline;padding:3px 10px;">
                        <span style="font-size:.75rem;color:var(--ink-3);">Itinerary · ${parsed.custom.days} day${parsed.custom.days !== 1 ? 's' : ''} × ${formatPeso(parsed.custom.itinerary_rate_per_day)}</span>
                        ${leader()}
                        <span style="font-size:.78rem;font-weight:700;">${formatPeso(parsed.custom.itinerary_total)}</span>
                    </div>
                    <div style="display:flex;align-items:baseline;padding:3px 10px;margin-bottom:4px;">
                        <span style="font-size:.75rem;color:var(--ink-3);">Services</span>
                        ${leader()}
                        <span style="font-size:.78rem;font-weight:700;">${formatPeso(parsed.custom.services_total)}</span>
                    </div>` : '';
                breakdown.style.cssText = 'padding-top:8px;margin-top:4px;border-top:2px solid var(--border);';
                breakdown.innerHTML = `
                    ${customRowsHtml}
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
                        <span style="font-size:.75rem;font-weight:700;">${parsed.custom ? 'Remaining balance (80%)' : 'Collect in Cash'}</span>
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

    // Custom tour: the guide is one of the parts that needs approving, so it is
    // shown as the FIRST row of the same list as the services — same layout, its
    // own status, its own buttons — instead of a separate block far below.
    if (bookingType === 'custom') {
        const gEsc = (s) => { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; };
        const gColors = { pending: '#b45309', accepted: '#15803d', paid: '#1d4ed8', completed: '#7c3aed', rejected: '#b91c1c', cancelled: '#6b7280' };
        const gLeader = '<span style="flex:1;border-bottom:1px dotted #c7cdd6;margin:0 6px 3px;"></span>';
        const gBtn = (label, fn, bg) => `<button type="button" onclick="${fn}" style="border:none;border-radius:999px;padding:4px 12px;background:${bg};color:#fff;font-size:.7rem;font-weight:700;">${label}</button>`;
        const gActions = [
            canApprove  ? gBtn('Approve', 'approveFromView()', '#15803d') : '',
            canReject   ? gBtn('Reject', 'rejectFromView()', '#b91c1c') : '',
            canComplete ? gBtn('Mark completed', 'completeFromView()', '#7c3aed') : '',
            // A PAID tour can be handed to another guide (the old guide's blocked days
            // move to the new one). Before payment the tourist changes the guide themselves.
            canReassign ? gBtn('Change guide', 'reassignFromView()', '#b45309') : '',
        ].join('');
        const guideRow = document.createElement('div');
        guideRow.style.cssText = 'padding:6px 0;border-bottom:1px solid var(--border);';
        guideRow.innerHTML = `
            <div style="display:flex;align-items:baseline;">
                <span style="font-weight:700;font-size:.8rem;">🧭 ${gEsc(guideName || 'No guide assigned')}</span>
                ${gLeader}
                <span style="font-size:.72rem;font-weight:700;color:${gColors[bookingStatus] || '#6b7280'};">${gEsc(bookingStatus ? bookingStatus.charAt(0).toUpperCase() + bookingStatus.slice(1) : statusLabel)}</span>
            </div>
            <div style="font-size:.75rem;color:var(--ink-3);margin-top:2px;">Tour guide${guideEmail ? ' · ' + gEsc(guideEmail) : ''}${tourDate ? ' · ' + gEsc(tourDate) : ''}</div>
            ${(bookingStatus === 'rejected' && rejectionReason) ? `<div style="font-size:.72rem;color:#b91c1c;font-style:italic;margin-top:2px;">"${gEsc(rejectionReason)}"</div>` : ''}
            ${gActions ? `<div style="display:flex;gap:6px;margin-top:6px;">${gActions}</div>` : ''}
        `;
        servicesList.prepend(guideRow);
        servicesSection.style.display = '';
        servicesSection.querySelector('.view-label').textContent = 'Approvals';
    } else {
        servicesSection.querySelector('.view-label').textContent = 'Services';
    }

    // New: per-day itinerary — only meaningful for 'custom' bookings.
    const itinerarySection = document.getElementById('viewItinerarySection');
    const itineraryList = document.getElementById('viewItineraryList');
    itineraryList.innerHTML = '';
    if (itineraryB64) {
        try {
            const parsedItinerary = JSON.parse(atob(itineraryB64));
            const days = parsedItinerary.days ?? [];
            days.forEach((day, i) => {
                const row = document.createElement('div');
                row.style.cssText = i > 0 ? 'padding-top:8px;margin-top:6px;border-top:1px solid var(--border);' : '';
                const dateLabel = day.date ? new Date(day.date).toLocaleDateString('en-PH', { weekday: 'short', month: 'short', day: 'numeric' }) : '—';
                const spotsHtml = (day.spots ?? []).map(name => {
                    const d = document.createElement('div'); d.textContent = name ?? ''; return `<div style="font-size:.78rem;color:var(--ink);margin-top:2px;">📍 ${d.innerHTML}</div>`;
                }).join('');
                row.innerHTML = `<div style="font-size:.8rem;font-weight:700;color:var(--ink);">Day ${i + 1} · ${dateLabel}</div>${spotsHtml}`;
                itineraryList.appendChild(row);
            });
            itinerarySection.style.display = days.length > 0 ? '' : 'none';
        } catch {
            itinerarySection.style.display = 'none';
        }
    } else {
        itinerarySection.style.display = 'none';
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
    if (rejectionReason && bookingType !== 'custom') {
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
    // The window stayed open through an action that moved this booking to
    // another tab, so the list behind is out of date — refresh it now.
    if (window.__adminListStale) {
        window.__adminListStale = false;
        window.location.reload();
    }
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
// Payment Issues: reuse the Reassign modal, but post to the payment-issue route.
// openReassign() sets the form action synchronously before its first await,
// so overriding it right after the call is safe.
function openIssueReassign(issueId, touristName, packageName, bookingDate, reason, takenGuideId) {
    openReassign(issueId, touristName, packageName, bookingDate, reason, takenGuideId);
    document.getElementById('reassignForm').action =
        `/admin/tour-guide-bookings/payment-issues/${issueId}/reassign`;
}
async function resolveIssue(issueId) {
    const note = await openReason({
        title: 'Mark as resolved?',
        message: 'Use this when you handled it outside the system. The payment leaves this list.',
        placeholder: 'e.g. Handled with the tourist directly on Oct 7',
        confirmLabel: 'Mark Resolved',
        requiredMessage: 'Please add a short note.'
    });
    if (note === null) return;
    const form = document.getElementById('issueResolveForm');
    form.action = `/admin/tour-guide-bookings/payment-issues/${issueId}/resolve`;
    form.querySelector('input[name=resolution_note]').value = note;
    form.submit();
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