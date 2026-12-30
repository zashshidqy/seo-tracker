<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'identifier', 'adapter', 'name', 'is_enabled', 'is_default', 'is_fallback', 'credentials',
    'monthly_limit', 'daily_limit', 'results_limit', 'cost_per_request_usd',
    'default_country', 'default_language', 'default_device',
    'usage_month', 'used_month', 'usage_date', 'used_today', 'failed_count',
    'connection_status', 'last_tested_at', 'last_test_message',
])]
class SerpProviderConfig extends Model
{
    /** @var list<string> */
    protected $hidden = ['credentials'];

    public const STATUSES = [
        'not_configured' => ['Not Configured', 'neutral'],
        'missing_credentials' => ['Missing Credentials', 'warning'],
        'not_tested' => ['Belum Diuji', 'neutral'],
        'testing' => ['Testing', 'info'],
        'connected' => ['Connected', 'pass'],
        'invalid_credentials' => ['Invalid Credentials', 'fail'],
        'insufficient_quota' => ['Insufficient Quota', 'fail'],
        'rate_limited' => ['Rate Limited', 'warning'],
        'provider_unavailable' => ['Provider Unavailable', 'fail'],
        'configuration_error' => ['Configuration Error', 'fail'],
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'is_default' => 'boolean',
            'is_fallback' => 'boolean',
            'credentials' => 'encrypted:array',
            'cost_per_request_usd' => 'float',
            'usage_date' => 'date',
            'last_tested_at' => 'datetime',
        ];
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->connection_status][0] ?? 'Unknown';
    }

    public function statusVariant(): string
    {
        return self::STATUSES[$this->connection_status][1] ?? 'neutral';
    }

    public function credential(string $field): string
    {
        $creds = is_array($this->credentials) ? $this->credentials : [];

        return trim((string) ($creds[$field] ?? ''));
    }

    public function monthUsed(): int
    {
        return $this->usage_month === now()->format('Y-m') ? (int) $this->used_month : 0;
    }

    public function todayUsed(): int
    {
        return $this->usage_date?->toDateString() === now()->toDateString() ? (int) $this->used_today : 0;
    }

    public function hasQuota(): bool
    {
        if ($this->monthly_limit > 0 && $this->monthUsed() >= $this->monthly_limit) {
            return false;
        }

        return ! ($this->daily_limit > 0 && $this->todayUsed() >= $this->daily_limit);
    }
}
