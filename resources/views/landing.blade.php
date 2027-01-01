<!DOCTYPE html>
<html lang="id" id="top">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="SEO TRACKER — Jangan cuma lihat angka SEO. Ketahui halaman mana yang harus diperbaiki lewat integrasi Google Search Console, audit SEO on-page 21 kaidah, dan pemetaan keyword.">
    <title>{{ config('app.name', 'SEO TRACKER') }} — Audit SEO Artikel &amp; Monitoring Google Search Console</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="lp-body" data-landing-page>
    <a href="#main-content" class="nb-skip-link">Lewati ke konten utama</a>

    @php
        $trialDays = (int) ($trialSettings['trial_days'] ?? 7);
        $trialMaxArticles = (int) ($trialSettings['trial_max_articles'] ?? 10);
        $trialMaxWebsites = (int) ($trialSettings['trial_max_websites'] ?? 1);
        $trialAiCredits = (int) ($trialSettings['trial_ai_credits_monthly'] ?? 5);
        $graceDays = (int) ($trialSettings['grace_period_days'] ?? 7);
        $plansCollection = collect($activePlans ?? []);
        $hasAnnualPricing = $plansCollection->contains(fn ($p) => (int) ($p->annual_price_amount ?? 0) > 0);
    @endphp

    {{-- Sticky Header Navigation --}}
    <header class="lp-nav sticky-top">
        <div class="container lp-container d-flex align-items-center justify-content-between gap-3">
            <a href="#top" class="lp-brand text-decoration-none" aria-label="{{ config('app.name', 'SEO TRACKER') }} — Beranda">
                <x-nb.brand-logo size="sm" />
                <span class="lp-brand-name">{{ config('app.name', 'SEO TRACKER') }}</span>
            </a>

            <nav class="lp-nav-links d-none d-xl-flex align-items-center gap-1" aria-label="Navigasi Landing Page">
                <a href="#masalah" class="lp-nav-link">Masalah</a>
                <a href="#fitur" class="lp-nav-link">Fitur</a>
                <a href="#cara-kerja" class="lp-nav-link">Cara Kerja</a>
                <a href="#harga" class="lp-nav-link">Harga &amp; Trial</a>
                <a href="#faq" class="lp-nav-link">FAQ</a>
            </nav>

            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <a href="{{ route('login') }}" class="lp-btn lp-btn-ghost d-none d-sm-inline-flex" data-lp-loading-cta>
                    <span>Masuk</span>
                </a>
                <a href="{{ route('register', ['plan' => 'free_trial']) }}" class="lp-btn lp-btn-primary" data-lp-loading-cta>
                    <span class="d-none d-sm-inline">Mulai Trial</span>
                    <span class="d-inline d-sm-none">Daftar</span>
                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                </a>
                <button
                    type="button"
                    class="lp-menu-toggle d-inline-flex d-xl-none"
                    data-lp-nav-toggle
                    aria-controls="lpMobileMenu"
                    aria-expanded="false"
                    aria-label="Buka menu navigasi"
                >
                    <i class="bi bi-list" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        {{-- Responsive Mobile & Tablet Drawer Menu --}}
        <nav id="lpMobileMenu" class="lp-mobile-menu d-xl-none" data-lp-mobile-menu aria-hidden="true" aria-label="Menu mobile">
            <div class="container lp-container py-3 d-flex flex-column gap-1">
                <a href="#masalah" class="lp-mobile-link">Masalah</a>
                <a href="#fitur" class="lp-mobile-link">Fitur</a>
                <a href="#cara-kerja" class="lp-mobile-link">Cara Kerja</a>
                <a href="#harga" class="lp-mobile-link">Harga &amp; Trial</a>
                <a href="#faq" class="lp-mobile-link">FAQ</a>
                <div class="lp-mobile-divider my-2"></div>
                <div class="d-flex flex-wrap gap-2 pt-1">
                    <a href="{{ route('login') }}" class="lp-btn lp-btn-outline flex-grow-1" data-lp-loading-cta>Masuk</a>
                    <a href="{{ route('register', ['plan' => 'free_trial']) }}" class="lp-btn lp-btn-primary flex-grow-1" data-lp-loading-cta>
                        Mulai Free Trial {{ $trialDays }} Hari
                    </a>
                </div>
            </div>
        </nav>
    </header>

    <main id="main-content">
        {{-- 1. HERO SECTION --}}
        <section class="lp-hero">
            <div class="container lp-container">
                <div class="row g-4 g-lg-5 align-items-center">
                    <div class="col-12 col-lg-6">
                        <div class="lp-stagger lp-stagger-1">
                            <span class="lp-eyebrow">
                                <span class="lp-live-dot" aria-hidden="true"></span>
                                <span>Free Trial {{ $trialDays }} Hari &middot; Hingga {{ $trialMaxArticles }} Artikel &middot; Tanpa Kartu Kredit</span>
                            </span>
                        </div>

                        <h1 class="lp-hero-title lp-stagger lp-stagger-2">
                            Jangan cuma lihat angka SEO.
                            <span class="lp-hero-accent">Tahu halaman mana yang harus diperbaiki.</span>
                        </h1>

                        <p class="lp-hero-sub lp-stagger lp-stagger-3">
                            SEO TRACKER menyatukan data resmi Google Search Console, audit on-page 21 kaidah, dan pemetaan keyword per halaman dalam satu workspace — agar tim konten langsung tahu perbaikan apa yang paling berdampak.
                        </p>

                        <div class="lp-hero-actions lp-stagger lp-stagger-4">
                            <a href="{{ route('register', ['plan' => 'free_trial']) }}" class="lp-btn lp-btn-primary lp-btn-lg" data-lp-loading-cta>
                                <span>Mulai Free Trial {{ $trialDays }} Hari</span>
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            </a>
                            <a href="#cara-kerja" class="lp-btn lp-btn-ghost lp-btn-lg">
                                <i class="bi bi-play-circle" aria-hidden="true"></i>
                                <span>Lihat Cara Kerja</span>
                            </a>
                        </div>

                        <ul class="lp-hero-trust lp-stagger lp-stagger-5">
                            <li><i class="bi bi-check2-circle" aria-hidden="true"></i> Sumber resmi Google Search Console API</li>
                            <li><i class="bi bi-check2-circle" aria-hidden="true"></i> Audit HTML 21 kaidah tanpa wajib Yoast</li>
                            <li><i class="bi bi-check2-circle" aria-hidden="true"></i> Multi-website &amp; isolasi per perusahaan</li>
                        </ul>
                    </div>

                    {{-- Live Interactive Dashboard Preview (explicitly labeled as Example Data) --}}
                    <div class="col-12 col-lg-6 lp-stagger lp-stagger-4">
                        <div class="lp-preview-shell" aria-label="Contoh tampilan interaktif workspace SEO TRACKER">
                            <div class="lp-preview-chrome">
                                <div class="lp-chrome-dots" aria-hidden="true">
                                    <span></span><span></span><span></span>
                                </div>
                                <div class="lp-chrome-url">workspace.seotracker.app/dashboard</div>
                                <span class="lp-preview-badge">Contoh Tampilan Data</span>
                            </div>

                            <div class="lp-preview-tabs" role="tablist" aria-label="Pilih contoh tampilan">
                                <button type="button" class="lp-tab-btn is-active" role="tab" aria-selected="true" aria-controls="lpPreviewOverview" data-lp-preview-tab="overview">
                                    <i class="bi bi-grid-1x2" aria-hidden="true"></i>
                                    <span>Ringkasan</span>
                                </button>
                                <button type="button" class="lp-tab-btn" role="tab" aria-selected="false" aria-controls="lpPreviewAudit" data-lp-preview-tab="audit">
                                    <i class="bi bi-search" aria-hidden="true"></i>
                                    <span>Audit Artikel</span>
                                </button>
                                <button type="button" class="lp-tab-btn" role="tab" aria-selected="false" aria-controls="lpPreviewKeywords" data-lp-preview-tab="keywords">
                                    <i class="bi bi-key" aria-hidden="true"></i>
                                    <span>Keyword</span>
                                </button>
                            </div>

                            <div class="lp-preview-stage">
                                {{-- Tab 1: Overview --}}
                                <div id="lpPreviewOverview" class="lp-preview-panel is-active" role="tabpanel" data-lp-preview-panel="overview">
                                    <div class="lp-mock-kpis">
                                        <div class="lp-mock-kpi">
                                            <span class="lp-mock-kpi-label">Organic Clicks</span>
                                            <strong class="lp-mock-kpi-val">1.482</strong>
                                            <span class="lp-mock-kpi-sub is-up">GSC 30 hari</span>
                                        </div>
                                        <div class="lp-mock-kpi">
                                            <span class="lp-mock-kpi-label">Impressions</span>
                                            <strong class="lp-mock-kpi-val">38.640</strong>
                                            <span class="lp-mock-kpi-sub">CTR 3,84%</span>
                                        </div>
                                        <div class="lp-mock-kpi">
                                            <span class="lp-mock-kpi-label">Rata-rata Skor</span>
                                            <strong class="lp-mock-kpi-val">84,2</strong>
                                            <span class="lp-mock-kpi-sub">18/24 artikel</span>
                                        </div>
                                    </div>

                                    <div class="lp-mock-chart" aria-hidden="true">
                                        <div class="lp-mock-chart-head">
                                            <span>Tren Klik Organik (Ilustrasi)</span>
                                            <span class="lp-mock-chip">GSC Terhubung</span>
                                        </div>
                                        <div class="lp-mock-bars">
                                            <span style="--bar-h: 42%;"></span>
                                            <span style="--bar-h: 54%;"></span>
                                            <span style="--bar-h: 48%;"></span>
                                            <span style="--bar-h: 66%;"></span>
                                            <span style="--bar-h: 61%;"></span>
                                            <span style="--bar-h: 76%;"></span>
                                            <span style="--bar-h: 72%;"></span>
                                            <span style="--bar-h: 88%;"></span>
                                            <span style="--bar-h: 83%;"></span>
                                            <span style="--bar-h: 96%;"></span>
                                        </div>
                                    </div>

                                    <div class="lp-mock-action-row">
                                        <div class="min-w-0">
                                            <div class="lp-mock-action-title">Prioritas Perbaikan Hari Ini</div>
                                            <div class="lp-mock-action-sub">3 artikel butuh meta description &amp; struktur H2 lebih jelas</div>
                                        </div>
                                        <span class="lp-mock-sev">3 Issue</span>
                                    </div>
                                </div>

                                {{-- Tab 2: Live Audit Progress --}}
                                <div id="lpPreviewAudit" class="lp-preview-panel" role="tabpanel" data-lp-preview-panel="audit" hidden>
                                    <div class="lp-mock-audit-head">
                                        <div class="lp-mock-emblem" aria-hidden="true">
                                            <span class="lp-mock-ring"></span>
                                            <i class="bi bi-search"></i>
                                        </div>
                                        <div class="min-w-0 flex-grow-1">
                                            <div class="lp-mock-action-title text-truncate">Panduan Keamanan Jaringan Perusahaan</div>
                                            <div class="lp-mock-action-sub">Antrean &rarr; Memeriksa &rarr; Selesai (21 kaidah on-page)</div>
                                        </div>
                                        <div class="lp-mock-score-pill">88.5</div>
                                    </div>

                                    <div class="lp-mock-progress-track" aria-hidden="true">
                                        <div class="lp-mock-progress-fill">
                                            <span class="lp-mock-shimmer"></span>
                                        </div>
                                    </div>

                                    <div class="lp-mock-check-list">
                                        <div class="lp-mock-check-item">
                                            <span><i class="bi bi-check-circle-fill text-success me-1" aria-hidden="true"></i> Title Tag &amp; Heading H1</span>
                                            <span class="lp-mock-pill-pass">Pass</span>
                                        </div>
                                        <div class="lp-mock-check-item">
                                            <span><i class="bi bi-check-circle-fill text-success me-1" aria-hidden="true"></i> Canonical &amp; Robots Meta</span>
                                            <span class="lp-mock-pill-pass">Pass</span>
                                        </div>
                                        <div class="lp-mock-check-item">
                                            <span><i class="bi bi-exclamation-circle-fill text-warning me-1" aria-hidden="true"></i> Panjang Meta Description</span>
                                            <span class="lp-mock-pill-warn">Perlu Revisi</span>
                                        </div>
                                    </div>
                                </div>

                                {{-- Tab 3: Keyword Inventory --}}
                                <div id="lpPreviewKeywords" class="lp-preview-panel" role="tabpanel" data-lp-preview-panel="keywords" hidden>
                                    <div class="lp-mock-kw-list">
                                        <div class="lp-mock-kw-row lp-mock-kw-head">
                                            <span>Keyword</span>
                                            <span class="text-end">GSC Pos</span>
                                            <span class="text-end">Own Pages</span>
                                        </div>
                                        <div class="lp-mock-kw-row">
                                            <div>
                                                <div class="fw-semibold">smart lock pintu kantor</div>
                                                <div class="lp-mock-action-sub">Commercial &middot; GSC</div>
                                            </div>
                                            <span class="text-end tabular-nums fw-semibold">6.2</span>
                                            <span class="text-end"><span class="lp-mock-chip">1 halaman</span></span>
                                        </div>
                                        <div class="lp-mock-kw-row">
                                            <div>
                                                <div class="fw-semibold">jasa audit keamanan jaringan</div>
                                                <div class="lp-mock-action-sub">Transactional &middot; GSC</div>
                                            </div>
                                            <span class="text-end tabular-nums fw-semibold">8.4</span>
                                            <span class="text-end"><span class="lp-mock-chip">2 halaman</span></span>
                                        </div>
                                        <div class="lp-mock-kw-row">
                                            <div>
                                                <div class="fw-semibold">cara pasang access door</div>
                                                <div class="lp-mock-action-sub">Informational &middot; Internal</div>
                                            </div>
                                            <span class="text-end tabular-nums fw-semibold">11.5</span>
                                            <span class="text-end"><span class="lp-mock-chip">1 halaman</span></span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="lp-preview-foot">
                                <i class="bi bi-info-circle" aria-hidden="true"></i>
                                <span>Data contoh untuk ilustrasi antarmuka. Angka asli tampil setelah website Anda terhubung.</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- 2. MASALAH --}}
        <section id="masalah" class="lp-section lp-section-muted">
            <div class="container lp-container">
                <div class="lp-section-head" data-lp-reveal>
                    <span class="lp-section-kicker">Mengapa Tim SEO Kesulitan</span>
                    <h2 class="lp-section-title">Banyak data SEO, tapi jarang langsung menjawab apa yang harus dikerjakan</h2>
                    <p class="lp-section-sub">
                        Tiga hambatan paling umum saat mengelola artikel dan performa pencarian organik di perusahaan.
                    </p>
                </div>

                <div class="row g-3 g-lg-4">
                    @foreach ([
                        ['bi-graph-down-arrow', 'Grafik turun tanpa tahu halaman penyebabnya', 'Google Search Console menampilkan ribuan baris query, tetapi tidak otomatis memetakan halaman mana yang kehilangan performa atau memiliki masalah teknis on-page.'],
                        ['bi-clipboard2-x', 'Audit artikel manual menyita waktu tim', 'Memeriksa title, meta description, heading H1–H3, canonical, internal link, dan alt gambar satu per satu secara manual rawan terlewat saat jadwal publikasi padat.'],
                        ['bi-layers', 'Data terpencar di banyak tab & spreadsheet', 'Angka GSC ada di satu tab, catatan perbaikan di spreadsheet, dan hasil pantauan kompetitor di dokumen terpisah — membuat laporan ke manajemen lambat disusun.'],
                    ] as [$icon, $title, $desc])
                        <div class="col-12 col-md-4" data-lp-reveal>
                            <article class="lp-card h-100">
                                <div class="lp-icon-box lp-icon-box-warn" aria-hidden="true">
                                    <i class="bi {{ $icon }}"></i>
                                </div>
                                <h3 class="lp-card-title">{{ $title }}</h3>
                                <p class="lp-card-text">{{ $desc }}</p>
                            </article>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- 3. FITUR --}}
        <section id="fitur" class="lp-section">
            <div class="container lp-container">
                <div class="lp-section-head" data-lp-reveal>
                    <span class="lp-section-kicker">Fitur Inti</span>
                    <h2 class="lp-section-title">Dirancang untuk alur kerja harian tim konten &amp; SEO</h2>
                    <p class="lp-section-sub">
                        Semua modul berjalan di atas data terukur dari Google Search Console resmi dan pemeriksaan HTML langsung halaman Anda.
                    </p>
                </div>

                <div class="row g-3 g-lg-4">
                    @foreach ([
                        ['bi-search', 'Audit SEO On-Page (21 Kaidah)', 'Mengecek metadata, struktur heading, canonical, internal links, gambar, dan kelengkapan teknis per artikel lengkap dengan snapshot riwayat dan skor coverage.'],
                        ['bi-google', 'Sinkronisasi Google Search Console', 'Terhubung melalui OAuth resmi, Service Account, atau fallback Import CSV untuk membaca Clicks, Impressions, CTR, dan Average Position tanpa rekayasa angka.'],
                        ['bi-key-fill', 'Keyword Inventory & Pemetaan Halaman', 'Mengelompokkan keyword per website secara otomatis, mendeteksi halaman sendiri (Own Pages) yang muncul, dan memisahkan SERP snapshot dari GSC Average Position.'],
                        ['bi-binoculars-fill', 'Competitor Intelligence', 'Membandingkan struktur konten artikel Anda dengan halaman kompetitor secara berdampingan untuk menemukan celah topik dan perbaikan prioritas.'],
                        ['bi-file-earmark-bar-graph-fill', 'Laporan PDF & Excel', 'Ekspor laporan periode mingguan, bulanan, tahunan, atau kustom dalam format PDF dan Excel yang rapi dan siap dibagikan kepada manajemen.'],
                        ['bi-shield-check', 'Multi-Tenant, RBAC & Keamanan', 'Isolasi data antar perusahaan, kontrol peran Company Admin / SEO Staff / Management, enkripsi kredensial server-side, dan proteksi anti-SSRF pada crawler.'],
                    ] as [$icon, $title, $desc])
                        <div class="col-12 col-md-6 col-lg-4" data-lp-reveal>
                            <article class="lp-card lp-card-hover h-100">
                                <div class="lp-icon-box" aria-hidden="true">
                                    <i class="bi {{ $icon }}"></i>
                                </div>
                                <h3 class="lp-card-title">{{ $title }}</h3>
                                <p class="lp-card-text">{{ $desc }}</p>
                            </article>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- 4. CARA KERJA --}}
        <section id="cara-kerja" class="lp-section lp-section-muted">
            <div class="container lp-container">
                <div class="lp-section-head" data-lp-reveal>
                    <span class="lp-section-kicker">Cara Kerja</span>
                    <h2 class="lp-section-title">Empat langkah dari pendaftaran hingga perbaikan artikel pertama</h2>
                    <p class="lp-section-sub">
                        Tidak butuh instalasi plugin tambahan — bekerja untuk WordPress, Laravel, Next.js, maupun website custom.
                    </p>
                </div>

                <div class="row g-3 g-lg-4">
                    @foreach ([
                        ['01', 'Buat Workspace Perusahaan', "Daftar akun dengan email kerja, selesaikan verifikasi OTP, dan aktifkan Free Trial {$trialDays} hari tanpa kartu kredit."],
                        ['02', 'Hubungkan Website & GSC', 'Tambahkan domain website Anda, verifikasi kepemilikan (meta tag atau file), lalu sambungkan Google Search Console.'],
                        ['03', 'Audit & Lihat Prioritas', 'Jalankan audit SEO artikel secara latar belakang untuk melihat skor, coverage, serta daftar SEO Issues sesuai prioritas.'],
                        ['04', 'Perbaiki & Ekspor Laporan', 'Revisi artikel berdasarkan temuan konkret, bandingkan hasil sebelum/sesudah, lalu ekspor laporan PDF atau Excel.'],
                    ] as [$step, $title, $desc])
                        <div class="col-12 col-sm-6 col-lg-3" data-lp-reveal>
                            <div class="lp-step-card h-100">
                                <span class="lp-step-num">{{ $step }}</span>
                                <h3 class="lp-card-title">{{ $title }}</h3>
                                <p class="lp-card-text">{{ $desc }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- 5. HARGA & FREE TRIAL (100% dari konfigurasi & database aktual) --}}
        <section id="harga" class="lp-section">
            <div class="container lp-container">
                <div class="lp-section-head" data-lp-reveal>
                    <span class="lp-section-kicker">Harga &amp; Free Trial</span>
                    <h2 class="lp-section-title">Mulai dengan Free Trial {{ $trialDays }} Hari, transparan sesuai kapasitas</h2>
                    <p class="lp-section-sub">
                        Evaluasi hingga {{ $trialMaxWebsites }} website dan {{ $trialMaxArticles }} artikel tanpa kartu kredit. Masa tenggang {{ $graceDays }} hari tersedia saat trial berakhir agar data tetap aman.
                    </p>

                    @if ($hasAnnualPricing)
                        <div class="lp-billing-toggle mt-3" role="group" aria-label="Pilih periode tagihan">
                            <button type="button" class="lp-billing-btn is-active" data-lp-billing="monthly" aria-pressed="true">Bulanan</button>
                            <button type="button" class="lp-billing-btn" data-lp-billing="annual" aria-pressed="false">Tahunan</button>
                        </div>
                    @endif
                </div>

                <div class="row g-3 g-lg-4 justify-content-center">
                    @forelse ($plansCollection as $plan)
                        @php
                            $monthlyPrice = (int) ($plan->price_amount ?? 0);
                            $annualPrice = (int) ($plan->annual_price_amount ?? 0);
                            $currency = $plan->currency ?: 'IDR';
                            $cycleLabel = $plan->billing_cycle ?: 'bulan';
                            $monthlyDisplay = $monthlyPrice <= 0
                                ? ($plan->is_trial_plan ? 'Gratis' : 'Hubungi Tim')
                                : $currency.' '.number_format($monthlyPrice).' <span class="lp-price-unit">/ '.$cycleLabel.'</span>';
                            $annualDisplay = $annualPrice > 0
                                ? $currency.' '.number_format($annualPrice).' <span class="lp-price-unit">/ tahun</span>'
                                : $monthlyDisplay;
                            $planRoute = route('register', ['plan' => $plan->code]);
                        @endphp
                        <div class="col-12 col-md-6 {{ $plansCollection->count() === 1 ? 'col-lg-5' : 'col-lg-4' }}" data-lp-reveal>
                            <div class="lp-plan-card h-100 {{ $plan->is_trial_plan ? 'is-featured' : '' }}">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                    <h3 class="h5 fw-bold mb-0">{{ $plan->name }}</h3>
                                    @if ($plan->is_trial_plan)
                                        <span class="nb-badge nb-badge-primary">Free Trial {{ $trialDays }} Hari</span>
                                    @endif
                                </div>

                                <div
                                    class="lp-price-val"
                                    data-lp-plan-price
                                    data-price-monthly="{{ $monthlyDisplay }}"
                                    data-price-annual="{{ $annualDisplay }}"
                                >{!! $monthlyDisplay !!}</div>

                                <p class="small text-muted mb-3">
                                    {{ $plan->description ?: "Akses penuh evaluasi selama {$trialDays} hari untuk menguji audit artikel, GSC, dan Keyword Inventory." }}
                                </p>

                                <ul class="lp-plan-list">
                                    <li><i class="bi bi-check2" aria-hidden="true"></i> Website: <strong>{{ $plan->max_websites !== null ? number_format($plan->max_websites) : 'Unlimited' }}</strong></li>
                                    <li><i class="bi bi-check2" aria-hidden="true"></i> Artikel: <strong>{{ $plan->max_articles !== null ? number_format($plan->max_articles).' Artikel' : 'Unlimited' }}</strong></li>
                                    <li><i class="bi bi-check2" aria-hidden="true"></i> Anggota Tim: <strong>{{ $plan->max_users !== null ? number_format($plan->max_users) : 'Unlimited' }}</strong></li>
                                    <li><i class="bi bi-check2" aria-hidden="true"></i> Kredit AI / Bulan: <strong>{{ $plan->ai_credits_monthly !== null ? number_format($plan->ai_credits_monthly) : 'Unlimited' }}</strong></li>
                                </ul>

                                <div class="mt-auto pt-3">
                                    <a
                                        href="{{ $planRoute }}"
                                        data-base-href="{{ $planRoute }}"
                                        data-lp-plan-cta
                                        data-lp-loading-cta
                                        class="lp-btn {{ $plan->is_trial_plan ? 'lp-btn-primary' : 'lp-btn-outline' }} w-100"
                                    >
                                        <span>{{ $plan->is_trial_plan ? "Mulai Free Trial {$trialDays} Hari" : 'Daftar dengan Paket Ini' }}</span>
                                        <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="col-12 col-md-8 col-lg-5" data-lp-reveal>
                            <div class="lp-plan-card is-featured">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                    <h3 class="h5 fw-bold mb-0">Free Trial {{ $trialDays }} Hari</h3>
                                    <span class="nb-badge nb-badge-primary">Aktif</span>
                                </div>
                                <div class="lp-price-val">Gratis</div>
                                <p class="small text-muted mb-3">
                                    Evaluasi penuh untuk {{ $trialMaxWebsites }} website dan hingga {{ $trialMaxArticles }} Artikel tanpa kartu kredit.
                                </p>
                                <ul class="lp-plan-list">
                                    <li><i class="bi bi-check2" aria-hidden="true"></i> Website: <strong>{{ $trialMaxWebsites }}</strong></li>
                                    <li><i class="bi bi-check2" aria-hidden="true"></i> Artikel: <strong>{{ $trialMaxArticles }} Artikel</strong></li>
                                    <li><i class="bi bi-check2" aria-hidden="true"></i> Kredit AI / Bulan: <strong>{{ $trialAiCredits }}</strong></li>
                                    <li><i class="bi bi-check2" aria-hidden="true"></i> Masa tenggang data: <strong>{{ $graceDays }} Hari</strong></li>
                                </ul>
                                <div class="mt-auto pt-3">
                                    <a href="{{ route('register', ['plan' => 'free_trial']) }}" class="lp-btn lp-btn-primary w-100" data-lp-loading-cta>
                                        <span>Mulai Free Trial {{ $trialDays }} Hari</span>
                                        <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    @endforelse
                </div>

                <p class="small text-muted text-center mt-4 mb-0">
                    Catatan kejujuran produk: SEO TRACKER menampilkan hasil audit teknis dan metrik GSC aktual, serta tidak menjanjikan peringkat #1 secara otomatis.
                </p>
            </div>
        </section>

        {{-- 6. FAQ (Interactive Accessible Accordion) --}}
        <section id="faq" class="lp-section lp-section-muted">
            <div class="container lp-container" style="max-width: 840px;">
                <div class="lp-section-head" data-lp-reveal>
                    <span class="lp-section-kicker">Pertanyaan Umum</span>
                    <h2 class="lp-section-title">Jawaban singkat sebelum Anda mulai</h2>
                </div>

                <div class="lp-faq-list" data-lp-reveal>
                    @foreach ([
                        ["Apa saja yang termasuk dalam Free Trial {$trialDays} hari?", "Anda mendapatkan {$trialMaxWebsites} website, kuota hingga {$trialMaxArticles} artikel, Audit SEO 21 kaidah, integrasi Google Search Console, Keyword Inventory, Dashboard, serta ekspor laporan dasar tanpa kartu kredit."],
                        ['Apakah data hilang saat masa trial berakhir?', "Tidak langsung hilang. Tersedia masa tenggang {$graceDays} hari setelah trial selesai. Jika Anda melakukan upgrade sebelum masa tenggang berakhir, seluruh data website, artikel, audit, dan keyword tetap utuh."],
                        ['Apakah wajib memakai WordPress atau plugin Yoast SEO?', 'Tidak wajib. SEO TRACKER dapat mengaudit website WordPress maupun platform custom (Laravel, Next.js, React, PHP, HTML statis) tanpa ketergantungan pada plugin Yoast.'],
                        ['Apakah SEO TRACKER menjamin halaman pasti naik ke peringkat #1 Google?', 'Tidak. Peringkat pencarian ditentukan oleh algoritma Google dan kualitas konten keseluruhan. SEO TRACKER membantu Anda menemukan masalah teknis dan peluang perbaikan secara cepat berbasis data nyata.'],
                        ['Bagaimana keamanan kredensial Google Search Console dan data perusahaan?', 'Token koneksi GSC dienkripsi di server dan tidak dikirim ke browser. Setiap perusahaan terisolasi secara multi-tenant dengan pengaturan peran dan kebijakan privasi yang transparan.'],
                    ] as $idx => [$question, $answer])
                        <div class="lp-faq-item {{ $idx === 0 ? 'is-open' : '' }}">
                            <h3 class="m-0">
                                <button
                                    type="button"
                                    class="lp-faq-trigger"
                                    data-lp-faq-trigger
                                    aria-expanded="{{ $idx === 0 ? 'true' : 'false' }}"
                                    aria-controls="lpFaqPanel{{ $idx }}"
                                >
                                    <span>{{ $question }}</span>
                                    <i class="bi bi-chevron-down lp-faq-icon" aria-hidden="true"></i>
                                </button>
                            </h3>
                            <div
                                id="lpFaqPanel{{ $idx }}"
                                class="lp-faq-panel"
                                role="region"
                                @if ($idx !== 0) hidden @endif
                            >
                                <p class="mb-0">{{ $answer }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- 7. CTA AKHIR + FORM MULAI CEPAT --}}
        <section id="mulai" class="lp-section">
            <div class="container lp-container" style="max-width: 900px;">
                <div class="lp-cta-box" data-lp-reveal>
                    <h2 class="lp-cta-title">Siap tahu halaman mana yang perlu diperbaiki hari ini?</h2>
                    <p class="lp-cta-sub">
                        Masukkan email kerja Anda untuk langsung menuju formulir pendaftaran Free Trial {{ $trialDays }} hari — atau masuk jika sudah memiliki akun.
                    </p>

                    <form method="GET" action="{{ route('register') }}" class="lp-quick-form" data-lp-quick-form data-no-submit-lock>
                        <input type="hidden" name="plan" value="free_trial">
                        <label for="lpStartEmail" class="visually-hidden">Email kerja Anda</label>
                        <input
                            id="lpStartEmail"
                            type="email"
                            name="email"
                            class="form-control nb-input lp-quick-input"
                            placeholder="nama@perusahaan.com"
                            autocomplete="email"
                            required
                        >
                        <button type="submit" class="lp-btn lp-btn-primary lp-btn-lg flex-shrink-0">
                            <span data-lp-btn-label>Mulai Free Trial</span>
                            <i class="bi bi-arrow-right" aria-hidden="true"></i>
                        </button>
                    </form>

                    <div class="lp-cta-alt">
                        <span>Sudah punya workspace?</span>
                        <a href="{{ route('login') }}" class="lp-inline-link" data-lp-loading-cta>Masuk ke akun Anda</a>
                    </div>
                </div>
            </div>
        </section>
    </main>

    {{-- Footer --}}
    <footer class="lp-footer">
        <div class="container lp-container">
            <div class="d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3 pb-3 border-bottom">
                <a href="#top" class="lp-brand text-decoration-none">
                    <x-nb.brand-logo size="sm" />
                    <span class="lp-brand-name">{{ config('app.name', 'SEO TRACKER') }}</span>
                </a>
                <div class="d-flex flex-wrap gap-3 small">
                    <a href="#masalah" class="lp-footer-link">Masalah</a>
                    <a href="#fitur" class="lp-footer-link">Fitur</a>
                    <a href="#cara-kerja" class="lp-footer-link">Cara Kerja</a>
                    <a href="#harga" class="lp-footer-link">Harga &amp; Trial</a>
                    <a href="#faq" class="lp-footer-link">FAQ</a>
                </div>
            </div>
            <div class="d-flex flex-column flex-sm-row align-items-start align-items-sm-center justify-content-between gap-2 pt-3 small text-muted">
                <span>&copy; {{ date('Y') }} {{ config('app.name', 'SEO TRACKER') }} &middot; Platform Audit SEO &amp; Search Console</span>
                <div class="d-flex flex-wrap gap-3">
                    <a href="{{ route('legal.terms') }}" class="lp-footer-link">Ketentuan Layanan</a>
                    <a href="{{ route('legal.privacy') }}" class="lp-footer-link">Kebijakan Privasi</a>
                    <a href="{{ route('login') }}" class="lp-footer-link">Masuk</a>
                    <a href="{{ route('register') }}" class="lp-footer-link">Daftar</a>
                </div>
            </div>
        </div>
    </footer>
</body>
</html>
