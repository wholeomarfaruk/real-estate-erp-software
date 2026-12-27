@php($dates = $definition['dates'] ?? 'range')

<div x-data x-init="$store.pageName = { name: '{{ $report['title'] }}', slug: 'accounts-reports' }">
    <div class="space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-gray-500">{{ $report['meta']['company_name'] }}</p>
                <h1 class="mt-1 text-xl font-bold text-gray-900">{{ $report['title'] }}</h1>
                <p class="mt-1 text-sm text-gray-500">{{ $report['meta']['period_label'] }}</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ $excelUrl }}" class="inline-flex h-10 items-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50">
                    Export Excel
                </a>

                @if ($supportsPdfExport)
                    <a href="{{ $pdfUrl }}" class="inline-flex h-10 items-center rounded-lg bg-gray-900 px-4 text-sm font-medium text-white transition hover:bg-gray-800">
                        Export PDF
                    </a>
                @endif
            </div>
        </div>

        @if ($dates !== 'now' || array_filter($definition['filters']))
        <form wire:submit.prevent="applyFilters" class="rounded-xl border border-gray-200 bg-white p-4">
            <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-6">
                @if ($dates === 'range')
                    <div>
                        <label class="text-xs font-medium uppercase tracking-wide text-gray-500">From Date</label>
                        <input type="date" wire:model.defer="from_date" class="mt-1 h-10 w-full rounded-lg border border-gray-300 px-3 text-sm flatpickr-only-date">
                    </div>
                @endif

                @if ($dates !== 'now')
                    <div>
                        <label class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ $dates === 'as_of' ? 'As of Date' : 'To Date' }}</label>
                        <input type="date" wire:model.defer="to_date" class="mt-1 h-10 w-full rounded-lg border border-gray-300 px-3 text-sm flatpickr-only-date">
                    </div>
                @endif

                @if ($definition['filters']['account'] ?? false)
                    <div>
                        <label class="text-xs font-medium uppercase tracking-wide text-gray-500">Account</label>
                        <x-searchable-select>
                            <select wire:model.defer="account_id" class="mt-1 h-10 w-full rounded-lg border border-gray-300 px-3 text-sm">
                                <option value="">All Accounts</option>
                                @foreach ($accounts as $account)
                                    <option value="{{ $account->id }}">
                                        {{ trim(($account->code ? $account->code.' - ' : '').$account->name) }}
                                    </option>
                                @endforeach
                            </select>
                        </x-searchable-select>
                    </div>
                @endif

                @if ($definition['filters']['project'] ?? false)
                    <div>
                        <label class="text-xs font-medium uppercase tracking-wide text-gray-500">Project</label>
                        <x-searchable-select>
                            <select wire:model.defer="project_id" class="mt-1 h-10 w-full rounded-lg border border-gray-300 px-3 text-sm">
                                <option value="">All Projects</option>
                                @foreach ($projects as $project)
                                    <option value="{{ $project->id }}">{{ $project->name }}</option>
                                @endforeach
                            </select>
                        </x-searchable-select>
                    </div>
                @endif

                @if ($definition['filters']['supplier'] ?? false)
                    <div>
                        <label class="text-xs font-medium uppercase tracking-wide text-gray-500">Supplier</label>
                        <x-searchable-select>
                            <select wire:model.defer="supplier_id" class="mt-1 h-10 w-full rounded-lg border border-gray-300 px-3 text-sm">
                                <option value="">All Suppliers</option>
                                @foreach ($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                                @endforeach
                            </select>
                        </x-searchable-select>
                    </div>
                @endif

                @if ($definition['filters']['customer_name'] ?? false)
                    <div>
                        <label class="text-xs font-medium uppercase tracking-wide text-gray-500">Customer</label>
                        <x-searchable-select>
                            <select wire:model.defer="customer_name" class="mt-1 h-10 w-full rounded-lg border border-gray-300 px-3 text-sm">
                                <option value="">All Customers</option>
                                @foreach ($customers as $customer)
                                    <option value="{{ $customer }}">{{ $customer }}</option>
                                @endforeach
                            </select>
                        </x-searchable-select>
                    </div>
                @endif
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

        @include('livewire.admin.reports.partials.report-table')
    </div>
</div>
