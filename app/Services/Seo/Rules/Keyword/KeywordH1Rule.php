<?php

namespace App\Services\Seo\Rules\Keyword;

use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;

class KeywordH1Rule extends AbstractKeywordRule
{
    public function key(): string
    {
        return 'KEYWORD_H1';
    }

    public function weight(): float
    {
        return 4.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        $keyword = $context->focusKeyword();
        if ($keyword === null) {
            return $this->notApplicableEvaluation();
        }

        $h1Combined = implode(' ', $context->document->h1);
        if ($this->containsPhrase($h1Combined, $keyword)) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Pass,
                scoreAwarded: $this->weight(),
                scorePossible: $this->weight(),
                message: 'Focus keyword ditemukan pada heading H1.',
                details: ['keyword' => $keyword, 'matched' => true],
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Warning,
            scoreAwarded: 0.0,
            scorePossible: $this->weight(),
            message: 'Focus keyword belum ditemukan pada heading H1.',
            recommendation: 'Sertakan topik/focus keyword pada H1 secara natural tanpa keyword stuffing.',
            details: ['keyword' => $keyword, 'matched' => false],
            issueSeverity: IssueSeverity::Medium,
            issueTitle: 'Focus keyword belum muncul di heading H1',
        );
    }
}
