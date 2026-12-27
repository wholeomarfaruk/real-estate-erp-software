<?php

namespace App\Livewire\Admin\Reports;

use App\Services\Reports\TableReportService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The page of every report built by a TableReportService. */
#[Layout('layouts.admin.admin')]
class TableReport extends Component
{
    #[Locked]
    public string $category = '';

    #[Locked]
    public string $report = '';

    /** @var array<string, mixed> */
    public array $filters = [];

    public function mount(string $category, string $report): void
    {
        $this->category = $category;
        $this->report = $report;
        $this->resetFilters();
    }

    public function resetFilters(): void
    {
        $this->filters = ['from_date' => $this->service()->defaultFromDate($this->report), 'to_date' => now()->toDateString()];
    }

    public function applyFilters(): void
    {
        //
    }

    public function render(): View
    {
        $config = $this->config();
        $service = $this->service();
        abort_unless(auth()->user()?->can($config['permission']), 403, 'Unauthorized action.');

        $link = fn (string $format): string => route('admin.reports.table.export', [
            'category' => $this->category, 'report' => $this->report, 'format' => $format,
        ] + array_filter($this->filters, filled(...)));

        return view('livewire.admin.reports.table-report', [
            'definition' => $service->definition($this->report),
            'choices'    => $service->filtersFor($this->report),
            'table'      => $service->build($this->report, $config['title'], $this->filters),
            'excelUrl'   => $link('excel'),
            'pdfUrl'     => $link('pdf'),
        ]);
    }

    private function config(): array
    {
        return config("reports.{$this->category}.reports.{$this->report}") ?? abort(404);
    }

    private function service(): TableReportService
    {
        return app($this->config()['service']);
    }
}
