<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\EmailOtp;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Auth\EmailOtpService;
use App\Services\Email\TransactionalEmailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use RuntimeException;

class PasswordOtpResetController extends Controller
{
    private const SESSION_EMAIL_KEY = 'password_otp_reset_email';

    private const SESSION_VERIFIED_KEY = 'password_otp_reset_verified_at';

    public function __construct(
        private readonly EmailOtpService $otpService,
        private readonly TransactionalEmailService $mailer,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function showRequestForm(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Anti-enumeration: ALWAYS returns the same generic response whether the email exists or not.
     */
    public function sendOtp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $normalizedEmail = strtolower(trim($validated['email']));
        $request->session()->put(self::SESSION_EMAIL_KEY, $normalizedEmail);
        $request->session()->forget(self::SESSION_VERIFIED_KEY);

        $user = User::query()
            ->where('email', $normalizedEmail)
            ->where('is_active', true)
            ->first();

        if ($user !== null) {
            try {
                $this->otpService->issue(
                    email: $user->email,
                    purpose: EmailOtp::PURPOSE_PASSWORD_RESET,
                    user: $user,
                    ipAddress: $request->ip(),
                );
            } catch (RuntimeException) {
                // Keep generic response to prevent account enumeration via cooldown timing
            }
        }

        return redirect()
            ->route('password.otp.verify.show')
            ->with('status', 'Jika alamat email terdaftar dan aktif, kode OTP 6 digit telah dikirim. Silakan periksa kotak masuk atau folder spam Anda.');
    }

    public function showVerifyForm(Request $request): View|RedirectResponse
    {
        $email = (string) $request->session()->get(self::SESSION_EMAIL_KEY, '');
        if ($email === '') {
            return redirect()->route('password.request');
        }

        return view('auth.forgot-password-verify', [
            'email' => $email,
            'maskedEmail' => RegisteredUserController::maskEmail($email),
        ]);
    }

    public function verifyOtp(Request $request): RedirectResponse
    {
        $email = (string) $request->session()->get(self::SESSION_EMAIL_KEY, '');
        if ($email === '') {
            return redirect()->route('password.request')
                ->with('error', 'Sesi pemulihan password telah berakhir. Silakan masukkan email Anda kembali.');
        }

        $validated = $request->validate([
            'otp' => ['required', 'string', 'size:6'],
        ], [
            'otp.required' => 'Kode OTP 6 digit wajib diisi.',
            'otp.size' => 'Kode OTP harus terdiri dari 6 digit.',
        ]);

        $result = $this->otpService->verify($email, EmailOtp::PURPOSE_PASSWORD_RESET, (string) $validated['otp']);

        if (! $result['valid']) {
            return back()->withErrors(['otp' => $result['reason']]);
        }

        $request->session()->put(self::SESSION_VERIFIED_KEY, time());

        return redirect()
            ->route('password.otp.reset.show')
            ->with('status', 'Kode OTP terverifikasi. Silakan buat password baru Anda.');
    }

    public function showResetForm(Request $request): View|RedirectResponse
    {
        if (! $this->hasValidVerifiedGrant($request)) {
            return redirect()->route('password.request')
                ->with('error', 'Verifikasi OTP diperlukan sebelum membuat password baru.');
        }

        return view('auth.forgot-password-reset', [
            'email' => (string) $request->session()->get(self::SESSION_EMAIL_KEY),
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        if (! $this->hasValidVerifiedGrant($request)) {
            return redirect()->route('password.request')
                ->with('error', 'Sesi verifikasi OTP telah kadaluarsa. Silakan ulangi proses lupa password.');
        }

        $validated = $request->validate([
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $email = (string) $request->session()->get(self::SESSION_EMAIL_KEY);
        $user = User::query()->where('email', $email)->where('is_active', true)->first();

        $request->session()->forget([self::SESSION_EMAIL_KEY, self::SESSION_VERIFIED_KEY]);

        if ($user === null) {
            return redirect()->route('login')
                ->with('status', 'Password telah diperbarui. Silakan masuk dengan password baru Anda.');
        }

        $user->forceFill([
            'password' => $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();

        // Invalidate existing database sessions for this user to revoke compromised devices
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }

        $this->activityLogger->log(
            action: 'auth.password_reset_via_otp',
            actor: $user,
            metadata: ['method' => 'email_otp'],
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        // Send security notification email (NEVER includes password!)
        $this->mailer->send(
            recipientEmail: $user->email,
            subject: 'Notifikasi Keamanan: Password Akun SEO TRACKER Diperbarui',
            templateKey: 'password_changed',
            templateData: [
                'heading' => 'Password Anda Berhasil Diperbarui',
                'intro' => "Halo {$user->name}, password akun SEO TRACKER Anda baru saja diperbarui melalui verifikasi Email OTP pada ".now()->timezone((string) config('app.timezone', 'Asia/Jakarta'))->format('d M Y H:i').' WIB.',
                'security_note' => 'Jika Anda tidak merasa melakukan perubahan ini, segera hubungi Administrator atau lakukan pemulihan akun kembali.',
                'action_label' => 'Masuk ke SEO TRACKER',
                'action_url' => route('login'),
            ],
            user: $user,
        );

        return redirect()->route('login')
            ->with('status', 'Password Anda berhasil diperbarui. Silakan masuk menggunakan password baru.');
    }

    private function hasValidVerifiedGrant(Request $request): bool
    {
        $email = (string) $request->session()->get(self::SESSION_EMAIL_KEY, '');
        $verifiedAt = $request->session()->get(self::SESSION_VERIFIED_KEY);

        if ($email === '' || ! is_numeric($verifiedAt)) {
            return false;
        }

        return (time() - (int) $verifiedAt) <= 600;
    }
}
