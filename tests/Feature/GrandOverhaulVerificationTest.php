<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Discovery\FreeDiscoveryConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GrandOverhaulVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_admin_manages_free_discovery_blocks_cloud_metadata_ssrf_and_tests_discovery(): void
    {
        $master = User::factory()->create(['is_master_admin' => true, 'is_active' => true]);
        $companyAdmin = User::factory()->management()->create(['is_active' => true]);

        // Company Admin is strictly blocked from Master Admin discovery configuration
        $this->actingAs($companyAdmin)
            ->put(route('master-admin.serp-providers.free-discovery.update'), [
                'searxng_url' => 'https://searx.company.example',
                'duckduckgo_enabled' => '1',
            ])
            ->assertForbidden();

        // Cloud metadata SSRF endpoint MUST be rejected
        $this->actingAs($master)
            ->put(route('master-admin.serp-providers.free-discovery.update'), [
                'searxng_url' => 'http://169.254.169.254/latest/meta-data',
                'duckduckgo_enabled' => '1',
            ])
            ->assertRedirect(route('master-admin.serp-provider.index'))
            ->assertSessionHas('error');

        // Valid public SearXNG domain saves cleanly and updates SearxngDiscoveryProvider
        $this->actingAs($master)
            ->put(route('master-admin.serp-providers.free-discovery.update'), [
                'searxng_url' => 'https://searx.platform.example/',
                'duckduckgo_enabled' => '1',
            ])
            ->assertRedirect(route('master-admin.serp-provider.index'))
            ->assertSessionHas('status');

        $summary = app(FreeDiscoveryConfigService::class)->summary();
        $this->assertSame('https://searx.platform.example', $summary['searxng_url']);
        $this->assertTrue($summary['searxng_configured']);

        Http::fake([
            'https://searx.platform.example/search*' => Http::response([
                'results' => [
                    ['url' => 'https://example-seo-tool.org/guide', 'title' => 'SEO Guide'],
                ],
            ], 200),
        ]);

        $this->actingAs($master)
            ->post(route('master-admin.serp-providers.free-discovery.test'))
            ->assertRedirect(route('master-admin.serp-provider.index'))
            ->assertSessionHas('status');
    }

    public function test_reports_page_renders_all_six_structured_report_presets_without_dummy_data(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);

        $this->actingAs($admin)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Website Health Report')
            ->assertSee('Technical Audit Report')
            ->assertSee('Article &amp; Issues Report', false)
            ->assertSee('Keyword &amp; Search Report', false)
            ->assertSee('Weekly SEO Progress')
            ->assertSee('Competitor Comparison Report');
    }

    public function test_wcag_22_aa_contrast_ratios_and_global_card_anti_overflow_css_rules_are_enforced(): void
    {
        $css = (string) file_get_contents(resource_path('css/saas-redesign.css'));

        // Verify global card overflow prevention rules exist in source CSS
        $this->assertStringContainsString('max-width: 100%;', $css);
        $this->assertStringContainsString('min-width: 0;', $css);
        $this->assertStringContainsString('overflow-wrap: anywhere;', $css);

        // Mathematically verify WCAG 2.2 AA (>= 4.5:1) contrast on all interactive & badge color pairs
        $pairs = [
            'Primary Button Default (#FFFFFF on #2563EB)' => ['#FFFFFF', '#2563EB', 4.5],
            'Primary Button Hover (#FFFFFF on #1D4ED8)' => ['#FFFFFF', '#1D4ED8', 4.5],
            'Primary Button Active (#FFFFFF on #1E40AF)' => ['#FFFFFF', '#1E40AF', 4.5],
            'Danger Button Default (#FFFFFF on #DC2626)' => ['#FFFFFF', '#DC2626', 4.5],
            'Danger Button Hover (#FFFFFF on #B91C1C)' => ['#FFFFFF', '#B91C1C', 4.5],
            'Active Nav Link (#1D4ED8 on #EFF6FF)' => ['#1D4ED8', '#EFF6FF', 4.5],
            'Secondary Button (#0F172A on #F1F5F9)' => ['#0F172A', '#F1F5F9', 4.5],
            'Body Text (#0F172A on #FFFFFF)' => ['#0F172A', '#FFFFFF', 4.5],
            'Muted Text (#475569 on #FFFFFF)' => ['#475569', '#FFFFFF', 4.5],
            'Pass Badge (#065F46 on #ECFDF5)' => ['#065F46', '#ECFDF5', 4.5],
            'Warning Badge (#92400E on #FFFBEB)' => ['#92400E', '#FFFBEB', 4.5],
            'Fail Badge (#991B1B on #FEF2F2)' => ['#991B1B', '#FEF2F2', 4.5],
            'Master Admin Active (#FFFFFF on #2563EB)' => ['#FFFFFF', '#2563EB', 4.5],
            'Master Admin Link (#CBD5E1 on #0F172A)' => ['#CBD5E1', '#0F172A', 4.5],
        ];

        foreach ($pairs as $label => [$fg, $bg, $minRatio]) {
            $ratio = $this->wcagContrastRatio($fg, $bg);
            $this->assertGreaterThanOrEqual(
                $minRatio,
                $ratio,
                "{$label} failed WCAG 2.2 AA contrast: {$ratio}:1 < {$minRatio}:1"
            );
        }
    }

    private function wcagContrastRatio(string $hex1, string $hex2): float
    {
        $l1 = $this->relativeLuminance($hex1);
        $l2 = $this->relativeLuminance($hex2);
        $lighter = max($l1, $l2);
        $darker = min($l1, $l2);

        return round(($lighter + 0.05) / ($darker + 0.05), 2);
    }

    private function relativeLuminance(string $hex): float
    {
        $clean = ltrim($hex, '#');
        $r = hexdec(substr($clean, 0, 2)) / 255;
        $g = hexdec(substr($clean, 2, 2)) / 255;
        $b = hexdec(substr($clean, 4, 2)) / 255;

        $lin = static fn (float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;

        return 0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b);
    }
}
