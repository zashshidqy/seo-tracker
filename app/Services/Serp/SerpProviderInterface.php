<?php

namespace App\Services\Serp;

interface SerpProviderInterface
{
    /** Identifier of the configured provider instance (stored on every snapshot). */
    public function identifier(): string;

    public function key(): string;

    public function name(): string;

    public function isConfigured(): bool;

    /**
     * Fetch NORMALIZED organic SERP results via an authorized SERP API (never HTML scraping).
     *
     * @return array{
     *     ok: bool,
     *     provider: string,
     *     status: string,
     *     error_code?: ?string,
     *     message: string,
     *     results: list<array{position: int, url: string, title: string, snippet: ?string, result_type: string, domain?: string}>
     * }
     */
    public function search(
        string $keyword,
        string $country = 'ID',
        string $language = 'id',
        string $device = 'desktop',
        int $limit = 20,
        ?string $location = null,
    ): array;
}
