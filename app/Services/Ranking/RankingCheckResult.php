<?php

namespace App\Services\Ranking;

use App\Enums\SerpCheckStatus;

final readonly class RankingCheckResult
{
    /**
     * @param  list<array{position: int, url: string, title: ?string}>  $matchedUrls
     * @param  list<array<string, mixed>>  $rawItems  Optional raw SERP entries evaluated through SerpUrlMatcher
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
        public array $rawItems = [],
        public ?int $checkedLimit = null,
    ) {}
}
