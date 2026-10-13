@extends('layouts.app')
@section('title', 'Reports')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">

        {{-- Feedback toast — confirms Save/Download actions instantly,
             since a file download response doesn't reload the page and
             previously left the modal open with zero visible feedback. --}}
        <div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index:1080;">
            <div id="actionToast" class="toast align-items-center text-white border-0" role="alert">
                <div class="d-flex">
                    <div class="toast-body" id="actionToastBody"></div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-3 no-print">
            <div>
                <h2 class="fw-bold mb-1"> Reports</h2>
                <p class="text-muted mb-0 small">Generate, preview, and export official reports</p>
            </div>
            <a href="{{ route('admin.reports.saved') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-folder2-open me-1"></i> Saved Reports
            </a>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show no-print py-2">
                <i class="bi bi-check-circle me-1"></i>{{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show no-print py-2">
                {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        {{-- ── Compact summary strip ── --}}
        <div class="d-flex flex-wrap gap-2 mb-3 no-print">
            <div class="report-mini-stat">
                <i class="bi bi-people text-primary"></i>
                <div><strong>{{ number_format($summary['total_visitors']) }}</strong><span>Visitors</span></div>
            </div>
            <div class="report-mini-stat">
                <i class="bi bi-geo-alt text-success"></i>
                <div><strong>{{ number_format($summary['total_spots']) }}</strong><span>Attractions</span></div>
            </div>
            <div class="report-mini-stat">
                <i class="bi bi-compass text-warning"></i>
                <div><strong>{{ number_format($summary['total_guides']) }}</strong><span>Guides</span></div>
            </div>
            <div class="report-mini-stat">
                <i class="bi bi-calendar-check text-info"></i>
                <div><strong>{{ number_format($summary['total_bookings']) }}</strong><span>Bookings</span></div>
            </div>
        </div>

        {{-- ══════════════════ REPORT BUILDER ══════════════════ --}}
        <div class="card border-0 shadow-sm mb-4 no-print report-builder">
            <div class="card-body p-3">
                <form method="GET" action="{{ route('admin.reports.index') }}" id="builderForm">

                    <div class="row g-3">

                        {{-- ── Report type picker (multi-select chips) ── --}}
                        <div class="col-12">
                            <label class="form-label fw-semibold small text-uppercase text-muted mb-2">Report Types</label>
                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                <button type="button" id="selectAllBtn" class="type-chip type-chip-all">
                                    <i class="bi bi-check2-all me-1"></i> All
                                </button>

                                @foreach($typeMeta as $key => $m)
                                    <label class="type-chip" style="--chip-color: {{ $m['color'] }};" data-type-chip>
                                        <input type="checkbox" name="types[]" value="{{ $key }}" class="type-chip-input"
                                               {{ in_array($key, $types) ? 'checked' : '' }}>
                                        <i class="bi {{ $m['icon'] }} me-1"></i> {{ $m['label'] }}
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        {{-- ── Period picker ── --}}
                        @php
                            $periodMode = $year == 0 ? 'allTime' : ($month == 0 ? 'wholeYear' : 'specific');
                        @endphp
                        <div class="col-12">
                            <label class="form-label fw-semibold small text-uppercase text-muted mb-2">Period</label>
                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                <div class="period-mode-group" role="group">
                                    <button type="button" class="period-mode-btn {{ $periodMode === 'specific' ? 'active' : '' }}" data-mode="specific">This Month</button>
                                    <button type="button" class="period-mode-btn {{ $periodMode === 'wholeYear' ? 'active' : '' }}" data-mode="wholeYear">Whole Year</button>
                                    <button type="button" class="period-mode-btn {{ $periodMode === 'allTime' ? 'active' : '' }}" data-mode="allTime">All Time</button>
                                </div>

                                <select name="month" id="monthSelect" class="form-select form-select-sm" style="width:auto;">
                                    {{-- Hidden option used only when "Whole Year"/"All Time" mode is
                                         active — JS sets the select's value to this so it still
                                         submits correctly (a genuinely disabled field wouldn't be
                                         included in the form data at all). --}}
                                    <option value="0" style="display:none;">Whole Year</option>
                                    @for($m = 1; $m <= 12; $m++)
                                        <option value="{{ $m }}" {{ $m == $month ? 'selected' : '' }}>{{ \Carbon\Carbon::create(null, $m)->format('F') }}</option>
                                    @endfor
                                </select>
                                <select name="year" id="yearSelect" class="form-select form-select-sm" style="width:auto;">
                                    {{-- Hidden option used only when "All Time" mode is active. --}}
                                    <option value="0" style="display:none;">All Time</option>
                                    @for($y = now()->year; $y >= now()->year - 5; $y--)
                                        <option value="{{ $y }}" {{ $y == $year ? 'selected' : '' }}>{{ $y }}</option>
                                    @endfor
                                </select>
                            </div>
                        </div>

                        {{-- ── Barangay filter — defaults to All Barangays ── --}}
                        <div class="col-12">
                            <label class="form-label fw-semibold small text-uppercase text-muted mb-2">Barangay</label>
                            <select name="barangay" id="barangaySelect" class="form-select form-select-sm" style="width:auto;">
                                <option value="0" {{ $barangayId == 0 ? 'selected' : '' }}>All Barangays</option>
                                @foreach($barangays as $b)
                                    <option value="{{ $b->id }}" {{ $barangayId == $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        {{-- ── Actions ── --}}
                        <div class="col-12 d-flex gap-2 pt-1">
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="printAll()">
                                <i class="bi bi-printer me-1"></i> Print
                            </button>
                            <button type="button" class="btn btn-outline-success btn-sm" onclick="openCombinedExport()">
                                <i class="bi bi-download me-1"></i> Export/Save
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        {{-- ══════════════════ RESULTS ══════════════════ --}}
        <div id="reportContent">
            @include('admin.reports.partials._report-content')
        </div>
    </div>
</div>

{{-- ── Export Modal ── --}}
<div class="modal fade" id="saveModal" tabindex="-1">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title fw-bold">Export/Save Report</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            {{-- Summary — what you're actually about to generate, at a
                 glance, before committing to it. --}}
            <div class="export-summary-box mb-3">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <i id="exportSummaryIcon" class="bi" style="font-size:1.1rem;"></i>
                    <strong id="exportSummaryType"></strong>
                </div>
                <div class="text-muted small" id="exportSummaryPeriod"></div>
            </div>
            <div class="mb-3"><label class="form-label fw-semibold">Report Name</label><input type="text" id="reportName" class="form-control"></div>
            <div class="mb-3"><label class="form-label fw-semibold">Format</label><div class="d-flex gap-3"><div class="form-check"><input class="form-check-input" type="radio" name="format" id="fmtPdf" value="pdf" checked><label class="form-check-label" for="fmtPdf">PDF</label></div><div class="form-check"><input class="form-check-input" type="radio" name="format" id="fmtExcel" value="excel"><label class="form-check-label" for="fmtExcel">Excel</label></div></div></div>
            <div class="mb-1">
                <label class="form-label fw-semibold">Actions</label>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="optSave" checked>
                    <label class="form-check-label" for="optSave">Save to Saved Reports</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="optDownload" checked>
                    <label class="form-check-label" for="optDownload">Print / Download file</label>
                </div>
            </div>
            <small id="exportOptWarning" class="text-danger" style="display:none;">Pick at least one option.</small>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary me-auto" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-primary" id="exportConfirmBtn" onclick="confirmExport()"><i class="bi bi-check-lg me-1"></i> Confirm</button>
        </div>
    </div></div>
</div>


{{-- ── Preview Modal — shows the actual generated file before you commit
     to saving/downloading it, instead of exporting blind. Only PDF can be
     shown inline (browsers can't preview Excel); Excel skips straight to
     the real action since there's nothing to preview. ── --}}
<div class="modal fade" id="reportPreviewModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable" style="height: 90vh;">
        <div class="modal-content" style="height: 100%;">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold mb-0">Preview — <span id="previewModalTitle"></span></h6>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0 d-flex align-items-center justify-content-center" style="flex: 1; overflow: hidden; background:#f5f5f5;">
                <div id="previewModalLoading" class="text-center text-muted">
                    <div class="spinner-border text-primary mb-2" role="status"></div>
                    <p class="mb-0">Generating preview…</p>
                </div>
                <iframe id="previewModalFrame" src="" style="width:100%; height:100%; border:none; display:none;"></iframe>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary me-auto" onclick="backToExportModal()">
                    <i class="bi bi-arrow-left me-1"></i> Back
                </button>
                <button type="button" class="btn btn-primary" id="previewConfirmBtn">
                    <i class="bi bi-check-lg me-1"></i> Looks good, continue
                </button>
            </div>
        </div>
    </div>
</div>

@push('styles')
<style>
    /* ── Export modal summary box ── */
    .export-summary-box {
        background: #f8f9fa; border: 1px solid #eef0f2; border-radius: 10px;
        padding: 10px 14px;
    }

    /* ── Mini summary strip ── */
    .report-mini-stat {
        display: flex; align-items: center; gap: 10px;
        background: #fff; border: 1px solid #eef0f2; border-radius: 10px;
        padding: 8px 14px; box-shadow: 0 1px 2px rgba(0,0,0,0.03);
    }
    .report-mini-stat i { font-size: 1.1rem; }
    .report-mini-stat strong { display: block; font-size: 1rem; line-height: 1.1; }
    .report-mini-stat span { display: block; font-size: 0.68rem; color: #8a8f98; text-transform: uppercase; letter-spacing: .03em; }

    /* ── Report builder card ── */
    .report-builder { border-radius: 14px; }

    /* ── Type chips (multi-select) ── */
    .type-chip {
        display: inline-flex; align-items: center; gap: 4px;
        border: 1.5px solid #e2e5e9; border-radius: 999px;
        padding: 6px 14px; font-size: 0.82rem; font-weight: 600; color: #5b6069;
        cursor: pointer; user-select: none; background: #fff;
        transition: all .12s ease;
    }
    .type-chip input[type="checkbox"] { display: none; }
    .type-chip:hover { border-color: #c7ccd3; }
    .type-chip.chip-selected {
        background: var(--chip-color, #0d6efd);
        border-color: var(--chip-color, #0d6efd);
        color: #fff;
    }
    .type-chip-all {
        border: 1.5px dashed #c7ccd3; background: #f8f9fa; color: #495057;
    }
    .type-chip-all.active-all { background: #212529; border-color: #212529; color: #fff; }
    .type-chip.chip-disabled {
        opacity: 0.4; cursor: not-allowed; pointer-events: none;
        background: #f1f2f4; border-color: #e2e5e9; color: #9aa0a8;
    }

    /* ── Period mode segmented control ── */
    .period-mode-group {
        display: inline-flex; border: 1.5px solid #e2e5e9; border-radius: 999px;
        padding: 3px; background: #f8f9fa; gap: 2px;
    }
    .period-mode-btn {
        border: none; background: transparent; color: #5b6069;
        font-size: 0.82rem; font-weight: 600; padding: 5px 14px; border-radius: 999px;
        cursor: pointer; transition: all .12s ease;
    }
    .period-mode-btn:hover { color: #212529; }
    .period-mode-btn.active { background: #212529; color: #fff; }

    /* ── Mini stat blocks inside each report section ── */
    .mini-stat { background: #f8f9fa; border-radius: 10px; padding: 10px; text-align: center; }
    .mini-stat .num { font-size: 1.35rem; font-weight: 800; }
    .mini-stat .lbl { font-size: 0.68rem; color: #8a8f98; text-transform: uppercase; letter-spacing: .02em; margin-top: 2px; }

    .report-section .table { font-size: 0.85rem; }

    @media print {
        .no-print, .sidebar, nav { display: none !important; }
        .main-content { margin: 0 !important; padding: 0 !important; }
        .print-only { display: block !important; }
        .card { box-shadow: none !important; border: 1px solid #ddd !important; }
    }
</style>
@endpush

@push('scripts')
<script>
// ═══════════════════════════════════════════════════════════════
// Toast feedback helper
// ═══════════════════════════════════════════════════════════════
function showToast(message, type = 'success') {
    const toastEl = document.getElementById('actionToast');
    const bodyEl  = document.getElementById('actionToastBody');
    toastEl.classList.remove('bg-success', 'bg-danger');
    toastEl.classList.add(type === 'success' ? 'bg-success' : 'bg-danger');
    bodyEl.innerHTML = message;
    bootstrap.Toast.getOrCreateInstance(toastEl).show();
}

// Prints whatever is currently displayed/filtered on the page — all
// currently-shown report sections together, in one print job.
function printAll() {
    window.print();
}

// ═══════════════════════════════════════════════════════════════
// Live filtering — mirrors the dashboard's instant-update behavior.
// Any change to the type chips or the Month/Year dropdowns immediately
// re-fetches and swaps in the results section — no full page reload, no
// separate "Generate" click needed (that standalone button has been
// removed entirely, since it was redundant once filtering became live).
// ═══════════════════════════════════════════════════════════════
const reportContentEl = document.getElementById('reportContent');
const builderForm      = document.getElementById('builderForm');
let fetchAbortController = null;

// Rapid chip/filter changes are coalesced into ONE request (180 ms after
// the last change) instead of firing one per click.
let refreshTimer = null;
function refreshReportContent() {
    clearTimeout(refreshTimer);
    reportContentEl.style.opacity = '0.5';
    refreshTimer = setTimeout(runRefreshReportContent, 180);
}

async function runRefreshReportContent() {
    // Cancel any still-in-flight previous request — if someone rapidly
    // toggles several chips, only the LATEST request's response should
    // ever actually get applied to the page.
    if (fetchAbortController) fetchAbortController.abort();
    fetchAbortController = new AbortController();
    const ctrl = fetchAbortController;

    reportContentEl.style.opacity = '0.5';
    reportContentEl.style.pointerEvents = 'none';

    const params = new URLSearchParams(new FormData(builderForm));
    const url = builderForm.action + '?' + params.toString();

    try {
        const res  = await fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            signal: ctrl.signal,
        });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const html = await res.text();
        reportContentEl.innerHTML = html;
        // Keep the address bar in sync so refreshing/bookmarking the
        // page preserves whatever filters are currently applied.
        history.replaceState(null, '', url.replace('X-Requested-With=', ''));
    } catch (err) {
        if (err.name !== 'AbortError') {
            showToast('Could not refresh the report — please try again.', 'error');
        }
    } finally {
        // An aborted (superseded) request must not un-dim the page
        // while its replacement is still loading.
        if (ctrl === fetchAbortController) {
            reportContentEl.style.opacity = '1';
            reportContentEl.style.pointerEvents = '';
        }
    }
}

builderForm.addEventListener('submit', (e) => {
    e.preventDefault();
    refreshReportContent();
});

// ── "All" chip toggles every individual type chip ──
const allBtn = document.getElementById('selectAllBtn');
const chipInputs = document.querySelectorAll('.type-chip-input');

// Explicitly toggles the visual "selected" look via a real class, instead
// of relying on the CSS :has() selector — :has() isn't reliably supported
// everywhere, which was silently leaving chips looking unselected (or
// stuck) regardless of their actual checked state.
function syncChipVisual(checkbox) {
    const chipLabel = checkbox.closest('.type-chip');
    chipLabel.classList.toggle('chip-selected', checkbox.checked);
}

function syncAllBtnState() {
    const enabledChips = Array.from(chipInputs).filter(cb => !cb.disabled);
    const allChecked = enabledChips.length > 0 && enabledChips.every(cb => cb.checked);
    allBtn.classList.toggle('active-all', allChecked);
}
allBtn.addEventListener('click', () => {
    const enabledChips = Array.from(chipInputs).filter(cb => !cb.disabled);
    const shouldCheck = !enabledChips.every(cb => cb.checked);
    enabledChips.forEach(cb => { cb.checked = shouldCheck; syncChipVisual(cb); });
    syncAllBtnState();
    refreshReportContent();
});
chipInputs.forEach(cb => {
    syncChipVisual(cb); // set correct initial visual state on page load
    cb.addEventListener('change', () => {
        syncChipVisual(cb);
        syncAllBtnState();
        refreshReportContent();
    });
});
syncAllBtnState();

// ── Exact Month/Year dropdowns — also apply live on change ──
document.getElementById('monthSelect').addEventListener('change', refreshReportContent);
document.getElementById('yearSelect').addEventListener('change', refreshReportContent);

// ── Period mode segmented control ──
// Clicking a mode button shows/hides only the selects relevant to that
// mode (rather than leaving both visible-but-grayed-out), and sets the
// hidden values correctly so the right thing gets submitted:
//   - Specific Month: both Month and Year selects shown, normal values.
//   - Whole Year: Month select hidden (value forced to 0), Year shown.
//   - All Time: both hidden (Month forced to 0, Year forced to 0).
const periodModeButtons = document.querySelectorAll('.period-mode-btn');
const monthSelectEl = document.getElementById('monthSelect');
const yearSelectEl  = document.getElementById('yearSelect');
let lastSpecificMonth = (monthSelectEl.value !== '0') ? monthSelectEl.value : '{{ now()->month }}';
let lastSpecificYear  = (yearSelectEl.value !== '0') ? yearSelectEl.value : '{{ now()->year }}';

function applyPeriodMode(mode) {
    periodModeButtons.forEach(btn => btn.classList.toggle('active', btn.dataset.mode === mode));

    if (mode === 'specific') {
        monthSelectEl.value = lastSpecificMonth;
        yearSelectEl.value  = lastSpecificYear;
        monthSelectEl.style.display = '';
        yearSelectEl.style.display  = '';
    } else if (mode === 'wholeYear') {
        if (yearSelectEl.value !== '0') lastSpecificYear = yearSelectEl.value;
        monthSelectEl.value = '0';
        yearSelectEl.value  = lastSpecificYear;
        monthSelectEl.style.display = 'none';
        yearSelectEl.style.display  = '';
    } else if (mode === 'allTime') {
        monthSelectEl.value = '0';
        yearSelectEl.value  = '0';
        monthSelectEl.style.display = 'none';
        yearSelectEl.style.display  = 'none';
    }
}

periodModeButtons.forEach(btn => {
    btn.addEventListener('click', () => {
        if (btn.dataset.mode === 'specific') {
            // Restore whatever specific month/year was last picked,
            // rather than always resetting to the current month/year.
            if (monthSelectEl.value !== '0') lastSpecificMonth = monthSelectEl.value;
            if (yearSelectEl.value !== '0')  lastSpecificYear  = yearSelectEl.value;
        }
        applyPeriodMode(btn.dataset.mode);
        refreshReportContent();
    });
});

// Keep the "last specific" values in sync whenever the user manually
// changes Month/Year while in Specific mode, so switching to Whole
// Year/All Time and back doesn't lose their selection.
monthSelectEl.addEventListener('change', () => { if (monthSelectEl.value !== '0') lastSpecificMonth = monthSelectEl.value; });
yearSelectEl.addEventListener('change', () => { if (yearSelectEl.value !== '0') lastSpecificYear = yearSelectEl.value; });

applyPeriodMode('{{ $periodMode }}'); // correct initial state on page load

// ── Barangay filter — also applies live, same as month/year ──
const barangaySelectEl2 = document.getElementById('barangaySelect');

// Bookings/Salary can't be meaningfully filtered by barangay (a
// booking's package can span multiple barangays, and custom/service-only
// bookings have no location at all) — so whenever a specific barangay is
// selected, gray those two chips out and uncheck them if they were
// checked, rather than silently showing unfiltered data next to
// correctly-filtered types.
function applyBarangayRestriction() {
    const isFiltered = barangaySelectEl2.value != '0';
    ['bookings', 'salary'].forEach(type => {
        const input = document.querySelector('.type-chip-input[value="' + type + '"]');
        if (!input) return;
        const label = input.closest('.type-chip');
        if (isFiltered) {
            if (input.checked) { input.checked = false; syncChipVisual(input); }
            input.disabled = true;
            label.classList.add('chip-disabled');
        } else {
            input.disabled = false;
            label.classList.remove('chip-disabled');
        }
    });
    syncAllBtnState();
}
barangaySelectEl2.addEventListener('change', () => {
    applyBarangayRestriction();
    refreshReportContent();
});
applyBarangayRestriction(); // correct initial state on page load

// ═══════════════════════════════════════════════════════════════
// Export modal — combined export (whatever's currently displayed)
// ═══════════════════════════════════════════════════════════════
const typeLabels = { visitors: 'Visitors', spots: 'Attractions', demographics: 'Demographics', bookings: 'Bookings', salary: 'Salary/Earnings' };
const typeIcons  = { visitors: 'bi-people', spots: 'bi-geo-alt', demographics: 'bi-bar-chart', bookings: 'bi-calendar-check', salary: 'bi-cash-stack' };
const monthNames = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const combinedExportUrl = '{{ route("admin.reports.export-combined") }}';

// Human-readable period label for the export modal — handles "Whole
// Year" (month=0) and "All Time" (year=0) correctly, including both
// together, instead of showing a blank month/year.
function periodLabel(monthVal, yearVal) {
    if (yearVal == 0) return 'All Time';
    return (monthVal == 0 ? 'Whole Year' : monthNames[monthVal]) + ' ' + yearVal;
}

// Reads whichever type chips are currently checked (matching what's
// displayed on screen). If nothing is checked, falls back to all 5
// supported types, mirroring the same "nothing selected = show/export
// everything" behavior the page already uses for display.
function getCurrentExportTypes() {
    const checked = Array.from(document.querySelectorAll('.type-chip-input:checked'))
        .map(cb => cb.value);
    return checked.length > 0 ? checked : Object.keys(typeLabels);
}

function openCombinedExport() {
    const types = getCurrentExportTypes();
    const monthVal = document.getElementById('monthSelect').value;
    const yearVal  = document.getElementById('yearSelect').value;
    const period = periodLabel(monthVal, yearVal);
    const barangaySelectEl = document.getElementById('barangaySelect');
    const barangayName = barangaySelectEl.value != '0' ? barangaySelectEl.options[barangaySelectEl.selectedIndex].text : null;

    const labelList = types.map(t => typeLabels[t] ?? t).join(', ');
    const defaultName = (types.length === 1 ? typeLabels[types[0]] : 'Combined') + ' Report ' + period;
    document.getElementById('reportName').value = defaultName;

    // Summary box — single icon if only one type, a generic "combined"
    // icon otherwise, with the full list of included types spelled out,
    // plus the selected barangay if one is filtered.
    document.getElementById('exportSummaryIcon').className = 'bi ' + (types.length === 1 ? (typeIcons[types[0]] ?? 'bi-file-earmark') : 'bi-collection');
    document.getElementById('exportSummaryType').textContent = (types.length === 1 ? typeLabels[types[0]] : 'Combined') + ' Report';
    document.getElementById('exportSummaryPeriod').textContent = period + (barangayName ? ' — ' + barangayName : '') + ' — ' + labelList;

    bootstrap.Modal.getOrCreateInstance(document.getElementById('saveModal')).show();
}

function deriveMode(saveChecked, downloadChecked) {
    if (saveChecked && downloadChecked) return 'both';
    if (saveChecked) return 'save';
    if (downloadChecked) return 'download';
    return null;
}

let originModalId = null; // tracks which modal to return to via "Back"

async function confirmExport() {
    const saveChecked     = document.getElementById('optSave').checked;
    const downloadChecked = document.getElementById('optDownload').checked;
    const mode = deriveMode(saveChecked, downloadChecked);

    if (!mode) {
        document.getElementById('exportOptWarning').style.display = 'block';
        return;
    }

    const name   = document.getElementById('reportName').value;
    const format = document.querySelector('input[name="format"]:checked').value;
    const monthVal = document.getElementById('monthSelect').value;
    const yearVal   = document.getElementById('yearSelect').value;
    const barangayVal = document.getElementById('barangaySelect').value;
    const types = getCurrentExportTypes();
    const typesParam = types.map(t => 'types[]=' + encodeURIComponent(t)).join('&');
    const baseParams = typesParam + '&name=' + encodeURIComponent(name) + '&format=' + format + '&month=' + monthVal + '&year=' + yearVal + '&barangay=' + barangayVal;
    const realUrl = combinedExportUrl + '?' + baseParams + '&mode=' + mode;
    const previewUrl = combinedExportUrl + '?' + baseParams + '&mode=preview';

    showPreview(previewUrl, realUrl, mode, name, 'saveModal');
}

document.getElementById('optSave').addEventListener('change', () => document.getElementById('exportOptWarning').style.display = 'none');
document.getElementById('optDownload').addEventListener('change', () => document.getElementById('exportOptWarning').style.display = 'none');

// ── Preview step — shows what's about to be generated before committing
// to the real action, for BOTH formats: PDF shows the actual rendered PDF
// inline; Excel shows the same underlying rows/headings as a simple HTML
// table instead (browsers can't render a real .xlsx file inline, so the
// backend returns an HTML preview of the exact same data for that case).
function showPreview(previewUrl, realUrl, mode, title, fromModalId) {
    originModalId = fromModalId;

    const fromModal = bootstrap.Modal.getInstance(document.getElementById(fromModalId));
    if (fromModal) fromModal.hide();

    document.getElementById('previewModalTitle').textContent = title;
    const frame   = document.getElementById('previewModalFrame');
    const loading = document.getElementById('previewModalLoading');
    frame.style.display = 'none';
    loading.style.display = 'block';
    frame.src = previewUrl;
    frame.onload = () => {
        loading.style.display = 'none';
        frame.style.display = 'block';
    };

    document.getElementById('previewConfirmBtn').onclick = async () => {
        await runExport(realUrl, mode, 'reportPreviewModal');
    };

    bootstrap.Modal.getOrCreateInstance(document.getElementById('reportPreviewModal')).show();
}

function backToExportModal() {
    bootstrap.Modal.getInstance(document.getElementById('reportPreviewModal'))?.hide();
    if (originModalId) {
        bootstrap.Modal.getOrCreateInstance(document.getElementById(originModalId)).show();
    }
}

// Shared by both export modals — gives clear, immediate feedback instead
// of the modal just silently sitting there:
//   - 'save' alone: a background fetch (no navigation, no download) —
//     shows a success toast and closes the modal right away.
//   - 'download' or 'both': triggers the actual browser download via a
//     real navigation (required — file downloads can't be done via
//     fetch without extra blob-handling complexity), but ALSO
//     immediately shows a toast and closes the modal, since a file
//     download response never reloads or navigates the page, which
//     was exactly why the modal used to just sit there with no feedback.
async function runExport(url, mode, modalId) {
    const modalEl = document.getElementById(modalId);
    const modal   = bootstrap.Modal.getInstance(modalEl);

    if (mode === 'save') {
        try {
            const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await res.json();
            modal?.hide();
            showToast(data.message ?? 'Saved successfully.', 'success');
        } catch (err) {
            showToast('Could not save the report — please try again.', 'error');
        }
        return;
    }

    // 'download' or 'both' — trigger the real file download via navigation.
    window.location.href = url;
    modal?.hide();
    showToast(
        mode === 'both'
            ? 'Saved, and your download should begin shortly…'
            : 'Your download should begin shortly…',
        'success'
    );
}
</script>
@endpush
@endsection