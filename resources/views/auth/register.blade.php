@extends('layouts.guest')

@section('title', 'Daftar Akun')

@section('content')
    <div class="nb-auth-card">
        <div class="nb-card">
            <div class="nb-card-header nb-card-header-accent">
                <div class="d-flex align-items-center gap-3">
                    <x-nb.brand-logo size="lg" />
                    <div class="min-w-0">
                        <h1 class="nb-card-title fs-5 mb-0">Buat Akun {{ config('app.name', 'SEO TRACKER') }}</h1>
                        <div class="small fw-semibold">Mulai Free Trial 14 Hari untuk Website Perusahaan Anda</div>
                    </div>
                </div>
            </div>

            <div class="nb-card-body">
                <p class="small text-muted mb-4">
                    Daftarkan akun untuk membuat workspace perusahaan, menambahkan website, dan memantau performa Google Search Console.
                </p>

                @if (session('error'))
                    <div class="nb-alert nb-alert-fail mb-3" role="alert">
                        <i class="bi bi-exclamation-octagon-fill flex-shrink-0" aria-hidden="true"></i>
                        <span>{{ session('error') }}</span>
                    </div>
                @endif

                <form method="POST" action="{{ route('register.store') }}" data-submit-lock novalidate>
                    @csrf

                    <div class="mb-3">
                        <label for="name" class="nb-label">Nama Lengkap</label>
                        <input
                            id="name"
                            type="text"
                            name="name"
                            value="{{ old('name') }}"
                            class="form-control nb-input @error('name') is-invalid @enderror"
                            required
                            autofocus
                            autocomplete="name"
                            placeholder="Nama lengkap Anda"
                        >
                        @error('name')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="email" class="nb-label">Email Kerja</label>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value="{{ old('email') }}"
                            class="form-control nb-input @error('email') is-invalid @enderror"
                            required
                            autocomplete="email"
                            placeholder="nama@perusahaan.com"
                        >
                        @error('email')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="password" class="nb-label">Password</label>
                        <input
                            id="password"
                            type="password"
                            name="password"
                            class="form-control nb-input @error('password') is-invalid @enderror"
                            required
                            autocomplete="new-password"
                            placeholder="Minimal 8 karakter"
                        >
                        @error('password')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="password_confirmation" class="nb-label">Konfirmasi Password</label>
                        <input
                            id="password_confirmation"
                            type="password"
                            name="password_confirmation"
                            class="form-control nb-input"
                            required
                            autocomplete="new-password"
                            placeholder="Ulangi password"
                        >
                    </div>

                    <div class="mb-4 form-check">
                        <input
                            id="accept_terms"
                            type="checkbox"
                            name="accept_terms"
                            value="1"
                            class="form-check-input nb-checkbox @error('accept_terms') is-invalid @enderror"
                            @checked(old('accept_terms'))
                            required
                        >
                        <label for="accept_terms" class="form-check-label small">
                            Saya menyetujui
                            <a href="{{ route('legal.terms') }}" target="_blank" class="fw-semibold text-decoration-underline">Ketentuan Layanan</a>
                            dan
                            <a href="{{ route('legal.privacy') }}" target="_blank" class="fw-semibold text-decoration-underline">Kebijakan Privasi</a>.
                        </label>
                        @error('accept_terms')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <button type="submit" class="btn-nb btn-nb-primary w-100 py-2" data-loading-text="Membuat akun...">
                        <i class="bi bi-person-plus-fill" aria-hidden="true"></i>
                        <span>Daftar &amp; Kirim Kode OTP</span>
                    </button>
                </form>

                <div class="mt-4 pt-3 border-top border-dark text-center small">
                    Sudah memiliki akun?
                    <a href="{{ route('login') }}" class="fw-bold text-decoration-underline">Masuk di sini</a>
                </div>
            </div>
        </div>
    </div>
@endsection
