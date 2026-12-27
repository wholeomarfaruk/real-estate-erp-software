{{-- One project's status, units and money. Needs $project (a row of SalesCollectionService) and $periodLabel. --}}
<div class="flex items-start justify-between gap-3">
    <div class="min-w-0">
        <p class="text-base font-semibold text-gray-900">{{ $project['name'] }}</p>
        <p class="text-xs text-gray-500">Handover {{ $project['handover'] }}</p>
    </div>
    <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-medium {{ $project['badge'] }}">{{ $project['status'] }}</span>
</div>

@foreach ([
    ['Work done', $project['progress'].'%', $project['progress']],
    ['Units sold', $project['sold'].' of '.$project['units'], $project['units'] ? $project['sold'] / $project['units'] * 100 : 0],
] as [$label, $text, $percent])
    <div class="mt-3">
        <div class="flex justify-between text-sm"><span class="text-gray-600">{{ $label }}</span><span class="font-medium text-gray-900">{{ $text }}</span></div>
        <div class="mt-1 h-2 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-[#257de0]" style="width: {{ min(100, max(0, round($percent))) }}%"></div></div>
    </div>
@endforeach
<p class="mt-1.5 text-xs text-gray-500">{{ $project['available'] }} available{{ $project['rented'] ? ', '.$project['rented'].' rented' : '' }}</p>

<dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 border-t border-gray-100 pt-3 text-sm">
    @foreach ([
        ['Total value', $project['value'], 'text-gray-900'],
        ['Received', $project['received'], 'text-gray-900'],
        ['Collected '.$periodLabel, $project['collected'], 'text-emerald-700'],
        ['Still to receive', $project['remaining'], 'text-gray-900'],
    ] as [$label, $value, $color])
        <div class="min-w-0"><dt class="text-xs text-gray-500">{{ $label }}</dt><dd class="break-words font-semibold {{ $color }}">{{ number_format($value, 0) }}</dd></div>
    @endforeach
</dl>
