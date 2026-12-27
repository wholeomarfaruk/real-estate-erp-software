<?php

namespace App\Livewire\Admin\Dashboard;

use App\Services\Reports\ChairmanOverviewService;
use App\Services\Reports\Projects\SalesCollectionService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Sales, collection, projects and cash at a glance. Each part shows only if the user may open the report behind it.
 */
class ChairmanOverview extends Component
{
    private const REPORTS = [
        ['Project sales & collection', 'admin.reports.projects.sales-collection', 'reports.finance.company-overview.view'],
        ['Daily cash & bank', 'admin.reports.finance.daily-statement', 'reports.finance.daily-statement.view'],
        ['Company overview', 'admin.reports.finance.company-overview', 'reports.finance.company-overview.view'],
        ['All clients', 'admin.reports.sales.all-client-statement', 'reports.sales.all-client-statement.view'],
        ['Properties & units', 'admin.reports.projects.property-list', 'reports.projects.property-list.view'],
        ['Stock', 'admin.reports.inventory.stocks-report', 'reports.inventory.stocks-report.view'],
    ];

    public function render(ChairmanOverviewService $overview, SalesCollectionService $sales): View
    {
        $user = auth()->user();
        $canSales = (bool) $user?->can('reports.finance.company-overview.view');
        $canCash = (bool) $user?->can('reports.finance.daily-statement.view');

        return view('livewire.admin.dashboard.chairman-overview', [
            'canSales'       => $canSales,
            'today'          => $canSales ? $sales->summary(['period' => 'today']) : null,
            'month'          => $canSales ? $sales->summary(['period' => 'month']) : null,
            'projects'       => $canSales ? $sales->build(['view' => 'projects', 'period' => 'month'])['rows'] : [],
            'cashFlow'       => $canCash ? $overview->cashFlow() : [],
            'overdueClients' => $user?->can('reports.sales.overdue-client-statement.view') ? $overview->overdueClients() : collect(),
            'reports'        => array_filter(self::REPORTS, fn (array $report): bool => (bool) $user?->can($report[2])),
        ]);
    }
}
