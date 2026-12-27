<?php

namespace App\Livewire\Admin\Inventory\Store;

use App\Enums\Inventory\StoreType;
use App\Models\Store;
use Illuminate\Contracts\View\View;
use App\Services\Inventory\ProjectStoreService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class StoreList extends Component
{
    use WithPagination;

    public string $search = '';

    public string $typeFilter = '';

    public string $statusFilter = '';

    protected string $paginationTheme = 'tailwind';

    public function mount(): void
    {
        $this->authorizeView();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function toggleStatus(int $id): void
    {
        $this->authorizeUpdate();

        $store = Store::query()->find($id);

        if (! $store) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Store not found.']);

            return;
        }

        if ($store->status && $blocker = $store->closingBlocker()) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $blocker]);

            return;
        }

        DB::transaction(function () use ($store): void {
            $store->update([
                'status' => ! $store->status,
            ]);
        });

        $this->dispatch('toast', ['type' => 'success', 'message' => 'Store status updated successfully.']);
    }

    /** Give every project without a store its own project store. */
    public function createProjectStores(ProjectStoreService $service): void
    {
        abort_unless(auth()->user()?->can('inventory.store.create'), 403, 'Unauthorized action.');

        $count = $service->createMissing();

        $this->dispatch('toast', ['type' => 'success', 'message' => $count.' project store(s) created.']);
    }

    public function deleteStore(int $id): void
    {
        $this->authorizeDelete();

        $store = Store::query()->find($id);

        if (! $store) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Store not found.']);

            return;
        }

        try {
            DB::transaction(function () use ($store): void {
                $store->delete();
            });
        } catch (QueryException) {
            // Foreign keys protect stores that have any stock or purchase record.
            $this->dispatch('toast', ['type' => 'error', 'message' => 'This store has stock or purchase records and cannot be deleted. Deactivate it instead.']);

            return;
        }

        $this->dispatch('toast', ['type' => 'success', 'message' => 'Store deleted successfully.']);
    }

    public function render(): View
    {
        $this->authorizeView();

        $stores = Store::query()
            ->with('project:id,name,code')
            ->when($this->search !== '', function (Builder $query): void {
                $query->where(function (Builder $subQuery): void {
                    $subQuery
                        ->where('name', 'like', '%'.$this->search.'%')
                        ->orWhere('code', 'like', '%'.$this->search.'%')
                        ->orWhere('address', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->typeFilter !== '', function (Builder $query): void {
                $query->where('type', $this->typeFilter);
            })
            ->when($this->statusFilter !== '', function (Builder $query): void {
                $query->where('status', $this->statusFilter === 'active');
            })
            ->latest()
            ->paginate(15);

        return view('livewire.admin.inventory.store.store-list', [
            'stores' => $stores,
            'types' => StoreType::cases(),
            'projectsWithoutStore' => app(ProjectStoreService::class)->missing()->count(),
        ])->layout('layouts.admin.admin');
    }

    protected function authorizeView(): void
    {
        abort_unless(auth()->user()?->can('inventory.store.view'), 403, 'Unauthorized action.');
    }

    protected function authorizeUpdate(): void
    {
        abort_unless(auth()->user()?->can('inventory.store.update'), 403, 'Unauthorized action.');
    }

    protected function authorizeDelete(): void
    {
        abort_unless(auth()->user()?->can('inventory.store.delete'), 403, 'Unauthorized action.');
    }
}
