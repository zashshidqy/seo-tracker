<?php

namespace App\Http\Controllers;

use App\Enums\AuditStatus;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Models\Article;
use App\Models\Audit;
use App\Models\AuditCheck;
use App\Models\SeoIssue;
use App\Services\Seo\NativeSeoIntelligenceService;
use App\Services\Tenancy\TenantContextService;
use App\Services\Websites\WebsiteAccessService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SeoAnalysisController extends Controller
{
    public function __construct(
        private readonly NativeSeoIntelligenceService $intelligence,
        private readonly TenantContextService $tenantContext,
        private readonly WebsiteAccessService $websiteAccess,
    ) {}

    /**
     * Dedicated SEO Audit Hub (`/seo-analysis`):
     * Strictly focused on internal HTML SEO audits, prominent audit coverage,
     * issues by priority, immutable audit history, and audit actions.
     * (Organic Search / GSC Overview lives strictly on `/dashboard`.)
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $activeCompany = $this->tenantContext->resolveActiveCompany($user, $request);
        $activeWebsite = $this->websiteAccess->resolveSelectedWebsite($request);
        $accessibleWebsites = $this->websiteAccess->accessibleWebsites($user);

        $activeTab = (string) $request->query('tab', 'overview');
        if (! in_array($activeTab, ['overview', 'site-audit', 'pages', 'issues'], true)) {
            $activeTab = 'overview';
        }

        $pageTypeFilter = (string) $request->query('page_type', 'all');
        $search = trim((string) $request->query('q', ''));

        $overview = $this->intelligence->websiteOverview($activeCompany, $activeWebsite);

        // Compute authoritative audit score, coverage %, passed checks, and priority breakdown
        $latestAudits = Article::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->when($activeWebsite !== null, function ($q) use ($activeWebsite): void {
                $q->where(function ($sub) use ($activeWebsite): void {
                    $sub->where('website_id', $activeWebsite->id)
                        ->orWhereNull('website_id');
                });
            })
            ->where('is_active', true)
            ->with(['latestAudit:id,article_id,status,seo_score,coverage_pct,completed_at'])
            ->get()
            ->map(static fn (Article $a): ?Audit => $a->latestAudit)
            ->filter(static fn (?Audit $a): bool => $a !== null && in_array($a->status, [AuditStatus::Completed, AuditStatus::Partial], true))
            ->values();

        $auditIds = $latestAudits->pluck('id')->all();
        $scores = $latestAudits->pluck('seo_score')->filter(static fn (mixed $v): bool => $v !== null);
        $overallScore = $scores->isNotEmpty() ? round((float) $scores->avg(), 1) : null;
        $lastAuditedAt = $latestAudits->max('completed_at');

        $passedChecks = $auditIds !== []
            ? AuditCheck::query()->whereIn('audit_id', $auditIds)->where('status', CheckStatus::Pass->value)->count()
            : 0;

        $severityCounts = SeoIssue::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->whereIn('status', [IssueStatus::Open->value, IssueStatus::InProgress->value])
            ->selectRaw('severity, COUNT(*) as cnt')
            ->groupBy('severity')
            ->pluck('cnt', 'severity');

        $issuesByPriority = [
            'critical' => (int) ($severityCounts[IssueSeverity::Critical->value] ?? 0),
            'high' => (int) ($severityCounts[IssueSeverity::High->value] ?? 0),
            'medium' => (int) ($severityCounts[IssueSeverity::Medium->value] ?? 0),
            'low' => (int) ($severityCounts[IssueSeverity::Low->value] ?? 0),
        ];

        $totalPages = (int) $overview['total_pages'];
        $auditedPages = (int) $overview['audited_pages'];
        $coveragePct = $totalPages > 0 ? round(($auditedPages / $totalPages) * 100, 1) : 0.0;

        $totalSnapshots = Audit::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->count();

        $recentAuditsLimit = $activeTab === 'site-audit' ? 25 : 6;
        $recentAudits = Audit::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->with(['article:id,title,normalized_url,wp_post_type'])
            ->latest('id')
            ->limit($recentAuditsLimit)
            ->get();

        $allPages = $activeTab === 'pages'
            ? Article::query()
                ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
                ->when($activeWebsite !== null, function ($q) use ($activeWebsite): void {
                    $q->where(function ($sub) use ($activeWebsite): void {
                        $sub->where('website_id', $activeWebsite->id)
                            ->orWhereNull('website_id');
                    });
                })
                ->where('is_active', true)
                ->when($search !== '', function ($q) use ($search): void {
                    $q->where(function ($sub) use ($search): void {
                        $sub->where('title', 'like', "%{$search}%")
                            ->orWhere('normalized_url', 'like', "%{$search}%");
                    });
                })
                ->with(['latestAudit'])
                ->latest('id')
                ->limit(100)
                ->get()
                ->map(function (Article $article): array {
                    $typeKey = $this->intelligence->classifyPageType($article);

                    return [
                        'article' => $article,
                        'page_type' => $typeKey,
                        'page_type_label' => NativeSeoIntelligenceService::PAGE_TYPES[$typeKey] ?? 'Other Public Pages',
                    ];
                })
                ->when(
                    $pageTypeFilter !== 'all' && array_key_exists($pageTypeFilter, NativeSeoIntelligenceService::PAGE_TYPES),
                    fn ($col) => $col->where('page_type', $pageTypeFilter)->values()
                )
            : collect();

        $openIssues = $activeTab === 'issues'
            ? SeoIssue::query()
                ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
                ->whereIn('status', [IssueStatus::Open->value, IssueStatus::InProgress->value])
                ->with(['audit.article:id,title,normalized_url'])
                ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END")
                ->latest('id')
                ->limit(30)
                ->get()
            : collect();

        $auditPillars = array_values(array_filter(
            $overview['pillars'],
            static fn (array $p): bool => $p['key'] !== 'search_performance'
        ));

        return view('seo-analysis.index', [
            'activeWebsite' => $activeWebsite,
            'accessibleWebsites' => $accessibleWebsites,
            'activeTab' => $activeTab,
            'overview' => $overview,
            'auditPillars' => $auditPillars,
            'auditSummary' => [
                'overall_score' => $overallScore,
                'audited_pages' => $auditedPages,
                'total_pages' => $totalPages,
                'unaudited_pages' => max(0, $totalPages - $auditedPages),
                'coverage_pct' => $coveragePct,
                'total_snapshots' => $totalSnapshots,
                'passed_checks' => $passedChecks,
                'open_issues_total' => array_sum($issuesByPriority),
                'issues_by_priority' => $issuesByPriority,
                'last_audited_at' => $lastAuditedAt,
            ],
            'recentAudits' => $recentAudits,
            'pages' => $allPages,
            'openIssues' => $openIssues,
            'pageTypes' => NativeSeoIntelligenceService::PAGE_TYPES,
            'pageTypeFilter' => $pageTypeFilter,
            'search' => $search,
        ]);
    }
}
