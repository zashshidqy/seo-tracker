<?php

namespace App\Services\Google\SearchConsole;

use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Enums\SyncStatus;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class GscPerformanceQueryService
{
    /**
     * Build a dimension-safe performance report strictly scoped to one connection, property,
     * report_type, and dimension_schema (never mixing incompatible groupings).
     *
     * @return array{
     *     state: string,
     *     connection: ?GscConnection,
     *     latest_run: ?GscSyncRun,
     *     summary: ?array{clicks: int, impressions: int, ctr_pct: ?float, avg_position: ?float, start_date: string, end_date: string},
     *     rows: ?LengthAwarePaginator,
     *     daily_chart: array{labels: list<string>, clicks: list<int>, impressions: list<int>, start_date: ?string, end_date: ?string}
     * }
     */
    public function getReport(
        ?GscConnection $connection,
        GscDimensionPreset $preset,
        GscReportType $reportType,
        ?string $startDate = null,
        ?string $endDate = null,
        string $search = '',
    ): array {
        $emptyChart = [
            'labels' => [],
            'clicks' => [],
            'impressions' => [],
            'start_date' => null,
            'end_date' => null,
        ];

        if ($connection === null || ! $connection->isConnected()) {
            return [
                'state' => 'disconnected',
                'connection' => null,
                'latest_run' => null,
                'summary' => null,
                'rows' => null,
                'daily_chart' => $emptyChart,
            ];
        }

        if (blank($connection->property_url)) {
            return [
                'state' => 'no_property',
                'connection' => $connection,
                'latest_run' => null,
                'summary' => null,
                'rows' => null,
                'daily_chart' => $emptyChart,
            ];
        }

        $targetSchema = $preset->dimensions();
        $propertyHash = GscPerformanceRow::hashProperty((string) $connection->property_url);

        $latestRun = $this->findLatestRunForSchema($connection, $reportType, $targetSchema, $startDate, $endDate);
        $dailyChart = $this->buildDailyChart($connection, $propertyHash, $reportType, $startDate, $endDate);

        if ($latestRun === null) {
            return [
                'state' => 'never_synced',
                'connection' => $connection,
                'latest_run' => null,
                'summary' => null,
                'rows' => null,
                'daily_chart' => $dailyChart,
            ];
        }

        if (in_array($latestRun->status, [SyncStatus::Queued, SyncStatus::Running], true)) {
            return [
                'state' => 'syncing',
                'connection' => $connection,
                'latest_run' => $latestRun,
                'summary' => null,
                'rows' => null,
                'daily_chart' => $dailyChart,
            ];
        }

        if ($latestRun->status === SyncStatus::Failed) {
            return [
                'state' => 'sync_failed',
                'connection' => $connection,
                'latest_run' => $latestRun,
                'summary' => null,
                'rows' => null,
                'daily_chart' => $dailyChart,
            ];
        }

        $rangeStart = $latestRun->start_date?->toDateString() ?? '';
        $rangeEnd = $latestRun->end_date?->toDateString() ?? '';

        $baseQuery = GscPerformanceRow::query()
            ->where('connection_id', $connection->id)
            ->where('property_hash', $propertyHash)
            ->where('report_type', $reportType->value)
            ->where('start_date', $rangeStart)
            ->where('end_date', $rangeEnd)
            ->where('sync_run_id', $latestRun->id);

        if ($search !== '') {
            $baseQuery->where('dimensions', 'like', "%{$search}%");
        }

        $allMatching = (clone $baseQuery)->get();

        if ($allMatching->isEmpty()) {
            return [
                'state' => 'empty',
                'connection' => $connection,
                'latest_run' => $latestRun,
                'summary' => null,
                'rows' => $baseQuery->paginate(20)->withQueryString(),
                'daily_chart' => $dailyChart,
            ];
        }

        $summary = $this->aggregateMetrics($allMatching, $rangeStart, $rangeEnd);

        $orderedQuery = (clone $baseQuery);
        if ($preset === GscDimensionPreset::DailyOverview) {
            $orderedQuery->orderBy('dimensions');
        } else {
            $orderedQuery->orderByDesc('clicks')->orderByDesc('impressions');
        }

        return [
            'state' => $latestRun->status === SyncStatus::Partial ? 'partial' : 'available',
            'connection' => $connection,
            'latest_run' => $latestRun,
            'summary' => $summary,
            'rows' => $orderedQuery->paginate(20)->withQueryString(),
            'daily_chart' => $dailyChart,
        ];
    }

    /**
     * Compute aggregate CTR strictly from total clicks / total impressions (TC-023)
     * and impression-weighted average position (never summed).
     *
     * @param  Collection<int, GscPerformanceRow>  $rows
     * @return array{clicks: int, impressions: int, ctr_pct: ?float, avg_position: ?float, start_date: string, end_date: string}
     */
    public function aggregateMetrics(Collection $rows, string $startDate, string $endDate): array
    {
        $totalClicks = (int) $rows->sum('clicks');
        $totalImpressions = (int) $rows->sum('impressions');
        $aggregateCtrPct = $totalImpressions > 0
            ? round(($totalClicks / $totalImpressions) * 100, 2)
            : null;

        $weightedNumerator = 0.0;
        $weightedDenominator = 0;

        foreach ($rows as $row) {
            if ($row->position !== null && $row->impressions > 0) {
                $weightedNumerator += ((float) $row->position * (int) $row->impressions);
                $weightedDenominator += (int) $row->impressions;
            }
        }

        $weightedPosition = $weightedDenominator > 0
            ? round($weightedNumerator / $weightedDenominator, 2)
            : null;

        return [
            'clicks' => $totalClicks,
            'impressions' => $totalImpressions,
            'ctr_pct' => $aggregateCtrPct,
            'avg_position' => $weightedPosition,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
    }

    /**
     * @param  list<string>  $targetSchema
     */
    private function findLatestRunForSchema(
        GscConnection $connection,
        GscReportType $reportType,
        array $targetSchema,
        ?string $startDate,
        ?string $endDate
    ): ?GscSyncRun {
        $runs = GscSyncRun::query()
            ->where('connection_id', $connection->id)
            ->where('property_url', (string) $connection->property_url)
            ->where('report_type', $reportType->value)
            ->when(filled($startDate), fn ($q) => $q->where('start_date', $startDate))
            ->when(filled($endDate), fn ($q) => $q->where('end_date', $endDate))
            ->latest('id')
            ->limit(50)
            ->get();

        return $runs->first(
            static fn (GscSyncRun $run): bool => array_values((array) $run->dimension_schema) === $targetSchema
        );
    }

    /**
     * @return array{labels: list<string>, clicks: list<int>, impressions: list<int>, start_date: ?string, end_date: ?string}
     */
    private function buildDailyChart(
        GscConnection $connection,
        string $propertyHash,
        GscReportType $reportType,
        ?string $startDate,
        ?string $endDate
    ): array {
        $dailyRun = $this->findLatestRunForSchema($connection, $reportType, ['date'], $startDate, $endDate);

        if ($dailyRun === null || ! in_array($dailyRun->status, [SyncStatus::Completed, SyncStatus::Partial], true)) {
            return ['labels' => [], 'clicks' => [], 'impressions' => [], 'start_date' => null, 'end_date' => null];
        }

        $rows = GscPerformanceRow::query()
            ->where('connection_id', $connection->id)
            ->where('property_hash', $propertyHash)
            ->where('report_type', $reportType->value)
            ->where('sync_run_id', $dailyRun->id)
            ->get()
            ->sortBy(static fn (GscPerformanceRow $row): string => (string) ($row->dimensions['date'] ?? ''))
            ->values();

        return [
            'labels' => $rows->map(static fn (GscPerformanceRow $row): string => (string) ($row->dimensions['date'] ?? ''))->all(),
            'clicks' => $rows->map(static fn (GscPerformanceRow $row): int => (int) $row->clicks)->all(),
            'impressions' => $rows->map(static fn (GscPerformanceRow $row): int => (int) $row->impressions)->all(),
            'start_date' => $dailyRun->start_date?->toDateString(),
            'end_date' => $dailyRun->end_date?->toDateString(),
        ];
    }
}
