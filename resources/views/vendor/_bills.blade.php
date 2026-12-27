<div class="divide-y divide-gray-100 rounded-xl border border-gray-200 bg-white">
    @forelse ($bills as $bill)
        @php $review = $bill->status === \App\Enums\Inventory\PurchaseInvoiceStatus::PENDING; @endphp
        <a href="{{ route('vendor.bills.show', $bill->id) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
            <span class="min-w-0">
                <span class="block font-medium">{{ $bill->invoice_no }}</span>
                <span class="block text-xs text-gray-500">{{ $bill->invoice_date?->format('d M Y') }}{{ $bill->supplier_invoice_no ? ' · Your no. ' . $bill->supplier_invoice_no : '' }}</span>
            </span>
            <span class="shrink-0 text-right">
                <span class="block font-semibold tabular-nums">৳{{ number_format($bill->total_amount, 2) }}</span>
                <span class="block text-xs {{ ! $review && $bill->due_amount > 0 ? 'text-orange-700' : 'text-gray-500' }}">
                    {{ $review ? 'Under review' : ($bill->due_amount > 0 ? 'Due ৳' . number_format($bill->due_amount, 2) : 'Paid') }}
                </span>
            </span>
        </a>
    @empty
        <p class="px-4 py-6 text-center text-sm text-gray-500">{{ $empty ?? 'No bills yet.' }}</p>
    @endforelse
</div>
