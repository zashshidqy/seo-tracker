<?php

namespace App\Services\Seo\Rules\Content;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

class ContentMainRule implements SeoRuleInterface
{
    public function key(): string
    {
        return 'CONTENT_MAIN';
    }

    public function category(): CheckCategory
    {
        return CheckCategory::Content;
    }

    public function weight(): float
    {
        return 7.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        $wordCount = $context->document->wordCount;
        $confidence = $context->document->mainContentConfidence;

        if ($wordCount === 0) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Fail,
                scoreAwarded: 0.0,
                scorePossible: $this->weight(),
                message: 'Konten utama tidak ditemukan pada HTML publik halaman.',
                recommendation: 'Pastikan isi artikel dirender pada HTML (tidak hanya melalui JavaScript) dan berada dalam elemen <article>/<main>.',
                details: ['word_count' => 0, 'parser_confidence' => $confidence],
                issueSeverity: IssueSeverity::High,
                issueTitle: 'Konten utama tidak terdeteksi pada HTML',
            );
        }

        if ($confidence === 'low' || $wordCount < 100) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Warning,
                scoreAwarded: $this->weight() * 0.5,
                scorePossible: $this->weight(),
                message: $confidence === 'low'
                    ? "Konten terdeteksi ({$wordCount} kata) dengan tingkat keyakinan parser rendah (tanpa kontainer <article>/<main> jelas)."
                    : "Konten utama relatif singkat ({$wordCount} kata). Jumlah kata bukan faktor ranking tunggal, namun kelengkapan informasi perlu ditinjau.",
                recommendation: 'Tinjau apakah isi artikel sudah memadai bagi pembaca dan gunakan markup semantik <article>/<main>.',
                details: ['word_count' => $wordCount, 'parser_confidence' => $confidence],
                issueSeverity: IssueSeverity::Medium,
                issueTitle: $confidence === 'low' ? 'Kontainer konten utama tidak semantik' : 'Konten artikel sangat singkat',
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Pass,
            scoreAwarded: $this->weight(),
            scorePossible: $this->weight(),
            message: "Konten utama terdeteksi ({$wordCount} kata, confidence: {$confidence}).",
            details: ['word_count' => $wordCount, 'parser_confidence' => $confidence],
        );
    }
}
