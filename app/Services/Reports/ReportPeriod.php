<?php

namespace App\Services\Reports;

use App\Enums\ReportPeriodType;
use Carbon\CarbonImmutable;

final readonly class ReportPeriod
{
    public function __construct(
        public ReportPeriodType $type,
        public string $startDate,
        public string $endDate,
        public CarbonImmutable $startBoundaryUtc,
        public CarbonImmutable $endBoundaryUtc,
        public string $previousStartDate,
        public string $previousEndDate,
        public CarbonImmutable $previousStartBoundaryUtc,
        public CarbonImmutable $previousEndBoundaryUtc,
        public string $label,
        public string $title,
        public string $previousLabel,
        public string $timezone,
        public string $weekValue,
        public string $monthValue,
        public int $yearValue,
        public string $bucketMode,
    ) {}

    public function displayRange(): string
    {
        return $this->startDate.' s.d. '.$this->endDate;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'start_date' => $this->startDate,
            'end_date' => $this->endDate,
            'previous_start_date' => $this->previousStartDate,
            'previous_end_date' => $this->previousEndDate,
            'label' => $this->label,
            'title' => $this->title,
            'previous_label' => $this->previousLabel,
            'timezone' => $this->timezone,
            'week' => $this->weekValue,
            'month' => $this->monthValue,
            'year' => $this->yearValue,
            'bucket_mode' => $this->bucketMode,
        ];
    }
}
