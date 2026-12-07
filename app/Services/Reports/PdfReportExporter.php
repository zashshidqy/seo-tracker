<?php

namespace App\Services\Reports;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class PdfReportExporter
{
    /**
     * Render a timestamped PDF report with remote asset fetching disabled (SSRF-safe).
     *
     * @param  array<string, mixed>  $reportData
     */
    public function download(array $reportData): Response
    {
        $filename = 'seo-tracker-report-'.$reportData['generated_at']->format('Ymd-His').'.pdf';

        $pdf = Pdf::loadView('reports.pdf', [
            'report' => $reportData,
        ])
            ->setPaper('a4', 'landscape')
            ->setOption('isRemoteEnabled', false)
            ->setOption('isHtml5ParserEnabled', true);

        return $pdf->download($filename);
    }
}
