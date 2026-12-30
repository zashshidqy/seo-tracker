<?php

namespace App\Services\Serp;

class SerpProviderManager
{
    public function __construct(
        private readonly SerpProviderConfigService $config,
        private readonly SerperSerpProvider $serperProvider,
        private readonly UnconfiguredSerpProvider $unconfiguredProvider,
    ) {}

    public function activeProvider(): SerpProviderInterface
    {
        if (! $this->config->isEnabled()) {
            return $this->unconfiguredProvider;
        }

        return match ($this->config->provider()) {
            'serper' => $this->serperProvider,
            default => $this->unconfiguredProvider,
        };
    }

    public function configSummary(): array
    {
        return $this->config->summary();
    }
}
