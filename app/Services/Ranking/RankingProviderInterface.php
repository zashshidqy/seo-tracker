<?php

namespace App\Services\Ranking;

use App\Enums\SerpDevice;
use App\Models\ManagedKeyword;

interface RankingProviderInterface
{
    public function providerKey(): string;

    public function providerLabel(): string;

    public function isConfigured(): bool;

    public function costNotice(): string;

    public function checkKeyword(ManagedKeyword $keyword, SerpDevice $device): RankingCheckResult;
}
