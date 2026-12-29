<?php

namespace App\Http\Controllers;

use App\Enums\SubscriptionMode;
use App\Enums\SubscriptionStatus;
use App\Models\Article;
use App\Models\KeywordInventoryItem;
use App\Models\Subscription;
use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Website;
use App\Services\ActivityLogger;
use App\Services\Subscriptions\PaymentGatewayInterface;
use App\Services\Subscriptions\SubscriptionEntitlementService;
use App\Services\Subscriptions\SubscriptionSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminSubscriptionController extends Controller
{
    public function __construct(
        private readonly SubscriptionSettingsService $settingsService,
        private readonly SubscriptionEntitlementService $entitlementService,
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()?->isAdmin(), 403);

        return view('admin.subscriptions', [
            'mode' => $this->settingsService->mode(),
            'modes' => SubscriptionMode::cases(),
            'defaultTrialDays' => $this->settingsService->defaultTrialDays(),
            'plans' => SubscriptionPlan::query()->orderBy('price_amount')->get(),
            'subscriptions' => Subscription::query()->with(['user:id,name,email,role', 'plan:id,code,name'])->latest('id')->get(),
            'histories' => SubscriptionHistory::query()->with(['subscription.user:id,name', 'actor:id,name'])->latest('id')->limit(20)->get(),
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'email', 'role']),
            'statuses' => SubscriptionStatus::cases(),
            'paymentGatewayEnabled' => $this->paymentGateway->isEnabled(),
            'usageOverview' => [
                'websites' => Website::query()->count(),
                'articles' => Article::query()->where('is_active', true)->count(),
                'keywords' => KeywordInventoryItem::query()->count(),
                'internal_exempt' => Subscription::query()->where('is_internal_exempt', true)->count(),
                'trials' => Subscription::query()->where('status', SubscriptionStatus::Trial->value)->count(),
            ],
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'subscription_mode' => ['required', Rule::in(SubscriptionMode::values())],
            'default_trial_days' => ['required', 'integer', 'min:1', 'max:90'],
        ]);

        $mode = SubscriptionMode::from((string) $validated['subscription_mode']);
        $trialDays = (int) $validated['default_trial_days'];

        $this->settingsService->update($mode, $trialDays);

        $this->activityLogger->log(
            action: 'admin.subscription_settings_updated',
            actor: $request->user(),
            metadata: ['mode' => $mode->value, 'default_trial_days' => $trialDays],
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('admin.subscriptions.index')
            ->with('status', "Pengaturan subscription diperbarui: {$mode->label()}, durasi trial default {$trialDays} hari.");
    }

    public function storePlan(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:60', 'alpha_dash', 'unique:subscription_plans,code'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_amount' => ['required', 'integer', 'min:0'],
            'currency' => ['required', 'string', 'max:10'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
            'max_websites' => ['nullable', 'integer', 'min:1'],
            'max_articles' => ['nullable', 'integer', 'min:1'],
            'max_audits_per_month' => ['nullable', 'integer', 'min:1'],
            'max_keywords' => ['nullable', 'integer', 'min:1'],
            'ai_credits_daily' => ['nullable', 'integer', 'min:0'],
            'sync_limit_daily' => ['nullable', 'integer', 'min:0'],
            'is_internal_plan' => ['nullable', 'boolean'],
        ]);

        $code = filled($validated['code'] ?? null)
            ? Str::lower((string) $validated['code'])
            : Str::slug((string) $validated['name'], '_');

        $plan = SubscriptionPlan::query()->create([
            'code' => $code,
            'name' => trim((string) $validated['name']),
            'description' => $validated['description'] ?? null,
            'price_amount' => (int) $validated['price_amount'],
            'currency' => strtoupper((string) $validated['currency']),
            'duration_days' => (int) $validated['duration_days'],
            'trial_days' => (int) $validated['trial_days'],
            'max_websites' => $validated['max_websites'] ?? null,
            'max_articles' => $validated['max_articles'] ?? null,
            'max_audits_per_month' => $validated['max_audits_per_month'] ?? null,
            'max_keywords' => $validated['max_keywords'] ?? null,
            'ai_credits_daily' => $validated['ai_credits_daily'] ?? null,
            'sync_limit_daily' => $validated['sync_limit_daily'] ?? null,
            'features' => [
                'multi_website' => $request->boolean('feature_multi_website', true),
                'ai_assistant' => $request->boolean('feature_ai_assistant', true),
                'ranking_monitor' => $request->boolean('feature_ranking_monitor', true),
                'reports_export' => $request->boolean('feature_reports_export', true),
            ],
            'is_internal_plan' => $request->boolean('is_internal_plan'),
            'is_active' => true,
        ]);

        $this->activityLogger->log(
            action: 'admin.subscription_plan_created',
            actor: $request->user(),
            subject: $plan,
            metadata: ['code' => $plan->code],
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('admin.subscriptions.index')
            ->with('status', "Paket {$plan->name} berhasil ditambahkan.");
    }

    public function togglePlan(Request $request, SubscriptionPlan $plan): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $plan->update(['is_active' => ! $plan->is_active]);

        return redirect()
            ->route('admin.subscriptions.index')
            ->with('status', "Status paket {$plan->name} diubah menjadi ".($plan->is_active ? 'Aktif' : 'Nonaktif').'.');
    }

    public function assign(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'subscription_plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'status' => ['required', Rule::in(SubscriptionStatus::values())],
            'is_internal_exempt' => ['nullable', 'boolean'],
            'trial_days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $targetUser = User::query()->findOrFail((int) $validated['user_id']);
        $plan = SubscriptionPlan::query()->findOrFail((int) $validated['subscription_plan_id']);

        $this->entitlementService->assignSubscription(
            targetUser: $targetUser,
            plan: $plan,
            status: SubscriptionStatus::from((string) $validated['status']),
            actor: $request->user(),
            isInternalExempt: $request->boolean('is_internal_exempt'),
            trialDays: isset($validated['trial_days']) ? (int) $validated['trial_days'] : null,
            durationDays: isset($validated['duration_days']) ? (int) $validated['duration_days'] : null,
            notes: $validated['notes'] ?? null,
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('admin.subscriptions.index')
            ->with('status', "Langganan {$targetUser->name} berhasil diperbarui ke paket {$plan->name}.");
    }
}
