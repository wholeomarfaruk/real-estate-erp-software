<div wire:poll.30s class="rounded-2xl border border-gray-200 bg-white shadow-sm">
    <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-4 py-4 sm:px-5">
        <h2 class="text-base font-semibold text-gray-900">Waiting for your approval</h2>
        <span class="inline-flex min-w-7 items-center justify-center rounded-full px-2 py-1 text-sm font-semibold {{ $waitingCount ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700' }}">{{ $waitingCount }}</span>
    </div>

    {{-- Browsers only allow asking for permission after a tap --}}
    <div x-data="{ ask: 'Notification' in window && 'PushManager' in window && Notification.permission === 'default' }" x-cloak x-show="ask"
        class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 bg-indigo-50 px-4 py-3 sm:px-5">
        <p class="text-sm text-indigo-900">Get a message on this device when a new order needs you.</p>
        <button type="button" @click="window.registerWebPush().finally(() => ask = Notification.permission === 'default')"
            class="inline-flex h-11 items-center rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700">Turn on notifications</button>
    </div>

    @if ($orders->isEmpty())
        <p class="px-5 py-10 text-center text-sm text-gray-500">Nothing is waiting for you right now.</p>
    @endif

    <div class="grid grid-cols-1 gap-3 p-3 empty:hidden sm:p-4 lg:grid-cols-2">
        @foreach ($orders as $order)
            @php $total = $order->chairmanTotal(); @endphp
            <div wire:key="approval-{{ $order->id }}" x-data="{ items: false }" class="flex flex-col rounded-xl border border-gray-200 p-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-900">{{ $order->po_no }}</p>
                        <p class="text-xs text-gray-500">{{ optional($order->order_date)->format('d M, Y') }}</p>
                    </div>
                    <p class="shrink-0 text-xl font-bold text-gray-900">{{ number_format($total, 2) }}</p>
                </div>

                <dl class="mt-3 grid grid-cols-2 gap-3 text-sm">
                    <div class="min-w-0"><dt class="text-xs text-gray-500">Requested by</dt><dd class="font-medium text-gray-800">{{ $order->requester?->name ?? 'N/A' }}</dd></div>
                    <div class="min-w-0"><dt class="text-xs text-gray-500">Supplier</dt><dd class="font-medium text-gray-800">{{ $order->supplier?->name ?? 'N/A' }}</dd></div>
                    <div class="min-w-0"><dt class="text-xs text-gray-500">Store</dt><dd class="font-medium text-gray-800">{{ $order->store?->name ?? 'N/A' }}</dd></div>
                    <div class="min-w-0"><dt class="text-xs text-gray-500">Payment</dt><dd class="font-medium text-gray-800">{{ $order->purchase_mode?->label() ?? 'N/A' }}</dd></div>
                </dl>

                @if ($order->remarks)
                    <p class="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700">{{ $order->remarks }}</p>
                @endif

                <div class="mt-2 flex items-center justify-between">
                    <button type="button" @click="items = !items" :aria-expanded="items" class="inline-flex min-h-11 items-center text-sm font-medium text-indigo-600">
                        <span x-text="items ? 'Hide items' : 'Show items ({{ $order->items->count() }})'">Show items ({{ $order->items->count() }})</span>
                    </button>
                    <a href="{{ route('admin.inventory.purchase-orders.view', $order) }}" class="inline-flex min-h-11 items-center text-sm font-medium text-gray-600 hover:text-gray-900">Full details ›</a>
                </div>

                <ul x-cloak x-show="items" class="mb-3 divide-y divide-gray-100 rounded-lg border border-gray-100 px-3">
                    @foreach ($order->items as $item)
                        <li class="flex items-start justify-between gap-3 py-2 text-sm">
                            <span class="min-w-0">
                                <span class="block text-gray-800">{{ $item->product?->name ?? 'N/A' }}</span>
                                <span class="block text-xs text-gray-500">{{ rtrim(rtrim(number_format($item->chairmanQuantity(), 3), '0'), '.') }} {{ $item->unit_name }} × {{ number_format($item->chairmanUnitPrice(), 2) }}</span>
                            </span>
                            <span class="shrink-0 font-medium text-gray-800">{{ number_format($item->chairmanQuantity() * $item->chairmanUnitPrice(), 2) }}</span>
                        </li>
                    @endforeach
                </ul>

                <div class="mt-auto grid grid-cols-2 gap-2 pt-1"
                    x-data="{
                        async ask(action, title, button, color, args) {
                            const answer = await Swal.fire({
                                title, text: @js($order->po_no.' · '.number_format($total, 2)),
                                input: 'textarea', inputPlaceholder: 'Note (optional)',
                                showCancelButton: true, confirmButtonText: button, confirmButtonColor: color, reverseButtons: true,
                            });
                            if (answer.isConfirmed) await $wire[action](...args, answer.value || null);
                        }
                    }">
                    <button type="button" wire:loading.attr="disabled"
                        @click="ask('reject', 'Reject this order?', 'Reject', '#dc2626', [{{ $order->id }}])"
                        class="h-12 rounded-lg border border-red-300 bg-white text-sm font-semibold text-red-700 hover:bg-red-50 disabled:opacity-60">Reject</button>
                    <button type="button" wire:loading.attr="disabled"
                        @click="ask('approve', 'Approve this order?', 'Approve', '#059669', [{{ $order->id }}, {{ $total }}])"
                        class="h-12 rounded-lg bg-emerald-600 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-60">Approve</button>
                </div>
            </div>
        @endforeach
    </div>

    @if ($waitingCount > $orders->count())
        <div class="px-4 pb-4">
            <button type="button" wire:click="showMore" class="h-11 w-full rounded-lg border border-gray-300 text-sm font-medium text-gray-700 hover:bg-gray-50">Show more</button>
        </div>
    @endif
</div>
