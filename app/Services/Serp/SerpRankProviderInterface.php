<?php

namespace App\Services\Serp;

interface SerpRankProviderInterface
{
    public function name(): string;

    public function displayName(): string;

    public function isConfigured(): bool;

    /**
     * Whether this provider officially supports country-level Indonesia search without city fallback.
     */
    public function supportsIndonesiaNationwide(): bool;

    /**
     * Official provider location code for Indonesia (Nationwide), if applicable.
     */
    public function indonesiaLocationCode(): ?int;

    /**
     * Estimated unit cost in USD for a single search request at the given organic depth.
     */
    public function estimatedCostPerRequestUsd(int $depth = 30): float;

    /**
     * Execute a live organic SERP search for the exact device, country, language, and depth.
     *
     * @throws SerpProviderException
     */
    public function fetchOrganicResults(SerpSearchRequest $request): SerpSearchResponse;
}
