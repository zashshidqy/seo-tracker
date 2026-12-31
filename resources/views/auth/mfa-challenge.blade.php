@extends('layouts.guest')

@section('title', 'Verifikasi MFA Master Admin')

@section('content')
    <div class="nb-auth-card">
        <div class="nb-card">
            <div class="nb-card-header nb-card-header-accent">
                <div class="d-flex align-items-center gap-3">
                    <x-nb.brand-logo size="lg" />
                    <div class="min-w-0">
                        <h1 class="nb-card-title fs-5 mb-0">Verifikasi Keamanan MFA</h1>
                        <div class="small fw-semibold">Master Admin Console</div>
                    </div>
                </div>
            </div>

            <div class="nb-card-body">
                @if (session('error'))
                    <div class="nb-alert nb-alert-fail mb-3" role="alert">
                        <i class="bi bi-exclamation-octagon-fill flex-shrink-0" aria-hidden="true"></i>
                        <span>{{ session('error') }}</span>
                    </div>
                @endif

                <p class="small text-muted mb-3">
                    Masukkan kode 6 digit dari aplikasi authenticator Anda, atau salah satu recovery code (format <code>XXXX-XXXX</code>).
                </p>

                <form method="POST" action="{{ route('mfa.challenge.verify') }}" data-submit-lock>
                    @csrf
                    <div class="mb-4">
                        <label for="code" class="nb-label">Kode Authenticator / Recovery Code</label>
                        <input
                            id="code"
                            type="text"
                            name="code"
                            value="{{ old('code') }}"
                            class="form-control nb-input font-monospace @error('code') is-invalid @enderror"
                            required
                            autofocus
                            autocomplete="one-time-code"
                            placeholder="123456 atau ABCD-1234"
                        >
                        @error('code')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <button type="submit" class="btn-nb btn-nb-primary w-100 py-2" data-loading-text="Memverifikasi...">
                        <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                        <span>Verifikasi &amp; Masuk Console</span>
                    </button>
                </form>

                <div class="mt-3 text-center small">
                    <a href="{{ route('login') }}" class="text-muted text-decoration-underline">Kembali ke Login</a>
                </div>
            </div>
        </div>
    </div>
@endsection
