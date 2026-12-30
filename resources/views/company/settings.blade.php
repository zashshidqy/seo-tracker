@extends('layouts.app')

@section('title', 'Pengaturan Perusahaan')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h1 class="h4 fw-bold mb-1">Company Settings — {{ $company->name }}</h1>
            <p class="small text-muted mb-0">Perbarui identitas perusahaan, zona waktu laporan, preferensi notifikasi, dan ekspor data perusahaan Anda.</p>
        </div>
        <a href="{{ route('company.settings.export') }}" class="btn-nb btn-nb-sm">
            <i class="bi bi-download" aria-hidden="true"></i> Ekspor Data Perusahaan (JSON)
        </a>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <x-nb.card title="Profil &amp; Preferensi Workspace">
                @php $prefs = is_array($company->settings) ? $company->settings : []; @endphp
                <form method="POST" action="{{ route('company.settings.update') }}" data-submit-lock>
                    @csrf
                    @method('PUT')
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label for="name" class="nb-label">Nama Perusahaan</label>
                            <input id="name" type="text" name="name" value="{{ old('name', $company->name) }}" class="form-control nb-input" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="billing_email" class="nb-label">Email Billing / Administrasi</label>
                            <input id="billing_email" type="email" name="billing_email" value="{{ old('billing_email', $company->billing_email) }}" class="form-control nb-input">
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="timezone" class="nb-label">Zona Waktu</label>
                            <select id="timezone" name="timezone" class="form-select nb-input" required>
                                @foreach (['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura', 'UTC'] as $tz)
                                    <option value="{{ $tz }}" @selected(old('timezone', $company->timezone) === $tz)>{{ $tz }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <div class="form-check mb-2">
                                <input id="notify_trial_expiry" type="checkbox" name="notify_trial_expiry" value="1" class="form-check-input nb-checkbox" @checked(! empty($prefs['notify_trial_expiry']))>
                                <label for="notify_trial_expiry" class="form-check-label small fw-semibold">Kirim pengingat email menjelang masa trial / langganan berakhir</label>
                            </div>
                            <div class="form-check">
                                <input id="notify_audit_alerts" type="checkbox" name="notify_audit_alerts" value="1" class="form-check-input nb-checkbox" @checked(! empty($prefs['notify_audit_alerts']))>
                                <label for="notify_audit_alerts" class="form-check-label small fw-semibold">Kirim notifikasi email ketika ditemukan issue kritikal pada audit</label>
                            </div>
                        </div>
                    </div>
                    <button type="submit" class="btn-nb btn-nb-primary mt-4" data-loading-text="Menyimpan...">Simpan Pengaturan</button>
                </form>
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-4">
            <x-nb.card title="Portabilitas &amp; Isolasi Data">
                <p class="small text-muted">
                    Seluruh data website, artikel, audit SEO, dan keyword Anda terisolasi khusus untuk perusahaan <strong>{{ $company->name }}</strong>.
                </p>
                <a href="{{ route('company.settings.export') }}" class="btn-nb btn-nb-sm w-100">
                    <i class="bi bi-file-earmark-code" aria-hidden="true"></i> Unduh Ringkasan JSON
                </a>
            </x-nb.card>
        </div>
    </div>
@endsection
