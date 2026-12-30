<?php

namespace App\Services\Serp;

use App\Models\SerpProviderConfig;

/**
 * Runtime provider = one configured row + its approved adapter.
 * Business logic only ever sees SerpProviderInterface / normalized results.
 */
class ConfiguredSerpProvider implements SerpProviderInterface
{
    public function __construct(
        private readonly SerpProviderConfig $config,
        private readonly SerpAdapterInterface $adapter,
        private readonly bool $ignoreEnabled = false,
    ) {}

    public function configRow(): SerpProviderConfig
    {
        return $this->config;
    }

    public function identifier(): string
    {
        return $this->config->identifier;
    }

    public function key(): string
    {
        return $this->adapter->key();
    }

    public function name(): string
    {
        return $this->config->name;
    }

    public function isConfigured(): bool
    {
        if (! $this->config->is_enabled && ! $this->ignoreEnabled) {
            return false;
        }

        foreach ($this->adapter->credentialFields() as $field) {
            if ($this->config->credential($field['name']) === '') {
                return false;
            }
        }

        return true;
    }

    public function search(
        string $keyword,
        string $country = 'ID',
        string $language = 'id',
        string $device = 'desktop',
        int $limit = 20,
        ?string $location = null,
    ): array {
        if (! $this->isConfigured()) {
            return $this->fail('missing_credentials', 'unconfigured', 'Provider SERP nonaktif atau kredensial belum lengkap.');
        }

        if (! $this->adapter->supportsDevice() && strtolower($device) !== 'desktop') {
            return $this->fail('unsupported_context', 'failed', "{$this->adapter->label()} tidak mendukung perangkat {$device}. Gunakan provider lain untuk konteks ini.");
        }

        $res = $this->adapter->search($this->config, $keyword, $country, $language, strtolower($device), $limit, $location);

        return [
            'ok' => $res['ok'],
            'provider' => $this->identifier(),
            'status' => $res['ok'] ? 'completed' : 'failed',
            'error_code' => $res['error_code'],
            'message' => $res['message'],
            'results' => array_map(static fn (array $r): array => $r, $res['results']),
        ];
    }

    /**
     * @return array{ok: bool, provider: string, status: string, error_code: ?string, message: string, results: list<mixed>}
     */
    private function fail(string $code, string $status, string $message): array
    {
        return ['ok' => false, 'provider' => $this->identifier(), 'status' => $status, 'error_code' => $code, 'message' => $message, 'results' => []];
    }
}
