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

        <div class="col-12">
            <x-nb.card title="Automatic On-Demand Article Audit &amp; Queue Controls" subtitle="Mengatur audit otomatis saat artikel dibuka, freshness TTL, deduplikasi job, dan batas concurrency server.">
                <form method="POST" action="{{ route('master-admin.platform.audit-settings.update') }}" class="row g-3" data-submit-lock>
                    @csrf
                    @method('PUT')
                    <div class="col-12">
                        <div class="form-check">
                            <input id="auto_audit_enabled" type="checkbox" name="auto_audit_enabled" value="1" class="form-check-input nb-checkbox" @checked($auditOps['auto_audit_enabled'] ?? true)>
                            <label for="auto_audit_enabled" class="form-check-label small fw-semibold">Aktifkan Automatic On-Demand Audit saat artikel dibuka</label>
                        </div>
                    </div>
                    <div class="col-6 col-md-2">
                        <label for="freshness_ttl_hours" class="nb-label">Freshness TTL (Jam)</label>
                        <input id="freshness_ttl_hours" type="number" min="1" max="720" name="freshness_ttl_hours" value="{{ $auditOps['freshness_ttl_hours'] ?? 24 }}" class="form-control nb-input" required>
                    </div>
                    <div class="col-6 col-md-2">
                        <label for="max_concurrent_global" class="nb-label">Max Global Jobs</label>
                        <input id="max_concurrent_global" type="number" min="1" max="50" name="max_concurrent_global" value="{{ $auditOps['max_concurrent_global'] ?? 5 }}" class="form-control nb-input" required>
                    </div>
                    <div class="col-6 col-md-2">
                        <label for="max_queued_per_workspace" class="nb-label">Max / Workspace</label>
                        <input id="max_queued_per_workspace" type="number" min="1" max="100" name="max_queued_per_workspace" value="{{ $auditOps['max_queued_per_workspace'] ?? 10 }}" class="form-control nb-input" required>
                    </div>
                    <div class="col-6 col-md-2">
                        <label for="retry_limit" class="nb-label">Retry Limit</label>
                        <input id="retry_limit" type="number" min="1" max="5" name="retry_limit" value="{{ $auditOps['retry_limit'] ?? 3 }}" class="form-control nb-input" required>
                    </div>
                    <div class="col-6 col-md-2">
                        <label for="timeout_seconds" class="nb-label">Timeout (Detik)</label>
                        <input id="timeout_seconds" type="number" min="30" max="300" name="timeout_seconds" value="{{ $auditOps['timeout_seconds'] ?? 90 }}" class="form-control nb-input" required>
                    </div>
                    <div class="col-6 col-md-2">
                        <label for="queue_name" class="nb-label">Queue Name</label>
                        <input id="queue_name" type="text" maxlength="40" name="queue_name" value="{{ $auditOps['queue_name'] ?? 'default' }}" class="form-control nb-input" required>
                    </div>
                    <div class="col-12 d-flex justify-content-end">
                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Menyimpan...">Simpan Pengaturan Audit</button>
                    </div>
                </form>
            </x-nb.card>
        </div>
    </div>
@endsection
