<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1a1a1a; }
        .header { text-align: center; padding: 20px 0 10px; border-bottom: 2px solid #0e9f6e; margin-bottom: 16px; }
        .header h1 { font-size: 16px; font-weight: bold; color: #0e9f6e; }
        .header h2 { font-size: 13px; font-weight: normal; color: #374151; margin-top: 4px; }
        .header p  { font-size: 10px; color: #6b7280; margin-top: 4px; }
        .summary { display: flex; gap: 10px; margin-bottom: 16px; }
        .stat { flex: 1; background: #f3f4f6; border-radius: 6px; padding: 10px; text-align: center; }
        .stat .num { font-size: 18px; font-weight: bold; color: #0e9f6e; }
        .stat .lbl { font-size: 9px; color: #6b7280; margin-top: 2px; }
        .section-title { font-size: 12px; font-weight: bold; color: #111827; margin: 14px 0 6px; border-left: 3px solid #0e9f6e; padding-left: 8px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        thead tr { background: #0e9f6e; color: #fff; }
        thead th { padding: 7px 8px; text-align: left; font-size: 10px; }
        tbody tr:nth-child(even) { background: #f9fafb; }
        tbody td { padding: 6px 8px; font-size: 10px; border-bottom: 1px solid #e5e7eb; }
        tfoot tr { background: #e5e7eb; font-weight: bold; }
        tfoot td { padding: 6px 8px; font-size: 10px; }
        .text-right { text-align: right; }
        .three-col { display: table; width: 100%; margin-bottom: 14px; }
        .col { display: table-cell; width: 33%; vertical-align: top; padding-right: 8px; }
        .col:last-child { padding-right: 0; }
        .footer { margin-top: 20px; padding-top: 10px; border-top: 1px solid #e5e7eb; display: flex; justify-content: space-between; font-size: 9px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Municipality of Opol — Tourism Office</h1>
        <h2>Demographics Report — {{ \Carbon\Carbon::create($year, $month)->format('F Y') }}</h2>
        <p>Generated: {{ now()->format('F d, Y h:i A') }} | Prepared by: {{ auth()->user()->full_name }}</p>
    </div>

    @php
        $localCount    = $localVsNonLocal->where('type', 'Local')->first()->total ?? 0;
        $nonLocalCount = $localVsNonLocal->where('type', 'Non-Local')->first()->total ?? 0;
        $lnlTotal      = $localCount + $nonLocalCount;
        $sexTotal      = $bySex->sum('total');
    @endphp

    <div class="summary">
        <div class="stat">
            <div class="num">{{ number_format($totalTourists) }}</div>
            <div class="lbl">Registered Tourists</div>
        </div>
        <div class="stat">
            <div class="num">{{ number_format($localCount) }}</div>
            <div class="lbl">Local Visitors</div>
        </div>
        <div class="stat">
            <div class="num">{{ number_format($nonLocalCount) }}</div>
            <div class="lbl">Non-Local Visitors</div>
        </div>
    </div>

    <div class="three-col">
        <div class="col">
            <div class="section-title">Sex Breakdown</div>
            <table>
                <thead><tr><th>Sex</th><th class="text-right">Count</th><th class="text-right">%</th></tr></thead>
                <tbody>
                    @forelse($bySex as $s)
                    <tr>
                        <td>{{ ucfirst($s->sex ?? 'Not specified') }}</td>
                        <td class="text-right">{{ number_format($s->total) }}</td>
                        <td class="text-right">{{ $sexTotal > 0 ? number_format(($s->total / $sexTotal) * 100, 1) : 0 }}%</td>
                    </tr>
                    @empty
                    <tr><td colspan="3" style="text-align:center;color:#6b7280;">No data.</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr><td>Total</td><td class="text-right">{{ number_format($sexTotal) }}</td><td class="text-right">100%</td></tr>
                </tfoot>
            </table>
        </div>
        <div class="col">
            <div class="section-title">Local vs Non-Local</div>
            <table>
                <thead><tr><th>Type</th><th class="text-right">Count</th><th class="text-right">%</th></tr></thead>
                <tbody>
                    @forelse($localVsNonLocal as $l)
                    <tr>
                        <td>{{ $l->type }}</td>
                        <td class="text-right">{{ number_format($l->total) }}</td>
                        <td class="text-right">{{ $lnlTotal > 0 ? number_format(($l->total / $lnlTotal) * 100, 1) : 0 }}%</td>
                    </tr>
                    @empty
                    <tr><td colspan="3" style="text-align:center;color:#6b7280;">No data.</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr><td>Total</td><td class="text-right">{{ number_format($lnlTotal) }}</td><td class="text-right">100%</td></tr>
                </tfoot>
            </table>
        </div>
        <div class="col">
            <div class="section-title">Top Origins</div>
            <table>
                <thead><tr><th>Origin</th><th class="text-right">Count</th></tr></thead>
                <tbody>
                    @forelse($byOrigin as $o)
                    <tr>
                        <td>{{ $o->origin }}</td>
                        <td class="text-right">{{ number_format($o->total) }}</td>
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
