<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'SEO TRACKER') }} — Platform Audit SEO &amp; Google Search Console</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-light">
    <header class="saas-landing-nav sticky-top">
        <div class="container py-3 d-flex align-items-center justify-content-between gap-2">
            <a href="{{ route('home') }}" class="d-flex align-items-center gap-2 text-decoration-none text-dark flex-shrink-0">
                <x-nb.brand-logo size="sm" />
                <span class="fw-bold fs-6 text-nowrap">{{ config('app.name', 'SEO TRACKER') }}</span>
            </a>

            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <a href="{{ route('login') }}" class="btn-nb btn-nb-sm text-nowrap">Masuk</a>
                <a href="{{ route('register') }}" class="btn-nb btn-nb-primary btn-nb-sm text-nowrap">
                    <span class="d-none d-sm-inline">Mulai Free Trial</span>
                    <span class="d-inline d-sm-none">Daftar</span>
                </a>
            </div>
        </div>
    </header>

    <main>
        <section class="saas-hero py-5">
            <div class="container py-lg-4" style="max-width: 980px;">
                <div class="text-center mx-auto" style="max-width: 720px;">
                    <span class="nb-badge nb-badge-primary mb-3 d-inline-block">Platform SaaS Pemantauan SEO Perusahaan</span>
                    <h1 class="display-6 fw-bold mb-3" style="letter-spacing: -0.025em;">
                        Pantau Performa Google Search &amp; Audit SEO Artikel Tanpa Rumit
                    </h1>
                    <p class="lead fs-6 text-muted mb-4">
                        Hubungkan website WordPress atau custom Anda, verifikasi kepemilikan secara resmi, pantau data Google Search Console aktual, dan perbaiki masalah SEO bersama tim dalam satu workspace terisolasi.
                    </p>
                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <a href="{{ route('register') }}" class="btn-nb btn-nb-primary px-4 py-2">
                            <i class="bi bi-rocket-takeoff" aria-hidden="true"></i>
                            <span>Coba Free Trial 14 Hari</span>
                        </a>
                        <a href="{{ route('login') }}" class="btn-nb px-4 py-2">
                            <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>
                            <span>Masuk ke Workspace</span>
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <section class="py-5">
            <div class="container" style="max-width: 1040px;">
                <div class="row g-4">
                    <div class="col-12 col-md-4">
                        <div class="nb-card h-100 p-4">
                            <div class="saas-action-icon mb-3"><i class="bi bi-search" aria-hidden="true"></i></div>
                            <h2 class="h6 fw-bold mb-2">Audit SEO On-Page Akurat</h2>
                            <p class="small text-muted mb-0">
                                Evaluasi 21 kaidah SEO teknis termasuk Focus Keyphrase Yoast, struktur heading, meta tag, canonical, dan rekomendasi perbaikan yang mudah dipahami staf.
                            </p>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="nb-card h-100 p-4">
                            <div class="saas-action-icon mb-3"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i></div>
                            <h2 class="h6 fw-bold mb-2">Data Google Search Console Resmi</h2>
                            <p class="small text-muted mb-0">
                                Mendukung Service Account, OAuth 2.0, maupun Import CSV untuk menampilkan Clicks, Impressions, CTR, dan Average Position jujur tanpa angka perkiraan.
                            </p>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="nb-card h-100 p-4">
                            <div class="saas-action-icon mb-3"><i class="bi bi-buildings" aria-hidden="true"></i></div>
                            <h2 class="h6 fw-bold mb-2">Multi-Perusahaan &amp; Role Tim</h2>
                            <p class="small text-muted mb-0">
                                Setiap perusahaan memiliki ruang kerja terisolasi, pengelolaan anggota tim (Company Admin, Management, SEO Staff, dan Viewer), serta ekspor laporan PDF &amp; Excel.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <footer class="py-4 border-top bg-white">
        <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2 small text-muted">
            <span>&copy; {{ date('Y') }} {{ config('app.name', 'SEO TRACKER') }}</span>
            <div class="d-flex gap-3">
                <a href="{{ route('legal.terms') }}" class="text-muted text-decoration-underline">Ketentuan Layanan</a>
                <a href="{{ route('legal.privacy') }}" class="text-muted text-decoration-underline">Kebijakan Privasi</a>
                <a href="{{ route('login') }}" class="text-muted text-decoration-underline">Masuk</a>
            </div>
        </div>
    </footer>
</body>
</html>
