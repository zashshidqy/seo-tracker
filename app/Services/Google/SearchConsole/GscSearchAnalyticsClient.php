<?php

namespace App\Services\Google\SearchConsole;

use App\Enums\GscDataState;
use App\Enums\GscReportType;
use App\Models\GscConnection;
use App\Services\Google\OAuth\GoogleOAuthService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GscSearchAnalyticsClient
{
    public const MAX_PAGES = 10;

    public const MAX_RETRY_ATTEMPTS = 3;

    public function __construct(private readonly GoogleOAuthService $oauthService) {}

    /**
     * Build official GSC `dimensionFilterGroups` for device and country filters.
     * Note: Google Search Console API uses ISO 3166-1 alpha-3 lowercase for country (Indonesia = `idn`)
     * and uppercase strings for device (`DESKTOP`, `MOBILE`).
     *
     * @return list<array<string, mixed>>
     */
    public static function buildDeviceCountryFilterGroups(string $device = 'all', string $countryCode = 'all'): array
    {
        $filters = [];

        $normalizedDevice = strtolower(trim($device));
        if ($normalizedDevice === 'desktop') {
            $filters[] = [
                'dimension' => 'device',
                'operator' => 'equals',
                'expression' => 'DESKTOP',
            ];
        } elseif ($normalizedDevice === 'mobile') {
            $filters[] = [
                'dimension' => 'device',
                'operator' => 'equals',
                'expression' => 'MOBILE',
            ];
        }

        $normalizedCountry = strtoupper(trim($countryCode));
        if ($normalizedCountry === 'ID' || $normalizedCountry === 'IDN') {
            $filters[] = [
                'dimension' => 'country',
                'operator' => 'equals',
                'expression' => 'idn',
            ];
        }

        if ($filters === []) {
            return [];
        }

        return [
            [
                'groupType' => 'and',
                'filters' => $filters,
            ],
        ];
    }

    /**
     * Query Search Analytics API with official `type` field, pagination via `startRow`,
     * and bounded exponential backoff for transient 429/5xx errors (never retries 401/403).
     *
     * @param  list<string>  $dimensions
     * @param  list<array<string, mixed>>  $dimensionFilterGroups
     * @return list<array{keys: list<string>, clicks: int, impressions: int, ctr: float, position: ?float}>
     *
     * @throws GscApiException
     */
    public function queryAll(
        GscConnection $connection,
        string $propertyUrl,
        GscReportType $reportType,
        string $startDate,
        string $endDate,
        array $dimensions,
        GscDataState $dataState = GscDataState::Final,
        ?int $rowLimit = null,
        int $baseBackoffMs = 200,
        array $dimensionFilterGroups = [],
    ): array {
        return $this->queryAllWithMetadata(
            connection: $connection,
            propertyUrl: $propertyUrl,
            reportType: $reportType,
            startDate: $startDate,
            endDate: $endDate,
            dimensions: $dimensions,
            dataState: $dataState,
            rowLimit: $rowLimit,
            baseBackoffMs: $baseBackoffMs,
            dimensionFilterGroups: $dimensionFilterGroups,
        )['rows'];
    }

    /**
     * Query Search Analytics API across paginated `startRow` requests and return rows
     * alongside safe pagination diagnostics (requests count, rows per request, completion flag).
     *
     * @param  list<string>  $dimensions
     * @param  list<array<string, mixed>>  $dimensionFilterGroups
     * @return array{
     *     rows: list<array{keys: list<string>, clicks: int, impressions: int, ctr: float, position: ?float}>,
     *     requests_count: int,
     *     rows_per_request: list<int>,
     *     completed: bool,
     *     row_limit: int
     * }
     *
     * @throws GscApiException
     */
    public function queryAllWithMetadata(
        GscConnection $connection,
        string $propertyUrl,
        GscReportType $reportType,
        string $startDate,
        string $endDate,
        array $dimensions,
        GscDataState $dataState = GscDataState::Final,
        ?int $rowLimit = null,
        int $baseBackoffMs = 200,
        array $dimensionFilterGroups = [],
    ): array {
        $accessToken = $this->oauthService->getValidAccessToken($connection);
        $limit = min(max($rowLimit ?? (int) config('seo.gsc.max_rows_per_request', 25000), 1), 25000);
        $endpoint = GscSitesClient::SITES_ENDPOINT.'/'.rawurlencode($propertyUrl).'/searchAnalytics/query';

        $allRows = [];
        $rowsPerRequest = [];
        $requestsCount = 0;
        $completed = false;
        $startRow = 0;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $payload = [
                'startDate' => $startDate,
                'endDate' => $endDate,
                'dimensions' => array_values($dimensions),
                'type' => $reportType->value,
                'dataState' => $dataState->value,
                'rowLimit' => $limit,
                'startRow' => $startRow,
            ];

            if ($dimensionFilterGroups !== []) {
                $payload['dimensionFilterGroups'] = $dimensionFilterGroups;
            }

            $responseRows = $this->requestPageWithRetry($endpoint, $accessToken, $payload, $baseBackoffMs);
            $requestsCount++;
            $rowsPerRequest[] = count($responseRows);

            foreach ($responseRows as $row) {
                $allRows[] = $row;
            }

            if (count($responseRows) < $limit) {
                $completed = true;
                break;
            }

            $startRow += $limit;
        }

        return [
            'rows' => $allRows,
            'requests_count' => $requestsCount,
            'rows_per_request' => $rowsPerRequest,
            'completed' => $completed,
            'row_limit' => $limit,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{keys: list<string>, clicks: int, impressions: int, ctr: float, position: ?float}>
     *
     * @throws GscApiException
     */
    private function requestPageWithRetry(string $endpoint, string $accessToken, array $payload, int $baseBackoffMs): array
    {
        $lastException = null;

        for ($attempt = 1; $attempt <= self::MAX_RETRY_ATTEMPTS; $attempt++) {
            try {
                $response = Http::withToken($accessToken)
                    ->acceptJson()
                    ->timeout(25)
                    ->post($endpoint, $payload);
            } catch (ConnectionException) {
                $lastException = new GscApiException(
                    'GSC_NETWORK_ERROR',
                    'Koneksi ke Google Search Analytics API gagal atau timeout.',
                    503,
                    true
                );

                if ($attempt < self::MAX_RETRY_ATTEMPTS && $baseBackoffMs > 0) {
                    usleep($baseBackoffMs * (2 ** ($attempt - 1)) * 1000);
                }

                continue;
            }

            if ($response->successful()) {
                return $this->normalizeRows($response->json('rows'));
            }

            $status = $response->status();

            // Never retry authentication/permission/bad-request errors (TC-022).
            if ($status === 401 || $status === 403) {
                throw new GscApiException(
                    'GSC_PERMISSION_DENIED',
                    'Akses ke Google Search Console API ditolak (401/403). Periksa izin properti atau reconnect OAuth.',
                    $status,
                    false
                );
            }

            if ($status >= 400 && $status < 500 && $status !== 429) {
                throw new GscApiException(
                    'GSC_BAD_REQUEST',
                    "Permintaan Search Analytics API ditolak Google (HTTP {$status}).",
                    $status,
                    false
                );
            }

            // Transient 429 / 5xx -> bounded exponential backoff retry (TC-021).
            $lastException = new GscApiException(
                $status === 429 ? 'GSC_RATE_LIMITED' : 'GSC_SERVER_ERROR',
                $status === 429
                    ? 'Batas kuota permintaan Google Search Console API tercapai (HTTP 429).'
                    : "Server Google Search Console mengalami gangguan sementara (HTTP {$status}).",
                $status,
                true
            );

            if ($attempt < self::MAX_RETRY_ATTEMPTS && $baseBackoffMs > 0) {
                usleep($baseBackoffMs * (2 ** ($attempt - 1)) * 1000);
            }
        }

        throw $lastException ?? new GscApiException('GSC_SYNC_FAILED', 'Sinkronisasi Search Analytics API gagal.', 500, false);
    }

    /**
     * @return list<array{keys: list<string>, clicks: int, impressions: int, ctr: float, position: ?float}>
     */
    private function normalizeRows(mixed $rawRows): array
    {
        if (! is_array($rawRows)) {
            return [];
        }

        $normalized = [];
        foreach ($rawRows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $keys = isset($row['keys']) && is_array($row['keys'])
                ? array_values(array_map(static fn (mixed $k): string => (string) $k, $row['keys']))
                : [];

            $normalized[] = [
                'keys' => $keys,
                'clicks' => (int) round((float) ($row['clicks'] ?? 0)),
                'impressions' => (int) round((float) ($row['impressions'] ?? 0)),
                'ctr' => (float) ($row['ctr'] ?? 0.0),
                'position' => isset($row['position']) ? (float) $row['position'] : null,
            ];
        }

        return $normalized;
    }
}
