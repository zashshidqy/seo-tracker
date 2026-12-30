<?php

namespace App\Http\Controllers;

use App\Enums\CompanyRole;
use App\Enums\SubscriptionStatus;
use App\Models\Article;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\CompanyMembership;
use App\Models\SubscriptionPlan;
use App\Services\ActivityLogger;
use App\Services\Email\TransactionalEmailService;
use App\Services\Subscriptions\CompanyEntitlementService;
use App\Services\Subscriptions\PaymentGatewayInterface;
use App\Services\Tenancy\TenantContextService;
use Database\Seeders\SaasCatalogSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CompanyWorkspaceController extends Controller
{
    public function __construct(
        private readonly TenantContextService $tenantContext,
        private readonly CompanyEntitlementService $entitlements,
        private readonly TransactionalEmailService $mailer,
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function switchCompany(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
        ]);

        $company = Company::query()->findOrFail((int) $validated['company_id']);
        $this->tenantContext->switchCompany($request->user(), $company, $request);

        return redirect()->route('dashboard')
            ->with('status', "Workspace aktif dialihkan ke {$company->name}.");
    }

    public function team(Request $request): View
    {
        $company = $this->tenantContext->resolveActiveCompany($request->user(), $request);
        abort_if($company === null, 404);

        $memberships = $company->memberships()
            ->with('user:id,name,email,is_active,email_verified_at')
            ->orderBy('id')
            ->get();

        $pendingInvitations = $company->invitations()
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->get();

        $seatCheck = $this->entitlements->checkLimit(
            $company,
            'max_users',
            $memberships->where('is_active', true)->count() + $pendingInvitations->count()
        );

        return view('company.team', [
            'company' => $company,
            'memberships' => $memberships,
            'pendingInvitations' => $pendingInvitations,
            'roles' => CompanyRole::cases(),
            'seatCheck' => $seatCheck,
        ]);
    }

    public function inviteMember(Request $request): RedirectResponse
    {
        $company = $this->tenantContext->resolveActiveCompany($request->user(), $request);
        abort_if($company === null, 403);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in(CompanyRole::values())],
        ]);

        $normalizedEmail = strtolower(trim($validated['email']));

        $alreadyMember = $company->memberships()
            ->whereHas('user', static fn ($q) => $q->where('email', $normalizedEmail))
            ->exists();

        if ($alreadyMember) {
            return back()->with('error', 'Email tersebut sudah terdaftar sebagai anggota perusahaan ini.');
        }

        $activeCount = $company->memberships()->where('is_active', true)->count()
            + $company->invitations()->whereNull('accepted_at')->where('expires_at', '>', now())->count();
        $seatCheck = $this->entitlements->checkLimit($company, 'max_users', $activeCount);

        if (! $seatCheck['allowed']) {
            return back()->with('error', $seatCheck['reason'] ?? 'Batas anggota tim untuk paket perusahaan Anda telah tercapai.');
        }

        $plainToken = Str::random(48);
        $invitation = CompanyInvitation::query()->create([
            'company_id' => $company->id,
            'email' => $normalizedEmail,
            'role' => CompanyRole::from((string) $validated['role']),
            'token_hash' => hash('sha256', $plainToken),
            'invited_by' => $request->user()->id,
            'expires_at' => now()->addDays(7),
        ]);

        $inviteUrl = route('invitations.show', ['token' => $plainToken]);

        $delivery = $this->mailer->send(
            recipientEmail: $normalizedEmail,
            subject: "Undangan Bergabung ke {$company->name} di SEO TRACKER",
            templateKey: 'company_invitation',
            templateData: [
                'heading' => "Anda Diundang ke {$company->name}",
                'intro' => "{$request->user()->name} mengundang Anda bergabung ke workspace {$company->name} sebagai {$invitation->role->label()}.",
                'action_label' => 'Terima Undangan',
                'action_url' => $inviteUrl,
                'security_note' => 'Tautan undangan ini berlaku selama 7 hari dan hanya dapat digunakan untuk email '.$normalizedEmail.'.',
            ],
            user: $request->user(),
            companyId: $company->id,
        );

        $this->activityLogger->log(
            action: 'company.member_invited',
            actor: $request->user(),
            subject: $invitation,
            metadata: [
                'company_id' => $company->id,
                'invited_email' => $normalizedEmail,
                'role' => $invitation->role->value,
                'delivery_status' => $delivery->status,
            ],
            ipAddress: $request->ip(),
            companyId: $company->id,
        );

        return back()->with('status', "Undangan untuk {$normalizedEmail} telah dibuat (status email: {$delivery->status}).");
    }

    public function updateMemberRole(Request $request, CompanyMembership $membership): RedirectResponse
    {
        $company = $this->tenantContext->resolveActiveCompany($request->user(), $request);
        abort_if($company === null || (int) $membership->company_id !== (int) $company->id, 403);

        $validated = $request->validate([
            'role' => ['required', Rule::in(CompanyRole::values())],
        ]);

        $newRole = CompanyRole::from((string) $validated['role']);

        // Prevent leaving company with zero Company Admins
        if ($membership->role === CompanyRole::CompanyAdmin && $newRole !== CompanyRole::CompanyAdmin) {
            $otherAdmins = $company->memberships()
                ->where('role', CompanyRole::CompanyAdmin->value)
                ->where('is_active', true)
                ->where('id', '!=', $membership->id)
                ->count();
            if ($otherAdmins === 0) {
                return back()->with('error', 'Perusahaan harus memiliki minimal 1 Company Admin aktif.');
            }
        }

        $membership->update(['role' => $newRole]);

        return back()->with('status', 'Role anggota tim berhasil diperbarui.');
    }

    public function toggleMemberStatus(Request $request, CompanyMembership $membership): RedirectResponse
    {
        $company = $this->tenantContext->resolveActiveCompany($request->user(), $request);
        abort_if($company === null || (int) $membership->company_id !== (int) $company->id, 403);

        if ((int) $membership->user_id === (int) $request->user()->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan keanggotaan Anda sendiri.');
        }

        $membership->update(['is_active' => ! $membership->is_active]);

        return back()->with('status', 'Status anggota tim berhasil diperbarui.');
    }

    public function subscription(Request $request): View
    {
        app(SaasCatalogSeeder::class)->run();

        $company = $this->tenantContext->resolveActiveCompany($request->user(), $request);
        abort_if($company === null, 404);

        $subscription = $this->entitlements->resolveForCompany($company);
        $usage = $this->entitlements->usageSummary($company);
        $activeAddOns = $company->companyAddOns()->with('addOn')->where('status', 'active')->get();
        $availablePlans = SubscriptionPlan::query()
            ->where('is_internal_plan', false)
            ->where('is_trial_plan', false)
            ->where('status', 'active')
            ->orderBy('sort_order')
            ->get();

        $downgradeImpacts = [];
        foreach ($availablePlans as $plan) {
            $downgradeImpacts[$plan->id] = $this->entitlements->evaluateDowngradeImpacts($company, $plan);
        }

        return view('company.subscription', [
            'company' => $company,
            'subscription' => $subscription,
            'usage' => $usage,
            'activeAddOns' => $activeAddOns,
            'availablePlans' => $availablePlans,
            'downgradeImpacts' => $downgradeImpacts,
            'invoices' => $company->invoices()->latest('id')->limit(15)->get(),
            'paymentGateway' => $this->paymentGateway,
        ]);
    }

    public function requestPlanChange(Request $request): RedirectResponse
    {
        $company = $this->tenantContext->resolveActiveCompany($request->user(), $request);
        abort_if($company === null, 403);

        $validated = $request->validate([
            'action' => ['required', Rule::in(['upgrade', 'downgrade', 'cancel'])],
            'plan_id' => ['nullable', 'integer', 'exists:subscription_plans,id'],
            'billing_cycle' => ['nullable', Rule::in(['monthly', 'annual'])],
        ]);

        if ($validated['action'] === 'cancel') {
            $sub = $this->entitlements->resolveForCompany($company);
            if ($sub !== null && ! $sub->is_internal_exempt) {
                $sub->update([
                    'status' => SubscriptionStatus::Cancelled,
                    'cancelled_at' => now(),
                    'auto_renew' => false,
                ]);
            }

            $this->activityLogger->log(
                action: 'company.subscription_cancelled',
                actor: $request->user(),
                subject: $company,
                metadata: ['company_id' => $company->id],
                ipAddress: $request->ip(),
                companyId: $company->id,
                isPlatformEvent: true,
            );

            return back()->with('status', 'Permintaan pembatalan langganan tercatat. Seluruh data SEO perusahaan Anda tetap disimpan sesuai kebijakan retensi.');
        }

        $plan = SubscriptionPlan::query()
            ->where('id', (int) ($validated['plan_id'] ?? 0))
            ->where('is_internal_plan', false)
            ->where('status', 'active')
            ->first();

        if ($plan === null) {
            return back()->with('error', 'Paket tujuan tidak tersedia atau belum diaktifkan oleh Master Admin.');
        }

        $this->activityLogger->log(
            action: 'company.plan_change_requested',
            actor: $request->user(),
            subject: $company,
            metadata: [
                'company_id' => $company->id,
                'action' => $validated['action'],
                'target_plan_code' => $plan->code,
                'billing_cycle' => $validated['billing_cycle'] ?? 'monthly',
                'payment_gateway_configured' => $this->paymentGateway->isEnabled(),
            ],
            ipAddress: $request->ip(),
            companyId: $company->id,
            isPlatformEvent: true,
        );

        return back()->with('status', "Permintaan {$validated['action']} ke paket {$plan->name} telah dicatat untuk ditindaklanjuti Master Admin (payment gateway otomatis belum dikonfigurasi).");
    }

    public function settings(Request $request): View
    {
        $company = $this->tenantContext->resolveActiveCompany($request->user(), $request);
        abort_if($company === null, 404);

        return view('company.settings', [
            'company' => $company,
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $company = $this->tenantContext->resolveActiveCompany($request->user(), $request);
        abort_if($company === null, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'billing_email' => ['nullable', 'email', 'max:255'],
            'timezone' => ['required', 'timezone'],
            'notify_trial_expiry' => ['nullable', 'boolean'],
            'notify_audit_alerts' => ['nullable', 'boolean'],
        ]);

        $settings = is_array($company->settings) ? $company->settings : [];
        $settings['notify_trial_expiry'] = ! empty($validated['notify_trial_expiry']);
        $settings['notify_audit_alerts'] = ! empty($validated['notify_audit_alerts']);

        $company->update([
            'name' => trim($validated['name']),
            'billing_email' => $validated['billing_email'] ?: $company->billing_email,
            'timezone' => $validated['timezone'],
            'settings' => $settings,
        ]);

        $this->activityLogger->log(
            action: 'company.settings_updated',
            actor: $request->user(),
            subject: $company,
            metadata: ['company_id' => $company->id],
            ipAddress: $request->ip(),
            companyId: $company->id,
        );

        return back()->with('status', 'Pengaturan perusahaan berhasil disimpan.');
    }

    public function exportCompanyData(Request $request): JsonResponse
    {
        $company = $this->tenantContext->resolveActiveCompany($request->user(), $request);
        abort_if($company === null, 403);

        $payload = [
            'exported_at' => now()->toIso8601String(),
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'timezone' => $company->timezone,
            ],
            'websites' => $company->websites()->get(['id', 'name', 'domain', 'base_url', 'platform', 'verification_status', 'gsc_property_url'])->toArray(),
            'articles_count' => Article::query()->where('company_id', $company->id)->count(),
            'usage' => $this->entitlements->usageSummary($company),
        ];

        $this->activityLogger->log(
            action: 'company.data_exported',
            actor: $request->user(),
            subject: $company,
            metadata: ['company_id' => $company->id],
            ipAddress: $request->ip(),
            companyId: $company->id,
        );

        return response()->json($payload, 200, [
            'Content-Disposition' => 'attachment; filename="company-export-'.$company->slug.'.json"',
        ]);
    }
}
