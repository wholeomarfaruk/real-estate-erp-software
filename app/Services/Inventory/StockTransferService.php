<?php

namespace App\Services\Inventory;

use App\Enums\Inventory\StockMovementDirection;
use App\Enums\Inventory\StockMovementType;
use App\Enums\Inventory\TransferStatus;
use App\Models\Store;
use App\Models\TransferItem;
use App\Models\TransferTransaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class StockTransferService
{
    public function __construct(
        protected StockService $stockService
    ) {}

    public function generateTransferNo(): string
    {
        $lastId = (int) TransferTransaction::query()->max('id');

        return 'ST-'.str_pad((string) ($lastId + 1), 6, '0', STR_PAD_LEFT);
    }

    public function requestTransfer(TransferTransaction $transferTransaction, ?int $userId = null): TransferTransaction
    {
        $actorId = $this->resolveActorId($userId);

        return DB::transaction(function () use ($transferTransaction, $actorId): TransferTransaction {
            $lockedTransfer = TransferTransaction::query()
                ->with(['senderStore', 'receiverStore', 'items.product'])
                ->lockForUpdate()
                ->findOrFail($transferTransaction->id);

            if ($lockedTransfer->status !== TransferStatus::DRAFT) {
                throw new \DomainException('Only draft transfer can be requested.');
            }

            $this->validateTransferData($lockedTransfer);
            $this->validateStockAvailability($lockedTransfer);

            $lockedTransfer->update([
                'status' => TransferStatus::REQUESTED->value,
                'requested_by' => $actorId,
                'requested_at' => now(),
            ]);

            return $lockedTransfer->refresh();
        });
    }

    public function approveTransfer(TransferTransaction $transferTransaction, ?int $userId = null): TransferTransaction
    {
        $actorId = $this->resolveActorId($userId);

        return DB::transaction(function () use ($transferTransaction, $actorId): TransferTransaction {
            $lockedTransfer = TransferTransaction::query()
                ->lockForUpdate()
                ->findOrFail($transferTransaction->id);

            if ($lockedTransfer->status !== TransferStatus::REQUESTED) {
                throw new \DomainException('Only requested transfer can be approved.');
            }

            $lockedTransfer->update([
                'status' => TransferStatus::APPROVED->value,
                'approved_by' => $actorId,
                'approved_at' => now(),
            ]);

            return $lockedTransfer->refresh();
        });
    }

    /** Goods leave the sender store. They belong to no store until they are received. */
    public function dispatchTransfer(TransferTransaction $transferTransaction, ?int $userId = null): TransferTransaction
    {
        $actorId = $this->resolveActorId($userId);

        return DB::transaction(function () use ($transferTransaction, $actorId): TransferTransaction {
            $transfer = $this->lockTransfer($transferTransaction);

            if ($transfer->status !== TransferStatus::APPROVED) {
                throw new \DomainException('Only approved transfer can be dispatched.');
            }

            $this->validateTransferData($transfer);
            $this->validateStockAvailability($transfer);

            foreach ($transfer->items as $item) {
                $quantity = (float) $item->quantity;

                $decreased = $this->stockService->decreaseBalance(
                    storeId: (int) $transfer->sender_store_id,
                    productId: (int) $item->product_id,
                    quantity: $quantity
                );

                $item->update([
                    'unit_price' => $decreased['unit_rate'],
                    'total_price' => $decreased['total_price'],
                    'checked_by_sender_at' => $item->checked_by_sender_at ?: now(),
                ]);

                $this->recordMovement(
                    $transfer, $item, $transfer->senderStore, StockMovementDirection::OUT,
                    $quantity, (float) $decreased['total_price'], (float) $decreased['balance']->quantity,
                    $transfer->transfer_date, $item->remarks ?: $transfer->remarks, $actorId
                );
            }

            $transfer->update([
                'status' => TransferStatus::IN_TRANSIT->value,
                'dispatched_by' => $actorId,
                'dispatched_at' => now(),
            ]);

            return $transfer->refresh();
        });
    }

    /**
     * Goods arrive at the receiver store. Anything not received goes back to the sender store's stock,
     * where a real loss can be written off with a stock adjustment.
     *
     * @param  array<int, float|int|string>|null  $receivedQuantities  item id => received quantity (null = everything)
     */
    public function completeTransfer(
        TransferTransaction $transferTransaction,
        ?int $userId = null,
        ?array $receivedQuantities = null
    ): TransferTransaction {
        $actorId = $this->resolveActorId($userId);

        return DB::transaction(function () use ($transferTransaction, $actorId, $receivedQuantities): TransferTransaction {
            $transfer = $this->lockTransfer($transferTransaction);

            if ($transfer->status === TransferStatus::COMPLETED) {
                throw new \DomainException('Transfer is already completed.');
            }

            if ($transfer->status !== TransferStatus::IN_TRANSIT) {
                throw new \DomainException('Only dispatched transfer can be received.');
            }

            $receivedByItem = [];
            foreach ($transfer->items as $item) {
                $received = $receivedQuantities[$item->id] ?? $item->quantity;

                if (! is_numeric($received) || (float) $received < 0) {
                    throw new \DomainException('Received quantity must be zero or more.');
                }

                $received = round((float) $received, 3);
                if ($received > (float) $item->quantity) {
                    throw new \DomainException(
                        ($item->product?->name ?? 'Selected product').' received quantity cannot exceed the sent quantity.'
                    );
                }

                $receivedByItem[$item->id] = $received;
            }

            if (array_sum($receivedByItem) <= 0) {
                throw new \DomainException('Nothing was received. Cancel the transfer to return the goods to the sender store.');
            }

            foreach ($transfer->items as $item) {
                $received = $receivedByItem[$item->id];
                $sentValue = (float) $item->total_price;
                $short = round((float) $item->quantity - $received, 3);
                $receivedValue = $short > 0 ? round($received * (float) $item->unit_price, 2) : $sentValue;

                if ($received > 0) {
                    $this->putInStore($transfer, $item, $transfer->receiverStore, $received, $receivedValue, $item->remarks ?: $transfer->remarks, $actorId);
                }

                if ($short > 0) {
                    $this->putInStore($transfer, $item, $transfer->senderStore, $short, round($sentValue - $receivedValue, 2), 'Not received, returned to sender', $actorId);
                }

                $item->update([
                    'received_quantity' => $received,
                    'total_price' => $receivedValue,
                    'checked_by_receiver_at' => $item->checked_by_receiver_at ?: now(),
                ]);
            }

            $transfer->update([
                'status' => TransferStatus::COMPLETED->value,
                'received_by' => $actorId,
                'received_at' => now(),
            ]);

            app(StockRequestService::class)->recalculateLinkedRequestsForTransfer($transfer->refresh(), $actorId);

            return $transfer->refresh();
        });
    }

    public function cancelTransfer(TransferTransaction $transferTransaction, ?int $userId = null): TransferTransaction
    {
        $actorId = $this->resolveActorId($userId);

        return DB::transaction(function () use ($transferTransaction, $actorId): TransferTransaction {
            $transfer = $this->lockTransfer($transferTransaction);

            if (in_array($transfer->status, [TransferStatus::COMPLETED, TransferStatus::CANCELLED], true)) {
                throw new \DomainException('Completed or cancelled transfer cannot be cancelled.');
            }

            // Goods already on the way go back to the sender store.
            if ($transfer->status === TransferStatus::IN_TRANSIT) {
                foreach ($transfer->items as $item) {
                    $this->putInStore($transfer, $item, $transfer->senderStore, (float) $item->quantity, (float) $item->total_price, 'Transfer cancelled, returned to sender', $actorId);
                }
            }

            $transfer->update([
                'status' => TransferStatus::CANCELLED->value,
            ]);

            return $transfer->refresh();
        });
    }

    protected function lockTransfer(TransferTransaction $transferTransaction): TransferTransaction
    {
        return TransferTransaction::query()
            ->with(['senderStore', 'receiverStore', 'items.product'])
            ->lockForUpdate()
            ->findOrFail($transferTransaction->id);
    }

    /** Transferred goods enter a store: the receiver, or back to the sender. */
    protected function putInStore(
        TransferTransaction $transfer,
        TransferItem $item,
        Store $store,
        float $quantity,
        float $value,
        ?string $remarks,
        int $actorId
    ): void {
        $balance = $this->stockService->increaseBalance(
            storeId: (int) $store->id,
            productId: (int) $item->product_id,
            quantity: $quantity,
            unitRate: $value / $quantity
        );

        // Arrival is today, but never before the goods were sent.
        $date = now()->startOfDay()->max($transfer->transfer_date);

        $this->recordMovement($transfer, $item, $store, StockMovementDirection::IN, $quantity, $value, (float) $balance->quantity, $date, $remarks, $actorId);
    }

    protected function recordMovement(
        TransferTransaction $transfer,
        TransferItem $item,
        Store $store,
        StockMovementDirection $direction,
        float $quantity,
        float $value,
        float $balanceAfter,
        mixed $date,
        ?string $remarks,
        int $actorId
    ): void {
        $this->stockService->createMovement([
            'movement_date' => $date,
            'product_id' => (int) $item->product_id,
            'store_id' => (int) $store->id,
            'project_id' => $store->project_id,
            'direction' => $direction,
            'movement_type' => $direction === StockMovementDirection::OUT ? StockMovementType::TRANSFER_OUT : StockMovementType::TRANSFER_IN,
            'quantity' => $quantity,
            'unit_price' => (float) $item->unit_price,
            'total_price' => $value,
            'balance_after' => $balanceAfter,
            'reference_type' => 'transfer',
            'reference_id' => (int) $transfer->id,
            'reference_no' => $transfer->transfer_no,
            'remarks' => $remarks,
            'created_by' => $actorId,
        ]);
    }

    protected function validateTransferData(TransferTransaction $transferTransaction): void
    {
        if ((int) $transferTransaction->sender_store_id === (int) $transferTransaction->receiver_store_id) {
            throw new \DomainException('Sender and receiver stores cannot be the same.');
        }

        if (! $transferTransaction->senderStore || ! $transferTransaction->receiverStore) {
            throw new \DomainException('Selected sender or receiver store is invalid.');
        }

        if ($transferTransaction->items->isEmpty()) {
            throw new \DomainException('At least one transfer item is required.');
        }

        foreach ($transferTransaction->items as $item) {
            $quantity = (float) ($item->received_quantity ?: $item->quantity);

            if ($quantity <= 0) {
                throw new \DomainException('Transfer item quantity must be greater than zero.');
            }
        }
    }

    protected function validateStockAvailability(TransferTransaction $transferTransaction): void
    {
        $requiredByProduct = [];
        $productNames = [];

        foreach ($transferTransaction->items as $item) {
            $quantity = (float) ($item->received_quantity ?: $item->quantity);
            $productId = (int) $item->product_id;

            $requiredByProduct[$productId] = ($requiredByProduct[$productId] ?? 0) + $quantity;
            $productNames[$productId] = $item->product?->name ?? 'Selected product';
        }

        foreach ($requiredByProduct as $productId => $requiredQty) {
            $availableQty = $this->stockService->getAvailableQty(
                storeId: (int) $transferTransaction->sender_store_id,
                productId: (int) $productId
            );

            if ($availableQty < $requiredQty) {
                throw new \DomainException(
                    ($productNames[$productId] ?? 'Selected product').' has insufficient stock in sender store. Available: '
                    .number_format($availableQty, 3).', Required: '.number_format($requiredQty, 3).'.'
                );
            }
        }
    }

    protected function resolveActorId(?int $userId): int
    {
        $actorId = $userId ?? (int) Auth::id();

        if ($actorId <= 0) {
            throw new \DomainException('A valid user is required for transfer workflow actions.');
        }

        return $actorId;
    }
}
