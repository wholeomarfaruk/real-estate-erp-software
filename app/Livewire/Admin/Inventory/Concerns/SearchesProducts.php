<?php

namespace App\Livewire\Admin\Inventory\Concerns;

use App\Models\Product;
use App\Services\Inventory\ProductNameMatcher;
use Illuminate\Database\Eloquent\Builder;

/**
 * Live product suggestions for autocomplete inputs (called from Alpine via $wire.searchProducts()).
 */
trait SearchesProducts
{
    /**
     * Products that contain every typed word, in any order. When there are none, the ones with a
     * similar name (marked `similar`), so a spelling mistake still finds the product.
     *
     * @return array<int, array{id:int, name:string, sku:?string, unit:?string, similar:bool}>
     */
    public function searchProducts(string $term = ''): array
    {
        $term = trim($term);

        if ($term === '' || ! auth()->check()) {
            return [];
        }

        $escaped = addcslashes($term, '%_\\');

        $words = ProductNameMatcher::words($term);

        $products = Product::query()
            ->active()
            ->where(function (Builder $q) use ($escaped, $words): void {
                $q->where('name', 'like', "%{$escaped}%")->orWhere('sku', 'like', "%{$escaped}%");

                if ($words !== []) {
                    $q->orWhere(function (Builder $all) use ($words): void {
                        foreach ($words as $word) {
                            $all->where('name', 'like', "%{$word}%");
                        }
                    });
                }
            })
            // Names starting with the typed text first, then names containing it, then shorter names
            ->orderByRaw('CASE WHEN name LIKE ? THEN 0 WHEN name LIKE ? THEN 1 ELSE 2 END', ["{$escaped}%", "%{$escaped}%"])
            ->orderByRaw('LENGTH(name)')
            ->limit(10)
            ->get(['id', 'name', 'sku', 'unit']);

        $similar = $products->isEmpty();

        return ($similar ? app(ProductNameMatcher::class)->similar($term, 5) : $products)
            ->map(fn (Product $p): array => [
                'id' => (int) $p->id,
                'name' => (string) $p->name,
                'sku' => $p->sku,
                'unit' => $p->unit,
                'similar' => $similar,
            ])
            ->all();
    }
}
