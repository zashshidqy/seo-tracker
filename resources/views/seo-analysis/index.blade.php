@extends('layouts.app')

@section('title', 'SEO Analysis Hub')
@section('breadcrumb', 'SEO TRACKER / SEO Analysis')
@section('page_title', 'SEO Analysis')

@section('content')
    <x-nb.page-header
        title="Native SEO Intelligence Engine"
        description="Analisis teknis, on-page, struktur konten, dan arsitektur seluruh halaman publik website secara mandiri tanpa ketergantungan pada plugin Yoast atau Rank Math."
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="info" icon="bi-cpu">{{ $overview['engine_version'] }}</x-nb.badge>
            @if ($activeWebsite)
                <x-nb.badge variant="neutral" icon="bi-globe2">{{ $activeWebsite->domain }}</x-nb.badge>
            @endif
        </x-slot:badges>

        <x-slot:actions>
            <x-nb.button :href="route('audits.index')" size="sm" variant="primary" icon="bi-search">
                Jalankan SEO Checker
            </x-nb.button>
            <x-nb.button :href="route('seo-issues.index')" size="sm" icon="bi-exclamation-triangle">
                Semua SEO Issues ({{ $overview['architecture_facts']['open_total'] }})
            </x-nb.button>
        </x-slot:actions>
    </x-nb.page-header>

    <x-nb.alert variant="info" title="Transparansi Penilaian Mandiri" class="mb-4">
        {{ $overview['disclaimer'] }}
    </x-nb.alert>

    {{-- Clean 4-Tab Navigation --}}
    <div class="d-flex flex-wrap gap-2 mb-4" role="tablist" aria-label="Tab SEO Analysis">
        <a href="{{ route('seo-analysis.index', ['tab' => 'overview']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'overview' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            <i class="bi bi-speedometer2" aria-hidden="true"></i>
            <span>5-Pillar Overview</span>
        </a>
        <a href="{{ route('seo-analysis.index', ['tab' => 'site-audit']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'site-audit' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            <i class="bi bi-clipboard-check" aria-hidden="true"></i>
            <span>Site Audit ({{ $recentAudits->count() }})</span>
        </a>
        <a href="{{ route('seo-analysis.index', ['tab' => 'pages']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'pages' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            <i class="bi bi-files" aria-hidden="true"></i>
            <span>Pages &amp; Content ({{ $overview['total_pages'] }})</span>
        </a>
        <a href="{{ route('seo-analysis.index', ['tab' => 'issues']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'issues' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>
            <span>SEO Issues ({{ $overview['architecture_facts']['open_total'] }})</span>
        </a>
    </div>

    @if ($activeTab === 'overview')
        {{-- 5 Transparent Pillars --}}
        <section class="mb-4" aria-label="Lima Pilar Kesehatan SEO">
            <div class="seo-pillar-grid">
                @foreach ($overview['pillars'] as $pillar)
                    @php
                        $isSearchPerf = $pillar['key'] === 'search_performance';
                        $barWidth = $pillar['score'] !== null
                            ? ($isSearchPerf ? min(100, $pillar['score'] * 10) : min(100, max(0, $pillar['score'])))
                            : 0;
                    @endphp
                    <div class="seo-pillar-card">
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <span class="small fw-bold text-muted">{{ $pillar['label'] }}</span>
                            <x-nb.badge :variant="$pillar['variant']">{{ $pillar['status'] }}</x-nb.badge>
                        </div>
                        <div class="seo-pillar-score">
                            @if ($pillar['score'] !== null)
                                {{ number_format((float) $pillar['score'], 1) }}{{ $isSearchPerf ? '% CTR' : '/100' }}
                            @else
                                —
                            @endif
                        </div>
                        <div class="seo-pillar-bar" aria-hidden="true">
                            <div class="seo-pillar-bar-fill is-{{ $pillar['variant'] }}" style="width: {{ $barWidth }}%"></div>
                        </div>
                        <p class="small text-muted mb-1">{{ $pillar['summary'] }}</p>
                        <div class="mt-auto pt-1 border-top small text-muted">
                            Sumber: <strong class="text-dark">{{ $pillar['data_source'] }}</strong>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Architecture Facts & Page Inventory Summary --}}
        <div class="row g-4">
            <div class="col-12 col-lg-6">
                <x-nb.card title="Fakta Arsitektur & Konten Terdeteksi" subtitle="Dihitung langsung dari HTML teraudit & database halaman aktif (Detected Facts).">
                    <div class="saas-review-grid">
                        <div class="saas-review-item">
                            <dt>Total Halaman Publik Aktif</dt>
                            <dd>{{ number_format($overview['total_pages']) }} ({{ number_format($overview['audited_pages']) }} teraudit)</dd>
                        </div>
                        <div class="saas-review-item">
                            <dt>Judul Duplikat Terdeteksi</dt>
                            <dd>{{ number_format($overview['architecture_facts']['duplicate_titles']) }} grup judul</dd>
                        </div>
                        <div class="saas-review-item">
                            <dt>Temuan Meta Description</dt>
                            <dd>{{ number_format($overview['architecture_facts']['missing_meta_issues']) }} issue terbuka</dd>
                        </div>
                        <div class="saas-review-item">
                            <dt>Halaman Internal Link Lemah</dt>
                            <dd>{{ number_format($overview['architecture_facts']['low_internal_link_pages']) }} halaman</dd>
                        </div>
                    </div>
                </x-nb.card>
            </div>
            <div class="col-12 col-lg-6">
                <x-nb.card title="Distribusi Halaman Website (Universal)" subtitle="Mencakup seluruh halaman publik — bukan hanya artikel WordPress.">
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        @foreach ($pageTypes as $typeKey => $typeLabel)
                            <a href="{{ route('seo-analysis.index', ['tab' => 'pages', 'page_type' => $typeKey]) }}" class="btn-nb btn-nb-sm btn-nb-outline">
                                <span>{{ $typeLabel }}</span>
                                <x-nb.badge variant="neutral">{{ $overview['page_counts'][$typeKey] ?? 0 }}</x-nb.badge>
                            </a>
                        @endforeach
                    </div>
                    <p class="small text-muted mb-0">
                        Klik salah satu kategori halaman untuk memeriksa skor audit, status teknis, dan menjalankan perbaikan langsung pada halaman tersebut.
                    </p>
                </x-nb.card>
            </div>
        </div>
    @elseif ($activeTab === 'site-audit')
        <x-nb.card title="Riwayat Site Audit Terbaru" subtitle="Setiap snapshot audit bersifat permanen agar perubahan sebelum dan sesudah perbaikan dapat dibandingkan.">
            @if ($recentAudits->isEmpty())
                <x-nb.state variant="empty" icon="bi-clipboard-data" title="Belum ada audit tersimpan" description="Buka SEO Checker atau halaman detail artikel untuk menjalankan audit pertama." />
            @else
                <div class="table-responsive">
                    <table class="table nb-table mb-0">
                        <thead>
                            <tr>
                                <th>Snapshot</th>
                                <th>Halaman</th>
                                <th>Status</th>
                                <th class="text-end">Indikator Internal</th>
                                <th class="text-end">Coverage</th>
                                <th>Selesai</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recentAudits as $audit)
                                <tr>
                                    <td class="fw-bold">#{{ $audit->id }}</td>
                                    <td>
                                        <div class="fw-semibold">{{ $audit->article?->title ?: 'Tanpa Judul' }}</div>
                                        <div class="small text-muted text-break">{{ $audit->article?->normalized_url }}</div>
                                    </td>
                                    <td><x-nb.badge :variant="$audit->status?->value === 'completed' ? 'pass' : ($audit->status?->value === 'partial' ? 'warning' : 'fail')">{{ $audit->status?->label() }}</x-nb.badge></td>
                                    <td class="text-end fw-bold tabular-nums">{{ $audit->seo_score !== null ? number_format((float) $audit->seo_score, 1) : '—' }}</td>
                                    <td class="text-end tabular-nums">{{ number_format((float) $audit->coverage_pct, 1) }}%</td>
                                    <td class="small text-muted text-nowrap">{{ $audit->completed_at?->format('d M Y H:i') ?? 'Antrean' }}</td>
                                    <td class="text-end">
                                        <a href="{{ route('audits.show', $audit) }}" class="btn-nb btn-nb-sm btn-nb-outline">Detail</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-nb.card>
    @elseif ($activeTab === 'pages')
        <x-nb.card title="Pages & Content Inventory" subtitle="Seluruh halaman publik website yang diklasifikasikan otomatis berdasarkan struktur URL dan metadata.">
            <form method="GET" action="{{ route('seo-analysis.index') }}" class="row g-2 align-items-end mb-3">
                <input type="hidden" name="tab" value="pages">
                <div class="col-12 col-md-5">
                    <label for="pages_q" class="nb-label">Cari Judul atau URL</label>
                    <input id="pages_q" type="text" name="q" value="{{ $search }}" class="form-control nb-input" placeholder="Ketik judul atau path URL...">
                </div>
                <div class="col-12 col-md-4">
                    <label for="pages_type" class="nb-label">Kategori Halaman</label>
                    <select id="pages_type" name="page_type" class="form-select nb-input">
                        <option value="all" @selected($pageTypeFilter === 'all')>Semua Halaman ({{ $overview['total_pages'] }})</option>
                        @foreach ($pageTypes as $typeKey => $typeLabel)
                            <option value="{{ $typeKey }}" @selected($pageTypeFilter === $typeKey)>{{ $typeLabel }} ({{ $overview['page_counts'][$typeKey] ?? 0 }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <button type="submit" class="btn-nb btn-nb-primary w-100">Filter Halaman</button>
                </div>
            </form>

            @if ($pages->isEmpty())
                <x-nb.state variant="empty" icon="bi-files" title="Tidak ada halaman yang cocok" description="Tambahkan halaman via Sitemap, WordPress, atau input manual di Article Management." />
            @else
                <div class="table-responsive">
                    <table class="table nb-table mb-0">
                        <thead>
                            <tr>
                                <th>Halaman</th>
                                <th>Kategori</th>
                                <th class="text-end">Indikator Internal</th>
                                <th>Status Audit</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pages as $row)
                                @php $art = $row['article']; @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('articles.show', $art) }}" class="fw-bold text-decoration-none">{{ $art->title ?: 'Halaman #'.$art->id }}</a>
                                        <div class="small text-muted text-break">{{ $art->normalized_url }}</div>
                                    </td>
                                    <td><x-nb.badge variant="neutral">{{ $row['page_type_label'] }}</x-nb.badge></td>
                                    <td class="text-end fw-bold tabular-nums">{{ $art->latestAudit?->seo_score !== null ? number_format((float) $art->latestAudit->seo_score, 1) : '—' }}</td>
                                    <td>
                                        @if ($art->latestAudit)
                                            <x-nb.badge :variant="$art->latestAudit->status?->value === 'completed' ? 'pass' : 'warning'">{{ $art->latestAudit->status?->label() }}</x-nb.badge>
                                        @else
                                            <x-nb.badge variant="neutral">Belum Diaudit</x-nb.badge>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <a href="{{ route('articles.show', $art) }}" class="btn-nb btn-nb-sm btn-nb-outline">Detail &amp; Perbaikan</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-nb.card>
    @elseif ($activeTab === 'issues')
        <x-nb.card title="Open SEO Issues Prioritas" subtitle="Temuan terbuka diurutkan dari dampak tertinggi (Critical → High → Medium → Low).">
            @if ($openIssues->isEmpty())
                <x-nb.state variant="empty" icon="bi-check-circle" title="Tidak ada SEO Issue terbuka" description="Semua temuan pada audit terakhir sudah ditangani atau belum ada audit berjalan." />
            @else
                <div class="table-responsive">
                    <table class="table nb-table mb-0">
                        <thead>
                            <tr>
                                <th>Prioritas</th>
                                <th>Temuan</th>
                                <th>Halaman</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($openIssues as $issue)
                                <tr>
                                    <td>
                                        <x-nb.badge :variant="in_array($issue->severity?->value, ['critical', 'high'], true) ? 'fail' : 'warning'">
                                            {{ strtoupper((string) $issue->severity?->value) }}
                                        </x-nb.badge>
                                    </td>
                                    <td>
                                        <div class="fw-bold">{{ $issue->title ?: $issue->issue_key }}</div>
                                        <div class="small text-muted">{{ $issue->recommendation ?: $issue->description }}</div>
                                    </td>
                                    <td class="small">
                                        @if ($issue->audit?->article)
                                            <a href="{{ route('articles.show', $issue->audit->article) }}" class="fw-semibold text-decoration-none">{{ $issue->audit->article->title ?: $issue->audit->article->normalized_url }}</a>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <a href="{{ route('seo-issues.show', $issue) }}" class="btn-nb btn-nb-sm btn-nb-outline">Tinjau</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-nb.card>
    @endif
@endsection
