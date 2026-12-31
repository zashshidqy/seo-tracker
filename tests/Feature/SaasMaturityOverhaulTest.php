<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Enums\WebsitePlatform;
use App\Models\Article;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\CustomerLead;
use App\Models\KeywordInventoryItem;
use App\Models\KeywordPageAppearance;
use App\Models\KeywordSerpResult;
use App\Models\SerpProviderConfig;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\SupportTicket;
use App\Models\TrialAbuseEvent;
use App\Models\User;
use App\Models\Website;
use App\Services\Security\PhoneNumberNormalizer;
use App\Services\Security\TrialAbuseService;
use App\Services\Serp\SerperSerpProvider;
use App\Services\Serp\SerpSnapshotService;
use App\Services\Subscriptions\CompanyEntitlementService;
use App\Services\Subscriptions\SubscriptionSettingsService;
use App\Services\Subscriptions\TrialLifecycleService;
use Database\Seeders\SaasCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SaasMaturityOverhaulTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_captures_e164_phone_separate_marketing_consent_lead_and_allows_revocation(): void
    {
        // Reject invalid phone when submitted from registration form
        $this->post(route('register.store'), [
            'phone_field_present' => '1',
            'name' => 'Rina Wijaya',
            'company_name' => 'PT Sinar Digital',
            'email' => 'rina@sinardigital.test',
            'phone_country_code' => '+62',
            'phone_number' => '123',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'accept_terms' => '1',
        ])->assertSessionHasErrors('phone_number');

        // Valid registration with E.164 normalization & explicit opt-in marketing consent
        $this->post(route('register.store'), [
            'phone_field_present' => '1',
            'name' => 'Rina Wijaya',
            'company_name' => 'PT Sinar Digital',
            'email' => 'rina@sinardigital.test',
            'phone_country_code' => '+62',
            'phone_number' => '0812-3456-7890',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'accept_terms' => '1',
            'marketing_consent' => '1',
            'plan_interest' => 'free_trial',
        ])->assertRedirect(route('verification.otp.show'));

        $user = User::query()->where('email', 'rina@sinardigital.test')->firstOrFail();
        $this->assertSame('+6281234567890', $user->phone_e164);
        $this->assertTrue($user->marketing_consent);
        $this->assertNotNull($user->marketing_consent_at);
        $this->assertNotNull($user->marketing_consent_version);

        $lead = CustomerLead::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('PT Sinar Digital', $lead->company_name);
        $this->assertSame('+6281234567890', $lead->phone_e164);
        $this->assertTrue($lead->marketing_consent);

        // Tenant cannot access Master Admin Customer Leads
        $this->actingAs($user)->get(route('master-admin.leads.index'))->assertForbidden();

        // User can revoke marketing consent anytime
        $this->actingAs($user)
            ->patch(route('profile.marketing-consent.update'), ['marketing_consent' => '0'])
            ->assertRedirect(route('profile.show'));

        $this->assertFalse($user->fresh()->marketing_consent);
        $this->assertNotNull($user->fresh()->marketing_consent_revoked_at);
        $this->assertSame('unsubscribed', $lead->fresh()->lead_status);

        // Direct normalizer check
        $norm = app(PhoneNumberNormalizer::class)->normalize('+65', '9123 4567');
        $this->assertTrue($norm['ok']);
        $this->assertSame('+6591234567', $norm['e164']);
    }

    public function test_ip_anti_abuse_uses_hmac_caps_single_ip_signal_and_supports_master_admin_exemption(): void
    {
        $abuse = app(TrialAbuseService::class);
        $rawIp = '203.0.113.42';

        // Simulate 4 signups from same shared office IP -> single IP signal MUST NOT hard-block (capped at review_required)
        for ($i = 1; $i <= 4; $i++) {
            $res = $abuse->evaluateSignup(ipAddress: $rawIp, email: "staff{$i}@office-nat.id");
            $this->assertTrue($res['allowed'], "Shared IP signup #{$i} should not be hard-blocked on single IP signal alone");
            $this->assertSame('203.0.113.0/24', $res['event']->ip_prefix);
            $this->assertSame(64, strlen($res['event']->ip_hmac));
            $this->assertNotSame($rawIp, $res['event']->ip_hmac);
        }

        // Multi-signal combination (IP burst + reused phone + disposable email) triggers restriction
        User::factory()->create(['phone_e164' => '+6281111222233']);
        $multi = $abuse->evaluateSignup(
            ipAddress: $rawIp,
            email: 'throwaway@mailinator.com',
            phoneE164: '+6281111222233',
        );
        $this->assertFalse($multi['allowed']);
        $this->assertContains($multi['decision'], [
            TrialAbuseEvent::DECISION_TEMPORARY_RESTRICTED,
            TrialAbuseEvent::DECISION_CONFIRMED_ABUSE,
        ]);

        // Master Admin grants exemption (allowlist) -> subsequent signup succeeds cleanly
        $master = User::factory()->masterAdmin()->create();
        $this->actingAs($master)
            ->post(route('master-admin.abuse.review', $multi['event']), [
                'action' => 'exempt',
                'review_notes' => 'Verified corporate NAT gateway',
            ])
            ->assertRedirect(route('master-admin.abuse.index'));

        $afterExempt = $abuse->evaluateSignup(
            ipAddress: $rawIp,
            email: 'verified-corp@company.id',
            phoneE164: '+6281111222233',
        );
        $this->assertTrue($afterExempt['allowed']);
        $this->assertSame(TrialAbuseEvent::DECISION_NORMAL, $afterExempt['decision']);
    }

    public function test_seven_day_trial_ten_article_limit_sidebar_countdown_and_safe_auto_lifecycle(): void
    {
        $this->seed(SaasCatalogSeeder::class);

        $settings = app(SubscriptionSettingsService::class);
        $this->assertSame(7, $settings->defaultTrialDays());
        $this->assertSame(10, $settings->trialMaxArticles());
        $this->assertSame(7, $settings->gracePeriodDays());
        $this->assertSame(30, $settings->retentionPurgeDays());

        $master = User::factory()->masterAdmin()->create();
        $companyOwner = User::factory()->create(['role' => UserRole::Management, 'is_active' => true]);
        $staff = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $company = Company::query()->create([
            'name' => 'PT Trial Uji',
            'slug' => 'pt-trial-uji',
            'status' => 'trial',
            'is_internal' => false,
            'created_by' => $companyOwner->id,
        ]);
        CompanyMembership::query()->create(['company_id' => $company->id, 'user_id' => $companyOwner->id, 'role' => CompanyRole::CompanyAdmin, 'is_active' => true]);
        CompanyMembership::query()->create(['company_id' => $company->id, 'user_id' => $staff->id, 'role' => CompanyRole::SeoStaff, 'is_active' => true]);
        $companyOwner->update(['active_company_id' => $company->id]);
        $staff->update(['active_company_id' => $company->id]);

        $trialPlan = SubscriptionPlan::query()->where('code', 'free_trial')->firstOrFail();
        $this->assertSame(7, (int) $trialPlan->trial_days);
        $this->assertSame(10, (int) $trialPlan->max_articles);

        $entitlements = app(CompanyEntitlementService::class);
        $subscription = $entitlements->assignCompanySubscription(
            company: $company,
            plan: $trialPlan,
            status: SubscriptionStatus::Trial,
            actor: $companyOwner,
        );

        // Seed 10 canonical articles -> 11th article MUST be blocked by backend limit
        config()->set('seo.allowed_hosts', ['trial-uji.example.test']);
        for ($i = 1; $i <= 10; $i++) {
            Article::factory()->create([
                'company_id' => $company->id,
                'normalized_url' => "https://trial-uji.example.test/artikel-{$i}",
                'normalized_url_hash' => hash('sha256', "https://trial-uji.example.test/artikel-{$i}"),
                'is_active' => true,
            ]);
        }

        $check11 = $entitlements->checkLimit($company, 'max_articles', 10);
        $this->assertFalse($check11['allowed']);

        // Sidebar countdown visible to Company Admin WITH Upgrade CTA, and to Staff WITHOUT Upgrade CTA
        $ownerSummary = $entitlements->sidebarSubscriptionSummary($company, $companyOwner);
        $staffSummary = $entitlements->sidebarSubscriptionSummary($company, $staff);
        $this->assertSame('TRIAL', $ownerSummary['status_label']);
        $this->assertSame(7, $ownerSummary['remaining_days']);
        $this->assertTrue($ownerSummary['can_upgrade']);
        $this->assertFalse($staffSummary['can_upgrade']);

        // Expire trial -> transitions cleanly to GracePeriod with deletion_scheduled_at (data retained!)
        $subscription->update(['trial_ends_at' => now()->subHour()]);
        $resolved = $entitlements->resolveForCompany($company);
        $this->assertSame(SubscriptionStatus::GracePeriod, $resolved->status);
        $this->assertNotNull($resolved->deletion_scheduled_at);
        $this->assertSame(10, Article::query()->where('company_id', $company->id)->count());

        // Upgrading during Grace Period cancels scheduled deletion and preserves all 10 articles
        $starterPlan = SubscriptionPlan::query()->where('code', 'starter')->firstOrFail();
        $upgraded = $entitlements->assignCompanySubscription(
            company: $company,
            plan: $starterPlan,
            status: SubscriptionStatus::Active,
            actor: $master,
        );
        $this->assertNull($upgraded->deletion_scheduled_at);
        $this->assertSame(10, Article::query()->where('company_id', $company->id)->count());

        // Separate expired company past grace & retention is safely purged without touching PT Trial Uji!
        $expiredCompany = Company::query()->create([
            'name' => 'PT Expired Purge',
            'slug' => 'pt-expired-purge',
            'status' => 'trial',
            'is_internal' => false,
            'created_by' => $master->id,
        ]);
        Article::factory()->create(['company_id' => $expiredCompany->id]);
        $expiredSub = Subscription::query()->create([
            'company_id' => $expiredCompany->id,
            'user_id' => $master->id,
            'subscription_plan_id' => $trialPlan->id,
            'status' => SubscriptionStatus::Expired,
            'is_internal_exempt' => false,
            'grace_ends_at' => now()->subDays(25),
            'deletion_scheduled_at' => now()->subDay(),
        ]);

        $summary = app(TrialLifecycleService::class)->processAll();
        $this->assertSame(1, $summary['purged_companies']);
        $this->assertNotNull($expiredSub->fresh()->deleted_data_at);
        $this->assertSame(0, Article::withTrashed()->where('company_id', $expiredCompany->id)->count());
        // Upgraded company's 10 articles remain 100% untouched!
        $this->assertSame(10, Article::query()->where('company_id', $company->id)->count());

        // Master Admin can configure trial settings without code edits
        $this->actingAs($master)
            ->put(route('master-admin.trial-settings.update'), [
                'trial_days' => 10,
                'grace_period_days' => 5,
                'retention_purge_days' => 45,
                'trial_max_websites' => 2,
                'trial_max_articles' => 15,
                'trial_ai_credits_monthly' => 10,
                'trial_max_crawls_monthly' => 50,
                'allow_export_in_grace' => '1',
            ])
            ->assertRedirect();

        $this->assertSame(10, $settings->defaultTrialDays());
        $this->assertSame(15, $settings->trialMaxArticles());
        $this->assertSame(15, (int) $trialPlan->fresh()->max_articles);
    }

    public function test_serp_canonical_own_page_detection_and_marketplace_vs_sponsored_separation(): void
    {
        $admin = User::factory()->admin()->create();
        $company = Company::query()->create(['name' => 'PT Serp', 'slug' => 'pt-serp', 'status' => 'active', 'created_by' => $admin->id]);
        $admin->update(['active_company_id' => $company->id]);

        $website = Website::query()->create([
            'company_id' => $company->id,
            'name' => 'Alpha Tech',
            'domain' => 'alpha.example.test',
            'base_url' => 'https://alpha.example.test',
            'platform' => WebsitePlatform::WordPress,
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        $article = Article::factory()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'title' => 'Panduan Keamanan Jaringan',
            'normalized_url' => 'https://alpha.example.test/panduan-keamanan-jaringan',
            'normalized_url_hash' => hash('sha256', 'https://alpha.example.test/panduan-keamanan-jaringan'),
        ]);

        $keyword = KeywordInventoryItem::query()->create([
            'company_id' => $company->id,
            'website_id' => $website->id,
            'keyword' => 'jasa keamanan jaringan',
            'keyword_hash' => KeywordInventoryItem::hashKeyword('jasa keamanan jaringan'),
            'status' => 'active',
            'data_source' => 'manual',
            'created_by' => $admin->id,
        ]);

        // Canonical URL hash matches http/www/trailing-slash/utm variants to exact own article!
        $this->assertSame(
            KeywordPageAppearance::hashUrl('https://alpha.example.test/panduan-keamanan-jaringan'),
            KeywordPageAppearance::hashUrl('http://www.alpha.example.test/panduan-keamanan-jaringan/?utm_source=google&fbclid=123')
        );

        // Serper adapter separates explicit ads vs organic marketplaces
        Http::fake([
            SerperSerpProvider::ENDPOINT => Http::response([
                'organic' => [
                    ['position' => 1, 'link' => 'https://www.tokopedia.com/find/keamanan-jaringan', 'title' => 'Tokopedia'],
                    ['position' => 2, 'link' => 'https://rival-cyber.id/keamanan', 'title' => 'Rival Cyber'],
                    ['position' => 3, 'link' => 'http://www.alpha.example.test/panduan-keamanan-jaringan/?utm_source=google', 'title' => 'Alpha Panduan'],
                ],
                'ads' => [
                    ['position' => 1, 'link' => 'https://iklan-vendor.id/promo', 'title' => 'Promo Iklan'],
                ],
            ], 200),
        ]);

        $config = new SerpProviderConfig(['provider_key' => 'serper', 'encrypted_credentials' => ['api_key' => 'test-key']]);
        $serperRes = app(SerperSerpProvider::class)->search($config, 'jasa keamanan jaringan', 'ID', 'id', 'desktop', 20, null);
        $this->assertTrue($serperRes['ok']);
        // Organic Serper parser excludes paid ads from organic rows
        $this->assertCount(3, $serperRes['results']);

        // Explicitly marked sponsored row is flagged is_sponsored=true while organic marketplace stays is_sponsored=false
        $combinedRows = [
            ...$serperRes['results'],
            ['position' => 1, 'url' => 'https://iklan-vendor.id/promo', 'title' => 'Promo Iklan', 'result_type' => 'sponsored'],
        ];

        $snapshot = app(SerpSnapshotService::class)->persistSnapshotResults($keyword, 'serper', $combinedRows);
        $this->assertSame(3, $snapshot->best_own_position);
        $this->assertSame(1, $snapshot->own_pages_count);
        // True competitors summary excludes marketplace & sponsored by default (only rival-cyber.id)
        $this->assertSame(1, $snapshot->competitors_count);

        // Original marketplace row is preserved in DB and NOT misclassified as Sponsored!
        $tokopedia = KeywordSerpResult::query()->where('snapshot_id', $snapshot->id)->where('domain', 'www.tokopedia.com')->firstOrFail();
        $this->assertSame('marketplace', $tokopedia->domain_group);
        $this->assertFalse($tokopedia->is_sponsored);

        $ad = KeywordSerpResult::query()->where('snapshot_id', $snapshot->id)->where('domain', 'iklan-vendor.id')->firstOrFail();
        $this->assertTrue($ad->is_sponsored);

        // Own article was automatically matched via canonical hash!
        $appearance = KeywordPageAppearance::query()->where('keyword_inventory_item_id', $keyword->id)->firstOrFail();
        $this->assertSame($article->id, $appearance->article_id);
    }

    public function test_support_ticketing_enforces_tenant_isolation_and_hides_internal_notes_and_landing_is_dynamic(): void
    {
        $this->seed(SaasCatalogSeeder::class);

        $master = User::factory()->masterAdmin()->create();
        $userA = User::factory()->create(['role' => UserRole::Management, 'is_active' => true]);
        $userB = User::factory()->create(['role' => UserRole::Management, 'is_active' => true]);

        $compA = Company::query()->create(['name' => 'PT Alpha', 'slug' => 'pt-alpha', 'status' => 'active', 'created_by' => $userA->id]);
        $compB = Company::query()->create(['name' => 'PT Beta', 'slug' => 'pt-beta', 'status' => 'active', 'created_by' => $userB->id]);
        CompanyMembership::query()->create(['company_id' => $compA->id, 'user_id' => $userA->id, 'role' => CompanyRole::CompanyAdmin, 'is_active' => true]);
        CompanyMembership::query()->create(['company_id' => $compB->id, 'user_id' => $userB->id, 'role' => CompanyRole::CompanyAdmin, 'is_active' => true]);
        $userA->update(['active_company_id' => $compA->id]);
        $userB->update(['active_company_id' => $compB->id]);

        // Customer A opens ticket
        $this->actingAs($userA)
            ->post(route('support-tickets.store'), [
                'subject' => 'Bantuan Verifikasi Domain',
                'category' => 'verification',
                'priority' => 'high',
                'message' => 'Mohon bantu cek DNS TXT domain kami.',
            ])
            ->assertRedirect();

        $ticket = SupportTicket::query()->firstOrFail();

        // Customer B is strictly blocked (403)
        $this->actingAs($userB)->get(route('support-tickets.show', $ticket))->assertForbidden();

        // Master Admin adds BOTH a hidden internal note AND a public reply
        $this->actingAs($master)
            ->post(route('master-admin.tickets.messages.store', $ticket), [
                'body' => 'RAHASIA_INTERNAL_NOTE_AGENT_ONLY',
                'is_internal_note' => '1',
            ])
            ->assertRedirect(route('master-admin.tickets.show', $ticket));

        $this->actingAs($master)
            ->post(route('master-admin.tickets.messages.store', $ticket), [
                'body' => 'Halo, tim kami sedang memeriksa DNS Anda.',
                'is_internal_note' => '0',
            ])
            ->assertRedirect(route('master-admin.tickets.show', $ticket));

        // Customer A sees public reply but NEVER sees internal note!
        $this->actingAs($userA)
            ->get(route('support-tickets.show', $ticket))
            ->assertOk()
            ->assertSee('Halo, tim kami sedang memeriksa DNS Anda.')
            ->assertDontSee('RAHASIA_INTERNAL_NOTE_AGENT_ONLY');

        // Master Admin sees internal note
        $this->actingAs($master)
            ->get(route('master-admin.tickets.show', $ticket))
            ->assertOk()
            ->assertSee('RAHASIA_INTERNAL_NOTE_AGENT_ONLY');

        // Landing page (guest) shows dynamic 7-day trial & 10-article limit cleanly
        auth()->logout();
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Free Trial 7 Hari')
            ->assertSee('10 Artikel');
    }
}
