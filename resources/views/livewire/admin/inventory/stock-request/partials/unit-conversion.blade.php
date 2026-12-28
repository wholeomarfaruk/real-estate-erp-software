{{-- Asks how many product units one requested unit is. Uses $group, $productUnit, $unitsDiffer and the `factor` property. --}}
@if ($unitsDiffer)
    <div>
        <p class="text-xs text-gray-600">Requested in {{ $group['unit'] }}, but the product is counted in {{ $productUnit }}.</p>
        <div class="mt-1 flex items-center gap-2 text-sm text-gray-800">
            <label for="unit-factor" class="shrink-0">1 {{ $group['unit'] }} =</label>
            <input id="unit-factor" type="number" inputmode="decimal" step="any" min="0" wire:model.live.debounce.400ms="factor"
                class="h-10 w-28! rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800">
            <span>{{ $productUnit }}</span>
        </div>
        @if (is_numeric($factor) && $factor > 0)
            <p class="mt-1 text-xs text-gray-600">{{ (float) $group['quantity'] }} {{ $group['unit'] }} will become {{ round($group['quantity'] * (float) $factor, 3) }} {{ $productUnit }}.</p>
        @endif
        <x-input-error for="factor" class="mt-1" />
    </div>
@endif
