<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1a1a1a; }
        .header { text-align: center; padding: 20px 0 10px; border-bottom: 2px solid #1a56db; margin-bottom: 16px; }
        .header h1 { font-size: 16px; font-weight: bold; color: #1a56db; }
        .header h2 { font-size: 13px; font-weight: normal; color: #374151; margin-top: 4px; }
        .header p  { font-size: 10px; color: #6b7280; margin-top: 4px; }
        .summary { display: flex; gap: 10px; margin-bottom: 16px; }
        .stat { flex: 1; background: #f3f4f6; border-radius: 6px; padding: 10px; text-align: center; }
        .stat .num { font-size: 20px; font-weight: bold; color: #1a56db; }
        .stat .lbl { font-size: 9px; color: #6b7280; margin-top: 2px; }
        .section-title { font-size: 12px; font-weight: bold; color: #111827; margin: 14px 0 6px; border-left: 3px solid #1a56db; padding-left: 8px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        thead tr { background: #1a56db; color: #fff; }
        thead th { padding: 7px 8px; text-align: left; font-size: 10px; }
        tbody tr:nth-child(even) { background: #f9fafb; }
        tbody td { padding: 6px 8px; font-size: 10px; border-bottom: 1px solid #e5e7eb; }
        tfoot tr { background: #e5e7eb; font-weight: bold; }
        tfoot td { padding: 6px 8px; font-size: 10px; }
        .text-right { text-align: right; }
        .footer { margin-top: 20px; padding-top: 10px; border-top: 1px solid #e5e7eb; display: flex; justify-content: space-between; font-size: 9px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Municipality of Opol — Tourism Office</h1>
        <h2>Visitor Report — {{ \Carbon\Carbon::create($year, $month)->format('F Y') }}</h2>
        <p>Generated: {{ now()->format('F d, Y h:i A') }} | Prepared by: {{ auth()->user()->full_name }}</p>
    </div>

    <div class="summary">
        <div class="stat">
            <div class="num">{{ number_format($totalVisits) }}</div>
            <div class="lbl">Total Visits</div>
        </div>
        <div class="stat">
            <div class="num">{{ number_format($uniqueVisitors) }}</div>
            <div class="lbl">Unique Visitors</div>
        </div>
        <div class="stat">
            <div class="num">{{ $topSpots->count() }}</div>
            <div class="lbl">Spots Visited</div>
        </div>
        <div class="stat">
            <div class="num">{{ $totalVisits > 0 ? number_format($totalVisits / now()->daysInMonth, 1) : 0 }}</div>
            <div class="lbl">Avg/Day</div>
        </div>
    </div>

    <div class="section-title">Top Visited Spots</div>
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Spot Name</th>
                <th>Barangay</th>
                <th class="text-right">Visits</th>
            </tr>
        </thead>
        <tbody>
            @forelse($topSpots as $i => $spot)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $spot->name }}</td>
                <td>{{ $spot->barangay }}</td>
                <td class="text-right">{{ number_format($spot->total_visits) }}</td>
            </tr>
            @empty
            <tr><td colspan="4" style="text-align:center;color:#6b7280;">No visits recorded.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3">Total</td>
                <td class="text-right">{{ number_format($topSpots->sum('total_visits')) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="section-title">Check-in Methods</div>
    <table>
        <thead>
            <tr>
                <th>Method</th>
                <th class="text-right">Count</th>
                <th class="text-right">Percentage</th>
            </tr>
        </thead>
        <tbody>
            @foreach($checkInMethods as $method)
            <tr>
                <td>{{ ucwords(str_replace('_', ' ', $method->check_in_method ?? 'Unknown')) }}</td>
                <td class="text-right">{{ number_format($method->total) }}</td>
                <td class="text-right">{{ $totalVisits > 0 ? number_format(($method->total / $totalVisits) * 100, 1) : 0 }}%</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="section-title">Monthly Trend — {{ $year }}</div>
    <table>
        <thead>
            <tr>
                <th>Month</th>
                <th class="text-right">Total Visits</th>
            </tr>
        </thead>
        <tbody>
            @foreach($monthlyVisits as $mv)
            <tr>
                <td>{{ \Carbon\Carbon::create($year, $mv->month)->format('F') }}</td>
                <td class="text-right">{{ number_format($mv->total) }}</td>
            </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td>Total</td>
                <td class="text-right">{{ number_format($monthlyVisits->sum('total')) }}</td>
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
