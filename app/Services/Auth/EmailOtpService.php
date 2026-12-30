<?php

namespace App\Services\Auth;

use App\Models\EmailDeliveryLog;
use App\Models\EmailOtp;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Email\TransactionalEmailService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class EmailOtpService
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public function __construct(
        private readonly TransactionalEmailService $mailer,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Issue a single-use 6-digit HMAC-hashed OTP bound strictly to email & purpose.
     * NEVER stores or logs plaintext OTP.
     *
     * @return array{otp: EmailOtp, delivery: EmailDeliveryLog}
     */
    public function issue(
        string $email,
        string $purpose,
        ?User $user = null,
        ?string $ipAddress = null,
        bool $bypassCooldown = false,
    ): array {
        $normalizedEmail = $this->normalizeEmail($email);
        $cooldownKey = $this->cooldownCacheKey($normalizedEmail, $purpose);

        if (! $bypassCooldown) {
            $retryAfter = Cache::get($cooldownKey);
            if (is_numeric($retryAfter) && (int) $retryAfter > time()) {
                $wait = max(1, (int) $retryAfter - time());
                throw new RuntimeException("Mohon tunggu {$wait} detik sebelum meminta kode OTP baru.");
            }
        }

        $plainCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $codeHash = $this->hashCode($normalizedEmail, $purpose, $plainCode);

        $otp = DB::transaction(function () use ($normalizedEmail, $purpose, $user, $codeHash, $ipAddress): EmailOtp {
            // Invalidate all previous unconsumed OTPs for this email & purpose
            EmailOtp::query()
                ->where('email', $normalizedEmail)
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->whereNull('invalidated_at')
                ->update(['invalidated_at' => now()]);

            return EmailOtp::query()->create([
                'user_id' => $user?->id,
                'email' => $normalizedEmail,
                'purpose' => $purpose,
                'code_hash' => $codeHash,
                'attempts' => 0,
                'max_attempts' => self::MAX_ATTEMPTS,
                'expires_at' => now()->addMinutes(self::TTL_MINUTES),
                'ip_hash' => filled($ipAddress) ? $this->activityLogger->hashIp((string) $ipAddress) : null,
            ]);
        });

        Cache::put($cooldownKey, time() + self::RESEND_COOLDOWN_SECONDS, self::RESEND_COOLDOWN_SECONDS);

        $isVerification = $purpose === EmailOtp::PURPOSE_EMAIL_VERIFICATION;
        $subject = $isVerification
            ? 'Kode Verifikasi Email SEO TRACKER'
            : 'Kode OTP Reset Password SEO TRACKER';

        $delivery = $this->mailer->send(
            recipientEmail: $normalizedEmail,
            subject: $subject,
            templateKey: $isVerification ? 'email_verification_otp' : 'password_reset_otp',
            templateData: [
                'heading' => $isVerification ? 'Verifikasi Alamat Email Anda' : 'Permintaan Reset Password',
                'intro' => $isVerification
                    ? 'Gunakan kode OTP 6 digit berikut untuk memverifikasi alamat email akun SEO TRACKER Anda.'
                    : 'Kami menerima permintaan pemulihan password untuk akun Anda. Masukkan kode OTP 6 digit berikut untuk melanjutkan.',
                'otp_code' => $plainCode,
                'expires_minutes' => self::TTL_MINUTES,
                'security_note' => 'Jangan pernah membagikan kode OTP ini kepada siapa pun. Kode hanya berlaku satu kali dan kedaluwarsa dalam '.self::TTL_MINUTES.' menit.',
            ],
            user: $user,
        );

        $this->activityLogger->log(
            action: $isVerification ? 'auth.email_verification_otp_sent' : 'auth.password_reset_otp_sent',
            actor: $user,
            metadata: [
                'purpose' => $purpose,
                'delivery_status' => $delivery->status,
            ],
            ipAddress: $ipAddress,
        );

        return ['otp' => $otp, 'delivery' => $delivery];
    }

    /**
     * Verify a 6-digit OTP strictly bound to email and purpose.
     *
     * @return array{valid: bool, reason: ?string, otp: ?EmailOtp}
     */
    public function verify(string $email, string $purpose, string $code): array
    {
        $normalizedEmail = $this->normalizeEmail($email);
        $cleanCode = preg_replace('/\D/', '', $code) ?? '';

        if (strlen($cleanCode) !== 6) {
            return ['valid' => false, 'reason' => 'Kode OTP harus terdiri dari 6 digit angka.', 'otp' => null];
        }

        $otp = EmailOtp::query()
            ->where('email', $normalizedEmail)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->whereNull('invalidated_at')
            ->latest('id')
            ->first();

        if ($otp === null) {
            return ['valid' => false, 'reason' => 'Kode OTP tidak ditemukan atau sudah tidak berlaku. Silakan minta kode baru.', 'otp' => null];
        }

        if ($otp->expires_at->isPast()) {
            $otp->update(['invalidated_at' => now()]);

            return ['valid' => false, 'reason' => 'Kode OTP telah kedaluwarsa (melebihi 10 menit). Silakan minta kode baru.', 'otp' => null];
        }

        if ($otp->attempts >= $otp->max_attempts) {
            $otp->update(['invalidated_at' => now()]);

            return ['valid' => false, 'reason' => 'Batas maksimal 5 percobaan OTP tercapai. Silakan kirim ulang kode baru.', 'otp' => null];
        }

        $expectedHash = $this->hashCode($normalizedEmail, $purpose, $cleanCode);

        if (! hash_equals($otp->code_hash, $expectedHash)) {
            $newAttempts = $otp->attempts + 1;
            $updates = ['attempts' => $newAttempts];
            if ($newAttempts >= $otp->max_attempts) {
                $updates['invalidated_at'] = now();
            }
            $otp->update($updates);

            $remaining = max(0, $otp->max_attempts - $newAttempts);

            return [
                'valid' => false,
                'reason' => $remaining > 0
                    ? "Kode OTP tidak sesuai. Sisa percobaan: {$remaining} kali."
                    : 'Kode OTP tidak sesuai dan batas percobaan habis. Silakan kirim ulang kode baru.',
                'otp' => null,
            ];
        }

        $otp->update(['consumed_at' => now()]);

        return ['valid' => true, 'reason' => null, 'otp' => $otp];
    }

    public function hashCode(string $normalizedEmail, string $purpose, string $plainCode): string
    {
        return hash_hmac('sha256', "{$purpose}:{$normalizedEmail}:{$plainCode}", (string) config('app.key'));
    }

    public function remainingCooldownSeconds(string $email, string $purpose): int
    {
        $retryAfter = Cache::get($this->cooldownCacheKey($this->normalizeEmail($email), $purpose));
        if (! is_numeric($retryAfter)) {
            return 0;
        }

        return max(0, (int) $retryAfter - time());
    }

    private function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    private function cooldownCacheKey(string $normalizedEmail, string $purpose): string
    {
        return 'otp:cooldown:'.$purpose.':'.sha1($normalizedEmail);
    }
}
