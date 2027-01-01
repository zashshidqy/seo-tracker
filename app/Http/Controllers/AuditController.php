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

        if ($request->input('return_to') === 'article') {
            return redirect()
                ->route('articles.show', $article);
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

        $auditStatus = $audit->status ?? AuditStatus::Queued;
        $isTerminal = $auditStatus->isTerminal();
        $tz = (string) config('app.timezone', 'Asia/Jakarta');

        $stage = match ($auditStatus) {
            AuditStatus::Queued => 'queued',
            AuditStatus::Running => 'running',
            AuditStatus::Completed, AuditStatus::Partial => 'completed',
            AuditStatus::Failed, AuditStatus::Blocked, AuditStatus::Cancelled => 'failed',
        };

        $displayLabel = match ($auditStatus) {
            AuditStatus::Queued => 'Antrean',
            AuditStatus::Running => 'Memeriksa',
            default => $auditStatus->label(),
        };

        $badgeVariant = match ($auditStatus) {
            AuditStatus::Queued => 'neutral',
            AuditStatus::Running => 'info',
            AuditStatus::Completed => 'pass',
            AuditStatus::Partial => 'warning',
            AuditStatus::Failed, AuditStatus::Blocked => 'fail',
            AuditStatus::Cancelled => 'neutral',
        };

        $startRef = $audit->started_at ?? $audit->created_at;
        $endRef = $isTerminal ? ($audit->completed_at ?? $audit->updated_at ?? now()) : now();
        $elapsedSeconds = $startRef ? max(0, (int) $startRef->diffInSeconds($endRef)) : 0;
        $queuedSeconds = ($auditStatus === AuditStatus::Queued && $audit->created_at !== null)
            ? max(0, (int) $audit->created_at->diffInSeconds(now()))
            : 0;
        $queueWarning = $auditStatus === AuditStatus::Queued && $queuedSeconds >= 25;

        // Coverage MUST be null/'—' unless the audit actually completed/partial (never misleading 0.0% or failed value)
        $hasResult = in_array($auditStatus, [AuditStatus::Completed, AuditStatus::Partial], true);
        $hasCoverage = $hasResult && $audit->coverage_pct !== null && (float) $audit->coverage_pct > 0.0;
        $coveragePct = $hasCoverage ? round((float) $audit->coverage_pct, 1) : null;

        $safeError = filled($audit->error_message)
            ? trim((string) preg_replace(
                ['/ya29\.[A-Za-z0-9\-_.]+/i', '/1\/\/[A-Za-z0-9\-_.]+/i', '/GOCSPX-[A-Za-z0-9\-_.]+/i', '/Bearer\s+\S+/i'],
                '[REDACTED]',
                (string) $audit->error_message
            ))
            : null;

        return response()->json([
            'id' => $audit->id,
            'article_id' => $audit->article_id,
            'status' => $auditStatus->value,
            'stage' => $stage,
            'label' => $displayLabel,
            'badge_variant' => $badgeVariant,
            'is_terminal' => $isTerminal,
            'seo_score' => $audit->seo_score !== null ? round((float) $audit->seo_score, 1) : null,
            'seo_score_formatted' => $audit->seo_score !== null ? number_format((float) $audit->seo_score, 1) : '—',
            'coverage_pct' => $coveragePct,
            'coverage_formatted' => $coveragePct !== null ? number_format($coveragePct, 1).'%' : '—',
            'error_code' => $audit->error_code,
            'error_message' => $safeError,
            'created_at' => $audit->created_at?->toIso8601String(),
            'started_at' => ($audit->started_at ?? $audit->created_at)?->toIso8601String(),
            'completed_at' => $audit->completed_at?->toIso8601String(),
            'completed_at_formatted' => $audit->completed_at?->timezone($tz)->format('d M Y H:i')
                ?? ($auditStatus === AuditStatus::Running ? 'Memeriksa...' : ($isTerminal ? '—' : 'Menunggu')),
            'elapsed_seconds' => $elapsedSeconds,
            'queued_seconds' => $queuedSeconds,
            'queue_warning' => $queueWarning,
            'queue_warning_message' => $queueWarning
                ? 'Audit menunggu cukup lama di antrean. Periksa apakah queue worker (php artisan queue:work) sedang berjalan.'
                : null,
            'detail_url' => route('audits.show', $audit),
            'rules_version' => $audit->scoring_version ?: (string) config('seo.scoring.version', '1.0'),
            'crawler_version' => $audit->crawler_version ?: '1.0',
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
