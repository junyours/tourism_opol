@extends('layouts.app')
@section('title', 'Reports')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">

        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold mb-1"> Reports</h2>
                <p class="text-muted mb-0">Generate, preview, and export official reports</p>
            </div>
            <a href="{{ route('admin.reports.saved') }}" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-folder2-open me-1"></i> All Saved Reports
            </a>
        </div>

        {{-- Summary Cards --}}
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3">
                <div class="card border-0 shadow-sm text-center p-3">
                    <div class="fs-2 fw-bold text-primary">{{ number_format($summary['total_visitors']) }}</div>
                    <div class="text-muted small">Total Visitors</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card border-0 shadow-sm text-center p-3">
                    <div class="fs-2 fw-bold text-success">{{ number_format($summary['total_spots']) }}</div>
                    <div class="text-muted small">Active Attractions
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card border-0 shadow-sm text-center p-3">
                    <div class="fs-2 fw-bold text-warning">{{ number_format($summary['total_guides']) }}</div>
                    <div class="text-muted small">Tour Guides</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card border-0 shadow-sm text-center p-3">
                    <div class="fs-2 fw-bold text-info">{{ number_format($summary['total_bookings']) }}</div>
                    <div class="text-muted small">Total Bookings</div>
                </div>
            </div>
        </div>

        {{-- Report Cards --}}
        <div class="row g-3">
            <div class="col-md-6 col-lg-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="rounded-3 bg-primary bg-opacity-10 p-3">
                                <i class="bi bi-people fs-3 text-primary"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold mb-0">Visitor Report</h5>
                                <small class="text-muted">Daily & monthly visit data</small>
                            </div>
                        </div>
                        <p class="text-muted small">Track visitor counts, top spots, and check-in methods by month.</p>
                        <a href="{{ route('admin.reports.visitors') }}" class="btn btn-primary w-100">
                            <i class="bi bi-arrow-right me-1"></i> Generate Report
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="rounded-3 bg-success bg-opacity-10 p-3">
                                <i class="bi bi-geo-alt fs-3 text-success"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold mb-0">Attraction Performance</h5>
                                <small class="text-muted">Visits by Attraction, barangay & category</small>
                            </div>
                        </div>
                        <p class="text-muted small">Analyze which Attractions, barangays, and categories perform best.</p>
                        <a href="{{ route('admin.reports.spots') }}" class="btn btn-success w-100">
                            <i class="bi bi-arrow-right me-1"></i> Generate Report
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="rounded-3 bg-info bg-opacity-10 p-3">
                                <i class="bi bi-bar-chart fs-3 text-info"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold mb-0">Tourist Real-Time Statistics</h5>
                                <small class="text-muted">Tourist origin, gender & registration</small>
                            </div>
                        </div>
                        <p class="text-muted small">Understand tourist demographics — origin, gender, local vs non-local.</p>
                        <a href="{{ route('admin.reports.demographics') }}" class="btn btn-info text-white w-100">
                            <i class="bi bi-arrow-right me-1"></i> Generate Report
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="rounded-3 bg-warning bg-opacity-10 p-3">
                                <i class="bi bi-calendar-check fs-3 text-warning"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold mb-0">Bookings Report</h5>
                                <small class="text-muted">Tour guide booking & revenue data</small>
                            </div>
                        </div>
                        <p class="text-muted small">View bookings, revenue, and top-performing tour guides.</p>
                        <a href="{{ route('admin.reports.bookings') }}" class="btn btn-warning text-white w-100">
                            <i class="bi bi-arrow-right me-1"></i> Generate Report
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="rounded-3 bg-danger bg-opacity-10 p-3">
                                <i class="bi bi-cash-stack fs-3 text-danger"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold mb-0">Salary Report</h5>
                                <small class="text-muted">Tour guide earnings & payroll</small>
                            </div>
                        </div>
                        <p class="text-muted small">Generate salary requests, track LGU submissions and guide payments.</p>
                        <a href="{{ route('admin.reports.salary') }}" class="btn btn-danger w-100">
                            <i class="bi bi-arrow-right me-1"></i> Generate Report
                        </a>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>
@endsection