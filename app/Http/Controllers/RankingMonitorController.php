<?php

namespace App\Http\Controllers;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Http\Requests\Ranking\StoreManagedKeywordRequest;
use App\Http\Requests\Ranking\UpdateManagedKeywordRequest;
use App\Models\Article;
use App\Models\ManagedKeyword;
use App\Services\Ranking\RankingMonitorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class RankingMonitorController extends Controller
{
    public function __construct(private readonly RankingMonitorService $rankingService) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', ManagedKeyword::class);

        $deviceParam = strtolower((string) $request->query('device', SerpDevice::Desktop->value));
        $activeDevice = SerpDevice::tryFrom($deviceParam) ?? SerpDevice::Desktop;
        $search = trim((string) $request->query('q', ''));

        $query = ManagedKeyword::query()
            ->with([
                'article:id,title,normalized_url,focus_keyword',
                'trackingConfigurations.latestSnapshot.bestArticle:id,title,normalized_url',
            ])
            ->where('is_active', true)
            ->orderByDesc('updated_at');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('keyword', 'like', '%'.$search.'%')
                    ->orWhere('target_url', 'like', '%'.$search.'%');
            });
        }

        $keywords = $query->paginate(20)->withQueryString();
        $keywordCollection = $keywords->getCollection();
        $gscReferences = $this->rankingService->latestGscReferences($keywordCollection);

        $rows = $keywordCollection->map(function (ManagedKeyword $keyword) use ($activeDevice, $gscReferences): array {
            $config = $keyword->configurationFor($activeDevice);
            $latestSnapshot = $config?->latestSnapshot;

            return [
                'keyword' => $keyword,
                'config' => $config,
                'snapshot' => $latestSnapshot,
                'display' => $this->rankingService->formatSnapshot($latestSnapshot),
                'gsc' => $gscReferences[$keyword->keyword_hash] ?? null,
            ];
        });

        $totalKeywords = ManagedKeyword::query()->where('is_active', true)->count();
        $summary = [
            'total' => $totalKeywords,
            'found' => 0,
            'not_found' => 0,
            'unchecked_or_failed' => 0,
        ];

        $allForDevice = ManagedKeyword::query()
            ->with(['trackingConfigurations' => fn ($q) => $q->where('device', $activeDevice->value)->with('latestSnapshot')])
            ->where('is_active', true)
            ->get();

        foreach ($allForDevice as $kw) {
            $snap = $kw->trackingConfigurations->first()?->latestSnapshot;
            if ($snap === null || $snap->status === SerpCheckStatus::Failed || $snap->status === SerpCheckStatus::IncompleteCheck) {
                $summary['unchecked_or_failed']++;
            } elseif ($snap->status === SerpCheckStatus::NotFoundWithinLimit) {
                $summary['not_found']++;
            } elseif ($snap->status === SerpCheckStatus::Found && $snap->domain_rank !== null) {
                $summary['found']++;
            } else {
                $summary['unchecked_or_failed']++;
            }
        }

        $articles = Article::publishedPosts()
            ->orderBy('title')
            ->get(['id', 'title', 'normalized_url', 'focus_keyword']);

        return view('ranking.index', [
            'keywords' => $keywords,
            'rows' => $rows,
            'activeDevice' => $activeDevice,
            'devices' => SerpDevice::all(),
            'search' => $search,
            'summary' => $summary,
            'articles' => $articles,
            'provider' => $this->rankingService->provider(),
            'canManage' => $request->user()?->can('create', ManagedKeyword::class) ?? false,
        ]);
    }

    public function store(StoreManagedKeywordRequest $request): RedirectResponse
    {
        $keyword = $this->rankingService->createKeyword(
            $request->validated(),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('ranking-monitor.index', ['device' => $request->input('device', 'desktop')])
            ->with('status', "Keyword \"{$keyword->keyword}\" berhasil ditambahkan ke Ranking Monitor (Desktop & Mobile terpisah).");
    }

    public function show(Request $request, ManagedKeyword $managedKeyword): View
    {
        Gate::authorize('view', $managedKeyword);

        $managedKeyword->load(['article', 'trackingConfigurations.latestSnapshot.bestArticle']);

        $desktopSnapshots = $managedKeyword->snapshots()
            ->with(['bestArticle:id,title,normalized_url', 'recorder:id,name'])
            ->where('device', SerpDevice::Desktop->value)
            ->latest('checked_at')
            ->limit(25)
            ->get();

        $mobileSnapshots = $managedKeyword->snapshots()
            ->with(['bestArticle:id,title,normalized_url', 'recorder:id,name'])
            ->where('device', SerpDevice::Mobile->value)
            ->latest('checked_at')
            ->limit(25)
            ->get();

        $gscReferences = $this->rankingService->latestGscReferences(collect([$managedKeyword]));

        $articles = Article::publishedPosts()
            ->orderBy('title')
            ->get(['id', 'title', 'normalized_url']);

        return view('ranking.show', [
            'keyword' => $managedKeyword,
            'desktopLatest' => $this->rankingService->formatSnapshot($desktopSnapshots->first()),
            'mobileLatest' => $this->rankingService->formatSnapshot($mobileSnapshots->first()),
            'desktopSnapshots' => $desktopSnapshots,
            'mobileSnapshots' => $mobileSnapshots,
            'gscReference' => $gscReferences[$managedKeyword->keyword_hash] ?? null,
            'articles' => $articles,
            'provider' => $this->rankingService->provider(),
            'canManage' => $request->user()?->can('update', $managedKeyword) ?? false,
            'rankingService' => $this->rankingService,
        ]);
    }

    public function update(UpdateManagedKeywordRequest $request, ManagedKeyword $managedKeyword): RedirectResponse
    {
        $updated = $this->rankingService->updateKeyword(
            $managedKeyword,
            $request->validated(),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('ranking-monitor.show', $updated)
            ->with('status', "Keyword \"{$updated->keyword}\" berhasil diperbarui.");
    }

    public function destroy(Request $request, ManagedKeyword $managedKeyword): RedirectResponse
    {
        Gate::authorize('delete', $managedKeyword);

        $label = $managedKeyword->keyword;
        $this->rankingService->deleteKeyword($managedKeyword, $request->user(), $request->ip());

        return redirect()
            ->route('ranking-monitor.index')
            ->with('status', "Keyword \"{$label}\" dinonaktifkan dari daftar pantauan (histori snapshot tetap tersimpan).");
    }

    public function check(Request $request, ManagedKeyword $managedKeyword): RedirectResponse
    {
        Gate::authorize('sync', ManagedKeyword::class);

        $device = SerpDevice::tryFrom(strtolower((string) $request->input('device', 'desktop'))) ?? SerpDevice::Desktop;
        $snapshot = $this->rankingService->runCheck($managedKeyword, $device, $request->user(), $request->ip());

        $redirectTo = $request->input('redirect') === 'show'
            ? route('ranking-monitor.show', $managedKeyword)
            : route('ranking-monitor.index', ['device' => $device->value]);

        if ($snapshot->status === SerpCheckStatus::Failed) {
            return redirect($redirectTo)
                ->with('warning', $snapshot->error_message ?: 'Pemeriksaan ranking tidak dapat diselesaikan.');
        }

        return redirect($redirectTo)
            ->with('status', "Pemeriksaan ranking {$device->label()} untuk \"{$managedKeyword->keyword}\" berhasil dicatat.");
    }
}
