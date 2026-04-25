@extends('layouts.app')
@section('title', $guide->full_name . ' — Tour Guide')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">

        {{-- Back + Header --}}
        <div class="d-flex align-items-center gap-3 mb-4">
            <a href="{{ route('admin.tourguides.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left"></i>
            </a>
            <div class="d-flex align-items-center gap-3 flex-grow-1">
                @if($guide->avatar_url)
                    <img src="{{ $guide->avatar_url }}" class="rounded-circle" width="52" height="52" style="object-fit:cover">
                @else
                    <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold fs-4" style="width:52px;height:52px">
                        {{ strtoupper(substr($guide->full_name, 0, 1)) }}
                    </div>
                @endif
                <div>
                    <h3 class="fw-bold mb-0">{{ $guide->full_name }}</h3>
                    <span class="text-muted">{{ $guide->email }} · {{ $guide->phone ?? '—' }}</span>
                </div>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        @endif

        {{-- Stats row --}}
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="stat-card text-center">
                    <div class="text-warning fs-3"><i class="bi bi-star-fill"></i></div>
                    <h4 class="fw-bold mb-0">{{ number_format($avgRating, 1) }}</h4>
                    <small class="text-muted">Average Rating</small>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card text-center">
                    <div class="text-primary fs-3"><i class="bi bi-box-seam"></i></div>
                    <h4 class="fw-bold mb-0">{{ $packages->count() }}</h4>
                    <small class="text-muted">Active Packages</small>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card text-center">
                    <div class="text-info fs-3"><i class="bi bi-calendar-check"></i></div>
                    <h4 class="fw-bold mb-0">{{ $bookings->total() }}</h4>
                    <small class="text-muted">Total Bookings</small>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card text-center">
                    <div class="text-success fs-3"><i class="bi bi-cash-coin"></i></div>
                    <h4 class="fw-bold mb-0">₱{{ number_format($totalEarnings, 2) }}</h4>
                    <small class="text-muted">Total Earnings</small>
                </div>
            </div>
        </div>

        <div class="row g-4">

            {{-- Monthly Earnings --}}
            <div class="col-md-5">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 py-3">
                        <h6 class="fw-bold mb-0"><i class="bi bi-bar-chart me-2"></i>Monthly Earnings</h6>
                    </div>
                    <div class="card-body p-0">
                        @forelse($monthlyStats as $stat)
                            @php
                                $monthName = \Carbon\Carbon::create($stat->year, $stat->month)->format('F Y');
                                $isPaid    = $stat->is_paid;
                            @endphp
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                                <div>
                                    <div class="fw-semibold">{{ $monthName }}</div>
                                    <small class="text-muted">{{ $stat->total_bookings }} tour{{ $stat->total_bookings != 1 ? 's' : '' }}</small>
                                </div>
                                <div class="text-end">
                                    <div class="fw-bold text-success">₱{{ number_format($stat->total_earnings, 2) }}</div>
                                    @if($isPaid)
                                        <span class="badge bg-success">Paid</span>
                                    @else
                                        <span class="badge bg-warning text-dark">Pending</span>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="text-center text-muted py-4">No completed tours yet.</div>
                        @endforelse
                    </div>
                </div>
            </div>

            {{-- Packages + Ratings --}}
            <div class="col-md-7">

                {{-- Packages --}}
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                        <h6 class="fw-bold mb-0"><i class="bi bi-box-seam me-2"></i>Packages</h6>
                        <a href="{{ route('admin.tourguides.packages') }}" class="btn btn-sm btn-outline-primary">Manage All</a>
                    </div>
                    <div class="card-body p-0">
                        @forelse($packages as $pkg)
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                                <div>
                                    <div class="fw-semibold">{{ $pkg->name }}</div>
                                    <small class="text-muted">{{ $pkg->duration_hours }}h · max {{ $pkg->max_group_size }} pax</small>
                                </div>
                                <div class="text-end">
                                    <div class="fw-bold text-primary">₱{{ number_format($pkg->price, 2) }}</div>
                                    <small class="text-muted">{{ $pkg->completedBookings()->count() }} completed</small>
                                </div>
                            </div>
                        @empty
                            <div class="text-center text-muted py-4">No packages assigned.</div>
                        @endforelse
                    </div>
                </div>

                {{-- Ratings & Reviews --}}
                <div class="card border-0 shadow-sm mt-3">
                    <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                        <h6 class="fw-bold mb-0"><i class="bi bi-star me-2"></i>Ratings & Reviews</h6>
                        @if($ratings->count() > 0)
                            <span class="badge bg-warning text-dark fs-6 px-3">
                                ★ {{ number_format($avgRating, 1) }} &nbsp;·&nbsp; {{ $ratings->count() }} review{{ $ratings->count() != 1 ? 's' : '' }}
                            </span>
                        @endif
                    </div>
                    <div class="card-body p-0">
                        @forelse($ratings->take(10) as $rating)
                            <div class="px-3 py-3 border-bottom">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <div class="fw-semibold">{{ $rating->tourist->full_name ?? '—' }}</div>
                                        <small class="text-muted">{{ $rating->booking->package->name ?? '—' }}</small>
                                    </div>
                                    <div class="text-end">
                                        <div>
                                            @for($i = 1; $i <= 5; $i++)
                                                <i class="bi bi-star-fill {{ $i <= $rating->rating ? 'text-warning' : 'text-muted opacity-25' }}" style="font-size:12px"></i>
                                            @endfor
                                        </div>
                                        <small class="text-muted">{{ \Carbon\Carbon::parse($rating->created_at)->format('M d, Y') }}</small>
                                    </div>
                                </div>
                                {{-- Fixed: column is review not comment --}}
                                @if($rating->review)
                                    <p class="text-muted small mb-0 mt-1 fst-italic">"{{ $rating->review }}"</p>
                                @endif
                            </div>
                        @empty
                            <div class="text-center text-muted py-4">No ratings yet.</div>
                        @endforelse
                    </div>
                </div>

            </div>
        </div>

        {{-- Bookings Table --}}
        <div class="card border-0 shadow-sm mt-4">
            <div class="card-header bg-white border-0 py-3">
                <h6 class="fw-bold mb-0"><i class="bi bi-calendar-week me-2"></i>Bookings</h6>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Tourist</th>
                                <th>Package</th>
                                <th>Date</th>
                                <th>Group</th>
                                <th>Amount</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($bookings as $booking)
                                <tr>
                                    <td>{{ $booking->tourist->full_name ?? '—' }}</td>
                                    <td>{{ $booking->package->name ?? '—' }}</td>
                                    <td>{{ $booking->booking_date?->format('M d, Y') }}</td>
                                    <td>{{ $booking->group_size }} pax</td>
                                    <td>₱{{ number_format($booking->total_price, 2) }}</td>
                                    <td>
                                        @if($booking->status === 'pending_confirmation')
                                            <span class="badge" style="background:#7c3aed">Awaiting Confirmation</span>
                                        @else
                                            @php
                                                $badge = match($booking->status) {
                                                    'pending'   => 'warning text-dark',
                                                    'accepted'  => 'info',
                                                    'completed' => 'success',
                                                    'rejected'  => 'danger',
                                                    'cancelled' => 'secondary',
                                                    default     => 'secondary',
                                                };
                                            @endphp
                                            <span class="badge bg-{{ $badge }}">{{ ucfirst(str_replace('_', ' ', $booking->status)) }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">No bookings yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-3 py-2">{{ $bookings->links() }}</div>
            </div>
        </div>

    </div>
</div>
@endsection
