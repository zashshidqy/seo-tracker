@extends('layouts.guest')

@section('title', '429 — Terlalu Banyak Permintaan')

@section('content')
    <div class="nb-auth-card" style="max-width: 500px;">
        <div class="nb-card">
            <div class="nb-card-header nb-card-header-accent">
                <div class="d-flex align-items-center justify-content-between gap-2 w-100 flex-wrap">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <x-nb.brand-logo size="sm" />
                        <h1 class="nb-card-title mb-0">Terlalu Banyak Permintaan</h1>
                    </div>
                    <x-nb.badge variant="warning">HTTP 429</x-nb.badge>
                </div>
            </div>
            <div class="nb-card-body">
                <p class="small text-muted mb-4">
                    Batas kecepatan permintaan pada endpoint ini sementara tercapai untuk menjaga stabilitas sistem.
                    Silakan tunggu sebentar sebelum mencoba kembali.
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('dashboard') }}" class="btn-nb btn-nb-primary btn-nb-sm">
                        <i class="bi bi-arrow-left" aria-hidden="true"></i>
                        Kembali
                    </a>
                    <a href="{{ route('dashboard') }}" class="btn-nb btn-nb-sm">Dashboard</a>
                </div>
            </div>
        </div>
    </div>
@endsection
