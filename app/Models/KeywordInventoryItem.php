<?php

namespace App\Models;

use App\Enums\KeywordCategory;
use App\Enums\KeywordDataSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'company_id',
    'website_id',
    'article_id',
    'keyword',
    'keyword_hash',
    'page_url',
    'category',
    'search_intent',
    'status',
    'data_source',
    'clicks',
    'previous_clicks',
    'impressions',
    'previous_impressions',
    'ctr',
    'avg_position',
    'best_own_position',
    'own_pages_count',
    'competitors_count',
    'previous_avg_position',
    'period_start',
    'period_end',
    'last_synced_at',
    'last_serp_checked_at',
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
            'best_own_position' => 'integer',
            'own_pages_count' => 'integer',
            'competitors_count' => 'integer',
            'previous_avg_position' => 'float',
            'period_start' => 'date',
            'period_end' => 'date',
            'last_synced_at' => 'datetime',
            'last_serp_checked_at' => 'datetime',
        ];
    }

    public static function hashKeyword(string $keyword): string
    {
        return hash('sha256', mb_strtolower(trim($keyword), 'UTF-8'));
    }

    /**
     * Authoritative own-pages count: uses persisted KeywordPageAppearance count,
     * and falls back to 1 when a real internal article or page URL is already linked.
     */
    public function effectiveOwnPagesCount(): int
    {
        $recorded = max(0, (int) $this->own_pages_count);
        if ($recorded > 0) {
            return $recorded;
        }

        return ($this->article_id !== null || filled($this->page_url)) ? 1 : 0;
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

    /**
     * @return HasMany<KeywordPageAppearance, $this>
     */
    public function pageAppearances(): HasMany
    {
        return $this->hasMany(KeywordPageAppearance::class, 'keyword_inventory_item_id');
    }

    /**
     * @return HasMany<KeywordSerpSnapshot, $this>
     */
    public function serpSnapshots(): HasMany
    {
        return $this->hasMany(KeywordSerpSnapshot::class, 'keyword_inventory_item_id')->orderByDesc('checked_at');
    }

    /**
     * @return HasOne<KeywordSerpSnapshot, $this>
     */
    public function latestSerpSnapshot(): HasOne
    {
        return $this->hasOne(KeywordSerpSnapshot::class, 'keyword_inventory_item_id')->latestOfMany('checked_at');
    }

    /**
     * @return HasMany<KeywordPageComparison, $this>
     */
    public function pageComparisons(): HasMany
    {
        return $this->hasMany(KeywordPageComparison::class, 'keyword_inventory_item_id')->latest();
    }
}
