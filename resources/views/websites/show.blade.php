@extends('layouts.app')

@section('title', $website->name.' — Website Connection Wizard')
@section('breadcrumb', 'SEO TRACKER / Website Connections / '.$website->name)
@section('page_title', $website->name)

@section('content')
    @php
        $step1Done = true;
        $step2Done = in_array($website->verification_status->value, ['tag_detected', 'verified'], true);
        $step3Done = $website->isGscConnected() || $website->gsc_connection_status === 'manual_csv';
        $step4Done = $website->last_synced_at !== null;
        $dnsTxtValue = filled($website->google_verification_token)
            ? 'google-site-verification='.$website->google_verification_token
            : 'google-site-verification=TOKEN_DARI_GOOGLE';
        $metaTagSnippet = $website->googleMetaTagSnippet();
    @endphp

    <x-nb.page-header
        :title="$website->name.' ('.$website->domain.')'"
        :description="'Platform: '.$website->platform->label().' · '.($website->isDomainProperty() ? 'Domain Property (DNS TXT)' : 'URL-Prefix Property (HTML Meta Tag Direkomendasikan)')"
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge :variant="$website->verification_status->badgeVariant()">
                Verifikasi: {{ $website->verification_status->label() }}
            </x-nb.badge>
            @if ($website->isGscConnected())
                <x-nb.badge variant="pass">GSC API Connected</x-nb.badge>
            @elseif ($website->gsc_connection_status === 'manual_csv')
                <x-nb.badge variant="warning">GSC Manual CSV</x-nb.badge>
            @else
                <x-nb.badge variant="neutral">GSC Belum Terhubung</x-nb.badge>
            @endif
        </x-slot:badges>

        <x-slot:actions>
            <x-nb.button :href="route('websites.index')" size="sm" icon="bi-arrow-left">Daftar Website</x-nb.button>
            @if ($canManage)
                <form method="POST" action="{{ route('websites.sync', $website) }}" data-submit-lock>
                    @csrf
                    <x-nb.button type="submit" size="sm" variant="primary" icon="bi-play-fill" loading-text="Menganalisis...">
                        Mulai Analisis
                    </x-nb.button>
                </form>
            @endif
        </x-slot:actions>
    </x-nb.page-header>

    {{-- 4-Step Visual Progress Tracker --}}
    <div class="row g-2 mb-4">
        <div class="col-6 col-lg-3">
            <div class="nb-card p-3 h-100 {{ $step1Done ? 'nb-card-accent' : '' }}">
                <div class="small fw-bold text-uppercase text-muted">Langkah 1</div>
                <div class="fw-bold mt-1"><i class="bi bi-check-circle-fill text-success me-1"></i>Domain Terdaftar</div>
                <div class="small text-muted text-truncate">{{ $website->domain }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="nb-card p-3 h-100 {{ $step2Done ? 'nb-card-accent' : '' }}">
                <div class="small fw-bold text-uppercase text-muted">Langkah 2</div>
                <div class="fw-bold mt-1">
                    <i class="bi {{ $step2Done ? 'bi-check-circle-fill text-success' : 'bi-patch-check' }} me-1"></i>
                    Verifikasi Website
                </div>
                <div class="small text-muted">{{ $website->verification_status->label() }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="nb-card p-3 h-100 {{ $step3Done ? 'nb-card-accent' : '' }}">
                <div class="small fw-bold text-uppercase text-muted">Langkah 3</div>
                <div class="fw-bold mt-1">
                    <i class="bi {{ $step3Done ? 'bi-check-circle-fill text-success' : 'bi-google' }} me-1"></i>
                    Hubungkan GSC
                </div>
                <div class="small text-muted">
                    {{ $website->isGscConnected() ? 'Terhubung ('.strtoupper((string) $website->gsc_auth_mode).')' : ($website->gsc_connection_status === 'manual_csv' ? 'Manual CSV Import' : 'Belum terhubung') }}
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="nb-card p-3 h-100 {{ $step4Done ? 'nb-card-accent' : '' }}">
                <div class="small fw-bold text-uppercase text-muted">Langkah 4</div>
                <div class="fw-bold mt-1">
                    <i class="bi {{ $step4Done ? 'bi-check-circle-fill text-success' : 'bi-graph-up-arrow' }} me-1"></i>
                    Mulai Analisis
                </div>
                <div class="small text-muted">{{ $website->last_synced_at ? $website->last_synced_at->timezone(config('app.timezone'))->format('d M Y H:i') : 'Siap dijalankan' }}</div>
            </div>
        </div>
    </div>

    {{-- Clear Two-Part Architecture Guide: Website Connection vs Google Search Console --}}
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6">
            <div class="nb-card p-3 h-100">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                    <span class="fw-bold small"><i class="bi bi-globe2 text-primary me-1" aria-hidden="true"></i>Bagian A — Website Connection</span>
                    <x-nb.badge :variant="$website->verification_status->badgeVariant()">{{ $website->verification_status->label() }}</x-nb.badge>
                </div>
                <p class="small text-muted mb-0">
                    Untuk membaca &amp; menganalisis halaman website Anda (Domain, Platform, Verifikasi Kepemilikan, Sitemap, Crawler, dan Penemuan Artikel).
                </p>
            </div>
        </div>
        <div class="col-12 col-md-6">
            <div class="nb-card p-3 h-100">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                    <span class="fw-bold small"><i class="bi bi-google text-primary me-1" aria-hidden="true"></i>Bagian B — Google Search Console</span>
                    <x-nb.badge :variant="$website->isGscConnected() ? 'pass' : ($website->gsc_connection_status === 'manual_csv' ? 'warning' : 'neutral')">
                        {{ $website->isGscConnected() ? 'Terhubung' : ($website->gsc_connection_status === 'manual_csv' ? 'CSV Import' : 'Belum Terhubung') }}
                    </x-nb.badge>
                </div>
                <p class="small text-muted mb-0">
                    Untuk membaca performa pencarian Google (Clicks, Impressions, CTR, Average Position) melalui Service Account, OAuth, atau Import CSV gratis.
                </p>
            </div>
        </div>
    </div>

    @if ($website->platform->requiresJsRenderingNote())
        <x-nb.alert variant="info" title="Catatan Crawler untuk {{ $website->platform->label() }}" class="mb-4">
            Generic Website Connector membaca HTML publik yang dikirim server (SSR/SSG). Jika konten hanya dirender oleh JavaScript di browser (CSR murni), sebagian metadata mungkin tidak terbaca oleh crawler HTML standar.
        </x-nb.alert>
    @endif

    <div class="row g-4">
        <div class="col-12 col-lg-8 d-flex flex-column gap-4">
            {{-- STEP 2: WEBSITE OWNERSHIP VERIFICATION --}}
            <x-nb.card title="Langkah 2 — Verifikasi Kepemilikan Website" subtitle="Pilih salah satu metode resmi Google Search Console (tanpa login OAuth berulang)" :accent="true">
                <x-slot:headerActions>
                    <x-nb.badge :variant="$website->verification_status->badgeVariant()">
                        {{ $website->verification_status->label() }}
                    </x-nb.badge>
                </x-slot:headerActions>

                @if ($website->isDomainProperty())
                    <x-nb.alert variant="warning" title="Domain Property Memerlukan DNS TXT" class="mb-3">
                        Untuk <strong>Domain Property</strong> (<code>sc-domain:{{ $website->domain }}</code>), Google Search Console hanya mendukung verifikasi <strong>DNS TXT Record</strong> (HTML Meta Tag dan HTML File tidak tersedia).
                    </x-nb.alert>
                @endif

                {{-- Simple Method Selector Tabs --}}
                <ul class="nav nav-pills flex-wrap gap-2 mb-3" id="verificationMethodTabs" role="tablist">
                    @foreach ($wizardMethods as $method)
                        @php $isSelected = $activeMethod === $method; @endphp
                        <li class="nav-item" role="presentation">
                            <button
                                class="btn-nb btn-nb-sm {{ $isSelected ? 'btn-nb-primary' : '' }}"
                                id="tab-{{ $method->value }}"
                                data-bs-toggle="pill"
                                data-bs-target="#pane-{{ $method->value }}"
                                type="button"
                                role="tab"
                                aria-controls="pane-{{ $method->value }}"
                                aria-selected="{{ $isSelected ? 'true' : 'false' }}"
                            >
                                {{ $method->label() }}
                            </button>
                        </li>
                    @endforeach
                </ul>

                <div class="tab-content">
                    {{-- OPTION 1: HTML META TAG (RECOMMENDED) --}}
                    <div class="tab-pane fade {{ $activeMethod->value === 'meta_tag' ? 'show active' : '' }}" id="pane-meta_tag" role="tabpanel">
                        <p class="small mb-2">
                            <strong>Tempel kode ini di bagian HEAD website Anda, sebelum tag <code>&lt;/head&gt;</code> penutup.</strong>
                            Kode meta tag berasal langsung dari proses verifikasi resmi <strong>Google Search Console</strong> (URL-prefix property &rarr; metode <em>HTML Tag</em>).
                        </p>

                        <div class="p-3 mb-3 border border-2 border-dark rounded bg-light">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                <span class="small fw-bold">Kode Meta Tag Resmi Google</span>
                                <button type="button" class="btn-nb btn-nb-sm" data-copy-text="{{ $metaTagSnippet }}">
                                    <i class="bi bi-clipboard" aria-hidden="true"></i> Salin Kode
                                </button>
                            </div>
                            <code class="d-block font-monospace small text-break">{{ $metaTagSnippet }}</code>
                        </div>

                        @if ($canManage)
                            <form method="POST" action="{{ route('websites.verify', $website) }}" class="mb-3" data-submit-lock>
                                @csrf
                                <input type="hidden" name="method" value="meta_tag">
                                <label for="meta_verification_code" class="nb-label mb-1">Tempel Tag Meta atau Token dari Google Search Console</label>
                                <input
                                    id="meta_verification_code"
                                    type="text"
                                    name="verification_code"
                                    value="{{ old('verification_code', $website->google_verification_token ? $metaTagSnippet : '') }}"
                                    class="form-control nb-input mb-2"
                                    placeholder='<meta name="google-site-verification" content="TOKEN_DARI_GOOGLE" />'
                                >
                                <div class="d-flex flex-wrap gap-2">
                                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-search" loading-text="Memeriksa HEAD...">
                                        Periksa Kode
                                    </x-nb.button>
                                    <button class="btn-nb btn-nb-sm" type="button" data-bs-toggle="collapse" data-bs-target="#guideMetaTag">
                                        <i class="bi bi-book" aria-hidden="true"></i> Lihat Panduan
                                    </button>
                                </div>
                            </form>
                        @endif

                        <div class="collapse mb-3" id="guideMetaTag">
                            <div class="p-3 border border-2 border-dark rounded bg-white small">
                                <div class="fw-bold mb-1">Langkah Singkat Pemasangan HTML Meta Tag:</div>
                                <ol class="mb-0 ps-3 d-flex flex-column gap-1">
                                    <li>Buka <strong>Google Search Console</strong> &rarr; Tambah Properti &rarr; pilih <strong>URL Prefix</strong> (<code>{{ $website->suggestedGscPropertyUrl() }}</code>).</li>
                                    <li>Pilih metode verifikasi <strong>Tag HTML (HTML Tag)</strong> lalu salin kode <code>&lt;meta name="google-site-verification" ... /&gt;</code>.</li>
                                    <li>Tempelkan kode tersebut di dalam tag <code>&lt;head&gt; ... &lt;/head&gt;</code> pada halaman beranda website Anda (di WordPress dapat ditempel pada <code>header.php</code> atau plugin header script).</li>
                                    <li>Tempelkan kode yang sama pada kolom di atas lalu klik <strong>Periksa Kode</strong> untuk memastikan kode sudah terbaca secara publik.</li>
                                    <li>Kembali ke Google Search Console dan klik <strong>Verifikasi</strong>, lalu lanjutkan ke <strong>Langkah 3</strong>.</li>
                                </ol>
                            </div>
                        </div>

                        <x-nb.alert variant="info" title="Catatan Penting: Verifikasi ≠ Akses Data API">
                            HTML Meta Tag membuktikan kepemilikan website di Google Search Console, tetapi <strong>tidak</strong> memberikan akses langsung ke data Search Analytics API. Setelah kode terdeteksi, lanjutkan ke <strong>Langkah 3</strong> untuk menghubungkan akses baca GSC.
                        </x-nb.alert>
                    </div>

                    {{-- OPTION 2: DNS TXT RECORD --}}
                    <div class="tab-pane fade {{ $activeMethod->value === 'dns_txt' ? 'show active' : '' }}" id="pane-dns_txt" role="tabpanel">
                        <p class="small mb-2">
                            Tambahkan record DNS TXT resmi dari Google Search Console pada panel DNS domain <strong>{{ $website->domain }}</strong>. Metode ini wajib untuk <strong>Domain Property</strong>.
                        </p>

                        <dl class="nb-kv-list mb-3">
                            <div class="nb-kv-row">
                                <dt>Host / Name</dt>
                                <dd><code>@</code> (atau <code>{{ $website->domain }}</code>)</dd>
                            </div>
                            <div class="nb-kv-row">
                                <dt>Record Type</dt>
                                <dd><code>TXT</code></dd>
                            </div>
                            <div class="nb-kv-row">
                                <dt>Value</dt>
                                <dd class="d-flex flex-wrap align-items-center gap-2">
                                    <code class="text-break">{{ $dnsTxtValue }}</code>
                                    <button type="button" class="btn-nb btn-nb-sm" data-copy-text="{{ $dnsTxtValue }}">
                                        <i class="bi bi-clipboard" aria-hidden="true"></i> Salin
                                    </button>
                                </dd>
                            </div>
                        </dl>

                        @if ($canManage)
                            <form method="POST" action="{{ route('websites.verify', $website) }}" class="mb-3" data-submit-lock>
                                @csrf
                                <input type="hidden" name="method" value="dns_txt">
                                <label for="dns_verification_code" class="nb-label mb-1">Tempel Nilai TXT Resmi dari Google Search Console</label>
                                <input
                                    id="dns_verification_code"
                                    type="text"
                                    name="verification_code"
                                    value="{{ old('verification_code', $website->google_verification_token ? $dnsTxtValue : '') }}"
                                    class="form-control nb-input mb-2"
                                    placeholder="google-site-verification=TOKEN_DARI_GOOGLE"
                                >
                                <x-nb.button type="submit" variant="primary" size="sm" icon="bi-search" loading-text="Memeriksa DNS...">
                                    Periksa DNS TXT
                                </x-nb.button>
                            </form>
                        @endif
                    </div>

                    {{-- OPTION 3: HTML FILE VERIFICATION --}}
                    <div class="tab-pane fade {{ $activeMethod->value === 'html_file' ? 'show active' : '' }}" id="pane-html_file" role="tabpanel">
                        <p class="small mb-2">
                            Unggah file verifikasi HTML resmi dari Google Search Console ke folder root publik website Anda (hanya berlaku untuk <strong>URL-prefix property</strong> dan harus dapat diakses tanpa login).
                        </p>

                        <dl class="nb-kv-list mb-3">
                            <div class="nb-kv-row">
                                <dt>Nama File Resmi</dt>
                                <dd><code>{{ $website->google_verification_filename ?: 'googleXXXXXXXXXXXX.html' }}</code></dd>
                            </div>
                            <div class="nb-kv-row">
                                <dt>Lokasi Upload</dt>
                                <dd class="text-break"><code>{{ rtrim($website->base_url, '/') }}/{{ $website->google_verification_filename ?: 'googleXXXXXXXXXXXX.html' }}</code></dd>
                            </div>
                        </dl>

                        @if ($canManage)
                            <form method="POST" action="{{ route('websites.verify', $website) }}" class="mb-3" data-submit-lock>
                                @csrf
                                <input type="hidden" name="method" value="html_file">
                                <label for="html_verification_filename" class="nb-label mb-1">Nama File HTML dari Google Search Console</label>
                                <input
                                    id="html_verification_filename"
                                    type="text"
                                    name="verification_filename"
                                    value="{{ old('verification_filename', $website->google_verification_filename) }}"
                                    class="form-control nb-input mb-2"
                                    placeholder="google1234567890abcdef.html"
                                >
                                <div class="d-flex flex-wrap gap-2">
                                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-search" loading-text="Memeriksa File...">
                                        Periksa File
                                    </x-nb.button>
                                    @if (filled($website->google_verification_filename))
                                        <x-nb.button :href="route('websites.verification-file', $website)" size="sm" icon="bi-download">
                                            Unduh File HTML
                                        </x-nb.button>
                                    @endif
                                </div>
                            </form>
                        @endif
                    </div>

                    {{-- OPTION 4: GOOGLE ANALYTICS / TAG MANAGER --}}
                    <div class="tab-pane fade {{ $activeMethod->value === 'ga_gtm' ? 'show active' : '' }}" id="pane-ga_gtm" role="tabpanel">
                        <p class="small mb-2">
                            Apabila website Anda sudah memasang <strong>Google Analytics (GA4)</strong> atau <strong>Google Tag Manager (GTM)</strong> dan akun Google Anda memiliki izin Edit/Publish yang sesuai, Google Search Console menyediakan verifikasi langsung tanpa kode tambahan.
                        </p>
                        <x-nb.alert variant="warning" title="Penting" class="mb-3">
                            Terdeteksinya kode tracking GA/GTM pada HTML publik <strong>tidak otomatis</strong> membuktikan kepemilikan website. Verifikasi tetap harus diselesaikan di Google Search Console dengan akun yang berwenang.
                        </x-nb.alert>

                        @if ($canManage)
                            <form method="POST" action="{{ route('websites.verify', $website) }}" data-submit-lock>
                                @csrf
                                <input type="hidden" name="method" value="ga_gtm">
                                <x-nb.button type="submit" variant="secondary" size="sm" icon="bi-search" loading-text="Memeriksa GA/GTM...">
                                    Periksa Ketersediaan Kode GA / GTM
                                </x-nb.button>
                            </form>
                        @endif
                    </div>
                </div>
            </x-nb.card>

            {{-- STEP 3: CONNECT GOOGLE SEARCH CONSOLE DATA --}}
            <x-nb.card title="Langkah 3 — Hubungkan Data Google Search Console" subtitle="Utama: Service Account (tanpa popup OAuth berulang) · Alternatif: OAuth 2.0 · Fallback: Import CSV">
                <dl class="nb-kv-list mb-3">
                    <div class="nb-kv-row">
                        <dt>Properti GSC Website</dt>
                        <dd class="fw-bold text-break">{{ $website->gsc_property_url ?: 'Belum terhubung' }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Status Koneksi</dt>
                        <dd>
                            @if ($website->isGscConnected())
                                <x-nb.badge variant="pass">Connected ({{ strtoupper((string) $website->gsc_auth_mode) }})</x-nb.badge>
                            @elseif ($website->gsc_connection_status === 'manual_csv')
                                <x-nb.badge variant="warning">Manual CSV Import</x-nb.badge>
                            @elseif ($website->gsc_connection_status === 'error')
                                <x-nb.badge variant="fail">Gagal Terhubung</x-nb.badge>
                            @else
                                <x-nb.badge variant="neutral">Belum Terhubung</x-nb.badge>
                            @endif
                        </dd>
                    </div>
                </dl>

                @if ($website->gsc_last_error)
                    <x-nb.alert variant="warning" title="Detail Kendala Koneksi GSC Terakhir" class="mb-3">
                        {{ $website->gsc_last_error }}
                    </x-nb.alert>
                @endif

                {{-- Option 1: Service Account (Primary — No Repeated OAuth Popup) --}}
                <div class="p-3 mb-3 border border-2 border-dark rounded bg-light">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <div class="fw-bold">
                            <i class="bi bi-shield-check me-1" aria-hidden="true"></i>
                            Opsi Utama: Service Account (Tanpa Popup OAuth Berulang)
                        </div>
                        <x-nb.badge :variant="$serviceAccount['configured'] ? 'pass' : 'warning'">
                            {{ $serviceAccount['configured'] ? 'Siap' : 'Perlu Setup Admin' }}
                        </x-nb.badge>
                    </div>

                    @if ($serviceAccount['configured'] && filled($serviceAccount['client_email']))
                        <p class="small mb-2">
                            Tambahkan email Service Account berikut pada <strong>Google Search Console &rarr; Settings &rarr; Users and permissions</strong> dengan izin <strong>Restricted (baca)</strong>, lalu klik <strong>Periksa Koneksi GSC</strong>:
                        </p>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                            <code class="p-2 bg-white border border-dark rounded small text-break">{{ $serviceAccount['client_email'] }}</code>
                            <button type="button" class="btn-nb btn-nb-sm" data-copy-text="{{ $serviceAccount['client_email'] }}">
                                <i class="bi bi-clipboard" aria-hidden="true"></i> Salin Email
                            </button>
                        </div>

                        @if ($canManage)
                            <form method="POST" action="{{ route('websites.connect-service-account', $website) }}" class="row g-2 align-items-end" data-submit-lock>
                                @csrf
                                <div class="col-12 col-sm-8">
                                    <label for="sa_property_url" class="nb-label mb-1">Properti GSC Website</label>
                                    <input
                                        id="sa_property_url"
                                        type="text"
                                        name="gsc_property_url"
                                        value="{{ old('gsc_property_url', $website->suggestedGscPropertyUrl()) }}"
                                        class="form-control nb-input"
                                        placeholder="https://{{ $website->domain }}/ atau sc-domain:{{ $website->domain }}"
                                    >
                                </div>
                                <div class="col-12 col-sm-4">
                                    <x-nb.button type="submit" variant="primary" class="w-100" icon="bi-plug-fill" loading-text="Memeriksa...">
                                        Periksa Koneksi GSC
                                    </x-nb.button>
                                </div>
                            </form>
                        @endif
                    @else
                        <p class="small text-muted mb-2">
                            Konfigurasi Service Account sistem perlu disiapkan terlebih dahulu oleh <strong>Administrator</strong> (Staff tidak perlu membuat Google Cloud project sendiri).
                        </p>
                        @if ($canManage)
                            <x-nb.button :href="route('google.connection.show')" size="sm" variant="secondary" icon="bi-gear-fill">
                                Konfigurasi Service Account (Admin)
                            </x-nb.button>
                        @endif
                    @endif
                </div>

                {{-- Option 2: Alternative OAuth Property Mapping --}}
                @if ($canManage)
                    <details class="mb-3">
                        <summary class="small fw-bold" style="cursor: pointer;">Opsi Alternatif: Pemetaan Properti Google OAuth 2.0</summary>
                        <div class="pt-3">
                            <form method="POST" action="{{ route('websites.gsc-property', $website) }}" class="row g-2 align-items-end mb-2">
                                @csrf
                                <div class="col-12 col-sm-8">
                                    <label for="gsc_property_url" class="nb-label mb-1">URL Properti GSC</label>
                                    <input
                                        id="gsc_property_url"
                                        type="text"
                                        name="gsc_property_url"
                                        value="{{ old('gsc_property_url', $website->suggestedGscPropertyUrl()) }}"
                                        class="form-control nb-input"
                                        placeholder="https://{{ $website->domain }}/ atau sc-domain:{{ $website->domain }}"
                                        required
                                    >
                                </div>
                                <div class="col-12 col-sm-4">
                                    <x-nb.button type="submit" variant="secondary" class="w-100" icon="bi-link-45deg">
                                        Petakan Properti
                                    </x-nb.button>
                                </div>
                            </form>
                            <x-nb.button :href="route('google.connection.show')" size="sm" icon="bi-google">
                                Buka Pengaturan Google OAuth
                            </x-nb.button>
                        </div>
                    </details>

                    @if ($website->gsc_property_url)
                        <form method="POST" action="{{ route('websites.disconnect-gsc', $website) }}" data-confirm="Lepaskan koneksi properti GSC untuk website ini?" class="mb-3">
                            @csrf
                            <x-nb.button type="submit" size="sm" variant="danger" icon="bi-plug">
                                Disconnect GSC
                            </x-nb.button>
                        </form>
                    @endif

                    {{-- Option 3: Manual CSV Import Fallback --}}
                    <details class="border-top border-dark pt-3" @if (is_array($csvPreview)) open @endif>
                        <summary class="small fw-bold" style="cursor: pointer;">
                            Opsi Fallback Manual: Import CSV dari Google Search Console
                        </summary>
                        <div class="pt-3">
                            <p class="small text-muted mb-3">
                                Jika GSC API belum dapat dihubungkan, Anda dapat mengunggah file export CSV resmi dari Google Search Console (Queries, Pages, Country, Device, atau Search Appearance). Mode ini bersifat <strong>manual</strong> dan menyimpan rentang tanggal yang Anda tentukan.
                            </p>

                            <form method="POST" action="{{ route('websites.gsc-csv.preview', $website) }}" enctype="multipart/form-data" class="row g-2 align-items-end mb-3" data-submit-lock>
                                @csrf
                                <div class="col-12 col-md-5">
                                    <label for="gsc_csv_file" class="nb-label mb-1">File CSV Export GSC</label>
                                    <input id="gsc_csv_file" type="file" name="csv_file" accept=".csv,.txt,text/csv" class="form-control nb-input" required>
                                </div>
                                <div class="col-6 col-md-2">
                                    <label for="csv_start_date" class="nb-label mb-1">Mulai</label>
                                    <input id="csv_start_date" type="date" name="start_date" value="{{ old('start_date', now()->subDays(28)->toDateString()) }}" class="form-control nb-input" required>
                                </div>
                                <div class="col-6 col-md-2">
                                    <label for="csv_end_date" class="nb-label mb-1">Akhir</label>
                                    <input id="csv_end_date" type="date" name="end_date" value="{{ old('end_date', now()->subDays(2)->toDateString()) }}" class="form-control nb-input" required>
                                </div>
                                <div class="col-12 col-md-3">
                                    <x-nb.button type="submit" variant="secondary" class="w-100" icon="bi-eye" loading-text="Memeriksa...">
                                        Pratinjau CSV
                                    </x-nb.button>
                                </div>
                            </form>

                            @if (is_array($csvPreview))
                                <div class="p-3 border border-2 border-dark rounded bg-light">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                        <div>
                                            <div class="fw-bold small">Pratinjau: {{ $csvPreview['filename'] }} ({{ $csvPreview['report_label'] }})</div>
                                            <div class="small text-muted">
                                                Periode: <strong>{{ $csvPreview['start_date'] }}</strong> s.d. <strong>{{ $csvPreview['end_date'] }}</strong> &middot;
                                                Valid: <strong>{{ number_format((int) $csvPreview['valid_rows']) }}</strong> baris
                                                @if (($csvPreview['skipped_rows'] ?? 0) > 0)
                                                    &middot; Dilewati: {{ number_format((int) $csvPreview['skipped_rows']) }}
                                                @endif
                                            </div>
                                        </div>
                                        <x-nb.badge variant="warning">Manual CSV Import</x-nb.badge>
                                    </div>

                                    @if (! empty($csvPreview['warnings']))
                                        <ul class="small text-warning-emphasis mb-2 ps-3">
                                            @foreach ($csvPreview['warnings'] as $warning)
                                                <li>{{ $warning }}</li>
                                            @endforeach
                                        </ul>
                                    @endif

                                    <div class="table-responsive mb-3">
                                        <table class="table table-sm table-bordered border-dark bg-white mb-0 small">
                                            <thead>
                                                <tr>
                                                    @foreach ($csvPreview['dimension_schema'] as $dim)
                                                        <th class="text-uppercase">{{ $dim }}</th>
                                                    @endforeach
                                                    <th class="text-end">Clicks</th>
                                                    <th class="text-end">Impressions</th>
                                                    <th class="text-end">CTR</th>
                                                    <th class="text-end">Avg Pos</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($csvPreview['preview_rows'] as $row)
                                                    <tr>
                                                        @foreach ($csvPreview['dimension_schema'] as $dim)
                                                            <td class="text-break">{{ $row['dimensions'][$dim] ?? '—' }}</td>
                                                        @endforeach
                                                        <td class="text-end tabular-nums">{{ number_format((int) $row['clicks']) }}</td>
                                                        <td class="text-end tabular-nums">{{ number_format((int) $row['impressions']) }}</td>
                                                        <td class="text-end tabular-nums">{{ number_format((float) $row['ctr'] * 100, 2) }}%</td>
                                                        <td class="text-end tabular-nums">{{ $row['position'] !== null ? number_format((float) $row['position'], 2) : '—' }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>

                                    <form method="POST" action="{{ route('websites.gsc-csv.import', $website) }}" data-submit-lock>
                                        @csrf
                                        <input type="hidden" name="preview_token" value="{{ $csvPreview['token'] }}">
                                        <x-nb.button type="submit" variant="primary" size="sm" icon="bi-upload" loading-text="Mengimpor...">
                                            Konfirmasi &amp; Simpan Import CSV
                                        </x-nb.button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    </details>
                @endif
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-4 d-flex flex-column gap-4">
            {{-- STEP 4: START ANALYSIS --}}
            <x-nb.card title="Langkah 4 — Mulai Analisis" subtitle="Sinkronisasi konten dan siapkan audit SEO">
                <p class="small text-muted mb-3">
                    Jalankan sinkronisasi website untuk mendeteksi halaman/artikel dan mempersiapkan audit SEO maupun inventaris keyword.
                </p>
                @if ($canManage)
                    <form method="POST" action="{{ route('websites.sync', $website) }}" data-submit-lock>
                        @csrf
                        <x-nb.button type="submit" variant="primary" class="w-100" icon="bi-play-circle-fill" loading-text="Memulai analisis...">
                            Mulai Analisis &amp; Sinkronkan
                        </x-nb.button>
                    </form>
                @endif
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <x-nb.button :href="route('keyword-inventory.index', ['website_id' => $website->id])" size="sm" icon="bi-key">
                        Keyword Inventory
                    </x-nb.button>
                    <x-nb.button :href="route('articles.index')" size="sm" icon="bi-file-text">
                        Artikel
                    </x-nb.button>
                </div>
            </x-nb.card>

            @if ($canManage)
                <x-nb.card title="Edit Pengaturan Website">
                    <form method="POST" action="{{ route('websites.update', $website) }}" data-submit-lock>
                        @csrf
                        @method('PUT')

                        <x-nb.input name="name" label="Nama Website" :value="$website->name" :required="true" />
                        <x-nb.select
                            name="platform"
                            label="Platform"
                            :options="collect($platforms)->mapWithKeys(fn ($p) => [$p->value => $p->label()])->all()"
                            :selected="$website->platform->value"
                            :required="true"
                        />
                        <x-nb.select
                            name="gsc_property_type"
                            label="Jenis Property GSC"
                            :options="['url_prefix' => 'URL-Prefix Property', 'domain' => 'Domain Property (sc-domain:)']"
                            :selected="$website->gsc_property_type ?? 'url_prefix'"
                        />
                        <x-nb.select
                            name="seo_plugin"
                            label="Plugin SEO Opsional"
                            :options="['none' => 'Tanpa Plugin SEO / Standalone', 'yoast' => 'Yoast SEO (Opsional)', 'rank_math' => 'Rank Math (Opsional)', 'other' => 'Lainnya']"
                            :selected="$website->seo_plugin ?? 'none'"
                        />
                        <x-nb.input name="sitemap_url" type="url" label="URL Sitemap (Opsional)" :value="$website->sitemap_url" />
                        <x-nb.select
                            name="status"
                            label="Status"
                            :options="['active' => 'Aktif', 'inactive' => 'Nonaktif']"
                            :selected="$website->status"
                            :required="true"
                        />

                        <x-nb.button type="submit" variant="secondary" size="sm" icon="bi-save" loading-text="Menyimpan...">
                            Simpan Perubahan
                        </x-nb.button>
                    </form>
                </x-nb.card>

                <x-nb.card title="Arsipkan Website">
                    <p class="small text-muted mb-3">
                        Menghapus website menggunakan soft delete agar histori artikel dan audit tidak hilang secara permanen.
                    </p>
                    <form method="POST" action="{{ route('websites.destroy', $website) }}" data-confirm="Arsipkan website {{ $website->name }}?">
                        @csrf
                        @method('DELETE')
                        <x-nb.button type="submit" variant="danger" size="sm" icon="bi-trash3">
                            Hapus Website
                        </x-nb.button>
                    </form>
                </x-nb.card>
            @endif
        </div>
    </div>
@endsection
