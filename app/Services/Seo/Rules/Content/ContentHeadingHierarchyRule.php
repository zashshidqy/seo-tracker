<?php

namespace App\Services\Seo\Rules\Content;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

class ContentHeadingHierarchyRule implements SeoRuleInterface
{
    public function key(): string
    {
        return 'CONTENT_HEADING';
    }

    public function category(): CheckCategory
    {
        return CheckCategory::Content;
    }

    public function weight(): float
    {
        return 5.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        $sequence = $context->document->headingSequence;
        $h2Count = count($context->document->h2);
        $h3Count = count($context->document->h3);

        if ($h2Count === 0 && $h3Count === 0) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Warning,
                scoreAwarded: $this->weight() * 0.4,
                scorePossible: $this->weight(),
                message: 'Tidak ditemukan subheading H2 atau H3 untuk menstrukturkan isi artikel.',
                recommendation: 'Pertimbangkan menambahkan subheading H2/H3 agar artikel lebih mudah dipindai pembaca.',
                details: ['h2_count' => 0, 'h3_count' => 0],
                issueSeverity: IssueSeverity::Low,
                issueTitle: 'Subheading H2/H3 belum tersedia',
            );
        }

        $skips = 0;
        $previousLevel = null;

        foreach ($sequence as $heading) {
            if ($previousLevel !== null && ($heading['level'] - $previousLevel) > 1) {
                $skips++;
            }
            $previousLevel = $heading['level'];
        }

        if ($skips > 0) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Warning,
                scoreAwarded: $this->weight() * 0.6,
                scorePossible: $this->weight(),
                message: "Terdeteksi {$skips} loncatan level heading (misal H1 langsung ke H3/H4).",
                recommendation: 'Susun subheading secara berurutan (H1 → H2 → H3) demi struktur dokumen dan aksesibilitas yang baik.',
                details: ['h2_count' => $h2Count, 'h3_count' => $h3Count, 'level_skips' => $skips],
                issueSeverity: IssueSeverity::Low,
                issueTitle: 'Urutan level heading melompat',
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Pass,
            scoreAwarded: $this->weight(),
            scorePossible: $this->weight(),
            message: "Struktur subheading H2 ({$h2Count}) dan H3 ({$h3Count}) tersusun logis.",
            details: ['h2_count' => $h2Count, 'h3_count' => $h3Count, 'level_skips' => 0],
        );
    }
}
