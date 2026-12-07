<?php

namespace App\Services\Reports;

use App\Enums\AuditStatus;
use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Models\Article;
use App\Models\Audit;
use App\Models\SeoIssue;
use App\Models\User;
use App\Services\Google\OAuth\GscConnectionService;
use App\Services\Google\SearchConsole\GscPerformanceQueryService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class ReportDataService
{
    public const DEFAULT_SCOPE = 'combined';

    public const VALID_SCOPES = ['combined', 'seo_audit', 'seo_issues', 'gsc_performance'];

    public function __construct(
        private readonly GscConnectionService $connectionService,
        private readonly GscPerformanceQueryService $gscQueryService,
    ) {}

    /**
     * Assemble strictly separated Internal SEO Audit & GSC Performance report data matching active filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     generated_at: CarbonImmutable,
     *     generated_by: array{name: string, role: string},
     *     scope: string,
     *     filters: array{
     *         scope: string,
     *         start_date: ?string,
     *         end_date: ?string,
     *         issue_status: ?string,
     *         issue_severity: ?string,
     *         gsc_preset: GscDimensionPreset,
     *         gsc_report_type: GscReportType
     *     },
     *     seo_summary: array{
     *         active_articles: int,
     *         audits_in_scope: int,
     *         average_score: ?float,
     *         provisional_audits: int,
     *         issues_total: int,
     *         issues_by_severity: array<string, int>,
     *         disclaimer: string
     *     },
     *     article_audits: Collection<int, Audit>,
     *     seo_issues: Collection<int, SeoIssue>,
     *     gsc_report: array<string, mixed>
     * }
     */
    public function build(array $filters, ?User $actor = null, int $maxRows = 250): array
    {
        $rawScope = is_string($filters['scope'] ?? null) ? trim($filters['scope']) : '';
        $scope = in_array($rawScope, self::VALID_SCOPES, true)
            ? $rawScope
            : self::DEFAULT_SCOPE;

        $startDate = filled($filters['start_date'] ?? null) ? (string) $filters['start_date'] : null;
        $endDate = filled($filters['end_date'] ?? null) ? (string) $filters['end_date'] : null;

        $issueStatus = filled($filters['issue_status'] ?? null)
            ? IssueStatus::tryFrom((string) $filters['issue_status'])
            : null;

        $issueSeverity = filled($filters['issue_severity'] ?? null)
            ? IssueSeverity::tryFrom((string) $filters['issue_severity'])
            : null;

        $gscPreset = GscDimensionPreset::tryFrom((string) ($filters['gsc_preset'] ?? GscDimensionPreset::PagePerformance->value))
            ?? GscDimensionPreset::PagePerformance;

        $gscReportType = GscReportType::tryFrom((string) ($filters['gsc_report_type'] ?? GscReportType::Web->value))
            ?? GscReportType::Web;

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $startBoundary = $startDate !== null
            ? CarbonImmutable::createFromFormat('Y-m-d', $startDate, $timezone)->startOfDay()->utc()
            : null;
        $endBoundary = $endDate !== null
            ? CarbonImmutable::createFromFormat('Y-m-d', $endDate, $timezone)->endOfDay()->utc()
            : null;

        // 1. Internal SEO Audits (strictly separated from GSC)
        $auditsQuery = Audit::query()
            ->with('article:id,title,url,focus_keyword,is_active')
            ->when($startBoundary !== null, fn ($q) => $q->where('created_at', '>=', $startBoundary))
            ->when($endBoundary !== null, fn ($q) => $q->where('created_at', '<=', $endBoundary))
            ->latest('id');

        $articleAudits = (clone $auditsQuery)->limit($maxRows)->get();

        $scoredAudits = $articleAudits->filter(
            static fn (Audit $audit): bool => in_array($audit->status, [AuditStatus::Completed, AuditStatus::Partial], true)
                && $audit->seo_score !== null
        );

        $averageScore = $scoredAudits->isNotEmpty()
            ? round((float) $scoredAudits->avg('seo_score'), 1)
            : null;

        $provisionalCount = $scoredAudits->filter(
            static fn (Audit $audit): bool => $audit->isProvisional()
        )->count();

        // 2. Internal SEO Issues
        $issuesQuery = SeoIssue::query()
            ->with('audit.article:id,title,url')
            ->when($startBoundary !== null, fn ($q) => $q->where('created_at', '>=', $startBoundary))
            ->when($endBoundary !== null, fn ($q) => $q->where('created_at', '<=', $endBoundary))
            ->when($issueStatus !== null, fn ($q) => $q->where('status', $issueStatus->value))
            ->when($issueSeverity !== null, fn ($q) => $q->where('severity', $issueSeverity->value))
            ->latest('id');

        $seoIssues = (clone $issuesQuery)->limit($maxRows)->get();

        $severityCounts = [
            IssueSeverity::Critical->value => 0,
            IssueSeverity::High->value => 0,
            IssueSeverity::Medium->value => 0,
            IssueSeverity::Low->value => 0,
        ];

        foreach ($seoIssues as $issue) {
            $key = $issue->severity->value;
            if (array_key_exists($key, $severityCounts)) {
                $severityCounts[$key]++;
            }
        }

        // 3. Official Google Search Console Performance (honest states, never fake 0)
        $connection = $this->connectionService->activeConnection();
        $gscReport = $this->gscQueryService->getReport(
            connection: $connection,
            preset: $gscPreset,
            reportType: $gscReportType,
            startDate: $startDate,
            endDate: $endDate,
        );

        return [
            'generated_at' => CarbonImmutable::now($timezone),
            'generated_by' => [
                'name' => $actor?->name ?? 'System',
                'role' => $actor?->role->label() ?? 'System',
            ],
            'scope' => $scope,
            'filters' => [
                'scope' => $scope,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'issue_status' => $issueStatus?->value,
                'issue_severity' => $issueSeverity?->value,
                'gsc_preset' => $gscPreset,
                'gsc_report_type' => $gscReportType,
            ],
            'seo_summary' => [
                'active_articles' => Article::query()->where('is_active', true)->count(),
                'audits_in_scope' => $articleAudits->count(),
                'average_score' => $averageScore,
                'provisional_audits' => $provisionalCount,
                'issues_total' => $seoIssues->count(),
                'issues_by_severity' => $severityCounts,
                'disclaimer' => 'SEO Score adalah skor audit internal berbasis aturan (rule-based) dan BUKAN skor resmi Google atau prediksi peringkat pencarian.',
            ],
            'article_audits' => $articleAudits,
            'seo_issues' => $seoIssues,
            'gsc_report' => $gscReport,
        ];
    }
}
