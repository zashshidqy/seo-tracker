<?php

namespace App\Models;

use App\Enums\AuditStatus;
use Database\Factories\AuditFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'company_id',
    'website_id',
    'article_id',
    'user_id',
    'status',
    'trigger_source',
    'seo_score',
    'coverage_pct',
    'scoring_version',
    'crawler_version',
    'content_fingerprint',
    'dedup_key',
    'http_status',
    'final_url',
    'content_type',
    'response_time_ms',
    'html_size_bytes',
    'page_metrics',
    'error_code',
    'error_message',
    'started_at',
    'completed_at',
])]
class Audit extends Model
{
    /** @use HasFactory<AuditFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AuditStatus::class,
            'seo_score' => 'float',
            'coverage_pct' => 'float',
            'http_status' => 'integer',
            'response_time_ms' => 'integer',
            'html_size_bytes' => 'integer',
            'page_metrics' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function isProvisional(): bool
    {
        return (float) $this->coverage_pct < (float) config('seo.scoring.provisional_coverage_threshold', 80.0);
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<Article, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<AuditCheck, $this>
     */
    public function checks(): HasMany
    {
        return $this->hasMany(AuditCheck::class);
    }

    /**
     * @return HasMany<SeoIssue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(SeoIssue::class);
    }
}
