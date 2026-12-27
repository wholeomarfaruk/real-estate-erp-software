<?php

namespace App\Http\Controllers\Admin\Accounts;

use App\Http\Controllers\Controller;
use App\Services\Accounts\AccountReportService;
use App\Services\Reports\TableReportFile;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AccountReportExportController extends Controller
{
    public function excel(string $report, Request $request, AccountReportService $reportService): Response
    {
        $this->authorizePermission('accounts.report.view');
        abort_unless($reportService->hasReport($report), 404, 'Report not found.');

        $payload = $reportService->build($report, $request->all());

        return TableReportFile::excel($payload);
    }

    public function pdf(string $report, Request $request, AccountReportService $reportService): Response
    {
        $this->authorizePermission('accounts.report.view');
        abort_unless($reportService->hasReport($report), 404, 'Report not found.');
        abort_unless($reportService->supportsPdfExport(), 404, 'PDF export is not available.');

        $payload = $reportService->build($report, $request->all());
        return TableReportFile::pdf($payload);
    }

    protected function authorizePermission(string $permission): void
    {
        abort_unless(auth()->user()?->can($permission), 403, 'Unauthorized action.');
    }
}
