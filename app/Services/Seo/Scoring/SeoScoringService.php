<?php

namespace App\Services\Seo\Scoring;

use App\Enums\CheckStatus;
use App\Services\Seo\Rules\RuleEvaluation;

class SeoScoringService
{
    /**
     * Calculate internal SEO score & coverage strictly per 08_SEO_RULES.md.
     * NOT_APPLICABLE and ERROR never enter the denominator.
     *
     * @param  list<RuleEvaluation>  $evaluations
     * @return array{
     *     seo_score: ?float,
     *     coverage_pct: float,
     *     evaluated_weight: float,
     *     awarded_weight: float,
     *     is_provisional: bool,
     *     has_errors: bool,
     *     score_band: string,
     *     scoring_version: string
     * }
     */
    public function calculate(array $evaluations): array
    {
        $evaluatedWeight = 0.0;
        $awardedWeight = 0.0;
        $hasErrors = false;

        foreach ($evaluations as $evaluation) {
            if ($evaluation->status === CheckStatus::Error) {
                $hasErrors = true;

                continue;
            }

            if (! $evaluation->status->countsTowardDenominator()) {
                continue;
            }

            $evaluatedWeight += $evaluation->scorePossible;
            $awardedWeight += $evaluation->scoreAwarded;
        }

        $coveragePct = round(min(100.0, max(0.0, ($evaluatedWeight / 100.0) * 100.0)), 2);

        $seoScore = $evaluatedWeight > 0.0
            ? round(min(100.0, max(0.0, ($awardedWeight / $evaluatedWeight) * 100.0)), 2)
            : null;

        $provisionalThreshold = (float) config('seo.scoring.provisional_coverage_threshold', 80.0);
        $isProvisional = $coveragePct < $provisionalThreshold;

        return [
            'seo_score' => $seoScore,
            'coverage_pct' => $coveragePct,
            'evaluated_weight' => round($evaluatedWeight, 2),
            'awarded_weight' => round($awardedWeight, 2),
            'is_provisional' => $isProvisional,
            'has_errors' => $hasErrors,
            'score_band' => $this->resolveBand($seoScore, $isProvisional),
            'scoring_version' => (string) config('seo.scoring.version', '1.0'),
        ];
    }

    public function resolveBand(?float $score, bool $isProvisional): string
    {
        if ($score === null) {
            return 'N/A';
        }

        if ($isProvisional) {
            return 'Provisional / Parsial';
        }

        return match (true) {
            $score >= 90.0 => 'Excellent',
            $score >= 75.0 => 'Good',
            $score >= 60.0 => 'Needs Improvement',
            default => 'Poor',
        };
    }
}
