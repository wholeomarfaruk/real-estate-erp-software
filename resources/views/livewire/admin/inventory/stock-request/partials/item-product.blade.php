{{--
    Product cell for a stock request item.
    Params: $item (StockRequestItem), $canLink (bool) — show the "link to product" search for unlisted items.
--}}
@if ($item->product_id)
    <p class="font-medium text-gray-800">{{ $item->product?->name ?? 'N/A' }}</p>
    @if ($showSku ?? true)
        <p class="text-xs text-gray-500">{{ $item->product?->sku ?? 'No SKU' }}</p>
    @endif
@else
    <p class="font-medium text-gray-800">{{ $item->product_name ?: 'N/A' }}</p>
    <div class="mt-1 flex flex-wrap items-center gap-1.5">
        <span class="inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800">Not in product list</span>
        @if ($item->unit)
            <span class="text-xs text-gray-500">Unit: {{ $item->unit }}</span>
        @endif
    </div>

    @if ($canLink ?? false)
        <div class="relative mt-2 max-w-xs" wire:key="link-item-{{ $item->id }}"
            x-data="stockRequestProductPicker({
                name: @js($item->product_name ?? ''),
                productId: null,
                unit: null,
                locked: false,
                allowTyped: false,
                onChoose: (p) => $wire.linkItemProduct({{ $item->id }}, p.id),
            })"
            @click.outside="close()">
            <input type="text" x-model="name" autocomplete="off" placeholder="Search product to link…"
                @input="onType()" @focus="onFocus()"
                @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
                @keydown.enter.prevent="choose(highlight)" @keydown.escape="close()"
                class="h-9 w-full rounded-lg border border-amber-300 bg-white px-3 text-xs text-gray-800 focus:border-indigo-500 focus:outline-none">

            <div x-cloak x-show="open && (results.length || (name && !loading))"
                class="absolute left-0 right-0 z-30 mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg">
                <p x-show="onlySimilar" class="px-3 pt-2 text-xs text-gray-500">Similar names</p>
                <template x-for="(p, i) in results" :key="p.id">
                    <button type="button" @mousedown.prevent="choose(i)" @mouseenter="highlight = i"
                        class="flex w-full items-start justify-between gap-3 px-3 py-2 text-left text-xs"
                        :class="highlight === i ? 'bg-indigo-50' : 'hover:bg-gray-50'">
                        <span class="min-w-0">
                            <span class="block truncate font-medium text-gray-800" x-html="mark(p.name)"></span>
                            <span class="block text-gray-500" x-show="p.sku" x-text="'SKU: ' + p.sku"></span>
                        </span>
                        <span class="shrink-0 text-gray-400" x-text="p.unit || ''"></span>
                    </button>
                </template>
                <div x-show="!results.length && name && !loading" class="px-3 py-2 text-xs text-gray-500">
                    No product found.
                </div>
            </div>
            <p class="mt-1 text-[11px] text-gray-500">Link to a product before approving.</p>
        </div>
    @endif
@endif
