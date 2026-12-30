@extends('layouts.app')

@php
    $steps = [
        1 => ['title' => 'Connect Google Account'],
        2 => ['title' => 'Choose Website Property'],
        3 => ['title' => 'Verify Connection'],
        4 => ['title' => 'Complete'],
    ];
    $progressPct = (int) round(($step / 4) * 100);
    $statusEnum = $website->gscStatusEnum();
    $selectedPropertyDefault = old('property_url', $matchedProperties['recommended_url'] ?? $website->gsc_property_url);
@endphp

@section('title', 'Connect Google — '.$website->name)
@section('breadcrumb', 'SEO TRACKER / Websites / '.$website->name.' / Connect Google')
@section('page_title', 'Connect Google Search Console')

@section('content')
    <div class="mb-3">
        <a href="{{ route('websites.show', ['website' => $website, 'step' => 'gsc']) }}" class="small text-muted text-decoration-none d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Kembali ke {{ $website->name }}</span>
        </a>
    </div>

    <div class="saas-wizard-shell">
        {{-- Wizard Header & Progress Indicator --}}
        <div class="saas-wizard-header">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                <div class="min-w-0">
                    <h2 class="h4 fw-bold mb-1">Connect Google Search Console</h2>
                    <p class="small text-muted mb-0">
                        Hubungkan <strong>{{ $website->name }}</strong> ({{ $website->domain }}) untuk mengambil data performa pencarian Google secara otomatis.
                    </p>
                </div>
                <x-nb.badge :variant="$statusEnum->badgeVariant()">{{ $statusEnum->label() }}</x-nb.badge>
            </div>

            <div class="saas-wizard-progress-meta">
                <span class="saas-wizard-step-counter">
                    Step {{ $step }} of 4 — {{ $steps[$step]['title'] }}
                </span>
                <span class="small text-muted">{{ $progressPct }}%</span>
            </div>

            <div class="saas-wizard-progress-track">
                <div class="saas-wizard-progress-fill" style="width: {{ $progressPct }}%;"></div>
            </div>

            <ol class="saas-wizard-stepper" aria-label="Tahapan koneksi Google">
                @foreach ($steps as $num => $meta)
                    @php
                        $isActive = $num === $step;
                        $isDone = $num < $step || ($num === 4 && $website->isGscConnected());
                    @endphp
                    <li class="saas-wizard-stepper-item {{ $isActive ? 'is-active' : ($isDone ? 'is-done' : '') }}">
                        @if ($isDone && $num <= 2)
                            <a href="{{ route('websites.google.wizard', ['website' => $website, 'step' => $num, 'connection_id' => $selectedConnection?->id]) }}" class="saas-wizard-stepper-btn text-decoration-none">
                                <span class="saas-wizard-stepper-num">
                                    <span class="step-index">{{ $num }}</span>
                                    <i class="bi bi-check-lg step-check" aria-hidden="true"></i>
                                </span>
                                <span class="saas-wizard-stepper-label">{{ $meta['title'] }}</span>
                            </a>
                        @else
                            <span class="saas-wizard-stepper-btn">
                                <span class="saas-wizard-stepper-num">
                                    <span class="step-index">{{ $num }}</span>
                                    <i class="bi bi-check-lg step-check" aria-hidden="true"></i>
                                </span>
                                <span class="saas-wizard-stepper-label">{{ $meta['title'] }}</span>
                            </span>
                        @endif
                    </li>
                @endforeach
            </ol>
        </div>

        {{-- Focused Single-Step Card --}}
        <div class="saas-wizard-card">
            <div class="saas-wizard-body">
                @if ($step === 1)
                    {{-- STEP 1: CONNECT GOOGLE ACCOUNT --}}
                    <div class="saas-wizard-step-intro">
                        <h3 class="h5 fw-bold mb-1">Connect Google Account</h3>
                        <p class="small text-muted mb-0">
                            Pilih akun Google yang memiliki akses ke <strong>{{ $website->domain }}</strong> di Google Search Console. SEO TRACKER hanya meminta izin baca (read-only).
                        </p>
                    </div>

                    @if (! $oauthReady)
                        <x-nb.alert variant="warning" title="Integrasi Google Belum Diaktifkan" class="mb-3">
                            Koneksi Google Search Console belum siap digunakan saat ini.
                            @if (auth()->user()?->isMasterAdmin())
                                Silakan lengkapi konfigurasi platform di <a href="{{ route('master-admin.google-integration.index') }}" class="fw-semibold text-decoration-underline">Master Admin &rarr; Google Integration</a>.
                            @else
                                Silakan hubungi administrator platform. Fitur Audit SEO &amp; Crawling website Anda tetap dapat digunakan seperti biasa.
                            @endif
                        </x-nb.alert>
                    @else
                        @if ($workspaceAccounts->isNotEmpty())
                            <div class="mb-4">
                                <div class="small fw-bold text-uppercase text-muted mb-2">Akun Google Terhubung di Workspace Ini</div>
                                <p class="small text-muted mb-2">
                                    Anda dapat langsung menggunakan akun Google yang sudah terhubung tanpa perlu login ulang.
                                </p>
                                <div class="d-flex flex-column gap-2">
                                    @foreach ($workspaceAccounts as $acc)
                                        @php $accStatus = $acc->statusEnum(); @endphp
                                        <div class="p-3 border rounded bg-light d-flex flex-wrap align-items-center justify-content-between gap-2">
                                            <div class="min-w-0">
                                                <div class="fw-bold small d-flex align-items-center gap-2">
                                                    <i class="bi bi-google text-primary" aria-hidden="true"></i>
                                                    <span class="text-truncate">{{ $acc->displayAccount() }}</span>
                                                </div>
                                                <div class="small text-muted">
                                                    Terhubung {{ $acc->connected_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}
                                                </div>
                                            </div>
                                            <div class="d-flex align-items-center gap-2">
                                                <x-nb.badge :variant="$accStatus->badgeVariant()">{{ $accStatus->label() }}</x-nb.badge>
                                                <a
                                                    href="{{ route('websites.google.wizard', ['website' => $website, 'step' => 2, 'connection_id' => $acc->id]) }}"
                                                    class="btn-nb btn-nb-primary btn-nb-sm"
                                                >
                                                    <span>Gunakan Akun Ini</span>
                                                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                                </a>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <div class="p-4 border rounded text-center bg-white">
                            <div class="mb-2">
                                <i class="bi bi-google fs-2 text-primary" aria-hidden="true"></i>
                            </div>
                            <h4 class="h6 fw-bold mb-1">
                                {{ $workspaceAccounts->isNotEmpty() ? 'Hubungkan Akun Google Lain' : 'Hubungkan Akun Google Anda' }}
                            </h4>
                            <p class="small text-muted mb-3">
                                Anda akan diarahkan ke halaman persetujuan resmi Google, lalu otomatis kembali ke sini untuk memilih properti website.
                            </p>
                            <a
                                href="{{ route('google.connect', ['website_id' => $website->id, 'include_identity' => 1]) }}"
                                class="btn-nb btn-nb-primary"
                            >
                                <i class="bi bi-google" aria-hidden="true"></i>
                                <span>{{ $workspaceAccounts->isNotEmpty() ? 'Connect Another Google Account' : 'Connect Google' }}</span>
                            </a>
                        </div>
                    @endif

                @elseif ($step === 2)
                    {{-- STEP 2: CHOOSE WEBSITE PROPERTY --}}
                    <div class="saas-wizard-step-intro">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <div>
                                <h3 class="h5 fw-bold mb-1">Pilih Website Property</h3>
                                <p class="small text-muted mb-0">
                                    Akun terhubung: <strong>{{ $selectedConnection?->displayAccount() }}</strong>
                                </p>
                            </div>
                            <a href="{{ route('google.connect', ['website_id' => $website->id, 'include_identity' => 1, 'reconnect' => 1]) }}" class="btn-nb btn-nb-ghost btn-nb-sm">
                                Ganti Akun Google
                            </a>
                        </div>
                    </div>

                    @if ($propertiesError !== null)
                        <x-nb.alert variant="warning" title="Tidak Dapat Membaca Daftar Properti" class="mb-3">
                            {{ $propertiesError }}
                        </x-nb.alert>
                        <div class="d-flex flex-wrap gap-2">
                            <a href="{{ route('google.connect', ['website_id' => $website->id, 'include_identity' => 1, 'reconnect' => 1]) }}" class="btn-nb btn-nb-primary btn-nb-sm">
                                <i class="bi bi-google" aria-hidden="true"></i>
                                <span>Hubungkan Ulang Google</span>
                            </a>
                            <a href="{{ route('websites.google.wizard', ['website' => $website, 'step' => 2, 'connection_id' => $selectedConnection?->id]) }}" class="btn-nb btn-nb-outline btn-nb-sm">
                                Coba Lagi
                            </a>
                        </div>

                    @elseif ($matchedProperties['matching'] === [] && $matchedProperties['other'] === [])
                        {{-- NO PROPERTIES AT ALL IN GOOGLE ACCOUNT --}}
                        <div class="p-4 border rounded bg-light text-center mb-3">
                            <i class="bi bi-search fs-2 text-muted d-block mb-2" aria-hidden="true"></i>
                            <h4 class="h6 fw-bold mb-1">Website belum ditemukan di akun Google ini.</h4>
                            <p class="small text-muted mb-3">
                                Pastikan akun Google yang digunakan mempunyai akses ke website <strong>{{ $website->domain }}</strong> di Google Search Console.
                            </p>
                            <div class="d-flex flex-wrap justify-content-center gap-2">
                                <a href="{{ route('google.connect', ['website_id' => $website->id, 'include_identity' => 1, 'reconnect' => 1]) }}" class="btn-nb btn-nb-primary btn-nb-sm">
                                    Try Another Google Account
                                </a>
                                <a href="{{ route('websites.google.wizard', ['website' => $website, 'step' => 2, 'connection_id' => $selectedConnection?->id]) }}" class="btn-nb btn-nb-outline btn-nb-sm">
                                    Retry
                                </a>
                                <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-bs-toggle="collapse" data-bs-target="#gscPropertyNotFoundHelp">
                                    View Help
                                </button>
                                <a href="{{ route('websites.show', ['website' => $website, 'step' => 'gsc']) }}" class="btn-nb btn-nb-ghost btn-nb-sm">
                                    Back to Website
                                </a>
                            </div>
                        </div>

                        <div class="collapse" id="gscPropertyNotFoundHelp">
                            <div class="p-3 border rounded bg-white small">
                                <div class="fw-bold mb-2">Panduan Singkat:</div>
                                <ol class="mb-0 ps-3 d-flex flex-column gap-1">
                                    <li>Periksa kembali akun Google yang Anda pilih saat login.</li>
                                    <li>Pastikan website <strong>{{ $website->domain }}</strong> sudah ditambahkan di Google Search Console.</li>
                                    <li>Pastikan akun Google tersebut memiliki izin (minimal Restricted/Full/Owner) pada properti website.</li>
                                    <li>Kembali ke halaman ini lalu klik <strong>Retry</strong> atau <strong>Try Another Google Account</strong>.</li>
                                </ol>
                            </div>
                        </div>

                    @else
                        @if ($matchedProperties['matching'] === [])
                            {{-- Account has properties, but NONE match this website's domain --}}
                            <div class="p-3 border rounded bg-warning-subtle mb-3">
                                <div class="fw-bold small mb-1">Website belum ditemukan di akun Google ini.</div>
                                <p class="small text-muted mb-2">
                                    Akun <strong>{{ $selectedConnection?->displayAccount() }}</strong> memiliki properti lain, tetapi tidak ada yang cocok dengan <strong>{{ $website->domain }}</strong>. Pastikan akun Google yang digunakan mempunyai akses ke website ini di Google Search Console.
                                </p>
                                <div class="d-flex flex-wrap gap-2">
                                    <a href="{{ route('google.connect', ['website_id' => $website->id, 'include_identity' => 1, 'reconnect' => 1]) }}" class="btn-nb btn-nb-primary btn-nb-sm">
                                        Try Another Google Account
                                    </a>
                                    <a href="{{ route('websites.google.wizard', ['website' => $website, 'step' => 2, 'connection_id' => $selectedConnection?->id]) }}" class="btn-nb btn-nb-outline btn-nb-sm">
                                        Retry
                                    </a>
                                    <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-bs-toggle="collapse" data-bs-target="#gscMismatchHelp">
                                        View Help
                                    </button>
                                    <a href="{{ route('websites.show', ['website' => $website, 'step' => 'gsc']) }}" class="btn-nb btn-nb-ghost btn-nb-sm">
                                        Back to Website
                                    </a>
                                </div>
                            </div>

                            <div class="collapse mb-3" id="gscMismatchHelp">
                                <div class="p-3 border rounded bg-white small">
                                    <ol class="mb-0 ps-3 d-flex flex-column gap-1">
                                        <li>Periksa akun Google yang digunakan.</li>
                                        <li>Pastikan <strong>{{ $website->domain }}</strong> sudah ditambahkan ke Google Search Console.</li>
                                        <li>Pastikan akun memiliki permission terhadap properti tersebut.</li>
                                        <li>Hubungkan kembali melalui tombol <strong>Try Another Google Account</strong>.</li>
                                    </ol>
                                </div>
                            </div>
                        @endif

                        <form method="POST" action="{{ route('websites.google.connect-property', $website) }}" id="gscPropertySelectForm" data-submit-lock>
                            @csrf
                            <input type="hidden" name="connection_id" value="{{ $selectedConnection?->id }}">

                            @if ($matchedProperties['matching'] !== [])
                                <div class="small fw-bold text-uppercase text-muted mb-2">
                                    Properti yang Cocok dengan {{ $website->domain }}
                                </div>
                                <div class="d-flex flex-column gap-2 mb-3">
                                    @foreach ($matchedProperties['matching'] as $idx => $prop)
                                        @php $checked = $selectedPropertyDefault === $prop['siteUrl']; @endphp
                                        <label class="p-3 border rounded bg-white d-flex align-items-start gap-3" style="cursor: pointer;">
                                            <input
                                                type="radio"
                                                name="property_url"
                                                value="{{ $prop['siteUrl'] }}"
                                                class="form-check-input mt-1"
                                                required
                                                @checked($checked)
                                            >
                                            <div class="min-w-0 flex-grow-1">
                                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                                    <span class="fw-bold small text-break font-monospace">{{ $prop['siteUrl'] }}</span>
                                                    @if ($prop['recommended'])
                                                        <x-nb.badge variant="pass">Direkomendasikan</x-nb.badge>
                                                    @endif
                                                </div>
                                                <div class="small text-muted">
                                                    {{ $prop['type_label'] }} · Izin: <strong>{{ $prop['permission_label'] }}</strong> · {{ $prop['match_reason'] }}
                                                </div>
                                            </div>
                                        </label>
                                    @endforeach
                                </div>
                            @endif

                            @if ($matchedProperties['other'] !== [])
                                <details class="border rounded p-3 bg-light" @if ($matchedProperties['matching'] === []) open @endif>
                                    <summary class="small fw-semibold" style="cursor: pointer;">
                                        Properti lain di akun Google ini ({{ count($matchedProperties['other']) }})
                                    </summary>
                                    <div class="d-flex flex-column gap-2 mt-2">
                                        @foreach ($matchedProperties['other'] as $prop)
                                            <label class="p-2 px-3 border rounded bg-white d-flex align-items-start gap-3" style="cursor: pointer;">
                                                <input
                                                    type="radio"
                                                    name="property_url"
                                                    value="{{ $prop['siteUrl'] }}"
                                                    class="form-check-input mt-1"
                                                    @checked($selectedPropertyDefault === $prop['siteUrl'])
                                                >
                                                <div class="min-w-0 flex-grow-1">
                                                    <div class="fw-semibold small text-break font-monospace">{{ $prop['siteUrl'] }}</div>
                                                    <div class="small text-muted">{{ $prop['type_label'] }} · Izin: {{ $prop['permission_label'] }}</div>
                                                </div>
                                            </label>
                                        @endforeach
                                    </div>
                                </details>
                            @endif
                        </form>
                    @endif

                @elseif ($step === 3)
                    {{-- STEP 3: VERIFY CONNECTION (shown if API test failed or re-verifying) --}}
                    <div class="saas-wizard-step-intro">
                        <h3 class="h5 fw-bold mb-1">Verify Connection</h3>
                        <p class="small text-muted mb-0">
                            SEO TRACKER menguji akses baca ke Google Search Console API sebelum menandai koneksi sebagai Connected.
                        </p>
                    </div>

                    @if (is_array($verifyResult) && ! ($verifyResult['ok'] ?? false))
                        <x-nb.alert variant="danger" :title="'Status: '.($verifyResult['status_label'] ?? 'Gagal Verifikasi')" class="mb-3">
                            {{ $verifyResult['message'] ?? 'Pengujian koneksi ke Google Search Console gagal.' }}
                        </x-nb.alert>

                        <div class="d-flex flex-wrap gap-2">
                            @if ($verifyResult['needs_reconnect'] ?? false)
                                <a href="{{ route('google.connect', ['website_id' => $website->id, 'include_identity' => 1, 'reconnect' => 1]) }}" class="btn-nb btn-nb-primary btn-nb-sm">
                                    <i class="bi bi-google" aria-hidden="true"></i>
                                    <span>Hubungkan Ulang Google</span>
                                </a>
                            @endif
                            <a href="{{ route('websites.google.wizard', ['website' => $website, 'step' => 2, 'connection_id' => $selectedConnection?->id]) }}" class="btn-nb btn-nb-outline btn-nb-sm">
                                Pilih Properti Lain
                            </a>
                        </div>
                    @else
                        <p class="small text-muted mb-3">
                            Pilih properti terlebih dahulu pada langkah sebelumnya untuk menjalankan verifikasi otomatis.
                        </p>
                        <a href="{{ route('websites.google.wizard', ['website' => $website, 'step' => 2, 'connection_id' => $selectedConnection?->id]) }}" class="btn-nb btn-nb-primary btn-nb-sm">
                            Pilih Properti Website
                        </a>
                    @endif

                @else
                    {{-- STEP 4: COMPLETE --}}
                    <div class="text-center py-2 mb-3">
                        <div class="mb-2">
                            <i class="bi bi-check-circle-fill fs-1 text-success" aria-hidden="true"></i>
                        </div>
                        <h3 class="h5 fw-bold mb-1">Google Search Console Terhubung!</h3>
                        <p class="small text-muted mb-0">
                            Koneksi telah diverifikasi dan sinkronisasi awal Search Console telah dijadwalkan.
                        </p>
                    </div>

                    <div class="saas-review-section mb-3">
                        <dl class="saas-review-grid mb-0">
                            <div class="saas-review-item"><dt>Status</dt><dd><x-nb.badge variant="pass">Connected</x-nb.badge></dd></div>
                            <div class="saas-review-item"><dt>Akun Google</dt><dd>{{ $website->gscConnection?->displayAccount() ?? $selectedConnection?->displayAccount() ?? 'Terhubung' }}</dd></div>
                            <div class="saas-review-item"><dt>Properti</dt><dd class="font-monospace">{{ $website->gsc_property_url }}</dd></div>
                            <div class="saas-review-item"><dt>Izin Akses</dt><dd>{{ $website->gscPermissionLabel() ?? 'Read-only' }}</dd></div>
                            <div class="saas-review-item">
                                <dt>Status Sinkronisasi Awal</dt>
                                <dd>{{ $latestSyncRun ? strtoupper($latestSyncRun->status->value) : 'Queued' }}</dd>
                            </div>
                            <div class="saas-review-item">
                                <dt>Catatan Data Google</dt>
                                <dd class="fw-normal text-muted">Data Search Console biasanya memiliki jeda 1–2 hari dari Google.</dd>
                            </div>
                        </dl>
                    </div>
                @endif
            </div>

            {{-- Consistent Wizard Footer --}}
            <div class="saas-wizard-footer">
                <div class="saas-wizard-footer-left">
                    @if ($step === 1)
                        <a href="{{ route('websites.show', ['website' => $website, 'step' => 'gsc']) }}" class="btn-nb btn-nb-ghost">Cancel</a>
                    @elseif ($step === 2)
                        <a href="{{ route('websites.google.wizard', ['website' => $website, 'step' => 1]) }}" class="btn-nb btn-nb-outline">
                            <i class="bi bi-arrow-left" aria-hidden="true"></i>
                            <span>Back</span>
                        </a>
                    @elseif ($step === 3)
                        <a href="{{ route('websites.google.wizard', ['website' => $website, 'step' => 2, 'connection_id' => $selectedConnection?->id]) }}" class="btn-nb btn-nb-outline">
                            <i class="bi bi-arrow-left" aria-hidden="true"></i>
                            <span>Back</span>
                        </a>
                    @else
                        <a href="{{ route('websites.show', ['website' => $website, 'step' => 'gsc']) }}" class="btn-nb btn-nb-outline">
                            Back to Website
                        </a>
                    @endif
                </div>

                <div class="saas-wizard-footer-right">
                    @if ($step === 2 && ($matchedProperties['matching'] !== [] || $matchedProperties['other'] !== []) && $propertiesError === null)
                        <button
                            type="submit"
                            form="gscPropertySelectForm"
                            class="btn-nb btn-nb-primary"
                            data-loading-text="Menguji & Menyimpan..."
                        >
                            <span>Continue &amp; Verify</span>
                            <i class="bi bi-arrow-right" aria-hidden="true"></i>
                        </button>
                    @elseif ($step === 4)
                        <a href="{{ route('performance.index') }}" class="btn-nb btn-nb-outline">
                            Lihat Search Performance
                        </a>
                        <a href="{{ route('dashboard') }}" class="btn-nb btn-nb-primary">
                            <span>Continue to Dashboard</span>
                            <i class="bi bi-arrow-right" aria-hidden="true"></i>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
