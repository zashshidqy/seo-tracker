<?php

namespace App\Services\Ai;

use App\Enums\GscReportType;
use App\Enums\IssueStatus;
use App\Enums\SyncStatus;
use App\Models\Article;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\SeoIssue;
use App\Services\Google\OAuth\GscConnectionService;
use App\Services\Seo\Crawler\SafeHttpFetcher;
use App\Services\Seo\Parser\HtmlDocumentParser;

class AiInputSanitizer
{
    public function __construct(
        private readonly SafeHttpFetcher $fetcher,
        private readonly HtmlDocumentParser $htmlParser,
        private readonly GscConnectionService $gscConnectionService,
    ) {}

    /**
     * Extract clean, bounded, sanitized article context for Gemini (never sends raw HTML).
     *
     * @return array{
     *     title: string,
     *     url: string,
     *     focus_keyword: string,
     *     h1: list<string>,
     *     h2: list<string>,
     *     meta_description: string,
     *     content_excerpt: string,
     *     gsc_queries: list<string>,
     *     content_source: string,
     *     input_chars: int
     * }
     */
    public function extractArticleContext(
        Article $article,
        bool $includeGscQueries = false,
        ?int $maxInputChars = null,
        ?string $manualExcerpt = null,
    ): array {
        $limit = max(500, $maxInputChars ?? (int) config('ai.limits.max_input_chars', 8000));

        $title = $this->sanitizePlainText((string) ($article->title ?? ''));
        $h1 = [];
        $h2 = [];
        $metaDescription = '';
        $bodyText = '';
        $source = 'metadata_only';

        if (filled($manualExcerpt)) {
            $bodyText = $this->sanitizeHtmlOrText((string) $manualExcerpt);
            $source = 'manual_excerpt';
        } else {
            $crawl = $this->fetcher->fetchHtml($article->url ?: $article->normalized_url);
            if ($crawl->successful && filled($crawl->body)) {
                $parsed = $this->htmlParser->parseFromCrawlResult($crawl);
                $title = $title !== '' ? $title : $this->sanitizePlainText((string) ($parsed->primaryTitle() ?? ''));
                $h1 = array_values(array_slice(array_map([$this, 'sanitizePlainText'], $parsed->h1), 0, 5));
                $h2 = array_values(array_slice(array_map([$this, 'sanitizePlainText'], $parsed->h2), 0, 15));
                $metaDescription = $this->sanitizePlainText((string) ($parsed->metaDescription ?? ''));
                $bodyText = $this->sanitizePlainText($parsed->mainContentText);
                $source = 'crawled_html';
            }
        }

        $gscQueries = $includeGscQueries ? $this->fetchBoundedGscQueries() : [];
        $seoIssues = $this->fetchOpenSeoIssues($article);

        // Reserve budget for metadata/headings/issues/queries, then truncate main content strictly to max_input_chars.
        $metadataBudget = mb_strlen($title)
            + mb_strlen((string) $article->url)
            + mb_strlen((string) ($article->focus_keyword ?? ''))
            + mb_strlen($metaDescription)
            + mb_strlen(implode(' ', $h1))
            + mb_strlen(implode(' ', $h2))
            + mb_strlen(implode(' ', $seoIssues))
            + mb_strlen(implode(' ', $gscQueries));

        $contentBudget = max(250, $limit - $metadataBudget);
        $truncatedBody = $this->truncate($bodyText, $contentBudget);

        return [
            'title' => $title !== '' ? $title : '(Tanpa Judul)',
            'url' => (string) ($article->url ?: $article->normalized_url),
            'focus_keyword' => $this->sanitizePlainText((string) ($article->focus_keyword ?? '')),
            'h1' => array_values(array_filter($h1, static fn (string $v): bool => $v !== '')),
            'h2' => array_values(array_filter($h2, static fn (string $v): bool => $v !== '')),
            'meta_description' => $this->truncate($metaDescription, 320),
            'content_excerpt' => $truncatedBody,
            'seo_issues' => $seoIssues,
            'gsc_queries' => $gscQueries,
            'content_source' => $source,
            'input_chars' => $metadataBudget + mb_strlen($truncatedBody),
        ];
    }

    /**
     * Strip HTML tags (including script/style/nav/footer/noscript), redact obvious tokens/emails, and normalize whitespace.
     */
    public function sanitizeHtmlOrText(string $input): string
    {
        $withoutBlocks = preg_replace(
            '#<(script|style|noscript|nav|footer|iframe|svg)\b[^>]*>.*?</\1>#is',
            ' ',
            $input
        ) ?? $input;

        $stripped = html_entity_decode(strip_tags($withoutBlocks), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return $this->sanitizePlainText($stripped);
    }

    public function sanitizePlainText(string $text): string
    {
        // Remove control characters except standard spacing.
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', $text) ?? $text;

        // Redact accidental API keys, bearer tokens, and email addresses before sending externally.
        $clean = preg_replace(
            '/(AIza[0-9A-Za-z\-_]{20,}|GOCSPX-[0-9A-Za-z\-_]+|ya29\.[0-9A-Za-z\-_\.]+|Bearer\s+\S+)/i',
            '[REDACTED]',
            $clean
        ) ?? $clean;

        $clean = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[EMAIL_REDACTED]', $clean) ?? $clean;

        $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;

        return trim($clean);
    }

    public function truncate(string $text, int $maxChars): string
    {
        if ($maxChars <= 0 || $text === '') {
            return '';
        }

        if (mb_strlen($text) <= $maxChars) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, max(1, $maxChars - 3))).'...';
    }

    /**
     * Fetch concise open SEO Checker issues from the article's latest audit (if available).
     *
     * @return list<string>
     */
    private function fetchOpenSeoIssues(Article $article): array
    {
        if (! $article->exists) {
            return [];
        }

        $latestAudit = $article->latestAudit()->first();
        if ($latestAudit === null) {
            return [];
        }

        return SeoIssue::query()
            ->where('audit_id', $latestAudit->id)
            ->whereIn('status', [IssueStatus::Open->value, IssueStatus::InProgress->value])
            ->orderBy('id')
            ->limit(10)
            ->get(['severity', 'title'])
            ->map(fn (SeoIssue $issue): string => sprintf(
                '[%s] %s',
                strtoupper($issue->severity->value),
                $this->sanitizePlainText((string) $issue->title)
            ))
            ->filter(static fn (string $line): bool => $line !== '')
            ->values()
            ->all();
    }

    /**
     * Fetch at most N top GSC query strings from the latest completed query sync run.
     *
     * @return list<string>
     */
    private function fetchBoundedGscQueries(): array
    {
        $connection = $this->gscConnectionService->activeConnection();
        if ($connection === null || blank($connection->property_url)) {
            return [];
        }

        $latestQueryRun = GscSyncRun::query()
            ->where('connection_id', $connection->id)
            ->where('property_url', (string) $connection->property_url)
            ->where('report_type', GscReportType::Web->value)
            ->whereIn('status', [SyncStatus::Completed->value, SyncStatus::Partial->value])
            ->latest('id')
            ->limit(30)
            ->get()
            ->first(static fn (GscSyncRun $run): bool => array_values((array) $run->dimension_schema) === ['query']);

        if ($latestQueryRun === null) {
            return [];
        }

        $limit = max(1, (int) config('ai.limits.max_gsc_queries', 15));

        return GscPerformanceRow::query()
            ->where('sync_run_id', $latestQueryRun->id)
            ->orderByDesc('clicks')
            ->orderByDesc('impressions')
            ->limit($limit)
            ->get()
            ->map(fn (GscPerformanceRow $row): string => $this->sanitizePlainText((string) ($row->dimensions['query'] ?? '')))
            ->filter(static fn (string $q): bool => $q !== '')
            ->values()
            ->all();
    }
}
