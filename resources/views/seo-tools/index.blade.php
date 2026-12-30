@extends('layouts.app')

@section('title', 'SEO Tools')
@section('breadcrumb', 'SEO TRACKER / SEO Tools')
@section('page_title', 'SEO Tools')

@section('content')
    <x-nb.page-header
        title="SEO Tools"
        description="Pilih alat SEO yang Anda butuhkan. Setiap fitur dirancang untuk satu tujuan spesifik agar tim dapat bekerja lebih cepat dan terarah."
        :accent="true"
    >
        @if ($activeWebsite)
            <x-slot:badges>
                <x-nb.badge variant="info" icon="bi-globe2">Website Aktif: {{ $activeWebsite->name }}</x-nb.badge>
            </x-slot:badges>
        @endif
    </x-nb.page-header>

    <div class="row g-3">
        @foreach ($tools as $tool)
            <div class="col-12 col-md-6 col-lg-4">
                <div class="nb-card h-100 d-flex flex-column justify-content-between p-4">
                    <div>
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                            <div class="saas-action-icon">
                                <i class="bi {{ $tool['icon'] }}" aria-hidden="true"></i>
                            </div>
                            <x-nb.badge :variant="$tool['variant']">{{ $tool['status'] }}</x-nb.badge>
                        </div>
                        <h2 class="h6 fw-bold mb-2">{{ $tool['name'] }}</h2>
                        <p class="small text-muted mb-4">{{ $tool['purpose'] }}</p>
                    </div>
                    <a href="{{ $tool['route'] }}" class="btn-nb btn-nb-primary btn-nb-sm w-100 justify-content-center">
                        <span>{{ $tool['cta_label'] }}</span>
                        <i class="bi bi-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
            </div>
        @endforeach
    </div>
@endsection
