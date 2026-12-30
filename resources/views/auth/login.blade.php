@extends('layouts.guest')

@section('title', 'Masuk')

@section('content')
    <div class="nb-auth-card">
        <div class="nb-card">
            <div class="nb-card-header nb-card-header-accent">
                <div class="d-flex align-items-center gap-3">
                    <x-nb.brand-logo size="lg" />
                    <div class="min-w-0">
                        <h1 class="nb-card-title fs-5 mb-0">{{ config('app.name', 'SEO TRACKER') }}</h1>
                        <div class="small fw-semibold">Google Search Performance &amp; Article SEO Audit</div>
                    </div>
                </div>
            </div>

            <div class="nb-card-body">
                <p class="small text-muted mb-4">
                    Masuk ke workspace {{ config('app.name', 'SEO TRACKER') }} untuk mengelola audit SEO, website, dan performa Google Search Console.
                </p>

                @if (! empty($maintenanceStatus['enabled']))
                    <div class="nb-alert nb-alert-warning mb-3" role="status">
                        <i class="bi bi-tools flex-shrink-0" aria-hidden="true"></i>
                        <span>
                            <strong>Mode Pemeliharaan Aktif:</strong> Saat ini hanya akun Administrator yang dapat mengakses dashboard.
                        </span>
                    </div>
                @endif

                @if (session('status'))
                    <div class="nb-alert nb-alert-pass mb-3" role="status">
                        <i class="bi bi-check-circle-fill flex-shrink-0" aria-hidden="true"></i>
                        <span>{{ session('status') }}</span>
                    </div>
                @endif

                @if (session('error'))
                    <div class="nb-alert nb-alert-fail mb-3" role="alert">
                        <i class="bi bi-exclamation-octagon-fill flex-shrink-0" aria-hidden="true"></i>
                        <span>{{ session('error') }}</span>
                    </div>
                @endif

                <form method="POST" action="{{ route('login.store') }}" data-submit-lock novalidate>
                    @csrf

                    <div class="mb-3">
                        <label for="email" class="nb-label">Email</label>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value="{{ old('email') }}"
                            class="form-control nb-input @error('email') is-invalid @enderror"
                            required
                            autofocus
                            autocomplete="username"
                            placeholder="nama@perusahaan.com"
                        >
                        @error('email')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label for="password" class="nb-label mb-0">Password</label>
                            <a href="{{ route('password.request') }}" class="small fw-semibold text-decoration-underline">Lupa password?</a>
                        </div>
                        <div class="input-group">
                            <input
                                id="password"
                                type="password"
                                name="password"
                                class="form-control nb-input @error('password') is-invalid @enderror"
                                required
                                autocomplete="current-password"
                                placeholder="Masukkan password akun"
                            >
                            <button
                                type="button"
                                class="btn-nb btn-nb-sm"
                                data-password-toggle="password"
                                aria-label="Tampilkan atau sembunyikan password"
                                aria-pressed="false"
                            >
                                <i class="bi bi-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                        @error('password')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-4 form-check">
                        <input
                            id="remember"
                            type="checkbox"
                            name="remember"
                            value="1"
                            class="form-check-input nb-checkbox"
                            @checked(old('remember'))
                        >
                        <label for="remember" class="form-check-label small fw-semibold">
                            Ingat sesi saya di perangkat ini
                        </label>
                    </div>

                    <button
                        type="submit"
                        class="btn-nb btn-nb-primary w-100 py-2"
                        data-loading-text="Memverifikasi..."
                    >
                        <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>
                        <span>Masuk ke Dashboard</span>
                    </button>
                </form>

                <div class="mt-3 text-center small">
                    Belum punya akun perusahaan?
                    <a href="{{ route('register') }}" class="fw-bold text-decoration-underline">Daftar &amp; Mulai Free Trial</a>
                </div>

                <div class="mt-3 pt-3 border-top border-dark small text-muted">
                    <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>
                    Aplikasi tidak pernah meminta password akun Google Anda. Koneksi Google Search Console hanya menggunakan OAuth 2.0 resmi.
                    <div class="mt-1">
                        <a href="{{ route('legal.terms') }}" class="text-muted text-decoration-underline me-2">Ketentuan Layanan</a>
                        <a href="{{ route('legal.privacy') }}" class="text-muted text-decoration-underline">Kebijakan Privasi</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
