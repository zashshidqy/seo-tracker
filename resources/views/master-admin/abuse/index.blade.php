@extends('layouts.master-admin')

@section('title', 'Trial Abuse & Lifecycle Controls')
@section('page_title', 'Trial Lifecycle & IP Anti-Abuse')

@section('content')
    <x-nb.page-header title="Konfigurasi Trial, Retensi & Anti-Abuse IP" description="Kelola durasi trial default (7 hari), batas artikel (10 artikel), masa tenggang, jadwal penghapusan, dan peninjauan risiko pendaftaran berbasis HMAC IP (UU PDP)." :accent="true" />

    <div class="row g-4 mb-4">
        <div class="col-12 col-lg-5">
            <x-nb.card title="Konfigurasi Trial & Data Retention" :accent="true">
                <form method="POST" action="{{ route('master-admin.trial-settings.update') }}" data-submit-lock>
                    @csrf
                    @method('PUT')
                    <div class="row g-2">
                        <div class="col-6"><x-nb.input name="trial_days" type="number" label="Durasi Trial (Hari)" :value="$trialSettings['trial_days']" :required="true" /></div>
                        <div class="col-6"><x-nb.input name="grace_period_days" type="number" label="Grace Period (Hari)" :value="$trialSettings['grace_period_days']" :required="true" /></div>
                        <div class="col-6"><x-nb.input name="retention_purge_days" type="number" label="Retensi Sebelum Purge (Hari)" :value="$trialSettings['retention_purge_days']" :required="true" /></div>
                        <div class="col-6"><x-nb.input name="trial_max_websites" type="number" label="Maks. Website Trial" :value="$trialSettings['trial_max_websites']" :required="true" /></div>
                        <div class="col-6"><x-nb.input name="trial_max_articles" type="number" label="Maks. Artikel Trial" :value="$trialSettings['trial_max_articles']" :required="true" /></div>
                        <div class="col-6"><x-nb.input name="trial_ai_credits_monthly" type="number" label="Kredit AI Trial" :value="$trialSettings['trial_ai_credits_monthly']" :required="true" /></div>
                        <div class="col-12"><x-nb.input name="trial_max_crawls_monthly" type="number" label="Batas Crawl Trial / Bulan" :value="$trialSettings['trial_max_crawls_monthly']" :required="true" /></div>
                    </div>
                    <div class="form-check mb-3">
                        <input id="allow_export_in_grace" type="checkbox" name="allow_export_in_grace" value="1" class="form-check-input nb-checkbox" @checked($trialSettings['allow_export_in_grace'])>
                        <label for="allow_export_in_grace" class="form-check-label small">Izinkan ekspor data selama Grace Period</label>
                    </div>
                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-save" loading-text="Menyimpan...">Simpan Kebijakan Trial</x-nb.button>
                </form>
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-7">
            <x-nb.card title="Riwayat Sinyal Risiko Pendaftaran (HMAC Pseudonymized)">
                <div class="table-responsive">
                    <table class="table table-sm table-bordered border-dark mb-0 small">
                        <thead>
                            <tr>
                                <th>Waktu &amp; Prefix</th>
                                <th>Skor &amp; Keputusan</th>
                                <th>Indikator Sinyal</th>
                                <th>Peninjauan Master Admin</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($events as $event)
                                <tr>
                                    <td>
                                        <div class="fw-bold">{{ $event->ip_prefix ?: 'Masked' }}</div>
                                        <div class="text-muted">{{ $event->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</div>
                                    </td>
                                    <td>
                                        <div class="fw-bold">{{ $event->risk_score }} / 100</div>
                                        <x-nb.badge :variant="$event->decision === 'normal' ? 'pass' : ($event->decision === 'review_required' ? 'warning' : 'fail')">
                                            {{ strtoupper($event->decision) }}
                                        </x-nb.badge>
                                    </td>
                                    <td>
                                        @forelse ($event->signals ?? [] as $sig)
                                            <div>&bull; {{ $sig['detail'] ?? $sig['code'] }} (+{{ $sig['points'] ?? 0 }})</div>
                                        @empty
                                            <span class="text-muted">Normal</span>
                                        @endforelse
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('master-admin.abuse.review', $event) }}" class="d-flex flex-column gap-1">
                                            @csrf
                                            <select name="action" class="form-select form-select-sm nb-input">
                                                <option value="exempt">Pengecualian (Allowlist)</option>
                                                <option value="restore">Pulihkan Akses</option>
                                                <option value="confirm_abuse">Konfirmasi Abuse (Cooldown)</option>
                                            </select>
                                            <x-nb.button type="submit" size="sm" variant="secondary">Terapkan</x-nb.button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center p-4 text-muted">Belum ada peristiwa risiko tercatat.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-nb.card>
        </div>
    </div>
@endsection
