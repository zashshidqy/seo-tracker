<?php

namespace App\Services\Serp;

final readonly class SerpOrganicResult
{
    public function __construct(
        public int $position,
        public string $url,
        public string $title = '',
        public ?string $domain = null,
    ) {}
}
