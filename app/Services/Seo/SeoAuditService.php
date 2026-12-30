<?php

namespace App\Services\Seo;

use App\Enums\AuditStatus;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Jobs\RunSeoAuditJob;
use App\Models\Article;
use App\Models\Audit;
use App\Models\AuditCheck;
use App\Models\SeoIssue;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Articles\ArticleTitleResolver;
use App\Services\Seo\Crawler\SafeHttpFetcher;
use App\Services\Seo\Parser\HtmlDocumentParser;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleRegistry;
use App\Services\Seo\Scoring\SeoScoringService;
use Illuminate\Support\Facades\DB;

class SeoAuditService
{
    public function __construct(
        private readonly SafeHttpFetcher $fetcher,
        private readonly HtmlDocumentParser $parser,
        private readonly RuleRegistry $ruleRegistry,
        private readonly SeoScoringService $scoringService,
        private readonly ActivityLogger $activityLogger,
        private readonly ArticleTitleResolver $titleResolver,
    ) {}

    public function requestAudit(Article $article, ?User $actor = null, bool $runSync = false, ?string $ipAddress = null): Audit
    {
        if (! $runSync) {
            $existingPending = Audit::query()
                ->where('article_id', $article->id)
                ->whereIn('status', [AuditStatus::Queued->value, AuditStatus::Running->value])
                ->latest('id')
                ->first();

            if ($existingPending !== null) {
                return $existingPending;
            }
        }

        $audit = Audit::query()->create([
            'company_id' => $article->company_id ?? $actor?->active_company_id,
            'article_id' => $article->id,
            'user_id' => $actor?->id,
            'status' => AuditStatus::Queued,
            'seo_score' => null,
            'coverage_pct' => 0.0,
            'scoring_version' => (string) config('seo.scoring.version', '1.0'),
        ]);

        $this->activityLogger->log(
            action: 'audit.requested',
            actor: $actor,
            subject: $audit,
            metadata: ['article_id' => $article->id, 'run_sync' => $runSync],
            ipAddress: $ipAddress
        );

        if ($runSync) {
            return $this->execute($audit);
        }

        RunSeoAuditJob::dispatch($audit->id)
            ->onQueue((string) config('queue.connections.database.queue', 'default'))
            ->afterCommit();

        return $audit;
    }

    /**
     * Execute crawl, parse, rule evaluation, scoring, and atomic snapshot persistence.
     * Historical snapshots are never overwritten; every audit creates its own immutable record.
     *
     * @param  list<string>|null  $sitemapNormalizedUrls
     */
    public function execute(Audit $audit, ?array $sitemapNormalizedUrls = null): Audit
    {
        $audit->loadMissing('article');
        $article = $audit->article;

        $audit->update([
            'status' => AuditStatus::Running,
            'started_at' => now(),
            'error_code' => null,
            'error_message' => null,
        ]);

        $crawl = $this->fetcher->fetchHtml($article->url ?: $article->normalized_url);

        if ($crawl->blocked) {
            $audit->update([
                'status' => AuditStatus::Blocked,
                'seo_score' => null,
                'coverage_pct' => 0.0,
                'final_url' => $crawl->finalUrl,
                'error_code' => $crawl->errorCode,
                'error_message' => $crawl->errorMessage,
                'completed_at' => now(),
            ]);

            return $audit->fresh();
        }

        if (! $crawl->successful) {
            $audit->update([
                'status' => AuditStatus::Failed,
                'seo_score' => null,
                'coverage_pct' => 0.0,
                'http_status' => $crawl->httpStatus,
                'final_url' => $crawl->finalUrl,
                'content_type' => $crawl->contentType,
                'error_code' => $crawl->errorCode,
                'error_message' => $crawl->errorMessage,
                'completed_at' => now(),
            ]);

            return $audit->fresh();
        }

        $document = $this->parser->parseFromCrawlResult($crawl);

        if (blank(trim((string) ($article->title ?? '')))) {
            $resolvedTitle = $this->titleResolver->resolveFromParsedDocument($document)['title'];
            if ($resolvedTitle !== null) {
                $article->update(['title' => $resolvedTitle]);
            }
        }

        $context = new RuleContext(
            article: $article,
            document: $document,
            crawlResult: $crawl,
            sitemapNormalizedUrls: $sitemapNormalizedUrls,
        );

        $evaluations = $this->ruleRegistry->evaluateAll($context);
        $scoreResult = $this->scoringService->calculate($evaluations);

        $finalStatus = ($scoreResult['has_errors'] || $scoreResult['is_provisional'])
            ? AuditStatus::Partial
            : AuditStatus::Completed;

        DB::transaction(function () use ($audit, $article, $crawl, $evaluations, $scoreResult, $finalStatus): void {
            $audit->update([
                'status' => $finalStatus,
                'seo_score' => $scoreResult['seo_score'],
                'coverage_pct' => $scoreResult['coverage_pct'],
                'scoring_version' => $scoreResult['scoring_version'],
                'http_status' => $crawl->httpStatus,
                'final_url' => $crawl->finalUrl,
                'content_type' => $crawl->contentType,
                'completed_at' => now(),
            ]);

            foreach ($evaluations as $evaluation) {
                AuditCheck::query()->create([
                    'audit_id' => $audit->id,
                    'category' => $evaluation->category,
                    'check_key' => $evaluation->checkKey,
                    'status' => $evaluation->status,
                    'score_awarded' => $evaluation->scoreAwarded,
                    'score_possible' => $evaluation->scorePossible,
                    'details' => $evaluation->details,
                    'message' => $evaluation->message,
                    'recommendation' => $evaluation->recommendation,
                ]);

                if ($evaluation->shouldCreateIssue()) {
                    SeoIssue::query()->create([
                        'company_id' => $audit->company_id ?? $article->company_id,
                        'audit_id' => $audit->id,
                        'issue_key' => $evaluation->checkKey,
                        'severity' => $evaluation->issueSeverity ?? IssueSeverity::Medium,
                        'status' => IssueStatus::Open,
                        'title' => $evaluation->issueTitle ?? $evaluation->message,
                        'description' => $evaluation->message,
                        'recommendation' => $evaluation->recommendation ?? 'Tinjau temuan pemeriksaan SEO ini pada halaman WordPress.',
                    ]);
                }
            }

            $article->update([
                'last_audited_at' => now(),
            ]);
        });

        return $audit->fresh(['checks', 'issues', 'article']);
    }
}
