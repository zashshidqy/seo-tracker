<?php

namespace App\Http\Controllers;

use App\Http\Requests\Ai\UpdateAiSettingsRequest;
use App\Http\Requests\Ai\UpdateUserAiQuotaRequest;
use App\Models\AiSeoAnalysis;
use App\Models\User;
use App\Services\Ai\AiConfigurationService;
use App\Services\Ai\AiUsageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AiUsageController extends Controller
{
    public function __construct(
        private readonly AiUsageService $usageService,
        private readonly AiConfigurationService $configService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', AiSeoAnalysis::class);

        $dashboard = $this->usageService->getUserDashboard($request->user());

        return view('ai.usage', [
            'dashboard' => $dashboard,
        ]);
    }

    public function admin(): View
    {
        Gate::authorize('manage-settings');

        $dashboard = $this->usageService->getAdminDashboard();

        return view('ai.admin-usage', [
            'dashboard' => $dashboard,
        ]);
    }

    public function updateSettings(UpdateAiSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $this->configService->updateAdminSettings([
            'ai_feature_enabled' => $request->boolean('ai_feature_enabled', false),
            'ai_data_sharing_approved' => $request->boolean('ai_data_sharing_approved', false),
            'ai_default_daily_credits' => (int) $validated['ai_default_daily_credits'],
            'ai_gemini_model' => $validated['ai_gemini_model'] ?? null,
        ], $request->user(), $request->ip());

        return redirect()
            ->route('ai.usage.admin')
            ->with('status', 'Pengaturan AI SEO Assistant & kuota default berhasil diperbarui dan dicatat di activity log.');
    }

    public function updateUserQuota(UpdateUserAiQuotaRequest $request, User $user): RedirectResponse
    {
        $raw = $request->validated('daily_credit_limit');
        $limit = ($raw !== null && $raw !== '') ? (int) $raw : null;

        $this->configService->updateUserQuotaOverride($user, $limit, $request->user(), $request->ip());

        $message = $limit === null
            ? "Batas kredit harian untuk {$user->name} dikembalikan ke nilai default."
            : "Batas kredit harian untuk {$user->name} diatur menjadi {$limit} kredit/hari.";

        return redirect()
            ->route('ai.usage.admin')
            ->with('status', $message);
    }
}
