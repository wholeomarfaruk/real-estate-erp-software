@php
    use App\Services\Reports\Projects\SalesCollectionService as Report;
    $money = fn ($value) => number_format((float) $value, 0);
    $rows = $report['rows'];
    $shown = array_slice($rows, 0, $limit);
    $field = 'h-11 w-full rounded-lg border border-gray-300 bg-white px-3 text-base text-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 sm:text-sm';
@endphp

<div x-data x-init="$store.pageName = { name: 'Sales & Collection', slug: 'reports' }" class="space-y-4 sm:space-y-6">
    <div>
        <h1 class="text-xl font-bold text-gray-900 sm:text-2xl">Project Sales &amp; Collection</h1>
        <p class="mt-1 text-sm text-gray-500">{{ $rangeLabel }}</p>
    </div>

    {{-- Filters --}}
    <div class="space-y-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
        <div class="flex flex-wrap gap-2" role="group" aria-label="Period">
            @foreach (Report::PERIODS as $key => $label)
                <button type="button" wire:click="$set('period', '{{ $key }}')" aria-pressed="{{ $period === $key ? 'true' : 'false' }}"
                    class="h-11 rounded-lg border px-3.5 text-sm font-medium transition {{ $period === $key ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' }}">{{ $label }}</button>
            @endforeach
        </div>
        <div class="grid grid-cols-2 gap-3 sm:max-w-2xl sm:grid-cols-3">
            @if ($period === 'custom')
                <label class="block text-xs font-medium text-gray-600">From<input type="date" wire:model.live="from" class="mt-1 {{ $field }}"></label>
                <label class="block text-xs font-medium text-gray-600">To<input type="date" wire:model.live="to" class="mt-1 {{ $field }}"></label>
            @endif
            <label class="col-span-2 block text-xs font-medium text-gray-600 sm:col-span-1">Project
                <x-searchable-select>
                    <select wire:model.live="projectId" class="mt-1 {{ $field }}">
                        <option value="">All projects</option>
                        @foreach ($projects as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </x-searchable-select>
            </label>
        </div>
    </div>

    {{-- Summary: tap a number to see its list --}}
    <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        @foreach ([
            ['collections', 'Collected', $money($summary['collected']), $summary['payments'].' '.str('payment')->plural($summary['payments']), 'text-emerald-700'],
            ['dues', 'Due', $money($summary['due']), 'Until '.$dueUntil->format('d M Y'), $summary['due'] > 0 ? 'text-red-700' : 'text-gray-900'],
            ['sales', 'Units sold', $summary['sold'], 'In this period', 'text-gray-900'],
            ['projects', 'Still to receive', $money($summary['remaining']), 'Of '.$money($summary['value']).' total', 'text-gray-900'],
        ] as [$key, $label, $value, $note, $color])
            <button type="button" wire:click="$set('view', '{{ $key }}')" class="rounded-2xl border border-gray-200 bg-white px-4 py-3 text-left shadow-sm transition hover:bg-gray-50 sm:px-5 sm:py-4">
                <span class="block text-xs font-medium text-gray-500">{{ $label }}</span>
                <span class="mt-1.5 block break-words text-lg font-bold leading-tight sm:text-2xl {{ $color }}">{{ $value }}</span>
                <span class="mt-1 block text-xs text-gray-500">{{ $note }}</span>
            </button>
        @endforeach
    </div>

    <div class="rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div class="grid grid-cols-[repeat(4,minmax(0,1fr))] border-b border-gray-200 sm:flex sm:px-3" role="tablist">
            @foreach (Report::VIEWS as $key => $label)
                <button type="button" role="tab" wire:click="$set('view', '{{ $key }}')" aria-selected="{{ $view === $key ? 'true' : 'false' }}"
                    class="-mb-px h-12 border-b-2 px-1 text-sm font-medium sm:px-4 {{ $view === $key ? 'border-indigo-600 text-indigo-700' : 'border-transparent text-gray-500 hover:text-gray-800' }}">{{ $label }}</button>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <p class="text-sm text-gray-600">
                {{ count($rows) }} {{ str('record')->plural(count($rows)) }}@if (isset($report['totals']['amount'])), total <span class="font-semibold text-gray-900">{{ $money($report['totals']['amount']) }}</span>{{ $view === 'sales' ? ' remaining' : '' }}@endif
            </p>
            @can('reports.finance.export')
                <div class="grid w-full grid-cols-[repeat(3,minmax(0,1fr))] gap-2 sm:flex sm:w-auto">
                    @foreach (['print' => 'Print', 'pdf' => 'PDF', 'excel' => 'Excel'] as $format => $label)
                        <a href="{{ $exportUrl($format) }}" @if ($format === 'print') target="_blank" @endif class="inline-flex h-11 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ $label }}</a>
                    @endforeach
                </div>
            @endcan
        </div>

        <div wire:loading.class="opacity-50" class="transition-opacity">
            @if (! $rows)
                <p class="border-t border-gray-100 px-5 py-12 text-center text-sm text-gray-500">
                    {{ ['projects' => 'No projects yet.', 'collections' => 'No payments in this period.', 'dues' => 'Nothing is due in this period.', 'sales' => 'No sales in this period.'][$view] ?? 'Nothing to show.' }}
                </p>
            @elseif ($view === 'projects')
                <div class="grid grid-cols-1 gap-3 border-t border-gray-100 p-3 sm:p-4 lg:grid-cols-2">
                    @foreach ($shown as $project)
                        <div wire:key="project-{{ $project['project_id'] }}" class="rounded-xl border border-gray-200 p-4">
                            @include('livewire.admin.reports.projects.partials.project-summary', ['project' => $project, 'periodLabel' => 'in period'])
                            <p class="mt-3 flex justify-between text-sm"><span class="text-gray-600">Due until {{ $dueUntil->format('d M Y') }}</span><span class="font-semibold {{ $project['due'] > 0 ? 'text-red-700' : 'text-gray-900' }}">{{ $money($project['due']) }}</span></p>
                            @if ($project['project_id'])
                                <button type="button" wire:click="openProject({{ $project['project_id'] }})" class="mt-3 h-11 w-full rounded-lg border border-gray-300 text-sm font-medium text-gray-700 hover:bg-gray-50">See its collections</button>
                            @endif
                        </div>
                    @endforeach
                </div>
            @else
                {{-- Phones: one card per record --}}
                <ul class="divide-y divide-gray-100 border-t border-gray-100 md:hidden">
                    @foreach ($shown as $row)
                        <li class="flex items-start justify-between gap-3 px-4 py-3">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-gray-900">{{ $row['client'] }}</p>
                                <p class="text-sm text-gray-600">{{ $row['project'] }}, {{ $row['unit'] }}</p>
                                <p class="text-xs text-gray-500">{{ $row['date'] }} · {{ $row['for'] ?? $row['type'] }}{{ isset($row['method']) ? ' · '.$row['method'] : '' }}</p>
                                @if ($view === 'dues' && $row['phone'] !== '—')
                                    <a href="tel:{{ $row['phone'] }}" class="inline-flex min-h-9 items-center text-sm text-indigo-600">{{ $row['phone'] }}</a>
                                @endif
                            </div>
                            <div class="shrink-0 text-right">
                                <p class="text-base font-bold text-gray-900">{{ $money($view === 'sales' ? $row['value'] : $row['amount']) }}</p>
                                @if ($view === 'sales')
                                    <p class="text-xs text-gray-500">{{ $money($row['amount']) }} left</p>
                                @elseif ($view === 'dues' && $row['late'])
                                    <p class="text-xs font-medium text-red-700">{{ $row['late'] }} {{ str('day')->plural($row['late']) }} late</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
                <div class="hidden overflow-x-auto border-t border-gray-100 md:block">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-xs text-gray-500">
                            <tr>
                                @foreach ($report['columns'] as $column)
                                    <th class="px-4 py-3 font-medium {{ $column['align'] === 'right' ? 'text-right' : 'text-left' }}">{{ $column['label'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-gray-700">
                            @foreach ($shown as $row)
                                <tr class="hover:bg-gray-50">
                                    @foreach ($report['columns'] as $column)
                                        <td class="px-4 py-3 {{ $column['align'] === 'right' ? 'whitespace-nowrap text-right tabular-nums' : ($loop->first ? 'whitespace-nowrap' : '') }}">{{ $column['type'] === 'text' ? $row[$column['key']] : $money($row[$column['key']]) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if (count($rows) > count($shown))
                <div class="border-t border-gray-100 p-4">
                    <button type="button" wire:click="showMore" class="h-11 w-full rounded-lg border border-gray-300 text-sm font-medium text-gray-700 hover:bg-gray-50">Show more ({{ count($rows) - count($shown) }} left)</button>
                </div>
            @endif
        </div>
    </div>
</div>
