<?php

namespace App\Http\Controllers;

use App\Enums\KeywordCategory;
use App\Enums\KeywordDataSource;
use App\Enums\PeriodPreset;
use App\Models\Article;
use App\Models\KeywordCompetitor;
use App\Models\KeywordInventoryItem;
use App\Models\KeywordPageAppearance;
use App\Models\KeywordPageComparison;
use App\Models\KeywordSerpResult;
use App\Models\KeywordSerpSnapshot;
use App\Models\User;
use App\Models\Website;
use App\Services\ActivityLogger;
use App\Services\Keywords\CompetitorProviderInterface;
use App\Services\Keywords\KeywordInventoryService;
use App\Services\Keywords\PageComparisonService;
use App\Services\Serp\SerpProviderManager;
use App\Services\Serp\SerpSnapshotService;
use App\Services\Shared\PeriodRangeService;
use App\Services\Websites\WebsiteAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class KeywordInventoryController extends Controller
{
    public function __construct(
        private readonly WebsiteAccessService $websiteAccess,
        private readonly KeywordInventoryService $inventoryService,
        private readonly CompetitorProviderInterface $competitorProvider,
        private readonly SerpProviderManager $serpProviderManager,
        private readonly SerpSnapshotService $serpSnapshotService,
        private readonly PageComparisonService $pageComparisonService,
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
            'serpConfig' => $this->serpProviderManager->configSummary(),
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

        $keywordItem->load([
            'website',
            'article',
            'competitors',
            'pageAppearances' => fn ($q) => $q->with('article:id,title,focus_keyword,normalized_url')->orderByRaw('CASE WHEN serp_position IS NULL THEN 1 ELSE 0 END ASC, serp_position ASC, gsc_impressions DESC'),
            'pageComparisons' => fn ($q) => $q->limit(10),
        ]);

        $activeTab = in_array($request->string('tab')->toString(), ['overview', 'own-pages', 'competitors', 'compare'], true)
            ? $request->string('tab')->toString()
            : 'overview';

        $serpFilter = in_array($request->string('serp_filter')->toString(), ['all', 'own', 'competitors', 'marketplace', 'directory', 'social', 'news', 'government', 'sponsored'], true)
            ? $request->string('serp_filter')->toString()
            : 'all';
        $includeMarketplaces = $request->boolean('include_marketplaces', false);

        $historyRange = $request->string('history_range')->toString() ?: '30d';
        $historyStart = match ($historyRange) {
            '7d' => now()->subDays(7),
            '3m' => now()->subMonths(3),
            '6m' => now()->subMonths(6),
            '1y' => now()->subYear(),
            'custom' => $request->filled('history_from') ? Carbon::parse($request->string('history_from')->toString())->startOfDay() : now()->subDays(30),
            default => now()->subDays(30),
        };
        $historyEnd = $historyRange === 'custom' && $request->filled('history_to')
            ? Carbon::parse($request->string('history_to')->toString())->endOfDay()
            : now();

        $serpHistory = KeywordSerpSnapshot::query()
            ->where('keyword_inventory_item_id', $keywordItem->id)
            ->where('status', 'completed')
            ->whereBetween('checked_at', [$historyStart, $historyEnd])
            ->orderBy('checked_at')
            ->get();

        $latestSnapshot = $keywordItem->latestSerpSnapshot()->with('results')->first();
        $serpResults = $latestSnapshot ? $latestSnapshot->results : collect();

        $filteredSerpResults = match ($serpFilter) {
            'own' => $serpResults->where('category', 'own_website')->where('is_sponsored', false)->values(),
            'competitors' => $serpResults->filter(static function ($row) use ($includeMarketplaces): bool {
                if ((bool) ($row->is_sponsored ?? false) || $row->category !== 'competitor') {
                    return false;
                }
                if ($includeMarketplaces) {
                    return true;
                }

                return ($row->domain_group ?? 'competitor') === 'competitor';
            })->values(),
            'marketplace', 'directory', 'social', 'news', 'government' => $serpResults
                ->where('domain_group', $serpFilter)
                ->where('is_sponsored', false)
                ->values(),
            'sponsored' => $serpResults->where('is_sponsored', true)->values(),
            default => $serpResults,
        };

        // Own pages list combines keyword_page_appearances + fallback primary linked article/page_url if no appearances recorded yet
        $ownPages = $keywordItem->pageAppearances;
        if ($ownPages->isEmpty() && ($keywordItem->article !== null || filled($keywordItem->page_url))) {
            $fallbackUrl = (string) ($keywordItem->article?->normalized_url ?: $keywordItem->page_url);
            if ($fallbackUrl !== '') {
                $fallbackAppearance = new KeywordPageAppearance([
                    'company_id' => $keywordItem->company_id,
                    'website_id' => $keywordItem->website_id,
                    'keyword_inventory_item_id' => $keywordItem->id,
                    'article_id' => $keywordItem->article_id,
                    'url' => $fallbackUrl,
                    'page_title' => $keywordItem->article?->title,
                    'page_type' => 'article',
                    'source' => 'internal',
                    'gsc_clicks' => $keywordItem->clicks,
                    'gsc_impressions' => $keywordItem->impressions,
                    'gsc_ctr' => $keywordItem->ctr,
                    'gsc_avg_position' => $keywordItem->avg_position,
                    'has_matching_focus_keyword' => filled($keywordItem->article?->focus_keyword)
                        && mb_strtolower(trim((string) $keywordItem->article->focus_keyword), 'UTF-8') === mb_strtolower(trim($keywordItem->keyword), 'UTF-8'),
                    'focus_keyword' => $keywordItem->article?->focus_keyword,
                ]);
                if ($keywordItem->article !== null) {
                    $fallbackAppearance->setRelation('article', $keywordItem->article);
                }
                $ownPages = collect([$fallbackAppearance]);
            }
        }
        $competitorCandidates = $serpResults
            ->filter(static fn ($row): bool => ! (bool) ($row->is_sponsored ?? false)
                && $row->category === 'competitor'
                && ! (bool) $row->is_ignored
                && ($includeMarketplaces || ($row->domain_group ?? 'competitor') === 'competitor'))
            ->values();

        // Also include manually recorded competitors with URLs as comparable candidates
        $manualCompetitorUrls = $keywordItem->competitors
            ->filter(static fn (KeywordCompetitor $c): bool => filled($c->competitor_url))
            ->values();

        $competitorLookup = $this->competitorProvider->fetchCompetitors($keywordItem->keyword);
        $multiPropertyComparisons = $this->inventoryService->multiPropertyComparison($request->user(), $keywordItem);
        $weeklyMovement = $this->serpSnapshotService->compareWeeklyMovement(
            item: $keywordItem,
            country: (string) ($latestSnapshot?->country ?: 'ID'),
            language: (string) ($latestSnapshot?->language ?: 'id'),
            device: (string) ($latestSnapshot?->device ?: 'desktop'),
            location: $latestSnapshot?->location,
        );

        $serpGroupCounts = [
            'all' => $serpResults->count(),
            'own' => $serpResults->where('category', 'own_website')->where('is_sponsored', false)->count(),
            'competitors' => $serpResults->filter(static fn ($row): bool => ! (bool) ($row->is_sponsored ?? false) && $row->category === 'competitor' && ($row->domain_group ?? 'competitor') === 'competitor')->count(),
            'marketplace' => $serpResults->where('domain_group', 'marketplace')->where('is_sponsored', false)->count(),
            'directory' => $serpResults->where('domain_group', 'directory')->where('is_sponsored', false)->count(),
            'social' => $serpResults->where('domain_group', 'social')->where('is_sponsored', false)->count(),
            'news' => $serpResults->where('domain_group', 'news')->where('is_sponsored', false)->count(),
            'government' => $serpResults->where('domain_group', 'government')->where('is_sponsored', false)->count(),
            'sponsored' => $serpResults->where('is_sponsored', true)->count(),
        ];

        return view('keyword-inventory.show', [
            'item' => $keywordItem,
            'activeTab' => $activeTab,
            'serpFilter' => $serpFilter,
            'includeMarketplaces' => $includeMarketplaces,
            'serpGroupCounts' => $serpGroupCounts,
            'historyRange' => $historyRange,
            'categories' => KeywordCategory::cases(),
            'competitorLookup' => $competitorLookup,
            'serpConfig' => $this->serpProviderManager->configSummary(),
            'latestSnapshot' => $latestSnapshot,
            'serpHistory' => $serpHistory,
            'serpResults' => $filteredSerpResults,
            'ownPages' => $ownPages,
            'competitorCandidates' => $competitorCandidates,
            'manualCompetitorUrls' => $manualCompetitorUrls,
            'multiPropertyComparisons' => $multiPropertyComparisons,
            'weeklyMovement' => $weeklyMovement,
            'canMutate' => $this->canMutate($request->user()),
        ]);
    }

    public function refreshSerp(Request $request, KeywordInventoryItem $keywordItem): RedirectResponse
    {
        abort_unless($this->canMutate($request->user()), 403);
        abort_unless($keywordItem->website !== null && $this->websiteAccess->canAccess($request->user(), $keywordItem->website), 403);

        $validated = $request->validate([
            'country' => ['nullable', 'string', 'max:10'],
            'language' => ['nullable', 'string', 'max:10'],
            'device' => ['nullable', Rule::in(['desktop', 'mobile'])],
        ]);

        $res = $this->serpSnapshotService->captureFromProvider(
            item: $keywordItem,
            country: (string) ($validated['country'] ?? 'ID'),
            language: (string) ($validated['language'] ?? 'id'),
            device: (string) ($validated['device'] ?? 'desktop'),
        );

        return redirect()
            ->route('keyword-inventory.show', ['keywordItem' => $keywordItem, 'tab' => 'competitors'])
            ->with($res['ok'] ? 'status' : 'error', $res['message']);
    }

    /**
     * Explicit manual SERP snapshot import when no paid SERP API provider is configured.
     */
    public function importManualSerp(Request $request, KeywordInventoryItem $keywordItem): RedirectResponse
    {
        abort_unless($this->canMutate($request->user()), 403);
        abort_unless($keywordItem->website !== null && $this->websiteAccess->canAccess($request->user(), $keywordItem->website), 403);

        $validated = $request->validate([
            'device' => ['nullable', Rule::in(['desktop', 'mobile'])],
            'country' => ['nullable', 'string', 'max:10'],
            'entries' => ['required', 'string', 'max:10000'],
        ]);

        $lines = preg_split('/\r\n|\r|\n/', trim((string) $validated['entries'])) ?: [];
        $parsedResults = [];
        $pos = 1;

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $url = $parts[0] ?? '';
            if (! preg_match('#^https?://#i', $url)) {
                continue;
            }
            $parsedResults[] = [
                'position' => $pos++,
                'url' => $url,
                'title' => $parts[1] ?? null,
                'snippet' => $parts[2] ?? null,
                'result_type' => 'organic',
            ];
            if (count($parsedResults) >= 30) {
                break;
            }
        }

        if ($parsedResults === []) {
            return back()->with('error', 'Masukkan minimal satu URL valid (format: https://domain.com/halaman | Judul Opsional).');
        }

        $snapshot = $this->serpSnapshotService->persistSnapshotResults(
            item: $keywordItem,
            providerKey: 'manual_import',
            results: $parsedResults,
            country: (string) ($validated['country'] ?? 'ID'),
            language: 'id',
            device: (string) ($validated['device'] ?? 'desktop'),
            resultsLimit: count($parsedResults),
        );

        return redirect()
            ->route('keyword-inventory.show', ['keywordItem' => $keywordItem, 'tab' => 'competitors'])
            ->with('status', "Manual SERP snapshot tersimpan ({$snapshot->own_pages_count} halaman sendiri, {$snapshot->competitors_count} kompetitor).");
    }

    public function updateSerpResult(Request $request, KeywordInventoryItem $keywordItem, KeywordSerpResult $result): RedirectResponse
    {
        abort_unless($this->canMutate($request->user()), 403);
        abort_unless((int) $result->keyword_inventory_item_id === (int) $keywordItem->id, 404);
        abort_unless($keywordItem->website !== null && $this->websiteAccess->canAccess($request->user(), $keywordItem->website), 403);

        $validated = $request->validate([
            'action' => ['required', Rule::in(['track', 'ignore', 'reset'])],
        ]);

        if ($validated['action'] === 'track') {
            $result->update(['is_tracked_competitor' => true, 'is_ignored' => false, 'category' => 'competitor']);
            $this->inventoryService->addManualCompetitor($keywordItem->website, $keywordItem, $request->user(), [
                'competitor_domain' => $result->domain,
                'competitor_url' => $result->result_url,
                'competitor_name' => $result->domain,
                'relevance_status' => 'high',
            ]);
            $msg = "Domain {$result->domain} ditandai sebagai Tracked Competitor.";
        } elseif ($validated['action'] === 'ignore') {
            $result->update(['is_ignored' => true, 'is_tracked_competitor' => false, 'category' => 'other']);
            $msg = "Domain {$result->domain} ditandai sebagai diabaikan (Ignored).";
        } else {
            $result->update(['is_ignored' => false, 'is_tracked_competitor' => false, 'category' => 'competitor']);
            $msg = "Status domain {$result->domain} dikembalikan ke normal.";
        }

        return redirect()
            ->route('keyword-inventory.show', ['keywordItem' => $keywordItem, 'tab' => 'competitors'])
            ->with('status', $msg);
    }

    public function comparePages(Request $request, KeywordInventoryItem $keywordItem): RedirectResponse
    {
        abort_unless($this->canMutate($request->user()), 403);
        abort_unless($keywordItem->website !== null && $this->websiteAccess->canAccess($request->user(), $keywordItem->website), 403);

        $validated = $request->validate([
            'own_url' => ['required', 'url', 'max:2048'],
            'competitor_urls' => ['required', 'array', 'min:1', 'max:3'],
            'competitor_urls.*' => ['required', 'url', 'max:2048'],
        ]);

        $comparison = $this->pageComparisonService->compare(
            item: $keywordItem,
            ownUrl: (string) $validated['own_url'],
            competitorUrls: array_values($validated['competitor_urls']),
            actor: $request->user(),
        );

        $this->activityLogger->log(
            action: 'keyword_inventory.pages_compared',
            actor: $request->user(),
            subject: $comparison,
            metadata: [
                'keyword' => $keywordItem->keyword,
                'own_url' => $comparison->own_url,
                'competitor_count' => count((array) $comparison->competitor_urls),
                'status' => $comparison->status,
            ],
            ipAddress: $request->ip(),
            companyId: $keywordItem->company_id ?? $keywordItem->website->company_id,
        );

        return redirect()
            ->route('keyword-inventory.compare.show', ['keywordItem' => $keywordItem, 'comparison' => $comparison])
            ->with('status', 'Perbandingan struktur & SEO halaman selesai diproses berdasarkan data crawling aktual.');
    }

    public function showComparison(Request $request, KeywordInventoryItem $keywordItem, KeywordPageComparison $comparison): View
    {
        abort_unless((int) $comparison->keyword_inventory_item_id === (int) $keywordItem->id, 404);
        abort_unless($keywordItem->website !== null && $this->websiteAccess->canAccess($request->user(), $keywordItem->website), 403);

        $previousComparisons = KeywordPageComparison::query()
            ->where('keyword_inventory_item_id', $keywordItem->id)
            ->latest()
            ->limit(10)
            ->get();

        return view('keyword-inventory.compare', [
            'item' => $keywordItem->load('website'),
            'comparison' => $comparison,
            'previousComparisons' => $previousComparisons,
            'canMutate' => $this->canMutate($request->user()),
        ]);
    }

    public function generateComparisonAi(Request $request, KeywordInventoryItem $keywordItem, KeywordPageComparison $comparison): RedirectResponse
    {
        abort_unless($this->canMutate($request->user()), 403);
        abort_unless((int) $comparison->keyword_inventory_item_id === (int) $keywordItem->id, 404);
        abort_unless($keywordItem->website !== null && $this->websiteAccess->canAccess($request->user(), $keywordItem->website), 403);

        $res = $this->pageComparisonService->generateAiAnalysis($comparison);

        return redirect()
            ->route('keyword-inventory.compare.show', ['keywordItem' => $keywordItem, 'comparison' => $comparison])
            ->with($res['ok'] ? 'status' : 'error', $res['message']);
    }

    public function exportComparison(Request $request, KeywordInventoryItem $keywordItem, KeywordPageComparison $comparison): Response
    {
        abort_unless((int) $comparison->keyword_inventory_item_id === (int) $keywordItem->id, 404);
        abort_unless($keywordItem->website !== null && $this->websiteAccess->canAccess($request->user(), $keywordItem->website), 403);

        $markdown = $this->pageComparisonService->exportMarkdown($comparison);
        $filename = 'comparison-'.Str::slug($keywordItem->keyword).'-'.$comparison->id.'.md';

        return response($markdown, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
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
