<?php

namespace App\Console\Commands;

use App\Services\Settings\ApplicationSettingsService;
use App\Services\WordPress\WordPressPostSyncService;
use Illuminate\Console\Command;

class SyncWordPressPostsCommand extends Command
{
    protected $signature = 'app:sync-wordpress-posts {--url= : Optional WordPress site origin URL}';

    protected $description = 'Synchronize published WordPress blog posts (/wp-json/wp/v2/posts?status=publish) only';

    public function handle(
        ApplicationSettingsService $settingsService,
        WordPressPostSyncService $syncService,
    ): int {
        $siteUrl = trim((string) ($this->option('url') ?: ''));
        if ($siteUrl === '') {
            $settings = $settingsService->all();
            $sitemapUrl = trim((string) ($settings['sitemap_url'] ?? ''));
            if ($sitemapUrl !== '') {
                $siteUrl = $sitemapUrl;
            } else {
                $hosts = (array) ($settings['allowed_hosts'] ?? []);
                if ($hosts !== []) {
                    $siteUrl = 'https://'.ltrim((string) $hosts[0], '/');
                }
            }
        }

        if ($siteUrl === '') {
            $this->error('Origin WordPress belum dikonfigurasi (atur Allowed Hosts atau Sitemap URL di Settings).');

            return self::FAILURE;
        }

        $summary = $syncService->syncPublishedPosts($siteUrl);

        if (! $summary['success']) {
            $this->error('Sinkronisasi WordPress posts gagal: '.($summary['error'] ?? 'Unknown error'));

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Sinkronisasi WordPress posts selesai (%s): %d published posts, %d baru, %d diperbarui, %d Yoast keyword tersinkron, %d non-post dinonaktifkan.',
            $summary['origin'],
            $summary['total_published_posts'],
            $summary['imported'],
            $summary['updated'],
            $summary['keywords_synced'],
            $summary['deactivated_non_posts'],
        ));

        return self::SUCCESS;
    }
}
