@extends('layouts.app')

@section('title', 'Hybrid Data Statistics - Opol Tourism')

@push('styles')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" defer></script>
<style>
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
    --blue:       #2563eb;
    --amber:      #d97706;
    --card-r:     14px;
}
.main-content { background: var(--off-white) !important; padding: 20px 22px 48px !important; }
.hs-topbar { display:flex; align-items:center; justify-content:space-between; margin-bottom:12px; flex-wrap:wrap; gap:10px; }
.hs-back { display:inline-flex; align-items:center; gap:6px; color:var(--ink-3); font-size:.78rem; font-weight:700; text-decoration:none; margin-bottom:6px; }
.hs-back:hover { color:var(--red); }
.hs-topbar-left h4 { font-size:1.15rem; font-weight:800; color:var(--ink); margin:0; }
.hs-add-btn { display:inline-flex; align-items:center; gap:7px; background:var(--red); border:none; color:#fff; font-size:.78rem; font-weight:700; padding:10px 18px; border-radius:999px; cursor:pointer; box-shadow:0 3px 12px rgba(185,28,28,.25); transition:all .15s; }
.hs-add-btn:hover { background:var(--red-dark); transform:translateY(-1px); }

/* ── Hybrid summary cards ── */
.hs-summary-row { display:grid; grid-template-columns:1.3fr repeat(6,1fr); gap:8px; margin-bottom:12px; }
.hs-summary-card { background:var(--white); border:1px solid var(--border); border-radius:12px; padding:10px 12px; box-shadow:0 1px 4px rgba(0,0,0,.04); }
.hs-summary-total { background:linear-gradient(155deg,#7f1d1d,#b91c1c); border:none; }
.hs-summary-total .hs-summary-lbl, .hs-summary-total .hs-summary-val { color:#fff; }
.hs-summary-lbl { font-size:.62rem; font-weight:700; color:var(--ink-3); text-transform:uppercase; letter-spacing:.4px; margin-bottom:5px; }
.hs-summary-val { font-size:1.35rem; font-weight:900; color:var(--ink); line-height:1; }
.hs-summary-sub { font-size:.6rem; color:rgba(255,255,255,.7); margin-top:4px; }
@media(max-width:1100px){ .hs-summary-row{grid-template-columns:repeat(4,1fr);} }
@media(max-width:700px){ .hs-summary-row{grid-template-columns:repeat(2,1fr);} }

/* ── Chart panel ── */
.hs-chart-panel { background:var(--white); border-radius:var(--card-r); border:1px solid var(--border); box-shadow:0 1px 5px rgba(0,0,0,.04); overflow:hidden; margin-bottom:18px; }
.hs-chart-head { padding:14px 18px; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; min-width:0; }
.hs-chart-ttl { font-size:.92rem; font-weight:800; color:var(--ink); display:flex; align-items:center; gap:7px; }
.hs-chart-ttl i { color:var(--red); }
.hs-toggle { display:flex; gap:4px; background:var(--white); border:1.5px solid var(--border); border-radius:999px; padding:4px; box-shadow:0 1px 4px rgba(0,0,0,.05); }
.hs-toggle-btn { border:1.5px solid transparent; background:none; border-radius:999px; padding:7px 18px; font-size:.74rem; font-weight:700; color:var(--ink-3); cursor:pointer; transition:all .15s; display:inline-flex; align-items:center; gap:6px; }
.hs-toggle-btn:hover:not(.active) { background:var(--off-white); border-color:var(--border); color:var(--ink-2); }
.hs-toggle-btn.active { background:var(--red); color:#fff; box-shadow:0 2px 8px rgba(185,28,28,.3); }
.hs-chart-controls { display:flex; align-items:center; gap:8px; flex-wrap:wrap; min-width:0; }
.hs-sel-wrap { position:relative; display:flex; align-items:center; background:var(--off-white); border:1.5px solid var(--border); border-radius:999px; }
.hs-sel-wrap select { border:none; outline:none; background:transparent; font-family:inherit; font-size:.73rem; font-weight:600; color:var(--ink); cursor:pointer; appearance:none; -webkit-appearance:none; padding:7px 26px 7px 13px; }
.hs-sel-wrap::after { content:'▾'; font-size:.6rem; color:var(--ink-3); position:absolute; right:11px; pointer-events:none; }
.hs-chart-body { padding:16px 18px; }
.hs-legend { display:flex; flex-wrap:wrap; gap:8px; justify-content:center; margin-top:14px; padding-top:14px; border-top:1px solid var(--border); }
.hs-legend-pill { display:inline-flex; align-items:center; gap:6px; border:1.5px solid var(--border); background:var(--white); border-radius:999px; padding:6px 13px; font-size:.72rem; font-weight:700; color:var(--ink-2); cursor:pointer; transition:all .15s; user-select:none; }
.hs-legend-pill:hover { border-color:currentColor; box-shadow:0 1px 6px rgba(0,0,0,.08); transform:translateY(-1px); }
.hs-legend-pill.hidden { opacity:.4; background:var(--off-white); text-decoration:line-through; }
.hs-legend-dot { width:9px; height:9px; border-radius:50%; flex-shrink:0; }
.hs-legend-hint { text-align:center; font-size:.63rem; color:var(--ink-3); margin-top:6px; }
.hs-source-note { display:flex; align-items:center; gap:8px; padding:10px 18px; border-top:1px solid var(--border); font-size:.68rem; color:var(--ink-3); }

/* ── Entries table ── */
.hs-table-panel { background:var(--white); border-radius:var(--card-r); border:1px solid var(--border); box-shadow:0 1px 5px rgba(0,0,0,.04); overflow:hidden; }
.hs-table-head { padding:14px 18px; border-bottom:1px solid var(--border); font-size:.86rem; font-weight:800; color:var(--ink); display:flex; align-items:center; flex-wrap:wrap; gap:10px; min-width:0; }
.hs-table-head i { color:var(--red); }
.hs-table-filters { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
.hs-filter-reset { display:inline-flex; align-items:center; gap:5px; border:1.5px solid var(--border); background:var(--white); color:var(--ink-3); font-size:.68rem; font-weight:700; padding:7px 12px; border-radius:999px; cursor:pointer; transition:all .15s; }
.hs-filter-reset:hover { border-color:var(--red); color:var(--red); background:var(--red-light); }
.hs-no-match-row td { text-align:center; padding:24px; color:var(--ink-3); font-size:.8rem; }
.hs-table-wrap { overflow-x:auto; }
.hs-table { width:100%; border-collapse:collapse; font-size:.78rem; }
.hs-table th { text-align:left; padding:10px 14px; background:var(--off-white); color:var(--ink-3); font-weight:700; font-size:.66rem; text-transform:uppercase; letter-spacing:.4px; white-space:nowrap; border-bottom:1px solid var(--border); }
.hs-table td { padding:10px 14px; border-bottom:1px solid var(--border); color:var(--ink-2); white-space:nowrap; }
.hs-table tr:last-child td { border-bottom:none; }
.hs-table tr:hover td { background:var(--red-light); }
.hs-period-cell { font-weight:700; color:var(--ink); }
.hs-total-cell { font-weight:800; color:var(--red); }
.hs-edit-btn { display:inline-flex; align-items:center; gap:4px; background:var(--off-white); border:1.5px solid var(--border); color:var(--ink-2); font-size:.68rem; font-weight:700; padding:5px 11px; border-radius:999px; cursor:pointer; transition:all .12s; }
.hs-edit-btn:hover { border-color:var(--red); color:var(--red); background:var(--red-light); }
.hs-empty { text-align:center; padding:40px 20px; color:var(--ink-3); }
.hs-empty i { font-size:2rem; display:block; margin-bottom:10px; opacity:.5; }

/* ── Modal (Add/Edit) ── */
.hs-modal-bd { position:fixed; inset:0; background:rgba(0,0,0,.5); backdrop-filter:blur(4px); z-index:9999; display:none; align-items:center; justify-content:center; padding:20px; }
.hs-modal-bd.open { display:flex; }
.hs-modal-box { background:var(--white); border-radius:18px; width:100%; max-width:520px; max-height:90vh; overflow-y:auto; box-shadow:0 24px 64px rgba(0,0,0,.28); animation:hsIn .2s ease; }
@keyframes hsIn { from{opacity:0;transform:translateY(10px)} to{opacity:1;transform:translateY(0)} }
.hs-modal-head { padding:14px 20px 10px; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; }
.hs-modal-ttl { font-size:1.05rem; font-weight:800; color:var(--ink); }
.hs-modal-close { width:30px; height:30px; border-radius:50%; border:none; background:var(--off-white); color:var(--ink-2); font-size:1rem; cursor:pointer; display:flex; align-items:center; justify-content:center; }
.hs-modal-body { padding:12px 20px; }
.hs-field-label { font-size:.64rem; font-weight:700; color:var(--ink-3); text-transform:uppercase; letter-spacing:.4px; margin-bottom:4px; display:block; }
.hs-row-2 { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:10px; }
.hs-row-3 { display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px; margin-bottom:10px; }
.hs-row-4 { display:grid; grid-template-columns:repeat(4,1fr); gap:8px; margin-bottom:10px; }
.hs-input, .hs-select { width:100%; border:1.5px solid var(--border); border-radius:9px; padding:7px 10px; font-size:.8rem; color:var(--ink); background:var(--off-white); }
.hs-input:focus, .hs-select:focus { outline:none; border-color:var(--red); background:var(--white); }
.hs-section-lbl { font-size:.7rem; font-weight:800; color:var(--ink); margin:10px 0 8px; padding-top:8px; border-top:1px solid var(--border); display:flex; align-items:center; gap:6px; }
.hs-section-lbl i { color:var(--red); }
.hs-total-readonly { background:var(--red-light); border:1.5px solid #fecaca; border-radius:9px; padding:8px 12px; margin-bottom:10px; display:flex; align-items:center; justify-content:space-between; }
.hs-total-readonly-lbl { font-size:.72rem; font-weight:700; color:var(--red); }
.hs-total-readonly-val { font-size:1.1rem; font-weight:900; color:var(--red); }
.hs-warn { font-size:.68rem; color:var(--amber); margin-top:-8px; margin-bottom:12px; display:none; align-items:center; gap:5px; }
.hs-warn.show { display:flex; }
.hs-pw-box { background:#fffbeb; border:1.5px solid #fde68a; border-radius:9px; padding:10px 12px; margin-top:10px; }
.hs-pw-input-wrap { position:relative; }
.hs-pw-toggle { position:absolute; top:50%; right:6px; transform:translateY(-50%); width:28px; height:28px; border:none; background:none; color:var(--ink-2); cursor:pointer; display:flex; align-items:center; justify-content:center; transition:color .15s; z-index:5; }
.hs-pw-toggle:hover { color:var(--red); }
.hs-pw-lbl { font-size:.72rem; font-weight:700; color:#92400e; margin-bottom:6px; display:flex; align-items:center; gap:6px; }
.hs-modal-foot { padding:10px 20px 16px; display:flex; gap:10px; }
.hs-btn-cancel { flex:1; padding:11px; border-radius:10px; border:1.5px solid var(--border); background:var(--white); color:var(--ink-2); font-weight:700; font-size:.82rem; cursor:pointer; }
.hs-btn-save { flex:2; padding:11px; border-radius:10px; border:none; background:var(--red); color:#fff; font-weight:700; font-size:.82rem; cursor:pointer; transition:background .15s; }
.hs-btn-save:hover { background:var(--red-dark); }
.hs-btn-save:disabled { opacity:.6; cursor:not-allowed; }
.hs-error-box { background:#fef2f2; border:1.5px solid #fecaca; color:var(--red); font-size:.76rem; font-weight:600; padding:10px 13px; border-radius:10px; margin-bottom:14px; display:none; align-items:center; gap:8px; }
.hs-error-box.show { display:flex; }
.hs-toast { position:fixed; bottom:24px; right:24px; background:var(--ink); color:#fff; padding:13px 20px; border-radius:12px; font-size:.82rem; font-weight:600; box-shadow:0 8px 24px rgba(0,0,0,.25); z-index:10000; display:flex; align-items:center; gap:8px; transform:translateY(120%); opacity:0; pointer-events:none; transition:transform .3s ease, opacity .3s ease; }
.hs-toast.show { transform:translateY(0); opacity:1; pointer-events:auto; }
.hs-toast i { color:var(--success); }
</style>
@endpush

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">

        <div class="hs-topbar">
            <div class="hs-topbar-left">
                <a href="{{ route('admin.dashboard') }}" class="hs-back"><i class="bi bi-arrow-left"></i> Back to Dashboard</a>
                <h4>Hybrid Data Statistics</h4>
            </div>
            <button class="hs-add-btn" onclick="openEntryModal()">
                <i class="bi bi-plus-lg"></i> Add / Edit Entry
            </button>
        </div>

        {{-- ── Hybrid Summary — combined manual + live totals for the selected year ── --}}
        <div class="hs-summary-row" id="hsSummaryRow">
            <div class="hs-summary-card hs-summary-total">
                <div class="hs-summary-lbl">Total Visitors</div>
                <div class="hs-summary-val" id="sumTotal">—</div>
                <div class="hs-summary-sub" id="sumYearLabel">This year</div>
            </div>
            <div class="hs-summary-card">
                <div class="hs-summary-lbl">Male</div>
                <div class="hs-summary-val" id="sumMale" style="color:var(--blue);">—</div>
            </div>
            <div class="hs-summary-card">
                <div class="hs-summary-lbl">Female</div>
                <div class="hs-summary-val" id="sumFemale" style="color:var(--red);">—</div>
            </div>
            <div class="hs-summary-card">
                <div class="hs-summary-lbl">Opol</div>
                <div class="hs-summary-val" id="sumOpol">—</div>
            </div>
            <div class="hs-summary-card">
                <div class="hs-summary-lbl">Mis. Oriental</div>
                <div class="hs-summary-val" id="sumMisOr">—</div>
            </div>
            <div class="hs-summary-card">
                <div class="hs-summary-lbl">Other Prov.</div>
                <div class="hs-summary-val" id="sumOtherProv">—</div>
            </div>
            <div class="hs-summary-card">
                <div class="hs-summary-lbl">Foreign</div>
                <div class="hs-summary-val" id="sumForeign">—</div>
            </div>
        </div>

        {{-- ── Chart panel — Monthly / Yearly toggle ── --}}
        <div class="hs-chart-panel">
            <div class="hs-chart-head">
                <div class="hs-chart-ttl"><i class="bi bi-graph-up-arrow"></i> Visitor Trend</div>
                <div class="hs-chart-controls">
                    <div class="hs-toggle">
                        <button class="hs-toggle-btn active" id="viewMonthlyBtn" onclick="switchChartView('monthly')"><i class="bi bi-calendar-month"></i> Monthly</button>
                        <button class="hs-toggle-btn" id="viewYearlyBtn" onclick="switchChartView('yearly')"><i class="bi bi-calendar-range"></i> Yearly</button>
                    </div>
                    <div class="hs-sel-wrap" id="yearSelectWrap">
                        <select id="chartYear" onchange="loadChart()">
                            @for($y = now()->year; $y >= now()->year - 9; $y--)
                                <option value="{{ $y }}" {{ $y == now()->year ? 'selected' : '' }}>{{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                    <div class="hs-sel-wrap" id="yearRangeWrap" style="display:none;">
                        <select id="chartFromYear" onchange="validateYearRange('from')">
                            @for($y = now()->year - 9; $y <= now()->year; $y++)
                                <option value="{{ $y }}" {{ $y == now()->year - 4 ? 'selected' : '' }}>{{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                    <span style="font-size:.72rem;color:var(--ink-3);display:none;" id="yearRangeDash">to</span>
                    <div class="hs-sel-wrap" id="yearToWrap" style="display:none;">
                        <select id="chartToYear" onchange="validateYearRange('to')">
                            @for($y = now()->year - 9; $y <= now()->year; $y++)
                                <option value="{{ $y }}" {{ $y == now()->year ? 'selected' : '' }}>{{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                </div>
            </div>
            <div class="hs-chart-body">
                <canvas id="hsChart" height="90"></canvas>
                <div class="hs-legend" id="hsLegend"></div>
                <div class="hs-legend-hint">Tap a label to show or hide that line</div>
            </div>
            <div class="hs-source-note">
                <i class="bi bi-info-circle" style="color:var(--ink-3);"></i>
                Hover any point to see whether that month is live system data or a manually-entered value.
            </div>
        </div>

        {{-- ── Entries table ── --}}
        <div class="hs-table-panel">
            <div class="hs-table-head">
                <div style="display:flex;align-items:center;gap:7px;flex:1;"><i class="bi bi-table"></i> Manually Entered Periods</div>
                <div class="hs-table-filters">
                    <div class="hs-sel-wrap">
                        <select id="filterMonth" onchange="applyTableFilters()">
                            <option value="">All Months</option>
                            @foreach($monthNames as $num => $label)
                                <option value="{{ $num }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="hs-sel-wrap">
                        <select id="filterYear" onchange="applyTableFilters()">
                            <option value="">All Years</option>
                            @for($y = now()->year; $y >= 2015; $y--)
                                <option value="{{ $y }}">{{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                    <button class="hs-filter-reset" id="filterResetBtn" onclick="resetTableFilters()" style="display:none;">
                        <i class="bi bi-x-circle"></i> Clear
                    </button>
                </div>
            </div>
            <div class="hs-table-wrap">
                <table class="hs-table">
                    <thead>
                        <tr>
                            <th>Period</th>
                            <th>Male</th>
                            <th>Female</th>
                            <th>Total</th>
                            <th>Opol</th>
                            <th>Mis. Oriental</th>
                            <th>Other Prov.</th>
                            <th>Foreign</th>
                            <th>Entered By</th>
                            <th>Last Updated</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="entriesTableBody">
                        @forelse($entries as $e)
                        <tr data-id="{{ $e['id'] }}" data-month="{{ $e['month'] }}" data-year="{{ $e['year'] }}">
                            <td class="hs-period-cell">{{ $e['month_label'] }} {{ $e['year'] }}</td>
                            <td>{{ number_format($e['male_count']) }}</td>
                            <td>{{ number_format($e['female_count']) }}</td>
                            <td class="hs-total-cell">{{ number_format($e['total_visitors']) }}</td>
                            <td>{{ number_format($e['opol_count']) }}</td>
                            <td>{{ number_format($e['misamis_oriental_count']) }}</td>
                            <td>{{ number_format($e['other_province_count']) }}</td>
                            <td>{{ number_format($e['foreign_count']) }}</td>
                            <td>{{ $e['created_by'] }}</td>
                            <td>{{ $e['updated_at'] }}</td>
                            <td>
                                <button class="hs-edit-btn" onclick="openEntryModal(ENTRIES['{{ $e['id'] }}'])">
                                    <i class="bi bi-pencil"></i> Edit
                                </button>
                            </td>
                        </tr>
                        @empty
                        <tr id="emptyRow"><td colspan="11">
                            <div class="hs-empty">
                                <i class="bi bi-calendar-x"></i>
                                No historical periods entered yet. Click "Add / Edit Entry" to backfill an older month.
                            </div>
                        </td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

{{-- ── Add/Edit Modal ── --}}
<div class="hs-modal-bd" id="entryModalBd">
    <div class="hs-modal-box">
        <div class="hs-modal-head">
            <div class="hs-modal-ttl" id="modalTitle">Add Historical Entry</div>
            <button class="hs-modal-close" onclick="closeEntryModal()"><i class="bi bi-x"></i></button>
        </div>
        <div class="hs-modal-body">

            <div class="hs-row-2">
                <div>
                    <label class="hs-field-label">Month</label>
                    <select class="hs-select" id="fMonth">
                        @foreach($monthNames as $num => $label)
                            <option value="{{ $num }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="hs-field-label">Year</label>
                    <select class="hs-select" id="fYear">
                        @for($y = now()->year; $y >= 2015; $y--)
                            <option value="{{ $y }}">{{ $y }}</option>
                        @endfor
                    </select>
                </div>
            </div>

            <div class="hs-section-lbl"><i class="bi bi-gender-ambiguous"></i> Sex Split &amp; Total</div>
            <div class="hs-row-3">
                <div>
                    <label class="hs-field-label">Male</label>
                    <input type="number" min="0" class="hs-input" id="fMale" value="0" oninput="recalcTotal()">
                </div>
                <div>
                    <label class="hs-field-label">Female</label>
                    <input type="number" min="0" class="hs-input" id="fFemale" value="0" oninput="recalcTotal()">
                </div>
                <div>
                    <label class="hs-field-label" style="color:var(--red);">Total (auto)</label>
                    <div class="hs-total-readonly" style="padding:7px 10px;margin-bottom:0;height:30px;box-sizing:border-box;justify-content:center;">
                        <span class="hs-total-readonly-val" id="fTotalDisplay" style="font-size:.9rem;">0</span>
                    </div>
                </div>
            </div>

            <div class="hs-section-lbl"><i class="bi bi-pin-map"></i> Visitor Origins</div>
            <div class="hs-row-4">
                <div>
                    <label class="hs-field-label">Opol</label>
                    <input type="number" min="0" class="hs-input" id="fOpol" value="0" oninput="checkOriginWarning()">
                </div>
                <div>
                    <label class="hs-field-label">Mis. Oriental</label>
                    <input type="number" min="0" class="hs-input" id="fMisOr" value="0" oninput="checkOriginWarning()">
                </div>
                <div>
                    <label class="hs-field-label">Other Prov.</label>
                    <input type="number" min="0" class="hs-input" id="fOtherProv" value="0" oninput="checkOriginWarning()">
                </div>
                <div>
                    <label class="hs-field-label">Foreign</label>
                    <input type="number" min="0" class="hs-input" id="fForeign" value="0" oninput="checkOriginWarning()">
                </div>
            </div>
            <div class="hs-warn" id="originWarn">
                <i class="bi bi-info-circle"></i>
                <span>Origins don't add up to the total visitors — that's OK if this data is incomplete, just double check it's intentional.</span>
            </div>

            <div class="hs-pw-box">
                <div class="hs-pw-lbl"><i class="bi bi-shield-lock"></i> Confirm your password to save</div>
                <div class="hs-pw-input-wrap">
                    <input type="password" class="hs-input" id="fPassword" placeholder="Your account password" autocomplete="current-password" style="padding-right:38px;">
                    <button type="button" class="hs-pw-toggle" onclick="togglePasswordVisibility()" tabindex="-1">
                        <i class="bi bi-eye" id="pwToggleIcon" style="font-size:16px;"></i>
                    </button>
                </div>
            </div>

            <div class="hs-error-box" id="modalError" style="margin-top:12px;margin-bottom:0;">
                <i class="bi bi-exclamation-circle"></i>
                <span id="modalErrorText"></span>
            </div>

        </div>
        <div class="hs-modal-foot">
            <button class="hs-btn-cancel" onclick="closeEntryModal()">Cancel</button>
            <button class="hs-btn-save" id="saveBtn" onclick="saveEntry()">
                <i class="bi bi-check-lg me-1"></i> Save Entry
            </button>
        </div>
    </div>
</div>

<div class="hs-toast" id="hsToast">
    <i class="bi bi-check-circle-fill"></i>
    <span id="hsToastText">Saved successfully.</span>
</div>

<script>
const MONTH_NAMES = @json($monthNames);
// Entries are embedded ONCE (keyed by id) instead of repeated on every row.
const ENTRIES = @json($entries->keyBy('id'));
let hsChart = null;
let currentView = 'monthly';

// FIX: previously chartFromYear had no onchange handler at all — only
// chartToYear did — so changing "From" alone (with "To" already at the
// desired value) never triggered a reload, making the chart appear to
// "not react". Also fixes a second real issue: nothing prevented
// selecting a backwards range (From later than To), which the backend
// loop silently turns into an empty result — same "nothing happened"
// symptom from a different cause. Both selectors now route through this
// function, which auto-swaps the values if they're backwards before
// reloading, so the chart always reflects a valid range.
function validateYearRange(changed) {
    const fromEl = document.getElementById('chartFromYear');
    const toEl   = document.getElementById('chartToYear');
    const from = parseInt(fromEl.value, 10);
    const to   = parseInt(toEl.value, 10);

    if (from > to) {
        // Swap so the range is always valid, regardless of which side
        // the tourist just changed.
        fromEl.value = to;
        toEl.value   = from;
    }

    loadChart();
}

// ── Chart ──────────────────────────────────────────────────
function switchChartView(view) {
    currentView = view;
    document.getElementById('viewMonthlyBtn').classList.toggle('active', view === 'monthly');
    document.getElementById('viewYearlyBtn').classList.toggle('active', view === 'yearly');
    document.getElementById('yearSelectWrap').style.display = view === 'monthly' ? 'flex' : 'none';
    document.getElementById('yearRangeWrap').style.display  = view === 'yearly'  ? 'flex' : 'none';
    document.getElementById('yearRangeDash').style.display  = view === 'yearly'  ? 'inline' : 'none';
    document.getElementById('yearToWrap').style.display     = view === 'yearly'  ? 'flex' : 'none';
    loadChart();
}

// Responses are remembered for this page visit, so flipping back to a
// year/range already viewed is instant. (Saving an entry reloads the page,
// which naturally clears this.) A request counter drops stale responses
// if the user changes the selector quickly.
const chartCache = new Map();
let chartReq = 0;
async function fetchChartJson(url) {
    if (chartCache.has(url)) return chartCache.get(url);
    const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
    if (!res.ok) throw new Error('HTTP ' + res.status);
    const data = await res.json();
    chartCache.set(url, data);
    return data;
}

async function loadChart() {
    const myReq = ++chartReq;
    try {
        if (currentView === 'monthly') {
            const year = document.getElementById('chartYear').value;
            const data = await fetchChartJson(`{{ route('admin.historical-stats.monthly') }}?year=${year}`);
            if (myReq !== chartReq) return;
            renderMultiLineChart(data.months, 'month_label');
            updateSummaryCards(data.months, `${year}`);
        } else {
            const from = document.getElementById('chartFromYear').value;
            const to   = document.getElementById('chartToYear').value;
            const data = await fetchChartJson(`{{ route('admin.historical-stats.yearly') }}?from=${from}&to=${to}`);
            if (myReq !== chartReq) return;
            // Reuses the same multi-line renderer as Monthly — a year has
            // no single "source" the way a month does (it can span both
            // live and manually-entered months within it), so labelKey
            // switches to 'year' and the source tooltip footer is simply
            // omitted for this view.
            renderMultiLineChart(data.years, 'year');
            updateSummaryCards(data.years, `${from}–${to}`);
        }
    } catch (err) {
        console.error('Historical chart load error:', err);
    }
}

// ── Multi-line "spaghetti" chart — every series at once ──
// Total Visitors, Male, Female, and all 4 origins, overlaid on the same
// 12-month axis so trends across every tracked dimension are visible
// together rather than needing to flip between separate charts.
function renderMultiLineChart(rows, labelKey) {
    const labels = rows.map(r => String(r[labelKey]));
    const series = [
        { key: 'total_visitors',         label: 'Total Visitors',   color: '#18181b', width: 3 },
        { key: 'male_count',             label: 'Male',              color: '#2563eb', width: 2 },
        { key: 'female_count',           label: 'Female',            color: '#b91c1c', width: 2 },
        { key: 'opol_count',             label: 'Opol',              color: '#16a34a', width: 1.5 },
        { key: 'misamis_oriental_count', label: 'Misamis Oriental',  color: '#d97706', width: 1.5 },
        { key: 'other_province_count',   label: 'Other Province',    color: '#7c3aed', width: 1.5 },
        { key: 'foreign_count',          label: 'Foreign',           color: '#0891b2', width: 1.5 },
    ];

    const datasets = series.map(s => ({
        label: s.label,
        data: rows.map(r => r[s.key]),
        borderColor: s.color,
        backgroundColor: s.color,
        borderWidth: s.width,
        pointRadius: 2.5,
        pointHoverRadius: 5,
        tension: 0.35,
        fill: false,
    }));

    // Only the Monthly view has a per-point 'source' (a single month is
    // either live or manual). A year spans 12 months and could be a mix
    // of both, so there's no single source to show — the tooltip footer
    // is simply omitted for the Yearly view instead of showing something
    // potentially misleading.
    const sources = rows.map(r => r.source);
    const hasSource = labelKey === 'month_label';

    if (hsChart) hsChart.destroy();

    hsChart = new Chart(document.getElementById('hsChart'), {
        type: 'line',
        data: { labels, datasets },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: {
                    // FIX: Chart.js's built-in legend IS clickable by
                    // default (toggles that series' visibility), but it
                    // renders as plain canvas text — nothing about it
                    // visually signals that. Disabled here in favor of a
                    // real HTML legend built below (renderCustomLegend),
                    // styled as obviously-clickable pill buttons matching
                    // the same treatment already used for the Monthly/
                    // Yearly toggle.
                    display: false,
                },
                tooltip: {
                    callbacks: hasSource ? {
                        // One extra line at the end of each tooltip showing
                        // whether this specific month is live system data
                        // or a manually-entered value — replaces the old
                        // static color-coded legend, which no longer
                        // applied once colors started representing each
                        // data series instead of the source.
                        footer: (items) => {
                            const idx = items[0]?.dataIndex;
                            const src = sources[idx];
                            return src === 'manual' ? '✎ Manually entered' : '● Live system data';
                        },
                    } : {},
                },
            },
            scales: {
                y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,.04)' }, ticks: { font: { size: 10 }, color: '#a1a1aa' } },
                x: { grid: { display: false }, ticks: { font: { size: 10 }, color: '#a1a1aa' } },
            },
        },
    });

    renderCustomLegend(series);
}

// ── Custom HTML legend — obviously clickable pill buttons ──
// Each pill toggles its matching Chart.js dataset's visibility on click,
// and its own visual state (dimmed + strikethrough) updates to match —
// same underlying "click to filter" behavior Chart.js's built-in legend
// already had, just now with a visual design that actually looks
// interactive instead of plain canvas text.
function renderCustomLegend(series) {
    const container = document.getElementById('hsLegend');
    container.innerHTML = series.map((s, i) => `
        <button type="button" class="hs-legend-pill" data-index="${i}" onclick="toggleLegendSeries(${i})">
            <span class="hs-legend-dot" style="background:${s.color}"></span>
            ${s.label}
        </button>
    `).join('');
}

function toggleLegendSeries(index) {
    if (!hsChart) return;
    const isVisible = hsChart.isDatasetVisible(index);
    hsChart.setDatasetVisibility(index, !isVisible);
    hsChart.update();

    const pill = document.querySelector(`.hs-legend-pill[data-index="${index}"]`);
    if (pill) pill.classList.toggle('hidden', isVisible);
}

// ── Hybrid summary cards — sums each series across the 12 months ──
function updateSummaryCards(months, yearLabel) {
    const sum = (key) => months.reduce((acc, m) => acc + (m[key] || 0), 0);
    document.getElementById('sumTotal').textContent      = sum('total_visitors').toLocaleString();
    document.getElementById('sumYearLabel').textContent  = yearLabel;
    document.getElementById('sumMale').textContent       = sum('male_count').toLocaleString();
    document.getElementById('sumFemale').textContent     = sum('female_count').toLocaleString();
    document.getElementById('sumOpol').textContent        = sum('opol_count').toLocaleString();
    document.getElementById('sumMisOr').textContent       = sum('misamis_oriental_count').toLocaleString();
    document.getElementById('sumOtherProv').textContent  = sum('other_province_count').toLocaleString();
    document.getElementById('sumForeign').textContent    = sum('foreign_count').toLocaleString();
}

// ── Add/Edit Modal ─────────────────────────────────────────
function recalcTotal() {
    const m = parseInt(document.getElementById('fMale').value) || 0;
    const f = parseInt(document.getElementById('fFemale').value) || 0;
    document.getElementById('fTotalDisplay').textContent = (m + f).toLocaleString();
    checkOriginWarning();
}

function checkOriginWarning() {
    const total = (parseInt(document.getElementById('fMale').value) || 0) + (parseInt(document.getElementById('fFemale').value) || 0);
    const originSum = ['fOpol','fMisOr','fOtherProv','fForeign']
        .reduce((sum, id) => sum + (parseInt(document.getElementById(id).value) || 0), 0);
    const warn = document.getElementById('originWarn');
    // Soft warning only — never blocks saving. Incomplete historical data
    // (e.g. you have the gender split but not the origin breakdown for
    // an old month) is still valid to save.
    warn.classList.toggle('show', total > 0 && originSum > 0 && total !== originSum);
}

// ── Table filters — Month / Year ──
// Filters client-side using the data-entry JSON already attached to each
// row (rendered server-side on page load) — no extra backend call
// needed, since the full entry list is already present in the DOM.
function applyTableFilters() {
    const monthFilter = document.getElementById('filterMonth').value;
    const yearFilter  = document.getElementById('filterYear').value;
    const rows = document.querySelectorAll('#entriesTableBody tr[data-id]');
    let visibleCount = 0;

    rows.forEach(row => {
        const matchesMonth = !monthFilter || row.dataset.month === monthFilter;
        const matchesYear  = !yearFilter  || row.dataset.year  === yearFilter;
        const matches = matchesMonth && matchesYear;
        row.style.display = matches ? '' : 'none';
        if (matches) visibleCount++;
    });

    document.getElementById('filterResetBtn').style.display =
        (monthFilter || yearFilter) ? 'inline-flex' : 'none';

    // Show/hide a "no matches" message distinct from the genuinely-empty
    // table state (which only renders when there are zero entries at all).
    let noMatchRow = document.getElementById('noMatchRow');
    if (visibleCount === 0 && rows.length > 0) {
        if (!noMatchRow) {
            noMatchRow = document.createElement('tr');
            noMatchRow.id = 'noMatchRow';
            noMatchRow.className = 'hs-no-match-row';
            noMatchRow.innerHTML = `<td colspan="11"><i class="bi bi-funnel" style="font-size:1.3rem;display:block;margin-bottom:6px;opacity:.5;"></i>No entries match these filters.</td>`;
            document.getElementById('entriesTableBody').appendChild(noMatchRow);
        }
        noMatchRow.style.display = '';
    } else if (noMatchRow) {
        noMatchRow.style.display = 'none';
    }
}

function resetTableFilters() {
    document.getElementById('filterMonth').value = '';
    document.getElementById('filterYear').value  = '';
    applyTableFilters();
}

function togglePasswordVisibility() {
    const input = document.getElementById('fPassword');
    const icon  = document.getElementById('pwToggleIcon');
    const isHidden = input.type === 'password';
    input.type = isHidden ? 'text' : 'password';
    icon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';
}

// Tracks whether a "new entry" (not editing an existing one) is
// currently mid-typing, so an accidental close (misclick on the
// backdrop, Cancel, X) doesn't wipe out unsaved data the next time the
// modal reopens. Only actually resets to blank on a genuinely fresh
// "Add" (no in-progress session yet) or after a successful save (page
// reload naturally clears this back to false).
let hasUnsavedNewEntry = false;

function openEntryModal(entry) {
    document.getElementById('modalError').classList.remove('show');
    // Password is never preserved across a close, regardless of which
    // case below applies — always re-enter it fresh, for security.
    // Also reset visibility back to hidden, in case it was revealed via
    // the eye toggle in a previous session before this reopen.
    const pwField = document.getElementById('fPassword');
    pwField.value = '';
    pwField.type = 'password';
    document.getElementById('pwToggleIcon').className = 'bi bi-eye';

    if (entry) {
        // Editing a SPECIFIC existing entry — always pre-fill fresh from
        // its actual saved data. Switching to edit a different entry is
        // a deliberate, distinct action, so any in-progress "new entry"
        // typing is intentionally abandoned here.
        hasUnsavedNewEntry = false;
        document.getElementById('modalTitle').textContent = `Edit ${entry.month_label} ${entry.year}`;
        document.getElementById('fMonth').value    = entry.month;
        document.getElementById('fYear').value     = entry.year;
        document.getElementById('fMale').value     = entry.male_count;
        document.getElementById('fFemale').value   = entry.female_count;
        document.getElementById('fOpol').value     = entry.opol_count;
        document.getElementById('fMisOr').value    = entry.misamis_oriental_count;
        document.getElementById('fOtherProv').value= entry.other_province_count;
        document.getElementById('fForeign').value  = entry.foreign_count;
    } else if (!hasUnsavedNewEntry) {
        // Genuinely starting fresh — no in-progress "new entry" data
        // exists yet, so it's safe to reset to blank defaults.
        hasUnsavedNewEntry = true;
        document.getElementById('modalTitle').textContent = 'Add Historical Entry';
        document.getElementById('fMonth').value = new Date().getMonth() + 1;
        document.getElementById('fYear').value  = new Date().getFullYear();
        ['fMale','fFemale','fOpol','fMisOr','fOtherProv','fForeign'].forEach(id => document.getElementById(id).value = 0);
    }
    // else: re-opening after an accidental close mid-typing a new entry —
    // deliberately leave every field exactly as it was, don't touch it.

    recalcTotal();
    document.getElementById('entryModalBd').classList.add('open');
}

function closeEntryModal() {
    document.getElementById('entryModalBd').classList.remove('open');
}

async function saveEntry() {
    const errorBox  = document.getElementById('modalError');
    const errorText = document.getElementById('modalErrorText');
    const saveBtn   = document.getElementById('saveBtn');
    errorBox.classList.remove('show');

    const password = document.getElementById('fPassword').value;
    if (!password) {
        errorText.textContent = 'Please enter your password to confirm this change.';
        errorBox.classList.add('show');
        errorBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        return;
    }

    const payload = {
        year:                    document.getElementById('fYear').value,
        month:                   document.getElementById('fMonth').value,
        male_count:              document.getElementById('fMale').value || 0,
        female_count:            document.getElementById('fFemale').value || 0,
        opol_count:              document.getElementById('fOpol').value || 0,
        misamis_oriental_count:  document.getElementById('fMisOr').value || 0,
        other_province_count:   document.getElementById('fOtherProv').value || 0,
        foreign_count:           document.getElementById('fForeign').value || 0,
        password,
    };

    saveBtn.disabled = true;
    saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

    try {
        const res = await fetch(`{{ route('admin.historical-stats.store') }}`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
            body: JSON.stringify(payload),
        });
        const data = await res.json();

        if (!res.ok) {
            errorText.textContent = data.message ?? 'Something went wrong. Please try again.';
            errorBox.classList.add('show');
            errorBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            return;
        }

        closeEntryModal();
        showToast('Saved successfully — reloading...');
        setTimeout(() => window.location.reload(), 700);

    } catch (err) {
        errorText.textContent = 'Network error — please check your connection and try again.';
        errorBox.classList.add('show');
        errorBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    } finally {
        saveBtn.disabled = false;
        saveBtn.innerHTML = '<i class="bi bi-check-lg me-1"></i> Save Entry';
    }
}

function showToast(msg) {
    const toast = document.getElementById('hsToast');
    document.getElementById('hsToastText').textContent = msg;
    toast.classList.add('show');
    setTimeout(() => toast.classList.remove('show'), 2500);
}

document.getElementById('entryModalBd').addEventListener('click', (e) => {
    if (e.target.id === 'entryModalBd') closeEntryModal();
});

// Chart.js is loaded with `defer`, so start once the document (and the
// deferred script) are ready.
document.addEventListener('DOMContentLoaded', () => switchChartView('monthly'));
</script>
@endsection