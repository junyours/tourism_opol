@extends('layouts.app')
@section('title', 'Saved Reports')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">

        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold mb-1">📁 Saved Reports</h2>
                <p class="text-muted mb-0">Previously generated and saved reports</p>
            </div>
            <a href="{{ route('admin.reports.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i> Back to Reports
            </a>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        @endif

        {{-- Filters --}}
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <form method="GET" action="{{ route('admin.reports.saved') }}" class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Search</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                            <input type="text" name="search" class="form-control" placeholder="Report name…" value="{{ request('search') }}">
                        </div>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold">Report Type</label>
                        <select name="type" class="form-select">
                            <option value="">All Types</option>
                            <option value="visitors"     {{ request('type') === 'visitors'     ? 'selected' : '' }}>Visitor Report</option>
                            <option value="spots"        {{ request('type') === 'spots'        ? 'selected' : '' }}>Spot Performance</option>
                            <option value="demographics" {{ request('type') === 'demographics' ? 'selected' : '' }}>Demographics</option>
                            <option value="bookings"     {{ request('type') === 'bookings'     ? 'selected' : '' }}>Bookings Report</option>
                            <option value="salary"       {{ request('type') === 'salary'       ? 'selected' : '' }}>Salary Report</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold">Format</label>
                        <select name="format" class="form-select">
                            <option value="">All Formats</option>
                            <option value="pdf"   {{ request('format') === 'pdf'   ? 'selected' : '' }}>PDF</option>
                            <option value="excel" {{ request('format') === 'excel' ? 'selected' : '' }}>Excel</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold">Month</label>
                        <select name="month" class="form-select">
                            <option value="">All Months</option>
                            @for($m = 1; $m <= 12; $m++)
                                <option value="{{ $m }}" {{ request('month') == $m ? 'selected' : '' }}>
                                    {{ \Carbon\Carbon::create(null, $m)->format('F') }}
                                </option>
                            @endfor
                        </select>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label fw-semibold">Year</label>
                        <select name="year" class="form-select">
                            <option value="">All</option>
                            @for($y = now()->year; $y >= now()->year - 3; $y--)
                                <option value="{{ $y }}" {{ request('year') == $y ? 'selected' : '' }}>{{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-grow-1">
                            <i class="bi bi-search me-1"></i> Filter
                        </button>
                        <a href="{{ route('admin.reports.saved') }}" class="btn btn-outline-secondary">
                            <i class="bi bi-x-lg"></i>
                        </a>
                    </div>
                </form>
            </div>
        </div>

        {{-- Results count --}}
        @if(request()->hasAny(['search', 'type', 'format', 'month', 'year']))
        <div class="mb-3">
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
                    <table class="table mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Report Name</th>
                                <th>Type</th>
                                <th>Format</th>
                                <th>Period</th>
                                <th>Size</th>
                                <th>Saved By</th>
                                <th>Date Saved</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($reports as $report)
                            <tr>
                                <td class="fw-semibold">{{ $report->title }}</td>
                                <td><span class="badge bg-light text-dark">{{ $report->type_label }}</span></td>
                                <td>
                                    <i class="bi {{ $report->format_icon }} me-1"></i>
                                    {{ strtoupper($report->format) }}
                                </td>
                                <td>
                                    <small class="text-muted">
                                        @if($report->filters && isset($report->filters['month'], $report->filters['year']))
                                            {{ \Carbon\Carbon::create($report->filters['year'], $report->filters['month'])->format('F Y') }}
                                        @else —
                                        @endif
                                    </small>
                                </td>
                                <td><small class="text-muted">{{ $report->file_size_formatted }}</small></td>
                                <td><small>{{ $report->generator->full_name ?? '—' }}</small></td>
                                <td><small class="text-muted">{{ $report->created_at->format('M d, Y h:i A') }}</small></td>
                                <td>
                                    <div class="d-flex gap-1">
                                        @if($report->file_url)
                                            {{-- View (PDF only — opens in new tab) --}}
                                            @if($report->format === 'pdf')
                                                <a href="{{ $report->file_url }}"
                                                   target="_blank"
                                                   class="btn btn-sm btn-outline-primary"
                                                   title="View PDF">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                            @endif
                                            {{-- Download --}}
                                            <a href="{{ $report->file_url }}"
                                               download="{{ $report->file_name }}"
                                               class="btn btn-sm btn-primary"
                                               title="Download">
                                                <i class="bi bi-download"></i>
                                            </a>
                                        @endif
                                        {{-- Delete --}}
                                        <form action="{{ route('admin.reports.saved.delete', $report->id) }}"
                                              method="POST"
                                              onsubmit="return confirm('Delete \'{{ $report->title }}\'? This cannot be undone.')">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" title="Delete">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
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
@endsection
