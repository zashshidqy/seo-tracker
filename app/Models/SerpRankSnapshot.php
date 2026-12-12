<?php

namespace App\Models;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SerpRankSnapshot extends Model
{
    protected $fillable = [
        'managed_keyword_id',
        'tracking_configuration_id',
        'sync_history_id',
        'snapshot_key',
        'provider',
        'provider_request_id',
        'country_code',
        'location_name',
        'location_code',
        'language_code',
        'device',
        'search_depth',
        'checked_at',
        'status',
        'domain_rank',
        'best_article_id',
        'best_url',
        'best_title',
        'target_url',
        'target_url_rank',
        'target_url_found',
        'matched_urls',
        'total_organic_results_checked',
        'cost_usd',
        'error_code',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'device' => SerpDevice::class,
            'status' => SerpCheckStatus::class,
            'location_code' => 'integer',
            'search_depth' => 'integer',
            'checked_at' => 'datetime',
            'domain_rank' => 'integer',
            'target_url_rank' => 'integer',
            'target_url_found' => 'boolean',
            'matched_urls' => 'array',
            'total_organic_results_checked' => 'integer',
            'cost_usd' => 'float',
        ];
    }

    public function managedKeyword(): BelongsTo
    {
        return $this->belongsTo(ManagedKeyword::class);
    }

    public function trackingConfiguration(): BelongsTo
    {
        return $this->belongsTo(KeywordTrackingConfiguration::class, 'tracking_configuration_id');
    }

    public function syncHistory(): BelongsTo
    {
        return $this->belongsTo(SerpSyncHistory::class, 'sync_history_id');
    }

    public function bestArticle(): BelongsTo
    {
        return $this->belongsTo(Article::class, 'best_article_id');
    }
}
