@extends('layouts.guest')

@section('title', '403 — Akses Ditolak')

@section('content')
    <div class="nb-auth-card" style="max-width: 500px;">
        <div class="nb-card">
            <div class="nb-card-header bg-danger-subtle">
                <div class="d-flex align-items-center justify-content-between gap-2 w-100 flex-wrap">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <x-nb.brand-logo size="sm" />
                        <h1 class="nb-card-title text-danger-emphasis mb-0">
                            <i class="bi bi-shield-x me-1" aria-hidden="true"></i>
                            403 — Akses Ditolak
                        </h1>
                    </div>
                    <x-nb.badge variant="fail">HTTP 403</x-nb.badge>
                </div>
            </div>
            <div class="nb-card-body">
                <p class="small text-muted mb-4">
                    {{ $exception->getMessage() ?: 'Anda tidak memiliki izin untuk mengakses halaman atau tindakan ini.' }}
                </p>
                <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="btn-nb btn-nb-primary">
                    <i class="bi bi-arrow-left" aria-hidden="true"></i>
                    <span>Kembali</span>
                </a>
            </div>
        </div>
    </div>
@endsection
