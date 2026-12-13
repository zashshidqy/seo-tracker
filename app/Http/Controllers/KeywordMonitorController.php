<?php

namespace App\Http\Controllers;

use App\Models\GscConnection;
use App\Models\KeywordSyncHistory;
use App\Services\Google\OAuth\GscConnectionService;
use App\Services\KeywordMonitor\KeywordMonitorQueryService;
use App\Services\KeywordMonitor\KeywordMonitorSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class KeywordMonitorController extends Controller
{
    public function __construct(
        private readonly GscConnectionService $connectionService,
        private readonly KeywordMonitorQueryService $queryService,
        private readonly KeywordMonitorSyncService $syncService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('view-performance');

        $search = trim((string) $request->query('q', ''));
        $rawDevice = strtolower(trim((string) $request->query('device', 'desktop')));
        $device = in_array($rawDevice, ['desktop', 'mobile'], true) ? $rawDevice : 'desktop';

        $rawCountry = strtoupper(trim((string) $request->query('country', 'ID')));
        $country = $rawCountry === 'ALL' ? 'all' : 'ID';

        $rawRangeFilter = trim((string) $request->query('range_filter', ''));
        $rangeFilter = in_array($rawRangeFilter, KeywordMonitorQueryService::VALID_RANGE_FILTERS, true)
            ? $rawRangeFilter
            : '';

        $rawSort = trim((string) $request->query('sort', 'impressions_desc'));
        $sort = in_array($rawSort, KeywordMonitorQueryService::VALID_SORTS, true)
            ? $rawSort
            : 'impressions_desc';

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

        $currentPage = max(1, (int) $request->query('page', '1'));
        $connection = $this->connectionService->activeConnection();

        $overview = $this->queryService->getOverview(
            connection: $connection,
            startDate: $startDate !== '' ? $startDate : null,
            endDate: $endDate !== '' ? $endDate : null,
            search: $search,
            rangeFilter: $rangeFilter,
            sort: $sort,
            perPage: 20,
            currentPage: $currentPage,
            path: $request->url(),
            queryParams: array_merge($request->query(), ['device' => $device, 'country' => $country]),
            device: $device,
            countryCode: $country,
        );

        return view('keywords.index', [
            'overview' => $overview,
            'dateFilterError' => $dateFilterError,
            'filters' => [
                'device' => $device,
                'country' => $country,
                'q' => $search,
                'range_filter' => $rangeFilter,
                'sort' => $sort,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
        ]);
    }

    public function show(Request $request, string $queryHash): View
    {
        Gate::authorize('view-performance');

        abort_unless(preg_match('/^[a-f0-9]{64}$/', $queryHash) === 1, 404);

        $connection = $this->connectionService->activeConnection();
        abort_if($connection === null || ! $connection->isConnected() || blank($connection->property_url), 404);

        $rawDevice = strtolower(trim((string) $request->query('device', 'desktop')));
        $device = in_array($rawDevice, ['desktop', 'mobile'], true) ? $rawDevice : 'desktop';

        $rawCountry = strtoupper(trim((string) $request->query('country', 'ID')));
        $country = $rawCountry === 'ALL' ? 'all' : 'ID';

        $rawStartDate = trim((string) $request->query('start_date', ''));
        $rawEndDate = trim((string) $request->query('end_date', ''));
        $startDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawStartDate) === 1 ? $rawStartDate : null;
        $endDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawEndDate) === 1 ? $rawEndDate : null;

        if ($startDate !== null && $endDate !== null && $startDate > $endDate) {
            $startDate = null;
            $endDate = null;
        }

        $detail = $this->queryService->getKeywordDetail(
            connection: $connection,
            queryHash: $queryHash,
            startDate: $startDate,
            endDate: $endDate,
            device: $device,
            countryCode: $country,
        );

        abort_if($detail === null, 404);

        return view('keywords.show', [
            'detail' => $detail,
        ]);
    }

    public function sync(Request $request): RedirectResponse
    {
        Gate::authorize('sync', GscConnection::class);

        $connection = $this->connectionService->activeConnection();
        $rawCountry = strtoupper(trim((string) $request->input('country', 'ID')));
        $country = $rawCountry === 'ALL' ? 'all' : 'ID';
        $rawDevice = strtolower(trim((string) $request->input('device', 'desktop')));
        $returnDevice = in_array($rawDevice, ['desktop', 'mobile'], true) ? $rawDevice : 'desktop';

        if ($connection === null || ! $connection->isConnected() || blank($connection->property_url)) {
            return redirect()
                ->route('keywords.index', ['device' => $returnDevice, 'country' => $country])
                ->with('error', 'Google Search Console belum terhubung atau properti aktif belum dipilih. Silakan hubungkan melalui menu Google Connection terlebih dahulu.');
        }

        $runSync = $request->input('run_mode') === 'sync';

        // Sync Desktop and Mobile as two independent GSC API requests (never merged) for Keyword Monitor scope
        $result = $this->syncService->requestSync(
            connection: $connection,
            syncType: 'manual',
            actor: $request->user(),
            runSync: $runSync,
            ipAddress: $request->ip(),
            syncScope: KeywordMonitorSyncService::SCOPE_KEYWORD_MONITOR,
            device: 'desktop_mobile',
            countryCode: $country,
        );

        $sync = $result['sync'];

        if ($result['already_running']) {
            return redirect()
                ->route('keywords.index', ['device' => $returnDevice, 'country' => $country])
                ->with('status', "Sinkronisasi Keyword Monitor #{$sync->id} sedang berjalan ({$sync->statusLabelIndonesian()}). Tunggu hingga proses selesai.");
        }

        if ($runSync) {
            if ($sync->status->value === 'failed') {
                return redirect()
                    ->route('keywords.index', ['device' => $returnDevice, 'country' => $country])
                    ->with('error', "Sinkronisasi Keyword Monitor gagal: {$sync->error_message}");
            }

            return redirect()
                ->route('keywords.index', ['device' => $returnDevice, 'country' => $country])
                ->with('status', "Sinkronisasi Keyword Monitor selesai: {$sync->keywords_processed} keyword diperbarui (Desktop & Mobile terpisah).");
        }

        return redirect()
            ->route('keywords.index', ['device' => $returnDevice, 'country' => $country])
            ->with('status', "Sinkronisasi Keyword Monitor #{$sync->id} masuk antrean (Desktop & Mobile terpisah). Halaman akan diperbarui otomatis setelah selesai.");
    }

    public function syncStatus(KeywordSyncHistory $syncHistory): JsonResponse
    {
        Gate::authorize('view-performance');

        return response()->json([
            'id' => $syncHistory->id,
            'sync_scope' => $syncHistory->sync_scope,
            'device' => $syncHistory->device,
            'country_code' => $syncHistory->country_code,
            'status' => $syncHistory->status->value,
            'label' => $syncHistory->statusLabelIndonesian(),
            'sync_type' => $syncHistory->sync_type,
            'search_type' => $syncHistory->search_type,
            'rows_received' => (int) $syncHistory->rows_received,
            'requests_count' => (int) $syncHistory->requests_count,
            'rows_saved' => (int) $syncHistory->rows_saved,
            'rows_updated' => (int) $syncHistory->rows_updated,
            'duplicates_prevented' => (int) $syncHistory->duplicates_prevented,
            'fetch_completed' => (bool) $syncHistory->fetch_completed,
            'duration_ms' => $syncHistory->duration_ms,
            'keywords_processed' => (int) $syncHistory->keywords_processed,
            'pages_processed' => (int) $syncHistory->pages_processed,
            'is_terminal' => $syncHistory->isTerminal(),
            'error_code' => $syncHistory->error_code,
            'error_message' => $syncHistory->error_message,
            'finished_at' => $syncHistory->finished_at?->toIso8601String(),
        ]);
    }
}
