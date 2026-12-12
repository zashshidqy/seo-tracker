<?php

namespace App\Services\Seo\Rules\Keyword;

use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;

class KeywordSlugRule extends AbstractKeywordRule
{
    public function key(): string
    {
        return 'KEYWORD_SLUG';
    }

    public function weight(): float
    {
        return 2.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        $keyword = $context->focusKeyword();
        if ($keyword === null) {
            return $this->notApplicableEvaluation();
        }

        $path = (string) (parse_url($context->document->finalUrl, PHP_URL_PATH) ?? '');
        $normalizedSlug = $this->normalizeText(str_replace(['/', '-', '_'], ' ', $path));
        $slugTokens = array_values(array_filter(explode(' ', $normalizedSlug)));
        $keywordTokens = array_values(array_filter(explode(' ', $this->normalizeText($keyword))));

        $matchedTokens = array_values(array_filter(
            $keywordTokens,
            static fn (string $token): bool => in_array($token, $slugTokens, true)
        ));

        if ($keywordTokens !== [] && count($matchedTokens) === count($keywordTokens)) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Pass,
                scoreAwarded: $this->weight(),
                scorePossible: $this->weight(),
                message: 'Slug URL relevan dengan focus keyword.',
                details: ['path' => $path, 'matched_tokens' => $matchedTokens],
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Warning,
            scoreAwarded: $matchedTokens !== [] ? $this->weight() * 0.5 : 0.0,
            scorePossible: $this->weight(),
            message: 'Slug URL belum sepenuhnya mencerminkan focus keyword. Jangan mengubah URL yang sudah terindeks tanpa redirect 301.',
            recommendation: 'Untuk artikel baru, gunakan slug deskriptif; untuk artikel lama, hindari mengubah URL kecuali disiapkan redirect 301.',
            details: ['path' => $path, 'matched_tokens' => $matchedTokens],
            issueSeverity: IssueSeverity::Low,
            issueTitle: 'Slug URL kurang mencerminkan focus keyword',
        );
    }
}
