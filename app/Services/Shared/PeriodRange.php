<?php

namespace App\Services\Shared;

use App\Enums\PeriodPreset;
use Carbon\CarbonImmutable;

final readonly class PeriodRange
{
    public function __construct(
        public PeriodPreset $preset,
        public string $startDate,
        public string $endDate,
        public string $previousStartDate,
        public string $previousEndDate,
        public string $timezone,
        public string $maxDate,
        public ?string $minDate,
        public bool $isExplicit,
        public bool $isValid,
        public ?string $error = null,
    ) {}

    public function startOfDay(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->startDate, $this->timezone)->startOfDay();
    }

    public function endOfDay(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->endDate, $this->timezone)->endOfDay();
    }

    public function displayRange(): string
    {
        $start = CarbonImmutable::parse($this->startDate, $this->timezone)->format('d M Y');
        $end = CarbonImmutable::parse($this->endDate, $this->timezone)->format('d M Y');

        return "{$start} – {$end}";
    }

    public function previousDisplayRange(): string
    {
        $start = CarbonImmutable::parse($this->previousStartDate, $this->timezone)->format('d M Y');
        $end = CarbonImmutable::parse($this->previousEndDate, $this->timezone)->format('d M Y');

        return "{$start} – {$end}";
    }
}
