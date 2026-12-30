@extends('layouts.master-admin')

@section('title', 'Platform Settings')
@section('page_title', 'Platform Management & Configuration')

@section('content')
    <div class="mb-4">
        <h2 class="h4 fw-bold mb-1">Konfigurasi Global Platform</h2>
        <p class="small text-muted mb-0">Kelola konfigurasi tingkat platform yang berlaku lintas tenant. Pengaturan di bawah tidak pernah ditampilkan kepada Company Admin maupun staf perusahaan.</p>
    </div>

    <div class="row g-3">
        <div class="col-12 col-md-6">
            <x-nb.card title="Transactional Email Provider (OTP &amp; Notifikasi)">
                <p class="small text-muted mb-3">
                    Driver aktif: <strong>{{ strtoupper($emailConfig['provider']) }}</strong> &bull;
                    From: <strong>{{ $emailConfig['from_address'] }}</strong>
                </p>
                <a href="{{ route('master-admin.email-provider.index') }}" class="btn-nb btn-nb-primary btn-nb-sm">Kelola Email Provider</a>
            </x-nb.card>
        </div>

        <div class="col-12 col-md-6">
            <x-nb.card title="Google Search Console &amp; Service Account Global">
                <p class="small text-muted mb-3">
                    Kelola kredensial Service Account global atau koneksi OAuth Google Search Console tingkat sistem.
                </p>
                <a href="{{ route('google.connection.show') }}" class="btn-nb btn-nb-sm">Buka Google Connection</a>
            </x-nb.card>
        </div>

        <div class="col-12 col-md-6">
            <x-nb.card title="Global Settings, Maintenance Mode &amp; Crawler">
                <p class="small text-muted mb-3">
                    Mode langganan aktif: <x-nb.badge variant="info">{{ strtoupper($subscriptionMode->value) }}</x-nb.badge> &bull;
                    Payment Gateway: <strong>{{ $paymentGateway->providerName() }}</strong>
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('settings.edit') }}" class="btn-nb btn-nb-sm">Global Settings &amp; Maintenance</a>
                    <a href="{{ route('master-admin.plans.index') }}" class="btn-nb btn-nb-sm">Plans &amp; Pricing</a>
                </div>
            </x-nb.card>
        </div>

        <div class="col-12 col-md-6">
            <x-nb.card title="Status Feature Flags Platform">
                <div class="d-flex flex-column gap-2 small">
                    @foreach ($features as $flag => $enabled)
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-semibold">{{ str_replace('_', ' ', ucfirst($flag)) }}</span>
                            <x-nb.badge :variant="$enabled ? 'pass' : 'neutral'">{{ $enabled ? 'Aktif' : 'Nonaktif' }}</x-nb.badge>
                        </div>
                    @endforeach
                </div>
            </x-nb.card>
        </div>
    </div>
@endsection
