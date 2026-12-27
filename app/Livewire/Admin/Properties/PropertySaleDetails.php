<?php

namespace App\Livewire\Admin\Properties;

use App\Models\Account;
use App\Models\Customer;
use App\Models\PaymentSchedule;
use App\Models\PropertySale;
use App\Models\PropertyUnit;
use App\Livewire\Traits\WithMediaPicker;
use App\Services\Property\PaymentAllocationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;

class PropertySaleDetails extends Component
{
    use WithMediaPicker;
    public PropertySale $sale;

    // ── Sale edit drawer ─────────────────────────────────────────────────────
    public bool $drawerOpen = false;

    // ── Sale edit drawer fields ──────────────────────────────────────────────
    public $dPropertyUnitId      = '';
    public $dCustomerId          = '';
    public $dSaleDate            = '';
    public $dContractDate        = '';
    public $dSaleAmount          = '0';
    public $dDiscountAmount      = '0';
    public $dTaxAmount           = '0';
    public $dNetAmount           = '0';
    public $dPaymentTerms        = '';
    public $dPaymentStatus       = 'pending';
    public $dStatus              = 'active';
    public $dSalesRepresentative = '';
    public $dNotes               = '';

    // ── Payment Schedule card tabs ───────────────────────────────────────────────
    public string $scheduleTab = 'schedule'; // 'schedule' | 'all_payments'

    // ── Schedule drawer ──────────────────────────────────────────────────────
    public bool $scheduleDrawerOpen = false;
    public ?int $editingScheduleId  = null;
    public $sPaymentCategory = 'installment';
    public $sSequenceNo      = '';
    public $sDueDate         = '';
    public $sAmount          = '0';
    public $sPaidAmount      = '0';
    public $sStatus          = 'pending';
    public $sRemarks         = '';

    // ── Pay Now modal ────────────────────────────────────────────────────────
    public bool    $payNowModalOpen      = false;
    public bool    $receiptModalOpen     = false;
    public bool    $attachModalOpen      = false;
    public ?int    $payNowScheduleId     = null;
    public string  $payNowAccountType    = '';
    public string  $payNowAccountId      = '';
    public array   $payNowAccounts       = [];
    public string  $payNowPaymentMethod  = 'cash';
    public string  $payNowPayerName      = '';
    public string  $payNowReferenceNo    = '';
    public string  $payNowPhone          = '';
    public string  $payNowAmount         = '0';
    public string  $payNowDate           = '';
    public string  $payNowNotes          = '';
    public array   $payNowAttachmentIds  = [];
    public array   $payTransactions      = [];
    public array   $receiptTx            = [];
    public array   $attachList           = [];

    // ── Bulk Pay (sequential allocation across dues) modal ──────────────────────
    public bool    $bulkPayModalOpen      = false;
    public string  $bulkPayAccountType    = '';
    public string  $bulkPayAccountId      = '';
    public array   $bulkPayAccounts       = [];
    public string  $bulkPayPaymentMethod  = 'cash';
    public string  $bulkPayPayerName      = '';
    public string  $bulkPayReferenceNo    = '';
    public string  $bulkPayPhone          = '';
    public string  $bulkPayAmount         = '0';
    public string  $bulkPayDate           = '';
    public string  $bulkPayNotes          = '';
    public array   $bulkPayAttachmentIds  = [];
    public array   $bulkPayAllocation     = [];

    // ── Lifecycle ─────────────────────────────────────────────────────────────
    public function mount(PropertySale $sale): void
    {
        abort_unless(Auth::user()?->can('property_sale.view'), 403);
        $this->sale = $sale->load([
            'propertyUnit.property', 'saleUnits.propertyUnit.property', 'customer', 'createdByUser', 'updatedByUser',
            'paymentSchedules',
        ]);

        $this->dPropertyUnitId      = (string) $this->sale->property_unit_id;
        $this->dCustomerId          = (string) $this->sale->customer_id;
        $this->dSaleDate            = $this->sale->sale_date?->format('Y-m-d') ?? '';
        $this->dContractDate        = $this->sale->contract_date?->format('Y-m-d') ?? '';
        $this->dSaleAmount          = (string) $this->sale->sale_amount;
        $this->dDiscountAmount      = (string) $this->sale->discount_amount;
        $this->dTaxAmount           = (string) $this->sale->tax_amount;
        $this->dNetAmount           = (string) $this->sale->net_amount;
        $this->dPaymentTerms        = (string) ($this->sale->payment_terms ?? '');
        $this->dPaymentStatus       = $this->sale->payment_status;
        $this->dStatus              = $this->sale->status;
        $this->dSalesRepresentative = $this->sale->sales_representative ?? '';
        $this->dNotes               = $this->sale->notes ?? '';
    }

    // ── Financial auto-calculation ───────────────────────────────────────────
    public function updatedDSaleAmount(): void    { $this->recalcNet(); }
    public function updatedDDiscountAmount(): void { $this->recalcNet(); }
    public function updatedDTaxAmount(): void      { $this->recalcNet(); }

    public function recalcNet(): void
    {
        $this->dNetAmount = (string) round(
            (float) $this->dSaleAmount - (float) $this->dDiscountAmount + (float) $this->dTaxAmount,
            2
        );
    }

    // ── Edit drawer ───────────────────────────────────────────────────────────
    public function openDrawer(): void
    {
        abort_unless(Auth::user()?->can('property_sale.edit'), 403);
        $this->drawerOpen = true;
    }

    public function closeDrawer(): void
    {
        $this->drawerOpen = false;
        $this->resetValidation();
    }

    public function savePropertySale(): void
    {
        abort_unless(Auth::user()?->can('property_sale.edit'), 403);

        // A handed-over sale is locked — only a superadmin may still edit it.
        if ($this->sale->isHandedOver() && ! Auth::user()?->hasRole('superadmin')) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'This sale has been handed over and can no longer be edited.']);
            return;
        }

        $validator = Validator::make([
            'dPropertyUnitId' => $this->dPropertyUnitId,
            'dCustomerId'     => $this->dCustomerId,
            'dSaleAmount'     => $this->dSaleAmount,
            'dPaymentStatus'  => $this->dPaymentStatus,
            'dStatus'         => $this->dStatus,
        ], [
            'dPropertyUnitId' => 'required|exists:property_units,id',
            'dCustomerId'     => 'required|exists:customers,id',
            'dSaleAmount'     => 'required|numeric|min:0',
            'dPaymentStatus'  => 'required|in:pending,partial,paid,cancelled',
            'dStatus'         => 'required|in:active,completed,cancelled,on_hold',
        ], [
            'dPropertyUnitId.required' => 'Please select a property unit.',
            'dPropertyUnitId.exists'   => 'Selected property unit does not exist.',
            'dCustomerId.required'     => 'Please select a customer.',
            'dCustomerId.exists'       => 'Selected customer does not exist.',
            'dSaleAmount.required'     => 'Sale amount is required.',
            'dSaleAmount.numeric'      => 'Sale amount must be a number.',
            'dPaymentStatus.required'  => 'Payment status is required.',
            'dStatus.required'         => 'Status is required.',
        ]);

        if ($validator->fails()) {
            $this->setErrorBag($validator->errors());
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Please fix the validation errors.']);
            return;
        }

        $this->recalcNet();

        $this->sale->update([
            'property_unit_id'     => $this->dPropertyUnitId,
            'customer_id'          => $this->dCustomerId,
            'sale_date'            => $this->dSaleDate ?: null,
            'contract_date'        => $this->dContractDate ?: null,
            'sale_amount'          => (float) $this->dSaleAmount,
            'discount_amount'      => (float) $this->dDiscountAmount,
            'tax_amount'           => (float) $this->dTaxAmount,
            'net_amount'           => (float) $this->dNetAmount,
            'payment_terms'        => $this->dPaymentTerms !== '' ? (int) $this->dPaymentTerms : null,
            'payment_status'       => $this->dPaymentStatus,
            'status'               => $this->dStatus,
            'sales_representative' => $this->dSalesRepresentative ?: null,
            'notes'                => $this->dNotes ?: null,
            'updated_by'           => Auth::id(),
        ]);

        $this->sale = $this->sale->fresh([
            'propertyUnit.property', 'saleUnits.propertyUnit.property', 'customer', 'createdByUser', 'updatedByUser',
            'paymentSchedules',
        ]);
        $this->closeDrawer();
        $this->dispatch('toast', ['type' => 'success', 'message' => 'Sale updated successfully.']);
    }

    // ── Payment Schedule card tabs ───────────────────────────────────────────────
    public function switchScheduleTab(string $tab): void
    {
        $this->scheduleTab = in_array($tab, ['schedule', 'all_payments'], true) ? $tab : 'schedule';
    }

    /**
     * Every payment ever recorded against this sale's schedules, one row per
     * payment event: a single-schedule payment shows its one schedule, and a
     * bulk payment that was split across multiple schedules is still grouped
     * into a single row listing every schedule it covered.
     *
     * New bulk payments carry an explicit external_data['bulk_payment_batch_id']
     * (set in submitBulkPayment()). Legacy split payments made before that
     * existed are reconstructed by grouping same-sale transactions that share
     * the exact same `datetime` value across more than one distinct schedule —
     * a single bulk submission always applies one datetime to every schedule it
     * splits into, so an exact match is a safe signal (unlike a fuzzy time
     * window, which could merge unrelated payments entered moments apart).
     *
     * @return array<int, array{key:string, datetime:?string, total:float, name:?string, method:?string, reference_no:?string, schedules:array<int, array{schedule_id:int, label:string, allocated:float}>}>
     */
    protected function loadAllPayments(): array
    {
        $scheduleIds = $this->sale->paymentSchedules->pluck('id');

        if ($scheduleIds->isEmpty()) {
            return [];
        }

        $schedulesById = $this->sale->paymentSchedules->keyBy('id');

        $transactions = \App\Models\Transaction::where('reference_type', PaymentSchedule::class)
            ->whereIn('reference_id', $scheduleIds)
            ->whereNull('adjusted_at')
            ->where(function ($q) {
                $q->whereNull('relation_type')
                    ->orWhere('relation_type', '!=', \App\Enums\Accounts\TransactionRelationType::REVERSE->value);
            })
            ->with('lines')
            ->orderBy('datetime')
            ->get();

        $groups = $transactions->groupBy(function ($tx) {
            // Two separate payments happening to land on the same schedule at
            // the same recorded datetime (e.g. cash + a bank top-up moments
            // later) must not collapse into one row — key by transaction id too
            // unless an explicit batch id says otherwise.
            return $tx->external_data['bulk_payment_batch_id']
                ?? 'tx:' . $tx->id;
        });

        // Legacy multi-schedule payments (no batch id) still need grouping by
        // matching datetime — do a second pass merging same-datetime, distinct
        // per-transaction groups that span more than one schedule.
        $byDatetime = [];
        $singles    = [];

        foreach ($groups as $key => $txs) {
            if (str_starts_with($key, 'tx:')) {
                $singles[] = $txs->first();
            } else {
                $byDatetime[$key] = $txs; // already an explicit batch
            }
        }

        $datetimeGroups = collect($singles)->groupBy(fn ($tx) => optional($tx->datetime)->toDateTimeString());

        foreach ($datetimeGroups as $datetime => $txs) {
            if ($txs->pluck('reference_id')->unique()->count() < 2) {
                // Not a split payment — each stays its own row.
                foreach ($txs as $tx) {
                    $byDatetime['tx:' . $tx->id] = collect([$tx]);
                }
                continue;
            }

            $byDatetime['datetime:' . $datetime] = $txs;
        }

        $batches = [];

        foreach ($byDatetime as $key => $txs) {
            $first = $txs->first();

            $batches[] = [
                'key'          => $key,
                'datetime'     => optional($first->datetime)->toDateTimeString(),
                'total'        => (float) $txs->sum(fn ($tx) => $tx->lines->sum('debit')),
                'name'         => $first->name,
                'method'       => $first->method?->label(),
                'reference_no' => $first->reference_no,
                'schedules'    => $txs->map(function ($tx) use ($schedulesById) {
                    $schedule = $schedulesById->get($tx->reference_id);

                    return [
                        'transaction_id' => $tx->id,
                        'schedule_id'    => $tx->reference_id,
                        'label'          => $schedule?->label() ?? '—',
                        'allocated'      => (float) $tx->lines->sum('debit'),
                    ];
                })->all(),
            ];
        }

        // Most recent payment first.
        usort($batches, fn ($a, $b) => strcmp($b['datetime'] ?? '', $a['datetime'] ?? ''));

        return $batches;
    }

    // ── Schedule drawer ──────────────────────────────────────────────────────
    public function openAddSchedule(): void
    {
        abort_unless(Auth::user()?->can('property_sale.edit'), 403);
        $this->editingScheduleId  = null;
        $this->sPaymentCategory   = 'installment';
        $this->sSequenceNo        = '';
        $this->sDueDate           = '';
        $this->sAmount            = '0';
        $this->sPaidAmount        = '0';
        $this->sStatus            = 'pending';
        $this->sRemarks           = '';
        $this->scheduleDrawerOpen = true;
    }

    public function openEditSchedule(int $id): void
    {
        abort_unless(Auth::user()?->can('property_sale.edit'), 403);
        $schedule = $this->sale->paymentSchedules()->findOrFail($id);
        $this->editingScheduleId  = $id;
        $this->sPaymentCategory   = $schedule->payment_category;
        $this->sSequenceNo        = (string) ($schedule->sequence_no ?? '');
        $this->sDueDate           = $schedule->due_date->format('Y-m-d');
        $this->sAmount            = (string) $schedule->amount;
        $this->sPaidAmount        = (string) $schedule->paid_amount;
        $this->sStatus            = $schedule->status;
        $this->sRemarks           = $schedule->remarks ?? '';
        $this->scheduleDrawerOpen = true;
    }

    public function closeScheduleDrawer(): void
    {
        $this->scheduleDrawerOpen = false;
        $this->editingScheduleId  = null;
        $this->resetValidation();
    }

    public function saveSchedule(): void
    {
        abort_unless(Auth::user()?->can('property_sale.edit'), 403);

        $validator = Validator::make([
            'sPaymentCategory' => $this->sPaymentCategory,
            'sDueDate'         => $this->sDueDate,
            'sAmount'          => $this->sAmount,
            'sPaidAmount'      => $this->sPaidAmount === '' ? 0 : $this->sPaidAmount,
        ], [
            'sPaymentCategory' => 'required|in:down_payment,installment,monthly_rent,security_deposit',
            'sDueDate'         => 'required|date',
            'sAmount'          => 'required|numeric|min:0',
            'sPaidAmount'      => 'numeric|min:0|lte:sAmount',
        ], [
            'sPaidAmount.lte'           => 'Paid amount cannot be more than the amount.',
            'sPaymentCategory.required' => 'Payment category is required.',
            'sDueDate.required'         => 'Due date is required.',
            'sAmount.required'          => 'Amount is required.',
            'sAmount.numeric'           => 'Amount must be a number.',
        ]);

        if ($validator->fails()) {
            $this->setErrorBag($validator->errors());
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Please fix the validation errors.']);
            return;
        }

        $paid       = (float) $this->sPaidAmount;
        $total      = (float) $this->sAmount;
        $due        = round($total - $paid, 2);
        $autoStatus = ($paid <= 0) ? 'pending' : (($due <= 0) ? 'paid' : 'partial');

        $data = [
            'property_sale_id'  => $this->sale->id,
            'payment_category'  => $this->sPaymentCategory,
            'sequence_no'       => $this->sSequenceNo !== '' ? (int) $this->sSequenceNo : null,
            'due_date'          => $this->sDueDate,
            'amount'            => $total,
            'paid_amount'       => $paid,
            'due_amount'        => $due,
            'status'            => $autoStatus,
            'is_auto_generated' => false,
            'remarks'           => $this->sRemarks ?: null,
        ];

        if ($this->editingScheduleId) {
            $this->sale->paymentSchedules()->findOrFail($this->editingScheduleId)->update($data);
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Schedule entry updated.']);
        } else {
            PaymentSchedule::create($data);
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Schedule entry added.']);
        }

        $this->syncPaymentStatusFromSchedules();

        $this->sale = $this->sale->fresh([
            'propertyUnit.property', 'saleUnits.propertyUnit.property', 'customer', 'createdByUser', 'updatedByUser',
            'paymentSchedules',
        ]);
        $this->closeScheduleDrawer();
    }

    /** Keep the sale's payment status in step after a schedule is added, edited or removed. */
    protected function syncPaymentStatusFromSchedules(): void
    {
        if ($this->sale->payment_status !== 'cancelled') {
            app(PaymentAllocationService::class)->syncSalePaymentStatus($this->sale);
        }
    }

    public function deleteSchedule(int $id): void
    {
        abort_unless(Auth::user()?->can('property_sale.edit'), 403);
        $schedule = $this->sale->paymentSchedules()->findOrFail($id);

        if ((float) $schedule->paid_amount > 0) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'This schedule has a payment and cannot be removed. Reverse the payment first.']);
            return;
        }

        $schedule->delete();
        $this->syncPaymentStatusFromSchedules();
        $this->sale = $this->sale->fresh([
            'propertyUnit.property', 'saleUnits.propertyUnit.property', 'customer', 'createdByUser', 'updatedByUser',
            'paymentSchedules',
        ]);
        $this->dispatch('toast', ['type' => 'success', 'message' => 'Schedule entry removed.']);
    }

    // ── Pay Now modal ────────────────────────────────────────────────────────
    public function OpenPayNowModal(int $id): void
    {
        abort_unless(Auth::user()?->can('property_sale.edit'), 403);
        $schedule = $this->sale->paymentSchedules()->findOrFail($id);
        $this->payNowScheduleId    = $id;
        $this->payNowAccountType   = '';
        $this->payNowAccountId     = '';
        $this->payNowPaymentMethod = 'cash';
        $this->payNowPayerName     = '';
        $this->payNowReferenceNo   = '';
        $this->payNowPhone         = '';
        $this->payNowAmount        = (string) $schedule->due_amount;
        $this->payNowDate          = now()->format('Y-m-d H:i');
        $this->payNowNotes         = '';
        $this->payNowAttachmentIds = [];
        $this->payNowModalOpen     = true;
        $this->payTransactions     = $this->loadPayTransactions($schedule);
    }

    public function submitPayment(): void
    {
        abort_unless(Auth::user()?->can('property_sale.edit'), 403);

        $validator = Validator::make([
            'payNowAccountType'   => $this->payNowAccountType,
            'payNowAccountId'     => $this->payNowAccountId,
            'payNowPaymentMethod' => $this->payNowPaymentMethod,
            'payNowDate'          => $this->payNowDate,
            'payNowAmount'        => $this->payNowAmount,
        ], [
            'payNowAccountType'   => 'required',
            'payNowAccountId'     => 'required|exists:accounts,id',
            'payNowPaymentMethod' => 'required',
            'payNowDate'          => 'required|date',
            'payNowAmount'        => 'required|numeric|min:0.01',
        ], [
            'payNowAccountType.required'   => 'Receive account type is required.',
            'payNowAccountId.required'     => 'Please select an account.',
            'payNowAccountId.exists'       => 'Selected account does not exist.',
            'payNowPaymentMethod.required' => 'Payment method is required.',
            'payNowDate.required'          => 'Payment date is required.',
            'payNowAmount.required'        => 'Amount is required.',
            'payNowAmount.min'             => 'Amount must be greater than zero.',
        ]);

        if ($validator->fails()) {
            $this->setErrorBag($validator->errors());
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Please fix the validation errors.']);
            return;
        }

        $amount = round((float) $this->payNowAmount, 2);

        // The lock makes a second click wait, and it then sees the reduced due amount.
        try {
            $schedule = \Illuminate\Support\Facades\DB::transaction(function () use ($amount): ?PaymentSchedule {
                $schedule = $this->sale->paymentSchedules()->lockForUpdate()->findOrFail($this->payNowScheduleId);

                if ($amount > (float) $schedule->due_amount) {
                    return null;
                }

                // Auto-post the balanced double-entry via the configured accounting event:
                //   rent  → Dr [user payment account] / Cr Rent Revenue
                //   sale  → Dr [user payment account] / Cr Customer Advance
                $eventKey = $this->sale->sale_type === 'rent'
                    ? 'property.rent_collection'
                    : 'property.down_payment';

                $transaction = app(\App\Services\Accounts\PostingEngine::class)->record(
                    $eventKey,
                    new \App\Accounting\PostingContext(
                        amount: $amount,
                        datetime: $this->payNowDate,
                        paymentAccountId: (int) $this->payNowAccountId,
                        referenceType: PaymentSchedule::class,
                        referenceId: (int) $schedule->id,
                        referenceNo: $this->payNowReferenceNo ?: null,
                        method: $this->payNowPaymentMethod,
                        name: $this->payNowPayerName ?: null,
                        phone: $this->payNowPhone ?: null,
                        notes: $this->payNowNotes ?: null,
                        actorId: Auth::id(),
                    ),
                );

                if (! empty($this->payNowAttachmentIds)) {
                    $transaction->update(['attachments' => $this->payNowAttachmentIds]);
                }

                $newPaid = round((float) $schedule->paid_amount + $amount, 2);
                $newDue  = round(max(0, (float) $schedule->amount - $newPaid), 2);
                $schedule->update([
                    'paid_amount' => $newPaid,
                    'due_amount'  => $newDue,
                    'status'      => $newPaid <= 0 ? 'pending' : ($newDue <= 0 ? 'paid' : 'partial'),
                ]);

                app(PaymentAllocationService::class)->syncSalePaymentStatus($this->sale);

                return $schedule;
            });
        } catch (\DomainException $e) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $e->getMessage()]);
            return;
        }

        if (! $schedule) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Amount is greater than due amount.']);
            return;
        }

        $this->payTransactions = $this->loadPayTransactions($schedule);

        $this->sale = $this->sale->fresh([
            'propertyUnit.property', 'saleUnits.propertyUnit.property', 'customer', 'createdByUser', 'updatedByUser',
            'paymentSchedules',
        ]);

        $this->payNowAmount        = (string) (float) $schedule->due_amount;
        $this->payNowNotes         = '';
        $this->payNowAttachmentIds = [];
        $this->resetValidation();

        $this->dispatch('toast', ['type' => 'success', 'message' => 'Payment recorded successfully.']);
    }

    // ── Bulk Pay (sequential allocation across dues) ─────────────────────────────

    /**
     * Unpaid/partial schedules for this sale, earliest due date first — the order
     * a lump-sum payment is sequentially applied against.
     */
    protected function unpaidSchedulesInOrder(): \Illuminate\Support\Collection
    {
        return $this->sale->paymentSchedules()
            ->where('due_amount', '>', 0)
            ->orderBy('due_date')
            ->get();
    }

    /**
     * Walk the unpaid schedules oldest-first and greedily fill each due amount
     * with what's left of the incoming lump sum, e.g. ৳1000 against a ৳200 due
     * then a ৳1200 due pays the ৳200 off first, then ৳800 toward the next.
     *
     * @return array<int, array{schedule_id:int, label:string, due_amount:float, allocated:float, remaining_due:float}>
     */
    protected function allocateBulkPayment(float $amount): array
    {
        $remaining  = round($amount, 2);
        $allocation = [];

        foreach ($this->unpaidSchedulesInOrder() as $schedule) {
            if ($remaining <= 0) {
                break;
            }

            $due       = (float) $schedule->due_amount;
            $applied   = round(min($due, $remaining), 2);
            $remaining = round($remaining - $applied, 2);

            $allocation[] = [
                'schedule_id'   => $schedule->id,
                'label'         => $schedule->label(),
                'due_amount'    => $due,
                'allocated'     => $applied,
                'remaining_due' => round($due - $applied, 2),
            ];
        }

        return $allocation;
    }

    public function openBulkPayModal(): void
    {
        abort_unless(Auth::user()?->can('property_sale.edit'), 403);
        $this->bulkPayAccountType   = '';
        $this->bulkPayAccountId     = '';
        $this->bulkPayAccounts      = [];
        $this->bulkPayPaymentMethod = 'cash';
        $this->bulkPayPayerName     = '';
        $this->bulkPayReferenceNo   = '';
        $this->bulkPayPhone         = '';
        $this->bulkPayAmount        = '0';
        $this->bulkPayDate          = now()->format('Y-m-d H:i');
        $this->bulkPayNotes         = '';
        $this->bulkPayAttachmentIds = [];
        $this->bulkPayAllocation    = [];
        $this->bulkPayModalOpen     = true;
    }

    public function updatedBulkPayAmount(): void
    {
        $this->resetValidation('bulkPayAmount');

        $amount = round((float) $this->bulkPayAmount, 2);
        $this->bulkPayAllocation = $amount > 0 ? $this->allocateBulkPayment($amount) : [];

        $totalDue = round((float) $this->unpaidSchedulesInOrder()->sum('due_amount'), 2);
        if ($amount > $totalDue) {
            $this->addError('bulkPayAmount', 'Amount cannot exceed the total outstanding due of ৳' . number_format($totalDue, 2) . '.');
        }
    }

    public function updatedBulkPayAccountType(): void
    {
        $this->bulkPayAccountId = '';
        $this->bulkPayAccounts  = $this->bulkPayAccountType
            ? Account::where('is_active', true)
                ->where('sub_type', $this->bulkPayAccountType)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->toArray()
            : [];
    }

    public function closeBulkPayModal(): void
    {
        $this->bulkPayModalOpen  = false;
        $this->bulkPayAllocation = [];
        $this->resetValidation();
    }

    public function submitBulkPayment(): void
    {
        abort_unless(Auth::user()?->can('property_sale.edit'), 403);

        $totalDue = round((float) $this->unpaidSchedulesInOrder()->sum('due_amount'), 2);

        $validator = Validator::make([
            'bulkPayAccountType'   => $this->bulkPayAccountType,
            'bulkPayAccountId'     => $this->bulkPayAccountId,
            'bulkPayPaymentMethod' => $this->bulkPayPaymentMethod,
            'bulkPayDate'          => $this->bulkPayDate,
            'bulkPayAmount'        => $this->bulkPayAmount,
        ], [
            'bulkPayAccountType'   => 'required',
            'bulkPayAccountId'     => 'required|exists:accounts,id',
            'bulkPayPaymentMethod' => 'required',
            'bulkPayDate'          => 'required|date',
            'bulkPayAmount'        => 'required|numeric|min:0.01|max:' . $totalDue,
        ], [
            'bulkPayAccountType.required'   => 'Receive account type is required.',
            'bulkPayAccountId.required'     => 'Please select an account.',
            'bulkPayAccountId.exists'       => 'Selected account does not exist.',
            'bulkPayPaymentMethod.required' => 'Payment method is required.',
            'bulkPayDate.required'          => 'Payment date is required.',
            'bulkPayAmount.required'        => 'Amount is required.',
            'bulkPayAmount.min'             => 'Amount must be greater than zero.',
            'bulkPayAmount.max'             => 'Amount cannot exceed the total outstanding due of ৳' . number_format($totalDue, 2) . '.',
        ]);

        if ($validator->fails()) {
            $this->setErrorBag($validator->errors());
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Please fix the validation errors.']);
            return;
        }

        $amount     = round((float) $this->bulkPayAmount, 2);
        $allocation = $this->allocateBulkPayment($amount);

        if (empty($allocation)) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'No outstanding dues to apply this payment to.']);
            return;
        }

        $eventKey = $this->sale->sale_type === 'rent'
            ? 'property.rent_collection'
            : 'property.down_payment';

        $postingEngine   = app(\App\Services\Accounts\PostingEngine::class);
        $transactionIds  = [];
        // Tag every transaction from this one submission with a shared batch id so
        // the UI can later reconstruct "this ৳X payment covered these N schedules" —
        // only meaningful once the payment actually spans more than one schedule.
        $batchId = count($allocation) > 1 ? (string) \Illuminate\Support\Str::uuid() : null;

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($allocation, $eventKey, $postingEngine, $batchId, &$transactionIds): void {
                foreach ($allocation as $row) {
                    $schedule = $this->sale->paymentSchedules()->lockForUpdate()->findOrFail($row['schedule_id']);

                    // Paid by another click or another user since the split was worked out.
                    if ($row['allocated'] > (float) $schedule->due_amount) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'bulkPayAmount' => 'The dues have changed. Check the amount and try again.',
                        ]);
                    }

                    $transaction = $postingEngine->record(
                        $eventKey,
                        new \App\Accounting\PostingContext(
                            amount: $row['allocated'],
                            datetime: $this->bulkPayDate,
                            paymentAccountId: (int) $this->bulkPayAccountId,
                            referenceType: PaymentSchedule::class,
                            referenceId: (int) $schedule->id,
                            referenceNo: $this->bulkPayReferenceNo ?: null,
                            method: $this->bulkPayPaymentMethod,
                            name: $this->bulkPayPayerName ?: null,
                            phone: $this->bulkPayPhone ?: null,
                            notes: $this->bulkPayNotes ?: null,
                            actorId: Auth::id(),
                        ),
                    );

                    if ($batchId) {
                        $transaction->update(['external_data' => array_merge(
                            $transaction->external_data ?? [],
                            ['bulk_payment_batch_id' => $batchId],
                        )]);
                    }

                    $transactionIds[] = $transaction->id;

                    $newPaid = round((float) $schedule->paid_amount + $row['allocated'], 2);
                    $newDue  = round(max(0, (float) $schedule->amount - $newPaid), 2);
                    $schedule->update([
                        'paid_amount' => $newPaid,
                        'due_amount'  => $newDue,
                        'status'      => $newPaid <= 0 ? 'pending' : ($newDue <= 0 ? 'paid' : 'partial'),
                    ]);
                }
            });
        } catch (\DomainException $e) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $e->getMessage()]);
            return;
        }

        if (! empty($this->bulkPayAttachmentIds) && ! empty($transactionIds)) {
            \App\Models\Transaction::whereIn('id', $transactionIds)
                ->update(['attachments' => $this->bulkPayAttachmentIds]);
        }

        app(PaymentAllocationService::class)->syncSalePaymentStatus($this->sale);

        $this->sale = $this->sale->fresh([
            'propertyUnit.property', 'saleUnits.propertyUnit.property', 'customer', 'createdByUser', 'updatedByUser',
            'paymentSchedules',
        ]);

        $count = count($allocation);
        $this->closeBulkPayModal();
        $this->dispatch('toast', ['type' => 'success', 'message' => "Payment recorded across {$count} schedule(s)."]);
    }

    /**
     * Map a schedule's payment transactions to the array shape the view renders.
     * Under double-entry the amount + receiving account come from the debit line
     * (the money-in side), not the removed transaction header columns.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function loadPayTransactions(PaymentSchedule $schedule): array
    {
        return $schedule->paymentTransactions()
            ->with('lines.account:id,name,code')
            ->whereNull('adjusted_at')                  // hide reversed originals
            ->where(function ($q) {                     // hide reversal entries
                $q->whereNull('relation_type')
                    ->orWhere('relation_type', '!=', \App\Enums\Accounts\TransactionRelationType::REVERSE->value);
            })
            ->orderByDesc('created_at')
            ->get()
            ->map(function ($tx): array {
                $debitLine = $tx->lines->firstWhere(fn ($l) => (float) $l->debit > 0) ?? $tx->lines->first();

                return [
                    'id'      => $tx->id,
                    'debit'   => (float) $tx->lines->sum('debit'),
                    // method is an EntryMethod enum — expose its readable label for the view.
                    'method'  => $tx->method?->label(),
                    'name'    => $tx->name,
                    'notes'   => $tx->notes,
                    'datetime' => optional($tx->datetime)->toDateTimeString(),
                    'created_at' => optional($tx->created_at)->toDateTimeString(),
                    'account' => $debitLine?->account
                        ? ['name' => $debitLine->account->name, 'code' => $debitLine->account->code]
                        : null,
                    'attachments' => $tx->attachments ?? [],
                ];
            })
            ->all();
    }


    // ── Handover (revenue recognition) ─────────────────────────────────────────

    /**
     * Hand over the sold property once it is fully paid. Posts the revenue-
     * recognition journal (Dr Customer Advance / Cr Property Sales Revenue) via
     * the configured `property.handover` event and marks the sale completed.
     */
    public function handover(): void
    {
        abort_unless(Auth::user()?->can('property_sale.edit'), 403);

        $sale = $this->sale->fresh(['paymentSchedules', 'customer']);

        if ($sale->sale_type === 'rent') {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Handover applies to property sales, not rentals.']);
            return;
        }

        if ($sale->isHandedOver()) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'This sale has already been handed over.']);
            return;
        }

        if ($sale->payment_status !== 'paid') {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Handover requires the sale to be fully paid.']);
            return;
        }

        // Recognise the advance actually collected as revenue.
        $collected = round((float) $sale->paymentSchedules->sum('paid_amount'), 2);

        if ($collected <= 0) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Nothing has been collected to recognise as revenue.']);
            return;
        }

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($sale, $collected): void {
                if (PropertySale::query()->lockForUpdate()->findOrFail($sale->id)->isHandedOver()) {
                    throw new \DomainException('This sale has already been handed over.');
                }

                $transaction = app(\App\Services\Accounts\PostingEngine::class)->record(
                    'property.handover',
                    new \App\Accounting\PostingContext(
                        amount: $collected,
                        datetime: now()->format('Y-m-d H:i:s'),
                        referenceType: PropertySale::class,
                        referenceId: (int) $sale->id,
                        referenceNo: $sale->sale_number,
                        name: $sale->customer?->name,
                        notes: 'Handover / revenue recognition for ' . $sale->sale_number,
                        actorId: Auth::id(),
                    ),
                );

                $extra = $sale->extra_data ?? [];
                $extra['handover'] = [
                    'date'           => now()->toDateTimeString(),
                    'by'             => Auth::id(),
                    'transaction_id' => $transaction->id,
                    'amount'         => $collected,
                ];

                $sale->update([
                    'status'     => 'completed',
                    'extra_data' => $extra,
                    'updated_by' => Auth::id(),
                ]);
            });
        } catch (\Throwable $e) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Handover failed: ' . $e->getMessage()]);
            return;
        }

        $this->sale = $this->sale->fresh([
            'propertyUnit.property', 'saleUnits.propertyUnit.property', 'customer', 'createdByUser', 'updatedByUser',
            'paymentSchedules',
        ]);
        $this->dStatus = $this->sale->status;

        $this->dispatch('toast', ['type' => 'success', 'message' => 'Property handed over. Revenue recognised.']);
    }

    public function closePayNowModal(): void
    {
        $this->payNowModalOpen     = false;
        $this->payNowScheduleId    = null;
        $this->payNowNotes         = '';
        $this->payNowAttachmentIds = [];
        $this->payTransactions     = [];
        $this->resetValidation();
    }

    // ── Receipt / Attachments sub-modals ────────────────────────────────────────
    public function openReceipt(int $txId): void
    {
        $this->receiptTx = collect($this->payTransactions)->firstWhere('id', $txId) ?? [];
        $this->receiptModalOpen = true;
    }

    public function closeReceiptModal(): void
    {
        $this->receiptModalOpen = false;
        $this->receiptTx        = [];
    }

    public function openAttachments(int $txId): void
    {
        $this->attachList = collect($this->payTransactions)->firstWhere('id', $txId)['attachments'] ?? [];
        $this->attachModalOpen = true;
    }

    public function closeAttachmentsModal(): void
    {
        $this->attachModalOpen = false;
        $this->attachList      = [];
    }

    public function updatedPayNowAccountType(): void
    {
        $this->payNowAccountId  = '';
        $this->payNowAccounts   = $this->payNowAccountType
            ? Account::where('is_active', true)
                ->where('sub_type', $this->payNowAccountType)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->toArray()
            : [];
    }

    // ── Render ─────────────────────────────────────────────────────────────────
    public function render()
    {
        abort_unless(Auth::user()?->can('property_sale.view'), 403);

        // Only the Edit Sale drawer's dropdowns need these — skip the query on
        // every other update (Pay Now / Bulk Pay account-type changes, etc.).
        $units     = $this->drawerOpen ? PropertyUnit::with('property')->orderBy('code')->get() : collect();
        $customers = $this->drawerOpen ? Customer::where('status', 'active')->orderBy('name')->get() : collect();

        // Only queried when that tab is actually visible.
        $allPayments = $this->scheduleTab === 'all_payments' ? $this->loadAllPayments() : [];

        return view('livewire.admin.properties.property-sale-details', [
            'allPayments' => $allPayments,
            'sale'      => $this->sale,
            'units'     => $units,
            'customers' => $customers,
        ])->layout('layouts.admin.admin');
    }
}
