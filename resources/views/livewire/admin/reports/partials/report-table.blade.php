{{-- $report: columns, rows and footer of a table report --}}
<div class="overflow-hidden rounded-xl border border-gray-200 bg-white">
    <div class="overflow-x-auto">
        <table class="min-w-full border-collapse">
            <thead class="bg-gray-50">
                <tr>
                    @foreach ($report['columns'] as $column)
                        <th class="border-b border-gray-200 px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 {{ ($column['align'] ?? 'left') === 'right' ? 'text-right' : '' }}">
                            {{ $column['label'] }}
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($report['rows'] as $row)
                    <tr class="border-b border-gray-100 {{ $row['__row_class'] ?? '' }}">
                        @foreach ($report['columns'] as $column)
                            <td class="px-4 py-3 text-sm text-gray-700 {{ ($column['align'] ?? 'left') === 'right' ? 'text-right whitespace-nowrap' : '' }}">
                                {{ $row[$column['key']] ?? '-' }}
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($report['columns']) }}" class="px-4 py-10 text-center text-sm text-gray-500">
                            No report data found for the selected filters.
                        </td>
                    </tr>
                @endforelse
            </tbody>

            @if (! empty($report['footer']))
                <tfoot class="bg-gray-50">
                    <tr>
                        @foreach ($report['columns'] as $column)
                            <td class="border-t border-gray-200 px-4 py-3 text-sm font-semibold text-gray-900 {{ ($column['align'] ?? 'left') === 'right' ? 'text-right' : '' }}">
                                {{ $report['footer'][$column['key']] ?? '' }}
                            </td>
                        @endforeach
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>
