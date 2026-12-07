<?php

namespace App\Services\Seo\Rules;

use App\Enums\CheckCategory;

interface SeoRuleInterface
{
    public function key(): string;

    public function category(): CheckCategory;

    public function weight(): float;

    public function evaluate(RuleContext $context): RuleEvaluation;
}
