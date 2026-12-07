<?php

namespace App\Services\Seo\Rules\Link;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

class LinkInternalRule implements SeoRuleInterface
{
    public function key(): string
    {
        return 'LINK_INTERNAL';
    }

    public function category(): CheckCategory
    {
        return CheckCategory::Link;
    }

    public function weight(): float
    {
        return 5.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        $internalLinks = array_values(array_filter(
            $context->document->links,
            static fn (array $link): bool => $link['is_internal'] && $link['is_valid_syntax']
        ));

        if ($internalLinks !== []) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Pass,
                scoreAwarded: $this->weight(),
                scorePossible: $this->weight(),
                message: 'Ditemukan '.count($internalLinks).' tautan internal pada konten utama.',
                details: ['internal_links' => count($internalLinks), 'total_links' => count($context->document->links)],
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Warning,
            scoreAwarded: 0.0,
            scorePossible: $this->weight(),
            message: 'Belum ditemukan tautan internal pada konten utama artikel.',
            recommendation: 'Tambahkan tautan internal menuju artikel terkait yang relevan untuk membantu navigasi dan discovery.',
            details: ['internal_links' => 0, 'total_links' => count($context->document->links)],
            issueSeverity: IssueSeverity::Low,
            issueTitle: 'Belum ada tautan internal di konten utama',
        );
    }
}
