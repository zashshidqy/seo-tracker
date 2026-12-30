<?php

namespace App\Http\Controllers;

use App\Enums\IssueStatus;
use App\Models\Article;
use App\Models\Audit;
use App\Models\KeywordInventoryItem;
use App\Models\SeoIssue;
use App\Services\Ranking\RankingBetaSettingsService;
use App\Services\Tenancy\TenantContextService;
use App\Services\Websites\WebsiteAccessService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SeoToolsController extends Controller
{
    public function __construct(
        private readonly TenantContextService $tenantContext,
        private readonly WebsiteAccessService $websiteAccess,
        private readonly RankingBetaSettingsService $rankingBetaSettings,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $activeCompany = $this->tenantContext->resolveActiveCompany($user, $request);
        $activeWebsite = $this->websiteAccess->resolveSelectedWebsite($request);

        $articlesCount = Article::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->publishedPosts()
            ->count();

        $auditsCount = Audit::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->count();

        $openIssuesCount = SeoIssue::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id))
            ->where('status', IssueStatus::Open->value)
            ->count();

        $keywordsCount = $activeWebsite !== null
            ? KeywordInventoryItem::query()->where('website_id', $activeWebsite->id)->count()
            : 0;

        $tools = [
            [
                'key' => 'seo_checker',
                'name' => 'SEO Checker',
                'icon' => 'bi-search',
                'purpose' => 'Audit teknis on-page artikel (meta title, description, heading, focus keyword, canonical, dan gambar).',
                'status' => number_format($auditsCount).' audit tercatat · '.number_format($articlesCount).' artikel aktif',
                'cta_label' => 'Buka SEO Checker',
                'route' => route('audits.index'),
                'variant' => 'primary',
            ],
            [
                'key' => 'seo_issues',
                'name' => 'SEO Issues',
                'icon' => 'bi-exclamation-triangle',
                'purpose' => 'Daftar temuan masalah SEO yang diprioritaskan agar tim tahu apa yang harus segera diperbaiki.',
                'status' => $openIssuesCount > 0 ? number_format($openIssuesCount).' issue perlu ditangani' : 'Tidak ada issue terbuka',
                'cta_label' => 'Tinjau SEO Issues',
                'route' => route('seo-issues.index'),
                'variant' => $openIssuesCount > 0 ? 'warning' : 'pass',
            ],
            [
                'key' => 'audit_history',
                'name' => 'Audit History & Compare',
                'icon' => 'bi-clock-history',
                'purpose' => 'Bandingkan skor SEO sebelum dan sesudah perbaikan artikel untuk melihat progres nyata.',
                'status' => $auditsCount >= 2 ? 'Siap dibandingkan' : 'Jalankan minimal 2 audit pada artikel yang sama',
                'cta_label' => 'Bandingkan Histori',
                'route' => route('audits.compare'),
                'variant' => 'info',
            ],
            [
                'key' => 'keyword_inventory',
                'name' => 'Keyword Inventory',
                'icon' => 'bi-key-fill',
                'purpose' => 'Kelola daftar keyword website dari Google Search Console, input manual, dan analisis artikel.',
                'status' => $activeWebsite ? number_format($keywordsCount).' keyword pada '.$activeWebsite->name : 'Tambahkan website terlebih dahulu',
                'cta_label' => 'Buka Keyword Inventory',
                'route' => route('keyword-inventory.index'),
                'variant' => 'info',
            ],
        ];

        if ($this->rankingBetaSettings->isEnabled()) {
            $tools[] = [
                'key' => 'ranking_monitor',
                'name' => 'Ranking Monitor (Beta)',
                'icon' => 'bi-bar-chart-steps',
                'purpose' => 'Catat dan pantau posisi organik artikel pada Desktop dan Mobile secara terpisah.',
                'status' => 'Beta · Indonesia (Nationwide)',
                'cta_label' => 'Buka Ranking Monitor',
                'route' => route('ranking-monitor.index'),
                'variant' => 'warning',
            ];
        }

        if ((bool) config('seo.features.ai_assistant', false)) {
            $tools[] = [
                'key' => 'ai_assistant',
                'name' => 'AI SEO Assistant',
                'icon' => 'bi-stars',
                'purpose' => 'Rekomendasi optimasi konten dan penjelasan temuan audit menggunakan Gemini AI.',
                'status' => 'Aktif · Terintegrasi dengan kuota AI',
                'cta_label' => 'Buka AI Assistant',
                'route' => route('ai.assistant.index'),
                'variant' => 'info',
            ];
        }

        return view('seo-tools.index', [
            'tools' => $tools,
            'activeWebsite' => $activeWebsite,
        ]);
    }
}
