<?php

namespace App\Http\Controllers;

use App\Enums\GscDataState;
use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Enums\SyncStatus;
use App\Http\Requests\Google\TriggerGscSyncRequest;
use App\Models\GscSyncRun;
use App\Services\Google\OAuth\GscConnectionService;
use App\Services\Google\SearchConsole\GscPerformanceQueryService;
use App\Services\Google\SearchConsole\GscSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class GscPerformanceController extends Controller
{
    public function __construct(
        private readonly GscConnectionService $connectionService,
        private readonly GscPerformanceQueryService $queryService,
        private readonly GscSyncService $syncService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('view-performance');

        $presetValue = (string) $request->query('preset', GscDimensionPreset::PagePerformance->value);
        $preset = GscDimensionPreset::tryFrom($presetValue) ?? GscDimensionPreset::PagePerformance;

        $reportTypeValue = (string) $request->query('report_type', GscReportType::Web->value);
        $reportType = GscReportType::tryFrom($reportTypeValue) ?? GscReportType::Web;

        $rawStartDate = trim((string) $request->query('start_date', ''));
        $rawEndDate = trim((string) $request->query('end_date', ''));
        $startDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawStartDate) === 1 ? $rawStartDate : '';
        $endDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawEndDate) === 1 ? $rawEndDate : '';

        $dateFilterError = null;
        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            $dateFilterError = 'Tanggal mulai tidak boleh melebihi tanggal akhir. Rentang tanggal diabaikan.';
            $startDate = '';
            $endDate = '';
        }

        $search = trim((string) $request->query('q', ''));
        $rawDevice = strtoupper(trim((string) $request->query('device', '')));
        $device = in_array($rawDevice, GscPerformanceQueryService::VALID_DEVICES, true) ? $rawDevice : '';

        $connection = $this->connectionService->activeConnection();
        $report = $this->queryService->getReport(
            connection: $connection,
            preset: $preset,
            reportType: $reportType,
            startDate: $startDate !== '' ? $startDate : null,
            endDate: $endDate !== '' ? $endDate : null,
            search: $search,
            device: $device !== '' ? $device : null,
        );

        return view('performance.index', [
            'report' => $report,
            'preset' => $preset,
            'reportType' => $reportType,
            'presets' => GscDimensionPreset::cases(),
            'reportTypes' => GscReportType::cases(),
            'dataStates' => GscDataState::cases(),
            'devices' => GscPerformanceQueryService::VALID_DEVICES,
            'dateFilterError' => $dateFilterError,
            'defaultStartDate' => now('America/Los_Angeles')->subDays(28)->toDateString(),
            'defaultEndDate' => now('America/Los_Angeles')->subDays(2)->toDateString(),
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'q' => $search,
                'device' => $device,
            ],
        ]);
    }

    public function sync(TriggerGscSyncRequest $request): RedirectResponse
    {
        $connection = $this->connectionService->activeConnection();

        if ($connection === null || blank($connection->property_url)) {
            return redirect()
                ->route('performance.index')
                ->with('error', 'Hubungkan Google Search Console dan pilih properti aktif terlebih dahulu sebelum sinkronisasi.');
        }

        $validated = $request->validated();
        $reportType = GscReportType::from((string) $validated['report_type']);
        $preset = GscDimensionPreset::from((string) $validated['dimension_preset']);
        $dataState = GscDataState::tryFrom((string) ($validated['data_state'] ?? 'final')) ?? GscDataState::Final;
        $runSync = ($validated['run_mode'] ?? 'queue') === 'sync';

        $syncRun = $this->syncService->requestSync(
            connection: $connection,
            reportType: $reportType,
            preset: $preset,
            startDate: (string) $validated['start_date'],
            endDate: (string) $validated['end_date'],
            dataState: $dataState,
            actor: $request->user(),
            runSync: $runSync,
            ipAddress: $request->ip(),
        );

        if ($runSync) {
            $statusKey = $syncRun->status->value === 'failed' ? 'error' : 'status';
            $message = $syncRun->status->value === 'failed'
                ? "Sinkronisasi GSC gagal: {$syncRun->error_message}"
                : "Sinkronisasi GSC selesai ({$preset->label()}): {$syncRun->rows_received} baris diterima.";

            return redirect()
                ->route('performance.index', [
                    'preset' => $preset->value,
                    'report_type' => $reportType->value,
                ])
                ->with($statusKey, $message);
        }

        return redirect()
            ->route('google.sync-runs.index')
            ->with('status', "Sinkronisasi GSC #{$syncRun->id} berhasil masuk antrean (queued).");
    }

    public function syncRuns(): View
    {
        Gate::authorize('view-performance');

        $runs = GscSyncRun::query()
            ->with('connection:id,property_url')
            ->latest('id')
            ->paginate(20);

        return view('performance.sync-runs', [
            'runs' => $runs,
        ]);
    }

    public function syncRunStatus(GscSyncRun $syncRun): JsonResponse
    {
        Gate::authorize('view-performance');

        $isTerminal = ! in_array($syncRun->status, [SyncStatus::Queued, SyncStatus::Running], true);

        return response()->json([
            'id' => $syncRun->id,
            'status' => $syncRun->status->value,
            'label' => $syncRun->status->label(),
            'rows_received' => (int) $syncRun->rows_received,
            'is_terminal' => $isTerminal,
            'error_code' => $syncRun->error_code,
            'completed_at' => $syncRun->completed_at?->toIso8601String(),
        ]);
    }
}
