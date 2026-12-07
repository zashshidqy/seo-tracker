<?php

namespace App\Services\Seo;

use App\Enums\CheckStatus;
use App\Models\Audit;
use App\Models\AuditCheck;

class AuditComparisonService
{
    /**
     * Compare two immutable audit snapshots (base vs target) per rule and overall metrics.
     * Explicitly flags scoring_version differences so score changes are never misinterpreted.
     *
     * @return array{
     *     base: Audit,
     *     target: Audit,
     *     score_delta: ?float,
     *     coverage_delta: float,
     *     scoring_version_changed: bool,
     *     summary: array{improved: int, regressed: int, changed: int, unchanged: int},
     *     rule_diffs: list<array{
     *         check_key: string,
     *         category_label: string,
     *         base_status: ?CheckStatus,
     *         target_status: ?CheckStatus,
     *         base_score: ?float,
     *         target_score: ?float,
     *         change_type: 'improved'|'regressed'|'changed'|'unchanged'
     *     }>
     * }
     */
    public function compare(Audit $base, Audit $target): array
    {
        $base->loadMissing(['article', 'checks', 'issues']);
        $target->loadMissing(['article', 'checks', 'issues']);

        $baseChecks = $base->checks->keyBy('check_key');
        $targetChecks = $target->checks->keyBy('check_key');

        $allKeys = $baseChecks->keys()->merge($targetChecks->keys())->unique()->values();

        $ruleDiffs = [];
        $counts = [
            'improved' => 0,
            'regressed' => 0,
            'changed' => 0,
            'unchanged' => 0,
        ];

        foreach ($allKeys as $key) {
            /** @var AuditCheck|null $baseCheck */
            $baseCheck = $baseChecks->get($key);
            /** @var AuditCheck|null $targetCheck */
            $targetCheck = $targetChecks->get($key);

            $changeType = $this->classifyChange($baseCheck, $targetCheck);
            $counts[$changeType]++;

            $ruleDiffs[] = [
                'check_key' => (string) $key,
                'category_label' => ($targetCheck?->category ?? $baseCheck?->category)?->label() ?? '-',
                'base_status' => $baseCheck?->status,
                'target_status' => $targetCheck?->status,
                'base_score' => $baseCheck !== null ? (float) $baseCheck->score_awarded : null,
                'target_score' => $targetCheck !== null ? (float) $targetCheck->score_awarded : null,
                'change_type' => $changeType,
            ];
        }

        $scoreDelta = ($base->seo_score !== null && $target->seo_score !== null)
            ? round((float) $target->seo_score - (float) $base->seo_score, 2)
            : null;

        $coverageDelta = round((float) $target->coverage_pct - (float) $base->coverage_pct, 2);

        return [
            'base' => $base,
            'target' => $target,
            'score_delta' => $scoreDelta,
            'coverage_delta' => $coverageDelta,
            'scoring_version_changed' => $base->scoring_version !== $target->scoring_version,
            'summary' => $counts,
            'rule_diffs' => $ruleDiffs,
        ];
    }

    /**
     * @return 'improved'|'regressed'|'changed'|'unchanged'
     */
    private function classifyChange(?AuditCheck $base, ?AuditCheck $target): string
    {
        if ($base === null || $target === null) {
            return 'changed';
        }

        if ($base->status === $target->status && (float) $base->score_awarded === (float) $target->score_awarded) {
            return 'unchanged';
        }

        $rank = static fn (?CheckStatus $status): ?int => match ($status) {
            CheckStatus::Fail => 1,
            CheckStatus::Warning => 2,
            CheckStatus::Pass => 3,
            default => null,
        };

        $baseRank = $rank($base->status);
        $targetRank = $rank($target->status);

        if ($baseRank !== null && $targetRank !== null) {
            if ($targetRank > $baseRank || ($targetRank === $baseRank && (float) $target->score_awarded > (float) $base->score_awarded)) {
                return 'improved';
            }

            if ($targetRank < $baseRank || ($targetRank === $baseRank && (float) $target->score_awarded < (float) $base->score_awarded)) {
                return 'regressed';
            }
        }

        return 'changed';
    }
}
