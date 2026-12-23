<?php

namespace App\Http\Controllers;

use App\Enums\AiAnalysisStatus;
use App\Enums\AiRequestType;
use App\Http\Requests\Ai\RunAiAnalysisRequest;
use App\Models\AiSeoAnalysis;
use App\Models\Article;
use App\Services\Ai\AiConfigurationService;
use App\Services\Ai\AiQuotaService;
use App\Services\Ai\GeminiSeoAssistantService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AiSeoAssistantController extends Controller
{
    public function __construct(
        private readonly AiConfigurationService $configService,
        private readonly AiQuotaService $quotaService,
        private readonly GeminiSeoAssistantService $assistantService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', AiSeoAnalysis::class);

        $user = $request->user();
        $settings = $this->configService->settings();
        $readiness = $this->configService->readinessState();
        $dailySummary = $this->quotaService->getUserDailySummary($user);

        $hasArticles = Article::query()->publishedPosts()->exists();
        $requestedArticleId = (int) $request->query('article_id', old('article_id', 0));
        $selectedRequestType = AiRequestType::tryFrom((string) $request->query('request_type', old('request_type', AiRequestType::FullAnalysis->value)))
            ?? AiRequestType::FullAnalysis;

        $activeAnalysis = null;
        $requestedAnalysisId = (int) $request->query('analysis_id', 0);
        if ($requestedAnalysisId > 0) {
            $candidate = AiSeoAnalysis::query()->with('article:id,title,url,normalized_url,focus_keyword,focus_keyword_source')->find($requestedAnalysisId);
            if ($candidate !== null && $user->can('view', $candidate)) {
                $activeAnalysis = $candidate;
                $requestedArticleId = (int) $candidate->article_id;
                $selectedRequestType = $candidate->request_type;
            }
        }

        $selectedArticle = $requestedArticleId > 0
            ? Article::query()
                ->publishedPosts()
                ->select(['id', 'title', 'url', 'normalized_url', 'focus_keyword', 'focus_keyword_source'])
                ->find($requestedArticleId)
            : null;

        // History strictly scoped to the authenticated user's own analyses.
        $history = AiSeoAnalysis::query()
            ->with('article:id,title,url')
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(15)
            ->get();

        return view('ai.assistant', [
            'settings' => $settings,
            'readiness' => $readiness,
            'dailySummary' => $dailySummary,
            'hasArticles' => $hasArticles,
            'selectedArticle' => $selectedArticle,
            'requestTypes' => AiRequestType::cases(),
            'selectedRequestType' => $selectedRequestType,
            'activeAnalysis' => $activeAnalysis,
            'history' => $history,
            'canAnalyze' => $user->can('create', AiSeoAnalysis::class),
        ]);
    }

    public function analyze(RunAiAnalysisRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $article = Article::query()->publishedPosts()->findOrFail((int) $validated['article_id']);
        $requestType = AiRequestType::from((string) $validated['request_type']);

        $analysis = $this->assistantService->analyze(
            article: $article,
            user: $request->user(),
            requestType: $requestType,
            includeGscQueries: $request->boolean('include_gsc_queries', false),
            manualExcerpt: $validated['manual_excerpt'] ?? null,
            ipAddress: $request->ip(),
        );

        if (! $analysis->exists) {
            return redirect()
                ->route('ai.assistant.index', [
                    'article_id' => $article->id,
                    'request_type' => $requestType->value,
                ])
                ->with('error', $analysis->error_message ?: 'Permintaan AI tidak dapat diproses.');
        }

        $redirect = redirect()->route('ai.assistant.index', [
            'article_id' => $article->id,
            'request_type' => $requestType->value,
            'analysis_id' => $analysis->id,
        ]);

        if ($analysis->status === AiAnalysisStatus::Completed) {
            $statusMsg = $analysis->from_cache
                ? 'Hasil analisis diambil dari cache yang masih valid (0 kredit terpakai).'
                : 'Analisis AI selesai diproses (1 kredit internal digunakan).';

            return $redirect->with('status', $statusMsg);
        }

        return $redirect->with('error', $analysis->error_message ?: 'Permintaan ke Google Gemini API gagal (0 kredit terpakai).');
    }

    public function show(AiSeoAnalysis $analysis): RedirectResponse
    {
        Gate::authorize('view', $analysis);

        return redirect()->route('ai.assistant.index', [
            'article_id' => $analysis->article_id,
            'request_type' => $analysis->request_type->value,
            'analysis_id' => $analysis->id,
        ]);
    }
}
