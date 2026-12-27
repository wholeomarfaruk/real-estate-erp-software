<?php

namespace App\Livewire\Admin\Reports\Projects;

use App\Livewire\Admin\Reports\Concerns\InteractsWithReportsAccess;
use App\Services\Reports\Projects\SalesCollectionService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class SalesCollection extends Component
{
    use InteractsWithReportsAccess;

    private const PAGE = 50;

    #[Url]
    public string $view = 'projects';

    #[Url]
    public string $period = 'month';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url(as: 'project')]
    public string $projectId = '';

    public int $limit = self::PAGE;

    public function updated(string $property): void
    {
        if ($property === 'period' && $this->period === 'custom' && $this->from === '') {
            $this->from = today()->startOfMonth()->toDateString();
            $this->to = today()->toDateString();
        }

        if ($property !== 'limit') {
            $this->limit = self::PAGE;
        }
    }

    public function openProject(int $projectId): void
    {
        $this->projectId = (string) $projectId;
        $this->view = 'collections';
        $this->limit = self::PAGE;
    }

    public function showMore(): void
    {
        $this->limit += self::PAGE;
    }

    public function render(SalesCollectionService $service): View
    {
        $this->authorizePermission('reports.finance.company-overview.view');

        $filters = [
            'view' => $this->view, 'period' => $this->period, 'from' => $this->from, 'to' => $this->to, 'project_id' => $this->projectId,
        ];

        return view('livewire.admin.reports.projects.sales-collection', [
            'report'     => $service->build($filters),
            'summary'    => $service->summary($filters),
            'rangeLabel' => $service->rangeLabel($service->normalise($filters)),
            'dueUntil'   => $service->normalise($filters)['to'],
            'projects'   => $service->getProjects(),
            'exportUrl'  => fn (string $format): string => route('admin.reports.projects.sales-collection.export', ['format' => $format] + array_filter($filters)),
        ])->layout('layouts.admin.admin');
    }
}
