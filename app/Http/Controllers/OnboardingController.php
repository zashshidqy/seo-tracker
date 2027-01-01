<?php

namespace App\Http\Controllers;

use App\Enums\CompanyVerificationStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\WebsitePlatform;
use App\Enums\WebsiteVerificationMethod;
use App\Enums\WebsiteVerificationStatus;
use App\Models\CustomerLead;
use App\Models\SubscriptionPlan;
use App\Models\Website;
use App\Services\Email\TransactionalEmailService;
use App\Services\Identity\CompanyIdentityProtectionService;
use App\Services\Subscriptions\CompanyEntitlementService;
use App\Services\Subscriptions\SubscriptionSettingsService;
use App\Services\Tenancy\TenantContextService;
use App\Services\Websites\WebsiteAccessService;
use Database\Seeders\SaasCatalogSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    public function __construct(
        private readonly TenantContextService $tenantContext,
        private readonly CompanyEntitlementService $entitlements,
        private readonly SubscriptionSettingsService $subscriptionSettings,
        private readonly WebsiteAccessService $websiteAccess,
        private readonly TransactionalEmailService $mailer,
        private readonly CompanyIdentityProtectionService $identityProtection,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        if (! SubscriptionPlan::query()->where('code', 'free_trial')->exists()) {
            app(SaasCatalogSeeder::class)->run();
        }

        $user = $request->user();
        if (! $user->hasVerifiedEmail() && ! $user->isMasterAdmin()) {
            return redirect()->route('verification.otp.show');
        }

        $company = $this->tenantContext->resolveActiveCompany($user, $request);
        $subscription = $company ? $this->entitlements->resolveForCompany($company) : null;
        $websitesCount = $company ? $company->websites()->count() : 0;

        $step = 1;
        if ($company !== null && $subscription === null) {
            $step = 2;
        } elseif ($company !== null && $subscription !== null && $websitesCount === 0) {
            $step = 3;
        } elseif ($company !== null && $subscription !== null && $websitesCount > 0) {
            $step = 4;
        }

        return view('onboarding.index', [
            'step' => $step,
            'company' => $company,
            'subscription' => $subscription,
            'websites' => $company ? $company->websites()->latest('id')->get() : collect(),
            'trialPlan' => SubscriptionPlan::query()->where('code', 'free_trial')->first(),
            'activePaidPlans' => SubscriptionPlan::query()
                ->where('is_internal_plan', false)
                ->where('is_trial_plan', false)
                ->where('status', 'active')
                ->orderBy('sort_order')
                ->get(),
            'platforms' => WebsitePlatform::cases(),
        ]);
    }

    public function storeCompany(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user->hasVerifiedEmail() && ! $user->isMasterAdmin()) {
            return redirect()->route('verification.otp.show');
        }

        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:160'],
            'billing_email' => ['nullable', 'email', 'max:255'],
            'timezone' => ['nullable', 'timezone'],
        ]);

        $possibleDuplicate = $this->identityProtection->hasPossibleDuplicateCompanyName((string) $validated['company_name']);

        $company = $this->tenantContext->createCompanyForUser(
            creator: $user,
            name: (string) $validated['company_name'],
            billingEmail: $validated['billing_email'] ?? $user->email,
            timezone: $validated['timezone'] ?? 'Asia/Jakarta',
            ipAddress: $request->ip(),
        );

        // Email verification is strictly distinct from legal company verification: mark at most EmailVerified
        if ($user->hasVerifiedEmail() && $company->verification_status === CompanyVerificationStatus::Unverified) {
            $company->update(['verification_status' => CompanyVerificationStatus::EmailVerified]);
        }

        $request->session()->put(TenantContextService::SESSION_KEY, $company->id);
        CustomerLead::query()->where('user_id', $user->id)->update([
            'company_id' => $company->id,
            'company_name' => $company->name,
        ]);

        $redirect = redirect()->route('onboarding.index')
            ->with('status', "Workspace '{$company->name}' berhasil dibuat (status: belum terverifikasi secara legal). Lanjutkan memilih Free Trial atau paket.");

        if ($possibleDuplicate) {
            // Non-leaking duplicate warning: never exposes other tenant's data!
            $redirect->with(
                'duplicate_company_warning',
                'Terdapat kemungkinan workspace lain menggunakan nama perusahaan serupa. Workspace Anda tetap dapat digunakan secara terisolasi. Jika Anda perwakilan resmi perusahaan tersebut, Anda dapat mengajukan Verifikasi Perusahaan atau Permintaan Akses di menu Company Verification.'
            );
        }

        return $redirect;
    }

    public function selectPlan(Request $request): RedirectResponse
    {
        if (! SubscriptionPlan::query()->where('code', 'free_trial')->exists()) {
            app(SaasCatalogSeeder::class)->run();
        }

        $user = $request->user();
        if (! $user->hasVerifiedEmail() && ! $user->isMasterAdmin()) {
            return redirect()->route('verification.otp.show');
        }

        $company = $this->tenantContext->resolveActiveCompany($user, $request);
        if ($company === null) {
            return redirect()->route('onboarding.index')->with('error', 'Buat perusahaan terlebih dahulu (Langkah 1).');
        }

        $validated = $request->validate([
            'plan_code' => ['required', 'string', 'max:60'],
        ]);

        // Strictly prevent external companies from ever self-selecting Internal Plan
        $plan = SubscriptionPlan::query()
            ->where('code', $validated['plan_code'])
            ->where('is_internal_plan', false)
            ->where('status', 'active')
            ->first();

        if ($plan === null) {
            $defaultDays = $this->subscriptionSettings->defaultTrialDays();

            return back()->with('error', "Paket yang dipilih tidak tersedia. Gunakan Free Trial {$defaultDays} hari atau hubungi admin.");
        }

        $trialDays = $plan->is_trial_plan
            ? $this->subscriptionSettings->defaultTrialDays()
            : ($plan->trial_days ?: $this->subscriptionSettings->defaultTrialDays());

        $subscription = $this->entitlements->assignCompanySubscription(
            company: $company,
            plan: $plan,
            status: SubscriptionStatus::Trial,
            actor: $user,
            trialDays: $trialDays,
            notes: 'Started via self-serve onboarding',
            ipAddress: $request->ip(),
        );

        CustomerLead::query()->where('user_id', $user->id)->update([
            'company_id' => $company->id,
            'plan_interest' => $plan->code,
            'trial_status' => 'trial',
        ]);

        $this->mailer->send(
            recipientEmail: $user->email,
            subject: "Masa Percobaan ({$plan->name}) SEO TRACKER Dimulai",
            templateKey: 'trial_started',
            templateData: [
                'heading' => "Free Trial {$company->name} Aktif!",
                'intro' => "Masa percobaan paket {$plan->name} ({$trialDays} hari) untuk {$company->name} telah aktif sampai ".($subscription->trial_ends_at?->timezone($company->timezone ?: 'Asia/Jakarta')->format('d M Y') ?? "{$trialDays} hari").'.',
                'action_label' => 'Tambahkan Website Pertama',
                'action_url' => route('onboarding.index'),
            ],
            user: $user,
            companyId: $company->id,
        );

        return redirect()->route('onboarding.index')
            ->with('status', "Paket {$plan->name} (Trial {$trialDays} hari) aktif! Sekarang tambahkan website pertama Anda.");
    }

    public function storeWebsite(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user->hasVerifiedEmail() && ! $user->isMasterAdmin()) {
            return redirect()->route('verification.otp.show');
        }

        $company = $this->tenantContext->resolveActiveCompany($user, $request);
        if ($company === null) {
            return redirect()->route('onboarding.index')->with('error', 'Buat perusahaan terlebih dahulu (Langkah 1).');
        }

        $subscription = $this->entitlements->resolveForCompany($company);
        if ($subscription === null) {
            return redirect()->route('onboarding.index')->with('error', 'Pilih paket Free Trial terlebih dahulu (Langkah 2) sebelum menambahkan website.');
        }

        $limitCheck = $this->entitlements->checkLimit($company, 'max_websites', $company->websites()->count());
        if (! $limitCheck['allowed']) {
            return back()->with('error', $limitCheck['reason'] ?? 'Batas website paket Anda telah tercapai.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'base_url' => ['required', 'url', 'max:255'],
            'platform' => ['required', Rule::in(WebsitePlatform::values())],
        ]);

        $parsedHost = strtolower((string) parse_url($validated['base_url'], PHP_URL_HOST));
        if ($parsedHost === '' || filter_var($parsedHost, FILTER_VALIDATE_IP) !== false || $parsedHost === 'localhost') {
            return back()->withErrors(['base_url' => 'URL website harus menggunakan domain publik yang valid.'])->withInput();
        }

        $baseUrl = rtrim($validated['base_url'], '/');
        $domainConflict = $this->identityProtection->checkDomainConflict($parsedHost, $company);
        if ($domainConflict['status'] !== 'available') {
            return back()
                ->withErrors(['base_url' => (string) $domainConflict['message']])
                ->with('domain_conflict_domain', $parsedHost)
                ->withInput();
        }

        $website = Website::query()->create([
            'company_id' => $company->id,
            'name' => trim($validated['name']),
            'domain' => $parsedHost,
            'base_url' => $baseUrl,
            'platform' => WebsitePlatform::from((string) $validated['platform']),
            'seo_plugin' => $validated['platform'] === WebsitePlatform::WordPress->value ? 'yoast' : 'none',
            'status' => 'active',
            'verification_method' => WebsiteVerificationMethod::MetaTag,
            'verification_status' => WebsiteVerificationStatus::Unverified,
            'gsc_property_type' => 'url_prefix',
            'gsc_connection_status' => 'disconnected',
            'created_by' => $user->id,
        ]);

        $website->users()->syncWithoutDetaching([$user->id => ['access_role' => 'owner']]);
        $this->websiteAccess->switchWebsite($request, $website);
        $company->update(['onboarding_completed_at' => now()]);

        return redirect()->route('websites.show', $website)
            ->with('status', "Website '{$website->name}' berhasil ditambahkan! Lanjutkan verifikasi website & koneksi Google Search Console di bawah ini.");
    }
}
