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
use App\Services\Tenancy\TenantContextService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class ReportDataService
{
    public const DEFAULT_SCOPE = 'combined';

    public const VALID_SCOPES = ['combined', 'seo_audit', 'seo_issues', 'gsc_performance'];

    public function __construct(
        private readonly GscConnectionService $connectionService,
        private readonly GscPerformanceQueryService $gscQueryService,
        private readonly ReportPeriodResolver $periodResolver,
    ) {}

    /**
     * Assemble strictly separated Internal SEO Audit & GSC Performance report data matching active period and filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(array $filters, ?User $actor = null, int $maxRows = 250): array
    {
        $rawScope = is_string($filters['scope'] ?? null) ? trim($filters['scope']) : '';
        $scope = in_array($rawScope, self::VALID_SCOPES, true)
            ? $rawScope
            : self::DEFAULT_SCOPE;

        $period = $this->periodResolver->resolve($filters);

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

        $timezone = $period->timezone;
        $activeCompany = $actor !== null ? app(TenantContextService::class)->resolveActiveCompany($actor) : null;

        // 1. Internal SEO Audits strictly bounded by active period & active company
        $auditsBaseQuery = Audit::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->where('created_at', '>=', $period->startBoundaryUtc)
            ->where('created_at', '<=', $period->endBoundaryUtc);

        $periodAuditsForStats = (clone $auditsBaseQuery)
            ->select(['id', 'article_id', 'status', 'seo_score', 'coverage_pct', 'created_at'])
            ->get();

        $articleAudits = (clone $auditsBaseQuery)
            ->with('article:id,title,url,focus_keyword,is_active')
            ->latest('id')
            ->limit($maxRows)
            ->get();

        $currentAuditStats = $this->summarizeAudits($periodAuditsForStats);

        // 2. Internal SEO Issues strictly bounded by active period + optional status/severity filter
        $issuesBaseQuery = SeoIssue::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->where('created_at', '>=', $period->startBoundaryUtc)
            ->where('created_at', '<=', $period->endBoundaryUtc)
            ->when($issueStatus !== null, fn ($q) => $q->where('status', $issueStatus->value))
            ->when($issueSeverity !== null, fn ($q) => $q->where('severity', $issueSeverity->value));

        $periodIssuesForStats = (clone $issuesBaseQuery)
            ->select(['id', 'severity', 'status', 'created_at'])
            ->get();

        $seoIssues = (clone $issuesBaseQuery)
            ->with('audit.article:id,title,url')
            ->latest('id')
            ->limit($maxRows)
            ->get();

        $severityCounts = [
            IssueSeverity::Critical->value => 0,
            IssueSeverity::High->value => 0,
            IssueSeverity::Medium->value => 0,
            IssueSeverity::Low->value => 0,
        ];

        foreach ($periodIssuesForStats as $issue) {
            $key = $issue->severity->value;
            if (array_key_exists($key, $severityCounts)) {
                $severityCounts[$key]++;
            }
        }

        // 3. Honest Previous-Period Comparison (never fabricated when prior data is missing)
        $previousAuditsForStats = Audit::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->where('created_at', '>=', $period->previousStartBoundaryUtc)
            ->where('created_at', '<=', $period->previousEndBoundaryUtc)
            ->select(['id', 'article_id', 'status', 'seo_score', 'coverage_pct'])
            ->get();

        $previousIssuesCount = SeoIssue::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->where('created_at', '>=', $period->previousStartBoundaryUtc)
            ->where('created_at', '<=', $period->previousEndBoundaryUtc)
            ->when($issueStatus !== null, fn ($q) => $q->where('status', $issueStatus->value))
            ->when($issueSeverity !== null, fn ($q) => $q->where('severity', $issueSeverity->value))
            ->count();

        $previousAuditStats = $this->summarizeAudits($previousAuditsForStats);
        $comparison = $this->buildComparison(
            period: $period,
            currentAudits: $currentAuditStats,
            previousAudits: $previousAuditStats,
            currentIssues: $periodIssuesForStats->count(),
            previousIssues: $previousIssuesCount,
        );

        // 4. Period Trend Chart Data (daily or monthly buckets strictly within active period)
        $trendChart = $this->buildTrendChart(
            period: $period,
            audits: $periodAuditsForStats,
            issues: $periodIssuesForStats,
        );

        // 5. Official Google Search Console Performance (honest states, bounded by active period)
        $connection = $this->connectionService->activeConnection();
        $gscReport = $this->gscQueryService->getReport(
            connection: $connection,
            preset: $gscPreset,
            reportType: $gscReportType,
            startDate: $period->startDate,
            endDate: $period->endDate,
        );

        return [
            'generated_at' => CarbonImmutable::now($timezone),
            'generated_by' => [
                'name' => $actor?->name ?? 'System',
                'role' => $actor?->role->label() ?? 'System',
            ],
            'scope' => $scope,
            'period' => $period,
            'report_title' => $period->title,
            'filters' => [
                'period_type' => $period->type->value,
                'week' => $period->weekValue,
                'month' => $period->monthValue,
                'year' => $period->yearValue,
                'scope' => $scope,
                'start_date' => $period->startDate,
                'end_date' => $period->endDate,
                'issue_status' => $issueStatus?->value,
                'issue_severity' => $issueSeverity?->value,
                'gsc_preset' => $gscPreset,
                'gsc_report_type' => $gscReportType,
            ],
            'seo_summary' => [
                'active_articles' => Article::query()->publishedPosts()->count(),
                'articles_audited' => $currentAuditStats['articles_audited'],
                'audits_in_scope' => $currentAuditStats['total'],
                'average_score' => $currentAuditStats['average_score'],
                'provisional_audits' => $currentAuditStats['provisional'],
                'status_distribution' => $currentAuditStats['status_distribution'],
                'issues_total' => $periodIssuesForStats->count(),
                'issues_by_severity' => $severityCounts,
                'disclaimer' => 'SEO Score adalah skor audit internal berbasis aturan (rule-based) dan BUKAN skor resmi Google atau prediksi peringkat pencarian.',
            ],
            'comparison' => $comparison,
            'trend_chart' => $trendChart,
            'article_audits' => $articleAudits,
            'seo_issues' => $seoIssues,
            'gsc_report' => $gscReport,
        ];
    }

    /**
     * @param  Collection<int, Audit>  $audits
     * @return array{
     *     total: int,
     *     articles_audited: int,
     *     average_score: ?float,
     *     provisional: int,
     *     status_distribution: array<string, int>
     * }
     */
    private function summarizeAudits(Collection $audits): array
    {
        $statusDistribution = [];
        foreach (AuditStatus::cases() as $statusCase) {
            $statusDistribution[$statusCase->value] = 0;
        }

        foreach ($audits as $audit) {
            $key = $audit->status->value;
            if (array_key_exists($key, $statusDistribution)) {
                $statusDistribution[$key]++;
            }
        }

        $scoredAudits = $audits->filter(
            static fn (Audit $audit): bool => in_array($audit->status, [AuditStatus::Completed, AuditStatus::Partial], true)
                && $audit->seo_score !== null
        );

        $averageScore = $scoredAudits->isNotEmpty()
            ? round((float) $scoredAudits->avg('seo_score'), 1)
            : null;

        $provisionalCount = $scoredAudits->filter(
            static fn (Audit $audit): bool => $audit->isProvisional()
        )->count();

        return [
            'total' => $audits->count(),
            'articles_audited' => $audits->pluck('article_id')->filter()->unique()->count(),
            'average_score' => $averageScore,
            'provisional' => $provisionalCount,
            'status_distribution' => $statusDistribution,
        ];
    }

    /**
     * @param  array{total: int, articles_audited: int, average_score: ?float, provisional: int, status_distribution: array<string, int>}  $currentAudits
     * @param  array{total: int, articles_audited: int, average_score: ?float, provisional: int, status_distribution: array<string, int>}  $previousAudits
     * @return array<string, mixed>
     */
    private function buildComparison(
        ReportPeriod $period,
        array $currentAudits,
        array $previousAudits,
        int $currentIssues,
        int $previousIssues,
    ): array {
        $hasPreviousAudits = $previousAudits['total'] > 0;
        $hasPreviousIssues = $previousIssues > 0;
        $hasPreviousScore = $previousAudits['average_score'] !== null && $currentAudits['average_score'] !== null;

        return [
            'previous_label' => $period->previousLabel,
            'previous_range' => $period->previousStartDate.' s.d. '.$period->previousEndDate,
            'has_previous_data' => $hasPreviousAudits || $hasPreviousIssues,
            'previous_audits' => $previousAudits['total'],
            'previous_articles_audited' => $previousAudits['articles_audited'],
            'previous_average_score' => $previousAudits['average_score'],
            'previous_issues' => $previousIssues,
            'audits_delta' => $hasPreviousAudits ? ($currentAudits['total'] - $previousAudits['total']) : null,
            'audits_pct_change' => $hasPreviousAudits
                ? round((($currentAudits['total'] - $previousAudits['total']) / $previousAudits['total']) * 100, 1)
                : null,
            'articles_audited_delta' => $previousAudits['articles_audited'] > 0
                ? ($currentAudits['articles_audited'] - $previousAudits['articles_audited'])
                : null,
            'score_delta' => $hasPreviousScore
                ? round((float) $currentAudits['average_score'] - (float) $previousAudits['average_score'], 1)
                : null,
            'issues_delta' => $hasPreviousIssues ? ($currentIssues - $previousIssues) : null,
            'issues_pct_change' => $hasPreviousIssues
                ? round((($currentIssues - $previousIssues) / $previousIssues) * 100, 1)
                : null,
        ];
    }

    /**
     * @param  Collection<int, Audit>  $audits
     * @param  Collection<int, SeoIssue>  $issues
     * @return array<string, mixed>
     */
    private function buildTrendChart(ReportPeriod $period, Collection $audits, Collection $issues): array
    {
        $timezone = $period->timezone;
        $mode = $period->bucketMode;

        $start = CarbonImmutable::createFromFormat('Y-m-d', $period->startDate, $timezone)->startOfDay();
        $end = CarbonImmutable::createFromFormat('Y-m-d', $period->endDate, $timezone)->startOfDay();

        $buckets = [];

        if ($mode === 'monthly') {
            $cursor = $start->startOfMonth();
            $endMonth = $end->startOfMonth();
            while ($cursor->lessThanOrEqualTo($endMonth)) {
                $key = $cursor->format('Y-m');
                $buckets[$key] = [
                    'label' => ReportPeriodResolver::shortMonthName($cursor->month).' '.$cursor->year,
                    'audits' => 0,
                    'articles' => [],
                    'scores' => [],
                    'issues' => 0,
                ];
                $cursor = $cursor->addMonthNoOverflow();
            }
        } else {
            $cursor = $start;
            while ($cursor->lessThanOrEqualTo($end)) {
                $key = $cursor->toDateString();
                $buckets[$key] = [
                    'label' => $cursor->day.' '.ReportPeriodResolver::shortMonthName($cursor->month),
                    'audits' => 0,
                    'articles' => [],
                    'scores' => [],
                    'issues' => 0,
                ];
                $cursor = $cursor->addDay();
            }
        }

        foreach ($audits as $audit) {
            if ($audit->created_at === null) {
                continue;
            }
            $local = $audit->created_at->timezone($timezone);
            $key = $mode === 'monthly' ? $local->format('Y-m') : $local->toDateString();
            if (! isset($buckets[$key])) {
                continue;
            }
            $buckets[$key]['audits']++;
            if ($audit->article_id !== null) {
                $buckets[$key]['articles'][$audit->article_id] = true;
            }
            if (in_array($audit->status, [AuditStatus::Completed, AuditStatus::Partial], true) && $audit->seo_score !== null) {
                $buckets[$key]['scores'][] = (float) $audit->seo_score;
            }
        }

        foreach ($issues as $issue) {
            if ($issue->created_at === null) {
                continue;
            }
            $local = $issue->created_at->timezone($timezone);
            $key = $mode === 'monthly' ? $local->format('Y-m') : $local->toDateString();
            if (! isset($buckets[$key])) {
                continue;
            }
            $buckets[$key]['issues']++;
        }

        $labels = [];
        $auditCounts = [];
        $articleCounts = [];
        $avgScores = [];
        $issueCounts = [];
        $hasData = false;

        foreach ($buckets as $bucket) {
            $labels[] = $bucket['label'];
            $auditCounts[] = $bucket['audits'];
            $articleCounts[] = count($bucket['articles']);
            $issueCounts[] = $bucket['issues'];

            if (count($bucket['scores']) > 0) {
                $avgScores[] = round(array_sum($bucket['scores']) / count($bucket['scores']), 1);
                $hasData = true;
            } else {
                $avgScores[] = null;
            }

            if ($bucket['audits'] > 0 || $bucket['issues'] > 0) {
                $hasData = true;
            }
        }

        return [
            'mode' => $mode,
            'has_data' => $hasData,
            'title' => $mode === 'monthly'
                ? 'Tren Audit, Skor SEO & Issues Bulanan ('.$period->label.')'
                : 'Tren Audit, Skor SEO & Issues Harian ('.$period->label.')',
            'labels' => $labels,
            'audits' => $auditCounts,
            'articles_audited' => $articleCounts,
            'avg_score' => $avgScores,
            'issues' => $issueCounts,
        ];
    }
}
