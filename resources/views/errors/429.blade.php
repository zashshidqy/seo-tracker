@extends('layouts.guest')

@section('title', '429 Terlalu Banyak Permintaan')

@section('content')
    <div class="nb-auth-card text-center">
        <div class="nb-state-icon mx-auto mb-3" aria-hidden="true">
            <i class="bi bi-speedometer2"></i>
        </div>
        <div class="nb-badge nb-badge-warning mb-2">HTTP 429</div>
        <h1 class="h4 fw-bold mb-2">Terlalu Banyak Permintaan</h1>
        <p class="small text-muted mb-4">
            Batas kecepatan permintaan pada endpoint ini sementara tercapai untuk menjaga stabilitas sistem.
            Silakan tunggu sebentar sebelum mencoba kembali.
        </p>
        <div class="d-flex justify-content-center gap-2 flex-wrap">
            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('dashboard') }}" class="btn-nb btn-nb-primary btn-nb-sm">
                <i class="bi bi-arrow-left" aria-hidden="true"></i>
                Kembali
            </a>
            <a href="{{ route('dashboard') }}" class="btn-nb btn-nb-sm">Dashboard</a>
        </div>
    </div>
@endsection
