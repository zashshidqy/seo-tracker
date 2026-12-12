<?php

namespace App\Http\Controllers;

use App\Models\ManagedKeyword;
use App\Services\Serp\ManagedKeywordService;
use App\Services\Serp\SerpMonitorQueryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SerpRankingController extends Controller
{
    public function __construct(
        private readonly ManagedKeywordService $keywordService,
        private readonly SerpMonitorQueryService $serpQueryService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', ManagedKeyword::class);

        $rawTab = trim((string) $request->query('tab', 'all'));
        $activeTab = in_array($rawTab, ['all', 'desktop', 'mobile', 'history'], true) ? $rawTab : 'all';

        $search = trim((string) $request->query('q', ''));
        $rawPageFilter = trim((string) $request->query('page_filter', ''));
        $pageFilter = in_array($rawPageFilter, ['page_1', 'page_2', 'page_3', '30_plus'], true) ? $rawPageFilter : '';

        $rawStatusFilter = trim((string) $request->query('status', ''));
        $statusFilter = in_array($rawStatusFilter, ['found', 'not_found_within_limit', 'incomplete_check', 'failed', 'unchecked', 'active', 'inactive'], true)
            ? $rawStatusFilter
            : '';

        $rawHistoryDevice = trim((string) $request->query('device', 'desktop'));
        $historyDevice = in_array($rawHistoryDevice, ['desktop', 'mobile'], true) ? $rawHistoryDevice : 'desktop';

        $selectedKeywordId = ctype_digit((string) $request->query('keyword_id', ''))
            ? (int) $request->query('keyword_id')
            : null;

        $currentPage = max(1, (int) $request->query('page', '1'));

        $data = $this->serpQueryService->getSerpRankingData(
            tab: $activeTab,
            search: $search,
            pageFilter: $pageFilter,
            statusFilter: $statusFilter,
            historyDevice: $historyDevice,
            selectedKeywordId: $selectedKeywordId,
            perPage: 20,
            currentPage: $currentPage,
            path: $request->url(),
            queryParams: array_merge($request->query(), ['tab' => $activeTab]),
        );

        return view('serp-ranking.index', [
            'data' => $data,
            'filters' => [
                'tab' => $activeTab,
                'q' => $search,
                'page_filter' => $pageFilter,
                'status' => $statusFilter,
                'device' => $historyDevice,
                'keyword_id' => $selectedKeywordId,
            ],
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', ManagedKeyword::class);

        return view('manage-keywords.create', [
            'prefillKeyword' => trim((string) $request->query('keyword', '')),
            'prefillTargetUrl' => trim((string) $request->query('target_url', '')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', ManagedKeyword::class);

        $validated = $request->validate([
            'keyword' => ['required', 'string', 'max:255'],
            'target_url' => ['nullable', 'string', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
            'track_desktop' => ['nullable', 'boolean'],
            'track_mobile' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'keyword.required' => 'Keyword wajib diisi.',
        ]);

        $keyword = $this->keywordService->create([
            'keyword' => $validated['keyword'],
            'target_url' => $validated['target_url'] ?? null,
            'is_active' => $request->boolean('is_active', true),
            'track_desktop' => $request->boolean('track_desktop', true),
            'track_mobile' => $request->boolean('track_mobile', true),
            'notes' => $validated['notes'] ?? null,
        ], $request->user(), $request->ip());

        return redirect()
            ->route('serp-ranking.show', $keyword)
            ->with('status', "Keyword \"{$keyword->keyword}\" berhasil ditambahkan untuk pemantauan SERP Indonesia (Rp0).");
    }

    public function show(Request $request, ManagedKeyword $managedKeyword): View
    {
        Gate::authorize('view', $managedKeyword);

        $rawTab = trim((string) $request->query('tab', 'desktop'));
        $activeTab = in_array($rawTab, ['desktop', 'mobile', 'compare'], true) ? $rawTab : 'desktop';

        $detail = $this->serpQueryService->getKeywordDetail(keyword: $managedKeyword);

        return view('manage-keywords.show', [
            'detail' => $detail,
            'activeTab' => $activeTab,
        ]);
    }

    public function edit(ManagedKeyword $managedKeyword): View
    {
        Gate::authorize('update', $managedKeyword);

        $managedKeyword->load('trackingConfigurations');

        return view('manage-keywords.edit', [
            'managedKeyword' => $managedKeyword,
        ]);
    }

    public function update(Request $request, ManagedKeyword $managedKeyword): RedirectResponse
    {
        Gate::authorize('update', $managedKeyword);

        $validated = $request->validate([
            'keyword' => ['required', 'string', 'max:255'],
            'target_url' => ['nullable', 'string', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
            'track_desktop' => ['nullable', 'boolean'],
            'track_mobile' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'keyword.required' => 'Keyword wajib diisi.',
        ]);

        $updated = $this->keywordService->update($managedKeyword, [
            'keyword' => $validated['keyword'],
            'target_url' => $validated['target_url'] ?? null,
            'is_active' => $request->boolean('is_active'),
            'track_desktop' => $request->boolean('track_desktop'),
            'track_mobile' => $request->boolean('track_mobile'),
            'notes' => $validated['notes'] ?? null,
        ], $request->user(), $request->ip());

        return redirect()
            ->route('serp-ranking.show', $updated)
            ->with('status', "Keyword \"{$updated->keyword}\" berhasil diperbarui.");
    }

    public function toggleActive(Request $request, ManagedKeyword $managedKeyword): RedirectResponse
    {
        Gate::authorize('update', $managedKeyword);

        $updated = $this->keywordService->toggleActive($managedKeyword, $request->user(), $request->ip());
        $label = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('status', "Monitoring untuk keyword \"{$updated->keyword}\" berhasil {$label}.");
    }

    public function destroy(Request $request, ManagedKeyword $managedKeyword): RedirectResponse
    {
        Gate::authorize('delete', $managedKeyword);

        $label = $managedKeyword->keyword;
        $this->keywordService->archive($managedKeyword, $request->user(), $request->ip());

        return redirect()
            ->route('serp-ranking.index')
            ->with('status', "Keyword \"{$label}\" telah dihapus dari daftar aktif. Histori observasi manual tetap tersimpan.");
    }
}
