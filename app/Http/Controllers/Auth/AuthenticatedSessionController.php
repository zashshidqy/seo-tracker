<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\ActivityLogger;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user();
        if ($user !== null) {
            if ($user->isMasterAdmin() && $user->hasMfaEnabled()) {
                $remember = $request->boolean('remember');
                Auth::guard('web')->logout();
                $request->session()->put(MasterAdminMfaChallengeController::SESSION_USER_ID, $user->id);
                $request->session()->put(MasterAdminMfaChallengeController::SESSION_REMEMBER, $remember);

                return redirect()->route('mfa.challenge.show');
            }

            $user->forceFill(['last_login_at' => now()])->save();

            if ($user->isMasterAdmin()) {
                app(ActivityLogger::class)->log(
                    action: 'master_admin.logged_in',
                    actor: $user,
                    ipAddress: $request->ip(),
                    isPlatformEvent: true,
                );

                return redirect()->intended(route('master-admin.dashboard'));
            }

            if (! $user->hasVerifiedEmail()) {
                return redirect()->route('verification.otp.show');
            }
        }

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user?->isMasterAdmin()) {
            app(TenantContextService::class)->exitSupportMode($user, $request, 'logout');
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Anda berhasil keluar dari sistem.');
    }
}
