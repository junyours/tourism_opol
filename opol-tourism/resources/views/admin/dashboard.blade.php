@extends('layouts.app')

@section('title', 'Admin Dashboard - Opol Tourism')

@push('styles')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
/* ── Design Tokens ───────────────────────────────────────────── */
:root {
    --red:        #b91c1c;
    --red-dark:   #7f1d1d;
    --red-mid:    #dc2626;
    --red-light:  #fef2f2;
    --white:      #ffffff;
    --off-white:  #f5f5f7;
    --border:     #e8e8ed;
    --ink:        #18181b;
    --ink-2:      #52525b;
    --ink-3:      #a1a1aa;
    --success:    #16a34a;
    --amber:      #d97706;
    --blue:       #2563eb;
    --purple:     #7c3aed;
    --card-r:     14px;
}
.main-content { background: var(--off-white) !important; padding: 20px 22px 48px !important; }
.dash-topbar { display:flex; align-items:center; justify-content:space-between; margin-bottom:14px; flex-wrap:wrap; gap:10px; }
.dash-topbar-left h4 { font-size:1.15rem; font-weight:800; color:var(--ink); margin:0; }
.dash-topbar-left p  { font-size:.74rem; color:var(--ink-3); margin:2px 0 0; }
.period-bar { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:8px; background:var(--white); border:1px solid var(--border); border-radius:999px; padding:5px 8px 5px 14px; box-shadow:0 1px 6px rgba(0,0,0,.04); }
.period-bar-left  { display:flex; align-items:center; gap:8px; }
.period-bar-label { font-size:.62rem; font-weight:700; color:var(--ink-3); text-transform:uppercase; letter-spacing:.6px; }
.period-toggle    { display:flex; gap:2px; }
.period-btn { border:none; background:none; border-radius:999px; padding:5px 16px; font-size:.74rem; font-weight:700; color:var(--ink-3); cursor:pointer; transition:all .14s; white-space:nowrap; }
.period-btn.active { background:var(--red); color:#fff; box-shadow:0 2px 8px rgba(185,28,28,.25); }
.period-btn:not(.active):hover { background:var(--off-white); color:var(--ink-2); }
.period-bar-right { display:flex; align-items:center; gap:6px; flex-wrap:wrap; }
.filter-pill { display:flex; align-items:stretch; gap:0; background:var(--off-white); border:1.5px solid var(--border); border-radius:999px; overflow:hidden; cursor:pointer; transition:border-color .15s,background .15s; user-select:none; }
.filter-pill:hover     { border-color:rgba(185,28,28,.4); background:var(--red-light); }
.filter-pill:focus-within { border-color:var(--red); box-shadow:0 0 0 2px rgba(185,28,28,.12); }
.fp-label { display:flex; align-items:center; gap:4px; font-size:.61rem; font-weight:700; color:var(--ink-3); text-transform:uppercase; letter-spacing:.4px; padding:7px 0 7px 13px; white-space:nowrap; pointer-events:none; }
.fp-label i { color:var(--red); font-size:.72rem; }
.fp-sel-wrap { position:relative; display:flex; align-items:center; }
.fp-sel-wrap::after { content:'▾'; font-size:.64rem; color:var(--ink-3); position:absolute; right:10px; pointer-events:none; }
.fp-sel-wrap select { border:none; outline:none; background:transparent; font-family:inherit; font-size:.73rem; font-weight:600; color:var(--ink); cursor:pointer; appearance:none; -webkit-appearance:none; padding:7px 28px 7px 7px; }
.week-input-pill { display:none; align-items:stretch; gap:0; background:var(--off-white); border:1.5px solid var(--border); border-radius:999px; overflow:hidden; cursor:pointer; transition:border-color .15s,background .15s; user-select:none; }
.week-input-pill:hover      { border-color:rgba(185,28,28,.4); background:var(--red-light); }
.week-input-pill:focus-within { border-color:var(--red); box-shadow:0 0 0 2px rgba(185,28,28,.12); }
.week-input-pill input[type="week"]::-webkit-calendar-picker-indicator { width:18px; height:18px; cursor:pointer; opacity:0.6; }
.week-input-pill input[type="week"] { border:none; outline:none; background:transparent; font-family:inherit; font-size:.73rem; font-weight:600; color:var(--ink); cursor:pointer; appearance:auto; -webkit-appearance:auto; padding:7px 14px 7px 4px; min-width:0; }
.filter-reset { border:1.5px solid var(--border); background:none; border-radius:999px; padding:6px 14px; font-size:.68rem; font-weight:700; color:var(--ink-3); cursor:pointer; transition:all .12s; white-space:nowrap; }
.filter-reset:hover { background:var(--red-light); color:var(--red); border-color:#fecaca; }
.filter-monthly, .filter-weekly { display:none; }
.active-chip { display:inline-flex; align-items:center; gap:5px; background:var(--red-light); color:var(--red); font-size:.67rem; font-weight:700; padding:3px 11px; border-radius:999px; border:1px solid #fecaca; margin-bottom:14px; }
.main-cards-row { display:grid; grid-template-columns:195px 1fr 1fr; gap:12px; margin-bottom:12px; align-items:stretch; }
.hero-card { background:linear-gradient(155deg,#7f1d1d 0%,#b91c1c 58%,#9b1c1c 100%); border-radius:var(--card-r); padding:20px 16px 16px; color:#fff; position:relative; overflow:hidden; display:flex; flex-direction:column; justify-content:space-between; box-shadow:0 4px 20px rgba(185,28,28,.22); }
.hero-card::before { content:''; position:absolute; top:-28px; right:-28px; width:110px; height:110px; background:rgba(255,255,255,.07); border-radius:50%; }
.hero-card::after  { content:''; position:absolute; bottom:-18px; left:20px; width:72px; height:72px; background:rgba(255,255,255,.04); border-radius:50%; }
.hc-eyebrow { font-size:.62rem; font-weight:700; opacity:.6; text-transform:uppercase; letter-spacing:.7px; }
.hc-val     { font-size:2.6rem; font-weight:900; line-height:1; letter-spacing:-1px; margin:8px 0 3px; transition:opacity .25s; }
.hc-val.loading { opacity:.28; }
.hc-sub     { font-size:.68rem; opacity:.5; }
.hc-badge   { display:inline-flex; align-items:center; gap:4px; background:rgba(255,255,255,.14); border-radius:999px; padding:4px 11px; font-size:.63rem; font-weight:700; margin-top:16px; width:fit-content; }
.dash-card { background:var(--white); border-radius:var(--card-r); border:1px solid var(--border); box-shadow:0 1px 5px rgba(0,0,0,.04); overflow:hidden; display:flex; flex-direction:column; }
.dc-head { padding:11px 14px 9px; border-bottom:1px solid var(--border); display:flex; align-items:center; gap:6px; flex-shrink:0; }
.dc-head-title { font-size:.79rem; font-weight:800; color:var(--ink); }
.dc-head i { color:var(--red); font-size:.82rem; }
.dc-body { padding:12px 14px 14px; flex:1; }
.gender-split { display:flex; gap:8px; margin-bottom:11px; }
.gender-half  { flex:1; border-radius:10px; padding:10px 8px; text-align:center; border:1.5px solid transparent; }
.gender-half.m { background:rgba(37,99,235,.06); border-color:rgba(37,99,235,.16); }
.gender-half.f { background:rgba(185,28,28,.06); border-color:rgba(185,28,28,.16); }
.gh-emoji { font-size:1.3rem; display:block; margin-bottom:3px; }
.gh-num   { font-size:1.35rem; font-weight:900; line-height:1; transition:opacity .2s; }
.gh-num.loading { opacity:.28; }
.gh-num.mc { color:var(--blue); }
.gh-num.fc { color:var(--red); }
.gh-pct   { font-size:.63rem; color:var(--ink-3); font-weight:600; margin-top:1px; }
.gh-lbl   { font-size:.58rem; text-transform:uppercase; letter-spacing:.5px; font-weight:700; color:var(--ink-3); margin-top:1px; }
.g-bar-wrap { height:5px; background:var(--border); border-radius:999px; overflow:hidden; margin-bottom:5px; }
.g-bar { height:100%; border-radius:999px; background:linear-gradient(90deg,var(--blue) 0%,var(--red) 100%); transition:width .7s cubic-bezier(.4,0,.2,1); }
.g-foot { display:flex; justify-content:space-between; font-size:.61rem; color:var(--ink-3); font-weight:600; }
.origins-scroll { max-height:200px; overflow-y:auto; padding:10px 14px; }
.origins-scroll::-webkit-scrollbar { width:3px; }
.origins-scroll::-webkit-scrollbar-thumb { background:var(--border); border-radius:999px; }
.ori-item  { display:flex; align-items:center; gap:8px; padding:5px 0; border-bottom:1px solid var(--border); }
.ori-item:last-child { border-bottom:none; }
.ori-rank  { width:15px; font-size:.59rem; font-weight:800; color:var(--ink-3); flex-shrink:0; text-align:center; }
.ori-name  { width:86px; font-size:.71rem; font-weight:600; color:var(--ink-2); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; flex-shrink:0; }
.ori-bar   { flex:1; height:5px; background:var(--border); border-radius:999px; overflow:hidden; }
.ori-fill  { height:100%; border-radius:999px; background:linear-gradient(90deg,var(--red-dark),var(--red-mid)); transition:width .7s ease; }
.ori-cnt   { font-size:.67rem; font-weight:700; color:var(--ink-3); width:28px; text-align:right; flex-shrink:0; }
.ori-empty { font-size:.72rem; color:var(--ink-3); text-align:center; padding:18px 0; }
.sub-cards-row { display:grid; grid-template-columns:repeat(4,1fr); gap:10px; margin-bottom:20px; }
.sub-card { background:var(--white); border-radius:var(--card-r); border:1px solid var(--border); padding:13px 14px; box-shadow:0 1px 4px rgba(0,0,0,.04); display:flex; align-items:center; gap:11px; transition:transform .18s,box-shadow .18s; position:relative; overflow:hidden; }
.sub-card:hover { transform:translateY(-2px); box-shadow:0 5px 16px rgba(0,0,0,.08); }
.sub-card::after { content:''; position:absolute; bottom:0; left:0; right:0; height:3px; border-radius:0 0 var(--card-r) var(--card-r); }
.sub-card.cr::after { background:var(--red); }
.sub-card.ca::after { background:var(--amber); }
.sub-card.cp::after { background:var(--purple); }
.sub-card.cb::after { background:var(--blue); }
.si { width:37px; height:37px; border-radius:10px; flex-shrink:0; display:flex; align-items:center; justify-content:center; font-size:16px; }
.si.r { background:var(--red-light); color:var(--red); }
.si.a { background:rgba(217,119,6,.1); color:var(--amber); }
.si.p { background:rgba(124,58,237,.1); color:var(--purple); }
.si.b { background:rgba(37,99,235,.08); color:var(--blue); }
.sv  { font-size:1.5rem; font-weight:900; color:var(--ink); line-height:1; letter-spacing:-.5px; }
.sl  { font-size:.61rem; font-weight:700; color:var(--ink-3); text-transform:uppercase; letter-spacing:.5px; margin-top:2px; }
.sm  { font-size:.59rem; color:var(--ink-3); margin-top:1px; }
.charts-row { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:20px; }
.chart-panel { background:var(--white); border-radius:var(--card-r); border:1px solid var(--border); box-shadow:0 1px 5px rgba(0,0,0,.04); overflow:hidden; }
.cp-head { padding:11px 14px 8px; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; }
.cp-ttl  { font-size:.79rem; font-weight:800; color:var(--ink); display:flex; align-items:center; gap:6px; }
.cp-ttl i { color:var(--red); }
.cp-body { padding:10px 13px 13px; }
.sec-hd  { display:flex; align-items:center; justify-content:space-between; margin-bottom:11px; }
.sec-ttl { font-size:.86rem; font-weight:800; color:var(--ink); display:flex; align-items:center; gap:7px; flex-wrap:wrap; }
.sec-ttl i { color:var(--red); }
.sec-lnk { font-size:.72rem; color:var(--red); font-weight:700; text-decoration:none; display:flex; align-items:center; gap:3px; }
.sec-lnk:hover { color:var(--red-dark); }
.p-chip { display:inline-flex; align-items:center; background:var(--red-light); color:var(--red); font-size:.62rem; font-weight:700; padding:2px 9px; border-radius:999px; border:1px solid #fecaca; }
.rated-note { font-size:.61rem; color:var(--ink-3); font-weight:500; background:var(--off-white); border:1px solid var(--border); border-radius:999px; padding:2px 9px; }
.spots-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:12px; margin-bottom:22px; }
.spot-card { border-radius:13px; overflow:hidden; position:relative; height:178px; cursor:pointer; box-shadow:0 2px 10px rgba(0,0,0,.1); transition:transform .22s,box-shadow .22s; border:1px solid var(--border); }
.spot-card:hover { transform:translateY(-4px); box-shadow:0 10px 28px rgba(0,0,0,.18); }
.spot-card img { width:100%; height:100%; object-fit:cover; display:block; }
.sc-ph { width:100%; height:100%; background:linear-gradient(135deg,#7f1d1d,#b91c1c); display:flex; align-items:center; justify-content:center; font-size:2.5rem; }
.sc-ov { position:absolute; bottom:0; left:0; right:0; background:linear-gradient(to top,rgba(0,0,0,.82) 0%,transparent 100%); padding:36px 12px 10px; color:#fff; }
.sc-ovn { font-size:.87rem; font-weight:800; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-bottom:3px; }
.sc-ovm { font-size:.68rem; opacity:.75; display:flex; align-items:center; gap:4px; }
.sc-rank { position:absolute; top:9px; left:9px; background:rgba(0,0,0,.52); backdrop-filter:blur(6px); color:#fff; font-size:.64rem; font-weight:700; padding:3px 9px; border-radius:999px; }
.sc-star { position:absolute; top:9px; right:9px; background:rgba(0,0,0,.52); backdrop-filter:blur(6px); color:#f59e0b; font-size:.64rem; font-weight:800; padding:3px 9px; border-radius:999px; display:flex; align-items:center; gap:3px; }
.sc-hint { position:absolute; bottom:9px; right:9px; background:rgba(255,255,255,.16); backdrop-filter:blur(4px); color:#fff; font-size:.6rem; font-weight:700; padding:2px 8px; border-radius:999px; opacity:0; transition:opacity .2s; }
.spot-card:hover .sc-hint { opacity:1; }
.rated-empty { background:var(--white); border:1px solid var(--border); border-radius:var(--card-r); padding:28px; text-align:center; color:var(--ink-3); font-size:.8rem; }
.visits-panel { background:var(--white); border-radius:var(--card-r); border:1px solid var(--border); box-shadow:0 1px 5px rgba(0,0,0,.04); overflow:hidden; margin-bottom:22px; }
.vr-row { display:flex; align-items:center; gap:10px; padding:8px 14px; border-bottom:1px solid var(--border); transition:background .12s; cursor:default; }
.vr-row.has-companions { cursor:pointer; }
.vr-row:last-child { border-bottom:none; }
.vr-row:hover { background:var(--red-light); }
.vr-av { width:29px; height:29px; border-radius:8px; flex-shrink:0; background:linear-gradient(135deg,var(--red-dark),var(--red-mid)); color:#fff; display:flex; align-items:center; justify-content:center; font-size:.67rem; font-weight:800; }
.vr-name { font-size:.77rem; font-weight:600; color:var(--ink); flex:1; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.vr-spot { font-size:.7rem; color:var(--ink-3); flex:1; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.vr-org  { font-size:.61rem; background:var(--red-light); color:var(--red); padding:2px 7px; border-radius:999px; font-weight:700; flex-shrink:0; }
.vr-time { font-size:.65rem; color:var(--ink-3); flex-shrink:0; white-space:nowrap; }
.vr-type {
    display: inline-flex; align-items: center; gap: 4px;
    border-radius: 999px; padding: 2px 8px; font-size: .6rem; font-weight: 700;
    flex-shrink: 0; border: 1px solid transparent;
}
.vr-type.solo  { background: rgba(45,106,79,.1);  color: #2d6a4f; border-color: rgba(45,106,79,.25); }
.vr-type.group { background: rgba(185,28,28,.08); color: var(--red); border-color: #fecaca; }
.vr-type.guest { background: rgba(124,58,237,.1); color: #7c3aed; border-color: rgba(124,58,237,.25); }
.vr-chevron { color: var(--ink-3); font-size: .7rem; flex-shrink: 0; transition: transform .2s; }
.vr-row.expanded .vr-chevron { transform: rotate(180deg); }
.vr-companions {
    display: none;
    padding: 8px 14px 10px 51px;
    background: var(--off-white);
    border-bottom: 1px solid var(--border);
}
.vr-row.expanded + .vr-companions { display: block; }
.vr-comp-item {
    display: flex; align-items: center; gap: 8px;
    padding: 5px 0; font-size: .72rem;
}
.vr-comp-av {
    width: 22px; height: 22px; border-radius: 6px; flex-shrink: 0;
    background: rgba(185,28,28,.12); color: var(--red);
    display: flex; align-items: center; justify-content: center;
    font-size: .62rem; font-weight: 800;
}
.vr-comp-name { font-weight: 600; color: var(--ink); flex: 1; }
.vr-comp-meta { font-size: .63rem; color: var(--ink-3); }
.modal-bd { position:fixed; inset:0; background:rgba(0,0,0,.52); backdrop-filter:blur(5px); z-index:9999; display:none; align-items:center; justify-content:center; padding:20px; }
.modal-bd.open { display:flex; }
.modal-box { background:var(--white); border-radius:18px; width:100%; max-width:500px; overflow:hidden; box-shadow:0 24px 64px rgba(0,0,0,.28); animation:mIn .22s cubic-bezier(.4,0,.2,1); max-height:90vh; overflow-y:auto; }
@keyframes mIn { from{transform:scale(.94) translateY(12px);opacity:0} to{transform:scale(1) translateY(0);opacity:1} }
.m-img { position:relative; height:215px; overflow:hidden; background:linear-gradient(135deg,#7f1d1d,#b91c1c); }
.m-img img { width:100%; height:100%; object-fit:cover; display:block; }
.m-img-ph { width:100%; height:100%; display:flex; align-items:center; justify-content:center; font-size:3.5rem; }
.m-close { position:absolute; top:11px; right:11px; background:rgba(0,0,0,.48); border:none; color:#fff; width:30px; height:30px; border-radius:50%; font-size:1rem; cursor:pointer; display:flex; align-items:center; justify-content:center; transition:background .15s; z-index:2; }
.m-close:hover { background:rgba(0,0,0,.72); }
.m-rank-b { position:absolute; top:11px; left:11px; background:rgba(0,0,0,.52); backdrop-filter:blur(6px); color:#fff; font-size:.68rem; font-weight:800; padding:3px 10px; border-radius:999px; z-index:2; }
.m-body  { padding:18px 18px 20px; }
.m-name  { font-size:1.18rem; font-weight:900; color:var(--ink); margin-bottom:12px; }
.m-stats { display:grid; grid-template-columns:repeat(3,1fr); gap:9px; margin-bottom:14px; }
.m-stat  { background:var(--off-white); border-radius:10px; border:1px solid var(--border); padding:11px 8px; text-align:center; }
.ms-val  { font-size:1.18rem; font-weight:900; line-height:1; }
.ms-val.r { color:var(--red); }
.ms-val.g { color:#b45309; }
.ms-lbl  { font-size:.59rem; text-transform:uppercase; letter-spacing:.5px; font-weight:700; color:var(--ink-3); margin-top:3px; }
.m-btn { display:block; width:100%; padding:11px; background:var(--red); color:#fff; border:none; border-radius:10px; font-size:.82rem; font-weight:700; cursor:pointer; text-align:center; text-decoration:none; transition:background .15s; }
.m-btn:hover { background:var(--red-dark); color:#fff; }
@media(max-width:1080px){ .main-cards-row{grid-template-columns:1fr 1fr} .main-cards-row .origins-c{grid-column:1/-1} .sub-cards-row{grid-template-columns:repeat(2,1fr)} .spots-grid{grid-template-columns:repeat(2,1fr)} }
@media(max-width:700px){ .main-cards-row{grid-template-columns:1fr} .charts-row{grid-template-columns:1fr} .sub-cards-row{grid-template-columns:repeat(2,1fr)} .spots-grid{grid-template-columns:1fr} }
</style>
@endpush

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">

        <div class="dash-topbar">
            <div class="dash-topbar-left">
                <h4>Opol Tourism Dashboard</h4>
                <p><i class="bi bi-calendar3 me-1"></i>{{ now()->format('l, F d Y') }}
                    &nbsp;·&nbsp; Welcome back, {{ explode(' ', auth()->user()->full_name)[0] }}!</p>
            </div>
        </div>

        <div class="period-bar">
            <div class="period-bar-left">
                <span class="period-bar-label"><i class="bi bi-funnel-fill me-1"></i>View</span>
                <div class="period-toggle">
                    <button class="period-btn active" data-period="overall"  onclick="switchPeriod('overall')">Overall</button>
                    <button class="period-btn"         data-period="monthly" onclick="switchPeriod('monthly')">Monthly</button>
                    <button class="period-btn"         data-period="weekly"  onclick="switchPeriod('weekly')">Weekly</button>
                </div>
            </div>
            <div class="period-bar-right" id="filterRight">
                <label class="filter-pill filter-overall">
                    <span class="fp-label"><i class="bi bi-pin-map"></i>&nbsp;Barangay</span>
                    <div class="fp-sel-wrap">
                        <select id="overallBrgy" onchange="loadData()">
                            <option value="">All</option>
                            @foreach($barangays as $b)
                                <option value="{{ $b }}">{{ $b }}</option>
                            @endforeach
                        </select>
                    </div>
                </label>
                <label class="filter-pill filter-monthly">
                    <span class="fp-label"><i class="bi bi-calendar-month"></i>&nbsp;Month</span>
                    <div class="fp-sel-wrap">
                        <select id="monthlyMonth" onchange="loadData()">
                            @foreach(range(1,12) as $m)
                                <option value="{{ $m }}" {{ now()->month==$m?'selected':'' }}>
                                    {{ \Carbon\Carbon::create()->month($m)->format('M') }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </label>
                <label class="filter-pill filter-monthly">
                    <span class="fp-label"><i class="bi bi-calendar"></i>&nbsp;Year</span>
                    <div class="fp-sel-wrap">
                        <select id="monthlyYear" onchange="loadData()">
                            @foreach(range(now()->year, now()->year-4) as $y)
                                <option value="{{ $y }}" {{ now()->year==$y?'selected':'' }}>{{ $y }}</option>
                            @endforeach
                        </select>
                    </div>
                </label>
                <label class="filter-pill filter-monthly">
                    <span class="fp-label"><i class="bi bi-pin-map"></i>&nbsp;Barangay</span>
                    <div class="fp-sel-wrap">
                        <select id="monthlyBrgy" onchange="loadData()">
                            <option value="">All</option>
                            @foreach($barangays as $b)
                                <option value="{{ $b }}">{{ $b }}</option>
                            @endforeach
                        </select>
                    </div>
                </label>
                <label class="filter-pill week-input-pill filter-weekly" id="weekBtnPill">
                    <input type="week" id="weeklyWeek"
                        value="{{ now()->startOfWeek()->format('Y') }}-W{{ str_pad(now()->weekOfYear, 2, '0', STR_PAD_LEFT) }}"
                        onchange="loadData()"
                        style="border:none;outline:none;background:transparent;font-family:inherit;font-size:.73rem;font-weight:600;color:var(--ink);cursor:pointer;appearance:auto;-webkit-appearance:auto;padding:7px 14px 7px 14px;min-width:0;color-scheme:light;">
                </label>
                <label class="filter-pill filter-weekly">
                    <span class="fp-label"><i class="bi bi-pin-map"></i>&nbsp;Barangay</span>
                    <div class="fp-sel-wrap">
                        <select id="weeklyBrgy" onchange="loadData()">
                            <option value="">All</option>
                            @foreach($barangays as $b)
                                <option value="{{ $b }}">{{ $b }}</option>
                            @endforeach
                        </select>
                    </div>
                </label>
                <button class="filter-reset" onclick="resetFilters()">
                    <i class="bi bi-x-circle me-1"></i>Reset
                </button>
            </div>
        </div>

        <div><span class="active-chip" id="activeChip"><i class="bi bi-globe me-1"></i>Overall · All Barangays</span></div>

        <div class="main-cards-row">
            <div class="hero-card">
                <div>
                    <div class="hc-eyebrow"><i class="bi bi-eye-fill me-1"></i>Total Visits</div>
                    <div class="hc-val" id="kpiVisits">{{ number_format($stats['total_visits']) }}</div>
                    <div class="hc-sub">All recorded check-ins</div>
                </div>
                <div class="hc-badge" id="visitsPeriodBadge">
                    <i class="bi bi-globe2 me-1"></i>Overall · All Barangays
                </div>
            </div>

            <div class="dash-card">
                <div class="dc-head">
                    <i class="bi bi-gender-ambiguous"></i>
                    <span class="dc-head-title">Visitors by Gender</span>
                </div>
                <div class="dc-body">
                    @php
                        $male      = $visitorSex['male']   ?? ($visitorSex['Male']   ?? 0);
                        $female    = $visitorSex['female'] ?? ($visitorSex['Female'] ?? 0);
                        $gTot      = $male + $female ?: 1;
                        $malePct   = round(($male   / $gTot) * 100);
                        $femalePct = 100 - $malePct;
                    @endphp
                    <div class="gender-split">
                        <div class="gender-half m">
                            <span class="gh-emoji"><i class="bi bi-gender-male" style="font-size:1.6rem;color:var(--blue);"></i></span>
                            <div class="gh-num mc" id="genderMale">{{ number_format($male) }}</div>
                            <div class="gh-pct"    id="genderMalePct">{{ $malePct }}%</div>
                            <div class="gh-lbl">Male</div>
                        </div>
                        <div class="gender-half f">
                            <span class="gh-emoji"><i class="bi bi-gender-female" style="font-size:1.6rem;color:var(--red);"></i></span>
                            <div class="gh-num fc" id="genderFemale">{{ number_format($female) }}</div>
                            <div class="gh-pct"    id="genderFemalePct">{{ $femalePct }}%</div>
                            <div class="gh-lbl">Female</div>
                        </div>
                    </div>
                    <div class="g-bar-wrap">
                        <div class="g-bar" id="genderBar" style="width:{{ $malePct }}%"></div>
                    </div>
                    <div class="g-foot">
                        <span id="gFootM">Male {{ $malePct }}%</span>
                        <span id="gFootF">Female {{ $femalePct }}%</span>
                    </div>
                </div>
            </div>

            <div class="dash-card origins-c">
                <div class="dc-head">
                    <i class="bi bi-pin-map-fill"></i>
                    <span class="dc-head-title">Visitor Origins</span>
                </div>
                <div class="origins-scroll" id="originsBody">
                    @php $maxO = $visitorOrigin->max('count') ?: 1; @endphp
                    @forelse($visitorOrigin as $idx => $o)
                    <div class="ori-item">
                        <div class="ori-rank">{{ $idx + 1 }}</div>
                        <div class="ori-name" title="{{ $o->origin ?? 'Unknown' }}">{{ $o->origin ? \Illuminate\Support\Str::of($o->origin)->replace('_', ' ')->title() : 'Unknown' }}</div>
                        <div class="ori-bar"><div class="ori-fill" style="width:{{ round(($o->count/$maxO)*100) }}%"></div></div>
                        <div class="ori-cnt">{{ $o->count }}</div>
                    </div>
                    @empty
                    <div class="ori-empty">No origin data yet.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="sub-cards-row">
            <div class="sub-card cr">
                <div class="si r"><i class="bi bi-geo-alt-fill"></i></div>
                <div>
                    <div class="sv">{{ number_format($stats['total_spots']) }}</div>
                    <div class="sl">Attractions</div>
                    <div class="sm">Active listings</div>
                </div>
            </div>
            <div class="sub-card ca">
                <div class="si a"><i class="bi bi-bag-fill"></i></div>
                <div>
                    <div class="sv">{{ number_format($stats['total_products']) }}</div>
                    <div class="sl">Products</div>
                    <div class="sm">Active listings</div>
                </div>
            </div>
            <div class="sub-card cp">
                <div class="si p"><i class="bi bi-bell-fill"></i></div>
                <div>
                    <div class="sv">{{ number_format($stats['total_services']) }}</div>
                    <div class="sl">Services</div>
                    <div class="sm">Active listings</div>
                </div>
            </div>
            <div class="sub-card cb">
                <div class="si b"><i class="bi bi-calendar-check-fill"></i></div>
                <div>
                    <div class="sv">{{ number_format($stats['total_bookings']) }}</div>
                    <div class="sl">Bookings</div>
                    <div class="sm">All time</div>
                </div>
            </div>
        </div>

        <div class="charts-row">
            <div class="chart-panel">
                <div class="cp-head">
                    <div class="cp-ttl"><i class="bi bi-graph-up-arrow"></i> Visits Trend</div>
                    <small style="color:var(--ink-3);font-size:.67rem;" id="visitsTrendLabel">Last 6 months</small>
                </div>
                <div class="cp-body"><canvas id="visitsChart" height="105"></canvas></div>
            </div>
            <div class="chart-panel">
                <div class="cp-head">
                    <div class="cp-ttl"><i class="bi bi-bar-chart-fill"></i> Bookings Trend</div>
                    <small style="color:var(--ink-3);font-size:.67rem;" id="bookingsTrendLabel">Last 6 months</small>
                </div>
                <div class="cp-body"><canvas id="bookingsChart" height="105"></canvas></div>
            </div>
        </div>

        <div class="sec-hd">
            <div class="sec-ttl">
                <i class="bi bi-images"></i> Most Visited Spots
                <span class="p-chip" id="spotsPeriodChip">Overall</span>
            </div>
            <a href="{{ route('admin.spots.index') }}" class="sec-lnk">See all <i class="bi bi-arrow-right"></i></a>
        </div>
        <div class="spots-grid" id="spotsGrid">
            @php $medals = ['🥇 Top 1','🥈 Top 2','🥉 Top 3']; @endphp
            @forelse($topSpots as $i => $spot)
            @php
                $mData = json_encode([
                    'id'           => $spot->id,
                    'name'         => $spot->name,
                    'img'          => $spot->img ?? null,
                    'visit_count'  => $spot->visit_count,
                    'rank'         => $medals[$i] ?? '#'.($i+1),
                    'avg_rating'   => $spot->avg_rating ?? null,
                    'rating_count' => $spot->rating_count ?? 0,
                ]);
            @endphp
            <div class="spot-card" onclick='openModal({{ $mData }})'>
                @if(!empty($spot->img))
                    <img src="{{ $spot->img }}" alt="{{ $spot->name }}" loading="lazy">
                @else
                    <div class="sc-ph">🏝️</div>
                @endif
                <span class="sc-rank">{{ $medals[$i] ?? '#'.($i+1) }}</span>
                @if(!empty($spot->avg_rating))
                    <span class="sc-star">★ {{ $spot->avg_rating }}</span>
                @endif
                <span class="sc-hint"><i class="bi bi-eye"></i> View</span>
                <div class="sc-ov">
                    <div class="sc-ovn">{{ $spot->name }}</div>
                    <div class="sc-ovm">
                        <i class="bi bi-eye-fill"></i> {{ number_format($spot->visit_count) }} visits
                        @if(!empty($spot->avg_rating)) &nbsp;·&nbsp; ⭐ {{ $spot->avg_rating }} @endif
                    </div>
                </div>
            </div>
            @empty
            <div style="grid-column:1/-1;text-align:center;color:var(--ink-3);padding:28px;font-size:.8rem;">No spot data yet.</div>
            @endforelse
        </div>

        <div class="sec-hd" style="margin-top:4px;">
            <div class="sec-ttl">
                <i class="bi bi-star-fill" style="color:#f59e0b;"></i> Highest Rated Spots
                <span class="rated-note">min. 10 visits · all time</span>
            </div>
        </div>
        @if($topRatedSpots->count() > 0)
        <div class="spots-grid" style="margin-bottom:22px;">
            @php $starMedals = ['⭐ #1 Rated','⭐ #2 Rated','⭐ #3 Rated']; @endphp
            @foreach($topRatedSpots as $i => $spot)
            @php
                $imgs   = json_decode($spot->images ?? '[]', true);
                $raw    = $spot->image_url ?? ($imgs[0] ?? null);
                $imgUrl = $raw ? (str_starts_with($raw,'http') ? $raw : asset('storage/'.$raw)) : null;
                $mData  = json_encode([
                    'id'           => $spot->id,
                    'name'         => $spot->name,
                    'img'          => $imgUrl,
                    'visit_count'  => $spot->visit_count,
                    'rank'         => $starMedals[$i] ?? '⭐ Rated',
                    'avg_rating'   => $spot->avg_rating,
                    'rating_count' => $spot->rating_count,
                ]);
            @endphp
            <div class="spot-card" onclick='openModal({{ $mData }})'>
                @if($imgUrl)
                    <img src="{{ $imgUrl }}" alt="{{ $spot->name }}" loading="lazy">
                @else
                    <div class="sc-ph">🏝️</div>
                @endif
                <span class="sc-rank">{{ $starMedals[$i] ?? '⭐' }}</span>
                <span class="sc-star">★ {{ $spot->avg_rating }}</span>
                <span class="sc-hint"><i class="bi bi-eye"></i> View</span>
                <div class="sc-ov">
                    <div class="sc-ovn">{{ $spot->name }}</div>
                    <div class="sc-ovm">
                        <i class="bi bi-eye-fill"></i> {{ number_format($spot->visit_count) }} visits
                        &nbsp;·&nbsp; {{ $spot->rating_count }} {{ Str::plural('review', $spot->rating_count) }}
                    </div>
                </div>
            </div>
            @endforeach
        </div>
        @else
        <div class="rated-empty" style="margin-bottom:22px;">
            <i class="bi bi-star" style="font-size:1.4rem;color:var(--ink-3);display:block;margin-bottom:8px;"></i>
            No spots qualify yet — a spot needs <strong>10+ visits</strong> and at least one review to appear here.
        </div>
        @endif

        <div class="sec-hd">
            <div class="sec-ttl"><i class="bi bi-clock-history"></i> Recent Visits</div>
            <a href="{{ route('admin.reports.visitors') }}" class="sec-lnk">View all <i class="bi bi-arrow-right"></i></a>
        </div>
        <div class="visits-panel" id="recentVisitsPanel">
            @php $typeConfig = [
                'solo'              => ['label' => 'Solo',   'class' => 'solo',  'icon' => 'bi-person-fill'],
                'me_and_companions' => ['label' => 'Group',  'class' => 'group', 'icon' => 'bi-people-fill'],
                'others_only'       => ['label' => 'Guests', 'class' => 'guest', 'icon' => 'bi-people'],
            ]; @endphp
            @forelse($recentVisits as $i => $visit)
            @php
                $type = $typeConfig[$visit->visit_type ?? 'solo'] ?? $typeConfig['solo'];
                $hasCompanions = $visit->companions->count() > 0;
                $rowId = 'vr-' . $i;
            @endphp
            <div class="vr-row {{ $hasCompanions ? 'has-companions' : '' }}"
                 @if($hasCompanions) onclick="toggleVisitRow('{{ $rowId }}')" @endif>
                <div class="vr-av">{{ strtoupper(substr($visit->full_name ?? 'A',0,1)) }}</div>
                <div class="vr-name">{{ $visit->full_name ?? 'Anonymous' }}</div>
                <div class="vr-spot"><i class="bi bi-geo-alt" style="color:var(--red);font-size:.64rem;margin-right:2px;"></i>{{ $visit->spot_name }}</div>
                <span class="vr-type {{ $type['class'] }}"><i class="bi {{ $type['icon'] }}"></i> {{ $type['label'] }}</span>
                @if($visit->origin)<span class="vr-org">{{ \Illuminate\Support\Str::of($visit->origin)->replace('_', ' ')->title() }}</span>@endif
                <div class="vr-time">{{ \Carbon\Carbon::parse($visit->visited_at)->diffForHumans(null,true) }}</div>
                @if($hasCompanions)<i class="bi bi-chevron-down vr-chevron"></i>@endif
            </div>
            @if($hasCompanions)
            <div class="vr-companions" id="{{ $rowId }}-companions">
                @foreach($visit->companions as $c)
                <div class="vr-comp-item">
                    <div class="vr-comp-av">{{ strtoupper(substr($c->companion_name,0,1)) }}</div>
                    <div class="vr-comp-name">{{ $c->companion_name }}</div>
                    <div class="vr-comp-meta">{{ $c->sex }}{{ $c->origin ? ' · ' . \Illuminate\Support\Str::of($c->origin)->replace('_', ' ')->title() : '' }}</div>
                </div>
                @endforeach
            </div>
            @endif
            @empty
            <div style="text-align:center;color:var(--ink-3);padding:28px;font-size:.8rem;">No recent visits.</div>
            @endforelse
        </div>

    </div>
</div>

{{-- ── Spot detail modal ── --}}
<div class="modal-bd" id="modalBd" onclick="bdClose(event)">
    <div class="modal-box">
        <div class="m-img" id="mImgWrap">
            <div class="m-img-ph">🏝️</div>
            <button class="m-close" onclick="closeModal()"><i class="bi bi-x"></i></button>
            <div class="m-rank-b" id="mRank"></div>
        </div>
        <div class="m-body">
            <div class="m-name" id="mName">—</div>
            <div class="m-stats">
                <div class="m-stat"><div class="ms-val r" id="mVisits">—</div><div class="ms-lbl">Visits</div></div>
                <div class="m-stat"><div class="ms-val g" id="mRating">—</div><div class="ms-lbl">Avg Rating</div></div>
                <div class="m-stat"><div class="ms-val"   id="mReviews">—</div><div class="ms-lbl">Reviews</div></div>
            </div>
            <a href="#" class="m-btn" id="mViewBtn"><i class="bi bi-eye me-1"></i>View Full Details</a>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const red = '#b91c1c', rl = 'rgba(185,28,28,.08)', gc = 'rgba(0,0,0,.03)';
    const tf = { size:10 }, tc = '#a1a1aa';
    const baseOpts = {
        responsive:true, maintainAspectRatio:true,
        plugins:{ legend:{ display:false } },
        scales:{
            y:{ beginAtZero:true, grid:{ color:gc }, ticks:{ font:tf, color:tc } },
            x:{ grid:{ display:false },              ticks:{ font:tf, color:tc } },
        }
    };

    window.vcI = new Chart(document.getElementById('visitsChart'), {
        type:'line',
        data:{
            labels: @json($visitsPerMonth->pluck('month')),
            datasets:[{ data: @json($visitsPerMonth->pluck('count')),
                borderColor:red, backgroundColor:rl, borderWidth:2, fill:true, tension:.42,
                pointBackgroundColor:red, pointRadius:3, pointHoverRadius:5 }]
        },
        options: baseOpts,
    });

    window.bcI = new Chart(document.getElementById('bookingsChart'), {
        type:'bar',
        data:{
            labels: @json($bookingsPerMonth->pluck('month')),
            datasets:[{ data: @json($bookingsPerMonth->pluck('count')),
                backgroundColor:'rgba(185,28,28,.65)', hoverBackgroundColor:red,
                borderRadius:5, borderSkipped:false }]
        },
        options: baseOpts,
    });
});

let currentPeriod = 'overall';

function switchPeriod(p) {
    currentPeriod = p;
    document.querySelectorAll('.period-btn').forEach(b => b.classList.toggle('active', b.dataset.period === p));
    document.querySelectorAll('.filter-overall').forEach(el => el.style.display = p === 'overall' ? 'flex' : 'none');
    document.querySelectorAll('.filter-monthly').forEach(el => el.style.display = p === 'monthly' ? 'flex' : 'none');
    document.querySelectorAll('.filter-weekly').forEach(el => el.style.display  = p === 'weekly'  ? 'flex' : 'none');
    loadData();
}

function getFilters() {
    if (currentPeriod === 'overall')
        return { period:'overall', barangay: document.getElementById('overallBrgy').value };
    if (currentPeriod === 'monthly')
        return { period:'monthly',
                 month:    document.getElementById('monthlyMonth').value,
                 year:     document.getElementById('monthlyYear').value,
                 barangay: document.getElementById('monthlyBrgy').value };
    return { period:'weekly',
             week:     document.getElementById('weeklyWeek').value,
             barangay: document.getElementById('weeklyBrgy').value };
}

function resetFilters() {
    document.getElementById('overallBrgy').value  = '';
    document.getElementById('monthlyMonth').value = '{{ now()->month }}';
    document.getElementById('monthlyYear').value  = '{{ now()->year }}';
    document.getElementById('monthlyBrgy').value  = '';
    document.getElementById('weeklyBrgy').value   = '';
    const n = new Date(), wk = isoWeek(n);
    document.getElementById('weeklyWeek').value = `${n.getFullYear()}-W${String(wk).padStart(2,'0')}`;
    switchPeriod('overall');
}

function isoWeek(d) {
    const dt = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()));
    dt.setUTCDate(dt.getUTCDate() + 4 - (dt.getUTCDay() || 7));
    const y0 = new Date(Date.UTC(dt.getUTCFullYear(), 0, 1));
    return Math.ceil((((dt - y0) / 86400000) + 1) / 7);
}

function updateGender(d) {
    const v = {};
    Object.entries(d).forEach(([k, val]) => v[k.toLowerCase()] = val);
    const m = v['male'] || 0, f = v['female'] || 0, t = m + f || 1;
    const mp = Math.round((m / t) * 100), fp = 100 - mp;
    document.getElementById('genderMale').textContent      = m.toLocaleString();
    document.getElementById('genderFemale').textContent    = f.toLocaleString();
    document.getElementById('genderMalePct').textContent   = mp + '%';
    document.getElementById('genderFemalePct').textContent = fp + '%';
    document.getElementById('genderBar').style.width       = mp + '%';
    document.getElementById('gFootM').textContent          = `Male ${mp}%`;
    document.getElementById('gFootF').textContent          = `Female ${fp}%`;
}

function formatOrigin(str) {
    if (!str) return 'Unknown';
    return str.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
}

function updateOrigins(data) {
    const body = document.getElementById('originsBody');
    if (!data || data.length === 0) {
        body.innerHTML = '<div class="ori-empty">No origin data for this period.</div>'; return;
    }
    const max = Math.max(...data.map(o => o.count)) || 1;
    body.innerHTML = data.map((o, idx) => `
        <div class="ori-item">
            <div class="ori-rank">${idx + 1}</div>
            <div class="ori-name" title="${o.origin ?? 'Unknown'}">${formatOrigin(o.origin)}</div>
            <div class="ori-bar"><div class="ori-fill" style="width:${Math.round((o.count / max) * 100)}%"></div></div>
            <div class="ori-cnt">${o.count}</div>
        </div>`).join('');
}

function updateSpots(spots, label) {
    document.getElementById('spotsPeriodChip').textContent = label;
    const grid = document.getElementById('spotsGrid');
    if (!spots || spots.length === 0) {
        grid.innerHTML = `<div style="grid-column:1/-1;text-align:center;color:var(--ink-3);padding:28px;font-size:.8rem;">No spot data for this period.</div>`;
        return;
    }
    const medals = ['🥇 Top 1','🥈 Top 2','🥉 Top 3'];
    grid.innerHTML = spots.map((s, i) => {
        const img  = s.img ? `<img src="${s.img}" alt="${s.name}" loading="lazy">` : `<div class="sc-ph">🏝️</div>`;
        const star = s.avg_rating ? `<span class="sc-star">★ ${s.avg_rating}</span>` : '';
        const rStr = s.avg_rating ? ` &nbsp;·&nbsp; ⭐ ${s.avg_rating}` : '';
        const mdl  = medals[i] ?? `#${i + 1}`;
        return `<div class="spot-card" onclick='openModal(${JSON.stringify(s)})'>
            ${img}
            <span class="sc-rank">${mdl}</span>
            ${star}
            <span class="sc-hint"><i class="bi bi-eye"></i> View</span>
            <div class="sc-ov">
                <div class="sc-ovn">${s.name}</div>
                <div class="sc-ovm"><i class="bi bi-eye-fill"></i> ${(s.visit_count||0).toLocaleString()} visits${rStr}</div>
            </div>
        </div>`;
    }).join('');
}

function openModal(spot) {
    const wrap = document.getElementById('mImgWrap');
    wrap.querySelectorAll('img').forEach(el => el.remove());
    const ph = wrap.querySelector('.m-img-ph');
    if (spot.img) {
        ph.style.display = 'none';
        const img = document.createElement('img');
        img.src = spot.img; img.alt = spot.name;
        img.style.cssText = 'width:100%;height:100%;object-fit:cover;display:block;';
        wrap.insertBefore(img, wrap.firstChild);
    } else {
        ph.style.display = 'flex';
    }
    document.getElementById('mRank').textContent    = spot.rank || '';
    document.getElementById('mName').textContent    = spot.name || '—';
    document.getElementById('mVisits').textContent  = (spot.visit_count || 0).toLocaleString();
    document.getElementById('mRating').textContent  = spot.avg_rating ? `★ ${spot.avg_rating}` : 'N/A';
    document.getElementById('mReviews').textContent = (spot.rating_count || 0).toLocaleString();
    document.getElementById('mViewBtn').href        = spot.id ? `/admin/spots/${spot.id}` : '#';
    document.getElementById('modalBd').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeModal() {
    document.getElementById('modalBd').classList.remove('open');
    document.body.style.overflow = '';
}
function bdClose(e) { if (e.target === document.getElementById('modalBd')) closeModal(); }
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });

function toggleVisitRow(rowId) {
    const companionsBox = document.getElementById(rowId + '-companions');
    const row = companionsBox?.previousElementSibling;
    if (!row || !companionsBox) return;
    row.classList.toggle('expanded');
}

async function loadData() {
    const filters = getFilters();
    const params  = new URLSearchParams(filters);
    const mNames  = ['','Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    const bSuf    = filters.barangay ? ` · ${filters.barangay}` : ' · All Barangays';
    let chip = '';
    if      (filters.period === 'overall') chip = `🌐 Overall${bSuf}`;
    else if (filters.period === 'monthly') chip = `📅 ${mNames[+filters.month] || ''} ${filters.year}${bSuf}`;
    else                                   chip = `📆 Week ${filters.week}${bSuf}`;
    document.getElementById('activeChip').textContent = chip;
    document.getElementById('kpiVisits').classList.add('loading');

    try {
        const res  = await fetch(`{{ route('admin.dashboard.filter') }}?${params}`, {
            headers:{ 'X-Requested-With':'XMLHttpRequest', 'Accept':'application/json' }
        });
        const data = await res.json();

        document.getElementById('kpiVisits').textContent       = (data.stats.total_visits || 0).toLocaleString();
        document.getElementById('visitsPeriodBadge').innerHTML = `<i class="bi bi-funnel-fill me-1"></i>${data.label}`;

        window.vcI.data.labels           = data.visitsPerMonth.map(d => d.month);
        window.vcI.data.datasets[0].data = data.visitsPerMonth.map(d => d.count);
        window.vcI.update();

        window.bcI.data.labels           = data.bookingsPerMonth.map(d => d.month);
        window.bcI.data.datasets[0].data = data.bookingsPerMonth.map(d => d.count);
        window.bcI.update();

        document.getElementById('visitsTrendLabel').textContent   = data.trendLabel;
        document.getElementById('bookingsTrendLabel').textContent = data.trendLabel;

        if (data.genderData) updateGender(data.genderData);
        if (data.originData) updateOrigins(data.originData);
        if (data.topSpots)   updateSpots(data.topSpots, data.label);

    } catch (err) {
        console.error('Dashboard filter error:', err);
    } finally {
        document.getElementById('kpiVisits').classList.remove('loading');
    }
}

switchPeriod('overall');
</script>

{{-- ── Reverb real-time check-in listener ── --}}
<script src="https://js.pusher.com/8.2.0/pusher.min.js"></script>
<script>
(function () {
    const pusher = new Pusher('{{ env("REVERB_APP_KEY") }}', {
        wsHost:            '{{ env("REVERB_HOST", "127.0.0.1") }}',
        wsPort:            {{ env("REVERB_PORT", 8080) }},
        forceTLS:          false,
        enabledTransports: ['ws'],
        cluster:           'mt1',
        authEndpoint:      '/broadcasting/auth',
        auth: {
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            }
        }
    });

    const channel = pusher.subscribe('private-checkins');

    // ── Keepalive ping/pong ───────────────────────────────────
    channel.bind('pusher:ping', function () {
        pusher.connection.socket.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
    });

    channel.bind('pusher:subscription_error', function (err) {
        console.error('Reverb subscription error:', err);
    });

    // ── Helper: get current gender counts from DOM ────────────
    function getCurrentGender() {
        const m = parseInt(document.getElementById('genderMale')?.textContent?.replace(/,/g, '') || '0', 10);
        const f = parseInt(document.getElementById('genderFemale')?.textContent?.replace(/,/g, '') || '0', 10);
        return { male: m, female: f };
    }

    // ── Helper: update gender UI ──────────────────────────────
    function updateGenderUI(male, female) {
        const total = male + female || 1;
        const mp    = Math.round((male / total) * 100);
        const fp    = 100 - mp;
        document.getElementById('genderMale').textContent      = male.toLocaleString();
        document.getElementById('genderFemale').textContent    = female.toLocaleString();
        document.getElementById('genderMalePct').textContent   = mp + '%';
        document.getElementById('genderFemalePct').textContent = fp + '%';
        document.getElementById('genderBar').style.width       = mp + '%';
        document.getElementById('gFootM').textContent          = `Male ${mp}%`;
        document.getElementById('gFootF').textContent          = `Female ${fp}%`;
    }

    // ── Helper: update origins ────────────────────────────────
    function updateOriginUI(origin) {
        if (!origin) return;
        const body  = document.getElementById('originsBody');
        const items = body.querySelectorAll('.ori-item');
        let found   = false;
        let maxCnt  = 0;

        items.forEach(item => {
            const nameEl = item.querySelector('.ori-name');
            const cntEl  = item.querySelector('.ori-cnt');
            if (!nameEl || !cntEl) return;
            if (nameEl.title === origin) {
                cntEl.textContent = (parseInt(cntEl.textContent, 10) || 0) + 1;
                found = true;
            }
            const c = parseInt(cntEl.textContent, 10) || 0;
            if (c > maxCnt) maxCnt = c;
        });

        // Recalculate bar widths
        items.forEach(item => {
            const cntEl  = item.querySelector('.ori-cnt');
            const fillEl = item.querySelector('.ori-fill');
            if (!cntEl || !fillEl || maxCnt === 0) return;
            fillEl.style.width = Math.round((parseInt(cntEl.textContent, 10) / maxCnt) * 100) + '%';
        });

        // Add new origin if not found
        if (!found) {
            const empty = body.querySelector('.ori-empty');
            if (empty) empty.remove();
            const idx = items.length + 1;
            const row = document.createElement('div');
            row.className = 'ori-item';
            row.innerHTML = `
                <div class="ori-rank">${idx}</div>
                <div class="ori-name" title="${origin}">${formatOrigin(origin)}</div>
                <div class="ori-bar"><div class="ori-fill" style="width:100%"></div></div>
                <div class="ori-cnt">1</div>
            `;
            body.appendChild(row);
        }
    }

    // ── Helper: increment visits trend chart ──────────────────
    function updateChart() {
        if (!window.vcI) return;
        const labels = window.vcI.data.labels;
        const data   = window.vcI.data.datasets[0].data;
        if (!labels || !data || labels.length === 0) return;
        const now     = new Date();
        const curMon  = now.toLocaleString('en', { month: 'short' });
        const lastLbl = (labels[labels.length - 1] || '').toString();
        if (lastLbl.includes(curMon)) {
            data[data.length - 1] = (data[data.length - 1] || 0) + 1;
            window.vcI.update();
        }
    }

    // ── Helper: update spot card visit count ──────────────────
    function updateSpotCard(spotId) {
        const grid = document.getElementById('spotsGrid');
        if (!grid) return;
        grid.querySelectorAll('.spot-card').forEach(card => {
            const onclick = card.getAttribute('onclick') ?? '';
            if (onclick.includes(spotId)) {
                const visitEl = card.querySelector('.sc-ovm');
                if (visitEl) {
                    const match = visitEl.textContent.match(/[\d,]+/);
                    if (match) {
                        const newCount = parseInt(match[0].replace(/,/g, ''), 10) + 1;
                        visitEl.innerHTML = visitEl.innerHTML.replace(/[\d,]+ visits/, `${newCount.toLocaleString()} visits`);
                    }
                }
            }
        });
    }

    // ── Helper: build + insert a Recent Visits row (with companions) ──
    function insertRecentVisitRow(data) {
        const panel = document.getElementById('recentVisitsPanel');
        if (!panel) return;

        const initial = (data.touristName || 'A').charAt(0).toUpperCase();
        const typeMap = {
            solo:              { label: 'Solo',   cls: 'solo',  icon: 'bi-person-fill' },
            me_and_companions: { label: 'Group',  cls: 'group', icon: 'bi-people-fill' },
            others_only:       { label: 'Guests', cls: 'guest', icon: 'bi-people' },
        };
        const type = typeMap[data.visitType] || typeMap.solo;
        const companions = Array.isArray(data.companions) ? data.companions : [];
        const hasCompanions = companions.length > 0;
        const rowId = 'vr-live-' + Date.now();

        const row = document.createElement('div');
        row.className = 'vr-row' + (hasCompanions ? ' has-companions' : '');
        row.style.cssText = 'background:var(--red-light);animation:rtFadeIn .4s ease';
        if (hasCompanions) row.setAttribute('onclick', `toggleVisitRow('${rowId}')`);
        row.innerHTML = `
            <div class="vr-av">${initial}</div>
            <div class="vr-name">${data.touristName ?? 'Anonymous'}</div>
            <div class="vr-spot">
                <i class="bi bi-geo-alt" style="color:var(--red);font-size:.64rem;margin-right:2px;"></i>
                ${data.spotName}
            </div>
            <span class="vr-type ${type.cls}"><i class="bi ${type.icon}"></i> ${type.label}</span>
            ${data.origin ? `<span class="vr-org">${formatOrigin(data.origin)}</span>` : ''}
            <div class="vr-time">just now</div>
            ${hasCompanions ? `<i class="bi bi-chevron-down vr-chevron"></i>` : ''}
        `;

        const empty = panel.querySelector('div[style*="text-align:center"]');
        if (empty) empty.remove();

        panel.insertBefore(row, panel.firstChild);

        if (hasCompanions) {
            const compBox = document.createElement('div');
            compBox.className = 'vr-companions';
            compBox.id = rowId + '-companions';
            compBox.innerHTML = companions.map(c => `
                <div class="vr-comp-item">
                    <div class="vr-comp-av">${(c.companion_name || '?').charAt(0).toUpperCase()}</div>
                    <div class="vr-comp-name">${c.companion_name ?? ''}</div>
                    <div class="vr-comp-meta">${c.sex ?? ''}${c.origin ? ' · ' + formatOrigin(c.origin) : ''}</div>
                </div>
            `).join('');
            row.insertAdjacentElement('afterend', compBox);
        }

        // keep max 10 top-level rows (rows + their companion boxes)
        const rows = panel.querySelectorAll('.vr-row');
        if (rows.length > 10) {
            const last = rows[rows.length - 1];
            const lastCompanions = last.nextElementSibling?.classList.contains('vr-companions')
                ? last.nextElementSibling
                : null;
            if (lastCompanions) lastCompanions.remove();
            last.remove();
        }

        setTimeout(() => row.style.background = '', 2500);
    }

    // ── Main: handle new-checkin event ────────────────────────
    channel.bind('new-checkin', function (data) {

        const companions = Array.isArray(data.companions) ? data.companions : [];

        // Build a flat list of every person in this check-in transaction
        // (main person, if they have sex/origin set — plus every companion).
        const people = [];
        if (data.sex || data.origin) {
            people.push({ sex: data.sex, origin: data.origin });
        }
        companions.forEach(c => people.push({ sex: c.sex, origin: c.origin }));

        // 1 ── Total visits counter
        const kpi      = document.getElementById('kpiVisits');
        const current  = parseInt(kpi.textContent.replace(/,/g, ''), 10) || 0;
        const addCount = data.totalPeople && data.totalPeople > 0 ? data.totalPeople : 1;
        kpi.textContent = (current + addCount).toLocaleString();

        // 2 ── Recent visits panel (grouped, with companions + type badge)
        insertRecentVisitRow(data);

        // 3 ── Gender stats — count every person in this transaction, not just the main one
        const genderPeople = people.filter(p => p.sex);
        if (genderPeople.length > 0) {
            const g = getCurrentGender();
            genderPeople.forEach(p => {
                const s = p.sex.toLowerCase();
                if (s === 'male')   g.male++;
                if (s === 'female') g.female++;
            });
            updateGenderUI(g.male, g.female);
        }

        // 4 ── Visitor origins — same: one bump per person, not per transaction
        people.filter(p => p.origin).forEach(p => updateOriginUI(p.origin));

        // 5 ── Most visited spots counter (spot visit count already increments
        //      by totalPeople server-side, so bump the card display the same way)
        if (data.spotId) {
            const bumps = data.totalPeople && data.totalPeople > 0 ? data.totalPeople : 1;
            for (let i = 0; i < bumps; i++) updateSpotCard(data.spotId);
        }

        // 6 ── Visits trend chart — one point per person checked in
        const chartBumps = data.totalPeople && data.totalPeople > 0 ? data.totalPeople : 1;
        for (let i = 0; i < chartBumps; i++) updateChart();
    });
})();
</script>
<style>
@keyframes rtFadeIn {
    from { opacity:0; transform:translateY(-8px); }
    to   { opacity:1; transform:translateY(0); }
}
</style>
@endsection