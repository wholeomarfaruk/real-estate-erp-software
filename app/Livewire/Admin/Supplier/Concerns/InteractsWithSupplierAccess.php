<?php

namespace App\Livewire\Admin\Supplier\Concerns;

trait InteractsWithSupplierAccess
{
    protected function authorizePermission(string $permission): void
    {
        abort_unless(auth()->user()?->can($permission), 403, 'Unauthorized action.');
    }

    /** The supplier list opens these pages, so whoever may see the list may open them too. */
    protected function authorizeSupplierView(): void
    {
        abort_unless(auth()->user()?->canAny(['supplier.view', 'supplier.list.view']), 403, 'Unauthorized action.');
    }
}
