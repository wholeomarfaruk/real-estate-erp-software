<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockRequest;
use App\Models\StockRequestItem;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Items a site engineer typed because the product was not in the list. The store
 * keeper links them to a product, or adds the product, before the request can be approved.
 */
class UnlistedItemService
{
    public function __construct(
        private readonly StockRequestService $stockRequests,
        private readonly StockRequestNotifier $notifier,
    ) {
    }

    /**
     * One row per typed name and unit, so the same product asked for on several requests is handled once.
     *
     * @param  Closure|null  $restrict  limits the stock request query to what the user may see
     * @return Collection<string, array{key:string, name:string, unit:?string, quantity:float, items:Collection<int, StockRequestItem>}>
     */
    public function groups(?Closure $restrict = null): Collection
    {
        return StockRequestItem::query()
            ->awaitingProduct()
            ->when($restrict, fn ($query) => $query->whereHas('stockRequest', $restrict))
            ->with(['stockRequest.requesterStore:id,name', 'stockRequest.project:id,name', 'stockRequest.requester:id,name'])
            ->orderBy('id')
            ->get()
            ->groupBy(fn (StockRequestItem $item): string => md5(
                ProductNameMatcher::normalize($item->product_name).'|'.ProductNameMatcher::normalize($item->unit)
            ))
            ->map(fn (Collection $items, string $key): array => [
                'key' => $key,
                'name' => trim((string) $items->first()->product_name),
                'unit' => filled($items->first()->unit) ? trim($items->first()->unit) : null,
                'quantity' => round((float) $items->sum('quantity'), 3),
                'items' => $items->values(),
            ]);
    }

    /**
     * Product each of these typed names was linked to last time.
     *
     * @param  iterable<string>  $names
     * @return array<string, Product> normalized name => product
     */
    public function linkedBefore(iterable $names): array
    {
        $wanted = collect($names)->map(fn (string $name): string => ProductNameMatcher::normalize($name))->filter()->unique();

        if ($wanted->isEmpty()) {
            return [];
        }

        $found = [];
        // What linking writes after the name: "(bag)" or "(4 bag)". Other brackets belong to the name.
        $units = ProductUnit::query()->pluck('name')->filter()->map(fn (string $unit): string => preg_quote(mb_strtolower($unit), '/'))->implode('|');
        $unitNote = '/ \((?:[\d.]+ )?(?:'.($units ?: '(?!)').')\)$/u';

        StockRequestItem::query()
            ->whereHas('product', fn ($query) => $query->active())
            ->where(function ($query) use ($wanted): void {
                foreach ($wanted as $name) {
                    $query->orWhere('remarks', 'like', '%Requested as: '.addcslashes($name, '%_\\').'%');
                }
            })
            ->with('product:id,name,sku,unit,product_unit_id')
            ->latest('id')
            ->limit(200)
            ->get()
            ->each(function (StockRequestItem $item) use ($wanted, $unitNote, &$found): void {
                foreach (explode(' | ', (string) $item->remarks) as $part) {
                    if (! str_starts_with($part, 'Requested as: ')) {
                        continue;
                    }

                    $typed = ProductNameMatcher::normalize(substr($part, strlen('Requested as: ')));
                    $name = $wanted->first(fn (string $name): bool => $typed === $name
                        || preg_replace($unitNote, '', $typed) === $name);

                    if ($name !== null) {
                        $found[$name] ??= $item->product;
                    }
                }
            });

        return $found;
    }

    /**
     * @param  Collection<int, StockRequestItem>  $items
     * @param  float  $factor  how many product units one requested unit is (1 bag = 50 kg: 50)
     */
    public function link(Collection $items, int $productId, float $factor = 1): void
    {
        DB::transaction(function () use ($items, $productId, $factor): void {
            foreach ($items as $item) {
                $this->stockRequests->linkItemToProduct($item, $productId, $factor, merge: true);
            }
        });

        $this->notifyReady($items);
    }

    /**
     * @param  Collection<int, StockRequestItem>  $items
     * @param  array{name:string, category_id:int, unit:string}  $product
     */
    public function createAndLink(Collection $items, array $product, float $factor = 1): Product
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $product['name']));

        $created = DB::transaction(function () use ($items, $product, $name, $factor): Product {
            $existing = Product::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();

            if ($existing) {
                throw new \DomainException($existing->status?->value === 'active'
                    ? $existing->name.' is already in the product list. Link to it instead.'
                    : $existing->name.' is in the product list but not active. Make it active, then link to it.');
            }

            $created = Product::query()->create([
                'name' => $name,
                'category_id' => $product['category_id'],
                'unit' => $product['unit'],
                'status' => 'active',
            ]);

            foreach ($items as $item) {
                $this->stockRequests->linkItemToProduct($item, $created->id, $factor, merge: true);
            }

            return $created;
        });

        $this->notifyReady($items);

        return $created;
    }

    /** Requests with nothing left to link can be approved now. */
    private function notifyReady(Collection $items): void
    {
        StockRequest::query()
            ->whereKey($items->pluck('stock_request_id')->unique()->all())
            ->whereDoesntHave('items', fn ($query) => $query->whereNull('product_id'))
            ->get()
            ->each(fn (StockRequest $request) => $this->notifier->productsLinked($request));
    }
}
