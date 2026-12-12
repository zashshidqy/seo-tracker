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
    <x-nb.page-header
        title="Ringkasan Kondisi SEO &amp; Performa Pencarian"
        description="Pantau performa Google Search Console, skor audit SEO artikel internal, isu prioritas, dan status integrasi dalam satu tampilan terpisah sesuai sumber datanya."
        :accent="true"
    >
        <x-slot:actions>
            <x-nb.button :href="route('articles.index')" size="sm" icon="bi-file-earmark-text">
                Article Management
            </x-nb.button>
            <x-nb.button :href="route('keywords.index')" size="sm" icon="bi-binoculars-fill">
                Keyword Monitor
            </x-nb.button>
            <x-nb.button :href="route('serp-ranking.index')" size="sm" variant="primary" icon="bi-trophy-fill">
                SERP Ranking
            </x-nb.button>
        </x-slot:actions>
    </x-nb.page-header>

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
                {{ $gsc['last_sync_run']?->error_message ?: 'Periksa koneksi Google OAuth atau izin properti GSC.' }}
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
                        <div class="table-responsive">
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
                                            <td>
                                                <div class="fw-bold text-truncate" style="max-width: 260px;">
                                                    {{ $recentAudit->article?->title ?: 'Tanpa Judul' }}
                                                </div>
                                                <div class="small text-muted text-truncate" style="max-width: 260px;">
                                                    {{ $recentAudit->article?->normalized_url }}
                                                </div>
                                            </td>
                                            <td>
                                                <x-nb.badge :variant="$statusVariant">
                                                    {{ $recentAudit->status?->label() }}
                                                </x-nb.badge>
                                            </td>
                                            <td class="text-end fw-bold">
                                                @if ($recentAudit->seo_score !== null)
                                                    {{ number_format($recentAudit->seo_score, 1) }}
                                                    @if ($recentAudit->isProvisional())
                                                        <div class="small text-muted fw-semibold">Provisional</div>
                                                    @endif
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td class="text-end">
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

                <x-nb.card title="SERP Ranking (Observasi Manual — Terpisah)">
                    <div class="small text-muted mb-2">
                        Sumber: <strong>Hasil Observasi Manual</strong> (Rp0, tidak menggunakan GSC Average Position).
                    </div>
                    <dl class="row mb-2 small g-2">
                        <dt class="col-6 text-muted">Keyword Aktif</dt>
                        <dd class="col-6 fw-bold mb-0">{{ number_format($serp['active_keywords'] ?? 0) }}</dd>

                        <dt class="col-6 text-muted">Total Observasi</dt>
                        <dd class="col-6 fw-bold mb-0">{{ number_format($serp['total_observations'] ?? 0) }}</dd>

                        <dt class="col-6 text-muted">Terakhir Desktop</dt>
                        <dd class="col-6 mb-0">{{ ! empty($serp['desktop_last_checked']) ? \Carbon\CarbonImmutable::parse($serp['desktop_last_checked'])->timezone(config('app.timezone'))->format('d M Y H:i') : 'Belum pernah' }}</dd>

                        <dt class="col-6 text-muted">Terakhir Mobile</dt>
                        <dd class="col-6 mb-0">{{ ! empty($serp['mobile_last_checked']) ? \Carbon\CarbonImmutable::parse($serp['mobile_last_checked'])->timezone(config('app.timezone'))->format('d M Y H:i') : 'Belum pernah' }}</dd>
                    </dl>
                    <x-nb.button :href="route('serp-ranking.index')" size="sm" icon="bi-trophy-fill">
                        Buka SERP Ranking
                    </x-nb.button>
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
