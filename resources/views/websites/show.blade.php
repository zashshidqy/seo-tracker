@extends('layouts.app')

@php
    $isWizardStep = in_array($activeStep, ['1', '2', '3', '4'], true);
    $stepNum = $isWizardStep ? (int) $activeStep : 4;
    $stepTitles = [
        1 => 'Informasi Website',
        2 => 'Verifikasi Website',
        3 => 'Google Search Console',
        4 => 'Crawling & Review',
    ];
    $progressPct = (int) round(($stepNum / 4) * 100);

    $stepVerifyDone = in_array($website->verification_status->value, ['tag_detected', 'verified'], true);
    $stepGscDone = (bool) ($gscStatus['connected'] ?? false);
    $crawlSettings = is_array($website->crawl_settings) ? $website->crawl_settings : [];
    $step4Done = ! empty($crawlSettings['setup_completed_at']);

    $dnsTxtValue = filled($website->google_verification_token)
        ? 'google-site-verification='.$website->google_verification_token
        : 'google-site-verification=TOKEN_DARI_GOOGLE';
    $metaTagSnippet = $website->googleMetaTagSnippet();
    $selectedPropertyDefault = old('property_url', $matchedProperties['recommended_url'] ?? $website->gsc_property_url);
@endphp

@section('title', $website->name.' — Website Setup')
@section('breadcrumb', 'SEO TRACKER / Websites / '.$website->name)
@section('page_title', $website->name)

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <a href="{{ route('websites.index') }}" class="small text-muted text-decoration-none d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Kembali ke Daftar Website</span>
        </a>
        <div class="d-flex flex-wrap gap-2">
            @if ($activeStep !== 'overview')
                <a href="{{ route('websites.show', ['website' => $website, 'view' => 'overview']) }}" class="btn-nb btn-nb-ghost btn-nb-sm">
                    Website Overview
                </a>
            @else
                <a href="{{ route('websites.show', ['website' => $website, 'step' => $stepVerifyDone ? ($stepGscDone ? 4 : 3) : 2]) }}" class="btn-nb btn-nb-outline btn-nb-sm">
                    <i class="bi bi-sliders" aria-hidden="true"></i>
                    <span>Buka Setup Wizard</span>
                </a>
            @endif
        </div>
    </div>

    @if ($activeStep === 'overview')
        {{-- CLEAN WEBSITE OVERVIEW (Single Source of Truth Statuses) --}}
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
            <div class="min-w-0">
                <h2 class="h4 fw-bold mb-1">{{ $website->name }}</h2>
                <div class="small text-muted">
                    {{ $website->domain }} · {{ $website->platform->label() }}
                </div>
                <div class="small text-muted mt-1">
                    <span class="fw-semibold text-dark">Bagian A — Website Connection</span> ({{ $website->verification_status->label() }}) ·
                    <span class="fw-semibold text-dark">Bagian B — Google Search Console</span> ({{ $gscStatus['label'] }})
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if ($canManage)
                    <a href="{{ route('websites.show', ['website' => $website, 'step' => 'settings']) }}" class="btn-nb btn-nb-outline btn-nb-sm">Pengaturan</a>
                    <form method="POST" action="{{ route('websites.sync', $website) }}" data-submit-lock>
                        @csrf
                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Menjalankan...">
                            <i class="bi bi-play-fill" aria-hidden="true"></i>
                            <span>Mulai Analisis</span>
                        </button>
                    </form>
                @endif
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <x-nb.metric-card label="Verifikasi" :value="$website->verification_status->label()" icon="bi-patch-check" :source="$website->domain" />
            </div>
            <div class="col-6 col-lg-3">
                <x-nb.metric-card label="Google Search Console" :value="$gscStatus['label']" icon="bi-google" :source="$gscStatus['property_url'] ?: 'Belum dihubungkan'" />
            </div>
            <div class="col-6 col-lg-3">
                <x-nb.metric-card label="Artikel Aktif" :value="number_format((int) $website->active_articles_count)" icon="bi-file-earmark-text" source="Terdata di SEO Tracker" />
            </div>
            <div class="col-6 col-lg-3">
                <x-nb.metric-card label="Crawl Scope" :value="ucfirst(str_replace('_', ' ', (string) ($crawlSettings['scope'] ?? 'all_pages')))" icon="bi-diagram-3" :source="'Maks '.($crawlSettings['max_urls'] ?? $planMaxUrls).' URL'" />
            </div>
        </div>

        {{-- Google Search Console Card on Overview --}}
        <x-nb.card title="Google Search Console" subtitle="Hubungkan Google Search Console untuk melihat performa pencarian website." class="mb-4">
            @if (! $gscStatus['connected'])
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div class="min-w-0">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <i class="bi bi-google text-primary" aria-hidden="true"></i>
                            <span class="fw-bold small">{{ $gscStatus['label'] }}</span>
                            <x-nb.badge :variant="$gscStatus['badge_variant']">{{ $gscStatus['label'] }}</x-nb.badge>
                        </div>
                        <p class="small text-muted mb-0">
                            {{ $gscStatus['last_error'] ?: 'Hubungkan akun Google untuk mengambil data Clicks, Impressions, CTR, Average Position, dan Queries.' }}
                        </p>
                    </div>
                    @if ($canManage)
                        <a href="{{ route('websites.show', ['website' => $website, 'step' => 3]) }}" class="btn-nb btn-nb-primary btn-nb-sm">
                            <i class="bi bi-google" aria-hidden="true"></i>
                            <span>{{ $gscStatus['needs_reconnect'] ? 'Reconnect Google' : 'Connect Google' }}</span>
                        </a>
                    @endif
                </div>
            @else
                <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
                    <div class="small">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <i class="bi bi-google text-success" aria-hidden="true"></i>
                            <x-nb.badge variant="pass">Connected</x-nb.badge>
                        </div>
                        @if ($gscStatus['google_email'])
                            <div>Akun Google: <strong>{{ $gscStatus['google_email'] }}</strong></div>
                        @endif
                        <div>Property: <strong class="font-monospace">{{ $gscStatus['property_url'] }}</strong></div>
                        <div>Last sync: <strong>{{ $gscStatus['last_synced_at'] ? $gscStatus['last_synced_at']->timezone(config('app.timezone'))->format('d M Y H:i') : 'Menunggu sinkronisasi pertama' }}</strong></div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        @if ($canManage)
                            <a href="{{ route('websites.show', ['website' => $website, 'step' => 3]) }}" class="btn-nb btn-nb-outline btn-nb-sm">Manage Connection</a>
                        @endif
                        <form method="POST" action="{{ route('websites.google.sync', $website) }}" data-submit-lock>
                            @csrf
                            <input type="hidden" name="return_to" value="overview">
                            <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Menjadwalkan...">Sync Now</button>
                        </form>
                    </div>
                </div>
            @endif
        </x-nb.card>

        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('articles.index') }}" class="btn-nb btn-nb-outline btn-nb-sm">Kelola Artikel</a>
            <a href="{{ route('keyword-inventory.index', ['website_id' => $website->id]) }}" class="btn-nb btn-nb-outline btn-nb-sm">Keyword Inventory</a>
            <a href="{{ route('performance.index') }}" class="btn-nb btn-nb-outline btn-nb-sm">Search Performance</a>
        </div>

    @elseif ($activeStep === 'settings')
        {{-- SETTINGS PANEL --}}
        <div class="saas-wizard-shell">
            <div class="saas-wizard-card">
                <div class="saas-wizard-body">
                    <div class="saas-wizard-step-intro">
                        <h3 class="h5 fw-bold mb-1">Pengaturan Website — {{ $website->name }}</h3>
                        <p class="small text-muted mb-0">Perbarui detail website, sitemap, atau arsipkan website ini.</p>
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
                                    <label for="edit_web_seo" class="nb-label">Plugin SEO (Opsional)</label>
                                    <select id="edit_web_seo" name="seo_plugin" class="form-select nb-input">
                                        <option value="none" @selected(($website->seo_plugin ?? 'none') === 'none')>Tanpa Plugin SEO</option>
                                        <option value="yoast" @selected($website->seo_plugin === 'yoast')>Yoast SEO</option>
                                        <option value="rank_math" @selected($website->seo_plugin === 'rank_math')>Rank Math</option>
                                        <option value="other" @selected($website->seo_plugin === 'other')>Lainnya</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="edit_web_status" class="nb-label">Status</label>
                                    <select id="edit_web_status" name="status" class="form-select nb-input" required>
                                        <option value="active" @selected($website->status === 'active')>Aktif</option>
                                        <option value="inactive" @selected($website->status === 'inactive')>Nonaktif</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label for="edit_web_sitemap" class="nb-label">URL Sitemap (Opsional)</label>
                                    <input id="edit_web_sitemap" type="url" name="sitemap_url" value="{{ old('sitemap_url', $website->sitemap_url) }}" class="form-control nb-input">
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
                </div>
            </div>
        </div>

    @else
        {{-- =====================================================================
             UNIFIED 4-STEP WEBSITE & GOOGLE CONNECTION WIZARD (SINGLE PROGRESS BAR)
             ===================================================================== --}}
        <div class="saas-wizard-shell">
            <div class="saas-wizard-header">
                <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-2">
                    <div class="min-w-0">
                        <h2 class="h4 fw-bold mb-1">Setup Website — {{ $website->name }}</h2>
                        <div class="small text-muted">
                            {{ $website->domain }} · <span class="fw-semibold text-dark">Bagian A — Website Connection</span> &amp; <span class="fw-semibold text-dark">Bagian B — Google Search Console</span>
                        </div>
                    </div>
                    <x-nb.badge :variant="$gscStatus['badge_variant']">{{ $gscStatus['topbar_label'] }}</x-nb.badge>
                </div>

                {{-- Single Clean Progress Indicator (NO truncated 4-card stepper!) --}}
                <div class="saas-wizard-progress-meta mt-2">
                    <span class="saas-wizard-step-counter">
                        Langkah {{ $stepNum }} dari 4 — {{ $stepTitles[$stepNum] }}
                    </span>
                    <span class="small text-muted">{{ $progressPct }}%</span>
                </div>

                <div class="saas-wizard-progress-track">
                    <div class="saas-wizard-progress-fill" style="width: {{ $progressPct }}%;"></div>
                </div>

                {{-- Strictly Non-Clickable Step Indicators (Navigation via Back & Next only) --}}
                <div class="small d-flex flex-wrap gap-3" role="list" aria-label="Tahapan setup website">
                    @foreach ($stepTitles as $num => $label)
                        @php
                            $isCurrent = $num === $stepNum;
                            $isCompleted = match ($num) {
                                1 => true,
                                2 => $stepVerifyDone,
                                3 => $stepGscDone,
                                4 => $step4Done,
                            };
                        @endphp
                        <span
                            role="listitem"
                            @if ($isCurrent) aria-current="step" @endif
                            class="saas-wizard-stepper-static px-2 py-1 {{ $isCurrent ? 'fw-bold text-primary bg-primary-subtle' : ($isCompleted ? 'text-success fw-medium' : 'text-muted') }}"
                        >
                            @if ($isCompleted && ! $isCurrent)
                                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                            @else
                                <span>{{ $num }}.</span>
                            @endif
                            <span>{{ $label }}</span>
                        </span>
                    @endforeach
                </div>
            </div>

            <div class="saas-wizard-card">
                <div class="saas-wizard-body">
                    @if ($activeStep === '1')
                        {{-- STEP 1: WEBSITE INFORMATION --}}
                        <div class="saas-wizard-step-intro">
                            <h3 class="h5 fw-bold mb-1">Website mana yang ingin Anda kelola?</h3>
                            <p class="small text-muted mb-0">
                                Periksa atau perbarui nama dan platform website Anda sebelum melanjutkan.
                            </p>
                        </div>

                        <form method="POST" action="{{ route('websites.update', $website) }}" id="step1UpdateForm" data-submit-lock>
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="status" value="{{ $website->status }}">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label for="step1_name" class="nb-label">Website Name <span class="text-danger">*</span></label>
                                    <input id="step1_name" type="text" name="name" value="{{ old('name', $website->name) }}" class="form-control nb-input" required>
                                </div>
                                <div class="col-12">
                                    <label class="nb-label">Website URL</label>
                                    <input type="text" value="{{ $website->base_url }}" class="form-control nb-input bg-light" readonly>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="step1_platform" class="nb-label">Platform Website</label>
                                    <select id="step1_platform" name="platform" class="form-select nb-input" required>
                                        @foreach ($platforms as $p)
                                            <option value="{{ $p->value }}" @selected($website->platform->value === $p->value)>{{ $p->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="step1_seo" class="nb-label">Plugin SEO (Opsional)</label>
                                    <select id="step1_seo" name="seo_plugin" class="form-select nb-input">
                                        <option value="none" @selected(($website->seo_plugin ?? 'none') === 'none')>Otomatis / Standalone</option>
                                        <option value="yoast" @selected($website->seo_plugin === 'yoast')>Yoast SEO</option>
                                        <option value="rank_math" @selected($website->seo_plugin === 'rank_math')>Rank Math</option>
                                        <option value="other" @selected($website->seo_plugin === 'other')>Lainnya</option>
                                    </select>
                                </div>
                            </div>
                            @if ($canManage)
                                <div class="mt-3">
                                    <button type="submit" class="btn-nb btn-nb-outline btn-nb-sm" data-loading-text="Menyimpan...">Simpan Perubahan Info</button>
                                </div>
                            @endif
                        </form>

                    @elseif ($activeStep === '2')
                        {{-- STEP 2: WEBSITE VERIFICATION --}}
                        <div class="saas-wizard-step-intro">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <div>
                                    <h3 class="h5 fw-bold mb-1">Verifikasi kepemilikan website</h3>
                                    <p class="small text-muted mb-0">
                                        Pastikan Anda mempunyai akses untuk mengelola <strong>{{ $website->domain }}</strong>. Pilih satu metode di bawah ini.
                                    </p>
                                </div>
                                <x-nb.badge :variant="$website->verification_status->badgeVariant()">{{ $website->verification_status->label() }}</x-nb.badge>
                            </div>
                        </div>

                        <ul class="nav nav-pills flex-wrap gap-2 mb-3" role="tablist">
                            @foreach ($wizardMethods as $method)
                                @php $isSelected = $activeMethod === $method; @endphp
                                <li class="nav-item" role="presentation">
                                    <button
                                        class="btn-nb btn-nb-sm {{ $isSelected ? 'btn-nb-primary' : 'btn-nb-outline' }}"
                                        data-bs-toggle="pill"
                                        data-bs-target="#pane-{{ $method->value }}"
                                        type="button"
                                        role="tab"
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
                                <ol class="small ps-3 mb-3 d-flex flex-column gap-1 text-muted">
                                    <li>Salin kode meta verifikasi di bawah ini.</li>
                                    <li>Tempelkan di bagian <code>&lt;head&gt;</code> halaman beranda website Anda.</li>
                                    <li>Kembali ke SEO TRACKER lalu klik <strong>Verify Website</strong>.</li>
                                </ol>
                                <div class="p-3 mb-3 border rounded bg-light">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                        <span class="small fw-bold">Kode Verifikasi HTML Meta Tag</span>
                                        <button type="button" class="btn-nb btn-nb-outline btn-nb-sm" data-copy-text="{{ $metaTagSnippet }}">
                                            <i class="bi bi-clipboard" aria-hidden="true"></i> Copy Verification Code
                                        </button>
                                    </div>
                                    <code class="d-block font-monospace small text-break">{{ $metaTagSnippet }}</code>
                                </div>
                                @if ($canManage)
                                    <form method="POST" action="{{ route('websites.verify', $website) }}" data-submit-lock>
                                        @csrf
                                        <input type="hidden" name="method" value="meta_tag">
                                        <div class="mb-3">
                                            <label for="meta_verification_code" class="nb-label">Tempel Tag Meta / Token Google</label>
                                            <input id="meta_verification_code" type="text" name="verification_code" value="{{ old('verification_code', $website->google_verification_token ? $metaTagSnippet : '') }}" class="form-control nb-input" placeholder='<meta name="google-site-verification" content="TOKEN" />'>
                                        </div>
                                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Memeriksa...">
                                            <i class="bi bi-patch-check" aria-hidden="true"></i> Check Verification
                                        </button>
                                    </form>
                                @endif
                            </div>

                            {{-- DNS TXT --}}
                            <div class="tab-pane fade {{ $activeMethod->value === 'dns_txt' ? 'show active' : '' }}" id="pane-dns_txt" role="tabpanel">
                                <ol class="small ps-3 mb-3 d-flex flex-column gap-1 text-muted">
                                    <li>Tambahkan DNS Record bertipe <code>TXT</code> pada domain <strong>{{ $website->domain }}</strong>.</li>
                                    <li>Isi Host dengan <code>@</code> dan Value dengan kode di bawah.</li>
                                    <li>Setelah DNS aktif, klik <strong>Check Verification</strong>.</li>
                                </ol>
                                <div class="p-3 mb-3 border rounded bg-light d-flex flex-wrap align-items-center justify-content-between gap-2">
                                    <code class="small text-break">{{ $dnsTxtValue }}</code>
                                    <button type="button" class="btn-nb btn-nb-outline btn-nb-sm" data-copy-text="{{ $dnsTxtValue }}">Copy Verification Code</button>
                                </div>
                                @if ($canManage)
                                    <form method="POST" action="{{ route('websites.verify', $website) }}" data-submit-lock>
                                        @csrf
                                        <input type="hidden" name="method" value="dns_txt">
                                        <div class="mb-3">
                                            <label for="dns_verification_code" class="nb-label">Nilai DNS TXT Google</label>
                                            <input id="dns_verification_code" type="text" name="verification_code" value="{{ old('verification_code', $website->google_verification_token ? $dnsTxtValue : '') }}" class="form-control nb-input" placeholder="google-site-verification=TOKEN">
                                        </div>
                                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Memeriksa DNS...">Check Verification</button>
                                    </form>
                                @endif
                            </div>

                            {{-- HTML FILE --}}
                            <div class="tab-pane fade {{ $activeMethod->value === 'html_file' ? 'show active' : '' }}" id="pane-html_file" role="tabpanel">
                                <p class="small text-muted mb-3">
                                    Unggah file HTML resmi Google ke folder root publik website Anda (<code>{{ rtrim($website->base_url, '/') }}/{{ $website->google_verification_filename ?: 'googleXXXXXXXX.html' }}</code>), lalu klik <strong>Check Verification</strong>.
                                </p>
                                @if ($canManage)
                                    <form method="POST" action="{{ route('websites.verify', $website) }}" data-submit-lock>
                                        @csrf
                                        <input type="hidden" name="method" value="html_file">
                                        <div class="mb-3">
                                            <label for="html_verification_filename" class="nb-label">Nama File HTML</label>
                                            <input id="html_verification_filename" type="text" name="verification_filename" value="{{ old('verification_filename', $website->google_verification_filename) }}" class="form-control nb-input" placeholder="google1234567890abcdef.html">
                                        </div>
                                        <div class="d-flex flex-wrap gap-2">
                                            <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Memeriksa...">Check Verification</button>
                                            @if (filled($website->google_verification_filename))
                                                <a href="{{ route('websites.verification-file', $website) }}" class="btn-nb btn-nb-outline btn-nb-sm">Unduh File</a>
                                            @endif
                                        </div>
                                    </form>
                                @endif
                            </div>

                            {{-- GA / GTM --}}
                            <div class="tab-pane fade {{ $activeMethod->value === 'ga_gtm' ? 'show active' : '' }}" id="pane-ga_gtm" role="tabpanel">
                                <p class="small text-muted mb-3">
                                    Periksa keberadaan kode Google Analytics (GA4) atau Google Tag Manager di halaman beranda Anda.
                                </p>
                                @if ($canManage)
                                    <form method="POST" action="{{ route('websites.verify', $website) }}" data-submit-lock>
                                        @csrf
                                        <input type="hidden" name="method" value="ga_gtm">
                                        <button type="submit" class="btn-nb btn-nb-outline btn-nb-sm" data-loading-text="Memeriksa...">Check Verification</button>
                                    </form>
                                @endif
                            </div>
                        </div>

                    @elseif ($activeStep === '3')
                        {{-- STEP 3: INLINE GOOGLE SEARCH CONSOLE (NO SECOND WIZARD!) --}}
                        <div class="saas-wizard-step-intro">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <div>
                                    <h3 class="h5 fw-bold mb-1">Hubungkan Google Search Console</h3>
                                    <p class="small text-muted mb-0">
                                        Hubungkan akun Google agar SEO TRACKER dapat menampilkan performa pencarian website Anda.
                                    </p>
                                </div>
                                <x-nb.badge :variant="$gscStatus['badge_variant']">{{ $gscStatus['label'] }}</x-nb.badge>
                            </div>
                        </div>

                        @if ($gscStatus['connected'] && ! request()->boolean('choose_property') && ! request()->filled('connection_id'))
                            {{-- VERIFIED CONNECTED STATE --}}
                            <div class="p-4 border border-success rounded bg-success-subtle mb-3">
                                <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
                                    <div class="small">
                                        <div class="fw-bold text-success mb-2 d-flex align-items-center gap-2">
                                            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                                            <span>Google Search Console Connected</span>
                                        </div>
                                        @if ($gscStatus['google_email'])
                                            <div>Akun Google: <strong>{{ $gscStatus['google_email'] }}</strong></div>
                                        @endif
                                        <div>Property: <strong class="font-monospace">{{ $gscStatus['property_url'] }}</strong></div>
                                        <div>Status: <strong>Connected</strong> ({{ $gscStatus['permission_label'] ?: 'Read-only' }})</div>
                                        <div>
                                            Last sync:
                                            <strong>{{ $gscStatus['last_synced_at'] ? $gscStatus['last_synced_at']->timezone(config('app.timezone'))->format('d M Y H:i') : 'Dijadwalkan' }}</strong>
                                        </div>
                                    </div>
                                    @if ($canManage)
                                        <div class="d-flex flex-wrap gap-2">
                                            <form method="POST" action="{{ route('websites.google.test', $website) }}" data-submit-lock>
                                                @csrf
                                                <button type="submit" class="btn-nb btn-nb-outline btn-nb-sm" data-loading-text="Menguji...">Test Connection</button>
                                            </form>
                                            <form method="POST" action="{{ route('websites.google.sync', $website) }}" data-submit-lock>
                                                @csrf
                                                <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="...">Sync Now</button>
                                            </form>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            @if ($canManage)
                                <div class="d-flex flex-wrap gap-2">
                                    <a href="{{ route('websites.show', ['website' => $website, 'step' => 3, 'choose_property' => 1]) }}" class="btn-nb btn-nb-outline btn-nb-sm">Ganti Property</a>
                                    <a href="{{ route('google.connect', ['website_id' => $website->id, 'include_identity' => 1, 'reconnect' => 1]) }}" class="btn-nb btn-nb-outline btn-nb-sm">Change Google Account</a>
                                    <form method="POST" action="{{ route('websites.google.disconnect', $website) }}" data-confirm="Putuskan koneksi Google Search Console untuk {{ $website->name }}? Data historis GSC tetap disimpan." data-submit-lock>
                                        @csrf
                                        <input type="hidden" name="disconnect_account" value="1">
                                        <button type="submit" class="btn-nb btn-nb-danger btn-nb-sm">Disconnect Google</button>
                                    </form>
                                </div>
                            @endif

                        @else
                            {{-- NOT CONNECTED OR SELECTING PROPERTY INLINE --}}
                            @if ($gscStatus['last_error'] || (is_array($verifyResult) && ! ($verifyResult['ok'] ?? true)))
                                <x-nb.alert variant="warning" :title="'Status Koneksi: '.$gscStatus['label']" class="mb-3">
                                    {{ $verifyResult['message'] ?? $gscStatus['last_error'] }}
                                </x-nb.alert>
                            @endif

                            @if (! $oauthReady)
                                <x-nb.alert variant="warning" title="Integrasi Google Belum Diaktifkan" class="mb-3">
                                    Koneksi Google Search Console belum siap digunakan saat ini.
                                    @if (auth()->user()?->isMasterAdmin())
                                        Atur OAuth platform di <a href="{{ route('master-admin.google-integration.index') }}" class="fw-semibold text-decoration-underline">Master Admin &rarr; Google Integration</a>.
                                    @else
                                        Hubungi pengelola platform. Anda tetap dapat menekan <strong>Skip for Now</strong> untuk menjalankan Technical SEO Audit.
                                    @endif
                                </x-nb.alert>
                            @else
                                {{-- Account Connected in Workspace -> Inline Property Selector --}}
                                @if ($selectedConnection !== null)
                                    <div class="p-3 border rounded bg-light d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                                        <div class="small min-w-0">
                                            <span class="text-muted">Akun Google:</span>
                                            <strong class="ms-1">{{ $selectedConnection->displayAccount() }}</strong>
                                        </div>
                                        @if ($canManage)
                                            <a href="{{ route('google.connect', ['website_id' => $website->id, 'include_identity' => 1, 'reconnect' => 1]) }}" class="btn-nb btn-nb-outline btn-nb-sm">
                                                Change Google Account
                                            </a>
                                        @endif
                                    </div>

                                    @if ($propertiesError !== null)
                                        <x-nb.alert variant="warning" title="Gagal Mengambil Daftar Properti" class="mb-3">
                                            {{ $propertiesError }}
                                        </x-nb.alert>
                                        <div class="d-flex flex-wrap gap-2 mb-3">
                                            <a href="{{ route('google.connect', ['website_id' => $website->id, 'include_identity' => 1, 'reconnect' => 1]) }}" class="btn-nb btn-nb-primary btn-nb-sm">Reconnect Google</a>
                                            <a href="{{ route('websites.show', ['website' => $website, 'step' => 3, 'connection_id' => $selectedConnection->id]) }}" class="btn-nb btn-nb-outline btn-nb-sm">Try Again</a>
                                        </div>
                                    @elseif ($matchedProperties['matching'] === [] && $matchedProperties['other'] === [])
                                        <div class="p-4 border rounded bg-light text-center mb-3">
                                            <div class="fw-bold mb-1">Website belum ditemukan di akun Google ini.</div>
                                            <p class="small text-muted mb-3">
                                                Pastikan akun Google yang digunakan mempunyai akses ke <strong>{{ $website->domain }}</strong> di Google Search Console.
                                            </p>
                                            <div class="d-flex flex-wrap justify-content-center gap-2">
                                                <a href="{{ route('google.connect', ['website_id' => $website->id, 'include_identity' => 1, 'reconnect' => 1]) }}" class="btn-nb btn-nb-primary btn-nb-sm">Try Another Google Account</a>
                                                <a href="{{ route('websites.show', ['website' => $website, 'step' => 3, 'connection_id' => $selectedConnection->id]) }}" class="btn-nb btn-nb-outline btn-nb-sm">Retry</a>
                                                <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-bs-toggle="collapse" data-bs-target="#inlineGscHelp">View Help</button>
                                            </div>
                                        </div>
                                        <div class="collapse mb-3" id="inlineGscHelp">
                                            <div class="p-3 border rounded bg-white small">
                                                <ol class="mb-0 ps-3 d-flex flex-column gap-1">
                                                    <li>Periksa akun Google yang Anda gunakan.</li>
                                                    <li>Pastikan <strong>{{ $website->domain }}</strong> sudah terdaftar di Google Search Console.</li>
                                                    <li>Pastikan akun memiliki izin akses pada properti tersebut, lalu klik <strong>Retry</strong>.</li>
                                                </ol>
                                            </div>
                                        </div>
                                    @else
                                        @if ($matchedProperties['matching'] === [])
                                            <x-nb.alert variant="warning" title="Website belum ditemukan di akun Google ini" class="mb-3">
                                                Tidak ada properti yang cocok persis dengan <strong>{{ $website->domain }}</strong>. Anda dapat mencoba akun Google lain atau memilih dari daftar properti lain di bawah.
                                            </x-nb.alert>
                                        @endif

                                        <form method="POST" action="{{ route('websites.google.connect-property', $website) }}" id="step3PropertyForm" data-submit-lock>
                                            @csrf
                                            <input type="hidden" name="connection_id" value="{{ $selectedConnection->id }}">

                                            @if ($matchedProperties['matching'] !== [])
                                                <div class="small fw-bold text-uppercase text-muted mb-2">Pilih properti website Anda</div>
                                                <div class="d-flex flex-column gap-2 mb-3">
                                                    @foreach ($matchedProperties['matching'] as $prop)
                                                        <label class="p-3 border rounded bg-white d-flex align-items-start gap-3" style="cursor: pointer;">
                                                            <input type="radio" name="property_url" value="{{ $prop['siteUrl'] }}" class="form-check-input mt-1" required @checked($selectedPropertyDefault === $prop['siteUrl'])>
                                                            <div class="min-w-0 flex-grow-1">
                                                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                                                    <span class="fw-bold small font-monospace text-break">{{ $prop['siteUrl'] }}</span>
                                                                    @if ($prop['recommended'])
                                                                        <x-nb.badge variant="pass">Direkomendasikan</x-nb.badge>
                                                                    @endif
                                                                </div>
                                                                <div class="small text-muted">{{ $prop['type_label'] }} · Izin: {{ $prop['permission_label'] }} · {{ $prop['match_reason'] }}</div>
                                                            </div>
                                                        </label>
                                                    @endforeach
                                                </div>
                                            @endif

                                            @if ($matchedProperties['other'] !== [])
                                                <details class="border rounded p-3 bg-light mb-3" @if ($matchedProperties['matching'] === []) open @endif>
                                                    <summary class="small fw-semibold" style="cursor: pointer;">Properti lain di akun Google ini ({{ count($matchedProperties['other']) }})</summary>
                                                    <div class="d-flex flex-column gap-2 mt-2">
                                                        @foreach ($matchedProperties['other'] as $prop)
                                                            <label class="p-2 px-3 border rounded bg-white d-flex align-items-start gap-3" style="cursor: pointer;">
                                                                <input type="radio" name="property_url" value="{{ $prop['siteUrl'] }}" class="form-check-input mt-1" @checked($selectedPropertyDefault === $prop['siteUrl'])>
                                                                <div class="min-w-0 flex-grow-1">
                                                                    <div class="fw-semibold small font-monospace text-break">{{ $prop['siteUrl'] }}</div>
                                                                    <div class="small text-muted">{{ $prop['type_label'] }} · Izin: {{ $prop['permission_label'] }}</div>
                                                                </div>
                                                            </label>
                                                        @endforeach
                                                    </div>
                                                </details>
                                            @endif

                                            <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Menguji & Menghubungkan...">
                                                <i class="bi bi-check2-circle" aria-hidden="true"></i>
                                                <span>Verifikasi &amp; Hubungkan Property</span>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    {{-- Primary One-Click Connect Google Card --}}
                                    <div class="p-4 border rounded bg-light d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                                        <div class="d-flex align-items-center gap-3 min-w-0">
                                            <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-white border flex-shrink-0" style="width: 44px; height: 44px;">
                                                <i class="bi bi-google fs-5 text-primary" aria-hidden="true"></i>
                                            </span>
                                            <div class="min-w-0">
                                                <div class="fw-bold">Google Search Console</div>
                                                <div class="small text-muted">Status: {{ $gscStatus['label'] }} · Hanya izin baca (read-only).</div>
                                            </div>
                                        </div>
                                        @if ($canManage)
                                            <a href="{{ route('google.connect', ['website_id' => $website->id, 'include_identity' => 1]) }}" class="btn-nb btn-nb-primary flex-shrink-0">
                                                <i class="bi bi-google" aria-hidden="true"></i>
                                                <span>Connect Google</span>
                                            </a>
                                        @endif
                                    </div>
                                @endif
                            @endif

                            <p class="small text-muted mb-0">
                                Anda tetap dapat melanjutkan tanpa Google Search Console (klik <strong>Skip for Now</strong>). Search Performance &amp; metrik GSC baru tersedia setelah Google dihubungkan.
                            </p>
                        @endif

                    @else
                        {{-- STEP 4: CRAWL CONFIGURATION & REVIEW --}}
                        <div class="saas-wizard-step-intro">
                            <h3 class="h5 fw-bold mb-1">Siapkan analisis website</h3>
                            <p class="small text-muted mb-0">
                                SEO TRACKER akan menggunakan pengaturan ini untuk memeriksa website Anda.
                            </p>
                        </div>

                        {{-- Clean Summary Before Finishing --}}
                        <div class="saas-review-section mb-4">
                            <div class="saas-review-section-header">
                                <span class="small fw-bold text-uppercase text-muted">Ringkasan Setup Website</span>
                            </div>
                            <dl class="saas-review-grid mb-0">
                                <div class="saas-review-item"><dt>Website</dt><dd>{{ $website->name }} ({{ $website->domain }})</dd></div>
                                <div class="saas-review-item"><dt>Platform</dt><dd>{{ $website->platform->label() }}</dd></div>
                                <div class="saas-review-item"><dt>Status Verifikasi</dt><dd><x-nb.badge :variant="$website->verification_status->badgeVariant()">{{ $website->verification_status->label() }}</x-nb.badge></dd></div>
                                <div class="saas-review-item">
                                    <dt>Google Search Console</dt>
                                    <dd>
                                        <x-nb.badge :variant="$gscStatus['badge_variant']">
                                            {{ $gscStatus['connected'] ? 'Connected' : 'Pending (Belum Terhubung)' }}
                                        </x-nb.badge>
                                    </dd>
                                </div>
                                <div class="saas-review-item"><dt>Selected Property</dt><dd class="font-monospace">{{ $gscStatus['property_url'] ?: 'Belum dipilih' }}</dd></div>
                                <div class="saas-review-item"><dt>Sitemap URL</dt><dd>{{ $website->sitemap_url ?: rtrim($website->base_url, '/').'/sitemap.xml (otomatis)' }}</dd></div>
                            </dl>
                        </div>

                        @if (! $gscStatus['connected'])
                            <x-nb.alert variant="info" title="Google Search Console: Pending" class="mb-3">
                                Website SEO Audit &amp; Crawling tetap berjalan normal. Data Search Performance dan metrik GSC pada Keyword Inventory akan aktif setelah Anda menghubungkan Google Search Console.
                            </x-nb.alert>
                        @endif

                        <form method="POST" action="{{ route('websites.finish-setup', $website) }}" id="step4FinishForm" data-submit-lock>
                            @csrf
                            <div class="row g-3 mb-3">
                                <div class="col-12 col-md-6">
                                    <label for="crawl_scope" class="nb-label">Crawl Scope <span class="text-danger">*</span></label>
                                    @php $scopeVal = (string) old('crawl_scope', $crawlSettings['scope'] ?? 'all_pages'); @endphp
                                    <select id="crawl_scope" name="crawl_scope" class="form-select nb-input" required>
                                        <option value="all_pages" @selected($scopeVal === 'all_pages')>Semua Halaman Publik (Direkomendasikan)</option>
                                        <option value="articles_only" @selected($scopeVal === 'articles_only')>Khusus Artikel / Blog</option>
                                        <option value="sitemap_only" @selected($scopeVal === 'sitemap_only')>Hanya URL dari Sitemap</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="max_urls" class="nb-label">Maximum URLs (Batas Paket: {{ number_format($planMaxUrls) }})</label>
                                    <input id="max_urls" type="number" name="max_urls" min="10" max="{{ $planMaxUrls }}" value="{{ old('max_urls', min($planMaxUrls, (int) ($crawlSettings['max_urls'] ?? 200))) }}" class="form-control nb-input" required>
                                </div>
                            </div>

                            <details class="border rounded p-3 bg-light">
                                <summary class="small fw-semibold" style="cursor: pointer;">Advanced Settings (Opsional)</summary>
                                <div class="row g-3 mt-1">
                                    <div class="col-12">
                                        <label for="step4_sitemap" class="nb-label">Custom Sitemap URL</label>
                                        <input id="step4_sitemap" type="url" name="sitemap_url" value="{{ old('sitemap_url', $website->sitemap_url) }}" class="form-control nb-input" placeholder="{{ rtrim($website->base_url, '/') }}/sitemap_index.xml">
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label for="include_paths" class="nb-label">Include Paths (pisahkan koma)</label>
                                        <input id="include_paths" type="text" name="include_paths" value="{{ old('include_paths', $crawlSettings['include_paths'] ?? '') }}" class="form-control nb-input" placeholder="/artikel/, /layanan/">
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label for="exclude_paths" class="nb-label">Exclude Paths (pisahkan koma)</label>
                                        <input id="exclude_paths" type="text" name="exclude_paths" value="{{ old('exclude_paths', $crawlSettings['exclude_paths'] ?? '') }}" class="form-control nb-input" placeholder="/wp-admin/, /cart/">
                                    </div>
                                </div>
                            </details>
                        </form>
                    @endif
                </div>

                {{-- Unified Wizard Footer (Consistent Back / Continue / Finish) --}}
                <div class="saas-wizard-footer">
                    <div class="saas-wizard-footer-left">
                        @if ($stepNum === 1)
                            <a href="{{ route('websites.index') }}" class="btn-nb btn-nb-ghost">Cancel</a>
                        @else
                            <a href="{{ route('websites.show', ['website' => $website, 'step' => $stepNum - 1]) }}" class="btn-nb btn-nb-outline">
                                <i class="bi bi-arrow-left" aria-hidden="true"></i>
                                <span>Back</span>
                            </a>
                        @endif
                    </div>

                    <div class="saas-wizard-footer-right">
                        @if ($stepNum === 1)
                            <a href="{{ route('websites.show', ['website' => $website, 'step' => 2]) }}" class="btn-nb btn-nb-primary">
                                <span>Next</span>
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            </a>
                        @elseif ($stepNum === 2)
                            <a href="{{ route('websites.show', ['website' => $website, 'step' => 3]) }}" class="btn-nb {{ $stepVerifyDone ? 'btn-nb-primary' : 'btn-nb-outline' }}">
                                <span>Next</span>
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            </a>
                        @elseif ($stepNum === 3)
                            @if ($gscStatus['connected'])
                                <a href="{{ route('websites.show', ['website' => $website, 'step' => 4]) }}" class="btn-nb btn-nb-primary">
                                    <span>Next</span>
                                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                </a>
                            @else
                                <a href="{{ route('websites.show', ['website' => $website, 'step' => 4]) }}" class="btn-nb btn-nb-outline">
                                    <span>Next (Lewati GSC Sementara)</span>
                                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                </a>
                            @endif
                        @else
                            <button type="submit" form="step4FinishForm" class="btn-nb btn-nb-primary" data-loading-text="Menyimpan & Memulai...">
                                <i class="bi bi-check2-circle" aria-hidden="true"></i>
                                <span>Finish Setup &amp; Start Analysis</span>
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection
