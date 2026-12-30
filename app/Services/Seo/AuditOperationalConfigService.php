<?php

namespace App\Services\Seo;

use App\Models\ApplicationSetting;
use App\Models\User;
use App\Services\ActivityLogger;
use Throwable;

/**
 * Master Admin operational controls for Automatic On-Demand Article Audits.
 * Never hardcoded — defaults are sensible (24h TTL, auto-audit enabled, bounded concurrency).
 */
class AuditOperationalConfigService
{
    public const KEY_AUTO_ENABLED = 'audit_auto_on_open_enabled';

    public const KEY_FRESHNESS_TTL_HOURS = 'audit_freshness_ttl_hours';

    public const KEY_MAX_CONCURRENT_GLOBAL = 'audit_max_concurrent_global';

    public const KEY_MAX_QUEUED_WORKSPACE = 'audit_max_queued_per_workspace';

    public const KEY_RETRY_LIMIT = 'audit_retry_limit';

    public const KEY_TIMEOUT_SECONDS = 'audit_timeout_seconds';

    public const KEY_QUEUE_NAME = 'audit_queue_name';

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function isAutoAuditEnabled(): bool
    {
        return filter_var($this->read(self::KEY_AUTO_ENABLED, true), FILTER_VALIDATE_BOOLEAN);
    }

    public function freshnessTtlHours(): int
    {
        return max(1, min(720, (int) $this->read(self::KEY_FRESHNESS_TTL_HOURS, 24)));
    }

    public function maxConcurrentGlobal(): int
    {
        return max(1, min(50, (int) $this->read(self::KEY_MAX_CONCURRENT_GLOBAL, 5)));
    }

    public function maxQueuedPerWorkspace(): int
    {
        return max(1, min(100, (int) $this->read(self::KEY_MAX_QUEUED_WORKSPACE, 10)));
    }

    public function retryLimit(): int
    {
        return max(1, min(5, (int) $this->read(self::KEY_RETRY_LIMIT, 3)));
    }

    public function timeoutSeconds(): int
    {
        return max(30, min(300, (int) $this->read(self::KEY_TIMEOUT_SECONDS, 90)));
    }

    public function queueName(): string
    {
        $val = trim((string) $this->read(self::KEY_QUEUE_NAME, (string) config('queue.connections.database.queue', 'default')));

        return $val !== '' ? $val : 'default';
    }

    public function crawlerVersion(): string
    {
        return (string) config('seo.crawler.version', '2.0');
    }

    public function rulesVersion(): string
    {
        return (string) config('seo.scoring.version', '1.0');
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'auto_audit_enabled' => $this->isAutoAuditEnabled(),
            'freshness_ttl_hours' => $this->freshnessTtlHours(),
            'max_concurrent_global' => $this->maxConcurrentGlobal(),
            'max_queued_per_workspace' => $this->maxQueuedPerWorkspace(),
            'retry_limit' => $this->retryLimit(),
            'timeout_seconds' => $this->timeoutSeconds(),
            'queue_name' => $this->queueName(),
            'crawler_version' => $this->crawlerVersion(),
            'rules_version' => $this->rulesVersion(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(array $data, User $actor, ?string $ipAddress = null): void
    {
        $this->write(self::KEY_AUTO_ENABLED, ! empty($data['auto_audit_enabled']) ? '1' : '0', $actor);
        $this->write(self::KEY_FRESHNESS_TTL_HOURS, (string) max(1, min(720, (int) ($data['freshness_ttl_hours'] ?? 24))), $actor);
        $this->write(self::KEY_MAX_CONCURRENT_GLOBAL, (string) max(1, min(50, (int) ($data['max_concurrent_global'] ?? 5))), $actor);
        $this->write(self::KEY_MAX_QUEUED_WORKSPACE, (string) max(1, min(100, (int) ($data['max_queued_per_workspace'] ?? 10))), $actor);
        $this->write(self::KEY_RETRY_LIMIT, (string) max(1, min(5, (int) ($data['retry_limit'] ?? 3))), $actor);
        $this->write(self::KEY_TIMEOUT_SECONDS, (string) max(30, min(300, (int) ($data['timeout_seconds'] ?? 90))), $actor);

        if (isset($data['queue_name']) && trim((string) $data['queue_name']) !== '') {
            $this->write(self::KEY_QUEUE_NAME, trim((string) $data['queue_name']), $actor);
        }

        $this->activityLogger->log(
            action: 'master_admin.audit_operational_settings_updated',
            actor: $actor,
            metadata: $this->summary(),
            ipAddress: $ipAddress,
            isPlatformEvent: true,
        );
    }

    private function read(string $key, mixed $default = null): mixed
    {
        try {
            $row = ApplicationSetting::query()->where('key', $key)->first();

            return $row?->value ?? $default;
        } catch (Throwable) {
            return $default;
        }
    }

    private function write(string $key, string $value, ?User $actor): void
    {
        ApplicationSetting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'type' => 'string', 'updated_by' => $actor?->id]
        );
    }
}
