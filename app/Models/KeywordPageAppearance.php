<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id',
    'website_id',
    'keyword_inventory_item_id',
    'article_id',
    'url',
    'normalized_url_hash',
    'page_title',
    'page_type',
    'source',
    'gsc_clicks',
    'gsc_impressions',
    'gsc_ctr',
    'gsc_avg_position',
    'serp_position',
    'has_matching_focus_keyword',
    'focus_keyword',
    'last_seen_at',
])]
class KeywordPageAppearance extends Model
{
    protected function casts(): array
    {
        return [
            'gsc_clicks' => 'integer',
            'gsc_impressions' => 'integer',
            'gsc_ctr' => 'float',
            'gsc_avg_position' => 'float',
            'serp_position' => 'integer',
            'has_matching_focus_keyword' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    public static function hashUrl(string $url): string
    {
        return hash('sha256', mb_strtolower(rtrim(trim($url), '/'), 'UTF-8'));
    }

    public function keywordItem(): BelongsTo
    {
        return $this->belongsTo(KeywordInventoryItem::class, 'keyword_inventory_item_id');
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
