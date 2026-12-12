@extends('layouts.app')

@section('title', 'Keyword Monitor')
@section('breadcrumb', 'SEO TRACKER / Search Performance / Keyword Monitor')
@section('page_title', 'Keyword Monitor')

@php
    $connected = (bool) ($overview['connected'] ?? false);
    $propertyUrl = $overview['property_url'] ?? null;
    $stats = $overview['stats'];
    $keywords = $overview['keywords'];
    $latestSync = $overview['latest_sync'];
    $activeSync = $overview['active_sync'];
    $recentSyncs = $overview['recent_syncs'];
    $latestDataDate = $overview['latest_data_date'];
    $hasData = (bool) ($overview['has_data'] ?? false);
    $tz = config('app.timezone');
@endphp

@section('content')
    <x-nb.page-header
        title="Keyword Monitor"
        description="Pantau keyword yang mendatangkan klik dan impresi ke website melalui Google Search Console."
        :accent="true"
    >
        <x-slot:badges>
            @if ($connected)
                <x-nb.badge variant="pass" icon="bi-google">GSC Terhubung</x-nb.badge>
            @else
                <x-nb.badge variant="fail" icon="bi-plug">GSC Belum Terhubung</x-nb.badge>
            @endif
            <x-nb.badge variant="info">Sumber: Google Search Console API</x-nb.badge>
        </x-slot:badges>

        <x-slot:meta>
            @if ($propertyUrl)
                <span>Properti: <strong class="text-dark">{{ $propertyUrl }}</strong></span>
            @endif
            <span>
                Sinkronisasi terakhir:
                <strong class="text-dark">{{ $latestSync?->finished_at?->timezone($tz)->format('d M Y H:i') ?? ($latestSync ? $latestSync->statusLabelIndonesian() : 'Belum pernah') }}</strong>
            </span>
            <span>
                Data GSC terbaru:
                <strong class="text-dark">{{ $latestDataDate ?: 'Belum tersedia' }}</strong>
            </span>
            <span>Jadwal otomatis: <strong class="text-dark">Setiap Senin 03:00 {{ $tz }}</strong></span>
        </x-slot:meta>

        <x-slot:actions>
            <x-nb.button :href="route('serp-ranking.index')" size="sm" icon="bi-trophy-fill">
                SERP Ranking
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
                            {{ $activeSync !== null ? 'Sinkronisasi Berjalan...' : 'Update Sekarang' }}
                        </x-nb.button>
                    </form>
                @endcan
            @endif
        </x-slot:actions>

        <div class="small text-muted">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
            Halaman ini menampilkan performa pencarian resmi Google Search Console (<strong>Clicks</strong>, <strong>Impressions</strong>, <strong>CTR</strong>, dan artikel yang memperoleh impresi).
            Data GSC tidak digunakan sebagai nomor posisi ranking; untuk memantau <strong>Organic Ranking</strong> aktual per artikel (angka bulat 1–30), gunakan menu terpisah
            <a href="{{ route('serp-ranking.index') }}" class="fw-bold text-dark text-decoration-underline">SERP Ranking</a>.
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
        <x-nb.card title="Filter &amp; Pencarian Query GSC" class="mb-4">
            <form method="GET" action="{{ route('keywords.index') }}" class="row g-3 align-items-end">
                <div class="col-12 col-md-4 col-lg-4">
                    <x-nb.input name="q" label="Cari Keyword" :value="$filters['q']" placeholder="Contoh: jasa pasang cctv..." />
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <x-nb.select
                        name="sort"
                        label="Urutkan"
                        :options="[
                            'impressions_desc' => 'Impressions Tertinggi',
                            'clicks_desc' => 'Clicks Tertinggi',
                            'ctr_desc' => 'CTR Tertinggi',
                            'keyword_asc' => 'Keyword (A–Z)',
                        ]"
                        :selected="$filters['sort']"
                    />
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <x-nb.input type="date" name="start_date" label="Tanggal Mulai" :value="$filters['start_date'] ?: ($overview['active_start_date'] ?? '')" />
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <x-nb.input type="date" name="end_date" label="Tanggal Akhir" :value="$filters['end_date'] ?: ($overview['active_end_date'] ?? '')" />
                </div>
                <div class="col-6 col-md-3 col-lg-2 d-flex gap-2">
                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-funnel-fill" class="flex-grow-1">Terapkan</x-nb.button>
                    <x-nb.button :href="route('keywords.index')" size="sm" icon="bi-arrow-counterclockwise" title="Reset filter">Reset</x-nb.button>
                </div>
            </form>
        </x-nb.card>

        @if (! $hasData)
            <x-nb.state
                variant="empty"
                icon="bi-binoculars"
                title="Data GSC Keyword Belum Tersedia"
                description="Klik tombol 'Update Sekarang' di atas untuk mengambil data performa query dari Google Search Console."
                class="mb-4"
            />
        @else
            {{-- Desktop & Tablet Compact Sticky Table --}}
            <div class="nb-card mb-4 d-none d-md-block">
                <div class="nb-table-toolbar d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <span class="fw-bold">Daftar Search Query GSC ({{ number_format($keywords->total()) }})</span>
                    @if ($overview['active_start_date'] && $overview['active_end_date'])
                        <span class="small text-muted">
                            Periode aktif: <strong>{{ $overview['active_start_date'] }}</strong> s.d. <strong>{{ $overview['active_end_date'] }}</strong>
                        </span>
                    @endif
                </div>

                <div class="table-responsive nb-sticky-table-wrap">
                    <table class="table nb-table nb-table-compact mb-0">
                        <caption class="visually-hidden">Daftar performa query Google Search Console</caption>
                        <thead>
                            <tr>
                                <th class="nb-col-keyword">Keyword</th>
                                <th class="text-end nb-col-num">Clicks</th>
                                <th class="text-end nb-col-num">Impressions</th>
                                <th class="text-end nb-col-num">CTR</th>
                                <th class="nb-col-articles">Artikel terdeteksi</th>
                                <th class="text-center nb-col-date">Terakhir diperbarui</th>
                                <th class="text-end nb-col-actions">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($keywords as $item)
                                @php
                                    $articlesCount = (int) ($item['articles_count'] ?? 0);
                                    $detailUrl = route('keywords.show', array_filter([
                                        'queryHash' => $item['query_hash'],
                                        'start_date' => $filters['start_date'] ?: null,
                                        'end_date' => $filters['end_date'] ?: null,
                                    ]));
                                    $serpId = $item['serp_managed_keyword_id'] ?? null;
                                @endphp
                                <tr>
                                    <td class="nb-col-keyword">
                                        <a href="{{ $detailUrl }}" class="fw-bold text-dark text-decoration-underline nb-clamp-2" title="{{ $item['query'] }}">
                                            {{ $item['query'] }}
                                        </a>
                                    </td>
                                    <td class="text-end fw-bold tabular-nums">{{ number_format($item['clicks']) }}</td>
                                    <td class="text-end tabular-nums">{{ number_format($item['impressions']) }}</td>
                                    <td class="text-end tabular-nums">{{ number_format($item['ctr'] * 100, 2) }}%</td>
                                    <td class="nb-col-articles">
                                        @if ($articlesCount > 0)
                                            <a href="{{ $detailUrl }}" class="nb-badge nb-badge-info text-decoration-none">
                                                <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                                                {{ $articlesCount }} artikel
                                            </a>
                                        @else
                                            <span class="small text-muted">Belum terdeteksi</span>
                                        @endif
                                    </td>
                                    <td class="text-center small text-muted text-nowrap">{{ $item['last_data_date'] }}</td>
                                    <td class="text-end text-nowrap">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <x-nb.button :href="$detailUrl" size="sm" icon="bi-eye">Detail</x-nb.button>
                                            @if ($serpId)
                                                <x-nb.button :href="route('serp-ranking.show', $serpId)" size="sm" variant="support" icon="bi-trophy-fill" title="Buka halaman SERP Ranking (data terpisah)">
                                                    Lihat di SERP Ranking
                                                </x-nb.button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="p-4">
                                        <x-nb.state variant="empty" icon="bi-search" title="Tidak ada query cocok dengan filter" description="Ubah kata kunci pencarian atau reset filter untuk melihat seluruh data GSC." />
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
                        $articlesCount = (int) ($item['articles_count'] ?? 0);
                        $detailUrl = route('keywords.show', array_filter([
                            'queryHash' => $item['query_hash'],
                            'start_date' => $filters['start_date'] ?: null,
                            'end_date' => $filters['end_date'] ?: null,
                        ]));
                        $serpId = $item['serp_managed_keyword_id'] ?? null;
                    @endphp
                    <div class="nb-card p-3">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <a href="{{ $detailUrl }}" class="fw-bold text-dark text-decoration-underline">{{ $item['query'] }}</a>
                            <span class="small text-muted text-nowrap">{{ $item['last_data_date'] }}</span>
                        </div>
                        <div class="row g-2 small mb-2">
                            <div class="col-4">
                                <div class="text-muted">Clicks</div>
                                <div class="fw-bold">{{ number_format($item['clicks']) }}</div>
                            </div>
                            <div class="col-4">
                                <div class="text-muted">Impressions</div>
                                <div class="fw-bold">{{ number_format($item['impressions']) }}</div>
                            </div>
                            <div class="col-4">
                                <div class="text-muted">CTR</div>
                                <div class="fw-bold">{{ number_format($item['ctr'] * 100, 2) }}%</div>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top">
                            <span class="small text-muted">{{ $articlesCount }} artikel terdeteksi</span>
                            <div class="d-flex gap-1">
                                <x-nb.button :href="$detailUrl" size="sm" icon="bi-eye">Detail</x-nb.button>
                                @if ($serpId)
                                    <x-nb.button :href="route('serp-ranking.show', $serpId)" size="sm" variant="support" icon="bi-trophy-fill">SERP</x-nb.button>
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <x-nb.state variant="empty" icon="bi-search" title="Tidak ada query cocok dengan filter" description="Ubah kata kunci pencarian atau reset filter." />
                @endforelse

                @if ($keywords->hasPages())
                    <div class="nb-pagination">{{ $keywords->links() }}</div>
                @endif
            </div>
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
