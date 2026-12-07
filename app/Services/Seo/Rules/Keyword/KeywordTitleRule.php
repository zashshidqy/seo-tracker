<?php

namespace App\Services\Seo\Rules\Keyword;

use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;

class KeywordTitleRule extends AbstractKeywordRule
{
    public function key(): string
    {
        return 'KEYWORD_TITLE';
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

        $title = $context->document->primaryTitle() ?? '';
        if ($this->containsPhrase($title, $keyword)) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Pass,
                scoreAwarded: $this->weight(),
                scorePossible: $this->weight(),
                message: 'Focus keyword ditemukan secara natural pada tag <title>.',
                details: ['keyword' => $keyword, 'matched' => true],
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Warning,
            scoreAwarded: 0.0,
            scorePossible: $this->weight(),
            message: 'Focus keyword belum ditemukan pada tag <title>.',
            recommendation: 'Pertimbangkan menyertakan focus keyword pada <title> bila relevan dan tetap natural.',
            details: ['keyword' => $keyword, 'matched' => false],
            issueSeverity: IssueSeverity::Medium,
            issueTitle: 'Focus keyword belum muncul di tag title',
        );
    }
}
