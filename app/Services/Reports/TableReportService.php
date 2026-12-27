<?php

namespace App\Services\Reports;

use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Reports that are one table: the category's service only says which reports it has and builds
 * their rows. Page, dates, filters, Excel and PDF are shared.
 *
 * Titles, permissions and routes are in config/reports.php.
 */
abstract class TableReportService
{
    /**
     * Per report slug:
     *   build:   method of this service that returns ['columns' => …, 'rows' => …, 'footer' => …|null]
     *   filters: keys of filterOptions() the page shows
     *   dates:   true when the report is about a period
     *   from:    'year' starts the period at 1 January instead of the first of this month
     *
     * @return array<string, array{build: string, filters?: list<string>, dates?: bool, from?: string}>
     */
    abstract protected function definitions(): array;

    /** @return array{0: string, 1: array<int|string, string>} label and choices of a filter */
    abstract protected function filterOptions(string $filter): array;

    /** @return array{build: string, filters: list<string>, dates: bool, from: ?string} */
    public function definition(string $report): array
    {
        $definition = $this->definitions()[$report] ?? null;
        abort_unless($definition, 404, 'Report not found.');

        return $definition + ['filters' => [], 'dates' => false, 'from' => null];
    }

    /** @return array<string, array{0: string, 1: array<int|string, string>}> */
    public function filtersFor(string $report): array
    {
        return collect($this->definition($report)['filters'])->mapWithKeys(fn (string $filter): array => [$filter => $this->filterOptions($filter)])->all();
    }

    public function defaultFromDate(string $report): string
    {
        return ($this->definition($report)['from'] === 'year' ? now()->startOfYear() : now()->startOfMonth())->toDateString();
    }

    /**
     * @param  array<string, mixed>  $input  from_date, to_date and the report's own filters
     * @return array<string, mixed>
     */
    public function build(string $report, string $title, array $input): array
    {
        $definition = $this->definition($report);
        $from = $this->date($input['from_date'] ?? null, $this->defaultFromDate($report));
        $to = $this->date($input['to_date'] ?? null, now()->toDateString());

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $filters = ['from' => $from->startOfDay(), 'to' => $to->endOfDay()];
        $chosen = [];

        foreach ($this->filtersFor($report) as $filter => [, $choices]) {
            $value = $input[$filter] ?? null;
            // Anything that is not one of the choices is no filter.
            $filters[$filter] = is_scalar($value) && isset($choices[$value]) ? $value : null;
            $chosen[] = $filters[$filter] !== null ? $choices[$value] : null;
        }

        $period = $definition['dates'] ? $from->format('d M Y').' to '.$to->format('d M Y') : 'As of today, '.now()->format('d M Y');

        return $this->{$definition['build']}($filters) + [
            'title' => $title,
            'meta'  => [
                'company_name' => config('app.name'),
                'period_label' => implode(' · ', array_filter([$period, ...$chosen])),
                'file_name'    => Str::slug($title).'-'.($definition['dates'] ? $from->format('Ymd').'-'.$to->format('Ymd') : now()->format('Ymd')),
            ],
        ];
    }

    private function date(mixed $value, string $fallback): Carbon
    {
        try {
            return Carbon::parse(is_string($value) && $value !== '' ? $value : $fallback);
        } catch (\Throwable) {
            return Carbon::parse($fallback);
        }
    }

    // ── Building tables ──────────────────────────────────────────────────────

    /**
     * A table whose number columns are added up in the footer.
     *
     * @param  list<array<string, mixed>>  $rows     raw values; number columns hold int or float
     * @param  array<string, string>       $texts    key => heading
     * @param  array<string, string>       $numbers  key => heading, counts when the value is an int
     */
    protected function table(iterable $rows, array $texts, array $numbers = []): array
    {
        $rows = collect($rows)->values();
        $show = fn (int|float $value): string => is_int($value) ? number_format($value) : number_format($value, 2);
        $first = array_key_first($texts);

        return [
            'columns' => [
                ...collect($texts)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])->values(),
                ...collect($numbers)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label, 'align' => 'right'])->values(),
            ],
            'rows' => $rows->map(fn (array $row): array => array_map(
                fn (mixed $value): string => is_int($value) || is_float($value) ? $show($value) : (filled($value) ? (string) $value : '-'), $row,
            ))->all(),
            'footer' => $rows->isEmpty() ? null : [$first => 'Total'.($numbers === [] ? ': '.$rows->count() : '')]
                + collect($numbers)->map(fn (string $label, string $key): string => $show($rows->sum($key)))->all(),
        ];
    }

    protected function percent(int|float $part, int|float $whole): string
    {
        return $whole > 0 ? number_format($part * 100 / $whole, 1).'%' : '-';
    }
}
