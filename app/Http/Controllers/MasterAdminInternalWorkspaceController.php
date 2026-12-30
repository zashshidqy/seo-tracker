<?php

namespace App\Http\Controllers;

use App\Models\AccountRecoveryRequest;
use App\Models\ActivityLog;
use App\Models\SupportSession;
use App\Models\User;
use App\Services\Email\TransactionalEmailService;
use App\Services\Subscriptions\CompanyEntitlementService;
use App\Services\Tenancy\InternalWorkspaceService;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class MasterAdminInternalWorkspaceController extends Controller
{
    public function __construct(
        private readonly InternalWorkspaceService $internalService,
        private readonly TenantContextService $tenantContext,
        private readonly CompanyEntitlementService $entitlements,
    ) {}

    public function index(): View
    {
        $company = $this->internalService->findPrimaryInternalWorkspace();

        if ($company === null) {
            return view('master-admin.internal-workspace', [
                'company' => null,
                'subscription' => null,
                'usage' => null,
                'owner' => null,
                'memberships' => collect(),
                'websites' => collect(),
                'recoveryRequests' => collect(),
                'supportSessions' => collect(),
                'recentActivities' => collect(),
                'lastUsedAt' => null,
            ]);
        }

        $company->load([
            'creator:id,name,email',
            'memberships.user:id,name,email,role,is_active,email_verified_at,last_login_at',
            'websites',
        ]);

        $subscription = $this->entitlements->resolveForCompany($company);
        $usage = $this->entitlements->usageSummary($company);
        $ownerMembership = $company->memberships
            ->first(static fn ($m): bool => (bool) $m->is_initial_workspace_owner)
            ?? $company->memberships->first();

        $recoveryRequests = AccountRecoveryRequest::query()
            ->with(['targetUser:id,name,email', 'initiator:id,name', 'reviewer:id,name'])
            ->where('company_id', $company->id)
            ->latest('id')
            ->limit(25)
            ->get();

        $supportSessions = SupportSession::query()
            ->with('masterAdmin:id,name,email')
            ->where('company_id', $company->id)
            ->latest('id')
            ->limit(15)
            ->get();

        $recentActivities = ActivityLog::query()
            ->with('user:id,name,email')
            ->where('company_id', $company->id)
            ->latest('id')
            ->limit(15)
            ->get();

        $lastUsedAt = $recentActivities->first()?->created_at
            ?? $company->memberships->pluck('user.last_login_at')->filter()->sortDesc()->first()
            ?? $company->updated_at;

        return view('master-admin.internal-workspace', [
            'company' => $company,
            'subscription' => $subscription,
            'usage' => $usage,
            'owner' => $ownerMembership?->user ?? $company->creator,
            'memberships' => $company->memberships,
            'websites' => $company->websites,
            'recoveryRequests' => $recoveryRequests,
            'supportSessions' => $supportSessions,
            'recentActivities' => $recentActivities,
            'lastUsedAt' => $lastUsedAt,
        ]);
    }

    public function provision(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
        ]);

        $company = $this->internalService->provisionInternalWorkspace(
            masterAdmin: $request->user(),
            name: (string) $validated['name'],
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('master-admin.internal-workspace.index')
            ->with('status', "Internal Workspace '{$company->name}' siap digunakan (idempoten, tanpa duplikasi).");
    }

    public function openWorkspace(Request $request): RedirectResponse
    {
        $company = $this->internalService->findPrimaryInternalWorkspace();
        abort_if($company === null, 404, 'Internal Workspace belum tersedia.');

        $validated = $request->validate([
            'access_mode' => ['required', Rule::in([SupportSession::MODE_READ_ONLY, SupportSession::MODE_READ_WRITE])],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:60'],
            'reason' => ['required', 'string', 'min:5', 'max:400'],
            'confirm_password' => ['nullable', 'string'],
        ], [
            'reason.required' => 'Alasan pembukaan Secure Support Session wajib diisi untuk audit trail.',
            'reason.min' => 'Alasan akses minimal 5 karakter.',
        ]);

        // Step-up authentication required when requesting Write access inside Support Session
        if ($validated['access_mode'] === SupportSession::MODE_READ_WRITE) {
            if (! filled($validated['confirm_password'] ?? null) || ! Hash::check((string) $validated['confirm_password'], (string) $request->user()->password)) {
                return back()->with('error', 'Mode Write pada Secure Support Session memerlukan konfirmasi password akun Master Admin Anda yang valid.');
            }
        }

        $sessionRecord = $this->tenantContext->enterSupportMode(
            masterAdmin: $request->user(),
            company: $company,
            reason: (string) $validated['reason'],
            request: $request,
            accessMode: (string) $validated['access_mode'],
            durationMinutes: (int) $validated['duration_minutes'],
        );

        $modeLabel = $sessionRecord->isReadOnly() ? 'READ-ONLY' : 'READ-WRITE';

        return redirect()
            ->route('dashboard')
            ->with('status', "Secure Support Session ({$modeLabel}) aktif untuk {$company->name} selama {$validated['duration_minutes']} menit. Seluruh aktivitas tercatat di audit log.");
    }

    public function sendPasswordReset(Request $request, User $user): RedirectResponse
    {
        $company = $this->internalService->findPrimaryInternalWorkspace();
        abort_if($company === null, 404);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:400'],
        ]);

        try {
            $result = $this->internalService->sendPasswordResetOtp(
                company: $company,
                targetUser: $user,
                masterAdmin: $request->user(),
                reason: (string) $validated['reason'],
                ipAddress: $request->ip(),
            );
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($result['delivery']->status === TransactionalEmailService::STATUS_SENT_TO_PROVIDER) {
            return back()->with('status', "OTP pemulihan password resmi diterima provider untuk dikirim ke {$user->email}. Pengguna harus memasukkan OTP di halaman Lupa Password untuk membuat password baru.");
        }

        return back()->with('error', "Permintaan reset tercatat, namun pengiriman email ke {$user->email} belum terkirim (".($result['delivery']->error_message ?: 'mode log/email tidak terjangkau').'). Jika alamat email tidak dapat diakses, gunakan alur Account Recovery Review di bawah.');
    }

    public function resendVerification(Request $request, User $user): RedirectResponse
    {
        $company = $this->internalService->findPrimaryInternalWorkspace();
        abort_if($company === null, 404);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:400'],
        ]);

        try {
            $result = $this->internalService->resendEmailVerification(
                company: $company,
                targetUser: $user,
                masterAdmin: $request->user(),
                reason: trim((string) ($validated['reason'] ?? 'Permintaan kirim ulang verifikasi email dari Internal Workspace')),
                ipAddress: $request->ip(),
            );
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($result['delivery']->status === TransactionalEmailService::STATUS_SENT_TO_PROVIDER) {
            return back()->with('status', "OTP verifikasi email diterima provider untuk dikirim ke {$user->email}.");
        }

        return back()->with('error', 'OTP verifikasi gagal dikirim: '.($result['delivery']->error_message ?: 'Periksa konfigurasi Email Provider.'));
    }

    public function initiateRecovery(Request $request, User $user): RedirectResponse
    {
        $company = $this->internalService->findPrimaryInternalWorkspace();
        abort_if($company === null, 404);

        $validated = $request->validate([
            'recovery_type' => ['required', Rule::in([
                AccountRecoveryRequest::TYPE_INACCESSIBLE_EMAIL,
                AccountRecoveryRequest::TYPE_EMERGENCY_UNLOCK,
                AccountRecoveryRequest::TYPE_ACCOUNT_REACTIVATION,
            ])],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'verification_evidence' => ['required', 'string', 'min:10', 'max:1000'],
            'proposed_email' => ['nullable', 'email', 'max:255'],
        ]);

        try {
            $recovery = $this->internalService->initiateRecoveryReview(
                company: $company,
                targetUser: $user,
                masterAdmin: $request->user(),
                recoveryType: (string) $validated['recovery_type'],
                reason: (string) $validated['reason'],
                verificationEvidence: (string) $validated['verification_evidence'],
                proposedEmail: $validated['proposed_email'] ?? null,
                ipAddress: $request->ip(),
            );
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "Account Recovery Review #{$recovery->id} dibuat dengan status Pending Review. Lakukan verifikasi step-up untuk menyetujui atau menolak.");
    }

    public function resolveRecovery(Request $request, AccountRecoveryRequest $recovery): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'decision_notes' => ['required', 'string', 'min:5', 'max:1000'],
            'confirm_password' => ['required', 'string'],
        ], [
            'confirm_password.required' => 'Konfirmasi password Master Admin wajib diisi untuk menyelesaikan Account Recovery Review.',
        ]);

        if (! Hash::check((string) $validated['confirm_password'], (string) $request->user()->password)) {
            return back()->with('error', 'Konfirmasi password Master Admin tidak valid. Tindakan pemulihan dibatalkan.');
        }

        try {
            $resolved = $this->internalService->resolveRecoveryReview(
                recovery: $recovery,
                masterAdmin: $request->user(),
                decision: (string) $validated['decision'],
                notes: (string) $validated['decision_notes'],
                ipAddress: $request->ip(),
            );
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $msg = $resolved->status === AccountRecoveryRequest::STATUS_COMPLETED
            ? "Account Recovery #{$resolved->id} berhasil diselesaikan dan dicatat pada Security Audit Log."
            : "Account Recovery #{$resolved->id} ditolak dan dicatat pada Security Audit Log.";

        return back()->with('status', $msg);
    }
}
