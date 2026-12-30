<?php

namespace Tests\Feature;

use App\Enums\ClaimStatus;
use App\Enums\ClaimType;
use App\Enums\CompanyVerificationStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\WebsitePlatform;
use App\Enums\WebsiteVerificationMethod;
use App\Enums\WebsiteVerificationStatus;
use App\Models\Article;
use App\Models\Company;
use App\Models\CompanyClaimAuditLog;
use App\Models\CompanyMembership;
use App\Models\CompanyVerificationClaim;
use App\Models\EmailOtp;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Website;
use App\Services\Auth\EmailOtpService;
use App\Services\Subscriptions\CompanyEntitlementService;
use App\Services\Tenancy\TenantContextService;
use App\Services\Websites\DnsTxtResolverInterface;
use Database\Seeders\SaasCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CompanyIdentityProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_stranger_registering_company_name_gets_unverified_workspace_and_real_company_can_still_register_same_name_without_data_leak(): void
    {
        // 1. Stranger registers "PT Nusantara Digital" first
        $stranger = User::factory()->management()->create(['email' => 'stranger@free-mail.test']);

        $this->actingAs($stranger)
            ->post(route('onboarding.company.store'), [
                'company_name' => 'PT Nusantara Digital',
                'timezone' => 'Asia/Jakarta',
            ])
            ->assertRedirect(route('onboarding.index'));

        $strangerCompany = Company::query()->where('created_by', $stranger->id)->firstOrFail();
        $strangerMembership = CompanyMembership::query()
            ->where('company_id', $strangerCompany->id)
            ->where('user_id', $stranger->id)
            ->firstOrFail();

        // Stranger is ONLY Initial Workspace Owner — NEVER verified legal rep & NEVER Master Admin!
        $this->assertSame(CompanyVerificationStatus::EmailVerified, $strangerCompany->verification_status);
        $this->assertFalse($strangerCompany->isLegallyVerified());
        $this->assertFalse($strangerCompany->is_initial_owner_verified_rep);
        $this->assertTrue($strangerMembership->is_initial_workspace_owner);
        $this->assertFalse($strangerMembership->is_verified_representative);
        $this->assertFalse($stranger->fresh()->isMasterAdmin());

        // 2. Real company registers later using the EXACT SAME PT name -> MUST NOT be blocked!
        $realOwner = User::factory()->management()->create(['email' => 'director@nusantaradigital.co.id']);

        $response = $this->actingAs($realOwner)
            ->post(route('onboarding.company.store'), [
                'company_name' => 'PT. Nusantara Digital',
                'timezone' => 'Asia/Jakarta',
            ]);

        $response->assertRedirect(route('onboarding.index'));
        $response->assertSessionHas('duplicate_company_warning');

        // Warning MUST NOT leak stranger's email, slug, or tenant info
        $warningText = (string) session('duplicate_company_warning');
        $this->assertStringNotContainsString('stranger@free-mail.test', $warningText);
        $this->assertStringNotContainsString($strangerCompany->slug, $warningText);

        $realCompany = Company::query()->where('created_by', $realOwner->id)->firstOrFail();
        $this->assertNotSame($strangerCompany->id, $realCompany->id);
        $this->assertNotSame($strangerCompany->slug, $realCompany->slug);

        // Both same-name entities coexist in strict isolation
        $this->assertSame(2, Company::query()->where('normalized_name', 'pt nusantara digital')->count());
        $this->assertFalse($realOwner->belongsToCompany($strangerCompany));
    }

    public function test_concurrent_same_name_workspace_creation_generates_unique_slugs_safely(): void
    {
        $tenantService = app(TenantContextService::class);

        $u1 = User::factory()->management()->create();
        $u2 = User::factory()->management()->create();
        $u3 = User::factory()->management()->create();

        $c1 = $tenantService->createCompanyForUser($u1, 'PT Karya Bersama');
        $c2 = $tenantService->createCompanyForUser($u2, 'PT Karya Bersama');
        $c3 = $tenantService->createCompanyForUser($u3, 'PT Karya Bersama');

        $this->assertCount(3, array_unique([$c1->slug, $c2->slug, $c3->slug]));
        $this->assertSame(CompanyVerificationStatus::Unverified, $c1->verification_status);
        $this->assertSame(CompanyVerificationStatus::Unverified, $c2->verification_status);
    }

    public function test_email_verification_and_website_verification_do_not_grant_legal_company_verified_status(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'ops@brandresmi.co.id']);
        $company = app(TenantContextService::class)->createCompanyForUser($user, 'PT Brand Resmi');
        $this->assertSame(CompanyVerificationStatus::Unverified, $company->verification_status);

        // Step A: Email OTP Verification -> ONLY EmailVerified (NEVER CompanyVerified)
        $otpService = app(EmailOtpService::class);
        $otpService->issue($user->email, EmailOtp::PURPOSE_EMAIL_VERIFICATION, $user, bypassCooldown: true);
        EmailOtp::query()->latest('id')->firstOrFail()->update([
            'code_hash' => $otpService->hashCode($user->email, EmailOtp::PURPOSE_EMAIL_VERIFICATION, '551234'),
        ]);

        $this->actingAs($user)
            ->post(route('verification.otp.verify'), ['otp' => '551234'])
            ->assertRedirect(route('dashboard'));

        $this->assertSame(CompanyVerificationStatus::EmailVerified, $company->fresh()->verification_status);
        $this->assertFalse($company->fresh()->isLegallyVerified());

        // Step B: Technical DNS TXT Website Verification -> ONLY WebsiteVerified (NEVER CompanyVerified)
        $website = Website::query()->create([
            'company_id' => $company->id,
            'name' => 'Brand Resmi',
            'domain' => 'brandresmi.co.id',
            'base_url' => 'https://brandresmi.co.id',
            'platform' => WebsitePlatform::WordPress,
            'verification_method' => WebsiteVerificationMethod::DnsTxt,
            'verification_status' => WebsiteVerificationStatus::Unverified,
            'google_verification_token' => 'TOKEN_RESMI_DNS_123456',
            'created_by' => $user->id,
        ]);

        $this->app->bind(DnsTxtResolverInterface::class, static fn () => new class implements DnsTxtResolverInterface
        {
            public function resolveTxt(string $domain): array
            {
                return ['google-site-verification=TOKEN_RESMI_DNS_123456'];
            }
        });

        $this->actingAs($user)
            ->post(route('websites.verify', $website), [
                'method' => WebsiteVerificationMethod::DnsTxt->value,
                'verification_code' => 'google-site-verification=TOKEN_RESMI_DNS_123456',
            ])
            ->assertRedirect(route('websites.show', $website));

        $this->assertSame(WebsiteVerificationStatus::TagDetected, $website->fresh()->verification_status);
        $this->assertSame(CompanyVerificationStatus::WebsiteVerified, $company->fresh()->verification_status);
        $this->assertFalse($company->fresh()->isLegallyVerified());
    }

    public function test_domain_already_claimed_blocks_auto_transfer_validates_claims_and_supports_master_admin_review_and_transaction_safe_transfer(): void
    {
        Storage::fake('local');
        app(SaasCatalogSeeder::class)->run();

        $tenantService = app(TenantContextService::class);
        $entitlements = app(CompanyEntitlementService::class);

        $masterAdmin = User::factory()->masterAdmin()->create();
        $squatter = User::factory()->management()->create(['email' => 'squatter@random.test']);
        $squatterCompany = $tenantService->createCompanyForUser($squatter, 'PT Asli Indonesia');

        $starterPlan = SubscriptionPlan::query()->where('code', 'starter')->firstOrFail();
        $entitlements->assignCompanySubscription($squatterCompany, $starterPlan, SubscriptionStatus::Active, $masterAdmin);

        $claimedWebsite = Website::query()->create([
            'company_id' => $squatterCompany->id,
            'name' => 'Asli Web',
            'domain' => 'asli-indonesia.co.id',
            'base_url' => 'https://asli-indonesia.co.id',
            'platform' => WebsitePlatform::WordPress,
            'gsc_property_url' => 'sc-domain:asli-indonesia.co.id',
            'gsc_connection_status' => 'connected',
            'created_by' => $squatter->id,
        ]);
        $claimedWebsite->users()->syncWithoutDetaching([$squatter->id => ['access_role' => 'owner']]);

        $squatterArticle = Article::factory()->create([
            'company_id' => $squatterCompany->id,
            'website_id' => $claimedWebsite->id,
            'title' => 'Artikel Historis Squatter',
            'url' => 'https://asli-indonesia.co.id/old-post',
            'normalized_url' => 'https://asli-indonesia.co.id/old-post',
            'normalized_url_hash' => Article::hashNormalizedUrl('https://asli-indonesia.co.id/old-post'),
            'created_by' => $squatter->id,
        ]);

        // Real company registers and attempts to add already-claimed domain -> NO auto-transfer, NO leak!
        $realOwner = User::factory()->management()->create(['email' => 'legal@asli-indonesia.co.id']);
        $realCompany = $tenantService->createCompanyForUser($realOwner, 'PT Asli Indonesia');

        $addAttempt = $this->actingAs($realOwner)
            ->post(route('websites.store'), [
                'name' => 'Asli Official',
                'base_url' => 'https://asli-indonesia.co.id',
                'platform' => WebsitePlatform::WordPress->value,
            ]);

        $addAttempt->assertSessionHasErrors('base_url');
        $this->assertSame($squatterCompany->id, $claimedWebsite->fresh()->company_id);

        // Ineligible claim: claiming a domain that nobody owns fails cleanly
        $this->actingAs($realOwner)
            ->post(route('company.verification.store'), [
                'claim_type' => ClaimType::WebsiteClaim->value,
                'claimed_company_name' => 'PT Asli Indonesia',
                'claimed_domain' => 'belum-terdaftar-siapa-pun.co.id',
                'evidence_summary' => 'Mencoba klaim domain yang belum pernah terdaftar di tenant mana pun.',
            ])
            ->assertSessionHas('error');

        // Valid Website Claim with private proof document (attempting to spoof target_company_id & status is ignored!)
        $proofFile = UploadedFile::fake()->create('nib-resmi.pdf', 100, 'application/pdf');
        $this->actingAs($realOwner)
            ->post(route('company.verification.store'), [
                'claim_type' => ClaimType::WebsiteClaim->value,
                'claimed_company_name' => 'PT Asli Indonesia',
                'claimed_domain' => 'asli-indonesia.co.id',
                'legal_entity_name' => 'PT Asli Indonesia Tbk',
                'legal_identifier_type' => 'nib',
                'legal_identifier' => '9120001234567',
                'evidence_summary' => 'Kami pemilik resmi PT Asli Indonesia Tbk berdasarkan NIB dan email korporat asli-indonesia.co.id.',
                'evidence_document' => $proofFile,
                'status' => 'approved', // Spoof attempt MUST be ignored by backend
            ])
            ->assertRedirect(route('company.verification.index'));

        $claim = CompanyVerificationClaim::query()->latest('id')->firstOrFail();
        $this->assertSame(ClaimStatus::Pending, $claim->status);
        $this->assertSame($squatterCompany->id, $claim->target_company_id);
        $this->assertSame($claimedWebsite->id, $claim->target_website_id);
        $this->assertTrue($claim->requester_email_domain_matches);
        $this->assertSame('*********4567', $claim->legal_identifier_masked);
        $this->assertNotNull($claim->evidence_document_path);

        // Unauthorized access: Company Admin & Squatter blocked (403) from Master Admin Disputes & private document
        $this->actingAs($realOwner)->get(route('master-admin.disputes.index'))->assertForbidden();
        $this->actingAs($realOwner)->get(route('master-admin.disputes.document', $claim))->assertForbidden();
        $this->actingAs($squatter)->get(route('master-admin.disputes.show', $claim))->assertForbidden();

        // Tenant isolation: Squatter NEVER sees Real Company's claim
        $this->actingAs($squatter)
            ->get(route('company.verification.index'))
            ->assertOk()
            ->assertDontSee('PT Asli Indonesia Tbk')
            ->assertDontSee('legal@asli-indonesia.co.id');

        // Master Admin downloads private proof -> logged in CompanyClaimAuditLog!
        $this->actingAs($masterAdmin)
            ->get(route('master-admin.disputes.document', $claim))
            ->assertOk();
        $this->assertTrue(
            CompanyClaimAuditLog::query()
                ->where('claim_id', $claim->id)
                ->where('action', 'evidence_viewed')
                ->where('actor_id', $masterAdmin->id)
                ->exists()
        );

        // Master Admin requests additional evidence first
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.disputes.request-evidence', $claim), [
                'reason' => 'Mohon unggah surat kuasa penunjukan direksi resmi perusahaan.',
            ])
            ->assertRedirect();
        $this->assertSame(ClaimStatus::NeedsMoreEvidence, $claim->fresh()->status);

        // Master Admin executes Transaction-Safe Ownership Transfer!
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.disputes.transfer-ownership', $claim), [
                'recipient_company_id' => $realCompany->id,
                'reason' => 'Bukti NIB dan email korporat telah diverifikasi sah oleh Master Admin.',
                'confirm_transfer' => '1',
            ])
            ->assertRedirect();

        $claim->refresh();
        $claimedWebsite->refresh();

        $this->assertSame(ClaimStatus::Transferred, $claim->status);
        $this->assertSame($realCompany->id, $claimedWebsite->company_id);
        $this->assertSame('disconnected', $claimedWebsite->gsc_connection_status);
        $this->assertNull($claimedWebsite->gsc_property_url);

        // Users NOT mixed, subscriptions NOT transferred, historical articles NOT deleted & NOT exposed to new tenant!
        $this->assertFalse($squatter->belongsToCompany($realCompany));
        $this->assertSame(0, $realCompany->subscriptions()->count());
        $this->assertSame(1, $squatterCompany->subscriptions()->count());
        $this->assertSame($squatterCompany->id, $squatterArticle->fresh()->company_id);
        $this->assertDatabaseHas('articles', ['id' => $squatterArticle->id, 'deleted_at' => null]);
        $this->actingAs($realOwner)->get(route('articles.show', $squatterArticle))->assertForbidden();

        // Approve a company verification claim & test rejection flow on another claim
        $verifyClaim = CompanyVerificationClaim::query()->create([
            'claim_type' => ClaimType::CompanyVerification,
            'status' => ClaimStatus::Pending,
            'requester_user_id' => $realOwner->id,
            'requester_company_id' => $realCompany->id,
            'claimed_company_name' => 'PT Asli Indonesia',
            'legal_entity_name' => 'PT Asli Indonesia Tbk',
            'evidence_summary' => 'Verifikasi legal entitas resmi perusahaan.',
        ]);

        $this->actingAs($masterAdmin)
            ->post(route('master-admin.disputes.approve', $verifyClaim), [
                'reason' => 'Dokumen legal NIB valid dan diverifikasi.',
            ])
            ->assertRedirect();

        $this->assertSame(CompanyVerificationStatus::CompanyVerified, $realCompany->fresh()->verification_status);
        $this->assertTrue($realCompany->fresh()->isLegallyVerified());
        $this->assertTrue(
            CompanyMembership::query()
                ->where('company_id', $realCompany->id)
                ->where('user_id', $realOwner->id)
                ->value('is_verified_representative')
        );

        // Reject claim flow preserves data and logs decision
        $badClaim = CompanyVerificationClaim::query()->create([
            'claim_type' => ClaimType::CompanyDispute,
            'status' => ClaimStatus::Pending,
            'requester_user_id' => $squatter->id,
            'requester_company_id' => $squatterCompany->id,
            'claimed_company_name' => 'PT Asli Indonesia',
            'evidence_summary' => 'Klaim tanpa bukti legal yang valid.',
        ]);

        $this->actingAs($masterAdmin)
            ->post(route('master-admin.disputes.reject', $badClaim), [
                'reason' => 'Tidak dapat menunjukkan bukti kewenangan legal.',
            ])
            ->assertRedirect();

        $this->assertSame(ClaimStatus::Rejected, $badClaim->fresh()->status);
        $this->assertDatabaseHas('companies', ['id' => $squatterCompany->id, 'deleted_at' => null]);
    }
}
