<?php

namespace App\Services\Serp;

use App\Models\SerpProviderConfig;

/**
 * Contract every SERP provider adapter implements. An adapter knows ONLY its provider's
 * API protocol; it converts the raw response into the normalized internal schema.
 */
interface SerpAdapterInterface
{
    /** Registry key, e.g. "serper". */
    public function key(): string;

    public function label(): string;

    /**
     * @return list<array{name: string, label: string, secret: bool}>
     */
    public function credentialFields(): array;

    /** Whether the provider honours a mobile/desktop device parameter. */
    public function supportsDevice(): bool;

    /**
     * @return array{
     *     ok: bool,
     *     error_code: ?string,
     *     message: string,
     *     results: list<array{position: int, url: string, domain: string, title: string, snippet: ?string, result_type: string}>
     * }
     *   error_code: invalid_credentials|insufficient_quota|rate_limited|provider_unavailable|configuration_error|unsupported_context
     */
    public function search(
        SerpProviderConfig $config,
        string $keyword,
        string $country,
        string $language,
        string $device,
        int $limit,
        ?string $location,
    ): array;
}
