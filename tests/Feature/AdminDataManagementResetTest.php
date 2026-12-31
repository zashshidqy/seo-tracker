<?php

namespace Tests\Feature;

use App\Enums\AdminResetFeature;
use App\Enums\AuditStatus;
use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\ApplicationSetting;
use App\Models\Article;
use App\Models\Audit;
use App\Models\AuditCheck;
use App\Models\GscConnection;
use App\Models\ManagedKeyword;
use App\Models\SeoIssue;
use App\Models\User;
use App\Services\Admin\AdminDataResetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AdminDataManagementResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_and_management_cannot_access_data_management_or_trigger_reset(): void
    {
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);
        $management = User::factory()->create(['role' => UserRole::Management, 'is_active' => true]);
        $article = Article::factory()->create();
        $audit = Audit::factory()->create(['article_id' => $article->id]);
        SeoIssue::factory()->create(['audit_id' => $audit->id]);

        foreach ([$staff, $management] as $nonAdmin) {
            $this->actingAs($nonAdmin)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertDontSee('Data Management');

            $this->actingAs($nonAdmin)
                ->get(route('admin.data-management.index'))
                ->assertForbidden();

            $this->actingAs($nonAdmin)
                ->post(route('admin.data-management.reset'), [
                    'feature' => AdminResetFeature::SeoIssues->value,
                    'confirm_password' => 'password',
                ])
                ->assertForbidden();
        }

        // Data remains 100% untouched
        $this->assertSame(1, Audit::query()->count());
        $this->assertSame(1, SeoIssue::query()->count());
    }

    public function test_admin_reset_rejects_empty_or_wrong_password_on_backend(): void
    {
        $admin = User::factory()->masterAdmin()->create([
            'email' => 'admin.utama@asatechid.com',
            'password' => 'SecretAdminPass123!',
        ]);
        $article = Article::factory()->create(['created_by' => $admin->id]);
        $audit = Audit::factory()->create(['article_id' => $article->id]);
        SeoIssue::factory()->create(['audit_id' => $audit->id]);

        // Empty password
        $this->actingAs($admin)
            ->from(route('admin.data-management.index'))
            ->post(route('admin.data-management.reset'), [
                'feature' => AdminResetFeature::SeoIssues->value,
                'confirm_password' => '',
            ])
            ->assertRedirect(route('admin.data-management.index'))
            ->assertSessionHasErrors('confirm_password');

        // Wrong password must be rejected server-side
        $this->actingAs($admin)
            ->from(route('admin.data-management.index'))
            ->post(route('admin.data-management.reset'), [
                'feature' => AdminResetFeature::SeoIssues->value,
                'confirm_password' => 'WrongPassword999!',
            ])
            ->assertRedirect(route('admin.data-management.index'))
            ->assertSessionHasErrors([
                'confirm_password' => 'Password konfirmasi tidak sesuai dengan akun Admin yang sedang login.',
            ]);

        $this->assertSame(1, SeoIssue::query()->count());
        $this->assertSame(1, Audit::query()->count());
    }

    public function test_reset_seo_issues_only_soft_deletes_issues_and_preserves_audits_and_articles(): void
    {
        $admin = User::factory()->masterAdmin()->create(['email' => 'admin@asatechid.com', 'password' => 'SecretAdminPass123!']);
        $article = Article::factory()->create([
            'created_by' => $admin->id,
            'focus_keyword' => 'pasang cctv cikarang',
            'yoast_focus_keyword' => 'pasang cctv cikarang',
        ]);
        $audit = Audit::factory()->create(['article_id' => $article->id, 'status' => AuditStatus::Completed]);
        AuditCheck::factory()->create(['audit_id' => $audit->id]);
        $issue = SeoIssue::factory()->create(['audit_id' => $audit->id]);
        $gsc = GscConnection::factory()->create(['user_id' => $admin->id]);

        $response = $this->actingAs($admin)->post(route('admin.data-management.reset'), [
            'feature' => AdminResetFeature::SeoIssues->value,
            'confirm_password' => 'SecretAdminPass123!',
        ]);

        $response->assertRedirect(route('admin.data-management.index'));
        $response->assertSessionHas('status');

        // Issues soft-deleted, recoverable via withTrashed
        $this->assertSame(0, SeoIssue::query()->count());
        $this->assertSoftDeleted('seo_issues', ['id' => $issue->id]);

        // Audits, checks, articles, Yoast, GSC are 100% preserved
        $this->assertSame(1, Audit::query()->count());
        $this->assertSame(1, AuditCheck::query()->count());
        $this->assertDatabaseHas('articles', ['id' => $article->id, 'yoast_focus_keyword' => 'pasang cctv cikarang']);
        $this->assertDatabaseHas('gsc_connections', ['id' => $gsc->id]);

        // Audit log recorded with required metadata and NEVER contains password
        $log = ActivityLog::query()->where('action', 'admin.data_reset.completed')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->metadata['admin_id']);
        $this->assertSame('admin@asatechid.com', $log->metadata['admin_email']);
        $this->assertSame('seo_issues', $log->metadata['feature']);
        $this->assertSame(1, $log->metadata['affected_issues']);
        $this->assertSame('completed', $log->metadata['status']);
        $this->assertStringNotContainsString('SecretAdminPass123!', json_encode($log->metadata));
    }

    public function test_reset_audit_history_older_snapshots_preserves_latest_audit_per_article_and_articles(): void
    {
        $admin = User::factory()->masterAdmin()->create(['email' => 'admin@asatechid.com', 'password' => 'SecretAdminPass123!']);
        $article = Article::factory()->create(['created_by' => $admin->id]);

        $olderAudit1 = Audit::factory()->create(['article_id' => $article->id, 'seo_score' => 60.0]);
        $olderAudit2 = Audit::factory()->create(['article_id' => $article->id, 'seo_score' => 72.0]);
        $latestAudit = Audit::factory()->create(['article_id' => $article->id, 'seo_score' => 88.0]);

        $olderIssue = SeoIssue::factory()->create(['audit_id' => $olderAudit1->id]);
        $latestIssue = SeoIssue::factory()->create(['audit_id' => $latestAudit->id]);

        $this->actingAs($admin)->post(route('admin.data-management.reset'), [
            'feature' => AdminResetFeature::AuditHistory->value,
            'scope' => AdminDataResetService::SCOPE_OLDER_SNAPSHOTS,
            'confirm_password' => 'SecretAdminPass123!',
        ])->assertRedirect(route('admin.data-management.index'))
            ->assertSessionHas('status');

        $this->assertSoftDeleted('audits', ['id' => $olderAudit1->id]);
        $this->assertSoftDeleted('audits', ['id' => $olderAudit2->id]);
        $this->assertSoftDeleted('seo_issues', ['id' => $olderIssue->id]);

        // Latest audit & its issue & article remain completely active
        $this->assertSame(1, Audit::query()->count());
        $this->assertDatabaseHas('audits', ['id' => $latestAudit->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('seo_issues', ['id' => $latestIssue->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('articles', ['id' => $article->id, 'deleted_at' => null]);
    }

    public function test_reset_seo_checker_clears_audits_and_issues_without_touching_protected_tables_and_pages_work(): void
    {
        $admin = User::factory()->masterAdmin()->create(['email' => 'admin@asatechid.com', 'password' => 'SecretAdminPass123!']);
        $article = Article::factory()->create([
            'created_by' => $admin->id,
            'focus_keyword' => 'vendor parkir',
            'yoast_focus_keyword' => 'vendor parkir',
        ]);
        $audit = Audit::factory()->create(['article_id' => $article->id]);
        SeoIssue::factory()->create(['audit_id' => $audit->id]);
        $gsc = GscConnection::factory()->create(['user_id' => $admin->id]);
        $setting = ApplicationSetting::query()->create(['key' => 'test_keep', 'value' => 'safe']);
        $keyword = ManagedKeyword::query()->create([
            'keyword' => 'vendor parkir',
            'keyword_hash' => hash('sha256', 'vendor parkir'),
            'article_id' => $article->id,
            'country_code' => 'ID',
            'location_name' => 'Indonesia (Nationwide)',
            'language_code' => 'id',
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)->post(route('admin.data-management.reset'), [
            'feature' => AdminResetFeature::SeoChecker->value,
            'confirm_password' => 'SecretAdminPass123!',
        ])->assertRedirect(route('admin.data-management.index'))
            ->assertSessionHas('status');

        $this->assertSame(0, Audit::query()->count());
        $this->assertSame(0, SeoIssue::query()->count());

        // Protected data untouched
        $this->assertDatabaseHas('articles', ['id' => $article->id, 'yoast_focus_keyword' => 'vendor parkir']);
        $this->assertDatabaseHas('gsc_connections', ['id' => $gsc->id]);
        $this->assertDatabaseHas('application_settings', ['id' => $setting->id, 'value' => 'safe']);
        $this->assertDatabaseHas('managed_keywords', ['id' => $keyword->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);

        // Regression: all dependent pages continue rendering cleanly after reset
        foreach ([
            route('dashboard'),
            route('audits.index'),
            route('audits.compare'),
            route('seo-issues.index'),
            route('reports.index'),
            route('admin.data-management.index'),
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_concurrent_reset_lock_and_transaction_failure_are_handled_safely(): void
    {
        $admin = User::factory()->masterAdmin()->create(['email' => 'admin@asatechid.com', 'password' => 'SecretAdminPass123!']);
        $article = Article::factory()->create(['created_by' => $admin->id]);
        $audit = Audit::factory()->create(['article_id' => $article->id]);
        SeoIssue::factory()->create(['audit_id' => $audit->id]);

        // 1. Concurrency lock blocks overlapping reset
        $heldLock = Cache::lock('admin-data-reset:seo_issues', 30);
        $this->assertTrue($heldLock->get());

        try {
            $this->actingAs($admin)->post(route('admin.data-management.reset'), [
                'feature' => AdminResetFeature::SeoIssues->value,
                'confirm_password' => 'SecretAdminPass123!',
            ])->assertRedirect(route('admin.data-management.index'))
                ->assertSessionHas('error');

            $this->assertSame(1, SeoIssue::query()->count());
        } finally {
            $heldLock->release();
        }

        // 2. Simulated DB transaction failure logs failure and does not corrupt state
        $realDb = app('db');
        DB::partialMock()
            ->shouldReceive('transaction')
            ->once()
            ->andThrow(new RuntimeException('Simulated DB error'));

        try {
            app(AdminDataResetService::class)->execute(AdminResetFeature::SeoIssues, $admin);
            $this->fail('Expected transaction exception was not thrown.');
        } catch (RuntimeException) {
            // Expected
        } finally {
            DB::swap($realDb);
        }

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'admin.data_reset.failed',
            'user_id' => $admin->id,
        ]);
        $this->assertSame(1, SeoIssue::query()->count());
    }
}
