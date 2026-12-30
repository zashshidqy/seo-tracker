@extends('layouts.app')

@section('title', 'GSC Performance')
@section('breadcrumb', 'SEO TRACKER / Search Performance / GSC Performance')
@section('page_title', 'GSC Performance')

@section('content')
    @php
        $state = $report['state'];
        $connection = $report['connection'];
        $latestRun = $report['latest_run'];
        $pendingRun = $report['pending_run'] ?? null;
        $summary = $report['summary'];
        $rows = $report['rows'];
        $chart = $report['chart'] ?? ['labels' => []];
        $dimensions = $preset->dimensions();
        $canSync = auth()->user()?->can('sync', \App\Models\GscConnection::class) ?? false;
        $isAdmin = auth()->user()?->isAdmin() ?? false;
        $hasChartData = count($chart['labels'] ?? []) > 0;
        $supportsDeviceFilter = in_array('device', $dimensions, true);
        $hasTextOrDeviceFilter = ($filters['q'] ?? '') !== '' || ($filters['device'] ?? '') !== '';
        $hasActiveFilters = ($filters['start_date'] ?? '') !== ''
            || ($filters['end_date'] ?? '') !== ''
            || $hasTextOrDeviceFilter;
    @endphp

    <x-nb.page-header
        title="Google Search Console Performance"
        description="Data performa pencarian resmi Google Search Console (Clicks, Impressions, CTR, dan Posisi Rata-rata / Average Position — bukan ranking aktual real-time). Terpisah secara ketat dari penilaian Audit SEO Internal."
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="info" icon="bi-google">Sumber: Google Search Console API</x-nb.badge>
            @if ($connection && filled($connection->property_url))
                <x-nb.badge variant="neutral" icon="bi-globe2" class="nb-badge-wrap">{{ $connection->property_url }}</x-nb.badge>
            @endif
            <x-nb.badge variant="neutral" icon="bi-clock" class="nb-badge-wrap">Tanggal GSC: PT (America/Los_Angeles)</x-nb.badge>
        </x-slot:badges>

        <x-slot:actions>
            <a href="{{ route('google.sync-runs.index') }}" class="btn-nb btn-nb-sm">
                <i class="bi bi-list-task" aria-hidden="true"></i>
                Riwayat Sync
            </a>
            @if ($canSync && $connection && filled($connection->property_url))
                <button
                    type="button"
                    class="btn-nb btn-nb-primary btn-nb-sm"
                    data-bs-toggle="modal"
                    data-bs-target="#gscManualSyncModal"
                >
                    <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                    Sync GSC Sekarang
                </button>
            @endif
        </x-slot:actions>
    </x-nb.page-header>

    {{-- Quick Dimension Preset Switcher (horizontally scrollable on smartphone, wrapped on tablet/desktop) --}}
    <div class="nb-preset-tabs-wrap mb-3">
        <div class="nb-preset-tabs" role="navigation" aria-label="Preset dimensi GSC">
            @foreach ($presets as $option)
                <a
                    href="{{ route('performance.index', array_filter([
                        'preset' => $option->value,
                        'report_type' => $reportType->value,
                        'period' => $periodRange->isExplicit ? $periodRange->preset->value : null,
                        'start_date' => $periodRange->preset === \App\Enums\PeriodPreset::Custom && $periodRange->isValid ? $periodRange->startDate : null,
                        'end_date' => $periodRange->preset === \App\Enums\PeriodPreset::Custom && $periodRange->isValid ? $periodRange->endDate : null,
                    ])) }}"
                    class="nb-preset-tab {{ $preset === $option ? 'is-active' : '' }}"
                    @if ($preset === $option) aria-current="true" @endif
                >
                    {{ $option->label() }}
                </a>
            @endforeach
        </div>
    </div>

    {{-- Plain-language Metric Glossary for Staff & Management --}}
    <div class="nb-info-strip mb-3 small">
        <div class="fw-bold mb-2">
            <i class="bi bi-info-circle-fill me-1" aria-hidden="true"></i>
            Cara Membaca Metrik Google Search Console
        </div>
        <div class="row g-2 text-muted">
            <div class="col-12 col-sm-6 col-xl-3">
                <strong class="text-dark">Clicks:</strong> Jumlah klik pengguna dari Google ke website.
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <strong class="text-dark">Impressions:</strong> Berapa kali link tampil di hasil pencarian Google.
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <strong class="text-dark">CTR:</strong> Persentase impresi yang menghasilkan klik (Clicks &divide; Impressions).
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <strong class="text-dark">Average Position:</strong> Rata-rata posisi impresi GSC — <em>bukan</em> ranking aktual pasti.
            </div>
        </div>
    </div>

    @if ($dateFilterError)
        <x-nb.alert variant="warning" title="Filter Tanggal Tidak Valid" class="mb-3">
            {{ $dateFilterError }}
        </x-nb.alert>
    @endif

    {{-- Global Standardized Period Filter (Identical across GSC Performance & Ranking Monitor) --}}
    <x-nb.card class="mb-3" title="Periode Data Google Search Console">
        <x-nb.period-filter
            id="gsc_period_filter"
            :action="route('performance.index')"
            :period-range="$periodRange"
            :preserve-params="[
                'preset' => $preset->value,
                'report_type' => $reportType->value,
                'device' => $filters['device'] ?? '',
                'q' => $filters['q'] ?? '',
            ]"
            timezone-label="PT"
            :latest-data-date="$report['latest_available_date'] ?? null"
            :delay-notice="($report['is_partial_coverage'] ?? false)
                ? 'Data Google Search Console dapat mengalami keterlambatan pembaruan. Sebagian tanggal terbaru pada rentang pilihan Anda belum tersedia di Google (data terakhir tersedia: '.($report['latest_available_date'] ?? '—').').'
                : 'Data Google Search Console dapat mengalami keterlambatan pembaruan (biasanya 1–3 hari). Rentang tanggal di atas dikirim langsung ke Google Search Console API.'"
        />
    </x-nb.card>

    {{-- Dimension, Device & Search Filter Bar --}}
    <x-nb.card class="mb-4" title="Filter Laporan & Pencarian">
        <form method="GET" action="{{ route('performance.index') }}" class="row g-3 align-items-end">
            @if ($periodRange->isExplicit && $periodRange->isValid)
                <input type="hidden" name="period" value="{{ $periodRange->preset->value }}">
                @if ($periodRange->preset === \App\Enums\PeriodPreset::Custom)
                    <input type="hidden" name="start_date" value="{{ $periodRange->startDate }}">
                    <input type="hidden" name="end_date" value="{{ $periodRange->endDate }}">
                @endif
            @endif

            <div class="col-12 col-sm-6 col-lg-3">
                <label for="preset" class="nb-label mb-1">Preset Dimensi</label>
                <select id="preset" name="preset" class="form-select nb-input">
                    @foreach ($presets as $option)
                        <option value="{{ $option->value }}" @selected($preset === $option)>
                            {{ $option->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-sm-6 col-lg-3">
                <label for="report_type" class="nb-label mb-1">Report Type</label>
                <select id="report_type" name="report_type" class="form-select nb-input">
                    @foreach ($reportTypes as $option)
                        <option value="{{ $option->value }}" @selected($reportType === $option)>
                            {{ $option->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            @if ($supportsDeviceFilter)
                <div class="col-12 col-sm-6 col-lg-3">
                    <label for="device" class="nb-label mb-1">Filter Device</label>
                    <select id="device" name="device" class="form-select nb-input">
                        <option value="">Semua Device</option>
                        @foreach ($devices as $deviceOption)
                            <option value="{{ $deviceOption }}" @selected(($filters['device'] ?? '') === $deviceOption)>
                                {{ $deviceOption }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="{{ $supportsDeviceFilter ? 'col-12 col-sm-6 col-lg-3' : 'col-12 col-lg-6' }}">
                <label for="q" class="nb-label mb-1">
                    Cari {{ implode(' / ', array_map('ucfirst', $dimensions)) }}
                </label>
                <input
                    type="search"
                    id="q"
                    name="q"
                    class="form-control nb-input"
                    placeholder="Kata kunci, URL, negara..."
                    value="{{ $filters['q'] }}"
                >
            </div>

            <div class="col-12 d-flex flex-wrap gap-2 justify-content-end">
                @if ($hasActiveFilters || $periodRange->isExplicit)
                    <a
                        href="{{ route('performance.index', ['preset' => $preset->value, 'report_type' => $reportType->value]) }}"
                        class="btn-nb btn-nb-sm"
                    >
                        <i class="bi bi-x-circle" aria-hidden="true"></i>
                        Reset Filter
                    </a>
                @endif
                <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm">
                    <i class="bi bi-funnel-fill" aria-hidden="true"></i>
                    Terapkan Filter
                </button>
            </div>
        </form>
    </x-nb.card>

    @if (! empty($weeklyComparison['available']) && ! empty($weeklyComparison['windows']))
        <x-nb.card title="Perbandingan Periode Lengkap (GSC)" :subtitle="$weeklyComparison['lag_note']" class="mb-4">
            <div class="row g-3">
                @foreach ($weeklyComparison['windows'] as $winKey => $win)
                    <div class="col-12 col-lg-6">
                        <div class="p-3 border rounded h-100 bg-white">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                <span class="fw-bold small">{{ $win['label'] }}</span>
                                <x-nb.badge :variant="$win['is_incomplete'] ? 'warning' : 'pass'">
                                    {{ $win['is_incomplete'] ? 'Data Parsial' : 'Lengkap' }}
                                </x-nb.badge>
                            </div>
                            <div class="small text-muted mb-2">
                                Terbaru: <strong class="text-dark">{{ $win['current_range'] }}</strong> vs Pembanding: <strong class="text-dark">{{ $win['previous_range'] }}</strong>
                            </div>
                            <div class="row g-2 small">
                                <div class="col-4">
                                    <div class="text-muted">Clicks</div>
                                    <div class="fw-bold tabular-nums">{{ number_format($win['current']['clicks']) }}</div>
                                    <div class="{{ $win['clicks_delta'] > 0 ? 'text-success' : ($win['clicks_delta'] < 0 ? 'text-danger' : 'text-muted') }}">
                                        {{ $win['clicks_delta'] > 0 ? '+' : '' }}{{ number_format($win['clicks_delta']) }}
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="text-muted">Impressions</div>
                                    <div class="fw-bold tabular-nums">{{ number_format($win['current']['impressions']) }}</div>
                                    <div class="{{ $win['impressions_delta'] > 0 ? 'text-success' : ($win['impressions_delta'] < 0 ? 'text-danger' : 'text-muted') }}">
                                        {{ $win['impressions_delta'] > 0 ? '+' : '' }}{{ number_format($win['impressions_delta']) }}
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="text-muted">Avg Position</div>
                                    <div class="fw-bold tabular-nums">{{ $win['current']['avg_position'] !== null ? number_format($win['current']['avg_position'], 2) : '—' }}</div>
                                    @if ($win['position_delta'] !== null)
                                        <div class="{{ $win['position_delta'] > 0 ? 'text-success' : ($win['position_delta'] < 0 ? 'text-danger' : 'text-muted') }}">
                                            {{ $win['position_delta'] > 0 ? 'Naik '.number_format($win['position_delta'], 2) : ($win['position_delta'] < 0 ? 'Turun '.number_format(abs($win['position_delta']), 2) : 'Tetap') }}
                                        </div>
                                    @endif
                                </div>
                            </div>
                            @if ($win['incomplete_warning'])
                                <div class="small text-warning-emphasis mt-2 pt-2 border-top">
                                    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ $win['incomplete_warning'] }}
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </x-nb.card>
    @endif

    {{-- Non-blocking notice when a newer sync run is queued on top of existing completed data --}}
    @if ($pendingRun !== null && in_array($state, ['available', 'partial', 'empty'], true))
        <x-nb.alert
            variant="info"
            title="Sinkronisasi Baru Dalam Antrean (Sync Run #{{ $pendingRun->id }})"
            class="mb-4"
            data-job-poll-url="{{ route('google.sync-runs.status', $pendingRun) }}"
        >
            Data di bawah menampilkan hasil Sync Run terakhir yang sudah selesai (#{{ $latestRun?->id }}).
            Pastikan queue worker berjalan (<code>php artisan queue:work</code>); halaman akan diperbarui otomatis saat sync selesai.
        </x-nb.alert>
    @endif

    {{-- Explicit Honest States --}}
    @if ($state === 'disconnected')
        <x-nb.state
            variant="empty"
            icon="bi-plug"
            title="Google Search Console Belum Terhubung"
            description="Belum ada koneksi Google OAuth 2.0 yang aktif. Hubungkan akun Google Search Console terlebih dahulu untuk mengambil data performa resmi."
        >
            @if ($isAdmin)
                <x-slot:actions>
                    <a href="{{ route('google.connection.show') }}" class="btn-nb btn-nb-primary btn-nb-sm">
                        <i class="bi bi-google" aria-hidden="true"></i>
                        Buka Google Connection
                    </a>
                </x-slot:actions>
            @endif
        </x-nb.state>
    @elseif ($state === 'no_property')
        <x-nb.state
            variant="partial"
            icon="bi-globe2"
            title="Properti Google Search Console Belum Dipilih"
            description="Koneksi OAuth sudah aktif, tetapi properti situs GSC belum ditentukan. Pilih properti terverifikasi terlebih dahulu sebelum menjalankan sinkronisasi."
        >
            @if ($isAdmin)
                <x-slot:actions>
                    <a href="{{ route('google.connection.show') }}" class="btn-nb btn-nb-primary btn-nb-sm">
                        <i class="bi bi-sliders" aria-hidden="true"></i>
                        Pilih Properti GSC
                    </a>
                </x-slot:actions>
            @endif
        </x-nb.state>
    @elseif ($state === 'api_error')
        <x-nb.state
            variant="error"
            icon="bi-exclamation-octagon-fill"
            title="Gagal Memuat Data dari Google Search Console API"
            :description="($report['error_message'] ?: 'Permintaan ke Google Search Console API gagal atau melebihi batas waktu.').' Sistem tidak menampilkan data dari periode lain.'"
        >
            @if (! empty($report['error_code']))
                <span class="nb-badge nb-badge-fail">{{ $report['error_code'] }}</span>
            @endif
            <x-slot:actions>
                <a href="{{ request()->fullUrl() }}" class="btn-nb btn-nb-primary btn-nb-sm">
                    <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                    Coba Lagi
                </a>
            </x-slot:actions>
        </x-nb.state>
    @elseif ($state === 'never_synced')
        <x-nb.state
            variant="empty"
            icon="bi-cloud-download"
            title="Belum Ada Data Sinkronisasi untuk Filter Ini"
            description="Belum ditemukan riwayat sinkronisasi GSC untuk preset '{{ $preset->label() }}' dan tipe '{{ $reportType->label() }}'. Sistem tidak menampilkan angka 0 buatan."
        >
            @if ($canSync)
                <x-slot:actions>
                    <button
                        type="button"
                        class="btn-nb btn-nb-primary btn-nb-sm"
                        data-bs-toggle="modal"
                        data-bs-target="#gscManualSyncModal"
                    >
                        <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                        Jalankan Sync {{ $preset->label() }}
                    </button>
                </x-slot:actions>
            @endif
        </x-nb.state>
    @elseif ($state === 'syncing')
        <x-nb.state
            variant="loading"
            title="Sinkronisasi GSC Sedang Berjalan"
            description="Sync Run #{{ $latestRun?->id }} ({{ $latestRun?->status->label() }}) sedang diproses untuk periode {{ $latestRun?->start_date?->toDateString() }} s.d. {{ $latestRun?->end_date?->toDateString() }} (PT). Pastikan queue worker berjalan (php artisan queue:work). Halaman akan memperbarui otomatis saat selesai."
            :data-job-poll-url="$latestRun ? route('google.sync-runs.status', $latestRun) : null"
        >
            <x-slot:actions>
                <a href="{{ route('google.sync-runs.index') }}" class="btn-nb btn-nb-sm">
                    <i class="bi bi-list-task" aria-hidden="true"></i>
                    Pantau Riwayat Sync
                </a>
            </x-slot:actions>
        </x-nb.state>
    @elseif ($state === 'sync_failed')
        <x-nb.state
            variant="error"
            title="Sinkronisasi GSC Terakhir Gagal"
            description="{{ $latestRun?->error_message ?: 'Permintaan ke Google Search Console API gagal diproses. Data tidak diganti dengan angka 0.' }}"
        >
            @if ($latestRun?->error_code)
                <span class="nb-badge nb-badge-fail">Kode: {{ $latestRun->error_code }}</span>
            @endif
            <x-slot:actions>
                <a href="{{ route('google.sync-runs.index') }}" class="btn-nb btn-nb-sm">
                    <i class="bi bi-list-task" aria-hidden="true"></i>
                    Lihat Detail Sync Run
                </a>
                @if ($canSync)
                    <button
                        type="button"
                        class="btn-nb btn-nb-primary btn-nb-sm"
                        data-bs-toggle="modal"
                        data-bs-target="#gscManualSyncModal"
                    >
                        <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                        Coba Sync Ulang
                    </button>
                @endif
            </x-slot:actions>
        </x-nb.state>
    @else
        @if ($state === 'partial')
            <x-nb.alert variant="warning" class="mb-4" title="Data Sinkronisasi Parsial">
                Sync Run #{{ $latestRun?->id }} selesai dengan status parsial. Sebagian baris mungkin belum lengkap.
            </x-nb.alert>
        @endif

        {{-- Summary Metric Cards (2x2 on mobile/tablet, 4-col on xl desktop) --}}
        @if ($summary !== null)
            <div class="row g-3 mb-4">
                <div class="col-6 col-xl-3">
                    <x-nb.metric-card
                        label="Total Clicks"
                        :value="number_format($summary['clicks'])"
                        icon="bi-cursor-fill"
                        accent="primary"
                        :meta="'Periode ' . $summary['start_date'] . ' s.d. ' . $summary['end_date'] . ' (PT)'"
                        source="GSC API"
                    />
                </div>
                <div class="col-6 col-xl-3">
                    <x-nb.metric-card
                        label="Total Impressions"
                        :value="number_format($summary['impressions'])"
                        icon="bi-eye-fill"
                        accent="secondary"
                        :meta="'Preset: ' . $preset->label()"
                        source="GSC API"
                    />
                </div>
                <div class="col-6 col-xl-3">
                    <x-nb.metric-card
                        label="Aggregate CTR"
                        :value="$summary['ctr_pct'] !== null ? number_format($summary['ctr_pct'], 2) . '%' : '—'"
                        icon="bi-percent"
                        accent="support"
                        meta="Total Clicks / Total Impressions"
                        source="GSC API"
                    />
                </div>
                <div class="col-6 col-xl-3">
                    <x-nb.metric-card
                        label="Avg. Position"
                        :value="$summary['avg_position'] !== null ? number_format($summary['avg_position'], 2) : '—'"
                        icon="bi-bar-chart-line-fill"
                        meta="Tertimbang impressions (1 = teratas)"
                        source="GSC API"
                    />
                </div>
            </div>
        @endif

        {{-- Performance Chart (Chart.js — Daily Line Trend or Top-10 Active Preset Breakdown) --}}
        @if ($hasChartData)
            <x-nb.card class="mb-4" :title="$chart['title']">
                @if (! empty($chart['subtitle']))
                    <x-slot:headerActions>
                        <span class="nb-badge nb-badge-neutral">
                            {{ $chart['subtitle'] }}
                        </span>
                    </x-slot:headerActions>
                @endif

                <div class="nb-chart-box">
                    <canvas
                        aria-label="{{ $chart['title'] }}"
                        role="img"
                        data-gsc-trend-chart="{{ json_encode($chart, JSON_UNESCAPED_SLASHES) }}"
                    ></canvas>
                </div>
                <p class="text-muted small mt-2 mb-0">
                    @if (($chart['mode'] ?? 'line') === 'line')
                        Menampilkan {{ count($chart['labels']) }} titik tanggal harian aktual dari preset
                        <strong>Daily Overview (Date)</strong>.
                    @else
                        Menampilkan {{ count($chart['labels']) }} baris teratas aktual dari preset
                        <strong>{{ $preset->label() }}</strong>. Sinkronkan preset <em>Daily Overview (Date)</em>
                        untuk melihat grafik garis tren harian.
                    @endif
                </p>
            </x-nb.card>
        @endif

        {{-- Dimension Table (Desktop/Tablet) + Clean Card List (Mobile) or Empty State --}}
        @if ($state === 'empty')
            <x-nb.state
                variant="empty"
                icon="bi-search"
                :title="$hasTextOrDeviceFilter ? 'Tidak Ada Baris yang Cocok dengan Filter' : 'Google Search Console Mengembalikan 0 Baris'"
                :description="$hasTextOrDeviceFilter
                    ? 'Tidak ditemukan baris performa GSC yang cocok dengan kombinasi pencarian/perangkat saat ini. Coba klik Reset Filter.'
                    : (($report['source'] ?? 'synced_db') === 'live_api'
                        ? 'Google Search Console API selesai dipanggil untuk periode '.$periodRange->startDate.' s.d. '.$periodRange->endDate.' (PT), namun tidak ditemukan data trafik pada rentang tersebut.'
                        : 'Sync Run #' . ($latestRun?->id ?? '-') . ' selesai sukses tanpa error, namun Google Search Console tidak memiliki data trafik untuk periode dan preset dimensi ini.')"
            >
                @if ($hasTextOrDeviceFilter)
                    <x-slot:actions>
                        <a
                            href="{{ route('performance.index', array_filter([
                                'preset' => $preset->value,
                                'report_type' => $reportType->value,
                                'period' => $periodRange->isExplicit ? $periodRange->preset->value : null,
                            ])) }}"
                            class="btn-nb btn-nb-primary btn-nb-sm"
                        >
                            Reset Filter
                        </a>
                    </x-slot:actions>
                @endif
            </x-nb.state>
        @elseif ($rows !== null)
            <x-nb.table caption="Tabel performa Google Search Console berdasarkan preset dimensi aktif">
                <x-slot:toolbar>
                    <div class="min-w-0">
                        <div class="fw-bold">{{ $preset->label() }} — {{ $reportType->label() }}</div>
                        <div class="small text-muted">
                            @if (($report['source'] ?? 'synced_db') === 'live_api')
                                Sumber: Google Search Console API (Live)
                                &middot; Periode: {{ $periodRange->startDate }} s.d. {{ $periodRange->endDate }} (PT)
                                @if (! empty($report['latest_available_date']))
                                    &middot; Data terakhir: {{ $report['latest_available_date'] }}
                                @endif
                            @else
                                Sync Run #{{ $latestRun?->id }} &middot; Selesai:
                                {{ $latestRun?->completed_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }}
                                ({{ config('app.timezone') }})
                                &middot; Periode GSC: {{ $latestRun?->start_date?->toDateString() }} s.d. {{ $latestRun?->end_date?->toDateString() }} (PT)
                            @endif
                        </div>
                    </div>
                    <span class="nb-badge nb-badge-info">
                        {{ number_format($rows->total()) }} baris
                    </span>
                </x-slot:toolbar>

                {{-- Mobile Card List (< 768px): readable full URLs & queries with 2x2 metrics grid --}}
                <x-slot:mobileCards>
                    @foreach ($rows as $row)
                        <div class="nb-mobile-card-item">
                            <div class="d-flex flex-column gap-1 min-w-0">
                                @foreach ($dimensions as $dimIndex => $dim)
                                    @php
                                        $dimValue = (string) ($row->dimensions[$dim] ?? '—');
                                    @endphp
                                    @if ($dim === 'page' && str_starts_with($dimValue, 'http'))
                                        <a
                                            href="{{ $dimValue }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="nb-mobile-card-title text-decoration-underline"
                                        >
                                            {{ $dimValue }}
                                        </a>
                                    @elseif ($dimIndex === 0)
                                        <div class="nb-mobile-card-title">{{ $dimValue }}</div>
                                    @else
                                        <div class="nb-mobile-card-meta">
                                            <span class="nb-badge nb-badge-neutral">{{ strtoupper($dim) }}: {{ $dimValue }}</span>
                                        </div>
                                    @endif
                                @endforeach
                            </div>

                            <div class="nb-mobile-metric-grid">
                                <div class="nb-mobile-metric-cell">
                                    <div class="nb-mobile-metric-label">Clicks</div>
                                    <div class="nb-mobile-metric-value">{{ number_format((int) $row->clicks) }}</div>
                                </div>
                                <div class="nb-mobile-metric-cell">
                                    <div class="nb-mobile-metric-label">Impressions</div>
                                    <div class="nb-mobile-metric-value">{{ number_format((int) $row->impressions) }}</div>
                                </div>
                                <div class="nb-mobile-metric-cell">
                                    <div class="nb-mobile-metric-label">CTR</div>
                                    <div class="nb-mobile-metric-value">
                                        {{ $row->ctr !== null ? number_format(((float) $row->ctr) * 100, 2) . '%' : '—' }}
                                    </div>
                                </div>
                                <div class="nb-mobile-metric-cell">
                                    <div class="nb-mobile-metric-label">Avg. Position</div>
                                    <div class="nb-mobile-metric-value">
                                        {{ $row->position !== null ? number_format((float) $row->position, 2) : '—' }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </x-slot:mobileCards>

                <x-slot:head>
                    <tr>
                        @foreach ($dimensions as $dim)
                            <th scope="col">{{ strtoupper($dim) }}</th>
                        @endforeach
                        <th scope="col" class="text-end text-nowrap">Clicks</th>
                        <th scope="col" class="text-end text-nowrap">Impressions</th>
                        <th scope="col" class="text-end text-nowrap">CTR</th>
                        <th scope="col" class="text-end text-nowrap">Avg. Position</th>
                    </tr>
                </x-slot:head>

                @foreach ($rows as $row)
                    <tr>
                        @foreach ($dimensions as $dim)
                            @php
                                $dimValue = (string) ($row->dimensions[$dim] ?? '—');
                            @endphp
                            <td class="{{ $dim === 'page' ? 'nb-url-cell' : '' }}">
                                @if ($dim === 'page' && str_starts_with($dimValue, 'http'))
                                    <a
                                        href="{{ $dimValue }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="fw-semibold text-break"
                                    >
                                        {{ $dimValue }}
                                    </a>
                                @else
                                    <span class="fw-semibold text-break">{{ $dimValue }}</span>
                                @endif
                            </td>
                        @endforeach
                        <td class="text-end fw-bold text-nowrap tabular-nums">{{ number_format((int) $row->clicks) }}</td>
                        <td class="text-end text-nowrap tabular-nums">{{ number_format((int) $row->impressions) }}</td>
                        <td class="text-end text-nowrap tabular-nums">
                            {{ $row->ctr !== null ? number_format(((float) $row->ctr) * 100, 2) . '%' : '—' }}
                        </td>
                        <td class="text-end text-nowrap tabular-nums">
                            {{ $row->position !== null ? number_format((float) $row->position, 2) : '—' }}
                        </td>
                    </tr>
                @endforeach

                @if ($rows->hasPages())
                    <x-slot:pagination>
                        {{ $rows->links() }}
                    </x-slot:pagination>
                @endif
            </x-nb.table>
        @endif
    @endif

    {{-- Manual Sync Modal (Admin & SEO Staff only) --}}
    @if ($canSync && $connection && filled($connection->property_url))
        <x-nb.modal id="gscManualSyncModal" title="Sinkronisasi Google Search Console">
            <form id="gscManualSyncForm" method="POST" action="{{ route('google.sync') }}" data-submit-lock>
                @csrf

                <div class="alert alert-light border border-2 border-dark small mb-3">
                    <i class="bi bi-info-circle-fill me-1" aria-hidden="true"></i>
                    Properti aktif: <strong class="text-break">{{ $connection->property_url }}</strong>.
                    Tanggal periode mengikuti zona waktu <strong>America/Los_Angeles (PT)</strong> sesuai API resmi GSC.
                </div>

                <div class="row g-3">
                    <div class="col-12 col-sm-6">
                        <label for="sync_start_date" class="nb-label mb-1">Start Date (PT)</label>
                        <input
                            type="date"
                            id="sync_start_date"
                            name="start_date"
                            class="form-control nb-input"
                            value="{{ old('start_date', $defaultStartDate) }}"
                            required
                        >
                    </div>
                    <div class="col-12 col-sm-6">
                        <label for="sync_end_date" class="nb-label mb-1">End Date (PT)</label>
                        <input
                            type="date"
                            id="sync_end_date"
                            name="end_date"
                            class="form-control nb-input"
                            value="{{ old('end_date', $defaultEndDate) }}"
                            required
                        >
                    </div>

                    <div class="col-12">
                        <label for="sync_dimension_preset" class="nb-label mb-1">Preset Dimensi</label>
                        <select id="sync_dimension_preset" name="dimension_preset" class="form-select nb-input" required>
                            @foreach ($presets as $option)
                                <option value="{{ $option->value }}" @selected(old('dimension_preset', $preset->value) === $option->value)>
                                    {{ $option->label() }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12 col-sm-6">
                        <label for="sync_report_type" class="nb-label mb-1">Report Type</label>
                        <select id="sync_report_type" name="report_type" class="form-select nb-input" required>
                            @foreach ($reportTypes as $option)
                                <option value="{{ $option->value }}" @selected(old('report_type', $reportType->value) === $option->value)>
                                    {{ $option->label() }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12 col-sm-6">
                        <label for="sync_data_state" class="nb-label mb-1">Data State</label>
                        <select id="sync_data_state" name="data_state" class="form-select nb-input">
                            @foreach ($dataStates as $option)
                                <option value="{{ $option->value }}" @selected(old('data_state', 'final') === $option->value)>
                                    {{ $option->label() }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12">
                        <label for="sync_run_mode" class="nb-label mb-1">Mode Eksekusi</label>
                        <select id="sync_run_mode" name="run_mode" class="form-select nb-input">
                            <option value="queue" @selected(old('run_mode', 'queue') === 'queue')>
                                Antrean Queue (Direkomendasikan — butuh queue:work)
                            </option>
                            <option value="sync" @selected(old('run_mode') === 'sync')>
                                Jalankan Langsung (Synchronous)
                            </option>
                        </select>
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <button type="button" class="btn-nb btn-nb-sm" data-bs-dismiss="modal">Batal</button>
                <button
                    type="submit"
                    form="gscManualSyncForm"
                    class="btn-nb btn-nb-primary btn-nb-sm"
                    data-loading-text="Memproses Sync..."
                >
                    <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                    Mulai Sinkronisasi
                </button>
            </x-slot:footer>
        </x-nb.modal>
    @endif
@endsection
