<?php

namespace App\Services\Ai;

use App\Models\AiDailyQuota;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AiQuotaService
{
    public function __construct(private readonly AiConfigurationService $configService) {}

    public function todayDateString(): string
    {
        $tz = $this->configService->settings()['timezone'];

        return CarbonImmutable::now($tz)->toDateString();
    }

    public function nextResetAt(): CarbonImmutable
    {
        $tz = $this->configService->settings()['timezone'];

        return CarbonImmutable::now($tz)->addDay()->startOfDay();
    }

    /**
     * Atomically reserve 1 internal credit inside a DB transaction with row-level locking
     * so concurrent/parallel requests cannot bypass the user's daily quota.
     *
     * @throws AiQuotaExhaustedException
     */
    public function reserveCredit(User $user): AiDailyQuota
    {
        $today = $this->todayDateString();
        $dailyLimit = $this->configService->dailyLimitForUser($user);
        $resetLabel = $this->nextResetAt()->format('d M Y 00:00').' ('.$this->configService->settings()['timezone'].')';

        return DB::transaction(function () use ($user, $today, $dailyLimit, $resetLabel): AiDailyQuota {
            $quota = $this->lockOrCreateQuotaRow($user->id, $today, $dailyLimit);
            $quota->daily_limit = $dailyLimit;

            if (($quota->used_credits + $quota->reserved_credits) >= $dailyLimit) {
                throw new AiQuotaExhaustedException($dailyLimit, (int) $quota->used_credits, $resetLabel);
            }

            $quota->reserved_credits = (int) $quota->reserved_credits + 1;
            $quota->save();

            return $quota;
        }, 3);
    }

    /**
     * Finalize a reserved credit after a successful uncached Gemini API response.
     */
    public function commitCredit(User $user, ?int $inputTokens, ?int $outputTokens): AiDailyQuota
    {
        $today = $this->todayDateString();
        $dailyLimit = $this->configService->dailyLimitForUser($user);

        return DB::transaction(function () use ($user, $today, $dailyLimit, $inputTokens, $outputTokens): AiDailyQuota {
            $quota = $this->lockOrCreateQuotaRow($user->id, $today, $dailyLimit);
            $quota->daily_limit = $dailyLimit;
            $quota->reserved_credits = max(0, (int) $quota->reserved_credits - 1);
            $quota->used_credits = (int) $quota->used_credits + 1;
            $quota->input_tokens = (int) $quota->input_tokens + max(0, (int) ($inputTokens ?? 0));
            $quota->output_tokens = (int) $quota->output_tokens + max(0, (int) ($outputTokens ?? 0));
            $quota->last_request_at = now();
            $quota->save();

            return $quota;
        }, 3);
    }

    /**
     * Release a reserved credit when Gemini fails or returns an error (never deducts credit).
     */
    public function releaseCreditOnFailure(User $user, bool $rateLimited = false): AiDailyQuota
    {
        $today = $this->todayDateString();
        $dailyLimit = $this->configService->dailyLimitForUser($user);

        return DB::transaction(function () use ($user, $today, $dailyLimit, $rateLimited): AiDailyQuota {
            $quota = $this->lockOrCreateQuotaRow($user->id, $today, $dailyLimit);
            $quota->daily_limit = $dailyLimit;
            $quota->reserved_credits = max(0, (int) $quota->reserved_credits - 1);
            $quota->failed_requests = (int) $quota->failed_requests + 1;
            if ($rateLimited) {
                $quota->rate_limited_requests = (int) $quota->rate_limited_requests + 1;
            }
            $quota->last_request_at = now();
            $quota->save();

            return $quota;
        }, 3);
    }

    /**
     * Record a cache hit without deducting any internal credit.
     */
    public function recordCacheHit(User $user): AiDailyQuota
    {
        $today = $this->todayDateString();
        $dailyLimit = $this->configService->dailyLimitForUser($user);

        return DB::transaction(function () use ($user, $today, $dailyLimit): AiDailyQuota {
            $quota = $this->lockOrCreateQuotaRow($user->id, $today, $dailyLimit);
            $quota->daily_limit = $dailyLimit;
            $quota->cache_hits = (int) $quota->cache_hits + 1;
            $quota->save();

            return $quota;
        }, 3);
    }

    /**
     * Compute authoritative daily internal credit summary for a user from database state.
     *
     * @return array{
     *     usage_date: string,
     *     daily_limit: int,
     *     used_credits: int,
     *     reserved_credits: int,
     *     remaining_credits: int,
     *     progress_pct: int,
     *     cache_hits: int,
     *     failed_requests: int,
     *     rate_limited_requests: int,
     *     input_tokens: int,
     *     output_tokens: int,
     *     total_tokens: int,
     *     status: string,
     *     status_variant: string,
     *     reset_at: CarbonImmutable,
     *     timezone: string,
     *     last_request_at: ?Carbon
     * }
     */
    public function getUserDailySummary(User $user): array
    {
        $today = $this->todayDateString();
        $dailyLimit = $this->configService->dailyLimitForUser($user);
        $tz = $this->configService->settings()['timezone'];

        $row = AiDailyQuota::query()
            ->where('user_id', $user->id)
            ->where('usage_date', $today)
            ->first();

        $used = (int) ($row?->used_credits ?? 0);
        $reserved = (int) ($row?->reserved_credits ?? 0);
        $remaining = max(0, $dailyLimit - ($used + $reserved));
        $progressPct = $dailyLimit > 0
            ? min(100, (int) round((($used + $reserved) / $dailyLimit) * 100))
            : 100;

        $inputTokens = (int) ($row?->input_tokens ?? 0);
        $outputTokens = (int) ($row?->output_tokens ?? 0);

        if ($remaining === 0) {
            $status = 'Kuota Habis';
            $statusVariant = 'fail';
        } elseif ($progressPct >= 80) {
            $status = 'Hampir Habis';
            $statusVariant = 'warning';
        } else {
            $status = 'Normal';
            $statusVariant = 'pass';
        }

        return [
            'usage_date' => $today,
            'daily_limit' => $dailyLimit,
            'used_credits' => $used,
            'reserved_credits' => $reserved,
            'remaining_credits' => $remaining,
            'progress_pct' => $progressPct,
            'cache_hits' => (int) ($row?->cache_hits ?? 0),
            'failed_requests' => (int) ($row?->failed_requests ?? 0),
            'rate_limited_requests' => (int) ($row?->rate_limited_requests ?? 0),
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'total_tokens' => $inputTokens + $outputTokens,
            'status' => $status,
            'status_variant' => $statusVariant,
            'reset_at' => $this->nextResetAt(),
            'timezone' => $tz,
            'last_request_at' => $row?->last_request_at,
        ];
    }

    private function lockOrCreateQuotaRow(int $userId, string $usageDate, int $dailyLimit): AiDailyQuota
    {
        $existing = AiDailyQuota::query()
            ->where('user_id', $userId)
            ->where('usage_date', $usageDate)
            ->lockForUpdate()
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            AiDailyQuota::query()->create([
                'user_id' => $userId,
                'usage_date' => $usageDate,
                'daily_limit' => $dailyLimit,
                'reserved_credits' => 0,
                'used_credits' => 0,
                'cache_hits' => 0,
                'failed_requests' => 0,
                'rate_limited_requests' => 0,
                'input_tokens' => 0,
                'output_tokens' => 0,
            ]);
        } catch (QueryException) {
            // Concurrent insert for the same (user_id, usage_date) — re-read with lock below.
        }

        return AiDailyQuota::query()
            ->where('user_id', $userId)
            ->where('usage_date', $usageDate)
            ->lockForUpdate()
            ->firstOrFail();
    }
}
