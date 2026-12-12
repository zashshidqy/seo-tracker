<?php

namespace App\Http\Controllers;

use App\Models\ManagedKeyword;
use App\Services\Serp\ManualSerpCheckService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ManualSerpCheckController extends Controller
{
    public function __construct(
        private readonly ManualSerpCheckService $manualCheckService,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('sync', ManagedKeyword::class);

        $validated = $request->validate([
            'managed_keyword_id' => ['required', 'integer', 'exists:managed_keywords,id'],
            'device' => ['required', 'in:desktop,mobile'],
            'status' => ['required', 'in:found,not_found_within_limit,incomplete_check,failed'],
            'organic_results_checked' => ['nullable', 'integer', 'min:0', 'max:30'],
            'checked_at' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'results' => ['nullable', 'array', 'max:10'],
            'results.*.position' => ['nullable', 'string', 'max:10'],
            'results.*.url' => ['nullable', 'string', 'max:2048'],
            'results.*.title' => ['nullable', 'string', 'max:512'],
            'redirect_to' => ['nullable', 'in:detail,serp_index,history'],
        ], [
            'managed_keyword_id.required' => 'Pilih keyword yang diperiksa.',
            'device.required' => 'Pilih perangkat pemeriksaan (Desktop atau Mobile).',
            'status.required' => 'Pilih status hasil pencarian.',
        ]);

        /** @var ManagedKeyword $keyword */
        $keyword = ManagedKeyword::query()->findOrFail((int) $validated['managed_keyword_id']);

        $snapshot = $this->manualCheckService->record(
            keyword: $keyword,
            data: [
                'device' => $validated['device'],
                'status' => $validated['status'],
                'organic_results_checked' => $validated['organic_results_checked'] ?? null,
                'checked_at' => $validated['checked_at'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'results' => $validated['results'] ?? [],
            ],
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        $deviceLabel = $snapshot->device->label();
        $rankText = match ($snapshot->status->value) {
            'found' => "Organic Ranking #{$snapshot->domain_rank}",
            'not_found_within_limit' => '30+ (tidak ditemukan setelah 30 hasil organik)',
            'incomplete_check' => 'Belum diperiksa lengkap',
            default => 'Gagal diperiksa',
        };

        $message = "Hasil observasi manual ({$deviceLabel}) untuk \"{$keyword->keyword}\" berhasil dicatat ({$rankText}).";

        $redirectTo = (string) ($validated['redirect_to'] ?? 'serp_index');
        if ($redirectTo === 'detail') {
            return redirect()
                ->route('serp-ranking.show', ['managedKeyword' => $keyword, 'tab' => $snapshot->device->value])
                ->with('status', $message);
        }

        if ($redirectTo === 'history') {
            return redirect()
                ->route('serp-ranking.index', [
                    'tab' => 'history',
                    'device' => $snapshot->device->value,
                    'keyword_id' => $keyword->id,
                ])
                ->with('status', $message);
        }

        return redirect()
            ->route('serp-ranking.index', ['tab' => $snapshot->device->value])
            ->with('status', $message);
    }
}
