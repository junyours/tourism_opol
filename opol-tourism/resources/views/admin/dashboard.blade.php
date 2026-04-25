@extends('layouts.app')

@section('title', 'Admin Dashboard - Opol Tourism')

@push('styles')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
@endpush

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">

        {{-- Header --}}
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold mb-0">Admin Dashboard</h2>
                <p class="text-muted mb-0">Welcome back, {{ auth()->user()->full_name }}! · {{ now()->format('F d, Y') }}</p>
            </div>
        </div>

        {{-- ── Core Stats ── --}}
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-primary bg-opacity-10 text-primary me-3">
                            <i class="bi bi-geo-alt-fill"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ $stats['total_spots'] }}</h3>
                            <p class="text-muted mb-0 small">Tourist Spots</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-success bg-opacity-10 text-success me-3">
                            <i class="bi bi-eye-fill"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ number_format($stats['total_visits']) }}</h3>
                            <p class="text-muted mb-0 small">Total Visits</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-info bg-opacity-10 text-info me-3">
                            <i class="bi bi-people-fill"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ number_format($stats['total_users']) }}</h3>
                            <p class="text-muted mb-0 small">Registered Users</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-warning bg-opacity-10 text-warning me-3">
                            <i class="bi bi-bag-fill"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ number_format($stats['total_products']) }}</h3>
                            <p class="text-muted mb-0 small">Products</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ── This Month Highlights ── --}}
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="card border-0 shadow-sm text-center py-3">
                    <div class="text-success fs-2 mb-1"><i class="bi bi-calendar-check"></i></div>
                    <h4 class="fw-bold mb-0">{{ $thisMonth['visits'] }}</h4>
                    <small class="text-muted">Visits This Month</small>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm text-center py-3">
                    <div class="text-primary fs-2 mb-1"><i class="bi bi-person-plus"></i></div>
                    <h4 class="fw-bold mb-0">{{ $thisMonth['users'] }}</h4>
                    <small class="text-muted">New Users This Month</small>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm text-center py-3">
                    <div class="text-info fs-2 mb-1"><i class="bi bi-calendar2-week"></i></div>
                    <h4 class="fw-bold mb-0">{{ $thisMonth['bookings'] }}</h4>
                    <small class="text-muted">Tour Bookings This Month</small>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm text-center py-3">
                    <div class="text-warning fs-2 mb-1"><i class="bi bi-star-fill"></i></div>
                    <h4 class="fw-bold mb-0">{{ number_format($avgGuideRating, 1) }}</h4>
                    <small class="text-muted">Avg Guide Rating</small>
                </div>
            </div>
        </div>

        {{-- ── Charts Row 1: Visits + New Users ── --}}
        <div class="row g-4 mb-4">
            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0"><i class="bi bi-graph-up me-2 text-primary"></i>Visits (Last 6 Months)</h6>
                    </div>
                    <div class="card-body">
                        <canvas id="visitsChart" height="120"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0"><i class="bi bi-person-plus me-2 text-success"></i>New Users (Last 6 Months)</h6>
                    </div>
                    <div class="card-body">
                        <canvas id="newUsersChart" height="120"></canvas>
                    </div>
                </div>
            </div>
        </div>

        {{-- ── Charts Row 2: User Roles + Visitor Sex + Origins ── --}}
        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0"><i class="bi bi-pie-chart me-2 text-info"></i>User Demographics</h6>
                    </div>
                    <div class="card-body d-flex flex-column align-items-center justify-content-center">
                        <canvas id="rolesChart" height="180"></canvas>
                        <div class="mt-3 w-100">
                            @php
                                $roleColors = [
                                    'admin'          => '#dc3545',
                                    'staff'          => '#ffc107',
                                    'barangay_staff' => '#0dcaf0',
                                    'tourist'        => '#198754',
                                    'local_resident' => '#6c757d',
                                    'tour_guide'     => '#0d6efd',
                                ];
                                $roleLabels = [
                                    'admin'          => 'Admin',
                                    'staff'          => 'Staff',
                                    'barangay_staff' => 'Barangay Staff',
                                    'tourist'        => 'Tourist',
                                    'local_resident' => 'Local Resident',
                                    'tour_guide'     => 'Tour Guide',
                                ];
                            @endphp
                            @foreach($userRoles as $role => $count)
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="rounded-circle d-inline-block" style="width:10px;height:10px;background:{{ $roleColors[$role] ?? '#999' }}"></span>
                                    <small>{{ $roleLabels[$role] ?? ucfirst($role) }}</small>
                                </div>
                                <span class="badge bg-light text-dark">{{ $count }}</span>
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0"><i class="bi bi-gender-ambiguous me-2 text-purple"></i>Visitor by Sex</h6>
                    </div>
                    <div class="card-body d-flex flex-column align-items-center justify-content-center">
                        <canvas id="sexChart" height="160"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0"><i class="bi bi-pin-map me-2 text-danger"></i>Visitor Origins</h6>
                    </div>
                    <div class="card-body p-0">
                        @forelse($visitorOrigin as $i => $origin)
                        <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                            <div class="d-flex align-items-center gap-2">
                                <span class="fw-bold text-muted" style="font-size:12px">#{{ $i + 1 }}</span>
                                <small class="fw-semibold">{{ $origin->origin ?? 'Unknown' }}</small>
                            </div>
                            <span class="badge bg-danger bg-opacity-10 text-danger">{{ $origin->count }}</span>
                        </div>
                        @empty
                        <div class="text-center text-muted py-4 small">No origin data yet.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        {{-- ── Charts Row 3: Bookings + Top Spots + Earnings ── --}}
        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0"><i class="bi bi-bar-chart me-2 text-success"></i>Tour Bookings (Last 6 Months)</h6>
                    </div>
                    <div class="card-body">
                        <canvas id="bookingsChart" height="150"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0"><i class="bi bi-pie-chart me-2 text-warning"></i>Booking Status</h6>
                    </div>
                    <div class="card-body d-flex flex-column align-items-center justify-content-center">
                        <canvas id="bookingStatusChart" height="180"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0"><i class="bi bi-cash-coin me-2 text-success"></i>Tour Earnings This Month</h6>
                    </div>
                    <div class="card-body d-flex flex-column align-items-center justify-content-center text-center">
                        <div class="text-success" style="font-size:3rem"><i class="bi bi-cash-stack"></i></div>
                        <h2 class="fw-bold text-success mt-2">₱{{ number_format($thisMonth['earnings'], 2) }}</h2>
                        <p class="text-muted small mb-0">Total completed tour earnings for {{ now()->format('F Y') }}</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- ── Charts Row 4: Top Visited Spots ── --}}
        <div class="row g-4 mb-4">
            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0"><i class="bi bi-trophy me-2 text-warning"></i>Top Visited Spots</h6>
                    </div>
                    <div class="card-body p-0">
                        @forelse($topSpots as $i => $spot)
                        <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                            <div class="d-flex align-items-center gap-2">
                                <span class="fw-bold text-muted" style="font-size:12px">#{{ $i + 1 }}</span>
                                <small class="fw-semibold" style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $spot->name }}</small>
                            </div>
                            <span class="badge bg-primary bg-opacity-10 text-primary">{{ $spot->visit_count }} visits</span>
                        </div>
                        @empty
                        <div class="text-center text-muted py-4 small">No visit data yet.</div>
                        @endforelse
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-2 text-secondary"></i>Recent Visits</h6>
                    </div>
                    <div class="card-body p-0">
                        @if($recentVisits->isEmpty())
                            <div class="text-center text-muted py-4">No recent visits.</div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-hover mb-0 align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="ps-3">Visitor</th>
                                            <th>Spot</th>
                                            <th>When</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($recentVisits->take(5) as $visit)
                                        <tr>
                                            <td class="ps-3 fw-semibold">{{ $visit->full_name ?? 'Anonymous' }}</td>
                                            <td class="text-muted">{{ $visit->spot_name }}</td>
                                            <td class="text-muted small">{{ \Carbon\Carbon::parse($visit->visited_at)->diffForHumans() }}</td>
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

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const gridColor = 'rgba(0,0,0,0.05)';

    // ── Visits Per Month ──────────────────────────────────────
    const visitsData = @json($visitsPerMonth);
    new Chart(document.getElementById('visitsChart'), {
        type: 'line',
        data: {
            labels: visitsData.map(d => d.month),
            datasets: [{
                label: 'Visits',
                data: visitsData.map(d => d.count),
                borderColor: '#0d6efd',
                backgroundColor: 'rgba(13,110,253,0.1)',
                borderWidth: 2,
                fill: true,
                tension: 0.4,
                pointBackgroundColor: '#0d6efd',
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, grid: { color: gridColor } },
                x: { grid: { display: false } }
            }
        }
    });

    // ── New Users Per Month ───────────────────────────────────
    const newUsersData = @json($newUsersPerMonth);
    new Chart(document.getElementById('newUsersChart'), {
        type: 'line',
        data: {
            labels: newUsersData.map(d => d.month),
            datasets: [{
                label: 'New Users',
                data: newUsersData.map(d => d.count),
                borderColor: '#198754',
                backgroundColor: 'rgba(25,135,84,0.1)',
                borderWidth: 2,
                fill: true,
                tension: 0.4,
                pointBackgroundColor: '#198754',
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, grid: { color: gridColor } },
                x: { grid: { display: false } }
            }
        }
    });

    // ── User Roles Doughnut ───────────────────────────────────
    const rolesData = @json($userRoles);
    const roleLabels = {
        admin: 'Admin', staff: 'Staff', barangay_staff: 'Barangay Staff',
        tourist: 'Tourist', local_resident: 'Local Resident', tour_guide: 'Tour Guide'
    };
    const roleColors = {
        admin: '#dc3545', staff: '#ffc107', barangay_staff: '#0dcaf0',
        tourist: '#198754', local_resident: '#6c757d', tour_guide: '#0d6efd'
    };
    new Chart(document.getElementById('rolesChart'), {
        type: 'doughnut',
        data: {
            labels: Object.keys(rolesData).map(r => roleLabels[r] ?? r),
            datasets: [{
                data: Object.values(rolesData),
                backgroundColor: Object.keys(rolesData).map(r => roleColors[r] ?? '#999'),
                borderWidth: 2,
                borderColor: '#fff',
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { display: false } },
            cutout: '65%',
        }
    });

    // ── Bookings Per Month ────────────────────────────────────
    const bookingsData = @json($bookingsPerMonth);
    new Chart(document.getElementById('bookingsChart'), {
        type: 'bar',
        data: {
            labels: bookingsData.map(d => d.month),
            datasets: [{
                label: 'Bookings',
                data: bookingsData.map(d => d.count),
                backgroundColor: 'rgba(25,135,84,0.7)',
                borderRadius: 6,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, grid: { color: gridColor } },
                x: { grid: { display: false } }
            }
        }
    });

    // ── Visitor Sex Doughnut ──────────────────────────────────
    const sexData = @json($visitorSex);
    const sexColors = { male: '#0d6efd', female: '#d63384', other: '#6c757d' };
    new Chart(document.getElementById('sexChart'), {
        type: 'doughnut',
        data: {
            labels: Object.keys(sexData).map(s => s.charAt(0).toUpperCase() + s.slice(1)),
            datasets: [{
                data: Object.values(sexData),
                backgroundColor: Object.keys(sexData).map(s => sexColors[s.toLowerCase()] ?? '#adb5bd'),
                borderWidth: 2,
                borderColor: '#fff',
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { position: 'bottom', labels: { font: { size: 11 }, boxWidth: 12 } } },
            cutout: '55%',
        }
    });

    // ── Booking Status Doughnut ───────────────────────────────
    const statusData = @json($bookingStatuses);
    const statusColors = {
        pending: '#ffc107', accepted: '#0dcaf0', completed: '#198754',
        rejected: '#dc3545', cancelled: '#6c757d', pending_confirmation: '#7c3aed'
    };
    const statusLabels = {
        pending: 'Pending', accepted: 'Accepted', completed: 'Completed',
        rejected: 'Rejected', cancelled: 'Cancelled', pending_confirmation: 'Awaiting Confirm'
    };
    new Chart(document.getElementById('bookingStatusChart'), {
        type: 'doughnut',
        data: {
            labels: Object.keys(statusData).map(s => statusLabels[s] ?? s),
            datasets: [{
                data: Object.values(statusData),
                backgroundColor: Object.keys(statusData).map(s => statusColors[s] ?? '#999'),
                borderWidth: 2,
                borderColor: '#fff',
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { position: 'bottom', labels: { font: { size: 10 }, boxWidth: 12 } } },
            cutout: '55%',
        }
    });
});
</script>

<style>
.stat-card {
    transition: transform 0.2s;
    background: white;
    border-radius: 12px;
    padding: 1rem;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}
.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 6px rgba(0,0,0,0.1);
}
.icon {
    width: 48px;
    height: 48px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    font-size: 1.5rem;
}
.bg-purple {
    background-color: #6f42c1 !important;
}
.text-purple {
    color: #6f42c1 !important;
}
</style>
@endsection