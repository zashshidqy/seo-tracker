<?php

namespace App\Services\Articles;

use App\Enums\ArticleSource;
use App\Models\Article;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Validation\ValidationException;

class ArticleService
{
    public function __construct(
        private readonly UrlNormalizer $normalizer,
        private readonly DomainAllowlistService $allowlistService,
        private readonly ActivityLogger $activityLogger,
        private readonly ArticleTitleResolver $titleResolver,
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

        $article = Article::query()->create([
            'created_by' => $actor->id,
            'title' => $title,
            'url' => $rawUrl,
            'normalized_url' => $normalizedUrl,
            'normalized_url_hash' => $hash,
            'focus_keyword' => filled($data['focus_keyword'] ?? null) ? trim((string) $data['focus_keyword']) : null,
            'source' => $data['source'] ?? ArticleSource::Manual,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $this->activityLogger->log(
            action: 'article.created',
            actor: $actor,
            subject: $article,
            metadata: ['source' => $article->source->value],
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

        $article->update([
            'title' => filled($data['title'] ?? null) ? trim((string) $data['title']) : null,
            'url' => trim((string) $data['url']),
            'normalized_url' => $normalizedUrl,
            'normalized_url_hash' => $hash,
            'focus_keyword' => filled($data['focus_keyword'] ?? null) ? trim((string) $data['focus_keyword']) : null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $this->activityLogger->log(
            action: 'article.updated',
            actor: $actor,
            subject: $article,
            metadata: ['is_active' => $article->is_active],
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
