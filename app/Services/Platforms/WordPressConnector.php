<?php

namespace App\Services\Platforms;

use App\Enums\WebsitePlatform;
use App\Models\Article;
use App\Models\User;
use App\Models\Website;
use App\Services\WordPress\WordPressPostSyncService;
use Throwable;

class WordPressConnector implements WebsiteConnectorInterface
{
    public function __construct(
        private readonly WordPressPostSyncService $postSyncService,
        private readonly GenericWebsiteConnector $genericConnector,
    ) {}

    public function supports(Website $website): bool
    {
        return $website->platform === WebsitePlatform::WordPress;
    }

    public function syncWebsite(Website $website, ?User $actor = null): array
    {
        try {
            $summary = $this->postSyncService->syncPublishedPosts($website->base_url, $actor);

            // Bind newly synced or matching-domain published posts to this website.
            Article::query()
                ->whereNull('website_id')
                ->where('normalized_url', 'like', '%://'.$website->domain.'%')
                ->update(['website_id' => $website->id]);

            $activeArticles = Article::query()
                ->where('website_id', $website->id)
                ->where('is_active', true)
                ->count();

            $website->update([
                'last_synced_at' => now(),
                'last_sync_status' => 'completed',
                'last_sync_error' => null,
                'articles_count' => $activeArticles,
                'pages_count' => max($activeArticles, (int) ($summary['fetched_posts'] ?? 0)),
            ]);

            return [
                'status' => 'completed',
                'pages_discovered' => (int) ($summary['fetched_posts'] ?? 0),
                'articles_synced' => (int) ($summary['imported'] ?? 0) + (int) ($summary['updated'] ?? 0),
                'limitations' => [],
                'error' => null,
            ];
        } catch (Throwable $e) {
            $website->update([
                'last_synced_at' => now(),
                'last_sync_status' => 'failed',
                'last_sync_error' => $e->getMessage(),
            ]);

            return [
                'status' => 'failed',
                'pages_discovered' => 0,
                'articles_synced' => 0,
                'limitations' => [],
                'error' => $e->getMessage(),
            ];
        }
    }

    public function inspectPage(string $url): array
    {
        return $this->genericConnector->inspectPage($url);
    }
}
