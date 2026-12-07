<?php

namespace App\Services\Seo\Rules\Image;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

class ImageAltRule implements SeoRuleInterface
{
    public function key(): string
    {
        return 'IMAGE_ALT';
    }

    public function category(): CheckCategory
    {
        return CheckCategory::Image;
    }

    public function weight(): float
    {
        return 7.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        $informativeImages = array_values(array_filter(
            $context->document->images,
            static fn (array $img): bool => ! $img['is_decorative']
        ));

        if ($informativeImages === []) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::NotApplicable,
                scoreAwarded: 0.0,
                scorePossible: 0.0,
                message: 'Tidak ada gambar informatif pada konten utama (gambar dekoratif dikecualikan).',
                details: ['total_images' => count($context->document->images), 'informative_images' => 0],
            );
        }

        $missingAltCount = 0;
        foreach ($informativeImages as $img) {
            if (! $img['has_alt'] || trim((string) ($img['alt'] ?? '')) === '') {
                $missingAltCount++;
            }
        }

        $total = count($informativeImages);
        if ($missingAltCount === 0) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Pass,
                scoreAwarded: $this->weight(),
                scorePossible: $this->weight(),
                message: "Seluruh {$total} gambar informatif memiliki atribut alt yang terisi.",
                details: ['informative_images' => $total, 'missing_alt' => 0],
            );
        }

        $ratio = ($total - $missingAltCount) / $total;
        $status = $ratio === 0.0 ? CheckStatus::Fail : CheckStatus::Warning;

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: $status,
            scoreAwarded: round($this->weight() * $ratio, 2),
            scorePossible: $this->weight(),
            message: "{$missingAltCount} dari {$total} gambar informatif belum memiliki teks alt.",
            recommendation: 'Tambahkan teks alt deskriptif pada gambar informatif; tandai gambar dekoratif dengan alt="" dan role="presentation".',
            details: ['informative_images' => $total, 'missing_alt' => $missingAltCount],
            issueSeverity: $status === CheckStatus::Fail ? IssueSeverity::Medium : IssueSeverity::Low,
            issueTitle: 'Gambar informatif belum memiliki teks alt lengkap',
        );
    }
}
