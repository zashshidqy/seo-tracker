<?php

namespace App\Services\Settings;

use App\Models\ApplicationSetting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Articles\DomainAllowlistService;

class ApplicationSettingsService
{
    public function __construct(
        private readonly DomainAllowlistService $allowlistService,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $settings = ApplicationSetting::query()->get()->keyBy('key');

        $allowedHosts = isset($settings['allowed_hosts'])
            ? (array) $settings['allowed_hosts']->typedValue()
            : (array) config('seo.allowed_hosts', []);

        return [
            'allowed_hosts' => $this->allowlistService->sanitizeHostList($allowedHosts),
            'sitemap_url' => isset($settings['sitemap_url'])
                ? (string) $settings['sitemap_url']->value
                : (string) config('seo.sitemap_url', ''),
            'crawl_timeout' => isset($settings['crawl_timeout'])
                ? (int) $settings['crawl_timeout']->typedValue()
                : (int) config('seo.crawler.timeout', 15),
            'crawl_max_bytes' => isset($settings['crawl_max_bytes'])
                ? (int) $settings['crawl_max_bytes']->typedValue()
                : (int) config('seo.crawler.max_bytes', 5_242_880),
            'crawl_max_redirects' => isset($settings['crawl_max_redirects'])
                ? (int) $settings['crawl_max_redirects']->typedValue()
                : (int) config('seo.crawler.max_redirects', 5),
            'crawl_concurrency' => isset($settings['crawl_concurrency'])
                ? (int) $settings['crawl_concurrency']->typedValue()
                : (int) config('seo.crawler.concurrency', 1),
            'crawl_delay_ms' => isset($settings['crawl_delay_ms'])
                ? (int) $settings['crawl_delay_ms']->typedValue()
                : (int) config('seo.crawler.delay_ms', 1000),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(array $data, User $actor, ?string $ipAddress = null): void
    {
        $allowedHosts = $this->allowlistService->sanitizeHostList((string) ($data['allowed_hosts'] ?? ''));

        $payload = [
            'allowed_hosts' => ['value' => json_encode($allowedHosts, JSON_THROW_ON_ERROR), 'type' => 'json'],
            'sitemap_url' => ['value' => trim((string) ($data['sitemap_url'] ?? '')), 'type' => 'string'],
            'crawl_timeout' => ['value' => (string) (int) $data['crawl_timeout'], 'type' => 'integer'],
            'crawl_max_bytes' => ['value' => (string) (int) $data['crawl_max_bytes'], 'type' => 'integer'],
            'crawl_max_redirects' => ['value' => (string) (int) $data['crawl_max_redirects'], 'type' => 'integer'],
            'crawl_concurrency' => ['value' => (string) (int) $data['crawl_concurrency'], 'type' => 'integer'],
            'crawl_delay_ms' => ['value' => (string) (int) $data['crawl_delay_ms'], 'type' => 'integer'],
        ];

        foreach ($payload as $key => $meta) {
            ApplicationSetting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => $meta['value'],
                    'type' => $meta['type'],
                    'updated_by' => $actor->id,
                ]
            );
        }

        $this->activityLogger->log(
            action: 'settings.updated',
            actor: $actor,
            metadata: [
                'allowed_hosts_count' => count($allowedHosts),
                'sitemap_configured' => $payload['sitemap_url']['value'] !== '',
                'crawl_timeout' => (int) $data['crawl_timeout'],
                'crawl_concurrency' => (int) $data['crawl_concurrency'],
            ],
            ipAddress: $ipAddress
        );
    }
}
