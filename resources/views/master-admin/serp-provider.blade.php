@extends('layouts.master-admin')

@section('title', 'SERP Providers')
@section('page_title', 'SERP Providers')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div class="min-w-0">
            <h2 class="h4 fw-bold mb-1">SERP Providers</h2>
            <p class="small text-muted mb-0">Kelola sumber data posisi organik. Provider dapat diganti tanpa mengubah fitur ranking.</p>
        </div>
        <x-nb.badge :variant="$summary['status_badge']">{{ $summary['status_label'] }}</x-nb.badge>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Provider Default" :value="$summary['provider_label']" icon="bi-search" :source="$summary['status_label']" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Request Bulan Ini" :value="number_format((int) $summary['monthly_used']).' / '.($summary['monthly_limit'] > 0 ? number_format((int) $summary['monthly_limit']) : '∞')" icon="bi-speedometer" source="Provider default" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Estimasi Biaya" :value="'$'.number_format((float) $summary['estimated_monthly_cost_usd'], 3)" icon="bi-cash-coin" :source="'$'.number_format((float) $summary['cost_per_request_usd'], 4).'/req (tarif diisi manual)'" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Adapter Tersedia" :value="count($adapters)" icon="bi-plug" source="Registry adapter" />
        </div>
    </div>

    <x-nb.card title="Free Search Discovery (100% Gratis — Autonomous Competitor Discovery)" subtitle="Sumber discovery gratis untuk menemukan kompetitor tanpa paid SERP API dan tanpa Google scraping." class="mb-4">
        <div class="d-flex flex-wrap gap-2 mb-3">
            @foreach ($freeDiscoveryStatuses ?? [] as $fds)
                <x-nb.badge :variant="$fds['available'] ? 'pass' : 'neutral'">
                    {{ $fds['label'] }}: {{ $fds['available'] ? 'Siap' : 'Belum Diatur' }}
                </x-nb.badge>
            @endforeach
        </div>
        <form method="POST" action="{{ route('master-admin.serp-providers.free-discovery.update') }}" class="row g-3 align-items-end" data-submit-lock>
            @csrf
            @method('PUT')
            <div class="col-12 col-md-6">
                <label class="nb-label" for="searxng_url">Self-Hosted SearXNG Base URL (Opsional)</label>
                <input id="searxng_url" type="url" name="searxng_url" value="{{ old('searxng_url', $freeDiscovery['searxng_url'] ?? '') }}" class="form-control nb-input" placeholder="https://searx.perusahaan-anda.id">
            </div>
            <div class="col-12 col-md-4">
                <div class="form-check mb-2">
                    <input id="duckduckgo_enabled" type="checkbox" name="duckduckgo_enabled" value="1" class="form-check-input nb-checkbox" @checked($freeDiscovery['duckduckgo_enabled'] ?? true)>
                    <label for="duckduckgo_enabled" class="form-check-label small fw-semibold">Aktifkan DuckDuckGo Instant Fallback (Gratis)</label>
                </div>
            </div>
            <div class="col-12 col-md-2">
                <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm w-100" data-loading-text="Menyimpan...">Simpan</button>
            </div>
        </form>
        <div class="mt-3 pt-3 border-top d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span class="small text-muted">Uji ketersediaan sumber Free Discovery tanpa biaya request.</span>
            <form method="POST" action="{{ route('master-admin.serp-providers.free-discovery.test') }}" data-submit-lock>
                @csrf
                <button type="submit" class="btn-nb btn-nb-sm btn-nb-outline" data-loading-text="Menguji...">Test Free Discovery</button>
            </form>
        </div>
    </x-nb.card>

    <x-nb.card title="Provider Terkonfigurasi" subtitle="Status 'Connected' hanya muncul setelah Test Connection nyata berhasil.">
        @if ($providers->isEmpty())
            <x-nb.state variant="empty" icon="bi-plug" title="Belum ada provider" description="Tambahkan provider di bagian bawah. Tanpa provider, fitur GSC dan Manual SERP Import tetap berjalan." />
        @else
            <div class="d-flex flex-column gap-3">
                @foreach ($providers as $p)
                    @php $adapter = $adapters[$p->adapter] ?? null; @endphp
                    <div class="border rounded p-3 bg-white">
                        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
                            <div class="min-w-0">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span class="fw-bold">{{ $p->name }}</span>
                                    <x-nb.badge :variant="$p->statusVariant()">{{ $p->statusLabel() }}</x-nb.badge>
                                    @if ($p->is_default)<x-nb.badge variant="primary">Default</x-nb.badge>@endif
                                    @if ($p->is_fallback)<x-nb.badge variant="info">Cadangan</x-nb.badge>@endif
                                    <x-nb.badge :variant="$p->is_enabled ? 'pass' : 'neutral'">{{ $p->is_enabled ? 'Aktif' : 'Nonaktif' }}</x-nb.badge>
                                </div>
                                <div class="small text-muted mt-1">
                                    {{ $adapter?->label() ?? 'Adapter tidak terdaftar ('.$p->adapter.')' }}
                                    · ID: <code>{{ $p->identifier }}</code>
                                </div>
                                <div class="small text-muted">
                                    Bulan ini {{ number_format($p->monthUsed()) }}/{{ $p->monthly_limit > 0 ? number_format($p->monthly_limit) : '∞' }}
                                    · Hari ini {{ number_format($p->todayUsed()) }}/{{ $p->daily_limit > 0 ? number_format($p->daily_limit) : '∞' }}
                                    · Gagal {{ number_format($p->failed_count) }}
                                    @if ($p->last_tested_at) · Uji terakhir {{ $p->last_tested_at->timezone(config('app.timezone'))->format('d M H:i') }} @endif
                                </div>
                                @if ($p->last_test_message)
                                    <div class="small text-muted">{{ $p->last_test_message }}</div>
                                @endif
                            </div>
                            <div class="d-flex flex-wrap gap-1">
                                <form method="POST" action="{{ route('master-admin.serp-providers.test', $p) }}" data-submit-lock>
                                    @csrf
                                    <button type="submit" class="btn-nb btn-nb-sm btn-nb-primary" data-loading-text="Menguji...">
                                        <i class="bi bi-plug" aria-hidden="true"></i><span>Test Connection</span>
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('master-admin.serp-providers.toggle', $p) }}" data-submit-lock>
                                    @csrf @method('PATCH')
                                    <button type="submit" class="btn-nb btn-nb-sm btn-nb-outline">{{ $p->is_enabled ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                </form>
                                @unless ($p->is_default)
                                    <form method="POST" action="{{ route('master-admin.serp-providers.default', $p) }}" data-submit-lock>
                                        @csrf
                                        <button type="submit" class="btn-nb btn-nb-sm btn-nb-outline">Jadikan Default</button>
                                    </form>
                                @endunless
                            </div>
                        </div>

                        <details class="mt-3">
                            <summary class="small fw-semibold">Kelola konfigurasi &amp; credential</summary>
                            <form method="POST" action="{{ route('master-admin.serp-providers.update', $p) }}" class="row g-3 mt-1" data-submit-lock>
                                @csrf @method('PUT')
                                <div class="col-12 col-md-6">
                                    <label class="nb-label" for="name_{{ $p->id }}">Nama Provider</label>
                                    <input id="name_{{ $p->id }}" name="name" class="form-control nb-input" value="{{ old('name', $p->name) }}" required maxlength="120">
                                </div>
                                @foreach ($adapter?->credentialFields() ?? [] as $field)
                                    <div class="col-12 col-md-6">
                                        <label class="nb-label" for="cred_{{ $p->id }}_{{ $field['name'] }}">{{ $field['label'] }}
                                            @if ($p->credential($field['name']) !== '')<x-nb.badge variant="pass" class="ms-1">Tersimpan terenkripsi</x-nb.badge>@endif
                                        </label>
                                        <input id="cred_{{ $p->id }}_{{ $field['name'] }}" type="password" name="credentials[{{ $field['name'] }}]" class="form-control nb-input" autocomplete="new-password" placeholder="Kosongkan untuk mempertahankan (isi untuk rotasi)">
                                    </div>
                                @endforeach
                                <div class="col-6 col-md-3">
                                    <label class="nb-label" for="ml_{{ $p->id }}">Limit / Bulan</label>
                                    <input id="ml_{{ $p->id }}" type="number" min="0" name="monthly_limit" class="form-control nb-input" value="{{ $p->monthly_limit }}" required>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="nb-label" for="dl_{{ $p->id }}">Limit / Hari</label>
                                    <input id="dl_{{ $p->id }}" type="number" min="0" name="daily_limit" class="form-control nb-input" value="{{ $p->daily_limit }}" required>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="nb-label" for="rl_{{ $p->id }}">Hasil Organik (10–30)</label>
                                    <input id="rl_{{ $p->id }}" type="number" min="10" max="30" name="results_limit" class="form-control nb-input" value="{{ $p->results_limit }}" required>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="nb-label" for="cp_{{ $p->id }}">Biaya/Request (USD)</label>
                                    <input id="cp_{{ $p->id }}" type="number" step="0.0001" min="0" max="1" name="cost_per_request_usd" class="form-control nb-input" value="{{ $p->cost_per_request_usd }}" required>
                                </div>
                                @unless ($p->is_default)
                                    <div class="col-12">
                                        <div class="form-check">
                                            <input id="fb_{{ $p->id }}" type="checkbox" name="is_fallback" value="1" class="form-check-input nb-checkbox" @checked($p->is_fallback)>
                                            <label for="fb_{{ $p->id }}" class="form-check-label small">Gunakan sebagai provider cadangan (hanya jika default gagal/limit; sumber tercatat di setiap snapshot)</label>
                                        </div>
                                    </div>
                                @endunless
                                <div class="col-12 d-flex flex-wrap justify-content-between gap-2">
                                    <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Menyimpan...">Simpan</button>
                                </div>
                            </form>
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                <form method="POST" action="{{ route('master-admin.serp-providers.credentials.clear', $p) }}" data-confirm="Hapus credential dan nonaktifkan provider ini?">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn-nb btn-nb-sm btn-nb-outline">Hapus Credential</button>
                                </form>
                                <form method="POST" action="{{ route('master-admin.serp-providers.destroy', $p) }}" data-confirm="Hapus provider ini? Snapshot historis tetap tersimpan.">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn-nb btn-nb-sm btn-nb-danger">Hapus Provider</button>
                                </form>
                            </div>
                        </details>
                    </div>
                @endforeach
            </div>
        @endif
    </x-nb.card>

    <div class="mt-4">
        <x-nb.card title="Tambah Provider" subtitle="Hanya adapter yang terdaftar di registry. Endpoint tidak dapat diubah dari UI.">
            <form method="POST" action="{{ route('master-admin.serp-providers.store') }}" class="row g-3" data-submit-lock>
                @csrf
                <div class="col-12 col-md-6">
                    <label class="nb-label" for="new_adapter">Adapter</label>
                    <select id="new_adapter" name="adapter" class="form-select nb-input" data-adapter-select required>
                        @foreach ($adapters as $key => $a)
                            <option value="{{ $key }}" @selected(old('adapter') === $key)>{{ $a->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="nb-label" for="new_name">Nama Tampilan</label>
                    <input id="new_name" name="name" class="form-control nb-input" value="{{ old('name') }}" required maxlength="120" placeholder="Contoh: Serper Produksi">
                </div>
                @foreach ($adapters as $key => $a)
                    <div class="col-12" data-adapter-fieldset="{{ $key }}">
                        <div class="row g-3">
                            @foreach ($a->credentialFields() as $field)
                                <div class="col-12 col-md-6">
                                    <label class="nb-label" for="new_{{ $key }}_{{ $field['name'] }}">{{ $field['label'] }}</label>
                                    <input id="new_{{ $key }}_{{ $field['name'] }}" type="password" name="credentials[{{ $field['name'] }}]" class="form-control nb-input" autocomplete="new-password">
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                <div class="col-6 col-md-3">
                    <label class="nb-label" for="new_ml">Limit / Bulan</label>
                    <input id="new_ml" type="number" min="0" name="monthly_limit" class="form-control nb-input" value="{{ old('monthly_limit', 500) }}" required>
                </div>
                <div class="col-6 col-md-3">
                    <label class="nb-label" for="new_dl">Limit / Hari</label>
                    <input id="new_dl" type="number" min="0" name="daily_limit" class="form-control nb-input" value="{{ old('daily_limit', 0) }}" required>
                </div>
                <div class="col-6 col-md-3">
                    <label class="nb-label" for="new_rl">Hasil Organik (10–30)</label>
                    <input id="new_rl" type="number" min="10" max="30" name="results_limit" class="form-control nb-input" value="{{ old('results_limit', 20) }}" required>
                </div>
                <div class="col-6 col-md-3">
                    <label class="nb-label" for="new_cp">Biaya/Request (USD)</label>
                    <input id="new_cp" type="number" step="0.0001" min="0" max="1" name="cost_per_request_usd" class="form-control nb-input" value="{{ old('cost_per_request_usd', 0.001) }}" required>
                </div>
                <div class="col-12 d-flex justify-content-end">
                    <button type="submit" class="btn-nb btn-nb-primary" data-loading-text="Menyimpan...">Tambah Provider</button>
                </div>
            </form>
        </x-nb.card>
    </div>
@endsection
