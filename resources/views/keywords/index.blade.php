@extends('layouts.app')

@section('title', 'Keyword Monitor')
@section('breadcrumb', 'SEO TRACKER / Search Performance / Keyword Monitor')
@section('page_title', 'Keyword Monitor')

@php
    $connected = (bool) ($overview['connected'] ?? false);
    $propertyUrl = $overview['property_url'] ?? null;
    $stats = $overview['stats'];
    $serpSummary = $overview['serp_summary'] ?? [];
    $keywords = $overview['keywords'];
    $latestSync = $overview['latest_sync'];
    $activeSync = $overview['active_sync'];
    $recentSyncs = $overview['recent_syncs'];
    $latestDataDate = $overview['latest_data_date'];
    $hasData = (bool) ($overview['has_data'] ?? false);
    $activeDevice = $filters['device'] ?? 'desktop';
    $deviceLabel = $overview['device_label'] ?? ($activeDevice === 'mobile' ? 'Mobile' : 'Desktop');
    $locationName = $overview['location_name'] ?? 'Indonesia (Nationwide)';
    $languageLabel = $overview['language_label'] ?? 'Indonesian (id)';
    $tz = config('app.timezone');

    $desktopSwitchUrl = route('keywords.index', array_filter([
        'device' => 'desktop',
        'q' => $filters['q'] ?: null,
        'page_filter' => $filters['page_filter'] ?: null,
        'sort' => $filters['sort'] !== 'impressions_desc' ? $filters['sort'] : null,
        'start_date' => $filters['start_date'] ?: null,
        'end_date' => $filters['end_date'] ?: null,
    ]));

    $mobileSwitchUrl = route('keywords.index', array_filter([
        'device' => 'mobile',
        'q' => $filters['q'] ?: null,
        'page_filter' => $filters['page_filter'] ?: null,
        'sort' => $filters['sort'] !== 'impressions_desc' ? $filters['sort'] : null,
        'start_date' => $filters['start_date'] ?: null,
        'end_date' => $filters['end_date'] ?: null,
    ]));
@endphp

@section('content')
    <x-nb.page-header
        title="Keyword Monitor"
        description="Pantau performa klik, impresi, dan CTR dari Google Search Console berdampingan dengan referensi Ranking Organik & Halaman Google dari hasil observasi SERP."
        :accent="true"
    >
        <x-slot:badges>
            @if ($connected)
                <x-nb.badge variant="pass" icon="bi-google">GSC Terhubung</x-nb.badge>
            @else
                <x-nb.badge variant="fail" icon="bi-plug">GSC Belum Terhubung</x-nb.badge>
            @endif
            <x-nb.badge variant="info">Performa: GSC API</x-nb.badge>
            <x-nb.badge variant="warning">Ranking: Observasi SERP Manual</x-nb.badge>
        </x-slot:badges>

        <x-slot:meta>
            @if ($propertyUrl)
                <span>Properti: <strong class="text-dark">{{ $propertyUrl }}</strong></span>
            @endif
            <span>
                Sinkronisasi GSC:
                <strong class="text-dark">{{ $latestSync?->finished_at?->timezone($tz)->format('d M Y H:i') ?? ($latestSync ? $latestSync->statusLabelIndonesian() : 'Belum pernah') }}</strong>
            </span>
            <span>
                Data GSC terbaru:
                <strong class="text-dark">{{ $latestDataDate ?: 'Belum tersedia' }}</strong>
            </span>
            <span>SERP Lokasi: <strong class="text-dark">{{ $locationName }} · {{ $languageLabel }}</strong></span>
        </x-slot:meta>

        <x-slot:actions>
            <x-nb.button :href="route('serp-ranking.index')" size="sm" icon="bi-trophy-fill">
                Kelola SERP Ranking
            </x-nb.button>
            @if (! $connected)
                @can('connect', App\Models\GscConnection::class)
                    <x-nb.button :href="route('google.connection.show')" size="sm" variant="primary" icon="bi-google">
                        Hubungkan Google Search Console
                    </x-nb.button>
                @endcan
            @else
                @can('sync', App\Models\GscConnection::class)
                    <form method="POST" action="{{ route('keywords.sync') }}" data-submit-lock>
                        @csrf
                        <x-nb.button
                            type="submit"
                            size="sm"
                            variant="primary"
                            icon="bi-arrow-clockwise"
                            :disabled="$activeSync !== null"
                            loading-text="Memulai sinkronisasi..."
                        >
                            {{ $activeSync !== null ? 'Sinkronisasi Berjalan...' : 'Update GSC Sekarang' }}
                        </x-nb.button>
                    </form>
                @endcan
            @endif
        </x-slot:actions>

        <div class="small text-muted">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
            <strong>Pemisahan Sumber Data:</strong>
            <strong>Clicks</strong>, <strong>Impressions</strong>, dan <strong>CTR</strong> berasal dari Google Search Console.
            <strong>Ranking Organik</strong> dan <strong>Halaman</strong> berasal murni dari observasi manual di menu
            <a href="{{ route('serp-ranking.index') }}" class="fw-bold text-dark text-decoration-underline">SERP Ranking</a>
            (listing organik standar saja, tanpa iklan/Sponsored, tanpa fallback Average Position GSC).
        </div>
    </x-nb.page-header>

    {{-- Live Async GSC Sync Polling --}}
    @if ($activeSync !== null)
        <x-nb.state
            variant="loading"
            :title="'Sinkronisasi GSC Keyword Monitor #'.$activeSync->id.' — '.$activeSync->statusLabelIndonesian()"
            description="Mengambil data performa resmi dari Google Search Console API melalui queue worker. Halaman akan diperbarui otomatis setelah selesai."
            class="mb-4"
            data-job-poll-url="{{ route('keywords.sync.status', $activeSync) }}"
        />
    @endif

    @if ($dateFilterError)
        <x-nb.alert variant="warning" title="Filter Tanggal Tidak Valid" class="mb-4">
            {{ $dateFilterError }}
        </x-nb.alert>
    @endif

    @if (! $connected)
        <x-nb.state
            variant="empty"
            icon="bi-google"
            title="Google Search Console Belum Terhubung"
            description="Hubungkan akun Google Search Console melalui menu Google Connection untuk memantau performa klik, impresi, dan CTR query pencarian."
            class="mb-4"
        >
            @can('connect', App\Models\GscConnection::class)
                <x-nb.button :href="route('google.connection.show')" variant="primary" icon="bi-google">
                    Buka Google Connection
                </x-nb.button>
            @endcan
        </x-nb.state>
    @else
        @if ($latestSync && $latestSync->status->value === 'failed')
            <x-nb.alert variant="fail" title="Sinkronisasi GSC Terakhir Gagal" class="mb-4">
                {{ $latestSync->error_message ?: 'Gagal menghubungi Google Search Console API.' }}
                @if ($hasData)
                    <span class="d-block mt-1">Data historis sebelumnya tetap dipertahankan dan tidak dihapus.</span>
                @endif
            </x-nb.alert>
        @endif

        {{-- 4 Clean Performance Summary Cards (GSC Metrics Only) --}}
        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3">
                <x-nb.metric-card
                    label="Total Keyword"
                    :value="number_format($stats['total_keywords'])"
                    icon="bi-search"
                    :accent="$hasData ? 'primary' : 'none'"
                    :meta="$overview['active_start_date'] ? 'Periode: '.$overview['active_start_date'].' s.d. '.$overview['active_end_date'] : 'Belum ada data'"
                    source="GSC API"
                />
            </div>
            <div class="col-6 col-xl-3">
                <x-nb.metric-card
                    label="Total Clicks"
                    :value="number_format($stats['total_clicks'])"
                    icon="bi-cursor-fill"
                    :accent="$stats['total_clicks'] > 0 ? 'support' : 'none'"
                    meta="Total klik organik pada periode aktif"
                    source="GSC API"
                />
            </div>
            <div class="col-6 col-xl-3">
                <x-nb.metric-card
                    label="Total Impressions"
                    :value="number_format($stats['total_impressions'])"
                    icon="bi-eye-fill"
                    meta="Total tayangan pencarian"
                    source="GSC API"
                />
            </div>
            <div class="col-6 col-xl-3">
                <x-nb.metric-card
                    label="Average CTR"
                    :value="number_format(($stats['avg_ctr'] ?? 0) * 100, 2).'%'"
                    icon="bi-percent"
                    :accent="$stats['total_impressions'] > 0 ? 'secondary' : 'none'"
                    meta="SUM(clicks) / SUM(impressions)"
                    source="GSC API"
                />
            </div>
        </div>

        {{-- Filter & Search --}}
        <x-nb.card title="Filter &amp; Pencarian Keyword" class="mb-4">
            <form method="GET" action="{{ route('keywords.index') }}" class="row g-3 align-items-end">
                <input type="hidden" name="device" value="{{ $activeDevice }}">
                <div class="col-12 col-md-4 col-lg-3">
                    <x-nb.input name="q" label="Cari Keyword" :value="$filters['q']" placeholder="Contoh: jasa pasang cctv..." />
                </div>
                <div class="col-6 col-md-4 col-lg-2">
                    <x-nb.select
                        name="page_filter"
                        label="Filter SERP ({{ $deviceLabel }})"
                        :options="[
                            '' => 'Semua Status / Halaman',
                            'page_1' => 'Halaman 1 (#1–#10)',
                            'page_2' => 'Halaman 2 (#11–#20)',
                            'page_3' => 'Halaman 3 (#21–#30)',
                            'page_30_plus' => '30+ (Di luar 3 halaman)',
                            'untracked' => 'Belum Dilacak',
                            'unchecked' => 'Belum Diperiksa',
                            'failed' => 'Gagal Diperiksa',
                            'stale' => 'Perlu Diperiksa Ulang',
                        ]"
                        :selected="$filters['page_filter']"
                    />
                </div>
                <div class="col-6 col-md-4 col-lg-2">
                    <x-nb.select
                        name="sort"
                        label="Urutkan"
                        :options="[
                            'impressions_desc' => 'Impressions Tertinggi',
                            'clicks_desc' => 'Clicks Tertinggi',
                            'ctr_desc' => 'CTR Tertinggi',
                            'rank_asc' => 'Ranking Organik Terbaik',
                            'rank_desc' => 'Ranking Organik Terendah',
                            'keyword_asc' => 'Keyword (A–Z)',
                        ]"
                        :selected="$filters['sort']"
                    />
                </div>
                <div class="col-6 col-md-4 col-lg-2">
                    <x-nb.input type="date" name="start_date" label="Tanggal Mulai" :value="$filters['start_date'] ?: ($overview['active_start_date'] ?? '')" />
                </div>
                <div class="col-6 col-md-4 col-lg-2">
                    <x-nb.input type="date" name="end_date" label="Tanggal Akhir" :value="$filters['end_date'] ?: ($overview['active_end_date'] ?? '')" />
                </div>
                <div class="col-12 col-md-4 col-lg-1 d-flex gap-1">
                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-funnel-fill" class="flex-grow-1" title="Terapkan filter">Cari</x-nb.button>
                    <x-nb.button :href="route('keywords.index', ['device' => $activeDevice])" size="sm" icon="bi-arrow-counterclockwise" title="Reset filter"></x-nb.button>
                </div>
            </form>
        </x-nb.card>

        @if (! $hasData)
            <x-nb.state
                variant="empty"
                icon="bi-binoculars"
                title="Data GSC Keyword Belum Tersedia"
                description="Klik tombol 'Update GSC Sekarang' di atas untuk mengambil data performa query dari Google Search Console."
                class="mb-4"
            />
        @else
            {{-- Device Segmented Control Bar (Shared above Desktop Table & Mobile Cards) --}}
            <div class="nb-card p-3 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <div>
                        <div class="small text-muted fw-bold text-uppercase mb-1" style="font-size: 0.7rem; letter-spacing: 0.04em;">
                            Perangkat Observasi SERP
                        </div>
                        <div class="nb-segmented" role="group" aria-label="Pilih perangkat observasi SERP">
                            <a
                                href="{{ $desktopSwitchUrl }}"
                                class="nb-segmented-item {{ $activeDevice === 'desktop' ? 'is-active' : '' }}"
                                aria-current="{{ $activeDevice === 'desktop' ? 'page' : 'false' }}"
                            >
                                <i class="bi bi-laptop" aria-hidden="true"></i>
                                Desktop
                            </a>
                            <a
                                href="{{ $mobileSwitchUrl }}"
                                class="nb-segmented-item {{ $activeDevice === 'mobile' ? 'is-active' : '' }}"
                                aria-current="{{ $activeDevice === 'mobile' ? 'page' : 'false' }}"
                            >
                                <i class="bi bi-phone" aria-hidden="true"></i>
                                Mobile
                            </a>
                        </div>
                    </div>
                    <div class="small text-muted">
                        <div>
                            <strong class="text-dark">{{ $deviceLabel }}</strong> · {{ $locationName }} · {{ $languageLabel }}
                        </div>
                        <div class="mt-1">
                            Terverifikasi: <strong class="text-dark">{{ number_format($serpSummary['verified'] ?? 0) }}</strong>
                            · Dilacak: <strong class="text-dark">{{ number_format($serpSummary['tracked'] ?? 0) }}</strong>
                            · Belum Dilacak: <strong class="text-dark">{{ number_format($serpSummary['untracked'] ?? 0) }}</strong>
                            @if (($serpSummary['stale'] ?? 0) > 0)
                                · <span class="text-warning-emphasis fw-bold">Perlu Diperiksa Ulang: {{ number_format($serpSummary['stale']) }}</span>
                            @endif
                        </div>
                    </div>
                </div>
                @if ($overview['active_start_date'] && $overview['active_end_date'])
                    <div class="small text-muted text-md-end">
                        <div>Periode GSC: <strong class="text-dark">{{ $overview['active_start_date'] }}</strong> s.d. <strong class="text-dark">{{ $overview['active_end_date'] }}</strong></div>
                        <div>Blok halaman: <strong class="text-dark">10 hasil organik / halaman</strong></div>
                    </div>
                @endif
            </div>

            {{-- Desktop & Tablet Compact Sticky Table --}}
            <div class="nb-card mb-4 d-none d-md-block">
                <div class="nb-table-toolbar d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <span class="fw-bold">
                        Daftar Keyword Monitor — {{ $deviceLabel }} ({{ number_format($keywords->total()) }})
                    </span>
                    <span class="small text-muted">
                        Ranking Organik &amp; Halaman hanya dari snapshot SERP <strong>{{ $deviceLabel }}</strong> yang valid (tanpa iklan &amp; tanpa Average Position GSC).
                    </span>
                </div>

                <div class="table-responsive nb-sticky-table-wrap">
                    <table class="table nb-table nb-table-compact mb-0">
                        <caption class="visually-hidden">Daftar keyword monitor dengan Ranking Organik, Halaman Google, dan performa GSC</caption>
                        <thead>
                            <tr>
                                <th class="nb-col-keyword">Keyword</th>
                                <th class="text-center nb-col-rank">Ranking Organik</th>
                                <th class="text-center nb-col-page">Halaman</th>
                                <th class="text-end nb-col-num">Clicks</th>
                                <th class="text-end nb-col-num">Impressions</th>
                                <th class="text-end nb-col-num">CTR</th>
                                <th class="nb-col-articles">Artikel</th>
                                <th class="text-center nb-col-date">Terakhir Diperbarui</th>
                                <th class="text-end nb-col-actions">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($keywords as $item)
                                @php
                                    $serp = $item['serp'];
                                    $articlesCount = (int) ($item['articles_count'] ?? 0);
                                    $bestArticle = $serp['best_article'] ?? null;
                                    $serpArticlesCount = (int) ($serp['serp_articles_count'] ?? 0);
                                    $detailUrl = route('keywords.show', array_filter([
                                        'queryHash' => $item['query_hash'],
                                        'device' => $activeDevice,
                                        'start_date' => $filters['start_date'] ?: null,
                                        'end_date' => $filters['end_date'] ?: null,
                                    ]));
                                    $addToSerpUrl = route('serp-ranking.create', array_filter([
                                        'keyword' => $item['query'],
                                        'target_url' => $item['primary_page']['page_url'] ?? null,
                                    ]));
                                @endphp
                                <tr>
                                    <td class="nb-col-keyword">
                                        <a href="{{ $detailUrl }}" class="fw-bold text-dark text-decoration-underline nb-clamp-2" title="{{ $item['query'] }}">
                                            {{ $item['query'] }}
                                        </a>
                                    </td>
                                    <td class="text-center nb-col-rank">
                                        @if ($serp['status'] === 'found')
                                            <div class="nb-rank-value text-dark">{{ $serp['rank_display'] }}</div>
                                        @elseif ($serp['status'] === 'not_found_within_limit')
                                            <x-nb.badge variant="neutral">30+</x-nb.badge>
                                        @elseif ($serp['status'] === 'failed')
                                            <x-nb.badge variant="fail">Gagal Diperiksa</x-nb.badge>
                                        @elseif ($serp['status'] === 'incomplete_check')
                                            <x-nb.badge variant="warning">Belum Lengkap</x-nb.badge>
                                        @elseif ($serp['status'] === 'unchecked')
                                            <x-nb.badge variant="neutral">Belum Diperiksa</x-nb.badge>
                                        @else
                                            <x-nb.badge variant="neutral">Belum Dilacak</x-nb.badge>
                                        @endif

                                        @if (! empty($serp['is_stale']))
                                            <div class="mt-1">
                                                <x-nb.badge variant="warning">Perlu Diperiksa Ulang</x-nb.badge>
                                            </div>
                                        @endif

                                        @if (! empty($serp['latest_attempt_failed']) && $serp['status'] !== 'failed')
                                            <div class="small text-danger fw-semibold mt-1" style="font-size: 0.7rem;">Cek terakhir gagal</div>
                                        @endif
                                    </td>
                                    <td class="text-center nb-col-page">
                                        @if ($serp['status'] === 'found')
                                            <x-nb.badge :variant="$serp['badge_variant']">{{ $serp['page_label'] }}</x-nb.badge>
                                        @elseif ($serp['status'] === 'not_found_within_limit')
                                            <x-nb.badge variant="neutral">3+</x-nb.badge>
                                            <div class="small text-muted mt-1" style="font-size: 0.7rem;">Di luar 3 halaman pertama</div>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="text-end fw-bold tabular-nums">{{ number_format($item['clicks']) }}</td>
                                    <td class="text-end tabular-nums">{{ number_format($item['impressions']) }}</td>
                                    <td class="text-end tabular-nums">{{ number_format($item['ctr'] * 100, 2) }}%</td>
                                    <td class="nb-col-articles">
                                        @if ($bestArticle !== null)
                                            @if ($bestArticle['article_title'])
                                                <div class="fw-semibold small nb-clamp-2" title="{{ $bestArticle['article_title'] }}">
                                                    {{ $bestArticle['article_title'] }}
                                                </div>
                                            @else
                                                <span class="nb-subtle-label">Judul belum tersedia</span>
                                            @endif
                                            <a
                                                href="{{ $bestArticle['url'] }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="small text-muted text-decoration-underline nb-truncate-url"
                                                title="{{ $bestArticle['url'] }}"
                                            >
                                                {{ $bestArticle['url'] }}
                                            </a>
                                            @if ($serpArticlesCount > 1)
                                                <a href="{{ $detailUrl }}" class="nb-subtle-label text-decoration-none mt-1">
                                                    +{{ $serpArticlesCount - 1 }} artikel SERP lainnya
                                                </a>
                                            @endif
                                        @elseif ($articlesCount > 0)
                                            <a href="{{ $detailUrl }}" class="nb-badge nb-badge-info text-decoration-none">
                                                <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                                                {{ $articlesCount }} artikel GSC
                                            </a>
                                        @else
                                            <span class="small text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="text-center small text-nowrap">
                                        @if (! empty($serp['checked_at_date']))
                                            <div class="{{ ! empty($serp['is_stale']) ? 'text-warning-emphasis fw-bold' : 'text-dark fw-semibold' }}" title="Waktu observasi SERP ({{ $deviceLabel }})">
                                                SERP: {{ $serp['checked_at_date'] }}
                                            </div>
                                        @endif
                                        <div class="text-muted" title="Tanggal data terakhir GSC">
                                            GSC: {{ $item['last_data_date'] }}
                                        </div>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <x-nb.button :href="$detailUrl" size="sm" icon="bi-eye">Detail</x-nb.button>
                                            @if (! $serp['is_tracked'])
                                                @can('create', App\Models\ManagedKeyword::class)
                                                    <x-nb.button :href="$addToSerpUrl" size="sm" variant="primary" icon="bi-plus-lg" title="Tambahkan keyword ini ke SERP Ranking">
                                                        Tambahkan ke SERP Ranking
                                                    </x-nb.button>
                                                @endcan
                                            @else
                                                <x-nb.button
                                                    :href="route('serp-ranking.show', ['managedKeyword' => $serp['managed_keyword_id'], 'tab' => $activeDevice])"
                                                    size="sm"
                                                    variant="support"
                                                    icon="bi-trophy-fill"
                                                    title="Buka halaman SERP Ranking ({{ $deviceLabel }})"
                                                >
                                                    SERP
                                                </x-nb.button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="p-4">
                                        <x-nb.state variant="empty" icon="bi-search" title="Tidak ada keyword cocok dengan filter" description="Ubah kata kunci pencarian, perangkat, atau reset filter untuk melihat seluruh data." />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($keywords->hasPages())
                    <div class="nb-table-footer nb-pagination">{{ $keywords->links() }}</div>
                @endif
            </div>

            {{-- Mobile Card Layout (Controlled Responsive) --}}
            <div class="d-md-none d-flex flex-column gap-3 mb-4">
                @forelse ($keywords as $item)
                    @php
                        $serp = $item['serp'];
                        $articlesCount = (int) ($item['articles_count'] ?? 0);
                        $bestArticle = $serp['best_article'] ?? null;
                        $detailUrl = route('keywords.show', array_filter([
                            'queryHash' => $item['query_hash'],
                            'device' => $activeDevice,
                            'start_date' => $filters['start_date'] ?: null,
                            'end_date' => $filters['end_date'] ?: null,
                        ]));
                        $addToSerpUrl = route('serp-ranking.create', array_filter([
                            'keyword' => $item['query'],
                            'target_url' => $item['primary_page']['page_url'] ?? null,
                        ]));
                    @endphp
                    <div class="nb-card p-3">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <a href="{{ $detailUrl }}" class="fw-bold text-dark text-decoration-underline">{{ $item['query'] }}</a>
                            <div class="text-end text-nowrap">
                                @if ($serp['status'] === 'found')
                                    <span class="nb-rank-value text-dark">{{ $serp['rank_display'] }}</span>
                                    <x-nb.badge :variant="$serp['badge_variant']" class="ms-1">{{ $serp['page_label'] }}</x-nb.badge>
                                @elseif ($serp['status'] === 'not_found_within_limit')
                                    <x-nb.badge variant="neutral">30+</x-nb.badge>
                                    <x-nb.badge variant="neutral" class="ms-1">3+</x-nb.badge>
                                @elseif ($serp['status'] === 'failed')
                                    <x-nb.badge variant="fail">Gagal Diperiksa</x-nb.badge>
                                @elseif ($serp['status'] === 'incomplete_check')
                                    <x-nb.badge variant="warning">Belum Lengkap</x-nb.badge>
                                @elseif ($serp['status'] === 'unchecked')
                                    <x-nb.badge variant="neutral">Belum Diperiksa</x-nb.badge>
                                @else
                                    <x-nb.badge variant="neutral">Belum Dilacak</x-nb.badge>
                                @endif
                            </div>
                        </div>

                        @if (! empty($serp['is_stale']))
                            <div class="mb-2">
                                <x-nb.badge variant="warning">Perlu Diperiksa Ulang ({{ $serp['checked_at_date'] }})</x-nb.badge>
                            </div>
                        @endif

                        @if ($bestArticle !== null)
                            <div class="small mb-2 p-2 bg-light border">
                                <div class="fw-semibold nb-clamp-2">{{ $bestArticle['article_title'] ?: 'Judul belum tersedia' }}</div>
                                <a href="{{ $bestArticle['url'] }}" target="_blank" rel="noopener noreferrer" class="text-muted text-decoration-underline nb-truncate-url">{{ $bestArticle['url'] }}</a>
                            </div>
                        @endif

                        <div class="row g-2 small mb-2">
                            <div class="col-4">
                                <div class="text-muted">Clicks</div>
                                <div class="fw-bold tabular-nums">{{ number_format($item['clicks']) }}</div>
                            </div>
                            <div class="col-4">
                                <div class="text-muted">Impressions</div>
                                <div class="fw-bold tabular-nums">{{ number_format($item['impressions']) }}</div>
                            </div>
                            <div class="col-4">
                                <div class="text-muted">CTR</div>
                                <div class="fw-bold tabular-nums">{{ number_format($item['ctr'] * 100, 2) }}%</div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top">
                            <span class="small text-muted">
                                @if (! empty($serp['checked_at_date']))
                                    SERP: {{ $serp['checked_at_date'] }} ·
                                @endif
                                GSC: {{ $item['last_data_date'] }} ({{ $articlesCount }} artikel)
                            </span>
                            <div class="d-flex flex-wrap gap-1">
                                <x-nb.button :href="$detailUrl" size="sm" icon="bi-eye">Detail</x-nb.button>
                                @if (! $serp['is_tracked'])
                                    @can('create', App\Models\ManagedKeyword::class)
                                        <x-nb.button :href="$addToSerpUrl" size="sm" variant="primary" icon="bi-plus-lg">Lacak SERP</x-nb.button>
                                    @endcan
                                @else
                                    <x-nb.button :href="route('serp-ranking.show', ['managedKeyword' => $serp['managed_keyword_id'], 'tab' => $activeDevice])" size="sm" variant="support" icon="bi-trophy-fill">SERP</x-nb.button>
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <x-nb.state variant="empty" icon="bi-search" title="Tidak ada keyword cocok dengan filter" description="Ubah kata kunci pencarian atau reset filter." />
                @endforelse

                @if ($keywords->hasPages())
                    <div class="nb-pagination">{{ $keywords->links() }}</div>
                @endif
            </div>

            <p class="small text-muted mb-4">
                <i class="bi bi-shield-check me-1" aria-hidden="true"></i>
                <strong>Catatan Metodologi:</strong> Klasifikasi halaman menggunakan blok <strong>10 listing organik per halaman</strong>
                (#1–#10 = Halaman 1, #11–#20 = Halaman 2, #21–#30 = Halaman 3, tidak ditemukan setelah 30 hasil organik diperiksa = 30+ / 3+ di luar 3 halaman pertama).
                Tata letak hasil Google dapat bervariasi antar perangkat/sesi; setiap observasi mencerminkan hasil pada perangkat, lokasi, bahasa, dan waktu pemeriksaan yang tercatat—bukan posisi universal seluruh pengguna Google.
            </p>
        @endif

        {{-- GSC Sync History --}}
        @if ($recentSyncs->isNotEmpty())
            <x-nb.table caption="Riwayat sinkronisasi Google Search Console Keyword Monitor">
                <x-slot:toolbar>
                    <span class="fw-bold">
                        <i class="bi bi-clock-history me-1" aria-hidden="true"></i>
                        Riwayat Sinkronisasi GSC ({{ $recentSyncs->count() }} terbaru)
                    </span>
                </x-slot:toolbar>
                <x-slot:head>
                    <tr>
                        <th>ID</th>
                        <th>Tipe</th>
                        <th>Status</th>
                        <th>Periode Data</th>
                        <th class="text-end">Keyword</th>
                        <th class="text-end">Halaman</th>
                        <th>Selesai</th>
                    </tr>
                </x-slot:head>
                @foreach ($recentSyncs as $run)
                    <tr>
                        <td class="fw-bold">#{{ $run->id }}</td>
                        <td class="small">{{ $run->syncTypeLabel() }}</td>
                        <td><x-nb.badge :variant="$run->statusBadgeVariant()">{{ $run->statusLabelIndonesian() }}</x-nb.badge></td>
                        <td class="small text-nowrap">{{ $run->start_date?->toDateString() }} s.d. {{ $run->end_date?->toDateString() }}</td>
                        <td class="text-end tabular-nums">{{ number_format($run->keywords_processed) }}</td>
                        <td class="text-end tabular-nums">{{ number_format($run->pages_processed) }}</td>
                        <td class="small text-muted text-nowrap">
                            {{ $run->finished_at?->timezone($tz)->format('d M Y H:i') ?? '—' }}
                            @if ($run->error_message)
                                <div class="text-danger text-wrap">{{ \Illuminate\Support\Str::limit($run->error_message, 80) }}</div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-nb.table>
        @endif
    @endif
@endsection
