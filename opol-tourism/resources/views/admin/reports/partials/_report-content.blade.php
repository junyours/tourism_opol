<div class="text-center mb-4 print-only" style="display:none;">
                <h3 class="fw-bold">Municipality of Opol</h3>
                <h5>Tourism Office — Generated Report</h5>
                <p class="text-muted">{{ $year == 0 ? 'All Time' : ($month > 0 ? \Carbon\Carbon::create($year, $month)->format('F Y') : 'Whole Year ' . $year) }} | Generated: {{ now()->format('F d, Y h:i A') }}</p>
                <hr>
            </div>

            @if(empty($reports))
                <div class="card border-0 shadow-sm">
                    <div class="card-body text-center py-5 text-muted">
                        <i class="bi bi-clipboard-data" style="font-size:2.5rem"></i>
                        <p class="mt-2 mb-0">Pick one or more report types above, then hit <strong>Generate</strong>.</p>
                    </div>
                </div>
            @endif

            @php $typeLabels = ['visitors' => 'Visitors', 'spots' => 'Attractions', 'demographics' => 'Demographics', 'bookings' => 'Bookings', 'salary' => 'Salary/Earnings']; @endphp

            @foreach($reports as $rtype => $data)
            <div class="card border-0 shadow-sm mb-3 report-section" data-report-section id="report-section-{{ $rtype }}">
                <div class="card-header bg-white border-0 py-2 no-print">
                    <span class="fw-bold">
                        <i class="bi {{ $typeMeta[$rtype]['icon'] }} me-1" style="color:{{ $typeMeta[$rtype]['color'] }};"></i>
                        {{ $typeMeta[$rtype]['label'] }} Report
                        <span class="text-muted fw-normal small">
                            — {{ $year == 0 ? 'All Time' : ($month > 0 ? \Carbon\Carbon::create($year, $month)->format('F Y') : 'Whole Year ' . $year) }}
                        </span>
                    </span>
                </div>
                <div class="card-body">

                {{-- ══ VISITORS ══ --}}
                @if($rtype === 'visitors')
                    <div class="row g-2 mb-3">
                        <div class="col-6 col-md-3"><div class="mini-stat"><div class="num text-primary">{{ number_format($data['totalVisits']) }}</div><div class="lbl">Total Visits</div></div></div>
                        <div class="col-6 col-md-3"><div class="mini-stat"><div class="num text-success">{{ number_format($data['uniqueVisitors']) }}</div><div class="lbl">Unique Visitors</div></div></div>
                        <div class="col-6 col-md-3"><div class="mini-stat"><div class="num text-warning">{{ $data['topSpots']->count() }}</div><div class="lbl">Spots Visited</div></div></div>
                        <div class="col-6 col-md-3"><div class="mini-stat"><div class="num text-info">{{ $data['totalVisits'] > 0 ? number_format($data['totalVisits'] / now()->daysInMonth, 1) : 0 }}</div><div class="lbl">Avg/Day</div></div></div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead class="table-light"><tr><th>#</th><th>Spot</th><th>Barangay</th><th class="text-end">Visits</th></tr></thead>
                            <tbody>
                                @forelse($data['topSpots'] as $i => $spot)
                                <tr><td>{{ $i + 1 }}</td><td class="fw-semibold">{{ $spot->name }}</td><td>{{ $spot->barangay }}</td><td class="text-end fw-bold text-primary">{{ number_format($spot->total_visits) }}</td></tr>
                                @empty
                                <tr><td colspan="4" class="text-center text-muted py-3">No visits recorded.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                {{-- ══ ATTRACTIONS ══ --}}
                @elseif($rtype === 'spots')
                    @php
                        $periodColLabel = $year == 0 ? 'All Time' : ($month == 0 ? 'This Year' : 'This Period');
                    @endphp
                    <div class="table-responsive">
                        <table class="table table-sm mb-3">
                            <thead class="table-light"><tr><th>#</th><th>Name</th><th>Barangay</th><th>Category</th><th class="text-end">{{ $periodColLabel }}</th><th class="text-end">Rating</th></tr></thead>
                            <tbody>
                                @forelse($data['spots'] as $i => $spot)
                                <tr><td>{{ $i + 1 }}</td><td class="fw-semibold">{{ $spot->name }}</td><td>{{ $spot->barangay }}</td><td><span class="badge bg-light text-dark">{{ $spot->category ?? '—' }}</span></td><td class="text-end fw-bold text-primary">{{ number_format($spot->month_visits) }}</td><td class="text-end">@if($spot->average_rating > 0)<span class="text-warning">★</span> {{ number_format($spot->average_rating, 1) }}@else —@endif</td></tr>
                                @empty
                                <tr><td colspan="6" class="text-center text-muted py-3">No data available.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                {{-- ══ DEMOGRAPHICS ══ --}}
                @elseif($rtype === 'demographics')
                    <div class="row g-2 mb-3">
                        <div class="col-6 col-md-4"><div class="mini-stat"><div class="num text-primary">{{ number_format($data['totalTourists']) }}</div><div class="lbl">Registered Tourists</div></div></div>
                        <div class="col-6 col-md-4"><div class="mini-stat"><div class="num text-success">{{ number_format($data['localVsNonLocal']->where('type', 'Local')->first()->total ?? 0) }}</div><div class="lbl">Local (this period)</div></div></div>
                        <div class="col-6 col-md-4"><div class="mini-stat"><div class="num text-warning">{{ number_format($data['localVsNonLocal']->where('type', 'Non-Local')->first()->total ?? 0) }}</div><div class="lbl">Non-Local (this period)</div></div></div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <div class="mb-1 fw-semibold small text-muted">GENDER</div>
                            @php $genderTotal = $data['bySex']->sum('total'); @endphp
                            <table class="table table-sm mb-0"><thead class="table-light"><tr><th>Gender</th><th class="text-end">#</th><th class="text-end">%</th></tr></thead><tbody>@forelse($data['bySex'] as $s)<tr><td class="text-capitalize">{{ $s->sex ?? 'N/A' }}</td><td class="text-end fw-bold">{{ number_format($s->total) }}</td><td class="text-end">{{ $genderTotal > 0 ? number_format(($s->total / $genderTotal) * 100, 1) : 0 }}%</td></tr>@empty<tr><td colspan="3" class="text-center text-muted py-2">No data.</td></tr>@endforelse</tbody></table>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-1 fw-semibold small text-muted">LOCAL VS NON-LOCAL</div>
                            @php $lnlTotal = $data['localVsNonLocal']->sum('total'); @endphp
                            <table class="table table-sm mb-0"><thead class="table-light"><tr><th>Type</th><th class="text-end">#</th><th class="text-end">%</th></tr></thead><tbody>@forelse($data['localVsNonLocal'] as $l)<tr><td>{{ $l->type }}</td><td class="text-end fw-bold">{{ number_format($l->total) }}</td><td class="text-end">{{ $lnlTotal > 0 ? number_format(($l->total / $lnlTotal) * 100, 1) : 0 }}%</td></tr>@empty<tr><td colspan="3" class="text-center text-muted py-2">No data.</td></tr>@endforelse</tbody></table>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-1 fw-semibold small text-muted">TOP ORIGINS</div>
                            <table class="table table-sm mb-0"><thead class="table-light"><tr><th>Origin</th><th class="text-end">#</th></tr></thead><tbody>@forelse($data['byOrigin'] as $o)<tr><td>{{ $o->origin }}</td><td class="text-end fw-bold">{{ number_format($o->total) }}</td></tr>@empty<tr><td colspan="2" class="text-center text-muted py-2">No data.</td></tr>@endforelse</tbody></table>
                        </div>
                    </div>

                {{-- ══ BOOKINGS ══ --}}
                @elseif($rtype === 'bookings')
                    <div class="row g-2 mb-3">
                        <div class="col-6 col-md-3"><div class="mini-stat"><div class="num text-warning">{{ number_format($data['totalBookings']) }}</div><div class="lbl">Total Bookings</div></div></div>
                        <div class="col-6 col-md-3"><div class="mini-stat"><div class="num text-success">₱{{ number_format($data['totalRevenue'], 2) }}</div><div class="lbl">Total Revenue</div></div></div>
                        <div class="col-6 col-md-3"><div class="mini-stat"><div class="num text-primary">{{ $data['topGuides']->count() }}</div><div class="lbl">Active Guides</div></div></div>
                        <div class="col-6 col-md-3"><div class="mini-stat"><div class="num text-info">₱{{ $data['totalBookings'] > 0 ? number_format($data['totalRevenue'] / $data['totalBookings'], 2) : '0.00' }}</div><div class="lbl">Avg/Booking</div></div></div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-5">
                            <div class="mb-1 fw-semibold small text-muted">BY STATUS</div>
                            <table class="table table-sm mb-0"><thead class="table-light"><tr><th>Status</th><th class="text-end">#</th><th class="text-end">Revenue</th></tr></thead><tbody>@forelse($data['byStatus'] as $s)<tr><td><span class="badge bg-{{ $s->status === 'completed' ? 'success' : ($s->status === 'cancelled' ? 'danger' : 'warning text-dark') }}">{{ ucfirst($s->status) }}</span></td><td class="text-end fw-bold">{{ number_format($s->total) }}</td><td class="text-end">₱{{ number_format($s->revenue, 2) }}</td></tr>@empty<tr><td colspan="3" class="text-center text-muted py-2">No data.</td></tr>@endforelse</tbody></table>
                        </div>
                        <div class="col-md-7">
                            <div class="mb-1 fw-semibold small text-muted">TOP TOUR GUIDES</div>
                            <table class="table table-sm mb-0"><thead class="table-light"><tr><th>Guide</th><th class="text-end">Bookings</th><th class="text-end">Earnings</th></tr></thead><tbody>@forelse($data['topGuides'] as $g)<tr><td class="fw-semibold">{{ $g->full_name }}</td><td class="text-end">{{ number_format($g->total_bookings) }}</td><td class="text-end fw-bold text-success">₱{{ number_format($g->total_earnings, 2) }}</td></tr>@empty<tr><td colspan="3" class="text-center text-muted py-2">No data.</td></tr>@endforelse</tbody></table>
                        </div>
                    </div>
                    <div class="mb-1 fw-semibold small text-muted">ALL BOOKINGS</div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-2">
                            <thead class="table-light"><tr><th>Date</th><th>Tourist</th><th>Guide</th><th>Package</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
                            <tbody>@forelse($data['bookings'] as $b)<tr><td>{{ \Carbon\Carbon::parse($b->booking_date)->format('M d, Y') }}</td><td>{{ $b->tourist_name }}</td><td>{{ $b->guide_name }}</td><td>{{ $b->package_name }}</td><td class="text-end fw-bold">₱{{ number_format($b->total_price, 2) }}</td><td><span class="badge bg-{{ $b->status === 'completed' ? 'success' : ($b->status === 'cancelled' ? 'danger' : 'warning text-dark') }}">{{ ucfirst($b->status) }}</span></td></tr>@empty<tr><td colspan="6" class="text-center text-muted py-3">No bookings for this period.</td></tr>@endforelse</tbody>
                        </table>
                    </div>
                    <div class="no-print">{{ $data['bookings']->links() }}</div>

                {{-- ══ SALARY/EARNINGS — Tour Guides ══ --}}
                @elseif($rtype === 'salary')
                    <div class="row g-2 mb-3">
                        <div class="col-6 col-md-4"><div class="mini-stat"><div class="num text-danger">{{ number_format($data['totalGuides']) }}</div><div class="lbl">Guides Paid</div></div></div>
                        <div class="col-6 col-md-4"><div class="mini-stat"><div class="num text-primary">{{ number_format($data['totalTours']) }}</div><div class="lbl">Tours Completed</div></div></div>
                        <div class="col-6 col-md-4"><div class="mini-stat"><div class="num text-success">₱{{ number_format($data['totalEarnings'], 2) }}</div><div class="lbl">Total Salary/Earnings</div></div></div>
                    </div>
                    <div class="mb-1 fw-semibold small text-muted">TOUR GUIDES</div>
                    <div class="table-responsive mb-4">
                        <table class="table table-sm mb-0">
                            <thead class="table-light"><tr><th>#</th><th>Tour Guide</th><th class="text-end">Tours Completed</th><th class="text-end">Salary (Packages)</th><th class="text-end">Earning (Custom)</th><th class="text-end">Total</th><th class="text-end">Rating</th></tr></thead>
                            <tbody>
                                @forelse($data['guideEarnings'] as $i => $g)
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td><div class="fw-semibold">{{ $g->full_name }}</div><small class="text-muted">{{ $g->phone ?? '' }}</small></td>
                                    <td class="text-end">{{ number_format($g->tours_completed) }}</td>
                                    <td class="text-end">₱{{ number_format($g->salary, 2) }}</td>
                                    <td class="text-end">₱{{ number_format($g->earning, 2) }}</td>
                                    <td class="text-end fw-bold text-success">₱{{ number_format($g->total_earnings, 2) }}</td>
                                    <td class="text-end">
                                        @if($g->avg_rating > 0)
                                            <span class="text-warning">★</span> {{ number_format($g->avg_rating, 1) }}
                                        @else — @endif
                                    </td>
                                </tr>
                                @empty
                                <tr><td colspan="7" class="text-center text-muted py-3">No completed tours for this period.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    {{-- ══ SALARY/EARNINGS — Local Providers ══
                         Same period, same report — every local provider's own
                         earning from their approved/completed services within
                         completed custom tours or service-only bookings this
                         period, using the exact same per-service cost formula
                         ProviderApiController itself uses (see
                         ReportController::computeProviderEarnings()). --}}
                    <div class="row g-2 mb-3">
                        <div class="col-6 col-md-4"><div class="mini-stat"><div class="num text-danger">{{ number_format($data['totalProviders'] ?? 0) }}</div><div class="lbl">Providers Paid</div></div></div>
                        <div class="col-6 col-md-4"><div class="mini-stat"><div class="num text-primary">{{ number_format($data['totalServices'] ?? 0) }}</div><div class="lbl">Services Completed</div></div></div>
                        <div class="col-6 col-md-4"><div class="mini-stat"><div class="num text-success">₱{{ number_format($data['totalProviderEarning'] ?? 0, 2) }}</div><div class="lbl">Total Earning</div></div></div>
                    </div>
                    <div class="mb-1 fw-semibold small text-muted">LOCAL PROVIDERS</div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead class="table-light"><tr><th>#</th><th>Provider</th><th class="text-end">Services Completed</th><th class="text-end">Earning</th><th class="text-end">Rating</th></tr></thead>
                            <tbody>
                                @forelse(($data['providerEarnings'] ?? []) as $i => $pr)
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td><div class="fw-semibold">{{ $pr->full_name }}</div><small class="text-muted">{{ $pr->phone ?? '' }}</small></td>
                                    <td class="text-end">{{ number_format($pr->services_completed) }}</td>
                                    <td class="text-end fw-bold text-success">₱{{ number_format($pr->earning_total, 2) }}</td>
                                    <td class="text-end">
                                        @if($pr->avg_rating > 0)
                                            <span class="text-warning">★</span> {{ number_format($pr->avg_rating, 1) }}
                                        @else — @endif
                                    </td>
                                </tr>
                                @empty
                                <tr><td colspan="5" class="text-center text-muted py-3">No completed services for this period.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @endif

                </div>
            </div>
            @endforeach

            <div class="print-only mt-4" style="display:none;"><hr><div class="d-flex justify-content-between"><small>Prepared by: {{ auth()->user()->full_name }}</small><small>Opol Tourism Office</small><small>{{ now()->format('F d, Y') }}</small></div></div>