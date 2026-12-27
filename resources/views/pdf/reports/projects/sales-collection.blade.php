@php
    $pdf = $format === 'pdf';
    $show = fn (array $column, $value) => $column['type'] === 'text' ? $value : number_format((float) $value, 0);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $report['title'] }}</title>
    <style>
        @page { size: A4 landscape; margin: 8mm; }
        * { box-sizing: border-box; font-family: {!! $pdf ? '"DejaVu Sans"' : 'Arial, Helvetica' !!}, sans-serif; }
        body { margin: 0; padding: {{ $pdf ? '0' : '16px' }}; color: #161616; font-size: {{ $pdf ? '8px' : '12px' }}; }
        .head, .table { width: 100%; border-collapse: collapse; }
        .head td { vertical-align: top; padding: 0 0 8px; }
        .name { font-size: 1.6em; font-weight: bold; }
        .muted { color: #5f5f5f; margin-top: 2px; }
        .table th, .table td { border: 1px solid #c9c9c9; padding: 4px; text-align: left; }
        .table th, .table tfoot td { background: #f1f1f1; font-weight: bold; }
        .table .r { text-align: right; }
        .table thead { display: table-header-group; }
        .table tr { page-break-inside: avoid; }
        .scroll { overflow-x: auto; }
        button { height: 44px; padding: 0 20px; margin-bottom: 12px; border: 0; border-radius: 6px; background: #161616; color: #fff; font-size: 14px; }
        @media print { button { display: none; } body { padding: 0; font-size: 10px; } .scroll { overflow: visible; } }
    </style>
</head>
<body>
    @unless ($pdf)<button type="button" onclick="window.print()">Print</button>@endunless
    <table class="head">
        <tr>
            <td>
                <div class="name">{{ $report['meta']['company_name'] }}</div>
                <div class="muted">{{ collect([config('company.address'), config('company.phone')])->filter()->join(', ') }}</div>
            </td>
            <td style="text-align: right">
                <div class="name">{{ $report['title'] }}</div>
                <div>{{ $report['meta']['range_label'] }}</div>
                <div class="muted">{{ $report['meta']['project'] }}</div>
            </td>
        </tr>
    </table>
    <div class="scroll">
        <table class="table">
            <thead>
                <tr>@foreach ($report['columns'] as $column)<th class="{{ $column['align'] === 'right' ? 'r' : '' }}">{{ $column['label'] }}</th>@endforeach</tr>
            </thead>
            <tbody>
                @forelse ($report['rows'] as $row)
                    <tr>@foreach ($report['columns'] as $column)<td class="{{ $column['align'] === 'right' ? 'r' : '' }}">{{ $show($column, $row[$column['key']]) }}</td>@endforeach</tr>
                @empty
                    <tr><td colspan="{{ count($report['columns']) }}">No records in this period.</td></tr>
                @endforelse
            </tbody>
            @if ($report['rows'])
                <tfoot style="display: table-row-group">
                    <tr>@foreach ($report['columns'] as $column)<td class="{{ $column['align'] === 'right' ? 'r' : '' }}">{{ $loop->first ? 'Total' : ($column['total'] ? $show($column, $report['totals'][$column['key']]) : '') }}</td>@endforeach</tr>
                </tfoot>
            @endif
        </table>
    </div>
    <p class="muted">Generated {{ $report['meta']['generated_at'] }} by {{ $report['meta']['generated_by'] }}</p>
</body>
</html>
