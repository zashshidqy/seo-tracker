@extends('layouts.guest')

@section('title', 'Ketentuan Layanan')

@section('content')
    <div class="container py-4" style="max-width: 780px;">
        <div class="nb-card">
            <div class="nb-card-header nb-card-header-accent d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <x-nb.brand-logo size="sm" />
                    <h1 class="nb-card-title fs-5 mb-0">Ketentuan Layanan — {{ config('app.name', 'SEO TRACKER') }}</h1>
                </div>
                <a href="{{ route('login') }}" class="btn-nb btn-nb-sm">Kembali</a>
            </div>
            <div class="nb-card-body">
                <p class="small text-muted">Terakhir diperbarui: {{ now()->format('d M Y') }}</p>

                <h2 class="h6 fw-bold mt-3">1. Ruang Lingkup Layanan</h2>
                <p class="small">SEO TRACKER menyediakan platform Software-as-a-Service (SaaS) untuk audit SEO on-page, pemantauan performa Google Search Console resmi, pengelolaan inventaris keyword, dan pelaporan SEO multi-perusahaan.</p>

                <h2 class="h6 fw-bold mt-3">2. Akun, Perusahaan &amp; Isolasi Data</h2>
                <p class="small">Setiap perusahaan bertanggung jawab atas keamanan kredensial anggota tim serta kepemilikan sah terhadap website yang didaftarkan. Data website, artikel, hasil audit, dan keyword dipisahkan secara ketat per perusahaan.</p>

                <h2 class="h6 fw-bold mt-3">3. Integrasi Google Search Console</h2>
                <p class="small">Aplikasi tidak pernah meminta password akun Google Anda. Akses Google Search Console dilakukan melalui OAuth 2.0 resmi, Google Service Account yang diberi izin oleh pemilik properti, atau impor CSV manual oleh pengguna.</p>

                <h2 class="h6 fw-bold mt-3">4. Langganan, Trial &amp; Retensi Data</h2>
                <p class="small">Paket Free Trial diberikan untuk evaluasi fitur sesuai kuota aktif. Apabila masa percobaan atau langganan berakhir, data historis perusahaan tetap disimpan sesuai kebijakan retensi dan dapat diekspor oleh Company Admin tanpa penghapusan paksa otomatis.</p>

                <h2 class="h6 fw-bold mt-3">5. Batasan Jaminan</h2>
                <p class="small">SEO TRACKER menyajikan metrik resmi dari Google Search Console dan hasil analisis teknis on-page. Rekomendasi optimasi tidak menjamin peringkat tertentu pada mesin pencari Google.</p>
            </div>
        </div>
    </div>
@endsection
