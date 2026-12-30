@extends('layouts.app')

@section('title', 'Tambah Website — Langkah 1 dari 4')
@section('breadcrumb', 'SEO TRACKER / Websites / Tambah Website')
@section('page_title', 'Tambah Website')

@section('content')
    <div class="mb-3">
        <a href="{{ route('websites.index') }}" class="small text-muted text-decoration-none d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Kembali ke Daftar Website</span>
        </a>
    </div>

    <div class="saas-wizard-shell">
        {{-- Single Clean Unified Progress Bar (Langkah 1 dari 4) --}}
        <div class="saas-wizard-header">
            <h2 class="h4 fw-bold mb-1">Tambah Website</h2>
            <div class="saas-wizard-progress-meta mt-2">
                <span class="saas-wizard-step-counter">Langkah 1 dari 4 — Informasi Website</span>
                <span class="small text-muted">25%</span>
            </div>
            <div class="saas-wizard-progress-track">
                <div class="saas-wizard-progress-fill" style="width: 25%;"></div>
            </div>
            <div class="small text-muted d-flex flex-wrap gap-3">
                <span class="fw-bold text-primary">1. Informasi Website</span>
                <span>2. Verifikasi Website</span>
                <span>3. Google Search Console</span>
                <span>4. Crawling &amp; Review</span>
            </div>
        </div>

        <form method="POST" action="{{ route('websites.store') }}" class="saas-wizard-card" data-submit-lock>
            @csrf
            <div class="saas-wizard-body">
                <div class="saas-wizard-step-intro">
                    <h3 class="h5 fw-bold mb-1">Website mana yang ingin Anda kelola?</h3>
                    <p class="small text-muted mb-0">
                        Masukkan website yang ingin dipantau dan dianalisis oleh SEO TRACKER.
                    </p>
                </div>

                <div class="row g-3">
                    <div class="col-12">
                        <label for="website_name" class="nb-label">Website Name <span class="text-danger">*</span></label>
                        <input
                            id="website_name"
                            type="text"
                            name="name"
                            value="{{ old('name') }}"
                            class="form-control nb-input @error('name') is-invalid @enderror"
                            required
                            maxlength="160"
                            placeholder="Misal: Website Resmi Perusahaan"
                        >
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-12">
                        <label for="website_base_url" class="nb-label">Website URL <span class="text-danger">*</span></label>
                        <input
                            id="website_base_url"
                            type="text"
                            name="base_url"
                            value="{{ old('base_url') }}"
                            class="form-control nb-input @error('base_url') is-invalid @enderror"
                            required
                            maxlength="255"
                            placeholder="https://example.com"
                        >
                        <div class="form-text small">Mendukung HTTPS, www, non-www, dan subdomain. Contoh: <code>https://example.com</code></div>
                        @error('base_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="website_platform" class="nb-label">Platform Website <span class="text-danger">*</span></label>
                        <select id="website_platform" name="platform" class="form-select nb-input @error('platform') is-invalid @enderror" required>
                            @foreach ($platforms as $p)
                                <option value="{{ $p->value }}" @selected(old('platform', 'wordpress') === $p->value)>{{ $p->label() }}</option>
                            @endforeach
                        </select>
                        @error('platform')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="website_seo_plugin" class="nb-label">Plugin SEO (Opsional)</label>
                        <select id="website_seo_plugin" name="seo_plugin" class="form-select nb-input">
                            <option value="none" @selected(old('seo_plugin', 'none') === 'none')>Otomatis / Tanpa Plugin Khusus</option>
                            <option value="yoast" @selected(old('seo_plugin') === 'yoast')>Yoast SEO (WordPress)</option>
                            <option value="rank_math" @selected(old('seo_plugin') === 'rank_math')>Rank Math (WordPress)</option>
                            <option value="other" @selected(old('seo_plugin') === 'other')>Lainnya</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="saas-wizard-footer">
                <div class="saas-wizard-footer-left">
                    <a href="{{ route('websites.index') }}" class="btn-nb btn-nb-ghost">Cancel</a>
                </div>
                <div class="saas-wizard-footer-right">
                    <button type="submit" class="btn-nb btn-nb-primary" data-loading-text="Menyimpan...">
                        <span>Continue</span>
                        <i class="bi bi-arrow-right" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
        </form>
    </div>
@endsection
