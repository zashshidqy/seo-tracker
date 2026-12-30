<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\KeywordCompetitor;
use App\Models\KeywordInventoryItem;
use App\Models\KeywordSerpResult;
use App\Models\KeywordSerpSnapshot;
use App\Models\User;
use App\Services\Serp\SerpProviderManager;
use App\Services\Websites\WebsiteAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class CompetitorIntelligenceController extends Controller
{
    public function __construct(
        private readonly WebsiteAccessService $websiteAccess,
        private readonly SerpProviderManager $serpProviderManager,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $activeWebsite = $this->websiteAccess->resolveSelectedWebsite($request);
        $showIgnored = $request->boolean('show_ignored', false);
        $search = trim((string) $request->query('q', ''));

        $competitorRows = collect();
        $totalSnapshots = 0;

        if ($activeWebsite !== null) {
            // Find the latest completed SERP snapshot per keyword for this website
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

                    // Group per domain within this keyword snapshot so shared_keywords counts each keyword once per domain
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
            'competitors' => $competitorRows,
            'totalSnapshots' => $totalSnapshots,
            'serpConfig' => $this->serpProviderManager->configSummary(),
            'showIgnored' => $showIgnored,
            'search' => $search,
            'canMutate' => $this->canMutate($user),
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

        // Track competitor domain on the sample keyword (if not already tracked)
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
        if ($user === null) {
            return false;
        }

        return in_array($user->role, [UserRole::Admin, UserRole::SeoStaff], true);
    }
}
