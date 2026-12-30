<?php

namespace App\Models;

use App\Enums\ClaimStatus;
use App\Enums\ClaimType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'claim_type',
    'status',
    'requester_user_id',
    'requester_company_id',
    'target_company_id',
    'target_website_id',
    'claimed_company_name',
    'claimed_domain',
    'legal_entity_name',
    'legal_identifier_type',
    'legal_identifier_masked',
    'evidence_summary',
    'evidence_document_path',
    'requester_email_domain_matches',
    'website_technical_verified',
    'duplicate_detected',
    'review_notes',
    'additional_evidence_requested_note',
    'reviewed_by',
    'reviewed_at',
    'resolved_at',
])]
class CompanyVerificationClaim extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'claim_type' => ClaimType::class,
            'status' => ClaimStatus::class,
            'requester_email_domain_matches' => 'boolean',
            'website_technical_verified' => 'boolean',
            'duplicate_detected' => 'boolean',
            'reviewed_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_user_id');
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function requesterCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'requester_company_id');
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function targetCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'target_company_id');
    }

    /**
     * @return BelongsTo<Website, $this>
     */
    public function targetWebsite(): BelongsTo
    {
        return $this->belongsTo(Website::class, 'target_website_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return HasMany<CompanyClaimAuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(CompanyClaimAuditLog::class, 'claim_id');
    }
}
