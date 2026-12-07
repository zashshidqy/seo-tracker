@extends('layouts.app')

@section('title', 'Profil Saya')
@section('breadcrumb', 'SEO TRACKER / Management / Profil Saya')
@section('page_title', 'Profil & Keamanan Akun')

@section('content')
    <div class="row g-4">
        <div class="col-12 col-lg-5">
            <div class="nb-card">
                <div class="nb-card-header nb-card-header-accent">
                    <h2 class="nb-card-title">Informasi Akun</h2>
                </div>
                <div class="nb-card-body">
                    <dl class="row mb-0 g-3 small">
                        <dt class="col-4 text-muted">Nama</dt>
                        <dd class="col-8 fw-bold mb-0">{{ $user->name }}</dd>

                        <dt class="col-4 text-muted">Email</dt>
                        <dd class="col-8 fw-semibold mb-0">{{ $user->email }}</dd>

                        <dt class="col-4 text-muted">Role</dt>
                        <dd class="col-8 mb-0">
                            <span class="nb-badge nb-badge-primary">{{ $user->role?->label() }}</span>
                        </dd>

                        <dt class="col-4 text-muted">Status</dt>
                        <dd class="col-8 mb-0">
                            @if ($user->isActive())
                                <span class="nb-badge nb-badge-pass">
                                    <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                                    Aktif
                                </span>
                            @else
                                <span class="nb-badge nb-badge-fail">
                                    <i class="bi bi-x-circle-fill" aria-hidden="true"></i>
                                    Nonaktif
                                </span>
                            @endif
                        </dd>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <div class="nb-card">
                <div class="nb-card-header">
                    <h2 class="nb-card-title">Ubah Password</h2>
                </div>
                <div class="nb-card-body">
                    <form method="POST" action="{{ route('profile.password.update') }}" data-submit-lock>
                        @csrf
                        @method('PUT')

                        <div class="mb-3">
                            <label for="current_password" class="nb-label">Password Saat Ini</label>
                            <input
                                id="current_password"
                                type="password"
                                name="current_password"
                                class="form-control nb-input @error('current_password') is-invalid @enderror"
                                required
                                autocomplete="current-password"
                            >
                            @error('current_password')
                                <div class="nb-error-text" role="alert">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label for="password" class="nb-label">Password Baru</label>
                            <input
                                id="password"
                                type="password"
                                name="password"
                                class="form-control nb-input @error('password') is-invalid @enderror"
                                required
                                autocomplete="new-password"
                            >
                            <div class="nb-help-text">Minimal 8 karakter. Gunakan kombinasi huruf, angka, dan simbol.</div>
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
                            >
                        </div>

                        <button
                            type="submit"
                            class="btn-nb btn-nb-primary"
                            data-loading-text="Menyimpan..."
                        >
                            <i class="bi bi-key-fill" aria-hidden="true"></i>
                            <span>Simpan Password Baru</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
