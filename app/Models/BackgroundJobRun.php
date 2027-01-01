<?php

namespace App\Models;

use App\Enums\JobRunStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'uuid',
    'user_id',
    'module',
    'job_name',
    'status',
    'total_items',
    'processed_items',
    'failed_items',
    'subject_type',
    'subject_id',
    'error_message',
    'meta',
    'started_at',
    'completed_at',
])]
class BackgroundJobRun extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => JobRunStatus::class,
            'total_items' => 'integer',
            'processed_items' => 'integer',
            'failed_items' => 'integer',
            'meta' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Compute real progress percentage ONLY when total_items is known and positive.
     * Never fabricates a percentage when total_items is unknown.
     */
    public function progressPercentage(): ?int
    {
        if ($this->total_items === null || $this->total_items <= 0) {
            return null;
        }

        $done = max(0, (int) $this->processed_items + (int) $this->failed_items);

        return min(100, (int) round(($done / $this->total_items) * 100));
    }

    public function durationSeconds(): int
    {
        $start = $this->started_at ?? $this->created_at;
        if ($start === null) {
            return 0;
        }

        $end = $this->completed_at ?? now();

        return max(0, (int) $start->diffInSeconds($end));
    }

    /**
     * @return array<string, mixed>
     */
    public function toFrontendPayload(): array
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'module' => $this->module,
            'job_name' => $this->job_name,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'status' => $this->status?->value ?? JobRunStatus::Pending->value,
            'status_label' => $this->status?->label() ?? JobRunStatus::Pending->label(),
            'badge_variant' => $this->status?->badgeVariant() ?? 'neutral',
            'is_terminal' => $this->status?->isTerminal() ?? false,
            'total_items' => $this->total_items,
            'processed_items' => $this->processed_items,
            'failed_items' => $this->failed_items,
            'progress_pct' => $this->progressPercentage(),
            'is_indeterminate' => $this->total_items === null || $this->total_items <= 0,
            'started_at' => ($this->started_at ?? $this->created_at)?->timezone($tz)->format('H:i:s'),
            'duration_seconds' => $this->durationSeconds(),
            'error_message' => $this->error_message,
        ];
    }
}
