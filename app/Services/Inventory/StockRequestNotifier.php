<?php

namespace App\Services\Inventory;

use App\Enums\Inventory\StockRequestPriority;
use App\Enums\Inventory\StockRequestStatus;
use App\Enums\Notification\NotificationType;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\Notification\NotificationDispatcher;
use Illuminate\Support\Collection;

class StockRequestNotifier
{
    public function __construct(private readonly NotificationDispatcher $dispatcher)
    {
    }

    /**
     * Tells the chief engineer that a request is waiting, and the store manager that it came in. A failed notification never blocks the request itself.
     */
    public function requestSubmitted(StockRequest $stockRequest): void
    {
        try {
            $request = $stockRequest->fresh(['requester:id,name', 'project:id,name', 'requesterStore:id,name'])?->loadCount(['items', 'items as unlisted_count' => fn ($query) => $query->whereNull('product_id')]);

            if ($request?->status !== StockRequestStatus::PENDING) {
                return;
            }

            $approvers = $this->approvers();

            $this->send($request, $approvers, 'Stock request waiting for your approval');
            $this->send($request, $this->storeManagers()->whereNotIn('id', $approvers->modelKeys()), 'New stock request');
        } catch (\Throwable $throwable) {
            report($throwable);
        }
    }

    /** Every typed item has a product now, so tell the approvers they can approve. */
    public function productsLinked(StockRequest $stockRequest): void
    {
        try {
            $request = $stockRequest->fresh(['requester:id,name', 'project:id,name', 'requesterStore:id,name'])?->loadCount('items');

            if ($request?->status !== StockRequestStatus::PENDING) {
                return;
            }

            $this->send($request, $this->approvers()->where('id', '!=', auth()->id()), 'Stock request is ready to approve');
        } catch (\Throwable $throwable) {
            report($throwable);
        }
    }

    /** One group failing (for example a browser push error) does not keep the other from being told. */
    private function send(StockRequest $request, Collection $recipients, string $title): void
    {
        $recipients = $recipients->where('id', '!=', $request->requested_by);

        if ($recipients->isEmpty()) {
            return;
        }

        try {
            $this->dispatcher->sendToMany(
                $recipients,
                NotificationType::SYSTEM,
                $title,
                implode(' · ', array_filter([
                    $request->request_no,
                    $request->project?->name ?? $request->requesterStore?->name,
                    $request->items_count.' '.($request->items_count === 1 ? 'item' : 'items'),
                    $request->unlisted_count ? $request->unlisted_count.' not in product list' : null,
                    $request->requester ? 'Requested by '.$request->requester->name : null,
                ])),
                route('admin.inventory.stock-requests.view', $request),
                in_array($request->priority, [StockRequestPriority::HIGH, StockRequestPriority::URGENT], true) ? 'urgent' : 'high',
            );
        } catch (\Throwable $throwable) {
            report($throwable);
        }
    }

    /**
     * Everyone who can approve a stock request. Admins hold every permission, so they are
     * told only when nobody else can approve.
     */
    private function approvers(): Collection
    {
        $approvers = User::permission('inventory.stock_request.approve')->with('roles:id,name')->get();
        $others = $approvers->reject(fn (User $user): bool => $user->hasRole(['superadmin', 'admin']));

        return $others->isNotEmpty() ? $others : $approvers;
    }

    /** Store managers who can open the request. */
    private function storeManagers(): Collection
    {
        return User::permission('inventory.stock_request.view')
            ->whereHas('roles', fn ($query) => $query->where('name', 'storemanager'))
            ->get();
    }
}
