<?php

namespace App\Services\Seo\Rules\Technical;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Articles\UrlNormalizer;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

class TechIndexabilityRule implements SeoRuleInterface
{
    public function __construct(private readonly UrlNormalizer $normalizer) {}

    public function key(): string
    {
        return 'TECH_INDEXABILITY';
    }

    public function category(): CheckCategory
    {
        return CheckCategory::Technical;
    }

    public function weight(): float
    {
        return 5.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        $status = $context->document->httpStatus ?? 0;
        $hasNoindex = $context->document->hasNoindexDirective();
        $canonical = $context->document->primaryCanonical();
        $conflicts = [];

        if ($status < 200 || $status >= 300) {
            $conflicts[] = "HTTP status {$status} menghambat indexability.";
        }

        if ($hasNoindex) {
            $conflicts[] = 'Direktif noindex aktif.';
        }

        if ($canonical !== null) {
            try {
                $normCanon = $this->normalizer->normalize($canonical);
                $normFinal = $this->normalizer->normalize($context->document->finalUrl);
                if ($normCanon !== $normFinal && $hasNoindex) {
                    $conflicts[] = 'Kombinasi cross-canonical dan noindex saling bertentangan.';
                } elseif ($normCanon !== $normFinal) {
                    $conflicts[] = 'Canonical menunjuk ke URL lain sehingga sinyal indexability perlu ditinjau.';
                }
            } catch (\InvalidArgumentException) {
                $conflicts[] = 'Canonical tidak valid.';
            }
        }

        if ($conflicts !== []) {
            $isCritical = $hasNoindex || $status < 200 || $status >= 300;

            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: $isCritical ? CheckStatus::Fail : CheckStatus::Warning,
                scoreAwarded: $isCritical ? 0.0 : $this->weight() * 0.5,
                scorePossible: $this->weight(),
                message: implode(' ', $conflicts),
                recommendation: 'Pastikan status HTTP 200, meta robots/X-Robots-Tag, dan canonical selaras agar sinyal indexability konsisten.',
                details: ['conflicts' => $conflicts],
                issueSeverity: $isCritical ? IssueSeverity::Critical : IssueSeverity::High,
                issueTitle: 'Terdapat konflik atau hambatan indexability halaman',
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Pass,
            scoreAwarded: $this->weight(),
            scorePossible: $this->weight(),
            message: 'Sinyal HTTP status, canonical, dan robots selaras tanpa kontradiksi indexability.',
            details: ['http_status' => $status, 'noindex' => false],
        );
    }
}
