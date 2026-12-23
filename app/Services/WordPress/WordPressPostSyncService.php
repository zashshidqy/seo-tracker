<?php

namespace App\Services\WordPress;

use App\Enums\ArticleSource;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Articles\ArticleTitleResolver;
use App\Services\Articles\DomainAllowlistService;
use App\Services\Articles\FocusKeywordSyncService;
use App\Services\Articles\UrlNormalizer;
use App\Services\Seo\Crawler\CrawlerSecurityException;
use App\Services\Seo\Crawler\DestinationValidator;
use App\Services\Seo\Crawler\SafeHttpFetcher;
use App\Services\Seo\Crawler\ValidatedDestination;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class WordPressPostSyncService
{
    public const MAX_PAGES = 20;

    public const PER_PAGE = 100;

    public function __construct(
        private readonly DestinationValidator $destinationValidator,
        private readonly SafeHttpFetcher $httpFetcher,
        private readonly UrlNormalizer $urlNormalizer,
        private readonly DomainAllowlistService $allowlistService,
        private readonly ArticleTitleResolver $titleResolver,
        private readonly YoastFocusKeyphraseResolver $yoastResolver,
        private readonly FocusKeywordSyncService $focusKeywordSyncService,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Fetch published WordPress blog posts ONLY from `/wp-json/wp/v2/posts?status=publish`.
     * Explicitly rejects non-post types (`page`, `product`, `pgs-portfolio`, etc.) and non-publish
     * statuses (`draft`, `future`, `pending`, `private`, `trash`).
     *
     * @return array{
     *     available: bool,
     *     completed: bool,
     *     origin: ?string,
     *     posts: array<string, array{
     *         wp_post_id: ?int,
     *         url: string,
     *         normalized_url: string,
     *         normalized_url_hash: string,
     *         title: ?string,
     *         type: string,
     *         status: string,
     *         yoast: array{keyword: ?string, status: string, source_endpoint: ?string, reason: ?string}
     *     }>,
     *     rejected_non_post: int,
     *     rejected_non_publish: int,
     *     pages_fetched: int,
     *     error: ?string
     * }
     */
    public function fetchPublishedPostsMap(string $sampleUrl, int $maxPages = self::MAX_PAGES): array
    {
        $origin = $this->extractOrigin($sampleUrl);
        if ($origin === null) {
            return [
                'available' => false,
                'completed' => false,
                'origin' => null,
                'posts' => [],
                'rejected_non_post' => 0,
                'rejected_non_publish' => 0,
                'pages_fetched' => 0,
                'error' => 'Origin WordPress tidak valid.',
            ];
        }

        $fields = $this->restFieldsQueryParam();
        $contextQuery = $this->contextQuerySegment();
        $posts = [];
        $rejectedNonPost = 0;
        $rejectedNonPublish = 0;
        $pagesFetched = 0;
        $available = false;
        $completed = false;
        $lastError = null;

        for ($page = 1; $page <= $maxPages; $page++) {
            $endpoint = "{$origin}/wp-json/wp/v2/posts?per_page=".self::PER_PAGE."&page={$page}&status=publish{$contextQuery}&_fields={$fields}";

            try {
                $destination = $this->destinationValidator->validate($endpoint);
            } catch (CrawlerSecurityException $exception) {
                $lastError = "Permintaan WordPress REST API diblokir ({$exception->errorCode}).";
                Log::warning('WordPress posts sync blocked by destination validator.', [
                    'origin' => $origin,
                    'error_code' => $exception->errorCode,
                ]);
                break;
            }

            try {
                $response = $this->buildClient($destination)->get($destination->fetchUrl());
            } catch (ConnectionException) {
                $lastError = 'Koneksi ke WordPress REST API gagal atau timeout.';
                Log::warning('WordPress posts REST API connection failed.', [
                    'origin' => $origin,
                    'page' => $page,
                ]);
                break;
            }

            if (! $response->successful()) {
                $lastError = "WordPress REST API mengembalikan HTTP {$response->status()}.";
                Log::info('WordPress posts REST API returned non-success status.', [
                    'origin' => $origin,
                    'page' => $page,
                    'http_status' => $response->status(),
                ]);
                break;
            }

            $items = $response->json();
            if (! is_array($items)) {
                $lastError = 'Format respons WordPress REST API tidak valid.';
                break;
            }

            $available = true;
            $pagesFetched++;

            if ($items === []) {
                $completed = true;
                break;
            }

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $type = strtolower(trim((string) ($item['type'] ?? 'post')));
                if ($type !== 'post') {
                    $rejectedNonPost++;

                    continue;
                }

                $status = strtolower(trim((string) ($item['status'] ?? 'publish')));
                if ($status !== 'publish') {
                    $rejectedNonPublish++;

                    continue;
                }

                $link = trim((string) ($item['link'] ?? ''));
                if ($link === '') {
                    continue;
                }

                try {
                    $normalizedUrl = $this->urlNormalizer->normalize($link);
                } catch (InvalidArgumentException) {
                    continue;
                }

                if (! $this->allowlistService->isHostAllowed($this->normalizerHost($normalizedUrl))) {
                    continue;
                }

                $hash = Article::hashNormalizedUrl($normalizedUrl);
                $title = $this->titleResolver->cleanTitle(
                    is_array($item['title'] ?? null) ? ($item['title']['rendered'] ?? null) : null
                );
                $extractedYoast = $this->yoastResolver->extractKeyphraseFromItem($item);

                $posts[$hash] = [
                    'wp_post_id' => isset($item['id']) && is_numeric($item['id']) ? (int) $item['id'] : null,
                    'url' => $link,
                    'normalized_url' => $normalizedUrl,
                    'normalized_url_hash' => $hash,
                    'title' => $title,
                    'type' => 'post',
                    'status' => 'publish',
                    'yoast' => [
                        'keyword' => $extractedYoast['keyword'],
                        'status' => $extractedYoast['status'],
                        'source_endpoint' => 'posts',
                        'reason' => $extractedYoast['reason'],
                    ],
                ];
            }

            $totalPages = max(1, (int) $response->header('X-WP-TotalPages', '1'));
            if ($page >= $totalPages || count($items) < self::PER_PAGE) {
                $completed = true;
                break;
            }
        }

        return [
            'available' => $available,
            'completed' => $completed,
            'origin' => $origin,
            'posts' => $posts,
            'rejected_non_post' => $rejectedNonPost,
            'rejected_non_publish' => $rejectedNonPublish,
            'pages_fetched' => $pagesFetched,
            'error' => $available ? null : $lastError,
        ];
    }

    /**
     * Synchronize published WordPress blog posts (`post_type=post`, `status=publish`) directly from
     * `/wp-json/wp/v2/posts` and non-destructively classify any existing non-post records from the
     * same origin as inactive so audit history and historical reports are never deleted.
     *
     * @return array{
     *     success: bool,
     *     origin: ?string,
     *     imported: int,
     *     updated: int,
     *     keywords_synced: int,
     *     deactivated_non_posts: int,
     *     rejected_non_post: int,
     *     rejected_non_publish: int,
     *     total_published_posts: int,
     *     error: ?string
     * }
     */
    public function syncPublishedPosts(string $siteUrl, ?User $actor = null, ?string $ipAddress = null): array
    {
        $fetched = $this->fetchPublishedPostsMap($siteUrl);

        if (! $fetched['available']) {
            return [
                'success' => false,
                'origin' => $fetched['origin'],
                'imported' => 0,
                'updated' => 0,
                'keywords_synced' => 0,
                'deactivated_non_posts' => 0,
                'rejected_non_post' => $fetched['rejected_non_post'],
                'rejected_non_publish' => $fetched['rejected_non_publish'],
                'total_published_posts' => 0,
                'error' => $fetched['error'] ?? 'Gagal mengakses WordPress REST API (/wp-json/wp/v2/posts).',
            ];
        }

        $imported = 0;
        $updated = 0;
        $keywordsSynced = 0;
        $deactivatedNonPosts = 0;
        $publishedHashes = array_keys($fetched['posts']);

        $creatorId = $actor?->id
            ?? User::query()->where('role', UserRole::Admin->value)->value('id')
            ?? User::query()->value('id');

        foreach ($fetched['posts'] as $hash => $postData) {
            $existing = Article::withTrashed()->where('normalized_url_hash', $hash)->first();

            if ($existing !== null) {
                if ($existing->trashed()) {
                    continue;
                }

                $updatePayload = [
                    'wp_post_id' => $postData['wp_post_id'] ?? $existing->wp_post_id,
                    'wp_post_type' => 'post',
                    'wp_post_status' => 'publish',
                    'is_active' => true,
                ];

                if (filled($postData['title']) && blank(trim((string) ($existing->title ?? '')))) {
                    $updatePayload['title'] = $postData['title'];
                }

                $existing->update($updatePayload);
                $updated++;

                $yoastOutcome = $this->focusKeywordSyncService->applyYoastResolution($existing, $postData['yoast']);
                if ($yoastOutcome['changed']) {
                    $keywordsSynced++;
                }

                continue;
            }

            $yoastKeyword = $postData['yoast']['status'] === YoastFocusKeyphraseResolver::STATUS_FOUND
                ? $postData['yoast']['keyword']
                : null;
            $resolvedKeyword = $this->focusKeywordSyncService->resolveEffective($yoastKeyword, null);

            Article::query()->create([
                'created_by' => $creatorId,
                'title' => $postData['title'],
                'url' => $postData['url'],
                'normalized_url' => $postData['normalized_url'],
                'normalized_url_hash' => $hash,
                'wp_post_id' => $postData['wp_post_id'],
                'wp_post_type' => 'post',
                'wp_post_status' => 'publish',
                'focus_keyword' => $resolvedKeyword['focus_keyword'],
                'focus_keyword_source' => $resolvedKeyword['focus_keyword_source'],
                'yoast_focus_keyword' => $resolvedKeyword['yoast_focus_keyword'],
                'manual_focus_keyword' => null,
                'focus_keyword_synced_at' => $postData['yoast']['status'] !== YoastFocusKeyphraseResolver::STATUS_UNAVAILABLE ? now() : null,
                'source' => ArticleSource::WpApi,
                'is_active' => true,
            ]);

            if ($resolvedKeyword['focus_keyword'] !== null) {
                $keywordsSynced++;
            }

            $imported++;
        }

        // Non-destructively mark existing active non-post / unpublished entries from the same origin as inactive.
        // Only run when full pagination completed with at least one published post to avoid accidental mass deactivation.
        if ($fetched['completed'] && $fetched['origin'] !== null && $publishedHashes !== []) {
            $originHost = $this->normalizerHost($fetched['origin']);
            $existingActive = Article::query()
                ->where('is_active', true)
                ->get();

            foreach ($existingActive as $article) {
                $articleHost = $this->normalizerHost((string) $article->normalized_url);
                if ($articleHost !== $originHost) {
                    continue;
                }

                if (in_array($article->normalized_url_hash, $publishedHashes, true)) {
                    continue;
                }

                $detectedType = $this->inferNonPostType((string) $article->normalized_url);
                $article->update([
                    'is_active' => false,
                    'wp_post_type' => $detectedType,
                    'wp_post_status' => $detectedType === 'post' ? 'draft' : 'publish',
                ]);
                $deactivatedNonPosts++;
            }
        }

        $summary = [
            'success' => true,
            'origin' => $fetched['origin'],
            'imported' => $imported,
            'updated' => $updated,
            'keywords_synced' => $keywordsSynced,
            'deactivated_non_posts' => $deactivatedNonPosts,
            'rejected_non_post' => $fetched['rejected_non_post'],
            'rejected_non_publish' => $fetched['rejected_non_publish'],
            'total_published_posts' => count($fetched['posts']),
            'error' => null,
        ];

        $this->activityLogger->log(
            action: 'articles.synced.wordpress_posts',
            actor: $actor,
            metadata: $summary,
            ipAddress: $ipAddress,
        );

        return $summary;
    }

    public function inferNonPostType(string $normalizedUrl): string
    {
        $path = strtolower((string) (parse_url($normalizedUrl, PHP_URL_PATH) ?? ''));

        if (preg_match('#/(pgs-portfolio|portfolio|project)(/|$)#i', $path) === 1) {
            return 'pgs-portfolio';
        }

        if (preg_match('#/(product|products|shop|produk)(/|$)#i', $path) === 1) {
            return 'product';
        }

        return 'non_post';
    }

    private function buildClient(ValidatedDestination $destination): PendingRequest
    {
        $headers = [
            'User-Agent' => (string) config('seo.crawler.user_agent', 'SEOTrackerBot/1.0'),
            'Accept' => 'application/json',
        ];

        $authenticated = $this->hasRestCredentials();
        if ($authenticated) {
            $headers['Cache-Control'] = 'no-cache';
        }

        $client = Http::withHeaders($headers)
            ->timeout(12)
            ->connectTimeout(5)
            ->withoutRedirecting()
            ->withOptions($this->httpFetcher->buildTransportOptions($destination));

        if ($authenticated) {
            $client = $client->withBasicAuth(
                trim((string) config('seo.wordpress.rest_username', '')),
                trim((string) config('seo.wordpress.rest_app_password', '')),
            );
        }

        return $client;
    }

    private function hasRestCredentials(): bool
    {
        return trim((string) config('seo.wordpress.rest_username', '')) !== ''
            && trim((string) config('seo.wordpress.rest_app_password', '')) !== '';
    }

    private function contextQuerySegment(): string
    {
        return $this->hasRestCredentials() ? '&context=edit' : '';
    }

    private function restFieldsQueryParam(): string
    {
        $fields = array_values(array_unique([
            'id',
            'link',
            'slug',
            'type',
            'status',
            'title',
            'meta',
            'yoast_meta',
            'yoast_head_json',
            $this->yoastResolver->configuredFocusField(),
        ]));

        return implode(',', $fields);
    }

    private function extractOrigin(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower(rtrim((string) $parts['host'], '.'));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return "{$scheme}://{$host}{$port}";
    }

    private function normalizerHost(string $url): string
    {
        return strtolower(rtrim((string) (parse_url($url, PHP_URL_HOST) ?? ''), '.'));
    }
}
