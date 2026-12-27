<?php

namespace Tests\Feature\Hrm;

use App\Livewire\Admin\Accounts\Transaction\TransactionList;
use App\Models\Account;
use App\Models\BankingPaymentRequest;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\Payroll;
use App\Models\User;
use App\Services\Accounts\BankingTransactionService;
use App\Services\Hrm\EmployeeAdvanceService;
use App\Services\Hrm\PayrollService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class EmployeeAdvanceReversalTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Employee $employee;

    private Payroll $payroll;

    private EmployeeAdvance $advance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        foreach (['accounts.transaction.list', 'accounts.transaction.view', 'accounts.payment.edit'] as $permission) {
            $this->user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->actingAs($this->user);

        $cash = Account::query()->create(['name' => 'Cash', 'code' => 'T-CASH', 'type' => 'cash', 'is_active' => true]);
        foreach (['ASSET-EMP-ADV' => 'Employee Advance', 'LIAB-SAL-PAY' => 'Salary Payable'] as $code => $name) {
            Account::query()->firstOrCreate(['code' => $code], ['name' => $name, 'type' => 'ledger', 'is_active' => true]);
        }

        $this->employee = Employee::query()->create([
            'employee_id' => 'EMP-T1', 'name' => 'Test Employee', 'basic_salary' => 1000, 'status' => 'active',
            'joining_date' => now()->toDateString(),
        ]);
        $this->payroll = Payroll::query()->create([
            'employee_id' => $this->employee->id, 'month' => 12, 'year' => 2026, 'payroll_date' => now()->toDateString(),
            'basic_salary' => 1000, 'gross_salary' => 1000, 'net_salary' => 1000, 'payment_status' => 'pending',
        ]);

        $this->advance = app(EmployeeAdvanceService::class)->createAdvance([
            'employee_id' => $this->employee->id, 'amount' => 500, 'advance_date' => now()->toDateString(),
            'account_id' => $cash->id, 'payment_method' => 'cash',
        ], $this->user->id);
        $this->completeLatestRequest();
    }

    public function test_reversing_the_advance_leaves_nothing_to_recover(): void
    {
        $this->reverse($this->advance->fresh()->transaction_id);

        $this->assertAdvance(0, 0, 'cancelled');

        $this->expectException(\DomainException::class);
        $this->recover(100);
    }

    public function test_reversing_a_recovery_restores_the_advance_and_the_salary_due(): void
    {
        $this->recover(200);
        $request = $this->completeLatestRequest();
        $this->assertAdvance(200, 300, 'partial');
        $this->assertSame('partial', $this->payroll->fresh()->payment_status);

        $this->reverse($request->transaction_id);

        $this->assertAdvance(0, 500, 'pending');
        $this->assertSame(0, $this->advance->adjustments()->count());
        $this->assertSame('pending', $this->payroll->fresh()->payment_status);

        // The full amount can be recovered again.
        $this->recover(500);
        $this->completeLatestRequest();
        $this->assertAdvance(500, 0, 'cleared');
    }

    public function test_an_advance_with_a_recovery_cannot_be_reversed_first(): void
    {
        $transactionId = $this->advance->fresh()->transaction_id;

        $this->recover(200);
        $this->reverse($transactionId, reversed: false);

        $request = $this->completeLatestRequest();
        $this->reverse($transactionId, reversed: false);
        $this->assertAdvance(200, 300, 'partial');

        $this->reverse($request->transaction_id);
        $this->reverse($transactionId);
        $this->assertAdvance(0, 0, 'cancelled');
    }

    private function recover(float $amount): void
    {
        app(PayrollService::class)->addPayrollPayment($this->payroll, [
            'payment_type' => 'advance', 'advance_id' => $this->advance->id, 'amount' => $amount,
            'payment_date' => now()->toDateString(),
        ], $this->user->id);
    }

    private function completeLatestRequest(): BankingPaymentRequest
    {
        $request = BankingPaymentRequest::query()->latest('id')->firstOrFail();
        $request->update(['status' => 'approved']);
        app(BankingTransactionService::class)->completePaymentRequest($request, $this->user->id);

        return $request->fresh();
    }

    private function reverse(int $transactionId, bool $reversed = true): void
    {
        Livewire::test(TransactionList::class)->set('viewingId', $transactionId)->call('reverse');

        $this->assertSame($reversed, \App\Models\Transaction::query()->findOrFail($transactionId)->adjusted_at !== null);
        $this->assertSame($reversed ? 1 : 0, \App\Models\Transaction::query()->where('reference_no', 'REV-'.$transactionId)->count());
    }

    private function assertAdvance(float $adjusted, float $remaining, string $status): void
    {
        $advance = $this->advance->fresh();
        $this->assertEqualsWithDelta($adjusted, (float) $advance->adjusted_amount, 0.001);
        $this->assertEqualsWithDelta($remaining, (float) $advance->remaining_amount, 0.001);
        $this->assertSame($status, $advance->status);
    }
}
