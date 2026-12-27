<?php

namespace App\Services\Inventory;

use App\Enums\Inventory\PurchaseOrderStatus;
use App\Enums\Notification\NotificationType;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\Notification\NotificationDispatcher;
use Illuminate\Support\Collection;

class PurchaseOrderApprovalNotifier
{
    public function __construct(private readonly NotificationDispatcher $dispatcher)
    {
    }

    /**
     * Tells the chairman that an order is waiting. A failed notification never blocks the order itself.
     */
    public function orderReachedChairman(PurchaseOrder $purchaseOrder): void
    {
        try {
            $order = $purchaseOrder->fresh(['requester:id,name', 'supplier:id,name', 'items']);

            if ($order?->status !== PurchaseOrderStatus::PENDING_CHAIRMAN) {
                return;
            }

            $recipients = $this->chairmen();

            if ($recipients->isEmpty()) {
                return;
            }

            $this->dispatcher->sendToMany(
                $recipients,
                NotificationType::SYSTEM,
                'Purchase order waiting for your approval',
                implode(' · ', array_filter([
                    $order->po_no,
                    'Tk '.number_format($order->chairmanTotal(), 2),
                    $order->supplier?->name,
                    $order->requester ? 'Requested by '.$order->requester->name : null,
                ])),
                route('admin.inventory.purchase-orders.view', $order),
                'high',
            );
        } catch (\Throwable $throwable) {
            report($throwable);
        }
    }

    /**
     * Everyone who can give the chairman approval. Admins hold every permission, so they are
     * told only when nobody else can approve.
     */
    private function chairmen(): Collection
    {
        $approvers = User::permission('inventory.purchase_order.chairman_approve')->with('roles:id,name')->get();
        $chairmen = $approvers->reject(fn (User $user): bool => $user->hasRole(['superadmin', 'admin']));

        return $chairmen->isNotEmpty() ? $chairmen : $approvers;
    }
}
