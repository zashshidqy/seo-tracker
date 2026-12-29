<?php

namespace App\Services\Google\SearchConsole;

use App\Enums\GscDataState;
use App\Enums\GscReportType;
use App\Enums\KeywordCategory;
use App\Enums\KeywordDataSource;
use App\Enums\SyncStatus;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\KeywordInventoryItem;
use App\Models\User;
use App\Models\Website;
use App\Services\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

class GscCsvImportService
{
    public const MAX_IMPORT_ROWS = 25000;

    /** @var array<string, list<string>> */
    private const DIMENSION_HEADER_ALIASES = [
        'query' => ['top queries', 'query', 'queries', 'kueri teratas', 'kueri', 'keyword'],
        'page' => ['top pages', 'page', 'pages', 'halaman teratas', 'halaman', 'url'],
        'country' => ['country', 'countries', 'negara'],
        'device' => ['device', 'devices', 'perangkat'],
        'search_appearance' => ['search appearance', 'tampilan penelusuran'],
    ];

    /** @var array<string, list<string>> */
    private const METRIC_HEADER_ALIASES = [
        'clicks' => ['clicks', 'klik'],
        'impressions' => ['impressions', 'tayangan'],
        'ctr' => ['ctr', 'rasio klik-tayang'],
        'position' => ['position', 'average position', 'posisi', 'posisi rata-rata'],
    ];

    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Validate and preview a Google Search Console CSV export without writing to database.
     *
     * @return array{
     *     ok: bool,
     *     error: ?string,
     *     dimension_schema: list<string>,
     *     report_label: string,
     *     total_rows: int,
     *     valid_rows: int,
     *     skipped_rows: int,
     *     preview_rows: list<array{dimensions: array<string, string>, clicks: int, impressions: int, ctr: float, position: ?float}>,
     *     rows: list<array{dimensions: array<string, string>, clicks: int, impressions: int, ctr: float, position: ?float}>,
     *     warnings: list<string>
     * }
     */
    public function preview(string $rawCsv): array
    {
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', $rawCsv) ?? $rawCsv;
        $clean = trim($clean);
        if ($clean === '') {
            return $this->errorPreview('File CSV kosong. Unggah file CSV hasil export resmi dari Google Search Console.');
        }

        $lines = preg_split('/\r\n|\r|\n/', $clean);
        if (! is_array($lines) || count($lines) < 2) {
            return $this->errorPreview('File CSV harus memiliki baris header dan minimal 1 baris data.');
        }

        $delimiter = $this->detectDelimiter($lines[0]);
        $headers = array_map(
            static fn (mixed $h): string => mb_strtolower(trim((string) $h), 'UTF-8'),
            str_getcsv($lines[0], $delimiter, '"', '\\')
        );

        $dimensionCols = [];
        foreach (self::DIMENSION_HEADER_ALIASES as $dimKey => $aliases) {
            foreach ($headers as $idx => $header) {
                if (in_array($header, $aliases, true)) {
                    $dimensionCols[$dimKey] = $idx;
                    break;
                }
            }
        }

        $metricCols = [];
        foreach (self::METRIC_HEADER_ALIASES as $metricKey => $aliases) {
            foreach ($headers as $idx => $header) {
                if (in_array($header, $aliases, true)) {
                    $metricCols[$metricKey] = $idx;
                    break;
                }
            }
        }

        if ($dimensionCols === []) {
            return $this->errorPreview('Kolom dimensi GSC tidak ditemukan (harus memuat minimal salah satu: Top queries, Top pages, Country, Device, atau Search appearance).');
        }

        if (! isset($metricCols['clicks']) || ! isset($metricCols['impressions'])) {
            return $this->errorPreview('Kolom metrik wajib GSC tidak lengkap (Clicks/Klik dan Impressions/Tayangan harus tersedia).');
        }

        $schema = array_keys($dimensionCols);
        $rows = [];
        $skipped = 0;
        $warnings = [];
        $seenKeyHashes = [];
        $duplicateCount = 0;

        $totalDataLines = count($lines) - 1;
        if ($totalDataLines > self::MAX_IMPORT_ROWS) {
            $warnings[] = 'Jumlah baris melebihi batas '.number_format(self::MAX_IMPORT_ROWS).'; hanya '.number_format(self::MAX_IMPORT_ROWS).' baris pertama yang diproses.';
        }

        for ($i = 1; $i < count($lines) && count($rows) < self::MAX_IMPORT_ROWS; $i++) {
            $line = trim($lines[$i]);
            if ($line === '') {
                continue;
            }

            $cols = str_getcsv($line, $delimiter, '"', '\\');
            $dimensions = [];
            $hasEmptyDimension = false;

            foreach ($dimensionCols as $dimKey => $colIndex) {
                $value = trim((string) ($cols[$colIndex] ?? ''));
                if ($value === '') {
                    $hasEmptyDimension = true;
                    break;
                }
                $dimensions[$dimKey] = $value;
            }

            if ($hasEmptyDimension) {
                $skipped++;

                continue;
            }

            $clicks = $this->parseInteger($cols[$metricCols['clicks']] ?? '0');
            $impressions = $this->parseInteger($cols[$metricCols['impressions']] ?? '0');

            if ($clicks === null || $impressions === null || $clicks < 0 || $impressions < 0) {
                $skipped++;

                continue;
            }

            $ctr = isset($metricCols['ctr'])
                ? $this->parseCtr($cols[$metricCols['ctr']] ?? '', $clicks, $impressions)
                : ($impressions > 0 ? round($clicks / $impressions, 6) : 0.0);

            $position = isset($metricCols['position'])
                ? $this->parseFloat($cols[$metricCols['position']] ?? null)
                : null;

            $dimHash = GscPerformanceRow::hashDimensions($schema, $dimensions);
            if (isset($seenKeyHashes[$dimHash])) {
                $duplicateCount++;

                continue;
            }
            $seenKeyHashes[$dimHash] = true;

            $rows[] = [
                'dimensions' => $dimensions,
                'clicks' => $clicks,
                'impressions' => $impressions,
                'ctr' => $ctr,
                'position' => $position,
            ];
        }

        if ($rows === []) {
            return $this->errorPreview('Tidak ada baris data valid yang dapat diimpor dari file CSV ini.');
        }

        if ($duplicateCount > 0) {
            $warnings[] = "{$duplicateCount} baris duplikat di dalam CSV otomatis dilewati.";
        }
        if ($skipped > 0) {
            $warnings[] = "{$skipped} baris dengan format tidak lengkap dilewati.";
        }

        return [
            'ok' => true,
            'error' => null,
            'dimension_schema' => $schema,
            'report_label' => $this->describeSchema($schema),
            'total_rows' => $totalDataLines,
            'valid_rows' => count($rows),
            'skipped_rows' => $skipped + $duplicateCount,
            'preview_rows' => array_slice($rows, 0, 10),
            'rows' => $rows,
            'warnings' => $warnings,
        ];
    }

    /**
     * Persist validated GSC CSV rows with explicit manual import labeling and deduplication.
     * Never treats old CSV data as live automatic API data.
     *
     * @return array{ok: bool, message: string, sync_run: ?GscSyncRun, rows_imported: int, keywords_updated: int}
     */
    public function import(
        Website $website,
        User $actor,
        string $rawCsv,
        string $startDate,
        string $endDate,
        ?string $ipAddress = null,
    ): array {
        $preview = $this->preview($rawCsv);
        if (! $preview['ok']) {
            return [
                'ok' => false,
                'message' => (string) ($preview['error'] ?? 'Format CSV tidak valid.'),
                'sync_run' => null,
                'rows_imported' => 0,
                'keywords_updated' => 0,
            ];
        }

        try {
            $start = CarbonImmutable::parse($startDate)->startOfDay();
            $end = CarbonImmutable::parse($endDate)->startOfDay();
        } catch (Throwable) {
            return [
                'ok' => false,
                'message' => 'Format rentang tanggal CSV tidak valid.',
                'sync_run' => null,
                'rows_imported' => 0,
                'keywords_updated' => 0,
            ];
        }

        if ($start->greaterThan($end)) {
            return [
                'ok' => false,
                'message' => 'Tanggal mulai tidak boleh lebih besar dari tanggal akhir.',
                'sync_run' => null,
                'rows_imported' => 0,
                'keywords_updated' => 0,
            ];
        }

        $propertyUrl = $website->suggestedGscPropertyUrl();
        $schema = $preview['dimension_schema'];
        $startStr = $start->toDateString();
        $endStr = $end->toDateString();
        $keywordsUpdated = 0;

        $syncRun = DB::transaction(function () use (
            $website,
            $actor,
            $propertyUrl,
            $schema,
            $startStr,
            $endStr,
            $preview,
            &$keywordsUpdated
        ): GscSyncRun {
            $connection = GscConnection::query()->firstOrCreate(
                [
                    'website_id' => $website->id,
                    'auth_mode' => 'csv_import',
                    'disconnected_at' => null,
                ],
                [
                    'user_id' => $actor->id,
                    'google_subject' => 'manual-csv-import',
                    'property_url' => $propertyUrl,
                    'encrypted_token' => [],
                    'connected_at' => now(),
                ]
            );

            $syncRun = GscSyncRun::query()->create([
                'website_id' => $website->id,
                'connection_id' => $connection->id,
                'property_url' => $propertyUrl,
                'report_type' => GscReportType::Web,
                'start_date' => $startStr,
                'end_date' => $endStr,
                'dimension_schema' => $schema,
                'data_state' => GscDataState::Final,
                'status' => SyncStatus::Completed,
                'source' => 'csv_import',
                'rows_received' => count($preview['rows']),
                'started_at' => now(),
                'completed_at' => now(),
            ]);

            $propertyHash = GscPerformanceRow::hashProperty($propertyUrl);
            $now = now();
            $schemaJson = json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $upsertRows = [];

            foreach ($preview['rows'] as $row) {
                $upsertRows[] = [
                    'connection_id' => $connection->id,
                    'sync_run_id' => $syncRun->id,
                    'property_url' => $propertyUrl,
                    'property_hash' => $propertyHash,
                    'report_type' => GscReportType::Web->value,
                    'start_date' => $startStr,
                    'end_date' => $endStr,
                    'dimension_schema' => $schemaJson,
                    'dimensions' => json_encode($row['dimensions'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'dimensions_hash' => GscPerformanceRow::hashDimensions($schema, $row['dimensions']),
                    'clicks' => $row['clicks'],
                    'impressions' => $row['impressions'],
                    'ctr' => $row['ctr'],
                    'position' => $row['position'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($upsertRows, 500) as $chunk) {
                GscPerformanceRow::query()->upsert(
                    $chunk,
                    ['connection_id', 'property_hash', 'report_type', 'start_date', 'end_date', 'dimensions_hash'],
                    ['sync_run_id', 'clicks', 'impressions', 'ctr', 'position', 'updated_at']
                );
            }

            // Populate Website Keyword Inventory with explicit Manual CSV source when query dimension exists
            if (in_array('query', $schema, true)) {
                foreach (array_slice($preview['rows'], 0, 1000) as $row) {
                    $kw = trim((string) ($row['dimensions']['query'] ?? ''));
                    if ($kw === '') {
                        continue;
                    }

                    $hash = KeywordInventoryItem::hashKeyword($kw);
                    $existing = KeywordInventoryItem::query()
                        ->where('website_id', $website->id)
                        ->where('keyword_hash', $hash)
                        ->first();

                    // Never overwrite newer period data with an older CSV import
                    if ($existing !== null && $existing->period_end !== null && $existing->period_end->toDateString() > $endStr) {
                        continue;
                    }

                    $payload = [
                        'keyword' => $kw,
                        'page_url' => $row['dimensions']['page'] ?? $existing?->page_url,
                        'data_source' => KeywordDataSource::CsvImport,
                        'previous_clicks' => $existing?->clicks,
                        'previous_impressions' => $existing?->impressions,
                        'previous_avg_position' => $existing?->avg_position,
                        'clicks' => $row['clicks'],
                        'impressions' => $row['impressions'],
                        'ctr' => $row['ctr'],
                        'avg_position' => $row['position'],
                        'period_start' => $startStr,
                        'period_end' => $endStr,
                        'last_synced_at' => now(),
                    ];

                    if ($existing !== null) {
                        $existing->update($payload);
                    } else {
                        KeywordInventoryItem::query()->create([
                            ...$payload,
                            'website_id' => $website->id,
                            'keyword_hash' => $hash,
                            'category' => KeywordCategory::Uncategorized,
                            'status' => 'active',
                            'created_by' => $actor->id,
                        ]);
                    }
                    $keywordsUpdated++;
                }
            }

            if ($website->gsc_connection_status === 'disconnected') {
                $website->update([
                    'gsc_auth_mode' => 'csv_import',
                    'gsc_connection_status' => 'manual_csv',
                ]);
            }

            return $syncRun;
        });

        $this->activityLogger->log(
            action: 'gsc.csv_imported',
            actor: $actor,
            subject: $website,
            metadata: [
                'sync_run_id' => $syncRun->id,
                'schema' => $schema,
                'start_date' => $startStr,
                'end_date' => $endStr,
                'rows_imported' => count($preview['rows']),
                'keywords_updated' => $keywordsUpdated,
            ],
            ipAddress: $ipAddress,
        );

        return [
            'ok' => true,
            'message' => 'Import manual CSV GSC selesai ('.$preview['report_label'].', periode '.$startStr.' s.d. '.$endStr.'): '.count($preview['rows']).' baris disimpan'.($keywordsUpdated > 0 ? ", {$keywordsUpdated} keyword diperbarui di Keyword Inventory." : '.'),
            'sync_run' => $syncRun,
            'rows_imported' => count($preview['rows']),
            'keywords_updated' => $keywordsUpdated,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function errorPreview(string $message): array
    {
        return [
            'ok' => false,
            'error' => $message,
            'dimension_schema' => [],
            'report_label' => 'Tidak dikenali',
            'total_rows' => 0,
            'valid_rows' => 0,
            'skipped_rows' => 0,
            'preview_rows' => [],
            'rows' => [],
            'warnings' => [],
        ];
    }

    private function detectDelimiter(string $headerLine): string
    {
        $commaCount = substr_count($headerLine, ',');
        $semicolonCount = substr_count($headerLine, ';');

        return $semicolonCount > $commaCount ? ';' : ',';
    }

    private function parseInteger(mixed $raw): ?int
    {
        $val = trim((string) $raw);
        if ($val === '') {
            return null;
        }
        $normalized = str_replace([',', ' '], '', $val);
        if (! is_numeric($normalized)) {
            return null;
        }

        return (int) round((float) $normalized);
    }

    private function parseFloat(mixed $raw): ?float
    {
        $val = trim((string) $raw);
        if ($val === '' || $val === '-' || $val === '—') {
            return null;
        }
        $normalized = str_replace([' ', '%'], '', $val);
        if (str_contains($normalized, ',') && ! str_contains($normalized, '.')) {
            $normalized = str_replace(',', '.', $normalized);
        } else {
            $normalized = str_replace(',', '', $normalized);
        }

        return is_numeric($normalized) ? round((float) $normalized, 2) : null;
    }

    private function parseCtr(mixed $raw, int $clicks, int $impressions): float
    {
        $val = trim((string) $raw);
        if ($val === '') {
            return $impressions > 0 ? round($clicks / $impressions, 6) : 0.0;
        }

        $isPercent = str_ends_with($val, '%');
        $num = $this->parseFloat($val);
        if ($num === null) {
            return $impressions > 0 ? round($clicks / $impressions, 6) : 0.0;
        }

        $ratio = ($isPercent || $num > 1.0) ? ($num / 100.0) : $num;

        return round(max(0.0, min(1.0, $ratio)), 6);
    }

    /**
     * @param  list<string>  $schema
     */
    private function describeSchema(array $schema): string
    {
        $labels = [
            'query' => 'Query Performance',
            'page' => 'Page Performance',
            'country' => 'Country',
            'device' => 'Device',
            'search_appearance' => 'Search Appearance',
        ];

        return implode(' + ', array_map(static fn (string $k): string => $labels[$k] ?? ucfirst($k), $schema));
    }
}
