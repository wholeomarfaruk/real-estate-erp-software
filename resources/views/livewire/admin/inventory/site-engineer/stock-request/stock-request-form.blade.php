<div x-data x-init="$store.pageName = { name: '{{ $editMode ? 'Edit Stock Request' : 'Create Stock Request' }}', slug: 'stock-requests' }"
    class="inv-page">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-gray-500 text-base sm:text-lg font-bold" x-cloak x-text="$store.pageName?.name ?? ''"></h1>

        <nav class="hidden sm:block">
            <ol class="flex items-center gap-1.5">
                <li>
                    <a class="inline-flex items-center gap-1.5 text-sm text-gray-500" href="{{ route('admin.dashboard') }}">
                        Dashboard
                        <svg class="stroke-current" width="17" height="16" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m5.25 4.5 7.5 7.5-7.5 7.5m6-15 7.5 7.5-7.5 7.5" />
                        </svg>
                    </a>
                </li>
                <li>
                    <a class="inline-flex items-center gap-1.5 text-sm text-gray-500" href="{{ route('admin.inventory.site_engineer.stock-requests.index') }}">
                        Stock Request
                        <svg class="stroke-current" width="17" height="16" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m5.25 4.5 7.5 7.5-7.5 7.5m6-15 7.5 7.5-7.5 7.5" />
                        </svg>
                    </a>
                </li>
                <li class="text-sm text-gray-800" x-cloak x-text="$store.pageName?.name ?? ''"></li>
            </ol>
        </nav>
    </div>

    <form wire:submit.prevent="saveDraft" class="mt-3 sm:mt-4 space-y-4">
        @if ($isLocked)
            <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                This stock request is {{ $status }} and cannot be edited.
            </div>
        @endif

        {{-- ── Request details ─────────────────────────────── --}}
        <div class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
            <h3 class="mb-3 text-sm font-semibold text-gray-800">Request Details</h3>

            <div class="grid grid-cols-1 gap-3 sm:gap-4 md:grid-cols-2 xl:grid-cols-4">
                <div>
                    <label for="request_no" class="text-sm font-medium text-gray-700">Request No *</label>
                    <input id="request_no" type="text" wire:model="request_no" @disabled($isLocked)
                        class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                    <x-input-error for="request_no" class="mt-1" />
                </div>

                <div>
                    <label for="request_date" class="text-sm font-medium text-gray-700">Request Date *</label>
                    <input id="request_date" type="date" wire:model="request_date" @disabled($isLocked)
                        class="flatpickr-only-date mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                    <x-input-error for="request_date" class="mt-1" />
                </div>

                <div>
                    <label for="requester_store_id" class="text-sm font-medium text-gray-700">Requester Store *</label>
                    <x-searchable-select>
                        <select id="requester_store_id" wire:model.live="requester_store_id" @disabled($isLocked)
                            class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                            <option value="">Select requester store</option>
                            @foreach ($requesterStores as $store)
                                <option value="{{ $store->id }}">{{ $store->name }} ({{ strtoupper($store->type?->value ?? (string) $store->type) }})</option>
                            @endforeach
                        </select>
                    </x-searchable-select>
                    <x-input-error for="requester_store_id" class="mt-1" />
                </div>

                <div>
                    <label for="source_store_id" class="text-sm font-medium text-gray-700">Source Store</label>
                    <x-searchable-select>
                        <select id="source_store_id" wire:model="source_store_id" @disabled($isLocked)
                            class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                            <option value="">Select source store (optional)</option>
                            @foreach ($sourceStores as $store)
                                <option value="{{ $store->id }}">{{ $store->name }} ({{ strtoupper($store->type?->value ?? (string) $store->type) }})</option>
                            @endforeach
                        </select>
                    </x-searchable-select>
                    <x-input-error for="source_store_id" class="mt-1" />
                </div>

                <div>
                    <label for="project_id" class="text-sm font-medium text-gray-700">Project</label>
                    <x-searchable-select>
                        <select id="project_id" wire:model="project_id" @disabled($isLocked)
                            class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                            <option value="">Select project (optional)</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}">{{ $project->name }}{{ $project->code ? ' ('.$project->code.')' : '' }}</option>
                            @endforeach
                        </select>
                    </x-searchable-select>
                    <x-input-error for="project_id" class="mt-1" />
                </div>

                <div>
                    <label for="priority" class="text-sm font-medium text-gray-700">Priority *</label>
                    <select id="priority" wire:model="priority" @disabled($isLocked)
                        class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                        @foreach ($priorities as $priorityItem)
                            <option value="{{ $priorityItem->value }}">{{ $priorityItem->label() }}</option>
                        @endforeach
                    </select>
                    <x-input-error for="priority" class="mt-1" />
                </div>

                <div class="md:col-span-2 xl:col-span-2">
                    <label for="remarks" class="text-sm font-medium text-gray-700">Remarks</label>
                    <input id="remarks" type="text" wire:model="remarks" @disabled($isLocked)
                        class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500"
                        placeholder="Purpose or additional notes">
                    <x-input-error for="remarks" class="mt-1" />
                </div>
            </div>
        </div>

        {{-- ── Items ───────────────────────────────────────── --}}
        <div class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-semibold text-gray-800">Request Items <span class="text-gray-400 font-normal">({{ count($items) }})</span></h3>
                    @unless ($isLocked)
                        <p class="mt-0.5 text-xs text-gray-500">Type a product name. Pick a match from the list, or keep typing to request an item that isn't listed.</p>
                    @endunless
                </div>
                @unless ($isLocked)
                    <button type="button" wire:click="addItem"
                        class="hidden sm:inline-flex shrink-0 items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-50">
                        <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                        Add Item
                    </button>
                @endunless
            </div>

            {{-- Column headings (desktop only) --}}
            <div class="mt-4 hidden md:grid md:grid-cols-12 gap-3 px-3 text-xs font-medium text-gray-500">
                <div class="md:col-span-4">Product *</div>
                <div class="md:col-span-2">Requested Qty *</div>
                <div class="md:col-span-2">Unit *</div>
                <div class="md:col-span-2">Approved / Fulfilled</div>
                <div class="md:col-span-2">Remarks</div>
            </div>

            <div class="mt-3 md:mt-2 space-y-3">
                @foreach ($items as $index => $item)
                    <div wire:key="sr-item-{{ $index }}"
                        class="relative rounded-xl border border-gray-200 bg-gray-50/60 p-3 md:bg-white">

                        <div class="flex items-center justify-between md:hidden mb-2">
                            <span class="text-xs font-semibold text-gray-500">Item #{{ $index + 1 }}</span>
                            @if (! $isLocked && count($items) > 1)
                                <button type="button" wire:click="removeItem({{ $index }})"
                                    class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-red-600 hover:bg-red-50">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                                    Remove
                                </button>
                            @endif
                        </div>

                        {{-- One Alpine scope per row: picking a product also fills the unit --}}
                        <div class="grid grid-cols-2 gap-3 md:grid-cols-12 md:items-start"
                            x-data="stockRequestProductPicker({
                                name: $wire.entangle('items.{{ $index }}.product_name'),
                                productId: $wire.entangle('items.{{ $index }}.product_id'),
                                unit: $wire.entangle('items.{{ $index }}.unit'),
                                units: @js($unitNames),
                                locked: @js($isLocked),
                            })">
                            {{-- Product autocomplete --}}
                            <div class="col-span-2 md:col-span-4" @click.outside="close()">
                                <label class="text-xs font-medium text-gray-600 md:hidden">Product *</label>
                                <div class="relative mt-1 md:mt-0">
                                    <input type="text" x-model="name" autocomplete="off" @disabled($isLocked)
                                        placeholder="Type product name…"
                                        @input="onType()"
                                        @focus="onFocus()"
                                        @keydown.arrow-down.prevent="move(1)"
                                        @keydown.arrow-up.prevent="move(-1)"
                                        @keydown.enter.prevent="choose(highlight)"
                                        @keydown.escape="close()"
                                        @keydown.tab="close()"
                                        class="h-11 w-full rounded-lg border bg-white pl-3 pr-9 text-sm text-gray-800 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500"
                                        :class="productId ? 'border-emerald-300 focus:border-emerald-500' : (name ? 'border-amber-300 focus:border-amber-500' : 'border-gray-300 focus:border-indigo-500')">

                                    {{-- Status icon --}}
                                    <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2">
                                        <svg x-show="loading" class="h-4 w-4 animate-spin text-gray-400" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg>
                                        <svg x-cloak x-show="!loading && productId" class="h-4 w-4 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                                    </span>

                                    {{-- Suggestions --}}
                                    <div x-cloak x-show="open && (results.length || (name && !loading))" x-transition.opacity
                                        class="absolute left-0 right-0 z-30 mt-1 max-h-64 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg">
                                        <p x-show="onlySimilar" class="px-3 pt-2.5 text-xs text-gray-500">Did you mean one of these?</p>
                                        <template x-for="(p, i) in results" :key="p.id">
                                            <button type="button" @mousedown.prevent="choose(i)" @mouseenter="highlight = i"
                                                class="flex w-full items-start justify-between gap-3 px-3 py-2.5 text-left text-sm"
                                                :class="highlight === i ? 'bg-indigo-50' : 'hover:bg-gray-50'">
                                                <span class="min-w-0">
                                                    <span class="block truncate font-medium text-gray-800" x-html="mark(p.name)"></span>
                                                    <span class="block text-xs text-gray-500" x-show="p.sku" x-text="'SKU: ' + p.sku"></span>
                                                </span>
                                                <span class="shrink-0 text-xs text-gray-400" x-text="p.unit || ''"></span>
                                            </button>
                                        </template>

                                        <div x-show="name && !loading && !exactMatch" @mousedown.prevent="useTyped()"
                                            class="cursor-pointer border-t border-gray-100 px-3 py-2.5 text-sm text-amber-700 hover:bg-amber-50"
                                            :class="results.length === 0 ? 'border-t-0' : ''">
                                            <span x-show="results.length === 0">No matching product. </span>
                                            Request "<span class="font-semibold" x-text="name"></span>" as a new item
                                        </div>
                                    </div>
                                </div>

                                <div x-cloak x-show="name && !productId" class="mt-1.5 flex flex-wrap items-center gap-2">
                                    <span class="inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800">Not in product list</span>
                                </div>

                                <x-input-error for="items.{{ $index }}.product_name" class="mt-1" />
                                <x-input-error for="items.{{ $index }}.product_id" class="mt-1" />
                            </div>

                            {{-- Quantity --}}
                            <div class="col-span-1 md:col-span-2">
                                <label class="text-xs font-medium text-gray-600 md:hidden">Requested Qty *</label>
                                <input type="number" inputmode="decimal" min="0.001" step="0.001" wire:model="items.{{ $index }}.quantity" @disabled($isLocked)
                                    class="mt-1 md:mt-0 h-11 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                                <x-input-error for="items.{{ $index }}.quantity" class="mt-1" />
                            </div>

                            {{-- Unit: filled from the product, chosen by hand when the product has none or is not listed --}}
                            <div class="col-span-1 md:col-span-2">
                                <label class="text-xs font-medium text-gray-600 md:hidden">Unit *</label>
                                <select x-model="unit" :disabled="locked || unitFromProduct" aria-label="Unit"
                                    class="mt-1 md:mt-0 h-11 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-700">
                                    <option value="">Select unit</option>
                                    <template x-for="u in unitOptions" :key="u">
                                        <option :value="u" x-text="u" :selected="u === unit"></option>
                                    </template>
                                </select>
                                <x-input-error for="items.{{ $index }}.unit" class="mt-1" />
                            </div>

                            {{-- Approved / Fulfilled (read only); nothing to show yet on a new request --}}
                            <div class="{{ $editMode ? '' : 'hidden md:block' }} col-span-2 md:col-span-2">
                                <label class="text-xs font-medium text-gray-600 md:hidden">Approved / Fulfilled</label>
                                <div class="mt-1 md:mt-0 flex h-11 items-center rounded-lg border border-gray-200 bg-gray-50 px-3 text-sm text-gray-600">
                                    {{ $item['approved_quantity'] !== null ? rtrim(rtrim(number_format((float) $item['approved_quantity'], 3, '.', ''), '0'), '.') : '—' }}
                                    <span class="mx-1 text-gray-300">/</span>
                                    {{ rtrim(rtrim(number_format((float) ($item['fulfilled_quantity'] ?? 0), 3, '.', ''), '0'), '.') }}
                                </div>
                            </div>

                            {{-- Remarks + remove --}}
                            <div class="col-span-2 md:col-span-2 flex items-start gap-2">
                                <div class="flex-1 min-w-0">
                                    <label class="text-xs font-medium text-gray-600 md:hidden">Remarks</label>
                                    <input type="text" wire:model="items.{{ $index }}.remarks" @disabled($isLocked) placeholder="Optional"
                                        class="mt-1 md:mt-0 h-11 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                                    <x-input-error for="items.{{ $index }}.remarks" class="mt-1" />
                                </div>
                                @if (! $isLocked && count($items) > 1)
                                    <button type="button" wire:click="removeItem({{ $index }})" title="Remove item"
                                        class="hidden md:inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-red-200 text-red-600 hover:bg-red-50">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" /></svg>
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            @unless ($isLocked)
                <button type="button" wire:click="addItem"
                    class="mt-3 flex w-full items-center justify-center gap-2 rounded-xl border-2 border-dashed border-gray-300 py-3 text-sm font-medium text-gray-600 hover:border-indigo-400 hover:text-indigo-600">
                    <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    Add another item
                </button>
            @endunless
        </div>

        {{-- ── Actions (sticky bottom bar on phones) ───────── --}}
        <div>
            <div class="inv-form-bar flex items-center justify-end gap-2 sm:gap-3">
                <a href="{{ route('admin.inventory.site_engineer.stock-requests.index') }}"
                    class="inline-flex h-11 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50">
                    Cancel
                </a>

                @if (! $isLocked)
                    @can($editMode ? 'inventory.site_engineer.stock_request.update' : 'inventory.site_engineer.stock_request.create')
                        <button type="submit" wire:loading.attr="disabled"
                            class="inline-flex h-11 flex-1 sm:flex-none items-center justify-center rounded-lg bg-gray-900 px-4 text-sm font-medium text-white transition hover:bg-gray-800 disabled:opacity-60">
                            Save Draft
                        </button>
                    @endcan

                    @can('inventory.site_engineer.stock_request.submit')
                        <button type="button" x-data="livewireConfirm" wire:loading.attr="disabled"
                            @click="confirmAction({
                                method: 'submitNow',
                                title: 'Submit this stock request?',
                                text: 'This will move the request to pending approval status.',
                                confirmText: 'Yes, submit'
                            })"
                            class="inline-flex h-11 flex-1 sm:flex-none items-center justify-center rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white transition hover:bg-indigo-700 disabled:opacity-60">
                            Save &amp; Submit
                        </button>
                    @endcan
                @endif
            </div>
        </div>
    </form>
</div>
