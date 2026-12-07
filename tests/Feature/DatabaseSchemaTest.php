<?php

namespace Tests\Feature;

use App\Enums\IssueStatus;
use App\Models\ApplicationSetting;
use App\Models\Article;
use App\Models\Audit;
use App\Models\AuditCheck;
use App\Models\GscConnection;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\SeoIssue;
use App\Models\SeoIssueHistory;
use App\Models\User;
use App\Services\ActivityLogger;
use Database\Seeders\ApplicationSettingSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_core_tables_exist(): void
    {
        $expectedTables = [
            'users',
            'articles',
            'audits',
            'audit_checks',
            'seo_issues',
            'seo_issue_histories',
            'gsc_connections',
            'gsc_sync_runs',
            'gsc_performance_rows',
            'activity_logs',
            'application_settings',
        ];

        foreach ($expectedTables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Table [{$table}] should exist.");
        }
    }

    public function test_article_normalized_url_hash_enforces_uniqueness_even_for_long_urls(): void
    {
        $user = User::factory()->seoStaff()->create();
        $longUrl = 'https://demo.example.test/articles/'.str_repeat('long-slug-', 110);

        $article = Article::factory()->create([
            'created_by' => $user->id,
            'url' => $longUrl,
            'normalized_url' => $longUrl,
        ]);

        $this->assertSame(Article::hashNormalizedUrl($longUrl), $article->normalized_url_hash);

        $this->expectException(QueryException::class);

        Article::factory()->create([
            'created_by' => $user->id,
            'url' => $longUrl,
            'normalized_url' => $longUrl,
        ]);
    }

    public function test_audit_checks_enforce_unique_check_key_per_audit_snapshot(): void
    {
        $auditA = Audit::factory()->create();
        $auditB = Audit::factory()->create(['article_id' => $auditA->article_id]);

        AuditCheck::factory()->create([
            'audit_id' => $auditA->id,
            'check_key' => 'META_TITLE',
        ]);

        // Same check_key on a different snapshot must succeed.
        AuditCheck::factory()->create([
            'audit_id' => $auditB->id,
            'check_key' => 'META_TITLE',
        ]);

        $this->assertCount(1, $auditA->checks);
        $this->assertCount(1, $auditB->checks);

        // Duplicate check_key on the same snapshot must fail.
        $this->expectException(QueryException::class);

        AuditCheck::factory()->create([
            'audit_id' => $auditA->id,
            'check_key' => 'META_TITLE',
        ]);
    }

    public function test_gsc_connection_encrypts_token_at_rest_and_hides_it_from_serialization(): void
    {
        $connection = GscConnection::factory()->create([
            'encrypted_token' => [
                'access_token' => 'secret-access-token-value',
                'refresh_token' => 'secret-refresh-token-value',
            ],
        ]);

        $rawEncryptedValue = (string) DB::table('gsc_connections')
            ->where('id', $connection->id)
            ->value('encrypted_token');

        $this->assertStringNotContainsString('secret-access-token-value', $rawEncryptedValue);
        $this->assertStringNotContainsString('secret-refresh-token-value', $rawEncryptedValue);
        $this->assertSame('secret-access-token-value', $connection->fresh()->encrypted_token['access_token']);

        $serialized = $connection->toArray();
        $this->assertArrayNotHasKey('encrypted_token', $serialized);
        $this->assertStringNotContainsString('secret-access-token-value', $connection->toJson());
    }

    public function test_gsc_performance_rows_enforce_unique_logical_key_independent_of_sync_run(): void
    {
        $connection = GscConnection::factory()->create();
        $run1 = GscSyncRun::factory()->create(['connection_id' => $connection->id]);
        $run2 = GscSyncRun::factory()->create(['connection_id' => $connection->id]);

        $commonAttributes = [
            'connection_id' => $connection->id,
            'property_url' => 'sc-domain:demo.example.test',
            'report_type' => 'web',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-28',
            'dimension_schema' => ['page'],
            'dimensions' => ['page' => 'https://demo.example.test/articles/seo-guide'],
            'clicks' => 40,
            'impressions' => 1000,
            'ctr' => 0.04,
            'position' => 6.5,
        ];

        $row = GscPerformanceRow::factory()->create([
            ...$commonAttributes,
            'sync_run_id' => $run1->id,
        ]);

        // Upsert on the same logical key updates metrics instead of duplicating rows.
        GscPerformanceRow::query()->upsert(
            [[
                'connection_id' => $connection->id,
                'sync_run_id' => $run2->id,
                'property_url' => $commonAttributes['property_url'],
                'property_hash' => GscPerformanceRow::hashProperty($commonAttributes['property_url']),
                'report_type' => $commonAttributes['report_type'],
                'start_date' => $commonAttributes['start_date'],
                'end_date' => $commonAttributes['end_date'],
                'dimension_schema' => json_encode($commonAttributes['dimension_schema']),
                'dimensions' => json_encode($commonAttributes['dimensions']),
                'dimensions_hash' => GscPerformanceRow::hashDimensions($commonAttributes['dimension_schema'], $commonAttributes['dimensions']),
                'clicks' => 55,
                'impressions' => 1200,
                'ctr' => 55 / 1200,
                'position' => 5.8,
                'created_at' => now(),
                'updated_at' => now(),
            ]],
            ['connection_id', 'property_hash', 'report_type', 'start_date', 'end_date', 'dimensions_hash'],
            ['sync_run_id', 'clicks', 'impressions', 'ctr', 'position', 'updated_at']
        );

        $this->assertDatabaseCount('gsc_performance_rows', 1);
        $this->assertSame(55, $row->fresh()->clicks);
        $this->assertSame($run2->id, $row->fresh()->sync_run_id);

        // Direct duplicate insert with a different sync_run_id must be rejected by DB constraint.
        $this->expectException(QueryException::class);

        GscPerformanceRow::factory()->create([
            ...$commonAttributes,
            'sync_run_id' => $run2->id,
        ]);
    }

    public function test_core_eloquent_relationships_and_issue_history_work(): void
    {
        $user = User::factory()->seoStaff()->create();
        $article = Article::factory()->create(['created_by' => $user->id]);
        $audit = Audit::factory()->partial()->create([
            'article_id' => $article->id,
            'user_id' => $user->id,
        ]);
        $issue = SeoIssue::factory()->create(['audit_id' => $audit->id]);

        $history = SeoIssueHistory::query()->create([
            'seo_issue_id' => $issue->id,
            'user_id' => $user->id,
            'old_status' => IssueStatus::Open,
            'new_status' => IssueStatus::InProgress,
            'note' => 'Sedang diperbaiki di WordPress.',
            'created_at' => now(),
        ]);

        $this->assertTrue($audit->isProvisional());
        $this->assertTrue($article->creator->is($user));
        $this->assertTrue($article->latestAudit->is($audit));
        $this->assertTrue($issue->audit->is($audit));
        $this->assertCount(1, $issue->histories);
        $this->assertTrue($history->issue->is($issue));
        $this->assertTrue($history->user->is($user));
    }

    public function test_activity_logger_redacts_sensitive_metadata_and_hashes_ip(): void
    {
        $actor = User::factory()->admin()->create();
        $article = Article::factory()->create(['created_by' => $actor->id]);

        $logger = app(ActivityLogger::class);
        $log = $logger->log(
            action: 'article.created',
            actor: $actor,
            subject: $article,
            metadata: [
                'source' => 'manual',
                'access_token' => 'should-never-be-stored',
                'nested' => [
                    'client_secret' => 'top-secret',
                    'safe_flag' => true,
                ],
            ],
            ipAddress: '192.168.10.25'
        );

        $this->assertSame('manual', $log->metadata['source']);
        $this->assertSame('[REDACTED]', $log->metadata['access_token']);
        $this->assertSame('[REDACTED]', $log->metadata['nested']['client_secret']);
        $this->assertTrue($log->metadata['nested']['safe_flag']);
        $this->assertSame(64, strlen((string) $log->ip_hash));
        $this->assertNotSame('192.168.10.25', $log->ip_hash);
        $this->assertTrue($log->subject->is($article));
    }

    public function test_application_setting_seeder_is_idempotent_and_casts_types(): void
    {
        $this->seed(ApplicationSettingSeeder::class);
        $this->seed(ApplicationSettingSeeder::class);

        $allowedHosts = ApplicationSetting::query()->where('key', 'allowed_hosts')->firstOrFail();
        $timeout = ApplicationSetting::query()->where('key', 'crawl_timeout')->firstOrFail();

        $this->assertSame([], $allowedHosts->typedValue());
        $this->assertSame(15, $timeout->typedValue());
        $this->assertDatabaseCount('application_settings', 7);
    }
}
