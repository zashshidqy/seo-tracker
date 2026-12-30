<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ActivityLogger
{
    /**
     * Keys that must never be persisted verbatim in activity log metadata.
     *
     * @var list<string>
     */
    private const REDACTED_KEY_PATTERNS = [
        'password',
        'token',
        'secret',
        'authorization',
        'cookie',
        'api_key',
        'private_key',
        'html',
        'response_body',
    ];

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        string $action,
        ?User $actor = null,
        ?Model $subject = null,
        array $metadata = [],
        ?string $ipAddress = null,
        ?int $companyId = null,
        bool $isPlatformEvent = false,
    ): ActivityLog {
        return ActivityLog::query()->create([
            'user_id' => $actor?->getKey(),
            'company_id' => $companyId ?? $actor?->active_company_id,
            'is_platform_event' => $isPlatformEvent,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'metadata' => $metadata !== [] ? $this->sanitizeMetadata($metadata) : null,
            'ip_hash' => filled($ipAddress) ? $this->hashIp((string) $ipAddress) : null,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public function sanitizeMetadata(array $metadata): array
    {
        $sanitized = [];

        foreach ($metadata as $key => $value) {
            if ($this->isSensitiveKey((string) $key)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            $sanitized[$key] = is_array($value)
                ? $this->sanitizeMetadata($value)
                : $value;
        }

        return $sanitized;
    }

    public function hashIp(string $ipAddress): string
    {
        return hash_hmac('sha256', trim($ipAddress), (string) config('app.key'));
    }

    private function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower($key);

        foreach (self::REDACTED_KEY_PATTERNS as $pattern) {
            if (str_contains($normalized, $pattern)) {
                return true;
            }
        }

        return false;
    }
}
