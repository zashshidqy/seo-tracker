<?php

namespace App\Http\Controllers;

use App\Enums\SubscriptionStatus;
use App\Models\ActivityLog;
use App\Models\AddOn;
use App\Models\AiSeoAnalysis;
use App\Models\Company;
use App\Models\EmailDeliveryLog;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Website;
use App\Models\WizardDraft;
use App\Services\ActivityLogger;
use App\Services\Email\EmailProviderConfigService;
use App\Services\Monitoring\SystemHealthService;
use App\Services\Security\TotpService;
use App\Services\Seo\AuditOperationalConfigService;
use App\Services\Subscriptions\CompanyEntitlementService;
use App\Services\Subscriptions\PaymentGatewayInterface;
use App\Services\Subscriptions\SubscriptionSettingsService;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MasterAdminController extends Controller
{
    public function __construct(
        private readonly CompanyEntitlementService $entitlements,
        private readonly SubscriptionSettingsService $subscriptionSettings,
        private readonly EmailProviderConfigService $emailConfig,
        private readonly SystemHealthService $healthService,
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly ActivityLogger $activityLogger,
        private readonly TenantContextService $tenantContext,
    ) {}

    public function dashboard(): View
    {
        $expiringThreshold = now()->addDays(3);

        $metrics = [
            'total_companies' => Company::query()->count(),
            'active_companies' => Company::query()->whereIn('status', ['active', 'trial'])->whereNull('suspended_at')->count(),
            'active_subscriptions' => Subscription::query()->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Internal->value])->count(),
            'active_trials' => Subscription::query()->where('status', SubscriptionStatus::Trial->value)->where('trial_ends_at', '>', now())->count(),
            'expiring_trials' => Subscription::query()->where('status', SubscriptionStatus::Trial->value)->whereBetween('trial_ends_at', [now(), $expiringThreshold])->count(),
            'expired_subscriptions' => Subscription::query()->where('status', SubscriptionStatus::Expired->value)->count(),
            'total_users' => User::query()->count(),
            'total_websites' => Website::query()->count(),
            'ai_analyses_total' => AiSeoAnalysis::query()->count(),
            'email_sent_30d' => EmailDeliveryLog::query()->whereIn('status', ['sent_to_provider', 'sent', 'accepted', 'delivered'])->where('created_at', '>=', now()->subDays(30))->count(),
            'email_failed_30d' => EmailDeliveryLog::query()->whereIn('status', ['failed', 'bounced', 'rejected', 'log_only'])->where('created_at', '>=', now()->subDays(30))->count(),
            'pending_jobs' => DB::table('jobs')->count(),
            'failed_jobs' => DB::table('failed_jobs')->count(),
            // Only validated verified transactions — NEVER fabricated revenue!
            'verified_revenue_idr' => (int) Payment::query()->where('status', 'verified')->where('currency', 'IDR')->sum('amount'),
            'verified_payments_count' => Payment::query()->where('status', 'verified')->count(),
        ];

        return view('master-admin.dashboard', [
            'metrics' => $metrics,
            'health' => $this->healthService->snapshot(),
            'subscriptionMode' => $this->subscriptionSettings->mode(),
            'paymentGateway' => $this->paymentGateway,
            'recentCompanies' => Company::query()
                ->with(['latestSubscription.plan'])
                ->withCount(['memberships', 'websites'])
                ->latest('id')
                ->limit(8)
                ->get(),
            'recentLogs' => ActivityLog::query()
                ->with(['user:id,name,email', 'company:id,name'])
                ->where('is_platform_event', true)
                ->latest('id')
                ->limit(10)
                ->get(),
        ]);
    }

    public function companies(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        $companies = Company::query()
            ->with(['latestSubscription.plan', 'creator:id,name,email'])
            ->withCount(['memberships', 'websites', 'articles'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', '%'.$search.'%')
                        ->orWhere('slug', 'like', '%'.$search.'%')
                        ->orWhere('billing_email', 'like', '%'.$search.'%');
                });
            })
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('master-admin.companies.index', [
            'companies' => $companies,
            'filters' => ['q' => $search, 'status' => $status],
        ]);
    }

    public function showCompany(Request $request, Company $company): View
    {
        $company->load([
            'memberships.user:id,name,email,role,is_active,email_verified_at',
            'websites',
            'companyAddOns.addOn',
            'invoices.payments',
        ]);

        $subscription = $this->entitlements->resolveForCompany($company);
        $usage = $this->entitlements->usageSummary($company);

        // Audit trail for Master Admin cross-company support access
        $this->activityLogger->log(
            action: 'master_admin.company_viewed',
            actor: $request->user(),
            subject: $company,
            metadata: ['company_id' => $company->id, 'company_slug' => $company->slug],
            ipAddress: $request->ip(),
            companyId: $company->id,
            isPlatformEvent: true,
        );

        return view('master-admin.companies.show', [
            'company' => $company,
            'subscription' => $subscription,
            'usage' => $usage,
            'plans' => SubscriptionPlan::query()->orderBy('sort_order')->orderBy('id')->get(),
            'addOns' => AddOn::query()->orderBy('name')->get(),
            'statuses' => SubscriptionStatus::cases(),
        ]);
    }

    public function toggleCompanyStatus(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['activate', 'suspend'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validated['action'] === 'suspend') {
            $company->update([
                'status' => 'suspended',
                'suspended_at' => now(),
                'suspension_reason' => trim((string) ($validated['reason'] ?? 'Ditangguhkan oleh Master Admin')),
            ]);
            $msg = "Perusahaan {$company->name} berhasil ditangguhkan.";
        } else {
            $company->update([
                'status' => 'active',
                'suspended_at' => null,
                'suspension_reason' => null,
            ]);
            $msg = "Perusahaan {$company->name} berhasil diaktifkan kembali.";
        }

        $this->activityLogger->log(
            action: 'master_admin.company_status_changed',
            actor: $request->user(),
            subject: $company,
            metadata: [
                'company_id' => $company->id,
                'new_status' => $company->status,
                'reason' => $validated['reason'] ?? null,
            ],
            ipAddress: $request->ip(),
            companyId: $company->id,
            isPlatformEvent: true,
        );

        return back()->with('status', $msg);
    }

    public function assignCompanyPlan(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'subscription_plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'status' => ['required', Rule::in(SubscriptionStatus::values())],
            'billing_cycle' => ['nullable', Rule::in(['monthly', 'annual'])],
            'is_internal_exempt' => ['nullable', 'boolean'],
            'trial_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $plan = SubscriptionPlan::query()->findOrFail((int) $validated['subscription_plan_id']);

        $this->entitlements->assignCompanySubscription(
            company: $company,
            plan: $plan,
            status: SubscriptionStatus::from((string) $validated['status']),
            actor: $request->user(),
            billingCycle: (string) ($validated['billing_cycle'] ?? 'monthly'),
            isInternalExempt: (bool) ($validated['is_internal_exempt'] ?? false) || $plan->is_internal_plan,
            trialDays: isset($validated['trial_days']) ? (int) $validated['trial_days'] : null,
            durationDays: isset($validated['duration_days']) ? (int) $validated['duration_days'] : null,
            notes: $validated['notes'] ?? null,
            ipAddress: $request->ip(),
        );

        return back()->with('status', "Langganan perusahaan {$company->name} berhasil diperbarui ke paket {$plan->name}.");
    }

    public function assignCompanyAddOn(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'add_on_id' => ['required', 'integer', 'exists:add_ons,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $addOn = AddOn::query()->findOrFail((int) $validated['add_on_id']);

        $this->entitlements->assignAddOn(
            company: $company,
            addOn: $addOn,
            quantity: (int) $validated['quantity'],
            actor: $request->user(),
            durationDays: isset($validated['duration_days']) ? (int) $validated['duration_days'] : 30,
            notes: $validated['notes'] ?? null,
            ipAddress: $request->ip(),
        );

        return back()->with('status', "Add-on {$addOn->name} (x{$validated['quantity']}) berhasil ditambahkan ke {$company->name}.");
    }

    public function recordManualPayment(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'billing_cycle' => ['required', Rule::in(['monthly', 'annual'])],
            'provider_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $payment = $this->entitlements->recordManualPayment(
            company: $company,
            amount: (int) $validated['amount'],
            billingCycle: (string) $validated['billing_cycle'],
            actor: $request->user(),
            providerReference: $validated['provider_reference'] ?? null,
            notes: $validated['notes'] ?? null,
            ipAddress: $request->ip(),
        );

        return back()->with('status', 'Pembayaran manual IDR '.number_format($payment->amount).' berhasil dicatat dan diverifikasi.');
    }

    public function createCompany(Request $request): View
    {
        $draftKey = 'master_company_create';
        $draft = WizardDraft::forUser($request->user(), $draftKey);

        return view('master-admin.companies.wizard', [
            'plans' => SubscriptionPlan::query()->orderBy('sort_order')->get(),
            'statuses' => SubscriptionStatus::cases(),
            'draftKey' => $draftKey,
            'draft' => $draft,
        ]);
    }

    public function storeCompany(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'billing_email' => ['nullable', 'email:rfc', 'max:160'],
            'workspace_type' => ['required', Rule::in(['commercial', 'internal'])],
            'subscription_plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'subscription_status' => ['required', Rule::in(SubscriptionStatus::values())],
            'billing_cycle' => ['required', Rule::in(['monthly', 'annual'])],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $baseSlug = Str::slug(trim((string) $validated['name'])) ?: 'company';
        $slug = $baseSlug;
        while (Company::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.strtolower(Str::random(4));
        }

        $isInternal = $validated['workspace_type'] === 'internal';
        if ($isInternal && Company::query()->where('is_internal', true)->exists()) {
            return back()->withInput()->withErrors([
                'workspace_type' => 'Internal Workspace sudah tersedia. Gunakan menu Internal Workspace untuk mengelolanya.',
            ]);
        }

        $company = DB::transaction(function () use ($validated, $slug, $isInternal, $request): Company {
            $company = Company::query()->create([
                'name' => trim((string) $validated['name']),
                'slug' => $slug,
                'billing_email' => $validated['billing_email'] ?? null,
                'status' => 'active',
                'is_internal' => $isInternal,
                'verification_status' => 'unverified',
            ]);

            $plan = SubscriptionPlan::query()->findOrFail((int) $validated['subscription_plan_id']);
            $this->entitlements->assignCompanySubscription(
                company: $company,
                plan: $plan,
                status: SubscriptionStatus::from((string) $validated['subscription_status']),
                actor: $request->user(),
                billingCycle: (string) $validated['billing_cycle'],
                isInternalExempt: $isInternal || $plan->is_internal_plan,
                trialDays: $validated['subscription_status'] === SubscriptionStatus::Trial->value ? (int) ($validated['duration_days'] ?? 14) : null,
                durationDays: (int) ($validated['duration_days'] ?? 30),
                notes: $validated['notes'] ?? null,
                ipAddress: $request->ip(),
            );

            return $company;
        });

        WizardDraft::clearFor($request->user(), 'master_company_create');

        $this->activityLogger->log(
            action: 'master_admin.company_created',
            actor: $request->user(),
            subject: $company,
            metadata: ['company_id' => $company->id, 'slug' => $company->slug, 'is_internal' => $isInternal],
            ipAddress: $request->ip(),
            companyId: $company->id,
            isPlatformEvent: true,
        );

        return redirect()
            ->route('master-admin.companies.show', $company)
            ->with('status', "Perusahaan '{$company->name}' berhasil dibuat dan paket awal telah diaktifkan.");
    }

    /**
     * @return array<string, array{label: string, description: string, items: array<string, string>}>
     */
    public static function planFeatureGroups(): array
    {
        return MasterAdminCommercialController::planFeatureGroups();
    }

    /**
     * @return array<string, string>
     */
    public static function addOnEntitlementOptions(): array
    {
        return MasterAdminCommercialController::addOnEntitlementOptions();
    }

    /**
     * @return array<string, string>
     */
    public static function planFeatureCatalog(): array
    {
        return MasterAdminCommercialController::planFeatureCatalog();
    }

    public function auditLogs(): View
    {
        return view('master-admin.audit-logs', [
            'logs' => ActivityLog::query()
                ->with(['user:id,name,email', 'company:id,name'])
                ->latest('id')
                ->paginate(30),
        ]);
    }

    public function directory(Request $request): View
    {
        $tab = in_array((string) $request->query('tab', 'users'), ['users', 'websites'], true)
            ? (string) $request->query('tab', 'users')
            : 'users';
        $search = trim((string) $request->query('q', ''));

        $users = User::query()
            ->with(['companyMemberships.company:id,name'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->paginate(20, ['*'], 'users_page')
            ->withQueryString();

        $websites = Website::query()
            ->with(['company:id,name'])
            ->withCount(['articles as active_articles_count' => fn ($q) => $q->where('is_active', true)])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('domain', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->paginate(20, ['*'], 'websites_page')
            ->withQueryString();

        return view('master-admin.directory', [
            'tab' => $tab,
            'search' => $search,
            'users' => $users,
            'websites' => $websites,
        ]);
    }

    public function platform(): View
    {
        return view('master-admin.platform', [
            'emailConfig' => $this->emailConfig->publicConfig(),
            'subscriptionMode' => $this->subscriptionSettings->mode(),
            'paymentGateway' => $this->paymentGateway,
            'auditOps' => app(AuditOperationalConfigService::class)->summary(),
            'features' => [
                'ai_assistant' => (bool) config('seo.features.ai_assistant', false),
                'ranking_monitor_beta' => (bool) config('seo.features.ranking_monitor_beta', true),
                'keyword_monitor' => (bool) config('seo.features.keyword_monitor', false),
                'article_performance' => (bool) config('seo.features.article_performance', false),
            ],
        ]);
    }

    public function updateAuditOperationalSettings(Request $request, AuditOperationalConfigService $auditOps): RedirectResponse
    {
        $validated = $request->validate([
            'auto_audit_enabled' => ['nullable', 'boolean'],
            'freshness_ttl_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'max_concurrent_global' => ['required', 'integer', 'min:1', 'max:50'],
            'max_queued_per_workspace' => ['required', 'integer', 'min:1', 'max:100'],
            'retry_limit' => ['required', 'integer', 'min:1', 'max:5'],
            'timeout_seconds' => ['required', 'integer', 'min:30', 'max:300'],
            'queue_name' => ['required', 'string', 'max:40'],
        ]);

        $auditOps->update([
            ...$validated,
            'auto_audit_enabled' => $request->boolean('auto_audit_enabled'),
        ], $request->user(), $request->ip());

        return redirect()
            ->route('master-admin.platform.index')
            ->with('status', 'Pengaturan Automatic On-Demand Audit & Queue berhasil disimpan.');
    }

    public function system(): View
    {
        return view('master-admin.system', [
            'health' => $this->healthService->snapshot(),
            'pendingJobs' => DB::table('jobs')->count(),
            'failedJobs' => DB::table('failed_jobs')->count(),
            'recentFailedJobs' => DB::table('failed_jobs')->orderByDesc('id')->limit(10)->get(),
        ]);
    }

    public function account(Request $request): View
    {
        $user = $request->user();
        $pendingSecret = (string) $request->session()->get(MasterAdminSecurityController::SESSION_PENDING_SECRET, '');
        $provisioningUri = $pendingSecret !== ''
            ? app(TotpService::class)->provisioningUri((string) config('app.name', 'SEO TRACKER'), (string) $user->email, $pendingSecret)
            : null;

        $recoveryHashes = json_decode((string) ($user->mfa_recovery_codes ?: '[]'), true);
        $activeSessions = DB::table('sessions')
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->limit(15)
            ->get();

        return view('master-admin.account', [
            'user' => $user,
            'pendingMfaSecret' => $pendingSecret !== '' ? $pendingSecret : null,
            'provisioningUri' => $provisioningUri,
            'remainingRecoveryCodes' => is_array($recoveryHashes) ? count($recoveryHashes) : 0,
            'activeSessions' => $activeSessions,
            'currentSessionId' => $request->session()->getId(),
            'recentMasterLogs' => ActivityLog::query()
                ->where('user_id', $user->id)
                ->where('is_platform_event', true)
                ->latest('id')
                ->limit(15)
                ->get(),
        ]);
    }

    public function enterSupportMode(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ], [
            'reason.required' => 'Alasan akses support wajib diisi untuk audit trail.',
            'reason.min' => 'Alasan akses support minimal 5 karakter.',
        ]);

        $this->tenantContext->enterSupportMode(
            masterAdmin: $request->user(),
            company: $company,
            reason: (string) $validated['reason'],
            request: $request,
        );

        return redirect()
            ->route('dashboard')
            ->with('status', "Mode Support Master Admin aktif untuk {$company->name}. Seluruh aktivitas tercatat pada Platform Audit Logs.");
    }

    public function exitSupportMode(Request $request): RedirectResponse
    {
        $companyId = $this->tenantContext->exitSupportMode($request->user(), $request);

        return redirect()
            ->route($companyId ? 'master-admin.companies.show' : 'master-admin.dashboard', $companyId ? ['company' => $companyId] : [])
            ->with('status', 'Anda telah keluar dari Mode Support dan kembali ke Master Admin Console.');
    }
}
