<?php

namespace App\Services\Serp;

use App\Models\SerpProviderConfig;
use App\Models\User;
use App\Services\ActivityLogger;

/**
 * Real connection test: only a successful live request with a valid response yields "connected".
 */
class SerpConnectionTester
{
    public function __construct(
        private readonly SerpRequestService $requests,
        private readonly SerpCredentialManager $credentials,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * @return array{ok: bool, status: string, message: string, results_count: int}
     */
    public function test(SerpProviderConfig $config, ?User $actor = null, ?string $ip = null): array
    {
        if (! $this->credentials->isComplete($config)) {
            $result = ['ok' => false, 'status' => 'missing_credentials', 'message' => 'Kredensial belum lengkap. Isi credential terlebih dahulu.', 'results_count' => 0];
        } else {
            $res = $this->requests->search($config, 'seo audit checklist', 'ID', 'id', 'desktop', 10, null, true);
            $code = (string) ($res['error_code'] ?? '');

            $status = $res['ok'] ? 'connected' : match ($code) {
                'invalid_credentials' => 'invalid_credentials',
                'insufficient_quota' => 'insufficient_quota',
                'rate_limited' => 'rate_limited',
                'configuration_error', 'unsupported_context' => 'configuration_error',
                'quota_blocked' => $config->connection_status,
                'missing_credentials' => 'missing_credentials',
                default => 'provider_unavailable',
            };

            $result = [
                'ok' => $res['ok'],
                'status' => $status,
                'message' => $res['ok'] ? 'Koneksi terverifikasi ('.count($res['results']).' hasil organik valid diterima).' : $res['message'],
                'results_count' => count($res['results']),
            ];
        }

        $config->refresh();
        $config->forceFill([
            'connection_status' => $result['status'],
            'last_tested_at' => now(),
            'last_test_message' => mb_substr($result['message'], 0, 250),
        ])->save();

        $this->activityLogger->log(
            action: 'master_admin.serp_provider.tested',
            actor: $actor,
            metadata: ['identifier' => $config->identifier, 'status' => $result['status']],
            ipAddress: $ip,
            isPlatformEvent: true,
        );

        return $result;
    }
}
