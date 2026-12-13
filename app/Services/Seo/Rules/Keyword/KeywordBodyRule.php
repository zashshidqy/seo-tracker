<?php

namespace App\Services\Seo\Rules\Keyword;

use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;

class KeywordBodyRule extends AbstractKeywordRule
{
    public function key(): string
    {
        return 'KEYWORD_BODY';
    }

    public function weight(): float
    {
        return 3.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        $keyword = $context->focusKeyword();
        if ($keyword === null) {
            return $this->notApplicableEvaluation();
        }

        $bodyMatched = $this->containsPhrase($context->document->mainContentText, $keyword);

        $subheadings = array_merge($context->document->h2, $context->document->h3);
        $subheadingMatched = false;
        foreach ($subheadings as $subheading) {
            if ($this->containsPhrase($subheading, $keyword)) {
                $subheadingMatched = true;
                break;
            }
        }

        $informativeImages = array_values(array_filter(
            $context->document->images,
            static fn (array $img): bool => ! $img['is_decorative']
        ));
        $imageAltMatched = false;
        foreach ($informativeImages as $img) {
            $alt = trim((string) ($img['alt'] ?? ''));
            if ($alt !== '' && $this->containsPhrase($alt, $keyword)) {
                $imageAltMatched = true;
                break;
            }
        }

        $details = [
            'keyword' => $keyword,
            'matched' => $bodyMatched,
            'subheading_matched' => $subheadingMatched,
            'subheadings_total' => count($subheadings),
            'image_alt_matched' => $imageAltMatched,
            'informative_images_total' => count($informativeImages),
        ];

        if ($bodyMatched) {
            $suggestions = [];
            if ($subheadings !== [] && ! $subheadingMatched) {
                $suggestions[] = 'pertimbangkan menyertakan focus keyword secara natural pada minimal satu subheading (H2/H3)';
            }
            if ($informativeImages !== [] && ! $imageAltMatched) {
                $suggestions[] = 'pertimbangkan menyertakan focus keyword pada alt text gambar informatif yang relevan';
            }

            $extraSummary = sprintf(
                ' Subheading (H2/H3): %s; Image Alt: %s.',
                $subheadings === [] ? 'tidak ada subheading' : ($subheadingMatched ? 'cocok' : 'belum ditemukan'),
                $informativeImages === [] ? 'tidak ada gambar informatif' : ($imageAltMatched ? 'cocok' : 'belum ditemukan')
            );

            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Pass,
                scoreAwarded: $this->weight(),
                scorePossible: $this->weight(),
                message: 'Focus keyword ditemukan di dalam konten utama artikel.'.$extraSummary,
                recommendation: $suggestions !== [] ? 'Saran lanjutan: '.implode(', dan ', $suggestions).'.' : null,
                details: $details,
            );
        }

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Fail,
            scoreAwarded: 0.0,
            scorePossible: $this->weight(),
            message: 'Focus keyword tidak ditemukan pada konten utama artikel.',
            recommendation: 'Pastikan topik/focus keyword dibahas secara natural pada isi utama artikel, subheading (H2/H3), serta alt text gambar yang relevan.',
            details: $details,
            issueSeverity: IssueSeverity::Medium,
            issueTitle: 'Focus keyword tidak ditemukan di konten utama',
        );
    }
}
