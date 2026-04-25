<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1a1a1a; }
        .header { text-align: center; padding: 20px 0 10px; border-bottom: 2px solid #dc2626; margin-bottom: 16px; }
        .header h1 { font-size: 16px; font-weight: bold; color: #dc2626; }
        .header h2 { font-size: 13px; font-weight: normal; color: #374151; margin-top: 4px; }
        .header p  { font-size: 10px; color: #6b7280; margin-top: 4px; }
        .summary { display: flex; gap: 10px; margin-bottom: 16px; }
        .stat { flex: 1; background: #f3f4f6; border-radius: 6px; padding: 10px; text-align: center; }
        .stat .num { font-size: 18px; font-weight: bold; color: #dc2626; }
        .stat .lbl { font-size: 9px; color: #6b7280; margin-top: 2px; }
        .section-title { font-size: 12px; font-weight: bold; color: #111827; margin: 14px 0 6px; border-left: 3px solid #dc2626; padding-left: 8px; }
        .meta { background: #fef2f2; border: 1px solid #fecaca; border-radius: 6px; padding: 10px; margin-bottom: 14px; font-size: 10px; }
        .meta p { margin-bottom: 3px; }
        .meta strong { color: #dc2626; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        thead tr { background: #dc2626; color: #fff; }
        thead th { padding: 7px 8px; text-align: left; font-size: 10px; }
        tbody tr:nth-child(even) { background: #f9fafb; }
        tbody td { padding: 6px 8px; font-size: 10px; border-bottom: 1px solid #e5e7eb; }
        tfoot tr { background: #e5e7eb; font-weight: bold; }
        tfoot td { padding: 6px 8px; font-size: 10px; }
        .text-right { text-align: right; }
        .badge { display: inline-block; padding: 2px 6px; border-radius: 3px; font-size: 9px; font-weight: bold; }
        .badge-paid   { background: #d1fae5; color: #065f46; }
        .badge-unpaid { background: #fef3c7; color: #92400e; }
        .sig-section { margin-top: 40px; }
        .sig-grid { display: table; width: 100%; }
        .sig-col { display: table-cell; width: 33%; text-align: center; padding: 0 10px; }
        .sig-line { border-top: 1px solid #374151; margin-top: 40px; padding-top: 6px; font-size: 10px; color: #374151; }
        .footer { margin-top: 20px; padding-top: 10px; border-top: 1px solid #e5e7eb; display: flex; justify-content: space-between; font-size: 9px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Municipality of Opol — Tourism Office</h1>
        <h2>Salary Report — {{ \Carbon\Carbon::create($salaryRequest->year, $salaryRequest->month)->format('F Y') }}</h2>
        <p>Generated: {{ now()->format('F d, Y h:i A') }} | Prepared by: {{ auth()->user()->full_name }}</p>
    </div>

    <div class="summary">
        <div class="stat">
            <div class="num">{{ $salaryRequest->total_guides }}</div>
            <div class="lbl">Tour Guides</div>
        </div>
        <div class="stat">
            <div class="num">₱{{ number_format($salaryRequest->total_amount, 2) }}</div>
            <div class="lbl">Total Amount</div>
        </div>
        <div class="stat">
            <div class="num">{{ $salaryRequest->items->where('is_paid', true)->count() }}/{{ $salaryRequest->items->count() }}</div>
            <div class="lbl">Guides Paid</div>
        </div>
        <div class="stat">
            <div class="num">{{ ucfirst($salaryRequest->status) }}</div>
            <div class="lbl">Status</div>
        </div>
    </div>

    <div class="meta">
        <p><strong>Period:</strong> {{ \Carbon\Carbon::create($salaryRequest->year, $salaryRequest->month)->format('F Y') }}</p>
        <p><strong>Status:</strong> {{ ucfirst($salaryRequest->status) }}</p>
        @if($salaryRequest->submitted_at)
        <p><strong>Submitted to LGU:</strong> {{ \Carbon\Carbon::parse($salaryRequest->submitted_at)->format('F d, Y') }}</p>
        @endif
        @if($salaryRequest->received_at)
        <p><strong>Money Received:</strong> {{ \Carbon\Carbon::parse($salaryRequest->received_at)->format('F d, Y') }}</p>
        @endif
        @if($salaryRequest->notes)
        <p><strong>Notes:</strong> {{ $salaryRequest->notes }}</p>
        @endif
    </div>

    <div class="section-title">Tour Guide Breakdown</div>
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Tour Guide</th>
                <th class="text-right">Tours Completed</th>
                <th class="text-right">Earnings</th>
                <th>Payment</th>
                <th>Paid Date</th>
            </tr>
        </thead>
        <tbody>
            @foreach($salaryRequest->items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $item->tourGuide->full_name ?? '—' }}</td>
                <td class="text-right">{{ $item->total_packages }}</td>
                <td class="text-right">₱{{ number_format($item->total_earnings, 2) }}</td>
                <td>
                    <span class="badge {{ $item->is_paid ? 'badge-paid' : 'badge-unpaid' }}">
                        {{ $item->is_paid ? 'Paid' : 'Unpaid' }}
                    </span>
                </td>
                <td>{{ $item->paid_at ? \Carbon\Carbon::parse($item->paid_at)->format('M d, Y') : '—' }}</td>
            </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">Total</td>
                <td class="text-right">{{ $salaryRequest->items->sum('total_packages') }}</td>
                <td class="text-right">₱{{ number_format($salaryRequest->total_amount, 2) }}</td>
                <td colspan="2">{{ $salaryRequest->items->where('is_paid', true)->count() }}/{{ $salaryRequest->items->count() }} paid</td>
            </tr>
        </tfoot>
    </table>

    <div class="sig-section">
        <div class="sig-grid">
            <div class="sig-col">
                <div class="sig-line">Prepared by<br>Tourism Officer</div>
            </div>
            <div class="sig-col">
                <div class="sig-line">Reviewed by<br>Department Head</div>
            </div>
            <div class="sig-col">
                <div class="sig-line">Approved by<br>Mayor / LGU</div>
            </div>
        </div>
    </div>

    <div class="footer">
        <span>{{ $title }}</span>
        <span>Opol Tourism Office</span>
        <span>{{ now()->format('F d, Y') }}</span>
    </div>
</body>
</html>
