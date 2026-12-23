@extends('layouts.guest')

@section('title', '404 — Halaman Tidak Ditemukan')

@section('content')
    <div class="nb-auth-card" style="max-width: 500px;">
        <div class="nb-card">
            <div class="nb-card-header nb-card-header-accent">
                <div class="d-flex align-items-center justify-content-between gap-2 w-100 flex-wrap">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <x-nb.brand-logo size="sm" />
                        <h1 class="nb-card-title mb-0">404 — Halaman Tidak Ditemukan</h1>
                    </div>
                    <x-nb.badge variant="neutral">HTTP 404</x-nb.badge>
                </div>
            </div>
            <div class="nb-card-body">
                <p class="small text-muted mb-4">
                    Halaman atau resource yang Anda cari tidak tersedia, dinonaktifkan, atau telah dipindahkan.
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <x-nb.button
                        :href="auth()->check() ? route('dashboard') : route('login')"
                        variant="primary"
                        icon="bi-arrow-left"
                    >
                        Kembali ke {{ auth()->check() ? 'Dashboard' : 'Halaman Masuk' }}
                    </x-nb.button>
                </div>
            </div>
        </div>
    </div>
@endsection
