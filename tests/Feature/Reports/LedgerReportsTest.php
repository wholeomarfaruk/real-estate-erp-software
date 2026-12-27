<?php

namespace Tests\Feature\Reports;

use App\Models\Account;
use App\Models\PaymentSchedule;
use App\Models\Project;
use App\Models\PropertySale;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Accounts\AccountReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** One small company: every report has to tell the same story about it. */
class LedgerReportsTest extends TestCase
{
    use RefreshDatabase;

    private const JUNE = ['from_date' => '2026-06-01', 'to_date' => '2026-06-30'];

    private User $user;

    private Project $tower;

    private Project $plaza;

    private Supplier $supplier;

    /** @var array<string, Account> */
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 10:00:00');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        foreach ([
            'cash'     => ['Till Cash', 'cash', 'asset'],
            'bank'     => ['City Bank', 'bank', null],
            'stock'    => ['Stock In Hand', 'ledger', 'asset'],
            'payable'  => ['Suppliers Payable', 'ledger', 'liability'],
            'advance'  => ['Customer Deposits', 'ledger', 'liability'],
            'capital'  => ['Owner Capital', 'ledger', 'equity'],
            'sales'    => ['Flat Sales', 'ledger', 'income'],
            'material' => ['Material Used', 'ledger', 'expense'],
            'rent'     => ['Office Rent', 'ledger', 'expense'],
        ] as $key => [$name, $type, $group]) {
            $this->accounts[$key] = Account::query()->create(['name' => $name, 'code' => 'T-'.$key, 'type' => $type, 'group' => $group, 'is_active' => $key !== 'capital']);
        }

        $this->tower = Project::query()->create(['name' => 'Tower', 'code' => 'PR-1', 'status' => 'ongoing']);
        $this->plaza = Project::query()->create(['name' => 'Plaza', 'code' => 'PR-2', 'status' => 'ongoing']);
        $this->supplier = Supplier::query()->create(['name' => 'Rod Supplier', 'code' => 'SUP-T1', 'status' => true]);

        $invoice = PurchaseInvoice::query()->create([
            'supplier_id' => $this->supplier->id, 'invoice_no' => 'PI-T1', 'invoice_date' => '2026-05-10', 'due_date' => '2026-05-10', 'subtotal' => 30000,
            'total_amount' => 30000, 'paid_amount' => 10000, 'due_amount' => 20000, 'status' => 'partially_paid',
            'accounts_payable_account_id' => $this->accounts['payable']->id, 'inventory_account_id' => $this->accounts['stock']->id,
        ]);

        $customerId = DB::table('customers')->insertGetId(['customer_id' => 'CUST-1', 'name' => 'Rahim', 'phone' => '0170']);
        $propertyId = DB::table('properties')->insertGetId(['project_id' => $this->tower->id, 'name' => 'Block A']);
        $saleId = DB::table('property_sales')->insertGetId([
            'property_id' => $propertyId, 'property_unit_id' => 1, 'customer_id' => $customerId, 'sale_number' => 'SALE-1', 'schedule_name' => 'Installment',
        ]);
        $scheduleId = DB::table('payment_schedules')->insertGetId([
            'property_sale_id' => $saleId, 'payment_category' => 'installment', 'due_date' => '2026-05-01', 'amount' => 25000, 'paid_amount' => 20000, 'due_amount' => 5000,
        ]);
        DB::table('payment_schedules')->insert([
            'property_sale_id' => $saleId, 'payment_category' => 'installment', 'due_date' => '2026-07-01', 'amount' => 9000, 'due_amount' => 9000,
        ]);

        $this->entry('2026-01-05', 'owner_investment', 'cash', 'capital', 100000);
        $this->entry('2026-02-01', 'transfer', 'bank', 'cash', 40000);
        $this->entry('2026-05-10', 'purchase', 'stock', 'payable', 30000, 'purchase_invoice', $invoice->id);
        $this->entry('2026-06-02', 'material_consumption', 'material', 'stock', 12000, Project::class, $this->tower->id);
        $this->entry('2026-06-03', 'expense', 'rent', 'cash', 4000);
        $this->entry('2026-06-04', 'expense', 'rent', 'bank', 3000, 'project', $this->plaza->id);
        $this->entry('2026-06-05', 'customer_receipt', 'cash', 'advance', 20000, PaymentSchedule::class, $scheduleId);
        $this->entry('2026-06-06', 'supplier_payment', 'payable', 'bank', 10000, PurchaseInvoice::class, $invoice->id);
        $this->entry('2026-06-07', 'expense', 'rent', 'cash', 7000)->forceFill(['adjusted_at' => now()])->save();
        $this->entry('2026-06-07', 'reverse', 'cash', 'rent', 7000, relation: 'reverse');
        $this->entry('2026-06-08', 'income', 'advance', 'sales', 20000, PropertySale::class, $saleId);
    }

    public function test_profit_and_loss_for_the_company_and_for_one_project(): void
    {
        $this->assertAmounts('profit-loss', 'account', 'amount', [
            'T-sales - Flat Sales' => '20,000.00', 'Total Income' => '20,000.00',
            'T-material - Material Used' => '12,000.00', 'T-rent - Office Rent' => '7,000.00', 'Total Expense' => '19,000.00',
            'Net Profit' => '1,000.00',
        ]);
        $this->assertAmounts('profit-loss', 'account', 'amount', ['Total Income' => '20,000.00', 'Total Expense' => '12,000.00', 'Net Profit' => '8,000.00'], ['project_id' => $this->tower->id]);
        $this->assertAmounts('profit-loss', 'account', 'amount', ['Total Income' => '0.00', 'Total Expense' => '3,000.00', 'Net Loss' => '3,000.00'], ['project_id' => $this->plaza->id]);
    }

    public function test_the_balance_sheet_balances_on_any_date(): void
    {
        foreach (['2026-01-31' => 100000, '2026-05-31' => 130000, '2026-06-30' => 121000] as $date => $assets) {
            $data = app(AccountReportService::class)->buildBalanceSheetData(['to_date' => $date]);

            $this->assertEqualsWithDelta($assets, $data['sections']['asset']['total'], 0.001, $date);
            $this->assertTrue($data['is_balanced'], $date);
            $this->assertSame([], $data['unclassified']);
            $this->assertSame('As of '.\Carbon\Carbon::parse($date)->format('d M Y'), $data['meta']['period_label']);
        }
    }

    public function test_an_account_without_a_group_is_pointed_out(): void
    {
        $this->accounts['sales']->forceFill(['group' => null])->save();

        $data = app(AccountReportService::class)->buildBalanceSheetData(['to_date' => '2026-06-30']);
        $this->assertFalse($data['is_balanced']);
        $this->assertSame('T-sales - Flat Sales', $data['unclassified'][0]['name']);
        $this->assertAmounts('profit-loss', 'account', 'amount', ['T-sales - Flat Sales (set its group in Chart of Accounts)' => '20,000.00']);
    }

    public function test_trial_balance_columns_match_and_inactive_accounts_are_kept(): void
    {
        $footer = $this->report('trial-balance')['footer'];

        $this->assertSame($footer['opening_debit'], $footer['opening_credit']);
        $this->assertSame($footer['debit'], $footer['credit']);
        $this->assertSame($footer['closing_debit'], $footer['closing_credit']);
        $this->assertAmounts('trial-balance', 'account', 'closing_credit', ['T-capital - Owner Capital' => '100,000.00', 'T-payable - Suppliers Payable' => '20,000.00']);
    }

    public function test_expenses_match_between_every_expense_report(): void
    {
        $this->assertSame('19,000.00', $this->report('expense')['footer']['amount']);
        $this->assertSame('12,000.00', $this->report('expense', ['project_id' => $this->tower->id])['footer']['amount']);
        $this->assertSame('19,000.00', $this->report('monthly-expense')['footer']['total']);
        $this->assertSame('19,000.00', $this->report('daily-summary')['footer']['expense']);

        $this->assertAmounts('project-wise-expense', 'project', 'total', ['Tower' => '12,000.00', 'Plaza' => '3,000.00', 'Office / no project' => '4,000.00']);
        $this->assertSame('19,000.00', $this->report('project-wise-expense')['footer']['total']);
        $this->assertAmounts('project-profit', 'project', 'collected', ['Tower' => '20,000.00', 'Plaza' => '0.00']);
        $this->assertAmounts('project-profit', 'project', 'profit', ['Tower' => '8,000.00', 'Plaza' => '-3,000.00']);
    }

    public function test_payment_and_collection_list_only_real_money(): void
    {
        $this->assertSame(['20,000.00'], array_column($this->report('collection')['rows'], 'amount'));
        $this->assertSame(['4,000.00', '3,000.00', '10,000.00'], array_column($this->report('payment')['rows'], 'amount'));
        $this->assertSame(['10,000.00'], array_column($this->report('payment', ['supplier_id' => $this->supplier->id])['rows'], 'amount'));
        $this->assertSame('3,000.00', $this->report('payment', ['project_id' => $this->plaza->id])['footer']['amount']);
    }

    public function test_money_in_and_out_agree_and_ignore_transfers_and_reversals(): void
    {
        $this->assertAmounts('cash-flow', 'head', 'amount', [
            'Opening balance' => '100,000.00', 'Total Receipts' => '20,000.00', 'Total Payments' => '17,000.00', 'Closing balance' => '103,000.00',
        ]);

        $year = ['from_date' => '2026-01-01', 'to_date' => '2026-06-15'];
        $this->assertCount(6, $this->report('monthly-summary', $year)['rows']);
        $this->assertAmounts('monthly-summary', 'month', 'money_in', ['Jan 2026' => '100,000.00', 'Feb 2026' => '0.00', 'Jun 2026' => '20,000.00'], $year);
        $this->assertAmounts('monthly-summary', 'month', 'money_out', ['Jun 2026' => '17,000.00'], $year);
        $this->assertAmounts('monthly-summary', 'month', 'profit', ['Jun 2026' => '1,000.00'], $year);

        $daily = $this->report('daily-summary')['footer'];
        $this->assertSame(['20,000.00', '17,000.00', '3,000.00'], [$daily['collection'], $daily['payment'], $daily['net']]);
    }

    public function test_the_bank_book_starts_from_the_opening_balance(): void
    {
        $this->assertSame('27,000.00', $this->report('bank-book')['footer']['balance']);
        $this->assertSame('76,000.00', $this->report('cash-book')['footer']['balance']);
    }

    public function test_customer_and_supplier_reports(): void
    {
        $customer = $this->report('customer-ledger');
        $this->assertSame('25,000.00', $customer['rows'][0]['balance']);
        $this->assertSame('5,000.00', $customer['footer']['balance']);

        $due = $this->report('customer-due')['rows'][0];
        $this->assertSame(['Rahim', 'Tower', '9,000.00', '5,000.00', '14,000.00'], [$due['name'], $due['project'], $due['upcoming'], $due['d60'], $due['total']]);

        $supplier = $this->report('supplier-ledger', ['supplier_id' => $this->supplier->id]);
        $this->assertSame('30,000.00', $supplier['rows'][0]['balance']);
        $this->assertSame('20,000.00', $supplier['footer']['balance']);
        $this->assertSame('20,000.00', $this->report('supplier-due')['footer']['overdue']);
    }

    public function test_a_payment_that_clears_an_advance_counts_only_the_money(): void
    {
        $entry = $this->entry('2026-06-10', 'supplier_payment', 'payable', 'bank', 500);
        $entry->lines()->create(['account_id' => $this->accounts['payable']->id, 'debit' => 300, 'credit' => 0]);
        $entry->lines()->create(['account_id' => $this->accounts['stock']->id, 'debit' => 0, 'credit' => 300]);

        $this->assertAmounts('cash-flow', 'head', 'amount', ['Total Receipts' => '20,000.00', 'Total Payments' => '17,500.00', 'Closing balance' => '102,500.00']);
        $this->assertSame('17,500.00', $this->report('daily-summary')['footer']['payment']);
    }

    public function test_the_account_filter_means_the_same_in_every_expense_report(): void
    {
        foreach (['cash' => '4,000.00', 'rent' => '7,000.00', 'material' => '12,000.00'] as $account => $expected) {
            $filter = ['account_id' => $this->accounts[$account]->id];

            $this->assertSame($expected, $this->report('expense', $filter)['footer']['amount'], $account);
            $this->assertSame($expected, $this->report('project-wise-expense', $filter)['footer']['total'], $account);
            $this->assertSame($expected, $this->report('daily-summary', $filter)['footer']['expense'], $account);
        }
    }

    public function test_project_income_and_supplier_advance_reach_their_project(): void
    {
        Schema::disableForeignKeyConstraints();
        $requestId = DB::table('banking_payment_requests')->insertGetId([
            'request_no' => 'BR-1', 'amount' => 600, 'requested_by' => $this->user->id, 'sourceable_type' => Project::class, 'sourceable_id' => $this->plaza->id,
        ] + $this->required('banking_payment_requests'));
        $this->entry('2026-06-11', 'income', 'cash', 'sales', 600, 'banking_payment_request', $requestId);

        $storeId = DB::table('stores')->insertGetId(['name' => 'Plaza Store', 'code' => 'ST-1', 'type' => 'project', 'project_id' => $this->plaza->id]);
        $orderId = DB::table('purchase_orders')->insertGetId(['po_no' => 'PO-1', 'supplier_id' => $this->supplier->id, 'store_id' => $storeId] + $this->required('purchase_orders'));
        $advance = $this->entry('2026-06-12', 'advance_payment', 'stock', 'bank', 900, Supplier::class, $this->supplier->id);
        DB::table('purchase_funds')->insert(['purchase_order_id' => $orderId, 'amount' => 900, 'transaction_id' => $advance->id] + $this->required('purchase_funds'));
        $this->entry('2026-06-12', 'advance_payment', 'stock', 'bank', 50, Supplier::class, $this->supplier->id);
        Schema::enableForeignKeyConstraints();

        $plaza = ['project_id' => $this->plaza->id];
        $this->assertAmounts('profit-loss', 'account', 'amount', ['Total Income' => '600.00'], $plaza);
        $this->assertSame('600.00', $this->report('collection', $plaza)['footer']['amount']);
        $this->assertSame('3,900.00', $this->report('payment', $plaza)['footer']['amount']);
        $this->assertSame('17,950.00', $this->report('payment')['footer']['amount']);
    }

    public function test_salary_and_staff_advance(): void
    {
        $employeeId = DB::table('employees')->insertGetId(['employee_id' => 'E-1', 'name' => 'Karim', 'joining_date' => '2025-01-01']);
        DB::table('payrolls')->insert(['employee_id' => $employeeId, 'month' => 6, 'year' => 2026, 'gross_salary' => 15000, 'deduction_total' => 1000, 'net_salary' => 14000]);
        DB::table('employee_advances')->insert([
            'employee_id' => $employeeId, 'advance_date' => '2026-06-01', 'amount' => 5000, 'adjusted_amount' => 1000, 'remaining_amount' => 4000,
            'transaction_id' => Transaction::query()->value('id'),
        ]);

        $this->assertSame('14,000.00', $this->report('salary')['footer']['due']);
        $this->assertSame([], $this->report('salary', ['from_date' => '2026-05-01', 'to_date' => '2026-05-31'])['rows']);
        $this->assertSame('4,000.00', $this->report('employee-advance')['footer']['remaining']);
    }

    public function test_every_report_opens_and_exports(): void
    {
        Permission::findOrCreate('accounts.report.view', 'web');
        $this->user->givePermissionTo('accounts.report.view');

        $reports = collect(config('reports.finance.reports'))->where('permission', 'accounts.report.view');
        $this->assertCount(count(app(AccountReportService::class)->definitions()), $reports);

        foreach ($reports as $slug => $report) {
            $this->assertTrue(\Route::has('admin.reports.finance.'.$slug), $slug);
            Livewire::test($report['component'])->assertOk()->assertSee($report['title'])->call('resetFilters')->assertOk();
        }

        foreach (array_keys(app(AccountReportService::class)->definitions()) as $key) {
            foreach (['excel', 'pdf'] as $format) {
                $this->withoutMiddleware()->get(route('admin.accounts.reports.export.'.$format, ['report' => $key] + self::JUNE))->assertOk();
            }
        }
    }

    private function entry(string $date, string $type, string $debit, string $credit, float $amount, ?string $referenceType = null, ?int $referenceId = null, ?string $relation = null): Transaction
    {
        $transaction = Transaction::query()->create([
            'datetime' => $date.' 12:00:00', 'type' => $type, 'reference_type' => $referenceType, 'reference_id' => $referenceId, 'relation_type' => $relation, 'created_by' => $this->user->id,
        ]);
        $transaction->lines()->create(['account_id' => $this->accounts[$debit]->id, 'debit' => $amount, 'credit' => 0]);
        $transaction->lines()->create(['account_id' => $this->accounts[$credit]->id, 'debit' => 0, 'credit' => $amount]);

        return $transaction;
    }

    /** Filler for columns that must have a value but do not matter here. */
    private function required(string $table): array
    {
        return collect(Schema::getColumns($table))
            ->reject(fn (array $column): bool => $column['nullable'] || $column['default'] !== null || $column['auto_increment'])
            ->mapWithKeys(fn (array $column): array => [$column['name'] => match (true) {
                str_contains($column['type_name'], 'date') || str_contains($column['type_name'], 'time') => '2026-06-01',
                str_contains($column['type_name'], 'char') || $column['type_name'] === 'text'            => 'x',
                default                                                                                 => 1,
            }])->all();
    }

    private function report(string $key, array $filters = []): array
    {
        return app(AccountReportService::class)->build($key, $filters + self::JUNE);
    }

    private function assertAmounts(string $report, string $nameKey, string $amountKey, array $expected, array $filters = []): void
    {
        $actual = array_column($this->report($report, $filters)['rows'], $amountKey, $nameKey);

        foreach ($expected as $name => $amount) {
            $this->assertSame($amount, $actual[$name] ?? null, "{$report}: {$name}");
        }
    }
}
