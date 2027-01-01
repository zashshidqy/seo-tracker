<?php

namespace App\Http\Controllers;

use App\Enums\ArticleSource;
use App\Http\Requests\Articles\ImportCsvRequest;
use App\Http\Requests\Articles\ImportSitemapRequest;
use App\Http\Requests\Articles\StoreArticleRequest;
use App\Http\Requests\Articles\UpdateArticleRequest;
use App\Http\Requests\Articles\UpdateFocusKeywordRequest;
use App\Jobs\ImportSitemapJob;
use App\Jobs\SyncWordPressPostsJob;
use App\Models\Article;
use App\Services\Articles\ArticleService;
use App\Services\Articles\ArticleTitleBackfillService;
use App\Services\Articles\CsvArticleImporter;
use App\Services\Articles\DomainAllowlistService;
use App\Services\Articles\FocusKeywordSyncService;
use App\Services\Seo\NativeSeoIntelligenceService;
use App\Services\Seo\OnDemandArticleAuditService;
use App\Services\Settings\ApplicationSettingsService;
use App\Services\Sitemap\SitemapImporter;
use App\Services\Subscriptions\CompanyEntitlementService;
use App\Services\Tenancy\TenantContextService;
use App\Services\WordPress\WordPressPostSyncService;
use App\Services\WordPress\YoastFocusKeyphraseResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ArticleController extends Controller
{
    public function __construct(
        private readonly ArticleService $articleService,
        private readonly DomainAllowlistService $allowlistService,
        private readonly ApplicationSettingsService $settingsService,
        private readonly TenantContextService $tenantContext,
        private readonly CompanyEntitlementService $entitlements,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Article::class);

        $activeCompany = $this->tenantContext->resolveActiveCompany($request->user(), $request);
        $search = trim((string) $request->query('q', ''));
        $source = trim((string) $request->query('source', ''));
        $status = trim((string) $request->query('status', ''));

        $baseScope = Article::query()
            ->when($activeCompany !== null, fn ($q) => $q->where('company_id', $activeCompany->id));

        $articles = (clone $baseScope)
            ->with(['latestAudit', 'creator:id,name'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($subQuery) use ($search): void {
                    $subQuery->where('title', 'like', "%{$search}%")
                        ->orWhere('normalized_url', 'like', "%{$search}%")
                        ->orWhere('focus_keyword', 'like', "%{$search}%");
                });
            })
            ->when(in_array($source, ArticleSource::values(), true), function ($query) use ($source): void {
                $query->where('source', $source);
            })
            ->when($status === '' || $status === 'active', fn ($query) => $query->publishedPosts())
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($status === 'non_post', fn ($query) => $query->where(function ($q): void {
                $q->where('wp_post_type', '!=', 'post')->orWhere('wp_post_status', '!=', 'publish');
            }))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $settings = $this->settingsService->all();
        $publishedPostsCount = (clone $baseScope)->publishedPosts()->count();
        $nonPostHistoricalCount = (clone $baseScope)
            ->where(function ($q): void {
                $q->where('wp_post_type', '!=', 'post')->orWhere('wp_post_status', '!=', 'publish');
            })
            ->count();
        $untitledCount = (clone $baseScope)
            ->publishedPosts()
            ->where(function ($query): void {
                $query->whereNull('title')->orWhereRaw('TRIM(title) = ?', ['']);
            })
            ->count();
        $missingKeywordCount = (clone $baseScope)
            ->publishedPosts()
            ->where(function ($query): void {
                $query->whereNull('focus_keyword')->orWhereRaw('TRIM(focus_keyword) = ?', ['']);
            })
            ->count();

        $articleQuota = $activeCompany
            ? $this->entitlements->checkLimit(
                $activeCompany,
                'max_articles',
                (clone $baseScope)->where('is_active', true)->distinct('normalized_url_hash')->count('normalized_url_hash')
            )
            : null;

        return view('articles.index', [
            'articles' => $articles,
            'articleQuota' => $articleQuota,
            'allowedHosts' => $this->allowlistService->getAllowedHosts(),
            'configuredSitemapUrl' => $settings['sitemap_url'],
            'publishedPostsCount' => $publishedPostsCount,
            'nonPostHistoricalCount' => $nonPostHistoricalCount,
            'untitledCount' => $untitledCount,
            'missingKeywordCount' => $missingKeywordCount,
            'sources' => ArticleSource::cases(),
            'filters' => [
                'q' => $search,
                'source' => $source,
                'status' => $status,
            ],
        ]);
    }

    public function show(
        Request $request,
        Article $article,
        NativeSeoIntelligenceService $intelligence,
        OnDemandArticleAuditService $onDemandAudit,
    ): View {
        Gate::authorize('view', $article);
        $this->tenantContext->assertBelongsToActiveCompany($request->user(), $article->company_id, $request);

        $article->load(['creator:id,name', 'latestAudit.checks', 'latestAudit.issues']);

        // Automatic On-Demand Audit (deduplicated, shared across workspace users, non-blocking!)
        $auditState = $onDemandAudit->resolveForArticleView($article, $request->user(), $request->ip());
        $displayAudit = $auditState['display_audit'];

        $recentAudits = $article->audits()
            ->latest('id')
            ->limit(10)
            ->get();

        $findings = $intelligence->categorizeAuditFindings($displayAudit);
        $improvementLogs = $article->improvementLogs()
            ->with(['baselineAudit:id,seo_score', 'validatedAudit:id,seo_score', 'seoIssue:id,issue_key,title', 'user:id,name'])
            ->latest('id')
            ->limit(10)
            ->get();
        $openIssues = $displayAudit?->issues->where('status.value', 'open')->values() ?? collect();

        return view('articles.show', [
            'article' => $article,
            'auditState' => $auditState,
            'displayAudit' => $displayAudit,
            'recentAudits' => $recentAudits,
            'findings' => $findings,
            'improvementLogs' => $improvementLogs,
            'openIssues' => $openIssues,
            'suppressQueueAuditArticleId' => $article->id,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Article::class);

        return view('articles.create', [
            'allowedHosts' => $this->allowlistService->getAllowedHosts(),
        ]);
    }

    public function store(StoreArticleRequest $request): RedirectResponse
    {
        $activeCompany = $this->tenantContext->resolveActiveCompany($request->user(), $request);
        if ($activeCompany !== null) {
            $canonicalCount = Article::query()
                ->where('company_id', $activeCompany->id)
                ->where('is_active', true)
                ->distinct('normalized_url_hash')
                ->count('normalized_url_hash');

            $limitCheck = $this->entitlements->checkLimit($activeCompany, 'max_articles', $canonicalCount);
            if (! $limitCheck['allowed']) {
                return back()
                    ->withInput()
                    ->with('error', $limitCheck['reason'] ?? "Batas artikel paket Anda ({$limitCheck['current']} / {$limitCheck['limit']} Artikel) telah tercapai. Upgrade paket untuk menambah artikel.");
            }
        }

        $this->articleService->create(
            [
                ...$request->validated(),
                'company_id' => $activeCompany?->id,
                'is_active' => $request->boolean('is_active', true),
            ],
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('articles.index')
            ->with('status', 'Artikel berhasil ditambahkan.');
    }

    public function edit(Request $request, Article $article): View
    {
        Gate::authorize('update', $article);
        $this->tenantContext->assertBelongsToActiveCompany($request->user(), $article->company_id, $request);

        return view('articles.edit', [
            'article' => $article,
            'allowedHosts' => $this->allowlistService->getAllowedHosts(),
        ]);
    }

    public function update(UpdateArticleRequest $request, Article $article): RedirectResponse
    {
        $this->tenantContext->assertBelongsToActiveCompany($request->user(), $article->company_id, $request);

        $updated = $this->articleService->update(
            $article,
            [
                ...$request->validated(),
                'is_active' => $request->boolean('is_active', false),
            ],
            $request->user(),
            $request->ip()
        );

        $message = $updated->hasKeywordConflict()
            ? 'Artikel diperbarui. Fallback keyword manual tersimpan, namun Focus Keyphrase Yoast SEO tetap diprioritaskan sebagai sumber utama.'
            : 'Artikel berhasil diperbarui.';

        return redirect()
            ->route('articles.index')
            ->with('status', $message);
    }

    public function updateFocusKeyword(
        UpdateFocusKeywordRequest $request,
        Article $article,
        FocusKeywordSyncService $syncService,
    ): RedirectResponse {
        $this->tenantContext->assertBelongsToActiveCompany($request->user(), $article->company_id, $request);

        $result = $syncService->updateManualKeyword(
            article: $article,
            rawManualKeyword: $request->validated('focus_keyword'),
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        $message = $result['has_conflict']
            ? 'Fallback keyword manual berhasil disimpan. Focus Keyphrase Yoast SEO tetap digunakan sebagai sumber utama selama tersedia.'
            : ($result['article']->hasFocusKeyword()
                ? 'Focus Keyword manual berhasil diperbarui.'
                : 'Focus Keyword manual dikosongkan. Status Focus Keyword sekarang belum ditentukan.');

        return redirect()
            ->route('articles.show', $article)
            ->with('status', $message);
    }

    public function syncYoastKeyword(
        Request $request,
        Article $article,
        FocusKeywordSyncService $syncService,
    ): RedirectResponse {
        Gate::authorize('update', $article);
        $this->tenantContext->assertBelongsToActiveCompany($request->user(), $article->company_id, $request);

        $outcome = $syncService->syncArticle(
            article: $article,
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        if ($outcome['status'] === YoastFocusKeyphraseResolver::STATUS_UNAVAILABLE) {
            return redirect()
                ->route('articles.show', $article)
                ->with('error', $outcome['reason'] ?: 'Metadata Focus Keyphrase Yoast SEO tidak tersedia pada WordPress REST API. Fallback keyword yang ada tetap dipertahankan.');
        }

        if ($outcome['status'] === YoastFocusKeyphraseResolver::STATUS_EMPTY) {
            $fallbackNote = $article->fresh()->hasFocusKeyword()
                ? 'Fallback keyword manual tetap dipertahankan.'
                : 'Anda dapat mengisi Focus Keyphrase di Yoast SEO atau menentukan keyword manual di bawah.';

            return redirect()
                ->route('articles.show', $article)
                ->with('status', "Sinkronisasi Yoast selesai: Focus Keyphrase Yoast kosong pada WordPress. {$fallbackNote}");
        }

        $conflictNote = $outcome['has_conflict']
            ? ' (Fallback keyword manual yang berbeda tetap disimpan sebagai cadangan.)'
            : '';

        return redirect()
            ->route('articles.show', $article)
            ->with('status', "Focus Keyphrase Yoast SEO berhasil disinkronkan.{$conflictNote}");
    }

    public function syncYoastKeywords(Request $request, FocusKeywordSyncService $syncService): RedirectResponse
    {
        Gate::authorize('create', Article::class);

        $summary = $syncService->syncBatch(
            actor: $request->user(),
            limit: 100,
            ipAddress: $request->ip(),
        );

        $message = sprintf(
            'Sinkronisasi Yoast Keyword selesai: %d artikel dipindai, %d aktif dari Yoast, %d fallback manual, %d belum ditentukan, %d metadata Yoast tidak tersedia.',
            $summary['scanned'],
            $summary['synced_yoast'],
            $summary['fallback_manual'],
            $summary['empty'],
            $summary['unavailable'],
        );

        return redirect()
            ->route('articles.index')
            ->with('status', $message);
    }

    public function destroy(Request $request, Article $article): RedirectResponse
    {
        Gate::authorize('delete', $article);
        $this->tenantContext->assertBelongsToActiveCompany($request->user(), $article->company_id, $request);

        $this->articleService->archive($article, $request->user(), $request->ip());

        return redirect()
            ->route('articles.index')
            ->with('status', 'Artikel berhasil diarsipkan.');
    }

    public function importCsv(ImportCsvRequest $request, CsvArticleImporter $importer): RedirectResponse
    {
        $summary = $importer->importFromPath(
            $request->file('csv_file')->getRealPath(),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('articles.index')
            ->with('import_summary', ['type' => 'csv', ...$summary])
            ->with('status', "Import CSV selesai: {$summary['imported']} diimpor, {$summary['skipped_duplicate']} duplikat dilewati, {$summary['invalid']} tidak valid.");
    }

    public function importSitemap(ImportSitemapRequest $request, SitemapImporter $importer): RedirectResponse
    {
        $settings = $this->settingsService->all();
        $sitemapUrl = trim((string) ($request->validated('sitemap_url') ?: $settings['sitemap_url']));

        if ($sitemapUrl === '') {
            return redirect()
                ->route('articles.index')
                ->with('error', 'URL sitemap belum dikonfigurasi. Atur Sitemap URL di menu Settings atau masukkan URL sitemap yang diizinkan.');
        }

        if (! $this->allowlistService->isUrlAllowed($sitemapUrl)) {
            return redirect()
                ->route('articles.index')
                ->with('error', 'URL sitemap ditolak karena tidak valid atau host berada di luar domain allowlist.');
        }

        if ($request->validated('run_mode') === 'queue') {
            ImportSitemapJob::dispatch($sitemapUrl, $request->user()->id)
                ->onQueue((string) config('queue.connections.database.queue', 'default'))
                ->afterCommit();

            return redirect()
                ->route('articles.index')
                ->with('status', 'Import sitemap berhasil masuk antrean (queued). Jalankan queue worker untuk memprosesnya.');
        }

        $summary = $importer->import($sitemapUrl, $request->user(), $request->ip());

        return redirect()
            ->route('articles.index')
            ->with('import_summary', ['type' => 'sitemap', ...$summary])
            ->with('status', "Import sitemap selesai: {$summary['imported']} diimpor, {$summary['skipped_duplicate']} duplikat, {$summary['unsupported']} bukan kandidat artikel, {$summary['invalid']} invalid, {$summary['failed']} gagal.");
    }

    public function syncWordPressPosts(Request $request, WordPressPostSyncService $postSyncService): RedirectResponse
    {
        Gate::authorize('create', Article::class);

        $settings = $this->settingsService->all();
        $siteUrl = trim((string) ($request->input('site_url') ?: $settings['sitemap_url']));
        if ($siteUrl === '') {
            $hosts = $this->allowlistService->getAllowedHosts();
            if ($hosts !== []) {
                $siteUrl = 'https://'.ltrim($hosts[0], '/');
            }
        }

        if ($siteUrl === '' || ! $this->allowlistService->isUrlAllowed($siteUrl)) {
            return redirect()
                ->route('articles.index')
                ->with('error', 'Origin WordPress belum dikonfigurasi atau berada di luar domain allowlist. Atur Allowed Hosts / Sitemap URL di menu Settings.');
        }

        if ($request->input('run_mode') === 'queue') {
            SyncWordPressPostsJob::dispatch($siteUrl, $request->user()->id)
                ->onQueue((string) config('queue.connections.database.queue', 'default'))
                ->afterCommit();

            return redirect()
                ->route('articles.index')
                ->with('status', 'Sinkronisasi WordPress Posts (post_type=post, status=publish) berhasil masuk antrean.');
        }

        $summary = $postSyncService->syncPublishedPosts($siteUrl, $request->user(), $request->ip());

        if (! $summary['success']) {
            return redirect()
                ->route('articles.index')
                ->with('error', 'Sinkronisasi WordPress Posts gagal: '.($summary['error'] ?? 'Tidak dapat menghubungi WordPress REST API.'));
        }

        $message = sprintf(
            'Sinkronisasi WordPress Posts selesai: %d post aktif (%d baru, %d diperbarui, %d Yoast keyword disinkronkan, %d konten non-post dipisahkan dari daftar aktif).',
            $summary['total_published_posts'],
            $summary['imported'],
            $summary['updated'],
            $summary['keywords_synced'],
            $summary['deactivated_non_posts'],
        );

        return redirect()
            ->route('articles.index')
            ->with('status', $message);
    }

    public function backfillTitles(Request $request, ArticleTitleBackfillService $backfillService): RedirectResponse
    {
        Gate::authorize('create', Article::class);

        $summary = $backfillService->backfill(
            actor: $request->user(),
            limit: 100,
            ipAddress: $request->ip(),
        );

        $statusMessage = "Backfill judul selesai: {$summary['updated']} diperbarui dari {$summary['scanned']} artikel tanpa judul";
        if ($summary['failed'] > 0) {
            $statusMessage .= ", {$summary['failed']} gagal diambil judulnya.";
        } else {
            $statusMessage .= '.';
        }

        return redirect()
            ->route('articles.index')
            ->with('status', $statusMessage);
    }
}
