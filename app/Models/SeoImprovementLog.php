<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id',
    'website_id',
    'article_id',
    'seo_issue_id',
    'user_id',
    'baseline_audit_id',
    'validated_audit_id',
    'issue_key',
    'action_taken',
    'notes',
    'implemented_at',
    'validated_at',
    'before_snapshot',
    'after_snapshot',
    'outcome_status',
    'outcome_summary',
])]
class SeoImprovementLog extends Model
{
    public const STATUS_PENDING = 'pending_validation';

    public const STATUS_OBSERVED_IMPROVEMENT = 'observed_improvement';

    public const STATUS_NO_CHANGE = 'no_measurable_change';

    public const STATUS_DECLINED = 'performance_declined';

    public const STATUS_INSUFFICIENT_DATA = 'insufficient_data';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'implemented_at' => 'datetime',
            'validated_at' => 'datetime',
            'before_snapshot' => 'array',
            'after_snapshot' => 'array',
        ];
    }

    public function outcomeLabel(): string
    {
        return match ($this->outcome_status) {
            self::STATUS_OBSERVED_IMPROVEMENT => 'Observed Improvement',
            self::STATUS_NO_CHANGE => 'No Measurable Change Yet',
            self::STATUS_DECLINED => 'Performance Declined',
            self::STATUS_INSUFFICIENT_DATA => 'Insufficient Data',
            default => 'Menunggu Validasi Fix',
        };
    }

    public function outcomeBadgeVariant(): string
    {
        return match ($this->outcome_status) {
            self::STATUS_OBSERVED_IMPROVEMENT => 'pass',
            self::STATUS_NO_CHANGE => 'info',
            self::STATUS_DECLINED => 'fail',
            self::STATUS_INSUFFICIENT_DATA => 'warning',
            default => 'neutral',
        };
    }

    /**
     * @return BelongsTo<Article, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    /**
     * @return BelongsTo<SeoIssue, $this>
     */
    public function seoIssue(): BelongsTo
    {
        return $this->belongsTo(SeoIssue::class);
    }

    /**
     * @return BelongsTo<Audit, $this>
     */
    public function baselineAudit(): BelongsTo
    {
        return $this->belongsTo(Audit::class, 'baseline_audit_id');
    }

    /**
     * @return BelongsTo<Audit, $this>
     */
    public function validatedAudit(): BelongsTo
    {
        return $this->belongsTo(Audit::class, 'validated_audit_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
