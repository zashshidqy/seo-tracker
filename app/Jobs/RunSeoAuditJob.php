<?php

namespace App\Jobs;

use App\Models\Audit;
use App\Services\Seo\SeoAuditService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunSeoAuditJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 90;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public readonly int $auditId) {}

    public function handle(SeoAuditService $auditService): void
    {
        $audit = Audit::query()->with('article')->find($this->auditId);

        if ($audit === null || $audit->article === null || ! $audit->article->is_active) {
            return;
        }

        $auditService->execute($audit);
    }
}
