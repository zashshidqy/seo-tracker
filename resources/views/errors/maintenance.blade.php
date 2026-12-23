@extends('layouts.guest')

@section('title', $maintenance['title'] ?? 'Website Sedang Dalam Pemeliharaan')

@section('content')
    <div class="nb-auth-card" style="max-width: 560px;">
        <div class="nb-card">
            <div class="nb-card-header nb-card-header-accent">
                <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap">
                    <div class="d-flex align-items-center gap-3 min-w-0">
                        <x-nb.brand-logo size="lg" />
                        <div class="min-w-0">
                            <div class="fw-bold fs-6">{{ config('app.name', 'SEO TRACKER') }}</div>
                            <div class="small fw-semibold">Google Search Performance &amp; Article SEO Audit</div>
                        </div>
                    </div>
                    <x-nb.badge variant="warning" icon="bi-tools">
                        503 · Pemeliharaan
                    </x-nb.badge>
                </div>
            </div>

            <div class="nb-card-body">
                <h1 class="h4 fw-bold mb-3">{{ $maintenance['title'] }}</h1>

                <p class="mb-3">
                    {{ $maintenance['description'] }}
                </p>

                <div class="p-3 border border-2 border-dark rounded bg-light mb-4 small">
                    <div class="fw-bold mb-1">
                        <i class="bi bi-info-circle-fill me-1" aria-hidden="true"></i>
                        Informasi Pembaruan Sistem
                    </div>
                    <div class="text-muted">
                        Tim administrator sedang melakukan pembaruan aplikasi atau basis data. Data artikel, riwayat audit, dan konfigurasi tetap aman selama proses pemeliharaan berlangsung.
                    </div>

                    @if (! empty($maintenance['eta_formatted']))
                        <div class="mt-3 pt-2 border-top border-dark d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <span class="fw-semibold text-dark">Estimasi Selesai:</span>
                            <x-nb.badge variant="info" icon="bi-clock">
                                {{ $maintenance['eta_formatted'] }}
                            </x-nb.badge>
                        </div>
                    @endif
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <a href="{{ url()->current() }}" class="btn-nb btn-nb-primary btn-nb-sm">
                        <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                        Muat Ulang Halaman
                    </a>

                    @auth
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="btn-nb btn-nb-sm">
                                <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                                Keluar Akun
                            </button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="btn-nb btn-nb-sm">
                            <i class="bi bi-shield-lock" aria-hidden="true"></i>
                            Login Administrator
                        </a>
                    @endauth
                </div>
            </div>
        </div>
    </div>
@endsection
