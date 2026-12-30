<?php

namespace Tests\Feature;

use App\Enums\KeywordCategory;
use App\Enums\KeywordDataSource;
use App\Models\Company;
use App\Models\KeywordInventoryItem;
use App\Models\KeywordSerpSnapshot;
use App\Models\SerpProviderConfig;
use App\Models\User;
use App\Models\Website;
use App\Services\Serp\SerpApiSerpProvider;
use App\Services\Serp\SerpConnectionTester;
use App\Services\Serp\SerpCredentialManager;
use App\Services\Serp\SerperSerpProvider;
use App\Services\Serp\SerpProviderRegistry;
use App\Services\Serp\SerpSnapshotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SerpProviderArchitectureTest extends TestCase
{
    use RefreshDatabase;

    private function provider(string $adapter, string $key = 'secret-key-123', array $extra = []): SerpProviderConfig
    {
        $row = SerpProviderConfig::query()->create(array_merge([
            'identifier' => $adapter,
            'adapter' => $adapter,
            'name' => ucfirst($adapter),
            'is_default' => ! SerpProviderConfig::query()->where('is_default', true)->exists(),
            'connection_status' => 'missing_credentials',
        ], $extra));
        app(SerpCredentialManager::class)->store($row, ['api_key' => $key]);
        $row->forceFill(['is_enabled' => true])->save();

        return $row->fresh();
    }

    private function keywordItem(): KeywordInventoryItem
    {
        $admin = User::factory()->admin()->create();
        $company = Company::query()->create(['name' => 'PT Uji', 'slug' => 'pt-uji', 'status' => 'active', 'owner_user_id' => $admin->id]);
        $website = Website::query()->create([
            'company_id' => $company->id, 'name' => 'Uji', 'domain' => 'uji.example', 'base_url' => 'https://uji.example',
            'platform' => 'custom_php', 'verification_status' => 'verified', 'verified_at' => now(), 'is_active' => true,
        ]);

        return KeywordInventoryItem::query()->create([
            'company_id' => $company->id, 'website_id' => $website->id, 'keyword' => 'jasa seo',
            'normalized_keyword' => 'jasa seo', 'keyword_hash' => KeywordInventoryItem::hashKeyword('jasa seo'),
            'category' => KeywordCategory::Transactional, 'data_source' => KeywordDataSource::Manual, 'status' => 'active',
        ]);
    }

    public function test_registry_lists_modular_adapters_and_rejects_unknown_ones(): void
    {
        $registry = app(SerpProviderRegistry::class);
        $this->assertSame(['serper', 'serpapi'], $registry->keys());
        $this->expectException(\InvalidArgumentException::class);
        $registry->get('arbitrary-url');
    }

    public function test_different_provider_formats_normalize_to_the_same_internal_schema(): void
    {
        $serper = $this->provider('serper');
        $serpapi = $this->provider('serpapi', 'k2');

        Http::fake([
            SerperSerpProvider::ENDPOINT => Http::response(['organic' => [['position' => 2, 'link' => 'https://www.a.example/x', 'title' => 'A', 'snippet' => 's']]]),
            SerpApiSerpProvider::ENDPOINT.'*' => Http::response(['organic_results' => [['position' => 2, 'link' => 'https://www.a.example/x', 'title' => 'A', 'snippet' => 's']]]),
        ]);

        $a = app(SerperSerpProvider::class)->search($serper, 'kw', 'ID', 'id', 'desktop', 10, null);
        $b = app(SerpApiSerpProvider::class)->search($serpapi, 'kw', 'ID', 'id', 'desktop', 10, null);

        $this->assertTrue($a['ok']);
        $this->assertSame($a['results'], $b['results']);
        $this->assertSame('a.example', $a['results'][0]['domain']);
        $this->assertSame(2, $a['results'][0]['position']);
    }

    public function test_connection_status_reflects_real_responses_never_just_credentials(): void
    {
        $row = $this->provider('serper');
        $tester = app(SerpConnectionTester::class);
        $this->assertSame('not_tested', $row->connection_status);

        $cases = [
            [401, 'invalid_credentials'],
            [429, 'rate_limited'],
            [402, 'insufficient_quota'],
            [503, 'provider_unavailable'],
        ];
        $sequence = Http::sequence();
        foreach ($cases as [$http]) {
            $sequence->push([], $http);
        }
        // Valid HTTP 200 but malformed body must NOT be "connected"
        $sequence->push(['unexpected' => true], 200);
        $sequence->push(['organic' => [['position' => 1, 'link' => 'https://x.example/', 'title' => 'X']]], 200);
        Http::fake([SerperSerpProvider::ENDPOINT => $sequence]);

        foreach ($cases as [$http, $expected]) {
            $this->assertSame($expected, $tester->test($row->fresh())['status']);
        }
        $this->assertSame('configuration_error', $tester->test($row->fresh())['status']);
        $result = $tester->test($row->fresh());
        $this->assertSame('connected', $result['status']);
        $this->assertSame('connected', $row->fresh()->connection_status);

        // Missing credentials never reach the network
        $empty = SerpProviderConfig::query()->create(['identifier' => 'e', 'adapter' => 'serpapi', 'name' => 'E']);
        Http::fake();
        $this->assertSame('missing_credentials', $tester->test($empty)['status']);
        Http::assertNothingSent();
    }

    public function test_device_support_is_honest_serper_refuses_mobile_serpapi_sends_it(): void
    {
        $item = $this->keywordItem();
        $serper = $this->provider('serper');
        Http::fake([SerpApiSerpProvider::ENDPOINT.'*' => Http::response(['organic_results' => [['position' => 3, 'link' => 'https://uji.example/a', 'title' => 'U']]])]);
        $res = app(SerpSnapshotService::class)->captureFromProvider($item, 'ID', 'id', 'mobile');
        $this->assertFalse($res['ok']);
        Http::assertNothingSent();

        $serper->delete();
        $this->provider('serpapi', 'k', ['is_default' => true]);
        $ok = app(SerpSnapshotService::class)->captureFromProvider($item, 'ID', 'id', 'mobile');
        $this->assertTrue($ok['ok']);
        Http::assertSent(fn ($r) => ($r['device'] ?? null) === 'mobile');
        $this->assertSame('serpapi', $ok['snapshot']->provider);
    }

    public function test_daily_quota_blocks_requests_and_fallback_is_recorded_on_snapshot(): void
    {
        $item = $this->keywordItem();
        $primary = $this->provider('serper', 'k1', ['daily_limit' => 1]);
        $fallback = $this->provider('serpapi', 'k2', ['is_fallback' => true, 'is_default' => false]);

        Http::fake([
            SerperSerpProvider::ENDPOINT => Http::response(['organic' => [['position' => 5, 'link' => 'https://uji.example/p', 'title' => 'P']]]),
            SerpApiSerpProvider::ENDPOINT.'*' => Http::response(['organic_results' => [['position' => 7, 'link' => 'https://uji.example/p', 'title' => 'P']]]),
        ]);

        $first = app(SerpSnapshotService::class)->captureFromProvider($item);
        $this->assertSame('serper', $first['snapshot']->provider);

        // Primary daily limit reached -> fallback used, identity stored
        $second = app(SerpSnapshotService::class)->captureFromProvider($item);
        $this->assertTrue($second['ok']);
        $this->assertSame('serpapi', $second['snapshot']->provider);
        $this->assertSame(1, $primary->fresh()->todayUsed());
        $this->assertSame(1, $fallback->fresh()->todayUsed());

        // Weekly movement never mixes providers
        $move = app(SerpSnapshotService::class)->compareWeeklyMovement($item, 'ID', 'id', 'desktop');
        $this->assertSame('insufficient_history', $move['status']);
        $this->assertSame(7, $move['current_position']);
        $this->assertSame(2, KeywordSerpSnapshot::query()->count());
    }

    public function test_master_admin_manages_providers_secrets_stay_hidden_and_others_are_forbidden(): void
    {
        $master = User::factory()->create(['is_master_admin' => true, 'is_active' => true]);
        $regular = User::factory()->admin()->create();

        $this->actingAs($regular)->get(route('master-admin.serp-provider.index'))->assertForbidden();

        $this->actingAs($master)->post(route('master-admin.serp-providers.store'), [
            'adapter' => 'serpapi', 'name' => 'SerpApi Prod', 'credentials' => ['api_key' => 'TOP-SECRET-VALUE'],
            'monthly_limit' => 100, 'daily_limit' => 10, 'results_limit' => 20, 'cost_per_request_usd' => 0.01,
        ])->assertRedirect(route('master-admin.serp-provider.index'));

        $row = SerpProviderConfig::query()->firstOrFail();
        $this->assertTrue($row->is_default);
        $this->assertSame('not_tested', $row->connection_status);
        $this->assertStringNotContainsString('TOP-SECRET-VALUE', (string) \DB::table('serp_provider_configs')->value('credentials'));

        $page = $this->actingAs($master)->get(route('master-admin.serp-provider.index'));
        $page->assertOk()->assertSee('SerpApi Prod')->assertSee('Belum Diuji');
        $this->assertStringNotContainsString('TOP-SECRET-VALUE', $page->getContent());

        // Cannot enable without credentials; unknown adapter rejected (no arbitrary endpoints)
        $this->actingAs($master)->post(route('master-admin.serp-providers.store'), [
            'adapter' => 'https://evil.example', 'name' => 'x', 'monthly_limit' => 1, 'daily_limit' => 1, 'results_limit' => 10, 'cost_per_request_usd' => 0,
        ])->assertSessionHasErrors('adapter');

        $this->actingAs($master)->delete(route('master-admin.serp-providers.credentials.clear', $row))->assertRedirect();
        $this->assertNull($row->fresh()->credentials);
        $this->assertFalse($row->fresh()->is_enabled);
        $this->actingAs($master)->patch(route('master-admin.serp-providers.toggle', $row))->assertSessionHas('error');
        $this->assertFalse($row->fresh()->is_enabled);
    }
}
