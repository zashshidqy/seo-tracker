<?php

namespace App\Http\Controllers;

use App\Models\GscConnection;
use App\Services\Seo\SeoOverviewDashboardService;
use App\Services\Shared\PeriodRangeService;
use App\Services\Tenancy\TenantContextService;
use App\Services\Websites\WebsiteAccessService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        SeoOverviewDashboardService $overviewDashboard,
        PeriodRangeService $periodRangeService,
        TenantContextService $tenantContext,
        WebsiteAccessService $websiteAccess,
    ): View {
        $user = $request->user();
        $activeCompany = $tenantContext->resolveActiveCompany($user, $request);
        $activeWebsite = $websiteAccess->resolveSelectedWebsite($request);
        $accessibleWebsites = $websiteAccess->accessibleWebsites($user);

        $periodRange = $periodRangeService->resolve(
            rawPeriod: is_string($request->query('period')) ? $request->query('period') : null,
            rawStartDate: trim((string) $request->query('start_date', '')),
            rawEndDate: trim((string) $request->query('end_date', '')),
            timezone: (string) config('app.timezone', 'Asia/Jakarta'),
            maxHistoryMonths: 16,
        );

        $compareEnabled = $request->query('compare', '1') !== '0';

        $dashboard = $overviewDashboard->build(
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

        $canManageWebsite = $websiteAccess->canManage($user, $activeWebsite);
        $gscConnection = $dashboard['gsc_status']['connection'] ?? null;
        $canSyncGsc = $activeWebsite !== null
            && ($dashboard['gsc_status']['connected'] ?? false)
            && $user->can('sync', [GscConnection::class, $gscConnection]);

        return view('dashboard.index', [
            'user' => $user,
            'activeWebsite' => $activeWebsite,
            'accessibleWebsites' => $accessibleWebsites,
            'canManageWebsite' => $canManageWebsite,
            'canSyncGsc' => $canSyncGsc,
            'periodRange' => $periodRange,
            'dashboard' => $dashboard,
        ]);
    }
}
