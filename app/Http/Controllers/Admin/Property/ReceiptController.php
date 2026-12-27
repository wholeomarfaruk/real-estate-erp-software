<?php

namespace App\Http\Controllers\Admin\Property;

use App\Http\Controllers\Controller;
use App\Models\PaymentSchedule;
use App\Models\Transaction;

class ReceiptController extends Controller
{
    public function show(Transaction $transaction)
    {
        abort_unless(auth()->user()?->can('property_sale.view'), 403);

        // Only instalment payments have a receipt.
        abort_unless($transaction->reference instanceof PaymentSchedule && $transaction->reference->propertySale, 404);

        $transaction->load([
            'reference.propertySale.customer',
            'reference.propertySale.property',
            'reference.propertySale.propertyUnit.floor',
            'reference.propertySale.saleUnits.propertyUnit.floor',
            'lines.account.bankAccount',
        ]);

        $schedule = $transaction->reference;      // PaymentSchedule
        $sale     = $schedule->propertySale;      // PropertySale
        $customer = $sale->customer;
        $property = $sale->property;              // Property (project)
        // A sale can cover several units; the first one supplies type and floor.
        $units    = $sale->saleUnits->pluck('propertyUnit')->filter()->values();
        $unit     = $units->first() ?? $sale->propertyUnit;
        $units    = $units->isEmpty() ? collect([$unit])->filter() : $units;
        $unitCode = $units->map(fn ($u) => $u->effective_code)->join(', ') ?: '—';
        $floors   = $units->map(fn ($u) => $u->floor?->label)->filter()->unique()->join(', ');
        $area     = $units->sum(fn ($u) => $u->effective_area);
        $amount   = (float) $transaction->lines->sum('debit');

        // Resolve bank details from the transaction's linked account
        $bankAccount  = $transaction->account?->bankAccount;
        // $transaction->method is an EntryMethod enum (nullable).
        $methodValue  = $transaction->method?->value;
        $isBankMethod = in_array($methodValue, ['bank_transfer', 'cheque'], true);
        $receivedVia  = $transaction->method?->label() ?? 'Cash';

        // All transactions against this exact schedule entry
        $installmentHistory = Transaction::query()
            ->where('reference_type', get_class($schedule))
            ->where('reference_id', $schedule->id)
            ->with('lines')
            ->orderBy('datetime')
            ->get()
            ->map(fn($t) => [
                'date'    => $t->datetime->format('d M Y'),
                'method'  => $t->method?->label() ?? '—',
                'amount'  => (float) $t->lines->sum('debit'),
                'current' => $t->id === $transaction->id,
            ]);

        $paidTotal     = $installmentHistory->sum('amount');
        $due           = max(0, (float) $schedule->amount - $paidTotal);
        $scheduleLabel = $schedule->label();

        return view('pdf.property-sale.transaction', [
            'receipt' => [
                'no'                => 'REC-' . str_pad($transaction->id, 6, '0', STR_PAD_LEFT),
                'txn_id'            => 'TXN-' . str_pad($transaction->id, 6, '0', STR_PAD_LEFT),
                'issue_date'        => $transaction->created_at->format('d M Y'),
                'reference_code'    => $sale->sale_number,
                'txn_date'          => $transaction->datetime->format('d M Y'),
                'payment_method'    => $transaction->method?->label() ?? '—',
                'reference_no'      => $transaction->reference_no,
                'amount'            => $amount,
                'status'            => 'Received',
                'narration'         => $transaction->notes ?? sprintf(
                    'Payment received against %s for Unit %s — %s.',
                    $scheduleLabel,
                    $unitCode,
                    $property?->name ?? '—'
                ),
                'amount_words'      => $this->amountInWords($amount),
                'attachments_count' => count($transaction->attachments ?? []),
                'generated_at'      => now()->format('d M Y, H:i'),
            ],

            'company' => [
                'name'         => config('company.name', 'Star Unity Development Ltd.'),
                'tag'          => config('company.tagline'),
                'address'      => config('company.address'),
                'phone'        => config('company.phone'),
                'email'        => config('company.email'),
                'website'      => config('company.website'),
                'logo'         => config('company.logo'),
                'logo_initial' => config('company.logo_initial', 'S'),
                // dynamic bank details from the transaction's account
                'received_via'   => $receivedVia,
                'bank_account'   => $isBankMethod && $bankAccount ? $bankAccount->bank_name . ' — ' . $bankAccount->branch : null,
                'bank_name'      => $isBankMethod && $bankAccount ? $bankAccount->bank_name : null,
                'bank_ac_no'     => $isBankMethod && $bankAccount ? $bankAccount->ac_number : null,
                'bank_holder'    => $isBankMethod && $bankAccount ? $bankAccount->holder_name : null,
                'account_name'   => $transaction->account?->name,
            ],

            'customer' => [
                'name'    => $customer?->name ?? '—',
                'id'      => $customer?->customer_id,
                'phone'   => $customer?->phone,
                'address' => $customer?->address,
            ],

            'payer' => [
                'is_customer' => !$transaction->name,
                'name'        => $transaction->name ?: ($customer?->name ?? '—'),
                'phone'       => $transaction->phone ?: $customer?->phone,
            ],

            'property' => [
                'name'       => $property?->name ?? '—',
                'address'    => $property?->address,
                'type'       => $unit?->effective_type ?? '—',
                'floor_unit' => $floors !== '' ? $floors . '/' . $unitCode : $unitCode,
                'size'       => $area > 0 ? number_format($area, 0) . ' sft' : '—',
            ],

            'installment' => [
                'label'      => $scheduleLabel,
                'current'    => $schedule->sequence_no,
                'total'      => $sale->schedule_count,
                'amount'     => (float) $schedule->amount,
                'paid_total' => $paidTotal,
                'due'        => $due,
                'history'    => $installmentHistory->toArray(),
            ],
        ]);
    }

    protected function amountInWords(float $amount): string
    {
        return  ucwords(strtolower(
            (new \NumberFormatter('en', \NumberFormatter::SPELLOUT))->format($amount)
        )) . ' Taka Only';
    }
}
