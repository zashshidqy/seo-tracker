<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use App\Services\Security\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class MasterAdminSecurityController extends Controller
{
    public const SESSION_PENDING_SECRET = 'master_admin_mfa_pending_secret';

    public function __construct(
        private readonly TotpService $totp,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function initiateMfaSetup(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $user->isMasterAdmin(), 403);

        $secret = $this->totp->generateSecret();
        $request->session()->put(self::SESSION_PENDING_SECRET, $secret);

        return redirect()
            ->route('master-admin.account.index')
            ->with('status', 'Kunci TOTP baru telah dibuat. Pindai atau masukkan kunci pada aplikasi authenticator, lalu verifikasi kode 6 digit untuk mengaktifkan MFA.');
    }

    public function enableMfa(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $user->isMasterAdmin(), 403);

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'totp_code' => ['required', 'string', 'min:6', 'max:10'],
        ]);

        if (! Hash::check((string) $validated['current_password'], (string) $user->password)) {
            return back()->withErrors(['current_password' => 'Password saat ini tidak sesuai.']);
        }

        $pendingSecret = (string) $request->session()->get(self::SESSION_PENDING_SECRET, '');
        if ($pendingSecret === '') {
            return back()->with('error', 'Sesi setup MFA tidak ditemukan. Klik "Mulai Setup MFA" terlebih dahulu.');
        }

        if (! $this->totp->verifyCode($pendingSecret, (string) $validated['totp_code'])) {
            return back()->withErrors(['totp_code' => 'Kode TOTP 6 digit tidak valid atau sudah kadaluarsa.']);
        }

        $recovery = $this->totp->generateRecoveryCodes(8);

        $user->forceFill([
            'mfa_secret_encrypted' => Crypt::encryptString($pendingSecret),
            'mfa_enabled_at' => now(),
            'mfa_recovery_codes' => json_encode($recovery['hashed'], JSON_THROW_ON_ERROR),
        ])->save();

        $request->session()->forget(self::SESSION_PENDING_SECRET);

        $this->activityLogger->log(
            action: 'master_admin.mfa_enabled',
            actor: $user,
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        return redirect()
            ->route('master-admin.account.index')
            ->with('status', 'MFA (TOTP Authenticator) berhasil diaktifkan. Simpan 8 recovery codes di tempat aman — hanya ditampilkan sekali ini.')
            ->with('mfa_recovery_codes_once', $recovery['plain']);
    }

    public function disableMfa(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $user->isMasterAdmin(), 403);

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'verification_code' => ['required', 'string', 'max:20'],
        ]);

        if (! Hash::check((string) $validated['current_password'], (string) $user->password)) {
            return back()->withErrors(['current_password' => 'Password saat ini tidak sesuai.']);
        }

        if (! $user->hasMfaEnabled()) {
            return back()->with('status', 'MFA sudah dalam keadaan nonaktif.');
        }

        $secret = Crypt::decryptString((string) $user->mfa_secret_encrypted);
        $validTotp = $this->totp->verifyCode($secret, (string) $validated['verification_code']);

        if (! $validTotp) {
            $hashed = json_decode((string) ($user->mfa_recovery_codes ?: '[]'), true);
            $consumed = $this->totp->consumeRecoveryCode((string) $validated['verification_code'], is_array($hashed) ? $hashed : []);
            if (! $consumed['valid']) {
                return back()->withErrors(['verification_code' => 'Kode TOTP atau recovery code tidak valid.']);
            }
        }

        $user->forceFill([
            'mfa_secret_encrypted' => null,
            'mfa_enabled_at' => null,
            'mfa_recovery_codes' => null,
        ])->save();

        $this->activityLogger->log(
            action: 'master_admin.mfa_disabled',
            actor: $user,
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        return redirect()
            ->route('master-admin.account.index')
            ->with('status', 'MFA berhasil dinonaktifkan pada akun Master Admin Anda.');
    }

    public function revokeSession(Request $request, string $sessionId): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $user->isMasterAdmin(), 403);

        if ($sessionId === $request->session()->getId()) {
            return back()->with('error', 'Gunakan tombol Keluar untuk mengakhiri sesi yang sedang aktif.');
        }

        $deleted = DB::table('sessions')
            ->where('id', $sessionId)
            ->where('user_id', $user->id)
            ->delete();

        if ($deleted > 0) {
            $this->activityLogger->log(
                action: 'master_admin.session_revoked',
                actor: $user,
                metadata: ['revoked_session_prefix' => substr($sessionId, 0, 8)],
                ipAddress: $request->ip(),
                isPlatformEvent: true,
            );
        }

        return back()->with('status', $deleted > 0 ? 'Sesi perangkat tersebut telah dicabut.' : 'Sesi tidak ditemukan atau sudah berakhir.');
    }
}
