<?php

namespace App\Services\Seo\Rules\Keyword;

use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;

class KeywordDescriptionRule extends AbstractKeywordRule
{
    public function key(): string
    {
        return 'KEYWORD_DESC';
    }

    public function weight(): float
    {
        return 2.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        $keyword = $context->focusKeyword();
        if ($keyword === null) {
            return $this->notApplicableEvaluation();
        }

        $description = $context->document->primaryMetaDescription() ?? '';
        if ($this->containsPhrase($description, $keyword)) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Pass,
                scoreAwarded: $this->weight(),
                scorePossible: $this->weight(),
                message: 'Focus keyword ditemukan pada meta description.',
                details: ['keyword' => $keyword, 'matched' => true],
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Warning,
            scoreAwarded: 0.0,
            scorePossible: $this->weight(),
            message: 'Focus keyword belum ditemukan pada meta description.',
            recommendation: 'Bila natural, sertakan focus keyword pada meta description agar relevan dengan pencarian.',
            details: ['keyword' => $keyword, 'matched' => false],
            issueSeverity: IssueSeverity::Low,
            issueTitle: 'Focus keyword belum muncul di meta description',
        );
    }
}
