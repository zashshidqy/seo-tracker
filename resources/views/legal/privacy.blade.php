@extends('layouts.guest')

@section('title', 'Kebijakan Privasi')

@section('content')
    <div class="container py-4" style="max-width: 780px;">
        <div class="nb-card">
            <div class="nb-card-header nb-card-header-accent d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <x-nb.brand-logo size="sm" />
                    <h1 class="nb-card-title fs-5 mb-0">Kebijakan Privasi — {{ config('app.name', 'SEO TRACKER') }}</h1>
                </div>
                <a href="{{ route('login') }}" class="btn-nb btn-nb-sm">Kembali</a>
            </div>
            <div class="nb-card-body">
                <p class="small text-muted">Terakhir diperbarui: {{ now()->format('d M Y') }}</p>

                <h2 class="h6 fw-bold mt-3">1. Data yang Kami Kumpulkan</h2>
                <p class="small">Kami memproses nama, alamat email, informasi workspace perusahaan, daftar URL website yang Anda daftarkan, hasil audit SEO, serta data performa Google Search Console yang Anda hubungkan secara sadar.</p>

                <h2 class="h6 fw-bold mt-3">2. Keamanan Kredensial &amp; Enkripsi</h2>
                <p class="small">Password akun disimpan menggunakan hash satu arah yang kuat. Kode OTP email disimpan dalam bentuk hash HMAC-SHA256, memiliki masa berlaku singkat, dan tidak pernah dicatat dalam log aplikasi. Token OAuth dan kredensial penyedia email disimpan terenkripsi pada server.</p>

                <h2 class="h6 fw-bold mt-3">3. Isolasi Multi-Tenant</h2>
                <p class="small">Data antarperusahaan dipisahkan di tingkat database dan otorisasi backend. Anggota satu perusahaan tidak dapat melihat atau mengekspor data perusahaan lain.</p>

                <h2 class="h6 fw-bold mt-3">4. Hak Ekspor &amp; Pengelolaan Data</h2>
                <p class="small">Company Admin dapat mengekspor ringkasan data perusahaan melalui menu Company Settings dan mengelola akses anggota tim kapan saja.</p>
            </div>
        </div>
    </div>
@endsection
