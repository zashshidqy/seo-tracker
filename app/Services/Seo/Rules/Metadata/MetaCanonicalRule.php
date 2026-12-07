<?php

namespace App\Services\Seo\Rules\Metadata;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Articles\UrlNormalizer;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

class MetaCanonicalRule implements SeoRuleInterface
{
    public function __construct(private readonly UrlNormalizer $normalizer) {}

    public function key(): string
    {
        return 'META_CANONICAL';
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
        $canonicals = $context->document->canonicals;
        $primary = $context->document->primaryCanonical();

        if ($primary === null) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Fail,
                scoreAwarded: 0.0,
                scorePossible: $this->weight(),
                message: 'Tag link rel="canonical" tidak ditemukan.',
                recommendation: 'Tambahkan self-referencing canonical URL pada halaman artikel WordPress.',
                details: ['count' => 0],
                issueSeverity: IssueSeverity::High,
                issueTitle: 'Tag canonical tidak ditemukan',
            );
        }

        if (count($canonicals) > 1) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Fail,
                scoreAwarded: 0.0,
                scorePossible: $this->weight(),
                message: 'Ditemukan lebih dari satu tag canonical pada halaman.',
                recommendation: 'Pastikan hanya ada satu tag link rel="canonical" yang valid (periksa konflik plugin SEO/theme).',
                details: ['count' => count($canonicals), 'canonicals' => array_slice($canonicals, 0, 5)],
                issueSeverity: IssueSeverity::High,
                issueTitle: 'Terdapat lebih dari satu tag canonical',
            );
        }

        try {
            $normalizedCanonical = $this->normalizer->normalize($primary);
            $normalizedFinal = $this->normalizer->normalize($context->document->finalUrl);
        } catch (\InvalidArgumentException) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Fail,
                scoreAwarded: 0.0,
                scorePossible: $this->weight(),
                message: 'URL pada tag canonical tidak valid secara sintaks HTTP/HTTPS.',
                recommendation: 'Gunakan URL absolut HTTP/HTTPS yang valid pada tag canonical.',
                details: ['canonical' => $primary],
                issueSeverity: IssueSeverity::High,
                issueTitle: 'URL canonical tidak valid',
            );
        }

        if ($normalizedCanonical !== $normalizedFinal) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Warning,
                scoreAwarded: $this->weight() * 0.5,
                scorePossible: $this->weight(),
                message: 'Canonical mengarah ke URL yang berbeda dari URL final halaman.',
                recommendation: 'Tinjau apakah cross-canonical ini memang disengaja atau perlu disamakan dengan URL final.',
                details: ['canonical' => $normalizedCanonical, 'final_url' => $normalizedFinal],
                issueSeverity: IssueSeverity::Medium,
                issueTitle: 'Canonical berbeda dengan URL final halaman',
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Pass,
            scoreAwarded: $this->weight(),
            scorePossible: $this->weight(),
            message: 'Canonical URL valid dan konsisten dengan URL final halaman.',
            details: ['canonical' => $normalizedCanonical],
        );
    }
}
