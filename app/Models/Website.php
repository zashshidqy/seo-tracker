<?php

namespace App\Models;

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
    'name',
    'domain',
    'base_url',
    'platform',
    'seo_plugin',
    'description',
    'status',
    'verification_method',
    'verification_token',
    'verification_status',
    'verified_at',
    'gsc_property_url',
    'sitemap_url',
    'last_synced_at',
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
            'last_synced_at' => 'datetime',
            'pages_count' => 'integer',
            'articles_count' => 'integer',
        ];
    }

    public function isVerified(): bool
    {
        return $this->verification_status === WebsiteVerificationStatus::Verified;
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
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $sub) use ($user): void {
            $sub->where('created_by', $user->id)
                ->orWhereHas('users', fn (Builder $u) => $u->where('users.id', $user->id));
        });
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
