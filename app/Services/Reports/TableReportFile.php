<?php

namespace App\Services\Reports;

use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** Excel and PDF of a table report: ['title', 'meta', 'columns', 'rows', 'footer']. */
final class TableReportFile
{
    public static function excel(array $report): Response
    {
        return response(view('admin.accounts.reports.exports.account-report-excel', ['report' => $report])->render(), 200, [
            'Content-Type'        => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$report['meta']['file_name'].'.xls"',
        ]);
    }

    public static function pdf(array $report): Response
    {
        $columns = count($report['columns']);

        return Pdf::loadView('admin.accounts.reports.exports.account-report-pdf', ['report' => $report])
            ->setPaper($columns > 9 ? 'a3' : 'a4', $columns > 5 ? 'landscape' : 'portrait')
            ->download($report['meta']['file_name'].'.pdf');
    }
}
