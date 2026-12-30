<?php

namespace App\Services\Serp;

use InvalidArgumentException;

/**
 * Whitelist of approved adapters. Adding a provider = write an adapter + register it here.
 * Users can never supply arbitrary endpoints (SSRF-safe by construction).
 */
class SerpProviderRegistry
{
    /** @var list<class-string<SerpAdapterInterface>> */
    private const ADAPTERS = [
        SerperSerpProvider::class,
        SerpApiSerpProvider::class,
    ];

    /** @var array<string, SerpAdapterInterface>|null */
    private ?array $resolved = null;

    /**
     * @return array<string, SerpAdapterInterface>
     */
    public function all(): array
    {
        if ($this->resolved === null) {
            $this->resolved = [];
            foreach (self::ADAPTERS as $class) {
                $adapter = app($class);
                $this->resolved[$adapter->key()] = $adapter;
            }
        }

        return $this->resolved;
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    public function get(string $key): SerpAdapterInterface
    {
        return $this->all()[$key] ?? throw new InvalidArgumentException("SERP adapter '{$key}' tidak terdaftar.");
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->all());
    }
}
