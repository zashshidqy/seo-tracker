<?php

namespace App\Services\Seo\Rules\Technical;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

class TechUrlRule implements SeoRuleInterface
{
    public function key(): string
    {
        return 'TECH_URL';
    }

    public function category(): CheckCategory
    {
        return CheckCategory::Technical;
    }

    public function weight(): float
    {
        return 2.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        $finalUrl = $context->document->finalUrl;
        $scheme = strtolower((string) (parse_url($finalUrl, PHP_URL_SCHEME) ?? ''));
        $hasUppercasePath = preg_match('/[A-Z]/', (string) (parse_url($finalUrl, PHP_URL_PATH) ?? '')) === 1;

        if ($scheme !== 'https') {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Fail,
                scoreAwarded: 0.0,
                scorePossible: $this->weight(),
                message: 'URL final halaman belum menggunakan HTTPS.',
                recommendation: 'Aktifkan HTTPS dan arahkan seluruh lalu lintas HTTP ke HTTPS secara permanen (301).',
                details: ['scheme' => $scheme, 'final_url' => $finalUrl],
                issueSeverity: IssueSeverity::Medium,
                issueTitle: 'Halaman belum menggunakan HTTPS',
            );
        }

        if ($hasUppercasePath) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Warning,
                scoreAwarded: $this->weight() * 0.5,
                scorePossible: $this->weight(),
                message: 'URL menggunakan HTTPS, namun path mengandung huruf kapital yang berpotensi memicu variasi duplikat.',
                recommendation: 'Gunakan slug huruf kecil untuk konsistensi URL pada artikel baru.',
                details: ['scheme' => $scheme, 'has_uppercase_path' => true],
                issueSeverity: IssueSeverity::Low,
                issueTitle: 'Path URL mengandung huruf kapital',
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Pass,
            scoreAwarded: $this->weight(),
            scorePossible: $this->weight(),
            message: 'URL final menggunakan HTTPS dengan struktur path yang bersih.',
            details: ['scheme' => $scheme],
        );
    }
}
