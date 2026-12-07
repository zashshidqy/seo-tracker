<?php

namespace App\Services\Seo\Rules\Technical;

use App\Enums\ArticleSource;
use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

class TechSitemapRule implements SeoRuleInterface
{
    public function key(): string
    {
        return 'TECH_SITEMAP';
    }

    public function category(): CheckCategory
    {
        return CheckCategory::Technical;
    }

    public function weight(): float
    {
        return 3.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        if ($context->sitemapNormalizedUrls !== null) {
            $listed = in_array($context->article->normalized_url, $context->sitemapNormalizedUrls, true);

            if ($listed) {
                return new RuleEvaluation(
                    checkKey: $this->key(),
                    category: $this->category(),
                    status: CheckStatus::Pass,
                    scoreAwarded: $this->weight(),
                    scorePossible: $this->weight(),
                    message: 'URL artikel terdaftar pada sitemap yang dikonfigurasi.',
                    details: ['in_sitemap' => true],
                );
            }

            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Warning,
                scoreAwarded: 0.0,
                scorePossible: $this->weight(),
                message: 'URL artikel tidak ditemukan pada daftar sitemap yang diperiksa. Ketiadaan dalam sitemap bukan bukti pasti halaman tidak terindeks.',
                recommendation: 'Periksa pengaturan XML sitemap WordPress agar artikel publik penting ikut tercantum.',
                details: ['in_sitemap' => false],
                issueSeverity: IssueSeverity::Low,
                issueTitle: 'URL artikel belum tercantum pada sitemap',
            );
        }

        if ($context->article->source === ArticleSource::Sitemap) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Pass,
                scoreAwarded: $this->weight(),
                scorePossible: $this->weight(),
                message: 'URL artikel diimpor dari sitemap WordPress yang dikonfigurasi.',
                details: ['in_sitemap' => true, 'source' => 'sitemap'],
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::NotApplicable,
            scoreAwarded: 0.0,
            scorePossible: 0.0,
            message: 'Pemeriksaan kecocokan sitemap belum dijalankan untuk artikel input non-sitemap.',
            details: ['in_sitemap' => null],
        );
    }
}
