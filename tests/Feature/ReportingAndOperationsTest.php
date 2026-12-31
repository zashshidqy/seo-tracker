<?php

namespace Tests\Feature;

use App\Enums\AuditStatus;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Jobs\SyncGscPerformanceJob;
use App\Models\Article;
use App\Models\Audit;
use App\Models\GscConnection;
use App\Models\SeoIssue;
use App\Models\User;
use App\Services\Reports\ExcelReportExporter;
use App\Services\Reports\ReportDataService;
use App\Services\Reports\SpreadsheetCellSanitizer;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Tests\TestCase;

class ReportingAndOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_spreadsheet_cell_sanitizer_neutralizes_all_formula_injection_prefixes(): void
    {
        $dangerousPayloads = [
            "=CMD|' /C calc'!A0",
            '+1+1',
            '-2+3',
            '@SUM(1+1)',
            "\t=1+1",
            "\r=1+1",
            '   =HYPERLINK("https://evil.example")',
        ];

        foreach ($dangerousPayloads as $payload) {
            $sanitized = SpreadsheetCellSanitizer::sanitizeString($payload);
            $this->assertTrue(SpreadsheetCellSanitizer::isFormulaDangerous($payload));
            $this->assertStringStartsWith("'", $sanitized);
        }

        $this->assertSame('Panduan SEO Internal 2026', SpreadsheetCellSanitizer::sanitizeString('Panduan SEO Internal 2026'));
        $this->assertSame('', SpreadsheetCellSanitizer::sanitizeString(null));
    }

    public function test_tc026_reports_preview_pdf_and_formula_safe_excel_exports_respect_filters_and_log_activity(): void
    {
        $management = User::factory()->management()->create();
        $article = Article::factory()->create([
            'title' => '=HYPERLINK("https://evil.example","Click Me")',
            'url' => 'https://demo.example.test/artikel-uji',
        ]);

        $audit = Audit::factory()->create([
            'article_id' => $article->id,
            'status' => AuditStatus::Completed,
            'seo_score' => 84.5,
            'coverage_pct' => 95.0,
            'scoring_version' => 'v1.0',
        ]);

        SeoIssue::factory()->create([
            'audit_id' => $audit->id,
            'issue_key' => 'META_DESCRIPTION_MISSING',
            'severity' => IssueSeverity::High,
            'status' => IssueStatus::Open,
            'title' => '+Formula Title Payload',
            'recommendation' => 'Tambahkan meta description informatif.',
        ]);

        SeoIssue::factory()->create([
            'audit_id' => $audit->id,
            'issue_key' => 'IMAGE_ALT_LOW',
            'severity' => IssueSeverity::Low,
            'status' => IssueStatus::Resolved,
            'title' => 'Minor alt issue',
        ]);

        // 1. Management can view filtered preview
        $preview = $this->actingAs($management)->get(route('reports.index', [
            'scope' => 'combined',
            'issue_severity' => 'high',
            'issue_status' => 'open',
        ]));

        $preview->assertOk();
        $preview->assertSee('+Formula Title Payload');
        $preview->assertDontSee('Minor alt issue');
        $preview->assertSee('disconnected');

        // 2. Verify Excel workbook cell-level formula sanitization and filtering
        $reportData = app(ReportDataService::class)->build([
            'scope' => 'combined',
            'issue_severity' => 'high',
            'issue_status' => 'open',
        ], $management);

        $spreadsheet = app(ExcelReportExporter::class)->buildSpreadsheet($reportData);
        $this->assertSame(['Summary', 'Article Audits', 'SEO Issues', 'GSC Performance'], $spreadsheet->getSheetNames());

        $auditCell = $spreadsheet->getSheetByName('Article Audits')->getCell('B2');
        $this->assertSame(DataType::TYPE_STRING, $auditCell->getDataType());
        $this->assertSame('\'=HYPERLINK("https://evil.example","Click Me")', $auditCell->getValue());

        $issuesSheet = $spreadsheet->getSheetByName('SEO Issues');
        $this->assertSame("'+Formula Title Payload", $issuesSheet->getCell('G2')->getValue());
        $this->assertSame(2, $issuesSheet->getHighestRow()); // Header + 1 filtered high/open issue only

        // 3. HTTP PDF export returns valid PDF binary with timestamped filename & activity log
        $pdfResponse = $this->actingAs($management)->get(route('reports.export.pdf', [
            'scope' => 'seo_issues',
            'issue_severity' => 'high',
        ]));

        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('Content-Type'));
        $this->assertMatchesRegularExpression(
            '/seo-tracker-report-\d{8}-\d{6}\.pdf/',
            (string) $pdfResponse->headers->get('Content-Disposition')
        );
        $this->assertStringStartsWith('%PDF-', (string) $pdfResponse->getContent());

        // 4. HTTP Excel export streams valid XLSX ZIP signature & logs activity
        $excelResponse = $this->actingAs($management)->get(route('reports.export.excel', [
            'scope' => 'combined',
        ]));

        $excelResponse->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $excelResponse->headers->get('Content-Type')
        );
        $this->assertMatchesRegularExpression(
            '/seo-tracker-report-\d{8}-\d{6}\.xlsx/',
            (string) $excelResponse->headers->get('Content-Disposition')
        );
        $this->assertStringStartsWith('PK', $excelResponse->streamedContent());

        $this->assertSame(2, DB::table('activity_logs')->where('action', 'report.exported')->count());
    }

    public function test_scheduled_gsc_sync_command_dispatches_jobs_without_inline_http_and_avoids_duplicates(): void
    {
        Queue::fake();
        Http::fake();

        // 1. Disconnected -> skips cleanly
        $this->artisan('app:dispatch-gsc-sync')->assertSuccessful();
        Queue::assertNothingPushed();

        // 2. Active connection with property -> dispatches 4 default presets (incl. Query + Page mapping) to queue
        GscConnection::factory()->create([
            'property_url' => 'sc-domain:demo.example.test',
        ]);

        $this->artisan('app:dispatch-gsc-sync')->assertSuccessful();
        Queue::assertPushed(SyncGscPerformanceJob::class, 4);
        Http::assertNothingSent();

        // 3. Re-running while queued runs exist -> skips duplicates (still 4 total)
        $this->artisan('app:dispatch-gsc-sync')->assertSuccessful();
        Queue::assertPushed(SyncGscPerformanceJob::class, 4);

        // 4. Verify command is registered in Laravel Scheduler
        $events = app(Schedule::class)->events();
        $hasScheduledSync = collect($events)->contains(
            static fn ($event): bool => str_contains((string) $event->command, 'app:dispatch-gsc-sync')
        );
        $this->assertTrue($hasScheduledSync);
    }

    public function test_operations_monitor_enforces_admin_only_redacts_secrets_and_manages_failed_jobs(): void
    {
        $admin = User::factory()->masterAdmin()->create();
        $staff = User::factory()->seoStaff()->create();
        $management = User::factory()->management()->create();

        foreach ([$staff, $management] as $user) {
            $this->actingAs($user)->get(route('operations.index'))->assertForbidden();
            $this->actingAs($user)->post(route('operations.failed-jobs.retry', 'fake-uuid'))->assertForbidden();
            $this->actingAs($user)->delete(route('operations.failed-jobs.forget', 'fake-uuid'))->assertForbidden();
        }

        $failedUuid = (string) Str::uuid();
        DB::table('failed_jobs')->insert([
            'uuid' => $failedUuid,
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => SyncGscPerformanceJob::class]),
            'exception' => 'RuntimeException: Failed with Bearer ya29.secret-token-value and GOCSPX-secret12345',
            'failed_at' => now(),
        ]);

        $page = $this->actingAs($admin)->get(route('operations.index'));
        $page->assertOk();
        $page->assertSee(SyncGscPerformanceJob::class);
        $page->assertSee('[REDACTED]');
        $page->assertDontSee('ya29.secret-token-value');
        $page->assertDontSee('GOCSPX-secret12345');

        $this->actingAs($admin)
            ->delete(route('operations.failed-jobs.forget', $failedUuid))
            ->assertRedirect(route('operations.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $failedUuid]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'queue.failed_job_deleted']);
    }

    public function test_reports_handle_missing_valid_and_invalid_scope_cleanly_including_exports(): void
    {
        $admin = User::factory()->masterAdmin()->create();

        // 1. Bare /reports without scope query param defaults cleanly to combined (regression for Undefined array key "scope")
        $this->actingAs($admin)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Bagian A — Ringkasan Audit SEO Internal')
            ->assertSee('Bagian B — Performa Google Search Console');

        // 2. Direct service call with empty filters or unknown scope falls back safely to combined
        $emptyReport = app(ReportDataService::class)->build([], $admin);
        $this->assertSame(ReportDataService::DEFAULT_SCOPE, $emptyReport['scope']);

        $fallbackReport = app(ReportDataService::class)->build(['scope' => 'non_existent_scope'], $admin);
        $this->assertSame(ReportDataService::DEFAULT_SCOPE, $fallbackReport['scope']);

        // 3. Valid explicit scopes render cleanly
        foreach (ReportDataService::VALID_SCOPES as $scope) {
            $this->actingAs($admin)
                ->get(route('reports.index', ['scope' => $scope]))
                ->assertOk();
        }

        // 4. Invalid HTTP scope query param is rejected by Request validation
        $this->actingAs($admin)
            ->get(route('reports.index', ['scope' => 'invalid_scope']))
            ->assertSessionHasErrors('scope');

        // 5. PDF and Excel exports work cleanly without explicit scope parameter
        $pdf = $this->actingAs($admin)->get(route('reports.export.pdf'));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());

        $excel = $this->actingAs($admin)->get(route('reports.export.excel'));
        $excel->assertOk();
        $this->assertStringStartsWith('PK', $excel->streamedContent());
    }
}
