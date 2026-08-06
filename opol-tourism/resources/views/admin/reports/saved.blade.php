@extends('layouts.app')
@section('title', 'Saved Reports')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">

        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h2 class="fw-bold mb-1">📁 Saved Reports</h2>
                <p class="text-muted mb-0 small">Previously generated and saved reports</p>
            </div>
            <a href="{{ route('admin.reports.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i> Back to Reports
            </a>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show py-2">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        @endif

        {{-- Filters --}}
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body py-2">
                <form method="GET" action="{{ route('admin.reports.saved') }}" class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small mb-1">Search</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                            <input type="text" name="search" class="form-control" placeholder="Report name…" value="{{ request('search') }}">
                        </div>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold small mb-1">Report Type</label>
                        <select name="type" class="form-select form-select-sm">
                            <option value="">All Types</option>
                            <option value="visitors"     {{ request('type') === 'visitors'     ? 'selected' : '' }}>Visitor Report</option>
                            <option value="spots"        {{ request('type') === 'spots'        ? 'selected' : '' }}>Spot Performance</option>
                            <option value="demographics" {{ request('type') === 'demographics' ? 'selected' : '' }}>Demographics</option>
                            <option value="bookings"     {{ request('type') === 'bookings'     ? 'selected' : '' }}>Bookings Report</option>
                            <option value="salary"       {{ request('type') === 'salary'       ? 'selected' : '' }}>Salary Report</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold small mb-1">Format</label>
                        <select name="format" class="form-select form-select-sm">
                            <option value="">All Formats</option>
                            <option value="pdf"   {{ request('format') === 'pdf'   ? 'selected' : '' }}>PDF</option>
                            <option value="excel" {{ request('format') === 'excel' ? 'selected' : '' }}>Excel</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold small mb-1">Month</label>
                        <select name="month" class="form-select form-select-sm">
                            <option value="">All Months</option>
                            @for($m = 1; $m <= 12; $m++)
                                <option value="{{ $m }}" {{ request('month') == $m ? 'selected' : '' }}>
                                    {{ \Carbon\Carbon::create(null, $m)->format('F') }}
                                </option>
                            @endfor
                        </select>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label fw-semibold small mb-1">Year</label>
                        <select name="year" class="form-select form-select-sm">
                            <option value="">All</option>
                            @for($y = now()->year; $y >= now()->year - 3; $y--)
                                <option value="{{ $y }}" {{ request('year') == $y ? 'selected' : '' }}>{{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                            <i class="bi bi-search me-1"></i> Filter
                        </button>
                        <a href="{{ route('admin.reports.saved') }}" class="btn btn-outline-secondary btn-sm">
                            <i class="bi bi-x-lg"></i>
                        </a>
                    </div>
                </form>
            </div>
        </div>

        {{-- Results count --}}
        @if(request()->hasAny(['search', 'type', 'format', 'month', 'year']))
        <div class="mb-2">
            <small class="text-muted">
                Showing <strong>{{ $reports->total() }}</strong> result{{ $reports->total() !== 1 ? 's' : '' }}
                @if(request('type')) · {{ match(request('type')) { 'visitors' => 'Visitor Report', 'spots' => 'Spot Performance', 'demographics' => 'Demographics', 'bookings' => 'Bookings Report', 'salary' => 'Salary Report', default => request('type') } }} @endif
                @if(request('format')) · {{ strtoupper(request('format')) }} @endif
                @if(request('month') && request('year')) · {{ \Carbon\Carbon::create(request('year'), request('month'))->format('F Y') }}
                @elseif(request('year')) · {{ request('year') }} @endif
            </small>
        </div>
        @endif

        {{-- Table --}}
        <div class="card border-0 shadow-sm">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th class="py-2">Report Name</th>
                                <th class="py-2">Type</th>
                                <th class="py-2">Format</th>
                                <th class="py-2">Period</th>
                                <th class="py-2">Size</th>
                                <th class="py-2">Saved By</th>
                                <th class="py-2">Date Saved</th>
                                <th class="py-2">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($reports as $report)
                            <tr class="saved-report-row"
                                @if($report->file_url)
                                    onclick="viewReport('{{ $report->format === 'excel' ? route('admin.reports.saved.preview-excel', $report->id) : $report->file_url }}', '{{ route('admin.reports.saved.download', $report->id) }}', '{{ addslashes($report->title) }}', '{{ $report->format }}')"
                                    style="cursor:pointer;"
                                @endif
                            >
                                <td class="fw-semibold small py-2">{{ $report->title }}</td>
                                <td class="py-2">
                                    @php
                                        $typeNames = ['visitors' => 'Visitors', 'spots' => 'Attractions', 'demographics' => 'Demographics', 'bookings' => 'Bookings', 'salary' => 'Salary'];
                                        $includedTypes = $report->filters['types'] ?? [];
                                    @endphp
                                    @if($report->type === 'combined' && count($includedTypes) === 1)
                                        <span class="badge bg-light text-dark fw-normal">{{ $typeNames[$includedTypes[0]] ?? ucfirst($includedTypes[0]) }}</span>
                                    @elseif($report->type === 'combined' && count($includedTypes) > 1)
                                        <span class="badge bg-light text-dark fw-normal" title="{{ collect($includedTypes)->map(fn($t) => $typeNames[$t] ?? $t)->join(', ') }}">
                                            Combined ({{ count($includedTypes) }})
                                        </span>
                                    @else
                                        <span class="badge bg-light text-dark fw-normal">{{ $report->type_label }}</span>
                                    @endif
                                </td>
                                <td class="py-2 small">
                                    <i class="bi {{ $report->format_icon }} me-1"></i>
                                    {{ strtoupper($report->format) }}
                                </td>
                                <td class="py-2">
                                    <small class="text-muted">
                                        @if($report->filters && isset($report->filters['month'], $report->filters['year']))
                                            @php $fMonth = (int) $report->filters['month']; $fYear = (int) $report->filters['year']; @endphp
                                            @if($fYear == 0)
                                                All Time
                                            @elseif($fMonth == 0)
                                                Whole Year {{ $fYear }}
                                            @else
                                                {{ \Carbon\Carbon::create($fYear, $fMonth)->format('M Y') }}
                                            @endif
                                        @else —
                                        @endif
                                    </small>
                                </td>
                                <td class="py-2"><small class="text-muted">{{ $report->file_size_formatted }}</small></td>
                                <td class="py-2"><small>{{ $report->generator->full_name ?? '—' }}</small></td>
                                <td class="py-2"><small class="text-muted">{{ $report->created_at->format('M d, h:i A') }}</small></td>
                                <td class="py-2" onclick="event.stopPropagation()">
                                    <div class="d-flex gap-1">
                                        @if($report->file_url)
                                            {{-- Same visual weight as Delete (outline, not filled) —
                                                 and routes through the forced-download endpoint instead
                                                 of linking straight to the raw file, since browsers
                                                 (especially for PDFs) often just preview the file in a
                                                 new tab instead of actually downloading it. --}}
                                            <a href="{{ route('admin.reports.saved.download', $report->id) }}"
                                               class="btn btn-sm btn-outline-primary"
                                               title="Download">
                                                <i class="bi bi-download"></i>
                                            </a>
                                        @endif
                                        <button type="button" class="btn btn-sm btn-outline-danger" title="Delete"
                                            onclick="confirmDeleteReport('{{ route('admin.reports.saved.delete', $report->id) }}', '{{ addslashes($report->title) }}')">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-5">
                                    <i class="bi bi-folder2-open" style="font-size:2.5rem"></i>
                                    <p class="mt-2 mb-0">
                                        @if(request()->hasAny(['search', 'type', 'format', 'month', 'year']))
                                            No reports match your filters.
                                        @else
                                            No saved reports yet.
                                        @endif
                                    </p>
                                    @if(request()->hasAny(['search', 'type', 'format', 'month', 'year']))
                                        <a href="{{ route('admin.reports.saved') }}" class="btn btn-outline-secondary btn-sm mt-3">Clear Filters</a>
                                    @else
                                        <a href="{{ route('admin.reports.index') }}" class="btn btn-primary btn-sm mt-3">Generate a Report</a>
                                    @endif
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($reports->hasPages())
                <div class="px-3 py-2">
                    {{ $reports->withQueryString()->links() }}
                </div>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- ── Delete Confirmation Modal ── --}}
<div class="modal fade" id="deleteConfirmModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-danger">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>Delete Report
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-0">Are you sure you want to delete "<strong id="deleteConfirmTitle"></strong>"? This cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form id="deleteConfirmForm" method="POST" action="">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-danger"><i class="bi bi-trash me-1"></i> Delete</button>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- ── File Viewer Modal ── --}}
<div class="modal fade" id="viewReportModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable" style="height: 90vh;">
        <div class="modal-content" style="height: 100%;">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold mb-0" id="viewReportTitle"></h6>
                <div class="d-flex align-items-center gap-2 ms-auto">
                    <a id="viewReportDownloadBtn" href="#" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-download me-1"></i> Download
                    </a>
                    <button type="button" class="btn-close ms-2" data-bs-dismiss="modal"></button>
                </div>
            </div>
            <div class="modal-body p-0 d-flex align-items-center justify-content-center" style="flex: 1; overflow: hidden; background:#f5f5f5;">
                <iframe id="viewReportFrame" src="" style="width:100%; height:100%; border:none; display:none;"></iframe>
            </div>
        </div>
    </div>
</div>

@push('styles')
<style>
    .saved-report-row:hover { background-color: #f8f9fa; }
    .table-sm td, .table-sm th { padding-top: .5rem; padding-bottom: .5rem; }
</style>
@endpush

@push('scripts')
<script>
function confirmDeleteReport(actionUrl, title) {
    document.getElementById('deleteConfirmTitle').textContent = title;
    document.getElementById('deleteConfirmForm').action = actionUrl;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteConfirmModal')).show();
}

function viewReport(previewUrl, downloadUrl, title, format) {
    document.getElementById('viewReportTitle').textContent = title;

    const frame       = document.getElementById('viewReportFrame');
    const downloadBtn = document.getElementById('viewReportDownloadBtn');

    // Both formats load into the iframe now — PDF shows the real file
    // directly; Excel points at the preview-excel route, which reads the
    // saved file back and renders it as an HTML table (browsers can't
    // render a real .xlsx inline, so this is the closest equivalent).
    frame.src = previewUrl;
    frame.style.display = 'block';

    downloadBtn.href = downloadUrl;

    if (typeof bootstrap === 'undefined') {
        console.error('Bootstrap JS is not loaded on this page — the viewer modal cannot open.');
        return;
    }
    bootstrap.Modal.getOrCreateInstance(document.getElementById('viewReportModal')).show();
}

document.getElementById('viewReportModal').addEventListener('hidden.bs.modal', function () {
    document.getElementById('viewReportFrame').src = '';
});
</script>
@endpush
@endsection