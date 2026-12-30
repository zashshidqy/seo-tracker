<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\SubscriptionStatus;
use App\Enums\WebsitePlatform;
use App\Models\AccountRecoveryRequest;
use App\Models\AddOn;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\SubscriptionPlan;
use App\Models\SupportSession;
use App\Models\User;
use App\Models\Website;
use App\Services\Subscriptions\CompanyEntitlementService;
use App\Services\Tenancy\InternalWorkspaceService;
use App\Services\Tenancy\TenantContextService;
use Database\Seeders\SaasCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterAdminInternalWorkspaceAndPlansTest extends TestCase
{
    use RefreshDatabase;

    public function test_internal_workspace_finds_existing_without_duplicating_and_enforces_master_admin_only(): void
    {
        $masterAdmin = User::factory()->masterAdmin()->create(['password' => 'MasterSecret#2026']);
        $nonMaster = User::factory()->admin()->create();
        $staff = User::factory()->seoStaff()->create();

        // Non-Master Admins strictly forbidden (403)
        foreach ([$nonMaster, $staff] as $blocked) {
            $this->actingAs($blocked)->get(route('master-admin.internal-workspace.index'))->assertForbidden();
            $this->actingAs($blocked)->post(route('master-admin.internal-workspace.provision'), ['name' => 'Hack'])->assertForbidden();
        }

        // Provisioning twice is idempotent and never creates a duplicate Internal Workspace
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.internal-workspace.provision'), ['name' => 'Asatech Internal'])
            ->assertRedirect(route('master-admin.internal-workspace.index'));

        $this->actingAs($masterAdmin)
            ->post(route('master-admin.internal-workspace.provision'), ['name' => 'Duplicate Attempt'])
            ->assertRedirect(route('master-admin.internal-workspace.index'));

        $this->assertSame(1, Company::query()->where('is_internal', true)->count());

        $internal = Company::query()->where('is_internal', true)->firstOrFail();
        Website::query()->create([
            'company_id' => $internal->id,
            'name' => 'Asatech',
            'domain' => 'asatechid.com',
            'base_url' => 'https://asatechid.com',
            'platform' => WebsitePlatform::WordPress,
            'created_by' => $masterAdmin->id,
        ]);

        $page = $this->actingAs($masterAdmin)->get(route('master-admin.internal-workspace.index'));
        $page->assertOk();
        $page->assertSee('Asatech Internal');
        $page->assertSee('asatechid.com');
        $page->assertDontSee('MasterSecret#2026');
    }

    public function test_secure_support_session_defaults_to_read_only_blocks_mutations_requires_step_up_for_write_and_expires(): void
    {
        $masterAdmin = User::factory()->masterAdmin()->create(['password' => 'MasterSecret#2026']);
        $internal = app(InternalWorkspaceService::class)->provisionInternalWorkspace($masterAdmin, 'Asatech Internal');

        // 1. Open in READ-ONLY mode (default)
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.internal-workspace.open'), [
                'access_mode' => SupportSession::MODE_READ_ONLY,
                'duration_minutes' => 30,
                'reason' => 'Audit kesehatan SEO asatechid.com',
            ])
            ->assertRedirect(route('dashboard'));

        $session = SupportSession::query()->latest('id')->firstOrFail();
        $this->assertTrue($session->isReadOnly());
        $this->assertTrue($session->isActive());

        // Permanent banner displays READ-ONLY SUPPORT
        $this->actingAs($masterAdmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('READ-ONLY SUPPORT')
            ->assertSee('Asatech Internal');

        // Mutating POST to customer workspace is BLOCKED during Read-Only Support Session
        $this->actingAs($masterAdmin)
            ->post(route('websites.store'), [
                'name' => 'Should Block',
                'base_url' => 'https://blocked-readonly.example.com',
                'platform' => WebsitePlatform::WordPress->value,
            ])
            ->assertSessionHas('error');
        $this->assertDatabaseMissing('websites', ['domain' => 'blocked-readonly.example.com']);

        // Manual exit closes DB SupportSession cleanly
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.support-exit'))
            ->assertRedirect();
        $this->assertNotNull($session->fresh()->ended_at);
        $this->assertSame('manual_exit', $session->fresh()->ended_reason);

        // 2. Requesting READ-WRITE mode with WRONG step-up password is REJECTED
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.internal-workspace.open'), [
                'access_mode' => SupportSession::MODE_READ_WRITE,
                'duration_minutes' => 15,
                'reason' => 'Perbaikan urgent internal',
                'confirm_password' => 'WrongPassword!',
            ])
            ->assertSessionHas('error');

        // 3. Requesting READ-WRITE mode with VALID step-up password succeeds
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.internal-workspace.open'), [
                'access_mode' => SupportSession::MODE_READ_WRITE,
                'duration_minutes' => 15,
                'reason' => 'Perbaikan urgent internal',
                'confirm_password' => 'MasterSecret#2026',
            ])
            ->assertRedirect(route('dashboard'));

        $writeSession = SupportSession::query()->latest('id')->firstOrFail();
        $this->assertFalse($writeSession->isReadOnly());

        // Auto-expiry when timestamp passes TTL
        $writeSession->update(['expires_at' => now()->subMinute()]);
        $ctx = app(TenantContextService::class)->supportContext($masterAdmin, request());
        $this->assertNull($ctx);
    }

    public function test_account_recovery_review_handles_inaccessible_local_email_and_emergency_unlock_with_step_up_auth(): void
    {
        $masterAdmin = User::factory()->masterAdmin()->create(['password' => 'MasterSecret#2026']);
        $internal = app(InternalWorkspaceService::class)->provisionInternalWorkspace($masterAdmin, 'Asatech Internal');

        $lostStaff = User::factory()->seoStaff()->inactive()->create([
            'name' => 'Staff Asatech',
            'email' => 'staff@demo.local',
            'active_company_id' => $internal->id,
        ]);
        CompanyMembership::query()->create([
            'company_id' => $internal->id,
            'user_id' => $lostStaff->id,
            'role' => CompanyRole::SeoStaff,
            'is_active' => false,
            'joined_at' => now(),
        ]);

        // 1. Official Password Reset OTP can be initiated by Master Admin (never reveals password)
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.internal-workspace.users.password-reset', $lostStaff), [
                'reason' => 'Staff lupa password akun internal',
            ])
            ->assertRedirect();

        // 2. Initiate Account Recovery Review for inaccessible `.local` email -> stays Pending Review
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.internal-workspace.users.recovery', $lostStaff), [
                'recovery_type' => AccountRecoveryRequest::TYPE_INACCESSIBLE_EMAIL,
                'proposed_email' => 'staff.resmi@gmail.com',
                'reason' => 'Email demo.local tidak memiliki inbox eksternal untuk menerima OTP reset password.',
                'verification_evidence' => 'Diverifikasi langsung oleh pemilik platform dan tim HR internal Asatech.',
            ])
            ->assertRedirect();

        $recovery = AccountRecoveryRequest::query()
            ->where('target_user_id', $lostStaff->id)
            ->where('recovery_type', AccountRecoveryRequest::TYPE_INACCESSIBLE_EMAIL)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(AccountRecoveryRequest::STATUS_PENDING_REVIEW, $recovery->status);
        $this->assertSame('staff@demo.local', $lostStaff->fresh()->email);

        // Wrong step-up password refuses resolution
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.internal-workspace.recoveries.resolve', $recovery), [
                'decision' => 'approve',
                'decision_notes' => 'Disetujui',
                'confirm_password' => 'SalahPassword',
            ])
            ->assertSessionHas('error');
        $this->assertSame('staff@demo.local', $lostStaff->fresh()->email);

        // Valid step-up password completes recovery, updates email, clears verification & issues official OTP
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.internal-workspace.recoveries.resolve', $recovery), [
                'decision' => 'approve',
                'decision_notes' => 'Identitas diverifikasi oleh Master Admin.',
                'confirm_password' => 'MasterSecret#2026',
            ])
            ->assertSessionHas('status');

        $this->assertSame(AccountRecoveryRequest::STATUS_COMPLETED, $recovery->fresh()->status);
        $this->assertSame('staff.resmi@gmail.com', $lostStaff->fresh()->email);
        $this->assertNull($lostStaff->fresh()->email_verified_at);

        // 3. Emergency unlock reactivates deactivated staff account
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.internal-workspace.users.recovery', $lostStaff), [
                'recovery_type' => AccountRecoveryRequest::TYPE_ACCOUNT_REACTIVATION,
                'reason' => 'Reaktivasi akun staf internal setelah verifikasi selesai.',
                'verification_evidence' => 'Konfirmasi langsung dari pimpinan divisi.',
            ])
            ->assertRedirect();

        $unlockReq = AccountRecoveryRequest::query()
            ->where('recovery_type', AccountRecoveryRequest::TYPE_ACCOUNT_REACTIVATION)
            ->latest('id')
            ->firstOrFail();

        $this->actingAs($masterAdmin)
            ->post(route('master-admin.internal-workspace.recoveries.resolve', $unlockReq), [
                'decision' => 'approve',
                'decision_notes' => 'Akun diaktifkan kembali.',
                'confirm_password' => 'MasterSecret#2026',
            ])
            ->assertSessionHas('status');

        $this->assertTrue($lostStaff->fresh()->isActive());
    }

    public function test_plans_and_addons_create_edit_duplicate_toggle_archive_and_snapshot_protects_existing_subscriptions(): void
    {
        app(SaasCatalogSeeder::class)->run();

        $masterAdmin = User::factory()->masterAdmin()->create();
        $clientOwner = User::factory()->management()->create();
        $company = app(TenantContextService::class)->createCompanyForUser($clientOwner, 'PT Pelanggan Snapshot');

        // 1. Create Plan with features & limits
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.plans.store'), [
                'name' => 'Agency Scale',
                'code' => 'agency_scale',
                'description' => 'Untuk agensi dengan banyak website.',
                'billing_cycle' => 'monthly',
                'price_amount' => 499000,
                'trial_days' => 14,
                'max_websites' => 10,
                'max_users' => 15,
                'max_crawls_per_month' => 500,
                'ai_credits_monthly' => 300,
                'history_retention_days' => 365,
                'status' => 'active',
                'features' => ['seo_checker', 'reports', 'ai_assistant'],
            ])
            ->assertSessionHas('status');

        $plan = SubscriptionPlan::query()->where('code', 'agency_scale')->firstOrFail();
        $this->assertSame('active', $plan->status);
        $this->assertTrue($plan->hasFeature('seo_checker'));
        $this->assertFalse($plan->hasFeature('ranking_monitor'));

        // Assign plan to company -> stores immutable plan_snapshot!
        $entitlements = app(CompanyEntitlementService::class);
        $sub = $entitlements->assignCompanySubscription($company, $plan, SubscriptionStatus::Active, $masterAdmin);
        $this->assertSame(10, $sub->plan_snapshot['max_websites']);

        // 2. Edit plan limits/price later -> existing active subscription STILL retains snapshot limit (10)!
        $this->actingAs($masterAdmin)
            ->put(route('master-admin.plans.update', $plan), [
                'name' => 'Agency Scale v2',
                'price_amount' => 699000,
                'trial_days' => 14,
                'max_websites' => 5,
                'max_users' => 10,
                'max_crawls_per_month' => 300,
                'ai_credits_monthly' => 150,
                'status' => 'active',
            ])
            ->assertSessionHas('status');

        $this->assertSame(10, $entitlements->effectiveLimit($company, 'max_websites'));

        // 3. Duplicate, Toggle, Archive Plan cleanly without deleting existing subscriptions
        $this->actingAs($masterAdmin)->post(route('master-admin.plans.duplicate', $plan))->assertSessionHas('status');
        $this->assertSame(2, SubscriptionPlan::query()->where('name', 'like', 'Agency Scale%')->count());

        $this->actingAs($masterAdmin)->patch(route('master-admin.plans.toggle', $plan))->assertSessionHas('status');
        $this->assertSame('draft', $plan->fresh()->status);

        $this->actingAs($masterAdmin)->post(route('master-admin.plans.archive', $plan))->assertSessionHas('status');
        $this->assertSame('archived', $plan->fresh()->status);
        $this->assertDatabaseHas('subscriptions', ['id' => $sub->id, 'company_id' => $company->id]);

        // 4. Add-ons duplicate, toggle (IDR 0 guard), archive
        $addon = AddOn::query()->where('code', 'extra_website')->firstOrFail();
        $this->actingAs($masterAdmin)->post(route('master-admin.add-ons.duplicate', $addon))->assertSessionHas('status');
        $this->actingAs($masterAdmin)->patch(route('master-admin.add-ons.toggle', $addon))->assertSessionHas('error'); // IDR 0 guard
        $this->actingAs($masterAdmin)->post(route('master-admin.add-ons.archive', $addon))->assertSessionHas('status');
        $this->assertSame('archived', $addon->fresh()->status);
    }
}
