<?php

namespace App\Services\Seo\Rules\Content;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

class ContentH1Rule implements SeoRuleInterface
{
    public function key(): string
    {
        return 'CONTENT_H1';
    }

    public function category(): CheckCategory
    {
        return CheckCategory::Content;
    }

    public function weight(): float
    {
        return 8.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        $h1s = $context->document->h1;

        if ($h1s === []) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Fail,
                scoreAwarded: 0.0,
                scorePossible: $this->weight(),
                message: 'Tag heading H1 tidak ditemukan atau kosong.',
                recommendation: 'Sertakan heading H1 yang jelas sebagai judul utama konten halaman.',
                details: ['count' => 0],
                issueSeverity: IssueSeverity::High,
                issueTitle: 'Heading H1 tidak ditemukan',
            );
        }

        if (count($h1s) > 1) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Warning,
                scoreAwarded: $this->weight() * 0.75,
                scorePossible: $this->weight(),
                message: 'Terdapat '.count($h1s).' tag H1 pada halaman. Banyak H1 bukan penalti otomatis, namun struktur judul utama sebaiknya tetap jelas.',
                recommendation: 'Tinjau template WordPress agar judul utama artikel mudah dibedakan dari elemen lain.',
                details: ['count' => count($h1s), 'h1' => array_slice($h1s, 0, 5)],
                issueSeverity: IssueSeverity::Low,
                issueTitle: 'Terdapat lebih dari satu heading H1',
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Pass,
            scoreAwarded: $this->weight(),
            scorePossible: $this->weight(),
            message: 'Heading H1 utama tersedia dan tidak kosong.',
            details: ['count' => 1, 'h1' => $h1s[0]],
        );
    }
}
