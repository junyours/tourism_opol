@if($bookings->isEmpty())
    <div class="text-center text-muted py-4">
        <i class="bi bi-calendar-x display-6"></i>
        <p class="mt-2 mb-0 small">
            @if(request('bookings_search'))
                No bookings match your search.
            @else
                No bookings yet.
            @endif
        </p>
    </div>
@else
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Tourist</th>
                    <th>Booking Date</th>
                    <th>Status</th>
                    <th class="text-end">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($bookings as $booking)
                    @php
                        $bsc = match($booking->service_status) {
                            'approved', 'completed' => 'success',
                            'rejected' => 'danger',
                            default => 'warning',
                        };
                    @endphp
                    <tr>
                        <td>
                            <i class="bi bi-person-circle me-2 text-muted"></i>
                            {{ $booking->tourist?->full_name ?? 'Tourist' }}
                        </td>
                        <td>
                            <small class="text-muted">
                                {{ \Carbon\Carbon::parse($booking->booking_date)->format('M d, Y') }}
                            </small>
                        </td>
                        <td>
                            {{-- Soft, custom pastel colors — Bootstrap's
                                 own bg-opacity utilities are still too
                                 saturated even at 10%, so these are
                                 defined directly instead, matching the
                                 gentler .status-success/.status-warning/
                                 .status-danger convention already used
                                 on the approvals page. --}}
                            <span class="svc-status-badge svc-status-{{ $bsc }}">
                                {{ ucfirst($booking->service_status ?? 'pending') }}
                            </span>
                        </td>
                        <td class="text-end">
                            ₱{{ number_format($booking->total_price ?? 0, 2) }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="p-2">
        {{ $bookings->onEachSide(1)->links() }}
    </div>
@endif