<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'company_id',
    'name',
    'company_name',
    'email',
    'phone_e164',
    'registration_source',
    'plan_interest',
    'trial_status',
    'marketing_consent',
    'marketing_consent_at',
    'marketing_consent_version',
    'lead_status',
    'follow_up_notes',
    'assigned_to',
    'last_contacted_at',
])]
class CustomerLead extends Model
{
    protected function casts(): array
    {
        return [
            'marketing_consent' => 'boolean',
            'marketing_consent_at' => 'datetime',
            'last_contacted_at' => 'datetime',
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

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
