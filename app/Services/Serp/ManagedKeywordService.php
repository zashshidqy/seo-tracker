<?php

namespace App\Services\Serp;

use App\Enums\SerpDevice;
use App\Models\Article;
use App\Models\KeywordTrackingConfiguration;
use App\Models\ManagedKeyword;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Articles\DomainAllowlistService;
use App\Services\Articles\UrlNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ManagedKeywordService
{
    public const DEFAULT_COUNTRY_CODE = 'ID';

    public const DEFAULT_LOCATION_NAME = 'Indonesia (Umum)';

    public const DEFAULT_LANGUAGE_CODE = 'id';

    public const DEFAULT_SEARCH_DEPTH = 30;

    public function __construct(
        private readonly DomainAllowlistService $allowlistService,
        private readonly UrlNormalizer $urlNormalizer,
        private readonly ManualSerpCheckService $manualCheckService,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Create a new managed keyword with separate Desktop and Mobile tracking configurations (100% free).
     *
     * @param  array{
     *     keyword: string,
     *     target_url?: ?string,
     *     is_active?: bool,
     *     track_desktop?: bool,
     *     track_mobile?: bool,
     *     notes?: ?string
     * }  $data
     *
     * @throws ValidationException
     */
    public function create(array $data, ?User $actor = null, ?string $ipAddress = null): ManagedKeyword
    {
        $keyword = $this->normalizeKeywordText((string) ($data['keyword'] ?? ''));
        if ($keyword === '') {
            throw ValidationException::withMessages([
                'keyword' => 'Keyword wajib diisi.',
            ]);
        }

        $countryCode = self::DEFAULT_COUNTRY_CODE;
        $locationName = self::DEFAULT_LOCATION_NAME;
        $languageCode = self::DEFAULT_LANGUAGE_CODE;
        $searchDepth = self::DEFAULT_SEARCH_DEPTH;

        $keywordHash = ManagedKeyword::hashKeyword($keyword);
        $uniquenessKey = ManagedKeyword::buildActiveUniquenessKey($keywordHash, $countryCode, $languageCode);

        $duplicate = ManagedKeyword::query()
            ->where('active_uniqueness_key', $uniquenessKey)
            ->first();

        if ($duplicate !== null) {
            throw ValidationException::withMessages([
                'keyword' => "Keyword \"{$duplicate->keyword}\" dengan konfigurasi Indonesia (id) sudah terdaftar. Edit entri yang ada untuk mengubah perangkat Desktop/Mobile atau Target URL.",
            ]);
        }

        [$normalizedTargetUrl, $targetUrlHash, $articleId] = $this->validateAndResolveTargetUrl($data['target_url'] ?? null);

        $trackDesktop = (bool) ($data['track_desktop'] ?? true);
        $trackMobile = (bool) ($data['track_mobile'] ?? true);

        if (! $trackDesktop && ! $trackMobile) {
            throw ValidationException::withMessages([
                'track_desktop' => 'Minimal satu perangkat (Desktop atau Mobile) harus diaktifkan.',
            ]);
        }

        $isActive = (bool) ($data['is_active'] ?? true);
        $notes = isset($data['notes']) && trim((string) $data['notes']) !== ''
            ? mb_substr(trim((string) $data['notes']), 0, 2000)
            : null;

        $managedKeyword = DB::transaction(function () use (
            $keyword,
            $keywordHash,
            $uniquenessKey,
            $normalizedTargetUrl,
            $targetUrlHash,
            $articleId,
            $countryCode,
            $locationName,
            $languageCode,
            $searchDepth,
            $isActive,
            $notes,
            $trackDesktop,
            $trackMobile,
            $actor
        ): ManagedKeyword {
            $record = ManagedKeyword::query()->create([
                'keyword' => $keyword,
                'keyword_hash' => $keywordHash,
                'active_uniqueness_key' => $uniquenessKey,
                'target_url' => $normalizedTargetUrl,
                'target_url_hash' => $targetUrlHash,
                'article_id' => $articleId,
                'country_code' => $countryCode,
                'location_name' => $locationName,
                'language_code' => $languageCode,
                'search_depth' => $searchDepth,
                'is_active' => $isActive,
                'notes' => $notes,
                'created_by' => $actor?->id,
                'updated_by' => $actor?->id,
            ]);

            foreach (SerpDevice::all() as $device) {
                $deviceActive = $device === SerpDevice::Desktop ? $trackDesktop : $trackMobile;
                KeywordTrackingConfiguration::query()->create([
                    'managed_keyword_id' => $record->id,
                    'search_engine' => 'google',
                    'country_code' => $countryCode,
                    'location_name' => $locationName,
                    'location_code' => null,
                    'language_code' => $languageCode,
                    'device' => $device,
                    'search_depth' => $searchDepth,
                    'is_active' => $deviceActive,
                ]);
            }

            return $record->load('trackingConfigurations');
        });

        $this->activityLogger->log(
            action: 'serp_keyword.created',
            actor: $actor,
            subject: $managedKeyword,
            metadata: [
                'keyword' => $managedKeyword->keyword,
                'country_code' => $countryCode,
                'language_code' => $languageCode,
                'track_desktop' => $trackDesktop,
                'track_mobile' => $trackMobile,
                'is_active' => $isActive,
            ],
            ipAddress: $ipAddress,
        );

        return $managedKeyword;
    }

    /**
     * Update an existing managed keyword and its Desktop/Mobile configurations.
     *
     * @param  array{
     *     keyword: string,
     *     target_url?: ?string,
     *     is_active?: bool,
     *     track_desktop?: bool,
     *     track_mobile?: bool,
     *     notes?: ?string
     * }  $data
     *
     * @throws ValidationException
     */
    public function update(ManagedKeyword $managedKeyword, array $data, ?User $actor = null, ?string $ipAddress = null): ManagedKeyword
    {
        $keyword = $this->normalizeKeywordText((string) ($data['keyword'] ?? ''));
        if ($keyword === '') {
            throw ValidationException::withMessages([
                'keyword' => 'Keyword wajib diisi.',
            ]);
        }

        $countryCode = $managedKeyword->country_code ?: self::DEFAULT_COUNTRY_CODE;
        $languageCode = $managedKeyword->language_code ?: self::DEFAULT_LANGUAGE_CODE;
        $keywordHash = ManagedKeyword::hashKeyword($keyword);
        $uniquenessKey = ManagedKeyword::buildActiveUniquenessKey($keywordHash, $countryCode, $languageCode);

        $duplicate = ManagedKeyword::query()
            ->where('active_uniqueness_key', $uniquenessKey)
            ->where('id', '!=', $managedKeyword->id)
            ->first();

        if ($duplicate !== null) {
            throw ValidationException::withMessages([
                'keyword' => "Keyword \"{$duplicate->keyword}\" dengan konfigurasi Indonesia (id) sudah digunakan oleh entri lain.",
            ]);
        }

        [$normalizedTargetUrl, $targetUrlHash, $articleId] = $this->validateAndResolveTargetUrl($data['target_url'] ?? null);

        $trackDesktop = (bool) ($data['track_desktop'] ?? true);
        $trackMobile = (bool) ($data['track_mobile'] ?? true);

        if (! $trackDesktop && ! $trackMobile) {
            throw ValidationException::withMessages([
                'track_desktop' => 'Minimal satu perangkat (Desktop atau Mobile) harus diaktifkan.',
            ]);
        }

        $isActive = (bool) ($data['is_active'] ?? true);
        $notes = isset($data['notes']) && trim((string) $data['notes']) !== ''
            ? mb_substr(trim((string) $data['notes']), 0, 2000)
            : null;

        $updated = DB::transaction(function () use (
            $managedKeyword,
            $keyword,
            $keywordHash,
            $uniquenessKey,
            $normalizedTargetUrl,
            $targetUrlHash,
            $articleId,
            $countryCode,
            $languageCode,
            $isActive,
            $notes,
            $trackDesktop,
            $trackMobile,
            $actor
        ): ManagedKeyword {
            $managedKeyword->update([
                'keyword' => $keyword,
                'keyword_hash' => $keywordHash,
                'active_uniqueness_key' => $uniquenessKey,
                'target_url' => $normalizedTargetUrl,
                'target_url_hash' => $targetUrlHash,
                'article_id' => $articleId,
                'is_active' => $isActive,
                'notes' => $notes,
                'updated_by' => $actor?->id,
            ]);

            foreach (SerpDevice::all() as $device) {
                $deviceActive = $device === SerpDevice::Desktop ? $trackDesktop : $trackMobile;
                KeywordTrackingConfiguration::query()->updateOrCreate(
                    [
                        'managed_keyword_id' => $managedKeyword->id,
                        'search_engine' => 'google',
                        'country_code' => $countryCode,
                        'language_code' => $languageCode,
                        'device' => $device->value,
                    ],
                    [
                        'location_name' => self::DEFAULT_LOCATION_NAME,
                        'location_code' => null,
                        'search_depth' => self::DEFAULT_SEARCH_DEPTH,
                        'is_active' => $deviceActive,
                    ]
                );
            }

            return $managedKeyword->fresh(['trackingConfigurations']);
        });

        $this->activityLogger->log(
            action: 'serp_keyword.updated',
            actor: $actor,
            subject: $updated,
            metadata: [
                'keyword' => $updated->keyword,
                'track_desktop' => $trackDesktop,
                'track_mobile' => $trackMobile,
                'is_active' => $isActive,
            ],
            ipAddress: $ipAddress,
        );

        return $updated;
    }

    public function toggleActive(ManagedKeyword $managedKeyword, ?User $actor = null, ?string $ipAddress = null): ManagedKeyword
    {
        $managedKeyword->update([
            'is_active' => ! $managedKeyword->is_active,
            'updated_by' => $actor?->id,
        ]);

        $this->activityLogger->log(
            action: 'serp_keyword.toggled_active',
            actor: $actor,
            subject: $managedKeyword,
            metadata: [
                'keyword' => $managedKeyword->keyword,
                'is_active' => $managedKeyword->is_active,
            ],
            ipAddress: $ipAddress,
        );

        return $managedKeyword->fresh(['trackingConfigurations']);
    }

    /**
     * Soft-delete a keyword while preserving manual observation history and freeing its active uniqueness key.
     */
    public function archive(ManagedKeyword $managedKeyword, ?User $actor = null, ?string $ipAddress = null): void
    {
        DB::transaction(function () use ($managedKeyword, $actor): void {
            $managedKeyword->update([
                'is_active' => false,
                'active_uniqueness_key' => null,
                'updated_by' => $actor?->id,
            ]);
            $managedKeyword->delete();
        });

        $this->activityLogger->log(
            action: 'serp_keyword.archived',
            actor: $actor,
            subject: $managedKeyword,
            metadata: [
                'keyword' => $managedKeyword->keyword,
                'history_preserved' => true,
            ],
            ipAddress: $ipAddress,
        );
    }

    private function normalizeKeywordText(string $raw): string
    {
        $collapsed = preg_replace('/\s+/', ' ', trim($raw)) ?? trim($raw);

        return mb_substr($collapsed, 0, 255);
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: ?int}
     *
     * @throws ValidationException
     */
    private function validateAndResolveTargetUrl(?string $rawUrl): array
    {
        $trimmed = trim((string) ($rawUrl ?? ''));
        if ($trimmed === '') {
            return [null, null, null];
        }

        try {
            $normalized = $this->urlNormalizer->normalize($trimmed);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'target_url' => $e->getMessage(),
            ]);
        }

        $allowedHosts = $this->manualCheckService->resolveCompanyHosts();
        $host = $this->urlNormalizer->extractHost($normalized);

        if ($allowedHosts === [] || ! $this->allowlistService->isHostAllowed($host, $allowedHosts)) {
            throw ValidationException::withMessages([
                'target_url' => 'Target URL harus berasal dari domain perusahaan yang diizinkan pada pengaturan Allowed Hosts.',
            ]);
        }

        $hash = hash('sha256', $normalized);
        $article = Article::query()
            ->where('normalized_url_hash', $hash)
            ->orWhere('normalized_url', $normalized)
            ->orWhere('url', $normalized)
            ->orWhere('url', $normalized.'/')
            ->first();

        return [$normalized, $hash, $article?->id];
    }
}
