<div x-data x-init="$store.pageName = { name: 'Unlisted Products', slug: 'stock-requests' }" class="inv-page">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-lg font-bold text-gray-500">Unlisted Products</h1>
            <p class="mt-1 max-w-2xl text-sm text-gray-500">
                Site engineers typed these names on stock requests, but they are not in the product list.
                Link each one to the right product{{ $canCreate ? ', or add it as a new product' : '' }}. The request can be approved after that.
            </p>
        </div>
        <a href="{{ route('admin.inventory.stock-requests.index') }}" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Stock requests</a>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-3">
        <input type="search" wire:model.live.debounce.400ms="search" aria-label="Search" placeholder="Search name, request no or store"
            class="h-11 w-full rounded-lg border border-gray-300 px-4 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none sm:max-w-sm!">
        @if ($requestId)
            <p class="text-sm text-gray-600">
                Only {{ $request?->request_no ?? 'one request' }}.
                <button type="button" wire:click="showAll" class="font-medium text-indigo-600 hover:text-indigo-700">Show all requests</button>
            </p>
        @endif
    </div>

    <div class="mt-4 rounded-2xl border border-gray-200 bg-white">
        @forelse ($groups as $key => $group)
            <section wire:key="unlisted-{{ $key }}" class="border-b border-gray-100 p-4 last:border-b-0 sm:p-5">
                <div class="grid gap-4 lg:grid-cols-2">
                    <div class="min-w-0">
                        <h2 class="text-base font-semibold break-words text-gray-800">{{ $group['name'] ?: 'No name' }}</h2>
                        <p class="text-sm text-gray-700">{{ (float) $group['quantity'] }} {{ $group['unit'] }}</p>
                        <ul class="mt-2 space-y-1 text-xs text-gray-500">
                            @foreach ($group['items'] as $item)
                                <li>
                                    <a href="{{ route('admin.inventory.stock-requests.view', $item->stock_request_id) }}" class="font-medium text-indigo-600 hover:text-indigo-700">{{ $item->stockRequest->request_no }}</a>
                                    {{ $item->stockRequest->requesterStore?->name ?? $item->stockRequest->project?->name }},
                                    {{ (float) $item->quantity }} {{ $item->unit }}, by {{ $item->stockRequest->requester?->name ?? 'N/A' }}
                                    @if ($item->remarks)
                                        <span class="block">Note: {{ $item->remarks }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div class="min-w-0">
                        @if ($openKey === $key && $mode === 'link' && $product)
                            <form wire:submit="link" class="space-y-3 rounded-xl border border-indigo-200 bg-indigo-50/50 p-4">
                                <p class="text-sm text-gray-800">
                                    Link to <span class="font-semibold">{{ $product->name }}</span>
                                    @if ($productUnit) <span class="text-gray-500">({{ $productUnit }})</span> @endif
                                </p>
                                @include('livewire.admin.inventory.stock-request.partials.unit-conversion')
                                @if ($mergedRequests->isNotEmpty())
                                    <p class="text-xs text-amber-800">{{ $mergedRequests->implode(', ') }} already has this product. The quantity will be added to that row.</p>
                                @endif
                                <div class="flex flex-wrap gap-2">
                                    <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-60">Link product</button>
                                    <button type="button" wire:click="closeRow" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</button>
                                </div>
                            </form>
                        @elseif ($openKey === $key && $mode === 'create')
                            <form wire:submit="createProduct" class="space-y-3 rounded-xl border border-indigo-200 bg-indigo-50/50 p-4">
                                <div>
                                    <label for="new-name" class="text-xs font-medium text-gray-600">Product name</label>
                                    <input id="new-name" type="text" wire:model="name" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800">
                                    <x-input-error for="name" class="mt-1" />
                                </div>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label for="new-category" class="text-xs font-medium text-gray-600">Category</label>
                                        <x-searchable-select class="mt-1">
                                            <select id="new-category" wire:model="category_id" class="h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800">
                                                <option value="">Select category</option>
                                                @foreach ($categories as $id => $label)
                                                    <option value="{{ $id }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </x-searchable-select>
                                        <x-input-error for="category_id" class="mt-1" />
                                    </div>
                                    <div>
                                        <label for="new-unit" class="text-xs font-medium text-gray-600">Unit</label>
                                        <x-searchable-select class="mt-1">
                                            <select id="new-unit" wire:model.live="unit" class="h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800">
                                                <option value="">Select unit</option>
                                                @foreach ($units as $unitName)
                                                    <option value="{{ $unitName }}">{{ $unitName }}</option>
                                                @endforeach
                                            </select>
                                        </x-searchable-select>
                                        <x-input-error for="unit" class="mt-1" />
                                    </div>
                                </div>
                                @include('livewire.admin.inventory.stock-request.partials.unit-conversion')
                                <div class="flex flex-wrap gap-2">
                                    <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-60">Add and link product</button>
                                    <button type="button" wire:click="closeRow" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</button>
                                </div>
                            </form>
                        @else
                            @if ($suggestions[$key])
                                <p class="text-xs font-medium text-gray-500">Is it one of these?</p>
                                <div class="mt-1.5 flex flex-wrap gap-2">
                                    @foreach ($suggestions[$key] as $suggestion)
                                        <button type="button" wire:click="chooseProduct('{{ $key }}', {{ $suggestion['product']->id }})"
                                            class="rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-2 text-left text-sm font-medium text-emerald-800 hover:bg-emerald-100">
                                            {{ $suggestion['product']->name }}
                                            <span class="font-normal text-emerald-700">{{ $suggestion['product']->unit_name }}</span>
                                            @if ($suggestion['before'])
                                                <span class="block text-xs font-normal text-emerald-700">Linked to this last time</span>
                                            @endif
                                        </button>
                                    @endforeach
                                </div>
                            @endif

                            <div @class(['flex flex-wrap items-start gap-2', 'mt-3' => $suggestions[$key]])>
                                <div class="relative w-full sm:w-64" wire:key="picker-{{ $key }}"
                                    x-data="stockRequestProductPicker({
                                        name: '', productId: null, unit: null, locked: false, allowTyped: false,
                                        onChoose: (p) => $wire.chooseProduct('{{ $key }}', p.id),
                                    })"
                                    @click.outside="close()">
                                    <input type="text" x-model="name" autocomplete="off" aria-label="Search product list" placeholder="Search product list"
                                        @input="onType()" @focus="onFocus()"
                                        @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
                                        @keydown.enter.prevent="choose(highlight)" @keydown.escape="close()"
                                        class="h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none">
                                    <div x-cloak x-show="open && (results.length || (name && !loading))"
                                        class="absolute left-0 right-0 z-30 mt-1 max-h-60 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg">
                                        <p x-show="onlySimilar" class="px-3 pt-2 text-xs text-gray-500">Similar names</p>
                                        <template x-for="(p, i) in results" :key="p.id">
                                            <button type="button" @mousedown.prevent="choose(i)" @mouseenter="highlight = i"
                                                class="flex w-full items-start justify-between gap-3 px-3 py-2 text-left text-sm"
                                                :class="highlight === i ? 'bg-indigo-50' : 'hover:bg-gray-50'">
                                                <span class="min-w-0 break-words font-medium text-gray-800" x-html="mark(p.name)"></span>
                                                <span class="shrink-0 text-xs text-gray-500" x-text="p.unit || ''"></span>
                                            </button>
                                        </template>
                                        <p x-show="!results.length" class="px-3 py-2 text-sm text-gray-500">No product found.</p>
                                    </div>
                                </div>
                                @if ($canCreate)
                                    <button type="button" wire:click="newProduct('{{ $key }}')" class="h-10 rounded-lg bg-gray-900 px-4 text-sm font-medium text-white hover:bg-gray-800">Add as new product</button>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            </section>
        @empty
            <p class="px-5 py-12 text-center text-sm text-gray-500">
                {{ $search !== '' ? 'Nothing matches your search.' : 'Every requested product is in the product list.' }}
            </p>
        @endforelse
    </div>

    <div class="mt-4">{{ $groups->links() }}</div>
</div>
