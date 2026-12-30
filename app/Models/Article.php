<?php

namespace App\Models;

use App\Enums\ArticleSource;
use App\Enums\FocusKeywordSource;
use Database\Factories\ArticleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'company_id',
    'website_id',
    'created_by',
    'title',
    'url',
    'normalized_url',
    'normalized_url_hash',
    'wp_post_id',
    'wp_post_type',
    'wp_post_status',
    'focus_keyword',
    'focus_keyword_source',
    'yoast_focus_keyword',
    'manual_focus_keyword',
    'focus_keyword_synced_at',
    'source',
    'is_active',
    'last_audited_at',
    'content_fingerprint',
])]
class Article extends Model
{
    /** @use HasFactory<ArticleFactory> */
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        static::saving(function (self $article): void {
            if (filled($article->normalized_url)) {
                $article->normalized_url_hash = self::hashNormalizedUrl((string) $article->normalized_url);
            }

            $focusKeyword = trim((string) ($article->focus_keyword ?? ''));
            $yoastKeyword = trim((string) ($article->yoast_focus_keyword ?? ''));
            $manualKeyword = trim((string) ($article->manual_focus_keyword ?? ''));

            $article->focus_keyword = $focusKeyword !== '' ? $focusKeyword : null;
            $article->yoast_focus_keyword = $yoastKeyword !== '' ? $yoastKeyword : null;
            $article->manual_focus_keyword = $manualKeyword !== '' ? $manualKeyword : null;

            // Keep legacy creators/factories consistent when only focus_keyword is assigned.
            $currentSource = $article->focus_keyword_source;
            if ($article->focus_keyword !== null && ($currentSource === null || $currentSource === FocusKeywordSource::None)) {
                if ($article->yoast_focus_keyword !== null && $article->focus_keyword === $article->yoast_focus_keyword) {
                    $article->focus_keyword_source = FocusKeywordSource::Yoast;
                } else {
                    $article->focus_keyword_source = FocusKeywordSource::Manual;
                    if ($article->manual_focus_keyword === null) {
                        $article->manual_focus_keyword = $article->focus_keyword;
                    }
                }
            } elseif ($article->focus_keyword === null) {
                $article->focus_keyword_source = FocusKeywordSource::None;
            }
        });
    }

    public static function hashNormalizedUrl(string $normalizedUrl): string
    {
        return hash('sha256', $normalizedUrl);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'wp_post_id' => 'integer',
            'source' => ArticleSource::class,
            'focus_keyword_source' => FocusKeywordSource::class,
            'focus_keyword_synced_at' => 'datetime',
            'is_active' => 'boolean',
            'last_audited_at' => 'datetime',
        ];
    }

    /**
     * Scope to active published WordPress `post` articles only (excludes page, product, portfolio, draft, scheduled).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePublishedPosts(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->where('wp_post_type', 'post')
            ->where('wp_post_status', 'publish');
    }

    public function isPublishedPost(): bool
    {
        return (bool) $this->is_active
            && ($this->wp_post_type ?? 'post') === 'post'
            && ($this->wp_post_status ?? 'publish') === 'publish';
    }

    public function hasFocusKeyword(): bool
    {
        return filled(trim((string) ($this->focus_keyword ?? '')));
    }

    public function effectiveFocusKeywordSource(): FocusKeywordSource
    {
        if (! $this->hasFocusKeyword()) {
            return FocusKeywordSource::None;
        }

        return $this->focus_keyword_source ?? FocusKeywordSource::Manual;
    }

    public function hasKeywordConflict(): bool
    {
        $yoast = trim((string) ($this->yoast_focus_keyword ?? ''));
        $manual = trim((string) ($this->manual_focus_keyword ?? ''));

        if ($yoast === '' || $manual === '') {
            return false;
        }

        return mb_strtolower($yoast, 'UTF-8') !== mb_strtolower($manual, 'UTF-8');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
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
     * @return HasMany<Audit, $this>
     */
    public function audits(): HasMany
    {
        return $this->hasMany(Audit::class);
    }

    /**
     * @return HasOne<Audit, $this>
     */
    public function latestAudit(): HasOne
    {
        return $this->hasOne(Audit::class)->latestOfMany();
    }

    /**
     * @return HasMany<SeoImprovementLog, $this>
     */
    public function improvementLogs(): HasMany
    {
        return $this->hasMany(SeoImprovementLog::class);
    }
}
