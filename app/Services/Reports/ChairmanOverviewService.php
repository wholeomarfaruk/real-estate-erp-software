<?php

namespace App\Services\Reports;

use App\Enums\Accounts\AccountType;
use App\Enums\Accounts\TransactionType;
use App\Models\Account;
use App\Models\PaymentSchedule;
use App\Models\PropertySale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Figures for the chairman's dashboard. The rules match the full reports
 * (Daily Statement, Overdue Clients), so the numbers agree.
 */
class ChairmanOverviewService
{
    /**
     * Money received and paid per month, oldest first. As in the Daily Statement, opening
     * balances and transfers between the company's own accounts are left out.
     *
     * @return array<int, array{label: string, name: string, in: float, out: float}>
     */
    public function cashFlow(int $months = 6): array
    {
        $start = now()->startOfMonth()->subMonths($months - 1);
        $types = array_diff(
            array_merge(TransactionType::receipts(), TransactionType::payments(), TransactionType::neutral()),
            [TransactionType::OPENING_BALANCE->value],
        );

        // The net effect of one transaction on cash and bank: a transfer between own accounts is zero.
        $perTransaction = DB::table('transaction_lines as l')
            ->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->whereIn('l.account_id', Account::query()
                ->whereIn('type', [AccountType::CASH->value, AccountType::BANK->value, AccountType::MFS->value, AccountType::WALLET->value])
                ->where('is_active', true)
                ->pluck('id'))
            ->whereIn('t.type', $types)
            ->whereBetween('t.datetime', [$start, now()->endOfMonth()])
            ->groupBy('t.id', 't.datetime')
            ->selectRaw("DATE_FORMAT(t.datetime, '%Y-%m') as month, SUM(l.debit - l.credit) as net");

        $totals = DB::query()->fromSub($perTransaction, 'x')
            ->groupBy('month')
            ->selectRaw('month, SUM(GREATEST(net, 0)) as money_in, SUM(GREATEST(-net, 0)) as money_out')
            ->get()
            ->keyBy('month');

        return collect(range(0, $months - 1))->map(function (int $i) use ($start, $totals): array {
            $month = $start->copy()->addMonths($i);
            $row = $totals->get($month->format('Y-m'));

            return [
                'label' => $month->format('M'),
                'name'  => $month->format('F Y'),
                'in'    => round((float) ($row->money_in ?? 0), 2),
                'out'   => round((float) ($row->money_out ?? 0), 2),
            ];
        })->all();
    }

    /**
     * Clients who owe the most past their due date.
     */
    public function overdueClients(int $limit = 5): Collection
    {
        return $this->overdueSchedules()
            ->join('property_sales as s', 's.id', '=', 'payment_schedules.property_sale_id')
            ->join('customers as c', 'c.id', '=', 's.customer_id')
            ->groupBy('c.id', 'c.name', 'c.phone')
            ->selectRaw('c.id, c.name, c.phone, SUM(payment_schedules.due_amount) as amount, COUNT(*) as payments, MIN(payment_schedules.due_date) as oldest')
            ->orderByDesc('amount')
            ->limit($limit)
            ->toBase()
            ->get();
    }

    private function overdueSchedules(): Builder
    {
        return PaymentSchedule::query()
            ->whereIn('property_sale_id', PropertySale::query()
                ->where('status', '!=', 'cancelled')
                ->where('payment_status', '!=', 'cancelled')
                ->select('id'))
            ->where('payment_schedules.status', '!=', 'paid')
            ->where('payment_schedules.due_amount', '>', 0)
            ->whereDate('payment_schedules.due_date', '<', today());
    }
}
