<?php

namespace App\Services\Ai;

use App\Enums\AiAnalysisStatus;
use App\Models\AiDailyQuota;
use App\Models\AiSeoAnalysis;
use App\Models\AiUserQuotaOverride;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class AiUsageService
{
    public function __construct(
        private readonly AiConfigurationService $configService,
        private readonly AiQuotaService $quotaService,
    ) {}

    /**
     * Build User AI Usage & Credits Dashboard strictly scoped to `$user`.
     *
     * @return array<string, mixed>
     */
    public function getUserDashboard(User $user): array
    {
        $settings = $this->configService->settings();
        $daily = $this->quotaService->getUserDailySummary($user);

        $lifetimeAnalyses = AiSeoAnalysis::query()->where('user_id', $user->id);

        $providerSuccessCount = (clone $lifetimeAnalyses)
            ->where('status', AiAnalysisStatus::Completed->value)
            ->where('from_cache', false)
            ->count();

        $providerFailedCount = (clone $lifetimeAnalyses)
            ->whereIn('status', [AiAnalysisStatus::Failed->value, AiAnalysisStatus::RateLimited->value])
            ->count();

        $rateLimitedCount = (clone $lifetimeAnalyses)
            ->where('status', AiAnalysisStatus::RateLimited->value)
            ->count();

        $cacheHitTotal = (clone $lifetimeAnalyses)
            ->where('status', AiAnalysisStatus::Completed->value)
            ->where('from_cache', true)
            ->count();

        $lifetimeInputTokens = (int) ((clone $lifetimeAnalyses)
            ->where('from_cache', false)
            ->sum('input_tokens'));

        $lifetimeOutputTokens = (int) ((clone $lifetimeAnalyses)
            ->where('from_cache', false)
            ->sum('output_tokens'));

        $lastProviderRequestAt = (clone $lifetimeAnalyses)
            ->where('from_cache', false)
            ->latest('id')
            ->value('created_at');

        /** @var LengthAwarePaginator<int, AiSeoAnalysis> $history */
        $history = AiSeoAnalysis::query()
            ->with('article:id,title,url')
            ->where('user_id', $user->id)
            ->latest('id')
            ->paginate(15);

        return [
            'settings' => $settings,
            'readiness' => $this->configService->readinessState(),
            'daily' => $daily,
            'provider_usage' => [
                'provider' => 'Google Gemini API',
                'model' => $settings['model'],
                'api_success_count' => $providerSuccessCount,
                'api_failed_count' => $providerFailedCount,
                'rate_limited_count' => $rateLimitedCount,
                'cache_hit_count' => $cacheHitTotal,
                'input_tokens' => $lifetimeInputTokens,
                'output_tokens' => $lifetimeOutputTokens,
                'total_tokens' => $lifetimeInputTokens + $lifetimeOutputTokens,
                'last_request_at' => $lastProviderRequestAt ? CarbonImmutable::parse($lastProviderRequestAt) : null,
                'ai_studio_url' => 'https://aistudio.google.com/',
                'rate_limit_url' => 'https://aistudio.google.com/rate-limit',
            ],
            'history' => $history,
        ];
    }

    /**
     * Build Admin AI Usage & Quota Governance Dashboard across all internal users.
     *
     * @return array<string, mixed>
     */
    public function getAdminDashboard(): array
    {
        $settings = $this->configService->settings();
        $today = $this->quotaService->todayDateString();
        $tz = $settings['timezone'];

        $totalSuccess = AiSeoAnalysis::query()
            ->where('status', AiAnalysisStatus::Completed->value)
            ->where('from_cache', false)
            ->count();

        $totalCacheHits = AiSeoAnalysis::query()
            ->where('status', AiAnalysisStatus::Completed->value)
            ->where('from_cache', true)
            ->count();

        $totalFailed = AiSeoAnalysis::query()
            ->whereIn('status', [AiAnalysisStatus::Failed->value, AiAnalysisStatus::RateLimited->value])
            ->count();

        $totalRateLimited = AiSeoAnalysis::query()
            ->where('status', AiAnalysisStatus::RateLimited->value)
            ->count();

        $totalInputTokens = (int) AiSeoAnalysis::query()
            ->where('from_cache', false)
            ->sum('input_tokens');

        $totalOutputTokens = (int) AiSeoAnalysis::query()
            ->where('from_cache', false)
            ->sum('output_tokens');

        $lastRequestAt = AiSeoAnalysis::query()
            ->where('from_cache', false)
            ->latest('id')
            ->value('created_at');

        $modelsUsed = AiSeoAnalysis::query()
            ->select('model')
            ->distinct()
            ->pluck('model')
            ->filter()
            ->values()
            ->all();

        // Per-user usage breakdown (today + lifetime + override)
        $overrides = AiUserQuotaOverride::query()->get()->keyBy('user_id');
        $todayQuotas = AiDailyQuota::query()->where('usage_date', $today)->get()->keyBy('user_id');

        $perUserStats = AiSeoAnalysis::query()
            ->selectRaw('user_id, SUM(CASE WHEN status = ? AND from_cache = 0 THEN 1 ELSE 0 END) as success_count, SUM(CASE WHEN from_cache = 1 THEN 1 ELSE 0 END) as cache_hits, SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as failed_count, COALESCE(SUM(CASE WHEN from_cache = 0 THEN input_tokens ELSE 0 END), 0) as input_tokens, COALESCE(SUM(CASE WHEN from_cache = 0 THEN output_tokens ELSE 0 END), 0) as output_tokens', [
                AiAnalysisStatus::Completed->value,
                AiAnalysisStatus::Failed->value,
                AiAnalysisStatus::RateLimited->value,
            ])
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        /** @var Collection<int, array<string, mixed>> $usersBreakdown */
        $usersBreakdown = User::query()
            ->orderBy('name')
            ->get()
            ->map(function (User $user) use ($overrides, $todayQuotas, $perUserStats, $settings): array {
                $override = $overrides->get($user->id);
                $todayRow = $todayQuotas->get($user->id);
                $stats = $perUserStats->get($user->id);
                $effectiveLimit = $override !== null
                    ? (int) $override->daily_credit_limit
                    : $settings['default_daily_credits'];

                $usedToday = (int) ($todayRow?->used_credits ?? 0);

                return [
                    'user' => $user,
                    'daily_limit' => $effectiveLimit,
                    'has_override' => $override !== null,
                    'used_today' => $usedToday,
                    'remaining_today' => max(0, $effectiveLimit - $usedToday),
                    'lifetime_success' => (int) ($stats->success_count ?? 0),
                    'lifetime_cache_hits' => (int) ($stats->cache_hits ?? 0),
                    'lifetime_failed' => (int) ($stats->failed_count ?? 0),
                    'input_tokens' => (int) ($stats->input_tokens ?? 0),
                    'output_tokens' => (int) ($stats->output_tokens ?? 0),
                ];
            });

        // Daily usage trend for last 14 days (Asia/Jakarta)
        $startDate = CarbonImmutable::now($tz)->subDays(13)->toDateString();
        $dailyRows = AiDailyQuota::query()
            ->where('usage_date', '>=', $startDate)
            ->orderBy('usage_date')
            ->get()
            ->groupBy(static fn (AiDailyQuota $row): string => $row->usage_date?->toDateString() ?? '');

        $dailyChart = [
            'labels' => [],
            'used_credits' => [],
            'cache_hits' => [],
            'failed_requests' => [],
        ];

        foreach ($dailyRows as $date => $group) {
            if ($date === '') {
                continue;
            }
            $dailyChart['labels'][] = $date;
            $dailyChart['used_credits'][] = (int) $group->sum('used_credits');
            $dailyChart['cache_hits'][] = (int) $group->sum('cache_hits');
            $dailyChart['failed_requests'][] = (int) $group->sum('failed_requests');
        }

        $recentAnalyses = AiSeoAnalysis::query()
            ->with(['user:id,name,role', 'article:id,title,url'])
            ->latest('id')
            ->paginate(20);

        return [
            'settings' => $settings,
            'readiness' => $this->configService->readinessState(),
            'totals' => [
                'success_analyses' => $totalSuccess,
                'cache_hits' => $totalCacheHits,
                'failed_requests' => $totalFailed,
                'rate_limited_requests' => $totalRateLimited,
                'input_tokens' => $totalInputTokens,
                'output_tokens' => $totalOutputTokens,
                'total_tokens' => $totalInputTokens + $totalOutputTokens,
                'models_used' => $modelsUsed,
                'last_request_at' => $lastRequestAt ? CarbonImmutable::parse($lastRequestAt) : null,
            ],
            'users_breakdown' => $usersBreakdown,
            'daily_chart' => $dailyChart,
            'recent_analyses' => $recentAnalyses,
        ];
    }
}
