<?php

namespace App\Services\Reports\Projects;

use App\Enums\Accounts\TransactionType;
use App\Models\PaymentSchedule;
use App\Models\Project;
use App\Models\PropertySale;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Project Sales & Collection Report.
 *
 * Four views over one date range, in the standard report payload shape:
 *  - projects:    status, units sold / available, value, received, collected and due per project
 *  - collections: every customer payment received in the range
 *  - dues:        unpaid schedules that fall due on or before the end of the range
 *  - sales:       units sold or rented in the range
 *
 * Cancelled and deleted sales, and reversed payments, are left out everywhere.
 */
class SalesCollectionService
{
    public const VIEWS = [
        'projects'    => 'Projects',
        'collections' => 'Collections',
        'dues'        => 'Due',
        'sales'       => 'Sales',
    ];

    public const PERIODS = [
        'today'      => 'Today',
        'yesterday'  => 'Yesterday',
        'week'       => 'This week',
        'month'      => 'This month',
        'last_month' => 'Last month',
        'year'       => 'This year',
        'custom'     => 'Choose dates',
    ];

    public function build(array $filters): array
    {
        $filters = $this->normalise($filters);
        $view = $filters['view'];

        $rows = match ($view) {
            'collections' => $this->collectionRows($filters),
            'dues'        => $this->dueRows($filters),
            'sales'       => $this->saleRows($filters),
            default       => $this->projectRows($filters),
        };

        $title = [
            'projects'    => 'Project Sales & Collection',
            'collections' => 'Collections',
            'dues'        => 'Due Collection',
            'sales'       => 'Sales',
        ][$view];

        $columns = $this->columns($view);

        return [
            'title'   => $title,
            'slug'    => 'sales-collection',
            'columns' => $columns,
            'rows'    => $rows,
            'totals'  => collect($columns)->where('total', true)
                ->mapWithKeys(fn (array $column) => [$column['key'] => array_sum(array_column($rows, $column['key']))])
                ->all(),
            'meta'    => [
                'company_name' => config('app.name'),
                'report_title' => $title,
                'report_slug'  => 'sales-collection',
                'range_label'  => $view === 'dues' ? 'Due on or before '.$filters['to']->format('d M Y') : $this->rangeLabel($filters),
                'project'      => $filters['project_id'] ? Project::whereKey($filters['project_id'])->value('name') : 'All projects',
                'generated_at' => now()->format('d-M-Y h:i A'),
                'generated_by' => auth()->user()?->name ?? 'System',
                'file_name'    => str($title)->slug().'-'.$filters['from']->format('Ymd').'-'.$filters['to']->format('Ymd'),
            ],
        ];
    }

    /**
     * Headline figures for the range, over all projects or the chosen one.
     *
     * @return array{collected: float, payments: int, due: float, sold: int, value: float, received: float, remaining: float}
     */
    public function summary(array $filters): array
    {
        $filters = $this->normalise($filters);
        $collected = $this->collections($filters)->selectRaw('COALESCE(SUM(l.amount), 0) as amount, COUNT(*) as payments')->first();
        $sales = $this->sales($filters);
        $schedules = $this->schedules($filters)->selectRaw('COALESCE(SUM(ps.paid_amount), 0) as received, COALESCE(SUM(ps.due_amount), 0) as remaining')->first();

        return [
            'collected' => (float) $collected->amount,
            'payments'  => (int) $collected->payments,
            'due'       => (float) $this->dues($filters)->sum('ps.due_amount'),
            'sold'      => (int) $this->soldUnits($filters)->where('s.sale_type', 'sale')
                ->whereBetween('s.sale_date', [$filters['from']->toDateString(), $filters['to']->toDateString()])
                ->distinct()->count('u.unit_id'),
            'value'     => (float) $sales->sum('s.net_amount'),
            'received'  => (float) $schedules->received,
            'remaining' => (float) $schedules->remaining,
        ];
    }

    /**
     * Clean input from the page or an export link; bad values fall back to safe defaults.
     *
     * @return array{view: string, period: string, from: Carbon, to: Carbon, project_id: ?int}
     */
    public function normalise(array $filters): array
    {
        $period = $filters['period'] ?? 'month';
        $period = is_string($period) && isset(self::PERIODS[$period]) ? $period : 'month';
        $view = $filters['view'] ?? 'projects';
        $view = is_string($view) && isset(self::VIEWS[$view]) ? $view : 'projects';

        [$from, $to] = match ($period) {
            'today'      => [today(), today()],
            'yesterday'  => [today()->subDay(), today()->subDay()],
            // The working week in Bangladesh starts on Saturday or Sunday; Saturday covers both.
            'week'       => [today()->startOfWeek(Carbon::SATURDAY), today()->endOfWeek(Carbon::FRIDAY)],
            'month'      => [today()->startOfMonth(), today()->endOfMonth()],
            'last_month' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
            'year'       => [today()->startOfYear(), today()->endOfYear()],
            'custom'     => [$this->date($filters['from'] ?? null) ?? today()->startOfMonth(), $this->date($filters['to'] ?? null) ?? today()],
        };

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [
            'view'       => $view,
            'period'     => $period,
            'from'       => $from->copy()->startOfDay(),
            'to'         => $to->copy()->endOfDay(),
            'project_id' => is_numeric($filters['project_id'] ?? null) ? (int) $filters['project_id'] : null,
        ];
    }

    public function rangeLabel(array $filters): string
    {
        $filters = $filters['from'] instanceof Carbon ? $filters : $this->normalise($filters);
        $from = $filters['from']->format('d M Y');
        $to = $filters['to']->format('d M Y');

        return $from === $to ? $from : "{$from} – {$to}";
    }

    public function getProjects(): Collection
    {
        return Project::orderBy('name')->pluck('name', 'id');
    }

    // ── Views ────────────────────────────────────────────────────────────────

    private function projectRows(array $filters): array
    {
        $byProject = fn (Builder $query, string $select): Collection => $query
            ->groupBy('p.project_id')
            ->selectRaw("COALESCE(p.project_id, 0) as project_id, {$select}")
            ->get()->keyBy('project_id');

        $units = DB::table('property_units as pu')
            ->join('properties as p', 'p.id', '=', 'pu.property_id')
            ->whereNull('pu.deleted_at')->whereNull('p.deleted_at')
            ->groupBy('p.project_id')
            ->selectRaw('COALESCE(p.project_id, 0) as project_id, COUNT(*) as units')
            ->pluck('units', 'project_id');

        $taken = $byProject($this->soldUnits($filters),
            "COUNT(DISTINCT CASE WHEN s.sale_type = 'sale' THEN u.unit_id END) as sold,
             COUNT(DISTINCT CASE WHEN s.sale_type = 'rent' AND s.status = 'active' THEN u.unit_id END) as rented,
             COUNT(DISTINCT CASE WHEN s.sale_type = 'sale' OR s.status = 'active' THEN u.unit_id END) as taken");
        $values = $byProject($this->sales($filters), 'SUM(s.net_amount) as value');
        $paid = $byProject($this->schedules($filters), 'SUM(ps.paid_amount) as received, SUM(ps.due_amount) as remaining');
        $collected = $byProject($this->collections($filters), 'SUM(l.amount) as collected');
        $due = $byProject($this->dues($filters), 'SUM(ps.due_amount) as due');

        $projects = Project::query()
            ->when($filters['project_id'], fn ($query, $id) => $query->whereKey($id))
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'status', 'progress_pct', 'handover_date']);

        // Sales whose property belongs to no project still count, so the totals stay right.
        if (! $filters['project_id'] && $values->has(0)) {
            $projects->push((new Project)->forceFill(['id' => 0, 'name' => 'No project']));
        }

        return $projects->map(fn (Project $project): array => [
            'project_id' => $project->id,
            'name'       => $project->name,
            'status'     => $project->status?->label() ?? '—',
            'badge'      => $project->status?->badge() ?? 'bg-gray-100 text-gray-800',
            'progress'   => (int) $project->progress_pct,
            'handover'   => $project->handover_date?->format('d M Y') ?? '—',
            'units'      => (int) ($units[$project->id] ?? 0),
            'sold'       => (int) ($taken->get($project->id)->sold ?? 0),
            'rented'     => (int) ($taken->get($project->id)->rented ?? 0),
            'available'  => max(0, (int) ($units[$project->id] ?? 0) - (int) ($taken->get($project->id)->taken ?? 0)),
            'value'      => (float) ($values->get($project->id)->value ?? 0),
            'received'   => (float) ($paid->get($project->id)->received ?? 0),
            'remaining'  => (float) ($paid->get($project->id)->remaining ?? 0),
            'collected'  => (float) ($collected->get($project->id)->collected ?? 0),
            'due'        => (float) ($due->get($project->id)->due ?? 0),
        ])->all();
    }

    private function collectionRows(array $filters): array
    {
        $rows = $this->collections($filters)
            ->orderByDesc('t.datetime')->orderByDesc('t.id')
            ->get(['t.datetime', 't.method', 't.reference_no', 'l.amount', 'ps.id as schedule_id', 's.id as sale_id']);
        $sales = $this->saleDetails($rows->pluck('sale_id'));
        $schedules = $this->loadInChunks(PaymentSchedule::query(), $rows->pluck('schedule_id'));

        return $rows->map(fn (object $row): array => [
            'date'    => Carbon::parse($row->datetime)->format('d M Y'),
            'for'     => $schedules->get($row->schedule_id)?->label() ?? '—',
            'method'  => ucwords(str_replace('_', ' ', (string) $row->method)) ?: '—',
            'ref'     => $row->reference_no ?: '—',
            'amount'  => (float) $row->amount,
        ] + $this->saleColumns($sales->get($row->sale_id)))->all();
    }

    private function dueRows(array $filters): array
    {
        $rows = $this->dues($filters)->orderBy('ps.due_date')->orderBy('ps.id')->get(['ps.id', 's.id as sale_id']);
        $sales = $this->saleDetails($rows->pluck('sale_id'));
        $schedules = $this->loadInChunks(PaymentSchedule::query(), $rows->pluck('id'));

        return $rows->map(function (object $row) use ($sales, $schedules): array {
            $schedule = $schedules->get($row->id);
            $late = $schedule->due_date->lt(today()) ? (int) $schedule->due_date->diffInDays(today()) : 0;

            return [
                'date'   => $schedule->due_date->format('d M Y'),
                'for'    => $schedule->label(),
                'late'   => $late,
                'phone'  => $sales->get($row->sale_id)?->customer?->phone ?? '—',
                'amount' => (float) $schedule->due_amount,
            ] + $this->saleColumns($sales->get($row->sale_id));
        })->all();
    }

    private function saleRows(array $filters): array
    {
        $ids = $this->sales($filters)
            ->whereBetween('s.sale_date', [$filters['from']->toDateString(), $filters['to']->toDateString()])
            ->orderByDesc('s.sale_date')->orderByDesc('s.id')
            ->pluck('s.id');
        $sales = $this->saleDetails($ids);
        $paid = PaymentSchedule::query()
            ->whereIn('property_sale_id', $this->sales($filters)->select('s.id'))
            ->groupBy('property_sale_id')
            ->selectRaw('property_sale_id, SUM(paid_amount) as paid, SUM(due_amount) as due')
            ->toBase()->get()->keyBy('property_sale_id');

        return $ids->map(fn (int $id): array => [
            'date'     => $sales->get($id)->sale_date?->format('d M Y') ?? '—',
            'type'     => $sales->get($id)->isRent() ? 'Rent' : 'Sale',
            'value'    => (float) $sales->get($id)->net_amount,
            'received' => (float) ($paid->get($id)->paid ?? 0),
            'amount'   => (float) ($paid->get($id)->due ?? 0),
        ] + $this->saleColumns($sales->get($id)))->all();
    }

    private function columns(string $view): array
    {
        $column = fn (string $key, string $label, string $type = 'text', bool $total = false): array => [
            'key' => $key, 'label' => $label, 'type' => $type, 'total' => $total,
            'align' => $type === 'text' ? 'left' : 'right',
        ];
        $sale = [$column('client', 'Client'), $column('project', 'Project'), $column('unit', 'Unit')];

        return match ($view) {
            'collections' => [$column('date', 'Date'), ...$sale, $column('for', 'Payment For'), $column('method', 'Method'), $column('ref', 'Reference'), $column('amount', 'Amount', 'money', true)],
            'dues'        => [$column('date', 'Due Date'), ...$sale, $column('phone', 'Phone'), $column('for', 'Payment For'), $column('late', 'Days Late', 'number'), $column('amount', 'Due Amount', 'money', true)],
            'sales'       => [$column('date', 'Date'), ...$sale, $column('type', 'Type'), $column('value', 'Total Value', 'money', true), $column('received', 'Received', 'money', true), $column('amount', 'Remaining', 'money', true)],
            default       => [
                $column('name', 'Project'), $column('status', 'Status'), $column('progress', 'Progress %', 'number'), $column('handover', 'Handover'),
                $column('units', 'Units', 'number', true), $column('sold', 'Sold', 'number', true), $column('rented', 'Rented', 'number', true), $column('available', 'Available', 'number', true),
                $column('value', 'Total Value', 'money', true), $column('received', 'Received', 'money', true), $column('remaining', 'Remaining', 'money', true),
                $column('collected', 'Collected In Period', 'money', true), $column('due', 'Due By Period End', 'money', true),
            ],
        };
    }

    // ── Queries ──────────────────────────────────────────────────────────────
    // Aliases: s = property_sales, p = properties, ps = payment_schedules, t = transactions.

    private function sales(array $filters): Builder
    {
        return $this->onlyLiveSales(
            DB::table('property_sales as s')->leftJoin('properties as p', 'p.id', '=', 's.property_id'),
            $filters,
        );
    }

    private function schedules(array $filters): Builder
    {
        return $this->onlyLiveSales(
            DB::table('payment_schedules as ps')
                ->join('property_sales as s', 's.id', '=', 'ps.property_sale_id')
                ->leftJoin('properties as p', 'p.id', '=', 's.property_id'),
            $filters,
        );
    }

    private function dues(array $filters): Builder
    {
        return $this->schedules($filters)
            ->where('ps.status', '!=', 'paid')
            ->where('ps.due_amount', '>', 0)
            ->whereDate('ps.due_date', '<=', $filters['to']->toDateString());
    }

    /** Customer payments received in the range, one row per transaction. */
    private function collections(array $filters): Builder
    {
        $amounts = DB::table('transaction_lines')->groupBy('transaction_id')->selectRaw('transaction_id, SUM(debit) as amount');

        return $this->schedules($filters)
            ->join('transactions as t', fn ($join) => $join->on('t.reference_id', '=', 'ps.id')
                ->whereIn('t.reference_type', [PaymentSchedule::class, 'payment_schedule']))
            ->joinSub($amounts, 'l', 'l.transaction_id', '=', 't.id')
            ->whereNull('t.adjusted_at')
            ->where('t.type', '!=', TransactionType::REVERSE->value)
            ->whereBetween('t.datetime', [$filters['from'], $filters['to']]);
    }

    /** Every unit of every live sale; sales without unit lines use the sale's own unit. */
    private function soldUnits(array $filters): Builder
    {
        $units = DB::table('property_sale_units')->select('property_sale_id', 'property_unit_id as unit_id')
            ->union(DB::table('property_sales')->select('id as property_sale_id', 'property_unit_id as unit_id')
                ->whereNotIn('id', DB::table('property_sale_units')->select('property_sale_id')));

        return $this->sales($filters)
            ->joinSub($units, 'u', 'u.property_sale_id', '=', 's.id')
            ->whereNotNull('u.unit_id');
    }

    private function onlyLiveSales(Builder $query, array $filters): Builder
    {
        return $query
            ->whereNull('s.deleted_at')
            ->where('s.status', '!=', 'cancelled')
            ->where('s.payment_status', '!=', 'cancelled')
            ->when($filters['project_id'], fn (Builder $q, int $id) => $q->where('p.project_id', $id));
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function saleDetails(Collection $ids): Collection
    {
        return $this->loadInChunks(PropertySale::with(['customer:id,name,phone', 'property.project:id,name', 'propertyUnit:id,code,unit_number', 'saleUnits.propertyUnit:id,code,unit_number']), $ids);
    }

    private function loadInChunks(\Illuminate\Database\Eloquent\Builder $query, Collection $ids): Collection
    {
        return $ids->unique()->chunk(1000)
            ->flatMap(fn (Collection $chunk) => (clone $query)->whereKey($chunk->values()->all())->get())
            ->keyBy('id');
    }

    private function saleColumns(?PropertySale $sale): array
    {
        $units = $sale?->saleUnits->map(fn ($line) => $line->propertyUnit)->filter();
        $units = $units?->isNotEmpty() ? $units : collect([$sale?->propertyUnit])->filter();

        return [
            'client'  => $sale?->customer?->name ?? '—',
            'project' => $sale?->property?->project?->name ?? '—',
            'unit'    => $units->map(fn ($unit) => $unit->effective_code)->join(', ') ?: '—',
        ];
    }

    private function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
