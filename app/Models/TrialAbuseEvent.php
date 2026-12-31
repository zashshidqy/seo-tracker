<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'company_id',
    'ip_hmac',
    'ip_prefix',
    'email_domain',
    'phone_hash',
    'website_domain',
    'risk_score',
    'decision',
    'signals',
    'review_status',
    'reviewed_by',
    'reviewed_at',
    'review_notes',
    'retention_expires_at',
])]
class TrialAbuseEvent extends Model
{
    public const DECISION_NORMAL = 'normal';

    public const DECISION_REVIEW_REQUIRED = 'review_required';

    public const DECISION_TEMPORARY_RESTRICTED = 'temporary_restricted';

    public const DECISION_CONFIRMED_ABUSE = 'confirmed_abuse';

    protected function casts(): array
    {
        return [
            'risk_score' => 'integer',
            'signals' => 'array',
            'reviewed_at' => 'datetime',
            'retention_expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
