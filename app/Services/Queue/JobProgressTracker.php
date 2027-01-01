<?php

namespace App\Services\Queue;

use App\Enums\AuditStatus;
use App\Enums\JobRunStatus;
use App\Enums\SyncStatus;
use App\Models\Audit;
use App\Models\BackgroundJobRun;
use App\Models\GscSyncRun;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class JobProgressTracker
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function startPending(
        string $module,
        string $jobName,
        ?User $user = null,
        ?int $totalItems = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        array $meta = [],
    ): BackgroundJobRun {
        return BackgroundJobRun::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user?->id,
            'module' => $module,
            'job_name' => $jobName,
            'status' => JobRunStatus::Pending,
            'total_items' => ($totalItems !== null && $totalItems > 0) ? $totalItems : null,
            'processed_items' => 0,
            'failed_items' => 0,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'meta' => $meta !== [] ? $meta : null,
        ]);
    }

    public function markProcessing(BackgroundJobRun $run, ?int $totalItems = null): void
    {
        $updates = [
            'status' => JobRunStatus::Processing,
            'started_at' => $run->started_at ?? now(),
        ];

        if ($totalItems !== null && $totalItems > 0) {
            $updates['total_items'] = $totalItems;
        }

        $run->update($updates);
    }

    public function updateProgress(
        BackgroundJobRun $run,
        int $processedItems,
        ?int $totalItems = null,
        int $failedItems = 0,
    ): void {
        $updates = [
            'status' => JobRunStatus::Processing,
            'started_at' => $run->started_at ?? now(),
            'processed_items' => max(0, $processedItems),
            'failed_items' => max(0, $failedItems),
        ];

        if ($totalItems !== null && $totalItems > 0) {
            $updates['total_items'] = $totalItems;
        }

        $run->update($updates);
    }

    public function markCompleted(
        BackgroundJobRun $run,
        ?int $processedItems = null,
        int $failedItems = 0,
    ): void {
        $updates = [
            'status' => JobRunStatus::Completed,
            'started_at' => $run->started_at ?? $run->created_at ?? now(),
            'completed_at' => now(),
            'failed_items' => max(0, $failedItems),
        ];

        if ($processedItems !== null) {
            $updates['processed_items'] = max(0, $processedItems);
        } elseif ($run->total_items !== null && $run->processed_items === 0) {
            $updates['processed_items'] = max(0, $run->total_items - $failedItems);
        }

        $run->update($updates);
    }

    public function markFailed(BackgroundJobRun $run, string $errorMessage): void
    {
        $run->update([
            'status' => JobRunStatus::Failed,
            'started_at' => $run->started_at ?? $run->created_at ?? now(),
            'completed_at' => now(),
            'error_message' => $this->sanitizeError($errorMessage),
        ]);
    }

    public function markCancelled(BackgroundJobRun $run, ?string $reason = null): void
    {
        $run->update([
            'status' => JobRunStatus::Cancelled,
            'completed_at' => now(),
            'error_message' => $reason !== null ? $this->sanitizeError($reason) : null,
        ]);
    }

    /**
     * Collect real active jobs and recently finished jobs (last 90 seconds) for UI status feedback.
     *
     * @return list<array<string, mixed>>
     */
    public function snapshotForUser(User $user): array
    {
        $items = [];
        $trackedAuditIds = [];
        $trackedSyncRunIds = [];

        if (Schema::hasTable('background_job_runs')) {
            $recentCutoff = now()->subSeconds(90);

            $query = BackgroundJobRun::query()
                ->where(function ($q) use ($recentCutoff): void {
                    $q->whereIn('status', [JobRunStatus::Pending->value, JobRunStatus::Processing->value])
                        ->orWhere(function ($sub) use ($recentCutoff): void {
                            $sub->whereIn('status', [
                                JobRunStatus::Completed->value,
                                JobRunStatus::Failed->value,
                                JobRunStatus::Cancelled->value,
                            ])->where('completed_at', '>=', $recentCutoff);
                        });
                });

            if (! $user->isAdmin()) {
                $query->where('user_id', $user->id);
            }

            $runs = $query->orderByDesc('id')->limit(6)->get();

            foreach ($runs as $run) {
                $payload = $run->toFrontendPayload();

                if ($run->subject_type === Audit::class && $run->subject_id !== null) {
                    $trackedAuditIds[] = (int) $run->subject_id;
                    $linkedAudit = Audit::query()->select(['id', 'article_id', 'status', 'completed_at'])->find((int) $run->subject_id);
                    if ($linkedAudit !== null) {
                        $payload['article_id'] = (int) $linkedAudit->article_id;
                        // Keep status label strictly synchronized with actual Audit status (never say "Sedang diproses" while queued)
                        if ($linkedAudit->status === AuditStatus::Queued) {
                            $payload['status'] = JobRunStatus::Pending->value;
                            $payload['status_label'] = 'Antrean';
                            $payload['badge_variant'] = 'neutral';
                        } elseif ($linkedAudit->status === AuditStatus::Running) {
                            $payload['status'] = JobRunStatus::Processing->value;
                            $payload['status_label'] = 'Memeriksa';
                            $payload['badge_variant'] = 'info';
                        } elseif ($linkedAudit->status?->isTerminal()) {
                            // If linked audit already reached a terminal state, never linger as pending/processing
                            if ($linkedAudit->completed_at !== null && $linkedAudit->completed_at->lt($recentCutoff)) {
                                continue;
                            }
                            $payload['status'] = in_array($linkedAudit->status, [AuditStatus::Completed, AuditStatus::Partial], true)
                                ? JobRunStatus::Completed->value
                                : JobRunStatus::Failed->value;
                            $payload['status_label'] = $linkedAudit->status->label();
                            $payload['badge_variant'] = in_array($linkedAudit->status, [AuditStatus::Completed, AuditStatus::Partial], true)
                                ? 'pass'
                                : 'fail';
                            $payload['is_terminal'] = true;
                        }
                    }
                } elseif ($run->subject_type === GscSyncRun::class && $run->subject_id !== null) {
                    $trackedSyncRunIds[] = (int) $run->subject_id;
                }

                $items[] = $payload;
            }
        }

        // Fallback visibility for queued/running Audits not yet linked to BackgroundJobRun
        $activeAudits = Audit::query()
            ->with('article:id,title')
            ->whereIn('status', [AuditStatus::Queued->value, AuditStatus::Running->value])
            ->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
            ->when($trackedAuditIds !== [], fn ($q) => $q->whereNotIn('id', $trackedAuditIds))
            ->latest('id')
            ->limit(3)
            ->get();

        $tz = (string) config('app.timezone', 'Asia/Jakarta');

        foreach ($activeAudits as $audit) {
            $isRunning = $audit->status === AuditStatus::Running;
            $start = $audit->started_at ?? $audit->created_at;

            $items[] = [
                'id' => 'audit-'.$audit->id,
                'uuid' => 'audit-'.$audit->id,
                'module' => 'SEO Checker',
                'job_name' => 'Audit SEO #'.$audit->id.($audit->article?->title ? ' — '.Str::limit($audit->article->title, 48) : ''),
                'subject_type' => Audit::class,
                'subject_id' => $audit->id,
                'article_id' => $audit->article_id,
                'status' => $isRunning ? JobRunStatus::Processing->value : JobRunStatus::Pending->value,
                'status_label' => $isRunning ? 'Memeriksa' : 'Antrean',
                'badge_variant' => $isRunning ? 'info' : 'neutral',
                'is_terminal' => false,
                'total_items' => null,
                'processed_items' => 0,
                'failed_items' => 0,
                'progress_pct' => null,
                'is_indeterminate' => true,
                'started_at' => $start?->timezone($tz)->format('H:i:s'),
                'duration_seconds' => $start ? max(0, (int) $start->diffInSeconds(now())) : 0,
                'error_message' => null,
            ];
        }

        // Fallback visibility for queued/running GSC Sync runs
        $activeSyncRuns = GscSyncRun::query()
            ->whereIn('status', [SyncStatus::Queued->value, SyncStatus::Running->value])
            ->when($trackedSyncRunIds !== [], fn ($q) => $q->whereNotIn('id', $trackedSyncRunIds))
            ->latest('id')
            ->limit(2)
            ->get();

        foreach ($activeSyncRuns as $syncRun) {
            $isRunning = $syncRun->status === SyncStatus::Running;
            $start = $syncRun->started_at ?? $syncRun->created_at;

            $items[] = [
                'id' => 'gsc-sync-'.$syncRun->id,
                'uuid' => 'gsc-sync-'.$syncRun->id,
                'module' => 'GSC Performance',
                'job_name' => 'Sinkronisasi Google Search Console #'.$syncRun->id,
                'status' => $isRunning ? JobRunStatus::Processing->value : JobRunStatus::Pending->value,
                'status_label' => $isRunning ? JobRunStatus::Processing->label() : JobRunStatus::Pending->label(),
                'badge_variant' => $isRunning ? 'info' : 'neutral',
                'is_terminal' => false,
                'total_items' => null,
                'processed_items' => (int) ($syncRun->rows_received ?? 0),
                'failed_items' => 0,
                'progress_pct' => null,
                'is_indeterminate' => true,
                'started_at' => $start?->timezone($tz)->format('H:i:s'),
                'duration_seconds' => $start ? max(0, (int) $start->diffInSeconds(now())) : 0,
                'error_message' => null,
            ];
        }

        return $items;
    }

    private function sanitizeError(string $message): string
    {
        $clean = trim($message);
        $redacted = (string) preg_replace(
            '/(GOCSPX-[A-Za-z0-9_\-]+|ya29\.[A-Za-z0-9_\-\.]+|Bearer\s+\S+|Basic\s+\S+)/i',
            '[REDACTED]',
            $clean
        );

        return Str::limit($redacted, 260);
    }
}
