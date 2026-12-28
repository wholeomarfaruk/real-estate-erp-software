<?php

namespace Tests\Feature\Inventory;

use App\Livewire\Admin\Materials\ProductCategories;
use App\Livewire\Admin\Materials\Products;
use App\Models\Panel;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\User;
use Database\Seeders\NewRolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StoreManagerMaterialsAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_store_manager_manages_materials_but_cannot_delete(): void
    {
        Role::findOrCreate('storemanager', 'web')->givePermissionTo(Permission::findOrCreate('section.general.access', 'web'));
        $this->seed(NewRolePermissionSeeder::class);

        $user = User::factory()->create()->assignRole('storemanager');
        $user->panels()->sync([Panel::query()->where('slug', 'admin')->sole()->id]);
        $this->actingAs($user);

        $category = ProductCategory::query()->create(['name' => 'Building', 'slug' => 'building', 'status' => true]);
        ProductCategory::query()->create(['name' => 'Tiles', 'slug' => 'tiles', 'status' => true, 'parent_id' => $category->id]);
        ProductUnit::query()->create(['name' => 'bag', 'status' => true]);
        ProductBrand::query()->create(['name' => 'Holcim', 'slug' => 'holcim']);
        $product = Product::query()->create(['category_id' => $category->id, 'name' => 'Cement', 'unit' => 'bag', 'status' => 'active']);

        foreach (['categories', 'brands', 'products', 'units'] as $page) {
            $this->get(route('admin.materials.'.$page))->assertOk()
                ->assertSee(route('admin.materials.'.$page)) // in the menu
                ->assertDontSee('wire:click="delete', false)
                ->assertDontSee("method: 'delete'", false);
        }

        Livewire::test(Products::class)->call('editProduct', $product->id)->set('name', 'White Cement')->call('saveProduct')->assertHasNoErrors();
        $this->assertSame('White Cement', $product->fresh()->name);
        Livewire::test(Products::class)->call('deleteProduct', $product->id)->assertForbidden();
        Livewire::test(ProductCategories::class)->call('delete', $category->id)->assertForbidden();

        $user->givePermissionTo('inventory.product_category.delete');
        Livewire::test(ProductCategories::class)->assertSee("method: 'delete'", false);
    }
}
