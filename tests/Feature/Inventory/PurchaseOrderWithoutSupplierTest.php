<?php

namespace Tests\Feature\Inventory;

use App\Livewire\Admin\Inventory\PurchaseOrder\PurchaseFundForm;
use App\Livewire\Admin\Inventory\PurchaseOrder\PurchaseOrderForm;
use App\Livewire\Admin\Inventory\PurchaseOrder\PurchaseOrderList;
use App\Livewire\Admin\Inventory\PurchaseOrder\PurchaseOrderView;
use App\Livewire\Admin\Inventory\StockReceive\StockReceiveForm;
use App\Models\Account;
use App\Models\BankingPaymentRequest;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\StockReceive;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Inventory\PurchaseInvoicePaymentService;
use Database\Seeders\AccountingEventSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PurchaseOrderWithoutSupplierTest extends TestCase
{
    use RefreshDatabase;

    private Store $office;

    private Product $rod;

    private Supplier $supplier;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ChartOfAccountsSeeder::class, AccountingEventSeeder::class]);

        $this->office = Store::query()->create(['name' => 'Head Office Store', 'code' => 'OF-1', 'type' => 'office', 'status' => true]);
        $category = ProductCategory::query()->create(['name' => 'Materials', 'slug' => 'materials', 'status' => true]);
        $this->rod = Product::query()->create(['category_id' => $category->id, 'name' => 'Rod', 'sku' => 'rod', 'unit' => 'Kg', 'status' => 'active']);
        $this->supplier = Supplier::query()->create(['name' => 'Rod Supplier', 'code' => 'SUP-1', 'status' => true]);

        $this->user = User::factory()->create();
        foreach ([
            'inventory.purchase_order.view', 'inventory.purchase_order.create', 'inventory.purchase_order.update',
            'inventory.purchase_order.submit', 'inventory.purchase_order.fund_release',
            'inventory.stock.receive.create', 'inventory.stock.receive.update', 'inventory.stock.receive.post',
        ] as $permission) {
            $this->user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->actingAs($this->user);
    }

    public function test_an_order_is_created_and_submitted_without_a_supplier(): void
    {
        // "" is what the browser sends when a chosen supplier is cleared again
        $this->form()->set('supplier_id', (string) $this->supplier->id)->set('supplier_id', '')
            ->call('submitNow')->assertHasNoErrors()->assertRedirect();

        $order = PurchaseOrder::query()->sole();
        $this->assertNull($order->supplier_id);
        $this->assertSame('pending_engineer', $order->status->value);

        Livewire::test(PurchaseOrderList::class)->assertOk()->assertSee($order->po_no);
        Livewire::test(PurchaseOrderView::class, ['purchaseOrder' => $order])->assertOk();
    }

    public function test_the_supplier_can_be_chosen_when_the_goods_arrive(): void
    {
        $order = $this->approvedOrder();

        Livewire::test(StockReceiveForm::class)
            ->set('purchase_order_id', $order->id)
            ->set('supplier_id', $this->supplier->id)
            ->assertSee($order->po_no)
            ->assertSet('items.0.product_id', $this->rod->id)
            ->call('postNow')->assertHasNoErrors()->assertRedirect();

        $receive = StockReceive::query()->sole();
        $this->assertSame($this->supplier->id, $receive->supplier_id);

        $this->assertSame($this->supplier->id, PurchaseInvoice::query()->sole()->supplier_id);
        $this->assertSame('received', $order->fresh()->status->value);
    }

    public function test_the_receive_form_hides_orders_of_other_suppliers(): void
    {
        $order = $this->approvedOrder();
        $order->update(['supplier_id' => Supplier::query()->create(['name' => 'Other', 'code' => 'SUP-2', 'status' => true])->id]);

        Livewire::test(StockReceiveForm::class)->assertSee($order->po_no)
            ->set('supplier_id', $this->supplier->id)->assertDontSee($order->po_no);
    }

    public function test_the_fund_form_asks_for_the_supplier_and_saves_it(): void
    {
        $order = $this->approvedOrder();
        $receive = $this->receiveWithoutSupplier($order);
        $cash = Account::query()->create(['name' => 'Test Cash', 'code' => 'T-CASH', 'type' => 'cash', 'is_active' => true]);

        $form = Livewire::test(PurchaseFundForm::class, ['purchaseOrder' => $order->fresh()])
            ->assertSee('This order has no supplier yet')
            ->set('account_type', 'cash')->set('payment_account_id', $cash->id)
            ->set('method', 'cash')->set('amount', 400)
            ->call('save')->assertHasErrors(['supplier_id' => 'required']);
        $this->assertSame(0, BankingPaymentRequest::query()->count());

        $form->set('supplier_id', $this->supplier->id)->call('save')->assertHasNoErrors()->assertRedirect();

        $this->assertSame($this->supplier->id, $order->fresh()->supplier_id);
        $this->assertSame($this->supplier->id, $receive->fresh()->supplier_id);
        $this->assertSame($this->supplier->id, PurchaseInvoice::query()->sole()->supplier_id);
        $this->assertSame('Rod Supplier', BankingPaymentRequest::query()->sole()->name);

        Livewire::test(PurchaseFundForm::class, ['purchaseOrder' => $order->fresh()])->assertDontSee('This order has no supplier yet');
    }

    public function test_an_invoice_without_a_supplier_can_be_printed_and_paid(): void
    {
        $this->receiveWithoutSupplier($this->approvedOrder());
        $invoice = PurchaseInvoice::query()->sole();
        $this->assertNull($invoice->supplier_id);

        $this->assertStringContainsString('Not specified', view('pdf.inventory.purchase-invoice', ['invoice' => $invoice, 'companyName' => 'Test'])->render());

        $payable = Account::query()->create(['name' => 'AP', 'code' => 'T-AP', 'type' => 'ledger', 'is_active' => true]);
        $cash = Account::query()->create(['name' => 'Test Cash', 'code' => 'T-CASH', 'type' => 'cash', 'is_active' => true]);
        $invoice->update(['status' => 'approved', 'accounts_payable_account_id' => $payable->id]);

        $request = app(PurchaseInvoicePaymentService::class)
            ->requestPayment($invoice, ['amount' => 100, 'payment_account_id' => $cash->id], $this->user->id);
        $this->assertSame('Payment for Purchase Invoice #'.$invoice->invoice_no, $request->description);
    }

    private function form(): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::test(PurchaseOrderForm::class)
            ->set('store_id', $this->office->id)
            ->set('items.0.product_id', $this->rod->id)
            ->set('items.0.quantity', 10)
            ->set('items.0.estimated_unit_price', 100);
    }

    private function approvedOrder(): PurchaseOrder
    {
        $this->form()->call('saveDraft')->assertHasNoErrors()->assertRedirect();
        $order = PurchaseOrder::query()->sole();
        $order->update(['status' => 'approved', 'approved_amount' => 1000]);

        return $order;
    }

    private function receiveWithoutSupplier(PurchaseOrder $order): StockReceive
    {
        Livewire::test(StockReceiveForm::class)->set('purchase_order_id', $order->id)->call('postNow')->assertHasNoErrors()->assertRedirect();
        $receive = StockReceive::query()->sole();

        return $receive;
    }
}
