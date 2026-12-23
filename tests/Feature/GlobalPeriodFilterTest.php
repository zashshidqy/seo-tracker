<?php

namespace Tests\Feature;

use App\Enums\GscDimensionPreset;
use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\GscConnection;
use App\Models\KeywordTrackingConfiguration;
use App\Models\ManagedKeyword;
use App\Models\SerpRankSnapshot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GlobalPeriodFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_gsc_performance_queries_exact_date_ranges_across_all_presets_without_mixing_periods(): void
    {
        Cache::flush();

        $staff = User::factory()->create([
            'role' => UserRole::SeoStaff,
            'is_active' => true,
        ]);

        GscConnection::factory()->create([
            'user_id' => $staff->id,
            'property_url' => 'https://asatechid.com/',
        ]);

        $todayPt = CarbonImmutable::now('America/Los_Angeles')->startOfDay();
        $weekStart = $todayPt->subDays(6)->toDateString();
        $threeMonthStart = $todayPt->subMonthsNoOverflow(3)->toDateString();
        $todayStr = $todayPt->toDateString();
        $delayedDate = $todayPt->subDays(2)->toDateString();

        Http::fake(function (HttpClientRequest $request) use ($weekStart, $threeMonthStart, $delayedDate) {
            $body = $request->data();
            $dims = $body['dimensions'] ?? [];
            $start = $body['startDate'] ?? '';

            if ($start === $weekStart) {
                if ($dims === ['date']) {
                    return Http::response([
                        'rows' => [
                            ['keys' => [$delayedDate], 'clicks' => 12, 'impressions' => 240, 'ctr' => 0.05, 'position' => 4.2],
                        ],
                    ], 200);
                }

                return Http::response([
                    'rows' => [
                        ['keys' => ['keyword-mingguan-unik'], 'clicks' => 12, 'impressions' => 240, 'ctr' => 0.05, 'position' => 4.2],
                    ],
                ], 200);
            }

            if ($start === $threeMonthStart) {
                if ($dims === ['date']) {
                    return Http::response([
                        'rows' => [
                            ['keys' => [$delayedDate], 'clicks' => 95, 'impressions' => 1900, 'ctr' => 0.05, 'position' => 7.8],
                        ],
                    ], 200);
                }

                return Http::response([
                    'rows' => [
                        ['keys' => ['keyword-tiga-bulan-unik'], 'clicks' => 95, 'impressions' => 1900, 'ctr' => 0.05, 'position' => 7.8],
                    ],
                ], 200);
            }

            return Http::response(['rows' => []], 200);
        });

        // 1. Select 1 Minggu (7d) -> sends exact 7-day range to GSC API + shows delay notice & latest date
        $weekResp = $this->actingAs($staff)->get(route('performance.index', [
            'preset' => GscDimensionPreset::QueryPerformance->value,
            'period' => '7d',
        ]));

        $weekResp->assertOk()
            ->assertSee('1 Minggu')
            ->assertSee('1 Bulan')
            ->assertSee('3 Bulan')
            ->assertSee('6 Bulan')
            ->assertSee('1 Tahun')
            ->assertSee('Kustom')
            ->assertSee('keyword-mingguan-unik')
            ->assertDontSee('keyword-tiga-bulan-unik')
            ->assertSee('Data Google Search Console dapat mengalami keterlambatan pembaruan')
            ->assertSee($delayedDate);

        // 2. Switch to 3 Bulan (3m) -> sends exact 3-month range, ZERO bleed from 7d period!
        $threeMonthResp = $this->actingAs($staff)->get(route('performance.index', [
            'preset' => GscDimensionPreset::QueryPerformance->value,
            'period' => '3m',
        ]));

        $threeMonthResp->assertOk()
            ->assertSee('keyword-tiga-bulan-unik')
            ->assertDontSee('keyword-mingguan-unik');

        // 3. Switch to 1 Tahun (1y) with empty rows -> honest empty state, NO dummy values
        $yearResp = $this->actingAs($staff)->get(route('performance.index', [
            'preset' => GscDimensionPreset::QueryPerformance->value,
            'period' => '1y',
        ]));

        $yearResp->assertOk()
            ->assertSee('Google Search Console Mengembalikan 0 Baris')
            ->assertDontSee('keyword-tiga-bulan-unik');

        // Verify exact dates were actually sent in GSC API payloads
        Http::assertSent(fn (HttpClientRequest $req): bool => ($req->data()['startDate'] ?? '') === $weekStart && ($req->data()['endDate'] ?? '') === $todayStr);
        Http::assertSent(fn (HttpClientRequest $req): bool => ($req->data()['startDate'] ?? '') === $threeMonthStart && ($req->data()['endDate'] ?? '') === $todayStr);
    }

    public function test_gsc_performance_blocks_invalid_custom_dates_and_handles_api_error_without_stale_data(): void
    {
        Cache::flush();

        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);
        GscConnection::factory()->create([
            'user_id' => $staff->id,
            'property_url' => 'https://asatechid.com/',
        ]);

        Http::fake([
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response(
                ['error' => ['message' => 'Internal server error']],
                500
            ),
        ]);

        // Future custom date must NOT trigger any GSC API request!
        $futureDate = CarbonImmutable::now('America/Los_Angeles')->addDays(5)->toDateString();
        $todayStr = CarbonImmutable::now('America/Los_Angeles')->toDateString();

        $this->actingAs($staff)
            ->get(route('performance.index', [
                'period' => 'custom',
                'start_date' => $todayStr,
                'end_date' => $futureDate,
            ]))
            ->assertOk()
            ->assertSee('Tanggal masa depan tidak diperbolehkan');

        Http::assertNothingSent();

        // Valid custom date with failing GSC API returns explicit api_error state
        $validStart = CarbonImmutable::now('America/Los_Angeles')->subDays(10)->toDateString();
        $validEnd = CarbonImmutable::now('America/Los_Angeles')->subDays(3)->toDateString();

        $this->actingAs($staff)
            ->get(route('performance.index', [
                'period' => 'custom',
                'start_date' => $validStart,
                'end_date' => $validEnd,
            ]))
            ->assertOk()
            ->assertSee('Gagal Memuat Data dari Google Search Console API');
    }

    public function test_ranking_monitor_uses_identical_period_filter_and_strictly_isolates_snapshots_by_date_range(): void
    {
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $article = Article::factory()->create([
            'title' => 'Panduan Kamera CCTV',
            'normalized_url' => 'https://asatechid.com/panduan-kamera-cctv',
            'wp_post_type' => 'post',
            'wp_post_status' => 'publish',
            'is_active' => true,
        ]);

        $keyword = ManagedKeyword::query()->create([
            'keyword' => 'kamera cctv kantor',
            'keyword_hash' => ManagedKeyword::hashKeyword('kamera cctv kantor'),
            'active_uniqueness_key' => ManagedKeyword::buildActiveUniquenessKey(ManagedKeyword::hashKeyword('kamera cctv kantor')),
            'article_id' => $article->id,
            'target_url' => $article->normalized_url,
            'country_code' => 'ID',
            'location_name' => 'Indonesia (Nationwide)',
            'language_code' => 'id',
            'search_depth' => 30,
            'is_active' => true,
            'created_by' => $staff->id,
            'updated_by' => $staff->id,
        ]);

        $desktopConfig = KeywordTrackingConfiguration::query()->create([
            'managed_keyword_id' => $keyword->id,
            'search_engine' => 'google',
            'country_code' => 'ID',
            'location_name' => 'Indonesia (Nationwide)',
            'language_code' => 'id',
            'device' => SerpDevice::Desktop->value,
            'search_depth' => 30,
            'is_active' => true,
        ]);

        // Snapshot from 50 days ago (rank #19) — OUTSIDE 1 Minggu & 1 Bulan, INSIDE 3 Bulan!
        SerpRankSnapshot::query()->create([
            'managed_keyword_id' => $keyword->id,
            'tracking_configuration_id' => $desktopConfig->id,
            'recorded_by' => $staff->id,
            'snapshot_key' => 'old-50d-desktop',
            'provider' => 'test_serp',
            'source_type' => 'serp_api',
            'country_code' => 'ID',
            'location_name' => 'Indonesia (Nationwide)',
            'language_code' => 'id',
            'device' => SerpDevice::Desktop->value,
            'search_depth' => 30,
            'checked_at' => now()->subDays(50),
            'status' => SerpCheckStatus::Found->value,
            'domain_rank' => 19,
            'target_url' => $article->normalized_url,
            'target_url_rank' => 19,
            'target_url_found' => true,
            'best_url' => $article->normalized_url,
            'total_organic_results_checked' => 30,
        ]);

        // Under 1 Bulan (default) -> 50-day-old snapshot #19 MUST NOT appear!
        $this->actingAs($staff)
            ->get(route('ranking-monitor.show', ['managedKeyword' => $keyword, 'period' => '1m']))
            ->assertOk()
            ->assertSee('1 Minggu')
            ->assertSee('1 Bulan')
            ->assertSee('3 Bulan')
            ->assertSee('6 Bulan')
            ->assertSee('1 Tahun')
            ->assertSee('Kustom')
            ->assertDontSee('#19');

        // Under 3 Bulan (3m) -> 50-day-old snapshot #19 APPEARS accurately!
        $this->actingAs($staff)
            ->get(route('ranking-monitor.show', ['managedKeyword' => $keyword, 'period' => '3m']))
            ->assertOk()
            ->assertSee('#19');

        // Under Kustom covering 60..40 days ago -> #19 APPEARS!
        $customStart = now()->subDays(60)->toDateString();
        $customEnd = now()->subDays(40)->toDateString();
        $this->actingAs($staff)
            ->get(route('ranking-monitor.index', [
                'device' => 'desktop',
                'period' => 'custom',
                'start_date' => $customStart,
                'end_date' => $customEnd,
            ]))
            ->assertOk()
            ->assertSee('#19');

        // Future custom date rejected cleanly on Ranking Monitor too!
        $this->actingAs($staff)
            ->get(route('ranking-monitor.index', [
                'period' => 'custom',
                'start_date' => now()->toDateString(),
                'end_date' => now()->addDays(3)->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('Tanggal masa depan tidak diperbolehkan');
    }
}
