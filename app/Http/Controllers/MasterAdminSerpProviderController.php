<?php

namespace App\Http\Controllers;

use App\Models\SerpProviderConfig;
use App\Services\ActivityLogger;
use App\Services\Discovery\FreeDiscoveryConfigService;
use App\Services\Discovery\FreeSearchDiscoveryManager;
use App\Services\Serp\SerpConnectionTester;
use App\Services\Serp\SerpCredentialManager;
use App\Services\Serp\SerpProviderConfigService;
use App\Services\Serp\SerpProviderRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Master Admin → Integrations → SERP Providers (multi-provider, adapter whitelist, encrypted credentials).
 */
class MasterAdminSerpProviderController extends Controller
{
    public function __construct(
        private readonly SerpProviderRegistry $registry,
        private readonly SerpProviderConfigService $config,
        private readonly SerpCredentialManager $credentials,
        private readonly SerpConnectionTester $tester,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'adapter' => ['required', Rule::in($this->registry->keys())],
            'name' => ['required', 'string', 'max:120'],
            'credentials' => ['nullable', 'array'],
            'credentials.*' => ['nullable', 'string', 'max:500'],
            'monthly_limit' => ['required', 'integer', 'min:0', 'max:10000000'],
            'daily_limit' => ['required', 'integer', 'min:0', 'max:10000000'],
            'results_limit' => ['required', 'integer', 'min:10', 'max:30'],
            'cost_per_request_usd' => ['required', 'numeric', 'min:0', 'max:1'],
        ]);

        $base = Str::slug($validated['adapter'].'-'.$validated['name']) ?: $validated['adapter'];
        $identifier = $base;
        for ($i = 2; SerpProviderConfig::query()->where('identifier', $identifier)->exists(); $i++) {
            $identifier = $base.'-'.$i;
        }

        $row = SerpProviderConfig::query()->create([
            'identifier' => mb_substr($identifier, 0, 60),
            'adapter' => $validated['adapter'],
            'name' => $validated['name'],
            'monthly_limit' => $validated['monthly_limit'],
            'daily_limit' => $validated['daily_limit'],
            'results_limit' => $validated['results_limit'],
            'cost_per_request_usd' => $validated['cost_per_request_usd'],
            'is_default' => ! SerpProviderConfig::query()->where('is_default', true)->exists(),
            'connection_status' => 'missing_credentials',
        ]);

        $this->credentials->store($row, $validated['credentials'] ?? [], $request->user(), $request->ip());
        $this->audit('created', $row, $request);

        return $this->back("Provider {$row->name} ditambahkan. Jalankan Test Connection sebelum mengaktifkan.");
    }

    public function update(Request $request, SerpProviderConfig $serpProvider): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'credentials' => ['nullable', 'array'],
            'credentials.*' => ['nullable', 'string', 'max:500'],
            'monthly_limit' => ['required', 'integer', 'min:0', 'max:10000000'],
            'daily_limit' => ['required', 'integer', 'min:0', 'max:10000000'],
            'results_limit' => ['required', 'integer', 'min:10', 'max:30'],
            'cost_per_request_usd' => ['required', 'numeric', 'min:0', 'max:1'],
        ]);

        $serpProvider->fill([
            'name' => $validated['name'],
            'monthly_limit' => $validated['monthly_limit'],
            'daily_limit' => $validated['daily_limit'],
            'results_limit' => $validated['results_limit'],
            'cost_per_request_usd' => $validated['cost_per_request_usd'],
            'is_fallback' => ! $serpProvider->is_default && $request->boolean('is_fallback'),
        ])->save();

        $this->credentials->store($serpProvider, $validated['credentials'] ?? [], $request->user(), $request->ip());
        $this->audit('updated', $serpProvider, $request);

        return $this->back('Konfigurasi provider diperbarui.');
    }

    public function test(Request $request, SerpProviderConfig $serpProvider): RedirectResponse
    {
        $result = $this->tester->test($serpProvider, $request->user(), $request->ip());

        return $this->back($result['message'], $result['ok']);
    }

    public function setDefault(Request $request, SerpProviderConfig $serpProvider): RedirectResponse
    {
        $this->config->setDefault($serpProvider);
        $this->audit('set_default', $serpProvider, $request);

        return $this->back("{$serpProvider->name} dijadikan provider default. Snapshot baru akan mencatat provider ini.");
    }

    public function toggle(Request $request, SerpProviderConfig $serpProvider): RedirectResponse
    {
        if (! $serpProvider->is_enabled && ! $this->credentials->isComplete($serpProvider)) {
            return $this->back('Lengkapi credential sebelum mengaktifkan provider.', false);
        }

        $serpProvider->forceFill(['is_enabled' => ! $serpProvider->is_enabled])->save();
        $this->audit($serpProvider->is_enabled ? 'enabled' : 'disabled', $serpProvider, $request);

        return $this->back($serpProvider->is_enabled ? 'Provider diaktifkan.' : 'Provider dinonaktifkan.');
    }

    public function clearCredentials(Request $request, SerpProviderConfig $serpProvider): RedirectResponse
    {
        $this->credentials->clear($serpProvider, $request->user(), $request->ip());

        return $this->back('Credential dihapus dan provider dinonaktifkan.');
    }

    public function destroy(Request $request, SerpProviderConfig $serpProvider): RedirectResponse
    {
        $this->audit('deleted', $serpProvider, $request);
        $wasDefault = $serpProvider->is_default;
        $serpProvider->delete();

        if ($wasDefault) {
            SerpProviderConfig::query()->orderBy('id')->first()?->forceFill(['is_default' => true])->save();
        }

        return $this->back('Provider dihapus. Snapshot historis tetap menyimpan identitas provider-nya.');
    }

    public function updateFreeDiscovery(Request $request, FreeDiscoveryConfigService $freeConfig): RedirectResponse
    {
        $validated = $request->validate([
            'searxng_url' => ['nullable', 'string', 'max:500'],
            'duckduckgo_enabled' => ['nullable', 'boolean'],
        ]);

        try {
            $freeConfig->save(
                searxngUrl: $validated['searxng_url'] ?? null,
                duckDuckGoEnabled: $request->boolean('duckduckgo_enabled'),
                actor: $request->user(),
                ipAddress: $request->ip(),
            );
        } catch (\InvalidArgumentException $e) {
            return $this->back($e->getMessage(), false);
        }

        return $this->back('Konfigurasi Free Search Discovery berhasil disimpan.');
    }

    public function testFreeDiscovery(Request $request, FreeSearchDiscoveryManager $manager): RedirectResponse
    {
        $res = $manager->discover('seo audit tools', 'id', 5);

        $this->activityLogger->log(
            action: 'master_admin.free_discovery.tested',
            actor: $request->user(),
            metadata: ['ok' => $res['ok'], 'source' => $res['source'], 'count' => count($res['results'])],
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        if ($res['ok']) {
            return $this->back("Free Discovery berhasil via {$res['source']} (".count($res['results']).' hasil publik diterima).');
        }

        return $this->back('Sumber Free Discovery belum mengembalikan hasil. Periksa URL SearXNG atau koneksi jaringan.', false);
    }

    private function back(string $message, bool $ok = true): RedirectResponse
    {
        return redirect()->route('master-admin.serp-provider.index')->with($ok ? 'status' : 'error', $message);
    }

    private function audit(string $event, SerpProviderConfig $row, Request $request): void
    {
        $this->activityLogger->log(
            action: 'master_admin.serp_provider.'.$event,
            actor: $request->user(),
            metadata: ['identifier' => $row->identifier, 'adapter' => $row->adapter],
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );
    }
}
