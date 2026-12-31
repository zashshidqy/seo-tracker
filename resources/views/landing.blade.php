<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="SEO TRACKER — Platform SaaS pemantauan Google Search Console, audit SEO on-page 21 kaidah, inventaris keyword, dan intelijen kompetitor untuk tim perusahaan.">
    <title>{{ config('app.name', 'SEO TRACKER') }} — Platform SaaS Audit SEO, Google Search Console &amp; Intelijen Kompetitor</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-light">
    @php
        $trialDays = (int) ($trialSettings['trial_days'] ?? 7);
        $trialMaxArticles = (int) ($trialSettings['trial_max_articles'] ?? 10);
        $trialMaxWebsites = (int) ($trialSettings['trial_max_websites'] ?? 1);
        $graceDays = (int) ($trialSettings['grace_period_days'] ?? 7);
    @endphp

    {{-- 1. Header & Navigation --}}
    <header class="saas-landing-nav sticky-top">
        <div class="container py-3 d-flex align-items-center justify-content-between gap-2">
            <a href="{{ route('home') }}" class="d-flex align-items-center gap-2 text-decoration-none text-dark flex-shrink-0">
                <x-nb.brand-logo size="sm" />
                <span class="fw-bold fs-6 text-nowrap">{{ config('app.name', 'SEO TRACKER') }}</span>
            </a>

            <nav class="d-none d-lg-flex align-items-center gap-4 small fw-semibold" aria-label="Navigasi Landing Page">
                <a href="#features" class="text-decoration-none text-dark">Fitur</a>
                <a href="#how-it-works" class="text-decoration-none text-dark">Cara Kerja</a>
                <a href="#competitor-intel" class="text-decoration-none text-dark">Kompetitor</a>
                <a href="#pricing" class="text-decoration-none text-dark">Paket &amp; Trial</a>
                <a href="#faq" class="text-decoration-none text-dark">FAQ</a>
            </nav>

            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <a href="{{ route('login') }}" class="btn-nb btn-nb-sm text-nowrap">Masuk</a>
                <a href="{{ route('register', ['plan' => 'free_trial']) }}" class="btn-nb btn-nb-primary btn-nb-sm text-nowrap">
                    <span class="d-none d-sm-inline">Start Free Trial</span>
                    <span class="d-inline d-sm-none">Daftar</span>
                </a>
            </div>
        </div>
    </header>

    <main>
        {{-- 2. Hero Section --}}
        <section class="saas-hero py-5">
            <div class="container py-lg-4" style="max-width: 1040px;">
                <div class="text-center mx-auto" style="max-width: 780px;">
                    <span class="nb-badge nb-badge-primary mb-3 d-inline-block text-wrap mw-100">
                        Free Trial {{ $trialDays }} Hari &middot; Hingga {{ $trialMaxArticles }} Artikel &middot; Tanpa Kartu Kredit
                    </span>
                    <h1 class="display-5 fw-bold mb-3" style="letter-spacing: -0.025em;">
                        Pantau Performa Pencarian, Audit SEO Artikel &amp; Analisis Kompetitor dalam Satu Workspace
                    </h1>
                    <p class="lead fs-6 text-muted mb-4">
                        SEO TRACKER membantu tim marketing, SEO staff, dan manajemen perusahaan memverifikasi kualitas teknis artikel, membaca data resmi Google Search Console, serta membandingkan halaman dengan kompetitor secara terukur.
                    </p>
                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <a href="{{ route('register', ['plan' => 'free_trial']) }}" class="btn-nb btn-nb-primary px-4 py-2">
                            <i class="bi bi-rocket-takeoff" aria-hidden="true"></i>
                            <span>Start Free Trial {{ $trialDays }} Hari</span>
                        </a>
                        <a href="#features" class="btn-nb px-4 py-2">
                            <i class="bi bi-grid" aria-hidden="true"></i>
                            <span>Explore Features</span>
                        </a>
                        <a href="#pricing" class="btn-nb px-4 py-2">
                            <i class="bi bi-tags" aria-hidden="true"></i>
                            <span>View Pricing</span>
                        </a>
                    </div>
                </div>
            </div>
        </section>

        {{-- 3. Product Value Proposition --}}
        <section class="py-4">
            <div class="container" style="max-width: 1080px;">
                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <div class="nb-card h-100 p-4">
                            <div class="fw-bold small text-uppercase text-muted mb-1">Tanpa Data Palsu</div>
                            <h2 class="h6 fw-bold mb-2">100% Transparan &amp; Berbasis Sumber Nyata</h2>
                            <p class="small text-muted mb-0">
                                Clicks, Impressions, CTR, dan Average Position diambil langsung dari Google Search Console resmi; hasil audit HTML berasal dari pemeriksaan langsung halaman Anda.
                            </p>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="nb-card h-100 p-4">
                            <div class="fw-bold small text-uppercase text-muted mb-1">Ramah Tim Non-Teknis</div>
                            <h2 class="h6 fw-bold mb-2">Penjelasan Issue yang Langsung Bisa Dikerjakan</h2>
                            <p class="small text-muted mb-0">
                                Setiap temuan SEO dilengkapi prioritas, dampak bisnis, langkah perbaikan konkret, dan perbandingan Before/After setelah artikel direvisi.
                            </p>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="nb-card h-100 p-4">
                            <div class="fw-bold small text-uppercase text-muted mb-1">Multi-Platform &amp; Multi-Tenant</div>
                            <h2 class="h6 fw-bold mb-2">Siap untuk WordPress, Laravel, Next.js &amp; Custom</h2>
                            <p class="small text-muted mb-0">
                                Tidak bergantung wajib pada plugin Yoast. Isolasi ruang kerja per perusahaan lengkap dengan role Company Admin, Management, SEO Staff, dan Viewer.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- 4. Core Features --}}
        <section id="features" class="py-5">
            <div class="container" style="max-width: 1080px;">
                <div class="text-center mx-auto mb-4" style="max-width: 680px;">
                    <h2 class="h3 fw-bold mb-2">Fitur Inti SEO TRACKER</h2>
                    <p class="small text-muted mb-0">Setiap modul dirancang untuk alur kerja harian tim konten dan evaluasi berkala manajemen.</p>
                </div>
                <div class="row g-3">
                    <div class="col-12 col-md-6 col-lg-4">
                        <div class="nb-card h-100 p-4">
                            <div class="saas-action-icon mb-3"><i class="bi bi-search" aria-hidden="true"></i></div>
                            <h3 class="h6 fw-bold mb-2">Audit SEO On-Page (21 Kaidah)</h3>
                            <p class="small text-muted mb-0">Pemeriksaan otomatis metadata, struktur heading H1–H3, canonical, internal link, alt gambar, dan teknis dengan sistem deduplikasi audit.</p>
                        </div>
                    </div>
                    <div class="col-12 col-md-6 col-lg-4">
                        <div class="nb-card h-100 p-4">
                            <div class="saas-action-icon mb-3"><i class="bi bi-google" aria-hidden="true"></i></div>
                            <h3 class="h6 fw-bold mb-2">Integrasi Google Search Console</h3>
                            <p class="small text-muted mb-0">Dukungan One-Click OAuth, Service Account, hingga fallback Import CSV dengan filter periode 1 Minggu sampai 1 Tahun.</p>
                        </div>
                    </div>
                    <div class="col-12 col-md-6 col-lg-4">
                        <div class="nb-card h-100 p-4">
                            <div class="saas-action-icon mb-3"><i class="bi bi-key-fill" aria-hidden="true"></i></div>
                            <h3 class="h6 fw-bold mb-2">Keyword Inventory &amp; SERP Tracking</h3>
                            <p class="small text-muted mb-0">Deteksi seluruh halaman website sendiri per keyword, pemetaan target artikel, serta pelacakan posisi mingguan dengan konteks lokasi dan perangkat.</p>
                        </div>
                    </div>
                    <div class="col-12 col-md-6 col-lg-4">
                        <div class="nb-card h-100 p-4">
                            <div class="saas-action-icon mb-3"><i class="bi bi-binoculars-fill" aria-hidden="true"></i></div>
                            <h3 class="h6 fw-bold mb-2">Competitor Intelligence Hub</h3>
                            <p class="small text-muted mb-0">Penemuan kompetitor organik, filter marketplace/direktori terpisah dari iklan, perbandingan konten side-by-side, dan deteksi perubahan halaman kompetitor.</p>
                        </div>
                    </div>
                    <div class="col-12 col-md-6 col-lg-4">
                        <div class="nb-card h-100 p-4">
                            <div class="saas-action-icon mb-3"><i class="bi bi-file-earmark-bar-graph-fill" aria-hidden="true"></i></div>
                            <h3 class="h6 fw-bold mb-2">Laporan PDF &amp; Excel Siap Presentasi</h3>
                            <p class="small text-muted mb-0">Laporan periode Mingguan, Bulanan, Tahunan, dan Kustom lengkap dengan sanitasi formula Excel yang aman untuk dibagikan ke direksi.</p>
                        </div>
                    </div>
                    <div class="col-12 col-md-6 col-lg-4">
                        <div class="nb-card h-100 p-4">
                            <div class="saas-action-icon mb-3"><i class="bi bi-shield-check" aria-hidden="true"></i></div>
                            <h3 class="h6 fw-bold mb-2">Keamanan &amp; Isolasi Multi-Perusahaan</h3>
                            <p class="small text-muted mb-0">Crawler berproteksi anti-SSRF, verifikasi kepemilikan website resmi, enkripsi kredensial server-side, dan audit log lengkap.</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- 5. How It Works --}}
        <section id="how-it-works" class="py-5 bg-white border-top border-bottom">
            <div class="container" style="max-width: 1080px;">
                <div class="text-center mx-auto mb-4" style="max-width: 680px;">
                    <h2 class="h3 fw-bold mb-2">Cara Kerja dalam 4 Langkah</h2>
                    <p class="small text-muted mb-0">Dari pendaftaran hingga laporan perbaikan artikel pertama dalam hitungan menit.</p>
                </div>
                <div class="row g-3">
                    @foreach ([
                        ['01', 'Buat Akun & Workspace', "Daftar dengan email kerja dan nomor telepon aktif, verifikasi OTP, dan aktifkan Free Trial {$trialDays} hari."],
                        ['02', 'Hubungkan Website', 'Masukkan domain website (WordPress atau custom), verifikasi kepemilikan, dan hubungkan Google Search Console.'],
                        ['03', 'Audit & Peta Keyword', 'Sistem mengaudit artikel secara on-demand, mengumpulkan keyword GSC, serta membandingkan halaman dengan kompetitor.'],
                        ['04', 'Perbaiki & Ekspor Laporan', 'Tindak lanjuti rekomendasi prioritas, validasi perubahan Before/After, lalu ekspor laporan PDF atau Excel.'],
                    ] as [$num, $title, $desc])
                        <div class="col-12 col-sm-6 col-lg-3">
                            <div class="nb-card h-100 p-3">
                                <span class="nb-badge nb-badge-primary mb-2 d-inline-block">Langkah {{ $num }}</span>
                                <h3 class="h6 fw-bold mb-1">{{ $title }}</h3>
                                <p class="small text-muted mb-0">{{ $desc }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- 6 & 7. Product Capabilities & Competitor Comparison --}}
        <section id="competitor-intel" class="py-5">
            <div class="container" style="max-width: 1080px;">
                <div class="row g-4 align-items-center">
                    <div class="col-12 col-lg-6">
                        <span class="nb-badge nb-badge-info mb-2 d-inline-block">Competitor &amp; Content Parity</span>
                        <h2 class="h3 fw-bold mb-3">Bandingkan Halaman Anda vs Kompetitor Secara Objektif</h2>
                        <p class="small text-muted mb-3">
                            Saat suatu keyword diperiksa melalui penyedia SERP terkonfigurasi, SEO TRACKER menampilkan posisi organik seluruh halaman website Anda sekaligus halaman kompetitor — dengan filter khusus untuk memisahkan Marketplace, Direktori, Media Sosial, dan Portal Berita tanpa mengklasifikasikan hasil organik sebagai iklan.
                        </p>
                        <ul class="small ps-3 mb-4 d-flex flex-column gap-2">
                            <li>Perbandingan langsung Title, Meta Description, struktur Heading H1–H3, dan internal links.</li>
                            <li>Deteksi celah topik (Content Gap) dan riwayat perubahan HTML mingguan kompetitor.</li>
                            <li>Pelabelan transparan <em>Not Found in Top N</em> apabila halaman belum masuk hasil teratas.</li>
                        </ul>
                        <a href="{{ route('register', ['plan' => 'free_trial']) }}" class="btn-nb btn-nb-primary btn-nb-sm">
                            Coba Analisis Kompetitor
                        </a>
                    </div>
                    <div class="col-12 col-lg-6">
                        <div class="nb-card p-4">
                            <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                                <span class="fw-bold small">Contoh Ringkasan Ruang Kerja SEO TRACKER</span>
                                <span class="nb-badge nb-badge-pass">Data Terstruktur</span>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <div class="p-3 border rounded bg-light">
                                        <div class="small text-muted">Cakupan Audit</div>
                                        <div class="fw-bold fs-5">21 Kaidah SEO</div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="p-3 border rounded bg-light">
                                        <div class="small text-muted">Sumber Data GSC</div>
                                        <div class="fw-bold fs-5">Clicks &amp; CTR</div>
                                    </div>
                                </div>
                            </div>
                            <div class="small text-muted">
                                <strong>Catatan Kejujuran Produk:</strong> SEO TRACKER menyajikan data pengukuran aktual dan rekomendasi perbaikan berbasis aturan; platform tidak menjanjikan peringkat #1 secara otomatis karena peringkat ditentukan sepenuhnya oleh algoritma mesin pencari.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- 8 & 9. Pricing Preview & Seven-Day Trial CTA --}}
        <section id="pricing" class="py-5 bg-white border-top border-bottom">
            <div class="container" style="max-width: 1080px;">
                <div class="text-center mx-auto mb-4" style="max-width: 680px;">
                    <h2 class="h3 fw-bold mb-2">Paket &amp; Free Trial {{ $trialDays }} Hari</h2>
                    <p class="small text-muted mb-0">
                        Mulai dengan Free Trial {{ $trialDays }} hari ({{ $trialMaxWebsites }} website, maksimal {{ $trialMaxArticles }} artikel). Upgrade kapan saja tanpa kehilangan data; masa tenggang {{ $graceDays }} hari tersedia apabila trial berakhir.
                    </p>
                </div>

                <div class="row g-3 justify-content-center">
                    @forelse ($activePlans ?? [] as $plan)
                        <div class="col-12 col-md-6 col-lg-4">
                            <div class="nb-card h-100 p-4 d-flex flex-column {{ $plan->is_trial_plan ? 'nb-card-accent' : '' }}">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h3 class="h5 fw-bold mb-0">{{ $plan->name }}</h3>
                                    @if ($plan->is_trial_plan)
                                        <span class="nb-badge nb-badge-primary">{{ $trialDays }} Hari</span>
                                    @endif
                                </div>
                                <div class="fs-4 fw-bold mb-2">
                                    @if ((int) $plan->price_amount <= 0)
                                        {{ $plan->is_trial_plan ? 'Gratis' : 'Hubungi Sales' }}
                                    @else
                                        {{ $plan->currency }} {{ number_format((int) $plan->price_amount) }}<span class="fs-6 fw-normal text-muted"> / {{ $plan->billing_cycle }}</span>
                                    @endif
                                </div>
                                <p class="small text-muted mb-3">{{ $plan->description }}</p>
                                <ul class="small ps-3 mb-4 d-flex flex-column gap-1">
                                    <li>Website: <strong>{{ $plan->max_websites !== null ? number_format($plan->max_websites) : 'Unlimited' }}</strong></li>
                                    <li>Artikel: <strong>{{ $plan->max_articles !== null ? number_format($plan->max_articles) : 'Unlimited' }}</strong></li>
                                    <li>Anggota Tim: <strong>{{ $plan->max_users !== null ? number_format($plan->max_users) : 'Unlimited' }}</strong></li>
                                    <li>Kredit AI / Bulan: <strong>{{ $plan->ai_credits_monthly !== null ? number_format($plan->ai_credits_monthly) : 'Unlimited' }}</strong></li>
                                </ul>
                                <div class="mt-auto">
                                    <a href="{{ route('register', ['plan' => $plan->code]) }}" class="btn-nb {{ $plan->is_trial_plan ? 'btn-nb-primary' : '' }} w-100">
                                        {{ $plan->is_trial_plan ? "Mulai Free Trial {$trialDays} Hari" : 'Pilih Paket Ini' }}
                                    </a>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="col-12 col-md-8 col-lg-5">
                            <div class="nb-card nb-card-accent p-4 text-center">
                                <h3 class="h5 fw-bold mb-2">Free Trial {{ $trialDays }} Hari</h3>
                                <p class="small text-muted mb-3">Evaluasi penuh untuk {{ $trialMaxWebsites }} website dan hingga {{ $trialMaxArticles }} artikel tanpa kartu kredit.</p>
                                <a href="{{ route('register', ['plan' => 'free_trial']) }}" class="btn-nb btn-nb-primary w-100">Mulai Free Trial</a>
                            </div>
                        </div>
                    @endforelse
                </div>
            </div>
        </section>

        {{-- 10. FAQ --}}
        <section id="faq" class="py-5">
            <div class="container" style="max-width: 820px;">
                <h2 class="h3 fw-bold text-center mb-4">Pertanyaan yang Sering Diajukan</h2>
                <div class="d-flex flex-column gap-2">
                    @foreach ([
                        ["Apa yang didapatkan selama Free Trial {$trialDays} hari?", "Anda mendapatkan {$trialMaxWebsites} website, kuota analisis hingga {$trialMaxArticles} artikel kanonik, Technical SEO Audit 21 kaidah, Keyword Inventory, Competitor Discovery, Dashboard, serta ekspor laporan dasar."],
                        ['Apakah data hilang jika saya upgrade sebelum atau selama masa tenggang?', "Tidak. Jika Anda melakukan upgrade selama masa trial atau masa tenggang ({$graceDays} hari setelah trial berakhir), jadwal penghapusan otomatis dibatalkan dan 100% data website, artikel, audit, serta keyword tetap utuh."],
                        ['Apakah website wajib menggunakan WordPress atau plugin Yoast?', 'Tidak wajib. SEO TRACKER mendukung WordPress maupun website custom (Laravel, Next.js, React, PHP, HTML Statis) dan tetap dapat menganalisis halaman tanpa plugin Yoast.'],
                        ['Bagaimana keamanan kredensial Google Search Console dan privasi nomor telepon?', 'Kredensial disimpan terenkripsi di server (tidak pernah dikirim ke browser), dan nomor telepon/data pribadi diproses sesuai kebijakan privasi UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi. Persetujuan pemasaran bersifat opsional dan terpisah dari Ketentuan Layanan.'],
                    ] as [$q, $a])
                        <details class="nb-card p-3">
                            <summary class="fw-bold small" style="cursor: pointer;">{{ $q }}</summary>
                            <p class="small text-muted mb-0 mt-2">{{ $a }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- 11. Final CTA --}}
        <section class="py-5 bg-white border-top">
            <div class="container text-center" style="max-width: 720px;">
                <h2 class="h3 fw-bold mb-2">Siap Memantau SEO Perusahaan Secara Terstruktur?</h2>
                <p class="small text-muted mb-4">
                    Mulai evaluasi selama {{ $trialDays }} hari dengan setup cepat dan dukungan tim kami.
                </p>
                <div class="d-flex flex-wrap justify-content-center gap-2">
                    <a href="{{ route('register', ['plan' => 'free_trial']) }}" class="btn-nb btn-nb-primary px-4 py-2">
                        Start Free Trial {{ $trialDays }} Hari
                    </a>
                    <a href="{{ route('login') }}" class="btn-nb px-4 py-2">
                        Masuk / Contact Support
                    </a>
                </div>
            </div>
        </section>
    </main>

    {{-- 12. Footer --}}
    <footer class="py-4 border-top bg-light">
        <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2 small text-muted">
            <span>&copy; {{ date('Y') }} {{ config('app.name', 'SEO TRACKER') }} &middot; Platform Pemantauan SEO SaaS</span>
            <div class="d-flex gap-3">
                <a href="{{ route('legal.terms') }}" class="text-muted text-decoration-underline">Ketentuan Layanan</a>
                <a href="{{ route('legal.privacy') }}" class="text-muted text-decoration-underline">Kebijakan Privasi</a>
                <a href="{{ route('login') }}" class="text-muted text-decoration-underline">Masuk</a>
                <a href="{{ route('register') }}" class="text-muted text-decoration-underline">Daftar</a>
            </div>
        </div>
    </footer>
</body>
</html>
