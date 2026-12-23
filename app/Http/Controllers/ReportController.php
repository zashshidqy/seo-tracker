<?php

namespace App\Http\Controllers;

use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Enums\ReportPeriodType;
use App\Http\Requests\Reports\ReportFilterRequest;
use App\Services\ActivityLogger;
use App\Services\Reports\ExcelReportExporter;
use App\Services\Reports\PdfReportExporter;
use App\Services\Reports\ReportDataService;
use Carbon\CarbonImmutable;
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

        $filters = $request->normalizedFilters();
        $report = $this->reportDataService->build($filters, $request->user(), maxRows: 50);
        $period = $report['period'];

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $currentYear = (int) CarbonImmutable::now($timezone)->year;
        $availableYears = range($currentYear, max(2024, $currentYear - 4));

        $exportParams = array_filter([
            'period_type' => $period->type->value,
            'week' => $period->type === ReportPeriodType::Weekly ? $period->weekValue : null,
            'month' => $period->type === ReportPeriodType::Monthly ? $period->monthValue : null,
            'year' => $period->type === ReportPeriodType::Yearly ? $period->yearValue : null,
            'start_date' => $period->type === ReportPeriodType::Custom ? $period->startDate : null,
            'end_date' => $period->type === ReportPeriodType::Custom ? $period->endDate : null,
            'scope' => $report['scope'],
            'issue_status' => $report['filters']['issue_status'],
            'issue_severity' => $report['filters']['issue_severity'],
            'gsc_preset' => $report['filters']['gsc_preset']->value,
            'gsc_report_type' => $report['filters']['gsc_report_type']->value,
        ], static fn (mixed $v): bool => $v !== null && $v !== '');

        return view('reports.index', [
            'report' => $report,
            'period' => $period,
            'periodTypes' => ReportPeriodType::ordered(),
            'availableYears' => $availableYears,
            'maxDate' => CarbonImmutable::now($timezone)->toDateString(),
            'maxMonth' => CarbonImmutable::now($timezone)->format('Y-m'),
            'queryParams' => $exportParams,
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

        $report = $this->reportDataService->build($request->normalizedFilters(), $request->user(), maxRows: 200);

        $this->activityLogger->log(
            action: 'report.exported',
            actor: $request->user(),
            metadata: [
                'format' => 'pdf',
                'scope' => $report['scope'],
                'period_type' => $report['period']->type->value,
                'period_label' => $report['period']->label,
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

        $report = $this->reportDataService->build($request->normalizedFilters(), $request->user(), maxRows: 500);

        $this->activityLogger->log(
            action: 'report.exported',
            actor: $request->user(),
            metadata: [
                'format' => 'xlsx',
                'scope' => $report['scope'],
                'period_type' => $report['period']->type->value,
                'period_label' => $report['period']->label,
                'start_date' => $report['filters']['start_date'],
                'end_date' => $report['filters']['end_date'],
            ],
            ipAddress: $request->ip(),
        );

        return $this->excelExporter->download($report);
    }
}
