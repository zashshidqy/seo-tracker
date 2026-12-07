<?php

namespace App\Services\Seo\Rules\Metadata;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

class MetaDescriptionRule implements SeoRuleInterface
{
    public function key(): string
    {
        return 'META_DESCRIPTION';
    }

    public function category(): CheckCategory
    {
        return CheckCategory::Metadata;
    }

    public function weight(): float
    {
        return 7.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        $descriptions = $context->document->metaDescriptions;
        $primary = $context->document->primaryMetaDescription();

        if ($primary === null || $primary === '') {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Fail,
                scoreAwarded: 0.0,
                scorePossible: $this->weight(),
                message: 'Meta description tidak ditemukan atau kosong.',
                recommendation: 'Tambahkan meta description informatif (kisaran 70–160 karakter) untuk membantu kejelasan snippet.',
                details: ['count' => count($descriptions)],
                issueSeverity: IssueSeverity::High,
                issueTitle: 'Meta description tidak ditemukan',
            );
        }

        $length = mb_strlen($primary);
        $hasDuplicates = count($descriptions) > 1;

        if ($hasDuplicates || $length < 70 || $length > 165) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Warning,
                scoreAwarded: $this->weight() * 0.5,
                scorePossible: $this->weight(),
                message: $hasDuplicates
                    ? "Ditemukan lebih dari satu tag meta description ({$length} karakter)."
                    : "Meta description tersedia ({$length} karakter), namun panjangnya berada di luar kisaran umum 70–165 karakter.",
                recommendation: 'Gunakan satu meta description yang ringkas dan merangkum isi utama artikel.',
                details: ['count' => count($descriptions), 'length' => $length],
                issueSeverity: IssueSeverity::Medium,
                issueTitle: $hasDuplicates ? 'Terdapat duplikasi meta description' : 'Panjang meta description perlu ditinjau',
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Pass,
            scoreAwarded: $this->weight(),
            scorePossible: $this->weight(),
            message: "Meta description tersedia dengan panjang {$length} karakter.",
            details: ['count' => 1, 'length' => $length],
        );
    }
}
