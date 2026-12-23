<?php

namespace App\Services\Admin;

use App\Enums\AdminResetFeature;
use App\Enums\IssueStatus;
use App\Models\ActivityLog;
use App\Models\Audit;
use App\Models\AuditCheck;
use App\Models\SeoIssue;
use App\Models\SeoIssueHistory;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class AdminDataResetService
{
    public const SCOPE_DEFAULT = 'default';

    public const SCOPE_OLDER_SNAPSHOTS = 'older_snapshots';

    public const SCOPE_ALL_SNAPSHOTS = 'all_snapshots';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Build accurate, real-time counts and scope metadata for Admin Data Management.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');

        $activeAuditIds = Audit::query()->pluck('id');
        $totalAudits = $activeAuditIds->count();
        $totalChecks = $totalAudits > 0
            ? AuditCheck::query()->whereIn('audit_id', $activeAuditIds)->count()
            : 0;

        $latestAuditIdsPerArticle = Audit::query()
            ->selectRaw('MAX(id) as latest_id')
            ->groupBy('article_id')
            ->pluck('latest_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $olderAuditsQuery = Audit::query()
            ->when(
                count($latestAuditIdsPerArticle) > 0,
                fn ($q) => $q->whereNotIn('id', $latestAuditIdsPerArticle)
            );

        $olderAuditIds = (clone $olderAuditsQuery)->pluck('id');
        $olderSnapshotsCount = $olderAuditIds->count();
        $olderLinkedIssuesCount = $olderSnapshotsCount > 0
            ? SeoIssue::query()->whereIn('audit_id', $olderAuditIds)->count()
            : 0;

        $olderDateRange = $this->formatDateRange(
            (clone $olderAuditsQuery)->min('created_at'),
            (clone $olderAuditsQuery)->max('created_at'),
            $timezone
        );
        $allAuditsDateRange = $this->formatDateRange(
            Audit::query()->min('created_at'),
            Audit::query()->max('created_at'),
            $timezone
        );

        $totalIssues = SeoIssue::query()->count();
        $activeIssueIds = SeoIssue::query()->pluck('id');
        $issueHistoriesCount = $totalIssues > 0
            ? SeoIssueHistory::query()->whereIn('seo_issue_id', $activeIssueIds)->count()
            : 0;

        $openIssuesCount = SeoIssue::query()
            ->whereIn('status', [IssueStatus::Open->value, IssueStatus::InProgress->value])
            ->count();

        $recentResetLogs = ActivityLog::query()
            ->with('user:id,name,email,role')
            ->whereIn('action', ['admin.data_reset.completed', 'admin.data_reset.failed'])
            ->latest('id')
            ->limit(10)
            ->get();

        return [
            'seo_checker' => [
                'feature' => AdminResetFeature::SeoChecker,
                'audits_count' => $totalAudits,
                'checks_count' => $totalChecks,
                'linked_issues_count' => $totalIssues,
                'date_range' => $allAuditsDateRange,
            ],
            'audit_history' => [
                'feature' => AdminResetFeature::AuditHistory,
                'older_snapshots_count' => $olderSnapshotsCount,
                'older_linked_issues_count' => $olderLinkedIssuesCount,
                'older_date_range' => $olderDateRange,
                'all_snapshots_count' => $totalAudits,
                'all_date_range' => $allAuditsDateRange,
                'latest_preserved_count' => count($latestAuditIdsPerArticle),
            ],
            'seo_issues' => [
                'feature' => AdminResetFeature::SeoIssues,
                'issues_count' => $totalIssues,
                'open_issues_count' => $openIssuesCount,
                'histories_count' => $issueHistoriesCount,
            ],
            'recent_logs' => $recentResetLogs,
        ];
    }

    /**
     * Execute a scoped, transactional, concurrency-guarded soft-delete reset and record an audit trail entry.
     *
     * @return array{
     *     feature: AdminResetFeature,
     *     scope: string,
     *     affected_audits: int,
     *     affected_issues: int,
     *     affected_total: int,
     *     mechanism: string
     * }
     */
    public function execute(
        AdminResetFeature $feature,
        User $admin,
        string $scope = self::SCOPE_DEFAULT,
        ?string $ipAddress = null,
    ): array {
        if (! $admin->isAdmin() || ! $admin->isActive()) {
            throw new RuntimeException('Hanya Administrator aktif yang diizinkan menjalankan reset data.');
        }

        $lock = Cache::lock('admin-data-reset:'.$feature->value, 30);

        if (! $lock->get()) {
            throw new RuntimeException('Proses reset untuk '.$feature->label().' sedang berjalan. Tunggu beberapa saat sebelum mencoba lagi.');
        }

        $resolvedScope = $this->normalizeScope($feature, $scope);
        $resetAt = CarbonImmutable::now((string) config('app.timezone', 'Asia/Jakarta'))->toIso8601String();

        try {
            $counts = DB::transaction(function () use ($feature, $resolvedScope): array {
                return match ($feature) {
                    AdminResetFeature::SeoChecker => $this->resetSeoChecker(),
                    AdminResetFeature::AuditHistory => $this->resetAuditHistory($resolvedScope),
                    AdminResetFeature::SeoIssues => $this->resetSeoIssues(),
                };
            });

            $affectedTotal = $counts['affected_audits'] + $counts['affected_issues'];

            $this->activityLogger->log(
                action: 'admin.data_reset.completed',
                actor: $admin,
                metadata: [
                    'admin_id' => $admin->id,
                    'admin_email' => $admin->email,
                    'feature' => $feature->value,
                    'feature_label' => $feature->label(),
                    'scope' => $resolvedScope,
                    'reset_at' => $resetAt,
                    'affected_audits' => $counts['affected_audits'],
                    'affected_issues' => $counts['affected_issues'],
                    'affected_total' => $affectedTotal,
                    'mechanism' => 'soft_delete',
                    'status' => 'completed',
                ],
                ipAddress: $ipAddress,
            );

            return [
                'feature' => $feature,
                'scope' => $resolvedScope,
                'affected_audits' => $counts['affected_audits'],
                'affected_issues' => $counts['affected_issues'],
                'affected_total' => $affectedTotal,
                'mechanism' => 'soft_delete',
            ];
        } catch (Throwable $e) {
            $this->activityLogger->log(
                action: 'admin.data_reset.failed',
                actor: $admin,
                metadata: [
                    'admin_id' => $admin->id,
                    'admin_email' => $admin->email,
                    'feature' => $feature->value,
                    'feature_label' => $feature->label(),
                    'scope' => $resolvedScope,
                    'reset_at' => $resetAt,
                    'affected_total' => 0,
                    'status' => 'failed',
                    'error_type' => class_basename($e),
                ],
                ipAddress: $ipAddress,
            );

            throw $e;
        } finally {
            $lock->release();
        }
    }

    private function normalizeScope(AdminResetFeature $feature, string $scope): string
    {
        if ($feature === AdminResetFeature::AuditHistory) {
            return in_array($scope, [self::SCOPE_OLDER_SNAPSHOTS, self::SCOPE_ALL_SNAPSHOTS], true)
                ? $scope
                : self::SCOPE_OLDER_SNAPSHOTS;
        }

        return self::SCOPE_DEFAULT;
    }

    /**
     * Soft-delete all active SEO Checker snapshots and their linked active SEO issues
     * without touching WordPress articles, Yoast metadata, GSC, AI, Users, or Settings.
     *
     * @return array{affected_audits: int, affected_issues: int}
     */
    private function resetSeoChecker(): array
    {
        $auditIds = Audit::query()->pluck('id')->all();

        if ($auditIds === []) {
            return ['affected_audits' => 0, 'affected_issues' => 0];
        }

        $affectedIssues = SeoIssue::query()->whereIn('audit_id', $auditIds)->delete();
        $affectedAudits = Audit::query()->whereIn('id', $auditIds)->delete();

        return [
            'affected_audits' => (int) $affectedAudits,
            'affected_issues' => (int) $affectedIssues,
        ];
    }

    /**
     * Soft-delete Audit History snapshots according to the explicit scope.
     * - older_snapshots: preserves the latest snapshot per article for SEO Checker.
     * - all_snapshots: resets all active audit snapshots and their linked active issues.
     *
     * @return array{affected_audits: int, affected_issues: int}
     */
    private function resetAuditHistory(string $scope): array
    {
        if ($scope === self::SCOPE_ALL_SNAPSHOTS) {
            return $this->resetSeoChecker();
        }

        $latestAuditIds = Audit::query()
            ->selectRaw('MAX(id) as latest_id')
            ->groupBy('article_id')
            ->pluck('latest_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($latestAuditIds === []) {
            return ['affected_audits' => 0, 'affected_issues' => 0];
        }

        $olderAuditIds = Audit::query()
            ->whereNotIn('id', $latestAuditIds)
            ->pluck('id')
            ->all();

        if ($olderAuditIds === []) {
            return ['affected_audits' => 0, 'affected_issues' => 0];
        }

        $affectedIssues = SeoIssue::query()->whereIn('audit_id', $olderAuditIds)->delete();
        $affectedAudits = Audit::query()->whereIn('id', $olderAuditIds)->delete();

        return [
            'affected_audits' => (int) $affectedAudits,
            'affected_issues' => (int) $affectedIssues,
        ];
    }

    /**
     * Soft-delete ONLY active SEO Issues while preserving all Audits, Audit Checks, and Articles.
     *
     * @return array{affected_audits: int, affected_issues: int}
     */
    private function resetSeoIssues(): array
    {
        $affectedIssues = SeoIssue::query()->delete();

        return [
            'affected_audits' => 0,
            'affected_issues' => (int) $affectedIssues,
        ];
    }

    private function formatDateRange(mixed $minDate, mixed $maxDate, string $timezone): ?string
    {
        if ($minDate === null || $maxDate === null) {
            return null;
        }

        $start = CarbonImmutable::parse((string) $minDate)->timezone($timezone)->format('d M Y');
        $end = CarbonImmutable::parse((string) $maxDate)->timezone($timezone)->format('d M Y');

        return $start === $end ? $start : $start.' s.d. '.$end;
    }
}
