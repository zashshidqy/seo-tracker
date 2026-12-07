<?php

namespace App\Http\Controllers;

use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Http\Requests\Reports\ReportFilterRequest;
use App\Services\ActivityLogger;
use App\Services\Reports\ExcelReportExporter;
use App\Services\Reports\PdfReportExporter;
use App\Services\Reports\ReportDataService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportDataService $reportDataService,
        private readonly PdfReportExporter $pdfExporter,
        private readonly ExcelReportExporter $excelExporter,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(ReportFilterRequest $request): View
    {
        Gate::authorize('view-reports');

        $validated = $request->validated();
        $report = $this->reportDataService->build($validated, $request->user(), maxRows: 50);

        return view('reports.index', [
            'report' => $report,
            'queryParams' => array_filter($validated, static fn (mixed $v): bool => $v !== null && $v !== ''),
            'scopes' => [
                'combined' => 'Gabungan (SEO Audit + Issues + GSC)',
                'seo_audit' => 'Audit SEO Internal Saja',
                'seo_issues' => 'Daftar SEO Issues Saja',
                'gsc_performance' => 'GSC Performance Saja',
            ],
            'issueStatuses' => IssueStatus::cases(),
            'issueSeverities' => IssueSeverity::cases(),
            'gscPresets' => GscDimensionPreset::cases(),
            'gscReportTypes' => GscReportType::cases(),
        ]);
    }

    public function exportPdf(ReportFilterRequest $request): Response
    {
        Gate::authorize('export-reports');

        $validated = $request->validated();
        $report = $this->reportDataService->build($validated, $request->user(), maxRows: 200);

        $this->activityLogger->log(
            action: 'report.exported',
            actor: $request->user(),
            metadata: [
                'format' => 'pdf',
                'scope' => $report['scope'],
                'start_date' => $report['filters']['start_date'],
                'end_date' => $report['filters']['end_date'],
            ],
            ipAddress: $request->ip(),
        );

        return $this->pdfExporter->download($report);
    }

    public function exportExcel(ReportFilterRequest $request): StreamedResponse
    {
        Gate::authorize('export-reports');

        $validated = $request->validated();
        $report = $this->reportDataService->build($validated, $request->user(), maxRows: 500);

        $this->activityLogger->log(
            action: 'report.exported',
            actor: $request->user(),
            metadata: [
                'format' => 'xlsx',
                'scope' => $report['scope'],
                'start_date' => $report['filters']['start_date'],
                'end_date' => $report['filters']['end_date'],
            ],
            ipAddress: $request->ip(),
        );

        return $this->excelExporter->download($report);
    }
}
