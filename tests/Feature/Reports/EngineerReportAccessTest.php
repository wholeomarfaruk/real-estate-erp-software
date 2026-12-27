<?php

namespace Tests\Feature\Reports;

use App\Livewire\Admin\Inventory\Reports\LowStockReport;
use App\Livewire\Admin\Inventory\Reports\ProductStockSummary;
use App\Livewire\Admin\Inventory\Reports\ProjectStoreSummary;
use App\Livewire\Admin\Inventory\Reports\ProductWiseCostReport;
use App\Livewire\Admin\Inventory\Reports\StockMovementReport;
use App\Livewire\Admin\Inventory\Reports\StoreStockValueSummary;
use App\Models\Panel;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Project;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use App\Services\Reports\Projects\ProjectListService;
use Database\Seeders\NewRolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EngineerReportAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $site;

    private User $chief;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['engineer', 'chiefengineer'] as $name) {
            Role::findOrCreate($name, 'web');
        }
        $this->seed(NewRolePermissionSeeder::class);

        $this->site = User::factory()->create();
        $this->site->assignRole('engineer');
        $this->site->panels()->attach(Panel::query()->where('slug', 'engineers')->sole()->id);
        $this->chief = User::factory()->create();
        $this->chief->assignRole('chiefengineer');
        $this->chief->panels()->attach(Panel::query()->where('slug', 'engineers')->sole()->id);

        $own = Project::query()->create(['name' => 'Own Tower', 'code' => 'PR-1', 'status' => 'ongoing', 'chief_engineer_id' => $this->chief->id]);
        $own->engineers()->attach($this->site->id);
        $other = Project::query()->create(['name' => 'Other Tower', 'code' => 'PR-2', 'status' => 'ongoing']);

        $category = ProductCategory::query()->create(['name' => 'Material', 'slug' => 'material', 'status' => true]);
        $product = Product::query()->create(['name' => 'Cement', 'sku' => 'P-1', 'unit' => 'bag', 'category_id' => $category->id, 'status' => 'active']);

        foreach ([$own, $other] as $i => $project) {
            $store = Store::query()->create(['name' => $project->name.' Store', 'code' => 'ST-'.$i, 'type' => 'project', 'project_id' => $project->id, 'status' => true]);
            StockBalance::query()->create(['store_id' => $store->id, 'product_id' => $product->id, 'quantity' => 5, 'avg_unit_price' => 123, 'total_value' => 615]);
            StockMovement::query()->create([
                'store_id' => $store->id, 'product_id' => $product->id, 'project_id' => $project->id, 'movement_type' => 'receive', 'direction' => 'in',
                'quantity' => 5, 'balance_after' => 5, 'unit_price' => 123, 'total_price' => 615, 'movement_date' => now(),
            ]);
        }
    }

    public function test_the_seeder_keeps_permissions_given_by_hand_and_can_run_again(): void
    {
        $role = Role::findByName('engineer', 'web');
        $role->givePermissionTo(Permission::findOrCreate('made.by.hand', 'web'));

        $this->seed(NewRolePermissionSeeder::class);

        $this->assertEqualsCanonicalizing(
            ['inventory.stock.ledger.view', 'inventory.stock.report.view', 'made.by.hand'],
            $role->fresh()->permissions->pluck('name')->all(),
        );
    }

    public function test_a_site_engineer_sees_own_stock_without_prices(): void
    {
        $this->actingAs($this->site);

        foreach ([ProjectStoreSummary::class, StockMovementReport::class] as $report) {
            Livewire::test($report)
                ->assertSee('Own Tower Store')
                ->assertDontSee('Other Tower')
                ->assertDontSee('Total Value')
                ->assertDontSee('123.00')
                ->assertDontSee('615.00');
        }

        Livewire::test(ProductStockSummary::class)->assertSee('Cement')->assertDontSee('Total Value')->assertDontSee('615.00');
        Livewire::test(LowStockReport::class)->assertOk();
        Livewire::test(StoreStockValueSummary::class)->assertForbidden();
        Livewire::test(ProductWiseCostReport::class)->assertForbidden();

        $this->get(route('admin.reports.projects.project-list'))->assertForbidden();
        $this->get(route('admin.reports.inventory.stocks-report'))->assertForbidden();
    }

    public function test_a_chief_engineer_sees_every_store_with_prices(): void
    {
        $this->actingAs($this->chief);

        foreach ([ProjectStoreSummary::class, StockMovementReport::class] as $report) {
            Livewire::test($report)
                ->assertSee('Own Tower Store')->assertSee('Other Tower Store')
                ->assertSee('Total Value')->assertSee('615.00');
        }

        Livewire::test(StoreStockValueSummary::class)->assertOk();
        Livewire::test(ProductWiseCostReport::class)->assertOk();
    }

    public function test_a_chief_engineer_gets_only_assigned_projects_in_the_project_list(): void
    {
        $this->actingAs($this->chief);

        $report = json_encode(app(ProjectListService::class)->build([])['rows']);
        $this->assertStringContainsString('Own Tower', $report);
        $this->assertStringNotContainsString('Other Tower', $report);

        foreach (['project-list', 'property-list'] as $name) {
            $routes = collect(app('router')->getRoutes()->getRoutesByName())->keys()
                ->filter(fn (string $route): bool => str_starts_with($route, "admin.reports.projects.$name."));
            $this->assertNotEmpty($routes, $name);

            foreach ($routes as $route) {
                $middleware = app('router')->getRoutes()->getByName($route)->gatherMiddleware();
                $allowed = collect($middleware)->filter(fn ($m): bool => is_string($m) && str_starts_with($m, 'can:'))
                    ->every(fn (string $m): bool => $this->chief->can(substr($m, 4)));
                $this->assertSame($name === 'project-list', $allowed, $route);
            }
        }
    }

    public function test_the_links_also_show_in_the_admin_panel(): void
    {
        $admin = Panel::query()->where('slug', 'admin')->sole();

        foreach (['section.general.access', 'module.projects.access', 'module.inventory.access'] as $name) {
            Permission::findOrCreate($name, 'web')->assignRole('engineer', 'chiefengineer');
        }

        foreach ([[$this->site, false], [$this->chief, true]] as [$user, $seesPrices]) {
            $user->panels()->sync([$admin->id]);
            $page = $this->actingAs($user)->get(route('admin.inventory.reports.low-stock'))->assertOk()
                ->assertSee('Stock In &amp; Out', false)->assertSee('Received from Suppliers');
            $this->assertSame(1, substr_count($page->getContent(), 'Projects</p>'));
            $page->assertSeeInOrder(['> General</h2>', 'Dashboard</p>', 'Projects</p>', 'Inventory Management', '>Reports</h2>', 'Stock In &amp; Out'], false);
            $seesPrices ? $page->assertSee('Material Prices') : $page->assertDontSee('Material Prices');
        }

        $other = User::factory()->create();
        $other->assignRole(Role::findOrCreate('storemanager', 'web')->givePermissionTo('inventory.stock.report.view'));
        $other->panels()->sync([$admin->id]);
        $this->actingAs($other)->get(route('admin.inventory.reports.low-stock'))->assertOk()->assertDontSee('Received from Suppliers');
    }

    public function test_supplier_management_shows_only_with_access_to_the_supplier_list(): void
    {
        $this->chief->panels()->sync([Panel::query()->where('slug', 'admin')->sole()->id]);
        foreach (['section.general.access', 'module.suppliers.access'] as $name) {
            $this->chief->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }
        $url = route('admin.inventory.reports.low-stock');

        $this->actingAs($this->chief)->get($url)->assertOk()->assertDontSee('Supplier Management');

        $this->chief->givePermissionTo(Permission::findOrCreate('supplier.list.view', 'web'));
        $this->get($url)->assertOk()->assertSee('Supplier Management');
    }

    public function test_the_pages_open_from_the_menu(): void
    {
        foreach ([[$this->site, 5], [$this->chief, 8]] as [$user, $count]) {
            $links = collect(config('panels.engineers.menu.Reports'))->filter(fn (array $item): bool => $user->can($item[2]));
            $this->assertCount($count, $links);

            foreach ($links as [$label, $route]) {
                $this->actingAs($user)->get(route($route))->assertOk()->assertSee($label);
            }
        }
    }
}
