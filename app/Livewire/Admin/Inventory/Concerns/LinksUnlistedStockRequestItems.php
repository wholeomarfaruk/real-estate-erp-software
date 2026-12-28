<?php

namespace App\Livewire\Admin\Inventory\Concerns;

use App\Models\Product;
use App\Services\Inventory\ProductNameMatcher;
use App\Services\Inventory\StockRequestService;
use Livewire\Attributes\Locked;

/**
 * Lets an approver link items a site engineer typed (not in the product list)
 * to a real product before approving the request.
 *
 * The using component must have a public `$stockRequest`, a `reloadStockRequest()` method
 * and define `unlistedItemLinkPermission()`.
 */
trait LinksUnlistedStockRequestItems
{
    use SearchesProducts;

    /** The items as this page shows them, to notice when someone else changed them. */
    #[Locked]
    public string $shownItems = '';

    abstract protected function unlistedItemLinkPermission(): string;

    protected function rememberShownItems(): void
    {
        $this->shownItems = $this->itemsNow();
    }

    /**
     * True when items were linked, converted or edited after this page was opened: the approved
     * quantities on it are old then. Shows the new items, so the approver can check them first.
     */
    protected function refreshChangedItems(): bool
    {
        if ($this->shownItems === $this->itemsNow()) {
            return false;
        }

        $this->reloadStockRequest();
        $this->dispatch('toast', ['type' => 'error', 'message' => 'The items were changed after you opened this page. Check the new quantities, then approve again.']);

        return true;
    }

    private function itemsNow(): string
    {
        return $this->stockRequest->items()->orderBy('id')->get(['id', 'product_id', 'quantity'])
            ->map(fn ($item): string => $item->id.':'.$item->product_id.':'.$item->quantity)
            ->implode(',');
    }

    public function linkItemProduct(int $itemId, int $productId): void
    {
        $this->authorizePermission($this->unlistedItemLinkPermission());

        $item = $this->stockRequest->items()->whereKey($itemId)->first();

        if (! $item) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Item not found on this request.']);

            return;
        }

        // The other page asks how many product units one requested unit is, and converts the quantity.
        $productUnit = Product::query()->find($productId)?->unit_name;

        if (filled($item->unit) && filled($productUnit)
            && ProductNameMatcher::normalize($item->unit) !== ProductNameMatcher::normalize($productUnit)
            && auth()->user()->canAny(['inventory.stock_request.link_product', 'inventory.stock_request.approve'])) {
            $this->redirectRoute('admin.inventory.stock-requests.unlisted', [
                'request' => $item->stock_request_id,
                'item' => $item->id,
                'product' => $productId,
            ]);

            return;
        }

        try {
            $linked = app(StockRequestService::class)->linkItemToProduct($item, $productId);
        } catch (\Throwable $throwable) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $throwable->getMessage()]);

            return;
        }

        $this->reloadStockRequest();
        $this->dispatch('toast', ['type' => 'success', 'message' => 'Linked to '.$linked->product?->name.'.']);
    }
}
