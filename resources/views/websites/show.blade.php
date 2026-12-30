@extends('layouts.app')

@section('title', $website->name.' — Website Setup')
@section('breadcrumb', 'SEO TRACKER / Websites / '.$website->name)
@section('page_title', $website->name)

@section('content')
    @php
        $stepVerifyDone = in_array($website->verification_status->value, ['tag_detected', 'verified'], true);
        $stepGscDone = $website->isGscConnected() || $website->gsc_connection_status === 'manual_csv';
        $stepAnalyzeDone = $website->last_synced_at !== null;
        $dnsTxtValue = filled($website->google_verification_token)
            ? 'google-site-verification='.$website->google_verification_token
            : 'google-site-verification=TOKEN_DARI_GOOGLE';
        $metaTagSnippet = $website->googleMetaTagSnippet();

        $wizardSteps = [
            'verify' => ['num' => 1, 'label' => 'Verifikasi Website', 'done' => $stepVerifyDone],
            'gsc' => ['num' => 2, 'label' => 'Hubungkan GSC', 'done' => $stepGscDone],
            'analyze' => ['num' => 3, 'label' => 'Mulai Analisis', 'done' => $stepAnalyzeDone],
        ];
        $currentNum = $wizardSteps[$activeStep]['num'] ?? 3;
        $progressPct = (int) round(($currentNum / 3) * 100);
    @endphp

    <div class="mb-3">
        <a href="{{ route('websites.index') }}" class="small text-muted text-decoration-none d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Kembali ke Daftar Website</span>
        </a>
    </div>

    <div class="saas-wizard-shell">
        {{-- Focused Header --}}
        <div class="saas-wizard-header">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                <div class="min-w-0">
                    <h2 class="h4 fw-bold mb-1">{{ $website->name }}</h2>
                    <div class="small text-muted">
                        {{ $website->domain }} · {{ $website->platform->label() }} ·
                        {{ $website->isDomainProperty() ? 'Domain Property' : 'URL-Prefix Property' }}
                    </div>
                    <div class="small text-muted mt-1">
                        <span class="fw-semibold text-dark">Bagian A — Website Connection</span> (Verifikasi &amp; Crawler) ·
                        <span class="fw-semibold text-dark">Bagian B — Google Search Console</span> (Data Klik &amp; Impresi)
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-1 flex-shrink-0">
                    <x-nb.badge :variant="$website->verification_status->badgeVariant()">
                        {{ $website->verification_status->label() }}
                    </x-nb.badge>
                    <x-nb.badge :variant="$website->isGscConnected() ? 'pass' : ($website->gsc_connection_status === 'manual_csv' ? 'warning' : 'neutral')">
                        {{ $website->isGscConnected() ? 'GSC Connected' : ($website->gsc_connection_status === 'manual_csv' ? 'Manual CSV' : 'GSC Belum') }}
                    </x-nb.badge>
                </div>
            </div>

            {{-- Progress Indicator --}}
            <div class="saas-wizard-progress-meta">
                <span class="saas-wizard-step-counter">
                    @if ($activeStep === 'settings')
                        Pengaturan Website — {{ $website->domain }}
                    @else
                        Step {{ $currentNum }} of 3 — {{ $wizardSteps[$activeStep]['label'] }}
                    @endif
                </span>
                <a href="{{ route('websites.show', ['website' => $website, 'step' => $activeStep === 'settings' ? 'verify' : 'settings']) }}" class="small text-decoration-none fw-semibold">
                    {{ $activeStep === 'settings' ? 'Kembali ke Setup Wizard' : 'Pengaturan Website' }}
                </a>
            </div>

            <div class="saas-wizard-progress-track">
                <div class="saas-wizard-progress-fill" style="width: {{ $activeStep === 'settings' ? 100 : $progressPct }}%;"></div>
            </div>

            <ol class="saas-wizard-stepper" aria-label="Tahapan setup website">
                @foreach ($wizardSteps as $stepKey => $meta)
                    <li class="saas-wizard-stepper-item {{ $activeStep === $stepKey ? 'is-active' : ($meta['done'] ? 'is-done' : '') }}">
                        <a href="{{ route('websites.show', ['website' => $website, 'step' => $stepKey]) }}" class="saas-wizard-stepper-btn text-decoration-none">
                            <span class="saas-wizard-stepper-num">
                                <span class="step-index">{{ $meta['num'] }}</span>
                                <i class="bi bi-check-lg step-check" aria-hidden="true"></i>
                            </span>
                            <span class="saas-wizard-stepper-label">{{ $meta['label'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ol>
        </div>

        {{-- ACTIVE STEP CARD (ONLY 1 STEP SHOWN AT A TIME) --}}
        <div class="saas-wizard-card">
            <div class="saas-wizard-body">
                @if ($activeStep === 'verify')
                    {{-- STEP 1: VERIFICATION --}}
                    <div class="saas-wizard-step-intro">
                        <h3 class="h5 fw-bold mb-1">Verifikasi Kepemilikan Website</h3>
                        <p class="small text-muted mb-0">
                            Pilih satu metode verifikasi resmi Google Search Console untuk membuktikan kontrol atas <strong>{{ $website->domain }}</strong>.
                        </p>
                    </div>

                    @if ($website->isDomainProperty())
                        <x-nb.alert variant="warning" title="Domain Property Memerlukan DNS TXT" class="mb-3">
                            Untuk Domain Property (<code>sc-domain:{{ $website->domain }}</code>), Google Search Console hanya mendukung verifikasi <strong>DNS TXT Record</strong>.
                        </x-nb.alert>
                    @endif

                    <ul class="nav nav-pills flex-wrap gap-2 mb-3" id="verificationMethodTabs" role="tablist">
                        @foreach ($wizardMethods as $method)
                            @php $isSelected = $activeMethod === $method; @endphp
                            <li class="nav-item" role="presentation">
                                <button
                                    class="btn-nb btn-nb-sm {{ $isSelected ? 'btn-nb-primary' : 'btn-nb-outline' }}"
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
                        {{-- HTML META TAG --}}
                        <div class="tab-pane fade {{ $activeMethod->value === 'meta_tag' ? 'show active' : '' }}" id="pane-meta_tag" role="tabpanel">
                            <p class="small text-muted mb-2">
                                Tempel tag meta resmi dari Google Search Console di dalam bagian <code>&lt;head&gt;</code> beranda website Anda.
                            </p>
                            <div class="p-3 mb-3 border rounded bg-light">
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                    <span class="small fw-bold">Contoh Tag Meta Google</span>
                                    <button type="button" class="btn-nb btn-nb-outline btn-nb-sm" data-copy-text="{{ $metaTagSnippet }}">
                                        <i class="bi bi-clipboard" aria-hidden="true"></i> Salin
                                    </button>
                                </div>
                                <code class="d-block font-monospace small text-break">{{ $metaTagSnippet }}</code>
                            </div>

                            @if ($canManage)
                                <form method="POST" action="{{ route('websites.verify', $website) }}" data-submit-lock>
                                    @csrf
                                    <input type="hidden" name="method" value="meta_tag">
                                    <div class="mb-3">
                                        <label for="meta_verification_code" class="nb-label">Tag Meta atau Token dari Google Search Console</label>
                                        <input
                                            id="meta_verification_code"
                                            type="text"
                                            name="verification_code"
                                            value="{{ old('verification_code', $website->google_verification_token ? $metaTagSnippet : '') }}"
                                            class="form-control nb-input"
                                            placeholder='<meta name="google-site-verification" content="TOKEN_DARI_GOOGLE" />'
                                        >
                                    </div>
                                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-search" loading-text="Memeriksa...">
                                        Periksa Kode Verifikasi
                                    </x-nb.button>
                                </form>
                            @endif
                        </div>

                        {{-- DNS TXT --}}
                        <div class="tab-pane fade {{ $activeMethod->value === 'dns_txt' ? 'show active' : '' }}" id="pane-dns_txt" role="tabpanel">
                            <p class="small text-muted mb-3">
                                Tambahkan TXT Record berikut pada pengaturan DNS domain <strong>{{ $website->domain }}</strong>.
                            </p>
                            <dl class="saas-review-grid mb-3 p-3 border rounded bg-light">
                                <div class="saas-review-item"><dt>Host / Name</dt><dd><code>@</code></dd></div>
                                <div class="saas-review-item"><dt>Record Type</dt><dd><code>TXT</code></dd></div>
                                <div class="saas-review-item">
                                    <dt>Value</dt>
                                    <dd class="d-flex flex-wrap align-items-center gap-2">
                                        <code class="text-break">{{ $dnsTxtValue }}</code>
                                        <button type="button" class="btn-nb btn-nb-outline btn-nb-sm" data-copy-text="{{ $dnsTxtValue }}">Salin</button>
                                    </dd>
                                </div>
                            </dl>

                            @if ($canManage)
                                <form method="POST" action="{{ route('websites.verify', $website) }}" data-submit-lock>
                                    @csrf
                                    <input type="hidden" name="method" value="dns_txt">
                                    <div class="mb-3">
                                        <label for="dns_verification_code" class="nb-label">Nilai TXT Resmi dari Google</label>
                                        <input
                                            id="dns_verification_code"
                                            type="text"
                                            name="verification_code"
                                            value="{{ old('verification_code', $website->google_verification_token ? $dnsTxtValue : '') }}"
                                            class="form-control nb-input"
                                            placeholder="google-site-verification=TOKEN_DARI_GOOGLE"
                                        >
                                    </div>
                                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-search" loading-text="Memeriksa DNS...">
                                        Periksa DNS TXT
                                    </x-nb.button>
                                </form>
                            @endif
                        </div>

                        {{-- HTML FILE --}}
                        <div class="tab-pane fade {{ $activeMethod->value === 'html_file' ? 'show active' : '' }}" id="pane-html_file" role="tabpanel">
                            <p class="small text-muted mb-3">
                                Unggah file HTML resmi Google ke folder root website Anda (<code>{{ rtrim($website->base_url, '/') }}/{{ $website->google_verification_filename ?: 'googleXXXXXXXX.html' }}</code>).
                            </p>
                            @if ($canManage)
                                <form method="POST" action="{{ route('websites.verify', $website) }}" data-submit-lock>
                                    @csrf
                                    <input type="hidden" name="method" value="html_file">
                                    <div class="mb-3">
                                        <label for="html_verification_filename" class="nb-label">Nama File HTML</label>
                                        <input
                                            id="html_verification_filename"
                                            type="text"
                                            name="verification_filename"
                                            value="{{ old('verification_filename', $website->google_verification_filename) }}"
                                            class="form-control nb-input"
                                            placeholder="google1234567890abcdef.html"
                                        >
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <x-nb.button type="submit" variant="primary" size="sm" icon="bi-search" loading-text="Memeriksa...">
                                            Periksa File
                                        </x-nb.button>
                                        @if (filled($website->google_verification_filename))
                                            <a href="{{ route('websites.verification-file', $website) }}" class="btn-nb btn-nb-outline btn-nb-sm">
                                                <i class="bi bi-download" aria-hidden="true"></i> Unduh File
                                            </a>
                                        @endif
                                    </div>
                                </form>
                            @endif
                        </div>

                        {{-- GA / GTM --}}
                        <div class="tab-pane fade {{ $activeMethod->value === 'ga_gtm' ? 'show active' : '' }}" id="pane-ga_gtm" role="tabpanel">
                            <p class="small text-muted mb-3">
                                Periksa apakah skrip Google Analytics (GA4) atau Google Tag Manager sudah terpasang pada halaman publik website Anda.
                            </p>
                            @if ($canManage)
                                <form method="POST" action="{{ route('websites.verify', $website) }}" data-submit-lock>
                                    @csrf
                                    <input type="hidden" name="method" value="ga_gtm">
                                    <x-nb.button type="submit" variant="outline" size="sm" icon="bi-search" loading-text="Memeriksa...">
                                        Periksa Kode GA / GTM
                                    </x-nb.button>
                                </form>
                            @endif
                        </div>
                    </div>

                @elseif ($activeStep === 'gsc')
                    {{-- STEP 2: SIMPLE ONE-CLICK GOOGLE SEARCH CONSOLE --}}
                    @php
                        $gscStatus = $website->gscStatusEnum();
                        $connectedAccount = $website->gscConnection?->displayAccount();
                    @endphp
                    <div class="saas-wizard-step-intro">
                        <h3 class="h5 fw-bold mb-1">Google Search Console</h3>
                        <p class="small text-muted mb-0">
                            Hubungkan Google Search Console untuk melihat performa pencarian website (Clicks, Impressions, CTR, Average Position, dan Queries).
                        </p>
                    </div>

                    @if (! $website->isGscConnected())
                        {{-- Clean Not-Connected Card --}}
                        <div class="p-4 border rounded bg-light d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                            <div class="d-flex align-items-start gap-3 min-w-0">
                                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-white border flex-shrink-0" style="width: 44px; height: 44px;">
                                    <i class="bi bi-google fs-5 text-primary" aria-hidden="true"></i>
                                </span>
                                <div class="min-w-0">
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                        <span class="fw-bold">Google Search Console</span>
                                        <x-nb.badge :variant="$gscStatus->badgeVariant()">{{ $gscStatus->label() }}</x-nb.badge>
                                    </div>
                                    <p class="small text-muted mb-0">
                                        @if ($website->gsc_last_error)
                                            {{ $website->gsc_last_error }}
                                        @else
                                            Belum terhubung. Klik Connect Google, pilih akun Google Anda, lalu pilih properti website.
                                        @endif
                                    </p>
                                </div>
                            </div>

                            @if ($canManage)
                                <a href="{{ route('websites.google.wizard', $website) }}" class="btn-nb btn-nb-primary flex-shrink-0">
                                    <i class="bi bi-google" aria-hidden="true"></i>
                                    <span>{{ $gscStatus->needsReconnect() ? 'Hubungkan Ulang Google' : 'Connect Google' }}</span>
                                </a>
                            @endif
                        </div>

                        <p class="small text-muted mb-0">
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                            Website Crawling dan Technical SEO Audit tetap dapat berjalan normal meskipun Google Search Console belum dihubungkan.
                        </p>
                    @else
                        {{-- Clean Connected Card --}}
                        <div class="p-4 border rounded bg-white mb-3">
                            <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
                                <div class="d-flex align-items-start gap-3 min-w-0">
                                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success-subtle text-success flex-shrink-0" style="width: 44px; height: 44px;">
                                        <i class="bi bi-google fs-5" aria-hidden="true"></i>
                                    </span>
                                    <div class="min-w-0">
                                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                            <span class="fw-bold">Google Search Console</span>
                                            <x-nb.badge :variant="$gscStatus->badgeVariant()">{{ $gscStatus->label() }}</x-nb.badge>
                                        </div>
                                        <div class="small text-muted">
                                            @if ($connectedAccount)
                                                <div>Akun: <strong class="text-dark">{{ $connectedAccount }}</strong></div>
                                            @endif
                                            <div>Property: <strong class="text-dark font-monospace">{{ $website->gsc_property_url }}</strong></div>
                                            <div>
                                                Last sync:
                                                <strong class="text-dark">
                                                    {{ $website->gsc_last_synced_at ? $website->gsc_last_synced_at->timezone(config('app.timezone'))->format('d M Y H:i') : ($latestGscSyncRun?->completed_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? 'Menunggu sinkronisasi pertama') }}
                                                </strong>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                                    @if ($canManage)
                                        <button type="button" class="btn-nb btn-nb-outline btn-nb-sm" data-bs-toggle="collapse" data-bs-target="#manageGscConnectionPanel">
                                            <i class="bi bi-sliders" aria-hidden="true"></i>
                                            <span>Manage Connection</span>
                                        </button>
                                    @endif
                                    <form method="POST" action="{{ route('websites.google.sync', $website) }}" data-submit-lock>
                                        @csrf
                                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Menjadwalkan...">
                                            <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                                            <span>Sync Now</span>
                                        </button>
                                    </form>
                                </div>
                            </div>

                            @if ($website->gsc_last_error)
                                <x-nb.alert variant="warning" title="Catatan Sinkronisasi Terakhir" class="mb-3">
                                    {{ $website->gsc_last_error }}
                                </x-nb.alert>
                            @endif

                            @if ($latestGscSyncRun)
                                <div class="small text-muted pt-2 border-top d-flex flex-wrap justify-content-between gap-2">
                                    <span>Status sinkronisasi terakhir: <strong>{{ strtoupper($latestGscSyncRun->status->value) }}</strong></span>
                                    <span>Data Search Console Google biasanya memiliki jeda 1–2 hari.</span>
                                </div>
                            @endif
                        </div>

                        {{-- Progressive Disclosure: Manage Connection Panel --}}
                        @if ($canManage)
                            <div class="collapse mb-3" id="manageGscConnectionPanel">
                                <div class="p-3 border rounded bg-light">
                                    <div class="small fw-bold text-uppercase text-muted mb-2">Pengelolaan Koneksi</div>
                                    <dl class="saas-review-grid mb-3">
                                        <div class="saas-review-item"><dt>Izin Akses</dt><dd>{{ $website->gscPermissionLabel() ?? 'Read-only' }}</dd></div>
                                        <div class="saas-review-item"><dt>Metode</dt><dd>Google OAuth (Read-Only)</dd></div>
                                    </dl>
                                    <div class="d-flex flex-wrap gap-2">
                                        <form method="POST" action="{{ route('websites.google.test', $website) }}" data-submit-lock>
                                            @csrf
                                            <button type="submit" class="btn-nb btn-nb-outline btn-nb-sm" data-loading-text="Menguji...">
                                                <i class="bi bi-plug" aria-hidden="true"></i>
                                                <span>Test Connection</span>
                                            </button>
                                        </form>
                                        <a href="{{ route('websites.google.wizard', ['website' => $website, 'step' => 2]) }}" class="btn-nb btn-nb-outline btn-nb-sm">
                                            Ganti Property
                                        </a>
                                        <a href="{{ route('websites.google.wizard', ['website' => $website, 'step' => 1]) }}" class="btn-nb btn-nb-outline btn-nb-sm">
                                            Ganti Akun Google
                                        </a>
                                        <form
                                            method="POST"
                                            action="{{ route('websites.google.disconnect', $website) }}"
                                            data-confirm="Putuskan koneksi Google Search Console untuk {{ $website->name }}? Sinkronisasi berikutnya akan dihentikan, tetapi data historis GSC tetap disimpan."
                                            data-submit-lock
                                        >
                                            @csrf
                                            <input type="hidden" name="disconnect_account" value="1">
                                            <button type="submit" class="btn-nb btn-nb-danger btn-nb-sm">
                                                <i class="bi bi-x-circle" aria-hidden="true"></i>
                                                <span>Disconnect Google</span>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        @endif
                    @endif

                    {{-- Quiet Optional Fallback: Manual CSV Import (collapsed by default) --}}
                    @if ($canManage)
                        <details class="mt-3 p-3 border rounded" @if (is_array($csvPreview)) open @endif>
                            <summary class="small text-muted fw-semibold" style="cursor: pointer;">
                                Opsi Alternatif: Import CSV Manual dari Google Search Console
                            </summary>
                            <div class="pt-3">
                                <form method="POST" action="{{ route('websites.gsc-csv.preview', $website) }}" enctype="multipart/form-data" class="row g-2 align-items-end mb-3" data-submit-lock>
                                    @csrf
                                    <div class="col-12 col-md-5">
                                        <label for="gsc_csv_file" class="nb-label">File CSV GSC</label>
                                        <input id="gsc_csv_file" type="file" name="csv_file" accept=".csv,.txt,text/csv" class="form-control nb-input" required>
                                    </div>
                                    <div class="col-6 col-md-2">
                                        <label for="csv_start_date" class="nb-label">Mulai</label>
                                        <input id="csv_start_date" type="date" name="start_date" value="{{ old('start_date', now()->subDays(28)->toDateString()) }}" class="form-control nb-input" required>
                                    </div>
                                    <div class="col-6 col-md-2">
                                        <label for="csv_end_date" class="nb-label">Akhir</label>
                                        <input id="csv_end_date" type="date" name="end_date" value="{{ old('end_date', now()->subDays(2)->toDateString()) }}" class="form-control nb-input" required>
                                    </div>
                                    <div class="col-12 col-md-3">
                                        <button type="submit" class="btn-nb btn-nb-outline w-100" data-loading-text="Memeriksa...">Pratinjau CSV</button>
                                    </div>
                                </form>

                                @if (is_array($csvPreview))
                                    <div class="p-3 border rounded bg-light">
                                        <div class="fw-bold small mb-1">Pratinjau: {{ $csvPreview['filename'] }} ({{ number_format((int) $csvPreview['valid_rows']) }} baris valid)</div>
                                        <form method="POST" action="{{ route('websites.gsc-csv.import', $website) }}" data-submit-lock>
                                            @csrf
                                            <input type="hidden" name="preview_token" value="{{ $csvPreview['token'] }}">
                                            <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Mengimpor...">Konfirmasi &amp; Simpan CSV</button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        </details>
                    @endif

                @elseif ($activeStep === 'analyze')
                    {{-- STEP 3: REVIEW & START ANALYSIS --}}
                    <div class="saas-wizard-step-intro">
                        <h3 class="h5 fw-bold mb-1">Ringkasan &amp; Mulai Analisis</h3>
                        <p class="small text-muted mb-0">
                            Jalankan sinkronisasi awal untuk mendeteksi artikel dan menyiapkan audit SEO serta data Search Console.
                        </p>
                    </div>

                    <div class="saas-review-section">
                        <dl class="saas-review-grid mb-0">
                            <div class="saas-review-item"><dt>Domain</dt><dd>{{ $website->domain }}</dd></div>
                            <div class="saas-review-item"><dt>Platform</dt><dd>{{ $website->platform->label() }}</dd></div>
                            <div class="saas-review-item"><dt>Status Verifikasi</dt><dd>{{ $website->verification_status->label() }}</dd></div>
                            <div class="saas-review-item"><dt>Google Search Console</dt><dd>{{ $website->gsc_property_url ?: 'Belum terhubung (opsional)' }}</dd></div>
                            <div class="saas-review-item"><dt>Artikel Terdata</dt><dd>{{ number_format((int) $website->active_articles_count) }} artikel</dd></div>
                            <div class="saas-review-item"><dt>Sinkronisasi Terakhir</dt><dd>{{ $website->last_synced_at ? $website->last_synced_at->timezone(config('app.timezone'))->format('d M Y H:i') : 'Belum pernah' }}</dd></div>
                        </dl>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        @if ($canManage)
                            <form method="POST" action="{{ route('websites.sync', $website) }}" data-submit-lock>
                                @csrf
                                <x-nb.button type="submit" variant="primary" icon="bi-play-circle-fill" loading-text="Memulai sinkronisasi...">
                                    Mulai Analisis &amp; Sinkronkan
                                </x-nb.button>
                            </form>
                        @endif
                        <a href="{{ route('articles.index') }}" class="btn-nb btn-nb-outline">Lihat Artikel</a>
                        <a href="{{ route('keyword-inventory.index', ['website_id' => $website->id]) }}" class="btn-nb btn-nb-outline">Keyword Inventory</a>
                    </div>

                @else
                    {{-- SETTINGS TAB --}}
                    <div class="saas-wizard-step-intro">
                        <h3 class="h5 fw-bold mb-1">Pengaturan Website</h3>
                        <p class="small text-muted mb-0">Perbarui nama, platform, sitemap, atau arsipkan website ini.</p>
                    </div>

                    @if ($canManage)
                        <form method="POST" action="{{ route('websites.update', $website) }}" class="mb-4 pb-4 border-bottom" data-submit-lock>
                            @csrf
                            @method('PUT')
                            <div class="row g-3">
                                <div class="col-12 col-md-6">
                                    <label for="edit_web_name" class="nb-label">Nama Website</label>
                                    <input id="edit_web_name" type="text" name="name" value="{{ old('name', $website->name) }}" class="form-control nb-input" required>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="edit_web_platform" class="nb-label">Platform</label>
                                    <select id="edit_web_platform" name="platform" class="form-select nb-input" required>
                                        @foreach ($platforms as $p)
                                            <option value="{{ $p->value }}" @selected($website->platform->value === $p->value)>{{ $p->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="edit_web_prop" class="nb-label">Jenis Property GSC</label>
                                    <select id="edit_web_prop" name="gsc_property_type" class="form-select nb-input">
                                        <option value="url_prefix" @selected(($website->gsc_property_type ?? 'url_prefix') === 'url_prefix')>URL-Prefix Property</option>
                                        <option value="domain" @selected($website->gsc_property_type === 'domain')>Domain Property (sc-domain:)</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="edit_web_seo" class="nb-label">Plugin SEO</label>
                                    <select id="edit_web_seo" name="seo_plugin" class="form-select nb-input">
                                        <option value="none" @selected(($website->seo_plugin ?? 'none') === 'none')>Tanpa Plugin SEO</option>
                                        <option value="yoast" @selected($website->seo_plugin === 'yoast')>Yoast SEO</option>
                                        <option value="rank_math" @selected($website->seo_plugin === 'rank_math')>Rank Math</option>
                                        <option value="other" @selected($website->seo_plugin === 'other')>Lainnya</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-8">
                                    <label for="edit_web_sitemap" class="nb-label">URL Sitemap (Opsional)</label>
                                    <input id="edit_web_sitemap" type="url" name="sitemap_url" value="{{ old('sitemap_url', $website->sitemap_url) }}" class="form-control nb-input">
                                </div>
                                <div class="col-12 col-md-4">
                                    <label for="edit_web_status" class="nb-label">Status</label>
                                    <select id="edit_web_status" name="status" class="form-select nb-input" required>
                                        <option value="active" @selected($website->status === 'active')>Aktif</option>
                                        <option value="inactive" @selected($website->status === 'inactive')>Nonaktif</option>
                                    </select>
                                </div>
                            </div>
                            <div class="mt-3">
                                <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Menyimpan...">Simpan Perubahan</button>
                            </div>
                        </form>

                        <div>
                            <div class="fw-bold small text-danger mb-1">Arsipkan Website</div>
                            <p class="small text-muted mb-2">Histori artikel dan audit tetap aman (soft delete).</p>
                            <form method="POST" action="{{ route('websites.destroy', $website) }}" data-confirm="Arsipkan website {{ $website->name }}?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-nb btn-nb-danger btn-nb-sm">Arsipkan Website</button>
                            </form>
                        </div>
                    @endif
                @endif
            </div>

            {{-- Step-by-Step Footer Navigation --}}
            @if ($activeStep !== 'settings')
                <div class="saas-wizard-footer">
                    <div class="saas-wizard-footer-left">
                        @if ($activeStep === 'verify')
                            <a href="{{ route('websites.index') }}" class="btn-nb btn-nb-ghost">Selesai Nanti</a>
                        @elseif ($activeStep === 'gsc')
                            <a href="{{ route('websites.show', ['website' => $website, 'step' => 'verify']) }}" class="btn-nb btn-nb-outline">
                                <i class="bi bi-arrow-left" aria-hidden="true"></i>
                                <span>Back</span>
                            </a>
                        @else
                            <a href="{{ route('websites.show', ['website' => $website, 'step' => 'gsc']) }}" class="btn-nb btn-nb-outline">
                                <i class="bi bi-arrow-left" aria-hidden="true"></i>
                                <span>Back</span>
                            </a>
                        @endif
                    </div>

                    <div class="saas-wizard-footer-right">
                        @if ($activeStep === 'verify')
                            <a href="{{ route('websites.show', ['website' => $website, 'step' => 'gsc']) }}" class="btn-nb btn-nb-primary">
                                <span>Continue</span>
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            </a>
                        @elseif ($activeStep === 'gsc')
                            <a href="{{ route('websites.show', ['website' => $website, 'step' => 'analyze']) }}" class="btn-nb btn-nb-primary">
                                <span>Continue</span>
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            </a>
                        @else
                            <a href="{{ route('dashboard') }}" class="btn-nb btn-nb-primary">
                                <span>Buka Dashboard</span>
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            </a>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
