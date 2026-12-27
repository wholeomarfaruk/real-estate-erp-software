<?php

namespace Tests\Feature\Projects;

use App\Livewire\Admin\Inventory\SiteEngineer\MyStoreStock;
use App\Livewire\Admin\Projects\ProjectEstimates;
use App\Livewire\Admin\Projects\ProjectList;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Project;
use App\Models\ProjectEstimate;
use App\Models\StockBalance;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ChiefEngineerAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $chief;

    private Project $assigned;

    private Project $other;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::findOrCreate('chiefengineer', 'web');
        $role->givePermissionTo(Permission::findOrCreate('inventory.stock_request.view', 'web'));
        (require database_path('migrations/2026_12_28_030000_add_chief_engineer_project_permissions.php'))->up();

        $this->chief = User::factory()->create();
        $this->chief->assignRole($role);

        $this->assigned = Project::query()->create(['name' => 'Assigned Tower', 'code' => 'PR-1', 'status' => 'ongoing', 'chief_engineer_id' => $this->chief->id]);
        $this->other = Project::query()->create(['name' => 'Other Tower', 'code' => 'PR-2', 'status' => 'ongoing']);

        $this->actingAs($this->chief);
    }

    public function test_only_assigned_projects_are_listed_and_open(): void
    {
        Livewire::test(ProjectList::class)->assertSee('Assigned Tower')->assertDontSee('Other Tower');
        Livewire::test(ProjectEstimates::class, ['project' => $this->assigned])->assertOk();
        Livewire::test(ProjectEstimates::class, ['project' => $this->other])->assertForbidden();
    }

    public function test_an_estimate_can_be_written_and_submitted_but_not_approved(): void
    {
        $page = Livewire::test(ProjectEstimates::class, ['project' => $this->assigned])
            ->assertSee('Create First Estimate')
            ->call('createEstimate')
            ->set('items.0.cost_type', 'labour')
            ->set('items.0.name', 'Mason')
            ->set('items.0.unit', 'Day')
            ->set('items.0.estimated_qty', 10)
            ->set('items.0.estimated_rate', 800)
            ->call('saveEstimate', 'draft')
            ->assertHasNoErrors();

        $estimate = ProjectEstimate::query()->sole();
        $this->assertSame('draft', $estimate->status->value);

        $page->assertSee('Submit for approval')->assertDontSee('approveEstimate(')->assertDontSee('deleteEstimate(');
        $page->call('submitEstimate', $estimate->id);
        $this->assertSame('submitted', $estimate->fresh()->status->value);

        foreach ([['approveEstimate', $estimate->id], ['deleteEstimate', $estimate->id], ['saveEstimate', 'approved']] as [$method, $argument]) {
            Livewire::test(ProjectEstimates::class, ['project' => $this->assigned])->call($method, $argument)->assertForbidden();
        }
        $this->assertSame('submitted', $estimate->fresh()->status->value);
    }

    public function test_an_approved_estimate_cannot_be_sent_back_to_submitted(): void
    {
        $estimate = $this->assigned->estimates()->create(['version' => 1, 'status' => 'approved', 'title' => 'E1', 'estimate_no' => 'E-1']);

        Livewire::test(ProjectEstimates::class, ['project' => $this->assigned])->call('submitEstimate', $estimate->id);

        $this->assertSame('approved', $estimate->fresh()->status->value);
    }

    public function test_stock_of_every_project_store_is_listed(): void
    {
        $category = ProductCategory::query()->create(['name' => 'Material', 'slug' => 'material', 'status' => true]);
        $product = Product::query()->create(['name' => 'Cement', 'sku' => 'P-1', 'unit' => 'bag', 'category_id' => $category->id, 'status' => 'active']);
        foreach ([$this->assigned, $this->other] as $i => $project) {
            $store = Store::query()->create(['name' => $project->name.' Store', 'code' => 'ST-'.$i, 'type' => 'project', 'project_id' => $project->id, 'status' => true]);
            StockBalance::query()->create(['store_id' => $store->id, 'product_id' => $product->id, 'quantity' => 5, 'avg_unit_price' => 100, 'total_value' => 500]);
        }

        Livewire::test(MyStoreStock::class)
            ->assertViewHas('balances', fn ($balances): bool => $balances->total() === 2)
            ->assertSee('Assigned Tower Store')->assertSee('Other Tower Store')
            ->assertSee('Materials now in all stores.');
    }
}
