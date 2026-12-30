<?php

namespace App\Services\Seo;

use App\Enums\AuditStatus;
use App\Enums\CheckStatus;
use App\Enums\IssueStatus;
use App\Models\Article;
use App\Models\Audit;
use App\Models\SeoImprovementLog;
use App\Models\SeoIssue;
use App\Models\User;
use App\Services\ActivityLogger;

/**
 * Tracks SEO fixes Before & After objectively:
 * 1. Records baseline audit & target check state when user logs a change.
 * 2. Validates fix against a fresh post-implementation crawl/audit.
 * 3. Reports objective observations (Observed Improvement / No Measurable Change Yet /
 *    Performance Declined / Insufficient Data) without claiming single-action Google ranking causation.
 */
class SeoImprovementTrackingService
{
    public function __construct(
        private readonly SeoAuditService $auditService,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function recordImplementation(
        Article $article,
        User $actor,
        string $actionTaken,
        ?SeoIssue $issue = null,
        ?string $notes = null,
        ?string $ipAddress = null,
    ): SeoImprovementLog {
        $article->loadMissing('latestAudit.checks', 'latestAudit.issues');
        $baselineAudit = $article->latestAudit;
        $issueKey = $issue?->issue_key;

        $beforeSnapshot = $this->captureAuditSnapshot($baselineAudit, $issueKey);

        $log = SeoImprovementLog::query()->create([
            'company_id' => $article->company_id ?? $actor->active_company_id,
            'website_id' => $article->website_id,
            'article_id' => $article->id,
            'seo_issue_id' => $issue?->id,
            'user_id' => $actor->id,
            'baseline_audit_id' => $baselineAudit?->id,
            'issue_key' => $issueKey,
            'action_taken' => trim($actionTaken),
            'notes' => filled($notes) ? trim((string) $notes) : null,
            'implemented_at' => now(),
            'before_snapshot' => $beforeSnapshot,
            'outcome_status' => SeoImprovementLog::STATUS_PENDING,
        ]);

        $this->activityLogger->log(
            action: 'seo_improvement.recorded',
            actor: $actor,
            subject: $log,
            metadata: ['article_id' => $article->id, 'issue_key' => $issueKey],
            ipAddress: $ipAddress,
        );

        return $log;
    }

    /**
     * Validate a recorded SEO improvement using a fresh re-crawl (or an explicit post-fix audit).
     */
    public function validateFix(
        SeoImprovementLog $log,
        User $actor,
        ?Audit $afterAudit = null,
        ?string $ipAddress = null,
    ): SeoImprovementLog {
        $log->loadMissing('article', 'seoIssue');
        $article = $log->article;

        if ($afterAudit === null) {
            $afterAudit = $this->auditService->requestAudit(
                article: $article,
                actor: $actor,
                runSync: true,
                ipAddress: $ipAddress,
            );
        }

        $afterAudit->loadMissing('checks', 'issues');
        $before = is_array($log->before_snapshot) ? $log->before_snapshot : null;
        $after = $this->captureAuditSnapshot($afterAudit, $log->issue_key);

        if (! in_array($afterAudit->status, [AuditStatus::Completed, AuditStatus::Partial], true)) {
            $log->update([
                'validated_audit_id' => $afterAudit->id,
                'validated_at' => now(),
                'after_snapshot' => $after,
                'outcome_status' => SeoImprovementLog::STATUS_INSUFFICIENT_DATA,
                'outcome_summary' => 'Re-crawl tidak selesai penuh (status: '.($afterAudit->status?->label() ?? 'unknown').'). Data belum cukup untuk mengevaluasi hasil perbaikan.',
            ]);

            return $log->fresh();
        }

        $targetCheckImproved = ($before['target_check_status'] ?? null) !== null
            && in_array($before['target_check_status'], [CheckStatus::Fail->value, CheckStatus::Warning->value], true)
            && ($after['target_check_status'] ?? null) === CheckStatus::Pass->value;

        $beforeScore = isset($before['seo_score']) && is_numeric($before['seo_score']) ? (float) $before['seo_score'] : null;
        $afterScore = isset($after['seo_score']) && is_numeric($after['seo_score']) ? (float) $after['seo_score'] : null;
        $scoreDelta = ($beforeScore !== null && $afterScore !== null) ? round($afterScore - $beforeScore, 1) : null;

        $beforeIssues = isset($before['open_issues_count']) ? (int) $before['open_issues_count'] : null;
        $afterIssues = isset($after['open_issues_count']) ? (int) $after['open_issues_count'] : null;
        $issuesReduced = ($beforeIssues !== null && $afterIssues !== null) ? ($beforeIssues - $afterIssues) : 0;

        if ($before === null || ($beforeScore === null && $afterScore === null && ! $targetCheckImproved)) {
            $status = SeoImprovementLog::STATUS_INSUFFICIENT_DATA;
            $summary = 'Baseline audit sebelumnya tidak tersedia. Hasil re-crawl baru telah disimpan sebagai acuan observasi.';
        } elseif ($targetCheckImproved || ($scoreDelta !== null && $scoreDelta >= 2.0) || $issuesReduced > 0) {
            $status = SeoImprovementLog::STATUS_OBSERVED_IMPROVEMENT;
            $parts = [];
            if ($targetCheckImproved && $log->issue_key) {
                $parts[] = "check '{$log->issue_key}' kini PASS";
            }
            if ($scoreDelta !== null && $scoreDelta > 0) {
                $parts[] = "indikator internal naik +{$scoreDelta} poin";
            }
            if ($issuesReduced > 0) {
                $parts[] = "{$issuesReduced} issue berkurang";
            }
            $summary = 'Observed Improvement pada re-crawl: '.implode(', ', $parts).'. Catatan: perubahan performa pencarian di Google juga dipengaruhi faktor eksternal di luar satu perubahan ini.';
        } elseif (($scoreDelta !== null && $scoreDelta <= -2.0) || $issuesReduced < 0) {
            $status = SeoImprovementLog::STATUS_DECLINED;
            $summary = 'Performance Declined pada re-crawl: indikator internal turun atau ditemukan issue baru setelah perubahan. Periksa detail snapshot audit terbaru.';
        } else {
            $status = SeoImprovementLog::STATUS_NO_CHANGE;
            $summary = 'No Measurable Change Yet: hasil re-crawl menunjukkan kondisi relatif sama dibanding baseline sebelumnya.';
        }

        if ($targetCheckImproved && $log->seoIssue !== null && $log->seoIssue->status === IssueStatus::Open) {
            $log->seoIssue->update([
                'status' => IssueStatus::Resolved,
                'resolved_at' => now(),
                'resolved_by' => $actor->id,
            ]);
        }

        $log->update([
            'validated_audit_id' => $afterAudit->id,
            'validated_at' => now(),
            'after_snapshot' => $after,
            'outcome_status' => $status,
            'outcome_summary' => $summary,
        ]);

        $this->activityLogger->log(
            action: 'seo_improvement.validated',
            actor: $actor,
            subject: $log,
            metadata: [
                'article_id' => $article->id,
                'validated_audit_id' => $afterAudit->id,
                'outcome_status' => $status,
            ],
            ipAddress: $ipAddress,
        );

        return $log->fresh();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function captureAuditSnapshot(?Audit $audit, ?string $issueKey): ?array
    {
        if ($audit === null) {
            return null;
        }

        $targetCheck = $issueKey !== null
            ? $audit->checks->firstWhere('check_key', $issueKey)
            : null;

        return [
            'audit_id' => $audit->id,
            'status' => $audit->status?->value,
            'seo_score' => $audit->seo_score !== null ? (float) $audit->seo_score : null,
            'coverage_pct' => (float) $audit->coverage_pct,
            'open_issues_count' => $audit->issues->where('status', IssueStatus::Open)->count(),
            'target_check_status' => $targetCheck?->status?->value,
            'captured_at' => ($audit->completed_at ?? $audit->created_at)?->toIso8601String(),
        ];
    }
}
