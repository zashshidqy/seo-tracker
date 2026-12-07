<?php

namespace Tests\Feature;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Models\Article;
use App\Models\Audit;
use App\Models\AuditCheck;
use App\Models\SeoIssue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoIssuesAndComparisonTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_update_issue_status_with_history_while_audit_snapshot_remains_immutable(): void
    {
        $staff = User::factory()->seoStaff()->create();
        $management = User::factory()->management()->create();
        $article = Article::factory()->create(['created_by' => $staff->id]);
        $audit = Audit::factory()->create([
            'article_id' => $article->id,
            'user_id' => $staff->id,
            'seo_score' => 74.50,
            'coverage_pct' => 100.00,
        ]);

        $issue = SeoIssue::factory()->create([
            'audit_id' => $audit->id,
            'issue_key' => 'META_DESCRIPTION',
            'severity' => IssueSeverity::High,
            'status' => IssueStatus::Open,
            'title' => 'Meta description belum tersedia',
        ]);

        // Management is strictly read-only.
        $this->actingAs($management)->get(route('seo-issues.index'))->assertOk()->assertSee('Meta description belum tersedia');
        $this->actingAs($management)->get(route('seo-issues.show', $issue))->assertOk()->assertSee('Mode Read-Only');
        $this->actingAs($management)->patch(route('seo-issues.update', $issue), [
            'status' => IssueStatus::InProgress->value,
        ])->assertForbidden();

        // TC-025: Staff transitions open -> in_progress -> resolved; histories recorded & audit untouched.
        $this->actingAs($staff)->patch(route('seo-issues.update', $issue), [
            'status' => IssueStatus::InProgress->value,
            'note' => 'Sedang mengedit meta description di WordPress.',
        ])->assertRedirect(route('seo-issues.show', $issue));

        $this->assertSame(IssueStatus::InProgress, $issue->fresh()->status);
        $this->assertNull($issue->fresh()->resolved_at);

        $this->actingAs($staff)->patch(route('seo-issues.update', $issue), [
            'status' => IssueStatus::Resolved->value,
            'note' => 'Sudah diterbitkan ulang di WordPress.',
        ])->assertRedirect(route('seo-issues.show', $issue));

        $this->assertSame(IssueStatus::Resolved, $issue->fresh()->status);
        $this->assertNotNull($issue->fresh()->resolved_at);
        $this->assertSame(2, $issue->histories()->count());
        $this->assertDatabaseHas('seo_issue_histories', [
            'seo_issue_id' => $issue->id,
            'old_status' => IssueStatus::InProgress->value,
            'new_status' => IssueStatus::Resolved->value,
            'user_id' => $staff->id,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'seo_issue.status_updated',
            'user_id' => $staff->id,
        ]);

        // Historical audit snapshot must remain immutable.
        $this->assertSame(74.5, $audit->fresh()->seo_score);
        $this->assertSame(100.0, $audit->fresh()->coverage_pct);
    }

    public function test_seo_issues_index_filters_by_severity_status_and_query(): void
    {
        $staff = User::factory()->seoStaff()->create();
        $audit = Audit::factory()->create(['user_id' => $staff->id]);

        SeoIssue::factory()->create([
            'audit_id' => $audit->id,
            'severity' => IssueSeverity::Critical,
            'status' => IssueStatus::Open,
            'title' => 'Title Kritis Hilang',
        ]);
        SeoIssue::factory()->create([
            'audit_id' => $audit->id,
            'severity' => IssueSeverity::Low,
            'status' => IssueStatus::Resolved,
            'title' => 'Open Graph Ringan',
        ]);

        $response = $this->actingAs($staff)->get(route('seo-issues.index', [
            'severity' => IssueSeverity::Critical->value,
            'status' => IssueStatus::Open->value,
            'q' => 'Kritis',
        ]));

        $response->assertOk();
        $response->assertSee('Title Kritis Hilang');
        $response->assertDontSee('Open Graph Ringan');
    }

    public function test_audit_comparison_displays_deltas_per_rule_changes_and_version_warning(): void
    {
        $management = User::factory()->management()->create();
        $article = Article::factory()->create(['title' => 'Artikel Perbandingan']);

        $baseAudit = Audit::factory()->create([
            'article_id' => $article->id,
            'seo_score' => 65.00,
            'coverage_pct' => 85.00,
            'scoring_version' => '1.0',
        ]);
        AuditCheck::factory()->create([
            'audit_id' => $baseAudit->id,
            'category' => CheckCategory::Metadata,
            'check_key' => 'META_DESCRIPTION',
            'status' => CheckStatus::Fail,
            'score_awarded' => 0.0,
            'score_possible' => 7.0,
        ]);
        AuditCheck::factory()->create([
            'audit_id' => $baseAudit->id,
            'category' => CheckCategory::Content,
            'check_key' => 'CONTENT_H1',
            'status' => CheckStatus::Pass,
            'score_awarded' => 8.0,
            'score_possible' => 8.0,
        ]);

        $targetAudit = Audit::factory()->create([
            'article_id' => $article->id,
            'seo_score' => 88.00,
            'coverage_pct' => 100.00,
            'scoring_version' => '1.1',
        ]);
        AuditCheck::factory()->create([
            'audit_id' => $targetAudit->id,
            'category' => CheckCategory::Metadata,
            'check_key' => 'META_DESCRIPTION',
            'status' => CheckStatus::Pass,
            'score_awarded' => 7.0,
            'score_possible' => 7.0,
        ]);
        AuditCheck::factory()->create([
            'audit_id' => $targetAudit->id,
            'category' => CheckCategory::Content,
            'check_key' => 'CONTENT_H1',
            'status' => CheckStatus::Warning,
            'score_awarded' => 6.0,
            'score_possible' => 8.0,
        ]);

        $response = $this->actingAs($management)->get(route('audits.compare', [
            'article_id' => $article->id,
            'base_audit_id' => $baseAudit->id,
            'target_audit_id' => $targetAudit->id,
        ]));

        $response->assertOk();
        $response->assertSee('+23.0');
        $response->assertSee('+15.0%');
        $response->assertSee('Perbedaan Versi Scoring Terdeteksi');
        $response->assertSee('META_DESCRIPTION');
        $response->assertSee('Membaik');
        $response->assertSee('Menurun');
    }
}
