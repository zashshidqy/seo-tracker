@extends('layouts.app')

@section('title', 'Keyword Monitor (GSC)')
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
    $activeDevice = $filters['device'] ?? 'desktop';
    $activeCountry = $filters['country'] ?? 'ID';
    $deviceLabel = $overview['device_label'] ?? ($activeDevice === 'mobile' ? 'Mobile' : 'Desktop');
    $countryLabel = $overview['country_label'] ?? ($activeCountry === 'ID' ? 'Indonesia (ID)' : 'Semua Negara');
    $tz = config('app.timezone');

    $desktopSwitchUrl = route('keywords.index', array_filter([
        'device' => 'desktop',
        'country' => $activeCountry,
        'q' => $filters['q'] ?: null,
        'range_filter' => $filters['range_filter'] ?: null,
        'sort' => $filters['sort'] !== 'impressions_desc' ? $filters['sort'] : null,
        'start_date' => $filters['start_date'] ?: null,
        'end_date' => $filters['end_date'] ?: null,
    ]));

    $mobileSwitchUrl = route('keywords.index', array_filter([
        'device' => 'mobile',
        'country' => $activeCountry,
        'q' => $filters['q'] ?: null,
        'range_filter' => $filters['range_filter'] ?: null,
        'sort' => $filters['sort'] !== 'impressions_desc' ? $filters['sort'] : null,
        'start_date' => $filters['start_date'] ?: null,
        'end_date' => $filters['end_date'] ?: null,
    ]));

    $countryIdUrl = route('keywords.index', array_filter([
        'device' => $activeDevice,
        'country' => 'ID',
        'q' => $filters['q'] ?: null,
        'range_filter' => $filters['range_filter'] ?: null,
        'sort' => $filters['sort'] !== 'impressions_desc' ? $filters['sort'] : null,
        'start_date' => $filters['start_date'] ?: null,
        'end_date' => $filters['end_date'] ?: null,
    ]));

    $countryAllUrl = route('keywords.index', array_filter([
        'device' => $activeDevice,
        'country' => 'all',
        'q' => $filters['q'] ?: null,
        'range_filter' => $filters['range_filter'] ?: null,
        'sort' => $filters['sort'] !== 'impressions_desc' ? $filters['sort'] : null,
        'start_date' => $filters['start_date'] ?: null,
        'end_date' => $filters['end_date'] ?: null,
    ]));
@endphp

@section('content')
    <x-nb.page-header
        title="Keyword Monitor"
        description="Pantau performa keyword pada tingkat website berdasarkan Google Search Console API (dimensi query)."
        badge="GSC"
        badge-variant="info"
        :accent="true"
    >
        <x-slot:badges>
            @if ($connected)
                <x-nb.badge variant="pass" icon="bi-google">GSC Terhubung</x-nb.badge>
            @else
                <x-nb.badge variant="fail" icon="bi-plug">GSC Belum Terhubung</x-nb.badge>
            @endif
            <x-nb.badge variant="neutral">Dimensi: query</x-nb.badge>
        </x-slot:badges>

        <x-slot:meta>
            @if ($propertyUrl)
                <span>Properti: <strong class="text-dark">{{ $propertyUrl }}</strong></span>
            @endif
            <span>
                Sinkronisasi Keyword Monitor:
                <strong class="text-dark">{{ $latestSync?->finished_at?->timezone($tz)->format('d M Y H:i') ?? ($latestSync ? $latestSync->statusLabelIndonesian() : 'Belum pernah') }}</strong>
            </span>
            <span>
                Data GSC terbaru:
                <strong class="text-dark">{{ $latestDataDate ?: 'Belum tersedia' }}</strong>
            </span>
            <span>Jadwal otomatis: <strong class="text-dark">Mingguan (Senin 03:00 {{ $tz }})</strong></span>
        </x-slot:meta>

        <x-slot:actions>
            <x-nb.button :href="route('article-performance.index', ['device' => $activeDevice, 'country' => $activeCountry])" size="sm" icon="bi-file-earmark-bar-graph">
                Article Performance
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
                        <input type="hidden" name="device" value="{{ $activeDevice }}">
                        <input type="hidden" name="country" value="{{ $activeCountry }}">
                        <x-nb.button
                            type="submit"
                            size="sm"
                            variant="primary"
                            icon="bi-arrow-clockwise"
                            :disabled="$activeSync !== null"
                            loading-text="Memulai sinkronisasi..."
                        >
                            {{ $activeSync !== null ? 'Sinkronisasi Berjalan...' : 'Update Keyword Monitor' }}
                        </x-nb.button>
                    </form>
                @endcan
            @endif
        </x-slot:actions>

        <div class="small text-muted">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
            Posisi yang ditampilkan merupakan posisi rata-rata dari Google Search Console, bukan posisi aktual yang selalu sama pada setiap pencarian.
            @if ($activeCountry === 'ID')
                Data filter negara Indonesia (ID) bersifat agregat nasional dan tidak menjamin posisi yang sama di seluruh kota.
            @endif
        </div>
    </x-nb.page-header>

    {{-- Live Async GSC Sync Polling --}}
    @if ($activeSync !== null)
        <x-nb.state
            variant="loading"
            :title="'Sinkronisasi Keyword Monitor #'.$activeSync->id.' — '.$activeSync->statusLabelIndonesian()"
            description="Mengambil data performa query dari Google Search Console API (Desktop & Mobile terpisah) melalui queue worker. Halaman akan diperbarui otomatis setelah selesai."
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
            description="Hubungkan akun Google Search Console melalui menu Google Connection untuk memantau performa keyword website."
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
            <x-nb.alert variant="fail" title="Sinkronisasi Keyword Monitor Terakhir Gagal" class="mb-4">
                {{ $latestSync->error_message ?: 'Gagal menghubungi Google Search Console API.' }}
                @if ($hasData)
                    <span class="d-block mt-1">Data historis sebelumnya tetap dipertahankan dan tidak dihapus.</span>
                @endif
            </x-nb.alert>
        @endif

        {{-- Device & Country Segmented Controls --}}
        <div class="nb-card p-3 mb-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex flex-wrap align-items-center gap-3">
                <div>
                    <div class="small text-muted fw-bold text-uppercase mb-1" style="font-size: 0.7rem; letter-spacing: 0.04em;">
                        Perangkat (Terpisah)
                    </div>
                    <div class="nb-segmented" role="group" aria-label="Pilih perangkat GSC">
                        <a href="{{ $desktopSwitchUrl }}" class="nb-segmented-item {{ $activeDevice === 'desktop' ? 'is-active' : '' }}" aria-current="{{ $activeDevice === 'desktop' ? 'page' : 'false' }}">
                            <i class="bi bi-laptop" aria-hidden="true"></i>
                            Desktop
                        </a>
                        <a href="{{ $mobileSwitchUrl }}" class="nb-segmented-item {{ $activeDevice === 'mobile' ? 'is-active' : '' }}" aria-current="{{ $activeDevice === 'mobile' ? 'page' : 'false' }}">
                            <i class="bi bi-phone" aria-hidden="true"></i>
                            Mobile
                        </a>
                    </div>
                </div>

                <div>
                    <div class="small text-muted fw-bold text-uppercase mb-1" style="font-size: 0.7rem; letter-spacing: 0.04em;">
                        Negara
                    </div>
                    <div class="nb-segmented" role="group" aria-label="Pilih negara GSC">
                        <a href="{{ $countryIdUrl }}" class="nb-segmented-item {{ $activeCountry === 'ID' ? 'is-active' : '' }}" aria-current="{{ $activeCountry === 'ID' ? 'page' : 'false' }}">
                            <i class="bi bi-geo-alt-fill" aria-hidden="true"></i>
                            Indonesia (ID)
                        </a>
                        <a href="{{ $countryAllUrl }}" class="nb-segmented-item {{ $activeCountry === 'all' ? 'is-active' : '' }}" aria-current="{{ $activeCountry === 'all' ? 'page' : 'false' }}">
                            <i class="bi bi-globe" aria-hidden="true"></i>
                            Semua Negara
                        </a>
                    </div>
                </div>
            </div>

            <div class="small text-muted text-md-end">
                <div>Filter aktif: <strong class="text-dark">{{ $deviceLabel }} · {{ $countryLabel }}</strong></div>
                @if ($overview['active_start_date'] && $overview['active_end_date'])
                    <div>Periode data: <strong class="text-dark">{{ $overview['active_start_date'] }}</strong> s.d. <strong class="text-dark">{{ $overview['active_end_date'] }}</strong></div>
                @endif
            </div>
        </div>

        {{-- 4 Summary Cards --}}
        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3">
                <x-nb.metric-card
                    label="Total Keyword"
                    :value="number_format($stats['total_keywords'])"
                    icon="bi-search"
                    :accent="$hasData ? 'primary' : 'none'"
                    :meta="$deviceLabel.' · '.$countryLabel"
                    source="GSC API"
                />
            </div>
            <div class="col-6 col-xl-3">
                <x-nb.metric-card
                    label="Total Clicks"
                    :value="number_format($stats['total_clicks'])"
                    icon="bi-cursor-fill"
                    :accent="$stats['total_clicks'] > 0 ? 'support' : 'none'"
                    meta="Total klik pada periode aktif"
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
                <input type="hidden" name="country" value="{{ $activeCountry }}">
                <div class="col-12 col-md-4 col-lg-3">
                    <x-nb.input name="q" label="Cari Keyword" :value="$filters['q']" placeholder="Contoh: access door lock..." />
                </div>
                <div class="col-6 col-md-4 col-lg-3">
                    <x-nb.select
                        name="range_filter"
                        label="Rentang Posisi Rata-rata (GSC)"
                        :options="[
                            '' => 'Semua Rentang Posisi',
                            'range_1_10' => 'Rentang posisi rata-rata 1–10 ('.$stats['range_1_10'].')',
                            'range_11_20' => 'Rentang posisi rata-rata 11–20 ('.$stats['range_11_20'].')',
                            'range_21_30' => 'Rentang posisi rata-rata 21–30 ('.$stats['range_21_30'].')',
                            'range_gt_30' => 'Rentang posisi rata-rata di atas 30 ('.$stats['range_gt_30'].')',
                        ]"
                        :selected="$filters['range_filter']"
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
                            'position_asc' => 'Posisi Rata-rata Terkecil',
                            'position_desc' => 'Posisi Rata-rata Terbesar',
                            'keyword_asc' => 'Keyword (A–Z)',
                        ]"
                        :selected="$filters['sort']"
                    />
                </div>
                <div class="col-6 col-md-4 col-lg-1-5" style="flex: 1 0 130px;">
                    <x-nb.input type="date" name="start_date" label="Tanggal Mulai" :value="$filters['start_date'] ?: ($overview['active_start_date'] ?? '')" />
                </div>
                <div class="col-6 col-md-4 col-lg-1-5" style="flex: 1 0 130px;">
                    <x-nb.input type="date" name="end_date" label="Tanggal Akhir" :value="$filters['end_date'] ?: ($overview['active_end_date'] ?? '')" />
                </div>
                <div class="col-12 col-md-4 col-lg-auto d-flex gap-1">
                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-funnel-fill">Terapkan</x-nb.button>
                    <x-nb.button :href="route('keywords.index', ['device' => $activeDevice, 'country' => $activeCountry])" size="sm" icon="bi-arrow-counterclockwise" title="Reset filter"></x-nb.button>
                </div>
            </form>
        </x-nb.card>

        @if (! $hasData)
            <x-nb.state
                variant="empty"
                icon="bi-binoculars"
                :title="'Belum Ada Data Keyword GSC untuk '.$deviceLabel.' — '.$countryLabel"
                description="Klik tombol 'Update Keyword Monitor' di atas untuk mengambil data query resmi dari Google Search Console API untuk perangkat Desktop dan Mobile secara terpisah."
                class="mb-4"
            />
        @else
            {{-- Desktop & Tablet Compact Sticky Table --}}
            <div class="nb-card mb-4 d-none d-md-block">
                <div class="nb-table-toolbar d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <span class="fw-bold">
                        Keyword Monitor — {{ $deviceLabel }} · {{ $countryLabel }} ({{ number_format($keywords->total()) }})
                    </span>
                    <span class="small text-muted">
                        Data tingkat website (dimensi <code>query</code>). Klik keyword untuk melihat histori &amp; seluruh URL artikel terkait.
                    </span>
                </div>

                <div class="table-responsive nb-sticky-table-wrap">
                    <table class="table nb-table nb-table-compact mb-0">
                        <caption class="visually-hidden">Tabel Keyword Monitor Google Search Console (dimensi query)</caption>
                        <thead>
                            <tr>
                                <th class="nb-col-keyword">Keyword</th>
                                <th class="text-end nb-col-num">Clicks</th>
                                <th class="text-end nb-col-num">Impressions</th>
                                <th class="text-end nb-col-num">CTR</th>
                                <th class="text-end nb-col-rank">Posisi Rata-rata</th>
                                <th class="nb-col-articles">Artikel</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($keywords as $item)
                                @php
                                    $posMeta = $item['position_meta'];
                                    $articlesCount = (int) ($item['articles_count'] ?? 0);
                                    $detailUrl = route('keywords.show', array_filter([
                                        'queryHash' => $item['query_hash'],
                                        'device' => $activeDevice,
                                        'country' => $activeCountry,
                                        'start_date' => $filters['start_date'] ?: null,
                                        'end_date' => $filters['end_date'] ?: null,
                                    ]));
                                    $articlePerfDetailUrl = route('article-performance.show', array_filter([
                                        'queryHash' => $item['query_hash'],
                                        'device' => $activeDevice,
                                        'country' => $activeCountry,
                                        'start_date' => $filters['start_date'] ?: null,
                                        'end_date' => $filters['end_date'] ?: null,
                                    ]));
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
                                    <td class="text-end tabular-nums">
                                        <div class="fw-bold text-dark">{{ $posMeta['position_display'] }}</div>
                                        @if ($posMeta['raw_position'] !== null)
                                            <div class="small text-muted" style="font-size: 0.72rem;" title="{{ $posMeta['range_label'] }}">
                                                {{ $posMeta['range_short'] }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="nb-col-articles">
                                        <div class="d-flex flex-wrap align-items-center gap-1">
                                            @if ($articlesCount > 0)
                                                <a href="{{ $articlePerfDetailUrl }}" class="nb-badge nb-badge-info text-decoration-none" title="Lihat seluruh artikel pada Article Performance">
                                                    <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                                                    {{ $articlesCount }} artikel
                                                </a>
                                            @else
                                                <span class="small text-muted">Belum ada URL</span>
                                            @endif
                                            <a href="{{ $detailUrl }}" class="btn-nb btn-nb-sm">Detail</a>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="p-4">
                                        <x-nb.state variant="empty" icon="bi-search" title="Tidak ada keyword cocok dengan filter" description="Ubah kata kunci pencarian, rentang posisi rata-rata, atau reset filter." />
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

            {{-- Mobile Responsive Card Layout --}}
            <div class="d-md-none d-flex flex-column gap-3 mb-4">
                @forelse ($keywords as $item)
                    @php
                        $posMeta = $item['position_meta'];
                        $articlesCount = (int) ($item['articles_count'] ?? 0);
                        $detailUrl = route('keywords.show', array_filter([
                            'queryHash' => $item['query_hash'],
                            'device' => $activeDevice,
                            'country' => $activeCountry,
                            'start_date' => $filters['start_date'] ?: null,
                            'end_date' => $filters['end_date'] ?: null,
                        ]));
                    @endphp
                    <div class="nb-card p-3">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <a href="{{ $detailUrl }}" class="fw-bold text-dark text-decoration-underline">{{ $item['query'] }}</a>
                            <div class="text-end text-nowrap">
                                <div class="fw-bold tabular-nums">{{ $posMeta['position_display'] }}</div>
                                <div class="small text-muted" style="font-size: 0.7rem;">Posisi Rata-rata</div>
                            </div>
                        </div>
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
                        <div class="d-flex justify-content-between align-items-center gap-2 pt-2 border-top">
                            <span class="small text-muted">{{ $articlesCount }} artikel · {{ $posMeta['range_short'] }}</span>
                            <x-nb.button :href="$detailUrl" size="sm" icon="bi-eye">Detail</x-nb.button>
                        </div>
                    </div>
                @empty
                    <x-nb.state variant="empty" icon="bi-search" title="Tidak ada keyword cocok dengan filter" description="Ubah pencarian atau reset filter." />
                @endforelse

                @if ($keywords->hasPages())
                    <div class="nb-pagination">{{ $keywords->links() }}</div>
                @endif
            </div>

            <p class="small text-muted mb-4">
                <i class="bi bi-shield-check me-1" aria-hidden="true"></i>
                <strong>Catatan Agregasi &amp; Batas GSC:</strong>
                Posisi rata-rata multi-hari dihitung dengan pembobotan impresi <code>SUM(position × impressions) / SUM(impressions)</code> dalam perangkat dan negara yang sama.
                Google Search Console API tidak menjamin seluruh baris query tersedia pada setiap respons (batas privasi &amp; sampling GSC).
            </p>
        @endif

        {{-- Independent Keyword Monitor Sync History --}}
        @if ($recentSyncs->isNotEmpty())
            <x-nb.table caption="Riwayat sinkronisasi Google Search Console — Keyword Monitor">
                <x-slot:toolbar>
                    <span class="fw-bold">
                        <i class="bi bi-clock-history me-1" aria-hidden="true"></i>
                        Riwayat Sinkronisasi Keyword Monitor ({{ $recentSyncs->count() }} terbaru)
                    </span>
                </x-slot:toolbar>
                <x-slot:head>
                    <tr>
                        <th>ID</th>
                        <th>Tipe</th>
                        <th>Perangkat &amp; Negara</th>
                        <th>Status</th>
                        <th>Periode Data</th>
                        <th class="text-end">Baris Diterima</th>
                        <th class="text-end">Keyword</th>
                        <th>Selesai</th>
                    </tr>
                </x-slot:head>
                @foreach ($recentSyncs as $run)
                    <tr>
                        <td class="fw-bold">#{{ $run->id }}</td>
                        <td class="small">{{ $run->syncTypeLabel() }}</td>
                        <td class="small">{{ $run->deviceLabel() }} · {{ $run->countryLabel() }}</td>
                        <td><x-nb.badge :variant="$run->statusBadgeVariant()">{{ $run->statusLabelIndonesian() }}</x-nb.badge></td>
                        <td class="small text-nowrap">{{ $run->start_date?->toDateString() }} s.d. {{ $run->end_date?->toDateString() }}</td>
                        <td class="text-end tabular-nums">{{ number_format($run->rows_received) }}</td>
                        <td class="text-end tabular-nums">{{ number_format($run->keywords_processed) }}</td>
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
