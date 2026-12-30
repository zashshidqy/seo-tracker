<?php

namespace App\Http\Controllers;

use App\Enums\KeywordCategory;
use App\Enums\KeywordDataSource;
use App\Enums\PeriodPreset;
use App\Models\Article;
use App\Models\KeywordCompetitor;
use App\Models\KeywordInventoryItem;
use App\Models\User;
use App\Models\Website;
use App\Services\ActivityLogger;
use App\Services\Keywords\CompetitorProviderInterface;
use App\Services\Keywords\KeywordInventoryService;
use App\Services\Shared\PeriodRangeService;
use App\Services\Websites\WebsiteAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class KeywordInventoryController extends Controller
{
    public function __construct(
        private readonly WebsiteAccessService $websiteAccess,
        private readonly KeywordInventoryService $inventoryService,
        private readonly CompetitorProviderInterface $competitorProvider,
        private readonly PeriodRangeService $periodRangeService,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $websites = $this->websiteAccess->accessibleWebsites($user);
        $selectedWebsite = $this->websiteAccess->resolveSelectedWebsite($request);

        $q = trim((string) $request->query('q', ''));
        $category = trim((string) $request->query('category', ''));
        $status = trim((string) $request->query('status', ''));
        $source = trim((string) $request->query('source', ''));
        $articleId = (int) $request->query('article_id', 0);
        $rawPeriod = trim((string) $request->query('period', ''));
        $rawStart = trim((string) $request->query('start_date', ''));
        $rawEnd = trim((string) $request->query('end_date', ''));
        $sort = (string) $request->query('sort', 'impressions');
        $dir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $allowedSorts = ['clicks', 'impressions', 'ctr', 'avg_position', 'keyword', 'updated_at'];
        if (! in_array($sort, $allowedSorts, true)) {
            $sort = 'impressions';
        }

        $activePeriodRange = null;
        $periodStart = '';
        $periodEnd = '';
        $periodError = null;

        if ($rawPeriod !== '' || $rawStart !== '' || $rawEnd !== '') {
            $resolved = $this->periodRangeService->resolve(
                rawPeriod: $rawPeriod !== '' ? $rawPeriod : 'custom',
                rawStartDate: $rawStart !== '' ? $rawStart : null,
                rawEndDate: $rawEnd !== '' ? $rawEnd : null,
                timezone: (string) config('app.timezone', 'Asia/Jakarta'),
            );
            $activePeriodRange = $resolved;
            if ($resolved->isValid) {
                $periodStart = $resolved->startDate;
                $periodEnd = $resolved->endDate;
            } else {
                $periodError = $resolved->error;
            }
        }

        $items = null;
        $websiteArticles = collect();
        $overview = [
            'total' => 0,
            'with_clicks' => 0,
            'with_impressions' => 0,
            'rising' => 0,
            'declining' => 0,
            'without_fresh_data' => 0,
        ];

        if ($selectedWebsite !== null) {
            $overview = $this->inventoryService->overviewStats($selectedWebsite);

            $query = KeywordInventoryItem::query()
                ->with(['website:id,name,domain', 'article:id,title,normalized_url'])
                ->where('website_id', $selectedWebsite->id)
                ->when($q !== '', fn ($builder) => $builder->where(function ($sub) use ($q): void {
                    $sub->where('keyword', 'like', "%{$q}%")
                        ->orWhere('page_url', 'like', "%{$q}%");
                }))
                ->when(in_array($category, KeywordCategory::values(), true), fn ($builder) => $builder->where('category', $category))
                ->when(in_array($status, ['active', 'monitoring', 'paused', 'archived'], true), fn ($builder) => $builder->where('status', $status))
                ->when(in_array($source, KeywordDataSource::values(), true), fn ($builder) => $builder->where('data_source', $source))
                ->when($articleId > 0, fn ($builder) => $builder->where('article_id', $articleId))
                ->when($periodStart !== '', fn ($builder) => $builder->where(function ($sub) use ($periodStart): void {
                    $sub->whereDate('period_end', '>=', $periodStart)->orWhereNull('period_end');
                }))
                ->when($periodEnd !== '', fn ($builder) => $builder->where(function ($sub) use ($periodEnd): void {
                    $sub->whereDate('period_start', '<=', $periodEnd)->orWhereNull('period_start');
                }));

            $items = $query
                ->orderByRaw("CASE WHEN {$sort} IS NULL THEN 1 ELSE 0 END ASC")
                ->orderBy($sort, $dir)
                ->paginate(20)
                ->withQueryString();

            $websiteArticles = Article::query()
                ->where('website_id', $selectedWebsite->id)
                ->where('is_active', true)
                ->orderBy('title')
                ->limit(100)
                ->get(['id', 'title', 'normalized_url']);
        }

        return view('keyword-inventory.index', [
            'websites' => $websites,
            'selectedWebsite' => $selectedWebsite,
            'items' => $items,
            'overview' => $overview,
            'websiteArticles' => $websiteArticles,
            'categories' => KeywordCategory::cases(),
            'sources' => KeywordDataSource::cases(),
            'periodPresets' => PeriodPreset::cases(),
            'activePeriodRange' => $activePeriodRange,
            'periodError' => $periodError,
            'canMutate' => $this->canMutate($user),
            'filters' => [
                'q' => $q,
                'category' => $category,
                'status' => $status,
                'source' => $source,
                'article_id' => $articleId,
                'period' => $rawPeriod,
                'start_date' => $rawStart !== '' ? $rawStart : $periodStart,
                'end_date' => $rawEnd !== '' ? $rawEnd : $periodEnd,
                'sort' => $sort,
                'dir' => $dir,
            ],
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $selectedWebsite = $this->websiteAccess->resolveSelectedWebsite($request);
        if ($selectedWebsite === null) {
            return response()->json(['data' => [], 'total' => 0]);
        }

        $q = trim((string) $request->query('q', ''));
        $results = KeywordInventoryItem::query()
            ->where('website_id', $selectedWebsite->id)
            ->when($q !== '', fn ($builder) => $builder->where('keyword', 'like', "%{$q}%"))
            ->orderByDesc('impressions')
            ->limit(20)
            ->get(['id', 'keyword', 'category', 'data_source', 'clicks', 'impressions', 'avg_position']);

        return response()->json([
            'website_id' => $selectedWebsite->id,
            'data' => $results->map(static fn (KeywordInventoryItem $item): array => [
                'id' => $item->id,
                'keyword' => $item->keyword,
                'category' => $item->category?->label(),
                'source' => $item->data_source?->label(),
                'clicks' => $item->clicks,
                'impressions' => $item->impressions,
                'avg_position' => $item->avg_position,
                'url' => route('keyword-inventory.show', $item),
            ])->all(),
            'total' => $results->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canMutate($request->user()), 403);

        $validated = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'keyword' => ['required', 'string', 'max:255'],
            'category' => ['nullable', Rule::in(KeywordCategory::values())],
            'article_id' => ['nullable', 'integer', 'exists:articles,id'],
            'page_url' => ['nullable', 'url', 'max:2048'],
            'status' => ['nullable', Rule::in(['active', 'monitoring', 'paused', 'archived'])],
        ]);

        $website = Website::query()->findOrFail((int) $validated['website_id']);
        abort_unless($this->websiteAccess->canAccess($request->user(), $website), 403);

        $item = $this->inventoryService->addManualKeyword($website, $request->user(), $validated);

        $this->activityLogger->log(
            action: 'keyword_inventory.created',
            actor: $request->user(),
            subject: $item,
            metadata: ['website_id' => $website->id, 'source' => $item->data_source->value],
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('keyword-inventory.index', ['website_id' => $website->id])
            ->with('status', "Keyword \"{$item->keyword}\" berhasil ditambahkan ke Keyword Inventory {$website->name}.");
    }

    public function sync(Request $request): RedirectResponse
    {
        abort_unless($this->canMutate($request->user()), 403);

        $validated = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
        ]);

        $website = Website::query()->findOrFail((int) $validated['website_id']);
        abort_unless($this->websiteAccess->canAccess($request->user(), $website), 403);

        $summary = $this->inventoryService->syncForWebsite($website, $request->user());

        $this->activityLogger->log(
            action: 'keyword_inventory.synced',
            actor: $request->user(),
            subject: $website,
            metadata: $summary,
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('keyword-inventory.index', ['website_id' => $website->id])
            ->with('status', "Sinkronisasi Keyword Inventory selesai: {$summary['synced_gsc']} keyword dari GSC dan {$summary['synced_internal']} keyword dari analisis internal.");
    }

    public function show(Request $request, KeywordInventoryItem $keywordItem): View
    {
        $website = $keywordItem->website;
        abort_unless($website !== null && $this->websiteAccess->canAccess($request->user(), $website), 403);

        $keywordItem->load(['website', 'article', 'competitors']);
        $competitorLookup = $this->competitorProvider->fetchCompetitors($keywordItem->keyword);
        $multiPropertyComparisons = $this->inventoryService->multiPropertyComparison($request->user(), $keywordItem);

        return view('keyword-inventory.show', [
            'item' => $keywordItem,
            'categories' => KeywordCategory::cases(),
            'competitorLookup' => $competitorLookup,
            'multiPropertyComparisons' => $multiPropertyComparisons,
            'canMutate' => $this->canMutate($request->user()),
        ]);
    }

    public function update(Request $request, KeywordInventoryItem $keywordItem): RedirectResponse
    {
        abort_unless($this->canMutate($request->user()), 403);

        $website = $keywordItem->website;
        abort_unless($website !== null && $this->websiteAccess->canAccess($request->user(), $website), 403);

        $validated = $request->validate([
            'category' => ['required', Rule::in(KeywordCategory::values())],
            'status' => ['required', Rule::in(['active', 'monitoring', 'paused', 'archived'])],
            'page_url' => ['nullable', 'url', 'max:2048'],
        ]);

        $keywordItem->update([
            'category' => KeywordCategory::from((string) $validated['category']),
            'status' => (string) $validated['status'],
            'page_url' => $validated['page_url'] ?? $keywordItem->page_url,
        ]);

        return redirect()
            ->route('keyword-inventory.show', $keywordItem)
            ->with('status', 'Kategori dan status keyword berhasil diperbarui.');
    }

    public function storeCompetitor(Request $request, KeywordInventoryItem $keywordItem): RedirectResponse
    {
        abort_unless($this->canMutate($request->user()), 403);

        $website = $keywordItem->website;
        abort_unless($website !== null && $this->websiteAccess->canAccess($request->user(), $website), 403);

        $validated = $request->validate([
            'competitor_domain' => ['required', 'string', 'max:255'],
            'competitor_name' => ['nullable', 'string', 'max:160'],
            'relevance_status' => ['nullable', Rule::in(['high', 'medium', 'low', 'monitoring'])],
            'competitor_url' => ['nullable', 'url', 'max:2048'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->inventoryService->addManualCompetitor($website, $keywordItem, $request->user(), $validated);

        return redirect()
            ->route('keyword-inventory.show', $keywordItem)
            ->with('status', 'Domain kompetitor manual berhasil dicatat.');
    }

    public function updateCompetitor(Request $request, KeywordInventoryItem $keywordItem, KeywordCompetitor $competitor): RedirectResponse
    {
        abort_unless($this->canMutate($request->user()), 403);
        abort_unless((int) $competitor->keyword_inventory_item_id === (int) $keywordItem->id, 404);
        abort_unless($keywordItem->website !== null && $this->websiteAccess->canAccess($request->user(), $keywordItem->website), 403);

        $validated = $request->validate([
            'competitor_domain' => ['required', 'string', 'max:255'],
            'competitor_name' => ['nullable', 'string', 'max:160'],
            'relevance_status' => ['nullable', Rule::in(['high', 'medium', 'low', 'monitoring'])],
            'competitor_url' => ['nullable', 'url', 'max:2048'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->inventoryService->updateManualCompetitor($competitor, $validated);

        return redirect()
            ->route('keyword-inventory.show', $keywordItem)
            ->with('status', 'Catatan kompetitor manual berhasil diperbarui.');
    }

    public function destroyCompetitor(Request $request, KeywordInventoryItem $keywordItem, KeywordCompetitor $competitor): RedirectResponse
    {
        abort_unless($this->canMutate($request->user()), 403);
        abort_unless((int) $competitor->keyword_inventory_item_id === (int) $keywordItem->id, 404);
        abort_unless($keywordItem->website !== null && $this->websiteAccess->canAccess($request->user(), $keywordItem->website), 403);

        $competitor->delete();

        return redirect()
            ->route('keyword-inventory.show', $keywordItem)
            ->with('status', 'Catatan kompetitor berhasil dihapus.');
    }

    private function canMutate(?User $user): bool
    {
        if ($user === null || ! $user->isActive()) {
            return false;
        }

        if ($user->isMasterAdmin() || $user->isCompanyAdmin()) {
            return true;
        }

        return ! $user->isManagement() && ! $user->isViewer();
    }
}
