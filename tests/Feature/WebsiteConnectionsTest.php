<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\WebsitePlatform;
use App\Enums\WebsiteVerificationMethod;
use App\Enums\WebsiteVerificationStatus;
use App\Models\Article;
use App\Models\GscConnection;
use App\Models\User;
use App\Models\Website;
use App\Services\Seo\Crawler\DnsResolverInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebsiteConnectionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(DnsResolverInterface::class, static fn () => new class implements DnsResolverInterface
        {
            public function resolveAll(string $host): array
            {
                return in_array(strtolower($host), ['site-a.example.test', 'site-b.example.test'], true)
                    ? ['93.184.216.34']
                    : [];
            }
        });
    }

    public function test_admin_can_add_verify_map_gsc_disconnect_and_delete_website_while_blocking_invalid_urls(): void
    {
        $admin = User::factory()->admin()->create();

        // Reject localhost / private IP
        $this->actingAs($admin)
            ->post(route('websites.store'), [
                'name' => 'Internal Target',
                'base_url' => 'http://127.0.0.1/admin',
                'platform' => WebsitePlatform::Laravel->value,
            ])
            ->assertSessionHasErrors('base_url');

        // Create valid website
        $this->actingAs($admin)
            ->post(route('websites.store'), [
                'name' => 'Site A Company',
                'base_url' => 'https://site-a.example.test',
                'platform' => WebsitePlatform::Laravel->value,
                'seo_plugin' => 'none',
            ])
            ->assertRedirect();

        $website = Website::query()->where('domain', 'site-a.example.test')->firstOrFail();
        // Never self-generates fake Google verification token
        $this->assertNull($website->google_verification_token);

        // Paste official Google meta tag and check HEAD (SSRF-safe)
        $googleToken = 'googleOfficialVerifyToken123456';
        Http::fake([
            'https://site-a.example.test*' => Http::response(
                '<!doctype html><html><head><meta name="google-site-verification" content="'.$googleToken.'" /></head><body><h1>Hello</h1></body></html>',
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);

        $this->actingAs($admin)
            ->post(route('websites.verify', $website), [
                'method' => WebsiteVerificationMethod::MetaTag->value,
                'verification_code' => '<meta name="google-site-verification" content="'.$googleToken.'" />',
            ])
            ->assertRedirect(route('websites.show', $website))
            ->assertSessionHas('status');

        $website->refresh();
        // Meta tag detection marks TagDetected, NOT GSC Connected / fully Verified until GSC confirms
        $this->assertSame(WebsiteVerificationStatus::TagDetected, $website->verification_status);
        $this->assertFalse($website->isGscConnected());

        // Map GSC property & disconnect
        $gsc = GscConnection::factory()->create([
            'user_id' => $admin->id,
            'property_url' => 'https://site-a.example.test/',
        ]);

        $this->actingAs($admin)
            ->post(route('websites.gsc-property', $website), ['gsc_property_url' => 'https://site-a.example.test/'])
            ->assertRedirect(route('websites.show', $website));

        $this->assertSame($website->id, $gsc->fresh()->website_id);

        $this->actingAs($admin)
            ->post(route('websites.disconnect-gsc', $website))
            ->assertRedirect(route('websites.show', $website));

        $this->assertNull($website->fresh()->gsc_property_url);
        $this->assertNull($gsc->fresh()->website_id);

        // Soft delete preserves historical record
        $this->actingAs($admin)
            ->delete(route('websites.destroy', $website))
            ->assertRedirect(route('websites.index'));

        $this->assertSoftDeleted('websites', ['id' => $website->id]);
    }

    public function test_multi_website_backend_isolation_enforces_user_membership_and_dry_run_backfill_is_safe(): void
    {
        $admin = User::factory()->admin()->create();
        $staffA = User::factory()->create(['role' => UserRole::SeoStaff, 'is_active' => true]);

        $siteA = Website::query()->create([
            'name' => 'Site A',
            'domain' => 'site-a.example.test',
            'base_url' => 'https://site-a.example.test',
            'platform' => WebsitePlatform::WordPress,
            'status' => 'active',
            'created_by' => $admin->id,
        ]);
        $siteB = Website::query()->create([
            'name' => 'Site B',
            'domain' => 'site-b.example.test',
            'base_url' => 'https://site-b.example.test',
            'platform' => WebsitePlatform::StaticHtml,
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        $siteA->users()->attach($staffA->id, ['access_role' => 'editor']);

        $this->actingAs($staffA)->get(route('websites.show', $siteA))->assertOk();
        $this->actingAs($staffA)->get(route('websites.show', $siteB))->assertForbidden();

        // Staff cannot mutate or delete websites
        $this->actingAs($staffA)->delete(route('websites.destroy', $siteA))->assertForbidden();

        // Dry-run backfill does not modify unlinked articles
        $legacyArticle = Article::factory()->create(['website_id' => null, 'normalized_url' => 'https://site-a.example.test/legacy']);
        config()->set('seo.allowed_hosts', ['site-a.example.test']);

        $this->artisan('app:backfill-default-website', ['--dry-run' => true])->assertSuccessful();
        $this->assertNull($legacyArticle->fresh()->website_id);

        $this->artisan('app:backfill-default-website')->assertSuccessful();
        $this->assertSame($siteA->id, $legacyArticle->fresh()->website_id);
    }
}
