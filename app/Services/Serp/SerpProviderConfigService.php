<?php

namespace App\Services\Serp;

use App\Models\ApplicationSetting;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class SerpProviderConfigService
{
    public const KEY_PROVIDER = 'serp_provider_driver';

    public const KEY_ENABLED = 'serp_provider_enabled';

    public const KEY_API_KEY_ENC = 'serp_provider_api_key_enc';

    public const KEY_MONTHLY_LIMIT = 'serp_provider_monthly_limit';

    public const KEY_MONTHLY_USED = 'serp_provider_monthly_used';

    public const KEY_USAGE_MONTH = 'serp_provider_usage_month';

    public const KEY_RESULTS_LIMIT = 'serp_provider_results_limit';

    public const KEY_COST_PER_REQ = 'serp_provider_cost_per_request_usd';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function provider(): string
    {
        return strtolower(trim((string) $this->read(self::KEY_PROVIDER, 'none'))) ?: 'none';
    }

    public function isEnabled(): bool
    {
        return filter_var($this->read(self::KEY_ENABLED, false), FILTER_VALIDATE_BOOLEAN)
            && $this->provider() !== 'none'
            && $this->apiKey() !== '';
    }

    public function apiKey(): string
    {
        $enc = (string) $this->read(self::KEY_API_KEY_ENC, '');
        if ($enc === '') {
            return '';
        }

        try {
            return trim((string) Crypt::decryptString($enc));
        } catch (Throwable) {
            return '';
        }
    }

    public function monthlyLimit(): int
    {
        return max(0, (int) $this->read(self::KEY_MONTHLY_LIMIT, 500));
    }

    public function defaultResultsLimit(): int
    {
        $val = (int) $this->read(self::KEY_RESULTS_LIMIT, 20);

        return max(10, min(30, $val));
    }

    public function costPerRequestUsd(): float
    {
        return max(0.0, (float) $this->read(self::KEY_COST_PER_REQ, 0.001));
    }

    public function monthlyUsed(): int
    {
        $currentMonth = now()->format('Y-m');
        $storedMonth = (string) $this->read(self::KEY_USAGE_MONTH, '');
        if ($storedMonth !== $currentMonth) {
            return 0;
        }

        return max(0, (int) $this->read(self::KEY_MONTHLY_USED, 0));
    }

    public function hasRemainingQuota(): bool
    {
        $limit = $this->monthlyLimit();
        if ($limit <= 0) {
            return true;
        }

        return $this->monthlyUsed() < $limit;
    }

    public function recordUsage(int $count = 1): void
    {
        $currentMonth = now()->format('Y-m');
        $used = $this->monthlyUsed() + max(1, $count);
        $this->write(self::KEY_USAGE_MONTH, $currentMonth, null);
        $this->write(self::KEY_MONTHLY_USED, (string) $used, null);
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $provider = $this->provider();
        $hasKey = $this->apiKey() !== '';
        $enabled = $this->isEnabled();
        $used = $this->monthlyUsed();
        $limit = $this->monthlyLimit();
        $costPerReq = $this->costPerRequestUsd();

        return [
            'provider' => $provider,
            'provider_label' => match ($provider) {
                'serper' => 'Serper.dev (Google Search API)',
                default => 'Belum Dikonfigurasi (None)',
            },
            'enabled' => $enabled,
            'has_api_key' => $hasKey,
            'monthly_limit' => $limit,
            'monthly_used' => $used,
            'monthly_remaining' => $limit > 0 ? max(0, $limit - $used) : null,
            'results_limit' => $this->defaultResultsLimit(),
            'cost_per_request_usd' => $costPerReq,
            'estimated_monthly_cost_usd' => round($used * $costPerReq, 4),
            'status_label' => $enabled ? 'Aktif & Siap' : ($hasKey ? 'Nonaktif' : 'Belum Dikonfigurasi'),
            'status_badge' => $enabled ? 'pass' : ($hasKey ? 'warning' : 'neutral'),
        ];
    }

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
        $this->write(self::KEY_PROVIDER, $provider, $actor);
        $this->write(self::KEY_ENABLED, $enabled ? '1' : '0', $actor);
        $this->write(self::KEY_MONTHLY_LIMIT, (string) max(0, $monthlyLimit), $actor);
        $this->write(self::KEY_RESULTS_LIMIT, (string) max(10, min(30, $resultsLimit)), $actor);
        $this->write(self::KEY_COST_PER_REQ, (string) max(0, $costPerRequestUsd), $actor);

        if ($apiKey !== null && trim($apiKey) !== '') {
            $this->write(self::KEY_API_KEY_ENC, Crypt::encryptString(trim($apiKey)), $actor);
        }

        $this->activityLogger->log(
            action: 'master_admin.serp_provider_updated',
            actor: $actor,
            metadata: [
                'provider' => $provider,
                'enabled' => $enabled,
                'monthly_limit' => $monthlyLimit,
                'results_limit' => $resultsLimit,
                'api_key_updated' => $apiKey !== null && trim($apiKey) !== '',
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

    private function write(string $key, ?string $value, ?User $actor): void
    {
        ApplicationSetting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'type' => 'string', 'updated_by' => $actor?->id]
        );
    }
}
