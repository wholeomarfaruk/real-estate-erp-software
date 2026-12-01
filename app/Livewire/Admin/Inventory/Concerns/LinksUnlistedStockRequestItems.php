<?php

namespace App\Livewire\Admin\Inventory\Concerns;

use App\Services\Inventory\StockRequestService;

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

    abstract protected function unlistedItemLinkPermission(): string;

    public function linkItemProduct(int $itemId, int $productId): void
    {
        $this->authorizePermission($this->unlistedItemLinkPermission());

        $item = $this->stockRequest->items()->whereKey($itemId)->first();

        if (! $item) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Item not found on this request.']);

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
