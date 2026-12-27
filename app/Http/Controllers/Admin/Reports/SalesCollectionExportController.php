<?php

namespace App\Http\Controllers\Admin\Reports;

use App\Http\Controllers\Controller;
use App\Services\Reports\Projects\SalesCollectionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SalesCollectionExportController extends Controller
{
    public function __invoke(Request $request, SalesCollectionService $service, string $format): Response
    {
        $report = $service->build($request->only(['view', 'period', 'from', 'to', 'project_id']));
        $fileName = $report['meta']['file_name'];

        return match ($format) {
            'pdf'   => Pdf::loadView('pdf.reports.projects.sales-collection', ['report' => $report, 'format' => 'pdf'])
                ->setPaper('a4', 'landscape')->download($fileName.'.pdf'),
            'excel' => response(view('pdf.reports.projects.sales-collection-excel', ['report' => $report])->render(), 200, [
                'Content-Type'        => 'application/vnd.ms-excel; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.$fileName.'.xls"',
            ]),
            default => response()->view('pdf.reports.projects.sales-collection', ['report' => $report, 'format' => 'print']),
        };
    }
}
