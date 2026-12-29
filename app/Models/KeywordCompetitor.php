<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'website_id',
    'keyword_inventory_item_id',
    'provider',
    'competitor_domain',
    'competitor_name',
    'relevance_status',
    'competitor_url',
    'position',
    'location',
    'device',
    'checked_at',
    'notes',
    'created_by',
])]
class KeywordCompetitor extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'float',
            'checked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Website, $this>
     */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    /**
     * @return BelongsTo<KeywordInventoryItem, $this>
     */
    public function keywordItem(): BelongsTo
    {
        return $this->belongsTo(KeywordInventoryItem::class, 'keyword_inventory_item_id');
    }
}
