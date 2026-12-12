@extends('layouts.app')

@section('title', 'Detail Keyword: '.$detail['query'])
@section('breadcrumb', 'SEO TRACKER / Search Performance / Keyword Monitor / Detail')
@section('page_title', $detail['query'])

@php
    $pages = $detail['pages'];
    $trend = $detail['trend'];
    $serp = $detail['serp'];
    $activeDevice = $detail['device'] ?? 'desktop';
    $deviceLabel = $detail['device_label'] ?? ($activeDevice === 'mobile' ? 'Mobile' : 'Desktop');
    $serpId = $serp['managed_keyword_id'] ?? null;
    $bestArticle = $serp['best_article'] ?? null;
    $serpArticles = $serp['serp_articles'] ?? [];

    $desktopDetailUrl = route('keywords.show', array_filter([
        'queryHash' => $detail['query_hash'],
        'device' => 'desktop',
        'start_date' => request()->query('start_date') ?: null,
        'end_date' => request()->query('end_date') ?: null,
    ]));

    $mobileDetailUrl = route('keywords.show', array_filter([
        'queryHash' => $detail['query_hash'],
        'device' => 'mobile',
        'start_date' => request()->query('start_date') ?: null,
        'end_date' => request()->query('end_date') ?: null,
    ]));

    $addToSerpUrl = route('serp-ranking.create', array_filter([
        'keyword' => $detail['query'],
        'target_url' => $pages[0]['page_url'] ?? null,
    ]));

    $chartPayload = [
        'mode' => 'line',
        'labels' => array_column($trend['rows'], 'date'),
        'clicks' => array_map(static fn (array $r): int => (int) $r['clicks'], $trend['rows']),
        'impressions' => array_map(static fn (array $r): int => (int) $r['impressions'], $trend['rows']),
    ];
@endphp

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <x-nb.button :href="route('keywords.index', ['device' => $activeDevice])" size="sm" icon="bi-arrow-left">
            Kembali ke Keyword Monitor
        </x-nb.button>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="nb-segmented" role="group" aria-label="Pilih perangkat observasi SERP">
                <a
                    href="{{ $desktopDetailUrl }}"
                    class="nb-segmented-item {{ $activeDevice === 'desktop' ? 'is-active' : '' }}"
                    aria-current="{{ $activeDevice === 'desktop' ? 'page' : 'false' }}"
                >
                    <i class="bi bi-laptop" aria-hidden="true"></i>
                    Desktop
                </a>
                <a
                    href="{{ $mobileDetailUrl }}"
                    class="nb-segmented-item {{ $activeDevice === 'mobile' ? 'is-active' : '' }}"
                    aria-current="{{ $activeDevice === 'mobile' ? 'page' : 'false' }}"
                >
                    <i class="bi bi-phone" aria-hidden="true"></i>
                    Mobile
                </a>
            </div>

            @if ($serpId)
                <x-nb.button :href="route('serp-ranking.show', ['managedKeyword' => $serpId, 'tab' => $activeDevice])" size="sm" variant="support" icon="bi-trophy-fill">
                    Kelola di SERP Ranking
                </x-nb.button>
            @else
                @can('create', App\Models\ManagedKeyword::class)
                    <x-nb.button :href="$addToSerpUrl" size="sm" variant="primary" icon="bi-plus-lg">
                        Tambahkan ke SERP Ranking
                    </x-nb.button>
                @endcan
            @endif
        </div>
    </div>

    {{-- Informasi Keyword --}}
    <x-nb.page-header
        :title="$detail['query']"
        description="Rincian observasi Ranking Organik SERP dan performa Google Search Console ditampilkan terpisah tanpa pencampuran sumber data."
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="warning" icon="bi-trophy-fill">SERP: Observasi Manual ({{ $deviceLabel }})</x-nb.badge>
            <x-nb.badge variant="info" icon="bi-google">Performa: Google Search Console API</x-nb.badge>
        </x-slot:badges>
        <x-slot:meta>
            <span>Perangkat: <strong class="text-dark">{{ $deviceLabel }}</strong></span>
            <span>Negara: <strong class="text-dark">{{ $serp['location_name'] }} ({{ $serp['country_code'] }})</strong></span>
            <span>Bahasa: <strong class="text-dark">{{ $serp['language_label'] }}</strong></span>
            <span>
                Pemeriksaan SERP terakhir:
                <strong class="text-dark">{{ $serp['checked_at_display'] ?? $serp['status_label'] }}</strong>
            </span>
        </x-slot:meta>
    </x-nb.page-header>

    {{-- =======================================================================
         BAGIAN 1: SERP RANKING ORGANIK (TERPISAH DARI GSC)
         ======================================================================= --}}
    <x-nb.card title="Ranking Organik (Observasi SERP — {{ $deviceLabel }})" class="mb-4" :accent="true">
        @if (! empty($serp['is_stale']))
            <x-nb.alert variant="warning" title="Perlu Diperiksa Ulang" class="mb-3">
                Snapshot SERP terakhir untuk perangkat <strong>{{ $deviceLabel }}</strong> dicatat pada <strong>{{ $serp['checked_at_display'] }}</strong> (melewati jadwal mingguan).
                Posisi terakhir tetap ditampilkan di bawah sampai pemeriksaan baru dicatat.
            </x-nb.alert>
        @endif

        @if (! empty($serp['latest_attempt_failed']) && $serp['status'] !== 'failed')
            <x-nb.alert variant="fail" title="Percobaan Pemeriksaan Terakhir Gagal" class="mb-3">
                Percobaan pemeriksaan terbaru gagal dan tidak digunakan sebagai ranking. Data di bawah berasal dari snapshot valid sebelumnya ({{ $serp['checked_at_display'] }}).
            </x-nb.alert>
        @endif

        <div class="row g-3 mb-3">
            <div class="col-6 col-lg-3">
                <div class="border border-2 border-dark p-3 bg-white h-100">
                    <div class="small text-muted fw-bold text-uppercase mb-1">Ranking Website</div>
                    @if ($serp['status'] === 'found')
                        <div class="fs-3 fw-bold tabular-nums">{{ $serp['rank_display'] }}</div>
                        <div class="small text-muted">Posisi organik terbaik ({{ $deviceLabel }})</div>
                    @elseif ($serp['status'] === 'not_found_within_limit')
                        <div class="fs-4 fw-bold">30+</div>
                        <div class="small text-muted">Tidak ditemukan dalam 30 hasil organik</div>
                    @elseif ($serp['status'] === 'failed')
                        <x-nb.badge variant="fail">Gagal Diperiksa</x-nb.badge>
                        <div class="small text-muted mt-1">{{ $serp['error_message'] ?: 'Pemeriksaan gagal (bukan 30+)' }}</div>
                    @elseif ($serp['status'] === 'incomplete_check')
                        <x-nb.badge variant="warning">Belum Diperiksa Lengkap</x-nb.badge>
                        <div class="small text-muted mt-1">Belum mencapai 30 hasil organik</div>
                    @elseif ($serp['status'] === 'unchecked')
                        <x-nb.badge variant="neutral">Belum Diperiksa</x-nb.badge>
                        <div class="small text-muted mt-1">Sudah dilacak, belum ada observasi {{ $deviceLabel }}</div>
                    @else
                        <x-nb.badge variant="neutral">Belum Dilacak</x-nb.badge>
                        <div class="small text-muted mt-1">Belum ditambahkan ke SERP Ranking</div>
                    @endif
                </div>
            </div>

            <div class="col-6 col-lg-3">
                <div class="border border-2 border-dark p-3 bg-white h-100">
                    <div class="small text-muted fw-bold text-uppercase mb-1">Halaman Google</div>
                    @if ($serp['status'] === 'found')
                        <div class="mt-1">
                            <x-nb.badge :variant="$serp['badge_variant']">{{ $serp['page_label'] }}</x-nb.badge>
                        </div>
                        <div class="small text-muted mt-2">Dihitung otomatis (10 hasil organik / halaman)</div>
                    @elseif ($serp['status'] === 'not_found_within_limit')
                        <div class="fw-bold">3+ / Di luar 3 halaman pertama</div>
                        <div class="small text-muted mt-1">Setelah 30 hasil organik diperiksa</div>
                    @else
                        <div class="fs-4 fw-bold text-muted">—</div>
                        <div class="small text-muted">Menunggu observasi SERP valid</div>
                    @endif
                </div>
            </div>

            <div class="col-12 col-lg-6">
                <div class="border border-2 border-dark p-3 bg-white h-100">
                    <div class="small text-muted fw-bold text-uppercase mb-1">Artikel Terbaik (Sesi Observasi {{ $deviceLabel }})</div>
                    @if ($bestArticle !== null)
                        @if ($bestArticle['article_title'])
                            <div class="fw-bold">{{ $bestArticle['article_title'] }}</div>
                        @else
                            <span class="nb-subtle-label">Judul belum tersedia</span>
                        @endif
                        <div class="small mt-1 text-break">
                            <a href="{{ $bestArticle['url'] }}" target="_blank" rel="noopener noreferrer" class="text-dark text-decoration-underline">
                                {{ $bestArticle['url'] }}
                                <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i>
                            </a>
                        </div>
                        <div class="small text-muted mt-1">
                            Posisi artikel: <strong class="text-dark">{{ $bestArticle['rank_display'] }}</strong> ({{ $bestArticle['page_label'] }})
                            @if ($bestArticle['article_id'])
                                · <a href="{{ route('articles.show', $bestArticle['article_id']) }}" class="text-dark fw-semibold text-decoration-underline">Detail Artikel</a>
                            @endif
                        </div>
                    @elseif ($serp['status'] === 'not_found_within_limit')
                        <div class="small text-muted">Tidak ada URL website perusahaan ditemukan pada 30 hasil organik pertama.</div>
                    @elseif (! $serp['is_tracked'])
                        <div class="small text-muted mb-2">Keyword ini belum dilacak di SERP Ranking.</div>
                        @can('create', App\Models\ManagedKeyword::class)
                            <x-nb.button :href="$addToSerpUrl" size="sm" variant="primary" icon="bi-plus-lg">
                                Tambahkan ke SERP Ranking
                            </x-nb.button>
                        @endcan
                    @else
                        <div class="small text-muted mb-2">Belum ada artikel terverifikasi untuk perangkat {{ $deviceLabel }}.</div>
                        <x-nb.button :href="route('serp-ranking.show', ['managedKeyword' => $serpId, 'tab' => $activeDevice])" size="sm" variant="primary" icon="bi-clipboard-check">
                            Catat Observasi Manual ({{ $deviceLabel }})
                        </x-nb.button>
                    @endif
                </div>
            </div>
        </div>

        {{-- All Articles Found in the Same SERP Session --}}
        @if (count($serpArticles) > 0)
            <div class="border border-2 border-dark mt-3">
                <div class="nb-table-toolbar">
                    <span class="fw-bold">Seluruh Artikel Ditemukan pada Sesi SERP {{ $deviceLabel }} ({{ count($serpArticles) }})</span>
                    <span class="small text-muted">Setiap URL menampilkan ranking organiknya sendiri pada sesi {{ $serp['checked_at_display'] }}.</span>
                </div>
                <div class="table-responsive">
                    <table class="table nb-table nb-table-compact mb-0">
                        <caption class="visually-hidden">Seluruh URL artikel website yang ditemukan pada sesi observasi SERP</caption>
                        <thead>
                            <tr>
                                <th class="text-center nb-col-rank">Ranking</th>
                                <th class="text-center nb-col-page">Halaman</th>
                                <th>Artikel &amp; URL</th>
                                <th>Penanda</th>
                                <th class="text-end nb-col-actions">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($serpArticles as $sa)
                                <tr>
                                    <td class="text-center nb-rank-value">{{ $sa['rank_display'] }}</td>
                                    <td class="text-center"><x-nb.badge :variant="$sa['badge_variant']">{{ $sa['page_label'] }}</x-nb.badge></td>
                                    <td class="nb-url-cell">
                                        @if ($sa['article_title'])
                                            <div class="fw-bold">{{ $sa['article_title'] }}</div>
                                        @else
                                            <span class="nb-subtle-label">Judul belum tersedia</span>
                                        @endif
                                        <div class="small">
                                            <a href="{{ $sa['url'] }}" target="_blank" rel="noopener noreferrer" class="text-dark text-decoration-underline">
                                                {{ $sa['url'] }}
                                                <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i>
                                            </a>
                                        </div>
                                    </td>
                                    <td class="text-nowrap">
                                        @if (! empty($sa['is_best']))
                                            <x-nb.badge variant="pass">Posisi Terbaik</x-nb.badge>
                                        @endif
                                        @if (! empty($sa['is_target']))
                                            <x-nb.badge variant="info">Target URL</x-nb.badge>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <div class="d-inline-flex gap-1">
                                            <a href="{{ $sa['url'] }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm">Buka</a>
                                            @if (! empty($sa['article_id']))
                                                <x-nb.button :href="route('articles.show', $sa['article_id'])" size="sm" icon="bi-file-earmark-text">Artikel</x-nb.button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="small text-muted mt-3">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
            Hanya menghitung listing organik standar (mengabaikan Sponsored/Ads, People Also Ask, Related Searches, Knowledge Panel, Maps/Local Pack, dan AI Overview).
            Hasil observasi mencerminkan kondisi perangkat <strong>{{ $deviceLabel }}</strong>, <strong>{{ $serp['location_name'] }}</strong>, dan <strong>{{ $serp['language_label'] }}</strong> pada waktu pemeriksaan tersebut.
        </div>
    </x-nb.card>

    {{-- =======================================================================
         BAGIAN 2: DATA GOOGLE SEARCH CONSOLE (TERPISAH SECARA VISUAL)
         ======================================================================= --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 pt-2 border-top border-2 border-dark">
        <div>
            <h2 class="h6 fw-bold mb-0">
                <i class="bi bi-google me-1" aria-hidden="true"></i>
                Data Performa Google Search Console (Terpisah dari Ranking SERP)
            </h2>
            <div class="small text-muted">
                Periode data GSC: <strong class="text-dark">{{ $detail['active_start_date'] }}</strong> s.d. <strong class="text-dark">{{ $detail['active_end_date'] }}</strong>
                · Data terbaru: <strong class="text-dark">{{ $detail['last_data_date'] }}</strong>
            </div>
        </div>
        <x-nb.badge variant="info">Sumber: GSC API</x-nb.badge>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-4">
            <x-nb.metric-card
                label="Total Clicks"
                :value="number_format($detail['clicks'])"
                icon="bi-cursor-fill"
                accent="support"
                meta="Klik organik pada periode aktif"
                source="GSC API"
            />
        </div>
        <div class="col-12 col-sm-4">
            <x-nb.metric-card
                label="Total Impressions"
                :value="number_format($detail['impressions'])"
                icon="bi-eye-fill"
                accent="primary"
                meta="Tayangan pada hasil pencarian Google"
                source="GSC API"
            />
        </div>
        <div class="col-12 col-sm-4">
            <x-nb.metric-card
                label="CTR"
                :value="number_format($detail['ctr'] * 100, 2).'%'"
                icon="bi-percent"
                accent="secondary"
                meta="SUM(clicks) / SUM(impressions)"
                source="GSC API"
            />
        </div>
    </div>

    {{-- All Articles / URLs receiving impressions in GSC --}}
    <div class="nb-card mb-4">
        <div class="nb-table-toolbar d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="fw-bold">Artikel / URL yang Memperoleh Impresi di GSC ({{ count($pages) }})</div>
            <span class="small text-muted">Sumber: dimensi <code>query, page, date</code> Google Search Console (bukan posisi ranking organik).</span>
        </div>

        <div class="table-responsive nb-sticky-table-wrap">
            <table class="table nb-table nb-table-compact mb-0">
                <caption class="visually-hidden">Seluruh artikel yang memperoleh impresi di GSC untuk keyword ini</caption>
                <thead>
                    <tr>
                        <th>Artikel &amp; URL</th>
                        <th class="text-end nb-col-num">Clicks</th>
                        <th class="text-end nb-col-num">Impressions</th>
                        <th class="text-end nb-col-num">CTR</th>
                        <th class="text-center nb-col-date">Data Terakhir</th>
                        <th class="text-end nb-col-actions">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pages as $page)
                        <tr>
                            <td class="nb-url-cell">
                                @if ($page['page_title'])
                                    <div class="fw-bold nb-clamp-2" title="{{ $page['page_title'] }}">{{ $page['page_title'] }}</div>
                                @else
                                    <span class="nb-subtle-label">Judul belum tersedia</span>
                                @endif
                                <div class="small nb-clamp-2" title="{{ $page['page_url'] }}">
                                    <a href="{{ $page['page_url'] }}" target="_blank" rel="noopener noreferrer" class="text-decoration-underline text-dark">
                                        {{ $page['page_url'] }}
                                        <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i>
                                    </a>
                                </div>
                            </td>
                            <td class="text-end fw-bold tabular-nums">{{ number_format($page['clicks']) }}</td>
                            <td class="text-end tabular-nums">{{ number_format($page['impressions']) }}</td>
                            <td class="text-end tabular-nums">{{ number_format($page['ctr'] * 100, 2) }}%</td>
                            <td class="text-center small text-muted text-nowrap">{{ $page['last_data_date'] }}</td>
                            <td class="text-end text-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <a href="{{ $page['page_url'] }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm">
                                        <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                                        Buka
                                    </a>
                                    @if ($page['article_id'])
                                        <x-nb.button :href="route('articles.show', $page['article_id'])" size="sm" icon="bi-file-earmark-text">
                                            Artikel
                                        </x-nb.button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-4">
                                <x-nb.state
                                    variant="empty"
                                    icon="bi-link-45deg"
                                    title="Belum ada URL artikel pada periode ini"
                                    description="Data kombinasi query + page belum tersedia untuk rentang tanggal yang dipilih."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Historical Chart --}}
    @if (count($trend['rows']) > 0)
        <x-nb.card title="Grafik Historis Clicks &amp; Impressions (GSC)" class="mb-4">
            <div class="nb-chart-box">
                <canvas data-gsc-trend-chart='@json($chartPayload)' aria-label="Grafik historis query {{ $detail['query'] }}"></canvas>
            </div>
        </x-nb.card>
    @endif

    {{-- Daily Performance History --}}
    <div class="nb-card mb-3">
        <div class="nb-table-toolbar d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="fw-bold">Riwayat Performa Harian GSC ({{ count($trend['rows']) }} hari tersedia)</div>
            <span class="small text-muted">Menampilkan Clicks, Impressions, dan CTR harian dari Google Search Console</span>
        </div>
        <div class="table-responsive nb-sticky-table-wrap">
            <table class="table nb-table nb-table-compact mb-0">
                <caption class="visually-hidden">Riwayat performa harian query di GSC</caption>
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th class="text-end">Clicks</th>
                        <th class="text-end">Impressions</th>
                        <th class="text-end">CTR</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach (array_reverse($trend['rows']) as $day)
                        <tr>
                            <td class="fw-semibold text-nowrap">{{ $day['date'] }}</td>
                            <td class="text-end fw-bold tabular-nums">{{ number_format($day['clicks']) }}</td>
                            <td class="text-end tabular-nums">{{ number_format($day['impressions']) }}</td>
                            <td class="text-end tabular-nums">{{ number_format($day['ctr'] * 100, 2) }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
