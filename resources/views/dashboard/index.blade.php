@extends('layouts.app')

@section('title', 'Dashboard')
@section('breadcrumb', 'SEO TRACKER / Monitoring / Dashboard')
@section('page_title', 'Dashboard')

@section('content')
    {{-- Section A: Google Search Console Performance (Dipisahkan dari SEO Audit) --}}
    <section aria-labelledby="heading-gsc" class="mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <h2 id="heading-gsc" class="h5 fw-bold mb-0">Google Search Console Performance</h2>
                <p class="small text-muted mb-0">
                    Sumber data: Google Search Console API (read-only). Metrik hanya tampil setelah OAuth dan sinkronisasi aktif.
                </p>
            </div>
            <span class="nb-badge nb-badge-neutral">
                <i class="bi bi-plug" aria-hidden="true"></i>
                Status: Belum Terhubung
            </span>
        </div>

        <div class="row g-3">
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="nb-metric-card">
                    <div class="nb-metric-label">
                        <span>Clicks</span>
                        <i class="bi bi-cursor-fill" aria-hidden="true"></i>
                    </div>
                    <div class="nb-metric-value text-muted">—</div>
                    <div class="nb-metric-meta">Data GSC belum tersedia (belum sync)</div>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="nb-metric-card">
                    <div class="nb-metric-label">
                        <span>Impressions</span>
                        <i class="bi bi-eye-fill" aria-hidden="true"></i>
                    </div>
                    <div class="nb-metric-value text-muted">—</div>
                    <div class="nb-metric-meta">Data GSC belum tersedia (belum sync)</div>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="nb-metric-card">
                    <div class="nb-metric-label">
                        <span>CTR</span>
                        <i class="bi bi-percent" aria-hidden="true"></i>
                    </div>
                    <div class="nb-metric-value text-muted">—</div>
                    <div class="nb-metric-meta">Dihitung dari total clicks / total impressions</div>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="nb-metric-card">
                    <div class="nb-metric-label">
                        <span>Average Position</span>
                        <i class="bi bi-bar-chart-line-fill" aria-hidden="true"></i>
                    </div>
                    <div class="nb-metric-value text-muted">—</div>
                    <div class="nb-metric-meta">Agregasi resmi GSC API (tidak dijumlahkan)</div>
                </div>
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
            <span class="nb-badge nb-badge-info">
                <i class="bi bi-info-circle" aria-hidden="true"></i>
                Fondasi Phase 1 Aktif
            </span>
        </div>

        <div class="row g-3">
            <div class="col-12 col-lg-7">
                <div class="nb-card h-100">
                    <div class="nb-card-header">
                        <h3 class="nb-card-title">Ringkasan Artikel &amp; Audit</h3>
                        <span class="nb-badge nb-badge-neutral">Empty State</span>
                    </div>
                    <div class="nb-card-body">
                        <div class="nb-empty-state">
                            <i class="bi bi-journal-check fs-2 d-block mb-2" aria-hidden="true"></i>
                            <div class="fw-bold mb-1">Belum ada artikel atau snapshot audit</div>
                            <p class="small text-muted mb-0">
                                Modul database inti (PHASE 2), Article &amp; Sitemap Import (PHASE 4), serta SEO Crawler &amp; Rule Engine (PHASE 5–6) akan mengisi ringkasan ini secara nyata.
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-5">
                <div class="nb-card h-100">
                    <div class="nb-card-header nb-card-header-accent">
                        <h3 class="nb-card-title">Status Konfigurasi Sistem</h3>
                    </div>
                    <div class="nb-card-body">
                        <dl class="row mb-0 small g-2">
                            <dt class="col-5 text-muted">Pengguna Aktif</dt>
                            <dd class="col-7 fw-bold mb-0">{{ $user->name }}</dd>

                            <dt class="col-5 text-muted">Role Akses</dt>
                            <dd class="col-7 mb-0">
                                <span class="nb-badge nb-badge-primary">{{ $user->role?->label() }}</span>
                            </dd>

                            <dt class="col-5 text-muted">Perusahaan</dt>
                            <dd class="col-7 mb-0">
                                {{ $companyName !== '' ? $companyName : 'Belum dikonfigurasi (placeholder)' }}
                            </dd>

                            <dt class="col-5 text-muted">Allowlist Domain</dt>
                            <dd class="col-7 mb-0">
                                @if (count($allowedHosts) > 0)
                                    {{ implode(', ', $allowedHosts) }}
                                @else
                                    <span class="nb-badge nb-badge-warning">Belum dikonfigurasi</span>
                                @endif
                            </dd>

                            <dt class="col-5 text-muted">OAuth GSC Env</dt>
                            <dd class="col-7 mb-0">
                                @if ($gscConfigured)
                                    <span class="nb-badge nb-badge-pass">Tersedia di .env</span>
                                @else
                                    <span class="nb-badge nb-badge-neutral">Pending kredensial</span>
                                @endif
                            </dd>

                            <dt class="col-5 text-muted">Zona Waktu UI</dt>
                            <dd class="col-7 fw-semibold mb-0">{{ $timezone }}</dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
