@extends('layouts.app')

@section('title', 'Google Connection')
@section('breadcrumb', 'SEO TRACKER / Configuration / Google Connection')
@section('page_title', 'Google Connection')

@section('content')
    <x-nb.page-header
        title="Google Search Console Connection (OAuth 2.0)"
        description="Hubungkan akun Google dengan izin read-only, pilih properti website terverifikasi, dan uji koneksi API Search Console secara aman."
        :accent="true"
    />
    @if (! $oauthConfigured)
        <x-nb.alert variant="warning" title="Kredensial Google OAuth Belum Terkonfigurasi (PENDING COMPANY CONFIGURATION)" class="mb-4">
            Lengkapi <code>GOOGLE_CLIENT_ID</code>, <code>GOOGLE_CLIENT_SECRET</code>, dan <code>GOOGLE_REDIRECT_URI</code> pada file <code>.env</code> server sebelum menghubungkan akun Google. Jangan pernah menyimpan secret di Git atau mengirimkannya ke browser.
        </x-nb.alert>
    @elseif ($originMismatch)
        <x-nb.alert variant="warning" title="Host Aplikasi Tidak Sama dengan GOOGLE_REDIRECT_URI" class="mb-4">
            Anda mengakses aplikasi melalui <code>{{ $currentOrigin }}</code>, sedangkan <code>GOOGLE_REDIRECT_URI</code> terdaftar pada origin <code>{{ $redirectOrigin }}</code>.
            Cookie sesi hanya berlaku pada host yang sama sehingga callback Google akan gagal validasi <code>state</code>.
            <div class="mt-2">
                <a href="{{ $canonicalConnectionUrl }}" class="btn-nb btn-nb-primary btn-nb-sm">
                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                    Buka via {{ $redirectOrigin }}
                </a>
            </div>
        </x-nb.alert>
    @endif

    <div class="row g-4">
        <div class="col-12 col-lg-7 d-flex flex-column gap-4">
            <x-nb.card title="Status Koneksi OAuth" :accent="true">
                <x-slot:headerActions>
                    @if ($connection === null)
                        <x-nb.badge variant="neutral" icon="bi-plug">Belum Terhubung</x-nb.badge>
                    @elseif (blank($connection->property_url))
                        <x-nb.badge variant="warning">Pilih Properti</x-nb.badge>
                    @else
                        <x-nb.badge variant="pass">Terhubung</x-nb.badge>
                    @endif
                </x-slot:headerActions>

                @if ($connection === null)
                    <x-nb.state
                        variant="empty"
                        icon="bi-google"
                        title="Google Search Console Belum Terhubung"
                        description="Hubungkan akun Google yang memiliki izin pada properti Search Console perusahaan menggunakan OAuth 2.0 read-only."
                    >
                        <x-slot:actions>
                            @if ($oauthConfigured && ! $originMismatch)
                                <x-nb.button :href="route('google.connect')" variant="primary" icon="bi-google">
                                    Hubungkan Google (Read-Only)
                                </x-nb.button>
                            @elseif ($originMismatch)
                                <x-nb.button :href="$canonicalConnectionUrl" variant="primary" icon="bi-box-arrow-up-right">
                                    Lanjutkan di {{ $redirectOrigin }}
                                </x-nb.button>
                            @else
                                <x-nb.button variant="primary" icon="bi-google" disabled>
                                    Hubungkan Google (Isi .env Dahulu)
                                </x-nb.button>
                            @endif
                        </x-slot:actions>
                    </x-nb.state>
                @else
                    <dl class="nb-kv-list mb-4">
                        <div class="nb-kv-row">
                            <dt>Properti Aktif</dt>
                            <dd class="fw-bold">{{ $connection->property_url ?: 'Belum dipilih' }}</dd>
                        </div>
                        <div class="nb-kv-row">
                            <dt>Scope Izin</dt>
                            <dd><code>{{ $scope }}</code> (read-only)</dd>
                        </div>
                        <div class="nb-kv-row">
                            <dt>Terhubung Sejak</dt>
                            <dd>{{ $connection->connected_at?->format('d M Y H:i') }}</dd>
                        </div>
                        <div class="nb-kv-row">
                            <dt>Masa Access Token</dt>
                            <dd>
                                {{ $connection->token_expires_at?->format('d M Y H:i') ?? '—' }}
                                <span class="text-muted">(token tersimpan terenkripsi di server)</span>
                            </dd>
                        </div>
                    </dl>

                    <div class="d-flex flex-wrap gap-2">
                        @if ($oauthConfigured && ! $originMismatch)
                            <x-nb.button :href="route('google.connect')" variant="secondary" icon="bi-arrow-repeat">
                                Reconnect OAuth
                            </x-nb.button>
                        @elseif ($originMismatch)
                            <x-nb.button :href="$canonicalConnectionUrl" variant="secondary" icon="bi-box-arrow-up-right">
                                Reconnect via {{ $redirectOrigin }}
                            </x-nb.button>
                        @endif

                        @if (filled($connection->property_url))
                            <form method="POST" action="{{ route('google.test') }}">
                                @csrf
                                <x-nb.button type="submit" variant="support" icon="bi-check2-square">
                                    Test Connection
                                </x-nb.button>
                            </form>
                        @endif

                        <form
                            method="POST"
                            action="{{ route('google.disconnect') }}"
                            data-confirm="Putuskan koneksi Google Search Console dan hapus token lokal terenkripsi?"
                        >
                            @csrf
                            <input type="hidden" name="revoke_google" value="1">
                            <x-nb.button type="submit" variant="danger" icon="bi-plug">
                                Disconnect
                            </x-nb.button>
                        </form>
                    </div>
                @endif
            </x-nb.card>

            @if ($connection !== null)
                <x-nb.card title="Pilih Properti Google Search Console">
                    @if ($propertiesError)
                        <x-nb.alert variant="fail" title="Gagal memuat daftar properti dari Sites API" class="mb-3">
                            {{ $propertiesError }}
                        </x-nb.alert>
                    @elseif ($properties === [])
                        <x-nb.state
                            variant="empty"
                            icon="bi-globe"
                            title="Tidak ada properti GSC terverifikasi"
                            description="Akun Google ini tidak memiliki properti terverifikasi di Search Console. Pastikan akun memiliki akses minimal Restricted/Full pada properti perusahaan."
                        />
                    @else
                        <form method="POST" action="{{ route('google.properties.select') }}" data-submit-lock>
                            @csrf

                            <x-nb.select
                                name="property_url"
                                label="Properti GSC yang Tersedia (Disimpan Persis Sesuai API)"
                                :options="collect($properties)->mapWithKeys(fn ($p) => [$p['siteUrl'] => $p['siteUrl'].' ('.$p['permissionLevel'].')'])->all()"
                                :selected="$connection->property_url"
                                placeholder="-- Pilih properti Search Console --"
                                :required="true"
                                helper="Mendukung format URL-prefix (https://domain.com/) maupun Domain property (sc-domain:domain.com)."
                            />

                            <x-nb.button type="submit" variant="primary" icon="bi-save" loading-text="Menyimpan...">
                                Simpan Properti Aktif
                            </x-nb.button>
                        </form>
                    @endif
                </x-nb.card>
            @endif
        </div>

        <div class="col-12 col-lg-5">
            <x-nb.card title="Panduan Setup Google Cloud OAuth">
                <ol class="small ps-3 mb-3 d-flex flex-column gap-2">
                    <li>Buka <strong>Google Cloud Console</strong> menggunakan akun yang berwenang.</li>
                    <li>Aktifkan <strong>Google Search Console API</strong> pada project perusahaan.</li>
                    <li>Konfigurasikan <strong>OAuth Consent Screen</strong> dengan scope read-only: <code>{{ $scope }}</code>.</li>
                    <li>Buat <strong>OAuth 2.0 Web Client ID</strong> dan daftarkan Authorized Redirect URI persis berikut:<br>
                        <code class="d-inline-block mt-1 text-break">{{ $redirectUri ?: url('/google/callback') }}</code>
                    </li>
                    <li>Masukkan <code>GOOGLE_CLIENT_ID</code>, <code>GOOGLE_CLIENT_SECRET</code>, dan <code>GOOGLE_REDIRECT_URI</code> ke file <code>.env</code> server (jangan commit ke Git).</li>
                    <li>Klik <strong>Hubungkan Google</strong> menggunakan akun Google yang sudah terdaftar pada properti Search Console perusahaan.</li>
                </ol>
                <x-nb.alert variant="info">
                    Aplikasi tidak pernah meminta password akun Google Anda dan tidak pernah mengirim OAuth token ke frontend atau log aplikasi.
                </x-nb.alert>
            </x-nb.card>
        </div>
    </div>
@endsection
