<div class="divide-y divide-gray-100 rounded-xl border border-gray-200 bg-white">
    @forelse ($orders as $order)
        <a href="{{ route('vendor.orders.show', $order->id) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
            <span class="min-w-0">
                <span class="block font-medium">{{ $order->po_no }}</span>
                <span class="block text-xs text-gray-500">{{ $order->order_date?->format('d M Y') }} · {{ $order->status === \App\Enums\Inventory\PurchaseOrderStatus::APPROVED ? 'Waiting for delivery' : $order->status->label() }}</span>
            </span>
            <span class="shrink-0 font-semibold tabular-nums">৳{{ number_format($order->chairmanTotal(), 2) }}</span>
        </a>
    @empty
        <p class="px-4 py-6 text-center text-sm text-gray-500">No orders yet.</p>
    @endforelse
</div>
