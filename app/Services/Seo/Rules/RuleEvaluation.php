<?php

namespace App\Services\Seo\Rules;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;

readonly class RuleEvaluation
{
    /**
     * @param  array<string, mixed>|null  $details
     */
    public function __construct(
        public string $checkKey,
        public CheckCategory $category,
        public CheckStatus $status,
        public float $scoreAwarded,
        public float $scorePossible,
        public string $message,
        public ?string $recommendation = null,
        public ?array $details = null,
        public ?IssueSeverity $issueSeverity = null,
        public ?string $issueTitle = null,
    ) {}

    public function shouldCreateIssue(): bool
    {
        return in_array($this->status, [CheckStatus::Fail, CheckStatus::Warning], true);
    }
}
