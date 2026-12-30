<?php

namespace App\Models;

use App\Enums\KeywordCategory;
use App\Enums\KeywordDataSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'company_id',
    'website_id',
    'article_id',
    'keyword',
    'keyword_hash',
    'page_url',
    'category',
    'status',
    'data_source',
    'clicks',
    'previous_clicks',
    'impressions',
    'previous_impressions',
    'ctr',
    'avg_position',
    'previous_avg_position',
    'period_start',
    'period_end',
    'last_synced_at',
    'created_by',
])]
class KeywordInventoryItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => KeywordCategory::class,
            'data_source' => KeywordDataSource::class,
            'clicks' => 'integer',
            'previous_clicks' => 'integer',
            'impressions' => 'integer',
            'previous_impressions' => 'integer',
            'ctr' => 'float',
            'avg_position' => 'float',
            'previous_avg_position' => 'float',
            'period_start' => 'date',
            'period_end' => 'date',
            'last_synced_at' => 'datetime',
        ];
    }

    public static function hashKeyword(string $keyword): string
    {
        return hash('sha256', mb_strtolower(trim($keyword), 'UTF-8'));
    }

    /**
     * @return BelongsTo<Website, $this>
     */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    /**
     * @return BelongsTo<Article, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    /**
     * @return HasMany<KeywordCompetitor, $this>
     */
    public function competitors(): HasMany
    {
        return $this->hasMany(KeywordCompetitor::class, 'keyword_inventory_item_id');
    }
}
