<?php

namespace App\Services\Serp;

use App\Models\SerpProviderConfig;
use App\Models\User;
use App\Services\ActivityLogger;
use InvalidArgumentException;

/**
 * Encrypted credential handling. Secrets are never returned, logged, or sent to the frontend.
 */
class SerpCredentialManager
{
    public function __construct(
        private readonly SerpProviderRegistry $registry,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Store/rotate credentials. Blank input keeps the existing value (so forms never need to echo secrets).
     *
     * @param  array<string, mixed>  $input
     */
    public function store(SerpProviderConfig $config, array $input, ?User $actor = null, ?string $ip = null): void
    {
        $adapter = $this->registry->get($config->adapter);
        $current = is_array($config->credentials) ? $config->credentials : [];
        $rotated = [];

        foreach ($adapter->credentialFields() as $field) {
            $value = trim((string) ($input[$field['name']] ?? ''));
            if ($value !== '') {
                if (mb_strlen($value) > 500) {
                    throw new InvalidArgumentException('Credential terlalu panjang.');
                }
                $current[$field['name']] = $value;
                $rotated[] = $field['name'];
            }
        }

        $config->credentials = $current;
        $config->connection_status = $this->isComplete($config) ? 'not_tested' : 'missing_credentials';
        $config->save();

        if ($rotated !== []) {
            $this->audit('credentials_rotated', $config, $actor, $ip, ['fields' => $rotated]);
        }
    }

    public function clear(SerpProviderConfig $config, ?User $actor = null, ?string $ip = null): void
    {
        $config->credentials = null;
        $config->is_enabled = false;
        $config->connection_status = 'missing_credentials';
        $config->save();

        $this->audit('credentials_removed', $config, $actor, $ip);
    }

    public function isComplete(SerpProviderConfig $config): bool
    {
        foreach ($this->registry->get($config->adapter)->credentialFields() as $field) {
            if ($config->credential($field['name']) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function audit(string $event, SerpProviderConfig $config, ?User $actor, ?string $ip, array $meta = []): void
    {
        $this->activityLogger->log(
            action: 'master_admin.serp_provider.'.$event,
            actor: $actor,
            metadata: ['identifier' => $config->identifier, 'adapter' => $config->adapter, ...$meta],
            ipAddress: $ip,
            isPlatformEvent: true,
        );
    }
}
