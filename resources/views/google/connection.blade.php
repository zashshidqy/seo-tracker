@extends('layouts.app')

@section('title', 'Google Connection')
@section('breadcrumb', 'SEO TRACKER / Configuration / Google Connection')
@section('page_title', 'Google Connection')

@section('content')
    <x-nb.page-header
        title="Google Search Console Connection (Service Account & OAuth 2.0)"
        description="Gunakan Service Account sebagai koneksi utama server-to-server tanpa popup login OAuth berulang, dengan Google OAuth 2.0 sebagai alternatif."
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge :variant="$serviceAccount['configured'] ? 'pass' : 'warning'">
                Service Account: {{ $serviceAccount['configured'] ? 'Terkonfigurasi' : 'Belum Dikonfigurasi' }}
            </x-nb.badge>
            <x-nb.badge variant="info">
                Mode Aktif: {{ $serviceAccount['auth_mode'] === 'service_account' ? 'Service Account (Utama)' : 'OAuth 2.0' }}
            </x-nb.badge>
        </x-slot:badges>
    </x-nb.page-header>

    {{-- PRIMARY OPTION: SERVICE ACCOUNT (SERVER-TO-SERVER, NO REPEATED OAUTH POPUP) --}}
    <div class="row g-4 mb-4">
        <div class="col-12 col-lg-7">
            <x-nb.card title="Opsi Utama — Google Service Account (Direkomendasikan)" subtitle="Koneksi server-to-server (read-only) tanpa popup login Google setiap menambah website" :accent="true">
                <x-slot:headerActions>
                    <x-nb.badge :variant="$serviceAccount['configured'] ? 'pass' : 'neutral'">
                        {{ $serviceAccount['configured'] ? 'Siap Digunakan' : 'Belum Diatur' }}
                    </x-nb.badge>
                </x-slot:headerActions>

                <dl class="nb-kv-list mb-3">
                    <div class="nb-kv-row">
                        <dt>Service Account Status</dt>
                        <dd class="fw-bold">{{ $serviceAccount['configured'] ? 'Aktif & Terenkripsi di Server' : 'Belum Dikonfigurasi' }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Service Account Email</dt>
                        <dd>
                            @if ($serviceAccount['client_email'])
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <code class="text-break">{{ $serviceAccount['client_email'] }}</code>
                                    <button type="button" class="btn-nb btn-nb-sm" data-copy-text="{{ $serviceAccount['client_email'] }}">
                                        <i class="bi bi-clipboard" aria-hidden="true"></i> Salin Email
                                    </button>
                                </div>
                            @else
                                <span class="text-muted">Belum tersedia — unggah atau tempel JSON Service Account di bawah</span>
                            @endif
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Sumber Kredensial</dt>
                        <dd>{{ $serviceAccount['credential_source'] }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>API Scope (Least Privilege)</dt>
                        <dd><code>{{ $serviceAccount['scope'] }}</code> (read-only)</dd>
                    </div>
                    @if (is_array($serviceAccountTestResult))
                        <div class="nb-kv-row">
                            <dt>Status Search Console API</dt>
                            <dd>
                                <x-nb.badge :variant="$serviceAccountTestResult['ok'] ? 'pass' : 'fail'">
                                    {{ $serviceAccountTestResult['api_enabled'] ? 'API Aktif' : 'Gagal / Belum Aktif' }}
                                </x-nb.badge>
                                <span class="small ms-1">{{ $serviceAccountTestResult['properties_count'] }} properti dapat diakses</span>
                            </dd>
                        </div>
                    @endif
                </dl>

                <form method="POST" action="{{ route('google.service-account.update') }}" enctype="multipart/form-data" class="mb-3" data-submit-lock>
                    @csrf
                    <x-nb.select
                        name="auth_mode"
                        label="Mode Koneksi GSC Utama"
                        :options="[
                            'service_account' => 'Service Account (Direkomendasikan — tanpa popup OAuth berulang)',
                            'oauth' => 'Google OAuth 2.0 (Alternatif)',
                        ]"
                        :selected="$serviceAccount['auth_mode']"
                        :required="true"
                    />

                    <div class="mb-3">
                        <label for="service_account_file" class="nb-label mb-1">Unggah File JSON Service Account (Opsional)</label>
                        <input id="service_account_file" type="file" name="service_account_file" accept=".json,application/json" class="form-control nb-input">
                    </div>

                    <div class="mb-3">
                        <label for="service_account_json" class="nb-label mb-1">Atau Tempel Isi JSON Service Account (Disimpan Terenkripsi)</label>
                        <textarea
                            id="service_account_json"
                            name="service_account_json"
                            rows="3"
                            autocomplete="off"
                            class="form-control nb-input font-monospace small"
                            placeholder='{"type":"service_account","project_id":"...","client_email":"...@...iam.gserviceaccount.com","private_key":"-----BEGIN PRIVATE KEY-----..."}'
                        ></textarea>
                        <div class="form-text small">
                            Private key tidak pernah ditampilkan kembali, tidak dikirim ke frontend, dan tidak dicatat di log aplikasi. Anda juga dapat menyetel <code>GOOGLE_GSC_SERVICE_ACCOUNT_JSON</code> di <code>.env</code> server.
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <x-nb.button type="submit" variant="primary" size="sm" icon="bi-shield-lock-fill" loading-text="Menyimpan...">
                            Simpan Pengaturan Service Account
                        </x-nb.button>
                    </div>
                </form>

                <div class="d-flex flex-wrap gap-2 pt-2 border-top border-dark">
                    <form method="POST" action="{{ route('google.service-account.test') }}" data-submit-lock>
                        @csrf
                        <x-nb.button type="submit" variant="support" size="sm" icon="bi-check2-square" loading-text="Menguji API..." :disabled="! $serviceAccount['configured']">
                            Test Service Account Connection
                        </x-nb.button>
                    </form>
                    @if ($serviceAccount['credential_source'] === 'Encrypted Server Storage')
                        <form method="POST" action="{{ route('google.service-account.clear') }}" data-confirm="Hapus kredensial Service Account terenkripsi dari database?">
                            @csrf
                            @method('DELETE')
                            <x-nb.button type="submit" variant="danger" size="sm" icon="bi-trash3">
                                Hapus Kredensial Tersimpan
                            </x-nb.button>
                        </form>
                    @endif
                </div>
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-5">
            <x-nb.card title="Panduan Setup Service Account (Sekali Saja oleh Admin)">
                <ol class="small ps-3 mb-3 d-flex flex-column gap-2">
                    <li>Buka <strong>Google Cloud Console</strong> &rarr; aktifkan <strong>Google Search Console API</strong>.</li>
                    <li>Buat satu <strong>Service Account</strong> (IAM &amp; Admin &rarr; Service Accounts) dan buat kunci <strong>JSON</strong>.</li>
                    <li>Unggah file JSON tersebut pada formulir di samping (atau atur variabel <code>GOOGLE_GSC_SERVICE_ACCOUNT_JSON</code> di file <code>.env</code> server).</li>
                    <li>Salin <strong>Service Account Email</strong> yang tampil di atas.</li>
                    <li>Untuk setiap website, pemilik website cukup menambahkan email tersebut di <strong>Google Search Console &rarr; Settings &rarr; Users and permissions</strong> dengan izin <strong>Restricted (baca)</strong>.</li>
                    <li>Klik <strong>Periksa Koneksi GSC</strong> pada halaman Website Connections — tanpa perlu login OAuth berulang.</li>
                </ol>
                <x-nb.alert variant="info">
                    Service Account menggunakan OAuth 2.0 server-to-server resmi dengan prinsip least privilege (<code>webmasters.readonly</code>). Private key selalu disimpan terenkripsi di sisi server.
                </x-nb.alert>
            </x-nb.card>
        </div>
    </div>

    {{-- ALTERNATIVE OPTION: GOOGLE OAUTH 2.0 --}}
    @if (! $oauthConfigured)
        <x-nb.alert variant="info" title="Alternatif Google OAuth 2.0 Belum Dikonfigurasi" class="mb-4">
            OAuth 2.0 bersifat opsional jika Anda sudah menggunakan Service Account. Untuk mengaktifkan OAuth sebagai alternatif, lengkapi <code>GOOGLE_CLIENT_ID</code>, <code>GOOGLE_CLIENT_SECRET</code>, dan <code>GOOGLE_REDIRECT_URI</code> pada file <code>.env</code> server.
        </x-nb.alert>
    @elseif ($originMismatch)
        <x-nb.alert variant="warning" title="Host Aplikasi Tidak Sama dengan GOOGLE_REDIRECT_URI" class="mb-4">
            Anda mengakses aplikasi melalui <code>{{ $currentOrigin }}</code>, sedangkan <code>GOOGLE_REDIRECT_URI</code> terdaftar pada origin <code>{{ $redirectOrigin }}</code>.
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
            <x-nb.card title="Opsi Alternatif — Status Koneksi Google OAuth 2.0">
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
                        title="OAuth 2.0 Belum Terhubung (Opsional)"
                        description="Gunakan OAuth 2.0 read-only apabila properti Search Console tidak dapat diakses oleh Service Account atau organisasi mengharuskan otorisasi akun pengguna."
                    >
                        <x-slot:actions>
                            @if ($oauthConfigured && ! $originMismatch)
                                <x-nb.button :href="route('google.connect')" variant="secondary" icon="bi-google">
                                    Hubungkan Google OAuth (Read-Only)
                                </x-nb.button>
                            @elseif ($originMismatch)
                                <x-nb.button :href="$canonicalConnectionUrl" variant="secondary" icon="bi-box-arrow-up-right">
                                    Lanjutkan di {{ $redirectOrigin }}
                                </x-nb.button>
                            @else
                                <x-nb.button variant="secondary" icon="bi-google" disabled>
                                    Hubungkan Google OAuth (Isi .env Dahulu)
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
                            <dt>Mode Autentikasi</dt>
                            <dd>{{ strtoupper((string) ($connection->auth_mode ?? 'oauth')) }}</dd>
                        </div>
                        <div class="nb-kv-row">
                            <dt>Scope Izin</dt>
                            <dd><code>{{ $scope }}</code> (read-only)</dd>
                        </div>
                        <div class="nb-kv-row">
                            <dt>Terhubung Sejak</dt>
                            <dd>{{ $connection->connected_at?->format('d M Y H:i') }}</dd>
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
            <x-nb.card title="Panduan Alternatif OAuth 2.0">
                <ol class="small ps-3 mb-3 d-flex flex-column gap-2">
                    <li>Aktifkan <strong>Google Search Console API</strong> di Google Cloud Console.</li>
                    <li>Atur <strong>OAuth Consent Screen</strong> dengan scope read-only: <code>{{ $scope }}</code>.</li>
                    <li>Buat <strong>OAuth 2.0 Web Client ID</strong> dan daftarkan Redirect URI:<br>
                        <code class="d-inline-block mt-1 text-break">{{ $redirectUri ?: url('/google/callback') }}</code>
                    </li>
                    <li>Isi <code>GOOGLE_CLIENT_ID</code>, <code>GOOGLE_CLIENT_SECRET</code>, dan <code>GOOGLE_REDIRECT_URI</code> di file <code>.env</code> server.</li>
                </ol>
                <x-nb.alert variant="info">
                    Aplikasi tidak pernah meminta password akun Google Anda dan tidak pernah mengirim OAuth token atau private key ke browser.
                </x-nb.alert>
            </x-nb.card>
        </div>
    </div>
@endsection
