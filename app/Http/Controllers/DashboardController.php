<?php

namespace App\Http\Controllers;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Models\ManagedKeyword;
use App\Models\SerpRankSnapshot;
use App\Services\Dashboard\DashboardSummaryService;
use App\Services\Monitoring\SystemHealthService;
use App\Services\Ranking\RankingBetaSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        DashboardSummaryService $summaryService,
        SystemHealthService $healthService,
        RankingBetaSettingsService $rankingBetaSettings,
    ): View {
        $summary = $summaryService->getSummary();

        $rankingOverview = null;
        if ($rankingBetaSettings->isEnabled()) {
            $activeKeywords = ManagedKeyword::query()
                ->with(['trackingConfigurations' => static fn ($q) => $q->with('latestSnapshot')])
                ->where('is_active', true)
                ->get();

            $desktopFound = 0;
            $mobileFound = 0;
            foreach ($activeKeywords as $kw) {
                $dSnap = $kw->configurationFor(SerpDevice::Desktop)?->latestSnapshot;
                $mSnap = $kw->configurationFor(SerpDevice::Mobile)?->latestSnapshot;
                if ($dSnap?->status === SerpCheckStatus::Found) {
                    $desktopFound++;
                }
                if ($mSnap?->status === SerpCheckStatus::Found) {
                    $mobileFound++;
                }
            }

            $latestCheckedAt = SerpRankSnapshot::query()->max('checked_at');

            $rankingOverview = [
                'total_keywords' => $activeKeywords->count(),
                'desktop_found' => $desktopFound,
                'mobile_found' => $mobileFound,
                'latest_checked_at' => $latestCheckedAt ? CarbonImmutable::parse((string) $latestCheckedAt) : null,
            ];
        }

        return view('dashboard.index', [
            'user' => $request->user(),
            'gsc' => $summary['gsc'],
            'audit' => $summary['audit'],
            'system' => $summary['system'],
            'health' => $healthService->snapshot(),
            'rankingOverview' => $rankingOverview,
        ]);
    }
}
