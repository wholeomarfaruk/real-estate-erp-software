<?php

namespace App\Services\Accounts;

use App\Models\Account;
use App\Models\Expense;
use App\Models\Project;
use App\Models\Property;
use App\Models\Transaction;
use App\Models\TransactionLine;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class StatementReportService
{
    /**
     * @var \Illuminate\Support\Collection<int, \App\Models\Account>|null
     */
    protected ?Collection $accounts = null;

    /**
     * @var array<string, array<int, int>>
     */
    protected array $groupAccountIds = [];

    public function supportsProjectFilter(): bool
    {
        return Schema::hasTable('transactions') && Schema::hasColumn('transactions', 'project_id');
    }

    public function supportsPropertyFilter(): bool
    {
        return Schema::hasTable('transactions') && Schema::hasColumn('transactions', 'property_id');
    }

    public function supportsPdfExport(): bool
    {
        return class_exists(\Barryvdh\DomPDF\Facade\Pdf::class);
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\Account>
     */
    public function getBankAccounts(): Collection
    {
        $bankIds = $this->accountIdsForGroup('bank');

        return $this->allAccounts()
            ->whereIn('id', $bankIds)
            ->sortBy('name')
            ->values();
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\Project>
     */
    public function getProjects(): Collection
    {
        if (! class_exists(Project::class) || ! Schema::hasTable('projects')) {
            return collect();
        }

        return Project::query()
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\Property>
     */
    public function getProperties(): Collection
    {
        if (! class_exists(Property::class) || ! Schema::hasTable('properties')) {
            return collect();
        }

        return Property::query()
            ->orderBy('name')
            ->get(['id', 'name', 'project_id']);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(array $filters): array
    {
        $normalized = $this->normalizeFilters($filters);
        $from = $normalized['from'];
        $to = $normalized['to'];

        $allBankIds = $this->accountIdsForGroup('bank');
        $cashIds = $this->accountIdsForGroup('cash');
        $iouIds = $this->accountIdsForGroup('iou');

        $bankAccounts = $this->getBankAccounts();

        $selectedBankId = $normalized['bank_account_id'];
        if ($selectedBankId && ! $bankAccounts->contains(fn (Account $account): bool => (int) $account->id === $selectedBankId)) {
            $selectedBankId = null;
        }

        $selectedBankIds = $selectedBankId ? [$selectedBankId] : $allBankIds;

        $trackedTransactionAccountIds = array_values(array_unique(array_merge($allBankIds, $cashIds, $iouIds)));

        $openingBalanceMap = $this->openingBalanceMap(
            array_values(array_unique(array_merge($selectedBankIds, $cashIds, $iouIds))),
            $from,
            $normalized
        );

        $transactions = $this->rangeTransactions($from, $to, $normalized, $trackedTransactionAccountIds);

        $bankRows = $this->buildBankRows(
            accounts: $bankAccounts->when($selectedBankId, fn (Collection $items): Collection => $items->where('id', $selectedBankId)->values()),
            openingBalanceMap: $openingBalanceMap,
            transactions: $transactions,
            selectedBankIds: $selectedBankIds
        );

        $cashOpeningBalance = $this->roundMoney(
            collect($cashIds)->sum(fn (int $accountId): float => (float) ($openingBalanceMap[$accountId] ?? 0))
        );

        $cashRows = $this->buildCashRows(
            openingBalance: $cashOpeningBalance,
            transactions: $transactions,
            cashIds: $cashIds
        );

        $expenseRows = $this->buildExpenseRows(
            from: $from,
            to: $to,
            filters: $normalized,
            selectedBankId: $selectedBankId,
            cashIds: $cashIds,
            bankIds: $allBankIds
        );

        $closingBankBalance = $this->roundMoney(collect($bankRows)->sum('closing_balance'));
        $closingCashBalance = $cashRows === []
            ? $cashOpeningBalance
            : $this->roundMoney((float) data_get(last($cashRows), 'closing_balance', $cashOpeningBalance));
        $closingIouBalance = $this->balanceThroughDate($iouIds, $to, $normalized);
        $totalClosingAmount = $this->roundMoney($closingBankBalance + $closingCashBalance + $closingIouBalance);

        $statementType = $this->statementType($from, $to);

        return [
            'filters' => [
                'from_date' => $from->toDateString(),
                'to_date' => $to->toDateString(),
                'bank_account_id' => $selectedBankId,
                'project_id' => $normalized['project_id'],
                'property_id' => $normalized['property_id'],
            ],
            'meta' => [
                'statement_type' => $statementType,
                'statement_title' => match ($statementType) {
                    'daily' => 'Daily Statement',
                    'monthly' => 'Monthly Statement',
                    'yearly' => 'Yearly Statement',
                    default => 'Statement Sheet',
                },
                'period_label' => $this->periodLabel($from, $to, $statementType),
                'file_label' => $this->fileLabel($from, $to, $statementType),
                'bank_account_name' => $selectedBankId
                    ? $bankAccounts->firstWhere('id', $selectedBankId)?->name
                    : null,
                'has_transactions' => $this->hasTransactions($bankRows, $cashRows, $expenseRows),
                'supports_project_filter' => $this->supportsProjectFilter(),
                'supports_property_filter' => $this->supportsPropertyFilter(),
            ],
            'bank_rows' => $bankRows,
            'cash_rows' => $cashRows,
            'expense_rows' => $expenseRows,
            'totals' => [
                'closing_bank' => $closingBankBalance,
                'closing_cash' => $closingCashBalance,
                'closing_iou' => $closingIouBalance,
                'total_amount' => $totalClosingAmount,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{from:\Carbon\Carbon,to:\Carbon\Carbon,bank_account_id:?int,project_id:?int,property_id:?int}
     */
    protected function normalizeFilters(array $filters): array
    {
        $today = now();
        $from = $this->parseDate($filters['from_date'] ?? null, $today->copy()->toDateString());
        $to = $this->parseDate($filters['to_date'] ?? null, $today->copy()->toDateString());

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [
            'from' => $from->startOfDay(),
            'to' => $to->startOfDay(),
            'bank_account_id' => $this->nullableInt($filters['bank_account_id'] ?? null),
            'project_id' => $this->supportsProjectFilter() ? $this->nullableInt($filters['project_id'] ?? null) : null,
            'property_id' => $this->supportsPropertyFilter() ? $this->nullableInt($filters['property_id'] ?? null) : null,
        ];
    }

    protected function parseDate(mixed $value, string $fallback): Carbon
    {
        try {
            return Carbon::parse($value ?: $fallback);
        } catch (\Throwable) {
            return Carbon::parse($fallback);
        }
    }

    protected function nullableInt(mixed $value): ?int
    {
        $normalized = (int) $value;

        return $normalized > 0 ? $normalized : null;
    }

    /**
     * @param  array<int, int>  $accountIds
     * @param  array<string, mixed>  $filters
     * @return array<int, float>
     */
    protected function openingBalanceMap(array $accountIds, Carbon $from, array $filters): array
    {
        if ($accountIds === []) {
            return [];
        }

        $rows = DB::table('transaction_lines as tl')
            ->join('transactions', 'transactions.id', '=', 'tl.transaction_id')
            ->selectRaw('tl.account_id, COALESCE(SUM(tl.debit - tl.credit), 0) AS balance')
            ->whereIn('tl.account_id', $accountIds)
            ->where('transactions.datetime', '<', $from->toDateString());

        $this->applyTransactionDimensionFilters($rows, $filters);

        return $rows
            ->groupBy('tl.account_id')
            ->pluck('balance', 'account_id')
            ->map(fn (mixed $value): float => $this->roundMoney((float) $value))
            ->all();
    }

    /**
     * @param  array<int, int>  $accountIds
     * @param  array<string, mixed>  $filters
     */
    protected function balanceThroughDate(array $accountIds, Carbon $to, array $filters): float
    {
        if ($accountIds === []) {
            return 0.0;
        }

        $query = DB::table('transaction_lines as tl')
            ->join('transactions', 'transactions.id', '=', 'tl.transaction_id')
            ->selectRaw('COALESCE(SUM(tl.debit - tl.credit), 0) AS balance')
            ->whereIn('tl.account_id', $accountIds)
            ->where('transactions.datetime', '<=', $to->copy()->endOfDay());

        $this->applyTransactionDimensionFilters($query, $filters);

        return $this->roundMoney((float) ($query->value('balance') ?? 0));
    }

    /**
     * @param  array<int, int>  $trackedAccountIds
     * @param  array<string, mixed>  $filters
     * @return \Illuminate\Support\Collection<int, \App\Models\Transaction>
     */
    protected function rangeTransactions(Carbon $from, Carbon $to, array $filters, array $trackedAccountIds): Collection
    {
        if ($trackedAccountIds === []) {
            return collect();
        }

        // Per-account movements come from transaction_lines: each line for a tracked
        // account carries that account's own debit/credit. The proxy accessors on
        // TransactionLine expose the parent transaction's date/account_id/relations,
        // so the row builders below read $tx->account_id / debit / credit unchanged.
        return TransactionLine::query()
            ->with([
                'transaction.expense:id,transaction_id,expense_no,title,notes',
            ])
            ->whereIn('transaction_lines.account_id', $trackedAccountIds)
            ->whereHas('transaction', function (Builder $query) use ($from, $to, $filters): void {
                $query->whereBetween('datetime', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]);
                $this->applyTransactionDimensionFilters($query, $filters);
            })
            ->join('transactions', 'transactions.id', '=', 'transaction_lines.transaction_id')
            ->orderBy('transactions.datetime')
            ->orderBy('transactions.id')
            ->select('transaction_lines.*')
            ->get();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\Account>  $accounts
     * @param  array<int, float>  $openingBalanceMap
     * @param  \Illuminate\Support\Collection<int, \App\Models\Transaction>  $transactions
     * @param  array<int, int>  $selectedBankIds
     * @param  array<int, int>  $allBankIds
     * @param  array<int, int>  $cashIds
     * @return array<int, array<string, mixed>>
     */
    protected function buildBankRows(
        Collection $accounts,
        array $openingBalanceMap,
        Collection $transactions,
        array $selectedBankIds
    ): array {
        if ($selectedBankIds === []) {
            return [];
        }

        $rows = [];

        foreach ($accounts as $account) {
            if (! in_array((int) $account->id, $selectedBankIds, true)) {
                continue;
            }

            $rows[(int) $account->id] = [
                'account_id' => (int) $account->id,
                'bank_name' => $account->name,
                'opening_balance' => $this->roundMoney((float) ($openingBalanceMap[$account->id] ?? 0)),
                'deposit' => 0.0,
                'bank_transfer_in' => 0.0,
                'total_taka' => 0.0,
                'withdrawn' => 0.0,
                'bank_transfer_out' => 0.0,
                'closing_balance' => 0.0,
            ];
        }

        foreach ($transactions as $transaction) {
            $accountId = (int) $transaction->account_id;

            if (! isset($rows[$accountId])) {
                continue;
            }

            $debit = $this->roundMoney((float) $transaction->debit);
            $credit = $this->roundMoney((float) $transaction->credit);

            if ($debit > 0) {
                $rows[$accountId]['deposit'] += $debit;
            }

            if ($credit > 0) {
                $rows[$accountId]['withdrawn'] += $credit;
            }
        }

        $preparedRows = [];
        $sl = 1;

        foreach ($rows as $row) {
            $row['deposit'] = $this->roundMoney((float) $row['deposit']);
            $row['bank_transfer_in'] = $this->roundMoney((float) $row['bank_transfer_in']);
            $row['withdrawn'] = $this->roundMoney((float) $row['withdrawn']);
            $row['bank_transfer_out'] = $this->roundMoney((float) $row['bank_transfer_out']);
            $row['total_taka'] = $this->roundMoney($row['opening_balance'] + $row['deposit'] + $row['bank_transfer_in']);
            $row['closing_balance'] = $this->roundMoney($row['total_taka'] - $row['withdrawn'] - $row['bank_transfer_out']);

            if (
                abs($row['opening_balance']) < 0.005
                && abs($row['deposit']) < 0.005
                && abs($row['bank_transfer_in']) < 0.005
                && abs($row['withdrawn']) < 0.005
                && abs($row['bank_transfer_out']) < 0.005
            ) {
                continue;
            }

            $row['sl'] = $sl++;
            $preparedRows[] = $row;
        }

        return $preparedRows;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\Transaction>  $transactions
     * @param  array<int, int>  $cashIds
     * @param  array<int, int>  $bankIds
     * @param  array<int, int>  $iouIds
     * @return array<int, array<string, mixed>>
     */
    protected function buildCashRows(
        float $openingBalance,
        Collection $transactions,
        array $cashIds
    ): array {
        if ($cashIds === []) {
            return [];
        }

        $rows = [];
        $runningBalance = $this->roundMoney($openingBalance);

        foreach ($transactions as $transaction) {
            if (! in_array((int) $transaction->account_id, $cashIds, true)) {
                continue;
            }

            $cashDebit = $this->roundMoney((float) $transaction->debit);
            $cashCredit = $this->roundMoney((float) $transaction->credit);

            $cashReceived = $cashDebit > 0 ? $cashDebit : 0.0;
            $iouAdjustment = 0.0;
            $bankTransfer = 0.0;
            $expenses = $cashCredit > 0 ? $cashCredit : 0.0;

            if (
                abs($cashReceived) < 0.005
                && abs($iouAdjustment) < 0.005
                && abs($bankTransfer) < 0.005
                && abs($expenses) < 0.005
            ) {
                continue;
            }

            $totalTaka = $this->roundMoney($runningBalance + $cashReceived + $iouAdjustment + $bankTransfer);
            $closingBalance = $this->roundMoney($totalTaka - $expenses);

            $rows[] = [
                'mr_no' => $this->cashReferenceNo($transaction),
                'particulars' => $this->cashParticulars($transaction, [], $bankTransfer, $iouAdjustment, $expenses),
                'date_label' => optional($transaction->datetime)->format('d M Y'),
                'opening_balance' => $runningBalance,
                'cash_received' => $this->roundMoney($cashReceived),
                'iou_adjustment' => $this->roundMoney($iouAdjustment),
                'bank_transfer' => $this->roundMoney($bankTransfer),
                'total_taka' => $totalTaka,
                'expenses' => $this->roundMoney($expenses),
                'closing_balance' => $closingBalance,
            ];

            $runningBalance = $closingBalance;
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, int>  $cashIds
     * @param  array<int, int>  $bankIds
     * @return array<int, array<string, mixed>>
     */
    protected function buildExpenseRows(
        Carbon $from,
        Carbon $to,
        array $filters,
        ?int $selectedBankId,
        array $cashIds,
        array $bankIds
    ): array {
        $expenses = Expense::query()
            ->with([
                'paymentAccount:id,name,code,parent_id,type',
                'expenseAccount:id,name,code',
                'transaction:id,datetime',
            ])
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->when($selectedBankId, function (Builder $query) use ($selectedBankId, $cashIds): void {
                $query->where(function (Builder $subQuery) use ($selectedBankId, $cashIds): void {
                    $subQuery->where('payment_account_id', $selectedBankId);

                    if ($cashIds !== []) {
                        $subQuery->orWhereIn('payment_account_id', $cashIds);
                    }
                });
            })
            ->when($this->supportsProjectFilter() && $filters['project_id'], function (Builder $query) use ($filters): void {
                $query->whereHas('transaction', fn (Builder $transactionQuery): Builder => $transactionQuery->where('project_id', $filters['project_id']));
            })
            ->when($this->supportsPropertyFilter() && $filters['property_id'], function (Builder $query) use ($filters): void {
                $query->whereHas('transaction', fn (Builder $transactionQuery): Builder => $transactionQuery->where('property_id', $filters['property_id']));
            })
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        return $expenses->map(function (Expense $expense) use ($bankIds): array {
            $paymentAccountId = (int) $expense->payment_account_id;
            $isBankTransfer = in_array($paymentAccountId, $bankIds, true);

            return [
                'voucher_no' => $expense->expense_no ?: 'EXP-'.$expense->id,
                'particulars' => $expense->title ?: ($expense->expenseAccount?->name ?? 'Expense'),
                'date_label' => optional($expense->date)->format('d M Y'),
                'req_no' => $this->referenceLabel($expense->reference_type, $expense->reference_id),
                'taka' => $this->roundMoney($isBankTransfer ? 0 : (float) $expense->amount),
                'bank_transfer' => $this->roundMoney($isBankTransfer ? (float) $expense->amount : 0),
                'bank_name' => $isBankTransfer ? ($expense->paymentAccount?->name ?? '-') : '-',
                'notes' => $expense->notes,
            ];
        })->values()->all();
    }

    /**
     * @param  \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder  $query
     * @param  array<string, mixed>  $filters
     */
    protected function applyTransactionDimensionFilters(object $query, array $filters): void
    {
        if ($this->supportsProjectFilter() && ! empty($filters['project_id'])) {
            $query->where('transactions.project_id', $filters['project_id']);
        }

        if ($this->supportsPropertyFilter() && ! empty($filters['property_id'])) {
            $query->where('transactions.property_id', $filters['property_id']);
        }
    }

    protected function statementType(Carbon $from, Carbon $to): string
    {
        if ($from->isSameDay($to)) {
            return 'daily';
        }

        if (
            $from->isSameMonth($to)
            && $from->copy()->startOfMonth()->isSameDay($from)
            && $to->copy()->endOfMonth()->isSameDay($to)
        ) {
            return 'monthly';
        }

        if (
            $from->year === $to->year
            && $from->copy()->startOfYear()->isSameDay($from)
            && $to->copy()->endOfYear()->isSameDay($to)
        ) {
            return 'yearly';
        }

        return 'custom';
    }

    protected function periodLabel(Carbon $from, Carbon $to, string $statementType): string
    {
        return match ($statementType) {
            'daily' => $from->format('d M Y'),
            'monthly' => $from->format('F Y'),
            'yearly' => $from->format('Y'),
            default => $from->format('d M Y').' to '.$to->format('d M Y'),
        };
    }

    protected function fileLabel(Carbon $from, Carbon $to, string $statementType): string
    {
        return match ($statementType) {
            'daily' => 'daily-'.$from->format('Y-m-d'),
            'monthly' => 'monthly-'.$from->format('Y-m'),
            'yearly' => 'yearly-'.$from->format('Y'),
            default => $from->format('Y-m-d').'-to-'.$to->format('Y-m-d'),
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $bankRows
     * @param  array<int, array<string, mixed>>  $cashRows
     * @param  array<int, array<string, mixed>>  $expenseRows
     */
    protected function hasTransactions(array $bankRows, array $cashRows, array $expenseRows): bool
    {
        $bankActivity = collect($bankRows)->contains(function (array $row): bool {
            return abs((float) $row['deposit']) > 0.005
                || abs((float) $row['bank_transfer_in']) > 0.005
                || abs((float) $row['withdrawn']) > 0.005
                || abs((float) $row['bank_transfer_out']) > 0.005;
        });

        return $bankActivity || $cashRows !== [] || $expenseRows !== [];
    }

    protected function cashReferenceNo(Transaction|TransactionLine $transaction): string
    {
        if ($transaction->expense) {
            return $transaction->expense->expense_no ?: 'EXP-'.$transaction->id;
        }

        if ($transaction->reference_no) {
            return $transaction->reference_no;
        }

        $group = $transaction->type?->reportGroup();

        return match ($group) {
            \App\Enums\Accounts\ReportGroup::RECEIPT => 'COL-'.$transaction->id,
            \App\Enums\Accounts\ReportGroup::PAYMENT => 'PAY-'.$transaction->id,
            default => 'TXN-'.$transaction->id,
        };
    }

    /**
     * @param  array<int, string>  $counterparts
     */
    protected function cashParticulars(
        Transaction|TransactionLine $transaction,
        array $counterparts,
        float $bankTransfer,
        float $iouAdjustment,
        float $expenseAmount
    ): string {
        $group = $transaction->type?->reportGroup();

        $base = match (true) {
            (bool) $transaction->expense => $transaction->expense?->title ?: 'Cash expense',
            $group === \App\Enums\Accounts\ReportGroup::RECEIPT => $transaction->name ?: 'Cash collection',
            $group === \App\Enums\Accounts\ReportGroup::PAYMENT => $transaction->name ?: 'Cash payment',
            default => Str::headline((string) ($transaction->type?->value ?? 'journal')),
        };

        $descriptor = collect($counterparts)->filter()->implode(', ');

        if ($bankTransfer > 0) {
            $base .= ' (Bank transfer in)';
        } elseif ($bankTransfer < 0) {
            $base .= ' (Bank transfer out)';
        } elseif ($iouAdjustment > 0) {
            $base .= ' (IOU decrease)';
        } elseif ($iouAdjustment < 0) {
            $base .= ' (IOU increase)';
        } elseif ($expenseAmount > 0) {
            $base .= ' (Cash out)';
        }

        if ($descriptor !== '') {
            $base .= ' - '.$descriptor;
        }

        return $base;
    }

    protected function referenceLabel(?string $referenceType, mixed $referenceId): string
    {
        if (! $referenceType && ! $referenceId) {
            return '-';
        }

        // reference_type is sometimes a short slug ('project', 'supplier') and
        // sometimes a fully-qualified model class (PaymentSchedule::class, as
        // PostingContext passes it) — reduce the latter to its class basename
        // before headlining, or Str::headline() garbles the backslashes.
        $type = $referenceType && str_contains($referenceType, '\\')
            ? class_basename($referenceType)
            : $referenceType;

        $label = $type ? Str::headline(str_replace('_', ' ', $type)) : 'Ref';
        $idPart = $referenceId ? ' #'.$referenceId : '';

        return trim($label.$idPart);
    }

    /**
     * @return array<int, int>
     */
    protected function accountIdsForGroup(string $group): array
    {
        if (isset($this->groupAccountIds[$group])) {
            return $this->groupAccountIds[$group];
        }

        $subType = match ($group) {
            'cash' => 'cash',
            'bank' => 'bank',
            default => null,
        };

        if ($subType === null) {
            $this->groupAccountIds[$group] = [];

            return [];
        }

        $ids = $this->allAccounts()
            ->filter(fn (Account $account): bool => $account->sub_type === $subType)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        $this->groupAccountIds[$group] = $ids;

        return $ids;
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\Account>
     */
    protected function allAccounts(): Collection
    {
        if ($this->accounts instanceof Collection) {
            return $this->accounts;
        }

        $this->accounts = Account::query()
            ->orderBy('name')
            ->get(['id', 'parent_id', 'name', 'code', 'type', 'sub_type', 'is_active']);

        return $this->accounts;
    }

    protected function roundMoney(float $value): float
    {
        return round($value, 2);
    }
}
