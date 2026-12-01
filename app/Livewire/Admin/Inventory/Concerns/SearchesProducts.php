<?php

namespace App\Livewire\Admin\Inventory\Concerns;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;

/**
 * Live product suggestions for autocomplete inputs (called from Alpine via $wire.searchProducts()).
 */
trait SearchesProducts
{
    /**
     * @return array<int, array{id:int, name:string, sku:?string, unit:?string}>
     */
    public function searchProducts(string $term = ''): array
    {
        $term = trim($term);

        if ($term === '' || ! auth()->check()) {
            return [];
        }

        $escaped = addcslashes($term, '%_\\');

        return Product::query()
            ->active()
            ->where(fn (Builder $q) => $q->where('name', 'like', "%{$escaped}%")->orWhere('sku', 'like', "%{$escaped}%"))
            // Names starting with the typed text first, then shorter names
            ->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', ["{$escaped}%"])
            ->orderByRaw('CHAR_LENGTH(name)')
            ->limit(10)
            ->get(['id', 'name', 'sku', 'unit'])
            ->map(fn (Product $p): array => [
                'id' => (int) $p->id,
                'name' => (string) $p->name,
                'sku' => $p->sku,
                'unit' => $p->unit,
            ])
            ->all();
    }
}
