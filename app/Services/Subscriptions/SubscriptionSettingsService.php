<?php

namespace App\Services\Subscriptions;

use App\Enums\SubscriptionMode;
use App\Models\ApplicationSetting;
use App\Models\SubscriptionPlan;
use Illuminate\Support\Facades\Schema;

class SubscriptionSettingsService
{
    public const KEY_MODE = 'subscription_mode';

    public const KEY_DEFAULT_TRIAL_DAYS = 'subscription_default_trial_days';

    public const KEY_GRACE_PERIOD_DAYS = 'subscription_grace_period_days';

    public const KEY_RETENTION_PURGE_DAYS = 'subscription_retention_purge_days';

    public const KEY_TRIAL_MAX_WEBSITES = 'subscription_trial_max_websites';

    public const KEY_TRIAL_MAX_ARTICLES = 'subscription_trial_max_articles';

    public const KEY_TRIAL_AI_CREDITS = 'subscription_trial_ai_credits_monthly';

    public const KEY_TRIAL_MAX_CRAWLS = 'subscription_trial_max_crawls_monthly';

    public const KEY_TRIAL_EXPORT_IN_GRACE = 'subscription_export_in_grace';

    public const DEFAULT_TRIAL_DAYS = 7;

    public const DEFAULT_GRACE_DAYS = 7;

    public const DEFAULT_RETENTION_PURGE_DAYS = 30;

    public const DEFAULT_TRIAL_MAX_WEBSITES = 1;

    public const DEFAULT_TRIAL_MAX_ARTICLES = 10;

    public const DEFAULT_TRIAL_AI_CREDITS = 5;

    public const DEFAULT_TRIAL_MAX_CRAWLS = 30;

    public function mode(): SubscriptionMode
    {
        if (! Schema::hasTable('application_settings')) {
            return SubscriptionMode::Internal;
        }

        $setting = ApplicationSetting::query()->where('key', self::KEY_MODE)->first();

        return SubscriptionMode::tryFrom((string) ($setting?->typedValue() ?? '')) ?? SubscriptionMode::Internal;
    }

    public function defaultTrialDays(): int
    {
        return $this->intSetting(self::KEY_DEFAULT_TRIAL_DAYS, self::DEFAULT_TRIAL_DAYS, 1, 90);
    }

    public function gracePeriodDays(): int
    {
        return $this->intSetting(self::KEY_GRACE_PERIOD_DAYS, self::DEFAULT_GRACE_DAYS, 0, 60);
    }

    public function retentionPurgeDays(): int
    {
        return $this->intSetting(self::KEY_RETENTION_PURGE_DAYS, self::DEFAULT_RETENTION_PURGE_DAYS, 7, 365);
    }

    public function trialMaxWebsites(): int
    {
        return $this->intSetting(self::KEY_TRIAL_MAX_WEBSITES, self::DEFAULT_TRIAL_MAX_WEBSITES, 1, 20);
    }

    public function trialMaxArticles(): int
    {
        return $this->intSetting(self::KEY_TRIAL_MAX_ARTICLES, self::DEFAULT_TRIAL_MAX_ARTICLES, 1, 1000);
    }

    public function trialAiCreditsMonthly(): int
    {
        return $this->intSetting(self::KEY_TRIAL_AI_CREDITS, self::DEFAULT_TRIAL_AI_CREDITS, 0, 500);
    }

    public function trialMaxCrawlsMonthly(): int
    {
        return $this->intSetting(self::KEY_TRIAL_MAX_CRAWLS, self::DEFAULT_TRIAL_MAX_CRAWLS, 1, 5000);
    }

    public function allowExportInGracePeriod(): bool
    {
        if (! Schema::hasTable('application_settings')) {
            return true;
        }

        $setting = ApplicationSetting::query()->where('key', self::KEY_TRIAL_EXPORT_IN_GRACE)->first();

        return $setting === null ? true : (bool) $setting->typedValue();
    }

    /**
     * @return array{
     *     mode: string,
     *     trial_days: int,
     *     grace_period_days: int,
     *     retention_purge_days: int,
     *     trial_max_websites: int,
     *     trial_max_articles: int,
     *     trial_ai_credits_monthly: int,
     *     trial_max_crawls_monthly: int,
     *     allow_export_in_grace: bool
     * }
     */
    public function allTrialSettings(): array
    {
        return [
            'mode' => $this->mode()->value,
            'trial_days' => $this->defaultTrialDays(),
            'grace_period_days' => $this->gracePeriodDays(),
            'retention_purge_days' => $this->retentionPurgeDays(),
            'trial_max_websites' => $this->trialMaxWebsites(),
            'trial_max_articles' => $this->trialMaxArticles(),
            'trial_ai_credits_monthly' => $this->trialAiCreditsMonthly(),
            'trial_max_crawls_monthly' => $this->trialMaxCrawlsMonthly(),
            'allow_export_in_grace' => $this->allowExportInGracePeriod(),
        ];
    }

    public function update(SubscriptionMode $mode, int $defaultTrialDays): void
    {
        $days = max(1, min(90, $defaultTrialDays));
        ApplicationSetting::query()->updateOrCreate(
            ['key' => self::KEY_MODE],
            ['value' => $mode->value, 'type' => 'string']
        );

        ApplicationSetting::query()->updateOrCreate(
            ['key' => self::KEY_DEFAULT_TRIAL_DAYS],
            ['value' => (string) $days, 'type' => 'integer']
        );

        $this->syncFreeTrialPlan();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateTrialLifecycleSettings(array $data): void
    {
        $map = [
            self::KEY_DEFAULT_TRIAL_DAYS => [max(1, min(90, (int) ($data['trial_days'] ?? self::DEFAULT_TRIAL_DAYS))), 'integer'],
            self::KEY_GRACE_PERIOD_DAYS => [max(0, min(60, (int) ($data['grace_period_days'] ?? self::DEFAULT_GRACE_DAYS))), 'integer'],
            self::KEY_RETENTION_PURGE_DAYS => [max(7, min(365, (int) ($data['retention_purge_days'] ?? self::DEFAULT_RETENTION_PURGE_DAYS))), 'integer'],
            self::KEY_TRIAL_MAX_WEBSITES => [max(1, min(20, (int) ($data['trial_max_websites'] ?? self::DEFAULT_TRIAL_MAX_WEBSITES))), 'integer'],
            self::KEY_TRIAL_MAX_ARTICLES => [max(1, min(1000, (int) ($data['trial_max_articles'] ?? self::DEFAULT_TRIAL_MAX_ARTICLES))), 'integer'],
            self::KEY_TRIAL_AI_CREDITS => [max(0, min(500, (int) ($data['trial_ai_credits_monthly'] ?? self::DEFAULT_TRIAL_AI_CREDITS))), 'integer'],
            self::KEY_TRIAL_MAX_CRAWLS => [max(1, min(5000, (int) ($data['trial_max_crawls_monthly'] ?? self::DEFAULT_TRIAL_MAX_CRAWLS))), 'integer'],
            self::KEY_TRIAL_EXPORT_IN_GRACE => [(bool) ($data['allow_export_in_grace'] ?? true) ? '1' : '0', 'boolean'],
        ];

        foreach ($map as $key => [$val, $type]) {
            ApplicationSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => (string) $val, 'type' => $type]
            );
        }

        if (isset($data['mode']) && SubscriptionMode::tryFrom((string) $data['mode']) !== null) {
            ApplicationSetting::query()->updateOrCreate(
                ['key' => self::KEY_MODE],
                ['value' => (string) $data['mode'], 'type' => 'string']
            );
        }

        $this->syncFreeTrialPlan();
    }

    private function syncFreeTrialPlan(): void
    {
        if (! Schema::hasTable('subscription_plans')) {
            return;
        }

        SubscriptionPlan::query()
            ->where('code', 'free_trial')
            ->update([
                'duration_days' => $this->defaultTrialDays(),
                'trial_days' => $this->defaultTrialDays(),
                'max_websites' => $this->trialMaxWebsites(),
                'max_articles' => $this->trialMaxArticles(),
                'ai_credits_monthly' => $this->trialAiCreditsMonthly(),
                'max_crawls_per_month' => $this->trialMaxCrawlsMonthly(),
            ]);
    }

    private function intSetting(string $key, int $default, int $min, int $max): int
    {
        if (! Schema::hasTable('application_settings')) {
            return $default;
        }

        $setting = ApplicationSetting::query()->where('key', $key)->first();
        if ($setting === null) {
            return $default;
        }

        return max($min, min($max, (int) $setting->typedValue()));
    }
}
