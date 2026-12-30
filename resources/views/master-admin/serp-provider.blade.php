@extends('layouts.master-admin')

@section('title', 'SERP Provider Configuration')
@section('page_title', 'SERP Provider')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div class="min-w-0">
            <h2 class="h4 fw-bold mb-1">SERP Provider Configuration</h2>
            <p class="small text-muted mb-0">
                Kelola layanan SERP API resmi untuk snapshot posisi organik &amp; penemuan halaman kompetitor. Tidak pernah diaktifkan otomatis tanpa persetujuan Master Admin.
            </p>
        </div>
        <x-nb.badge :variant="$summary['status_badge']">{{ $summary['status_label'] }}</x-nb.badge>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Provider Aktif" :value="$summary['provider_label']" icon="bi-search" :source="$summary['status_label']" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Request Bulan Ini" :value="number_format((int) $summary['monthly_used']).' / '.($summary['monthly_limit'] > 0 ? number_format((int) $summary['monthly_limit']) : '∞')" icon="bi-speedometer" source="Kuota bulanan" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Estimasi Biaya" :value="'\$'.number_format((float) $summary['estimated_monthly_cost_usd'], 3)" icon="bi-cash-coin" :source="'\$'.number_format((float) $summary['cost_per_request_usd'], 4).'/req'" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Rentang Hasil" :value="'Top '.$summary['results_limit']" icon="bi-list-ol" source="Organic results" />
        </div>
    </div>

    <x-nb.card title="Pengaturan Provider SERP API" subtitle="API Key disimpan terenkripsi dan tidak pernah ditampilkan kembali. Jika dinonaktifkan, seluruh fitur GSC tetap berjalan normal.">
        <form method="POST" action="{{ route('master-admin.serp-provider.update') }}" data-submit-lock>
            @csrf
            @method('PUT')
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label for="serp_provider" class="nb-label">SERP API Provider</label>
                    <select id="serp_provider" name="provider" class="form-select nb-input" required>
                        <option value="none" @selected($summary['provider'] === 'none')>None — Nonaktif (GSC-Only + Manual Import)</option>
                        <option value="serper" @selected($summary['provider'] === 'serper')>Serper.dev — Google Search JSON API</option>
                    </select>
                </div>

                <div class="col-12 col-md-6 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input id="serp_enabled" type="checkbox" name="enabled" value="1" class="form-check-input nb-checkbox" @checked($summary['enabled'])>
                        <label for="serp_enabled" class="form-check-label small fw-semibold">Aktifkan pengambilan SERP Snapshot via API</label>
                    </div>
                </div>

                <div class="col-12">
                    <label for="serp_api_key" class="nb-label">
                        API Key Provider
                        @if ($summary['has_api_key'])
                            <x-nb.badge variant="pass" class="ms-1">Tersimpan Terenkripsi</x-nb.badge>
                        @endif
                    </label>
                    <input
                        id="serp_api_key"
                        type="password"
                        name="api_key"
                        class="form-control nb-input"
                        autocomplete="new-password"
                        placeholder="{{ $summary['has_api_key'] ? 'Kosongkan untuk mempertahankan API key saat ini' : 'Masukkan API Key resmi dari provider SERP' }}"
                    >
                </div>

                <div class="col-12 col-sm-4">
                    <label for="serp_monthly_limit" class="nb-label">Batas Request / Bulan</label>
                    <input id="serp_monthly_limit" type="number" name="monthly_limit" min="0" max="1000000" value="{{ old('monthly_limit', $summary['monthly_limit']) }}" class="form-control nb-input" required>
                    <div class="form-text small">0 = tanpa batas platform.</div>
                </div>

                <div class="col-12 col-sm-4">
                    <label for="serp_results_limit" class="nb-label">Jumlah Hasil Organik (10–30)</label>
                    <input id="serp_results_limit" type="number" name="results_limit" min="10" max="30" value="{{ old('results_limit', $summary['results_limit']) }}" class="form-control nb-input" required>
                </div>

                <div class="col-12 col-sm-4">
                    <label for="serp_cost_per_req" class="nb-label">Estimasi Biaya / Request (USD)</label>
                    <input id="serp_cost_per_req" type="number" step="0.0001" min="0" max="1" value="{{ old('cost_per_request_usd', $summary['cost_per_request_usd']) }}" name="cost_per_request_usd" class="form-control nb-input" required>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4">
                <div class="small text-muted">
                    Jadwal mingguan otomatis (<code>app:run-weekly-serp-tracking</code>) hanya berjalan jika provider aktif &amp; kuota tersedia.
                </div>
                <button type="submit" class="btn-nb btn-nb-primary" data-loading-text="Menyimpan...">Simpan Konfigurasi SERP</button>
            </div>
        </form>

        <hr class="my-4">

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <div class="fw-bold small">Uji Koneksi SERP Provider</div>
                <div class="small text-muted">Mengirim 1 query uji ringan (<code>seo audit checklist</code>, ID/id, Desktop) untuk memastikan kredensial dan kuota valid.</div>
            </div>
            <form method="POST" action="{{ route('master-admin.serp-provider.test') }}" data-submit-lock>
                @csrf
                <button type="submit" class="btn-nb btn-nb-outline btn-nb-sm" data-loading-text="Menguji koneksi..." @disabled(! $summary['enabled'])>
                    <i class="bi bi-plug" aria-hidden="true"></i>
                    <span>Test Connection</span>
                </button>
            </form>
        </div>
    </x-nb.card>
@endsection
