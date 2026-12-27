<?php

namespace App\Services\Inventory;

use App\Enums\Inventory\PurchaseOrderStatus;
use App\Enums\Inventory\StockReceiveStatus;
use App\Enums\Inventory\StockRequestStatus;
use App\Enums\Inventory\TransferStatus;
use App\Models\PurchaseOrderItem;
use App\Models\StockBalance;
use App\Models\StockReceiveItem;
use App\Models\StockRequestItem;
use App\Models\StockRequestPurchaseOrderLink;
use App\Models\Store;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Products that approved stock requests are still waiting for, one row per product,
 * with the quantity that has to be bought.
 */
class RequisitionProductService
{
    /**
     * needed = approved - delivered - already on the way to the site.
     * to_buy = needed - office stock - open purchase orders linked to those requests.
     *
     * @param  int|null  $exceptPurchaseOrderId  the order being edited, which must not count against itself
     * @return Collection<int, array{product_id:int, name:string, unit:string, requests:array<int, array{id:int, request_no:string, store:?string, quantity:float}>, request_ids:array<int, int>, needed:float, office_stock:float, on_order:float, to_buy:float}>
     */
    public function openProducts(?int $exceptPurchaseOrderId = null): Collection
    {
        $items = StockRequestItem::query()
            ->with(['product.unit', 'stockRequest.requesterStore:id,name'])
            ->whereHas('product', fn ($query) => $query->active())
            ->whereHas('stockRequest', fn ($query) => $query->whereIn('status', [
                StockRequestStatus::APPROVED->value,
                StockRequestStatus::PARTIALLY_FULFILLED->value,
            ]))
            ->get()
            ->filter(fn (StockRequestItem $item): bool => $this->remaining($item) > 0);

        if ($items->isEmpty()) {
            return collect();
        }

        $inTransit = $this->inTransit($items);
        $productIds = $items->pluck('product_id')->unique()->values()->all();

        $officeStock = StockBalance::query()
            ->whereIn('product_id', $productIds)
            ->whereIn('store_id', Store::query()->office()->select('id'))
            ->selectRaw('product_id, SUM(quantity) as total')
            ->groupBy('product_id')
            ->pluck('total', 'product_id');

        $onOrder = $this->onOrder($items, $exceptPurchaseOrderId);

        return $items
            ->groupBy('product_id')
            ->map(function (Collection $rows, int $productId) use ($officeStock, $onOrder, $inTransit): ?array {
                $requests = $rows
                    ->groupBy('stock_request_id')
                    ->map(fn (Collection $lines): array => [
                        'id' => (int) $lines->first()->stock_request_id,
                        'request_no' => (string) $lines->first()->stockRequest->request_no,
                        'store' => $lines->first()->stockRequest->requesterStore?->name,
                        'quantity' => round(
                            $lines->sum(fn (StockRequestItem $item): float => $this->remaining($item))
                            - ($inTransit[$lines->first()->stock_request_id.'-'.$productId] ?? 0),
                            3
                        ),
                    ])
                    ->filter(fn (array $request): bool => $request['quantity'] > 0)
                    ->sortBy('id')
                    ->values();

                if ($requests->isEmpty()) {
                    return null;
                }

                $needed = round($requests->sum('quantity'), 3);
                $stock = round((float) ($officeStock[$productId] ?? 0), 3);
                $ordered = round((float) ($onOrder[$productId] ?? 0), 3);

                return [
                    'product_id' => $productId,
                    'name' => (string) $rows->first()->product->name,
                    'unit' => (string) $rows->first()->product->unit_name,
                    'requests' => $requests->all(),
                    'request_ids' => $requests->pluck('id')->all(),
                    'needed' => $needed,
                    'office_stock' => $stock,
                    'on_order' => $ordered,
                    'to_buy' => round(max(0, $needed - max(0, $stock) - $ordered), 3),
                ];
            })
            ->filter()
            // Products that have to be bought first, then the ones already covered
            ->sortBy([
                fn (array $a, array $b): int => ($b['to_buy'] > 0) <=> ($a['to_buy'] > 0),
                fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']),
            ])
            ->values();
    }

    private function remaining(StockRequestItem $item): float
    {
        // An approved quantity of 0 means the approver refused the item
        return round(max(0, (float) ($item->approved_quantity ?? $item->quantity) - (float) $item->fulfilled_quantity), 3);
    }

    /**
     * Quantity that left the sending store for these requests and has not arrived yet: it is no longer
     * in the office stock, and the request counts it as fulfilled only on arrival.
     *
     * @param  Collection<int, StockRequestItem>  $items
     * @return array<string, float> keyed by "request id-product id"
     */
    private function inTransit(Collection $items): array
    {
        return DB::table('stock_request_transfer_links as links')
            ->join('transfer_transactions as transfers', 'transfers.id', '=', 'links.transfer_transaction_id')
            ->join('transfer_items as items', 'items.transfer_transaction_id', '=', 'transfers.id')
            ->whereIn('links.stock_request_id', $items->pluck('stock_request_id')->unique())
            ->where('transfers.status', TransferStatus::IN_TRANSIT->value)
            ->groupBy('links.stock_request_id', 'items.product_id')
            ->selectRaw('links.stock_request_id, items.product_id, SUM(items.quantity) as total')
            ->get()
            ->mapWithKeys(fn ($row): array => [$row->stock_request_id.'-'.$row->product_id => (float) $row->total])
            ->all();
    }

    /**
     * Quantity in purchase orders linked to these requests that has not been received yet, per product.
     *
     * @param  Collection<int, StockRequestItem>  $items
     * @return array<int, float>
     */
    private function onOrder(Collection $items, ?int $exceptPurchaseOrderId): array
    {
        $links = StockRequestPurchaseOrderLink::query()
            ->whereIn('product_id', $items->pluck('product_id')->unique())
            ->whereIn('stock_request_id', $items->pluck('stock_request_id')->unique())
            ->when($exceptPurchaseOrderId, fn ($query) => $query->where('purchase_order_id', '!=', $exceptPurchaseOrderId))
            ->whereHas('purchaseOrder', fn ($query) => $query->whereNotIn('status', [
                PurchaseOrderStatus::RECEIVED->value,
                PurchaseOrderStatus::COMPLETED->value,
                PurchaseOrderStatus::REJECTED->value,
                PurchaseOrderStatus::CANCELLED->value,
            ]))
            ->get(['purchase_order_id', 'product_id']);

        if ($links->isEmpty()) {
            return [];
        }

        // One order can be linked to several requests, so its quantity is taken from the order, once
        $linked = $links->mapWithKeys(fn ($link): array => [$link->purchase_order_id.'-'.$link->product_id => true]);

        $orderItems = PurchaseOrderItem::query()
            ->whereIn('purchase_order_id', $links->pluck('purchase_order_id')->unique())
            ->whereIn('product_id', $links->pluck('product_id')->unique())
            ->get()
            ->filter(fn (PurchaseOrderItem $item): bool => $linked->has($item->purchase_order_id.'-'.$item->product_id));

        $received = StockReceiveItem::query()
            ->whereIn('purchase_order_item_id', $orderItems->pluck('id'))
            ->whereHas('stockReceive', fn ($query) => $query->where('status', StockReceiveStatus::POSTED->value))
            ->selectRaw('purchase_order_item_id, SUM(quantity) as total')
            ->groupBy('purchase_order_item_id')
            ->pluck('total', 'purchase_order_item_id');

        return $orderItems
            ->groupBy('product_id')
            ->map(fn (Collection $rows): float => $rows->sum(
                fn (PurchaseOrderItem $item): float => max(0, $item->chairmanQuantity() - (float) ($received[$item->id] ?? 0))
            ))
            ->all();
    }
}
