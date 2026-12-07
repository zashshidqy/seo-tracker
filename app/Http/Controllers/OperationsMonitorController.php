<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\GscSyncRun;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class OperationsMonitorController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', ActivityLog::class);

        $actionFilter = trim((string) $request->query('action', ''));

        $pendingJobsCount = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
        $failedJobsCount = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;

        $failedJobs = Schema::hasTable('failed_jobs')
            ? DB::table('failed_jobs')
                ->select(['id', 'uuid', 'queue', 'payload', 'exception', 'failed_at'])
                ->orderByDesc('id')
                ->limit(15)
                ->get()
                ->map(function (object $job): array {
                    $payload = json_decode((string) $job->payload, true);
                    $jobName = is_array($payload)
                        ? (string) ($payload['displayName'] ?? 'Queued Job')
                        : 'Queued Job';

                    $firstLine = strtok((string) $job->exception, "\n") ?: 'Job failed';
                    // Redact any accidental credential/token patterns before displaying.
                    $safeExcerpt = preg_replace('/(GOCSPX-[A-Za-z0-9_\-]+|ya29\.[A-Za-z0-9_\-\.]+|Bearer\s+\S+)/i', '[REDACTED]', $firstLine);

                    return [
                        'id' => $job->id,
                        'uuid' => (string) $job->uuid,
                        'queue' => (string) $job->queue,
                        'name' => $jobName,
                        'error_excerpt' => Str::limit((string) $safeExcerpt, 180),
                        'failed_at' => (string) $job->failed_at,
                    ];
                })
            : collect();

        $recentSyncRuns = GscSyncRun::query()
            ->latest('id')
            ->limit(8)
            ->get();

        $activityLogs = ActivityLog::query()
            ->with('user:id,name,email,role')
            ->when($actionFilter !== '', fn ($q) => $q->where('action', 'like', "%{$actionFilter}%"))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('operations.index', [
            'queueDriver' => (string) config('queue.default', 'database'),
            'pendingJobsCount' => $pendingJobsCount,
            'failedJobsCount' => $failedJobsCount,
            'failedJobs' => $failedJobs,
            'recentSyncRuns' => $recentSyncRuns,
            'activityLogs' => $activityLogs,
            'actionFilter' => $actionFilter,
        ]);
    }

    public function retryFailedJob(Request $request, string $uuid): RedirectResponse
    {
        Gate::authorize('manage-settings');

        if (! Schema::hasTable('failed_jobs') || ! DB::table('failed_jobs')->where('uuid', $uuid)->exists()) {
            return redirect()
                ->route('operations.index')
                ->with('error', 'Failed job tidak ditemukan.');
        }

        Artisan::call('queue:retry', ['id' => [$uuid]]);

        $this->activityLogger->log(
            action: 'queue.failed_job_retried',
            actor: $request->user(),
            metadata: ['uuid' => $uuid],
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('operations.index')
            ->with('status', "Failed job {$uuid} telah dimasukkan kembali ke antrean queue.");
    }

    public function forgetFailedJob(Request $request, string $uuid): RedirectResponse
    {
        Gate::authorize('manage-settings');

        if (! Schema::hasTable('failed_jobs') || ! DB::table('failed_jobs')->where('uuid', $uuid)->exists()) {
            return redirect()
                ->route('operations.index')
                ->with('error', 'Failed job tidak ditemukan.');
        }

        Artisan::call('queue:forget', ['id' => $uuid]);

        $this->activityLogger->log(
            action: 'queue.failed_job_deleted',
            actor: $request->user(),
            metadata: ['uuid' => $uuid],
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('operations.index')
            ->with('status', "Failed job {$uuid} berhasil dihapus dari daftar kegagalan.");
    }
}
