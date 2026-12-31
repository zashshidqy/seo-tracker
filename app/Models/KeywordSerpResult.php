<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'snapshot_id',
    'keyword_inventory_item_id',
    'website_id',
    'organic_position',
    'result_url',
    'domain',
    'page_title',
    'snippet',
    'result_type',
    'is_sponsored',
    'category',
    'domain_group',
    'page_type',
    'is_tracked_competitor',
    'is_ignored',
])]
class KeywordSerpResult extends Model
{
    protected function casts(): array
    {
        return [
            'organic_position' => 'integer',
            'is_sponsored' => 'boolean',
            'is_tracked_competitor' => 'boolean',
            'is_ignored' => 'boolean',
        ];
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(KeywordSerpSnapshot::class, 'snapshot_id');
    }

    public function keywordItem(): BelongsTo
    {
        return $this->belongsTo(KeywordInventoryItem::class, 'keyword_inventory_item_id');
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
