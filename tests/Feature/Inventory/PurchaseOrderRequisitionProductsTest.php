<?php

namespace Tests\Feature\Inventory;

use App\Livewire\Admin\Inventory\PurchaseOrder\PurchaseOrderForm;
use App\Livewire\Admin\Inventory\PurchaseOrder\PurchaseOrderView;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\StockBalance;
use App\Models\StockRequest;
use App\Models\StockReceive;
use App\Models\StockRequestPurchaseOrderLink;
use App\Models\Store;
use App\Models\TransferTransaction;
use App\Models\User;
use App\Services\Inventory\StockRequestService;
use App\Services\Inventory\StockTransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PurchaseOrderRequisitionProductsTest extends TestCase
{
    use RefreshDatabase;

    private Store $office;

    private Store $site;

    private Product $rod;

    private Product $cement;

    protected function setUp(): void
    {
        parent::setUp();

        $this->office = Store::query()->create(['name' => 'Head Office Store', 'code' => 'OF-1', 'type' => 'office', 'status' => true]);
        $this->site = Store::query()->create(['name' => 'Tower Store', 'code' => 'ST-1', 'type' => 'project', 'status' => true]);
        $this->rod = $this->product('Rod 16mm', 'Kg');
        $this->cement = $this->product('Cement', 'Bag');

        $role = Role::findOrCreate('storemanager', 'web');
        $role->givePermissionTo(collect(['view', 'create', 'update', 'submit'])
            ->map(fn (string $name) => Permission::findOrCreate('inventory.purchase_order.'.$name, 'web')));

        $user = User::factory()->create();
        $user->assignRole($role);
        $user->assignedStores()->attach($this->office->id);
        $this->actingAs($user);
    }

    public function test_one_click_adds_the_product_with_quantity_and_requests(): void
    {
        $first = $this->request('REQ-1', [[$this->rod, 100, 80, 30]], 'partially_fulfilled');
        $second = $this->request('REQ-2', [[$this->rod, 20], [$this->cement, 10]]);
        $this->request('REQ-3', [[$this->rod, 500]], 'pending');
        StockBalance::query()->create(['store_id' => $this->office->id, 'product_id' => $this->rod->id, 'quantity' => 15]);
        StockBalance::query()->create(['store_id' => $this->site->id, 'product_id' => $this->rod->id, 'quantity' => 40]);

        $form = Livewire::test(PurchaseOrderForm::class)
            ->assertSee('REQ-1, Tower Store: 50 Kg')
            ->assertDontSee('REQ-3')
            ->call('addRequisitionProduct', $this->rod->id);

        // 80 - 30 + 20 needed, 15 in the office
        $this->assertCount(1, $form->get('items'));
        $this->assertEquals(55, $form->get('items.0.quantity'));
        $this->assertSame('Kg', $form->get('items.0.unit'));
        $this->assertSame([$first->id, $second->id], $form->get('items.0.stock_request_ids'));

        $form->call('addRequisitionProduct', $this->cement->id)
            ->set('items.0.estimated_unit_price', 100)
            ->call('addRequisitionProduct', $this->rod->id)
            ->assertCount('items', 2)
            ->assertSet('fund_request_amount', 5500.0)
            ->call('saveDraft')->assertHasNoErrors()->assertRedirect();

        $order = PurchaseOrder::query()->with('items')->sole();
        $this->assertEqualsCanonicalizing([55.0, 10.0], $order->items->map(fn ($item) => (float) $item->quantity)->all());
        $this->assertSame(3, $order->stockRequestLinks()->count());
    }

    public function test_quantity_in_other_open_orders_is_not_bought_twice(): void
    {
        $this->request('REQ-1', [[$this->rod, 60]]);
        $this->request('REQ-2', [[$this->rod, 40]]);
        $this->add($this->rod);

        // Same order linked to two requests counts once; more is needed after a new request
        $this->assertTrue($this->list()->first()['to_buy'] === 0.0);
        $this->request('REQ-3', [[$this->rod, 25]]);
        $this->assertEquals(['on_order' => 100, 'to_buy' => 25], collect($this->list()->first())->only('on_order', 'to_buy')->all());

        // The order being edited does not count against itself
        $edit = Livewire::test(PurchaseOrderForm::class, ['purchaseOrder' => PurchaseOrder::query()->sole()]);
        $this->assertEquals(125, $edit->instance()->requisitionProducts->first()['to_buy']);

        PurchaseOrder::query()->update(['status' => 'cancelled']);
        $this->assertEquals(125, $this->list()->first()['to_buy']);
    }

    public function test_goods_on_the_way_to_the_site_are_not_bought_again(): void
    {
        $request = $this->request('REQ-1', [[$this->rod, 60], [$this->cement, 10]]);
        StockBalance::query()->create(['store_id' => $this->office->id, 'product_id' => $this->rod->id, 'quantity' => 40, 'avg_unit_price' => 90]);

        $transfer = TransferTransaction::query()->create([
            'transfer_no' => 'TR-1', 'transfer_date' => '2026-12-21', 'sender_store_id' => $this->office->id,
            'receiver_store_id' => $this->site->id, 'requested_by' => auth()->id(), 'status' => 'approved',
        ]);
        $transfer->items()->create(['product_id' => $this->rod->id, 'quantity' => 40, 'unit_price' => 90, 'total_price' => 3600]);
        app(StockRequestService::class)->linkTransfer($request, $transfer);

        $toBuy = fn (): float => $this->list()->firstWhere('product_id', $this->rod->id)['to_buy'];
        $this->assertEquals(20, $toBuy());

        // The need stays 20 while the goods travel and after they arrive
        app(StockTransferService::class)->dispatchTransfer($transfer->fresh());
        $this->assertEquals(0, StockBalance::query()->where('store_id', $this->office->id)->sum('quantity'));
        $this->assertEquals(20, $toBuy());

        app(StockTransferService::class)->completeTransfer($transfer->fresh());
        $this->assertEquals(20, $toBuy());
    }

    public function test_received_goods_move_from_on_order_to_office_stock(): void
    {
        $this->request('REQ-1', [[$this->rod, 60]]);
        $this->add($this->rod);
        $order = PurchaseOrder::query()->with('items')->sole();
        $order->update(['status' => 'partially_received']);

        $receive = StockReceive::query()->create([
            'receive_no' => 'SR-1', 'receive_date' => '2026-12-22', 'store_id' => $this->office->id,
            'purchase_order_id' => $order->id, 'created_by' => auth()->id(), 'status' => 'posted',
        ]);
        $receive->items()->create(['product_id' => $this->rod->id, 'purchase_order_item_id' => $order->items[0]->id, 'quantity' => 25, 'unit_price' => 1, 'total_price' => 25]);
        StockBalance::query()->create(['store_id' => $this->office->id, 'product_id' => $this->rod->id, 'quantity' => 25]);

        $this->assertEquals(
            ['office_stock' => 25, 'on_order' => 35, 'to_buy' => 0],
            collect($this->list()->first())->only('office_stock', 'on_order', 'to_buy')->all()
        );
    }

    public function test_add_all_skips_covered_and_refused_products(): void
    {
        $sand = $this->product('Sand', 'Cft');
        $brick = $this->product('Brick', 'Pcs');
        $this->request('REQ-1', [[$this->rod, 60], [$this->cement, 10], [$sand, 30], [$brick, 900, 0]]);
        StockBalance::query()->create(['store_id' => $this->office->id, 'product_id' => $sand->id, 'quantity' => 30]);

        $form = Livewire::test(PurchaseOrderForm::class)
            ->assertSee('Already covered')
            ->call('addAllRequisitionProducts');

        $this->assertSame([$this->cement->id, $this->rod->id], array_column($form->get('items'), 'product_id'));
        $this->assertFalse($form->instance()->requisitionProducts->contains('product_id', $brick->id));

        // A covered product can still be added on purpose
        $form->call('addRequisitionProduct', $sand->id);
        $this->assertEquals(30, $form->get('items.2.quantity'));

        $form->call('addRequisitionProduct', $brick->id)->assertCount('items', 3);
    }

    public function test_removing_or_changing_a_product_drops_its_requests(): void
    {
        $this->request('REQ-1', [[$this->rod, 60], [$this->cement, 10]]);
        $this->add($this->rod);
        $order = PurchaseOrder::query()->sole();

        Livewire::test(PurchaseOrderForm::class, ['purchaseOrder' => $order])
            ->set('items.0.product_id', $this->cement->id)
            ->assertSet('items.0.stock_request_ids', [])
            ->call('saveDraft')->assertHasNoErrors();
        $this->assertSame(0, StockRequestPurchaseOrderLink::query()->count());

        Livewire::test(PurchaseOrderForm::class)
            ->call('addRequisitionProduct', $this->rod->id)
            ->call('removeItem', 0)
            ->assertCount('items', 1)
            ->assertSet('items.0.product_id', null);
    }

    public function test_order_page_shows_the_requested_quantity_of_that_product(): void
    {
        $this->request('REQ-1', [[$this->rod, 60], [$this->cement, 10]]);
        $this->add($this->cement);
        $order = PurchaseOrder::query()->with('items')->sole();

        $details = Livewire::test(PurchaseOrderView::class, ['purchaseOrder' => $order])
            ->call('openLinkedRequestDetails', $order->items[0]->id)
            ->get('linkedRequestDetails');

        $this->assertEquals(10, $details['total_requested']);
    }

    public function test_a_copied_order_can_be_saved(): void
    {
        $this->request('REQ-1', [[$this->rod, 60]]);
        $this->add($this->rod);

        Livewire::withQueryParams(['copy' => PurchaseOrder::query()->sole()->id])
            ->test(PurchaseOrderForm::class)
            ->assertSet('items.0.product_id', $this->rod->id)
            ->call('saveDraft')->assertRedirect();

        $this->assertSame(2, PurchaseOrder::query()->count());
        $this->assertSame(1, StockRequestPurchaseOrderLink::query()->count());
    }

    public function test_a_submitted_order_shows_no_list(): void
    {
        $this->request('REQ-1', [[$this->rod, 60], [$this->cement, 5]]);
        $this->add($this->rod);
        $order = PurchaseOrder::query()->sole();
        $order->update(['status' => 'approved']);

        Livewire::test(PurchaseOrderForm::class, ['purchaseOrder' => $order->fresh()])
            ->assertDontSee('Products from stock requests')
            ->call('addRequisitionProduct', $this->cement->id)
            ->assertCount('items', 1);
    }

    private function add(Product $product): void
    {
        Livewire::test(PurchaseOrderForm::class)
            ->call('addRequisitionProduct', $product->id)
            ->call('saveDraft')->assertHasNoErrors()->assertRedirect();
    }

    private function list(): Collection
    {
        return Livewire::test(PurchaseOrderForm::class)->instance()->requisitionProducts;
    }

    private function product(string $name, string $unit): Product
    {
        return Product::query()->create(['category_id' => ProductCategory::query()->firstOrCreate(['name' => 'Materials', 'slug' => 'materials'])->id, 'name' => $name, 'sku' => str($name)->slug(), 'unit' => $unit, 'status' => 'active']);
    }

    /** @param  array<int, array{0:Product, 1:float, 2?:float, 3?:float}>  $lines  product, requested, approved, fulfilled */
    private function request(string $no, array $lines, string $status = 'approved'): StockRequest
    {
        $request = StockRequest::query()->create([
            'request_no' => $no, 'request_date' => '2026-12-20', 'requester_store_id' => $this->site->id,
            'requested_by' => auth()->id(), 'status' => $status,
        ]);

        foreach ($lines as $line) {
            $request->items()->create([
                'product_id' => $line[0]->id, 'quantity' => $line[1],
                'approved_quantity' => $line[2] ?? null, 'fulfilled_quantity' => $line[3] ?? 0,
            ]);
        }

        return $request;
    }
}
