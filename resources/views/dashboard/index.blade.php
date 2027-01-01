@extends('layouts.app')

@section('title', 'Dashboard')
@section('breadcrumb', 'SEO TRACKER / Dashboard')
@section('page_title', 'Dashboard')

@php
    use App\Enums\PeriodPreset;

    $gscStatus = $dashboard['gsc_status'];
    $gscState = $dashboard['gsc_state'];
    $kpis = $dashboard['kpis'];
    $chart = $dashboard['chart'];
    $siteHealth = $dashboard['site_health'];
    $filters = $dashboard['filters'];
    $tz = (string) config('app.timezone', 'Asia/Jakarta');

    $lastSyncedLabel = filled($dashboard['last_synced_at'])
        ? \Carbon\CarbonImmutable::parse($dashboard['last_synced_at'])->setTimezone($tz)->format('d M Y, H:i')
        : null;

    $statusDotClass = match (true) {
        ($gscStatus['connected'] ?? false) => 'is-connected',
        ($gscStatus['needs_reconnect'] ?? false) => 'is-error',
        $gscState === 'syncing' => 'is-warning',
        default => '',
    };

    $auditedPages = (int) ($siteHealth['audited_pages'] ?? 0);
    $totalPages = (int) ($siteHealth['total_pages'] ?? 0);
    $coveragePct = $totalPages > 0 ? round(($auditedPages / $totalPages) * 100, 1) : 0.0;

    $baseQuery = array_filter([
        'period' => $periodRange->preset->value,
        'start_date' => $periodRange->preset === PeriodPreset::Custom ? $periodRange->startDate : null,
        'end_date' => $periodRange->preset === PeriodPreset::Custom ? $periodRange->endDate : null,
        'compare' => $dashboard['compare_enabled'] ? null : '0',
        'opp' => $dashboard['opportunity_type'] !== 'all' ? $dashboard['opportunity_type'] : null,
        'page_q' => $filters['page_q'] !== '' ? $filters['page_q'] : null,
        'page_sort' => $filters['page_sort'] !== 'clicks' ? $filters['page_sort'] : null,
        'page_dir' => $filters['page_dir'] !== 'desc' ? $filters['page_dir'] : null,
        'query_q' => $filters['query_q'] !== '' ? $filters['query_q'] : null,
        'query_sort' => $filters['query_sort'] !== 'clicks' ? $filters['query_sort'] : null,
        'query_dir' => $filters['query_dir'] !== 'desc' ? $filters['query_dir'] : null,
    ], static fn (mixed $v): bool => $v !== null && $v !== '');

    $sortHref = static function (string $prefix, string $col) use ($baseQuery, $filters): string {
        $sortKey = $prefix.'_sort';
        $dirKey = $prefix.'_dir';
        $pageKey = $prefix === 'page' ? 'pages_page' : 'queries_page';
        $nextDir = ($filters[$sortKey] === $col && $filters[$dirKey] === 'desc') ? 'asc' : 'desc';

        return route('dashboard', array_merge($baseQuery, [
            $sortKey => $col,
            $dirKey => $nextDir,
            $pageKey => 1,
        ]));
    };

    $sortIcon = static function (string $prefix, string $col) use ($filters): string {
        if ($filters[$prefix.'_sort'] !== $col) {
            return 'bi-arrow-down-up opacity-50';
        }

        return $filters[$prefix.'_dir'] === 'asc' ? 'bi-arrow-up' : 'bi-arrow-down';
    };

    $isCustomPeriod = $periodRange->preset === PeriodPreset::Custom;
@endphp

@section('content')
    {{-- 1. Compact Dashboard Header: Website Selector, Single GSC Status, Sync CTA, Date Range --}}
    <header class="seo-ov-header">
        <div class="seo-ov-header-top">
            <div class="min-w-0">
                <h1 class="seo-ov-title">Dashboard</h1>
                <div class="seo-ov-subtitle">
                    @if ($accessibleWebsites->count() > 1)
                        <form method="POST" action="{{ route('websites.switch') }}" class="d-inline-flex align-items-center">
                            @csrf
                            <label for="dashboardWebsiteSelect" class="visually-hidden">Pilih Website</label>
                            <select
                                id="dashboardWebsiteSelect"
                                name="website_id"
                                class="form-select form-select-sm nb-input py-1 pe-4"
                                style="height: 30px; font-size: 0.78rem;"
                                data-auto-submit
                            >
                                @foreach ($accessibleWebsites as $siteOption)
                                    <option value="{{ $siteOption->id }}" @selected($activeWebsite?->id === $siteOption->id)>
                                        {{ $siteOption->domain ?: $siteOption->name }}
                                    </option>
                                @endforeach
                            </select>
                        </form>
                    @elseif ($activeWebsite)
                        <span class="fw-semibold text-dark">{{ $activeWebsite->domain ?: $activeWebsite->name }}</span>
                    @else
                        <span>Belum ada website aktif</span>
                    @endif

                    <span class="text-muted" aria-hidden="true">·</span>

                    <span class="seo-ov-status-dot {{ $statusDotClass }}">
                        {{ $gscStatus['topbar_label'] ?? 'GSC: Belum Terhubung' }}
                    </span>

                    @if ($lastSyncedLabel)
                        <span class="text-muted" aria-hidden="true">·</span>
                        <span>Sync terakhir: {{ $lastSyncedLabel }}</span>
                    @endif
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                @if ($canSyncGsc && $activeWebsite)
                    <form method="POST" action="{{ route('websites.google.sync', $activeWebsite) }}" class="d-inline" data-submit-lock>
                        @csrf
                        <input type="hidden" name="return_to" value="dashboard">
                        <button type="submit" class="btn-nb btn-nb-sm btn-nb-primary" data-loading-text="Menyinkronkan...">
                            <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                            <span>Sinkronkan GSC</span>
                        </button>
                    </form>
                @elseif (! ($gscStatus['connected'] ?? false) && $canManageWebsite && $activeWebsite)
                    <x-nb.button :href="route('websites.show', ['website' => $activeWebsite, 'step' => 3])" size="sm" variant="primary" icon="bi-google">
                        Hubungkan GSC
                    </x-nb.button>
                @elseif ($activeWebsite === null && $canManageWebsite)
                    <x-nb.button :href="route('websites.create')" size="sm" variant="primary" icon="bi-plus-lg">
                        Tambah Website
                    </x-nb.button>
                @endif
            </div>
        </div>

        {{-- Unified Date Range & Comparison Controls --}}
        <div
            class="seo-ov-controls-bar"
            data-period-filter
            data-max-date="{{ $periodRange->maxDate }}"
            @if ($periodRange->minDate) data-min-date="{{ $periodRange->minDate }}" @endif
        >
            <div class="seo-ov-segmented" role="group" aria-label="Rentang tanggal dashboard">
                @foreach (PeriodPreset::ordered() as $presetOption)
                    @if ($presetOption === PeriodPreset::Custom)
                        <button
                            type="button"
                            class="seo-ov-seg-btn {{ $isCustomPeriod ? 'is-active' : '' }}"
                            data-period-custom-toggle
                            aria-expanded="{{ $isCustomPeriod ? 'true' : 'false' }}"
                            aria-controls="dashboardCustomDatePanel"
                        >
                            <i class="bi bi-calendar3" aria-hidden="true"></i>
                            <span>Kustom</span>
                        </button>
                    @else
                        <a
                            href="{{ route('dashboard', array_merge($baseQuery, ['period' => $presetOption->value, 'start_date' => null, 'end_date' => null, 'pages_page' => 1, 'queries_page' => 1])) }}"
                            class="seo-ov-seg-btn {{ $periodRange->preset === $presetOption ? 'is-active' : '' }}"
                            data-period-link
                            @if ($periodRange->preset === $presetOption) aria-current="true" @endif
                        >
                            {{ $presetOption->label() }}
                        </a>
                    @endif
                @endforeach
            </div>

            <div class="d-flex flex-wrap align-items-center gap-3 small text-muted">
                <span>
                    <i class="bi bi-calendar-event me-1" aria-hidden="true"></i>
                    <strong class="text-dark">{{ $periodRange->isValid ? $periodRange->displayRange() : 'Rentang tidak valid' }}</strong>
                    @if ($dashboard['compare_enabled'] && $periodRange->isValid)
                        <span class="ms-1">vs {{ $periodRange->previousStartDate }} – {{ $periodRange->previousEndDate }}</span>
                    @endif
                </span>

                <a
                    href="{{ route('dashboard', array_merge($baseQuery, ['compare' => $dashboard['compare_enabled'] ? '0' : '1'])) }}"
                    class="text-decoration-none fw-semibold {{ $dashboard['compare_enabled'] ? 'text-primary' : 'text-muted' }}"
                >
                    <i class="bi {{ $dashboard['compare_enabled'] ? 'bi-toggle-on' : 'bi-toggle-off' }} me-1" aria-hidden="true"></i>
                    Bandingkan periode
                </a>
            </div>

            <div
                id="dashboardCustomDatePanel"
                class="w-100 mt-1 p-3 bg-white border rounded-3 {{ $isCustomPeriod ? '' : 'd-none' }}"
                data-period-custom-panel
            >
                <form method="GET" action="{{ route('dashboard') }}" class="row g-2 align-items-end" data-period-custom-form>
                    <input type="hidden" name="period" value="custom">
                    @if (! $dashboard['compare_enabled'])
                        <input type="hidden" name="compare" value="0">
                    @endif
                    <div class="col-12 col-sm-5 col-md-3">
                        <label for="dash_start_date" class="nb-label mb-1">Tanggal Mulai</label>
                        <input
                            id="dash_start_date"
                            type="date"
                            name="start_date"
                            value="{{ $periodRange->startDate }}"
                            max="{{ $periodRange->maxDate }}"
                            @if ($periodRange->minDate) min="{{ $periodRange->minDate }}" @endif
                            class="form-control form-control-sm nb-input"
                            required
                            data-period-start
                        >
                    </div>
                    <div class="col-12 col-sm-5 col-md-3">
                        <label for="dash_end_date" class="nb-label mb-1">Tanggal Akhir</label>
                        <input
                            id="dash_end_date"
                            type="date"
                            name="end_date"
                            value="{{ $periodRange->endDate }}"
                            max="{{ $periodRange->maxDate }}"
                            @if ($periodRange->minDate) min="{{ $periodRange->minDate }}" @endif
                            class="form-control form-control-sm nb-input"
                            required
                            data-period-end
                        >
                    </div>
                    <div class="col-12 col-sm-2 col-md-2">
                        <button type="submit" class="btn-nb btn-nb-sm btn-nb-primary w-100">Terapkan</button>
                    </div>
                    <div class="col-12 d-none" data-period-client-error>
                        <div class="text-danger small" role="alert" data-period-client-error-text></div>
                    </div>
                </form>
            </div>

            @if (! $periodRange->isValid && $periodRange->error)
                <div class="w-100">
                    <x-nb.alert variant="warning" title="Rentang Tanggal Tidak Valid" class="mb-0">
                        {{ $periodRange->error }}
                    </x-nb.alert>
                </div>
            @endif
        </div>
    </header>

    @if ($gscStatus['needs_reconnect'] ?? false)
        <x-nb.alert variant="fail" title="Koneksi Google Perlu Autentikasi Ulang" class="mb-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <span>{{ $gscStatus['last_error'] ?: 'Sesi Google Search Console telah berakhir. Hubungkan ulang agar sinkronisasi berjalan kembali.' }}</span>
                @if ($canManageWebsite && $activeWebsite)
                    <x-nb.button :href="route('websites.show', ['website' => $activeWebsite, 'step' => 3])" size="sm" variant="primary" icon="bi-google">
                        Hubungkan Ulang
                    </x-nb.button>
                @endif
            </div>
        </x-nb.alert>
    @endif

    {{-- 2. Unified 4-KPI Organic Search Strip (Clicks, Impressions, CTR, Average Position) --}}
    <section class="seo-ov-kpi-strip" aria-label="Ringkasan Performa Pencarian Organik">
        @foreach (['clicks', 'impressions', 'ctr', 'position'] as $kpiKey)
            @php $metric = $kpis[$kpiKey]; @endphp
            <div class="seo-ov-kpi-cell">
                <div class="seo-ov-kpi-label">
                    <span>{{ $metric['label'] }}</span>
                    <button
                        type="button"
                        class="seo-ov-info-trigger"
                        data-bs-toggle="tooltip"
                        data-bs-placement="top"
                        title="{{ $metric['tooltip'] }}"
                        aria-label="Penjelasan {{ $metric['label'] }}"
                    >
                        <i class="bi bi-info-circle" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="seo-ov-kpi-value {{ $metric['value'] === null ? 'is-empty' : '' }}">
                    {{ $metric['formatted'] }}
                </div>

                @if ($metric['delta_label'] !== null)
                    <div class="seo-ov-kpi-delta is-{{ $metric['trend'] }}">
                        @if ($metric['trend'] === 'up')
                            <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
                        @elseif ($metric['trend'] === 'down')
                            <i class="bi bi-arrow-down-right" aria-hidden="true"></i>
                        @endif
                        <span>{{ $metric['delta_label'] }}</span>
                    </div>
                @elseif ($metric['value'] !== null)
                    <div class="seo-ov-kpi-delta">
                        <span>{{ $dashboard['compare_enabled'] ? 'Pembanding belum tersedia' : 'Periode aktif' }}</span>
                    </div>
                @else
                    <div class="seo-ov-kpi-delta">
                        <span>{{ $gscState === 'disconnected' ? 'GSC belum terhubung' : 'Belum ada data periode ini' }}</span>
                    </div>
                @endif
            </div>
        @endforeach
    </section>

    {{-- 3. Interactive Organic Search Performance Chart --}}
    <section class="seo-ov-panel" data-seo-overview-chart-wrap aria-label="Grafik Performa Pencarian Organik">
        <div class="seo-ov-panel-head">
            <div>
                <h2 class="seo-ov-panel-title">Organic Search Performance</h2>
                <p class="seo-ov-panel-sub">
                    Google Search Console (Web) · {{ $periodRange->displayRange() }}
                    @if ($kpis['active_pages']['value'] !== null)
                        · {{ $kpis['active_pages']['formatted'] }} halaman menerima impresi
                    @endif
                    @if (! empty($chart['coverage_note']))
                        <span class="d-block mt-1 text-muted">{{ $chart['coverage_note'] }}</span>
                    @endif
                </p>
            </div>

            @if ($chart['has_data'])
                <div class="seo-ov-segmented" role="group" aria-label="Pilih metrik grafik">
                    <button type="button" class="seo-ov-seg-btn is-active" data-chart-mode="combined" aria-pressed="true">Clicks &amp; Impressions</button>
                    <button type="button" class="seo-ov-seg-btn" data-chart-mode="clicks" aria-pressed="false">Clicks</button>
                    <button type="button" class="seo-ov-seg-btn" data-chart-mode="impressions" aria-pressed="false">Impressions</button>
                    <button type="button" class="seo-ov-seg-btn" data-chart-mode="ctr" aria-pressed="false">CTR</button>
                    <button type="button" class="seo-ov-seg-btn" data-chart-mode="position" aria-pressed="false">Avg. Position</button>
                </div>
            @endif
        </div>

        <div class="seo-ov-panel-body">
            @if ($chart['has_data'])
                <div class="small text-muted mb-2 d-none" data-position-hint>
                    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                    Sumbu Y terbalik: nilai lebih kecil menunjukkan rata-rata posisi lebih tinggi di Google Search Console (bukan exact SERP rank).
                </div>
                <div class="seo-ov-chart-box">
                    <canvas
                        data-seo-overview-chart='@json($chart)'
                        aria-label="Grafik tren performa Google Search Console"
                    ></canvas>
                </div>
            @elseif ($gscState === 'sync_failed')
                <x-nb.state
                    variant="error"
                    icon="bi-exclamation-triangle"
                    title="Sinkronisasi Google Search Console Gagal"
                    :description="$dashboard['gsc_state_message']"
                />
            @elseif ($gscState === 'syncing')
                <x-nb.state
                    variant="info"
                    icon="bi-arrow-repeat"
                    title="Sinkronisasi Data Sedang Berjalan"
                    :description="$dashboard['gsc_state_message']"
                />
            @else
                <x-nb.state
                    variant="empty"
                    icon="bi-graph-up"
                    :title="$gscState === 'disconnected' ? 'Google Search Console Belum Terhubung' : 'Belum Ada Data Tren Harian pada Periode Ini'"
                    :description="$dashboard['gsc_state_message'] ?: 'Jalankan sinkronisasi Google Search Console untuk mengisi grafik tren harian.'"
                >
                    @if ($gscState === 'disconnected' && $canManageWebsite && $activeWebsite)
                        <x-nb.button :href="route('websites.show', ['website' => $activeWebsite, 'step' => 3])" size="sm" variant="primary" icon="bi-google">
                            Hubungkan Google Search Console
                        </x-nb.button>
                    @elseif ($canSyncGsc && $activeWebsite)
                        <form method="POST" action="{{ route('websites.google.sync', $activeWebsite) }}" class="d-inline" data-submit-lock>
                            @csrf
                            <input type="hidden" name="return_to" value="dashboard">
                            <button type="submit" class="btn-nb btn-nb-sm btn-nb-primary" data-loading-text="Menyinkronkan...">
                                <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                                <span>Sinkronkan Sekarang</span>
                            </button>
                        </form>
                    @endif
                </x-nb.state>
            @endif
        </div>
    </section>

    {{-- 4. SEO Opportunities --}}
    <section class="seo-ov-panel" aria-label="Peluang Optimasi SEO">
        <div class="seo-ov-panel-head">
            <div>
                <h2 class="seo-ov-panel-title">SEO Opportunities</h2>
                <p class="seo-ov-panel-sub">Rekomendasi prioritas berbasis bukti data GSC dan audit teknis aktual.</p>
            </div>

            <div class="seo-ov-segmented" role="group" aria-label="Filter kategori peluang">
                @php
                    $oppTabs = [
                        'all' => 'Semua',
                        'low_ctr' => 'CTR Rendah',
                        'near_page_one' => 'Near Page One',
                        'declining' => 'Penurunan',
                        'technical' => 'Isu Teknis',
                    ];
                @endphp
                @foreach ($oppTabs as $oppKey => $oppLabel)
                    <a
                        href="{{ route('dashboard', array_merge($baseQuery, ['opp' => $oppKey === 'all' ? null : $oppKey])) }}"
                        class="seo-ov-seg-btn {{ $dashboard['opportunity_type'] === $oppKey ? 'is-active' : '' }}"
                    >
                        <span>{{ $oppLabel }}</span>
                        <span class="text-muted">({{ $dashboard['opportunity_counts'][$oppKey] ?? 0 }})</span>
                    </a>
                @endforeach
            </div>
        </div>

        @if (count($dashboard['opportunities']) > 0)
            <div class="seo-ov-opp-list">
                @foreach ($dashboard['opportunities'] as $opp)
                    <div class="seo-ov-opp-row">
                        <div class="min-w-0 flex-grow-1">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <span class="seo-ov-opp-tag is-{{ $opp['type'] }}">{{ $opp['type_label'] }}</span>
                                <span class="seo-ov-priority-dot is-{{ $opp['priority'] }}">{{ strtoupper($opp['priority']) }}</span>
                                <span class="small text-muted">· {{ $opp['evidence'] }}</span>
                            </div>
                            <div class="fw-semibold text-dark text-break mb-1">{{ $opp['target'] }}</div>
                            <div class="small text-muted">{{ $opp['action'] }}</div>
                        </div>
                        <div class="flex-shrink-0 align-self-md-center">
                            <a href="{{ $opp['link'] }}" class="btn-nb btn-nb-sm btn-nb-outline">
                                <span>{{ $opp['link_label'] }}</span>
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="seo-ov-panel-body">
                <x-nb.state
                    variant="empty"
                    icon="bi-lightbulb"
                    title="Belum ada peluang optimasi pada kategori ini"
                    description="Peluang otomatis muncul setelah data Google Search Console tersinkronisasi atau ditemukan isu teknis prioritas pada audit HTML."
                />
            </div>
        @endif
    </section>

    {{-- 5. Top Performing Pages --}}
    <section class="seo-ov-panel" id="top-pages" aria-label="Halaman dengan Performa Organik Terbaik">
        <div class="seo-ov-panel-head">
            <div>
                <h2 class="seo-ov-panel-title">Top Performing Pages</h2>
                <p class="seo-ov-panel-sub">
                    {{ number_format($dashboard['top_pages_total']) }} halaman pada periode {{ $periodRange->displayRange() }}.
                </p>
            </div>

            <form method="GET" action="{{ route('dashboard') }}#top-pages" class="d-flex align-items-center gap-2">
                @foreach (array_diff_key($baseQuery, ['page_q' => true]) as $k => $v)
                    <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                @endforeach
                <label for="dashPageSearch" class="visually-hidden">Cari URL halaman</label>
                <input
                    id="dashPageSearch"
                    type="search"
                    name="page_q"
                    value="{{ $filters['page_q'] }}"
                    class="form-control nb-input seo-ov-search-input"
                    placeholder="Cari URL atau judul..."
                >
                <button type="submit" class="btn-nb btn-nb-sm btn-nb-outline">Cari</button>
            </form>
        </div>

        @if ($dashboard['top_pages']->isEmpty())
            <div class="seo-ov-panel-body">
                <x-nb.state
                    variant="empty"
                    icon="bi-file-earmark-bar-graph"
                    title="Belum ada data performa halaman"
                    description="{{ $filters['page_q'] !== '' ? 'Tidak ada halaman yang cocok dengan pencarian Anda.' : 'Sinkronkan Google Search Console untuk menampilkan performa organik per halaman.' }}"
                />
            </div>
        @else
            <div class="d-md-none">
                @foreach ($dashboard['top_pages'] as $pageRow)
                    <div class="seo-ov-mobile-row">
                        @if ($pageRow['article_id'])
                            <a href="{{ route('articles.show', $pageRow['article_id']) }}" class="fw-semibold text-dark text-decoration-none text-break d-block">
                                {{ $pageRow['article_title'] ?: $pageRow['page'] }}
                            </a>
                            <div class="small text-muted text-break">{{ $pageRow['page'] }}</div>
                        @else
                            <a href="{{ $pageRow['page'] }}" target="_blank" rel="noopener noreferrer" class="fw-semibold text-dark text-decoration-none text-break d-block">
                                {{ $pageRow['page'] }}
                            </a>
                        @endif
                        <div class="seo-ov-mobile-stats">
                            <div class="seo-ov-mobile-stat">
                                <div class="seo-ov-mobile-stat-lbl">Clicks</div>
                                <div class="seo-ov-mobile-stat-val">{{ number_format($pageRow['clicks'], 0, ',', '.') }}</div>
                            </div>
                            <div class="seo-ov-mobile-stat">
                                <div class="seo-ov-mobile-stat-lbl">Impr</div>
                                <div class="seo-ov-mobile-stat-val">{{ number_format($pageRow['impressions'], 0, ',', '.') }}</div>
                            </div>
                            <div class="seo-ov-mobile-stat">
                                <div class="seo-ov-mobile-stat-lbl">CTR</div>
                                <div class="seo-ov-mobile-stat-val">{{ number_format($pageRow['ctr'], 2, ',', '.') }}%</div>
                            </div>
                            <div class="seo-ov-mobile-stat">
                                <div class="seo-ov-mobile-stat-lbl">Avg Pos</div>
                                <div class="seo-ov-mobile-stat-val">{{ $pageRow['position'] !== null ? number_format($pageRow['position'], 1, ',', '.') : '—' }}</div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="table-responsive d-none d-md-block">
                <table class="seo-ov-table">
                    <thead>
                        <tr>
                            <th>
                                <a href="{{ $sortHref('page', 'page') }}#top-pages" class="seo-ov-sort-link {{ $filters['page_sort'] === 'page' ? 'is-active' : '' }}">
                                    <span>Page</span>
                                    <i class="bi {{ $sortIcon('page', 'page') }}" aria-hidden="true"></i>
                                </a>
                            </th>
                            <th class="text-end">
                                <a href="{{ $sortHref('page', 'clicks') }}#top-pages" class="seo-ov-sort-link justify-content-end {{ $filters['page_sort'] === 'clicks' ? 'is-active' : '' }}">
                                    <span>Clicks</span>
                                    <i class="bi {{ $sortIcon('page', 'clicks') }}" aria-hidden="true"></i>
                                </a>
                            </th>
                            <th class="text-end">
                                <a href="{{ $sortHref('page', 'impressions') }}#top-pages" class="seo-ov-sort-link justify-content-end {{ $filters['page_sort'] === 'impressions' ? 'is-active' : '' }}">
                                    <span>Impressions</span>
                                    <i class="bi {{ $sortIcon('page', 'impressions') }}" aria-hidden="true"></i>
                                </a>
                            </th>
                            <th class="text-end">
                                <a href="{{ $sortHref('page', 'ctr') }}#top-pages" class="seo-ov-sort-link justify-content-end {{ $filters['page_sort'] === 'ctr' ? 'is-active' : '' }}">
                                    <span>CTR</span>
                                    <i class="bi {{ $sortIcon('page', 'ctr') }}" aria-hidden="true"></i>
                                </a>
                            </th>
                            <th class="text-end">
                                <a href="{{ $sortHref('page', 'position') }}#top-pages" class="seo-ov-sort-link justify-content-end {{ $filters['page_sort'] === 'position' ? 'is-active' : '' }}">
                                    <span>Avg. Position</span>
                                    <i class="bi {{ $sortIcon('page', 'position') }}" aria-hidden="true"></i>
                                </a>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($dashboard['top_pages'] as $pageRow)
                            <tr>
                                <td>
                                    @if ($pageRow['article_id'])
                                        <a href="{{ route('articles.show', $pageRow['article_id']) }}" class="fw-semibold text-dark text-decoration-none seo-ov-url-cell" title="{{ $pageRow['article_title'] ?: $pageRow['page'] }}">
                                            {{ $pageRow['article_title'] ?: $pageRow['page'] }}
                                        </a>
                                        <span class="small text-muted seo-ov-url-cell" title="{{ $pageRow['page'] }}">{{ $pageRow['page'] }}</span>
                                    @else
                                        <a href="{{ $pageRow['page'] }}" target="_blank" rel="noopener noreferrer" class="fw-semibold text-dark text-decoration-none seo-ov-url-cell" title="{{ $pageRow['page'] }}">
                                            {{ $pageRow['page'] }}
                                        </a>
                                    @endif
                                </td>
                                <td class="text-end fw-semibold tabular-nums text-nowrap">
                                    {{ number_format($pageRow['clicks'], 0, ',', '.') }}
                                    @if ($pageRow['clicks_delta_pct'] !== null)
                                        <span class="seo-ov-delta-pill {{ $pageRow['clicks_delta_pct'] >= 0 ? 'is-up' : 'is-down' }}">
                                            {{ $pageRow['clicks_delta_pct'] >= 0 ? '+' : '' }}{{ number_format($pageRow['clicks_delta_pct'], 0) }}%
                                        </span>
                                    @endif
                                </td>
                                <td class="text-end tabular-nums text-nowrap">{{ number_format($pageRow['impressions'], 0, ',', '.') }}</td>
                                <td class="text-end tabular-nums text-nowrap">{{ number_format($pageRow['ctr'], 2, ',', '.') }}%</td>
                                <td class="text-end tabular-nums text-nowrap">
                                    {{ $pageRow['position'] !== null ? number_format($pageRow['position'], 1, ',', '.') : '—' }}
                                    @if ($pageRow['position_delta'] !== null && abs($pageRow['position_delta']) >= 0.1)
                                        <span class="seo-ov-delta-pill {{ $pageRow['position_delta'] > 0 ? 'is-up' : 'is-down' }}">
                                            {{ $pageRow['position_delta'] > 0 ? '↑' : '↓' }}{{ number_format(abs($pageRow['position_delta']), 1) }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($dashboard['top_pages']->hasPages())
                <div class="px-3 py-2 border-top nb-pagination">
                    {{ $dashboard['top_pages']->fragment('top-pages')->links('pagination::bootstrap-5') }}
                </div>
            @endif
        @endif
    </section>

    {{-- 6. Top Search Queries --}}
    <section class="seo-ov-panel" id="top-queries" aria-label="Query Pencarian Teratas">
        <div class="seo-ov-panel-head">
            <div>
                <h2 class="seo-ov-panel-title">Top Search Queries</h2>
                <p class="seo-ov-panel-sub">
                    {{ number_format($dashboard['top_queries_total']) }} query pencarian aktual dari Google Search Console.
                </p>
            </div>

            <form method="GET" action="{{ route('dashboard') }}#top-queries" class="d-flex align-items-center gap-2">
                @foreach (array_diff_key($baseQuery, ['query_q' => true]) as $k => $v)
                    <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                @endforeach
                <label for="dashQuerySearch" class="visually-hidden">Cari query pencarian</label>
                <input
                    id="dashQuerySearch"
                    type="search"
                    name="query_q"
                    value="{{ $filters['query_q'] }}"
                    class="form-control nb-input seo-ov-search-input"
                    placeholder="Cari keyword / query..."
                >
                <button type="submit" class="btn-nb btn-nb-sm btn-nb-outline">Cari</button>
            </form>
        </div>

        @if ($dashboard['top_queries']->isEmpty())
            <div class="seo-ov-panel-body">
                <x-nb.state
                    variant="empty"
                    icon="bi-search"
                    title="Belum ada data query pencarian"
                    description="{{ $filters['query_q'] !== '' ? 'Tidak ada query yang cocok dengan pencarian Anda.' : 'Sinkronkan Google Search Console untuk melihat keyword aktual.' }}"
                />
            </div>
        @else
            <div class="d-md-none">
                @foreach ($dashboard['top_queries'] as $qRow)
                    <div class="seo-ov-mobile-row">
                        @if ($qRow['keyword_item_id'])
                            <a href="{{ route('keyword-inventory.show', $qRow['keyword_item_id']) }}" class="fw-semibold text-dark text-decoration-none d-block">
                                {{ $qRow['query'] }}
                            </a>
                        @else
                            <a href="{{ route('performance.index', ['preset' => 'query_page_performance', 'q' => $qRow['query']]) }}" class="fw-semibold text-dark text-decoration-none d-block">
                                {{ $qRow['query'] }}
                            </a>
                        @endif
                        <div class="seo-ov-mobile-stats">
                            <div class="seo-ov-mobile-stat">
                                <div class="seo-ov-mobile-stat-lbl">Clicks</div>
                                <div class="seo-ov-mobile-stat-val">{{ number_format($qRow['clicks'], 0, ',', '.') }}</div>
                            </div>
                            <div class="seo-ov-mobile-stat">
                                <div class="seo-ov-mobile-stat-lbl">Impr</div>
                                <div class="seo-ov-mobile-stat-val">{{ number_format($qRow['impressions'], 0, ',', '.') }}</div>
                            </div>
                            <div class="seo-ov-mobile-stat">
                                <div class="seo-ov-mobile-stat-lbl">CTR</div>
                                <div class="seo-ov-mobile-stat-val">{{ number_format($qRow['ctr'], 2, ',', '.') }}%</div>
                            </div>
                            <div class="seo-ov-mobile-stat">
                                <div class="seo-ov-mobile-stat-lbl">Avg Pos</div>
                                <div class="seo-ov-mobile-stat-val">{{ $qRow['position'] !== null ? number_format($qRow['position'], 1, ',', '.') : '—' }}</div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="table-responsive d-none d-md-block">
                <table class="seo-ov-table">
                    <thead>
                        <tr>
                            <th>
                                <a href="{{ $sortHref('query', 'query') }}#top-queries" class="seo-ov-sort-link {{ $filters['query_sort'] === 'query' ? 'is-active' : '' }}">
                                    <span>Query</span>
                                    <i class="bi {{ $sortIcon('query', 'query') }}" aria-hidden="true"></i>
                                </a>
                            </th>
                            <th class="text-end">
                                <a href="{{ $sortHref('query', 'clicks') }}#top-queries" class="seo-ov-sort-link justify-content-end {{ $filters['query_sort'] === 'clicks' ? 'is-active' : '' }}">
                                    <span>Clicks</span>
                                    <i class="bi {{ $sortIcon('query', 'clicks') }}" aria-hidden="true"></i>
                                </a>
                            </th>
                            <th class="text-end">
                                <a href="{{ $sortHref('query', 'impressions') }}#top-queries" class="seo-ov-sort-link justify-content-end {{ $filters['query_sort'] === 'impressions' ? 'is-active' : '' }}">
                                    <span>Impressions</span>
                                    <i class="bi {{ $sortIcon('query', 'impressions') }}" aria-hidden="true"></i>
                                </a>
                            </th>
                            <th class="text-end">
                                <a href="{{ $sortHref('query', 'ctr') }}#top-queries" class="seo-ov-sort-link justify-content-end {{ $filters['query_sort'] === 'ctr' ? 'is-active' : '' }}">
                                    <span>CTR</span>
                                    <i class="bi {{ $sortIcon('query', 'ctr') }}" aria-hidden="true"></i>
                                </a>
                            </th>
                            <th class="text-end">
                                <a href="{{ $sortHref('query', 'position') }}#top-queries" class="seo-ov-sort-link justify-content-end {{ $filters['query_sort'] === 'position' ? 'is-active' : '' }}">
                                    <span>Avg. Position</span>
                                    <i class="bi {{ $sortIcon('query', 'position') }}" aria-hidden="true"></i>
                                </a>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($dashboard['top_queries'] as $qRow)
                            <tr>
                                <td>
                                    @if ($qRow['keyword_item_id'])
                                        <a href="{{ route('keyword-inventory.show', $qRow['keyword_item_id']) }}" class="fw-semibold text-dark text-decoration-none">
                                            {{ $qRow['query'] }}
                                        </a>
                                    @else
                                        <a href="{{ route('performance.index', ['preset' => 'query_page_performance', 'q' => $qRow['query']]) }}" class="fw-semibold text-dark text-decoration-none">
                                            {{ $qRow['query'] }}
                                        </a>
                                    @endif

                                    @if (count($qRow['mapped_pages']) > 0)
                                        <details class="seo-ov-query-details">
                                            <summary>
                                                <i class="bi bi-diagram-2" aria-hidden="true"></i>
                                                <span>Lihat {{ count($qRow['mapped_pages']) }} halaman terkait</span>
                                            </summary>
                                            <div class="seo-ov-query-pages">
                                                @foreach ($qRow['mapped_pages'] as $mp)
                                                    <div class="d-flex align-items-center justify-content-between gap-2 small">
                                                        <a href="{{ $mp['page'] }}" target="_blank" rel="noopener noreferrer" class="text-decoration-none text-dark text-truncate" style="max-width: 340px;" title="{{ $mp['page'] }}">
                                                            {{ $mp['page'] }}
                                                        </a>
                                                        <span class="text-muted text-nowrap tabular-nums">
                                                            {{ number_format($mp['clicks']) }} clicks · {{ number_format($mp['impressions']) }} impr
                                                        </span>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </details>
                                    @endif
                                </td>
                                <td class="text-end fw-semibold tabular-nums text-nowrap">
                                    {{ number_format($qRow['clicks'], 0, ',', '.') }}
                                    @if ($qRow['clicks_delta_pct'] !== null)
                                        <span class="seo-ov-delta-pill {{ $qRow['clicks_delta_pct'] >= 0 ? 'is-up' : 'is-down' }}">
                                            {{ $qRow['clicks_delta_pct'] >= 0 ? '+' : '' }}{{ number_format($qRow['clicks_delta_pct'], 0) }}%
                                        </span>
                                    @endif
                                </td>
                                <td class="text-end tabular-nums text-nowrap">{{ number_format($qRow['impressions'], 0, ',', '.') }}</td>
                                <td class="text-end tabular-nums text-nowrap">{{ number_format($qRow['ctr'], 2, ',', '.') }}%</td>
                                <td class="text-end tabular-nums text-nowrap">
                                    {{ $qRow['position'] !== null ? number_format($qRow['position'], 1, ',', '.') : '—' }}
                                    @if ($qRow['position_delta'] !== null && abs($qRow['position_delta']) >= 0.1)
                                        <span class="seo-ov-delta-pill {{ $qRow['position_delta'] > 0 ? 'is-up' : 'is-down' }}">
                                            {{ $qRow['position_delta'] > 0 ? '↑' : '↓' }}{{ number_format(abs($qRow['position_delta']), 1) }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($dashboard['top_queries']->hasPages())
                <div class="px-3 py-2 border-top nb-pagination">
                    {{ $dashboard['top_queries']->fragment('top-queries')->links('pagination::bootstrap-5') }}
                </div>
            @endif
        @endif
    </section>

    {{-- 7. Compact Site Health Summary (Prominent Audit Coverage + Score + Issues — Zero System/DB Telemetry) --}}
    <section class="seo-ov-panel mb-0" aria-label="Ringkasan Site Health Internal">
        <div class="seo-ov-health-bar">
            <div class="seo-ov-health-score-wrap">
                <div class="seo-ov-health-ring is-{{ $siteHealth['status_variant'] }}">
                    {{ $siteHealth['overall_score'] !== null ? number_format($siteHealth['overall_score'], 0) : '—' }}
                </div>
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <h2 class="seo-ov-panel-title">Site Health</h2>
                        <span class="badge text-bg-light border text-dark fw-semibold">
                            Cakupan: {{ number_format($auditedPages) }} dari {{ number_format($totalPages) }} artikel ({{ number_format($coveragePct, 1, ',', '.') }}%)
                        </span>
                        <button
                            type="button"
                            class="seo-ov-info-trigger"
                            data-bs-toggle="tooltip"
                            data-bs-placement="top"
                            title="{{ $siteHealth['disclaimer'] }}"
                            aria-label="Penjelasan skor audit internal"
                        >
                            <i class="bi bi-info-circle" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div class="small text-muted mt-1">
                        Skor rata-rata dihitung hanya dari {{ number_format($auditedPages) }} halaman yang sudah diaudit · Terpisah dari GSC &amp; SERP
                    </div>
                </div>
            </div>

            <div class="seo-ov-health-metrics">
                <div>
                    <div class="seo-ov-health-stat-label">Critical</div>
                    <div class="seo-ov-health-stat-val {{ $siteHealth['critical_issues'] > 0 ? 'text-danger' : '' }}">
                        {{ number_format($siteHealth['critical_issues']) }}
                    </div>
                </div>
                <div>
                    <div class="seo-ov-health-stat-label">Warnings</div>
                    <div class="seo-ov-health-stat-val {{ $siteHealth['warning_issues'] > 0 ? 'text-warning' : '' }}">
                        {{ number_format($siteHealth['warning_issues']) }}
                    </div>
                </div>
                <div>
                    <div class="seo-ov-health-stat-label">Passed Checks</div>
                    <div class="seo-ov-health-stat-val text-success">{{ number_format($siteHealth['passed_checks']) }}</div>
                </div>
                <div>
                    <div class="seo-ov-health-stat-label">Audit Terakhir</div>
                    <div class="small fw-semibold text-dark">
                        {{ filled($siteHealth['last_audited_at']) ? \Carbon\CarbonImmutable::parse($siteHealth['last_audited_at'])->setTimezone($tz)->format('d M Y, H:i') : 'Belum ada' }}
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('seo-analysis.index') }}" class="btn-nb btn-nb-sm btn-nb-outline">
                    Detail Audit SEO
                </a>
                <a href="{{ route('seo-issues.index') }}" class="btn-nb btn-nb-sm btn-nb-outline">
                    SEO Issues ({{ number_format($siteHealth['open_total']) }})
                </a>
            </div>
        </div>
    </section>
@endsection
