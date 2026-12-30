<?php

namespace App\Services\Competitors;

use App\Enums\ArticleSource;
use App\Enums\AuditStatus;
use App\Enums\WebsitePlatform;
use App\Enums\WebsiteVerificationStatus;
use App\Models\Article;
use App\Models\Audit;
use App\Models\Company;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteChangeLog;
use App\Services\ActivityLogger;
use App\Services\Articles\UrlNormalizer;
use App\Services\Seo\Crawler\SafeHttpFetcher;
use App\Services\Seo\NativeSeoIntelligenceService;
use App\Services\Seo\SeoAuditService;
use App\Services\Sitemap\SitemapParser;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Unified SEO Analysis Engine for BOTH Own Websites and Competitor Websites.
 *
 * Uses the exact same SafeHttpFetcher, HtmlDocumentParser, SeoAuditService (21 rules),
 * and NativeSeoIntelligenceService for both targets — zero duplicated analysis logic,
 * zero paid SERP APIs, zero fabricated private search data.
 */
class UnifiedCompetitorAnalysisService
{
    private const STOPWORDS = [
        'dan', 'yang', 'untuk', 'dengan', 'dari', 'pada', 'adalah', 'dalam', 'atau', 'akan',
        'ini', 'itu', 'ke', 'di', 'the', 'and', 'for', 'with', 'from', 'your', 'that', 'this',
        'are', 'how', 'best', 'cara', 'tips', 'panduan', 'tentang', 'kami', 'anda', 'lebih',
        'bisa', 'oleh', 'juga', 'sebagai', 'tidak', 'apa', 'ada', 'kami', 'kita', 'home', 'page',
    ];

    public function __construct(
        private readonly UrlNormalizer $urlNormalizer,
        private readonly SafeHttpFetcher $fetcher,
        private readonly SitemapParser $sitemapParser,
        private readonly SeoAuditService $auditService,
        private readonly NativeSeoIntelligenceService $intelligence,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Register a competitor website using only public information (no CMS login or API key).
     */
    public function createCompetitor(
        Company $company,
        User $actor,
        string $name,
        string $rawUrl,
        ?string $description = null,
        ?string $ipAddress = null,
    ): Website {
        $normalizedBase = $this->normalizeBaseUrl($rawUrl);
        $domain = (string) $this->urlNormalizer->extractHost($normalizedBase);
        $domain = preg_replace('/^www\./', '', strtolower($domain)) ?? strtolower($domain);

        if ($domain === '' || $domain === 'localhost' || filter_var($domain, FILTER_VALIDATE_IP) !== false) {
            throw new InvalidArgumentException('URL kompetitor harus berupa domain publik yang valid.');
        }

        $existing = Website::query()
            ->where('company_id', $company->id)
            ->where('ownership_type', 'competitor')
            ->whereRaw('LOWER(domain) = ?', [$domain])
            ->first();

        if ($existing !== null) {
            throw new InvalidArgumentException("Kompetitor dengan domain {$domain} sudah terdaftar di workspace ini.");
        }

        $website = Website::query()->create([
            'company_id' => $company->id,
            'ownership_type' => 'competitor',
            'name' => trim($name),
            'domain' => $domain,
            'base_url' => $normalizedBase,
            'platform' => WebsitePlatform::Other,
            'description' => filled($description) ? trim((string) $description) : null,
            'status' => 'active',
            'verification_status' => WebsiteVerificationStatus::Unverified,
            'gsc_connection_status' => 'not_connected',
            'weekly_monitoring_enabled' => true,
            'created_by' => $actor->id,
        ]);

        // Ensure homepage exists as the first public page candidate
        $this->upsertPublicPage($website, $normalizedBase, $website->name, $actor);

        $this->activityLogger->log(
            action: 'competitor.created',
            actor: $actor,
            subject: $website,
            metadata: ['domain' => $domain, 'base_url' => $normalizedBase],
            ipAddress: $ipAddress,
        );

        return $website;
    }

    /**
     * Unified public crawl & SEO analysis for EITHER an Own Website or a Competitor Website.
     *
     * @return array{
     *     robots_status: string,
     *     sitemap_url: ?string,
     *     discovered_urls: int,
     *     audited_pages: int,
     *     changes_detected: int
     * }
     */
    public function crawlAndAnalyzeWebsite(
        Website $website,
        ?User $actor = null,
        int $maxPages = 15,
        bool $runSync = true,
    ): array {
        $maxPages = max(1, min(30, $maxPages));

        // 1. Check robots.txt & sitemap safely (public HTTP only)
        $probe = $this->probeRobotsAndSitemap($website);
        $website->forceFill([
            'robots_status' => $probe['robots_status'],
            'sitemap_url' => $probe['sitemap_url'] ?? $website->sitemap_url,
        ])->save();

        // 2. Collect candidate public URLs (homepage + sitemap URLs)
        $candidateUrls = [$this->normalizeBaseUrl($website->base_url)];

        if (filled($website->sitemap_url)) {
            $sitemapUrls = $this->discoverUrlsFromSitemap((string) $website->sitemap_url, $website->domain, $maxPages);
            $candidateUrls = array_values(array_unique(array_merge($candidateUrls, $sitemapUrls)));
        }

        // Also include existing active pages for this website so weekly re-crawl detects changes
        $existingUrls = Article::query()
            ->where('website_id', $website->id)
            ->where('is_active', true)
            ->orderBy('last_audited_at')
            ->limit($maxPages)
            ->pluck('normalized_url')
            ->all();

        $candidateUrls = array_slice(array_values(array_unique(array_merge($candidateUrls, $existingUrls))), 0, $maxPages);

        $discoveredNew = 0;
        $auditedCount = 0;
        $changesCount = 0;

        foreach ($candidateUrls as $url) {
            [$article, $wasCreated] = $this->upsertPublicPage($website, $url, null, $actor);
            if ($wasCreated) {
                $discoveredNew++;
                if ($website->last_crawled_at !== null) {
                    WebsiteChangeLog::query()->create([
                        'company_id' => $website->company_id,
                        'website_id' => $website->id,
                        'article_id' => $article->id,
                        'page_url' => $article->normalized_url,
                        'change_type' => 'new_page_discovered',
                        'summary' => 'Halaman publik baru terdeteksi saat crawl berkala.',
                        'previous_value' => null,
                        'current_value' => $article->normalized_url,
                        'detected_at' => now(),
                    ]);
                    $changesCount++;
                }
            }

            $previousAudit = Audit::query()
                ->where('article_id', $article->id)
                ->whereIn('status', [AuditStatus::Completed->value, AuditStatus::Partial->value])
                ->latest('id')
                ->first();

            $newAudit = $this->auditService->requestAudit(
                article: $article,
                actor: $actor,
                runSync: $runSync,
            );

            $auditedCount++;

            if ($runSync && $previousAudit !== null && in_array($newAudit->status, [AuditStatus::Completed, AuditStatus::Partial], true)) {
                $changesCount += $this->detectAndRecordPageChanges($website, $article, $previousAudit, $newAudit);
            }
        }

        $totalPages = Article::query()->where('website_id', $website->id)->where('is_active', true)->count();

        $website->forceFill([
            'last_crawled_at' => now(),
            'last_synced_at' => now(),
            'last_sync_status' => 'completed',
            'pages_count' => $totalPages,
            'articles_count' => $totalPages,
        ])->save();

        return [
            'robots_status' => $probe['robots_status'],
            'sitemap_url' => $website->sitemap_url,
            'discovered_urls' => $discoveredNew,
            'audited_pages' => $auditedCount,
            'changes_detected' => $changesCount,
        ];
    }

    /**
     * Compare two real crawl snapshots of a page and record concrete HTML/parsed changes.
     */
    public function detectAndRecordPageChanges(
        Website $website,
        Article $article,
        Audit $previous,
        Audit $current,
    ): int {
        $prev = is_array($previous->page_metrics) ? $previous->page_metrics : [];
        $curr = is_array($current->page_metrics) ? $current->page_metrics : [];

        $changes = [];

        if (($prev['title'] ?? null) !== ($curr['title'] ?? null) && ($curr['title'] ?? null) !== null) {
            $changes[] = [
                'change_type' => 'title_changed',
                'summary' => 'Title halaman berubah.',
                'previous_value' => (string) ($prev['title'] ?? '(kosong)'),
                'current_value' => (string) $curr['title'],
            ];
        }

        if (($prev['meta_description'] ?? null) !== ($curr['meta_description'] ?? null)) {
            $changes[] = [
                'change_type' => 'meta_description_changed',
                'summary' => 'Meta description halaman diperbarui.',
                'previous_value' => (string) ($prev['meta_description'] ?? '(kosong)'),
                'current_value' => (string) ($curr['meta_description'] ?? '(kosong)'),
            ];
        }

        if (($prev['h1'] ?? null) !== ($curr['h1'] ?? null)) {
            $changes[] = [
                'change_type' => 'h1_changed',
                'summary' => 'Heading H1 berubah.',
                'previous_value' => (string) ($prev['h1'] ?? '(kosong)'),
                'current_value' => (string) ($curr['h1'] ?? '(kosong)'),
            ];
        }

        if (($prev['headings_hash'] ?? null) !== null && ($curr['headings_hash'] ?? null) !== null && $prev['headings_hash'] !== $curr['headings_hash']) {
            $prevH2 = is_array($prev['h2_list'] ?? null) ? count($prev['h2_list']) : 0;
            $currH2 = is_array($curr['h2_list'] ?? null) ? count($curr['h2_list']) : 0;
            $changes[] = [
                'change_type' => 'headings_changed',
                'summary' => $currH2 > $prevH2 ? "Struktur heading bertambah (H2: {$prevH2} → {$currH2})." : "Struktur heading diperbarui (H2: {$prevH2} → {$currH2}).",
                'previous_value' => "H2 count: {$prevH2}",
                'current_value' => "H2 count: {$currH2}",
            ];
        }

        if (($prev['content_hash'] ?? null) !== null && ($curr['content_hash'] ?? null) !== null && $prev['content_hash'] !== $curr['content_hash']) {
            $prevWords = (int) ($prev['word_count'] ?? 0);
            $currWords = (int) ($curr['word_count'] ?? 0);
            $changes[] = [
                'change_type' => 'content_updated',
                'summary' => "Konten halaman diperbarui ({$prevWords} → {$currWords} kata).",
                'previous_value' => "{$prevWords} kata",
                'current_value' => "{$currWords} kata",
            ];
        }

        $prevSchema = is_array($prev['schema_types'] ?? null) ? $prev['schema_types'] : [];
        $currSchema = is_array($curr['schema_types'] ?? null) ? $curr['schema_types'] : [];
        sort($prevSchema);
        sort($currSchema);
        if ($prevSchema !== $currSchema) {
            $changes[] = [
                'change_type' => 'schema_changed',
                'summary' => 'Structured data (Schema.org) berubah.',
                'previous_value' => implode(', ', $prevSchema) ?: '(tidak ada)',
                'current_value' => implode(', ', $currSchema) ?: '(tidak ada)',
            ];
        }

        if ($previous->http_status !== null && $current->http_status !== null && $previous->http_status !== $current->http_status) {
            $changes[] = [
                'change_type' => 'http_status_changed',
                'summary' => "HTTP status berubah ({$previous->http_status} → {$current->http_status}).",
                'previous_value' => (string) $previous->http_status,
                'current_value' => (string) $current->http_status,
            ];
        }

        $prevLinks = (int) ($prev['internal_links_count'] ?? 0);
        $currLinks = (int) ($curr['internal_links_count'] ?? 0);
        if ($prev !== [] && abs($currLinks - $prevLinks) >= 2) {
            $changes[] = [
                'change_type' => 'links_changed',
                'summary' => "Jumlah internal link berubah ({$prevLinks} → {$currLinks}).",
                'previous_value' => (string) $prevLinks,
                'current_value' => (string) $currLinks,
            ];
        }

        foreach ($changes as $change) {
            WebsiteChangeLog::query()->create([
                'company_id' => $website->company_id,
                'website_id' => $website->id,
                'article_id' => $article->id,
                'page_url' => $article->normalized_url,
                'change_type' => $change['change_type'],
                'summary' => $change['summary'],
                'previous_value' => $change['previous_value'],
                'current_value' => $change['current_value'],
                'detected_at' => now(),
            ]);
        }

        return count($changes);
    }

    /**
     * Extract factual Topics & Keyword Candidates from crawled public HTML (Title, H1, H2, Meta, URL).
     * Never claims these keywords generate Google traffic.
     *
     * @return list<array{topic: string, frequency: int, source_label: string, sample_urls: list<string>}>
     */
    public function extractKeywordAndTopicIntelligence(Website $website): array
    {
        $articles = Article::query()
            ->where('website_id', $website->id)
            ->where('is_active', true)
            ->with('latestAudit')
            ->get();

        /** @var array<string, array{frequency: int, urls: array<string, true>}> $phraseMap */
        $phraseMap = [];

        foreach ($articles as $article) {
            $metrics = is_array($article->latestAudit?->page_metrics) ? $article->latestAudit->page_metrics : [];
            $textSources = array_filter([
                $article->title,
                $metrics['title'] ?? null,
                $metrics['h1'] ?? null,
                ...(is_array($metrics['h2_list'] ?? null) ? $metrics['h2_list'] : []),
            ], static fn ($v): bool => is_string($v) && trim($v) !== '');

            $seenOnPage = [];
            foreach ($textSources as $rawText) {
                foreach ($this->extractMeaningfulPhrases($rawText) as $phrase) {
                    if (isset($seenOnPage[$phrase])) {
                        continue;
                    }
                    $seenOnPage[$phrase] = true;
                    if (! isset($phraseMap[$phrase])) {
                        $phraseMap[$phrase] = ['frequency' => 0, 'urls' => []];
                    }
                    $phraseMap[$phrase]['frequency']++;
                    $phraseMap[$phrase]['urls'][$article->normalized_url] = true;
                }
            }
        }

        uasort($phraseMap, static fn (array $a, array $b): int => $b['frequency'] <=> $a['frequency']);

        $topics = [];
        foreach (array_slice($phraseMap, 0, 35, true) as $phrase => $data) {
            $topics[] = [
                'topic' => $phrase,
                'frequency' => $data['frequency'],
                'source_label' => 'Keyword found in content',
                'sample_urls' => array_slice(array_keys($data['urls']), 0, 3),
            ];
        }

        return $topics;
    }

    /**
     * Analyze observed internal links, Potential Orphan Pages, Structured Data, and Crawler Performance Observations.
     *
     * @return array<string, mixed>
     */
    public function analyzeLinksSchemaAndPerformance(Website $website): array
    {
        $articles = Article::query()
            ->where('website_id', $website->id)
            ->where('is_active', true)
            ->with('latestAudit')
            ->get();

        $inboundCounts = [];
        foreach ($articles as $art) {
            $inboundCounts[rtrim($art->normalized_url, '/')] = 0;
        }

        $schemaTypeFrequency = [];
        $pagesWithSchema = 0;
        $pagesWithSchemaErrors = 0;
        $totalInternalLinks = 0;
        $totalExternalLinks = 0;
        $responseTimes = [];
        $payloadSizes = [];
        $pagePerformanceRows = [];

        foreach ($articles as $art) {
            $audit = $art->latestAudit;
            $metrics = is_array($audit?->page_metrics) ? $audit->page_metrics : [];

            $intCount = (int) ($metrics['internal_links_count'] ?? 0);
            $extCount = (int) ($metrics['external_links_count'] ?? 0);
            $totalInternalLinks += $intCount;
            $totalExternalLinks += $extCount;

            foreach ((array) ($metrics['internal_link_targets'] ?? []) as $target) {
                $normTarget = rtrim((string) $target, '/');
                if (array_key_exists($normTarget, $inboundCounts)) {
                    $inboundCounts[$normTarget]++;
                }
            }

            $schemas = is_array($metrics['schema_types'] ?? null) ? $metrics['schema_types'] : [];
            if ($schemas !== []) {
                $pagesWithSchema++;
                foreach ($schemas as $st) {
                    $schemaTypeFrequency[$st] = ($schemaTypeFrequency[$st] ?? 0) + 1;
                }
            }
            if ((int) ($metrics['schema_syntax_errors'] ?? 0) > 0) {
                $pagesWithSchemaErrors++;
            }

            if ($audit !== null && $audit->response_time_ms !== null) {
                $responseTimes[] = (int) $audit->response_time_ms;
            }
            if ($audit !== null && $audit->html_size_bytes !== null) {
                $payloadSizes[] = (int) $audit->html_size_bytes;
            }

            if ($audit !== null) {
                $pagePerformanceRows[] = [
                    'article_id' => $art->id,
                    'title' => $art->title ?: $art->normalized_url,
                    'url' => $art->normalized_url,
                    'http_status' => $audit->http_status,
                    'response_time_ms' => $audit->response_time_ms,
                    'html_size_kb' => $audit->html_size_bytes !== null ? round($audit->html_size_bytes / 1024, 1) : null,
                    'images_count' => (int) ($metrics['images_count'] ?? 0),
                    'images_missing_alt' => (int) ($metrics['images_missing_alt'] ?? 0),
                    'script_count' => (int) ($metrics['script_count'] ?? 0),
                    'stylesheet_count' => (int) ($metrics['stylesheet_count'] ?? 0),
                    'indexability_label' => (string) ($metrics['indexability_label'] ?? 'Google Index Status Unknown'),
                    'schema_types' => $schemas,
                    'checked_at' => $audit->completed_at,
                ];
            }
        }

        arsort($schemaTypeFrequency);

        $baseTrimmed = rtrim($this->normalizeBaseUrl($website->base_url), '/');
        $potentialOrphans = $articles
            ->filter(static function (Article $art) use ($inboundCounts, $baseTrimmed): bool {
                $norm = rtrim($art->normalized_url, '/');

                return $norm !== $baseTrimmed && ($inboundCounts[$norm] ?? 0) === 0;
            })
            ->values();

        $auditedTotal = count($pagePerformanceRows);

        return [
            'links' => [
                'total_internal_links' => $totalInternalLinks,
                'total_external_links' => $totalExternalLinks,
                'potential_orphans' => $potentialOrphans,
                'inbound_counts' => $inboundCounts,
                'scope_note' => 'Deteksi "Potential Orphan Page" dihitung dari halaman yang berhasil di-crawl. Cakupan crawl terbatas bukan peta internal link menyeluruh.',
            ],
            'schema' => [
                'pages_with_schema' => $pagesWithSchema,
                'schema_coverage_pct' => $auditedTotal > 0 ? round(($pagesWithSchema / $auditedTotal) * 100, 1) : 0.0,
                'pages_with_syntax_errors' => $pagesWithSchemaErrors,
                'types' => $schemaTypeFrequency,
                'rich_result_note' => 'Keberadaan Schema.org tidak menjamin halaman otomatis mendapatkan Google Rich Result.',
            ],
            'performance' => [
                'measurement_source' => 'Crawler Observation (HTML HTTP Timing & Payload)',
                'avg_response_time_ms' => $responseTimes !== [] ? (int) round(array_sum($responseTimes) / count($responseTimes)) : null,
                'avg_html_size_kb' => $payloadSizes !== [] ? round((array_sum($payloadSizes) / count($payloadSizes)) / 1024, 1) : null,
                'pages' => $pagePerformanceRows,
                'field_data_note' => 'Data Field CrUX (LCP/INP/CLS pengguna nyata) tidak tersedia dari crawler HTML. Nilai di atas adalah Crawler Observation murni.',
            ],
        ];
    }

    /**
     * Full Website-Level Comparison + Content Gap + Prioritized Recommendation Engine.
     *
     * @return array<string, mixed>
     */
    public function compareWebsites(Website $ownWebsite, Website $competitorWebsite): array
    {
        $company = $ownWebsite->company;
        $ownOverview = $this->intelligence->websiteOverview($company, $ownWebsite);
        $compOverview = $this->intelligence->websiteOverview($company, $competitorWebsite);

        $ownDeep = $this->analyzeLinksSchemaAndPerformance($ownWebsite);
        $compDeep = $this->analyzeLinksSchemaAndPerformance($competitorWebsite);

        $ownTopics = collect($this->extractKeywordAndTopicIntelligence($ownWebsite))->keyBy('topic');
        $compTopics = collect($this->extractKeywordAndTopicIntelligence($competitorWebsite))->keyBy('topic');

        $sharedTopics = [];
        $missingOnOwn = [];
        $uniqueOwn = [];

        foreach ($compTopics as $topic => $data) {
            if ($ownTopics->has($topic)) {
                $sharedTopics[] = [
                    'topic' => $topic,
                    'own_frequency' => $ownTopics->get($topic)['frequency'],
                    'competitor_frequency' => $data['frequency'],
                    'competitor_urls' => $data['sample_urls'],
                ];
            } else {
                $missingOnOwn[] = $data;
            }
        }

        foreach ($ownTopics as $topic => $data) {
            if (! $compTopics->has($topic)) {
                $uniqueOwn[] = $data;
            }
        }

        $recommendations = $this->buildPrioritizedRecommendations(
            $ownWebsite,
            $competitorWebsite,
            $ownOverview,
            $compOverview,
            $ownDeep,
            $compDeep,
            $missingOnOwn,
        );

        return [
            'own_website' => $ownWebsite,
            'competitor_website' => $competitorWebsite,
            'own_overview' => $ownOverview,
            'competitor_overview' => $compOverview,
            'own_deep' => $ownDeep,
            'competitor_deep' => $compDeep,
            'content_gap' => [
                'shared_topics' => array_slice($sharedTopics, 0, 20),
                'missing_on_own' => array_slice($missingOnOwn, 0, 20),
                'unique_own' => array_slice($uniqueOwn, 0, 15),
            ],
            'recommendations' => $recommendations,
            'own_recent_changes' => WebsiteChangeLog::query()->where('website_id', $ownWebsite->id)->latest('detected_at')->limit(10)->get(),
            'competitor_recent_changes' => WebsiteChangeLog::query()->where('website_id', $competitorWebsite->id)->latest('detected_at')->limit(10)->get(),
            'disclaimer' => 'Perbandingan berbasis data HTML publik yang berhasil di-crawl. Jumlah halaman lebih banyak bukan jaminan kualitas lebih baik, dan satu perbedaan bukan bukti kausalitas tunggal atas ranking Google.',
        ];
    }

    /**
     * Generate a clean, factual Markdown report for Competitor Comparison export.
     */
    public function exportComparisonMarkdown(Website $ownWebsite, Website $competitorWebsite): string
    {
        $data = $this->compareWebsites($ownWebsite, $competitorWebsite);
        $lines = [
            "# Competitor Comparison Report — {$ownWebsite->domain} vs {$competitorWebsite->domain}",
            '',
            'Generated: '.now()->timezone(config('app.timezone'))->format('Y-m-d H:i T'),
            'Engine: '.NativeSeoIntelligenceService::ENGINE_VERSION,
            '',
            '> '.$data['disclaimer'],
            '',
            '## 1. Website-Level Comparison (Public Data Only)',
            '| Metric | Own Website ('.$ownWebsite->domain.') | Competitor ('.$competitorWebsite->domain.') |',
            '|---|---:|---:|',
            '| Audited Pages | '.$data['own_overview']['audited_pages'].' / '.$data['own_overview']['total_pages'].' | '.$data['competitor_overview']['audited_pages'].' / '.$data['competitor_overview']['total_pages'].' |',
            '| Schema Coverage | '.$data['own_deep']['schema']['schema_coverage_pct'].'% | '.$data['competitor_deep']['schema']['schema_coverage_pct'].'% |',
            '| Avg Response Time (Crawler) | '.($data['own_deep']['performance']['avg_response_time_ms'] ?? 'N/A').' ms | '.($data['competitor_deep']['performance']['avg_response_time_ms'] ?? 'N/A').' ms |',
            '| Private GSC Search Data | Connected / Workspace Scoped | Private Search Performance Data — Not Available |',
            '',
            '## 2. Content Gap — Topics Covered by Competitor but Missing on Own Website',
        ];

        if ($data['content_gap']['missing_on_own'] === []) {
            $lines[] = '- Belum ada gap topik terdeteksi (pastikan kedua website sudah di-crawl).';
        } else {
            foreach ($data['content_gap']['missing_on_own'] as $gap) {
                $url = $gap['sample_urls'][0] ?? '';
                $lines[] = "- **{$gap['topic']}** (ditemukan di {$gap['frequency']} halaman kompetitor; contoh: {$url})";
            }
        }

        $lines[] = '';
        $lines[] = '## 3. Prioritized Recommendations';
        foreach ($data['recommendations'] as $idx => $rec) {
            $n = $idx + 1;
            $lines[] = "### {$n}. [{$rec['priority']}] {$rec['finding']} ({$rec['evidence_type']})";
            $lines[] = "- **Evidence:** {$rec['evidence']}";
            $lines[] = "- **Comparison:** {$rec['comparison']}";
            $lines[] = "- **Opportunity:** {$rec['opportunity']}";
            $lines[] = "- **Action:** {$rec['action']}";
            $lines[] = "- **Validation:** {$rec['validation']}";
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $ownOverview
     * @param  array<string, mixed>  $compOverview
     * @param  array<string, mixed>  $ownDeep
     * @param  array<string, mixed>  $compDeep
     * @param  list<array<string, mixed>>  $missingOnOwn
     * @return list<array<string, string>>
     */
    private function buildPrioritizedRecommendations(
        Website $own,
        Website $comp,
        array $ownOverview,
        array $compOverview,
        array $ownDeep,
        array $compDeep,
        array $missingOnOwn,
    ): array {
        $recs = [];
        $ownPillars = collect($ownOverview['pillars'])->keyBy('key');
        $compPillars = collect($compOverview['pillars'])->keyBy('key');

        // 1. Critical technical problems
        $ownTech = $ownPillars->get('technical_health')['score'] ?? null;
        $compTech = $compPillars->get('technical_health')['score'] ?? null;
        if ($ownTech !== null && $ownTech < 80.0) {
            $recs[] = [
                'priority' => '1 — Critical Technical',
                'evidence_type' => 'Verified Finding',
                'finding' => "Technical Health {$own->domain} berada di {$ownTech}/100.",
                'evidence' => "Hasil audit crawler terhadap {$ownOverview['audited_pages']} halaman aktif pada {$own->base_url}.",
                'comparison' => $compTech !== null ? "Kompetitor {$comp->domain} mencatat Technical Health {$compTech}/100." : 'Belum ada data teknis pembanding dari kompetitor.',
                'opportunity' => 'Memperbaiki canonical, robots, HTTPS, dan HTTP status meningkatkan keandalan crawling.',
                'action' => 'Buka tab SEO Issues dan selesaikan seluruh temuan kategori Technical SEO prioritas Critical/High.',
                'validation' => 'Jalankan ulang Site Audit / Validate Fix setelah perubahan diterapkan.',
            ];
        }

        // 2. On-page metadata problems
        $missingMeta = (int) ($ownOverview['architecture_facts']['missing_meta_issues'] ?? 0);
        if ($missingMeta > 0) {
            $recs[] = [
                'priority' => '2 — On-Page Metadata',
                'evidence_type' => 'Verified Finding',
                'finding' => "Terdeteksi {$missingMeta} temuan meta description yang kosong atau belum optimal pada {$own->domain}.",
                'evidence' => "Audit HTML pada halaman aktif {$own->domain} tidak menemukan tag meta description sesuai panjang optimal.",
                'comparison' => "Kompetitor {$comp->domain} memiliki ".(int) ($compOverview['architecture_facts']['missing_meta_issues'] ?? 0).' temuan meta description terbuka.',
                'opportunity' => 'Meta description yang jelas meningkatkan kejelasan snippet di hasil pencarian.',
                'action' => 'Lengkapi meta description unik 120–160 karakter pada setiap halaman prioritas.',
                'validation' => 'Jalankan Validate Fix pada detail halaman terkait dan pastikan check meta_description berstatus PASS.',
            ];
        }

        // 3. Structured Data gap
        $ownSchemaPct = (float) ($ownDeep['schema']['schema_coverage_pct'] ?? 0);
        $compSchemaPct = (float) ($compDeep['schema']['schema_coverage_pct'] ?? 0);
        if ($compSchemaPct > $ownSchemaPct + 10.0) {
            $compTypes = implode(', ', array_slice(array_keys($compDeep['schema']['types'] ?? []), 0, 4)) ?: 'Schema.org';
            $recs[] = [
                'priority' => '3 — Structured Data',
                'evidence_type' => 'Potential Issue',
                'finding' => "Cakupan Structured Data {$own->domain} ({$ownSchemaPct}%) lebih rendah dibanding {$comp->domain} ({$compSchemaPct}%).",
                'evidence' => "JSON-LD/Microdata terdeteksi pada {$ownDeep['schema']['pages_with_schema']} halaman sendiri vs {$compDeep['schema']['pages_with_schema']} halaman kompetitor ({$compTypes}).",
                'comparison' => "Kompetitor menggunakan schema {$compTypes} pada lebih banyak halaman publiknya.",
                'opportunity' => 'Menambahkan JSON-LD yang valid membantu mesin pencari memahami entitas halaman (tanpa menjanjikan Rich Result).',
                'action' => 'Tambahkan markup JSON-LD yang relevan (mis. Article, FAQPage, Organization, Product) pada template halaman.',
                'validation' => 'Crawl ulang halaman dan pastikan schema_types terdeteksi dengan 0 syntax errors.',
            ];
        }

        // 4. Content Gap (Missing Topics)
        if ($missingOnOwn !== []) {
            $topGap = array_slice($missingOnOwn, 0, 5);
            $topicNames = implode(', ', array_map(static fn (array $t): string => '"'.$t['topic'].'"', $topGap));
            $sampleUrl = $topGap[0]['sample_urls'][0] ?? $comp->base_url;
            $recs[] = [
                'priority' => '4 — Missing Relevant Content',
                'evidence_type' => 'Recommendation',
                'finding' => count($missingOnOwn)." topik ditemukan pada konten {$comp->domain} tetapi belum terdeteksi pada {$own->domain}.",
                'evidence' => "Ekstraksi judul & heading H1/H2 kompetitor (contoh URL: {$sampleUrl}) memuat topik {$topicNames}.",
                'comparison' => "Topik {$topicNames} belum muncul di judul atau heading halaman yang teraudit pada {$own->domain}.",
                'opportunity' => 'Menambah cakupan topik yang relevan dengan audiens dapat memperluas peluang visibilitas organik.',
                'action' => 'Evaluasi relevansi bisnis topik tersebut lalu buat halaman/artikel baru atau perluas subtopik pada halaman terkait.',
                'validation' => 'Tambahkan halaman baru ke Pages & Content, jalankan audit, lalu pantau di Content Gap comparison.',
            ];
        }

        // 5. Internal Link / Potential Orphan Pages
        $orphansCount = $ownDeep['links']['potential_orphans'] instanceof Collection
            ? $ownDeep['links']['potential_orphans']->count()
            : 0;
        if ($orphansCount > 0) {
            $recs[] = [
                'priority' => '5 — Internal Linking',
                'evidence_type' => 'Potential Issue',
                'finding' => "Terdapat {$orphansCount} Potential Orphan Page pada cakupan crawl {$own->domain}.",
                'evidence' => 'Halaman tersebut belum menerima inbound internal link dari halaman lain yang berhasil di-crawl.',
                'comparison' => "Kompetitor {$comp->domain} memiliki {$compDeep['links']['total_internal_links']} internal link teramati vs {$ownDeep['links']['total_internal_links']} pada {$own->domain}.",
                'opportunity' => 'Menghubungkan halaman terisolasi membantu crawler dan pengguna menemukan konten penting lebih cepat.',
                'action' => 'Tambahkan tautan internal kontekstual dari artikel atau halaman hub yang relevan.',
                'validation' => 'Jalankan ulang crawl website dan periksa apakah halaman keluar dari daftar Potential Orphan Page.',
            ];
        }

        // 6. Crawler Performance Observation
        $ownMs = $ownDeep['performance']['avg_response_time_ms'] ?? null;
        $compMs = $compDeep['performance']['avg_response_time_ms'] ?? null;
        if ($ownMs !== null && $ownMs > 800) {
            $recs[] = [
                'priority' => '6 — Page Performance',
                'evidence_type' => 'Potential Issue',
                'finding' => "Rata-rata waktu respons HTML crawler {$own->domain} adalah {$ownMs} ms.",
                'evidence' => 'Diukur langsung dari durasi HTTP GET crawler saat audit halaman (Crawler Observation, bukan CrUX field data).',
                'comparison' => $compMs !== null ? "Kompetitor {$comp->domain} mencatat rata-rata {$compMs} ms pada pengukuran crawler yang sama." : 'Belum ada data waktu respons pembanding.',
                'opportunity' => 'Optimasi server response time (caching halaman, optimasi query/CDN) mempercepat pengalaman pengguna dan crawling.',
                'action' => 'Aktifkan page caching / CDN dan kompresi HTML/asset pada server website Anda.',
                'validation' => 'Jalankan ulang audit halaman dan bandingkan nilai response_time_ms pada tab Performance.',
            ];
        }

        if ($recs === []) {
            $recs[] = [
                'priority' => 'Info — Insufficient Data',
                'evidence_type' => 'Unavailable Data',
                'finding' => 'Belum cukup data hasil crawl untuk menghasilkan rekomendasi perbandingan yang spesifik.',
                'evidence' => "Own audited: {$ownOverview['audited_pages']}, Competitor audited: {$compOverview['audited_pages']}.",
                'comparison' => 'Jalankan crawl pada kedua website agar seluruh pilar teknis, konten, link, dan schema dapat dibandingkan.',
                'opportunity' => 'Data crawl lengkap memungkinkan identifikasi gap teknis dan topik secara otomatis.',
                'action' => 'Klik "Crawl & Analyze" pada website sendiri dan website kompetitor.',
                'validation' => 'Buka kembali halaman Compare My Website setelah crawl selesai.',
            ];
        }

        return $recs;
    }

    /**
     * @return array{robots_status: string, sitemap_url: ?string}
     */
    private function probeRobotsAndSitemap(Website $website): array
    {
        $base = rtrim($this->normalizeBaseUrl($website->base_url), '/');
        $robotsStatus = 'unreachable';
        $detectedSitemap = null;

        try {
            $robotsResp = Http::withHeaders(['User-Agent' => (string) config('seo.crawler.user_agent', 'SEOTrackerBot/1.0')])
                ->timeout(8)
                ->get($base.'/robots.txt');

            if ($robotsResp->successful()) {
                $robotsStatus = 'accessible';
                if (preg_match('/^Sitemap:\s*(https?:\/\/\S+)/im', $robotsResp->body(), $m)) {
                    $detectedSitemap = trim($m[1]);
                }
            } elseif ($robotsResp->status() === 404) {
                $robotsStatus = 'missing';
            }
        } catch (Throwable) {
            $robotsStatus = 'unreachable';
        }

        if ($detectedSitemap === null) {
            foreach (['/sitemap_index.xml', '/sitemap.xml'] as $path) {
                try {
                    $resp = Http::withHeaders(['User-Agent' => (string) config('seo.crawler.user_agent', 'SEOTrackerBot/1.0')])
                        ->timeout(8)
                        ->get($base.$path);
                    if ($resp->successful() && str_contains(strtolower($resp->body()), '<urlset') || str_contains(strtolower($resp->body()), '<sitemapindex')) {
                        $detectedSitemap = $base.$path;
                        break;
                    }
                } catch (Throwable) {
                    // Continue checking fallback sitemap path
                }
            }
        }

        return [
            'robots_status' => $robotsStatus,
            'sitemap_url' => $detectedSitemap,
        ];
    }

    /**
     * @return list<string>
     */
    private function discoverUrlsFromSitemap(string $sitemapUrl, string $domain, int $limit): array
    {
        try {
            $resp = Http::withHeaders(['User-Agent' => (string) config('seo.crawler.user_agent', 'SEOTrackerBot/1.0')])
                ->timeout(10)
                ->get($sitemapUrl);

            if (! $resp->successful()) {
                return [];
            }

            $parsed = $this->sitemapParser->parse($resp->body());
            $urls = [];

            if ($parsed['type'] === 'urlset') {
                foreach ($parsed['items'] as $entry) {
                    $loc = is_array($entry) ? (string) ($entry['loc'] ?? '') : (string) $entry;
                    if ($loc !== '' && $this->belongsToDomain($loc, $domain)) {
                        $urls[] = $this->urlNormalizer->normalize($loc);
                    }
                    if (count($urls) >= $limit) {
                        break;
                    }
                }
            } elseif ($parsed['type'] === 'sitemapindex') {
                foreach (array_slice($parsed['items'], 0, 2) as $childSitemap) {
                    $childUrl = is_array($childSitemap) ? (string) ($childSitemap['loc'] ?? '') : (string) $childSitemap;
                    if ($childUrl === '' || ! $this->belongsToDomain($childUrl, $domain)) {
                        continue;
                    }
                    $childResp = Http::withHeaders(['User-Agent' => (string) config('seo.crawler.user_agent', 'SEOTrackerBot/1.0')])
                        ->timeout(8)
                        ->get($childUrl);
                    if (! $childResp->successful()) {
                        continue;
                    }
                    $childParsed = $this->sitemapParser->parse($childResp->body());
                    foreach ($childParsed['items'] as $entry) {
                        $loc = is_array($entry) ? (string) ($entry['loc'] ?? '') : (string) $entry;
                        if ($loc !== '' && $this->belongsToDomain($loc, $domain)) {
                            $urls[] = $this->urlNormalizer->normalize($loc);
                        }
                        if (count($urls) >= $limit) {
                            break 2;
                        }
                    }
                }
            }

            return array_values(array_unique($urls));
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array{0: Article, 1: bool}
     */
    private function upsertPublicPage(Website $website, string $url, ?string $title, ?User $actor): array
    {
        $normalized = $this->urlNormalizer->normalize($url);
        $hash = Article::hashNormalizedUrl($normalized);

        $existing = Article::query()
            ->where('company_id', $website->company_id)
            ->where('normalized_url_hash', $hash)
            ->first();

        if ($existing !== null) {
            if ($existing->website_id === null) {
                $existing->update(['website_id' => $website->id]);
            }

            return [$existing, false];
        }

        $article = Article::query()->create([
            'company_id' => $website->company_id,
            'website_id' => $website->id,
            'created_by' => $actor?->id,
            'title' => $title,
            'url' => $normalized,
            'normalized_url' => $normalized,
            'normalized_url_hash' => $hash,
            'source' => ArticleSource::Sitemap,
            'wp_post_type' => 'public_page',
            'wp_post_status' => 'publish',
            'is_active' => true,
        ]);

        return [$article, true];
    }

    private function normalizeBaseUrl(string $rawUrl): string
    {
        $trimmed = trim($rawUrl);
        if (! preg_match('#^https?://#i', $trimmed)) {
            $trimmed = 'https://'.$trimmed;
        }

        return $this->urlNormalizer->normalize($trimmed);
    }

    private function belongsToDomain(string $url, string $domain): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        $target = strtolower(preg_replace('/^www\./', '', $domain) ?? $domain);

        return $host === $target || str_ends_with($host, '.'.$target);
    }

    /**
     * Extract clean 2–3 word topic phrases from a title or heading.
     *
     * @return list<string>
     */
    private function extractMeaningfulPhrases(string $text): array
    {
        $clean = Str::lower((string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text));
        $words = array_values(array_filter(
            preg_split('/\s+/u', trim($clean)) ?: [],
            static fn (string $w): bool => mb_strlen($w) >= 3 && ! in_array($w, self::STOPWORDS, true)
        ));

        $phrases = [];
        $count = count($words);
        for ($i = 0; $i < $count - 1; $i++) {
            $phrases[] = $words[$i].' '.$words[$i + 1];
        }
        if ($count === 1) {
            $phrases[] = $words[0];
        }

        return array_values(array_unique($phrases));
    }
}
