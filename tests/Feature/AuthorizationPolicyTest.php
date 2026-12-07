<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\ApplicationSetting;
use App\Models\Article;
use App\Models\Audit;
use App\Models\GscConnection;
use App\Models\SeoIssue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AuthorizationPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_article_policy_enforces_role_matrix(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->seoStaff()->create();
        $management = User::factory()->management()->create();
        $inactiveAdmin = User::factory()->admin()->inactive()->create();

        $activeArticle = Article::factory()->create(['created_by' => $staff->id, 'is_active' => true]);
        $inactiveArticle = Article::factory()->inactive()->create(['created_by' => $staff->id]);

        // Admin: full access (except auditing an inactive article).
        $this->assertTrue($admin->can('viewAny', Article::class));
        $this->assertTrue($admin->can('create', Article::class));
        $this->assertTrue($admin->can('update', $activeArticle));
        $this->assertTrue($admin->can('import', Article::class));
        $this->assertTrue($admin->can('audit', $activeArticle));
        $this->assertFalse($admin->can('audit', $inactiveArticle));
        $this->assertTrue($admin->can('delete', $activeArticle));

        // SEO Staff: manage & audit active articles, cannot archive/delete (least privilege DEC-005).
        $this->assertTrue($staff->can('viewAny', Article::class));
        $this->assertTrue($staff->can('create', Article::class));
        $this->assertTrue($staff->can('update', $activeArticle));
        $this->assertTrue($staff->can('import', Article::class));
        $this->assertTrue($staff->can('audit', $activeArticle));
        $this->assertFalse($staff->can('delete', $activeArticle));

        // Management: strictly read-only.
        $this->assertTrue($management->can('viewAny', Article::class));
        $this->assertTrue($management->can('view', $activeArticle));
        $this->assertFalse($management->can('create', Article::class));
        $this->assertFalse($management->can('update', $activeArticle));
        $this->assertFalse($management->can('import', Article::class));
        $this->assertFalse($management->can('audit', $activeArticle));
        $this->assertFalse($management->can('delete', $activeArticle));

        // Inactive admin: denied all actions.
        $this->assertFalse($inactiveAdmin->can('viewAny', Article::class));
        $this->assertFalse($inactiveAdmin->can('delete', $activeArticle));
    }

    public function test_audit_and_seo_issue_policies_enforce_role_matrix(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->seoStaff()->create();
        $management = User::factory()->management()->create();

        $audit = Audit::factory()->create();
        $issue = SeoIssue::factory()->create(['audit_id' => $audit->id]);

        $this->assertTrue($admin->can('view', $audit));
        $this->assertTrue($staff->can('create', Audit::class));
        $this->assertTrue($management->can('view', $audit));
        $this->assertTrue($management->can('compare', Audit::class));
        $this->assertFalse($management->can('create', Audit::class));

        $this->assertTrue($admin->can('update', $issue));
        $this->assertTrue($staff->can('update', $issue));
        $this->assertTrue($management->can('view', $issue));
        $this->assertFalse($management->can('update', $issue));
    }

    public function test_gsc_connection_policy_restricts_oauth_management_to_admin_and_sync_to_admin_or_staff(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->seoStaff()->create();
        $management = User::factory()->management()->create();

        $connection = GscConnection::factory()->create(['user_id' => $admin->id]);

        $this->assertTrue($admin->can('connect', GscConnection::class));
        $this->assertTrue($admin->can('selectProperty', $connection));
        $this->assertTrue($admin->can('disconnect', $connection));
        $this->assertTrue($admin->can('test', $connection));
        $this->assertTrue($admin->can('sync', $connection));

        $this->assertFalse($staff->can('connect', GscConnection::class));
        $this->assertFalse($staff->can('selectProperty', $connection));
        $this->assertFalse($staff->can('disconnect', $connection));
        $this->assertTrue($staff->can('sync', $connection));

        $this->assertTrue($management->can('view', $connection));
        $this->assertFalse($management->can('connect', GscConnection::class));
        $this->assertFalse($management->can('sync', $connection));
    }

    public function test_user_settings_activity_log_policies_and_gates_are_admin_only(): void
    {
        $admin = User::factory()->admin()->create();
        $otherUser = User::factory()->seoStaff()->create();
        $management = User::factory()->management()->create();

        $this->assertTrue($admin->can('viewAny', User::class));
        $this->assertTrue($admin->can('create', User::class));
        $this->assertTrue($admin->can('deactivate', $otherUser));
        $this->assertFalse($admin->can('deactivate', $admin));

        $this->assertFalse($otherUser->can('viewAny', User::class));
        $this->assertTrue($otherUser->can('view', $otherUser));
        $this->assertFalse($otherUser->can('view', $admin));

        $this->assertTrue($admin->can('viewAny', ApplicationSetting::class));
        $this->assertTrue($admin->can('update', ApplicationSetting::class));
        $this->assertFalse($otherUser->can('update', ApplicationSetting::class));
        $this->assertFalse($management->can('viewAny', ApplicationSetting::class));

        $this->assertTrue($admin->can('viewAny', ActivityLog::class));
        $this->assertFalse($otherUser->can('viewAny', ActivityLog::class));

        $this->assertTrue(Gate::forUser($management)->allows('view-performance'));
        $this->assertTrue(Gate::forUser($management)->allows('export-reports'));
        $this->assertFalse(Gate::forUser($management)->allows('manage-settings'));
        $this->assertTrue(Gate::forUser($admin)->allows('manage-settings'));
        $this->assertTrue(Gate::forUser($admin)->allows('manage-users'));
    }
}
