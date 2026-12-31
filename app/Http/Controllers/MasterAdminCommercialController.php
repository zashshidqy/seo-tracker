<?php

namespace App\Http\Controllers;

use App\Enums\SubscriptionStatus;
use App\Models\AddOn;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\WizardDraft;
use App\Services\ActivityLogger;
use App\Services\Subscriptions\PaymentGatewayInterface;
use App\Services\Subscriptions\SubscriptionSettingsService;
use Database\Seeders\SaasCatalogSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Master Admin Commercial Control Plane: Subscription Plans, Add-ons, Pricing & Manual Billing Ledger.
 */
class MasterAdminCommercialController extends Controller
{
    public function __construct(
        private readonly SubscriptionSettingsService $subscriptionSettings,
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function plans(Request $request): View
    {
        if (! SubscriptionPlan::query()->exists()) {
            app(SaasCatalogSeeder::class)->run();
        }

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
                'description' => 'Integrasi Google Search Console, inventaris keyword, dan kompetitor.',
                'items' => [
                    'search_performance' => 'Google Search Console Performance',
                    'keyword_inventory' => 'Keyword Inventory',
                    'competitor_discovery' => 'Competitor Intelligence',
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
            'max_articles' => 'Tambahan Maksimal Artikel (max_articles)',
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
            'keyword_inventory' => 'Keyword Inventory',
            'competitor_discovery' => 'Competitor Intelligence',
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
            'max_articles' => ['nullable', 'integer', 'min:1'],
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
            'max_articles' => ($validated['max_articles'] ?? null) !== null && $validated['max_articles'] !== '' ? (int) $validated['max_articles'] : null,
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
            'max_articles' => ['nullable', 'integer', 'min:1'],
            'max_crawls_per_month' => ['nullable', 'integer', 'min:1'],
            'ai_credits_monthly' => ['nullable', 'integer', 'min:0'],
            'history_retention_days' => ['nullable', 'integer', 'min:7'],
            'status' => ['required', Rule::in(['draft', 'active', 'archived'])],
            'features' => ['nullable', 'array'],
        ]);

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
            'max_articles' => array_key_exists('max_articles', $validated)
                ? (($validated['max_articles'] !== null && $validated['max_articles'] !== '') ? (int) $validated['max_articles'] : null)
                : $plan->max_articles,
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

    public function billing(): View
    {
        return view('master-admin.billing', [
            'paymentGateway' => $this->paymentGateway,
            'invoices' => Invoice::query()->with(['company:id,name', 'subscription.plan:id,name'])->latest('id')->paginate(20),
            'payments' => Payment::query()->with(['company:id,name', 'invoice:id,invoice_number', 'verifier:id,name'])->latest('id')->limit(20)->get(),
            'verifiedRevenue' => (int) Payment::query()->where('status', 'verified')->where('currency', 'IDR')->sum('amount'),
        ]);
    }
}
