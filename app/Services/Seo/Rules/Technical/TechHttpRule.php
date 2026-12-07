<?php

namespace App\Services\Seo\Rules\Technical;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

class TechHttpRule implements SeoRuleInterface
{
    public function key(): string
    {
        return 'TECH_HTTP';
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
        $redirects = count($context->document->redirectChain);

        if ($status < 200 || $status >= 300) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Fail,
                scoreAwarded: 0.0,
                scorePossible: $this->weight(),
                message: "Halaman mengembalikan status HTTP {$status} (bukan 2xx).",
                recommendation: 'Periksa ketersediaan halaman di WordPress dan pastikan URL aktif mengembalikan HTTP 200.',
                details: ['http_status' => $status, 'redirect_hops' => $redirects],
                issueSeverity: IssueSeverity::Critical,
                issueTitle: "Status HTTP halaman bukan 2xx ({$status})",
            );
        }

        if ($redirects > 1) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Warning,
                scoreAwarded: $this->weight() * 0.6,
                scorePossible: $this->weight(),
                message: "Halaman mengembalikan HTTP {$status} setelah {$redirects} redirect hop (rantai redirect).",
                recommendation: 'Perbarui URL artikel atau ringkas rantai redirect menjadi maksimal 1 hop menuju URL final.',
                details: ['http_status' => $status, 'redirect_hops' => $redirects],
                issueSeverity: IssueSeverity::Medium,
                issueTitle: 'Terdapat rantai redirect lebih dari 1 hop',
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Pass,
            scoreAwarded: $this->weight(),
            scorePossible: $this->weight(),
            message: $redirects === 1
                ? "Halaman mengembalikan HTTP {$status} (melalui 1 redirect yang valid)."
                : "Halaman mengembalikan HTTP {$status} secara langsung.",
            details: ['http_status' => $status, 'redirect_hops' => $redirects],
        );
    }
}
