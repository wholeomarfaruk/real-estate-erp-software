<div x-data x-init="$store.pageName = { name: '{{ $allStores ? 'Store Stock' : 'My Store Stock' }}', slug: 'my-store-stock' }" class="inv-page">
    <div>
        <h1 class="text-lg font-bold text-gray-700">{{ $allStores ? 'Store Stock' : 'My Store Stock' }}</h1>
        <p class="text-sm text-gray-500">{{ $allStores ? 'Materials now in all stores.' : 'Materials now in your project stores.' }}</p>
    </div>

    @if ($stores->isEmpty())
        <div class="mt-4 rounded-2xl border border-gray-200 bg-white px-4 py-12 text-center">
            <p class="text-sm font-medium text-gray-700">No store is linked to you yet.</p>
            <p class="text-xs text-gray-500">Ask an admin to add you to a project that has a store.</p>
        </div>
    @else
        <div class="mt-4 rounded-2xl border border-gray-200 bg-white p-5">
            <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                <input type="text" wire:model.live.debounce.400ms="search" placeholder="Search material or SKU" aria-label="Search material"
                    class="h-10 w-full rounded-lg border border-gray-300 px-3 text-sm">
                @if ($stores->count() > 1)
                    <x-searchable-select>
                        <select wire:model.live="storeFilter" aria-label="Store" class="h-10 w-full rounded-lg border border-gray-300 px-3 text-sm">
                            <option value="">{{ $allStores ? 'All stores' : 'All my stores' }}</option>
                            @foreach ($stores as $store)
                                <option value="{{ $store->id }}">{{ $store->name }}</option>
                            @endforeach
                        </select>
                    </x-searchable-select>
                @endif
            </div>
        </div>

        <div class="mt-4 rounded-2xl border border-gray-200 bg-white">
            <div class="overflow-x-auto">
                <table class="inv-cards min-w-full">
                    <thead>
                        <tr class="border-b border-gray-100 bg-gray-50">
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500">Material</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500">Store</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500">In Stock</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($balances as $balance)
                            @php
                                $qty = (float) $balance->quantity;
                                [$label, $badge] = match (true) {
                                    $qty <= 0 => ['Out of stock', 'bg-red-100 text-red-700'],
                                    $qty <= (float) ($balance->product?->minimum_stock_level ?? 0) => ['Low', 'bg-amber-100 text-amber-700'],
                                    default => ['Available', 'bg-emerald-100 text-emerald-700'],
                                };
                            @endphp
                            <tr wire:key="stock-{{ $balance->id }}">
                                <td data-label="Material" class="px-4 py-3">
                                    <p class="text-sm font-medium text-gray-800">{{ $balance->product?->name ?? 'N/A' }}</p>
                                    <p class="text-xs text-gray-500">{{ $balance->product?->sku ?: 'No SKU' }}</p>
                                </td>
                                <td data-label="Store" class="px-4 py-3">
                                    <p class="text-sm text-gray-700">{{ $balance->store?->name ?? 'N/A' }}</p>
                                    <p class="text-xs text-gray-500">{{ $balance->store?->project?->name }}</p>
                                </td>
                                <td data-label="In Stock" class="px-4 py-3 text-right text-sm font-semibold text-gray-800">{{ number_format($qty, 3) }} <x-unit :of="$balance->product?->unit_name" /></td>
                                <td data-label="Status" class="px-4 py-3">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium {{ $badge }}">{{ $label }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-12 text-center text-sm text-gray-500">No material found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($balances->hasPages())
                <div class="border-t border-gray-100 p-4">{{ $balances->links() }}</div>
            @endif
        </div>
    @endif
</div>
