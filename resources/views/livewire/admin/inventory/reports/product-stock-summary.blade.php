<div x-data x-init="$store.pageName = { name: '{{ $pageTitle }}', slug: 'inventory-reports' }" class="inv-page print:bg-white">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-lg font-bold text-gray-700">{{ $pageTitle }}</h1>
            <p class="text-sm text-gray-500">{{ $pageDescription }}</p>
        </div>

        <nav>
            <ol class="flex items-center gap-1.5 text-sm text-gray-500">
                <li><a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700">Dashboard</a></li>
                <li>/</li>
                <li>Inventory Reports</li>
                <li>/</li>
                <li class="text-gray-700">{{ $pageTitle }}</li>
            </ol>
        </nav>
    </div>

    <div class="inv-kpis mt-4 grid grid-cols-1 gap-4 md:grid-cols-3">
        <div class="rounded-2xl border border-gray-200 bg-white px-4 py-3">
            <p class="text-xs text-gray-500">Products</p>
            <p class="mt-1 text-xl font-semibold text-gray-800">{{ number_format($totalRows) }}</p>
        </div>
        <div class="rounded-2xl border border-gray-200 bg-white px-4 py-3">
            <p class="text-xs text-gray-500">Total Qty</p>
            <p class="mt-1 break-words text-lg font-semibold text-emerald-700">{{ $totalQty }}</p>
        </div>
        @if ($showValue)
        <div class="rounded-2xl border border-gray-200 bg-white px-4 py-3">
            <p class="text-xs text-gray-500">Total Value</p>
            <p class="mt-1 text-xl font-semibold text-indigo-700">{{ number_format($totalValue, 2) }}</p>
        </div>
        @endif
    </div>

    <div class="inv-filter-box mt-4 rounded-2xl border border-gray-200 bg-white p-5" x-data="invFilters">
        <div class="inv-filters grid grid-cols-1 gap-3 lg:grid-cols-5" :class="open && 'is-open'">
            <button type="button" class="inv-filter-toggle" @click="open = !open" :aria-expanded="open">
                <span x-text="open ? 'Hide filters' : 'Filters'">Filters</span>
                <b x-cloak x-show="used" x-text="used"></b>
            </button>
            <div>
                <label class="text-xs text-gray-500">Product</label>
                <x-searchable-select>
                    <select wire:model.live="product_id" class="mt-1 h-10 w-full rounded-lg border border-gray-300 px-3 text-sm">
                        <option value="">All Products</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}">{{ $product->name }}</option>
                        @endforeach
                    </select>
                </x-searchable-select>
            </div>
            <div>
                <label class="text-xs text-gray-500">Store Type</label>
                <select wire:model.live="type_filter" class="mt-1 h-10 w-full rounded-lg border border-gray-300 px-3 text-sm">
                    <option value="">All Types</option>
                    @foreach ($storeTypes as $storeType)
                        <option value="{{ $storeType['value'] }}">{{ $storeType['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2">
                <label class="text-xs text-gray-500">Search</label>
                <input
                    type="text"
                    wire:model.live.debounce.400ms="search"
                    placeholder="Product name or SKU"
                    class="mt-1 h-10 w-full rounded-lg border border-gray-300 px-3 text-sm"
                >
            </div>
            <div>
                <label class="text-xs text-gray-500">Per Page</label>
                <select wire:model.live="perPage" class="mt-1 h-10 w-full rounded-lg border border-gray-300 px-3 text-sm">
                    <option value="15">15</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
            <div class="flex items-end gap-2">
                <button type="button" wire:click="resetFilters" class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Reset
                </button>
                <button type="button" class="inline-flex h-10 items-center rounded-lg border border-indigo-200 bg-indigo-50 px-4 text-sm font-medium text-indigo-700" data-export="true">
                    Export
                </button>
            </div>
        </div>
    </div>

    <div class="mt-4 rounded-2xl border border-gray-200 bg-white">
        <div class="overflow-x-auto">
            <table class="inv-cards min-w-full">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50">
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500">Product</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500">Qty</th>
                        @if ($showValue)
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500">Avg Rate</th>
                        @endif
                        @if ($showValue)
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500">Total Value</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($rows as $row)
                        <tr>
                            <td data-label="Product" class="px-4 py-3">
                                <p class="text-sm font-medium text-gray-800">{{ $row->product_name }}</p>
                                <p class="text-xs text-gray-500">{{ $row->product_sku ?: 'No SKU' }}</p>
                            </td>
                            <td data-label="Qty" class="px-4 py-3 text-right text-sm text-gray-700">{{ number_format((float) $row->quantity, 3) }} <x-unit :of="$row->product_unit" /></td>
                            @if ($showValue)
                            <td data-label="Avg Rate" class="px-4 py-3 text-right text-sm text-gray-700">{{ number_format((float) $row->avg_unit_price, 2) }}</td>
                            @endif
                            @if ($showValue)
                            <td data-label="Total Value" class="px-4 py-3 text-right text-sm text-gray-700">{{ number_format((float) $row->total_value, 2) }}</td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-12 text-center">
                                <p class="text-sm font-medium text-gray-700">No product stock summary found.</p>
                                <p class="text-xs text-gray-500">Try adjusting filters.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($rows->hasPages())
            <div class="border-t border-gray-100 p-4">
                {{ $rows->links() }}
            </div>
        @endif
    </div>
</div>
