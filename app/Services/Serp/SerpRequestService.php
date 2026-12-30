<?php

namespace App\Services\Serp;

use App\Models\SerpProviderConfig;
use Illuminate\Support\Facades\DB;

/**
 * Single choke point for outbound SERP requests: quota control, usage accounting,
 * honest connection status. Nothing calls an adapter directly.
 */
class SerpRequestService
{
    public function __construct(private readonly SerpProviderRegistry $registry) {}

    public function providerFor(SerpProviderConfig $config, bool $ignoreEnabled = false): ConfiguredSerpProvider
    {
        return new ConfiguredSerpProvider($config, $this->registry->get($config->adapter), $ignoreEnabled);
    }

    /**
     * @return array{ok: bool, provider: string, status: string, error_code: ?string, message: string, results: list<array<string, mixed>>}
     */
    public function search(
        SerpProviderConfig $config,
        string $keyword,
        string $country,
        string $language,
        string $device,
        int $limit,
        ?string $location = null,
        bool $ignoreEnabled = false,
    ): array {
        $config->refresh();

        if (! $config->hasQuota()) {
            return [
                'ok' => false,
                'provider' => $config->identifier,
                'status' => 'failed',
                'error_code' => 'quota_blocked',
                'message' => 'Batas penggunaan (harian/bulanan) provider '.$config->name.' tercapai. Request baru dihentikan.',
                'results' => [],
            ];
        }

        $res = $this->providerFor($config, $ignoreEnabled)->search($keyword, $country, $language, $device, $limit, $location);

        if ($res['ok']) {
            $this->recordSuccess($config);
        } elseif (! in_array($res['error_code'] ?? null, ['missing_credentials', 'unsupported_context'], true)) {
            $this->recordFailure($config, (string) $res['error_code']);
        }

        /** @var array{ok: bool, provider: string, status: string, error_code: ?string, message: string, results: list<array<string, mixed>>} $res */
        return $res;
    }

    private function recordSuccess(SerpProviderConfig $config): void
    {
        DB::transaction(function () use ($config): void {
            $row = SerpProviderConfig::query()->lockForUpdate()->find($config->id);
            if ($row === null) {
                return;
            }
            $row->used_month = $row->monthUsed() + 1;
            $row->usage_month = now()->format('Y-m');
            $row->used_today = $row->todayUsed() + 1;
            $row->usage_date = now()->toDateString();
            $row->connection_status = 'connected';
            $row->save();
        });
    }

    private function recordFailure(SerpProviderConfig $config, string $errorCode): void
    {
        $status = match ($errorCode) {
            'invalid_credentials' => 'invalid_credentials',
            'insufficient_quota' => 'insufficient_quota',
            'rate_limited' => 'rate_limited',
            'configuration_error' => 'configuration_error',
            default => 'provider_unavailable',
        };

        $config->increment('failed_count');
        $config->forceFill(['connection_status' => $status])->save();
    }
}
