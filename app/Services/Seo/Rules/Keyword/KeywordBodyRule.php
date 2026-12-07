<?php

namespace App\Services\Seo\Rules\Keyword;

use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;

class KeywordBodyRule extends AbstractKeywordRule
{
    public function key(): string
    {
        return 'KEYWORD_BODY';
    }

    public function weight(): float
    {
        return 3.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        $keyword = $context->focusKeyword();
        if ($keyword === null) {
            return $this->notApplicableEvaluation();
        }

        if ($this->containsPhrase($context->document->mainContentText, $keyword)) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Pass,
                scoreAwarded: $this->weight(),
                scorePossible: $this->weight(),
                message: 'Focus keyword ditemukan di dalam konten utama artikel.',
                details: ['keyword' => $keyword, 'matched' => true],
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Fail,
            scoreAwarded: 0.0,
            scorePossible: $this->weight(),
            message: 'Focus keyword tidak ditemukan pada konten utama artikel.',
            recommendation: 'Pastikan topik/focus keyword dibahas secara natural dan jelas pada isi utama artikel.',
            details: ['keyword' => $keyword, 'matched' => false],
            issueSeverity: IssueSeverity::Medium,
            issueTitle: 'Focus keyword tidak ditemukan di konten utama',
        );
    }
}
