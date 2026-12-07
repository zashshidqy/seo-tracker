@extends('layouts.app')

@section('title', 'GSC Performance — ' . config('app.name', 'SEO TRACKER'))
@section('page_title', 'GSC Performance')

@section('content')
    @php
        $state = $report['state'];
        $connection = $report['connection'];
        $latestRun = $report['latest_run'];
        $summary = $report['summary'];
        $rows = $report['rows'];
        $dailyChart = $report['daily_chart'];
        $dimensions = $preset->dimensions();
        $canSync = auth()->user()?->can('sync', \App\Models\GscConnection::class) ?? false;
        $isAdmin = auth()->user()?->isAdmin() ?? false;
        $hasChartData = count($dailyChart['labels']) > 0;
    @endphp

    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <span class="nb-badge nb-badge-info">
                    <i class="bi bi-google" aria-hidden="true"></i>
                    Sumber: Google Search Console API
                </span>
                @if ($connection && filled($connection->property_url))
                    <span class="nb-badge nb-badge-neutral">
                        <i class="bi bi-globe2" aria-hidden="true"></i>
                        {{ $connection->property_url }}
                    </span>
                @endif
                <span class="nb-badge nb-badge-neutral">
                    <i class="bi bi-clock" aria-hidden="true"></i>
                    Tanggal GSC: America/Los_Angeles (PT)
                </span>
            </div>
            <p class="text-muted small mb-0">
                Data performa pencarian resmi Google Search Console (Clicks, Impressions, CTR, Average Position)
                terpisah secara ketat dari Audit SEO Internal.
            </p>
        </div>

        <div class="d-flex flex-wrap gap-2">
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
        </div>
    </div>

    {{-- Filter Bar --}}
    <x-nb.card class="mb-4">
        <form method="GET" action="{{ route('performance.index') }}" class="row g-3 align-items-end">
            <div class="col-12 col-md-4 col-lg-3">
                <label for="preset" class="form-label fw-bold small mb-1">Preset Dimensi</label>
                <select id="preset" name="preset" class="form-select nb-select">
                    @foreach ($presets as $option)
                        <option value="{{ $option->value }}" @selected($preset === $option)>
                            {{ $option->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-4 col-lg-2">
                <label for="report_type" class="form-label fw-bold small mb-1">Report Type</label>
                <select id="report_type" name="report_type" class="form-select nb-select">
                    @foreach ($reportTypes as $option)
                        <option value="{{ $option->value }}" @selected($reportType === $option)>
                            {{ $option->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-6 col-md-4 col-lg-2">
                <label for="start_date" class="form-label fw-bold small mb-1">Start Date (PT)</label>
                <input
                    type="date"
                    id="start_date"
                    name="start_date"
                    class="form-control nb-input"
                    value="{{ $filters['start_date'] }}"
                >
            </div>

            <div class="col-6 col-md-4 col-lg-2">
                <label for="end_date" class="form-label fw-bold small mb-1">End Date (PT)</label>
                <input
                    type="date"
                    id="end_date"
                    name="end_date"
                    class="form-control nb-input"
                    value="{{ $filters['end_date'] }}"
                >
            </div>

            <div class="col-12 col-md-8 col-lg-3">
                <label for="q" class="form-label fw-bold small mb-1">Cari Dimensi (URL / Query / Device)</label>
                <div class="d-flex gap-2">
                    <input
                        type="search"
                        id="q"
                        name="q"
                        class="form-control nb-input"
                        placeholder="Filter kata kunci..."
                        value="{{ $filters['q'] }}"
                    >
                    <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm flex-shrink-0">
                        <i class="bi bi-funnel-fill" aria-hidden="true"></i>
                        Terapkan
                    </button>
                </div>
            </div>
        </form>
    </x-nb.card>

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
                        Jalankan Sync Pertama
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
                <span class="nb-badge nb-badge-danger">Kode: {{ $latestRun->error_code }}</span>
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

        {{-- Summary Metric Cards (Strict Aggregate CTR & Weighted Position) --}}
        @if ($summary !== null)
            <div class="row g-3 mb-4">
                <div class="col-12 col-sm-6 col-xl-3">
                    <x-nb.metric-card
                        label="Total Clicks"
                        :value="number_format($summary['clicks'])"
                        icon="bi-cursor-fill"
                        accent="primary"
                        :meta="'Periode ' . $summary['start_date'] . ' s.d. ' . $summary['end_date'] . ' (PT)'"
                        source="GSC API"
                    />
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <x-nb.metric-card
                        label="Total Impressions"
                        :value="number_format($summary['impressions'])"
                        icon="bi-eye-fill"
                        accent="secondary"
                        :meta="'Preset: ' . $preset->label()"
                        source="GSC API"
                    />
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <x-nb.metric-card
                        label="Aggregate CTR"
                        :value="$summary['ctr_pct'] !== null ? number_format($summary['ctr_pct'], 2) . '%' : '—'"
                        icon="bi-percent"
                        accent="support"
                        meta="Dihitung dari Total Clicks / Total Impressions"
                        source="GSC API"
                    />
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <x-nb.metric-card
                        label="Avg. Position"
                        :value="$summary['avg_position'] !== null ? number_format($summary['avg_position'], 2) : '—'"
                        icon="bi-bar-chart-line-fill"
                        meta="Rata-rata tertimbang impressions (1 = teratas)"
                        source="GSC API"
                    />
                </div>
            </div>
        @endif

        {{-- Daily Trend Chart (Chart.js) when Daily Overview sync exists --}}
        @if ($hasChartData)
            <x-nb.card class="mb-4" title="Tren Harian Clicks & Impressions">
                <x-slot:actions>
                    <span class="nb-badge nb-badge-neutral">
                        {{ $dailyChart['start_date'] }} s.d. {{ $dailyChart['end_date'] }} (PT)
                    </span>
                </x-slot:actions>

                <div style="height: 290px; position: relative;">
                    <canvas
                        aria-label="Grafik tren harian Clicks dan Impressions dari Google Search Console"
                        role="img"
                        data-gsc-trend-chart="{{ json_encode($dailyChart, JSON_UNESCAPED_SLASHES) }}"
                    ></canvas>
                </div>
                <p class="text-muted small mt-2 mb-0">
                    Menampilkan {{ count($dailyChart['labels']) }} titik tanggal harian dari preset
                    <strong>Daily Overview (Date)</strong>. Gunakan preset <em>Daily Overview (Date)</em> pada filter
                    untuk melihat rincian tabel harian secara lengkap.
                </p>
            </x-nb.card>
        @endif

        {{-- Dimension Table or Empty State --}}
        @if ($state === 'empty')
            <x-nb.state
                variant="empty"
                icon="bi-search"
                :title="$filters['q'] !== '' ? 'Tidak Ada Baris yang Cocok dengan Pencarian' : 'Google Search Console Mengembalikan 0 Baris'"
                :description="$filters['q'] !== ''
                    ? 'Tidak ditemukan baris performa GSC yang cocok dengan kata kunci tersebut. Coba kosongkan kotak pencarian.'
                    : 'Sync Run #' . ($latestRun?->id ?? '-') . ' selesai sukses tanpa error, namun Google Search Console tidak memiliki data trafik untuk periode dan preset dimensi ini.'"
            />
        @elseif ($rows !== null)
            <x-nb.table caption="Tabel performa Google Search Console berdasarkan preset dimensi aktif">
                <x-slot:toolbar>
                    <div>
                        <div class="fw-bold">{{ $preset->label() }} — {{ $reportType->label() }}</div>
                        <div class="small text-muted">
                            Sync Run #{{ $latestRun?->id }} • Selesai:
                            {{ $latestRun?->completed_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }}
                            ({{ config('app.timezone') }})
                            • Periode GSC: {{ $latestRun?->start_date?->toDateString() }} s.d. {{ $latestRun?->end_date?->toDateString() }} (PT)
                        </div>
                    </div>
                    <span class="nb-badge nb-badge-info">
                        {{ number_format($rows->total()) }} baris
                    </span>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        @foreach ($dimensions as $dim)
                            <th scope="col">{{ strtoupper($dim) }}</th>
                        @endforeach
                        <th scope="col" class="text-end">Clicks</th>
                        <th scope="col" class="text-end">Impressions</th>
                        <th scope="col" class="text-end">CTR</th>
                        <th scope="col" class="text-end">Avg. Position</th>
                    </tr>
                </x-slot:head>

                @foreach ($rows as $row)
                    <tr>
                        @foreach ($dimensions as $dim)
                            @php
                                $dimValue = (string) ($row->dimensions[$dim] ?? '—');
                            @endphp
                            <td>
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
                        <td class="text-end fw-bold">{{ number_format((int) $row->clicks) }}</td>
                        <td class="text-end">{{ number_format((int) $row->impressions) }}</td>
                        <td class="text-end">
                            {{ $row->ctr !== null ? number_format(((float) $row->ctr) * 100, 2) . '%' : '—' }}
                        </td>
                        <td class="text-end">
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
                    Properti aktif: <strong>{{ $connection->property_url }}</strong>.
                    Tanggal periode mengikuti zona waktu <strong>America/Los_Angeles (PT)</strong> sesuai API resmi GSC.
                </div>

                <div class="row g-3">
                    <div class="col-6">
                        <label for="sync_start_date" class="form-label fw-bold small">Start Date (PT)</label>
                        <input
                            type="date"
                            id="sync_start_date"
                            name="start_date"
                            class="form-control nb-input"
                            value="{{ old('start_date', $defaultStartDate) }}"
                            required
                        >
                    </div>
                    <div class="col-6">
                        <label for="sync_end_date" class="form-label fw-bold small">End Date (PT)</label>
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
                        <label for="sync_dimension_preset" class="form-label fw-bold small">Preset Dimensi</label>
                        <select id="sync_dimension_preset" name="dimension_preset" class="form-select nb-select" required>
                            @foreach ($presets as $option)
                                <option value="{{ $option->value }}" @selected(old('dimension_preset', $preset->value) === $option->value)>
                                    {{ $option->label() }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-6">
                        <label for="sync_report_type" class="form-label fw-bold small">Report Type</label>
                        <select id="sync_report_type" name="report_type" class="form-select nb-select" required>
                            @foreach ($reportTypes as $option)
                                <option value="{{ $option->value }}" @selected(old('report_type', $reportType->value) === $option->value)>
                                    {{ $option->label() }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-6">
                        <label for="sync_data_state" class="form-label fw-bold small">Data State</label>
                        <select id="sync_data_state" name="data_state" class="form-select nb-select">
                            @foreach ($dataStates as $option)
                                <option value="{{ $option->value }}" @selected(old('data_state', 'final') === $option->value)>
                                    {{ $option->label() }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12">
                        <label for="sync_run_mode" class="form-label fw-bold small">Mode Eksekusi</label>
                        <select id="sync_run_mode" name="run_mode" class="form-select nb-select">
                            <option value="queue" @selected(old('run_mode', 'queue') === 'queue')>
                                Antrean Queue (Direkomendasikan)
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
