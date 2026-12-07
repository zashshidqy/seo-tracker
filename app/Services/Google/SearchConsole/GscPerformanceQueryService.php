<?php

namespace App\Services\Google\SearchConsole;

use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Enums\SyncStatus;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as ConcretePaginator;
use Illuminate\Support\Collection;

class GscPerformanceQueryService
{
    public const VALID_DEVICES = ['DESKTOP', 'MOBILE', 'TABLET'];

    /**
     * Build a dimension-safe performance report strictly scoped to one connection, property,
     * report_type, and dimension_schema (never mixing incompatible groupings).
     *
     * @return array{
     *     state: string,
     *     connection: ?GscConnection,
     *     latest_run: ?GscSyncRun,
     *     pending_run: ?GscSyncRun,
     *     summary: ?array{clicks: int, impressions: int, ctr_pct: ?float, avg_position: ?float, start_date: string, end_date: string},
     *     rows: ?LengthAwarePaginator,
     *     daily_chart: array{labels: list<string>, clicks: list<int>, impressions: list<int>, start_date: ?string, end_date: ?string},
     *     chart: array{mode: string, title: string, subtitle: ?string, labels: list<string>, full_labels: list<string>, clicks: list<int>, impressions: list<int>}
     * }
     */
    public function getReport(
        ?GscConnection $connection,
        GscDimensionPreset $preset,
        GscReportType $reportType,
        ?string $startDate = null,
        ?string $endDate = null,
        string $search = '',
        ?string $device = null,
    ): array {
        $emptyDailyChart = [
            'labels' => [],
            'clicks' => [],
            'impressions' => [],
            'start_date' => null,
            'end_date' => null,
        ];

        $emptyChart = [
            'mode' => 'line',
            'title' => '',
            'subtitle' => null,
            'labels' => [],
            'full_labels' => [],
            'clicks' => [],
            'impressions' => [],
        ];

        if ($connection === null || ! $connection->isConnected()) {
            return [
                'state' => 'disconnected',
                'connection' => null,
                'latest_run' => null,
                'pending_run' => null,
                'summary' => null,
                'rows' => null,
                'daily_chart' => $emptyDailyChart,
                'chart' => $emptyChart,
            ];
        }

        if (blank($connection->property_url)) {
            return [
                'state' => 'no_property',
                'connection' => $connection,
                'latest_run' => null,
                'pending_run' => null,
                'summary' => null,
                'rows' => null,
                'daily_chart' => $emptyDailyChart,
                'chart' => $emptyChart,
            ];
        }

        $targetSchema = $preset->dimensions();
        $propertyHash = GscPerformanceRow::hashProperty((string) $connection->property_url);
        $normalizedDevice = $device !== null && in_array(strtoupper($device), self::VALID_DEVICES, true)
            ? strtoupper($device)
            : null;

        $matchingRuns = $this->findRunsForSchema($connection, $reportType, $targetSchema, $startDate, $endDate);
        $latestRun = $matchingRuns->first();
        $latestCompletedRun = $matchingRuns->first(
            static fn (GscSyncRun $run): bool => in_array($run->status, [SyncStatus::Completed, SyncStatus::Partial], true)
        );
        $pendingRun = ($latestRun !== null && in_array($latestRun->status, [SyncStatus::Queued, SyncStatus::Running], true))
            ? $latestRun
            : null;

        $dailyChart = $this->buildDailyChart($connection, $propertyHash, $reportType, $startDate, $endDate);

        if ($latestRun === null) {
            return [
                'state' => 'never_synced',
                'connection' => $connection,
                'latest_run' => null,
                'pending_run' => null,
                'summary' => null,
                'rows' => null,
                'daily_chart' => $dailyChart,
                'chart' => $this->resolveChart($dailyChart, collect(), $preset),
            ];
        }

        // If no completed data exists yet and latest run is queued/running -> show full syncing state
        if ($latestCompletedRun === null && $pendingRun !== null) {
            return [
                'state' => 'syncing',
                'connection' => $connection,
                'latest_run' => $pendingRun,
                'pending_run' => $pendingRun,
                'summary' => null,
                'rows' => null,
                'daily_chart' => $dailyChart,
                'chart' => $this->resolveChart($dailyChart, collect(), $preset),
            ];
        }

        // If no completed data exists yet and latest run failed -> show full sync_failed state
        if ($latestCompletedRun === null && $latestRun->status === SyncStatus::Failed) {
            return [
                'state' => 'sync_failed',
                'connection' => $connection,
                'latest_run' => $latestRun,
                'pending_run' => null,
                'summary' => null,
                'rows' => null,
                'daily_chart' => $dailyChart,
                'chart' => $this->resolveChart($dailyChart, collect(), $preset),
            ];
        }

        // Use the most recent completed/partial run as data source
        $dataRun = $latestCompletedRun ?? $latestRun;
        $rangeStart = $dataRun->start_date?->toDateString() ?? '';
        $rangeEnd = $dataRun->end_date?->toDateString() ?? '';

        $allRows = GscPerformanceRow::query()
            ->where('connection_id', $connection->id)
            ->where('property_hash', $propertyHash)
            ->where('report_type', $reportType->value)
            ->where('start_date', $rangeStart)
            ->where('end_date', $rangeEnd)
            ->where('sync_run_id', $dataRun->id)
            ->get();

        // Filter in memory with exact schema awareness (safe across SQLite & MySQL JSON quirks)
        $filtered = $allRows->filter(function (GscPerformanceRow $row) use ($preset, $search, $normalizedDevice, $startDate, $endDate): bool {
            $dims = is_array($row->dimensions) ? $row->dimensions : [];

            if ($preset === GscDimensionPreset::DailyOverview) {
                $rowDate = (string) ($dims['date'] ?? '');
                if ($startDate !== null && $rowDate !== '' && $rowDate < $startDate) {
                    return false;
                }
                if ($endDate !== null && $rowDate !== '' && $rowDate > $endDate) {
                    return false;
                }
            }

            if ($normalizedDevice !== null && in_array('device', $preset->dimensions(), true)) {
                $rowDevice = strtoupper((string) ($dims['device'] ?? ''));
                if ($rowDevice !== $normalizedDevice) {
                    return false;
                }
            }

            if ($search !== '') {
                $haystack = strtolower(implode(' ', array_map(static fn (mixed $v): string => (string) $v, $dims)));
                if (! str_contains($haystack, strtolower($search))) {
                    return false;
                }
            }

            return true;
        });

        $sorted = $preset === GscDimensionPreset::DailyOverview
            ? $filtered->sortBy(static fn (GscPerformanceRow $row): string => (string) ($row->dimensions['date'] ?? ''))->values()
            : $filtered->sort(static function (GscPerformanceRow $a, GscPerformanceRow $b): int {
                $clicksCmp = (int) $b->clicks <=> (int) $a->clicks;

                return $clicksCmp !== 0 ? $clicksCmp : ((int) $b->impressions <=> (int) $a->impressions);
            })->values();

        $paginator = $this->paginateCollection($sorted, 20);

        if ($sorted->isEmpty()) {
            return [
                'state' => 'empty',
                'connection' => $connection,
                'latest_run' => $dataRun,
                'pending_run' => $pendingRun,
                'summary' => null,
                'rows' => $paginator,
                'daily_chart' => $dailyChart,
                'chart' => $this->resolveChart($dailyChart, collect(), $preset),
            ];
        }

        $effectiveStart = ($preset === GscDimensionPreset::DailyOverview && $startDate !== null)
            ? max($rangeStart, $startDate)
            : $rangeStart;
        $effectiveEnd = ($preset === GscDimensionPreset::DailyOverview && $endDate !== null)
            ? min($rangeEnd, $endDate)
            : $rangeEnd;

        $summary = $this->aggregateMetrics($sorted, $effectiveStart, $effectiveEnd);

        return [
            'state' => $dataRun->status === SyncStatus::Partial ? 'partial' : 'available',
            'connection' => $connection,
            'latest_run' => $dataRun,
            'pending_run' => $pendingRun,
            'summary' => $summary,
            'rows' => $paginator,
            'daily_chart' => $dailyChart,
            'chart' => $this->resolveChart($dailyChart, $sorted, $preset),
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
     * Match sync runs for the exact dimension schema with overlapping date-window support.
     *
     * @param  list<string>  $targetSchema
     * @return Collection<int, GscSyncRun>
     */
    private function findRunsForSchema(
        GscConnection $connection,
        GscReportType $reportType,
        array $targetSchema,
        ?string $startDate,
        ?string $endDate
    ): Collection {
        $runs = GscSyncRun::query()
            ->where('connection_id', $connection->id)
            ->where('property_url', (string) $connection->property_url)
            ->where('report_type', $reportType->value)
            ->when(filled($startDate), fn ($q) => $q->where('end_date', '>=', $startDate))
            ->when(filled($endDate), fn ($q) => $q->where('start_date', '<=', $endDate))
            ->latest('id')
            ->limit(50)
            ->get();

        return $runs->filter(
            static fn (GscSyncRun $run): bool => array_values((array) $run->dimension_schema) === $targetSchema
        )->values();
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
        $dailyRun = $this->findRunsForSchema($connection, $reportType, ['date'], $startDate, $endDate)
            ->first(static fn (GscSyncRun $run): bool => in_array($run->status, [SyncStatus::Completed, SyncStatus::Partial], true));

        if ($dailyRun === null) {
            return ['labels' => [], 'clicks' => [], 'impressions' => [], 'start_date' => null, 'end_date' => null];
        }

        $rows = GscPerformanceRow::query()
            ->where('connection_id', $connection->id)
            ->where('property_hash', $propertyHash)
            ->where('report_type', $reportType->value)
            ->where('sync_run_id', $dailyRun->id)
            ->get()
            ->filter(static function (GscPerformanceRow $row) use ($startDate, $endDate): bool {
                $date = (string) ($row->dimensions['date'] ?? '');
                if ($startDate !== null && $date !== '' && $date < $startDate) {
                    return false;
                }
                if ($endDate !== null && $date !== '' && $date > $endDate) {
                    return false;
                }

                return $date !== '';
            })
            ->sortBy(static fn (GscPerformanceRow $row): string => (string) ($row->dimensions['date'] ?? ''))
            ->values();

        if ($rows->isEmpty()) {
            return ['labels' => [], 'clicks' => [], 'impressions' => [], 'start_date' => null, 'end_date' => null];
        }

        return [
            'labels' => $rows->map(static fn (GscPerformanceRow $row): string => (string) ($row->dimensions['date'] ?? ''))->all(),
            'clicks' => $rows->map(static fn (GscPerformanceRow $row): int => (int) $row->clicks)->all(),
            'impressions' => $rows->map(static fn (GscPerformanceRow $row): int => (int) $row->impressions)->all(),
            'start_date' => (string) ($rows->first()?->dimensions['date'] ?? $dailyRun->start_date?->toDateString()),
            'end_date' => (string) ($rows->last()?->dimensions['date'] ?? $dailyRun->end_date?->toDateString()),
        ];
    }

    /**
     * Build chart payload strictly from real DB data:
     * - Daily line chart when Daily Overview data exists.
     * - Otherwise Top-10 bar chart of the active preset rows when rows exist.
     *
     * @param  array{labels: list<string>, clicks: list<int>, impressions: list<int>, start_date: ?string, end_date: ?string}  $dailyChart
     * @param  Collection<int, GscPerformanceRow>  $activeRows
     * @return array{mode: string, title: string, subtitle: ?string, labels: list<string>, full_labels: list<string>, clicks: list<int>, impressions: list<int>}
     */
    private function resolveChart(array $dailyChart, Collection $activeRows, GscDimensionPreset $preset): array
    {
        if (count($dailyChart['labels']) > 0) {
            return [
                'mode' => 'line',
                'title' => 'Tren Harian Clicks & Impressions',
                'subtitle' => ($dailyChart['start_date'] ?? '').' s.d. '.($dailyChart['end_date'] ?? '').' (PT)',
                'labels' => $dailyChart['labels'],
                'full_labels' => $dailyChart['labels'],
                'clicks' => $dailyChart['clicks'],
                'impressions' => $dailyChart['impressions'],
            ];
        }

        if ($activeRows->isEmpty()) {
            return [
                'mode' => 'line',
                'title' => '',
                'subtitle' => null,
                'labels' => [],
                'full_labels' => [],
                'clicks' => [],
                'impressions' => [],
            ];
        }

        $topRows = $activeRows->take(10)->values();
        $dims = $preset->dimensions();

        $fullLabels = $topRows->map(static function (GscPerformanceRow $row) use ($dims): string {
            $parts = array_map(static fn (string $d): string => (string) ($row->dimensions[$d] ?? ''), $dims);

            return implode(' · ', array_filter($parts, static fn (string $v): bool => $v !== ''));
        })->all();

        $shortLabels = array_map(static function (string $label): string {
            if (str_starts_with($label, 'http')) {
                $path = (string) (parse_url($label, PHP_URL_PATH) ?: '/');
                $label = $path === '' ? '/' : $path;
            }

            return mb_strlen($label) > 28 ? mb_substr($label, 0, 26).'…' : $label;
        }, $fullLabels);

        return [
            'mode' => 'bar',
            'title' => 'Top '.count($topRows).' Clicks & Impressions — '.$preset->label(),
            'subtitle' => 'Data aktual dari preset aktif (sinkronkan preset Daily Overview untuk grafik tren harian)',
            'labels' => $shortLabels,
            'full_labels' => $fullLabels,
            'clicks' => $topRows->map(static fn (GscPerformanceRow $row): int => (int) $row->clicks)->all(),
            'impressions' => $topRows->map(static fn (GscPerformanceRow $row): int => (int) $row->impressions)->all(),
        ];
    }

    /**
     * @param  Collection<int, GscPerformanceRow>  $items
     */
    private function paginateCollection(Collection $items, int $perPage): ConcretePaginator
    {
        $page = max(1, ConcretePaginator::resolveCurrentPage());
        $slice = $items->forPage($page, $perPage)->values();

        return (new ConcretePaginator(
            $slice,
            $items->count(),
            $perPage,
            $page,
            [
                'path' => ConcretePaginator::resolveCurrentPath(),
                'pageName' => 'page',
            ]
        ))->withQueryString();
    }
}
