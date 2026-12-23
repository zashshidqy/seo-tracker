<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GeminiClient
{
    public const MAX_TRANSIENT_ATTEMPTS = 2;

    public function __construct(private readonly AiConfigurationService $configService) {}

    /**
     * Send a bounded generateContent request to Google Gemini REST API using x-goog-api-key header.
     * Retries ONLY transient 5xx/network errors (never retries 400/401/403/404/429).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws AiProviderException
     */
    public function generateContent(array $payload, ?string $modelOverride = null, int $baseBackoffMs = 200): array
    {
        $apiKey = $this->configService->apiKey();
        if ($apiKey === '') {
            throw new AiProviderException(
                'MISSING_API_KEY',
                'GEMINI_API_KEY belum dikonfigurasi pada server.',
                null,
                false
            );
        }

        $settings = $this->configService->settings();
        $model = trim((string) ($modelOverride ?: $settings['model']));
        if ($model === '' || preg_match('/^[a-zA-Z0-9._\-]+$/', $model) !== 1) {
            throw new AiProviderException(
                'INVALID_MODEL',
                'Nama model Gemini pada konfigurasi tidak valid.',
                400,
                false
            );
        }

        $baseUrl = rtrim((string) config('ai.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $endpoint = "{$baseUrl}/models/{$model}:generateContent";
        $timeout = (int) $settings['timeout_seconds'];

        // Disable hidden thinking tokens on Gemini 2.5 Flash models for structured JSON outputs
        // so the token budget is never exhausted before visible JSON output is emitted.
        if (
            str_starts_with(strtolower($model), 'gemini-2.5-flash')
            && isset($payload['generationConfig'])
            && is_array($payload['generationConfig'])
            && ! isset($payload['generationConfig']['thinkingConfig'])
        ) {
            $payload['generationConfig']['thinkingConfig'] = ['thinkingBudget' => 0];
        }

        $lastException = null;

        for ($attempt = 1; $attempt <= self::MAX_TRANSIENT_ATTEMPTS; $attempt++) {
            try {
                $response = Http::withHeaders([
                    'x-goog-api-key' => $apiKey,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])
                    ->timeout($timeout)
                    ->connectTimeout(min(10, $timeout))
                    ->post($endpoint, $payload);
            } catch (ConnectionException) {
                $lastException = new AiProviderException(
                    'TIMEOUT',
                    'Permintaan ke Google Gemini API melebihi batas waktu atau koneksi gagal.',
                    504,
                    true
                );

                if ($attempt < self::MAX_TRANSIENT_ATTEMPTS && $baseBackoffMs > 0) {
                    usleep($baseBackoffMs * $attempt * 1000);
                }

                continue;
            }

            if ($response->successful()) {
                $decoded = $response->json();
                if (! is_array($decoded)) {
                    throw new AiProviderException(
                        'MALFORMED_JSON',
                        'Respons dari Google Gemini API tidak dapat diuraikan sebagai JSON.',
                        $response->status(),
                        false
                    );
                }

                return $decoded;
            }

            $status = $response->status();
            $providerMessage = strtolower((string) data_get($response->json(), 'error.message', ''));
            $providerStatus = strtoupper((string) data_get($response->json(), 'error.status', ''));

            if ($status === 429 || $providerStatus === 'RESOURCE_EXHAUSTED') {
                $isTokenQuota = str_contains($providerMessage, 'token') && str_contains($providerMessage, 'quota');

                throw new AiProviderException(
                    $isTokenQuota ? 'TOKEN_QUOTA_EXCEEDED' : 'RATE_LIMITED',
                    'Batas rate limit / kuota Google Gemini API tercapai (HTTP 429). Periksa batas RPM/TPM/RPD di Google AI Studio lalu coba beberapa saat lagi.',
                    429,
                    false
                );
            }

            if ($status === 401 || str_contains($providerMessage, 'api key not valid') || str_contains($providerMessage, 'invalid api key')) {
                throw new AiProviderException(
                    'INVALID_API_KEY',
                    'GEMINI_API_KEY ditolak oleh Google Gemini API. Periksa kunci API pada konfigurasi server.',
                    $status,
                    false
                );
            }

            if ($status === 403) {
                throw new AiProviderException(
                    'FORBIDDEN',
                    'Akses ke Google Gemini API ditolak (HTTP 403). Periksa izin project dan region pada Google AI Studio.',
                    403,
                    false
                );
            }

            if ($status === 404 || str_contains($providerMessage, 'not found') || str_contains($providerMessage, 'not supported')) {
                throw new AiProviderException(
                    'INVALID_MODEL',
                    "Model Gemini '{$model}' tidak tersedia atau sudah tidak mendukung generateContent. Perbarui model pada panel AI Admin (misalnya gemini-3.5-flash-lite).",
                    $status,
                    false
                );
            }

            if ($status >= 400 && $status < 500) {
                throw new AiProviderException(
                    'BAD_REQUEST',
                    "Permintaan ke Google Gemini API ditolak (HTTP {$status}).",
                    $status,
                    false
                );
            }

            // Transient 5xx -> retry up to MAX_TRANSIENT_ATTEMPTS.
            $lastException = new AiProviderException(
                'PROVIDER_ERROR',
                "Google Gemini API mengalami gangguan sementara (HTTP {$status}).",
                $status,
                true
            );

            if ($attempt < self::MAX_TRANSIENT_ATTEMPTS && $baseBackoffMs > 0) {
                usleep($baseBackoffMs * $attempt * 1000);
            }
        }

        throw $lastException ?? new AiProviderException('PROVIDER_ERROR', 'Google Gemini API tidak merespons.', 503, false);
    }
}
