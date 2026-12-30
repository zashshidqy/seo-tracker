<?php

namespace App\Services\Discovery;

use App\Enums\WebsitePlatform;
use App\Enums\WebsiteVerificationStatus;
use App\Jobs\CrawlCompetitorWebsiteJob;
use App\Jobs\DiscoverCompetitorsJob;
use App\Models\CompetitorDiscoveryRun;
use App\Models\KeywordInventoryItem;
use App\Models\KeywordSerpResult;
use App\Models\User;
use App\Models\Website;
use App\Services\ActivityLogger;
use App\Services\Competitors\UnifiedCompetitorAnalysisService;
use Illuminate\Support\Str;

/**
 * Autonomous Competitor Discovery Engine (Zero Manual Competitor Input Required).
 *
 * Pipeline:
 * 1. Extract seed keywords & topics automatically from Own Website content + GSC queries.
 * 2. Classify keyword intent transparently (Brand, Transactional, Commercial, Local, Informational, Uncategorized).
 * 3. Query FREE lawful discovery providers (SearXNG -> DuckDuckGo Instant -> stored public observations).
 * 4. Normalize & deduplicate candidate domains, excluding own domain & generic social/directory platforms.
 * 5. Score evidence-based classification (Strong / Relevant / Possible) & confidence (High / Medium / Low).
 * 6. Auto-create/update Competitor Website profiles & trigger public crawling/analysis.
 */
class AutonomousCompetitorDiscoveryService
{
    /** @var list<string> */
    private const EXCLUDED_GENERIC_DOMAINS = [
        'google.com', 'google.co.id', 'youtube.com', 'facebook.com', 'instagram.com',
        'linkedin.com', 'twitter.com', 'x.com', 'tiktok.com', 'wikipedia.org',
        'id.wikipedia.org', 'en.wikipedia.org', 'duckduckgo.com', 'reddit.com',
        'quora.com', 'medium.com', 'github.com', 'pinterest.com', 'tokopedia.com',
        'shopee.co.id', 'bukalapak.com', 'blibli.com', 'lazada.co.id', 'amazon.com',
    ];

    public function __construct(
        private readonly FreeSearchDiscoveryManager $discoveryManager,
        private readonly UnifiedCompetitorAnalysisService $competitorEngine,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Dispatch or run autonomous discovery with request deduplication.
     */
    public function triggerDiscovery(Website $ownWebsite, ?User $actor = null, bool $runSync = false, ?string $ipAddress = null): CompetitorDiscoveryRun
    {
        if (! $runSync) {
            $active = CompetitorDiscoveryRun::query()
                ->where('website_id', $ownWebsite->id)
                ->whereIn('status', [
                    CompetitorDiscoveryRun::STATUS_QUEUED,
                    CompetitorDiscoveryRun::STATUS_DISCOVERING,
                    CompetitorDiscoveryRun::STATUS_CRAWLING,
                ])
                ->latest('id')
                ->first();

            if ($active !== null) {
                return $active;
            }
        }

        $run = CompetitorDiscoveryRun::query()->create([
            'company_id' => $ownWebsite->company_id,
            'website_id' => $ownWebsite->id,
            'triggered_by' => $actor?->id,
            'status' => CompetitorDiscoveryRun::STATUS_QUEUED,
        ]);

        $this->activityLogger->log(
            action: 'competitor_discovery.requested',
            actor: $actor,
            subject: $ownWebsite,
            metadata: ['run_id' => $run->id, 'run_sync' => $runSync],
            ipAddress: $ipAddress,
        );

        if ($runSync) {
            return $this->executeRun($run, autoCrawlSync: false);
        }

        DiscoverCompetitorsJob::dispatch($run->id)
            ->onQueue((string) config('queue.connections.database.queue', 'default'))
            ->afterCommit();

        return $run;
    }

    /**
     * Extract automatic seed keywords from Own Website GSC queries + crawled content topics.
     *
     * @return list<array{keyword: string, intent: string, source_label: string}>
     */
    public function extractSeedKeywords(Website $ownWebsite, int $limit = 8): array
    {
        $seeds = [];
        $seen = [];

        // 1. Verified GSC queries from Keyword Inventory (highest signal)
        $gscKeywords = KeywordInventoryItem::query()
            ->where('website_id', $ownWebsite->id)
            ->orderByDesc('impressions')
            ->orderByDesc('clicks')
            ->limit($limit)
            ->pluck('keyword')
            ->all();

        foreach ($gscKeywords as $kw) {
            $norm = Str::lower(trim((string) $kw));
            if ($norm === '' || isset($seen[$norm])) {
                continue;
            }
            $seen[$norm] = true;
            $seeds[] = [
                'keyword' => $norm,
                'intent' => $this->classifyIntent($norm, $ownWebsite),
                'source_label' => 'Keyword returned by GSC',
            ];
        }

        // 2. Content topics extracted from Own Website crawled pages (titles, H1, H2)
        if (count($seeds) < $limit) {
            $contentTopics = $this->competitorEngine->extractKeywordAndTopicIntelligence($ownWebsite);
            foreach ($contentTopics as $topicRow) {
                $norm = Str::lower(trim((string) ($topicRow['topic'] ?? '')));
                if ($norm === '' || isset($seen[$norm])) {
                    continue;
                }
                $seen[$norm] = true;
                $seeds[] = [
                    'keyword' => $norm,
                    'intent' => $this->classifyIntent($norm, $ownWebsite),
                    'source_label' => 'Keyword found in content',
                ];
                if (count($seeds) >= $limit) {
                    break;
                }
            }
        }

        // 3. Fallback to website name/description tokens if website has not been crawled yet
        if ($seeds === [] && filled($ownWebsite->name)) {
            $fallback = Str::lower(trim($ownWebsite->name));
            $seeds[] = [
                'keyword' => $fallback,
                'intent' => 'Brand',
                'source_label' => 'Inferred keyword candidate',
            ];
        }

        return array_slice($seeds, 0, $limit);
    }

    public function classifyIntent(string $keyword, Website $ownWebsite): string
    {
        $kw = Str::lower(trim($keyword));
        $brandTokens = array_filter([
            Str::lower(preg_replace('/\..*$/', '', (string) $ownWebsite->domain) ?? ''),
            Str::lower(trim((string) $ownWebsite->name)),
        ], static fn (string $v): bool => mb_strlen($v) >= 3);

        foreach ($brandTokens as $brand) {
            if (str_contains($kw, $brand)) {
                return 'Brand';
            }
        }

        if (preg_match('/\b(beli|harga|jasa|pasang|sewa|jual|order|paket|biaya|konsultasi|provider|vendor|supplier|layanan)\b/u', $kw) === 1) {
            return 'Transactional';
        }
        if (preg_match('/\b(terbaik|rekomendasi|perbandingan|review|vs|alternatif|pilihan|bandingkan)\b/u', $kw) === 1) {
            return 'Commercial';
        }
        if (preg_match('/\b(jakarta|bandung|surabaya|bekasi|cikarang|tangerang|semarang|yogyakarta|bali|medan|terdekat|indonesia)\b/u', $kw) === 1) {
            return 'Local';
        }
        if (preg_match('/\b(cara|apa itu|panduan|tips|tutorial|pengertian|contoh|manfaat|mengapa|kenapa)\b/u', $kw) === 1) {
            return 'Informational';
        }

        return 'Uncategorized';
    }

    /**
     * Execute autonomous discovery run: free discovery -> domain scoring -> auto-profile creation -> optional crawl.
     */
    public function executeRun(CompetitorDiscoveryRun $run, bool $autoCrawlSync = false): CompetitorDiscoveryRun
    {
        $run->loadMissing('website');
        $ownWebsite = $run->website;
        if ($ownWebsite === null) {
            $run->update(['status' => CompetitorDiscoveryRun::STATUS_FAILED, 'error_message' => 'Website target tidak ditemukan.', 'completed_at' => now()]);

            return $run->fresh();
        }

        $run->update([
            'status' => CompetitorDiscoveryRun::STATUS_DISCOVERING,
            'started_at' => now(),
            'error_message' => null,
        ]);

        $seeds = $this->extractSeedKeywords($ownWebsite, 8);
        $ownDomain = $this->normalizeDomain((string) $ownWebsite->domain);

        /** @var array<string, array{keywords: array<string, true>, sample_url: string, sources: array<string, true>, title: string}> $domainHits */
        $domainHits = [];
        $diagnostics = [];
        $primarySourceUsed = null;

        foreach ($seeds as $seed) {
            $kw = $seed['keyword'];
            $result = $this->discoveryManager->discover($kw, 'id', 10);
            $diagnostics[$kw] = $result['diagnostics'];

            if ($result['ok'] && $result['source'] !== null) {
                $primarySourceUsed ??= $result['source'];
                foreach ($result['results'] as $entry) {
                    $domain = $this->extractDomainFromUrl($entry['url']);
                    if ($domain === null || $this->isOwnOrGenericDomain($domain, $ownDomain)) {
                        continue;
                    }
                    if (! isset($domainHits[$domain])) {
                        $domainHits[$domain] = [
                            'keywords' => [],
                            'sample_url' => $entry['url'],
                            'sources' => [],
                            'title' => $entry['title'] !== '' ? $entry['title'] : $domain,
                        ];
                    }
                    $domainHits[$domain]['keywords'][$kw] = true;
                    $domainHits[$domain]['sources'][$result['source']] = true;
                }
            }
        }

        // Also merge any real competitor domains already observed in stored manual/SERP snapshots (zero fabrication)
        $storedSerpRows = KeywordSerpResult::query()
            ->where('website_id', $ownWebsite->id)
            ->where('category', 'competitor')
            ->where('is_ignored', false)
            ->with('keywordItem:id,keyword')
            ->limit(100)
            ->get();

        foreach ($storedSerpRows as $serpRow) {
            $domain = $this->normalizeDomain((string) $serpRow->domain);
            if ($domain === '' || $this->isOwnOrGenericDomain($domain, $ownDomain)) {
                continue;
            }
            $kw = Str::lower(trim((string) ($serpRow->keywordItem?->keyword ?? '')));
            if (! isset($domainHits[$domain])) {
                $domainHits[$domain] = [
                    'keywords' => [],
                    'sample_url' => (string) $serpRow->result_url,
                    'sources' => [],
                    'title' => (string) ($serpRow->page_title ?: $domain),
                ];
            }
            if ($kw !== '') {
                $domainHits[$domain]['keywords'][$kw] = true;
            }
            $domainHits[$domain]['sources']['stored_serp_observation'] = true;
            $primarySourceUsed ??= 'stored_serp_observation';
        }

        // Sort candidates by keyword overlap descending
        uasort($domainHits, static fn (array $a, array $b): int => count($b['keywords']) <=> count($a['keywords']));

        $topCandidates = array_slice($domainHits, 0, 12, true);
        $createdCount = 0;
        $createdOrUpdatedCompetitors = [];

        foreach ($topCandidates as $domain => $hit) {
            $overlap = count($hit['keywords']);
            $keywordList = array_keys($hit['keywords']);
            $sourcesList = array_keys($hit['sources']);
            $sourceLabel = implode(', ', $sourcesList);

            [$classification, $confidence] = $this->classifyAndScore($overlap);
            $reason = "Domain ini ditemukan pada {$overlap} keyword/topik terkait {$ownWebsite->name} melalui {$sourceLabel}.";

            $existing = Website::query()
                ->where('company_id', $ownWebsite->company_id)
                ->where('ownership_type', 'competitor')
                ->whereRaw('LOWER(domain) = ?', [$domain])
                ->first();

            if ($existing !== null) {
                $existing->update([
                    'discovery_classification' => $existing->is_excluded ? 'irrelevant' : $classification,
                    'discovery_confidence' => $confidence,
                    'discovery_source' => $sourcesList[0] ?? 'free_discovery',
                    'discovery_overlap_count' => $overlap,
                    'discovery_reason' => $reason,
                    'discovered_keywords' => $keywordList,
                    'discovery_status' => $existing->last_crawled_at ? 'completed' : 'discovered',
                ]);
                $competitor = $existing;
            } else {
                $competitor = Website::query()->create([
                    'company_id' => $ownWebsite->company_id,
                    'ownership_type' => 'competitor',
                    'name' => Str::title(preg_replace('/\..*$/', '', $domain) ?? $domain),
                    'domain' => $domain,
                    'base_url' => 'https://'.$domain,
                    'platform' => WebsitePlatform::Other,
                    'status' => 'active',
                    'verification_status' => WebsiteVerificationStatus::Unverified,
                    'gsc_connection_status' => 'not_connected',
                    'weekly_monitoring_enabled' => true,
                    'discovery_classification' => $classification,
                    'discovery_confidence' => $confidence,
                    'discovery_source' => $sourcesList[0] ?? 'free_discovery',
                    'discovery_overlap_count' => $overlap,
                    'discovery_reason' => $reason,
                    'discovery_status' => 'discovered',
                    'is_excluded' => false,
                    'discovered_keywords' => $keywordList,
                    'created_by' => $run->triggered_by,
                ]);
                $createdCount++;
            }

            if (! $competitor->is_excluded) {
                $createdOrUpdatedCompetitors[] = $competitor;
            }
        }

        // Dispatch background crawling for top 3 non-excluded competitors (or sync if explicitly requested)
        $crawlTargets = array_slice($createdOrUpdatedCompetitors, 0, 3);
        foreach ($crawlTargets as $comp) {
            if ($autoCrawlSync) {
                $comp->update(['discovery_status' => 'crawling']);
                $this->competitorEngine->crawlAndAnalyzeWebsite($comp, null, 8, true);
                $comp->update(['discovery_status' => 'completed']);
            } else {
                $comp->update(['discovery_status' => 'queued']);
                CrawlCompetitorWebsiteJob::dispatch($comp->id, 8)
                    ->onQueue((string) config('queue.connections.database.queue', 'default'))
                    ->afterCommit();
            }
        }

        $finalStatus = count($topCandidates) > 0
            ? CompetitorDiscoveryRun::STATUS_COMPLETED
            : CompetitorDiscoveryRun::STATUS_PARTIAL;

        $run->update([
            'status' => $finalStatus,
            'discovery_source' => $primarySourceUsed,
            'keywords_analyzed' => count($seeds),
            'candidates_found' => count($topCandidates),
            'competitors_created' => $createdCount,
            'source_diagnostics' => $diagnostics,
            'error_message' => count($topCandidates) === 0
                ? 'Belum ada domain kompetitor baru yang ditemukan dari sumber discovery gratis saat ini. Pastikan website Anda sudah dicrawl atau konfigurasikan SEARXNG_BASE_URL.'
                : null,
            'completed_at' => now(),
        ]);

        return $run->fresh();
    }

    /**
     * Strictly evidence-based classification & confidence: NEVER High confidence on 1 occurrence!
     *
     * @return array{0: string, 1: string}
     */
    public function classifyAndScore(int $overlapCount): array
    {
        return match (true) {
            $overlapCount >= 3 => ['strong_competitor', 'high'],
            $overlapCount === 2 => ['relevant_competitor', 'medium'],
            default => ['possible_competitor', 'low'],
        };
    }

    private function extractDomainFromUrl(string $url): ?string
    {
        $host = parse_url(trim($url), PHP_URL_HOST);
        if (! is_string($host) || trim($host) === '') {
            return null;
        }

        $domain = $this->normalizeDomain($host);

        return ($domain !== '' && filter_var($domain, FILTER_VALIDATE_IP) === false) ? $domain : null;
    }

    private function normalizeDomain(string $host): string
    {
        $clean = strtolower(rtrim(trim($host), '.'));

        return preg_replace('/^www\./', '', $clean) ?? $clean;
    }

    private function isOwnOrGenericDomain(string $candidate, string $ownDomain): bool
    {
        if ($candidate === $ownDomain || str_ends_with($candidate, '.'.$ownDomain) || $candidate === 'localhost') {
            return true;
        }

        foreach (self::EXCLUDED_GENERIC_DOMAINS as $generic) {
            if ($candidate === $generic || str_ends_with($candidate, '.'.$generic)) {
                return true;
            }
        }

        return false;
    }
}
