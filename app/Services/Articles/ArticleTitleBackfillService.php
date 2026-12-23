<?php

namespace App\Services\Articles;

use App\Models\Article;
use App\Models\User;
use App\Services\ActivityLogger;

class ArticleTitleBackfillService
{
    public function __construct(
        private readonly ArticleTitleResolver $titleResolver,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Backfill missing titles for already-registered articles without creating duplicates
     * and without overwriting any existing non-empty title.
     *
     * @return array{
     *     scanned: int,
     *     updated: int,
     *     failed: int,
     *     sources: array<string, int>,
     *     failed_articles: list<array{id: int, url: string, reason: string}>
     * }
     */
    public function backfill(?User $actor = null, int $limit = 100, ?string $ipAddress = null): array
    {
        $articles = Article::query()
            ->publishedPosts()
            ->where(function ($query): void {
                $query->whereNull('title')
                    ->orWhereRaw('TRIM(title) = ?', ['']);
            })
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get();

        $summary = [
            'scanned' => $articles->count(),
            'updated' => 0,
            'failed' => 0,
            'sources' => [],
            'failed_articles' => [],
        ];

        if ($articles->isEmpty()) {
            return $summary;
        }

        // Pre-fetch WordPress REST API title map once per unique origin for fast batch backfill.
        /** @var array<string, array<string, string>> $restMapsByOrigin */
        $restMapsByOrigin = [];

        foreach ($articles as $article) {
            // Double-check preservation rule: never overwrite an existing non-empty title.
            if (filled(trim((string) ($article->title ?? '')))) {
                continue;
            }

            $targetUrl = (string) ($article->url ?: $article->normalized_url);
            $originKey = $this->originKey($targetUrl);

            if ($originKey !== '' && ! array_key_exists($originKey, $restMapsByOrigin)) {
                $restMapsByOrigin[$originKey] = $this->titleResolver->fetchWordPressRestTitleMap($targetUrl);
            }

            $resolved = $this->titleResolver->resolveForUrl(
                $targetUrl,
                $restMapsByOrigin[$originKey] ?? []
            );

            if ($resolved['title'] !== null) {
                $article->update(['title' => $resolved['title']]);
                $summary['updated']++;
                $source = (string) ($resolved['source'] ?? 'unknown');
                $summary['sources'][$source] = ($summary['sources'][$source] ?? 0) + 1;
            } else {
                $summary['failed']++;
                $summary['failed_articles'][] = [
                    'id' => (int) $article->id,
                    'url' => $targetUrl,
                    'reason' => (string) ($resolved['reason'] ?? 'Judul tidak ditemukan.'),
                ];
            }
        }

        $this->activityLogger->log(
            action: 'articles.titles_backfilled',
            actor: $actor,
            metadata: [
                'scanned' => $summary['scanned'],
                'updated' => $summary['updated'],
                'failed' => $summary['failed'],
                'sources' => $summary['sources'],
                'failed_article_ids' => array_map(
                    static fn (array $item): int => $item['id'],
                    array_slice($summary['failed_articles'], 0, 20)
                ),
            ],
            ipAddress: $ipAddress,
        );

        return $summary;
    }

    private function originKey(string $url): string
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        return strtolower($parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : ''));
    }
}
