<?php

namespace Tests\Feature\Accounts;

use App\Enums\Accounts\TransactionType;
use App\Livewire\Admin\Accounts\Transaction\TransactionList;
use App\Livewire\Suppliers\Show\Details;
use App\Livewire\Suppliers\Show\Invoices;
use App\Models\Account;
use App\Models\BankingPaymentRequest;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Accounts\BankingTransactionService;
use App\Services\Inventory\PurchaseInvoicePaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SupplierInvoicePaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $cash;

    private PurchaseInvoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        $this->cash = Account::query()->create(['name' => 'Cash', 'code' => 'T-CASH', 'type' => 'cash', 'is_active' => true]);
        $payable = Account::query()->create(['name' => 'Accounts Payable', 'code' => 'T-AP', 'type' => 'ledger', 'is_active' => true]);
        $supplier = Supplier::query()->create(['name' => 'Rod Supplier', 'code' => 'SUP-T1', 'status' => true]);

        $this->invoice = PurchaseInvoice::query()->create([
            'supplier_id' => $supplier->id,
            'invoice_no' => 'PI-T1',
            'invoice_date' => now()->toDateString(),
            'subtotal' => 1000,
            'total_amount' => 1000,
            'due_amount' => 1000,
            'status' => 'approved',
            'accounts_payable_account_id' => $payable->id,
        ]);
    }

    public function test_completed_payment_reduces_the_invoice_due(): void
    {
        $this->complete($this->request(400));

        $this->assertInvoice(400, 600, 'partially_paid');

        $this->complete($this->request(600));

        $this->assertInvoice(1000, 0, 'paid');
    }

    public function test_payments_saved_under_the_old_reference_name_are_counted(): void
    {
        $this->complete($this->request(400));
        Transaction::query()->update(['reference_type' => PurchaseInvoice::class]);
        $this->invoice->fresh()->update(['paid_amount' => 0, 'due_amount' => 1000, 'status' => 'approved']);

        $this->artisan('purchase-invoices:sync-payments')->assertSuccessful();
        $this->assertInvoice(0, 1000, 'approved');

        $this->artisan('purchase-invoices:sync-payments', ['--apply' => true])->assertSuccessful();
        $this->assertInvoice(400, 600, 'partially_paid');
    }

    public function test_requests_cannot_exceed_the_due_together(): void
    {
        $this->request(700);

        $this->expectException(\DomainException::class);
        $this->request(400);
    }

    public function test_a_payment_above_the_due_is_not_completed(): void
    {
        $late = $this->request(700);
        $this->invoice->update(['total_amount' => 500, 'due_amount' => 500]);

        try {
            $this->complete($late);
            $this->fail('The payment was completed.');
        } catch (\DomainException) {
        }

        $this->assertSame(0, Transaction::query()->count());
        $this->assertSame('approved', $late->fresh()->status);
    }

    public function test_the_same_request_is_not_posted_twice_from_a_stale_copy(): void
    {
        $request = $this->request(400);
        $request->update(['status' => 'approved']);
        $stale = BankingPaymentRequest::query()->findOrFail($request->id);

        app(BankingTransactionService::class)->completePaymentRequest($request, $this->user->id);

        try {
            app(BankingTransactionService::class)->completePaymentRequest($stale, $this->user->id);
            $this->fail('The payment was posted twice.');
        } catch (\DomainException) {
        }

        $this->assertSame(1, Transaction::query()->count());
    }

    public function test_reversing_a_payment_makes_the_invoice_due_again(): void
    {
        $this->allow('accounts.transaction.list', 'accounts.transaction.view', 'accounts.payment.edit');
        $this->complete($this->request(1000));
        $transaction = Transaction::query()->where('type', TransactionType::SUPPLIER_PAYMENT->value)->firstOrFail();

        Livewire::test(TransactionList::class)->set('viewingId', $transaction->id)->call('reverse');

        $this->assertNotNull($transaction->fresh()->adjusted_at);
        $this->assertInvoice(0, 1000, 'approved');
    }

    public function test_viewing_transactions_is_not_enough_to_reverse(): void
    {
        $this->allow('accounts.transaction.list', 'accounts.transaction.view');
        $this->complete($this->request(1000));

        Livewire::test(TransactionList::class)
            ->set('viewingId', Transaction::query()->value('id'))
            ->call('reverse')
            ->assertForbidden();

        $this->assertInvoice(1000, 0, 'paid');
    }

    public function test_supplier_pages_need_permission(): void
    {
        $supplier = $this->invoice->supplier;

        Livewire::test(Details::class, ['supplier' => $supplier])->assertForbidden();
        Livewire::test(Invoices::class, ['supplier' => $supplier])->assertForbidden();

        $this->allow('supplier.view');
        $page = Livewire::test(Invoices::class, ['supplier' => $supplier])->assertOk()
            ->call('openPay', $this->invoice->id)
            ->assertDontSee('Send payment request')
            ->set('payAccountType', 'cash')
            ->set('payAccountId', $this->cash->id);
        $page->call('recordPayment')->assertForbidden();
        $this->assertSame(0, BankingPaymentRequest::query()->count());

        $this->allow('accounts.payment.create');
        Livewire::test(Invoices::class, ['supplier' => $supplier])
            ->call('openPay', $this->invoice->id)
            ->assertSee('Send payment request')
            ->set('payAccountType', 'cash')
            ->set('payAccountId', $this->cash->id)
            ->call('recordPayment')
            ->assertHasNoErrors();
        $this->assertSame(1, BankingPaymentRequest::query()->count());
    }

    private function request(float $amount): BankingPaymentRequest
    {
        return app(PurchaseInvoicePaymentService::class)->requestPayment($this->invoice->fresh(), [
            'amount' => $amount,
            'payment_account_id' => $this->cash->id,
            'method' => 'cash',
        ], $this->user->id);
    }

    private function complete(BankingPaymentRequest $request): void
    {
        $request->update(['status' => 'approved']);
        app(BankingTransactionService::class)->completePaymentRequest($request, $this->user->id);
    }

    private function assertInvoice(float $paid, float $due, string $status): void
    {
        $invoice = $this->invoice->fresh();
        $this->assertEqualsWithDelta($paid, (float) $invoice->paid_amount, 0.001);
        $this->assertEqualsWithDelta($due, (float) $invoice->due_amount, 0.001);
        $this->assertSame($status, $invoice->status->value);
    }

    private function allow(string ...$permissions): void
    {
        foreach ($permissions as $permission) {
            $this->user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->actingAs($this->user->fresh());
    }
}
