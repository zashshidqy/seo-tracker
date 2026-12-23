<?php

namespace App\Services\Ranking;

use App\Enums\SerpCheckStatus;

final readonly class RankingCheckResult
{
    /**
     * @param  list<array{position: int, url: string, title: ?string}>  $matchedUrls
     */
    public function __construct(
        public SerpCheckStatus $status,
        public string $provider,
        public ?int $organicRank = null,
        public ?string $foundUrl = null,
        public ?string $foundTitle = null,
        public array $matchedUrls = [],
        public int $totalOrganicResultsChecked = 0,
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
    ) {}
}
