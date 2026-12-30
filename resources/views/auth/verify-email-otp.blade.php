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
                        <div class="small fw-semibold">Masukkan Kode OTP 6 Digit</div>
                    </div>
                </div>
            </div>

            <div class="nb-card-body">
                <p class="small text-muted mb-3">
                    Kami telah mengirimkan kode verifikasi 6 digit ke <strong>{{ $email }}</strong>. Kode berlaku selama 10 menit dan hanya dapat digunakan sekali.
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

                    <button type="submit" class="btn-nb btn-nb-primary w-100 py-2" data-loading-text="Memverifikasi...">
                        <i class="bi bi-shield-check" aria-hidden="true"></i>
                        <span>Verifikasi Email</span>
                    </button>
                </form>

                <div class="mt-3 d-flex flex-wrap align-items-center justify-content-between gap-2 pt-3 border-top border-dark">
                    <form method="POST" action="{{ route('verification.otp.resend') }}">
                        @csrf
                        <button type="submit" class="btn-nb btn-nb-sm" @disabled($cooldown > 0)>
                            <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                            <span>{{ $cooldown > 0 ? "Kirim ulang ({$cooldown}d)" : 'Kirim Ulang Kode OTP' }}</span>
                        </button>
                    </form>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn-nb btn-nb-sm">
                            <i class="bi bi-box-arrow-left" aria-hidden="true"></i>
                            <span>Keluar</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
