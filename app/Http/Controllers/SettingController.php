<?php

namespace App\Http\Controllers;

use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Models\ApplicationSetting;
use App\Services\Settings\ApplicationSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function __construct(private readonly ApplicationSettingsService $settingsService) {}

    public function edit(): View
    {
        Gate::authorize('viewAny', ApplicationSetting::class);

        $settings = $this->settingsService->all();

        return view('settings.edit', [
            'settings' => $settings,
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
}
