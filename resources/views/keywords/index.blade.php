@extends('layouts.app')

@section('title', 'Keyword Monitor (Beta)')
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

    $activeTab = $workspace['active_tab'];
    $wsSummary = $workspace['summary'];
    $tz = config('app.timezone');

    $tabItems = [
        [
            'label' => 'Overview',
            'icon' => 'bi-grid-fill',
            'href' => route('keywords.index', ['tab' => 'overview']),
            'active' => $activeTab === 'overview',
            'count' => $wsSummary['total_keywords'],
        ],
        [
            'label' => 'Manage Keywords',
            'icon' => 'bi-tags-fill',
            'href' => route('keywords.index', ['tab' => 'manage']),
            'active' => $activeTab === 'manage',
            'count' => $wsSummary['total_all_managed'],
        ],
        [
            'label' => 'Manual SERP Checks',
            'icon' => 'bi-clipboard-check-fill',
            'href' => route('keywords.index', ['tab' => 'checks']),
            'active' => $activeTab === 'checks',
            'count' => null,
        ],
        [
            'label' => 'History',
            'icon' => 'bi-clock-history',
            'href' => route('keywords.index', ['tab' => 'history']),
            'active' => $activeTab === 'history',
            'count' => null,
        ],
    ];
@endphp

@section('content')
    {{-- Page Header --}}
    <x-nb.page-header
        title="Keyword Monitor"
        description="Pantau keyword target melalui dua sumber gratis yang terpisah: Google Search Console (otomatis mingguan) dan Hasil Observasi Manual (pemeriksaan langsung di Google untuk Desktop & Mobile)."
        badge="BETA"
        badge-variant="warning"
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="pass" icon="bi-cash-stack">Gratis (Tanpa API Berbayar)</x-nb.badge>
            @if ($connected)
                <x-nb.badge variant="pass" icon="bi-google">GSC Terhubung</x-nb.badge>
            @else
                <x-nb.badge variant="fail" icon="bi-plug">GSC Belum Terhubung</x-nb.badge>
            @endif
        </x-slot:badges>

        <x-slot:meta>
            <span>
                GSC Sync terakhir:
                <strong class="text-dark">{{ $latestSync?->finished_at?->timezone($tz)->format('d M Y H:i') ?? ($latestSync ? $latestSync->statusLabelIndonesian() : 'Belum pernah') }}</strong>
            </span>
            <span>
                SERP Manual Check terakhir:
                <strong class="text-dark">{{ $wsSummary['latest_manual_check_at'] ? \Carbon\CarbonImmutable::parse($wsSummary['latest_manual_check_at'])->timezone($tz)->format('d M Y H:i') : 'Belum pernah' }}</strong>
            </span>
            <span>
                Konfigurasi default: <strong class="text-dark">Indonesia (Umum) · Bahasa id · Batas 30 hasil</strong>
            </span>
        </x-slot:meta>

        <x-slot:actions>
            @can('create', App\Models\ManagedKeyword::class)
                <x-nb.button :href="route('manage-keywords.create')" size="sm" icon="bi-plus-lg">
                    + Tambah Keyword
                </x-nb.button>
            @endcan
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
                            {{ $activeSync !== null ? 'Sync GSC Berjalan...' : 'Update Sekarang' }}
                        </x-nb.button>
                    </form>
                @endcan
            @endif
        </x-slot:actions>

        <x-nb.tabs :items="$tabItems" label="Tab Keyword Monitor" />
    </x-nb.page-header>

    {{-- Live Async GSC Sync Polling State --}}
    @if ($activeSync !== null)
        <x-nb.state
            variant="loading"
            :title="'Sinkronisasi GSC Keyword Monitor #'.$activeSync->id.' — '.$activeSync->statusLabelIndonesian()"
            description="Mengambil data performa resmi dari Google Search Console API melalui queue worker. Pemeriksaan SERP manual tetap terpisah."
            class="mb-4"
            data-job-poll-url="{{ route('keywords.sync.status', $activeSync) }}"
        />
    @endif

    @if ($dateFilterError)
        <x-nb.alert variant="warning" title="Filter Tanggal Tidak Valid" class="mb-4">
            {{ $dateFilterError }}
        </x-nb.alert>
    @endif

    {{-- ====================================================================
         TAB 1: OVERVIEW (Unified Free View + Separate GSC Weekly Data)
         ==================================================================== --}}
    @if ($activeTab === 'overview')
        @if ($wsSummary['needs_manual_reminder'])
            <x-nb.alert variant="warning" title="Pengingat Pemeriksaan SERP Manual" class="mb-4">
                Pemeriksaan SERP manual terakhir sudah lebih dari 7 hari lalu atau belum pernah dicatat. Sinkronisasi GSC mingguan <strong>tidak otomatis memperbarui ranking manual</strong> — buka tab
                <a href="{{ route('keywords.index', ['tab' => 'checks']) }}" class="fw-bold text-decoration-underline">Manual SERP Checks</a>
                untuk mencatat observasi terbaru.
            </x-nb.alert>
        @endif

        {{-- Overview Summary Cards --}}
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <x-nb.metric-card
                    label="Total Keyword Aktif"
                    :value="number_format($wsSummary['total_keywords'])"
                    :meta="'Total terdaftar: '.$wsSummary['total_all_managed']"
                    icon="bi-tags-fill"
                    source="Manage Keywords"
                />
            </div>
            <div class="col-6 col-lg-3">
                <x-nb.metric-card
                    label="Memiliki Data GSC"
                    :value="number_format($wsSummary['with_gsc_data'])"
                    meta="Tercatat pada query GSC aktif"
                    icon="bi-google"
                    source="GSC API"
                />
            </div>
            <div class="col-6 col-lg-3">
                <x-nb.metric-card
                    label="Sudah Diperiksa Manual"
                    :value="number_format($wsSummary['checked_manual'])"
                    meta="Memiliki observasi Desktop/Mobile"
                    icon="bi-clipboard-check-fill"
                    source="Observasi Manual"
                />
            </div>
            <div class="col-6 col-lg-3">
                <x-nb.metric-card
                    label="Belum Diperiksa Manual"
                    :value="number_format($wsSummary['unchecked_manual'])"
                    meta="Tidak diisi angka perkiraan"
                    icon="bi-hourglass-split"
                    source="Observasi Manual"
                />
            </div>
        </div>

        <x-nb.alert variant="info" title="Dua Sumber Data Terpisah (100% Gratis)" class="mb-4">
            <strong>Ranking Desktop &amp; Mobile</strong> hanya berasal dari <strong>Hasil Observasi Manual</strong> (pemeriksaan langsung di browser pada 30 hasil organik pertama).
            <strong>Posisi Rata-rata GSC</strong> berasal dari Google Search Console API (otomatis mingguan) dan ditampilkan pada kolom tersendiri.
            Hasil observasi manual mencerminkan kondisi pencarian saat sesi diperiksa, bukan jaminan urutan identik di semua daerah Indonesia.
        </x-nb.alert>

        {{-- Unified Keyword Table (Desktop / Mobile Manual + Separate GSC Column) --}}
        <x-nb.table caption="Ringkasan keyword target (Hasil Observasi Manual vs Posisi Rata-rata GSC)" class="mb-4">
            <x-slot:toolbar>
                <form method="GET" action="{{ route('keywords.index') }}" class="row g-2 align-items-end">
                    <input type="hidden" name="tab" value="overview">
                    <div class="col-12 col-md-5">
                        <label for="overview_q" class="nb-label mb-1">Cari Keyword Target</label>
                        <input id="overview_q" type="search" name="q" value="{{ $filters['q'] }}" class="form-control nb-input" placeholder="Ketik kata kunci...">
                    </div>
                    <div class="col-6 col-md-4">
                        <label for="overview_device" class="nb-label mb-1">Filter Tampilan Perangkat</label>
                        <select id="overview_device" name="device" class="form-select nb-input">
                            <option value="all" @selected($filters['device'] === 'all')>Semua (Desktop &amp; Mobile)</option>
                            <option value="desktop" @selected($filters['device'] === 'desktop')>Fokus Desktop</option>
                            <option value="mobile" @selected($filters['device'] === 'mobile')>Fokus Mobile</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-3 d-flex gap-2">
                        <x-nb.button type="submit" variant="primary" size="sm" icon="bi-funnel-fill" class="flex-grow-1">Terapkan</x-nb.button>
                        <x-nb.button :href="route('keywords.index', ['tab' => 'overview'])" size="sm" icon="bi-arrow-counterclockwise">Reset</x-nb.button>
                    </div>
                </form>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th>Keyword</th>
                    @if ($filters['device'] !== 'mobile')
                        <th>Ranking Desktop <span class="d-block small fw-normal text-muted">Observasi Manual</span></th>
                    @endif
                    @if ($filters['device'] !== 'desktop')
                        <th>Ranking Mobile <span class="d-block small fw-normal text-muted">Observasi Manual</span></th>
                    @endif
                    <th>Posisi Rata-rata GSC <span class="d-block small fw-normal text-muted">GSC API (Terpisah)</span></th>
                    <th>Artikel Terbaik</th>
                    <th>Terakhir Diperiksa</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </x-slot:head>

            @forelse ($workspace['overview_rows'] as $row)
                @php
                    $kw = $row['keyword_model'];
                    $dRank = $row['desktop_ranking'];
                    $mRank = $row['mobile_ranking'];
                    $gscInfo = $row['gsc'];
                @endphp
                <tr>
                    <td>
                        <a href="{{ route('manage-keywords.show', $kw) }}" class="fw-bold text-dark text-decoration-underline">
                            {{ $kw->keyword }}
                        </a>
                        <div class="small text-muted">{{ $kw->location_name }} · {{ $kw->language_code }}</div>
                    </td>
                    @if ($filters['device'] !== 'mobile')
                        <td>
                            <div class="fw-bold">{{ $dRank['rank_display'] }}</div>
                            @if ($dRank['rank'] !== null)
                                <div class="small text-muted">{{ $dRank['page_label'] }} · {{ $row['desktop_change']['label'] }}</div>
                            @endif
                        </td>
                    @endif
                    @if ($filters['device'] !== 'desktop')
                        <td>
                            <div class="fw-bold">{{ $mRank['rank_display'] }}</div>
                            @if ($mRank['rank'] !== null)
                                <div class="small text-muted">{{ $mRank['page_label'] }} · {{ $row['mobile_change']['label'] }}</div>
                            @endif
                        </td>
                    @endif
                    <td>
                        @if ($gscInfo !== null && $gscInfo['avg_position'] !== null)
                            <div class="fw-bold">{{ $gscInfo['ranking']['position_display'] }}</div>
                            <div class="small text-muted">
                                {{ number_format($gscInfo['clicks']) }} klik · {{ number_format($gscInfo['impressions']) }} imp
                            </div>
                        @else
                            <span class="small text-muted">Belum ada data GSC</span>
                        @endif
                    </td>
                    <td class="nb-url-cell">
                        @if ($row['best_url'])
                            <div class="fw-semibold small">{{ $row['best_title'] ?: 'Judul artikel tidak tersedia' }}</div>
                            <a href="{{ $row['best_url'] }}" target="_blank" rel="noopener noreferrer" class="small text-dark text-decoration-underline">
                                {{ \Illuminate\Support\Str::limit($row['best_url'], 55) }}
                            </a>
                        @else
                            <span class="small text-muted">Belum diperiksa</span>
                        @endif
                    </td>
                    <td class="small text-muted">
                        {{ $row['last_checked_at'] ? $row['last_checked_at']->timezone($tz)->format('d M Y H:i') : 'Belum diperiksa' }}
                    </td>
                    <td class="text-end">
                        <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                            <a href="{{ $row['google_search_url'] }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm" title="Buka pencarian Google Indonesia">
                                <i class="bi bi-google" aria-hidden="true"></i>
                                Periksa di Google
                            </a>
                            @can('sync', App\Models\ManagedKeyword::class)
                                <x-nb.button :href="route('keywords.index', ['tab' => 'checks', 'keyword_id' => $kw->id])" size="sm" variant="primary" icon="bi-pencil-square">
                                    Catat
                                </x-nb.button>
                            @endcan
                            <x-nb.button :href="route('manage-keywords.show', $kw)" size="sm" icon="bi-eye">
                                Detail
                            </x-nb.button>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="p-4">
                        <x-nb.state
                            variant="empty"
                            icon="bi-tags"
                            title="Belum ada keyword manual terdaftar"
                            description="Klik '+ Tambah Keyword' untuk menambahkan keyword target dan mulai mencatat hasil observasi manual Desktop & Mobile."
                        />
                    </td>
                </tr>
            @endforelse

            @if ($workspace['overview_rows']->hasPages())
                <x-slot:pagination>{{ $workspace['overview_rows']->links() }}</x-slot:pagination>
            @endif
        </x-nb.table>

        {{-- Recent Manual Observations --}}
        @if ($workspace['recent_manual_checks']->isNotEmpty())
            <x-nb.card title="Pemeriksaan Manual Terbaru (Hasil Observasi Manual)" class="mb-4">
                <div class="d-flex flex-column gap-2">
                    @foreach ($workspace['recent_manual_checks'] as $snap)
                        @php
                            $sFmt = \App\Services\Serp\SerpRankFormatter::format($snap->domain_rank, $snap->status, $snap->search_depth);
                        @endphp
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom pb-2">
                            <div>
                                <a href="{{ route('manage-keywords.show', ['managedKeyword' => $snap->managed_keyword_id, 'tab' => $snap->device->value]) }}" class="fw-bold text-dark text-decoration-underline">
                                    {{ $snap->managedKeyword?->keyword ?? 'Keyword #'.$snap->managed_keyword_id }}
                                </a>
                                <x-nb.badge variant="info" class="ms-1">{{ $snap->device->label() }}</x-nb.badge>
                                <x-nb.badge :variant="$sFmt['badge_variant']" class="ms-1">{{ $sFmt['rank_display'] }}</x-nb.badge>
                                @if ($snap->best_url)
                                    <span class="small text-muted ms-1">{{ \Illuminate\Support\Str::limit($snap->best_url, 60) }}</span>
                                @endif
                            </div>
                            <div class="small text-muted">
                                {{ $snap->checked_at?->timezone($tz)->format('d M Y H:i') }}
                                @if ($snap->recorder)
                                    · oleh {{ $snap->recorder->name }}
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-nb.card>
        @endif

        {{-- SEPARATE SECTION: Google Search Console Organic Queries (Weekly Automatic Sync) --}}
        <hr class="border-2 border-dark my-4">

        <div class="mb-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                <div>
                    <h3 class="h5 fw-bold mb-0">
                        <i class="bi bi-google me-1" aria-hidden="true"></i>
                        Data Query Google Search Console (Otomatis Mingguan)
                    </h3>
                    <p class="small text-muted mb-0">
                        Posisi merupakan <strong>average position</strong> dari Google Search Console. Hasil pencarian aktual dapat berbeda berdasarkan lokasi, perangkat, waktu, dan konteks pencarian.
                        <strong>Posisi Website</strong> (<code>query, date</code>) dan <strong>Posisi Artikel</strong> (<code>query, page, date</code>) dipisahkan secara tegas.
                    </p>
                </div>
                <div class="small text-muted">
                    @if ($propertyUrl)
                        Properti: <strong class="text-dark">{{ $propertyUrl }}</strong> ·
                    @endif
                    Data terbaru: <strong class="text-dark">{{ $latestDataDate ?: 'Belum tersedia' }}</strong>
                </div>
            </div>
        </div>

        @if (! $connected)
            <x-nb.state
                variant="empty"
                icon="bi-google"
                title="Google Search Console Belum Terhubung"
                description="Hubungkan akun Google Search Console melalui menu Google Connection untuk mengaktifkan sinkronisasi otomatis mingguan (Senin 03:00)."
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

            {{-- GSC Summary Cards --}}
            <div class="row g-3 mb-4">
                <div class="col-6 col-md-4 col-xl">
                    <x-nb.metric-card label="Total Keyword GSC" :value="number_format($stats['total_keywords'])" icon="bi-search" :accent="$hasData ? 'primary' : 'none'" :meta="$overview['active_start_date'] ? 'Periode: '.$overview['active_start_date'].' s.d. '.$overview['active_end_date'] : 'Belum ada data'" source="GSC API" />
                </div>
                <div class="col-6 col-md-4 col-xl">
                    <x-nb.metric-card label="Halaman 1" :value="number_format($stats['page_1'])" icon="bi-trophy-fill" :accent="$stats['page_1'] > 0 ? 'secondary' : 'none'" meta="Rata-rata 1–10" source="GSC API" />
                </div>
                <div class="col-6 col-md-4 col-xl">
                    <x-nb.metric-card label="Halaman 2" :value="number_format($stats['page_2'])" icon="bi-2-circle-fill" :accent="$stats['page_2'] > 0 ? 'support' : 'none'" meta="Rata-rata >10–20" source="GSC API" />
                </div>
                <div class="col-6 col-md-6 col-xl">
                    <x-nb.metric-card label="Halaman 3" :value="number_format($stats['page_3'])" icon="bi-3-circle-fill" meta="Rata-rata >20–30" source="GSC API" />
                </div>
                <div class="col-6 col-md-6 col-xl">
                    <x-nb.metric-card label="Keyword 30+" :value="number_format($stats['page_30_plus'])" icon="bi-three-dots" meta="Rata-rata > 30" source="GSC API" />
                </div>
            </div>

            {{-- GSC Filter Bar --}}
            <x-nb.card title="Filter &amp; Pencarian Query GSC" class="mb-4">
                <form method="GET" action="{{ route('keywords.index') }}" class="row g-3 align-items-end">
                    <input type="hidden" name="tab" value="overview">
                    <div class="col-12 col-md-4 col-lg-3">
                        <x-nb.input name="q" label="Cari Query GSC" :value="$filters['q']" placeholder="Contoh: jasa cctv..." />
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <x-nb.select
                            name="page_filter"
                            label="Halaman Google"
                            :options="['' => 'Semua Halaman', 'page_1' => 'Halaman 1 (1–10)', 'page_2' => 'Halaman 2 (>10–20)', 'page_3' => 'Halaman 3 (>20–30)', '30_plus' => '30+ (>30)']"
                            :selected="$filters['page_filter']"
                        />
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <x-nb.select
                            name="sort"
                            label="Urutkan"
                            :options="['impressions_desc' => 'Impressions Tertinggi', 'clicks_desc' => 'Clicks Tertinggi', 'position_asc' => 'Posisi Terbaik (#1)', 'position_desc' => 'Posisi Terendah']"
                            :selected="$filters['sort']"
                        />
                    </div>
                    <div class="col-6 col-md-6 col-lg-2">
                        <x-nb.input type="date" name="start_date" label="Tanggal Mulai" :value="$filters['start_date'] ?: ($overview['active_start_date'] ?? '')" />
                    </div>
                    <div class="col-6 col-md-6 col-lg-2">
                        <x-nb.input type="date" name="end_date" label="Tanggal Akhir" :value="$filters['end_date'] ?: ($overview['active_end_date'] ?? '')" />
                    </div>
                    <div class="col-12 col-lg-1 d-flex gap-2">
                        <x-nb.button type="submit" variant="primary" size="sm" class="w-100">Terapkan</x-nb.button>
                    </div>
                </form>
            </x-nb.card>

            @if (! $hasData)
                <x-nb.state
                    variant="empty"
                    icon="bi-binoculars"
                    title="Data GSC Keyword Belum Tersedia"
                    description="Klik tombol 'Update Sekarang' di atas untuk mengambil data Google Search Console."
                    class="mb-4"
                />
            @else
                <x-nb.table caption="Daftar performa query Google Search Console" class="mb-4">
                    <x-slot:toolbar>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <span class="fw-bold">Daftar Query GSC ({{ number_format($keywords->total()) }})</span>
                            @if ($overview['active_start_date'] && $overview['active_end_date'])
                                <span class="small text-muted">
                                    Periode aktif: <strong>{{ $overview['active_start_date'] }}</strong> s.d. <strong>{{ $overview['active_end_date'] }}</strong>
                                    @if ($overview['previous_start_date'] && $overview['previous_end_date'])
                                        · Pembanding: <strong>{{ $overview['previous_start_date'] }}</strong> s.d. <strong>{{ $overview['previous_end_date'] }}</strong>
                                    @endif
                                </span>
                            @endif
                        </div>
                    </x-slot:toolbar>

                    <x-slot:head>
                        <tr>
                            <th>Keyword</th>
                            <th>Posisi Website <span class="d-block small fw-normal text-muted">Rata-rata GSC</span></th>
                            <th>Halaman</th>
                            <th>Artikel &amp; Posisi Artikel</th>
                            <th class="text-end">Clicks</th>
                            <th class="text-end">Impressions</th>
                            <th class="text-end">CTR</th>
                            <th>Perubahan</th>
                            <th>Diperbarui</th>
                        </tr>
                    </x-slot:head>

                    @forelse ($keywords as $item)
                        @php
                            $rank = $item['ranking'];
                            $change = $item['change'];
                            $primaryPage = $item['primary_page'];
                            $extraPages = max(0, (int) ($item['articles_count'] ?? 0) - 1);
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('keywords.show', array_filter(['queryHash' => $item['query_hash'], 'start_date' => $filters['start_date'] ?: null, 'end_date' => $filters['end_date'] ?: null])) }}" class="fw-bold text-decoration-underline text-dark">
                                    {{ $item['query'] }}
                                </a>
                            </td>
                            <td>
                                <div class="fw-bold">{{ $rank['raw_position'] !== null ? $rank['position_display'] : 'Tidak tersedia' }}</div>
                                <div class="small text-muted">{{ $rank['raw_position'] !== null ? $rank['approx_rank_display'] : '—' }}</div>
                            </td>
                            <td><x-nb.badge :variant="$rank['badge_variant']">{{ $rank['page_label'] }}</x-nb.badge></td>
                            <td class="nb-url-cell">
                                @if ($primaryPage)
                                    @php
                                        $pageRank = \App\Services\KeywordMonitor\KeywordRankingFormatter::formatPosition($primaryPage['avg_position']);
                                    @endphp
                                    <div class="fw-semibold small">{{ $primaryPage['page_title'] ?: 'Judul artikel tidak tersedia' }}</div>
                                    <a href="{{ $primaryPage['page_url'] }}" target="_blank" rel="noopener noreferrer" class="small text-muted text-decoration-underline">
                                        {{ \Illuminate\Support\Str::limit($primaryPage['page_url'], 50) }}
                                    </a>
                                    <div class="small text-muted">Posisi Artikel: <strong class="text-dark">{{ $pageRank['position_display'] }}</strong></div>
                                    @if ($extraPages > 0)
                                        <span class="nb-badge nb-badge-info mt-1">+{{ $extraPages }} artikel lainnya</span>
                                    @endif
                                @else
                                    <span class="small text-muted">URL artikel belum tersedia</span>
                                @endif
                            </td>
                            <td class="text-end fw-bold">{{ number_format($item['clicks']) }}</td>
                            <td class="text-end">{{ number_format($item['impressions']) }}</td>
                            <td class="text-end">{{ number_format($item['ctr'] * 100, 2) }}%</td>
                            <td><x-nb.badge :variant="$change['badge_variant']">{{ $change['label'] }}</x-nb.badge></td>
                            <td class="small text-muted">{{ $item['last_data_date'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="p-4">
                                <x-nb.state variant="empty" icon="bi-search" title="Tidak ada query GSC cocok dengan filter" description="Ubah kata kunci pencarian atau reset filter untuk melihat seluruh data." />
                            </td>
                        </tr>
                    @endforelse

                    @if ($keywords->hasPages())
                        <x-slot:pagination>{{ $keywords->links() }}</x-slot:pagination>
                    @endif
                </x-nb.table>
            @endif
        @endif

    {{-- ====================================================================
         TAB 2: MANAGE KEYWORDS (Inline Manual Keyword CRUD)
         ==================================================================== --}}
    @elseif ($activeTab === 'manage')
        <x-nb.card class="mb-4" title="Filter &amp; Pencarian Keyword Manual">
            <form method="GET" action="{{ route('keywords.index') }}" class="row g-3 align-items-end">
                <input type="hidden" name="tab" value="manage">
                <div class="col-12 col-md-6">
                    <x-nb.input name="q" label="Cari Keyword" :value="$filters['q']" placeholder="Ketik keyword..." />
                </div>
                <div class="col-12 col-md-3">
                    <x-nb.select
                        name="status"
                        label="Status Monitoring"
                        :options="['' => 'Semua Status', 'active' => 'Aktif', 'inactive' => 'Nonaktif']"
                        :selected="$filters['status']"
                    />
                </div>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-funnel-fill" class="flex-grow-1">Terapkan</x-nb.button>
                    <x-nb.button :href="route('keywords.index', ['tab' => 'manage'])" size="sm" icon="bi-arrow-counterclockwise">Reset</x-nb.button>
                </div>
            </form>
        </x-nb.card>

        <x-nb.table caption="Daftar Manage Keywords (Gratis — Indonesia Umum)">
            <x-slot:toolbar>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span class="fw-bold">
                        <i class="bi bi-tags-fill me-1" aria-hidden="true"></i>
                        Manage Keywords ({{ number_format($workspace['manage_keywords']->total()) }})
                    </span>
                    @can('create', App\Models\ManagedKeyword::class)
                        <x-nb.button :href="route('manage-keywords.create')" size="sm" variant="primary" icon="bi-plus-lg">
                            + Tambah Keyword
                        </x-nb.button>
                    @endcan
                </div>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th>Keyword &amp; Target URL</th>
                    <th>Konfigurasi</th>
                    <th>Ranking Desktop</th>
                    <th>Ranking Mobile</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </x-slot:head>

            @forelse ($workspace['manage_keywords'] as $item)
                @php
                    $dCfg = $item->configurationFor(\App\Enums\SerpDevice::Desktop);
                    $mCfg = $item->configurationFor(\App\Enums\SerpDevice::Mobile);
                    $dSnap = $dCfg ? ($workspace['snapshots_by_config'][$dCfg->id][0] ?? null) : null;
                    $mSnap = $mCfg ? ($workspace['snapshots_by_config'][$mCfg->id][0] ?? null) : null;
                    $dFmt = \App\Services\Serp\SerpRankFormatter::format($dSnap?->domain_rank, $dSnap?->status);
                    $mFmt = \App\Services\Serp\SerpRankFormatter::format($mSnap?->domain_rank, $mSnap?->status);
                    $googleUrl = \App\Services\Serp\GoogleSearchUrlBuilder::build($item->keyword, $item->country_code, $item->language_code);
                @endphp
                <tr>
                    <td class="nb-url-cell">
                        <a href="{{ route('manage-keywords.show', $item) }}" class="fw-bold text-dark text-decoration-underline">{{ $item->keyword }}</a>
                        @if ($item->target_url)
                            <div class="small text-muted mt-1">Target: {{ $item->target_url }}</div>
                        @endif
                        @if ($item->notes)
                            <div class="small text-muted">{{ \Illuminate\Support\Str::limit($item->notes, 80) }}</div>
                        @endif
                    </td>
                    <td class="small">
                        <div class="fw-semibold">{{ $item->location_name }}</div>
                        <div class="text-muted">{{ $item->country_code }} · {{ $item->language_code }} · Maks 30</div>
                        <div class="mt-1 d-flex gap-1">
                            @if ($dCfg?->is_active)
                                <x-nb.badge variant="info">Desktop</x-nb.badge>
                            @endif
                            @if ($mCfg?->is_active)
                                <x-nb.badge variant="info">Mobile</x-nb.badge>
                            @endif
                        </div>
                    </td>
                    <td>
                        <div class="fw-bold">{{ $dFmt['rank_display'] }}</div>
                        <div class="small text-muted">{{ $dSnap?->checked_at ? $dSnap->checked_at->timezone($tz)->format('d M Y') : 'Observasi manual' }}</div>
                    </td>
                    <td>
                        <div class="fw-bold">{{ $mFmt['rank_display'] }}</div>
                        <div class="small text-muted">{{ $mSnap?->checked_at ? $mSnap->checked_at->timezone($tz)->format('d M Y') : 'Observasi manual' }}</div>
                    </td>
                    <td>
                        <x-nb.badge :variant="$item->is_active ? 'pass' : 'neutral'">
                            {{ $item->is_active ? 'Aktif' : 'Nonaktif' }}
                        </x-nb.badge>
                    </td>
                    <td class="text-end">
                        <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                            <a href="{{ $googleUrl }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm">
                                <i class="bi bi-google" aria-hidden="true"></i>
                                Google
                            </a>
                            @can('sync', App\Models\ManagedKeyword::class)
                                <x-nb.button :href="route('keywords.index', ['tab' => 'checks', 'keyword_id' => $item->id])" size="sm" variant="primary" icon="bi-pencil-square">
                                    Catat
                                </x-nb.button>
                            @endcan
                            @can('update', $item)
                                <x-nb.button :href="route('manage-keywords.edit', $item)" size="sm" icon="bi-pencil">Edit</x-nb.button>
                                <form method="POST" action="{{ route('manage-keywords.toggle-active', $item) }}">
                                    @csrf
                                    @method('PATCH')
                                    <x-nb.button type="submit" size="sm" :icon="$item->is_active ? 'bi-pause-circle' : 'bi-play-circle'">
                                        {{ $item->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </x-nb.button>
                                </form>
                            @endcan
                            @can('delete', $item)
                                <form method="POST" action="{{ route('manage-keywords.destroy', $item) }}" onsubmit="return confirm('Hapus keyword ini dari daftar aktif? Histori observasi manual tetap tersimpan di arsip.');">
                                    @csrf
                                    @method('DELETE')
                                    <x-nb.button type="submit" size="sm" variant="danger" icon="bi-trash">Hapus</x-nb.button>
                                </form>
                            @endcan
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="p-4">
                        <x-nb.state variant="empty" icon="bi-tags" title="Belum ada keyword terdaftar" description="Tambahkan keyword manual pertama Anda untuk mulai memantau posisi di Google secara gratis." />
                    </td>
                </tr>
            @endforelse

            @if ($workspace['manage_keywords']->hasPages())
                <x-slot:pagination>{{ $workspace['manage_keywords']->links() }}</x-slot:pagination>
            @endif
        </x-nb.table>

    {{-- ====================================================================
         TAB 3: MANUAL SERP CHECKS (Periksa di Google + Form Observasi Manual)
         ==================================================================== --}}
    @elseif ($activeTab === 'checks')
        <x-nb.card title="Panduan Pemeriksaan SERP Manual (Gratis &amp; Akurat)" :accent="true" class="mb-4">
            <div class="row g-3 small">
                <div class="col-12 col-lg-7">
                    <div class="fw-bold mb-1">Aturan Penghitungan Posisi Organik (1 sampai 30):</div>
                    <ul class="mb-0 ps-3">
                        <li>Buka tombol <strong>Periksa di Google</strong> pada perangkat yang sesuai (<strong>Desktop</strong> di komputer, <strong>Mobile</strong> di ponsel / tampilan mobile; disarankan mode penyamaran / incognito).</li>
                        <li>Hitung <strong>hanya hasil organik standar</strong> urutan ke-1 sampai ke-30.</li>
                        <li><strong>JANGAN menghitung</strong> iklan (Sponsored/Ads), People Also Ask, Knowledge Panel, peta lokal, atau Related Searches sebagai posisi artikel.</li>
                        <li>Jika website tidak muncul dalam 30 hasil organik pertama, pilih status <strong>Tidak ditemukan dalam 30 hasil</strong> (jangan dicatat sebagai #31).</li>
                    </ul>
                </div>
                <div class="col-12 col-lg-5">
                    <div class="border border-2 border-dark p-3 bg-light h-100">
                        <div class="fw-bold mb-1">Batasan Data Observasi Manual</div>
                        <p class="mb-0 text-muted">
                            Hasil yang dicatat merepresentasikan kondisi pencarian Google yang dilihat pengguna saat pemeriksaan.
                            Pengaturan negara <strong>Indonesia (Umum)</strong> tidak menjamin setiap wilayah/kota di Indonesia selalu menampilkan urutan yang identik.
                        </p>
                    </div>
                </div>
            </div>
        </x-nb.card>

        @if ($workspace['active_keywords_list']->isEmpty())
            <x-nb.state
                variant="empty"
                icon="bi-clipboard-check"
                title="Belum ada keyword aktif untuk diperiksa"
                description="Tambahkan minimal satu keyword aktif melalui tombol '+ Tambah Keyword' terlebih dahulu."
            />
        @else
            {{-- Quick Launch Google Search Links --}}
            <x-nb.card title="1. Buka Pencarian Google Langsung" class="mb-4">
                <div class="d-flex flex-wrap gap-2">
                    @foreach ($workspace['active_keywords_list']->take(12) as $kwBtn)
                        @php
                            $gUrl = \App\Services\Serp\GoogleSearchUrlBuilder::build($kwBtn->keyword, $kwBtn->country_code, $kwBtn->language_code);
                        @endphp
                        <a href="{{ $gUrl }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm">
                            <i class="bi bi-google" aria-hidden="true"></i>
                            Periksa di Google: {{ $kwBtn->keyword }}
                            <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i>
                        </a>
                    @endforeach
                </div>
            </x-nb.card>

            {{-- Record Manual Observation Form --}}
            <x-nb.card title="2. Catat Hasil Observasi Manual" class="mb-4">
                @can('sync', App\Models\ManagedKeyword::class)
                    @php
                        $selectedKwModel = $workspace['active_keywords_list']->firstWhere('id', $filters['keyword_id'])
                            ?? $workspace['active_keywords_list']->first();
                    @endphp
                    @include('keywords._manual_check_form', [
                        'activeKeywords' => $workspace['active_keywords_list'],
                        'selectedKeywordId' => $selectedKwModel?->id,
                        'defaultTargetUrl' => $selectedKwModel?->target_url,
                        'defaultDevice' => in_array($filters['device'], ['desktop', 'mobile'], true) ? $filters['device'] : 'desktop',
                        'redirectTo' => 'history',
                    ])
                @else
                    <x-nb.state variant="unauthorized" title="Akses Pencatatan Terbatas" description="Hanya Administrator dan SEO Staff yang dapat mencatat hasil observasi SERP manual." />
                @endcan
            </x-nb.card>
        @endif

    {{-- ====================================================================
         TAB 4: HISTORY (Separate Desktop & Mobile Manual History + GSC Sync Log)
         ==================================================================== --}}
    @elseif ($activeTab === 'history')
        @php
            $histDevice = $workspace['history_device'];
        @endphp

        <x-nb.card class="mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-3 border-bottom">
                <div class="d-flex flex-wrap gap-2">
                    <a
                        href="{{ route('keywords.index', array_merge(request()->except('history_page'), ['tab' => 'history', 'device' => 'desktop'])) }}"
                        class="btn-nb btn-nb-sm {{ $histDevice === 'desktop' ? 'btn-nb-primary' : '' }}"
                    >
                        <i class="bi bi-laptop me-1" aria-hidden="true"></i>
                        Histori Desktop
                    </a>
                    <a
                        href="{{ route('keywords.index', array_merge(request()->except('history_page'), ['tab' => 'history', 'device' => 'mobile'])) }}"
                        class="btn-nb btn-nb-sm {{ $histDevice === 'mobile' ? 'btn-nb-primary' : '' }}"
                    >
                        <i class="bi bi-phone me-1" aria-hidden="true"></i>
                        Histori Mobile
                    </a>
                </div>
                <x-nb.badge variant="info" icon="bi-clipboard-check">Hasil Observasi Manual — Terpisah per Perangkat</x-nb.badge>
            </div>

            <form method="GET" action="{{ route('keywords.index') }}" class="row g-3 align-items-end">
                <input type="hidden" name="tab" value="history">
                <input type="hidden" name="device" value="{{ $histDevice }}">
                <div class="col-12 col-md-5">
                    <x-nb.input name="q" label="Cari Keyword" :value="$filters['q']" placeholder="Filter nama keyword..." />
                </div>
                <div class="col-12 col-md-4">
                    <label for="history_kw_id" class="form-label fw-bold small">Filter Keyword Spesifik</label>
                    <select id="history_kw_id" name="keyword_id" class="form-select nb-input">
                        <option value="">Semua Keyword</option>
                        @foreach ($workspace['active_keywords_list'] as $kwOpt)
                            <option value="{{ $kwOpt->id }}" @selected($filters['keyword_id'] === $kwOpt->id)>
                                {{ $kwOpt->keyword }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-funnel-fill" class="flex-grow-1">Terapkan</x-nb.button>
                    <x-nb.button :href="route('keywords.index', ['tab' => 'history', 'device' => $histDevice])" size="sm" icon="bi-arrow-counterclockwise">Reset</x-nb.button>
                </div>
            </form>
        </x-nb.card>

        <x-nb.table :caption="'Histori Observasi Manual — '.ucfirst($histDevice)" class="mb-4">
            <x-slot:toolbar>
                <span class="fw-bold">
                    <i class="bi {{ $histDevice === 'mobile' ? 'bi-phone' : 'bi-laptop' }} me-1" aria-hidden="true"></i>
                    Hasil Observasi Manual — {{ ucfirst($histDevice) }} ({{ number_format($workspace['history_rows']->total()) }} snapshot)
                </span>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th>Waktu Periksa</th>
                    <th>Keyword</th>
                    <th>Posisi</th>
                    <th>Perubahan</th>
                    <th>URL Ditemukan</th>
                    <th>Status &amp; Catatan</th>
                    <th>Pencatat</th>
                </tr>
            </x-slot:head>

            @forelse ($workspace['history_rows'] as $entry)
                @php
                    $snap = $entry['snapshot'];
                    $r = $entry['ranking'];
                    $ch = $entry['change'];
                @endphp
                <tr>
                    <td class="small">{{ $snap->checked_at?->timezone($tz)->format('d M Y H:i') }}</td>
                    <td>
                        @if ($snap->managedKeyword)
                            <a href="{{ route('manage-keywords.show', ['managedKeyword' => $snap->managedKeyword, 'tab' => $histDevice]) }}" class="fw-bold text-dark text-decoration-underline">
                                {{ $snap->managedKeyword->keyword }}
                            </a>
                        @else
                            <span class="text-muted">Keyword #{{ $snap->managed_keyword_id }}</span>
                        @endif
                    </td>
                    <td class="fw-bold">{{ $r['rank_display'] }}</td>
                    <td><x-nb.badge :variant="$ch['badge_variant']">{{ $ch['label'] }}</x-nb.badge></td>
                    <td class="nb-url-cell small">
                        @if ($snap->resultUrls->isNotEmpty())
                            @foreach ($snap->resultUrls as $u)
                                <div>
                                    <strong>#{{ $u->position }}</strong> —
                                    <a href="{{ $u->url }}" target="_blank" rel="noopener noreferrer" class="text-dark text-decoration-underline">{{ \Illuminate\Support\Str::limit($u->url, 50) }}</a>
                                </div>
                            @endforeach
                        @elseif ($snap->best_url)
                            <a href="{{ $snap->best_url }}" target="_blank" rel="noopener noreferrer" class="text-dark text-decoration-underline">{{ \Illuminate\Support\Str::limit($snap->best_url, 50) }}</a>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td class="small">
                        <x-nb.badge :variant="$snap->status->badgeVariant()">{{ $snap->status->shortLabel() }}</x-nb.badge>
                        @if ($snap->notes)
                            <div class="text-muted mt-1">{{ $snap->notes }}</div>
                        @endif
                    </td>
                    <td class="small text-muted">{{ $snap->recorder?->name ?? 'Sistem' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="p-4">
                        <x-nb.state
                            variant="empty"
                            icon="bi-clock-history"
                            :title="'Belum ada histori observasi manual untuk '.ucfirst($histDevice)"
                            description="Catat pemeriksaan manual pertama Anda melalui tab Manual SERP Checks."
                        />
                    </td>
                </tr>
            @endforelse

            @if ($workspace['history_rows']->hasPages())
                <x-slot:pagination>{{ $workspace['history_rows']->links() }}</x-slot:pagination>
            @endif
        </x-nb.table>

        {{-- Separate GSC Weekly Sync History --}}
        @if ($recentSyncs->isNotEmpty())
            <x-nb.table caption="Histori sinkronisasi otomatis & manual GSC">
                <x-slot:toolbar>
                    <span class="fw-bold">
                        <i class="bi bi-google me-1" aria-hidden="true"></i>
                        Histori Sinkronisasi Google Search Console (Terpisah)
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
                        <th>Waktu</th>
                    </tr>
                </x-slot:head>
                @foreach ($recentSyncs as $run)
                    <tr>
                        <td class="fw-bold">#{{ $run->id }}</td>
                        <td class="small">{{ $run->sync_type === 'automatic' ? 'Otomatis Mingguan' : 'Manual' }}</td>
                        <td><x-nb.badge :variant="$run->statusBadgeVariant()">{{ $run->statusLabelIndonesian() }}</x-nb.badge></td>
                        <td class="small">{{ $run->start_date?->toDateString() }} s.d. {{ $run->end_date?->toDateString() }}</td>
                        <td class="text-end">{{ number_format($run->keywords_processed) }}</td>
                        <td class="text-end">{{ number_format($run->pages_processed) }}</td>
                        <td class="small text-muted">{{ $run->finished_at?->timezone($tz)->format('d M Y H:i') ?? '—' }}</td>
                    </tr>
                @endforeach
            </x-nb.table>
        @endif
    @endif
@endsection
