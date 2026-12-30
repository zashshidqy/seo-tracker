<?php

namespace App\Services\Articles;

use App\Enums\ArticleSource;
use App\Models\Article;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\WordPress\YoastFocusKeyphraseResolver;
use Illuminate\Validation\ValidationException;

class ArticleService
{
    public function __construct(
        private readonly UrlNormalizer $normalizer,
        private readonly DomainAllowlistService $allowlistService,
        private readonly ActivityLogger $activityLogger,
        private readonly ArticleTitleResolver $titleResolver,
        private readonly YoastFocusKeyphraseResolver $yoastResolver,
        private readonly FocusKeywordSyncService $focusKeywordSyncService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(array $data, User $actor, ?string $ipAddress = null): Article
    {
        $normalizedUrl = $this->normalizeAndAuthorizeUrl((string) $data['url']);
        $hash = Article::hashNormalizedUrl($normalizedUrl);

        if (Article::withTrashed()->where('normalized_url_hash', $hash)->exists()) {
            throw ValidationException::withMessages([
                'url' => 'URL artikel ini sudah terdaftar (atau berada di arsip) setelah normalisasi.',
            ]);
        }

        $rawUrl = trim((string) $data['url']);
        $title = filled($data['title'] ?? null)
            ? $this->titleResolver->cleanTitle((string) $data['title'])
            : $this->titleResolver->resolveForUrl($rawUrl)['title'];

        $manualKeyword = filled($data['focus_keyword'] ?? null) ? trim((string) $data['focus_keyword']) : null;
        $yoastResolution = $this->yoastResolver->resolveForUrl($rawUrl);
        $yoastKeyword = $yoastResolution['status'] === YoastFocusKeyphraseResolver::STATUS_FOUND
            ? $yoastResolution['keyword']
            : null;
        $resolvedKeyword = $this->focusKeywordSyncService->resolveEffective($yoastKeyword, $manualKeyword);

        $article = Article::query()->create([
            'company_id' => $data['company_id'] ?? $actor->active_company_id,
            'website_id' => $data['website_id'] ?? null,
            'created_by' => $actor->id,
            'title' => $title,
            'url' => $rawUrl,
            'normalized_url' => $normalizedUrl,
            'normalized_url_hash' => $hash,
            'focus_keyword' => $resolvedKeyword['focus_keyword'],
            'focus_keyword_source' => $resolvedKeyword['focus_keyword_source'],
            'yoast_focus_keyword' => $resolvedKeyword['yoast_focus_keyword'],
            'manual_focus_keyword' => $resolvedKeyword['manual_focus_keyword'],
            'focus_keyword_synced_at' => $yoastResolution['status'] !== YoastFocusKeyphraseResolver::STATUS_UNAVAILABLE ? now() : null,
            'source' => $data['source'] ?? ArticleSource::Manual,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $this->activityLogger->log(
            action: 'article.created',
            actor: $actor,
            subject: $article,
            metadata: [
                'source' => $article->source->value,
                'focus_keyword_source' => $article->effectiveFocusKeywordSource()->value,
            ],
            ipAddress: $ipAddress
        );

        return $article;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(Article $article, array $data, User $actor, ?string $ipAddress = null): Article
    {
        $normalizedUrl = $this->normalizeAndAuthorizeUrl((string) $data['url']);
        $hash = Article::hashNormalizedUrl($normalizedUrl);

        $duplicateExists = Article::withTrashed()
            ->where('normalized_url_hash', $hash)
            ->where('id', '!=', $article->id)
            ->exists();

        if ($duplicateExists) {
            throw ValidationException::withMessages([
                'url' => 'URL artikel ini sudah digunakan oleh artikel lain setelah normalisasi.',
            ]);
        }

        $submittedManual = filled($data['focus_keyword'] ?? null) ? trim((string) $data['focus_keyword']) : null;
        $resolvedKeyword = $this->focusKeywordSyncService->resolveEffective($article->yoast_focus_keyword, $submittedManual);

        $article->update([
            'title' => filled($data['title'] ?? null) ? trim((string) $data['title']) : null,
            'url' => trim((string) $data['url']),
            'normalized_url' => $normalizedUrl,
            'normalized_url_hash' => $hash,
            'focus_keyword' => $resolvedKeyword['focus_keyword'],
            'focus_keyword_source' => $resolvedKeyword['focus_keyword_source'],
            'yoast_focus_keyword' => $resolvedKeyword['yoast_focus_keyword'],
            'manual_focus_keyword' => $resolvedKeyword['manual_focus_keyword'],
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $this->activityLogger->log(
            action: 'article.updated',
            actor: $actor,
            subject: $article,
            metadata: [
                'is_active' => $article->is_active,
                'focus_keyword_source' => $resolvedKeyword['focus_keyword_source']->value,
                'has_keyword_conflict' => $resolvedKeyword['has_conflict'],
            ],
            ipAddress: $ipAddress
        );

        return $article;
    }

    public function archive(Article $article, User $actor, ?string $ipAddress = null): void
    {
        $article->update(['is_active' => false]);
        $article->delete();

        $this->activityLogger->log(
            action: 'article.archived',
            actor: $actor,
            subject: $article,
            metadata: ['normalized_url' => $article->normalized_url],
            ipAddress: $ipAddress
        );
    }

    /**
     * @throws ValidationException
     */
    private function normalizeAndAuthorizeUrl(string $rawUrl): string
    {
        try {
            $normalizedUrl = $this->normalizer->normalize($rawUrl);
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'url' => $exception->getMessage(),
            ]);
        }

        $host = $this->normalizer->extractHost($normalizedUrl);
        if (! $this->allowlistService->isHostAllowed($host)) {
            throw ValidationException::withMessages([
                'url' => 'Host URL tidak termasuk dalam domain allowlist perusahaan yang disetujui.',
            ]);
        }

        return $normalizedUrl;
    }
}
