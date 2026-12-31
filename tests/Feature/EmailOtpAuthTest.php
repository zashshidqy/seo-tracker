<?php

namespace Tests\Feature;

use App\Models\EmailDeliveryLog;
use App\Models\EmailOtp;
use App\Models\User;
use App\Services\Auth\EmailOtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EmailOtpAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_legal_pages_and_registration_form_are_accessible(): void
    {
        $this->get(route('legal.terms'))->assertOk()->assertSee('Ketentuan Layanan');
        $this->get(route('legal.privacy'))->assertOk()->assertSee('Kebijakan Privasi');
        $this->get(route('register'))->assertOk()->assertSee('Buat Akun');
        $this->get(route('password.request'))->assertOk()->assertSee('Pemulihan Password');
    }

    public function test_registration_creates_unverified_user_and_issues_hashed_otp_without_leaking_code(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Budi Santoso',
            'email' => 'budi@company-test.id',
            'phone_country_code' => '+62',
            'phone_number' => '081234567890',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'accept_terms' => '1',
        ]);

        $response->assertRedirect(route('verification.otp.show'));

        $user = User::query()->where('email', 'budi@company-test.id')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertFalse($user->isMasterAdmin());

        $otp = EmailOtp::query()->where('email', 'budi@company-test.id')->firstOrFail();
        $this->assertSame(EmailOtp::PURPOSE_EMAIL_VERIFICATION, $otp->purpose);
        // Stored as 64-char HMAC-SHA256 hash, NEVER plaintext 6-digit code
        $this->assertSame(64, strlen($otp->code_hash));
        $this->assertDoesNotMatchRegularExpression('/^\d{6}$/', $otp->code_hash);

        $log = EmailDeliveryLog::query()->where('recipient_email', 'budi@company-test.id')->firstOrFail();
        $this->assertSame('email_verification_otp', $log->template_key);
        $this->assertSame('sent_to_provider', $log->status);
    }

    public function test_email_otp_verification_is_single_use_purpose_bound_and_locks_after_five_failed_attempts(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'verify@company-test.id']);
        $otpService = app(EmailOtpService::class);

        $otpService->issue(
            email: $user->email,
            purpose: EmailOtp::PURPOSE_EMAIL_VERIFICATION,
            user: $user,
            bypassCooldown: true,
        );

        // Cooldown enforced immediately after issuing
        $this->assertGreaterThan(0, $otpService->remainingCooldownSeconds($user->email, EmailOtp::PURPOSE_EMAIL_VERIFICATION));

        // Replace stored hash with known deterministic 6-digit code hash for testing (never plaintext!)
        $plainCode = '482917';
        EmailOtp::query()
            ->where('email', $user->email)
            ->where('purpose', EmailOtp::PURPOSE_EMAIL_VERIFICATION)
            ->latest('id')
            ->firstOrFail()
            ->update(['code_hash' => $otpService->hashCode($user->email, EmailOtp::PURPOSE_EMAIL_VERIFICATION, $plainCode)]);

        // Purpose binding: email verification OTP MUST NOT work for password reset
        $wrongPurpose = $otpService->verify($user->email, EmailOtp::PURPOSE_PASSWORD_RESET, $plainCode);
        $this->assertFalse($wrongPurpose['valid']);

        // Successful verification via HTTP endpoint
        $this->actingAs($user)
            ->post(route('verification.otp.verify'), ['otp' => $plainCode])
            ->assertRedirect(route('onboarding.index'));

        $this->assertNotNull($user->fresh()->email_verified_at);

        // Single-use: reusing the same OTP fails
        $reuse = $otpService->verify($user->email, EmailOtp::PURPOSE_EMAIL_VERIFICATION, $plainCode);
        $this->assertFalse($reuse['valid']);

        // Max 5 attempts lockout
        $user2 = User::factory()->unverified()->create(['email' => 'bruteforce@company-test.id']);
        $otpService->issue($user2->email, EmailOtp::PURPOSE_EMAIL_VERIFICATION, $user2, bypassCooldown: true);
        $realCode2 = '739105';
        EmailOtp::query()
            ->where('email', $user2->email)
            ->where('purpose', EmailOtp::PURPOSE_EMAIL_VERIFICATION)
            ->latest('id')
            ->firstOrFail()
            ->update(['code_hash' => $otpService->hashCode($user2->email, EmailOtp::PURPOSE_EMAIL_VERIFICATION, $realCode2)]);

        for ($i = 0; $i < 5; $i++) {
            $res = $otpService->verify($user2->email, EmailOtp::PURPOSE_EMAIL_VERIFICATION, '000000');
            $this->assertFalse($res['valid']);
        }

        // Even the real code is rejected after 5 failed attempts
        $afterLock = $otpService->verify($user2->email, EmailOtp::PURPOSE_EMAIL_VERIFICATION, $realCode2);
        $this->assertFalse($afterLock['valid']);
    }

    public function test_forgot_password_otp_is_anti_enumeration_and_resets_password_with_security_notification(): void
    {
        $user = User::factory()->create([
            'email' => 'recover@company-test.id',
            'password' => 'OldPassword123!',
        ]);

        // Anti-enumeration: existing and non-existing email receive identical redirect + generic flash
        $nonExisting = $this->post(route('password.otp.send'), ['email' => 'nobody@nonexistent.test']);
        $nonExisting->assertRedirect(route('password.otp.verify.show'));
        $nonExistingStatus = session('status');

        $existing = $this->post(route('password.otp.send'), ['email' => 'recover@company-test.id']);
        $existing->assertRedirect(route('password.otp.verify.show'));
        $this->assertSame($nonExistingStatus, session('status'));

        // Issue OTP and set deterministic hash for steps 2 & 3
        $otpService = app(EmailOtpService::class);
        $otpService->issue(
            email: $user->email,
            purpose: EmailOtp::PURPOSE_PASSWORD_RESET,
            user: $user,
            bypassCooldown: true,
        );
        $resetCode = '619428';
        EmailOtp::query()
            ->where('email', $user->email)
            ->where('purpose', EmailOtp::PURPOSE_PASSWORD_RESET)
            ->latest('id')
            ->firstOrFail()
            ->update(['code_hash' => $otpService->hashCode($user->email, EmailOtp::PURPOSE_PASSWORD_RESET, $resetCode)]);

        $this->withSession(['password_otp_reset_email' => $user->email])
            ->post(route('password.otp.verify'), ['otp' => $resetCode])
            ->assertRedirect(route('password.otp.reset.show'));

        $this->withSession([
            'password_otp_reset_email' => $user->email,
            'password_otp_reset_verified_at' => time(),
        ])->post(route('password.otp.reset'), [
            'password' => 'NewUltraSafe999!',
            'password_confirmation' => 'NewUltraSafe999!',
        ])->assertRedirect(route('login'));

        $user->refresh();
        $this->assertTrue(Hash::check('NewUltraSafe999!', $user->password));
        $this->assertFalse(Hash::check('OldPassword123!', $user->password));

        // Security notification logged
        $alertLog = EmailDeliveryLog::query()
            ->where('recipient_email', $user->email)
            ->where('template_key', 'password_changed')
            ->latest('id')
            ->first();

        $this->assertNotNull($alertLog);
        $this->assertStringNotContainsString('NewUltraSafe999!', (string) $alertLog->subject);
    }
}
