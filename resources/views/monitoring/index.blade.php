@extends('layouts.app')

@section('title', 'System Health & Monitoring')
@section('breadcrumb', 'SEO TRACKER / System Health')
@section('page_title', 'System Health & Monitoring')

@php
    $isAdmin = $user?->isAdmin() ?? false;
    $tz = (string) config('app.timezone', 'Asia/Jakarta');
    $checkedAtFormatted = $health['checked_at']->timezone($tz)->format('d M Y, H:i:s').' '.$tz;
    $google = $health['google'];
    $wordpress = $health['wordpress'];
    $database = $health['database'];
    $queue = $health['queue'];
    $syncAudit = $health['sync_audit'];
    $app = $health['app'];
    $overall = $health['overall'];
@endphp

@section('content')
    <x-nb.page-header
        title="System Health & Status Integrasi"
        description="Pantau kondisi aplikasi, koneksi Google Search Console, WordPress, database, dan antrean proses latar belakang secara real-time."
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge :variant="$overall['variant']">
                {{ $overall['status'] }}
            </x-nb.badge>
        </x-slot:badges>

        <x-slot:meta>
            <span class="small text-muted">
                <i class="bi bi-clock me-1" aria-hidden="true"></i>
                Terakhir diperiksa: <strong class="text-dark">{{ $checkedAtFormatted }}</strong>
            </span>
        </x-slot:meta>

        <x-slot:actions>
            <x-nb.button :href="route('monitoring.index')" size="sm" icon="bi-arrow-clockwise">
                Muat Ulang Status
            </x-nb.button>
            @if ($isAdmin)
                <x-nb.button :href="route('google.connection.show')" size="sm" variant="primary" icon="bi-google">
                    Kelola Koneksi Google
                </x-nb.button>
            @else
                <x-nb.button :href="route('performance.index')" size="sm" variant="primary" icon="bi-graph-up-arrow">
                    GSC Performance
                </x-nb.button>
            @endif
        </x-slot:actions>
    </x-nb.page-header>

    {{-- Priority 1: Google Connection Monitoring Card --}}
    <x-nb.card title="Monitoring Koneksi Google Search Console" :accent="$google['needs_reauth'] || $google['status'] === 'Error'" class="mb-4">
        <x-slot:headerActions>
            <x-nb.badge :variant="$google['variant']">
                {{ $google['status'] }}
            </x-nb.badge>
        </x-slot:headerActions>

        @if ($google['needs_reauth'])
            <x-nb.alert variant="fail" title="Autentikasi Ulang Diperlukan" class="mb-3">
                {{ $google['friendly_error'] }}
            </x-nb.alert>
        @elseif ($google['friendly_error'])
            <x-nb.alert variant="warning" title="Kendala Sinkronisasi Google" class="mb-3">
                {{ $google['friendly_error'] }}
            </x-nb.alert>
        @endif

        <div class="row g-3">
            <div class="col-12 col-md-6">
                <dl class="nb-kv-list">
                    <div class="nb-kv-row">
                        <dt>Status Koneksi</dt>
                        <dd class="fw-bold">{{ $google['is_connected'] ? 'Terhubung' : 'Belum Terhubung' }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Autentikasi</dt>
                        <dd>{{ $google['auth_status'] }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Status Token</dt>
                        <dd>{{ $google['token_status'] }}</dd>
                    </div>
                </dl>
            </div>

            <div class="col-12 col-md-6">
                <dl class="nb-kv-list">
                    <div class="nb-kv-row">
                        <dt>Properti Aktif</dt>
                        <dd class="fw-semibold">{{ $google['property_url'] ?: 'Belum dipilih' }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Sinkronisasi Terakhir</dt>
                        <dd>
                            @if ($google['last_sync_at'])
                                {{ $google['last_sync_at']->timezone($tz)->format('d M Y H:i') }}
                                @if ($google['last_sync_status'])
                                    <span class="text-muted">({{ $google['last_sync_status'] }})</span>
                                @endif
                            @else
                                <span class="text-muted">Belum pernah sinkronisasi</span>
                            @endif
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Ringkasan</dt>
                        <dd>{{ $google['summary'] }}</dd>
                    </div>
                </dl>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top border-dark">
            @if ($isAdmin)
                <x-nb.button
                    :href="route('google.connection.show')"
                    size="sm"
                    :variant="($google['needs_reauth'] || ! $google['is_connected']) ? 'primary' : 'default'"
                    icon="bi-google"
                >
                    {{ $google['needs_reauth'] ? 'Hubungkan Ulang Google' : ($google['is_connected'] ? 'Buka Pengaturan Koneksi Google' : 'Hubungkan Akun Google') }}
                </x-nb.button>
            @else
                <span class="small text-muted align-self-center">
                    @if ($google['needs_reauth'] || ! $google['is_connected'])
                        Hubungi Administrator apabila koneksi Google Search Console perlu dihubungkan ulang.
                    @else
                        Koneksi Google dikelola secara terpusat oleh Administrator.
                    @endif
                </span>
            @endif
            <x-nb.button :href="route('performance.index')" size="sm" icon="bi-graph-up-arrow">
                Lihat Performa GSC
            </x-nb.button>
        </div>
    </x-nb.card>

    {{-- Priority 2: System Components Health Grid --}}
    <section aria-labelledby="heading-components" class="mb-4">
        <h2 id="heading-components" class="h5 fw-bold mb-3">Status Komponen Sistem</h2>

        <div class="row g-3">
            {{-- Application --}}
            <div class="col-12 col-md-6 col-xl-4">
                <x-nb.card title="Aplikasi" class="h-100">
                    <x-slot:headerActions>
                        <x-nb.badge :variant="$app['variant']">
                            {{ $app['status'] }}
                        </x-nb.badge>
                    </x-slot:headerActions>
                    <p class="small mb-2 fw-semibold">{{ $app['summary'] }}</p>
                    <div class="small text-muted">
                        Env: <strong class="text-dark">{{ $app['environment'] }}</strong> &middot;
                        PHP <strong class="text-dark">{{ $app['php_version'] }}</strong><br>
                        Zona waktu: <strong class="text-dark">{{ $app['timezone'] }}</strong>
                    </div>
                </x-nb.card>
            </div>

            {{-- Database --}}
            <div class="col-12 col-md-6 col-xl-4">
                <x-nb.card title="Database" class="h-100">
                    <x-slot:headerActions>
                        <x-nb.badge :variant="$database['variant']">
                            {{ $database['status'] }}
                        </x-nb.badge>
                    </x-slot:headerActions>
                    <p class="small mb-2 fw-semibold">{{ $database['summary'] }}</p>
                    @if ($database['error_message'])
                        <div class="small text-danger fw-semibold">{{ $database['error_message'] }}</div>
                    @else
                        <div class="small text-muted">
                            Driver: <strong class="text-dark">{{ strtoupper($database['driver']) }}</strong>
                            @if ($database['latency_ms'] !== null)
                                &middot; Latensi cek: <strong class="text-dark">{{ $database['latency_ms'] }} ms</strong>
                            @endif
                        </div>
                    @endif
                </x-nb.card>
            </div>

            {{-- WordPress API --}}
            <div class="col-12 col-md-12 col-xl-4">
                <x-nb.card title="WordPress & Yoast API" class="h-100">
                    <x-slot:headerActions>
                        <x-nb.badge :variant="$wordpress['variant']">
                            {{ $wordpress['status'] }}
                        </x-nb.badge>
                    </x-slot:headerActions>
                    <p class="small mb-2 fw-semibold">{{ $wordpress['summary'] }}</p>
                    <div class="small text-muted">
                        Host: <strong class="text-dark text-break">{{ count($wordpress['allowed_hosts']) > 0 ? implode(', ', $wordpress['allowed_hosts']) : 'Belum diatur' }}</strong><br>
                        Auth REST API: <strong class="text-dark">{{ $wordpress['rest_auth_configured'] ? 'Terkonfigurasi' : 'Publik (tanpa auth)' }}</strong>
                        @if ($wordpress['last_yoast_sync_at'])
                            <br>Sync Yoast terakhir: <strong class="text-dark">{{ $wordpress['last_yoast_sync_at']->timezone($tz)->format('d M Y H:i') }}</strong>
                        @endif
                    </div>
                </x-nb.card>
            </div>

            {{-- Queue & Background Jobs --}}
            <div class="col-12 col-md-6 col-xl-6">
                <x-nb.card title="Antrean & Proses Latar Belakang" class="h-100">
                    <x-slot:headerActions>
                        <x-nb.badge :variant="$queue['variant']">
                            {{ $queue['status'] }}
                        </x-nb.badge>
                    </x-slot:headerActions>
                    <p class="small mb-2 fw-semibold">{{ $queue['summary'] }}</p>
                    <div class="d-flex flex-wrap gap-2 small">
                        <span class="nb-subtle-label">Driver: {{ $queue['driver'] }}</span>
                        <span class="nb-subtle-label">Pending: {{ number_format($queue['pending_jobs']) }}</span>
                        <span class="nb-subtle-label">Failed: {{ number_format($queue['failed_jobs']) }}</span>
                        <span class="nb-subtle-label">Audit Aktif: {{ number_format($queue['running_audits']) }}</span>
                        <span class="nb-subtle-label">Sync GSC Aktif: {{ number_format($queue['running_syncs']) }}</span>
                    </div>
                    @if ($isAdmin)
                        <div class="mt-3">
                            <x-nb.button :href="route('operations.index')" size="sm" icon="bi-activity">
                                Buka Operations Monitor
                            </x-nb.button>
                        </div>
                    @endif
                </x-nb.card>
            </div>

            {{-- Data Sync & SEO Audit Summary --}}
            <div class="col-12 col-md-6 col-xl-6">
                <x-nb.card title="Ringkasan Data & Audit SEO" class="h-100">
                    <x-slot:headerActions>
                        <x-nb.badge :variant="$syncAudit['variant']">
                            {{ $syncAudit['status'] }}
                        </x-nb.badge>
                    </x-slot:headerActions>
                    <p class="small mb-2 fw-semibold">{{ $syncAudit['summary'] }}</p>
                    <div class="d-flex flex-wrap gap-2 small mb-2">
                        <span class="nb-subtle-label">Artikel Aktif: {{ number_format($syncAudit['articles_count']) }}</span>
                        <span class="nb-subtle-label">SEO Issues Terbuka: {{ number_format($syncAudit['open_issues_count']) }}</span>
                        <span class="nb-subtle-label">Critical/High: {{ number_format($syncAudit['critical_high_issues_count']) }}</span>
                    </div>
                    <div class="small text-muted">
                        Audit terakhir:
                        @if ($syncAudit['latest_audit'])
                            <strong class="text-dark">{{ $syncAudit['latest_audit']->status?->label() }}</strong>
                            ({{ ($syncAudit['latest_audit']->completed_at ?? $syncAudit['latest_audit']->created_at)?->timezone($tz)->format('d M Y H:i') }})
                        @else
                            <span>Belum ada audit</span>
                        @endif
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <x-nb.button :href="route('seo-issues.index')" size="sm" icon="bi-exclamation-triangle">
                            Lihat SEO Issues
                        </x-nb.button>
                        <x-nb.button :href="route('audits.index')" size="sm" icon="bi-search">
                            Buka SEO Checker
                        </x-nb.button>
                    </div>
                </x-nb.card>
            </div>
        </div>
    </section>
@endsection
