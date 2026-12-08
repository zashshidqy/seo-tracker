<?php

namespace App\Http\Controllers;

use App\Enums\ArticleSource;
use App\Http\Requests\Articles\ImportCsvRequest;
use App\Http\Requests\Articles\ImportSitemapRequest;
use App\Http\Requests\Articles\StoreArticleRequest;
use App\Http\Requests\Articles\UpdateArticleRequest;
use App\Jobs\ImportSitemapJob;
use App\Models\Article;
use App\Services\Articles\ArticleService;
use App\Services\Articles\ArticleTitleBackfillService;
use App\Services\Articles\CsvArticleImporter;
use App\Services\Articles\DomainAllowlistService;
use App\Services\Settings\ApplicationSettingsService;
use App\Services\Sitemap\SitemapImporter;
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
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Article::class);

        $search = trim((string) $request->query('q', ''));
        $source = trim((string) $request->query('source', ''));
        $status = trim((string) $request->query('status', ''));

        $articles = Article::query()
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
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $settings = $this->settingsService->all();
        $untitledCount = Article::query()
            ->where(function ($query): void {
                $query->whereNull('title')->orWhereRaw('TRIM(title) = ?', ['']);
            })
            ->count();

        return view('articles.index', [
            'articles' => $articles,
            'allowedHosts' => $this->allowlistService->getAllowedHosts(),
            'configuredSitemapUrl' => $settings['sitemap_url'],
            'untitledCount' => $untitledCount,
            'sources' => ArticleSource::cases(),
            'filters' => [
                'q' => $search,
                'source' => $source,
                'status' => $status,
            ],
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
        $this->articleService->create(
            [
                ...$request->validated(),
                'is_active' => $request->boolean('is_active', true),
            ],
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('articles.index')
            ->with('status', 'Artikel berhasil ditambahkan.');
    }

    public function edit(Article $article): View
    {
        Gate::authorize('update', $article);

        return view('articles.edit', [
            'article' => $article,
            'allowedHosts' => $this->allowlistService->getAllowedHosts(),
        ]);
    }

    public function update(UpdateArticleRequest $request, Article $article): RedirectResponse
    {
        $this->articleService->update(
            $article,
            [
                ...$request->validated(),
                'is_active' => $request->boolean('is_active', false),
            ],
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('articles.index')
            ->with('status', 'Artikel berhasil diperbarui.');
    }

    public function destroy(Request $request, Article $article): RedirectResponse
    {
        Gate::authorize('delete', $article);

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
