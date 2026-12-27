{{-- $rows: [name, qty, unit, price, total][] --}}
<div class="divide-y divide-gray-100 rounded-xl border border-gray-200 bg-white">
    @foreach ($rows as [$name, $qty, $unit, $price, $total])
        <div class="flex items-center justify-between gap-3 px-4 py-3">
            <div class="min-w-0">
                <p class="font-medium">{{ $name }}</p>
                <p class="text-xs text-gray-500">{{ rtrim(rtrim(number_format($qty, 3), '0'), '.') }} {{ $unit }} × ৳{{ number_format($price, 2) }}</p>
            </div>
            <p class="shrink-0 tabular-nums">৳{{ number_format($total, 2) }}</p>
        </div>
    @endforeach
</div>
