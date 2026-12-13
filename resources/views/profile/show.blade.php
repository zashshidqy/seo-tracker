@extends('layouts.app')

@section('title', 'Profil Saya')
@section('breadcrumb', 'SEO TRACKER / Configuration / Profil Saya')
@section('page_title', 'Profil & Keamanan Akun')

@section('content')
    <div class="row g-4">
        <div class="col-12 col-lg-5">
            <x-nb.card title="Informasi Akun" :accent="true">
                <dl class="row mb-0 g-3 small">
                    <dt class="col-4 text-muted">Nama</dt>
                    <dd class="col-8 fw-bold mb-0">{{ $user->name }}</dd>

                    <dt class="col-4 text-muted">Email</dt>
                    <dd class="col-8 fw-semibold mb-0">{{ $user->email }}</dd>

                    <dt class="col-4 text-muted">Role</dt>
                    <dd class="col-8 mb-0">
                        <x-nb.badge variant="primary" icon="bi-shield-check">
                            {{ $user->role?->label() }}
                        </x-nb.badge>
                    </dd>

                    <dt class="col-4 text-muted">Status</dt>
                    <dd class="col-8 mb-0">
                        @if ($user->isActive())
                            <x-nb.badge variant="pass">Aktif</x-nb.badge>
                        @else
                            <x-nb.badge variant="fail">Nonaktif</x-nb.badge>
                        @endif
                    </dd>
                </dl>
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-7">
            <x-nb.card title="Ubah Password">
                <form method="POST" action="{{ route('profile.password.update') }}" data-submit-lock>
                    @csrf
                    @method('PUT')

                    <x-nb.input
                        name="current_password"
                        type="password"
                        label="Password Saat Ini"
                        :required="true"
                        autocomplete="current-password"
                    />

                    <x-nb.input
                        name="password"
                        type="password"
                        label="Password Baru"
                        helper="Minimal 8 karakter. Gunakan kombinasi huruf, angka, dan simbol."
                        :required="true"
                        autocomplete="new-password"
                    />

                    <x-nb.input
                        name="password_confirmation"
                        type="password"
                        label="Konfirmasi Password Baru"
                        :required="true"
                        autocomplete="new-password"
                    />

                    <x-nb.button
                        type="submit"
                        variant="primary"
                        icon="bi-key-fill"
                        loading-text="Menyimpan..."
                    >
                        Simpan Password Baru
                    </x-nb.button>
                </form>
            </x-nb.card>
        </div>
    </div>
@endsection
