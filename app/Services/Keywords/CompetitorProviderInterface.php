<?php

namespace App\Services\Keywords;

interface CompetitorProviderInterface
{
    public function name(): string;

    public function isConfigured(): bool;

    /**
     * Fetch first-page competitor data ONLY from an authorized external provider.
     * Must never scrape Google Search or fabricate domains/positions.
     *
     * @return array{
     *     available: bool,
     *     provider: string,
     *     message: string,
     *     items: list<array{
     *         domain: string,
     *         url: ?string,
     *         position: ?float,
     *         location: ?string,
     *         device: ?string,
     *         checked_at: ?string
     *     }>
     * }
     */
    public function fetchCompetitors(string $keyword, string $location = 'ID', string $device = 'desktop'): array;
}
