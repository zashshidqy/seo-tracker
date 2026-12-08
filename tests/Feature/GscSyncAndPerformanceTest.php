<?php

namespace Tests\Feature;

use App\Enums\GscDataState;
use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Enums\SyncStatus;
use App\Jobs\SyncGscPerformanceJob;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\User;
use App\Services\Google\SearchConsole\GscPerformanceQueryService;
use App\Services\Google\SearchConsole\GscSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GscSyncAndPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_tc019_idempotent_resync_updates_metrics_without_duplicate_rows_and_uses_official_type_field(): void
    {
        $connection = GscConnection::factory()->create([
            'property_url' => 'sc-domain:demo.example.test',
        ]);

        Http::fake([
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::sequence()
                ->push([
                    'rows' => [
                        [
                            'keys' => ['https://demo.example.test/artikel-a'],
                            'clicks' => 10,
                            'impressions' => 200,
                            'ctr' => 0.05,
                            'position' => 6.4,
                        ],
                        [
                            'keys' => ['https://demo.example.test/artikel-b'],
                            'clicks' => 25,
                            'impressions' => 500,
                            'ctr' => 0.05,
                            'position' => 3.2,
                        ],
                    ],
                ], 200)
                ->push([
                    'rows' => [
                        [
                            'keys' => ['https://demo.example.test/artikel-a'],
                            'clicks' => 18,
                            'impressions' => 300,
                            'ctr' => 0.06,
                            'position' => 5.1,
                        ],
                        [
                            'keys' => ['https://demo.example.test/artikel-b'],
                            'clicks' => 25,
                            'impressions' => 500,
                            'ctr' => 0.05,
                            'position' => 3.2,
                        ],
                    ],
                ], 200),
        ]);

        $syncService = app(GscSyncService::class);

        $firstRun = $syncService->requestSync(
            connection: $connection,
            reportType: GscReportType::Web,
            preset: GscDimensionPreset::PagePerformance,
            startDate: '2026-03-01',
            endDate: '2026-03-28',
            dataState: GscDataState::Final,
            runSync: true,
        );

        $this->assertSame(SyncStatus::Completed, $firstRun->status);
        $this->assertSame(2, $firstRun->rows_received);
        $this->assertSame(2, GscPerformanceRow::query()->count());

        $secondRun = $syncService->requestSync(
            connection: $connection,
            reportType: GscReportType::Web,
            preset: GscDimensionPreset::PagePerformance,
            startDate: '2026-03-01',
            endDate: '2026-03-28',
            dataState: GscDataState::Final,
            runSync: true,
        );

        $this->assertSame(SyncStatus::Completed, $secondRun->status);
        $this->assertSame(2, $secondRun->rows_received);
        // Zero duplicate rows created on re-sync for the same logical key
        $this->assertSame(2, GscPerformanceRow::query()->count());

        $updatedRow = GscPerformanceRow::query()
            ->where('dimensions', 'like', '%artikel-a%')
            ->firstOrFail();

        $this->assertSame(18, $updatedRow->clicks);
        $this->assertSame(300, $updatedRow->impressions);
        $this->assertSame($secondRun->id, $updatedRow->sync_run_id);

        Http::assertSent(function (HttpClientRequest $request): bool {
            $body = $request->data();

            return ($body['type'] ?? null) === 'web'
                && ! array_key_exists('searchType', $body)
                && ($body['dimensions'] ?? null) === ['page']
                && ($body['startDate'] ?? null) === '2026-03-01'
                && ($body['endDate'] ?? null) === '2026-03-28';
        });
    }

    public function test_tc020_empty_api_response_completes_cleanly_and_renders_honest_empty_state(): void
    {
        $admin = User::factory()->admin()->create();
        $connection = GscConnection::factory()->create([
            'user_id' => $admin->id,
            'property_url' => 'sc-domain:demo.example.test',
        ]);

        Http::fake([
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response([
                'responseAggregationType' => 'byPage',
            ], 200),
        ]);

        $syncService = app(GscSyncService::class);
        $run = $syncService->requestSync(
            connection: $connection,
            reportType: GscReportType::Web,
            preset: GscDimensionPreset::PagePerformance,
            startDate: '2026-03-01',
            endDate: '2026-03-28',
            runSync: true,
        );

        $this->assertSame(SyncStatus::Completed, $run->status);
        $this->assertSame(0, $run->rows_received);
        $this->assertSame(0, GscPerformanceRow::query()->count());

        $response = $this->actingAs($admin)->get(route('performance.index', [
            'preset' => GscDimensionPreset::PagePerformance->value,
            'report_type' => GscReportType::Web->value,
        ]));

        $response->assertOk();
        $response->assertSee('Google Search Console Mengembalikan 0 Baris');
        $response->assertDontSee('Total Clicks');
    }

    public function test_tc021_transient_429_and_500_retry_with_bounded_backoff_and_recover(): void
    {
        $connection = GscConnection::factory()->create([
            'property_url' => 'sc-domain:demo.example.test',
        ]);

        // Recover on 3rd attempt after 429 and 500
        Http::fake([
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::sequence()
                ->push(['error' => ['message' => 'Rate limit exceeded']], 429)
                ->push(['error' => ['message' => 'Backend error']], 500)
                ->push([
                    'rows' => [
                        [
                            'keys' => ['2026-03-20'],
                            'clicks' => 42,
                            'impressions' => 840,
                            'ctr' => 0.05,
                            'position' => 4.2,
                        ],
                    ],
                ], 200),
        ]);

        $run = GscSyncRun::query()->create([
            'connection_id' => $connection->id,
            'property_url' => $connection->property_url,
            'report_type' => GscReportType::Web,
            'start_date' => '2026-03-01',
            'end_date' => '2026-03-28',
            'dimension_schema' => ['date'],
            'data_state' => GscDataState::Final,
            'status' => SyncStatus::Queued,
            'rows_received' => 0,
        ]);

        $executed = app(GscSyncService::class)->execute($run, baseBackoffMs: 0);

        $this->assertSame(SyncStatus::Completed, $executed->status);
        $this->assertSame(1, $executed->rows_received);
        Http::assertSentCount(3);
    }

    public function test_tc021_persistent_429_fails_cleanly_after_max_retries(): void
    {
        $connection = GscConnection::factory()->create([
            'property_url' => 'sc-domain:demo.example.test',
        ]);

        Http::fake([
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response(
                ['error' => ['message' => 'Quota exceeded']],
                429
            ),
        ]);

        $failedRun = GscSyncRun::query()->create([
            'connection_id' => $connection->id,
            'property_url' => $connection->property_url,
            'report_type' => GscReportType::Web,
            'start_date' => '2026-03-01',
            'end_date' => '2026-03-28',
            'dimension_schema' => ['page'],
            'data_state' => GscDataState::Final,
            'status' => SyncStatus::Queued,
            'rows_received' => 0,
        ]);

        $executedFail = app(GscSyncService::class)->execute($failedRun, baseBackoffMs: 0);

        $this->assertSame(SyncStatus::Failed, $executedFail->status);
        $this->assertSame('GSC_RATE_LIMITED', $executedFail->error_code);
        Http::assertSentCount(3);
    }

    public function test_tc022_permission_denied_403_fails_immediately_without_retry(): void
    {
        $admin = User::factory()->admin()->create();
        $connection = GscConnection::factory()->create([
            'user_id' => $admin->id,
            'property_url' => 'sc-domain:demo.example.test',
        ]);

        Http::fake([
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response(
                ['error' => ['message' => 'User does not have sufficient permission for site']],
                403
            ),
        ]);

        $run = GscSyncRun::query()->create([
            'connection_id' => $connection->id,
            'property_url' => $connection->property_url,
            'report_type' => GscReportType::Web,
            'start_date' => '2026-03-01',
            'end_date' => '2026-03-28',
            'dimension_schema' => ['page'],
            'data_state' => GscDataState::Final,
            'status' => SyncStatus::Queued,
            'rows_received' => 0,
        ]);

        $executed = app(GscSyncService::class)->execute($run, baseBackoffMs: 0);

        $this->assertSame(SyncStatus::Failed, $executed->status);
        $this->assertSame('GSC_PERMISSION_DENIED', $executed->error_code);
        Http::assertSentCount(1);

        $response = $this->actingAs($admin)->get(route('performance.index'));
        $response->assertOk();
        $response->assertSee('Sinkronisasi GSC Terakhir Gagal');
        $response->assertSee('GSC_PERMISSION_DENIED');
    }

    public function test_tc023_aggregate_ctr_weighted_position_and_dimension_isolation(): void
    {
        $connection = GscConnection::factory()->create([
            'property_url' => 'sc-domain:demo.example.test',
        ]);

        // Page preset:
        // Row 1: clicks=100, impressions=1000 (CTR 10%), position=2.0
        // Row 2: clicks=0, impressions=100 (CTR 0%), position=20.0
        // Naive average CTR = 5.00% (WRONG)
        // True aggregate CTR = 100 / 1100 = 9.09% (RIGHT)
        // Impression-weighted avg position = (2.0*1000 + 20.0*100) / 1100 = 4000 / 1100 = 3.64
        Http::fake([
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::sequence()
                ->push([
                    'rows' => [
                        [
                            'keys' => ['https://demo.example.test/page-1'],
                            'clicks' => 100,
                            'impressions' => 1000,
                            'ctr' => 0.10,
                            'position' => 2.0,
                        ],
                        [
                            'keys' => ['https://demo.example.test/page-2'],
                            'clicks' => 0,
                            'impressions' => 100,
                            'ctr' => 0.0,
                            'position' => 20.0,
                        ],
                    ],
                ], 200)
                ->push([
                    'rows' => [
                        [
                            'keys' => ['seo audit checklist'],
                            'clicks' => 50,
                            'impressions' => 500,
                            'ctr' => 0.10,
                            'position' => 1.5,
                        ],
                    ],
                ], 200),
        ]);

        $syncService = app(GscSyncService::class);
        $syncService->requestSync(
            connection: $connection,
            reportType: GscReportType::Web,
            preset: GscDimensionPreset::PagePerformance,
            startDate: '2026-03-01',
            endDate: '2026-03-28',
            runSync: true,
        );

        $syncService->requestSync(
            connection: $connection,
            reportType: GscReportType::Web,
            preset: GscDimensionPreset::QueryPerformance,
            startDate: '2026-03-01',
            endDate: '2026-03-28',
            runSync: true,
        );

        $queryService = app(GscPerformanceQueryService::class);

        $pageReport = $queryService->getReport(
            connection: $connection,
            preset: GscDimensionPreset::PagePerformance,
            reportType: GscReportType::Web,
        );

        $this->assertSame('available', $pageReport['state']);
        $this->assertSame(100, $pageReport['summary']['clicks']);
        $this->assertSame(1100, $pageReport['summary']['impressions']);
        $this->assertSame(9.09, $pageReport['summary']['ctr_pct']);
        $this->assertSame(3.64, $pageReport['summary']['avg_position']);
        $this->assertSame(2, $pageReport['rows']->total());

        $queryReport = $queryService->getReport(
            connection: $connection,
            preset: GscDimensionPreset::QueryPerformance,
            reportType: GscReportType::Web,
        );

        $this->assertSame('available', $queryReport['state']);
        $this->assertSame(50, $queryReport['summary']['clicks']);
        $this->assertSame(500, $queryReport['summary']['impressions']);
        $this->assertSame(10.0, $queryReport['summary']['ctr_pct']);
        $this->assertSame(1.5, $queryReport['summary']['avg_position']);
        $this->assertSame(1, $queryReport['rows']->total());
    }

    public function test_pagination_fetches_multiple_pages_using_start_row(): void
    {
        $connection = GscConnection::factory()->create([
            'property_url' => 'sc-domain:demo.example.test',
        ]);

        Http::fake([
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::sequence()
                ->push([
                    'rows' => [
                        ['keys' => ['query-1'], 'clicks' => 10, 'impressions' => 100, 'ctr' => 0.1, 'position' => 2.0],
                        ['keys' => ['query-2'], 'clicks' => 8, 'impressions' => 90, 'ctr' => 0.0889, 'position' => 3.0],
                    ],
                ], 200)
                ->push([
                    'rows' => [
                        ['keys' => ['query-3'], 'clicks' => 5, 'impressions' => 50, 'ctr' => 0.1, 'position' => 4.0],
                    ],
                ], 200),
        ]);

        $run = GscSyncRun::query()->create([
            'connection_id' => $connection->id,
            'property_url' => $connection->property_url,
            'report_type' => GscReportType::Web,
            'start_date' => '2026-03-01',
            'end_date' => '2026-03-28',
            'dimension_schema' => ['query'],
            'data_state' => GscDataState::Final,
            'status' => SyncStatus::Queued,
            'rows_received' => 0,
        ]);

        $executed = app(GscSyncService::class)->execute($run, rowLimit: 2, baseBackoffMs: 0);

        $this->assertSame(SyncStatus::Completed, $executed->status);
        $this->assertSame(3, $executed->rows_received);
        $this->assertSame(3, GscPerformanceRow::query()->count());
        Http::assertSentCount(2);

        $sentStartRows = collect(Http::recorded())
            ->map(fn (array $pair): mixed => $pair[0]->data()['startRow'] ?? null)
            ->all();

        $this->assertSame([0, 2], $sentStartRows);
    }

    public function test_rbac_and_queue_dispatch_for_performance_and_sync_endpoints(): void
    {
        Queue::fake();

        $management = User::factory()->management()->create();
        $seoStaff = User::factory()->seoStaff()->create();

        GscConnection::factory()->create([
            'property_url' => 'sc-domain:demo.example.test',
        ]);

        // Management can view /performance and /google/sync-runs
        $this->actingAs($management)
            ->get(route('performance.index'))
            ->assertOk()
            ->assertSee('Belum Ada Data Sinkronisasi untuk Filter Ini');

        $this->actingAs($management)
            ->get(route('google.sync-runs.index'))
            ->assertOk();

        // Management cannot trigger sync
        $this->actingAs($management)
            ->post(route('google.sync'), [
                'start_date' => '2026-03-01',
                'end_date' => '2026-03-28',
                'report_type' => 'web',
                'dimension_preset' => 'page_performance',
                'run_mode' => 'queue',
            ])
            ->assertForbidden();

        Queue::assertNothingPushed();

        // SEO Staff can trigger queued sync
        $this->actingAs($seoStaff)
            ->post(route('google.sync'), [
                'start_date' => '2026-03-01',
                'end_date' => '2026-03-28',
                'report_type' => 'web',
                'dimension_preset' => 'daily_overview',
                'data_state' => 'final',
                'run_mode' => 'queue',
            ])
            ->assertRedirect(route('google.sync-runs.index'));

        Queue::assertPushed(SyncGscPerformanceJob::class, 1);
        $this->assertDatabaseHas('gsc_sync_runs', [
            'property_url' => 'sc-domain:demo.example.test',
            'status' => 'queued',
        ]);
    }

    public function test_dashboard_renders_daily_chart_and_disconnected_state_honestly(): void
    {
        $admin = User::factory()->admin()->create();

        // Disconnected state
        $this->actingAs($admin)
            ->get(route('performance.index'))
            ->assertOk()
            ->assertSee('Google Search Console Belum Terhubung');

        $connection = GscConnection::factory()->create([
            'user_id' => $admin->id,
            'property_url' => 'sc-domain:demo.example.test',
        ]);

        Http::fake([
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response([
                'rows' => [
                    ['keys' => ['2026-03-20'], 'clicks' => 15, 'impressions' => 300, 'ctr' => 0.05, 'position' => 4.5],
                    ['keys' => ['2026-03-21'], 'clicks' => 25, 'impressions' => 500, 'ctr' => 0.05, 'position' => 3.8],
                ],
            ], 200),
        ]);

        app(GscSyncService::class)->requestSync(
            connection: $connection,
            reportType: GscReportType::Web,
            preset: GscDimensionPreset::DailyOverview,
            startDate: '2026-03-20',
            endDate: '2026-03-21',
            runSync: true,
        );

        $response = $this->actingAs($admin)->get(route('performance.index', [
            'preset' => GscDimensionPreset::DailyOverview->value,
        ]));

        $response->assertOk();
        $response->assertSee('Tren Harian Clicks &amp; Impressions', false);
        $response->assertSee('data-gsc-trend-chart=', false);
        $response->assertSee('2026-03-20');
        $response->assertSee('2026-03-21');
        $response->assertSee('5.00%');
    }

    public function test_performance_page_filters_device_country_dates_pagination_bootstrap5_and_pending_banner(): void
    {
        $admin = User::factory()->admin()->create();
        $connection = GscConnection::factory()->create([
            'user_id' => $admin->id,
            'property_url' => 'sc-domain:demo.example.test',
        ]);

        // 1. Sync 25 pages to verify Bootstrap 5 pagination (>20 per page) + Top-10 bar chart fallback
        $pageRows = [];
        for ($i = 1; $i <= 25; $i++) {
            $pageRows[] = [
                'keys' => ["https://demo.example.test/artikel-{$i}"],
                'clicks' => 30 - $i,
                'impressions' => 300,
                'ctr' => (30 - $i) / 300,
                'position' => 3.0 + ($i * 0.1),
            ];
        }

        Http::fake([
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::sequence()
                ->push(['rows' => $pageRows], 200)
                ->push([
                    'rows' => [
                        ['keys' => ['https://demo.example.test/home', 'MOBILE'], 'clicks' => 40, 'impressions' => 400, 'ctr' => 0.10, 'position' => 2.5],
                        ['keys' => ['https://demo.example.test/home', 'DESKTOP'], 'clicks' => 10, 'impressions' => 100, 'ctr' => 0.10, 'position' => 4.0],
                    ],
                ], 200)
                ->push([
                    'rows' => [
                        ['keys' => ['idn'], 'clicks' => 80, 'impressions' => 800, 'ctr' => 0.10, 'position' => 2.1],
                        ['keys' => ['usa'], 'clicks' => 5, 'impressions' => 100, 'ctr' => 0.05, 'position' => 9.0],
                    ],
                ], 200),
        ]);

        $syncService = app(GscSyncService::class);
        $syncService->requestSync($connection, GscReportType::Web, GscDimensionPreset::PagePerformance, '2026-03-01', '2026-03-28', runSync: true);
        $syncService->requestSync($connection, GscReportType::Web, GscDimensionPreset::PageByDevice, '2026-03-01', '2026-03-28', runSync: true);
        $syncService->requestSync($connection, GscReportType::Web, GscDimensionPreset::CountryPerformance, '2026-03-01', '2026-03-28', runSync: true);

        // Page 1 renders Bootstrap 5 pagination (class="pagination") + Top-10 bar chart + overlapping date filter
        $page1 = $this->actingAs($admin)->get(route('performance.index', [
            'preset' => 'page_performance',
            'start_date' => '2026-03-10',
            'end_date' => '2026-03-20',
        ]));
        $page1->assertOk();
        $page1->assertSee('class="pagination"', false);
        $page1->assertSee('Top 10 Clicks &amp; Impressions', false);
        $page1->assertSee('https://demo.example.test/artikel-1');

        // Page 2 renders remaining 5 rows
        $page2 = $this->actingAs($admin)->get(route('performance.index', [
            'preset' => 'page_performance',
            'page' => 2,
        ]));
        $page2->assertOk();
        $page2->assertSee('https://demo.example.test/artikel-25');

        // Invalid date range (start > end) shows honest warning without crashing
        $badDates = $this->actingAs($admin)->get(route('performance.index', [
            'preset' => 'page_performance',
            'start_date' => '2026-03-28',
            'end_date' => '2026-03-01',
        ]));
        $badDates->assertOk();
        $badDates->assertSee('Filter Tanggal Tidak Valid');

        // Device filter isolates MOBILE from DESKTOP and recomputes summary strictly for MOBILE
        $mobileOnly = $this->actingAs($admin)->get(route('performance.index', [
            'preset' => 'page_by_device',
            'device' => 'MOBILE',
        ]));
        $mobileOnly->assertOk();
        $mobileOnly->assertSee('MOBILE');
        $mobileOnly->assertSee('40');
        $mobileOnly->assertDontSee('>DESKTOP<', false);

        // Country search filter works cleanly
        $countryFilter = $this->actingAs($admin)->get(route('performance.index', [
            'preset' => 'country_performance',
            'q' => 'idn',
        ]));
        $countryFilter->assertOk();
        $countryFilter->assertSee('idn');
        $countryFilter->assertDontSee('>usa<', false);

        // Queuing a new sync while completed data exists shows non-blocking pending banner without hiding data
        GscSyncRun::query()->create([
            'connection_id' => $connection->id,
            'property_url' => (string) $connection->property_url,
            'report_type' => GscReportType::Web,
            'start_date' => '2026-03-01',
            'end_date' => '2026-03-28',
            'dimension_schema' => ['page'],
            'status' => SyncStatus::Queued,
            'rows_received' => 0,
        ]);

        $withPending = $this->actingAs($admin)->get(route('performance.index', ['preset' => 'page_performance']));
        $withPending->assertOk();
        $withPending->assertSee('Sinkronisasi Baru Dalam Antrean');
        $withPending->assertSee('https://demo.example.test/artikel-1');
    }
}
