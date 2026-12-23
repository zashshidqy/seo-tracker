@extends('layouts.app')

@section('title', 'Settings')
@section('breadcrumb', 'SEO TRACKER / Configuration / Settings')
@section('page_title', 'Settings')

@section('content')
    <x-nb.page-header
        title="Pengaturan Aplikasi & Crawler"
        description="Atur domain allowlist perusahaan, URL sitemap WordPress terverifikasi, dan parameter batas crawler aman."
        :accent="true"
    />
    <div class="row g-4">
        <div class="col-12 col-lg-8">
            <x-nb.card title="Konfigurasi Allowlist, Sitemap & Batas Crawler" :accent="true">
                <form method="POST" action="{{ route('settings.update') }}" data-submit-lock>
                    @csrf
                    @method('PUT')

                    <x-nb.textarea
                        name="allowed_hosts"
                        label="Domain Allowlist (Satu host per baris atau pisahkan koma)"
                        :value="$allowedHostsText"
                        :rows="4"
                        placeholder="example.com&#10;www.example.com"
                        helper="Hanya host exact (atau *.domain.tld eksplisit) yang diizinkan. Alamat IP dan localhost otomatis ditolak."
                    />

                    <x-nb.input
                        name="sitemap_url"
                        type="url"
                        label="URL Sitemap WordPress Terverifikasi"
                        :value="$settings['sitemap_url']"
                        placeholder="https://example.com/wp-sitemap.xml"
                        helper="Harus berada pada salah satu domain allowlist di atas."
                    />

                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <x-nb.input
                                name="crawl_timeout"
                                type="number"
                                label="Timeout (detik)"
                                :value="$settings['crawl_timeout']"
                                min="3"
                                max="60"
                                :required="true"
                            />
                        </div>
                        <div class="col-12 col-md-4">
                            <x-nb.input
                                name="crawl_max_redirects"
                                type="number"
                                label="Maks. Redirect"
                                :value="$settings['crawl_max_redirects']"
                                min="0"
                                max="10"
                                :required="true"
                            />
                        </div>
                        <div class="col-12 col-md-4">
                            <x-nb.input
                                name="crawl_concurrency"
                                type="number"
                                label="Concurrency / Host"
                                :value="$settings['crawl_concurrency']"
                                min="1"
                                max="5"
                                :required="true"
                            />
                        </div>
                        <div class="col-12 col-md-6">
                            <x-nb.input
                                name="crawl_max_bytes"
                                type="number"
                                label="Maks. Ukuran Respons (bytes)"
                                :value="$settings['crawl_max_bytes']"
                                min="102400"
                                max="20971520"
                                :required="true"
                                helper="Default 5.242.880 bytes (5 MB)."
                            />
                        </div>
                        <div class="col-12 col-md-6">
                            <x-nb.input
                                name="crawl_delay_ms"
                                type="number"
                                label="Crawl Delay (ms)"
                                :value="$settings['crawl_delay_ms']"
                                min="100"
                                max="10000"
                                :required="true"
                                helper="Jeda minimum antar permintaan crawler."
                            />
                        </div>
                    </div>

                    <x-nb.button type="submit" variant="primary" icon="bi-save" loading-text="Menyimpan...">
                        Simpan Pengaturan
                    </x-nb.button>
                </form>
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-4 d-flex flex-column gap-4">
            <x-nb.card title="Maintenance Mode" :accent="$maintenance['enabled']">
                <x-slot:headerActions>
                    @if ($maintenance['enabled'])
                        <x-nb.badge variant="warning" icon="bi-tools">Aktif (HTTP 503)</x-nb.badge>
                    @else
                        <x-nb.badge variant="pass" icon="bi-check-circle-fill">Nonaktif</x-nb.badge>
                    @endif
                </x-slot:headerActions>

                <p class="small text-muted mb-3">
                    Aktifkan saat melakukan update aplikasi atau perubahan basis data. Pengunjung non-admin akan melihat halaman pemeliharaan <strong>HTTP 503</strong>, sementara <strong>Administrator tetap dapat login dan mengakses dashboard</strong>.
                </p>

                @if ($maintenance['updated_at'])
                    <div class="small text-muted mb-3">
                        Terakhir diperbarui:
                        <strong class="text-dark">{{ $maintenance['updated_at']->format('d M Y, H:i') }}</strong>
                        @if ($maintenance['updated_by_name'])
                            oleh <strong class="text-dark">{{ $maintenance['updated_by_name'] }}</strong>
                        @endif
                    </div>
                @endif

                <form id="maintenanceModeForm" method="POST" action="{{ route('settings.maintenance.update') }}" data-submit-lock>
                    @csrf
                    @method('PUT')

                    <div class="mb-3 p-3 border border-2 border-dark rounded bg-light">
                        <div class="form-check">
                            <input
                                type="checkbox"
                                class="form-check-input nb-checkbox"
                                id="maintenance_enabled"
                                name="maintenance_enabled"
                                value="1"
                                @checked(old('maintenance_enabled', $maintenance['enabled']))
                            >
                            <label class="form-check-label fw-bold small" for="maintenance_enabled">
                                Aktifkan Maintenance Mode (Halaman 503 untuk Non-Admin)
                            </label>
                        </div>
                        <div class="small text-muted mt-1">
                            Tidak ada URL bypass rahasia. Hanya akun Administrator aktif yang tetap dapat mengakses aplikasi.
                        </div>
                    </div>

                    <x-nb.input
                        name="maintenance_title"
                        label="Judul Halaman Maintenance"
                        :value="old('maintenance_title', $maintenance['title'])"
                        :required="true"
                        placeholder="Website Sedang Dalam Pemeliharaan"
                    />

                    <x-nb.textarea
                        name="maintenance_description"
                        label="Deskripsi Pemeliharaan"
                        :value="old('maintenance_description', $maintenance['description'])"
                        :rows="3"
                        :required="true"
                        placeholder="Kami sedang melakukan pembaruan sistem..."
                    />

                    <x-nb.input
                        name="maintenance_eta"
                        type="datetime-local"
                        label="Estimasi Waktu Selesai (Opsional)"
                        :value="old('maintenance_eta', $maintenance['eta'])"
                        helper="Kosongkan jika estimasi belum pasti. Digunakan juga untuk header HTTP Retry-After."
                    />

                    <button
                        type="button"
                        class="btn-nb {{ $maintenance['enabled'] ? 'btn-nb-secondary' : 'btn-nb-primary' }} w-100"
                        data-bs-toggle="modal"
                        data-bs-target="#confirmMaintenanceModal"
                    >
                        <i class="bi bi-tools" aria-hidden="true"></i>
                        Simpan Pengaturan Maintenance
                    </button>
                </form>
            </x-nb.card>

            <div id="ranking-beta-control">
                <x-nb.card title="Fitur Ranking Monitor (Beta)">
                    <x-slot:headerActions>
                        @if ($rankingBeta['enabled'])
                            <x-nb.badge variant="warning" icon="bi-flask-fill">Aktif (BETA)</x-nb.badge>
                        @else
                            <x-nb.badge variant="neutral">Nonaktif</x-nb.badge>
                        @endif
                    </x-slot:headerActions>

                    <p class="small text-muted mb-3">
                        Aktifkan atau nonaktifkan modul <strong>Ranking Monitor (Beta)</strong>. Jika dinonaktifkan, menu disembunyikan dan route mengembalikan <code>404</code> tanpa menghapus histori ranking di database.
                    </p>

                    <form method="POST" action="{{ route('settings.ranking-beta.update') }}" data-submit-lock>
                        @csrf
                        @method('PUT')
                        <div class="form-check mb-3">
                            <input
                                type="checkbox"
                                class="form-check-input nb-checkbox"
                                id="ranking_beta_enabled"
                                name="ranking_beta_enabled"
                                value="1"
                                @checked(old('ranking_beta_enabled', $rankingBeta['enabled']))
                            >
                            <label class="form-check-label fw-bold small" for="ranking_beta_enabled">
                                Tampilkan Menu Ranking Monitor (Beta)
                            </label>
                        </div>
                        <button type="submit" class="btn-nb btn-nb-sm w-100" data-loading-text="Menyimpan...">
                            <i class="bi bi-save" aria-hidden="true"></i>
                            Simpan Status Beta
                        </button>
                    </form>
                </x-nb.card>
            </div>

            <x-nb.alert variant="info" title="Catatan Keamanan Konfigurasi">
                Tabel <code>application_settings</code> hanya menyimpan konfigurasi non-secret. Kredensial sensitif seperti <code>GOOGLE_CLIENT_SECRET</code> dan <code>APP_KEY</code> wajib dikelola melalui <code>.env</code> atau secret manager server.
            </x-nb.alert>
        </div>
    </div>

    <x-nb.modal id="confirmMaintenanceModal" title="Konfirmasi Perubahan Maintenance Mode" variant="warning">
        <p class="small mb-2">
            Anda akan menyimpan pengaturan <strong>Maintenance Mode</strong> untuk seluruh aplikasi SEO TRACKER.
        </p>
        <ul class="small text-muted ps-3 mb-0">
            <li>Jika <strong>Aktif</strong>, seluruh pengguna non-admin dan tamu akan menerima halaman pemeliharaan <strong>HTTP 503</strong>.</li>
            <li>Akun <strong>Administrator</strong> tetap dapat login melalui <code>/login</code> dan mengelola sistem.</li>
            <li>Jika <strong>Nonaktif</strong>, akses aplikasi kembali dibuka normal untuk semua pengguna aktif.</li>
        </ul>

        <x-slot:footer>
            <button type="button" class="btn-nb btn-nb-sm" data-bs-dismiss="modal">Batal</button>
            <button
                type="submit"
                form="maintenanceModeForm"
                class="btn-nb btn-nb-primary btn-nb-sm"
                data-loading-text="Menyimpan..."
            >
                <i class="bi bi-check2-circle" aria-hidden="true"></i>
                Konfirmasi &amp; Simpan
            </button>
        </x-slot:footer>
    </x-nb.modal>
@endsection
