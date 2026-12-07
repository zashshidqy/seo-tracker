<?php

namespace App\Services\Seo\Rules\Metadata;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

class MetaTitleRule implements SeoRuleInterface
{
    public function key(): string
    {
        return 'META_TITLE';
    }

    public function category(): CheckCategory
    {
        return CheckCategory::Metadata;
    }

    public function weight(): float
    {
        return 8.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        $titles = $context->document->titles;
        $primary = $context->document->primaryTitle();

        if ($primary === null || $primary === '') {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Fail,
                scoreAwarded: 0.0,
                scorePossible: $this->weight(),
                message: 'Tag <title> tidak ditemukan atau kosong.',
                recommendation: 'Tambahkan tag <title> yang jelas, unik, dan mendeskripsikan topik artikel.',
                details: ['count' => count($titles)],
                issueSeverity: IssueSeverity::Critical,
                issueTitle: 'Tag title tidak ditemukan atau kosong',
            );
        }

        $length = mb_strlen($primary);
        $hasDuplicates = count($titles) > 1;

        if ($hasDuplicates || $length < 25 || $length > 70) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Warning,
                scoreAwarded: $this->weight() * 0.5,
                scorePossible: $this->weight(),
                message: $hasDuplicates
                    ? "Ditemukan lebih dari satu tag <title> ({$length} karakter pada title pertama)."
                    : "Tag <title> tersedia ({$length} karakter), namun panjangnya berada di luar kisaran ideal 25–70 karakter.",
                recommendation: 'Pastikan hanya ada satu tag <title> yang ringkas dan informatif untuk snippet pencarian.',
                details: ['count' => count($titles), 'length' => $length, 'title' => mb_substr($primary, 0, 120)],
                issueSeverity: IssueSeverity::Medium,
                issueTitle: $hasDuplicates ? 'Terdapat duplikasi tag title' : 'Panjang tag title perlu ditinjau',
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Pass,
            scoreAwarded: $this->weight(),
            scorePossible: $this->weight(),
            message: "Tag <title> tersedia dengan panjang {$length} karakter.",
            details: ['count' => 1, 'length' => $length, 'title' => mb_substr($primary, 0, 120)],
        );
    }
}
