<?php

namespace App\Services\Ai;

use RuntimeException;

class AiQuotaExhaustedException extends RuntimeException
{
    public function __construct(
        public readonly int $dailyLimit,
        public readonly int $usedCredits,
        public readonly string $resetAtFormatted,
    ) {
        parent::__construct("Kuota kredit AI harian Anda telah habis ({$usedCredits}/{$dailyLimit}). Reset pada {$resetAtFormatted}.");
    }
}
