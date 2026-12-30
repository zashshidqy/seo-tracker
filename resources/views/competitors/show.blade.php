@extends('layouts.app')

@section('title', $website->name.' — Competitor SEO Analysis')
@section('breadcrumb', 'SEO TRACKER / Competitor Analysis / '.$website->name)
@section('page_title', $website->name)

@section('content')
    <x-nb.page-header
        :title="$website->name"
        :description="$website->base_url.($website->description ? ' — '.$website->description : '')"
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="warning" icon="bi-binoculars">Competitor Target</x-nb.badge>
            <x-nb.badge variant="info">{{ $overview['engine_version'] }}</x-nb.badge>
            @if ($website->robots_status)
                <x-nb.badge variant="neutral">robots.txt: {{ $website->robots_status }}</x-nb.badge>
            @endif
        </x-slot:badges>

        <x-slot:actions>
            <x-nb.button :href="route('competitors.index')" size="sm" icon="bi-arrow-left">Semua Kompetitor</x-nb.button>
            <x-nb.button :href="route('competitors.compare', $website)" size="sm" variant="support" icon="bi-columns-gap">
                Compare My Website
            </x-nb.button>
            @if ($canMutate)
                <form method="POST" action="{{ route('competitors.crawl', $website) }}" data-submit-lock>
                    @csrf
                    <button type="submit" class="btn-nb btn-nb-sm btn-nb-primary" data-loading-text="Crawling...">
                        <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                        <span>Crawl &amp; Analyze</span>
                    </button>
                </form>
            @endif
        </x-slot:actions>
    </x-nb.page-header>

    {{-- Honest Private Search Performance Boundary --}}
    <x-nb.alert variant="info" title="Batasan Data Publik vs Privat" class="mb-4">
        Analisis teknis, on-page, konten, internal links, schema, dan perubahan HTML dijalankan dengan <strong>Unified SEO Analysis Engine</strong> yang sama dengan website milik sendiri.
        <strong>Private Search Performance Data (GSC Clicks/Impressions/CTR kompetitor) — Not Available.</strong>
    </x-nb.alert>

    {{-- 7 Parity Tabs --}}
    <div class="d-flex flex-wrap gap-2 mb-4" role="tablist" aria-label="Tab Analisis Kompetitor">
        @php
            $tabs = [
                'overview' => ['Overview', 'bi-speedometer2'],
                'audit' => ['Audit ('.$recentAudits->count().')', 'bi-clipboard-check'],
                'pages' => ['Pages & Articles ('.$pages->count().')', 'bi-files'],
                'keywords' => ['Keywords & Topics ('.count($topics).')', 'bi-tags'],
                'links-schema' => ['Links & Schema', 'bi-diagram-3'],
                'performance' => ['Performance', 'bi-lightning'],
                'history' => ['History & Changes ('.$changeLogs->count().')', 'bi-clock-history'],
            ];
        @endphp
        @foreach ($tabs as $tKey => [$tLabel, $tIcon])
            <a href="{{ route('competitors.show', ['website' => $website, 'tab' => $tKey]) }}" class="btn-nb btn-nb-sm {{ $activeTab === $tKey ? 'btn-nb-primary' : 'btn-nb-outline' }}">
                <i class="bi {{ $tIcon }}" aria-hidden="true"></i>
                <span>{{ $tLabel }}</span>
            </a>
        @endforeach
    </div>

    @if ($activeTab === 'overview')
        <section class="mb-4">
            <div class="seo-pillar-grid">
                @foreach ($overview['pillars'] as $pillar)
                    @php
                        $isSearchPerf = $pillar['key'] === 'search_performance';
                        $barWidth = (! $isSearchPerf && $pillar['score'] !== null) ? min(100, max(0, $pillar['score'])) : 0;
                    @endphp
                    <div class="seo-pillar-card">
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <span class="small fw-bold text-muted">{{ $pillar['label'] }}</span>
                            <x-nb.badge :variant="$isSearchPerf ? 'neutral' : $pillar['variant']">
                                {{ $isSearchPerf ? 'Private — Not Available' : $pillar['status'] }}
                            </x-nb.badge>
                        </div>
                        <div class="seo-pillar-score">
                            @if ($isSearchPerf)
                                —
                            @elseif ($pillar['score'] !== null)
                                {{ number_format((float) $pillar['score'], 1) }}/100
                            @else
                                —
                            @endif
                        </div>
                        <div class="seo-pillar-bar" aria-hidden="true">
                            <div class="seo-pillar-bar-fill is-{{ $isSearchPerf ? 'neutral' : $pillar['variant'] }}" style="width: {{ $barWidth }}%"></div>
                        </div>
                        <p class="small text-muted mb-0">
                            {{ $isSearchPerf ? 'Private Search Performance Data — Not Available untuk website kompetitor.' : $pillar['summary'] }}
                        </p>
                    </div>
                @endforeach
            </div>
        </section>

        <div class="row g-4">
            <div class="col-12 col-lg-7">
                <x-nb.card title="Profil Crawl & Cakupan Publik">
                    <dl class="saas-review-grid mb-0">
                        <div class="saas-review-item"><dt>Domain</dt><dd>{{ $website->domain }}</dd></div>
                        <div class="saas-review-item"><dt>Last Crawled</dt><dd>{{ $website->last_crawled_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? 'Belum dicrawl' }}</dd></div>
                        <div class="saas-review-item"><dt>Sitemap Terdeteksi</dt><dd class="text-break">{{ $website->sitemap_url ?: 'Belum terdeteksi' }}</dd></div>
                        <div class="saas-review-item"><dt>Halaman Tercrawl</dt><dd>{{ $overview['audited_pages'] }} / {{ $overview['total_pages'] }} halaman</dd></div>
                        <div class="saas-review-item"><dt>Schema Coverage</dt><dd>{{ $deep['schema']['schema_coverage_pct'] }}%</dd></div>
                        <div class="saas-review-item"><dt>Avg Response (Crawler)</dt><dd>{{ $deep['performance']['avg_response_time_ms'] !== null ? $deep['performance']['avg_response_time_ms'].' ms' : '—' }}</dd></div>
                    </dl>
                </x-nb.card>
            </div>
            <div class="col-12 col-lg-5">
                @if ($canMutate)
                    <x-nb.card title="Pengaturan Kompetitor">
                        <form method="POST" action="{{ route('competitors.update', $website) }}" class="d-flex flex-column gap-3" data-submit-lock>
                            @csrf
                            @method('PUT')
                            <div>
                                <label for="edit_comp_name" class="nb-label">Nama Kompetitor</label>
                                <input id="edit_comp_name" type="text" name="name" value="{{ old('name', $website->name) }}" class="form-control nb-input" required>
                            </div>
                            <div>
                                <label for="edit_comp_desc" class="nb-label">Deskripsi</label>
                                <textarea id="edit_comp_desc" name="description" rows="2" class="form-control nb-input">{{ old('description', $website->description) }}</textarea>
                            </div>
                            <div class="form-check">
                                <input id="edit_comp_weekly" type="checkbox" name="weekly_monitoring_enabled" value="1" class="form-check-input nb-checkbox" @checked($website->weekly_monitoring_enabled)>
                                <label for="edit_comp_weekly" class="form-check-label small fw-semibold">Aktifkan monitoring perubahan mingguan otomatis (Gratis)</label>
                            </div>
                            <div>
                                <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm">Simpan Pengaturan</button>
                            </div>
                        </form>
                    </x-nb.card>
                @endif
            </div>
        </div>

    @elseif ($activeTab === 'audit')
        <x-nb.card title="Hasil Technical & On-Page Audit Kompetitor" subtitle="Menggunakan 21 aturan evaluasi SEO TRACKER yang sama persis dengan website milik sendiri.">
            @if ($recentAudits->isEmpty())
                <x-nb.state variant="empty" icon="bi-clipboard-data" title="Belum ada hasil audit" description="Klik Crawl & Analyze di kanan atas untuk memulai pemeriksaan publik." />
            @else
                <div class="table-responsive">
                    <table class="table nb-table mb-0 small">
                        <thead>
                            <tr>
                                <th>Halaman</th>
                                <th>Indexability Signal</th>
                                <th class="text-end">HTTP</th>
                                <th class="text-end">Indikator Internal</th>
                                <th>Waktu</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recentAudits as $audit)
                                <tr>
                                    <td>
                                        <div class="fw-bold">{{ $audit->article?->title ?: 'Halaman #'.$audit->article_id }}</div>
                                        <div class="text-muted text-break">{{ $audit->article?->normalized_url }}</div>
                                    </td>
                                    <td><x-nb.badge variant="neutral">{{ $audit->page_metrics['indexability_label'] ?? 'Google Index Status Unknown' }}</x-nb.badge></td>
                                    <td class="text-end tabular-nums">{{ $audit->http_status ?? '—' }}</td>
                                    <td class="text-end fw-bold tabular-nums">{{ $audit->seo_score !== null ? number_format((float) $audit->seo_score, 1) : '—' }}</td>
                                    <td class="text-muted text-nowrap">{{ $audit->completed_at?->format('d M Y H:i') ?? 'Antrean' }}</td>
                                    <td class="text-end"><a href="{{ route('audits.show', $audit) }}" class="btn-nb btn-nb-sm btn-nb-outline">Detail Audit</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-nb.card>

    @elseif ($activeTab === 'pages')
        <x-nb.card title="Competitor Article & Page Database ({{ $pages->count() }})" subtitle="Klik halaman mana pun untuk membuka detail analisis lengkap (Overview, Audit Findings, Content, Technical, Links, History).">
            @if ($pages->isEmpty())
                <x-nb.state variant="empty" icon="bi-files" title="Belum ada halaman ditemukan" description="Jalankan Crawl & Analyze untuk mendeteksi sitemap dan halaman publik kompetitor." />
            @else
                <div class="table-responsive">
                    <table class="table nb-table mb-0 small">
                        <thead>
                            <tr>
                                <th>Halaman</th>
                                <th>Kategori</th>
                                <th class="text-end">Indikator Internal</th>
                                <th class="text-end">Kata</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pages as $row)
                                @php $art = $row['article']; @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('articles.show', $art) }}" class="fw-bold text-decoration-none">{{ $art->title ?: 'Halaman #'.$art->id }}</a>
                                        <div class="text-muted text-break">{{ $art->normalized_url }}</div>
                                    </td>
                                    <td><x-nb.badge variant="neutral">{{ $row['page_type_label'] }}</x-nb.badge></td>
                                    <td class="text-end fw-bold tabular-nums">{{ $art->latestAudit?->seo_score !== null ? number_format((float) $art->latestAudit->seo_score, 1) : '—' }}</td>
                                    <td class="text-end tabular-nums">{{ $art->latestAudit?->page_metrics['word_count'] ?? '—' }}</td>
                                    <td class="text-end"><a href="{{ route('articles.show', $art) }}" class="btn-nb btn-nb-sm btn-nb-outline">Buka Detail</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-nb.card>

    @elseif ($activeTab === 'keywords')
        <x-nb.card title="Competitor Keyword & Topic Intelligence" subtitle="Diekstrak langsung dari judul, H1, dan H2 publik yang berhasil di-crawl. Bukan bukti traffic pencarian Google.">
            @if (empty($topics))
                <x-nb.state variant="empty" icon="bi-tags" title="Belum ada topik terdeteksi" description="Jalankan Crawl & Analyze terlebih dahulu untuk mengekstrak topik konten kompetitor." />
            @else
                <div class="table-responsive">
                    <table class="table nb-table mb-0 small">
                        <thead>
                            <tr>
                                <th>Topik / Kandidat Keyword</th>
                                <th>Sumber Data</th>
                                <th class="text-end">Frekuensi Halaman</th>
                                <th>Contoh URL</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($topics as $t)
                                <tr>
                                    <td class="fw-bold">{{ $t['topic'] }}</td>
                                    <td><x-nb.badge variant="neutral">{{ $t['source_label'] }}</x-nb.badge></td>
                                    <td class="text-end fw-bold tabular-nums">{{ $t['frequency'] }}</td>
                                    <td class="text-muted text-break">{{ $t['sample_urls'][0] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-nb.card>

    @elseif ($activeTab === 'links-schema')
        <div class="row g-4">
            <div class="col-12 col-lg-6">
                <x-nb.card title="Internal Link Analysis" :subtitle="$deep['links']['scope_note']">
                    <dl class="saas-review-grid mb-3">
                        <div class="saas-review-item"><dt>Total Internal Links Teramati</dt><dd>{{ number_format($deep['links']['total_internal_links']) }}</dd></div>
                        <div class="saas-review-item"><dt>Total External Links Teramati</dt><dd>{{ number_format($deep['links']['total_external_links']) }}</dd></div>
                        <div class="saas-review-item"><dt>Potential Orphan Pages</dt><dd>{{ number_format($deep['links']['potential_orphans']->count()) }}</dd></div>
                    </dl>
                    @if ($deep['links']['potential_orphans']->isNotEmpty())
                        <div class="small fw-bold mb-1">Potential Orphan Pages (0 inbound internal link dalam cakupan crawl):</div>
                        <ul class="small mb-0">
                            @foreach ($deep['links']['potential_orphans']->take(8) as $orphan)
                                <li class="text-break"><a href="{{ route('articles.show', $orphan) }}">{{ $orphan->normalized_url }}</a></li>
                            @endforeach
                        </ul>
                    @endif
                </x-nb.card>
            </div>
            <div class="col-12 col-lg-6">
                <x-nb.card title="Structured Data (Schema.org)" :subtitle="$deep['schema']['rich_result_note']">
                    <dl class="saas-review-grid mb-3">
                        <div class="saas-review-item"><dt>Halaman dengan Schema</dt><dd>{{ $deep['schema']['pages_with_schema'] }} ({{ $deep['schema']['schema_coverage_pct'] }}%)</dd></div>
                        <div class="saas-review-item"><dt>Syntax Errors (JSON-LD)</dt><dd>{{ $deep['schema']['pages_with_syntax_errors'] }}</dd></div>
                    </dl>
                    @if (! empty($deep['schema']['types']))
                        <div class="d-flex flex-wrap gap-2">
                            @foreach ($deep['schema']['types'] as $sType => $sCount)
                                <x-nb.badge variant="info">{{ $sType }} ({{ $sCount }})</x-nb.badge>
                            @endforeach
                        </div>
                    @else
                        <p class="small text-muted mb-0">Belum ada Schema.org JSON-LD atau Microdata terdeteksi pada halaman teraudit.</p>
                    @endif
                </x-nb.card>
            </div>
        </div>

    @elseif ($activeTab === 'performance')
        <x-nb.card title="Page Performance — Crawler Observations" :subtitle="$deep['performance']['field_data_note']">
            <div class="row g-3 mb-3">
                <div class="col-6 col-md-4">
                    <x-nb.metric-card label="Avg Response Time" :value="$deep['performance']['avg_response_time_ms'] !== null ? $deep['performance']['avg_response_time_ms'].' ms' : '—'" icon="bi-stopwatch" source="Crawler Observation" />
                </div>
                <div class="col-6 col-md-4">
                    <x-nb.metric-card label="Avg HTML Payload" :value="$deep['performance']['avg_html_size_kb'] !== null ? $deep['performance']['avg_html_size_kb'].' KB' : '—'" icon="bi-file-code" source="Crawler Observation" />
                </div>
                <div class="col-12 col-md-4">
                    <x-nb.metric-card label="Field Data (CrUX)" value="Not Available" icon="bi-shield-exclamation" source="Data publik HTML saja" />
                </div>
            </div>
            @if (! empty($deep['performance']['pages']))
                <div class="table-responsive">
                    <table class="table nb-table mb-0 small">
                        <thead>
                            <tr>
                                <th>Halaman</th>
                                <th class="text-end">Response (ms)</th>
                                <th class="text-end">HTML (KB)</th>
                                <th class="text-end">Images (No Alt)</th>
                                <th class="text-end">Scripts / CSS</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($deep['performance']['pages'] as $pr)
                                <tr>
                                    <td class="text-break"><a href="{{ route('articles.show', $pr['article_id']) }}" class="fw-semibold text-decoration-none">{{ $pr['title'] }}</a></td>
                                    <td class="text-end tabular-nums">{{ $pr['response_time_ms'] ?? '—' }}</td>
                                    <td class="text-end tabular-nums">{{ $pr['html_size_kb'] ?? '—' }}</td>
                                    <td class="text-end tabular-nums">{{ $pr['images_count'] }} ({{ $pr['images_missing_alt'] }})</td>
                                    <td class="text-end tabular-nums">{{ $pr['script_count'] }} / {{ $pr['stylesheet_count'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-nb.card>

    @elseif ($activeTab === 'history')
        <x-nb.card title="Weekly Website Change Monitoring" subtitle="Perbandingan faktual HTML & metadata antar crawl berkala (terpisah dari visibilitas pencarian).">
            @if ($changeLogs->isEmpty())
                <x-nb.state variant="empty" icon="bi-clock-history" title="Belum ada perubahan halaman tercatat" description="Perubahan title, meta, heading, konten, schema, internal link, dan HTTP status akan tercatat otomatis saat crawl ulang berikutnya." />
            @else
                <div class="table-responsive">
                    <table class="table nb-table mb-0 small">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Halaman</th>
                                <th>Perubahan</th>
                                <th>Detail Sebelum → Sesudah</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($changeLogs as $log)
                                <tr>
                                    <td class="text-nowrap text-muted">{{ $log->detected_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</td>
                                    <td class="text-break">{{ $log->page_url }}</td>
                                    <td>
                                        <x-nb.badge variant="info">{{ $log->changeLabel() }}</x-nb.badge>
                                        <div class="text-muted mt-1">{{ $log->summary }}</div>
                                    </td>
                                    <td class="text-break text-muted">{{ $log->previous_value ?: '—' }} &rarr; {{ $log->current_value ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-nb.card>
    @endif
@endsection
