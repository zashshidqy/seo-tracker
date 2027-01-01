@extends('layouts.app')

@section('title', 'Dashboard')
@section('breadcrumb', 'SEO TRACKER / Dashboard')
@section('page_title', 'Dashboard')

@php
    $isMasterAdmin = $user?->isMasterAdmin() ?? false;
    $isAdmin = $isMasterAdmin;
    $tz = (string) config('app.timezone', 'Asia/Jakarta');
    $checkedAtFormatted = $health['checked_at']->timezone($tz)->format('d M Y, H:i').' '.$tz;
    $healthOverall = $health['overall'];
    $healthGoogle = $health['google'];
    $healthWordPress = $health['wordpress'];
    $healthQueue = $health['queue'];
    $healthDb = $health['database'];

    $gscState = $gsc['state'];
    $gscMetrics = $gsc['metrics'];

    $gscBadgeMeta = match ($gscState) {
        'available' => ['variant' => 'pass', 'icon' => 'bi-check-circle-fill', 'text' => 'Data GSC Tersedia'],
        'partial' => ['variant' => 'warning', 'icon' => 'bi-exclamation-triangle-fill', 'text' => 'Sync Parsial'],
        'syncing' => ['variant' => 'info', 'icon' => 'bi-arrow-repeat', 'text' => 'Sync Berjalan'],
        'sync_failed' => ['variant' => 'fail', 'icon' => 'bi-x-circle-fill', 'text' => 'Sync Gagal'],
        'empty' => ['variant' => 'info', 'icon' => 'bi-inbox', 'text' => 'Row Kosong'],
        'never_synced' => ['variant' => 'warning', 'icon' => 'bi-clock-history', 'text' => 'Belum Pernah Sync'],
        default => ['variant' => 'neutral', 'icon' => 'bi-plug', 'text' => 'Belum Terhubung'],
    };

    $gscUnavailableNote = match ($gscState) {
        'never_synced' => 'Properti terhubung, belum pernah sinkronisasi',
        'syncing' => 'Sinkronisasi GSC sedang berjalan',
        'sync_failed' => 'Sinkronisasi terakhir gagal (lihat log sync)',
        'empty' => 'API berhasil, belum ada baris performa pada periode ini',
        default => 'Hubungkan Google Search Console untuk melihat data',
    };
@endphp

@section('content')
    <x-nb.page-header
        title="Dashboard"
        :description="! empty($activeWebsite) ? 'Ringkasan kesehatan SEO, isu prioritas, dan performa pencarian untuk '.$activeWebsite->name.' ('.$activeWebsite->domain.').' : 'Ringkasan kesehatan SEO, isu prioritas, dan performa pencarian workspace Anda.'"
    >
        <x-slot:badges>
            <x-nb.badge :variant="$gscBadgeMeta['variant']" :icon="$gscBadgeMeta['icon']">
                {{ $gscBadgeMeta['text'] }}
            </x-nb.badge>
            @if ($isMasterAdmin)
                <x-nb.badge :variant="$healthOverall['variant']">
                    {{ $healthOverall['status'] }}
                </x-nb.badge>
            @endif
        </x-slot:badges>

        <x-slot:actions>
            @if ($isMasterAdmin)
                <x-nb.button :href="route('monitoring.index')" size="sm" icon="bi-heart-pulse">
                    System Health
                </x-nb.button>
            @endif
            <x-nb.button :href="route('seo-analysis.index')" size="sm" icon="bi-speedometer2">
                SEO Overview
            </x-nb.button>
            <x-nb.button :href="route('articles.index')" size="sm" icon="bi-file-earmark-text">
                Pages &amp; Content
            </x-nb.button>
            @if ($gscState === 'disconnected' && ($isActiveCompanyAdmin ?? false) && ! empty($activeWebsite))
                <x-nb.button :href="route('websites.show', ['website' => $activeWebsite, 'step' => 3])" size="sm" variant="primary" icon="bi-google">
                    Hubungkan GSC
                </x-nb.button>
            @else
                <x-nb.button :href="route('performance.index')" size="sm" variant="primary" icon="bi-graph-up-arrow">
                    Search Performance
                </x-nb.button>
            @endif
        </x-slot:actions>
    </x-nb.page-header>

    {{-- Top Above-the-Fold Executive KPI Strip (Always visible immediately on desktop & mobile) --}}
    @php
        $avgScore = $audit['average_score'] ?? null;
        $criticalIssues = (int) ($audit['open_issues_by_severity']['critical'] ?? 0);
    @endphp
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="Artikel Aktif"
                :value="number_format($audit['total_articles'])"
                icon="bi-file-earmark-text"
                :source="number_format($audit['audited_articles']).' sudah diaudit'"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="Rata-rata Skor SEO"
                :value="$avgScore !== null ? number_format((float) $avgScore, 1) : '—'"
                icon="bi-speedometer2"
                :accent="$avgScore !== null ? 'primary' : 'none'"
                :source="$avgScore !== null ? 'Audit HTML deterministik' : 'Belum ada audit selesai'"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="SEO Issues Terbuka"
                :value="number_format($audit['open_issues_total'])"
                icon="bi-exclamation-triangle"
                :source="$criticalIssues > 0 ? number_format($criticalIssues).' kritikal perlu perhatian' : 'Prioritas audit terkini'"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="GSC Clicks"
                :value="$gscMetrics ? number_format($gscMetrics['clicks']) : '—'"
                icon="bi-cursor-fill"
                :muted="$gscMetrics === null"
                :source="$gscMetrics ? number_format($gscMetrics['impressions']).' impressions' : 'GSC belum terhubung'"
            />
        </div>
    </div>

    @if ($healthGoogle['needs_reauth'])
        <x-nb.alert variant="fail" title="Koneksi Google Perlu Autentikasi Ulang" class="mb-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <span>{{ $healthGoogle['friendly_error'] }}</span>
                @if (! empty($activeWebsite) && ($isActiveCompanyAdmin ?? $isMasterAdmin))
                    <x-nb.button :href="route('websites.show', ['website' => $activeWebsite, 'step' => 3])" size="sm" variant="primary" icon="bi-google">
                        Hubungkan Ulang
                    </x-nb.button>
                @elseif ($isMasterAdmin)
                    <x-nb.button :href="route('google.connection.show')" size="sm" variant="primary" icon="bi-google">
                        Hubungkan Ulang
                    </x-nb.button>
                @endif
            </div>
        </x-nb.alert>
    @endif

    @if (! empty($actionItems))
        <section aria-labelledby="heading-action-items" class="mb-4">
            <x-nb.card title="Yang Perlu Dilakukan" subtitle="Tindakan prioritas berdasarkan kondisi website, koneksi GSC, dan hasil audit terbaru.">
                <div class="d-flex flex-column gap-2">
                    @foreach ($actionItems as $item)
                        <div class="saas-action-item">
                            <div class="d-flex align-items-start gap-3 min-w-0">
                                <span class="saas-action-icon {{ $item['priority'] === 'high' ? 'is-high' : '' }}" aria-hidden="true">
                                    <i class="bi {{ $item['icon'] }}"></i>
                                </span>
                                <div class="min-w-0">
                                    <div class="fw-bold small">{{ $item['title'] }}</div>
                                    <div class="small text-muted">{{ $item['description'] }}</div>
                                </div>
                            </div>
                            <a href="{{ $item['cta_url'] }}" class="btn-nb btn-nb-sm {{ $item['priority'] === 'high' ? 'btn-nb-primary' : '' }} flex-shrink-0">
                                <span>{{ $item['cta_label'] }}</span>
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            </a>
                        </div>
                    @endforeach
                </div>
            </x-nb.card>
        </section>
    @endif

    {{-- Section 0: Platform/Infrastructure Health Strip — STRICTLY Master Admin ONLY (Customers never see DB/Queue internals!) --}}
    @if ($isMasterAdmin)
    <section aria-labelledby="heading-monitoring-overview" class="mb-4">
        <div class="nb-section-header">
            <div class="nb-section-heading">
                <h2 id="heading-monitoring-overview" class="nb-section-title">
                    <i class="bi bi-heart-pulse-fill" aria-hidden="true"></i>
                    <span>Monitoring Kondisi Sistem</span>
                </h2>
                <p class="nb-section-desc">
                    Status langsung layanan aplikasi, koneksi Google Search Console, WordPress, dan antrean proses latar belakang (Diperiksa: {{ $checkedAtFormatted }}).
                </p>
            </div>
            <div class="nb-section-meta">
                <x-nb.badge :variant="$healthOverall['variant']">
                    {{ $healthOverall['status'] }}
                </x-nb.badge>
                <a href="{{ route('monitoring.index') }}" class="small fw-bold text-decoration-underline">
                    Detail Monitoring
                </a>
            </div>
        </div>

        <div class="nb-health-strip">
            <div class="nb-health-tile nb-health-tile-{{ $healthDb['dot'] }}">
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

            <div class="nb-health-tile nb-health-tile-{{ $healthGoogle['dot'] }}">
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

            <div class="nb-health-tile nb-health-tile-{{ $healthWordPress['dot'] }}">
                <div class="nb-health-tile-head">
                    <span class="nb-health-tile-label">
                        <i class="bi bi-wordpress" aria-hidden="true"></i>
                        WordPress &amp; Yoast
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

            <div class="nb-health-tile nb-health-tile-{{ $healthQueue['dot'] }}">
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
    @endif

    {{-- Section A: Google Search Console Performance (Terpisah tegas dari Internal SEO Audit) --}}
    <section aria-labelledby="heading-gsc" class="mb-4">
        <div class="nb-section-header">
            <div class="nb-section-heading">
                <h2 id="heading-gsc" class="nb-section-title">
                    <i class="bi bi-graph-up-arrow" aria-hidden="true"></i>
                    <span>Google Search Console Performance</span>
                </h2>
                <p class="nb-section-desc">
                    Sumber data: Google Search Console API (read-only).
                    @if ($gsc['property_url'])
                        Properti aktif: <strong class="text-dark text-break">{{ $gsc['property_url'] }}</strong>.
                    @else
                        Metrik hanya tampil setelah OAuth dan sinkronisasi aktif.
                    @endif
                </p>
            </div>
            <div class="nb-section-meta">
                <x-nb.badge :variant="$gscBadgeMeta['variant']" :icon="$gscBadgeMeta['icon']">
                    {{ $gscBadgeMeta['text'] }}
                </x-nb.badge>
            </div>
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
            <div class="col-6 col-xl-3">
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
            <div class="col-6 col-xl-3">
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
            <div class="col-6 col-xl-3">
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
            <div class="col-6 col-xl-3">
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
        <div class="nb-section-header">
            <div class="nb-section-heading">
                <h2 id="heading-audit" class="nb-section-title">
                    <i class="bi bi-layers-fill" aria-hidden="true"></i>
                    <span>Article SEO Audit (Internal Rule Engine)</span>
                </h2>
                <p class="nb-section-desc">
                    Sumber data: Pemeriksaan HTML berbasis aturan internal aplikasi — <strong>bukan skor resmi Google</strong> dan bukan prediksi ranking.
                </p>
            </div>
            <div class="nb-section-meta">
                <x-nb.badge variant="info" icon="bi-layers-fill">
                    Internal Rule Engine v{{ config('seo.scoring.version') }}
                </x-nb.badge>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-6 col-md-4">
                <x-nb.metric-card
                    label="Artikel Aktif"
                    :value="number_format($audit['total_articles'])"
                    icon="bi-file-earmark-text-fill"
                    accent="primary"
                    :meta="number_format($audit['audited_articles']).' artikel sudah pernah diaudit'"
                    source="Internal DB"
                />
            </div>
            <div class="col-6 col-md-4">
                <x-nb.metric-card
                    label="Total Snapshot Audit"
                    :value="number_format($audit['total_audits'])"
                    icon="bi-clock-history"
                    accent="support"
                    meta="Riwayat audit bersifat immutable"
                    source="Internal DB"
                />
            </div>
            <div class="col-12 col-md-4">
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

        <div class="row g-3 align-items-stretch">
            <div class="col-12 col-xl-7">
                <x-nb.card title="Snapshot Audit Terbaru" subtitle="Skor SEO internal ditampilkan bersama persentase coverage" class="h-100">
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
                            description="Tambahkan URL artikel WordPress pada modul Article Management lalu jalankan SEO Audit untuk melihat skor internal dan temuan issue di sini."
                        />
                    @else
                        <div class="d-md-none d-flex flex-column gap-3">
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
                                    <div class="nb-card-item-head">
                                        <a href="{{ route('audits.show', $recentAudit) }}" class="nb-mobile-card-title text-decoration-none">
                                            {{ $recentAudit->article?->title ?: 'Tanpa Judul' }}
                                        </a>
                                        <x-nb.badge :variant="$statusVariant">{{ $recentAudit->status?->label() }}</x-nb.badge>
                                    </div>

                                    @if ($recentAudit->article?->normalized_url)
                                        <div class="nb-mobile-card-url">
                                            <a
                                                href="{{ $recentAudit->article->normalized_url }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="nb-url-link"
                                            >
                                                <i class="bi bi-link-45deg me-1" aria-hidden="true"></i>{{ $recentAudit->article->normalized_url }}
                                            </a>
                                        </div>
                                    @endif

                                    <div class="nb-mobile-metric-grid">
                                        <div class="nb-mobile-metric-cell">
                                            <div class="nb-mobile-metric-label">SEO Score</div>
                                            <div class="nb-mobile-metric-value">
                                                {{ $recentAudit->seo_score !== null ? number_format($recentAudit->seo_score, 1) : '—' }}
                                            </div>
                                            @if ($recentAudit->isProvisional())
                                                <div class="nb-mobile-metric-sub">Provisional</div>
                                            @endif
                                        </div>
                                        <div class="nb-mobile-metric-cell">
                                            <div class="nb-mobile-metric-label">Coverage</div>
                                            <div class="nb-mobile-metric-value">
                                                {{ number_format((float) $recentAudit->coverage_pct, 0) }}%
                                            </div>
                                            <div class="nb-mobile-metric-sub">{{ $recentAudit->created_at?->format('d M Y') }}</div>
                                        </div>
                                    </div>

                                    <div class="nb-mobile-card-actions">
                                        <a href="{{ route('audits.show', $recentAudit) }}" class="btn-nb btn-nb-sm">
                                            <i class="bi bi-eye" aria-hidden="true"></i>
                                            Detail Audit
                                        </a>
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
                                        <th class="text-end">Aksi</th>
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
                                                <a href="{{ route('audits.show', $recentAudit) }}" class="fw-bold nb-clamp-2 text-decoration-none text-dark">
                                                    {{ $recentAudit->article?->title ?: 'Tanpa Judul' }}
                                                </a>
                                                @if ($recentAudit->article?->normalized_url)
                                                    <div class="small mt-1">
                                                        <a
                                                            href="{{ $recentAudit->article->normalized_url }}"
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            class="nb-url-link"
                                                        >
                                                            {{ $recentAudit->article->normalized_url }}
                                                        </a>
                                                    </div>
                                                @endif
                                            </td>
                                            <td class="text-nowrap">
                                                <x-nb.badge :variant="$statusVariant">
                                                    {{ $recentAudit->status?->label() }}
                                                </x-nb.badge>
                                            </td>
                                            <td class="text-end fw-bold tabular-nums text-nowrap">
                                                @if ($recentAudit->seo_score !== null)
                                                    <span class="fs-6">{{ number_format($recentAudit->seo_score, 1) }}</span>
                                                    @if ($recentAudit->isProvisional())
                                                        <div class="small text-muted fw-semibold">Provisional</div>
                                                    @endif
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td class="text-end tabular-nums fw-semibold text-nowrap">
                                                {{ number_format((float) $recentAudit->coverage_pct, 0) }}%
                                            </td>
                                            <td class="text-end text-nowrap">
                                                <a href="{{ route('audits.show', $recentAudit) }}" class="btn-nb btn-nb-sm">
                                                    Detail
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-nb.card>
            </div>

            <div class="col-12 col-xl-5 d-flex flex-column gap-3">
                <x-nb.card title="Ringkasan Open Issues per Severity">
                    <x-slot:headerActions>
                        <a href="{{ route('seo-issues.index') }}" class="small fw-bold text-decoration-underline">
                            Lihat Semua
                        </a>
                    </x-slot:headerActions>
                    <div class="nb-severity-pill-grid">
                        <div class="nb-severity-tile nb-severity-critical">
                            <span class="nb-severity-tile-label">Critical</span>
                            <span class="nb-severity-tile-count">{{ $audit['open_issues_by_severity']['critical'] }}</span>
                        </div>
                        <div class="nb-severity-tile nb-severity-high">
                            <span class="nb-severity-tile-label">High</span>
                            <span class="nb-severity-tile-count">{{ $audit['open_issues_by_severity']['high'] }}</span>
                        </div>
                        <div class="nb-severity-tile nb-severity-medium">
                            <span class="nb-severity-tile-label">Medium</span>
                            <span class="nb-severity-tile-count">{{ $audit['open_issues_by_severity']['medium'] }}</span>
                        </div>
                        <div class="nb-severity-tile nb-severity-low">
                            <span class="nb-severity-tile-label">Low</span>
                            <span class="nb-severity-tile-count">{{ $audit['open_issues_by_severity']['low'] }}</span>
                        </div>
                    </div>
                </x-nb.card>

                @if ($isAdmin)
                    <x-nb.card title="Status Konfigurasi Sistem" :accent="true" class="flex-grow-1">
                        <dl class="nb-kv-list">
                            <div class="nb-kv-row">
                                <dt>Pengguna Aktif</dt>
                                <dd class="fw-bold">{{ $user->name }}</dd>
                            </div>
                            <div class="nb-kv-row">
                                <dt>Role Akses</dt>
                                <dd>
                                    <x-nb.badge variant="primary" icon="bi-shield-check">
                                        {{ $user->role?->label() }}
                                    </x-nb.badge>
                                </dd>
                            </div>
                            <div class="nb-kv-row">
                                <dt>Perusahaan</dt>
                                <dd>{{ $system['company_name'] !== '' ? $system['company_name'] : 'Belum dikonfigurasi (placeholder)' }}</dd>
                            </div>
                            <div class="nb-kv-row">
                                <dt>Allowlist Domain</dt>
                                <dd>
                                    @if (count($system['allowed_hosts']) > 0)
                                        {{ implode(', ', $system['allowed_hosts']) }}
                                    @else
                                        <x-nb.badge variant="warning">Belum dikonfigurasi</x-nb.badge>
                                    @endif
                                </dd>
                            </div>
                            <div class="nb-kv-row">
                                <dt>OAuth GSC Env</dt>
                                <dd>
                                    @if ($system['gsc_env_configured'])
                                        <x-nb.badge variant="pass">Tersedia di .env</x-nb.badge>
                                    @else
                                        <x-nb.badge variant="neutral" icon="bi-key">Pending kredensial</x-nb.badge>
                                    @endif
                                </dd>
                            </div>
                            <div class="nb-kv-row">
                                <dt>Zona Waktu UI</dt>
                                <dd class="fw-semibold">{{ $system['timezone'] }}</dd>
                            </div>
                        </dl>
                    </x-nb.card>
                @else
                    <x-nb.card title="Ringkasan Ranking & Aksi Cepat" :accent="true" class="flex-grow-1">
                        @if ($rankingOverview !== null)
                            <dl class="nb-kv-list mb-3">
                                <div class="nb-kv-row">
                                    <dt>Keyword Dipantau</dt>
                                    <dd class="fw-bold">{{ number_format($rankingOverview['total_keywords']) }} keyword</dd>
                                </div>
                                <div class="nb-kv-row">
                                    <dt>Artikel Ditemukan (Desktop)</dt>
                                    <dd class="fw-bold">{{ number_format($rankingOverview['desktop_found']) }}</dd>
                                </div>
                                <div class="nb-kv-row">
                                    <dt>Artikel Ditemukan (Mobile)</dt>
                                    <dd class="fw-bold">{{ number_format($rankingOverview['mobile_found']) }}</dd>
                                </div>
                                <div class="nb-kv-row">
                                    <dt>Pemeriksaan Terakhir</dt>
                                    <dd>
                                        {{ $rankingOverview['latest_checked_at'] ? $rankingOverview['latest_checked_at']->timezone($tz)->format('d M Y, H:i') : 'Belum pernah' }}
                                    </dd>
                                </div>
                            </dl>
                        @endif

                        <div class="d-flex flex-wrap gap-2">
                            @if ($rankingOverview !== null)
                                <x-nb.button :href="route('ranking-monitor.index')" size="sm" variant="primary" icon="bi-bar-chart-steps">
                                    Cek Ranking Artikel
                                </x-nb.button>
                            @endif
                            <x-nb.button :href="route('articles.index')" size="sm" icon="bi-file-earmark-text">
                                Daftar Artikel
                            </x-nb.button>
                            <x-nb.button :href="route('reports.index')" size="sm" icon="bi-file-earmark-bar-graph">
                                Buka Reports
                            </x-nb.button>
                        </div>
                    </x-nb.card>
                @endif
            </div>
        </div>
    </section>
@endsection
