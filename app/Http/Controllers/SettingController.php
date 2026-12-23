<?php

namespace App\Http\Controllers;

use App\Http\Requests\Settings\UpdateMaintenanceModeRequest;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Models\ApplicationSetting;
use App\Services\Ranking\RankingBetaSettingsService;
use App\Services\Settings\ApplicationSettingsService;
use App\Services\Settings\MaintenanceModeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function __construct(
        private readonly ApplicationSettingsService $settingsService,
        private readonly MaintenanceModeService $maintenanceService,
        private readonly RankingBetaSettingsService $rankingBetaService,
    ) {}

    public function edit(): View
    {
        Gate::authorize('viewAny', ApplicationSetting::class);

        $settings = $this->settingsService->all();

        return view('settings.edit', [
            'settings' => $settings,
            'maintenance' => $this->maintenanceService->settings(),
            'rankingBeta' => $this->rankingBetaService->settings(),
            'allowedHostsText' => implode("\n", $settings['allowed_hosts']),
        ]);
    }

    public function update(UpdateSettingsRequest $request): RedirectResponse
    {
        $this->settingsService->update($request->validated(), $request->user(), $request->ip());

        return redirect()
            ->route('settings.edit')
            ->with('status', 'Pengaturan aplikasi berhasil disimpan.');
    }

    public function updateMaintenance(UpdateMaintenanceModeRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $this->maintenanceService->update($validated, $request->user(), $request->ip());

        $message = $validated['maintenance_enabled']
            ? 'Maintenance Mode berhasil diaktifkan. Pengunjung non-admin kini diarahkan ke halaman pemeliharaan (HTTP 503).'
            : 'Maintenance Mode berhasil dinonaktifkan. Aplikasi kembali dapat diakses secara normal.';

        return redirect()
            ->route('settings.edit')
            ->with('status', $message);
    }

    public function updateRankingBeta(Request $request): RedirectResponse
    {
        Gate::authorize('update', ApplicationSetting::class);

        $enabled = $request->boolean('ranking_beta_enabled');
        $this->rankingBetaService->setEnabled($enabled, $request->user(), $request->ip());

        $message = $enabled
            ? 'Fitur Ranking Monitor (Beta) berhasil diaktifkan pada navigasi.'
            : 'Fitur Ranking Monitor (Beta) berhasil dinonaktifkan. Seluruh data histori ranking tetap tersimpan secara aman.';

        return redirect()
            ->route('settings.edit')
            ->with('status', $message);
    }
}
