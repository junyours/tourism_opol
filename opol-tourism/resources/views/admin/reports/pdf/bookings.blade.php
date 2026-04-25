<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1a1a1a; }
        .header { text-align: center; padding: 20px 0 10px; border-bottom: 2px solid #d97706; margin-bottom: 16px; }
        .header h1 { font-size: 16px; font-weight: bold; color: #d97706; }
        .header h2 { font-size: 13px; font-weight: normal; color: #374151; margin-top: 4px; }
        .header p  { font-size: 10px; color: #6b7280; margin-top: 4px; }
        .summary { display: flex; gap: 10px; margin-bottom: 16px; }
        .stat { flex: 1; background: #f3f4f6; border-radius: 6px; padding: 10px; text-align: center; }
        .stat .num { font-size: 18px; font-weight: bold; color: #d97706; }
        .stat .lbl { font-size: 9px; color: #6b7280; margin-top: 2px; }
        .section-title { font-size: 12px; font-weight: bold; color: #111827; margin: 14px 0 6px; border-left: 3px solid #d97706; padding-left: 8px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        thead tr { background: #d97706; color: #fff; }
        thead th { padding: 7px 8px; text-align: left; font-size: 10px; }
        tbody tr:nth-child(even) { background: #f9fafb; }
        tbody td { padding: 6px 8px; font-size: 10px; border-bottom: 1px solid #e5e7eb; }
        tfoot tr { background: #e5e7eb; font-weight: bold; }
        tfoot td { padding: 6px 8px; font-size: 10px; }
        .text-right { text-align: right; }
        .two-col { display: table; width: 100%; margin-bottom: 14px; }
        .col { display: table-cell; width: 50%; vertical-align: top; padding-right: 8px; }
        .col:last-child { padding-right: 0; padding-left: 8px; }
        .badge { display: inline-block; padding: 2px 6px; border-radius: 3px; font-size: 9px; font-weight: bold; }
        .badge-success  { background: #d1fae5; color: #065f46; }
        .badge-danger   { background: #fee2e2; color: #991b1b; }
        .badge-warning  { background: #fef3c7; color: #92400e; }
        .footer { margin-top: 20px; padding-top: 10px; border-top: 1px solid #e5e7eb; display: flex; justify-content: space-between; font-size: 9px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Municipality of Opol — Tourism Office</h1>
        <h2>Bookings Report — {{ \Carbon\Carbon::create($year, $month)->format('F Y') }}</h2>
        <p>Generated: {{ now()->format('F d, Y h:i A') }} | Prepared by: {{ auth()->user()->full_name }}</p>
    </div>

    <div class="summary">
        <div class="stat">
            <div class="num">{{ number_format($totalBookings) }}</div>
            <div class="lbl">Total Bookings</div>
        </div>
        <div class="stat">
            <div class="num">₱{{ number_format($totalRevenue, 2) }}</div>
            <div class="lbl">Total Revenue</div>
        </div>
        <div class="stat">
            <div class="num">₱{{ $totalBookings > 0 ? number_format($totalRevenue / $totalBookings, 2) : '0.00' }}</div>
            <div class="lbl">Avg per Booking</div>
        </div>
    </div>

    <div class="two-col">
        <div class="col">
            <div class="section-title">By Status</div>
            <table>
                <thead><tr><th>Status</th><th class="text-right">Count</th><th class="text-right">Revenue</th></tr></thead>
                <tbody>
                    @forelse($byStatus as $s)
                    <tr>
                        <td>{{ ucfirst($s->status) }}</td>
                        <td class="text-right">{{ number_format($s->total) }}</td>
                        <td class="text-right">₱{{ number_format($s->revenue, 2) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="3" style="text-align:center;color:#6b7280;">No data.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="col">
            <div class="section-title">Top Tour Guides</div>
            <table>
                <thead><tr><th>Guide</th><th class="text-right">Bookings</th><th class="text-right">Earnings</th></tr></thead>
                <tbody>
                    @forelse($topGuides as $g)
                    <tr>
                        <td>{{ $g->full_name }}</td>
                        <td class="text-right">{{ number_format($g->total_bookings) }}</td>
                        <td class="text-right">₱{{ number_format($g->total_earnings, 2) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="3" style="text-align:center;color:#6b7280;">No data.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="section-title">All Bookings</div>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Tourist</th>
                <th>Tour Guide</th>
                <th>Package</th>
                <th class="text-right">Amount</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($bookings as $b)
            <tr>
                <td>{{ \Carbon\Carbon::parse($b->booking_date)->format('M d, Y') }}</td>
                <td>{{ $b->tourist_name }}</td>
                <td>{{ $b->guide_name }}</td>
                <td>{{ $b->package_name }}</td>
                <td class="text-right">₱{{ number_format($b->total_price, 2) }}</td>
                <td>
                    <span class="badge badge-{{ $b->status === 'completed' ? 'success' : ($b->status === 'cancelled' ? 'danger' : 'warning') }}">
                        {{ ucfirst($b->status) }}
                    </span>
                </td>
            </tr>
            @empty
            <tr><td colspan="6" style="text-align:center;color:#6b7280;">No bookings for this period.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4">Total Revenue</td>
                <td class="text-right">₱{{ number_format($totalRevenue, 2) }}</td>
                <td></td>
            </tr>
        </tfoot>
    </table>

    <div class="footer">
        <span>{{ $title }}</span>
        <span>Opol Tourism Office</span>
        <span>{{ now()->format('F d, Y') }}</span>
    </div>
</body>
</html>
