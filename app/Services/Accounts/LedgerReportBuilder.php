<?php

namespace App\Services\Accounts;

use App\Enums\Accounts\AccountGroupType;
use App\Enums\Accounts\TransactionRelationType;
use App\Enums\Accounts\TransactionType;
use App\Models\Account;
use App\Models\EmployeeAdvance;
use App\Models\Expense;
use App\Models\PaymentSchedule;
use App\Models\Payroll;
use App\Models\Project;
use App\Models\PropertySale;
use App\Models\PurchaseInvoice;
use App\Models\StockAdjustment;
use App\Models\Supplier;
use App\Models\Transaction;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Accounts reports worked out from the double-entry ledger (transactions + transaction_lines),
 * the one place every module posts to. Where an account belongs comes from its group
 * (asset, liability, equity, income, expense).
 *
 * Reversals are ordinary ledger entries, so a reversed entry nets to zero by itself. In the money
 * reports a reversal reduces the side it takes back (a reversed payment is not a receipt), and the
 * payment and collection lists leave both halves out.
 *
 * Every method returns ['columns' => …, 'rows' => …, 'footer' => …|null].
 * $filters is what AccountReportService::normalizeFilters() returns.
 */
class LedgerReportBuilder
{
    private const TOTAL = 'bg-gray-50 font-semibold';

    private const RESULT = 'bg-gray-100 font-semibold';

    /** Codes of accounts the banking module creates by itself without a group. */
    private const GROUP_BY_CODE = [
        'EXP-001' => 'expense',
        'ADV-001' => 'asset',
        'SAL-001' => 'liability',
        'AP-001'  => 'liability',
    ];

    /** Most months one report shows side by side. */
    private const MAX_MONTH_COLUMNS = 12;

    private const IS_REVERSAL = "(t.type = 'reverse' OR COALESCE(t.relation_type, '') = 'reverse')";

    /** @var Collection<int, Account>|null */
    private ?Collection $accounts = null;

    // ── Statements ───────────────────────────────────────────────────────────

    public function profitLoss(array $filters): array
    {
        $net = $this->netByAccount($this->inRange($this->lines($filters), $filters));
        $rows = [];
        $totals = [];

        foreach (['income' => 'Income', 'expense' => 'Expense'] as $group => $label) {
            $totals[$group] = 0.0;

            foreach ($this->accountsIn($group) as $account) {
                $amount = $this->natural($group, $net[$account->id] ?? 0.0);
                $totals[$group] += $amount;

                if (! $this->isZero($amount)) {
                    $rows[] = ['section' => $label, 'account' => $this->label($account), 'amount' => $this->money($amount)];
                }
            }

            $rows[] = ['section' => $label, 'account' => 'Total '.$label, 'amount' => $this->money($totals[$group]), '__row_class' => self::TOTAL];
        }

        $profit = $totals['income'] - $totals['expense'];
        $rows[] = ['section' => 'Result', 'account' => $profit < 0 ? 'Net Loss' : 'Net Profit', 'amount' => $this->money(abs($profit)), '__row_class' => self::RESULT];

        return [
            'columns' => [$this->text('section', 'Section'), $this->text('account', 'Account'), $this->number('amount', 'Amount')],
            'rows'    => [...$rows, ...$this->unclassifiedRows($net)],
            'footer'  => null,
        ];
    }

    public function balanceSheet(array $filters): array
    {
        $data = $this->balanceSheetData($filters);
        $rows = [];

        foreach (['asset' => 'Assets', 'liability' => 'Liabilities', 'equity' => 'Equity'] as $group => $label) {
            foreach ($data['sections'][$group]['items'] as $item) {
                $rows[] = ['section' => $label, 'account' => $item['name'], 'amount' => $this->money($item['balance'])];
            }

            $rows[] = ['section' => $label, 'account' => 'Total '.$label, 'amount' => $this->money($data['sections'][$group]['total']), '__row_class' => self::TOTAL];
        }

        foreach ($data['unclassified'] as $item) {
            $rows[] = ['section' => 'No group set', 'account' => $item['name'], 'amount' => $this->money($item['balance'])];
        }

        $rows[] = [
            'section'     => 'Result',
            'account'     => 'Liabilities + Equity',
            'amount'      => $this->money($data['sections']['liability']['total'] + $data['sections']['equity']['total']),
            '__row_class' => self::RESULT,
        ];

        return [
            'columns' => [$this->text('section', 'Section'), $this->text('account', 'Account'), $this->number('amount', 'Amount')],
            'rows'    => $rows,
            'footer'  => null,
        ];
    }

    /**
     * Figures at the end of the "to" date. Profit up to that day belongs to the owners, so it
     * is shown under equity; without it the two sides could never match.
     *
     * @return array{sections: array<string, array{items: list<array{name: string, balance: float}>, total: float}>, unclassified: list<array{name: string, balance: float}>, is_balanced: bool}
     */
    public function balanceSheetData(array $filters): array
    {
        $net = $this->netByAccount($this->upTo($this->lines($filters), $filters));
        $sections = [];

        foreach (['asset', 'liability', 'equity'] as $group) {
            $items = $this->accountsIn($group)
                ->map(fn (Account $account): array => ['name' => $this->label($account), 'balance' => $this->natural($group, $net[$account->id] ?? 0.0)])
                ->reject(fn (array $item): bool => $this->isZero($item['balance']))
                ->values()->all();

            $sections[$group] = ['items' => $items, 'total' => array_sum(array_column($items, 'balance'))];
        }

        $profit = 0.0;
        foreach (['income', 'expense'] as $group) {
            $profit -= $this->accountsIn($group)->sum(fn (Account $account): float => $net[$account->id] ?? 0.0);
        }

        if (! $this->isZero($profit)) {
            $sections['equity']['items'][] = ['name' => $profit < 0 ? 'Loss to date' : 'Profit to date', 'balance' => $profit];
            $sections['equity']['total'] += $profit;
        }

        return [
            'sections'     => $sections,
            // Debit balances are positive here, credit balances negative.
            'unclassified' => $this->accountsIn(null)
                ->map(fn (Account $account): array => ['name' => $this->label($account), 'balance' => $net[$account->id] ?? 0.0])
                ->reject(fn (array $item): bool => $this->isZero($item['balance']))
                ->values()->all(),
            'is_balanced'  => abs($sections['asset']['total'] - $sections['liability']['total'] - $sections['equity']['total']) < 0.01,
        ];
    }

    public function trialBalance(array $filters): array
    {
        $opening = $this->netByAccount($this->before($this->lines($filters), $filters));
        $period = $this->inRange($this->lines($filters), $filters)
            ->groupBy('tl.account_id')
            ->selectRaw('tl.account_id, SUM(tl.debit) as debit, SUM(tl.credit) as credit')
            ->get()->keyBy('account_id');

        $rows = [];
        $totals = ['opening_debit' => 0.0, 'opening_credit' => 0.0, 'debit' => 0.0, 'credit' => 0.0, 'closing_debit' => 0.0, 'closing_credit' => 0.0];

        foreach ($this->accounts() as $account) {
            $start = $opening[$account->id] ?? 0.0;
            $debit = (float) ($period->get($account->id)->debit ?? 0);
            $credit = (float) ($period->get($account->id)->credit ?? 0);

            if ($this->isZero($start) && $this->isZero($debit) && $this->isZero($credit)) {
                continue;
            }

            $end = $start + $debit - $credit;
            $figures = [
                'opening_debit' => max(0, $start), 'opening_credit' => max(0, -$start),
                'debit'         => $debit, 'credit' => $credit,
                'closing_debit' => max(0, $end), 'closing_credit' => max(0, -$end),
            ];

            foreach ($figures as $key => $value) {
                $totals[$key] += $value;
            }

            $rows[] = ['account' => $this->label($account), 'type' => $this->groupLabel($account)] + array_map($this->money(...), $figures);
        }

        return [
            'columns' => [
                $this->text('account', 'Account'), $this->text('type', 'Group'),
                $this->number('opening_debit', 'Opening Debit'), $this->number('opening_credit', 'Opening Credit'),
                $this->number('debit', 'Debit'), $this->number('credit', 'Credit'),
                $this->number('closing_debit', 'Closing Debit'), $this->number('closing_credit', 'Closing Credit'),
            ],
            'rows'   => $rows,
            'footer' => ['account' => 'Total', 'type' => ''] + array_map($this->money(...), $totals),
        ];
    }

    /** Assets or liabilities at the end of the "to" date. */
    public function groupBalances(string $group, array $filters): array
    {
        $totals = $this->upTo($this->lines($filters), $filters)
            ->groupBy('tl.account_id')
            ->selectRaw('tl.account_id, SUM(tl.debit) as debit, SUM(tl.credit) as credit')
            ->get()->keyBy('account_id');

        $rows = [];
        $sum = ['debit' => 0.0, 'credit' => 0.0, 'balance' => 0.0];

        foreach ($this->accountsIn($group) as $account) {
            if (! $totals->has($account->id)) {
                continue;
            }

            $debit = (float) $totals->get($account->id)->debit;
            $credit = (float) $totals->get($account->id)->credit;
            $figures = ['debit' => $debit, 'credit' => $credit, 'balance' => $this->natural($group, $debit - $credit)];

            foreach ($figures as $key => $value) {
                $sum[$key] += $value;
            }

            $rows[] = ['account' => $this->label($account)] + array_map($this->money(...), $figures);
        }

        return [
            'columns' => [$this->text('account', 'Account'), $this->number('debit', 'Debit'), $this->number('credit', 'Credit'), $this->number('balance', 'Balance')],
            'rows'    => $rows,
            'footer'  => ['account' => 'Total'] + array_map($this->money(...), $sum),
        ];
    }

    /** Receipts and payments: where the cash, bank and MFS money came from and went. */
    public function cashFlow(array $filters): array
    {
        $moneyIds = $this->moneyIds();
        $opening = array_sum($this->netByAccount($this->before($this->lines($filters), $filters)->whereIn('tl.account_id', $moneyIds)));
        $closing = $this->netByAccount($this->upTo($this->lines($filters), $filters)->whereIn('tl.account_id', $moneyIds));

        // The other side of every entry that moved money. An entry is a receipt or a payment as a
        // whole, so a payment that also clears an advance shows only the money really paid.
        $moved = DB::table('transaction_lines')->whereIn('account_id', $moneyIds)
            ->groupBy('transaction_id')->selectRaw('transaction_id, SUM(debit - credit) as net');
        $isReceipt = '((m.net > 0 AND NOT '.self::IS_REVERSAL.') OR (m.net < 0 AND '.self::IS_REVERSAL.'))';

        $heads = $this->inRange($this->lines($filters), $filters)
            ->joinSub($moved, 'm', 'm.transaction_id', '=', 't.id')
            ->where('m.net', '!=', 0)
            ->whereNotIn('tl.account_id', $moneyIds)
            ->groupBy('tl.account_id')
            ->selectRaw("tl.account_id, SUM(CASE WHEN {$isReceipt} THEN 0 ELSE tl.debit - tl.credit END) as debit,
                SUM(CASE WHEN {$isReceipt} THEN tl.credit - tl.debit ELSE 0 END) as credit")
            ->get()->keyBy('account_id');

        $rows = [['section' => 'Opening', 'head' => 'Opening balance', 'amount' => $this->money($opening), '__row_class' => self::TOTAL]];

        foreach (['credit' => 'Receipts', 'debit' => 'Payments'] as $side => $section) {
            foreach ($this->accounts() as $account) {
                $amount = (float) ($heads->get($account->id)->{$side} ?? 0);

                if (! $this->isZero($amount)) {
                    $rows[] = ['section' => $section, 'head' => $this->label($account), 'amount' => $this->money($amount)];
                }
            }

            $rows[] = ['section' => $section, 'head' => 'Total '.$section, 'amount' => $this->money((float) $heads->sum($side)), '__row_class' => self::TOTAL];
        }

        foreach ($this->accounts() as $account) {
            if (! $this->isZero($closing[$account->id] ?? 0.0)) {
                $rows[] = ['section' => 'Closing', 'head' => $this->label($account), 'amount' => $this->money($closing[$account->id])];
            }
        }

        $rows[] = ['section' => 'Closing', 'head' => 'Closing balance', 'amount' => $this->money(array_sum($closing)), '__row_class' => self::RESULT];

        return [
            'columns' => [$this->text('section', 'Section'), $this->text('head', 'Head'), $this->number('amount', 'Amount')],
            'rows'    => $rows,
            'footer'  => null,
        ];
    }

    // ── By day and month ─────────────────────────────────────────────────────

    public function dailySummary(array $filters): array
    {
        $cash = $this->moneyMovement($filters, 10);
        $expenses = $this->sumByPeriod($this->idsIn('expense'), $filters, 10);
        $total = ['collection' => 0.0, 'payment' => 0.0, 'net' => 0.0, 'expense' => 0.0];
        $rows = [];

        foreach ($cash->keys()->merge(array_keys($expenses))->unique()->sort() as $day) {
            $in = (float) ($cash->get($day)->money_in ?? 0);
            $out = (float) ($cash->get($day)->money_out ?? 0);
            $figures = ['collection' => $in, 'payment' => $out, 'net' => $in - $out, 'expense' => $expenses[$day] ?? 0.0];

            foreach ($figures as $key => $value) {
                $total[$key] += $value;
            }

            $rows[] = ['date' => Carbon::parse($day)->format('d M Y')] + array_map($this->money(...), $figures);
        }

        return [
            'columns' => [
                $this->text('date', 'Date'), $this->number('collection', 'Money In'), $this->number('payment', 'Money Out'),
                $this->number('net', 'Net Movement'), $this->number('expense', 'Expense Booked'),
            ],
            'rows'   => $rows,
            'footer' => ['date' => 'Total'] + array_map($this->money(...), $total),
        ];
    }

    public function monthlySummary(array $filters): array
    {
        $filters = $this->wholeMonths($filters);
        $cash = $this->moneyMovement($filters, 7);
        $income = $this->sumByPeriod($this->idsIn('income'), $filters, 7);
        $expense = $this->sumByPeriod($this->idsIn('expense'), $filters, 7);
        $total = ['money_in' => 0.0, 'money_out' => 0.0, 'net' => 0.0, 'income' => 0.0, 'expense' => 0.0, 'profit' => 0.0];
        $rows = [];

        foreach ($this->months($filters) as $month => $label) {
            $in = (float) ($cash->get($month)->money_in ?? 0);
            $out = (float) ($cash->get($month)->money_out ?? 0);
            $earned = -($income[$month] ?? 0.0);
            $spent = $expense[$month] ?? 0.0;
            $figures = ['money_in' => $in, 'money_out' => $out, 'net' => $in - $out, 'income' => $earned, 'expense' => $spent, 'profit' => $earned - $spent];

            foreach ($figures as $key => $value) {
                $total[$key] += $value;
            }

            $rows[] = ['month' => $label] + array_map($this->money(...), $figures);
        }

        return [
            'columns' => [
                $this->text('month', 'Month'), $this->number('money_in', 'Money In'), $this->number('money_out', 'Money Out'), $this->number('net', 'Net Cash'),
                $this->number('income', 'Income'), $this->number('expense', 'Expense'), $this->number('profit', 'Profit / Loss'),
            ],
            'rows'   => $rows,
            'footer' => ['month' => 'Total'] + array_map($this->money(...), $total),
        ];
    }

    /** Every expense head with one column per month. A longer range shows its last twelve months. */
    public function monthlyExpense(array $filters): array
    {
        $filters = $this->wholeMonths($filters, self::MAX_MONTH_COLUMNS);
        $months = $this->months($filters);
        $sums = $this->inRange($this->lines($filters), $filters)
            ->whereIn('tl.account_id', $this->idsIn('expense'))
            ->groupBy('tl.account_id', 'period')
            ->selectRaw('tl.account_id, SUBSTR(t.datetime, 1, 7) as period, SUM(tl.debit - tl.credit) as amount')
            ->get()->groupBy('account_id');

        $totals = array_fill_keys([...array_keys($months), 'total'], 0.0);
        $rows = [];

        foreach ($this->accountsIn('expense') as $account) {
            if (! $sums->has($account->id)) {
                continue;
            }

            $byMonth = $sums->get($account->id)->pluck('amount', 'period');
            $figures = array_map(fn (string $month): float => (float) ($byMonth[$month] ?? 0), array_combine(array_keys($months), array_keys($months)));
            $figures['total'] = array_sum($figures);

            foreach ($figures as $key => $value) {
                $totals[$key] += $value;
            }

            $rows[] = ['account' => $this->label($account)] + array_map($this->money(...), $figures);
        }

        return [
            'columns' => [
                $this->text('account', 'Expense'),
                ...array_map(fn (string $month, string $label): array => $this->number($month, $label), array_keys($months), $months),
                $this->number('total', 'Total'),
            ],
            'rows'   => $rows,
            'footer' => ['account' => 'Total'] + array_map($this->money(...), $totals),
        ];
    }

    // ── Expenses and projects ────────────────────────────────────────────────

    public function expenses(array $filters): array
    {
        $lines = $this->inRange($this->lines($filters, withProject: true), $filters)
            ->leftJoin('projects as prj', 'prj.id', '=', DB::raw($this->projectColumn()))
            ->whereIn('tl.account_id', $this->idsIn('expense'))
            ->tap(fn (Builder $query) => $this->whereExpenseAccount($query, $filters['account_id']))
            ->orderBy('t.datetime')->orderBy('t.id')
            ->get(['t.datetime', 't.voucher_no', 't.reference_no', 't.name', 't.notes', 'tl.account_id', 'tl.debit', 'tl.credit', 'prj.name as project']);

        return [
            'columns' => [
                $this->text('date', 'Date'), $this->text('voucher', 'Voucher / Ref'), $this->text('account', 'Expense'),
                $this->text('project', 'Project'), $this->text('paid_to', 'Paid To'), $this->text('note', 'Note'), $this->number('amount', 'Amount'),
            ],
            'rows' => $lines->map(fn (object $line): array => [
                'date'    => Carbon::parse($line->datetime)->format('d M Y'),
                'voucher' => $line->voucher_no ?: ($line->reference_no ?: '-'),
                'account' => $this->label($this->accounts()->get($line->account_id)),
                'project' => $line->project ?: '-',
                'paid_to' => $line->name ?: '-',
                'note'    => $line->notes ?: '-',
                'amount'  => $this->money((float) $line->debit - (float) $line->credit),
            ])->all(),
            'footer' => ['date' => 'Total', 'amount' => $this->money((float) $lines->sum('debit') - (float) $lines->sum('credit'))],
        ];
    }

    public function projectExpenses(array $filters): array
    {
        $costs = $this->costByProject($filters);
        $total = ['materials' => 0.0, 'other' => 0.0, 'total' => 0.0];
        $rows = [];

        foreach ($this->projectNames($costs->keys(), 'Office / no project') as $id => $name) {
            $materials = (float) $costs->get($id)->materials;
            $figures = ['materials' => $materials, 'other' => (float) $costs->get($id)->total - $materials, 'total' => (float) $costs->get($id)->total];

            foreach ($figures as $key => $value) {
                $total[$key] += $value;
            }

            $rows[] = ['project' => $name] + array_map($this->money(...), $figures);
        }

        return [
            'columns' => [$this->text('project', 'Project'), $this->number('materials', 'Materials'), $this->number('other', 'Other Expense'), $this->number('total', 'Total Expense')],
            'rows'    => $rows,
            'footer'  => ['project' => 'Total'] + array_map($this->money(...), $total),
        ];
    }

    public function projectProfit(array $filters): array
    {
        $costs = $this->costByProject($filters);
        $project = $this->projectColumn();

        $income = $this->inRange($this->lines($filters, withProject: true), $filters)
            ->whereIn('tl.account_id', $this->idsIn('income'))
            ->groupBy('pid')
            ->selectRaw("COALESCE({$project}, 0) as pid, SUM(tl.credit - tl.debit) as amount")
            ->pluck('amount', 'pid');

        // Money customers paid against their sale or rent schedule.
        $collected = $this->inRange($this->lines($filters, withProject: true), $filters)
            ->whereIn('tl.account_id', $this->moneyIds())
            ->whereNotNull('ps.id')
            ->groupBy('pid')
            ->selectRaw("COALESCE({$project}, 0) as pid, SUM(tl.debit - tl.credit) as amount")
            ->pluck('amount', 'pid');

        $total = ['collected' => 0.0, 'cost' => 0.0, 'cash' => 0.0, 'income' => 0.0, 'profit' => 0.0];
        $rows = [];

        foreach ($this->projectNames($costs->keys()->merge($income->keys())->merge($collected->keys()), 'Office / no project') as $id => $name) {
            $cost = (float) ($costs->get($id)->total ?? 0);
            $received = (float) ($collected[$id] ?? 0);
            $earned = (float) ($income[$id] ?? 0);
            $figures = ['collected' => $received, 'cost' => $cost, 'cash' => $received - $cost, 'income' => $earned, 'profit' => $earned - $cost];

            foreach ($figures as $key => $value) {
                $total[$key] += $value;
            }

            $rows[] = ['project' => $name] + array_map($this->money(...), $figures);
        }

        return [
            'columns' => [
                $this->text('project', 'Project'), $this->number('collected', 'Collected From Customers'), $this->number('cost', 'Cost'), $this->number('cash', 'Collected − Cost'),
                $this->number('income', 'Income Booked'), $this->number('profit', 'Profit / Loss'),
            ],
            'rows'   => $rows,
            'footer' => ['project' => 'Total'] + array_map($this->money(...), $total),
        ];
    }

    // ── Money received and paid ──────────────────────────────────────────────

    /** @param  'in'|'out'  $direction */
    public function moneyList(string $direction, array $filters): array
    {
        $in = $direction === 'in';
        $moneyIds = $this->moneyIds();

        // Moving money between own accounts nets to zero, so transfers drop out by themselves.
        $net = $this->inRange($this->lines($filters), $filters)
            ->whereIn('tl.account_id', $moneyIds)
            ->whereNull('t.adjusted_at')
            ->where(fn (Builder $query) => $query->whereNull('t.relation_type')->orWhere('t.relation_type', '!=', TransactionRelationType::REVERSE->value))
            ->whereNotIn('t.type', [TransactionType::OPENING_BALANCE->value, TransactionType::REVERSE->value])
            ->when($filters['account_id'], fn (Builder $query, int $id) => $this->whereTouches($query, $id))
            ->when($filters['supplier_id'], fn (Builder $query, int $id) => $this->whereSupplier($query, $id))
            ->groupBy('t.id')
            ->havingRaw($in ? 'SUM(tl.debit - tl.credit) > 0' : 'SUM(tl.debit - tl.credit) < 0')
            ->selectRaw('t.id, SUM(tl.debit - tl.credit) as net')
            ->pluck('net', 'id');

        $transactions = $net->keys()->chunk(1000)
            ->flatMap(fn (Collection $ids) => Transaction::query()->with('lines:id,transaction_id,account_id,debit,credit')->whereKey($ids->all())->get())
            ->sortBy([['datetime', 'asc'], ['id', 'asc']]);

        $names = fn (Collection $lines): string => $lines->map(fn ($line): string => $this->accounts()->get($line->account_id)?->name ?? '-')->unique()->join(', ') ?: '-';

        return [
            'columns' => [
                $this->text('date', 'Date'), $this->text('party', $in ? 'Received From' : 'Pay To'), $this->text('head', 'For'),
                $this->text('account', $in ? 'Received In' : 'Paid From'), $this->text('reference', 'Voucher / Ref'), $this->number('amount', 'Amount'),
            ],
            'rows' => $transactions->map(function (Transaction $transaction) use ($net, $moneyIds, $names): array {
                [$money, $heads] = $transaction->lines->partition(fn ($line): bool => in_array((int) $line->account_id, $moneyIds, true));

                return [
                    'date'      => $transaction->datetime?->format('d M Y') ?? '-',
                    'party'     => $transaction->name ?: '-',
                    'head'      => $names($heads),
                    'account'   => $names($money),
                    'reference' => $transaction->voucher_no ?: ($transaction->reference_no ?: 'TXN-'.$transaction->id),
                    'amount'    => $this->money(abs((float) $net[$transaction->id])),
                ];
            })->values()->all(),
            'footer' => ['date' => 'Total', 'amount' => $this->money(abs((float) $net->sum()))],
        ];
    }

    // ── Customers, suppliers and staff ───────────────────────────────────────

    /** Installments that fell due against the money received, per customer. */
    public function customerLedger(array $filters): array
    {
        $to = $filters['to']->toDateString();
        $schedules = $this->liveSchedules($filters)
            ->whereDate('ps.due_date', '<=', $to)
            ->get(['c.id as party_id', 'c.name as party', 'ps.due_date as date', 'ps.amount', 's.sale_number as ref', 'ps.payment_category as detail', 'ps.sequence_no']);

        $receipts = $this->upTo(DB::table('transaction_lines as tl')->join('transactions as t', 't.id', '=', 'tl.transaction_id'), $filters)
            ->joinSub($this->liveSchedules($filters)->select('ps.id', 'c.id as party_id', 'c.name as party', 's.sale_number'), 'sc', fn ($join) => $join
                ->on('sc.id', '=', 't.reference_id')->whereIn('t.reference_type', [PaymentSchedule::class, 'payment_schedule']))
            ->whereIn('tl.account_id', $this->moneyIds())
            ->groupBy('t.id', 't.datetime', 't.type', 'sc.party_id', 'sc.party', 'sc.sale_number')
            ->selectRaw('sc.party_id, sc.party, t.datetime as date, sc.sale_number as ref, t.type, SUM(tl.debit - tl.credit) as amount')
            ->get();

        $entries = $schedules->map(fn (object $row): array => [
            'party_id' => $row->party_id, 'party' => $row->party, 'date' => substr((string) $row->date, 0, 10), 'order' => 0, 'ref' => $row->ref,
            'detail'   => Str::headline((string) $row->detail).' due', 'debit' => (float) $row->amount, 'credit' => 0.0,
        ])->merge($receipts->map(fn (object $row): array => [
            'party_id' => $row->party_id, 'party' => $row->party, 'date' => substr((string) $row->date, 0, 10), 'order' => 1, 'ref' => $row->ref,
            'detail'   => (float) $row->amount < 0 ? 'Payment reversed' : 'Payment received',
            'debit'    => max(0, -(float) $row->amount), 'credit' => max(0, (float) $row->amount),
        ]));

        return $this->partyLedger($entries, $filters, 'Customer', ['Billed', 'Received', 'Customer Owes']);
    }

    /** What suppliers billed against what they were paid, advances included. */
    public function supplierLedger(array $filters): array
    {
        $supplier = $this->supplierColumn();
        $stockAccounts = $this->accounts()->where('code', 'ASSET-INV')->keys()
            ->merge(PurchaseInvoice::query()->whereNotNull('inventory_account_id')->distinct()->pluck('inventory_account_id'))
            ->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();

        // Payable and advance lines only: the goods, the money and expenses are the other side of them.
        $entries = $this->upTo($this->joinSupplier($this->lines([])), $filters)
            ->join('suppliers as sup', 'sup.id', '=', DB::raw($supplier))
            ->when($filters['supplier_id'], fn (Builder $query, int $id) => $query->where('sup.id', $id))
            ->whereNotIn('tl.account_id', [...$this->moneyIds(), ...$this->idsIn('expense'), ...$stockAccounts])
            ->groupBy('t.id', 't.datetime', 't.type', 't.reference_no', 't.voucher_no', 'pi.invoice_no', 'sup.id', 'sup.name')
            ->selectRaw('t.id, t.datetime, t.type, t.reference_no, t.voucher_no, pi.invoice_no, sup.id as party_id, sup.name as party, SUM(tl.credit - tl.debit) as amount')
            ->get()
            ->reject(fn (object $row): bool => $this->isZero((float) $row->amount))
            ->map(fn (object $row): array => [
                'party_id' => $row->party_id, 'party' => $row->party, 'date' => substr((string) $row->datetime, 0, 10), 'order' => $row->id,
                'ref'      => $row->invoice_no ?: ($row->voucher_no ?: ($row->reference_no ?: 'TXN-'.$row->id)),
                'detail'   => TransactionType::tryFrom((string) $row->type)?->label() ?? Str::headline((string) $row->type),
                'debit'    => max(0, -(float) $row->amount), 'credit' => max(0, (float) $row->amount),
            ]);

        return $this->partyLedger($entries, $filters, 'Supplier', ['Paid', 'Billed', 'We Owe'], creditNormal: true);
    }

    public function supplierDue(array $filters): array
    {
        $invoices = PurchaseInvoice::query()->with(['supplier' => fn ($query) => $query->withTrashed()->select('id', 'name')])
            ->whereIn('status', ['approved', 'partially_paid'])
            ->where('due_amount', '>', 0)
            ->when($filters['supplier_id'], fn ($query, int $id) => $query->where('supplier_id', $id))
            ->get();

        $groups = $invoices->groupBy('supplier_id')->map(fn (Collection $items): array => [
            'name'  => $items->first()->supplier?->name ?? 'No supplier',
            'extra' => ['invoices' => (string) $items->count()],
            'dues'  => $items->map(fn (PurchaseInvoice $invoice): array => [$invoice->due_date ?? $invoice->invoice_date, (float) $invoice->due_amount]),
        ]);

        return $this->aging($groups, 'Supplier', [$this->number('invoices', 'Invoices')]);
    }

    public function customerDue(array $filters): array
    {
        $groups = $this->liveSchedules($filters)
            ->leftJoin('projects as prj', 'prj.id', '=', 'p.project_id')
            ->where('ps.status', '!=', 'paid')->where('ps.due_amount', '>', 0)
            ->get(['c.id as customer_id', 'c.name', 'c.phone', 'prj.id as project_id', 'prj.name as project', 'ps.due_date', 'ps.due_amount'])
            ->groupBy(fn (object $row): string => $row->customer_id.'-'.$row->project_id)
            ->map(fn (Collection $items): array => [
                'name'  => $items->first()->name ?? 'No customer',
                'extra' => ['phone' => $items->first()->phone ?: '-', 'project' => $items->first()->project ?: '-'],
                'dues'  => $items->map(fn (object $row): array => [Carbon::parse($row->due_date), (float) $row->due_amount]),
            ]);

        return $this->aging($groups, 'Customer', [$this->text('phone', 'Phone'), $this->text('project', 'Project')]);
    }

    /** Payroll of the months the range touches. */
    public function salary(array $filters): array
    {
        $payrolls = Payroll::query()->with('employee:id,name')
            ->withSum(['payments as total_paid' => fn ($query) => $query->whereNotNull('transaction_id')], 'amount')
            ->whereRaw('(year * 100 + month) BETWEEN ? AND ?', [(int) $filters['from']->format('Ym'), (int) $filters['to']->format('Ym')])
            ->orderBy('year')->orderBy('month')->orderBy('id')
            ->get();

        $figures = fn (Payroll $payroll): array => [
            'gross' => (float) $payroll->gross_salary, 'deduction' => (float) $payroll->deduction_total, 'net' => (float) $payroll->net_salary,
            'paid'  => (float) $payroll->total_paid, 'due' => (float) $payroll->due_amount,
        ];
        $total = ['gross' => 0.0, 'deduction' => 0.0, 'net' => 0.0, 'paid' => 0.0, 'due' => 0.0];
        $rows = [];

        foreach ($payrolls as $payroll) {
            foreach ($figures($payroll) as $key => $value) {
                $total[$key] += $value;
            }

            $rows[] = [
                'month'    => Carbon::create($payroll->year, $payroll->month)->format('M Y'),
                'employee' => $payroll->employee?->name ?? '-',
            ] + array_map($this->money(...), $figures($payroll));
        }

        return [
            'columns' => [
                $this->text('month', 'Month'), $this->text('employee', 'Employee'), $this->number('gross', 'Gross'), $this->number('deduction', 'Deduction'),
                $this->number('net', 'Net Salary'), $this->number('paid', 'Paid'), $this->number('due', 'Due'),
            ],
            'rows'   => $rows,
            'footer' => ['month' => 'Total', 'employee' => ''] + array_map($this->money(...), $total),
        ];
    }

    /** Advances paid to staff that are not yet recovered. */
    public function employeeAdvance(array $filters): array
    {
        $advances = EmployeeAdvance::query()->with('employee:id,name')
            ->whereNotNull('transaction_id')
            ->whereNotIn('status', ['rejected', 'cancelled'])
            ->where('remaining_amount', '>', 0)
            ->orderBy('advance_date')->orderBy('id')
            ->get();

        return [
            'columns' => [
                $this->text('date', 'Date'), $this->text('employee', 'Employee'), $this->text('note', 'Note'),
                $this->number('amount', 'Advance'), $this->number('recovered', 'Recovered'), $this->number('remaining', 'Remaining'),
            ],
            'rows' => $advances->map(fn (EmployeeAdvance $advance): array => [
                'date'      => $advance->advance_date?->format('d M Y') ?? '-',
                'employee'  => $advance->employee?->name ?? '-',
                'note'      => $advance->notes ?: '-',
                'amount'    => $this->money((float) $advance->amount),
                'recovered' => $this->money((float) $advance->adjusted_amount),
                'remaining' => $this->money((float) $advance->remaining_amount),
            ])->all(),
            'footer' => [
                'date'      => 'Total',
                'amount'    => $this->money((float) $advances->sum('amount')),
                'recovered' => $this->money((float) $advances->sum('adjusted_amount')),
                'remaining' => $this->money((float) $advances->sum('remaining_amount')),
            ],
        ];
    }

    // ── Shared layouts ───────────────────────────────────────────────────────

    /**
     * Running balance per party, starting from what was open before the range.
     *
     * @param  Collection<int, array{party_id: mixed, party: ?string, date: string, order: int, ref: ?string, detail: string, debit: float, credit: float}>  $entries
     * @param  array{0: string, 1: string, 2: string}  $labels  debit, credit and balance headings
     */
    private function partyLedger(Collection $entries, array $filters, string $party, array $labels, bool $creditNormal = false): array
    {
        $from = $filters['from']->toDateString();
        $sign = $creditNormal ? -1 : 1;
        $total = ['debit' => 0.0, 'credit' => 0.0, 'balance' => 0.0];
        $rows = [];

        foreach ($entries->groupBy('party_id')->sortBy(fn (Collection $items): string => Str::lower((string) $items->first()['party'])) as $items) {
            $name = $items->first()['party'] ?: '-';
            [$earlier, $current] = $items->partition(fn (array $entry): bool => $entry['date'] < $from);
            $balance = $sign * ($earlier->sum('debit') - $earlier->sum('credit'));

            if ($current->isEmpty() && $this->isZero($balance)) {
                continue;
            }

            $rows[] = ['date' => '', 'party' => $name, 'reference' => '', 'detail' => 'Opening balance', 'debit' => '', 'credit' => '', 'balance' => $this->money($balance), '__row_class' => self::TOTAL];

            foreach ($current->sortBy([['date', 'asc'], ['order', 'asc']]) as $entry) {
                $balance += $sign * ($entry['debit'] - $entry['credit']);
                $total['debit'] += $entry['debit'];
                $total['credit'] += $entry['credit'];

                $rows[] = [
                    'date'    => Carbon::parse($entry['date'])->format('d M Y'), 'party' => $name, 'reference' => $entry['ref'] ?: '-', 'detail' => $entry['detail'],
                    'debit'   => $this->money($entry['debit']), 'credit' => $this->money($entry['credit']), 'balance' => $this->money($balance),
                ];
            }

            $total['balance'] += $balance;
        }

        return [
            'columns' => [
                $this->text('date', 'Date'), $this->text('party', $party), $this->text('reference', 'Reference'), $this->text('detail', 'Details'),
                $this->number('debit', $labels[0]), $this->number('credit', $labels[1]), $this->number('balance', $labels[2]),
            ],
            'rows'   => $rows,
            'footer' => ['date' => 'Total'] + array_map($this->money(...), $total),
        ];
    }

    /**
     * Unpaid amounts by how many days late they are today.
     *
     * @param  Collection<mixed, array{name: string, extra: array<string, string>, dues: Collection<int, array{0: ?Carbon, 1: float}>}>  $groups
     */
    private function aging(Collection $groups, string $party, array $extraColumns): array
    {
        $empty = ['upcoming' => 0.0, 'd30' => 0.0, 'd60' => 0.0, 'd90' => 0.0, 'older' => 0.0, 'overdue' => 0.0, 'total' => 0.0];
        $total = $empty;
        $rows = [];

        foreach ($groups->sortBy(fn (array $group): string => Str::lower($group['name'])) as $group) {
            $figures = $empty;

            foreach ($group['dues'] as [$date, $amount]) {
                $late = $date && $date->lt(today()) ? (int) $date->copy()->startOfDay()->diffInDays(today()) : 0;
                $bucket = match (true) {
                    $late <= 0  => 'upcoming',
                    $late <= 30 => 'd30',
                    $late <= 60 => 'd60',
                    $late <= 90 => 'd90',
                    default     => 'older',
                };
                $figures[$bucket] += $amount;
                $figures['overdue'] += $late > 0 ? $amount : 0;
                $figures['total'] += $amount;
            }

            foreach ($figures as $key => $value) {
                $total[$key] += $value;
            }

            $rows[] = ['name' => $group['name']] + $group['extra'] + array_map($this->money(...), $figures);
        }

        return [
            'columns' => [
                $this->text('name', $party), ...$extraColumns,
                $this->number('upcoming', 'Not Late'), $this->number('d30', '1–30 Days Late'), $this->number('d60', '31–60 Days'), $this->number('d90', '61–90 Days'),
                $this->number('older', 'Over 90 Days'), $this->number('overdue', 'Total Late'), $this->number('total', 'Total Due'),
            ],
            'rows'   => $rows,
            'footer' => ['name' => 'Total'] + array_map($this->money(...), $total),
        ];
    }

    // ── Ledger queries ───────────────────────────────────────────────────────

    /** All ledger lines (tl) with their transaction (t), of one project when the filter asks for it. */
    private function lines(array $filters, bool $withProject = false): Builder
    {
        $query = DB::table('transaction_lines as tl')->join('transactions as t', 't.id', '=', 'tl.transaction_id');
        $projectId = $filters['project_id'] ?? null;

        if ($withProject || $projectId) {
            $this->joinProject($query);
        }

        return $projectId ? $query->whereRaw($this->projectColumn().' = ?', [$projectId]) : $query;
    }

    private function inRange(Builder $query, array $filters): Builder
    {
        return $query->where('t.datetime', '>=', $filters['from']->copy()->startOfDay())->where('t.datetime', '<=', $filters['to']->copy()->endOfDay());
    }

    private function upTo(Builder $query, array $filters): Builder
    {
        return $query->where('t.datetime', '<=', $filters['to']->copy()->endOfDay());
    }

    private function before(Builder $query, array $filters): Builder
    {
        return $query->where('t.datetime', '<', $filters['from']->copy()->startOfDay());
    }

    /** Entries with a line on the account. */
    private function whereTouches(Builder $query, int $accountId): Builder
    {
        return $query->whereExists(fn (Builder $sub) => $sub->selectRaw('1')
            ->from('transaction_lines as a')->whereColumn('a.transaction_id', 't.id')->where('a.account_id', $accountId));
    }

    /** An expense account picks its own lines; any other one, such as cash, picks what was paid from it. */
    private function whereExpenseAccount(Builder $query, ?int $accountId): void
    {
        if ($accountId) {
            in_array($accountId, $this->idsIn('expense'), true) ? $query->where('tl.account_id', $accountId) : $this->whereTouches($query, $accountId);
        }
    }

    /** @return array<int, float> account id => debit minus credit */
    private function netByAccount(Builder $query): array
    {
        return $query->groupBy('tl.account_id')
            ->selectRaw('tl.account_id, SUM(tl.debit - tl.credit) as net')
            ->pluck('net', 'account_id')
            ->map(fn (mixed $value): float => (float) $value)->all();
    }

    /**
     * Debit minus credit of some accounts per day (10) or month (7).
     *
     * @return array<string, float>
     */
    private function sumByPeriod(array $accountIds, array $filters, int $length): array
    {
        return $this->inRange($this->lines($filters), $filters)
            ->whereIn('tl.account_id', $accountIds)
            ->tap(fn (Builder $query) => $this->whereExpenseAccount($query, $filters['account_id']))
            ->groupBy('period')
            ->selectRaw("SUBSTR(t.datetime, 1, {$length}) as period, SUM(tl.debit - tl.credit) as net")
            ->pluck('net', 'period')
            ->map(fn (mixed $value): float => (float) $value)->all();
    }

    /** Money in and out per day (10) or month (7). Transfers between own accounts are neither. */
    private function moneyMovement(array $filters, int $length): Collection
    {
        $perTransaction = $this->inRange($this->lines($filters), $filters)
            ->whereIn('tl.account_id', $filters['account_id'] ? array_intersect($this->moneyIds(), [$filters['account_id']]) : $this->moneyIds())
            ->groupBy('t.id', 'period', 'reversal')
            ->selectRaw("t.id, SUBSTR(t.datetime, 1, {$length}) as period, CASE WHEN ".self::IS_REVERSAL.' THEN 1 ELSE 0 END as reversal, SUM(tl.debit - tl.credit) as net');

        return DB::query()->fromSub($perTransaction, 'moves')
            ->groupBy('period')
            ->selectRaw('period, SUM(CASE WHEN (net > 0 AND reversal = 0) OR (net < 0 AND reversal = 1) THEN net ELSE 0 END) as money_in,
                SUM(CASE WHEN (net < 0 AND reversal = 0) OR (net > 0 AND reversal = 1) THEN -net ELSE 0 END) as money_out')
            ->get()->keyBy('period');
    }

    /** @return Collection<int, object{pid: int, materials: float, total: float}> keyed by project, 0 = none */
    private function costByProject(array $filters): Collection
    {
        $project = $this->projectColumn();
        $materials = $this->materialAccountIds();
        $marks = implode(',', array_fill(0, count($materials), '?')) ?: 'NULL';

        return $this->inRange($this->lines($filters, withProject: true), $filters)
            ->whereIn('tl.account_id', $this->idsIn('expense'))
            ->tap(fn (Builder $query) => $this->whereExpenseAccount($query, $filters['account_id']))
            ->groupBy('pid')
            ->selectRaw("COALESCE({$project}, 0) as pid, SUM(tl.debit - tl.credit) as total,
                SUM(CASE WHEN tl.account_id IN ({$marks}) THEN tl.debit - tl.credit ELSE 0 END) as materials", $materials)
            ->get()->keyBy('pid');
    }

    /** The account the material consumption event debits, as set in Accounting Settings. */
    private function materialAccountIds(): array
    {
        return DB::table('posting_rules as r')
            ->join('accounting_events as e', 'e.id', '=', 'r.accounting_event_id')
            ->where('e.key', 'inventory.material_consumption')->where('r.leg', 'debit')->whereNotNull('r.account_id')
            ->pluck('r.account_id')
            ->merge($this->accounts()->where('code', '1120')->keys())
            ->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();
    }

    /** Joins every record a transaction can point at that leads to a project. */
    private function joinProject(Builder $query): Builder
    {
        $reference = fn (string $key, array $types) => fn ($join) => $join->on($key, '=', 't.reference_id')->whereIn('t.reference_type', $types);

        return $query
            // Customer payment → sale → property
            ->leftJoin('payment_schedules as ps', $reference('ps.id', [PaymentSchedule::class, 'payment_schedule']))
            ->leftJoin('property_sales as s1', 's1.id', '=', 'ps.property_sale_id')
            ->leftJoin('properties as p1', 'p1.id', '=', 's1.property_id')
            // Handover → property
            ->leftJoin('property_sales as s2', $reference('s2.id', [PropertySale::class, 'property_sale']))
            ->leftJoin('properties as p2', 'p2.id', '=', 's2.property_id')
            // Supplier invoice → order → store
            ->leftJoin('purchase_invoices as pin', $reference('pin.id', PurchaseInvoice::LEDGER_REFERENCE_TYPES))
            ->leftJoin('purchase_orders as pinpo', 'pinpo.id', '=', 'pin.purchase_order_id')
            ->leftJoin('stores as st1', 'st1.id', '=', 'pinpo.store_id')
            // Stock adjustment → store
            ->leftJoin('stock_adjustments as sa', $reference('sa.id', [StockAdjustment::class, 'stock_adjustment']))
            ->leftJoin('stores as st2', 'st2.id', '=', 'sa.store_id')
            // Income posted through a banking request → project
            ->leftJoin('banking_payment_requests as bpr', fn ($join) => $join->on('bpr.id', '=', 't.reference_id')
                ->where('t.reference_type', 'banking_payment_request')->whereIn('bpr.sourceable_type', [Project::class, 'project']))
            // Supplier advance, or one given back → fund → order → store
            ->leftJoin('purchase_funds as fund', fn ($join) => $join
                ->on(fn ($on) => $on->on('fund.id', '=', 't.reference_id')->where('t.reference_type', 'purchase_fund'))
                ->orOn(fn ($on) => $on->on('fund.transaction_id', '=', DB::raw('(CASE WHEN '.self::IS_REVERSAL.' THEN t.related_transaction_id ELSE t.id END)'))
                    ->whereIn('t.reference_type', [Supplier::class, 'supplier'])))
            ->leftJoin('purchase_orders as fundpo', 'fundpo.id', '=', 'fund.purchase_order_id')
            ->leftJoin('stores as st3', 'st3.id', '=', 'fundpo.store_id')
            // Entries made before the journal posting forms
            ->leftJoin('expenses as oldexp', fn ($join) => $join->on('oldexp.id', '=', 't.reference_id')
                ->whereIn('t.reference_type', [Expense::class, 'expense'])->whereIn('oldexp.reference_type', [Project::class, 'project']));
    }

    private function projectColumn(): string
    {
        $types = collect([Project::class, 'project'])->map(fn (string $type): string => DB::getPdo()->quote($type))->join(', ');

        return "(CASE WHEN t.reference_type IN ({$types}) THEN t.reference_id
            ELSE COALESCE(p1.project_id, p2.project_id, st1.project_id, st2.project_id, st3.project_id, bpr.sourceable_id, oldexp.reference_id) END)";
    }

    private function joinSupplier(Builder $query): Builder
    {
        return $query
            ->leftJoin('purchase_invoices as pi', fn ($join) => $join->on('pi.id', '=', 't.reference_id')->whereIn('t.reference_type', PurchaseInvoice::LEDGER_REFERENCE_TYPES))
            // An advance the supplier or carrier gave back
            ->leftJoin('purchase_funds as pf', fn ($join) => $join->on('pf.id', '=', 't.reference_id')->where('t.reference_type', 'purchase_fund'))
            ->leftJoin('purchase_orders as pfpo', 'pfpo.id', '=', 'pf.purchase_order_id');
    }

    private function supplierColumn(): string
    {
        $types = collect([Supplier::class, 'supplier'])->map(fn (string $type): string => DB::getPdo()->quote($type))->join(', ');

        return "(CASE WHEN t.reference_type IN ({$types}) THEN t.reference_id ELSE COALESCE(pi.supplier_id, pfpo.supplier_id) END)";
    }

    private function whereSupplier(Builder $query, int $supplierId): Builder
    {
        return $this->joinSupplier($query)->whereRaw($this->supplierColumn().' = ?', [$supplierId]);
    }

    /** Payment schedules (ps) of sales (s) that are not cancelled, with property (p) and customer (c). */
    private function liveSchedules(array $filters): Builder
    {
        return DB::table('payment_schedules as ps')
            ->join('property_sales as s', 's.id', '=', 'ps.property_sale_id')
            ->leftJoin('properties as p', 'p.id', '=', 's.property_id')
            ->leftJoin('customers as c', 'c.id', '=', 's.customer_id')
            ->whereNull('s.deleted_at')
            ->where('s.status', '!=', 'cancelled')
            ->where('s.payment_status', '!=', 'cancelled')
            ->when($filters['project_id'] ?? null, fn (Builder $query, int $id) => $query->where('p.project_id', $id))
            ->when($filters['customer_name'] ?? null, fn (Builder $query, string $name) => $query->where('c.name', $name));
    }

    /** @return array<int, string> id => name, with the entries of no project last */
    private function projectNames(Collection $ids, string $none): array
    {
        $names = Project::query()->whereKey($ids->filter()->unique()->values()->all())->orderBy('name')->pluck('name', 'id')->all();
        $missing = $ids->map(fn (mixed $id): int => (int) $id)->filter()->unique()->reject(fn (int $id): bool => isset($names[$id]));

        foreach ($missing as $id) {
            $names[$id] = "Deleted project #{$id}";
        }

        return $ids->contains(fn (mixed $id): bool => (int) $id === 0) ? $names + [0 => $none] : $names;
    }

    // ── Months ───────────────────────────────────────────────────────────────

    private function wholeMonths(array $filters, ?int $limit = null): array
    {
        $from = $filters['from']->copy()->startOfMonth();
        $to = $filters['to']->copy()->endOfMonth();

        if ($limit && $from->lt($earliest = $to->copy()->startOfMonth()->subMonths($limit - 1))) {
            $from = $earliest;
        }

        return ['from' => $from, 'to' => $to] + $filters;
    }

    /** @return array<string, string> 2026-01 => Jan 2026 */
    private function months(array $filters): array
    {
        return collect(CarbonPeriod::create($filters['from'], '1 month', $filters['to']))
            ->mapWithKeys(fn ($month): array => [$month->format('Y-m') => $month->format('M Y')])->all();
    }

    // ── Accounts ─────────────────────────────────────────────────────────────

    /** Inactive accounts included: their old entries still count. */
    private function accounts(): Collection
    {
        return $this->accounts ??= Account::query()->orderBy('code')->orderBy('name')
            ->get(['id', 'parent_id', 'code', 'name', 'type', 'group', 'sub_type'])->keyBy('id');
    }

    /** @return Collection<int, Account> accounts of a group, or without any when null */
    private function accountsIn(?string $group): Collection
    {
        return $this->accounts()->filter(fn (Account $account): bool => $this->groupOf($account) === $group);
    }

    /** @return int[] */
    private function idsIn(string $group): array
    {
        return $this->accountsIn($group)->keys()->all();
    }

    /** @return int[] cash, bank, MFS and wallet accounts */
    private function moneyIds(): array
    {
        return $this->accounts()->filter($this->isMoney(...))->keys()->all();
    }

    private function isMoney(Account $account): bool
    {
        return in_array($account->type?->value, ['cash', 'bank', 'mfs', 'wallet'], true) || in_array($account->sub_type, ['cash', 'bank', 'mfs', 'wallet'], true);
    }

    /** The account's own group, else that of the nearest parent with one. */
    private function groupOf(Account $account): ?string
    {
        for ($current = $account, $depth = 0; $current && $depth < 10; $current = $this->accounts()->get($current->parent_id), $depth++) {
            if ($current->group) {
                return $current->group->value;
            }
        }

        return $this->isMoney($account) ? 'asset' : (self::GROUP_BY_CODE[$account->code] ?? null);
    }

    private function groupLabel(Account $account): string
    {
        return AccountGroupType::tryFrom((string) $this->groupOf($account))?->label() ?? 'No group set';
    }

    /** Amount on the side where the group normally stands: debit for assets and expenses, credit for the rest. */
    private function natural(string $group, float $net): float
    {
        return AccountGroupType::from($group)->normalBalance() === 'debit' ? $net : -$net;
    }

    /** Accounts nobody put in a group, listed so their money is not silently left out. */
    private function unclassifiedRows(array $net): array
    {
        return $this->accountsIn(null)
            ->reject(fn (Account $account): bool => $this->isZero($net[$account->id] ?? 0.0))
            ->map(fn (Account $account): array => [
                'section' => 'Not counted',
                'account' => $this->label($account).' (set its group in Chart of Accounts)',
                'amount'  => $this->money(abs($net[$account->id])),
            ])->values()->all();
    }

    private function label(?Account $account): string
    {
        return $account ? trim(($account->code ? $account->code.' - ' : '').$account->name) : '-';
    }

    // ── Formatting ───────────────────────────────────────────────────────────

    private function text(string $key, string $label): array
    {
        return ['key' => $key, 'label' => $label];
    }

    private function number(string $key, string $label): array
    {
        return ['key' => $key, 'label' => $label, 'align' => 'right'];
    }

    private function isZero(float $value): bool
    {
        return abs($value) < 0.005;
    }

    private function money(float $value): string
    {
        return number_format($this->isZero($value) ? 0 : $value, 2);
    }
}
