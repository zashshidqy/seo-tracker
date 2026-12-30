<?php

namespace App\Services\Keywords;

use App\Models\KeywordInventoryItem;
use App\Models\KeywordPageComparison;
use App\Models\User;
use App\Services\Ai\AiConfigurationService;
use App\Services\Ai\AiProviderException;
use App\Services\Ai\GeminiClient;
use App\Services\Articles\UrlNormalizer;
use App\Services\Seo\Crawler\DnsResolverInterface;
use App\Services\Seo\Crawler\IpSafetyClassifier;
use App\Services\Seo\Crawler\RobotsPolicyService;
use App\Services\Seo\Parser\HtmlDocumentParser;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Safely compares an Own Website Page against 1-3 Competitor Pages for a given keyword.
 * - Uses SafeHttpFetcher (SSRF, IP validation, robots.txt, timeout & size caps)
 * - Never copies or stores full competitor body text
 * - Clearly marks uncrawlable / undetected fields as Not Available / Could Not Be Crawled / Not Detected
 * - Produces factual Comparison Signals (never claiming definitive Google ranking proof)
 * - Supports optional Gemini AI-Assisted Analysis strictly grounded in crawled facts & source URLs
 */
class PageComparisonService
{
    public function __construct(
        private readonly UrlNormalizer $urlNormalizer,
        private readonly DnsResolverInterface $dnsResolver,
        private readonly IpSafetyClassifier $ipClassifier,
        private readonly RobotsPolicyService $robotsPolicy,
        private readonly HtmlDocumentParser $parser,
        private readonly AiConfigurationService $aiConfig,
        private readonly GeminiClient $geminiClient,
    ) {}

    /**
     * @param  list<string>  $competitorUrls
     */
    public function compare(
        KeywordInventoryItem $item,
        string $ownUrl,
        array $competitorUrls,
        ?User $actor = null,
    ): KeywordPageComparison {
        $cleanOwnUrl = trim($ownUrl);
        $cleanCompetitors = array_values(array_unique(array_slice(
            array_filter(array_map(static fn ($u) => trim((string) $u), $competitorUrls)),
            0,
            3
        )));

        $snapshotPositions = $this->latestPositionsByUrl($item);

        $ownData = $this->inspectPublicUrl($cleanOwnUrl, $snapshotPositions[mb_strtolower(rtrim($cleanOwnUrl, '/'))] ?? null);
        $competitorData = [];
        $crawledCompetitors = 0;

        foreach ($cleanCompetitors as $compUrl) {
            $data = $this->inspectPublicUrl($compUrl, $snapshotPositions[mb_strtolower(rtrim($compUrl, '/'))] ?? null);
            if ($data['crawl_status'] === 'crawled') {
                $crawledCompetitors++;
            }
            $competitorData[] = $data;
        }

        $signals = $this->buildComparisonSignals($item->keyword, $ownData, $competitorData);

        $status = ($ownData['crawl_status'] === 'crawled' && $crawledCompetitors === count($cleanCompetitors))
            ? 'completed'
            : (($ownData['crawl_status'] === 'crawled' || $crawledCompetitors > 0) ? 'partial' : 'failed');

        return KeywordPageComparison::query()->create([
            'company_id' => $item->company_id ?? $item->website?->company_id,
            'website_id' => $item->website_id,
            'keyword_inventory_item_id' => $item->id,
            'user_id' => $actor?->id,
            'own_url' => $cleanOwnUrl,
            'competitor_urls' => $cleanCompetitors,
            'own_crawl_data' => $ownData,
            'competitor_crawl_data' => $competitorData,
            'comparison_signals' => $signals,
            'ai_analysis' => [
                'status' => 'not_generated',
                'generated_at' => null,
                'summary' => null,
                'recommendations' => [],
                'source_urls' => array_merge([$cleanOwnUrl], $cleanCompetitors),
                'error' => null,
            ],
            'status' => $status,
        ]);
    }

    /**
     * Generate or regenerate AI-Assisted Comparison Analysis grounded strictly in crawled facts.
     *
     * @return array{ok: bool, message: string, comparison: KeywordPageComparison}
     */
    public function generateAiAnalysis(KeywordPageComparison $comparison): array
    {
        $comparison->loadMissing('keywordItem');
        $sourceUrls = array_values(array_filter(array_merge(
            [$comparison->own_url],
            is_array($comparison->competitor_urls) ? $comparison->competitor_urls : []
        )));

        $aiSettings = $this->aiConfig->settings();
        if (! $aiSettings['api_key_configured']) {
            $msg = 'AI Gemini belum dikonfigurasi oleh Master Admin. Analisis perbandingan faktual di atas tetap dapat digunakan.';
            $comparison->update([
                'ai_analysis' => [
                    'status' => 'failed',
                    'generated_at' => now()->toIso8601String(),
                    'summary' => null,
                    'recommendations' => [],
                    'source_urls' => $sourceUrls,
                    'error' => $msg,
                ],
            ]);

            return ['ok' => false, 'message' => $msg, 'comparison' => $comparison->fresh()];
        }

        $factsPayload = [
            'keyword' => $comparison->keywordItem?->keyword,
            'own_page' => $this->compactForAi($comparison->own_crawl_data ?? []),
            'competitor_pages' => array_map(
                fn (array $c): array => $this->compactForAi($c),
                is_array($comparison->competitor_crawl_data) ? $comparison->competitor_crawl_data : []
            ),
            'detected_signals' => $comparison->comparison_signals ?? [],
        ];

        $prompt = "Anda adalah SEO Analyst. Bandingkan fakta struktur halaman sendiri dengan kompetitor berikut secara objektif dalam Bahasa Indonesia.\n"
            ."ATURAN WAJIB:\n"
            ."1. Hanya gunakan fakta yang ada di JSON. Jangan mengarang angka, traffic, atau fakta yang tidak tersedia.\n"
            ."2. Jangan pernah mengklaim 'ini adalah alasan pasti kompetitor mendapat ranking lebih tinggi'. Gunakan istilah 'Potential Content Gap', 'SEO Improvement Opportunity', dan 'Comparison Signal'.\n"
            ."3. Balas dalam JSON valid dengan skema: {\"summary\": string, \"potential_gaps\": [string], \"prioritized_actions\": [{\"priority\": \"Tinggi|Sedang|Rendah\", \"action\": string, \"reason\": string}]}.\n\n"
            .'DATA AKTUAL: '.json_encode($factsPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        try {
            $response = $this->geminiClient->generateContent([
                'systemInstruction' => [
                    'parts' => [['text' => 'Return strict JSON grounded solely in provided SEO crawl facts.']],
                ],
                'contents' => [
                    ['role' => 'user', 'parts' => [['text' => $prompt]]],
                ],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'maxOutputTokens' => (int) ($aiSettings['max_output_tokens'] ?? 1500),
                ],
            ], (string) $aiSettings['model']);

            $rawText = (string) data_get($response, 'candidates.0.content.parts.0.text', '');
            $parsed = json_decode($rawText, true);
            if (! is_array($parsed)) {
                throw new AiProviderException('AI_PARSE_ERROR', 'Respons AI tidak dalam format JSON yang valid.', 502, false);
            }

            $comparison->update([
                'ai_analysis' => [
                    'status' => 'completed',
                    'generated_at' => now()->toIso8601String(),
                    'model' => (string) $aiSettings['model'],
                    'summary' => trim((string) ($parsed['summary'] ?? '')),
                    'potential_gaps' => array_values(array_filter(array_map('strval', (array) ($parsed['potential_gaps'] ?? [])))),
                    'recommendations' => is_array($parsed['prioritized_actions'] ?? null) ? array_values($parsed['prioritized_actions']) : [],
                    'source_urls' => $sourceUrls,
                    'error' => null,
                ],
            ]);

            return [
                'ok' => true,
                'message' => 'Analisis AI berhasil dibuat berdasarkan data crawling aktual.',
                'comparison' => $comparison->fresh(),
            ];
        } catch (AiProviderException|\Throwable $e) {
            $msg = 'Analisis AI gagal diproses saat ini. Anda dapat mencoba ulang kapan saja; perbandingan faktual tetap tersimpan.';
            $comparison->update([
                'ai_analysis' => [
                    'status' => 'failed',
                    'generated_at' => now()->toIso8601String(),
                    'summary' => null,
                    'recommendations' => [],
                    'source_urls' => $sourceUrls,
                    'error' => $msg,
                ],
            ]);

            return ['ok' => false, 'message' => $msg, 'comparison' => $comparison->fresh()];
        }
    }

    public function exportMarkdown(KeywordPageComparison $comparison): string
    {
        $comparison->loadMissing('keywordItem', 'website');
        $own = is_array($comparison->own_crawl_data) ? $comparison->own_crawl_data : [];
        $comps = is_array($comparison->competitor_crawl_data) ? $comparison->competitor_crawl_data : [];
        $signals = is_array($comparison->comparison_signals) ? $comparison->comparison_signals : [];
        $ai = is_array($comparison->ai_analysis) ? $comparison->ai_analysis : [];

        $lines = [
            '# Laporan Perbandingan Halaman SEO',
            '',
            '- **Keyword:** '.($comparison->keywordItem?->keyword ?? '-'),
            '- **Website:** '.($comparison->website?->name ?? '-').' ('.($comparison->website?->domain ?? '-').')',
            '- **Dibuat:** '.($comparison->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '-'),
            '- **Artikel Saya:** '.$comparison->own_url,
            '- **URL Kompetitor:** '.implode(', ', (array) $comparison->competitor_urls),
            '',
            '## 1. Ringkasan Data Crawling Aktual',
            '- **Artikel Saya:** Status='.($own['crawl_status_label'] ?? 'Not Available').' | Title='.($own['title'] ?? 'Not Detected').' | H1='.($own['h1'] ?? 'Not Detected').' | H2='.count((array) ($own['h2'] ?? [])).' | Estimasi Kata='.($own['word_count'] ?? 'Not Available'),
        ];

        foreach ($comps as $idx => $c) {
            $lines[] = '- **Kompetitor #'.($idx + 1).':** '.$c['url'].' | Status='.($c['crawl_status_label'] ?? 'Not Available').' | Title='.($c['title'] ?? 'Not Detected').' | H1='.($c['h1'] ?? 'Not Detected').' | H2='.count((array) ($c['h2'] ?? [])).' | Estimasi Kata='.($c['word_count'] ?? 'Not Available');
        }

        $lines[] = '';
        $lines[] = '## 2. Comparison Signals & Content Gap (Fakta Crawling)';
        $lines[] = '### Yang Sudah Baik';
        foreach ((array) ($signals['strengths'] ?? []) as $s) {
            $lines[] = '- '.$s;
        }
        $lines[] = '';
        $lines[] = '### Potential Content Gap';
        foreach ((array) ($signals['gaps'] ?? []) as $g) {
            $lines[] = '- '.$g;
        }
        $lines[] = '';
        $lines[] = '### Rekomendasi Tindakan (SEO Improvement Opportunity)';
        foreach ((array) ($signals['recommendations'] ?? []) as $r) {
            $lines[] = '- ['.(string) ($r['priority'] ?? 'Sedang').'] '.(string) ($r['title'] ?? '').': '.(string) ($r['detail'] ?? '');
        }

        if (($ai['status'] ?? null) === 'completed') {
            $lines[] = '';
            $lines[] = '## 3. Rekomendasi AI-Assisted (Terpisah dari Fakta Crawling)';
            $lines[] = (string) ($ai['summary'] ?? '');
            foreach ((array) ($ai['recommendations'] ?? []) as $rec) {
                if (is_array($rec)) {
                    $lines[] = '- ['.($rec['priority'] ?? 'Sedang').'] '.($rec['action'] ?? '').' — '.($rec['reason'] ?? '');
                }
            }
        }

        $lines[] = '';
        $lines[] = '> Catatan: Analisis ini merupakan petunjuk berbasis sinyal konten & teknis yang berhasil di-crawl, bukan pembuktian faktor ranking Google secara pasti.';

        return implode("\n", $lines)."\n";
    }

    /**
     * Safely crawl a single public URL (own or external competitor) with strict SSRF protection,
     * public IP validation, robots.txt respect, timeout, and size cap — never copying full article text.
     *
     * @return array<string, mixed>
     */
    private function inspectPublicUrl(string $url, ?int $organicPosition): array
    {
        $domain = strtolower((string) parse_url($url, PHP_URL_HOST));
        $fetched = $this->fetchPublicHtmlSafely($url);

        if (! $fetched['ok']) {
            return [
                'url' => $url,
                'domain' => $domain,
                'organic_position' => $organicPosition,
                'crawl_status' => $fetched['status'],
                'crawl_status_label' => $fetched['status'] === 'blocked_by_robots' ? 'Blocked by robots.txt' : 'Could Not Be Crawled',
                'crawl_error' => $fetched['error'],
                'http_status' => $fetched['http_status'],
                'title' => null,
                'meta_description' => null,
                'canonical' => null,
                'robots' => null,
                'h1' => null,
                'h2' => [],
                'h3' => [],
                'word_count' => null,
                'internal_links_count' => null,
                'external_links_count' => null,
                'images_count' => null,
                'images_with_alt_count' => null,
                'has_faq' => false,
                'schema_types' => [],
                'last_updated' => null,
            ];
        }

        $parsed = $this->parser->parse(
            html: (string) $fetched['body'],
            finalUrl: (string) ($fetched['final_url'] ?: $url),
            httpStatus: $fetched['http_status'],
            contentType: $fetched['content_type'],
            redirectChain: [],
            xRobotsTags: [],
        );

        $internalLinks = 0;
        $externalLinks = 0;
        foreach ($parsed->links as $link) {
            if ($link['is_internal']) {
                $internalLinks++;
            } else {
                $externalLinks++;
            }
        }

        $imagesCount = count($parsed->images);
        $imagesWithAlt = count(array_filter($parsed->images, static fn (array $img): bool => (bool) ($img['has_alt'] ?? false)));

        $schemaTypes = $this->extractSchemaTypes((string) $fetched['body']);
        $lastUpdated = $this->extractLastUpdated((string) $fetched['body']);
        $hasFaq = $this->detectFaqPresence($parsed->h2, $parsed->h3, $schemaTypes);

        return [
            'url' => $url,
            'final_url' => $parsed->finalUrl,
            'domain' => $domain,
            'organic_position' => $organicPosition,
            'crawl_status' => 'crawled',
            'crawl_status_label' => 'Crawled',
            'crawl_error' => null,
            'http_status' => $parsed->httpStatus,
            'title' => $parsed->primaryTitle(),
            'meta_description' => $parsed->primaryMetaDescription(),
            'canonical' => $parsed->primaryCanonical(),
            'robots' => $parsed->metaRobots !== [] ? implode(', ', $parsed->metaRobots) : 'Indexable (Default)',
            'h1' => $parsed->h1[0] ?? null,
            'h2' => array_slice($parsed->h2, 0, 20),
            'h3' => array_slice($parsed->h3, 0, 25),
            'word_count' => $parsed->wordCount,
            'internal_links_count' => $internalLinks,
            'external_links_count' => $externalLinks,
            'images_count' => $imagesCount,
            'images_with_alt_count' => $imagesWithAlt,
            'has_faq' => $hasFaq,
            'schema_types' => $schemaTypes,
            'last_updated' => $lastUpdated,
        ];
    }

    /**
     * Strict SSRF-safe public HTML fetcher (public IPs only, HTTP/HTTPS standard ports only,
     * robots.txt respected, max 2MB body, 10s timeout, max 3 safe redirects).
     *
     * @return array{ok: bool, status: string, error: ?string, http_status: ?int, final_url: ?string, content_type: ?string, body: ?string}
     */
    private function fetchPublicHtmlSafely(string $rawUrl): array
    {
        $userAgent = (string) config('seo.crawler.user_agent', 'SEOTrackerBot/1.0');
        $currentUrl = $rawUrl;

        for ($hop = 0; $hop <= 3; $hop++) {
            try {
                $normalized = $this->urlNormalizer->normalize($currentUrl);
            } catch (InvalidArgumentException $e) {
                return ['ok' => false, 'status' => 'could_not_be_crawled', 'error' => 'URL tidak valid.', 'http_status' => null, 'final_url' => $currentUrl, 'content_type' => null, 'body' => null];
            }

            $parts = parse_url($normalized);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
            $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);

            if (! in_array($scheme, ['http', 'https'], true) || $host === '' || ! in_array($port, [80, 443], true)) {
                return ['ok' => false, 'status' => 'could_not_be_crawled', 'error' => 'Skema atau port URL tidak diizinkan.', 'http_status' => null, 'final_url' => $normalized, 'content_type' => null, 'body' => null];
            }

            $ips = $this->dnsResolver->resolveAll($host);
            if ($ips === []) {
                return ['ok' => false, 'status' => 'could_not_be_crawled', 'error' => 'Domain tujuan tidak dapat di-resolve.', 'http_status' => null, 'final_url' => $normalized, 'content_type' => null, 'body' => null];
            }

            foreach ($ips as $ip) {
                if (! $this->ipClassifier->isPublicIp($ip)) {
                    return ['ok' => false, 'status' => 'could_not_be_crawled', 'error' => 'Alamat IP privat/internal diblokir demi keamanan SSRF.', 'http_status' => null, 'final_url' => $normalized, 'content_type' => null, 'body' => null];
                }
            }

            // Respect robots.txt on first hop
            if ($hop === 0) {
                try {
                    $robotsUrl = "{$scheme}://{$host}/robots.txt";
                    $robotsResp = Http::withHeaders(['User-Agent' => $userAgent])->timeout(5)->get($robotsUrl);
                    if ($robotsResp->successful()) {
                        $path = (string) ($parts['path'] ?? '/');
                        if (! $this->robotsPolicy->isAllowed((string) $robotsResp->body(), $userAgent, $path)) {
                            return ['ok' => false, 'status' => 'blocked_by_robots', 'error' => 'Halaman diblokir oleh robots.txt situs tujuan.', 'http_status' => 403, 'final_url' => $normalized, 'content_type' => null, 'body' => null];
                        }
                    }
                } catch (ConnectionException) {
                    // Proceed cautiously if robots.txt unreachable
                }
            }

            try {
                $response = Http::withHeaders([
                    'User-Agent' => $userAgent,
                    'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.1',
                ])
                    ->timeout(10)
                    ->connectTimeout(5)
                    ->withoutRedirecting()
                    ->get($normalized);
            } catch (ConnectionException) {
                return ['ok' => false, 'status' => 'could_not_be_crawled', 'error' => 'Koneksi ke halaman gagal atau timeout.', 'http_status' => null, 'final_url' => $normalized, 'content_type' => null, 'body' => null];
            }

            $status = $response->status();
            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $loc = trim((string) $response->header('Location'));
                if ($loc === '') {
                    return ['ok' => false, 'status' => 'could_not_be_crawled', 'error' => 'Redirect tidak valid.', 'http_status' => $status, 'final_url' => $normalized, 'content_type' => null, 'body' => null];
                }
                $currentUrl = preg_match('#^https?://#i', $loc) ? $loc : "{$scheme}://{$host}/".ltrim($loc, '/');

                continue;
            }

            if (! $response->successful()) {
                return ['ok' => false, 'status' => 'could_not_be_crawled', 'error' => "Halaman mengembalikan status HTTP {$status} (tidak dapat diakses publik).", 'http_status' => $status, 'final_url' => $normalized, 'content_type' => $response->header('Content-Type'), 'body' => null];
            }

            $body = (string) $response->body();
            if (strlen($body) > 2 * 1024 * 1024) {
                $body = substr($body, 0, 2 * 1024 * 1024);
            }

            return [
                'ok' => true,
                'status' => 'crawled',
                'error' => null,
                'http_status' => $status,
                'final_url' => $normalized,
                'content_type' => (string) ($response->header('Content-Type') ?: 'text/html; charset=UTF-8'),
                'body' => $body,
            ];
        }

        return ['ok' => false, 'status' => 'could_not_be_crawled', 'error' => 'Terlalu banyak redirect.', 'http_status' => null, 'final_url' => $currentUrl, 'content_type' => null, 'body' => null];
    }

    /**
     * Build deterministic factual signals comparing Own Page vs Competitor Pages.
     *
     * @param  array<string, mixed>  $own
     * @param  list<array<string, mixed>>  $competitors
     * @return array{strengths: list<string>, gaps: list<string>, opportunities: list<string>, recommendations: list<array{priority: string, title: string, detail: string}>, missing_topics: list<string>}
     */
    private function buildComparisonSignals(string $keyword, array $own, array $competitors): array
    {
        $strengths = [];
        $gaps = [];
        $opportunities = [];
        $recommendations = [];
        $missingTopics = [];

        if (($own['crawl_status'] ?? '') !== 'crawled') {
            return [
                'strengths' => [],
                'gaps' => ['Halaman website Anda tidak berhasil di-crawl ('.($own['crawl_error'] ?? 'Could Not Be Crawled').').'],
                'opportunities' => ['Pastikan halaman dapat diakses secara publik dan tidak diblokir oleh firewall/robots.txt.'],
                'recommendations' => [
                    ['priority' => 'Tinggi', 'title' => 'Periksa Aksesibilitas Halaman Sendiri', 'detail' => 'Perbaiki status HTTP atau aturan robots.txt agar halaman dapat dibaca mesin pencari dan crawler.'],
                ],
                'missing_topics' => [],
            ];
        }

        $crawledComps = array_values(array_filter($competitors, static fn (array $c): bool => ($c['crawl_status'] ?? '') === 'crawled'));
        $kwLower = mb_strtolower(trim($keyword), 'UTF-8');

        // 1. Title & H1 checks
        if (filled($own['title'] ?? null)) {
            if (str_contains(mb_strtolower((string) $own['title'], 'UTF-8'), $kwLower)) {
                $strengths[] = 'Title Tag halaman Anda sudah memuat frasa keyword secara langsung.';
            } else {
                $gaps[] = 'Title Tag halaman Anda belum memuat frasa keyword utama "'.$keyword.'".';
                $recommendations[] = ['priority' => 'Tinggi', 'title' => 'Optimasi Title Tag', 'detail' => 'Pertimbangkan menyertakan frasa "'.$keyword.'" secara natural di awal Title Tag agar relevansi topik makin jelas.'];
            }
        }

        if (filled($own['meta_description'] ?? null)) {
            $strengths[] = 'Meta Description tersedia ('.mb_strlen((string) $own['meta_description']).' karakter).';
        } else {
            $gaps[] = 'Meta Description tidak terdeteksi pada halaman Anda.';
            $recommendations[] = ['priority' => 'Tinggi', 'title' => 'Tambahkan Meta Description', 'detail' => 'Tulis ringkasan 120–155 karakter yang menjawab intent pencarian "'.$keyword.'".'];
        }

        if (filled($own['h1'] ?? null)) {
            $strengths[] = 'Struktur heading utama (H1) terdeteksi dengan jelas.';
        } else {
            $gaps[] = 'H1 tidak terdeteksi pada halaman Anda.';
            $recommendations[] = ['priority' => 'Tinggi', 'title' => 'Tambahkan Heading H1', 'detail' => 'Sediakan satu heading H1 yang merangkum topik utama halaman.'];
        }

        // 2. Compare against crawled competitors
        if ($crawledComps !== []) {
            $ownH2s = array_map(static fn ($h) => mb_strtolower(trim((string) $h), 'UTF-8'), (array) ($own['h2'] ?? []));
            $compH2Pool = [];
            $compHasFaq = false;
            $compSchemas = [];
            $compWordCounts = [];

            foreach ($crawledComps as $c) {
                if (! empty($c['has_faq'])) {
                    $compHasFaq = true;
                }
                foreach ((array) ($c['schema_types'] ?? []) as $st) {
                    $compSchemas[$st] = true;
                }
                if (is_int($c['word_count'] ?? null) && $c['word_count'] > 0) {
                    $compWordCounts[] = $c['word_count'];
                }
                foreach ((array) ($c['h2'] ?? []) as $ch2) {
                    $clean = trim((string) $ch2);
                    if ($clean !== '' && mb_strlen($clean) >= 4) {
                        $compH2Pool[] = $clean;
                    }
                }
            }

            // Detect competitor H2 subtopics absent from own H2 headings
            foreach (array_unique($compH2Pool) as $ch2) {
                $words = array_filter(preg_split('/\W+/u', mb_strtolower($ch2, 'UTF-8')) ?: [], static fn ($w) => mb_strlen($w) >= 4);
                if ($words === []) {
                    continue;
                }
                $covered = false;
                foreach ($ownH2s as $oh2) {
                    $overlap = 0;
                    foreach ($words as $w) {
                        if (str_contains($oh2, $w)) {
                            $overlap++;
                        }
                    }
                    if ($overlap >= max(1, (int) ceil(count($words) * 0.5))) {
                        $covered = true;
                        break;
                    }
                }
                if (! $covered && count($missingTopics) < 8) {
                    $missingTopics[] = $ch2;
                }
            }

            if ($missingTopics !== []) {
                $gaps[] = 'Potential Content Gap: '.count($missingTopics).' subtopik H2 pada halaman kompetitor belum tampak pada struktur H2 halaman Anda.';
                $opportunities[] = 'Evaluasi apakah subtopik kompetitor seperti "'.implode('", "', array_slice($missingTopics, 0, 3)).'" relevan untuk memperkaya jawaban pembaca.';
                $recommendations[] = ['priority' => 'Tinggi', 'title' => 'Perkaya Subtopik & Struktur H2', 'detail' => 'Tambahkan bagian yang relevan untuk menutup Potential Content Gap tanpa menyalin konten kompetitor.'];
            } else {
                $strengths[] = 'Cakupan subtopik H2 halaman Anda sudah sejajar dengan mayoritas heading kompetitor yang berhasil di-crawl.';
            }

            if ($compHasFaq && empty($own['has_faq'])) {
                $gaps[] = 'Halaman kompetitor menyediakan bagian FAQ, sedangkan halaman Anda belum terdeteksi memiliki bagian FAQ.';
                $opportunities[] = 'Menambahkan bagian FAQ ringkas dapat membantu menjawab pertanyaan turunan pengguna dengan lebih cepat.';
                $recommendations[] = ['priority' => 'Sedang', 'title' => 'Pertimbangkan Penambahan Bagian FAQ', 'detail' => 'Tambahkan 3–5 pertanyaan umum terkait "'.$keyword.'" beserta jawaban langsung dan ringkas.'];
            } elseif (! empty($own['has_faq'])) {
                $strengths[] = 'Halaman Anda sudah memiliki sinyal bagian FAQ.';
            }

            $ownSchemas = array_flip((array) ($own['schema_types'] ?? []));
            $missingSchemas = array_values(array_diff(array_keys($compSchemas), array_keys($ownSchemas)));
            if ($missingSchemas !== []) {
                $gaps[] = 'Structured Data (Schema) terdeteksi pada kompetitor tetapi belum pada halaman Anda: '.implode(', ', array_slice($missingSchemas, 0, 4)).'.';
                $recommendations[] = ['priority' => 'Sedang', 'title' => 'Lengkapi Structured Data (JSON-LD)', 'detail' => 'Pertimbangkan penerapan schema relevan (mis. '.implode(', ', array_slice($missingSchemas, 0, 2)).') sesuai jenis konten halaman.'];
            } elseif (! empty($own['schema_types'])) {
                $strengths[] = 'Structured Data JSON-LD terdeteksi ('.implode(', ', array_slice((array) $own['schema_types'], 0, 4)).').';
            }

            if ($compWordCounts !== [] && is_int($own['word_count'] ?? null)) {
                $avgCompWords = (int) round(array_sum($compWordCounts) / count($compWordCounts));
                if ($own['word_count'] < (int) ($avgCompWords * 0.6)) {
                    $opportunities[] = "Estimasi kedalaman teks halaman Anda ({$own['word_count']} kata) lebih ringkas dibanding rata-rata kompetitor yang di-crawl ({$avgCompWords} kata). Fokus pada kelengkapan jawaban, bukan sekadar memperpanjang teks.";
                }
            }
        }

        // 3. Images alt & internal links
        $imgTotal = (int) ($own['images_count'] ?? 0);
        $imgAlt = (int) ($own['images_with_alt_count'] ?? 0);
        if ($imgTotal > 0 && $imgAlt < $imgTotal) {
            $missingAlt = $imgTotal - $imgAlt;
            $gaps[] = "{$missingAlt} dari {$imgTotal} gambar pada halaman Anda belum memiliki atribut alt.";
            $recommendations[] = ['priority' => 'Rendah', 'title' => 'Lengkapi Alt Text Gambar', 'detail' => 'Tambahkan teks alt deskriptif pada gambar informatif untuk aksesibilitas dan konteks visual SEO.'];
        } elseif ($imgTotal > 0) {
            $strengths[] = "Seluruh {$imgTotal} gambar pada halaman Anda telah dilengkapi atribut alt.";
        }

        if ((int) ($own['internal_links_count'] ?? 0) < 2) {
            $opportunities[] = 'Jumlah internal link pada halaman Anda masih sedikit ('.(int) ($own['internal_links_count'] ?? 0).').';
            $recommendations[] = ['priority' => 'Sedang', 'title' => 'Perkuat Internal Linking', 'detail' => 'Tambahkan tautan internal menuju halaman layanan atau artikel pendukung lain yang relevan di website Anda.'];
        } else {
            $strengths[] = 'Halaman Anda sudah memiliki '.(int) $own['internal_links_count'].' tautan internal.';
        }

        return [
            'strengths' => $strengths,
            'gaps' => $gaps,
            'opportunities' => $opportunities,
            'recommendations' => $recommendations,
            'missing_topics' => $missingTopics,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function latestPositionsByUrl(KeywordInventoryItem $item): array
    {
        $latest = $item->latestSerpSnapshot()->with('results')->first();
        if ($latest === null) {
            return [];
        }

        $map = [];
        foreach ($latest->results as $res) {
            $key = mb_strtolower(rtrim(trim((string) $res->result_url), '/'));
            if (! isset($map[$key])) {
                $map[$key] = (int) $res->organic_position;
            }
        }

        return $map;
    }

    /**
     * @return list<string>
     */
    private function extractSchemaTypes(string $html): array
    {
        $types = [];
        if (preg_match_all('#<script[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $matches)) {
            foreach ($matches[1] as $jsonBlock) {
                $decoded = json_decode(trim($jsonBlock), true);
                if (is_array($decoded)) {
                    $this->collectSchemaTypesRecursive($decoded, $types);
                }
            }
        }

        return array_values(array_unique($types));
    }

    /**
     * @param  array<mixed>  $node
     * @param  list<string>  $types
     */
    private function collectSchemaTypesRecursive(array $node, array &$types): void
    {
        if (isset($node['@type'])) {
            foreach ((array) $node['@type'] as $t) {
                if (is_string($t) && trim($t) !== '') {
                    $types[] = trim($t);
                }
            }
        }
        foreach ($node as $val) {
            if (is_array($val)) {
                $this->collectSchemaTypesRecursive($val, $types);
            }
        }
    }

    private function extractLastUpdated(string $html): ?string
    {
        if (preg_match('#<meta[^>]+property=["\']article:modified_time["\'][^>]+content=["\']([^"\']+)["\']#i', $html, $m)) {
            return Str::limit(trim($m[1]), 40, '');
        }
        if (preg_match('#"dateModified"\s*:\s*"([^"]+)"#i', $html, $m)) {
            return Str::limit(trim($m[1]), 40, '');
        }

        return null;
    }

    /**
     * @param  list<string>  $h2
     * @param  list<string>  $h3
     * @param  list<string>  $schemaTypes
     */
    private function detectFaqPresence(array $h2, array $h3, array $schemaTypes): bool
    {
        if (in_array('FAQPage', $schemaTypes, true)) {
            return true;
        }
        foreach (array_merge($h2, $h3) as $heading) {
            if (preg_match('/\b(faq|pertanyaan|tanya jawab|frequently asked)\b/i', $heading) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $crawl
     * @return array<string, mixed>
     */
    private function compactForAi(array $crawl): array
    {
        return [
            'url' => $crawl['url'] ?? null,
            'organic_position' => $crawl['organic_position'] ?? null,
            'crawl_status' => $crawl['crawl_status'] ?? 'could_not_be_crawled',
            'title' => $crawl['title'] ?? null,
            'meta_description' => $crawl['meta_description'] ?? null,
            'h1' => $crawl['h1'] ?? null,
            'h2' => array_slice((array) ($crawl['h2'] ?? []), 0, 12),
            'word_count' => $crawl['word_count'] ?? null,
            'has_faq' => (bool) ($crawl['has_faq'] ?? false),
            'schema_types' => $crawl['schema_types'] ?? [],
            'internal_links_count' => $crawl['internal_links_count'] ?? null,
        ];
    }
}
