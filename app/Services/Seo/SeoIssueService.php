<?php

namespace App\Services\Seo;

use App\Enums\IssueStatus;
use App\Models\SeoIssue;
use App\Models\SeoIssueHistory;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;

class SeoIssueService
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    /**
     * Transition SEO issue status and record append-only history without touching the parent Audit snapshot.
     */
    public function updateStatus(
        SeoIssue $issue,
        IssueStatus $newStatus,
        User $actor,
        ?string $note = null,
        ?string $ipAddress = null
    ): SeoIssue {
        $oldStatus = $issue->status;
        $trimmedNote = filled($note) ? trim((string) $note) : null;

        DB::transaction(function () use ($issue, $oldStatus, $newStatus, $actor, $trimmedNote): void {
            $issue->update([
                'status' => $newStatus,
                'resolved_at' => $newStatus === IssueStatus::Resolved ? now() : null,
            ]);

            SeoIssueHistory::query()->create([
                'seo_issue_id' => $issue->id,
                'user_id' => $actor->id,
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'note' => $trimmedNote,
                'created_at' => now(),
            ]);
        });

        $this->activityLogger->log(
            action: 'seo_issue.status_updated',
            actor: $actor,
            subject: $issue,
            metadata: [
                'audit_id' => $issue->audit_id,
                'old_status' => $oldStatus?->value,
                'new_status' => $newStatus->value,
            ],
            ipAddress: $ipAddress
        );

        return $issue->fresh(['histories.user', 'audit.article']);
    }
}
