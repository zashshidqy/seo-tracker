<?php

namespace App\Services\Google\SearchConsole;

use App\Enums\GscDataState;
use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Enums\SyncStatus;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as ConcretePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class GscPerformanceQueryService
{
    public const VALID_DEVICES = ['DESKTOP', 'MOBILE', 'TABLET'];

    public const LIVE_CACHE_TTL_SECONDS = 600;

    public function __construct(
        private readonly GscSearchAnalyticsClient $analyticsClient,
    ) {}

    /**
     * Build a dimension-safe performance report strictly scoped to one connection, property,
     * report_type, dimension_schema, and date range (never mixing incompatible groupings or periods).
     *
     * @return array{
     *     state: string,
     *     source: string,
     *     connection: ?GscConnection,
     *     latest_run: ?GscSyncRun,
     *     pending_run: ?GscSyncRun,
     *     summary: ?array{clicks: int, impressions: int, ctr_pct: ?float, avg_position: ?float, start_date: string, end_date: string},
     *     rows: ?LengthAwarePaginator,
     *     daily_chart: array{labels: list<string>, clicks: list<int>, impressions: list<int>, start_date: ?string, end_date: ?string},
     *     chart: array{mode: string, title: string, subtitle: ?string, labels: list<string>, full_labels: list<string>, clicks: list<int>, impressions: list<int>},
     *     latest_available_date: ?string,
     *     is_partial_coverage: bool,
     *     error_code: ?string,
     *     error_message: ?string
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
        bool $exactRangeOnly = false,
        bool $liveFetchOnExactRange = false,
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

        $baseMeta = [
            'source' => 'synced_db',
            'latest_available_date' => null,
            'is_partial_coverage' => false,
            'error_code' => null,
            'error_message' => null,
        ];

        if ($connection === null || ! $connection->isConnected()) {
            return array_merge($baseMeta, [
                'state' => 'disconnected',
                'connection' => null,
                'latest_run' => null,
                'pending_run' => null,
                'summary' => null,
                'rows' => null,
                'daily_chart' => $emptyDailyChart,
                'chart' => $emptyChart,
            ]);
        }

        if (blank($connection->property_url)) {
            return array_merge($baseMeta, [
                'state' => 'no_property',
                'connection' => $connection,
                'latest_run' => null,
                'pending_run' => null,
                'summary' => null,
                'rows' => null,
                'daily_chart' => $emptyDailyChart,
                'chart' => $emptyChart,
            ]);
        }

        $targetSchema = $preset->dimensions();
        $propertyHash = GscPerformanceRow::hashProperty((string) $connection->property_url);
        $normalizedDevice = $device !== null && in_array(strtoupper($device), self::VALID_DEVICES, true)
            ? strtoupper($device)
            : null;

        // When an explicit period is selected, NEVER mix data from a different period!
        if ($exactRangeOnly && filled($startDate) && filled($endDate)) {
            $exactRun = $this->findExactRangeRun($connection, $reportType, $targetSchema, $startDate, $endDate);

            if ($exactRun !== null) {
                $exactDailyChart = $this->buildDailyChart($connection, $propertyHash, $reportType, $startDate, $endDate, true);

                return $this->buildReportFromRun(
                    connection: $connection,
                    propertyHash: $propertyHash,
                    preset: $preset,
                    reportType: $reportType,
                    dataRun: $exactRun,
                    pendingRun: null,
                    dailyChart: $exactDailyChart,
                    startDate: $startDate,
                    endDate: $endDate,
                    search: $search,
                    normalizedDevice: $normalizedDevice,
                );
            }

            if ($liveFetchOnExactRange && $this->analyticsClient !== null) {
                return $this->fetchLivePeriodReport(
                    connection: $connection,
                    preset: $preset,
                    reportType: $reportType,
                    startDate: $startDate,
                    endDate: $endDate,
                    search: $search,
                    normalizedDevice: $normalizedDevice,
                );
            }
        }

        $matchingRuns = $this->findRunsForSchema($connection, $reportType, $targetSchema, $startDate, $endDate);
        $latestRun = $matchingRuns->first();
        $latestCompletedRun = $matchingRuns->first(
            static fn (GscSyncRun $run): bool => in_array($run->status, [SyncStatus::Completed, SyncStatus::Partial], true)
        );
        $pendingRun = ($latestRun !== null && in_array($latestRun->status, [SyncStatus::Queued, SyncStatus::Running], true))
            ? $latestRun
            : null;

        $dailyChart = $this->buildDailyChart($connection, $propertyHash, $reportType, $startDate, $endDate, false);

        if ($latestRun === null) {
            return array_merge($baseMeta, [
                'state' => 'never_synced',
                'connection' => $connection,
                'latest_run' => null,
                'pending_run' => null,
                'summary' => null,
                'rows' => null,
                'daily_chart' => $dailyChart,
                'chart' => $this->resolveChart($dailyChart, collect(), $preset),
            ]);
        }

        if ($latestCompletedRun === null && $pendingRun !== null) {
            return array_merge($baseMeta, [
                'state' => 'syncing',
                'connection' => $connection,
                'latest_run' => $pendingRun,
                'pending_run' => $pendingRun,
                'summary' => null,
                'rows' => null,
                'daily_chart' => $dailyChart,
                'chart' => $this->resolveChart($dailyChart, collect(), $preset),
            ]);
        }

        if ($latestCompletedRun === null && $latestRun->status === SyncStatus::Failed) {
            return array_merge($baseMeta, [
                'state' => 'sync_failed',
                'connection' => $connection,
                'latest_run' => $latestRun,
                'pending_run' => null,
                'summary' => null,
                'rows' => null,
                'daily_chart' => $dailyChart,
                'chart' => $this->resolveChart($dailyChart, collect(), $preset),
            ]);
        }

        $dataRun = $latestCompletedRun ?? $latestRun;

        return $this->buildReportFromRun(
            connection: $connection,
            propertyHash: $propertyHash,
            preset: $preset,
            reportType: $reportType,
            dataRun: $dataRun,
            pendingRun: $pendingRun,
            dailyChart: $dailyChart,
            startDate: $startDate,
            endDate: $endDate,
            search: $search,
            normalizedDevice: $normalizedDevice,
        );
    }

    /**
     * Query Google Search Console API live for the exact user-selected date range,
     * keeping metrics, chart, and table strictly aligned to that exact period.
     *
     * @return array<string, mixed>
     */
    private function fetchLivePeriodReport(
        GscConnection $connection,
        GscDimensionPreset $preset,
        GscReportType $reportType,
        string $startDate,
        string $endDate,
        string $search,
        ?string $normalizedDevice,
    ): array {
        $propertyUrl = (string) $connection->property_url;
        $propertyHash = GscPerformanceRow::hashProperty($propertyUrl);
        $schema = $preset->dimensions();

        $cacheKey = sprintf(
            'gsc_live_period:%d:%s:%s:%s:%s:%s',
            $connection->id,
            substr($propertyHash, 0, 16),
            $reportType->value,
            $preset->value,
            $startDate,
            $endDate
        );

        try {
            /** @var array{preset_rows: list<array<string, mixed>>, daily_rows: list<array<string, mixed>>} $fetched */
            $fetched = Cache::remember($cacheKey, self::LIVE_CACHE_TTL_SECONDS, function () use (
                $connection,
                $propertyUrl,
                $reportType,
                $preset,
                $schema,
                $startDate,
                $endDate
            ): array {
                $presetRows = $this->analyticsClient->queryAll(
                    connection: $connection,
                    propertyUrl: $propertyUrl,
                    reportType: $reportType,
                    startDate: $startDate,
                    endDate: $endDate,
                    dimensions: $schema,
                    dataState: GscDataState::Final,
                );

                $dailyRows = $preset === GscDimensionPreset::DailyOverview
                    ? $presetRows
                    : $this->analyticsClient->queryAll(
                        connection: $connection,
                        propertyUrl: $propertyUrl,
                        reportType: $reportType,
                        startDate: $startDate,
                        endDate: $endDate,
                        dimensions: ['date'],
                        dataState: GscDataState::Final,
                    );

                return [
                    'preset_rows' => $presetRows,
                    'daily_rows' => $dailyRows,
                ];
            });
        } catch (GscApiException $exception) {
            return [
                'state' => 'api_error',
                'source' => 'live_api',
                'connection' => $connection,
                'latest_run' => null,
                'pending_run' => null,
                'summary' => null,
                'rows' => null,
                'daily_chart' => ['labels' => [], 'clicks' => [], 'impressions' => [], 'start_date' => null, 'end_date' => null],
                'chart' => ['mode' => 'line', 'title' => '', 'subtitle' => null, 'labels' => [], 'full_labels' => [], 'clicks' => [], 'impressions' => []],
                'latest_available_date' => null,
                'is_partial_coverage' => false,
                'error_code' => $exception->errorCode,
                'error_message' => $exception->getMessage(),
            ];
        }

        // Build daily chart strictly from the exact period's daily rows returned by GSC
        $dailyCollection = collect($fetched['daily_rows'])
            ->map(static fn (array $r): array => [
                'date' => (string) ($r['keys'][0] ?? ''),
                'clicks' => (int) ($r['clicks'] ?? 0),
                'impressions' => (int) ($r['impressions'] ?? 0),
            ])
            ->filter(static fn (array $r): bool => $r['date'] !== '')
            ->sortBy('date')
            ->values();

        $latestAvailableDate = $dailyCollection->isNotEmpty()
            ? (string) $dailyCollection->last()['date']
            : null;

        $dailyChart = $dailyCollection->isEmpty()
            ? ['labels' => [], 'clicks' => [], 'impressions' => [], 'start_date' => null, 'end_date' => null]
            : [
                'labels' => $dailyCollection->pluck('date')->all(),
                'clicks' => $dailyCollection->pluck('clicks')->all(),
                'impressions' => $dailyCollection->pluck('impressions')->all(),
                'start_date' => (string) $dailyCollection->first()['date'],
                'end_date' => (string) $dailyCollection->last()['date'],
            ];

        $isPartialCoverage = $latestAvailableDate !== null && $latestAvailableDate < $endDate;

        // Hydrate transient GscPerformanceRow models (in-memory only, same interface as synced rows)
        $allRows = collect($fetched['preset_rows'])->map(static function (array $row) use ($schema, $startDate, $endDate, $reportType): GscPerformanceRow {
            $dimensionMap = [];
            foreach ($schema as $index => $dimName) {
                $dimensionMap[$dimName] = (string) ($row['keys'][$index] ?? '');
            }

            $model = new GscPerformanceRow;
            $model->report_type = $reportType;
            $model->start_date = $startDate;
            $model->end_date = $endDate;
            $model->dimension_schema = $schema;
            $model->dimensions = $dimensionMap;
            $model->clicks = (int) ($row['clicks'] ?? 0);
            $model->impressions = (int) ($row['impressions'] ?? 0);
            $model->ctr = (float) ($row['ctr'] ?? 0.0);
            $model->position = isset($row['position']) && is_numeric($row['position']) ? (float) $row['position'] : null;

            return $model;
        });

        $filtered = $this->filterRows($allRows, $preset, $search, $normalizedDevice, $startDate, $endDate);
        $sorted = $this->sortRows($filtered, $preset);
        $paginator = $this->paginateCollection($sorted, 20);

        if ($sorted->isEmpty()) {
            return [
                'state' => 'empty',
                'source' => 'live_api',
                'connection' => $connection,
                'latest_run' => null,
                'pending_run' => null,
                'summary' => null,
                'rows' => $paginator,
                'daily_chart' => $dailyChart,
                'chart' => $this->resolveChart($dailyChart, collect(), $preset),
                'latest_available_date' => $latestAvailableDate,
                'is_partial_coverage' => $isPartialCoverage,
                'error_code' => null,
                'error_message' => null,
            ];
        }

        $effectiveStart = $dailyChart['start_date'] ?: $startDate;
        $effectiveEnd = $dailyChart['end_date'] ?: $endDate;
        $summary = $this->aggregateMetrics($sorted, $effectiveStart, $effectiveEnd);

        return [
            'state' => 'available',
            'source' => 'live_api',
            'connection' => $connection,
            'latest_run' => null,
            'pending_run' => null,
            'summary' => $summary,
            'rows' => $paginator,
            'daily_chart' => $dailyChart,
            'chart' => $this->resolveChart($dailyChart, $sorted, $preset),
            'latest_available_date' => $latestAvailableDate,
            'is_partial_coverage' => $isPartialCoverage,
            'error_code' => null,
            'error_message' => null,
        ];
    }

    /**
     * @param  array{labels: list<string>, clicks: list<int>, impressions: list<int>, start_date: ?string, end_date: ?string}  $dailyChart
     * @return array<string, mixed>
     */
    private function buildReportFromRun(
        GscConnection $connection,
        string $propertyHash,
        GscDimensionPreset $preset,
        GscReportType $reportType,
        GscSyncRun $dataRun,
        ?GscSyncRun $pendingRun,
        array $dailyChart,
        ?string $startDate,
        ?string $endDate,
        string $search,
        ?string $normalizedDevice,
    ): array {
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

        $filtered = $this->filterRows($allRows, $preset, $search, $normalizedDevice, $startDate, $endDate);
        $sorted = $this->sortRows($filtered, $preset);
        $paginator = $this->paginateCollection($sorted, 20);

        $latestAvailableDate = $dailyChart['end_date'] ?: ($rangeEnd !== '' ? $rangeEnd : null);
        $isPartialCoverage = $endDate !== null && $latestAvailableDate !== null && $latestAvailableDate < $endDate;

        if ($sorted->isEmpty()) {
            return [
                'state' => 'empty',
                'source' => 'synced_db',
                'connection' => $connection,
                'latest_run' => $dataRun,
                'pending_run' => $pendingRun,
                'summary' => null,
                'rows' => $paginator,
                'daily_chart' => $dailyChart,
                'chart' => $this->resolveChart($dailyChart, collect(), $preset),
                'latest_available_date' => $latestAvailableDate,
                'is_partial_coverage' => $isPartialCoverage,
                'error_code' => null,
                'error_message' => null,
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
            'source' => 'synced_db',
            'connection' => $connection,
            'latest_run' => $dataRun,
            'pending_run' => $pendingRun,
            'summary' => $summary,
            'rows' => $paginator,
            'daily_chart' => $dailyChart,
            'chart' => $this->resolveChart($dailyChart, $sorted, $preset),
            'latest_available_date' => $latestAvailableDate,
            'is_partial_coverage' => $isPartialCoverage,
            'error_code' => null,
            'error_message' => null,
        ];
    }

    /**
     * @param  Collection<int, GscPerformanceRow>  $allRows
     * @return Collection<int, GscPerformanceRow>
     */
    private function filterRows(
        Collection $allRows,
        GscDimensionPreset $preset,
        string $search,
        ?string $normalizedDevice,
        ?string $startDate,
        ?string $endDate,
    ): Collection {
        return $allRows->filter(function (GscPerformanceRow $row) use ($preset, $search, $normalizedDevice, $startDate, $endDate): bool {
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
    }

    /**
     * @param  Collection<int, GscPerformanceRow>  $filtered
     * @return Collection<int, GscPerformanceRow>
     */
    private function sortRows(Collection $filtered, GscDimensionPreset $preset): Collection
    {
        return $preset === GscDimensionPreset::DailyOverview
            ? $filtered->sortBy(static fn (GscPerformanceRow $row): string => (string) ($row->dimensions['date'] ?? ''))->values()
            : $filtered->sort(static function (GscPerformanceRow $a, GscPerformanceRow $b): int {
                $clicksCmp = (int) $b->clicks <=> (int) $a->clicks;

                return $clicksCmp !== 0 ? $clicksCmp : ((int) $b->impressions <=> (int) $a->impressions);
            })->values();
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
    private function findExactRangeRun(
        GscConnection $connection,
        GscReportType $reportType,
        array $targetSchema,
        string $startDate,
        string $endDate,
    ): ?GscSyncRun {
        $runs = GscSyncRun::query()
            ->where('connection_id', $connection->id)
            ->where('property_url', (string) $connection->property_url)
            ->where('report_type', $reportType->value)
            ->where('start_date', $startDate)
            ->where('end_date', $endDate)
            ->whereIn('status', [SyncStatus::Completed->value, SyncStatus::Partial->value])
            ->latest('id')
            ->limit(20)
            ->get();

        return $runs->first(
            static fn (GscSyncRun $run): bool => array_values((array) $run->dimension_schema) === $targetSchema
        );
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
        ?string $endDate,
        bool $exactRangeOnly,
    ): array {
        $dailyRun = ($exactRangeOnly && filled($startDate) && filled($endDate))
            ? $this->findExactRangeRun($connection, $reportType, ['date'], $startDate, $endDate)
            : $this->findRunsForSchema($connection, $reportType, ['date'], $startDate, $endDate)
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
     * Build honest GSC Weekly & Monthly Complete-Days comparisons:
     * - Previous 7 Complete Days vs Latest 7 Complete Days
     * - Previous 28 Complete Days vs Latest 28 Complete Days
     *
     * Accounts for GSC's 2–3 day finalization lag (latest complete day = today - 3 days)
     * and explicitly warns whenever synced coverage is incomplete.
     *
     * @return array{
     *     available: bool,
     *     lag_note: string,
     *     windows: array<string, array<string, mixed>>
     * }
     */
    public function buildWeeklyComparison(?GscConnection $connection, GscReportType $reportType = GscReportType::Web): array
    {
        $lagNote = 'Google Search Console memiliki jeda finalisasi data 2–3 hari. Perbandingan menggunakan hari lengkap terakhir agar tidak bias oleh hari parsial.';

        if ($connection === null || ! $connection->isConnected() || blank($connection->property_url)) {
            return [
                'available' => false,
                'lag_note' => $lagNote,
                'windows' => [],
            ];
        }

        $propertyHash = GscPerformanceRow::hashProperty((string) $connection->property_url);
        $latestCompleteEnd = now()->subDays(3)->startOfDay();

        $buildWindow = function (int $days, string $label) use ($connection, $propertyHash, $reportType, $latestCompleteEnd): array {
            $currentEnd = $latestCompleteEnd->copy();
            $currentStart = $currentEnd->copy()->subDays($days - 1);
            $prevEnd = $currentStart->copy()->subDay();
            $prevStart = $prevEnd->copy()->subDays($days - 1);

            $rows = GscPerformanceRow::query()
                ->where('connection_id', $connection->id)
                ->where('property_hash', $propertyHash)
                ->where('report_type', $reportType->value)
                ->where('end_date', '>=', $prevStart->toDateString())
                ->where('start_date', '<=', $currentEnd->toDateString())
                ->get(['id', 'dimension_schema', 'dimensions', 'clicks', 'impressions', 'position'])
                ->filter(static fn (GscPerformanceRow $r): bool => $r->dimension_schema === ['date']
                    && is_string($r->dimensions['date'] ?? null)
                    && $r->dimensions['date'] >= $prevStart->toDateString()
                    && $r->dimensions['date'] <= $currentEnd->toDateString()
                );

            $aggregate = static function (Collection $slice): array {
                $byDate = $slice->groupBy(static fn (GscPerformanceRow $r): string => (string) ($r->dimensions['date'] ?? ''));
                $clicks = 0;
                $impressions = 0;
                $weightedPosSum = 0.0;

                foreach ($byDate as $dateRows) {
                    /** @var GscPerformanceRow $latest */
                    $latest = $dateRows->sortByDesc('id')->first();
                    $c = (int) $latest->clicks;
                    $imp = (int) $latest->impressions;
                    $clicks += $c;
                    $impressions += $imp;
                    $weightedPosSum += ((float) $latest->position) * max(0, $imp);
                }

                return [
                    'days_present' => $byDate->count(),
                    'clicks' => $clicks,
                    'impressions' => $impressions,
                    'ctr_pct' => $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : null,
                    'avg_position' => $impressions > 0 ? round($weightedPosSum / $impressions, 2) : null,
                ];
            };

            $currentMetrics = $aggregate($rows->filter(
                static fn (GscPerformanceRow $r): bool => ($r->dimensions['date'] ?? '') >= $currentStart->toDateString()
                    && ($r->dimensions['date'] ?? '') <= $currentEnd->toDateString()
            ));

            $previousMetrics = $aggregate($rows->filter(
                static fn (GscPerformanceRow $r): bool => ($r->dimensions['date'] ?? '') >= $prevStart->toDateString()
                    && ($r->dimensions['date'] ?? '') <= $prevEnd->toDateString()
            ));

            $isIncomplete = $currentMetrics['days_present'] < $days || $previousMetrics['days_present'] < $days;

            return [
                'label' => $label,
                'days' => $days,
                'current_range' => $currentStart->format('d M').' – '.$currentEnd->format('d M Y'),
                'previous_range' => $prevStart->format('d M').' – '.$prevEnd->format('d M Y'),
                'current' => $currentMetrics,
                'previous' => $previousMetrics,
                'clicks_delta' => $currentMetrics['clicks'] - $previousMetrics['clicks'],
                'impressions_delta' => $currentMetrics['impressions'] - $previousMetrics['impressions'],
                'position_delta' => ($currentMetrics['avg_position'] !== null && $previousMetrics['avg_position'] !== null)
                    ? round($previousMetrics['avg_position'] - $currentMetrics['avg_position'], 2)
                    : null,
                'is_incomplete' => $isIncomplete,
                'incomplete_warning' => $isIncomplete
                    ? "Periode belum lengkap ({$currentMetrics['days_present']}/{$days} hari terbaru, {$previousMetrics['days_present']}/{$days} hari pembanding tersinkron)."
                    : null,
            ];
        };

        return [
            'available' => true,
            'lag_note' => $lagNote,
            'windows' => [
                '7d' => $buildWindow(7, '7 Hari Lengkap Terakhir vs 7 Hari Sebelumnya'),
                '28d' => $buildWindow(28, '28 Hari Lengkap Terakhir vs 28 Hari Sebelumnya'),
            ],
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
