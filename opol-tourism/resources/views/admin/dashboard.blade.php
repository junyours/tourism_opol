@extends('layouts.app')

@section('title', 'Admin Dashboard - Opol Tourism')

@push('styles')
<script src="{{ asset('js/chart.umd.min.js') }}" defer></script>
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
.main-content { background: var(--off-white) !important; padding: 10px 22px 48px !important; }
.dash-topbar { display:flex; align-items:center; justify-content:space-between; margin-bottom:7px; flex-wrap:wrap; gap:10px; }
.dash-topbar-left h4 { font-size:1.15rem; font-weight:800; color:var(--ink); margin:0; }
.dash-topbar-left p  { font-size:.74rem; color:var(--ink-3); margin:2px 0 0; }
.dash-topbar-right { display:flex; align-items:center; gap:8px; }
.historical-btn { display:inline-flex; align-items:center; gap:7px; background:var(--white); border:1.5px solid var(--border); color:var(--ink-2); font-size:.76rem; font-weight:700; padding:8px 16px; border-radius:999px; text-decoration:none; transition:all .15s; box-shadow:0 1px 5px rgba(0,0,0,.04); }
.historical-btn:hover { border-color:var(--red); color:var(--red); background:var(--red-light); }
.historical-btn i { color:var(--red); font-size:.85rem; }
.period-bar { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:4px; background:var(--white); border:1px solid var(--border); border-radius:999px; padding:5px 8px 5px 14px; box-shadow:0 1px 6px rgba(0,0,0,.04); }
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
.filter-monthly, .filter-weekly, .filter-yearly { display:none; }
.active-chip { display:inline-flex; align-items:center; gap:5px; background:var(--red-light); color:var(--red); font-size:.67rem; font-weight:700; padding:3px 11px; border-radius:999px; border:1px solid #fecaca; margin-bottom:14px; }
.main-cards-row { display:grid; grid-template-columns:250px 1fr 1fr; gap:12px; margin-bottom:12px; align-items:stretch; min-height:max(300px, calc(100vh - 460px)); }
.hero-card { background:linear-gradient(155deg,#7f1d1d 0%,#b91c1c 58%,#9b1c1c 100%); border-radius:var(--card-r); padding:20px 16px 16px; color:#fff; position:relative; overflow:hidden; display:flex; flex-direction:column; justify-content:space-between; box-shadow:0 4px 20px rgba(185,28,28,.22); }
.hero-card::before { content:''; position:absolute; top:-28px; right:-28px; width:110px; height:110px; background:rgba(255,255,255,.07); border-radius:50%; }
.hero-card::after  { content:''; position:absolute; bottom:-18px; left:20px; width:72px; height:72px; background:rgba(255,255,255,.04); border-radius:50%; }
.hc-eyebrow { font-size:.62rem; font-weight:700; opacity:.6; text-transform:uppercase; letter-spacing:.7px; }
.hc-val     { font-size:4.2rem; font-weight:900; line-height:1; letter-spacing:-1px; margin:8px 0 3px; transition:opacity .25s; }
.hc-val.loading { opacity:.28; }
.hc-sub     { font-size:.74rem; opacity:.6; }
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
.origins-scroll { max-height:none; overflow-y:visible; padding:10px 14px; }
.origins-scroll::-webkit-scrollbar { width:3px; }
.origins-scroll::-webkit-scrollbar-thumb { background:var(--border); border-radius:999px; }
.ori-item  { display:flex; align-items:center; gap:8px; padding:5px 0; border-bottom:1px solid var(--border); }
.ori-item:last-child { border-bottom:none; }
.ori-rank  { width:15px; font-size:.59rem; font-weight:800; color:var(--ink-3); flex-shrink:0; text-align:center; }
.ori-name  { width:86px; font-size:.71rem; font-weight:600; color:var(--ink-2); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; flex-shrink:0; }
.ori-bar   { flex:1; height:5px; background:var(--border); border-radius:999px; overflow:hidden; }
.ori-fill  { height:100%; border-radius:999px; background:linear-gradient(90deg,var(--red-dark),var(--red-mid)); transition:width .7s ease; }
.ori-cnt   { font-size:.67rem; font-weight:700; color:var(--ink-3); width:28px; text-align:right; flex-shrink:0; }
.origins-scroll .ori-bar { position:relative; overflow:visible; }
.origins-scroll .ori-bar::after { content:attr(data-tip); position:absolute; left:var(--w,0%); bottom:calc(100% + 7px); transform:translateX(-50%) translateY(3px); background:var(--ink,#1f2937); color:#fff; font-size:.62rem; font-weight:700; line-height:1; padding:5px 8px; border-radius:6px; white-space:nowrap; pointer-events:none; opacity:0; transition:opacity .12s ease, transform .12s ease; z-index:5; }
.origins-scroll .ori-item:hover .ori-bar::after { opacity:1; transform:translateX(-50%) translateY(0); }
.ori-empty { font-size:.72rem; color:var(--ink-3); text-align:center; padding:18px 0; }

/* Sex split lives INSIDE the Total Visits card, under the count */
.hero-top { flex:1; display:flex; flex-direction:column; align-items:center; justify-content:center; text-align:center; position:relative; z-index:1; padding-top:18px; }
.hero-top .hc-val { margin:10px 0 6px; }
.hero-sex { margin-top:auto; padding-top:14px; position:relative; z-index:1; }
.hero-sex-ttl { font-size:.58rem; font-weight:700; opacity:.65; text-transform:uppercase; letter-spacing:.7px; margin-bottom:6px; }
.hero-card .gender-split { gap:6px; margin-bottom:8px; }
.hero-card .gender-half { padding:7px 4px; background:rgba(255,255,255,.12); border-color:rgba(255,255,255,.18); }
.hero-card .gender-half.m, .hero-card .gender-half.f { background:rgba(255,255,255,.12); border-color:rgba(255,255,255,.18); }
.hero-card .gh-num, .hero-card .gh-num.mc, .hero-card .gh-num.fc { color:#fff; font-size:1.1rem; }
.hero-card .gh-pct, .hero-card .gh-lbl { color:rgba(255,255,255,.7); }
.hero-card .gh-emoji { margin-bottom:1px; }
.hero-card .gh-emoji i { font-size:1.15rem !important; color:#fff !important; }
.hero-card .g-bar-wrap { background:rgba(255,255,255,.18); margin-bottom:4px; }
.hero-card .g-bar { background:#fff; }
.hero-card .g-foot { color:rgba(255,255,255,.7); }
.hero-card .hc-badge { margin-top:12px; position:relative; z-index:1; }
.main-cards-row .chart-panel { display:flex; flex-direction:column; }
.main-cards-row .cp-body { flex:1; position:relative; min-height:200px; }
.main-cards-row .cp-body canvas { position:absolute; inset:10px 13px 13px 13px; width:calc(100% - 26px) !important; height:calc(100% - 23px) !important; }
.range-switch { display:inline-flex; background:var(--off-white); border:1px solid var(--border); border-radius:999px; padding:2px; gap:2px; margin-left:8px; }
.range-switch button { border:none; background:none; font-size:.62rem; font-weight:700; color:var(--ink-3); padding:3px 9px; border-radius:999px; cursor:pointer; line-height:1.2; }
.range-switch button.on { background:var(--red); color:#fff; }
.range-switch button:not(.on):hover { color:var(--ink-2); background:#fff; }
.cp-head-r { display:flex; align-items:center; }
.origins-row { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:12px; align-items:stretch; }
.origins-row .origins-scroll { flex:1; }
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
@media(max-width:1080px){ .main-cards-row{grid-template-columns:1fr 1fr} .main-cards-row .hero-card{grid-column:1/-1} .origins-row{grid-template-columns:1fr 1fr} .sub-cards-row{grid-template-columns:repeat(2,1fr)} .spots-grid{grid-template-columns:repeat(2,1fr)} }
@media(max-width:700px){ .main-cards-row{grid-template-columns:1fr} .origins-row{grid-template-columns:1fr} .charts-row{grid-template-columns:1fr} .sub-cards-row{grid-template-columns:repeat(2,1fr)} .spots-grid{grid-template-columns:1fr} }
/* ── Check-in history modal (Recent Visits → View all) ───────────
   Deliberately quiet: neutral greys, one dark accent for the selected
   state, soft tints for tags. Scoped to .rv-* so nothing else changes. */
.sec-lnk-btn { background:none; border:0; padding:0; cursor:pointer; font-family:inherit; }
.rv-bd { position:fixed; inset:0; background:rgba(24,24,27,.42); z-index:9998; display:none; align-items:center; justify-content:center; padding:20px; }
.rv-bd.open { display:flex; }
.rv-modal { --rv-ink:#1f2328; --rv-mute:#6b7280; --rv-faint:#9aa1ab; --rv-line:#e7e8ea; --rv-soft:#f6f7f8; --rv-hover:#fafafb; --rv-dark:#2b2f36;
    background:#fff; width:100%; max-width:1060px; height:min(86vh,780px); border-radius:16px; display:flex; flex-direction:column; overflow:hidden;
    box-shadow:0 20px 60px rgba(0,0,0,.2); animation:mIn .2s cubic-bezier(.4,0,.2,1); color:var(--rv-ink); }
.rv-head { display:flex; align-items:flex-start; justify-content:space-between; gap:12px; padding:16px 20px 12px; border-bottom:1px solid var(--rv-line); flex-shrink:0; }
.rv-title { font-size:1rem; font-weight:800; letter-spacing:-.1px; }
.rv-sub { font-size:.72rem; color:var(--rv-mute); margin-top:2px; min-height:1em; }
.rv-x { border:0; background:var(--rv-soft); width:30px; height:30px; border-radius:8px; color:var(--rv-mute); cursor:pointer; display:flex; align-items:center; justify-content:center; font-size:.8rem; flex-shrink:0; }
.rv-x:hover { background:#eceef0; color:var(--rv-ink); }
.rv-view { display:flex; flex-direction:column; flex:1; min-height:0; }
.rv-view[hidden] { display:none; }
.rv-tools { display:flex; flex-wrap:wrap; align-items:center; gap:8px; padding:12px 20px; border-bottom:1px solid var(--rv-line); flex-shrink:0; }
.rv-search { position:relative; flex:1 1 220px; min-width:180px; }
.rv-search i { position:absolute; left:11px; top:50%; transform:translateY(-50%); color:var(--rv-faint); font-size:.78rem; pointer-events:none; }
.rv-search input { width:100%; border:1px solid var(--rv-line); border-radius:9px; padding:7px 10px 7px 31px; font-size:.78rem; font-family:inherit; color:var(--rv-ink); background:#fff; outline:none; }
.rv-search input:focus, .rv-sel:focus, .rv-date:focus { border-color:#b8bdc4; box-shadow:0 0 0 3px rgba(31,35,40,.06); }
.rv-seg { display:inline-flex; background:var(--rv-soft); border-radius:9px; padding:2px; }
.rv-seg button { border:0; background:none; font-family:inherit; font-size:.72rem; font-weight:600; color:var(--rv-mute); padding:5px 11px; border-radius:7px; cursor:pointer; white-space:nowrap; }
.rv-seg button:hover { color:var(--rv-ink); }
.rv-seg button.on { background:var(--rv-dark); color:#fff; }
.rv-sel, .rv-date { border:1px solid var(--rv-line); border-radius:9px; padding:6px 9px; font-size:.74rem; font-family:inherit; color:var(--rv-ink); background:#fff; outline:none; }
.rv-lbl { font-size:.62rem; font-weight:700; color:var(--rv-faint); text-transform:uppercase; letter-spacing:.4px; display:flex; align-items:center; gap:5px; }
.rv-reset { border:0; background:none; color:var(--rv-mute); font-size:.72rem; font-weight:600; font-family:inherit; cursor:pointer; text-decoration:underline; text-underline-offset:2px; padding:4px 2px; }
.rv-reset:hover { color:var(--rv-ink); }
.rv-reset[hidden] { display:none; }
.rv-tablewrap { flex:1; overflow:auto; min-height:0; transition:opacity .15s; }
.rv-tablewrap.loading { opacity:.45; pointer-events:none; }
.rv-table { width:100%; border-collapse:collapse; font-size:.78rem; }
.rv-table th { position:sticky; top:0; background:#fff; z-index:1; text-align:left; font-size:.62rem; font-weight:700; text-transform:uppercase; letter-spacing:.5px; color:var(--rv-faint); padding:9px 12px; border-bottom:1px solid var(--rv-line); white-space:nowrap; }
.rv-table th:first-child, .rv-table td:first-child { padding-left:20px; }
.rv-table th:last-child,  .rv-table td:last-child  { padding-right:20px; }
.rv-table td { padding:10px 12px; border-bottom:1px solid #f0f1f2; vertical-align:middle; }
.rv-table tbody tr { cursor:pointer; transition:background .1s; }
.rv-table tbody tr:hover, .rv-table tbody tr:focus-visible { background:var(--rv-hover); outline:none; }
.rv-who { display:flex; align-items:center; gap:10px; min-width:0; }
.rv-av { width:30px; height:30px; border-radius:50%; background:var(--rv-soft); color:var(--rv-mute); border:1px solid var(--rv-line); display:flex; align-items:center; justify-content:center; font-size:.7rem; font-weight:700; flex-shrink:0; }
.rv-nm { font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:210px; }
.rv-mt { font-size:.68rem; color:var(--rv-mute); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:210px; }
.rv-tag { display:inline-flex; align-items:center; gap:5px; font-size:.66rem; font-weight:600; padding:2px 9px; border-radius:999px; white-space:nowrap; }
.rv-tag::before { content:''; width:5px; height:5px; border-radius:50%; background:currentColor; opacity:.6; }
.rv-tag.solo   { background:#eef2f0; color:#3f5a4c; }
.rv-tag.group  { background:#f4efe8; color:#6b5a45; }
.rv-tag.guests { background:#eceef3; color:#4a5568; }
.rv-num { font-variant-numeric:tabular-nums; }
.rv-dash { color:var(--rv-faint); }
.rv-empty { text-align:center; color:var(--rv-mute); padding:56px 20px; font-size:.8rem; }
.rv-empty i { display:block; font-size:1.5rem; color:var(--rv-faint); margin-bottom:8px; }
.rv-empty button { margin-top:10px; }
.rv-foot { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; padding:10px 20px; border-top:1px solid var(--rv-line); flex-shrink:0; font-size:.72rem; color:var(--rv-mute); }
.rv-foot-r { display:flex; align-items:center; gap:12px; flex-wrap:wrap; }
.rv-pager { display:flex; align-items:center; gap:3px; }
.rv-pager button { min-width:28px; height:28px; border:1px solid transparent; background:none; border-radius:7px; font-family:inherit; font-size:.72rem; font-weight:600; color:var(--rv-mute); cursor:pointer; padding:0 7px; }
.rv-pager button:hover:not(:disabled):not(.on) { background:var(--rv-soft); color:var(--rv-ink); }
.rv-pager button.on { background:var(--rv-dark); color:#fff; }
.rv-pager button:disabled { opacity:.35; cursor:default; }
.rv-pager .gap { color:var(--rv-faint); padding:0 3px; }
/* detail view */
.rv-dbar { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:10px 20px; border-bottom:1px solid var(--rv-line); flex-shrink:0; }
.rv-back { border:0; background:none; font-family:inherit; font-size:.76rem; font-weight:600; color:var(--rv-mute); cursor:pointer; display:flex; align-items:center; gap:6px; padding:4px 0; }
.rv-back:hover { color:var(--rv-ink); }
.rv-step { display:flex; align-items:center; gap:6px; font-size:.7rem; color:var(--rv-mute); }
.rv-step button { width:26px; height:26px; border:1px solid var(--rv-line); background:#fff; border-radius:7px; cursor:pointer; color:var(--rv-mute); font-size:.7rem; }
.rv-step button:hover:not(:disabled) { background:var(--rv-soft); color:var(--rv-ink); }
.rv-step button:disabled { opacity:.35; cursor:default; }
.rv-dbody { flex:1; overflow:auto; padding:18px 20px 22px; min-height:0; }
.rv-id { display:flex; align-items:center; gap:14px; margin-bottom:18px; }
.rv-id .rv-av { width:48px; height:48px; font-size:1.05rem; }
.rv-id-nm { font-size:1.05rem; font-weight:800; letter-spacing:-.1px; display:flex; align-items:center; gap:9px; flex-wrap:wrap; }
.rv-facts { display:grid; grid-template-columns:repeat(3,1fr); gap:1px; background:var(--rv-line); border:1px solid var(--rv-line); border-radius:12px; overflow:hidden; margin-bottom:20px; }
.rv-fact { background:#fff; padding:12px 14px; min-width:0; }
.rv-fact dt { font-size:.6rem; font-weight:700; text-transform:uppercase; letter-spacing:.5px; color:var(--rv-faint); margin:0 0 3px; }
.rv-fact dd { margin:0; font-size:.82rem; font-weight:600; overflow-wrap:anywhere; }
.rv-sech { font-size:.72rem; font-weight:700; color:var(--rv-ink); margin:0 0 8px; display:flex; align-items:center; gap:8px; }
.rv-sech span { font-weight:600; color:var(--rv-faint); }
.rv-comp { width:100%; border-collapse:collapse; font-size:.78rem; border:1px solid var(--rv-line); border-radius:12px; overflow:hidden; }
.rv-comp th { text-align:left; font-size:.6rem; font-weight:700; text-transform:uppercase; letter-spacing:.5px; color:var(--rv-faint); background:var(--rv-soft); padding:8px 12px; }
.rv-comp td { padding:9px 12px; border-top:1px solid #f0f1f2; }
.rv-note { font-size:.74rem; color:var(--rv-mute); background:var(--rv-soft); border-radius:10px; padding:10px 12px; margin-bottom:16px; }
.rv-actions { display:flex; gap:8px; margin-top:20px; }
.rv-btn { display:inline-flex; align-items:center; gap:6px; border:1px solid var(--rv-line); background:#fff; color:var(--rv-ink); font-family:inherit; font-size:.76rem; font-weight:600; padding:8px 14px; border-radius:9px; text-decoration:none; cursor:pointer; }
.rv-btn:hover { background:var(--rv-soft); color:var(--rv-ink); }
@media(max-width:820px){ .rv-hide-sm{display:none;} .rv-facts{grid-template-columns:repeat(2,1fr);} }
@media(max-width:560px){ .rv-bd{padding:0;} .rv-modal{height:100vh;max-width:none;border-radius:0;} .rv-seg{order:3;} .rv-facts{grid-template-columns:1fr 1fr;} }

.cty-all { margin-left:auto; display:none; border:1px solid var(--border); background:var(--off-white); color:var(--red); font-size:.62rem; font-weight:700; padding:3px 11px; border-radius:999px; cursor:pointer; line-height:1.2; }
.cty-all:hover { background:var(--red-light); border-color:#fecaca; }
.cty-bd { position:fixed; inset:0; background:rgba(0,0,0,.45); backdrop-filter:blur(4px); z-index:9999; display:none; align-items:center; justify-content:center; padding:20px; }
.cty-bd.open { display:flex; }
.cty-box { background:var(--white); border-radius:16px; width:100%; max-width:440px; max-height:80vh; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 24px 64px rgba(0,0,0,.28); }
.cty-head { display:flex; align-items:flex-start; justify-content:space-between; gap:10px; padding:15px 18px 11px; border-bottom:1px solid var(--border); }
.cty-ttl { font-size:.92rem; font-weight:800; color:var(--ink); }
.cty-sub { font-size:.68rem; color:var(--ink-3); margin-top:2px; }
.cty-x { border:0; background:var(--off-white); width:28px; height:28px; border-radius:8px; color:var(--ink-3); cursor:pointer; flex-shrink:0; }
.cty-x:hover { color:var(--ink); }
.cty-list { overflow-y:auto; padding:6px 18px 14px; }
.cty-foot { padding:9px 18px; border-top:1px solid var(--border); font-size:.7rem; color:var(--ink-3); }

/* ── Insights button + modal ─────────────────────────────────── */
/* Soft amber pill: reads as a distinct action without fighting the red theme */
.insights-btn { border:1.5px solid #fde68a; background:#fffbeb; color:#b45309; border-radius:999px; padding:4px 13px; margin-left:6px; font-size:.74rem; font-weight:700; cursor:pointer; white-space:nowrap; display:inline-flex; align-items:center; gap:6px; box-shadow:none; transition:background .14s, border-color .14s; }
.insights-btn i { color:#d97706; }
.insights-btn:hover { background:#fef3c7; border-color:#fcd34d; transform:none; box-shadow:none; }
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
            <div class="dash-topbar-right">
                <a href="{{ route('admin.historical-stats.index') }}" class="historical-btn">
                    <i class="bi bi-bar-chart-steps"></i> Hybrid Statistics
                </a>
            </div>
        </div>

        <div class="period-bar">
            <div class="period-bar-left">
                <span class="period-bar-label"><i class="bi bi-funnel-fill me-1"></i>View</span>
                <div class="period-toggle">
                    <button class="period-btn active" data-period="overall"  onclick="switchPeriod('overall')">Overall</button>
                    <button class="period-btn"         data-period="yearly"  onclick="switchPeriod('yearly')">Yearly</button>
                    <button class="period-btn"         data-period="monthly" onclick="switchPeriod('monthly')">Monthly</button>
                    <button class="period-btn"         data-period="weekly"  onclick="switchPeriod('weekly')">Weekly</button>
                    <button type="button" class="insights-btn" onclick="openInsights()"><i class="bi bi-lightbulb-fill"></i> Insights</button>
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
                <label class="filter-pill filter-yearly">
                    <span class="fp-label"><i class="bi bi-calendar"></i>&nbsp;Year</span>
                    <div class="fp-sel-wrap">
                        <select id="yearlyYear" onchange="loadData()">
                            @foreach(range(now()->year, now()->year-9) as $y)
                                <option value="{{ $y }}" {{ now()->year==$y?'selected':'' }}>{{ $y }}</option>
                            @endforeach
                        </select>
                    </div>
                </label>
                <label class="filter-pill filter-yearly">
                    <span class="fp-label"><i class="bi bi-pin-map"></i>&nbsp;Barangay</span>
                    <div class="fp-sel-wrap">
                        <select id="yearlyBrgy" onchange="loadData()">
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
                        value="{{ now()->format('o') }}-W{{ now()->format('W') }}"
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

        <div class="main-cards-row">
            <div class="hero-card">
                <div class="hero-top">
                    <div class="hc-eyebrow"><i class="bi bi-eye-fill me-1"></i>Total Visits</div>
                    <div class="hc-val" id="kpiVisits">{{ number_format($stats['total_visits']) }}</div>
                    <div class="hc-sub">All recorded check-ins</div>
                </div>

                    {{-- Visitors by Sex — sits under the total count --}}
                    @php
                        $sex       = collect($visitorSex)->reduce(function ($out, $count, $key) {
                            $k = strtolower(trim((string) $key));
                            $k = ['m' => 'male', 'f' => 'female'][$k] ?? $k;
                            $out[$k] = ($out[$k] ?? 0) + $count;
                            return $out;
                        }, []);
                        $male      = $sex['male']   ?? 0;
                        $female    = $sex['female'] ?? 0;
                        $gTot      = $male + $female;
                        $malePct   = $gTot ? round(($male / $gTot) * 100, 1) : 0;
                        $femalePct = $gTot ? round(100 - $malePct, 1) : 0;
                    @endphp
                    <div class="hero-sex">
                        <div class="hero-sex-ttl"><i class="bi bi-gender-ambiguous me-1"></i>Visitors by Sex</div>
                        <div class="gender-split">
                            <div class="gender-half m">
                                <span class="gh-emoji"><i class="bi bi-gender-male"></i></span>
                                <div class="gh-num mc" id="genderMale">{{ number_format($male) }}</div>
                                <div class="gh-pct"    id="genderMalePct">{{ number_format($malePct, 1) }}%</div>
                                <div class="gh-lbl">Male</div>
                            </div>
                            <div class="gender-half f">
                                <span class="gh-emoji"><i class="bi bi-gender-female"></i></span>
                                <div class="gh-num fc" id="genderFemale">{{ number_format($female) }}</div>
                                <div class="gh-pct"    id="genderFemalePct">{{ number_format($femalePct, 1) }}%</div>
                                <div class="gh-lbl">Female</div>
                            </div>
                        </div>
                        <div class="g-bar-wrap">
                            <div class="g-bar" id="genderBar" style="width:{{ $malePct }}%"></div>
                        </div>
                        <div class="g-foot">
                            <span id="gFootM">Male {{ number_format($malePct, 1) }}%</span>
                            <span id="gFootF">Female {{ number_format($femalePct, 1) }}%</span>
                        </div>
                    </div>
            </div>

            <div class="chart-panel">
                <div class="cp-head">
                    <div class="cp-ttl"><i class="bi bi-graph-up-arrow"></i> Visits Trend</div>
                    <span class="cp-head-r"><small style="color:var(--ink-3);font-size:.67rem;" id="visitsTrendLabel">Last 6 months</small>
                        <div class="range-switch" data-chart="visits" title="Chart range">
                            <button type="button" data-r="6" class="on" onclick="setRange('visits','6')">6M</button>
                            <button type="button" data-r="12" title="This year, January to December" onclick="setRange('visits','12')">12M</button>
                            <button type="button" data-r="all" title="Every year" onclick="setRange('visits','all')">All</button>
                        </div></span>
                </div>
                <div class="cp-body"><canvas id="visitsChart" height="105"></canvas></div>
            </div>
            <div class="chart-panel">
                <div class="cp-head">
                    <div class="cp-ttl"><i class="bi bi-bar-chart-fill"></i> Bookings Trend</div>
                    <span class="cp-head-r"><small style="color:var(--ink-3);font-size:.67rem;" id="bookingsTrendLabel">Last 6 months</small>
                        <div class="range-switch" data-chart="bookings" title="Chart range">
                            <button type="button" data-r="6" class="on" onclick="setRange('bookings','6')">6M</button>
                            <button type="button" data-r="12" title="This year, January to December" onclick="setRange('bookings','12')">12M</button>
                            <button type="button" data-r="all" title="Every year" onclick="setRange('bookings','all')">All</button>
                        </div></span>
                </div>
                <div class="cp-body"><canvas id="bookingsChart" height="105"></canvas></div>
            </div>
        </div>

        <div class="origins-row">
            <div class="dash-card origins-c">
                <div class="dc-head">
                    <i class="bi bi-pin-map-fill"></i>
                    <span class="dc-head-title">Visitor Origins</span>
                </div>
                <div class="origins-scroll" id="originsBody">
                    @php $totO = (int) $visitorOrigin->sum('count') ?: 1; @endphp
                    @forelse($visitorOrigin as $idx => $o)
                    <div class="ori-item">
                        <div class="ori-rank">{{ $idx + 1 }}</div>
                        <div class="ori-name" title="{{ $o->origin ?? 'Unknown' }}">{{ $o->origin ? \Illuminate\Support\Str::of($o->origin)->replace('_', ' ')->title() : 'Unknown' }}</div>
                        <div class="ori-bar" data-tip="{{ number_format(($o->count/$totO)*100, 1) }}%" style="--w:{{ round(($o->count/$totO)*100, 1) }}%"><div class="ori-fill" style="width:{{ round(($o->count/$totO)*100, 1) }}%"></div></div>
                        <div class="ori-cnt" data-count="{{ $o->count }}">{{ $o->count }}</div>
                    </div>
                    @empty
                    <div class="ori-empty">No origin data yet.</div>
                    @endforelse
                </div>
            </div>

            <div class="dash-card countries-c">
                <div class="dc-head">
                    <i class="bi bi-globe-americas"></i>
                    <span class="dc-head-title">Foreign Visitors by Country</span>
                    <button type="button" class="cty-all" id="countryAllBtn" onclick="openCountries()">View all</button>
                </div>
                <div class="origins-scroll" id="countriesBody">
                    @php
                        $cAll   = collect($visitorCountries ?? [])->values();
                        $cTotal = (int) $cAll->sum('count');
                        $cRows  = [];
                        if ($cTotal > 0) {
                            $top = $cAll->take(3);
                            $used = 0;
                            foreach ($top as $c) {
                                $p = round(($c->count / $cTotal) * 100, 1);
                                $used += $p;
                                $cRows[] = ['name' => $c->country, 'count' => (int) $c->count, 'pct' => $p, 'others' => false];
                            }
                            if ($cAll->count() > 3) {
                                $oc = $cTotal - (int) $top->sum('count');
                                $cRows[] = ['name' => 'Others', 'count' => $oc, 'pct' => round(max(0, 100 - $used), 1), 'others' => true];
                            }
                        }
                    @endphp
                    @forelse($cRows as $idx => $r)
                    <div class="ori-item">
                        <div class="ori-rank">{{ $idx + 1 }}</div>
                        <div class="ori-name" title="{{ $r['name'] }}">{{ $r['name'] }}</div>
                        <div class="ori-bar" data-tip="{{ number_format($r['pct'], 1) }}%" style="--w:{{ $r['pct'] }}%"><div class="ori-fill" @if($r['others']) style="width:{{ $r['pct'] }}%;background:var(--ink-3);opacity:.55" @else style="width:{{ $r['pct'] }}%" @endif></div></div>
                        <div class="ori-cnt">{{ $r['count'] }}</div>
                    </div>
                    @empty
                    <div class="ori-empty">No country data yet.</div>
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
                    <img src="{{ $spot->img }}" alt="{{ $spot->name }}" loading="lazy" decoding="async">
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
                    <img src="{{ $imgUrl }}" alt="{{ $spot->name }}" loading="lazy" decoding="async">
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
            <button type="button" class="sec-lnk sec-lnk-btn" id="rvOpenBtn" onclick="openVisitsModal()">View all <i class="bi bi-arrow-right"></i></button>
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

{{-- ── Check-in history modal (Recent Visits → View all) ── --}}
<div class="rv-bd" id="rvBd" onclick="rvBackdrop(event)">
    <div class="rv-modal" role="dialog" aria-modal="true" aria-labelledby="rvTitle">
        <div class="rv-head">
            <div>
                <div class="rv-title" id="rvTitle">Check-in history</div>
                <div class="rv-sub" id="rvSub">&nbsp;</div>
            </div>
            <button type="button" class="rv-x" onclick="closeVisitsModal()" aria-label="Close"><i class="bi bi-x-lg"></i></button>
        </div>

        {{-- List view --}}
        <div class="rv-view" id="rvListView">
            <div class="rv-tools">
                <div class="rv-search">
                    <i class="bi bi-search"></i>
                    <input type="search" id="rvSearch" placeholder="Search visitor, companion, attraction, barangay…" autocomplete="off">
                </div>
                <div class="rv-seg" id="rvType" role="group" aria-label="Visit type">
                    <button type="button" data-v="" class="on">All</button>
                    <button type="button" data-v="solo">Solo</button>
                    <button type="button" data-v="me_and_companions">Group</button>
                    <button type="button" data-v="others_only">Guests</button>
                </div>
                <select class="rv-sel" id="rvBrgy" aria-label="Barangay">
                    <option value="">All barangays</option>
                    @foreach($barangays as $b)
                        <option value="{{ $b }}">{{ $b }}</option>
                    @endforeach
                </select>
                <label class="rv-lbl">From <input type="date" class="rv-date" id="rvFrom"></label>
                <label class="rv-lbl">To <input type="date" class="rv-date" id="rvTo"></label>
                <select class="rv-sel" id="rvSort" aria-label="Sort">
                    <option value="newest">Newest first</option>
                    <option value="oldest">Oldest first</option>
                </select>
                <button type="button" class="rv-reset" id="rvReset" hidden onclick="rvResetFilters()">Clear filters</button>
            </div>

            <div class="rv-tablewrap" id="rvWrap">
                <table class="rv-table">
                    <thead>
                        <tr>
                            <th>Visitor</th>
                            <th>Attraction</th>
                            <th>Type</th>
                            <th>People</th>
                            <th class="rv-hide-sm">Origin</th>
                            <th>When</th>
                        </tr>
                    </thead>
                    <tbody id="rvBody"></tbody>
                </table>
                <div class="rv-empty" id="rvEmpty" hidden></div>
            </div>

            <div class="rv-foot">
                <div id="rvInfo">&nbsp;</div>
                <div class="rv-foot-r">
                    <label>Rows
                        <select class="rv-sel" id="rvPer" style="padding:3px 6px;">
                            <option>10</option><option>25</option><option>50</option>
                        </select>
                    </label>
                    <div class="rv-pager" id="rvPager"></div>
                </div>
            </div>
        </div>

        {{-- Detail view --}}
        <div class="rv-view" id="rvDetailView" hidden>
            <div class="rv-dbar">
                <button type="button" class="rv-back" onclick="rvBackToList()"><i class="bi bi-arrow-left"></i> All check-ins</button>
                <div class="rv-step">
                    <span id="rvStepTxt"></span>
                    <button type="button" id="rvPrev" aria-label="Previous" onclick="rvStep(-1)"><i class="bi bi-chevron-left"></i></button>
                    <button type="button" id="rvNext" aria-label="Next" onclick="rvStep(1)"><i class="bi bi-chevron-right"></i></button>
                </div>
            </div>
            <div class="rv-dbody" id="rvDetail"></div>
        </div>
    </div>
</div>

{{-- Insights modal lives in its own file --}}
@include('admin.partials.insights-modal')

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

<div class="cty-bd" id="ctyBd" onclick="if(event.target===this)closeCountries()">
    <div class="cty-box" role="dialog" aria-modal="true" aria-labelledby="ctyTtl">
        <div class="cty-head">
            <div>
                <div class="cty-ttl" id="ctyTtl"><i class="bi bi-globe-americas" style="color:var(--red);"></i> Foreign Visitors by Country</div>
                <div class="cty-sub" id="ctySub">&nbsp;</div>
            </div>
            <button type="button" class="cty-x" onclick="closeCountries()" aria-label="Close"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="cty-list" id="ctyList"></div>
        <div class="cty-foot" id="ctyFoot"></div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const red = '#b91c1c', rl = 'rgba(185,28,28,.08)', gc = 'rgba(0,0,0,.03)';
    const tf = { size:10 }, tc = '#a1a1aa';
    const baseOpts = {
        responsive:true, maintainAspectRatio:false,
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

// Data for the "View all" countries list on first load (no extra request needed).
window.countryAll   = @json($visitorCountries ?? []);
window.countryLabel = 'Overall';

let visitsRange = '6', bookingsRange = '6';
function setRange(chart, r) {
    if (chart === 'visits') visitsRange = r; else bookingsRange = r;
    document.querySelectorAll(`.range-switch[data-chart="${chart}"] button`).forEach(b => b.classList.toggle('on', b.dataset.r === r));
    loadData();
}

// noLoad = true on the first page load: the server already rendered the
// "Overall" numbers, so we only show/hide the right filter controls.
function switchPeriod(p, noLoad = false) {
    currentPeriod = p;
    document.querySelectorAll('.period-btn').forEach(b => b.classList.toggle('active', b.dataset.period === p));
    document.querySelectorAll('.filter-overall').forEach(el => el.style.display = p === 'overall' ? 'flex' : 'none');
    document.querySelectorAll('.filter-yearly').forEach(el => el.style.display  = p === 'yearly'  ? 'flex' : 'none');
    document.querySelectorAll('.filter-monthly').forEach(el => el.style.display = p === 'monthly' ? 'flex' : 'none');
    document.querySelectorAll('.filter-weekly').forEach(el => el.style.display  = p === 'weekly'  ? 'flex' : 'none');
    // The 6M / 12M / All switch only exists for the Overall view
    document.querySelectorAll('.range-switch').forEach(el => el.style.display = p === 'overall' ? 'inline-flex' : 'none');
    // "View all" countries is only offered in the Overall view
    const cb = document.getElementById('countryAllBtn'); if (cb) cb.style.display = p === 'overall' ? 'inline-block' : 'none';
    if (!noLoad) loadData();
}

function getFilters() {
    if (currentPeriod === 'overall')
        return { period:'overall', barangay: document.getElementById('overallBrgy').value, visits_range: visitsRange, bookings_range: bookingsRange };
    if (currentPeriod === 'yearly')
        return { period:'yearly',
                 year:     document.getElementById('yearlyYear').value,
                 barangay: document.getElementById('yearlyBrgy').value };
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
    document.getElementById('yearlyYear').value   = '{{ now()->year }}';
    document.getElementById('yearlyBrgy').value   = '';
    document.getElementById('monthlyMonth').value = '{{ now()->month }}';
    document.getElementById('monthlyYear').value  = '{{ now()->year }}';
    document.getElementById('monthlyBrgy').value  = '';
    document.getElementById('weeklyBrgy').value   = '';
    const n = new Date(), wk = isoWeek(n);
    document.getElementById('weeklyWeek').value = `${isoYear(n)}-W${String(wk).padStart(2,'0')}`;
    switchPeriod('overall');
}

function isoWeek(d) {
    const dt = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()));
    dt.setUTCDate(dt.getUTCDate() + 4 - (dt.getUTCDay() || 7));
    const y0 = new Date(Date.UTC(dt.getUTCFullYear(), 0, 1));
    return Math.ceil((((dt - y0) / 86400000) + 1) / 7);
}

// ISO week-numbering year (differs from the calendar year around New Year)
function isoYear(d) {
    const dt = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()));
    dt.setUTCDate(dt.getUTCDate() + 4 - (dt.getUTCDay() || 7));
    return dt.getUTCFullYear();
}

function updateGender(d) {
    const v = {};
    Object.entries(d).forEach(([k, val]) => {
        let key = k.trim().toLowerCase();
        key = { m: 'male', f: 'female' }[key] || key;
        v[key] = (v[key] || 0) + Number(val);
    });
    const m = v['male'] || 0, f = v['female'] || 0, t = m + f;
    const mp = t ? Math.round((m / t) * 1000) / 10 : 0, fp = t ? Math.round((100 - mp) * 10) / 10 : 0;
    document.getElementById('genderMale').textContent      = m.toLocaleString();
    document.getElementById('genderFemale').textContent    = f.toLocaleString();
    document.getElementById('genderMalePct').textContent   = mp.toFixed(1) + '%';
    document.getElementById('genderFemalePct').textContent = fp.toFixed(1) + '%';
    document.getElementById('genderBar').style.width       = mp + '%';
    document.getElementById('gFootM').textContent          = `Male ${mp.toFixed(1)}%`;
    document.getElementById('gFootF').textContent          = `Female ${fp.toFixed(1)}%`;
}

function formatOrigin(str) {
    if (!str) return 'Unknown';
    return str.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
}

function oriPct(count, total) { return total ? Math.round((count / total) * 1000) / 10 : 0; }
function updateOrigins(data) {
    const body = document.getElementById('originsBody');
    if (!data || data.length === 0) {
        body.innerHTML = '<div class="ori-empty">No origin data for this period.</div>'; return;
    }
    const total = data.reduce((n, o) => n + Number(o.count || 0), 0) || 1;
    body.innerHTML = data.map((o, idx) => `
        <div class="ori-item">
            <div class="ori-rank">${idx + 1}</div>
            <div class="ori-name" title="${o.origin ?? 'Unknown'}">${formatOrigin(o.origin)}</div>
            <div class="ori-bar" data-tip="${oriPct(o.count, total).toFixed(1)}%" style="--w:${oriPct(o.count, total)}%"><div class="ori-fill" style="width:${oriPct(o.count, total)}%"></div></div>
            <div class="ori-cnt" data-count="${o.count}">${o.count}</div>
        </div>`).join('');
}

function openCountries() {
    const all = window.countryAll || [];
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
    const max = Math.max(0, ...all.map(o => o.count)) || 1;
    const total = all.reduce((n, o) => n + Number(o.count || 0), 0);
    document.getElementById('ctySub').textContent = window.countryLabel || 'Overall';
    document.getElementById('ctyList').innerHTML = all.length
        ? all.map((o, i) => `
            <div class="ori-item" title="${total ? Math.round((o.count / total) * 1000) / 10 : 0}%">
                <div class="ori-rank">${i + 1}</div>
                <div class="ori-name" style="width:130px" title="${esc(o.country)}">${esc(o.country)}</div>
                <div class="ori-bar"><div class="ori-fill" style="width:${total ? Math.round((o.count / total) * 1000) / 10 : 0}%"></div></div>
                <div class="ori-cnt">${o.count}</div>
            </div>`).join('')
        : '<div class="ori-empty">No country data for this period.</div>';
    document.getElementById('ctyFoot').textContent = all.length
        ? `${all.length} ${all.length === 1 ? 'country' : 'countries'} · ${total.toLocaleString()} foreign ${total === 1 ? 'visitor' : 'visitors'}`
        : '';
    document.getElementById('ctyBd').classList.add('open');
}
function closeCountries() { document.getElementById('ctyBd').classList.remove('open'); }
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeCountries(); });

function updateCountries(data) {
    const body = document.getElementById('countriesBody');
    if (!body) return;
    const total = (data || []).reduce((n, o) => n + Number(o.count || 0), 0);
    if (!data || data.length === 0 || total === 0) {
        body.innerHTML = '<div class="ori-empty">No country data for this period.</div>'; return;
    }
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
    const top = data.slice(0, 3);
    let used = 0;
    const rows = top.map(o => {
        const pct = Math.round((o.count / total) * 1000) / 10;
        used += pct;
        return { name: o.country, count: Number(o.count), pct, others: false };
    });
    if (data.length > 3) {
        const oc = total - top.reduce((n, o) => n + Number(o.count || 0), 0);
        rows.push({ name: 'Others', count: oc, pct: Math.max(0, Math.round((100 - used) * 10) / 10), others: true });
    }
    body.innerHTML = rows.map((r, idx) => `
        <div class="ori-item">
            <div class="ori-rank">${idx + 1}</div>
            <div class="ori-name" title="${esc(r.name)}">${esc(r.name)}</div>
            <div class="ori-bar" data-tip="${r.pct.toFixed(1)}%" style="--w:${r.pct}%"><div class="ori-fill" style="width:${r.pct}%${r.others ? ';background:var(--ink-3);opacity:.55' : ''}"></div></div>
            <div class="ori-cnt">${r.count}</div>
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
        const img  = s.img ? `<img src="${s.img}" alt="${s.name}" loading="lazy" decoding="async">` : `<div class="sc-ph">🏝️</div>`;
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

let filterCtrl = null;
async function loadData() {
    // Cancel any still-running previous request so a slow older response
    // can never overwrite a newer filter's numbers.
    if (filterCtrl) filterCtrl.abort();
    const myCtrl = filterCtrl = new AbortController();
    const filters = getFilters();
    const params  = new URLSearchParams(filters);
    const mNames  = ['','Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    const bSuf    = filters.barangay ? ` · ${filters.barangay}` : ' · All Barangays';
    let chip = '';
    if      (filters.period === 'overall') chip = `🌐 Overall${bSuf}`;
    else if (filters.period === 'yearly')  chip = `📅 ${filters.year}${bSuf}`;
    else if (filters.period === 'monthly') chip = `📅 ${mNames[+filters.month] || ''} ${filters.year}${bSuf}`;
    else                                   chip = `📆 Week ${filters.week}${bSuf}`;
    const chipEl = document.getElementById('activeChip'); if (chipEl) chipEl.textContent = chip;
    document.getElementById('kpiVisits').classList.add('loading');

    try {
        const res  = await fetch(`{{ route('admin.dashboard.filter') }}?${params}`, {
            headers:{ 'X-Requested-With':'XMLHttpRequest', 'Accept':'application/json' },
            cache: 'no-store',
            signal: myCtrl.signal
        });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const data = await res.json();

        document.getElementById('kpiVisits').textContent       = (data.stats.total_visits || 0).toLocaleString();

        window.vcI.data.labels           = data.visitsPerMonth.map(d => d.month);
        window.vcI.data.datasets[0].data = data.visitsPerMonth.map(d => d.count);
        window.vcI.update();

        window.bcI.data.labels           = data.bookingsPerMonth.map(d => d.month);
        window.bcI.data.datasets[0].data = data.bookingsPerMonth.map(d => d.count);
        window.bcI.update();

        document.getElementById('visitsTrendLabel').textContent   = data.visitsTrendLabel   ?? data.trendLabel;
        document.getElementById('bookingsTrendLabel').textContent = data.bookingsTrendLabel ?? data.trendLabel;

        if (data.genderData) updateGender(data.genderData);
        if (data.originData) updateOrigins(data.originData);
        if (data.countryData) updateCountries(data.countryData);
        window.countryAll   = data.countryAll || [];
        window.countryLabel = data.label;
        if (data.topSpots)   updateSpots(data.topSpots, data.label);

    } catch (err) {
        if (err.name !== 'AbortError') console.error('Dashboard filter error:', err);
    } finally {
        if (myCtrl === filterCtrl) document.getElementById('kpiVisits').classList.remove('loading');
    }
}

// First load: the server already rendered the Overall numbers, so just set up
// the filter controls — no second round of queries (noLoad = true).
document.addEventListener('DOMContentLoaded', () => switchPeriod('overall', true));
</script>

<script>
/* Check-in history modal — Recent Visits → View all */
(function () {
    const URL_LIST  = "{{ route('admin.dashboard.visits') }}";
    const URL_SPOT  = "/admin/spots/";
    const $ = id => document.getElementById(id);
    const st = { page: 1, per: 10, search: '', type: '', barangay: '', from: '', to: '', sort: 'newest',
                 rows: [], meta: null, open: -1, loaded: false };
    let ctrl = null, timer = null, opener = null;

    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
    const tagCls = { solo:'solo', me_and_companions:'group', others_only:'guests' };
    const tag = r => `<span class="rv-tag ${tagCls[r.visit_type] || 'solo'}">${esc(r.type_label)}</span>`;

    function filtersActive() { return !!(st.search || st.type || st.barangay || st.from || st.to || st.sort !== 'newest'); }

    function originCell(r) {
        if (r.origin) return esc(r.origin);
        const set = [...new Set((r.companions || []).map(c => c.origin).filter(Boolean))];
        if (set.length === 1) return esc(set[0]);
        return set.length > 1 ? `${set.length} origins` : '<span class="rv-dash">—</span>';
    }

    async function load() {
        if (ctrl) ctrl.abort();
        ctrl = new AbortController();
        $('rvWrap').classList.add('loading');
        const q = new URLSearchParams({ page: st.page, per_page: st.per, sort: st.sort });
        if (st.search)   q.set('search', st.search);
        if (st.type)     q.set('type', st.type);
        if (st.barangay) q.set('barangay', st.barangay);
        if (st.from)     q.set('date_from', st.from);
        if (st.to)       q.set('date_to', st.to);
        try {
            const res = await fetch(`${URL_LIST}?${q}`, { signal: ctrl.signal,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const json = await res.json();
            st.rows = json.data || [];
            st.meta = json.meta;
            st.loaded = true;
            // A page that no longer exists (filters narrowed the list) → go to the last real one.
            if (st.rows.length === 0 && st.meta.total > 0 && st.page > st.meta.last_page) {
                st.page = st.meta.last_page; return load();
            }
            render();
        } catch (e) {
            if (e.name === 'AbortError') return;
            renderError();
        } finally {
            if (ctrl && !ctrl.signal.aborted) $('rvWrap').classList.remove('loading');
        }
    }

    function render() {
        const m = st.meta;
        const body = $('rvBody'), empty = $('rvEmpty');
        $('rvSub').textContent = m.total.toLocaleString() + (m.total === 1 ? ' check-in' : ' check-ins') + (filtersActive() ? ' match your filters' : ' recorded');
        $('rvReset').hidden = !filtersActive();

        if (st.rows.length === 0) {
            body.innerHTML = '';
            empty.hidden = false;
            empty.innerHTML = filtersActive()
                ? '<i class="bi bi-search"></i>No check-ins match these filters.<br><button type="button" class="rv-btn" onclick="rvResetFilters()">Clear filters</button>'
                : '<i class="bi bi-clock-history"></i>No check-ins recorded yet.';
        } else {
            empty.hidden = true;
            body.innerHTML = st.rows.map((r, i) => `
                <tr tabindex="0" data-i="${i}">
                    <td><div class="rv-who"><div class="rv-av">${esc((r.name || '?').charAt(0).toUpperCase())}</div>
                        <div style="min-width:0"><div class="rv-nm">${esc(r.name)}</div>
                        <div class="rv-mt">${r.kind === 'guests' ? 'Scanner · guests only' : esc(r.email || '')}</div></div></div></td>
                    <td><div class="rv-nm">${esc(r.spot_name)}</div><div class="rv-mt">${esc(r.barangay || '')}</div></td>
                    <td>${tag(r)}</td>
                    <td class="rv-num">${r.party_size}</td>
                    <td class="rv-hide-sm">${originCell(r)}</td>
                    <td><div style="white-space:nowrap">${esc(r.date_label || '—')}</div><div class="rv-mt">${esc(r.time_label || '')}</div></td>
                </tr>`).join('');
        }

        $('rvInfo').textContent = m.total ? `Showing ${m.from}–${m.to} of ${m.total.toLocaleString()}` : '';
        renderPager();
    }

    function renderError() {
        $('rvBody').innerHTML = '';
        const empty = $('rvEmpty'); empty.hidden = false;
        empty.innerHTML = '<i class="bi bi-exclamation-circle"></i>Could not load the check-ins.<br><button type="button" class="rv-btn" onclick="rvReload()">Try again</button>';
        $('rvInfo').textContent = ''; $('rvPager').innerHTML = '';
        $('rvWrap').classList.remove('loading');
    }

    function pageList(cur, last) {
        if (last <= 7) return Array.from({ length: last }, (_, i) => i + 1);
        const s = new Set([1, last, cur, cur - 1, cur + 1]);
        if (cur <= 3) { s.add(2); s.add(3); }
        if (cur >= last - 2) { s.add(last - 1); s.add(last - 2); }
        const arr = [...s].filter(n => n >= 1 && n <= last).sort((a, b) => a - b), out = [];
        arr.forEach((n, i) => { if (i && n - arr[i - 1] > 1) out.push('…'); out.push(n); });
        return out;
    }

    function renderPager() {
        const m = st.meta, el = $('rvPager');
        if (!m || m.last_page <= 1) { el.innerHTML = ''; return; }
        el.innerHTML =
            `<button type="button" data-p="${m.current_page - 1}" ${m.current_page === 1 ? 'disabled' : ''} aria-label="Previous page"><i class="bi bi-chevron-left"></i></button>` +
            pageList(m.current_page, m.last_page).map(n => n === '…'
                ? '<span class="gap">…</span>'
                : `<button type="button" data-p="${n}" class="${n === m.current_page ? 'on' : ''}">${n}</button>`).join('') +
            `<button type="button" data-p="${m.current_page + 1}" ${m.current_page === m.last_page ? 'disabled' : ''} aria-label="Next page"><i class="bi bi-chevron-right"></i></button>`;
    }

    /* ── detail ─────────────────────────────────────────── */
    function showDetail(i) {
        const r = st.rows[i]; if (!r) return;
        st.open = i;
        const guests = r.kind === 'guests';
        const fact = (k, v) => `<div class="rv-fact"><dt>${k}</dt><dd>${v || '<span class="rv-dash">—</span>'}</dd></div>`;
        const comps = r.companions || [];
        $('rvDetail').innerHTML = `
            <div class="rv-id">
                <div class="rv-av">${esc((r.name || '?').charAt(0).toUpperCase())}</div>
                <div>
                    <div class="rv-id-nm">${esc(r.name)} ${tag(r)}</div>
                    <div class="rv-mt" style="max-width:none">${[r.email, r.phone].filter(Boolean).map(esc).join(' · ') || '&nbsp;'}</div>
                </div>
            </div>
            ${guests ? '<div class="rv-note">This visit was scanned by the person above, who did not check in themselves. Only their guests are counted.</div>' : ''}
            <dl class="rv-facts" style="margin-bottom:20px">
                ${fact('Attraction', esc(r.spot_name))}
                ${fact('Barangay', esc(r.barangay))}
                ${fact('People counted', r.party_size)}
                ${fact('Date', esc(r.date_label))}
                ${fact('Time', esc(r.time_label) + (r.ago ? ` <span class="rv-mt" style="display:inline">· ${esc(r.ago)}</span>` : ''))}
                ${fact('Check-in method', esc(r.method))}
                ${guests ? '' : fact('Visitor origin', esc(r.origin))}
                ${guests ? '' : fact('Visitor sex', esc(r.sex))}
                ${fact('Record', '<span class="rv-mt" style="max-width:none">' + esc(String(r.id).slice(0, 8)) + '</span>')}
            </dl>
            <div class="rv-sech">${guests ? 'Guests' : 'Companions'} <span>${comps.length}</span></div>
            ${comps.length ? `
                <table class="rv-comp"><thead><tr><th>Name</th><th>Sex</th><th>Origin</th></tr></thead><tbody>
                    ${comps.map(c => `<tr><td>${esc(c.name)}</td><td>${esc(c.sex ? String(c.sex).charAt(0).toUpperCase() + String(c.sex).slice(1).toLowerCase() : '')}</td><td>${esc(c.origin || '')}</td></tr>`).join('')}
                </tbody></table>` : '<div class="rv-note" style="margin:0">No companions on this check-in.</div>'}
            <div class="rv-actions">
                ${r.spot_id ? `<a class="rv-btn" href="${URL_SPOT}${encodeURIComponent(r.spot_id)}"><i class="bi bi-geo-alt"></i> Open attraction</a>` : ''}
            </div>`;
        $('rvStepTxt').textContent = `${i + 1} of ${st.rows.length} on this page`;
        $('rvPrev').disabled = i === 0;
        $('rvNext').disabled = i === st.rows.length - 1;
        $('rvListView').hidden = true;
        $('rvDetailView').hidden = false;
        // Pad the last row of the facts grid with blank cells so no grey shows through.
        const grid = $('rvDetail').querySelector('.rv-facts');
        if (grid) {
            const cols = (getComputedStyle(grid).gridTemplateColumns || '').split(' ').filter(Boolean).length || 1;
            const rem = grid.children.length % cols;
            if (rem) for (let k = 0; k < cols - rem; k++) grid.insertAdjacentHTML('beforeend', '<div class="rv-fact"></div>');
        }
        $('rvDetail').scrollTop = 0;
    }

    /* ── public handlers (used by inline onclick) ─────────── */
    window.openVisitsModal = function () {
        opener = document.activeElement;
        $('rvBd').classList.add('open');
        document.body.style.overflow = 'hidden';
        rvBackToList();
        load();
        setTimeout(() => $('rvSearch').focus(), 50);
    };
    window.closeVisitsModal = function () {
        $('rvBd').classList.remove('open');
        document.body.style.overflow = '';
        if (ctrl) ctrl.abort();
        if (opener && opener.focus) opener.focus();
    };
    window.rvBackdrop = e => { if (e.target === $('rvBd')) closeVisitsModal(); };
    window.rvBackToList = function () { st.open = -1; $('rvDetailView').hidden = true; $('rvListView').hidden = false; };
    window.rvStep = d => { const n = st.open + d; if (n >= 0 && n < st.rows.length) showDetail(n); };
    window.rvReload = () => load();
    window.rvResetFilters = function () {
        Object.assign(st, { page: 1, search: '', type: '', barangay: '', from: '', to: '', sort: 'newest' });
        $('rvSearch').value = ''; $('rvBrgy').value = ''; $('rvFrom').value = ''; $('rvTo').value = ''; $('rvSort').value = 'newest';
        $('rvFrom').max = ''; $('rvTo').min = '';
        $('rvType').querySelectorAll('button').forEach(b => b.classList.toggle('on', b.dataset.v === ''));
        load();
    };

    /* ── wiring ───────────────────────────────────────────── */
    function wire() {
        $('rvSearch').addEventListener('input', e => {
            clearTimeout(timer);
            timer = setTimeout(() => { st.search = e.target.value.trim(); st.page = 1; load(); }, 300);
        });
        $('rvType').addEventListener('click', e => {
            const b = e.target.closest('button'); if (!b) return;
            st.type = b.dataset.v; st.page = 1;
            $('rvType').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b));
            load();
        });
        $('rvBrgy').addEventListener('change', e => { st.barangay = e.target.value; st.page = 1; load(); });
        $('rvFrom').addEventListener('change', e => { st.from = e.target.value; $('rvTo').min = st.from; st.page = 1; load(); });
        $('rvTo').addEventListener('change',   e => { st.to   = e.target.value; $('rvFrom').max = st.to; st.page = 1; load(); });
        $('rvSort').addEventListener('change', e => { st.sort = e.target.value; st.page = 1; load(); });
        $('rvPer').addEventListener('change',  e => { st.per = +e.target.value; st.page = 1; load(); });
        $('rvPager').addEventListener('click', e => {
            const b = e.target.closest('button[data-p]'); if (!b || b.disabled) return;
            st.page = +b.dataset.p; load();
            $('rvWrap').scrollTop = 0;
        });
        $('rvBody').addEventListener('click', e => { const tr = e.target.closest('tr[data-i]'); if (tr) showDetail(+tr.dataset.i); });
        $('rvBody').addEventListener('keydown', e => {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            const tr = e.target.closest('tr[data-i]'); if (tr) { e.preventDefault(); showDetail(+tr.dataset.i); }
        });
        document.addEventListener('keydown', e => {
            if (!$('rvBd').classList.contains('open')) return;
            if (e.key === 'Escape') { $('rvDetailView').hidden ? closeVisitsModal() : rvBackToList(); }
            else if (!$('rvDetailView').hidden && e.key === 'ArrowLeft')  rvStep(-1);
            else if (!$('rvDetailView').hidden && e.key === 'ArrowRight') rvStep(1);
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', wire); else wire();
})();
</script>

{{-- ── Reverb real-time check-in listener (local only; shared hosting cannot run Reverb) ── --}}
@if(app()->environment('local'))
<script>
// The Pusher client is only needed for live updates, so it is fetched after
// the page has finished loading and the browser is idle — it no longer
// competes with the dashboard's first paint.
function startRealtime() {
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

    channel.bind('pusher:ping', function () {
        pusher.connection.socket.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
    });

    channel.bind('pusher:subscription_error', function (err) {
        console.error('Reverb subscription error:', err);
    });

    const escLive = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));

    function getCurrentGender() {
        const m = parseInt(document.getElementById('genderMale')?.textContent?.replace(/,/g, '') || '0', 10);
        const f = parseInt(document.getElementById('genderFemale')?.textContent?.replace(/,/g, '') || '0', 10);
        return { male: m, female: f };
    }

    function updateGenderUI(male, female) {
        const total = male + female;
        const mp    = total ? Math.round((male / total) * 1000) / 10 : 0;
        const fp    = total ? Math.round((100 - mp) * 10) / 10 : 0;
        document.getElementById('genderMale').textContent      = male.toLocaleString();
        document.getElementById('genderFemale').textContent    = female.toLocaleString();
        document.getElementById('genderMalePct').textContent   = mp.toFixed(1) + '%';
        document.getElementById('genderFemalePct').textContent = fp.toFixed(1) + '%';
        document.getElementById('genderBar').style.width       = mp + '%';
        document.getElementById('gFootM').textContent          = `Male ${mp.toFixed(1)}%`;
        document.getElementById('gFootF').textContent          = `Female ${fp.toFixed(1)}%`;
    }

    function updateOriginUI(origin) {
        if (!origin) return;
        const body = document.getElementById('originsBody');
        let found  = false;

        body.querySelectorAll('.ori-item').forEach(item => {
            const nameEl = item.querySelector('.ori-name');
            const cntEl  = item.querySelector('.ori-cnt');
            if (!nameEl || !cntEl) return;
            if (nameEl.title === origin) {
                cntEl.dataset.count = (parseInt(cntEl.dataset.count, 10) || 0) + 1;
                found = true;
            }
        });

        if (!found) {
            const empty = body.querySelector('.ori-empty');
            if (empty) empty.remove();
            const idx = body.querySelectorAll('.ori-item').length + 1;
            const row = document.createElement('div');
            row.className = 'ori-item';
            row.innerHTML = `
                <div class="ori-rank">${idx}</div>
                <div class="ori-name" title="${escLive(origin)}">${escLive(formatOrigin(origin))}</div>
                <div class="ori-bar" data-tip="0%" style="--w:0%"><div class="ori-fill" style="width:0%"></div></div>
                <div class="ori-cnt" data-count="1">1</div>
            `;
            body.appendChild(row);
        }

        // every row is a share of the new total
        const rows  = [...body.querySelectorAll('.ori-item')];
        const total = rows.reduce((n, r) => n + (parseInt(r.querySelector('.ori-cnt')?.dataset.count, 10) || 0), 0) || 1;
        rows.forEach(r => {
            const cntEl = r.querySelector('.ori-cnt');
            const fill  = r.querySelector('.ori-fill');
            const c = parseInt(cntEl.dataset.count, 10) || 0;
            cntEl.textContent = c;
            fill.style.width = oriPct(c, total) + '%';
            const bar = r.querySelector('.ori-bar');
            bar.dataset.tip = oriPct(c, total).toFixed(1) + '%';
            bar.style.setProperty('--w', oriPct(c, total) + '%');
        });
    }

    function updateChart() {
        if (!window.vcI) return;
        const f = getFilters();
        if (f.barangay) return; // the event does not say which barangay it belongs to

        const now = new Date();
        const mon = now.toLocaleString('en', { month: 'short' });
        let label = mon;
        if (f.period === 'overall' && f.visits_range === 'all') label = String(now.getFullYear());
        if (f.period === 'yearly' && +f.year !== now.getFullYear()) return;
        if (f.period === 'monthly') {
            if (+f.year !== now.getFullYear() || +f.month !== now.getMonth() + 1) return;
            label = `${now.getDate()} ${mon}`;
        }
        if (f.period === 'weekly') {
            if (f.week !== `${isoYear(now)}-W${String(isoWeek(now)).padStart(2, '0')}`) return;
            label = now.toLocaleString('en', { weekday: 'short' });
        }

        const i = window.vcI.data.labels.findIndex(l => String(l).trim() === label);
        if (i < 0) return;
        const data = window.vcI.data.datasets[0].data;
        data[i] = (Number(data[i]) || 0) + 1;
        window.vcI.update('none');
    }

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
            <div class="vr-av">${escLive(initial)}</div>
            <div class="vr-name">${escLive(data.touristName ?? 'Anonymous')}</div>
            <div class="vr-spot">
                <i class="bi bi-geo-alt" style="color:var(--red);font-size:.64rem;margin-right:2px;"></i>
                ${escLive(data.spotName)}
            </div>
            <span class="vr-type ${type.cls}"><i class="bi ${type.icon}"></i> ${type.label}</span>
            ${data.origin ? `<span class="vr-org">${escLive(formatOrigin(data.origin))}</span>` : ''}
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
                    <div class="vr-comp-av">${escLive((c.companion_name || '?').charAt(0).toUpperCase())}</div>
                    <div class="vr-comp-name">${escLive(c.companion_name)}</div>
                    <div class="vr-comp-meta">${escLive(c.sex)}${c.origin ? ' · ' + escLive(formatOrigin(c.origin)) : ''}</div>
                </div>
            `).join('');
            row.insertAdjacentElement('afterend', compBox);
        }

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

    channel.bind('new-checkin', function (data) {

        const companions = Array.isArray(data.companions) ? data.companions : [];

        const people = [];
        if (data.sex || data.origin) {
            people.push({ sex: data.sex, origin: data.origin });
        }
        companions.forEach(c => people.push({ sex: c.sex, origin: c.origin }));

        const kpi      = document.getElementById('kpiVisits');
        const current  = parseInt(kpi.textContent.replace(/,/g, ''), 10) || 0;
        const addCount = data.totalPeople && data.totalPeople > 0 ? data.totalPeople : 1;
        kpi.textContent = (current + addCount).toLocaleString();

        insertRecentVisitRow(data);

        const genderPeople = people.filter(p => p.sex);
        if (genderPeople.length > 0) {
            const g = getCurrentGender();
            genderPeople.forEach(p => {
                const s = String(p.sex).trim().toLowerCase();
                if (s === 'male'   || s === 'm') g.male++;
                if (s === 'female' || s === 'f') g.female++;
            });
            updateGenderUI(g.male, g.female);
        }

        people.filter(p => p.origin).forEach(p => updateOriginUI(p.origin));

        if (data.spotId) {
            const bumps = data.totalPeople && data.totalPeople > 0 ? data.totalPeople : 1;
            for (let i = 0; i < bumps; i++) updateSpotCard(data.spotId);
        }

        const chartBumps = data.totalPeople && data.totalPeople > 0 ? data.totalPeople : 1;
        for (let i = 0; i < chartBumps; i++) updateChart();
    });
}
window.addEventListener('load', () => {
    (window.requestIdleCallback || (f => setTimeout(f, 300)))(() => {
        const s = document.createElement('script');
        s.src = 'https://js.pusher.com/8.2.0/pusher.min.js';
        s.onload = startRealtime;
        document.head.appendChild(s);
    });
});
</script>
@endif
<style>
@keyframes rtFadeIn {
    from { opacity:0; transform:translateY(-8px); }
    to   { opacity:1; transform:translateY(0); }
}
</style>
@endsection