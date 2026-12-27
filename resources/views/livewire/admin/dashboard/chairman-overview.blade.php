@php
    $money = fn ($value) => number_format((float) $value, 0);
    $report = fn (array $query = []) => route('admin.reports.projects.sales-collection', $query);
@endphp

<div class="space-y-6">
    @if ($canSales)
        {{-- Each card opens the list behind its number --}}
        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ([
                ['Collected today', $money($today['collected']), $today['payments'].' '.str('payment')->plural($today['payments']), ['view' => 'collections', 'period' => 'today'], 'text-emerald-700'],
                ['Collected this month', $money($month['collected']), $month['payments'].' '.str('payment')->plural($month['payments']), ['view' => 'collections', 'period' => 'month'], 'text-emerald-700'],
                ['Due now', $money($today['due']), 'Unpaid until today', ['view' => 'dues', 'period' => 'today'], $today['due'] > 0 ? 'text-red-700' : 'text-gray-900'],
                ['Sold this month', $month['sold'], str('unit')->plural($month['sold']), ['view' => 'sales', 'period' => 'month'], 'text-gray-900'],
            ] as [$label, $value, $note, $query, $color])
                <a href="{{ $report($query) }}" wire:navigate class="block rounded-2xl border border-gray-200 bg-white px-4 py-3 shadow-sm transition hover:border-gray-300 hover:bg-gray-50 sm:px-5 sm:py-4">
                    <p class="text-xs font-medium text-gray-500">{{ $label }}</p>
                    <p class="mt-1.5 break-words text-lg font-bold leading-tight sm:text-2xl {{ $color }}">{{ $value }}</p>
                    <p class="mt-1 flex items-center justify-between text-xs text-gray-500"><span>{{ $note }}</span><span aria-hidden="true">›</span></p>
                </a>
            @endforeach
        </div>

        <section class="rounded-2xl border border-gray-200 bg-white shadow-sm">
            <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-4 sm:px-5">
                <h2 class="py-4 text-base font-semibold text-gray-900">Projects</h2>
                <a href="{{ $report() }}" wire:navigate class="inline-flex min-h-11 items-center text-sm font-medium text-indigo-600 hover:text-indigo-800">Full report ›</a>
            </div>
            <div class="grid grid-cols-1 gap-3 p-3 sm:p-4 lg:grid-cols-2">
                @forelse (array_slice($projects, 0, 6) as $project)
                    <a href="{{ $report(['project' => $project['project_id'] ?: null]) }}" wire:navigate class="block rounded-xl border border-gray-200 p-4 transition hover:border-gray-300 hover:bg-gray-50">
                        @include('livewire.admin.reports.projects.partials.project-summary', ['project' => $project, 'periodLabel' => 'this month'])
                    </a>
                @empty
                    <p class="px-2 py-8 text-center text-sm text-gray-500 lg:col-span-2">No projects yet.</p>
                @endforelse
            </div>
            @if (count($projects) > 6)
                <p class="px-4 pb-4 text-sm text-gray-500 sm:px-5">Showing 6 of {{ count($projects) }} projects.</p>
            @endif
        </section>
    @endif

    <div class="grid grid-cols-1 gap-6 empty:hidden lg:grid-cols-2">
        @if ($cashFlow)
            @php $top = max(1, ...array_column($cashFlow, 'in'), ...array_column($cashFlow, 'out')); @endphp
            <section x-data="{ months: @js($cashFlow), at: {{ count($cashFlow) - 1 }}, money: value => Math.round(value).toLocaleString('en-US') }"
                class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5">
                <h2 class="text-base font-semibold text-gray-900">Money in and out</h2>
                <p class="text-xs text-gray-500">Cash and bank, last 6 months. Tap a month to see it.</p>

                <div class="mt-4" aria-live="polite">
                    <p class="text-sm font-medium text-gray-700" x-text="months[at].name">{{ end($cashFlow)['name'] }}</p>
                    <dl class="mt-1 grid grid-cols-2 gap-3">
                        <div><dt class="flex items-center gap-1.5 text-xs text-gray-500"><span class="h-2.5 w-2.5 rounded-sm bg-[#257de0]"></span>Money in</dt><dd class="text-lg font-bold text-gray-900" x-text="money(months[at].in)">{{ $money(end($cashFlow)['in']) }}</dd></div>
                        <div><dt class="flex items-center gap-1.5 text-xs text-gray-500"><span class="h-2.5 w-2.5 rounded-sm bg-[#f47230]"></span>Money out</dt><dd class="text-lg font-bold text-gray-900" x-text="money(months[at].out)">{{ $money(end($cashFlow)['out']) }}</dd></div>
                    </dl>
                </div>

                <div class="mt-4 grid grid-cols-[repeat(6,minmax(0,1fr))]">
                    @foreach ($cashFlow as $i => $m)
                        <button type="button" @click="at = {{ $i }}" @mouseenter="at = {{ $i }}" @focus="at = {{ $i }}" :aria-pressed="at === {{ $i }}"
                            aria-label="{{ $m['name'] }}: in {{ $money($m['in']) }}, out {{ $money($m['out']) }}" class="group block">
                            <span class="flex h-36 items-end justify-center gap-0.5 border-b border-gray-300 px-1.5 transition" :class="at === {{ $i }} && 'bg-gray-100'">
                                <span class="w-full max-w-5 rounded-t bg-[#257de0]" style="height: {{ $m['in'] > 0 ? max(2, round($m['in'] / $top * 100, 1)) : 0 }}%"></span>
                                <span class="w-full max-w-5 rounded-t bg-[#f47230]" style="height: {{ $m['out'] > 0 ? max(2, round($m['out'] / $top * 100, 1)) : 0 }}%"></span>
                            </span>
                            <span class="block py-2 text-center text-xs" :class="at === {{ $i }} ? 'font-semibold text-gray-900' : 'text-gray-500'">{{ $m['label'] }}</span>
                        </button>
                    @endforeach
                </div>
                <a href="{{ route('admin.reports.finance.daily-statement') }}" wire:navigate class="inline-flex min-h-11 items-center text-sm font-medium text-indigo-600 hover:text-indigo-800">Daily cash &amp; bank ›</a>
            </section>
        @endif

        @if ($overdueClients->isNotEmpty())
            <section class="rounded-2xl border border-gray-200 bg-white shadow-sm">
                <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-4 sm:px-5">
                    <h2 class="py-4 text-base font-semibold text-gray-900">Clients with the most overdue</h2>
                    @if ($canSales)
                        <a href="{{ $report(['view' => 'dues', 'period' => 'today']) }}" wire:navigate class="inline-flex min-h-11 shrink-0 items-center text-sm font-medium text-indigo-600 hover:text-indigo-800">See all ›</a>
                    @endif
                </div>
                <ul class="divide-y divide-gray-100 px-4 sm:px-5">
                    @foreach ($overdueClients as $client)
                        <li class="flex items-center justify-between gap-3 py-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-gray-900">{{ $client->name }}</p>
                                <p class="text-xs text-gray-500">{{ $client->payments }} {{ str('payment')->plural($client->payments) }}, since {{ \Carbon\Carbon::parse($client->oldest)->format('d M Y') }}</p>
                                @if ($client->phone)
                                    <a href="tel:{{ $client->phone }}" class="inline-flex min-h-9 items-center text-sm text-indigo-600">{{ $client->phone }}</a>
                                @endif
                            </div>
                            <p class="shrink-0 text-base font-bold text-red-700">{{ $money($client->amount) }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    @if ($reports)
        <section>
            <div class="mb-1 flex items-center justify-between gap-3">
                <h2 class="text-base font-semibold text-gray-900">Reports</h2>
                @can('reports.hub.view')
                    <a href="{{ route('admin.reports.index') }}" wire:navigate class="inline-flex min-h-11 items-center text-sm font-medium text-indigo-600 hover:text-indigo-800">All reports ›</a>
                @endcan
            </div>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-3">
                @foreach ($reports as [$label, $route])
                    <a href="{{ route($route) }}" wire:navigate class="flex min-h-14 items-center justify-between gap-2 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm font-medium text-gray-800 shadow-sm transition hover:border-gray-300 hover:bg-gray-50">
                        <span>{{ $label }}</span><span class="text-gray-400" aria-hidden="true">›</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
</div>
