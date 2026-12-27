<?php

namespace App\Http\Controllers\Admin\Reports;

use App\Http\Controllers\Controller;
use App\Services\Reports\TableReportFile;
use App\Services\Reports\TableReportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TableReportExportController extends Controller
{
    public function __invoke(Request $request, string $category, string $report, string $format): Response
    {
        $config = config("reports.{$category}.reports.{$report}");
        abort_unless($config && is_subclass_of($config['service'] ?? '', TableReportService::class), 404, 'Report not found.');
        abort_unless($request->user()?->can($config['permission']), 403, 'Unauthorized action.');

        $table = app($config['service'])->build($report, $config['title'], $request->query());

        return $format === 'pdf' ? TableReportFile::pdf($table) : TableReportFile::excel($table);
    }
}
