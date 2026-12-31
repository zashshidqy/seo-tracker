<?php

namespace App\Http\Controllers;

use App\Enums\SubscriptionStatus;
use App\Models\ActivityLog;
use App\Models\AddOn;
use App\Models\AiSeoAnalysis;
use App\Models\Company;
use App\Models\EmailDeliveryLog;
use App\Models\GscConnection;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Website;
use App\Models\WizardDraft;
use App\Services\ActivityLogger;
use App\Services\Discovery\FreeDiscoveryConfigService;
use App\Services\Discovery\FreeSearchDiscoveryManager;
use App\Services\Email\EmailProviderConfigService;
use App\Services\Email\TransactionalEmailService;
use App\Services\Google\OAuth\GoogleIntegrationConfigService;
use App\Services\Monitoring\SystemHealthService;
use App\Services\Security\TotpService;
use App\Services\Seo\AuditOperationalConfigService;
use App\Services\Serp\SerpProviderConfigService;
use App\Services\Serp\SerpProviderRegistry;
use App\Services\Serp\SerpSnapshotService;
use App\Services\Subscriptions\CompanyEntitlementService;
use App\Services\Subscriptions\PaymentGatewayInterface;
use App\Services\Subscriptions\SubscriptionSettingsService;
use App\Services\Tenancy\TenantContextService;
use Database\Seeders\SaasCatalogSeeder;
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
        private readonly TransactionalEmailService $mailer,
        private readonly GoogleIntegrationConfigService $googleIntegrationConfig,
        private readonly SerpProviderConfigService $serpConfig,
        private readonly SystemHealthService $healthService,
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly ActivityLogger $activityLogger,
        private readonly TenantContextService $tenantContext,
    ) {}

    public function dashboard(): View
    {
        app(SaasCatalogSeeder::class)->run();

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
        app(SaasCatalogSeeder::class)->run();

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
        app(SaasCatalogSeeder::class)->run();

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

    public function plans(Request $request): View
    {
        app(SaasCatalogSeeder::class)->run();

        $activeTab = $request->string('tab')->toString() === 'add-ons' ? 'add-ons' : 'plans';
        $search = trim($request->string('q')->toString());
        $statusFilter = trim($request->string('status')->toString());

        $allPlans = SubscriptionPlan::query()
            ->withCount(['subscriptions as active_subscriptions_count' => fn ($q) => $q->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Trial->value, SubscriptionStatus::Internal->value])])
            ->withCount('subscriptions')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $plans = $allPlans->filter(function (SubscriptionPlan $plan) use ($search, $statusFilter): bool {
            if ($statusFilter !== '' && $plan->status !== $statusFilter) {
                return false;
            }
            if ($search !== '') {
                $needle = mb_strtolower($search);
                $hay = mb_strtolower($plan->name.' '.$plan->code.' '.($plan->description ?? ''));
                if (! str_contains($hay, $needle)) {
                    return false;
                }
            }

            return true;
        })->values();

        $allAddOns = AddOn::query()
            ->withCount(['companyAddOns as active_tenants_count' => fn ($q) => $q->where('status', 'active')])
            ->withCount('companyAddOns')
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        $addOns = $allAddOns->filter(function (AddOn $addOn) use ($search, $statusFilter): bool {
            if ($statusFilter !== '' && $addOn->status !== $statusFilter) {
                return false;
            }
            if ($search !== '') {
                $needle = mb_strtolower($search);
                $hay = mb_strtolower($addOn->name.' '.$addOn->code.' '.$addOn->category.' '.($addOn->description ?? ''));
                if (! str_contains($hay, $needle)) {
                    return false;
                }
            }

            return true;
        })->values();

        $mostPopularPlan = $allPlans->sortByDesc('active_subscriptions_count')->first();

        return view('master-admin.plans', [
            'plans' => $plans,
            'allPlansCount' => $allPlans->count(),
            'addOns' => $addOns,
            'allAddOnsCount' => $allAddOns->count(),
            'activeTab' => $activeTab,
            'filters' => [
                'q' => $search,
                'status' => $statusFilter,
            ],
            'stats' => [
                'active_plans' => $allPlans->where('status', 'active')->count(),
                'subscribed_companies' => Subscription::query()->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Internal->value])->distinct('company_id')->count('company_id'),
                'trial_companies' => Subscription::query()->where('status', SubscriptionStatus::Trial->value)->where('trial_ends_at', '>', now())->distinct('company_id')->count('company_id'),
                'most_popular_plan' => ($mostPopularPlan && $mostPopularPlan->active_subscriptions_count > 0) ? $mostPopularPlan->name : 'Belum ada',
            ],
            'featureCatalog' => self::planFeatureCatalog(),
            'featureGroups' => self::planFeatureGroups(),
            'subscriptionMode' => $this->subscriptionSettings->mode(),
            'defaultTrialDays' => $this->subscriptionSettings->defaultTrialDays(),
            'paymentGateway' => $this->paymentGateway,
        ]);
    }

    public function createPlan(Request $request): View
    {
        app(SaasCatalogSeeder::class)->run();

        $draftKey = 'master_plan_create';
        $draft = WizardDraft::forUser($request->user(), $draftKey);

        return view('master-admin.plans.wizard', [
            'mode' => 'create',
            'plan' => null,
            'draftKey' => $draftKey,
            'draft' => $draft,
            'featureGroups' => self::planFeatureGroups(),
            'featureCatalog' => self::planFeatureCatalog(),
        ]);
    }

    public function editPlan(Request $request, SubscriptionPlan $plan): View
    {
        $draftKey = 'master_plan_edit_'.$plan->id;
        $draft = WizardDraft::forUser($request->user(), $draftKey);

        return view('master-admin.plans.wizard', [
            'mode' => 'edit',
            'plan' => $plan,
            'draftKey' => $draftKey,
            'draft' => $draft,
            'featureGroups' => self::planFeatureGroups(),
            'featureCatalog' => self::planFeatureCatalog(),
        ]);
    }

    public function createAddOn(Request $request): View
    {
        $draftKey = 'master_addon_create';
        $draft = WizardDraft::forUser($request->user(), $draftKey);

        return view('master-admin.add-ons.wizard', [
            'mode' => 'create',
            'addOn' => null,
            'draftKey' => $draftKey,
            'draft' => $draft,
            'entitlementOptions' => self::addOnEntitlementOptions(),
        ]);
    }

    public function editAddOn(Request $request, AddOn $addOn): View
    {
        $draftKey = 'master_addon_edit_'.$addOn->id;
        $draft = WizardDraft::forUser($request->user(), $draftKey);

        return view('master-admin.add-ons.wizard', [
            'mode' => 'edit',
            'addOn' => $addOn,
            'draftKey' => $draftKey,
            'draft' => $draft,
            'entitlementOptions' => self::addOnEntitlementOptions(),
        ]);
    }

    /**
     * @return array<string, array{label: string, description: string, items: array<string, string>}>
     */
    public static function planFeatureGroups(): array
    {
        return [
            'core_seo' => [
                'label' => 'Core SEO & Content',
                'description' => 'Audit halaman, manajemen artikel, dan crawler website.',
                'items' => [
                    'seo_checker' => 'SEO Checker & On-Page Audit',
                    'article_management' => 'Article Management',
                    'website_crawler' => 'Website Crawler & Verification',
                ],
            ],
            'search_keywords' => [
                'label' => 'Search Performance & Keywords',
                'description' => 'Integrasi Google Search Console, inventaris keyword, dan ranking.',
                'items' => [
                    'search_performance' => 'Google Search Console Performance',
                    'keyword_inventory' => 'Keyword Inventory',
                    'ranking_monitor' => 'Ranking Monitor (Beta)',
                ],
            ],
            'ai_automation' => [
                'label' => 'AI & Recommendations',
                'description' => 'Asisten rekomendasi optimasi berbasis Gemini AI.',
                'items' => [
                    'ai_assistant' => 'AI SEO Assistant (Gemini)',
                ],
            ],
            'reporting' => [
                'label' => 'Reporting & Analytics',
                'description' => 'Ekspor laporan PDF/Excel dan perbandingan tren lanjutan.',
                'items' => [
                    'reports' => 'Reports & PDF/Excel Export',
                    'advanced_analytics' => 'Advanced Analytics & Comparison',
                ],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function addOnEntitlementOptions(): array
    {
        return [
            '' => 'Tanpa perubahan kuota (Fitur / Layanan khusus)',
            'max_websites' => 'Tambahan Maksimal Website (max_websites)',
            'max_users' => 'Tambahan Kursi Anggota Tim (max_users)',
            'max_crawls_per_month' => 'Tambahan Kuota Crawl / Bulan (max_crawls_per_month)',
            'ai_credits_monthly' => 'Tambahan AI Credits / Bulan (ai_credits_monthly)',
            'history_retention_days' => 'Tambahan Retensi Data / Hari (history_retention_days)',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function planFeatureCatalog(): array
    {
        return [
            'seo_checker' => 'SEO Checker & On-Page Audit',
            'article_management' => 'Article Management',
            'search_performance' => 'Google Search Console Performance',
            'ranking_monitor' => 'Ranking Monitor (Beta)',
            'keyword_inventory' => 'Keyword Inventory',
            'reports' => 'Reports & PDF/Excel Export',
            'ai_assistant' => 'AI SEO Assistant (Gemini)',
            'website_crawler' => 'Website Crawler & Verification',
            'advanced_analytics' => 'Advanced Analytics & Comparison',
        ];
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9_\-]+$/i'],
            'description' => ['nullable', 'string', 'max:500'],
            'billing_cycle' => ['required', Rule::in(['monthly', 'annual'])],
            'price_amount' => ['required', 'integer', 'min:0'],
            'annual_price_amount' => ['nullable', 'integer', 'min:0'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:365'],
            'max_websites' => ['nullable', 'integer', 'min:1'],
            'max_users' => ['nullable', 'integer', 'min:1'],
            'max_crawls_per_month' => ['nullable', 'integer', 'min:1'],
            'ai_credits_monthly' => ['nullable', 'integer', 'min:0'],
            'history_retention_days' => ['nullable', 'integer', 'min:7'],
            'status' => ['required', Rule::in(['draft', 'active'])],
            'features' => ['nullable', 'array'],
        ]);

        if ($validated['status'] === 'active' && (int) $validated['price_amount'] <= 0) {
            return back()->withInput()->with('error', 'Paket komersial baru tidak dapat langsung diaktifkan dengan harga IDR 0. Simpan sebagai Draft atau isi harga lebih dari 0.');
        }

        $code = filled($validated['code'] ?? null)
            ? strtolower(trim((string) $validated['code']))
            : Str::slug((string) $validated['name'], '_');
        if ($code === '' || SubscriptionPlan::query()->where('code', $code)->exists()) {
            $code = ($code ?: 'plan').'_'.strtolower(Str::random(4));
        }

        $featureMap = [];
        $submittedFeatures = is_array($validated['features'] ?? null) ? $validated['features'] : [];
        foreach (array_keys(self::planFeatureCatalog()) as $key) {
            $featureMap[$key] = in_array($key, $submittedFeatures, true);
        }

        $plan = SubscriptionPlan::query()->create([
            'code' => $code,
            'name' => trim((string) $validated['name']),
            'description' => $validated['description'] ?? null,
            'price_amount' => (int) $validated['price_amount'],
            'annual_price_amount' => (int) ($validated['annual_price_amount'] ?? 0),
            'currency' => 'IDR',
            'billing_cycle' => (string) $validated['billing_cycle'],
            'duration_days' => $validated['billing_cycle'] === 'annual' ? 365 : 30,
            'trial_days' => (int) $validated['trial_days'],
            'max_websites' => ($validated['max_websites'] ?? null) !== null && $validated['max_websites'] !== '' ? (int) $validated['max_websites'] : null,
            'max_users' => ($validated['max_users'] ?? null) !== null && $validated['max_users'] !== '' ? (int) $validated['max_users'] : null,
            'max_crawls_per_month' => ($validated['max_crawls_per_month'] ?? null) !== null && $validated['max_crawls_per_month'] !== '' ? (int) $validated['max_crawls_per_month'] : null,
            'ai_credits_monthly' => ($validated['ai_credits_monthly'] ?? null) !== null && $validated['ai_credits_monthly'] !== '' ? (int) $validated['ai_credits_monthly'] : null,
            'history_retention_days' => ($validated['history_retention_days'] ?? null) !== null && $validated['history_retention_days'] !== '' ? (int) $validated['history_retention_days'] : 90,
            'features' => $featureMap,
            'is_internal_plan' => false,
            'is_trial_plan' => false,
            'status' => (string) $validated['status'],
            'is_active' => $validated['status'] === 'active',
            'sort_order' => (int) SubscriptionPlan::query()->max('sort_order') + 10,
        ]);

        $this->activityLogger->log(
            action: 'master_admin.plan_created',
            actor: $request->user(),
            subject: $plan,
            metadata: ['plan_code' => $plan->code, 'price_amount' => $plan->price_amount, 'status' => $plan->status],
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        WizardDraft::clearFor($request->user(), 'master_plan_create');

        return redirect()
            ->route('master-admin.plans.index', ['tab' => 'plans'])
            ->with('status', "Paket baru '{$plan->name}' ({$plan->code}) berhasil dibuat.");
    }

    public function updatePlan(Request $request, SubscriptionPlan $plan): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'billing_cycle' => ['nullable', Rule::in(['monthly', 'annual'])],
            'price_amount' => ['required', 'integer', 'min:0'],
            'annual_price_amount' => ['nullable', 'integer', 'min:0'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:365'],
            'max_websites' => ['nullable', 'integer', 'min:1'],
            'max_users' => ['nullable', 'integer', 'min:1'],
            'max_crawls_per_month' => ['nullable', 'integer', 'min:1'],
            'ai_credits_monthly' => ['nullable', 'integer', 'min:0'],
            'history_retention_days' => ['nullable', 'integer', 'min:7'],
            'status' => ['required', Rule::in(['draft', 'active', 'archived'])],
            'features' => ['nullable', 'array'],
        ]);

        // Safety guard: never accidentally publish a paid commercial plan with IDR 0 price
        if ($validated['status'] === 'active'
            && ! $plan->is_internal_plan
            && ! $plan->is_trial_plan
            && (int) $validated['price_amount'] <= 0
        ) {
            return back()->with('error', "Paket komersial '{$plan->name}' tidak dapat diaktifkan dengan harga IDR 0. Isi harga bulanan terlebih dahulu.");
        }

        $featureMap = $plan->features ?? [];
        if ($request->has('features_submitted')) {
            $submittedFeatures = is_array($validated['features'] ?? null) ? $validated['features'] : [];
            $featureMap = [];
            foreach (array_keys(self::planFeatureCatalog()) as $key) {
                $featureMap[$key] = in_array($key, $submittedFeatures, true);
            }
        }

        $activeSubsCount = $plan->subscriptions()
            ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Trial->value, SubscriptionStatus::Internal->value])
            ->count();

        $plan->update([
            'name' => trim($validated['name']),
            'description' => array_key_exists('description', $validated) ? $validated['description'] : $plan->description,
            'billing_cycle' => (string) ($validated['billing_cycle'] ?? $plan->billing_cycle ?? 'monthly'),
            'price_amount' => (int) $validated['price_amount'],
            'annual_price_amount' => (int) ($validated['annual_price_amount'] ?? $plan->annual_price_amount ?? 0),
            'trial_days' => (int) $validated['trial_days'],
            'max_websites' => ($validated['max_websites'] ?? null) !== null && $validated['max_websites'] !== '' ? (int) $validated['max_websites'] : null,
            'max_users' => ($validated['max_users'] ?? null) !== null && $validated['max_users'] !== '' ? (int) $validated['max_users'] : null,
            'max_crawls_per_month' => ($validated['max_crawls_per_month'] ?? null) !== null && $validated['max_crawls_per_month'] !== '' ? (int) $validated['max_crawls_per_month'] : null,
            'ai_credits_monthly' => ($validated['ai_credits_monthly'] ?? null) !== null && $validated['ai_credits_monthly'] !== '' ? (int) $validated['ai_credits_monthly'] : null,
            'history_retention_days' => ($validated['history_retention_days'] ?? null) !== null && $validated['history_retention_days'] !== '' ? (int) $validated['history_retention_days'] : $plan->history_retention_days,
            'features' => $featureMap,
            'status' => $validated['status'],
            'is_active' => $validated['status'] === 'active',
        ]);

        $this->activityLogger->log(
            action: 'master_admin.plan_updated',
            actor: $request->user(),
            subject: $plan,
            metadata: ['plan_code' => $plan->code, 'price_amount' => $plan->price_amount, 'status' => $plan->status, 'active_subscriptions_preserved' => $activeSubsCount],
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        $preservedNote = $activeSubsCount > 0
            ? " ({$activeSubsCount} langganan aktif yang sudah berjalan tetap terlindungi oleh snapshot konfigurasi.)"
            : '';

        WizardDraft::clearFor($request->user(), 'master_plan_edit_'.$plan->id);

        return redirect()
            ->route('master-admin.plans.index', ['tab' => 'plans'])
            ->with('status', "Konfigurasi paket {$plan->name} berhasil disimpan.{$preservedNote}");
    }

    public function duplicatePlan(Request $request, SubscriptionPlan $plan): RedirectResponse
    {
        $newCode = $plan->code.'_copy_'.strtolower(Str::random(4));
        $copy = SubscriptionPlan::query()->create([
            'code' => $newCode,
            'name' => $plan->name.' (Copy)',
            'description' => $plan->description,
            'price_amount' => $plan->price_amount,
            'annual_price_amount' => $plan->annual_price_amount,
            'currency' => $plan->currency,
            'billing_cycle' => $plan->billing_cycle,
            'duration_days' => $plan->duration_days,
            'trial_days' => $plan->trial_days,
            'max_websites' => $plan->max_websites,
            'max_users' => $plan->max_users,
            'max_articles' => $plan->max_articles,
            'max_audits_per_month' => $plan->max_audits_per_month,
            'max_crawls_per_month' => $plan->max_crawls_per_month,
            'max_keywords' => $plan->max_keywords,
            'ai_credits_daily' => $plan->ai_credits_daily,
            'ai_credits_monthly' => $plan->ai_credits_monthly,
            'sync_limit_daily' => $plan->sync_limit_daily,
            'history_retention_days' => $plan->history_retention_days,
            'features' => $plan->features,
            'is_internal_plan' => false,
            'is_trial_plan' => false,
            'status' => 'draft',
            'is_active' => false,
            'sort_order' => $plan->sort_order + 1,
        ]);

        $this->activityLogger->log(
            action: 'master_admin.plan_duplicated',
            actor: $request->user(),
            subject: $copy,
            metadata: ['source_plan_code' => $plan->code, 'new_plan_code' => $copy->code],
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        return back()->with('status', "Paket '{$plan->name}' berhasil diduplikasi sebagai '{$copy->name}' (Draft).");
    }

    public function togglePlanStatus(Request $request, SubscriptionPlan $plan): RedirectResponse
    {
        $willActivate = $plan->status !== 'active';

        if ($willActivate && ! $plan->is_internal_plan && ! $plan->is_trial_plan && (int) $plan->price_amount <= 0) {
            return back()->with('error', "Paket '{$plan->name}' tidak dapat diaktifkan pada harga IDR 0. Edit harga paket terlebih dahulu.");
        }

        $newStatus = $willActivate ? 'active' : 'draft';
        $activeSubs = $plan->subscriptions()->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Trial->value])->count();

        $plan->update([
            'status' => $newStatus,
            'is_active' => $willActivate,
        ]);

        $this->activityLogger->log(
            action: 'master_admin.plan_toggled',
            actor: $request->user(),
            subject: $plan,
            metadata: ['plan_code' => $plan->code, 'new_status' => $newStatus, 'grandfathered_subscriptions' => $activeSubs],
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        $msg = $willActivate
            ? "Paket '{$plan->name}' diaktifkan."
            : "Paket '{$plan->name}' dinonaktifkan untuk pendaftaran baru.".($activeSubs > 0 ? " {$activeSubs} langganan aktif tetap berjalan tanpa kehilangan data." : '');

        return back()->with('status', $msg);
    }

    public function archivePlan(Request $request, SubscriptionPlan $plan): RedirectResponse
    {
        if ($plan->is_internal_plan) {
            return back()->with('error', 'Internal Plan tidak dapat diarsipkan karena dibutuhkan untuk Internal Workspace.');
        }

        $activeSubs = $plan->subscriptions()->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Trial->value])->count();

        $plan->update([
            'status' => 'archived',
            'is_active' => false,
        ]);

        $this->activityLogger->log(
            action: 'master_admin.plan_archived',
            actor: $request->user(),
            subject: $plan,
            metadata: ['plan_code' => $plan->code, 'grandfathered_subscriptions' => $activeSubs],
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        return back()->with('status', "Paket '{$plan->name}' diarsipkan dengan aman.".($activeSubs > 0 ? " {$activeSubs} perusahaan yang sedang berlangganan tetap terlindungi oleh snapshot paket." : ''));
    }

    public function duplicateAddOn(Request $request, AddOn $addOn): RedirectResponse
    {
        $copy = AddOn::query()->create([
            'code' => $addOn->code.'_copy_'.strtolower(Str::random(4)),
            'name' => $addOn->name.' (Copy)',
            'category' => $addOn->category,
            'price_amount' => $addOn->price_amount,
            'currency' => $addOn->currency,
            'billing_cycle' => $addOn->billing_cycle,
            'entitlement_key' => $addOn->entitlement_key,
            'entitlement_increment' => $addOn->entitlement_increment,
            'description' => $addOn->description,
            'status' => 'draft',
            'is_active' => false,
        ]);

        return back()->with('status', "Add-on '{$addOn->name}' diduplikasi sebagai '{$copy->name}' (Draft).");
    }

    public function toggleAddOnStatus(Request $request, AddOn $addOn): RedirectResponse
    {
        $willActivate = $addOn->status !== 'active';
        if ($willActivate && (int) $addOn->price_amount <= 0) {
            return back()->with('error', "Add-on '{$addOn->name}' tidak dapat diaktifkan pada harga IDR 0.");
        }

        $activeTenants = $addOn->companyAddOns()->where('status', 'active')->count();
        $addOn->update([
            'status' => $willActivate ? 'active' : 'draft',
            'is_active' => $willActivate,
        ]);

        $msg = $willActivate
            ? "Add-on '{$addOn->name}' diaktifkan."
            : "Add-on '{$addOn->name}' dinonaktifkan untuk pembelian baru.".($activeTenants > 0 ? " {$activeTenants} tenant yang sudah memiliki add-on ini tetap terjaga sampai periode berakhir." : '');

        return back()->with('status', $msg);
    }

    public function archiveAddOn(Request $request, AddOn $addOn): RedirectResponse
    {
        $activeTenants = $addOn->companyAddOns()->where('status', 'active')->count();
        $addOn->update(['status' => 'archived', 'is_active' => false]);

        return back()->with('status', "Add-on '{$addOn->name}' diarsipkan dengan aman.".($activeTenants > 0 ? " {$activeTenants} penggunaan aktif tetap dipertahankan." : ''));
    }

    public function updateAddOn(Request $request, AddOn $addOn): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:40'],
            'billing_cycle' => ['nullable', Rule::in(['monthly', 'annual', 'one_time'])],
            'price_amount' => ['required', 'integer', 'min:0'],
            'entitlement_key' => ['nullable', 'string', 'max:60'],
            'entitlement_increment' => ['nullable', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:500'],
            'status' => ['required', Rule::in(['draft', 'active', 'archived'])],
        ]);

        if ($validated['status'] === 'active' && (int) $validated['price_amount'] <= 0) {
            return back()->withInput()->with('error', "Add-on '{$addOn->name}' tidak dapat diaktifkan dengan harga IDR 0.");
        }

        $addOn->update([
            'name' => trim($validated['name']),
            'category' => $validated['category'] ?? $addOn->category,
            'billing_cycle' => $validated['billing_cycle'] ?? $addOn->billing_cycle ?? 'monthly',
            'price_amount' => (int) $validated['price_amount'],
            'entitlement_key' => array_key_exists('entitlement_key', $validated) ? ($validated['entitlement_key'] ?: null) : $addOn->entitlement_key,
            'entitlement_increment' => array_key_exists('entitlement_increment', $validated) && $validated['entitlement_increment'] !== null && $validated['entitlement_increment'] !== ''
                ? (int) $validated['entitlement_increment']
                : $addOn->entitlement_increment,
            'description' => array_key_exists('description', $validated) ? $validated['description'] : $addOn->description,
            'status' => $validated['status'],
            'is_active' => $validated['status'] === 'active',
        ]);

        WizardDraft::clearFor($request->user(), 'master_addon_edit_'.$addOn->id);

        $this->activityLogger->log(
            action: 'master_admin.addon_updated',
            actor: $request->user(),
            subject: $addOn,
            metadata: ['add_on_code' => $addOn->code, 'price_amount' => $addOn->price_amount, 'status' => $addOn->status],
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        return redirect()
            ->route('master-admin.plans.index', ['tab' => 'add-ons'])
            ->with('status', "Add-on {$addOn->name} berhasil diperbarui.");
    }

    public function storeAddOn(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9_\-]+$/i'],
            'category' => ['required', 'string', 'max:40'],
            'billing_cycle' => ['nullable', Rule::in(['monthly', 'annual', 'one_time'])],
            'price_amount' => ['required', 'integer', 'min:0'],
            'entitlement_key' => ['nullable', 'string', 'max:60'],
            'entitlement_increment' => ['nullable', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:500'],
            'status' => ['nullable', Rule::in(['draft', 'active'])],
        ]);

        $status = (string) ($validated['status'] ?? 'draft');
        if ($status === 'active' && (int) $validated['price_amount'] <= 0) {
            return back()->withInput()->with('error', 'Add-on komersial tidak dapat langsung diaktifkan dengan harga IDR 0. Simpan sebagai Draft atau isi harga lebih dari 0.');
        }

        $code = filled($validated['code'] ?? null)
            ? strtolower(trim((string) $validated['code']))
            : Str::slug($validated['name'], '_');
        if ($code === '' || AddOn::query()->where('code', $code)->exists()) {
            $code = ($code ?: 'addon').'_'.strtolower(Str::random(4));
        }

        $addOn = AddOn::query()->create([
            'code' => $code,
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'price_amount' => (int) $validated['price_amount'],
            'currency' => 'IDR',
            'billing_cycle' => (string) ($validated['billing_cycle'] ?? 'monthly'),
            'entitlement_key' => $validated['entitlement_key'] ?: null,
            'entitlement_increment' => $validated['entitlement_increment'] ?: null,
            'description' => $validated['description'] ?? null,
            'status' => $status,
            'is_active' => $status === 'active',
        ]);

        WizardDraft::clearFor($request->user(), 'master_addon_create');

        return redirect()
            ->route('master-admin.plans.index', ['tab' => 'add-ons'])
            ->with('status', "Add-on baru '{$addOn->name}' berhasil dibuat (".strtoupper($addOn->status).').');
    }

    public function googleIntegration(): View
    {
        return view('master-admin.google-integration', [
            'summary' => $this->googleIntegrationConfig->statusSummary(),
            'stats' => [
                'active_accounts' => GscConnection::query()->whereNull('disconnected_at')->where('auth_mode', 'oauth')->count(),
                'connected_websites' => Website::query()->where('gsc_connection_status', 'connected')->count(),
                'error_connections' => Website::query()->whereIn('gsc_connection_status', ['token_expired', 'access_revoked', 'permission_insufficient', 'sync_error', 'google_api_unavailable', 'error'])->count(),
            ],
        ]);
    }

    public function updateGoogleIntegration(Request $request): RedirectResponse
    {
        $existingClientId = $this->googleIntegrationConfig->clientId();

        $validated = $request->validate([
            'client_id' => [$existingClientId === '' ? 'required' : 'nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:255'],
            'redirect_uri' => ['required', 'url', 'max:500'],
        ]);

        $clientId = filled($validated['client_id'] ?? null) ? trim((string) $validated['client_id']) : $existingClientId;

        $this->googleIntegrationConfig->savePlatformConfig(
            clientId: $clientId,
            clientSecret: $validated['client_secret'] ?? null,
            redirectUri: trim((string) $validated['redirect_uri']),
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('master-admin.google-integration.index')
            ->with('status', 'Konfigurasi Google OAuth platform berhasil diperbarui.');
    }

    public function serpProvider(): View
    {
        return view('master-admin.serp-provider', [
            'summary' => $this->serpConfig->summary(),
            'providers' => $this->serpConfig->all(),
            'adapters' => app(SerpProviderRegistry::class)->all(),
            'freeDiscovery' => app(FreeDiscoveryConfigService::class)->summary(),
            'freeDiscoveryStatuses' => app(FreeSearchDiscoveryManager::class)->providerStatuses(),
        ]);
    }

    public function updateSerpProvider(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'provider' => ['required', Rule::in(['none', 'serper'])],
            'enabled' => ['nullable', 'boolean'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'monthly_limit' => ['required', 'integer', 'min:0', 'max:1000000'],
            'results_limit' => ['required', 'integer', 'min:10', 'max:30'],
            'cost_per_request_usd' => ['required', 'numeric', 'min:0', 'max:1'],
        ]);

        $provider = (string) $validated['provider'];
        $enabled = $request->boolean('enabled') && $provider !== 'none';

        if ($enabled && blank($validated['api_key'] ?? null) && $this->serpConfig->apiKey() === '') {
            return back()->withInput()->with('error', 'Masukkan API Key resmi terlebih dahulu sebelum mengaktifkan SERP Provider.');
        }

        $this->serpConfig->saveConfig(
            provider: $provider,
            enabled: $enabled,
            apiKey: $validated['api_key'] ?? null,
            monthlyLimit: (int) $validated['monthly_limit'],
            resultsLimit: (int) $validated['results_limit'],
            costPerRequestUsd: (float) $validated['cost_per_request_usd'],
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('master-admin.serp-provider.index')
            ->with('status', 'Konfigurasi SERP Provider berhasil diperbarui.');
    }

    public function testSerpProvider(Request $request, SerpSnapshotService $snapshotService): RedirectResponse
    {
        $result = $snapshotService->testActiveProviderConnection();

        $this->activityLogger->log(
            action: 'master_admin.serp_provider.tested',
            actor: $request->user(),
            metadata: [
                'provider' => $result['provider'],
                'ok' => $result['ok'],
                'results_count' => $result['results_count'],
            ],
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('master-admin.serp-provider.index')
            ->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    public function emailProvider(): View
    {
        $config = $this->emailConfig->publicConfig();

        return view('master-admin.email-provider', [
            'config' => $config,
            'dnsStatus' => $this->emailConfig->inspectSenderDns($config['sender_domain']),
            'externalReady' => $this->emailConfig->isExternalProviderReady(),
            'stats' => [
                'sent_to_provider' => EmailDeliveryLog::query()->whereIn('status', ['sent_to_provider', 'sent', 'accepted', 'delivered'])->count(),
                'log_only' => EmailDeliveryLog::query()->where('status', 'log_only')->count(),
                'failed' => EmailDeliveryLog::query()->whereIn('status', ['failed', 'bounced', 'rejected'])->count(),
            ],
            'logs' => EmailDeliveryLog::query()
                ->with(['user:id,name,email', 'company:id,name'])
                ->latest('id')
                ->paginate(20),
        ]);
    }

    public function updateEmailProvider(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'provider' => ['required', Rule::in(EmailProviderConfigService::VALID_PROVIDERS)],
            'host' => ['nullable', 'string', 'max:255'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'username' => ['nullable', 'string', 'max:255'],
            'secret' => ['nullable', 'string', 'max:512'],
            'encryption' => ['nullable', Rule::in(['tls', 'ssl', 'none'])],
            'from_name' => ['required', 'string', 'max:120'],
            'from_address' => ['required', 'email', 'max:255'],
            'is_enabled' => ['nullable', 'boolean'],
        ]);

        $this->emailConfig->update($validated, $request->user(), $request->ip());

        return back()->with('status', 'Konfigurasi Email Provider berhasil disimpan secara aman (kredensial terenkripsi).');
    }

    public function testEmailConnection(): RedirectResponse
    {
        $result = $this->emailConfig->testConnection();

        return back()->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    public function sendTestEmail(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'test_email' => ['required', 'email', 'max:255'],
        ]);

        $delivery = $this->mailer->send(
            recipientEmail: (string) $validated['test_email'],
            subject: 'Test Pengiriman Email Transactional — SEO TRACKER',
            templateKey: 'test_email',
            templateData: [
                'heading' => 'Konfirmasi Pengiriman Email SEO TRACKER',
                'intro' => 'Email ini dikirim dari panel Master Admin SEO TRACKER untuk memverifikasi koneksi transactional email provider Anda.',
                'security_note' => 'Waktu pengiriman: '.now()->timezone((string) config('app.timezone', 'Asia/Jakarta'))->format('d M Y H:i:s').' WIB.',
            ],
            user: $request->user(),
        );

        if ($delivery->status === TransactionalEmailService::STATUS_SENT_TO_PROVIDER) {
            $msgId = $delivery->provider_message_id ? " (Message ID: {$delivery->provider_message_id})" : '';

            return back()->with(
                'status',
                'Email diterima oleh mail provider ('.strtoupper($delivery->provider).") untuk diproses ke {$validated['test_email']}{$msgId}. Catatan: status ini menandakan provider menerima pesan — periksa inbox/spam Gmail penerima dan pastikan SPF/DKIM/DMARC domain pengirim valid."
            );
        }

        if ($delivery->status === TransactionalEmailService::STATUS_LOG_ONLY) {
            return back()->with('error', $delivery->error_message ?: 'Provider masih dalam mode LOG (tidak mengirim ke Gmail).');
        }

        return back()->with('error', 'Pengiriman test email gagal: '.($delivery->error_message ?: 'Periksa konfigurasi provider.'));
    }

    public function billing(): View
    {
        return view('master-admin.billing', [
            'paymentGateway' => $this->paymentGateway,
            'invoices' => Invoice::query()->with(['company:id,name', 'subscription.plan:id,name'])->latest('id')->paginate(20),
            'payments' => Payment::query()->with(['company:id,name', 'invoice:id,invoice_number', 'verifier:id,name'])->latest('id')->limit(20)->get(),
            'verifiedRevenue' => (int) Payment::query()->where('status', 'verified')->where('currency', 'IDR')->sum('amount'),
        ]);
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
