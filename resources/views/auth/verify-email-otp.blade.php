@extends('layouts.guest')

@section('title', 'Verifikasi Email OTP')

@section('content')
    <div class="nb-auth-card">
        <div class="nb-card">
            <div class="nb-card-header nb-card-header-accent">
                <div class="d-flex align-items-center gap-3">
                    <x-nb.brand-logo size="lg" />
                    <div class="min-w-0">
                        <h1 class="nb-card-title fs-5 mb-0">Verifikasi Email Anda</h1>
                        <div class="small text-muted">Masukkan Kode OTP 6 Digit</div>
                    </div>
                </div>
            </div>

            <div class="nb-card-body">
                <p class="small text-muted mb-3">
                    Masukkan kode verifikasi 6 digit yang dikirim ke <strong>{{ $maskedEmail ?? $email }}</strong>. Kode berlaku 10 menit dan hanya dapat digunakan sekali.
                </p>

                @if (isset($latestDelivery) && $latestDelivery && in_array($latestDelivery->status, ['log_only', 'failed'], true))
                    <div class="nb-alert nb-alert-warning mb-3" role="alert">
                        <i class="bi bi-exclamation-triangle-fill flex-shrink-0" aria-hidden="true"></i>
                        <div class="small">
                            <strong>Status Pengiriman Email: {{ $latestDelivery->status === 'log_only' ? 'Mode Lokal (Belum Terkirim ke Gmail)' : 'Gagal di Provider' }}</strong><br>
                            {{ $latestDelivery->error_message ?: 'Pengiriman email mengalami kendala. Silakan coba kirim ulang setelah provider aktif.' }}
                        </div>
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

                <form method="POST" action="{{ route('verification.otp.verify') }}" data-submit-lock novalidate>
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
                        <div class="small text-muted mt-1">Anda dapat menempel (paste) langsung 6 digit kode dari email.</div>
                        @error('otp')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <button type="submit" class="btn-nb btn-nb-primary w-100 py-2" data-loading-text="Memverifikasi...">
                        <i class="bi bi-shield-check" aria-hidden="true"></i>
                        <span>Verifikasi Email</span>
                    </button>
                </form>

                <div class="mt-3 d-flex flex-wrap align-items-center justify-content-between gap-2 pt-3 border-top">
                    <form method="POST" action="{{ route('verification.otp.resend') }}" data-submit-lock>
                        @csrf
                        <button
                            type="submit"
                            class="btn-nb btn-nb-sm"
                            data-resend-countdown="{{ (int) $cooldown }}"
                            @disabled($cooldown > 0)
                        >
                            <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                            <span data-resend-label>{{ $cooldown > 0 ? "Kirim ulang ({$cooldown}d)" : 'Kirim Ulang Kode OTP' }}</span>
                        </button>
                    </form>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn-nb btn-nb-sm">
                            <i class="bi bi-box-arrow-left" aria-hidden="true"></i>
                            <span>Ganti Akun / Keluar</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
