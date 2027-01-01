<?php

namespace App\Http\Controllers;

use App\Enums\IssueStatus;
use App\Models\Article;
use App\Models\Audit;
use App\Models\GscConnection;
use App\Models\SeoIssue;
use App\Services\Seo\NativeSeoIntelligenceService;
use App\Services\Seo\SeoOverviewDashboardService;
use App\Services\Shared\PeriodRangeService;
use App\Services\Tenancy\TenantContextService;
use App\Services\Websites\WebsiteAccessService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SeoAnalysisController extends Controller
{
    public function __construct(
        private readonly NativeSeoIntelligenceService $intelligence,
        private readonly SeoOverviewDashboardService $overviewDashboard,
        private readonly PeriodRangeService $periodRangeService,
        private readonly TenantContextService $tenantContext,
        private readonly WebsiteAccessService $websiteAccess,
    ) {}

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

        $periodRange = $this->periodRangeService->resolve(
            rawPeriod: is_string($request->query('period')) ? $request->query('period') : null,
            rawStartDate: trim((string) $request->query('start_date', '')),
            rawEndDate: trim((string) $request->query('end_date', '')),
            timezone: (string) config('app.timezone', 'Asia/Jakarta'),
            maxHistoryMonths: 16,
        );

        $compareEnabled = $request->query('compare', '1') !== '0';

        $dashboard = $this->overviewDashboard->build(
            company: $activeCompany,
            website: $activeWebsite,
            periodRange: $periodRange,
            options: [
                'page_q' => (string) $request->query('page_q', ''),
                'page_sort' => (string) $request->query('page_sort', 'clicks'),
                'page_dir' => (string) $request->query('page_dir', 'desc'),
                'page_page' => (int) $request->query('pages_page', 1),
                'query_q' => (string) $request->query('query_q', ''),
                'query_sort' => (string) $request->query('query_sort', 'clicks'),
                'query_dir' => (string) $request->query('query_dir', 'desc'),
                'query_page' => (int) $request->query('queries_page', 1),
                'opportunity_type' => (string) $request->query('opp', 'all'),
                'compare' => $compareEnabled,
            ],
        );

        $pageTypeFilter = (string) $request->query('page_type', 'all');
        $search = trim((string) $request->query('q', ''));

        // Keep secondary technical tabs lean: only load heavy collections when those tabs are opened (or minimal counts for badges)
        $overview = $activeTab !== 'overview'
            ? $this->intelligence->websiteOverview($activeCompany, $activeWebsite)
            : null;

        $recentAuditsCount = Audit::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->count();

        $recentAudits = $activeTab === 'site-audit'
            ? Audit::query()
                ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
                ->with(['article:id,title,normalized_url,wp_post_type'])
                ->latest('id')
                ->limit(25)
                ->get()
            : collect();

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
                ->where('status', IssueStatus::Open->value)
                ->with(['audit.article:id,title,normalized_url'])
                ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END")
                ->latest('id')
                ->limit(25)
                ->get()
            : collect();

        $canManageWebsite = $this->websiteAccess->canManage($user, $activeWebsite);
        $gscConnection = $dashboard['gsc_status']['connection'] ?? null;
        $canSyncGsc = $activeWebsite !== null
            && ($dashboard['gsc_status']['connected'] ?? false)
            && $user->can('sync', [GscConnection::class, $gscConnection]);

        return view('seo-analysis.index', [
            'activeWebsite' => $activeWebsite,
            'accessibleWebsites' => $accessibleWebsites,
            'canManageWebsite' => $canManageWebsite,
            'canSyncGsc' => $canSyncGsc,
            'activeTab' => $activeTab,
            'periodRange' => $periodRange,
            'dashboard' => $dashboard,
            'overview' => $overview,
            'recentAudits' => $recentAudits,
            'recentAuditsCount' => $recentAuditsCount,
            'pages' => $allPages,
            'openIssues' => $openIssues,
            'pageTypes' => NativeSeoIntelligenceService::PAGE_TYPES,
            'pageTypeFilter' => $pageTypeFilter,
            'search' => $search,
        ]);
    }
}
