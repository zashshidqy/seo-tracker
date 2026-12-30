@extends('layouts.guest')

@section('title', 'Buat Password Baru')

@section('content')
    <div class="nb-auth-card">
        <div class="nb-card">
            <div class="nb-card-header nb-card-header-accent">
                <div class="d-flex align-items-center gap-3">
                    <x-nb.brand-logo size="lg" />
                    <div class="min-w-0">
                        <h1 class="nb-card-title fs-5 mb-0">Buat Password Baru</h1>
                        <div class="small fw-semibold">Langkah 3 dari 3 — Selesaikan Pemulihan</div>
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
                    Buat password baru untuk <strong>{{ $email }}</strong>. Setelah disimpan, sesi login lama pada perangkat lain akan otomatis diakhiri.
                </p>

                <form method="POST" action="{{ route('password.otp.reset') }}" data-submit-lock novalidate>
                    @csrf

                    <div class="mb-3">
                        <label for="password" class="nb-label">Password Baru</label>
                        <input
                            id="password"
                            type="password"
                            name="password"
                            class="form-control nb-input @error('password') is-invalid @enderror"
                            required
                            autofocus
                            autocomplete="new-password"
                            placeholder="Minimal 8 karakter"
                        >
                        @error('password')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-4">
                        <label for="password_confirmation" class="nb-label">Konfirmasi Password Baru</label>
                        <input
                            id="password_confirmation"
                            type="password"
                            name="password_confirmation"
                            class="form-control nb-input"
                            required
                            autocomplete="new-password"
                            placeholder="Ulangi password baru"
                        >
                    </div>

                    <button type="submit" class="btn-nb btn-nb-primary w-100 py-2" data-loading-text="Menyimpan...">
                        <i class="bi bi-key-fill" aria-hidden="true"></i>
                        <span>Simpan Password Baru</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
@endsection
