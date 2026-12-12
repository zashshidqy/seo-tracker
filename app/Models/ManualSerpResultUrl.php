<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManualSerpResultUrl extends Model
{
    protected $fillable = [
        'snapshot_id',
        'managed_keyword_id',
        'article_id',
        'position',
        'url',
        'normalized_url',
        'title',
        'is_best',
        'is_target',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_best' => 'boolean',
            'is_target' => 'boolean',
        ];
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(SerpRankSnapshot::class, 'snapshot_id');
    }

    public function managedKeyword(): BelongsTo
    {
        return $this->belongsTo(ManagedKeyword::class);
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
