<?php

namespace App\Services\Seo\Rules\Link;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

class LinkValidityRule implements SeoRuleInterface
{
    public function key(): string
    {
        return 'LINK_VALIDITY';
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
        $links = $context->document->links;
        if ($links === []) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::NotApplicable,
                scoreAwarded: 0.0,
                scorePossible: 0.0,
                message: 'Tidak ada tautan pada konten utama untuk diverifikasi sintaksnya.',
                details: ['total_links' => 0],
            );
        }

        $invalidLinks = array_values(array_filter(
            $links,
            static fn (array $link): bool => ! $link['is_valid_syntax']
        ));

        if ($invalidLinks === []) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Pass,
                scoreAwarded: $this->weight(),
                scorePossible: $this->weight(),
                message: 'Seluruh '.count($links).' tautan pada konten memiliki sintaks URL yang valid.',
                details: ['total_links' => count($links), 'invalid_links' => 0],
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Fail,
            scoreAwarded: 0.0,
            scorePossible: $this->weight(),
            message: 'Ditemukan '.count($invalidLinks).' tautan dengan sintaks URL tidak valid (misal javascript: atau format rusak).',
            recommendation: 'Perbaiki atribut href pada tautan yang bermasalah agar menggunakan URL HTTP/HTTPS atau path relatif yang valid.',
            details: [
                'total_links' => count($links),
                'invalid_links' => count($invalidLinks),
                'samples' => array_slice(array_column($invalidLinks, 'href'), 0, 5),
            ],
            issueSeverity: IssueSeverity::High,
            issueTitle: 'Terdapat tautan dengan sintaks URL tidak valid',
        );
    }
}
