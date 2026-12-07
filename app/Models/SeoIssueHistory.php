<?php

namespace App\Models;

use App\Enums\IssueStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'seo_issue_id',
    'user_id',
    'old_status',
    'new_status',
    'note',
    'created_at',
])]
class SeoIssueHistory extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'old_status' => IssueStatus::class,
            'new_status' => IssueStatus::class,
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SeoIssue, $this>
     */
    public function issue(): BelongsTo
    {
        return $this->belongsTo(SeoIssue::class, 'seo_issue_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
