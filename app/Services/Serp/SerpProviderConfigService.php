<?php

namespace App\Services\Serp;

use App\Models\SerpProviderConfig;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Configuration facade over the multi-provider table.
 * Legacy single-provider accessors (used by quota checks, summaries, older callers) resolve to the DEFAULT provider.
 */
class SerpProviderConfigService
{
    // Legacy storage keys, kept only for backwards compatibility / documentation of the import source.
    public const KEY_PROVIDER = 'serp_provider_driver';

    public const KEY_API_KEY_ENC = 'serp_provider_api_key_enc';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly SerpProviderRegistry $registry,
        private readonly SerpCredentialManager $credentials,
    ) {}

    /**
     * @return Collection<int, SerpProviderConfig>
     */
    public function all(): Collection
    {
        return SerpProviderConfig::query()->orderByDesc('is_default')->orderBy('name')->get();
    }

    public function defaultConfig(): ?SerpProviderConfig
    {
        return SerpProviderConfig::query()->where('is_default', true)->first();
    }

    public function provider(): string
    {
        return $this->defaultConfig()?->adapter ?? 'none';
    }

    public function isEnabled(): bool
    {
        $row = $this->defaultConfig();

        return $row !== null && $row->is_enabled && $this->credentials->isComplete($row);
    }

    public function apiKey(): string
    {
        return $this->defaultConfig()?->credential('api_key') ?? '';
    }

    public function monthlyLimit(): int
    {
        return (int) ($this->defaultConfig()?->monthly_limit ?? 0);
    }

    public function defaultResultsLimit(): int
    {
        return max(10, min(30, (int) ($this->defaultConfig()?->results_limit ?? 20)));
    }

    public function costPerRequestUsd(): float
    {
        return (float) ($this->defaultConfig()?->cost_per_request_usd ?? 0.0);
    }

    public function monthlyUsed(): int
    {
        return $this->defaultConfig()?->monthUsed() ?? 0;
    }

    public function hasRemainingQuota(): bool
    {
        return $this->defaultConfig()?->hasQuota() ?? true;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $row = $this->defaultConfig();
        $enabled = $this->isEnabled();
        $hasKey = $row !== null && $this->credentials->isComplete($row);
        $used = $row?->monthUsed() ?? 0;
        $limit = (int) ($row?->monthly_limit ?? 0);
        $cost = (float) ($row?->cost_per_request_usd ?? 0.0);

        return [
            'provider' => $row?->adapter ?? 'none',
            'provider_label' => $row?->name ?? 'Belum Dikonfigurasi',
            'enabled' => $enabled,
            'has_api_key' => $hasKey,
            'monthly_limit' => $limit,
            'monthly_used' => $used,
            'monthly_remaining' => $limit > 0 ? max(0, $limit - $used) : null,
            'results_limit' => $this->defaultResultsLimit(),
            'cost_per_request_usd' => $cost,
            'estimated_monthly_cost_usd' => round($used * $cost, 4),
            'connection_status' => $row?->connection_status ?? 'not_configured',
            'status_label' => $enabled ? 'Aktif & Siap' : ($hasKey ? 'Nonaktif' : 'Belum Dikonfigurasi'),
            'status_badge' => $enabled ? 'pass' : ($hasKey ? 'warning' : 'neutral'),
        ];
    }

    /**
     * Legacy single-form entry point: upsert provider row by adapter key and make it default.
     */
    public function saveConfig(
        string $provider,
        bool $enabled,
        ?string $apiKey,
        int $monthlyLimit,
        int $resultsLimit,
        float $costPerRequestUsd,
        User $actor,
        ?string $ipAddress = null,
    ): void {
        if ($provider === 'none' || ! $this->registry->has($provider)) {
            $this->defaultConfig()?->forceFill(['is_enabled' => false])->save();

            return;
        }

        DB::transaction(function () use ($provider, $enabled, $apiKey, $monthlyLimit, $resultsLimit, $costPerRequestUsd, $actor, $ipAddress): void {
            $row = SerpProviderConfig::query()->firstOrNew(['identifier' => $provider]);
            $row->fill([
                'adapter' => $provider,
                'name' => $row->name ?: $this->registry->get($provider)->label(),
                'monthly_limit' => max(0, $monthlyLimit),
                'results_limit' => max(10, min(30, $resultsLimit)),
                'cost_per_request_usd' => max(0, $costPerRequestUsd),
            ]);
            $row->save();

            if ($apiKey !== null && trim($apiKey) !== '') {
                $this->credentials->store($row, ['api_key' => $apiKey], $actor, $ipAddress);
            }

            $this->setDefault($row);
            $row->forceFill(['is_enabled' => $enabled && $this->credentials->isComplete($row)])->save();

            $this->activityLogger->log(
                action: 'master_admin.serp_provider_updated',
                actor: $actor,
                metadata: ['provider' => $provider, 'enabled' => $row->is_enabled, 'monthly_limit' => $monthlyLimit],
                ipAddress: $ipAddress,
                isPlatformEvent: true,
            );
        });
    }

    public function setDefault(SerpProviderConfig $row): void
    {
        SerpProviderConfig::query()->where('id', '!=', $row->id)->update(['is_default' => false]);
        $row->forceFill(['is_default' => true, 'is_fallback' => false])->save();
    }
}
