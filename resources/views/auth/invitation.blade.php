@extends('layouts.guest')

@section('title', 'Undangan Tim Perusahaan')

@section('content')
    <div class="nb-auth-card">
        <div class="nb-card">
            <div class="nb-card-header nb-card-header-accent">
                <div class="d-flex align-items-center gap-3">
                    <x-nb.brand-logo size="lg" />
                    <div class="min-w-0">
                        <h1 class="nb-card-title fs-5 mb-0">Undangan Workspace</h1>
                        <div class="small fw-semibold">{{ config('app.name', 'SEO TRACKER') }}</div>
                    </div>
                </div>
            </div>

            <div class="nb-card-body">
                @if ($invalidReason)
                    <div class="nb-alert nb-alert-fail mb-4" role="alert">
                        <i class="bi bi-exclamation-octagon-fill flex-shrink-0" aria-hidden="true"></i>
                        <span>{{ $invalidReason }}</span>
                    </div>
                    <a href="{{ route('login') }}" class="btn-nb btn-nb-primary w-100">Kembali ke Halaman Masuk</a>
                @else
                    <div class="p-3 mb-4 rounded border border-dark bg-light">
                        <div class="small text-muted">Anda diundang bergabung ke:</div>
                        <div class="fw-bold fs-5">{{ $invitation->company->name }}</div>
                        <div class="small mt-1">
                            Email: <strong>{{ $invitation->email }}</strong> &bull;
                            Role: <x-nb.badge variant="info">{{ $invitation->role->label() }}</x-nb.badge>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('invitations.accept', ['token' => $token]) }}" data-submit-lock>
                        @csrf

                        @if ($existingUser === null)
                            <div class="mb-3">
                                <label for="name" class="nb-label">Nama Lengkap</label>
                                <input id="name" type="text" name="name" value="{{ old('name') }}" class="form-control nb-input @error('name') is-invalid @enderror" required autofocus>
                                @error('name')
                                    <div class="nb-error-text">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="mb-3">
                                <label for="password" class="nb-label">Buat Password Akun</label>
                                <input id="password" type="password" name="password" class="form-control nb-input @error('password') is-invalid @enderror" required placeholder="Minimal 8 karakter">
                                @error('password')
                                    <div class="nb-error-text">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="mb-4">
                                <label for="password_confirmation" class="nb-label">Konfirmasi Password</label>
                                <input id="password_confirmation" type="password" name="password_confirmation" class="form-control nb-input" required>
                            </div>
                        @else
                            <p class="small text-muted mb-4">
                                Akun untuk <strong>{{ $existingUser->email }}</strong> sudah terdaftar. Klik tombol di bawah untuk langsung bergabung ke workspace <strong>{{ $invitation->company->name }}</strong>.
                            </p>
                        @endif

                        <button type="submit" class="btn-nb btn-nb-primary w-100 py-2" data-loading-text="Memproses...">
                            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                            <span>Terima Undangan &amp; Masuk Workspace</span>
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>
@endsection
