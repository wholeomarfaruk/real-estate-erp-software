<?php

namespace App\Console\Commands;

use App\Models\PurchaseInvoice;
use App\Services\Inventory\PurchaseInvoiceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Payments completed in Banking were not counted on the invoice, so it stayed due. */
class SyncPurchaseInvoicePayments extends Command
{
    protected $signature = 'purchase-invoices:sync-payments {--apply : Save the corrected amounts (without it, they are only listed)}';

    protected $description = 'Compare the paid amount of each purchase invoice with the ledger and correct it';

    public function handle(PurchaseInvoiceService $service): int
    {
        $rows = [];

        PurchaseInvoice::query()->with('supplier:id,name')->chunkById(200, function ($invoices) use ($service, &$rows): void {
            foreach ($invoices as $invoice) {
                if (! $invoice->status->isPosted()) {
                    continue;
                }

                $paid = $service->paidFromLedger($invoice);

                if (abs($paid - (float) $invoice->paid_amount) < 0.001) {
                    continue;
                }

                $total = (float) $invoice->total_amount;
                $rows[] = [
                    $invoice->invoice_no,
                    $invoice->supplier?->name,
                    number_format($total, 2),
                    number_format((float) $invoice->paid_amount, 2),
                    number_format($paid, 2),
                    $paid > $total + 0.001 ? 'OVERPAID '.number_format($paid - $total, 2) : '',
                ];

                if ($this->option('apply')) {
                    DB::transaction(fn () => $service->syncPaymentStatus($invoice));
                }
            }
        });

        if ($rows === []) {
            $this->info('Every invoice already matches the ledger.');

            return self::SUCCESS;
        }

        $this->table(['Invoice', 'Supplier', 'Total', 'Paid now', 'Paid in ledger', 'Note'], $rows);
        $this->info($this->option('apply')
            ? count($rows).' invoices corrected.'
            : count($rows).' invoices differ. Run again with --apply to correct them.');

        return self::SUCCESS;
    }
}
