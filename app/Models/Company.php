<?php

namespace App\Models;

use App\Enums\CompanyVerificationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'name',
    'normalized_name',
    'legal_name',
    'legal_identifier_hash',
    'slug',
    'status',
    'verification_status',
    'verified_at',
    'verified_by',
    'is_initial_owner_verified_rep',
    'is_internal',
    'billing_email',
    'timezone',
    'settings',
    'onboarding_completed_at',
    'suspended_at',
    'suspension_reason',
    'created_by',
])]
class Company extends Model
{
    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'verification_status' => CompanyVerificationStatus::class,
            'verified_at' => 'datetime',
            'is_initial_owner_verified_rep' => 'boolean',
            'is_internal' => 'boolean',
            'settings' => 'array',
            'onboarding_completed_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    public function effectiveVerificationStatus(): CompanyVerificationStatus
    {
        if ($this->isSuspended()) {
            return CompanyVerificationStatus::Suspended;
        }

        return $this->verification_status ?? CompanyVerificationStatus::Unverified;
    }

    public function isLegallyVerified(): bool
    {
        return $this->effectiveVerificationStatus() === CompanyVerificationStatus::CompanyVerified;
    }

    /**
     * @return HasMany<CompanyVerificationClaim, $this>
     */
    public function verificationClaims(): HasMany
    {
        return $this->hasMany(CompanyVerificationClaim::class, 'requester_company_id');
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['active', 'trial'], true) && $this->suspended_at === null;
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended' || $this->suspended_at !== null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<CompanyMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyMembership::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_memberships')
            ->withPivot(['role', 'is_active', 'invited_by', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<CompanyInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(CompanyInvitation::class);
    }

    /**
     * @return HasMany<Website, $this>
     */
    public function websites(): HasMany
    {
        return $this->hasMany(Website::class);
    }

    /**
     * @return HasMany<Article, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    /**
     * @return HasMany<Audit, $this>
     */
    public function audits(): HasMany
    {
        return $this->hasMany(Audit::class);
    }

    /**
     * @return HasMany<SeoIssue, $this>
     */
    public function seoIssues(): HasMany
    {
        return $this->hasMany(SeoIssue::class);
    }

    /**
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * @return HasOne<Subscription, $this>
     */
    public function latestSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->latestOfMany('id');
    }

    /**
     * @return HasMany<CompanyAddOn, $this>
     */
    public function companyAddOns(): HasMany
    {
        return $this->hasMany(CompanyAddOn::class);
    }

    /**
     * @return HasMany<UsageRecord, $this>
     */
    public function usageRecords(): HasMany
    {
        return $this->hasMany(UsageRecord::class);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
