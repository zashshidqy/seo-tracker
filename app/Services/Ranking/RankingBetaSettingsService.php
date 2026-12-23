<?php

namespace App\Services\Ranking;

use App\Models\ApplicationSetting;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

class RankingBetaSettingsService
{
    public const SETTING_KEY = 'ranking_beta_enabled';

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    /**
     * @return array{
     *     enabled: bool,
     *     updated_at: ?CarbonImmutable,
     *     updated_by_name: ?string
     * }
     */
    public function settings(): array
    {
        $defaultEnabled = (bool) config('seo.features.ranking_monitor_beta', true);
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');

        try {
            if (! Schema::hasTable('application_settings')) {
                return [
                    'enabled' => $defaultEnabled,
                    'updated_at' => null,
                    'updated_by_name' => null,
                ];
            }

            $row = ApplicationSetting::query()
                ->with('updatedBy:id,name')
                ->where('key', self::SETTING_KEY)
                ->first();
        } catch (QueryException) {
            return [
                'enabled' => $defaultEnabled,
                'updated_at' => null,
                'updated_by_name' => null,
            ];
        }

        if ($row === null) {
            return [
                'enabled' => $defaultEnabled,
                'updated_at' => null,
                'updated_by_name' => null,
            ];
        }

        return [
            'enabled' => (bool) $row->typedValue(),
            'updated_at' => $row->updated_at
                ? CarbonImmutable::instance($row->updated_at)->setTimezone($timezone)
                : null,
            'updated_by_name' => $row->updatedBy?->name,
        ];
    }

    public function isEnabled(): bool
    {
        return $this->settings()['enabled'];
    }

    public function setEnabled(bool $enabled, User $actor, ?string $ipAddress = null): void
    {
        ApplicationSetting::query()->updateOrCreate(
            ['key' => self::SETTING_KEY],
            [
                'value' => $enabled ? '1' : '0',
                'type' => 'boolean',
                'description' => 'Enable or disable the Ranking Monitor (Beta) module without deleting historical snapshots.',
                'updated_by' => $actor->id,
            ]
        );

        $this->activityLogger->log(
            action: $enabled ? 'ranking_beta.enabled' : 'ranking_beta.disabled',
            actor: $actor,
            metadata: ['enabled' => $enabled],
            ipAddress: $ipAddress
        );
    }
}
