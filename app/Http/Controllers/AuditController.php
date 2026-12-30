<?php

namespace App\Http\Controllers;

use App\Enums\AuditStatus;
use App\Enums\CheckCategory;
use App\Models\Article;
use App\Models\Audit;
use App\Services\Articles\DomainAllowlistService;
use App\Services\Seo\AuditComparisonService;
use App\Services\Seo\Scoring\SeoScoringService;
use App\Services\Seo\SeoAuditService;
use App\Services\Seo\SeoIssueExplanationCatalog;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AuditController extends Controller
{
    public function __construct(
        private readonly SeoAuditService $auditService,
        private readonly DomainAllowlistService $allowlistService,
        private readonly SeoScoringService $scoringService,
        private readonly AuditComparisonService $comparisonService,
        private readonly TenantContextService $tenantContext,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Audit::class);

        $activeCompany = $this->tenantContext->resolveActiveCompany($request->user(), $request);
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        $audits = Audit::query()
            ->with(['article:id,title,normalized_url', 'user:id,name'])
            ->withCount('issues')
            ->when($activeCompany !== null, fn ($query) => $query->where('company_id', $activeCompany->id))
            ->when($search !== '', function ($query) use ($search): void {
                $query->whereHas('article', function ($articleQuery) use ($search): void {
                    $articleQuery->where('title', 'like', "%{$search}%")
                        ->orWhere('normalized_url', 'like', "%{$search}%");
                });
            })
            ->when(in_array($status, AuditStatus::values(), true), fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('audits.index', [
            'audits' => $audits,
            'statuses' => AuditStatus::cases(),
            'filters' => [
                'q' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function store(Request $request, Article $article): RedirectResponse
    {
        Gate::authorize('audit', $article);
        $this->tenantContext->assertBelongsToActiveCompany($request->user(), $article->company_id, $request);

        if (! $this->allowlistService->isUrlAllowed($article->normalized_url)) {
            return redirect()
                ->route('articles.index')
                ->with('error', 'Audit ditolak karena host artikel tidak berada dalam domain allowlist aktif.');
        }

        $runSync = $request->input('run_mode', 'queue') === 'sync';
        $audit = $this->auditService->requestAudit($article, $request->user(), $runSync, $request->ip());

        if ($runSync) {
            return redirect()
                ->route('audits.show', $audit)
                ->with('status', "Audit SEO selesai dijalankan dengan status: {$audit->status->label()}.");
        }

        return redirect()
            ->route('audits.show', $audit)
            ->with('status', 'Audit SEO berhasil masuk antrean (queued). Jalankan queue worker untuk memproses.');
    }

    public function show(Request $request, Audit $audit): View
    {
        Gate::authorize('view', $audit);
        $this->tenantContext->assertBelongsToActiveCompany($request->user(), $audit->company_id ?? $audit->article?->company_id, $request);

        $audit->load(['article', 'user:id,name', 'checks', 'issues']);

        $categorySummary = [];
        foreach (CheckCategory::cases() as $category) {
            $categoryChecks = $audit->checks->where('category', $category);
            $evaluatedPossible = (float) $categoryChecks
                ->filter(static fn ($c): bool => $c->status?->countsTowardDenominator() ?? false)
                ->sum('score_possible');
            $awarded = (float) $categoryChecks
                ->filter(static fn ($c): bool => $c->status?->countsTowardDenominator() ?? false)
                ->sum('score_awarded');

            $categorySummary[] = [
                'category' => $category,
                'awarded' => round($awarded, 2),
                'possible' => round($evaluatedPossible, 2),
                'max_weight' => $category->maxWeight(),
                'pct' => $evaluatedPossible > 0 ? round(($awarded / $evaluatedPossible) * 100, 1) : null,
            ];
        }

        $scoreBand = $this->scoringService->resolveBand($audit->seo_score, $audit->isProvisional());

        return view('audits.show', [
            'audit' => $audit,
            'categorySummary' => $categorySummary,
            'scoreBand' => $scoreBand,
            'explanationCatalog' => app(SeoIssueExplanationCatalog::class),
        ]);
    }

    public function status(Request $request, Audit $audit): JsonResponse
    {
        Gate::authorize('view', $audit);
        $this->tenantContext->assertBelongsToActiveCompany($request->user(), $audit->company_id ?? $audit->article?->company_id, $request);

        $isTerminal = ! in_array($audit->status, [AuditStatus::Queued, AuditStatus::Running], true);

        return response()->json([
            'id' => $audit->id,
            'status' => $audit->status->value,
            'label' => $audit->status->label(),
            'is_terminal' => $isTerminal,
            'seo_score' => $audit->seo_score,
            'error_code' => $audit->error_code,
            'completed_at' => $audit->completed_at?->toIso8601String(),
        ]);
    }

    public function compare(Request $request): View
    {
        Gate::authorize('compare', Audit::class);

        $activeCompany = $this->tenantContext->resolveActiveCompany($request->user(), $request);
        $requestedArticleId = (int) $request->query('article_id', 0);

        $selectedArticle = $requestedArticleId > 0
            ? Article::query()
                ->publishedPosts()
                ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
                ->whereHas('audits')
                ->select(['id', 'title', 'url', 'normalized_url', 'focus_keyword', 'focus_keyword_source'])
                ->find($requestedArticleId)
            : Article::query()
                ->publishedPosts()
                ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
                ->whereHas('audits')
                ->orderByDesc('updated_at')
                ->select(['id', 'title', 'url', 'normalized_url', 'focus_keyword', 'focus_keyword_source'])
                ->first();

        $selectedArticleId = (int) ($selectedArticle?->id ?? 0);

        $snapshots = $selectedArticleId > 0
            ? Audit::query()
                ->where('article_id', $selectedArticleId)
                ->latest('id')
                ->get(['id', 'article_id', 'status', 'seo_score', 'coverage_pct', 'scoring_version', 'created_at'])
            : collect();

        $targetId = (int) $request->query('target_audit_id', $snapshots->first()?->id ?? 0);
        $baseId = (int) $request->query('base_audit_id', $snapshots->skip(1)->first()?->id ?? 0);

        $comparison = null;
        if ($baseId > 0 && $targetId > 0 && $baseId !== $targetId) {
            $baseAudit = Audit::query()->where('article_id', $selectedArticleId)->find($baseId);
            $targetAudit = Audit::query()->where('article_id', $selectedArticleId)->find($targetId);

            if ($baseAudit !== null && $targetAudit !== null) {
                $comparison = $this->comparisonService->compare($baseAudit, $targetAudit);
            }
        }

        return view('audits.compare', [
            'selectedArticle' => $selectedArticle,
            'selectedArticleId' => $selectedArticleId,
            'snapshots' => $snapshots,
            'baseAuditId' => $baseId,
            'targetAuditId' => $targetId,
            'comparison' => $comparison,
        ]);
    }
}
