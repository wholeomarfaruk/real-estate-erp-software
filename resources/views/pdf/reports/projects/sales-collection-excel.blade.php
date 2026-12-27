@php
    // Text cells are marked as text so Excel keeps phone numbers and never runs a value as a formula.
    $text = "mso-number-format:'\@'";
@endphp
<html><head><meta charset="utf-8"></head><body>
<table border="1">
    <tr><th colspan="{{ count($report['columns']) }}">{{ $report['meta']['company_name'] }} - {{ $report['title'] }}</th></tr>
    <tr><td colspan="{{ count($report['columns']) }}">{{ $report['meta']['range_label'] }}, {{ $report['meta']['project'] }}</td></tr>
    <tr>@foreach ($report['columns'] as $column)<th>{{ $column['label'] }}</th>@endforeach</tr>
    @foreach ($report['rows'] as $row)
        <tr>@foreach ($report['columns'] as $column)@if ($column['type'] === 'text')<td style="{!! $text !!}">{{ $row[$column['key']] }}</td>@else<td>{{ round((float) $row[$column['key']], 2) }}</td>@endif @endforeach</tr>
    @endforeach
    @if ($report['rows'])
        <tr>@foreach ($report['columns'] as $column)<th>{{ $loop->first ? 'Total' : ($column['total'] ? round($report['totals'][$column['key']], 2) : '') }}</th>@endforeach</tr>
    @endif
</table>
</body></html>
