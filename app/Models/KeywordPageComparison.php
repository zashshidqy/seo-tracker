<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id',
    'website_id',
    'keyword_inventory_item_id',
    'user_id',
    'own_url',
    'competitor_urls',
    'own_crawl_data',
    'competitor_crawl_data',
    'comparison_signals',
    'ai_analysis',
    'status',
])]
class KeywordPageComparison extends Model
{
    protected function casts(): array
    {
        return [
            'competitor_urls' => 'array',
            'own_crawl_data' => 'array',
            'competitor_crawl_data' => 'array',
            'comparison_signals' => 'array',
            'ai_analysis' => 'array',
        ];
    }

    public function keywordItem(): BelongsTo
    {
        return $this->belongsTo(KeywordInventoryItem::class, 'keyword_inventory_item_id');
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
