<?php

namespace App\Services\Ai;

use App\Enums\AiAnalysisStatus;
use App\Enums\AiRequestType;
use App\Models\AiSeoAnalysis;
use App\Models\Article;
use App\Models\User;
use App\Services\ActivityLogger;

class GeminiSeoAssistantService
{
    public function __construct(
        private readonly AiConfigurationService $configService,
        private readonly AiInputSanitizer $sanitizer,
        private readonly GeminiPromptBuilder $promptBuilder,
        private readonly GeminiClient $geminiClient,
        private readonly GeminiResponseParser $responseParser,
        private readonly AiQuotaService $quotaService,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Execute a bounded, privacy-gated, cache-aware, and quota-enforced AI SEO analysis.
     * NEVER modifies audits.seo_score or WordPress content.
     */
    public function analyze(
        Article $article,
        User $user,
        AiRequestType $requestType,
        bool $includeGscQueries = false,
        ?string $manualExcerpt = null,
        ?string $ipAddress = null,
        int $baseBackoffMs = 200,
    ): AiSeoAnalysis {
        $settings = $this->configService->settings();
        $readiness = $this->configService->readinessState();

        // 1. Pre-flight gates (never deduct credits and never call provider)
        if ($readiness === 'disabled' || $readiness === 'not_configured') {
            $errorCode = $readiness === 'disabled' ? 'AI_DISABLED' : 'MISSING_API_KEY';
            $message = $readiness === 'disabled'
                ? 'Fitur AI SEO Assistant sedang dinonaktifkan oleh administrator (AI_FEATURE_ENABLED=false).'
                : 'GEMINI_API_KEY belum dikonfigurasi pada server. Hubungi administrator untuk mengaktifkan Gemini API.';

            return new AiSeoAnalysis([
                'article_id' => $article->id,
                'user_id' => $user->id,
                'provider' => $settings['provider'],
                'model' => $settings['model'],
                'request_type' => $requestType,
                'prompt_version' => $settings['prompt_version'],
                'status' => AiAnalysisStatus::NotConfigured,
                'error_code' => $errorCode,
                'error_message' => $message,
                'from_cache' => false,
                'credit_consumed' => false,
            ]);
        }

        if ($readiness === 'consent_required') {
            return new AiSeoAnalysis([
                'article_id' => $article->id,
                'user_id' => $user->id,
                'provider' => $settings['provider'],
                'model' => $settings['model'],
                'request_type' => $requestType,
                'prompt_version' => $settings['prompt_version'],
                'status' => AiAnalysisStatus::ConsentRequired,
                'error_code' => 'CONSENT_REQUIRED',
                'error_message' => 'Persetujuan pengiriman data ke Google Gemini API belum diaktifkan (AI_DATA_SHARING_APPROVED=false). Konten tidak dikirim ke API eksternal.',
                'from_cache' => false,
                'credit_consumed' => false,
            ]);
        }

        // 2. Extract and sanitize clean article context (bounded to max_input_chars, no raw HTML)
        $context = $this->sanitizer->extractArticleContext(
            article: $article,
            includeGscQueries: $includeGscQueries,
            maxInputChars: $settings['max_input_chars'],
            manualExcerpt: $manualExcerpt,
        );

        $inputHash = $this->computeInputHash(
            articleId: $article->id,
            requestType: $requestType,
            model: $settings['model'],
            promptVersion: $settings['prompt_version'],
            context: $context,
            includeGscQueries: $includeGscQueries,
        );

        // 3. Cache lookup (cache hit NEVER deducts an internal credit)
        $cacheCutoff = now()->subHours($settings['cache_ttl_hours']);
        $cached = AiSeoAnalysis::query()
            ->where('input_hash', $inputHash)
            ->where('status', AiAnalysisStatus::Completed->value)
            ->whereNotNull('result_json')
            ->where('created_at', '>=', $cacheCutoff)
            ->latest('id')
            ->first();

        if ($cached !== null) {
            $this->quotaService->recordCacheHit($user);

            $historyRecord = AiSeoAnalysis::query()->create([
                'article_id' => $article->id,
                'user_id' => $user->id,
                'provider' => $settings['provider'],
                'model' => $settings['model'],
                'request_type' => $requestType,
                'prompt_version' => $settings['prompt_version'],
                'input_hash' => $inputHash,
                'included_gsc_queries' => $includeGscQueries && $context['gsc_queries'] !== [],
                'from_cache' => true,
                'credit_consumed' => false,
                'result_json' => $cached->result_json,
                'input_tokens' => null,
                'output_tokens' => null,
                'total_tokens' => null,
                'status' => AiAnalysisStatus::Completed,
                'duration_ms' => 0,
            ]);

            $this->activityLogger->log(
                action: 'ai.analysis_cache_hit',
                actor: $user,
                subject: $historyRecord,
                metadata: [
                    'article_id' => $article->id,
                    'request_type' => $requestType->value,
                    'model' => $settings['model'],
                ],
                ipAddress: $ipAddress,
            );

            return $historyRecord;
        }

        // 4. Atomic quota reservation (prevents parallel requests from exceeding daily limit)
        try {
            $this->quotaService->reserveCredit($user);
        } catch (AiQuotaExhaustedException $exception) {
            return new AiSeoAnalysis([
                'article_id' => $article->id,
                'user_id' => $user->id,
                'provider' => $settings['provider'],
                'model' => $settings['model'],
                'request_type' => $requestType,
                'prompt_version' => $settings['prompt_version'],
                'input_hash' => $inputHash,
                'status' => AiAnalysisStatus::QuotaExhausted,
                'error_code' => 'QUOTA_EXHAUSTED',
                'error_message' => $exception->getMessage(),
                'from_cache' => false,
                'credit_consumed' => false,
            ]);
        }

        // 5. Build structured prompt and call Gemini API outside DB lock
        $payload = $this->promptBuilder->buildPayload(
            requestType: $requestType,
            context: $context,
            maxOutputTokens: $settings['max_output_tokens'],
        );

        $startedAt = microtime(true);

        try {
            $rawResponse = $this->geminiClient->generateContent(
                payload: $payload,
                modelOverride: $settings['model'],
                baseBackoffMs: $baseBackoffMs,
            );
            $parsed = $this->responseParser->parse($rawResponse, $requestType);
        } catch (AiProviderException $exception) {
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $isRateLimited = $exception->isRateLimited();

            // Release reserved credit on provider error (failed request NEVER deducts credit)
            $this->quotaService->releaseCreditOnFailure($user, $isRateLimited);

            $failedRecord = AiSeoAnalysis::query()->create([
                'article_id' => $article->id,
                'user_id' => $user->id,
                'provider' => $settings['provider'],
                'model' => $settings['model'],
                'request_type' => $requestType,
                'prompt_version' => $settings['prompt_version'],
                'input_hash' => $inputHash,
                'included_gsc_queries' => $includeGscQueries && $context['gsc_queries'] !== [],
                'from_cache' => false,
                'credit_consumed' => false,
                'result_json' => null,
                'input_tokens' => null,
                'output_tokens' => null,
                'total_tokens' => null,
                'status' => $isRateLimited ? AiAnalysisStatus::RateLimited : AiAnalysisStatus::Failed,
                'error_code' => $exception->errorCode,
                'error_message' => $exception->getMessage(),
                'duration_ms' => $durationMs,
            ]);

            $this->activityLogger->log(
                action: 'ai.analysis_failed',
                actor: $user,
                subject: $failedRecord,
                metadata: [
                    'article_id' => $article->id,
                    'request_type' => $requestType->value,
                    'model' => $settings['model'],
                    'error_code' => $exception->errorCode,
                ],
                ipAddress: $ipAddress,
            );

            return $failedRecord;
        }

        // 6. Commit credit & save immutable analysis snapshot
        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $usage = $parsed['usage'];

        $this->quotaService->commitCredit($user, $usage['input_tokens'], $usage['output_tokens']);

        $completedRecord = AiSeoAnalysis::query()->create([
            'article_id' => $article->id,
            'user_id' => $user->id,
            'provider' => $settings['provider'],
            'model' => $settings['model'],
            'request_type' => $requestType,
            'prompt_version' => $settings['prompt_version'],
            'input_hash' => $inputHash,
            'included_gsc_queries' => $includeGscQueries && $context['gsc_queries'] !== [],
            'from_cache' => false,
            'credit_consumed' => true,
            'result_json' => $parsed['result'],
            'input_tokens' => $usage['input_tokens'],
            'output_tokens' => $usage['output_tokens'],
            'total_tokens' => $usage['total_tokens'],
            'status' => AiAnalysisStatus::Completed,
            'duration_ms' => $durationMs,
        ]);

        $this->activityLogger->log(
            action: 'ai.analysis_completed',
            actor: $user,
            subject: $completedRecord,
            metadata: [
                'article_id' => $article->id,
                'request_type' => $requestType->value,
                'model' => $settings['model'],
                'input_tokens' => $usage['input_tokens'],
                'output_tokens' => $usage['output_tokens'],
            ],
            ipAddress: $ipAddress,
        );

        return $completedRecord;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function computeInputHash(
        int $articleId,
        AiRequestType $requestType,
        string $model,
        string $promptVersion,
        array $context,
        bool $includeGscQueries,
    ): string {
        $canonical = json_encode([
            'article_id' => $articleId,
            'request_type' => $requestType->value,
            'model' => $model,
            'prompt_version' => $promptVersion,
            'title' => $context['title'] ?? '',
            'focus_keyword' => $context['focus_keyword'] ?? '',
            'h1' => $context['h1'] ?? [],
            'h2' => $context['h2'] ?? [],
            'content_excerpt' => $context['content_excerpt'] ?? '',
            'include_gsc' => $includeGscQueries,
            'gsc_queries' => $includeGscQueries ? ($context['gsc_queries'] ?? []) : [],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return hash('sha256', $canonical);
    }
}
