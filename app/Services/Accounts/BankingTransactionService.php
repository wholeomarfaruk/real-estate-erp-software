<?php

namespace App\Services\Accounts;

use App\Accounting\PostingContext;
use App\Enums\Accounts\PaymentRequestSourceType;
use App\Enums\Accounts\TransactionType;
use App\Models\Account;
use App\Models\BankingPaymentRequest;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeAdvanceAdjustment;
use App\Models\PayrollPayment;
use App\Models\PurchaseFund;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

class BankingTransactionService
{
    public function __construct(
        private readonly PostingEngine $engine,
        private readonly LedgerService $ledger,
    ) {}

    /**
     * Complete a banking payment request by posting the appropriate double-entry
     * transaction. Routes to the correct handler based on source type.
     *
     * @throws \DomainException
     */
    public function completePaymentRequest(
        BankingPaymentRequest $request,
        int $userId
    ): Transaction {
        $transaction = $this->postPaymentRequest($request, $userId);

        // Carry the party chosen on the request (or its source record's profile) to the entry.
        $profileId = $request->master_profile_id
            ?? app(\App\Services\Profiles\ProfileTransactionResolver::class)
                ->profileFor($request->sourceable_type, $request->sourceable_id ? (int) $request->sourceable_id : null);

        if ($profileId && ! $transaction->master_profile_id) {
            $transaction->update(['master_profile_id' => $profileId]);
        }

        // Journal Posting / Fund Entry requests carry an explicit entry date (e.g. a
        // backdated journal or opening balance): book the entry on that date, not on
        // the day it was approved. Other request types keep their existing posting time.
        $entryDateValue = $request->external_data['entry_date'] ?? null;
        if ($entryDateValue) {
            $entryDate = \Illuminate\Support\Carbon::parse($entryDateValue)->setTimeFrom(now());
            if (! $entryDate->isSameDay($transaction->datetime)) {
                $transaction->update(['datetime' => $entryDate]);
            }
        }

        return $transaction;
    }

    private function postPaymentRequest(
        BankingPaymentRequest $request,
        int $userId
    ): Transaction {
        return DB::transaction(function () use ($request, $userId): Transaction {
            // Lock and re-read, so a double click cannot post the same payment twice.
            BankingPaymentRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $request->refresh();

            $this->validatePaymentRequest($request);

            $sourceType = $request->source_type;

            // Office expense payment (no sourceable model required)
            if ($sourceType === TransactionType::OFFICE_EXPENSE->value) {
                return $this->postOfficeExpensePayment($request, $userId);
            }

            // Expense payments (all PAYMENT group transaction types)
            $paymentTypes = TransactionType::payments();
            if (in_array($sourceType, $paymentTypes)) {
                return $this->postExpensePayment($request, $userId);
            }

            // Payroll payment
            if ($sourceType === PaymentRequestSourceType::PAYROLL->value) {
                return $this->postPayrollPayment($request, $userId);
            }

            // Supplier invoice payment
            if ($sourceType === PaymentRequestSourceType::SUPPLIER->value) {
                return $this->postSupplierPayment($request, $userId);
            }

            // Advance fund (purchase order)
            if ($sourceType === TransactionType::ADVANCE->value) {
                return $this->postAdvanceFund($request, $userId);
            }

            // Employee advance disbursement
            if ($sourceType === PaymentRequestSourceType::EMPLOYEE_ADVANCE->value) {
                return $this->postEmployeeAdvancePayment($request, $userId);
            }

            // Income / deposit / opening balance
            if ($sourceType === TransactionType::INCOME->value) {
                return $this->postIncome($request, $userId);
            }

            // Journal Posting items (receipts / contra / journal) — generic
            // pre-stored double entry: Dr debit_account / Cr credit_account.
            $genericTypes = array_merge(TransactionType::receipts(), TransactionType::neutral());
            if (in_array($sourceType, $genericTypes, true)) {
                return $this->postExpensePayment($request, $userId);
            }

            throw new \DomainException("Unsupported payment source type: {$sourceType}");
        });
    }

    /**
     * Post an expense payment using stored double-entry data:
     *   Dr Expense Account / Cr Payment Account
     *
     * Uses debit/credit accounts and amounts pre-stored on the request.
     */
    private function postExpensePayment(
        BankingPaymentRequest $request,
        int $userId
    ): Transaction {
        // Use stored double-entry data
        if (!$request->debit_account_id || !$request->credit_account_id) {
            throw new \DomainException('Double-entry accounts not configured for this expense request.');
        }

        // Validate accounts exist and are active
        $debitAccount = Account::findOrFail($request->debit_account_id);
        $creditAccount = Account::findOrFail($request->credit_account_id);

        if (!$debitAccount->is_active || !$creditAccount->is_active) {
            throw new \DomainException('One or more double-entry accounts are inactive.');
        }

        // Create balanced double-entry using stored amounts
        $transaction = $this->ledger->post(
            [
                'datetime' => now()->format('Y-m-d H:i:s'),
                'type' => $request->source_type,
                'reference_type' => $request->sourceable_type,
                'reference_id' => $request->sourceable_id,
                'reference_no' => $request->reference_no,
                'voucher_no' => $request->voucher_no,
                'name' => $request->name,
                'phone' => $request->phone,
                'method' => $request->method ?? 'bank',
                'notes' => $request->notes ?? $request->description,
                'created_by' => $userId,
                'external_data' => $request->external_data,
            ],
            [
                [
                    'account_id' => (int) $debitAccount->id,
                    'debit' => (float) $request->debit_amount,
                    'credit' => 0,
                    'notes' => $debitAccount->name,
                ],
                [
                    'account_id' => (int) $creditAccount->id,
                    'debit' => 0,
                    'credit' => (float) $request->credit_amount,
                    'notes' => $creditAccount->name,
                ],
            ],
        );

        // Update banking request with transaction and completion info
        $request->update([
            'transaction_id' => $transaction->id,
            'status' => 'completed',
            'completed_by' => $userId,
            'completed_at' => now(),
        ]);

        return $transaction;
    }

    /**
     * Post an office expense payment using stored double-entry data:
     *   Dr Office Expense Account / Cr Payment Account
     *
     * Office expenses normally have no associated sourceable model (the Office
     * Expense form never sets one), so the reference is null. A Journal Posting
     * entry may link a project — that link is kept.
     * Uses debit/credit accounts and amounts pre-stored on the request.
     */
    private function postOfficeExpensePayment(
        BankingPaymentRequest $request,
        int $userId
    ): Transaction {
        if (!$request->debit_account_id || !$request->credit_account_id) {
            throw new \DomainException('Double-entry accounts not configured for this office expense request.');
        }

        $debitAccount = Account::findOrFail($request->debit_account_id);
        $creditAccount = Account::findOrFail($request->credit_account_id);

        if (!$debitAccount->is_active || !$creditAccount->is_active) {
            throw new \DomainException('One or more double-entry accounts are inactive.');
        }

        $transaction = $this->ledger->post(
            [
                'datetime' => now()->format('Y-m-d H:i:s'),
                'type' => $request->source_type,
                'reference_type' => $request->sourceable_type ?: null,
                'reference_id' => $request->sourceable_type ? $request->sourceable_id : null,
                'reference_no' => $request->reference_no,
                'voucher_no' => $request->voucher_no,
                'name' => $request->name,
                'phone' => $request->phone,
                'method' => $request->method ?? 'cash',
                'notes' => $request->notes ?? $request->description,
                'created_by' => $userId,
                'external_data' => $request->external_data,
            ],
            [
                [
                    'account_id' => (int) $debitAccount->id,
                    'debit' => (float) $request->debit_amount,
                    'credit' => 0,
                    'notes' => $debitAccount->name,
                ],
                [
                    'account_id' => (int) $creditAccount->id,
                    'debit' => 0,
                    'credit' => (float) $request->credit_amount,
                    'notes' => $creditAccount->name,
                ],
            ],
        );

        $request->update([
            'transaction_id' => $transaction->id,
            'status' => 'completed',
            'completed_by' => $userId,
            'completed_at' => now(),
        ]);

        return $transaction;
    }

    /**
     * Post a payroll payment using stored double-entry data:
     *   Dr Salary Payable / Cr Payment Account
     *
     * Uses debit/credit accounts and amounts pre-stored on the request.
     */
    private function postPayrollPayment(
        BankingPaymentRequest $request,
        int $userId
    ): Transaction {
        // Check if this is an advance recovery (sourceable is Employee with advance_id in external_data)
        $externalData = $request->external_data ?? [];
        $advanceId = (int) ($externalData['advance_id'] ?? 0);

        if ($request->sourceable_type === Employee::class && $advanceId > 0) {
            return $this->postPayrollAdvanceAdjustment($request, $userId);
        }

        // Regular payroll payment must be linked to a PayrollPayment
        if (
            $request->sourceable_type !== PayrollPayment::class
            || ! $request->sourceable_id
        ) {
            throw new \DomainException('Payroll request must be linked to a PayrollPayment or Employee (for advance recovery).');
        }

        // Use stored double-entry data
        if (!$request->debit_account_id || !$request->credit_account_id) {
            throw new \DomainException('Double-entry accounts not configured for this payroll request.');
        }

        // Validate accounts exist and are active
        $debitAccount = Account::findOrFail($request->debit_account_id);
        $creditAccount = Account::findOrFail($request->credit_account_id);

        if (!$debitAccount->is_active || !$creditAccount->is_active) {
            throw new \DomainException('One or more double-entry accounts are inactive.');
        }

        $payment = PayrollPayment::query()
            ->with(['payroll.employee:id,name'])
            ->findOrFail($request->sourceable_id);

        // Create balanced double-entry using stored amounts
        $transaction = $this->ledger->post(
            [
                'datetime' => now()->format('Y-m-d H:i:s'),
                'type' => TransactionType::PURCHASE->value,
                'reference_type' => $request->sourceable_type,
                'reference_id' => $request->sourceable_id,
                'reference_no' => $request->reference_no,
                'voucher_no' => $request->voucher_no,
                'name' => $request->name ?? $payment->payroll?->employee?->name,
                'phone' => $request->phone,
                'method' => $request->method ?? $payment->payment_method ?? 'bank',
                'notes' => $request->notes ?? $request->description,
                'created_by' => $userId,
            ],
            [
                [
                    'account_id' => (int) $debitAccount->id,
                    'debit' => (float) $request->debit_amount,
                    'credit' => 0,
                    'notes' => $debitAccount->name,
                ],
                [
                    'account_id' => (int) $creditAccount->id,
                    'debit' => 0,
                    'credit' => (float) $request->credit_amount,
                    'notes' => $creditAccount->name,
                ],
            ],
        );

        // Link transaction to payment record
        $payment->transaction_id = $transaction->id;
        $payment->save();

        // Update banking request with transaction and completion info
        $request->update([
            'transaction_id' => $transaction->id,
            'status' => 'completed',
            'completed_by' => $userId,
            'completed_at' => now(),
        ]);

        // Recalculate payroll payment status
        app(\App\Services\Hrm\PayrollService::class)->recalculatePayrollPaymentStatus($payment->payroll_id);

        return $transaction;
    }

    /**
     * Post a payroll advance adjustment using stored double-entry data:
     *   Dr Salary Payable / Cr Employee Advance
     *
     * Records the advance recovery and updates advance status.
     */
    private function postPayrollAdvanceAdjustment(
        BankingPaymentRequest $request,
        int $userId
    ): Transaction {
        // Advance adjustment must have PayrollPayment and advance details in external_data
        $externalData = $request->external_data ?? [];
        $paymentId = (int) ($externalData['payroll_payment_id'] ?? 0);
        $advanceId = (int) ($externalData['advance_id'] ?? 0);

        if ($paymentId <= 0 || $advanceId <= 0) {
            throw new \DomainException('Advance adjustment requires payroll_payment_id and advance_id in external_data.');
        }

        // Use stored double-entry data
        if (!$request->debit_account_id || !$request->credit_account_id) {
            throw new \DomainException('Double-entry accounts not configured for this advance adjustment.');
        }

        // Validate accounts exist and are active
        $debitAccount = Account::findOrFail($request->debit_account_id);
        $creditAccount = Account::findOrFail($request->credit_account_id);

        if (!$debitAccount->is_active || !$creditAccount->is_active) {
            throw new \DomainException('One or more double-entry accounts are inactive.');
        }

        $payment = PayrollPayment::query()
            ->with(['payroll.employee:id,name'])
            ->findOrFail($paymentId);

        $advance = EmployeeAdvance::query()->lockForUpdate()->findOrFail($advanceId);

        if ((float) $request->debit_amount > (float) $advance->remaining_amount + 0.001) {
            throw new \DomainException('Recovery amount exceeds the remaining balance of this advance.');
        }

        // Create balanced double-entry using stored amounts
        $transaction = $this->ledger->post(
            [
                'datetime' => now()->format('Y-m-d H:i:s'),
                'type' => TransactionType::PURCHASE->value,
                'reference_type' => $request->sourceable_type,
                'reference_id' => $request->sourceable_id,
                'reference_no' => $request->reference_no,
                'voucher_no' => $request->voucher_no,
                'name' => $request->name ?? $payment->payroll?->employee?->name,
                'phone' => $request->phone,
                'method' => 'adjustment',
                'notes' => $request->notes ?? $request->description,
                'created_by' => $userId,
            ],
            [
                [
                    'account_id' => (int) $debitAccount->id,
                    'debit' => (float) $request->debit_amount,
                    'credit' => 0,
                    'notes' => $debitAccount->name,
                ],
                [
                    'account_id' => (int) $creditAccount->id,
                    'debit' => 0,
                    'credit' => (float) $request->credit_amount,
                    'notes' => $creditAccount->name,
                ],
            ],
        );

        // Link transaction to payment record
        $payment->transaction_id = $transaction->id;
        $payment->save();

        // Update banking request with transaction and completion info
        $request->update([
            'transaction_id' => $transaction->id,
            'status' => 'completed',
            'completed_by' => $userId,
            'completed_at' => now(),
        ]);

        // Record the advance adjustment and update advance status
        EmployeeAdvanceAdjustment::query()->create([
            'employee_advance_id' => $advance->id,
            'payroll_id' => $payment->payroll_id,
            'amount' => (float) $request->debit_amount,
            'adjustment_date' => now()->toDateString(),
        ]);

        $advance->adjusted_amount = round((float) $advance->adjusted_amount + (float) $request->debit_amount, 2);
        $advance->recalculateStatus();
        $advance->save();

        // Recalculate payroll payment status
        app(\App\Services\Hrm\PayrollService::class)->recalculatePayrollPaymentStatus($payment->payroll_id);

        return $transaction;
    }

    /**
     * Post an employee advance disbursement using stored double-entry data:
     *   Dr Employee Advance / Cr Payment Account
     *
     * Uses debit/credit accounts and amounts pre-stored on the request.
     */
    private function postEmployeeAdvancePayment(
        BankingPaymentRequest $request,
        int $userId
    ): Transaction {
        // Must have pre-stored double-entry accounts
        if (!$request->debit_account_id || !$request->credit_account_id) {
            throw new \DomainException('Double-entry accounts not configured for this advance request.');
        }

        $debitAccount = Account::findOrFail($request->debit_account_id);
        $creditAccount = Account::findOrFail($request->credit_account_id);

        if (!$debitAccount->is_active || !$creditAccount->is_active) {
            throw new \DomainException('One or more double-entry accounts are inactive.');
        }

        // Get the EmployeeAdvance record from external_data
        $advanceId = (int) ($request->external_data['employee_advance_id'] ?? 0);
        if ($advanceId <= 0) {
            throw new \DomainException('Employee advance ID missing from request external data.');
        }
        $advance = \App\Models\EmployeeAdvance::query()->lockForUpdate()->findOrFail($advanceId);

        // Post balanced double-entry via LedgerService
        $transaction = $this->ledger->post(
            [
                'datetime' => now()->format('Y-m-d H:i:s'),
                'type' => TransactionType::ADVANCE_PAYMENT->value,
                'reference_type' => $request->sourceable_type,
                'reference_id' => $request->sourceable_id,
                'reference_no' => $request->reference_no,
                'voucher_no' => $request->voucher_no,
                'name' => $request->name,
                'phone' => $request->phone,
                'method' => $request->method ?? 'cash',
                'notes' => $request->notes ?? $request->description,
                'created_by' => $userId,
            ],
            [
                [
                    'account_id' => (int) $debitAccount->id,
                    'debit' => (float) $request->debit_amount,
                    'credit' => 0,
                    'notes' => $debitAccount->name,
                ],
                [
                    'account_id' => (int) $creditAccount->id,
                    'debit' => 0,
                    'credit' => (float) $request->credit_amount,
                    'notes' => $creditAccount->name,
                ],
            ],
        );

        // Link transaction to the advance record
        $advance->transaction_id = $transaction->id;
        $advance->save();

        // Complete the banking request
        $request->update([
            'transaction_id' => $transaction->id,
            'status' => 'completed',
            'completed_by' => $userId,
            'completed_at' => now(),
        ]);

        return $transaction;
    }

    /**
     * Post a supplier invoice payment using stored double-entry data:
     *   Dr Accounts Payable / Cr Payment Account
     *
     * Uses debit/credit accounts and amounts pre-stored on the request.
     */
    private function postSupplierPayment(
        BankingPaymentRequest $request,
        int $userId
    ): Transaction {
        if (
            $request->sourceable_type !== PurchaseInvoice::class
            || ! $request->sourceable_id
        ) {
            throw new \DomainException('Supplier payment must be linked to a PurchaseInvoice.');
        }

        // Use stored double-entry data
        if (!$request->debit_account_id || !$request->credit_account_id) {
            throw new \DomainException('Double-entry accounts not configured for this supplier payment request.');
        }

        // Validate accounts exist and are active
        $debitAccount = Account::findOrFail($request->debit_account_id);
        $creditAccount = Account::findOrFail($request->credit_account_id);

        if (!$debitAccount->is_active || !$creditAccount->is_active) {
            throw new \DomainException('One or more double-entry accounts are inactive.');
        }

        $invoice = PurchaseInvoice::query()
            ->with(['supplier:id,name'])
            ->lockForUpdate()
            ->findOrFail($request->sourceable_id);

        if (! $invoice->status->isPosted()) {
            throw new \DomainException('Invoice is not in a posted state.');
        }

        // Another payment may have been completed since this one was requested. Work out
        // the due from the ledger, because a stored due can be out of date.
        $invoiceService = app(\App\Services\Inventory\PurchaseInvoiceService::class);
        $invoiceService->syncPaymentStatus($invoice);
        $invoice->refresh();

        if ((float) $request->amount > (float) $invoice->due_amount + 0.001) {
            throw new \DomainException(
                'Payment amount exceeds the invoice due amount (৳ '.number_format((float) $invoice->due_amount, 2).').'
            );
        }

        // Create balanced double-entry using stored amounts
        $transaction = $this->ledger->post(
            [
                'datetime' => now()->format('Y-m-d H:i:s'),
                'type' => TransactionType::SUPPLIER_PAYMENT->value,
                'reference_type' => 'purchase_invoice',
                'reference_id' => $request->sourceable_id,
                'reference_no' => $request->reference_no ?? $invoice->invoice_no,
                'voucher_no' => $request->voucher_no,
                'name' => $request->name ?? $invoice->supplier?->name,
                'phone' => $request->phone,
                'method' => $request->method ?? 'bank',
                'notes' => $request->notes ?? $request->description,
                'created_by' => $userId,
            ],
            [
                [
                    'account_id' => (int) $debitAccount->id,
                    'debit' => (float) $request->debit_amount,
                    'credit' => 0,
                    'notes' => $debitAccount->name,
                ],
                [
                    'account_id' => (int) $creditAccount->id,
                    'debit' => 0,
                    'credit' => (float) $request->credit_amount,
                    'notes' => $creditAccount->name,
                ],
            ],
        );

        // Update banking request with transaction and completion info
        $request->update([
            'transaction_id' => $transaction->id,
            'status' => 'completed',
            'completed_by' => $userId,
            'completed_at' => now(),
        ]);

        // Recalculate the invoice's paid/due/status from its payment ledger lines.
        $invoiceService->syncPaymentStatus($invoice);

        return $transaction;
    }

    /**
     * Post an advance fund (purchase order) using stored double-entry data:
     *   Dr Supplier Advance (asset) / Cr Payment Account
     *
     * Uses debit/credit accounts and amounts pre-stored on the request.
     */
    private function postAdvanceFund(
        BankingPaymentRequest $request,
        int $userId
    ): Transaction {
        // The advance request is sourced to the Supplier; the specific
        // PurchaseFund it settles is carried in external_data['purchase_fund_id'].
        $fundId = (int) ($request->external_data['purchase_fund_id'] ?? 0);
        if ($request->sourceable_type !== Supplier::class || $fundId <= 0) {
            throw new \DomainException('Advance fund must be linked to a Supplier and a PurchaseFund.');
        }

        // Use stored double-entry data
        if (!$request->debit_account_id || !$request->credit_account_id) {
            throw new \DomainException('Double-entry accounts not configured for this advance fund request.');
        }

        // Validate accounts exist and are active
        $debitAccount = Account::findOrFail($request->debit_account_id);
        $creditAccount = Account::findOrFail($request->credit_account_id);

        if (!$debitAccount->is_active || !$creditAccount->is_active) {
            throw new \DomainException('One or more double-entry accounts are inactive.');
        }

        $fund = PurchaseFund::query()
            ->with(['receiver', 'purchaseOrder:id,po_no'])
            ->findOrFail($fundId);

        // Create balanced double-entry using stored amounts
        $transaction = $this->ledger->post(
            [
                'datetime' => now()->format('Y-m-d H:i:s'),
                'type' => TransactionType::ADVANCE->value,
                // Reference the request's sourceable (the Supplier the advance
                // belongs to); the specific fund is on external_data.
                'reference_type' => $request->sourceable_type,
                'reference_id' => (int) $request->sourceable_id,
                'reference_no' => $request->reference_no ?? $fund->reference_no,
                'voucher_no' => $request->voucher_no,
                'name' => $request->name ?? $fund->receiver?->name,
                'phone' => $request->phone ?? $fund->receiver?->phone,
                'method' => $request->method ?? $fund->method ?? 'cash',
                'notes' => $request->notes ?? $request->description,
                'created_by' => $userId,
            ],
            [
                [
                    'account_id' => (int) $debitAccount->id,
                    'debit' => (float) $request->debit_amount,
                    'credit' => 0,
                    'notes' => $debitAccount->name,
                ],
                [
                    'account_id' => (int) $creditAccount->id,
                    'debit' => 0,
                    'credit' => (float) $request->credit_amount,
                    'notes' => $creditAccount->name,
                ],
            ],
        );

        // Update banking request with transaction and completion info
        $request->update([
            'transaction_id' => $transaction->id,
            'status' => 'completed',
            'completed_by' => $userId,
            'completed_at' => now(),
        ]);

        // Finalise the linked PurchaseFund too, so its status reflects completion.
        $fund->update([
            'transaction_id' => $transaction->id,
            'status'         => 'completed',
        ]);

        return $transaction;
    }

    /**
     * Post an income or opening balance deposit using stored double-entry data.
     *   Dr Payment Account / Cr Income/Opening Balance Account
     *
     * Uses debit/credit accounts and amounts pre-stored on the request.
     */
    private function postIncome(
        BankingPaymentRequest $request,
        int $userId
    ): Transaction {
        // Use stored double-entry data
        if (!$request->debit_account_id || !$request->credit_account_id) {
            throw new \DomainException('Double-entry accounts not configured for this payment request.');
        }

        // Validate accounts exist and are active
        $debitAccount = Account::findOrFail($request->debit_account_id);
        $creditAccount = Account::findOrFail($request->credit_account_id);

        if (!$debitAccount->is_active || !$creditAccount->is_active) {
            throw new \DomainException('One or more double-entry accounts are inactive.');
        }

        // Create balanced double-entry using stored amounts
        $transaction = $this->ledger->post(
            [
                'datetime' => now()->format('Y-m-d H:i:s'),
                'type' => TransactionType::INCOME->value,
                'reference_type' => 'banking_payment_request',
                'reference_id' => $request->id,
                'reference_no' => $request->reference_no,
                'voucher_no' => $request->voucher_no,
                'name' => $request->name,
                'phone' => $request->phone,
                'method' => $request->method ?? 'bank',
                'notes' => $request->notes ?? $request->description,
                'created_by' => $userId,
            ],
            [
                [
                    'account_id' => (int) $debitAccount->id,
                    'debit' => (float) $request->debit_amount,
                    'credit' => 0,
                    'notes' => $debitAccount->name,
                ],
                [
                    'account_id' => (int) $creditAccount->id,
                    'debit' => 0,
                    'credit' => (float) $request->credit_amount,
                    'notes' => $creditAccount->name,
                ],
            ],
        );

        // Update banking request with transaction and completion info
        $request->update([
            'transaction_id' => $transaction->id,
            'status' => 'completed',
            'completed_by' => $userId,
            'completed_at' => now(),
        ]);

        return $transaction;
    }

    /**
     * Validate that the banking request is in a valid state for completion.
     *
     * @throws \DomainException
     */
    private function validatePaymentRequest(BankingPaymentRequest $request): void
    {
        if ($request->status !== 'approved') {
            throw new \DomainException(
                "Payment request must be 'approved' to complete. Current status: {$request->status}"
            );
        }

        if ($request->transaction_id) {
            throw new \DomainException(
                'This payment request has already been completed (transaction_id set).'
            );
        }

        if ((float) $request->amount <= 0) {
            throw new \DomainException('Payment amount must be greater than zero.');
        }

        // Sources that use PostingEngine (not pre-stored debit/credit accounts)
        $usesPostingEngine = in_array($request->source_type, [
            // Payroll now uses pre-stored debit/credit (not PostingEngine)
            // Add other PostingEngine-based sources as needed
        ], true);

        if ($usesPostingEngine) {
            // PostingEngine sources must NOT have pre-stored debit/credit accounts or amounts
            if ($request->debit_account_id || $request->credit_account_id ||
                $request->debit_amount || $request->credit_amount) {
                throw new \DomainException(
                    'PostingEngine sources must not have pre-stored debit/credit accounts. ' .
                    'Accounts will be resolved dynamically.'
                );
            }
        } else {
            // Pre-stored sources REQUIRE debit/credit accounts and amounts
            if (!$request->debit_account_id || !$request->credit_account_id) {
                throw new \DomainException(
                    'Double-entry accounts not configured. Ensure debit_account_id and credit_account_id are set.'
                );
            }

            // Validate amounts are set and match
            if ($request->debit_amount === null || $request->credit_amount === null) {
                throw new \DomainException(
                    'Debit and credit amounts are required for pre-stored account sources.'
                );
            }

            if ((float) $request->debit_amount !== (float) $request->credit_amount) {
                throw new \DomainException(
                    'Debit amount must equal credit amount. ' .
                    'Debit: ' . $request->debit_amount . ', Credit: ' . $request->credit_amount
                );
            }

            if ((float) $request->amount !== (float) $request->debit_amount) {
                throw new \DomainException(
                    'Request amount must match debit/credit amount. ' .
                    'Request: ' . $request->amount . ', Debit/Credit: ' . $request->debit_amount
                );
            }

            // Validate both accounts exist and are active
            $debitAccount = Account::query()->find($request->debit_account_id);
            $creditAccount = Account::query()->find($request->credit_account_id);

            if (!$debitAccount) {
                throw new \DomainException(
                    'Debit account not found (ID: ' . $request->debit_account_id . ').'
                );
            }

            if (!$creditAccount) {
                throw new \DomainException(
                    'Credit account not found (ID: ' . $request->credit_account_id . ').'
                );
            }

            if (!$debitAccount->is_active) {
                throw new \DomainException('Debit account is inactive.');
            }

            if (!$creditAccount->is_active) {
                throw new \DomainException('Credit account is inactive.');
            }
        }
    }
}
