<?php

namespace App\Services\Accounts;

use App\Models\Account;
use App\Models\Customer;
use App\Models\Project;
use App\Models\PropertySale;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\TransactionLine;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AccountReportService
{
    /**
     * @var \Illuminate\Support\Collection<int, \App\Models\Account>|null
     */
    protected ?Collection $accounts = null;

    /**
     * @var array<string, array<int, int>>
     */
    protected array $groupAccountIds = [];

    public function __construct(private readonly LedgerReportBuilder $ledgerReports) {}

    /**
     * filters: which boxes the page shows besides the dates.
     * dates:   'range' (default), 'as_of' = only an end date, 'now' = today's position, no dates.
     * from:    'year' starts the range at 1 January instead of the first of this month.
     *
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        return [
            // Statements
            'profit-loss' => ['title' => 'Profit & Loss', 'filters' => ['project' => true]],
            'balance-sheet' => ['title' => 'Balance Sheet', 'filters' => [], 'dates' => 'as_of'],
            'trial-balance' => ['title' => 'Trial Balance', 'filters' => []],
            'cash-flow' => ['title' => 'Cash Flow (Receipts & Payments)', 'filters' => []],

            // Month and day wise
            'monthly-summary' => ['title' => 'Monthly Summary', 'filters' => ['project' => true], 'from' => 'year'],
            'monthly-expense' => ['title' => 'Monthly Expense', 'filters' => ['project' => true], 'from' => 'year'],
            'daily-summary' => ['title' => 'Daily Summary', 'filters' => ['account' => true, 'project' => true]],

            // Projects and expenses
            'expense' => ['title' => 'Expense Report', 'filters' => ['account' => true, 'project' => true]],
            'project-wise-expense' => ['title' => 'Project Wise Expense', 'filters' => ['account' => true, 'project' => true], 'from' => 'year'],
            'project-profit' => ['title' => 'Project Wise Profit & Loss', 'filters' => ['project' => true], 'from' => 'year'],

            // Money and ledgers
            'payment' => ['title' => 'Payment Report', 'filters' => ['account' => true, 'project' => true, 'supplier' => true]],
            'collection' => ['title' => 'Collection Report', 'filters' => ['account' => true, 'project' => true]],
            'cash-book' => ['title' => 'Cash Book', 'filters' => ['account' => true]],
            'bank-book' => ['title' => 'Bank Book', 'filters' => ['account' => true]],
            'account-ledger' => ['title' => 'Account Ledger', 'filters' => ['account' => true]],
            'asset' => ['title' => 'Assets Report', 'filters' => [], 'dates' => 'as_of'],
            'liability' => ['title' => 'Liability Report', 'filters' => [], 'dates' => 'as_of'],

            // Customers, suppliers and staff
            'customer-ledger' => ['title' => 'Customer Ledger', 'filters' => ['customer_name' => true], 'from' => 'year'],
            'customer-due' => ['title' => 'Customer Due (Aging)', 'filters' => ['project' => true, 'customer_name' => true], 'dates' => 'now'],
            'supplier-ledger' => ['title' => 'Supplier Ledger', 'filters' => ['supplier' => true], 'from' => 'year'],
            'supplier-due' => ['title' => 'Supplier Due (Aging)', 'filters' => ['supplier' => true], 'dates' => 'now'],
            'salary' => ['title' => 'Salary Report', 'filters' => []],
            'employee-advance' => ['title' => 'Employee Advance Due', 'filters' => [], 'dates' => 'now'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function definition(string $report): array
    {
        $definition = $this->definitions()[$report] ?? null;

        abort_unless($definition, 404, 'Report not found.');

        return $definition;
    }

    public function defaultFromDate(string $report): string
    {
        $yearly = ($this->definition($report)['from'] ?? null) === 'year';

        return ($yearly ? now()->startOfYear() : now()->startOfMonth())->toDateString();
    }

    public function hasReport(string $report): bool
    {
        return array_key_exists($report, $this->definitions());
    }

    public function supportsPdfExport(): bool
    {
        return class_exists(\Barryvdh\DomPDF\Facade\Pdf::class);
    }

    public function supportsExcelPackage(): bool
    {
        return class_exists(\Maatwebsite\Excel\Facades\Excel::class);
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\Account>
     */
    public function getAccounts(): Collection
    {
        return Account::query()
            ->where('is_active', true)
            ->orderBy('type')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'type']);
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
     * @return \Illuminate\Support\Collection<int, \App\Models\Supplier>
     */
    public function getSuppliers(): Collection
    {
        if (! class_exists(Supplier::class) || ! Schema::hasTable('suppliers')) {
            return collect();
        }

        return Supplier::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * @return \Illuminate\Support\Collection<int, string>
     */
    public function getCustomerNames(): Collection
    {
        return Customer::query()
            ->whereIn('id', PropertySale::query()->select('customer_id'))
            ->orderBy('name')
            ->pluck('name')
            ->filter()
            ->unique()
            ->values();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(string $report, array $filters): array
    {
        $definition = $this->definition($report);
        $normalized = $this->normalizeFilters($filters, $definition);

        // A box the page does not have must not filter through the export link either.
        foreach (['account' => 'account_id', 'project' => 'project_id', 'supplier' => 'supplier_id', 'customer_name' => 'customer_name'] as $filter => $key) {
            if (! ($definition['filters'][$filter] ?? false)) {
                $normalized[$key] = null;
            }
        }

        $ledger = $this->ledgerReports;
        $payload = match ($report) {
            'profit-loss'          => $ledger->profitLoss($normalized),
            'balance-sheet'        => $ledger->balanceSheet($normalized),
            'trial-balance'        => $ledger->trialBalance($normalized),
            'cash-flow'            => $ledger->cashFlow($normalized),
            'monthly-summary'      => $ledger->monthlySummary($normalized),
            'monthly-expense'      => $ledger->monthlyExpense($normalized),
            'daily-summary'        => $ledger->dailySummary($normalized),
            'expense'              => $ledger->expenses($normalized),
            'project-wise-expense' => $ledger->projectExpenses($normalized),
            'project-profit'       => $ledger->projectProfit($normalized),
            'payment'              => $ledger->moneyList('out', $normalized),
            'collection'           => $ledger->moneyList('in', $normalized),
            'asset'                => $ledger->groupBalances('asset', $normalized),
            'liability'            => $ledger->groupBalances('liability', $normalized),
            'customer-ledger'      => $ledger->customerLedger($normalized),
            'customer-due'         => $ledger->customerDue($normalized),
            'supplier-ledger'      => $ledger->supplierLedger($normalized),
            'supplier-due'         => $ledger->supplierDue($normalized),
            'salary'               => $ledger->salary($normalized),
            'employee-advance'     => $ledger->employeeAdvance($normalized),
            'cash-book'            => $this->buildCashBookReport($normalized),
            'bank-book'            => $this->buildBankBookReport($normalized),
            'account-ledger'       => $this->buildAccountLedgerReport($normalized),
        };

        return $payload + ['title' => $definition['title'], 'meta' => $this->meta($definition, $normalized)];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildBalanceSheetData(array $filters): array
    {
        $definition = $this->definition('balance-sheet');
        $normalized = ['project_id' => null] + $this->normalizeFilters($filters, $definition);

        return $this->ledgerReports->balanceSheetData($normalized) + ['meta' => $this->meta($definition, $normalized)];
    }

    /**
     * @return array<string, string>
     */
    protected function meta(array $definition, array $filters): array
    {
        $to = $filters['to']->format('d M Y');
        $project = $filters['project_id'] ? Project::query()->whereKey($filters['project_id'])->value('name') : null;

        $period = match ($definition['dates'] ?? 'range') {
            'as_of' => 'As of '.$to,
            'now'   => 'As of today, '.now()->format('d M Y'),
            default => $filters['from']->isSameDay($filters['to']) ? $to : $filters['from']->format('d M Y').' to '.$to,
        };

        return [
            'company_name' => config('app.name'),
            'from_date'    => $filters['from']->toDateString(),
            'to_date'      => $filters['to']->toDateString(),
            'period_label' => $period.($project ? ' · '.$project : ''),
            'file_name'    => Str::slug($definition['title']).'-'.collect([$filters['from'], $filters['to']])->map->format('Ymd')->unique()->implode('-'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{from:\Carbon\Carbon,to:\Carbon\Carbon,account_id:?int,project_id:?int,supplier_id:?int,customer_name:?string}
     */
    protected function normalizeFilters(array $filters, array $definition): array
    {
        $today = now();
        $from = $this->parseDate($filters['from_date'] ?? null, $today->copy()->startOfMonth()->toDateString());
        $to = $this->parseDate($filters['to_date'] ?? null, $today->copy()->toDateString());

        if (($definition['dates'] ?? 'range') !== 'range') {
            $from = $to->copy();
        } elseif ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $customerName = trim((string) ($filters['customer_name'] ?? ''));

        return [
            'from' => $from->startOfDay(),
            'to' => $to->startOfDay(),
            'account_id' => $this->nullableInt($filters['account_id'] ?? null),
            'project_id' => $this->nullableInt($filters['project_id'] ?? null),
            'supplier_id' => $this->nullableInt($filters['supplier_id'] ?? null),
            'customer_name' => $customerName !== '' ? $customerName : null,
        ];
    }

    /**
     * @param  array{from:\Carbon\Carbon,to:\Carbon\Carbon,account_id:?int,project_id:?int,supplier_id:?int,customer_name:?string}  $filters
     * @return array<string, mixed>
     */
    protected function buildCashBookReport(array $filters): array
    {
        $selectedIds = $this->selectedGroupedAccountIds('cash', $filters['account_id']);
        $lines = $this->bookLines($selectedIds, $filters);
        $runningBalance = $this->openingBalanceForAccounts($selectedIds, $filters);

        $rows = [];

        foreach ($lines as $line) {
            $runningBalance += (float) $line->debit - (float) $line->credit;

            $rows[] = [
                'date' => optional($line->datetime)->format('d M Y') ?: '-',
                'account' => $line->account?->name ?? '-',
                'reference' => $this->transactionReference($line),
                'particulars' => $this->lineParticulars($line, $selectedIds),
                'debit' => $this->money((float) $line->debit),
                'credit' => $this->money((float) $line->credit),
                'balance' => $this->money($runningBalance),
            ];
        }

        return [
            'columns' => [
                ['key' => 'date', 'label' => 'Date'],
                ['key' => 'account', 'label' => 'Account'],
                ['key' => 'reference', 'label' => 'Reference'],
                ['key' => 'particulars', 'label' => 'Particulars'],
                ['key' => 'debit', 'label' => 'Debit', 'align' => 'right'],
                ['key' => 'credit', 'label' => 'Credit', 'align' => 'right'],
                ['key' => 'balance', 'label' => 'Running Balance', 'align' => 'right'],
            ],
            'rows' => $rows,
            'footer' => [
                'date' => '',
                'account' => '',
                'reference' => '',
                'particulars' => 'Closing Balance',
                'debit' => '',
                'credit' => '',
                'balance' => $this->money($runningBalance),
            ],
        ];
    }

    /**
     * @param  array{from:\Carbon\Carbon,to:\Carbon\Carbon,account_id:?int,project_id:?int,supplier_id:?int,customer_name:?string}  $filters
     * @return array<string, mixed>
     */
    protected function buildBankBookReport(array $filters): array
    {
        $selectedIds = $this->selectedGroupedAccountIds('bank', $filters['account_id']);
        $lines = $this->bookLines($selectedIds, $filters);
        $runningBalance = $this->openingBalanceForAccounts($selectedIds, $filters);

        $rows = [];

        foreach ($lines as $line) {
            $runningBalance += (float) $line->debit - (float) $line->credit;

            $rows[] = [
                'date' => optional($line->datetime)->format('d M Y') ?: '-',
                'account' => $line->account?->name ?? '-',
                'reference' => $this->transactionReference($line),
                'particulars' => $this->lineParticulars($line, $selectedIds),
                'debit' => $this->money((float) $line->debit),
                'credit' => $this->money((float) $line->credit),
                'balance' => $this->money($runningBalance),
            ];
        }

        return [
            'columns' => [
                ['key' => 'date', 'label' => 'Date'],
                ['key' => 'account', 'label' => 'Account'],
                ['key' => 'reference', 'label' => 'Reference'],
                ['key' => 'particulars', 'label' => 'Particulars'],
                ['key' => 'debit', 'label' => 'Debit', 'align' => 'right'],
                ['key' => 'credit', 'label' => 'Credit', 'align' => 'right'],
                ['key' => 'balance', 'label' => 'Running Balance', 'align' => 'right'],
            ],
            'rows' => $rows,
            'footer' => [
                'date' => '',
                'account' => '',
                'reference' => '',
                'particulars' => 'Closing Balance',
                'debit' => '',
                'credit' => '',
                'balance' => $this->money($runningBalance),
            ],
        ];
    }

    /**
     * @param  array{from:\Carbon\Carbon,to:\Carbon\Carbon,account_id:?int,project_id:?int,supplier_id:?int,customer_name:?string}  $filters
     * @return array<string, mixed>
     */
    protected function buildAccountLedgerReport(array $filters): array
    {
        $lines = TransactionLine::query()
            ->with([
                'account:id,name,code',
                'transaction.expense:id,transaction_id,expense_no,title,reference_type,reference_id',
            ])
            ->when($filters['account_id'], fn (Builder $builder): Builder => $builder->where('transaction_lines.account_id', $filters['account_id']))
            ->whereHas('transaction', function (Builder $query) use ($filters): void {
                $query->whereDate('datetime', '>=', $filters['from']->toDateString())
                    ->whereDate('datetime', '<=', $filters['to']->toDateString());
            })
            ->join('transactions', 'transactions.id', '=', 'transaction_lines.transaction_id')
            ->orderBy('transaction_lines.account_id')
            ->orderBy('transactions.datetime')
            ->orderBy('transactions.id')
            ->select('transaction_lines.*')
            ->get();

        $openingBalances = $this->openingBalanceMapForLedger($filters);
        $runningBalances = $openingBalances;

        $rows = [];

        foreach ($lines as $line) {
            $accountId = (int) $line->account_id;
            $runningBalances[$accountId] = ($runningBalances[$accountId] ?? 0) + (float) $line->debit - (float) $line->credit;

            $rows[] = [
                'date' => optional($line->datetime)->format('d M Y') ?: '-',
                'account' => $this->accountLabel($line->account?->code, $line->account?->name),
                'reference' => $this->transactionReference($line),
                'type' => $line->type?->label() ?? Str::headline((string) $line->type),
                'description' => $this->lineParticulars($line),
                'debit' => $this->money((float) $line->debit),
                'credit' => $this->money((float) $line->credit),
                'balance' => $this->money((float) $runningBalances[$accountId]),
            ];
        }

        return [
            'columns' => [
                ['key' => 'date', 'label' => 'Date'],
                ['key' => 'account', 'label' => 'Account'],
                ['key' => 'reference', 'label' => 'Reference'],
                ['key' => 'type', 'label' => 'Type'],
                ['key' => 'description', 'label' => 'Description'],
                ['key' => 'debit', 'label' => 'Debit', 'align' => 'right'],
                ['key' => 'credit', 'label' => 'Credit', 'align' => 'right'],
                ['key' => 'balance', 'label' => 'Balance', 'align' => 'right'],
            ],
            'rows' => $rows,
            'footer' => [
                'date' => '',
                'account' => '',
                'reference' => '',
                'type' => '',
                'description' => 'Total',
                'debit' => $this->money((float) $lines->sum('debit')),
                'credit' => $this->money((float) $lines->sum('credit')),
                'balance' => '',
            ],
        ];
    }

    /**
     * @param  array<int, int>  $accountIds
     * @param  array{from:\Carbon\Carbon,to:\Carbon\Carbon,account_id:?int,project_id:?int,supplier_id:?int,customer_name:?string}  $filters
     * @return \Illuminate\Support\Collection<int, \App\Models\Transaction>
     */
    protected function bookLines(array $accountIds, array $filters): Collection
    {
        if ($accountIds === []) {
            return collect();
        }

        // Per-account movements now live in transaction_lines. Each line carries its
        // own debit/credit + account; the parent transaction supplies date / type /
        // name / reference_no directly (proxied via TransactionLine accessors) and
        // the expense relation for expense-sourced lines. Callers read $line->debit,
        // $line->credit, $line->account, $line->datetime and $line->expense.
        return TransactionLine::query()
            ->with([
                'account:id,name,code',
                'transaction.expense:id,transaction_id,expense_no,title,reference_type,reference_id',
            ])
            ->whereIn('account_id', $accountIds)
            ->whereHas('transaction', function (Builder $query) use ($filters): void {
                $query->whereDate('datetime', '>=', $filters['from']->toDateString())
                    ->whereDate('datetime', '<=', $filters['to']->toDateString());
            })
            ->join('transactions', 'transactions.id', '=', 'transaction_lines.transaction_id')
            ->orderBy('transactions.datetime')
            ->orderBy('transactions.id')
            ->select('transaction_lines.*')
            ->get();
    }

    /**
     * @param  array<int, int>  $accountIds
     * @param  array{from:\Carbon\Carbon,to:\Carbon\Carbon,account_id:?int,project_id:?int,supplier_id:?int,customer_name:?string}  $filters
     */
    protected function openingBalanceForAccounts(array $accountIds, array $filters): float
    {
        if ($accountIds === [] || ! $filters['from']) {
            return 0.0;
        }

        return round((float) (DB::table('transaction_lines as tl')
            ->join('transactions as t', 't.id', '=', 'tl.transaction_id')
            ->whereIn('tl.account_id', $accountIds)
            ->whereDate('t.datetime', '<', $filters['from']->toDateString())
            ->selectRaw('COALESCE(SUM(tl.debit - tl.credit), 0) as balance')
            ->value('balance') ?? 0), 2);
    }

    /**
     * @param  array{from:\Carbon\Carbon,to:\Carbon\Carbon,account_id:?int,project_id:?int,supplier_id:?int,customer_name:?string}  $filters
     * @return array<int, float>
     */
    protected function openingBalanceMapForLedger(array $filters): array
    {
        $query = DB::table('transaction_lines as tl')
            ->join('transactions as t', 't.id', '=', 'tl.transaction_id')
            ->selectRaw('tl.account_id, COALESCE(SUM(tl.debit - tl.credit), 0) as balance')
            ->whereDate('t.datetime', '<', $filters['from']->toDateString())
            ->whereNotNull('tl.account_id');

        if ($filters['account_id']) {
            $query->where('tl.account_id', $filters['account_id']);
        }

        return $query->groupBy('tl.account_id')
            ->pluck('balance', 'tl.account_id')
            ->map(fn (mixed $balance): float => round((float) $balance, 2))
            ->all();
    }

    protected function lineParticulars(Transaction|TransactionLine $line, array $selectedAccountIds = []): string
    {
        if ($line->expense) {
            return collect([$line->expense->title, $line->notes])->filter()->implode(' — ') ?: 'Expense';
        }

        // Payer/payee name now lives directly on the transaction header (name
        // column) rather than a separate Payment/AccountCollection sub-record.
        return collect([$line->notes, $line->name])->filter()->implode(' — ')
            ?: ($line->type?->label() ?? '-');
    }

    protected function transactionReference(Transaction|TransactionLine|null $transaction): string
    {
        if (! $transaction) {
            return '-';
        }

        if ($transaction->expense) {
            return $this->entryReference($transaction->expense->expense_no, $transaction->expense->reference_type ?? null, $transaction->expense->reference_id ?? null);
        }

        // The transaction header carries its own reference_no (cheque no / txn
        // id) alongside the polymorphic reference_type/reference_id — prefer
        // the explicit document number when present, same as entryReference().
        return $this->entryReference($transaction->reference_no, $transaction->reference_type, $transaction->reference_id);
    }

    protected function entryReference(?string $documentNo, ?string $referenceType, mixed $referenceId): string
    {
        $parts = collect([
            $documentNo ?: null,
            $this->referenceLabel($referenceType, $referenceId, false),
        ])->filter();

        return $parts->isEmpty() ? '-' : $parts->implode(' / ');
    }

    protected function referenceLabel(?string $referenceType, mixed $referenceId, bool $fallbackDash = true): string
    {
        if (! $referenceType && ! $referenceId) {
            return $fallbackDash ? '-' : '';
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

    protected function money(float $value): string
    {
        return number_format($value, 2);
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

    protected function accountLabel(mixed $code, mixed $name): string
    {
        $resolvedName = trim((string) ($name ?? ''));
        $resolvedCode = trim((string) ($code ?? ''));

        if ($resolvedCode === '') {
            return $resolvedName !== '' ? $resolvedName : '-';
        }

        return trim($resolvedCode.' - '.$resolvedName);
    }

    /**
     * @return array<int, int>
     */
    protected function selectedGroupedAccountIds(string $group, ?int $selectedAccountId): array
    {
        $groupIds = $this->accountIdsForGroup($group);

        if (! $selectedAccountId) {
            return $groupIds;
        }

        return in_array($selectedAccountId, $groupIds, true) ? [$selectedAccountId] : [];
    }

    /**
     * @return array<int, int>
     */
    protected function accountIdsForGroup(string $group): array
    {
        // Accounts made by hand often have only a type; mobile and wallet money belongs with the bank.
        $kinds = $group === 'cash' ? ['cash'] : ['bank', 'mfs', 'wallet'];

        return $this->groupAccountIds[$group] ??= $this->allAccounts()
            ->filter(function (Account $account) use ($kinds): bool {
                $known = in_array($account->sub_type, ['cash', 'bank', 'mfs', 'wallet'], true);

                return in_array($known ? $account->sub_type : $account->type?->value, $kinds, true);
            })
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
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
}
