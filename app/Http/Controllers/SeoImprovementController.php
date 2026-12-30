<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\SeoImprovementLog;
use App\Models\SeoIssue;
use App\Services\Seo\SeoImprovementTrackingService;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SeoImprovementController extends Controller
{
    public function __construct(
        private readonly SeoImprovementTrackingService $trackingService,
        private readonly TenantContextService $tenantContext,
    ) {}

    public function store(Request $request, Article $article): RedirectResponse
    {
        Gate::authorize('update', $article);
        $this->tenantContext->assertBelongsToActiveCompany($request->user(), $article->company_id, $request);

        $validated = $request->validate([
            'action_taken' => ['required', 'string', 'max:255'],
            'seo_issue_id' => ['nullable', 'integer', 'exists:seo_issues,id'],
            'notes' => ['nullable', 'string', 'max:1500'],
        ]);

        $issue = null;
        if (! empty($validated['seo_issue_id'])) {
            $issue = SeoIssue::query()
                ->where('id', (int) $validated['seo_issue_id'])
                ->whereHas('audit', fn ($q) => $q->where('article_id', $article->id))
                ->first();
        }

        $this->trackingService->recordImplementation(
            article: $article,
            actor: $request->user(),
            actionTaken: (string) $validated['action_taken'],
            issue: $issue,
            notes: $validated['notes'] ?? null,
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('articles.show', $article)
            ->with('status', 'Catatan perbaikan SEO berhasil direkam dengan baseline audit saat ini. Klik "Validate Fix" setelah perubahan tayang di website.');
    }

    public function validateFix(Request $request, SeoImprovementLog $improvementLog): RedirectResponse
    {
        $article = $improvementLog->article;
        abort_if($article === null, 404);

        Gate::authorize('audit', $article);
        $this->tenantContext->assertBelongsToActiveCompany($request->user(), $article->company_id, $request);

        $updated = $this->trackingService->validateFix(
            log: $improvementLog,
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('articles.show', $article)
            ->with('status', 'Validasi perbaikan selesai: '.$updated->outcomeLabel().'.');
    }
}
