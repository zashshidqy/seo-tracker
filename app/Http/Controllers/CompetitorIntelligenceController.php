<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Audit;
use App\Models\CompetitorDiscoveryRun;
use App\Models\KeywordCompetitor;
use App\Models\KeywordInventoryItem;
use App\Models\KeywordSerpResult;
use App\Models\KeywordSerpSnapshot;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteChangeLog;
use App\Services\Competitors\UnifiedCompetitorAnalysisService;
use App\Services\Discovery\AutonomousCompetitorDiscoveryService;
use App\Services\Discovery\FreeSearchDiscoveryManager;
use App\Services\Seo\NativeSeoIntelligenceService;
use App\Services\Serp\SerpProviderManager;
use App\Services\Tenancy\TenantContextService;
use App\Services\Websites\WebsiteAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use InvalidArgumentException;

class CompetitorIntelligenceController extends Controller
{
    public function __construct(
        private readonly WebsiteAccessService $websiteAccess,
        private readonly TenantContextService $tenantContext,
        private readonly SerpProviderManager $serpProviderManager,
        private readonly UnifiedCompetitorAnalysisService $competitorEngine,
        private readonly NativeSeoIntelligenceService $intelligence,
        private readonly AutonomousCompetitorDiscoveryService $discoveryService,
        private readonly FreeSearchDiscoveryManager $discoveryManager,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $activeCompany = $this->tenantContext->resolveActiveCompany($user, $request);
        $activeWebsite = $this->websiteAccess->resolveSelectedWebsite($request);
        $showIgnored = $request->boolean('show_ignored', false);
        $search = trim((string) $request->query('q', ''));
        $activeTab = (string) $request->query('tab', 'overview');
        if (! in_array($activeTab, ['overview', 'competitors', 'pages', 'keywords', 'changes', 'compare'], true)) {
            $activeTab = 'overview';
        }

        // 1. Auto-discovered & Managed Competitor Websites (Unified Engine)
        $managedCompetitors = Website::query()
            ->competitors()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->when(! $showIgnored, fn ($q) => $q->where('is_excluded', false))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('domain', 'like', "%{$search}%");
                });
            })
            ->withCount(['changeLogs'])
            ->orderByDesc('discovery_overlap_count')
            ->latest('id')
            ->get();

        $competitorIds = $managedCompetitors->where('is_excluded', false)->pluck('id')->all();

        $competitorPages = $competitorIds !== []
            ? Article::query()
                ->whereIn('website_id', $competitorIds)
                ->where('is_active', true)
                ->with(['latestAudit', 'website:id,name,domain'])
                ->latest('id')
                ->limit(60)
                ->get()
            : collect();

        $recentChanges = $competitorIds !== []
            ? WebsiteChangeLog::query()
                ->whereIn('website_id', $competitorIds)
                ->with('website:id,name,domain')
                ->latest('detected_at')
                ->limit(40)
                ->get()
            : collect();

        $seedKeywords = $activeWebsite !== null
            ? $this->discoveryService->extractSeedKeywords($activeWebsite, 12)
            : [];

        $latestDiscoveryRun = $activeWebsite !== null
            ? CompetitorDiscoveryRun::query()->where('website_id', $activeWebsite->id)->latest('id')->first()
            : null;

        // 2. SERP-Discovered Competitor Domains from real stored snapshots (backward-compatible)
        $competitorRows = collect();
        $totalSnapshots = 0;

        if ($activeWebsite !== null) {
            $latestSnapshotIds = KeywordSerpSnapshot::query()
                ->where('website_id', $activeWebsite->id)
                ->where('status', 'completed')
                ->selectRaw('MAX(id) as latest_id')
                ->groupBy('keyword_inventory_item_id')
                ->pluck('latest_id')
                ->filter()
                ->values();

            $totalSnapshots = $latestSnapshotIds->count();

            if ($latestSnapshotIds->isNotEmpty()) {
                $snapshots = KeywordSerpSnapshot::query()
                    ->whereIn('id', $latestSnapshotIds)
                    ->with(['keywordItem:id,keyword,best_own_position', 'results'])
                    ->get();

                $trackedDomains = KeywordCompetitor::query()
                    ->where('website_id', $activeWebsite->id)
                    ->pluck('competitor_domain')
                    ->map(static fn ($d): string => strtolower(trim((string) $d)))
                    ->unique()
                    ->flip();

                /** @var array<string, array<string, mixed>> $domains */
                $domains = [];

                foreach ($snapshots as $snapshot) {
                    $item = $snapshot->keywordItem;
                    if ($item === null) {
                        continue;
                    }

                    $ownBestPos = $snapshot->best_own_position !== null && (int) $snapshot->best_own_position > 0
                        ? (int) $snapshot->best_own_position
                        : null;

                    $competitorResults = $snapshot->results->where('category', 'competitor');

                    foreach ($competitorResults->groupBy(static fn (KeywordSerpResult $r): string => strtolower(trim((string) $r->domain))) as $domain => $rowsForDomain) {
                        if ($domain === '') {
                            continue;
                        }

                        $isIgnored = $rowsForDomain->every(static fn (KeywordSerpResult $r): bool => (bool) $r->is_ignored);
                        if (! $showIgnored && $isIgnored) {
                            continue;
                        }

                        if ($search !== '' && ! str_contains($domain, strtolower($search))) {
                            continue;
                        }

                        $bestCompetitorPos = (int) $rowsForDomain->min('organic_position');
                        $ranksHigher = $ownBestPos === null || $bestCompetitorPos < $ownBestPos;

                        if (! isset($domains[$domain])) {
                            $domains[$domain] = [
                                'domain' => $domain,
                                'is_tracked' => $trackedDomains->has($domain),
                                'is_ignored' => $isIgnored,
                                'shared_keywords' => 0,
                                'ranks_higher_count' => 0,
                                'own_pages_ranking' => 0,
                                'competitor_urls' => [],
                                'best_position' => $bestCompetitorPos,
                                'last_checked_at' => $snapshot->checked_at,
                                'sample_keyword_id' => $item->id,
                                'sample_keyword' => $item->keyword,
                            ];
                        }

                        $domains[$domain]['shared_keywords']++;
                        if ($ranksHigher) {
                            $domains[$domain]['ranks_higher_count']++;
                        }
                        if ($ownBestPos !== null) {
                            $domains[$domain]['own_pages_ranking']++;
                        }
                        if ($bestCompetitorPos < $domains[$domain]['best_position']) {
                            $domains[$domain]['best_position'] = $bestCompetitorPos;
                            $domains[$domain]['sample_keyword_id'] = $item->id;
                            $domains[$domain]['sample_keyword'] = $item->keyword;
                        }
                        if ($snapshot->checked_at instanceof Carbon && ($domains[$domain]['last_checked_at'] === null || $snapshot->checked_at->greaterThan($domains[$domain]['last_checked_at']))) {
                            $domains[$domain]['last_checked_at'] = $snapshot->checked_at;
                        }

                        foreach ($rowsForDomain as $r) {
                            $domains[$domain]['competitor_urls'][$r->result_url] = true;
                        }
                    }
                }

                $competitorRows = collect($domains)
                    ->map(static function (array $row): array {
                        $row['competitor_pages_count'] = count($row['competitor_urls']);
                        unset($row['competitor_urls']);

                        return $row;
                    })
                    ->sortByDesc('ranks_higher_count')
                    ->sortByDesc('shared_keywords')
                    ->values();
            }
        }

        return view('competitors.index', [
            'activeWebsite' => $activeWebsite,
            'activeTab' => $activeTab,
            'managedCompetitors' => $managedCompetitors,
            'competitorPages' => $competitorPages,
            'recentChanges' => $recentChanges,
            'seedKeywords' => $seedKeywords,
            'latestDiscoveryRun' => $latestDiscoveryRun,
            'discoveryProviders' => $this->discoveryManager->providerStatuses(),
            'competitors' => $competitorRows,
            'totalSnapshots' => $totalSnapshots,
            'serpConfig' => $this->serpProviderManager->configSummary(),
            'showIgnored' => $showIgnored,
            'search' => $search,
            'canMutate' => $this->canMutate($user),
        ]);
    }

    public function discover(Request $request): RedirectResponse
    {
        abort_unless($this->canMutate($request->user()), 403);

        $activeWebsite = $this->websiteAccess->resolveSelectedWebsite($request);
        if ($activeWebsite === null) {
            return redirect()
                ->route('competitors.index')
                ->with('error', 'Hubungkan website milik sendiri terlebih dahulu sebelum menjalankan Discover Competitors.');
        }

        $runSync = $request->input('run_mode', 'sync') === 'sync';
        $run = $this->discoveryService->triggerDiscovery(
            ownWebsite: $activeWebsite,
            actor: $request->user(),
            runSync: $runSync,
            ipAddress: $request->ip(),
        );

        if (! $runSync) {
            return redirect()
                ->route('competitors.index')
                ->with('status', 'Competitor discovery masuk antrean latar belakang (Run #'.$run->id.').');
        }

        $msg = $run->candidates_found > 0
            ? "Discovery selesai: {$run->candidates_found} domain kompetitor ditemukan dari {$run->keywords_analyzed} keyword ({$run->competitors_created} profil baru)."
            : ($run->error_message ?: 'Discovery selesai, namun belum ada kandidat kompetitor baru ditemukan dari sumber gratis saat ini.');

        return redirect()
            ->route('competitors.index', ['tab' => 'competitors'])
            ->with($run->candidates_found > 0 ? 'status' : 'error', $msg);
    }

    public function toggleExclusion(Request $request, Website $website): RedirectResponse
    {
        abort_unless($website->isCompetitor(), 404);
        abort_unless($this->canMutate($request->user()), 403);
        abort_unless($this->websiteAccess->canAccess($request->user(), $website), 403);

        $nextExcluded = ! $website->is_excluded;
        $website->update([
            'is_excluded' => $nextExcluded,
            'discovery_classification' => $nextExcluded ? 'irrelevant' : ($website->discovery_classification === 'irrelevant' ? 'possible_competitor' : $website->discovery_classification),
        ]);

        return redirect()
            ->route('competitors.index', ['tab' => 'competitors'])
            ->with('status', $nextExcluded
                ? "Domain {$website->domain} dikecualikan (Excluded)."
                : "Domain {$website->domain} diaktifkan kembali (Included).");
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canMutate($request->user()), 403);

        $activeCompany = $this->tenantContext->resolveActiveCompany($request->user(), $request);
        abort_if($activeCompany === null, 403, 'Workspace perusahaan belum aktif.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'url' => ['required', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:1000'],
            'crawl_now' => ['nullable', 'boolean'],
        ]);

        try {
            $competitor = $this->competitorEngine->createCompetitor(
                company: $activeCompany,
                actor: $request->user(),
                name: (string) $validated['name'],
                rawUrl: (string) $validated['url'],
                description: $validated['description'] ?? null,
                ipAddress: $request->ip(),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()
                ->route('competitors.index')
                ->withInput()
                ->with('error', $e->getMessage());
        }

        $extraMsg = '';
        if ($request->boolean('crawl_now')) {
            $summary = $this->competitorEngine->crawlAndAnalyzeWebsite($competitor, $request->user(), 10, true);
            $extraMsg = " Initial crawl selesai: {$summary['audited_pages']} halaman diaudit.";
        }

        return redirect()
            ->route('competitors.show', $competitor)
            ->with('status', "Kompetitor {$competitor->name} ({$competitor->domain}) berhasil ditambahkan.{$extraMsg}");
    }

    public function show(Request $request, Website $website): View
    {
        abort_unless($website->isCompetitor(), 404);
        abort_unless($this->websiteAccess->canAccess($request->user(), $website), 403);

        $activeTab = (string) $request->query('tab', 'overview');
        if (! in_array($activeTab, ['overview', 'audit', 'pages', 'keywords', 'links-schema', 'performance', 'history'], true)) {
            $activeTab = 'overview';
        }

        $company = $website->company;
        $overview = $this->intelligence->websiteOverview($company, $website);
        $deep = $this->competitorEngine->analyzeLinksSchemaAndPerformance($website);
        $topics = $this->competitorEngine->extractKeywordAndTopicIntelligence($website);

        $pages = Article::query()
            ->where('website_id', $website->id)
            ->where('is_active', true)
            ->with('latestAudit')
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (Article $a): array => [
                'article' => $a,
                'page_type_label' => NativeSeoIntelligenceService::PAGE_TYPES[$this->intelligence->classifyPageType($a)] ?? 'Other Public Pages',
            ]);

        $recentAudits = Audit::query()
            ->whereHas('article', fn ($q) => $q->where('website_id', $website->id))
            ->with('article:id,title,normalized_url')
            ->latest('id')
            ->limit(20)
            ->get();

        $changeLogs = WebsiteChangeLog::query()
            ->where('website_id', $website->id)
            ->with('article:id,title,normalized_url')
            ->latest('detected_at')
            ->limit(30)
            ->get();

        $ownWebsite = $this->websiteAccess->resolveSelectedWebsite($request);

        return view('competitors.show', [
            'website' => $website,
            'ownWebsite' => $ownWebsite,
            'activeTab' => $activeTab,
            'overview' => $overview,
            'deep' => $deep,
            'topics' => $topics,
            'pages' => $pages,
            'recentAudits' => $recentAudits,
            'changeLogs' => $changeLogs,
            'canMutate' => $this->canMutate($request->user()),
        ]);
    }

    public function update(Request $request, Website $website): RedirectResponse
    {
        abort_unless($website->isCompetitor(), 404);
        abort_unless($this->canMutate($request->user()), 403);
        abort_unless($this->websiteAccess->canAccess($request->user(), $website), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'weekly_monitoring_enabled' => ['nullable', 'boolean'],
        ]);

        $website->update([
            'name' => trim((string) $validated['name']),
            'description' => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
            'weekly_monitoring_enabled' => $request->boolean('weekly_monitoring_enabled'),
        ]);

        return redirect()
            ->route('competitors.show', $website)
            ->with('status', 'Profil kompetitor berhasil diperbarui.');
    }

    public function destroy(Request $request, Website $website): RedirectResponse
    {
        abort_unless($website->isCompetitor(), 404);
        abort_unless($this->canMutate($request->user()), 403);
        abort_unless($this->websiteAccess->canAccess($request->user(), $website), 403);

        $name = $website->name;
        $website->delete();

        return redirect()
            ->route('competitors.index')
            ->with('status', "Kompetitor {$name} berhasil dihapus dari daftar aktif.");
    }

    public function crawl(Request $request, Website $website): RedirectResponse
    {
        abort_unless($website->isCompetitor(), 404);
        abort_unless($this->canMutate($request->user()), 403);
        abort_unless($this->websiteAccess->canAccess($request->user(), $website), 403);

        $maxPages = max(1, min(20, (int) $request->input('max_pages', 10)));
        $summary = $this->competitorEngine->crawlAndAnalyzeWebsite($website, $request->user(), $maxPages, true);

        return redirect()
            ->route('competitors.show', $website)
            ->with('status', sprintf(
                'Crawl & analisis kompetitor selesai: %d halaman diaudit, %d halaman baru, %d perubahan terdeteksi.',
                $summary['audited_pages'],
                $summary['discovered_urls'],
                $summary['changes_detected'],
            ));
    }

    public function compare(Request $request, Website $website): View
    {
        abort_unless($website->isCompetitor(), 404);
        abort_unless($this->websiteAccess->canAccess($request->user(), $website), 403);

        $ownWebsites = $this->websiteAccess->accessibleWebsites($request->user(), false);
        $ownWebsite = $request->filled('own_website_id')
            ? $ownWebsites->firstWhere('id', (int) $request->query('own_website_id'))
            : $ownWebsites->first();

        $comparison = $ownWebsite !== null
            ? $this->competitorEngine->compareWebsites($ownWebsite, $website)
            : null;

        return view('competitors.compare', [
            'competitor' => $website,
            'ownWebsite' => $ownWebsite,
            'ownWebsites' => $ownWebsites,
            'comparison' => $comparison,
        ]);
    }

    public function export(Request $request, Website $website): Response
    {
        abort_unless($website->isCompetitor(), 404);
        abort_unless($this->websiteAccess->canAccess($request->user(), $website), 403);

        $ownWebsites = $this->websiteAccess->accessibleWebsites($request->user(), false);
        $ownWebsite = $request->filled('own_website_id')
            ? $ownWebsites->firstWhere('id', (int) $request->query('own_website_id'))
            : $ownWebsites->first();

        abort_if($ownWebsite === null, 422, 'Tambahkan minimal satu website milik sendiri untuk mengekspor laporan perbandingan.');

        $markdown = $this->competitorEngine->exportComparisonMarkdown($ownWebsite, $website);
        $filename = 'competitor-report-'.$ownWebsite->domain.'-vs-'.$website->domain.'-'.now()->format('Ymd').'.md';

        return response($markdown, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function toggleDomainStatus(Request $request): RedirectResponse
    {
        abort_unless($this->canMutate($request->user()), 403);

        $activeWebsite = $this->websiteAccess->resolveSelectedWebsite($request);
        abort_unless($activeWebsite !== null && $this->websiteAccess->canAccess($request->user(), $activeWebsite), 403);

        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:255'],
            'action' => ['required', 'in:track,ignore,unignore'],
            'sample_keyword_id' => ['nullable', 'integer', 'exists:keyword_inventory_items,id'],
        ]);

        $domain = strtolower(trim((string) $validated['domain']));
        $action = (string) $validated['action'];

        if ($action === 'ignore' || $action === 'unignore') {
            $ignored = $action === 'ignore';
            KeywordSerpResult::query()
                ->where('website_id', $activeWebsite->id)
                ->whereRaw('LOWER(domain) = ?', [$domain])
                ->update(['is_ignored' => $ignored]);

            return redirect()
                ->route('competitors.index')
                ->with('status', $ignored
                    ? "Domain {$domain} ditandai sebagai diabaikan (ignored)."
                    : "Domain {$domain} dikembalikan ke daftar kompetitor aktif.");
        }

        $keywordItem = ! empty($validated['sample_keyword_id'])
            ? KeywordInventoryItem::query()
                ->where('website_id', $activeWebsite->id)
                ->find((int) $validated['sample_keyword_id'])
            : KeywordInventoryItem::query()->where('website_id', $activeWebsite->id)->first();

        if ($keywordItem !== null) {
            KeywordCompetitor::query()->firstOrCreate(
                [
                    'keyword_inventory_item_id' => $keywordItem->id,
                    'competitor_domain' => $domain,
                ],
                [
                    'website_id' => $activeWebsite->id,
                    'company_id' => $activeWebsite->company_id,
                    'source' => 'serp_discovered',
                    'notes' => 'Ditandai sebagai kompetitor dari Competitor Intelligence Overview.',
                ]
            );
        }

        KeywordSerpResult::query()
            ->where('website_id', $activeWebsite->id)
            ->whereRaw('LOWER(domain) = ?', [$domain])
            ->update(['is_tracked_competitor' => true, 'is_ignored' => false]);

        return redirect()
            ->route('competitors.index')
            ->with('status', "Domain {$domain} ditambahkan ke daftar kompetitor yang dipantau.");
    }

    private function canMutate(?User $user): bool
    {
        if ($user === null || ! $user->isActive()) {
            return false;
        }

        if ($user->isMasterAdmin() || $user->isCompanyAdmin()) {
            return true;
        }

        return in_array($user->role, [UserRole::Admin, UserRole::SeoStaff], true);
    }
}
