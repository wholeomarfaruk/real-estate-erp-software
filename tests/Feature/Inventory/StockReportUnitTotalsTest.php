<?php

namespace Tests\Feature\Inventory;

use App\Livewire\Admin\Inventory\Dashboard\InventoryDashboard;
use App\Livewire\Admin\Inventory\Reports;
use App\Livewire\Admin\Projects\ProjectConsumption;
use App\Models\Product;
use App\Models\Project;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use App\Services\Reports\Inventory\StocksReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StockReportUnitTotalsTest extends TestCase
{
    use RefreshDatabase;

    private Store $office;

    private Product $cement;

    protected function setUp(): void
    {
        parent::setUp();

        Gate::before(fn (): bool => true);
        $this->actingAs(User::factory()->create());

        $this->office = Store::query()->create(['name' => 'Central', 'code' => 'ST-1', 'type' => 'office', 'status' => true]);
        $site = Store::query()->create(['name' => 'Site', 'code' => 'ST-2', 'type' => 'project', 'status' => true]);
        $category = \App\Models\ProductCategory::query()->create(['name' => 'Material', 'slug' => 'material', 'status' => true]);
        $this->cement = Product::query()->create(['name' => 'Cement', 'sku' => 'P-1', 'unit' => 'bag', 'category_id' => $category->id, 'status' => 'active']);
        $rod = Product::query()->create(['name' => 'Rod', 'sku' => 'P-2', 'unit' => 'kg', 'category_id' => $category->id, 'status' => 'active']);

        foreach ([[$this->office, $this->cement, 10], [$this->office, $rod, 2.5], [$site, $this->cement, 5]] as [$store, $product, $qty]) {
            StockBalance::query()->create([
                'store_id' => $store->id, 'product_id' => $product->id, 'quantity' => $qty,
                'avg_unit_price' => 100, 'total_value' => $qty * 100,
            ]);
            StockMovement::query()->create([
                'movement_date' => now(), 'store_id' => $store->id, 'product_id' => $product->id, 'direction' => 'in',
                'movement_type' => 'receive', 'quantity' => $qty, 'unit_price' => 100, 'total_price' => $qty * 100, 'balance_after' => $qty,
            ]);
        }
    }

    /** @return array<string, array{class-string, string, string}> */
    public static function reports(): array
    {
        return [
            'inventory dashboard' => [InventoryDashboard::class, 'totalStockQty', '15 bag, 2.5 kg'],
            'total stock' => [Reports\TotalStockSummary::class, 'totalQty', '15 bag, 2.5 kg'],
            'central stores' => [Reports\OfficeStoreSummary::class, 'totalQty', '10 bag, 2.5 kg'],
            'project stores' => [Reports\ProjectStoreSummary::class, 'totalQty', '5 bag'],
            'low stock' => [Reports\LowStockReport::class, 'totalQty', '0'],
            'out of stock' => [Reports\OutOfStockReport::class, 'totalQty', '0'],
            'by product' => [Reports\ProductStockSummary::class, 'totalQty', '15 bag, 2.5 kg'],
            'by store' => [Reports\StoreStockValueSummary::class, 'totalQty', '15 bag, 2.5 kg'],
            'stock movement' => [Reports\StockMovementReport::class, 'totalInQty', '15 bag, 2.5 kg'],
            'product ledger' => [Reports\ProductLedger::class, 'totalOutQty', '0'],
            'store ledger' => [Reports\StoreLedger::class, 'totalInQty', '15 bag, 2.5 kg'],
            'project ledger' => [Reports\ProjectLedger::class, 'totalOutQty', '0'],
            'supplier purchases' => [Reports\SupplierPurchaseHistory::class, 'totalInQty', '0'],
        ];
    }

    #[DataProvider('reports')]
    public function test_total_quantity_is_listed_per_unit(string $component, string $key, string $expected): void
    {
        Livewire::test($component)->assertOk()->assertViewHas($key, $expected)->assertSee($expected);
    }

    public function test_filters_apply_to_the_quantity_total(): void
    {
        Livewire::test(Reports\TotalStockSummary::class)
            ->set('product_id', $this->cement->id)->assertViewHas('totalQty', '15 bag')
            ->set('store_id', $this->office->id)->assertViewHas('totalQty', '10 bag');
        Livewire::test(Reports\StoreStockValueSummary::class)
            ->set('store_id', $this->office->id)->assertViewHas('totalQty', '10 bag, 2.5 kg');
    }

    public function test_store_rows_show_an_average_rate_only_for_a_single_unit(): void
    {
        Livewire::test(Reports\StoreStockValueSummary::class)->assertViewHas('rows', function ($rows): bool {
            $rows = $rows->keyBy('store_code');

            return $rows['ST-1']->qty_text === '10 bag, 2.5 kg' && ! $rows['ST-1']->single_unit
                && $rows['ST-2']->qty_text === '5 bag' && $rows['ST-2']->single_unit;
        });
    }

    public function test_the_stocks_report_and_its_exports_list_units(): void
    {
        $report = app(StocksReportService::class)->build([]);

        $this->assertSame('15 bag, 2.5 kg', $report['summary']['total_quantity']);
        foreach (['pdf', 'excel', 'print-standalone'] as $view) {
            $this->assertStringContainsString('15 bag, 2.5 kg', view('pdf.reports.inventory.stocks-report-'.$view, ['report' => $report])->render());
        }
    }

    public function test_project_consumption_opens_and_lists_units(): void
    {
        $project = Project::query()->create(['name' => 'Tower', 'code' => 'PR-1', 'status' => 'ongoing']);
        $estimate = $project->estimates()->create(['version' => 1, 'status' => 'approved', 'title' => 'E1', 'estimate_no' => 'E-1']);
        foreach (Product::query()->get() as $product) {
            $estimate->items()->create([
                'cost_type' => 'material', 'material_id' => $product->id, 'unit' => $product->unit_name, 'work_phase' => 'foundation',
                'name' => $product->name, 'estimated_qty' => 4, 'estimated_rate' => 10, 'estimated_amount' => 40,
            ]);
        }

        Livewire::test(ProjectConsumption::class, ['project' => $project])
            ->assertViewHas('totalEstimated', fn (string $total): bool => str_contains($total, '4 bag') && str_contains($total, '4 kg'))
            ->assertViewHas('consumedPct', 0.0)
            ->assertSee('of estimated value consumed');
    }

    public function test_the_main_dashboard_lists_units_for_store_roles(): void
    {
        auth()->user()->assignRole(\Spatie\Permission\Models\Role::findOrCreate('storemanager', 'web'));

        Livewire::test(\App\Livewire\Admin\Dashboard\Dashboard::class)->assertSee('15 bag, 2.5 kg');
    }
}
