<?php

namespace App\Http\Controllers;

use App\Models\ManagedKeyword;
use App\Models\SerpSyncHistory;
use App\Services\Serp\SerpRankSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SerpRankSyncController extends Controller
{
    public function __construct(
        private readonly SerpRankSyncService $syncService,
    ) {}

    public function checkAll(Request $request): RedirectResponse
    {
        Gate::authorize('sync', ManagedKeyword::class);

        $deviceScope = $this->resolveScope((string) $request->input('device_scope', 'both'));
        $runSync = $request->input('run_mode') === 'sync';

        $result = $this->syncService->requestSync(
            syncType: 'manual',
            deviceScope: $deviceScope,
            keyword: null,
            actor: $request->user(),
            runSync: $runSync,
            ipAddress: $request->ip(),
        );

        return $this->redirectAfterSync($result, 'keywords.index', ['tab' => $deviceScope === 'mobile' ? 'mobile' : 'desktop']);
    }

    public function checkSingle(Request $request, ManagedKeyword $managedKeyword): RedirectResponse
    {
        Gate::authorize('sync', ManagedKeyword::class);

        if (! $managedKeyword->is_active) {
            return redirect()
                ->route('manage-keywords.show', $managedKeyword)
                ->with('error', 'Keyword berstatus nonaktif. Aktifkan monitoring terlebih dahulu sebelum memeriksa ranking SERP.');
        }

        $deviceScope = $this->resolveScope((string) $request->input('device_scope', 'both'));
        $runSync = $request->input('run_mode') === 'sync';

        $result = $this->syncService->requestSync(
            syncType: 'manual',
            deviceScope: $deviceScope,
            keyword: $managedKeyword,
            actor: $request->user(),
            runSync: $runSync,
            ipAddress: $request->ip(),
        );

        return $this->redirectAfterSync($result, 'manage-keywords.show', [
            'managedKeyword' => $managedKeyword,
            'tab' => $deviceScope === 'mobile' ? 'mobile' : 'desktop',
        ]);
    }

    public function status(SerpSyncHistory $syncHistory): JsonResponse
    {
        Gate::authorize('viewAny', ManagedKeyword::class);

        return response()->json([
            'id' => $syncHistory->id,
            'status' => $syncHistory->status,
            'label' => $syncHistory->statusLabelIndonesian(),
            'device_scope' => $syncHistory->device_scope,
            'device_scope_label' => $syncHistory->deviceScopeLabel(),
            'provider' => $syncHistory->provider,
            'total_checks' => (int) $syncHistory->total_checks,
            'completed_checks' => (int) $syncHistory->completed_checks,
            'failed_checks' => (int) $syncHistory->failed_checks,
            'api_requests_count' => (int) $syncHistory->api_requests_count,
            'estimated_cost_usd' => (float) $syncHistory->estimated_cost_usd,
            'duration_ms' => $syncHistory->duration_ms,
            'is_terminal' => $syncHistory->isTerminal(),
            'error_code' => $syncHistory->error_code,
            'error_message' => $syncHistory->error_message,
            'finished_at' => $syncHistory->finished_at?->toIso8601String(),
        ]);
    }

    private function resolveScope(string $raw): string
    {
        return in_array($raw, SerpRankSyncService::VALID_SCOPES, true) ? $raw : 'both';
    }

    /**
     * @param  array{sync: SerpSyncHistory, already_running: bool, provider_unconfigured: bool}  $result
     * @param  array<string, mixed>  $routeParams
     */
    private function redirectAfterSync(array $result, string $routeName, array $routeParams = []): RedirectResponse
    {
        $sync = $result['sync'];

        if ($result['provider_unconfigured']) {
            return redirect()
                ->route($routeName, $routeParams)
                ->with('error', 'Provider SERP belum dikonfigurasi pada server. Lengkapi kredensial provider terlebih dahulu.');
        }

        if ($result['already_running']) {
            return redirect()
                ->route($routeName, $routeParams)
                ->with('status', "Pemeriksaan SERP #{$sync->id} ({$sync->deviceScopeLabel()}) sedang berjalan ({$sync->statusLabelIndonesian()}).");
        }

        if ($sync->isTerminal()) {
            if ($sync->status === SerpSyncHistory::STATUS_FAILED) {
                return redirect()
                    ->route($routeName, $routeParams)
                    ->with('error', "Pemeriksaan SERP gagal: {$sync->error_message}");
            }

            if ($sync->status === SerpSyncHistory::STATUS_PARTIAL) {
                return redirect()
                    ->route($routeName, $routeParams)
                    ->with('status', "Pemeriksaan SERP sebagian berhasil: {$sync->completed_checks} berhasil, {$sync->failed_checks} gagal ({$sync->deviceScopeLabel()}).");
            }

            return redirect()
                ->route($routeName, $routeParams)
                ->with('status', "Pemeriksaan SERP selesai: {$sync->completed_checks} pemeriksaan berhasil ({$sync->deviceScopeLabel()}).");
        }

        return redirect()
            ->route($routeName, $routeParams)
            ->with('status', "Pemeriksaan SERP #{$sync->id} ({$sync->deviceScopeLabel()}) masuk antrean. Halaman akan memperbarui otomatis setelah selesai.");
    }
}
