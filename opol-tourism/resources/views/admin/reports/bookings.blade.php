@extends('layouts.app')
@section('title', 'Bookings Report')
@section('content')
<div class="d-flex">
    @include('components.sidebar')
    <div class="main-content flex-grow-1">
        <div class="d-flex justify-content-between align-items-center mb-4 no-print">
            <div><h2 class="fw-bold mb-1">📅 Bookings Report</h2><p class="text-muted mb-0">Tour guide bookings & revenue data</p></div>
            <a href="{{ route('admin.reports.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Back to Reports</a>
        </div>
        <div class="card border-0 shadow-sm mb-4 no-print">
            <div class="card-body">
                <form method="GET" action="{{ route('admin.reports.bookings') }}" class="row g-3 align-items-end">
                    <div class="col-md-3"><label class="form-label fw-semibold">Month</label><select name="month" class="form-select">@for($m = 1; $m <= 12; $m++)<option value="{{ $m }}" {{ $m == $month ? 'selected' : '' }}>{{ \Carbon\Carbon::create(null, $m)->format('F') }}</option>@endfor</select></div>
                    <div class="col-md-3"><label class="form-label fw-semibold">Year</label><select name="year" class="form-select">@for($y = now()->year; $y >= now()->year - 3; $y--)<option value="{{ $y }}" {{ $y == $year ? 'selected' : '' }}>{{ $y }}</option>@endfor</select></div>
                    <div class="col-md-3"><button type="submit" class="btn btn-warning text-white w-100"><i class="bi bi-search me-1"></i> Generate</button></div>
                    <div class="col-md-3 d-flex gap-2"><button type="button" class="btn btn-outline-secondary w-100" onclick="window.print()"><i class="bi bi-printer me-1"></i> Print</button><button type="button" class="btn btn-warning text-white w-100" data-bs-toggle="modal" data-bs-target="#saveModal"><i class="bi bi-download me-1"></i> Export</button></div>
                </form>
            </div>
        </div>
        <div id="reportContent">
            <div class="text-center mb-4 print-only" style="display:none;"><h3 class="fw-bold">Municipality of Opol</h3><h5>Tourism Office — Bookings Report</h5><p class="text-muted">{{ \Carbon\Carbon::create($year, $month)->format('F Y') }} | Generated: {{ now()->format('F d, Y h:i A') }}</p><hr></div>
            <div class="row g-3 mb-4">
                <div class="col-6 col-md-3"><div class="card border-0 shadow-sm text-center p-3"><div class="fs-2 fw-bold text-warning">{{ number_format($totalBookings) }}</div><div class="text-muted small">Total Bookings</div></div></div>
                <div class="col-6 col-md-3"><div class="card border-0 shadow-sm text-center p-3"><div class="fs-2 fw-bold text-success">₱{{ number_format($totalRevenue, 2) }}</div><div class="text-muted small">Total Revenue</div></div></div>
                <div class="col-6 col-md-3"><div class="card border-0 shadow-sm text-center p-3"><div class="fs-2 fw-bold text-primary">{{ $topGuides->count() }}</div><div class="text-muted small">Active Guides</div></div></div>
                <div class="col-6 col-md-3"><div class="card border-0 shadow-sm text-center p-3"><div class="fs-2 fw-bold text-info">₱{{ $totalBookings > 0 ? number_format($totalRevenue / $totalBookings, 2) : '0.00' }}</div><div class="text-muted small">Avg per Booking</div></div></div>
            </div>
            <div class="row g-3 mb-4">
                <div class="col-md-5"><div class="card border-0 shadow-sm h-100"><div class="card-header bg-white fw-bold border-0 py-3">📊 By Status</div><div class="card-body p-0"><table class="table mb-0"><thead class="table-light"><tr><th>Status</th><th class="text-end">Count</th><th class="text-end">Revenue</th></tr></thead><tbody>@forelse($byStatus as $s)<tr><td><span class="badge bg-{{ $s->status === 'completed' ? 'success' : ($s->status === 'cancelled' ? 'danger' : 'warning text-dark') }}">{{ ucfirst($s->status) }}</span></td><td class="text-end fw-bold">{{ number_format($s->total) }}</td><td class="text-end">₱{{ number_format($s->revenue, 2) }}</td></tr>@empty<tr><td colspan="3" class="text-center text-muted py-3">No data.</td></tr>@endforelse</tbody></table></div></div></div>
                <div class="col-md-7"><div class="card border-0 shadow-sm h-100"><div class="card-header bg-white fw-bold border-0 py-3">🏆 Top Tour Guides</div><div class="card-body p-0"><table class="table mb-0"><thead class="table-light"><tr><th>Guide</th><th class="text-end">Bookings</th><th class="text-end">Earnings</th></tr></thead><tbody>@forelse($topGuides as $g)<tr><td class="fw-semibold">{{ $g->full_name }}</td><td class="text-end">{{ number_format($g->total_bookings) }}</td><td class="text-end fw-bold text-success">₱{{ number_format($g->total_earnings, 2) }}</td></tr>@empty<tr><td colspan="3" class="text-center text-muted py-3">No data.</td></tr>@endforelse</tbody></table></div></div></div>
            </div>
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white fw-bold border-0 py-3">📋 All Bookings — {{ \Carbon\Carbon::create($year, $month)->format('F Y') }}</div>
                <div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
                    <thead class="table-light"><tr><th>Date</th><th>Tourist</th><th>Tour Guide</th><th>Package</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
                    <tbody>@forelse($bookings as $b)<tr><td>{{ \Carbon\Carbon::parse($b->booking_date)->format('M d, Y') }}</td><td>{{ $b->tourist_name }}</td><td>{{ $b->guide_name }}</td><td>{{ $b->package_name }}</td><td class="text-end fw-bold">₱{{ number_format($b->total_price, 2) }}</td><td><span class="badge bg-{{ $b->status === 'completed' ? 'success' : ($b->status === 'cancelled' ? 'danger' : 'warning text-dark') }}">{{ ucfirst($b->status) }}</span></td></tr>@empty<tr><td colspan="6" class="text-center text-muted py-4">No bookings for this period.</td></tr>@endforelse</tbody>
                    <tfoot class="table-light"><tr><td colspan="4" class="fw-bold">Total Revenue</td><td class="text-end fw-bold text-success">₱{{ number_format($totalRevenue, 2) }}</td><td></td></tr></tfoot>
                </table></div><div class="px-3 py-2 no-print">{{ $bookings->withQueryString()->links() }}</div></div>
            </div>
            <div class="print-only mt-4" style="display:none;"><hr><div class="d-flex justify-content-between"><small>Prepared by: {{ auth()->user()->full_name }}</small><small>Opol Tourism Office</small><small>{{ now()->format('F d, Y') }}</small></div></div>
        </div>
    </div>
</div>
<div class="modal fade" id="saveModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title fw-bold">Export Report</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body"><div class="mb-3"><label class="form-label fw-semibold">Report Name</label><input type="text" id="reportName" class="form-control" value="Bookings Report {{ \Carbon\Carbon::create($year, $month)->format('F Y') }}"></div><div class="mb-3"><label class="form-label fw-semibold">Format</label><div class="d-flex gap-3"><div class="form-check"><input class="form-check-input" type="radio" name="format" id="fmtPdf" value="pdf" checked><label class="form-check-label" for="fmtPdf">PDF</label></div><div class="form-check"><input class="form-check-input" type="radio" name="format" id="fmtExcel" value="excel"><label class="form-check-label" for="fmtExcel">Excel</label></div></div></div></div>
    <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="button" class="btn btn-outline-primary" onclick="downloadOnly()"><i class="bi bi-download me-1"></i> Download Only</button><button type="button" class="btn btn-primary" onclick="downloadAndSave()"><i class="bi bi-cloud-download me-1"></i> Download & Save</button></div>
</div></div></div>
@push('styles')<style>@media print { .no-print, .sidebar, nav { display: none !important; } .main-content { margin: 0 !important; padding: 0 !important; } .print-only { display: block !important; } .card { box-shadow: none !important; border: 1px solid #ddd !important; } }</style>@endpush
@push('scripts')
<script>
function downloadOnly() { const name = document.getElementById('reportName').value; const format = document.querySelector('input[name="format"]:checked').value; window.location.href = '{{ route("admin.reports.bookings.export") }}?name=' + encodeURIComponent(name) + '&format=' + format + '&month={{ $month }}&year={{ $year }}&save=0'; }
function downloadAndSave() { const name = document.getElementById('reportName').value; const format = document.querySelector('input[name="format"]:checked').value; window.location.href = '{{ route("admin.reports.bookings.export") }}?name=' + encodeURIComponent(name) + '&format=' + format + '&month={{ $month }}&year={{ $year }}&save=1'; }
</script>
@endpush
@endsection
