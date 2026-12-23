<?php

namespace Tests\Feature;

use App\Enums\AuditStatus;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Models\Article;
use App\Models\Audit;
use App\Models\SeoIssue;
use App\Models\User;
use App\Services\Reports\ExcelReportExporter;
use App\Services\Reports\ReportDataService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportPeriodsTest extends TestCase
{
    use RefreshDatabase;

    public function test_weekly_monthly_yearly_and_custom_reports_filter_real_backend_data_and_comparisons(): void
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $admin = User::factory()->admin()->create();
        $articleA = Article::factory()->create(['title' => 'Artikel Periode A', 'created_by' => $admin->id]);
        $articleB = Article::factory()->create(['title' => 'Artikel Periode B', 'created_by' => $admin->id]);

        // Use fixed dates in current calendar year so they are never in the future
        $now = CarbonImmutable::now($tz);
        $currentMonthStart = $now->startOfMonth()->addDays(1);
        $prevMonthMid = $now->startOfMonth()->subMonthNoOverflow()->addDays(10);
        $prevYearMid = $now->subYear()->startOfYear()->addMonths(4);

        // Audit in current month (score 88.0)
        $currentAudit = Audit::factory()->create([
            'article_id' => $articleA->id,
            'status' => AuditStatus::Completed,
            'seo_score' => 88.0,
            'coverage_pct' => 95.0,
            'created_at' => $currentMonthStart->utc(),
            'updated_at' => $currentMonthStart->utc(),
        ]);
        SeoIssue::factory()->create([
            'audit_id' => $currentAudit->id,
            'severity' => IssueSeverity::High,
            'status' => IssueStatus::Open,
            'title' => 'Issue Bulan Ini',
            'created_at' => $currentMonthStart->utc(),
        ]);

        // Audit in previous month (score 70.0)
        $prevMonthAudit = Audit::factory()->create([
            'article_id' => $articleB->id,
            'status' => AuditStatus::Partial,
            'seo_score' => 70.0,
            'coverage_pct' => 65.0,
            'created_at' => $prevMonthMid->utc(),
            'updated_at' => $prevMonthMid->utc(),
        ]);
        SeoIssue::factory()->create([
            'audit_id' => $prevMonthAudit->id,
            'severity' => IssueSeverity::Medium,
            'status' => IssueStatus::Open,
            'title' => 'Issue Bulan Lalu',
            'created_at' => $prevMonthMid->utc(),
        ]);

        // Audit in previous year (score 60.0)
        Audit::factory()->create([
            'article_id' => $articleA->id,
            'status' => AuditStatus::Failed,
            'seo_score' => null,
            'coverage_pct' => 0.0,
            'created_at' => $prevYearMid->utc(),
            'updated_at' => $prevYearMid->utc(),
        ]);

        // 1. Monthly report (current month) — sees only current month's audit & compares honestly vs previous month (+18.0 score)
        $monthlyRes = $this->actingAs($admin)->get(route('reports.index', [
            'period_type' => 'monthly',
            'month' => $now->format('Y-m'),
        ]));
        $monthlyRes->assertOk();
        $monthlyRes->assertSee('Laporan Bulanan');
        $monthlyRes->assertSee('Artikel Periode A');
        $monthlyRes->assertDontSee('Issue Bulan Lalu');
        $monthlyRes->assertSee('+18.0');
        $monthlyRes->assertSee('data-report-trend-chart', false);

        // 2. Weekly report — strictly scopes to the requested calendar week
        $weekStr = sprintf('%04d-W%02d', $currentMonthStart->isoWeekYear(), $currentMonthStart->isoWeek());
        $weeklyData = app(ReportDataService::class)->build([
            'period_type' => 'weekly',
            'week' => $weekStr,
        ], $admin);
        $this->assertSame('weekly', $weeklyData['period']->type->value);
        $this->assertSame(1, $weeklyData['seo_summary']['audits_in_scope']);
        $this->assertSame(1, $weeklyData['seo_summary']['articles_audited']);
        $this->assertSame(88.0, $weeklyData['seo_summary']['average_score']);
        $this->assertSame('daily', $weeklyData['trend_chart']['mode']);

        $this->actingAs($admin)->get(route('reports.index', [
            'period_type' => 'weekly',
            'week' => $weekStr,
        ]))->assertOk()->assertSee('Laporan Mingguan');

        // 3. Yearly report — aggregates monthly trend buckets & includes current year's audits only
        $yearlyData = app(ReportDataService::class)->build([
            'period_type' => 'yearly',
            'year' => $now->year,
        ], $admin);
        $this->assertSame('yearly', $yearlyData['period']->type->value);
        $this->assertSame('monthly', $yearlyData['trend_chart']['mode']);
        $this->assertCount(12, $yearlyData['trend_chart']['labels']);
        $expectedYearAudits = $prevMonthMid->year === $now->year ? 2 : 1;
        $this->assertSame($expectedYearAudits, $yearlyData['seo_summary']['audits_in_scope']);

        $this->actingAs($admin)->get(route('reports.index', [
            'period_type' => 'yearly',
            'year' => $now->year,
        ]))->assertOk()->assertSee('Laporan Tahunan — Tahun '.$now->year);

        // 4. Exports follow active period accurately
        $spreadsheet = app(ExcelReportExporter::class)->buildSpreadsheet($yearlyData);
        $summarySheet = $spreadsheet->getSheetByName('Summary');
        $this->assertSame('Tahunan', $summarySheet->getCell('B4')->getValue());
        $this->assertSame('Tahun '.$now->year, $summarySheet->getCell('B5')->getValue());

        $pdf = $this->actingAs($admin)->get(route('reports.export.pdf', [
            'period_type' => 'monthly',
            'month' => $now->format('Y-m'),
        ]));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());
    }

    public function test_custom_report_validates_start_before_end_and_blocks_future_dates(): void
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $admin = User::factory()->admin()->create();
        $today = CarbonImmutable::now($tz);
        $tomorrow = $today->addDay()->toDateString();

        // Missing required dates for custom period
        $this->actingAs($admin)->get(route('reports.index', [
            'period_type' => 'custom',
        ]))->assertSessionHasErrors(['start_date', 'end_date']);

        // Start > end rejected
        $this->actingAs($admin)->get(route('reports.index', [
            'period_type' => 'custom',
            'start_date' => $today->toDateString(),
            'end_date' => $today->subDays(5)->toDateString(),
        ]))->assertSessionHasErrors(['end_date']);

        // Future dates rejected
        $this->actingAs($admin)->get(route('reports.index', [
            'period_type' => 'custom',
            'start_date' => $today->subDays(2)->toDateString(),
            'end_date' => $tomorrow,
        ]))->assertSessionHasErrors(['end_date']);

        // Valid custom range succeeds
        $this->actingAs($admin)->get(route('reports.index', [
            'period_type' => 'custom',
            'start_date' => $today->subDays(5)->toDateString(),
            'end_date' => $today->toDateString(),
        ]))->assertOk()->assertSee('Laporan Kustom');
    }

    public function test_report_does_not_fabricate_comparison_percentages_when_previous_period_is_empty(): void
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $admin = User::factory()->admin()->create();
        $article = Article::factory()->create(['created_by' => $admin->id]);
        $today = CarbonImmutable::now($tz);

        Audit::factory()->create([
            'article_id' => $article->id,
            'status' => AuditStatus::Completed,
            'seo_score' => 91.0,
            'coverage_pct' => 100.0,
            'created_at' => $today->utc(),
        ]);

        $report = app(ReportDataService::class)->build([
            'period_type' => 'weekly',
            'week' => sprintf('%04d-W%02d', $today->isoWeekYear(), $today->isoWeek()),
        ], $admin);

        $this->assertFalse($report['comparison']['has_previous_data']);
        $this->assertNull($report['comparison']['audits_pct_change']);
        $this->assertNull($report['comparison']['score_delta']);
        $this->assertNull($report['comparison']['issues_pct_change']);
    }
}
