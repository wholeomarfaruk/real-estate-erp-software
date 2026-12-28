<?php

namespace Tests\Feature\Inventory;

use App\Livewire\Admin\Inventory\StockRequest\StockRequestList;
use App\Livewire\Admin\Inventory\StockRequest\StockRequestView;
use App\Livewire\Admin\Inventory\StockRequest\UnlistedProducts;
use App\Models\Notification;
use App\Models\NotificationRecipient;
use App\Models\Panel;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\StockRequest;
use App\Models\StockRequestItem;
use App\Models\Store;
use App\Models\User;
use App\Services\Inventory\ProductNameMatcher;
use App\Services\Inventory\StockRequestService;
use Database\Seeders\NewRolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UnlistedProductsTest extends TestCase
{
    use RefreshDatabase;

    private User $keeper;

    private User $chief;

    private ProductCategory $category;

    private Product $cement;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Notification::fake();

        $view = Permission::findOrCreate('inventory.stock_request.view', 'web');
        Role::findOrCreate('storemanager', 'web')->givePermissionTo($view);
        Role::findOrCreate('chiefengineer', 'web')->givePermissionTo([$view, Permission::findOrCreate('inventory.stock_request.approve', 'web')]);
        $this->seed(NewRolePermissionSeeder::class);

        $this->keeper = User::factory()->create()->assignRole('storemanager');
        $this->chief = User::factory()->create()->assignRole('chiefengineer');

        $this->category = ProductCategory::query()->create(['name' => 'Building', 'slug' => 'building', 'status' => true]);
        foreach (['bag', 'kg', 'pcs'] as $unit) {
            ProductUnit::query()->create(['name' => $unit, 'status' => true]);
        }
        $this->cement = $this->product('Holcim Cement 50kg', 'bag');
        $this->product('MS Rod (10 mm)', 'kg');
        $this->product('MS Rod (12 mm)', 'kg');

        $this->actingAs($this->keeper);
    }

    public function test_the_same_typed_name_on_two_requests_is_linked_once(): void
    {
        $first = $this->request([['cemnt  Holcim', 'bag', 10]]);
        $second = $this->request([['Cemnt holcim', 'Bag', 5]]);

        $page = Livewire::test(UnlistedProducts::class)
            ->assertSee('15 bag')->assertSee($first->request_no)->assertSee($second->request_no)
            ->assertSee('Holcim Cement 50kg');
        $this->assertCount(1, $page->viewData('groups'));

        $page->call('chooseProduct', $this->keyOf($page), $this->cement->id)
            ->assertSet('mode', 'link')->assertDontSee('is counted in')
            ->call('link')->assertHasNoErrors()->assertSee('Every requested product is in the product list.');

        $this->assertSame([$this->cement->id], StockRequestItem::query()->distinct()->pluck('product_id')->all());
        $this->assertSame('Requested as: cemnt Holcim', $first->items()->sole()->remarks);

        app(StockRequestService::class)->approveRequest($first, $this->chief->id);
        $this->assertSame('approved', $first->fresh()->status->value);
    }

    public function test_a_different_unit_is_converted(): void
    {
        $request = $this->request([['rod 10mm', 'pcs', 4]]);
        $rod = Product::query()->where('name', 'MS Rod (10 mm)')->sole();

        $page = Livewire::test(UnlistedProducts::class);
        $page->call('chooseProduct', $this->keyOf($page), $rod->id)
            ->assertSee('Requested in pcs, but the product is counted in kg.')
            ->call('link')->assertHasErrors('factor')
            ->set('factor', '0')->call('link')->assertHasErrors('factor')
            ->set('factor', '7.5')->assertSee('4 pcs will become 30 kg.')
            ->call('link')->assertHasNoErrors();

        $item = $request->items()->sole();
        $this->assertSame([$rod->id, 30.0, 'Requested as: rod 10mm (4 pcs)'], [$item->product_id, (float) $item->quantity, $item->remarks]);
    }

    public function test_a_new_product_is_added_and_linked(): void
    {
        $request = $this->request([['Tile Spacer', 'pcs', 100]]);

        $page = Livewire::test(UnlistedProducts::class);
        $page->call('newProduct', $this->keyOf($page))
            ->assertSet('name', 'Tile Spacer')->assertSet('unit', 'pcs')
            ->call('createProduct')->assertHasErrors('category_id')
            ->set('category_id', $this->category->id)
            ->call('createProduct')->assertHasNoErrors();

        $product = Product::query()->where('name', 'Tile Spacer')->sole();
        $this->assertSame(['active', 'pcs', $this->category->id], [$product->status->value, $product->unit, (int) $product->category_id]);
        $this->assertNotNull($product->product_unit_id);
        $this->assertSame($product->id, $request->items()->sole()->product_id);
    }

    public function test_a_product_that_exists_is_not_added_again(): void
    {
        $this->request([['holcim cement 50KG', 'bag', 1]]);

        $page = Livewire::test(UnlistedProducts::class);
        $page->call('newProduct', $this->keyOf($page))->set('category_id', $this->category->id)
            ->call('createProduct')
            ->assertDispatched('toast', fn ($event, $params) => str_contains($params[0]['message'], 'already in the product list'));

        $this->assertSame(3, Product::query()->count());
        $this->assertNull(StockRequestItem::query()->sole()->product_id);
    }

    public function test_the_quantity_is_added_when_the_request_already_has_the_product(): void
    {
        $request = $this->request([['cement', 'bag', 5]]);
        $request->items()->create(['product_id' => $this->cement->id, 'quantity' => 20, 'approved_quantity' => 18]);

        $page = Livewire::test(UnlistedProducts::class);
        $page->call('chooseProduct', $this->keyOf($page), $this->cement->id)
            ->assertSee($request->request_no.' already has this product')
            ->call('link')->assertHasNoErrors();

        $item = $request->items()->sole();
        $this->assertSame([25.0, 23.0, 'Requested as: cement (5 bag)'], [(float) $item->quantity, (float) $item->approved_quantity, $item->remarks]);
    }

    public function test_the_last_choice_is_suggested_next_time(): void
    {
        $this->request([['Shimanto', 'bag', 1]]);
        $page = Livewire::test(UnlistedProducts::class)->assertDontSee('Linked to this last time');
        $page->call('chooseProduct', $this->keyOf($page), $this->cement->id)->call('link');

        $this->request([['shimanto', 'bag', 2]]);
        Livewire::test(UnlistedProducts::class)->assertSee('Linked to this last time')->assertSee('Holcim Cement 50kg');
    }

    public function test_only_submitted_requests_wait_and_one_request_can_be_shown(): void
    {
        $this->request([['Draft thing', 'pcs', 1]], 'draft');
        $this->request([['Rejected thing', 'pcs', 1]], 'rejected');
        $this->request([['First thing', 'pcs', 1]]);
        $second = $this->request([['Second thing', 'pcs', 1]]);

        Livewire::test(UnlistedProducts::class)
            ->assertDontSee('Draft thing')->assertDontSee('Rejected thing')->assertSee('First thing')->assertSee('Second thing')
            ->set('search', 'second')->assertDontSee('First thing')->assertSee('Second thing');
        Livewire::withQueryParams(['request' => $second->id])->test(UnlistedProducts::class)
            ->assertDontSee('First thing')->assertSee('Second thing')
            ->call('showAll')->assertSee('First thing');
    }

    public function test_an_item_approved_or_linked_meanwhile_is_left_alone(): void
    {
        $request = $this->request([['cement', 'bag', 5]]);
        $page = Livewire::test(UnlistedProducts::class);
        $page->call('chooseProduct', $this->keyOf($page), $this->cement->id);

        $request->items()->update(['product_id' => Product::query()->where('name', 'like', '%12%')->value('id')]);
        $page->call('link')->assertDispatched('toast')->assertSet('openKey', null);

        $this->assertNotSame($this->cement->id, $request->items()->sole()->product_id);
    }

    public function test_approvers_are_told_when_the_last_item_is_linked(): void
    {
        $this->request([['cement', 'bag', 5], ['rod 12 mm', 'kg', 5]]);

        $page = Livewire::test(UnlistedProducts::class);
        $page->call('chooseProduct', $this->keyOf($page, 'cement'), $this->cement->id)->call('link');
        $this->assertSame(0, Notification::query()->count());

        $rod = Product::query()->where('name', 'MS Rod (12 mm)')->value('id');
        $page->call('chooseProduct', $this->keyOf($page, 'rod 12 mm'), $rod)->call('link');
        $this->assertSame('Stock request is ready to approve', Notification::query()->sole()->title);
        $this->assertSame([$this->chief->id], NotificationRecipient::query()->pluck('recipient_id')->all());
    }

    public function test_permissions(): void
    {
        $request = $this->request([['cement', 'bag', 5]]);

        // An approver may link, but not add a product.
        $this->actingAs($this->chief);
        $page = Livewire::test(UnlistedProducts::class)->assertOk()->assertDontSee('Add as new product');
        $page->call('newProduct', $this->keyOf($page))->assertForbidden();

        $viewer = User::factory()->create()->givePermissionTo('inventory.stock_request.view');
        $this->actingAs($viewer);
        Livewire::test(UnlistedProducts::class)->assertForbidden();
        Livewire::test(StockRequestView::class, ['stockRequest' => $request])->assertDontSee('Link products');
    }

    public function test_the_store_keeper_finds_the_page(): void
    {
        $request = $this->request([['cement', 'bag', 5]]);
        $url = route('admin.inventory.stock-requests.unlisted', ['request' => $request->id]);

        Livewire::test(StockRequestView::class, ['stockRequest' => $request])->assertSee($url)->assertSee('This request cannot be approved');
        Livewire::test(StockRequestList::class)->assertSee(route('admin.inventory.stock-requests.unlisted'))->assertSee('1 requested item is');

        $this->keeper->givePermissionTo(collect(['section.general.access', 'module.inventory.access'])->map(fn ($name) => Permission::findOrCreate($name, 'web')));
        $this->keeper->panels()->sync([Panel::query()->where('slug', 'admin')->sole()->id]);
        $this->get($url)->assertOk()->assertSee('Unlisted Products');
    }

    public function test_the_product_search_finds_other_word_order_and_spelling_mistakes(): void
    {
        $page = Livewire::test(UnlistedProducts::class)->instance();
        $names = fn (string $term): array => array_column($page->searchProducts($term), 'name');

        $this->assertSame(['MS Rod (10 mm)'], $names('rod 10mm'));
        $this->assertSame(['Holcim Cement 50kg'], $names('cement holcim'));
        $this->assertFalse($page->searchProducts('cement')[0]['similar']);
        $this->assertSame('Holcim Cement 50kg', $names('cemant')[0]);
        $this->assertTrue($page->searchProducts('cemant')[0]['similar']);
        $this->assertSame([], $names('paint brush'));

        $this->product('সাদা সিমেন্ট', 'bag');
        $matcher = new ProductNameMatcher;
        $this->assertSame(['সাদা সিমেন্ট'], $matcher->similar('সিমেনট সাদা')->pluck('name')->all());
        $this->assertSame([], $matcher->similar('বালু')->pluck('name')->all());
        $this->assertSame('MS Rod (12 mm)', $matcher->similar('12mm rod')->first()->name);
    }

    public function test_an_approver_with_an_old_page_does_not_approve_the_quantity_from_before_the_conversion(): void
    {
        $request = $this->request([['rod 10mm', 'pcs', 40]]);
        $rod = Product::query()->where('name', 'MS Rod (10 mm)')->value('id');

        $approval = Livewire::actingAs($this->chief)->test(StockRequestView::class, ['stockRequest' => $request]);

        $page = Livewire::actingAs($this->keeper)->test(UnlistedProducts::class);
        $page->call('chooseProduct', $this->keyOf($page), $rod)->set('factor', '7.4')->call('link')->assertHasNoErrors();

        $this->actingAs($this->chief);
        $approval->call('approveRequest');
        $this->assertSame('pending', $request->fresh()->status->value);

        $approval->call('approveRequest');
        $this->assertSame('approved', $request->fresh()->status->value);
        $this->assertSame(296.0, (float) $request->items()->sole()->approved_quantity);
    }

    public function test_the_approver_is_asked_for_the_conversion_when_units_differ(): void
    {
        $request = $this->request([['rod 10mm', 'pcs', 40], ['cement', 'bag', 5]]);
        $rod = Product::query()->where('name', 'MS Rod (10 mm)')->value('id');
        [$rodItem, $cementItem] = $request->items()->orderBy('id')->get()->all();
        $this->actingAs($this->chief);

        $url = route('admin.inventory.stock-requests.unlisted', ['request' => $request->id, 'item' => $rodItem->id, 'product' => $rod]);
        Livewire::test(StockRequestView::class, ['stockRequest' => $request])
            ->call('linkItemProduct', $rodItem->id, $rod)->assertRedirect($url);
        $this->assertNull($rodItem->fresh()->product_id);

        Livewire::withQueryParams(['request' => $request->id, 'item' => $rodItem->id, 'product' => $rod])->test(UnlistedProducts::class)
            ->assertSet('mode', 'link')->assertSee('Requested in pcs, but the product is counted in kg.');

        Livewire::test(StockRequestView::class, ['stockRequest' => $request])
            ->call('linkItemProduct', $cementItem->id, $this->cement->id)->assertNoRedirect();
        $this->assertSame($this->cement->id, $cementItem->fresh()->product_id);
    }

    public function test_the_last_choice_is_matched_on_the_exact_name(): void
    {
        $service = app(\App\Services\Inventory\UnlistedItemService::class);
        $rod = Product::query()->where('name', 'MS Rod (10 mm)')->value('id');
        $request = $this->request([['Rod (10mm)', 'kg', 5], ['White   Holcim', 'pcs', 4]]);
        [$first, $second] = $request->items()->orderBy('id')->get()->all();
        $service->link(collect([$first]), $rod);
        $service->link(collect([$second]), $this->cement->id, 2);

        $this->assertSame([], $service->linkedBefore(['Rod']));
        $this->assertSame($rod, $service->linkedBefore(['rod (10MM)'])['rod (10mm)']->id);
        $this->assertSame($this->cement->id, $service->linkedBefore(['white holcim'])['white holcim']->id);
    }

    public function test_a_broken_address_opens_the_page(): void
    {
        $this->request([['cement', 'bag', 5]]);
        $this->keeper->panels()->sync([Panel::query()->where('slug', 'admin')->sole()->id]);

        $this->get(route('admin.inventory.stock-requests.unlisted').'?request=abc&item=x&product=y')->assertOk();
    }

    private function keyOf($page, ?string $name = null): string
    {
        return collect($page->viewData('groups')->items())->first(fn (array $group): bool => $name === null || $group['name'] === $name)['key'];
    }

    private function product(string $name, string $unit): Product
    {
        return Product::query()->create(['category_id' => $this->category->id, 'name' => $name, 'unit' => $unit, 'status' => 'active']);
    }

    private function request(array $items, string $status = 'pending'): StockRequest
    {
        $store = Store::query()->firstOrCreate(['code' => 'ST-1'], ['name' => 'Tower Store', 'type' => 'project', 'status' => true]);
        $request = StockRequest::query()->create([
            'request_no' => app(StockRequestService::class)->generateRequestNo(),
            'request_date' => now(),
            'requester_store_id' => $store->id,
            'priority' => 'normal',
            'status' => $status,
            'requested_by' => User::factory()->create()->id,
        ]);

        foreach ($items as [$name, $unit, $quantity]) {
            $request->items()->create(['product_name' => $name, 'unit' => $unit, 'quantity' => $quantity]);
        }

        return $request;
    }
}
