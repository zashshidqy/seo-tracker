<?php

namespace App\Services\Serp;

use App\Services\Serp\Providers\DataForSeoSerpProvider;
use App\Services\Serp\Providers\SerpApiSerpProvider;

class SerpProviderManager
{
    public function __construct(
        private readonly DataForSeoSerpProvider $dataForSeo,
        private readonly SerpApiSerpProvider $serpApi,
    ) {}

    public function activeProvider(): SerpRankProviderInterface
    {
        $driver = strtolower(trim((string) config('seo.serp.provider', 'dataforseo')));

        return match ($driver) {
            'serpapi' => $this->serpApi,
            default => $this->dataForSeo,
        };
    }

    /**
     * Safe metadata for UI/status views (never exposes API keys or credentials).
     *
     * @return array{
     *     name: string,
     *     display_name: string,
     *     is_configured: bool,
     *     supports_indonesia_nationwide: bool,
     *     indonesia_location_code: ?int,
     *     location_label: string,
     *     cost_per_request_usd: float
     * }
     */
    public function summary(): array
    {
        $provider = $this->activeProvider();
        $depth = (int) config('seo.serp.default_search_depth', 30);

        return [
            'name' => $provider->name(),
            'display_name' => $provider->displayName(),
            'is_configured' => $provider->isConfigured(),
            'supports_indonesia_nationwide' => $provider->supportsIndonesiaNationwide(),
            'indonesia_location_code' => $provider->indonesiaLocationCode(),
            'location_label' => (string) config('seo.serp.default_location_label', 'Indonesia (Nationwide)'),
            'cost_per_request_usd' => $provider->estimatedCostPerRequestUsd($depth),
        ];
    }
}
