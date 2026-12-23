<?php

namespace App\Services\Ai;

use App\Models\AiUserQuotaOverride;
use App\Models\ApplicationSetting;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Schema;

class AiConfigurationService
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    /**
     * Effective AI settings combining DB admin overrides with safe config/env defaults.
     * NEVER returns raw GEMINI_API_KEY (only boolean `api_key_configured`).
     *
     * @return array{
     *     enabled: bool,
     *     data_sharing_approved: bool,
     *     api_key_configured: bool,
     *     provider: string,
     *     model: string,
     *     prompt_version: string,
     *     default_daily_credits: int,
     *     max_input_chars: int,
     *     max_output_tokens: int,
     *     timeout_seconds: int,
     *     max_gsc_queries: int,
     *     cache_ttl_hours: int,
     *     timezone: string
     * }
     */
    public function settings(): array
    {
        $rows = Schema::hasTable('application_settings')
            ? ApplicationSetting::query()
                ->whereIn('key', [
                    'ai_feature_enabled',
                    'ai_data_sharing_approved',
                    'ai_default_daily_credits',
                    'ai_gemini_model',
                ])
                ->get()
                ->keyBy('key')
            : collect();

        $enabled = isset($rows['ai_feature_enabled'])
            ? (bool) $rows['ai_feature_enabled']->typedValue()
            : (bool) config('ai.enabled', false);

        $dataSharingApproved = isset($rows['ai_data_sharing_approved'])
            ? (bool) $rows['ai_data_sharing_approved']->typedValue()
            : (bool) config('ai.data_sharing_approved', false);

        $defaultDailyCredits = isset($rows['ai_default_daily_credits'])
            ? max(1, (int) $rows['ai_default_daily_credits']->typedValue())
            : max(1, (int) config('ai.quota.default_daily_credits', 5));

        $model = isset($rows['ai_gemini_model']) && filled($rows['ai_gemini_model']->value)
            ? trim((string) $rows['ai_gemini_model']->value)
            : trim((string) config('ai.gemini.model', 'gemini-3.5-flash-lite'));

        return [
            'enabled' => $enabled,
            'data_sharing_approved' => $dataSharingApproved,
            'api_key_configured' => $this->apiKey() !== '',
            'provider' => (string) config('ai.provider', 'gemini'),
            'model' => $model !== '' ? $model : 'gemini-3.5-flash-lite',
            'prompt_version' => (string) config('ai.prompt_version', 'v1.0'),
            'default_daily_credits' => $defaultDailyCredits,
            'max_input_chars' => max(500, (int) config('ai.limits.max_input_chars', 8000)),
            'max_output_tokens' => max(200, (int) config('ai.limits.max_output_tokens', 2048)),
            'timeout_seconds' => max(5, (int) config('ai.limits.timeout_seconds', 30)),
            'max_gsc_queries' => max(1, (int) config('ai.limits.max_gsc_queries', 15)),
            'cache_ttl_hours' => max(1, (int) config('ai.limits.cache_ttl_hours', 24)),
            'timezone' => (string) config('ai.quota.timezone', config('app.timezone', 'Asia/Jakarta')),
        ];
    }

    /**
     * Server-side only API key accessor (must never be serialized to Blade/JS/logs/DB).
     */
    public function apiKey(): string
    {
        return trim((string) config('ai.gemini.api_key', ''));
    }

    public function dailyLimitForUser(User $user): int
    {
        $override = AiUserQuotaOverride::query()
            ->where('user_id', $user->id)
            ->value('daily_credit_limit');

        if ($override !== null) {
            return max(0, (int) $override);
        }

        return $this->settings()['default_daily_credits'];
    }

    /**
     * Return readiness gate status: ready | not_configured | consent_required | disabled
     */
    public function readinessState(): string
    {
        $cfg = $this->settings();

        if (! $cfg['enabled']) {
            return 'disabled';
        }

        if (! $cfg['api_key_configured']) {
            return 'not_configured';
        }

        if (! $cfg['data_sharing_approved']) {
            return 'consent_required';
        }

        return 'ready';
    }

    /**
     * @param  array{ai_feature_enabled: bool, ai_data_sharing_approved: bool, ai_default_daily_credits: int, ai_gemini_model?: ?string}  $data
     */
    public function updateAdminSettings(array $data, User $actor, ?string $ipAddress = null): void
    {
        $payload = [
            'ai_feature_enabled' => ['value' => $data['ai_feature_enabled'] ? '1' : '0', 'type' => 'boolean'],
            'ai_data_sharing_approved' => ['value' => $data['ai_data_sharing_approved'] ? '1' : '0', 'type' => 'boolean'],
            'ai_default_daily_credits' => ['value' => (string) max(1, (int) $data['ai_default_daily_credits']), 'type' => 'integer'],
        ];

        if (array_key_exists('ai_gemini_model', $data) && filled($data['ai_gemini_model'])) {
            $payload['ai_gemini_model'] = ['value' => trim((string) $data['ai_gemini_model']), 'type' => 'string'];
        }

        foreach ($payload as $key => $meta) {
            ApplicationSetting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => $meta['value'],
                    'type' => $meta['type'],
                    'updated_by' => $actor->id,
                ]
            );
        }

        $this->activityLogger->log(
            action: 'ai.settings_updated',
            actor: $actor,
            metadata: [
                'ai_feature_enabled' => $data['ai_feature_enabled'],
                'ai_data_sharing_approved' => $data['ai_data_sharing_approved'],
                'ai_default_daily_credits' => max(1, (int) $data['ai_default_daily_credits']),
                'ai_gemini_model' => $payload['ai_gemini_model']['value'] ?? $this->settings()['model'],
            ],
            ipAddress: $ipAddress,
        );
    }

    public function updateUserQuotaOverride(User $targetUser, ?int $dailyCreditLimit, User $actor, ?string $ipAddress = null): void
    {
        if ($dailyCreditLimit === null) {
            AiUserQuotaOverride::query()->where('user_id', $targetUser->id)->delete();
        } else {
            AiUserQuotaOverride::query()->updateOrCreate(
                ['user_id' => $targetUser->id],
                [
                    'daily_credit_limit' => max(0, $dailyCreditLimit),
                    'updated_by' => $actor->id,
                ]
            );
        }

        $this->activityLogger->log(
            action: 'ai.user_quota_updated',
            actor: $actor,
            subject: $targetUser,
            metadata: [
                'target_user_id' => $targetUser->id,
                'daily_credit_limit' => $dailyCreditLimit,
            ],
            ipAddress: $ipAddress,
        );
    }
}
