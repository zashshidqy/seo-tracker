<?php

namespace App\Http\Controllers;

use App\Enums\IssueStatus;
use App\Models\Article;
use App\Models\Audit;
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

    public function index(Request $request): View
    {
        $user = $request->user();
        $activeCompany = $this->tenantContext->resolveActiveCompany($user, $request);
        $activeWebsite = $this->websiteAccess->resolveSelectedWebsite($request);

        $activeTab = (string) $request->query('tab', 'overview');
        if (! in_array($activeTab, ['overview', 'site-audit', 'pages', 'issues'], true)) {
            $activeTab = 'overview';
        }

        $pageTypeFilter = (string) $request->query('page_type', 'all');
        $search = trim((string) $request->query('q', ''));

        $overview = $this->intelligence->websiteOverview($activeCompany, $activeWebsite);

        $recentAudits = Audit::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->with(['article:id,title,normalized_url,wp_post_type'])
            ->latest('id')
            ->limit(15)
            ->get();

        $allPages = Article::query()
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
            );

        $openIssues = SeoIssue::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->where('status', IssueStatus::Open->value)
            ->with(['audit.article:id,title,normalized_url'])
            ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END")
            ->latest('id')
            ->limit(25)
            ->get();

        return view('seo-analysis.index', [
            'activeWebsite' => $activeWebsite,
            'activeTab' => $activeTab,
            'overview' => $overview,
            'recentAudits' => $recentAudits,
            'pages' => $allPages,
            'openIssues' => $openIssues,
            'pageTypes' => NativeSeoIntelligenceService::PAGE_TYPES,
            'pageTypeFilter' => $pageTypeFilter,
            'search' => $search,
        ]);
    }
}
