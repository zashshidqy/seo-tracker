<?php

namespace App\Services\Serp;

use App\Enums\SerpDevice;

final readonly class SerpSearchRequest
{
    public function __construct(
        public string $keyword,
        public SerpDevice $device,
        public string $countryCode = 'ID',
        public string $locationName = 'Indonesia (Nationwide)',
        public ?int $locationCode = 2360,
        public string $languageCode = 'id',
        public int $depth = 30,
    ) {}
}
