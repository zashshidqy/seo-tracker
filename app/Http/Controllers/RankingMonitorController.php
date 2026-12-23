<?php

namespace App\Http\Controllers;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Http\Requests\Ranking\StoreManagedKeywordRequest;
use App\Http\Requests\Ranking\UpdateManagedKeywordRequest;
use App\Models\Article;
use App\Models\ManagedKeyword;
use App\Services\Ranking\RankingMonitorService;
use App\Services\Shared\PeriodRangeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RankingMonitorController extends Controller
{
    public function __construct(
        private readonly RankingMonitorService $rankingService,
        private readonly PeriodRangeService $periodRangeService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', ManagedKeyword::class);

        $deviceParam = strtolower((string) $request->query('device', SerpDevice::Desktop->value));
        $activeDevice = SerpDevice::tryFrom($deviceParam) ?? SerpDevice::Desktop;
        $search = trim((string) $request->query('q', ''));
        $filterArticleId = (int) $request->query('article_id', 0);

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $periodRange = $this->periodRangeService->resolve(
            rawPeriod: is_string($request->query('period')) ? $request->query('period') : null,
            rawStartDate: trim((string) $request->query('start_date', '')),
            rawEndDate: trim((string) $request->query('end_date', '')),
            timezone: $timezone,
            maxHistoryMonths: null,
        );

        $periodStart = $periodRange->isValid ? $periodRange->startOfDay() : null;
        $periodEnd = $periodRange->isValid ? $periodRange->endOfDay() : null;

        $selectedArticle = $filterArticleId > 0
            ? Article::publishedPosts()->find($filterArticleId, ['id', 'title', 'url', 'normalized_url', 'focus_keyword', 'focus_keyword_source'])
            : null;

        $query = ManagedKeyword::query()
            ->with([
                'article:id,title,normalized_url,focus_keyword,focus_keyword_source',
                'snapshots' => static function ($q) use ($activeDevice, $periodStart, $periodEnd): void {
                    $q->where('device', $activeDevice->value)
                        ->when($periodStart !== null, static fn ($sq) => $sq->where('checked_at', '>=', $periodStart))
                        ->when($periodEnd !== null, static fn ($sq) => $sq->where('checked_at', '<=', $periodEnd))
                        ->latest('checked_at')
                        ->limit(10);
                },
            ])
            ->where('is_active', true)
            ->orderByDesc('updated_at');

        if ($selectedArticle !== null) {
            $query->where('article_id', $selectedArticle->id);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('keyword', 'like', '%'.$search.'%')
                    ->orWhere('target_url', 'like', '%'.$search.'%')
                    ->orWhereHas('article', static function ($aq) use ($search): void {
                        $aq->where('title', 'like', '%'.$search.'%')
                            ->orWhere('normalized_url', 'like', '%'.$search.'%');
                    });
            });
        }

        $keywords = $query->paginate(20)->withQueryString();
        $keywordCollection = $keywords->getCollection();
        $gscReferences = $this->rankingService->latestGscReferences($keywordCollection);

        $rows = $keywordCollection->map(function (ManagedKeyword $keyword) use ($gscReferences): array {
            $periodSnapshots = $keyword->snapshots->values();
            $latestSnapshot = $periodSnapshots->first();
            $validHistory = $periodSnapshots->filter(static fn ($s): bool => $s->status === SerpCheckStatus::Found)->values();
            $delta = $this->rankingService->computeDelta(
                $validHistory->get(0),
                $validHistory->get(1)
            );

            return [
                'keyword' => $keyword,
                'snapshot' => $latestSnapshot,
                'display' => $this->rankingService->formatSnapshot($latestSnapshot),
                'delta' => $delta,
                'gsc' => $gscReferences[$keyword->keyword_hash] ?? null,
            ];
        });

        $allForDevice = ManagedKeyword::query()
            ->with([
                'snapshots' => static function ($q) use ($activeDevice, $periodStart, $periodEnd): void {
                    $q->where('device', $activeDevice->value)
                        ->when($periodStart !== null, static fn ($sq) => $sq->where('checked_at', '>=', $periodStart))
                        ->when($periodEnd !== null, static fn ($sq) => $sq->where('checked_at', '<=', $periodEnd))
                        ->latest('checked_at')
                        ->limit(1);
                },
            ])
            ->where('is_active', true)
            ->when($selectedArticle !== null, static fn ($q) => $q->where('article_id', $selectedArticle->id))
            ->get();

        $summary = [
            'total' => $allForDevice->count(),
            'found' => 0,
            'not_found' => 0,
            'unchecked_or_failed' => 0,
        ];

        $latestCheckedAt = null;
        foreach ($allForDevice as $kw) {
            $snap = $kw->snapshots->first();
            if ($snap?->checked_at !== null && ($latestCheckedAt === null || $snap->checked_at->greaterThan($latestCheckedAt))) {
                $latestCheckedAt = $snap->checked_at;
            }
            $formatted = $this->rankingService->formatSnapshot($snap);
            if ($formatted['state'] === 'found') {
                $summary['found']++;
            } elseif ($formatted['state'] === 'not_found') {
                $summary['not_found']++;
            } else {
                $summary['unchecked_or_failed']++;
            }
        }

        $oldArticleId = (int) old('article_id', $selectedArticle?->id ?? 0);
        $checkerArticle = $oldArticleId > 0
            ? ($selectedArticle?->id === $oldArticleId
                ? $selectedArticle
                : Article::publishedPosts()->find($oldArticleId, ['id', 'title', 'url', 'normalized_url', 'focus_keyword', 'focus_keyword_source']))
            : null;

        $articleKeywords = $checkerArticle !== null
            ? ManagedKeyword::query()
                ->where('is_active', true)
                ->where('article_id', $checkerArticle->id)
                ->orderBy('keyword')
                ->get(['id', 'keyword'])
            : collect();

        return view('ranking.index', [
            'keywords' => $keywords,
            'rows' => $rows,
            'periodRange' => $periodRange,
            'latestDataDate' => $latestCheckedAt?->timezone($timezone)->format('d M Y, H:i'),
            'activeDevice' => $activeDevice,
            'devices' => SerpDevice::all(),
            'search' => $search,
            'summary' => $summary,
            'selectedArticle' => $selectedArticle,
            'checkerArticle' => $checkerArticle,
            'articleKeywords' => $articleKeywords,
            'provider' => $this->rankingService->provider(),
            'canManage' => $request->user()?->can('create', ManagedKeyword::class) ?? false,
        ]);
    }

    /**
     * Article-first ranking check: select published article + Yoast/manual keyword -> check Desktop &/or Mobile.
     */
    public function checkArticle(Request $request): RedirectResponse
    {
        Gate::authorize('sync', ManagedKeyword::class);

        $validated = $request->validate([
            'article_id' => [
                'required',
                'integer',
                Rule::exists('articles', 'id')
                    ->where('is_active', true)
                    ->where('wp_post_type', 'post')
                    ->where('wp_post_status', 'publish'),
            ],
            'keyword' => ['required', 'string', 'min:2', 'max:255'],
            'device_scope' => ['nullable', Rule::in(['both', 'desktop', 'mobile'])],
        ]);

        $article = Article::publishedPosts()->findOrFail((int) $validated['article_id']);
        $managedKeyword = $this->rankingService->findOrCreateKeywordForArticle(
            $article,
            (string) $validated['keyword'],
            $request->user(),
            $request->ip()
        );

        $scope = (string) ($validated['device_scope'] ?? 'both');
        $devicesToCheck = match ($scope) {
            'desktop' => [SerpDevice::Desktop],
            'mobile' => [SerpDevice::Mobile],
            default => [SerpDevice::Desktop, SerpDevice::Mobile],
        };

        $snapshots = [];
        foreach ($devicesToCheck as $device) {
            $snapshots[] = $this->rankingService->runCheck(
                $managedKeyword,
                $device,
                $request->user(),
                $request->ip()
            );
        }

        $allFailed = collect($snapshots)->every(static fn ($snap): bool => $snap->status === SerpCheckStatus::Failed);
        $firstError = $snapshots[0]->error_message ?? null;

        if ($allFailed) {
            return redirect()
                ->route('ranking-monitor.show', $managedKeyword)
                ->with('warning', $firstError ?: 'Pemeriksaan ranking tidak dapat diselesaikan karena provider belum tersedia.');
        }

        return redirect()
            ->route('ranking-monitor.show', $managedKeyword)
            ->with('status', "Pemeriksaan ranking organik untuk \"{$managedKeyword->keyword}\" pada artikel \"{$article->title}\" selesai dicatat.");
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

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $periodRange = $this->periodRangeService->resolve(
            rawPeriod: is_string($request->query('period')) ? $request->query('period') : null,
            rawStartDate: trim((string) $request->query('start_date', '')),
            rawEndDate: trim((string) $request->query('end_date', '')),
            timezone: $timezone,
            maxHistoryMonths: null,
        );

        $periodStart = $periodRange->isValid ? $periodRange->startOfDay() : null;
        $periodEnd = $periodRange->isValid ? $periodRange->endOfDay() : null;

        $managedKeyword->load(['article', 'trackingConfigurations.latestSnapshot.bestArticle']);

        $desktopSnapshots = $managedKeyword->snapshots()
            ->with(['bestArticle:id,title,normalized_url', 'recorder:id,name'])
            ->where('device', SerpDevice::Desktop->value)
            ->when($periodStart !== null, static fn ($q) => $q->where('checked_at', '>=', $periodStart))
            ->when($periodEnd !== null, static fn ($q) => $q->where('checked_at', '<=', $periodEnd))
            ->latest('checked_at')
            ->limit(50)
            ->get();

        $mobileSnapshots = $managedKeyword->snapshots()
            ->with(['bestArticle:id,title,normalized_url', 'recorder:id,name'])
            ->where('device', SerpDevice::Mobile->value)
            ->when($periodStart !== null, static fn ($q) => $q->where('checked_at', '>=', $periodStart))
            ->when($periodEnd !== null, static fn ($q) => $q->where('checked_at', '<=', $periodEnd))
            ->latest('checked_at')
            ->limit(50)
            ->get();

        // Strictly scope displayed latest Desktop/Mobile cards to the selected period (never mixing older period snapshots!).
        $latestDesktopInPeriod = $desktopSnapshots->first();
        $latestMobileInPeriod = $mobileSnapshots->first();

        $desktopValid = $desktopSnapshots->filter(static fn ($s): bool => $s->status === SerpCheckStatus::Found)->values();
        $mobileValid = $mobileSnapshots->filter(static fn ($s): bool => $s->status === SerpCheckStatus::Found)->values();

        $gscReferences = $this->rankingService->latestGscReferences(collect([$managedKeyword]));

        $siblingKeywords = $managedKeyword->article_id !== null
            ? ManagedKeyword::query()
                ->where('is_active', true)
                ->where('article_id', $managedKeyword->article_id)
                ->whereKeyNot($managedKeyword->id)
                ->orderBy('keyword')
                ->get(['id', 'keyword'])
            : collect();

        $latestCheckedAt = collect([$latestDesktopInPeriod?->checked_at, $latestMobileInPeriod?->checked_at])
            ->filter()
            ->sortDesc()
            ->first();

        return view('ranking.show', [
            'keyword' => $managedKeyword,
            'periodRange' => $periodRange,
            'latestDataDate' => $latestCheckedAt?->timezone($timezone)->format('d M Y, H:i'),
            'desktopLatest' => $this->rankingService->formatSnapshot($latestDesktopInPeriod),
            'mobileLatest' => $this->rankingService->formatSnapshot($latestMobileInPeriod),
            'desktopDelta' => $this->rankingService->computeDelta($desktopValid->get(0), $desktopValid->get(1)),
            'mobileDelta' => $this->rankingService->computeDelta($mobileValid->get(0), $mobileValid->get(1)),
            'desktopSnapshots' => $desktopSnapshots,
            'mobileSnapshots' => $mobileSnapshots,
            'historyChart' => $this->rankingService->buildHistoryChartData($desktopSnapshots, $mobileSnapshots),
            'siblingKeywords' => $siblingKeywords,
            'gscReference' => $gscReferences[$managedKeyword->keyword_hash] ?? null,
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
