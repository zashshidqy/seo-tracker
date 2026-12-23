@extends('layouts.guest')

@section('title', '500 — Gangguan Server')

@section('content')
    <div class="nb-auth-card" style="max-width: 500px;">
        <div class="nb-card">
            <div class="nb-card-header bg-danger-subtle">
                <div class="d-flex align-items-center justify-content-between gap-2 w-100 flex-wrap">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <x-nb.brand-logo size="sm" />
                        <h1 class="nb-card-title text-danger-emphasis mb-0">
                            <i class="bi bi-exclamation-octagon-fill me-1" aria-hidden="true"></i>
                            500 — Terjadi Gangguan Server
                        </h1>
                    </div>
                    <x-nb.badge variant="fail">HTTP 500</x-nb.badge>
                </div>
            </div>
            <div class="nb-card-body">
                <p class="small text-muted mb-4">
                    Permintaan Anda belum dapat diproses saat ini. Silakan coba kembali beberapa saat lagi atau hubungi Administrator.
                </p>
                <x-nb.button
                    :href="auth()->check() ? route('dashboard') : route('login')"
                    variant="primary"
                    icon="bi-arrow-left"
                >
                    Kembali
                </x-nb.button>
            </div>
        </div>
    </div>
@endsection
