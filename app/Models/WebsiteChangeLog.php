<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id',
    'website_id',
    'article_id',
    'page_url',
    'change_type',
    'summary',
    'previous_value',
    'current_value',
    'detected_at',
])]
class WebsiteChangeLog extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'detected_at' => 'datetime',
        ];
    }

    public function changeLabel(): string
    {
        return match ($this->change_type) {
            'title_changed' => 'Title Changed',
            'meta_description_changed' => 'Meta Description Changed',
            'h1_changed' => 'H1 Changed',
            'headings_changed' => 'Headings Updated',
            'content_updated' => 'Content Updated',
            'schema_changed' => 'Structured Data Changed',
            'links_changed' => 'Internal Links Changed',
            'http_status_changed' => 'HTTP Status Changed',
            'sitemap_changed' => 'Sitemap Updated',
            'new_page_discovered' => 'New Page Discovered',
            default => ucwords(str_replace('_', ' ', $this->change_type)),
        };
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
}
