<?php

namespace App\Services\Seo;

use App\Enums\AuditStatus;
use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Models\Article;
use App\Models\Audit;
use App\Models\AuditCheck;
use App\Models\Company;
use App\Models\GscPerformanceRow;
use App\Models\SeoIssue;
use App\Models\Website;
use Illuminate\Support\Collection;

/**
 * Native SEO Intelligence Engine — 100% independent of WordPress, Yoast SEO, or Rank Math.
 *
 * Computes transparent, versioned 5-pillar indicators strictly from crawled HTML checks,
 * site architecture signals, and verified Google Search Console metrics (when available).
 * Never fabricates data and never claims to be an official Google Ranking Score.
 */
class NativeSeoIntelligenceService
{
    public const ENGINE_VERSION = 'native-seo-v2.0';

    public const PAGE_TYPES = [
        'articles' => 'Articles',
        'pages' => 'Pages',
        'services' => 'Services',
        'products' => 'Products',
        'other' => 'Other Public Pages',
    ];

    /**
     * Classify any public URL/Article into a universal website page category
     * without depending on WordPress post types or SEO plugins.
     */
    public function classifyPageType(Article $article): string
    {
        $wpType = strtolower(trim((string) ($article->wp_post_type ?? '')));
        if ($wpType === 'product') {
            return 'products';
        }
        if ($wpType === 'page') {
            return 'pages';
        }

        $path = strtolower((string) parse_url((string) $article->normalized_url, PHP_URL_PATH));
        $trimmed = trim($path, '/');

        if ($trimmed === '' || preg_match('#^(about|tentang|contact|kontak|faq|privacy|terms|profil|profile|karir|career)(/|$)#', $trimmed) === 1) {
            return 'pages';
        }

        if (preg_match('#(^|/)(product|products|produk|shop|store|katalog|catalog)(/|$)#', $trimmed) === 1) {
            return 'products';
        }

        if (preg_match('#(^|/)(service|services|layanan|jasa|solusi|solution|solutions|pricing|harga)(/|$)#', $trimmed) === 1) {
            return 'services';
        }

        if ($wpType === 'post' || preg_match('#(^|/)(blog|artikel|article|articles|news|berita|insight|insights|guide|panduan|tips)(/|$)#', $trimmed) === 1) {
            return 'articles';
        }

        if ($wpType === '') {
            return 'other';
        }

        return 'other';
    }

    /**
     * Compute website-level Native SEO Intelligence overview:
     * 5 transparent pillars + universal page inventory counts + concrete site-wide facts.
     *
     * @return array{
     *     engine_version: string,
     *     disclaimer: string,
     *     pillars: list<array{key: string, label: string, score: ?float, status: string, variant: string, summary: string, data_source: string}>,
     *     page_counts: array<string, int>,
     *     total_pages: int,
     *     audited_pages: int,
     *     architecture_facts: array{duplicate_titles: int, missing_meta_issues: int, low_internal_link_pages: int, open_critical_high: int, open_total: int}
     * }
     */
    public function websiteOverview(?Company $company, ?Website $website): array
    {
        $articlesQuery = Article::query()
            ->when($company !== null, fn ($q) => $q->where('company_id', $company->id))
            ->when($website !== null, function ($q) use ($website): void {
                $q->where(function ($sub) use ($website): void {
                    $sub->where('website_id', $website->id)
                        ->orWhereNull('website_id');
                });
            })
            ->where('is_active', true)
            ->with(['latestAudit.checks']);

        /** @var Collection<int, Article> $articles */
        $articles = $articlesQuery->get();

        $pageCounts = array_fill_keys(array_keys(self::PAGE_TYPES), 0);
        $latestCompletedAuditIds = [];
        $titleFrequency = [];
        $lowInternalLinkPages = 0;

        foreach ($articles as $article) {
            $type = $this->classifyPageType($article);
            $pageCounts[$type] = ($pageCounts[$type] ?? 0) + 1;

            $normalizedTitle = mb_strtolower(trim((string) ($article->title ?? '')), 'UTF-8');
            if ($normalizedTitle !== '') {
                $titleFrequency[$normalizedTitle] = ($titleFrequency[$normalizedTitle] ?? 0) + 1;
            }

            $audit = $article->latestAudit;
            if ($audit !== null && in_array($audit->status, [AuditStatus::Completed, AuditStatus::Partial], true)) {
                $latestCompletedAuditIds[] = $audit->id;

                $linkChecks = $audit->checks->where('category', CheckCategory::Link);
                $hasLowLinks = $linkChecks->contains(static fn (AuditCheck $check): bool => in_array($check->status, [CheckStatus::Fail, CheckStatus::Warning], true));
                if ($hasLowLinks) {
                    $lowInternalLinkPages++;
                }
            }
        }

        $duplicateTitles = count(array_filter($titleFrequency, static fn (int $cnt): bool => $cnt > 1));

        $checks = $latestCompletedAuditIds !== []
            ? AuditCheck::query()->whereIn('audit_id', $latestCompletedAuditIds)->get()
            : collect();

        $technicalScore = $this->computeCategoryScore($checks, [CheckCategory::Technical]);
        $onPageScore = $this->computeCategoryScore($checks, [CheckCategory::Metadata, CheckCategory::Image]);
        $contentScore = $this->computeCategoryScore($checks, [CheckCategory::Content, CheckCategory::Keyword]);
        $architectureScore = $this->computeArchitectureScore($checks, $articles->count(), $duplicateTitles);
        $searchPerformance = $this->computeSearchPerformancePillar($website);

        $issuesBase = SeoIssue::query()
            ->when($company !== null, fn ($q) => $q->where('company_id', $company->id))
            ->where('status', IssueStatus::Open->value);

        $openTotal = (clone $issuesBase)->count();
        $openCriticalHigh = (clone $issuesBase)
            ->whereIn('severity', [IssueSeverity::Critical->value, IssueSeverity::High->value])
            ->count();
        $missingMetaIssues = (clone $issuesBase)
            ->where('issue_key', 'like', '%meta_description%')
            ->count();

        $pillars = [
            $this->formatPillar(
                key: 'technical_health',
                label: 'Technical Health',
                score: $technicalScore,
                summary: $technicalScore !== null
                    ? 'HTTP status, canonical, robots, HTTPS, & sinyal teknis HTML.'
                    : 'Jalankan audit pada minimal 1 halaman untuk menghitung indikator teknis.',
                dataSource: 'Native HTML Crawler',
            ),
            $this->formatPillar(
                key: 'on_page_health',
                label: 'On-Page Health',
                score: $onPageScore,
                summary: $onPageScore !== null
                    ? 'Title tag, meta description, H1, & alt attribute gambar.'
                    : 'Belum ada hasil pemeriksaan metadata & gambar.',
                dataSource: 'Native HTML Parser',
            ),
            $this->formatPillar(
                key: 'content_signals',
                label: 'Content Signals',
                score: $contentScore,
                summary: $contentScore !== null
                    ? 'Struktur heading, panjang konten, & sinyal keterbacaan mandiri (tanpa wajib Yoast).'
                    : 'Belum ada hasil pemeriksaan struktur konten.',
                dataSource: 'Native Content Engine',
            ),
            $this->formatPillar(
                key: 'architecture_health',
                label: 'Website Architecture',
                score: $architectureScore,
                summary: $architectureScore !== null
                    ? "Internal links & duplikasi judul ({$duplicateTitles} judul duplikat, {$lowInternalLinkPages} halaman link lemah)."
                    : 'Belum cukup halaman teraudit untuk evaluasi arsitektur.',
                dataSource: 'Internal Link & Title Audit',
            ),
            $searchPerformance,
        ];

        return [
            'engine_version' => self::ENGINE_VERSION,
            'disclaimer' => 'Indikator ini merupakan evaluasi internal berbasis aturan terbuka SEO TRACKER ('.self::ENGINE_VERSION.'), independen dari plugin Yoast/Rank Math, dan BUKAN Google Ranking Score.',
            'pillars' => $pillars,
            'page_counts' => $pageCounts,
            'total_pages' => $articles->count(),
            'audited_pages' => count($latestCompletedAuditIds),
            'architecture_facts' => [
                'duplicate_titles' => $duplicateTitles,
                'missing_meta_issues' => $missingMetaIssues,
                'low_internal_link_pages' => $lowInternalLinkPages,
                'open_critical_high' => $openCriticalHigh,
                'open_total' => $openTotal,
            ],
        ];
    }

    /**
     * Categorize an Audit's checks into transparent, evidence-based finding groups:
     * Critical, Needs Improvement, Optimization Opportunities, and Passed.
     *
     * @return array{
     *     critical: list<array<string, mixed>>,
     *     needs_improvement: list<array<string, mixed>>,
     *     optimization_opportunities: list<array<string, mixed>>,
     *     passed: list<array<string, mixed>>,
     *     pillars: list<array<string, mixed>>
     * }
     */
    public function categorizeAuditFindings(?Audit $audit): array
    {
        $empty = [
            'critical' => [],
            'needs_improvement' => [],
            'optimization_opportunities' => [],
            'passed' => [],
            'pillars' => [],
        ];

        if ($audit === null) {
            return $empty;
        }

        $audit->loadMissing(['checks', 'issues']);
        $issuesByKey = $audit->issues->keyBy('issue_key');

        $buckets = [
            'critical' => [],
            'needs_improvement' => [],
            'optimization_opportunities' => [],
            'passed' => [],
        ];

        foreach ($audit->checks as $check) {
            $issue = $issuesByKey->get($check->check_key);
            $severity = $issue?->severity;

            $evidenceType = match ($check->status) {
                CheckStatus::Fail => 'Detected Fact',
                CheckStatus::Warning => 'Potential Issue',
                CheckStatus::NotApplicable, CheckStatus::Error => 'Content Recommendation',
                CheckStatus::Pass => 'Detected Fact',
            };

            $item = [
                'check_key' => $check->check_key,
                'category' => $check->category?->label() ?? ucfirst((string) $check->category?->value),
                'status' => $check->status?->value ?? 'unknown',
                'status_label' => $check->status?->label() ?? 'Unknown',
                'evidence_type' => $evidenceType,
                'severity' => $severity?->value ?? ($check->status === CheckStatus::Fail ? 'high' : 'low'),
                'message' => (string) ($check->message ?? ''),
                'recommendation' => (string) ($check->recommendation ?? ''),
                'score_awarded' => (float) $check->score_awarded,
                'score_possible' => (float) $check->score_possible,
                'details' => is_array($check->details) ? $check->details : [],
                'issue_id' => $issue?->id,
                'issue_status' => $issue?->status?->value,
            ];

            if ($check->status === CheckStatus::Pass) {
                $buckets['passed'][] = $item;
            } elseif ($check->status === CheckStatus::Fail && in_array($severity, [IssueSeverity::Critical, IssueSeverity::High, null], true)) {
                $buckets['critical'][] = $item;
            } elseif (in_array($check->status, [CheckStatus::Fail, CheckStatus::Warning], true)) {
                $buckets['needs_improvement'][] = $item;
            } else {
                $buckets['optimization_opportunities'][] = $item;
            }
        }

        $checks = $audit->checks;
        $pillars = [
            $this->formatPillar('technical_health', 'Technical Health', $this->computeCategoryScore($checks, [CheckCategory::Technical]), 'HTTP, canonical, robots, HTTPS.', 'HTML Crawler'),
            $this->formatPillar('on_page_health', 'On-Page Health', $this->computeCategoryScore($checks, [CheckCategory::Metadata, CheckCategory::Image]), 'Title, meta description, alt.', 'HTML Parser'),
            $this->formatPillar('content_signals', 'Content Signals', $this->computeCategoryScore($checks, [CheckCategory::Content, CheckCategory::Keyword]), 'Heading, konten, keyword signals.', 'Content Engine'),
            $this->formatPillar('architecture_health', 'Link & Architecture', $this->computeCategoryScore($checks, [CheckCategory::Link]), 'Internal & external links.', 'Link Audit'),
        ];

        return [
            ...$buckets,
            'pillars' => $pillars,
        ];
    }

    /**
     * @param  Collection<int, AuditCheck>  $checks
     * @param  list<CheckCategory>  $categories
     */
    private function computeCategoryScore(Collection $checks, array $categories): ?float
    {
        $categoryValues = array_map(static fn (CheckCategory $c): string => $c->value, $categories);
        $filtered = $checks->filter(static fn (AuditCheck $check): bool => in_array($check->category?->value, $categoryValues, true)
            && (float) $check->score_possible > 0);

        $possible = (float) $filtered->sum('score_possible');
        if ($possible <= 0.0) {
            return null;
        }

        $awarded = (float) $filtered->sum('score_awarded');

        return round(min(100.0, max(0.0, ($awarded / $possible) * 100.0)), 1);
    }

    /**
     * @param  Collection<int, AuditCheck>  $checks
     */
    private function computeArchitectureScore(Collection $checks, int $totalPages, int $duplicateTitles): ?float
    {
        $base = $this->computeCategoryScore($checks, [CheckCategory::Link]);
        if ($base === null) {
            return null;
        }

        if ($totalPages > 0 && $duplicateTitles > 0) {
            $dupPenalty = min(25.0, ($duplicateTitles / $totalPages) * 40.0);
            $base = max(0.0, $base - $dupPenalty);
        }

        return round($base, 1);
    }

    /**
     * @return array{key: string, label: string, score: ?float, status: string, variant: string, summary: string, data_source: string}
     */
    private function computeSearchPerformancePillar(?Website $website): array
    {
        if ($website === null || blank($website->gsc_property_url)) {
            return [
                'key' => 'search_performance',
                'label' => 'Search Performance',
                'score' => null,
                'status' => 'GSC Belum Terhubung',
                'variant' => 'neutral',
                'summary' => 'Hubungkan Google Search Console untuk melihat sinyal clicks, impressions, dan CTR.',
                'data_source' => 'Google Search Console',
            ];
        }

        $propertyHash = GscPerformanceRow::hashProperty((string) $website->gsc_property_url);
        $agg = GscPerformanceRow::query()
            ->where('property_hash', $propertyHash)
            ->where('end_date', '>=', now()->subDays(30)->toDateString())
            ->selectRaw('COALESCE(SUM(clicks), 0) as total_clicks, COALESCE(SUM(impressions), 0) as total_impressions')
            ->first();

        $clicks = (int) ($agg->total_clicks ?? 0);
        $impressions = (int) ($agg->total_impressions ?? 0);

        if ($impressions <= 0) {
            return [
                'key' => 'search_performance',
                'label' => 'Search Performance',
                'score' => null,
                'status' => 'Belum Ada Data 30 Hari',
                'variant' => 'info',
                'summary' => 'Properti GSC terhubung, namun belum ada baris performa 30 hari terakhir.',
                'data_source' => 'Google Search Console',
            ];
        }

        $ctrPct = round(($clicks / $impressions) * 100, 2);

        return [
            'key' => 'search_performance',
            'label' => 'Search Performance',
            'score' => $ctrPct,
            'status' => number_format($clicks).' clicks · '.number_format($impressions).' impr',
            'variant' => $ctrPct >= 2.0 ? 'pass' : ($ctrPct >= 0.8 ? 'warning' : 'info'),
            'summary' => "Observed CTR {$ctrPct}% dalam 30 hari terakhir (Performance Observation dari GSC).",
            'data_source' => 'Google Search Console',
        ];
    }

    /**
     * @return array{key: string, label: string, score: ?float, status: string, variant: string, summary: string, data_source: string}
     */
    private function formatPillar(string $key, string $label, ?float $score, string $summary, string $dataSource): array
    {
        if ($score === null) {
            return [
                'key' => $key,
                'label' => $label,
                'score' => null,
                'status' => 'Belum Diukur',
                'variant' => 'neutral',
                'summary' => $summary,
                'data_source' => $dataSource,
            ];
        }

        [$status, $variant] = match (true) {
            $score >= 80.0 => ['Sehat', 'pass'],
            $score >= 55.0 => ['Perlu Perbaikan', 'warning'],
            default => ['Prioritas Tinggi', 'fail'],
        };

        return [
            'key' => $key,
            'label' => $label,
            'score' => $score,
            'status' => $status,
            'variant' => $variant,
            'summary' => $summary,
            'data_source' => $dataSource,
        ];
    }
}
