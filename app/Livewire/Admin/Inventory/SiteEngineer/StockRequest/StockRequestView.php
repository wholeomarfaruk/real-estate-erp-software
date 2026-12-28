<?php

namespace App\Livewire\Admin\Inventory\SiteEngineer\StockRequest;

use App\Enums\Inventory\StockRequestStatus;
use App\Enums\Inventory\TransferStatus;
use App\Livewire\Admin\Inventory\Concerns\InteractsWithInventoryAccess;
use App\Livewire\Admin\Inventory\Concerns\LinksUnlistedStockRequestItems;
use App\Models\StockRequest;
use App\Models\TransferTransaction;
use App\Services\Inventory\StockRequestService;
use App\Support\UnitTotals;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class StockRequestView extends Component
{
    use InteractsWithInventoryAccess;
    use LinksUnlistedStockRequestItems;

    public StockRequest $stockRequest;

    /**
     * @var array<int, float>
     */
    public array $approvalQuantities = [];

    public ?string $approvalRemarks = null;

    public ?string $rejectionRemarks = null;

    public ?int $transfer_transaction_id = null;

    public function mount(StockRequest $stockRequest): void
    {
        abort_unless(auth()->user()?->canAny(['inventory.site_engineer.stock_request.view', 'inventory.stock_request.view']), 403, 'Unauthorized action.');

        $this->stockRequest = $stockRequest;
        $this->reloadStockRequest();
    }

    public function submitRequest(): void
    {
        abort_unless(auth()->user()?->canAny(['inventory.site_engineer.stock_request.submit', 'inventory.stock_request.submit']), 403, 'Unauthorized action.');

        if ($this->stockRequest->status !== StockRequestStatus::DRAFT) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Only draft stock request can be submitted.']);

            return;
        }

        try {
            app(StockRequestService::class)->submitRequest($this->stockRequest, (int) auth()->id());
            $this->reloadStockRequest();
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Stock request submitted successfully.']);
        } catch (\Throwable $throwable) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $throwable->getMessage()]);
        }
    }

    public function approveRequest(): void
    {
        $this->authorizePermission('inventory.stock_request.approve');

        if ($this->stockRequest->status !== StockRequestStatus::PENDING) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Only pending stock request can be approved.']);

            return;
        }

        if ($this->refreshChangedItems()) {
            return;
        }

        try {
            app(StockRequestService::class)->approveRequest(
                stockRequest: $this->stockRequest,
                userId: (int) auth()->id(),
                approvedQuantities: $this->approvalQuantities,
                remarks: $this->approvalRemarks
            );

            $this->approvalRemarks = null;
            $this->reloadStockRequest();
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Stock request approved successfully.']);
        } catch (\Throwable $throwable) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $throwable->getMessage()]);
        }
    }

    public function rejectRequest(): void
    {
        $this->authorizePermission('inventory.stock_request.reject');

        if ($this->stockRequest->status !== StockRequestStatus::PENDING) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Only pending stock request can be rejected.']);

            return;
        }

        try {
            app(StockRequestService::class)->rejectRequest(
                stockRequest: $this->stockRequest,
                userId: (int) auth()->id(),
                remarks: $this->rejectionRemarks
            );

            $this->rejectionRemarks = null;
            $this->reloadStockRequest();
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Stock request rejected successfully.']);
        } catch (\Throwable $throwable) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $throwable->getMessage()]);
        }
    }

    public function cancelRequest(): void
    {
        $this->authorizePermission('inventory.stock_request.update');

        if (! in_array($this->stockRequest->status, [
            StockRequestStatus::DRAFT,
            StockRequestStatus::PENDING,
            StockRequestStatus::APPROVED,
        ], true)) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'This stock request cannot be cancelled.']);

            return;
        }

        try {
            app(StockRequestService::class)->cancelRequest($this->stockRequest, (int) auth()->id());
            $this->reloadStockRequest();
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Stock request cancelled successfully.']);
        } catch (\Throwable $throwable) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $throwable->getMessage()]);
        }
    }

    public function linkTransfer(): void
    {
        $this->authorizePermission('inventory.stock_request.update');

        if (! $this->transfer_transaction_id) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Please select a transfer transaction to link.']);

            return;
        }

        $transfer = TransferTransaction::query()->find($this->transfer_transaction_id);

        if (! $transfer) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Selected transfer transaction not found.']);

            return;
        }

        try {
            app(StockRequestService::class)->linkTransfer($this->stockRequest, $transfer, (int) auth()->id());
            $this->transfer_transaction_id = null;
            $this->reloadStockRequest();
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Transfer linked successfully.']);
        } catch (\Throwable $throwable) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $throwable->getMessage()]);
        }
    }

    public function recalculateFulfillment(): void
    {
        $this->authorizePermission('inventory.stock_request.approve');

        try {
            app(StockRequestService::class)->recalculateFulfillmentStatus($this->stockRequest, (int) auth()->id());
            $this->reloadStockRequest();
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Fulfillment status recalculated successfully.']);
        } catch (\Throwable $throwable) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $throwable->getMessage()]);
        }
    }

    public function markFulfilled(): void
    {
        $this->authorizePermission('inventory.stock_request.approve');

        try {
            app(StockRequestService::class)->markFulfilled($this->stockRequest, (int) auth()->id());
            $this->reloadStockRequest();
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Stock request marked as fulfilled.']);
        } catch (\Throwable $throwable) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $throwable->getMessage()]);
        }
    }

    public function render(): View
    {
        $items = $this->stockRequest->items;
        $target = fn ($item): float => (float) ($item->approved_quantity ?? $item->quantity);

        return view('livewire.admin.inventory.site-engineer.stock-request.stock-request-view', [
            'targetQty' => UnitTotals::format($items, $target),
            'fulfilledQty' => UnitTotals::format($items, fn ($item): float => (float) $item->fulfilled_quantity),
            'remainingQty' => UnitTotals::format($items, fn ($item): float => max(0, $target($item) - (float) $item->fulfilled_quantity)),
            'transferCandidates' => $this->transferCandidates,
        ])->layout('layouts.admin.admin');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, TransferTransaction>
     */
    public function getTransferCandidatesProperty()
    {
        $alreadyLinkedTransferIds = $this->stockRequest->transfers->pluck('id')->all();

        return TransferTransaction::query()
            ->whereIn('status', [
                TransferStatus::REQUESTED->value,
                TransferStatus::APPROVED->value,
                TransferStatus::IN_TRANSIT->value,
                TransferStatus::COMPLETED->value,
            ])
            ->where('receiver_store_id', (int) $this->stockRequest->requester_store_id)
            ->when($this->stockRequest->source_store_id, fn (Builder $builder): Builder => $builder->where('sender_store_id', (int) $this->stockRequest->source_store_id))
            ->whereNotIn('id', $alreadyLinkedTransferIds === [] ? [0] : $alreadyLinkedTransferIds)
            ->latest('transfer_date')
            ->latest('id')
            ->get(['id', 'transfer_no', 'transfer_date', 'status', 'sender_store_id', 'receiver_store_id']);
    }
    public function deleteRequest()
    {
 
        $this->authorizePermission('inventory.site_engineer.stock_request.delete');

        $stockRequest = $this->stockRequest;

        if (! $stockRequest) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Stock request not found.']);

            return;
        }

        $this->ensureRequestAccessible($stockRequest);

        if ( !in_array($stockRequest->status?->value, [StockRequestStatus::DRAFT->value, StockRequestStatus::PENDING->value], true)) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Only draft stock request can be deleted.']);

            return;
        }

        DB::transaction(function () use ($stockRequest): void {
            $stockRequest->items()->delete();
            $stockRequest->transferLinks()->delete();
            $stockRequest->delete();
        });

        $this->dispatch('toast', ['type' => 'success', 'message' => 'Stock request deleted successfully.']);

        return redirect()->route('admin.inventory.site_engineer.stock-requests.index');
        }
    protected function reloadStockRequest(): void
    {
        $this->stockRequest = $this->stockRequest->fresh([
            'requesterStore:id,name,code,type',
            'sourceStore:id,name,code,type',
            'project:id,name,code',
            'requester:id,name',
            'approver:id,name',
            'rejecter:id,name',
            'fulfiller:id,name',
            'items.product:id,name,sku,unit',
            'transfers.senderStore:id,name,code',
            'transfers.receiverStore:id,name,code',
        ]);

        if (! $this->stockRequest) {
            abort(404, 'Stock request not found.');
        }

        $this->ensureRequestAccessible($this->stockRequest);
        $this->seedApprovalQuantities();
        $this->rememberShownItems();
    }

    protected function seedApprovalQuantities(): void
    {
        $this->approvalQuantities = $this->stockRequest->items
            ->mapWithKeys(fn ($item): array => [
                (int) $item->id => (float) ($item->approved_quantity ?? $item->quantity),
            ])
            ->all();
    }

    protected function ensureRequestAccessible(StockRequest $stockRequest): void
    {
        if ($this->canViewAllStores()) {
            return;
        }

        $storeIds = $this->getAccessibleStoreIds();

        abort_unless(
            in_array((int) $stockRequest->requester_store_id, $storeIds, true)
            || ($stockRequest->source_store_id && in_array((int) $stockRequest->source_store_id, $storeIds, true)),
            403,
            'You are not allowed to access this stock request.'
        );
    }

    protected function unlistedItemLinkPermission(): string
    {
        return 'inventory.site_engineer.stock_request.approve';
    }
}
