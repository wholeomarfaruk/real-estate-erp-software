<div x-data x-init="$store.pageName = { name: '{{ $isPostedAdjustmentMode ? 'Adjust Stock Receive' : ($editMode ? 'Edit Stock Receive' : 'Create Stock Receive') }}', slug: 'stock-receives' }" class="inv-page">
    <div class="flex flex-wrap justify-between gap-6">
        <h1 class="text-gray-500 text-lg font-bold" x-cloak x-text="$store.pageName?.name ?? ''"></h1>

        <nav>
            <ol class="flex items-center gap-1.5">
                <li>
                    <a class="inline-flex items-center gap-1.5 text-sm text-gray-500"
                        href="{{ route('admin.dashboard') }}">
                        Dashboard
                        <svg class="stroke-current" width="17" height="16" xmlns="http://www.w3.org/2000/svg"
                            fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="m5.25 4.5 7.5 7.5-7.5 7.5m6-15 7.5 7.5-7.5 7.5" />
                        </svg>
                    </a>
                </li>
                <li>
                    <a class="inline-flex items-center gap-1.5 text-sm text-gray-500"
                        href="{{ route('admin.inventory.stock-receives.index') }}">
                        Stock Receive
                        <svg class="stroke-current" width="17" height="16" xmlns="http://www.w3.org/2000/svg"
                            fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="m5.25 4.5 7.5 7.5-7.5 7.5m6-15 7.5 7.5-7.5 7.5" />
                        </svg>
                    </a>
                </li>
                <li class="text-sm text-gray-800" x-cloak x-text="$store.pageName?.name ?? ''"></li>
            </ol>
        </nav>
    </div>

    <div class="mt-4 rounded-2xl border border-gray-200 bg-white px-5 py-4 sm:px-6 sm:py-5">
        @if ($isLocked)
            <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                {{ $lockMessage ?: 'This stock receive is ' . $status . ' and cannot be edited.' }}
            </div>
        @elseif ($isPostedAdjustmentMode)
            <div class="mb-4 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-700">
                Posted stock receive can be adjusted before settlement. Purchase order, supplier, store, and item
                structure are locked to keep stock history consistent.
            </div>
        @endif

        <form wire:submit.prevent="saveChanges">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
                <div>
                    <label for="receive_no" class="text-sm font-medium text-gray-700">Receive No *</label>
                    <input id="receive_no" type="text" wire:model="receive_no" @disabled($isLocked || $isPostedAdjustmentMode)
                        class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                    <x-input-error for="receive_no" class="mt-1" />
                </div>

                <div>
                    <label for="receive_date" class="text-sm font-medium text-gray-700">Receive Date *</label>
                    <input id="receive_date" type="date" wire:model="receive_date" class="flatpickr-only-date" @disabled($isLocked)
                        class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                    <x-input-error for="receive_date" class="mt-1" />
                </div>

                <div>
                    <label for="purchase_order_id" class="text-sm font-medium text-gray-700">Linked Purchase
                        Order</label>
                    <x-searchable-select>
                        <select id="purchase_order_id" wire:model.live="purchase_order_id" @disabled($isLocked || $isStructureLocked)
                            class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                            <option value="">No purchase order</option>
                            @foreach ($purchaseOrders as $purchaseOrder)
                                <option value="{{ $purchaseOrder->id }}">
                                    {{ $purchaseOrder->po_no }}
                                </option>
                            @endforeach
                        </select>
                    </x-searchable-select>
                    <x-input-error for="purchase_order_id" class="mt-1" />
                    @if ($poSelectionNotice)
                        <p class="mt-1 text-xs text-amber-600">{{ $poSelectionNotice }}</p>
                    @endif
                    @if ($poLinked)
                        <p class="mt-1 text-xs text-indigo-600">Only pending PO items are allowed in this receive.</p>
                    @endif
                </div>

                <div>
                    <label for="supplier_id" class="text-sm font-medium text-gray-700">Supplier</label>
                    <x-searchable-select>
                        <select id="supplier_id" wire:model.live="supplier_id" @disabled($isLocked || $isStructureLocked)
                            class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                            <option value="">Select supplier</option>
                            @foreach ($suppliers as $supplier)
                                <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                            @endforeach
                        </select>
                    </x-searchable-select>
                    <x-input-error for="supplier_id" class="mt-1" />
                </div>

                <div>
                    <label for="supplier_voucher" class="text-sm font-medium text-gray-700">Supplier Voucher</label>
                    <input id="supplier_voucher" type="text" wire:model="supplier_voucher"
                        @disabled($isLocked)
                        class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                    <x-input-error for="supplier_voucher" class="mt-1" />
                </div>
                <div>
                    <label for="store_receiver_no" class="text-sm font-medium text-gray-700">Store Receive Number</label>
                    <input id="store_receiver_no" type="text" wire:model="store_receiver_no"
                        @disabled($isLocked)
                        class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                    <x-input-error for="store_receiver_no" class="mt-1" />
                </div>

                <div>
                    <label for="store_id" class="text-sm font-medium text-gray-700">Central Store *</label>
                    <x-searchable-select>
                        <select id="store_id" wire:model="store_id" @disabled($isLocked || $isStructureLocked)
                            class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                            <option value="">Select central store</option>
                            @foreach ($stores as $store)
                                <option value="{{ $store->id }}">{{ $store->name }} ({{ $store->code }})</option>
                            @endforeach
                        </select>
                    </x-searchable-select>
                    <x-input-error for="store_id" class="mt-1" />
                </div>

                <div class="md:col-span-2 xl:col-span-2">
                    <label for="remarks" class="text-sm font-medium text-gray-700">Remarks</label>
                    <input id="remarks" type="text" wire:model="remarks" @disabled($isLocked)
                        class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                    <x-input-error for="remarks" class="mt-1" />
                </div>
                <div class="md:col-span-2 xl:col-span-2">
                    <div class="md:col-span-2 xl:col-span-4" x-data="{ openImageModal: false }">
                        <label for="image_receipt" class="text-sm font-medium text-gray-700">Upload Receipt</label>


                        <button type="button" id="image_receipt" @click="openImageModal = true"
                            class="flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                            Manage Receipt
                        </button>

                        <div x-show="openImageModal" x-cloak
                            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                            <div @click.outside="openImageModal = false"
                                class="w-full max-w-4xl rounded-2xl bg-white p-6 shadow-xl">

                                <div class="mb-4 flex items-center justify-between">
                                    <h2 class="text-lg font-semibold text-gray-800">Stock Receive Images</h2>

                                    <button type="button" @click="openImageModal = false"
                                        class="rounded-lg px-3 py-1 text-sm text-gray-500 hover:bg-gray-100">
                                        Close
                                    </button>
                                </div>

                                {{-- Media Picker --}}
                                <x-media-picker-field field="images" :value="$images"
                                    placeholder="Click to upload files" :multiple="true" type="all"
                                    label="Manage images" required="false" />
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Add or remove attachments;
                                    Upto 2MB Size Allowed. saved when you click "Save or save post".</p>

                                {{-- Saved Images --}}
                                @if (!empty($images))
                                    <div class="mt-6">
                                        <h3 class="mb-3 text-sm font-semibold text-gray-700">Saved Images</h3>

                                        <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
                                            @foreach ($images as $index => $imageId)
                                                <div class="rounded-xl border border-gray-200 bg-gray-50 p-3">
                                                    <img src="{{ file_path($imageId) }}"
                                                        class="h-28 w-full rounded-lg object-cover"
                                                        alt="Stock receive image">

                                                    <div class="mt-3 flex items-center gap-2">
                                                        <a href="{{ file_path($imageId) }}"
                                                            data-fancybox="stock-receive-images"
                                                            data-caption="Stock Receive Image {{ $index + 1 }}"
                                                            class="flex-1 rounded-lg bg-indigo-600 px-3 py-2 text-center text-xs font-medium text-white hover:bg-indigo-700">
                                                            View
                                                        </a>

                                                        <a href="{{ file_path($imageId) }}" download
                                                            class="flex-1 rounded-lg border border-gray-300 bg-white px-3 py-2 text-center text-xs font-medium text-gray-700 hover:bg-gray-100">
                                                            Download
                                                        </a>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @else
                                    <p class="mt-4 text-sm text-gray-500">No images selected yet.</p>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-6 flex items-center justify-between">
                <h3 class="text-base font-semibold text-gray-800">Receive Items</h3>
                @if (!$isLocked && !$isStructureLocked && !$poLinked)
                    <button type="button" wire:click="addItem"
                        class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-50">
                        <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                            stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                        Add Item
                    </button>
                @endif
            </div>

            <div class="mt-3 overflow-hidden rounded-xl border border-gray-200">
                <div class="max-w-full overflow-x-auto">
                    <table class="inv-cards inv-cards-form min-w-full">
                        <thead>
                            <tr class="border-b border-gray-100 bg-gray-50">
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500">Product *</th>
                                @if ($poLinked)
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500">
                                        {{ $isPostedAdjustmentMode ? 'Max Qty' : 'PO Pending' }}</th>
                                @endif
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500">Quantity *</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500">Unit Price *</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500">Total *</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500">Remarks</th>
                                <th class="px-4 py-3 text-right text-xs font-medium text-gray-500">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($items as $index => $item)
                                @php
                                    $pendingQty = $this->pendingQuantityForIndex($index);
                                @endphp
                                <tr>
                                    <td data-label="Product *" class="px-4 py-3 min-w-[260px]">
                                        <input type="hidden" wire:model="items.{{ $index }}.id">
                                        <input type="hidden"
                                            wire:model="items.{{ $index }}.purchase_order_item_id">
                                        <x-searchable-select>
                                            <select wire:model.live="items.{{ $index }}.product_id"
                                                @disabled($isLocked || $isStructureLocked || $poLinked)
                                                class="h-10 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                                                <option value="">Select product</option>
                                                @foreach ($products as $product)
                                                    <option value="{{ $product->id }}">
                                                        {{ $product->name }}{{ $product->sku ? ' (' . $product->sku . ')' : '' }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </x-searchable-select>
                                        <x-input-error for="items.{{ $index }}.product_id" class="mt-1" />
                                    </td>

                                    @if ($poLinked)
                                        <td data-label="{{ $isPostedAdjustmentMode ? 'Max Qty' : 'PO Pending' }}" class="px-4 py-3 min-w-[130px]">
                                            <p class="text-sm text-gray-700">{{ number_format($pendingQty, 3) }} <x-unit :of="$products->firstWhere('id', (int) ($item['product_id'] ?? 0))?->unit_name" /></p>
                                        </td>
                                    @endif

                                    <td data-label="Quantity *" class="px-4 py-3 min-w-[140px]">
                                        <input type="number" min="0.001" step="0.001"
                                            wire:model.live="items.{{ $index }}.quantity"
                                            @disabled($isLocked)
                                            class="h-10 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                                        <x-unit :of="$products->firstWhere('id', (int) ($item['product_id'] ?? 0))?->unit_name" />
                                        <x-input-error for="items.{{ $index }}.quantity" class="mt-1" />
                                    </td>

                                    <td data-label="Unit Price *" class="px-4 py-3 min-w-[140px]">
                                        <input type="number" min="0" step="0.01"
                                            wire:model.lazy="items.{{ $index }}.unit_price"
                                            @disabled($isLocked)
                                            class="h-10 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                                        <x-input-error for="items.{{ $index }}.unit_price" class="mt-1" />
                                    </td>

                                    <td data-label="Total *" class="px-4 py-3 min-w-[140px]">
                                        <input type="number" min="0" step="0.01"
                                            wire:model.live="items.{{ $index }}.total_price"
                                            @disabled($isLocked || $isPostedAdjustmentMode)
                                            class="h-10 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                                        <x-input-error for="items.{{ $index }}.total_price" class="mt-1" />
                                    </td>

                                    <td data-label="Remarks" class="px-4 py-3 min-w-[200px]">
                                        <input type="text" wire:model="items.{{ $index }}.remarks"
                                            @disabled($isLocked)
                                            class="h-10 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500">
                                        <x-input-error for="items.{{ $index }}.remarks" class="mt-1" />
                                    </td>

                                    <td data-label="Action" class="px-4 py-3 text-right">
                                        @if (!$isLocked && !$isStructureLocked)
                                            <button type="button" wire:click="removeItem({{ $index }})"
                                                class="inline-flex items-center rounded-lg border border-red-200 px-3 py-2 text-xs font-medium text-red-600 hover:bg-red-50">
                                                Remove
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="mt-6 w-full max-w-md rounded-xl border border-gray-200 bg-gray-50 p-4 ml-auto">

                <h3 class="mb-3 text-sm font-semibold text-gray-700">Summary</h3>
                <div class="mb-1 flex items-center justify-between">
                    <div class="rounded-lg bg-gray-50 px-2 py-1 text-right">
                        <p class="text-xs text-gray-500">Sub Total</p>
                    </div>
                    <div>
                        <p class="text-lg font-semibold text-gray-800">{{ number_format($subTotalAmount, 2) }}</p>
                    </div>
                </div>
                <div class="mb-1 flex items-center justify-between" x-data="{ editingDiscount: false }">
                    <div class="rounded-lg bg-gray-50 px-2 py-1 text-right">
                        <p class="text-xs text-gray-500 inline-flex items-center">Discount Amount
                            <span class="text-xs text-gray-400 ml-1  cursor-pointer hover:text-black"
                                @click="editingDiscount = !editingDiscount">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                    stroke-width="1.5" stroke="currentColor" class="size-4">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                                </svg>
                            </span>
                        </p>
                    </div>
                    <div>
                        <p x-show="!editingDiscount" class="text-lg font-semibold text-gray-800">
                            {{ number_format($discountAmount, 2) }}</p>

                        <input x-show="editingDiscount" type="text" wire:model.lazy="discountAmount"
                            @disabled($isLocked) placeholder="0.00"
                            class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500 text-right">
                    </div>
                </div>
                <div class="mb-1 flex items-center justify-between">
                    <div class="rounded-lg bg-gray-50 px-2 py-1 text-right">
                        <p class="text-xs text-gray-500">Total Amount</p>
                    </div>
                    <div>
                        <p class="text-lg font-semibold text-gray-800">{{ number_format($totalAmount, 2) }}</p>
                    </div>
                </div>
                <div class="mb-1 flex items-center justify-between" x-data="{ editingDiscount: false }">
                    <div class="rounded-lg bg-gray-50 px-2 py-1 text-right">
                        <p class="text-xs text-gray-500 inline-flex items-center">Shipping Cost
                            <span class="text-xs text-gray-400 ml-1  cursor-pointer hover:text-black"
                                @click="editingDiscount = !editingDiscount">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                    stroke-width="1.5" stroke="currentColor" class="size-4">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                                </svg>
                            </span>
                        </p>
                    </div>
                    <div>
                        <p x-show="!editingDiscount" class="text-lg font-semibold text-gray-800">
                            {{ number_format($shippingCost, 2) }}</p>

                        <input x-show="editingDiscount" type="text" wire:model.lazy="shippingCost"
                            @disabled($isLocked) placeholder="0.00"
                            class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500 text-right">
                    </div>
                </div>
                <hr class="my-2 border-gray-300">

                <div class="mb-1 flex items-center justify-between">
                    <div class="rounded-lg bg-gray-50 px-2 py-1 text-right">
                        <p class="text-xs text-gray-800">Grand Total</p>
                    </div>
                    <div>
                        <p class="text-lg font-semibold text-gray-800">{{ number_format($grandTotal, 2) }}</p>
                    </div>
                </div>
                                <div class="mb-1 flex items-center justify-between" x-data="{ editingDiscount: false }">
                    <div class="rounded-lg bg-gray-50 px-2 py-1 text-right">
                        <p class="text-xs text-gray-500 inline-flex items-center">Paid Amount
                            <span class="text-xs text-gray-400 ml-1  cursor-pointer hover:text-black"
                                @click="editingDiscount = !editingDiscount">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                    stroke-width="1.5" stroke="currentColor" class="size-4">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                                </svg>
                            </span>
                        </p>
                    </div>
                    <div>
                        <p x-show="!editingDiscount" class="text-lg font-semibold text-gray-800">
                            {{ number_format($paidAmount, 2) }}</p>

                        <input x-show="editingDiscount" type="text" wire:model.lazy="paidAmount"
                            @disabled($isLocked) placeholder="0.00"
                            class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none disabled:bg-gray-50 disabled:text-gray-500 text-right">
                    </div>
                </div>
                <hr class="my-2 border-gray-300">

                <div class="mb-1 flex items-center justify-between">
                    <div class="rounded-lg bg-gray-50 px-2 py-1 text-right">
                        <p class="text-xs text-gray-800">Due Amount</p>
                    </div>
                    <div>
                        <p class="text-lg font-semibold text-gray-800">{{ number_format($dueAmount, 2) }}</p>
                    </div>
                </div>


            </div>
            <div class="inv-form-bar mt-6 flex flex-wrap items-center justify-end gap-3">
                <a href="{{ route('admin.inventory.stock-receives.index') }}"
                    class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50">
                    Cancel
                </a>

                @if (!$isLocked)
                    @if ($isPostedAdjustmentMode)
                        @can('inventory.stock.receive.update')
                            <button type="submit"
                                class="inline-flex items-center rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800">
                                Update Receive
                            </button>
                        @endcan
                    @else
                        @can($editMode ? 'inventory.stock.receive.update' : 'inventory.stock.receive.create')
                            <button type="submit"
                                class="inline-flex items-center rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800">
                                Save Draft
                            </button>
                        @endcan

                        @can('inventory.stock.receive.post')
                            <button type="button" wire:click="postNow"
                                class="inline-flex items-center rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-emerald-700">
                                Save & Post
                            </button>
                        @endcan
                    @endif
                @endif
            </div>
        </form>
    </div>
</div>
