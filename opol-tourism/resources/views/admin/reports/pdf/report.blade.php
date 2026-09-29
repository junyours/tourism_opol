<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    @php
        // Each report type keeps its own accent color, matching the
        // original 5 separate templates exactly — just parameterized
        // here instead of hardcoded per-file.
        $accent = match($type) {
            'visitors'     => '#1a56db',
            'spots'        => '#057a55',
            'demographics' => '#0e9f6e',
            'bookings'     => '#d97706',
            'salary'       => '#dc2626',
            default        => '#1a56db',
        };
        $reportLabel = match($type) {
            'visitors'     => 'Visitor Report',
            'spots'        => 'Spot Performance Report',
            'demographics' => 'Demographics Report',
            'bookings'     => 'Bookings Report',
            'salary'       => 'Salary/Earnings Report',
            default        => 'Report',
        };
    @endphp
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        /* @page margin support is inconsistent across dompdf versions —
           body padding is far more reliably respected, so use that as the
           actual page-margin mechanism instead. */
        html, body { height: 100%; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1a1a1a; padding: 28px 32px; }
        .header { text-align: center; padding: 0 0 8px; border-bottom: 2px solid {{ $accent }}; margin-bottom: 12px; }
        .header h1 { font-size: 16px; font-weight: bold; color: {{ $accent }}; }
        .header h2 { font-size: 13px; font-weight: normal; color: #374151; margin-top: 4px; }
        .header p  { font-size: 10px; color: #6b7280; margin-top: 4px; }
        /* dompdf has very limited/buggy flexbox support — display:table +
           table-cell renders reliably and is what the two-col/three-col
           sections below already use successfully. Using flex here was
           causing each stat box to stack vertically with large gaps
           instead of sitting side-by-side in a compact row. */
        .summary { display: table; width: 100%; margin-bottom: 12px; table-layout: fixed; }
        .stat { display: table-cell; background: #f3f4f6; border-radius: 6px; padding: 7px 6px; text-align: center; }
        .stat + .stat { border-left: 6px solid #fff; }
        .stat .num { font-size: 16px; font-weight: bold; color: {{ $accent }}; }
        .stat .lbl { font-size: 9px; color: #6b7280; margin-top: 2px; }
        .section-title { font-size: 12px; font-weight: bold; color: #111827; margin: 14px 0 6px; border-left: 3px solid {{ $accent }}; padding-left: 8px; }
        .meta { background: #fef2f2; border: 1px solid #fecaca; border-radius: 6px; padding: 10px; margin-bottom: 14px; font-size: 10px; }
        .meta p { margin-bottom: 3px; }
        .meta strong { color: {{ $accent }}; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        thead tr { background: {{ $accent }}; color: #fff; }
        thead th { padding: 7px 8px; text-align: left; font-size: 10px; }
        tbody tr:nth-child(even) { background: #f9fafb; }
        tbody td { padding: 6px 8px; font-size: 10px; border-bottom: 1px solid #e5e7eb; }
        tfoot tr { background: #e5e7eb; font-weight: bold; }
        tfoot td { padding: 6px 8px; font-size: 10px; }
        .text-right { text-align: right; }
        .two-col { display: table; width: 100%; margin-bottom: 14px; }
        .two-col .col { display: table-cell; width: 50%; vertical-align: top; padding-right: 8px; }
        .two-col .col:last-child { padding-right: 0; padding-left: 8px; }
        .three-col { display: table; width: 100%; margin-bottom: 14px; }
        .three-col .col { display: table-cell; width: 33%; vertical-align: top; padding-right: 8px; }
        .three-col .col:last-child { padding-right: 0; }
        .badge { display: inline-block; padding: 2px 6px; border-radius: 3px; font-size: 9px; font-weight: bold; }
        .badge-success, .badge-paid  { background: #d1fae5; color: #065f46; }
        .badge-danger   { background: #fee2e2; color: #991b1b; }
        .badge-warning, .badge-unpaid { background: #fef3c7; color: #92400e; }
        .sig-section { margin-top: 40px; }
        .sig-grid { display: table; width: 100%; }
        .sig-col { display: table-cell; width: 33%; text-align: center; padding: 0 10px; }
        .sig-line { border-top: 1px solid #374151; margin-top: 40px; padding-top: 6px; font-size: 10px; color: #374151; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Municipality of Opol — Tourism Office</h1>
        <h2>
            {{ $reportLabel }}
            — {{ $year == 0 ? 'All Time' : ($month > 0 ? \Carbon\Carbon::create($year, $month)->format('F Y') : 'Whole Year ' . $year) }}
        </h2>
        <p>Generated: {{ now()->format('F d, Y h:i A') }} | Prepared by: {{ auth()->user()->full_name }}</p>
    </div>

    {{-- ══════════════════ VISITORS ══════════════════ --}}
    @if($type === 'visitors')
        <div class="summary">
            <div class="stat"><div class="num">{{ number_format($totalVisits) }}</div><div class="lbl">Total Visits</div></div>
            <div class="stat"><div class="num">{{ number_format($uniqueVisitors) }}</div><div class="lbl">Unique Visitors</div></div>
            <div class="stat"><div class="num">{{ $topSpots->count() }}</div><div class="lbl">Spots Visited</div></div>
            <div class="stat"><div class="num">{{ $totalVisits > 0 ? number_format($totalVisits / now()->daysInMonth, 1) : 0 }}</div><div class="lbl">Avg/Day</div></div>
        </div>

        <div class="section-title">Top Visited Spots</div>
        <table>
            <thead><tr><th>#</th><th>Spot Name</th><th>Barangay</th><th class="text-right">Visits</th></tr></thead>
            <tbody>
                @forelse($topSpots as $i => $spot)
                <tr><td>{{ $i + 1 }}</td><td>{{ $spot->name }}</td><td>{{ $spot->barangay }}</td><td class="text-right">{{ number_format($spot->total_visits) }}</td></tr>
                @empty
                <tr><td colspan="4" style="text-align:center;color:#6b7280;">No visits recorded.</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr><td colspan="3">Total</td><td class="text-right">{{ number_format($topSpots->sum('total_visits')) }}</td></tr></tfoot>
        </table>

    {{-- ══════════════════ SPOTS ══════════════════ --}}
    @elseif($type === 'spots')
        @php $periodColLabel = $year == 0 ? 'All Time' : ($month == 0 ? 'This Year' : 'This Period'); @endphp
        <div class="section-title">All Tourist Spots</div>
        <table>
            <thead><tr><th>#</th><th>Spot Name</th><th>Barangay</th><th>Category</th><th class="text-right">{{ $periodColLabel }}</th><th class="text-right">Rating</th></tr></thead>
            <tbody>
                @forelse($spots as $i => $spot)
                <tr>
                    <td>{{ $i + 1 }}</td><td>{{ $spot->name }}</td><td>{{ $spot->barangay }}</td><td>{{ $spot->category ?? '—' }}</td>
                    <td class="text-right">{{ number_format($spot->month_visits) }}</td>
                    <td class="text-right">{{ $spot->average_rating > 0 ? number_format($spot->average_rating, 1) : '—' }}</td>
                </tr>
                @empty
                <tr><td colspan="6" style="text-align:center;color:#6b7280;">No data available.</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr><td colspan="4">Total</td><td class="text-right">{{ number_format($spots->sum('month_visits')) }}</td><td></td></tr></tfoot>
        </table>

    {{-- ══════════════════ DEMOGRAPHICS ══════════════════ --}}
    @elseif($type === 'demographics')
        @php
            $localCount    = $localVsNonLocal->where('type', 'Local')->first()->total ?? 0;
            $nonLocalCount = $localVsNonLocal->where('type', 'Non-Local')->first()->total ?? 0;
            $lnlTotal      = $localCount + $nonLocalCount;
            $sexTotal      = $bySex->sum('total');
        @endphp
        <div class="summary">
            <div class="stat"><div class="num">{{ number_format($totalTourists) }}</div><div class="lbl">Registered Tourists</div></div>
            <div class="stat"><div class="num">{{ number_format($localCount) }}</div><div class="lbl">Local Visitors</div></div>
            <div class="stat"><div class="num">{{ number_format($nonLocalCount) }}</div><div class="lbl">Non-Local Visitors</div></div>
        </div>

        <div class="three-col">
            <div class="col">
                <div class="section-title">Sex Breakdown</div>
                <table><thead><tr><th>Sex</th><th class="text-right">Count</th><th class="text-right">%</th></tr></thead><tbody>
                    @forelse($bySex as $s)<tr><td>{{ ucfirst($s->sex ?? 'Not specified') }}</td><td class="text-right">{{ number_format($s->total) }}</td><td class="text-right">{{ $sexTotal > 0 ? number_format(($s->total / $sexTotal) * 100, 1) : 0 }}%</td></tr>@empty<tr><td colspan="3" style="text-align:center;color:#6b7280;">No data.</td></tr>@endforelse
                </tbody><tfoot><tr><td>Total</td><td class="text-right">{{ number_format($sexTotal) }}</td><td class="text-right">100%</td></tr></tfoot></table>
            </div>
            <div class="col">
                <div class="section-title">Local vs Non-Local</div>
                <table><thead><tr><th>Type</th><th class="text-right">Count</th><th class="text-right">%</th></tr></thead><tbody>
                    @forelse($localVsNonLocal as $l)<tr><td>{{ $l->type }}</td><td class="text-right">{{ number_format($l->total) }}</td><td class="text-right">{{ $lnlTotal > 0 ? number_format(($l->total / $lnlTotal) * 100, 1) : 0 }}%</td></tr>@empty<tr><td colspan="3" style="text-align:center;color:#6b7280;">No data.</td></tr>@endforelse
                </tbody><tfoot><tr><td>Total</td><td class="text-right">{{ number_format($lnlTotal) }}</td><td class="text-right">100%</td></tr></tfoot></table>
            </div>
            <div class="col">
                <div class="section-title">Top Origins</div>
                <table><thead><tr><th>Origin</th><th class="text-right">Count</th></tr></thead><tbody>
                    @forelse($byOrigin as $o)<tr><td>{{ $o->origin }}</td><td class="text-right">{{ number_format($o->total) }}</td></tr>@empty<tr><td colspan="2" style="text-align:center;color:#6b7280;">No data.</td></tr>@endforelse
                </tbody></table>
            </div>
        </div>

    {{-- ══════════════════ BOOKINGS ══════════════════ --}}
    @elseif($type === 'bookings')
        <div class="summary">
            <div class="stat"><div class="num">{{ number_format($totalBookings) }}</div><div class="lbl">Total Bookings</div></div>
            <div class="stat"><div class="num">₱{{ number_format($totalRevenue, 2) }}</div><div class="lbl">Total Revenue</div></div>
            <div class="stat"><div class="num">₱{{ $totalBookings > 0 ? number_format($totalRevenue / $totalBookings, 2) : '0.00' }}</div><div class="lbl">Avg per Booking</div></div>
        </div>

        <div class="two-col">
            <div class="col">
                <div class="section-title">By Status</div>
                <table><thead><tr><th>Status</th><th class="text-right">Count</th><th class="text-right">Revenue</th></tr></thead><tbody>
                    @forelse($byStatus as $s)<tr><td>{{ ucfirst($s->status) }}</td><td class="text-right">{{ number_format($s->total) }}</td><td class="text-right">₱{{ number_format($s->revenue, 2) }}</td></tr>@empty<tr><td colspan="3" style="text-align:center;color:#6b7280;">No data.</td></tr>@endforelse
                </tbody></table>
            </div>
            <div class="col">
                <div class="section-title">Top Tour Guides</div>
                <table><thead><tr><th>Guide</th><th class="text-right">Bookings</th><th class="text-right">Earnings</th></tr></thead><tbody>
                    @forelse($topGuides as $g)<tr><td>{{ $g->full_name }}</td><td class="text-right">{{ number_format($g->total_bookings) }}</td><td class="text-right">₱{{ number_format($g->total_earnings, 2) }}</td></tr>@empty<tr><td colspan="3" style="text-align:center;color:#6b7280;">No data.</td></tr>@endforelse
                </tbody></table>
            </div>
        </div>

        <div class="section-title">All Bookings</div>
        <table>
            <thead><tr><th>Date</th><th>Tourist</th><th>Tour Guide</th><th>Package</th><th class="text-right">Amount</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($bookings as $b)
                <tr>
                    <td>{{ \Carbon\Carbon::parse($b->booking_date)->format('M d, Y') }}</td><td>{{ $b->tourist_name }}</td><td>{{ $b->guide_name }}</td><td>{{ $b->package_name }}</td>
                    <td class="text-right">₱{{ number_format($b->total_price, 2) }}</td>
                    <td><span class="badge badge-{{ $b->status === 'completed' ? 'success' : ($b->status === 'cancelled' ? 'danger' : 'warning') }}">{{ ucfirst($b->status) }}</span></td>
                </tr>
                @empty
                <tr><td colspan="6" style="text-align:center;color:#6b7280;">No bookings for this period.</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr><td colspan="4">Total Revenue</td><td class="text-right">₱{{ number_format($totalRevenue, 2) }}</td><td></td></tr></tfoot>
        </table>

    {{-- ══════════════════ SALARY/EARNINGS — Tour Guides ══════════════════ --}}
    @elseif($type === 'salary')
        <div class="summary">
            <div class="stat"><div class="num">{{ number_format($totalGuides) }}</div><div class="lbl">Guides Paid</div></div>
            <div class="stat"><div class="num">{{ number_format($totalTours) }}</div><div class="lbl">Tours Completed</div></div>
            <div class="stat"><div class="num">₱{{ number_format($totalEarnings, 2) }}</div><div class="lbl">Total Salary/Earnings</div></div>
        </div>

        <div class="section-title">Tour Guides</div>
        <table>
            <thead><tr><th>#</th><th>Tour Guide</th><th class="text-right">Tours Completed</th><th class="text-right">Salary (Packages)</th><th class="text-right">Earning (Custom)</th><th class="text-right">Total</th><th class="text-right">Rating</th></tr></thead>
            <tbody>
                @forelse($guideEarnings as $i => $g)
                <tr>
                    <td>{{ $i + 1 }}</td><td>{{ $g->full_name }}</td>
                    <td class="text-right">{{ number_format($g->tours_completed) }}</td>
                    <td class="text-right">₱{{ number_format($g->salary, 2) }}</td>
                    <td class="text-right">₱{{ number_format($g->earning, 2) }}</td>
                    <td class="text-right">₱{{ number_format($g->total_earnings, 2) }}</td>
                    <td class="text-right">{{ $g->avg_rating > 0 ? number_format($g->avg_rating, 1) : '—' }}</td>
                </tr>
                @empty
                <tr><td colspan="7" style="text-align:center;color:#6b7280;">No completed tours for this period.</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr><td colspan="2">Total</td><td class="text-right">{{ number_format($totalTours) }}</td><td colspan="2" class="text-right">—</td><td class="text-right">₱{{ number_format($totalEarnings, 2) }}</td><td></td></tr></tfoot>
        </table>

        {{-- ══════════════════ SALARY/EARNINGS — Local Providers ══════════════════ --}}
        <div class="summary">
            <div class="stat"><div class="num">{{ number_format($totalProviders ?? 0) }}</div><div class="lbl">Providers Paid</div></div>
            <div class="stat"><div class="num">{{ number_format($totalServices ?? 0) }}</div><div class="lbl">Services Completed</div></div>
            <div class="stat"><div class="num">₱{{ number_format($totalProviderEarning ?? 0, 2) }}</div><div class="lbl">Total Earning</div></div>
        </div>

        <div class="section-title">Local Providers</div>
        <table>
            <thead><tr><th>#</th><th>Provider</th><th class="text-right">Services Completed</th><th class="text-right">Earning</th><th class="text-right">Rating</th></tr></thead>
            <tbody>
                @forelse(($providerEarnings ?? []) as $i => $pr)
                <tr>
                    <td>{{ $i + 1 }}</td><td>{{ $pr->full_name }}</td>
                    <td class="text-right">{{ number_format($pr->services_completed) }}</td>
                    <td class="text-right">₱{{ number_format($pr->earning_total, 2) }}</td>
                    <td class="text-right">{{ $pr->avg_rating > 0 ? number_format($pr->avg_rating, 1) : '—' }}</td>
                </tr>
                @empty
                <tr><td colspan="5" style="text-align:center;color:#6b7280;">No completed services for this period.</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr><td colspan="2">Total</td><td class="text-right">{{ number_format($totalServices ?? 0) }}</td><td class="text-right">₱{{ number_format($totalProviderEarning ?? 0, 2) }}</td><td></td></tr></tfoot>
        </table>

        <div class="sig-section">
            <div class="sig-grid">
                <div class="sig-col"><div class="sig-line">Prepared by<br>Tourism Officer</div></div>
                <div class="sig-col"><div class="sig-line">Reviewed by<br>Department Head</div></div>
                <div class="sig-col"><div class="sig-line">Approved by<br>Mayor / LGU</div></div>
            </div>
        </div>
    @endif
</body>
</html>