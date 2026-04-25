<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1a1a1a; }
        .header { text-align: center; padding: 20px 0 10px; border-bottom: 2px solid #057a55; margin-bottom: 16px; }
        .header h1 { font-size: 16px; font-weight: bold; color: #057a55; }
        .header h2 { font-size: 13px; font-weight: normal; color: #374151; margin-top: 4px; }
        .header p  { font-size: 10px; color: #6b7280; margin-top: 4px; }
        .section-title { font-size: 12px; font-weight: bold; color: #111827; margin: 14px 0 6px; border-left: 3px solid #057a55; padding-left: 8px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        thead tr { background: #057a55; color: #fff; }
        thead th { padding: 7px 8px; text-align: left; font-size: 10px; }
        tbody tr:nth-child(even) { background: #f9fafb; }
        tbody td { padding: 6px 8px; font-size: 10px; border-bottom: 1px solid #e5e7eb; }
        tfoot tr { background: #e5e7eb; font-weight: bold; }
        tfoot td { padding: 6px 8px; font-size: 10px; }
        .text-right { text-align: right; }
        .two-col { display: table; width: 100%; margin-bottom: 14px; }
        .col { display: table-cell; width: 50%; vertical-align: top; padding-right: 8px; }
        .col:last-child { padding-right: 0; padding-left: 8px; }
        .footer { margin-top: 20px; padding-top: 10px; border-top: 1px solid #e5e7eb; display: flex; justify-content: space-between; font-size: 9px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Municipality of Opol — Tourism Office</h1>
        <h2>Spot Performance Report — {{ \Carbon\Carbon::create($year, $month)->format('F Y') }}</h2>
        <p>Generated: {{ now()->format('F d, Y h:i A') }} | Prepared by: {{ auth()->user()->full_name }}</p>
    </div>

    <div class="section-title">All Tourist Spots</div>
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Spot Name</th>
                <th>Barangay</th>
                <th>Category</th>
                <th class="text-right">This Month</th>
                <th class="text-right">All Time</th>
                <th class="text-right">Rating</th>
            </tr>
        </thead>
        <tbody>
            @forelse($spots as $i => $spot)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $spot->name }}</td>
                <td>{{ $spot->barangay }}</td>
                <td>{{ $spot->category ?? '—' }}</td>
                <td class="text-right">{{ number_format($spot->month_visits) }}</td>
                <td class="text-right">{{ number_format($spot->total_visits) }}</td>
                <td class="text-right">{{ $spot->average_rating > 0 ? number_format($spot->average_rating, 1) : '—' }}</td>
            </tr>
            @empty
            <tr><td colspan="7" style="text-align:center;color:#6b7280;">No data available.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4">Total</td>
                <td class="text-right">{{ number_format($spots->sum('month_visits')) }}</td>
                <td class="text-right">{{ number_format($spots->sum('total_visits')) }}</td>
                <td></td>
            </tr>
        </tfoot>
    </table>

    <div class="two-col">
        <div class="col">
            <div class="section-title">Visits by Barangay</div>
            <table>
                <thead><tr><th>Barangay</th><th class="text-right">Visits</th></tr></thead>
                <tbody>
                    @forelse($byBarangay as $b)
                    <tr>
                        <td>{{ $b->barangay }}</td>
                        <td class="text-right">{{ number_format($b->total) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="2" style="text-align:center;color:#6b7280;">No data.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="col">
            <div class="section-title">Visits by Category</div>
            <table>
                <thead><tr><th>Category</th><th class="text-right">Visits</th></tr></thead>
                <tbody>
                    @forelse($byCategory as $c)
                    <tr>
                        <td>{{ $c->category }}</td>
                        <td class="text-right">{{ number_format($c->total) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="2" style="text-align:center;color:#6b7280;">No data.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="footer">
        <span>{{ $title }}</span>
        <span>Opol Tourism Office</span>
        <span>{{ now()->format('F d, Y') }}</span>
    </div>
</body>
</html>
