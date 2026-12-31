<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Security\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

class MasterAdminMfaChallengeController extends Controller
{
    public const SESSION_USER_ID = 'mfa_challenge_user_id';

    public const SESSION_REMEMBER = 'mfa_challenge_remember';

    public function __construct(
        private readonly TotpService $totp,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        $userId = (int) $request->session()->get(self::SESSION_USER_ID, 0);
        if ($userId <= 0) {
            return redirect()->route('login');
        }

        return view('auth.mfa-challenge');
    }

    public function verify(Request $request): RedirectResponse
    {
        $userId = (int) $request->session()->get(self::SESSION_USER_ID, 0);
        if ($userId <= 0) {
            return redirect()->route('login')->with('error', 'Sesi verifikasi MFA telah berakhir. Silakan login kembali.');
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ]);

        $user = User::query()->find($userId);
        if ($user === null || ! $user->isActive() || ! $user->isMasterAdmin() || ! $user->hasMfaEnabled()) {
            $request->session()->forget([self::SESSION_USER_ID, self::SESSION_REMEMBER]);

            return redirect()->route('login');
        }

        $code = trim((string) $validated['code']);
        $secret = Crypt::decryptString((string) $user->mfa_secret_encrypted);
        $method = null;

        if ($this->totp->verifyCode($secret, $code)) {
            $method = 'totp';
        } else {
            $hashedCodes = json_decode((string) ($user->mfa_recovery_codes ?: '[]'), true);
            $consumed = $this->totp->consumeRecoveryCode($code, is_array($hashedCodes) ? $hashedCodes : []);
            if ($consumed['valid']) {
                $user->forceFill([
                    'mfa_recovery_codes' => json_encode($consumed['remaining'], JSON_THROW_ON_ERROR),
                ])->save();
                $method = 'recovery_code';
            }
        }

        if ($method === null) {
            return back()->withErrors(['code' => 'Kode autentikator 6 digit atau recovery code tidak valid.']);
        }

        $remember = (bool) $request->session()->get(self::SESSION_REMEMBER, false);
        $request->session()->forget([self::SESSION_USER_ID, self::SESSION_REMEMBER]);

        Auth::login($user, $remember);
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();

        $this->activityLogger->log(
            action: 'master_admin.mfa_verified',
            actor: $user,
            metadata: ['method' => $method],
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        return redirect()->intended(route('master-admin.dashboard'));
    }
}
