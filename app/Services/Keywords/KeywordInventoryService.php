<?php

namespace App\Services\Keywords;

use App\Enums\KeywordCategory;
use App\Enums\KeywordDataSource;
use App\Enums\SyncStatus;
use App\Models\Article;
use App\Models\GscPerformanceRow;
use App\Models\GscSyncRun;
use App\Models\KeywordCompetitor;
use App\Models\KeywordInventoryItem;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\DB;

class KeywordInventoryService
{
    /**
     * Synchronize keywords for a single website from verified, free official sources:
     * 1. Google Search Console API performance rows belonging to this website/property.
     * 2. Existing article focus keywords belonging to this website (internal analysis).
     * Never fabricates GSC numbers and never mixes data across websites.
     *
     * @return array{synced_gsc: int, synced_internal: int}
     */
    public function syncForWebsite(Website $website, ?User $actor = null): array
    {
        $syncedGsc = 0;
        $syncedInternal = 0;

        DB::transaction(function () use ($website, $actor, &$syncedGsc, &$syncedInternal): void {
            // 1. Official GSC Query rows scoped strictly to this website
            $candidateRuns = GscSyncRun::query()
                ->whereIn('status', [SyncStatus::Completed->value, SyncStatus::Partial->value])
                ->where(function ($q) use ($website): void {
                    $q->where('website_id', $website->id);
                    if (filled($website->gsc_property_url)) {
                        $q->orWhere('property_url', $website->gsc_property_url);
                    }
                })
                ->latest('id')
                ->limit(15)
                ->get();

            $latestQueryRun = $candidateRuns->first(static function (GscSyncRun $run): bool {
                $schema = is_array($run->dimension_schema) ? $run->dimension_schema : [];

                return in_array('query', $schema, true);
            });

            if ($latestQueryRun !== null) {
                $rawRows = GscPerformanceRow::query()
                    ->where('sync_run_id', $latestQueryRun->id)
                    ->get();

                /** @var array<string, array{keyword: string, clicks: int, impressions: int, pos_num: float, pos_den: int, page_url: ?string}> $aggregated */
                $aggregated = [];

                foreach ($rawRows as $row) {
                    $schema = is_array($row->dimension_schema) ? array_values($row->dimension_schema) : [];
                    $dims = is_array($row->dimensions) ? $row->dimensions : [];
                    $map = [];

                    if (array_is_list($dims)) {
                        foreach ($schema as $idx => $key) {
                            $map[(string) $key] = isset($dims[$idx]) ? (string) $dims[$idx] : '';
                        }
                    } else {
                        foreach ($dims as $k => $v) {
                            $map[(string) $k] = (string) $v;
                        }
                    }

                    $kw = trim((string) ($map['query'] ?? ''));
                    if ($kw === '') {
                        continue;
                    }

                    $hash = KeywordInventoryItem::hashKeyword($kw);
                    if (! isset($aggregated[$hash])) {
                        $aggregated[$hash] = [
                            'keyword' => $kw,
                            'clicks' => 0,
                            'impressions' => 0,
                            'pos_num' => 0.0,
                            'pos_den' => 0,
                            'page_url' => null,
                        ];
                    }

                    $clicks = (int) ($row->clicks ?? 0);
                    $impressions = (int) ($row->impressions ?? 0);
                    $aggregated[$hash]['clicks'] += $clicks;
                    $aggregated[$hash]['impressions'] += $impressions;

                    if ($row->position !== null && $impressions > 0) {
                        $aggregated[$hash]['pos_num'] += ((float) $row->position * $impressions);
                        $aggregated[$hash]['pos_den'] += $impressions;
                    }

                    $page = trim((string) ($map['page'] ?? ''));
                    if ($page !== '' && $aggregated[$hash]['page_url'] === null) {
                        $aggregated[$hash]['page_url'] = $page;
                    }
                }

                foreach (array_slice($aggregated, 0, 500, true) as $hash => $entry) {
                    $clicks = $entry['clicks'];
                    $impressions = $entry['impressions'];
                    $ctr = $impressions > 0 ? round($clicks / $impressions, 6) : null;
                    $avgPos = $entry['pos_den'] > 0 ? round($entry['pos_num'] / $entry['pos_den'], 2) : null;

                    $existing = KeywordInventoryItem::query()
                        ->where('website_id', $website->id)
                        ->where('keyword_hash', $hash)
                        ->first();

                    $payload = [
                        'keyword' => $entry['keyword'],
                        'page_url' => $entry['page_url'] ?: $existing?->page_url,
                        'data_source' => KeywordDataSource::Gsc,
                        'clicks' => $clicks,
                        'impressions' => $impressions,
                        'ctr' => $ctr,
                        'avg_position' => $avgPos,
                        'period_start' => $latestQueryRun->start_date?->toDateString(),
                        'period_end' => $latestQueryRun->end_date?->toDateString(),
                        'last_synced_at' => now(),
                    ];

                    if ($existing !== null) {
                        $existing->update($payload);
                    } else {
                        KeywordInventoryItem::query()->create([
                            ...$payload,
                            'website_id' => $website->id,
                            'keyword_hash' => $hash,
                            'category' => KeywordCategory::Uncategorized,
                            'status' => 'active',
                            'created_by' => $actor?->id,
                        ]);
                    }

                    $syncedGsc++;
                }
            }

            // 2. Internal article keywords scoped strictly to this website
            $articles = Article::query()
                ->where('website_id', $website->id)
                ->where('is_active', true)
                ->whereNotNull('focus_keyword')
                ->where('focus_keyword', '!=', '')
                ->get(['id', 'focus_keyword', 'normalized_url']);

            foreach ($articles as $article) {
                $kw = trim((string) $article->focus_keyword);
                if ($kw === '') {
                    continue;
                }

                $hash = KeywordInventoryItem::hashKeyword($kw);
                $existing = KeywordInventoryItem::query()
                    ->where('website_id', $website->id)
                    ->where('keyword_hash', $hash)
                    ->first();

                if ($existing !== null) {
                    if ($existing->article_id === null) {
                        $existing->update([
                            'article_id' => $article->id,
                            'page_url' => $existing->page_url ?: $article->normalized_url,
                        ]);
                    }

                    continue;
                }

                KeywordInventoryItem::query()->create([
                    'website_id' => $website->id,
                    'article_id' => $article->id,
                    'keyword' => $kw,
                    'keyword_hash' => $hash,
                    'page_url' => $article->normalized_url,
                    'category' => KeywordCategory::Uncategorized,
                    'status' => 'active',
                    'data_source' => KeywordDataSource::InternalAnalysis,
                    'last_synced_at' => now(),
                    'created_by' => $actor?->id,
                ]);
                $syncedInternal++;
            }
        });

        return [
            'synced_gsc' => $syncedGsc,
            'synced_internal' => $syncedInternal,
        ];
    }

    /**
     * @param  array{keyword: string, category?: string, article_id?: ?int, page_url?: ?string, status?: string}  $data
     */
    public function addManualKeyword(Website $website, User $actor, array $data): KeywordInventoryItem
    {
        $keyword = trim((string) $data['keyword']);
        $hash = KeywordInventoryItem::hashKeyword($keyword);
        $articleId = ! empty($data['article_id']) ? (int) $data['article_id'] : null;

        if ($articleId !== null) {
            $article = Article::query()->where('website_id', $website->id)->find($articleId);
            $articleId = $article?->id;
        }

        return KeywordInventoryItem::query()->updateOrCreate(
            ['website_id' => $website->id, 'keyword_hash' => $hash],
            [
                'keyword' => $keyword,
                'article_id' => $articleId,
                'page_url' => filled($data['page_url'] ?? null) ? trim((string) $data['page_url']) : null,
                'category' => KeywordCategory::tryFrom((string) ($data['category'] ?? '')) ?? KeywordCategory::Uncategorized,
                'status' => (string) ($data['status'] ?? 'active'),
                'data_source' => KeywordDataSource::Manual,
                'created_by' => $actor->id,
            ]
        );
    }

    /**
     * @param  array{competitor_domain: string, competitor_url?: ?string, notes?: ?string}  $data
     */
    public function addManualCompetitor(
        Website $website,
        KeywordInventoryItem $item,
        User $actor,
        array $data,
    ): KeywordCompetitor {
        $domain = strtolower(trim((string) $data['competitor_domain']));
        $domain = preg_replace('#^https?://#', '', $domain) ?? $domain;
        $domain = explode('/', $domain)[0];

        return KeywordCompetitor::query()->create([
            'website_id' => $website->id,
            'keyword_inventory_item_id' => $item->id,
            'provider' => 'manual',
            'competitor_domain' => $domain,
            'competitor_url' => filled($data['competitor_url'] ?? null) ? trim((string) $data['competitor_url']) : null,
            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
            'checked_at' => now(),
            'created_by' => $actor->id,
        ]);
    }
}
