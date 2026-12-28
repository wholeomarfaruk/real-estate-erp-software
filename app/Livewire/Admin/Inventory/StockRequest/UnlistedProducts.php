<?php

namespace App\Livewire\Admin\Inventory\StockRequest;

use App\Livewire\Admin\Inventory\Concerns\InteractsWithInventoryAccess;
use App\Livewire\Admin\Inventory\Concerns\SearchesProducts;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\StockRequest;
use App\Models\StockRequestItem;
use App\Services\Inventory\ProductNameMatcher;
use App\Services\Inventory\UnlistedItemService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Products typed by hand on submitted stock requests. The store keeper links each one
 * to a product of the list, or adds it as a new product.
 */
class UnlistedProducts extends Component
{
    use InteractsWithInventoryAccess;
    use SearchesProducts;
    use WithPagination;

    private const PER_PAGE = 15;

    /** Show the items of one stock request only. */
    #[Url(as: 'request')]
    public ?string $requestId = null;

    public string $search = '';

    /** Row that is open, and what it is open for: link or create. */
    public ?string $openKey = null;

    public string $mode = '';

    public ?int $productId = null;

    public string $name = '';

    public ?int $category_id = null;

    public string $unit = '';

    /** Product units in one requested unit; asked only when the units differ. */
    public ?string $factor = null;

    protected string $paginationTheme = 'tailwind';

    public function mount(): void
    {
        $this->authorizeLinking();

        // Coming from a request page with a product already chosen.
        $itemId = request()->integer('item');
        $group = $itemId ? $this->groups()->first(fn (array $group): bool => $group['items']->contains('id', $itemId)) : null;

        if ($group) {
            $this->chooseProduct($group['key'], request()->integer('product'));
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->closeRow();
    }

    public function updatedUnit(): void
    {
        $this->factor = null;
        $this->resetErrorBag('factor');
    }

    public function showAll(): void
    {
        $this->requestId = null;
        $this->resetPage();
        $this->closeRow();
    }

    public function chooseProduct(string $key, int $productId): void
    {
        $this->authorizeLinking();
        $this->closeRow();

        if (! $this->group($key) || ! Product::query()->active()->whereKey($productId)->exists()) {
            $this->changedMeanwhile();

            return;
        }

        $this->openKey = $key;
        $this->mode = 'link';
        $this->productId = $productId;
    }

    public function newProduct(string $key): void
    {
        $this->authorizeLinking();
        $this->authorizePermission('inventory.product.create');
        $this->closeRow();

        if (! $group = $this->group($key)) {
            $this->changedMeanwhile();

            return;
        }

        $this->openKey = $key;
        $this->mode = 'create';
        $this->name = $group['name'];
        $this->unit = (string) $this->unitNames()->first(fn (string $unit): bool => $this->sameUnit($unit, $group['unit']));
    }

    public function closeRow(): void
    {
        $this->reset(['openKey', 'mode', 'productId', 'name', 'category_id', 'unit', 'factor']);
        $this->resetErrorBag();
    }

    public function link(): void
    {
        $this->authorizeLinking();

        $group = $this->mode === 'link' ? $this->group($this->openKey) : null;
        $product = Product::query()->active()->find($this->productId);

        if (! $group || ! $product) {
            $this->closeRow();
            $this->changedMeanwhile();

            return;
        }

        $factor = $this->validatedFactor($group['unit'], $product->unit_name);

        $this->finish(
            fn () => app(UnlistedItemService::class)->link($group['items'], $product->id, $factor),
            $group['name'].' linked to '.$product->name.'.'
        );
    }

    public function createProduct(): void
    {
        $this->authorizeLinking();
        $this->authorizePermission('inventory.product.create');

        $group = $this->mode === 'create' ? $this->group($this->openKey) : null;

        if (! $group) {
            $this->closeRow();
            $this->changedMeanwhile();

            return;
        }

        $this->name = trim($this->name);
        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'integer', 'exists:product_categories,id'],
            'unit' => ['required', 'string', 'exists:product_units,name'],
        ], attributes: ['category_id' => 'category']);

        $factor = $this->validatedFactor($group['unit'], $data['unit']);

        $this->finish(
            fn () => app(UnlistedItemService::class)->createAndLink($group['items'], $data, $factor),
            $data['name'].' added to the product list and linked.'
        );
    }

    public function render(): View
    {
        $groups = $this->groups()
            ->when($this->search !== '', fn (Collection $groups): Collection => $groups->filter(
                fn (array $group): bool => str_contains(mb_strtolower($group['name']), mb_strtolower(trim($this->search)))
                    || $group['items']->contains(fn (StockRequestItem $item): bool => str_contains(
                        mb_strtolower($item->stockRequest->request_no.' '.$item->stockRequest->requesterStore?->name.' '.$item->stockRequest->project?->name),
                        mb_strtolower(trim($this->search))
                    ))
            ));

        // The last page is gone once its rows are linked.
        $page = min($this->getPage(), max(1, (int) ceil($groups->count() / self::PER_PAGE)));
        $rows = $groups->forPage($page, self::PER_PAGE);
        $open = $rows->get((string) $this->openKey);
        $product = $open && $this->productId ? Product::query()->find($this->productId) : null;
        $productUnit = $this->mode === 'create' ? $this->unit : $product?->unit_name;

        return view('livewire.admin.inventory.stock-request.unlisted-products', [
            'groups' => new LengthAwarePaginator($rows, $groups->count(), self::PER_PAGE, $page),
            'suggestions' => $this->suggestions($rows),
            'product' => $product,
            'productUnit' => $productUnit,
            'unitsDiffer' => $open && $this->unitsDiffer($open['unit'], $productUnit),
            'mergedRequests' => $product ? $this->requestsAlreadyWith($open['items'], $product->id) : collect(),
            'categories' => $this->mode === 'create'
                ? ProductCategory::query()->active()->with('parent:id,name')->get()
                    ->mapWithKeys(fn (ProductCategory $category): array => [
                        $category->id => ($category->parent ? $category->parent->name.' / ' : '').$category->name,
                    ])->sort()
                : collect(),
            'units' => $this->mode === 'create' ? $this->unitNames() : collect(),
            'canCreate' => (bool) auth()->user()?->can('inventory.product.create'),
            'request' => $this->requestId ? StockRequest::query()->whereKey((int) $this->requestId)->tap(fn (Builder $query) => $this->restrict($query))->first() : null,
        ])->layout('layouts.admin.admin');
    }

    /** Approvers cannot approve before the items are linked, so they may link too. */
    private function authorizeLinking(): void
    {
        abort_unless(
            auth()->user()?->canAny(['inventory.stock_request.link_product', 'inventory.stock_request.approve']),
            403,
            'Unauthorized action.'
        );
    }

    private function groups(): Collection
    {
        return app(UnlistedItemService::class)->groups(fn (Builder $query) => $this->restrict($query)
            ->when($this->requestId, fn (Builder $request) => $request->whereKey((int) $this->requestId)));
    }

    private function group(?string $key): ?array
    {
        return $key ? $this->groups()->get($key) : null;
    }

    /** Only requests from or to a store the user may see. */
    private function restrict(Builder $query): Builder
    {
        if ($this->canViewAllStores()) {
            return $query;
        }

        $storeIds = $this->getAccessibleStoreIds();

        return $query->where(fn (Builder $store) => $store
            ->whereIn('requester_store_id', $storeIds)
            ->orWhereIn('source_store_id', $storeIds));
    }

    /** @return array<string, array<int, array{product: Product, before: bool}>> group key => products */
    private function suggestions(Collection $rows): array
    {
        $before = app(UnlistedItemService::class)->linkedBefore($rows->pluck('name'));
        $matcher = app(ProductNameMatcher::class);

        return $rows->map(function (array $group) use ($before, $matcher): array {
            $last = $before[ProductNameMatcher::normalize($group['name'])] ?? null;

            return $matcher->similar($group['name'])
                ->when($last, fn (Collection $products) => $products->prepend($last)->unique('id'))
                ->take(3)
                ->map(fn (Product $product): array => ['product' => $product, 'before' => $product->id === $last?->id])
                ->values()
                ->all();
        })->all();
    }

    /** Request numbers that already have the product; the quantity is added to that row. */
    private function requestsAlreadyWith(Collection $items, int $productId): Collection
    {
        return StockRequest::query()
            ->whereKey($items->pluck('stock_request_id')->unique()->all())
            ->whereHas('items', fn (Builder $query) => $query->where('product_id', $productId))
            ->pluck('request_no');
    }

    private function validatedFactor(?string $requestedUnit, ?string $productUnit): float
    {
        if (! $this->unitsDiffer($requestedUnit, $productUnit)) {
            return 1;
        }

        $this->validate(
            ['factor' => ['required', 'numeric', 'gt:0', 'max:1000000']],
            ['factor.required' => "Write how many {$productUnit} are in 1 {$requestedUnit}."],
            ['factor' => 'conversion']
        );

        return (float) $this->factor;
    }

    private function unitsDiffer(?string $requested, ?string $product): bool
    {
        return filled($requested) && filled($product) && ! $this->sameUnit($requested, $product);
    }

    private function sameUnit(?string $a, ?string $b): bool
    {
        return ProductNameMatcher::normalize($a) === ProductNameMatcher::normalize($b);
    }

    private function unitNames(): Collection
    {
        return ProductUnit::query()->active()->orderBy('name')->pluck('name');
    }

    private function finish(callable $action, string $message): void
    {
        try {
            $action();
        } catch (\DomainException $exception) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return;
        }

        $this->closeRow();
        $this->dispatch('toast', ['type' => 'success', 'message' => $message]);
    }

    private function changedMeanwhile(): void
    {
        $this->dispatch('toast', ['type' => 'error', 'message' => 'This item is no longer waiting. The list is up to date now.']);
    }
}
