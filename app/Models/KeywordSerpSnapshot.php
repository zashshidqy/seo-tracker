<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'company_id',
    'website_id',
    'keyword_inventory_item_id',
    'provider',
    'search_engine',
    'country',
    'language',
    'location',
    'device',
    'results_limit',
    'status',
    'best_own_position',
    'own_pages_count',
    'competitors_count',
    'error_message',
    'checked_at',
])]
class KeywordSerpSnapshot extends Model
{
    protected function casts(): array
    {
        return [
            'results_limit' => 'integer',
            'best_own_position' => 'integer',
            'own_pages_count' => 'integer',
            'competitors_count' => 'integer',
            'checked_at' => 'datetime',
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

    public function results(): HasMany
    {
        return $this->hasMany(KeywordSerpResult::class, 'snapshot_id')->orderBy('organic_position');
    }
}
