<?php

namespace App\Services\Discovery;

use App\Models\ApplicationSetting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Articles\UrlNormalizer;
use App\Services\Seo\Crawler\IpSafetyClassifier;
use InvalidArgumentException;
use Throwable;

/**
 * Platform-level configuration for 100% Free Search Discovery sources (Self-hosted SearXNG & DuckDuckGo Instant).
 * Managed exclusively by Master Admin — zero paid SERP billing, zero Google Search scraping.
 */
class FreeDiscoveryConfigService
{
    public const KEY_SEARXNG_URL = 'discovery_searxng_base_url';

    public const KEY_DUCKDUCKGO_ENABLED = 'discovery_duckduckgo_enabled';

    public const KEY_ALLOW_PRIVATE_SEARXNG = 'discovery_allow_local_searxng';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly UrlNormalizer $urlNormalizer,
        private readonly IpSafetyClassifier $ipClassifier,
    ) {}

    public function searxngBaseUrl(): string
    {
        $configured = trim((string) config('seo.discovery.searxng_url', ''));
        if ($configured !== '') {
            return rtrim($configured, '/');
        }

        $stored = trim((string) $this->read(self::KEY_SEARXNG_URL, (string) env('SEARXNG_BASE_URL', '')));

        return rtrim($stored, '/');
    }

    public function isDuckDuckGoEnabled(): bool
    {
        if (config()->has('seo.discovery.duckduckgo_enabled')) {
            return (bool) config('seo.discovery.duckduckgo_enabled');
        }

        return filter_var($this->read(self::KEY_DUCKDUCKGO_ENABLED, true), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return array{searxng_url: string, searxng_configured: bool, duckduckgo_enabled: bool}
     */
    public function summary(): array
    {
        $url = $this->searxngBaseUrl();

        return [
            'searxng_url' => $url,
            'searxng_configured' => $url !== '' && (bool) preg_match('#^https?://#i', $url),
            'duckduckgo_enabled' => $this->isDuckDuckGoEnabled(),
        ];
    }

    public function save(
        ?string $searxngUrl,
        bool $duckDuckGoEnabled,
        User $actor,
        ?string $ipAddress = null,
    ): void {
        $cleanUrl = trim((string) $searxngUrl);
        if ($cleanUrl !== '') {
            $normalized = $this->urlNormalizer->normalize($cleanUrl);
            $host = strtolower((string) parse_url($normalized, PHP_URL_HOST));

            // Block cloud metadata endpoints unconditionally (169.254.169.254 / metadata.google.internal)
            if (in_array($host, ['169.254.169.254', 'metadata.google.internal', '100.100.100.200'], true)) {
                throw new InvalidArgumentException('Endpoint metadata cloud dilarang untuk SearXNG URL.');
            }
            if (filter_var($host, FILTER_VALIDATE_IP) !== false && ! $this->ipClassifier->isPublicIp($host)) {
                throw new InvalidArgumentException('SearXNG URL harus menggunakan domain yang valid, bukan IP privat mentah.');
            }
            $cleanUrl = rtrim($normalized, '/');
        }

        $this->write(self::KEY_SEARXNG_URL, $cleanUrl, $actor);
        $this->write(self::KEY_DUCKDUCKGO_ENABLED, $duckDuckGoEnabled ? '1' : '0', $actor);

        $this->activityLogger->log(
            action: 'master_admin.free_discovery_updated',
            actor: $actor,
            metadata: [
                'searxng_configured' => $cleanUrl !== '',
                'duckduckgo_enabled' => $duckDuckGoEnabled,
            ],
            ipAddress: $ipAddress,
            isPlatformEvent: true,
        );
    }

    private function read(string $key, mixed $default = null): mixed
    {
        try {
            $row = ApplicationSetting::query()->where('key', $key)->first();

            return $row?->value ?? $default;
        } catch (Throwable) {
            return $default;
        }
    }

    private function write(string $key, string $value, ?User $actor): void
    {
        ApplicationSetting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'type' => 'string', 'updated_by' => $actor?->id]
        );
    }
}
