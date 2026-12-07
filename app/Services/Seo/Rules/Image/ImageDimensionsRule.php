<?php

namespace App\Services\Seo\Rules\Image;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Services\Seo\Rules\RuleContext;
use App\Services\Seo\Rules\RuleEvaluation;
use App\Services\Seo\Rules\SeoRuleInterface;

class ImageDimensionsRule implements SeoRuleInterface
{
    public function key(): string
    {
        return 'IMAGE_DIMENSIONS';
    }

    public function category(): CheckCategory
    {
        return CheckCategory::Image;
    }

    public function weight(): float
    {
        return 3.0;
    }

    public function evaluate(RuleContext $context): RuleEvaluation
    {
        $images = $context->document->images;
        if ($images === []) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::NotApplicable,
                scoreAwarded: 0.0,
                scorePossible: 0.0,
                message: 'Tidak ada gambar pada konten utama untuk diperiksa dimensinya.',
                details: ['total_images' => 0],
            );
        }

        $missingDimensions = 0;
        foreach ($images as $img) {
            if ($img['width'] === null || $img['height'] === null) {
                $missingDimensions++;
            }
        }

        $total = count($images);
        if ($missingDimensions === 0) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Pass,
                scoreAwarded: $this->weight(),
                scorePossible: $this->weight(),
                message: "Seluruh {$total} gambar menyertakan atribut width dan height untuk stabilitas tata letak.",
                details: ['total_images' => $total, 'missing_dimensions' => 0],
            );
        }

        $ratio = ($total - $missingDimensions) / $total;

        return new RuleEvaluation(
            checkKey: $this->key(),
            category: $this->category(),
            status: CheckStatus::Warning,
            scoreAwarded: round($this->weight() * $ratio, 2),
            scorePossible: $this->weight(),
            message: "{$missingDimensions} dari {$total} gambar belum memiliki atribut width/height eksplisit.",
            recommendation: 'Tambahkan atribut width dan height pada elemen <img> untuk mengurangi layout shift.',
            details: ['total_images' => $total, 'missing_dimensions' => $missingDimensions],
            issueSeverity: IssueSeverity::Low,
            issueTitle: 'Sebagian gambar belum mencantumkan atribut width/height',
        );
    }
}
