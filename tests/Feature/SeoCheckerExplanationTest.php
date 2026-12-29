<?php

namespace Tests\Feature;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Audit;
use App\Models\AuditCheck;
use App\Models\SeoIssue;
use App\Models\User;
use App\Services\Seo\Rules\RuleRegistry;
use App\Services\Seo\SeoIssueExplanationCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoCheckerExplanationTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_21_rules_have_complete_staff_friendly_explanations_and_severity_guide(): void
    {
        $registry = new RuleRegistry;
        $catalog = app(SeoIssueExplanationCatalog::class);

        $this->assertCount(21, $registry->rules());

        foreach ($registry->rules() as $rule) {
            $entry = $catalog->forKey($rule->key());
            $this->assertNotEmpty($entry['name'], "Missing name for {$rule->key()}");
            $this->assertNotEmpty($entry['explanation'], "Missing explanation for {$rule->key()}");
            $this->assertNotEmpty($entry['impact'], "Missing impact for {$rule->key()}");
            $this->assertNotEmpty($entry['how_to_fix'], "Missing how_to_fix for {$rule->key()}");
            $this->assertNotEmpty($entry['example'], "Missing example for {$rule->key()}");
        }

        $guideKeys = array_column($catalog->severityGuide(), 'key');
        $this->assertSame(['critical', 'high', 'medium', 'low', 'passed'], $guideKeys);

        // Unavailable/N/A/Error checks MUST map to "Tidak dapat diperiksa" (never auto-Failed/Passed)
        $this->assertSame('Tidak dapat diperiksa', $catalog->friendlyCheckStatusLabel(CheckStatus::NotApplicable));
        $this->assertSame('Tidak dapat diperiksa', $catalog->friendlyCheckStatusLabel(CheckStatus::Error));
        $this->assertSame('Passed (Baik)', $catalog->friendlyCheckStatusLabel(CheckStatus::Pass));
    }

    public function test_audit_and_issue_views_display_staff_friendly_explanation_impact_solution_and_unchecked_state(): void
    {
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);
        $article = Article::factory()->create(['created_by' => $staff->id]);
        $audit = Audit::factory()->create(['article_id' => $article->id, 'user_id' => $staff->id]);

        AuditCheck::factory()->create([
            'audit_id' => $audit->id,
            'check_key' => 'META_DESCRIPTION',
            'category' => CheckCategory::Metadata,
            'status' => CheckStatus::Fail,
            'score_awarded' => 0,
            'score_possible' => 6,
            'message' => 'Meta description belum diisi.',
            'recommendation' => 'Tambahkan meta description 120-160 karakter.',
        ]);

        AuditCheck::factory()->create([
            'audit_id' => $audit->id,
            'check_key' => 'KEYWORD_TITLE',
            'category' => CheckCategory::Keyword,
            'status' => CheckStatus::NotApplicable,
            'score_awarded' => 0,
            'score_possible' => 0,
            'message' => 'Focus keyword belum ditentukan.',
        ]);

        $issue = SeoIssue::factory()->create([
            'audit_id' => $audit->id,
            'issue_key' => 'META_DESCRIPTION',
            'severity' => IssueSeverity::Medium,
            'title' => 'Meta Description Belum Diisi',
        ]);

        $this->actingAs($staff)
            ->get(route('audits.show', $audit))
            ->assertOk()
            ->assertSee('Panduan Tingkat Prioritas Pemeriksaan SEO')
            ->assertSee('Deskripsi Singkat Halaman (Meta Description)')
            ->assertSee('Dampak:')
            ->assertSee('Cara memperbaiki:')
            ->assertSee('Contoh:')
            ->assertSee('Tidak dapat diperiksa');

        $this->actingAs($staff)
            ->get(route('seo-issues.show', $issue))
            ->assertOk()
            ->assertSee('Ringkasan Masalah &amp; Panduan Perbaikan', false)
            ->assertSee('Perlu Diperbaiki (Medium)')
            ->assertSee('Dampak')
            ->assertSee('Cara Memperbaiki')
            ->assertSee('Contoh')
            ->assertSee('Detail Teknis');
    }
}
