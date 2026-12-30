@extends('layouts.guest')

@section('title', 'Verifikasi OTP Lupa Password')

@section('content')
    <div class="nb-auth-card">
        <div class="nb-card">
            <div class="nb-card-header nb-card-header-accent">
                <div class="d-flex align-items-center gap-3">
                    <x-nb.brand-logo size="lg" />
                    <div class="min-w-0">
                        <h1 class="nb-card-title fs-5 mb-0">Verifikasi Kode OTP</h1>
                        <div class="small fw-semibold">Langkah 2 dari 3 — Konfirmasi Kode Pemulihan</div>
                    </div>
                </div>
            </div>

            <div class="nb-card-body">
                @if (session('status'))
                    <div class="nb-alert nb-alert-pass mb-3" role="status">
                        <i class="bi bi-check-circle-fill flex-shrink-0" aria-hidden="true"></i>
                        <span>{{ session('status') }}</span>
                    </div>
                @endif

                <p class="small text-muted mb-3">
                    Masukkan kode OTP 6 digit yang dikirim ke <strong>{{ $maskedEmail ?? $email }}</strong>. Maksimal 5 percobaan per kode.
                </p>

                <form method="POST" action="{{ route('password.otp.verify') }}" data-submit-lock novalidate>
                    @csrf

                    <div class="mb-4">
                        <label for="otp" class="nb-label">Kode OTP (6 Digit)</label>
                        <input
                            id="otp"
                            type="text"
                            name="otp"
                            inputmode="numeric"
                            pattern="[0-9]{6}"
                            maxlength="6"
                            autocomplete="one-time-code"
                            data-otp-input
                            class="form-control nb-input text-center fw-bold fs-4 @error('otp') is-invalid @enderror"
                            style="letter-spacing: 0.45em;"
                            required
                            autofocus
                            placeholder="000000"
                        >
                        @error('otp')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <button type="submit" class="btn-nb btn-nb-primary w-100 py-2" data-loading-text="Memeriksa...">
                        <i class="bi bi-check2-circle" aria-hidden="true"></i>
                        <span>Lanjutkan ke Reset Password</span>
                    </button>
                </form>

                <div class="mt-4 pt-3 border-top border-dark d-flex justify-content-between align-items-center small">
                    <a href="{{ route('password.request') }}" class="fw-semibold text-decoration-underline">Minta ulang OTP</a>
                    <a href="{{ route('login') }}" class="fw-semibold text-decoration-underline">Kembali ke Masuk</a>
                </div>
            </div>
        </div>
    </div>
@endsection
