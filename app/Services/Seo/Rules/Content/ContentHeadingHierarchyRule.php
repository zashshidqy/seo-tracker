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
        $document = $context->document;

        if (! $document->mainContentIdentified) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::NotApplicable,
                scoreAwarded: 0.0,
                scorePossible: 0.0,
                message: 'Analisis struktur heading tidak dapat diselesaikan karena konten utama artikel tidak berhasil diidentifikasi.',
                recommendation: 'Pastikan template artikel WordPress membungkus konten utama pada elemen semantik seperti <article>, .entry-content, .post-content, .article-content, atau [itemprop="articleBody"].',
                details: [
                    'main_content_identified' => false,
                    'main_content_selector' => $document->mainContentSelector,
                    'h1_context' => $document->h1Context,
                    'h2_count' => 0,
                    'h3_count' => 0,
                    'heading_count' => 0,
                    'level_skips' => 0,
                    'skips' => [],
                ],
            );
        }

        $contentSequence = $document->headingSequence;
        $h2Count = count($document->h2);
        $h3Count = count($document->h3);
        $subheadings = array_values(array_filter(
            $contentSequence,
            static fn (array $heading): bool => $heading['level'] >= 2
        ));

        if ($subheadings === []) {
            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Warning,
                scoreAwarded: $this->weight() * 0.4,
                scorePossible: $this->weight(),
                message: 'Tidak ditemukan subheading H2 atau H3 untuk menstrukturkan isi artikel.',
                recommendation: 'Pertimbangkan menambahkan subheading H2/H3 agar artikel lebih mudah dipindai pembaca.',
                details: [
                    'main_content_identified' => true,
                    'main_content_selector' => $document->mainContentSelector,
                    'h1_context' => $document->h1Context,
                    'h2_count' => $h2Count,
                    'h3_count' => $h3Count,
                    'heading_count' => count($contentSequence),
                    'level_skips' => 0,
                    'skips' => [],
                ],
                issueSeverity: IssueSeverity::Low,
                issueTitle: 'Subheading H2/H3 belum tersedia',
            );
        }

        $effectiveSequence = $this->buildEffectiveSequence($contentSequence, $document->h1, $document->h1Context);
        $skips = $this->detectHierarchySkips($effectiveSequence);

        if ($skips !== []) {
            $skipCount = count($skips);
            $primarySkipSummary = $skips[0]['summary'];
            $message = $skipCount === 1
                ? $primarySkipSummary
                : "Terdeteksi {$skipCount} loncatan level heading pada konten artikel. {$primarySkipSummary}";

            return new RuleEvaluation(
                checkKey: $this->key(),
                category: $this->category(),
                status: CheckStatus::Warning,
                scoreAwarded: $this->weight() * 0.6,
                scorePossible: $this->weight(),
                message: $message,
                recommendation: 'Susun heading konten artikel secara berurutan tanpa melompati level (misal H1 → H2 → H3 → H4) di editor WordPress, lalu jalankan audit ulang.',
                details: [
                    'main_content_identified' => true,
                    'main_content_selector' => $document->mainContentSelector,
                    'h1_context' => $document->h1Context,
                    'h2_count' => $h2Count,
                    'h3_count' => $h3Count,
                    'heading_count' => count($contentSequence),
                    'level_skips' => $skipCount,
                    'skips' => $skips,
                ],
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
            message: 'Struktur heading artikel tersusun secara hierarkis dan tidak ditemukan loncatan level.',
            details: [
                'main_content_identified' => true,
                'main_content_selector' => $document->mainContentSelector,
                'h1_context' => $document->h1Context,
                'h2_count' => $h2Count,
                'h3_count' => $h3Count,
                'heading_count' => count($contentSequence),
                'level_skips' => 0,
                'skips' => [],
            ],
        );
    }

    /**
     * Prepend verified WordPress article H1 title as hierarchy context when rendered outside `.entry-content`.
     *
     * @param  list<array{level: int, text: string, position?: int}>  $contentSequence
     * @param  list<string>  $h1List
     * @return list<array{level: int, text: string, position: int}>
     */
    private function buildEffectiveSequence(array $contentSequence, array $h1List, string $h1Context): array
    {
        $normalized = [];
        foreach ($contentSequence as $index => $heading) {
            $normalized[] = [
                'level' => $heading['level'],
                'text' => $heading['text'],
                'position' => $heading['position'] ?? ($index + 1),
            ];
        }

        if (
            $h1Context === 'outside_content'
            && $h1List !== []
            && $normalized !== []
            && $normalized[0]['level'] > 1
        ) {
            array_unshift($normalized, [
                'level' => 1,
                'text' => $h1List[0],
                'position' => 0,
            ]);
        }

        return $normalized;
    }

    /**
     * Detect genuine downward level skips (e.g. H1 -> H3, H2 -> H4, H3 -> H5).
     * Moving to the same level (H2 -> H2) or up to a higher level (H3 -> H2, H4 -> H2) is always valid.
     *
     * @param  list<array{level: int, text: string, position: int}>  $sequence
     * @return list<array{
     *     from_level: int,
     *     from_text: string,
     *     from_position: int,
     *     to_level: int,
     *     to_text: string,
     *     to_position: int,
     *     missing_levels: list<int>,
     *     summary: string
     * }>
     */
    private function detectHierarchySkips(array $sequence): array
    {
        $skips = [];
        $previous = null;

        foreach ($sequence as $heading) {
            if ($previous !== null && ($heading['level'] - $previous['level']) > 1) {
                $missingLevels = range($previous['level'] + 1, $heading['level'] - 1);
                $missingLabel = implode(', ', array_map(
                    static fn (int $lvl): string => "H{$lvl}",
                    $missingLevels
                ));
                $fromPreview = $this->truncateText($previous['text']);
                $toPreview = $this->truncateText($heading['text']);

                $skips[] = [
                    'from_level' => $previous['level'],
                    'from_text' => $previous['text'],
                    'from_position' => $previous['position'],
                    'to_level' => $heading['level'],
                    'to_text' => $heading['text'],
                    'to_position' => $heading['position'],
                    'missing_levels' => $missingLevels,
                    'summary' => "Heading H{$previous['level']} (\"{$fromPreview}\") diikuti langsung oleh H{$heading['level']} (\"{$toPreview}\"). Level {$missingLabel} belum ditemukan di antara keduanya.",
                ];
            }

            $previous = $heading;
        }

        return $skips;
    }

    private function truncateText(string $text, int $maxLength = 70): string
    {
        if (mb_strlen($text, 'UTF-8') <= $maxLength) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, $maxLength - 1, 'UTF-8')).'…';
    }
}
