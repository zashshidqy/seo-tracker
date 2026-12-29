<?php

namespace App\Services\Subscriptions;

use App\Enums\SubscriptionMode;
use App\Models\ApplicationSetting;
use Illuminate\Support\Facades\Schema;

class SubscriptionSettingsService
{
    public const KEY_MODE = 'subscription_mode';

    public const KEY_DEFAULT_TRIAL_DAYS = 'subscription_default_trial_days';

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
        if (! Schema::hasTable('application_settings')) {
            return 14;
        }

        $setting = ApplicationSetting::query()->where('key', self::KEY_DEFAULT_TRIAL_DAYS)->first();
        $days = (int) ($setting?->typedValue() ?? 14);

        return max(1, min(90, $days));
    }

    public function update(SubscriptionMode $mode, int $defaultTrialDays): void
    {
        ApplicationSetting::query()->updateOrCreate(
            ['key' => self::KEY_MODE],
            ['value' => $mode->value, 'type' => 'string']
        );

        ApplicationSetting::query()->updateOrCreate(
            ['key' => self::KEY_DEFAULT_TRIAL_DAYS],
            ['value' => (string) max(1, min(90, $defaultTrialDays)), 'type' => 'integer']
        );
    }
}
