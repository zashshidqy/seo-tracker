<?php

namespace App\Console\Commands;

use App\Services\Security\TrialAbuseService;
use App\Services\Subscriptions\TrialLifecycleService;
use Illuminate\Console\Command;

class ProcessTrialLifecycleCommand extends Command
{
    protected $signature = 'app:process-trial-lifecycle {--dry-run : Simulasikan tanpa mengubah database}';

    protected $description = 'Memproses transisi trial, masa tenggang, pengingat email, pembersihan data retensi expired, dan pruning sinyal IP kedaluwarsa.';

    public function handle(TrialLifecycleService $lifecycle, TrialAbuseService $abuseService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $summary = $lifecycle->processAll(dryRun: $dryRun);
        $prunedSignals = $dryRun ? 0 : $abuseService->pruneExpiredRecords();

        $this->info(($dryRun ? '[DRY-RUN] ' : '').sprintf(
            'Trial lifecycle selesai: transitioned=%d, reminders=%d, purged_workspaces=%d, pruned_ip_signals=%d',
            $summary['transitioned'],
            $summary['reminders_sent'],
            $summary['purged_companies'],
            $prunedSignals
        ));

        return self::SUCCESS;
    }
}
