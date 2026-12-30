@extends('layouts.guest')

@section('title', 'Lupa Password')

@section('content')
    <div class="nb-auth-card">
        <div class="nb-card">
            <div class="nb-card-header nb-card-header-accent">
                <div class="d-flex align-items-center gap-3">
                    <x-nb.brand-logo size="lg" />
                    <div class="min-w-0">
                        <h1 class="nb-card-title fs-5 mb-0">Pemulihan Password</h1>
                        <div class="small fw-semibold">Langkah 1 dari 3 — Kirim Kode OTP ke Email</div>
                    </div>
                </div>
            </div>

            <div class="nb-card-body">
                <p class="small text-muted mb-4">
                    Masukkan alamat email akun Anda. Jika email terdaftar dan aktif, kami akan mengirimkan kode OTP 6 digit untuk memverifikasi identitas Anda.
                </p>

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

                <form method="POST" action="{{ route('password.otp.send') }}" data-submit-lock novalidate>
                    @csrf

                    <div class="mb-4">
                        <label for="email" class="nb-label">Email Akun</label>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value="{{ old('email') }}"
                            class="form-control nb-input @error('email') is-invalid @enderror"
                            required
                            autofocus
                            autocomplete="email"
                            placeholder="nama@perusahaan.com"
                        >
                        @error('email')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <button type="submit" class="btn-nb btn-nb-primary w-100 py-2" data-loading-text="Mengirim kode...">
                        <i class="bi bi-envelope-check-fill" aria-hidden="true"></i>
                        <span>Kirim Kode OTP Pemulihan</span>
                    </button>
                </form>

                <div class="mt-4 pt-3 border-top border-dark text-center small">
                    Ingat password Anda?
                    <a href="{{ route('login') }}" class="fw-bold text-decoration-underline">Kembali ke halaman Masuk</a>
                </div>
            </div>
        </div>
    </div>
@endsection
