<?php

namespace App\Models;

use App\Enums\CompanyRole;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name',
    'email',
    'phone_e164',
    'phone_country_code',
    'email_verified_at',
    'phone_verified_at',
    'last_login_at',
    'password',
    'role',
    'is_active',
    'is_master_admin',
    'platform_role',
    'mfa_secret_encrypted',
    'mfa_enabled_at',
    'mfa_recovery_codes',
    'marketing_consent',
    'marketing_consent_at',
    'marketing_consent_version',
    'marketing_consent_revoked_at',
    'active_company_id',
])]
#[Hidden(['password', 'remember_token', 'mfa_secret_encrypted', 'mfa_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const PLATFORM_ROLES = [
        'platform_admin' => 'Platform Administrator',
        'support_agent' => 'Support Agent',
        'billing_support' => 'Billing Support',
        'technical_support' => 'Technical Support',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'mfa_enabled_at' => 'datetime',
            'marketing_consent' => 'boolean',
            'marketing_consent_at' => 'datetime',
            'marketing_consent_revoked_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'is_master_admin' => 'boolean',
        ];
    }

    public function isMasterAdmin(): bool
    {
        return (bool) $this->is_master_admin;
    }

    public function platformRole(): string
    {
        if (! $this->isMasterAdmin()) {
            return 'none';
        }

        return in_array($this->platform_role, array_keys(self::PLATFORM_ROLES), true)
            ? (string) $this->platform_role
            : 'platform_admin';
    }

    public function hasMfaEnabled(): bool
    {
        return $this->mfa_enabled_at !== null && filled($this->mfa_secret_encrypted);
    }

    public function hasPlatformCapability(string $capability): bool
    {
        if (! $this->isMasterAdmin()) {
            return false;
        }

        $role = $this->platformRole();
        if ($role === 'platform_admin') {
            return true;
        }

        return match ($capability) {
            'tickets', 'manage_support' => in_array($role, ['support_agent', 'billing_support', 'technical_support'], true),
            'leads' => in_array($role, ['support_agent', 'billing_support'], true),
            'billing', 'manage_billing', 'manage_subscriptions', 'manage_pricing' => $role === 'billing_support',
            'integrations', 'manage_integrations', 'system', 'view_system_health', 'abuse', 'manage_security', 'manage_platform_settings' => $role === 'technical_support',
            'manage_companies' => in_array($role, ['billing_support', 'technical_support'], true),
            'manage_users' => $role === 'technical_support',
            default => false,
        };
    }

    public function isAdmin(): bool
    {
        return $this->isMasterAdmin() || $this->role === UserRole::Admin;
    }

    public function isSeoStaff(): bool
    {
        return $this->role === UserRole::SeoStaff;
    }

    public function isManagement(): bool
    {
        return $this->role === UserRole::Management;
    }

    public function isViewer(): bool
    {
        return $this->role === UserRole::Viewer;
    }

    public function isCompanyAdmin(?Company $company = null): bool
    {
        $companyId = $company?->id ?? $this->active_company_id;
        if ($companyId === null) {
            return false;
        }

        return $this->companyMemberships()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->where('role', CompanyRole::CompanyAdmin->value)
            ->exists();
    }

    public function companyRoleFor(?Company $company = null): ?CompanyRole
    {
        $companyId = $company?->id ?? $this->active_company_id;
        if ($companyId === null) {
            return null;
        }

        $membership = $this->companyMemberships()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->first();

        return $membership?->role;
    }

    public function belongsToCompany(Company|int $company): bool
    {
        $companyId = $company instanceof Company ? $company->id : $company;

        return $this->companyMemberships()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->exists();
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null;
    }

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    public function hasRole(UserRole|string ...$roles): bool
    {
        if ($this->role === null) {
            return false;
        }

        foreach ($roles as $role) {
            $expected = $role instanceof UserRole ? $role->value : $role;
            if ($this->role->value === $expected) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return HasMany<Article, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class, 'created_by');
    }

    /**
     * @return HasMany<Audit, $this>
     */
    public function audits(): HasMany
    {
        return $this->hasMany(Audit::class);
    }

    /**
     * @return HasMany<GscConnection, $this>
     */
    public function gscConnections(): HasMany
    {
        return $this->hasMany(GscConnection::class);
    }

    /**
     * @return HasMany<ActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function activeCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'active_company_id');
    }

    /**
     * @return HasMany<CompanyMembership, $this>
     */
    public function companyMemberships(): HasMany
    {
        return $this->hasMany(CompanyMembership::class);
    }

    /**
     * @return BelongsToMany<Company, $this>
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_memberships')
            ->withPivot(['role', 'is_active', 'invited_by', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<ApplicationSetting, $this>
     */
    public function updatedSettings(): HasMany
    {
        return $this->hasMany(ApplicationSetting::class, 'updated_by');
    }
}
