@extends('layouts.app')
@section('title', 'Demographics Report')
@section('content')
<div class="d-flex">
    @include('components.sidebar')
    <div class="main-content flex-grow-1">
        <div class="d-flex justify-content-between align-items-center mb-4 no-print">
            <div><h2 class="fw-bold mb-1"> Tourist Real-Time Statistics</h2><p class="text-muted mb-0">Tourist origin, gender & registration data</p></div>
            <a href="{{ route('admin.reports.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Back to Reports</a>
        </div>
        <div class="card border-0 shadow-sm mb-4 no-print">
            <div class="card-body">
                <form method="GET" action="{{ route('admin.reports.demographics') }}" class="row g-3 align-items-end">
                    <div class="col-md-3"><label class="form-label fw-semibold">Month</label><select name="month" class="form-select">@for($m = 1; $m <= 12; $m++)<option value="{{ $m }}" {{ $m == $month ? 'selected' : '' }}>{{ \Carbon\Carbon::create(null, $m)->format('F') }}</option>@endfor</select></div>
                    <div class="col-md-3"><label class="form-label fw-semibold">Year</label><select name="year" class="form-select">@for($y = now()->year; $y >= now()->year - 3; $y--)<option value="{{ $y }}" {{ $y == $year ? 'selected' : '' }}>{{ $y }}</option>@endfor</select></div>
                    <div class="col-md-3"><button type="submit" class="btn btn-info text-white w-100"><i class="bi bi-search me-1"></i> Generate</button></div>
                    <div class="col-md-3 d-flex gap-2"><button type="button" class="btn btn-outline-secondary w-100" onclick="window.print()"><i class="bi bi-printer me-1"></i> Print</button><button type="button" class="btn btn-info text-white w-100" data-bs-toggle="modal" data-bs-target="#saveModal"><i class="bi bi-download me-1"></i> Export</button></div>
                </form>
            </div>
        </div>
        <div id="reportContent">
            <div class="text-center mb-4 print-only" style="display:none;"><h3 class="fw-bold">Municipality of Opol</h3><h5>Tourism Office — Demographics Report</h5><p class="text-muted">{{ \Carbon\Carbon::create($year, $month)->format('F Y') }} | Generated: {{ now()->format('F d, Y h:i A') }}</p><hr></div>
            <div class="row g-3 mb-4">
                <div class="col-6 col-md-4"><div class="card border-0 shadow-sm text-center p-3"><div class="fs-2 fw-bold text-primary">{{ number_format($totalTourists) }}</div><div class="text-muted small">Total Registered Tourists</div></div></div>
                <div class="col-6 col-md-4"><div class="card border-0 shadow-sm text-center p-3"><div class="fs-2 fw-bold text-success">{{ number_format($localVsNonLocal->where('type', 'Local')->first()->total ?? 0) }}</div><div class="text-muted small">Local Visitors This Month</div></div></div>
                <div class="col-6 col-md-4"><div class="card border-0 shadow-sm text-center p-3"><div class="fs-2 fw-bold text-warning">{{ number_format($localVsNonLocal->where('type', 'Non-Local')->first()->total ?? 0) }}</div><div class="text-muted small">Non-Local Visitors This Month</div></div></div>
            </div>
            <div class="row g-3 mb-4">
                <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-header bg-white fw-bold border-0 py-3">⚧ Gender Breakdown</div><div class="card-body p-0"><table class="table mb-0"><thead class="table-light"><tr><th>Gender</th><th class="text-end">Count</th><th class="text-end">%</th></tr></thead><tbody>@php $genderTotal = $bySex->sum('total'); @endphp@forelse($bySex as $s)<tr><td class="text-capitalize">{{ $s->sex ?? 'Not specified' }}</td><td class="text-end fw-bold">{{ number_format($s->total) }}</td><td class="text-end">{{ $genderTotal > 0 ? number_format(($s->total / $genderTotal) * 100, 1) : 0 }}%</td></tr>@empty<tr><td colspan="3" class="text-center text-muted py-3">No data.</td></tr>@endforelse</tbody><tfoot class="table-light"><tr><td class="fw-bold">Total</td><td class="text-end fw-bold">{{ number_format($genderTotal) }}</td><td class="text-end">100%</td></tr></tfoot></table></div></div></div>
                <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-header bg-white fw-bold border-0 py-3">🏠 Local vs Non-Local</div><div class="card-body p-0"><table class="table mb-0"><thead class="table-light"><tr><th>Type</th><th class="text-end">Count</th><th class="text-end">%</th></tr></thead><tbody>@php $lnlTotal = $localVsNonLocal->sum('total'); @endphp@forelse($localVsNonLocal as $l)<tr><td>{{ $l->type }}</td><td class="text-end fw-bold">{{ number_format($l->total) }}</td><td class="text-end">{{ $lnlTotal > 0 ? number_format(($l->total / $lnlTotal) * 100, 1) : 0 }}%</td></tr>@empty<tr><td colspan="3" class="text-center text-muted py-3">No data.</td></tr>@endforelse</tbody><tfoot class="table-light"><tr><td class="fw-bold">Total</td><td class="text-end fw-bold">{{ number_format($lnlTotal) }}</td><td class="text-end">100%</td></tr></tfoot></table></div></div></div>
                <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-header bg-white fw-bold border-0 py-3">📍 Top Origins</div><div class="card-body p-0"><table class="table mb-0"><thead class="table-light"><tr><th>Origin</th><th class="text-end">Count</th></tr></thead><tbody>@forelse($byOrigin as $o)<tr><td>{{ $o->origin }}</td><td class="text-end fw-bold">{{ number_format($o->total) }}</td></tr>@empty<tr><td colspan="2" class="text-center text-muted py-3">No data.</td></tr>@endforelse</tbody></table></div></div></div>
            </div>
            <div class="card border-0 shadow-sm mb-4"><div class="card-header bg-white fw-bold border-0 py-3">📅 Tourist Registrations — {{ $year }}</div><div class="card-body p-0"><table class="table mb-0"><thead class="table-light"><tr><th>Month</th><th class="text-end">New Tourists Registered</th></tr></thead><tbody>@forelse($registrations as $r)<tr><td>{{ \Carbon\Carbon::create($year, $r->month)->format('F') }}</td><td class="text-end fw-bold">{{ number_format($r->total) }}</td></tr>@empty<tr><td colspan="2" class="text-center text-muted py-3">No registrations found.</td></tr>@endforelse</tbody><tfoot class="table-light"><tr><td class="fw-bold">Total</td><td class="text-end fw-bold">{{ number_format($registrations->sum('total')) }}</td></tr></tfoot></table></div></div>
            <div class="print-only mt-4" style="display:none;"><hr><div class="d-flex justify-content-between"><small>Prepared by: {{ auth()->user()->full_name }}</small><small>Opol Tourism Office</small><small>{{ now()->format('F d, Y') }}</small></div></div>
        </div>
    </div>
</div>
<div class="modal fade" id="saveModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title fw-bold">Export Report</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body"><div class="mb-3"><label class="form-label fw-semibold">Report Name</label><input type="text" id="reportName" class="form-control" value="Demographics Report {{ \Carbon\Carbon::create($year, $month)->format('F Y') }}"></div><div class="mb-3"><label class="form-label fw-semibold">Format</label><div class="d-flex gap-3"><div class="form-check"><input class="form-check-input" type="radio" name="format" id="fmtPdf" value="pdf" checked><label class="form-check-label" for="fmtPdf">PDF</label></div><div class="form-check"><input class="form-check-input" type="radio" name="format" id="fmtExcel" value="excel"><label class="form-check-label" for="fmtExcel">Excel</label></div></div></div></div>
    <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="button" class="btn btn-outline-primary" onclick="downloadOnly()"><i class="bi bi-download me-1"></i> Download Only</button><button type="button" class="btn btn-primary" onclick="downloadAndSave()"><i class="bi bi-cloud-download me-1"></i> Download & Save</button></div>
</div></div></div>
@push('styles')<style>@media print { .no-print, .sidebar, nav { display: none !important; } .main-content { margin: 0 !important; padding: 0 !important; } .print-only { display: block !important; } .card { box-shadow: none !important; border: 1px solid #ddd !important; } }</style>@endpush
@push('scripts')
<script>
function downloadOnly() { const name = document.getElementById('reportName').value; const format = document.querySelector('input[name="format"]:checked').value; window.location.href = '{{ route("admin.reports.demographics.export") }}?name=' + encodeURIComponent(name) + '&format=' + format + '&month={{ $month }}&year={{ $year }}&save=0'; }
function downloadAndSave() { const name = document.getElementById('reportName').value; const format = document.querySelector('input[name="format"]:checked').value; window.location.href = '{{ route("admin.reports.demographics.export") }}?name=' + encodeURIComponent(name) + '&format=' + format + '&month={{ $month }}&year={{ $year }}&save=1'; }
</script>
@endpush
@endsection