<?php

namespace App\Services\Serp;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Jobs\RunSerpRankCheckJob;
use App\Models\KeywordTrackingConfiguration;
use App\Models\ManagedKeyword;
use App\Models\SerpRankSnapshot;
use App\Models\SerpSyncHistory;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class SerpRankSyncService
{
    public const VALID_SCOPES = ['desktop', 'mobile', 'both'];

    public function __construct(
        private readonly SerpProviderManager $providerManager,
        private readonly SerpResultMatcher $resultMatcher,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Queue or execute a SERP ranking check with duplicate-job prevention.
     *
     * @return array{sync: SerpSyncHistory, already_running: bool, provider_unconfigured: bool}
     */
    public function requestSync(
        string $syncType = 'manual',
        string $deviceScope = 'both',
        ?ManagedKeyword $keyword = null,
        ?User $actor = null,
        bool $runSync = false,
        ?string $ipAddress = null,
    ): array {
        $normalizedType = $syncType === 'automatic' ? 'automatic' : 'manual';
        $normalizedScope = in_array($deviceScope, self::VALID_SCOPES, true) ? $deviceScope : 'both';
        $provider = $this->providerManager->activeProvider();

        // Prevent duplicate concurrent checks for the same scope.
        $existingQuery = SerpSyncHistory::query()
            ->whereIn('status', [SerpSyncHistory::STATUS_QUEUED, SerpSyncHistory::STATUS_RUNNING])
            ->where('device_scope', $normalizedScope);

        if ($keyword !== null) {
            $existingQuery->where('managed_keyword_id', $keyword->id);
        } else {
            $existingQuery->whereNull('managed_keyword_id');
        }

        $existing = $existingQuery->latest('id')->first();
        if ($existing !== null) {
            return [
                'sync' => $existing,
                'already_running' => true,
                'provider_unconfigured' => ! $provider->isConfigured(),
            ];
        }

        $configs = $this->resolveTargetConfigurations($normalizedScope, $keyword, $normalizedType);

        if (! $provider->isConfigured()) {
            $history = SerpSyncHistory::query()->create([
                'triggered_by' => $actor?->id,
                'managed_keyword_id' => $keyword?->id,
                'device_scope' => $normalizedScope,
                'provider' => $provider->name(),
                'sync_type' => $normalizedType,
                'status' => SerpSyncHistory::STATUS_FAILED,
                'total_checks' => $configs->count(),
                'completed_checks' => 0,
                'failed_checks' => $configs->count(),
                'api_requests_count' => 0,
                'estimated_cost_usd' => 0,
                'started_at' => now(),
                'finished_at' => now(),
                'duration_ms' => 0,
                'error_code' => 'SERP_PROVIDER_UNCONFIGURED',
                'error_message' => 'Provider SERP belum dikonfigurasi. Lengkapi kredensial provider di backend sebelum menjalankan pemeriksaan.',
                'meta' => [
                    'location' => config('seo.serp.default_location_label', 'Indonesia (Nationwide)'),
                    'provider_configured' => false,
                ],
            ]);

            $this->activityLogger->log(
                action: 'serp_sync.blocked_unconfigured',
                subject: $history,
                actor: $actor,
                metadata: [
                    'provider' => $provider->name(),
                    'device_scope' => $normalizedScope,
                    'managed_keyword_id' => $keyword?->id,
                ],
                ipAddress: $ipAddress,
            );

            return [
                'sync' => $history,
                'already_running' => false,
                'provider_unconfigured' => true,
            ];
        }

        $history = SerpSyncHistory::query()->create([
            'triggered_by' => $actor?->id,
            'managed_keyword_id' => $keyword?->id,
            'device_scope' => $normalizedScope,
            'provider' => $provider->name(),
            'sync_type' => $normalizedType,
            'status' => SerpSyncHistory::STATUS_QUEUED,
            'total_checks' => $configs->count(),
            'completed_checks' => 0,
            'failed_checks' => 0,
            'api_requests_count' => 0,
            'estimated_cost_usd' => 0,
            'meta' => [
                'location' => config('seo.serp.default_location_label', 'Indonesia (Nationwide)'),
                'country_code' => ManagedKeywordService::DEFAULT_COUNTRY_CODE,
                'language_code' => ManagedKeywordService::DEFAULT_LANGUAGE_CODE,
                'depth' => ManagedKeywordService::DEFAULT_SEARCH_DEPTH,
            ],
        ]);

        $this->activityLogger->log(
            action: 'serp_sync.requested',
            subject: $history,
            actor: $actor,
            metadata: [
                'sync_type' => $normalizedType,
                'device_scope' => $normalizedScope,
                'managed_keyword_id' => $keyword?->id,
                'total_checks' => $configs->count(),
                'run_mode' => $runSync ? 'sync' : 'queue',
            ],
            ipAddress: $ipAddress,
        );

        if ($runSync) {
            $this->execute($history);

            return [
                'sync' => $history->fresh(),
                'already_running' => false,
                'provider_unconfigured' => false,
            ];
        }

        RunSerpRankCheckJob::dispatch($history->id);

        return [
            'sync' => $history,
            'already_running' => false,
            'provider_unconfigured' => false,
        ];
    }

    /**
     * Execute a queued SERP rank sync batch.
     * Each tracking configuration (Desktop vs Mobile) runs strictly independently so one failure
     * never blocks or contaminates the other device.
     */
    public function execute(SerpSyncHistory $history): SerpSyncHistory
    {
        $lockKey = sprintf(
            'serp-rank-sync:%s:%s',
            $history->managed_keyword_id ?? 'all',
            $history->device_scope
        );

        $lock = Cache::lock($lockKey, 600);
        if (! $lock->get()) {
            $history->update([
                'status' => SerpSyncHistory::STATUS_FAILED,
                'error_code' => 'SERP_SYNC_LOCKED',
                'error_message' => 'Pemeriksaan SERP lain pada cakupan yang sama sedang berjalan.',
                'finished_at' => now(),
            ]);

            return $history->fresh();
        }

        $startedAt = now();
        $startMicro = microtime(true);

        try {
            $provider = $this->providerManager->activeProvider();
            if (! $provider->isConfigured()) {
                $history->update([
                    'status' => SerpSyncHistory::STATUS_FAILED,
                    'started_at' => $startedAt,
                    'finished_at' => now(),
                    'duration_ms' => 0,
                    'error_code' => 'SERP_PROVIDER_UNCONFIGURED',
                    'error_message' => 'Provider SERP belum dikonfigurasi.',
                ]);

                return $history->fresh();
            }

            $keyword = $history->managed_keyword_id !== null
                ? ManagedKeyword::query()->find($history->managed_keyword_id)
                : null;

            $configs = $this->resolveTargetConfigurations(
                $history->device_scope,
                $keyword,
                $history->sync_type
            );

            $history->update([
                'status' => SerpSyncHistory::STATUS_RUNNING,
                'provider' => $provider->name(),
                'total_checks' => $configs->count(),
                'started_at' => $startedAt,
                'error_code' => null,
                'error_message' => null,
            ]);

            if ($configs->isEmpty()) {
                $history->update([
                    'status' => SerpSyncHistory::STATUS_COMPLETED,
                    'finished_at' => now(),
                    'duration_ms' => (int) round((microtime(true) - $startMicro) * 1000),
                    'meta' => array_merge($history->meta ?? [], ['note' => 'Tidak ada konfigurasi keyword aktif untuk diperiksa.']),
                ]);

                return $history->fresh();
            }

            $allowedHosts = $this->resultMatcher->resolveCompanyHosts();
            $completedChecks = 0;
            $failedChecks = 0;
            $apiRequests = 0;
            $totalCostUsd = 0.0;
            $lastErrorCode = null;
            $lastErrorMessage = null;
            $delayMs = max(0, (int) config('seo.serp.rate_limit_delay_ms', 500));
            $maxPerMinute = max(1, (int) config('seo.serp.max_requests_per_minute', 20));
            $deviceSummary = ['desktop' => ['ok' => 0, 'failed' => 0], 'mobile' => ['ok' => 0, 'failed' => 0]];

            foreach ($configs as $index => $config) {
                if ($index > 0 && $delayMs > 0) {
                    usleep($delayMs * 1000);
                }

                $rateKey = 'serp-provider-rate:'.$provider->name();
                if (RateLimiter::tooManyAttempts($rateKey, $maxPerMinute)) {
                    $failedChecks++;
                    $deviceSummary[$config->device->value]['failed']++;
                    $lastErrorCode = 'SERP_INTERNAL_RATE_LIMIT';
                    $lastErrorMessage = 'Batas laju permintaan SERP internal tercapai. Sisa keyword akan diperiksa pada siklus berikutnya.';

                    $this->recordFailedSnapshot(
                        history: $history,
                        config: $config,
                        providerName: $provider->name(),
                        errorCode: $lastErrorCode,
                        errorMessage: $lastErrorMessage,
                    );

                    continue;
                }

                RateLimiter::hit($rateKey, 60);

                $searchRequest = new SerpSearchRequest(
                    keyword: $config->managedKeyword->keyword,
                    device: $config->device,
                    countryCode: $config->country_code ?: ManagedKeywordService::DEFAULT_COUNTRY_CODE,
                    locationName: $config->location_name ?: ManagedKeywordService::DEFAULT_LOCATION_NAME,
                    locationCode: $config->location_code ?? $provider->indonesiaLocationCode(),
                    languageCode: $config->language_code ?: ManagedKeywordService::DEFAULT_LANGUAGE_CODE,
                    depth: max(10, min((int) $config->search_depth, 30)),
                );

                try {
                    $apiRequests++;
                    $response = $this->fetchWithLimitedRetry($provider, $searchRequest);
                    $match = $this->resultMatcher->match(
                        organicResults: $response->organicResults,
                        depth: $searchRequest->depth,
                        targetUrl: $config->managedKeyword->target_url,
                        overrideAllowedHosts: $allowedHosts,
                    );

                    $checkedAt = now();
                    $snapshotKey = $this->buildSnapshotKey($history->id, $config->id);

                    SerpRankSnapshot::query()->updateOrCreate(
                        ['snapshot_key' => $snapshotKey],
                        [
                            'managed_keyword_id' => $config->managed_keyword_id,
                            'tracking_configuration_id' => $config->id,
                            'sync_history_id' => $history->id,
                            'provider' => $response->provider,
                            'provider_request_id' => $response->providerRequestId,
                            'country_code' => $response->countryCode,
                            'location_name' => $response->locationName,
                            'location_code' => $response->locationCode,
                            'language_code' => $response->languageCode,
                            'device' => $response->device,
                            'search_depth' => $response->depth,
                            'checked_at' => $checkedAt,
                            'status' => $match['status'],
                            'domain_rank' => $match['domain_rank'],
                            'best_article_id' => $match['best_article_id'],
                            'best_url' => $match['best_url'],
                            'best_title' => $match['best_title'],
                            'target_url' => $config->managedKeyword->target_url,
                            'target_url_rank' => $match['target_url_rank'],
                            'target_url_found' => $match['target_url_found'],
                            'matched_urls' => $match['matched_urls'],
                            'total_organic_results_checked' => $match['total_organic_checked'],
                            'cost_usd' => $response->costUsd,
                            'error_code' => null,
                            'error_message' => null,
                        ]
                    );

                    $config->update([
                        'location_code' => $response->locationCode,
                        'last_checked_at' => $checkedAt,
                        'last_status' => $match['status'],
                        'last_domain_rank' => $match['domain_rank'],
                        'last_target_url_rank' => $match['target_url_rank'],
                    ]);

                    $completedChecks++;
                    $deviceSummary[$config->device->value]['ok']++;
                    $totalCostUsd += (float) ($response->costUsd ?? $provider->estimatedCostPerRequestUsd($searchRequest->depth));
                } catch (SerpProviderException $e) {
                    $failedChecks++;
                    $deviceSummary[$config->device->value]['failed']++;
                    $lastErrorCode = $e->errorCode;
                    $lastErrorMessage = $e->safeMessage;

                    $this->recordFailedSnapshot(
                        history: $history,
                        config: $config,
                        providerName: $provider->name(),
                        errorCode: $e->errorCode,
                        errorMessage: $e->safeMessage,
                    );

                    Log::warning('SERP rank check failed for tracking configuration', [
                        'sync_history_id' => $history->id,
                        'tracking_configuration_id' => $config->id,
                        'device' => $config->device->value,
                        'provider' => $provider->name(),
                        'error_code' => $e->errorCode,
                    ]);
                } catch (Throwable $e) {
                    $failedChecks++;
                    $deviceSummary[$config->device->value]['failed']++;
                    $lastErrorCode = 'SERP_UNEXPECTED_ERROR';
                    $lastErrorMessage = 'Terjadi kesalahan internal saat memproses hasil SERP.';

                    $this->recordFailedSnapshot(
                        history: $history,
                        config: $config,
                        providerName: $provider->name(),
                        errorCode: $lastErrorCode,
                        errorMessage: $lastErrorMessage,
                    );

                    Log::error('Unexpected SERP rank check error', [
                        'sync_history_id' => $history->id,
                        'tracking_configuration_id' => $config->id,
                        'device' => $config->device->value,
                        'exception' => $e::class,
                    ]);
                }
            }

            $finalStatus = match (true) {
                $failedChecks === 0 => SerpSyncHistory::STATUS_COMPLETED,
                $completedChecks > 0 => SerpSyncHistory::STATUS_PARTIAL,
                default => SerpSyncHistory::STATUS_FAILED,
            };

            $history->update([
                'status' => $finalStatus,
                'completed_checks' => $completedChecks,
                'failed_checks' => $failedChecks,
                'api_requests_count' => $apiRequests,
                'estimated_cost_usd' => round($totalCostUsd, 6),
                'finished_at' => now(),
                'duration_ms' => (int) round((microtime(true) - $startMicro) * 1000),
                'error_code' => $failedChecks > 0 ? $lastErrorCode : null,
                'error_message' => $failedChecks > 0 ? $lastErrorMessage : null,
                'meta' => array_merge($history->meta ?? [], [
                    'device_summary' => $deviceSummary,
                ]),
            ]);

            return $history->fresh();
        } finally {
            $lock->release();
        }
    }

    /**
     * Limited retry (max 1 retry for retryable transient/rate-limit errors) before failing cleanly.
     *
     * @throws SerpProviderException
     */
    private function fetchWithLimitedRetry(SerpRankProviderInterface $provider, SerpSearchRequest $request): SerpSearchResponse
    {
        $maxAttempts = 2;
        $attempt = 0;

        while (true) {
            $attempt++;
            try {
                return $provider->fetchOrganicResults($request);
            } catch (SerpProviderException $e) {
                if (! $e->retryable || $attempt >= $maxAttempts) {
                    throw $e;
                }

                // Short backoff (skipped in unit tests when delay is 0)
                $delayMs = max(0, (int) config('seo.serp.rate_limit_delay_ms', 500));
                if ($delayMs > 0) {
                    usleep(min($delayMs * 2, 2000) * 1000);
                }
            }
        }
    }

    /**
     * @return EloquentCollection<int, KeywordTrackingConfiguration>
     */
    private function resolveTargetConfigurations(
        string $deviceScope,
        ?ManagedKeyword $keyword,
        string $syncType,
    ): EloquentCollection {
        $query = KeywordTrackingConfiguration::query()
            ->with('managedKeyword')
            ->where('is_active', true);

        if ($deviceScope === SerpDevice::Desktop->value || $deviceScope === SerpDevice::Mobile->value) {
            $query->where('device', $deviceScope);
        }

        if ($keyword !== null) {
            $query->where('managed_keyword_id', $keyword->id);

            // Automatic sync never checks inactive keywords; manual single check also respects active keyword status.
            if ($syncType === 'automatic' || ! $keyword->is_active) {
                $query->whereHas('managedKeyword', static fn ($q) => $q->where('is_active', true));
            }
        } else {
            $query->whereHas('managedKeyword', static fn ($q) => $q->where('is_active', true));
        }

        return $query
            ->orderBy('managed_keyword_id')
            ->orderBy('device')
            ->get();
    }

    private function recordFailedSnapshot(
        SerpSyncHistory $history,
        KeywordTrackingConfiguration $config,
        string $providerName,
        string $errorCode,
        string $errorMessage,
    ): void {
        $checkedAt = now();
        $snapshotKey = $this->buildSnapshotKey($history->id, $config->id);

        SerpRankSnapshot::query()->updateOrCreate(
            ['snapshot_key' => $snapshotKey],
            [
                'managed_keyword_id' => $config->managed_keyword_id,
                'tracking_configuration_id' => $config->id,
                'sync_history_id' => $history->id,
                'provider' => $providerName,
                'provider_request_id' => null,
                'country_code' => $config->country_code ?: ManagedKeywordService::DEFAULT_COUNTRY_CODE,
                'location_name' => $config->location_name ?: ManagedKeywordService::DEFAULT_LOCATION_NAME,
                'location_code' => $config->location_code,
                'language_code' => $config->language_code ?: ManagedKeywordService::DEFAULT_LANGUAGE_CODE,
                'device' => $config->device,
                'search_depth' => $config->search_depth ?: ManagedKeywordService::DEFAULT_SEARCH_DEPTH,
                'checked_at' => $checkedAt,
                'status' => SerpCheckStatus::Failed,
                'domain_rank' => null,
                'best_article_id' => null,
                'best_url' => null,
                'best_title' => null,
                'target_url' => $config->managedKeyword->target_url,
                'target_url_rank' => null,
                'target_url_found' => false,
                'matched_urls' => [],
                'total_organic_results_checked' => 0,
                'cost_usd' => 0,
                'error_code' => $errorCode,
                'error_message' => $errorMessage,
            ]
        );

        // Record failed check status cleanly without treating it as 30+ or not_found.
        $config->update([
            'last_checked_at' => $checkedAt,
            'last_status' => SerpCheckStatus::Failed,
        ]);
    }

    private function buildSnapshotKey(int $syncHistoryId, int $trackingConfigId): string
    {
        return hash('sha256', "serp_sync:{$syncHistoryId}:config:{$trackingConfigId}");
    }
}
