<?php

namespace App\Services\Seo;

use App\Enums\AuditStatus;
use App\Jobs\RunSeoAuditJob;
use App\Models\Article;
use App\Models\Audit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Articles\DomainAllowlistService;
use Illuminate\Support\Facades\Cache;

/**
 * Automatic On-Demand Article Audit Orchestrator with Shared Results,
 * Atomic Deduplication, Freshness TTL, Content Fingerprint Detection, and Concurrency Control.
 *
 * Guarantees:
 * - Opening an article NEVER runs a synchronous crawl.
 * - 5 users opening the same article concurrently share ONE single audit job & result.
 * - Fresh results (< TTL, same rules/crawler version, unchanged content) are served instantly with ZERO new jobs.
 * - Expired / Outdated / Failed states preserve the previous completed audit so users never see blank screens.
 * - Strictly tenant-scoped (never shares audit results across different companies).
 */
class OnDemandArticleAuditService
{
    public const TRIGGER_AUTOMATIC_ON_OPEN = 'automatic_on_open';

    public const TRIGGER_ARTICLE_UPDATED = 'article_updated';

    public const TRIGGER_SCHEDULED_REFRESH = 'scheduled_refresh';

    public const TRIGGER_MANUAL_RECHECK = 'manual_recheck';

    public function __construct(
        private readonly AuditOperationalConfigService $config,
        private readonly DomainAllowlistService $allowlistService,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Build deterministic tenant-isolated deduplication key:
     * audit:{company_id}:{website_id}:{url_hash}:{crawler_version}:{rules_version}
     */
    public function buildDedupKey(Article $article): string
    {
        $raw = sprintf(
            'audit:%d:%d:%s:%s:%s',
            (int) ($article->company_id ?? 0),
            (int) ($article->website_id ?? 0),
            (string) ($article->normalized_url_hash ?: Article::hashNormalizedUrl((string) $article->normalized_url)),
            $this->config->crawlerVersion(),
            $this->config->rulesVersion(),
        );

        return hash('sha256', $raw);
    }

    public function cacheKey(Article $article): string
    {
        return 'article_audit_shared:'.$this->buildDedupKey($article);
    }

    public function forgetCache(Article $article): void
    {
        Cache::forget($this->cacheKey($article));
    }

    /**
     * Evaluate audit freshness & automatically queue a deduplicated background audit when needed.
     *
     * @return array{
     *     state: string,
     *     display_audit: ?Audit,
     *     in_flight_audit: ?Audit,
     *     latest_failed_audit: ?Audit,
     *     dispatched_new_job: bool,
     *     is_outdated: bool,
     *     outdated_reason: ?string,
     *     freshness_ttl_hours: int,
     *     crawler_version: string,
     *     rules_version: string,
     *     concurrency_deferred: bool
     * }
     */
    public function resolveForArticleView(Article $article, ?User $viewer = null, ?string $ipAddress = null): array
    {
        $ttlHours = $this->config->freshnessTtlHours();
        $crawlerVersion = $this->config->crawlerVersion();
        $rulesVersion = $this->config->rulesVersion();
        $dedupKey = $this->buildDedupKey($article);

        // 1. Fetch latest completed/partial audit (the shared display result — NEVER erased during refresh or failure!)
        $lastCompleted = Audit::query()
            ->where('article_id', $article->id)
            ->whereIn('status', [AuditStatus::Completed->value, AuditStatus::Partial->value])
            ->with(['checks', 'issues'])
            ->latest('id')
            ->first();

        // 2. Fetch any currently in-flight audit (queued or running) for this article / dedup_key
        $inFlight = Audit::query()
            ->where('article_id', $article->id)
            ->whereIn('status', [AuditStatus::Queued->value, AuditStatus::Running->value])
            ->latest('id')
            ->first();

        // 3. Check if the very latest audit attempt failed after the last completed one
        $latestAny = Audit::query()
            ->where('article_id', $article->id)
            ->latest('id')
            ->first();

        $latestFailed = ($latestAny !== null && in_array($latestAny->status, [AuditStatus::Failed, AuditStatus::Blocked], true))
            ? $latestAny
            : null;

        // Determine freshness of $lastCompleted
        $outdatedReason = $this->evaluateOutdatedReason($article, $lastCompleted, $ttlHours, $crawlerVersion, $rulesVersion);
        $isFresh = $lastCompleted !== null && $outdatedReason === null;

        // Case B — Fresh valid audit exists and no newer job is running: return immediately with ZERO new jobs!
        if ($isFresh && $inFlight === null) {
            return [
                'state' => $latestFailed !== null && $latestFailed->id > $lastCompleted->id ? 'failed_with_fallback' : 'fresh',
                'display_audit' => $lastCompleted,
                'in_flight_audit' => null,
                'latest_failed_audit' => ($latestFailed !== null && $latestFailed->id > $lastCompleted->id) ? $latestFailed : null,
                'dispatched_new_job' => false,
                'is_outdated' => false,
                'outdated_reason' => null,
                'freshness_ttl_hours' => $ttlHours,
                'crawler_version' => $crawlerVersion,
                'rules_version' => $rulesVersion,
                'concurrency_deferred' => false,
            ];
        }

        // If an audit is ALREADY queued/running, reuse it immediately (shared status across all concurrent users!)
        if ($inFlight !== null) {
            return [
                'state' => $lastCompleted !== null ? 'updating' : 'queued',
                'display_audit' => $lastCompleted,
                'in_flight_audit' => $inFlight,
                'latest_failed_audit' => null,
                'dispatched_new_job' => false,
                'is_outdated' => $lastCompleted !== null,
                'outdated_reason' => $outdatedReason,
                'freshness_ttl_hours' => $ttlHours,
                'crawler_version' => $crawlerVersion,
                'rules_version' => $rulesVersion,
                'concurrency_deferred' => false,
            ];
        }

        // Case E — Latest attempt failed recently (< 15 min) -> don't infinite-loop retries on every page open!
        if ($latestFailed !== null && $latestFailed->completed_at !== null && $latestFailed->completed_at->greaterThan(now()->subMinutes(15))) {
            return [
                'state' => 'failed_with_fallback',
                'display_audit' => $lastCompleted,
                'in_flight_audit' => null,
                'latest_failed_audit' => $latestFailed,
                'dispatched_new_job' => false,
                'is_outdated' => $lastCompleted !== null && $outdatedReason !== null,
                'outdated_reason' => $outdatedReason,
                'freshness_ttl_hours' => $ttlHours,
                'crawler_version' => $crawlerVersion,
                'rules_version' => $rulesVersion,
                'concurrency_deferred' => false,
            ];
        }

        // If Master Admin disabled automatic audit OR URL is inactive / outside allowlist, don't dispatch automatically
        if (! $this->config->isAutoAuditEnabled() || ! $article->is_active || ! $this->allowlistService->isUrlAllowed((string) $article->normalized_url)) {
            return [
                'state' => $lastCompleted !== null ? 'outdated' : 'not_audited',
                'display_audit' => $lastCompleted,
                'in_flight_audit' => null,
                'latest_failed_audit' => $latestFailed,
                'dispatched_new_job' => false,
                'is_outdated' => $lastCompleted !== null && $outdatedReason !== null,
                'outdated_reason' => $outdatedReason,
                'freshness_ttl_hours' => $ttlHours,
                'crawler_version' => $crawlerVersion,
                'rules_version' => $rulesVersion,
                'concurrency_deferred' => false,
            ];
        }

        // Case A / C / D — Atomically enqueue ONE shared background audit using Cache::lock!
        $triggerSource = $outdatedReason === 'article_changed'
            ? self::TRIGGER_ARTICLE_UPDATED
            : self::TRIGGER_AUTOMATIC_ON_OPEN;

        $enqueued = $this->enqueueDeduplicatedAudit($article, $dedupKey, $triggerSource, $viewer, $ipAddress);

        return [
            'state' => $enqueued['audit'] !== null
                ? ($lastCompleted !== null ? 'updating' : 'queued')
                : ($lastCompleted !== null ? 'outdated' : 'deferred'),
            'display_audit' => $lastCompleted,
            'in_flight_audit' => $enqueued['audit'],
            'latest_failed_audit' => null,
            'dispatched_new_job' => $enqueued['created'],
            'is_outdated' => $lastCompleted !== null,
            'outdated_reason' => $outdatedReason,
            'freshness_ttl_hours' => $ttlHours,
            'crawler_version' => $crawlerVersion,
            'rules_version' => $rulesVersion,
            'concurrency_deferred' => $enqueued['deferred'],
        ];
    }

    /**
     * Atomically deduplicate & enqueue a single background audit job with workspace + global concurrency caps.
     *
     * @return array{audit: ?Audit, created: bool, deferred: bool}
     */
    public function enqueueDeduplicatedAudit(
        Article $article,
        ?string $dedupKey = null,
        string $triggerSource = self::TRIGGER_AUTOMATIC_ON_OPEN,
        ?User $actor = null,
        ?string $ipAddress = null,
    ): array {
        $dedupKey ??= $this->buildDedupKey($article);
        $lockKey = 'lock:on_demand_audit:'.$dedupKey;

        return Cache::lock($lockKey, 10)->block(5, function () use ($article, $dedupKey, $triggerSource, $actor, $ipAddress): array {
            // Re-check inside atomic lock so 5 concurrent requests NEVER create 2 audits!
            $existing = Audit::query()
                ->where(function ($q) use ($article, $dedupKey): void {
                    $q->where('dedup_key', $dedupKey)
                        ->orWhere('article_id', $article->id);
                })
                ->whereIn('status', [AuditStatus::Queued->value, AuditStatus::Running->value])
                ->latest('id')
                ->first();

            if ($existing !== null) {
                return ['audit' => $existing, 'created' => false, 'deferred' => false];
            }

            // Enforce workspace & global pending concurrency caps
            $globalActive = Audit::query()
                ->whereIn('status', [AuditStatus::Queued->value, AuditStatus::Running->value])
                ->count();

            if ($globalActive >= $this->config->maxConcurrentGlobal()) {
                return ['audit' => null, 'created' => false, 'deferred' => true];
            }

            if ($article->company_id !== null) {
                $workspaceActive = Audit::query()
                    ->where('company_id', $article->company_id)
                    ->whereIn('status', [AuditStatus::Queued->value, AuditStatus::Running->value])
                    ->count();

                if ($workspaceActive >= $this->config->maxQueuedPerWorkspace()) {
                    return ['audit' => null, 'created' => false, 'deferred' => true];
                }
            }

            $audit = Audit::query()->create([
                'company_id' => $article->company_id ?? $actor?->active_company_id,
                'website_id' => $article->website_id,
                'article_id' => $article->id,
                'user_id' => $actor?->id,
                'status' => AuditStatus::Queued,
                'trigger_source' => $triggerSource,
                'seo_score' => null,
                'coverage_pct' => 0.0,
                'scoring_version' => $this->config->rulesVersion(),
                'crawler_version' => $this->config->crawlerVersion(),
                'dedup_key' => $dedupKey,
            ]);

            $this->activityLogger->log(
                action: 'audit.auto_queued',
                actor: $actor,
                subject: $audit,
                metadata: [
                    'article_id' => $article->id,
                    'trigger_source' => $triggerSource,
                    'dedup_key' => $dedupKey,
                ],
                ipAddress: $ipAddress,
            );

            RunSeoAuditJob::dispatch($audit->id, $dedupKey)
                ->onQueue($this->config->queueName())
                ->afterCommit();

            return ['audit' => $audit, 'created' => true, 'deferred' => false];
        });
    }

    private function evaluateOutdatedReason(
        Article $article,
        ?Audit $lastCompleted,
        int $ttlHours,
        string $crawlerVersion,
        string $rulesVersion,
    ): ?string {
        if ($lastCompleted === null) {
            return 'never_audited';
        }

        // Case D: Explicit content fingerprint mismatch
        if (
            filled($article->content_fingerprint)
            && filled($lastCompleted->content_fingerprint)
            && $article->content_fingerprint !== $lastCompleted->content_fingerprint
        ) {
            return 'article_changed';
        }

        // Rules or crawler version upgraded
        if (
            filled($lastCompleted->scoring_version) && $lastCompleted->scoring_version !== $rulesVersion
        ) {
            return 'rules_version_changed';
        }

        if (
            filled($lastCompleted->crawler_version) && $lastCompleted->crawler_version !== $crawlerVersion
        ) {
            return 'crawler_version_changed';
        }

        // Case C: Audit older than configured TTL
        $completedAt = $lastCompleted->completed_at ?? $lastCompleted->created_at;
        if ($completedAt === null || $completedAt->lessThanOrEqualTo(now()->subHours($ttlHours))) {
            return 'expired_ttl';
        }

        return null;
    }
}
