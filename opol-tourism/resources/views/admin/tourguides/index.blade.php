@extends('layouts.app')
@section('title', 'Tour Guide Management')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold mb-1">🧭 Tour Guide Management</h2>
                <p class="text-muted mb-0">Manage tour guides and tour packages</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('admin.tourguides.packages') }}" class="btn btn-outline-primary">
                    <i class="bi bi-box-seam me-1"></i> Packages
                </a>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show">{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        @endif

        {{-- Stats --}}
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-primary bg-opacity-10 text-primary me-3">
                            <i class="bi bi-person-badge-fill"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ $totalGuides }}</h3>
                            <p class="text-muted mb-0 small">Active Tour Guides</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-success bg-opacity-10 text-success me-3">
                            <i class="bi bi-cash-coin"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">₱{{ number_format($totalEarnings, 2) }}</h3>
                            <p class="text-muted mb-0 small">This Month Earnings</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-info bg-opacity-10 text-info me-3">
                            <i class="bi bi-calendar-check"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ $totalBookings }}</h3>
                            <p class="text-muted mb-0 small">Completed Tours This Month</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Tour Guides Table --}}
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-0 py-3">
                <h5 class="fw-bold mb-0"><i class="bi bi-people me-2"></i>Tour Guides</h5>
            </div>
            <div class="card-body p-0">
                @if($guides->isEmpty())
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-person-badge" style="font-size:3rem"></i>
                        <p class="mt-2">No tour guides registered yet.</p>
                        <a href="{{ route('admin.users.index') }}" class="btn btn-primary btn-sm">Add Tour Guide via User Management</a>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Tour Guide</th>
                                    <th>Packages</th>
                                    <th>Completed Tours</th>
                                    <th>Avg Rating</th>
                                    <th>This Month</th>
                                    <th>Status</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($guides as $guide)
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            @if($guide->avatar_url)
                                                <img src="{{ $guide->avatar_url }}" class="rounded-circle" width="36" height="36" style="object-fit:cover">
                                            @else
                                                <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold" style="width:36px;height:36px;font-size:14px">
                                                    {{ strtoupper(substr($guide->full_name, 0, 1)) }}
                                                </div>
                                            @endif
                                            <div>
                                                <div class="fw-semibold">{{ $guide->full_name }}</div>
                                                <small class="text-muted">{{ $guide->email }}</small>
                                            </div>
                                        </div>
                                    </td>
                                    <td><span class="badge bg-primary bg-opacity-10 text-primary">{{ $guide->total_packages }}</span></td>
                                    <td>{{ $guide->total_bookings }}</td>
                                    <td>
                                        @if($guide->average_rating > 0)
                                            <span class="text-warning"><i class="bi bi-star-fill"></i></span>
                                            {{ number_format($guide->average_rating, 1) }}
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="fw-semibold text-success">₱{{ number_format($guide->this_month_earnings, 2) }}</td>
                                    <td>
                                        @if($guide->is_active)
                                            <span class="badge bg-success">Active</span>
                                        @else
                                            <span class="badge bg-secondary">Inactive</span>
                                        @endif
                                    </td>
                                    <td>
                                        <a href="{{ route('admin.tourguides.show', $guide->id) }}" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-eye me-1"></i> View
                                        </a>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
