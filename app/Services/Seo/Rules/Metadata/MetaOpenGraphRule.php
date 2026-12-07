<?php

namespace App\Services\Seo\Rules\Metadata;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

class MetaOpenGraphRule implements SeoRuleInterface
{
    public function key(): string
    {
        return 'META_OG';
    }

    public function category(): CheckCategory
    {
        return CheckCategory::Metadata;
    }

    public function weight(): float
    {
        return 5.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        $og = $context->document->openGraph;
        $present = array_keys(array_filter($og, static fn (?string $val): bool => $val !== null && $val !== ''));
        $missing = array_values(array_diff(['title', 'description', 'image'], $present));

        if ($present === []) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Fail,
                scoreAwarded: 0.0,
                scorePossible: $this->weight(),
                message: 'Tag Open Graph dasar (og:title, og:description, og:image) tidak ditemukan.',
                recommendation: 'Tambahkan metadata Open Graph dasar untuk memperbaiki tampilan pratinjau saat artikel dibagikan.',
                details: ['present' => [], 'missing' => $missing],
                issueSeverity: IssueSeverity::Low,
                issueTitle: 'Tag Open Graph dasar tidak ditemukan',
            );
        }

        if ($missing !== []) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Warning,
                scoreAwarded: round($this->weight() * (count($present) / 3), 2),
                scorePossible: $this->weight(),
                message: 'Sebagian tag Open Graph dasar belum lengkap: og:'.implode(', og:', $missing).'.',
                recommendation: 'Lengkapi og:title, og:description, dan og:image agar social preview konsisten.',
                details: ['present' => $present, 'missing' => $missing],
                issueSeverity: IssueSeverity::Low,
                issueTitle: 'Metadata Open Graph belum lengkap',
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Pass,
            scoreAwarded: $this->weight(),
            scorePossible: $this->weight(),
            message: 'Metadata Open Graph dasar (og:title, og:description, og:image) tersedia lengkap.',
            details: ['present' => $present],
        );
    }
}
