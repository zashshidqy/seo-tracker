<?php

namespace App\Services\Dashboard;

use App\Enums\AuditStatus;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Enums\SyncStatus;
use App\Models\ApplicationSetting;
use App\Models\Article;
use App\Models\Audit;
use App\Models\Company;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\SeoIssue;
use App\Models\Website;
use App\Services\Google\OAuth\GscConnectionStatusService;
use Illuminate\Support\Collection;

class DashboardSummaryService
{
    /**
     * Gather honest, real database summaries for the dashboard.
     * Never fabricates GSC performance metrics or mixes SEO Score with Google metrics.
     *
     * @return array<string, mixed>
     */
    public function getSummary(): array
    {
        return [
            'gsc' => $this->buildGscSummary(),
            'audit' => $this->buildAuditSummary(),
            'system' => $this->buildSystemSummary(),
        ];
    }

    /**
     * Single-source-of-truth topbar GSC status derived from the active Website (or Company fallback).
     *
     * @return array{connected: bool, label: string, variant: string, icon: string, property_url: ?string, status: string}
     */
    public function getTopbarGscStatus(?Website $website = null, ?Company $company = null): array
    {
        $resolved = app(GscConnectionStatusService::class)->resolve($website, $company);

        return [
            'connected' => (bool) $resolved['connected'],
            'label' => (string) $resolved['topbar_label'],
            'variant' => (string) $resolved['badge_variant'],
            'icon' => (string) $resolved['icon'],
            'property_url' => $resolved['property_url'],
            'status' => $resolved['status']->value,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildGscSummary(): array
    {
        $connection = GscConnection::query()
            ->whereNull('disconnected_at')
            ->latest('connected_at')
            ->first();

        if ($connection === null) {
            return [
                'state' => 'disconnected',
                'connected' => false,
                'property_url' => null,
                'last_sync_run' => null,
                'metrics' => null,
            ];
        }

        $latestRun = GscSyncRun::query()
            ->where('connection_id', $connection->id)
            ->latest('id')
            ->first();

        if ($latestRun === null) {
            return [
                'state' => 'never_synced',
                'connected' => true,
                'property_url' => $connection->property_url,
                'last_sync_run' => null,
                'metrics' => null,
            ];
        }

        if (in_array($latestRun->status, [SyncStatus::Queued, SyncStatus::Running], true)) {
            return [
                'state' => 'syncing',
                'connected' => true,
                'property_url' => $connection->property_url,
                'last_sync_run' => $latestRun,
                'metrics' => null,
            ];
        }

        if ($latestRun->status === SyncStatus::Failed) {
            return [
                'state' => 'sync_failed',
                'connected' => true,
                'property_url' => $connection->property_url,
                'last_sync_run' => $latestRun,
                'metrics' => null,
            ];
        }

        $rows = GscPerformanceRow::query()
            ->where('sync_run_id', $latestRun->id)
            ->get();

        if ($rows->isEmpty()) {
            return [
                'state' => 'empty',
                'connected' => true,
                'property_url' => $connection->property_url,
                'last_sync_run' => $latestRun,
                'metrics' => null,
            ];
        }

        $totalClicks = (int) $rows->sum('clicks');
        $totalImpressions = (int) $rows->sum('impressions');
        $aggregateCtr = $totalImpressions > 0 ? ($totalClicks / $totalImpressions) : null;

        $weightedPositionNumerator = 0.0;
        $weightedPositionDenominator = 0;
        foreach ($rows as $row) {
            if ($row->position !== null && $row->impressions > 0) {
                $weightedPositionNumerator += ((float) $row->position * (int) $row->impressions);
                $weightedPositionDenominator += (int) $row->impressions;
            }
        }

        $weightedPosition = $weightedPositionDenominator > 0
            ? ($weightedPositionNumerator / $weightedPositionDenominator)
            : null;

        return [
            'state' => $latestRun->status === SyncStatus::Partial ? 'partial' : 'available',
            'connected' => true,
            'property_url' => $connection->property_url,
            'last_sync_run' => $latestRun,
            'metrics' => [
                'clicks' => $totalClicks,
                'impressions' => $totalImpressions,
                'ctr_pct' => $aggregateCtr !== null ? round($aggregateCtr * 100, 2) : null,
                'avg_position' => $weightedPosition !== null ? round($weightedPosition, 2) : null,
                'period_label' => $latestRun->start_date?->format('Y-m-d').' s.d. '.$latestRun->end_date?->format('Y-m-d'),
                'report_type' => $latestRun->report_type?->label() ?? 'Web',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildAuditSummary(): array
    {
        $totalArticles = Article::query()->publishedPosts()->count();
        $auditedArticles = Article::query()
            ->publishedPosts()
            ->whereHas('audits')
            ->count();
        $totalAudits = Audit::query()->count();

        $openStatuses = [IssueStatus::Open->value, IssueStatus::InProgress->value];

        $severityCounts = SeoIssue::query()
            ->selectRaw('severity, COUNT(*) as aggregate_count')
            ->whereIn('status', $openStatuses)
            ->groupBy('severity')
            ->pluck('aggregate_count', 'severity');

        $openBySeverity = [
            IssueSeverity::Critical->value => (int) ($severityCounts[IssueSeverity::Critical->value] ?? 0),
            IssueSeverity::High->value => (int) ($severityCounts[IssueSeverity::High->value] ?? 0),
            IssueSeverity::Medium->value => (int) ($severityCounts[IssueSeverity::Medium->value] ?? 0),
            IssueSeverity::Low->value => (int) ($severityCounts[IssueSeverity::Low->value] ?? 0),
        ];

        /** @var Collection<int, Audit> $recentAudits */
        $recentAudits = Audit::query()
            ->with('article:id,title,normalized_url')
            ->latest('id')
            ->limit(5)
            ->get();

        $hasPartialAudits = $recentAudits->contains(
            static fn (Audit $audit): bool => $audit->status === AuditStatus::Partial || $audit->isProvisional()
        );

        $averageScoreRaw = Audit::query()
            ->whereNotNull('seo_score')
            ->avg('seo_score');

        return [
            'total_articles' => $totalArticles,
            'audited_articles' => $auditedArticles,
            'total_audits' => $totalAudits,
            'average_score' => $averageScoreRaw !== null ? round((float) $averageScoreRaw, 1) : null,
            'open_issues_total' => array_sum($openBySeverity),
            'open_issues_by_severity' => $openBySeverity,
            'recent_audits' => $recentAudits,
            'has_partial_audits' => $hasPartialAudits,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSystemSummary(): array
    {
        $allowedHostsSetting = ApplicationSetting::query()
            ->where('key', 'allowed_hosts')
            ->first();

        $allowedHosts = $allowedHostsSetting !== null
            ? (array) $allowedHostsSetting->typedValue()
            : (array) config('seo.allowed_hosts', []);

        $allowedHosts = array_values(array_filter(array_map(
            static fn (mixed $host): string => strtolower(trim((string) $host)),
            $allowedHosts
        )));

        return [
            'company_name' => (string) config('seo.company_name', ''),
            'allowed_hosts' => $allowedHosts,
            'gsc_env_configured' => filled(config('services.google.client_id'))
                && filled(config('services.google.client_secret')),
            'timezone' => (string) config('app.timezone', 'Asia/Jakarta'),
        ];
    }
}
