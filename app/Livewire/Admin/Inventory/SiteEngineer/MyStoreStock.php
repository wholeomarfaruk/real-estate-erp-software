<?php

namespace App\Livewire\Admin\Inventory\SiteEngineer;

use App\Livewire\Admin\Inventory\Concerns\InteractsWithInventoryAccess;
use App\Models\StockBalance;
use App\Models\Store;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;
use Livewire\WithPagination;

/** Stock of the engineer's own project stores, or of every store for a chief engineer: quantities only, no prices. */
class MyStoreStock extends Component
{
    use InteractsWithInventoryAccess;
    use WithPagination;

    public const PERMISSION = 'inventory.site_engineer.stock.view';

    public string $search = '';

    public string $storeFilter = '';

    public function mount(): void
    {
        $this->authorizePermission(self::PERMISSION);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $this->authorizePermission(self::PERMISSION);

        $storeIds = $this->getAccessibleStoreIds();

        $balances = StockBalance::query()
            ->select('stock_balances.*')
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->with(['product:id,name,sku,minimum_stock_level,unit', 'store:id,name,project_id', 'store.project:id,name'])
            ->whereIn('stock_balances.store_id', $storeIds)
            ->when($this->storeFilter !== '', fn (Builder $query): Builder => $query->where('stock_balances.store_id', (int) $this->storeFilter))
            ->when(trim($this->search) !== '', fn (Builder $query): Builder => $query->where(fn (Builder $sub): Builder => $sub
                ->where('products.name', 'like', '%'.trim($this->search).'%')
                ->orWhere('products.sku', 'like', '%'.trim($this->search).'%')))
            ->orderBy('products.name')
            ->orderBy('stock_balances.id')
            ->paginate(25);

        return view('livewire.admin.inventory.site-engineer.my-store-stock', [
            'allStores' => $this->canViewAllStores(),
            'balances' => $balances,
            'stores' => Store::query()->whereIn('id', $storeIds)->orderBy('name')->get(['id', 'name']),
        ])->layout('layouts.admin.admin');
    }
}
