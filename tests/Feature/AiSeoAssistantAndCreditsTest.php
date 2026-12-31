<?php

namespace Tests\Feature;

use App\Enums\AiAnalysisStatus;
use App\Enums\AiRequestType;
use App\Enums\AuditStatus;
use App\Enums\GscReportType;
use App\Enums\SyncStatus;
use App\Models\AiDailyQuota;
use App\Models\AiSeoAnalysis;
use App\Models\Article;
use App\Models\Audit;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\User;
use App\Services\Ai\AiQuotaExhaustedException;
use App\Services\Ai\AiQuotaService;
use App\Services\Ai\GeminiSeoAssistantService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiSeoAssistantAndCreditsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['seo.features.ai_assistant' => true]);
    }

    private function enableReadyAiConfig(int $dailyLimit = 5): void
    {
        config([
            'ai.enabled' => true,
            'ai.data_sharing_approved' => true,
            'ai.gemini.api_key' => 'synthetic-gemini-api-key-never-leak',
            'ai.gemini.model' => 'gemini-2.5-flash',
            'ai.quota.default_daily_credits' => $dailyLimit,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function fakeFullGeminiPayload(): array
    {
        $structured = [
            'keyword_suggestions' => [
                'primary_keyword' => 'cctv pabrik industri',
                'secondary_keywords' => [
                    'kamera cctv gudang',
                    'sistem keamanan pabrik',
                    'cctv area produksi',
                    'cctv outdoor pabrik',
                    'pemasangan cctv industri',
                ],
                'semantic_keywords' => ['pengawasan area kerja', 'ip camera industri', 'rekaman nvr'],
                'relevance_explanation' => 'Artikel fokus pada kebutuhan pemantauan keamanan di lingkungan pabrik.',
                'suggested_placement' => ['Judul H1', 'Paragraf pembuka', 'Subjudul H2 spesifikasi'],
                'supporting_topics' => ['Perawatan CCTV Industri', 'Memilih Kapasitas NVR'],
            ],
            'search_intent' => [
                'classification' => 'commercial',
                'explanation' => 'Pembaca sedang mengevaluasi solusi CCTV yang cocok untuk pabrik.',
                'suggested_content_angle' => 'Panduan perbandingan spesifikasi kamera untuk area pabrik.',
                'related_recommendations' => ['Tambahkan studi kasus pemasangan', 'Sertakan checklist evaluasi lokasi'],
            ],
            'meta_generator' => [
                'seo_titles' => [
                    'Panduan Memilih CCTV Pabrik untuk Pengawasan Area Industri',
                    'CCTV Pabrik: Kriteria Kamera untuk Gudang & Produksi',
                    'Solusi CCTV Pabrik Andal untuk Keamanan Area Industri',
                ],
                'meta_descriptions' => [
                    'Pelajari panduan memilih CCTV pabrik untuk pengawasan area industri, gudang, dan jalur produksi secara efektif.',
                    'Simak kriteria penting sistem CCTV pabrik termasuk ketahanan cuaca, resolusi, dan penempatan titik kamera.',
                    'Optimalkan pengawasan area industri dengan panduan lengkap pemilihan dan instalasi CCTV pabrik.',
                ],
            ],
            'content_optimization' => [
                'recommended_headings' => ['Kriteria CCTV untuk Area Produksi', 'Penentuan Titik Kamera Strategis'],
                'topical_gaps' => ['Integrasi penyimpanan NVR', 'Kebutuhan pencahayaan malam'],
                'recommended_structure' => ['Pendahuluan', 'Tantangan Area Industri', 'Jenis Kamera', 'Checklist Instalasi'],
                'supporting_topics' => ['CCTV Analog vs IP untuk Gudang'],
                'improvements' => ['Tambahkan tabel perbandingan indoor vs outdoor'],
            ],
        ];

        return [
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => json_encode($structured, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)],
                        ],
                    ],
                ],
            ],
            'usageMetadata' => [
                'promptTokenCount' => 1200,
                'candidatesTokenCount' => 450,
                'totalTokenCount' => 1650,
            ],
        ];
    }

    public function test_privacy_and_configuration_gates_block_provider_calls_and_never_deduct_credits(): void
    {
        Http::fake();
        $staff = User::factory()->seoStaff()->create();
        $article = Article::factory()->create(['title' => 'Artikel Uji Privasi']);

        // 1. AI disabled by default
        config(['ai.enabled' => false, 'ai.data_sharing_approved' => false, 'ai.gemini.api_key' => '']);
        $this->actingAs($staff)
            ->post(route('ai.assistant.analyze'), [
                'article_id' => $article->id,
                'request_type' => AiRequestType::FullAnalysis->value,
                'manual_excerpt' => 'Konten artikel contoh.',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        // 2. AI enabled but missing API key
        config(['ai.enabled' => true, 'ai.data_sharing_approved' => true, 'ai.gemini.api_key' => '']);
        $missingKeyResult = app(GeminiSeoAssistantService::class)->analyze(
            $article,
            $staff,
            AiRequestType::KeywordSuggestions,
            manualExcerpt: 'Konten artikel contoh.',
            baseBackoffMs: 0
        );
        $this->assertSame(AiAnalysisStatus::NotConfigured, $missingKeyResult->status);
        $this->assertSame('MISSING_API_KEY', $missingKeyResult->error_code);

        // 3. AI enabled + API key set, but AI_DATA_SHARING_APPROVED=false -> Consent Required
        config(['ai.enabled' => true, 'ai.data_sharing_approved' => false, 'ai.gemini.api_key' => 'key-123']);
        $consentPage = $this->actingAs($staff)->get(route('ai.assistant.index'));
        $consentPage->assertOk();
        $consentPage->assertSee('Consent Required');

        $consentResult = app(GeminiSeoAssistantService::class)->analyze(
            $article,
            $staff,
            AiRequestType::KeywordSuggestions,
            manualExcerpt: 'Konten artikel contoh.',
            baseBackoffMs: 0
        );
        $this->assertSame(AiAnalysisStatus::ConsentRequired, $consentResult->status);
        $this->assertSame('CONSENT_REQUIRED', $consentResult->error_code);

        Http::assertNothingSent();
        $this->assertSame(0, AiDailyQuota::query()->count());
        $this->assertSame(0, AiSeoAnalysis::query()->count());
    }

    public function test_valid_analysis_deducts_one_credit_cache_hit_deducts_zero_and_seo_score_remains_unchanged(): void
    {
        $this->enableReadyAiConfig(dailyLimit: 5);
        $staff = User::factory()->seoStaff()->create();
        $article = Article::factory()->create([
            'title' => 'CCTV Pabrik untuk Pengawasan Area Industri',
            'url' => 'https://demo.example.test/cctv-pabrik/',
        ]);
        $existingAudit = Audit::factory()->create([
            'article_id' => $article->id,
            'status' => AuditStatus::Completed,
            'seo_score' => 77.5,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent' => Http::response(
                $this->fakeFullGeminiPayload(),
                200
            ),
        ]);

        // 1. First uncached run -> deducts 1 credit, records tokens, persists immutable analysis
        $response = $this->actingAs($staff)->post(route('ai.assistant.analyze'), [
            'article_id' => $article->id,
            'request_type' => AiRequestType::FullAnalysis->value,
            'manual_excerpt' => 'Artikel tentang pemasangan CCTV pabrik untuk pengawasan gudang dan lini produksi.',
        ]);

        $analysis = AiSeoAnalysis::query()->firstOrFail();
        $response->assertRedirect(route('ai.assistant.index', [
            'article_id' => $article->id,
            'request_type' => AiRequestType::FullAnalysis->value,
            'analysis_id' => $analysis->id,
        ]));
        $response->assertSessionHas('status');

        $this->assertSame(AiAnalysisStatus::Completed, $analysis->status);
        $this->assertFalse($analysis->from_cache);
        $this->assertTrue($analysis->credit_consumed);
        $this->assertSame(1200, $analysis->input_tokens);
        $this->assertSame(450, $analysis->output_tokens);
        $this->assertSame(1650, $analysis->total_tokens);

        // Existing internal SEO Score is NEVER altered by AI
        $this->assertSame(77.5, (float) $existingAudit->fresh()->seo_score);

        // Render assistant page with result: shows all 4 sections, Laravel char lengths, and NEVER leaks API key
        $page = $this->actingAs($staff)->get(route('ai.assistant.index', ['analysis_id' => $analysis->id]));
        $page->assertOk();
        $page->assertSee('cctv pabrik industri');
        $page->assertSee('commercial');
        $page->assertSee('Panduan Memilih CCTV Pabrik untuk Pengawasan Area Industri');
        $page->assertSee('karakter (Laravel)');
        $page->assertSee('Kriteria CCTV untuk Area Produksi');
        $page->assertSee('4 / 5');
        $page->assertDontSee('synthetic-gemini-api-key-never-leak');

        // Activity log has zero API key leak
        $logRow = DB::table('activity_logs')->where('action', 'ai.analysis_completed')->first();
        $this->assertNotNull($logRow);
        $this->assertStringNotContainsString('synthetic-gemini-api-key-never-leak', (string) $logRow->metadata);

        // 2. Identical second request -> Cache HIT, 0 additional HTTP call, 0 credit deducted
        $second = app(GeminiSeoAssistantService::class)->analyze(
            $article,
            $staff,
            AiRequestType::FullAnalysis,
            manualExcerpt: 'Artikel tentang pemasangan CCTV pabrik untuk pengawasan gudang dan lini produksi.',
            baseBackoffMs: 0
        );

        $this->assertSame(AiAnalysisStatus::Completed, $second->status);
        $this->assertTrue($second->from_cache);
        $this->assertFalse($second->credit_consumed);
        $this->assertNotSame($analysis->id, $second->id); // History preserved without overwriting old snapshot
        Http::assertSentCount(1);

        $summary = app(AiQuotaService::class)->getUserDailySummary($staff);
        $this->assertSame(1, $summary['used_credits']);
        $this->assertSame(4, $summary['remaining_credits']);
        $this->assertSame(1, $summary['cache_hits']);
    }

    public function test_gsc_queries_are_only_sent_when_explicitly_opted_in(): void
    {
        $this->enableReadyAiConfig();
        $staff = User::factory()->seoStaff()->create();
        $article = Article::factory()->create(['title' => 'Artikel GSC Opt-In']);

        $connection = GscConnection::factory()->create(['property_url' => 'sc-domain:demo.example.test']);
        $run = GscSyncRun::query()->create([
            'connection_id' => $connection->id,
            'property_url' => 'sc-domain:demo.example.test',
            'report_type' => GscReportType::Web,
            'start_date' => '2026-03-01',
            'end_date' => '2026-03-28',
            'dimension_schema' => ['query'],
            'status' => SyncStatus::Completed,
            'rows_received' => 1,
        ]);
        GscPerformanceRow::factory()->create([
            'connection_id' => $connection->id,
            'sync_run_id' => $run->id,
            'property_url' => 'sc-domain:demo.example.test',
            'dimension_schema' => ['query'],
            'dimensions' => ['query' => 'rahasia query gsc perusahaan'],
            'clicks' => 20,
            'impressions' => 200,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response($this->fakeFullGeminiPayload(), 200),
        ]);

        // Default includeGscQueries = false -> GSC query NOT sent
        app(GeminiSeoAssistantService::class)->analyze(
            $article,
            $staff,
            AiRequestType::KeywordSuggestions,
            includeGscQueries: false,
            manualExcerpt: 'Isi artikel polos.',
            baseBackoffMs: 0
        );

        // Explicit opt-in includeGscQueries = true -> GSC query IS sent
        app(GeminiSeoAssistantService::class)->analyze(
            $article,
            $staff,
            AiRequestType::KeywordSuggestions,
            includeGscQueries: true,
            manualExcerpt: 'Isi artikel polos.',
            baseBackoffMs: 0
        );

        $recorded = Http::recorded();
        $this->assertCount(2, $recorded);
        $firstPrompt = (string) data_get($recorded[0][0]->data(), 'contents.0.parts.0.text', '');
        $secondPrompt = (string) data_get($recorded[1][0]->data(), 'contents.0.parts.0.text', '');

        $this->assertStringNotContainsString('rahasia query gsc perusahaan', $firstPrompt);
        $this->assertStringContainsString('rahasia query gsc perusahaan', $secondPrompt);
    }

    public function test_provider_429_5xx_and_malformed_response_do_not_deduct_credits_and_keep_existing_modules_healthy(): void
    {
        $this->enableReadyAiConfig(dailyLimit: 5);
        $staff = User::factory()->seoStaff()->create();
        $article = Article::factory()->create();

        // 1. HTTP 429 Rate Limit
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(
                ['error' => ['status' => 'RESOURCE_EXHAUSTED', 'message' => 'Free tier RPM exceeded']],
                429
            ),
        ]);

        $rateLimited = app(GeminiSeoAssistantService::class)->analyze(
            $article,
            $staff,
            AiRequestType::SearchIntent,
            manualExcerpt: 'Konten uji 429.',
            baseBackoffMs: 0
        );

        $this->assertSame(AiAnalysisStatus::RateLimited, $rateLimited->status);
        $this->assertFalse($rateLimited->credit_consumed);

        // 2. HTTP 503 Server Error
        Http::swap(new Factory);
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Unavailable']], 503),
        ]);

        $serverError = app(GeminiSeoAssistantService::class)->analyze(
            $article,
            $staff,
            AiRequestType::MetaGenerator,
            manualExcerpt: 'Konten uji 503.',
            baseBackoffMs: 0
        );

        $this->assertSame(AiAnalysisStatus::Failed, $serverError->status);
        $this->assertSame('PROVIDER_ERROR', $serverError->error_code);
        $this->assertFalse($serverError->credit_consumed);

        // 3. Malformed JSON response
        Http::swap(new Factory);
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'NOT VALID JSON']]]]],
            ], 200),
        ]);

        $malformed = app(GeminiSeoAssistantService::class)->analyze(
            $article,
            $staff,
            AiRequestType::ContentOptimization,
            manualExcerpt: 'Konten uji malformed.',
            baseBackoffMs: 0
        );

        $this->assertSame(AiAnalysisStatus::Failed, $malformed->status);
        $this->assertSame('MALFORMED_JSON', $malformed->error_code);
        $this->assertFalse($malformed->credit_consumed);

        // Credits remain 5/5 (0 deducted), failed=3, rate_limited=1, reserved=0
        $summary = app(AiQuotaService::class)->getUserDailySummary($staff);
        $this->assertSame(0, $summary['used_credits']);
        $this->assertSame(0, $summary['reserved_credits']);
        $this->assertSame(5, $summary['remaining_credits']);
        $this->assertSame(3, $summary['failed_requests']);
        $this->assertSame(1, $summary['rate_limited_requests']);

        // Existing SEO Checker & GSC Performance pages stay completely operational
        $this->actingAs($staff)->get(route('audits.index'))->assertOk();
        $this->actingAs($staff)->get(route('performance.index'))->assertOk();
    }

    public function test_atomic_quota_reservation_blocks_parallel_bypass_and_resets_next_jakarta_day(): void
    {
        $this->enableReadyAiConfig(dailyLimit: 2);
        $staff = User::factory()->seoStaff()->create();
        $quotaService = app(AiQuotaService::class);

        // Simulate 2 concurrent in-flight reservations hitting the daily limit of 2
        $quotaService->reserveCredit($staff);
        $quotaService->reserveCredit($staff);

        // 3rd parallel request MUST be rejected before calling provider
        try {
            $quotaService->reserveCredit($staff);
            $this->fail('Expected AiQuotaExhaustedException on 3rd parallel reservation');
        } catch (AiQuotaExhaustedException $e) {
            $this->assertSame(2, $e->dailyLimit);
        }

        // Commit both -> 0 remaining today
        $quotaService->commitCredit($staff, 100, 50);
        $quotaService->commitCredit($staff, 120, 60);

        $todaySummary = $quotaService->getUserDailySummary($staff);
        $this->assertSame(2, $todaySummary['used_credits']);
        $this->assertSame(0, $todaySummary['remaining_credits']);
        $this->assertSame('Kuota Habis', $todaySummary['status']);

        // Advance clock to next day in Asia/Jakarta -> quota resets cleanly to 2/2
        $tomorrowJakarta = CarbonImmutable::now('Asia/Jakarta')->addDay()->setTime(0, 5);
        $this->travelTo($tomorrowJakarta);

        $nextDaySummary = $quotaService->getUserDailySummary($staff);
        $this->assertSame(0, $nextDaySummary['used_credits']);
        $this->assertSame(2, $nextDaySummary['remaining_credits']);
        $this->assertSame('Normal', $nextDaySummary['status']);
    }

    public function test_authorization_isolates_user_history_and_enforces_admin_only_governance(): void
    {
        $this->enableReadyAiConfig(dailyLimit: 5);

        $admin = User::factory()->masterAdmin()->create();
        $staffA = User::factory()->seoStaff()->create();
        $staffB = User::factory()->seoStaff()->create();
        $management = User::factory()->management()->create();
        $article = Article::factory()->create();

        $analysisA = AiSeoAnalysis::query()->create([
            'article_id' => $article->id,
            'user_id' => $staffA->id,
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
            'request_type' => AiRequestType::SearchIntent,
            'prompt_version' => 'v1.0',
            'input_hash' => hash('sha256', 'staff-a-unique'),
            'status' => AiAnalysisStatus::Completed,
            'credit_consumed' => true,
            'result_json' => ['search_intent' => ['classification' => 'informational', 'explanation' => 'Rahasia Staff A']],
        ]);

        // Staff B cannot view Staff A's analysis or admin dashboard
        $this->actingAs($staffB)->get(route('ai.assistant.show', $analysisA))->assertForbidden();
        $this->actingAs($staffB)->get(route('ai.usage.admin'))->assertForbidden();
        $this->actingAs($staffB)->put(route('ai.usage.admin.settings'), ['ai_default_daily_credits' => 10])->assertForbidden();

        // Management cannot run analyses or open admin dashboard, but can view own usage page
        $this->actingAs($management)->post(route('ai.assistant.analyze'), [
            'article_id' => $article->id,
            'request_type' => AiRequestType::SearchIntent->value,
        ])->assertForbidden();
        $this->actingAs($management)->get(route('ai.usage.admin'))->assertForbidden();
        $this->actingAs($management)->get(route('ai.usage.index'))->assertOk()->assertSee('Gemini Provider Usage');

        // Staff A can view own usage dashboard with Google AI Studio links and without fake Google credits
        $this->actingAs($staffA)
            ->get(route('ai.usage.index'))
            ->assertOk()
            ->assertSee('https://aistudio.google.com/rate-limit')
            ->assertSee('Internal AI Credits');

        // Admin can view admin dashboard, update settings, and set per-user quota override (logged in activity_logs)
        $this->actingAs($admin)->get(route('ai.usage.admin'))->assertOk()->assertSee($staffA->email);

        $this->actingAs($admin)
            ->put(route('ai.usage.admin.settings'), [
                'ai_feature_enabled' => '1',
                'ai_data_sharing_approved' => '1',
                'ai_default_daily_credits' => 8,
                'ai_gemini_model' => 'gemini-2.5-flash',
            ])
            ->assertRedirect(route('ai.usage.admin'))
            ->assertSessionHas('status');

        $this->actingAs($admin)
            ->put(route('ai.usage.admin.user-quota', $staffA), [
                'daily_credit_limit' => 12,
            ])
            ->assertRedirect(route('ai.usage.admin'))
            ->assertSessionHas('status');

        $this->assertSame(12, app(AiQuotaService::class)->getUserDailySummary($staffA)['daily_limit']);
        $this->assertSame(8, app(AiQuotaService::class)->getUserDailySummary($staffB)['daily_limit']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'ai.settings_updated']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'ai.user_quota_updated']);
    }
}
