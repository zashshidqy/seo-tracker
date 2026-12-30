@extends('layouts.app')

@php
    $draftPayload = is_array($draft?->payload) ? $draft->payload : [];
    $val = function (string $key, mixed $default = null) use ($draftPayload) {
        $oldVal = old($key);
        if ($oldVal !== null) {
            return $oldVal;
        }
        if (array_key_exists($key, $draftPayload)) {
            return $draftPayload[$key];
        }

        return $default;
    };

    $steps = [
        ['key' => 'info', 'title' => 'Website Info'],
        ['key' => 'platform', 'title' => 'Platform & GSC'],
        ['key' => 'review', 'title' => 'Review'],
    ];
@endphp

@section('title', 'Tambah Website')
@section('breadcrumb', 'SEO TRACKER / Websites / Tambah Website')
@section('page_title', 'Tambah Website')

@section('content')
    <div class="mb-3">
        <a href="{{ route('websites.index') }}" class="small text-muted text-decoration-none d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Kembali ke Daftar Website</span>
        </a>
    </div>

    <x-nb.wizard
        id="createWebsiteWizard"
        title="Tambah Website Baru"
        subtitle="Daftarkan domain website Anda dalam 3 tahap singkat, lalu lanjutkan verifikasi dan koneksi Google Search Console."
        :action="route('websites.store')"
        method="POST"
        :cancelUrl="route('websites.index')"
        :draftKey="$draftKey"
        :steps="$steps"
        submitLabel="Connect Website"
        :initialStep="$draft?->current_step ?? 1"
        :hasDraft="$draft !== null"
        :draftUpdatedAt="$draft?->updated_at?->timezone(config('app.timezone'))->format('d M Y H:i')"
    >
        {{-- STEP 1: WEBSITE INFO --}}
        <x-nb.wizard-step
            :step="1"
            title="Website Info"
            description="Masukkan nama tampilan dan alamat domain website yang ingin dipantau."
            :active="true"
        >
            <div class="row g-3">
                <div class="col-12">
                    <label for="website_name" class="nb-label">Nama Website <span class="text-danger">*</span></label>
                    <input
                        id="website_name"
                        type="text"
                        name="name"
                        value="{{ $val('name', '') }}"
                        class="form-control nb-input @error('name') is-invalid @enderror"
                        required
                        maxlength="160"
                        placeholder="Misal: Blog Resmi Perusahaan"
                        data-error-required="Nama website wajib diisi."
                    >
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12">
                    <label for="website_base_url" class="nb-label">Domain atau URL Website <span class="text-danger">*</span></label>
                    <input
                        id="website_base_url"
                        type="text"
                        name="base_url"
                        value="{{ $val('base_url', '') }}"
                        class="form-control nb-input @error('base_url') is-invalid @enderror"
                        required
                        maxlength="255"
                        placeholder="example.com atau https://example.com"
                        data-error-required="Domain atau URL website wajib diisi."
                    >
                    <div class="form-text small">HTTPS digunakan otomatis bila tidak ditulis. Localhost dan IP internal tidak diizinkan.</div>
                    @error('base_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </x-nb.wizard-step>

        {{-- STEP 2: PLATFORM & GSC PROPERTY --}}
        <x-nb.wizard-step
            :step="2"
            title="Platform & GSC"
            description="Pilih platform website dan tipe properti Google Search Console yang paling sesuai."
        >
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label for="website_platform" class="nb-label">Platform Website <span class="text-danger">*</span></label>
                    @php $platVal = (string) $val('platform', 'wordpress'); @endphp
                    <select id="website_platform" name="platform" class="form-select nb-input @error('platform') is-invalid @enderror" required>
                        @foreach ($platforms as $p)
                            <option value="{{ $p->value }}" @selected($platVal === $p->value)>{{ $p->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-6">
                    <label for="website_gsc_type" class="nb-label">Tipe Properti GSC <span class="text-danger">*</span></label>
                    @php $propVal = (string) $val('gsc_property_type', 'url_prefix'); @endphp
                    <select id="website_gsc_type" name="gsc_property_type" class="form-select nb-input" required>
                        <option value="url_prefix" @selected($propVal === 'url_prefix')>URL-Prefix (Direkomendasikan — HTML Meta Tag)</option>
                        <option value="domain" @selected($propVal === 'domain')>Domain Property (sc-domain: — Wajib DNS TXT)</option>
                    </select>
                </div>

                <div class="col-12 col-md-6">
                    <label for="website_seo_plugin" class="nb-label">Plugin SEO (Opsional)</label>
                    @php $seoVal = (string) $val('seo_plugin', 'none'); @endphp
                    <select id="website_seo_plugin" name="seo_plugin" class="form-select nb-input">
                        <option value="none" @selected($seoVal === 'none')>Tanpa Plugin Khusus / Standalone</option>
                        <option value="yoast" @selected($seoVal === 'yoast')>Yoast SEO (WordPress)</option>
                        <option value="rank_math" @selected($seoVal === 'rank_math')>Rank Math (WordPress)</option>
                        <option value="other" @selected($seoVal === 'other')>Lainnya</option>
                    </select>
                </div>

                <div class="col-12 col-md-6">
                    <label for="website_sitemap_url" class="nb-label">URL Sitemap (Opsional)</label>
                    <input
                        id="website_sitemap_url"
                        type="url"
                        name="sitemap_url"
                        value="{{ $val('sitemap_url', '') }}"
                        class="form-control nb-input @error('sitemap_url') is-invalid @enderror"
                        placeholder="https://example.com/sitemap_index.xml"
                    >
                    @error('sitemap_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </x-nb.wizard-step>

        {{-- STEP 3: REVIEW --}}
        <x-nb.wizard-step
            :step="3"
            title="Review"
            description="Periksa kembali detail website sebelum didaftarkan. Setelah tersimpan, Anda akan diarahkan ke panduan verifikasi kepemilikan."
        >
            <div class="saas-review-section">
                <div class="saas-review-section-header">
                    <span class="small fw-bold text-uppercase text-muted">1. Website Info</span>
                    <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-wizard-jump="1">Ubah</button>
                </div>
                <dl class="saas-review-grid mb-0">
                    <div class="saas-review-item"><dt>Nama Website</dt><dd data-review-field="name">—</dd></div>
                    <div class="saas-review-item"><dt>Domain / URL</dt><dd data-review-field="base_url">—</dd></div>
                </dl>
            </div>

            <div class="saas-review-section mb-0">
                <div class="saas-review-section-header">
                    <span class="small fw-bold text-uppercase text-muted">2. Platform &amp; GSC</span>
                    <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-wizard-jump="2">Ubah</button>
                </div>
                <dl class="saas-review-grid mb-0">
                    <div class="saas-review-item"><dt>Platform</dt><dd data-review-field="platform">—</dd></div>
                    <div class="saas-review-item"><dt>Tipe Properti GSC</dt><dd data-review-field="gsc_property_type">—</dd></div>
                    <div class="saas-review-item"><dt>Plugin SEO</dt><dd data-review-field="seo_plugin" data-review-fallback="Standalone">—</dd></div>
                    <div class="saas-review-item"><dt>URL Sitemap</dt><dd data-review-field="sitemap_url" data-review-fallback="Deteksi otomatis">—</dd></div>
                </dl>
            </div>
        </x-nb.wizard-step>
    </x-nb.wizard>
@endsection
