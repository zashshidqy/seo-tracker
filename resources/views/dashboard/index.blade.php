@extends('layouts.app')

@section('title', 'Dashboard')
@section('breadcrumb', 'SEO TRACKER / Dashboard')
@section('page_title', 'Dashboard')

@php
    $gscState = $gsc['state'];
    $gscMetrics = $gsc['metrics'];

    $gscBadgeMeta = match ($gscState) {
        'available' => ['variant' => 'pass', 'icon' => 'bi-check-circle-fill', 'text' => 'Data GSC Tersedia'],
        'partial' => ['variant' => 'warning', 'icon' => 'bi-exclamation-triangle-fill', 'text' => 'Sync Parsial'],
        'syncing' => ['variant' => 'info', 'icon' => 'bi-arrow-repeat', 'text' => 'Sync Berjalan'],
        'sync_failed' => ['variant' => 'fail', 'icon' => 'bi-x-circle-fill', 'text' => 'Sync Gagal'],
        'empty' => ['variant' => 'info', 'icon' => 'bi-inbox', 'text' => 'Row Kosong'],
        'never_synced' => ['variant' => 'warning', 'icon' => 'bi-clock-history', 'text' => 'Belum Pernah Sync'],
        default => ['variant' => 'neutral', 'icon' => 'bi-plug', 'text' => 'Status: Belum Terhubung'],
    };

    $gscUnavailableNote = match ($gscState) {
        'never_synced' => 'Properti terhubung, belum pernah sinkronisasi',
        'syncing' => 'Sinkronisasi GSC sedang berjalan',
        'sync_failed' => 'Sinkronisasi terakhir gagal (lihat log sync)',
        'empty' => 'API berhasil, belum ada baris performa pada periode ini',
        default => 'Data GSC belum tersedia (belum terhubung)',
    };
@endphp

@section('content')
    @php
        $isAdmin = $user?->isAdmin() ?? false;
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $healthOverall = $health['overall'];
        $healthGoogle = $health['google'];
        $healthWordPress = $health['wordpress'];
        $healthQueue = $health['queue'];
        $healthDb = $health['database'];
    @endphp

    <x-nb.page-header
        title="Ringkasan Kondisi SEO & Performa Pencarian"
        description="Pantau status aplikasi, koneksi Google Search Console, skor audit SEO artikel internal, dan isu prioritas secara ringkas."
        :accent="true"
    >
        <x-slot:actions>
            <x-nb.button :href="route('monitoring.index')" size="sm" icon="bi-heart-pulse-fill">
                System Health
            </x-nb.button>
            <x-nb.button :href="route('articles.index')" size="sm" icon="bi-file-earmark-text" class="d-none d-sm-inline-flex">
                Article Management
            </x-nb.button>
            <x-nb.button :href="route('audits.index')" size="sm" icon="bi-search" class="d-none d-sm-inline-flex">
                SEO Checker
            </x-nb.button>
            <x-nb.button :href="route('performance.index')" size="sm" variant="primary" icon="bi-graph-up-arrow">
                GSC Performance
            </x-nb.button>
        </x-slot:actions>
    </x-nb.page-header>

    {{-- Section 0: Monitoring-First System & Integration Overview (Prioritized on Mobile & Desktop) --}}
    <section aria-labelledby="heading-monitoring-overview" class="mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <h2 id="heading-monitoring-overview" class="h5 fw-bold mb-0">Monitoring Kondisi Sistem</h2>
                <p class="small text-muted mb-0">
                    Status langsung layanan aplikasi, koneksi Google Search Console, WordPress, dan antrean proses.
                </p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <x-nb.badge :variant="$healthOverall['variant']">
                    {{ $healthOverall['status'] }}
                </x-nb.badge>
                <a href="{{ route('monitoring.index') }}" class="small fw-bold text-decoration-underline">
                    Detail Monitoring
                </a>
            </div>
        </div>

        @if ($healthGoogle['needs_reauth'])
            <x-nb.alert variant="fail" title="Koneksi Google Perlu Autentikasi Ulang" class="mb-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <span>{{ $healthGoogle['friendly_error'] }}</span>
                    @if ($isAdmin)
                        <x-nb.button :href="route('google.connection.show')" size="sm" variant="primary" icon="bi-google">
                            Hubungkan Ulang
                        </x-nb.button>
                    @endif
                </div>
            </x-nb.alert>
        @endif

        <div class="nb-health-strip">
            <div class="nb-health-tile">
                <div class="nb-health-tile-head">
                    <span class="nb-health-tile-label">
                        <i class="bi bi-hdd-stack-fill" aria-hidden="true"></i>
                        Aplikasi &amp; DB
                    </span>
                    <x-nb.badge :variant="$healthDb['variant']">
                        {{ $healthDb['status'] }}
                    </x-nb.badge>
                </div>
                <div class="nb-health-tile-value">{{ $healthDb['summary'] }}</div>
                <div class="nb-health-tile-meta">
                    Artikel: <strong class="text-dark">{{ number_format($audit['total_articles']) }}</strong> &middot;
                    SEO Issues: <strong class="text-dark">{{ number_format($audit['open_issues_total']) }}</strong>
                </div>
            </div>

            <div class="nb-health-tile">
                <div class="nb-health-tile-head">
                    <span class="nb-health-tile-label">
                        <i class="bi bi-google" aria-hidden="true"></i>
                        Google API (GSC)
                    </span>
                    <x-nb.badge :variant="$healthGoogle['variant']">
                        {{ $healthGoogle['status'] }}
                    </x-nb.badge>
                </div>
                <div class="nb-health-tile-value">{{ $healthGoogle['summary'] }}</div>
                <div class="nb-health-tile-meta">
                    @if ($healthGoogle['last_sync_at'])
                        Sync terakhir: <strong class="text-dark">{{ $healthGoogle['last_sync_at']->timezone($tz)->format('d M H:i') }}</strong>
                    @else
                        {{ $healthGoogle['token_status'] }}
                    @endif
                </div>
            </div>

            <div class="nb-health-tile">
                <div class="nb-health-tile-head">
                    <span class="nb-health-tile-label">
                        <i class="bi bi-wordpress" aria-hidden="true"></i>
                        WordPress
                    </span>
                    <x-nb.badge :variant="$healthWordPress['variant']">
                        {{ $healthWordPress['status'] }}
                    </x-nb.badge>
                </div>
                <div class="nb-health-tile-value">{{ $healthWordPress['summary'] }}</div>
                <div class="nb-health-tile-meta">
                    @if ($healthWordPress['last_yoast_sync_at'])
                        Yoast sync: <strong class="text-dark">{{ $healthWordPress['last_yoast_sync_at']->timezone($tz)->format('d M H:i') }}</strong>
                    @else
                        Host: <strong class="text-dark">{{ count($healthWordPress['allowed_hosts']) > 0 ? implode(', ', $healthWordPress['allowed_hosts']) : 'Belum diatur' }}</strong>
                    @endif
                </div>
            </div>

            <div class="nb-health-tile">
                <div class="nb-health-tile-head">
                    <span class="nb-health-tile-label">
                        <i class="bi bi-cpu-fill" aria-hidden="true"></i>
                        Antrean &amp; Audit
                    </span>
                    <x-nb.badge :variant="$healthQueue['variant']">
                        {{ $healthQueue['status'] }}
                    </x-nb.badge>
                </div>
                <div class="nb-health-tile-value">{{ $healthQueue['summary'] }}</div>
                <div class="nb-health-tile-meta">
                    Pending: <strong class="text-dark">{{ number_format($healthQueue['pending_jobs']) }}</strong> &middot;
                    Failed: <strong class="text-dark">{{ number_format($healthQueue['failed_jobs']) }}</strong> &middot;
                    Audit Aktif: <strong class="text-dark">{{ number_format($healthQueue['running_audits']) }}</strong>
                </div>
            </div>
        </div>
    </section>

    {{-- Section A: Google Search Console Performance (Terpisah tegas dari Internal SEO Audit) --}}
    <section aria-labelledby="heading-gsc" class="mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <h2 id="heading-gsc" class="h5 fw-bold mb-0">Google Search Console Performance</h2>
                <p class="small text-muted mb-0">
                    Sumber data: Google Search Console API (read-only).
                    @if ($gsc['property_url'])
                        Properti aktif: <span class="fw-semibold text-dark">{{ $gsc['property_url'] }}</span>.
                    @else
                        Metrik hanya tampil setelah OAuth dan sinkronisasi aktif.
                    @endif
                </p>
            </div>
            <x-nb.badge :variant="$gscBadgeMeta['variant']" :icon="$gscBadgeMeta['icon']">
                {{ $gscBadgeMeta['text'] }}
            </x-nb.badge>
        </div>

        @if ($gscState === 'sync_failed')
            <x-nb.alert variant="fail" title="Sinkronisasi GSC terakhir gagal" class="mb-3">
                {{ $healthGoogle['friendly_error'] ?: 'Periksa koneksi Google OAuth atau izin properti GSC.' }}
            </x-nb.alert>
        @elseif ($gscState === 'partial')
            <x-nb.alert variant="warning" title="Data sinkronisasi GSC bersifat parsial" class="mb-3">
                Sebagian baris performa belum selesai diambil. Jalankan ulang sinkronisasi saat koneksi stabil.
            </x-nb.alert>
        @endif

        <div class="row g-3">
            <div class="col-12 col-sm-6 col-xl-3">
                <x-nb.metric-card
                    label="Clicks"
                    :value="$gscMetrics ? number_format($gscMetrics['clicks']) : '—'"
                    icon="bi-cursor-fill"
                    :muted="$gscMetrics === null"
                    :accent="$gscMetrics ? 'primary' : 'none'"
                    :meta="$gscMetrics ? 'Periode GSC: '.$gscMetrics['period_label'] : $gscUnavailableNote"
                    source="GSC API"
                />
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <x-nb.metric-card
                    label="Impressions"
                    :value="$gscMetrics ? number_format($gscMetrics['impressions']) : '—'"
                    icon="bi-eye-fill"
                    :muted="$gscMetrics === null"
                    :accent="$gscMetrics ? 'support' : 'none'"
                    :meta="$gscMetrics ? 'Tipe: '.$gscMetrics['report_type'] : $gscUnavailableNote"
                    source="GSC API"
                />
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <x-nb.metric-card
                    label="CTR"
                    :value="($gscMetrics && $gscMetrics['ctr_pct'] !== null) ? number_format($gscMetrics['ctr_pct'], 2).'%' : '—'"
                    icon="bi-percent"
                    :muted="$gscMetrics === null"
                    :accent="$gscMetrics ? 'secondary' : 'none'"
                    meta="Dihitung dari total clicks / total impressions"
                    source="GSC API"
                />
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <x-nb.metric-card
                    label="Average Position"
                    :value="($gscMetrics && $gscMetrics['avg_position'] !== null) ? number_format($gscMetrics['avg_position'], 2) : '—'"
                    icon="bi-bar-chart-line-fill"
                    :muted="$gscMetrics === null"
                    meta="Agregasi berbobot impressions (tidak dijumlahkan)"
                    source="GSC API"
                />
            </div>
        </div>
    </section>

    {{-- Section B: Internal Rule-Based SEO Audit --}}
    <section aria-labelledby="heading-audit" class="mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <h2 id="heading-audit" class="h5 fw-bold mb-0">Article SEO Audit (Internal Rule Engine)</h2>
                <p class="small text-muted mb-0">
                    Sumber data: Pemeriksaan HTML berbasis aturan internal aplikasi — <strong>bukan skor resmi Google</strong> dan bukan prediksi ranking.
                </p>
            </div>
            <x-nb.badge variant="info" icon="bi-layers-fill">
                Internal Rule Engine v{{ config('seo.scoring.version') }}
            </x-nb.badge>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-12 col-sm-4">
                <x-nb.metric-card
                    label="Artikel Aktif"
                    :value="number_format($audit['total_articles'])"
                    icon="bi-file-earmark-text-fill"
                    accent="primary"
                    :meta="number_format($audit['audited_articles']).' artikel sudah pernah diaudit'"
                    source="Internal DB"
                />
            </div>
            <div class="col-12 col-sm-4">
                <x-nb.metric-card
                    label="Total Snapshot Audit"
                    :value="number_format($audit['total_audits'])"
                    icon="bi-clock-history"
                    accent="support"
                    meta="Riwayat audit bersifat immutable"
                    source="Internal DB"
                />
            </div>
            <div class="col-12 col-sm-4">
                <x-nb.metric-card
                    label="SEO Issues Terbuka"
                    :value="number_format($audit['open_issues_total'])"
                    icon="bi-exclamation-triangle-fill"
                    accent="secondary"
                    meta="Status Open & In Progress"
                    source="Rule Engine"
                />
            </div>
        </div>

        <div class="row g-3">
            <div class="col-12 col-lg-7">
                <x-nb.card title="Snapshot Audit Terbaru" subtitle="Skor SEO internal ditampilkan bersama persentase coverage">
                    <x-slot:headerActions>
                        @if ($audit['has_partial_audits'])
                            <x-nb.badge variant="warning">Ada Audit Parsial</x-nb.badge>
                        @elseif ($audit['recent_audits']->isEmpty())
                            <x-nb.badge variant="neutral" icon="bi-inbox">Empty State</x-nb.badge>
                        @else
                            <x-nb.badge variant="pass">{{ $audit['recent_audits']->count() }} Terbaru</x-nb.badge>
                        @endif
                    </x-slot:headerActions>

                    @if ($audit['recent_audits']->isEmpty())
                        <x-nb.state
                            variant="empty"
                            icon="bi-journal-check"
                            title="Belum ada artikel atau snapshot audit"
                            description="Tambahkan URL artikel WordPress pada modul Article Management (PHASE 4) lalu jalankan SEO Audit (PHASE 5–6) untuk melihat skor internal dan temuan issue di sini."
                        />
                    @else
                        <div class="d-md-none d-flex flex-column gap-2">
                            @foreach ($audit['recent_audits'] as $recentAudit)
                                @php
                                    $statusVariant = match ($recentAudit->status?->value) {
                                        'completed' => 'pass',
                                        'partial' => 'warning',
                                        'failed', 'blocked' => 'fail',
                                        default => 'info',
                                    };
                                @endphp
                                <div class="nb-mobile-card-item">
                                    <div class="d-flex align-items-start justify-content-between gap-2">
                                        <div class="nb-mobile-card-title">{{ $recentAudit->article?->title ?: 'Tanpa Judul' }}</div>
                                        <x-nb.badge :variant="$statusVariant">{{ $recentAudit->status?->label() }}</x-nb.badge>
                                    </div>
                                    <div class="nb-mobile-card-url">{{ $recentAudit->article?->normalized_url }}</div>
                                    <div class="nb-mobile-card-meta">
                                        <span>Score: <strong class="text-dark">{{ $recentAudit->seo_score !== null ? number_format($recentAudit->seo_score, 1) : '—' }}</strong></span>
                                        <span>Coverage: <strong class="text-dark">{{ number_format((float) $recentAudit->coverage_pct, 0) }}%</strong></span>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="table-responsive d-none d-md-block">
                            <table class="table nb-table">
                                <caption class="visually-hidden">Daftar snapshot audit terbaru</caption>
                                <thead>
                                    <tr>
                                        <th>Artikel</th>
                                        <th>Status</th>
                                        <th class="text-end">SEO Score</th>
                                        <th class="text-end">Coverage</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($audit['recent_audits'] as $recentAudit)
                                        @php
                                            $statusVariant = match ($recentAudit->status?->value) {
                                                'completed' => 'pass',
                                                'partial' => 'warning',
                                                'failed', 'blocked' => 'fail',
                                                default => 'info',
                                            };
                                        @endphp
                                        <tr>
                                            <td class="nb-url-cell">
                                                <div class="fw-bold nb-clamp-2">
                                                    {{ $recentAudit->article?->title ?: 'Tanpa Judul' }}
                                                </div>
                                                <div class="small text-muted text-break">
                                                    {{ $recentAudit->article?->normalized_url }}
                                                </div>
                                            </td>
                                            <td>
                                                <x-nb.badge :variant="$statusVariant">
                                                    {{ $recentAudit->status?->label() }}
                                                </x-nb.badge>
                                            </td>
                                            <td class="text-end fw-bold tabular-nums">
                                                @if ($recentAudit->seo_score !== null)
                                                    {{ number_format($recentAudit->seo_score, 1) }}
                                                    @if ($recentAudit->isProvisional())
                                                        <div class="small text-muted fw-semibold">Provisional</div>
                                                    @endif
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td class="text-end tabular-nums">
                                                {{ number_format((float) $recentAudit->coverage_pct, 0) }}%
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-nb.card>
            </div>

            <div class="col-12 col-lg-5 d-flex flex-column gap-3">
                <x-nb.card title="Ringkasan Open Issues per Severity">
                    <div class="nb-severity-pill-grid">
                        <div class="border border-2 border-dark rounded p-2 text-center bg-danger-subtle">
                            <div class="small fw-bold text-danger-emphasis">Critical</div>
                            <div class="fs-4 fw-bold">{{ $audit['open_issues_by_severity']['critical'] }}</div>
                        </div>
                        <div class="border border-2 border-dark rounded p-2 text-center bg-warning-subtle">
                            <div class="small fw-bold text-warning-emphasis">High</div>
                            <div class="fs-4 fw-bold">{{ $audit['open_issues_by_severity']['high'] }}</div>
                        </div>
                        <div class="border border-2 border-dark rounded p-2 text-center bg-info-subtle">
                            <div class="small fw-bold text-info-emphasis">Medium</div>
                            <div class="fs-4 fw-bold">{{ $audit['open_issues_by_severity']['medium'] }}</div>
                        </div>
                        <div class="border border-2 border-dark rounded p-2 text-center bg-light">
                            <div class="small fw-bold text-secondary">Low</div>
                            <div class="fs-4 fw-bold">{{ $audit['open_issues_by_severity']['low'] }}</div>
                        </div>
                    </div>
                </x-nb.card>

                <x-nb.card title="Status Konfigurasi Sistem" :accent="true">
                    <dl class="row mb-0 small g-2">
                        <dt class="col-5 text-muted">Pengguna Aktif</dt>
                        <dd class="col-7 fw-bold mb-0">{{ $user->name }}</dd>

                        <dt class="col-5 text-muted">Role Akses</dt>
                        <dd class="col-7 mb-0">
                            <x-nb.badge variant="primary" icon="bi-shield-check">
                                {{ $user->role?->label() }}
                            </x-nb.badge>
                        </dd>

                        <dt class="col-5 text-muted">Perusahaan</dt>
                        <dd class="col-7 mb-0">
                            {{ $system['company_name'] !== '' ? $system['company_name'] : 'Belum dikonfigurasi (placeholder)' }}
                        </dd>

                        <dt class="col-5 text-muted">Allowlist Domain</dt>
                        <dd class="col-7 mb-0">
                            @if (count($system['allowed_hosts']) > 0)
                                {{ implode(', ', $system['allowed_hosts']) }}
                            @else
                                <x-nb.badge variant="warning">Belum dikonfigurasi</x-nb.badge>
                            @endif
                        </dd>

                        <dt class="col-5 text-muted">OAuth GSC Env</dt>
                        <dd class="col-7 mb-0">
                            @if ($system['gsc_env_configured'])
                                <x-nb.badge variant="pass">Tersedia di .env</x-nb.badge>
                            @else
                                <x-nb.badge variant="neutral" icon="bi-key">Pending kredensial</x-nb.badge>
                            @endif
                        </dd>

                        <dt class="col-5 text-muted">Zona Waktu UI</dt>
                        <dd class="col-7 fw-semibold mb-0">{{ $system['timezone'] }}</dd>
                    </dl>
                </x-nb.card>
            </div>
        </div>
    </section>
@endsection
