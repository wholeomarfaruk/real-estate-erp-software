<div class="divide-y divide-gray-100 rounded-xl border border-gray-200 bg-white">
    @forelse ($payments as $payment)
        <div class="flex items-center justify-between gap-3 px-4 py-3">
            <div class="min-w-0">
                <p class="font-medium">{{ $payment['for'] }}</p>
                <p class="text-xs text-gray-500">{{ collect([$payment['date'] ? \Illuminate\Support\Carbon::parse($payment['date'])->format('d M Y') : null, $payment['method'] ? \Illuminate\Support\Str::headline($payment['method']) : null, $payment['reference']])->filter()->join(' · ') }}</p>
            </div>
            <p class="shrink-0 font-semibold tabular-nums">৳{{ number_format($payment['amount'], 2) }}</p>
        </div>
    @empty
        <p class="px-4 py-6 text-center text-sm text-gray-500">No payments yet.</p>
    @endforelse
</div>
