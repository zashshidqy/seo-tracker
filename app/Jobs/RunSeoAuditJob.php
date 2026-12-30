<?php

namespace App\Jobs;

use App\Enums\AuditStatus;
use App\Models\Audit;
use App\Services\Seo\AuditOperationalConfigService;
use App\Services\Seo\SeoAuditService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class RunSeoAuditJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $maxExceptions = 3;

    public int $timeout = 90;

    public bool $failOnTimeout = true;

    public int $uniqueFor = 300;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly int $auditId,
        public readonly ?string $dedupKey = null,
    ) {}

    public function uniqueId(): string
    {
        return $this->dedupKey !== null && $this->dedupKey !== ''
            ? $this->dedupKey
            : 'audit:'.$this->auditId;
    }

    public function handle(SeoAuditService $auditService, ?AuditOperationalConfigService $config = null): void
    {
        $config ??= app(AuditOperationalConfigService::class);
        $this->tries = $config->retryLimit();
        $this->timeout = $config->timeoutSeconds();

        $audit = Audit::query()->with('article')->find($this->auditId);

        if ($audit === null) {
            return;
        }

        if (! in_array($audit->status, [AuditStatus::Queued, AuditStatus::Running], true)) {
            return;
        }

        if ($audit->article === null || ! $audit->article->is_active) {
            $audit->update([
                'status' => AuditStatus::Failed,
                'error_code' => 'ARTICLE_INACTIVE',
                'error_message' => 'Artikel sudah tidak aktif atau dihapus sebelum audit diproses worker.',
                'completed_at' => now(),
            ]);

            return;
        }

        $auditService->execute($audit);
    }

    public function failed(?Throwable $exception): void
    {
        $audit = Audit::query()->find($this->auditId);

        if ($audit === null || ! in_array($audit->status, [AuditStatus::Queued, AuditStatus::Running], true)) {
            return;
        }

        $audit->update([
            'status' => AuditStatus::Failed,
            'error_code' => 'AUDIT_JOB_FAILED',
            'error_message' => 'Proses queue audit gagal atau melebihi batas waktu. Periksa Operations Monitor untuk detail aman.',
            'completed_at' => now(),
        ]);
    }
}
