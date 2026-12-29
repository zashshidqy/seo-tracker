<?php

namespace App\Services\Articles;

use App\Models\ApplicationSetting;
use App\Models\Website;
use Illuminate\Support\Facades\Schema;
use Throwable;

class DomainAllowlistService
{
    public function __construct(private readonly UrlNormalizer $normalizer) {}

    /**
     * @return list<string>
     */
    public function getAllowedHosts(): array
    {
        $hosts = (array) config('seo.allowed_hosts', []);

        try {
            $setting = ApplicationSetting::query()
                ->where('key', 'allowed_hosts')
                ->first();

            if ($setting !== null) {
                $hosts = (array) $setting->typedValue();
            }

            if (Schema::hasTable('websites')) {
                $websiteDomains = Website::query()
                    ->where('status', 'active')
                    ->pluck('domain')
                    ->all();
                $hosts = array_merge($hosts, $websiteDomains);
            }
        } catch (Throwable) {
            // Fall back to config allowlist when running isolated unit tests without DB.
        }

        return $this->sanitizeHostList($hosts);
    }

    /**
     * Exact host matching with optional explicit wildcard boundary (*.domain.tld).
     * Never uses naive endsWith() matching.
     */
    public function isHostAllowed(?string $host, ?array $overrideAllowlist = null): bool
    {
        if ($host === null || trim($host) === '') {
            return false;
        }

        $normalizedHost = strtolower(rtrim(trim($host), '.'));

        if ($normalizedHost === 'localhost' || filter_var($normalizedHost, FILTER_VALIDATE_IP) !== false) {
            return false;
        }

        $allowlist = $overrideAllowlist !== null
            ? $this->sanitizeHostList($overrideAllowlist)
            : $this->getAllowedHosts();

        foreach ($allowlist as $rule) {
            if (str_starts_with($rule, '*.')) {
                $baseDomain = substr($rule, 2);
                if ($baseDomain !== '' && str_ends_with($normalizedHost, '.'.$baseDomain)) {
                    $subdomainPrefix = substr($normalizedHost, 0, -strlen('.'.$baseDomain));
                    if ($subdomainPrefix !== '' && ! str_starts_with($subdomainPrefix, '.') && ! str_ends_with($subdomainPrefix, '.')) {
                        return true;
                    }
                }

                continue;
            }

            if ($normalizedHost === $rule) {
                return true;
            }
        }

        return false;
    }

    public function isUrlAllowed(string $url, ?array $overrideAllowlist = null): bool
    {
        try {
            $normalized = $this->normalizer->normalize($url);
        } catch (\InvalidArgumentException) {
            return false;
        }

        $host = $this->normalizer->extractHost($normalized);

        return $this->isHostAllowed($host, $overrideAllowlist);
    }

    /**
     * Parse raw text (comma or newline separated) into a validated allowlist array.
     *
     * @param  array<int, mixed>|string  $input
     * @return list<string>
     */
    public function sanitizeHostList(array|string $input): array
    {
        $items = is_string($input)
            ? preg_split('/[\r\n,]+/', $input) ?: []
            : $input;

        $cleaned = [];

        foreach ($items as $item) {
            $host = strtolower(trim((string) $item));
            $host = preg_replace('#^https?://#', '', $host) ?? $host;
            $host = explode('/', $host)[0];
            $host = rtrim($host, '.');

            if ($host === '' || $host === 'localhost') {
                continue;
            }

            if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
                continue;
            }

            $isWildcard = str_starts_with($host, '*.');
            $domainPart = $isWildcard ? substr($host, 2) : $host;

            if ($domainPart === '' || ! str_contains($domainPart, '.')) {
                continue;
            }

            if (! preg_match('/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))+$/', $domainPart)) {
                continue;
            }

            $cleaned[] = $isWildcard ? '*.'.$domainPart : $domainPart;
        }

        return array_values(array_unique($cleaned));
    }
}
