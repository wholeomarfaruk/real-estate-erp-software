<?php

namespace Database\Seeders;

use App\Enums\Accounts\AccountGroupType;
use App\Enums\Accounts\AccountType;
use App\Enums\Accounts\TransactionType;
use App\Models\Account;
use App\Models\AccountingEvent;
use Illuminate\Database\Seeder;

/** Accounts and posting rules that put stock adjustments in the ledger. Safe to run again. */
class StockAdjustmentAccountingSeeder extends Seeder
{
    public function run(): void
    {
        $inventory = Account::query()->where('code', 'ASSET-INV')->first();
        $equity = Account::query()->where('code', 'EQTY')->first();
        $expense = Account::query()->where('code', 'EXP')->first();

        if (! $inventory || ! $equity || ! $expense) {
            return; // chart of accounts is not seeded yet
        }

        $opening = $this->account('EQTY-OPENING', 'Opening Balance Equity', $equity, AccountGroupType::EQUITY);
        $difference = $this->account('EXP-STOCK-ADJ', 'Stock Adjustment (Loss / Gain)', $expense, AccountGroupType::EXPENSE);

        $this->event('inventory.opening_stock', 'Inventory — Opening Stock', 'Stock already in hand at the start. Dr Inventory, Cr Opening Balance Equity.',
            TransactionType::OPENING_BALANCE, $inventory, $opening);
        $this->event('inventory.adjustment_in', 'Inventory — Stock Found', 'Extra stock found. Dr Inventory, Cr Stock Adjustment.',
            TransactionType::ADJUSTMENT, $inventory, $difference);
        $this->event('inventory.adjustment_out', 'Inventory — Stock Lost / Damaged', 'Stock lost or damaged. Dr Stock Adjustment, Cr Inventory.',
            TransactionType::ADJUSTMENT, $difference, $inventory);
    }

    private function account(string $code, string $name, Account $parent, AccountGroupType $group): Account
    {
        return Account::query()->firstOrCreate(['code' => $code], [
            'name' => $name,
            'type' => AccountType::LEDGER->value,
            'group' => $group->value,
            'parent_id' => $parent->id,
            'is_active' => true,
            'is_locked' => false,
        ]);
    }

    private function event(string $key, string $name, string $description, TransactionType $type, Account $debit, Account $credit): void
    {
        $event = AccountingEvent::query()->firstOrCreate(['key' => $key], [
            'module' => 'inventory',
            'name' => $name,
            'description' => $description,
            'transaction_type' => $type->value,
            'is_active' => true,
        ]);

        // Keep rules an admin has already changed.
        if ($event->rules()->exists()) {
            return;
        }

        foreach (['debit' => $debit, 'credit' => $credit] as $leg => $account) {
            $event->rules()->create([
                'leg' => $leg,
                'account_source' => 'fixed',
                'account_id' => $account->id,
                'amount_source' => 'full',
                'sort_order' => $leg === 'debit' ? 0 : 1,
                'description' => $name,
            ]);
        }
    }
}
