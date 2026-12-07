@extends('layouts.guest')

@section('title', '403 — Akses Ditolak')

@section('content')
    <div class="nb-auth-card">
        <div class="nb-card">
            <div class="nb-card-header bg-danger-subtle">
                <h1 class="nb-card-title text-danger-emphasis">
                    <i class="bi bi-shield-x me-1" aria-hidden="true"></i>
                    403 — Akses Ditolak
                </h1>
            </div>
            <div class="nb-card-body">
                <p class="mb-4">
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
