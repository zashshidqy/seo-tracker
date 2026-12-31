<?php

namespace App\Http\Controllers\Auth;

use App\Enums\CompanyVerificationStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\CustomerLead;
use App\Models\EmailDeliveryLog;
use App\Models\EmailOtp;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Auth\EmailOtpService;
use App\Services\Email\TransactionalEmailService;
use App\Services\Security\PhoneNumberNormalizer;
use App\Services\Security\TrialAbuseService;
use App\Services\Subscriptions\SubscriptionSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use RuntimeException;

class RegisteredUserController extends Controller
{
    public const MARKETING_CONSENT_VERSION = 'v1.0-2026-12';

    public function __construct(
        private readonly EmailOtpService $otpService,
        private readonly TransactionalEmailService $mailer,
        private readonly ActivityLogger $activityLogger,
        private readonly PhoneNumberNormalizer $phoneNormalizer,
        private readonly TrialAbuseService $trialAbuse,
        private readonly SubscriptionSettingsService $subscriptionSettings,
    ) {}

    public function create(Request $request): View
    {
        return view('auth.register', [
            'trialDays' => $this->subscriptionSettings->defaultTrialDays(),
            'trialMaxArticles' => $this->subscriptionSettings->trialMaxArticles(),
            'countryCodes' => PhoneNumberNormalizer::COUNTRY_CODES,
            'planInterest' => (string) $request->query('plan', 'free_trial'),
            'registrationSource' => (string) $request->query('utm_source', 'organic_web'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $requirePhone = $request->boolean('phone_field_present', false);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'company_name' => ['nullable', 'string', 'max:160'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone_country_code' => ['nullable', 'string', 'max:8'],
            'phone_number' => [$requirePhone ? 'required' : 'nullable', 'string', 'max:32'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'accept_terms' => ['accepted'],
            'marketing_consent' => ['nullable', 'boolean'],
            'plan_interest' => ['nullable', 'string', 'max:64'],
            'registration_source' => ['nullable', 'string', 'max:64'],
        ], [
            'accept_terms.accepted' => 'Anda harus menyetujui Ketentuan Layanan dan Kebijakan Privasi.',
            'phone_number.required' => 'Nomor telepon aktif wajib diisi.',
        ]);

        $phoneE164 = null;
        $phoneCountryCode = null;
        if (filled($validated['phone_number'] ?? null)) {
            $normalizedPhone = $this->phoneNormalizer->normalize(
                $validated['phone_country_code'] ?? '+62',
                (string) $validated['phone_number'],
            );
            if (! $normalizedPhone['ok']) {
                return back()->withInput()->withErrors(['phone_number' => $normalizedPhone['error']]);
            }
            $phoneE164 = $normalizedPhone['e164'];
            $phoneCountryCode = $normalizedPhone['country_code'];
        }

        $email = strtolower(trim($validated['email']));
        $companyName = filled($validated['company_name'] ?? null) ? trim((string) $validated['company_name']) : null;
        $marketingConsent = $request->boolean('marketing_consent', false);

        // Phase 4: Multi-signal IP & Trial Abuse Risk Evaluation (privacy-preserving HMAC, never permanent single-IP ban)
        $abuseCheck = $this->trialAbuse->evaluateSignup(
            ipAddress: $request->ip(),
            email: $email,
            phoneE164: $phoneE164,
            companyName: $companyName,
        );

        if (! $abuseCheck['allowed']) {
            return back()
                ->withInput($request->except(['password', 'password_confirmation']))
                ->with('error', (string) $abuseCheck['message']);
        }

        $user = User::query()->create([
            'name' => trim($validated['name']),
            'email' => $email,
            'phone_e164' => $phoneE164,
            'phone_country_code' => $phoneCountryCode,
            'password' => $validated['password'],
            'role' => UserRole::Management,
            'is_active' => true,
            'is_master_admin' => false,
            'marketing_consent' => $marketingConsent,
            'marketing_consent_at' => $marketingConsent ? now() : null,
            'marketing_consent_version' => $marketingConsent ? self::MARKETING_CONSENT_VERSION : null,
        ]);

        // Attach created user to abuse event & create Customer Lead for Master Admin CRM
        $abuseCheck['event']->update(['user_id' => $user->id]);

        CustomerLead::query()->create([
            'user_id' => $user->id,
            'name' => $user->name,
            'company_name' => $companyName,
            'email' => $user->email,
            'phone_e164' => $phoneE164,
            'registration_source' => mb_substr(trim((string) ($validated['registration_source'] ?? 'organic_web')), 0, 64) ?: 'organic_web',
            'plan_interest' => mb_substr(trim((string) ($validated['plan_interest'] ?? 'free_trial')), 0, 64) ?: 'free_trial',
            'trial_status' => 'pending',
            'marketing_consent' => $marketingConsent,
            'marketing_consent_at' => $marketingConsent ? now() : null,
            'marketing_consent_version' => $marketingConsent ? self::MARKETING_CONSENT_VERSION : null,
            'lead_status' => 'new',
        ]);

        if ($companyName !== null) {
            $request->session()->put('onboarding_prefill_company_name', $companyName);
        }

        Auth::login($user);
        $request->session()->regenerate();

        $this->activityLogger->log(
            action: 'auth.registered',
            actor: $user,
            metadata: [
                'marketing_consent' => $marketingConsent,
                'risk_score' => $abuseCheck['risk_score'],
                'abuse_decision' => $abuseCheck['decision'],
            ],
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

            $deliveryStatus = $issued['delivery']->status;
            if ($deliveryStatus === TransactionalEmailService::STATUS_SENT_TO_PROVIDER) {
                return redirect()->route('verification.otp.show')
                    ->with('status', 'Akun berhasil dibuat. Kode OTP 6 digit telah diterima mail provider untuk dikirim ke email Anda. Periksa kotak masuk atau folder spam.');
            }

            if ($deliveryStatus === TransactionalEmailService::STATUS_LOG_ONLY) {
                return redirect()->route('verification.otp.show')
                    ->with('error', 'Akun berhasil dibuat, namun Email Provider server masih pada mode LOG (belum dikonfigurasi ke SMTP/Resend/Brevo) sehingga email tidak terkirim ke Gmail. Hubungi Master Admin untuk mengaktifkan Email Configuration.');
            }

            return redirect()->route('verification.otp.show')
                ->with('error', 'Akun berhasil dibuat, namun pengiriman email OTP gagal pada provider: '.($issued['delivery']->error_message ?: 'Periksa konfigurasi email server.'));
        } catch (RuntimeException $e) {
            return redirect()->route('verification.otp.show')->with('error', $e->getMessage());
        }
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

        $latestDelivery = EmailDeliveryLog::query()
            ->where('recipient_email', $user->email)
            ->where('template_key', 'email_verification_otp')
            ->latest('id')
            ->first();

        return view('auth.verify-email-otp', [
            'email' => $user->email,
            'maskedEmail' => self::maskEmail($user->email),
            'cooldown' => $this->otpService->remainingCooldownSeconds($user->email, EmailOtp::PURPOSE_EMAIL_VERIFICATION),
            'latestDelivery' => $latestDelivery,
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

        if ($user->active_company_id !== null) {
            $user->activeCompany()
                ->where('verification_status', CompanyVerificationStatus::Unverified->value)
                ->update(['verification_status' => CompanyVerificationStatus::EmailVerified->value]);
        }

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

            if ($issued['delivery']->status === TransactionalEmailService::STATUS_LOG_ONLY) {
                return back()->with('error', 'Email Provider masih pada mode LOG sehingga OTP belum dapat dikirim ke Gmail. Minta Master Admin mengonfigurasi SMTP/Resend/Brevo.');
            }

            if ($issued['delivery']->status !== TransactionalEmailService::STATUS_SENT_TO_PROVIDER) {
                return back()->with('error', 'Pengiriman email OTP gagal pada provider email: '.($issued['delivery']->error_message ?: 'Silakan coba lagi beberapa saat lagi.'));
            }

            return back()->with('status', 'Kode OTP verifikasi baru telah diterima provider untuk dikirim ke email Anda. Kode lama kini tidak berlaku.');
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public static function maskEmail(string $email): string
    {
        if (! str_contains($email, '@')) {
            return $email;
        }

        [$local, $domain] = explode('@', $email, 2);
        $len = strlen($local);
        if ($len <= 2) {
            return substr($local, 0, 1).'***@'.$domain;
        }

        return substr($local, 0, 2).str_repeat('*', min(5, max(2, $len - 3))).substr($local, -1).'@'.$domain;
    }
}
