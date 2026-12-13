<?php

namespace App\Models;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class KeywordTrackingConfiguration extends Model
{
    protected $fillable = [
        'managed_keyword_id',
        'search_engine',
        'country_code',
        'location_name',
        'location_code',
        'language_code',
        'device',
        'search_depth',
        'is_active',
        'last_checked_at',
        'last_status',
        'last_domain_rank',
        'last_target_url_rank',
    ];

    protected function casts(): array
    {
        return [
            'device' => SerpDevice::class,
            'last_status' => SerpCheckStatus::class,
            'location_code' => 'integer',
            'search_depth' => 'integer',
            'is_active' => 'boolean',
            'last_checked_at' => 'datetime',
            'last_domain_rank' => 'integer',
            'last_target_url_rank' => 'integer',
        ];
    }

    public function managedKeyword(): BelongsTo
    {
        return $this->belongsTo(ManagedKeyword::class);
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(SerpRankSnapshot::class, 'tracking_configuration_id');
    }

    public function latestSnapshot(): HasOne
    {
        return $this->hasOne(SerpRankSnapshot::class, 'tracking_configuration_id')
            ->latestOfMany('checked_at');
    }
}
