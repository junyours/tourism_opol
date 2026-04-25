@extends('layouts.app')

@section('title', 'Barangay Staff Dashboard - Opol Tourism')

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
                <h2 class="fw-bold mb-0">
                    {{ $barangayName }} Dashboard
                    <span class="badge bg-primary ms-2" style="font-size: 0.9rem;">Barangay Staff</span>
                </h2>
                <p class="text-muted mb-0">
                    Welcome back, {{ auth()->user()->full_name }}! · {{ now()->format('F d, Y') }}
                </p>
            </div>
            <div>
                <span class="badge bg-info bg-opacity-10 text-info px-3 py-2">
                    <i class="bi bi-pin-map-fill me-1"></i>
                    Managing: {{ $barangayName }}
                </span>
            </div>
        </div>

        {{-- ── Core Stats ── --}}
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-danger bg-opacity-10 text-danger me-3">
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
                        <div class="icon bg-primary bg-opacity-10 text-primary me-3">
                            <i class="bi bi-wrench"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ $stats['total_services'] }}</h3>
                            <p class="text-muted mb-0 small">Services</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-success bg-opacity-10 text-success me-3">
                            <i class="bi bi-bag-fill"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ $stats['total_products'] }}</h3>
                            <p class="text-muted mb-0 small">Products</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center">
                        <div class="icon bg-warning bg-opacity-10 text-warning me-3">
                            <i class="bi bi-eye-fill"></i>
                        </div>
                        <div>
                            <h3 class="mb-0 fw-bold">{{ number_format($stats['total_visits']) }}</h3>
                            <p class="text-muted mb-0 small">Total Visits</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ── Quick Stats Row ── --}}
        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <div class="card border-0 shadow-sm text-center py-3">
                    <div class="text-success fs-2 mb-1">
                        <i class="bi bi-check-circle"></i>
                    </div>
                    <h4 class="fw-bold mb-0">{{ $stats['active_services'] }}</h4>
                    <small class="text-muted">Active Listings</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0 shadow-sm text-center py-3">
                    <div class="text-info fs-2 mb-1">
                        <i class="bi bi-calendar-check"></i>
                    </div>
                    <h4 class="fw-bold mb-0">{{ $thisMonth['visits'] }}</h4>
                    <small class="text-muted">Visits This Month</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0 shadow-sm text-center py-3">
                    <div class="text-primary fs-2 mb-1">
                        <i class="bi bi-plus-circle"></i>
                    </div>
                    <h4 class="fw-bold mb-0">{{ $thisMonth['new_spots'] + $thisMonth['new_services'] + $thisMonth['new_products'] }}</h4>
                    <small class="text-muted">New Listings This Month</small>
                </div>
            </div>
        </div>

        {{-- ── Quick Actions ── --}}
        <div class="card mb-4">
            <div class="card-body">
                <h5 class="card-title mb-3">Quick Actions</h5>
                <div class="row g-3">
                    <div class="col-md-4">
                        <a href="{{ route('barangay.listings.index') }}" class="btn btn-outline-primary w-100">
                            <i class="bi bi-grid me-2"></i>Manage Listings
                        </a>
                    </div>
                    <div class="col-md-4">
                            <a href="{{ route('barangay.listings.index') }}" class="btn btn-outline-success w-100">
                                 <i class="bi bi-plus-lg me-2"></i>Add New Listing
                             </a>
                    </div>
                    <div class="col-md-4">
                       <a href="{{ route('barangay.listings.index') }}" class="btn btn-outline-secondary w-100">
    <i class="bi bi-archive me-2"></i>Archived Listings
</a>
                    </div>
                </div>
            </div>
        </div>

        {{-- ── Charts Row 1: Visits + New Listings ── --}}
        <div class="row g-4 mb-4">
            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0">
                            <i class="bi bi-graph-up me-2 text-primary"></i>
                            Visits (Last 6 Months) - {{ $barangayName }}
                        </h6>
                    </div>
                    <div class="card-body">
                        <canvas id="visitsChart" height="120"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0">
                            <i class="bi bi-plus-circle me-2 text-success"></i>
                            New Listings (Last 6 Months)
                        </h6>
                    </div>
                    <div class="card-body">
                        <canvas id="newListingsChart" height="120"></canvas>
                    </div>
                </div>
            </div>
        </div>

        {{-- ── Charts Row 2: Listing Types + Status + Origins ── --}}
        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0">
                            <i class="bi bi-pie-chart me-2 text-info"></i>
                            Listing Types
                        </h6>
                    </div>
                    <div class="card-body d-flex flex-column align-items-center justify-content-center">
                        <canvas id="listingTypesChart" height="180"></canvas>
                        <div class="mt-3 w-100">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="rounded-circle d-inline-block" style="width:10px;height:10px;background:#dc3545"></span>
                                    <small>Tourist Spots</small>
                                </div>
                                <span class="badge bg-light text-dark">{{ $listingTypes['spots'] }}</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="rounded-circle d-inline-block" style="width:10px;height:10px;background:#0d6efd"></span>
                                    <small>Services</small>
                                </div>
                                <span class="badge bg-light text-dark">{{ $listingTypes['services'] }}</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="rounded-circle d-inline-block" style="width:10px;height:10px;background:#198754"></span>
                                    <small>Products</small>
                                </div>
                                <span class="badge bg-light text-dark">{{ $listingTypes['products'] }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0">
                            <i class="bi bi-pie-chart me-2 text-warning"></i>
                            Listing Status
                        </h6>
                    </div>
                    <div class="card-body d-flex flex-column align-items-center justify-content-center">
                        <canvas id="listingStatusChart" height="160"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0">
                            <i class="bi bi-pin-map me-2 text-danger"></i>
                            Visitor Origins
                        </h6>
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

        {{-- ── Charts Row 3: Demographics + Top Spots ── --}}
        <div class="row g-4 mb-4">
            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0">
                            <i class="bi bi-gender-ambiguous me-2 text-purple"></i>
                            Visitor Demographics
                        </h6>
                    </div>
                    <div class="card-body d-flex flex-column align-items-center justify-content-center">
                        <canvas id="sexChart" height="160"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0">
                            <i class="bi bi-trophy me-2 text-warning"></i>
                            Top Visited Spots
                        </h6>
                    </div>
                    <div class="card-body p-0">
                        @forelse($topSpots as $i => $spot)
                        <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                            <div class="d-flex align-items-center gap-2">
                                <span class="fw-bold text-muted" style="font-size:12px">#{{ $i + 1 }}</span>
                                <small class="fw-semibold" style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                                    {{ $spot->name }}
                                </small>
                            </div>
                            <span class="badge bg-primary bg-opacity-10 text-primary">{{ $spot->visit_count }} visits</span>
                        </div>
                        @empty
                        <div class="text-center text-muted py-4 small">No visit data yet.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        {{-- ── Recent Activity & Recent Visits ── --}}
        <div class="row g-4 mb-4">
            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0">
                            <i class="bi bi-activity me-2 text-success"></i>
                            Recent Activity
                        </h6>
                    </div>
                    <div class="card-body p-0">
                        @if($recentActivities->isEmpty())
                            <div class="text-center text-muted py-4">No recent activity.</div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-hover mb-0 align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="ps-3">Item</th>
                                            <th>Type</th>
                                            <th>Action</th>
                                            <th>When</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($recentActivities->take(5) as $activity)
                                        <tr>
                                            <td class="ps-3">
                                                <div class="d-flex align-items-center gap-2">
                                                    @if($activity->type == 'spot')
                                                        <i class="bi bi-geo-alt-fill text-danger"></i>
                                                    @elseif($activity->type == 'service')
                                                        <i class="bi bi-wrench text-primary"></i>
                                                    @elseif($activity->type == 'product')
                                                        <i class="bi bi-bag-fill text-success"></i>
                                                    @endif
                                                    <span class="fw-semibold">{{ $activity->item_name }}</span>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge bg-secondary bg-opacity-10 text-secondary">
                                                    {{ ucfirst($activity->type) }}
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge bg-success bg-opacity-10 text-success">
                                                    Listed
                                                </span>
                                            </td>
                                            <td class="text-muted small">
                                                {{ \Carbon\Carbon::parse($activity->activity_date)->diffForHumans() }}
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
            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0">
                            <i class="bi bi-clock-history me-2 text-secondary"></i>
                            Recent Visits
                        </h6>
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
                                            <th>Origin</th>
                                            <th>When</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($recentVisits->take(5) as $visit)
                                        <tr>
                                            <td class="ps-3 fw-semibold">{{ $visit->full_name ?? 'Anonymous' }}</td>
                                            <td class="text-muted small">{{ $visit->spot_name }}</td>
                                            <td class="text-muted small">{{ $visit->origin ?? 'N/A' }}</td>
                                            <td class="text-muted small">
                                                {{ \Carbon\Carbon::parse($visit->visited_at)->diffForHumans() }}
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

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const gridColor = 'rgba(0,0,0,0.05)';

    // ── Visits Per Month ───────────────────────────────────────
    const visitsData = @json($visitsPerMonth);
    if (visitsData.length > 0) {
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
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, grid: { color: gridColor } },
                    x: { grid: { display: false } }
                }
            }
        });
    }

    // ── New Listings Per Month ─────────────────────────────────
    const newListingsData = @json($newListingsPerMonth);
    if (newListingsData.length > 0) {
        new Chart(document.getElementById('newListingsChart'), {
            type: 'bar',
            data: {
                labels: newListingsData.map(d => d.month),
                datasets: [{
                    label: 'New Listings',
                    data: newListingsData.map(d => d.count),
                    backgroundColor: 'rgba(25,135,84,0.7)',
                    borderRadius: 6,
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, grid: { color: gridColor } },
                    x: { grid: { display: false } }
                }
            }
        });
    }

    // ── Listing Types Doughnut ─────────────────────────────────
    const listingTypesData = @json($listingTypes);
    new Chart(document.getElementById('listingTypesChart'), {
        type: 'doughnut',
        data: {
            labels: ['Tourist Spots', 'Services', 'Products'],
            datasets: [{
                data: [listingTypesData.spots, listingTypesData.services, listingTypesData.products],
                backgroundColor: ['#dc3545', '#0d6efd', '#198754'],
                borderWidth: 2,
                borderColor: '#fff',
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            cutout: '65%',
        }
    });

    // ── Listing Status Doughnut (Active / Inactive only) ───────
    const listingStatusesData = @json($listingStatuses);
    new Chart(document.getElementById('listingStatusChart'), {
        type: 'doughnut',
        data: {
            labels: ['Active', 'Inactive'],
            datasets: [{
                data: [listingStatusesData.active, listingStatusesData.inactive],
                backgroundColor: ['#198754', '#6c757d'],
                borderWidth: 2,
                borderColor: '#fff',
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { font: { size: 11 }, boxWidth: 12 }
                }
            },
            cutout: '55%',
        }
    });

    // ── Visitor Sex Doughnut ───────────────────────────────────
    const sexData = @json($visitorSex);
    const sexColors = { male: '#0d6efd', female: '#d63384', other: '#6c757d' };
    if (Object.keys(sexData).length > 0) {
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
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { font: { size: 11 }, boxWidth: 12 }
                    }
                },
                cutout: '55%',
            }
        });
    } else {
        document.getElementById('sexChart').parentElement.innerHTML =
            '<div class="text-center text-muted py-4">No demographic data yet</div>';
    }
});
</script>

<style>
.stat-card {
    transition: transform 0.2s;
    background: white;
    border-radius: 12px;
    padding: 1.5rem 1rem;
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
.text-purple { color: #6f42c1 !important; }
.main-content {
    padding: 24px;
    height: 100vh;
    overflow-y: auto;
}
</style>
@endsection