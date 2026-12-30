<?php

namespace App\Models;

use App\Enums\GscConnectionStatus;
use App\Enums\WebsitePlatform;
use App\Enums\WebsiteVerificationMethod;
use App\Enums\WebsiteVerificationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'company_id',
    'ownership_type',
    'discovery_classification',
    'discovery_confidence',
    'discovery_source',
    'discovery_overlap_count',
    'discovery_reason',
    'discovery_status',
    'is_excluded',
    'discovered_keywords',
    'name',
    'domain',
    'base_url',
    'platform',
    'seo_plugin',
    'description',
    'status',
    'verification_method',
    'verification_token',
    'google_verification_token',
    'google_verification_filename',
    'verification_status',
    'verified_at',
    'verification_detected_at',
    'gsc_property_url',
    'gsc_connection_id',
    'gsc_property_type',
    'gsc_permission_level',
    'gsc_auth_mode',
    'gsc_connection_status',
    'gsc_connected_at',
    'gsc_last_synced_at',
    'gsc_last_error',
    'sitemap_url',
    'robots_status',
    'weekly_monitoring_enabled',
    'crawl_settings',
    'last_synced_at',
    'last_crawled_at',
    'last_sync_status',
    'last_sync_error',
    'pages_count',
    'articles_count',
    'created_by',
])]
class Website extends Model
{
    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'platform' => WebsitePlatform::class,
            'verification_method' => WebsiteVerificationMethod::class,
            'verification_status' => WebsiteVerificationStatus::class,
            'verified_at' => 'datetime',
            'verification_detected_at' => 'datetime',
            'gsc_connected_at' => 'datetime',
            'gsc_last_synced_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'last_crawled_at' => 'datetime',
            'weekly_monitoring_enabled' => 'boolean',
            'is_excluded' => 'boolean',
            'discovered_keywords' => 'array',
            'discovery_overlap_count' => 'integer',
            'crawl_settings' => 'array',
            'pages_count' => 'integer',
            'articles_count' => 'integer',
        ];
    }

    public function isCompetitor(): bool
    {
        return ($this->ownership_type ?? 'own') === 'competitor';
    }

    public function isOwnWebsite(): bool
    {
        return ! $this->isCompetitor();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOwn(Builder $query): Builder
    {
        return $query->where('ownership_type', 'own');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeCompetitors(Builder $query): Builder
    {
        return $query->where('ownership_type', 'competitor');
    }

    /**
     * @return HasMany<WebsiteChangeLog, $this>
     */
    public function changeLogs(): HasMany
    {
        return $this->hasMany(WebsiteChangeLog::class);
    }

    public function isVerified(): bool
    {
        return $this->verification_status === WebsiteVerificationStatus::Verified;
    }

    public function isGscConnected(): bool
    {
        return $this->gsc_connection_status === 'connected' && filled($this->gsc_property_url);
    }

    public function gscStatusEnum(): GscConnectionStatus
    {
        return GscConnectionStatus::fromRaw($this->gsc_connection_status);
    }

    public function gscPermissionLabel(): ?string
    {
        return match ($this->gsc_permission_level) {
            'siteOwner' => 'Owner',
            'siteFullUser' => 'Full User',
            'siteRestrictedUser' => 'Restricted User',
            default => $this->gsc_permission_level ? (string) $this->gsc_permission_level : null,
        };
    }

    public function isDomainProperty(): bool
    {
        return $this->gsc_property_type === 'domain'
            || str_starts_with((string) ($this->gsc_property_url ?? ''), 'sc-domain:');
    }

    public function suggestedGscPropertyUrl(): string
    {
        if (filled($this->gsc_property_url)) {
            return (string) $this->gsc_property_url;
        }

        if ($this->gsc_property_type === 'domain') {
            return 'sc-domain:'.$this->domain;
        }

        return rtrim($this->base_url, '/').'/';
    }

    public function googleMetaTagSnippet(): string
    {
        $token = filled($this->google_verification_token)
            ? (string) $this->google_verification_token
            : 'TOKEN_DARI_GOOGLE';

        return '<meta name="google-site-verification" content="'.$token.'" />';
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isMasterAdmin() || ($user->isAdmin() && $user->active_company_id === null)) {
            return $query;
        }

        if ($user->active_company_id !== null) {
            return $query->where('company_id', $user->active_company_id);
        }

        return $query->where(function (Builder $sub) use ($user): void {
            $sub->where('created_by', $user->id)
                ->orWhereHas('users', fn (Builder $u) => $u->where('users.id', $user->id));
        });
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForCompany(Builder $query, Company|int $company): Builder
    {
        $companyId = $company instanceof Company ? $company->id : $company;

        return $query->where('company_id', $companyId);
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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'website_user')
            ->withPivot('access_role')
            ->withTimestamps();
    }

    /**
     * @return HasMany<Article, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    /**
     * @return BelongsTo<GscConnection, $this>
     */
    public function gscConnection(): BelongsTo
    {
        return $this->belongsTo(GscConnection::class, 'gsc_connection_id');
    }

    /**
     * @return HasMany<GscConnection, $this>
     */
    public function gscConnections(): HasMany
    {
        return $this->hasMany(GscConnection::class);
    }

    /**
     * @return HasMany<GscSyncRun, $this>
     */
    public function gscSyncRuns(): HasMany
    {
        return $this->hasMany(GscSyncRun::class);
    }
}
