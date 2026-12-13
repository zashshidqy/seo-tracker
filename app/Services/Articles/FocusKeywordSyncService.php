<?php

namespace App\Services\Articles;

use App\Enums\FocusKeywordSource;
use App\Models\Article;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\WordPress\YoastFocusKeyphraseResolver;

class FocusKeywordSyncService
{
    public function __construct(
        private readonly YoastFocusKeyphraseResolver $yoastResolver,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Resolve effective Focus Keyword and source using strict priority:
     * 1. Yoast SEO Focus Keyphrase (primary when available)
     * 2. Manual Focus Keyword (fallback when Yoast metadata is unavailable/empty)
     * 3. None (undetermined)
     *
     * @return array{
     *     focus_keyword: ?string,
     *     focus_keyword_source: FocusKeywordSource,
     *     yoast_focus_keyword: ?string,
     *     manual_focus_keyword: ?string,
     *     has_conflict: bool
     * }
     */
    public function resolveEffective(?string $yoastKeyword, ?string $manualKeyword): array
    {
        $cleanYoast = $this->yoastResolver->cleanKeyword($yoastKeyword);
        $cleanManual = $this->yoastResolver->cleanKeyword($manualKeyword);

        $hasConflict = $cleanYoast !== null
            && $cleanManual !== null
            && mb_strtolower($cleanYoast, 'UTF-8') !== mb_strtolower($cleanManual, 'UTF-8');

        if ($cleanYoast !== null) {
            return [
                'focus_keyword' => $cleanYoast,
                'focus_keyword_source' => FocusKeywordSource::Yoast,
                'yoast_focus_keyword' => $cleanYoast,
                'manual_focus_keyword' => $cleanManual,
                'has_conflict' => $hasConflict,
            ];
        }

        if ($cleanManual !== null) {
            return [
                'focus_keyword' => $cleanManual,
                'focus_keyword_source' => FocusKeywordSource::Manual,
                'yoast_focus_keyword' => null,
                'manual_focus_keyword' => $cleanManual,
                'has_conflict' => false,
            ];
        }

        return [
            'focus_keyword' => null,
            'focus_keyword_source' => FocusKeywordSource::None,
            'yoast_focus_keyword' => null,
            'manual_focus_keyword' => null,
            'has_conflict' => false,
        ];
    }

    /**
     * Apply a Yoast resolution payload to an existing Article without ever wiping manual fallback keywords.
     *
     * @param  array{keyword: ?string, status: string, source_endpoint: ?string, reason: ?string}  $resolution
     * @return array{
     *     changed: bool,
     *     status: string,
     *     source: FocusKeywordSource,
     *     has_conflict: bool,
     *     reason: ?string
     * }
     */
    public function applyYoastResolution(Article $article, array $resolution): array
    {
        $existingManual = $article->manual_focus_keyword;
        if ($existingManual === null && $article->focus_keyword_source === FocusKeywordSource::Manual && filled($article->focus_keyword)) {
            $existingManual = $article->focus_keyword;
        }

        // If Yoast metadata/endpoint is unavailable, preserve current stored values intact.
        if ($resolution['status'] === YoastFocusKeyphraseResolver::STATUS_UNAVAILABLE) {
            return [
                'changed' => false,
                'status' => YoastFocusKeyphraseResolver::STATUS_UNAVAILABLE,
                'source' => $article->effectiveFocusKeywordSource(),
                'has_conflict' => $article->hasKeywordConflict(),
                'reason' => $resolution['reason'],
            ];
        }

        $nextYoast = $resolution['status'] === YoastFocusKeyphraseResolver::STATUS_FOUND
            ? $resolution['keyword']
            : null;

        $resolved = $this->resolveEffective($nextYoast, $existingManual);

        $changed = $article->focus_keyword !== $resolved['focus_keyword']
            || $article->focus_keyword_source !== $resolved['focus_keyword_source']
            || $article->yoast_focus_keyword !== $resolved['yoast_focus_keyword']
            || $article->manual_focus_keyword !== $resolved['manual_focus_keyword'];

        $article->update([
            'focus_keyword' => $resolved['focus_keyword'],
            'focus_keyword_source' => $resolved['focus_keyword_source'],
            'yoast_focus_keyword' => $resolved['yoast_focus_keyword'],
            'manual_focus_keyword' => $resolved['manual_focus_keyword'],
            'focus_keyword_synced_at' => now(),
        ]);

        return [
            'changed' => $changed,
            'status' => $resolution['status'],
            'source' => $resolved['focus_keyword_source'],
            'has_conflict' => $resolved['has_conflict'],
            'reason' => $resolution['reason'],
        ];
    }

    /**
     * Save or clear an editor's manual fallback keyword while respecting Yoast priority rules.
     *
     * @return array{article: Article, has_conflict: bool}
     */
    public function updateManualKeyword(
        Article $article,
        ?string $rawManualKeyword,
        ?User $actor = null,
        ?string $ipAddress = null,
    ): array {
        $resolved = $this->resolveEffective($article->yoast_focus_keyword, $rawManualKeyword);

        $article->update([
            'focus_keyword' => $resolved['focus_keyword'],
            'focus_keyword_source' => $resolved['focus_keyword_source'],
            'yoast_focus_keyword' => $resolved['yoast_focus_keyword'],
            'manual_focus_keyword' => $resolved['manual_focus_keyword'],
        ]);

        $this->activityLogger->log(
            action: 'article.focus_keyword_updated',
            actor: $actor,
            subject: $article,
            metadata: [
                'source' => $resolved['focus_keyword_source']->value,
                'has_conflict' => $resolved['has_conflict'],
                'manual_set' => $resolved['manual_focus_keyword'] !== null,
            ],
            ipAddress: $ipAddress,
        );

        return [
            'article' => $article->fresh(),
            'has_conflict' => $resolved['has_conflict'],
        ];
    }

    /**
     * Synchronize Yoast Focus Keyphrase for a single article.
     *
     * @param  array<string, array{keyword: ?string, status: string, source_endpoint: ?string, reason: ?string}>  $prefetchedMap
     * @return array{
     *     changed: bool,
     *     status: string,
     *     source: FocusKeywordSource,
     *     has_conflict: bool,
     *     reason: ?string
     * }
     */
    public function syncArticle(
        Article $article,
        ?User $actor = null,
        ?string $ipAddress = null,
        array $prefetchedMap = [],
    ): array {
        $targetUrl = (string) ($article->url ?: $article->normalized_url);
        $resolution = $this->yoastResolver->resolveForUrl($targetUrl, $prefetchedMap);
        $outcome = $this->applyYoastResolution($article, $resolution);

        $this->activityLogger->log(
            action: 'article.yoast_keyword_synced',
            actor: $actor,
            subject: $article,
            metadata: [
                'status' => $outcome['status'],
                'source' => $outcome['source']->value,
                'changed' => $outcome['changed'],
                'has_conflict' => $outcome['has_conflict'],
            ],
            ipAddress: $ipAddress,
        );

        return $outcome;
    }

    /**
     * Synchronize Yoast Focus Keyphrase across active articles in batch.
     *
     * @return array{
     *     scanned: int,
     *     synced_yoast: int,
     *     fallback_manual: int,
     *     empty: int,
     *     unavailable: int,
     *     conflicts: int
     * }
     */
    public function syncBatch(?User $actor = null, int $limit = 100, ?string $ipAddress = null): array
    {
        $articles = Article::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get();

        $summary = [
            'scanned' => $articles->count(),
            'synced_yoast' => 0,
            'fallback_manual' => 0,
            'empty' => 0,
            'unavailable' => 0,
            'conflicts' => 0,
        ];

        if ($articles->isEmpty()) {
            return $summary;
        }

        /** @var array<string, array<string, array{keyword: ?string, status: string, source_endpoint: ?string, reason: ?string}>> $mapsByOrigin */
        $mapsByOrigin = [];

        foreach ($articles as $article) {
            $targetUrl = (string) ($article->url ?: $article->normalized_url);
            $originKey = $this->originKey($targetUrl);

            if ($originKey !== '' && ! array_key_exists($originKey, $mapsByOrigin)) {
                $mapsByOrigin[$originKey] = $this->yoastResolver->fetchFocusKeyphraseMap($targetUrl);
            }

            $resolution = $this->yoastResolver->resolveForUrl($targetUrl, $mapsByOrigin[$originKey] ?? []);
            $outcome = $this->applyYoastResolution($article, $resolution);

            if ($outcome['status'] === YoastFocusKeyphraseResolver::STATUS_UNAVAILABLE) {
                $summary['unavailable']++;
            } elseif ($outcome['source'] === FocusKeywordSource::Yoast) {
                $summary['synced_yoast']++;
            } elseif ($outcome['source'] === FocusKeywordSource::Manual) {
                $summary['fallback_manual']++;
            } else {
                $summary['empty']++;
            }

            if ($outcome['has_conflict']) {
                $summary['conflicts']++;
            }
        }

        $this->activityLogger->log(
            action: 'articles.yoast_keywords_synced',
            actor: $actor,
            metadata: $summary,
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
