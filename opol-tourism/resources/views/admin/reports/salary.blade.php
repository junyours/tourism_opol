@extends('layouts.app')
@section('title', 'Salary Report')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">
        <div class="d-flex justify-content-between align-items-center mb-4 no-print">
            <div>
                <h2 class="fw-bold mb-1">💰 Salary Report</h2>
                <p class="text-muted mb-0">Generate and track tour guide salary requests</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('admin.reports.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left me-1"></i> Back to Reports
                </a>
                <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#generateModal">
                    <i class="bi bi-plus-lg me-1"></i> Generate Salary Request
                </button>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show">{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        @endif

        <div class="d-flex gap-2 mb-3 flex-wrap no-print">
            <span class="badge bg-secondary fs-6 px-3 py-2">Draft</span>
            <i class="bi bi-arrow-right align-self-center text-muted"></i>
            <span class="badge bg-primary fs-6 px-3 py-2">Submitted to LGU</span>
            <i class="bi bi-arrow-right align-self-center text-muted"></i>
            <span class="badge bg-info fs-6 px-3 py-2">Money Received</span>
            <i class="bi bi-arrow-right align-self-center text-muted"></i>
            <span class="badge bg-success fs-6 px-3 py-2">All Guides Paid</span>
        </div>

        @forelse($requests as $req)
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-0 py-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="fw-bold mb-1">
                                {{ \Carbon\Carbon::create($req->year, $req->month)->format('F Y') }}
                                {!! $req->status_badge !!}
                            </h5>
                            <small class="text-muted">
                                {{ $req->total_guides }} guide{{ $req->total_guides != 1 ? 's' : '' }} ·
                                Total: <strong>₱{{ number_format($req->total_amount, 2) }}</strong>
                            </small>
                        </div>
                        <div class="d-flex gap-2 no-print">
                            <button class="btn btn-outline-danger btn-sm"
                                data-bs-toggle="modal"
                                data-bs-target="#exportModal"
                                data-month="{{ $req->month }}"
                                data-year="{{ $req->year }}"
                                data-title="Salary Report {{ \Carbon\Carbon::create($req->year, $req->month)->format('F Y') }}">
                                <i class="bi bi-download me-1"></i> Export
                            </button>
                            @if($req->status === 'draft')
                                <form action="{{ route('admin.reports.salary.status', $req->id) }}" method="POST">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="status" value="submitted">
                                    <button class="btn btn-primary btn-sm"><i class="bi bi-send me-1"></i> Submit to LGU</button>
                                </form>
                            @elseif($req->status === 'submitted')
                                <form action="{{ route('admin.reports.salary.status', $req->id) }}" method="POST">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="status" value="received">
                                    <button class="btn btn-info btn-sm text-white"><i class="bi bi-check me-1"></i> Mark as Received</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Tour Guide</th><th>Tours Completed</th><th>Earnings</th>
                                    <th>Payment Status</th><th class="no-print"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($req->items as $item)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $item->tourGuide->full_name ?? '—' }}</div>
                                        <small class="text-muted">{{ $item->tourGuide->phone ?? '' }}</small>
                                    </td>
                                    <td>{{ $item->total_packages }}</td>
                                    <td class="fw-bold text-success">₱{{ number_format($item->total_earnings, 2) }}</td>
                                    <td>
                                        @if($item->is_paid)
                                            <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Paid {{ $item->paid_at?->format('M d, Y') }}</span>
                                        @else
                                            <span class="badge bg-warning text-dark">Unpaid</span>
                                        @endif
                                    </td>
                                    <td class="no-print">
                                        @if(!$item->is_paid && in_array($req->status, ['received', 'paid']))
                                            <form action="{{ route('admin.reports.salary.paid', $item->id) }}" method="POST">
                                                @csrf
                                                <button class="btn btn-sm btn-success" onclick="return confirm('Mark {{ $item->tourGuide->full_name }} as paid?')">
                                                    <i class="bi bi-cash me-1"></i> Mark Paid
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="table-light">
                                <tr>
                                    <td colspan="2" class="fw-bold">Total</td>
                                    <td class="fw-bold text-success">₱{{ number_format($req->total_amount, 2) }}</td>
                                    <td>{{ $req->items->where('is_paid', true)->count() }}/{{ $req->items->count() }} paid</td>
                                    <td class="no-print"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        @empty
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center py-5 text-muted">
                    <i class="bi bi-cash-stack" style="font-size:3rem"></i>
                    <p class="mt-2">No salary requests yet. Generate one!</p>
                </div>
            </div>
        @endforelse
    </div>
</div>

{{-- Generate Modal --}}
<div class="modal fade" id="generateModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="{{ route('admin.reports.salary.generate') }}" method="POST">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Generate Salary Request</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted">Calculates earnings for all tour guides based on completed bookings for the selected month.</p>
                    <div class="row g-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold">Month *</label>
                            <select name="month" class="form-select" required>
                                @for($m = 1; $m <= 12; $m++)
                                    <option value="{{ $m }}" {{ $m == now()->month ? 'selected' : '' }}>
                                        {{ \Carbon\Carbon::create(null, $m)->format('F') }}
                                    </option>
                                @endfor
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold">Year *</label>
                            <select name="year" class="form-select" required>
                                @for($y = now()->year; $y >= now()->year - 2; $y--)
                                    <option value="{{ $y }}" {{ $y == now()->year ? 'selected' : '' }}>{{ $y }}</option>
                                @endfor
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Notes (optional)</label>
                            <textarea name="notes" class="form-control" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">Generate</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Export Modal --}}
<div class="modal fade" id="exportModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Export Salary Report</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Report Name</label>
                    <input type="text" id="reportName" class="form-control">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Format</label>
                    <div class="d-flex gap-3">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="format" id="fmtPdf" value="pdf" checked>
                            <label class="form-check-label" for="fmtPdf">PDF</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="format" id="fmtExcel" value="excel">
                            <label class="form-check-label" for="fmtExcel">Excel</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-outline-primary" onclick="downloadOnly()">
                    <i class="bi bi-download me-1"></i> Download Only
                </button>
                <button type="button" class="btn btn-primary" onclick="downloadAndSave()">
                    <i class="bi bi-cloud-download me-1"></i> Download & Save
                </button>
            </div>
        </div>
    </div>
</div>

@push('styles')
<style>
    @media print {
        .no-print, .sidebar, nav { display: none !important; }
        .main-content { margin: 0 !important; padding: 0 !important; }
        .card { box-shadow: none !important; border: 1px solid #ddd !important; }
    }
</style>
@endpush

@push('scripts')
<script>
let exportMonth, exportYear;

document.getElementById('exportModal').addEventListener('show.bs.modal', function(e) {
    const btn   = e.relatedTarget;
    exportMonth = btn.dataset.month;
    exportYear  = btn.dataset.year;
    document.getElementById('reportName').value = btn.dataset.title;
});

function downloadOnly() {
    const name   = document.getElementById('reportName').value;
    const format = document.querySelector('input[name="format"]:checked').value;
    window.location.href = '{{ route("admin.reports.salary.export") }}?name=' + encodeURIComponent(name) + '&format=' + format + '&month=' + exportMonth + '&year=' + exportYear + '&save=0';
}
function downloadAndSave() {
    const name   = document.getElementById('reportName').value;
    const format = document.querySelector('input[name="format"]:checked').value;
    window.location.href = '{{ route("admin.reports.salary.export") }}?name=' + encodeURIComponent(name) + '&format=' + format + '&month=' + exportMonth + '&year=' + exportYear + '&save=1';
}
</script>
@endpush
@endsection
