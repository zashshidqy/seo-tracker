<?php

namespace App\Services\Serp;

use App\Models\SerpProviderConfig;

class SerpProviderManager
{
    public function __construct(
        private readonly SerpProviderConfigService $config,
        private readonly SerpProviderRegistry $registry,
        private readonly SerpRequestService $requests,
        private readonly UnconfiguredSerpProvider $unconfiguredProvider,
    ) {}

    /**
     * The default provider, only when enabled with complete credentials.
     */
    public function activeProvider(): SerpProviderInterface
    {
        $row = $this->config->defaultConfig();
        if ($row === null || ! $this->registry->has($row->adapter)) {
            return $this->unconfiguredProvider;
        }

        $provider = $this->requests->providerFor($row);

        return $provider->isConfigured() ? $provider : $this->unconfiguredProvider;
    }

    /**
     * Fallback is used ONLY when explicitly flagged, enabled and fully configured.
     */
    public function fallbackProvider(): ?ConfiguredSerpProvider
    {
        $row = SerpProviderConfig::query()
            ->where('is_fallback', true)
            ->where('is_default', false)
            ->where('is_enabled', true)
            ->first();

        if ($row === null || ! $this->registry->has($row->adapter)) {
            return null;
        }

        $provider = $this->requests->providerFor($row);

        return $provider->isConfigured() ? $provider : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function configSummary(): array
    {
        return $this->config->summary();
    }
}
