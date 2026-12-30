<?php

namespace App\Http\Controllers;

use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Http\Requests\Seo\UpdateSeoIssueStatusRequest;
use App\Models\SeoIssue;
use App\Services\Seo\SeoIssueExplanationCatalog;
use App\Services\Seo\SeoIssueService;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SeoIssueController extends Controller
{
    public function __construct(
        private readonly SeoIssueService $issueService,
        private readonly TenantContextService $tenantContext,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', SeoIssue::class);

        $activeCompany = $this->tenantContext->resolveActiveCompany($request->user(), $request);
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));
        $severity = trim((string) $request->query('severity', ''));

        $issues = SeoIssue::query()
            ->with(['audit.article:id,title,normalized_url'])
            ->when($activeCompany !== null, fn ($query) => $query->where('company_id', $activeCompany->id))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('issue_key', 'like', "%{$search}%")
                        ->orWhereHas('audit.article', function ($articleQuery) use ($search): void {
                            $articleQuery->where('title', 'like', "%{$search}%")
                                ->orWhere('normalized_url', 'like', "%{$search}%");
                        });
                });
            })
            ->when(in_array($status, IssueStatus::values(), true), fn ($query) => $query->where('status', $status))
            ->when(in_array($severity, IssueSeverity::values(), true), fn ($query) => $query->where('severity', $severity))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('seo-issues.index', [
            'issues' => $issues,
            'statuses' => IssueStatus::cases(),
            'severities' => IssueSeverity::cases(),
            'filters' => [
                'q' => $search,
                'status' => $status,
                'severity' => $severity,
            ],
        ]);
    }

    public function show(Request $request, SeoIssue $issue): View
    {
        Gate::authorize('view', $issue);
        $this->tenantContext->assertBelongsToActiveCompany($request->user(), $issue->company_id ?? $issue->audit?->company_id, $request);

        $issue->load(['audit.article', 'histories' => fn ($query) => $query->with('user:id,name')->latest('id')]);

        $catalog = app(SeoIssueExplanationCatalog::class);

        return view('seo-issues.show', [
            'issue' => $issue,
            'statuses' => IssueStatus::cases(),
            'explanation' => $catalog->forKey((string) $issue->issue_key),
            'priorityLabel' => $catalog->priorityLabel($issue->severity),
            'severityGuide' => $catalog->severityGuide(),
        ]);
    }

    public function update(UpdateSeoIssueStatusRequest $request, SeoIssue $issue): RedirectResponse
    {
        $this->tenantContext->assertBelongsToActiveCompany($request->user(), $issue->company_id ?? $issue->audit?->company_id, $request);

        $newStatus = IssueStatus::from((string) $request->validated('status'));

        $this->issueService->updateStatus(
            issue: $issue,
            newStatus: $newStatus,
            actor: $request->user(),
            note: $request->validated('note'),
            ipAddress: $request->ip()
        );

        return redirect()
            ->route('seo-issues.show', $issue)
            ->with('status', "Status SEO issue berhasil diperbarui menjadi {$newStatus->label()}.");
    }
}
