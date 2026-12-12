<?php

namespace App\Services\Serp;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Models\Article;
use App\Models\KeywordTrackingConfiguration;
use App\Models\ManagedKeyword;
use App\Models\ManualSerpResultUrl;
use App\Models\SerpRankSnapshot;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Articles\DomainAllowlistService;
use App\Services\Articles\UrlNormalizer;
use App\Services\Google\OAuth\GscConnectionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ManualSerpCheckService
{
    public const MAX_ORGANIC_POSITION = 30;

    public function __construct(
        private readonly DomainAllowlistService $allowlistService,
        private readonly UrlNormalizer $urlNormalizer,
        private readonly GscConnectionService $gscConnectionService,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Record a new manual SERP observation snapshot without overwriting previous snapshots.
     *
     * @param  array{
     *     device: string,
     *     status: string,
     *     checked_at?: ?string,
     *     notes?: ?string,
     *     results?: array<int, array{position?: mixed, url?: mixed, title?: mixed}>
     * }  $data
     *
     * @throws ValidationException
     */
    public function record(
        ManagedKeyword $keyword,
        array $data,
        ?User $actor = null,
        ?string $ipAddress = null,
    ): SerpRankSnapshot {
        $device = SerpDevice::tryFrom(strtolower(trim((string) ($data['device'] ?? ''))));
        if ($device === null) {
            throw ValidationException::withMessages([
                'device' => 'Pilih perangkat pemeriksaan yang valid (Desktop atau Mobile).',
            ]);
        }

        $rawStatus = strtolower(trim((string) ($data['status'] ?? '')));
        $validStatuses = [
            SerpCheckStatus::Found->value,
            SerpCheckStatus::NotFoundWithinLimit->value,
            SerpCheckStatus::IncompleteCheck->value,
            SerpCheckStatus::Failed->value,
        ];
        if (! in_array($rawStatus, $validStatuses, true)) {
            throw ValidationException::withMessages([
                'status' => 'Pilih status pemeriksaan yang valid (Ditemukan, 30+ setelah 30 hasil, Belum diperiksa lengkap, atau Gagal diperiksa).',
            ]);
        }

        $status = SerpCheckStatus::from($rawStatus);
        $checkedAt = $this->parseCheckedAt($data['checked_at'] ?? null);
        $notes = isset($data['notes']) && trim((string) $data['notes']) !== ''
            ? mb_substr(trim((string) $data['notes']), 0, 2000)
            : null;

        $organicCheckedCount = match ($status) {
            SerpCheckStatus::Found, SerpCheckStatus::NotFoundWithinLimit => self::MAX_ORGANIC_POSITION,
            SerpCheckStatus::IncompleteCheck => max(0, min((int) ($data['organic_results_checked'] ?? 0), self::MAX_ORGANIC_POSITION - 1)),
            SerpCheckStatus::Failed => 0,
        };

        $config = $this->ensureTrackingConfiguration($keyword, $device);
        $normalizedTargetUrl = $this->safeNormalizeUrl($keyword->target_url);

        $validatedRows = [];
        if ($status === SerpCheckStatus::Found) {
            $validatedRows = $this->validateAndEnrichResultRows(
                rawRows: (array) ($data['results'] ?? []),
                normalizedTargetUrl: $normalizedTargetUrl,
            );
        }

        $bestRow = $validatedRows[0] ?? null;
        $targetRow = collect($validatedRows)->first(static fn (array $r): bool => $r['is_target']);

        $snapshot = DB::transaction(function () use (
            $keyword,
            $config,
            $device,
            $status,
            $checkedAt,
            $notes,
            $validatedRows,
            $bestRow,
            $targetRow,
            $organicCheckedCount,
            $actor
        ): SerpRankSnapshot {
            $snapshot = SerpRankSnapshot::query()->create([
                'managed_keyword_id' => $keyword->id,
                'tracking_configuration_id' => $config->id,
                'sync_history_id' => null,
                'recorded_by' => $actor?->id,
                'snapshot_key' => hash('sha256', sprintf(
                    'manual:%d:%s:%s',
                    $config->id,
                    $checkedAt->toIso8601String(),
                    Str::uuid()->toString()
                )),
                'provider' => SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION,
                'source_type' => SerpRankSnapshot::SOURCE_MANUAL_OBSERVATION,
                'provider_request_id' => null,
                'country_code' => $keyword->country_code ?: ManagedKeywordService::DEFAULT_COUNTRY_CODE,
                'location_name' => $keyword->location_name ?: ManagedKeywordService::DEFAULT_LOCATION_NAME,
                'location_code' => null,
                'language_code' => $keyword->language_code ?: ManagedKeywordService::DEFAULT_LANGUAGE_CODE,
                'device' => $device,
                'search_depth' => self::MAX_ORGANIC_POSITION,
                'checked_at' => $checkedAt,
                'status' => $status,
                'domain_rank' => $bestRow['position'] ?? null,
                'best_article_id' => $bestRow['article_id'] ?? null,
                'best_url' => $bestRow['url'] ?? null,
                'best_title' => $bestRow ? ($bestRow['article_title'] ?: ($bestRow['title'] ?: null)) : null,
                'target_url' => $keyword->target_url,
                'target_url_rank' => $targetRow['position'] ?? null,
                'target_url_found' => $targetRow !== null,
                'matched_urls' => $validatedRows,
                'total_organic_results_checked' => $organicCheckedCount,
                'cost_usd' => 0,
                'notes' => $notes,
            ]);

            foreach ($validatedRows as $row) {
                ManualSerpResultUrl::query()->create([
                    'snapshot_id' => $snapshot->id,
                    'managed_keyword_id' => $keyword->id,
                    'article_id' => $row['article_id'],
                    'position' => $row['position'],
                    'url' => $row['url'],
                    'normalized_url' => $row['normalized_url'],
                    'title' => $row['title'] !== '' ? $row['title'] : null,
                    'is_best' => $row['is_best'],
                    'is_target' => $row['is_target'],
                ]);
            }

            // Update latest status for THIS device configuration ONLY (never touch the other device!)
            if ($config->last_checked_at === null || $checkedAt->gte($config->last_checked_at)) {
                $config->update([
                    'last_checked_at' => $checkedAt,
                    'last_status' => $status,
                    'last_domain_rank' => $bestRow['position'] ?? null,
                    'last_target_url_rank' => $targetRow['position'] ?? null,
                ]);
            }

            return $snapshot->load('resultUrls');
        });

        $this->activityLogger->log(
            action: 'serp_manual_check.recorded',
            actor: $actor,
            subject: $snapshot,
            metadata: [
                'managed_keyword_id' => $keyword->id,
                'keyword' => $keyword->keyword,
                'device' => $device->value,
                'status' => $status->value,
                'domain_rank' => $snapshot->domain_rank,
                'urls_recorded' => count($validatedRows),
            ],
            ipAddress: $ipAddress,
        );

        return $snapshot;
    }

    /**
     * @return list<string>
     */
    public function resolveCompanyHosts(): array
    {
        $hosts = $this->allowlistService->getAllowedHosts();
        if ($hosts !== []) {
            return $hosts;
        }

        $connection = $this->gscConnectionService->activeConnection();
        $propertyUrl = trim((string) ($connection?->property_url ?? ''));
        if ($propertyUrl === '') {
            return [];
        }

        if (str_starts_with(strtolower($propertyUrl), 'sc-domain:')) {
            $domain = strtolower(trim(substr($propertyUrl, strlen('sc-domain:'))));

            return $this->allowlistService->sanitizeHostList([$domain, '*.'.$domain]);
        }

        $host = $this->urlNormalizer->extractHost($propertyUrl);

        return $host !== null ? $this->allowlistService->sanitizeHostList([$host]) : [];
    }

    /**
     * @param  array<int, array{position?: mixed, url?: mixed, title?: mixed}>  $rawRows
     * @return list<array{
     *     position: int,
     *     url: string,
     *     normalized_url: string,
     *     title: string,
     *     article_id: ?int,
     *     article_title: ?string,
     *     is_best: bool,
     *     is_target: bool
     * }>
     *
     * @throws ValidationException
     */
    private function validateAndEnrichResultRows(array $rawRows, ?string $normalizedTargetUrl): array
    {
        $allowedHosts = $this->resolveCompanyHosts();
        $errors = [];
        $parsed = [];
        $seenNormalizedUrls = [];

        foreach ($rawRows as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $rawUrl = trim((string) ($row['url'] ?? ''));
            $rawPos = trim((string) ($row['position'] ?? ''));
            $rawTitle = mb_substr(trim((string) ($row['title'] ?? '')), 0, 512);

            // Ignore completely blank extra rows
            if ($rawUrl === '' && $rawPos === '' && $rawTitle === '') {
                continue;
            }

            if ($rawPos === '' || ! ctype_digit($rawPos)) {
                $errors["results.{$index}.position"] = 'Posisi organik harus berupa angka bulat (integer) antara 1 sampai 30; desimal tidak diperbolehkan.';
            } else {
                $posInt = (int) $rawPos;
                if ($posInt < 1 || $posInt > self::MAX_ORGANIC_POSITION) {
                    $errors["results.{$index}.position"] = 'Posisi organik wajib berada dalam rentang 1 sampai 30. Jika tidak ditemukan dalam 30 hasil, pilih status Tidak ditemukan dalam 30 hasil.';
                }
            }

            if ($rawUrl === '') {
                $errors["results.{$index}.url"] = 'URL yang ditemukan wajib diisi.';
            } else {
                try {
                    $normalized = $this->urlNormalizer->normalize($rawUrl);
                    $host = $this->urlNormalizer->extractHost($normalized);

                    if ($allowedHosts !== [] && ! $this->allowlistService->isHostAllowed($host, $allowedHosts)) {
                        $errors["results.{$index}.url"] = 'URL harus berasal dari domain perusahaan yang diizinkan pada Allowed Hosts.';
                    } elseif (isset($seenNormalizedUrls[$normalized])) {
                        $errors["results.{$index}.url"] = 'URL yang sama tidak boleh dicatat dua kali dalam satu pemeriksaan.';
                    } else {
                        $seenNormalizedUrls[$normalized] = true;
                        if (! isset($errors["results.{$index}.position"])) {
                            $parsed[] = [
                                'position' => (int) $rawPos,
                                'url' => $rawUrl,
                                'normalized_url' => $normalized,
                                'title' => $rawTitle,
                            ];
                        }
                    }
                } catch (InvalidArgumentException $e) {
                    $errors["results.{$index}.url"] = $e->getMessage();
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($parsed === []) {
            throw ValidationException::withMessages([
                'results.0.url' => 'Catat minimal satu URL dan posisi organik (1–30) saat status Ditemukan.',
            ]);
        }

        usort($parsed, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);

        $articlesMap = $this->lookupArticles(array_column($parsed, 'normalized_url'));

        $enriched = [];
        foreach ($parsed as $idx => $item) {
            $article = $articlesMap[$item['normalized_url']] ?? null;
            $isTarget = $normalizedTargetUrl !== null && $item['normalized_url'] === $normalizedTargetUrl;

            $enriched[] = [
                'position' => $item['position'],
                'url' => $item['url'],
                'normalized_url' => $item['normalized_url'],
                'title' => $item['title'],
                'article_id' => $article?->id,
                'article_title' => $article?->title,
                'is_best' => $idx === 0,
                'is_target' => $isTarget,
            ];
        }

        return $enriched;
    }

    /**
     * @param  list<string>  $normalizedUrls
     * @return array<string, Article>
     */
    private function lookupArticles(array $normalizedUrls): array
    {
        if ($normalizedUrls === []) {
            return [];
        }

        $hashes = array_values(array_unique(array_map(
            static fn (string $u): string => hash('sha256', $u),
            $normalizedUrls
        )));

        $articles = Article::query()
            ->select(['id', 'url', 'normalized_url', 'normalized_url_hash', 'title'])
            ->where(function ($q) use ($hashes, $normalizedUrls): void {
                $q->whereIn('normalized_url_hash', $hashes)
                    ->orWhereIn('normalized_url', $normalizedUrls);
            })
            ->get();

        $map = [];
        foreach ($articles as $article) {
            $norm = $this->safeNormalizeUrl($article->normalized_url ?: $article->url);
            if ($norm !== null) {
                $map[$norm] = $article;
            }
        }

        return $map;
    }

    private function ensureTrackingConfiguration(ManagedKeyword $keyword, SerpDevice $device): KeywordTrackingConfiguration
    {
        return KeywordTrackingConfiguration::query()->firstOrCreate(
            [
                'managed_keyword_id' => $keyword->id,
                'search_engine' => 'google',
                'country_code' => $keyword->country_code ?: ManagedKeywordService::DEFAULT_COUNTRY_CODE,
                'language_code' => $keyword->language_code ?: ManagedKeywordService::DEFAULT_LANGUAGE_CODE,
                'device' => $device->value,
            ],
            [
                'location_name' => $keyword->location_name ?: ManagedKeywordService::DEFAULT_LOCATION_NAME,
                'location_code' => null,
                'search_depth' => self::MAX_ORGANIC_POSITION,
                'is_active' => true,
            ]
        );
    }

    private function parseCheckedAt(?string $raw): CarbonImmutable
    {
        $trimmed = trim((string) ($raw ?? ''));
        if ($trimmed === '') {
            return CarbonImmutable::now();
        }

        try {
            $tz = (string) config('app.timezone', 'Asia/Jakarta');

            return CarbonImmutable::parse($trimmed, $tz)->utc();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'checked_at' => 'Format tanggal dan waktu pemeriksaan tidak valid.',
            ]);
        }
    }

    private function safeNormalizeUrl(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        try {
            return $this->urlNormalizer->normalize($url);
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
