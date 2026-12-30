<?php

namespace App\Services\Serp;

interface SerpProviderInterface
{
    public function key(): string;

    public function name(): string;

    public function isConfigured(): bool;

    /**
     * Fetch organic SERP results ONLY via an authorized external SERP API (never HTML scraping).
     *
     * @return array{
     *     ok: bool,
     *     provider: string,
     *     status: string,
     *     message: string,
     *     results: list<array{
     *         position: int,
     *         url: string,
     *         title: string,
     *         snippet: ?string,
     *         result_type: string
     *     }>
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
