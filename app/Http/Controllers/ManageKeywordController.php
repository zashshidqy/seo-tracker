<?php

namespace App\Http\Controllers;

use App\Models\ManagedKeyword;
use App\Services\Google\OAuth\GscConnectionService;
use App\Services\Serp\ManagedKeywordService;
use App\Services\Serp\SerpMonitorQueryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ManageKeywordController extends Controller
{
    public function __construct(
        private readonly ManagedKeywordService $keywordService,
        private readonly SerpMonitorQueryService $serpQueryService,
        private readonly GscConnectionService $gscConnectionService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', ManagedKeyword::class);

        $search = trim((string) $request->query('q', ''));
        $statusFilter = in_array((string) $request->query('status', ''), ['active', 'inactive'], true)
            ? (string) $request->query('status')
            : '';

        $query = ManagedKeyword::query()
            ->with(['article:id,title,url', 'trackingConfigurations.latestSnapshot'])
            ->orderByDesc('is_active')
            ->orderBy('keyword');

        if ($search !== '') {
            $query->where('keyword', 'like', '%'.$search.'%');
        }

        if ($statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($statusFilter === 'inactive') {
            $query->where('is_active', false);
        }

        $keywords = $query->paginate(20)->withQueryString();

        return view('manage-keywords.index', [
            'keywords' => $keywords,
            'filters' => [
                'q' => $search,
                'status' => $statusFilter,
            ],
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', ManagedKeyword::class);

        return view('manage-keywords.create');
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
            ->route('manage-keywords.show', $keyword)
            ->with('status', "Keyword \"{$keyword->keyword}\" berhasil ditambahkan untuk pemantauan Indonesia (Gratis).");
    }

    public function show(Request $request, ManagedKeyword $managedKeyword): View
    {
        Gate::authorize('view', $managedKeyword);

        $rawTab = trim((string) $request->query('tab', 'desktop'));
        $activeTab = in_array($rawTab, ['desktop', 'mobile', 'compare'], true) ? $rawTab : 'desktop';

        $detail = $this->serpQueryService->getKeywordDetail(
            keyword: $managedKeyword,
            gscConnection: $this->gscConnectionService->activeConnection(),
        );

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
            ->route('manage-keywords.show', $updated)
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
            ->route('keywords.index', ['tab' => 'manage'])
            ->with('status', "Keyword \"{$label}\" telah dihapus dari daftar aktif. Histori observasi manual tetap tersimpan di arsip database.");
    }
}
