<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_responses_include_strict_security_headers_and_authenticated_no_store_cache(): void
    {
        $guestResponse = $this->get(route('login'));
        $guestResponse->assertOk();
        $guestResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $guestResponse->assertHeader('X-Frame-Options', 'DENY');
        $guestResponse->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $guestResponse->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $this->assertStringContainsString("frame-ancestors 'none'", (string) $guestResponse->headers->get('Content-Security-Policy'));

        $admin = User::factory()->admin()->create();
        $authResponse = $this->actingAs($admin)->get(route('dashboard'));
        $authResponse->assertOk();
        $this->assertStringContainsString('no-store', (string) $authResponse->headers->get('Cache-Control'));
        $authResponse->assertSee('id="main-content" class="nb-content" tabindex="-1"', false);

        // HTTPS request emits HSTS header by default
        $httpsResponse = $this->actingAs($admin)->get('https://127.0.0.1/dashboard');
        $httpsResponse->assertOk();
        $httpsResponse->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        // HSTS can be safely disabled during initial SSL verification
        config(['seo.security.hsts_enabled' => false]);
        $noHstsResponse = $this->actingAs($admin)->get('https://127.0.0.1/dashboard');
        $noHstsResponse->assertOk();
        $noHstsResponse->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_blade_escapes_xss_payloads_in_article_titles(): void
    {
        $admin = User::factory()->admin()->create();
        Article::factory()->create([
            'title' => '<script>alert("xss-test")</script>Artikel Aman',
            'url' => 'https://demo.example.test/xss-check',
        ]);

        $response = $this->actingAs($admin)->get(route('articles.index'));
        $response->assertOk();
        $response->assertDontSee('<script>alert("xss-test")</script>', false);
        $response->assertSee('&lt;script&gt;alert(&quot;xss-test&quot;)&lt;/script&gt;', false);
    }

    public function test_report_export_endpoint_enforces_rate_limiting_with_429(): void
    {
        $admin = User::factory()->admin()->create();
        RateLimiter::clear('report-exports|user:'.$admin->id);

        for ($i = 0; $i < 15; $i++) {
            $this->actingAs($admin)->get(route('reports.export.excel', ['scope' => 'seo_audit']))->assertOk();
        }

        $throttled = $this->actingAs($admin)->get(route('reports.export.excel', ['scope' => 'seo_audit']));
        $throttled->assertStatus(429);
        $throttled->assertSee('Terlalu Banyak Permintaan');
    }

    public function test_readiness_check_command_succeeds_and_never_exposes_secrets(): void
    {
        config([
            'services.google.client_id' => 'super-secret-client-id',
            'services.google.client_secret' => 'GOCSPX-ultra-secret-value',
            'services.google.redirect' => 'http://127.0.0.1:8000/google/callback',
        ]);

        $exitCode = Artisan::call('app:readiness-check');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('PHP Version', $output);
        $this->assertStringContainsString('Google OAuth 2.0 (Read-Only)', $output);
        $this->assertStringContainsString('Configured (credentials redacted)', $output);
        $this->assertStringNotContainsString('GOCSPX-ultra-secret-value', $output);
        $this->assertStringNotContainsString('super-secret-client-id', $output);
        $this->assertStringNotContainsString((string) config('app.key'), $output);
    }
}
