@extends('layouts.app')

@section('title', 'Bookings Monitor - Barangay Staff')

@push('styles')
<style>
:root {
    --red:       #b91c1c;
    --red-light: #fef2f2;
    --white:     #ffffff;
    --off-white: #f5f5f7;
    --border:    #e8e8ed;
    --ink:       #18181b;
    --ink-2:     #52525b;
    --ink-3:     #a1a1aa;
    --success:   #16a34a;
    --amber:     #d97706;
    --blue:      #2563eb;
    --purple:    #7c3aed;
    --card-r:    14px;
}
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
.table-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; }
.table-card table { min-width: 900px; width: 100%; border-collapse:collapse; }
.table-card th { font-size:.63rem; font-weight:700; color:var(--ink-3); text-transform:uppercase; letter-spacing:.5px; padding:8px 9px; background:var(--off-white); border-bottom:1px solid var(--border); text-align:left; white-space:nowrap; }
.table-card td { font-size:.78rem; color:var(--ink); padding:8px 9px; border-bottom:1px solid var(--border); vertical-align:middle; }
.table-card tr:last-child td { border-bottom:none; }
.table-card tr:hover td { background:var(--red-light); }
.table-card tr.archived-row td { opacity:.6; }

/* ── Badges ── */
.badge { display:inline-flex; align-items:center; gap:4px; padding:3px 10px; border-radius:999px; font-size:.67rem; font-weight:700; white-space:nowrap; }
.badge-paid      { background:#dcfce7; color:#15803d; }
.badge-accepted  { background:rgba(37,99,235,.1); color:var(--blue); }
.badge-completed { background:rgba(124,58,237,.1); color:var(--purple); }
.badge-pending   { background:#fef9c3; color:#b45309; }
.badge-cancelled { background:var(--off-white); color:var(--ink-3); }
.badge-confirming{ background:#fef9c3; color:#b45309; }
.badge-archived  { background:var(--off-white); color:var(--ink-3); border:1px solid var(--border); }
.type-badge { display:inline-flex; align-items:center; gap:3px; padding:2px 8px; border-radius:999px; font-size:.62rem; font-weight:700; }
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

/* ── Icon-only view button ── */
.btn-icon { display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border-radius:9px; border:1.5px solid var(--border); background:var(--white); color:var(--ink-2); cursor:pointer; transition:all .12s; font-size:.82rem; }
.btn-icon:hover { border-color:var(--ink-2); background:var(--off-white); transform:translateY(-1px); }

/* ── Timestamps / refs ── */
.ts-tour { font-size:.72rem; font-weight:700; color:var(--ink); }
.ts-sub  { font-size:.63rem; color:var(--ink-3); }
.ref-hint { font-weight:600; color:var(--ink-3); cursor:default; display:inline-flex; align-items:center; gap:5px; font-size:.72rem; }
.truncate-cell { max-width: 150px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

/* ── View Details Modal (info only, no action footer) ── */
.modal-bd { position:fixed; inset:0; background:rgba(0,0,0,.5); backdrop-filter:blur(4px); z-index:9999; display:none; align-items:center; justify-content:center; padding:20px; }
.modal-bd.open { display:flex; }
.modal-box { background:var(--white); border-radius:18px; width:100%; max-width:640px; overflow:hidden; box-shadow:0 24px 64px rgba(0,0,0,.2); animation:mIn .2s ease; max-height:95vh; overflow-y:auto; }
@keyframes mIn { from{transform:scale(.95) translateY(10px);opacity:0} to{transform:scale(1) translateY(0);opacity:1} }
.modal-header { display:block; background:var(--white); padding:20px 24px; border-bottom:1px solid var(--border); }
.modal-header h5 { display:block; font-size:1.05rem; font-weight:800; color:var(--ink); margin:0 0 4px; line-height:1.3; }
.modal-header h5 i { color:var(--red); }
.modal-header p  { display:block; font-size:.8rem; color:var(--ink-3); margin:0; line-height:1.4; }
.modal-body   { padding:16px 20px; }
.modal-footer { padding:14px 20px; border-top:1px solid var(--border); display:flex; gap:8px; justify-content:flex-end; }
.view-row { display:flex; gap:12px; }
.view-section { margin-bottom:11px; }
.view-label { font-size:.6rem; font-weight:700; color:var(--ink-3); text-transform:uppercase; letter-spacing:.5px; margin-bottom:2px; }
.view-value { font-size:.82rem; font-weight:700; color:var(--ink); }
.view-sub { font-size:.7rem; color:var(--ink-3); margin-top:1px; }
.reason-box { background:#fffbeb; border:1px solid #fde68a; border-radius:10px; padding:10px 12px; margin-bottom:14px; font-size:.75rem; color:#92400e; }
.reason-box strong { display:block; margin-bottom:2px; }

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
                <h4><i class="bi bi-binoculars me-2" style="color:var(--red);"></i>Bookings Monitor</h4>
                <p>Custom tours and service bookings touching your barangay — view only</p>
            </div>
        </div>

        {{-- Type tabs — Custom Tour and Service Only only, no Package (per scope) --}}
        <div class="filter-group-label"><i class="bi bi-funnel"></i> Type</div>
        <div class="type-tabs">
            <a href="{{ request()->fullUrlWithQuery(['type'=>'all','status'=>$status]) }}"
               class="type-tab {{ $type==='all' ?'active':'' }}">
                <i class="bi bi-grid"></i> All Types
            </a>
            <a href="{{ request()->fullUrlWithQuery(['type'=>'custom','status'=>$status]) }}"
               class="type-tab {{ $type==='custom' ?'active':'' }}">
                <i class="bi bi-map"></i> Custom Tour
                <span class="tab-count">{{ $typeCounts['custom'] }}</span>
            </a>
            <a href="{{ request()->fullUrlWithQuery(['type'=>'service_only','status'=>$status]) }}"
               class="type-tab {{ $type==='service_only' ?'active':'' }}">
                <i class="bi bi-tools"></i> Service Only
                <span class="tab-count">{{ $typeCounts['service_only'] }}</span>
            </a>
        </div>

        {{-- Status tabs --}}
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
               class="type-tab {{ $status==='rejected' ?'active':'' }}">
                <i class="bi bi-x-circle"></i> Rejected
                <span class="tab-count">{{ $counts['rejected'] }}</span>
            </a>
            <a href="{{ request()->fullUrlWithQuery(['status'=>'cancelled','type'=>$type]) }}"
               class="type-tab {{ $status==='cancelled' ?'active':'' }}">
                <i class="bi bi-slash-circle"></i> Cancelled
                <span class="tab-count">{{ $counts['cancelled'] }}</span>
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
        <form method="GET" action="{{ route('barangay.bookings.index') }}" class="search-bar">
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
            <a href="{{ route('barangay.bookings.index', ['status'=>$status,'type'=>$type]) }}" style="border-radius:999px;padding:8px 16px;border:1.5px solid var(--border);color:var(--ink-2);font-size:.78rem;font-weight:700;text-decoration:none;display:inline-flex;align-items:center;gap:5px;">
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
                        <th>Status</th>
                        <th class="text-end">Details</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($bookings as $booking)
                    @php
                        $paymentRef = $booking->payment_reference ?? $booking->paymongo_link_id;

                        $typeCls = $booking->booking_type === 'custom' ? 'type-custom' : 'type-service';
                        $typeIcon = $booking->booking_type === 'custom' ? 'map' : 'tools';
                        $typeLabel = $booking->booking_type === 'custom' ? 'Custom Tour' : 'Service Only';

                        $serviceNamesLabel = $booking->booking_type === 'service_only'
                            ? \App\Models\Service::whereIn('id', $booking->services ?? [])->pluck('name')->implode(' + ')
                            : null;

                        $meetingDisplay = null;
                        if ($booking->meeting_point) {
                            $decoded = json_decode($booking->meeting_point, true);
                            $meetingDisplay = (is_array($decoded) && isset($decoded['distance_km']))
                                ? number_format($decoded['distance_km'], 1) . ' km route'
                                : $booking->meeting_point;
                        }

                        // Custom tour (read-only monitor view): the per-day itinerary and
                        // each add-on service's status and schedule — no prices, no actions.
                        $itinB64 = '';
                        $svcB64  = '';
                        if ($booking->booking_type === 'custom') {
                            // Decoded here because, if the model doesn't cast 'itinerary'
                            // to an array, it arrives as raw JSON text.
                            $bItinRaw = $booking->itinerary;
                            if (is_string($bItinRaw)) $bItinRaw = json_decode($bItinRaw, true);
                            if (!empty($bItinRaw)) {
                                $bSpotIds   = collect($bItinRaw)->pluck('spot_ids')->flatten()->unique()->values()->all();
                                $bSpotNames = \App\Models\TouristAttraction::whereIn('id', $bSpotIds)->pluck('name', 'id');
                                $bDays = collect($bItinRaw)->map(fn($day) => [
                                    'date'  => $day['date'] ?? null,
                                    'spots' => collect($day['spot_ids'] ?? [])->map(fn($sid) => $bSpotNames->get($sid, 'Unknown Spot'))->values(),
                                ])->values();
                                $itinB64 = base64_encode(json_encode(['days' => $bDays]));
                            }
                            if (!empty($booking->services)) {
                                $bSvcModels = \App\Models\Service::whereIn('id', $booking->services)->get()->keyBy('id');
                                $bSvc = \App\Models\BookingServiceStatus::where('booking_id', $booking->id)->get()->map(function ($row) use ($bSvcModels) {
                                    $svc = $bSvcModels->get($row->service_id);
                                    if (!$svc) return null;
                                    $isTransport = $svc->base_fare !== null || $svc->price_per_km !== null;
                                    $isAcc = (int) $svc->category_id === 23;
                                    if ($isAcc) {
                                        $when = $row->service_check_in
                                            ? \Carbon\Carbon::parse($row->service_check_in)->format('M d, Y') . ($row->service_check_out ? ' → ' . \Carbon\Carbon::parse($row->service_check_out)->format('M d, Y') : '')
                                            : '—';
                                    } else {
                                        $when = $row->service_date ? \Carbon\Carbon::parse($row->service_date)->format('M d, Y') : '—';
                                        if ($isTransport && $row->service_time) {
                                            $when .= ' · ' . \Carbon\Carbon::createFromFormat('H:i', substr($row->service_time, 0, 5))->format('g:i A');
                                        }
                                        if ($isTransport && $row->service_distance_km !== null) {
                                            $when .= ' · ' . number_format((float) $row->service_distance_km, 1) . ' km';
                                        }
                                    }
                                    return [
                                        'name'   => $svc->name,
                                        'kind'   => $isTransport ? 'transport' : ($isAcc ? 'stay' : 'other'),
                                        'status' => $row->status,
                                        'reason' => $row->rejection_reason,
                                        'when'   => $when,
                                    ];
                                })->filter()->values();
                                $svcB64 = base64_encode(json_encode(['services' => $bSvc]));
                            }
                        }

                        $badgeClass = match($booking->status) {
                            'paid'                 => 'badge-paid',
                            'partially_paid'       => 'badge-paid',
                            'accepted'             => 'badge-accepted',
                            'approved'             => 'badge-accepted',
                            'rejected'             => 'badge-cancelled',
                            'cancelled'            => 'badge-cancelled',
                            'completed'            => 'badge-completed',
                            'pending'              => 'badge-pending',
                            'pending_confirmation' => 'badge-confirming',
                            default                => 'badge-cancelled',
                        };
                        $badgeLabel = match($booking->status) {
                            'rejected'             => 'Rejected',
                            'cancelled'            => 'Cancelled',
                            'paid', 'partially_paid' => 'Paid',
                            'approved'             => 'Approved',
                            'pending_confirmation' => 'Confirming',
                            default                => ucfirst($booking->status),
                        };
                    @endphp
                    <tr class="{{ $booking->is_archived ? 'archived-row' : '' }}">
                        <td>
                            <div class="truncate-cell" style="font-weight:700;" title="{{ $booking->tourist?->full_name ?? '—' }}">{{ $booking->tourist?->full_name ?? '—' }}</div>
                        </td>
                        <td>
                            <span class="type-badge {{ $typeCls }}">
                                <i class="bi bi-{{ $typeIcon }}"></i> {{ $typeLabel }}
                            </span>
                            <div class="ts-sub" style="margin-top:2px;">
                                {{ $serviceNamesLabel ?? ($booking->package?->name ?? 'Custom Tour') }}
                            </div>
                            @if($meetingDisplay)
                            <div class="ts-sub truncate-cell" style="margin-top:2px;" title="{{ $meetingDisplay }}">
                                <i class="bi bi-geo-alt me-1"></i>{{ $meetingDisplay }}
                            </div>
                            @endif
                            {{-- Auto-cancel countdown — service_only pending only.
                                 Same mechanic as the admin bookings page. --}}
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
                            <div class="ts-tour">{{ \Carbon\Carbon::parse($booking->booking_date)->format('M d, Y') }}</div>
                        </td>
                        <td>
                            <div class="ts-sub">{{ \Carbon\Carbon::parse($booking->created_at)->format('M d, Y') }}</div>
                            <div class="ts-sub">{{ \Carbon\Carbon::parse($booking->created_at)->diffForHumans() }}</div>
                        </td>
                        <td>{{ $booking->group_size }} pax</td>
                        <td style="font-weight:700;color:var(--red);">₱{{ number_format($booking->total_price, 2) }}</td>
                        <td>
                            <span class="badge {{ $badgeClass }}">{{ $badgeLabel }}</span>
                            @if($booking->is_archived)
                            <span class="badge badge-archived" style="margin-top:3px;display:inline-flex;"><i class="bi bi-archive"></i> Archived</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <button
                                type="button"
                                class="btn-icon"
                                title="View details"
                                onclick="openView(
                                    '{{ addslashes($booking->tourist?->full_name ?? '—') }}',
                                    '{{ addslashes($booking->tourist?->email ?? '') }}',
                                    '{{ addslashes($typeLabel) }}',
                                    '{{ addslashes($serviceNamesLabel ?? ($booking->package?->name ?? 'Custom Tour')) }}',
                                    '{{ addslashes($meetingDisplay ?? '') }}',
                                    '{{ addslashes($booking->tourGuide?->full_name ?? '') }}',
                                    '{{ addslashes($booking->tourGuide?->email ?? '') }}',
                                    '{{ ($booking->booking_type === 'custom' && $booking->end_date && \Carbon\Carbon::parse($booking->end_date)->ne(\Carbon\Carbon::parse($booking->booking_date)))
                                        ? \Carbon\Carbon::parse($booking->booking_date)->format('M d, Y') . ' – ' . \Carbon\Carbon::parse($booking->end_date)->format('M d, Y')
                                        : \Carbon\Carbon::parse($booking->booking_date)->format('M d, Y') }}',
                                    '{{ \Carbon\Carbon::parse($booking->created_at)->format('M d, Y') }}',
                                    '{{ $booking->group_size }}',
                                    '{{ number_format($booking->total_price, 2) }}',
                                    '{{ addslashes($badgeLabel) }}',
                                    '{{ $badgeClass }}',
                                    '{{ (in_array($booking->status, ['rejected', 'cancelled']) || ($booking->booking_type === 'custom' && ($booking->guide_status ?? '') === 'rejected')) ? addslashes($booking->rejection_reason ?? '') : '' }}',
                                    '{{ addslashes($booking->notes ?? '') }}',
                                    '{{ $booking->id }}',
                                    '{{ addslashes($paymentRef ?? '') }}',
                                    '{{ $booking->booking_type }}',
                                    '{{ ($booking->booking_type === 'service_only' && $booking->status === 'pending') ? \Carbon\Carbon::parse($booking->created_at)->addHours(12)->toIso8601String() : '' }}',
                                    '{{ $svcB64 }}',
                                    '{{ $itinB64 }}',
                                    '{{ ($booking->booking_type === 'custom' && in_array($booking->status, ['pending', 'accepted', 'rejected'])) ? ($booking->guide_status ?? 'pending') : (($booking->booking_type === 'custom' && $booking->status === 'paid' && ($booking->guide_status ?? '') === 'completed') ? 'completed' : $booking->status) }}'
                                )"
                            ><i class="bi bi-eye"></i></button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" style="text-align:center;color:var(--ink-3);padding:32px;">
                            <i class="bi bi-calendar-x" style="font-size:2rem;display:block;margin-bottom:8px;"></i>
                            No bookings found for your barangay.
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

{{-- ── View Details Modal — informational only, no action footer ── --}}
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
                </div>
            </div>

            {{-- Custom tour (read-only): the guide and each add-on service in ONE list, each with
                 its own status, then the day-by-day itinerary. --}}
            <div id="viewServicesSection" class="view-section" style="display:none;">
                <div class="view-label">Approvals</div>
                <div id="viewServicesList"></div>
            </div>
            <div id="viewItinerarySection" class="view-section" style="display:none;">
                <div class="view-label">Itinerary</div>
                <div id="viewItineraryList"></div>
            </div>

            <div class="view-row" id="viewGuideRow">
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
                <div class="view-section" style="flex:1;">
                    <div class="view-label">Total</div>
                    <div class="view-value" style="color:var(--red);" id="viewTotal">—</div>
                </div>
            </div>

            <div class="view-row">
                <div class="view-section" style="flex:1;">
                    <div class="view-label">Booking Ref #</div>
                    <div class="view-value" style="font-family:monospace;font-size:.78rem;font-weight:600;" id="viewBookingRefTxt">—</div>
                </div>
                <div class="view-section" id="viewPaymentRefBox" style="flex:1;display:none;">
                    <div class="view-label">Payment Ref #</div>
                    <div class="view-value" style="font-family:monospace;font-size:.78rem;font-weight:600;" id="viewPaymentRefTxt">—</div>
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
        </div>
    </div>
</div>

<script>
function openView(touristName, touristEmail, typeLabel, packageName, meetingPoint, guideName, guideEmail, tourDate, submitted, pax, total, statusLabel, statusClass, rejectionReason, notes, bookingRef, paymentRef, bookingType, autoCancelDeadline, serviceDetailsB64, itineraryB64, guideKey) {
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

    // service_only has no guide concept — hide that row entirely
    const guideRow = document.getElementById('viewGuideRow');
    if (bookingType === 'service_only') {
        guideRow.style.display = 'none';
    } else {
        guideRow.style.display = '';
        document.getElementById('viewGuideName').textContent = guideName || 'No guide assigned';
        document.getElementById('viewGuideEmail').textContent = guideEmail || '';
    }
    document.getElementById('viewTourDate').textContent = tourDate || '—';
    document.getElementById('viewSubmitted').textContent = submitted || '—';
    document.getElementById('viewPax').textContent = pax ? `${pax} pax` : '—';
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

    document.getElementById('viewBookingRefTxt').textContent = bookingRef || '—';

    const paymentRefBox = document.getElementById('viewPaymentRefBox');
    if (paymentRef) {
        paymentRefBox.style.display = 'block';
        document.getElementById('viewPaymentRefTxt').textContent = paymentRef;
    } else {
        paymentRefBox.style.display = 'none';
    }

    // Custom tour: itinerary + add-on services (read-only)
    const esc = (s) => { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; };

    const itinSection = document.getElementById('viewItinerarySection');
    const itinList = document.getElementById('viewItineraryList');
    itinList.innerHTML = '';
    itinSection.style.display = 'none';
    if (itineraryB64) {
        try {
            const days = JSON.parse(atob(itineraryB64)).days ?? [];
            days.forEach((day, i) => {
                const row = document.createElement('div');
                row.style.cssText = i > 0 ? 'padding-top:8px;margin-top:6px;border-top:1px solid var(--border);' : '';
                const dateLabel = day.date ? new Date(day.date).toLocaleDateString('en-PH', { weekday: 'short', month: 'short', day: 'numeric' }) : '—';
                const spotsHtml = (day.spots ?? []).map(name => `<div style="font-size:.78rem;color:var(--ink);margin-top:2px;">📍 ${esc(name)}</div>`).join('');
                row.innerHTML = `<div style="font-size:.8rem;font-weight:700;color:var(--ink);">Day ${i + 1} · ${dateLabel}</div>${spotsHtml}`;
                itinList.appendChild(row);
            });
            if (days.length > 0) itinSection.style.display = '';
        } catch { /* leave hidden */ }
    }

    const svcSection = document.getElementById('viewServicesSection');
    const svcList = document.getElementById('viewServicesList');
    svcList.innerHTML = '';
    svcSection.style.display = 'none';
    if (serviceDetailsB64) {
        try {
            const services = JSON.parse(atob(serviceDetailsB64)).services ?? [];
            const colors = { approved: '#15803d', rejected: '#b91c1c', pending: '#b45309', completed: '#7c3aed' };
            const icons = { transport: '🚗', stay: '🏨', other: '🛎️' };
            services.forEach((svc, i) => {
                const row = document.createElement('div');
                row.style.cssText = 'padding:6px 0;' + (i > 0 ? 'border-top:1px solid var(--border);' : '');
                row.innerHTML = `
                    <div style="display:flex;justify-content:space-between;gap:8px;align-items:baseline;">
                        <span style="font-weight:700;font-size:.8rem;">${icons[svc.kind] || '🛎️'} ${esc(svc.name)}</span>
                        <span style="font-size:.72rem;font-weight:700;color:${colors[svc.status] || '#6b7280'};text-transform:capitalize;">${esc(svc.status)}</span>
                    </div>
                    <div style="font-size:.75rem;color:var(--ink-3);margin-top:2px;">${esc(svc.when)}</div>
                    ${svc.reason ? `<div style="font-size:.72rem;color:#b91c1c;font-style:italic;margin-top:2px;">"${esc(svc.reason)}"</div>` : ''}
                `;
                svcList.appendChild(row);
            });
            if (services.length > 0) svcSection.style.display = '';
        } catch { /* leave hidden */ }
    }

    // Custom tour: the guide is one of the parts, so it is the FIRST row of the same
    // list as the services — same layout, its own status (and reason, if it was
    // declined) — instead of a separate block. Read-only: no buttons here.
    const guideSectionBlock = document.getElementById('viewGuideSection');
    if (bookingType === 'custom') {
        const gColors = { pending: '#b45309', accepted: '#15803d', paid: '#1d4ed8', completed: '#7c3aed', rejected: '#b91c1c', cancelled: '#6b7280' };
        const key = guideKey || 'pending';
        const gRow = document.createElement('div');
        gRow.style.cssText = 'padding:6px 0;' + (svcList.children.length ? 'border-bottom:1px solid var(--border);' : '');
        gRow.innerHTML = `
            <div style="display:flex;justify-content:space-between;gap:8px;align-items:baseline;">
                <span style="font-weight:700;font-size:.8rem;">🧭 ${esc(guideName || 'No guide assigned')}</span>
                <span style="font-size:.72rem;font-weight:700;color:${gColors[key] || '#6b7280'};text-transform:capitalize;">${esc(key)}</span>
            </div>
            <div style="font-size:.75rem;color:var(--ink-3);margin-top:2px;">Tour guide${guideEmail ? ' · ' + esc(guideEmail) : ''}${tourDate ? ' · ' + esc(tourDate) : ''}</div>
            ${(key === 'rejected' && rejectionReason) ? `<div style="font-size:.72rem;color:#b91c1c;font-style:italic;margin-top:2px;">"${esc(rejectionReason)}"</div>` : ''}
        `;
        svcList.prepend(gRow);
        svcSection.style.display = '';
        if (guideSectionBlock) guideSectionBlock.style.display = 'none';
    } else if (guideSectionBlock) {
        guideSectionBlock.style.display = '';
    }

    document.getElementById('viewModal').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeView() {
    document.getElementById('viewModal').classList.remove('open');
    document.body.style.overflow = '';
}
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closeView();
});
</script>

{{-- ── Countdown timer engine — updates every timer-chip element (both
     the table rows and the View Details modal) once per minute.
     Deadline is created_at + 12h, computed server-side in PHP so this
     purely reads a fixed timestamp rather than guessing at booking age
     from anything client-side. Identical to the admin bookings page's
     own implementation. --}}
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