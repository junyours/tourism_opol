<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; padding: 20px; color: #1a1a1a; background: #fff; }
        .notice { background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; border-radius: 8px; padding: 10px 14px; margin-bottom: 16px; font-size: 13px; }
        .sheet-title { font-size: 15px; font-weight: bold; margin: 20px 0 8px; color: #111827; }
        .sheet-title:first-of-type { margin-top: 0; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; margin-bottom: 10px; }
        thead tr { background: #198754; color: #fff; }
        thead th { padding: 8px 10px; text-align: left; }
        tbody tr:nth-child(even) { background: #f9fafb; }
        tbody td { padding: 7px 10px; border-bottom: 1px solid #e5e7eb; }
    </style>
</head>
<body>
    <div class="notice">
        This workbook will contain one sheet per report type shown below — the actual Excel file will have these exact rows.
    </div>

    @foreach($types as $type)
        @php $s = $sections[$type] ?? ['excelHeadings' => [], 'excelRows' => []]; @endphp
        <div class="sheet-title">{{ $typeLabels[$type] ?? ucfirst($type) }} (sheet)</div>
        <table>
            <thead>
                <tr>
                    @foreach($s['excelHeadings'] as $heading)
                        <th>{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($s['excelRows'] as $row)
                    <tr>
                        @foreach($row as $cell)
                            <td>{{ $cell }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($s['excelHeadings']) }}" style="text-align:center; color:#6b7280; padding:16px;">No data for this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endforeach
</body>
</html>