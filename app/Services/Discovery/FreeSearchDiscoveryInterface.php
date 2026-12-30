<?php

namespace App\Services\Discovery;

/**
 * Contract for FREE, lawful competitor discovery providers.
 * Never uses paid SERP APIs, never scrapes Google Search HTML, never bypasses CAPTCHAs.
 * Results are strictly labeled as Free Search Discovery — NEVER as Google organic rankings.
 */
interface FreeSearchDiscoveryInterface
{
    public function key(): string;

    public function label(): string;

    public function isAvailable(): bool;

    /**
     * Discover public competitor URLs/domains for a given keyword or topic.
     *
     * @return array{
     *     ok: bool,
     *     source: string,
     *     message: string,
     *     results: list<array{url: string, title: string, snippet: ?string}>
     * }
     */
    public function discover(string $query, string $language = 'id', int $limit = 10): array;
}
