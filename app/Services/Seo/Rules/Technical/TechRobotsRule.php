<?php

namespace App\Services\Seo\Rules\Technical;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

class TechRobotsRule implements SeoRuleInterface
{
    public function key(): string
    {
        return 'TECH_ROBOTS';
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
        $directives = array_merge($context->document->metaRobots, $context->document->xRobotsTags);

        if ($context->document->hasNoindexDirective()) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Fail,
                scoreAwarded: 0.0,
                scorePossible: $this->weight(),
                message: 'Halaman memuat direktif noindex pada meta robots atau header X-Robots-Tag.',
                recommendation: 'Jika artikel ini memang ditargetkan tampil di Google Search, hapus direktif noindex pada pengaturan WordPress/plugin SEO.',
                details: ['meta_robots' => $context->document->metaRobots, 'x_robots_tag' => $context->document->xRobotsTags],
                issueSeverity: IssueSeverity::High,
                issueTitle: 'Halaman memuat direktif noindex',
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Pass,
            scoreAwarded: $this->weight(),
            scorePossible: $this->weight(),
            message: 'Tidak ditemukan direktif noindex pada meta robots maupun X-Robots-Tag.',
            details: ['directives' => $directives],
        );
    }
}
