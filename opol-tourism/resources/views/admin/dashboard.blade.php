@extends('layouts.app')

@section('title', 'Admin Dashboard - Opol Tourism')

@push('styles')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
/* ── Design Tokens ─────────────────────────────────────────── */
:root {
    --red:        #b91c1c;
    --red-dark:   #7f1d1d;
    --red-mid:    #dc2626;
    --red-light:  #fef2f2;
    --white:      #ffffff;
    --off-white:  #f8f8f8;
    --border:     #eeeeee;
    --ink:        #18181b;
    --ink-2:      #52525b;
    --ink-3:      #a1a1aa;
    --success:    #16a34a;
    --amber:      #d97706;
    --blue:       #2563eb;
    --card-r:     18px;
}

/* ── Main content ──────────────────────────────────────────── */
.main-content {
    background: var(--off-white) !important;
    padding: 28px 28px 40px !important;
}

/* ── Top Bar ───────────────────────────────────────────────── */
.dash-topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 26px;
}
.dash-topbar-left h4 {
    font-size: 1.25rem;
    font-weight: 800;
    color: var(--ink);
    margin: 0;
    letter-spacing: -0.3px;
}
.dash-topbar-left p {
    font-size: 0.78rem;
    color: var(--ink-3);
    margin: 3px 0 0;
}
.dash-topbar-right {
    display: flex;
    align-items: center;
    gap: 10px;
}
.topbar-pill {
    display: flex;
    align-items: center;
    gap: 6px;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 999px;
    padding: 7px 16px;
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--ink-2);
    box-shadow: 0 1px 4px rgba(0,0,0,0.05);
}
.topbar-pill .dot {
    width: 7px; height: 7px;
    border-radius: 50%;
    background: var(--success);
}
.topbar-avatar {
    width: 36px; height: 36px;
    border-radius: 10px;
    background: linear-gradient(135deg, var(--red-dark), var(--red-mid));
    color: white;
    display: flex; align-items: center; justify-content: center;
    font-weight: 800;
    font-size: 0.85rem;
    box-shadow: 0 2px 8px rgba(185,28,28,0.35);
}

/* ── KPI Row ───────────────────────────────────────────────── */
.kpi-row {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 28px;
}
.kpi-box {
    background: var(--white);
    border-radius: var(--card-r);
    padding: 20px 22px;
    border: 1px solid var(--border);
    box-shadow: 0 1px 6px rgba(0,0,0,0.04);
    transition: transform 0.18s, box-shadow 0.18s;
    position: relative;
    overflow: hidden;
}
.kpi-box:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(0,0,0,0.08);
}
.kpi-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    margin-bottom: 14px;
}
.kpi-icon {
    width: 42px; height: 42px;
    border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 19px;
}
.kpi-icon.red    { background: var(--red-light);          color: var(--red); }
.kpi-icon.green  { background: rgba(22,163,74,0.1);       color: var(--success); }
.kpi-icon.amber  { background: rgba(217,119,6,0.1);       color: var(--amber); }
.kpi-icon.blue   { background: rgba(37,99,235,0.08);      color: var(--blue); }

.kpi-trend {
    font-size: 0.7rem;
    font-weight: 700;
    padding: 3px 9px;
    border-radius: 999px;
}
.kpi-trend.up    { background: rgba(22,163,74,0.1);  color: var(--success); }
.kpi-trend.flat  { background: rgba(0,0,0,0.05);     color: var(--ink-3); }
.kpi-trend.star  { background: rgba(245,158,11,0.1); color: #b45309; }

.kpi-val {
    font-size: 1.9rem;
    font-weight: 800;
    color: var(--ink);
    line-height: 1;
    letter-spacing: -0.5px;
}
.kpi-label {
    font-size: 0.72rem;
    color: var(--ink-3);
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-top: 4px;
}
/* Accent bar at bottom */
.kpi-box::after {
    content: '';
    position: absolute;
    bottom: 0; left: 0; right: 0;
    height: 3px;
    border-radius: 0 0 var(--card-r) var(--card-r);
}
.kpi-box.accent-red::after   { background: var(--red); }
.kpi-box.accent-green::after { background: var(--success); }
.kpi-box.accent-amber::after { background: var(--amber); }
.kpi-box.accent-blue::after  { background: var(--blue); }

/* ── Section Header ────────────────────────────────────────── */
.sec-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 14px;
}
.sec-title {
    font-size: 0.88rem;
    font-weight: 800;
    color: var(--ink);
    display: flex;
    align-items: center;
    gap: 7px;
}
.sec-title i { color: var(--red); }
.sec-link {
    font-size: 0.74rem;
    color: var(--red);
    font-weight: 700;
    text-decoration: none;
    display: flex; align-items: center; gap: 3px;
}
.sec-link:hover { color: var(--red-dark); }

/* ── Spot Photo Cards ──────────────────────────────────────── */
.spots-row {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 14px;
    margin-bottom: 28px;
}
.spot-card {
    border-radius: 16px;
    overflow: hidden;
    position: relative;
    height: 180px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.1);
    cursor: pointer;
    transition: transform 0.22s, box-shadow 0.22s;
}
.spot-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 10px 28px rgba(0,0,0,0.16);
}
.spot-card img {
    width: 100%; height: 100%;
    object-fit: cover;
    display: block;
}
.spot-card-placeholder {
    width: 100%; height: 100%;
    background: linear-gradient(135deg, #7f1d1d 0%, #b91c1c 100%);
    display: flex; align-items: center; justify-content: center;
    font-size: 3rem;
}
.spot-card-overlay {
    position: absolute;
    bottom: 0; left: 0; right: 0;
    background: linear-gradient(to top, rgba(0,0,0,0.78) 0%, transparent 100%);
    padding: 36px 14px 12px;
    color: white;
}
.spot-card-name {
    font-size: 0.88rem;
    font-weight: 800;
    margin-bottom: 3px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.spot-card-meta {
    font-size: 0.72rem;
    opacity: 0.75;
    display: flex;
    align-items: center;
    gap: 4px;
}
.spot-medal {
    position: absolute;
    top: 10px; left: 10px;
    background: rgba(0,0,0,0.55);
    backdrop-filter: blur(6px);
    color: white;
    font-size: 0.68rem;
    font-weight: 700;
    padding: 4px 10px;
    border-radius: 999px;
    display: flex; align-items: center; gap: 5px;
}

/* ── Main 2-col grid ───────────────────────────────────────── */
.dash-grid {
    display: grid;
    grid-template-columns: 1fr 330px;
    gap: 16px;
    margin-bottom: 26px;
}

/* ── White panel ───────────────────────────────────────────── */
.panel {
    background: var(--white);
    border-radius: var(--card-r);
    border: 1px solid var(--border);
    box-shadow: 0 1px 6px rgba(0,0,0,0.04);
    overflow: hidden;
}
.panel-head {
    padding: 16px 18px 12px;
    border-bottom: 1px solid var(--border);
}
.panel-body { padding: 14px 18px 18px; }
.panel-body-flush { padding: 0; }

/* ── Chart row ─────────────────────────────────────────────── */
.mini-charts {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
    margin-bottom: 18px;
}

/* ── List rows ─────────────────────────────────────────────── */
.rec-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 11px 16px;
    border-bottom: 1px solid var(--border);
    transition: background 0.12s;
}
.rec-item:last-child { border-bottom: none; }
.rec-item:hover { background: var(--red-light); }
.rec-thumb {
    width: 42px; height: 42px;
    border-radius: 10px;
    overflow: hidden;
    flex-shrink: 0;
    background: linear-gradient(135deg, #7f1d1d, #b91c1c);
    display: flex; align-items: center; justify-content: center;
    color: white;
    font-size: 1rem;
}
.rec-thumb img { width: 100%; height: 100%; object-fit: cover; }
.rec-info { flex: 1; min-width: 0; }
.rec-name { font-size: 0.82rem; font-weight: 700; color: var(--ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.rec-sub  { font-size: 0.7rem; color: var(--ink-3); margin-top: 1px; }
.rec-count {
    font-size: 0.72rem;
    font-weight: 800;
    color: var(--red);
    background: var(--red-light);
    padding: 3px 9px;
    border-radius: 999px;
    flex-shrink: 0;
}
.rank-num {
    width: 22px;
    font-size: 0.7rem;
    font-weight: 800;
    color: var(--ink-3);
    flex-shrink: 0;
    text-align: center;
}

.visit-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 16px;
    border-bottom: 1px solid var(--border);
    transition: background 0.12s;
}
.visit-item:last-child { border-bottom: none; }
.visit-item:hover { background: var(--red-light); }
.visit-avatar {
    width: 32px; height: 32px;
    border-radius: 8px;
    background: linear-gradient(135deg, var(--red-dark), var(--red-mid));
    color: white;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.7rem;
    font-weight: 800;
    flex-shrink: 0;
}
.visit-name { font-size: 0.8rem; font-weight: 600; color: var(--ink); flex: 1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.visit-spot { font-size: 0.74rem; color: var(--ink-3); flex: 1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.visit-time { font-size: 0.68rem; color: var(--ink-3); flex-shrink: 0; white-space: nowrap; }
.origin-badge { font-size: 0.65rem; background: var(--red-light); color: var(--red); padding: 2px 7px; border-radius: 999px; font-weight: 700; flex-shrink: 0; }

/* ── Earnings hero ─────────────────────────────────────────── */
.earnings-card {
    background: linear-gradient(135deg, #7f1d1d 0%, #b91c1c 55%, #991b1b 100%);
    border-radius: var(--card-r);
    padding: 22px 20px;
    color: white;
    position: relative;
    overflow: hidden;
    margin-bottom: 16px;
}
.earnings-card::before {
    content: '';
    position: absolute;
    top: -40px; right: -40px;
    width: 140px; height: 140px;
    background: rgba(255,255,255,0.06);
    border-radius: 50%;
}
.earnings-card::after {
    content: '';
    position: absolute;
    bottom: -30px; left: 60px;
    width: 100px; height: 100px;
    background: rgba(255,255,255,0.04);
    border-radius: 50%;
}
.ec-label { font-size: 0.7rem; opacity: 0.6; text-transform: uppercase; letter-spacing: 0.6px; }
.ec-value { font-size: 2rem; font-weight: 800; line-height: 1.1; margin: 5px 0 2px; letter-spacing: -0.5px; }
.ec-sub   { font-size: 0.7rem; opacity: 0.5; }
.ec-stats {
    display: flex;
    gap: 0;
    margin-top: 18px;
    padding-top: 14px;
    border-top: 1px solid rgba(255,255,255,0.15);
}
.ec-stat { flex: 1; }
.ec-stat + .ec-stat { border-left: 1px solid rgba(255,255,255,0.15); padding-left: 16px; }
.ec-stat-val   { font-size: 1.1rem; font-weight: 800; }
.ec-stat-label { font-size: 0.66rem; opacity: 0.5; text-transform: uppercase; margin-top: 1px; }

/* ── Origin bars ───────────────────────────────────────────── */
.origin-row {
    display: flex;
    align-items: center;
    padding: 9px 16px;
    gap: 10px;
    border-bottom: 1px solid var(--border);
}
.origin-row:last-child { border-bottom: none; }
.origin-label {
    width: 88px;
    font-size: 0.77rem;
    font-weight: 600;
    color: var(--ink-2);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    flex-shrink: 0;
}
.origin-track {
    flex: 1;
    height: 6px;
    background: var(--border);
    border-radius: 999px;
    overflow: hidden;
}
.origin-fill {
    height: 100%;
    border-radius: 999px;
    background: linear-gradient(90deg, var(--red-dark), var(--red-mid));
    transition: width 0.9s ease;
}
.origin-num {
    font-size: 0.72rem;
    font-weight: 700;
    color: var(--ink-3);
    width: 26px;
    text-align: right;
    flex-shrink: 0;
}

/* ── Bottom 3-col ──────────────────────────────────────────── */
.bottom-row {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 20px;
}
.stars { color: #f59e0b; font-size: 0.75rem; letter-spacing: 1px; }
</style>
@endpush

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">

        {{-- ── Top Bar ──────────────────────────────────────── --}}
        <div class="dash-topbar">
            <div class="dash-topbar-left">
                <h4>Opol Tourism Dashboard</h4>
                <p><i class="bi bi-calendar3 me-1"></i>{{ now()->format('l, F d Y') }} &nbsp;·&nbsp; Welcome back, {{ explode(' ', auth()->user()->full_name)[0] }}!</p>
            </div>
            <div class="dash-topbar-right">
                <div class="topbar-pill">
                    <span class="dot"></span>
                    {{ number_format($thisMonth['visits']) }} visits this month
                </div>
                <div class="topbar-avatar">
                    {{ strtoupper(substr(auth()->user()->full_name, 0, 1)) }}
                </div>
            </div>
        </div>

        {{-- ── KPI Row ──────────────────────────────────────── --}}
        <div class="kpi-row">
            <div class="kpi-box accent-red">
                <div class="kpi-top">
                    <div class="kpi-icon red"><i class="bi bi-geo-alt-fill"></i></div>
                    <span class="kpi-trend flat"><i class="bi bi-building"></i> Active</span>
                </div>
                <div class="kpi-val">{{ number_format($stats['total_spots']) }}</div>
                <div class="kpi-label">Tourist Spots</div>
            </div>
            <div class="kpi-box accent-green">
                <div class="kpi-top">
                    <div class="kpi-icon green"><i class="bi bi-eye-fill"></i></div>
                    <span class="kpi-trend up">+{{ $thisMonth['visits'] }} <i class="bi bi-arrow-up-short"></i></span>
                </div>
                <div class="kpi-val">{{ number_format($stats['total_visits']) }}</div>
                <div class="kpi-label">Total Visits</div>
            </div>
            <div class="kpi-box accent-amber">
                <div class="kpi-top">
                    <div class="kpi-icon amber"><i class="bi bi-people-fill"></i></div>
                    <span class="kpi-trend up">+{{ $thisMonth['users'] }} <i class="bi bi-arrow-up-short"></i></span>
                </div>
                <div class="kpi-val">{{ number_format($stats['total_users']) }}</div>
                <div class="kpi-label">Registered Users</div>
            </div>
            <div class="kpi-box accent-blue">
                <div class="kpi-top">
                    <div class="kpi-icon blue"><i class="bi bi-calendar-check-fill"></i></div>
                    <span class="kpi-trend star"><i class="bi bi-star-fill"></i> {{ number_format($avgGuideRating, 1) }}</span>
                </div>
                <div class="kpi-val">{{ $thisMonth['bookings'] }}</div>
                <div class="kpi-label">Bookings This Month</div>
            </div>
        </div>

        {{-- ── Most Visited Spots ────────────────────────────── --}}
        <div class="sec-header">
            <div class="sec-title"><i class="bi bi-images"></i> Most Visited Spots</div>
            <a href="{{ route('admin.spots.index') }}" class="sec-link">See all <i class="bi bi-arrow-right"></i></a>
        </div>
        <div class="spots-row">
            @forelse($topSpots->take(3) as $i => $spot)
            @php
                $spotModel = \App\Models\TouristAttraction::where('name', $spot->name)->first();
                $imgUrl = null;
                if ($spotModel) {
                    $raw = $spotModel->image_url ?? ($spotModel->images[0] ?? null);
                    if ($raw) $imgUrl = str_starts_with($raw, 'http') ? $raw : asset('storage/' . $raw);
                }
                $medals = ['🥇 Top 1', '🥈 Top 2', '🥉 Top 3'];
            @endphp
            <div class="spot-card">
                @if($imgUrl)
                    <img src="{{ $imgUrl }}" alt="{{ $spot->name }}" loading="lazy">
                @else
                    <div class="spot-card-placeholder">🏝️</div>
                @endif
                <span class="spot-medal">{{ $medals[$i] ?? '#'.($i+1) }}</span>
                <div class="spot-card-overlay">
                    <div class="spot-card-name">{{ $spot->name }}</div>
                    <div class="spot-card-meta">
                        <i class="bi bi-eye-fill"></i> {{ number_format($spot->visit_count) }} visits
                    </div>
                </div>
            </div>
            @empty
            <div class="col-12 text-center text-muted py-4 small">No spot data yet.</div>
            @endforelse
        </div>

        {{-- ── Main Grid ────────────────────────────────────── --}}
        <div class="dash-grid">
            {{-- Left --}}
            <div>
                <div class="mini-charts">
                    <div class="panel">
                        <div class="panel-head">
                            <div class="sec-title"><i class="bi bi-graph-up-arrow"></i> Visits Trend</div>
                            <small style="color:var(--ink-3);font-size:0.7rem;">Last 6 months</small>
                        </div>
                        <div class="panel-body" style="padding-top:10px;">
                            <canvas id="visitsChart" height="115"></canvas>
                        </div>
                    </div>
                    <div class="panel">
                        <div class="panel-head">
                            <div class="sec-title"><i class="bi bi-bar-chart-fill"></i> Bookings</div>
                            <small style="color:var(--ink-3);font-size:0.7rem;">Last 6 months</small>
                        </div>
                        <div class="panel-body" style="padding-top:10px;">
                            <canvas id="bookingsChart" height="115"></canvas>
                        </div>
                    </div>
                </div>

                <div class="sec-header">
                    <div class="sec-title"><i class="bi bi-clock-history"></i> Recent Visits</div>
                    <a href="{{ route('admin.reports.visitors') }}" class="sec-link">View all <i class="bi bi-arrow-right"></i></a>
                </div>
                <div class="panel panel-body-flush">
                    @forelse($recentVisits->take(6) as $visit)
                    <div class="visit-item">
                        <div class="visit-avatar">{{ strtoupper(substr($visit->full_name ?? 'A', 0, 1)) }}</div>
                        <div class="visit-name">{{ $visit->full_name ?? 'Anonymous' }}</div>
                        <div class="visit-spot"><i class="bi bi-geo-alt" style="color:var(--red);font-size:0.68rem;margin-right:2px;"></i>{{ $visit->spot_name }}</div>
                        @if($visit->origin)
                        <span class="origin-badge">{{ $visit->origin }}</span>
                        @endif
                        <div class="visit-time">{{ \Carbon\Carbon::parse($visit->visited_at)->diffForHumans(null, true) }}</div>
                    </div>
                    @empty
                    <div class="text-center text-muted py-5 small">No recent visits.</div>
                    @endforelse
                </div>
            </div>

            {{-- Right --}}
            <div>
                <div class="earnings-card">
                    <div class="ec-label"><i class="bi bi-cash-stack me-1"></i>Tour Earnings · {{ now()->format('M Y') }}</div>
                    <div class="ec-value">₱{{ number_format($thisMonth['earnings'], 2) }}</div>
                    <div class="ec-sub">Completed tours only</div>
                    <div class="ec-stats">
                        <div class="ec-stat">
                            <div class="ec-stat-val">{{ $thisMonth['bookings'] }}</div>
                            <div class="ec-stat-label">Bookings</div>
                        </div>
                        <div class="ec-stat">
                            <div class="ec-stat-val">{{ number_format($avgGuideRating, 1) }} ⭐</div>
                            <div class="ec-stat-label">Avg Rating</div>
                        </div>
                        <div class="ec-stat">
                            <div class="ec-stat-val">{{ $thisMonth['users'] }}</div>
                            <div class="ec-stat-label">New Users</div>
                        </div>
                    </div>
                </div>

                <div class="sec-header">
                    <div class="sec-title"><i class="bi bi-trophy-fill"></i> Top Spots</div>
                    <a href="{{ route('admin.reports.spots') }}" class="sec-link">All <i class="bi bi-arrow-right"></i></a>
                </div>
                <div class="panel panel-body-flush" style="margin-bottom:16px;">
                    @foreach($topSpots->take(5) as $i => $spot)
                    @php
                        $sm = \App\Models\TouristAttraction::where('name', $spot->name)->first();
                        $si = null;
                        if ($sm) { $r = $sm->image_url ?? ($sm->images[0] ?? null); if ($r) $si = str_starts_with($r,'http') ? $r : asset('storage/'.$r); }
                    @endphp
                    <div class="rec-item">
                        <span class="rank-num">{{ $i+1 }}</span>
                        <div class="rec-thumb" style="overflow:hidden;">
                            @if($si)<img src="{{ $si }}" alt="">@else🏝️@endif
                        </div>
                        <div class="rec-info">
                            <div class="rec-name">{{ $spot->name }}</div>
                            <div class="rec-sub stars">★★★★☆</div>
                        </div>
                        <span class="rec-count">{{ number_format($spot->visit_count) }}</span>
                    </div>
                    @endforeach
                </div>

                <div class="sec-header">
                    <div class="sec-title"><i class="bi bi-pin-map-fill"></i> Visitor Origins</div>
                </div>
                <div class="panel panel-body-flush">
                    @php $maxO = $visitorOrigin->max('count') ?: 1; @endphp
                    @forelse($visitorOrigin as $origin)
                    <div class="origin-row">
                        <div class="origin-label">{{ $origin->origin ?? 'Unknown' }}</div>
                        <div class="origin-track">
                            <div class="origin-fill" style="width:{{ round(($origin->count/$maxO)*100) }}%"></div>
                        </div>
                        <div class="origin-num">{{ $origin->count }}</div>
                    </div>
                    @empty
                    <div class="text-center text-muted py-3 small">No data yet.</div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- ── Bottom row ────────────────────────────────────── --}}
        <div class="bottom-row">
            <div class="panel">
                <div class="panel-head"><div class="sec-title"><i class="bi bi-pie-chart-fill"></i> Users by Role</div></div>
                <div class="panel-body">
                    <canvas id="rolesChart" height="155"></canvas>
                    @php
                        $rColors = ['admin'=>'#b91c1c','staff'=>'#d97706','barangay_staff'=>'#0891b2','tourist'=>'#16a34a','local_resident'=>'#888','tour_guide'=>'#7c3aed'];
                        $rLabels = ['admin'=>'Admin','staff'=>'Staff','barangay_staff'=>'Barangay Staff','tourist'=>'Tourist','local_resident'=>'Local Resident','tour_guide'=>'Tour Guide'];
                    @endphp
                    <div class="mt-3">
                        @foreach($userRoles as $role => $count)
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <div class="d-flex align-items-center gap-2">
                                <span style="width:8px;height:8px;border-radius:50%;background:{{ $rColors[$role]??'#999' }};display:inline-block;flex-shrink:0;"></span>
                                <small style="color:var(--ink-2);font-weight:600;font-size:0.73rem;">{{ $rLabels[$role] ?? ucfirst($role) }}</small>
                            </div>
                            <small style="font-weight:800;color:var(--ink-3);font-size:0.73rem;">{{ $count }}</small>
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="panel">
                <div class="panel-head"><div class="sec-title"><i class="bi bi-gender-ambiguous"></i> Visitors by Gender</div></div>
                <div class="panel-body" style="display:flex;flex-direction:column;align-items:center;">
                    <canvas id="sexChart" height="155"></canvas>
                </div>
            </div>

            <div class="panel">
                <div class="panel-head"><div class="sec-title"><i class="bi bi-pie-chart"></i> Booking Status</div></div>
                <div class="panel-body" style="display:flex;flex-direction:column;align-items:center;">
                    <canvas id="bookingStatusChart" height="155"></canvas>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const red      = '#b91c1c';
    const redLight = 'rgba(185,28,28,0.08)';
    const gridC    = 'rgba(0,0,0,0.03)';
    const tickFont = { size: 10 };
    const tickColor = '#a1a1aa';

    const lineOpts = {
        responsive: true,
        maintainAspectRatio: true,
        plugins: { legend: { display: false } },
        scales: {
            y: { beginAtZero: true, grid: { color: gridC }, ticks: { font: tickFont, color: tickColor } },
            x: { grid: { display: false },                  ticks: { font: tickFont, color: tickColor } },
        }
    };

    const vd = @json($visitsPerMonth);
    new Chart(document.getElementById('visitsChart'), {
        type: 'line',
        data: {
            labels: vd.map(d => d.month),
            datasets: [{
                data: vd.map(d => d.count),
                borderColor: red,
                backgroundColor: redLight,
                borderWidth: 2,
                fill: true,
                tension: 0.42,
                pointBackgroundColor: red,
                pointRadius: 3,
                pointHoverRadius: 5,
            }]
        },
        options: lineOpts,
    });

    const bd = @json($bookingsPerMonth);
    new Chart(document.getElementById('bookingsChart'), {
        type: 'bar',
        data: {
            labels: bd.map(d => d.month),
            datasets: [{
                data: bd.map(d => d.count),
                backgroundColor: 'rgba(185,28,28,0.65)',
                hoverBackgroundColor: red,
                borderRadius: 6,
                borderSkipped: false,
            }]
        },
        options: lineOpts,
    });

    const donutOpts = (legendPos = false) => ({
        responsive: true,
        maintainAspectRatio: true,
        plugins: {
            legend: legendPos
                ? { position: 'bottom', labels: { font: { size: 10 }, boxWidth: 10, padding: 10 } }
                : { display: false },
        },
        cutout: '62%',
    });

    const rd = @json($userRoles);
    const rColors = { admin:'#b91c1c', staff:'#d97706', barangay_staff:'#0891b2', tourist:'#16a34a', local_resident:'#888', tour_guide:'#7c3aed' };
    const rLabels = { admin:'Admin', staff:'Staff', barangay_staff:'Barangay Staff', tourist:'Tourist', local_resident:'Local', tour_guide:'Guide' };
    new Chart(document.getElementById('rolesChart'), {
        type: 'doughnut',
        data: {
            labels: Object.keys(rd).map(r => rLabels[r] ?? r),
            datasets: [{ data: Object.values(rd), backgroundColor: Object.keys(rd).map(r => rColors[r]??'#999'), borderWidth: 2, borderColor: '#fff', hoverOffset: 5 }]
        },
        options: donutOpts(),
    });

    const gd = @json($visitorSex);
    const gColors = { male:'#1d4ed8', female:'#b91c1c', other:'#888', 'prefer not to say':'#a1a1aa' };
    new Chart(document.getElementById('sexChart'), {
        type: 'doughnut',
        data: {
            labels: Object.keys(gd).map(s => s.charAt(0).toUpperCase()+s.slice(1)),
            datasets: [{ data: Object.values(gd), backgroundColor: Object.keys(gd).map(s => gColors[s.toLowerCase()]??'#aaa'), borderWidth: 2, borderColor: '#fff', hoverOffset: 5 }]
        },
        options: donutOpts('bottom'),
    });

    const bsd = @json($bookingStatuses);
    const bsColors = { pending:'#d97706', accepted:'#0891b2', completed:'#16a34a', rejected:'#b91c1c', cancelled:'#888', pending_confirmation:'#7c3aed' };
    const bsLabels = { pending:'Pending', accepted:'Accepted', completed:'Done', rejected:'Rejected', cancelled:'Cancelled', pending_confirmation:'Awaiting' };
    new Chart(document.getElementById('bookingStatusChart'), {
        type: 'doughnut',
        data: {
            labels: Object.keys(bsd).map(s => bsLabels[s]??s),
            datasets: [{ data: Object.values(bsd), backgroundColor: Object.keys(bsd).map(s => bsColors[s]??'#999'), borderWidth: 2, borderColor: '#fff', hoverOffset: 5 }]
        },
        options: donutOpts('bottom'),
    });
});
</script>
@endsection