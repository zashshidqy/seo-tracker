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
use App\Services\Seo\Crawler\CrawlResult;
use App\Services\Seo\Crawler\SafeHttpFetcher;
use App\Services\Seo\Parser\HtmlDocumentParser;
use App\Services\Seo\Parser\ParsedHtmlDocument;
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

    public function requestAudit(
        Article $article,
        ?User $actor = null,
        bool $runSync = false,
        ?string $ipAddress = null,
        string $triggerSource = OnDemandArticleAuditService::TRIGGER_MANUAL_RECHECK,
    ): Audit {
        $dedupKey = app(OnDemandArticleAuditService::class)->buildDedupKey($article);

        if (! $runSync) {
            $existingPending = Audit::query()
                ->where(function ($q) use ($article, $dedupKey): void {
                    $q->where('dedup_key', $dedupKey)
                        ->orWhere('article_id', $article->id);
                })
                ->whereIn('status', [AuditStatus::Queued->value, AuditStatus::Running->value])
                ->latest('id')
                ->first();

            if ($existingPending !== null) {
                return $existingPending;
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
            'scoring_version' => (string) config('seo.scoring.version', '1.0'),
            'crawler_version' => (string) config('seo.crawler.version', '2.0'),
            'dedup_key' => $dedupKey,
        ]);

        $this->activityLogger->log(
            action: 'audit.requested',
            actor: $actor,
            subject: $audit,
            metadata: ['article_id' => $article->id, 'run_sync' => $runSync, 'trigger_source' => $triggerSource],
            ipAddress: $ipAddress
        );

        if ($runSync) {
            return $this->execute($audit);
        }

        RunSeoAuditJob::dispatch($audit->id, $dedupKey)
            ->onQueue(app(AuditOperationalConfigService::class)->queueName())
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

        $startedMs = hrtime(true);
        $crawl = $this->fetcher->fetchHtml($article->url ?: $article->normalized_url);
        $responseTimeMs = (int) round((hrtime(true) - $startedMs) / 1_000_000);
        $htmlSizeBytes = is_string($crawl->body) ? strlen($crawl->body) : null;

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

        $pageMetrics = $this->extractPageMetrics($document, $crawl, $responseTimeMs, $htmlSizeBytes);
        $contentFingerprint = (string) ($pageMetrics['content_hash'] ?? hash('sha256', (string) ($crawl->body ?? '')));

        DB::transaction(function () use ($audit, $article, $crawl, $evaluations, $scoreResult, $finalStatus, $responseTimeMs, $htmlSizeBytes, $pageMetrics, $contentFingerprint): void {
            $audit->update([
                'status' => $finalStatus,
                'seo_score' => $scoreResult['seo_score'],
                'coverage_pct' => $scoreResult['coverage_pct'],
                'scoring_version' => $scoreResult['scoring_version'],
                'crawler_version' => $audit->crawler_version ?: (string) config('seo.crawler.version', '2.0'),
                'content_fingerprint' => $contentFingerprint,
                'http_status' => $crawl->httpStatus,
                'final_url' => $crawl->finalUrl,
                'content_type' => $crawl->contentType,
                'response_time_ms' => $responseTimeMs,
                'html_size_bytes' => $htmlSizeBytes,
                'page_metrics' => $pageMetrics,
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
                'content_fingerprint' => $contentFingerprint,
            ]);
        });

        app(OnDemandArticleAuditService::class)->forgetCache($article);

        return $audit->fresh(['checks', 'issues', 'article']);
    }

    /**
     * Extract factual crawler observations for both Own & Competitor websites:
     * metadata, headings, links, structured data (JSON-LD & Microdata), indexability label, and payload size.
     *
     * @return array<string, mixed>
     */
    private function extractPageMetrics(
        ParsedHtmlDocument $document,
        CrawlResult $crawl,
        int $responseTimeMs,
        ?int $htmlSizeBytes,
    ): array {
        $html = (string) ($crawl->body ?? '');
        $schemaTypes = [];
        $schemaSyntaxErrors = 0;

        if ($html !== '' && preg_match_all('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $matches)) {
            foreach ($matches[1] as $rawJson) {
                $decoded = json_decode(trim($rawJson), true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $schemaSyntaxErrors++;

                    continue;
                }
                $nodes = isset($decoded['@graph']) && is_array($decoded['@graph']) ? $decoded['@graph'] : [$decoded];
                foreach ($nodes as $node) {
                    if (is_array($node) && isset($node['@type'])) {
                        foreach ((array) $node['@type'] as $type) {
                            if (is_string($type) && $type !== '') {
                                $schemaTypes[] = $type;
                            }
                        }
                    }
                }
            }
        }

        if ($html !== '' && preg_match_all('/itemtype=["\']https?:\/\/schema\.org\/([A-Za-z0-9_]+)["\']/i', $html, $microMatches)) {
            foreach ($microMatches[1] as $mType) {
                $schemaTypes[] = $mType.' (Microdata)';
            }
        }

        $schemaTypes = array_values(array_unique($schemaTypes));
        $robotsJoined = strtolower(implode(' ', array_merge($document->metaRobots, $document->xRobotsTags)));
        $hasNoindex = str_contains($robotsJoined, 'noindex');

        $indexabilityLabel = match (true) {
            $crawl->blocked => 'Blocked by Robots',
            $hasNoindex => 'Noindex Detected',
            ($crawl->httpStatus ?? 0) >= 400 => 'Indexability Concern',
            ($crawl->httpStatus ?? 0) >= 200 && ($crawl->httpStatus ?? 0) < 300 => 'Crawlable (Google Index Status Unknown)',
            default => 'Google Index Status Unknown',
        };

        $internalLinks = array_values(array_filter($document->links, static fn (array $l): bool => (bool) ($l['is_internal'] ?? false)));
        $externalLinks = array_values(array_filter($document->links, static fn (array $l): bool => ! (bool) ($l['is_internal'] ?? false)));
        $imagesMissingAlt = count(array_filter($document->images, static fn (array $img): bool => ! ($img['has_alt'] ?? false) && ! ($img['is_decorative'] ?? false)));

        return [
            'measurement_source' => 'crawler_observation',
            'title' => $document->primaryTitle(),
            'meta_description' => $document->primaryMetaDescription(),
            'h1' => $document->h1[0] ?? null,
            'h2_list' => array_slice($document->h2, 0, 20),
            'h3_list' => array_slice($document->h3, 0, 20),
            'headings_hash' => hash('sha256', json_encode([$document->h1, $document->h2, $document->h3])),
            'content_hash' => hash('sha256', mb_substr($document->mainContentText, 0, 20000)),
            'word_count' => $document->wordCount,
            'canonical_url' => $document->canonicals[0] ?? null,
            'indexability_label' => $indexabilityLabel,
            'internal_links_count' => count($internalLinks),
            'internal_link_targets' => array_values(array_unique(array_slice(array_map(static fn (array $l): string => (string) ($l['href'] ?? ''), $internalLinks), 0, 50))),
            'external_links_count' => count($externalLinks),
            'images_count' => count($document->images),
            'images_missing_alt' => $imagesMissingAlt,
            'schema_types' => $schemaTypes,
            'schema_syntax_errors' => $schemaSyntaxErrors,
            'script_count' => $html !== '' ? preg_match_all('/<script\b/i', $html) : 0,
            'stylesheet_count' => $html !== '' ? preg_match_all('/<link[^>]+rel=["\']stylesheet["\']/i', $html) : 0,
            'response_time_ms' => $responseTimeMs,
            'html_size_bytes' => $htmlSizeBytes,
        ];
    }
}
