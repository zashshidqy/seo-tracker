<?php

namespace App\Http\Controllers;

use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Models\Article;
use App\Models\KeywordInventoryItem;
use App\Models\ManagedKeyword;
use App\Models\SeoIssue;
use App\Models\SerpRankSnapshot;
use App\Services\Dashboard\DashboardSummaryService;
use App\Services\Monitoring\SystemHealthService;
use App\Services\Ranking\RankingBetaSettingsService;
use App\Services\Tenancy\TenantContextService;
use App\Services\Websites\WebsiteAccessService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        DashboardSummaryService $summaryService,
        SystemHealthService $healthService,
        RankingBetaSettingsService $rankingBetaSettings,
        TenantContextService $tenantContext,
        WebsiteAccessService $websiteAccess,
    ): View {
        $user = $request->user();
        $activeCompany = $tenantContext->resolveActiveCompany($user, $request);
        $activeWebsite = $websiteAccess->resolveSelectedWebsite($request);
        $summary = $summaryService->getSummary($activeCompany, $activeWebsite);
        $canManageWebsite = $websiteAccess->canManage($user, $activeWebsite);

        // Build honest, actionable "Yang Perlu Dilakukan" checklist from actual DB state
        $actionItems = [];

        if ($activeCompany !== null && $activeWebsite === null) {
            $actionItems[] = [
                'priority' => 'high',
                'icon' => 'bi-globe2',
                'title' => 'Tambahkan website pertama Anda',
                'description' => 'Hubungkan domain website perusahaan agar sistem dapat memeriksa SEO artikel dan data pencarian.',
                'cta_label' => 'Tambah Website',
                'cta_url' => route('websites.index'),
            ];
        } elseif ($activeWebsite !== null) {
            if (! $activeWebsite->isVerified()) {
                $actionItems[] = [
                    'priority' => 'high',
                    'icon' => 'bi-patch-check',
                    'title' => "Verifikasi kepemilikan {$activeWebsite->name}",
                    'description' => 'Selesaikan verifikasi Meta Tag, DNS TXT, atau HTML File untuk mengaktifkan koneksi penuh.',
                    'cta_label' => 'Verifikasi Website',
                    'cta_url' => route('websites.show', $activeWebsite),
                ];
            }

            if (! $activeWebsite->isGscConnected() && $activeWebsite->gsc_connection_status !== 'manual_csv') {
                $actionItems[] = [
                    'priority' => 'medium',
                    'icon' => 'bi-google',
                    'title' => 'Hubungkan Google Search Console',
                    'description' => 'Aktifkan Service Account, OAuth, atau Import CSV agar metrik Clicks, Impressions, dan CTR tampil akurat.',
                    'cta_label' => 'Hubungkan GSC',
                    'cta_url' => route('websites.show', $activeWebsite),
                ];
            }
        }

        $articlesCount = Article::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->publishedPosts()
            ->count();

        $criticalOpenIssues = SeoIssue::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->where('status', IssueStatus::Open->value)
            ->whereIn('severity', [IssueSeverity::Critical->value, IssueSeverity::High->value])
            ->count();

        $missingMetaIssues = SeoIssue::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->where('status', IssueStatus::Open->value)
            ->where('issue_key', 'like', '%meta_description%')
            ->count();

        $brokenOrLinkIssues = SeoIssue::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->where('status', IssueStatus::Open->value)
            ->where(function ($q): void {
                $q->where('issue_key', 'like', '%link%')
                    ->orWhere('issue_key', 'like', '%http_status%')
                    ->orWhere('issue_key', 'like', '%canonical%');
            })
            ->count();

        if ($articlesCount === 0) {
            $actionItems[] = [
                'priority' => 'medium',
                'icon' => 'bi-file-earmark-plus',
                'title' => 'Tambahkan atau sinkronkan halaman website',
                'description' => 'Impor halaman dari Sitemap, WordPress, atau CSV untuk mulai menjalankan audit SEO mandiri.',
                'cta_label' => 'Kelola Halaman',
                'cta_url' => route('articles.index'),
            ];
        }

        if ($missingMetaIssues > 0) {
            $actionItems[] = [
                'priority' => 'high',
                'icon' => 'bi-card-text',
                'title' => number_format($missingMetaIssues).' halaman perlu perbaikan meta description',
                'description' => 'Fakta terdeteksi dari audit HTML: meta description kosong atau tidak optimal memengaruhi CTR di Google.',
                'cta_label' => 'Perbaiki Meta',
                'cta_url' => route('seo-issues.index', ['status' => 'open']),
            ];
        }

        if ($brokenOrLinkIssues > 0) {
            $actionItems[] = [
                'priority' => 'high',
                'icon' => 'bi-link-45deg',
                'title' => number_format($brokenOrLinkIssues).' temuan internal link, canonical, atau status HTTP',
                'description' => 'Periksa struktur link dan kesehatan teknis halaman agar crawler dapat mengindeks dengan baik.',
                'cta_label' => 'Tinjau Teknis',
                'cta_url' => route('seo-issues.index', ['status' => 'open']),
            ];
        }

        if ($criticalOpenIssues > 0) {
            $actionItems[] = [
                'priority' => 'high',
                'icon' => 'bi-exclamation-triangle-fill',
                'title' => number_format($criticalOpenIssues).' masalah SEO prioritas tinggi terbuka',
                'description' => 'Tinjau daftar issue kritikal & tinggi yang paling berdampak pada kualitas SEO halaman Anda.',
                'cta_label' => 'Tangani SEO Issues',
                'cta_url' => route('seo-issues.index'),
            ];
        }

        $keywordCount = $activeWebsite !== null
            ? KeywordInventoryItem::query()->where('website_id', $activeWebsite->id)->count()
            : 0;

        $rankingOverview = null;
        if ($rankingBetaSettings->isEnabled()) {
            $activeKeywords = ManagedKeyword::query()
                ->with(['trackingConfigurations' => static fn ($q) => $q->with('latestSnapshot')])
                ->where('is_active', true)
                ->get();

            $desktopFound = 0;
            $mobileFound = 0;
            foreach ($activeKeywords as $kw) {
                $dSnap = $kw->configurationFor(SerpDevice::Desktop)?->latestSnapshot;
                $mSnap = $kw->configurationFor(SerpDevice::Mobile)?->latestSnapshot;
                if ($dSnap?->status === SerpCheckStatus::Found) {
                    $desktopFound++;
                }
                if ($mSnap?->status === SerpCheckStatus::Found) {
                    $mobileFound++;
                }
            }

            $latestCheckedAt = SerpRankSnapshot::query()->max('checked_at');

            $rankingOverview = [
                'total_keywords' => $activeKeywords->count(),
                'desktop_found' => $desktopFound,
                'mobile_found' => $mobileFound,
                'latest_checked_at' => $latestCheckedAt ? CarbonImmutable::parse((string) $latestCheckedAt) : null,
            ];
        }

        return view('dashboard.index', [
            'user' => $user,
            'gsc' => $summary['gsc'],
            'audit' => $summary['audit'],
            'system' => $summary['system'],
            'health' => $healthService->snapshot(),
            'rankingOverview' => $rankingOverview,
            'activeWebsite' => $activeWebsite,
            'canManageWebsite' => $canManageWebsite,
            'actionItems' => array_slice($actionItems, 0, 4),
            'keywordCount' => $keywordCount,
        ]);
    }
}
