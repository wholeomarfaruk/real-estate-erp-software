{{-- Products waiting in approved stock requests; "+ Add" puts one in the order --}}
@php
    $qty = fn (float $value): string => rtrim(rtrim(number_format($value, 3), '0'), '.');
    $addable = $requisitionProducts->filter(fn (array $product): bool => $product['to_buy'] > 0 && ! $product['added'])->count();
@endphp

<section class="mt-6 rounded-xl border border-gray-200" x-data="{ search: '' }" aria-label="Products from stock requests">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-4 py-3">
        <div>
            <h3 class="text-base font-semibold text-gray-800">Products from stock requests</h3>
            <p class="text-sm text-gray-500">Press Add to put a product in this order. The quantity to buy is filled in for you.</p>
        </div>

        @if ($addable > 1)
            <button type="button" wire:click="addAllRequisitionProducts" wire:loading.attr="disabled"
                class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50">
                Add all {{ $addable }}
            </button>
        @endif
    </div>

    @if ($requisitionProducts->isEmpty())
        <p class="px-4 py-5 text-sm text-gray-500">No approved stock request is waiting for products. Use Add Item below to choose a product yourself.</p>
    @else
        @if ($requisitionProducts->count() > 5)
            <div class="border-b border-gray-100 px-4 py-3">
                <input type="search" x-model="search" x-on:keydown.enter.prevent
                    placeholder="Search product, request no or store" aria-label="Search products from stock requests"
                    class="h-10 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none">
            </div>
        @endif

        <ul class="max-h-96 divide-y divide-gray-100 overflow-y-auto">
            @foreach ($requisitionProducts as $product)
                @php
                    $searchText = mb_strtolower($product['name'].' '.collect($product['requests'])->map(fn (array $request): string => $request['request_no'].' '.$request['store'])->implode(' '));
                @endphp
                <li wire:key="requisition-product-{{ $product['product_id'] }}" data-search="{{ $searchText }}"
                    :hidden="! $el.dataset.search.includes(search.trim().toLowerCase())"
                    class="flex items-center gap-4 px-4 py-3">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-gray-800">{{ $product['name'] }}</p>
                        <p class="mt-0.5 text-xs text-gray-500">
                            @foreach ($product['requests'] as $request)
                                <span class="mr-2 inline-block">{{ $request['request_no'] }}{{ $request['store'] ? ', '.$request['store'] : '' }}: {{ $qty($request['quantity']) }} {{ $product['unit'] }}</span>
                            @endforeach
                        </p>
                        @if ($product['office_stock'] > 0 || $product['on_order'] > 0)
                            <p class="mt-0.5 text-xs text-gray-500">
                                @if ($product['office_stock'] > 0)
                                    <span class="mr-2 inline-block">Office stock: {{ $qty($product['office_stock']) }} {{ $product['unit'] }}</span>
                                @endif
                                @if ($product['on_order'] > 0)
                                    <span class="inline-block">In other orders: {{ $qty($product['on_order']) }} {{ $product['unit'] }}</span>
                                @endif
                            </p>
                        @endif
                    </div>

                    <div class="shrink-0 text-right">
                        @if ($product['to_buy'] > 0)
                            <p class="text-xs text-gray-500">To buy</p>
                            <p class="text-sm font-semibold text-gray-800">{{ $qty($product['to_buy']) }} {{ $product['unit'] }}</p>
                        @else
                            <p class="text-sm font-medium text-emerald-700">Already covered</p>
                        @endif
                    </div>

                    @if ($product['added'])
                        <span class="inline-flex h-10 w-20 shrink-0 items-center justify-center text-sm font-medium text-emerald-700">Added</span>
                    @else
                        <button type="button" wire:click="addRequisitionProduct({{ $product['product_id'] }})" wire:loading.attr="disabled"
                            aria-label="Add {{ $product['name'] }}"
                            class="inline-flex h-10 w-20 shrink-0 items-center justify-center gap-1 rounded-lg bg-indigo-600 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                            Add
                        </button>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
