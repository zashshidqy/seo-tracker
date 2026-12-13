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
            message: 'Focus Keyword belum ditentukan sehingga penilaian keyword tidak dijalankan (Not Applicable).',
            recommendation: 'Isi Focus Keyphrase pada plugin Yoast SEO di WordPress (lalu sinkronkan) atau tentukan Focus Keyword secara manual di halaman detail/edit artikel.',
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

        // Exact phrase matching bounded by non-alphanumeric word boundaries to prevent substring false positives.
        $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($normalizedKeyword, '/').'(?![\p{L}\p{N}])/u';

        return preg_match($pattern, $normalizedHaystack) === 1;
    }

    protected function normalizeText(string $text): string
    {
        $lower = mb_strtolower($text, 'UTF-8');
        $clean = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $lower) ?? $lower;

        return trim((string) preg_replace('/\s+/u', ' ', $clean));
    }
}
