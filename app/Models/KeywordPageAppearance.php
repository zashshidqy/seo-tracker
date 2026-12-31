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
        return hash('sha256', self::canonicalizeUrl($url));
    }

    /**
     * Canonicalize URL for reliable own-article matching across http/https, www/non-www,
     * trailing slashes, fragments, and tracking query parameters (utm_*, fbclid, gclid).
     */
    public static function canonicalizeUrl(string $url): string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return '';
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts) || empty($parts['host'])) {
            return mb_strtolower(rtrim($trimmed, '/'), 'UTF-8');
        }

        $host = strtolower((string) $parts['host']);
        $host = preg_replace('/^(www|m)\./', '', $host) ?? $host;
        $path = rtrim((string) ($parts['path'] ?? ''), '/');

        $queryString = '';
        if (! empty($parts['query'])) {
            parse_str((string) $parts['query'], $params);
            $filtered = [];
            foreach ($params as $k => $v) {
                $lk = strtolower((string) $k);
                if (str_starts_with($lk, 'utm_') || in_array($lk, ['fbclid', 'gclid', 'ref', 'srsltid'], true)) {
                    continue;
                }
                $filtered[$k] = $v;
            }
            if ($filtered !== []) {
                ksort($filtered);
                $queryString = '?'.http_build_query($filtered);
            }
        }

        return mb_strtolower("https://{$host}{$path}{$queryString}", 'UTF-8');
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
