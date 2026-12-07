<?php

namespace App\Services\Seo\Rules\Keyword;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

abstract class AbstractKeywordRule implements SeoRuleInterface
{
    public function category(): CheckCategory
    {
        return CheckCategory::Keyword;
    }

    protected function notApplicableEvaluation(): RuleEvaluation
    {
        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::NotApplicable,
            scoreAwarded: 0.0,
            scorePossible: 0.0,
            message: 'Focus keyword tidak diisi sehingga rule ini berstatus Not Applicable.',
            details: ['focus_keyword_provided' => false],
        );
    }

    protected function containsPhrase(string $haystack, string $keyword): bool
    {
        $normalizedHaystack = $this->normalizeText($haystack);
        $normalizedKeyword = $this->normalizeText($keyword);

        if ($normalizedHaystack === '' || $normalizedKeyword === '') {
            return false;
        }

        return str_contains($normalizedHaystack, $normalizedKeyword);
    }

    protected function normalizeText(string $text): string
    {
        $lower = mb_strtolower($text, 'UTF-8');
        $clean = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $lower) ?? $lower;

        return trim((string) preg_replace('/\s+/u', ' ', $clean));
    }
}
