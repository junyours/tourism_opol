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
.main-content { background: var(--off-white) !important; padding: 20px 22px 48px !important; }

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

/* ── Type tabs ── */
.type-tabs { display:flex; gap:6px; margin-bottom:16px; flex-wrap:wrap; }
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
.table-card table { width:100%; border-collapse:collapse; }
.table-card th { font-size:.63rem; font-weight:700; color:var(--ink-3); text-transform:uppercase; letter-spacing:.5px; padding:10px 14px; background:var(--off-white); border-bottom:1px solid var(--border); text-align:left; white-space:nowrap; }
.table-card td { font-size:.78rem; color:var(--ink); padding:11px 14px; border-bottom:1px solid var(--border); vertical-align:middle; }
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

/* ── Modals ── */
.modal-bd { position:fixed; inset:0; background:rgba(0,0,0,.5); backdrop-filter:blur(4px); z-index:9999; display:none; align-items:center; justify-content:center; padding:20px; }
.modal-bd.open { display:flex; }
.modal-box { background:var(--white); border-radius:18px; width:100%; max-width:500px; overflow:hidden; box-shadow:0 24px 64px rgba(0,0,0,.2); animation:mIn .2s ease; max-height:90vh; overflow-y:auto; }
@keyframes mIn { from{transform:scale(.95) translateY(10px);opacity:0} to{transform:scale(1) translateY(0);opacity:1} }
.modal-header { background:linear-gradient(135deg,var(--red-dark),var(--red)); padding:20px; color:#fff; }
.modal-header h5 { font-size:1rem; font-weight:800; margin:0 0 4px; }
.modal-header p  { font-size:.78rem; opacity:.75; margin:0; }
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

/* ── View modal ── */
.view-row { display:flex; gap:14px; }
.view-section { margin-bottom:16px; }
.view-label { font-size:.63rem; font-weight:700; color:var(--ink-3); text-transform:uppercase; letter-spacing:.5px; margin-bottom:3px; }
.view-value { font-size:.85rem; font-weight:700; color:var(--ink); }
.view-sub { font-size:.72rem; color:var(--ink-3); margin-top:2px; }

@media(max-width:1300px) { .stat-row{grid-template-columns:repeat(3,1fr)} }
@media(max-width:700px)  { .stat-row{grid-template-columns:repeat(2,1fr)} }
</style>
@endpush

@section('content')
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

        {{-- Status stat cards --}}
        <div class="stat-row">
            <a href="{{ request()->fullUrlWithQuery(['status'=>'all','type'=>request('type','all')]) }}" class="stat-card {{ $status==='all'?'active':'' }}">
                <div class="stat-icon all"><i class="bi bi-grid-fill"></i></div>
                <div><div class="stat-val">{{ $counts['all'] }}</div><div class="stat-lbl">All</div></div>
            </a>
            <a href="{{ request()->fullUrlWithQuery(['status'=>'paid','type'=>request('type','all')]) }}" class="stat-card {{ $status==='paid'?'active':'' }}">
                <div class="stat-icon new"><i class="bi bi-cash-coin"></i></div>
                <div><div class="stat-val">{{ $counts['paid'] }}</div><div class="stat-lbl">Paid</div></div>
            </a>
            <a href="{{ request()->fullUrlWithQuery(['status'=>'accepted','type'=>request('type','all')]) }}" class="stat-card {{ $status==='accepted'?'active':'' }}">
                <div class="stat-icon acc"><i class="bi bi-check-circle-fill"></i></div>
                <div><div class="stat-val">{{ $counts['accepted'] }}</div><div class="stat-lbl">Accepted</div></div>
            </a>
            <a href="{{ request()->fullUrlWithQuery(['status'=>'completed','type'=>request('type','all')]) }}" class="stat-card {{ $status==='completed'?'active':'' }}">
                <div class="stat-icon done"><i class="bi bi-trophy-fill"></i></div>
                <div><div class="stat-val">{{ $counts['completed'] }}</div><div class="stat-lbl">Completed</div></div>
            </a>
            <a href="{{ request()->fullUrlWithQuery(['status'=>'archived','type'=>request('type','all')]) }}" class="stat-card {{ $status==='archived'?'active':'' }}">
                <div class="stat-icon arch"><i class="bi bi-archive-fill"></i></div>
                <div><div class="stat-val">{{ $counts['archived'] }}</div><div class="stat-lbl">Archived</div></div>
            </a>
        </div>

        {{-- Booking type tabs --}}
        @php
            // The 4 real "type" tabs should exit Reassigned mode entirely when clicked —
            // they represent booking type, not the reassignment status filter.
            $typeTabStatus = $status === 'rejected' ? 'all' : $status;
        @endphp
        <div class="type-tabs">
            <a href="{{ request()->fullUrlWithQuery(['type'=>'all','status'=>$typeTabStatus]) }}"
               class="type-tab {{ $type==='all' && $status!=='rejected' ?'active':'' }}">
                <i class="bi bi-grid"></i> All Types
                <span class="tab-count">{{ $counts['all'] }}</span>
            </a>
            <a href="{{ request()->fullUrlWithQuery(['type'=>'package','status'=>$typeTabStatus]) }}"
               class="type-tab {{ $type==='package' && $status!=='rejected' ?'active':'' }}">
                <i class="bi bi-box-seam"></i> Package
                <span class="tab-count">{{ $typeCounts['package'] }}</span>
            </a>
            <a href="{{ request()->fullUrlWithQuery(['type'=>'custom','status'=>$typeTabStatus]) }}"
               class="type-tab {{ $type==='custom' && $status!=='rejected' ?'active':'' }}">
                <i class="bi bi-map"></i> Custom Tour
                <span class="tab-count">{{ $typeCounts['custom'] }}</span>
            </a>
            <a href="{{ request()->fullUrlWithQuery(['type'=>'service_only','status'=>$typeTabStatus]) }}"
               class="type-tab {{ $type==='service_only' && $status!=='rejected' ?'active':'' }}">
                <i class="bi bi-tools"></i> Service Only
                <span class="tab-count">{{ $typeCounts['service_only'] }}</span>
            </a>
            <a href="{{ request()->fullUrlWithQuery(['status'=>'rejected','type'=>'all']) }}"
               class="type-tab reassign-tab {{ $status==='rejected'?'active':'' }}">
                <i class="bi bi-arrow-repeat"></i> Reassigned
                <span class="tab-count">{{ $counts['rejected'] }}</span>
            </a>
        </div>

        {{-- Search --}}
        <form method="GET" action="{{ route('admin.tour-guide-bookings.index') }}" class="search-bar">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="hidden" name="type"   value="{{ $type }}">
            <div class="search-input-wrap">
                <i class="bi bi-search"></i>
                <input type="text" name="search" class="search-input"
                    placeholder="Search by tourist or guide name..."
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
            <table>
                <thead>
                    <tr>
                        <th>Tourist</th>
                        <th>Booking</th>
                        <th>Guide</th>
                        <th>Tour Date</th>
                        <th>Submitted</th>
                        <th>Pax</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($bookings as $booking)
                    <tr class="{{ $booking->status === 'rejected' ? 'reassign-row' : '' }} {{ $booking->is_archived ? 'archived-row' : '' }}">
                        <td>
                            <div style="font-weight:700;">{{ $booking->tourist?->full_name ?? '—' }}</div>
                            <div class="ts-sub">{{ $booking->tourist?->email ?? '' }}</div>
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
                            <div style="font-weight:600;margin-top:4px;">
                                {{ $booking->package?->name ?? ($booking->service?->name ?? 'Custom Tour') }}
                            </div>
                            @if($booking->meeting_point)
                            <div class="ts-sub" style="margin-top:2px;">
                                <i class="bi bi-geo-alt me-1"></i>{{ $booking->meeting_point }}
                            </div>
                            @endif
                            @if($booking->booking_type === 'custom' && !empty($booking->spot_ids))
                            <div class="ts-sub" style="margin-top:2px;">
                                <i class="bi bi-pin-map me-1"></i>{{ count($booking->spot_ids) }} spot(s)
                            </div>
                            @endif
                        </td>
                        <td>
                            @if($booking->tourGuide)
                                <div style="font-weight:600;">{{ $booking->tourGuide->full_name }}</div>
                                <div class="ts-sub">{{ $booking->tourGuide->email }}</div>
                            @else
                                <span style="color:var(--ink-3);">No guide assigned</span>
                            @endif
                        </td>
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
                            @php
                                $badgeClass = match($booking->status) {
                                    'paid'                 => 'badge-paid',
                                    'accepted'             => 'badge-accepted',
                                    'rejected'             => 'badge-reassign',
                                    'completed'            => 'badge-completed',
                                    'pending'              => 'badge-pending',
                                    'pending_confirmation' => 'badge-confirming',
                                    default                => 'badge-cancelled',
                                };
                                $badgeLabel = match($booking->status) {
                                    'rejected'             => 'Needs Reassignment',
                                    'paid'                 => 'Paid',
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
                                        '{{ addslashes($booking->package?->name ?? $booking->service?->name ?? 'Custom Tour') }}',
                                        '{{ addslashes($booking->meeting_point ?? '') }}',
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
                                        {{ (!$booking->is_archived && in_array($booking->status, ['rejected', 'paid'])) ? 'true' : 'false' }},
                                        {{ (!$booking->is_archived && in_array($booking->status, ['paid', 'pending', 'accepted'])) ? 'true' : 'false' }}
                                    )"
                                ><i class="bi bi-eye"></i></button>

                                {{-- Approve: hidden for package bookings — paid already implies approved --}}
                                @if($booking->booking_type !== 'package' && in_array($booking->status, ['paid', 'pending']))
                                <form method="POST" action="{{ route('admin.tour-guide-bookings.status', $booking->id) }}">
                                    @csrf
                                    <input type="hidden" name="status" value="accepted">
                                    <button type="submit" class="btn-icon icon-approve" title="Approve"><i class="bi bi-check-circle"></i></button>
                                </form>
                                @endif

                                {{-- Archive / Restore: replaces the old Reject + Cancel/Delete buttons --}}
                                @if($booking->is_archived)
                                <form method="POST" action="{{ route('admin.tour-guide-bookings.unarchive', $booking->id) }}">
                                    @csrf
                                    <button type="submit" class="btn-icon icon-restore" title="Restore"><i class="bi bi-box-arrow-up"></i></button>
                                </form>
                                @else
                                <form method="POST" action="{{ route('admin.tour-guide-bookings.archive', $booking->id) }}"
                                    onsubmit="return confirm('Archive this booking? It will be hidden from the active list but not deleted.')">
                                    @csrf
                                    <button type="submit" class="btn-icon icon-archive" title="Archive"><i class="bi bi-archive"></i></button>
                                </form>
                                @endif

                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" style="text-align:center;color:var(--ink-3);padding:32px;">
                            <i class="bi bi-calendar-x" style="font-size:2rem;display:block;margin-bottom:8px;"></i>
                            No bookings found.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>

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
            <p style="font-size:.78rem;color:var(--ink-3);margin-bottom:12px;">Select a new tour guide:</p>
            <form id="reassignForm" method="POST">
                @csrf
                <div id="guideList">
                    @forelse($guides as $guide)
                    <label class="guide-option" onclick="selectGuide(this)">
                        <input type="radio" name="tour_guide_id" value="{{ $guide->id }}" required>
                        <div style="flex:1;">
                            <div class="guide-name">{{ $guide->full_name }}</div>
                            <div class="guide-meta">{{ $guide->email }}</div>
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
        <div class="modal-header">
            <h5><i class="bi bi-eye me-2"></i>Booking Details</h5>
            <p id="viewSubtitle">Full booking information</p>
        </div>
        <div class="modal-body">
            <div class="view-section">
                <div class="view-label">Tourist</div>
                <div class="view-value" id="viewTouristName">—</div>
                <div class="view-sub" id="viewTouristEmail"></div>
            </div>

            <div class="view-section">
                <div class="view-label">Booking</div>
                <div class="view-value"><span id="viewTypeLabel"></span> · <span id="viewPackageName"></span></div>
                <div class="view-sub" id="viewMeetingPoint" style="display:none;"><i class="bi bi-geo-alt me-1"></i><span></span></div>
                <div class="view-sub" id="viewSpotCount" style="display:none;"><i class="bi bi-pin-map me-1"></i><span></span> spot(s)</div>
            </div>

            <div class="view-row">
                <div class="view-section" style="flex:1;">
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
                <div class="view-section" style="flex:1;">
                    <div class="view-label">Total</div>
                    <div class="view-value" style="color:var(--red);" id="viewTotal">—</div>
                </div>
            </div>

            <div class="view-section">
                <div class="view-label">Status</div>
                <span class="badge" id="viewStatusBadge">—</span>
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
            <button type="button" id="viewCompleteBtn" onclick="completeFromView()" style="display:none;border-radius:999px;padding:8px 16px;border:none;background:var(--purple);color:#fff;font-size:.78rem;font-weight:700;align-items:center;gap:5px;">
                <i class="bi bi-trophy"></i> Mark Completed
            </button>
            <button type="button" id="viewReassignBtn" onclick="reassignFromView()" style="display:none;border-radius:999px;padding:8px 16px;border:none;background:var(--amber);color:#fff;font-size:.78rem;font-weight:700;align-items:center;gap:5px;">
                <i class="bi bi-arrow-repeat"></i> <span id="viewReassignBtnLabel">Reassign Guide</span>
            </button>
        </div>
    </div>
</div>

<form id="completeForm" method="POST" style="display:none;">
    @csrf
    <input type="hidden" name="status" value="completed">
</form>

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
    if (!confirm('Mark this booking as completed?')) return;
    const form = document.getElementById('completeForm');
    form.action = `/admin/tour-guide-bookings/${currentViewBooking.id}/status`;
    form.submit();
}
</script>

<script>
function openView(bookingId, touristName, touristEmail, typeLabel, packageName, meetingPoint, spotCount, guideName, guideEmail, tourDate, submitted, pax, total, statusLabel, statusClass, rejectionReason, notes, tourDateRaw, tourGuideId, canReassign, canComplete) {
    currentViewBooking = {
        id: bookingId,
        touristName: touristName,
        packageName: packageName,
        tourDateRaw: tourDateRaw,
        rejectionReason: rejectionReason,
        tourGuideId: tourGuideId,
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

    const spotBox = document.getElementById('viewSpotCount');
    if (spotCount) {
        spotBox.style.display = 'block';
        spotBox.querySelector('span').textContent = spotCount;
    } else {
        spotBox.style.display = 'none';
    }

    document.getElementById('viewGuideName').textContent = guideName || 'No guide assigned';
    document.getElementById('viewGuideEmail').textContent = guideEmail || '';
    document.getElementById('viewTourDate').textContent = tourDate || '—';
    document.getElementById('viewSubmitted').textContent = submitted || '—';
    document.getElementById('viewPax').textContent = pax ? `${pax} pax` : '—';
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

    document.getElementById('viewModal').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeView() {
    document.getElementById('viewModal').classList.remove('open');
    document.body.style.overflow = '';
}
</script>

<script>
function openReassign(bookingId, touristName, packageName, bookingDate, reason, currentGuideId) {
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
    document.querySelectorAll('.guide-option').forEach(opt => {
        const input = opt.querySelector('input[type=radio]');
        const icon  = opt.querySelector('.check-icon');
        if (input.value === currentGuideId) {
            opt.style.opacity = '0.4';
            opt.style.pointerEvents = 'none';
            opt.title = 'Current guide';
        } else {
            opt.style.opacity = '1';
            opt.style.pointerEvents = 'auto';
            opt.title = '';
        }
        opt.classList.remove('selected');
        if (icon) icon.style.display = 'none';
        input.checked = false;
    });
    document.getElementById('reassignModal').classList.add('open');
    document.body.style.overflow = 'hidden';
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
    if (e.key === 'Escape') { closeReassign(); closeView(); }
});
</script>
@endsection