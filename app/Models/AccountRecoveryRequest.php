<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id',
    'target_user_id',
    'initiated_by',
    'recovery_type',
    'status',
    'reason',
    'verification_evidence',
    'proposed_email',
    'reviewed_by',
    'reviewed_at',
    'completed_at',
    'decision_notes',
    'ip_address',
])]
class AccountRecoveryRequest extends Model
{
    public const TYPE_PASSWORD_RESET_OTP = 'password_reset_otp';

    public const TYPE_EMAIL_VERIFICATION_RESEND = 'email_verification_resend';

    public const TYPE_INACCESSIBLE_EMAIL = 'inaccessible_email_recovery';

    public const TYPE_EMERGENCY_UNLOCK = 'emergency_admin_unlock';

    public const TYPE_ACCOUNT_REACTIVATION = 'account_reactivation';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_REJECTED = 'rejected';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function typeLabel(): string
    {
        return match ($this->recovery_type) {
            self::TYPE_PASSWORD_RESET_OTP => 'Kirim Reset Password OTP',
            self::TYPE_EMAIL_VERIFICATION_RESEND => 'Kirim Ulang Verifikasi Email',
            self::TYPE_INACCESSIBLE_EMAIL => 'Pemulihan Email Tidak Dapat Diakses',
            self::TYPE_EMERGENCY_UNLOCK => 'Buka Kunci / Pemulihan Darurat Admin',
            self::TYPE_ACCOUNT_REACTIVATION => 'Reaktivasi Akun Internal',
            default => ucfirst(str_replace('_', ' ', (string) $this->recovery_type)),
        };
    }

    public function statusBadgeVariant(): string
    {
        return match ($this->status) {
            self::STATUS_COMPLETED, self::STATUS_APPROVED => 'pass',
            self::STATUS_PENDING_REVIEW => 'warning',
            self::STATUS_REJECTED => 'fail',
            default => 'neutral',
        };
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
