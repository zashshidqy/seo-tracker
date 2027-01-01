@extends('layouts.app')

@section('title', 'Article Management')
@section('breadcrumb', 'SEO TRACKER / Konten / Article Management')
@section('page_title', 'Article Management')

@section('content')
    <x-nb.page-header
        title="Pages & Content"
        description="Kelola halaman dan artikel website, sinkronkan konten, dan pantau skor audit SEO."
    >
        <x-slot:meta>
            <span>
                Artikel Aktif:
                <strong class="text-dark">{{ number_format($publishedPostsCount ?? 0) }}</strong>
            </span>
            @if (($nonPostHistoricalCount ?? 0) > 0)
                <span>
                    Histori Non-Post:
                    <strong class="text-dark">{{ number_format($nonPostHistoricalCount) }}</strong>
                </span>
            @endif
        </x-slot:meta>

        @can('create', App\Models\Article::class)
            <x-slot:actions>
                <div class="dropdown">
                    <button
                        class="btn-nb btn-nb-sm dropdown-toggle"
                        type="button"
                        id="nbArticleBulkActions"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                    >
                        <i class="bi bi-sliders2" aria-hidden="true"></i>
                        <span>Import &amp; Sync</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end nb-dropdown p-2" aria-labelledby="nbArticleBulkActions" style="min-width: 240px;">
                        <li>
                            <form method="POST" action="{{ route('articles.sync-wordpress-posts') }}" data-submit-lock>
                                @csrf
                                <button type="submit" class="dropdown-item rounded" data-loading-text="Sinkronisasi Posts...">
                                    <i class="bi bi-wordpress me-2" aria-hidden="true"></i>Sync WordPress Posts
                                </button>
                            </form>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item rounded" data-bs-toggle="modal" data-bs-target="#importCsvModal">
                                <i class="bi bi-filetype-csv me-2" aria-hidden="true"></i>Import CSV
                            </button>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item rounded" data-bs-toggle="modal" data-bs-target="#importSitemapModal">
                                <i class="bi bi-diagram-3-fill me-2" aria-hidden="true"></i>Import Sitemap
                            </button>
                        </li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li>
                            <form method="POST" action="{{ route('articles.sync-yoast-keywords') }}" data-submit-lock>
                                @csrf
                                <button type="submit" class="dropdown-item rounded" data-loading-text="Sinkronisasi Yoast...">
                                    <i class="bi bi-key-fill me-2" aria-hidden="true"></i>
                                    Sync Yoast Keyword{{ ($missingKeywordCount ?? 0) > 0 ? ' ('.$missingKeywordCount.' kosong)' : '' }}
                                </button>
                            </form>
                        </li>
                        @if (($untitledCount ?? 0) > 0)
                            <li>
                                <form method="POST" action="{{ route('articles.backfill-titles') }}" data-submit-lock>
                                    @csrf
                                    <button type="submit" class="dropdown-item rounded" data-loading-text="Mengambil Judul...">
                                        <i class="bi bi-card-heading me-2" aria-hidden="true"></i>
                                        Ambil Judul Kosong ({{ $untitledCount }})
                                    </button>
                                </form>
                            </li>
                        @endif
                    </ul>
                </div>
                <x-nb.button :href="route('articles.create')" variant="primary" size="sm" icon="bi-plus-lg">
                    Tambah Artikel
                </x-nb.button>
            </x-slot:actions>
        @endcan
    </x-nb.page-header>
    @if (count($allowedHosts) === 0)
        <x-nb.alert variant="warning" title="Domain allowlist belum dikonfigurasi" class="mb-4">
            Penambahan dan import URL artikel dibatasi pada domain allowlist perusahaan.
            @can('viewAny', App\Models\ApplicationSetting::class)
                <a href="{{ route('settings.edit') }}" class="fw-bold text-decoration-underline ms-1">Atur di Settings</a>.
            @else
                Hubungi Administrator untuk mengatur domain allowlist di Settings.
            @endcan
        </x-nb.alert>
    @endif

    @if (session('import_summary'))
        @php
            $summary = session('import_summary');
        @endphp
        <x-nb.card title="Ringkasan Import ({{ strtoupper($summary['type'] ?? 'IMPORT') }})" :accent="true" class="mb-4">
            <div class="d-flex flex-wrap gap-2 mb-2">
                <x-nb.badge variant="pass">Diimpor: {{ $summary['imported'] ?? 0 }}</x-nb.badge>
                <x-nb.badge variant="neutral">Duplikat dilewati: {{ $summary['skipped_duplicate'] ?? 0 }}</x-nb.badge>
                @if (isset($summary['keywords_synced']))
                    <x-nb.badge variant="info">Yoast Keyword disinkronkan: {{ $summary['keywords_synced'] }}</x-nb.badge>
                @endif
                @if (isset($summary['unsupported']))
                    <x-nb.badge variant="info">Non-artikel dilewati: {{ $summary['unsupported'] }}</x-nb.badge>
                @endif
                <x-nb.badge variant="warning">Invalid: {{ $summary['invalid'] ?? 0 }}</x-nb.badge>
                @if (isset($summary['failed']))
                    <x-nb.badge variant="fail">Gagal: {{ $summary['failed'] }}</x-nb.badge>
                @endif
            </div>

            @if (! empty($summary['errors']))
                <div class="small mt-3">
                    <div class="fw-bold mb-1">Detail baris/pesan error (maks. 10 ditampilkan):</div>
                    <ul class="mb-0 ps-3">
                        @foreach (array_slice($summary['errors'], 0, 10) as $err)
                            <li>
                                @if (is_array($err))
                                    Baris {{ $err['line'] }}: {{ $err['reason'] }}
                                    @if (! empty($err['url']))
                                        <span class="text-muted">({{ $err['url'] }})</span>
                                    @endif
                                @else
                                    {{ $err }}
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </x-nb.card>
    @endif

    @php
        $articleActiveFilters = collect([$filters['q'], $filters['source'], $filters['status']])->filter(fn ($v) => $v !== '' && $v !== null)->count();
    @endphp
    <x-nb.filter-panel
        title="Filter &amp; Pencarian Artikel"
        :active-count="$articleActiveFilters"
        :reset-url="route('articles.index')"
    >
        <form method="GET" action="{{ route('articles.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-lg-4">
                <label for="q" class="nb-label mb-1">Cari Judul / URL / Keyword</label>
                <input
                    id="q"
                    type="search"
                    name="q"
                    value="{{ $filters['q'] }}"
                    class="form-control nb-input"
                    placeholder="Cari artikel..."
                >
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label for="source" class="nb-label mb-1">Sumber</label>
                <select id="source" name="source" class="form-select nb-input">
                    <option value="">Semua Sumber</option>
                    @foreach ($sources as $sourceOption)
                        <option value="{{ $sourceOption->value }}" @selected($filters['source'] === $sourceOption->value)>
                            {{ $sourceOption->label() }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label for="status" class="nb-label mb-1">Status</label>
                <select id="status" name="status" class="form-select nb-input">
                    <option value="" @selected($filters['status'] === '')>Published Posts Aktif</option>
                    <option value="active" @selected($filters['status'] === 'active')>Aktif (Post Publish)</option>
                    <option value="inactive" @selected($filters['status'] === 'inactive')>Nonaktif</option>
                    <option value="non_post" @selected($filters['status'] === 'non_post')>Histori Non-Post / Draft</option>
                </select>
            </div>
            <div class="col-12 col-lg-2 d-flex gap-2">
                <x-nb.button type="submit" variant="primary" class="flex-grow-1" icon="bi-funnel-fill">
                    Filter
                </x-nb.button>
                @if ($articleActiveFilters > 0)
                    <x-nb.button :href="route('articles.index')" size="sm" title="Reset filter">
                        Reset
                    </x-nb.button>
                @endif
            </div>
        </form>
    </x-nb.filter-panel>

    <x-nb.table caption="Daftar artikel WordPress yang dimonitor">

        <x-slot:mobileCards>
            @forelse ($articles as $article)
                @php
                    $kwSource = $article->effectiveFocusKeywordSource();
                @endphp
                <div class="nb-mobile-card-item">
                    <div class="nb-card-item-head">
                        <a href="{{ route('articles.show', $article) }}" class="nb-mobile-card-title text-decoration-none">
                            {{ $article->title ?: 'Tanpa Judul' }}
                        </a>
                        @if ($article->is_active)
                            <x-nb.badge variant="pass">Aktif</x-nb.badge>
                        @else
                            <x-nb.badge variant="neutral">Nonaktif</x-nb.badge>
                        @endif
                    </div>

                    <div class="nb-mobile-card-url">
                        <a
                            href="{{ $article->normalized_url }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="nb-url-link"
                        >
                            <i class="bi bi-link-45deg me-1" aria-hidden="true"></i>{{ $article->normalized_url }}
                        </a>
                    </div>

                    <div class="nb-mobile-card-meta">
                        <span>Keyword: <strong class="text-dark">{{ $article->hasFocusKeyword() ? $article->focus_keyword : 'Belum ditentukan' }}</strong></span>
                        <x-nb.badge :variant="$kwSource->badgeVariant()">{{ $kwSource->label() }}</x-nb.badge>
                    </div>

                    <div class="nb-mobile-metric-grid">
                        <div class="nb-mobile-metric-cell">
                            <div class="nb-mobile-metric-label">SEO Score</div>
                            <div class="nb-mobile-metric-value">
                                {{ $article->latestAudit?->seo_score !== null ? number_format($article->latestAudit->seo_score, 1) : '—' }}
                            </div>
                            <div class="nb-mobile-metric-sub">
                                {{ $article->latestAudit?->status?->label() ?? 'Belum diaudit' }}
                            </div>
                        </div>
                        <div class="nb-mobile-metric-cell">
                            <div class="nb-mobile-metric-label">Coverage</div>
                            <div class="nb-mobile-metric-value">
                                {{ $article->latestAudit ? number_format((float) $article->latestAudit->coverage_pct, 0).'%' : '—' }}
                            </div>
                            <div class="nb-mobile-metric-sub">
                                {{ $article->latestAudit?->isProvisional() ? 'Provisional' : 'Aturan internal' }}
                            </div>
                        </div>
                    </div>

                    <div class="nb-mobile-card-actions">
                        <x-nb.button :href="route('articles.show', $article)" size="sm" icon="bi-eye">
                            Detail
                        </x-nb.button>
                        @can('audit', $article)
                            <form method="POST" action="{{ route('articles.audits.store', $article) }}">
                                @csrf
                                <input type="hidden" name="run_mode" value="queue">
                                <x-nb.button type="submit" variant="primary" size="sm" icon="bi-search">
                                    Audit
                                </x-nb.button>
                            </form>
                        @endcan
                        @can('update', $article)
                            <x-nb.button :href="route('articles.edit', $article)" size="sm" icon="bi-pencil-square">
                                Edit
                            </x-nb.button>
                        @endcan
                    </div>
                </div>
            @empty
                <x-nb.state
                    variant="empty"
                    icon="bi-file-earmark-text"
                    title="Belum ada artikel terdaftar"
                    description="Tambahkan URL artikel secara manual, unggah file CSV, atau impor dari sitemap WordPress perusahaan yang diizinkan."
                />
            @endforelse
        </x-slot:mobileCards>

        <x-slot:head>
            <tr>
                <th>Artikel &amp; URL</th>
                <th>Focus Keyword</th>
                <th>Sumber</th>
                <th>Audit Terakhir</th>
                <th>Status</th>
                <th class="text-end">Aksi</th>
            </tr>
        </x-slot:head>

        @forelse ($articles as $article)
            @php
                $kwSource = $article->effectiveFocusKeywordSource();
            @endphp
            <tr>
                <td class="nb-url-cell">
                    <a href="{{ route('articles.show', $article) }}" class="fw-bold text-decoration-underline text-dark">
                        {{ $article->title ?: 'Tanpa Judul' }}
                    </a>
                    <div class="small text-muted text-break">{{ $article->normalized_url }}</div>
                </td>
                <td>
                    @if ($article->hasFocusKeyword())
                        <div class="fw-semibold">{{ $article->focus_keyword }}</div>
                    @else
                        <div class="text-muted small">Belum ditentukan</div>
                    @endif
                    <div class="mt-1 d-flex flex-wrap gap-1">
                        <x-nb.badge :variant="$kwSource->badgeVariant()">{{ $kwSource->label() }}</x-nb.badge>
                        @if ($article->hasKeywordConflict())
                            <x-nb.badge variant="info">Ada Fallback Manual</x-nb.badge>
                        @endif
                    </div>
                </td>
                <td>
                    <x-nb.badge variant="neutral" icon="bi-tag">
                        {{ $article->source?->label() }}
                    </x-nb.badge>
                </td>
                <td>
                    @if ($article->latestAudit)
                        <div class="fw-bold">
                            {{ $article->latestAudit->seo_score !== null ? number_format($article->latestAudit->seo_score, 1) : '—' }}
                            <span class="small fw-normal text-muted">({{ number_format((float) $article->latestAudit->coverage_pct, 0) }}%)</span>
                        </div>
                        <div class="small text-muted">{{ $article->latestAudit->status?->label() }}</div>
                    @else
                        <span class="text-muted small">Belum diaudit</span>
                    @endif
                </td>
                <td>
                    @if ($article->is_active)
                        <x-nb.badge variant="pass">Aktif</x-nb.badge>
                    @else
                        <x-nb.badge variant="neutral">Nonaktif</x-nb.badge>
                    @endif
                </td>
                <td class="text-end text-nowrap">
                    <div class="d-inline-flex align-items-center gap-1">
                        @can('audit', $article)
                            <form method="POST" action="{{ route('articles.audits.store', $article) }}" class="m-0">
                                @csrf
                                <input type="hidden" name="run_mode" value="queue">
                                <x-nb.button type="submit" variant="primary" size="sm" icon="bi-search">
                                    Audit
                                </x-nb.button>
                            </form>
                        @endcan
                        <x-nb.action-menu label="Aksi untuk {{ $article->title ?: $article->normalized_url }}">
                            <a href="{{ route('articles.show', $article) }}" class="dropdown-item">
                                <i class="bi bi-eye" aria-hidden="true"></i> Detail &amp; Hasil Audit
                            </a>
                            @can('update', $article)
                                <a href="{{ route('articles.edit', $article) }}" class="dropdown-item">
                                    <i class="bi bi-pencil-square" aria-hidden="true"></i> Edit Artikel
                                </a>
                            @endcan
                            @can('delete', $article)
                                <li><hr class="dropdown-divider my-1"></li>
                                <form method="POST" action="{{ route('articles.destroy', $article) }}" data-confirm="Arsipkan artikel ini? Riwayat audit tetap dipertahankan.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="dropdown-item text-danger">
                                        <i class="bi bi-archive" aria-hidden="true"></i> Arsipkan
                                    </button>
                                </form>
                            @endcan
                        </x-nb.action-menu>
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="p-4">
                    <x-nb.state
                        variant="empty"
                        icon="bi-file-earmark-text"
                        title="Belum ada artikel terdaftar"
                        description="Tambahkan URL artikel secara manual, unggah file CSV, atau impor dari sitemap WordPress perusahaan yang diizinkan."
                    />
                </td>
            </tr>
        @endforelse

        @if ($articles->hasPages())
            <x-slot:pagination>
                {{ $articles->links('pagination::bootstrap-5') }}
            </x-slot:pagination>
        @endif
    </x-nb.table>

    @can('import', App\Models\Article::class)
        <x-nb.modal id="importCsvModal" title="Import Artikel dari CSV">
            <form method="POST" action="{{ route('articles.import.csv') }}" enctype="multipart/form-data" data-submit-lock>
                @csrf
                <p class="small text-muted">
                    Format header yang didukung: <code>url</code> (wajib), <code>title</code> (opsional), <code>focus_keyword</code> (opsional). Maksimal 500 baris per unggahan.
                </p>

                <div class="mb-3">
                    <label for="csv_file" class="nb-label">File CSV <span class="text-danger">*</span></label>
                    <input id="csv_file" type="file" name="csv_file" accept=".csv,.txt" class="form-control nb-input" required>
                    <div class="nb-help-text">Hanya URL pada domain allowlist yang akan diimpor.</div>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <x-nb.button data-bs-dismiss="modal">Batal</x-nb.button>
                    <x-nb.button type="submit" variant="primary" icon="bi-upload" loading-text="Mengimpor...">
                        Mulai Import CSV
                    </x-nb.button>
                </div>
            </form>
        </x-nb.modal>

        <x-nb.modal id="importSitemapModal" title="Import Artikel dari WordPress Sitemap">
            <form method="POST" action="{{ route('articles.import.sitemap') }}" data-submit-lock>
                @csrf
                <p class="small text-muted">
                    Mendukung <code>sitemapindex</code> dan <code>urlset</code> dengan proteksi XXE, batas kedalaman, dan filter otomatis non-artikel (tag/kategori/author/feed/media).
                </p>

                <x-nb.input
                    name="sitemap_url"
                    type="url"
                    label="URL Sitemap WordPress"
                    :value="$configuredSitemapUrl"
                    placeholder="https://domain-perusahaan.com/wp-sitemap.xml"
                    helper="Kosongkan untuk menggunakan Sitemap URL default dari Settings."
                />

                <x-nb.select
                    name="run_mode"
                    label="Mode Eksekusi"
                    :options="['sync' => 'Jalankan Langsung (Situs Kecil)', 'queue' => 'Masuk Antrean Queue (Disarankan untuk Sitemap Besar)']"
                    selected="sync"
                />

                <div class="d-flex justify-content-end gap-2">
                    <x-nb.button data-bs-dismiss="modal">Batal</x-nb.button>
                    <x-nb.button type="submit" variant="primary" icon="bi-cloud-download" loading-text="Memproses...">
                        Proses Sitemap
                    </x-nb.button>
                </div>
            </form>
        </x-nb.modal>
    @endcan
@endsection
