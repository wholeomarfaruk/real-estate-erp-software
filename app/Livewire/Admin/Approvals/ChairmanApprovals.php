<?php

namespace App\Livewire\Admin\Approvals;

use App\Enums\Inventory\ApprovalStage;
use App\Enums\Inventory\PurchaseOrderStatus;
use App\Livewire\Admin\Inventory\Concerns\InteractsWithInventoryAccess;
use App\Models\PurchaseOrder;
use App\Services\Inventory\PurchaseOrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

class ChairmanApprovals extends Component
{
    use InteractsWithInventoryAccess;

    public int $limit = 10;

    public function mount(): void
    {
        $this->authorizePermission('inventory.purchase_order.chairman_approve');
    }

    public function showMore(): void
    {
        $this->limit += 10;
    }

    /**
     * $shownTotal is the amount on the card, so an order that changed meanwhile is never approved unseen.
     */
    public function approve(int $purchaseOrderId, float $shownTotal, ?string $remarks = null): void
    {
        $this->decide($purchaseOrderId, 'approved', function (PurchaseOrder $order) use ($shownTotal, $remarks): void {
            if (abs($order->chairmanTotal() - $shownTotal) >= 0.01) {
                throw new \DomainException('This order was changed just now. Please check the new amount.');
            }

            app(PurchaseOrderService::class)->chairmanApproveAsShown($order, (int) auth()->id(), $remarks ?: null);
        });
    }

    public function reject(int $purchaseOrderId, ?string $remarks = null): void
    {
        $this->decide($purchaseOrderId, 'rejected', fn (PurchaseOrder $order) => app(PurchaseOrderService::class)
            ->reject($order, ApprovalStage::CHAIRMAN, (int) auth()->id(), remarks: $remarks ?: null));
    }

    private function decide(int $purchaseOrderId, string $result, callable $action): void
    {
        $this->authorizePermission('inventory.purchase_order.chairman_approve');

        $order = $this->waitingOrders()->find($purchaseOrderId);

        if (! $order) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'This order is no longer waiting for your approval.']);

            return;
        }

        try {
            $action($order);
            $this->dispatch('toast', ['type' => 'success', 'message' => "{$order->po_no} {$result}."]);
        } catch (\Throwable $throwable) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $throwable->getMessage()]);
        }
    }

    private function waitingOrders(): Builder
    {
        return $this->applyStoreRestriction(
            PurchaseOrder::query()
                ->where('status', PurchaseOrderStatus::PENDING_CHAIRMAN->value)
                ->with(['requester:id,name', 'supplier:id,name', 'store:id,name', 'items.product:id,name,unit'])
        );
    }

    public function render(): View
    {
        return view('livewire.admin.approvals.chairman-approvals', [
            'waitingCount' => $this->waitingOrders()->count(),
            // Oldest first: it has waited longest.
            'orders' => $this->waitingOrders()->oldest('engineer_approved_at')->oldest('id')->limit($this->limit)->get(),
        ]);
    }
}
