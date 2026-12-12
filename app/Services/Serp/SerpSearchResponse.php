<?php

namespace App\Services\Serp;

use App\Enums\SerpDevice;

final readonly class SerpSearchResponse
{
    /**
     * @param  list<SerpOrganicResult>  $organicResults
     */
    public function __construct(
        public string $provider,
        public ?string $providerRequestId,
        public string $countryCode,
        public string $locationName,
        public ?int $locationCode,
        public string $languageCode,
        public SerpDevice $device,
        public int $depth,
        public array $organicResults,
        public ?float $costUsd = null,
        public int $totalOrganicReturned = 0,
    ) {}
}
