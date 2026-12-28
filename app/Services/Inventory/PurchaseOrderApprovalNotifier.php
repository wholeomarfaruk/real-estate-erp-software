<?php

namespace App\Services\Inventory;

use App\Enums\Inventory\PurchaseOrderStatus;
use App\Enums\Notification\NotificationType;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\Notification\NotificationDispatcher;
use Closure;
use Illuminate\Support\Collection;

class PurchaseOrderApprovalNotifier
{
    public function __construct(private readonly NotificationDispatcher $dispatcher)
    {
    }

    /** Tells the chairman that an order is waiting. */
    public function orderReachedChairman(PurchaseOrder $purchaseOrder): void
    {
        $this->notify(
            $purchaseOrder,
            PurchaseOrderStatus::PENDING_CHAIRMAN,
            'Purchase order waiting for your approval',
            fn (): Collection => $this->approvers('inventory.purchase_order.chairman_approve'),
            fn (PurchaseOrder $order): float => $order->chairmanTotal(),
        );
    }

    /** Tells accounts that the chairman approved an order and it waits for them. */
    public function orderReachedAccounts(PurchaseOrder $purchaseOrder): void
    {
        $this->notify(
            $purchaseOrder,
            PurchaseOrderStatus::PENDING_ACCOUNTS,
            'Purchase order waiting for accounts approval',
            fn (): Collection => $this->approvers('inventory.purchase_order.accounts_approve'),
            fn (PurchaseOrder $order): float => (float) $order->approved_amount,
        );
    }

    /** Tells the person who made the order that it is approved. */
    public function orderApproved(PurchaseOrder $purchaseOrder): void
    {
        $this->notify(
            $purchaseOrder,
            PurchaseOrderStatus::APPROVED,
            'Your purchase order is approved',
            fn (PurchaseOrder $order): Collection => User::query()
                ->whereKey($order->requested_by)
                ->whereKeyNot($order->accounts_approved_by)
                ->get(),
            fn (PurchaseOrder $order): float => (float) $order->approved_amount,
        );
    }

    /**
     * A failed notification never blocks the order itself.
     *
     * @param  Closure(PurchaseOrder): Collection<int, User>  $recipients
     * @param  Closure(PurchaseOrder): float  $amount
     */
    private function notify(PurchaseOrder $purchaseOrder, PurchaseOrderStatus $status, string $title, Closure $recipients, Closure $amount): void
    {
        try {
            $order = $purchaseOrder->fresh(['requester:id,name', 'supplier:id,name', 'items']);

            if ($order?->status !== $status) {
                return;
            }

            $users = $recipients($order);

            if ($users->isEmpty()) {
                return;
            }

            $this->dispatcher->sendToMany(
                $users,
                NotificationType::SYSTEM,
                $title,
                implode(' · ', array_filter([
                    $order->po_no,
                    'Tk '.number_format($amount($order), 2),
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
     * Everyone who can give this approval. Admins hold every permission, so they are
     * told only when nobody else can approve.
     */
    private function approvers(string $permission): Collection
    {
        $approvers = User::permission($permission)->with('roles:id,name')->get();
        $others = $approvers->reject(fn (User $user): bool => $user->hasRole(['superadmin', 'admin']));

        return $others->isNotEmpty() ? $others : $approvers;
    }
}
