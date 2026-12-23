<?php

namespace App\Services\Settings;

use App\Models\ApplicationSetting;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Throwable;

class MaintenanceModeService
{
    public const DEFAULT_TITLE = 'Website Sedang Dalam Pemeliharaan';

    public const DEFAULT_DESCRIPTION = 'Kami sedang melakukan pembaruan aplikasi dan penyempurnaan sistem. Layanan akan segera kembali normal.';

    public const DEFAULT_RETRY_AFTER_SECONDS = 300;

    public const MAX_RETRY_AFTER_SECONDS = 86400;

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    /**
     * Read current maintenance mode settings from `application_settings` safely.
     *
     * @return array{
     *     enabled: bool,
     *     title: string,
     *     description: string,
     *     eta: ?string,
     *     eta_iso: ?string,
     *     eta_formatted: ?string,
     *     retry_after_seconds: int,
     *     updated_at: ?CarbonImmutable,
     *     updated_by_name: ?string
     * }
     */
    public function settings(): array
    {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');

        try {
            if (! Schema::hasTable('application_settings')) {
                return $this->defaults();
            }

            $rows = ApplicationSetting::query()
                ->with('updatedBy:id,name')
                ->whereIn('key', [
                    'maintenance_enabled',
                    'maintenance_title',
                    'maintenance_description',
                    'maintenance_eta',
                ])
                ->get()
                ->keyBy('key');
        } catch (QueryException) {
            return $this->defaults();
        }

        $enabled = isset($rows['maintenance_enabled'])
            ? (bool) $rows['maintenance_enabled']->typedValue()
            : false;

        $title = isset($rows['maintenance_title']) && filled($rows['maintenance_title']->value)
            ? trim((string) $rows['maintenance_title']->value)
            : self::DEFAULT_TITLE;

        $description = isset($rows['maintenance_description']) && filled($rows['maintenance_description']->value)
            ? trim((string) $rows['maintenance_description']->value)
            : self::DEFAULT_DESCRIPTION;

        $rawEta = isset($rows['maintenance_eta']) && filled($rows['maintenance_eta']->value)
            ? trim((string) $rows['maintenance_eta']->value)
            : null;

        $etaFormatted = null;
        $etaIso = null;
        $etaInput = null;
        $retryAfter = self::DEFAULT_RETRY_AFTER_SECONDS;

        if ($rawEta !== null) {
            try {
                $parsedEta = CarbonImmutable::parse($rawEta, $timezone)->setTimezone($timezone);
                $etaInput = $parsedEta->format('Y-m-d\TH:i');
                $etaIso = $parsedEta->toIso8601String();
                $etaFormatted = $parsedEta->format('d M Y, H:i').' '.$timezone;

                $diffSeconds = CarbonImmutable::now($timezone)->diffInSeconds($parsedEta, false);
                if ($diffSeconds > 0) {
                    $retryAfter = (int) max(60, min(self::MAX_RETRY_AFTER_SECONDS, $diffSeconds));
                }
            } catch (Throwable) {
                $etaInput = null;
            }
        }

        $primaryRow = $rows['maintenance_enabled'] ?? $rows['maintenance_title'] ?? null;
        $updatedAt = $primaryRow?->updated_at
            ? CarbonImmutable::instance($primaryRow->updated_at)->setTimezone($timezone)
            : null;

        return [
            'enabled' => $enabled,
            'title' => $title,
            'description' => $description,
            'eta' => $etaInput,
            'eta_iso' => $etaIso,
            'eta_formatted' => $etaFormatted,
            'retry_after_seconds' => $retryAfter,
            'updated_at' => $updatedAt,
            'updated_by_name' => $primaryRow?->updatedBy?->name,
        ];
    }

    public function isEnabled(): bool
    {
        return $this->settings()['enabled'];
    }

    /**
     * @param  array{
     *     maintenance_enabled: bool,
     *     maintenance_title: string,
     *     maintenance_description: string,
     *     maintenance_eta?: ?string
     * }  $data
     */
    public function update(array $data, User $actor, ?string $ipAddress = null): void
    {
        $previous = $this->settings();
        $enabled = (bool) $data['maintenance_enabled'];
        $title = trim((string) $data['maintenance_title']) ?: self::DEFAULT_TITLE;
        $description = trim((string) $data['maintenance_description']) ?: self::DEFAULT_DESCRIPTION;
        $eta = isset($data['maintenance_eta']) && filled($data['maintenance_eta'])
            ? trim((string) $data['maintenance_eta'])
            : '';

        if ($eta !== '') {
            $timezone = (string) config('app.timezone', 'Asia/Jakarta');
            $eta = CarbonImmutable::parse($eta, $timezone)->setTimezone($timezone)->format('Y-m-d\TH:i');
        }

        $payload = [
            'maintenance_enabled' => ['value' => $enabled ? '1' : '0', 'type' => 'boolean'],
            'maintenance_title' => ['value' => $title, 'type' => 'string'],
            'maintenance_description' => ['value' => $description, 'type' => 'string'],
            'maintenance_eta' => ['value' => $eta, 'type' => 'string'],
        ];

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

        $action = match (true) {
            ! $previous['enabled'] && $enabled => 'maintenance.enabled',
            $previous['enabled'] && ! $enabled => 'maintenance.disabled',
            default => 'maintenance.updated',
        };

        $this->activityLogger->log(
            action: $action,
            actor: $actor,
            metadata: [
                'enabled' => $enabled,
                'has_eta' => $eta !== '',
                'title' => $title,
            ],
            ipAddress: $ipAddress
        );
    }

    /**
     * @return array{
     *     enabled: bool,
     *     title: string,
     *     description: string,
     *     eta: ?string,
     *     eta_iso: ?string,
     *     eta_formatted: ?string,
     *     retry_after_seconds: int,
     *     updated_at: ?CarbonImmutable,
     *     updated_by_name: ?string
     * }
     */
    private function defaults(): array
    {
        return [
            'enabled' => false,
            'title' => self::DEFAULT_TITLE,
            'description' => self::DEFAULT_DESCRIPTION,
            'eta' => null,
            'eta_iso' => null,
            'eta_formatted' => null,
            'retry_after_seconds' => self::DEFAULT_RETRY_AFTER_SECONDS,
            'updated_at' => null,
            'updated_by_name' => null,
        ];
    }
}
