<?php

namespace App\Http\Controllers;

use App\Enums\SubscriptionStatus;
use App\Models\ActivityLog;
use App\Models\AddOn;
use App\Models\AiSeoAnalysis;
use App\Models\Company;
use App\Models\EmailDeliveryLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Website;
use App\Services\ActivityLogger;
use App\Services\Email\EmailProviderConfigService;
use App\Services\Email\TransactionalEmailService;
use App\Services\Monitoring\SystemHealthService;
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

    public function plans(): View
    {
        app(SaasCatalogSeeder::class)->run();

        return view('master-admin.plans', [
            'plans' => SubscriptionPlan::query()->withCount('subscriptions')->orderBy('sort_order')->orderBy('id')->get(),
            'addOns' => AddOn::query()->withCount('companyAddOns')->orderBy('category')->orderBy('name')->get(),
            'subscriptionMode' => $this->subscriptionSettings->mode(),
            'defaultTrialDays' => $this->subscriptionSettings->defaultTrialDays(),
            'paymentGateway' => $this->paymentGateway,
        ]);
    }

    public function updatePlan(Request $request, SubscriptionPlan $plan): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'price_amount' => ['required', 'integer', 'min:0'],
            'annual_price_amount' => ['nullable', 'integer', 'min:0'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:365'],
            'max_websites' => ['nullable', 'integer', 'min:1'],
            'max_users' => ['nullable', 'integer', 'min:1'],
            'max_crawls_per_month' => ['nullable', 'integer', 'min:1'],
            'ai_credits_monthly' => ['nullable', 'integer', 'min:0'],
            'history_retention_days' => ['nullable', 'integer', 'min:7'],
            'status' => ['required', Rule::in(['draft', 'active', 'archived'])],
        ]);

        // Safety guard: never accidentally publish a paid commercial plan with IDR 0 price
        if ($validated['status'] === 'active'
            && ! $plan->is_internal_plan
            && ! $plan->is_trial_plan
            && (int) $validated['price_amount'] <= 0
        ) {
            return back()->with('error', "Paket komersial '{$plan->name}' tidak dapat diaktifkan dengan harga IDR 0. Isi harga bulanan terlebih dahulu.");
        }

        $plan->update([
            'name' => trim($validated['name']),
            'price_amount' => (int) $validated['price_amount'],
            'annual_price_amount' => (int) ($validated['annual_price_amount'] ?? 0),
            'trial_days' => (int) $validated['trial_days'],
            'max_websites' => ($validated['max_websites'] ?? null) !== null && $validated['max_websites'] !== '' ? (int) $validated['max_websites'] : null,
            'max_users' => ($validated['max_users'] ?? null) !== null && $validated['max_users'] !== '' ? (int) $validated['max_users'] : null,
            'max_crawls_per_month' => ($validated['max_crawls_per_month'] ?? null) !== null && $validated['max_crawls_per_month'] !== '' ? (int) $validated['max_crawls_per_month'] : null,
            'ai_credits_monthly' => ($validated['ai_credits_monthly'] ?? null) !== null && $validated['ai_credits_monthly'] !== '' ? (int) $validated['ai_credits_monthly'] : null,
            'history_retention_days' => ($validated['history_retention_days'] ?? null) !== null && $validated['history_retention_days'] !== '' ? (int) $validated['history_retention_days'] : $plan->history_retention_days,
            'status' => $validated['status'],
            'is_active' => $validated['status'] === 'active',
        ]);

        $this->activityLogger->log(
            action: 'master_admin.plan_updated',
            actor: $request->user(),
            subject: $plan,
            metadata: ['plan_code' => $plan->code, 'price_amount' => $plan->price_amount, 'status' => $plan->status],
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        return back()->with('status', "Konfigurasi paket {$plan->name} berhasil disimpan.");
    }

    public function updateAddOn(Request $request, AddOn $addOn): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'price_amount' => ['required', 'integer', 'min:0'],
            'entitlement_increment' => ['nullable', 'integer', 'min:1'],
            'status' => ['required', Rule::in(['draft', 'active', 'archived'])],
        ]);

        if ($validated['status'] === 'active' && (int) $validated['price_amount'] <= 0) {
            return back()->with('error', "Add-on '{$addOn->name}' tidak dapat diaktifkan dengan harga IDR 0.");
        }

        $addOn->update([
            'name' => trim($validated['name']),
            'price_amount' => (int) $validated['price_amount'],
            'entitlement_increment' => $validated['entitlement_increment'] !== null && $validated['entitlement_increment'] !== ''
                ? (int) $validated['entitlement_increment']
                : $addOn->entitlement_increment,
            'status' => $validated['status'],
            'is_active' => $validated['status'] === 'active',
        ]);

        $this->activityLogger->log(
            action: 'master_admin.addon_updated',
            actor: $request->user(),
            subject: $addOn,
            metadata: ['add_on_code' => $addOn->code, 'price_amount' => $addOn->price_amount, 'status' => $addOn->status],
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        return back()->with('status', "Add-on {$addOn->name} berhasil diperbarui.");
    }

    public function storeAddOn(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', 'max:40'],
            'price_amount' => ['required', 'integer', 'min:0'],
            'entitlement_key' => ['nullable', 'string', 'max:60'],
            'entitlement_increment' => ['nullable', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $code = Str::slug($validated['name'], '_');
        if (AddOn::query()->where('code', $code)->exists()) {
            $code .= '_'.strtolower(Str::random(4));
        }

        $addOn = AddOn::query()->create([
            'code' => $code,
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'price_amount' => (int) $validated['price_amount'],
            'currency' => 'IDR',
            'billing_cycle' => 'monthly',
            'entitlement_key' => $validated['entitlement_key'] ?: null,
            'entitlement_increment' => $validated['entitlement_increment'] ?: null,
            'description' => $validated['description'] ?? null,
            'status' => 'draft',
            'is_active' => false,
        ]);

        return back()->with('status', "Add-on baru '{$addOn->name}' dibuat dalam status Draft.");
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
            'features' => [
                'ai_assistant' => (bool) config('seo.features.ai_assistant', false),
                'ranking_monitor_beta' => (bool) config('seo.features.ranking_monitor_beta', true),
                'keyword_monitor' => (bool) config('seo.features.keyword_monitor', false),
                'article_performance' => (bool) config('seo.features.article_performance', false),
            ],
        ]);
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
        return view('master-admin.account', [
            'user' => $request->user(),
            'recentMasterLogs' => ActivityLog::query()
                ->where('user_id', $request->user()->id)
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
