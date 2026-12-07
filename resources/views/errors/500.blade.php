@extends('layouts.guest')

@section('title', '500 — Gangguan Server')

@section('content')
    <div class="nb-auth-card">
        <div class="nb-card">
            <div class="nb-card-header bg-danger-subtle">
                <h1 class="nb-card-title text-danger-emphasis">
                    <i class="bi bi-exclamation-octagon-fill me-1" aria-hidden="true"></i>
                    500 — Terjadi Gangguan Server
                </h1>
            </div>
            <div class="nb-card-body">
                <p class="mb-4">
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
