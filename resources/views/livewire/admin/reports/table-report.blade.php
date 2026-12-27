<div x-data x-init="$store.pageName = { name: @js($table['title']), slug: 'reports' }">
    <div class="space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-gray-500">{{ $table['meta']['company_name'] }}</p>
                <h1 class="mt-1 text-xl font-bold text-gray-900">{{ $table['title'] }}</h1>
                <p class="mt-1 text-sm text-gray-500">{{ $table['meta']['period_label'] }}</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ $excelUrl }}" class="inline-flex h-10 items-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50">
                    Export Excel
                </a>
                <a href="{{ $pdfUrl }}" class="inline-flex h-10 items-center rounded-lg bg-gray-900 px-4 text-sm font-medium text-white transition hover:bg-gray-800">
                    Export PDF
                </a>
            </div>
        </div>

        @if ($definition['dates'] || $choices !== [])
            <form wire:submit.prevent="applyFilters" class="rounded-xl border border-gray-200 bg-white p-4">
                <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-6">
                    @if ($definition['dates'])
                        @foreach (['from_date' => 'From Date', 'to_date' => 'To Date'] as $key => $label)
                            <div wire:key="filter-{{ $key }}">
                                <label class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ $label }}</label>
                                <input type="date" wire:model="filters.{{ $key }}" class="mt-1 h-10 w-full rounded-lg border border-gray-300 px-3 text-sm flatpickr-only-date">
                            </div>
                        @endforeach
                    @endif

                    @foreach ($choices as $key => [$label, $options])
                        <div wire:key="filter-{{ $key }}">
                            <label class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ $label }}</label>
                            <x-searchable-select>
                                <select wire:model="filters.{{ $key }}" class="mt-1 h-10 w-full rounded-lg border border-gray-300 px-3 text-sm">
                                    <option value="">All</option>
                                    @foreach ($options as $value => $name)
                                        <option value="{{ $value }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                            </x-searchable-select>
                        </div>
                    @endforeach
                </div>

                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <button type="submit" class="inline-flex h-10 items-center rounded-lg bg-gray-900 px-4 text-sm font-medium text-white transition hover:bg-gray-800">
                        Filter
                    </button>
                    <button type="button" wire:click="resetFilters" class="inline-flex h-10 items-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50">
                        Reset
                    </button>
                </div>
            </form>
        @endif

        @include('livewire.admin.reports.partials.report-table', ['report' => $table])
    </div>
</div>
