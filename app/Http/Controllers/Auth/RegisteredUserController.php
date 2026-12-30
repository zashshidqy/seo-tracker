<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\EmailOtp;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Auth\EmailOtpService;
use App\Services\Email\TransactionalEmailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use RuntimeException;

class RegisteredUserController extends Controller
{
    public function __construct(
        private readonly EmailOtpService $otpService,
        private readonly TransactionalEmailService $mailer,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'accept_terms' => ['accepted'],
        ], [
            'accept_terms.accepted' => 'Anda harus menyetujui Ketentuan Layanan dan Kebijakan Privasi.',
        ]);

        $user = User::query()->create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => $validated['password'],
            'role' => UserRole::Management,
            'is_active' => true,
            'is_master_admin' => false,
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        $this->activityLogger->log(
            action: 'auth.registered',
            actor: $user,
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        try {
            $issued = $this->otpService->issue(
                email: $user->email,
                purpose: EmailOtp::PURPOSE_EMAIL_VERIFICATION,
                user: $user,
                ipAddress: $request->ip(),
                bypassCooldown: true,
            );

            $statusMessage = $issued['delivery']->status === 'sent'
                ? 'Akun berhasil dibuat. Kode OTP verifikasi 6 digit telah dikirim ke email Anda.'
                : 'Akun berhasil dibuat, namun pengiriman email OTP mengalami kendala provider. Anda dapat mencoba kirim ulang OTP setelah konfigurasi email siap.';
        } catch (RuntimeException $e) {
            $statusMessage = $e->getMessage();
        }

        return redirect()->route('verification.otp.show')->with('status', $statusMessage);
    }

    public function showVerification(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($user === null) {
            return redirect()->route('login');
        }

        if ($user->hasVerifiedEmail()) {
            return redirect()->route($user->active_company_id ? 'dashboard' : 'onboarding.index');
        }

        return view('auth.verify-email-otp', [
            'email' => $user->email,
            'cooldown' => $this->otpService->remainingCooldownSeconds($user->email, EmailOtp::PURPOSE_EMAIL_VERIFICATION),
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $validated = $request->validate([
            'otp' => ['required', 'string', 'size:6'],
        ], [
            'otp.required' => 'Kode OTP 6 digit wajib diisi.',
            'otp.size' => 'Kode OTP harus terdiri dari 6 digit.',
        ]);

        $result = $this->otpService->verify($user->email, EmailOtp::PURPOSE_EMAIL_VERIFICATION, (string) $validated['otp']);

        if (! $result['valid']) {
            return back()->withErrors(['otp' => $result['reason']]);
        }

        $user->forceFill(['email_verified_at' => now()])->save();

        $this->activityLogger->log(
            action: 'auth.email_verified',
            actor: $user,
            ipAddress: $request->ip(),
        );

        $this->mailer->send(
            recipientEmail: $user->email,
            subject: 'Selamat Datang di SEO TRACKER',
            templateKey: 'welcome',
            templateData: [
                'heading' => 'Email Terverifikasi — Selamat Datang di SEO TRACKER',
                'intro' => "Halo {$user->name}, alamat email Anda telah berhasil diverifikasi. Lanjutkan proses onboarding untuk membuat workspace perusahaan dan menambahkan website pertama Anda.",
                'action_label' => 'Lanjutkan Onboarding',
                'action_url' => route('onboarding.index'),
            ],
            user: $user,
        );

        return redirect()
            ->route($user->active_company_id ? 'dashboard' : 'onboarding.index')
            ->with('status', 'Email berhasil diverifikasi! Silakan lengkapi profil perusahaan Anda.');
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        if ($user->hasVerifiedEmail()) {
            return redirect()->route($user->active_company_id ? 'dashboard' : 'onboarding.index');
        }

        try {
            $issued = $this->otpService->issue(
                email: $user->email,
                purpose: EmailOtp::PURPOSE_EMAIL_VERIFICATION,
                user: $user,
                ipAddress: $request->ip(),
            );

            if ($issued['delivery']->status !== 'sent') {
                return back()->with('error', 'Pengiriman email OTP gagal pada provider email. Silakan coba lagi beberapa saat lagi.');
            }

            return back()->with('status', 'Kode OTP verifikasi baru telah dikirim ke email Anda. Kode lama kini tidak berlaku.');
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
